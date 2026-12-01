"""Immutable FT-1 public views, protected pilot registration, and gated C inputs."""
import argparse
from collections import Counter, defaultdict
from decimal import Decimal
import json
import math
from pathlib import Path
import posixpath
import sys
import xml.etree.ElementTree as ET
import zipfile

import core


def xlsx_pilot_texts(path):
    """Read only ID/text/language cells; workbook instructions/labels are not authority."""
    ns = {'m': 'http://schemas.openxmlformats.org/spreadsheetml/2006/main'}
    relation = '{http://schemas.openxmlformats.org/officeDocument/2006/relationships}id'
    with zipfile.ZipFile(path) as archive:
        shared = []
        if 'xl/sharedStrings.xml' in archive.namelist():
            shared = [''.join(n.text or '' for n in item.findall('.//m:t', ns))
                      for item in ET.fromstring(archive.read('xl/sharedStrings.xml'))]
        rels = {r.get('Id'): r.get('Target') for r in ET.fromstring(archive.read('xl/_rels/workbook.xml.rels'))}
        matches = []
        for sheet in ET.fromstring(archive.read('xl/workbook.xml')).findall('m:sheets/m:sheet', ns):
            target = rels[sheet.get(relation)]
            member = target.lstrip('/') if target.startswith('/') else posixpath.normpath('xl/' + target)
            rows = ET.fromstring(archive.read(member)).findall('.//m:sheetData/m:row', ns)
            header = None
            output = []
            for row in rows:
                cells = {}
                for cell in row.findall('m:c', ns):
                    column = ''.join(c for c in cell.get('r', '') if c.isalpha())
                    value = cell.find('m:v', ns)
                    text = value.text if value is not None else ''.join(n.text or '' for n in cell.findall('.//m:t', ns))
                    cells[column] = shared[int(text)] if cell.get('t') == 's' else text or ''
                if header is None:
                    labels = {value.strip().casefold(): col for col, value in cells.items()}
                    if 'case id' in labels and 'concern text' in labels:
                        header = labels
                    continue
                case = cells.get(header['case id'], '').strip()
                text = cells.get(header['concern text'], '')
                if case:
                    if not text.strip():
                        raise core.ContractError('Pilot ID has blank concern text.')
                    output.append({'example_id': case, 'concern_text': text,
                        'language_style': cells.get(header.get('language', ''), ''),
                        'source_sheet': sheet.get('name'), 'source_row': int(row.get('r'))})
            if header is not None:
                matches.append(output)
    if len(matches) != 1 or len(matches[0]) != 60 or len({r['example_id'] for r in matches[0]}) != 60:
        raise core.ContractError('Expected one case table with 60 unique nonblank case IDs.')
    return matches[0]


def register_pilot(path):
    path = Path(path).resolve()
    if path.suffix.lower() == '.xlsx':
        rows = xlsx_pilot_texts(path)
    else:
        rows = core.annotation_texts(path, expected=60)
        rows = [{k: row[k] for k in ('example_id', 'concern_text', 'language_style') if k in row} for row in rows]
    out = core.ROOT / 'input/pilot-texts.jsonl'
    if out.exists():
        raise core.ContractError('Pilot text registration already exists; refusing replacement.')
    before = core.sha_file(path)
    core.write_jsonl(out, rows)
    if core.sha_file(path) != before:
        raise core.ContractError('Pilot workbook changed during read-only extraction.')
    result = {'source_path': str(path), 'source_sha256': before, 'records': len(rows),
              'artifact': str(out.relative_to(core.ROOT)), 'sha256': core.sha_file(out),
              'use': 'protected_text_only', 'human_labels_imported': False, 'rubric_labels_frozen': False}
    core.write_json(core.ROOT / 'input/pilot-registration.json', result, exclusive=True)
    return result


def grams(text):
    value = core.normalized(text)
    return {value[i:i+5] for i in range(len(value)-4)} if len(value) >= 25 else set()


def jaccard(a, b):
    return len(a & b) / len(a | b) if a and b else 0.


class Groups:
    def __init__(self, count):
        self.parent = list(range(count))

    def find(self, index):
        while index != self.parent[index]:
            self.parent[index] = self.parent[self.parent[index]]
            index = self.parent[index]
        return index

    def join(self, left, right):
        a, b = self.find(left), self.find(right)
        self.parent[max(a, b)] = min(a, b)


