"""Seal and screen an AI-authored FT-3 review catalog; no model/training calls.

Human verification remains pending. Existing FT-1 lexical algorithms and exact
thresholds are reused without supplying invented human gate attestations.
"""
from collections import Counter,defaultdict
import csv
import json
from pathlib import Path
import sys

HERE=Path(__file__).resolve().parent
WORKSPACE=HERE.parents[3]
sys.path.insert(0,str(HERE.parent/'ft-1'))
import core
import data
import train

ROOT=WORKSPACE/'.tmp/priority-model-v2/ft-3'


def main():
    out=ROOT/'screening'
    if out.exists():raise RuntimeError('FT-3 catalog already sealed/screened; no overwrite.')
    old={}
    for folder in ('ft-1','ft-2'):
        for base in (WORKSPACE/'.tmp/priority-model-v2'/folder,HERE.parent/folder):
            old.update({str(p.relative_to(WORKSPACE)):core.sha_file(p) for p in base.rglob('*') if p.is_file()})
    historical=core.json_read(core.ROOT/'preservation-before.json')
    ft2=WORKSPACE/'.tmp/priority-model-v2/ft-2'
    completion=core.json_read(ft2/'completion-manifest.json')
    for name,sha in completion['files'].items():assert core.sha_file(ft2/name)==sha,name
    for name,sha in completion['project_source_hashes'].items():assert core.sha_file(HERE.parent/'ft-2'/name)==sha,name
    assert completion['selected_adapter_sha256']=='f1c90e59376d60b9ea8ef5df0dafce8c7782d13fce5dc831f3afe4debc7326f8'
    for name,sha in historical.items():assert core.sha_file(WORKSPACE/name)==sha,name
    plan,public=train.load_plan()
    out.mkdir()
    core.write_json(out/'preservation-before.json',old,exclusive=True)
    catalog=[];source_hashes={}
    for priority in core.LABELS:
        path=ROOT/'authoring'/(priority+'.tsv')
        source_hashes[path.name]=core.sha_file(path)
        with path.open(encoding='utf-8',newline='') as stream:
            for number,row in enumerate(csv.reader(stream,delimiter='|'),start=1):
                if not row:continue
                if len(row)!=6:raise RuntimeError(f'Expected six authored fields: {path.name}:{number}')
                language,slug,category,escalation,text,reason=row
                if language not in ('english','cebuano_english','taglish') or escalation not in ('No','Possible Urgent'):
                    raise RuntimeError('Invalid language/escalation in authoring catalog.')
                catalog.append({'example_id':f'FT3-{priority[0].upper()}{number:03d}',
                    'concern_text':text,'proposed_priority':priority,'proposed_label_id':core.LABELS[priority],
                    'rubric_version':'v2.1','language_style':language,'source_group_id':'ft3-independent-'+slug,
                    'scenario_seed':slug.replace('-',' '),'coverage_category':category,'proposed_escalation':escalation,
                    'rationale':reason,'text_sha256':core.text_sha(text),'source_type':'fictional',
                    'generation_method':'AI-authored independent academic-process scenario catalog; one original concern per declared mechanism/group; no translation expansion.',
                    'generator_identity':'OpenAI Codex, GPT-6-based assistant; exact served model identifier not exposed.',
                    'generation_provenance':'AI-authored from Rubric v2.1 and the stated scenario seed. The authoring assistant had prior DEV60/project context and was not blinded. The catalog was sealed before programmatic screening; no programmatic copying or transformation of protected records was used to create concerns. Independent semantic origin is NOT established and awaits human review.',
                    'provenance_id':f'ft3-authoring-{priority}-{number:03d}',
                    'parent_example_id':None,'human_priority':None,'human_verifier_alias':None,
                    'human_verified':None,'not_derived_from_evaluation':None,'evaluation_exclusion_reviewed':None,
                    'human_review_status':'PENDING','review_decision':'PENDING',
                    'review_qualification':'AI proposals only; human research-team review pending, never independent expert validation.'})
    assert len(catalog)==270,len(catalog)
    assert len({r['example_id'] for r in catalog})==270
    assert len({r['source_group_id'] for r in catalog})==270
    assert Counter(r['proposed_priority'] for r in catalog)=={'low':90,'moderate':90,'high':90}
    assert all(Counter(r['language_style'] for r in catalog if r['proposed_priority']==label)=={'english':30,'cebuano_english':30,'taglish':30} for label in core.LABELS)
    # Catalog bytes/contents are sealed before any protected text comparison.
    core.write_jsonl(out/'catalog.sealed.jsonl',catalog)
    core.write_json(out/'catalog-seal.json',{'sealed_at_utc':core.now(),'authored_file_hashes':source_hashes,
        'catalog_sha256':core.sha_file(out/'catalog.sealed.jsonl'),'records':270,
        'generation_precedes_this_screening':True,'human_approved':False},exclusive=True)
    known,_=data.prepared_source_rows(core.verify_reference(check_files=False))
    protected=[r for r in known if r['role']!='train']
    frozen=core.json_read(core.ROOT/'input/development-manifest.json')
    assert core.sha_file(core.ROOT/frozen['artifact'])==frozen['sha256']
    dev=core.annotation_texts(core.ROOT/frozen['artifact'],expected=60)
    protected += [dict(r,example_id='pilot:'+r['example_id'],role='pilot') for r in dev]
    real=core.read_records(core.ROOT/public['train_artifact'])
    local=core.read_records(core.ROOT/'input/synthetic.accepted.jsonl')
    local=[dict(r,example_id='REV90:'+r['example_id'],role='REV90') for r in local]
    subset=core.read_records(ft2/'reviewed-training/public.rubric-proposed.jsonl')
    subset=[dict(r,example_id='FT2-subset:'+r['example_id'],role='FT2_public_subset') for r in subset]
    previous=core.read_records(core.ROOT/'model-c-intake/accepted-9ec0093ed2041716/CONSULTA_AI_Model_C_Training_300_ACCEPTED.jsonl')
    previous=[dict(r,example_id='previous-untrained:'+r['synthetic_id'],role='previous_untrained_candidates') for r in previous]
    # No final cohort is currently registered. Inventory bounded experimental
    # storage by filename; results/checkpoint files are not cohort inputs.
    future_files=[p for p in (WORKSPACE/'.tmp/priority-model-v2').rglob('*') if p.is_file()
        and p.suffix.lower() in ('.jsonl','.csv','.xlsx')
        and any(x in p.name.lower() for x in ('final-cohort','final_cohort','final90','final_90','final-test-cohort'))]
    if future_files:raise RuntimeError('Possible future final cohort discovered: inspect text-only protection before continuing: '+str(future_files))
    existing=protected+real+local+subset+previous
    synthetic=[dict(r,role='FT3_candidate') for r in catalog]
    identities={r['example_id'] for r in synthetic}
    print(json.dumps({'phase':'catalog_sealed','candidates':270,'comparison_records':len(existing),'role_counts':dict(Counter(r['role'] for r in existing))}),flush=True)
    groups,pairs,_=data.related_groups(existing+synthetic)
    exclusions=defaultdict(list);related=[]
    for group in groups:
        local_ids=sorted(r['example_id'] for r in group if r['example_id'] in identities)
        if local_ids and len(group)>1:
            detail={'candidate_ids':local_ids,'members':[{'example_id':r['example_id'],'role':r['role']} for r in group]}
            related.append(detail)
            for i in local_ids:exclusions[i].append({'reason':'existing_exact_normalized_or_0.85_related_group','detail':detail})
    exact=[];normalized=[]
    for normalize,target in ((False,exact),(True,normalized)):
        buckets=defaultdict(list)
        for r in existing+synthetic:
            key=core.normalized(r['concern_text']) if normalize else r['concern_text']
            buckets[key].append({'example_id':r['example_id'],'role':r['role']})
        target.extend(g for g in buckets.values() if len(g)>1 and any(r['example_id'] in identities for r in g))
    nearest=[];pilot_pairs=[];internal=[]
    grams={r['example_id']:data.grams(r['concern_text']) for r in catalog}
    for row in catalog:
        scores=sorted([(data.jaccard(grams[row['example_id']],data.grams(p['concern_text'])),p['example_id']) for p in dev],reverse=True)
        nearest.append({'candidate_id':row['example_id'],'neighbors':[{'protected_id':i,'character_5gram_jaccard':s} for s,i in scores[:3]]})
        for score,i in scores:
            if score>=.5:
                detail={'candidate_id':row['example_id'],'DEV60_id':i,'character_5gram_jaccard':score}
                pilot_pairs.append(detail);exclusions[row['example_id']].append({'reason':'existing_DEV60_0.50_threshold','detail':detail})
    for i,a in enumerate(catalog):
        for b in catalog[i+1:]:
            score=data.jaccard(grams[a['example_id']],grams[b['example_id']])
            if score>=.5:internal.append({'left':a['example_id'],'right':b['example_id'],'jaccard':score,'diagnostic_only_until_0.85':score<.85})
    accepted=[]
    for r in catalog:
        if r['example_id'] in exclusions:continue
        accepted.append(dict(r,automated_lexical_status='PASS',
            semantic_origin_status='AI scenario/provenance screen completed; HUMAN ORIGIN REVIEW PENDING',
            human_language_review='PENDING'))
    package=ROOT/'review-package';package.mkdir()
    core.write_jsonl(package/'CONSULTA_AI_FT3_CANDIDATES_REVIEW.jsonl',accepted)
    core.write_jsonl(out/'excluded-candidates.jsonl',[r for r in catalog if r['example_id'] in exclusions])
    report={'comparison_counts':dict(Counter(r['role'] for r in existing)),'generated_records':270,
        'retained_for_human_review':len(accepted),'excluded_ids_and_reasons':dict(exclusions),
        'exact_duplicate_groups':exact,'normalized_duplicate_groups':normalized,'related_groups_involving_candidates':related,
        'near_pairs_involving_candidates':[p for p in pairs if p['left'] in identities or p['right'] in identities],
        'DEV60_pairs_at_0.50':pilot_pairs,'nearest_DEV60_lexical_neighbors':nearest,'internal_pairs_at_0.50_diagnostic':internal,
        'thresholds_unchanged':{'all_sources_near':.85,'DEV60_stricter':.5},
        'future_final_cohort_registered_or_discovered':False,'future_final_inventory_scope':'Ignored priority-model-v2 experimental storage, named final-cohort/final90/final_90 files; no private application storage read.',
        'semantic_review_qualification':'Independently authored mechanisms were cataloged before screening; broad rubric themes necessarily overlap prior educational concerns. AI screening cannot establish independent generation lineage, validate Cebuano/Taglish, or replace human review. Generator has prior DEV60 context. All human origin/label/language approvals remain pending.',
        'existing_registration_gate_run':False,'reason_registration_not_run':'The actual gate requires true human verification/exclusion attestations; candidate proposals intentionally have null/pending flags.',
        'model_instantiated':False,'model_training_or_scoring':False,'human_verified_records':0}
    core.write_json(out/'screening.json',report,exclusive=True)
    for name,sha in {**old,**historical}.items():assert core.sha_file(WORKSPACE/name)==sha,name
    metadata={'status':'CANDIDATES_FOR_HUMAN_REVIEW_NOT_TRAINING_READY','records':len(accepted),
        'priority_counts':dict(Counter(r['proposed_priority'] for r in accepted)),
        'class_language_counts':{label:dict(Counter(r['language_style'] for r in accepted if r['proposed_priority']==label)) for label in core.LABELS},
        'escalation_counts':dict(Counter(r['proposed_escalation'] for r in accepted)),
        'unique_example_ids':len({r['example_id'] for r in accepted}),'unique_source_groups':len({r['source_group_id'] for r in accepted}),
        'human_verified_records':0,'research_team_approval_required':True,'independent_expert_validation_claim':False,
        'jsonl_sha256':core.sha_file(package/'CONSULTA_AI_FT3_CANDIDATES_REVIEW.jsonl'),
        'preserved_previous_experiment_files':len(old),'preserved_historical_application_files':len(historical),
        'starting_model_for_future_review_only':{'checkpoint':str(ft2/'runs/D/epoch-3'),'adapter_sha256':completion['selected_adapter_sha256']},
        'training_started':False,'DEV60_scored':False,'untouched_final_test_used':False}
    core.write_json(package/'candidate-package-manifest.json',metadata,exclusive=True)
    print(json.dumps(metadata,indent=2))


if __name__=='__main__':main()
