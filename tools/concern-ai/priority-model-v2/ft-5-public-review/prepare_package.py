"""Create a targeted public-only human-review package. No training/inference.

Old audits, protected records, application files and model artifacts are read-only.
"""
from collections import Counter, defaultdict
from datetime import datetime, timezone
import ast
import csv
import hashlib
import importlib.util
import io
import json
from pathlib import Path
import re
import sys
import zipfile

sys.stdout.reconfigure(encoding='utf-8')
HERE=Path(__file__).resolve().parent
WORKSPACE=HERE.parents[3]
BASE=WORKSPACE/'.tmp/priority-model-v2'
ROOT=BASE/'ft-5-public-review'
OUT=ROOT/'outputs/20261111-targeted-review'
sys.path.insert(0,str(HERE.parent/'ft-1'))
import core
import data

SOURCES={
 'IHEC':{'area':'ihec-public-audit','dataset':'YogaSWD/indonesian-campus-complaints',
         'url':'https://huggingface.co/datasets/YogaSWD/indonesian-campus-complaints',
         'revision':'eed02db701635035947744931aad417ce2e87535','license':'CC BY 4.0',
         'language':'Indonesian; may include English','provenance':'Unclear',
         'qualification':'Multi-style corpus. Actual human authorship, generation lineage and priority adjudication are not established.'},
 'USC':{'area':'student-complaints-public-audit','dataset':'alaminxpro/university-students-complaints',
        'url':'https://huggingface.co/datasets/alaminxpro/university-students-complaints',
        'revision':'ce141f85e964728a0ff7b35ab366146f28f4d45a','license':'CC BY 4.0',
        'language':'English','provenance':'Unclear',
        'qualification':'Source claims real-world complaints, but per-record human annotation, paraphrase lineage and consent/privacy evidence are not established.'},
 'KAG':{'area':'kaggle-public-audit','dataset':'liamyyc/university-student-support-ticket-dataset',
        'url':'https://www.kaggle.com/datasets/liamyyc/university-student-support-ticket-dataset',
        'revision':'Kaggle version 1; updated 2026-03-21T21:24:26.107Z','license':'CC BY 4.0',
        'language':'English','provenance':'Synthetic',
        'qualification':'Uploader explicitly discloses GPT/Gemini generation. Prompt-defined source priorities were not human annotated. Full generation lineage is unavailable.'}}

# Public-source selection, fixed before protected texts are read. No class quotas.
PICKS={
 'IHEC':['BIMA-0008','BKP-3037','PERPUS-0748','BAP-1256','BAP-0109','BAP-0088','BAP-0555','PERPUS-0472','BTI-0139','PERPUS-0054'],
 'USC':['36','63','9','10','29','54','67','72','308','333','66'],
 'KAG':['1610','6118','1808','3208','5698','91','4907','6290','2118','7336','1364','5472','3310',
        '2978','6742','5272','527','6070','3089','2828','4134','7173','2659','5486','1087','3181','6634']}

# Only public concerns are referenced in these conservative semantic groupings.
CONSOLIDATIONS=[
 {'members':['IHEC:PERPUS-0748','IHEC:PERPUS-2192','IHEC:PERPUS-1765','IHEC:PERPUS-0854'],
  'retained':'IHEC:PERPUS-0748','reason':'Shared long thesis-clearance/near-defense-cutoff template; retain one coherent representative, not four independent concerns.'},
 {'members':['KAG:5698','IHEC:ULT-0078'],'retained':'KAG:5698',
  'reason':'Final-examination clash scenario. Retain the explicit unresolved next-day case instead of counting the abbreviated clash as another family.'},
 {'members':['KAG:3208','IHEC:ULT-0131'],'retained':'KAG:3208',
  'reason':'Final-examination entry/participation denial. Retain explicit identity-based denial; the short IHEC statement adds uncertain context.'},
 {'members':['KAG:2828','IHEC:BAP-0191','IHEC:BAP-0234','IHEC:BAP-0906'],
  'retained':'KAG:2828','reason':'Missing/unconfirmed assessment-grade scenario; no style/administrative wording expansion.'},
 {'members':['USC:10','IHEC:BPM-0173','IHEC:BPM-0561'],'retained':'USC:10',
  'reason':'Unavailable/unresponsive academic adviser/supervision scenario; choose one concise representative.'},
 {'members':['USC:29','USC:27'],'retained':'USC:29',
  'reason':'Classroom display/equipment impedes instruction; retain explicit lecture-time loss instead of another equipment variant.'},
 {'members':['USC:67','USC:71'],'retained':'USC:67',
  'reason':'Project-group formation/participation problem; retain actual unassigned-student impact instead of another group-policy variant.'},
]


