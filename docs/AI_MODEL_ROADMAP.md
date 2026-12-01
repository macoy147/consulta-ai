# AI model implementation roadmap

## November 13, 2026: frozen priority backend

Priority classification now has a separate optional backend integration of the frozen Qwen3 4B + hybrid v0.2 Rubric v2.1 method. Its held-out Final90 result is82/90 (91.111111%) on that cohort; no evaluation was rerun during integration. Four new model smoke cases and actual backend/API storage/review passed, followed by151 isolated PHP regression tests/1,391 assertions,6 Python tests and a separate real-backend test/21 assertions. Original model/prompt/schema/decisions and frozen evaluation evidence remain unchanged.

The backend exposes protected Faculty analysis, retrieval and explicit validation/override with encrypted provenance and a separate Possible Urgent flag. Initial routing and category/sentiment previews remain separate. UI integration, backed-up working-MySQL migration/enablement, browser acceptance and deployment capacity checks remain pending; the new module defaults disabled. Current working MySQL is retained. See [PRIORITY_AI_HANDOFF.md](PRIORITY_AI_HANDOFF.md). Historical SQLite descriptions below do not describe the current database. No additional AI module was started.

## September24 implementation update

Reviewed Student image/PDF import now verifies enrollment only after exact academic matching and explicit institutional-source attestation; personal OCR drafts remain unverified. The corresponding Faculty teaching-assignment import has passed application, native MySQL, browser and preservation checks and is deployed in the local working app. Its four provenance columns reuse the existing assignment table. See [OCR_IMPORT_HANDOFF.md](OCR_IMPORT_HANDOFF.md) and [TEACHING_LOAD_IMPORT_HANDOFF.md](TEACHING_LOAD_IMPORT_HANDOFF.md).

Actual MySQL8.0.46 compatibility now has named regression, preservation and concurrency evidence in [MYSQL_COMPATIBILITY_HANDOFF.md](MYSQL_COMPATIBILITY_HANDOFF.md). Working version3.0 retains its isolatedSQLite configuration; no conversion occurred. Request clarification, per-student advisers and Faculty initiation are implemented workflows. Faculty-authored category previews omit Student sentiment and its priority contribution. Faculty TrOCR now has a separate image-processing profile with measured table improvements and unresolved name/ID errors; its latest integrated browser evidence is tracked in [TROCR_HANDOFF.md](TROCR_HANDOFF.md). Recorded English WAV transcription is now integrated for the current Faculty case owner and completed-meeting provider, with actual model evidence and explicit review; working/browser acceptance is tracked in [TRANSCRIPTION_HANDOFF.md](TRANSCRIPTION_HANDOFF.md). Reliable summaries, live/multi-speaker transcription, retrieval and representative evaluation remain open. Older planning checklists and comparison snapshots retain their original status dates.

Updated September 21, 2026. This roadmap connects the latest manuscript recommendations to actual implementation, review and evaluation work in version 3.0. The current model work is local concern classification and sentiment support. Completion depends on real inference, application behavior and representative evaluation; a downloaded model or a passing mock test alone is insufficient.

## Source and authority

Primary source: `Main Capstone ConsultAI/manuscript pdf's/new ver partial 2/I_O Requiem - CONSULTA.AI_ AN INTELLIGENT STUDENT-FACULTY CONSULTATION, ADVISING, and CASE MANAGEMENT SYSTEM.docx`.

Source sections are **SUPPORTING AI TECHNOLOGY RECOMMENDATION**, **3. MAIN AI / LLM / GPT MODEL LIST FOR CONSULTA.AI**, **4. FEATURE-TO-MODEL MAPPING FOR CONSULTA.AI**, **5. RECOMMENDED AI IMPLEMENTATION WORKFLOW**, and **6. IMPORTANT AI LIMITATIONS AND SAFETY RULES**. The source hash, paragraph-anchor convention and comparison with partial 1 are in [MANUSCRIPT_SCOPE_BASELINE.md](MANUSCRIPT_SCOPE_BASELINE.md). All `P2 p...` references below use that convention; they are not page numbers.

