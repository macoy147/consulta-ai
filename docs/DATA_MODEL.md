# Application data model

The current schema contains **25 application tables**, plus `password_reset_tokens` for account recovery and `migrations` for framework bookkeeping: **27 tables**, excluding internal database tables. The original18 application tables remain. Additions represent independently maintained records, history or recipient configuration.

## Accounts and academic records

| Table | Purpose |
| --- | --- |
| `users` | Account identity, role, activation, password and email-verification state. |
| `student_profiles` | Student program, year and section details linked to an account. |
| `staff_profiles` | Staff institutional and office details linked to an account. |
| `subjects` | Subject catalog, codes, titles and units. |
| `academic_terms` | Academic-year/semester dates and active-term selection. |
| `class_offerings` | Term-specific EDP offerings and scheduled class information. |
| `faculty_assignments` | Instructor assignments for individual offerings. |
| `study_loads` | Student enrollment records for an academic term. |
| `study_load_items` | Individual class entries within the student's study load. |
| `availability_slots` | Staff consultation availability and meeting preferences. |

## Consultation records

| Table | Purpose |
| --- | --- |
| `concern_categories` | Supported concern categories and routing classifications. |
| `consultation_requests` | Submitted concerns, selected academic context and review state. |
| `consultation_cases` | Case ownership, priority, lifecycle and resolution. |
| `routing_decisions` | Recorded routing decisions and reasons. |
| `ai_assessments` | Initial assessment and review-related data used by the intake workflow. |
| `referrals` | Named office recipients, minimum necessary context and referral status. |
| `appointments` | Proposed schedules, student responses, revisions and attendance. |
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

`intake_routes` has one slot per supported intake role, with `single_eligible`, `assigned` or `disabled` mode. It does not represent per-student adviser assignments. Existing subject requests continue to use the verified academic-term/EDP/instructor relationships.

## Infrastructure and file storage

`password_reset_tokens` holds hashed, expiring reset tokens keyed by email. It does not duplicate the account password. `migrations` records which schema changes have been applied.

Student and faculty OCR review drafts are private account-owned files rather than additional relational tables. They do not create verified enrollment, instructor assignments or availability. The local concern-analysis preview is transient and requires a separate staff-reviewed decision before any official change.

Office records and action-plan private fields use application encryption. Recovering them requires the corresponding application keys as well as the database; private OCR files require their own backup. Access restrictions still apply to every record and file.

## Current boundaries

Each request has one case. The currently deployed appointment workflow still supports one meeting per case, with schedule revisions. Repeated meetings require the separately reviewed [appointment design](REPEATED_APPOINTMENTS_DESIGN.md); they must preserve existing attendance and notification history.

MySQL is the intended project database. The supplied3.0 working profile currently uses an isolated SQLite database. SQLite history/audit guards have verification evidence; separate MariaDB compatibility work must not be described as MySQL8 validation or a completed working-database conversion.

Schema changes must also be reflected in the manuscript's table list and relationship diagrams. Historical handoffs describe their schema at the time of that milestone; this document describes the current table inventory.
