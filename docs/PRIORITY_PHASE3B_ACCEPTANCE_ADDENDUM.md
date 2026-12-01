# Phase 3B acceptance verification addendum

December 1, 2026. **PARTIALLY VERIFIED.** Native MySQL migration, history, locking and transaction checks passed on a separately created disposable instance. Real browser acceptance remains blocked. This is neither production-readiness acceptance nor full manuscript compliance.

## Baseline and preservation

Requirements follow the approved manuscript, SHA-256 `8ab9af06e5b8ca289198491625158f794f55545793f51363c52eb2c39b3077ba`, [Phase 3A](HITL_PHASE3A_HANDOFF.md) and [Phase 3B](PRIORITY_PHASE3B_HANDOFF.md). Manuscript anchors count `//w:body//w:p`: Figure 22/AI Architecture paragraph 871 and Functional Requirement G paragraph 4051 require mandatory authorized validation; Figure 14 paragraph 837 describes faculty oversight; Table 19 paragraphs 3697–3774 separates advisory evidence from human decisions. The manuscript was not edited.

Application code, routes, views, JavaScript, configuration, migrations, existing tests and frozen research artifacts are unchanged by this acceptance work. No Qwen inference, model alteration, retraining, DEV60/CAL90/Final90 execution or working application startup occurred. Working database credentials were not used. The working/production database was not connected to, migrated, reset, reseeded or modified.

New verification tools are `tools/priority-acceptance/native-profile.php`, `native-check.php` and `native-worker.php`. This addendum and short checkpoint/link updates are the only documentation changes. Private evidence, credentials, fixture databases, keys and logs are retained under `.tmp/priority-phase3b-acceptance-20261201/`, excluded from Git.

## Real browser acceptance: blocked

A fresh `cua.getState()` check returned **“The browser access host is unavailable”**, with no browser surfaces. Its first call encountered an inactive/reset tool kernel; retry produced that explicit availability error. Chrome appeared in the native application inventory, but this run did not acquire a usable browser tab or native Chrome window. The prior Phase 3B native Chrome access attempt timed out; it is historical evidence, not a new browser test.

| Requested browser check | Actual result |
| --- | --- |
| Assigned Faculty access and other-role exclusion | NOT RUN in a real browser |
| Qwen evidence, warnings, provenance and Possible Urgent display | NOT RUN in a real browser |
| Accept, override and unavailable/unsuitable manual review | NOT RUN in a real browser |
| Error handling, reload and validated queue values | NOT RUN in a real browser |
| Keyboard navigation and focus behavior | NOT VERIFIED |
| Long evidence wrapping and responsive layout | NOT VERIFIED |
| JavaScript console errors | NOT OBSERVED; no browser console session existed |

No HTTP client, DOM simulation, SQLite test or backend MySQL test is counted as browser acceptance. Earlier Phase 3B's 22 JavaScript tests and 11 stubbed-model HTTP checks remain their original forms of evidence. No new browser workflow or screenshot success is claimed.

## Native MySQL environment

An installed **MySQL Community Server 26.7.0** binary initialized a new data directory at `.tmp/priority-phase3b-acceptance-20261201/mysql-data/`. A separately launched owned instance bound only `127.0.0.1:18306`, with its own PID/error-log paths and X Protocol disabled. It used `--no-defaults`; no working MySQL configuration or data directory was loaded. The main successful schema was `consulta_acceptance_3b_20261201_r2`. Separate schemas in that same disposable instance held rollback/failure probes.

Every native helper fixes the host/port/schema and checks the instance's reported data directory before schema work. Environment, keys, storage/cache paths and application connection are overridden before Laravel starts. Migration administration used this instance's root account. DML, review and worker tests used a schema-limited account granted only SELECT/INSERT/UPDATE/DELETE. The working server's version, grants and configuration were not inspected or inferred from this fixture.

The instance was shut down through its guarded administrative connection after testing. Fixture data and earlier attempts were retained; no working service was stopped or restarted. `native-environment.json` records instance identity, actual application account, InnoDB/default engine, transaction isolation and SQL mode. This establishes the tested native profile only, not MariaDB or another server configuration.

## Native migration results

Actual Laravel migration files executed against populated native tables. Existing migrations through the prerequisites were applied to the new schema, followed by fictional seed records and an explicitly recorded historical human decision. Neither working seed data nor real concerns were copied.

| Check | Actual result | Evidence relative to private evidence root |
| --- | --- | --- |
| `2026_11_13_000120` upgrade | PASS: previous row values preserved; encrypted evidence/review fields added | `native-migrations-r2.json` |
| `2026_12_01_000130` populated upgrade | PASS: all 31 preexisting application tables' rows preserved, including original encrypted payload and human decision | `native-migrations-r2.json`, `migration-preservation.json` |
| Existing native guards after upgrade | PASS: all 13 prior trigger bodies preserved | `migration-preservation.json` |
| Provisional columns/history initialization | PASS: request/case priority nullable with null default; zero invented HITL decisions | `migration-preservation.json` |
| Automatic `000130::down()` | REFUSED as designed; existing rows retained | `native-checks-r2-final.json` |
| Direct `000120::down()` in a separate small rollback schema | Executed: original fields retained, but AI evidence/review columns removed | Same; this is a data-loss limitation, not a safe populated rollback |
| Deliberately failed `000130::up()` in a separate collision schema | Native error 1050 after earlier ALTER statements; those changes survived and the PDO transaction had already ended | Same; nontransactional partial DDL observed |

The first migration harness attempt failed while comparing schema-qualified table names, after 000120 ran. It is retained as `native-migrations.json` / `native-migrations.txt` and its original disposable schema. The harness was corrected to request unqualified names. A fresh schema, separate credentials and a new populated upgrade were then used for the successful r2 result. No existing schema was reset or silently repaired.

