"""Reconcile completed predictions, cohort hashes and validation-only selection."""
from collections import Counter
import csv
import hashlib
import json
import math
from pathlib import Path

import audit

ROOT = audit.WORKSPACE / ".tmp/priority-model-experiment"
DATA = audit.WORKSPACE / ".tmp/priority-dataset-prepared"


def read_json(path):
    return json.loads(path.read_text(encoding="utf-8-sig"))


def rows(path):
    with path.open(encoding="utf-8", newline="") as stream:
        return list(csv.DictReader(stream))


def reconcile(prefix, source, expected_records):
    metrics = read_json(Path(str(prefix) + ".metrics.json"))
    predictions = rows(Path(str(prefix) + ".predictions.csv"))
    originals = rows(source)
    assert len(predictions) == len(originals) == expected_records
    matrix = [[0, 0, 0] for _ in range(3)]
    for predicted, original in zip(predictions, originals):
        for key in ("dataset_id", "source_revision", "record_number", "csv_record_number", "csv_line_start", "csv_line_end", "post_text_sha256", "original_urgency_value"):
            assert predicted[key] == original[key]
        assert original["post_text_sha256"] == hashlib.sha256(original["post_text"].encode("utf-8")).hexdigest()
        actual = {"low": 0, "moderate": 1, "high": 2}[original["mapped_priority"]]
        probabilities = [float(predicted["probability_" + name]) for name in ("low", "moderate", "high")]
        assert all(math.isfinite(value) and 0 <= value <= 1 for value in probabilities)
        assert math.isclose(sum(probabilities), 1, abs_tol=1e-5)
        decision = max(range(3), key=lambda index: probabilities[index])
        assert actual == int(predicted["true_label_id"])
        assert decision == int(predicted["predicted_label_id"])
        assert (predicted["truncated"] == "True") == (int(predicted["token_length"]) > metrics["max_length"])
        matrix[actual][decision] += 1
    assert matrix == metrics["confusion_matrix"]
    detail = read_json(Path(str(prefix) + ".confusion-matrix.json"))
    assert detail["matrix"] == matrix and detail["rows"] == "actual" and detail["columns"] == "predicted"
    f1s, precisions, recalls, support = [], [], [], []
    for index, name in enumerate(("Low", "Moderate", "High")):
        total = sum(matrix[index])
        predicted_total = sum(row[index] for row in matrix)
        precision = matrix[index][index] / predicted_total if predicted_total else 0
        recall = matrix[index][index] / total if total else 0
        f1 = 2 * matrix[index][index] / (total + predicted_total) if total + predicted_total else 0
        for key, value in (("precision", precision), ("recall", recall), ("f1", f1), ("support", total)):
            assert math.isclose(metrics["per_class"][name][key], value, abs_tol=1e-12)
        assert predicted_total == metrics["prediction_distribution"][name]
        f1s.append(f1)
        precisions.append(precision)
        recalls.append(recall)
        support.append(total)
    expected = {"accuracy": sum(matrix[i][i] for i in range(3)) / expected_records,
        "macro_precision": sum(precisions) / 3, "macro_recall": sum(recalls) / 3, "macro_f1": sum(f1s) / 3,
        "weighted_f1": sum(value * count for value, count in zip(f1s, support)) / expected_records}
    for key, value in expected.items():
        assert math.isclose(metrics[key], value, abs_tol=1e-12)
    return {"prediction_file": Path(str(prefix) + ".predictions.csv").name, "records": expected_records,
            "metrics_reconciled_from_predictions": True, "confusion_matrix": matrix}


