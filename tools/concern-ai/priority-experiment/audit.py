"""Offline, standard-library-only audit; never trains or loads a model."""
import argparse
from collections import Counter, defaultdict
import csv
from datetime import datetime, timezone
from decimal import Decimal, InvalidOperation
import hashlib
import json
from pathlib import Path
import statistics
import sys

from stanford_mapping_review import CANDIDATES, VALID_VALUES, candidate_priorities, review_stanford


WORKSPACE = Path(__file__).resolve().parents[3]
REPOSITORY = "https://github.com/pcla-code/forum-posts-urgency"
PAPER = "https://educationaldatamining.org/EDM2023/proceedings/2023.EDM-short-papers.29/index.html"
SOURCES = (
    ("upenn_2023", "All_Courses_REDACTED_CODED.csv", "Published training/cross-validation source"),
    ("stanford_2014", "Stanford.csv", "Published external test source; retain separately"),
)
MAPPING = {1: "low", 2: "low", 3: "low", 4: "moderate", 5: "moderate", 6: "high", 7: "high"}
CLASSES = ("low", "moderate", "high")


class AuditError(ValueError):
    pass


def sha256_file(path):
    digest = hashlib.sha256()
    with path.open("rb") as stream:
        for chunk in iter(lambda: stream.read(1024 * 1024), b""):
            digest.update(chunk)
    return digest.hexdigest()


def parse_label(raw, dataset_id="upenn_2023"):
    """Validate the source scale with exact decimals; never round urgency."""
    if raw is None or not raw.strip():
        return None, "missing_urgency"
    try:
        number = Decimal(raw.strip())
    except InvalidOperation:
        return None, "non_numeric_urgency"
    if not number.is_finite():
        return None, "non_finite_urgency"
    if not 1 <= number <= 7:
        return None, "out_of_range_urgency"
    if dataset_id == "stanford_2014":
        if number not in VALID_VALUES:
            return None, "unsupported_urgency_step"
    elif number != number.to_integral_value():
        return None, "non_integer_urgency"
    return number, None


def label_identity(raw):
    if raw is None or not raw.strip():
        return "missing"
    try:
        number = Decimal(raw.strip())
        if number.is_finite() and 1 <= number <= 7:
            return str(number.normalize())
    except InvalidOperation:
        pass
    return "invalid:" + raw


def read_records(path, dataset_id):
    records, errors, blank_csv_records = [], [], []
    header = []
    csv.field_size_limit(16 * 1024 * 1024)
    try:
        with path.open(encoding="utf-8-sig", newline="") as stream:
            # Retain physical lines to distinguish a whitespace-only line from
            # a quoted empty field or a populated record with blank post_text.
            physical_lines = stream.readlines()
            reader = csv.reader(physical_lines, strict=True)
            header = next(reader, [])
            if len(header) != len(set(header)):
                raise AuditError("Duplicate CSV column names.")
            if not {"post_text", "Urgency_1_7"}.issubset(header):
                raise AuditError("Required columns: post_text and Urgency_1_7.")
            text_index, label_index = header.index("post_text"), header.index("Urgency_1_7")
            csv_record_number = 0
            while True:
                start_line = reader.line_num + 1
                try:
                    fields = next(reader)
                except StopIteration:
                    break
                csv_record_number += 1
                raw_record = "".join(physical_lines[start_line - 1:reader.line_num])
                if not raw_record.strip():
                    blank_csv_records.append({"csv_record_number": csv_record_number,
                        "csv_line_start": start_line, "csv_line_end": reader.line_num,
                        "original_fields": fields, "raw_record": raw_record})
                    continue
                text = fields[text_index] if text_index < len(fields) else None
                raw_label = fields[label_index] if label_index < len(fields) else None
                label, label_issue = parse_label(raw_label, dataset_id)
                integer = int(label) if label is not None and label == label.to_integral_value() else None
                candidates = candidate_priorities(label) if dataset_id == "stanford_2014" and label is not None else {}
                priority = MAPPING.get(integer) if dataset_id != "stanford_2014" and label is not None else None
                issues = []
                if len(fields) != len(header):
                    issues.append("column_count_mismatch")
                if text is None:
                    issues.append("missing_post_text")
                elif not text.strip():
                    issues.append("blank_post_text")
                if label_issue:
                    issues.append(label_issue)
                records.append({
                    "dataset_id": dataset_id, "record_number": len(records) + 1,
                    "csv_record_number": csv_record_number,
                    "csv_line_start": start_line, "csv_line_end": reader.line_num,
                    "post_text": text, "original_urgency_label": raw_label,
                    # Exact decimal text, never a binary floating-point score.
                    "original_urgency_value": raw_label,
                    "urgency_value": str(label) if label is not None else None,
                    "valid_urgency": label is not None, "urgency_integer": integer,
                    "mapped_priority": priority,
                    "mapping_status": "invalid_urgency" if label is None else "pending_review" if dataset_id == "stanford_2014" else "mapped",
                    "candidate_priorities": candidates,
                    "boundary_affected": len(set(candidates.values())) > 1,
                    "usable_text_and_label": not issues, "issues": issues,
                    "post_text_sha256": hashlib.sha256(text.encode("utf-8")).hexdigest()
                        if text is not None and text.strip() else None,
                    "source_metadata": {name: fields[i] if i < len(fields) else None
                        for i, name in enumerate(header) if name not in {"post_text", "Urgency_1_7"}},
                    "original_fields": fields,
                })
    except (csv.Error, UnicodeError, AuditError) as error:
        errors.append({"type": type(error).__name__, "message": str(error),
                       "last_csv_line": reader.line_num if "reader" in locals() else None})
    return header, records, errors, blank_csv_records


