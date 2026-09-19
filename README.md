# CONSULTA.AI 3.0 — development

This is the active version-3.0 development branch, starting from the preserved v2.0.1 milestone (approximately 60% by a planning estimate). The readiness target is September 20, 2026, before Dean checking starts September 21. The folder name is a target, not a measured completion percentage. See [the readiness checklist](docs/READINESS_PLAN.md) for tested milestones and remaining work.

The local 2.0 milestone remains in `90 Percent Development/Consulta.AI` on port 8001. The older folder named `version 2.0` is a separate historical MySQL baseline. See [version handoff](docs/VERSION_HANDOFF.md).

## Open this copy

Run **start-consulta-development.bat**, then open **http://127.0.0.1:8002**. The older `start-consulta-demo.bat` filename also starts this development copy.

The launcher checks that the application uses its own `database/database.sqlite`, private storage, and `consulta30_session` cookie before starting. It does not reset, migrate, or reseed records. Install PHP dependencies with Composer. Browser OCR assets are bundled; no frontend build or MySQL service is needed for this copy.

The preserved version 2.0 folder uses port 8000 and its original MySQL connection. Its machine-specific database recovery notes remain local and are not setup instructions for this release.

## Fresh source checkout

Requires PHP 8.3+ with SQLite, DOM/XML, XMLWriter, Zip, mbstring and OpenSSL, plus Composer. Start with a new, empty checkout; existing working databases must never be reset or reseeded.

1. Run `composer install`.
2. Copy `.env.example` to a new `.env` and run `php artisan key:generate`.
3. Create an empty `database/database.sqlite`, then run `php artisan migrate --seed` for fictional demonstration accounts.
4. On Windows run `start-consulta-development.bat`. Otherwise use `php artisan serve --host=127.0.0.1 --port=8002`; appointment reminders require a separate local scheduler.

No application key, database, saved OCR draft, session, log or private backup is included in Git. Seeded accounts are fictional demonstration data.

## Demonstration accounts

All demo passwords are `password123`.

| Role | Email |
| --- | --- |
| Student | student@consulta.ai |
| Faculty | faculty@consulta.ai |
| Dean | dean@consulta.ai |
| Guidance / SAO | guidance@consulta.ai |
| Administrator | admin@consulta.ai |

## Navigation and presentation

The landing page contains the system overview, explanations, and a 49-screen walkthrough using fictional records. Select **Page walkthrough**, or **System guide** from the signed-in sidebar. All other pages use concise headings, controls, record content, and necessary status/error messages. Their records remain protected by role and ownership.

- Student → **Study-load OCR → Try the sample** reads the fictional image automatically. Uploaded images require **Read image**.
- Student → **Verified study load** shows current institutionally verified enrollment.
- Student → **New consultation request** uses exact academic-term/EDP/instructor assignments for subject concerns. Office concerns require an active designated recipient.
- Faculty → **Request queue** handles assessment review and appointment proposals.
- Staff → **Cases / Referrals** contains records allowed for the signed-in office and recipient.
- Authorized staff → **Case → Action plans → New action plan → Publish to student** creates a manual plan with dated tasks. Staff record task outcomes or cancel a plan while retaining its history.
- Student → **Case history → Case → Action plans → Acknowledge plan** records receipt of published instructions. Private drafts and staff results remain hidden.
- Faculty → **Appointment schedule → Save attendance** records completed/no-show after a confirmed meeting ends. Authorized staff can close or reopen a case with a reason under **Case documentation**, with dated **Case activity**.
- Administrator → **Academic routing** maintains terms, subjects, class offerings, instructors, and verified enrollment.
- Administrator → **Audit logs** filters recorded actions by account and Philippine calendar date. Schedule inputs and displays use Philippine time (UTC+8).
- Faculty / Dean / Guidance / Administrator → **Reports → From / To → Apply dates → Download Excel** filters the report and exports aggregate totals. Staff case analytics follow full-case permissions; Administrator reports and every workbook contain aggregate data only.
- Every role → **Notifications** shows a private inbox with unread filters, delivery/read times and links to permitted records. The launcher starts a local reminder worker for confirmed appointments within 24 hours.

## OCR and sample materials

