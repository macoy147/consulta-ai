"""One offline, bounded concern analysis per process; stdin/stdout contain JSON."""
import argparse
import gc
import hashlib
import json
import math
import os
from pathlib import Path
import re
import sys
import unicodedata

from model_spec import CONVERTED_SENTIMENT, MODELS, runtime_files

MAX_INPUT_BYTES = 32768
MAX_TOKENS = 512
CATEGORIES = {
    "subject_consultation": "help with a course assignment or lesson",
    "academic_advising": "choosing courses and planning graduation",
    "policy_exception": "requesting an exception to school policy",
    "student_welfare": "personal welfare or emotional support",
    "general_consultation": "general campus information",
}
SEMANTIC_CATEGORIES = {
    "academic": "understanding course content or completing coursework",
    "attendance": "absence, lateness, or attending classes",
    "behavioral": "student conduct, disruptive behavior, or discipline",
    "advising": "choosing courses, enrollment planning, or graduation requirements",
    "performance": "low grades, failed assessments, or improving academic performance",
    "welfare": "personal wellbeing, bullying, harassment, or emotional support",
    "referral": "requesting or arranging a referral to another support professional or office",
    "other": "general campus information or services",
}
PROFILES = {"routing-v1": CATEGORIES, "semantic-v1": SEMANTIC_CATEGORIES}
SENTIMENTS = ("negative", "neutral", "positive")


class InvalidInput(ValueError):
    pass


class InvalidModel(ValueError):
    pass


def unique_object(pairs):
    result = {}
    for key, value in pairs:
        if key in result:
            raise InvalidInput("Duplicate JSON key.")
        result[key] = value
    return result


def read_input(stream):
    raw = stream.read(MAX_INPUT_BYTES + 1)
    if len(raw) > MAX_INPUT_BYTES:
        raise InvalidInput("Input too large.")
    try:
        payload = json.loads(raw.decode("utf-8"), object_pairs_hook=unique_object)
    except (ValueError, UnicodeError) as error:
        raise InvalidInput("Invalid JSON.") from error
    if not isinstance(payload, dict) or set(payload) != {"title", "description"}:
        raise InvalidInput("Invalid fields.")
    for name, maximum in (("title", 180), ("description", 5000)):
        value = payload[name]
        if not isinstance(value, str) or len(value) > maximum:
            raise InvalidInput("Invalid text length.")
        if any(unicodedata.category(char) in {"Cc", "Cs"} and char not in "\r\n\t" for char in value):
            raise InvalidInput("Invalid text character.")
    if not payload["description"].strip():
        raise InvalidInput("Description required.")
    return payload


def file_sha256(path):
    value = hashlib.sha256()
    with path.open("rb") as source:
        while chunk := source.read(1024 * 1024):
            value.update(chunk)
    return value.hexdigest()


def verify_models(root):
    root = Path(root).resolve(strict=True)
    manifest_path = root / "manifest.json"
    if not manifest_path.is_file() or manifest_path.is_symlink() or manifest_path.stat().st_size > 65536:
        raise InvalidModel("Missing manifest.")
    manifest = json.loads(manifest_path.read_text(encoding="utf-8"), object_pairs_hook=unique_object)
    if manifest.get("schema_version") != 1 or set(manifest.get("models", {})) != set(MODELS):
        raise InvalidModel("Invalid manifest.")
    for kind, expected in MODELS.items():
        model = manifest["models"][kind]
        directory = root / kind
        if directory.is_symlink() or directory.resolve() != root / kind:
            raise InvalidModel("Invalid model directory.")
        if model.get("id") != expected["id"] or model.get("revision") != expected["revision"]:
            raise InvalidModel("Unexpected model identity.")
        if set(model.get("files", {})) != runtime_files(kind):
            raise InvalidModel("Unexpected model files.")
        for name, metadata in model["files"].items():
            path = directory / name
            checksum = metadata.get("sha256")
            size = metadata.get("size")
            if type(size) is not int or size < 1 or not isinstance(checksum, str) or not re.fullmatch(r"[a-f0-9]{64}", checksum):
                raise InvalidModel("Invalid checksum metadata.")
            if not path.is_file() or path.is_symlink() or path.stat().st_size != size or file_sha256(path) != checksum:
                raise InvalidModel("Model integrity check failed.")
            upstream = expected["files"].get(name)
            if upstream and upstream[1] == "sha256" and (size != upstream[0] or checksum != upstream[2]):
                raise InvalidModel("Unexpected source weights.")
            if upstream and upstream[1] == "git":
                git_hash = hashlib.sha1(f"blob {size}\0".encode() + path.read_bytes()).hexdigest()
                if size != upstream[0] or git_hash != upstream[2]:
                    raise InvalidModel("Unexpected source configuration.")
            if kind == "sentiment" and name == "model.safetensors" and (size, checksum) != CONVERTED_SENTIMENT:
                raise InvalidModel("Unexpected converted weights.")
        # No alternative weights or executable model code is permitted at runtime.
        if {path.name for path in directory.iterdir()} != runtime_files(kind):
            raise InvalidModel("Unexpected local model contents.")
    conversion = manifest["models"]["sentiment"].get("conversion", {})
    source = MODELS["sentiment"]["files"]["pytorch_model.bin"]
    if conversion.get("source_file") != "pytorch_model.bin" or conversion.get("source_sha256") != source[2] or conversion.get("source_size") != source[0] or conversion.get("method") != "torch.load(weights_only=True) -> safetensors":
        raise InvalidModel("Missing conversion provenance.")
    return root, {kind: {"id": spec["id"], "revision": spec["revision"]} for kind, spec in MODELS.items()}


