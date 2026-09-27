# Application data model

The schema through migration000110 contains **29 application tables**, two authentication tables (`password_reset_tokens` and `email_verification_challenges`) and `migrations` for framework bookkeeping: **32 tables**, excluding internal database tables. The original18 application tables remain. Additions represent independently maintained records, history, configuration or multiple class meetings. Migration000110 adds optional email-code challenge state without backfilling users. The guarded local deployment preserved all earlier records and left the new table empty. Native MySQL acceptance of this increment remains pending. See [email-code acceptance](EMAIL_CODE_HANDOFF.md) and the previously deployed [scheduling-policy evidence](SCHEDULING_POLICY_HANDOFF.md).

The [relationship diagrams](SCHEMA_RELATIONSHIPS.md) map the implemented foreign keys, uniqueness rules and history boundaries.

## Accounts and academic records

| Table | Purpose |
| --- | --- |
| `users` | Account identity, role, activation, password and email-verification state. |
| `student_profiles` | Student program, year and section details linked to an account. |
| `staff_profiles` | Staff institutional and office details linked to an account. |
| `subjects` | Subject catalog, codes, titles and units. |
| `academic_terms` | Academic-year/semester dates and active-term selection. |
| `class_offerings` | Term-specific EDP identity, subject, section, status and schedule revision. |
| `class_offering_meetings` | Ordered weekday/time/location/mode blocks belonging to one offering, including multi-day classes. |
| `faculty_assignments` | Instructor assignments for individual offerings, with optional reviewed-source reference, verifier, UTC verification time and verified offering revision. |
| `study_loads` | Student enrollment records for an academic term, with verification source and a revision shared by manual edits and reviewed OCR imports. |
| `study_load_items` | Individual class entries within the student's study load. |
| `availability_slots` | Staff consultation availability and meeting preferences. |

## Consultation records

| Table | Purpose |
| --- | --- |
| `concern_categories` | Supported concern categories and routing classifications. |
| `consultation_requests` | Submitted concerns, selected academic context, review state and recorded Student/Faculty author; older origins remain unrecorded. |
| `consultation_cases` | Case ownership, priority, lifecycle, resolution and the current appointment pointer. |
| `routing_decisions` | Recorded routing decisions and reasons. |
| `ai_assessments` | Initial assessment and review-related data used by the intake workflow. |
| `referrals` | Named office recipients, minimum necessary context and referral status. |
| `appointments` | Numbered meetings within a case, each with its own schedule, student response, revision and attendance. |
| `case_notes` | Authorized documentation with a recorded audience scope. |

## Workflow extensions

| Table | Purpose and reason for separate storage |
| --- | --- |
| `case_events` | Retains an ordered case/appointment activity history instead of overwriting previous transitions. |
| `system_notifications` | Stores per-recipient delivery, read state and deduplication keys independently of the source record. |
| `audit_logs` | Preserves actor/time/action evidence without copying private narrative content into a general log. |
| `case_action_plans` | Tracks each plan's draft/publication, acknowledgment, revision and retained outcome. |
| `case_action_plan_items` | Stores multiple independently dated tasks and their completion/cancellation results within a plan. |
| `office_case_records` | Separates private Dean/Guidance documentation, explicit audience messages, follow-up and publication history. |
| `intake_routes` | Stores the selected recipient or routing mode for faculty-adviser, Dean and Guidance/SAO intake. |
| `student_adviser_assignments` | Stores one explicit adviser or global-recipient choice per student and term, with revision and updater history. |
| `request_clarifications` | Retains each Faculty question and its student response or reasoned cancellation, including actor, time and revision metadata. One question can await a response per request. |
| `scheduling_policies` | Stores one constrained configuration for allowed weekdays, suggestion/preview windows, new-availability duration and reminder timing, with revision and updater. |

`intake_routes` has one slot per supported intake role, with `single_eligible`, `assigned` or `disabled` mode. `student_adviser_assignments` keeps the separate student/term relationship: assigning a particular adviser does not replace the global channel configuration. Existing subject requests continue to use verified academic-term/EDP/instructor relationships. Assignments do not transfer existing cases or grant access to unrelated records.