def related_groups(records, threshold=.85):
    """Exact/normalized plus exact Jaccard joins with lossless prefix filtering."""
    groups = Groups(len(records))
    same = {}
    for i, row in enumerate(records):
        key = core.normalized(row['concern_text'])
        if key in same:
            groups.join(i, same[key])
        else:
            same[key] = i
    reps = sorted(same.values())
    tokens = {i: grams(records[i]['concern_text']) for i in reps}
    frequency = Counter(token for value in tokens.values() for token in value)
    index = defaultdict(list)
    near_pairs = []
    for i in sorted(reps, key=lambda value: (len(tokens[value]), value)):
        value = tokens[i]
        if not value:
            continue
        prefix = sorted(value, key=lambda token: (frequency[token], token))[:len(value)-math.ceil(threshold*len(value))+1]
        candidates = {other for token in prefix for other in index[token]
                      if len(tokens[other]) >= math.ceil(threshold*len(value))}
        for other in sorted(candidates):
            score = jaccard(value, tokens[other])
            if score >= threshold:
                groups.join(i, other)
                near_pairs.append({'left': records[other]['example_id'], 'right': records[i]['example_id'],
                                   'character_5gram_jaccard': score})
        for token in prefix:
            index[token].append(i)
    output = defaultdict(list)
    for i, row in enumerate(records):
        output[groups.find(i)].append(row)
    return list(output.values()), near_pairs, tokens


def pilot_neighbor_exclusions(public, pilot):
    """Conservative extra exclusion: all >=.50 lexical matches plus five nearest."""
    values = [grams(row['concern_text']) for row in public]
    excluded, detail = set(), []
    for row in pilot:
        query = grams(row['concern_text'])
        scores = [(jaccard(query, value), other['example_id']) for other, value in zip(public, values)]
        ranked = sorted((pair for pair in scores if pair[0] > 0), key=lambda pair: (-pair[0], pair[1]))
        chosen = {identity for score, identity in ranked[:5]}
        chosen.update(identity for score, identity in ranked if score >= .50)
        excluded.update(chosen)
        detail.append({'pilot_example_id': row['example_id'], 'excluded_public_ids': sorted(chosen),
                       'top_scores': [{'example_id': identity, 'score': score} for score, identity in ranked[:5]]})
    return excluded, detail


def canonical_views(records, pilot):
    public = [row for row in records if row['role'] in ('train', 'validation')]
    neighbors, pilot_detail = pilot_neighbor_exclusions(public, pilot) if pilot else (set(), [])
    all_rows = records + [{**row, 'role': 'pilot', 'priority': None} for row in pilot]
    groups, near_pairs, _ = related_groups(all_rows)
    train, validation, exclusions, group_details = [], [], [], []
    for members in groups:
        roles = {row['role'] for row in members}
        protected = roles & {'test', 'upenn', 'pilot'}
        neighbor = any(row['example_id'] in neighbors for row in members)
        group_id = core.text_sha('\0'.join(sorted(row['example_id'] for row in members)))
        accepted_ids = []
        for role, destination in (('train', train), ('validation', validation)):
            candidates = [row for row in members if row['role'] == role]
            if not candidates:
                continue
            reasons = []
            if protected: reasons.append('protected_' + '_'.join(sorted(protected)) + '_related_group')
            if role == 'train' and 'validation' in roles: reasons.append('stanford_validation_related_group')
            if neighbor: reasons.append('conservative_pilot_lexical_neighbor')
            if len({row['priority'] for row in candidates}) != 1 or len({Decimal(row['original_urgency_value']) for row in candidates}) != 1:
                reasons.append('conflicting_original_or_mapped_labels')
            if reasons:
                exclusions.extend({'example_id': row['example_id'], 'role': role, 'group_id': group_id,
                                   'reasons': reasons, 'text_sha256': row['text_sha256']} for row in candidates)
                continue
            canonical = min(candidates, key=lambda row: int(row['source_record_ref']))
            destination.append({**canonical, 'leakage_group_id': group_id,
                'canonical_members': [row['example_id'] for row in candidates]})
            accepted_ids.append(canonical['example_id'])
        if len(members) > 1:
            group_details.append({'group_id': group_id, 'roles': sorted(roles),
                'members': [row['example_id'] for row in members], 'accepted_ids': accepted_ids})
    for rows in (train, validation):
        rows.sort(key=lambda row: int(row['source_record_ref']))
    if {r['leakage_group_id'] for r in train} & {r['leakage_group_id'] for r in validation}:
        raise core.ContractError('Related group crosses train/validation.')
    return train, validation, {'excluded_records': exclusions, 'related_groups': group_details,
                              'near_pairs': near_pairs, 'pilot_lexical_exclusions': pilot_detail}


