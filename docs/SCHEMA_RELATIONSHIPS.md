# Schema relationships

These diagrams describe the implemented foreign-key relationships through migration000110. The source and local working schema contain29application tables and three infrastructure tables. The additive email-code migration preserved all earlier records; native MySQL acceptance of that increment remains pending. See [EMAIL_CODE_HANDOFF.md](EMAIL_CODE_HANDOFF.md). Each arrow points from a record to its referenced parent; arrows do not imply record access or permission to delete. The [table inventory](DATA_MODEL.md) describes each table's purpose.

## Academic records and routing

```mermaid
flowchart LR
    student_profiles -->|user_id| users
    staff_profiles -->|user_id| users
    email_verification_challenges -->|user_id primary key, hard-delete cascade| users
    study_loads -->|student_user_id| users
    study_loads -->|academic_term_id| academic_terms
    study_load_items -->|study_load_id| study_loads
    study_load_items -->|class_offering_id| class_offerings
    class_offerings -->|academic_term_id| academic_terms
    class_offerings -->|subject_id| subjects
    class_offering_meetings -->|class_offering_id| class_offerings
    faculty_assignments -->|class_offering_id| class_offerings
    faculty_assignments -->|faculty_user_id| users
    faculty_assignments -->|verified_by, nullable| users
    student_adviser_assignments -->|student_user_id and faculty_user_id| users
    student_adviser_assignments -->|academic_term_id| academic_terms
    intake_routes -->|recipient_user_id| users
    availability_slots -->|staff_user_id| users
    scheduling_policies -->|updated_by, nullable| users
```

Student and staff profiles are individually unique by user. A study load and adviser assignment are each unique by student/term. An offering is unique by term/EDP code, a study-load item by load/offering, and an instructor assignment by offering/Faculty. Each offering has ordered meeting blocks; its old single-block fields mirror the first block for compatibility. The application rejects overlapping blocks and ambiguous active instructors.

An individual adviser and an offering's instructor represent different relationships. The adviser affects new general/advising requests; selected-subject requests use the verified offering's instructor. The global intake configuration still controls whether its channel is enabled. Changing these relationships does not transfer existing cases.

Reviewed teaching imports retain a source reference, actual verifier, UTC time and the offering revision verified. Existing assignments receive no inferred source. Later class changes leave a previous verification; manual reassignment clears verification only on the newly selected pair. Deleting a verifier physically nulls that optional reference, while ordinary soft deletion retains it. No separate teaching-load table is created.

The scheduling-policy singleton stores global typed controls with bounded values and a revision. Its updater reference may be null. Policy changes are audited independently; they do not rewrite existing availability or appointment records. New proposals regenerate candidates while holding the current policy's shared lock after participant locks.

## Requests, meetings and documentation

```mermaid
flowchart LR
    consultation_requests -->|student_id and assigned_faculty_id| users
    consultation_requests -->|initiated_by, nullable| users
    consultation_requests -->|academic_term_id| academic_terms
    consultation_requests -->|study_load_item_id| study_load_items
    consultation_requests -->|concern_category_id| concern_categories
    consultation_cases -->|consultation_request_id| consultation_requests
    consultation_cases -->|student_id and assigned_user_id| users
    routing_decisions -->|consultation_request_id| consultation_requests
    routing_decisions -->|target_user_id| users
    ai_assessments -->|consultation_request_id| consultation_requests
    ai_assessments -->|suggested_category_id| concern_categories
    request_clarifications -->|consultation_request_id| consultation_requests
    request_clarifications -->|asked_by replied_by cancelled_by| users
    appointments -->|consultation_case_id| consultation_cases
    consultation_cases -->|current_appointment_id| appointments
    appointments -->|student_id and provider_user_id| users
    appointments -->|availability_slot_id| availability_slots
    case_notes -->|consultation_case_id| consultation_cases
    case_events -->|consultation_case_id| consultation_cases
    case_events -->|appointment_id| appointments
```

New requests retain immutable Student or Faculty authorship. Older null/null origins remain unrecorded; the author foreign key restricts physical deletion, while soft deletion retains history. Origin does not alter case permissions or replace Student confirmation. Working000090 deployment is tracked in [FACULTY_INTAKE_HANDOFF.md](FACULTY_INTAKE_HANDOFF.md).

The database allows at most one case and one initial assessment per request; submission creates them together. A case can have multiple numbered meetings, with a unique case/meeting-number pair. Its nullable current-appointment pointer is unique and must reference a meeting belonging to that case; lifecycle services verify this ownership before acting.

Clarification uses one retained row per question and a generated unique pending-request key. Only one question may await an answer per request. Answering or cancelling completes that round; it does not overwrite the original concern. Its three private text fields are encrypted. Database guards prevent terminal edits, deletion and replacement. Application permissions restrict text to the actual current student and assigned Faculty participants.

## Office work, plans and notifications

```mermaid
flowchart LR
    referrals -->|consultation_case_id| consultation_cases
    referrals -->|target_user_id and referred_by| users
    office_case_records -->|consultation_case_id| consultation_cases
    office_case_records -->|referral_id| referrals
    case_action_plans -->|consultation_case_id| consultation_cases
    case_action_plan_items -->|case_action_plan_id| case_action_plans
    system_notifications -->|user_id| users
    system_notifications -->|consultation_case_id| consultation_cases
    system_notifications -->|appointment_id| appointments
    system_notifications -->|referral_id| referrals
    system_notifications -->|case_event_id| case_events
```

Plan and office-work constraints allow only the supported unfinished record for each case/context while preserving terminal history. Referrals carry a named recipient and limited shared context. A notification links to its source, but its recipient and current access are rechecked when displayed and opened.

Actor/reviewer foreign keys also connect reviewed requests, assessments, routing decisions, appointments, notes, events, plans, task outcomes, office records and administrative routing changes to `users`. They are omitted from these diagrams where repeating them would obscure the main relationships. Deletion rules differ: retained history uses restrictive references and guards, while some optional references use `SET NULL`. Application account removal is guarded soft deletion; these diagrams do not authorize physical deletion.

`audit_logs` keeps bounded actor/subject identity facts without a relational foreign key to each possible source table. Private narrative bodies are excluded. `password_reset_tokens` uses email as its key, and `migrations` records applied schema changes; neither has a foreign key to application records. Owner OCR drafts are private files and are not additional database tables.

The diagrams were checked against the migration definitions and foreign-key metadata from an isolated SQLite migration fixture. MySQL compatibility and deployment evidence are recorded separately in [MYSQL_COMPATIBILITY_HANDOFF.md](MYSQL_COMPATIBILITY_HANDOFF.md) and the feature handoffs. A manuscript ERD should include these implemented relationships without treating a model proposal or an OCR draft as an additional relational table.
