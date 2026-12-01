"""REV90 evidence around the unchanged FT-1 C gate; no development scoring.

Auditing preserves original packages and records human-review qualifications.
Registration/training use train.py unchanged, as separate explicit commands.
"""
from collections import Counter, defaultdict
import json
from pathlib import Path
import sys

import core
import data
import train
from screen_model_c_package import workbook_tables
from verify_ft1 import reconcile

STEM = 'CONSULTA_AI_Model_C_REV90_GATE_READY'
EXPECTED = '262491055f77289767864e27c2f39ff79f13a39fe02a26c617fbd46ca5643e67'
OUT = core.ROOT/'model-c-intake'/('rev90-'+EXPECTED[:16])
ORIGINAL = Path('C:/Users/Carl/Downloads')
QUALIFICATION = 'Research-team guided batch sign-off covering all 90 records; not independent expert validation.'


def unchanged(snapshot):
    bad = [name for name,digest in snapshot.items() if core.sha_file(core.WORKSPACE/name) != digest]
    if bad:
        raise core.ContractError('Preservation mismatch: '+str(bad))


def no_selection():
    if list(core.ROOT.glob('runs/*/development-epoch-*.metrics.json')) or (core.ROOT/'selected-model.json').exists():
        raise core.ContractError('Unexpected DEV60 scoring/selection.')
    if list(core.ROOT.glob('final-evaluation-*.json')):
        raise core.ContractError('Unexpected final evaluation marker.')


