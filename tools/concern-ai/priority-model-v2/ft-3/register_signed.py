"""Reconcile signed FT-3 approvals and freeze augmentation after unchanged gates.

No training, model loading, inference, threshold or protocol defaults are supplied.
"""
from collections import Counter,defaultdict
import json
import os
from pathlib import Path
import sys

HERE=Path(__file__).resolve().parent
WORKSPACE=HERE.parents[3]
sys.path.insert(0,str(HERE.parent/'ft-1'))
import core
import data
import train
from screen_model_c_package import workbook_tables

ROOT=WORKSPACE/'.tmp/priority-model-v2/ft-3'
SOURCE=ROOT/'review-package/CONSULTA_AI_FT3_CANDIDATES_REVIEW.jsonl'
BOOK=Path('C:/Users/Carl/Downloads/CONSULTA_AI_FT3_CANDIDATES_270_HUMAN_SIGNED.xlsx')
SIGNOFF=Path('C:/Users/Carl/Downloads/CONSULTA_AI_FT3_HUMAN_SIGNOFF_270.json')


def snapshot():
    result={}
    for name in ('ft-1','ft-2','ft-3'):
        for directory in (WORKSPACE/'.tmp/priority-model-v2'/name,HERE.parent/name):
            for base,dirs,files in os.walk(directory,followlinks=False):
                dirs[:]=[n for n in dirs if n not in ('node_modules','__pycache__') and not (Path(base)/n).is_junction() and not (Path(base)/n).is_symlink()]
                for filename in files:
                    p=Path(base)/filename
                    if p.resolve()==Path(__file__).resolve():continue
                    result[str(p.relative_to(WORKSPACE))]=core.sha_file(p)
    return result


def case_fingerprint(row):
    fields=['example_id','concern_text','proposed_priority','source_group_id','language_style','proposed_escalation']
    return core.text_sha(json.dumps({k:row[k] for k in fields},ensure_ascii=False,sort_keys=True,separators=(',',':')))


