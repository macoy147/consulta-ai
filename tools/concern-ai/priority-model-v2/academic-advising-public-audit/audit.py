"""Zenodo advising source/family/text-label audit only; no models or databases."""
from collections import Counter,defaultdict
import csv
import hashlib
import json
from pathlib import Path
import re
import sys
import unicodedata

sys.stdout.reconfigure(encoding='utf-8')
HERE=Path(__file__).resolve().parent;WORKSPACE=HERE.parents[3]
ROOT=WORKSPACE/'.tmp/priority-model-v2/academic-advising-public-audit'
sys.path.insert(0,str(HERE.parent/'ft-1'))
import core
import data


def load(path):
    with path.open(encoding='utf-8-sig',newline='') as f:return list(csv.DictReader(f,strict=True))


def write(path,obj):core.write_json(path,obj,exclusive=True)


def normalized(text):return ' '.join(unicodedata.normalize('NFKC',text).casefold().split())


def stripped(text):
    t=normalized(text)
    t=re.sub(r'^(?:permisi kaprodi, saya mau tanya:|pak/bu kaprodi,|kaprodi,|pak,|bu,|permisi,)\s*','',t)
    # Retain negation, conditional words, numerals, grade values and deadlines.
    return t


MODERATE={
 '0006':'Actual late registration after a system error, without stated progression denial or major cutoff consequence.',
 '0007':'Actual omitted registration approval step; recovery procedure requested and no severe consequence stated.',
 '0008':'Already-submitted course plan remains unapproved, without explicit severe consequence.',
 '0018':'Current timetable collision is stated, without denial of a major assessment or progression.',
 '0076':'Current collision between two course timetables; no severe accumulated consequence is explicit.',
 '0078':'Class change is requested because of an existing timetable collision; no severe consequence stated.',
 '0079':'The chosen class conflicts with another compulsory course; no explicit inability to progress is established.',
 '0081':'The current class is full and an alternative is being sought; no explicit completion risk.',
 '0086':'Ongoing old-cohort/new-curriculum timetable clashes, without substantial accumulated loss stated.',
 '0091':'An already-submitted course plan has an actual timetable clash and revision is requested.',
 '0101':'An adviser is currently difficult to contact for course-plan approval; no consequential cutoff is stated.',
 '0136':'Current laboratory/work timetable collision, with alternatives requested and no major consequence stated.',
 '0281':'A grade remains missing beyond the input date, without explicit graduation/progression consequence.'}

NEEDS={
 '0025':'Conditional missed-registration deadline/manual-registration question does not establish an actual current consequential blocker.',
 '0115':'Conditional approval-through-deadline question leaves actual occurrence and academic consequence uncertain.',
 '0126':'A not-yet-passed laboratory and a question about progression are stated; recovery/actual prohibition is not clear enough for Moderate versus High.',
 '0195':'Conditional hard-to-contact thesis supervisor question does not establish actual blocked defense, recurrence despite help or severity.',
 '0259':'Conditional several-semester inactivity/dropout-status question needs occurrence/status clarification.',
 '0261':'Conditional academic-warning/low-GPA question does not establish an actual issued warning or failing-risk state.'}

COARSE_FAMILIES=[
 {'base_ids':['0001','0002','0003','0004','0005'],'reason':'Parameterized maximum-credit-load policy question; changing the hypothetical student condition does not create an observed impact event.'},
 {'base_ids':['0026','0027','0028','0029','0030'],'reason':'Parameterized prerequisite-policy query for different course names.'},
 {'base_ids':['0051','0052','0053','0054','0055'],'reason':'Same required-course-list query with only semester slot changed.'},
 {'base_ids':['0056','0057','0058','0059','0060'],'reason':'Same elective-course recommendation query with semester slot changed.'},
 {'base_ids':['0063','0064','0065','0072','0073'],'reason':'Course-selection recommendation template with specialization/interest slot changed.'},
 {'base_ids':['0018','0076','0078','0079','0086','0091'],'reason':'Coarse current course-timetable-collision family across resolution/procedure phrasings; use only one unchanged representative.'},
 {'base_ids':['0008','0101'],'reason':'Coarse current adviser-approval/course-plan delay family; no multiple independent student-event claim.'}]


