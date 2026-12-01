"""Proposed public review records and leakage screening only, never training registration."""
from collections import Counter,defaultdict
import csv
import json
from pathlib import Path
import re
import sys

sys.stdout.reconfigure(encoding='utf-8')
HERE=Path(__file__).resolve().parent;WORKSPACE=HERE.parents[3]
ROOT=WORKSPACE/'.tmp/priority-model-v2/ihec-public-audit'
sys.path.insert(0,str(HERE.parent/'ft-1'))
import core
import data
from audit import load,write

# Paired Indonesian/English/Filipino lexical concepts are a conservative
# cross-language screening aid, not translation, semantic proof or model scoring.
CONCEPTS={
 'academic_record':r'\b(?:nilai|khs|ipk|transkrip|grade|grading|transcript|marka|grado)\b',
 'enrollment':r'\b(?:krs|registrasi|daftar ulang|enroll\w*|registr\w*|course selection)\b',
 'graduation':r'\b(?:wisuda|yudisium|kelulusan|ijazah|graduat\w*|clearance|completion|makagraduate|pagtatapos)\b',
 'major_assessment':r'\b(?:uas|uts|ujian|sidang|skripsi|thesis|capstone|final exam\w*|major exam\w*|midterm|defen[cs]e)\b',
 'current_block':r'(?:tidak (?:bisa|dapat)|gak bisa|ga bisa|gabisa|ga bs|nggak bisa|gk bisa|terhambat|terkunci|tertahan|gagal|blocked|cannot|can.t|unable|won.t|dili.*(?:ma|maka)|hindi.*(?:ma|maka))',
 'delay':r'\b(?:belum|blm|belom|tertunda|lambat|pending|delay\w*|not yet|still waiting|wala pa|hindi pa)\b',
 'recurrence':r'\b(?:berulang|terus|sebulan|berhari|berkali|repeated\w*|multiple|several|again|gihapon|pa rin)\b',
 'deadline':r'\b(?:batas|ditutup|deadline|cutoff|closing|tomorrow|today|ugma|karon|bukas|ngayon)\b',
 'participation':r'\b(?:hadir|absen\w*|kelas|kuliah|attendance|absen\w*|class|lecture|participat\w*)\b',
 'assistance':r'\b(?:dosen|bimbingan|dospa|dospem|adviser|advisor|instructor|teacher|tutor|consult\w*)\b'}


def signature(text):
    t=core.normalized(text)
    flags={k for k,p in CONCEPTS.items() if re.search(p,t)}
    return {domain+':'+state for domain in ('academic_record','enrollment','graduation','major_assessment','participation','assistance')
            for state in ('current_block','delay','recurrence','deadline') if domain in flags and state in flags}


