"""Record-level public rubric proposals and protection screening. No model evaluation."""
from collections import Counter,defaultdict
import csv
import importlib.util
import json
from pathlib import Path
import sys

sys.stdout.reconfigure(encoding='utf-8')
HERE=Path(__file__).resolve().parent;WORKSPACE=HERE.parents[3]
ROOT=WORKSPACE/'.tmp/priority-model-v2/student-complaints-public-audit'
sys.path.insert(0,str(HERE.parent/'ft-1'))
import core
import data
from audit import load,write,xlsx_rows

# These are human-review proposals authored from the public descriptions only.
# No original severity is used to select a target label.
PROPOSALS={
 '9':('Moderate','Current loud conversation in the library explicitly prevents study/concentration; severe accumulated consequences are not stated.'),
 '10':('Moderate','The academic adviser is persistently unavailable; a major requirement, failure or progression consequence is not explicitly blocked.'),
 '12':('Moderate','Lift queues explicitly make timely class attendance difficult; no substantial accumulated academic loss is stated.'),
 '27':('Moderate','Poor projector output explicitly affects several lectures; the text does not establish substantial learning loss or failed major assessments.'),
 '29':('Moderate','Faulty classroom connections explicitly consume lecture time; the amount or severe accumulated consequence is not established.'),
 '36':('High','Repeated disconnections are explicitly described as severely disrupting academic activities, research and online learning, making the study environment ineffective.'),
 '54':('Moderate','Inaudible instructor speech in large classrooms is a current access-to-instruction problem; no major accumulated consequence is explicit.'),
 '62':('Low','A planning proposal moves an extracurricular event away from assessment-heavy weeks; no actual missed requirement, failed assessment or current academic loss is stated.'),
 '63':('High','A named course repeatedly ends significantly earlier than its allocated instructional time, explicitly establishing recurring substantial loss of instruction.'),
 '66':('Low','A retrospective one-day result-viewing delay is described; no ongoing access problem, missed requirement or progression consequence is stated.'),
 '67':('Moderate','Students without project groups currently suffer from group-formation problems; no failed major deliverable or completion risk is explicit.'),
 '71':('Moderate','Recurring self-selected project-group conflicts are a current participation problem; no substantial failed requirements or completion consequences are explicit.'),
 '72':('Moderate','Uneven quiz difficulty presents a current assessment-fairness problem; own failed assessments or severe accumulated academic loss are not stated.'),
 '73':('Moderate','Unequal quiz resources explicitly leave some students struggling; repeated major assessment failures or progression risk are not stated.'),
 '308':('Moderate','Power interruptions explicitly occur during lab sessions; duration, failed major work and severe accumulated consequences are not stated.'),
 '333':('Moderate','Delayed fee clearance is explicitly connected to registration, making this a direct academic-administration exception to unrelated-finance exclusion; no actual denied registration or severe cutoff consequence is stated.')}

NEEDS={
 '7':('Needs Review','Slow lab computers lack an explicit academic consequence in the base text; related variants also occur in the native test.'),
 '14':('Low','A proposed improvement-exam grade-cap policy change states no personal failed assessment or current participation loss; native-test family withheld.'),
 '18':('Needs Review','Important work is not necessarily required academic work; generic connectivity severity must not be assumed.'),
 '20':('Needs Review','A claim about unqualified teachers lacks explicit current learning/assessment consequences; native-test family overlaps after grouping.'),
 '21':('Needs Review','Research-facility and professor-improvement aspirations do not identify current required academic participation loss.'),
 '42':('Needs Review','Faulty lab computers alone do not say what required academic work is affected.'),
 '44':('Needs Review','Missing attendance is described as a possible consequence; verify actual mandatory attendance/access impact rather than invent it.'),
 '47':('Needs Review','Prayer/lunch allocation does not explicitly establish current academic loss.'),
 '48':('Moderate','Lab maintenance explicitly hampers studies, but the complete related family is withheld because it intersects the native test.'),
 '49':('Moderate','The projector cannot be seen from the rear of class, affecting instruction access; native-test family withheld.'),
 '52':('Needs Review','Lab-equipment problems need confirmation of required academic-work impact rather than an assumed consequence.'),
 '55':('Low','Faculty-evaluation timing is a policy/planning request without current academic loss; native-test family withheld.'),
 '56':('Low','A request for model exam scripts clarifies answer expectations without stated assessment failure; workbook-only family deferred, not silently added.'),
 '61':('Low','Preferred semester/winter-break timing is planning rather than current academic loss; native-test family withheld.'),
 '69':('Needs Review','Thesis-supervisor selection is called frustrating, without explicit inability to proceed, failure or major consequence.'),
 '74':('Moderate','Recurring quiz/lecture mismatch raises assessment fairness, not explicit personal repeated major failures; native-test family withheld including workbook-only paraphrase.'),
 '297':('Moderate','Power outages during lectures are academic participation issues, but this workbook-only record is deferred pending source-scope confirmation.'),
 '301':('Needs Review','Voltage fluctuation affects equipment; actual required academic participation loss is not explicit.'),
 '315':('Needs Review','Lab electricity loss at peak hours lacks an explicit affected required session/work item; retain for review rather than inflate candidates.'),
 '338':('Needs Review','A payment-deadline portal crash does not explicitly state academic registration, assessment or progression consequences.'),
 '387':('Needs Review','Elevator capacity during class changes lacks an explicitly missed or delayed class in this text.')}