def read(path):return core.json_read(path)
def write(path,value):core.write_json(path,value,exclusive=True)
def load_csv(path):
    with path.open(encoding='utf-8-sig',newline='') as stream:return list(csv.DictReader(stream,strict=True))


def trusted_helpers():
    scope={'core':core,'re':re}
    for filename,names in [('ihec-public-audit/prepare_review.py',{'signature'}),('student-complaints-public-audit/review_and_screen.py',{'screen_signature'})]:
        tree=ast.parse((HERE.parent/filename).read_text(encoding='utf-8'))
        nodes=[n for n in tree.body if (isinstance(n,ast.FunctionDef) and n.name in names) or
               (isinstance(n,ast.Assign) and any(isinstance(t,ast.Name) and t.id=='CONCEPTS' for t in n.targets))]
        exec(compile(ast.Module(body=nodes,type_ignores=[]),'trusted_public_screen','exec'),scope)
    return scope


def workbook_rows(path):
    # Reuse only the trusted, read-only XML/ZIP reader, never load source macros.
    scope={'zipfile':zipfile,'ET':__import__('xml.etree.ElementTree',fromlist=['ElementTree'])}
    tree=ast.parse((HERE.parent/'student-complaints-public-audit/audit.py').read_text(encoding='utf-8'))
    nodes=[n for n in tree.body if isinstance(n,ast.FunctionDef) and n.name=='xlsx_rows']
    exec(compile(ast.Module(body=nodes,type_ignores=[]),'trusted_xlsx_reader','exec'),scope)
    return scope['xlsx_rows'](path)


