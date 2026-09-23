# Scheduling policy acceptance checks

The scheduling policy controls allowed weekdays, availability preview and appointment suggestion windows, the initial duration shown for new availability, and appointment reminder timing. Existing availability and appointments retain their saved values. Conflict checks remain mandatory.

These CLI helpers require the active scheduling-policy migration and use normal application classes. SQLite probes create a separate random database, key and storage directory under the ignored workspace. MySQL checks accept only a validated private compatibility-fixture manifest and require an exclusive fixture lease. They seed fictional records and restore the disposable schema after successful checks; never supply working credentials or a working database.

From the application directory:

```text
php tools/scheduling-policy/check-migration.php sqlite
php tools/scheduling-policy/check-migration.php mysql <private-fixture-manifest>
php tools/scheduling-policy/check-concurrency.php <private-fixture-manifest>
php tools/mysql-compat/run.php <private-fixture-manifest> test tests/Feature/SchedulingPolicyTest.php tests/Feature/SchedulingPolicyHttpTest.php tests/Feature/SchedulingPolicyConsumersTest.php
```

Run migration, concurrency and focused tests sequentially on the leased fixture. The concurrency helper requires an empty schema with the default policy. Native evidence is written to its private `scheduling-policy-active` directory; credentials are never printed. A failed probe leaves its private evidence for investigation instead of silently resetting it.

The migration probe compares every original column and record, trigger definitions and encrypted record readability. It checks singleton bounds and foreign keys, rejects removal of changed policy history, and uses a real failing audit trigger to verify transaction rollback. The native races observe independent connection waits for competing Admin revisions, horizon/day changes versus proposals in both serialization orders, and Admin deactivation. Existing appointment confirmation and availability preservation are asserted.

Active implementation validation on September24,2026:

| Check | Result |
| --- | --- |
| Isolated SQLite policy, scheduling and reminder regressions |136 tests /644 assertions |
| Actual MySQL8.0.46 policy service, HTTP and consumers |53 passed /179 assertions; one SQLite-only fault-DDL test skipped |
| Actual MySQL8 history and schema guards |11 tests /129 assertions |
| Public populated SQLite and MySQL migration probes |Both pass;30 existing tables preserved and one added |
| Public native concurrency checks |All five scenarios pass with observed independent connection waits |

The skipped native test is replaced by the independent real-trigger rollback probe. No scheduling model output or database lock was mocked. The named test selections overlap; do not add their counts. Browser acceptance and the combined application suite are recorded separately in the scheduling handoff.

An early native probe expected FK1452 for an absent updater but received1216/23000; both specific foreign-key codes are now accepted. The first active RecordGuards run exposed an older11-trigger inventory expectation: Faculty-origin migration000090 had added consultation_origin_valid_insert and consultation_origin_immutable_update. The inventory now expects13 application triggers; the scheduling migration adds no triggers. Failed evidence was retained and the corrected guard suite passed. Other constraint assertions and strict database modes remain unchanged. This validates the tested engine and scope, not every database version or production load.
