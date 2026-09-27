# MySQL-compatible database validation

## Logical recovery — September 28, 2026

A separate native MySQL8.0.46 rehearsal restored173 rows across31 tables and13 guards from an unmodified dump into an empty fictional database. It passed23 actual protection refusals, current/previous-key decryption, private-file restoration, failure controls, five-role sessions across restart and reminder deduplication. The original compatibility baseline and working application were preserved. See [MYSQL_RECOVERY_HANDOFF.md](MYSQL_RECOVERY_HANDOFF.md) for exact comparison scope and deployment limits. This supplements the earlier compatibility checks; it does not convert the working SQLite database.

## Follow-up date selection — September 28, 2026

The active follow-up increment passed108 focused tests/515 assertions on actual MySQL8.0.46 with the current000100 schema. Eight independent-process scenarios verified current policy, competing/duplicate proposals, closure and availability deletion in both transaction orders. Two real audit-trigger refusals rolled back complete proposal/deletion changes. The isolated31-table/13-guard baseline, original rows and migration/source hashes were preserved. These checks supplement the dated selections below; they do not convert working SQLite or establish MySQL backup/restore or production capacity. See [FOLLOW_UP_DATES_HANDOFF.md](FOLLOW_UP_DATES_HANDOFF.md).

## Actual MySQL 8 baseline — September 24, 2026

Actual **MySQL Community Server 8.0.46** passed the selected baseline checks through migration 000060 in a wholly separate Windows instance on **127.0.0.1:3318**. The source was adviser commit `48e19472df03de7291100b61cef1e416c5696c37` plus the minimal compatibility correction and test portability changes. `ONLY_FULL_GROUP_BY`, strict date/value modes and `REPEATABLE-READ` remained enabled. The fixture used a random restricted schema/account, private storage and array mail. The existing MySQL80 service/data on 3306, historical baseline and working SQLite configuration were unchanged.

Migration 000020's two grouped duplicate checks used `SELECT *` inside `EXISTS`, which failed with MySQL error 1055. They now select a constant while retaining identical grouping and refusal conditions. Four audit-fact assertions now canonicalize only associative JSON keys before strict value/type comparison; no ordered list or application validation was relaxed.

| Check | Actual MySQL 8 result |
| --- | --- |
| Schema and native record guards | 29 tables, 8 history guards; 10 tests / 106 assertions passed |
| Adviser, intake, account, HTTP and verified routing | 144 tests / 862 assertions passed; one DDL case replaced by a standalone probe |
| Earlier workflow selection | 208 tests / 1,826 assertions passed |
| Class blocks, enrollment, OCR import and repeated meetings | 193 tests / 1,134 assertions passed; one DDL case replaced by a standalone probe |
| Populated migration preservation | Guard migration and four feature probes passed, including unsafe-rollback refusals and preservation of original values, encrypted records and history |
| Independent native races | 25 passed: adviser 9, repeated meetings 7, class blocks 4, enrollment/OCR import 5 |

Selections overlap and are not a count of unique tests. Full active SQLite regression after the four assertion corrections also passed: **817 tests / 6,196 assertions**, including the subsequent clarification integration. That later integration is outside this frozen MySQL baseline.

Exact commands, private evidence locations, environment and limits are in [MYSQL8_RESULTS.md](../tools/mysql-compat/MYSQL8_RESULTS.md). The Windows native fixture had binary logging disabled and case-insensitive table names; production capacity, deployment-specific privileges/replication, live browser operation on MySQL, backup/restore, data transfer and institutional acceptance remain open. The fixture was empty at handoff and released for separate clarification checks, which retain their own evidence.

## Historical MariaDB baseline — September 21, 2026

The following sections retain the earlier MariaDB evidence and its then-current open items. Actual MySQL 8 and the later native races are covered by the newer baseline above.

## Scope and isolation

The compatibility target is the existing local **MariaDB 10.4.32** server on `127.0.0.1:3307`, using Laravel's `mysql` connection driver. This is not a MySQL 8 validation or a working-database conversion. The MySQL80 service on port3306 was not started or changed. Active8002 remains on its separate SQLite database; historical8000 and its original database are unchanged.