def percentile(values, fraction):
    ordered = sorted(values)
    position = (len(ordered) - 1) * fraction
    lower = int(position)
    upper = min(lower + 1, len(ordered) - 1)
    return ordered[lower] + (ordered[upper] - ordered[lower]) * (position - lower)


def describe(values):
    if not values:
        return {"count": 0, "min": None, "max": None, "mean": None, "population_stddev": None,
                "p25": None, "median": None, "p75": None, "p95": None, "p99": None}
    return {"count": len(values), "min": min(values), "max": max(values),
            "mean": round(statistics.mean(values), 4),
            "population_stddev": round(statistics.pstdev(values), 4),
            **{key: round(percentile(values, fraction), 4)
               for key, fraction in (("p25", .25), ("median", .5), ("p75", .75), ("p95", .95), ("p99", .99))}}


def text_statistics(records):
    texts = [row["post_text"] for row in records
             if row["post_text"] is not None and row["post_text"].strip()]
    return {"characters": describe([len(text) for text in texts]),
            "whitespace_words": describe([len(text.split()) for text in texts]),
            "definition": "Unmodified decoded text; whitespace words are not model tokenizer tokens."}


def group_texts(records):
    groups = defaultdict(list)
    for row in records:
        if row["post_text_sha256"] is not None:
            # Compare actual cell strings, not hashes, to establish equality.
            groups[row["post_text"]].append(row)
    return groups


def duplicate_details(groups, cross_source=False):
    result = []
    for text, members in groups.items():
        if len(members) < 2 or (cross_source and len({r["dataset_id"] for r in members}) < 2):
            continue
        originals = {label_identity(row["original_urgency_label"]) for row in members}
        mapped = {row["mapped_priority"] for row in members if row["mapped_priority"] is not None}
        result.append({"post_text_sha256": members[0]["post_text_sha256"], "post_text": text,
                       "occurrences": len(members), "source_ids": sorted({r["dataset_id"] for r in members}),
                       "conflicting_original_labels": len(originals) > 1,
                       "conflicting_mapped_labels": None if any(row["mapping_status"] == "pending_review" for row in members) else len(mapped) > 1,
                       "members": [{key: row[key] for key in
                                    ("dataset_id", "record_number", "original_urgency_label", "original_urgency_value", "urgency_value", "mapped_priority", "mapping_status")}
                                   for row in members]})
    return sorted(result, key=lambda group: group["post_text_sha256"])


