# Disposable MySQL-compatible database checks

These CLI helpers test application code against a new local schema. They never change the application's `.env`, existing MySQL/MariaDB schemas, or server-global settings. Separate fixtures cover MariaDB 10.4.32 and MySQL Community Server 8.0.46. The exact MySQL source, SQL modes, checks and limits are recorded in [MYSQL8_RESULTS.md](MYSQL8_RESULTS.md).

`create-fixture.php` accepts a local credential-source file and an existing private directory whose absolute path contains `/.tmp/mysql-compat-`. It creates a random `consulta_test_20260921_<suffix>` schema and a matching `consulta_t_<suffix>` account. That account receives only the DDL/DML privileges required to migrate and test its exact schema. Underscores are escaped in the database grant; global privileges and grant delegation are absent. Credentials and the separate application key are saved only in the private `fixture.json`, never printed.

```powershell
php tools/mysql-compat/create-fixture.php "path/to/local-credentials.env" "path/.tmp/mysql-compat-fixture"
php tools/mysql-compat/run.php "path/.tmp/mysql-compat-fixture/fixture.json" migrate
php tools/mysql-compat/run.php "path/.tmp/mysql-compat-fixture/fixture.json" seed
php tools/mysql-compat/run.php "path/.tmp/mysql-compat-fixture/fixture.json" test tools/mysql-compat/RecordGuardsTest.php
```

Every runner invocation verifies the random schema/account pairing, local server, selected database, current database user and exact schema-only grants before booting Laravel. Each fixture has separate storage, cache paths, key and session identity; mail uses the array transport. Test commands use Laravel's database refresh behavior **only after those checks**. Never run concurrent test processes against one fixture.

The driver-specific tests exercise native `REPLACE`, duplicate keys, immutable office context, history deletion, stable timestamps and database-injected audit/event/notification failures. Their fixture-only failure triggers are installed before test transactions. They are not production migrations.

`check-migration.php` accepts the same private manifest and requires an empty migrated fixture. It seeds fictional records, probes only the new guard migration's `down`/`up`, rejects conflicting unfinished records before DDL, emulates legacy auto-updating timestamps, and verifies every original stored value survives. It leaves fictional records behind; a later guarded test refresh can reuse the schema.

```powershell
php tools/mysql-compat/check-migration.php "path/.tmp/mysql-compat-fixture/fixture.json"
```

Some older tests explicitly use SQLite fault triggers and `sqlite_master`. Keep those tests in the normal SQLite suite; the separate native suite provides equivalents. Exact validated test selections and limitations are recorded in [MYSQL_COMPATIBILITY_HANDOFF.md](../../docs/MYSQL_COMPATIBILITY_HANDOFF.md) and [MYSQL8_RESULTS.md](MYSQL8_RESULTS.md).

The temporary database/account may be retained briefly for a coordinated follow-on migration test. Remove them after the fixture is no longer needed using only their exact recorded random names; keep the private manifest out of source control. No historical or working database is a cleanup target.

For an isolated SQLite comparison using the fixture's own storage/key, run `run.php <manifest> test-sqlite --filter 'ActionPlanTest|ReportTest'`. It explicitly selects an in-memory database. Do not pass the MariaDB-native `RecordGuardsTest.php` to that mode.
