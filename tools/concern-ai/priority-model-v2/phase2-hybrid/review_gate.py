"""Read the human review worksheet and refuse an unapproved cohort.

No model, network, database, inference or automatic label fallback exists here.
"""
from collections import Counter
from datetime import date, datetime, timedelta
import hashlib
import json
from pathlib import Path
import sys
import xml.etree.ElementTree as ET
import zipfile

NS = {'s': 'http://schemas.openxmlformats.org/spreadsheetml/2006/main'}
HEADERS = ['Case ID', 'Language style', 'Concern text', 'Human final priority',
           'Human Possible Urgent', 'Review status', 'Reviewer alias', 'Review date',
           'Human rationale', 'Novelty confirmed', 'Notes / revision request',
           'Review completeness', 'Source group']


def worksheet_rows(path):
    """Read source cells, never infer approval from a cached formula or proposal."""
    with zipfile.ZipFile(path) as archive:
        strings = []
        if 'xl/sharedStrings.xml' in archive.namelist():
            for item in ET.fromstring(archive.read('xl/sharedStrings.xml')).findall('s:si', NS):
                strings.append(''.join(t.text or '' for t in item.iterfind('.//s:t', NS)))
        workbook = ET.fromstring(archive.read('xl/workbook.xml'))
        sheets = workbook.findall('s:sheets/s:sheet', NS)
        sheet = next(s for s in sheets if s.attrib['name'] == 'Human review')
        rid = sheet.attrib['{http://schemas.openxmlformats.org/officeDocument/2006/relationships}id']
        rels = ET.fromstring(archive.read('xl/_rels/workbook.xml.rels'))
        target = next(r.attrib['Target'] for r in rels if r.attrib['Id'] == rid)
        target = target.lstrip('/') if target.startswith('/') else 'xl/' + target
        if '..' in Path(target).parts:
            raise ValueError('Unexpected worksheet relationship path.')
        xml = ET.fromstring(archive.read(target))
        result = {}
        for row in xml.findall('s:sheetData/s:row', NS):
            values = {}
            for cell in row.findall('s:c', NS):
                column = ''.join(c for c in cell.attrib['r'] if c.isalpha())
                value = cell.find('s:v', NS)
                if cell.attrib.get('t') == 's':
                    value = strings[int(value.text)] if value is not None else ''
                elif cell.attrib.get('t') == 'inlineStr':
                    value = ''.join(t.text or '' for t in cell.iterfind('.//s:t', NS))
                else:
                    value = value.text if value is not None else ''
                values[column] = value
            result[int(row.attrib['r'])] = values
        return result


def date_valid(value):
    if not value:
        return False
    try:
        numeric = float(value)
        converted = (datetime(1899, 12, 30) + timedelta(days=numeric)).date()
        return 2000 <= converted.year <= 2100
    except (ValueError, TypeError, OverflowError):
        try:
            return 2000 <= date.fromisoformat(str(value)).year <= 2100
        except (ValueError, TypeError):
            return False


def assess(row, expected):
    failures = []
    if row.get('A') != expected['example_id']:
        failures.append('Case ID changed')
    if row.get('B') != expected['language_style']:
        failures.append('Language changed')
    if row.get('C') != expected['concern_text']:
        failures.append('Original concern changed; revisions require explicit reviewed provenance')
    if row.get('M') != expected['source_group_id']:
        failures.append('Source group changed')
    if row.get('D') not in ('Low', 'Moderate', 'High'):
        failures.append('Missing/invalid human final priority')
    if row.get('E') not in ('No', 'Possible Urgent'):
        failures.append('Missing/invalid human escalation decision')
    if row.get('F') != 'Approved':
        failures.append('No explicit Approved review status')
    if not str(row.get('G', '')).strip():
        failures.append('Missing human reviewer alias')
    if not date_valid(row.get('H')):
        failures.append('Missing/invalid review date')
    if not str(row.get('I', '')).strip():
        failures.append('Missing human rationale')
    if row.get('J') != 'Confirmed':
        failures.append('Missing human scenario novelty/evaluation-exclusion confirmation')
    return failures


def main():
    if len(sys.argv) != 3:
        raise SystemExit('Usage: review_gate.py WORKBOOK.xlsx candidates.jsonl')
    path, candidates = map(Path, sys.argv[1:])
    manifest = json.loads((candidates.parent / 'draft-manifest.json').read_text(encoding='utf-8'))
    if hashlib.sha256(candidates.read_bytes()).hexdigest() != manifest['candidates_sha256']:
        raise ValueError('Original candidate artifact hash differs; no silent replacement.')
    records = [json.loads(line) for line in candidates.read_text(encoding='utf-8').splitlines() if line.strip()]
    if len(records) != 90 or len({r['example_id'] for r in records}) != 90:
        raise ValueError('Expected the original unique 90-case draft.')
    cells = worksheet_rows(path)
    if [cells[11].get(chr(65+i), '') for i in range(13)] != HEADERS:
        raise ValueError('Human review header/schema differs.')
    populated = [r for n, r in cells.items() if n >= 12 and r.get('A')]
    if len(populated) != 90 or len({r['A'] for r in populated}) != 90:
        raise ValueError('Expected exactly 90 unique human-review rows.')
    by_id = {r['A']: r for r in populated}
    findings, accepted = {}, []
    for record in records:
        row = by_id.get(record['example_id'], {})
        problems = assess(row, record)
        if problems:
            findings[record['example_id']] = problems
        else:
            accepted.append(row)
    summary = {
        'workbook_sha256': hashlib.sha256(path.read_bytes()).hexdigest(),
        'candidate_sha256': hashlib.sha256(candidates.read_bytes()).hexdigest(),
        'records': 90, 'human_approved_complete': len(accepted),
        'pending_or_incomplete': len(findings),
        'approved_human_priority_distribution': dict(Counter(r['D'] for r in accepted)),
        'calibration_inference_authorized_by_data_gate': len(accepted) == 90,
        'inference_performed': False, 'proposed_labels_used_as_ground_truth': False,
        'pending_reasons': dict(Counter(reason for problems in findings.values() for reason in problems)),
        'pending_case_ids': list(findings),
    }
    print(json.dumps(summary, ensure_ascii=True, indent=2))
    if findings:
        raise SystemExit(2)


if __name__ == '__main__':
    main()
