# Request clarification verification

Clarification connects a submitted academic consultation with its actual assigned Faculty member and owning Student. A Faculty question, Student reply or Faculty cancellation preserves the original request and case status. Questions, replies and cancellation reasons are encrypted; generic notices, events and audit facts contain no private body text. Current participant checks exclude unrelated Faculty, adviser-roster membership, office referrals and Administrator access.

An unanswered question blocks assessment review, concern-model preview, scheduling, rejection and generic case-status changes. A reply or reasoned cancellation clears that gate. Review forms and model-preview fingerprints include the latest clarification ID and revision, so a completed exchange also invalidates older review input. Concern-model analysis continues to use the original concern title and description, not the clarification response.

A completed exchange remains readable after an authorized policy-category review while the request and case remain academic and Faculty-owned. True policy/welfare request types, office ownership and welfare categories still exclude the private exchange. A policy category does not permit a new question.

## Disposable fixtures

`bootstrap.php` supports a fresh SQLite file or a pre-created restricted native fixture manifest. Native validation checks the random disposable database/account identity, current database and schema-only grants through `tools/mysql-compat/bootstrap.php`. Working databases and stored application credentials are not accepted as fixture manifests. Mail uses the array transport. Run native checks only while holding an exclusive lease on that fixture.

```text
php tools/clarification/check-migration.php sqlite
php tools/clarification/check-migration.php mysql <private-fixture-manifest>
php tools/clarification/check-concurrency.php <private-fixture-manifest>
php tools/mysql-compat/run.php <private-fixture-manifest> test --filter "ClarificationServiceTest|ClarificationHttpTest" tests/Feature
php tools/mysql-compat/run.php <private-fixture-manifest> test tools/mysql-compat/RecordGuardsTest.php
```

Migration and concurrency checks require an empty disposable schema, seed fictional records and rebuild that isolated schema after successful native checks. They write evidence beneath the manifest directory's `clarification` folder. Separate feature tests use transactional fixtures. No helper resets or seeds the working application.

## Migration and immutable history

Migration `2026_09_24_000070_create_request_clarifications.php` adds one table, bringing the schema through this migration to 30 total tables including migration bookkeeping and password-reset infrastructure. A generated unique pending-request key allows at most one unanswered question per consultation. Three database guards enforce initial state, one terminal response or cancellation, immutable question/history fields, positive revisions and refusal of DELETE or REPLACE. Rollback is allowed only while the clarification table is empty.

The standalone migration probe compares all 29 prior tables and their original values, preserves existing triggers, decrypts existing action-plan data and new exchange records, checks unchanged parent records, verifies body-free generic effects and proves populated rollback refusal. Native DDL runs outside feature-test transactions. Guard tests accept only expected database signal or constraint codes; syntax/configuration errors cannot count as successful protection.

## Recorded backend and native results

Verified September 24, 2026:

| Check | Result |
| --- | --- |
| SQLite focused backend | 37 tests / 267 assertions passed |
| SQLite HTTP integration | 10 tests / 136 assertions passed |
| MariaDB 10.4.32 final backend and HTTP | 47 passed, 0 skipped; 402 assertions |
| MySQL Community 8.0.46 final backend and HTTP | 47 passed, 0 skipped; 402 assertions |
| SQLite migration preservation | 29 prior tables / 10 prior triggers preserved; 3 new guards |
| MariaDB and MySQL 8 migration preservation | 29 prior tables / 8 prior triggers preserved on each engine; 3 new guards |
| MariaDB and MySQL 8 actual concurrency | All 8 races passed on each engine |
| Native record guards and real database failure rollback | 11 tests / 128 assertions passed on each engine; 0 skipped |

The native assertion count is one lower than SQLite because the feature test's `INSERT OR REPLACE` branch is SQLite-specific. Both native engines execute the equivalent REPLACE checks in the standalone probe; there are no skipped tests in either native selection. Both final native selections include the two policy-category history regressions.