All changes and tests use a new random `consulta_test_20260921_*` database and a matching temporary local account with privileges only on that exact schema. Literal underscores in schema grants are escaped. Global privileges, grant delegation and access to existing application schemas are absent. Runner startup checks database identity, account identity and grants before any Laravel migration/test refresh. Its storage, key, cookie and cache paths are separate, and mail uses an array transport. No real mail is sent.

Private configuration and results are in workspace-root `.tmp/mysql-compat-20260921/`. Do not publish its manifest, credentials, key or raw database output. The fixture is retained temporarily for coordinated repeated-appointment validation; no concurrent test processes should use it.

## Additive migration

`2026_09_21_000020_add_mysql_record_guards.php` acts only on the `mysql`/`mariadb` drivers. Existing SQLite migrations and safeguards are unchanged. It adds no application table.

| Record | Database protection |
| --- | --- |
| Audit logs | Reject SQL update, delete, primary-key replacement and duplicate-key update. |
| Action plans | Stored nullable generated case key enforces one draft/published plan per case. Deletion and `REPLACE` cannot erase existing plan history. Terminal plans release the key. |
| Action-plan items | Reject deletion and primary-key `REPLACE`; ordinary completion/cancellation fields remain editable. |
| Office records | Stored nullable generated case/referral keys enforce one draft/published record per case/type/referral context, including a null referral. Reject deletion/replacement and changes to ID, case, referral, creator or record type, including changes of letter case. Terminal records release the unfinished key. |

Eight application triggers implement the history and identity guards. Existing restrictive foreign keys remain; no cascade path was introduced. The migration preflights duplicate unfinished records before DDL and stops for review without deleting or merging any conflicting row. Each generated key/index is added together, and already-installed triggers are retained when an interrupted migration resumes.

The migration also corrects a reproduced historical-timestamp defect. This MariaDB server has `explicit_defaults_for_timestamp=0`; the original migrations' first bare non-null TIMESTAMP gained implicit `ON UPDATE CURRENT_TIMESTAMP`. A normal case edit changed `opened_at` and made a dated report lose a case. The affected columns are `consultation_requests.submitted_at`, `consultation_cases.opened_at`, `referrals.referred_at`, `case_events.occurred_at`, `system_notifications.delivered_at`, and `audit_logs.occurred_at`. They now explicitly use `TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP`, without auto-update. No stored dates are recalculated and no server-global setting changes. This behavior is documented in the [MariaDB TIMESTAMP reference](https://mariadb.com/docs/server/reference/data-types/date-and-time-data-types/timestamp).

