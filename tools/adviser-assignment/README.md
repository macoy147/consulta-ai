# Student adviser acceptance helpers

These helpers use a separate fictional application fixture on port **8378**, with an independent SQLite database, key, storage and session cookie. They never run against the working application or historical copies. No real mail or external model service is enabled.

Source `browser-env.ps1` and run `prepare-browser.php init` only after the actual adviser feature has been integrated. Initialization requires an empty exact fixture directory, applies actual migrations, seeds fictional records, and refuses a second initialization. The `state` mode is read-only. Runtime adviser, intake and account edits are exercised through actual application endpoints rather than private database edits.

The private fixture is workspace `.tmp/adviser-20260924/browser`. Its database, key, sessions, snapshots and captures remain ignored. Prepared fixtures do not establish acceptance until completed runs and their outcomes are recorded here.

## Verified browser workflow

September24,2026: **8 grouped browser checks passed**, with **7 fictional captures**, zero JavaScript errors, zero server failures and zero external runtime requests. The run exercised actual application forms and endpoints:

- Administrator navigation and unchanged global fallback without an individual current-term row.
- Different advisers for two students, exact verified-subject teacher, and Guidance/Dean precedence.
- Stale assignment rejection, new-request reassignment, unchanged historical ownership and denied access for the new adviser to an old case.
- Global disable, unaffected subject/office routing, unavailable individual recipient and deliberate use-global restoration.
- Individual assignment despite an unavailable or ambiguous enabled global recipient; ambiguous default rejection.
- Read-only historical term and malformed adviser input recovery.
- Guest and four non-Admin role denials; rejected Faculty self-designation with unchanged eligibility generation.
- Desktop and390px mobile layouts; unchanged academic tables and seeded transaction history.

Private evidence: `browser/results/browser-results.json`, `final-records.json` and seven PNG captures. The1440×1100 `admin-student-advisers-viewport.png` and `faculty-profile-adviser-viewport.png` were visually inspected for the public walkthrough. They contain only fictional seeded records.

Two earlier attempts are retained as `attempt-before-web-validation-helper-fix` and `attempt-before-profile-method-helper-fix`. The first expected JSON422 for a web validation response that correctly redirected. The second sent fetchPUT directly, which retained PUT across302 and looped; the helper now sends POST with the actual form's `_method` override. Both were helper corrections. The complete fresh replay passed without changing product validation.

```powershell
. ./tools/adviser-assignment/browser-env.ps1
php tools/adviser-assignment/prepare-browser.php init
# Start127.0.0.1:8378 from this app's public directory, with Laravel's normal
# development router and the same isolated environment.
node tools/adviser-assignment/check-browser.mjs
```

The last recorded fixture PHP process is18736. Process IDs become stale; verify command line, port and ownership before stopping a server. Initialization refuses an existing fixture; preserve earlier evidence before preparing a deliberately fresh run.

## Populated migration preservation

`check-migration.php sqlite` and the native equivalent both passed. All **28 prior tables** retained their exact stored values, including encrypted records, UTC appointment history and notification read state. All **10SQLite /8MariaDB triggers** were preserved. The new roster table starts empty; initial empty rollback succeeds, populated historical rollback refuses without changes, and database revision positivity and student/term uniqueness are enforced.

```powershell
php tools/adviser-assignment/check-migration.php sqlite
php tools/adviser-assignment/check-migration.php mysql "C:/Users/ggjaz/Downloads/captstone/.tmp/mysql-compat-adviser-isolated-20260924/fixture.json"
```

Native verification uses a **new isolated MariaDB10.4.32 instance on127.0.0.1:3317**, not MySQL8 or the working database. Its data directory, root credential source, restricted random schema/account manifest and results remain private under workspace `.tmp/mysql-compat-adviser-isolated-20260924`. Every native invocation verifies local host, schema/account identity, selected database and schema-only grants before Laravel boots. Mail is array-only. Never run independent suites concurrently against the same fixture.

The earlier3307 server was started using its unchanged existing configuration, but the old fixture no longer had database access. Creating a fresh restricted fixture there reached grant creation and failed with native error1030. The partial private recovery manifest remains in `.tmp/mysql-compat-adviser-20260924`. No historical database was migrated/reset, no broad grant was used, and no server table repair was attempted. A wholly separate3317data directory was initialized instead. The3306MySQL80service was unchanged.

Native focused suites passed **144 tests / 862 assertions**, with one additional DDL test skipped because the standalone populated migration probe replaces transactional DDL. Evidence: `.tmp/adviser-20260924/native-tests.xml` (113 passed / 753 assertions + 1 skip) and `native-routing-tests.xml` (31 / 109).

## Native concurrency

**Nine actual native races passed.** `check-concurrency.php` runs separate PHP processes and verifies two distinct database connections waiting at actual participant locks for every scenario:

1. Two administrators create the same initial student/term assignment: one save and one stale rejection.
2. Two administrators edit one revision: one save and one stale rejection.
3. Individual adviser changes while two general submissions wait: both reject the stale snapshot.
4. Recipient deactivation commits while submissions wait: both reject.
5. Global Faculty intake is disabled while submissions wait: both reject.
6. A second eligible global adviser is created while submissions wait: the membership generation advances, and both stale snapshots reject.
7. The current term becomes inactive while submissions wait: both reject.
8. A verified class instructor changes while subject submissions wait: both reject without acquiring a new participant late.
9. Different students submit concurrently: both save with distinct references derived from their actual inserted request IDs.

Rejected submissions leave request, case, routing, assessment, notification and event rows unchanged. Each successful roster write advances its revision and audit once. Evidence is `adviser-assignment/concurrency-result.json` under the isolated native fixture, with per-race barrier, mutation, query timing and outcome files. The verified fixture was returned to an empty migrated state after the run.

Two preliminary runs stopped at the roster-change scenario because the fictional title contained `assignment`, an existing subject-classification keyword. Those inputs correctly followed the global subject-intake route, outside the individual general/advising override. The helper now uses neutral hashed title suffixes and checks the actual general/subject classification before starting each worker. The final complete nine-race replay passed without a product change.

`race-worker.php` records only fictional query timing evidence privately. The runner refuses a nonempty fixture before setup and only refreshes its verified disposable schema after success.

```powershell
php tools/adviser-assignment/check-concurrency.php "C:/Users/ggjaz/Downloads/captstone/.tmp/mysql-compat-adviser-isolated-20260924/fixture.json"
```
