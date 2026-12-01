"""Read-only source structure and family audit; no inference or application imports."""
from collections import Counter, defaultdict
import csv
import hashlib
import io
import json
from pathlib import Path
import re
import sys
import unicodedata
import zipfile

sys.stdout.reconfigure(encoding='utf-8')
HERE = Path(__file__).resolve().parent
WORKSPACE = HERE.parents[3]
ROOT = WORKSPACE / '.tmp/priority-model-v2/kaggle-public-audit'
sys.path.insert(0, str(HERE.parent / 'ft-1'))
import core
import data


def write(path, value):
    core.write_json(path, value, exclusive=True)


def norm(text):
    return ' '.join(unicodedata.normalize('NFKC', text).casefold().split())


def template(text):
    value = norm(text)
    # Source-only grouping proxy: punctuation/case, amounts and time/number slots.
    # Never change candidate text or derive labels from this representation.
    value = re.sub(r'\b(?:i am calm but|i am calm|i am writing to (?:politely request|report|let u know that)|please|pls|asap|urgent|help)\b', ' ', value)
    value = re.sub(r'\d+(?:[.,:]\d+)*', ' NUMBER ', value)
    value = re.sub(r'[^\w\s]', ' ', value)
    return ' '.join(value.split())


def duplicates(rows, key):
    counts = Counter(key(r['concern_text']) for r in rows)
    return {'unique': len(counts), 'duplicate_groups': sum(v > 1 for v in counts.values()),
            'rows_in_duplicate_groups': sum(v for v in counts.values() if v > 1),
            'extra_copies': sum(v-1 for v in counts.values())}


def public_rows():
    path = ROOT / 'source/liamyyc__university-student-support-ticket-dataset__v1.zip'
    rows, inventory = [], []
    with zipfile.ZipFile(path) as archive:
        for item in archive.infolist():
            assert item.file_size < 5_000_000 and Path(item.filename).name == item.filename
            blob = archive.read(item.filename)
            parsed = list(csv.DictReader(io.StringIO(blob.decode('utf-8-sig')), strict=True))
            assert all(set(r) == {'Query_ID', 'Query_Text', 'Department', 'Priority_Label'} for r in parsed)
            inventory.append({'member': item.filename, 'bytes': len(blob), 'rows': len(parsed),
                              'sha256': hashlib.sha256(blob).hexdigest()})
            for i, row in enumerate(parsed, 2):
                rows.append({'example_id': row['Query_ID'], 'concern_text': row['Query_Text'],
                             'original_priority': row['Priority_Label'], 'department': row['Department'],
                             'source_file': item.filename, 'source_row': i,
                             'source_split': 'train' if '_train.' in item.filename else 'test',
                             'role': 'Kaggle_public'})
    assert len(rows) == 5000 and len({r['example_id'] for r in rows}) == 5000
    return rows, inventory


def main():
    out = ROOT / 'structural'
    if out.exists():
        raise RuntimeError('Structural audit already exists; preserve it.')
    rows, inventory = public_rows()
    groups, near, _ = data.related_groups(rows, .85)
    union = data.Groups(len(rows))
    by_id = {r['example_id']: i for i, r in enumerate(rows)}
    for group in groups:
        for r in group[1:]:
            union.join(by_id[group[0]['example_id']], by_id[r['example_id']])
    templates = {}
    for i, r in enumerate(rows):
        key = template(r['concern_text'])
        if key in templates:
            union.join(i, templates[key])
        else:
            templates[key] = i
    families = defaultdict(list)
    for i, r in enumerate(rows):
        families[union.find(i)].append(r)
    membership = {}
    for group in families.values():
        name = 'KAG-' + core.text_sha('\0'.join(sorted(r['example_id'] for r in group)))[:16]
        for r in group:
            membership[r['example_id']] = name
    shared = [g for g in families.values() if len({r['source_split'] for r in g}) > 1]
    summary = {
        'total_rows': len(rows), 'blank_text': sum(not r['concern_text'].strip() for r in rows),
        'source_label_counts': dict(Counter(r['original_priority'] for r in rows)),
        'department_counts': dict(Counter(r['department'] for r in rows)),
        'exact': duplicates(rows, lambda t: t), 'normalized': duplicates(rows, norm),
        'number_wrapper_template': duplicates(rows, template),
        'near_threshold': .85, 'near_edges': len(near), 'near_components': len(groups),
        'near_template_family_proxies': len(families),
        'multi_record_family_proxies': sum(len(g) > 1 for g in families.values()),
        'cross_split_family_proxies': len(shared),
        'test_rows_in_shared_families': sum(r['source_split'] == 'test' for g in shared for r in g),
        'exact_cross_split_texts': len({r['concern_text'] for r in rows if r['source_split'] == 'train'} & {r['concern_text'] for r in rows if r['source_split'] == 'test'}),
        'inventory': inventory,
        'family_limitation': 'Lexical/template connected components are proxies, not verified independent generated scenarios; no published source_group_id exists.',
    }
    write(out / 'summary.json', summary)
    write(out / 'family-membership.public.json', membership)
    write(out / 'near-pairs.public.json', near)
    core.write_jsonl(out / 'records.public.jsonl', rows)
    print(json.dumps(summary, indent=2), flush=True)


if __name__ == '__main__':
    main()
