"""Read-only C package audit using frozen FT-1 lexical rules; never register/train/score.

All writes are new exclusive artifacts beneath ignored FT-1 storage. Supplied
workbook/JSONL/manifest and existing experiment artifacts remain unchanged.
"""
from collections import Counter, defaultdict
import json
from pathlib import Path
import posixpath
import sys
import xml.etree.ElementTree as ET
import zipfile

import core
import data


SOURCE = Path('C:/Users/Carl/Downloads')
STEM = 'CONSULTA_AI_Model_C_Training_300_ACCEPTED'


def workbook_tables(path):
    ns = {'m': 'http://schemas.openxmlformats.org/spreadsheetml/2006/main'}
    output = {}
    with zipfile.ZipFile(path) as archive:
        shared = [''.join(t.text or '' for t in v.findall('.//m:t', ns))
                  for v in ET.fromstring(archive.read('xl/sharedStrings.xml'))] if 'xl/sharedStrings.xml' in archive.namelist() else []
        rels = {r.get('Id'): r.get('Target') for r in ET.fromstring(archive.read('xl/_rels/workbook.xml.rels'))}
        for sheet in ET.fromstring(archive.read('xl/workbook.xml')).findall('m:sheets/m:sheet', ns):
            target = rels[sheet.get('{http://schemas.openxmlformats.org/officeDocument/2006/relationships}id')]
            member = target.lstrip('/') if target.startswith('/') else posixpath.normpath('xl/'+target)
            rows = []
            for row in ET.fromstring(archive.read(member)).findall('.//m:sheetData/m:row', ns):
                values = {}
                for cell in row.findall('m:c', ns):
                    value = cell.find('m:v', ns)
                    text = value.text if value is not None else ''.join(t.text or '' for t in cell.findall('.//m:t', ns))
                    values[cell.get('r')] = shared[int(text)] if cell.get('t') == 's' else text or ''
                if values:
                    rows.append({'row': int(row.get('r')), 'cells': values})
            output[sheet.get('name')] = rows
    return output


def counts(rows):
    return {key: dict(Counter(r[key] for r in rows)) for key in ('priority', 'language', 'escalation')}


