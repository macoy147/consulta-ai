"""Measure real worker output against the existing fictional study-load fixture."""
import argparse
import json
from pathlib import Path
import re
import subprocess
import sys
import time


def distance(left, right):
    previous = list(range(len(right) + 1))
    for i, a in enumerate(left, 1):
        current = [i]
        for j, b in enumerate(right, 1):
            current.append(min(current[-1] + 1, previous[j] + 1, previous[j - 1] + (a != b)))
        previous = current
    return previous[-1]


def normalize(text):
    return " ".join(text.replace("|", " ").split()).casefold()


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--output", required=True)
    args = parser.parse_args()
    app = Path(__file__).resolve().parents[2]
    started = time.monotonic()
    process = subprocess.run([sys.executable, str(app / "tools/trocr/worker.py"),
                              "--image", str(app / "public/samples/study-load-sample.png"),
                              "--model-dir", str(app / "storage/ai/trocr/model"), "--threads", "2"],
                             capture_output=True, text=True, timeout=210)
    result = json.loads(process.stdout)
    evidence = {"fixture": "public/samples/study-load-sample.png", "exit_code": process.returncode,
                "wall_seconds": round(time.monotonic() - started, 3), "stderr_empty": process.stderr == "",
                "result": result}
    if result.get("ok"):
        truth = (app / "tests/Fixtures/study-load-sample.txt").read_text(encoding="utf-8")
        expected, recognized = normalize(truth), normalize(result["text"])
        evidence.update({"normalized_character_error_rate": round(distance(expected, recognized) / len(expected), 5),
                         "normalized_word_error_rate": round(distance(expected.split(), recognized.split()) / len(expected.split()), 5),
                         "all_identity_values_present": all(normalize(value) in recognized for value in
                             ["Alex Sample", "20000001", "BSIT", "Third Year", "3B", "First Semester", "2026-2027", "Sample only"]),
                         "all_subject_cells_present": all(normalize(value) in recognized for value in
                             ["EDP-311-A", "IT311", "LEC", "3", "MWF", "08:00-09:00", "LAB-1", "EDP-312-A", "IT312",
                              "TTH", "09:00-10:30", "LAB-2", "EDP-107-A", "GE107", "10:00-11:00", "R-301"])})
    output = Path(args.output)
    output.parent.mkdir(parents=True, exist_ok=True)
    output.write_text(json.dumps(evidence, indent=2) + "\n", encoding="utf-8")
    print(json.dumps({k: v for k, v in evidence.items() if k != "result"}))
    return process.returncode


if __name__ == "__main__":
    sys.exit(main())
