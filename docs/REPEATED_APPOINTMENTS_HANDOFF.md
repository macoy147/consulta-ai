# Repeated consultation appointments

Updated September 21, 2026. **Implemented and verified in active version3.0.** The guarded working upgrade is complete. This handoff supersedes the proposed status in REPEATED_APPOINTMENTS_DESIGN.md.

## Behavior

One consultation request retains one case with multiple numbered meetings. The case has an explicit current appointment. Rescheduling edits that current meeting; a follow-up creates the next meeting without altering previous schedules, attendance or student responses.

Assigned faculty use **Cases → case → Schedule follow-up** after a completed, missed or cancelled meeting. The case must be open and the original concern reviewed. A reason and a currently available time are required. Closed cases first require a reasoned reopening. Students respond through Appointments and can view their meeting history on the case.

A new meeting requires its own confirmation. Cancelling a follow-up keeps earlier consultation work and leaves the case open. Case closure still requires completed/cancelled plans and office work, resolved referrals and recorded attendance for a started confirmed meeting. Follow-up proposal and rescheduling retain the original request's review and first-meeting note.

The current appointment ID and its revision identify every case-level scheduling/status/reopening form. Both must match the locked state. An older meeting's revision cannot authorize changes to a newer meeting with the same revision number. Routes targeting individual appointments reject non-current meeting IDs.

Only full case viewers receive meeting history. A limited referral recipient continues to receive permitted referral context and office work without the originating case's appointment history. Student activity omits staff reasons and private metadata. No office-calendar or faculty-originated intake scope is added.

## Data and integration

Migration `2026_09_21_000030_add_repeated_appointments.php` adds no table:

- `appointments.meeting_number`: positive, unique within the case.
- `consultation_cases.current_appointment_id`: unique nullable appointment pointer with a restrictive foreign key.
- Existing appointments become meeting1 and their case points to the same original row. IDs, prior fields and UTC times are preserved.
- Case and request current-appointment relations enforce matching case ownership. Separate ordered relations expose history.
- Lifecycle writes lock participants, request, case and all its meetings, reject inconsistent heads/non-current active meetings and advance the pointer atomically.
- Rollback refuses repeated or inconsistent history before changing the schema.

Reminders remain tied to a particular meeting and confirmation. Queued iteration and inbox access recheck the current head. Advancing a meeting does not resend unchanged plan/office reminders. Concern-history review still counts cases, while retaining prior missed meetings from permitted history. Initial concern analysis cannot become available again after a case acquires meeting history.

The local upgrade helper verifies a database backup before migration, every pre-existing application column/row afterward, original triggers, private OCR file hashes, appointment backfill and integrity/foreign keys. Working migrations must follow final isolated verification; no routine reset/reseed is permitted.

## Verification

- Core SQLite: 20 tests / 130 assertions passed after the follow-up reschedule note fix.
- HTTP workflows: 5 tests / 84 assertions passed for faculty proposal, student confirmation/history, exact head/revision validation, unavailable candidates, role/limited-referral boundaries and reopening.
- Consumer SQLite: 10 new tests / 47 assertions; surrounding concern/aftercare regression56/332 passed.
- Final restricted MariaDB10.4.32 core/consumer tests passed30/177; native record guards passed10/104 in their own process.
- Six actual two-process races passed: duplicate case proposal, shared provider, shared student, and availability/class/term changes committed while writers waited. The first shared-provider race exposed an old repeatable-read snapshot; scheduling writes now use current shared reads. Both workers were observed waiting on participant locks before release. See tools/repeated-appointments/README.md for the failure, correction and bounded evidence.
- Populated SQLite and MariaDB migration probes preserved27tables, original values, UTC times and encrypted fixture content. Existing history triggers were retained. Null-owner preflight and missing/non-one/repeated-history rollback controls refused before DDL. A singleton rollback retained original values.
- Final full isolated SQLite regression passed **524 tests / 4,477 assertions** after the concurrency correction. The final null-owner preflight was separately checked on both engines and core20/130 rerun successfully.
- Actual browser8375 passed9checks with13fictional captures and zero JavaScript errors, external requests or server errors. Attendance, follow-up, confirmation, rescheduling, replacement, reconfirmation, task-gated closure and final closure preserved the first meeting byte-for-byte. Stale-head forms, unrelated faculty and limited referral access were denied; mobile tables stayed contained.
- Fresh recovery preparation/restoration passed after migration000030 in `.tmp/recovery-20260921/run-190834-839da6e9/`:27tables, original values/schema, bytes, UTC, two private files, current/previous keys, integrity and foreign keys. Its missing-file/key controls passed. Earlier actual restart evidence remains separately identified in RECOVERY_REHEARSAL_HANDOFF.md.

## Working upgrade

Applied000020 and000030 after verified private backup `storage/app/private/development-backups/before-migration-20260921-111824-241b34.sqlite`. All26pre-existing non-migration tables retained their original columns/row values; all18corecounts, appointment instants and10existing triggers were unchanged. The OCR directory contained0saved files. Backfill, integrity and foreign-key checks passed; the adjacent verification JSON records the result. No reset/reseed occurred and no table was added.

Working8002 restarted with its own database/storage/cookie and the tested upload limits. Five-role sign-in/navigation across14pages and actual fictional sample OCR passed with no case/draft saves, JavaScript errors or external requests. Development reminder wrapper and scheduler were running after restart. The current process IDs belong in PROJECT_CONTEXT.md and must be verified before reuse.

Tools and private evidence are documented in `tools/repeated-appointments/`, workspace-root `.tmp/repeated-preparation-20260921/`, `.tmp/repeated-appointments-consumers-20260921/` and `.tmp/repeated-browser-20260921/`. Do not publish fixture credentials, keys, databases or raw private records.

## Remaining boundaries

This feature is manual scheduling with conflict checks and staff/student agreement. It does not supply generated follow-up advice, automatic acceptance, recurring calendar rules, office-provider calendars, transcript/summary generation or adviser acceptance. The six controlled MariaDB races do not establish MySQL8 compatibility or production load capacity.