MANUAL_MERGES=[
 {'source_ids':['42','116'],'reason':'Same lab-computers complaint with only in/at-lab preposition variation and a generic request suffix.'},
 {'source_ids':['39','261'],'reason':'Same one-wheelchair-per-floor proposal, available versus in service plus a generic request suffix.'},
 {'source_ids':['74','222'],'reason':'Same recurrent quiz/lecture mismatch proposition with often/frequently and disadvantage/handicap synonyms.'}]

# Additional source-neutral English/Indonesian topic-state screening vocabulary.
# It is not an acceptance gate, labeler or paraphrase certificate.
def screen_signature(text,inherited):
    import re
    t=core.normalized(text);result=set(inherited(text))
    topics={
        'academic_study':r'\b(?:stud(?:y|ies)|academic|learn\w*|research|belajar|perkuliahan)\b',
        'participation':r'\b(?:classes|lectures?|attendance|kuliah|kehadiran)\b',
        'major_assessment':r'\b(?:quizz?es|exams?|projects?|assignments?|ujian|tugas)\b',
        'assistance':r'\b(?:advis[eo]r|teachers?|instructors?|dosen|bimbingan)\b'}
    states={
        'current_problem':r'\b(?:difficult|loss|disrupt\w*|conflicts?|struggl\w*|unfair|hamper\w*|terhambat|terganggu)\b|cannot|never find|unable',
        'recurrence':r'\b(?:frequent\w*|often|repeated\w*|recurr\w*|regularly|never|berulang|sering|terus)\b'}
    for domain,dp in topics.items():
        for state,sp in states.items():
            if re.search(dp,t) and re.search(sp,t):result.add(domain+':'+state)
    return result


