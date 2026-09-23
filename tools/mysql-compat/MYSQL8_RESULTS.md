# MySQL 8 compatibility verification

The baseline checks below passed on September 24, 2026 against actual MySQL Community Server 8.0.46. They cover the adviser milestone through migration 000060 plus the compatibility correction described here. The working application has not been converted.

## Isolated runtime

The installed MySQL Community Server **8.0.46** executable runs a new, independent instance on **127.0.0.1:3318**. Its entire data directory, configuration, root credential source and random restricted test account are private under workspace `.tmp/mysql-compat-mysql8-20260924`. The existing MySQL80 service and port 3306 data are unchanged. The separate MariaDB 3317 fixture is not used by these checks.

The Windows fixture keeps `ONLY_FULL_GROUP_BY` and strict date/value SQL modes enabled, with `REPEATABLE-READ` isolation, `utf8mb4_unicode_ci` and `lower_case_table_names=1`. Binary logging and the X protocol listener are disabled for this disposable instance. The test user has only the schema privileges checked by `bootstrap.php`; it has no global privilege or grant option. Mail uses the array transport. The environment report records the actual engine, port, data directory, SQL modes, schema count and history guards without credentials.

The source checkpoint is commit `48e19472df03de7291100b61cef1e416c5696c37`, plus the compatibility changes below. A private tracked-source snapshot and copied Composer dependencies keep subsequent development independent of these tests. No working `.env`, database, encryption key, private storage or model runtime was copied. `source-snapshot.json` records the baseline and changed-file hashes.

## Findings and changes

The first actual MySQL migration stopped with error 1055. Migration 000020 queried grouped duplicate records using `SELECT *` inside `EXISTS`, which violated `ONLY_FULL_GROUP_BY`. Both duplicate checks now select the constant 1; the grouping and refusal conditions are unchanged. The complete schema then migrated through 000060 with strict SQL mode still enabled. The populated probe separately checks conflicting action plans and office records before any DDL, safe down/up, repeated up, and preservation of historical timestamps and all original values. A final read-only reproduction confirmed that both original expressions fail with 1055 and both corrected expressions succeed; private evidence is `group-by-regression.json`.

Four tests compared the insertion order of associative audit facts: student adviser assignment, report export, enrollment verification and class creation. MySQL's native JSON representation returned a different object-key order with the same keys, types and values. These assertions now sort both sets of object keys before strict comparison. Ordered lists remain order-sensitive. No application audit data or validation was changed. The native schema inventory expectation was updated from 28 to 29, with an explicit adviser-table assertion.

## Recorded results

| Check | Result | Private evidence |
| --- | --- | --- |
| Fresh schema through 000060 | Passed; 29 tables, 8 application history triggers | `environment.json` |
| Populated 000020 preservation and both conflict preflights | Passed | `migration-result.json` |
| Native record guards and real database fault rollback | 10 tests / 106 assertions passed | `record-guards.xml` |
| Adviser, intake, account, HTTP and verified-routing suites | 144 tests / 862 assertions passed; one DDL test replaced by the standalone probe | `adviser-tests-final.xml` |
| Prior workflow selection | 208 tests / 1,826 assertions passed | `workflow-tests-final.xml` |
| Class, enrollment, OCR import and repeated-meeting suites | 193 tests / 1,134 assertions passed; one DDL test replaced by the standalone probe | `academic-scheduling-tests-final.xml` |
| Populated adviser migration | Passed; 28 prior tables and 8 guards preserved | `adviser-assignment/migration-result.json` |
| Populated repeated-meeting migration | Passed; 29 tables and 8 guards preserved | `repeated-appointments/migration-result.json` |
| Populated class-block migration | Passed; 28 prior tables, 9 offering backfills and 8 guards preserved | `repeated-appointments/class-meetings/migration-result.json` |
| Populated enrollment migration | Passed; 29 tables, 5 revision defaults and 8 guards preserved | `repeated-appointments/academic-enrollment/migration-result.json` |
| Adviser concurrency | 9 independent-connection races passed | `adviser-assignment/concurrency-result.json` |
| Repeated-meeting concurrency | 7 independent-connection races passed | `repeated-appointments/concurrency-result.json` |
| Class-block concurrency | 4 independent-connection races passed | `repeated-appointments/class-meetings/concurrency-result.json` |
| Enrollment and OCR-import concurrency | 5 independent-connection races passed | `repeated-appointments/academic-enrollment/concurrency-result.json` |