def select_samples(records, count, field="mapped_priority", values=CLASSES):
    result = {}
    for priority in values:
        unique = {}
        for row in records:
            if row["usable_text_and_label"] and row[field] == priority:
                unique.setdefault(row["post_text"], row)
        candidates = sorted(unique.values(), key=lambda row: (len(row["post_text"]), row["record_number"]))
        selected_count = min(count, len(candidates))
        available, indices = set(range(len(candidates))), []
        for i in range(selected_count):
            target = (len(candidates) - 1) * (i + 1) / (selected_count + 1)
            index = min(available, key=lambda item: (abs(item - target), item))
            indices.append(index)
            available.remove(index)
        indices.sort()
        result[priority] = [{key: candidates[i][key] for key in
                            ("dataset_id", "record_number", "original_urgency_label", "original_urgency_value", "urgency_value", "urgency_integer",
                             "valid_urgency", "mapped_priority", "mapping_status", "candidate_priorities", "post_text", "source_metadata")}
                           for i in indices]
    return result


def summarize(records):
    issues = Counter(issue for row in records for issue in row["issues"])
    originals = Counter(row["urgency_integer"] for row in records if row["urgency_integer"] is not None)
    numeric_values = Counter(Decimal(row["urgency_value"]) for row in records if row["valid_urgency"])
    mapped = Counter(row["mapped_priority"] for row in records if row["mapped_priority"] is not None)
    usable = Counter(row["mapped_priority"] for row in records if row["usable_text_and_label"])
    groups = group_texts(records)
    duplicates = duplicate_details(groups)
    mapped_total = sum(mapped.values())
    return {
        "total_records": len(records),
        "missing_post_text": issues["missing_post_text"], "blank_post_text": issues["blank_post_text"],
        "missing_or_blank_post_text": issues["missing_post_text"] + issues["blank_post_text"],
        "invalid_urgency_labels": sum(1 for row in records if not row["valid_urgency"]),
        "valid_urgency_records": sum(numeric_values.values()),
        "valid_fractional_urgency_records": sum(count for value, count in numeric_values.items() if value != value.to_integral_value()),
        "valid_but_unmapped_records": sum(row["valid_urgency"] and row["mapped_priority"] is None for row in records),
        "pending_mapping_review_records": sum(row["mapping_status"] == "pending_review" for row in records),
        "invalid_urgency_reasons": {name: count for name, count in sorted(issues.items()) if "urgency" in name},
        "unmapped_label_values": dict(sorted(Counter(row["original_urgency_label"] or ""
            for row in records if row["mapped_priority"] is None).items())),
        "observed_label_values": dict(sorted(Counter(row["original_urgency_label"] or "" for row in records).items())),
        "malformed_column_count_records": issues["column_count_mismatch"],
        "original_urgency_distribution": {str(value.normalize()): numeric_values[value] for value in sorted(numeric_values)},
        "original_integer_urgency_distribution": {str(label): originals[label] for label in range(1, 8)},
        "mapped_records": mapped_total, "mapped_distribution": {name: mapped[name] for name in CLASSES},
        "mapped_class_percentages": {name: round(100 * mapped[name] / mapped_total, 6) if mapped_total else None for name in CLASSES},
        "mapped_class_percentages_of_all_records": {name: round(100 * mapped[name] / len(records), 6) if records else None for name in CLASSES},
        "usable_records": sum(usable.values()), "usable_mapped_distribution": {name: usable[name] for name in CLASSES},
        "usable_mapped_records": sum(usable[name] for name in CLASSES),
        "duplicates": {
            "definition": "Exact decoded, nonblank post_text cell equality; no case, whitespace or Unicode normalization.",
            "unique_nonblank_texts": len(groups), "duplicate_groups": len(duplicates),
            "records_in_duplicate_groups": sum(item["occurrences"] for item in duplicates),
            "excess_duplicate_records": sum(item["occurrences"] - 1 for item in duplicates),
            "conflicting_original_label_groups": sum(item["conflicting_original_labels"] for item in duplicates),
            "conflicting_mapped_label_groups": None if any(row["mapping_status"] == "pending_review" for row in records) else sum(item["conflicting_mapped_labels"] is True for item in duplicates),
        },
        "text_length_statistics": text_statistics(records),
        "usable_text_length_statistics": text_statistics([row for row in records if row["usable_text_and_label"]]),
    }


def write_json(path, value):
    if path.is_symlink():
        raise AuditError("Output files must not be symlinks.")
    path.write_text(json.dumps(value, ensure_ascii=False, indent=2, allow_nan=False) + "\n", encoding="utf-8")


