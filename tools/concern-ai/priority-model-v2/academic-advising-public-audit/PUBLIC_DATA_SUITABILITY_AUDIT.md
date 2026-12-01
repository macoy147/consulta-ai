# Academic Advising Chatbot public-data suitability audit

Audit date: November 11, 2026 (Asia/Manila). **Suitability: NO for the requested missing High / Moderate-versus-High boundary objective.** The source supplies mostly synthetic Indonesian advising/intent questions, not verified real student incident messages. It contributes0 explicit High candidate families and does not solve the High-data problem. No new source record is recommended for the current FT-5 pool.

Eight current-problem Moderate families are retained as auxiliary audit references only. Routine Low mappings and ambiguous/high-topic policy questions are documented, but are not additions to the existing88 public proposals. No training data was registered, no examples generated/translated and no model loaded or scored.

## 1. Exact source, version, provenance and license

Primary source: [Dataset for an Academic Advising Chatbot](https://zenodo.org/records/23657403), DOI [10.5281/zenodo.23657403](https://doi.org/10.5281/zenodo.23657403). Published2026-10-26. The public landing page displaysv1. API metadata has no separate version string; its version relation is index0/is_last=true under parent record23657402. The exact audited record is23657403, not an unpinned latest-version URL. API snapshot hash and all file hashes below bind the retrieved revision.

Creators in record metadata: Maznah, Fina; Indrawan, Wisnu. Readme credits Fina Zaimah Maznah and Wisnu Indrawan, Universitas Esa Unggul, Jakarta, Indonesia (Industrial/Mechanical Engineering). License in the public record API: CC BY4.0. Retain author/title/DOI/license attribution and disclose derived grouping/proposed labels. No independent authorship/rights certification is inferred from the license declaration.

Record-created timestamp: `2026-10-26T06:41:10.199510+00:00`; record-updated timestamp: `2026-10-26T06:41:46.257345+00:00`. In-domain created_at values all read2026-03-31; that is a synthetic data-creation field, not proof of a real student event date.

| Download | Rows | SHA-256 | Published MD5 / local MD5 |
| --- | ---: | --- | --- |
| `metadata\zenodo-record.json` | n/a | `ca4180efac4571a322fde0b6dba595b61b56e1d5af49dc9e0a322a32438f8d8e` | `77a6fba7d1c7b8cd9b121526f124fc0b` |
| `source\dataset_ood.csv` | 60 | `63ca17a4ac40a1bf84d6eed044aaab0d893b91c5193f0b6ae02eaa211b08be06` | `2dcb11ecee1f353ccae570b1be026054` |
| `source\dataset_intent.csv` | 900 | `d8dc3e7c4c60b0481512473cf59794353f49337f62ebd19e5cb208b6bbd6cf7a` | `f74a1a43d56bc6cc9cb8ebacf68cb5e5` |
| `source\dataset_near_ood.csv` | 120 | `b036ac47fbed354ba5854813770c9265de1aee6923db2964d956a29a1c19292b` | `6ddd2afc0c5c35699313dce659c396fa` |
| `source\readme.txt` | n/a | `c4c52e1dccde53c8dd2174bf17bef2b4349a8481cc932b641a827391c9c0ac64` | `436530fd214df0ea4b66e12a0cfde100` |

All four downloadable file MD5 values match the Zenodo-published checksums. Source-inventory CSV/JSON includes exact URLs/bytes/checksums. The fifth hashed file is the public record API snapshot. Downloaded public files were read only; no external code was downloaded/executed.

**Provenance:** all900 in-domain rows have source=synthetic_kaprodi_ti, explicitly defined in the readme as synthetic questions addressed to the head of Industrial Engineering. They comprise300 base questions with two designated paraphrases each. Human versus LLM authorship/generation method, original seed lineage, annotator sign-off and priority-label validation are not documented. The other180 near-/far-OOD questions do not include source/author fields; their per-record origin is not established. Do not call them real merely because they lack the synthetic tag. No parallel translations are supplied; no Cebuano-English or Taglish records were established.

No privacy/deidentification, consent, PII-screening or real-message collection procedure is stated in the provided readme/API. The public author contact is not a student identifier and was not used as input. Synthetic provenance is not a privacy certification. Verified real student messages:0 established by the available documentation, rather than a claim that undocumented origins are known to be fictitious.

## 2. Actual potential model input and schema

| File | Rows | Available fields |
| --- | ---: | --- |
| `dataset_intent.csv` | 900 | id, base_id, variant, intent, text, lang, source, created_at |
| `dataset_near_ood.csv` | 120 | text, category |
| `dataset_ood.csv` | 60 | text, category |

**Only text is a potential concern input.** intent/category/base_id/variant/lang/source/created_at are labels/provenance/grouping metadata. The12 intents are advising topics, not Low/Moderate/High. The10 near-OOD and7 far-OOD categories indicate topic/domain status, not faculty priority. No assistant-response field, conversation-turn log, priority severity ground truth or separate escalation labels are present.

No intent names, category descriptions, generated explanations or metadata were concatenated into student text. No query was completed with inferred consequences or rewritten/translated into English/Cebuano-English/Taglish. Original text is preserved unchanged in any auxiliary reference. All1080 text fields are nonblank and CSV parsing passed.

## 3. Source-level rubric proposals and candidate distinction

Record-level inspection covered all300 base questions and all180 near-/far-OOD inputs. The600 explicitly labeled paraphrases are source-family variants, not extra independent annotation targets. Proposed labels are AI-assisted and human-unverified. Conditional, routine-policy and planned-activity questions do not assert that their possible academic harm has happened. Ambiguous occurrence/severity cases remain Needs Review.

| Audit proposal | Canonical source anchors | Conservative families |
| --- | ---: | ---: |
| Low | 403 | 383 |
| Moderate | 14 | 8 |
| High | 0 | 0 |
| Needs Review | 11 | 11 |
| Exclude | 52 | 52 |

The480 canonical anchors are300 base questions +180 OOD inputs. Family labels apply to a single unchanged representative for audit purposes, not a claim of human annotation for all generated variants. **Proposed auxiliary candidate families:8 Moderate,0 High. Recommended additions to the current FT-5 training pool:0 Low/0 Moderate/0 High.** The383 Low families are classified routine questions, not a recommendation to flood the pool with Low synthetic FAQs.

The11 Needs Review families include unclear actual occurrence, a not-yet-passed laboratory with unspecified progression/recovery, possible inactive/dropout or academic-warning status, possible thesis-contact problems, a disputed cheating accusation and content-free pleas. The52 Exclude families concern weather, health, entertainment, generic technology/services/navigation/noise rather than explicit academic-priority concerns. The source category alone did not assign any priority.

| Auxiliary representative | Proposed | Source-based rationale |
| --- | --- | --- |
| `0006-0` | Moderate | Actual late registration after a system error, without stated progression denial or major cutoff consequence. |
| `0007-0` | Moderate | Actual omitted registration approval step; recovery procedure requested and no severe consequence stated. |
| `0008-0` | Moderate | Already-submitted course plan remains unapproved, without explicit severe consequence. An adviser is currently difficult to contact for course-plan approval; no consequential cutoff is stated. |
| `0018-0` | Moderate | Current timetable collision is stated, without denial of a major assessment or progression. Current collision between two course timetables; no severe accumulated consequence is explicit. Class change is requested because of an existing timetable collision; no severe consequence stated. The chosen class conflicts with another compulsory course; no explicit inability to progress is established. Ongoing old-cohort/new-curriculum timetable clashes, without substantial accumulated loss stated. An already-submitted course plan has an actual timetable clash and revision is requested. |
| `0081-0` | Moderate | The current class is full and an alternative is being sought; no explicit completion risk. |
| `0136-0` | Moderate | Current laboratory/work timetable collision, with alternatives requested and no major consequence stated. |
| `0281-0` | Moderate | A grade remains missing beyond the input date, without explicit graduation/progression consequence. |
| `dataset_near_ood.csv:9` | Moderate | An actual converted grade is missing from the transcript; no severe consequence is stated. |

These examples describe ordinary course-plan delay, a timetable collision, a laboratory/work scheduling conflict and missing grades/conversion entries. They largely overlap constructs already covered by IHEC. They lack a verified corresponding set of severe actual High outcomes. Near-OOD row8 is grade-conversion information currently missing from a transcript; row58 is a disputed accusation without a stated sanction and remains Needs Review.

Possible Urgent remains separate metadata, never a fourth classifier class. Words urgent/deadline or mentions of next-day weather do not establish an active mandatory academic blocker. No escalation ground truth was invented.

## 4. Missing High cases: exact supported family counts

| Required actual High construct | Distinct qualifying candidate families |
| --- | ---: |
| Repeated assessment failure | 0 |
| Multiple missing major requirements | 0 |
| Academic probation / explicit failure risk | 0 |
| Actual progression blockage | 0 |
| Actual graduation / clearance blockage | 0 |
| Actual thesis / capstone blockage | 0 |
| Unresolved substantial difficulty after previous help | 0 |
| Same-/next-day active mandatory academic blocker | 0 |

Likewise no explicit multiple-major-assessment-failure, repeated project/thesis rejection, accumulated-absence-with-major-consequence or actual internship/placement blocker was established. No corresponding text unambiguously combines an actually failed single assessment with an available recovery route; the laboratory-not-passed query lacks that context and is not forced into Moderate or High. Attendance/task-lateness examples are generally conditional policy questions, not established missed-work events.

Examples of why keywords were not counted:0001 asks what credit limit applies if GPA is below2.5, not about an explicit probation/failure incident.0259/0261 ask conditional inactive/dropout-warning questions.0263 asks whether a support program exists for students at risk, not that the speaker is actually at risk.0195 asks a conditional supervisor-contact escalation procedure without blocked defense or prior unsuccessful help.0228 asks whether graduation is possible if a grade is missing;0240 asks what to do if transcript data is wrong before graduation. Deadline-based approval questions0025/0115 do not establish actual consequential denial. None was transformed into a new High training concern.

## 5. Duplication, paraphrases and independent-family limitations

| Measurement | Count |
| --- | ---: |
| Surface records | 1080 |
| Exact unique texts | 1080 |
| NFKC/casefold/whitespace-normalized unique texts | 1080 |
| Declared in-domain base-question groups | 300 |
| Declared generated/paraphrase variants beyond bases | 600 |
| Near-/far-OOD inputs without declared grouping IDs | 180 |
| Canonical anchors before extra grouping | 480 |
| Conservative operational question families | 454 |
| Auxiliary Moderate candidate families | 8 |
| Recommended new High / current FT-5 additions | 0 |

Removing generic address/greeting prefixes in memory yields853 distinct strings and227 duplicate groups containing454 rows. This normalization is for duplicate search only; candidate text is never rewritten. Char5-gram Jaccard>=0.85 after greeting removal produces75 additional near edges, mostly within declared base families. Base_id always keeps its three paraphrases together.

An initial pass produced479 components after joining the same current timetable-collision question across two base IDs. A preserved follow-up adds explicit conservative source-template joins: maximum-credit queries with changed conditions, course prerequisites with changed names, semester-required/elective lists, specialization recommendation slots, related current class-collision procedure phrasings and the approval-delay/contact family. Final454 families retain at most one original representative each. Initial pass artifacts remain in audit-initial-family-pass/.

**454 is a reproducible conservative question-family proxy, not454 verified independent student incidents.** Further semantic review may merge other routine questions. No translation variants were established; all900 language tags are Indonesian and the180 untagged items read as Indonesian benchmark questions. The absence of exact duplicates does not make600 declared paraphrases independent.

## 6. Leakage-only protection

| Protected source | Rows |
| --- | ---: |
| DEV60 | 60 |
| REV90 | 90 |
| FT3_270 | 270 |
| FT2_public79 | 79 |
| stanford.test | 2932 |
| stanford.validation | 2933 |
| upenn.external-evaluation | 3496 |

All1080 raw source texts across454 families were screened, including all paraphrase variants and ambiguous/high-topic questions. Exact/normalized/transitive char5-gram>=0.85 plus the existing DEV60>=0.50 threshold found 0 protected lexical-match families. No protected concern text or case IDs was exported, translated, paraphrased or used to author a public example.

Broad bilingual/multilingual topic/state screening flagged 3 auxiliary families. Such alerts are not proof of derivation; absence is not a semantic-independence certificate. The source has 0 exact/normalized/0.85 cross-public groups with the prior88 public proposals. No semantic model or external translation was used; human semantic/origin review remains unpassed.

No registered future final cohort was available in the existing workflow. Its future leakage-only screen remains pending, not passed. The existing Stanford validation/test and UPenn files were read as screening material only. No trained model, inference, metrics, checkpoint selection or test evaluation was run.

## 7. Combined public-data recommendation

| Current review universe | Low | Moderate | High | Total |
| --- | ---: | ---: | ---: | ---: |
| Existing IHEC | 11 | 53 | 8 | 72 |
| Existing University Students Complaints | 2 | 12 | 2 | 16 |
| Recommended addition from this source | 0 | 0 | 0 | 0 |
| Unchanged combined proposal universe | 13 | 65 | 10 | 88 |

**Do not proceed toward FT-5 on the strength of this source.** It adds no meaningful actual High-case family and does not supply the missing Moderate/High contrast pairs. The eight optional current-problem references are not added to, registered with or represented as improvements to the existing pool. Their synthetic/undocumented origin and already-covered administrative constructs do not justify another run.

Keep the previously recommended maximum at50 reviewed/deduplicated public examples for any later separately justified/authorized experiment. A provisional ceiling of10 Low /30 Moderate /10 High is numerically possible from the prior88 proposals, but is not a selected set, quota, accepted composition or frozen FT-5 configuration. All10 existing High proposals still require approval/semantic grouping and do not collectively establish the missing repeated-failure construct. Use fewer if review rejects them; never fill a High quota by relabeling a hypothetical or duplicating a scenario.

More independently originated High-focused data is still needed: actual repeated assessment failures, accumulated major loss, blocked progression/completion or unresolved substantial impact after help, with corresponding recoverable Moderate contrasts. The dataset does not establish Cebuano-English/Taglish transfer quality. Human meaning, priority, provenance, semantic grouping/privacy review and any future-final protection must precede registration. Human-approved training quantity remains0.

## 8. Preservation and reproducibility

All 417 historical input/source hashes match their snapshots, including v1/prior model artifacts, DEV60 and both prior public audits/proposal files. The previous72/16 candidate files and88-universe counts were not modified. All five downloaded snapshot/file hashes and four public MD5 checksums match. Strict parsing,1080/480/454 count reconciliation, family membership and eight auxiliary text hashes passed.

Only tools/concern-ai/priority-model-v2/academic-advising-public-audit/ source/report files and ignored .tmp/priority-model-v2/academic-advising-public-audit/ artifacts were created. New source files: fetch_sources.py, audit.py, screen_and_report.py and this report. All public CSV/readme/API snapshots, initial/final grouping evidence, anchor proposals, auxiliary review-only JSONL, source inventory, screening, combined recommendation and completion manifest remain ignored.

No model training/loading/scoring, new training registration, synthetic generation, translation, threshold tuning, application/database/configuration changes or final-cohort use occurred. Laravel, working MySQL/SQLite, production priority behavior, workers, model_spec, Cardiff sentiment, frozen checkpoints/reports and local-validation remain untouched.

Exact principal commands, PowerShell from repository root:

```powershell
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/academic-advising-public-audit/fetch_sources.py
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/academic-advising-public-audit/audit.py
& './.tmp/priority-model-experiment/venv/Scripts/python.exe' -B tools/concern-ai/priority-model-v2/academic-advising-public-audit/screen_and_report.py
```

The public-only download used approved network escalation; no remote code ran. The audit ran for the preserved initial family pass and again after documenting extra source-template joins; this is duplicate analysis, not model scoring/tuning. No parsing, checksum or preservation failure occurred. The API version-string omission is explicitly qualified above rather than silently repaired.

Stop after this audit. No FT-5 run or application integration follows.