`down()` removes only the added generated keys/indexes and eight guards, preserving every existing record. It deliberately retains explicit timestamp definitions so rollback cannot restore the silent date-changing behavior. DDL is not transactionally reversible on this server; production upgrades still require a verified backup and a maintenance window. The generated-key and replacement behavior follows the [MariaDB generated-column reference](https://mariadb.com/docs/server/reference/sql-statements/data-definition/create/generated-columns) and [trigger reference](https://mariadb.com/docs/server/server-usage/triggers-events/triggers/create-trigger).

## Verification

All 11 migrations and fictional seeding passed. The initial 148-test workflow discovery found five SQLite-specific schema/fault-trigger tests, an overlength invalid-priority fixture, and the real auto-updating timestamp bug above. A separate 65-test plan/office pass found only a SQLite-specific uniqueness error-message assertion. The two fixture changes preserve their original test purposes: a shorter private/formula marker within VARCHAR(20), and SQLSTATE 23000 for the unique violation.

Final verified results, before the repeated-appointments implementation:

| Check | Result | Private evidence |
| --- | --- | --- |
| MariaDB mounted pages, request routing, lifecycle, revision handling, office lifecycle, concern-history permissions, intake assignment, reports/time, action plans and office records | **208 tests / 1,821 assertions passed** | `final-workflow-results.xml`, `final-workflow-output.txt` |
| MariaDB-native schema, audit/plan/item/office SQL guards, case-sensitive office identity, stable historical times, profile/schedule/plan/office/report rollback under actual database faults | **10 tests / 104 assertions passed** | `final-guards-results.xml`, `final-guards-output.txt` |
| Populated guard migration down/up; duplicate preflight before DDL; repeated up; legacy timestamp correction | **All five preservation checks passed**; every original stored value compared, generated columns excluded | `migration-result.json` |
| Existing SQLite action-plan/report suite after the two portable fixture edits | **51 tests / 498 assertions passed** | `sqlite-regression-results.xml`, `sqlite-regression-output.txt` |

The MariaDB total is **218 tests / 1,925 assertions**. These are selected sequential tests, not a full-suite pass or production-concurrency result. Eight migration triggers plus three fixture-only fault triggers were present during native tests; the fixture triggers are not deployed application code. The normal SQLite suite remains authoritative for the older SQLite-specific cases.

The selected workflow run excludes these database-specific cases, with native equivalents verified separately:

| Existing case omitted from MariaDB selection | Native replacement |
| --- | --- |
| FullWorkflowTest's `sqlite_master` table inventory | 18 core tables, 27 total tables including migrations, eight history triggers and restrictive office FKs checked through schema/information_schema. |
| LifecycleTest's SQLite event-failure trigger | Real MariaDB event-insert failure leaves cancellation, revision, request/case, history, notices and audit unchanged. |
| ProposalRevisionTest's two SQLite audit-failure triggers | Real MariaDB audit-insert failure leaves confirmation and replacement proposals wholly unchanged. |
| ReportTest's SQLite export-failure trigger | Real MariaDB audit rejection produces HTTP500 with no spreadsheet response. |
| ActionPlanTest/OfficeRecordTest SQLite audit/notice fault injection | Real MariaDB faults cover draft creation, task progress, publication, office publication, revisions and all related rows. The original, broader action-specific SQLite tests remain in their normal suite. |
| OfficeRecordTest's `INSERT OR REPLACE`/`UPDATE OR REPLACE` syntax | MariaDB `REPLACE` by primary/unfinished key and duplicate-context UPDATE preserve the existing rows; case-only record-type mutation is rejected. |

The exact final workflow filter was:

```text
^(?!.*(schema_preserves_the_18_core_tables|failed_event_write_rolls_back|revision_and_all_related_changes_roll_back_when_audit_write_fails|failed_replacement_keeps_original_schedule|export_delivers_no_workbook_when_audit_write_fails|audit_failure|notification_failure|notice_failure|audit_fails|sql_replace)).*(FullWorkflowTest|LifecycleTest|ProposalRevisionTest|VerifiedRoutingTest|ConcernAnalysisHistoryTest|IntakeRoutingTest|ReportTest|SchoolTimeTest|ActionPlanTest|OfficeRecordTest)::
```

Run it with the guarded runner's `test --filter` arguments. The native suite is `test tools/mysql-compat/RecordGuardsTest.php`. The comparison mode `test-sqlite --filter 'ActionPlanTest|ReportTest'` explicitly uses SQLite memory while retaining the fixture's private storage/key. No working runtime was migrated, reset, reseeded or reconfigured.

## Remaining validation

- Actual MySQL8, deployment-specific SQL modes/privileges, backups and restore remain unverified.
- Multi-process booking/routing races, production capacity and retry behavior are not established by sequential tests.
- This migration protects new writes and schema behavior. It cannot reconstruct timestamps already altered by an earlier server configuration.
- A SQLite-to-MySQL data transfer, keys/private-file transfer, cutover and rollback have not been performed or authorized by this compatibility task.
- Repeated appointments are a subsequent feature and require new MariaDB checks after their migration and lifecycle changes land.

Reusable fixture helpers and native tests are in [tools/mysql-compat](../tools/mysql-compat/README.md). Working configuration and all existing databases remain untouched.
