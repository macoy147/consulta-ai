# Philippine-time scheduling handoff

Updated: 2026-09-18. Active development copy only.

## Implemented semantics

SchoolTime centralizes Asia/Manila calendar and clock handling. Availability, class timetable times, requested dates/times and inclusive term dates use Philippine local time. Appointment candidates use the local day, weekday and preferences; date-only fields are compared as calendar dates. Faculty Today uses local midnight boundaries converted to a half-open UTC interval.

App/database timezone remains UTC. Candidate instants are explicitly converted to UTC for appointment writes and overlap queries. Existing stored appointments are not shifted or rewritten. Appointment local accessors, active task-page timestamps and new reminder messages display Philippine time with concise labels. Candidate keys have a ph1 prefix so a form generated under the former UTC interpretation cannot silently select a different instant.

Replacement history formats BOTH previous and new schedules in Manila and records schedule_timezone. Existing history without this marker stays labeled UTC; it is not relabeled or backfilled. Existing stored notification text is retained. Date/time values supplied by OCR remain source text in unverified drafts.

## Tests and evidence

- Full isolated suite passed **192 tests / 1,588 assertions** after time and audit integration, then **204 tests / 1,719 assertions** after appointment revision protection.
- Nine SchoolTimeTest scenarios cover UTC midnight/local-date crossover, local candidate persistence, old candidate rejection, overlaps/adjacent slots, class/effective dates, Today bounds, preference validation, term boundaries, reminder storage/display/deduplication and replacement history across midnight.
- Bounded review found and fixed previous_schedule being labeled Philippine time while formatted from UTC. The new replacement regression verifies exact old/new clock values and unchanged UTC persistence.
- Browser evidence: workspace-root `.tmp/time-audit-browser-20260918/results/`. All 49 fictional task pages passed desktop/mobile widths, actual sample OCR and landing gallery checks. A real faculty proposal for September 22, 1:00 PM was displayed consistently and confirmed by the student; expected UTC is 05:00. The browser result does not itself read database values; automated tests verify actual persisted conversion.
- Five-role reminder/read/cancellation browser checks passed. The old disposable appointment expired during the interruption; only the fixture was refreshed and its obsolete sample reminders invalidated before the successful rerun.
- Mobile evidence screenshots disable animations to avoid capturing the responsive sidebar during its transition. Working pages have concise time labels; the full explanation is on the landing page.

## Data preservation and startup

The guarded development upgrade now hashes appointment IDs/start/end before and after migration as well as comparing all 18 core table counts. Both audit migrations preserved the counts and timestamp hashes, with backups:

- `storage/app/private/development-backups/before-migration-20260918-033225-2ab649.sqlite`
- `storage/app/private/development-backups/before-migration-20260918-104830-35eab3.sqlite`

No migration rewrites scheduling timestamps. The current database has 21 application tables plus Laravel migrations bookkeeping. Version 2.0/MySQL remains unchanged. App8001 returned HTTP200 after restart, and the hidden local reminder worker logged successful minute runs again.

## Remaining work

Proposal revision checking for old browser pages subsequently passed; see PROPOSAL_VERSION_HANDOFF.md. Its additive migration also preserved all core counts and appointment instants, backed up at `storage/app/private/development-backups/before-migration-20260918-110109-2ebd6c.sqlite`. The ph1 candidate prefix remains a separate timezone compatibility guard. Real concurrent-load testing, repeated appointments and deployed scheduler configuration remain open. Historical timestamps retain their existing UTC instant; if an earlier record was manually entered under an unintended convention, resolve it individually from authorized evidence instead of bulk-shifting the database.
