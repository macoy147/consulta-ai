"""Actual pinned-model checks against explicitly fictional source notes."""
import argparse
import json
from pathlib import Path
import time

from worker import MODEL, SummaryError, sha256, sources_from, summarize


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--runtime-directory', required=True)
    parser.add_argument('--output', required=True)
    parser.add_argument('--work-directory', required=True)
    parser.add_argument('--examples', default=str(Path(__file__).with_name('fictional-organizer-holdout.json')))
    parser.add_argument('--threads', type=int, default=2, choices=range(1, 5))
    args = parser.parse_args()
    examples = json.loads(Path(args.examples).read_text(encoding='utf-8'))
    results = []
    for example in examples:
        started = time.monotonic()
        row = {'id': example['id']}
        try:
            result = summarize(example['notes'], args.runtime_directory, args.work_directory, args.threads)
            selected = result['selected_source_ids']
            snippets = [text for section in result['sections'].values() for text in section]
            sources = sources_from(example['notes'])
            grounded = all(text in example['notes'] for text in snippets) and sorted(snippets) == sorted(sources)
            semantic = all(selected[section] == [] for section in example.get('required_empty', []))
            semantic = semantic and not any(value in example.get('forbidden_ids', []) for ids in selected.values() for value in ids)
            if 'expected' in example:
                semantic = semantic and selected == example['expected']
            if 'expected_actions' in example:
                semantic = semantic and selected['actions'] == example['expected_actions']
            if 'expected_follow_up' in example:
                semantic = semantic and selected['follow_up'] == example['expected_follow_up']
            row.update({'passed': grounded and semantic, 'grounded': grounded, 'semantic_checks': semantic, 'result': result})
        except SummaryError as error:
            row.update({'passed': False, 'error_code': error.code})
        row['seconds'] = round(time.monotonic() - started, 2)
        results.append(row)
        print(json.dumps({key: row[key] for key in ['id', 'passed', 'seconds']}), flush=True)
        Path(args.output).parent.mkdir(parents=True, exist_ok=True)
        Path(args.output).write_text(json.dumps({'model': MODEL, 'mode': 'organize_notes',
                                               'policy_version': 'organize-all-sources-v1', 'threads': args.threads,
                                               'examples': Path(args.examples).name,
                                               'worker_sha256': sha256(Path(__file__).with_name('worker.py')),
                                               'results': results}, indent=2, ensure_ascii=False) + '\n', encoding='utf-8')
    print(json.dumps({'passed': sum(row['passed'] for row in results), 'total': len(results)}))


if __name__ == '__main__':
    main()
