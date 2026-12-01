"""AI-assisted public-text proposals and protected leakage screening only.

No human labels are asserted, no training package is registered, and no model runs.
"""
from collections import Counter, defaultdict
import ast
import json
from pathlib import Path
import re
import sys

from audit import ROOT, HERE, WORKSPACE, write, public_rows
import core
import data

# Purposive, source-text-only proposals. Source Priority_Label is never an input.
# One representative per named concern scenario; these are conservative review
# family proxies, not claims about the source generator's undocumented lineage.
PROPOSALS = [
 ('1624','Low','graduation_information','Routine application-deadline inquiry; no actual missed requirement.'),
 ('1087','Low','prerequisite_information','Requests prerequisite clarification without an actual academic problem.'),
 ('3181','Low','exam_policy_information','Exam guidance inquiry with no stated academic impact.'),
 ('5286','Low','internship_policy_information','Internship-credit policy inquiry, without current blockage.'),
 ('6634','Low','optional_seminars','Optional academic enrichment information.'),
 ('5196','Low','future_course_auditing','Plans to audit a future course; no current academic consequence.'),
 ('2978','Moderate','current_learning_difficulty','Current subject difficulty; asks for tutoring, with no accumulated failures stated.'),
 ('6742','Moderate','project_difficulty_extension','Current project comprehension difficulty with extension/help sought; no explicit completion failure.'),
 ('5272','Moderate','single_missed_assessment_recovery','One missed midterm with documentation and a rescheduling request; no accumulated failure stated.'),
 ('527','Moderate','grade_calculation_dispute','Current suspected calculation error requiring attention; no progression/completion risk stated.'),
 ('6070','Moderate','syllabus_access_problem','Broken course syllabus link; recoverable academic access problem.'),
 ('3089','Moderate','course_full_override','Required course full and override sought; no explicit severe progression consequence.'),
 ('2828','Moderate','grade_posting_delay','One missing midterm grade after three weeks; no accumulated/progression consequence stated.'),
 ('4134','Moderate','missing_transcript_course','Actual missing course record ahead of registration; no denial or final progression deadline stated.'),
 ('7173','Moderate','submission_receipt_missing','Current missing assignment confirmation; loss/failed submission not established.'),
 ('2659','Moderate','intermittent_registration_slowness','Actual intermittent registration problem; no severe denial or imminent mandatory deadline.'),
 ('1928','Moderate','single_quiz_grade_missing','One quiz grade missing from display; no repeated failure/completion risk stated.'),
 ('5486','Moderate','prerequisite_record_error','Incorrect prerequisite check impedes registration; no terminal progression risk stated.'),
 ('1610','High','major_transfer_credit_progression','Thirty missing transfer credits with an explicit extra-year consequence.'),
 ('6118','High','mandatory_course_progression_block','Locked registration for mandatory prerequisite explicitly threatens on-time graduation.'),
 ('1808','High','imminent_exam_digital_access','Cannot enter LMS with final exam starting in ten minutes.'),
 ('3208','High','exam_identity_entry_block','Digital identity failure explicitly prevents entry to a proctored final exam.'),
 ('5698','High','unresolved_imminent_exam_clash','Unresolved exam conflict with assessment tomorrow.'),
 ('91','High','missed_final_grade_finalization','Institutional room error caused missed final; retake needed before grades finalize.'),
 ('4907','High','major_dissertation_upload_block','Dissertation submission denied after multiple browser attempts, deadline in two hours.'),
 ('6290','High','only_dissertation_copy_lost','Only dissertation copy lost with stolen laptop, submission tomorrow.'),
 ('2118','High','defense_research_access_block','Revoked research access prevents presentation at thesis defense tomorrow.'),
 ('7336','High','clinical_placement_portal_block','Locked clinical-placement portal with selection closing in thirty minutes; confirm mandatory scope in human review.'),
 ('1364','High','missing_final_proctor_failure_risk','No proctor and locked final-exam portal; explicit course-failure risk.'),
 ('5472','High','tuition_error_degree_progression','Payment failure blocks final required course, four-hour cutoff and explicit inability to graduate.'),
 ('3310','High','clinical_placement_record_block','Required health record inaccessible with placement-document deadline today; confirm mandatory scope in review.'),
]
REVIEW_IDS = {
 '6119':'Competitive internship document request; required academic participation not established.',
 '4843':'Advisor never available; actual academic/progression impact is unspecified.',
 '8659':'Thesis printing problem with emphatic language but no substantive deadline/consequence.',
 '1502':'Missing grade plus strong emotional wording does not establish severe academic impact.',
 '50':'Missed graduation application deadline; recovery and actual completion impact unspecified.',
 '3946':'Immediate calculator request; mandatory access and alternative availability unspecified.',
}


