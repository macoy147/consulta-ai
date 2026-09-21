# Class meeting verification

The class-meeting foundation represents each weekday/time block as a child of its existing class offering. Scheduling reads every normalized block; the original offering weekday/time fields are only a compatibility projection of the first block. Missing or malformed blocks on a relevant active class suppress scheduling candidates rather than falling back to that projection.

## Populated migration rehearsal

`check-migration.php` supports newly created SQLite fixtures and the restricted MariaDB fixture from `tools/mysql-compat`. It requires an empty disposable database, seeds fictional data and compares the full contents of all 27 pre-existing tables before and after migration 000040. On successful MariaDB completion it refreshes only the guarded test schema; on failure it retains evidence for diagnosis. It never reads the working database or keys.

```powershell
php tools/class-meetings/check-migration.php sqlite
php tools/class-meetings/check-migration.php mysql <private-fixture-manifest>
```

September 21 results passed on **SQLite 3.49.2** and **MariaDB 10.4.32**:

- All original table row counts and original-value hashes match. The new total is 28 tables including migration/password-reset infrastructure.
- Nine offerings covering all seven weekdays, inactive and active classes, all delivery modes, null rooms, second precision and leading-zero EDPs receive exact position-1 blocks and revision 1.
- Enrollment/item IDs, instructor assignments, consultation references, two-meeting appointment history, UTC instants, events and notification read state are unchanged.
- Existing encrypted plan/office records still decrypt. All ten SQLite or eight MariaDB application triggers are preserved.
- Safe one-block rollback/reupgrade preserves original data. Missing blocks, non-one positions, divergent projections and multiple blocks refuse rollback before any DDL.
- Invalid legacy weekdays/clocks/nonpositive duration refuse upgrade before creating the table or revision column.

Evidence is ignored under workspace-root `.tmp/repeated-preparation-20260921/sqlite-893445e984/class-meetings/migration-result.json` and `.tmp/mysql-compat-20260921/repeated-appointments/class-meetings/migration-result.json`.

These checks verify the actual MariaDB engine named above. They do not establish MySQL 8 parity, deployment capacity, or universal OCR accuracy.

## Concurrency and regression checks

Run native checks sequentially while the test schema is exclusively assigned to this verification. Keep its private fixture manifest outside source control.

```powershell
php tools/mysql-compat/run.php <private-fixture-manifest> test tests/Feature/ClassMeetingTest.php tests/Feature/ClassMeetingSchedulingTest.php tests/Feature/ClassMeetingAvailabilityTest.php
php tools/class-meetings/check-concurrency.php <private-fixture-manifest>
php tools/repeated-appointments/check-concurrency.php <private-fixture-manifest>
php tools/mysql-compat/run.php <private-fixture-manifest> test tools/mysql-compat/RecordGuardsTest.php
```

The class concurrency runner uses two separate PHP processes and database connections. It must observe both writers waiting at the intended row-lock query before releasing the lock. All four scenarios passed on MariaDB 10.4.32:

| Scenario | Observed result |
| --- | --- |
| Two administrators edit one revision | One save/revision increment/audit; one stale-revision rejection |
| Competing instructor assignments overlap only in their second meeting | One assignment; one conflict rejection |
| Two identical faculty availability submissions | One window/audit; one overlap rejection |
| A real scheduling-service booking commits while two class edits wait | Both edits reject; class blocks and committed appointment remain unchanged; only the booking audit is added |

Aggregate evidence is `.tmp/mysql-compat-20260921/repeated-appointments/class-meetings/concurrency-result.json`, with individual worker barriers and outcomes in its sibling `race-*` directories. Source jobs contain only fictional fixture values.

The appointment concurrency runner retains same-case, shared-provider and shared-student races. Its class invalidation checks now update or insert a **second normalized block**, leaving the first-block projection unchanged; it also checks term activation and availability invalidation. Seven scenarios passed after the normalized scheduler change.

`RecordGuardsTest.php` runs in its own PHP process so its fixture-only fault triggers are installed before test transactions. Its schema-count assertion now explicitly expects 28 tables and the normalized meeting table. This test harness correction does not relax any history guard.

The scheduling regression covers student-only and faculty-only blocks, MWF, separate same-day intervals and adjacent boundaries, active term/day edges, inactive classes, dropped/unverified enrollment, missing/malformed blocks, stale first/follow-up/reschedule candidates and Philippine dates near UTC midnight. No legacy clock read can override a child meeting.

Final native focused regression after the booking-conflict guard: **56 tests / 280 assertions** across class editing, scheduling and availability. Standalone native history/rollback guards: **10 tests / 105 assertions**. The isolated SQLite scheduling slice passes **15 tests / 59 assertions**; the complete SQLite application regression is tracked in the feature handoff. The first native history-guard run exposed only its obsolete 27-table assertion; correcting it to 28 plus an explicit meeting-table check produced the passing result. No history guard was weakened.

## Browser fixture

`browser-env.ps1`, `prepare-browser.php` and `check-browser.mjs` belong to the separate fictional browser fixture on port 8376. They use isolated storage/key/cookie and retain private evidence outside tracked source. Follow their exact-directory guards; never substitute the working database or run fixture resets on an application copy. Only individually reviewed fictional screenshots may be added to the public walkthrough.

The bounded feature supplies authoritative meeting blocks, manual administrative editing and complete conflict inputs. Verified OCR enrollment import, automatic teaching-load assignment and automatic availability generation are separate work.