The connected OCR engine is **Tesseract.js**, with local runtime assets. It reads printed English JPG/PNG/WebP images up to 8 MB and 24 megapixels, with up to 40 subject rows. TrOCR, handwriting, direct PDF intake, and official-form accuracy evaluation are pending. A PDF page can be tested as a clear screenshot.

Compare **Alex Sample / 20000001 / BSIT** and subjects **IT311, IT312, GE107**, correct any extracted values, confirm review, and save/reopen or download the private draft. The image stays in the browser. Extracted text is sent to this application for parsing and draft storage. A draft never changes verified enrollment or faculty routing.

Official forms are unavailable. Samples are fictional and informed by public institutional references; they are not official UC/UCLM templates. See [sample policy](docs/SAMPLE_DOCUMENT_POLICY.md), [OCR checklist](docs/OCR_TEST_CHECKLIST.md), and [OCR handoff](docs/OCR_HANDOFF.md).

## Verification and continuity

Automated checks use SQLite in memory, separate from this copy's demonstration database and version 2.0's MySQL database. Browser evidence uses another disposable SQLite database and private storage. Never aim fixture scripts, resets, or seed commands at working records.

Latest completed milestone, September 19: **261 tests / 2,395 assertions passed**, including **38 action-plan tests / 349 assertions**. Manual plans now support private drafts, explicit publication, student acknowledgment, Philippine due dates, staff-recorded task completion/cancellation, protected history and generic notifications/audit. Case closure is blocked while a plan remains unfinished; cancelling an appointment preserves the open case when its plan still needs work. Old-page revision checks protect plan changes.

The real browser workflow across roles, all 49 fictional walkthrough captures, actual sample OCR and landing checks passed. Evidence is under workspace-root `.tmp/action-plans-browser-20260919/results/`; see [action-plan handoff](docs/ACTION_PLAN_HANDOFF.md) and [interface evidence](docs/INTERFACE_HANDOFF.md). The guarded development upgrade added two plan tables after backup `storage/app/private/development-backups/before-migration-20260919-044355-e4e9e8.sqlite`. All 18 existing core record counts and appointment instants remained unchanged. Version 2.0/MySQL remains preserved.

Previous reports milestone, September 19: **223 tests / 2,046 assertions passed**. Reports support Philippine calendar date filters, daily totals and Excel downloads for Faculty, Dean, Guidance/SAO and Administrator. Cases are counted by opening date with their current status; referrals are counted by sent date. Staff case analytics exclude cases available only through limited referral access. No database migration was needed for reports.

All 49 fictional walkthrough pages, actual sample OCR and landing checks passed again; the four report screenshots were recaptured after spacing changes. Browser checks covered all four report roles, date filtering, daily totals, empty periods, reset, downloads and export audit entries. Five downloaded workbooks independently passed openpyxl checks for valid counts and absence of formulas or private identifiers. Evidence is under workspace-root `.tmp/reports-browser-20260918/results/`; see [interface evidence](docs/INTERFACE_HANDOFF.md). The earlier **204 tests / 1,719 assertions** milestone remains documented in the [time](docs/TIME_HANDOFF.md), [audit](docs/AUDIT_HANDOFF.md) and [proposal revision](docs/PROPOSAL_VERSION_HANDOFF.md) handoffs.

Run the suite from this directory with `php artisan test`. Use the actual PHP executable when the local wrapper cannot pass command arguments correctly. Development startup isolation can be checked separately with `php tools/verify-development.php`.

Read root `PROJECT_CONTEXT.md`, [READINESS_PLAN.md](docs/READINESS_PLAN.md), and [MANUSCRIPT_SCOPE_BASELINE.md](docs/MANUSCRIPT_SCOPE_BASELINE.md) when resuming. The manual action-plan milestone is verified; automated task reminders, AI-generated plan suggestions, scheduled follow-up/repeated meetings, concurrent-load evaluation, remaining office workflows and recovery/verification remain pending. The 90% target is not verified. Existing notifications and appointment reminders are local and in-app only; email/SMS/push and a deployed scheduler are pending. Appointment instants remain UTC in storage and display as Philippine time. Outdated appointment or plan pages must refresh before responding. Current concern classification is rules-based and requires human review.
