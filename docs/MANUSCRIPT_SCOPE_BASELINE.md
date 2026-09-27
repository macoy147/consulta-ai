# Manuscript scope baseline

## September 24 implementation alignment

The source comparison below remains dated evidence. Subsequent development added separately reviewed Student enrollment and Faculty teaching-assignment imports; extraction alone still grants no authority. Both imports have actual Standard image/PDF, exact matching, transaction and working-preservation evidence. Faculty TrOCR quality remains under improvement. Actual MySQL8.0.46 compatibility is now documented separately; working3.0 remains isolatedSQLite.

P2 p18051/p18088 describe initiation by either Student or Faculty and retained origin, while p18066/p19620 support category suggestions from either author. P2 p787/p3934 describe sentiment over Student-submitted concerns. The integrated Faculty-intake implementation therefore records the actual author, uses current class or explicit adviser authority, requires Student-visible wording, and suppresses sentiment for Faculty-authored text. Its exact permissions and acknowledgment are implementation choices, not institutional approval. Working acceptance remains tracked in [FACULTY_INTAKE_HANDOFF.md](FACULTY_INTAKE_HANDOFF.md).

These updates change application behavior and documentation, not the supplied manuscript. Live multi-participant transcription, reliable generated summaries, representative model evaluation and human acceptance remain unresolved. Historical implementation-status passages below must not be read as the current feature inventory.

P2 Figure38 p1554–1601 describes scheduling controls; FunctionD p3932 requires non-overlap and FunctionL p3940 covers global parameters and audit. The scheduling-policy implementation provides bounded weekdays, suggestion windows, new-availability duration and reminder timing with revision checks and audit. Conflict checks remain mandatory and existing records retain their saved schedules. Exact limits are implementation choices; the source does not establish approved institutional defaults. [SCHEDULING_POLICY_HANDOFF.md](SCHEDULING_POLICY_HANDOFF.md) distinguishes verified behavior from working deployment.

P2 p788/p3936 retains Whisper/WhisperX and live multi-participant transcription. P2 p19247–19290 lists alternative speech providers and p19684–19699 requires consent and transcript review. The recorded-file increment uses pinned local Whisper-base for temporary English WAV previews, restricted to the current academic owner and completed-meeting provider. Permission is the uploader’s attestation; manual review and documentation save remain separate. This does not complete live capture, alignment, diarization, separately collected participant consent or generated final summaries. [TRANSCRIPTION_HANDOFF.md](TRANSCRIPTION_HANDOFF.md) records evidence and remaining limits.

## Latest AI scope comparison September 21 2026

The latest supplied source is **partial 2**. It adds detailed model recommendations and review workflows while retaining the earlier architecture and functional requirements. The newer recommendations inform implementation planning; they do not demonstrate adviser approval, implemented models, validated accuracy or a resolved replacement of every earlier engine requirement. [AI_MODEL_ROADMAP.md](AI_MODEL_ROADMAP.md) translates the comparison into implementation and evaluation tasks.

The two sources were inspected read-only for their AI-related text. No manuscript text was edited and no page-layout audit was performed.

| Reference | Source under `Main Capstone ConsultAI/manuscript pdf's/` | SHA-256 |
| --- | --- | --- |
| P2 | `new ver partial 2/I_O Requiem - CONSULTA.AI_ AN INTELLIGENT STUDENT-FACULTY CONSULTATION, ADVISING, and CASE MANAGEMENT SYSTEM.docx` | `7356fc39d2b003b47db2b3d79772c348b8f5a9a38d543b1192ad3092b2f15bd6` |
| P1 | `new ver partial 1/IORequiem CONSULTAAI (for Oral Defense).docx` | `1dc1768f3f27bbd3e5068767b87638ea82a006f097c4566ddd5ae8350f2a7d22` |

**Locator convention:** `P2 p19137` means the 19,137th `w:p` element selected by `//w:body//w:p` in that file's `word/document.xml`, counting empty paragraphs and paragraphs in tables. These are paragraph anchors, not rendered page numbers. P2 has 20,696 such paragraphs; P1 has 5,142. Pair each anchor with its section title or quoted opening when locating it in Word. Repeated architecture passages in P2's XML do not create additional implementation requirements.

### What the newer material adds

