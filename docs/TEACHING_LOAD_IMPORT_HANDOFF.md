# Reviewed teaching-load import

## Current status — September24,2026

Implemented, verified and deployed in the local working app against clarification source `7935d62ccdbfe8378157e7db33d35375fbc8341b`. Published and verified on origin/version-3.0 at `72fb30863e2a9e7e0f9523be5027524c1e385b99`; frozen2.0 references remain unchanged. The overall readiness goal remains incomplete. Faculty OCR drafts stay owner-private and unverified; the separate Admin import performs explicit institutional review.

## Workflow and authority

The Administrator opens Academic routing data → Classes & instructors → Import a teaching load. Supply an independent institutional image or PDF page, select the exact Faculty account, read and correct every row, then review the matches. An explicit institutional-source reference and verification acknowledgment are required before committing. This does not grant Admin access to the Faculty member's private OCR drafts.

The matched account must be active with an exact institutional ID, normalized name and consistent staff-profile identifier. The document must identify the unique current term and exact existing EDP, subject and section. Every source meeting must match the complete existing weekday, time and room schedule. Multiple printed rows for one EDP are grouped; missing, additional, duplicate or overlapping blocks prevent verification. The import creates no accounts, class offerings, subject definitions or meeting blocks.

Course units and class components are distinct. The catalog holds subject-level units, with no offering-level lecture/lab unit or class-type authority. Repeated meeting rows for the same EDP must show consistent numeric units and are never summed. Separate lecture2/lab1 EDPs can validly reference a3-unit subject. Printed units/types and catalog differences remain visible for explicit source review; the system does not falsely claim an automatic match or overwrite catalog values.

Unassigned classes can receive the selected Faculty; existing assignments to that same Faculty can be reverified. A previously inactive pair requires explicit restoration. Another or ambiguous current instructor prevents the import until separately reviewed. Omitted active/inactive assignments remain unchanged. A selected PDF page does not replace the entire teaching roster.

## Persistence and scheduling

Migration000080 adds four nullable fields to the existing `faculty_assignments` table: `source_reference`, `verified_by`, `verified_at` and `verified_schedule_revision`. **No new table.** Existing assignments retain their original authority and receive no inferred verification. The source reference, actual Admin, UTC timestamp and resulting offering revision are recorded only on a successful commit. A subsequent class edit leaves a visible previous verification; a manual reassignment clears OCR provenance only on its newly selected pair.

A single transaction validates the complete batch before any assignment is written. Participant-first locks, current account/academic checks and the stored preview fingerprint reject changed enrollment, instructors, terms or schedules. Each included offering revision advances once. Assignment/provenance/audit failures roll back the complete batch. Preview state is encrypted, session/Admin-bound, expires in15minutes and is invalidated by source changes, cancellation and successful use.

Existing teaching conflicts and ongoing/future consultations are protected. Imported teaching commitments participate in the existing scheduling conflict checks. Consultation availability remains explicitly maintained by Faculty; the import does not turn all non-class hours into available appointments. Historical cases and appointments retain their owners and schedules.

## Evidence to date