The manuscript retains older TrOCR/RoBERTa/Whisper requirements beside its newer model alternatives. This roadmap records the difference without asserting that either passage received adviser approval. Embedded programmer notes, schema examples and conversational recommendations are proposals, not instructions to change the database or buy services.

## Current foundation

The application already supports manual consultation requests, verified academic routing, appointment handling, case notes, referrals, staff-written action plans and office records, notifications, audits and aggregate reports. Those workflows provide permissions and human review controls that model features must preserve.

Initial intake uses keyword-based `AutomatedTriageService`, with pending assessment records and staff validation. Local mDeBERTa and XLM-RoBERTa now provide an optional, transient faculty review preview, verified with actual inference, browser review/correction/save and permission tests. Initial routing stays rule-based. Multilingual errors, provisional thresholds and missing institutional validation are recorded in [CONCERN_AI_HANDOFF.md](CONCERN_AI_HANDOFF.md).

Standard/Tesseract reads images and selected PDF pages into private student/faculty review drafts. Optional TrOCR runs locally; the Faculty profile improves tested table recognition, while names and IDs still need correction. Student preprocessing is unchanged. Recognition alone grants no enrollment, faculty assignment or availability; separate Admin-reviewed imports verify enrollment and teaching assignments after exact matching and institutional-source review. See [OCR_PDF_HANDOFF.md](OCR_PDF_HANDOFF.md), [TROCR_HANDOFF.md](TROCR_HANDOFF.md) and [TEACHING_LOAD_IMPORT_HANDOFF.md](TEACHING_LOAD_IMPORT_HANDOFF.md).

Laravel remains the main application. MySQL remains the intended project database; compatibility has been tested separately on actual MySQL8, while the active 3.0 copy retains its own SQLite runtime. AI work does not require a framework or database switch, a working database reset, or extra tables merely because a model is added.

## Model and feature mapping

