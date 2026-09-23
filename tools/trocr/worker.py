"""Bounded local CPU TrOCR inference with no runtime downloads or OCR fallback."""
import argparse
import contextlib
import hashlib
import json
import logging
import os
from pathlib import Path
import sys
import time
import warnings

MODEL = "microsoft/trocr-small-printed"
REVISION = "04e994ab854b0089d4929f48c2b4dbe2ce78a340"
MAX_PIXELS = 24_000_000
MAX_BYTES = 8 * 1024 * 1024
MAX_REGIONS = 120
MAX_NEW_TOKENS = 96
REQUIRED_FILES = ("config.json", "generation_config.json", "model.safetensors",
                  "preprocessor_config.json", "sentencepiece.bpe.model",
                  "special_tokens_map.json", "tokenizer_config.json")


class WorkerError(Exception):
    def __init__(self, code, message):
        self.code, self.message = code, message


def validate_model(path):
    try:
        manifest = json.loads((path / "consulta-model.json").read_text(encoding="utf-8"))
        if manifest.get("model") != MODEL or manifest.get("revision") != REVISION:
            raise ValueError()
        files = manifest.get('files')
        if not isinstance(files, dict):
            raise ValueError()
        for name in REQUIRED_FILES:
            entry = files.get(name, {})
            filename = path / name
            if not filename.is_file() or filename.stat().st_size < 1 or filename.stat().st_size != entry.get('bytes'):
                raise ValueError()
            with filename.open('rb') as source:
                if hashlib.file_digest(source, 'sha256').hexdigest() != entry.get('sha256'):
                    raise ValueError()
        return manifest
    except (OSError, ValueError, TypeError):
        raise WorkerError("model_unavailable", "The local TrOCR model is unavailable.") from None


def load_image(path):
    from PIL import Image, ImageOps, UnidentifiedImageError
    Image.MAX_IMAGE_PIXELS = MAX_PIXELS
    try:
        if not path.is_file() or path.stat().st_size > MAX_BYTES:
            raise WorkerError("invalid_image", "Choose a JPG, PNG or WebP image up to 8 MB.")
        with warnings.catch_warnings():
            warnings.simplefilter("error", Image.DecompressionBombWarning)
            with Image.open(path) as source:
                if source.format not in ("JPEG", "PNG", "WEBP"):
                    raise WorkerError("invalid_image", "Choose a JPG, PNG or WebP image.")
                if source.width * source.height > MAX_PIXELS or max(source.size) > 12000:
                    raise WorkerError("image_too_large", "The image exceeds the size limit.")
                if getattr(source, "n_frames", 1) != 1:
                    raise WorkerError("invalid_image", "Choose a single-frame image.")
                return ImageOps.exif_transpose(source).convert("RGB")
    except (Image.DecompressionBombWarning, Image.DecompressionBombError):
        raise WorkerError("image_too_large", "The image exceeds the size limit.") from None
    except (OSError, ValueError, UnidentifiedImageError):
        raise WorkerError("invalid_image", "The image could not be opened.") from None


def runs(values, max_gap=0):
    """Inclusive-start/exclusive-end runs, merging only small internal gaps."""
    result = []
    start = last = None
    for index, value in enumerate(values):
        if value:
            if start is None:
                start = index
            elif index - last - 1 > max_gap:
                result.append((start, last + 1))
                start = index
            last = index
    if start is not None:
        result.append((start, last + 1))
    return result


def segment(image):
    import numpy as np
    gray = np.asarray(image.convert("L"))
    ink = gray < 140
    # Rule lines are structural marks, not text. Pale table borders are already excluded.
    ink[ink.sum(axis=1) > image.width * .65, :] = False
    for column in np.flatnonzero(ink.sum(axis=0) > image.height * .50):
        for top, bottom in runs(ink[:, column]):
            if bottom - top > image.height * .50:
                ink[top:bottom, column] = False
    regions = []
    for row, (top, bottom) in enumerate(runs(ink.sum(axis=1) >= 2, max_gap=2)):
        height = bottom - top
        if height < 5:
            continue
        columns = ink[top:bottom].sum(axis=0) > 0
        cells = runs(columns, max_gap=max(12, int(height * 1.4)))
        pieces = [piece for left, right in cells for piece in split_wide_text(columns, left, right, height)]
        for left, right in pieces:
            if right - left < 2 or int(ink[top:bottom, left:right].sum()) < 8:
                continue
            pad = max(3, int(height * .18))
            x, y = max(0, left - pad), max(0, top - pad)
            right, bottom_pad = min(image.width, right + pad), min(image.height, bottom + pad)
            regions.append({"bbox": [x, y, right - x, bottom_pad - y], "row": row})
    if not regions:
        raise WorkerError("no_text", "No readable text lines were found.")
    if len(regions) > MAX_REGIONS:
        raise WorkerError("too_many_lines", "The image contains too many text regions. Crop one page and try again.")
    return regions


def split_wide_text(columns, left, right, height):
    """Split long lines at visible word gaps before square model resizing."""
    if right - left <= height * 12:
        return [(left, right)]
    gaps = [(left + a, left + b) for a, b in runs(~columns[left:right])
            if b - a >= max(2, round(height * .25))
            and a > height * 2 and right - left - b > height * 2]
    if not gaps:
        return [(left, right)]
    a, b = min(gaps, key=lambda gap: abs((gap[0] + gap[1]) / 2 - (left + right) / 2))
    return split_wide_text(columns, left, a, height) + split_wide_text(columns, b, right, height)