def main():
    out=ROOT/'review'
    if out.exists():raise RuntimeError('Review already exists; preserve it.')
    rows=xlsx_rows(ROOT/'source/university_students_complaints.xlsx');by_id={r['ID']:r for r in rows}
    initial=core.json_read(ROOT/'structural/family-membership.public.json')
    keys=sorted(set(initial.values()));indices={k:i for i,k in enumerate(keys)};u=data.Groups(len(keys))
    for merge in MANUAL_MERGES:
        ids=merge['source_ids']
        for i in ids[1:]:u.join(indices[initial[ids[0]]],indices[initial[i]])
    family={i:'USC-RF'+str(u.find(indices[f])).zfill(3) for i,f in initial.items()}
    buckets=defaultdict(list)
    for row in rows:buckets[family[row['ID']]].append(row)
    train={r['ID'] for r in load(ROOT/'source/train.csv')};test={r['ID'] for r in load(ROOT/'source/test.csv')}
    assert all(i in train for i in PROPOSALS)
    assert len({family[i] for i in PROPOSALS})==len(PROPOSALS)
    assert not any(any(r['ID'] in test for r in buckets[family[i]]) for i in PROPOSALS)
    out.mkdir();write(out/'manual-family-merges.public.json',MANUAL_MERGES)
    write(out/'family-membership.reviewed.public.json',family)
    # Reuse the existing screen definitions without altering its source or data.
    spec=importlib.util.spec_from_file_location('ihec_screen',HERE.parent/'ihec-public-audit/prepare_review.py')
    ihec_screen=importlib.util.module_from_spec(spec);spec.loader.exec_module(ihec_screen)
    prior_screen=core.json_read(WORKSPACE/'.tmp/priority-model-v2/ihec-public-audit/review/lexical-screening.json')
    protected=[]
    roles={};hashes={}
    for name,digest in prior_screen['protected_source_hashes'].items():
        path=WORKSPACE/name;assert core.sha_file(path)==digest;hashes[name]=digest
        role=path.name.rsplit('.',1)[0]
        if path.name=='development.frozen.jsonl':role='DEV60'
        elif path.name=='synthetic.accepted.jsonl':role='REV90'
        elif path.name=='augmentation.accepted.jsonl':role='FT3_270'
        elif 'rubric-proposed' in path.name:role='FT2_public79'
        rs=core.read_records(path);roles[role]=len(rs)
        protected.extend({'example_id':role+':'+str(i),'concern_text':core.input_text(r),'role':role} for i,r in enumerate(rs))
    candidate_families={family[i] for i in PROPOSALS}
    public=[{'example_id':'USC:'+r['ID'],'concern_text':r['Complaint_Description'],'role':'USC','family':family[r['ID']]}
            for r in rows if family[r['ID']] in candidate_families]
    groups,_,_=data.related_groups(public+protected,.85)
    blocked=defaultdict(set)
    for group in groups:
        p=[r for r in group if r['role']=='USC'];q=[r for r in group if r['role']!='USC']
        if p and q:
            for r in p:blocked[r['family']].update(r['role'] for r in q)
    dev=[data.grams(r['concern_text']) for r in protected if r['role']=='DEV60']
    for r in public:
        g=data.grams(r['concern_text'])
        if any(data.jaccard(g,v)>=.5 for v in dev):blocked[r['family']].add('DEV60')
    signatures=defaultdict(set)
    for r in protected:
        for s in screen_signature(r['concern_text'],ihec_screen.signature):signatures[s].add(r['role'])
    concept_alerts=[]
    for i in PROPOSALS:
        shared=screen_signature(by_id[i]['Complaint_Description'],ihec_screen.signature)&set(signatures)
        if shared:concept_alerts.append({'public_source_id':i,'family':family[i],
            'shared_concepts':sorted(shared),'protected_roles':sorted(set().union(*(signatures[s] for s in shared))),
            'qualification':'Broad topic/state similarity only, not established paraphrase or derivation; human origin review required.'})
    candidates=[]
    for i,(label,reason) in PROPOSALS.items():
        r=by_id[i]
        if family[i] in blocked:continue
        candidates.append({'source_dataset':'alaminxpro/university-students-complaints','source_id':i,
            'source_revision':core.json_read(ROOT/'download-manifest.json')['revision'],
            'source_family':family[i],'declared_source_group_ids':sorted({r['Complaint_Group_ID'] for r in buckets[family[i]]},key=int),
            'concern_text_original':r['Complaint_Description'],'text_sha256':core.text_sha(r['Complaint_Description']),
            'source_category':r['Category'],'source_severity':r['Severity'],'source_language':'English',
            'proposed_priority':label,'rationale':reason,'annotation_origin':'AI-assisted text-only rubric proposal, not human ground truth',
            'intended_use':'TRAINING ONLY after independent review/registration; not accepted now',
            'human_verified':False,'human_priority':'','human_escalation':'','reviewer_id':'','review_decision':'',
            'semantic_origin_review_required':True,'source_privacy_review_required':True})
    selected={r['source_family']:r for r in candidates}
    needs={family[i]:(i,label,reason) for i,(label,reason) in NEEDS.items()}
    dispositions=[]
    for f,rs in sorted(buckets.items()):
        first=min(rs,key=lambda r:int(r['ID']))
        if f in selected:
            c=selected[f];status=c['proposed_priority'];reason=c['rationale'];representative=c['source_id']
        elif f in blocked:status='Exclude';reason='Protected-source lexical match; whole family excluded.';representative=first['ID']
        elif f in needs:representative,proposed,reason=needs[f];status='Needs Review'
        else:status='Exclude';reason='No explicit required academic-work/participation impact; generic facilities, unrelated service/finance, safety or non-academic concern outside this narrow audit.';representative=first['ID']
        dispositions.append({'family_id':f,'representative_id':representative,'audit_disposition':status,
            'source_row_count':len(rs),'csv_row_count':sum(r['ID'] in train|test for r in rs),
            'original_categories':dict(Counter(r['Category'] for r in rs)),
            'source_severities':dict(Counter(r['Severity'] for r in rs)),
            'reason':reason,'native_test_members':sum(r['ID'] in test for r in rs),
            'workbook_only_members':sum(r['ID'] not in train|test for r in rs)})
    core.write_jsonl(out/'proposed-candidates.review-only.jsonl',candidates)
    write(out/'family-dispositions.public.json',dispositions)
    member_status={r['ID']:next(d['audit_disposition'] for d in dispositions if d['family_id']==family[r['ID']]) for r in rows}
    with (out/'all-records.audit.csv').open('x',encoding='utf-8',newline='') as stream:
        cols=['source_id','source_category','source_severity','declared_group_id','expanded_family','source_partition','family_audit_disposition','selected_representative']
        w=csv.DictWriter(stream,fieldnames=cols);w.writeheader()
        for r in rows:w.writerow({'source_id':r['ID'],'source_category':r['Category'],'source_severity':r['Severity'],
            'declared_group_id':r['Complaint_Group_ID'],'expanded_family':family[r['ID']],
            'source_partition':'train' if r['ID'] in train else 'test' if r['ID'] in test else 'workbook_only',
            'family_audit_disposition':member_status[r['ID']],'selected_representative':r['ID'] in PROPOSALS and family[r['ID']] not in blocked})
    # Cross-public-source comparison is protection, not training concatenation.
    ihec_path=WORKSPACE/'.tmp/priority-model-v2/ihec-public-audit/review/proposed-candidates.review-only.jsonl'
    ihec=core.read_records(ihec_path)
    comparison_rows=[{'example_id':'IHEC:'+r['source_id'],'concern_text':r['concern_text_original'],'role':'IHEC'} for r in ihec]+[
        {'example_id':'USC:'+r['source_id'],'concern_text':r['concern_text_original'],'role':'USC'} for r in candidates]
    g,pairs,_=data.related_groups(comparison_rows,.85)
    cross_groups=[{r['role'] for r in group} for group in g if len({r['role'] for r in group})>1]
    cross_concepts=[]
    for c in candidates:
        sig=screen_signature(c['concern_text_original'],ihec_screen.signature)
        matches=[r['source_id'] for r in ihec if sig&screen_signature(r['concern_text_original'],ihec_screen.signature)]
        if matches:cross_concepts.append({'university_source_id':c['source_id'],'IHEC_public_ids':matches,
            'qualification':'Broad topic/state overlap; human bilingual semantic review required, not proof of duplication.'})
    # Recommendations preserve existing IHEC artifact byte-for-byte; no chosen
    # final50, model vocabulary, split or training manifest is generated.
    combined={'review_records_available':len(candidates)+len(ihec),
        'source_counts':{'IHEC':len(ihec),'university_complaints':len(candidates)},
        'proposed_classes':dict(Counter([r['proposed_priority'] for r in candidates]+[r['final_audit_proposal'] for r in ihec])),
        'recommended_university_record_ids':[r['source_id'] for r in candidates],
        'IHEC_completion_and_assessment_blocker_priorities':[r['source_id'] for r in ihec if r['final_audit_proposal']=='High'],
        'cross_source_exact_normalized_0_85_groups':len(cross_groups),
        'broad_cross_language_topic_overlaps':cross_concepts,
        'maximum_combined_after_review':50,
        'composition_recommendation':'Prioritize the16 English descriptions for direct project/quiz/instruction/participation coverage, then up to34 reviewed IHEC records emphasizing completion blockers, recoverable academic administration and routine Low. Final choices depend on human labels and semantic grouping; no forced quotas.',
        'no_added_failed_exam_or_progression_evidence_claim':True,
        'accepted_training_records':0,'human_review_required':True,
        'future_final_cohort_screen_pending':True,'training_runs_created':False}
    write(out/'combined-candidate-recommendation.json',combined)
    write(out/'leakage-screening.json',{'protected_roles':roles,'public_source_family_rows_screened':len(public),
        'protected_source_hashes':hashes,'blocked_families':{k:sorted(v) for k,v in blocked.items()},
        'thresholds':{'general_char5gram':.85,'DEV60_char5gram':.5},
        'cross_language_topic_flags':concept_alerts,'semantic_origin_gate_passed':False,
        'protected_text_or_case_IDs_exported':False,'model_scoring_performed':False})
    summary={'suitability':'PARTIAL','csv_records':332,'workbook_records':396,
        'declared_groups_csv':186,'declared_groups_workbook':219,'initial_expanded_families':len(set(initial.values())),
        'reviewed_expanded_families':len(buckets),'additional_manual_public_family_merges':len(MANUAL_MERGES),
        'usable_review_candidates':len(candidates),'proposed_classes':dict(Counter(r['proposed_priority'] for r in candidates)),
        'candidate_family_count':len(selected),'candidate_source_categories':dict(Counter(r['source_category'] for r in candidates)),
        'family_dispositions':dict(Counter(d['audit_disposition'] for d in dispositions)),
        'xlsx_row_family_dispositions':dict(Counter(member_status.values())),
        'csv_row_family_dispositions':dict(Counter(member_status[i] for i in train|test)),
        'selected_representatives_csv_train_only':True,'selected_representatives_test_family_disjoint':True,
        'protected_lexically_blocked_families':len(blocked),'protected_topic_alerts':len(concept_alerts),
        'combined_review_pool':combined['review_records_available'],'combined_classes':combined['proposed_classes'],
        'recommended_combined_maximum':50,'human_approved_records':0,'training_or_model_scoring':False}
    write(out/'review-summary.json',summary)
    for name,digest in hashes.items():assert core.sha_file(WORKSPACE/name)==digest
    for name,digest in core.json_read(ROOT/'structural/preservation-before.json').items():assert core.sha_file(WORKSPACE/name)==digest,name
    print(json.dumps(summary,indent=2))


if __name__=='__main__':main()
