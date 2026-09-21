# Manuscript scope baseline

September21 PDF clarification: the latest DOCX's literature-review section **OCR for Administrative Automation and Scheduling** mentions scanned files, PDFs and images. Figure22 describes student study-load and faculty teaching-load uploads without explicitly listing accepted extensions in that passage. PDF report exports elsewhere are separate from OCR input. Current OCR accepts JPG/PNG/WebP and selected pages from PDFs; verified academic import remains separate.

## Newer OCR reference — September21, 2026

Read-only content review of `Main Capstone ConsultAI/manuscript pdf's/new ver partial 1/IORequiem CONSULTAAI (for Oral Defense).docx` supersedes the older PDF for the OCR scope checked here. **AI System Architecture/Figure22** specifies TrOCR for student study-load and faculty teaching-load extraction. **Manage Profile/Figure26, steps3.2–3.5** lists student ID, subjects, codes, weekdays and times, a retry on unreadable input, human verification, availability/conflict analysis and verified schedule storage. **System Functions, itemD** also specifies faculty teaching-load TrOCR. **Process Registration/Figure24** narrates OCR-assisted intake, although its detailed steps focus on credential registration. This is a focused OCR review, not an audit of every requirement or an assertion of adviser approval.

Current implementation supports student Standard/TrOCR review drafts and faculty Standard review drafts, including PDF page intake. Faculty TrOCR accuracy, registration integration and promotion into verified schedules/availability remain unfinished. Optional TrOCR's measured errors require human correction; its availability does not establish full compliance with Figures22/26. The September16 PDF audit below remains historical context for unreviewed sections.

Reviewed: 2026-09-16. Read-only review; the manuscript was not edited.

## Source and authority

The current non-archived manuscript location contains one PDF:

`Main Capstone ConsultAI/manuscript pdf's/new ver/LIKERT-SCALE-CONNECTED-UPDATED-ToC-I_O-Requiem-CONSULTA-2.pdf`

It has 164 PDF pages. Local modification time is 2026-08-23 11:26:19; internal creation/modification metadata records 2026-07-15. These dates identify the file and do not prove adviser approval. The folder's older readme describes numbered partial folders, but none remain in this current manuscript directory. The former `partial 9` path in PROJECT_CONTEXT is a historical reference, not the current file location.

Use this PDF, the user's later decisions, and the agreed five-role workflow as the provisional development baseline. No adviser acceptance checklist or approved percentage rubric was found. A requirement appearing in the PDF is not evidence that it has been implemented. The separate folder's name is a target, not a completed percentage.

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
| D | Parse faculty teaching-load schedules using TrOCR and populate non-overlapping availability | Current student-only Tesseract OCR does not complete this requirement. |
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

The user's later implementation decision selected study-load OCR first and allows clearly labeled samples while official forms are unavailable. Existing OCR uses real Tesseract.js recognition. Earlier project continuity notes treat TrOCR as a possible later model. Therefore model selection is an explicit manuscript/implementation alignment item: do not rename Tesseract as TrOCR, claim the manuscript's named pipelines are complete, or assume the manuscript model wording has been formally revised.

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
