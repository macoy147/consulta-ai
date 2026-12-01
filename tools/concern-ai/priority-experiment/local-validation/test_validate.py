import csv
import hashlib
import json
from pathlib import Path
import shutil
import unittest
import uuid
from unittest.mock import patch

import validate


class FrameworkTests(unittest.TestCase):
    def setUp(self):
        self.test_root = (validate.ROOT / ".tmp/priority-local-validation-tests").resolve()
        self.root = self.test_root / ("unit-" + uuid.uuid4().hex)
        self.local = self.root / ".tmp/priority-local-validation"
        self.local.mkdir(parents=True)
        self.patches = [patch.object(validate, "ROOT", self.root), patch.object(validate, "LOCAL", self.local)]
        for item in self.patches:
            item.start()

    def tearDown(self):
        for item in reversed(self.patches):
            item.stop()
        target = self.root.resolve()
        self.assertTrue(target.is_relative_to(self.test_root) and target != self.test_root and not self.root.is_symlink())
        shutil.rmtree(target)

    def record(self, **values):
        row = dict.fromkeys(validate.COLUMNS, "")
        row.update(example_id="Fixture1", concern_text="Synthetic mechanics fixture, not a validation example.",
                   language_style="english", human_priority="low", labeler_id="R01", rationale="Unit-test assertion only.", source_type="fictional")
        row.update(values)
        return row

    def dataset(self, rows, columns=validate.COLUMNS):
        path = self.local / "fixture.csv"
        with path.open("w", encoding="utf-8-sig", newline="") as stream:
            writer = csv.DictWriter(stream, fieldnames=columns, extrasaction="ignore")
            writer.writeheader()
            writer.writerows(rows)
        return path

    def test_header_only_template_has_no_gold_or_inference(self):
        path = self.dataset([])
        with patch.object(validate, "predict_frozen", side_effect=AssertionError("No inference permitted")):
            rows, report = validate.load_dataset(path)
            self.assertEqual(rows, [])
            self.assertFalse(report["ready_for_evaluation_data_checks"])
            self.assertFalse(report["model_loaded"])
            self.assertEqual(report["human_class_distribution"], {"low": 0, "moderate": 0, "high": 0})
            self.assertEqual(validate.main(["check", "--draft", "--input", str(path)]), 0)
            self.assertEqual(validate.main(["check", "--input", str(path)]), 2)

    def test_required_fields_identity_or_role_and_no_automatic_labels(self):
        for field in ("example_id", "concern_text", "human_priority", "rationale", "source_type"):
            _, report = validate.load_dataset(self.dataset([self.record(**{field: ""})]))
            self.assertFalse(report["ready_for_evaluation_data_checks"])
        _, report = validate.load_dataset(self.dataset([self.record(labeler_id="", labeler_role="faculty")]))
        self.assertTrue(report["ready_for_evaluation_data_checks"])
        _, report = validate.load_dataset(self.dataset([self.record(labeler_id="", labeler_role="")]))
        self.assertFalse(report["ready_for_evaluation_data_checks"])

    def test_enums_and_urgent_rejected_for_every_human_label(self):
        for field in ("human_priority", "second_label", "adjudicated_label"):
            row = self.record(second_label="low", **{field: "urgent"}) if field != "second_label" else self.record(second_label="urgent")
            _, report = validate.load_dataset(self.dataset([row]))
            self.assertFalse(report["ready_for_evaluation_data_checks"])
        for values in ({"language_style": "automatically_detected"}, {"source_type": "raw_student_record"}):
            _, report = validate.load_dataset(self.dataset([self.record(**values)]))
            self.assertFalse(report["ready_for_evaluation_data_checks"])

    def test_human_disagreement_requires_explicit_adjudication(self):
        row = self.record(human_priority="moderate", second_label="high")
        with self.assertRaises(validate.ValidationError):
            validate.effective_label(row)
        row["adjudicated_label"] = "low"
        self.assertEqual(validate.effective_label(row), ("low", "adjudicated_label"))
        self.assertEqual(row["human_priority"], "moderate")
        row["second_label"] = ""
        with self.assertRaises(validate.ValidationError):
            validate.effective_label(row)

    def test_equal_labels_and_single_human_label_stay_human_supplied(self):
        self.assertEqual(validate.effective_label(self.record(human_priority="high")), ("high", "human_priority"))
        self.assertEqual(validate.effective_label(self.record(second_label="low")), ("low", "human_priority"))

    def test_duplicate_ids_texts_and_privacy_flags_are_reported(self):
        _, report = validate.load_dataset(self.dataset([self.record(), self.record()]))
        self.assertTrue(any(row["code"] == "duplicate_exact_text" for row in report["errors"]))
        self.assertTrue(any(row["code"] == "duplicate_id" for row in report["errors"]))
        # Reserved example-domain address and made-up ID test pattern checks only.
        for field, value in (("notes", "fixture@example.invalid"), ("concern_text", "Student ID: TEST-12345")):
            _, report = validate.load_dataset(self.dataset([self.record(**{field: value})]))
            self.assertTrue(any(row["code"] == "possible_identifying_information_requires_removal" for row in report["errors"]))

    def test_csv_schema_malformed_rows_and_original_text_preservation(self):
        with self.assertRaises(validate.ValidationError):
            validate.load_dataset(self.dataset([self.record()], columns=validate.COLUMNS[:-1]))
        text = 'Original "fixture",\r\nwith Unicode é and trailing space '
        rows, _ = validate.load_dataset(self.dataset([self.record(concern_text=text)]))
        self.assertEqual(rows[0]["concern_text"], text)
        self.assertEqual(rows[0]["text_sha256"], hashlib.sha256(text.encode("utf-8")).hexdigest())
        path = self.dataset([])
        with path.open("a", encoding="utf-8") as stream:
            stream.write("too,few,fields\n")
        _, report = validate.load_dataset(path)
        self.assertTrue(any(row["code"] == "column_count_mismatch" for row in report["errors"]))

    def test_report_stratifies_only_human_declared_styles_and_absent_groups_are_null(self):
        records = [self.record(), self.record(example_id="Fixture2", concern_text="Second mechanics fixture.",
                   language_style="cebuano_english", human_priority="high", second_label="moderate", adjudicated_label="high")]
        predictions = [{"probabilities": [.8, .1, .1], "token_length": 20}, {"probabilities": [.1, .8, .1], "token_length": 300}]
        report, decorated = validate.summarize_predictions(records, predictions)
        self.assertEqual(report["overall"]["accuracy"], .5)
        self.assertEqual(report["overall"]["prediction_distribution"], {"Low": 1, "Moderate": 1, "High": 0})
        self.assertEqual(report["by_language_style"]["cebuano_english"]["metrics"]["per_class"]["High"]["support"], 1)
        self.assertIsNone(report["by_language_style"]["taglish"]["metrics"])
        self.assertEqual(report["misclassified_examples"][0]["example_id"], "Fixture2")
        self.assertEqual(decorated[1]["ground_truth_field"], "adjudicated_label")
        self.assertEqual(report["truncated_records"], 1)

    def test_missing_gold_and_invalid_probabilities_cannot_be_scored(self):
        for row, prediction in ((self.record(human_priority=""), {"probabilities": [.8, .1, .1], "token_length": 1}),
                                (self.record(), {"probabilities": [.8, .8, .1], "token_length": 1})):
            with self.assertRaises(validate.ValidationError):
                validate.summarize_predictions([row], [prediction])

    def test_approval_requires_true_human_attestations_and_exact_hashes(self):
        path = self.local / "approval.json"
        approval = json.loads((validate.HERE / "review-template.json").read_text(encoding="utf-8"))
        path.write_text(json.dumps(approval), encoding="utf-8")
        with self.assertRaises(validate.ValidationError):
            validate.validate_approval(path, {"dataset_sha256": "dataset"}, "frozen")
        for key, value in list(approval.items()):
            if value is False:
                approval[key] = True
        approval.update(dataset_sha256="dataset", frozen_reference_sha256="frozen", reviewer_id="Reviewer1", reviewed_at="2026-11-01T20:00:00+08:00")
        path.write_text(json.dumps(approval), encoding="utf-8")
        self.assertEqual(validate.validate_approval(path, {"dataset_sha256": "dataset"}, "frozen")["reviewer_id"], "Reviewer1")
        with self.assertRaises(validate.ValidationError):
            validate.validate_approval(path, {"dataset_sha256": "changed"}, "frozen")
        approval["evaluation_authorized"] = "true"
        path.write_text(json.dumps(approval), encoding="utf-8")
        with self.assertRaises(validate.ValidationError):
            validate.validate_approval(path, {"dataset_sha256": "dataset"}, "frozen")

    def test_unapproved_evaluation_never_calls_prediction_or_creates_result(self):
        path = self.dataset([self.record()])
        approval_path = self.local / "approval.json"
        approval_path.write_text((validate.HERE / "review-template.json").read_text(encoding="utf-8"), encoding="utf-8")
        output = self.local / "results/review-not-approved"
        with patch.object(validate, "validate_reference", return_value={}), patch.object(validate, "overlap_check", return_value=[]), patch.object(validate, "predict_frozen", side_effect=AssertionError("No model loading allowed")) as predictor:
            with self.assertRaises(validate.ValidationError):
                validate.run_evaluation(path, approval_path, output)
            predictor.assert_not_called()
        self.assertFalse(output.exists())
        self.assertFalse((self.local / "runs").exists())

    def test_new_dataset_overlap_with_frozen_research_is_rejected(self):
        path = self.local / "known.csv"
        text_hash = hashlib.sha256(b"fixture").hexdigest()
        path.write_text("post_text_sha256\n" + text_hash + "\n", encoding="utf-8")
        prepared = self.root / ".tmp/priority-dataset-prepared"
        prepared.mkdir()
        target = prepared / "known.csv"
        shutil.copyfile(path, target)
        reference = {"reference_datasets": [{"path": target.relative_to(self.root).as_posix(), "sha256": hashlib.sha256(target.read_bytes()).hexdigest()}]}
        matches = validate.overlap_check([{"text_sha256": text_hash, "csv_row": 1}], reference)
        self.assertEqual(matches[0]["code"], "matches_prior_research_cohort")

    def test_frozen_adapter_hash_change_is_rejected_without_loading_a_model(self):
        folder = self.root / ".tmp/priority-model-experiment/baseline/best-checkpoint"
        folder.mkdir(parents=True)
        adapter = folder / "adapter_model.safetensors"
        adapter.write_bytes(b"synthetic file, not a checkpoint")
        digest = hashlib.sha256(adapter.read_bytes()).hexdigest()
        reference = {"model_id": "FacebookAI/xlm-roberta-base", "revision": "e73636d4f797dec63c3081bb6ed5c7b0bb3f2089",
            "checkpoint_directory": ".tmp/priority-model-experiment/baseline/best-checkpoint", "pretrained_directory": ".tmp/priority-model-experiment/pretrained",
            "max_length": 256, "label_mapping": {"0": "Low", "1": "Moderate", "2": "High"},
            "files": [{"path": adapter.relative_to(self.root).as_posix(), "sha256": digest, "bytes": adapter.stat().st_size}]}
        with patch.object(validate, "read_json", return_value=reference), patch.object(validate, "ADAPTER_SHA", digest):
            validate.validate_reference()
            adapter.write_bytes(b"changed fixture")
            with self.assertRaises(validate.ValidationError):
                validate.validate_reference()

    def test_paths_cannot_target_baseline_or_source_outputs(self):
        with self.assertRaises(validate.ValidationError):
            validate.local_path(self.root / ".tmp/priority-model-experiment/baseline/best-checkpoint")
        path = self.dataset([])
        with self.assertRaises(validate.ValidationError):
            validate.run_evaluation(path, self.local / "approval.json", self.local / "cache")


if __name__ == "__main__":
    unittest.main()
