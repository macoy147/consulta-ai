"""Human-label validation framework; inference requires explicit reviewed approval."""
import argparse
from collections import Counter, defaultdict
import contextlib
import csv
from datetime import datetime
import hashlib
import importlib.metadata
import io
import json
import math
import os
from pathlib import Path
import platform
import re
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
import audit
from metrics import LABELS, NAMES, classification_metrics

ROOT = audit.WORKSPACE
LOCAL = ROOT / ".tmp/priority-local-validation"
REFERENCE = HERE / "frozen-baseline.json"
PLAN_VERSION = "consulta-local-validation-v1"
ADAPTER_SHA = "293c824fd51146b3a57757ec6272082446383ab787a573fcb75e2793ce915047"
COLUMNS = ("example_id", "concern_text", "language_style", "human_priority", "labeler_id", "labeler_role",
           "second_label", "adjudicated_label", "rationale", "source_type", "notes")
LANGUAGES = ("english", "cebuano_english", "taglish", "other")
PRIVACY_PATTERNS = (
    re.compile(r"\b[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}\b", re.I),
    re.compile(r"(?<!\d)(?:\+?63[ -]?9\d{2}|09\d{2})[ -]?\d{3}[ -]?\d{4}(?!\d)"),
    re.compile(r"\b(?:student\s*(?:id|number|no\.?)|id\s*(?:number|no\.?))\s*[:#]\s*[A-Z0-9-]{5,}", re.I),
)


class ValidationError(ValueError):
    pass


def read_json(path):
    return json.loads(path.read_text(encoding="utf-8-sig"))


def local_path(path, allow_template=False):
    value = Path(path).resolve()
    if allow_template and value == (HERE / "template.csv").resolve():
        return value
    if not value.is_relative_to(LOCAL.resolve()) or value == LOCAL.resolve():
        raise ValidationError("Populated data, approvals and outputs must stay under ignored .tmp/priority-local-validation/.")
    return value


def effective_label(row):
    """Only human-provided values can be a reference label; no inferred adjudication."""
    primary = row["human_priority"].strip()
    second = row["second_label"].strip()
    adjudicated = row["adjudicated_label"].strip()
    if primary not in LABELS or second and second not in LABELS or adjudicated and adjudicated not in LABELS:
        raise ValidationError("Only low/moderate/high human labels are supported; Urgent is outside the classifier.")
    if adjudicated and not second:
        raise ValidationError("An adjudicated label requires a recorded second human label.")
    if second and primary != second and not adjudicated:
        raise ValidationError("Human-label disagreement requires human adjudication before scoring.")
    return (adjudicated, "adjudicated_label") if adjudicated else (primary, "human_priority")


