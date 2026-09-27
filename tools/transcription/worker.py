"""Private bounded offline Whisper experiment; no application endpoint is enabled."""
import argparse
import contextlib
import hashlib
import json
import logging
import math
import os
from pathlib import Path
import struct
import sys
import time
import zlib

MODEL = "openai/whisper-base"
REVISION = "e37978b90ca9030d5170a5c07aadb050351a65bb"
RATE = 16000
MAX_BYTES = 8 * 1024 * 1024
MAX_SECONDS = 180
MAX_TEXT = 5000
MAX_CHUNKS = 10
MAX_TOKENS = 224
REQUIRED_FILES = ("added_tokens.json", "config.json", "generation_config.json", "merges.txt",
                  "model.safetensors", "normalizer.json", "preprocessor_config.json",
                  "special_tokens_map.json", "tokenizer_config.json", "tokenizer.json", "vocab.json")
MESSAGES = {
    "invalid_arguments": "The transcription request is invalid.",
    "invalid_audio": "Choose a complete, valid PCM WAV recording.",
    "unsupported_audio": "Choose a 16 kHz, 16-bit PCM WAV recording with one or two channels.",
    "audio_too_large": "Choose a WAV recording up to 8 MB and 180 seconds.",
    "no_speech": "No clear speech was detected. Choose an audible recording.",
    "unclear_audio": "The recording could not be transcribed reliably. Choose a shorter or clearer recording.",
    "unsupported_language": "Only English recordings are supported by this transcription preview.",
    "too_much_text": "The transcription exceeds the preview limit. Choose a shorter recording.",
    "model_unavailable": "Local transcription is unavailable.",
    "transcription_failed": "The recording could not be transcribed. Please try again.",
}


class WorkerError(Exception):
    def __init__(self, code):
        self.code = code
        super().__init__(MESSAGES[code])


def validate_model(directory, manifest_path):
    try:
        if manifest_path.stat().st_size > 20000:
            raise ValueError()
        manifest = json.loads(manifest_path.read_text(encoding="utf-8"))
        if not isinstance(manifest, dict) or manifest.get("model_id") != MODEL or manifest.get("revision") != REVISION:
            raise ValueError()
        entries = manifest.get("files")
        if not isinstance(entries, list) or len(entries) != len(REQUIRED_FILES):
            raise ValueError()
        if not all(isinstance(entry, dict) and isinstance(entry.get("name"), str) for entry in entries):
            raise ValueError()
        files = {entry["name"]: entry for entry in entries}
        if set(files) != set(REQUIRED_FILES):
            raise ValueError()
        for name in REQUIRED_FILES:
            entry = files[name]
            if type(entry.get("bytes")) is not int or not 0 < entry["bytes"] <= 400_000_000:
                raise ValueError()
            filename = directory / name
            if not filename.is_file() or filename.stat().st_size != entry["bytes"]:
                raise ValueError()
            with filename.open("rb") as source:
                if hashlib.file_digest(source, "sha256").hexdigest() != entry.get("sha256"):
                    raise ValueError()
        return manifest
    except (OSError, ValueError, KeyError, TypeError):
        raise WorkerError("model_unavailable") from None


def load_audio(path):
    """Strict little-endian PCM RIFF parser with no compressed-audio dependency."""
    import numpy as np
    try:
        length = path.stat().st_size
        if length > MAX_BYTES:
            raise WorkerError("audio_too_large")
        if length < 44:
            raise WorkerError("invalid_audio")
        with path.open("rb") as source:
            data = source.read(MAX_BYTES + 1)
        if len(data) > MAX_BYTES:
            raise WorkerError("audio_too_large")
    except OSError:
        raise WorkerError("invalid_audio") from None
    if len(data) != length or data[:4] != b"RIFF" or data[8:12] != b"WAVE" or struct.unpack_from("<I", data, 4)[0] != length - 8:
        raise WorkerError("invalid_audio")
    position, count, fmt, audio = 12, 0, None, None
    while position < length:
        count += 1
        if count > 32 or position + 8 > length:
            raise WorkerError("invalid_audio")
        kind, size = struct.unpack_from("<4sI", data, position)
        start = position + 8
        end = start + size
        if end > length or end + (size % 2) > length:
            raise WorkerError("invalid_audio")
        if kind == b"fmt ":
            if fmt is not None or audio is not None or size not in (16, 18):
                raise WorkerError("invalid_audio")
            fmt = struct.unpack_from("<HHIIHH", data, start)
            if size == 18 and struct.unpack_from("<H", data, start + 16)[0] != 0:
                raise WorkerError("unsupported_audio")
        elif kind == b"data":
            if audio is not None or fmt is None:
                raise WorkerError("invalid_audio")
            audio = data[start:end]
        position = end + (size % 2)
    if fmt is None or audio is None:
        raise WorkerError("invalid_audio")
    encoding, channels, rate, byte_rate, block, bits = fmt
    if encoding != 1 or channels not in (1, 2) or rate != RATE or bits != 16:
        raise WorkerError("unsupported_audio")
    if block != channels * 2 or byte_rate != RATE * block or not audio or len(audio) % block:
        raise WorkerError("invalid_audio")
    frames = len(audio) // block
    if frames > RATE * MAX_SECONDS:
        raise WorkerError("audio_too_large")
    values = np.frombuffer(audio, dtype="<i2").reshape(frames, channels).astype(np.float32) / 32768.0
    samples = values.mean(axis=1)
    return samples, {"frames": frames, "channels": channels, "sample_rate": RATE}


