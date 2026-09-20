# CONSULTA.AI version checkpoint

Updated September 21, 2026.

## Latest: optional TrOCR student reader enabled

The optional local TrOCR reader now executes in working version3.0 on8002; Standard stays default. Actual model/browser sample, correction/save/reload/export, cancellation/error protection and mobile checks passed. Final full isolated suite: **345 tests /3,033 assertions**; **14 Python tests** passed. Working-app smoke passed both readers without saving drafts or writing academic/case records. The app launcher now sets per-app upload/request limits, and the model process has a bounded timeout with private image cleanup. Working server PID16608 started September21 07:12local.

Accuracy remains limited: on the real image TrOCR finds5rows, with32/35cells exact or34/35ignoringcase/whitespace; name, printed status and one subject code require correction. The fictional sample's ID also needs correction. Standard remains more accurate on the supplied image. No external inference API, Tesseract text fallback or expected-value substitution. See `docs/TROCR_HANDOFF.md` for evidence and `tools/trocr/README.md` for setup. README/landing/screenshot accurately describe the optional reader and temporary server upload. Model/runtime/private data are excluded from Git.

Faculty intake, registration integration, verified OCR schedule import, remaining AI models, broader accuracy/concurrency/MySQL validation and acceptance remain pending. The new DOCX OCR requirements were reviewed, not the entire manuscript. Earlier statements below about TrOCR being unfinished/disabled are historical.

## Latest: study-load OCR fix verified locally

The supplied portal study-load image now passes actual browser upload with all **8 student fields and 35 subject cells across 5 rows matching exactly**. The parser supports colonless metadata, parenthesized IDs, spaced/hyphenated subject codes, blank/L types and context-qualified room/course separation. Small screenshots receive bounded enlargement and high-quality smoothing. Malformed times retain the identifiable subject with a review warning instead of becoming silently truncated values or dropping the row.

Final isolated full suite: **344 tests / 3,014 assertions passed**, including 13 parser tests / 84 assertions. Original fictional sample workflow passed; an additional fictional portal layout passed recognition/review/save/reload/export with two whitespace corrections. Real image/output remain private under workspace-root `.tmp/portal-ocr-20260920/private/`; public-safe regression evidence is in its `results/` directory. The real draft was not saved. No working database changes were required. See docs/OCR_HANDOFF.md and docs/OCR_TEST_CHECKLIST.md.

Port8002 was restarted after its isolation guard passed; HTTP health and served updated script verified. This fix is local and unpublished alongside pre-existing unfinished TrOCR work. The new `new ver partial 1` manuscript DOCX was checked for OCR requirements: Figures22/26 explicitly require TrOCR plus verified scheduling integration. The working Standard/Tesseract draft reader does not fulfill that full pipeline. TrOCR actual browser verification and enablement remain pending.

The September20 notes below are historical where superseded by this checkpoint.

Old local milestone retirement is complete: the user deleted `90 Percent Development`, and filesystem absence was confirmed. Its source/private data/settings and six backups were archived and verified at this app's ignored `storage/app/private/development-backups/retired-90-percent-development-20260920-231119.zip` (347files, including bundled OCR assets). A consistent database snapshot is alongside it. The old8001server/reminderworker were stopped; active8002 still returnsHTTP200. Do not restart/recreate the retired copy. FrozenGitHubv2.0.1 and the older historical MySQL folder remain preserved.

Latest priority: the user asked to diagnose a groupmate's 25-table database concern and OCR failure before continuing model development. Current schema count is 24 application tables plus Laravel's migrations table. The groupmate's exact error/version and Try the sample result are pending. Standard OCR passed the complete isolated browser workflow again; all22 runtime asset checksums match. Original v2.0.0 omitted these assets, while v2.0.1/current3.0 include them; this is a possible cause, not a confirmed diagnosis.

Unpublished TrOCR implementation is saved locally and remains in progress. Focused Laravel tests passed17/198; a real local model benchmark ran, but the final full suite and end-to-end TrOCR browser verification are unfinished. Working TrOCR has not been enabled, and no new commit/push was made. See docs/TROCR_HANDOFF.md and root PROJECT_CONTEXT.md before resuming. The completed office milestone below remains the latest published release.

