# OCR-import browser verification

The helper exercises the real local OCR reader and administrator verification flow using one disposable fictional fixture. It never runs against the working application or historical copies.

## Verified run

September 21, 2026: **13 grouped browser scenarios passed**, with **8 fictional screenshots**, no browser errors, no server failures and no external runtime requests.

Actual PNG and selected PDF page 2 each read all **21 subject cells exactly**. Six of eight field strings matched the normalized fixture strings literally; the other two were correctly read source variants: `1st Semester` was changed to `First Semester`, and `OFFICIALLY ENROLLED` to title case. All eight field meanings matched. Raw observations and every edit are recorded separately; this is one synthetic document, not a general OCR accuracy certification.

The passing run covered:

- Actual image and two-page PDF recognition, correction, exact three-row matching, explicit source verification, save and reload.
- Leading-zero student/EDP identifiers, complete MWF/TTh schedules, separate lecture/lab EDPs, and preservation of catalog units.
- Addition of one lecture, explicit restoration of one dropped laboratory, preservation of the omitted enrolled course and existing item identities.
- Student verified-load display and a real new subject request reaching the exact assigned instructor.
- Unknown/duplicate EDP, wrong subject, missing day, incorrect full time and identity mismatch blockers.
- Required source/verification/restoration, cross-Admin token rejection, cancellation, superseded previews and duplicate commit.
- Old commit controls hidden/disabled while a delayed real matching request or a newly started read is pending.
- Expired preview and revoked Admin denial using the narrowly scoped fixture controls described below.
- Real instructor reassignment after preview causing a stale rejection while an existing request retains its historical faculty.
- Student, Faculty, Dean and Guidance role denial, public-sample rejection, unchanged owner draft hashes, and 390px layouts.

The synthetic source remains visibly labelled fictional. The test's verification checkbox represents an explicit fictional staff attestation; OCR does not authenticate documents. There is no production bypass. Sample flags are rejection signals, never proof that an unflagged document is official.

## Files and fixture

- `browser-env.ps1`: isolated SQLite, private storage, independent key/cookie, array mail and disabled unrelated model engines.
- `fixtures/expected.json`, `fixtures/study-load.html` and `fixtures/study-load-two-page.html`: inspected, fully fictional text templates for the reproducible fixture.
- `prepare-browser.php`: guarded empty-fixture initialization, missing-template copying, read-only snapshots and two exact-fixture controls.
- `generate-source.mjs`: copies missing templates and renders missing private PNG/PDF inputs using the installed local browser.
- `check-browser.mjs`: real browser workflow and record-preservation assertions.

The fixture root is workspace `.tmp/ocr-import-20260921/browser`; its port is **8377** and cookie is `consulta_ocr_import_fixture_8377`. The three fictional text templates are tracked. Their private working copies, generated PNG/PDF, SQLite, keys, sessions, raw OCR results and screenshots remain ignored. No real student document is included.

Prepare only an empty fixture after sourcing `browser-env.ps1`, then run `prepare-browser.php init`. It copies only missing templates, uses the actual migrations and seeder, and refuses an existing database. The `templates` mode only copies missing input templates and can be checked independently of initialization. No `migrate:fresh` or working configuration changes are supported.

Run `generate-source.mjs` with the same environment. Existing expected values, HTML and generated PNG/PDF files are preserved; exclusive file creation prevents accidental replacement even if helpers run concurrently. Use a deliberately prepared fresh fixture when different source documents are needed. Start the PHP development server on 127.0.0.1:8377 with its working directory set to this app's `public`, then run `check-browser.mjs` with the same isolated environment.

The final local PHP process was **8080** when recorded; verify process command line and fixture ownership before stopping any process. Runtime IDs may become stale.

## Controlled boundaries

The expiry helper requires the exact fixture path, testing environment, database/storage/cookie and a SHA-256 hash matching exactly one private preview. It decrypts only that fixture session and changes its expiry to the past. This tests the real expiry gate without waiting15minutes. The revocation helper can deactivate only the named synthetic second Admin. Neither is an application route or production hook.

For commits that immediately redirect, the browser helper captures and forwards the actual server response bytes before navigation. It sends one unchanged request and does not invent response values.

The first two attempts are preserved under `attempt-before-session-fixture-fix` and `attempt-before-response-capture-fix`. They exposed helper issues: an outdated PHP-session serialization assumption and a Playwright body-capture race during immediate navigation. Both were corrected; the final complete replay passed. Initial route/table-alias setup mistakes were also corrected before the main run.

## Evidence

Private evidence under the fixture:

- `results/browser-results.json`: scenario results, errors, request types and recognition counts.
- `results/final-records.json`: fictional final database snapshot and draft hashes.
- `results/image-recognition.json` and `results/pdf-page-2-recognition.json`: observed text, exact-cell counts and explicit formatting edits.
- Three desktop full-page/1440×1100 viewport pairs and two mobile captures.

These checks do not establish official-form acceptance, broad OCR accuracy, faculty verified import or production concurrency. Separate PHP/native-database checks are recorded by the feature handoff.
