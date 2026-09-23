# Teaching-load import verification

These CLI checks exercise the Admin-reviewed Faculty teaching-load import using fictional records in disposable databases. They use the active application services, matcher and migration; no private class overrides are loaded.

Native commands require a leased, empty fixture created by `tools/mysql-compat`. The shared validator checks the manifest identity, database, local connection and schema-restricted account before application boot. Never supply a working database. Do not run two checks against the same fixture at once. Successful native runs reset only that validated disposable schema to the current migration baseline and verify zero users. Failures leave private evidence for inspection and must be followed by coordinated fixture cleanup.

From the application directory:

```text
php tools/teaching-load-import/check-migration.php sqlite
php tools/teaching-load-import/check-migration.php mysql /absolute/private/fixture.json
php tools/teaching-load-import/check-concurrency.php /absolute/private/fixture.json

php tools/mysql-compat/run.php /absolute/private/fixture.json test tests/Feature/TeachingLoadAssignmentTest.php tests/Feature/TeachingLoadImportMatcherTest.php tests/Feature/TeachingLoadImportHttpTest.php tests/Feature/ClassMeetingTest.php tests/Feature/ClassMeetingSchedulingTest.php tests/Feature/ClassMeetingAvailabilityTest.php tests/Feature/TeachingLoadOcrTest.php
```

The SQLite migration check creates a fresh ignored database with a separate key and storage. Native evidence is written beneath the validated fixture's `teaching-load-import` directory. Logs, SQL traces, credentials, databases and generated JSON remain private and must not be committed. Mail and optional AI services are disabled in these fixtures.

## Populated migration check

The probe temporarily removes empty migration000080 columns from the disposable schema, creates existing assignments and encrypted consultation records, then upgrades populated tables. It verifies:

- Four nullable provenance columns on `faculty_assignments`, no new table and no invented legacy verification.
- Original table values, existing database triggers, UTC appointment history and notification read state remain unchanged.
- Existing encrypted action plans remain readable.
- An empty provenance rollback is safe; a rollback containing verification history is refused.
- Zero/negative verification revisions and an absent reviewer violate the intended database constraints, with bounded database error codes.

## Concurrent writes and rollback

Nine scenarios use two independent native connections. The coordinator observes both writers at a controlled user or term row lock before releasing them:

1. Two Admins submit the same two-class revision: one complete batch succeeds.
2. Manual assignment to another Faculty competes with a two-class import: the loser leaves no partial assignment.
3. A schedule edit commits before import: both stale imports reject.
4. The selected Faculty becomes inactive: both imports reject.
5. The academic term ceases to be current: both imports reject.
6. A new verified enrollment changes the locked participant set: both imports reject.
7. Catalog units change without an offering revision change: the preview fingerprint rejects both imports.
8. A consultation booking commits first: the conflicting imports reject and preserve that booking.
9. A booking competes directly with a teaching assignment: one succeeds without a scheduling conflict or availability mutation.

A separate native database trigger rejects the second audit insert in a two-class batch. The check requires the intended trigger error and verifies that assignment records, both revisions, audits and related history exactly match the pre-operation snapshot. The temporary failure trigger is removed afterward.

## Recorded validation

On September24,2026, the active selection passed **146 tests /1,087 assertions on MySQL8.0.46**, with one DDL test skipped and replaced by the standalone populated migration probe. The active populated probes passed on SQLite3.49.2 and MySQL8.0.46, preserving30 original tables and13/11 existing triggers respectively. All nine native races and the second-audit rollback passed on MySQL8.0.46.

The same product draft previously passed147 tests /1,101 assertions on SQLite and146 /1,087 with one DDL skip on MariaDB10.4.32. Its populated MariaDB probe and nine actual races also passed. Draft and active selections overlap; their counts are not additive. These checks establish the bounded import and transactional behavior, not OCR recognition accuracy, official-form authenticity or whole-system completion. Real document measurements and browser acceptance are recorded separately.

## Browser and document acceptance

The browser helpers use only the guarded workspace `.tmp/faculty-import-acceptance-20260924/browser` fixture on **127.0.0.1:8380**, with a separate SQLite database, application key, storage, cache and `consulta_faculty_import_fixture_8380` cookie. Mail is an array transport. Initialization refuses an existing database; no reset operation is provided. Preserve completed evidence before preparing a fresh fixture. Never substitute a working database or private institutional document.