Each race starts two independent native connections and observes both blocked on actual participant row locks before release. Cases cover duplicate questions, question versus assessment acceptance, reply versus cancellation, account deactivation before asking, Student role change before reply, pending question versus generic closure/status, stale review/rejection after a committed reply, and reviewer deactivation before assessment acceptance/rejection. Successful transitions produce exactly one history change and audit; failed competitors leave no partial effects.

Native `RecordGuardsTest` additionally injects actual event, audit and notification database failures during ask, reply and cancellation, including rollback of prior-notice invalidation. All 11 guard tests and 128 assertions pass on both native engines, with no skipped tests.

These checks verify the named state, permission and database boundaries. They do not establish institutional approval, production capacity or general AI accuracy. Browser acceptance, working upgrade and publication are recorded separately.

## Browser fixture and acceptance

The browser helpers use only the exact fictional fixture at workspace `.tmp/clarification-20260924/browser` on `127.0.0.1:8379`. Its SQLite file, application key, compiled views, storage, session cookie and file cache are independent. Mail uses the array transport; the browser blocks external requests. `prepare-browser.php init` refuses to initialize an existing fixture. Its `state` mode is read-only. Fixture setup creates three fictional requests; all tested questions, replies, cancellations and Faculty reviews use actual HTTP endpoints and forms.

From the application directory, with the local PHP and Node executables available:

```powershell
. ./tools/clarification/browser-env.ps1
php tools/clarification/prepare-browser.php init
$clarificationRouter = Join-Path (Get-Location) 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'
Start-Process -FilePath (Get-Command php).Source -ArgumentList @('-S', '127.0.0.1:8379', '-t', '.', ('"' + $clarificationRouter + '"')) -WorkingDirectory (Join-Path (Get-Location) 'public') -WindowStyle Hidden -RedirectStandardOutput (Join-Path $clarificationFixtureRoot 'server.stdout.log') -RedirectStandardError (Join-Path $clarificationFixtureRoot 'server.stderr.log')
node tools/clarification/check-browser.mjs
```

The router must start with the `public` directory as its working directory. Web validation follows the application's redirect-and-error behavior; browser checks verify the displayed error and unchanged records. They do not assume API-style JSON errors on web routes.

The acceptance groups cover:

- A Faculty question, unchanged parent state, and pending gates for review, rejection, model preview, scheduling and case-status changes.
- The exact Student notification link, submitted reply, immutable response and returned Faculty notification, without private text in generic notices or audit facts.
- Stale review/reply rejection and an actual manual review to the policy-exception category; the original Student and Faculty retain readable history while new clarification remains unavailable.
- Reasoned cancellation, invalidated old notification, subsequent rounds, stale-response isolation, cross-request binding and escaped markup.
- Guest, other Student/Faculty, Administrator, Dean and Guidance denial, with legitimate login audits recorded before denied-write comparisons.
- Malformed, oversized and extra-field input without partial effects.
- Keyboard access to the Student reply form and both participant pages at a 390px viewport without horizontal overflow.

Results and original screenshots are private under `browser/results`. Only the clean fictional Student reply and Faculty answered-state images are intended for the public walkthrough. Mobile security-case captures include literal escaped markup and remain private evidence.

Final September 24 browser replay, including the policy-category history correction: **7 groups passed, 6 captures, 0 JavaScript errors, 0 server failures and 0 external requests**. Evidence is `browser/results/browser-results.json` and `final-records.json`. Public-ready aliases are `student-request-clarification.png` (1440 × 1221) and `faculty-request-clarification.png` (1440 × 1880); these are copies of the original full-page captures, not additional test cases. Both desktop states and both mobile pages were visually inspected.

Earlier helper attempts are retained: an incorrect router startup directory, an API-status assumption on web validation, a case-sensitive assertion against a CSS-capitalized label, and a snapshot taken before legitimate role-login audit entries. Those were test-helper errors; the acceptance corrected the assertions without changing product behavior. The completed initial browser run is retained separately before the additional policy-history regression.
