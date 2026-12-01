"""Preserve first-pass evidence, consolidate one public family, and seal the audit."""
from collections import Counter
from datetime import datetime, timezone
import csv
import hashlib
import io
import json
from pathlib import Path
import re
import zipfile

from audit import ROOT, HERE, WORKSPACE, write
import core


def main():
    if (ROOT/'completion-manifest.json').exists():
        raise RuntimeError('Completed audit is immutable; do not overwrite.')
    before=core.json_read(ROOT/'preservation-before.json')
    for name,digest in before.items():
        assert core.sha_file(WORKSPACE/name)==digest,name
    source=core.json_read(ROOT/'structural/summary.json')
    first=core.json_read(ROOT/'review/summary.json')
    initial=core.read_records(ROOT/'review/proposed-candidates.review-only.jsonl')
    # Source-only conservative family consolidation: a missing quiz grade and
    # a missing midterm grade are represented by one missing-assessment-grade case.
    # First-pass files remain untouched. No protected case/model output informed it.
    final=[r for r in initial if r['example_id']!='1928']
    assert len(final)==30
    counts=dict(Counter(r['proposed_priority'] for r in final))
    assert counts=={'Low':6,'Moderate':11,'High':13}
    originals={r['example_id']:r for r in core.read_records(ROOT/'structural/records.public.jsonl')}
    for row in final:
        assert row['concern_text']==originals[row['example_id']]['concern_text']
        assert row['human_verified'] is False and row['human_priority']==''
        assert row['text_sha256']==core.text_sha(row['concern_text'])
        assert row['proposed_priority'] in ('Low','Moderate','High')
    assert len({r['text_sha256'] for r in final})==30
    assert len({r['lexical_family'] for r in final})==30
    out=ROOT/'final-review'
    core.write_jsonl(out/'proposed-candidates.review-only.jsonl',final)
    dispositions=core.read_records(ROOT/'review/all-record-dispositions.public.jsonl')
    for row in dispositions:
        if row['example_id']=='1928':
            row.update(disposition='Exclude',basis='Redundant missing-assessment-grade review family; representative 2828 retained. Raw source unchanged.')
    core.write_jsonl(out/'all-record-dispositions.public.jsonl',dispositions)
    write(out/'family-consolidation.json',{'excluded_proposal_id':'1928','retained_representative_id':'2828',
        'reason':'Conservative public-text-only missing-assessment-grade family consolidation.',
        'first_pass_preserved':True,'protected_text_used_to_design_mapping':False,
        'final_scenario_proxies':30,'actual_generator_family_lineage':'Undocumented; human semantic consolidation still required.'})
    source_rows=list(originals.values())
    risk_pattern=r'flunk|backlog|fall(?:en|ing)? behind|not pass|didn.t pass|low (?:grade|mark|score)|(?:missed|failed|failing|missing|failures|repeat)\W+(?:(?:several|multiple|two|three|four|my|both|all|many|major)\W+)?(?:exam|quiz|assessment|assignment|requirement|project|course|class)|(?:exam|quiz|assessment|course|class)\W+(?:fail|repeated)|probation|academic warning|academic dismissal|accumulat|absen'
    matches=[r for r in source_rows if re.search(risk_pattern,r['concern_text'],re.I)]
    write(out/'academic-risk-targeted-search.public.json',{'regex':risk_pattern,
        'matched_public_ids':[r['example_id'] for r in matches],
        'assessment':'No confirmed actual repeated-assessment failures, accumulated absences/backlog, or genuine academic probation found in these targeted matches. The two warning/probation messages describe erroneous records. Search is not proof of exhaustive semantic absence.'})
    inventories=[]
    for path in sorted(ROOT.rglob('*')):
        if path.is_file() and path.name!='completion-manifest.json':
            inventories.append({'path':str(path.relative_to(ROOT)),'bytes':path.stat().st_size,'sha256':core.sha_file(path),'rows':None})
    zip_inventories=[]
    for path in sorted((ROOT/'source').glob('*.zip')):
        with zipfile.ZipFile(path) as archive:
            for item in archive.infolist():
                assert item.file_size<50_000_000
                if item.is_dir():continue
                h=hashlib.sha256()
                with archive.open(item) as stream:
                    for chunk in iter(lambda:stream.read(1024*1024),b''):h.update(chunk)
                record={'archive':path.name,'member':item.filename,'bytes':item.file_size,'sha256':h.hexdigest()}
                if path.name.startswith('sheshanksingh') and item.filename.endswith('.csv'):
                    records=list(csv.DictReader(io.StringIO(archive.read(item).decode('utf-8-sig')),strict=True))
                    record.update(rows=len(records),columns=list(records[0]),
                        categories=dict(Counter(r['category'] for r in records)),
                        urgency=dict(Counter(r['urgency'] for r in records)),
                        source_verbatim=dict(Counter(r['source'] for r in records)),
                        academic_rows=sum(r['category'].strip()=='Academics' for r in records),
                        academic_source=dict(Counter(r['source'].casefold() for r in records if r['category'].strip()=='Academics')))
                zip_inventories.append(record)
    write(ROOT/'downloaded-and-derived-inventory.json',inventories)
    write(ROOT/'archive-members.json',zip_inventories)
    # Verify the Kaggle mirror using unchanged bytes, never count it as new data.
    expected={
        'indonesian_campus_complaints_44k.csv':'becac353a5c38ceb75b4965aab33f9538705b06299b413dab2daa387dc47fe86',
        'train.csv':'dc6c09f6f68c2a6f2dd34279a16d5dfef550e30b0e67d9d47e62b0e88915b421',
        'val.csv':'a2f15f3402d36df7a75340eecae156be850a7324a7139f695c2f84ba2285260f'}
    for name,digest in expected.items():
        records=[r for r in zip_inventories if r['archive'].startswith('yogagustirachmadi') and r['member']==name]
        assert len(records)==1 and records[0]['sha256']==digest
    write(ROOT/'ihec-mirror-verification.json',{'version':4,'master_rows':44550,'train_rows':35640,'validation_rows':8910,
        'byte_identical_to_existing_HF_audit':True,'verified_member_sha256':expected,'new_independent_records':0})
    fields=['example_id','concern_text','source_file','source_row','original_priority','proposed_priority',
            'scenario_family_proxy','lexical_family','text_sha256','rationale','human_verified','human_priority','rubric_version']
    with (out/'proposed-candidates.review-only.csv').open('x',encoding='utf-8',newline='') as stream:
        writer=csv.DictWriter(stream,fieldnames=fields,extrasaction='ignore');writer.writeheader();writer.writerows(final)
    summary={'decision':'KAGGLE ONLY PARTIAL CANDIDATES FOUND','best_dataset':'liamyyc/university-student-support-ticket-dataset',
        'version':1,'source_rows':5000,'candidate_records':30,'proposed_classes':counts,'candidate_scenario_family_proxies':30,
        'whole_source_dispositions':dict(Counter(r['disposition'] for r in dispositions)),
        'lexical_screen_exclusions':0,'public_family_consolidation_exclusions':['1928'],
        'semantic_topic_state_alert_ids':['1624','3208','5698','2118','5472'],
        'source_near_template_family_upper_bound':4623,'genuine_independent_source_scenarios':'Not recoverable from supplied source; no scenario IDs/lineage.',
        'new_high_text':'13 provisional synthetic academic-blocker/failure-risk concern representatives, not human-labeled evidence.',
        'material_improvement_established':False,'human_review_worthwhile':True,'human_approved_records':0,
        'FT5_training_authorized_or_created':False,'future_final_screen_complete':False,
        'maximum_best_source_pool_recommendation':30,
        'recommendation':'One bounded human review of these 30 unchanged source representatives is reasonable. No additional public search in this task. Retain D3 for exhibition; FT-5 does not follow automatically from proposed labels.',
        'source_label_name_mapping_used':False,'new_synthetic_concerns_generated':False,
        'model_inference_performed':False,'protected_hashes_preserved':len(before)}
    write(out/'summary.json',summary)
    archive_hash_rows='\n'.join(f"| `{p.name}` | `{core.sha_file(p)}` |" for p in sorted((ROOT/'source').glob('*.zip')))
    member_hash_rows='\n'.join(f"| `{r['member']}` | `{r['sha256']}` |" for r in source['inventory'])
    report=f'''# Kaggle public-data suitability audit

Audit date: 2026-11-11. **KAGGLE ONLY PARTIAL CANDIDATES FOUND.**

This bounded search found new synthetic academic-blocker text, but no verified improvement in model accuracy or the repeated-failure training gap. No training, registration, inference, DEV60 scoring, test evaluation or application/database operation occurred. Source severity is never CONSULTA.AI ground truth. Possible Urgent remains separate metadata, never a fourth class.

## Search scope and ranking

Sixteen requested query combinations were submitted to Kaggle's anonymous public API, at most 20 hits each; all responses and query URLs are saved in `search/` and `search-manifest.json`. Ten relevant hits received public metadata triage. This is a bounded result, not proof that no other Kaggle dataset exists. Exactly three datasets are ranked below. The best received the full deeper audit; the other two received shortlist/source verification only, with the existing IHEC audit reused unchanged.

| Rank | Dataset / uploader | License, pinned version and update (UTC) | Verified rows and actual text | Assessment |
|---|---|---|---|---|
| 1 | [University Student Support Ticket Dataset](https://www.kaggle.com/datasets/liamyyc/university-student-support-ticket-dataset), Liam_oy (`liamyyc`) | CC BY 4.0; v1; 2026-03-21 21:24:26.107 | 5,000: train 4,000 / test 1,000; `Query_Text` | **PARTIAL**: 30 proposed concern-family representatives, including 13 High-like blockers; generated English, no human labels or generation lineage |
| 2 | [Indonesian Campus Complaints & Aspirations (44K)](https://www.kaggle.com/datasets/yogagustirachmadi/indonesian-campus-complaints), Yoga Gusti Rachmadi | CC BY 4.0; v4; 2026-10-26 10:20:38.830 | 44,550 master; `text_masked` / `text_raw` | **PARTIAL**, already audited: 72 proposals (11 Low / 53 Moderate / 8 High); Kaggle master/train/val are byte-identical to the existing HF source, so zero new independent records |
| 3 | [Multilingual Student Complaint Dataset](https://www.kaggle.com/datasets/sheshanksingh/complaint), Sheshank Singh | MIT; v1; 2026-04-14 03:54:52.073 | 770; `complaint_text`; Academics 110 | **PARTIAL**: at most 110 Academic rows before grouping/relabeling; independent-family count not established, bounded above by those 110 wordings; English/Hinglish rather than Cebuano-English/Taglish |

The top source explicitly states GPT/Gemini generation; labels are prompt-defined and not human-verified. IHEC's curation/multi-style annotation claims do not establish independent real incidents or human priority adjudication. Its prior audit found 278 coarse family proxies, not 44,550 independent concerns. The third source discloses a real-complaint baseline extended with Claude: CSV `source` values, case-folded, mark 70 real and 700 synthetic; within Academic, 34 real and 76 synthetic. These are uploader assertions, not independently verified consent, anonymization, human labeling or lineage. Its original category, urgency, duration and affected-count metadata must not substitute for rubric judgment. Some wording repeats; a full family audit was not performed for this non-selected source.

Other triaged results were not promoted: the February student-query simulations lack verified human priority annotations/scenario lineage; the Kazakh corpus discloses synthetic text and would require qualified Kazakh review; the counseling dataset targets counseling strategy; and the German helpdesk's API license is CC BY-NC-SA 4.0 while its description claims CC BY 4.0. That unresolved license discrepancy blocks assuming permissive reuse. Numeric performance/dropout tables, sentiment-only corpora, consumer/IT tickets and hackathon descriptions were excluded as task mismatches.

## Best source: verified schema and priority semantics

Both CSVs contain `Query_ID`, `Query_Text`, `Department`, `Priority_Label`; all 5,000 IDs are unique, and no texts are blank. Source labels are Low 1,665 / Medium 1,668 / High 1,667. Department counts: Academic Office 747, IT Support 686, Finance Office 725, Administration 778, Admissions 582, Library 648, Student Housing 834. Text is English, fictional and generated; there is no Cebuano-English or Taglish evidence.

The card's High criterion includes deadlines within 48 hours, blocking/financial/enrollment issues and submission-system failure; Medium includes partial blockage/delays; Low covers information. This broadly intersects the rubric but is not equivalent: a payment discount or dorm lockout can be source High without major academic consequence; substantial accumulated academic harm need not involve a 48-hour deadline. Emotional caps, 'urgent', source Department, and source Priority_Label were not used to assign proposed priorities. Actual academic consequences in each selected concern determine the AI-assisted proposal.

## Duplicate, paraphrase, family and split findings

| Check | Result |
|---|---:|
| Exact unique texts / extra copies | 5,000 / 0 |
| NFKC + casefold + whitespace unique / extra copies | 5,000 / 0 |
| Number/wrapper/punctuation template keys | 4,949 |
| Template duplicate groups / rows in groups | 49 / 100 |
| Character-5-gram Jaccard >=0.85 edges | 435 |
| Near-only components | 4,626 |
| Near + template components | 4,623 |
| Multi-record near/template components | 232 |
| Such families crossing published train/test | 102 |
| Published test rows in crossing families | 124 / 1,000 |
| Exact train/test shared strings | 0 |

Normalization/template representations are grouping aids only; no exported concern is rewritten. The source supplies no scenario/source-group IDs or complete prompt lineage. Thus **4,623 is a lexical-component upper bound, not a count of genuinely independent scenarios**. Semantic paraphrases can remain below 0.85 and be more widespread. Native train/test independence is demonstrably weaker at family level than at exact-string level; this does not establish the cause of any benchmark score. Consuming either published split as training would invalidate that source split as subsequent independent evaluation evidence.

The purposive first pass proposed 31 representatives. Public source-only review conservatively merged proposal 1928 into the missing-assessment-grade family represented by 2828. All first-pass files remain unchanged under `review/`. The final review pool has **30 concern-scenario proxies**; further human semantic consolidation may reduce it. It must not be expanded by counting the source's paraphrases/templates as new independent examples.

## Proposed rubric-v2.1 pool, not accepted training data

| Final disposition | Records |
|---|---:|
| Proposed Low | 6 |
| Proposed Moderate | 11 |
| Proposed High | 13 |
| Needs Review / not individually adjudicated for this pool | 1,726 |
| Exclude: no explicit academic context or redundant selected-family proposal | 3,244 |
| Total | 5,000 |

This is an exact count of a **purposively selected review pool**, not a claim that only 30 records in the entire source could ever be useful. The residual 1,726 are not silently accepted. The 3,243 bulk domain exclusions have no explicit academic-work/participation context under the documented conservative text screen; the additional exclusion is redundant proposal 1928. Department alone does not assign priority. All raw records and original source labels are preserved.

Low proposals cover future course auditing, optional seminars, prerequisite/exam/internship policy and application information. Moderate proposals include current learning difficulty, project-extension help, one documented missed midterm with recovery sought, one grade calculation dispute, missing grade/record, syllabus access and recoverable registration issues. High proposals include a 30-credit evaluation error requiring another year; inability to enroll in a final required course; an imminent locked final exam; unresolved exam conflict; a missed final before grade finalization; dissertation upload/data-loss/defense blockers; and clinical-placement access/required-record deadlines. Mandatory placement scope remains an explicit human-review question for IDs 7336 and 3310.

All 30 selected concerns were read as public source text; labels and rationales are **AI-assisted proposals requiring research-team review**, never human ground truth. Source text is byte/content-preserved at the decoded field level and SHA-256 checked. The final JSONL/CSV includes source file/row/ID, original label, proposed label, family proxy, text hash, rationale and blank human-label fields. Human-approved / registered training records: **0**. No synthetic concerns were generated in this task.

Targeted source-text searches found no confirmed examples of genuine repeated assessment failures, accumulated absences/backlog or real academic probation. The two warning/probation messages describe erroneous administrative status, not genuine poor progress. These searches are not exhaustive semantic proof. New High-like wording mainly adds **critical academic access and completion blockers**, with one institution-caused course-failure risk; it does not establish broad repeated-failure coverage or improved model performance.

## Protected-data screening

Leakage-only comparisons used frozen DEV60 60, REV90 90, FT3-270 270, FT2-public79 79, Stanford validation 2,933, Stanford test 2,932 and UPenn 3,496: **9,860 protected/previous-training records**. Hashes were verified before reading. No labels, model predictions or individual protected texts were imported into candidate records or used to write/rewrite/translate/generate concerns.

The full 5,000 public-source texts were checked using the unchanged pure lexical helpers: normalized/exact grouping and Jaccard >=0.85, plus DEV60 >=0.50 conservative screening. No blocked public families or proposed-candidate lexical hits were found. The selected 30 also have no >=0.85 match against the prior 88 public proposals. This does **not** establish semantic independence.

Existing broad topic/state rules flag IDs **1624, 3208, 5698, 2118, 5472**. These are topic/state alerts, not demonstrated duplicates or origin violations; all remain pending human derivative/family review, and no protected wording is exposed in the alert artifact. Source generation lineage is undocumented. No registered untouched future final cohort was found in the available workflow; it was not screened. Future registration must include that check, not treat absence as clearance. No semantic model or embedding inference was run.

## Recommendation and stop boundary

**Decision: KAGGLE ONLY PARTIAL CANDIDATES FOUND.** Best source: University Student Support Ticket Dataset. Recommend at most the **30 unchanged, one-per-reviewed-family proposals (6 Low / 11 Moderate / 13 High)** for a bounded human review, subject to family merges, priority correction, source/license attribution, semantic/origin exclusions and the future-final screen. That number is a review ceiling, not a frozen training quantity.

Meaningful new **synthetic** High academic-blocker text exists, so the search did not return an empty High-text result. It has not demonstrated material improvement in the key repeated-failure/accumulated-impact shortage. Reviewing this small pool is reasonable; automatically training FT-5 after that review is not. A separately authorized frozen protocol and accepted leakage-protected human-reviewed package remain necessary. Do not launch another public-data hunt or synthetic-generation cycle as part of this task. **Retain D3 for the exhibition cycle.** No accuracy claim changes.

The source audit is complete. FT-5, DEV60/Stanford-test/UPenn/future-final scoring, threshold tuning, training and integration remain unperformed.

## Evidence, hashes, commands and preservation

Ignored evidence root: `.tmp/priority-model-v2/kaggle-public-audit/`. Raw archives, public API responses, first pass, final-review JSONL/CSV, source/member inventories, protected-source hashes and completion manifest are stored separately from production. Existing `/.tmp/` ignore coverage was verified; `.gitignore` was not changed.

| Downloaded archive | SHA-256 |
|---|---|
{archive_hash_rows}

| Best-source CSV member | SHA-256 |
|---|---|
{member_hash_rows}

All downloaded/derived file hashes are in `downloaded-and-derived-inventory.json`, archive-member hashes in `archive-members.json`, and final artifact/source-code hashes in `completion-manifest.json`. Kaggle IHEC master SHA-256 is `becac353a5c38ceb75b4965aab33f9538705b06299b413dab2daa387dc47fe86`; its native train/val hashes also match the preserved HF audit exactly.

Workflow commands (workspace root; Python run with `-B`):

```powershell
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/kaggle-public-audit/fetch_sources.py search
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/kaggle-public-audit/fetch_sources.py triage
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/kaggle-public-audit/fetch_sources.py download --ref liamyyc/university-student-support-ticket-dataset --version 1
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/kaggle-public-audit/fetch_sources.py download --ref sheshanksingh/complaint --version 1
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/kaggle-public-audit/fetch_sources.py download --ref yogagustirachmadi/indonesian-campus-complaints --version 4
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/kaggle-public-audit/audit.py
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/kaggle-public-audit/review_and_screen.py
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/kaggle-public-audit/finalize_report.py
```

Anonymous public downloads required approved network execution after the sandbox refused connection. No credentials or account tokens were read. CSV/schema/ID/class/hash/family assertions passed; there were no source parse or checksum errors. Existing prior-audit data, v1, frozen checkpoints and protected artifacts are covered by the inherited preservation snapshot: **{len(before)} hashes verified unchanged**. Code/doc additions are confined to this new Kaggle audit directory; all generated datasets/results remain in its ignored counterpart. No dependencies installed; no application/service/database tests executed.

The preceding Zenodo advising audit also finalized successfully, with zero recommended new FT-5 records. Its report and all prior audit evidence are preserved; it was not rerun for this Kaggle audit.
'''
    report_path=HERE/'KAGGLE_PUBLIC_DATA_SUITABILITY_AUDIT.md'
    with report_path.open('x',encoding='utf-8',newline='\n') as stream:stream.write(report)
    for name,digest in before.items():assert core.sha_file(WORKSPACE/name)==digest,name
    manifest={**summary,'completed_at_utc':datetime.now(timezone.utc).isoformat(),
              'files':{str(p.relative_to(WORKSPACE)):core.sha_file(p) for folder in (ROOT,HERE) for p in sorted(folder.rglob('*')) if p.is_file()}}
    write(ROOT/'completion-manifest.json',manifest)
    print(json.dumps({'report':str(report_path),'decision':summary['decision'],'proposed':counts,
                      'candidate_records':30,'protected_hashes_preserved':len(before),
                      'manifest_sha256':core.sha_file(ROOT/'completion-manifest.json')},indent=2))


if __name__=='__main__':main()