def load_dataset(path):
    path = local_path(path, allow_template=True)
    errors, warnings, records = [], [], []
    try:
        snapshot = path.read_bytes()
        with io.StringIO(snapshot.decode("utf-8-sig"), newline="") as stream:
            reader = csv.DictReader(stream, strict=True)
            header = reader.fieldnames or []
            if len(header) != len(set(header)) or set(header) != set(COLUMNS):
                raise ValidationError("CSV must have exactly the documented template columns, without duplicates.")
            for number, row in enumerate(reader, 1):
                if None in row or any(value is None for value in row.values()):
                    errors.append({"row": number, "field": "CSV", "code": "column_count_mismatch"})
                    continue
                for field in ("example_id", "concern_text", "language_style", "human_priority", "rationale", "source_type"):
                    if not row[field].strip():
                        errors.append({"row": number, "field": field, "code": "required"})
                if row["example_id"] and not re.fullmatch(r"[A-Za-z][A-Za-z0-9_-]{0,63}", row["example_id"]):
                    errors.append({"row": number, "field": "example_id", "code": "use_a_nonidentifying_alphanumeric_id"})
                if row["language_style"].strip() not in LANGUAGES:
                    errors.append({"row": number, "field": "language_style", "code": "invalid_enum"})
                if row["source_type"].strip() not in ("fictional", "deidentified"):
                    errors.append({"row": number, "field": "source_type", "code": "invalid_enum"})
                if not (row["labeler_id"].strip() or row["labeler_role"].strip()):
                    errors.append({"row": number, "field": "labeler_id_or_labeler_role", "code": "required"})
                for field, value in row.items():
                    if any(pattern.search(value) for pattern in PRIVACY_PATTERNS):
                        errors.append({"row": number, "field": field, "code": "possible_identifying_information_requires_removal"})
                try:
                    gold, gold_field = effective_label(row)
                except ValidationError as error:
                    errors.append({"row": number, "field": "human_labels", "code": str(error)})
                    gold, gold_field = None, None
                records.append({**row, "effective_human_priority": gold, "ground_truth_field": gold_field,
                                "text_sha256": hashlib.sha256(row["concern_text"].encode("utf-8")).hexdigest(), "csv_row": number})
    except (csv.Error, UnicodeError) as error:
        raise ValidationError(f"CSV decoding/parsing failed: {type(error).__name__}") from error
    for field in ("example_id", "concern_text"):
        groups = defaultdict(list)
        for row in records:
            groups[row[field]].append(row["csv_row"])
        for value, members in groups.items():
            if value.strip() and len(members) > 1:
                errors.append({"rows": members, "field": field, "code": "duplicate_id" if field == "example_id" else "duplicate_exact_text"})
    if not records:
        errors.append({"field": "dataset", "code": "empty_template_no_examples_or_labels"})
    if not 90 <= len(records) <= 150:
        warnings.append("Outside the proposed 90-150 example range; this is a coverage warning, not a reason to alter labels.")
    distribution = Counter(row["effective_human_priority"] for row in records if row["effective_human_priority"] is not None)
    if records and any(distribution[name] == 0 for name in LABELS):
        warnings.append("At least one human priority has no support; macro metrics must still include all three classes.")
    language_counts = Counter(row["language_style"].strip() for row in records)
    source_counts = Counter(row["source_type"].strip() for row in records)
    if any(language_counts[name] == 0 for name in LANGUAGES[:3]):
        warnings.append("At least one core language style has no examples; no accuracy claim can be made for an absent group.")
    return records, {"dataset_sha256": hashlib.sha256(snapshot).hexdigest(), "records": len(records),
        "errors": errors, "warnings": warnings, "human_class_distribution": {name: distribution[name] for name in LABELS},
        "language_style_distribution": {name: language_counts[name] for name in LANGUAGES},
        "source_type_distribution": {name: source_counts[name] for name in ("fictional", "deidentified")},
        "annotation_coverage": {
            "second_labels_recorded": sum(bool(row["second_label"].strip()) for row in records),
            "adjudications_recorded": sum(bool(row["adjudicated_label"].strip()) for row in records),
            "unresolved_disagreements": sum(row["human_priority"].strip() in LABELS and row["second_label"].strip() in LABELS
                and row["human_priority"].strip() != row["second_label"].strip() and not row["adjudicated_label"].strip() for row in records)},
        "ready_for_evaluation_data_checks": bool(records) and not errors,
        "model_loaded": False, "evaluation_run": False,
        "privacy_limit": "Pattern checks are incomplete and can flag benign text. Human privacy review is mandatory; no automatic anonymization or guarantee is provided."}


def validate_reference():
    reference = read_json(REFERENCE)
    if (reference["model_id"] != "FacebookAI/xlm-roberta-base" or reference["revision"] != "e73636d4f797dec63c3081bb6ed5c7b0bb3f2089"
            or reference["checkpoint_directory"] != ".tmp/priority-model-experiment/baseline/best-checkpoint"
            or reference["pretrained_directory"] != ".tmp/priority-model-experiment/pretrained" or reference["max_length"] != 256
            or reference["label_mapping"] != {"0": "Low", "1": "Moderate", "2": "High"}):
        raise ValidationError("Frozen research baseline specification differs from the approved baseline.")
    expected_adapter = ".tmp/priority-model-experiment/baseline/best-checkpoint/adapter_model.safetensors"
    if not any(item["path"] == expected_adapter and item["sha256"] == ADAPTER_SHA for item in reference["files"]):
        raise ValidationError("Approved Stanford adapter hash is missing or changed.")
    for item in reference["files"]:
        path = (ROOT / item["path"]).resolve()
        if not path.is_relative_to((ROOT / ".tmp/priority-model-experiment").resolve()) or not path.is_file():
            raise ValidationError("Frozen baseline file is missing or outside its directory.")
        if audit.sha256_file(path) != item["sha256"] or path.stat().st_size != item["bytes"]:
            raise ValidationError("Frozen baseline changed: " + item["path"])
    return reference