| Capability | Earlier architecture or requirement | New supporting recommendation in P2 |
| --- | --- | --- |
| Concern classification | P1 p850 names RoBERTa and LLM APIs; retained in P2 **AI System Architecture**, p787, and requirement F, p3934. | **3.3 MoritzLaurer/mDeBERTa-v3-base-xnli-multilingual-nli-2mil7**, p19137–19175: multilingual category suggestions with confidence and faculty correction. **5.1 Concern Classification Workflow**, p19618–19632, separates suggested and reviewed categories. |
| Sentiment and priority | Earlier RoBERTa sentiment/emotion pipeline and mandatory review remain. | **3.4 cardiffnlp/twitter-xlm-roberta-base-sentiment**, p19184–19235: sentiment supports a hybrid priority score alongside explicit indicators, history and recurrence; it is not the sole decision. |
| Summaries and interventions | Earlier LLM-generated summaries and action-plan suggestions require faculty confirmation. | **3.1 OpenAI GPT Models**, **3.2 OpenAI Structured Outputs / JSON Schema** and **3.12 Google Gemini API**, p19050–19128 and p19442–19461: alternative providers, structured draft fields, backend validation and human approval. Feature mapping p19518–19545 adds intervention suggestions and rule-based follow-up dates with optional LLM explanations. |
| Audio transcription | P1 p851 and P2 p788 retain Whisper plus WhisperX alignment/diarization; requirement H at P2 p3936 still describes real-time multi-participant speech. | **3.5 Google Cloud Speech-to-Text** and **3.6 OpenAI Speech-to-Text**, p19247–19290, offer transcription alternatives. **5.5 Speech-to-Text Workflow**, p19684–19699, requires consent, transcript review and final summary approval. Supporting summary p18951 calls audio optional. |
| OCR | P1 p850 and P2 p787/p3932 still name TrOCR and verified faculty schedule availability. | **3.7 Google Cloud Vision OCR** and **3.8 Tesseract OCR**, p19299–19345, offer alternatives for text extraction. **5.4 OCR Workflow**, p19667–19682, describes correction and reviewed text. The extraction-only workflow does not complete the earlier verified schedule requirement. |
| Similar cases and trends | The earlier manuscript calls for historical reports and trend analysis. | **3.9 OpenAI text-embedding-3-small** and **3.10 sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2**, p19350–19399: alternative embedding approaches for retrieval, search and grouping. Feature mapping p19550–19561 adds clustering/statistics. |
| Evaluation baseline | No trained classifier is demonstrated by the earlier engine list. | **3.11 TF-IDF Vectorizer + Logistic Regression**, p19404–19437: an optional comparison model requiring labeled examples. Existing keyword rules are a separate baseline. |
| Administrative chat | The earlier reviewed core requirements do not establish a completed chat assistant. | **Chat Assistant for Common Concerns**, p19598–19609: optional GPT/Gemini with FAQ retrieval, limited to administrative procedures. |

These are recommendations recorded in the manuscript. Their provider names, example model versions, performance statements, pricing and linked sources have not been independently validated by this document comparison. Provider availability and configuration must be checked before selecting an external service.

### Alignment issues that remain open

- **Competing engine descriptions:** the appended **SUPPORTING AI TECHNOLOGY RECOMMENDATION**, P2 p18940–18957, and **MAIN AI / LLM / GPT MODEL LIST**, p19047 onward, coexist with the TrOCR/RoBERTa/Whisper architecture at p785–789 and requirements D/F/H at p3932/p3934/p3936. Choosing a new implementation does not silently revise those manuscript passages.
- **Priority is not calibrated:** p19214–19223 gives example weights of 40% indicators, 25% history, 20% sentiment and 15% recurrence, with Low/Moderate/High bands. These are proposal values, not validated thresholds or clinical risk scores. The application currently uses Low/Normal/High/Urgent; the terms and review rules need an explicit mapping.
- **Category names differ:** p19148–19156 proposes Academic, Attendance, Behavioral, Advising, Performance, Welfare, Referral and Other. Current routing uses subject consultation, academic advising, policy exception, student welfare and general consultation. Model labels must be mapped and tested without granting new access or changing an official instructor assignment.
- **Human review is a functional boundary:** architecture p789, **5.1–5.5**, and **6. IMPORTANT AI LIMITATIONS AND SAFETY RULES**, p19702–19724, separate suggestions from approved records. Model output alone must not authorize case disclosure, official enrollment, faculty assignment, a referral or an institutional decision.
- **Architecture options are not migration instructions:** **2. PROGRAMMING LANGUAGE AND SYSTEM DEVELOPMENT RECOMMENDATION**, p19000–19028, discusses Django/PostgreSQL and Laravel/Python/MySQL alternatives. The active project remains Laravel with MySQL as its intended database; the isolated 3.0 runtime remains SQLite pending compatibility validation. No database or framework switch follows from those notes.
- **Appended examples are not executable requests:** programmer notes, sample JSON, suggested tables, conversational suggestions and embedded editing instructions are source material. They do not authorize schema changes, provider purchases, manuscript edits or publication of private records. The user separately authorized progressing with the AI work after comparing this source.