## Native enforcement, concurrency and rollback results

The final runner completed **11 native scenarios**: nine behavior/protection scenarios and the two rollback/failure characterizations above. These are standalone native checks, not PHPUnit assertion counts. The preceding nine-scenario run is retained separately.

| Boundary | Actual result |
| --- | --- |
| Pending intake and formal progression | Null official priority retained; in-progress, resolution, closure and ordinary referral gate refused pending validation |
| Explicit Qwen priority review | Authorized human review updated request/case priority together and recorded reviewer ID; original encrypted AI payload unchanged |
| Separate category/recipient validation | Qwen priority approval did not populate initial review metadata or unlock closure; duplicate priority review refused with 409 |
| Authorization and stale reviews | Student, unrelated Faculty, Dean, Guidance and Admin refused with 403; stale revision and hash refused with 409 |
| Append-only history | Native UPDATE, DELETE, REPLACE, duplicate-key update and INSERT IGNORE attempts all raised SQLSTATE 45000; original row unchanged |
| Application DDL boundary | TRUNCATE denied to the DML-only fixture account with native error 1142; DBA/privileged-DDL resistance is not established |
| Audit outage transaction | Injected audit failure rolled back request priority, case priority, review metadata, history and related row writes together; all table rows matched the pre-action snapshot |
| Competing reviews | Two real child PHP processes waited on native InnoDB participant locks; results were 200 and 409, with exactly one immutable priority decision |
| Authority revoked while waiting | A real worker waited on the actor lock; after the parent committed account deactivation, the worker returned 403 with zero partial decisions |
| Safety disposition | Authorized reasoned disposition appended evidence with `category_priority_approved=false`; unrelated Faculty and missing reason refused; ordinary closure remained blocked |

`native-checks-r2-final.json` and `.txt` contain the final scenario results. Worker `.json`, `.stdout`, `.stderr`, `.ready` and `.lock-waits.json` evidence is under `workers/`. Native `performance_schema` snapshots show waiting exclusive RECORD locks on the fixture schema's `users` table. The competing-review probe observed three wait edges; the revocation probe observed one. These are actual interprocess lock waits, not a mocked scheduler or SQLite substitute. They cover these races, not all possible load/deadlock patterns.

Priority payloads are fictional fixture data; no live Qwen extraction or model-quality acceptance is claimed. The checks execute the real application review/lifecycle/HITL services and database triggers. Native safety coverage tests the scoped disposition and closure boundary; it does not establish a complete native browser-to-specialist referral journey.

## Supplemental HTTP/authorization regression

**65 tests / 606 assertions passed**, with zero errors, failures or skips, on forced SQLite in memory and a new private storage/cache/key profile. The selected classes were `HitlEnforcementTest`, `HitlPublicationTest`, `PriorityDashboardTest`, `PriorityAiIntegrationTest` and `CaseAccessTest`. Their evidence is `sqlite-regression/focused.xml` and `focused-regression.txt`.

These fresh regressions exercise protected HTTP/Blade paths, role boundaries, pending formal/referral gates, stale/duplicate decisions, explicit overrides, publication controls, safety handoff and named-recipient response, audit rollback and privacy restrictions. They supplement the native checks; they are neither real-browser nor native-MySQL HTTP acceptance. The previous complete Phase 3B suite result remains historical and was not rerun or added to these counts.

No bypass was observed in the tested backend boundaries. Source/HTTP checks show the dashboard uses those same protected endpoints; a real-browser confirmation of the new interface remains outstanding. Phase 3A safety exceptions and permissions were preserved, not broadened.

## Remaining risks and next acceptance work

1. Restore a usable browser automation connection, then test the actual rendered page with fresh disposable records: accept/override/manual paths, unauthorized access, errors, reload, queue mapping, keyboard/focus, long evidence wrapping and console errors. None of these is newly certified by this addendum.
2. A direct 000120 rollback deletes AI fields. A failed 000130 upgrade can partially commit DDL, and its down method deliberately refuses automatic reversal. Review backup/restore and a forward-recovery procedure before any populated rollout; automatic recovery from partial installation is not verified.
3. Native results apply to this MySQL 26.7.0/InnoDB fixture and its controlled grants. Working server version/configuration/privileges, larger datasets, recovery under interruption and other lock/deadlock races remain unverified. The working database was not queried to resolve these gaps.
4. Live-model-to-browser integration, a complete native safety referral journey, institutional safety-policy approval, priority amendments and broader manuscript distress requirements remain outside the verified result. Frozen classifier/evaluation artifacts are unchanged.

## Reproduction and retained evidence

The three helpers fix the disposable profile; `initialize` refuses an existing schema/credentials file. Initialization and server startup used a new directory, `mysqld --no-defaults --initialize-insecure`, then a separate loopback process with explicit `--basedir`, `--datadir`, port, PID and log paths. Credentials are generated only in the ignored fixture directory. Never repoint this harness at working ports, credentials, schemas or storage.

With that owned instance running, the native commands were:

```powershell
$env:PAO_DISABLE='true'
php tools/priority-acceptance/native-check.php initialize
php tools/priority-acceptance/native-check.php verify
```

Do not rerun initialization over the retained fixture. The successful checks, earlier harness failure, lock snapshots, server logs, environment identity, source baseline and preservation verification remain under the private evidence root. Supplemental PHPUnit used its private `test-bootstrap.php` and ran serially. The three new PHP helpers passed syntax checks. No application source correction was made during acceptance.

## Acceptance status

**PARTIALLY VERIFIED.** Native MySQL protections and the stated rollback limits are evidenced; real browser acceptance is blocked. No production-readiness or full-manuscript-compliance claim is made.