| Feature | Manuscript proposal and anchor | Status and remaining work |
| --- | --- | --- |
| Concern category suggestion | `MoritzLaurer/mDeBERTa-v3-base-xnli-multilingual-nli-2mil7`; **3.3**, P2 p19137–19175; review flow p19618–19632. | Local faculty preview implemented and workflow-tested. Uncertain output requires manual selection; category/language errors and representative institutional evaluation remain unresolved. No automatic model-based routing. |
| Sentiment support for priority | `cardiffnlp/twitter-xlm-roberta-base-sentiment` plus rules/history/recurrence; **3.4**, p19184–19235; review flow p19634–19649. | Local sentiment preview and provisional scoped-history score implemented. Ambiguous sentiment is labeled uncertain. Institutionally approved weights/thresholds, language validation and stored model-score history remain pending. No diagnosis or automatic urgency decision. |
| Structured consultation summary | OpenAI GPT or Google Gemini with structured output; **3.1**, **3.2**, **3.12** and **5.3**, p19050–19128, p19442–19461, p19651–19665. | No usable summary feature. Experimental local Qwen 1.5B/4B selectors, an all-source note organizer and a whole-note event/state candidate failed semantic evaluation. The latter passed structure on 4/4 development examples but preserved meaning on only 2/4, including actor, negation and disputed-attendance errors; its six heldout examples remain unused. Integration remains disabled; typed case notes remain manual. See SESSION_SUMMARY_HANDOFF.md. |
| Intervention suggestions | GPT/Gemini with rules and similar-case retrieval; feature mapping p19518–19529. | Not implemented. Existing action plans are authored by staff. Restrict source context and require staff selection/editing before publication. |
| Follow-up recommendations | Rules first, optional LLM explanation; feature mapping p19534–19545. | Not implemented as an automated recommendation pipeline. Existing manual follow-up dates and appointment reminders do not complete this feature. |
| Transcription | Google Cloud Speech-to-Text or OpenAI speech models; **3.5**, **3.6**, **5.5**, p19247–19290 and p19684–19699. Older architecture still names Whisper/WhisperX at p788. | Local pinned Whisper-base implements bounded English recorded-WAV preview with uploader permission attestation, completed-provider authorization, private temporary audio cleanup and explicit review/append/separate note save. Actual integration/acceptance evidence is in TRANSCRIPTION_HANDOFF.md. Live capture, alignment, diarization, independently collected consent and representative language evaluation remain unimplemented or unverified. |
| OCR | Google Cloud Vision or Tesseract; **3.7**, **3.8**, **5.4**, p19299–19345 and p19667–19682. Older TrOCR availability requirement remains at p3932. | Standard and optional local TrOCR support images/selected PDF pages, with measured recognition limits. Dedicated Faculty preprocessing improves tested tables. Separate Admin-reviewed Student/Faculty imports are implemented with exact academic matching and institutional-source attestation. Official-form evaluation remains open. Cloud OCR is an optional alternative, not configured. |
| Similar-case retrieval and semantic search | `text-embedding-3-small` or `sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2`; **3.9–3.10**, p19350–19399. | Not integrated. Dense MiniLM failed intent ranking and latency. A separate fixed MiniLM/BM25 hybrid stopped at neutral performance testing: its final4-thread/batch32 queries took20.159–22.048seconds against a15-second limit. No hybrid relevance run or approved threshold exists;48 heldout queries remain unused. Only authorized concern titles/text were proposed inputs, excluding notes and office records. See RETRIEVAL_HANDOFF.md. |
| AI trend grouping | Embeddings with clustering/statistics; feature mapping p19550–19561. | Not implemented. Existing charts summarize recorded categories/statuses; they do not demonstrate learned topic discovery. |
| Evaluation baseline | TF-IDF plus Logistic Regression; **3.11**, p19404–19437. | Optional and untrained. Needs labeled examples and a held-out comparison with both keyword rules and the transformer candidate. |
| Administrative FAQ assistant | GPT/Gemini with FAQ retrieval; feature mapping p19598–19609. | Optional and not implemented. Limit answers to approved procedures; exclude private cases and final academic, counseling or disciplinary decisions. |

The provider and model names above identify manuscript proposals. They are not assertions of current API availability, cost, supported languages or measured local accuracy. Exact cloud models and current provider requirements must be verified when that feature is selected.

## First implementation milestone local classification and sentiment

- [ ] Pin exact model revisions and dependencies, verify downloaded files and licenses, and keep model weights/runtime caches out of source control. Record separate category and sentiment model identities.
- [ ] Run bounded real inference through an isolated local Python process/service. Validate input length, output shape, labels and finite scores; enforce timeout/concurrency limits and release resources on failure.
- [ ] Define the mapping from the manuscript's eight candidate categories to existing request types and concern categories. Preserve verified subject-to-instructor routing and current role permissions. A model label must not select a confidential recipient or grant case access.
- [ ] Distinguish model output, keyword fallback, unavailability and rejected/low-confidence results. Never present fallback output as successful transformer inference. Keep manual submission/review available when the model fails.
- [ ] Store or display a pending suggestion with model/revision, input identity or hash, suggested category/sentiment, scores and a bounded explanation. Keep the reviewed decision, reviewer and review time distinguishable; avoid recording raw private narratives in general logs.
- [ ] Test authorized acceptance, correction and rejection. Reject wrong-role, unrelated-case and outdated review actions. No model output should automatically publish a note, create a referral, alter verified enrollment or finalize a staff decision.
- [ ] Exercise the real browser workflow from concern submission to staff review, including unavailable models, timeout, malformed responses and the manual path. Preserve existing student/faculty/Dean/Guidance access boundaries.
- [ ] Run the application regression suite against an isolated database and record actual-model evidence separately from simulated process tests. Do not use passing mock tests as an accuracy claim.