def overlap_check(records, reference):
    matches = []
    for item in reference["reference_datasets"]:
        path = (ROOT / item["path"]).resolve()
        if not path.is_relative_to((ROOT / ".tmp/priority-dataset-prepared").resolve()) or audit.sha256_file(path) != item["sha256"]:
            raise ValidationError("Frozen reference dataset hash/path mismatch.")
        with path.open(encoding="utf-8", newline="") as stream:
            known = {row["post_text_sha256"] for row in csv.DictReader(stream)}
        matches.extend({"row": row["csv_row"], "field": "concern_text", "code": "matches_prior_research_cohort", "cohort": path.name}
                       for row in records if row["text_sha256"] in known)
    return matches


def validate_approval(path, dataset, frozen_sha):
    approval = read_json(local_path(path))
    flags = ("labeling_plan_reviewed", "evaluation_authorized", "labels_human_supplied", "labelers_blinded_to_predictions",
             "labelers_language_competent", "privacy_review_complete", "adjudication_complete")
    if any(approval.get(name) is not True for name in flags):
        raise ValidationError("Human labeling-plan/evaluation approval is incomplete. The framework does not grant approval.")
    if (approval.get("labeling_plan_version") != PLAN_VERSION or approval.get("purpose") != "evaluation_only_not_for_training"
            or approval.get("dataset_sha256") != dataset["dataset_sha256"] or approval.get("frozen_reference_sha256") != frozen_sha):
        raise ValidationError("Approval must bind this exact dataset, labeling-plan version and frozen-reference hash.")
    if not re.fullmatch(r"[A-Za-z][A-Za-z0-9_-]{0,63}", approval.get("reviewer_id", "")):
        raise ValidationError("Use a nonidentifying reviewer alias.")
    try:
        reviewed_at = datetime.fromisoformat(approval.get("reviewed_at", ""))
        if reviewed_at.tzinfo is None:
            raise ValueError("timezone required")
    except ValueError as error:
        raise ValidationError("Approval needs an ISO timestamp with timezone.") from error
    return approval


def summarize_predictions(records, predictions):
    if len(records) != len(predictions) or not records:
        raise ValidationError("Exactly one prediction per human-labeled example is required.")
    truth, guesses, decorated = [], [], []
    for row, prediction in zip(records, predictions):
        gold, field = effective_label(row)
        probabilities = prediction["probabilities"]
        if len(probabilities) != 3 or any(not math.isfinite(value) or not 0 <= value <= 1 for value in probabilities) or not math.isclose(sum(probabilities), 1, abs_tol=1e-5):
            raise ValidationError("Invalid three-class prediction probabilities.")
        predicted = max(range(3), key=lambda index: probabilities[index])
        truth.append(LABELS[gold])
        guesses.append(predicted)
        decorated.append({**row, "effective_human_priority": gold, "ground_truth_field": field,
            "predicted_priority": NAMES[predicted].lower(), "probability_low": probabilities[0],
            "probability_moderate": probabilities[1], "probability_high": probabilities[2],
            "token_length": prediction["token_length"], "truncated": prediction["token_length"] > 256})
    by_language = {}
    for style in LANGUAGES:
        indices = [i for i, row in enumerate(records) if row["language_style"].strip() == style]
        if not indices:
            by_language[style] = {"records": 0, "status": "no_examples", "metrics": None}
        else:
            metrics = classification_metrics([truth[i] for i in indices], [guesses[i] for i in indices])
            by_language[style] = {"records": len(indices), "metrics": metrics,
                "caution": "Small convenience stratum; inspect class support. Zero-support classes remain in the three-class macro average; no population-level language accuracy is established."}
    return {"overall": classification_metrics(truth, guesses), "by_language_style": by_language,
            "misclassified_examples": [row for row, actual, predicted in zip(decorated, truth, guesses) if actual != predicted],
            "truncated_records": sum(row["truncated"] for row in decorated)}, decorated


def prediction_guard(input_path):
    protected_app = tuple((ROOT / name).resolve() for name in ("app", "bootstrap", "config", "database", "resources", "routes", "storage"))
    immutable = tuple((ROOT / name).resolve() for name in (".tmp/priority-model-experiment", ".tmp/priority-dataset", ".tmp/priority-dataset-prepared", "tools/concern-ai/priority-experiment"))
    def guard(event, args):
        if event in ("socket.connect", "sqlite3.connect"):
            raise RuntimeError("Network and database connections are prohibited in local validation.")
        if event == "open" and isinstance(args[0], (str, bytes, os.PathLike)):
            path = Path(os.fsdecode(args[0])).resolve()
            if path.name.startswith(".env") or any(path == folder or path.is_relative_to(folder) for folder in protected_app):
                raise RuntimeError("Application/private-storage access is prohibited.")
            mode, flags = args[1], args[2]
            writing = isinstance(mode, str) and any(character in mode for character in "wax+")
            writing = writing or bool(flags & (os.O_WRONLY | os.O_RDWR | os.O_CREAT | os.O_TRUNC | os.O_APPEND))
            if writing and (path == input_path or any(path == folder or path.is_relative_to(folder) for folder in immutable)):
                raise RuntimeError("Frozen model, earlier datasets, source files and human labels are read-only.")
    sys.addaudithook(guard)