def main():
    expected='2e914294ee7b33a9e6786c1b058b73f2671794eae32e2a9f1eabc47ade504c0e'
    if core.sha_file(SOURCE)!=expected:raise RuntimeError('Original FT-3 candidate JSONL changed.')
    if (ROOT/'input/augmentation-manifest.json').exists():raise RuntimeError('FT-3 augmentation already registered; no replacement.')
    if (ROOT/'runs').exists():raise RuntimeError('FT-3 training state already exists; inspect before continuing.')
    plan,public=train.load_plan()
    original=core.json_read(ROOT/'completion-manifest.json')
    assert core.sha_file(WORKSPACE/original['workbook'])==original['workbook_sha256']
    assert core.sha_file(WORKSPACE/original['package_manifest'])==original['package_manifest_sha256']
    previous=snapshot();historical=core.json_read(core.ROOT/'preservation-before.json')
    for name,sha in historical.items():assert core.sha_file(WORKSPACE/name)==sha,name
    hashes={str(p):core.sha_file(p) for p in (SOURCE,BOOK,SIGNOFF)}
    out=ROOT/'signed-intake'/('human-'+hashes[str(SIGNOFF)][:16])
    if out.exists():raise RuntimeError('Signed intake exists; no overwrite/repeat.')
    out.mkdir(parents=True)
    core.write_json(out/'preservation-before.json',previous,exclusive=True)
    for p in (SOURCE,BOOK,SIGNOFF):
        with (out/p.name).open('xb') as s:s.write(p.read_bytes())
    source=core.annotation_texts(SOURCE,expected=270)
    signed=core.json_read(SIGNOFF)
    approvals=signed['records'];by_sign={r['example_id']:r for r in approvals}
    assert len(approvals)==len(by_sign)==270
    assert set(by_sign)=={r['example_id'] for r in source}
    tables=workbook_tables(BOOK)
    core.write_json(out/'signed-workbook-extraction.json',tables,exclusive=True)
    def case_rows(sheet):
        rows=tables[sheet][1:];mapping={r['cells'].get('A'+str(r['row'])):r for r in rows}
        if len(rows)!=270 or len(mapping)!=270 or set(mapping)!=set(by_sign):raise RuntimeError('Workbook case identity mismatch: '+sheet)
        return mapping
    review=case_rows('Review');origin=case_rows('Origin review')
    failures=[];merged=[];reconciliation=[]
    flags=['human_priority_accepted','human_language_reviewed','human_provenance_reviewed',
           'human_evaluation_exclusion_reviewed','human_not_derived_from_evaluation','proposed_escalation_accepted']
    for row in source:
        identity=row['example_id'];approval=by_sign[identity]
        b=review[identity];o=origin[identity];br=b['row'];orr=o['row']
        def reject(reason,**detail):failures.append({'example_id':identity,'reason':reason,**detail})
        expected_fields={'A':identity,'B':row['concern_text'],'C':row['language_style'],
            'D':row['proposed_priority'],'F':row['source_group_id'],'G':row['proposed_escalation']}
        for col,value in expected_fields.items():
            if b['cells'].get(f'{col}{br}')!=value:reject('signed_workbook_source_field_mismatch',column=col)
        if approval['human_decision']!='Approve' or b['cells'].get(f'I{br}')!='Approve':reject('case_not_explicitly_approved')
        if approval['human_final_priority']!=row['proposed_priority'] or b['cells'].get(f'J{br}')!=row['proposed_priority']:
            reject('human_final_priority_does_not_equal_original_proposal')
        if not approval.get('human_verifier_alias') or b['cells'].get(f'K{br}')!=approval['human_verifier_alias']:
            reject('human_verifier_alias_missing_or_mismatch')
        if approval['final_escalation']!=row['proposed_escalation']:reject('human_escalation_mismatch')
        for flag in flags:
            if approval.get(flag) is not True:reject('missing_literal_true_human_attestation',flag=flag)
        for col in ('G','H','I','J'):
            if o['cells'].get(f'{col}{orr}')!='Yes':reject('origin_workbook_attestation_not_Yes',column=col)
        if o['cells'].get(f'B{orr}')!=row['scenario_seed'] or o['cells'].get(f'D{orr}')!=row['generation_method']:
            reject('signed_workbook_scenario_seed_or_generation_method_mismatch')
        # JSON is an ID-indexed attestation list, not a second copy of case
        # text/group/language. Bind it through the exact signed workbook tuple.
        for optional in ('concern_text','source_group_id','language_style'):
            if optional in approval and approval[optional]!=row[optional]:reject('optional_signoff_case_field_mismatch',field=optional)
        merged.append(dict(row,human_priority=approval['human_final_priority'],
            human_verifier_alias=approval['human_verifier_alias'],human_verified=approval['human_priority_accepted'],
            not_derived_from_evaluation=approval['human_not_derived_from_evaluation'],
            evaluation_exclusion_reviewed=approval['human_evaluation_exclusion_reviewed'],
            human_language_reviewed=approval['human_language_reviewed'],human_provenance_reviewed=approval['human_provenance_reviewed'],
            human_review_status='APPROVED_GUIDED_RESEARCH_TEAM',review_decision=approval['human_decision'],
            human_review_method=approval['review_method'],human_review_qualification=signed['review_qualification'],
            review_qualification=approval['review_qualification'],
            generation_method_detail=row['generation_provenance'],
            source_candidate_sha256=expected,signed_workbook_sha256=hashes[str(BOOK)],
            human_signoff_sha256=hashes[str(SIGNOFF)],signed_review_row=br,signed_origin_row=orr,
            case_identity_fingerprint_sha256=case_fingerprint(row),
            human_review_notes=b['cells'].get(f'L{br}',''),human_origin_notes=o['cells'].get(f'K{orr}','')))
        reconciliation.append({'example_id':identity,'review_row':br,'origin_row':orr,'source_tuple_sha256':case_fingerprint(row)})
    if failures:
        core.write_json(out/'failed-records.json',failures,exclusive=True)
        raise RuntimeError('Signed reconciliation failed; exact IDs/reasons saved, no registration/training.')
    assert Counter(r['human_priority'] for r in merged)=={'low':90,'moderate':90,'high':90}
    assert Counter(r['language_style'] for r in merged)=={'english':90,'cebuano_english':90,'taglish':90}
    assert Counter(r['proposed_escalation'] for r in merged)=={'No':252,'Possible Urgent':18}
    assert len({r['source_group_id'] for r in merged})==270
    assert all(Counter(r['language_style'] for r in merged if r['human_priority']==label)=={'english':30,'cebuano_english':30,'taglish':30} for label in core.LABELS)
    core.write_jsonl(out/'merged.source.jsonl',merged)
    core.write_json(out/'reconciliation.json',{'exact_signed_workbook_source_tuple_matches':270,
        'source_field_names':['example_id','concern_text','proposed/final_priority','source_group_id','language_style','proposed/final_escalation'],
        'signoff_records':270,'signoff_JSON_repeats_full_case_fields':False,
        'signoff_binding':'JSON approvals by exact ID and priority/escalation; full source tuple independently reconciled against the signed workbook, then hashed.',
        'records':reconciliation,'source_hashes':hashes,'review_qualification':signed['review_qualification'],
        'no_candidate_text_labels_groups_or_escalation_rewritten':True,'failures':[]},exclusive=True)
    print(json.dumps({'phase':'signed_reconciliation_passed','records':270,'source_hashes':hashes}),flush=True)
    known,_=data.prepared_source_rows(core.verify_reference(check_files=False))
    protected=[r for r in known if r['role']!='train']
    dev_manifest=core.json_read(core.ROOT/'input/development-manifest.json')
    assert core.sha_file(core.ROOT/dev_manifest['artifact'])==dev_manifest['sha256']
    dev=core.annotation_texts(core.ROOT/dev_manifest['artifact'],expected=60)
    protected += [dict(r,role='pilot',example_id='pilot:'+r['example_id']) for r in dev]
    real=core.read_records(core.ROOT/public['train_artifact'])
    old_local=core.read_records(core.ROOT/'input/synthetic.accepted.jsonl')
    old_local=[dict(r,example_id='REV90:'+r['example_id'],role='REV90_and_FT2_local') for r in old_local]
    subset=core.read_records(WORKSPACE/'.tmp/priority-model-v2/ft-2/reviewed-training/public.rubric-proposed.jsonl')
    subset=[dict(r,example_id='FT2:'+r['example_id'],role='FT2_public_subset') for r in subset]
    earlier=core.read_records(core.ROOT/'model-c-intake/accepted-9ec0093ed2041716/CONSULTA_AI_Model_C_Training_300_ACCEPTED.jsonl')
    earlier=[dict(r,example_id='earlier:'+r['synthetic_id'],role='earlier_untrained_candidates') for r in earlier]
    existing=protected+real+old_local+subset+earlier
    new=[dict(r,role='FT3_signed') for r in merged];ids={r['example_id'] for r in new}
    groups,pairs,_=data.related_groups(existing+new)
    related=[]
    for group in groups:
        affected=[r['example_id'] for r in group if r['example_id'] in ids]
        if affected and len(group)>1:
            detail=[{'example_id':r['example_id'],'role':r['role']} for r in group]
            related.append(detail)
            failures.extend({'example_id':i,'reason':'exact_normalized_or_0.85_related_group','members':detail} for i in affected)
    pilot_pairs=[]
    for row in new:
        grams=data.grams(row['concern_text'])
        for other in dev:
            score=data.jaccard(grams,data.grams(other['concern_text']))
            if score>=.5:
                item={'example_id':row['example_id'],'protected_id':other['example_id'],'jaccard':score}
                pilot_pairs.append(item);failures.append({'example_id':row['example_id'],'reason':'DEV60_0.50_threshold','detail':item})
    report={'records':270,'comparison_counts':dict(Counter(r['role'] for r in existing)),
        'thresholds_unchanged':{'near_related_groups':.85,'DEV60':.5},'related_groups_involving_FT3':related,
        'near_pairs_involving_FT3':[p for p in pairs if p['left'] in ids or p['right'] in ids],
        'DEV60_pairs_at_0_50':pilot_pairs,'failures':failures,
        'semantic_origin_language_and_source_group_independence_basis':signed['review_qualification'],
        'proven_generation_lineage_or_expert_validation':False,
        'original_concern_texts_unchanged_from_previous_automated_gate':True}
    core.write_json(out/'gate-rerun.json',report,exclusive=True)
    if failures:
        core.write_json(out/'failed-records.json',failures,exclusive=True)
        raise RuntimeError('Supplemental gate failed; stop before registration/training.')
    print(json.dumps({'phase':'supplemental_gates_passed','records':270,'running':'unchanged accepted_synthetic gate'}),flush=True)
    pilot=core.annotation_texts(public['pilot_text_path'],expected=60)
    try:
        accepted=data.accepted_synthetic(out/'merged.source.jsonl',public,pilot)
    except Exception as error:
        core.write_json(out/'gate-failed.json',{'error':str(error)},exclusive=True)
        raise
    for name,sha in {**previous,**historical}.items():assert core.sha_file(WORKSPACE/name)==sha,name
    for name,sha in hashes.items():assert core.sha_file(name)==sha,name
    target=ROOT/'input/augmentation.accepted.jsonl'
    core.write_jsonl(target,accepted)
    result={'accepted_at_utc':core.now(),'artifact':str(target.relative_to(ROOT)),'sha256':core.sha_file(target),
        'records':270,'classes':core.distribution(accepted),'languages':dict(Counter(r['language_style'] for r in accepted)),
        'class_language_counts':{label:dict(Counter(r['language_style'] for r in accepted if r['priority']==label)) for label in core.LABELS},
        'unique_example_ids':270,'unique_source_groups':270,'escalation_metadata':{'No':252,'Possible Urgent':18},
        'source_hashes':hashes,'merged_source_sha256':core.sha_file(out/'merged.source.jsonl'),
        'reconciliation_sha256':core.sha_file(out/'reconciliation.json'),'gate_evidence_sha256':core.sha_file(out/'gate-rerun.json'),
        'human_review_qualification':signed['review_qualification'],'actual_existing_gate_passed':True,
        'no_candidate_content_or_labels_rewritten':True,'previous_files_preserved':len(previous),'historical_files_preserved':len(historical),
        'G_H_training_protocol_found':(ROOT/'protocol.frozen.json').exists(),'training_started':False,'DEV60_scored':False}
    core.write_json(ROOT/'input/augmentation-manifest.json',result,exclusive=True)
    core.write_json(out/'registration-complete.json',{'accepted_manifest_sha256':core.sha_file(ROOT/'input/augmentation-manifest.json'),
        'accepted_artifact_sha256':result['sha256'],'records':270,'gate_passed':True,
        'protocol_required_before_training':True,'training_or_scoring_performed':False},exclusive=True)
    print(json.dumps(result,indent=2))


if __name__=='__main__':main()