## Current development

Active application: this version 3.0 folder, branch `version-3.0`, http://127.0.0.1:8002. The user resumed development after the 2.0 documentation review. R19 manual Dean decisions and Guidance intervention/follow-up records are implemented, tested and applied to this working copy. Version 3.0 as a whole and the 90% readiness target are not complete or verified.

The latest full suite passed **324 tests / 2,855 assertions** on isolated SQLite. Five-role office browser checks, all 49 fictional walkthrough pages, actual sample OCR, the landing gallery and working-app sign-in/navigation passed. A backed-up additive migration preserved all 18 core table counts and appointment instants. There are eight applied migrations and 24 application tables plus migration bookkeeping.

A separate database snapshot/restore check passed integrity, foreign-key, schema and content checks. No working records were replaced. Existing encrypted-record recovery could not be exercised because no encrypted records were present; filesystem drafts, offsite recovery and production restoration remain unverified. Evidence and exact limits: [office handoff](docs/OFFICE_WORKFLOW_HANDOFF.md).

## Testing and next work

Use [the demonstration checklist](docs/DEMONSTRATION_CHECKLIST.md) for human testing. New features are in Dean → Cases → case → Office records, and Guidance / SAO → assigned case or accepted referral → Office records. Test draft privacy, separate student/staff messages, publication, follow-up completion, cancellation history and stale tabs. Browser automation passed these scenarios; the user's own rehearsal is still pending.

Remaining work includes the manuscript AI pipelines, repeated appointments, automatic task/aftercare reminders, account recovery and verification, MySQL guard compatibility, official-form evaluation, deployment/load testing and institutional acceptance. Track actual requirements in [READINESS_PLAN.md](docs/READINESS_PLAN.md); do not derive a completion percentage from test counts.

## Model status

- Current document recognition: **Tesseract.js 7.0.0**, student study-load image extraction with private, editable, unverified drafts.
- **TrOCR**: planned student/faculty load recognition, not integrated.
- **RoBERTa**: planned sentiment/emotion analysis for staff review, not integrated.
- **LLM APIs**: planned classification, summaries and action-plan suggestions, not integrated. Current classification is rule-based; plans and office records are staff-written.
- **Whisper / WhisperX**: planned transcription/alignment and speaker handling, not integrated.

Official forms are unavailable. Use the existing clearly fictional samples and institutional references in the sample policy; do not present placeholders as executing models or approved forms.

## Preserved versions and database isolation

The approximately 60% planning checkpoint became the preserved 2.0 milestone. Frozen `v2.0.1` remains `36e275ccbef297bd62ae962cf31bfa1b0160fe5a`. Branch `version-2.0` has documentation-only updates through `29ce3683c34a9d65efed93755e9c67c8c145d26a`. Do not rewrite tags or put new features in that branch or older folders.

This app has its own SQLite database, storage, primary encryption key and `consulta30_session` cookie. Prior decryption keys remain only in ignored local environment settings. The preserved local 2.0 milestone is the sibling `90 Percent Development/Consulta.AI` on port8001; the older `version 2.0/Consulta.AI` is the historical MySQL/port8000 copy.

**MySQL is the intended project database.** The current isolated local runtime remains SQLite. The README correction did not authorize or perform a database conversion; MySQL parity for the new guards remains pending. Never reset/reseed a working database for testing. Do not commit runtime records, credentials, keys, private drafts or recovery backups.

## Permanent presentation rules

Only the landing page contains the system overview, feature explanations and fictional screenshot walkthrough. Working pages retain concise headings, controls, record content and necessary status/errors without weakening permissions. README and product descriptions must read as standalone documentation, without conversation references, assistant-response wording or planning percentages.

See [VERSION_HANDOFF.md](docs/VERSION_HANDOFF.md) for isolation/release history and the enclosing capstone workspace's PROJECT_CONTEXT.md for historical decisions. Save meaningful progress and evidence before ending work because session usage may run out.
