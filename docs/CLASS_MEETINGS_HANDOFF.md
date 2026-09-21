# Multi-day class schedules

September 21, 2026. Implemented and verified; working migration000040 is applied. This is the academic schedule foundation for the proposed verified OCR import, not the import itself.

## Behavior and data

Administrator → Academic routing data → Classes & instructors accepts up to28explicit meeting blocks per EDP offering. Each block contains a weekday, start/end, room/link and delivery mode. Multiple days and adjacent same-day blocks are allowed; duplicate, overlapping, invalid or empty blocks are rejected. The editor preserves second-level clocks. Saving either the class or instructor requires the exact observed schedule revision.

Migration000040 adds `class_offering_meetings` and `class_offerings.schedule_revision`. Every original class receives exactly one meeting with its original schedule, room, mode and timestamps. Existing EDP/subject/term/enrollment/assignment identities remain unchanged. Legacy single-block fields are a projection of the first block; scheduling, availability, editing and display read the meeting relation. No model observer fabricates missing schedules.

Candidate scheduling and faculty availability check every applicable meeting. Missing/malformed active schedules require review. Inactive classes, dropped/unverified enrollment and out-of-date/inactive terms retain their existing exclusion rules. Recurring faculty availability still checks active future terms, matching the previous policy. Instructor overlap checks inspect all blocks in the selected term. Referenced offering identities remain fixed.

Rollback refuses any missing, non-one, divergent or multiple-block class before DDL. The old schema cannot represent additional meetings; use a forward correction once multi-day data exists.

## Verification

- Final combined isolated SQLite regression passed **580 tests / 4,757 assertions** after the booking guard and availability-message correction. Evidence: storage/testing-class-meetings-root-final/full-suite-final.xml. Earlier570/4709 is retained as pre-fix evidence.
- Final backend/availability SQLite41/221 and scheduling15/59 passed. Restricted native MariaDB focused56/280 and history guards10/105 passed; the guard fixture now asserts the28-table schema explicitly.
- Populated SQLite3.49.2 and MariaDB10.4.32 migration probes preserved27original tables, all original values, consultation meeting history/UTC/events/read state and encrypted records. Nine offerings covered every weekday, seconds, modes, nullable rooms and leading-zero EDPs. TenSQLite/eightMariaDBtriggers remained intact. Total schema becomes28tables:26application tables plus password-reset infrastructure and migration bookkeeping.
- Invalid legacy day/clock preflight and safe/unsafe rollback controls passed both engines. Four actual Admin/availability/booking races and seven normalized appointment races passed. Both writers were observed waiting before lock release; see tools/class-meetings/README.md for exact outcomes.
- The first actual browser run passed multi-day creation, later-block instructor conflicts, stale class/instructor forms, overlapping-block validation and complete enrollment display. It exposed a generic422availability error page under production-style debug settings; actionable field validation with retained input corrected it. The final fresh replay passed12scenarios with11captures and zero JavaScript errors, server failures or external requests. Scalar/nested malformed forms redisplayed safely; stale class/instructor forms and forged later-day candidates caused no record changes. One intermediate runner expectation was corrected to accept the existing422HTML web-error contract rather than requiring hidden exception text.
- Review also found Admin schedule changes could conflict with an already booked consultation. The final guard rejects conflicting schedule/participant changes for affected faculty and verified/enrolled students without changing bookings. Only an unchanged canonical day/time schedule, term window and faculty set permits room/mode-only edits despite a preexisting conflict. Philippine midnight, ongoing-booking future portions and changed authority while waiting were tested. The actual browser also rejected a class edit onto a newly booked student consultation.

## Working upgrade and public walkthrough

Migration000040 was applied after verified private backup `storage/app/private/development-backups/before-migration-20260921-114804-006763.sqlite`. All26prior non-migration table values,18corecounts, UTC appointment instants and10history triggers were unchanged. Every offering received its exact original first block/revision1; integrity and foreign keys passed. OCR storage contained0saved files. No reset/reseed or historical database change occurred.

Working8002 passed five-role sign-in/navigation across17pages, including Admin classes/enrollments and Student verified study load, plus actual sampleOCR. There were no case/draft saves, JavaScript errors or external requests. The development server and reminder scheduler were restarted and health checked.

Three individually inspected fictional1440×1100 screenshots now show Admin classes/enrollment and Student verified load. All56landing images passed gallery/navigation/keyboard/focus/mobile/no-script checks on8376. Evidence: `.tmp/class-meetings-20260921/browser/results/` and its `gallery-results/` sibling. Only fictional captures are public; databases, keys, private evidence and runtime files stay ignored.

## Boundaries and continuation

The current OCR student/faculty drafts remain private and unverified. This feature does not import a document, verify an institutional source, assign an instructor from OCR, or generate consultation availability. Read OCR_IMPORT_DESIGN.md for that subsequent workflow. Official documents, representative recognition evaluation, actual MySQL8 and production load testing remain separate requirements.

Root owns views/JavaScript, existing fixtures, upgrade helper and documentation. concern_ui owns academic persistence/migration and availability writes; concern_model_worker owns scheduling/native probes; faculty_ocr_review owns the isolated8376browser fixture. All source is active3.0; working/retired/historical copies must not be reset or seeded.