def write_prepared(path, records, source):
    if path.is_symlink():
        raise AuditError("Output files must not be symlinks.")
    columns = ["dataset_id", "source_filename", "source_revision", "record_number", "csv_record_number", "csv_line_start", "csv_line_end",
               "post_text", "original_urgency_label", "original_urgency_value", "urgency_value", "valid_urgency", "urgency_integer",
               "mapped_priority", "mapping_status", "boundary_affected", "usable_text_and_label",
               "issues", "post_text_sha256", "exact_text_occurrences", "source_metadata_json", "original_fields_json"]
    columns += ["candidate_" + name for name in CANDIDATES]
    groups = group_texts(records)
    with path.open("w", encoding="utf-8", newline="") as stream:
        writer = csv.DictWriter(stream, fieldnames=columns)
        writer.writeheader()
        for row in records:
            output = {name: row.get(name) for name in columns}
            output.update(source_filename=source["filename"], source_revision=source["revision"],
                          usable_text_and_label=str(row["usable_text_and_label"]).lower(),
                          issues=";".join(row["issues"]),
                          exact_text_occurrences=len(groups[row["post_text"]]) if row["post_text_sha256"] else 0,
                          source_metadata_json=json.dumps(row["source_metadata"], ensure_ascii=False),
                          original_fields_json=json.dumps(row["original_fields"], ensure_ascii=False))
            output.update({"candidate_" + name: row["candidate_priorities"].get(name) for name in CANDIDATES})
            writer.writerow(output)


def isolated_directory(path, workspace=WORKSPACE):
    workspace = workspace.resolve()
    temporary = (workspace / ".tmp").resolve()
    resolved = Path(path).resolve()
    if not temporary.is_relative_to(workspace) or not resolved.is_relative_to(temporary) or resolved == temporary:
        raise AuditError("Dataset inputs and audit outputs must be inside this workspace's ignored .tmp directory.")
    return resolved