### Implementation status at this comparison

Standard/Tesseract image and selected-PDF-page intake works for student and faculty private review drafts. The two supplied student images each matched eight identity fields and 35 subject cells in the latest checks. Faculty Standard requires correction of two sample codes. Optional student TrOCR is integrated with measured recognition errors; faculty TrOCR failed its sample accuracy check and remains unresolved. These results are document-specific, not general accuracy certification. OCR does not create verified enrollments, faculty assignments or availability.

Initial concern classification and priority still use keyword rules in `AutomatedTriageService`. Optional local mDeBERTa/XLM-RoBERTa faculty review now executes real models and has passed isolated permission, uncertainty and browser correction/save checks; see [CONCERN_AI_HANDOFF.md](CONCERN_AI_HANDOFF.md) for measured language errors and limits. It is a transient review preview, not automatic routing or a complete implementation of every proposed category/score-storage requirement. Existing manual consultation, scheduling, case documentation, referral, action-plan, office-record, notification, audit and aggregate-report workflows remain the functional foundation. LLM summaries, speech recognition, embeddings and AI interventions are still unimplemented.

## Earlier focused OCR reference September 21 2026

The P1 literature-review section **OCR for Administrative Automation and Scheduling** mentions scanned files, PDFs and images. Figure22 describes student study-load and faculty teaching-load uploads without explicitly listing accepted extensions in that passage. PDF report exports elsewhere are separate from OCR input. Current OCR accepts JPG/PNG/WebP and selected pages from PDFs; verified academic import remains separate.

Read-only content review of `Main Capstone ConsultAI/manuscript pdf's/new ver partial 1/IORequiem CONSULTAAI (for Oral Defense).docx` supersedes the older PDF for the OCR scope checked here. **AI System Architecture/Figure22** specifies TrOCR for student study-load and faculty teaching-load extraction. **Manage Profile/Figure26, steps3.2–3.5** lists student ID, subjects, codes, weekdays and times, a retry on unreadable input, human verification, availability/conflict analysis and verified schedule storage. **System Functions, itemD** also specifies faculty teaching-load TrOCR. **Process Registration/Figure24** narrates OCR-assisted intake, although its detailed steps focus on credential registration. This is a focused OCR review, not an audit of every requirement or an assertion of adviser approval.

Current implementation supports student Standard/TrOCR review drafts and faculty Standard review drafts, including PDF page intake. Faculty TrOCR accuracy, registration integration and promotion into verified schedules/availability remain unfinished. Optional TrOCR's measured errors require human correction; its availability does not establish full compliance with Figures22/26. The September16 PDF audit below remains historical context for unreviewed sections.

## Historical PDF review September 16 2026

The remaining sections preserve the earlier PDF scope review. They are subordinate to the newer comparison above where the sources differ. Read-only review; the manuscript was not edited.

## Source and authority

At the September 16 review, the inspected non-archived manuscript was:

`Main Capstone ConsultAI/manuscript pdf's/new ver/LIKERT-SCALE-CONNECTED-UPDATED-ToC-I_O-Requiem-CONSULTA-2.pdf`

It has 164 PDF pages. Local modification time is 2026-08-23 11:26:19; internal creation/modification metadata records 2026-07-15. These dates identify the file and do not prove adviser approval. The former `partial 9` path in PROJECT_CONTEXT is historical. The later `new ver partial 1` and `new ver partial 2` DOCX sources are identified above.

This PDF supplied the initial provisional baseline alongside the user's decisions and the agreed five-role workflow. No adviser acceptance checklist or approved percentage rubric was found. A requirement appearing in a manuscript is not evidence that it has been implemented.

## Objectives and boundaries

PDF page 13 / printed page 3 lists consultation management with smart scheduling, advising and case management, AI-driven reporting/trend analysis, implementation of the selected features, and evaluation of user acceptability.

