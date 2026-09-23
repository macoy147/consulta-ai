# Student advisers and current request authority

September 24, 2026. Implemented and verified in version 3.0. Working migration 000060 was applied after a verified backup. Overall system readiness and institutional acceptance remain unfinished.

## Workflow

Administrator → Academic routing data → Student advisers. Select a student and academic term, then designate an active Faculty account or explicitly use the global recipient. Each saved assignment has a revision; an outdated form cannot overwrite a newer assignment. Historical terms are available for viewing only. An unavailable student's existing assignment can be cleared without deleting its history.

The assignment applies to new general and advising requests without a selected subject. Verified subject requests still use the exact current instructor. Welfare and policy concerns retain their existing Guidance/SAO and Dean routes, including when a subject is selected. Text classified as a subject concern without a selected verified class retains global Faculty intake.

The global Faculty intake channel must be enabled. Missing, disabled or malformed configuration blocks individual overrides too. An explicit individual adviser may resolve an ambiguous default or unavailable global designated recipient. An unavailable individual adviser blocks the student's request until Admin changes the assignment; there is no silent fallback. A missing individual row or explicit `global_default` uses the global recipient rules. An assigned global row whose recipient became null is unavailable, rather than malformed, and may be superseded by a valid individual assignment while the channel remains enabled.

Changing an adviser affects new requests only. Existing case owners, appointments, notes, referrals, action plans and their access rules remain unchanged. An adviser relationship does not grant access to the student's unrelated cases, private OCR drafts or other staff records.

## Current authority and concurrency

Request submission validates and rereads the active Student, unique current Philippine-date term, verified enrollment, class, subject and exact instructor inside the transaction. General/office routing rechecks the current global configuration and individual assignment. Participant accounts are locked in sorted order before academic and routing records. Candidate snapshots choose locks; they do not authorize a write.

Supported account creation, status, designation and deletion changes advance the relevant intake route generation atomically. A changed generation or adviser revision invalidates a waiting submission. Faculty designation is managed through Admin account editing; Faculty cannot self-designate through their profile. The profile still supports ordinary contact changes.

Request references use the actual inserted request ID rather than predicting the next ID. Request, case, routing decision, initial assessment, notifications and audit commit together. The obsolete, unregistered legacy submission method is closed; its retained read resolver shares the current routing decision.

## Data and source scope

Migration 000060 adds one empty `student_adviser_assignments` table: student, term, mode, nullable Faculty, positive revision, updater and timestamps. Student/term is unique. No roster is inferred. Faculty deletion leaves an assigned row unavailable; current assignments must be resolved before supported account deletion. Rollback refuses to remove any assignment history.

The schema through 000060 has 27 application tables, plus password-reset infrastructure and migration bookkeeping: 29 total. Existing records and fields are retained. Audit stores bounded IDs, assignment mode and revision, without concern text, grades or documents.

Latest partial-2 manuscript paragraphs 18051, 18055, 18059 and 18090 support advising and action-plan work. The explicit adviser-assignment proposal at paragraphs 19912–19918 appears after the document's END marker. The current-term override and global-channel precedence are bounded implementation choices, not an institutionally approved roster policy. Source evidence is retained privately under `.tmp/adviser-20260921/ADVISER_ASSIGNMENT_DESIGN.md` in the outer workspace.

## Verification

- Backend/account/notification focused SQLite checks: 109 tests / 649 assertions, repeated successfully after the account-deletion lock-order correction.
- Routing and existing verified/global routing checks: 69 tests / 390 assertions.
- Admin HTTP and current academic authority checks: 10 tests / 88 assertions.
- Populated SQLite and native MariaDB migration probes: all 28 prior tables and original values, encrypted records, UTC history and 10 SQLite / 8 MariaDB triggers preserved. Empty rollback, history-preserving rollback refusal, uniqueness and positive revision checks passed.
- Final full isolated SQLite regression: **772 tests / 5,821 assertions**. The first full run passed 771/772; its only failure was the earlier table inventory expectation, updated to assert the new table explicitly.
- Actual browser rehearsal: **8 grouped scenarios**, 7 fictional captures, zero JavaScript/server/external errors. Individual and global routing, subject/office precedence, stale forms, historical ownership, unavailable accounts, role denials and Faculty self-designation are covered. Two earlier attempts stopped on helper assumptions about HTML validation redirects; records were preserved and the final complete replay passed.
- The new Admin adviser screenshot and refreshed Faculty profile screenshot are fictional and inspected. All **58 landing walkthrough images** pass navigation, mobile, keyboard enlargement, focus return and no-script fallback.
- Native MariaDB 10.4.32: **144 tests / 862 assertions passed**, with one additional transactional DDL test replaced by the standalone populated migration probe. Nine real two-process races passed, with distinct connections observed waiting at participant locks: first creation, same-revision editing, adviser change, account deactivation, global shutdown, new eligible recipient, term change, instructor change and simultaneous unique request references.

The native runs used a completely separate MariaDB data directory on loopback port 3317. The earlier 3307 test account was unavailable, and an attempted fresh scoped grant failed with server error 1030; no historical schema migration or server repair was attempted. The new isolated server avoids that dependency. Two preliminary concurrency runs used a fictional title containing the subject-classification keyword `assignment`; the helper now verifies its intended general/advising classification before starting. All final races passed without changing the routing policy. Exact commands and evidence are in [tools/adviser-assignment/README.md](../tools/adviser-assignment/README.md).

The first isolated HTTP run exposed the existing HTML-only exception policy when a test expected JSON validation. Malformed GET filters now return an explicit 422, avoiding redirect loops; the finished HTTP suite passes. Two agent tests initially compared partial newly created model attributes with complete database rows; they now compare refreshed full rows. No preservation assertion was weakened.

## Working upgrade

Backup `storage/app/private/development-backups/before-migration-20260923-205935-5f0e87.sqlite` was verified before migration. All 27 prior non-migration tables retained their original values; 18 core counts, UTC appointment instants and 10 history triggers were unchanged. The new roster was empty. Zero private OCR files were present, and the private-file inventory was preserved. Integrity and foreign-key checks passed. No working record was reset, reseeded or assigned an inferred adviser.

The restarted working application passed all five roles across 20 pages, the Faculty designation restriction, actual Student and Admin sample OCR, sample-import rejection and cancellation. The browser guard allowed authentication and transient sample parsing/review only; zero case, draft or adviser saves, forbidden writes, JavaScript errors or external requests occurred. Evidence: outer-workspace `.tmp/adviser-20260924/working-smoke.json` and the backup's adjacent verification JSON. Working port 8002 retains its own SQLite database, storage, key and `consulta30_session` cookie. Server 7480 and reminder wrapper 2752 were started; verify their current identity before any later process operation.

## Boundaries

There is no bulk program/section assignment, automatic term rollover, grade/prerequisite import, department inference or historical case reassignment. MySQL remains the intended database; the working isolated profile remains SQLite. Native MariaDB checks do not establish actual MySQL 8 compatibility. Institutional acceptance and the remaining manuscript requirements are tracked separately.
