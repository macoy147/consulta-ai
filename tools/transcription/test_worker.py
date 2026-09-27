"""Bounded private tests, no downloads or actual model needed."""
import contextlib
import hashlib
import io
import json
import os
from pathlib import Path
import struct
import unittest
from unittest.mock import patch
from types import SimpleNamespace
import uuid
import numpy as np
import worker

ROOT = Path(__file__).resolve().parent

def chunk(kind, body):
    return kind + struct.pack("<I", len(body)) + body + (b"\0" if len(body) % 2 else b"")

def wav(samples=None, channels=1, rate=16000, encoding=1, bits=16, block=None, byte_rate=None, chunks=None):
    align = channels * 2 if block is None else block
    fmt = struct.pack("<HHIIHH", encoding, channels, rate, rate * align if byte_rate is None else byte_rate, align, bits)
    audio = np.array([0, 32767, -32768, 1] if samples is None else samples, dtype="<i2").tobytes()
    body = b"WAVE" + (chunk(b"fmt ", fmt) + chunk(b"data", audio) if chunks is None else chunks)
    return b"RIFF" + struct.pack("<I", len(body)) + body

def good(text="The meeting was not cancelled.", **updates):
    result = {"text": text, "complete": True, "tokens": 12, "no_speech_probability": .001,
              "language": "en", "english_probability": .99, "mean_log_probability": -.15, "compression_ratio": 1.1}
    return result | updates

class BoundaryTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        # Keep tiny generated evidence ignored; no recursive deletion or shared temp location.
        output = Path(os.environ.get("TRANSCRIPTION_TEST_OUTPUT", ROOT.parents[1] / "storage/app/private/transcription-tests"))
        cls.directory = output / ("unit-fixtures-" + uuid.uuid4().hex)
        cls.directory.mkdir(parents=True)

    def write(self, contents, name="recording.wav"):
        file = self.directory / name
        file.write_bytes(contents)
        return file

    def error(self, expected, callback):
        with self.assertRaises(worker.WorkerError) as caught:
            callback()
        self.assertEqual(expected, caught.exception.code)

    def test_pcm_mono_and_stereo_preserve_sample_values(self):
        samples, meta = worker.load_audio(self.write(wav()))
        self.assertEqual({"frames": 4, "channels": 1, "sample_rate": 16000}, meta)
        np.testing.assert_allclose(samples, [0, 32767 / 32768, -1, 1 / 32768])
        samples, meta = worker.load_audio(self.write(wav([32767, 32767, -32768, 32767], channels=2)))
        self.assertEqual(2, meta["frames"])
        np.testing.assert_allclose(samples, [32767 / 32768, -.5 / 32768])

    def test_unknown_bounded_riff_chunk_and_pcm_extension_are_supported(self):
        fmt = struct.pack("<HHIIHHH", 1, 1, 16000, 32000, 2, 16, 0)
        contents = chunk(b"JUNK", b"abc") + chunk(b"fmt ", fmt) + chunk(b"data", b"\0\0")
        self.assertEqual(1, worker.load_audio(self.write(wav(chunks=contents)))[1]["frames"])

    def test_only_approved_rate_bit_depth_channels_encoding(self):
        for values in [{"rate": 44100}, {"rate": 48000}, {"channels": 3}, {"encoding": 3}, {"encoding": 65534}, {"bits": 8}]:
            with self.subTest(values=values):
                self.error("unsupported_audio", lambda: worker.load_audio(self.write(wav(**values))))

    def test_invalid_container_and_inconsistent_frame_metadata(self):
        base = wav()
        for contents in [base + b"x", base[:-1], b"RIFX" + base[4:], base[:8] + b"MP3!" + base[12:],
                         wav(block=4), wav(byte_rate=2), wav(samples=[]), wav(channels=2, samples=[1]),
                         base[:16] + struct.pack("<I", 2**32 - 1) + base[20:]]:
            with self.subTest(size=len(contents)):
                self.error("invalid_audio", lambda: worker.load_audio(self.write(contents)))

    def test_duplicate_missing_out_of_order_and_excessive_chunks_fail(self):
        fmt = chunk(b"fmt ", struct.pack("<HHIIHH", 1, 1, 16000, 32000, 2, 16))
        data = chunk(b"data", b"\0\0")
        for chunks in [fmt + fmt + data, fmt + data + data, data + fmt, fmt, data,
                       fmt + chunk(b"JUNK", b"\0\0") * 31 + data]:
            with self.subTest(chunk_bytes=len(chunks)):
                self.error("invalid_audio", lambda: worker.load_audio(self.write(wav(chunks=chunks))))

    def test_byte_limit_and_exact_duration_boundary(self):
        self.error("audio_too_large", lambda: worker.load_audio(self.write(b"x" * (worker.MAX_BYTES + 1))))
        values = np.zeros(worker.RATE * worker.MAX_SECONDS, dtype="<i2")
        self.assertEqual(worker.RATE * worker.MAX_SECONDS, worker.load_audio(self.write(wav(values)))[1]["frames"])
        self.error("audio_too_large", lambda: worker.load_audio(self.write(wav(np.append(values, 0)))))

    def test_format_does_not_depend_on_extension(self):
        self.assertEqual(4, worker.load_audio(self.write(wav(), "not-audio.bin"))[1]["frames"])
        self.error("invalid_audio", lambda: worker.load_audio(self.write(b"not a WAV" * 10, "pretend.wav")))

    def test_silence_rejects_without_model_and_does_not_invent_text(self):
        for samples in [np.zeros(96000, np.float32), np.full(96000, .0001, np.float32)]:
            with patch.object(worker, "LocalModel", side_effect=AssertionError("Model must not load")):
                self.error("no_speech", lambda: worker.transcribe(samples, lambda: worker.LocalModel(None, 2)))

    def test_short_spike_is_not_accepted_as_speech(self):
        source = np.zeros(96000, np.float32)
        source[1000:1100] = .8
        self.assertTrue(worker.acoustic_state(source)["silent"])

    def test_long_unbroken_nonsilent_window_is_rejected(self):
        self.error("unclear_audio", lambda: worker.source_windows(np.full(31 * worker.RATE, .1, np.float32)))

    def test_source_windows_cover_every_sample_once_up_to_180_seconds(self):
        samples = np.tile(np.concatenate([np.full(worker.RATE * 8, .05), np.zeros(worker.RATE * 2)]), 18)
        windows = worker.source_windows(samples)
        self.assertEqual(0, windows[0][0])
        self.assertEqual(len(samples), windows[-1][1])
        self.assertEqual(len(samples), sum(end - start for start, end in windows))
        self.assertTrue(all(0 < end - start <= 30 * worker.RATE for start, end in windows))
        self.assertTrue(all(left[1] == right[0] for left, right in zip(windows, windows[1:])))

    def test_repeated_real_utterance_is_retained_in_full(self):
        source = np.tile(np.concatenate([np.full(worker.RATE * 8, .05), np.zeros(worker.RATE * 2)]), 7)
        class Model:
            def transcribe(self, segment):
                return good("We did not change the grade.")
        text, chunks = worker.transcribe(source, Model)
        self.assertGreater(len(chunks), 1)
        self.assertEqual(len(chunks), text.count("We did not change the grade."))
        self.assertEqual(round(len(source) * 1000 / worker.RATE), chunks[-1]["end_ms"])

    def test_uncertain_later_chunk_rejects_whole_result(self):
        source = np.tile(np.concatenate([np.full(worker.RATE * 8, .05), np.zeros(worker.RATE * 2)]), 7)
        class Model:
            index = 0
            def transcribe(self, segment):
                self.index += 1
                return good() if self.index == 1 else good(no_speech_probability=.95)
        self.error("unclear_audio", lambda: worker.transcribe(source, Model))

    def test_silent_middle_window_has_explicit_coverage_not_hallucinated_text(self):
        source = np.concatenate([np.full(worker.RATE * 2, .05), np.zeros(worker.RATE * 80), np.full(worker.RATE * 2, .05)])
        class Model:
            def transcribe(self, segment):
                return good()
        text, chunks = worker.transcribe(source, Model)
        self.assertTrue(any(row["status"] == "silence" and row["text"] == "" for row in chunks))
        self.assertEqual(84000, chunks[-1]["end_ms"])
        self.assertEqual(2, text.count("The meeting was not cancelled."))

    def test_output_length_is_rejected_never_truncated(self):
        class Model:
            def transcribe(self, segment):
                return good("x" * (worker.MAX_TEXT + 1))
        self.error("too_much_text", lambda: worker.transcribe(np.full(16000, .05), Model))

    def test_uncertain_nonenglish_repetitive_or_unfinished_generation_fails(self):
        cases = [("too_much_text", {"complete": False}), ("too_much_text", {"tokens": worker.MAX_TOKENS}),
                 ("unclear_audio", {"no_speech_probability": .61}), ("unsupported_language", {"language": "tl"}),
                 ("unsupported_language", {"english_probability": .59}), ("unclear_audio", {"mean_log_probability": -1.1}),
                 ("unclear_audio", {"mean_log_probability": float("nan")}), ("unclear_audio", {"compression_ratio": 2.5}),
                 ("unclear_audio", {"text": ""})]
        for code, updates in cases:
            with self.subTest(updates=updates):
                self.error(code, lambda: worker.accept_generation(good(**updates)))

    def make_manifest(self):
        directory = self.directory / ("model-" + uuid.uuid4().hex)
        directory.mkdir()
        entries = []
        for name in worker.REQUIRED_FILES:
            data = b"synthetic boundary fixture: " + name.encode("ascii")
            (directory / name).write_bytes(data)
            entries.append({"name": name, "bytes": len(data), "sha256": hashlib.sha256(data).hexdigest()})
        manifest = {"model_id": worker.MODEL, "revision": worker.REVISION, "files": entries}
        path = directory / "manifest.json"
        path.write_text(json.dumps(manifest), encoding="utf-8")
        return directory, path, manifest

    def test_manifest_requires_exact_pinned_identity_and_file_set(self):
        for mutation in [lambda m: [], lambda m: m | {"revision": "main"}, lambda m: m | {"model_id": "other"},
                         lambda m: m | {"files": m["files"][:-1]}, lambda m: m | {"files": [None] * 11},
                         lambda m: m | {"files": m["files"][:-1] + [m["files"][0]]}]:
            directory, path, manifest = self.make_manifest()
            path.write_text(json.dumps(mutation(manifest)), encoding="utf-8")
            self.error("model_unavailable", lambda: worker.validate_model(directory, path))

    def test_manifest_checks_every_byte_and_hash_before_loading(self):
        directory, path, manifest = self.make_manifest()
        self.assertEqual(manifest, worker.validate_model(directory, path))
        filename = directory / "config.json"
        filename.write_bytes(b"x" * filename.stat().st_size)
        self.error("model_unavailable", lambda: worker.validate_model(directory, path))

    def test_nospeech_uses_pinned_huggingface_token_not_unknown_eos_alias(self):
        class Tokenizer:
            def get_vocab(self):
                return {"<|nocaptions|>": 50362, "<|endoftext|>": 50257}
        self.assertEqual(50362, worker.no_speech_token_id(Tokenizer(), SimpleNamespace(no_timestamps_token_id=50363)))
        self.error("model_unavailable", lambda: worker.no_speech_token_id(Tokenizer(), SimpleNamespace(no_timestamps_token_id=50364)))

    def test_cli_does_not_allow_prompts_language_threads_or_unknown_options(self):
        for extra in [["--prompt", "private transcript"], ["--language", "tl"], ["--threads", "8"], ["--help"]]:
            stdout = io.StringIO()
            with contextlib.redirect_stdout(stdout):
                code = worker.main(["--audio", "private path", "--model-dir", "m", "--manifest", "a"] + extra)
            self.assertEqual(2, code)
            self.assertEqual("invalid_arguments", json.loads(stdout.getvalue())["error"]["code"])
            self.assertNotIn("private", stdout.getvalue())

    def test_unexpected_library_errors_never_echo_source_paths_or_transcript(self):
        source = self.write(wav(np.full(16000, 5000)))
        stdout, stderr = io.StringIO(), io.StringIO()
        with contextlib.redirect_stdout(stdout), contextlib.redirect_stderr(stderr), patch.object(worker, "validate_model"), \
             patch.object(worker, "LocalModel", side_effect=RuntimeError("PRIVATE_SOURCE_PATH secret transcript")):
            code = worker.main(["--audio", str(source), "--model-dir", "private model", "--manifest", "private manifest"])
        self.assertEqual(3, code)
        self.assertEqual("transcription_failed", json.loads(stdout.getvalue())["error"]["code"])
        self.assertEqual("", stderr.getvalue())
        self.assertNotIn("PRIVATE_SOURCE_PATH", stdout.getvalue())
        self.assertNotIn("secret transcript", stdout.getvalue())

if __name__ == "__main__":
    unittest.main(verbosity=2)