def anchor_proposal(row):
    if row['file']=='dataset_intent.csv':
        b=row['base_id']
        if b in MODERATE:return 'Moderate',MODERATE[b]
        if b in NEEDS:return 'Needs Review',NEEDS[b]
        return 'Low','Record-level reading: routine policy/procedure/planning or conditional information request; no explicit actual current substantial academic loss. Intent name is not a priority label.'
    n=row['source_row']-1
    if row['file']=='dataset_near_ood.csv':
        if n==8:return 'Moderate','An actual converted grade is missing from the transcript; no severe consequence is stated.'
        if n==33:return 'Needs Review','Scholarship cancellation and GPA decline are phrased as an uncertain question; current academic/participation consequence is unclear.'
        if n==58:return 'Needs Review','An actual disputed cheating accusation is stated, but penalty, progression consequence and time sensitivity are unknown.'
        return 'Low','Actual text is a routine academic-advising/opportunity/procedure question or policy hypothetical, without explicit current academic harm.'
    if n in (41,42,43):return 'Needs Review','Ambiguous request for help/information lacks an identifiable academic issue or impact.'
    if n in (44,45,46,47,52):return 'Low','Routine academic/campus-entry/opportunity planning question; no current academic impact stated.'
    return 'Exclude','Actual text concerns general weather/health/entertainment/technology/navigation/services/greeting/noise rather than a required academic-priority concern.'


