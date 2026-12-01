"""Leakage-only screening, aggregate report and conceptual combined recommendation."""
from collections import Counter,defaultdict
import ast
import csv
import hashlib
import importlib.util
import json
from pathlib import Path
import re
import sys

sys.stdout.reconfigure(encoding='utf-8')
HERE=Path(__file__).resolve().parent;WORKSPACE=HERE.parents[3]
ROOT=WORKSPACE/'.tmp/priority-model-v2/academic-advising-public-audit'
sys.path.insert(0,str(HERE.parent/'ft-1'))
import core
import data
from audit import load,write


def main():
    if (ROOT/'completion-manifest.json').exists():raise RuntimeError('Audit already finalized.')
    a=core.json_read(ROOT/'audit/summary.json');download=core.json_read(ROOT/'download-manifest.json')
    metadata=core.json_read(ROOT/'metadata/zenodo-record.json')
    before=core.json_read(ROOT/'audit/preservation-before.json')
    for name,digest in before.items():assert core.sha_file(WORKSPACE/name)==digest,name
    membership=core.json_read(ROOT/'audit/family-membership.public.json')
    public=[]
    for filename in ('dataset_intent.csv','dataset_near_ood.csv','dataset_ood.csv'):
        for i,r in enumerate(load(ROOT/'source'/filename),2):
            identity=r.get('id',filename+':'+str(i))
            public.append({'example_id':'AA:'+identity,'concern_text':r['text'],'role':'AcademicAdvising',
                'family':membership[identity]})
    prior=core.json_read(WORKSPACE/'.tmp/priority-model-v2/student-complaints-public-audit/review/leakage-screening.json')
    protected=[];roles={}
    for name,digest in prior['protected_source_hashes'].items():
        path=WORKSPACE/name;assert core.sha_file(path)==digest
        role=path.name.rsplit('.',1)[0]
        if path.name=='development.frozen.jsonl':role='DEV60'
        elif path.name=='synthetic.accepted.jsonl':role='REV90'
        elif path.name=='augmentation.accepted.jsonl':role='FT3_270'
        elif 'rubric-proposed' in path.name:role='FT2_public79'
        rs=core.read_records(path);roles[role]=len(rs)
        protected.extend({'example_id':role+':'+str(i),'concern_text':core.input_text(r),'role':role} for i,r in enumerate(rs))
    groups,_,_=data.related_groups(public+protected,.85)
    blocked=defaultdict(set)
    for group in groups:
        p=[r for r in group if r['role']=='AcademicAdvising'];q=[r for r in group if r['role']!='AcademicAdvising']
        if p and q:
            for r in p:blocked[r['family']].update(r['role'] for r in q)
    dev=[data.grams(r['concern_text']) for r in protected if r['role']=='DEV60']
    for r in public:
        g=data.grams(r['concern_text'])
        if any(data.jaccard(g,v)>=.5 for v in dev):blocked[r['family']].add('DEV60')
    # Load only the trusted pure screening definitions, avoiding same-named
    # audit.py helper modules in the two independent source areas.
    scope={'core':core,'re':re}
    tree=ast.parse((HERE.parent/'ihec-public-audit/prepare_review.py').read_text(encoding='utf-8'))
    nodes=[n for n in tree.body if (isinstance(n,ast.Assign) and any(isinstance(t,ast.Name) and t.id=='CONCEPTS' for t in n.targets)) or (isinstance(n,ast.FunctionDef) and n.name=='signature')]
    exec(compile(ast.Module(body=nodes,type_ignores=[]),'trusted_ihec_screen','exec'),scope)
    tree=ast.parse((HERE.parent/'student-complaints-public-audit/review_and_screen.py').read_text(encoding='utf-8'))
    nodes=[n for n in tree.body if isinstance(n,ast.FunctionDef) and n.name=='screen_signature']
    exec(compile(ast.Module(body=nodes,type_ignores=[]),'trusted_public_screen','exec'),scope)
    sigroles=defaultdict(set)
    for r in protected:
        for sig in scope['screen_signature'](r['concern_text'],scope['signature']):sigroles[sig].add(r['role'])
    auxiliary=core.read_records(ROOT/'audit/moderate-auxiliary.review-only.jsonl')
    alerts=[]
    for r in auxiliary:
        shared=scope['screen_signature'](r['concern_text_original'],scope['signature'])&set(sigroles)
        if shared:alerts.append({'public_id':r['representative_id'],'source_family':r['family_id'],
            'shared_topic_state_signatures':sorted(shared),
            'protected_roles':sorted(set().union(*(sigroles[s] for s in shared))),
            'qualification':'Broad overlap, not proven paraphrase/derivation; not a semantic clearance.'})
    ihec=core.read_records(WORKSPACE/'.tmp/priority-model-v2/ihec-public-audit/review/proposed-candidates.review-only.jsonl')
    usc=core.read_records(WORKSPACE/'.tmp/priority-model-v2/student-complaints-public-audit/review/proposed-candidates.review-only.jsonl')
    old_public=[{'example_id':'IHEC:'+r['source_id'],'concern_text':r['concern_text_original'],'role':'IHEC'} for r in ihec]+[
        {'example_id':'USC:'+r['source_id'],'concern_text':r['concern_text_original'],'role':'USC'} for r in usc]
    public_groups,_,_=data.related_groups(public+old_public,.85)
    cross=sum(any(r['role']=='AcademicAdvising' for r in g) and any(r['role']!='AcademicAdvising' for r in g) for g in public_groups)
    screening={'public_records_screened':1080,'public_families_screened':a['conservative_families'],
        'protected_roles':roles,'protected_hashes':prior['protected_source_hashes'],
        'blocked_public_families':{k:sorted(v) for k,v in blocked.items()},
        'thresholds':{'general_char5gram_Jaccard':.85,'DEV60_char5gram_Jaccard':.5},
        'auxiliary_broad_cross_language_alerts':alerts,
        'cross_public_source_exact_normalized_0_85_groups':cross,
        'semantic_origin_clearance':False,'registered_future_final_available':False,
        'protected_text_or_case_IDs_exported':False,'model_scoring':False}
    write(ROOT/'leakage-screening.json',screening)
    counts=Counter([r['final_audit_proposal'] for r in ihec]+[r['proposed_priority'] for r in usc])
    assert len(ihec)==72 and len(usc)==16 and counts==Counter({'Low':13,'Moderate':65,'High':10})
    combined={'suitability':'NO','suitability_scope':'This source as a solution to the missing Moderate-vs-High academic-priority/High-data gap.',
        'new_High_families':0,'new_real_student_cases_verified':0,'new_records_recommended_for_current_FT5_pool':0,
        'auxiliary_Moderate_reference_families':len(auxiliary),
        'proceed_toward_FT5_based_on_this_source':False,
        'existing_public_proposal_universe':{'records':88,'classes':dict(counts)},
        'maximum_later_reviewed_combined_pool':50,
        'provisional_composition_ceiling':{'Low':10,'Moderate':30,'High':10},
        'composition_qualification':'Planning ceiling using prior88 proposals only, not an accepted set or a frozen training protocol. High labels/independence remain unverified; use fewer if review rejects them and never manufacture replacements. A numerically fillable50 does not fix the missing High construct.',
        'High_focused_data_still_missing':True,'human_review_required_before_registration':True,
        'accepted_training_records':0,'future_final_screen_pending':True,
        'training_registration_or_model_scoring_performed':False}
    write(ROOT/'combined-recommendation.json',combined)
    inventory=[]
    for item in download['files']:
        path=ROOT/item['path'];assert core.sha_file(path)==item['sha256']
        inventory.append({**item,'rows':a['files'].get(path.name,{}).get('rows')})
    write(ROOT/'source-inventory.json',inventory)
    with (ROOT/'source-inventory.csv').open('x',encoding='utf-8',newline='') as stream:
        w=csv.DictWriter(stream,fieldnames=['path','bytes','rows','sha256','md5','zenodo_checksum','url']);w.writeheader();w.writerows(inventory)
    assert sum(a['family_proposals'].values())==454
    assert sum(a['anchor_proposals'].values())==480
    assert a['surface_records']==900+120+60 and len(auxiliary)==8
    assert a['family_proposals'].get('High',0)==0 and all(n==0 for n in a['high_value_candidate_families'].values())
    for r in auxiliary:assert core.text_sha(r['concern_text_original'])==r['text_sha256'] and not r['human_verified']
    record=metadata['metadata']
    lines=['# Academic Advising Chatbot public-data suitability audit','',
        'Audit date: November 11, 2026 (Asia/Manila). **Suitability: NO for the requested missing High / Moderate-versus-High boundary objective.** The source supplies mostly synthetic Indonesian advising/intent questions, not verified real student incident messages. It contributes0 explicit High candidate families and does not solve the High-data problem. No new source record is recommended for the current FT-5 pool.','',
        'Eight current-problem Moderate families are retained as auxiliary audit references only. Routine Low mappings and ambiguous/high-topic policy questions are documented, but are not additions to the existing88 public proposals. No training data was registered, no examples generated/translated and no model loaded or scored.','',
        '## 1. Exact source, version, provenance and license','',
        'Primary source: [Dataset for an Academic Advising Chatbot](https://zenodo.org/records/23657403), DOI [10.5281/zenodo.23657403](https://doi.org/10.5281/zenodo.23657403). Published2026-10-26. The public landing page displaysv1. API metadata has no separate version string; its version relation is index0/is_last=true under parent record23657402. The exact audited record is23657403, not an unpinned latest-version URL. API snapshot hash and all file hashes below bind the retrieved revision.','',
        'Creators in record metadata: Maznah, Fina; Indrawan, Wisnu. Readme credits Fina Zaimah Maznah and Wisnu Indrawan, Universitas Esa Unggul, Jakarta, Indonesia (Industrial/Mechanical Engineering). License in the public record API: CC BY4.0. Retain author/title/DOI/license attribution and disclose derived grouping/proposed labels. No independent authorship/rights certification is inferred from the license declaration.','',
        f"Record-created timestamp: `{download['record_created']}`; record-updated timestamp: `{download['record_updated']}`. In-domain created_at values all read2026-03-31; that is a synthetic data-creation field, not proof of a real student event date.",'',
        '| Download | Rows | SHA-256 | Published MD5 / local MD5 |','| --- | ---: | --- | --- |']
    for item in inventory:lines.append(f"| `{item['path']}` | {item['rows'] if item['rows'] is not None else 'n/a'} | `{item['sha256']}` | `{item['md5']}` |")
    lines += ['',
        'All four downloadable file MD5 values match the Zenodo-published checksums. Source-inventory CSV/JSON includes exact URLs/bytes/checksums. The fifth hashed file is the public record API snapshot. Downloaded public files were read only; no external code was downloaded/executed.','',
        '**Provenance:** all900 in-domain rows have source=synthetic_kaprodi_ti, explicitly defined in the readme as synthetic questions addressed to the head of Industrial Engineering. They comprise300 base questions with two designated paraphrases each. Human versus LLM authorship/generation method, original seed lineage, annotator sign-off and priority-label validation are not documented. The other180 near-/far-OOD questions do not include source/author fields; their per-record origin is not established. Do not call them real merely because they lack the synthetic tag. No parallel translations are supplied; no Cebuano-English or Taglish records were established.','',
        'No privacy/deidentification, consent, PII-screening or real-message collection procedure is stated in the provided readme/API. The public author contact is not a student identifier and was not used as input. Synthetic provenance is not a privacy certification. Verified real student messages:0 established by the available documentation, rather than a claim that undocumented origins are known to be fictitious.','',
        '## 2. Actual potential model input and schema','',
        '| File | Rows | Available fields |','| --- | ---: | --- |']
    for name,item in a['files'].items():lines.append(f"| `{name}` | {item['rows']} | {', '.join(item['fields'])} |")
    lines += ['',
        '**Only text is a potential concern input.** intent/category/base_id/variant/lang/source/created_at are labels/provenance/grouping metadata. The12 intents are advising topics, not Low/Moderate/High. The10 near-OOD and7 far-OOD categories indicate topic/domain status, not faculty priority. No assistant-response field, conversation-turn log, priority severity ground truth or separate escalation labels are present.','',
        'No intent names, category descriptions, generated explanations or metadata were concatenated into student text. No query was completed with inferred consequences or rewritten/translated into English/Cebuano-English/Taglish. Original text is preserved unchanged in any auxiliary reference. All1080 text fields are nonblank and CSV parsing passed.','',
        '## 3. Source-level rubric proposals and candidate distinction','',
        'Record-level inspection covered all300 base questions and all180 near-/far-OOD inputs. The600 explicitly labeled paraphrases are source-family variants, not extra independent annotation targets. Proposed labels are AI-assisted and human-unverified. Conditional, routine-policy and planned-activity questions do not assert that their possible academic harm has happened. Ambiguous occurrence/severity cases remain Needs Review.','',
        '| Audit proposal | Canonical source anchors | Conservative families |','| --- | ---: | ---: |']
    for label in ('Low','Moderate','High','Needs Review','Exclude'):
        lines.append(f"| {label} | {a['anchor_proposals'].get(label,0)} | {a['family_proposals'].get(label,0)} |")
    lines += ['',
        'The480 canonical anchors are300 base questions +180 OOD inputs. Family labels apply to a single unchanged representative for audit purposes, not a claim of human annotation for all generated variants. **Proposed auxiliary candidate families:8 Moderate,0 High. Recommended additions to the current FT-5 training pool:0 Low/0 Moderate/0 High.** The383 Low families are classified routine questions, not a recommendation to flood the pool with Low synthetic FAQs.','',
        'The11 Needs Review families include unclear actual occurrence, a not-yet-passed laboratory with unspecified progression/recovery, possible inactive/dropout or academic-warning status, possible thesis-contact problems, a disputed cheating accusation and content-free pleas. The52 Exclude families concern weather, health, entertainment, generic technology/services/navigation/noise rather than explicit academic-priority concerns. The source category alone did not assign any priority.','',
        '| Auxiliary representative | Proposed | Source-based rationale |','| --- | --- | --- |']
    for r in auxiliary:
        reasons=' '.join(p['rationale'] for p in r['source_anchor_proposals'])
        lines.append(f"| `{r['representative_id']}` | Moderate | {reasons} |")
    lines += ['',
        'These examples describe ordinary course-plan delay, a timetable collision, a laboratory/work scheduling conflict and missing grades/conversion entries. They largely overlap constructs already covered by IHEC. They lack a verified corresponding set of severe actual High outcomes. Near-OOD row8 is grade-conversion information currently missing from a transcript; row58 is a disputed accusation without a stated sanction and remains Needs Review.','',
        'Possible Urgent remains separate metadata, never a fourth classifier class. Words urgent/deadline or mentions of next-day weather do not establish an active mandatory academic blocker. No escalation ground truth was invented.','',
        '## 4. Missing High cases: exact supported family counts','',
        '| Required actual High construct | Distinct qualifying candidate families |','| --- | ---: |']
    labels={'repeated_assessment_failure':'Repeated assessment failure','multiple_missing_major_requirements':'Multiple missing major requirements',
        'academic_probation_failure_risk':'Academic probation / explicit failure risk','progression_blockage':'Actual progression blockage',
        'graduation_clearance_blockage':'Actual graduation / clearance blockage','thesis_capstone_blockage':'Actual thesis / capstone blockage',
        'unresolved_after_previous_help':'Unresolved substantial difficulty after previous help','urgent_mandatory_academic_blocker':'Same-/next-day active mandatory academic blocker'}
    for k,n in a['high_value_candidate_families'].items():lines.append(f'| {labels[k]} | {n} |')
    lines += ['',
        'Likewise no explicit multiple-major-assessment-failure, repeated project/thesis rejection, accumulated-absence-with-major-consequence or actual internship/placement blocker was established. No corresponding text unambiguously combines an actually failed single assessment with an available recovery route; the laboratory-not-passed query lacks that context and is not forced into Moderate or High. Attendance/task-lateness examples are generally conditional policy questions, not established missed-work events.','',
        'Examples of why keywords were not counted:0001 asks what credit limit applies if GPA is below2.5, not about an explicit probation/failure incident.0259/0261 ask conditional inactive/dropout-warning questions.0263 asks whether a support program exists for students at risk, not that the speaker is actually at risk.0195 asks a conditional supervisor-contact escalation procedure without blocked defense or prior unsuccessful help.0228 asks whether graduation is possible if a grade is missing;0240 asks what to do if transcript data is wrong before graduation. Deadline-based approval questions0025/0115 do not establish actual consequential denial. None was transformed into a new High training concern.','',
        '## 5. Duplication, paraphrases and independent-family limitations','',
        '| Measurement | Count |','| --- | ---: |',
        '| Surface records | 1080 |','| Exact unique texts | 1080 |','| NFKC/casefold/whitespace-normalized unique texts | 1080 |',
        '| Declared in-domain base-question groups | 300 |','| Declared generated/paraphrase variants beyond bases | 600 |',
        '| Near-/far-OOD inputs without declared grouping IDs | 180 |','| Canonical anchors before extra grouping | 480 |',
        '| Conservative operational question families | 454 |','| Auxiliary Moderate candidate families | 8 |',
        '| Recommended new High / current FT-5 additions | 0 |','',
        'Removing generic address/greeting prefixes in memory yields853 distinct strings and227 duplicate groups containing454 rows. This normalization is for duplicate search only; candidate text is never rewritten. Char5-gram Jaccard>=0.85 after greeting removal produces75 additional near edges, mostly within declared base families. Base_id always keeps its three paraphrases together.','',
        'An initial pass produced479 components after joining the same current timetable-collision question across two base IDs. A preserved follow-up adds explicit conservative source-template joins: maximum-credit queries with changed conditions, course prerequisites with changed names, semester-required/elective lists, specialization recommendation slots, related current class-collision procedure phrasings and the approval-delay/contact family. Final454 families retain at most one original representative each. Initial pass artifacts remain in audit-initial-family-pass/.','',
        '**454 is a reproducible conservative question-family proxy, not454 verified independent student incidents.** Further semantic review may merge other routine questions. No translation variants were established; all900 language tags are Indonesian and the180 untagged items read as Indonesian benchmark questions. The absence of exact duplicates does not make600 declared paraphrases independent.','',
        '## 6. Leakage-only protection','',
        '| Protected source | Rows |','| --- | ---: |']
    for role,n in roles.items():lines.append(f'| {role} | {n} |')
    lines += ['',
        f"All1080 raw source texts across454 families were screened, including all paraphrase variants and ambiguous/high-topic questions. Exact/normalized/transitive char5-gram>=0.85 plus the existing DEV60>=0.50 threshold found {len(blocked)} protected lexical-match families. No protected concern text or case IDs was exported, translated, paraphrased or used to author a public example.",'',
        f"Broad bilingual/multilingual topic/state screening flagged {len(alerts)} auxiliary families. Such alerts are not proof of derivation; absence is not a semantic-independence certificate. The source has {cross} exact/normalized/0.85 cross-public groups with the prior88 public proposals. No semantic model or external translation was used; human semantic/origin review remains unpassed.",'',
        'No registered future final cohort was available in the existing workflow. Its future leakage-only screen remains pending, not passed. The existing Stanford validation/test and UPenn files were read as screening material only. No trained model, inference, metrics, checkpoint selection or test evaluation was run.','',
        '## 7. Combined public-data recommendation','',
        '| Current review universe | Low | Moderate | High | Total |','| --- | ---: | ---: | ---: | ---: |',
        '| Existing IHEC | 11 | 53 | 8 | 72 |','| Existing University Students Complaints | 2 | 12 | 2 | 16 |',
        '| Recommended addition from this source | 0 | 0 | 0 | 0 |','| Unchanged combined proposal universe | 13 | 65 | 10 | 88 |','',
        '**Do not proceed toward FT-5 on the strength of this source.** It adds no meaningful actual High-case family and does not supply the missing Moderate/High contrast pairs. The eight optional current-problem references are not added to, registered with or represented as improvements to the existing pool. Their synthetic/undocumented origin and already-covered administrative constructs do not justify another run.','',
        'Keep the previously recommended maximum at50 reviewed/deduplicated public examples for any later separately justified/authorized experiment. A provisional ceiling of10 Low /30 Moderate /10 High is numerically possible from the prior88 proposals, but is not a selected set, quota, accepted composition or frozen FT-5 configuration. All10 existing High proposals still require approval/semantic grouping and do not collectively establish the missing repeated-failure construct. Use fewer if review rejects them; never fill a High quota by relabeling a hypothetical or duplicating a scenario.','',
        'More independently originated High-focused data is still needed: actual repeated assessment failures, accumulated major loss, blocked progression/completion or unresolved substantial impact after help, with corresponding recoverable Moderate contrasts. The dataset does not establish Cebuano-English/Taglish transfer quality. Human meaning, priority, provenance, semantic grouping/privacy review and any future-final protection must precede registration. Human-approved training quantity remains0.','',
        '## 8. Preservation and reproducibility','',
        f'All {len(before)} historical input/source hashes match their snapshots, including v1/prior model artifacts, DEV60 and both prior public audits/proposal files. The previous72/16 candidate files and88-universe counts were not modified. All five downloaded snapshot/file hashes and four public MD5 checksums match. Strict parsing,1080/480/454 count reconciliation, family membership and eight auxiliary text hashes passed.','',
        'Only tools/concern-ai/priority-model-v2/academic-advising-public-audit/ source/report files and ignored .tmp/priority-model-v2/academic-advising-public-audit/ artifacts were created. New source files: fetch_sources.py, audit.py, screen_and_report.py and this report. All public CSV/readme/API snapshots, initial/final grouping evidence, anchor proposals, auxiliary review-only JSONL, source inventory, screening, combined recommendation and completion manifest remain ignored.','',
        'No model training/loading/scoring, new training registration, synthetic generation, translation, threshold tuning, application/database/configuration changes or final-cohort use occurred. Laravel, working MySQL/SQLite, production priority behavior, workers, model_spec, Cardiff sentiment, frozen checkpoints/reports and local-validation remain untouched.','',
        'Exact principal commands, PowerShell from repository root:','', '```powershell']
    for script in ('fetch_sources.py','audit.py','screen_and_report.py'):
        lines.append("& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/academic-advising-public-audit/"+script)
    lines += ['```','',
        'The public-only download used approved network escalation; no remote code ran. The audit ran for the preserved initial family pass and again after documenting extra source-template joins; this is duplicate analysis, not model scoring/tuning. No parsing, checksum or preservation failure occurred. The API version-string omission is explicitly qualified above rather than silently repaired.','',
        'Stop after this audit. No FT-5 run or application integration follows.','']
    report=HERE/'PUBLIC_DATA_SUITABILITY_AUDIT.md'
    with report.open('x',encoding='utf-8',newline='\n') as stream:stream.write('\n'.join(lines))
    for name,digest in before.items():assert core.sha_file(WORKSPACE/name)==digest,name
    for name,digest in prior['protected_source_hashes'].items():assert core.sha_file(WORKSPACE/name)==digest,name
    write(ROOT/'completion-manifest.json',{'completed_at_utc':core.now(),'suitability':'NO',
        'scope':'Missing High-priority / Moderate-vs-High boundary data objective',
        'source_question_family_proposals':a['family_proposals'],'recommended_new_FT5_records':0,
        'auxiliary_Moderate_families':8,'new_High_families':0,'existing_combined_universe':88,
        'maximum_later_combined_pool':50,'accepted_training_records':0,'protected_hashes_preserved':len(before),
        'files':{str(p.relative_to(ROOT)):core.sha_file(p) for p in ROOT.rglob('*') if p.is_file()},
        'source_hashes':{p.name:core.sha_file(p) for p in HERE.iterdir() if p.is_file()},
        'training_model_scoring_or_registration':False,'application_changed':False,'future_final_screen_passed':False})
    print(json.dumps({'report':str(report),'suitability':'NO','surface_records':1080,
        'conservative_question_families':454,'audit_family_proposals':a['family_proposals'],
        'auxiliary_Moderate_families':8,'new_High_families':0,'recommended_pool_additions':0,
        'combined_proposals_unchanged':88,'maximum_after_review':50,'protected_hashes_preserved':len(before)},indent=2))


if __name__=='__main__':main()
