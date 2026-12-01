"""Finalize public suitability and combined recommendation; no model inference."""
from collections import Counter
import csv
import json
from pathlib import Path
import re
import sys

sys.stdout.reconfigure(encoding='utf-8')
HERE=Path(__file__).resolve().parent;WORKSPACE=HERE.parents[3]
ROOT=WORKSPACE/'.tmp/priority-model-v2/student-complaints-public-audit'
sys.path.insert(0,str(HERE.parent/'ft-1'))
import core
from audit import load,write,xlsx_rows


def main():
    if (ROOT/'completion-manifest.json').exists():raise RuntimeError('Audit already finalized.')
    a=core.json_read(ROOT/'structural/audit.json');v=core.json_read(ROOT/'review/review-summary.json')
    combined=core.json_read(ROOT/'review/combined-candidate-recommendation.json')
    screen=core.json_read(ROOT/'review/leakage-screening.json');download=core.json_read(ROOT/'download-manifest.json')
    family=core.json_read(ROOT/'review/family-membership.reviewed.public.json')
    candidates=core.read_records(ROOT/'review/proposed-candidates.review-only.jsonl')
    workbook=xlsx_rows(ROOT/'source/university_students_complaints.xlsx');by_id={r['ID']:r for r in workbook}
    csv_rows=load(ROOT/'source/train.csv')+load(ROOT/'source/test.csv')
    train=load(ROOT/'source/train.csv');test=load(ROOT/'source/test.csv')
    tg={family[r['ID']] for r in train};eg={family[r['ID']] for r in test}
    expanded_overlap={'shared_families':len(tg&eg),'native_test_rows_sharing_train_family':sum(family[r['ID']] in tg for r in test)}
    assert expanded_overlap=={'shared_families':9,'native_test_rows_sharing_train_family':18}
    assert len(candidates)==len({r['source_family'] for r in candidates})==16
    assert Counter(r['proposed_priority'] for r in candidates)==Counter({'Low':2,'Moderate':12,'High':2})
    for r in candidates:
        assert r['concern_text_original']==by_id[r['source_id']]['Complaint_Description']
        assert core.text_sha(r['concern_text_original'])==r['text_sha256']
        assert r['source_family'] not in eg and r['source_id'] in {r['ID'] for r in train}
        assert r['human_verified'] is False and r['human_priority']==''
    topics={
        'exams_quizzes':r'\b(?:exam\w*|quiz\w*|midterm|semester finals?)\b',
        'assignments_projects':r'\b(?:assignments?|projects?)\b',
        'attendance_instruction':r'\b(?:attend\w*|classes|class|lectures?|instruction)\b',
        'thesis_capstone':r'\b(?:thesis|capstone|dissertation)\b',
        'graduation_completion':r'\b(?:graduat\w*|degree completion|course completion|progression)\b',
        'enrollment_registration':r'\b(?:enroll\w*|registr\w*)\b',
        'clearance':r'\bclearance\b',
        'explicit_failed_assessment_wording':r'\b(?:failed|failing|fail)\b.{0,35}\b(?:exam|quiz|assessment|course|subject|semester)\b',
        'explicit_missed_assignment_wording':r'\b(?:missed|missing|overdue|incomplete)\b.{0,30}\b(?:assignment|project|requirement)\b'}
    topic_counts={k:{'csv_rows':sum(bool(re.search(p,r['Complaint_Description'],re.I)) for r in csv_rows),
                     'xlsx_rows':sum(bool(re.search(p,r['Complaint_Description'],re.I)) for r in workbook)} for k,p in topics.items()}
    inventory=[]
    for item in download['files']:
        path=ROOT/item['path'];assert core.sha_file(path)==item['sha256']
        inventory.append({**item,'complaint_rows':len(load(path)) if path.suffix=='.csv' else 396 if path.suffix=='.xlsx' else None})
    write(ROOT/'source-inventory.json',inventory)
    with (ROOT/'source-inventory.csv').open('x',encoding='utf-8',newline='') as f:
        w=csv.DictWriter(f,fieldnames=['path','bytes','sha256','complaint_rows','url']);w.writeheader();w.writerows(inventory)
    ihec_path=WORKSPACE/'.tmp/priority-model-v2/ihec-public-audit/review/proposed-candidates.review-only.jsonl'
    ihec=core.read_records(ihec_path)
    with (ROOT/'review/combined-review-index.csv').open('x',encoding='utf-8',newline='') as f:
        cols=['source_dataset','source_id','source_family','proposed_priority','human_verified','training_accepted']
        w=csv.DictWriter(f,fieldnames=cols);w.writeheader()
        for r in candidates:w.writerow({k:r[k] for k in cols if k in r}|{'training_accepted':False})
        for r in ihec:w.writerow({'source_dataset':'YogaSWD/indonesian-campus-complaints','source_id':r['source_id'],
            'source_family':r['family_id'],'proposed_priority':r['final_audit_proposal'],'human_verified':False,'training_accepted':False})
    assert len(ihec)+len(candidates)==88 and combined['maximum_combined_after_review']==50
    before=core.json_read(ROOT/'structural/preservation-before.json')
    for name,digest in before.items():assert core.sha_file(WORKSPACE/name)==digest,name
    for name,digest in screen['protected_source_hashes'].items():assert core.sha_file(WORKSPACE/name)==digest,name
    write(ROOT/'verification-summary.json',{'final_native_family_overlap':expanded_overlap,
        'topic_wording_counts':topic_counts,'candidate_text_hashes_and_parent_families_verified':16,
        'combined_review_records':88,'no_accepted_training_records':True,'historical_hashes_preserved':len(before)})
    url='https://huggingface.co/datasets/alaminxpro/university-students-complaints'
    lines=['# University Students Complaints suitability and combined-public-pool audit','',
        'Audit date: November 11, 2026 (Asia/Manila). **Suitability: PARTIAL.** The useful contribution is a small English academic-participation/teaching/quiz/project review pool. No FT-5 training, model scoring, new synthetic examples or application integration occurred.','',
        '**16 proposed candidates: Low2 / Moderate12 / High2, in16 grouped families. Human-approved and training-ready records:0.** The two High proposals describe substantial recurring disruption to instruction/academic activities; they are not evidence of repeated failed major assessments or blocked graduation/progression. All proposed labels require research-team review.','',
        '## 1. Pinned source, license, rows and hashes','',
        f'Author release: [alaminxpro/university-students-complaints]({url}), revision `{download["revision"]}`, API last-modified `{download["last_modified"]}`. Author/citation: Md. Al Amin (2026), University Students Complaints Dataset, author Hugging Face repository, CC BY4.0. The pinned card declares CC BY4.0; retain attribution, source/license link and disclosure of grouping/proposed-label changes. No separate tag/release was established beyond the pinned commit.','',
        'The source describes real-world student complaints and explicitly provides paraphrase groups. Detailed severity anchors, annotator instructions, agreement statistics, paraphrase authorship/augmentation lineage and consent/deidentification evidence sufficient to certify human priority ground truth were not available. The license declaration does not independently certify those facts.','',
        '| Downloaded file | Complaint rows | SHA-256 |','| --- | ---: | --- |']
    for x in inventory:lines.append(f"| `{x['path']}` | {x['complaint_rows'] if x['complaint_rows'] is not None else 'n/a'} | `{x['sha256']}` |")
    lines += ['',
        'CSV release: train273 + test59 =332 unique complaint IDs,186 declared groups. The accompanying Complaints_Clean workbook sheet has396 nonblank complaints,219 declared groups, including64 records absent from both CSVs. All332 CSV rows match workbook Complaint_Description/category/severity/group/department/aspect fields exactly; timestamps/Excel numeric representation are not model inputs.','',
        'The card does not explain the64-row difference. The workbook is not another396 independent records to add to332. Full396-row scope was used for duplicate/family protection, but all16 proposed representatives come from the native training CSV. No workbook-only extra or native-test family was silently accepted for training. Strict CSV/XML parsing passed; no blank descriptions or missing group IDs occurred.','',
        '| Category | CSV rows | Workbook rows |','| --- | ---: | ---: |']
    for k in a['csv_categories']:lines.append(f"| {k} | {a['csv_categories'][k]} | {a['xlsx_categories'][k]} |")
    lines += ['', '| Source Severity | CSV rows | Workbook rows |','| --- | ---: | ---: |']
    for k in a['csv_original_severity']:lines.append(f"| {k} | {a['csv_original_severity'][k]} | {a['xlsx_original_severity'][k]} |")
    lines += ['',
        'English is the source language. Campus/course/software/payment terminology is institution-specific, and the CSV is strongly CSE-dominated according to the card. English text here does not provide Cebuano-English/Taglish accuracy evidence. Gender, student department, semester, timestamp, original Severity and routing/aspect metadata are excluded from proposed model input. Only original Complaint_Description is proposed as input, unchanged. Privacy/coherence review remains required.','',
        '## 2. Duplicate and paraphrase families','',
        '| Scope / definition | Unique texts | Duplicate groups | Rows in duplicate groups | Extra copies |','| --- | ---: | ---: | ---: | ---: |']
    for scope,values in a['duplicates'].items():
        for name,d in values.items():lines.append(f"| {scope} / {name} | {d['unique']} | {d['duplicate_groups']} | {d['rows_in_duplicate_groups']} | {d['extra_copies']} |")
    lines += ['',
        'Grouping unions declared Complaint_Group_ID, exact/normalized text, and public text after removing generic appended request/variation suffixes. Additional character5-gram Jaccard>=0.85 joins use the unchanged lossless prefix implementation. The removal is used only for protection; candidate texts are never rewritten. Some suffixes assert impact, so source-family membership must not imply that a proposed label applies automatically to every variant.','',
        'The initial396-row search yields176 grouped families, including26 components joining different declared group IDs and14 additional near-pair edges after wrapper stripping. One initial expanded family has differing original Severity values; no label was chosen from that conflict.','',
        'Public record-level semantic inspection adds three documented merges: lab-computer complaints42/116 (in/at plus generic suffix), wheelchair availability39/261 (available/in service), and quiz/lecture mismatch74/222 (often/frequently, disadvantage/handicap). This yields **173 conservative wording families across the workbook**. These are grouping proxies, not173 verified independent real-world student events. Further semantic/origin review can reduce the count.','',
        'Native CSV split audit: declared group IDs do not cross train/test, and exact raw/normalized texts do not cross. However wrapper/near grouping finds8 shared families involving15 test rows; the final three manual merges increase this to **9 shared families involving18 of59 native test rows**. Thus ID-level grouping alone is insufficient. This is a file-based overlap observation, not an allegation about any unpublished training study. All16 proposed families avoid the native test after these joins.','',
        'The original XLSX, CSVs and any mirrors must not be concatenated as independent sources. Strongly related variants remain grouped even where a copied suffix makes one version sound more consequential.','',
        '## 3. Rubric mapping and disposition','',
        'Original Low/Medium/High/Urgent labels are preserved as source metadata only. No source label, category, department or aspect label supplies an unstated academic consequence. Proposed targets use actual Complaint_Description under Rubric v2.1: routine/planning/minor without current meaningful impact -> Low; recoverable current academic problem -> Moderate; explicit substantial/repeated/escalating/unresolved academic impact, major requirements or consequential blocker -> High.','',
        'Possible Urgent remains separately reviewable metadata, never a fourth model class. Source Urgent is not copied into it or automatically collapsed into High. A source Urgent result-access complaint is proposed Low because it describes a retrospective one-day delay without ongoing harm; the substantial Wi-Fi academic-disruption case is proposed High based on explicit impact, not its source Urgent label.','',
        '| Grouped-family disposition | Families | CSV member rows | Workbook member rows |','| --- | ---: | ---: | ---: |']
    for k in ('Low','Moderate','High','Needs Review','Exclude'):
        lines.append(f"| {k} | {v['family_dispositions'][k]} | {v['csv_row_family_dispositions'][k]} | {v['xlsx_row_family_dispositions'][k]} |")
    lines += ['',
        'Only one selected representative per eligible family is proposed:2 Low +12 Moderate +2 High =16. The58 member rows of those families are not58 independent candidates and have not all received proposed per-record labels. Family status in all-records.audit.csv denotes review-pool membership, not ground truth for every variant. There are21 Needs Review/deferred families and136 excluded families. The21 include ambiguous text, withheld native-test families and workbook-only candidates pending source-scope confirmation.','',
        'Academic membership alone does not guarantee utility: unqualified-teacher assertions, thesis-supervisor frustration, general research-facility aspirations and other vague concerns lack explicit academic-consequence detail. Technical/administrative/infrastructure records are retained only where the actual description connects the problem to study, attendance, lectures or labs. Finance source333 is a narrow exception because clearance delay explicitly precedes registration; general payment failures, penalties, refunds and deadline wording without academic consequences are excluded/deferred. Safety/harassment and unrelated comfort/service requests remain outside the priority training pool.','',
        '## 4. Exact recommended source records','',
        'All labels below are AI-assisted proposals, not human ground truth. Source descriptions and original labels remain intact in the ignored review-only JSONL.','',
        '| Source ID | Category | Source Severity | Proposed priority | Public-text rationale |','| --- | --- | --- | --- | --- |']
    for c in candidates:lines.append(f"| {c['source_id']} | {c['source_category']} | {c['source_severity']} | {c['proposed_priority']} | {c['rationale']} |")
    lines += ['',
        'Two High proposals require particular human confirmation:36 explicitly describes recurring severe disruption to academic/research/online-learning activities;63 explicitly describes recurrent significantly shortened instruction. Repetition or frustration alone was not treated as High. These are general academic-impact examples, not proof of the student-level assessment-failure/progression construct.','',
        '## 5. Does this fill IHEC academic-failure/progression gaps?','',
        '**No verified new repeated-failed-assessment, multiple-missing-major-requirement or explicit graduation/progression-blocker subset was established.** The improvement-exam policy request does not state a personally failed exam. Quiz difficulty, quiz/lecture mismatch and unequal resources are not evidence of repeated failed major assessments. Thesis-supervisor frustration does not state a blocked milestone. The registration-clearance sentence supports an ordinary-delay Moderate proposal, not invented inability to progress.','',
        'Useful complement: current project-group participation problems, quiz fairness/resource concerns, actual class/lab/study disruption, a planning request and a minor retrospective access issue. This broadens IHEC beyond mostly administrative/access templates, but does not solve its important missing High-boundary coverage.','',
        '| Topic/wording search (overlapping) | CSV rows | Workbook rows |','| --- | ---: | ---: |']
    for k,n in topic_counts.items():lines.append(f"| {k.replace('_',' ')} | {n['csv_rows']} | {n['xlsx_rows']} |")
    lines += ['',
        'These are lexical coverage indicators, not severity annotations. Neither0 keyword matches nor a few mentions establish comprehensive semantic absence/presence; the conclusion also uses record-level reading of the academic and directly relevant service descriptions. No missing counterpart was fabricated.','',
        '## 6. Protected-source and cross-public screening','',
        '| Protected comparison source | Records |','| --- | ---: |']
    for k,n in screen['protected_roles'].items():lines.append(f'| {k} | {n} |')
    lines += ['',
        f"All {screen['public_source_family_rows_screened']} source-family member rows behind the16 proposed representatives were compared, not just their chosen wording. Exact/normalized/transitive character5-gram Jaccard>=0.85 and the extra existing DEV60>=0.50 threshold found0 protected lexical matches/blocked families. All protected inputs were read for leakage screening/hashes only; no model was loaded, no predictions/metrics were computed, and no protected concern text or case IDs were exported.",'',
        'Nine selected records share broad topic/state signatures with protected-domain material. This is a review alert, not proof of derivation or a semantic-clearance certificate. No external translation or embedding model was used. Human semantic/origin review remains mandatory for all candidates, including those with no lexical alert. No protected text generated or rewrote a public example.','',
        f"The72 IHEC proposals and16 new proposals have {combined['cross_source_exact_normalized_0_85_groups']} exact/normalized/0.85 cross-public-source lexical groups. Broad cross-language topic/state overlaps are separately listed for {len(combined['broad_cross_language_topic_overlaps'])} records; they do not prove that independent publications are translations/paraphrases of each other. Bilingual semantic grouping remains a human gate. The IHEC artifacts and labels were not modified.",'',
        'No registered future local final cohort or matching CONSULTA-final file was found in the available workflow/Downloads filename inventory. Its absence is not a passed check. When available, complete leakage-only protection before registration; never score it or transform its text into training examples here. Existing Stanford validation/test and UPenn were read only as screening material.','',
        '## 7. Combined-candidate recommendation','',
        '| Review pool | Low | Moderate | High | Total |','| --- | ---: | ---: | ---: | ---: |',
        '| Existing IHEC proposals | 11 | 53 | 8 | 72 |',
        '| University Students Complaints proposals | 2 | 12 | 2 | 16 |',
        '| Combined review universe | 13 | 65 | 10 | 88 |','',
        '**Recommended maximum combined public training pool:50 after human review and semantic deduplication, one original record per distinct retained family.** This preserves the earlier small-public-pool cap rather than expanding quantities merely because another source is available. Prioritize the16 English source IDs above for complementary academic content, then up to34 reviewed IHEC records emphasizing consequential completion/assessment blockers, recoverable administration/access and routine Low. Review can reject or merge records; no forced quotas or accepted final50 were chosen.','',
        'IHEC High-proposal priorities for review (source IDs, not automatic acceptances): '+', '.join(combined['IHEC_completion_and_assessment_blocker_priorities'])+'. Retain their existing origin/semantic-review warnings and confirm actual consequence versus boilerplate. Remaining IHEC choices should be based on independent scenario diversity and approved text-level labels, not source priority, DEV60 error templates or class quotas.','',
        'The combined-review-index.csv references all88 public proposals without changing either source. It is an audit/reviewer index, not a concatenated accepted training set, split, FT-5 manifest or model-selection dataset. Human-approved/registered training quantity remains0.','',
        '## 8. Preservation, review gate and execution','',
        'Before registration, research-team reviewers must approve each label from the actual source text, confirm current/substantial versus hypothetical/resolved impact, verify English/institutional meaning and privacy, adjudicate paraphrase families/source provenance, resolve overlap alerts and complete any available final-cohort protection. The claimed real-world origin and existing Severity annotation do not replace this work.','',
        f'All {len(before)} historical input/source hashes match the preservation snapshot, including v1/prior experiments, DEV60 and the complete IHEC audit/candidates. All five downloaded-file hashes match. Existing checkpoints, manifests, reports, protocols, local-validation, application/database/configuration, Cardiff sentiment, model_spec and production priority behavior remain unchanged. No MySQL/SQLite connection, model inference, scoring, training, augmentation or final-test access occurred.','',
        'A draft public annotation used source8 for the library-noise rationale; source reconciliation identified source9 as the correct record. The first draft is preserved in review-draft-source-id-correction/, with its hashes and explanation in source-id-correction.json. The final review corrects only that public ID association; no concern was rewritten and no protected text informed the correction. Final16 text/hash/label-rationale associations were checked against source descriptions. Screening was recomputed after correction; no model evaluation was involved.','',
        'New source files only under tools/concern-ai/priority-model-v2/student-complaints-public-audit/: fetch_sources.py, audit.py, review_and_screen.py, report.py and this report. Raw CSV/XLSX/docs, family maps/catalogs/merges, draft/final review records, leakage evidence, combined recommendation/index, source inventory, verification summary and completion manifest are under ignored .tmp/priority-model-v2/student-complaints-public-audit/. No downloaded dataset text/weights were added to source paths.','',
        'Exact principal commands (PowerShell, repository root):','', '```powershell']
    for script in ('fetch_sources.py','audit.py','review_and_screen.py','report.py'):
        lines.append("& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/student-complaints-public-audit/"+script)
    lines += ['```','',
        'The source download used approved network escalation and executed no downloaded code. Standard-library XML/CSV parsing, declared/expanded family and split checks, candidate original-text hashes, count reconciliation and protected-source preservation passed. The public review script ran once for the preserved draft and once for the corrected final audit; no classifier or evaluation run occurred.','',
        'Stop after the audit and recommendation. No FT-5 training, registration, final pool, splits, synthetic generation or integration is authorized by these outputs.','']
    report=HERE/'PUBLIC_DATA_SUITABILITY_AUDIT.md'
    with report.open('x',encoding='utf-8',newline='\n') as f:f.write('\n'.join(lines))
    for name,digest in before.items():assert core.sha_file(WORKSPACE/name)==digest,name
    write(ROOT/'completion-manifest.json',{'completed_at_utc':core.now(),'suitability':'PARTIAL',
        'proposed_candidates':16,'proposed_classes':v['proposed_classes'],'combined_review_records':88,
        'combined_classes':combined['proposed_classes'],'maximum_combined_after_review':50,
        'human_approved_records':0,'expanded_workbook_families':173,'final_native_family_overlap':expanded_overlap,
        'files':{str(p.relative_to(ROOT)):core.sha_file(p) for p in ROOT.rglob('*') if p.is_file()},
        'source_hashes':{p.name:core.sha_file(p) for p in HERE.iterdir() if p.is_file()},
        'protected_hashes_preserved':len(before),'training_or_model_scoring':False,'application_changed':False,
        'human_semantic_origin_gate_passed':False,'future_final_screen_complete':False})
    print(json.dumps({'report':str(report),'suitability':'PARTIAL','candidates':16,
        'classes':v['proposed_classes'],'family_dispositions':v['family_dispositions'],
        'combined_review_pool':88,'maximum_after_review':50,'human_approved':0,
        'protected_inputs_preserved':len(before)},indent=2))


if __name__=='__main__':main()