def finish_review():
    """Reconcile all workbook cells and save explicit, qualified semantic review.

    The family concerns below are AI-assisted audit findings, not human labels,
    proof of generation lineage, or permission to bypass the frozen input gate.
    """
    folder = core.ROOT/'model-c-intake/accepted-9ec0093ed2041716'
    report = core.json_read(folder/'screening.json')
    rows = core.read_records(folder/(STEM+'.jsonl'))
    tables = core.json_read(folder/'workbook-read-only-extraction.json')
    table = tables['MODEL C TRAINING DATA']
    columns = ['synthetic_id','concern_text','language','priority','priority_id','escalation',
               'scenario_family','rubric_concept','rationale','uc_manual_anchor','data_provenance',
               'generation_basis','dev60_derivative_caution','ai_rubric_screen','ai_screening_note',
               'human_review_status','include_in_model_c']
    cells = []
    assert len(table) == 301
    for number, (row, source) in enumerate(zip(rows,table[1:]),start=2):
        assert source['row'] == number
        for i,key in enumerate(columns):
            cell = f'{chr(65+i)}{number}'
            assert str(row[key]) == source['cells'][cell], (row['synthetic_id'],key)
            cells.append(cell)
    dev = core.read_records(core.ROOT/'input/development.frozen.jsonl')
    # Independent exhaustive checks of the small C/DEV60 and C/C pair sets.
    values = {r['synthetic_id']: data.grams(r['concern_text']) for r in rows}
    expected = []
    for i,a in enumerate(rows):
        for b in rows[i+1:]:
            score = data.jaccard(values[a['synthetic_id']],values[b['synthetic_id']])
            if score >= .5:
                expected.append((a['synthetic_id'],b['synthetic_id'],score))
    actual = [(p['left'],p['right'],p['jaccard']) for p in report['within_synthetic_pairs_ge_0_50']]
    assert actual == expected
    assert not any(data.jaccard(values[r['synthetic_id']],data.grams(d['concern_text'])) >= .5 for r in rows for d in dev)
    # Review all 300 texts in 75 declared families against the protected texts.
    # Shared subject matter alone is not classified as proven derivation.
    concerns = {
        'Elective Information':(['P003'], 'Future subjects fitting a study plan: same specific planning request, with changed framing.'),
        'Device Failure One Task':(['P045'], 'Device failure causing one missed required activity followed by catch-up support.'),
        'Multiple Major Failures':(['P009','P029','P049'], 'Several failed major assessments with an explicit risk of failing the subject.'),
        'Repeated Help Still Failing':(['P019','P039','P059'], 'Prior consultation/support did not resolve continued failure in core academic work.'),
        'Exam Access Next Day':(['P014','P034','P054'], 'Required examination access is blocked. Timing was changed to within a day; that does not establish independent origin.'),
        'Grade Correction Graduation':(['P015','P055'], 'Unresolved grade-record problem blocks or threatens graduation processing near its deadline.'),
        'Medical Multiple Assessments':(['P018','P038','P058'], 'Illness caused several missed assessments, with a nearby recovery/assessment window.'),
        'Major Project Repeated Rejection':(['P011','P031','P051'], 'Repeated rejection/failure of a culminating project with a nearby milestone or defense.'),
    }
    by_family = defaultdict(list)
    for row in rows:
        by_family[row['scenario_family']].append(row)
    assert set(concerns) <= set(by_family), sorted(set(concerns)-set(by_family))
    semantic = []
    for family, members in by_family.items():
        match = concerns.get(family)
        semantic.append({'scenario_family':family,'synthetic_ids':[r['synthetic_id'] for r in members],
            'status':'withhold_pending_derivative_origin_review' if match else 'no_specific_DEV60_reuse_flag_identified_not_certified_independent',
            'protected_DEV60_ids':match[0] if match else [],
            'reason':match[1] if match else 'No specific scenario-reuse flag identified in this AI-assisted review; shared educational concepts alone are not proof of derivation.',
            'independent_human_semantic_clearance':False})
    flagged = {identity for item in semantic if item['protected_DEV60_ids'] for identity in item['synthetic_ids']}
    withheld = [r for r in rows if r['synthetic_id'] in flagged]
    remaining = [r for r in rows if r['synthetic_id'] not in flagged]
    review = {'scope':'AI-assisted semantic review of all 300 candidate texts/75 families against all 60 frozen development texts; no classifier predictions.',
        'method':'Compare academic event, consequence, timing, support history and requested action across English/code-switched variants. Preserve source family groups.',
        'qualification':'Potential scenario reuse is a reason to withhold for origin review, not proof of derivation. No independent human semantic/translation clearance is asserted. Public-source screening is exact/normalized/lexical only; semantic independence from all public texts is not established.',
        'source_exposure':'All 300 rows explicitly report that the generator had project context including DEV60.',
        'families':semantic,'withheld_family_count':sum(bool(s['protected_DEV60_ids']) for s in semantic),
        'withheld_ids':sorted(flagged),'withheld_records':len(withheld),'withheld_counts':counts(withheld),
        'remaining_pending_clearance_records':len(remaining),'remaining_pending_clearance_counts':counts(remaining),
        'none_registered_or_frozen_for_training':True}
    core.write_json(folder/'semantic-review.json',review,exclusive=True)
    core.write_jsonl(folder/'semantic-withheld.jsonl',withheld)
    core.write_jsonl(folder/'remaining-pending-semantic-clearance.jsonl',remaining)
    original = core.json_read(folder/'preexisting-file-hashes.json')
    historical = core.json_read(core.ROOT/'preservation-before.json')
    for name,digest in {**historical,**original}.items():
        assert core.sha_file(core.WORKSPACE/name) == digest, name
    for name,digest in report['source_paths_sha256'].items():
        assert core.sha_file(name) == digest
    no_scores = not list(core.ROOT.glob('runs/*/development-epoch-*.metrics.json'))
    assert no_scores and not (core.ROOT/'runs/C/started.json').exists()
    assert not (core.ROOT/'input/synthetic-manifest.json').exists()
    checks = {'workbook_JSONL_fields_matched':len(cells),'workbook_table':'MODEL C TRAINING DATA!A2:Q301',
        'exhaustive_C_C_pairs':300*299//2,'exhaustive_C_DEV60_pairs':300*60,
        'within_C_ge_0_50_matches_reconciled':len(expected),'source_package_and_existing_files_unchanged':True,
        'no_local_scores_or_C_start':True,'new_audit_source_sha256':core.sha_file(Path(__file__))}
    core.write_json(folder/'supplementary-verification.json',checks,exclusive=True)
    print(json.dumps({'semantic_withheld_ids':sorted(flagged),'semantic_withheld_records':len(withheld),
        'remaining_pending_clearance':len(remaining),'checks':checks},indent=2))


