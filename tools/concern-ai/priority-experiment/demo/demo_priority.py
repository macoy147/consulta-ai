"""Offline manual exhibition demo of the frozen Stanford priority baseline."""
import argparse
import contextlib
import hashlib
import importlib.metadata
import json
import math
import os
from pathlib import Path
import sys

sys.dont_write_bytecode = True
HERE = Path(__file__).resolve().parent
WORKSPACE = HERE.parents[3]
REFERENCE = HERE.parent / "local-validation/frozen-baseline.json"
REFERENCE_SHA = "39fe05766e9ee6a48de7f8c98120237ab76883d88b3c85a679493eb840dfad5c"
ADAPTER_SHA = "293c824fd51146b3a57757ec6272082446383ab787a573fcb75e2793ce915047"
NAMES = ("Low", "Moderate", "High")
NOTICES = (
    "Experimental AI faculty-attention recommendation; human validation is required.",
    "Urgent is outside this classifier and remains a separate human-reviewed escalation state.",
    "Research/exhibition demo only; no production integration or validated UCLM accuracy.",
    "Softmax probabilities are uncalibrated model scores, not verified confidence.",
)


class IntegrityError(ValueError):
    pass


def file_sha256(path):
    digest = hashlib.sha256()
    with path.open("rb") as stream:
        for chunk in iter(lambda: stream.read(1024 * 1024), b""):
            digest.update(chunk)
    return digest.hexdigest()


def verify_reference(reference_path=REFERENCE, workspace=WORKSPACE, expected_reference_sha=REFERENCE_SHA):
    if file_sha256(reference_path) != expected_reference_sha:
        raise IntegrityError("Frozen reference changed. Refusing a different research baseline.")
    reference = json.loads(reference_path.read_text(encoding="utf-8"))
    if (reference["baseline_id"] != "stanford-baseline-epoch-2"
            or reference["model_id"] != "FacebookAI/xlm-roberta-base"
            or reference["revision"] != "e73636d4f797dec63c3081bb6ed5c7b0bb3f2089"
            or reference["max_length"] != 256
            or reference["label_mapping"] != {"0": "Low", "1": "Moderate", "2": "High"}
            or reference["checkpoint_directory"] != ".tmp/priority-model-experiment/baseline/best-checkpoint"
            or reference["pretrained_directory"] != ".tmp/priority-model-experiment/pretrained"):
        raise IntegrityError("Unexpected model, checkpoint, labels or sequence length.")
    adapter = reference["checkpoint_directory"] + "/adapter_model.safetensors"
    if not any(item["path"] == adapter and item["sha256"] == ADAPTER_SHA for item in reference["files"]):
        raise IntegrityError("The selected Stanford adapter fingerprint differs.")
    model_root = (workspace / ".tmp/priority-model-experiment").resolve()
    for item in reference["files"]:
        path = (workspace / item["path"]).resolve()
        if not path.is_relative_to(model_root) or not path.is_file():
            raise IntegrityError("A frozen model file is missing or outside its directory.")
        if path.stat().st_size != item["bytes"] or file_sha256(path) != item["sha256"]:
            raise IntegrityError("Frozen file changed: " + item["path"])
    return reference


def require_text(text):
    if not isinstance(text, str) or not text.strip():
        raise ValueError("Concern text must not be empty.")
    return text


def make_result(probabilities, token_count, files_verified):
    if (len(probabilities) != 3 or any(not math.isfinite(value) or not 0 <= value <= 1 for value in probabilities)
            or not math.isclose(sum(probabilities), 1, abs_tol=1e-5)):
        raise ValueError("Model did not return valid Low/Moderate/High probabilities.")
    if type(token_count) is not int or token_count < 1:
        raise ValueError("Invalid token count.")
    index = max(range(3), key=lambda i: probabilities[i])
    return {"predicted_priority": NAMES[index], "probabilities": dict(zip(NAMES, probabilities)),
            "token_count": token_count, "max_length": 256, "truncated": token_count > 256,
            "frozen_hashes_matched": True, "frozen_files_verified": files_verified,
            "notices": list(NOTICES)}


def install_offline_guard():
    """No network/database access or application/model writes in this process."""
    protected = tuple((WORKSPACE / name).resolve() for name in
        ("app", "bootstrap", "config", "database", "resources", "routes", "storage"))
    def guard(event, args):
        if event in ("socket.connect", "sqlite3.connect"):
            raise RuntimeError("The demo prohibits network and database connections.")
        if event == "open" and isinstance(args[0], (str, bytes, os.PathLike)):
            path = Path(os.fsdecode(args[0])).resolve()
            if path.name.startswith(".env") or any(path == folder or path.is_relative_to(folder) for folder in protected):
                raise RuntimeError("The demo cannot access application configuration or private storage.")
            mode, flags = args[1], args[2]
            writing = isinstance(mode, str) and any(character in mode for character in "wax+")
            writing = writing or bool(flags & (os.O_WRONLY | os.O_RDWR | os.O_CREAT | os.O_TRUNC | os.O_APPEND))
            if writing and path.is_relative_to(WORKSPACE.resolve()):
                raise RuntimeError("The demo is read-only and does not save concerns or predictions.")
    sys.addaudithook(guard)


