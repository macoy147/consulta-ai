"""Prepare isolated, exact-text-grouped datasets; never train or load a model."""
import argparse
from collections import Counter
import csv
from datetime import datetime, timezone
from decimal import Decimal
import hashlib
import json
from pathlib import Path
import random
import sys

import audit
from stanford_mapping_review import TARGET


DEFAULT_SEED = 20261101
SPLITS = ("train", "validation", "test")
WEIGHTS = (8, 1, 1)
POLICY_ID = "consulta-ai-ordinal-boundaries-v1"
POLICY = {
    "id": POLICY_ID,
    "authority": "Approved CONSULTA.AI experiment operational preprocessing decision, 2026-11-01",
    "stanford": {"low": "1.0 <= u <= 3.0", "moderate": "3.0 < u <= 5.0", "high": "5.0 < u <= 7.0"},
    "upenn": {"low": [1, 2, 3], "moderate": [4, 5], "high": [6, 7]},
    "rationale": ["Preserves ordinal ordering", "Reproduces the published 2026 Stanford class totals on the audited snapshot"],
    "attribution_limit": "The inspected publications do not explicitly document the Stanford 3.5/5.5 boundary assignments. This experiment adopts them operationally; no claim of original-author endorsement is made.",
    "original_values": "Unmodified original cell strings plus exact decimal text; no rounding",
}


def mapped_priority(raw, dataset_id):
    value, issue = audit.parse_label(raw, dataset_id)
    if issue:
        raise audit.AuditError(f"Cannot prepare invalid urgency: {issue}")
    return "low" if value <= 3 else "moderate" if value <= 5 else "high"


def adopt_mapping(records):
    result = []
    for original in records:
        if not original["usable_text_and_label"]:
            raise audit.AuditError("Preparation requires valid, nonblank, structurally complete source records.")
        row = {**original, "mapped_priority": mapped_priority(original["original_urgency_value"], original["dataset_id"]),
               "mapping_status": "mapped", "mapping_policy_id": POLICY_ID,
               "text_group_id": "sha256:" + original["post_text_sha256"],
               "split": "", "exclusion_reasons": []}
        result.append(row)
    return result


def exact_groups(records):
    """Equality is actual text equality; detect a hash collision rather than merge it."""
    groups = {}
    hashes = {}
    for row in records:
        text, digest = row["post_text"], row["post_text_sha256"]
        if digest != hashlib.sha256(text.encode("utf-8")).hexdigest():
            raise audit.AuditError("Text hash does not match the unmodified source cell.")
        if digest in hashes and hashes[digest] != text:
            raise audit.AuditError("SHA-256 collision detected; grouping cannot proceed.")
        hashes[digest] = text
        groups.setdefault(text, []).append(row)
    return groups


def partition_conflicts(records):
    clean, excluded, conflicts = [], [], []
    for members in exact_groups(records).values():
        values = {Decimal(row["urgency_value"]) for row in members}
        priorities = {row["mapped_priority"] for row in members}
        original_conflict, mapped_conflict = len(values) > 1, len(priorities) > 1
        if original_conflict or mapped_conflict:
            conflicts.append({
                "text_group_id": members[0]["text_group_id"], "post_text_sha256": members[0]["post_text_sha256"],
                "records": len(members), "conflicting_original_labels": original_conflict,
                "conflicting_mapped_labels": mapped_conflict,
                "original_numeric_values": [str(value) for value in sorted(values)],
                "mapped_labels": sorted(priorities),
                "members": [{key: row[key] for key in ("dataset_id", "record_number", "csv_record_number",
                    "csv_line_start", "csv_line_end", "original_urgency_value", "mapped_priority")} for row in members],
            })
            for row in members:
                row["exclusion_reasons"].append("conflicting_duplicate_labels")
                row["split"] = "excluded"
            excluded.extend(members)
        else:
            clean.extend(members)
    return clean, excluded, sorted(conflicts, key=lambda item: item["text_group_id"])


