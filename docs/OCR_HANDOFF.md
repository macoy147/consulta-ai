# OCR handoff — development copy and preserved baseline

> Versioning decision, September 19: this is active **3.0 development**, branched from the frozen **v2.0.1** milestone. Its own SQLite database, storage and `consulta30_session` cookie use port **8002**. Older port8001/90 Percent Development checkpoints below describe the preserved 2.0 milestone. See VERSION_HANDOFF.md.

## Current development checkpoint — 2026-09-19

New work is in `90 Percent Development/Consulta.AI`, using its own SQLite database, storage, cookie and port 8001. The version 2.0 connection/recovery details below are historical. Run `start-consulta-development.bat` in this folder. Do not apply its historical MySQL setup to this copy.

The student OCR engine and sample remain Tesseract.js and the fictional Alex Sample image. Administrator enrollment verification is now a separate working form under Academic routing → Enrollments; it does not import or promote OCR drafts. New sample inputs and public reference distinctions are in SAMPLE_DOCUMENT_POLICY.md. The manuscript additionally names faculty TrOCR ingestion and other model pipelines; MANUSCRIPT_SCOPE_BASELINE.md records these outstanding requirements without claiming they are implemented.

Latest completed development milestone, September 19: **261 tests / 2,395 assertions passed** on isolated data, including **38 manual action-plan tests / 349 assertions**. Private drafts, publication, student acknowledgment, Philippine task due dates, staff completion/cancellation, revision protection and case-closure guards are now verified. The real workflow across roles, all 49 fictional walkthrough captures, actual sample OCR and landing checks passed. Evidence: workspace-root `.tmp/action-plans-browser-20260919/results/`; details in ACTION_PLAN_HANDOFF.md and INTERFACE_HANDOFF.md.

Staff navigate **Case → Action plans → New action plan → Publish to student**; students use **Case history → Case → Action plans → Acknowledge plan**. Private drafts and staff results are omitted from student output; limited referral access does not expose the originating office's plan. The guarded working upgrade added two plan tables after backup `storage/app/private/development-backups/before-migration-20260919-044355-e4e9e8.sqlite`, preserving all 18 core record counts and appointment instants. This manual workflow does not execute AI plan generation, task reminders or repeated follow-up meetings.

Previous reports milestone, September 19: **223 tests / 2,046 assertions passed**. All 49 fictional walkthrough pages, actual sample OCR and landing checks passed; four report pages were recaptured after spacing changes. Browser checks covered all four report roles, date filters, daily totals, empty periods, reset, actual Excel downloads and export audit entries. Five downloaded workbooks independently passed openpyxl validation for counts and absence of formulas or private identifiers. Evidence: workspace-root `.tmp/reports-browser-20260918/results/`; details in INTERFACE_HANDOFF.md. Earlier milestone counts remain historical in TIME_HANDOFF.md, AUDIT_HANDOFF.md and PROPOSAL_VERSION_HANDOFF.md.

Navigate **Reports → From / To → Apply dates → Download Excel**. Staff case analytics require full-case access; Administrator reports and every Excel export contain aggregate data only. Philippine calendar dates filter cases by opening date and referrals by sent date; case status totals use current status. Reports required no database migration. All five roles retain persistent in-app notifications and a working local reminder scheduler; active administrative audit and outdated-appointment protection remain implemented.

Original version 2.0 files/database remain preserved. OCR behavior and the Tesseract.js engine are unchanged; private OCR drafts remain unverified and separate from institutional records. Manual action plans are verified within the scope above. Remaining office workflows, automated follow-up and manuscript AI requirements are still pending, including TrOCR. The 90% readiness target has not been verified.

## Preserved version 2.0 OCR milestone

Updated: 2026-09-15
Status: first working OCR slice completed and verified.

Latest update: the user resumed work and requested professional working pages, with explanations and a screenshot walkthrough on the landing page. That cleanup and all 46 screenshots are complete; see `INTERFACE_HANDOFF.md`. The simplified OCR page passed the expanded real-browser check on 2026-09-15: all 8 identity fields and 21 subject cells matched the sample, and save/reopen/export, cancellation, review protections, invalid/oversized/blank images, and mobile layout passed. Full application suite: 32 tests / 336 assertions. User testing steps are in `OCR_TEST_CHECKLIST.md`. The sample button reads automatically; uploaded files need Read image. TrOCR remains future work. The connection recovery and pause notes below are historical; the original XAMPP database remains configured on port 3307.

## Local recovery history

Machine-specific database recovery records remain in the preserved local workspace and are not part of this source release.

## User decisions

- First AI feature: OCR for study-load documents, extracting student details and subjects.
- Use clearly labeled fictional samples while official school materials are unavailable.
- Internet references are authorized. The user can supply official examples later.
- Preserve work in files so development can resume if session usage runs out.

## Scope and architecture

- Tesseract.js 7.0.0 reads an image in the browser; no external OCR API or API key is required. The worker, six compatible engine variants, and English language model are bundled locally under `public/vendor/tesseract` (about 27.6 MiB total; each browser loads its selected variant).
- Student can inspect raw text, edit extracted fields/subjects, and save an unverified review draft.
- Drafts remain separate from verified enrollment, faculty assignment, routing, and schedule records. No database reset or migration is planned for this slice.
- An original fictional study-load image is included for testing. It is not an official UC/UCLM form.
- TrOCR remains a possible later engine. Microsoft's printed checkpoint targets single text lines, so it is not a drop-in full-page table parser.

## Completed behavior and files