class FrozenPriorityModel:
    def __init__(self):
        reference = verify_reference()
        os.environ.update(HF_HUB_OFFLINE="1", TRANSFORMERS_OFFLINE="1", HF_HUB_DISABLE_IMPLICIT_TOKEN="1",
            HF_HUB_DISABLE_TELEMETRY="1", DO_NOT_TRACK="1", TOKENIZERS_PARALLELISM="false", PYTHONDONTWRITEBYTECODE="1",
            HF_HOME=str(WORKSPACE / ".tmp/priority-model-experiment/hf-cache"))
        for package, expected in reference["environment"]["packages"].items():
            try:
                installed = importlib.metadata.version(package)
            except importlib.metadata.PackageNotFoundError as error:
                raise RuntimeError("Use the existing experiment Python environment; missing dependency: " + package) from error
            if installed != expected:
                raise RuntimeError("Use the existing experiment environment; version mismatch: " + package)
        install_offline_guard()
        import torch
        from transformers import AutoModelForSequenceClassification, AutoTokenizer
        from transformers.utils import logging
        from peft import PeftModel
        torch.set_num_threads(4)
        torch.manual_seed(reference["seed"])
        self.torch = torch
        self.device = torch.device("cuda" if torch.cuda.is_available() else "cpu")
        self.tokenizer = AutoTokenizer.from_pretrained(str(WORKSPACE / reference["pretrained_directory"]),
            local_files_only=True, token=False, use_fast=True)
        verbosity = logging.get_verbosity()
        try:
            # The temporary base classification head is replaced by the pinned trained head.
            logging.set_verbosity_error()
            base = AutoModelForSequenceClassification.from_pretrained(str(WORKSPACE / reference["pretrained_directory"]),
                local_files_only=True, token=False, use_safetensors=True, num_labels=3,
                id2label=dict(enumerate(NAMES)), label2id={name: i for i, name in enumerate(NAMES)}, attn_implementation="sdpa")
            self.model = PeftModel.from_pretrained(base, str(WORKSPACE / reference["checkpoint_directory"]),
                local_files_only=True, is_trainable=False).to(self.device)
        finally:
            logging.set_verbosity(verbosity)
        self.model.requires_grad_(False)
        self.model.eval()

    def predict(self, text):
        text = require_text(text)
        reference = verify_reference()  # Refuse disk changes even during an interactive session.
        full_tokens = self.tokenizer(text, truncation=False, verbose=False)["input_ids"]
        inputs = self.tokenizer(text, truncation=True, max_length=256, return_tensors="pt")
        inputs = {name: value.to(self.device) for name, value in inputs.items()}
        cast = self.torch.amp.autocast("cuda", dtype=self.torch.float16) if self.device.type == "cuda" else contextlib.nullcontext()
        with self.torch.inference_mode(), cast:
            logits = self.model(**inputs).logits
        probabilities = logits.float().softmax(-1)[0].cpu().tolist()
        result = make_result(probabilities, len(full_tokens), len(reference["files"]))
        result["device"] = str(self.device)
        return result


def display(result):
    print(f"\nPredicted priority: {result['predicted_priority']}")
    print("Probabilities (uncalibrated softmax scores):")
    for name in NAMES:
        print(f"  {name:8s}: {100 * result['probabilities'][name]:.2f}%")
    print(f"Token count: {result['token_count']} including special tokens; maximum used: 256")
    print("Input truncated: " + ("yes" if result["truncated"] else "no"))
    print(f"Frozen hashes: matched ({result['frozen_files_verified']} files); device: {result['device']}")
    for notice in NOTICES:
        print(notice)


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--text", help="Predict one concern; interactive mode avoids command-line text history")
    parser.add_argument("--json", action="store_true", help="JSON on stdout for --text; never saves a file")
    args = parser.parse_args(argv)
    if args.json and args.text is None:
        parser.error("--json requires --text")
    try:
        if args.text is not None:
            require_text(args.text)  # Reject before dependency loading or model access.
            result = FrozenPriorityModel().predict(args.text)
            print(json.dumps(result, indent=2)) if args.json else display(result)
            return 0
        print("Offline frozen priority research demo. One concern per line; /quit exits.")
        for notice in NOTICES:
            print(notice)
        model = None
        while True:
            try:
                text = input("\nConcern: ")
            except EOFError:
                return 0
            if text.strip().lower() in ("/quit", "/exit"):
                return 0
            try:
                require_text(text)
            except ValueError as error:
                print(str(error))
                continue
            if model is None:
                print("Verifying frozen files and loading the local model...")
                model = FrozenPriorityModel()
            display(model.predict(text))
            text = ""  # No history list, file output, dataset writing or application storage.
    except KeyboardInterrupt:
        print("\nDemo closed.")
        return 0
    except (OSError, ValueError, RuntimeError, ImportError, KeyError) as error:
        print(f"Demo stopped: {error}", file=sys.stderr)
        return 2


if __name__ == "__main__":
    sys.exit(main())
