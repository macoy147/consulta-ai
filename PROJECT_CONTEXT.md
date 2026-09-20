# CONSULTA.AI version checkpoint

Updated September 20, 2026.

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