def run_audit(input_directory, output_directory, samples_per_class=3):
    input_directory = isolated_directory(input_directory)
    output_directory = isolated_directory(output_directory)
    if input_directory.is_relative_to(output_directory) or output_directory.is_relative_to(input_directory):
        raise AuditError("Input and output directories must be separate, non-overlapping directories.")
    output_directory.mkdir(parents=True, exist_ok=True)
    manifest_path = input_directory / "source.json"
    if manifest_path.is_symlink():
        raise AuditError("Source manifests must not be symlinks.")
    manifest = json.loads(manifest_path.read_text(encoding="utf-8-sig")) if manifest_path.is_file() else {}
    if (not isinstance(manifest, dict) or not isinstance(manifest.get("files", []), list)
            or any(not isinstance(item, dict) for item in manifest.get("files", []))):
        raise AuditError("Source manifest must be an object with a file-metadata list.")
    revision = manifest.get("revision")
    if revision is not None and (not isinstance(revision, str) or len(revision) != 40
                                 or any(character not in "0123456789abcdef" for character in revision)):
        raise AuditError("Source revision must be a full lowercase Git commit hash.")
    reports, all_records, duplicates, samples = [], [], {}, {}
    for dataset_id, filename, published_role in SOURCES:
        path = input_directory / filename
        source = {"dataset_id": dataset_id, "filename": filename, "repository": REPOSITORY,
                  "revision": revision, "published_role": published_role,
                  "url": f"https://raw.githubusercontent.com/pcla-code/forum-posts-urgency/{revision}/{filename}" if revision else None}
        if not path.is_file() or path.is_symlink():
            reports.append({"source": source, "total_records": None, "total_records_complete": False,
                            "parsing_errors": [{"type": "MissingInput", "message": "Missing input file or disallowed symlink."}]})
            continue
        source.update(sha256=sha256_file(path), bytes=path.stat().st_size)
        expected = next((item for item in manifest.get("files", []) if item.get("filename") == filename), None)
        provenance_errors = []
        if expected and (expected.get("sha256", "").lower() != source["sha256"] or expected.get("bytes") != source["bytes"]):
            provenance_errors.append("Source bytes/hash differ from the download manifest.")
        source["download_manifest_verified"] = expected is not None and not provenance_errors
        header, records, errors, blank_csv_records = read_records(path, dataset_id)
        reports.append({"source": source, "csv_header": header, **summarize(records),
                        "raw_csv_data_records": len(records) + len(blank_csv_records),
                        "blank_csv_records": len(blank_csv_records),
                        "excluded_blank_csv_records": blank_csv_records,
                        "total_records_complete": not errors, "parsing_errors": errors,
                        "provenance_errors": provenance_errors})
        all_records.extend(records)
        duplicates[dataset_id] = duplicate_details(group_texts(records))
        if dataset_id == "stanford_2014":
            values = sorted({row["urgency_value"] for row in records if row["valid_urgency"]}, key=Decimal)
            samples[dataset_id] = {"mapping_status": "pending_review", "by_original_urgency_value": select_samples(records, samples_per_class, "urgency_value", values)}
        else:
            samples[dataset_id] = {"mapping_status": "mapped", "by_mapped_class": select_samples(records, samples_per_class)}
        write_prepared(output_directory / f"{dataset_id}.prepared.csv", records, source)
    cross = duplicate_details(group_texts(all_records), cross_source=True)
    stanford_records = [row for row in all_records if row["dataset_id"] == "stanford_2014"]
    stanford_review = review_stanford(stanford_records)
    complete = all(row["total_records_complete"] and not row.get("provenance_errors")
                   and not row.get("malformed_column_count_records") for row in reports)
    summary = {
        "schema_version": 2, "created_at_utc": datetime.now(timezone.utc).isoformat(),
        "research_source": PAPER, "repository": REPOSITORY, "revision": revision,
        "input_directory": str(input_directory), "output_directory": str(output_directory),
        "audit_complete": complete, "training_performed": False, "model_or_database_access": False,
        "mapping": {"upenn_2023": {str(label): priority for label, priority in MAPPING.items()}, "stanford_2014": None},
        "fractional_label_policy": "Stanford half-step values 1..7 are valid exact decimal scores. Final Stanford classes remain unset pending boundary review; candidate assignments are separate and never rounded.",
        "percentage_denominators": {"mapped_class_percentages": "All records with an adopted mapped class; currently UPenn only.",
                                    "mapped_class_percentages_of_all_records": "All data records, excluding separately reported wholly whitespace CSV records."},
        "record_count_definition": "Header excluded; wholly whitespace physical records are accounted for separately, not treated as posts. Delimited/quoted blank fields remain data records.",
        "preparation_policy": "All parsed records retained; no deduplication, re-labeling, text cleaning, pooling, splitting or training.",
        "sample_selection": "Unique usable texts nearest evenly spaced raw-character-length quantiles; deterministic source-order tie breaks.",
        "sources": reports,
        "stanford_mapping_review": stanford_review,
        "combined": {**summarize(all_records),
                     "raw_csv_data_records": sum(row.get("raw_csv_data_records", 0) for row in reports),
                     "blank_csv_records": sum(row.get("blank_csv_records", 0) for row in reports)},
        "cross_source_duplicates": {"shared_unique_texts": len(cross),
            "records_in_shared_groups": sum(item["occurrences"] for item in cross),
            "conflicting_original_label_groups": sum(item["conflicting_original_labels"] for item in cross),
            "conflicting_mapped_label_groups": None if stanford_records else sum(item["conflicting_mapped_labels"] is True for item in cross)},
        "next_stage": "Review Stanford boundary ambiguity and candidate evidence before adopting a mapping. No training is authorized.",
    }
    write_json(output_directory / "audit.json", summary)
    write_json(output_directory / "samples.json", samples)
    write_json(output_directory / "duplicates.json", {"within_source": duplicates, "cross_source": cross})
    write_json(output_directory / "stanford-mapping-review.json", stanford_review)
    stanford_source = next((report["source"] for report in reports if report["source"]["dataset_id"] == "stanford_2014"), None)
    if stanford_source is not None:
        write_prepared(output_directory / "stanford-boundary-records.csv", [row for row in stanford_records if row["boundary_affected"]], stanford_source)
    value_path = output_directory / "stanford-value-distribution.csv"
    candidate_path = output_directory / "stanford-candidate-distributions.csv"
    if value_path.is_symlink() or candidate_path.is_symlink():
        raise AuditError("Output files must not be symlinks.")
    with value_path.open("w", encoding="utf-8", newline="") as stream:
        writer = csv.writer(stream)
        writer.writerow(["dataset_id", "original_urgency_value", "records", *["candidate_" + name for name in CANDIDATES], "boundary_affected"])
        counts = Counter(Decimal(row["urgency_value"]) for row in stanford_records if row["valid_urgency"])
        for value, count in sorted(counts.items()):
            priorities = candidate_priorities(value)
            writer.writerow(["stanford_2014", str(value), count, *priorities.values(), len(set(priorities.values())) > 1])
    with candidate_path.open("w", encoding="utf-8", newline="") as stream:
        writer = csv.writer(stream)
        writer.writerow(["dataset_id", "candidate_id", "rule", "mapped_class", "records", "published_target", "delta", "matches_published_target", "status"])
        for candidate in stanford_review["candidates"]:
            for priority in CLASSES:
                writer.writerow(["stanford_2014", candidate["candidate_id"], candidate["rule"], priority, candidate["distribution"][priority],
                    stanford_review["published_target"][priority], candidate["delta_from_published_target"][priority],
                    candidate["matches_published_target"], candidate["status"]])
    distribution_path = output_directory / "class-distributions.csv"
    if distribution_path.is_symlink():
        raise AuditError("Output files must not be symlinks.")
    with distribution_path.open("w", encoding="utf-8", newline="") as stream:
        writer = csv.writer(stream)
        writer.writerow(["dataset_id", "mapped_class", "records", "percent_of_mapped_records", "percent_of_all_records", "usable_records"])
        for report in reports:
            if report["total_records"] is None:
                continue
            if report["source"]["dataset_id"] == "stanford_2014":
                continue  # Final Stanford classes remain unset pending review.
            for priority in CLASSES:
                writer.writerow([report["source"]["dataset_id"], priority, report["mapped_distribution"][priority],
                    report["mapped_class_percentages"][priority], report["mapped_class_percentages_of_all_records"][priority],
                    report["usable_mapped_distribution"][priority]])
    return summary


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--input-directory", type=Path, default=WORKSPACE / ".tmp/priority-dataset")
    parser.add_argument("--output-directory", type=Path, default=WORKSPACE / ".tmp/priority-dataset-audit")
    parser.add_argument("--samples-per-class", type=int, choices=range(1, 21), default=3)
    args = parser.parse_args(argv)
    try:
        summary = run_audit(args.input_directory, args.output_directory, args.samples_per_class)
    except (AuditError, OSError, ValueError) as error:
        print(f"Audit failed: {error}", file=sys.stderr)
        return 2
    for report in summary["sources"]:
        print(f"{report['source']['dataset_id']}: {report['total_records']} records; complete={report['total_records_complete']}")
        if report["total_records"] is not None:
            print(f"  missing/blank={report['missing_or_blank_post_text']}; invalid labels={report['invalid_urgency_labels']}; "
                  f"duplicate excess={report['duplicates']['excess_duplicate_records']}; usable={report['usable_records']}")
            print(f"  raw CSV records={report['raw_csv_data_records']}; separate whitespace-only records={report['blank_csv_records']}")
            print(f"  malformed column-count rows={report['malformed_column_count_records']}")
            print("  original: " + ", ".join(f"{label}={count}" for label, count in report["original_urgency_distribution"].items()))
            if report["source"]["dataset_id"] == "stanford_2014":
                print(f"  valid fractional labels={report['valid_fractional_urgency_records']}; final mapping=pending review")
            else:
                print("  mapped: " + ", ".join(f"{name}={report['mapped_distribution'][name]} ({report['mapped_class_percentages'][name]}% of mapped)" for name in CLASSES))
        print(f"  parsing errors={len(report['parsing_errors'])}; provenance errors={len(report.get('provenance_errors', []))}")
    print(f"Cross-source shared exact texts: {summary['cross_source_duplicates']['shared_unique_texts']}")
    for candidate in summary["stanford_mapping_review"]["candidates"]:
        print(f"Stanford candidate {candidate['candidate_id']}: {candidate['distribution']}; target match={candidate['matches_published_target']}; not adopted")
    print(f"Boundary-affected records: {summary['stanford_mapping_review']['affected_records']}")
    print(f"Outputs: {args.output_directory.resolve()}")
    print("Audit only. No training, model loading, database access or application integration.")
    return 0 if summary["audit_complete"] else 2


if __name__ == "__main__":
    raise SystemExit(main())