def prepared_source_rows(reference):
    records, hashes = [], {}
    for item in reference['reference_datasets']:
        path = core.WORKSPACE / item['path']
        if core.sha_file(path) != item['sha256']:
            raise core.ContractError('Frozen prepared source mismatch: ' + path.name)
        role = 'upenn' if path.name.startswith('upenn') else path.name.split('.')[1]
        hashes[str(path.relative_to(core.WORKSPACE))] = item['sha256']
        for row in core.read_records(path):
            text = core.input_text(row)
            if core.text_sha(text) != row['post_text_sha256']:
                raise core.ContractError('Source text/hash mismatch.')
            value = {'example_id': role + ':' + row['record_number'], 'concern_text': text,
                     'text_sha256': row['post_text_sha256'], 'source_record_ref': row['record_number'],
                     'source_id': row['dataset_id'], 'source_revision': row['source_revision'], 'role': role,
                     'priority': None, 'original_urgency_value': None}
            if role in ('train', 'validation'):
                label = row['mapped_priority']
                urgency = Decimal(row['original_urgency_value'])
                if not 1 <= urgency <= 7 or label != ('low' if urgency <= 3 else 'moderate' if urgency <= 5 else 'high'):
                    raise core.ContractError('Stanford source mapping is inconsistent.')
                value.update(priority=label, label_id=core.LABELS[label], original_urgency_value=row['original_urgency_value'],
                             label_origin='published_ordinal_proxy', is_augmented=False)
            records.append(value)
    return records, hashes


def prepare_public(pilot_path=None):
    reference = core.verify_reference()
    rows, source_hashes = prepared_source_rows(reference)
    pilot = core.annotation_texts(pilot_path, expected=60) if pilot_path else []
    pilot = [{**row, 'example_id': 'pilot:' + row['example_id']} for row in pilot]
    pilot_sha = core.sha_file(pilot_path) if pilot_path else None
    out = core.ROOT / 'prepared' / ('public-' + pilot_sha[:16] if pilot_sha else 'public-provisional')
    if out.exists():
        raise core.ContractError('Prepared view already exists; no overwrite or regeneration.')
    train, validation, audit = canonical_views(rows, pilot)
    if not train or not validation:
        raise core.ContractError('No eligible train/validation examples remain.')
    out.mkdir(parents=True)
    core.write_jsonl(out/'train.jsonl', train)
    core.write_jsonl(out/'validation.jsonl', validation)
    core.write_json(out/'audit.json', audit)
    artifacts = {str(path.relative_to(core.ROOT)): core.sha_file(path) for path in sorted(out.iterdir()) if path.is_file()}
    manifest = {'protocol': 'FT-1', 'created_at_utc': core.now(), 'source_hashes': source_hashes,
        'pilot_text_path': str(Path(pilot_path).resolve()) if pilot_path else None, 'pilot_text_sha256': pilot_sha,
        'pilot_records': len(pilot), 'pilot_labels_used': False, 'training_ready': bool(pilot),
        'train': {'records': len(train), 'classes': core.distribution(train)},
        'validation': {'records': len(validation), 'classes': core.distribution(validation)},
        'class_weights_B_and_C': core.weights_from_counts(core.distribution(train)),
        'train_artifact': str((out/'train.jsonl').relative_to(core.ROOT)),
        'validation_artifact': str((out/'validation.jsonl').relative_to(core.ROOT)),
        'artifacts': artifacts, 'screening': {'normalized': 'NFKC + casefold + whitespace collapse; input unchanged',
            'near_duplicate_threshold': .85, 'pilot_policy': 'all >=.50 Jaccard and top five positive lexical neighbors excluded',
            'semantic_translation_limit': 'Lexical screening cannot prove absence of semantic paraphrases/translations. No protected-case derivatives are generated; all supplied local training needs independent human exclusion attestation.'},
        'future_final_policy': 'Future final cohort must pass overlap/derivative checks against all actual training before any evaluation; unavailable final labels/texts are never used for tuning.',
        'local_development_frozen': False, 'model_selection_performed': False, 'training_performed': False}
    core.write_json(out/'manifest.json', manifest, exclusive=True)
    return manifest, out/'manifest.json'