The PHPUnit selections overlap in routing coverage; their counts should not be added as a count of unique tests. Skipped DDL tests are replaced by standalone migration probes because MySQL DDL commits implicitly. Earlier failed test XML remains private alongside the corrected runs, preserving the test-only JSON ordering failures. The grouped-query regression has its separate reproduction record. Each concurrency helper observed two independent database connections at actual locks before releasing the barrier; no simulated parallelism was counted. Successful helpers refreshed only the guarded disposable schema. At baseline handoff it contained zero users, 29 tables and 8 history guards.

## Reproduction

Run from the frozen baseline source, with `$fixture` set to the private manifest path. Run each command sequentially; never share a fixture between simultaneous suites.

```powershell
php tools/mysql-compat/run.php $fixture test tools/mysql-compat/RecordGuardsTest.php
php tools/mysql-compat/run.php $fixture test --filter 'StudentAdviserAssignmentTest|IntakeEligibilityTest|IntakeAccountMutationTest|ManagedAccountTest|StudentAdviserHttpTest|StudentAdviserRoutingTest|IntakeRoutingTest|VerifiedRoutingTest'
php tools/mysql-compat/run.php $fixture test --filter '^(?!.*(schema_preserves_the_18_core_tables|failed_event_write_rolls_back|revision_and_all_related_changes_roll_back_when_audit_write_fails|failed_replacement_keeps_original_schedule|export_delivers_no_workbook_when_audit_write_fails|audit_failure|notification_failure|notice_failure|audit_fails|sql_replace)).*(FullWorkflowTest|LifecycleTest|ProposalRevisionTest|VerifiedRoutingTest|ConcernAnalysisHistoryTest|IntakeRoutingTest|ReportTest|SchoolTimeTest|ActionPlanTest|OfficeRecordTest)::'
php tools/mysql-compat/run.php $fixture test --filter 'ClassMeetingTest|ClassMeetingSchedulingTest|ClassMeetingAvailabilityTest|AcademicEnrollmentTest|StudyLoadImportMatcherTest|StudyLoadImportHttpTest|RepeatedAppointmentTest|RepeatedAppointmentConsumersTest|RepeatedAppointmentWorkflowTest'
foreach ($feature in @('adviser-assignment','repeated-appointments','class-meetings','academic-enrollment')) {
    php "tools/$feature/check-migration.php" mysql $fixture
    if ($LASTEXITCODE -ne 0) { throw 'Migration probe failed.' }
    php "tools/$feature/check-concurrency.php" $fixture
    if ($LASTEXITCODE -ne 0) { throw 'Concurrency probe failed.' }
}
php tools/mysql-compat/inspect-environment.php $fixture
```

The separate guard-migration probe is `php tools/mysql-compat/check-migration.php $fixture`. It deliberately leaves its fictional preservation records in place; run a guarded test suite afterward to restore an empty fixture before feature probes. Driver-specific SQLite fault tests excluded above remain covered by the ordinary SQLite suite and the native record-guard equivalents. The corrected report and adviser assertions also passed a separate isolated SQLite run: 32 tests / 234 assertions. The later active full SQLite suite passed 817 tests / 6,196 assertions, covering all four assertion corrections and subsequent clarification integration; that integration is outside this frozen native baseline.

These checks establish only the named source and test scope. They do not certify later migrations, a production deployment, binary-log/replication configuration, case-sensitive table naming, capacity, live browser operation on MySQL, email delivery, transfer of the working database or institutional acceptance. Later feature validation uses its own handoff and evidence. The guarded fixture may be reused sequentially for that work; the baseline XML and source snapshot remain preserved.

## References

The independent instance follows MySQL's documented [data-directory initialization](https://dev.mysql.com/doc/refman/8.0/en/data-directory-initialization.html) and private [initialization-file account setup](https://dev.mysql.com/doc/refman/8.0/en/resetting-permissions.html) mechanisms. The grouped preflight correction retains the rules described in [MySQL's GROUP BY handling](https://dev.mysql.com/doc/refman/8.0/en/group-by-handling.html). Audit-object assertions allow the key reordering described in [MySQL's JSON normalization](https://dev.mysql.com/doc/refman/8.0/en/json.html).