def target_counts(total):
    """Largest-remainder integer apportionment, with train/validation/test tie order."""
    result = [total * weight // sum(WEIGHTS) for weight in WEIGHTS]
    remaining = total - sum(result)
    order = sorted(range(3), key=lambda i: (-(total * WEIGHTS[i] % sum(WEIGHTS)), i))
    for index in order[:remaining]:
        result[index] += 1
    return dict(zip(SPLITS, result))


def grouped_stratified_split(records, seed=DEFAULT_SEED):
    """Row-weighted stratification with indivisible, single-label exact-text groups."""
    result = {name: [] for name in SPLITS}
    groups = list(exact_groups(records).values())
    rng = random.Random(seed)
    targets = {}
    for priority in audit.CLASSES:
        class_groups = []
        for group in groups:
            if len({row["mapped_priority"] for row in group}) != 1 or len({Decimal(row["urgency_value"]) for row in group}) != 1:
                raise audit.AuditError("Conflicting duplicate groups must be excluded before splitting.")
            if group[0]["mapped_priority"] == priority:
                class_groups.append(group)
        class_groups.sort(key=lambda group: group[0]["post_text_sha256"])
        rng.shuffle(class_groups)
        # Preserve seeded random tie order; place the largest indivisible groups first.
        class_groups.sort(key=lambda group: -len(group))
        targets[priority] = target_counts(sum(map(len, class_groups)))
        assigned = {name: 0 for name in SPLITS}
        for group in class_groups:
            name = max(SPLITS, key=lambda split: targets[priority][split] - assigned[split])
            for row in group:
                row["split"] = name
            result[name].extend(group)
            assigned[name] += len(group)
    for rows in result.values():
        rows.sort(key=lambda row: row["record_number"])
    verify_split_isolation(result)
    return result, targets


def verify_split_isolation(splits):
    seen_hashes, seen_texts = {}, {}
    for name, rows in splits.items():
        for row in rows:
            for key, seen in ((row["post_text_sha256"], seen_hashes), (row["post_text"], seen_texts)):
                if key in seen and seen[key] != name:
                    raise audit.AuditError("Exact text or text hash crosses Stanford split boundaries.")
                seen[key] = name


def protect_upenn(stanford, upenn):
    """Protect against Stanford train+validation; separately disclose held-out test matches."""
    stanford_groups, upenn_groups = exact_groups(stanford), exact_groups(upenn)
    overlaps = []
    protected_texts = {row["post_text"] for row in stanford if row["split"] in ("train", "validation")}
    for text in sorted(stanford_groups.keys() & upenn_groups.keys(), key=lambda value: hashlib.sha256(value.encode("utf-8")).hexdigest()):
        stanford_rows, upenn_rows = stanford_groups[text], upenn_groups[text]
        counts = Counter(row["split"] for row in stanford_rows)
        overlaps.append({
            "text_group_id": stanford_rows[0]["text_group_id"], "post_text_sha256": stanford_rows[0]["post_text_sha256"],
            "stanford_records": len(stanford_rows), "upenn_records": len(upenn_rows),
            "stanford_split_counts": dict(sorted(counts.items())),
            "matches_training_or_validation": text in protected_texts,
            "matches_heldout_test": counts["test"] > 0,
            "conflicting_original_labels_across_sources": len({Decimal(row["urgency_value"]) for row in stanford_rows + upenn_rows}) > 1,
            "conflicting_mapped_labels_across_sources": len({row["mapped_priority"] for row in stanford_rows + upenn_rows}) > 1,
            "stanford_record_numbers": [row["record_number"] for row in stanford_rows],
            "upenn_record_numbers": [row["record_number"] for row in upenn_rows],
            "stanford_original_values": [row["original_urgency_value"] for row in stanford_rows],
            "upenn_original_values": [row["original_urgency_value"] for row in upenn_rows],
        })
    overlap_records = 0
    for row in upenn:
        if row["post_text"] in protected_texts:
            overlap_records += 1
            row["exclusion_reasons"].append("stanford_train_validation_overlap")
        row["split"] = "excluded" if row["exclusion_reasons"] else "external_evaluation"
    external = [row for row in upenn if not row["exclusion_reasons"]]
    if any(row["post_text"] in protected_texts for row in external):
        raise audit.AuditError("UPenn external evaluation overlaps Stanford development data.")
    return external, overlaps, overlap_records


def population(records):
    groups = exact_groups(records)
    counts = Counter(row["mapped_priority"] for row in records)
    return {"records": len(records), "text_groups": len(groups),
            "class_distribution": {name: counts[name] for name in audit.CLASSES},
            "class_percentages": {name: round(100 * counts[name] / len(records), 6) if records else None for name in audit.CLASSES},
            "duplicate_groups": sum(len(rows) > 1 for rows in groups.values()),
            "records_in_duplicate_groups": sum(len(rows) for rows in groups.values() if len(rows) > 1),
            "excess_duplicate_records": len(records) - len(groups)}


def load_sources(input_directory):
    manifest_path = input_directory / "source.json"
    if manifest_path.is_symlink() or not manifest_path.is_file():
        raise audit.AuditError("Preparation requires the source.json provenance manifest.")
    manifest = json.loads(manifest_path.read_text(encoding="utf-8-sig"))
    if not isinstance(manifest, dict) or not isinstance(manifest.get("files"), list) or any(not isinstance(item, dict) for item in manifest["files"]):
        raise audit.AuditError("Invalid source manifest.")
    revision = manifest.get("revision")
    if not isinstance(revision, str) or len(revision) != 40 or any(c not in "0123456789abcdef" for c in revision):
        raise audit.AuditError("Preparation requires a full lowercase source Git revision.")
    sources, records = {}, {}
    for dataset_id, filename, _ in audit.SOURCES:
        path = input_directory / filename
        expected = [entry for entry in manifest["files"] if entry.get("filename") == filename]
        if len(expected) != 1 or not path.is_file() or path.is_symlink():
            raise audit.AuditError(f"Missing or ambiguous source/provenance: {filename}")
        digest = audit.sha256_file(path)
        if expected[0].get("sha256") != digest or expected[0].get("bytes") != path.stat().st_size:
            raise audit.AuditError(f"Source hash/size mismatch: {filename}")
        header, rows, errors, blank = audit.read_records(path, dataset_id)
        if errors or any(not row["usable_text_and_label"] for row in rows) or not rows:
            raise audit.AuditError(f"Source requires audit review before preparation: {filename}")
        records[dataset_id] = adopt_mapping(rows)
        sources[dataset_id] = {"dataset_id": dataset_id, "filename": filename, "revision": revision,
            "repository": audit.REPOSITORY, "sha256": digest, "bytes": path.stat().st_size,
            "csv_header": header, "records": len(rows), "raw_csv_records": len(rows) + len(blank),
            "separately_accounted_whitespace_records": blank}
    # A hash collision across the two sources must also fail, before overlap handling.
    exact_groups([row for rows in records.values() for row in rows])
    return sources, records


def write_records(path, records, sources):
    if path.is_symlink():
        raise audit.AuditError("Output files must not be symlinks.")
    columns = ["dataset_id", "source_filename", "source_revision", "record_number", "csv_record_number",
               "csv_line_start", "csv_line_end", "post_text", "original_urgency_value", "original_urgency_label",
               "urgency_value", "mapped_priority", "mapping_policy_id", "post_text_sha256", "text_group_id",
               "split", "exclusion_reasons_json", "source_metadata_json", "original_fields_json"]
    with path.open("w", encoding="utf-8", newline="") as stream:
        writer = csv.DictWriter(stream, fieldnames=columns)
        writer.writeheader()
        for row in sorted(records, key=lambda item: item["record_number"]):
            source = sources[row["dataset_id"]]
            output = {key: row.get(key) for key in columns}
            output.update(source_filename=source["filename"], source_revision=source["revision"],
                exclusion_reasons_json=json.dumps(row["exclusion_reasons"]),
                source_metadata_json=json.dumps(row["source_metadata"], ensure_ascii=False),
                original_fields_json=json.dumps(row["original_fields"], ensure_ascii=False))
            writer.writerow(output)


def run_preparation(input_directory, output_directory, seed=DEFAULT_SEED):
    input_directory, output_directory = audit.isolated_directory(input_directory), audit.isolated_directory(output_directory)
    if input_directory.is_relative_to(output_directory) or output_directory.is_relative_to(input_directory):
        raise audit.AuditError("Input and output must be separate, non-overlapping ignored directories.")
    sources, records = load_sources(input_directory)
    stanford, upenn = records["stanford_2014"], records["upenn_2023"]
    clean, stanford_excluded, stanford_conflicts = partition_conflicts(stanford)
    _, upenn_conflict_records, upenn_conflicts = partition_conflicts(upenn)
    splits, targets = grouped_stratified_split(clean, seed)
    external, overlaps, overlap_record_count = protect_upenn(stanford, upenn)
    upenn_excluded = [row for row in upenn if row["exclusion_reasons"]]
    protected_hashes = {row["post_text_sha256"] for name in ("train", "validation") for row in splits[name]}
    test_hashes = {row["post_text_sha256"] for row in splits["test"]}
    if protected_hashes & {row["post_text_sha256"] for row in external}:
        raise audit.AuditError("UPenn external-evaluation hash intersects Stanford development data.")
    summary = {
        "schema_version": 1, "created_at_utc": datetime.now(timezone.utc).isoformat(),
        "mapping_policy": POLICY, "seed": seed, "target_ratios": dict(zip(SPLITS, (0.8, 0.1, 0.1))),
        "split_algorithm": "Per mapped class: largest-remainder row targets; groups initially sorted by SHA-256, shuffled with Python random.Random(seed), then stable-sorted largest first; each whole group assigned to largest remaining row deficit, split-order tie break train/validation/test. Output rows sorted by source record number.",
        "group_definition": "Exact decoded post_text equality; no normalization; group id is SHA-256 of UTF-8 cell text; collisions fail closed.",
        "conflict_policy": "Exclude the entire exact-text group if original numeric urgency OR mapped priority differs. No voting or relabeling; consistent duplicates remain.",
        "sources": sources,
        "stanford": {"raw": population(stanford), "published_2026_target": TARGET,
            "raw_mapping_matches_published_target": population(stanford)["class_distribution"] == TARGET,
            "excluded_conflicting_groups": len(stanford_conflicts),
            "excluded_conflicting_records": len(stanford_excluded),
            "excluded_mapped_conflict_groups": sum(group["conflicting_mapped_labels"] for group in stanford_conflicts),
            "clean": population(clean), "per_class_integer_targets": targets,
            "splits": {name: {**population(rows), "percentage_of_clean_records": round(100 * len(rows) / len(clean), 6) if clean else None,
                "delta_from_class_targets": {priority: sum(row["mapped_priority"] == priority for row in rows) - targets[priority][name] for priority in audit.CLASSES}}
                for name, rows in splits.items()}},
        "upenn": {"raw": population(upenn), "excluded_own_conflicting_groups": len(upenn_conflicts),
            "excluded_own_conflicting_records": len(upenn_conflict_records),
            "train_validation_overlap_records_before_other_exclusions": overlap_record_count,
            "excluded_for_both_conflict_and_overlap": sum(len(row["exclusion_reasons"]) > 1 for row in upenn),
            "total_excluded_records_union": len(upenn_excluded), "external_evaluation": population(external),
            "external_records_matching_stanford_heldout_test": sum(row["post_text_sha256"] in test_hashes for row in external),
            "external_unique_texts_matching_stanford_heldout_test": len({row["post_text_sha256"] for row in external} & test_hashes)},
        "cross_source": {"shared_exact_text_groups": len(overlaps),
            "all_records_in_shared_groups": sum(group["stanford_records"] + group["upenn_records"] for group in overlaps),
            "shared_groups_matching_training_or_validation": sum(group["matches_training_or_validation"] for group in overlaps),
            "shared_groups_with_conflicting_original_labels": sum(group["conflicting_original_labels_across_sources"] for group in overlaps),
            "shared_groups_with_conflicting_mapped_labels": sum(group["conflicting_mapped_labels_across_sources"] for group in overlaps),
            "policy": "Exclude all UPenn records matching any clean Stanford training or validation text, including consistent copies. Stanford-conflict-only texts do not enter development. Stanford-heldout-test-only matches are disclosed and retained unless independently excluded for UPenn conflicts; evaluation sets must not be described as mutually independent where such matches remain."},
        "verification": {"stanford_hashes_disjoint_across_splits": True, "upenn_external_disjoint_from_stanford_train_validation": True,
            "all_clean_stanford_records_assigned_once": sum(map(len, splits.values())) == len(clean)},
        "preparation_complete": True, "training_performed": False, "model_or_database_access": False,
        "next_stage": "Review prepared splits before authorizing any training. No production integration.",
    }
    if not summary["verification"]["all_clean_stanford_records_assigned_once"]:
        raise audit.AuditError("Stanford row allocation is incomplete.")
    for source in sources.values():
        if audit.sha256_file(input_directory / source["filename"]) != source["sha256"]:
            raise audit.AuditError("Source changed during preparation.")
    output_directory.mkdir(parents=True, exist_ok=True)
    exports = {"stanford.derived.csv": stanford, "stanford.clean.csv": clean,
               "stanford.excluded-conflicts.csv": stanford_excluded, "upenn.derived.csv": upenn,
               "upenn.external-evaluation.csv": external, "upenn.excluded.csv": upenn_excluded}
    exports.update({f"stanford.{name}.csv": rows for name, rows in splits.items()})
    for filename, rows in exports.items():
        write_records(output_directory / filename, rows, sources)
    audit.write_json(output_directory / "conflicting-groups.json", {"stanford_2014": stanford_conflicts, "upenn_2023": upenn_conflicts})
    audit.write_json(output_directory / "cross-source-overlap.json", {"groups": overlaps, "policy": summary["cross_source"]["policy"]})
    summary["artifacts"] = [{"filename": filename, "sha256": audit.sha256_file(output_directory / filename),
                             "bytes": (output_directory / filename).stat().st_size}
                            for filename in sorted([*exports, "conflicting-groups.json", "cross-source-overlap.json"])]
    audit.write_json(output_directory / "preparation.json", summary)
    return summary


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--input-directory", type=Path, default=audit.WORKSPACE / ".tmp/priority-dataset")
    parser.add_argument("--output-directory", type=Path, default=audit.WORKSPACE / ".tmp/priority-dataset-prepared")
    parser.add_argument("--seed", type=int, default=DEFAULT_SEED)
    args = parser.parse_args(argv)
    try:
        summary = run_preparation(args.input_directory, args.output_directory, args.seed)
    except (audit.AuditError, OSError, ValueError) as error:
        print(f"Preparation failed: {error}", file=sys.stderr)
        return 2
    stanford, upenn = summary["stanford"], summary["upenn"]
    print(f"Mapping: {POLICY_ID}; CONSULTA.AI operational decision; seed={args.seed}")
    print(f"Stanford raw={stanford['raw']['records']}; distribution={stanford['raw']['class_distribution']}; published target match={stanford['raw_mapping_matches_published_target']}")
    print(f"Conflicting groups excluded={stanford['excluded_conflicting_groups']}; excluded records={stanford['excluded_conflicting_records']}; clean={stanford['clean']['records']}")
    for name, result in stanford["splits"].items():
        print(f"  {name}: {result['records']} ({result['percentage_of_clean_records']}%); {result['class_distribution']}; text groups={result['text_groups']}")
    print(f"Shared source texts={summary['cross_source']['shared_exact_text_groups']}; UPenn training/validation-overlap records={upenn['train_validation_overlap_records_before_other_exclusions']}")
    print(f"UPenn own-conflict exclusions={upenn['excluded_own_conflicting_records']}; total exclusions={upenn['total_excluded_records_union']}; external={upenn['external_evaluation']['records']}; {upenn['external_evaluation']['class_distribution']}")
    print(f"UPenn external records also in Stanford held-out test={upenn['external_records_matching_stanford_heldout_test']}")
    print(f"Outputs: {args.output_directory.resolve()}")
    print("Preparation only. No training, model loading, database access or application integration.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