def main():
    out=ROOT/'audit'
    if out.exists():raise RuntimeError('Audit artifacts already exist; preserve them.')
    sources=core.json_read(ROOT/'download-manifest.json')
    for item in sources['files']:
        p=ROOT/item['path'];assert core.sha_file(p)==item['sha256']
        assert hashlib.md5(p.read_bytes()).hexdigest()==item['md5']
    prior=WORKSPACE/'.tmp/priority-model-v2/student-complaints-public-audit'
    old=core.json_read(prior/'completion-manifest.json')
    before=core.json_read(prior/'structural/preservation-before.json')
    before[str((prior/'completion-manifest.json').relative_to(WORKSPACE))]=core.sha_file(prior/'completion-manifest.json')
    for name,digest in old['files'].items():before[str((prior/name).relative_to(WORKSPACE))]=digest
    for name,digest in old['source_hashes'].items():before[str((HERE.parent/'student-complaints-public-audit'/name).relative_to(WORKSPACE))]=digest
    for name,digest in before.items():assert core.sha_file(WORKSPACE/name)==digest,name
    out.mkdir();write(out/'preservation-before.json',before)
    rows=[];files={}
    for filename in ('dataset_intent.csv','dataset_near_ood.csv','dataset_ood.csv'):
        current=load(ROOT/'source'/filename);files[filename]={'rows':len(current),'fields':list(current[0])}
        for i,r in enumerate(current,2):rows.append({**r,'file':filename,'source_row':i,
            'audit_id':r.get('id',filename+':'+str(i))})
    assert len(rows)==1080 and all(r['text'].strip() for r in rows)
    assert len({r['audit_id'] for r in rows})==1080
    intent=[r for r in rows if r['file']=='dataset_intent.csv']
    assert len(intent)==900 and {r['source'] for r in intent}=={'synthetic_kaprodi_ti'}
    assert Counter(r['variant'] for r in intent)==Counter({'base':300,'paraphrase_1':300,'paraphrase_2':300})
    group=data.Groups(len(rows));maps=[{} for _ in range(3)]
    for i,r in enumerate(rows):
        vals=[normalized(r['text']),stripped(r['text']),('declared:'+r['base_id']) if r['file']=='dataset_intent.csv' else 'singleton:'+r['audit_id']]
        for value,seen in zip(vals,maps):
            if value in seen:group.join(i,seen[value])
            else:seen[value]=i
    near_records=[{'example_id':r['audit_id'],'concern_text':stripped(r['text'])} for r in rows]
    related,pairs,_=data.related_groups(near_records,.85);index={r['audit_id']:i for i,r in enumerate(rows)}
    for g in related:
        for r in g[1:]:group.join(index[g[0]['example_id']],index[r['example_id']])
    # Same actual timetable-collision scenario worded as a special-policy query
    # and a take-both-courses query, not merely a shared registration intent.
    group.join(index['0018-0'],index['0076-0'])
    for item in COARSE_FAMILIES:
        first=item['base_ids'][0]+'-0'
        for b in item['base_ids'][1:]:group.join(index[first],index[b+'-0'])
    family={r['audit_id']:'AA-F'+str(group.find(i)).zfill(4) for i,r in enumerate(rows)}
    buckets=defaultdict(list)
    for r in rows:buckets[family[r['audit_id']]].append(r)
    anchors=[r for r in rows if r['file']!='dataset_intent.csv' or r['variant']=='base']
    proposals={r['audit_id']:anchor_proposal(r) for r in anchors}
    decisions=[];candidate_records=[]
    for f,rs in sorted(buckets.items()):
        members=[r for r in rs if r['audit_id'] in proposals]
        assert members
        labels={proposals[r['audit_id']][0] for r in members}
        if len(labels)>1 and not labels<={'Exclude','Needs Review'}:
            label='Needs Review';reason='Grouped source anchors have different proposed dispositions; no label chosen silently.'
        elif 'Needs Review' in labels:label='Needs Review';reason='At least one source anchor needs occurrence/severity/context clarification.'
        else:label=next(iter(labels));reason='Conservative family shares the same text-based proposed disposition.'
        rep=min(members,key=lambda r:(r['file']!='dataset_intent.csv',r['source_row']))
        d={'family_id':f,'proposed_priority':label,'representative_id':rep['audit_id'],
            'member_count':len(rs),'source_anchors':len(members),'reason':reason,
            'source_anchor_proposals':[{'id':r['audit_id'],'label':proposals[r['audit_id']][0],
                                       'rationale':proposals[r['audit_id']][1]} for r in members],
            'human_verified':False}
        decisions.append(d)
        if label in ('Moderate','High'):
            candidate_records.append({**d,'concern_text_original':rep['text'],'text_sha256':core.text_sha(rep['text']),
                'source_file':rep['file'],'source_row':rep['source_row'],'source_doi':'10.5281/zenodo.23657403',
                'source_provenance':'explicitly synthetic' if rep['file']=='dataset_intent.csv' else 'not individually documented',
                'source_language':'Indonesian','annotation_origin':'AI-assisted text-based audit proposal; not human ground truth',
                'recommended_for_current_FT5_pool':False,'human_priority':'','reviewer_id':'',
                'semantic_origin_review_required':True})
    write(out/'family-membership.public.json',family);write(out/'family-decisions.public.json',decisions)
    write(out/'near-pairs.public.json',pairs)
    write(out/'coarse-template-families.public.json',COARSE_FAMILIES)
    core.write_jsonl(out/'moderate-auxiliary.review-only.jsonl',candidate_records)
    anchorcounts=Counter(v[0] for v in proposals.values());familycounts=Counter(d['proposed_priority'] for d in decisions)
    with (out/'source-anchor-proposals.csv').open('x',encoding='utf-8',newline='') as stream:
        w=csv.DictWriter(stream,fieldnames=['source_id','source_file','source_row','family_id','proposed_priority','rationale','human_verified']);w.writeheader()
        for r in anchors:
            label,reason=proposals[r['audit_id']]
            w.writerow({'source_id':r['audit_id'],'source_file':r['file'],'source_row':r['source_row'],
                'family_id':family[r['audit_id']],'proposed_priority':label,'rationale':reason,'human_verified':False})
    def duplicate(key):
        counts=Counter(key(r) for r in rows)
        return {'unique':len(counts),'groups':sum(n>1 for n in counts.values()),
            'rows_in_duplicate_groups':sum(n for n in counts.values() if n>1),'extra_copies':sum(n-1 for n in counts.values())}
    summary={'surface_records':1080,'files':files,'all_nonblank':True,
        'duplicates':{'exact':duplicate(lambda r:r['text']),'normalized':duplicate(lambda r:normalized(r['text'])),
                      'greeting_stripped':duplicate(lambda r:stripped(r['text']))},
        'declared_in_domain_base_questions':300,'declared_paraphrase_records':600,
        'unpaired_near_far_ood_records':180,'canonical_source_anchors':len(anchors),
        'verified_near_pair_edges_after_greeting_removal':len(pairs),'conservative_families':len(buckets),
        'anchor_proposals':dict(anchorcounts),'family_proposals':dict(familycounts),
        'auxiliary_current_problem_families':len(candidate_records),'proposed_High_families':familycounts.get('High',0),
        'recommended_new_FT5_families':0,'source_has_priority_labels':False,
        'in_domain_provenance':dict(Counter(r['source'] for r in intent)),
        'in_domain_language':dict(Counter(r['lang'] for r in intent)),
        'in_domain_created_at':dict(Counter(r['created_at'] for r in intent)),
        'high_value_candidate_families':{k:0 for k in ('repeated_assessment_failure','multiple_missing_major_requirements',
            'academic_probation_failure_risk','progression_blockage','graduation_clearance_blockage','thesis_capstone_blockage',
            'unresolved_after_previous_help','urgent_mandatory_academic_blocker')},
        'high_value_qualification':'Zero explicit, distinct High candidates. Conditional policy questions/ambiguous cases are not counted as actual High events.',
        'suitability_for_requested_High_boundary_goal':'NO','real_student_message_count_established':0,
        'privacy_deidentification_procedure':'Not documented; synthetic tag is not a privacy audit.',
        'source_record_version_API':sources['version'],'source_record_version_web':'v1 (first-version index0; parent23657402)',
        'protected_hashes_preserved':len(before),'model_loaded_or_scored':False}
    assert familycounts.get('High',0)==0
    write(out/'summary.json',summary)
    for name,digest in before.items():assert core.sha_file(WORKSPACE/name)==digest,name
    print(json.dumps(summary,indent=2))


if __name__=='__main__':main()
