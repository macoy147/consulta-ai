# Reviewed study-load enrollment import

September21,2026. Implemented and verified in version3.0. Working migration000050 is applied after a verified backup. Overall system readiness and institutional acceptance remain unfinished.

## Workflow

Administrator → Academic routing data → Enrollments → Import a study load. Select an active student, supply an image or selected PDF page, read and correct the fields, then choose Review matches. Every EDP must resolve to one active current-term class with the same subject and complete day/time schedule and exactly one active Faculty instructor. The screen shows the assigned instructor, all meeting blocks, additions and existing enrollment.

Saving requires a program name, institutional source reference, explicit verification and confirmation of each dropped class to restore. Import adds reviewed classes while preserving classes omitted from the selected page. Manual enrollment editing retains its explicit replacement/drop behavior. Both paths use the same revision, participant locks, complete-meeting validation, existing-booking protection and atomic audit. Neither recognition nor matching writes enrollment.

Student and Faculty OCR remain private unverified drafts. Admin supplies a document through this separate workflow; no owner directory enumeration, private-draft loading, implicit submission queue or automatic sharing was added. PDF pages remain browser-local. Standard OCR sends extracted text for parsing; optional local TrOCR receives the selected rendered image with existing temporary cleanup. Matching retains only bounded corrected fields in encrypted, private session state. It does not retain original document bytes, filenames or raw extracted text.

## Authority and matching

- Institutional IDs are exactly eight ASCII digits, preserving leading zeroes, matching current Student account validation. No fuzzy ID/EDP repair, internal-space removal, alternate-term fallback or name-order guessing. Name comparison folds Unicode whitespace and case; legacy incompatible identifiers require manual institutional review.
- Exactly one active in-date term must match the corrected year/semester. Supported weekday aliases expand all days. One explicit AM/PM or24-hour range must match every authoritative meeting; unsupported or partial schedules remain unresolved.
- Different lecture/lab EDPs remain distinct. Units/type remain extracted review fields and never change catalog units. A2-unit lecture plus1-unit lab does not conflict with a3-unit shared catalog subject merely because their row units differ.
- Missing, ambiguous, duplicate, inactive or conflicting rows block the whole reviewed import. Known sample flags/text markers and known truncated source output block readiness. These checks do not authenticate a document or make a false client flag trustworthy; institutional verification remains the authorized Admin's explicit attestation.
- Existing unverified enrollment cannot be promoted while omitted active classes remain unreviewed. At most40active classes may result. New/restored classes that conflict with a future active consultation are rejected without changing the booking.
- One random15-minute preview belongs to the Admin/session. It includes exact academic authority and enrollment revision. Fresh locked references are compared at commit. New preview, cancellation, expiry, revocation, changed references, stale revisions and replay cannot save a stale result.

## Schema and audit

Migration000050 adds only `study_loads.enrollment_revision`, default1 with a positive check. Original rows, item identities, history and triggers are preserved. There is no new table:26application tables plus password-reset infrastructure and migration bookkeeping remain28total. Rollback refuses any advanced revision.

`AcademicEnrollmentService` takes a server-owned merge mode and optional locked review callback. Participant accounts are locked in sorted order before academic rows. A newly observed instructor/candidate outside the locked snapshot forces fresh review. Manual and import saves increment the same revision. Audit records actor/load/term/counts/revision and server-owned source kind (`authorized_manual_entry` or `ocr_review`), excluding names, source narrative, raw OCR and document content. Legacy provenance is not backfilled or guessed.

## Verification

- Isolated service/matcher checks:82tests/291assertions. Native MariaDB10.4.32:81passed/281assertions; one transactional DDL case is checked through the standalone native migration probe instead.
- Populated SQLite/MariaDB000050 probes preserve28prior tables, all original fields and10/8history triggers. Positive constraints and safe/unsafe rollback controls pass.
- Five actual two-process races pass: first creation, concurrent manual/import revision, booking committed while enrollment writers wait, changed room/reference fingerprint, and changed instructor. Both writers are observed at participant locks; rejected attempts leave records unchanged.
- Final full isolated SQLite regression passed **684tests/5,388assertions**. Evidence: storage/testing-ocr-import-root-final/full-suite-final.xml. HTTP21/312 also passed on nativeMariaDB; malformed manual form redisplay passed1/28. One earlier full run loaded a test before its session-cookie fix was saved; the finished test passed alone, after the complete293-test prefix and in the final suite. Removing only that cookie fix reproduced the earlier failure. No assertion was weakened.
- Final8377 browser replay passed **13 grouped scenarios**,8fictional captures and zero JavaScript/server/external errors. Actual PNG and PDF page2 each had21/21exact subject cells and8/8semantically matching fields;6/8fieldstrings were literal matches, with correctly read semester/status text explicitly normalized. Every observation and edit is retained separately. This is one synthetic document, not general accuracy certification.
- Browser coverage includes normal image/PDF commit, exact instructor routing, omitted-course/item/history preservation, explicit restoration, unresolved/duplicate/identity/schedule blockers, cross-Admin/expired/revoked/stale/replayed reviews, pending-read/match invalidation, sample rejection and390px layouts. Two preliminary runs stopped on helper-only session-format/response-capture issues; final replay passed after those helpers were corrected.
- One inspected fictional1440×1100match screenshot was added to the public walkthrough and README. All **57landing images** passed desktop/mobile navigation, keyboard zoom/escape, focus return and no-script fallback with zero errors.

## Working upgrade

Backup `storage/app/private/development-backups/before-migration-20260921-122703-5dada5.sqlite` was verified before000050. All27prior non-migration tables retained original values;18corecounts, UTC appointment instants and10history triggers were preserved. Every existing enrollment received revision1;0private OCR files were present; integrity and foreign keys passed. No reset/reseed/import of working academic records occurred.

An initial temporary restart command placed spaces inside the router path; that launcher command was corrected without changing product code or data. The working application then passed five-role navigation across18pages, actual Student sampleOCR, Admin sampleOCR/matching rejection and cancellation, with zero case/draft/enrollment saves, browser errors, external requests or forbidden writes. Current server15612, reminder wrapper22592 and scheduler5668 were verified; runtime IDs must be checked before later process operations.

Private evidence: workspace-root `.tmp/ocr-import-20260921/browser/`; new helpers under `tools/ocr-import` and `tools/academic-enrollment`. Only inspected fictional screenshots may enter public storage.

## Remaining boundaries

This slice verifies student enrollment against existing authoritative offerings. It does not create classes, assign instructors, generate availability, import Faculty teaching loads, integrate registration uploads, prove official-document authenticity or establish representative OCR accuracy. Faculty verified import, unresolved TrOCR quality, actual MySQL8, institutional acceptance and broader manuscript reconciliation remain open. Working8002 retains its separate SQLite database, key, storage and session cookie. Frozen2.0, historicalMySQL8000 and retired8001 are preserved. MySQL remains the intended project database; MariaDB evidence does not establish actualMySQL8 parity.