def audit():
    # Independent verifier hashes application source bytes only, like
    # verify_ft1.py. No application imports, database, sockets, or model runtime.
    if OUT.exists():
        raise core.ContractError('REV90 intake already exists; no overwrite.')
    no_selection()
    if (core.ROOT/'input/synthetic-manifest.json').exists() or (core.ROOT/'runs/C/started.json').exists():
        raise core.ContractError('C already registered/started; inspect before proceeding.')
    files = [ORIGINAL/(STEM+suffix) for suffix in ('.jsonl','_REVIEW.xlsx','_MANIFEST.json')]
    hashes = {str(p):core.sha_file(p) for p in files}
    manifest = core.json_read(files[2])
    if hashes[str(files[0])] != EXPECTED or hashes[str(files[0])] != manifest['jsonl_sha256'] or hashes[str(files[1])] != manifest['xlsx_sha256']:
        raise core.ContractError('Supplied package hash mismatch.')
    historical = core.json_read(core.ROOT/'preservation-before.json')
    unchanged(historical)
    snapshot = {str(p.relative_to(core.WORKSPACE)):core.sha_file(p) for p in core.ROOT.rglob('*') if p.is_file()}
    snapshot.update({str(p.relative_to(core.WORKSPACE)):core.sha_file(p) for p in core.HERE.rglob('*') if p.is_file()})
    plan, public = train.load_plan()
    for variant in ('A','B'):
        if core.json_read(core.ROOT/f'runs/{variant}/complete.json')['completed_epochs'] != 4:
            raise core.ContractError('A/B completion differs.')
        for epoch in core.json_read(core.ROOT/f'runs/{variant}/history.json'):
            for name,digest in epoch['checkpoint_hashes'].items():
                if core.sha_file(core.ROOT/epoch['checkpoint']/name) != digest:
                    raise core.ContractError('A/B checkpoint mismatch.')
    rows = core.annotation_texts(files[0])
    if len(rows) != 90 or Counter(r.get('human_priority') for r in rows) != {'low':30,'moderate':30,'high':30}:
        raise core.ContractError('Unexpected REV90 size/classes.')
    if Counter(r.get('language_style') for r in rows) != {'english':30,'cebuano_english':30,'taglish':30}:
        raise core.ContractError('Unexpected REV90 language distribution.')
    if len({r.get('source_group_id') for r in rows}) != 90:
        raise core.ContractError('REV90 source groups are not unique.')
    OUT.mkdir(parents=True)
    core.write_json(OUT/'preservation-before.json',snapshot,exclusive=True)
    for p in files:
        with (OUT/p.name).open('xb') as stream:
            stream.write(p.read_bytes())
    tables = workbook_tables(files[1])
    core.write_json(OUT/'workbook-read-only-extraction.json',tables,exclusive=True)
    table = tables['GATE REVIEW 90']
    if len(table) != 91:
        raise core.ContractError('Expected 90 workbook review records.')
    fields = ('example_id','concern_text','human_priority','rubric_version','language_style','provenance_id','source_group_id',
              'generation_method','generator_identity','generation_method_detail','rationale','uc_manual_anchor','origin_status',
              'original_synthetic_id','proposed_escalation','human_verifier_alias')
    bad = []
    for number,(row,book) in enumerate(zip(rows,table[1:]),start=2):
        for i,key in enumerate(fields):
            if row.get(key) != book['cells'].get(f'{chr(65+i)}{number}'):
                bad.append({'example_id':row['example_id'],'reason':'workbook_JSONL_mismatch','field':key})
        for column in ('Q','R','S','T'):
            if book['cells'].get(f'{column}{number}') != 'Yes':
                bad.append({'example_id':row['example_id'],'reason':'review_not_signed','column':column})
        if book['cells'].get(f'V{number}') != 'READY':
            bad.append({'example_id':row['example_id'],'reason':'workbook_not_READY'})
    if bad:
        core.write_json(OUT/'failed-records.json',bad,exclusive=True)
        raise core.ContractError('Workbook/JSONL review mismatch; see failed-records.json.')
    dev_manifest = core.json_read(core.ROOT/'input/development-manifest.json')
    if core.sha_file(core.ROOT/dev_manifest['artifact']) != dev_manifest['sha256']:
        raise core.ContractError('DEV60 changed.')
    dev = core.annotation_texts(core.ROOT/dev_manifest['artifact'],expected=60)
    pilot = core.annotation_texts(public['pilot_text_path'],expected=60)
    if {r['example_id']:r['concern_text'] for r in dev} != {r['example_id']:r['concern_text'] for r in pilot}:
        raise core.ContractError('Frozen DEV60/pilot identity mismatch.')
    old_dir = core.ROOT/'model-c-intake/accepted-9ec0093ed2041716'
    old = {r['synthetic_id']:r for r in core.read_records(old_dir/'CONSULTA_AI_Model_C_Training_300_ACCEPTED.jsonl')}
    old_review = core.json_read(old_dir/'semantic-review.json')
    excluded = set(old_review['withheld_ids'])
    lineage = []
    for row in rows:
        identity = row['original_synthetic_id']
        if identity in excluded or any(row['concern_text']==old[i]['concern_text'] for i in excluded):
            bad.append({'example_id':row['example_id'],'reason':'retains_previously_withheld_case','original_id':identity})
        if row['origin_status'] == 'retained_from_clean_unflagged_family':
            if identity not in old or old[identity]['concern_text'] != row['concern_text'] or old[identity]['priority'].lower() != row['human_priority']:
                bad.append({'example_id':row['example_id'],'reason':'retained_origin_or_accepted_label_mismatch'})
        elif row['origin_status'] != 'new_independent_source_group_candidate':
            bad.append({'example_id':row['example_id'],'reason':'unknown_origin_status'})
        lineage.append({'example_id':row['example_id'],'original_id':identity,'source_group_id':row['source_group_id'],
            'origin_status':row['origin_status'],'human_verifier_alias':row['human_verifier_alias'],
            'human_review_method':row.get('human_review_method'),
            'human_verified':row.get('human_verified'),'not_derived_from_evaluation':row.get('not_derived_from_evaluation'),
            'evaluation_exclusion_reviewed':row.get('evaluation_exclusion_reviewed')})
    if Counter(r['origin_status'] for r in rows) != {'retained_from_clean_unflagged_family':67,'new_independent_source_group_candidate':23}:
        raise core.ContractError('Origin composition differs from accepted REV90 manifest.')
    if bad:
        core.write_json(OUT/'failed-records.json',bad,exclusive=True)
        raise core.ContractError('Origin check failed; see failed-records.json.')
    known,_ = data.prepared_source_rows(core.verify_reference(check_files=False))
    protected = [r for r in known if r['role']!='train']+[dict(r,example_id='pilot:'+r['example_id'],role='pilot') for r in dev]
    real = core.read_records(core.ROOT/public['train_artifact'])
    synthetic = [dict(r,role='synthetic') for r in rows]
    ids = {r['example_id'] for r in synthetic}
    print(json.dumps({'phase':'metadata_workbook_origin_passed','records':90,'protected':len(protected),'public_training':len(real)}),flush=True)
    groups,pairs,_ = data.related_groups(protected+real+synthetic)
    related = []
    for group in groups:
        selected = sorted(r['example_id'] for r in group if r['example_id'] in ids)
        if selected and len(group)>1:
            detail = {'synthetic_ids':selected,'members':[{'example_id':r['example_id'],'role':r['role']} for r in group]}
            related.append(detail)
            bad.extend({'example_id':i,'reason':'existing_gate_exact_normalized_or_near_related_group','detail':detail} for i in selected)
    local_grams = {r['example_id']:data.grams(r['concern_text']) for r in synthetic}
    dev_pairs = []; nearest = []
    for row in rows:
        ranked = sorted([(data.jaccard(local_grams[row['example_id']],data.grams(d['concern_text'])),d['example_id']) for d in dev],reverse=True)
        nearest.append({'example_id':row['example_id'],'neighbors':[{'DEV60_id':i,'jaccard':s} for s,i in ranked[:3]]})
        for score,identity in ranked:
            if score >= .5:
                detail = {'example_id':row['example_id'],'DEV60_id':identity,'jaccard':score}
                dev_pairs.append(detail)
                bad.append({'example_id':row['example_id'],'reason':'existing_gate_DEV60_Jaccard_ge_0.50','detail':detail})
    internal = []
    for i,a in enumerate(rows):
        for b in rows[i+1:]:
            score = data.jaccard(local_grams[a['example_id']],local_grams[b['example_id']])
            if score >= .5:
                internal.append({'left':a['example_id'],'right':b['example_id'],'jaccard':score})
    evidence = {'source_hashes':hashes,'records':90,'classes':dict(Counter(r['human_priority'] for r in rows)),
        'languages':dict(Counter(r['language_style'] for r in rows)),
        'escalations_separate_from_model_labels':dict(Counter(r['proposed_escalation'] for r in rows)),
        'source_groups':90,'workbook_fields_reconciled':90*len(fields),'workbook_review_flags_confirmed':90*4,
        'human_review_qualification':QUALIFICATION,'source_manifest_review_scope':manifest['human_review_scope'],
        'origin_lineage':lineage,'previously_withheld_original_cases_included':False,
        'related_groups_involving_C':related,'near_pairs_involving_C':[p for p in pairs if p['left'] in ids or p['right'] in ids],
        'DEV60_pairs_ge_0_50':dev_pairs,'DEV60_nearest_lexical_neighbors':nearest,
        'synthetic_internal_pairs_ge_0_50_diagnostic_only':internal,
        'protected_counts':dict(Counter(r['role'] for r in protected)),'canonical_public_train_records':len(real),
        'frozen_DEV60_sha256':dev_manifest['sha256'],'failed_records':bad,
        'model_scoring_performed':False,'gate_code_changed':False,
        'semantic_origin_review':{
            'review_basis':'All 90 original texts/provenance read against protected DEV60 scenarios; explicit guided human origin/exclusion review recorded per row and in workbook.',
            'independent_expert_validation':False,'generator_exposure_disclosed':True,
            'semantic_limit':'Lexical checks and AI-assisted review cannot prove generation lineage or semantic independence. Human attestations remain qualified research-team sign-off.',
            'specific_thematic_overlap':'R082 discusses an incomplete NG blocking graduation clearance, overlapping the general grade/clearance theme of P015/P055 and the previously withheld Grade Correction Graduation family. It is supplied as new N015 with explicit record-level human origin/exclusion approval. Thematic similarity alone is not treated as proven derivation or as a new automatic rejection rule.',
            'automated_semantic_classifier_used':False}}
    core.write_json(OUT/'screening.json',evidence,exclusive=True)
    if bad:
        core.write_json(OUT/'failed-records.json',bad,exclusive=True)
        raise core.ContractError('Lexical/origin screening failed; registration/training prohibited.')
    # Execute the actual frozen function as well as the detailed audit; do not
    # replace, monkeypatch, or weaken any of its checks.
    print(json.dumps({'phase':'running_unchanged_accepted_synthetic_gate'}),flush=True)
    try:
        accepted = data.accepted_synthetic(OUT/(STEM+'.jsonl'),public,pilot)
    except Exception as error:
        core.write_json(OUT/'gate-failed.json',{'type':type(error).__name__,'reason':str(error)},exclusive=True)
        raise
    unchanged(snapshot); unchanged(historical)
    for p,digest in hashes.items():
        if core.sha_file(p)!=digest or core.sha_file(OUT/Path(p).name)!=digest:
            raise core.ContractError('Source package changed.')
    core.write_json(OUT/'gate-passed.json',{'passed':True,'records':len(accepted),'classes':core.distribution(accepted),
        'source_jsonl_sha256':EXPECTED,'source_workbook_sha256':manifest['xlsx_sha256'],
        'source_manifest_sha256':hashes[str(files[2])],'created_at_utc':core.now(),
        'frozen_source_hashes':plan['source_hashes'],'preexisting_FT1_and_source_files_unchanged':len(snapshot),
        'historical_files_unchanged':len(historical),'qualification':QUALIFICATION,
        'registration_performed':False,'training_performed':False,'DEV60_scored':False},exclusive=True)
    print(json.dumps({'gate_passed':True,'records':len(accepted),'classes':core.distribution(accepted),'out':str(OUT)}),flush=True)