def acoustic_state(samples):
    import numpy as np
    if not len(samples):
        return {"silent": True, "rms": 0.0, "active_seconds": 0.0}
    squares = np.square(samples, dtype=np.float64)
    rms = float(np.sqrt(squares.mean()))
    frames = [float(np.sqrt(squares[i:i + 320].mean())) for i in range(0, len(samples), 320)]
    active_seconds = sum(value >= 0.002 for value in frames) * 0.02
    return {"silent": rms < 0.0008 or active_seconds < 0.2, "rms": rms, "active_seconds": active_seconds}


def source_windows(samples):
    """Cover every source sample once; split long input only inside measured quiet."""
    import numpy as np
    windows, start, total = [], 0, len(samples)
    while start < total:
        end = min(total, start + 30 * RATE)
        if end < total:
            search_start = start + 18 * RATE
            quiet, candidates = [], []
            for frame in range(search_start, end - 320 + 1, 320):
                rms = float(np.sqrt(np.mean(np.square(samples[frame:frame + 320], dtype=np.float64))))
                if rms < 0.002:
                    quiet.append(frame)
                else:
                    if len(quiet) >= 5:
                        candidates.append(quiet[len(quiet) // 2])
                    quiet = []
            if len(quiet) >= 5:
                candidates.append(quiet[len(quiet) // 2])
            if not candidates:
                raise WorkerError("unclear_audio")
            end = candidates[-1]
        windows.append((start, end))
        if len(windows) > MAX_CHUNKS or end <= start:
            raise WorkerError("unclear_audio")
        start = end
    return windows


def accept_generation(result):
    if not result["complete"] or result["tokens"] >= MAX_TOKENS:
        raise WorkerError("too_much_text")
    if result["no_speech_probability"] > 0.6:
        raise WorkerError("unclear_audio")
    if result["language"] != "en" or result["english_probability"] < 0.6:
        raise WorkerError("unsupported_language")
    if not result["text"] or not math.isfinite(result["mean_log_probability"]) or result["mean_log_probability"] < -1.0 or result["compression_ratio"] > 2.4:
        raise WorkerError("unclear_audio")
    return result["text"]


def no_speech_token_id(tokenizer, generation_config):
    # Transformers' pinned multilingual Whisper vocabulary uses <|nocaptions|>.
    # Converting the OpenAI tokenizer spelling <|nospeech|> silently returns EOS.
    token = tokenizer.get_vocab().get("<|nocaptions|>")
    if not isinstance(token, int) or token != generation_config.no_timestamps_token_id - 1:
        raise WorkerError("model_unavailable")
    return token


class LocalModel:
    def __init__(self, directory, threads):
        os.environ.update({"HF_HUB_OFFLINE": "1", "TRANSFORMERS_OFFLINE": "1", "HF_HUB_DISABLE_TELEMETRY": "1",
                           "HF_HUB_DISABLE_IMPLICIT_TOKEN": "1", "TOKENIZERS_PARALLELISM": "false"})
        os.environ.pop("HF_TOKEN", None)
        os.environ.pop("HUGGING_FACE_HUB_TOKEN", None)
        import torch
        from transformers import WhisperProcessor, WhisperForConditionalGeneration
        from transformers.utils import logging as transformers_logging
        transformers_logging.set_verbosity_error()
        torch.set_num_threads(threads)
        torch.set_num_interop_threads(1)
        self.torch = torch
        self.processor = WhisperProcessor.from_pretrained(str(directory), local_files_only=True, trust_remote_code=False)
        self.model = WhisperForConditionalGeneration.from_pretrained(str(directory), local_files_only=True,
            trust_remote_code=False, use_safetensors=True, attn_implementation="eager").to("cpu").eval()
        self.no_speech_token = no_speech_token_id(self.processor.tokenizer, self.model.generation_config)

    def transcribe(self, samples):
        torch, processor, model = self.torch, self.processor, self.model
        if not 0 < len(samples) <= RATE * 30:
            raise WorkerError("invalid_audio")
        inputs = processor(samples, sampling_rate=RATE, return_tensors="pt", return_attention_mask=True)
        with torch.inference_mode():
            initial = model(input_features=inputs.input_features,
                decoder_input_ids=torch.tensor([[model.generation_config.decoder_start_token_id]]), use_cache=False).logits[0, -1]
            no_speech = float(initial.softmax(-1)[self.no_speech_token])
            language_ids = model.generation_config.lang_to_id
            names = list(language_ids)
            probabilities = initial[list(language_ids.values())].softmax(-1)
            language = names[int(probabilities.argmax())].strip("<|>")
            english = float(probabilities[names.index("<|en|>")])
            generated = model.generate(**inputs, language="english", task="transcribe", return_timestamps=False,
                max_new_tokens=MAX_TOKENS, num_beams=1, do_sample=False, use_cache=True,
                return_dict_in_generate=True, output_scores=True)
        sequence = generated.sequences[0].tolist()
        count = len(generated.scores)
        completion = sequence[-count:] if count else []
        values = [float(score[0].log_softmax(-1)[token]) for score, token in zip(generated.scores, completion)]
        text = " ".join(processor.batch_decode(generated.sequences, skip_special_tokens=True)[0].split()).strip()
        encoded = text.encode("utf-8")
        return {"text": text, "complete": bool(completion and completion[-1] == model.generation_config.eos_token_id),
                "tokens": count, "no_speech_probability": no_speech, "language": language,
                "english_probability": english, "mean_log_probability": sum(values) / len(values) if values else float("-inf"),
                "compression_ratio": len(encoded) / len(zlib.compress(encoded)) if encoded else 0.0}


def transcribe(samples, model_factory):
    if acoustic_state(samples)["silent"]:
        raise WorkerError("no_speech")
    windows = source_windows(samples)
    model, chunks, texts = None, [], []
    for start, end in windows:
        segment = samples[start:end]
        text, status = "", "silence"
        if not acoustic_state(segment)["silent"]:
            if model is None:
                model = model_factory()
            text = accept_generation(model.transcribe(segment))
            texts.append(text)
            status = "transcribed"
            if len(" ".join(texts)) > MAX_TEXT:
                raise WorkerError("too_much_text")
        chunks.append({"start_ms": round(start * 1000 / RATE), "end_ms": round(end * 1000 / RATE), "text": text, "status": status})
    text = " ".join(texts)
    if not text:
        raise WorkerError("no_speech")
    return text, chunks


class SafeParser(argparse.ArgumentParser):
    def error(self, message):
        raise WorkerError("invalid_arguments")


def main(argv=None):
    started = time.monotonic()
    try:
        parser = SafeParser(add_help=False)
        parser.add_argument("--audio", required=True)
        parser.add_argument("--model-dir", required=True)
        parser.add_argument("--manifest", required=True)
        parser.add_argument("--threads", type=int, choices=(1, 2), default=2)
        args = parser.parse_args(argv)
        samples, source = load_audio(Path(args.audio))
        validate_model(Path(args.model_dir), Path(args.manifest))
        with open(os.devnull, "w") as discard, contextlib.redirect_stderr(discard), contextlib.redirect_stdout(discard):
            logging.disable(logging.CRITICAL)
            text, chunks = transcribe(samples, lambda: LocalModel(Path(args.model_dir), args.threads))
        print(json.dumps({"ok": True, "engine": "whisper", "model": MODEL, "revision": REVISION,
            "language": "en", "duration_ms": round(source["frames"] * 1000 / RATE), "text": text, "chunks": chunks,
            "elapsed_ms": round((time.monotonic() - started) * 1000)}, ensure_ascii=True), flush=True)
        return 0
    except WorkerError as error:
        print(json.dumps({"ok": False, "error": {"code": error.code, "message": MESSAGES[error.code]}}), flush=True)
        return 2
    except Exception:
        print(json.dumps({"ok": False, "error": {"code": "transcription_failed", "message": MESSAGES["transcription_failed"]}}), flush=True)
        return 3


if __name__ == "__main__":
    sys.exit(main())