def main():
    out=ROOT/'review'
    if out.exists():raise RuntimeError('Review audit exists; preserve it.')
    rows=load(ROOT/'huggingface/indonesian_campus_complaints_44k.csv');by_id={r['id']:r for r in rows}
    families=core.json_read(ROOT/'structural/family-membership.public.json')
    with (ROOT/'review-proposals.tsv').open(encoding='utf-8',newline='') as stream:proposals=list(csv.DictReader(stream,delimiter='\t'))
    assert len({p['source_id'] for p in proposals})==len(proposals)
    train={r['id'] for r in load(ROOT/'huggingface/train.csv')}
    assert all(p['source_id'] in train for p in proposals)
    assert all(p['proposed_priority'] in ('Low','Moderate','High','Needs Review','Exclude') for p in proposals)
    assert len({families[p['source_id']] for p in proposals})==len(proposals),'At most one reviewed proposal per source family.'
    near_groups=core.json_read(ROOT/'structural/near-groups.public.json')
    near_map={identity:'NG'+str(i).zfill(5) for i,g in enumerate(near_groups) for identity in g}
    prospective=[p for p in proposals if p['proposed_priority'] in ('Low','Moderate','High')]
    selected_by_near=defaultdict(list)
    for p in prospective:selected_by_near[near_map.get(p['source_id'],'UNIQUE:'+p['source_id'])].append(p)
    conflicts={k:v for k,v in selected_by_near.items() if len({p['proposed_priority'] for p in v})>1}
    redundant=set()
    for key,values in selected_by_near.items():
        if key not in conflicts:
            redundant.update(p['source_id'] for p in sorted(values,key=lambda r:r['source_id'])[1:])
    out.mkdir()
    protected_paths={
        'DEV60':core.ROOT/'input/development.frozen.jsonl',
        'REV90':core.ROOT/'input/synthetic.accepted.jsonl',
        'FT3_270':WORKSPACE/'.tmp/priority-model-v2/ft-3/input/augmentation.accepted.jsonl',
        'FT2_public79':WORKSPACE/'.tmp/priority-model-v2/ft-2/reviewed-training/public.rubric-proposed.jsonl'}
    reference=core.json_read(core.REFERENCE)
    for item in reference['reference_datasets']:
        if any(name in item['path'] for name in ('stanford.validation','stanford.test','upenn')):
            protected_paths[Path(item['path']).stem]=WORKSPACE/item['path']
    protected=[];hashes={};roles={}
    for role,path in protected_paths.items():
        hashes[str(path.relative_to(WORKSPACE))]=core.sha_file(path)
        rs=core.read_records(path);roles[role]=len(rs)
        protected.extend({'example_id':role+':'+str(i),'concern_text':core.input_text(r),'role':role} for i,r in enumerate(rs))
    # Compare every source-family member of the reviewed pool, not just the
    # chosen style. No protected text/ID is copied into any review artifact.
    pool_families={families[p['source_id']] for p in proposals}
    public=[{'example_id':r['id'],'concern_text':r['text_masked'],'family':families[r['id']],'role':'IHEC'}
            for r in rows if families[r['id']] in pool_families]
    groups,pairs,_=data.related_groups(public+protected,threshold=.85)
    blocked=defaultdict(set);lexical=[]
    public_ids={r['example_id'] for r in public}
    for group in groups:
        a=[r for r in group if r['example_id'] in public_ids];b=[r for r in group if r['example_id'] not in public_ids]
        if a and b:
            for r in a:
                for other in b:blocked[r['family']].add(other['role'])
                lexical.append({'public_id':r['example_id'],'public_family':r['family'],
                    'protected_roles':sorted({r['role'] for r in b}),'reason':'exact_normalized_or_0.85_transitive_lexical_group'})
    # Existing extra DEV60 lexical threshold, preserved as screening only.
    pilot=[r for r in protected if r['role']=='DEV60'];pg=[data.grams(r['concern_text']) for r in pilot]
    for r in public:
        g=data.grams(r['concern_text'])
        scores=[data.jaccard(g,v) for v in pg]
        if scores and max(scores)>=.5:
            blocked[r['family']].add('DEV60')
            lexical.append({'public_id':r['example_id'],'public_family':r['family'],'protected_roles':['DEV60'],
                'reason':'DEV60_0.50_char5gram','maximum_score':max(scores)})
    concept_roles=defaultdict(set)
    for r in protected:
        for s in signature(r['concern_text']):concept_roles[s].add(r['role'])
    concept_flags=[]
    for p in prospective:
        r=by_id[p['source_id']];shared=signature(r['text_masked']) & set(concept_roles)
        if shared:concept_flags.append({'public_id':r['id'],'public_family':families[r['id']],
            'shared_topic_state_signatures':sorted(shared),'protected_roles':sorted(set().union(*(concept_roles[s] for s in shared))),
            'meaning':'Broad domain/state overlap only; not proof of paraphrase/derivation. Human cross-language origin review required.'})
    decisions=[];candidate_records=[]
    conflict_ids={p['source_id'] for values in conflicts.values() for p in values}
    for p in proposals:
        r=by_id[p['source_id']];family=families[r['id']];status=p['proposed_priority'];reason=p['rationale']
        if family in blocked:status='Exclude';reason='Protected-source lexical match anywhere in source family; exclude whole family.'
        elif r['id'] in conflict_ids:status='Needs Review';reason+=' Proposed labels conflict within a public near-duplicate group.'
        elif r['id'] in redundant:status='Needs Review';reason+=' Redundant proposed member of the same public near-duplicate component; retained earliest public ID only.'
        decision={'source_id':r['id'],'family_id':family,'original_priority':r['priority'],
            'initial_proposed_priority':p['proposed_priority'],'final_audit_proposal':status,'rationale':reason,
            'near_component':near_map.get(r['id'],'UNIQUE:'+r['id']),'human_verified':False,
            'human_language_and_rubric_review_required':True,'semantic_origin_review_required':True}
        decisions.append(decision)
        if status in ('Low','Moderate','High'):
            candidate_records.append({**decision,'concern_text_original':r['text_masked'],
                'source_core_subject':r['core_subject'],'original_entities_json':r['entities_json'],
                'source_linguistic_style':r['linguistic_style'],'source_language':'Indonesian (may code-switch with English)',
                'source_revision':core.json_read(ROOT/'download-manifest.json')['huggingface_revision'],
                'text_sha256':core.text_sha(r['text_masked']),'annotation_origin':'AI-assisted record-level proposal, not human ground truth',
                'intended_use':'TRAINING ONLY if separately reviewed/accepted; not registered',
                'human_priority':'','reviewer_id':'','review_decision':'','review_notes':''})
    chosen={r['source_id']:r for r in decisions}
    with (out/'all-records.audit.csv').open('x',encoding='utf-8',newline='') as stream:
        cols=['source_id','family_id','original_priority','audit_disposition','reason']
        writer=csv.DictWriter(stream,fieldnames=cols);writer.writeheader()
        for r in rows:
            if r['id'] in chosen:
                d=chosen[r['id']];status=d['final_audit_proposal'];reason=d['rationale']
            elif r['target_biro'] in ('BSP','HUMAS','PPKS','BAK'):
                status='Exclude';reason='Outside this academic-only audit pool: facilities/PR/safety/financial service; not a universal claim that such issues can never affect academics.'
            else:status='Needs Review';reason='Not individually mapped; style/source-family variants must not be counted as independent candidates.'
            writer.writerow({'source_id':r['id'],'family_id':families[r['id']],
                'original_priority':r['priority'],'audit_disposition':status,'reason':reason})
    core.write_jsonl(out/'proposed-candidates.review-only.jsonl',candidate_records)
    write(out/'record-review-decisions.json',decisions)
    write(out/'lexical-screening.json',{'source_roles':roles,'public_family_members_screened':len(public),
        'protected_source_hashes':hashes,'thresholds':{'general':.85,'DEV60':.5},
        'lexical_matches':lexical,'blocked_public_families':{k:sorted(v) for k,v in blocked.items()},
        'protected_text_or_case_IDs_exported':False,'model_scoring_performed':False})
    write(out/'cross-language-topic-screening.json',{'concept_definitions':CONCEPTS,'flags':concept_flags,
        'qualification':'Finite bilingual/multilingual lexical concepts do not detect every cross-language paraphrase. No semantic model/translation was run. Shared broad scenarios do not prove leakage.',
        'human_semantic_origin_gate_passed':False,'protected_text_or_case_IDs_exported':False})
    counts=Counter()
    with (out/'all-records.audit.csv').open(encoding='utf-8',newline='') as stream:
        counts.update(r['audit_disposition'] for r in csv.DictReader(stream))
    all_counts=core.json_read(ROOT/'structural/audit.json')
    result={'reviewed_public_records':len(proposals),'reviewed_coarse_families':len(pool_families),
        'initial_proposals':dict(Counter(p['proposed_priority'] for p in proposals)),
        'final_candidate_records':len(candidate_records),'proposed_classes':dict(Counter(r['final_audit_proposal'] for r in candidate_records)),
        'final_candidate_coarse_families':len({r['family_id'] for r in candidate_records}),
        'all_master_record_dispositions':dict(counts),
        'needs_review_within_curated_pool':sum(d['final_audit_proposal']=='Needs Review' for d in decisions),
        'excluded_within_curated_pool':sum(d['final_audit_proposal']=='Exclude' for d in decisions),
        'public_near_components_with_conflicting_proposed_labels':len(conflicts),
        'public_near_redundant_proposals':len(redundant),'lexically_blocked_source_families':len(blocked),
        'broad_cross_language_topic_flags':len(concept_flags),
        'original_to_proposed':dict(Counter(r['original_priority']+' -> '+r['final_audit_proposal'] for r in candidate_records)),
        'human_review_required_before_registration':True,'registration_ready_records':0,
        'future_final_source_available_in_registered_workflow':False,
        'maximum_future_training_recommendation':min(50,len(candidate_records)),
        'maximum_qualification':'At most this many independently reviewed and semantically deduplicated source families, one unchanged original text each; no forced class quotas or style expansion. Pending semantic/origin and any later supplied final-cohort screen.',
        'suitability':'PARTIAL','training_or_registration_performed':False,'model_inference_performed':False}
    assert sum(counts.values())==44550
    for name,sha in hashes.items():assert core.sha_file(WORKSPACE/name)==sha
    for name,sha in core.json_read(ROOT/'structural/preservation-before.json').items():assert core.sha_file(WORKSPACE/name)==sha
    write(out/'review-summary.json',result)
    print(json.dumps(result,indent=2))


if __name__=='__main__':main()
