"""Remove UPenn overlap with frozen Stanford train/validation/test; never resplit."""
import argparse
import copy
import csv
from datetime import datetime, timezone
import json
from pathlib import Path
import shutil

import audit
import prepare


def read_rows(path):
    with path.open(encoding="utf-8", newline="") as stream:
        reader = csv.DictReader(stream)
        return reader.fieldnames, list(reader)


def write_rows(path, columns, rows):
    if path.is_symlink():
        raise audit.AuditError("Output cannot be a symlink.")
    with path.open("w", encoding="utf-8", newline="") as stream:
        writer = csv.DictWriter(stream, fieldnames=columns)
        writer.writeheader()
        writer.writerows(rows)


def clean_external(directory):
    directory = audit.isolated_directory(directory)
    summary_path = directory / "preparation.json"
    summary = json.loads(summary_path.read_text(encoding="utf-8"))
    for artifact in summary["artifacts"]:
        if audit.sha256_file(directory / artifact["filename"]) != artifact["sha256"]:
            raise audit.AuditError("Prepared input artifact differs from its manifest.")
    frozen = {f"stanford.{name}.csv": audit.sha256_file(directory / f"stanford.{name}.csv") for name in prepare.SPLITS}
    all_stanford = [row for filename in frozen for row in read_rows(directory / filename)[1]]
    text_set = {row["post_text"] for row in all_stanford}
    hash_set = {row["post_text_sha256"] for row in all_stanford}
    columns, upenn = read_rows(directory / "upenn.derived.csv")
    previous_external = read_rows(directory / "upenn.external-evaluation.csv")[1]
    for row in upenn:
        reasons = [reason for reason in json.loads(row["exclusion_reasons_json"])
                   if reason not in {"stanford_train_validation_overlap", "stanford_any_split_overlap"}]
        if row["post_text"] in text_set or row["post_text_sha256"] in hash_set:
            reasons.append("stanford_any_split_overlap")
        row["exclusion_reasons_json"] = json.dumps(reasons)
        row["split"] = "excluded" if reasons else "external_evaluation"
    external = [row for row in upenn if row["split"] == "external_evaluation"]
    excluded = [row for row in upenn if row["split"] == "excluded"]
    if text_set & {row["post_text"] for row in external} or hash_set & {row["post_text_sha256"] for row in external}:
        raise audit.AuditError("UPenn still overlaps a Stanford split.")
    archive = directory / "before-all-splits-protection"
    if not archive.exists():
        archive.mkdir()
        for filename in ("preparation.json", "upenn.derived.csv", "upenn.external-evaluation.csv", "upenn.excluded.csv",
                         "cross-source-overlap.json", "independent-verification.json", "reproducibility-verification.json", "preservation-and-source-manifest.json"):
            path = directory / filename
            if path.is_file():
                shutil.copyfile(path, archive / filename)
    overlaps = json.loads((directory / "cross-source-overlap.json").read_text(encoding="utf-8"))
    for group in overlaps["groups"]:
        group["matches_any_stanford_split"] = any(group["stanford_split_counts"].get(name, 0) for name in prepare.SPLITS)
    overlaps["policy"] = "Exclude every UPenn record matching any Stanford train, validation or held-out test text/hash. Retain original labels and previous within-UPenn conflict exclusions. No Stanford split is regenerated."
    result = {
        "created_at_utc": datetime.now(timezone.utc).isoformat(), "policy": overlaps["policy"],
        "previous_external_records": len(previous_external), "external_evaluation": prepare.population(external),
        "newly_excluded_record_references": [{key: row[key] for key in ("dataset_id", "record_number", "post_text_sha256", "original_urgency_value", "mapped_priority")}
            for row in previous_external if row["record_number"] not in {item["record_number"] for item in external}],
        "all_stanford_split_overlap_exclusions": sum("stanford_any_split_overlap" in json.loads(row["exclusion_reasons_json"]) for row in upenn),
        "total_upenn_exclusions": len(excluded), "frozen_stanford_split_hashes": frozen,
        "exact_text_and_hash_disjoint_from_all_stanford_splits": True,
        "stanford_splits_unchanged": True, "training_performed": False,
    }
    for filename, rows in (("upenn.derived.csv", upenn), ("upenn.external-evaluation.csv", external), ("upenn.excluded.csv", excluded)):
        write_rows(directory / filename, columns, rows)
    audit.write_json(directory / "cross-source-overlap.json", overlaps)
    updated = copy.deepcopy(summary)
    updated["schema_version"] = 2
    updated["external_cleanup"] = result
    updated["upenn"].update(external_evaluation=prepare.population(external), total_excluded_records_union=len(excluded),
        all_stanford_split_overlap_records=result["all_stanford_split_overlap_exclusions"],
        external_records_matching_stanford_heldout_test=0, external_unique_texts_matching_stanford_heldout_test=0)
    updated["cross_source"].update(policy=overlaps["policy"], shared_groups_matching_any_stanford_split=sum(group["matches_any_stanford_split"] for group in overlaps["groups"]))
    updated["verification"]["upenn_external_disjoint_from_all_stanford_splits"] = True
    updated["prior_verification_note"] = "Earlier independent/reproducibility evidence describes the archived pre-cleanup preparation; external-cleanup.json and the model experiment manifest describe the current external cohort."
    for artifact in updated["artifacts"]:
        path = directory / artifact["filename"]
        artifact.update(sha256=audit.sha256_file(path), bytes=path.stat().st_size)
    if any(audit.sha256_file(directory / name) != digest for name, digest in frozen.items()):
        raise audit.AuditError("Frozen Stanford split changed.")
    audit.write_json(summary_path, updated)
    audit.write_json(directory / "external-cleanup.json", result)
    return result


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--directory", type=Path, default=audit.WORKSPACE / ".tmp/priority-dataset-prepared")
    args = parser.parse_args()
    print(json.dumps(clean_external(args.directory), indent=2))