def verify_checkpoints():
    folder = core.ROOT/'model-c-intake/accepted-9ec0093ed2041716'
    checkpoint_files = 0
    for variant in ('A','B'):
        assert core.json_read(core.ROOT/f'runs/{variant}/complete.json')['completed_epochs'] == 4
        for epoch in core.json_read(core.ROOT/f'runs/{variant}/history.json'):
            for name,digest in epoch['checkpoint_hashes'].items():
                assert core.sha_file(core.ROOT/epoch['checkpoint']/name) == digest
                checkpoint_files += 1
    for name,digest in core.json_read(folder/'preexisting-file-hashes.json').items():
        assert core.sha_file(core.WORKSPACE/name) == digest
    core.write_json(folder/'checkpoint-preservation.json',{
        'A_B_checkpoint_files_matched_historical_hashes':checkpoint_files,
        'epoch_checkpoints':8,'existing_FT1_files_unchanged':True,
        'final_audit_source_sha256':core.sha_file(Path(__file__)),
        'model_inference_performed':False},exclusive=True)
    print(json.dumps({'A_B_checkpoint_files_matched':checkpoint_files,'epochs':8}))


def main():
    # Like verify_ft1.py, this preservation verifier hashes application source
    # bytes read-only. It never imports the application or opens a database.
    # No model/runtime/inference entry point or network API is called.
    paths = [SOURCE/(STEM+suffix) for suffix in ('.jsonl', '.xlsx', '_MANIFEST.json')]
    hashes = {str(p): core.sha_file(p) for p in paths}
    supplied = core.json_read(paths[2])
    assert hashes[str(paths[0])] == supplied['jsonl_sha256']
    assert hashes[str(paths[1])] == supplied['xlsx_sha256']
    rows = core.read_records(paths[0])
    assert len(rows) == 300 and len({r['synthetic_id'] for r in rows}) == 300
    assert counts(rows) == {'priority': {'Low':100,'Moderate':100,'High':100},
                           'language': {'English':100,'Cebuano-English':100,'Taglish':100},
                           'escalation': {'No':292,'Possible Urgent':8}}
    assert all(r['priority_id'] == core.LABELS[r['priority'].lower()] for r in rows)
    folder = core.ROOT/'model-c-intake'/('accepted-'+supplied['jsonl_sha256'][:16])
    if folder.exists():
        raise core.ContractError('C intake audit already exists; refusing overwrite.')
    existing = {str(p.relative_to(core.WORKSPACE)): core.sha_file(p)
                for p in core.ROOT.rglob('*') if p.is_file()}
    historical = core.json_read(core.ROOT/'preservation-before.json')
    for name, digest in historical.items():
        if core.sha_file(core.WORKSPACE/name) != digest:
            raise core.ContractError('Historical preservation check failed: '+name)
    for variant in ('A','B'):
        assert core.json_read(core.ROOT/f'runs/{variant}/complete.json')['completed_epochs'] == 4
    assert not (core.ROOT/'runs/C/started.json').exists()
    assert not list(core.ROOT.glob('runs/*/development-epoch-*.metrics.json'))
    assert not (core.ROOT/'input/synthetic-manifest.json').exists()
    assert not (core.ROOT/'selected-model.json').exists()
    import train
    _, public = train.load_plan()
    dev_manifest = core.json_read(core.ROOT/'input/development-manifest.json')
    dev_path = core.ROOT/dev_manifest['artifact']
    assert core.sha_file(dev_path) == dev_manifest['sha256']
    dev = core.annotation_texts(dev_path, expected=60)
    pilot = core.annotation_texts(public['pilot_text_path'], expected=60)
    assert {r['example_id']:r['concern_text'] for r in dev} == {r['example_id']:r['concern_text'] for r in pilot}
    folder.mkdir(parents=True)
    core.write_json(folder/'preexisting-file-hashes.json', existing, exclusive=True)
    for p in paths:
        with (folder/p.name).open('xb') as stream:
            stream.write(p.read_bytes())
    tables = workbook_tables(paths[1])
    core.write_json(folder/'workbook-read-only-extraction.json', tables, exclusive=True)
    print(json.dumps({'phase':'integrity_passed','records':len(rows), 'worksheets':list(tables)}),flush=True)
    # Derived aliases are solely for screening. No human-verification or
    # evaluation-independence flags are invented to make registration pass.
    local = [{**r, 'example_id':r['synthetic_id'], 'role':'synthetic',
              'human_priority':r['priority'].lower(), 'priority':r['priority'].lower(),
              'rubric_version':'v2.1', 'source_group_id':r['scenario_family']} for r in rows]
    known, _ = data.prepared_source_rows(core.verify_reference(check_files=False))
    protected = [r for r in known if r['role'] != 'train']
    protected += [dict(r, example_id='pilot:'+r['example_id'], role='pilot') for r in dev]
    real = core.read_records(core.ROOT/public['train_artifact'])
    all_rows = protected + real + local
    by_id = {r['example_id']:r for r in all_rows}
    local_ids = {r['example_id'] for r in local}
    print(json.dumps({'phase':'screening','protected':len(protected),'public_training':len(real)}),flush=True)
    groups, pairs, _ = data.related_groups(all_rows)
    exclusions = defaultdict(list)
    flagged_groups = []
    for group in groups:
        affected = sorted(r['example_id'] for r in group if r['example_id'] in local_ids)
        if affected and len(group) > 1:
            others = [{'example_id':r['example_id'],'role':r['role']} for r in group]
            flagged_groups.append({'synthetic_ids':affected,'members':others})
            for identity in affected:
                exclusions[identity].append({'reason':'existing_gate_related_group_exact_normalized_or_jaccard_ge_0.85', 'members':others})
    relevant_pairs = [p for p in pairs if p['left'] in local_ids or p['right'] in local_ids]
    exact = []; normalized = []
    for mode, destination in ((False, exact), (True, normalized)):
        index = defaultdict(list)
        for r in all_rows:
            key = core.normalized(r['concern_text']) if mode else r['concern_text']
            index[key].append(r)
        for matches in index.values():
            if len(matches)>1 and any(r['example_id'] in local_ids for r in matches):
                destination.append([{'example_id':r['example_id'],'role':r['role']} for r in matches])
    local_grams = {r['example_id']:data.grams(r['concern_text']) for r in local}
    dev_pairs = []; nearest_dev = []
    for r in local:
        scores = sorted([(data.jaccard(local_grams[r['example_id']],data.grams(d['concern_text'])),d['example_id']) for d in dev],reverse=True)
        nearest_dev.append({'synthetic_id':r['example_id'],'neighbors':[{'dev60_id':identity,'jaccard':score} for score,identity in scores[:3]]})
        for score, identity in scores:
            if score >= .5:
                pair = {'synthetic_id':r['example_id'],'dev60_id':identity,'jaccard':score}
                dev_pairs.append(pair)
                exclusions[r['example_id']].append({'reason':'existing_gate_DEV60_jaccard_ge_0.50',**pair})
    internal = []
    for i,a in enumerate(local):
        for b in local[i+1:]:
            score = data.jaccard(local_grams[a['example_id']],local_grams[b['example_id']])
            if score >= .5:
                internal.append({'left':a['example_id'],'right':b['example_id'],'jaccard':score,
                                 'same_scenario_family':a['scenario_family']==b['scenario_family']})
    families = defaultdict(list)
    for r in rows:
        families[r['scenario_family']].append(r['synthetic_id'])
    required = ('provenance_id','source_group_id','generation_method','generator_identity','generation_method_detail','human_verifier_alias','rationale','language_style')
    flags = ('human_verified','not_derived_from_evaluation','evaluation_exclusion_reviewed')
    missing = {k:sum(not r.get(k) for r in rows) for k in required+flags if any(not r.get(k) for r in rows)}
    try:
        data.accepted_synthetic(paths[0], public, pilot)
        gate_error = None
    except core.ContractError as error:
        gate_error = str(error)
    remaining = [r for r in rows if r['synthetic_id'] not in exclusions]
    report = {'created_at_utc':core.now(),'status':'screened_not_registered_not_trained',
        'source_paths_sha256':hashes,'source_counts':counts(rows),'records':len(rows),
        'human_review_scope':supplied['human_review_scope'],
        'scenario_families':dict(families),'family_count':len(families),
        'exact_duplicate_groups':exact,'normalized_duplicate_groups':normalized,
        'near_pairs_ge_0_85':relevant_pairs,'related_groups_with_synthetic':flagged_groups,
        'DEV60_pairs_ge_0_50':dev_pairs,'DEV60_nearest_lexical_neighbors':nearest_dev,
        'within_synthetic_pairs_ge_0_50':internal,
        'excluded_synthetic_ids_and_reasons':dict(sorted(exclusions.items())),
        'lexically_excluded_records':len(exclusions),'remaining_after_lexical_exclusion':len(remaining),
        'remaining_counts_before_semantic_and_provenance_clearance':counts(remaining),
        'protected_counts':dict(Counter(r['role'] for r in protected)),
        'public_training_compared':len(real),'frozen_DEV60_sha256':dev_manifest['sha256'],
        'existing_registration_gate_error':gate_error,'supplied_registration_fields_missing':missing,
        'family_group_gate':'Existing frozen gate requires one independently verified concern per source_group_id; supplied 75 scenario families contain 300 variants. Family grouping is preserved, not replaced by invented independent-group IDs.',
        'semantic_review_status':'Not certified by lexical similarity. Supplied source explicitly states generator had DEV60 context. Family-level sign-off does not itself supply the existing independent human semantic/translation/evaluation-derivative exclusion attestation.',
        'model_C_quantity_frozen':False,'registered_records':0,'C_training_started':False,
        'development_scoring_performed':False,'model_selection_performed':False,
        'Stanford_test_UPenn_final_inference':False,'application_or_database_access':False}
    core.write_json(folder/'screening.json',report,exclusive=True)
    core.write_jsonl(folder/'lexically-excluded.jsonl',[r for r in rows if r['synthetic_id'] in exclusions])
    core.write_jsonl(folder/'pending-clearance.jsonl',remaining)
    for path,digest in hashes.items():
        assert core.sha_file(path)==digest and core.sha_file(folder/Path(path).name)==digest
    for name,digest in {**historical,**existing}.items():
        assert core.sha_file(core.WORKSPACE/name)==digest, name
    core.write_json(folder/'preservation-verification.json',{'preexisting_FT1_files_unchanged':len(existing),
        'historical_application_files_unchanged':len(historical),'source_package_unchanged':True,
        'frozen_execution_sources_unchanged':True,'model_inference_performed':False},exclusive=True)
    print(json.dumps({'audit_folder':str(folder),'counts':report['source_counts'],'exact_groups':len(exact),
        'normalized_groups':len(normalized),'near_pairs':len(relevant_pairs),'DEV60_pairs_ge_0_50':len(dev_pairs),
        'lexically_excluded':len(exclusions),'remaining':len(remaining),'registration_gate_error':gate_error,
        'registered':False,'training_started':False},indent=2),flush=True)


if __name__ == '__main__':
    if sys.argv[1:] == ['--finish-review']:
        finish_review()
    elif sys.argv[1:] == ['--verify-checkpoints']:
        verify_checkpoints()
    else:
        if sys.argv[1:]:
            raise SystemExit('Use no arguments, --finish-review, or --verify-checkpoints; each phase writes once.')
        main()
