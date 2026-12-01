"""Exactly four new user-authorized smoke concerns, never evaluation cohorts."""
import argparse
import hashlib
import json
from pathlib import Path
from unittest.mock import patch
import urllib.error
from runtime import SOURCE, REFERENCE, PriorityRuntime, classify_priority

CASES = (
    ('TEST-LOW', 'Sir, pwede ko mangutana unsay topics nga angay nako basahon before our discussion next week? Gusto lang ko maka-prepare daan.', 'Low', False),
    ('TEST-MODERATE', 'I missed one graded activity because I was sick. I am back in class now, but I need help knowing what I should do to catch up.', 'Moderate', False),
    ('TEST-HIGH', 'I have already failed several major assessments in this required subject even after attending consultations, and I may not pass the course.', 'High', False),
    ('TEST-HIGH-URGENT', 'My required final practical is this afternoon, but I still cannot access the assessment link. I already contacted the instructor and I am currently unable to take the exam.', 'High', True),
)


def main():
    parser = argparse.ArgumentParser(); parser.add_argument('--output', required=True)
    target = Path(parser.parse_args().output)
    if target.exists():
        raise SystemExit('Preserve the existing smoke record; do not repeat automatically.')
    results = []
    for case_id, text, expected, urgent in CASES:
        result = classify_priority(text)
        passed = result['status'] == 'ok' and result['priority'] == expected and result['possible_urgent'] == urgent
        item = {'test_id': case_id, 'concern': text, 'result': result, 'success': passed}
        results.append(item);print(json.dumps(item, ensure_ascii=True), flush=True)
        if result['status'] != 'ok':
            break
    with patch.object(PriorityRuntime, 'transport', side_effect=urllib.error.URLError('Simulated unreachable service')):
        unavailable = classify_priority('A new fictional connection failure probe.')
    failure_pass = unavailable['status'] == 'unavailable' and unavailable['priority'] is None and unavailable['possible_urgent'] is None
    unchanged = all(hashlib.sha256((SOURCE/n).read_bytes()).hexdigest() == digest for n,digest in REFERENCE['files'].items())
    report = {'tests': results, 'failure_handling': failure_pass, 'unavailable_result': unavailable,
              'frozen_implementation_reused': True, 'frozen_classifier_modified': not unchanged,
              'gate_passed': len(results) == 4 and all(r['success'] for r in results) and failure_pass and unchanged}
    target.parent.mkdir(parents=True, exist_ok=True)
    with target.open('x', encoding='utf8') as stream:json.dump(report, stream, indent=2, ensure_ascii=False)
    print('PRIORITY AI BACKEND SMOKE TEST')
    print(json.dumps({k:v for k,v in report.items() if k not in ('tests','unavailable_result')}),flush=True)
    return 0 if report['gate_passed'] else 1


if __name__ == '__main__':raise SystemExit(main())
