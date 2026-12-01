"""Bounded, anonymous public Kaggle discovery; never use account credentials."""
import argparse
from datetime import datetime, timezone
import hashlib
import json
from pathlib import Path
import sys
import urllib.parse
import urllib.request

sys.stdout.reconfigure(encoding='utf-8')
WORKSPACE = Path(__file__).resolve().parents[4]
ROOT = WORKSPACE / '.tmp/priority-model-v2/kaggle-public-audit'
TERMS = [
    'university student complaints', 'student complaint', 'academic advising',
    'academic support requests', 'student help requests', 'university support ticket',
    'student academic problems', 'student feedback complaints', 'college student concerns',
    'academic risk narrative', 'academic probation', 'student counseling academic concerns',
    'university case management', 'student service requests', 'academic issue classification',
    'education support tickets',
]


def fetch(url, destination):
    if destination.exists():
        raise RuntimeError('Preserve existing download: ' + str(destination))
    request = urllib.request.Request(url, headers={'User-Agent': 'CONSULTA-AI-public-data-audit'})
    with urllib.request.urlopen(request, timeout=35) as response:
        blob = response.read(50_000_001)
        if len(blob) > 50_000_000:
            raise RuntimeError('Public source exceeds bounded 50 MB limit')
        content_type = response.headers.get('Content-Type')
    destination.parent.mkdir(parents=True, exist_ok=True)
    with destination.open('xb') as stream:
        stream.write(blob)
    return blob, {'url': url, 'path': str(destination.relative_to(ROOT)),
                  'bytes': len(blob), 'sha256': hashlib.sha256(blob).hexdigest(),
                  'content_type': content_type, 'retrieved_at_utc': datetime.now(timezone.utc).isoformat()}


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('mode', choices=['search', 'triage', 'metadata', 'download'])
    parser.add_argument('--ref')
    parser.add_argument('--version', type=int)
    args = parser.parse_args()
    ROOT.mkdir(parents=True, exist_ok=True)
    entries, errors = [], []
    if args.mode == 'search':
        before = {}
        previous = WORKSPACE / '.tmp/priority-model-v2/academic-advising-public-audit'
        before.update(json.loads((previous / 'audit/preservation-before.json').read_text(encoding='utf-8')))
        for folder in [previous, WORKSPACE / 'tools/concern-ai/priority-model-v2/academic-advising-public-audit']:
            for path in folder.rglob('*'):
                if path.is_file():
                    before[str(path.relative_to(WORKSPACE))] = hashlib.sha256(path.read_bytes()).hexdigest()
        with (ROOT / 'preservation-before.json').open('x', encoding='utf-8') as stream:
            json.dump(before, stream, indent=2)
        for index, term in enumerate(TERMS, 1):
            url = 'https://www.kaggle.com/api/v1/datasets/list?' + urllib.parse.urlencode({'search': term, 'pageSize': 20})
            try:
                blob, entry = fetch(url, ROOT / f'search/{index:02}.json')
                entries.append(entry)
                results = json.loads(blob)
                print(json.dumps({'term': term, 'results': [{'ref': r.get('ref'), 'title': r.get('title'), 'license': r.get('licenseName')} for r in results]}, ensure_ascii=False), flush=True)
            except Exception as error:
                errors.append({'term': term, 'error': type(error).__name__ + ': ' + str(error)})
                print(json.dumps(errors[-1]), flush=True)
        destination = ROOT / 'search-manifest.json'
    elif args.mode == 'triage':
        refs = [
            'liamyyc/university-student-support-ticket-dataset',
            'coderanand/university-query-priority-classification',
            'aritrikadhara/student-query-triage-dataset-for-nlp-6000-rows',
            'omarsobhy14/university-students-complaints-and-reports',
            'sheshanksingh/complaint',
            'iskakovyerassyl/university-student-complaints-dataset-in-kazakh',
            'tobiasbueck/erman-university-helpdesk-tickets',
            'sahibchouhan/academic-support-queries-for-nlp-classification',
            'zara2099/student-psychological-counseling-dataset',
            'yogagustirachmadi/indonesian-campus-complaints',
        ]
        for ref in refs:
            try:
                blob, entry = fetch('https://www.kaggle.com/api/v1/datasets/view/' + ref,
                                    ROOT / ('metadata/' + ref.replace('/', '__') + '.json'))
                entries.append(entry)
                info = json.loads(blob)
                print(json.dumps({'ref': ref, 'version': info.get('currentVersionNumber'),
                                  'keys': list(info)}, ensure_ascii=True), flush=True)
            except Exception as error:
                errors.append({'ref': ref, 'error': type(error).__name__ + ': ' + str(error)})
                print(json.dumps(errors[-1]), flush=True)
        destination = ROOT / 'triage-manifest.json'
    else:
        ref = args.ref or ''
        if len(ref.split('/')) != 2 or any(not part.replace('-', '').replace('_', '').isalnum() for part in ref.split('/')):
            raise RuntimeError('Expected public owner/slug')
        if args.mode == 'metadata':
            url = 'https://www.kaggle.com/api/v1/datasets/view/' + ref
            destination = ROOT / ('metadata/' + ref.replace('/', '__') + '.json')
        else:
            if not args.version or args.version < 1:
                raise RuntimeError('Explicit public version required')
            url = 'https://www.kaggle.com/api/v1/datasets/download/' + ref + '?datasetVersionNumber=' + str(args.version)
            destination = ROOT / ('source/' + ref.replace('/', '__') + f'__v{args.version}.zip')
        _, entry = fetch(url, destination)
        entries.append(entry)
        destination = destination.with_suffix(destination.suffix + '.download.json')
    with destination.open('x', encoding='utf-8') as stream:
        json.dump({'files': entries, 'errors': errors, 'anonymous_public_only': True,
                   'remote_code_executed': False}, stream, indent=2)
    print(json.dumps({'manifest': str(destination), 'downloads': len(entries), 'errors': len(errors)}), flush=True)


if __name__ == '__main__':
    main()