def accepted_synthetic(path, public_manifest, pilot_rows):
    rows = core.annotation_texts(path)
    required = ('provenance_id', 'source_group_id', 'generation_method', 'generator_identity', 'generation_method_detail',
                'human_verifier_alias', 'rationale', 'language_style')
    for row in rows:
        if row.get('rubric_version') != core.RUBRIC or row.get('human_priority') not in core.LABELS:
            raise core.ContractError('C requires human priorities under Rubric v2.1.')
        if any(not isinstance(row.get(k), str) or not row[k].strip() for k in required):
            raise core.ContractError('C requires complete generation provenance and human verification.')
        for flag in ('human_verified', 'not_derived_from_evaluation', 'evaluation_exclusion_reviewed'):
            value = row.get(flag)
            if not (value is True or isinstance(value, str) and value == 'true'):
                raise core.ContractError('C requires explicit human verification/exclusion flags.')
        if row['language_style'] not in ('english', 'cebuano_english', 'taglish', 'other'):
            raise core.ContractError('Unknown synthetic language style.')
        row.update(priority=row['human_priority'], label_id=core.LABELS[row['human_priority']], role='synthetic',
                   text_sha256=core.text_sha(core.input_text(row)), is_augmented=True)
    # All prepared sources are text-only protection here; never train from pilot/validation/test.
    known, _ = prepared_source_rows(core.verify_reference(check_files=False))
    protected = [r for r in known if r['role'] != 'train'] + [dict(r, role='pilot') for r in pilot_rows]
    real = core.read_records(core.ROOT/public_manifest['train_artifact'])
    protected_ids = {r['example_id'] for r in protected}
    if any(row.get('parent_example_id') in protected_ids for row in rows):
        raise core.ContractError('Synthetic parent is a protected evaluation example.')
    if len({r['source_group_id'] for r in rows}) != len(rows):
        raise core.ContractError('Use one independently verified synthetic concern per source group.')
    synthetic_ids = {r['example_id'] for r in rows}
    if len(synthetic_ids) != len(rows) or synthetic_ids & {r['example_id'] for r in protected + real}:
        raise core.ContractError('C example IDs must be globally unique.')
    for group in related_groups(protected + real + rows)[0]:
        local = [r for r in group if r['example_id'] in synthetic_ids]
        if local and (len(local) != 1 or len(group) != 1):
            raise core.ContractError('Synthetic input overlaps protected/public/other synthetic text; review whole file.')
    if pilot_rows and pilot_neighbor_exclusions(rows, pilot_rows)[0]:
        # Top-five removal is appropriate for public material, but would arbitrarily reject tiny C pools.
        # Require >=.50 for C plus the mandatory signed semantic/translation review flags.
        if any(jaccard(grams(core.input_text(a)), grams(core.input_text(b))) >= .50 for a in rows for b in pilot_rows):
            raise core.ContractError('Synthetic input is lexically related to protected pilot.')
    if any(not core.distribution(rows)[c] for c in core.LABELS):
        raise core.ContractError('C needs all three classes; approximately 100 each expected, actual counts recorded.')
    return rows


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    sub = parser.add_subparsers(dest='phase', required=True)
    extract = sub.add_parser('register-pilot'); extract.add_argument('--input', type=Path, required=True)
    prepare = sub.add_parser('prepare'); prepare.add_argument('--pilot', type=Path)
    args = parser.parse_args()
    core.offline_guard()
    try:
        if args.phase == 'register-pilot': result = register_pilot(args.input)
        else:
            result, manifest_path = prepare_public(args.pilot)
            result = {k: result[k] for k in ('training_ready', 'pilot_records', 'train', 'validation', 'class_weights_B_and_C')}
            result['manifest'] = str(manifest_path)
        print(json.dumps(result, indent=2))
    except (core.ContractError, OSError, ValueError) as error:
        print(f'FT-1 data refused: {error}', file=sys.stderr); return 2
    return 0


if __name__ == '__main__':
    sys.exit(main())
