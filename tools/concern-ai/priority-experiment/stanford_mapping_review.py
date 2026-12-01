"""Candidate boundary analysis only; no final Stanford mapping is selected."""
from collections import Counter
from decimal import Decimal

FOLLOWUP = "https://educationaldatamining.org/edm2026/proceedings/2026.EDM.short-papers.257/index.html"
TARGET = {"low": 21806, "moderate": 5313, "high": 2485}
CLASSES = ("low", "moderate", "high")
VALID_VALUES = tuple(Decimal(value) / 2 for value in range(2, 15))
CANDIDATES = {
    "upper_upper": {"low_max": "3", "moderate_max": "5", "boundary_3.5": "moderate", "boundary_5.5": "high"},
    "lower_upper": {"low_max": "3.5", "moderate_max": "5", "boundary_3.5": "low", "boundary_5.5": "high"},
    "upper_lower": {"low_max": "3", "moderate_max": "5.5", "boundary_3.5": "moderate", "boundary_5.5": "moderate"},
    "lower_lower": {"low_max": "3.5", "moderate_max": "5.5", "boundary_3.5": "low", "boundary_5.5": "moderate"},
}


def candidate_priorities(value):
    if not value.is_finite() or value not in VALID_VALUES:
        raise ValueError("Candidates apply only to valid Stanford half-step labels from 1 through 7.")
    return {name: "low" if value <= Decimal(rule["low_max"])
            else "moderate" if value <= Decimal(rule["moderate_max"]) else "high"
            for name, rule in CANDIDATES.items()}


def review_stanford(records):
    valid = [row for row in records if row["valid_urgency"]]
    affected = [row for row in valid if row["boundary_affected"]]
    candidates = []
    for name, rule in CANDIDATES.items():
        counts = Counter(row["candidate_priorities"][name] for row in valid)
        distribution = {priority: counts[priority] for priority in CLASSES}
        candidates.append({
            "candidate_id": name, **rule,
            "rule": f"low: 1 <= u <= {rule['low_max']}; moderate: {rule['low_max']} < u <= {rule['moderate_max']}; high: {rule['moderate_max']} < u <= 7",
            "distribution": distribution, "total_assigned": sum(distribution.values()),
            "percent_of_valid_records": {priority: round(100 * counts[priority] / len(valid), 6) if valid else None for priority in CLASSES},
            "delta_from_published_target": {priority: counts[priority] - TARGET[priority] for priority in CLASSES},
            "matches_published_target": distribution == TARGET,
            "status": "candidate_only_not_adopted",
        })
    return {
        "dataset_id": "stanford_2014", "source_filename": "Stanford.csv",
        "source": FOLLOWUP, "source_locator": "Section 3.3 Data Labeling, Table 2; PDF page 3",
        "published_target": TARGET, "published_total": sum(TARGET.values()),
        "valid_urgency_records": len(valid), "invalid_urgency_records": len(records) - len(valid),
        "candidates": candidates,
        "matching_candidate_ids": [item["candidate_id"] for item in candidates if item["matches_published_target"]],
        "affected_records": len(affected),
        "affected_records_by_value": dict(sorted(Counter(row["urgency_value"] for row in affected).items(), key=lambda item: Decimal(item[0]))),
        "affected_record_references": [{key: row[key] for key in
            ("dataset_id", "record_number", "csv_record_number", "csv_line_start", "csv_line_end",
             "original_urgency_label", "original_urgency_value", "urgency_value", "post_text_sha256", "candidate_priorities")}
            for row in affected],
        "affected_records_file": "stanford-boundary-records.csv",
        "scope_of_candidates": "Four contiguous, order-preserving choices for the 3.5 and 5.5 boundaries, retaining the stated integer groups. No rounding; no non-monotonic or arbitrary reassignment search.",
        "methodology_status": "Half-point boundary operators are not explicit in the inspected 2026 paper; no implementation is linked there. The inspected 2023 scripts do not define a three-level mapping.",
        "inference_limit": "An exact total match identifies a consistent candidate on these bytes; it does not establish the authors' implementation or authorize adoption.",
        "final_stanford_mapping": None, "review_required": True, "training_authorized": False,
    }