def main():
    if (ROOT/'preparation-manifest.json').exists():raise RuntimeError('Prepared review package already exists. Preserve it.')
    ROOT.mkdir(parents=True,exist_ok=True)
    old_manifest=read(BASE/'kaggle-public-audit/completion-manifest.json')
    before=read(BASE/'kaggle-public-audit/preservation-before.json')
    before.update(old_manifest['files'])
    before[str((BASE/'kaggle-public-audit/completion-manifest.json').relative_to(WORKSPACE))]=core.sha_file(BASE/'kaggle-public-audit/completion-manifest.json')
    for name,digest in before.items():assert core.sha_file(WORKSPACE/name)==digest,name
    write(ROOT/'preservation-before.json',before)
    pools={}
    for key,meta in SOURCES.items():
        folder='final-review' if key=='KAG' else 'review'
        pools[key]=core.read_records(BASE/meta['area']/folder/'proposed-candidates.review-only.jsonl')
    assert sum(map(len,pools.values()))==118
    candidates=[];lookup={}
    for key,rows in pools.items():
        for r in rows:
            identity=r.get('source_id',r.get('example_id'))
            lookup[key+':'+identity]=r
    # Reconcile selected texts and original labels against unchanged downloaded data.
    ihec_rows=load_csv(BASE/'ihec-public-audit/huggingface/indonesian_campus_complaints_44k.csv')
    ihec_original={r['id']:r for r in ihec_rows}
    usc_rows=workbook_rows(BASE/'student-complaints-public-audit/source/university_students_complaints.xlsx')
    usc_original={r['ID']:r for r in usc_rows}
    kag_rows=[]
    zip_path=BASE/'kaggle-public-audit/source/liamyyc__university-student-support-ticket-dataset__v1.zip'
    with zipfile.ZipFile(zip_path) as archive:
        for name in archive.namelist():
            for r in csv.DictReader(io.StringIO(archive.read(name).decode('utf-8-sig')),strict=True):
                kag_rows.append({**r,'source_file':name})
    kag_original={r['Query_ID']:r for r in kag_rows}
    for key,ids in PICKS.items():
        for identity in ids:
            row=lookup[key+':'+identity];meta=SOURCES[key]
            text=row.get('concern_text_original',row.get('concern_text'))
            label=row.get('final_audit_proposal',row.get('proposed_priority'))
            rationale=row['rationale']
            if key=='IHEC':
                original=ihec_original[identity];assert text==original['text_masked'];source_label=original['priority'];family=row['family_id']
            elif key=='USC':
                original=usc_original[identity];assert text==original['Complaint_Description'];source_label=original['Severity'];family=row['source_family']
            else:
                original=kag_original[identity];assert text==original['Query_Text'];source_label=original['Priority_Label'];family=row['lexical_family']
            assert core.text_sha(text)==row['text_sha256']
            prior_label=label
            if key=='KAG' and identity=='7336':
                label='Needs Review'
                rationale='A clinical-placement selection portal is locked and closes in 30 minutes. Confirm that this is a mandatory academic progression step before assigning High. The text alone does not settle that scope.'
            candidates.append({'source_key':key,'source_dataset':meta['dataset'],'source_record_id':identity,
                'concern_text_original':text,'original_source_label':source_label,'proposed_priority':label,
                'prior_audit_proposal':prior_label,'rationale':rationale,'source_family_id':family,
                'source_text_sha256':core.text_sha(text),'provenance':meta['provenance'],
                'provenance_qualification':meta['qualification'],'source_language':meta['language'],
                'source_revision':meta['revision'],'source_url':meta['url'],'source_license':meta['license'],
                'human_decision':'','human_final_label':'','human_notes':'','human_verified':False,
                'intended_use':'HUMAN_REVIEW_ONLY. Training not registered or authorized.',
                'rubric_version':'v2.1','boundary_useful':label in ('Moderate','High','Needs Review')})
    assert len(candidates)==48
    selected_keys={r['source_key']+':'+r['source_record_id'] for r in candidates}
    for group in CONSOLIDATIONS:
        assert len(set(group['members'])&selected_keys)==1
        assert group['retained'] in selected_keys
    # Public-only lexical/normalized/near check across the combined selected pool.
    public_selected=[{'example_id':r['source_key']+':'+r['source_record_id'],'concern_text':r['concern_text_original']} for r in candidates]
    related,near_pairs,_=data.related_groups(public_selected,.85)
    assert all(len(g)==1 for g in related),'Review unresolved public selected-pool near duplicates instead of packing copies.'
    assert len({core.normalized(r['concern_text_original']) for r in candidates})==48
    # Expand all available original source-family members of the selected pool.
    ihec_family=read(BASE/'ihec-public-audit/structural/family-membership.public.json')
    usc_family=read(BASE/'student-complaints-public-audit/review/family-membership.reviewed.public.json')
    kag_family=read(BASE/'kaggle-public-audit/structural/family-membership.public.json')
    selected_families={k:{r['source_family_id'] for r in candidates if r['source_key']==k} for k in SOURCES}
    public=[]
    for row in ihec_rows:
        family=ihec_family[row['id']]
        if family in selected_families['IHEC']:public.append({'example_id':'IHEC:'+row['id'],'concern_text':row['text_masked'],'family':'IHEC:'+family,'role':'public'})
    for row in usc_rows:
        family=usc_family[row['ID']]
        if family in selected_families['USC']:public.append({'example_id':'USC:'+row['ID'],'concern_text':row['Complaint_Description'],'family':'USC:'+family,'role':'public'})
    for row in kag_rows:
        family=kag_family[row['Query_ID']]
        if family in selected_families['KAG']:public.append({'example_id':'KAG:'+row['Query_ID'],'concern_text':row['Query_Text'],'family':'KAG:'+family,'role':'public'})
    prior=read(BASE/'student-complaints-public-audit/review/leakage-screening.json')
    protected=[];cohorts={}
    for name,digest in prior['protected_source_hashes'].items():
        path=WORKSPACE/name;assert core.sha_file(path)==digest,name
        role=path.name.rsplit('.',1)[0]
        if path.name=='development.frozen.jsonl':role='DEV60'
        elif path.name=='synthetic.accepted.jsonl':role='REV90'
        elif path.name=='augmentation.accepted.jsonl':role='FT3_270'
        elif 'rubric-proposed' in path.name:role='FT2_public79'
        rows=core.read_records(path);cohorts[role]=len(rows)
        protected.extend({'example_id':role+':'+str(i),'concern_text':core.input_text(r),'role':role} for i,r in enumerate(rows))
    groups,_,_=data.related_groups(public+protected,.85)
    blocked=defaultdict(set)
    for group in groups:
        roles={r['role'] for r in group if r['role']!='public'}
        for r in group:
            if r['role']=='public' and roles:blocked[r['family']].update(roles)
    devgrams=[data.grams(r['concern_text']) for r in protected if r['role']=='DEV60']
    for row in public:
        grams=data.grams(row['concern_text'])
        if any(data.jaccard(grams,g)>=.5 for g in devgrams):blocked[row['family']].add('DEV60_0.50')
    scope=trusted_helpers();signatures=defaultdict(set)
    for row in protected:
        for sig in scope['screen_signature'](row['concern_text'],scope['signature']):signatures[sig].add(row['role'])
    included=[];exclusions=[];alerts=[]
    for row in candidates:
        source_family=row['source_key']+':'+row['source_family_id']
        if source_family in blocked:
            exclusions.append({'public_source_id':row['source_key']+':'+row['source_record_id'],
                               'reason':'Protected lexical match anywhere in source family','protected_roles':sorted(blocked[source_family])})
            continue
        shared=scope['screen_signature'](row['concern_text_original'],scope['signature']) & set(signatures)
        row['semantic_topic_state_alerts']=sorted(shared)
        row['leakage_origin_warning']='No lexical hit at the audit thresholds. Origin and semantic-family approval remain pending.'
        if shared:
            row['leakage_origin_warning']='Topic/state overlap with protected material. Human semantic/origin review required. No lexical hit at the audit thresholds.'
            alerts.append({'public_source_id':row['source_key']+':'+row['source_record_id'],
                           'shared_signatures':sorted(shared),
                           'protected_roles':sorted(set().union(*(signatures[s] for s in shared))),
                           'qualification':'Broad topic/state alert only, not proven derivation. No protected text or case identifiers exported.'})
        if row['source_key']=='IHEC':row['leakage_origin_warning']+=' Qualified Indonesian review required. Source multi-style lineage is unclear.'
        elif row['source_key']=='USC':row['leakage_origin_warning']+=' Verify source privacy and authorship claims.'
        else:row['leakage_origin_warning']+=' Generated public text. Prompt lineage and human labels are unverified.'
        if row['source_record_id'] in ('7336','3310') and row['source_key']=='KAG':row['leakage_origin_warning']+=' Confirm mandatory academic placement scope.'
        included.append(row)
    # No final cohort is read. Only inspect known workflow filenames for a registered source.
    final_registrations=[str(p.relative_to(WORKSPACE)) for p in BASE.rglob('*') if p.is_file() and
        re.search(r'(?:final[-_.]?(?:cohort|registration)|(?:cohort|registration)[-_.]?final)',p.name,re.I)]
    if final_registrations:raise RuntimeError('A possible final-cohort registration now exists. Stop for safe registration-path review, without opening final text.')
    assert len(included)<=50
    order={'High':0,'Moderate':1,'Needs Review':2,'Low':3,'Exclude':4}
    included.sort(key=lambda r:(order[r['proposed_priority']],r['source_key'],r['source_record_id']))
    for i,row in enumerate(included,1):
        row['review_id']=f'FT5-PUB-{i:03d}'
        row['scenario_family_id']=f'FT5-SC-{i:03d}'
    for group in CONSOLIDATIONS:
        group['retained_review_id']=next((r['review_id'] for r in included if r['source_key']+':'+r['source_record_id']==group['retained']),None)
    OUT.mkdir(parents=True,exist_ok=True)
    core.write_jsonl(OUT/'CONSULTA_AI_FT5_PUBLIC_CANDIDATES_REVIEW.jsonl',included)
    decisions=[]
    for identity,row in lookup.items():
        if identity in selected_keys:status='Selected for review';reason='Targeted explicit academic boundary or small Low stability group; source text unchanged.'
        else:
            match=next((g for g in CONSOLIDATIONS if identity in g['members']),None)
            status='Not selected';reason=match['reason'] if match else 'Omitted from bounded targeted review: redundant topic, weaker academic evidence, or lower relevance than retained contrasts. No source record deleted or relabeled.'
        decisions.append({'public_source_id':identity,'package_disposition':status,'reason':reason})
    write(ROOT/'selection-decisions.public.json',decisions)
    write(ROOT/'scenario-consolidations.public.json',CONSOLIDATIONS)
    write(ROOT/'leakage-screening.json',{'screened_at_utc':datetime.now(timezone.utc).isoformat(),
        'thresholds':{'normalized_exact':True,'char5gram_jaccard':.85,'extra_DEV60_jaccard':.5},
        'protected_source_hashes':prior['protected_source_hashes'],'cohort_counts':cohorts,
        'public_source_family_rows_screened':len(public),'source_family_row_counts':dict(Counter(r['example_id'].split(':')[0] for r in public)),
        'lexical_family_exclusions':exclusions,'semantic_topic_state_alerts':alerts,
        'selected_internal_near_pairs':near_pairs,'future_final_cohort_status':'Not registered in available workflow. No final cohort opened; screening pending.',
        'origin_gate_passed':False,'protected_text_or_case_ids_exported':False,'model_inference_performed':False})
    counts={label:sum(r['proposed_priority']==label for r in included) for label in ('Low','Moderate','High','Needs Review','Exclude')}
    summary={'candidate_count':len(included),'proposed_label_counts':counts,
        'source_counts':dict(Counter(r['source_dataset'] for r in included)),
        'provenance_counts':dict(Counter(r['provenance'] for r in included)),
        'human_authorship_verified_count':0,'scenario_family_representatives':len(included),
        'scenario_family_qualification':'Conservative source-only review groups. Complete generator lineage unavailable; qualified human review may merge further.',
        'moderate_high_proposals':sum(r['proposed_priority'] in ('Moderate','High') for r in included),
        'boundary_review_cases_including_Needs_Review':sum(r['boundary_useful'] for r in included),
        'semantic_alert_count':len(alerts),'lexical_excluded_candidates':len(exclusions),
        'protected_records_screened':sum(cohorts.values()),'public_family_rows_screened':len(public),
        'origin_review_required':True,'future_final_screen_pending':True,
        'human_fields_blank':True,'accepted_training_records':0,'FT5_training_created':False,
        'previous_artifact_hashes_preserved':len(before),'sources':SOURCES,
        'proposal_reconsideration':{'KAG:7336':'Prior audit High becomes Needs Review in this package because mandatory academic scope is not explicit. Original audit untouched.'}}
    write(ROOT/'package-summary.json',summary)
    write(ROOT/'preparation-manifest.json',{'summary':summary,'created_at_utc':datetime.now(timezone.utc).isoformat(),
        'source_artifact_hashes':{str((BASE/meta['area']/('final-review' if key=='KAG' else 'review')/'proposed-candidates.review-only.jsonl').relative_to(WORKSPACE)):core.sha_file(BASE/meta['area']/('final-review' if key=='KAG' else 'review')/'proposed-candidates.review-only.jsonl') for key,meta in SOURCES.items()},
        'review_jsonl_sha256':core.sha_file(OUT/'CONSULTA_AI_FT5_PUBLIC_CANDIDATES_REVIEW.jsonl')})
    for name,digest in before.items():assert core.sha_file(WORKSPACE/name)==digest,name
    print(json.dumps({k:summary[k] for k in ('candidate_count','proposed_label_counts','source_counts','provenance_counts','semantic_alert_count','public_family_rows_screened','previous_artifact_hashes_preserved')},indent=2))


if __name__=='__main__':main()
