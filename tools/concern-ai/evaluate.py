"""Run only the bundled fictional examples against actual local model processes."""
import argparse
import json
from pathlib import Path
import subprocess
import sys
import time


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--model-directory", required=True)
    parser.add_argument("--output", required=True)
    parser.add_argument("--set", choices=("development", "holdout"), default="development")
    parser.add_argument("--start-index", type=int, default=0)
    args = parser.parse_args()
    here = Path(__file__).resolve().parent
    source = "fictional-holdout.json" if args.set == "holdout" else "fictional-evaluation.json"
    cases = json.loads((here / source).read_text(encoding="utf-8"))
    if not 0 <= args.start_index < len(cases):
        parser.error("Start index must identify a bundled example.")
    results = []
    for case in cases[args.start_index:]:
        started = time.monotonic()
        result = subprocess.run([sys.executable, str(here / "worker.py"), "--model-directory", args.model_directory, "--threads", "2"],
            input=json.dumps({key: case[key] for key in ("title", "description")}), text=True, encoding="utf-8", capture_output=True, timeout=180)
        if result.returncode:
            raise RuntimeError("Fictional inference failed: " + result.stderr[-500:])
        parsed = json.loads(result.stdout)
        entry = {"name": case["name"], "language": case["language"], "seconds": round(time.monotonic() - started, 2),
            "expected_category": case["expected_category"], "expected_sentiment": case["expected_sentiment"], "result": parsed}
        entry["category_match"] = parsed["classification"]["category_code"] == case["expected_category"]
        entry["sentiment_match"] = parsed["sentiment"]["label"] == case["expected_sentiment"]
        ordered = sorted(parsed["classification"]["scores"].values(), reverse=True)
        entry["category_threshold"] = {"minimum_score": 0.75, "minimum_margin": 0.20}
        entry["category_threshold_pass"] = ordered[0] >= 0.75 and ordered[0] - ordered[1] >= 0.20 and not parsed["truncated"]
        if case.get("expected_abstain"):
            entry["abstention_match"] = not entry["category_threshold_pass"]
        results.append(entry)
        Path(args.output).parent.mkdir(parents=True, exist_ok=True)
        Path(args.output).write_text(json.dumps(results, indent=2) + "\n", encoding="utf-8")
        print(json.dumps({key: entry[key] for key in ("name", "seconds", "category_match", "sentiment_match")}), flush=True)


if __name__ == "__main__":
    main()