The student-adviser relationship requires its own term-scoped record. Class instructor assignments describe who teaches an offering; enrollment describes which classes a student takes. Neither represents a general adviser for a student who may not yet have verified enrollment. A separate unique student/term pair preserves previous terms and explicit fallback choices without changing class ownership.

Clarification rounds belong to a request through a restrictive foreign key. Questions, responses and cancellation reasons are encrypted; only the actual student and assigned Faculty participants can read them. A separate row per question preserves multiple exchanges without rewriting the original concern or overloading case notes with a second workflow. Terminal rounds cannot be edited, deleted or replaced, and an unanswered round prevents competing review and scheduling actions.

Request authorship belongs to the existing request. Nullable origin and author fields preserve old null/null records without guessing who wrote them. New submissions retain their actual author, invalid or changing provenance is rejected, and the restrictive author reference protects history from physical account deletion. This adds fields rather than a separate request-origin table.

Scheduling policy is independent of an individual Faculty availability window or appointment. Its single row has explicit numeric bounds, at least one allowed weekday and optimistic revision checks. Admin changes append before/after audit facts and affect future suggestions and reminder runs; saved windows and appointments retain their values. The optional updater reference becomes null on physical account deletion without removing the policy. Rollback refuses changed configuration or retained policy audit history.

## Infrastructure and file storage

`email_verification_challenges` stores one operational challenge and bounded rolling issuance history per user. Keeping expiry, attempts, generation and keyed verifier together supports atomic consumption and persistent resend limits. Raw codes are not stored. The `user_id` primary foreign key cascades on physical deletion; normal account deactivation, email editing and soft deletion invalidate the verifier while retaining limits. This authentication state is distinct from consultation history and AI models. Migration000110 has no existing-account backfill.

`password_reset_tokens` holds hashed, expiring reset tokens keyed by email. It does not duplicate the account password. `migrations` records which schema changes have been applied.

Student and faculty OCR review drafts are private account-owned files rather than additional relational tables. They do not create verified enrollment, instructor assignments or availability. The local concern-analysis preview is transient and requires a separate staff-reviewed decision before any official change.

Recorded transcription adds no table: audio and the preview are temporary. Explicitly saved reviewed text uses the existing case_notes record and selected visibility. Ordinary case-note content is stored as database text, not an encrypted model attribute; restricted visibility controls application access. No separate transcript history or consent record is retained.

Office records, action-plan private fields and clarification bodies use application encryption. Recovering them requires the corresponding application keys as well as the database; private OCR files require their own backup. Access restrictions still apply to every record and file.

## Current boundaries

One class offering can have multiple meeting blocks. Offering/position and exact offering/day/start/end combinations are unique; application validation also rejects overlapping or invalid blocks. Existing classes are backfilled without changing their original values. Legacy single-block columns mirror the first meeting for compatibility; authoritative scheduling and displays use `class_offering_meetings`. This one-to-many relationship requires the additional table. Rollback refuses schedules the earlier schema cannot represent.

Each request has one case, and each case can contain multiple appointments. The pair of case ID and meeting number is unique. A nullable, unique current-appointment pointer identifies the meeting targeted by lifecycle actions; the appointment must belong to that same case. Terminal meetings remain as history when a follow-up is proposed. This changes two existing tables and adds no table. The additive migration maps each prior appointment to meeting1 while preserving its ID and previous fields. Verification and local deployment status are recorded in [REPEATED_APPOINTMENTS_HANDOFF.md](REPEATED_APPOINTMENTS_HANDOFF.md).

MySQL is the intended project database. The supplied3.0 working profile currently uses an isolated SQLite database. Actual MySQL8.0.46 and MariaDB10.4.32 have separate workflow, migration and concurrency evidence; the exact tested source and limits are recorded in [MYSQL_COMPATIBILITY_HANDOFF.md](MYSQL_COMPATIBILITY_HANDOFF.md). No working-database conversion has been performed.

Schema changes must also be reflected in the manuscript's table list and relationship diagrams. Historical handoffs describe their schema at the time of that milestone; this document describes the current table inventory.