- Private SQLite service/matcher/HTTP and selected existing regression:147tests/1,101assertions passed.
- Private MariaDB10.4.32 selection:146passed/1,087assertions, one transactional DDL case replaced by the populated standalone probe. This is not an actual MySQL8 Faculty result.
- Populated000080 probes on SQLite and MariaDB preserve30original tables, all original values,13/11existing triggers, encrypted history and UTC/read state. Four nullable fields, legacyNULLs, positive revision and reviewer-FK checks, empty rollback and refusal to discard verification history passed.
- Active focused application selection:132tests/1,042assertions passed. Both shared/import scripts pass syntax checks. This selection differs from the earlier147-test private selection; counts are not additive.
- The first active full run had901passes/one failure out of902tests: the older instructor-clear audit expectation omitted the newly recorded `source_kind=authorized_manual_entry`. Its exact expected facts were updated, preserving privacy/rollback assertions; the six academic-audit tests then passed28assertions. The final full rerun passed **902 tests / 6,887 assertions**.
- Nine actual two-connection MariaDB races passed: competing batches/manual assignment, changed schedule/Faculty/term/enrollment/catalog, a prior consultation booking and booking versus import. Rejected batches left no partial changes. The initial sixth fixture setup failed before worker launch because a stale Eloquent model did not restore the raw-updated term; the helper was corrected and allnine races reran successfully. No product change was needed. The leased fixture was cleaned to active000070 before integration.
- Active MySQL8.0.46: **146 passed / 1,087 assertions**, with one transactional DDL test replaced by a standalone populated migration probe. Active SQLite3.49.2 and MySQL8 probes preserved30 original tables and13/11 guards. Nine actual MySQL races and a real database second-audit-insert failure passed with complete batch rollback. The initial MySQL FK helper allowed1452 only; it now accepts the bounded1216/1452 errors underSQLSTATE23000, and the complete probe reran successfully.
- Actual Standard browser recognition on a fictional teaching load: PNG **5/5 metadata and32/32 cells**; selected PDF page2 **4/5 metadata and32/32 cells**. The PDF Faculty ID contained an extra O and was explicitly corrected before verification. No successful OCR response or expected text was injected.
- Seven primary and four extension browser groups passed, producing13 fictional captures with no JavaScript, server or external-request errors. Coverage includes atomic add/keep/restore, units/type review, omissions, unchanged private drafts, actual Student routing, all-block slot conflicts, permissions, stale source/manual/class changes, separate Student/Faculty previews in both directions and390px keyboard/mobile controls. Two unsupported manual Student payload attempts were corrected to the existing explicit weekday format; their failures remain in private evidence.
- Public import and provenance screenshots were inspected at1440×1100. All62 landing images passed navigation, mobile, keyboard zoom/focus and no-script checks with no errors or external requests. Public helpers and exact native/browser scope are in [tools/teaching-load-import/README.md](../tools/teaching-load-import/README.md).

## Working preservation and navigation

Migration000080 followed verified backup `before-migration-20260923-221143-09915d.sqlite`. All original column values in29 prior non-migration tables,18 core counts, UTC appointment instants and13 prior guards were preserved. The private OCR inventory contained0 files. All four new fields are null on prior assignments, with no inferred verification. Integrity and foreign-key checks passed. No table was added:28 application tables plus password-reset infrastructure and migration bookkeeping remain30 total.

Five roles passed22 list/form pages plus two request details. Actual Student sample OCR and both Admin sample-rejection paths passed, with zero academic/case/draft/adviser/clarification saves, forbidden writes, JavaScript errors or external requests. Normal sign-in/session/audit activity is not counted as a record save. Working8002 retains its own SQLite database, storage, key and session cookie. No reset, reseed or MySQL conversion occurred.

An initial standalone preflight ran from the workspace root and rejected the database path before mutation; the correct application working directory passed. The guarded upgrade itself completed successfully. Private evidence is `.tmp/faculty-import-20260924/working-smoke.json` and the adjacent backup verification JSON. Process identities must always be rechecked before stopping or restarting anything.

The earlier Faculty Standard OCR sample measured5/5metadata fields and22/24row cells, requiring two explicit subject-code corrections. Faculty TrOCR returned no parsed fields/rows on that sample and remains an unresolved quality gap. Neither mock-reader tests nor import validation establish general100%OCR accuracy or official-form acceptance.

## Source and continuity

Latest P2 manuscript evidence and bounded interpretation are recorded privately in workspace `.tmp/faculty-import-20260924/source-evidence.json` and `DESIGN.md`. The tested import complements its Faculty reading/verification/schedule workflow; its exact matching and restore policies remain implementation choices, not institutional approval. Generic sample references remain in [TEACHING_LOAD_SAMPLE_SOURCES.md](TEACHING_LOAD_SAMPLE_SOURCES.md).

Private draft contract/evidence: `.tmp/faculty-import-20260924/BATCH_CONTRACT.md`, `HANDOFF.md` and native XML/probe results. The independent real-browser fixture is `.tmp/faculty-import-acceptance-20260924/browser` on8380. Root owns integration/docs/guarded working upgrade; backend owns native races/probes; acceptance owns fictional PNG/PDF/browser measurement. Coordinate native fixture leases before mutation. Working000080 is complete; do not repeat its migration as setup. Private000090 remains separate and requires its own review, acceptance and backed-up upgrade.