def verify():
    no_selection()
    plan,public = train.load_plan()
    unchanged(core.json_read(OUT/'preservation-before.json'))
    unchanged(core.json_read(core.ROOT/'preservation-before.json'))
    extra = core.json_read(core.ROOT/'input/synthetic-manifest.json')
    if extra['input_sha256'] != EXPECTED or core.sha_file(core.ROOT/extra['artifact']) != extra['sha256']:
        raise core.ContractError('Registered C input differs.')
    validation = core.read_records(core.ROOT/public['validation_artifact'])
    checkpoint_files = 0; summaries = {}
    for variant in ('A','B','C'):
        complete = core.json_read(core.ROOT/f'runs/{variant}/complete.json')
        history = core.json_read(core.ROOT/f'runs/{variant}/history.json')
        if complete['completed_epochs']!=4 or [i['epoch'] for i in history]!=[1,2,3,4]:
            raise core.ContractError('All four epochs must complete.')
        summaries[variant] = []
        for item in history:
            if train.checkpoint_hashes(core.ROOT/item['checkpoint']) != item['checkpoint_hashes']:
                raise core.ContractError('Checkpoint hashes differ.')
            checkpoint_files += len(item['checkpoint_hashes'])
            if variant == 'C':
                prefix = core.ROOT/f"runs/C/validation-epoch-{item['epoch']}"
                metrics = core.json_read(Path(str(prefix)+'.metrics.json'))
                if metrics != item['stanford_validation']:
                    raise core.ContractError('Saved metrics/history mismatch.')
                reconcile(validation,core.read_records(Path(str(prefix)+'.predictions.jsonl')),metrics)
            summaries[variant].append({'epoch':item['epoch'],'mean_training_loss':item['mean_training_loss'],
                'validation':item['stanford_validation'],'checkpoint_hashes':item['checkpoint_hashes'],
                'optimizer_updates':item['optimizer_updates'],'amp_skipped_updates':item['amp_skipped_updates']})
    run = core.json_read(core.ROOT/'runs/C/run-manifest.json')
    if run['class_weights']!=plan['class_weights_B_C'] or run['train_records']!=public['train']['records']+90:
        raise core.ContractError('C pool/settings differ.')
    result={'verified_at_utc':core.now(),'C_completed_epochs':4,'C_train_records':run['train_records'],
        'C_training_classes':run['class_distribution'],'augmentation_records':90,'augmentation_classes':extra['classes'],
        'registration_manifest_sha256':core.sha_file(core.ROOT/'input/synthetic-manifest.json'),
        'registered_artifact_sha256':extra['sha256'],'run_manifest_sha256':core.sha_file(core.ROOT/'runs/C/run-manifest.json'),
        'history_sha256':core.sha_file(core.ROOT/'runs/C/history.json'),'histories':summaries,
        'all_checkpoint_files_verified':checkpoint_files,'C_validation_predictions_reconciled':len(validation)*4,
        'fixed_settings':run['settings'],'environment':run['environment'],'class_weights':run['class_weights'],
        'token_lengths':run['token_lengths'],'human_review_qualification':QUALIFICATION,
        'A_B_C_ready_for_authorized_DEV60_comparison':True,'DEV60_scored':False,'model_selected':False,
        'Stanford_test_UPenn_future_final_inference':False,'application_integration':False,'database_access':False,
        'source_and_historical_artifacts_unchanged':True}
    core.write_json(OUT/'training-verification-complete.json',result,exclusive=True)
    print(json.dumps({'C_completed_epochs':4,'training_records':run['train_records'],'checkpoint_files_verified':checkpoint_files,
        'A_B_C_ready_for_authorized_DEV60_comparison':True,'DEV60_scored':False}),flush=True)


if __name__=='__main__':
    if sys.argv[1:]==['audit']:
        audit()
    elif sys.argv[1:]==['verify']:
        verify()
    else:
        raise SystemExit('Use audit once before registration/training, or verify once after C completes.')