def screening_functions():
    scope = {'core': core, 're': re}
    tree = ast.parse((HERE.parent/'ihec-public-audit/prepare_review.py').read_text(encoding='utf-8'))
    nodes = [n for n in tree.body if (isinstance(n, ast.Assign) and any(isinstance(t, ast.Name) and t.id=='CONCEPTS' for t in n.targets)) or (isinstance(n, ast.FunctionDef) and n.name=='signature')]
    exec(compile(ast.Module(body=nodes, type_ignores=[]), 'trusted_ihec_screen', 'exec'), scope)
    tree = ast.parse((HERE.parent/'student-complaints-public-audit/review_and_screen.py').read_text(encoding='utf-8'))
    nodes = [n for n in tree.body if isinstance(n, ast.FunctionDef) and n.name=='screen_signature']
    exec(compile(ast.Module(body=nodes, type_ignores=[]), 'trusted_student_screen', 'exec'), scope)
    return scope


def main():
    out = ROOT/'review'
    if out.exists():
        raise RuntimeError('Preserve completed review/screening evidence.')
    rows, _ = public_rows()
    by_id = {r['example_id']:r for r in rows}
    membership = core.json_read(ROOT/'structural/family-membership.public.json')
    initial = []
    for identity, label, scenario, rationale in PROPOSALS:
        row = by_id[identity]
        assert row['source_split']=='train'
        initial.append({**row, 'proposed_priority':label, 'scenario_family_proxy':scenario,
                        'lexical_family':membership[identity], 'rationale':rationale,
                        'source_dataset':'liamyyc/university-student-support-ticket-dataset',
                        'source_version':1, 'text_sha256':core.text_sha(row['concern_text']),
                        'use':'PUBLIC_TRAINING_REVIEW_ONLY', 'human_verified':False,
                        'human_priority':'', 'rubric_version':'v2.1',
                        'provenance':'Source explicitly discloses GPT/Gemini-generated fictional text and non-human labels.'})
    assert len({r['scenario_family_proxy'] for r in initial})==len(initial)
    assert len({r['lexical_family'] for r in initial})==len(initial)
    prior = core.json_read(WORKSPACE/'.tmp/priority-model-v2/student-complaints-public-audit/review/leakage-screening.json')
    protected, roles = [], {}
    for name, digest in prior['protected_source_hashes'].items():
        path = WORKSPACE/name
        assert core.sha_file(path)==digest, name
        role=path.name.rsplit('.',1)[0]
        if path.name=='development.frozen.jsonl':role='DEV60'
        elif path.name=='synthetic.accepted.jsonl':role='REV90'
        elif path.name=='augmentation.accepted.jsonl':role='FT3_270'
        elif 'rubric-proposed' in path.name:role='FT2_public79'
        rs=core.read_records(path);roles[role]=len(rs)
        protected.extend({'example_id':role+':'+str(i), 'concern_text':core.input_text(r), 'role':role} for i,r in enumerate(rs))
    # Full public corpus screening also protects all observed lexical family members.
    public = [{**r,'example_id':'KAG:'+r['example_id']} for r in rows]
    groups, _, _ = data.related_groups(public+protected,.85)
    blocked = defaultdict(set)
    for group in groups:
        pub=[r for r in group if r['role']=='Kaggle_public']
        protected_roles={r['role'] for r in group if r['role']!='Kaggle_public'}
        for row in pub:
            if protected_roles:blocked[membership[row['example_id'][4:]]].update(protected_roles)
    dev=[data.grams(r['concern_text']) for r in protected if r['role']=='DEV60']
    for row in rows:
        if any(data.jaccard(data.grams(row['concern_text']),g)>=.5 for g in dev):
            blocked[membership[row['example_id']]].add('DEV60_extra_0.50')
    scope=screening_functions()
    protected_signatures=defaultdict(set)
    for row in protected:
        for signature in scope['screen_signature'](row['concern_text'],scope['signature']):
            protected_signatures[signature].add(row['role'])
    alerts=[]
    candidates=[]
    exclusions=[]
    for row in initial:
        matches=scope['screen_signature'](row['concern_text'],scope['signature']) & set(protected_signatures)
        row['semantic_topic_state_alerts']=sorted(matches)
        row['semantic_origin_review_status']='PENDING_RESEARCH_TEAM_REVIEW'
        if matches:
            alerts.append({'example_id':row['example_id'],'signatures':sorted(matches),
                           'protected_roles':sorted(set().union(*(protected_signatures[s] for s in matches))),
                           'meaning':'Broad topic/state overlap only; not proof of duplicate or generation lineage.'})
        if row['lexical_family'] in blocked:
            exclusions.append({'example_id':row['example_id'],'reasons':sorted(blocked[row['lexical_family']]),
                               'proposed_priority':row['proposed_priority']})
        else:
            candidates.append(row)
    # Explicitly separate obvious unrelated housing/service texts from records
    # not individually reviewed. A source department never determines priority.
    academic=re.compile(r'exam|assess|quiz|assign|course|class|academ|lecture|project|thes[ie]s|dissert|capstone|graduat|degree|enroll|registr|credit|transcript|grade|syllabus|intern|placement|stud(?:y|ies|ying)',re.I)
    selected={r['example_id'] for r in candidates}
    statuses=[]
    for row in rows:
        if row['example_id'] in selected:
            decision=next(r['proposed_priority'] for r in candidates if r['example_id']==row['example_id'])
            basis='Individually read public concern; AI-assisted proposal only.'
        elif row['example_id'] in REVIEW_IDS:
            decision='Needs Review';basis=REVIEW_IDS[row['example_id']]
        elif not academic.search(row['concern_text']):
            decision='Exclude';basis='Conservative domain screen: no explicit academic work/participation context; no priority assigned.'
        else:
            decision='Needs Review';basis='Not individually adjudicated for the proposed pool, or lexical-screen exclusion; no usable label inferred.'
        statuses.append({'example_id':row['example_id'],'disposition':decision,'basis':basis})
    # Cross-pool checks concern only public texts. No protected text is exported.
    prior_public=[]
    for dirname in ['ihec-public-audit','student-complaints-public-audit']:
        prior_public.extend(core.read_records(WORKSPACE/f'.tmp/priority-model-v2/{dirname}/review/proposed-candidates.review-only.jsonl'))
    cross=[]
    for row in candidates:
        for other in prior_public:
            score=data.jaccard(data.grams(row['concern_text']),data.grams(other.get('concern_text_original',other.get('concern_text',''))))
            if score>=.85:cross.append({'example_id':row['example_id'],'other_public_id':other.get('source_id',other.get('example_id')),'jaccard':score})
    core.write_jsonl(out/'proposed-candidates.review-only.jsonl',candidates)
    core.write_jsonl(out/'all-record-dispositions.public.jsonl',statuses)
    write(out/'lexical-exclusions.public.json',exclusions)
    write(out/'semantic-topic-alerts.public.json',alerts)
    write(out/'source-only-proposals.public.json',initial)
    summary={'source_rows':len(rows),'initial_proposals':dict(Counter(r['proposed_priority'] for r in initial)),
             'initial_scenario_family_proxies':len(initial), 'proposed_after_lexical_screen':dict(Counter(r['proposed_priority'] for r in candidates)),
             'proposed_count':len(candidates),'proposed_scenario_family_proxies':len(candidates),
             'lexical_excluded_proposals':exclusions,'whole_source_dispositions':dict(Counter(r['disposition'] for r in statuses)),
             'candidate_semantic_alerts':len(alerts),'protected_cohort_counts':roles,
             'protected_source_hashes':prior['protected_source_hashes'],
             'full_source_blocked_lexical_families':len(blocked),
             'prior_public_88_lexical_crossmatches':cross,
             'future_final_status':'No registered cohort located in the existing workflow; not screened, registration must refuse until supplied/checked.',
             'human_approved':0,'accepted_training_records':0,
             'claim':'Screen-negative is not proof of semantic independence. All proposals require human label, scenario-family, source-origin and privacy review.'}
    write(out/'summary.json',summary)
    print(json.dumps(summary,indent=2),flush=True)


if __name__=='__main__':
    main()