def probabilities(values, names):
    values = [float(value) for value in values]
    if len(values) != len(names) or any(not math.isfinite(value) or not 0 <= value <= 1 for value in values):
        raise ValueError("Invalid probabilities.")
    total = sum(values)
    if not math.isfinite(total) or total <= 0:
        raise ValueError("Invalid probabilities.")
    return {name: value / total for name, value in zip(names, values)}


def configure_offline(threads):
    for name in ("HF_HUB_OFFLINE", "TRANSFORMERS_OFFLINE", "HF_HUB_DISABLE_TELEMETRY", "HF_HUB_DISABLE_IMPLICIT_TOKEN", "DO_NOT_TRACK"):
        os.environ[name] = "1"
    os.environ["TOKENIZERS_PARALLELISM"] = "false"
    os.environ["OMP_NUM_THREADS"] = str(threads)
    os.environ["MKL_NUM_THREADS"] = str(threads)


def encoded_batch(tokenizer, texts, pairs=None):
    unbounded = tokenizer(texts, text_pair=pairs, truncation=False, add_special_tokens=True)
    truncated = any(len(tokens) > MAX_TOKENS for tokens in unbounded["input_ids"])
    encoded = tokenizer(texts, text_pair=pairs, truncation="only_first" if pairs else True,
                        max_length=MAX_TOKENS, padding=True, return_tensors="pt")
    return encoded, truncated


def analyze(payload, root, identities, threads=2, profile="routing-v1"):
    if profile not in PROFILES:
        raise InvalidInput("Invalid classification profile.")
    categories = PROFILES[profile]
    configure_offline(threads)
    import torch
    from transformers import AutoModelForSequenceClassification, AutoTokenizer
    from transformers.utils import logging
    logging.set_verbosity_error()
    torch.set_num_threads(threads)
    torch.set_num_interop_threads(1)
    text = payload["title"].strip() + "\n" + payload["description"].strip()
    options = {"local_files_only": True, "trust_remote_code": False, "token": False}
    directory = root / "classification"
    tokenizer = AutoTokenizer.from_pretrained(directory, use_fast=True, **options)
    model = AutoModelForSequenceClassification.from_pretrained(directory, use_safetensors=True, dtype=torch.float32, **options).eval()
    labels = {str(name).lower(): int(index) for index, name in model.config.id2label.items()}
    if set(labels) != {"entailment", "neutral", "contradiction"}:
        raise InvalidModel("Unexpected NLI labels.")
    encoded, truncated_classification = encoded_batch(tokenizer, [text] * len(categories),
        [f"This text is about {description}." for description in categories.values()])
    with torch.inference_mode():
        logits = model(**encoded).logits[:, labels["entailment"]]
        category_scores = probabilities(torch.softmax(logits, dim=0).tolist(), categories)
    del model, tokenizer, encoded, logits
    gc.collect()
    directory = root / "sentiment"
    tokenizer = AutoTokenizer.from_pretrained(directory, use_fast=False, **options)
    model = AutoModelForSequenceClassification.from_pretrained(directory, use_safetensors=True, dtype=torch.float32, **options).eval()
    labels = [str(model.config.id2label[index]).lower() for index in range(3)]
    if set(labels) != set(SENTIMENTS):
        raise InvalidModel("Unexpected sentiment labels.")
    # Matches the checkpoint's published mention/link normalization.
    sentiment_text = " ".join("@user" if word.startswith("@") and len(word) > 1 else "http" if word.startswith("http") else word for word in text.split())
    encoded, truncated_sentiment = encoded_batch(tokenizer, [sentiment_text])
    with torch.inference_mode():
        scores = torch.softmax(model(**encoded).logits[0], dim=0).tolist()
        sentiment_scores = probabilities(scores, labels)
    category = max(category_scores, key=category_scores.get)
    sentiment = max(sentiment_scores, key=sentiment_scores.get)
    label_key = "semantic_label" if profile == "semantic-v1" else "category_code"
    return {"engine": "local_transformers", "profile": profile, "classification": {label_key: category,
        "score": category_scores[category], "scores": category_scores},
        "sentiment": {"label": sentiment, "score": sentiment_scores[sentiment], "scores": sentiment_scores},
        "truncated": truncated_classification or truncated_sentiment, "models": identities}


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--model-directory", required=True)
    parser.add_argument("--threads", type=int, choices=range(1, 5), default=2)
    parser.add_argument("--profile", choices=tuple(PROFILES), default="routing-v1")
    args = parser.parse_args()
    try:
        payload = read_input(sys.stdin.buffer)
        root, identities = verify_models(args.model_directory)
        result = analyze(payload, root, identities, args.threads, args.profile)
        print(json.dumps(result, ensure_ascii=True, allow_nan=False))
        return 0
    except InvalidInput:
        error = "invalid_input"
    except (InvalidModel, FileNotFoundError):
        error = "model_unavailable"
    except Exception:
        error = "analysis_failed"
    # Never include exception text, paths, student text, or tokens in diagnostics.
    print(json.dumps({"error": error}), file=sys.stderr)
    return 1


if __name__ == "__main__":
    raise SystemExit(main())