`source-fixture.json` contains original fictional Faculty identity and catalog values. `generate-source.py` creates a two-page PDF, with the teaching load on page2. Four printed rows represent three offerings: two meetings sharing an EDP, a separate laboratory EDP and a retained assignment. The lecture2/laboratory1 source credits deliberately differ from the shared subject catalog total3. An omitted active assignment and an omitted inactive assignment test preservation. These are test records, not an official form or institutional approval.

The source fields were checked against the [UP Diliman Faculty Service Record](https://nip.upd.edu.ph/app/uploads/2019/10/fsr_template.pdf) and [PNU blank Faculty Load report](https://pwebss.pnu.edu.ph/pnu/facultyload/facultyloadfulltime.pdf.php?FCODE=). The document layout, identities and values are original; no institutional seal, signature, workload policy or UC format is inferred from those references.

From the application directory, using PowerShell7, PHP8.4, Python with ReportLab/PyPDF, Poppler and the installed Playwright browser dependencies:

```powershell
. ./tools/teaching-load-import/browser-env.ps1
python ./tools/teaching-load-import/generate-source.py
pdftoppm -f 2 -singlefile -r 96 -png "$env:FACULTY_IMPORT_E2E_FIXTURE/source/teaching-load-two-page.pdf" "$env:FACULTY_IMPORT_E2E_FIXTURE/source/teaching-load"
php ./tools/teaching-load-import/prepare-browser.php init
```

Start PHP with the same environment, the application's `public` directory as its working directory, the absolute Laravel `vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php` router path and `-S 127.0.0.1:8380`. Check that the port is free first. A background PowerShell launch must use `Start-Process -WindowStyle Hidden`; record its PID and verify its executable and command line before stopping it. Then run, sequentially:

```powershell
node ./tools/teaching-load-import/check-browser.mjs
node ./tools/teaching-load-import/check-extension.mjs
php ./tools/teaching-load-import/prepare-browser.php state
```

The primary helper requires a fresh fixture. The extension requires the completed primary state and deliberately performs additional isolated saves. Both use actual local Standard/Tesseract and the existing PDF renderer. They save the original raw text and parsed values **before** comparing them with the fictional source or making an explicit correction. Responses are never replaced with successful OCR or matching data. Session-separation tests additionally use an explicitly reviewed Student fixture payload; those requests are not counted as OCR measurements.

On September24,2026, **7 primary groups plus4 extension groups passed**, producing13 captures with no JavaScript errors, server failures or external requests. The checks cover:

- Real PNG and selected PDF-page recognition, matching4 source rows to3 offerings, repeated EDP meetings, source-unit/type attestation and explicit inactive-assignment restoration.
- Invalid identity, unknown/inconsistent/duplicate/missing rows, known samples, absent source/attestation/restoration, cross-Admin tokens, cancellation, replay and delayed matching controls.
- Atomic assignment saves with stable pair identities, omission preservation, unchanged subject totals/meetings/bookings/cases/availability and unchanged private owner-draft hashes.
- Imported class blocks removing conflicting candidate consultation slots while unrelated availability remains; an actual new Student request reaching the verified subject instructor.
- Manual instructor saves clearing selected provenance, class edits preserving previous verification, and both making older reviews stale without partial writes.
- Student/Faculty review-state separation in both directions within the same Admin session, role/guest restrictions, full matched390px layout and keyboard access to verification controls.

| Measured input | Exact metadata | Exact row cells | Explicit correction |
| --- | --- | --- | --- |
| Original PNG | 5/5 | 32/32 | None |
| PDF page2 | 4/5 | 32/32 | Faculty ID `000OFAC-80` → printed `000FAC-80` |
| PNG reread, extension and mobile reads | 5/5 each | 32/32 each | None |

These are exact-string measurements on one fictional document rendered as an image and PDF, not a representative accuracy benchmark or a guarantee of perfect recognition. Every saved assignment still required a human source check.

Private evidence remains in `browser/results/browser-results.json` and `browser/results/extension/browser-results.json`, with separate raw observations, correction records, final snapshots and screenshots. The two inspected public candidates are `admin-teaching-load-import.png` and `admin-teaching-verification.png`, each1440×1100. Public screenshots contain fictional records only.

The first browser launch was stopped by sandbox subprocess restrictions before a browser operation; the permitted run passed. Two extension attempts used unsupported compact `MW` in the manual Student payload. A time-format change did not resolve it; explicit `Monday Wednesday` matched the existing contract and the extension passed. Both failed attempts remain private. An initial mobile capture caught the sidebar resize transition; the final helper waits until it leaves the viewport. None of these corrections changed product behavior. An earlier abandoned8394 fixture was discovered during preparation and left untouched; all accepted execution used the separate8380 root above.
