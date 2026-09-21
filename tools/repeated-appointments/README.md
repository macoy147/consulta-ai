# Repeated-appointment verification

These checks exercise faculty follow-up meetings in disposable fictional data. They never load the working application's database, keys or private files. The production migration procedure remains in the development upgrade helper and the [feature handoff](../../docs/REPEATED_APPOINTMENTS_HANDOFF.md).

## Verified results — September 21, 2026

| Check | Result |
| --- | --- |
| Isolated SQLite core | 20 tests, 130 assertions |
| Isolated MariaDB core and consumers | 30 tests, 177 assertions |
| MariaDB record/audit/notification rollback guards, separate process | 10 tests, 104 assertions |
| Full isolated SQLite regression after the current-read correction | 524 tests, 4,477 assertions |
| Populated migration and safe reversal | Passed on SQLite 3.49.2 and MariaDB 10.4.32 |
| Real simultaneous scheduling | Six scenarios, two independent PHP/database connections in each; all passed |

The migration rehearsal compares row counts and complete original-value hashes across all 27 application/support tables, including original appointment IDs, timestamps, UTC instants, revisions, events and notification read state. Completed, confirmed, cancelled and no-show appointments become meeting 1 with exact current pointers; a never-scheduled case retains a null pointer. Encrypted plan and office details still decrypt.

Native SQLite DDL preserves all 10 existing triggers. The final MariaDB rehearsal preserved 11 triggers: eight application guards and three fixture-only failure triggers installed by the record-guard suite. Earlier runs without fault injection preserved the eight application guards. Both engines permit safe singleton reversal and reject repeated history, a singleton numbered other than 1, or an inconsistent missing head before any rollback DDL. An existing appointment with a null request or case assignee also rejects upgrade before DDL.

MariaDB 10.4.32 is the tested MySQL-protocol engine. These results do not establish MySQL 8 compatibility or production concurrency capacity.

## Commands and isolation

Run commands from the application directory with PHP 8.4 and installed Composer dependencies. `check-migration.php sqlite` creates a new ignored SQLite database and storage directory on every invocation:

```powershell
php tools/repeated-appointments/check-migration.php sqlite
php artisan test --filter=RepeatedAppointmentTest
```

MariaDB commands require the private manifest created by `tools/mysql-compat`. The shared bootstrap validates the exact random test-schema name, matching restricted user, local server and schema-only grants. It supplies a separate test key/storage and disables real mail and AI inference. The manifest must remain private.

```powershell
php tools/mysql-compat/run.php <private-fixture-manifest> test tests/Feature/RepeatedAppointmentTest.php tests/Feature/RepeatedAppointmentConsumersTest.php
php tools/mysql-compat/run.php <private-fixture-manifest> test tools/mysql-compat/RecordGuardsTest.php
php tools/repeated-appointments/check-migration.php mysql <private-fixture-manifest>
php tools/repeated-appointments/check-concurrency.php <private-fixture-manifest>
```

Use the native schema exclusively; never run its suites or probes concurrently. The two CLI probes require an empty `users` table, seed only fictional records, and on success refresh only the guarded disposable schema to leave it empty for the next probe. On failure they retain fixture data for inspection. Do not direct them at an existing application schema.

Run `RecordGuardsTest.php` in its own PHP process. Its migration hook creates three failure triggers before test transactions begin; PHPUnit's shared `RefreshDatabase` state skips that hook if a different test class has already migrated in the same process. A combined invocation exposed this fixture sequencing issue; its standalone retest passed all 10 tests/104 assertions.

## Simultaneous-write evidence

`check-concurrency.php` starts two real PHP workers, each with its own guarded database connection. A parent transaction holds the shared participant row. Both workers must be visible in the database process list at their participant-lock query before that lock is released. This verifies overlapping attempts rather than sequential replay.

| Scenario | Required observed outcome |
| --- | --- |
| Same case, same previous head/revision | One new meeting; the other submission receives a stale-head validation error |
| Different students, shared faculty/time | One booking; the other submission is rejected |
| Same student/time, different faculty | One booking; the other submission is rejected |
| Availability disabled while both submissions wait | Both reject; no new meeting/head |
| Conflicting class committed while both submissions wait | Both reject; no new meeting/head |
| Previously inactive conflicting term activated while both submissions wait | Both reject; no new meeting/head |

The first native shared-faculty run found a real double-booking defect under `REPEATABLE READ`: a nonlocking conflict read retained the transaction's older snapshot even after its participant lock became available. Scheduling writes now use current shared reads for bookings, availability, verified load and class/term checks, with a current locked actor lookup. Ordinary read-only recommendations keep their existing behavior. All six scenarios passed after this correction, preserving prior meeting rows and preventing duplicate events/notifications.

`race-worker.php` is an internal helper. It only accepts job files below the guarded fixture's `repeated-appointments/race-*` directory. Job/result evidence contains fictional IDs and scheduling keys, never database credentials, encryption keys or private case narratives.

## Local evidence

Ignored evidence from the completed checks:

- `.tmp/repeated-preparation-20260921/sqlite-c663033bca/migration-result.json`, relative to the outer capstone workspace.
- `.tmp/mysql-compat-20260921/repeated-appointments/migration-result.json`.
- `.tmp/mysql-compat-20260921/repeated-appointments/concurrency-result.json` and per-worker ready/attempt/result files.
- The pre-fix failing shared-faculty race is retained at `race-shared-provider-8f27990c/result.json` beneath that native evidence directory; both workers created a booking. The final aggregate records the corrected six-scenario result.
- `storage/testing-repeated-fixtures/full-suite-final.xml`, relative to the application.

Two rehearsal assertion issues were corrected before the successful evidence: schema-qualified table names prevented exclusion of the two newly added columns during old-schema comparison, and a freshly created Eloquent object's incomplete raw attributes needed reloading before comparison with the persisted historical row. Neither required changing stored application data or migration semantics.

## Browser fixture

`browser-env.ps1`, `prepare-browser.php` and `check-browser.mjs` support the separate fictional browser workflow on port 8375. The environment script uses only `.tmp/repeated-browser-20260921`, its own key/storage/cookie, array mail, and disabled model workers. `prepare-browser.php init` refuses an already initialized fixture; it cannot reset the working database. Its starting historical meeting is fixture setup, and subsequent attendance, follow-up proposal, confirmation and rescheduling use the normal UI.

For PHP's built-in server, use the application's `public` directory as the working directory and Laravel's `vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php` router. Start a background helper with a hidden window. Do not stop another fixture or the working application to run this check. Browser captures contain fictional records and are kept outside tracked source until individually reviewed for the public walkthrough.

The feature retains case/request totals and current-assignee permissions. It does not add recurring bookings, office-provider calendars, automatic follow-up acceptance, broad faculty-created intake or a new case for every meeting. A simple head-ID foreign key proves existence; same-case ownership additionally depends on scoped model reads and locked application writes. Database-owner edits are not an application history-retention guarantee.

## Normalized class-meeting regression

After migration 000040 introduced `class_offering_meetings`, the native concurrency fixture was updated to mutate authoritative child blocks rather than first-block projection fields. The class-update and term-activation scenarios target a second block, and a seventh scenario inserts a previously absent second block while both scheduling writers wait. All seven passed on MariaDB 10.4.32; the initial three booking races still produce exactly one new meeting, while invalidated-slot races reject both submissions. The prior six-scenario result above records the original repeated-appointment milestone. Current class-meeting migration and Admin concurrency results are in [the class-meeting verification guide](../class-meetings/README.md).
