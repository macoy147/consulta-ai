# Verified enrollment checks

These helpers verify shared manual enrollment and OCR-reviewed enrollment persistence in disposable fictional data. They do not read the working application's database, private draft files or encryption keys.

## Persistence contract

`AcademicEnrollmentService::save(StudyLoad $enrollment, array $input, User $actor, bool $mergeOnly = false, ?callable $lockedReview = null)` returns a fresh verified load. New records require `enrollment_revision = 0`; edits require the exact current positive revision. The service rechecks the active Admin, Student, unique current term, active offerings/subjects, exactly one active Faculty instructor and every normalized class meeting before writing.

Manual replacement marks omitted active items dropped and reuses their identities when reenrolled. The server-owned merge mode preserves omissions and requires explicit `restore_dropped_offering_ids` for dropped classes. It cannot promote omitted rows from an unverified load or exceed 40 active classes. New or restored class commitments cannot overlap the student's future active consultations, including meetings across Philippine midnight. Rejections leave those consultations unchanged.

Participants lock first in ascending ID order, followed by current term, enrollment, offering, assignment and meeting reads. The optional trusted callback receives current loaded context before any write: existing enrollment with all items, or `null` if absent; selected student; selected term; current terms; exact identity candidates; and selected EDP candidates with subject, meeting and instructor relations. The OCR matcher recomputes its fingerprint without issuing extra queries. A changed participant or candidate set requires another review.

The first OCR bridge supports exact eight-digit ASCII institutional IDs, preserving leading zeroes. EDP matching uses the existing ASCII code contract and case-equivalent candidates within the current term. It does not silently repair whitespace in stored IDs or EDPs. Manual enrollment does not require rewriting historical account identities.

Migration `2026_09_21_000050_add_enrollment_revision.php` adds one positive revision column, defaulted to 1, without changing original values or adding a table. Rollback refuses any advanced revision. Source references remain on the enrollment; audit facts contain bounded counts/revision and only the server-owned source kind `authorized_manual_entry` or `ocr_review`. Document text and source references are excluded from audit facts.

## Commands and isolation

Run from the application directory with PHP 8.4 and installed Composer dependencies:

```powershell
php tools/academic-enrollment/check-migration.php sqlite
php tools/mysql-compat/run.php <private-fixture-manifest> test tests/Feature/AcademicEnrollmentTest.php tests/Feature/StudyLoadImportMatcherTest.php
php tools/academic-enrollment/check-migration.php mysql <private-fixture-manifest>
php tools/academic-enrollment/check-concurrency.php <private-fixture-manifest>
```

The SQLite migration probe creates a fresh ignored database and storage directory. Native checks reuse the guarded local fixture from `tools/mysql-compat`: its manifest must name the random test schema and restricted schema-only account. Never run native helpers simultaneously or point them at an application schema. Migration and race probes require an empty fixture, seed fictional records, and refresh only that guarded schema after success. Failed probes retain evidence for inspection.

The native PHPUnit suite intentionally skips one in-transaction DDL test because MariaDB DDL commits implicitly. The standalone migration probe performs that preservation, positive-constraint and rollback-refusal check on the native engine. SQLite tests additionally exercise case-equivalent EDP duplicates that the MariaDB fixture's case-insensitive unique index rejects at insertion.

## Verification evidence

The shared enrollment and matcher suites passed **82 tests / 291 assertions on SQLite**. MariaDB passed **81 tests / 281 assertions**, with the one transactional DDL case skipped and independently verified by the native migration probe.

Populated migration probes passed on SQLite 3.49.2 and MariaDB 10.4.32, preserving all 28 preexisting tables and every original column value, including source references, timestamps, item identities, class blocks and appointment records. The table count is unchanged. Private encrypted plan data still decrypts; all original triggers remain (10 SQLite, 8 MariaDB). Positive revision enforcement, safe initial rollback and refusal after revision advancement passed.

The native race helper starts two real PHP/database connections and verifies both are waiting at their participant-lock query before releasing the parent transaction. Five scenarios passed:

| Scenario | Observed outcome |
| --- | --- |
| Simultaneous first enrollment | One revision-1 enrollment and one audit; second submission stale |
| Manual edit versus merge, same revision | One revision increment and one audit; second submission stale |
| Consultation committed while new-class enrollments wait | Both enrollments rejected; original load/items and committed appointment unchanged |
| Class room changed after preview while imports wait | Both imports rejected by the locked matcher fingerprint |
| Assigned instructor changed while imports wait | Both imports rejected before any enrollment write |

The last two scenarios use direct fictional fixture writes while holding the participant lock, to test visibility and stale-reference rejection. They do not replace validation of the normal Admin edit endpoints. The consultation race uses the real scheduling service to commit the appointment.

Ignored native evidence is under workspace `.tmp/mysql-compat-20260921/repeated-appointments/academic-enrollment/`, with final suite XML at `.tmp/mysql-compat-20260921/enrollment-matcher-final.xml`. SQLite migration evidence is in a newly generated `.tmp/repeated-preparation-20260921/sqlite-*/academic-enrollment/` directory. The application regression and browser import checks are recorded separately by the feature handoff.

MariaDB 10.4.32 is the tested MySQL-protocol engine. This evidence does not establish MySQL 8 compatibility, production capacity, institutional source authenticity or universal OCR accuracy.
