# Office workflow handoff

Updated September 20, 2026. R19 manual office workflows are implemented, verified and applied to the version 3.0 working copy on port8002. This is a tested feature milestone, not completion of all 3.0 or institutional acceptance.

## Implemented behavior

Dean decisions record an approval, decline or request for clarification with a private reason. Guidance interventions record support or planned follow-up; follow-up requires a date and a private completion result. Records support drafts, corrections, publication and reasoned cancellation. Published content is immutable, and cancellation preserves published history and any prior completion result.

Private office content and separately entered student/staff summaries are encrypted at rest. Students receive only an explicitly published student summary for their own case. Eligible case staff or the exact referring staff member receive only the published staff summary. Full private access remains with the authorized office or exact named referral recipient; accepting a limited referral does not grant full access to the originating case.

Required revisions reject stale edits and actions. Current accounts, roles, case permissions and referral state are rechecked under transaction locks. Unfinished office records block case closure and completion of their linked referral. Appointment cancellation preserves a case that still has unfinished office work. Changes create generic transactional audit/notification entries without copying private notes or summaries into them.

SQLite guards preserve record identity and history, including explicit-primary-key and implicit-context replacement attempts. One unfinished record is allowed per case, record type and referral context. Exact field and access rules are in [OFFICE_WORKFLOW_CONTRACT.md](OFFICE_WORKFLOW_CONTRACT.md).

## Navigation and human testing

- Dean → Cases → select a case → Office records → New Dean decision.
- Guidance / SAO → assigned case, or accept an incoming referral and open its case → Office records → New intervention.
- Save a draft and confirm it is absent from Student and Faculty views. Publish distinct student/staff messages and compare those accounts.
- Complete a planned follow-up with a private result; check that the linked referral can then be finished. Test stale tabs and preserved cancellation history.
- Use [DEMONSTRATION_CHECKLIST.md](DEMONSTRATION_CHECKLIST.md) for the full rehearsal. Human acceptance remains unchecked.

Working pages contain headings, controls and required status only. The landing page and README include explanations and fictional screenshots.

## Verification

**Full isolated suite: 324 tests / 2,855 assertions passed.** Focused runs passed OfficeRecordTest (38 tests / 263 assertions) and OfficeLifecycleTest (25 tests / 197 assertions). Eight additional UI rendering/privacy checks passed.

Real browser checks passed five-role sign-in, private-draft withholding, Dean edit/publication, separate summary sharing, cancellation history, accepted limited Guidance referral work, referral-closure guards, follow-up completion, stale-tab rejection and read-only resolved-referral history. No browser errors, failed responses or external requests were recorded.

All 49 fictional walkthrough pages, actual sample OCR and desktop/mobile checks passed. Four case screenshots were refreshed to show the office records. The landing gallery passed image loading, navigation, keyboard zoom/Escape/focus, mobile and no-script checks. Public images were captured from a clean fictional fixture after clearing the private-marker mutation scenario.

The actual working application on8002 passed five-role sign-in/navigation, separate-session checks and student sample OCR. Dean office controls were visible. No case records or saved OCR drafts were modified by this smoke check. The disposable port8368 server was stopped after verifying its process identity; both working apps on8001/8002 still returned HTTP200. The 3.0 reminder worker recorded a successful tick at 01:30 UTC (09:30 Philippine time).

Local evidence in the enclosing workspace:

- `.tmp/office-workflow-browser-20260920/results/phpunit-results.json`
- `results/office-browser-results.json`, `capture-results.json`, `office-capture-results.json`, `actual-ocr-extraction.json`, `landing-results.json`, `working-smoke.json` under the same folder.
- `.tmp/office-ui-20260920/results.json`.
- Focused results in this app's ignored `storage/testing-office-backend/results.json` and `storage/testing-office-integration/results.json`.

Earlier pause/quota notes and failed browser selector logs are historical. Final verification above completed after the user resumed.

## Working migration and recovery

The guarded development upgrader backed up the existing 3.0 database, then applied only the additive office-record migration. All 18 core table counts and appointment instants remained unchanged. No working database was reset, reseeded or replaced.

Backup: `storage/app/private/development-backups/before-migration-20260920-012108-60baae.sqlite`. Migration evidence: `.tmp/office-workflow-browser-20260920/results/working-upgrade.txt`. Current schema has 24 application tables plus migration bookkeeping, eight applied migrations and ten SQLite triggers.

A subsequent consistent snapshot was restored to a separate new scratch file. Source stability, schema/content hashes, file bytes, integrity and foreign-key checks all passed. Evidence: `.tmp/office-workflow-browser-20260920/recovery-result-20260920-012330-3cad8a62.json`. The working database and environment configuration were unchanged. No existing encrypted records were available to test key recovery. Private filesystem drafts, offsite recovery and production recovery remain unverified. Keep recovery material outside Git.

## Limits and next requirements

Records are authored by authorized staff. No TrOCR, RoBERTa, LLM or Whisper integration was added; current study-load OCR remains Tesseract.js. Automatic aftercare/task reminders and repeated appointment scheduling remain pending. Official forms, clinical protocols and institution-specific approval rules are not confirmed; original fictional samples and references are recorded in [SAMPLE_DOCUMENT_POLICY.md](SAMPLE_DOCUMENT_POLICY.md).

The current development database remains isolated SQLite. MySQL is the intended project database, but equivalent guard behavior must be validated separately before changing the connection. Concurrent-load, production deployment, human rehearsal and adviser acceptance remain open. Preserve both older working copies.
