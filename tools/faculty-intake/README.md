# Faculty consultation intake checks

These helpers validate current-class and explicit-adviser intake, immutable consultation origin, Student visibility, review and scheduling boundaries. They use disposable fictional fixtures. They never reset the working database, share its sessions or send email.

## Service and HTTP checks

Run `tests/Feature/FacultyConsultationRequestServiceTest.php` and `tests/Feature/FacultyIntakeHttpTest.php` with the application's isolated test configuration. The active migration and real routes/views are exercised without private class overrides. Final SQLite passed **38 tests /231 assertions** after the Faculty explanation correction; actual MySQL8.0.46 passed **38 tests /228 assertions** before that text-only correction, with no skips. The three additional SQLite assertions check the corrected source/context wording and retained matched terms. This selection overlaps broader regression totals.

For native checks, use an existing, exclusively leased manifest accepted by `tools/mysql-compat/bootstrap.php`. That guard verifies the loopback endpoint, exact disposable schema/account and schema-only grants before exporting the isolated environment. Do not substitute the working MySQL connection. From the application directory:

```powershell
php tools/mysql-compat/run.php '<isolated-fixture-manifest>' test tests/Feature/FacultyConsultationRequestServiceTest.php tests/Feature/FacultyIntakeHttpTest.php
php tools/faculty-intake/check-migration.php mysql '<isolated-fixture-manifest>'
php tools/faculty-intake/check-concurrency.php '<isolated-fixture-manifest>'
```

Run these sequentially while holding the fixture lease. The standalone helpers require zero existing users, seed only fictional data and rebuild only that validated disposable schema after success. A failed helper preserves evidence; inspect the failure and fixture identity before cleanup. Native output is stored under the manifest directory's `faculty-intake` folder, separate from earlier private draft evidence.

## Origin migration preservation

```powershell
php tools/faculty-intake/check-migration.php sqlite
```

The SQLite command creates a new isolated database/key/storage beneath the workspace's ignored `.tmp/faculty-intake-20260924`. The native command uses the leased manifest. Both first migrate the disposable database, remove the empty000090 origin columns, populate earlier records, then exercise the actual migration.

The probe preserves all original values in30 existing tables, including encrypted action-plan history and old null/unrecorded request origins. It verifies valid Student/Faculty author pairs, invalid or incomplete pairs, case-sensitive source values, immutable origin updates, `REPLACE` rejection, ordinary request-status updates, safe rollback while all origins are empty, repeated-up refusal, and refusal to discard populated provenance. SQLite integrity/foreign-key checks also pass. Existing guards are preserved:13 on SQLite and11 on MySQL;000090 adds two origin guards and no table. The active probes passed on SQLite3.49.2 and MySQL8.0.46. This is compatibility evidence, not a working database conversion.

## Actual concurrent submissions

The concurrency helper uses two independent native connections and observes both writers waiting at real participant locks before changing authoritative state. Eight scenarios cover:

- Concurrent Student/Faculty submissions with distinct inserted-ID references and actual author origins.
- Enrollment revision, exact instructor, Student availability, Faculty role, adviser assignment, general Faculty channel and current-term changes before the blocked writers resume.

Both stale writers must reject without partial request, case, routing, assessment, event, notice or audit effects. A separate real database audit trigger deliberately fails the last write and proves rollback of the whole Faculty submission. All eight scenarios and the trigger rollback passed on actual MySQL8.0.46. Separate POSTs remain separate consultations; no request-idempotency guarantee is claimed.

## Full application browser acceptance

`browser-env.ps1`, `prepare-browser.php` and `check-browser.mjs` target only `http://127.0.0.1:8381`, with their own SQLite file, private storage, key and `consulta_faculty_intake_fixture_8381` cookie under ignored `.tmp/faculty-intake-20260924/browser/fixture`. The preparation helper refuses an existing database and requires actual000090 routes/schema. Existing pinned local concern models must already be installed; no model download occurs.

In a dedicated PowerShell process, load `browser-env.ps1`, run the preparation helper, and start the application on8381. In another process with the same fixture environment, run the browser check:

```powershell
. ./tools/faculty-intake/browser-env.ps1
php tools/faculty-intake/prepare-browser.php init
php artisan serve --host=127.0.0.1 --port=8381 --no-reload
```

```powershell
. ./tools/faculty-intake/browser-env.ps1
node tools/faculty-intake/check-browser.mjs
```

The helper checks scoped class/adviser identity selection, `no-store` responses, attestation and forged/stale-input rejection, actual Faculty provenance visible to the Student, pending clarification/review gates, real local model output with Faculty sentiment suppressed, review/proposal/Student confirmation, existing Student intake and mobile layout. It writes only fictional test records and captures. It blocks outside browser requests, records unexpected server/browser errors and respects server-supplied rate-limit cooldowns. Results, actual inference metadata and screenshots remain in the private fixture results folder. Intercepted sentiment UI checks performed separately are not described as model inference.

The full application browser acceptance passed **nine groups** with four fictional captures, actual local model inference, Student confirmation, zero browser errors, zero external browser requests and zero unexpected server failures. A subsequent **two-group bounded replay** verified corrected Faculty explanation text in newly created class/adviser requests, refreshed the Student screenshot, repeated actual model inference with null sentiment, and preserved the earlier accepted workflow records. `result.json` and `source-correction-result.json` are separate evidence; do not report the bounded replay as a second full run. The final source captures use the `-final.png` suffix. One server-requested47-second cooldown was respected during the full run. Earlier attempts exposed helper setup issues (server working directory and an HTML429 response), not a failed origin mutation. The first native draft race startup also used a relative manifest; public helpers now resolve it before spawning workers. Previous evidence is retained privately.
