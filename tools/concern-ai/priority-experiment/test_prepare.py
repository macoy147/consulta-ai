from collections import Counter
import copy
import csv
import hashlib
import json
from pathlib import Path
import shutil
import unittest
import uuid

import audit
import prepare


class PreparationTests(unittest.TestCase):
    def setUp(self):
        self.fixture_root = (audit.WORKSPACE / ".tmp/priority-preparation-tests").resolve()
        self.root = self.fixture_root / ("unit-" + uuid.uuid4().hex)
        # Ordinary mkdir avoids Windows sandbox ACL problems with tempfile mode 0700.
        self.input, self.output = self.root / "input", self.root / "output"
        self.input.mkdir(parents=True)

    def tearDown(self):
        resolved = self.root.resolve()
        if not resolved.is_relative_to(self.fixture_root) or resolved == self.fixture_root or self.root.is_symlink():
            raise AssertionError("Refusing cleanup outside this test's disposable fixture.")
        shutil.rmtree(resolved)

    def write_csv(self, filename, rows):
        path = self.input / filename
        with path.open("w", encoding="utf-8", newline="") as stream:
            writer = csv.writer(stream)
            writer.writerow(["id", "post_text", "Urgency_1_7", "CourseType"])
            writer.writerows([[str(i), text, label, "synthetic"] for i, (text, label) in enumerate(rows, 1)])
        return path

    def records(self, rows, dataset_id="stanford_2014"):
        path = self.write_csv("fixture.csv", rows)
        return prepare.adopt_mapping(audit.read_records(path, dataset_id)[1])

    def sources(self, stanford, upenn):
        files = []
        for _, filename, _ in audit.SOURCES:
            rows = stanford if filename == "Stanford.csv" else upenn
            path = self.write_csv(filename, rows)
            files.append({"filename": filename, "sha256": audit.sha256_file(path), "bytes": path.stat().st_size})
        (self.input / "source.json").write_text(json.dumps({"revision": "a" * 40, "files": files}), encoding="utf-8")

    def test_half_point_boundaries_and_all_thirteen_valid_values(self):
        for value, expected in (("1", "low"), ("1.5", "low"), ("2", "low"), ("2.5", "low"),
                                ("3", "low"), ("3.5", "moderate"), ("4", "moderate"),
                                ("4.5", "moderate"), ("5", "moderate"), ("5.5", "high"),
                                ("6", "high"), ("6.5", "high"), ("7", "high")):
            with self.subTest(value=value):
                self.assertEqual(prepare.mapped_priority(value, "stanford_2014"), expected)
        for value in ("3.25", "NaN", "0", "7.5"):
            with self.assertRaises(audit.AuditError):
                prepare.mapped_priority(value, "stanford_2014")
        with self.assertRaises(audit.AuditError):
            prepare.mapped_priority("3.5", "upenn_2023")

    def test_mapping_preserves_original_exact_decimal_spelling_and_metadata(self):
        row = self.records([("Unicode é,\r\noriginal", " 3.5000 ")])[0]
        self.assertEqual(row["mapped_priority"], "moderate")
        self.assertEqual(row["original_urgency_value"], " 3.5000 ")
        self.assertEqual(row["urgency_value"], "3.5000")
        self.assertEqual(row["source_metadata"]["CourseType"], "synthetic")
        self.assertEqual(row["text_group_id"], "sha256:" + hashlib.sha256(row["post_text"].encode("utf-8")).hexdigest())

    def test_exact_duplicate_grouping_preserves_case_whitespace_and_line_endings(self):
        rows = self.records([("Same", "1"), ("Same", "1"), ("same", "1"), ("Same ", "1"),
                             ("line\r\nnext", "1"), ("line\nnext", "1")])
        groups = prepare.exact_groups(rows)
        self.assertEqual(len(groups), 5)
        self.assertEqual(len(groups["Same"]), 2)
        self.assertEqual(rows[0]["text_group_id"], rows[1]["text_group_id"])
        self.assertNotEqual(rows[4]["text_group_id"], rows[5]["text_group_id"])

    def test_conflicting_original_or_mapped_labels_exclude_whole_groups(self):
        rows = self.records([("original conflict", "1"), ("original conflict", "2"),
                             ("mapped conflict", "3.5"), ("mapped conflict", "5.5"),
                             ("consistent", "4.5"), ("consistent", "4.50"), ("unique", "7")])
        clean, excluded, conflicts = prepare.partition_conflicts(rows)
        self.assertEqual((len(clean), len(excluded), len(conflicts)), (3, 4, 2))
        self.assertEqual(sum(item["conflicting_original_labels"] for item in conflicts), 2)
        self.assertEqual(sum(item["conflicting_mapped_labels"] for item in conflicts), 1)
        self.assertTrue(all(row["exclusion_reasons"] == ["conflicting_duplicate_labels"] for row in excluded))
        self.assertEqual(Counter(row["post_text"] for row in clean), {"consistent": 2, "unique": 1})

    def grouped_fixture(self):
        return self.records([(f"{label}-group-{i}", label) for label in ("1", "4.5", "6.5")
                             for i in range(35) for _ in range(1 + i % 4)])

    def test_grouped_stratification_no_hash_or_text_crosses_splits(self):
        rows = self.grouped_fixture()
        splits, targets = prepare.grouped_stratified_split(rows)
        prepare.verify_split_isolation(splits)
        self.assertEqual(sum(map(len, splits.values())), len(rows))
        hashes = {name: {row["post_text_sha256"] for row in members} for name, members in splits.items()}
        for i, name in enumerate(prepare.SPLITS):
            for other in prepare.SPLITS[i + 1:]:
                self.assertFalse(hashes[name] & hashes[other])
        for priority in audit.CLASSES:
            self.assertEqual(sum(targets[priority].values()), sum(row["mapped_priority"] == priority for row in rows))
            for name in prepare.SPLITS:
                self.assertLessEqual(abs(sum(row["mapped_priority"] == priority for row in splits[name]) - targets[priority][name]), 4)

    def test_split_is_reproducible_under_same_seed_and_source_reordering(self):
        rows = self.grouped_fixture()
        def assignments(result):
            return {row["text_group_id"]: name for name, members in result.items() for row in members}
        first = assignments(prepare.grouped_stratified_split(copy.deepcopy(rows), 42)[0])
        second = assignments(prepare.grouped_stratified_split(copy.deepcopy(list(reversed(rows))), 42)[0])
        different = assignments(prepare.grouped_stratified_split(copy.deepcopy(rows), 43)[0])
        self.assertEqual(first, second)
        self.assertNotEqual(first, different)

    def test_large_indivisible_group_is_retained_even_when_ratio_is_impossible(self):
        rows = self.records([("indivisible", "5.5")] * 11)
        splits, targets = prepare.grouped_stratified_split(rows)
        self.assertEqual(targets["high"], {"train": 9, "validation": 1, "test": 1})
        self.assertEqual([len(splits[name]) for name in prepare.SPLITS], [11, 0, 0])

    def test_conflicts_cannot_be_split_and_invalid_hashes_are_rejected(self):
        rows = self.records([("same", "1"), ("same", "2")])
        with self.assertRaises(audit.AuditError):
            prepare.grouped_stratified_split(rows)
        rows[0]["post_text_sha256"] = "0" * 64
        with self.assertRaises(audit.AuditError):
            prepare.exact_groups(rows)

    def test_isolation_verifier_detects_hash_crossing(self):
        row = self.records([("shared", "1")])[0]
        with self.assertRaises(audit.AuditError):
            prepare.verify_split_isolation({"train": [row], "test": [copy.deepcopy(row)]})

    def test_upenn_overlap_exclusion_and_test_only_disclosure(self):
        stanford = self.records([("training overlap", "1"), ("validation overlap", "4"),
                                 ("test overlap", "6"), ("conflict only", "1"), ("conflict only", "2")])
        _, _, _ = prepare.partition_conflicts(stanford)
        for row, split in zip(stanford[:3], prepare.SPLITS):
            row["split"] = split
        upenn = self.records([("training overlap", "1"), ("training overlap", "1"),
                              ("validation overlap", "4"), ("test overlap", "6"),
                              ("conflict only", "1"), ("own conflict", "1"), ("own conflict", "2")], "upenn_2023")
        prepare.partition_conflicts(upenn)
        external, overlaps, overlap_count = prepare.protect_upenn(stanford, upenn)
        self.assertEqual(overlap_count, 3)
        self.assertEqual(len(overlaps), 4)
        self.assertEqual(sum(group["conflicting_original_labels_across_sources"] for group in overlaps), 1)
        self.assertEqual(sum(group["conflicting_mapped_labels_across_sources"] for group in overlaps), 0)
        self.assertEqual({row["post_text"] for row in external}, {"test overlap", "conflict only"})
        self.assertTrue(any(group["matches_heldout_test"] and not group["matches_training_or_validation"] for group in overlaps))
        self.assertEqual(sum("conflicting_duplicate_labels" in row["exclusion_reasons"] for row in upenn), 2)

    def test_overlapping_exclusion_reasons_are_retained_without_double_counting_rows(self):
        stanford = self.records([("shared conflict", "1")])
        stanford[0]["split"] = "train"
        upenn = self.records([("shared conflict", "1"), ("shared conflict", "2")], "upenn_2023")
        prepare.partition_conflicts(upenn)
        external, _, count = prepare.protect_upenn(stanford, upenn)
        self.assertEqual(external, [])
        self.assertEqual(count, 2)
        self.assertTrue(all(len(row["exclusion_reasons"]) == 2 for row in upenn))

    def test_full_preparation_roundtrip_provenance_outputs_and_reproducible_csv_bytes(self):
        stanford = [(f"stanford-{label}-{i}", label) for label in ("1", "3.5", "5.5") for i in range(20)]
        stanford.extend([("conflict", "1"), ("conflict", "2"), ("consistent", "4"), ("consistent", "4")])
        upenn = [("stanford-1-0", "1"), ("external only", "7")]
        self.sources(stanford, upenn)
        before = {path.name: path.read_bytes() for path in self.input.iterdir()}
        result = prepare.run_preparation(self.input, self.output)
        self.assertFalse(result["training_performed"])
        self.assertFalse(result["model_or_database_access"])
        self.assertEqual(result["stanford"]["excluded_conflicting_records"], 2)
        self.assertEqual(result["stanford"]["clean"]["records"], 62)
        self.assertEqual(result["cross_source"]["shared_exact_text_groups"], 1)
        self.assertEqual(before, {path.name: path.read_bytes() for path in self.input.iterdir()})
        with (self.output / "stanford.derived.csv").open(encoding="utf-8", newline="") as stream:
            rows = list(csv.DictReader(stream))
        self.assertEqual(len(rows), 64)
        self.assertEqual(rows[20]["original_urgency_value"], "3.5")
        self.assertEqual(rows[20]["mapped_priority"], "moderate")
        self.assertEqual(rows[40]["mapped_priority"], "high")
        self.assertEqual(json.loads(rows[20]["source_metadata_json"])["CourseType"], "synthetic")
        self.assertEqual(json.loads(rows[20]["original_fields_json"])[2], "3.5")
        repeat = self.root / "repeat"
        repeated = prepare.run_preparation(self.input, repeat)
        self.assertEqual(result["artifacts"], repeated["artifacts"])
        for path in self.output.glob("*.csv"):
            self.assertEqual(path.read_bytes(), (repeat / path.name).read_bytes())

    def test_manifest_hash_mismatch_fails_before_output_creation(self):
        self.sources([("original", "3.5")], [("upenn", "1")])
        path = self.input / "Stanford.csv"
        path.write_bytes(path.read_bytes() + b" ")
        with self.assertRaises(audit.AuditError):
            prepare.run_preparation(self.input, self.output)
        self.assertFalse(self.output.exists())

    def test_invalid_or_unusable_data_is_not_silently_discarded(self):
        self.sources([("blank label", "3.25")], [("upenn", "1")])
        with self.assertRaises(audit.AuditError):
            prepare.run_preparation(self.input, self.output)
        self.assertFalse(self.output.exists())

    def test_output_cannot_overwrite_sources_or_escape_ignored_storage(self):
        for output in (self.input, self.input / "nested", audit.WORKSPACE / "tools/concern-ai/priority-experiment"):
            with self.assertRaises(audit.AuditError):
                prepare.run_preparation(self.input, output)


if __name__ == "__main__":
    unittest.main()