def predict_frozen(texts, reference):
    """Inference only; receives concern strings, never human labels or metadata."""
    sys.dont_write_bytecode = True
    os.environ.update(HF_HOME=str(LOCAL / "cache/huggingface"), HF_HUB_OFFLINE="1", TRANSFORMERS_OFFLINE="1",
        HF_HUB_DISABLE_IMPLICIT_TOKEN="1", HF_HUB_DISABLE_TELEMETRY="1", DO_NOT_TRACK="1", TOKENIZERS_PARALLELISM="false",
        PYTHONDONTWRITEBYTECODE="1", TORCH_HOME=str(LOCAL / "cache/torch"), CUBLAS_WORKSPACE_CONFIG=":4096:8")
    for package, version in reference["environment"]["packages"].items():
        if importlib.metadata.version(package) != version:
            raise ValidationError("Use the frozen experiment environment; dependency version mismatch: " + package)
    import torch
    from transformers import AutoModelForSequenceClassification, AutoTokenizer
    from peft import PeftModel
    torch.set_num_threads(4)
    torch.manual_seed(reference["seed"])
    device = torch.device("cuda" if torch.cuda.is_available() else "cpu")
    tok = AutoTokenizer.from_pretrained(str(ROOT / reference["pretrained_directory"]), local_files_only=True, token=False, use_fast=True)
    base = AutoModelForSequenceClassification.from_pretrained(str(ROOT / reference["pretrained_directory"]),
        local_files_only=True, token=False, use_safetensors=True, num_labels=3,
        id2label=dict(enumerate(NAMES)), label2id={name: i for i, name in enumerate(NAMES)}, attn_implementation="sdpa")
    model = PeftModel.from_pretrained(base, str(ROOT / reference["checkpoint_directory"]), local_files_only=True, is_trainable=False).to(device)
    model.requires_grad_(False)
    model.eval()
    lengths = [len(tokens) for tokens in tok(texts, truncation=False, padding=False, verbose=False)["input_ids"]]
    predictions = []
    with torch.inference_mode():
        for start in range(0, len(texts), 8):
            inputs = tok(texts[start:start + 8], truncation=True, max_length=256, padding=True, pad_to_multiple_of=8, return_tensors="pt")
            inputs = {name: value.to(device) for name, value in inputs.items()}
            autocast = torch.amp.autocast("cuda", dtype=torch.float16) if device.type == "cuda" else contextlib.nullcontext()
            with autocast:
                logits = model(**inputs).logits
            probabilities = logits.float().softmax(-1).cpu().tolist()
            predictions.extend({"probabilities": value, "token_length": lengths[start + offset]} for offset, value in enumerate(probabilities))
    return predictions, {"device": str(device), "python": platform.python_version(), "packages": reference["environment"]["packages"],
        "model_id": reference["model_id"], "revision": reference["revision"], "max_length": 256,
        "decision": "argmax of the frozen three-class logits; no threshold tuning", "training": False}


