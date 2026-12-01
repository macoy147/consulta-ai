# University Students Complaints suitability and combined-public-pool audit

Audit date: November 11, 2026 (Asia/Manila). **Suitability: PARTIAL.** The useful contribution is a small English academic-participation/teaching/quiz/project review pool. No FT-5 training, model scoring, new synthetic examples or application integration occurred.

**16 proposed candidates: Low2 / Moderate12 / High2, in16 grouped families. Human-approved and training-ready records:0.** The two High proposals describe substantial recurring disruption to instruction/academic activities; they are not evidence of repeated failed major assessments or blocked graduation/progression. All proposed labels require research-team review.

## 1. Pinned source, license, rows and hashes

Author release: [alaminxpro/university-students-complaints](https://huggingface.co/datasets/alaminxpro/university-students-complaints), revision `ce141f85e964728a0ff7b35ab366146f28f4d45a`, API last-modified `2026-04-07T16:59:56.000Z`. Author/citation: Md. Al Amin (2026), University Students Complaints Dataset, author Hugging Face repository, CC BY4.0. The pinned card declares CC BY4.0; retain attribution, source/license link and disclosure of grouping/proposed-label changes. No separate tag/release was established beyond the pinned commit.

The source describes real-world student complaints and explicitly provides paraphrase groups. Detailed severity anchors, annotator instructions, agreement statistics, paraphrase authorship/augmentation lineage and consent/deidentification evidence sufficient to certify human priority ground truth were not available. The license declaration does not independently certify those facts.

| Downloaded file | Complaint rows | SHA-256 |
| --- | ---: | --- |
| `metadata\huggingface-api.json` | n/a | `b0374820460d8227adfd6f1f82a661502e4daf0d44b8657328324db88135d036` |
| `source\README.md` | n/a | `d68a60154e20946e58fb7515d2817c5125120794cb8141dfd95f2088bcd82ad9` |
| `source\test.csv` | 59 | `b62b5b334389e9171f6d819ca80d98f72aa593a5a3f5d0b4738398f9aa409aaa` |
| `source\train.csv` | 273 | `42827688fea7e114ce61cf7b72a20cec7ba8b31de3c0ca3c59a50415aa7229fe` |
| `source\university_students_complaints.xlsx` | 396 | `1c9bb0ee1693761c716016bdb831d720dbee114b8269dd1ee5c30791905d6f69` |

CSV release: train273 + test59 =332 unique complaint IDs,186 declared groups. The accompanying Complaints_Clean workbook sheet has396 nonblank complaints,219 declared groups, including64 records absent from both CSVs. All332 CSV rows match workbook Complaint_Description/category/severity/group/department/aspect fields exactly; timestamps/Excel numeric representation are not model inputs.

The card does not explain the64-row difference. The workbook is not another396 independent records to add to332. Full396-row scope was used for duplicate/family protection, but all16 proposed representatives come from the native training CSV. No workbook-only extra or native-test family was silently accepted for training. Strict CSV/XML parsing passed; no blank descriptions or missing group IDs occurred.

| Category | CSV rows | Workbook rows |
| --- | ---: | ---: |
| Technical | 65 | 84 |
| Infrastructure | 143 | 167 |
| Administrative | 27 | 36 |
| Academic | 64 | 72 |
| Finance | 33 | 37 |

| Source Severity | CSV rows | Workbook rows |
| --- | ---: | ---: |
| Urgent | 108 | 144 |
| Medium | 99 | 108 |
| High | 98 | 108 |
| Low | 27 | 36 |

English is the source language. Campus/course/software/payment terminology is institution-specific, and the CSV is strongly CSE-dominated according to the card. English text here does not provide Cebuano-English/Taglish accuracy evidence. Gender, student department, semester, timestamp, original Severity and routing/aspect metadata are excluded from proposed model input. Only original Complaint_Description is proposed as input, unchanged. Privacy/coherence review remains required.

## 2. Duplicate and paraphrase families

| Scope / definition | Unique texts | Duplicate groups | Rows in duplicate groups | Extra copies |
| --- | ---: | ---: | ---: | ---: |
| csv / exact | 327 | 5 | 10 | 5 |
| csv / normalized | 327 | 5 | 10 | 5 |
| csv / wrapper_stripped | 185 | 65 | 212 | 147 |
| xlsx / exact | 389 | 7 | 14 | 7 |
| xlsx / normalized | 389 | 7 | 14 | 7 |
| xlsx / wrapper_stripped | 210 | 79 | 265 | 186 |

Grouping unions declared Complaint_Group_ID, exact/normalized text, and public text after removing generic appended request/variation suffixes. Additional character5-gram Jaccard>=0.85 joins use the unchanged lossless prefix implementation. The removal is used only for protection; candidate texts are never rewritten. Some suffixes assert impact, so source-family membership must not imply that a proposed label applies automatically to every variant.

The initial396-row search yields176 grouped families, including26 components joining different declared group IDs and14 additional near-pair edges after wrapper stripping. One initial expanded family has differing original Severity values; no label was chosen from that conflict.

Public record-level semantic inspection adds three documented merges: lab-computer complaints42/116 (in/at plus generic suffix), wheelchair availability39/261 (available/in service), and quiz/lecture mismatch74/222 (often/frequently, disadvantage/handicap). This yields **173 conservative wording families across the workbook**. These are grouping proxies, not173 verified independent real-world student events. Further semantic/origin review can reduce the count.

Native CSV split audit: declared group IDs do not cross train/test, and exact raw/normalized texts do not cross. However wrapper/near grouping finds8 shared families involving15 test rows; the final three manual merges increase this to **9 shared families involving18 of59 native test rows**. Thus ID-level grouping alone is insufficient. This is a file-based overlap observation, not an allegation about any unpublished training study. All16 proposed families avoid the native test after these joins.

The original XLSX, CSVs and any mirrors must not be concatenated as independent sources. Strongly related variants remain grouped even where a copied suffix makes one version sound more consequential.

## 3. Rubric mapping and disposition

Original Low/Medium/High/Urgent labels are preserved as source metadata only. No source label, category, department or aspect label supplies an unstated academic consequence. Proposed targets use actual Complaint_Description under Rubric v2.1: routine/planning/minor without current meaningful impact -> Low; recoverable current academic problem -> Moderate; explicit substantial/repeated/escalating/unresolved academic impact, major requirements or consequential blocker -> High.

Possible Urgent remains separately reviewable metadata, never a fourth model class. Source Urgent is not copied into it or automatically collapsed into High. A source Urgent result-access complaint is proposed Low because it describes a retrospective one-day delay without ongoing harm; the substantial Wi-Fi academic-disruption case is proposed High based on explicit impact, not its source Urgent label.

| Grouped-family disposition | Families | CSV member rows | Workbook member rows |
| --- | ---: | ---: | ---: |
| Low | 2 | 8 | 8 |
| Moderate | 12 | 42 | 42 |
| High | 2 | 8 | 8 |
| Needs Review | 21 | 62 | 81 |
| Exclude | 136 | 212 | 257 |

Only one selected representative per eligible family is proposed:2 Low +12 Moderate +2 High =16. The58 member rows of those families are not58 independent candidates and have not all received proposed per-record labels. Family status in all-records.audit.csv denotes review-pool membership, not ground truth for every variant. There are21 Needs Review/deferred families and136 excluded families. The21 include ambiguous text, withheld native-test families and workbook-only candidates pending source-scope confirmation.

Academic membership alone does not guarantee utility: unqualified-teacher assertions, thesis-supervisor frustration, general research-facility aspirations and other vague concerns lack explicit academic-consequence detail. Technical/administrative/infrastructure records are retained only where the actual description connects the problem to study, attendance, lectures or labs. Finance source333 is a narrow exception because clearance delay explicitly precedes registration; general payment failures, penalties, refunds and deadline wording without academic consequences are excluded/deferred. Safety/harassment and unrelated comfort/service requests remain outside the priority training pool.

## 4. Exact recommended source records

All labels below are AI-assisted proposals, not human ground truth. Source descriptions and original labels remain intact in the ignored review-only JSONL.

| Source ID | Category | Source Severity | Proposed priority | Public-text rationale |
| --- | --- | --- | --- | --- |
| 9 | Administrative | Medium | Moderate | Current loud conversation in the library explicitly prevents study/concentration; severe accumulated consequences are not stated. |
| 10 | Academic | High | Moderate | The academic adviser is persistently unavailable; a major requirement, failure or progression consequence is not explicitly blocked. |
| 12 | Infrastructure | Medium | Moderate | Lift queues explicitly make timely class attendance difficult; no substantial accumulated academic loss is stated. |
| 27 | Technical | High | Moderate | Poor projector output explicitly affects several lectures; the text does not establish substantial learning loss or failed major assessments. |
| 29 | Technical | High | Moderate | Faulty classroom connections explicitly consume lecture time; the amount or severe accumulated consequence is not established. |
| 36 | Infrastructure | Urgent | High | Repeated disconnections are explicitly described as severely disrupting academic activities, research and online learning, making the study environment ineffective. |
| 54 | Technical | Medium | Moderate | Inaudible instructor speech in large classrooms is a current access-to-instruction problem; no major accumulated consequence is explicit. |
| 62 | Academic | Medium | Low | A planning proposal moves an extracurricular event away from assessment-heavy weeks; no actual missed requirement, failed assessment or current academic loss is stated. |
| 63 | Academic | High | High | A named course repeatedly ends significantly earlier than its allocated instructional time, explicitly establishing recurring substantial loss of instruction. |
| 66 | Technical | Urgent | Low | A retrospective one-day result-viewing delay is described; no ongoing access problem, missed requirement or progression consequence is stated. |
| 67 | Academic | Medium | Moderate | Students without project groups currently suffer from group-formation problems; no failed major deliverable or completion risk is explicit. |
| 71 | Academic | Medium | Moderate | Recurring self-selected project-group conflicts are a current participation problem; no substantial failed requirements or completion consequences are explicit. |
| 72 | Academic | High | Moderate | Uneven quiz difficulty presents a current assessment-fairness problem; own failed assessments or severe accumulated academic loss are not stated. |
| 73 | Academic | High | Moderate | Unequal quiz resources explicitly leave some students struggling; repeated major assessment failures or progression risk are not stated. |
| 308 | Infrastructure | High | Moderate | Power interruptions explicitly occur during lab sessions; duration, failed major work and severe accumulated consequences are not stated. |
| 333 | Finance | Medium | Moderate | Delayed fee clearance is explicitly connected to registration, making this a direct academic-administration exception to unrelated-finance exclusion; no actual denied registration or severe cutoff consequence is stated. |

Two High proposals require particular human confirmation:36 explicitly describes recurring severe disruption to academic/research/online-learning activities;63 explicitly describes recurrent significantly shortened instruction. Repetition or frustration alone was not treated as High. These are general academic-impact examples, not proof of the student-level assessment-failure/progression construct.

## 5. Does this fill IHEC academic-failure/progression gaps?

**No verified new repeated-failed-assessment, multiple-missing-major-requirement or explicit graduation/progression-blocker subset was established.** The improvement-exam policy request does not state a personally failed exam. Quiz difficulty, quiz/lecture mismatch and unequal resources are not evidence of repeated failed major assessments. Thesis-supervisor frustration does not state a blocked milestone. The registration-clearance sentence supports an ordinary-delay Moderate proposal, not invented inability to progress.

Useful complement: current project-group participation problems, quiz fairness/resource concerns, actual class/lab/study disruption, a planning request and a minor retrospective access issue. This broadens IHEC beyond mostly administrative/access templates, but does not solve its important missing High-boundary coverage.

| Topic/wording search (overlapping) | CSV rows | Workbook rows |
| --- | ---: | ---: |
| exams quizzes | 27 | 32 |
| assignments projects | 4 | 4 |
| attendance instruction | 36 | 38 |
| thesis capstone | 1 | 4 |
| graduation completion | 0 | 0 |
| enrollment registration | 1 | 1 |
| clearance | 1 | 1 |
| explicit failed assessment wording | 0 | 0 |
| explicit missed assignment wording | 0 | 0 |

These are lexical coverage indicators, not severity annotations. Neither0 keyword matches nor a few mentions establish comprehensive semantic absence/presence; the conclusion also uses record-level reading of the academic and directly relevant service descriptions. No missing counterpart was fabricated.

## 6. Protected-source and cross-public screening

| Protected comparison source | Records |
| --- | ---: |
| DEV60 | 60 |
| REV90 | 90 |
| FT3_270 | 270 |
| FT2_public79 | 79 |
| stanford.test | 2932 |
| stanford.validation | 2933 |
| upenn.external-evaluation | 3496 |

All 58 source-family member rows behind the16 proposed representatives were compared, not just their chosen wording. Exact/normalized/transitive character5-gram Jaccard>=0.85 and the extra existing DEV60>=0.50 threshold found0 protected lexical matches/blocked families. All protected inputs were read for leakage screening/hashes only; no model was loaded, no predictions/metrics were computed, and no protected concern text or case IDs were exported.

Nine selected records share broad topic/state signatures with protected-domain material. This is a review alert, not proof of derivation or a semantic-clearance certificate. No external translation or embedding model was used. Human semantic/origin review remains mandatory for all candidates, including those with no lexical alert. No protected text generated or rewrote a public example.

The72 IHEC proposals and16 new proposals have 0 exact/normalized/0.85 cross-public-source lexical groups. Broad cross-language topic/state overlaps are separately listed for 1 records; they do not prove that independent publications are translations/paraphrases of each other. Bilingual semantic grouping remains a human gate. The IHEC artifacts and labels were not modified.

No registered future local final cohort or matching CONSULTA-final file was found in the available workflow/Downloads filename inventory. Its absence is not a passed check. When available, complete leakage-only protection before registration; never score it or transform its text into training examples here. Existing Stanford validation/test and UPenn were read only as screening material.

## 7. Combined-candidate recommendation

| Review pool | Low | Moderate | High | Total |
| --- | ---: | ---: | ---: | ---: |
| Existing IHEC proposals | 11 | 53 | 8 | 72 |
| University Students Complaints proposals | 2 | 12 | 2 | 16 |
| Combined review universe | 13 | 65 | 10 | 88 |

**Recommended maximum combined public training pool:50 after human review and semantic deduplication, one original record per distinct retained family.** This preserves the earlier small-public-pool cap rather than expanding quantities merely because another source is available. Prioritize the16 English source IDs above for complementary academic content, then up to34 reviewed IHEC records emphasizing consequential completion/assessment blockers, recoverable administration/access and routine Low. Review can reject or merge records; no forced quotas or accepted final50 were chosen.

IHEC High-proposal priorities for review (source IDs, not automatic acceptances): BIMA-0008, BKP-3037, PERPUS-0748, PERPUS-2192, PERPUS-1765, PERPUS-0854, ULT-0078, ULT-0131. Retain their existing origin/semantic-review warnings and confirm actual consequence versus boilerplate. Remaining IHEC choices should be based on independent scenario diversity and approved text-level labels, not source priority, DEV60 error templates or class quotas.

The combined-review-index.csv references all88 public proposals without changing either source. It is an audit/reviewer index, not a concatenated accepted training set, split, FT-5 manifest or model-selection dataset. Human-approved/registered training quantity remains0.

## 8. Preservation, review gate and execution

Before registration, research-team reviewers must approve each label from the actual source text, confirm current/substantial versus hypothetical/resolved impact, verify English/institutional meaning and privacy, adjudicate paraphrase families/source provenance, resolve overlap alerts and complete any available final-cohort protection. The claimed real-world origin and existing Severity annotation do not replace this work.

All 379 historical input/source hashes match the preservation snapshot, including v1/prior experiments, DEV60 and the complete IHEC audit/candidates. All five downloaded-file hashes match. Existing checkpoints, manifests, reports, protocols, local-validation, application/database/configuration, Cardiff sentiment, model_spec and production priority behavior remain unchanged. No MySQL/SQLite connection, model inference, scoring, training, augmentation or final-test access occurred.

A draft public annotation used source8 for the library-noise rationale; source reconciliation identified source9 as the correct record. The first draft is preserved in review-draft-source-id-correction/, with its hashes and explanation in source-id-correction.json. The final review corrects only that public ID association; no concern was rewritten and no protected text informed the correction. Final16 text/hash/label-rationale associations were checked against source descriptions. Screening was recomputed after correction; no model evaluation was involved.

New source files only under tools/concern-ai/priority-model-v2/student-complaints-public-audit/: fetch_sources.py, audit.py, review_and_screen.py, report.py and this report. Raw CSV/XLSX/docs, family maps/catalogs/merges, draft/final review records, leakage evidence, combined recommendation/index, source inventory, verification summary and completion manifest are under ignored .tmp/priority-model-v2/student-complaints-public-audit/. No downloaded dataset text/weights were added to source paths.

Exact principal commands (PowerShell, repository root):

```powershell
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/student-complaints-public-audit/fetch_sources.py
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/student-complaints-public-audit/audit.py
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/student-complaints-public-audit/review_and_screen.py
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/student-complaints-public-audit/report.py
```

The source download used approved network escalation and executed no downloaded code. Standard-library XML/CSV parsing, declared/expanded family and split checks, candidate original-text hashes, count reconciliation and protected-source preservation passed. The public review script ran once for the preserved draft and once for the corrected final audit; no classifier or evaluation run occurred.

Stop after the audit and recommendation. No FT-5 training, registration, final pool, splits, synthetic generation or integration is authorized by these outputs.