def main():
    complete = read_json(ROOT / "final-evaluation-complete.json")
    assert complete["completed"] and complete["evaluation_passes_per_cohort"] == 1
    assert complete["training_or_tuning_after_test"] is False and complete["application_integration"] is False
    plan = read_json(ROOT / "training-manifest.json")
    for filename, expected in plan["artifact_hashes"].items():
        assert audit.sha256_file(DATA / filename) == expected
    for filename, expected in read_json(DATA / "external-cleanup.json")["frozen_stanford_split_hashes"].items():
        assert audit.sha256_file(DATA / filename) == expected
    preparation = read_json(DATA / "preparation.json")
    for source in preparation["sources"].values():
        assert audit.sha256_file(audit.WORKSPACE / ".tmp/priority-dataset" / source["filename"]) == source["sha256"]
    base = read_json(ROOT / "pretrained-manifest.json")
    assert base["model_id"] == "FacebookAI/xlm-roberta-base" and base["revision"] == plan["resolved_revision"]
    for artifact in base["files"]:
        assert audit.sha256_file(ROOT / "pretrained" / artifact["filename"]) == artifact["sha256"]
    baseline = read_json(audit.WORKSPACE / ".tmp/priority-dataset-audit/protected-before.json")
    for protected in baseline:
        assert audit.sha256_file(audit.WORKSPACE / protected["path"]).lower() == protected["sha256"].lower()
    split_rows = {name: rows(DATA / (f"stanford.{name}.csv" if name != "external" else "upenn.external-evaluation.csv"))
                  for name in ("train", "validation", "test", "external")}
    for i, name in enumerate(split_rows):
        for other in list(split_rows)[i + 1:]:
            assert not {row["post_text"] for row in split_rows[name]} & {row["post_text"] for row in split_rows[other]}
            assert not {row["post_text_sha256"] for row in split_rows[name]} & {row["post_text_sha256"] for row in split_rows[other]}
    expected_weights = [len(split_rows["train"]) / (3 * sum(row["mapped_priority"] == name for row in split_rows["train"])) for name in ("low", "moderate", "high")]
    assert plan["class_weights"] == expected_weights
    assert plan["class_weight_counts"] == dict(Counter(row["mapped_priority"] for row in split_rows["train"]))
    checks, candidates = [], []
    for variant in ("baseline", "weighted"):
        history = read_json(ROOT / variant / "history.json")
        result = read_json(ROOT / variant / "result.json")
        best = max(history, key=lambda row: (row["validation_metrics"]["macro_f1"], -row["epoch"]))
        assert result["best_epoch"] == best["epoch"]
        assert result["best_validation_macro_f1"] == best["validation_metrics"]["macro_f1"]
        assert result["test_or_upenn_used"] is False
        assert result["class_weights"] == (expected_weights if variant == "weighted" else None)
        for item in history:
            checks.append(reconcile(ROOT / variant / f"validation-epoch-{item['epoch']}", DATA / "stanford.validation.csv", 2933))
        candidates.append(result)
    winner = max(candidates, key=lambda row: (row["best_validation_macro_f1"], row["variant"] == "baseline", -row["best_epoch"]))
    selected = read_json(ROOT / "selected-model.json")
    assert selected["selected_variant"] == winner["variant"]
    assert selected["test_results_available_at_selection"] is False and selected["upenn_used_for_tuning"] is False
    assert read_json(ROOT / "final-evaluation-started.json")["selection_sha256"] == audit.sha256_file(ROOT / "selected-model.json")
    checks.append(reconcile(ROOT / "stanford-test", DATA / "stanford.test.csv", 2932))
    checks.append(reconcile(ROOT / "upenn-external", DATA / "upenn.external-evaluation.csv", 3496))
    files = [{"filename": str(path.relative_to(ROOT)), "sha256": audit.sha256_file(path), "bytes": path.stat().st_size}
             for path in sorted(ROOT.glob("**/adapter_model.safetensors")) if "venv" not in path.parts]
    report = {"passed": True, "protected_files_unchanged": len(baseline), "raw_datasets_unchanged": True,
        "frozen_stanford_splits_unchanged": True, "four_cohorts_pairwise_exact_text_and_hash_disjoint": True,
        "pretrained_base_files_unchanged": True, "weights_verified_training_only": True,
        "selected_variant": winner["variant"], "selection_reconciled_validation_only": True,
        "evaluation_checks": checks, "checkpoint_artifacts": files,
        "one_final_pass_per_cohort_recorded": True, "application_integration": False}
    audit.write_json(ROOT / "verified-experiment.json", report)
    print(json.dumps(report, indent=2))


if __name__ == "__main__":
    main()