def run_evaluation(input_path, approval_path, output_path):
    input_path, output_path = local_path(input_path), local_path(output_path)
    if not output_path.is_relative_to((LOCAL / "results").resolve()) or output_path.exists():
        raise ValidationError("Evaluation output must be a new directory under .tmp/priority-local-validation/results/.")
    records, checks = load_dataset(input_path)
    if not checks["ready_for_evaluation_data_checks"]:
        raise ValidationError("Human dataset is incomplete or invalid; no model is loaded.")
    frozen_sha = audit.sha256_file(REFERENCE)
    approval = validate_approval(approval_path, checks, frozen_sha)
    reference = validate_reference()
    matches = overlap_check(records, reference)
    if matches:
        raise ValidationError("Human validation text overlaps a prior research cohort; review before evaluation.")
    before = checks["dataset_sha256"]
    if audit.sha256_file(input_path) != before:
        raise ValidationError("Human dataset changed after its reviewed snapshot was read.")
    lock = LOCAL / "runs" / (before + ".started.json")
    if lock.exists():
        raise ValidationError("This exact dataset already started evaluation; do not repeatedly tune against it.")
    prediction_guard(input_path)
    lock.parent.mkdir(parents=True, exist_ok=True)
    with lock.open("x", encoding="utf-8") as stream:
        json.dump({"dataset_sha256": before, "frozen_reference_sha256": frozen_sha, "approval_sha256": audit.sha256_file(local_path(approval_path))}, stream)
    predictions, runtime = predict_frozen([row["concern_text"] for row in records], reference)
    report, decorated = summarize_predictions(records, predictions)
    validate_reference()
    if audit.sha256_file(input_path) != before:
        raise ValidationError("Human dataset changed during evaluation.")
    output_path.mkdir(parents=True)
    report.update(dataset_sha256=before, frozen_reference_sha256=frozen_sha, reviewer_id=approval["reviewer_id"],
        baseline_id=reference["baseline_id"], model_loaded=True, evaluation_run=True,
        approval_sha256=audit.sha256_file(local_path(approval_path)), runtime=runtime, dataset_checks=checks,
        dataset_use="evaluation_only_not_for_training", training_performed=False, thresholds_tuned=False,
        limitation="Human convenience sample; language-style strata describe only the supplied examples. No institutional, clinical or safety-risk accuracy is established.")
    audit.write_json(output_path / "metrics.json", report)
    audit.write_json(output_path / "confusion-matrix.json", {"matrix": report["overall"]["confusion_matrix"], **report["overall"]["confusion_matrix_axes"]})
    audit.write_json(output_path / "misclassified.json", report["misclassified_examples"])
    fields = [*COLUMNS, "effective_human_priority", "ground_truth_field", "text_sha256", "predicted_priority",
              "probability_low", "probability_moderate", "probability_high", "token_length", "truncated"]
    for filename, values in (("predictions.csv", decorated), ("misclassified.csv", report["misclassified_examples"])):
        with (output_path / filename).open("w", encoding="utf-8", newline="") as stream:
            writer = csv.DictWriter(stream, fieldnames=fields, extrasaction="ignore")
            writer.writeheader()
            writer.writerows(values)
    return report


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("mode", choices=("check", "inspect-baseline", "evaluate"))
    parser.add_argument("--input", type=Path)
    parser.add_argument("--draft", action="store_true", help="Schema/draft diagnostics only; never inference")
    parser.add_argument("--approval", type=Path)
    parser.add_argument("--output", type=Path)
    parser.add_argument("--report", type=Path, help="Save check/inspection diagnostics under ignored local-validation storage")
    args = parser.parse_args(argv)
    try:
        if args.mode == "inspect-baseline":
            reference = validate_reference()
            result = {"baseline_id": reference["baseline_id"], "files_verified": len(reference["files"]),
                      "frozen_reference_sha256": audit.sha256_file(REFERENCE), "model_loaded": False, "evaluation_run": False}
        elif args.mode == "check":
            if not args.input:
                parser.error("check requires --input")
            records, result = load_dataset(args.input)
            if records and result["ready_for_evaluation_data_checks"]:
                result["errors"].extend(overlap_check(records, read_json(REFERENCE)))
                result["ready_for_evaluation_data_checks"] = not result["errors"]
        else:
            if not all((args.input, args.approval, args.output)) or args.draft or args.report:
                parser.error("evaluate requires --input, --approval and --output; --draft/--report cannot run evaluation")
            result = run_evaluation(args.input, args.approval, args.output)
        if args.report:
            if args.mode == "evaluate":
                raise ValidationError("Evaluation writes its own outputs; --report is for checks/inspection only.")
            target = local_path(args.report)
            if not target.is_relative_to((LOCAL / "checks").resolve()) or target.exists() or args.input and target == Path(args.input).resolve():
                raise ValidationError("Diagnostics require a new file under local-validation/checks/ and cannot overwrite human input.")
            target.parent.mkdir(parents=True, exist_ok=True)
            audit.write_json(target, result)
        print(json.dumps(result, indent=2, ensure_ascii=False))
        return 2 if args.mode == "check" and not args.draft and not result["ready_for_evaluation_data_checks"] else 0
    except (ValidationError, OSError, ValueError, KeyError) as error:
        print(f"Validation stopped: {error}", file=sys.stderr)
        return 2


if __name__ == "__main__":
    sys.exit(main())
