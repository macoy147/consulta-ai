"""Prepare fictional draft material only. No model, network or database API."""
from collections import Counter
from datetime import datetime, timezone
import hashlib
import json
from pathlib import Path
import re
import unicodedata

HERE = Path(__file__).resolve().parent
WORKSPACE = HERE.parents[3]
ROOT = WORKSPACE / '.tmp/priority-model-v2/phase2-hybrid'


def digest(value):
    return hashlib.sha256(value).hexdigest()


def normalized(text):
    return ' '.join(re.findall(r'\w+', unicodedata.normalize('NFKC', text).casefold()))


def main():
    source = ROOT / 'draft-scenarios.txt'
    output = ROOT / 'candidates.jsonl'
    if output.exists():
        raise SystemExit('Draft package already exists. Preserve it; do not silently regenerate.')
    cases = []
    for number, line in enumerate(source.read_text(encoding='utf-8').splitlines(), 1):
        if not line.strip():
            continue
        language, priority, family, urgent, text, rationale = line.split('|')
        cases.append({
            'example_id': f'CAL2-{number:03d}',
            'source_group_id': f'P2-S{number:03d}',
            'scenario_family': family,
            'concern_text': text,
            'language_style': language,
            'proposed_priority': priority,
            'proposed_possible_urgent': urgent,
            'proposed_rationale': rationale,
            'proposal_status': 'AI-assisted draft; not human ground truth',
            'human_final_priority': None,
            'human_possible_urgent': None,
            'review_status': 'Pending',
            'reviewer_alias': None,
            'review_date': None,
            'human_rationale': None,
            'novelty_confirmed': None,
            'source_type': 'fictional',
            'rubric_version': 'v2.1',
            'generation_method': 'Newly authored fictional Phase 2 scenarios; not retrieved, paraphrased or translated from an opened source record.',
            'origin_qualification': 'Generator has prior DEV60/project context. Independent generation lineage and family exclusion are not proven. Human novelty review required.',
            'text_sha256': digest(text.encode('utf-8')),
        })
    assert len(cases) == 90
    assert len({r['example_id'] for r in cases}) == 90
    assert len({r['source_group_id'] for r in cases}) == 90
    assert len({r['scenario_family'] for r in cases}) == 90
    assert len({r['concern_text'] for r in cases}) == 90
    assert len({normalized(r['concern_text']) for r in cases}) == 90
    cross = Counter((r['proposed_priority'], r['language_style']) for r in cases)
    assert len(cross) == 9 and set(cross.values()) == {10}
    with output.open('x', encoding='utf-8', newline='\n') as stream:
        for record in cases:
            stream.write(json.dumps(record, ensure_ascii=False) + '\n')
    manifest = {
        'created_at_utc': datetime.now(timezone.utc).isoformat(),
        'client_date': '2026-11-12',
        'purpose': 'Human review only; calibration inference blocked',
        'records': len(cases),
        'proposed_priority': dict(Counter(r['proposed_priority'] for r in cases)),
        'language_style': dict(Counter(r['language_style'] for r in cases)),
        'cross_balance': {p: {l: cross[p, l] for l in ('english', 'cebuano_english', 'taglish')} for p in ('Low', 'Moderate', 'High')},
        'draft_scenario_family_ids': 90,
        'human_verified_distinct_families': 0,
        'internal_exact_duplicate_records': 0,
        'internal_normalized_duplicate_records': 0,
        'semantic_family_independence': 'Pending human review; no independent guarantee',
        'protected_source_comparison': 'Not run. No protected/old corpus text was opened for authoring or screening.',
        'source_sha256': digest(source.read_bytes()),
        'candidates_sha256': digest(output.read_bytes()),
        'human_approved': 0,
        'pending': 90,
        'inference_calls': 0,
        'models_loaded': 0,
        'prior_project_context_qualification': cases[0]['origin_qualification'],
        'protected_application_database_untouched': True,
    }
    with (ROOT / 'draft-manifest.json').open('x', encoding='utf-8') as stream:
        json.dump(manifest, stream, ensure_ascii=False, indent=2)
    print(json.dumps(manifest, ensure_ascii=True))


if __name__ == '__main__':
    main()