- Student navigation **Study-load OCR**, plus a button on **Verified study load**. URL `/student/study-load/ocr`.
- Image picker and **Try the sample** run actual OCR on image pixels. Supported JPG/PNG/WebP up to 8 MB and 24 megapixels. Longest side is reduced to 3,000 pixels for recognition.
- Read progress, cancel, empty/unreadable-image handling, validation errors, timeout handling, local full-size image preview, and protection against overwriting unsaved corrections.
- Extracted student name/ID, program, year, section, semester, school year, printed enrollment status, and subject rows (EDP, subject code, type, units, days, time, room).
- Human review can correct/add/remove subjects. Original OCR text remains available. Changing a field invalidates the review checkbox.
- Confirmed review saves one private unverified draft per student; later visits restore it. Download exports the reviewed draft as JSON, always with `verified: false`.
- The image stays in the browser. Extracted text goes only to this application for parsing and saving. Uploaded image bytes are not sent to the server or stored.
- Controller: `app/Http/Controllers/StudyLoadOcrController.php`. Parser: `app/Services/StudyLoadOcrParser.php`. Routes: `routes/web.php` (`student.study-load.ocr`, `.parse`, `.draft`).
- Draft storage: local private disk, `ocr/study-load/{authenticated user ID}/draft.json`, normally under `storage/app/private`. Student cannot choose another owner's path. No new database tables or migrations.
- UI: `resources/views/proposal/study-load-ocr.blade.php`, `public/js/study-load-ocr.js`, `public/css/study-load-ocr.css`. Navigation in `resources/views/layouts/dashboard.blade.php`.
- Sample: `public/samples/study-load-sample.png` and editable `.svg`; expected text in `tests/Fixtures/study-load-sample.txt`.
- Runtime: `tools/ocr-assets` contains pinned packages/lockfile, asset-copy script, license sources, runtime and workflow browser checks. Its `node_modules` is ignored; checked-in browser assets run without an npm build.
- Updated README and shared AI-placeholder wording to identify OCR as available while remaining AI features stay pending.
- Root `AGENTS.md` directs later sessions to `PROJECT_CONTEXT.md` and this handoff.
- The version 2.0 working tree already contained many changes before this task. Preserve them; do not attribute every current diff to OCR. Version 1.0 was not edited.

## Verification completed

- Full Laravel suite: **32 tests, 335 assertions passed**, using SQLite `:memory:`. New OCR cases: **10 tests, 123 assertions**. Tests check parser behavior, noisy text, required review, limits, ownership/roles, private storage, and unchanged official records.
- Real headless Edge browser checks passed against a separately seeded disposable SQLite database and separate storage, not the user's working database.
- Actual OCR read **Alex Sample / 20000001 / BSIT** and all three rows exactly (IT311, IT312, GE107, including EDP, type, units, days, times, rooms) from the PNG. This is a clean synthetic fixture, not a measured accuracy result for real institutional forms.
- Browser workflow verified sample and normal file-picker reading, editable corrections, saved-draft restore, JSON export, required re-review after edits, reread protection, cancelled sample requests, unsupported-file rejection, local full-size preview, and mobile overflow behavior.
- All OCR/runtime requests remained on loopback with external requests blocked; no browser errors were observed.
- JavaScript syntax check and Git whitespace check passed. Desktop and mobile screenshots were inspected.
- Evidence: workspace-root `.tmp/ocr-browser-20260914/results/{workflow-results.json,actual-sample-extraction.json,ocr-desktop.png,ocr-mobile.png}`. Disposable database/storage live in the parent folder. Never use these demo records as official data.

## Running and checking this slice

Start version 2.0 as usual. No new migration, reset, npm build, model download, or API key is needed for OCR. Sign in as a student, choose **Study-load OCR**, then **Try the sample**. Official school materials are not needed to demonstrate this first slice.

For backend checks, force `DB_CONNECTION=sqlite` and `DB_DATABASE=:memory:` before `php artisan test`. For asset regeneration or standalone runtime smoke tests, see `tools/ocr-assets/README.md`. The browser workflow script requires `OCR_E2E_BASE_URL` pointing to a disposable seeded loopback test instance and `OCR_E2E_OUTPUT` pointing to a writable evidence directory. It signs in with the existing student demo account and saves sample drafts; never aim it at the working database/storage.

## References consulted

- Tesseract.js: https://github.com/naptha/tesseract.js (browser OCR and image support; PDF input requires extra handling).
- Microsoft TrOCR printed model: https://huggingface.co/microsoft/trocr-base-printed (single-text-line recognition).
- Official University of Cebu portal: https://students.uc.edu.ph/ (public login page only; no official study-load template obtained).
- Root PROJECT_CONTEXT.md: previously recorded UCLM study-load fields and EDP + academic term faculty-mapping rule.
- Official University of Cebu BSIT prospectus: https://enrollment.uc.edu.ph/college/PROS/ITCS/%28BSIT%292023-2024_BSIT.pdf (academic terminology only; not an official study-load layout). See `OCR_SAMPLE_REFERENCES.md` for source distinctions.

## Remaining work

- Obtain an authorized, redacted official study-load example when the user can provide one; adapt parsing and evaluate varied real layouts, rotated/blurred photos, and recognition accuracy.
- This first slice handles printed English images. Native PDF intake, handwriting, multiple pages, more than 40 rows, and TrOCR are not implemented. PDF users can supply a screenshot of the page.
- Unfamiliar headers/row patterns can require manual correction; parser warnings and raw text expose omissions. No instructor is inferred from the image.
- Institutional verification/import into official enrollment is future work. A student's review does not establish official enrollment. Any future importer must preserve the existing authoritative EDP + academic term + faculty-assignment routing rule.
- No further user opinion or approval is needed for the completed first slice. The user explicitly said to proceed independently while they may be asleep.
