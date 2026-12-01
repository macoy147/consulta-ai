import csv
from decimal import Decimal
import hashlib
import json
from pathlib import Path
import tempfile
import unittest

import audit
from stanford_mapping_review import CANDIDATES, candidate_priorities, review_stanford


class AuditTests(unittest.TestCase):
    def setUp(self):
        root = audit.WORKSPACE / ".tmp/priority-dataset-audit-tests"
        root.mkdir(parents=True, exist_ok=True)
        self.temporary = tempfile.TemporaryDirectory(dir=root)
        self.root = Path(self.temporary.name).resolve()
        self.assertTrue(self.root.is_relative_to(root.resolve()))
        self.input = self.root / "input"
        self.output = self.root / "output"
        self.input.mkdir()

    def tearDown(self):
        self.temporary.cleanup()

    def csv_file(self, name, rows, header=("id", "post_text", "Urgency_1_7")):
        path = self.input / name
        with path.open("w", encoding="utf-8-sig", newline="") as stream:
            writer = csv.writer(stream)
            writer.writerow(header)
            writer.writerows(rows)
        return path

    def records(self, rows, dataset_id="fixture"):
        path = self.csv_file("fixture.csv", rows)
        return audit.read_records(path, dataset_id)[1]

    def both_sources(self, rows):
        for _, filename, _ in audit.SOURCES:
            self.csv_file(filename, rows)

    def test_exact_mapping_and_original_numeric_integer_spellings(self):
        expected_mapping = {1: "low", 2: "low", 3: "low", 4: "moderate", 5: "moderate", 6: "high", 7: "high"}
        self.assertEqual(audit.MAPPING, expected_mapping)
        for label, expected in expected_mapping.items():
            for raw in (str(label), f" {label}.0 "):
                with self.subTest(raw=raw):
                    parsed, issue = audit.parse_label(raw)
                    self.assertEqual(parsed, label)
                    self.assertEqual(audit.MAPPING[parsed], expected)
                    self.assertIsNone(issue)

    def test_upenn_fractional_labels_are_retained_as_invalid_for_its_integer_scale(self):
        rows = self.records([["1", "Fractional research label", "6.5"]])
        self.assertEqual(rows[0]["original_urgency_label"], "6.5")
        self.assertIsNone(rows[0]["urgency_integer"])
        self.assertIsNone(rows[0]["mapped_priority"])
        self.assertFalse(rows[0]["usable_text_and_label"])
        self.assertEqual(audit.summarize(rows)["unmapped_label_values"], {"6.5": 1})

    def test_all_stanford_half_points_are_valid_without_rounding_or_final_assignment(self):
        values = ["1.5", "2.5", "3.5", "4.5", "5.5", "6.5"]
        rows = self.records([[str(i), "Text " + value, value] for i, value in enumerate(values)], "stanford_2014")
        for value, row in zip(values, rows):
            self.assertEqual(row["original_urgency_value"], value)
            self.assertEqual(row["urgency_value"], value)
            self.assertTrue(row["valid_urgency"])
            self.assertTrue(row["usable_text_and_label"])
            self.assertEqual(row["issues"], [])
            self.assertIsNone(row["mapped_priority"])
            self.assertEqual(row["mapping_status"], "pending_review")
        summary = audit.summarize(rows)
        self.assertEqual(summary["invalid_urgency_labels"], 0)
        self.assertEqual(summary["valid_fractional_urgency_records"], 6)
        self.assertEqual(summary["pending_mapping_review_records"], 6)
        self.assertEqual(summary["original_urgency_distribution"], {value: 1 for value in values})

    def test_stanford_integer_values_also_wait_for_a_complete_reviewed_mapping(self):
        rows = self.records([[str(i), "Text", str(i)] for i in range(1, 8)], "stanford_2014")
        self.assertTrue(all(row["valid_urgency"] and row["mapped_priority"] is None for row in rows))
        self.assertTrue(all(row["candidate_priorities"] for row in rows))

    def test_stanford_validation_rejects_unpublished_steps_without_decimal_precision_loss(self):
        for value in ("3.25", "3.5000000000000000000000000000000001"):
            self.assertEqual(audit.parse_label(value, "stanford_2014"), (None, "unsupported_urgency_step"))
        raw = " 1.5000 "
        row = self.records([["1", "Exact numeric value", raw]], "stanford_2014")[0]
        self.assertEqual(row["original_urgency_value"], raw)
        self.assertEqual(Decimal(row["urgency_value"]), Decimal(raw))

    def test_boundary_candidates_are_explicit_and_only_boundary_records_disagree(self):
        for value in ("1", "1.5", "2", "2.5", "3", "4", "4.5", "5", "6", "6.5", "7"):
            self.assertEqual(len(set(candidate_priorities(Decimal(value)).values())), 1)
        self.assertEqual(candidate_priorities(Decimal("3.5")), {
            "upper_upper": "moderate", "lower_upper": "low", "upper_lower": "moderate", "lower_lower": "low"})
        self.assertEqual(candidate_priorities(Decimal("5.5")), {
            "upper_upper": "high", "lower_upper": "high", "upper_lower": "moderate", "lower_lower": "moderate"})

    def test_full_published_value_counts_reproduce_target_only_as_a_candidate(self):
        frequencies = {"1": 3501, "1.5": 3946, "2": 6427, "2.5": 4624, "3": 3308,
                       "3.5": 1380, "4": 812, "4.5": 862, "5": 2259, "5.5": 1990,
                       "6": 415, "6.5": 66, "7": 14}
        template = self.records([["1", "Synthetic reference", "1"]], "stanford_2014")[0]
        rows = []
        for value, count in frequencies.items():
            priorities = candidate_priorities(Decimal(value))
            rows.extend([{**template, "original_urgency_label": value, "original_urgency_value": value,
                          "urgency_value": value, "candidate_priorities": priorities,
                          "boundary_affected": len(set(priorities.values())) > 1} for _ in range(count)])
        review = review_stanford(rows)
        self.assertEqual(review["matching_candidate_ids"], ["upper_upper"])
        expected = {"upper_upper": (21806, 5313, 2485), "lower_upper": (23186, 3933, 2485),
                    "upper_lower": (21806, 7303, 495), "lower_lower": (23186, 5923, 495)}
        for candidate in review["candidates"]:
            self.assertEqual(tuple(candidate["distribution"][key] for key in audit.CLASSES), expected[candidate["candidate_id"]])
            self.assertEqual(candidate["total_assigned"], 29604)
            self.assertEqual(candidate["status"], "candidate_only_not_adopted")
        self.assertEqual(review["affected_records_by_value"], {"3.5": 1380, "5.5": 1990})
        self.assertEqual(review["affected_records"], 3370)
        self.assertIsNone(review["final_stanford_mapping"])
        self.assertTrue(review["review_required"])

    def test_missing_non_numeric_non_finite_and_out_of_range_labels(self):
        values = {None: "missing_urgency", " ": "missing_urgency", "NaN": "non_finite_urgency",
                  "Infinity": "non_finite_urgency", "text": "non_numeric_urgency",
                  "0": "out_of_range_urgency", "8": "out_of_range_urgency", "1e100000": "out_of_range_urgency"}
        for value, expected in values.items():
            with self.subTest(value=value):
                self.assertEqual(audit.parse_label(value), (None, expected))

    def test_multiline_csv_bom_and_whitespace_only_physical_record(self):
        path = self.input / "multiline.csv"
        path.write_bytes(b'\xef\xbb\xbfid,post_text,Urgency_1_7\r\n1,"first,\r\nsecond",6\r\n \r\n2," ",4\r\n')
        header, rows, errors, blank = audit.read_records(path, "fixture")
        self.assertEqual(header, ["id", "post_text", "Urgency_1_7"])
        self.assertEqual(errors, [])
        self.assertEqual(len(rows), 2)
        self.assertEqual(rows[0]["post_text"], "first,\r\nsecond")
        self.assertEqual((rows[0]["csv_line_start"], rows[0]["csv_line_end"]), (2, 3))
        self.assertEqual(rows[1]["csv_record_number"], 3)
        self.assertEqual(blank[0]["original_fields"], [" "])
        self.assertEqual(blank[0]["raw_record"], " \r\n")
        self.assertEqual(audit.summarize(rows)["blank_post_text"], 1)

    def test_quoted_empty_or_delimited_blank_records_are_not_silently_skipped(self):
        path = self.input / "quoted.csv"
        path.write_text('id,post_text,Urgency_1_7\n" "\n,,\n', encoding="utf-8")
        _, rows, errors, blank = audit.read_records(path, "fixture")
        self.assertEqual((len(rows), len(blank), len(errors)), (2, 0, 0))
        summary = audit.summarize(rows)
        self.assertEqual(summary["missing_post_text"], 1)
        self.assertEqual(summary["blank_post_text"], 1)
        self.assertEqual(summary["malformed_column_count_records"], 1)

    def test_exact_duplicates_preserve_case_and_whitespace_and_report_conflicts(self):
        rows = self.records([["1", "Same", "1"], ["2", "Same", "6"],
                             ["3", "same", "1"], ["4", "Same ", "1"], ["5", " ", "1"]])
        duplicates = audit.summarize(rows)["duplicates"]
        self.assertEqual(duplicates["unique_nonblank_texts"], 3)
        self.assertEqual(duplicates["duplicate_groups"], 1)
        self.assertEqual(duplicates["records_in_duplicate_groups"], 2)
        self.assertEqual(duplicates["excess_duplicate_records"], 1)
        self.assertEqual(duplicates["conflicting_mapped_label_groups"], 1)

    def test_equivalent_original_integer_spellings_do_not_create_label_conflict(self):
        rows = self.records([["1", "Duplicate", "1"], ["2", "Duplicate", "1.0"]])
        self.assertEqual(audit.summarize(rows)["duplicates"]["conflicting_original_label_groups"], 0)

    def test_mapped_and_usable_denominators_are_distinct(self):
        summary = audit.summarize(self.records([["1", "Good", "1"], ["2", "", "4"], ["3", "Fraction", "3.5"]]))
        self.assertEqual(summary["total_records"], 3)
        self.assertEqual(summary["mapped_records"], 2)
        self.assertEqual(summary["usable_records"], 1)
        self.assertEqual(summary["mapped_class_percentages"]["low"], 50.0)
        self.assertEqual(summary["mapped_class_percentages_of_all_records"]["low"], 33.333333)

    def test_text_statistics_use_unmodified_unicode_and_population_statistics(self):
        rows = self.records([["1", "é a", "1"], ["2", "hello", "4"], ["3", " ", "6"]])
        stats = audit.text_statistics(rows)
        self.assertEqual(stats["characters"]["count"], 2)
        self.assertEqual(stats["characters"]["mean"], 4)
        self.assertEqual(stats["characters"]["population_stddev"], 1)
        self.assertEqual(stats["whitespace_words"]["mean"], 1.5)

    def test_samples_are_deterministic_distinct_and_retain_original_label(self):
        rows = self.records([[str(i), "x" * i, "6"] for i in range(1, 5)])
        samples = audit.select_samples(rows, 3)
        self.assertEqual(samples, audit.select_samples(rows, 3))
        self.assertEqual(len(samples["high"]), 3)
        self.assertEqual(len({item["post_text"] for item in samples["high"]}), 3)
        self.assertTrue(all(item["original_urgency_label"] == "6" for item in samples["high"]))

    def test_malformed_rows_retain_all_fields_and_fail_usability(self):
        rows = self.records([["1", "Missing label"], ["2", "Extra field", "4", "retained extra"]])
        self.assertEqual(len(rows), 2)
        self.assertEqual(rows[1]["original_fields"][-1], "retained extra")
        self.assertTrue(all(not row["usable_text_and_label"] for row in rows))
        self.assertEqual(audit.summarize(rows)["malformed_column_count_records"], 2)

    def test_schema_decode_and_quote_errors_are_reported(self):
        cases = [b'other,label\ntext,1\n', b'post_text,post_text,Urgency_1_7\ntext,text,1\n',
                 b'\xff', b'post_text,Urgency_1_7\n"unclosed,1\n']
        for index, data in enumerate(cases):
            path = self.input / f"bad{index}.csv"
            path.write_bytes(data)
            with self.subTest(index=index):
                self.assertTrue(audit.read_records(path, "fixture")[2])

    def test_cross_source_duplicates_remain_identified_separately(self):
        rows = self.records([["1", "Shared text", "1"]])
        other = {**rows[0], "dataset_id": "other", "original_urgency_label": "6", "mapped_priority": "high"}
        groups = audit.duplicate_details(audit.group_texts([rows[0], other]), cross_source=True)
        self.assertEqual(groups[0]["source_ids"], ["fixture", "other"])
        self.assertTrue(groups[0]["conflicting_mapped_labels"])

    def test_prepared_outputs_roundtrip_raw_text_labels_metadata_and_provenance(self):
        self.both_sources([["1", 'Unicode é, "quoted"\nnext line', "1"], ["2", "Fraction", "6.5"]])
        revision = "a" * 40
        manifest = {"revision": revision, "files": [
            {"filename": filename, "sha256": hashlib.sha256((self.input / filename).read_bytes()).hexdigest(),
             "bytes": (self.input / filename).stat().st_size} for _, filename, _ in audit.SOURCES]}
        (self.input / "source.json").write_text(json.dumps(manifest), encoding="utf-8-sig")
        summary = audit.run_audit(self.input, self.output)
        self.assertTrue(summary["audit_complete"])
        self.assertFalse(summary["training_performed"])
        self.assertEqual(summary["revision"], revision)
        with (self.output / "upenn_2023.prepared.csv").open(encoding="utf-8", newline="") as stream:
            rows = list(csv.DictReader(stream))
        self.assertEqual(rows[0]["post_text"], 'Unicode é, "quoted"\nnext line')
        self.assertEqual(json.loads(rows[0]["original_fields_json"]), ["1", rows[0]["post_text"], "1"])
        self.assertEqual(json.loads(rows[0]["source_metadata_json"]), {"id": "1"})
        self.assertEqual(rows[1]["original_urgency_label"], "6.5")
        self.assertEqual(rows[1]["mapped_priority"], "")
        self.assertEqual(rows[1]["usable_text_and_label"], "false")
        with (self.output / "stanford_2014.prepared.csv").open(encoding="utf-8", newline="") as stream:
            stanford = list(csv.DictReader(stream))
        self.assertEqual(stanford[1]["original_urgency_value"], "6.5")
        self.assertEqual(stanford[1]["urgency_value"], "6.5")
        self.assertEqual(stanford[1]["valid_urgency"], "True")
        self.assertEqual(stanford[1]["issues"], "")
        self.assertEqual(stanford[1]["usable_text_and_label"], "true")
        self.assertEqual(stanford[1]["mapping_status"], "pending_review")
        self.assertEqual(stanford[1]["mapped_priority"], "")
        self.assertTrue(all(stanford[1]["candidate_" + name] == "high" for name in CANDIDATES))

    def test_hash_mismatch_and_missing_files_mark_audit_incomplete(self):
        filename = audit.SOURCES[0][1]
        self.csv_file(filename, [["1", "Text", "1"]])
        (self.input / "source.json").write_text(json.dumps({"revision": "a" * 40,
            "files": [{"filename": filename, "sha256": "0" * 64, "bytes": 0}]}), encoding="utf-8")
        summary = audit.run_audit(self.input, self.output)
        self.assertFalse(summary["audit_complete"])
        self.assertTrue(summary["sources"][0]["provenance_errors"])
        self.assertIsNone(summary["sources"][1]["total_records"])
        self.assertFalse(summary["sources"][1]["total_records_complete"])

    def test_paths_cannot_write_dataset_artifacts_outside_ignored_temporary_storage(self):
        with self.assertRaises(audit.AuditError):
            audit.isolated_directory(audit.WORKSPACE / "tools/concern-ai/priority-experiment")
        with self.assertRaises(audit.AuditError):
            audit.run_audit(self.input, self.input / "nested-output")

    def test_invalid_manifest_shapes_and_revisions_are_refused(self):
        for value in ([], {"files": "invalid"}, {"files": ["invalid"]}, {"revision": "main"}):
            (self.input / "source.json").write_text(json.dumps(value), encoding="utf-8")
            with self.subTest(value=value), self.assertRaises(audit.AuditError):
                audit.run_audit(self.input, self.output)


if __name__ == "__main__":
    unittest.main()