def supplied_regions(path, image):
    try:
        if path.stat().st_size > 20000:
            raise ValueError()
        boxes = json.loads(path.read_text(encoding="utf-8"))
        if not isinstance(boxes, list) or not 1 <= len(boxes) <= MAX_REGIONS:
            raise ValueError()
        regions = []
        for index, box in enumerate(boxes):
            if not isinstance(box, list) or len(box) != 4 or any(type(n) is not int for n in box):
                raise ValueError()
            x, y, width, height = box
            if x < 0 or y < 0 or width < 2 or height < 5 or x + width > image.width or y + height > image.height:
                raise ValueError()
            regions.append({"bbox": box, "row": index})
        return regions
    except (OSError, ValueError, TypeError):
        raise WorkerError("invalid_regions", "The text regions are invalid.") from None


def prepare_crops(crops, profile="standard"):
    from PIL import ImageOps
    if profile == "standard":
        # Preserve the established Student preprocessing exactly.
        return [ImageOps.expand(crop, border=max(4, round(crop.height * .6)), fill="white") for crop in crops]
    if profile == "teaching-load":
        # Teaching-load crops already have segmentation margins. Binarization
        # improves the measured printed Faculty tables without inserting text.
        return [crop.convert("L").point(lambda value: 255 if value > 160 else 0).convert("RGB") for crop in crops]
    raise WorkerError("invalid_arguments", "The OCR request is invalid.")


def infer(image, regions, model_dir, threads, profile="standard"):
    # Enforce offline behavior even when inherited process settings permit networking.
    os.environ.update({"HF_HUB_OFFLINE": "1", "TRANSFORMERS_OFFLINE": "1",
                       "HF_HUB_DISABLE_TELEMETRY": "1", "TOKENIZERS_PARALLELISM": "false"})
    import torch
    from transformers import TrOCRProcessor, VisionEncoderDecoderModel
    from transformers.utils import logging as transformers_logging
    transformers_logging.set_verbosity_error()
    torch.set_num_threads(threads)
    torch.set_num_interop_threads(1)
    processor = TrOCRProcessor.from_pretrained(str(model_dir), local_files_only=True, trust_remote_code=False, use_fast=False)
    model = VisionEncoderDecoderModel.from_pretrained(
        str(model_dir), local_files_only=True, trust_remote_code=False, use_safetensors=True,
        attn_implementation="eager"
    ).to("cpu").eval()
    lines = []
    with torch.inference_mode():
        for offset in range(0, len(regions), 4):
            chunk = regions[offset:offset + 4]
            crops = [image.crop((r["bbox"][0], r["bbox"][1], r["bbox"][0] + r["bbox"][2],
                                 r["bbox"][1] + r["bbox"][3])) for r in chunk]
            crops = prepare_crops(crops, profile)
            pixels = processor(images=crops, return_tensors="pt").pixel_values
            ids = model.generate(pixels, max_new_tokens=MAX_NEW_TOKENS, num_beams=1, do_sample=False, use_cache=True)
            ensure_complete_generation(ids.tolist(), model.generation_config.eos_token_id)
            texts = processor.batch_decode(ids, skip_special_tokens=True)
            for region, raw in zip(chunk, texts):
                text = " ".join(raw.split()).strip()
                lines.append({"text": text, "bbox": region["bbox"], "row": region["row"]})
    if not any(line["text"] for line in lines):
        raise WorkerError("no_text", "No readable text was recognized.")
    rows = {}
    for line in lines:
        rows.setdefault(line["row"], []).append(line["text"])
    text = "\n".join(" ".join(cells) for cells in rows.values())
    if len(text) > 30000:
        raise WorkerError("too_much_text", "The recognized text exceeds the limit.")
    return text, lines


def ensure_complete_generation(sequences, eos_token):
    # The decoder-start token can equal EOS, so only completion tokens count.
    end_tokens = set(eos_token if isinstance(eos_token, list) else [eos_token])
    if any(not any(token in end_tokens for token in sequence[1:]) for sequence in sequences):
        raise WorkerError('too_much_text', 'A text region exceeded the recognition limit. Choose a clearer image.')


class SafeParser(argparse.ArgumentParser):
    def error(self, message):
        raise WorkerError("invalid_arguments", "The OCR request is invalid.")


def main(argv=None):
    started = time.monotonic()
    try:
        parser = SafeParser(add_help=False)
        parser.add_argument("--image", required=True)
        parser.add_argument("--model-dir", required=True)
        parser.add_argument("--boxes")
        parser.add_argument("--threads", type=int, default=2)
        parser.add_argument("--profile", choices=("standard", "teaching-load"), default="standard")
        args = parser.parse_args(argv)
        if args.threads not in (1, 2, 3, 4):
            raise WorkerError("invalid_arguments", "The OCR request is invalid.")
        model_dir = Path(args.model_dir)
        validate_model(model_dir)
        image = load_image(Path(args.image))
        regions = supplied_regions(Path(args.boxes), image) if args.boxes else segment(image)
        # Libraries can emit warnings; private image paths/text must never enter server logs.
        with open(os.devnull, "w") as discard, contextlib.redirect_stderr(discard), contextlib.redirect_stdout(discard):
            logging.disable(logging.CRITICAL)
            text, lines = infer(image, regions, model_dir, args.threads, args.profile)
        output = {"ok": True, "engine": "trocr", "model": MODEL, "revision": REVISION,
                  "text": text, "lines": lines, "elapsed_ms": round((time.monotonic() - started) * 1000)}
        print(json.dumps(output, ensure_ascii=True), flush=True)
        return 0
    except WorkerError as error:
        print(json.dumps({"ok": False, "error": {"code": error.code, "message": error.message}}), flush=True)
        return 2
    except Exception:
        print(json.dumps({"ok": False, "error": {"code": "recognition_failed", "message": "TrOCR could not read this image."}}), flush=True)
        return 3


if __name__ == "__main__":
    sys.exit(main())