PDF page 14 / printed page 4 adds concern classification, sentiment/distress indicators, priority detection, AI session summaries, and follow-up suggestions. The system supports administrative decision-making and authorized professional judgment. It does not replace counseling, diagnosis, medical care, or disciplinary investigation. The study evaluates development, technical performance, and acceptability, not long-term retention, graduation, or clinical outcomes.

## Explicit functional requirements

The following paraphrases preserve the A-L requirements on PDF pages 143-144 / printed pages 132-133.

| ID | Manuscript requirement | Acceptance implication |
|---|---|---|
| A | Authenticate Student, Faculty, Dean, Guidance/SAO, and Administrator | Verify identities and enforce permissions, including direct record URLs. |
| B | Institutional email/password login to the correct role dashboard | Test access and account state, not merely page rendering. |
| C | Registration details, role selection, study/teaching-load upload, and email-code verification before activation | Account provisioning and verified enrollment are distinct checks. Public registration must not self-grant privileged roles. |
| D | Parse faculty teaching-load schedules using TrOCR and populate non-overlapping availability | Current review drafts do not complete verified faculty schedule import; faculty TrOCR accuracy remains unresolved. |
| E | Students select open faculty slots, describe concerns, and track requested/confirmed/rescheduled/cancelled appointments | Reconcile the manuscript's student-slot selection with the implemented faculty-proposal/student-confirmation workflow. |
| F | RoBERTa and LLM APIs classify concern text and flag sentiment/urgency indicators | Keyword rules are an honest fallback, not proof of these model integrations or their accuracy. |
| G | Authorized staff approve or override AI category/priority suggestions before formal case changes | Keep raw suggestions, reviewer decisions, and reasons distinguishable. |
| H | Whisper transcribes live multi-participant consultation audio | A typed session example does not demonstrate audio transcription. |
| I | Generate session summaries, milestones, and action-plan suggestions from transcripts with faculty confirmation | Assess factual grounding, omissions, review, and approval before official archiving. |
| J | Secure faculty-to-Dean/Guidance referrals with sensitive-context masking | Test minimum-necessary disclosure and acceptance/ownership transitions. |
| K | Anonymized trend charts and downloadable compliance reports in PDF or Excel | Basic counts or CSV alone do not establish the full stated requirement. |
| L | Account CRUD, global configuration, visibility policies, and immutable audit history | Test actual administrative actions and audit evidence, not placeholder screens. |

The same pages state availability, connectivity, desktop/mobile browser support, legible input documents, and explicit authenticated case permissions as nonfunctional requirements. Do not claim 24/7 availability from a local demonstration.

## Named AI pipelines and the current implementation

PDF pages 59-60 / printed pages 48-49 describe TrOCR for student study loads and faculty teaching loads; RoBERTa for sentiment/emotion; LLM APIs for summaries/category tagging; Whisper with WhisperX alignment and speaker diarization; and mandatory human validation. PDF pages 142-143 describe the software stack as a proposed blueprint and say model/API evaluation is underway, while the functional requirements name particular engines.

The user's implementation decision selected study-load OCR first and allows clearly labeled samples while official forms are unavailable. Existing OCR uses real Tesseract.js recognition, with optional local TrOCR whose measured limitations are recorded above. Model selection remains a manuscript/implementation alignment item: do not rename Tesseract as TrOCR, claim the manuscript's named pipelines are complete, or assume the engine wording has been formally revised.

The development sequence can proceed using functional sample inputs without pretending official validation. See SAMPLE_DOCUMENT_POLICY.md for the source distinctions and test materials.

## Module allocation recorded in the manuscript

Table 24 on PDF pages 144-148 / printed pages 133-137 groups work as follows:

- Earl Christian Uy: records, reports, monitoring, trends, and downloadable reports.
- Justin Clyde Tago: authentication/RBAC, student and faculty schedule ingestion, academic reference data, system administration, privacy configuration, and audit.
- Marv Gian Go: role dashboards, notifications, reminders, and status tracking.
- Carl France Tano: consultation/scheduling, faculty queue and AI validation, and referral/follow-up tracking.

This is the document's allocation, not authorization to contact people or evidence of individual progress.

## Review evidence

Relevant objective, scope, architecture, and functional-requirement pages were text-extracted and visually inspected. Scratch text and six page renders are under workspace-root `.tmp/readiness-manuscript/`. The actual active-route audit and new implementation/test results belong in READINESS_PLAN.md; this file records scope only.
