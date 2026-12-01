import csv
import json
from pathlib import Path
import shutil
import unittest
import uuid
from unittest.mock import patch

import audit
from metrics import classification_metrics, training_class_weights
import prepare
import protect_external
import train_priority


class TrainingContractTests(unittest.TestCase):
    def test_metrics_asymmetric_confusion_and_zero_prediction_class(self):
        result = classification_metrics([0, 0, 0, 1, 1, 2], [0, 0, 1, 0, 1, 1])
        self.assertEqual(result["confusion_matrix"], [[2, 1, 0], [1, 1, 0], [0, 1, 0]])
        self.assertEqual(result["accuracy"], .5)
        self.assertAlmostEqual(result["macro_precision"], 1 / 3)
        self.assertAlmostEqual(result["macro_recall"], 7 / 18)
        self.assertAlmostEqual(result["macro_f1"], 16 / 45)
        self.assertAlmostEqual(result["weighted_f1"], 7 / 15)
        self.assertEqual(result["per_class"]["High"]["support"], 1)
        self.assertEqual(result["per_class"]["High"]["precision"], 0)
        self.assertEqual(result["prediction_distribution"], {"Low": 3, "Moderate": 3, "High": 0})

    def test_metrics_perfect_predictions_and_input_validation(self):
        result = classification_metrics([0, 1, 2], [0, 1, 2])
        for name in ("accuracy", "macro_precision", "macro_recall", "macro_f1", "weighted_f1"):
            self.assertEqual(result[name], 1)
        for actual, predicted in (([], []), ([0], []), ([3], [0])):
            with self.assertRaises(ValueError):
                classification_metrics(actual, predicted)

    def test_class_weights_training_only_inverse_frequency(self):
        rows = [{"mapped_priority": value} for value in ["low"] * 6 + ["moderate"] * 3 + ["high"]]
        weights = training_class_weights(rows)
        self.assertEqual(weights, [10 / 18, 10 / 9, 10 / 3])
        self.assertAlmostEqual(sum(weight * count for weight, count in zip(weights, [6, 3, 1])) / 10, 1)
        with self.assertRaises(ValueError):
            training_class_weights(rows[:-1])

    def test_selection_uses_validation_macro_f1_and_tie_prefers_baseline(self):
        results = {"baseline": {"variant": "baseline", "best_validation_macro_f1": .6, "best_epoch": 2, "checkpoint": "baseline"},
                   "weighted": {"variant": "weighted", "best_validation_macro_f1": .7, "best_epoch": 1, "checkpoint": "weighted"}}
        saved = {}
        def read(path):
            self.assertEqual(path.name, "result.json")
            return results[path.parent.name]
        with patch.object(train_priority, "read_json", side_effect=read), patch.object(train_priority, "write_json", side_effect=lambda path, value: saved.update(value)):
            train_priority.select()
            self.assertEqual(saved["selected_variant"], "weighted")
            self.assertFalse(saved["test_results_available_at_selection"])
            results["baseline"]["best_validation_macro_f1"] = .7
            train_priority.select()
            self.assertEqual(saved["selected_variant"], "baseline")


class AllSplitProtectionTests(unittest.TestCase):
    def setUp(self):
        self.fixture_root = (audit.WORKSPACE / ".tmp/priority-training-tests").resolve()
        self.root = self.fixture_root / ("unit-" + uuid.uuid4().hex)
        self.input, self.output = self.root / "input", self.root / "output"
        self.input.mkdir(parents=True)

    def tearDown(self):
        target = self.root.resolve()
        self.assertTrue(target.is_relative_to(self.fixture_root) and target != self.fixture_root and not self.root.is_symlink())
        shutil.rmtree(target)

    def csv_file(self, filename, rows):
        path = self.input / filename
        with path.open("w", encoding="utf-8", newline="") as stream:
            writer = csv.writer(stream)
            writer.writerow(["post_text", "Urgency_1_7"])
            writer.writerows(rows)
        return path

    def test_remove_test_overlap_without_changing_any_frozen_stanford_split(self):
        rows = [(f"fixture-{label}-{i}", label) for label in ("1", "4", "6") for i in range(20)]
        stanford_path = self.csv_file("Stanford.csv", rows)
        parsed = prepare.adopt_mapping(audit.read_records(stanford_path, "stanford_2014")[1])
        splits, _ = prepare.grouped_stratified_split(parsed)
        test_text = next(row["post_text"] for row in splits["test"] if row["mapped_priority"] == "low")
        self.csv_file("All_Courses_REDACTED_CODED.csv", [(test_text, "1"), ("external low", "1"), ("external moderate", "4"), ("external high", "6")])
        manifest = {"revision": "a" * 40, "files": [{"filename": path.name, "sha256": audit.sha256_file(path), "bytes": path.stat().st_size} for path in self.input.glob("*.csv")]}
        (self.input / "source.json").write_text(json.dumps(manifest), encoding="utf-8")
        prepare.run_preparation(self.input, self.output)
        before = {f"stanford.{name}.csv": (self.output / f"stanford.{name}.csv").read_bytes() for name in prepare.SPLITS}
        cleaned = protect_external.clean_external(self.output)
        self.assertEqual(cleaned["previous_external_records"], 4)
        self.assertEqual(cleaned["external_evaluation"]["records"], 3)
        self.assertEqual(cleaned["external_evaluation"]["class_distribution"], {"low": 1, "moderate": 1, "high": 1})
        self.assertEqual(len(cleaned["newly_excluded_record_references"]), 1)
        for filename, contents in before.items():
            self.assertEqual((self.output / filename).read_bytes(), contents)
        repeat = protect_external.clean_external(self.output)
        self.assertEqual(repeat["newly_excluded_record_references"], [])
        self.assertEqual(repeat["external_evaluation"]["records"], 3)
        self.assertTrue((self.output / "before-all-splits-protection/preparation.json").exists())


if __name__ == "__main__":
    unittest.main()
