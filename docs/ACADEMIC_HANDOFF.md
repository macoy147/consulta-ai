# Academic administration and routing handoff

Updated: 2026-09-16. Applies only to the separate 90 Percent Development copy.

## Completed

Administrator → Academic routing now has four working tabs:

- Classes & instructors: exact term/EDP uniqueness, class details and schedule, active/inactive state, instructor assignment/reassignment, and previous assignment records.
- Subjects: code/title/units/status maintenance. Codes referenced by classes cannot be changed.
- Academic terms: date/year/semester validation and single-current-term selection. Switching terms preserves historical records; referenced term identities stay fixed.
- Enrollments: active student, current term, program/year/section, active same-term classes, institutional source reference, and explicit verification confirmation. Existing student/term identity cannot be changed. Removed classes become dropped items; previous request references and item IDs remain intact. Re-enrollment reuses the item. At least one class is required in this slice.

No OCR draft is imported or treated as verification. Student review of an image remains separate from authorized institutional encoding. No schema change or working-MySQL mutation was needed.

Subject requests now require current, officially enrolled, verified study loads and active same-term offerings/subjects with exactly one active faculty assignment. Invalid, historical, dropped, wrong-term, inactive or ambiguous mappings cannot fall back to an arbitrary teacher. The current study-load display and request choices exclude wrong-term/inactive items.

Policy and welfare intake route to the one active Dean or Guidance/SAO recipient respectively. General intake requires one active account explicitly titled Faculty Adviser. Missing/ambiguous recipients produce validation errors instead of silently choosing an account. This is provisional single-recipient configuration; per-program adviser assignments and configurable office intake remain pending.

Scheduling filters historical classes and expired/future availability windows. Rescheduling ranks the newly requested date/time. Proposal checks are repeated after participant/request locks; stale unavailable slots and finished requests are rejected. Review actions cannot reopen finished/scheduled requests, and category/priority review updates the case priority. Welfare handoff uses referrals rather than making an academic case inaccessible through a category override.

## Verification

Latest combined suite after the lifecycle milestone: **119 tests / 1,148 assertions passed**. Scheduling replacements now retain old/new schedule activity and clear stale confirmation/cancellation/completion fields. See LIFECYCLE_HANDOFF.md. The count below records the original academic milestone.

Full combined suite on 2026-09-16: **92 tests / 896 assertions passed**, SQLite in memory and separate compiled-view/private storage. AcademicRoutingTest covers 10 administration scenarios; EnrollmentAdministrationTest covers 6 scenarios including a newly verified student's exact-instructor request and preservation of referenced dropped items. VerifiedRoutingTest covers 22 cases including its data provider. Other role, OCR, authentication, case-access and workflow tests pass in the same run.

Browser evidence and the refreshed public walkthrough are recorded in INTERFACE_HANDOFF.md after capture completes. The screenshot fixture uses fictional identities and another disposable SQLite database.

## Limits and next work

- One meeting block per EDP remains a schema limitation; multi-meeting classes/lecture-lab arrangements need a deliberate extension.
- Source reference and verification timestamp are recorded. September 18 adds transactional actor/action audit for enrollment, terms, subjects, offerings and instructor assignment; source narrative stays outside the administrative audit. See AUDIT_HANDOFF.md for tested integrity and privacy limits.
- No official enrollment API/import, official-form validation, faculty TrOCR intake, or automatic OCR promotion exists.
- Concurrent production-MySQL races have not been load-tested. Sequential stale-slot checks passing are not proof of all concurrency behavior.
- Office case intake exists; full office review/scheduling/actions and urgent handling remain on READINESS_PLAN.md. Common case closure/reopening, provider attendance and appointment-state consistency now pass the lifecycle checks.
- Admin account management still supports Student/Faculty provisioning; Dean/Guidance configuration and broader recovery/verification are pending.

Implementation: AcademicRoutingController, routes/academic.php loaded within the admin group, academic-routing/academic-enrollments views, StudyLoad::currentVerified, ProposalDemoController and SmartSchedulingService. Preserve the existing version 2.0 baseline.