These checks remain open in this planning snapshot. The implementation handoff should record which checks actually pass before changing the feature status.

## Evaluation before relying on suggestions

Create a reviewed set of fictional or properly authorized/de-identified local concerns covering English, Filipino, Cebuano and mixed-language text. Include negation, quoted statements, third-person reports, ambiguous categories, misspellings, empty/noisy input and concerns outside the intended scope. Keep examples used to tune labels or prompts separate from the final evaluation set.

Measure category results per class and language, including a confusion matrix, precision/recall and macro F1. Record abstentions, fallback frequency, latency and hardware separately. Review sentiment errors independently from category errors. A model-card language claim or an uncalibrated confidence score does not establish suitability for Cebuano consultation text.

Priority evaluation needs human-reviewed labels and explicit evidence rules. P2 p19214–19223 proposes 40/25/20/15 component weights and example score bands; do not adopt those numbers as validated risk thresholds. First define which history and recurrence information the current role may access, how missing data is represented, and how Low/Moderate/High maps to the application's Low/Normal/High/Urgent vocabulary. Preserve explicit urgent indicators for prompt human review; a neutral sentiment prediction must not suppress them. Sentiment alone must not create a diagnosis or determine a referral.

Document disagreements and limitations rather than optimizing to a few hand-picked examples. An operational integration milestone and an accuracy evaluation are separate deliverables.

## Subsequent work

1. **Private summary drafts:** select one LLM provider, establish an input/output schema, supply only authorized case context, and check summaries against their notes/transcript. Preserve source facts, uncertainty and explicit staff approval. Handle refusals, invalid JSON, timeout and quotas with a manual path. Cloud configuration requires an account and authorized credentials, service availability/quota and any applicable billing; no credential is assumed present.
2. **Audio to reviewed transcript:** settle the scope conflict between older real-time Whisper/WhisperX requirements and the new optional cloud transcription flow. Add recording/upload consent, file/type/duration limits, temporary private storage, cleanup and retention rules. Check speaker attribution and mixed-language errors before allowing the transcript to support an approved summary. A recording UI alone does not establish transcription.
3. **Interventions and follow-up:** begin with transparent rules and staff-editable suggestions based on permitted records. Keep factual evidence distinguishable from generated recommendations. Publish only through the existing authorized action-plan or office-record workflow; test edits, rejection and history.
4. **Retrieval and trend grouping:** choose one local or cloud embedding route after the source corpus and visibility rules are defined. Filter retrieval by permission before providing material to a model; exclude hidden case narratives from administrative aggregates. Reuse existing storage where suitable and propose an additive schema change only when the design requires one. PostgreSQL/vector-database notes in the manuscript do not authorize replacing the project database.
5. **OCR completion:** evaluate official forms when available and broaden capture-condition coverage. Correct faculty TrOCR accuracy or clearly retain Standard as the usable reader. Implement a separate authorized review/import boundary for any future verified schedules and conflict-aware availability; an unverified OCR draft must never silently become an official teaching assignment.
6. **Optional comparison and FAQ work:** train the TF-IDF baseline only when an appropriate labeled dataset exists. Add an administrative FAQ assistant only against approved reference material with a clear unavailable/manual path. Neither is required merely because it appears as an alternative in the appended notes.

## Completion evidence

A model feature is ready to report as implemented only when its actual engine runs, its inputs/outputs and failure paths are bounded, its review permissions work, its private data handling is verified, and its recorded tests cover the full user workflow. Accuracy claims must identify the evaluation set and unresolved errors. Public descriptions should state the actual engine and capability; planning progress belongs in internal handoffs.

Model integration does not by itself finish the wider capstone. Official-form validation, verified academic import, production operation, MySQL compatibility, institutional acceptance and any unreconciled manuscript requirements remain separate work.
