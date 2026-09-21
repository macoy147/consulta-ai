# Readiness audit — September 21, 2026

Internal planning record. This is a code-and-evidence audit, not adviser acceptance or a new percentage estimate.

## Audit boundary

Reviewed active `version-3.0` at base commit `38300cd`, including current uncommitted concern-review work. Sources are [READINESS_PLAN.md](READINESS_PLAN.md), [MANUSCRIPT_SCOPE_BASELINE.md](MANUSCRIPT_SCOPE_BASELINE.md), feature handoffs, active routes, controllers, services, models and migrations. No application records, environment values or credentials were read or changed; no new model, mail delivery or application test was run for this audit.

The latest source is partial 2: `new ver partial 2/I_O Requiem - CONSULTA.AI_ AN INTELLIGENT STUDENT-FACULTY CONSULTATION, ADVISING, and CASE MANAGEMENT SYSTEM.docx`. Paragraph anchors below use the convention defined in the manuscript baseline, not rendered pages. Its appended recommendations coexist with older requirements; alternatives are not additional mandatory providers.

At this cutoff, concern-model evaluation is being finalized and task/aftercare reminder implementation is under way. Their final handoffs supersede this snapshot when they record completed verification. This audit does not count concurrent work as complete.

Later September21 follow-up: the account-recovery and email-verification code now has isolated and actual-browser evidence in [AUTH_RECOVERY_HANDOFF.md](AUTH_RECOVERY_HANDOFF.md). Real email delivery remains unconfigured. The checklist below retains the initial audit cutoff so its findings are traceable; the newer handoff supersedes the implementation status for that bounded auth slice.

## Status definitions

- **ImplementedTested:** the named, bounded behavior has recorded automated or browser evidence. This does not imply production operation or institutional approval.
- **Partial:** an implemented foundation exists, but the stated acceptance requirement has unfinished behavior or verification.
- **Missing:** no active end-to-end implementation was found for the named behavior.
- **External dependency:** completion requires supplied material, credentials/service operation, institutional decisions or human acceptance. Code can sometimes progress independently.

## Acceptance checklist

| Scope | Status at audit cutoff | Evidence and remaining acceptance |
| --- | --- | --- |
| R01: five roles, sign-in, inactive-account denial, own profile/password | ImplementedTested | [AUTH_HANDOFF.md](AUTH_HANDOFF.md), RoleAccessTest and AuthProtectionTest record guards/session protection. This excludes forgotten-password recovery and proof of email ownership. |
| R02: concise working pages and landing walkthrough | ImplementedTested | [OCR_PDF_HANDOFF.md](OCR_PDF_HANDOFF.md) records 50 fictional walkthrough images and OCR browser checks. Preserve the landing-only description rule. |
| R03/R04: case privacy and named referrals | ImplementedTested | CaseAccessTest, OfficeLifecycleTest and [OFFICE_WORKFLOW_HANDOFF.md](OFFICE_WORKFLOW_HANDOFF.md) cover restricted notes, exact recipients and manual transitions. Institutional workflow acceptance remains separate. |
| R05/R11/R12: current verified enrollment and instructor routing | Partial | [ACADEMIC_HANDOFF.md](ACADEMIC_HANDOFF.md), VerifiedRoutingTest and EnrollmentAdministrationTest cover manual administration and exact term/EDP/instructor mapping. OCR-to-verified-record import and multi-meeting class schedules are absent. |
| R06: general/advising/office intake | Partial | Active code only accepts exactly one active matching recipient. Per-student adviser or department/office assignments are absent; adding a second matching adviser/office account makes intake ambiguous. |
| R07/R22: concern classification, sentiment and reviewed priority | Partial | Existing keyword assessment/manual review is tested. Local mDeBERTa/XLM-RoBERTa preview and permission/history tests exist; [CONCERN_AI_HANDOFF.md](CONCERN_AI_HANDOFF.md) owns final actual-model/browser evidence. The provisional score is not an approved urgency protocol or a validated risk measure. |
| R08/R09: first appointment, reschedule, confirmation and cancellation | Partial | [PROPOSAL_VERSION_HANDOFF.md](PROPOSAL_VERSION_HANDOFF.md) and [LIFECYCLE_HANDOFF.md](LIFECYCLE_HANDOFF.md) record conflict checks, locked transitions, revisions and browser evidence. Concurrent-load behavior and MySQL execution are unverified. |
| R10/R21: attendance, closure and reopening | Partial | Manual completed/no-show attendance, reasons and retained history are tested. A reopened case cannot create a second appointment; clarification exchanges and faculty-initiated intake are absent. |
| R13: real OCR review drafts | ImplementedTested | Standard student image/PDF page intake, correction, private save/reload/export and negative cases have evidence. Two supplied student images matched eight fields and 35 subject cells each. Faculty Standard works with flagged code corrections. These drafts do not verify academic records. |
| R14: representative OCR/model quality | External dependency | Document-specific results exist. Official forms, a representative authorized institutional set and agreed error thresholds remain pending. Student TrOCR has measured errors; faculty TrOCR sample accuracy remains unresolved. |
| R15: inboxes and appointment reminders | Partial | [NOTIFICATION_HANDOFF.md](NOTIFICATION_HANDOFF.md) records local in-app delivery/read state and deduplicated appointment reminders. Task/aftercare reminders are being added separately. Real external email and deployed scheduler delivery remain unverified. |
| R16: audited state changes | Partial | [AUDIT_HANDOFF.md](AUDIT_HANDOFF.md) records transactional coverage and protected SQLite records. MySQL parity, broad read/denial audit and institutional retention decisions remain open. |
| R17: reports and exports | Partial | Role/date-scoped aggregates and Excel exports are tested in [REPORTS_HANDOFF.md](REPORTS_HANDOFF.md). Learned trend grouping/forecasting is absent; institutional report-template acceptance is pending. Excel satisfies the stated PDF-or-Excel format alternative; PDF is not an additional requirement by that wording alone. |
| R18: action plans | Partial | [ACTION_PLAN_HANDOFF.md](ACTION_PLAN_HANDOFF.md) records private drafting, publication, acknowledgment, task dates/outcomes, privacy and stale-page checks. Generated recommendations and repeat appointments are absent; automatic task reminders are concurrent work. |
| R19: Dean decisions and Guidance aftercare | Partial | Manual records, audience-specific sharing, follow-up completion and lifecycle/privacy guards are tested. Generated assistance, repeat meetings and official form acceptance remain open; automatic aftercare reminders are concurrent work. |
| R20: forgotten password and email verification | Missing | No active reset/verification routes; no reset-token table migration. Existing `email_verified_at` is not enforced. Detailed findings below. |
| R20/R24: administrative provisioning/configuration | Partial | Active user administration creates, disables and soft-deletes Student/Faculty only. No staff edit route, Dean/Guidance provisioning flow or explicit intake-assignment configuration was found. |
| R22: generated summaries/interventions | Missing | Manual notes/plans are implemented; no active generative-summary engine or source-grounded draft/approval workflow was found. New manuscript summary workflow is P2 p19651–p19665. |
| R22: audio/transcription | Missing | No active consent/upload/recording/transcription/review workflow. Reconcile retained live Whisper/WhisperX wording with newer optional cloud-transcription guidance before claiming model compliance. |
| R22: embedding-based trends / optional FAQ | Missing | Aggregate reporting exists; no embedding/retrieval engine was found. The appended administrative FAQ is optional, not automatically a readiness requirement. |
| R23: restore, restart and connected rehearsal | Partial | A separate database-only snapshot/restore matched schema/content/integrity. Encrypted record/key recovery, private draft files, complete restart/scheduler recovery and human rehearsal remain unchecked in [DEMONSTRATION_CHECKLIST.md](DEMONSTRATION_CHECKLIST.md). |
| R24: database/manuscript/acceptance alignment | Partial | Latest AI comparison is documented. MySQL is the intended database; local 3.0 still uses isolated SQLite. Student slot selection versus faculty proposal, model choices, registration integration and diagrams need reconciliation; no adviser-approved acceptance rubric is available. |

The latest completed OCR baseline is 364 tests / 3,284 assertions plus the recorded PDF/student/browser checks. Concern-review tests and real evaluation have their own evolving evidence; counts must not be added together as a completion measure.

## Concrete code findings

### Recovery and email verification

- [routes/web.php](../routes/web.php) exposes login/register and an authenticated password-change action, but no forgot/reset/verification routes.
- [AuthController.php](../app/Http/Controllers/AuthController.php) creates an active Student and immediately authenticates it. [User.php](../app/Models/User.php) does not implement email verification.
- The initial schema already contains nullable `users.email_verified_at`. No duplicate verification column is required.
- [config/auth.php](../config/auth.php) names `password_reset_tokens`, but no current migration creates that table. A configured broker is not an implemented recovery feature.
- [config/mail.php](../config/mail.php) supports delivery providers and defaults to the log transport. Actual local credentials/transport were not inspected. Logging/faking a notification does not demonstrate that an account owner received it.
- Partial 2 registration requirement C at p3931 retains verification before activation. Existing records must not be silently treated as verified when implementing this requirement.

### Repeated appointments

- The initial appointments migration defines `consultation_case_id` as unique.
- [ConsultationCase.php](../app/Models/ConsultationCase.php) has one appointment; [CaseLifecycleService.php](../app/Services/CaseLifecycleService.php) locks and reloads the first appointment for a case.
- [SmartSchedulingService.php](../app/Services/SmartSchedulingService.php) uses `updateOrCreate` by case ID and allows replacing an appointment only during rescheduling. This is one meeting with schedule revisions, not a series.
- Reopening, action-plan due dates and Guidance follow-up dates preserve work but do not book another meeting. Removing the unique index alone would leave lifecycle actions ambiguous and risk altering the wrong meeting.

### Summary models and dependencies

The inspected local model directories are `storage/ai/concern` and `storage/ai/trocr`. The implemented OCR, classification and sentiment workers are not generative summary models. No configured summary provider or local generative worker was found in active application code.

A cloud summary integration needs a chosen provider, authorized credentials/service capacity and decisions on permitted data. A local alternative needs a separate generative model, hardware/resource checks, bounded inference and an actual quality evaluation. Neither route is already established by the installed classifier. An adapter, manual template or fake test response must not be described as completed LLM inference.

Private typed-note summary drafts can be implemented separately from audio. Completion still requires actual generated output checked against authorized source notes, no invented decisions, staff correction/approval, failure handling and evidence. Transcription and speaker attribution remain separate tasks.

## Recommended next independent feature slices

1. **Account recovery and email verification.** Add the broker table and bounded routes/forms, generic non-enumerating reset requests, expiry/single-use checks, active-account restrictions, password/session/audit handling and signed verification. Test with fake delivery in isolation. Keep unavailable mail honest and distinguish implemented workflow from real email delivery; do not unexpectedly block existing working accounts or mark them verified. This closes a concrete access gap and part of manuscript registration.
2. **Repeated consultation meetings with retained history.** Design multiple appointments per case with an explicit current/target meeting, additive migration and unchanged prior attendance. Extend scheduling, confirmation/rescheduling/cancellation, conflicts, revisions, closure guards, reminders and reports. Test a completed first meeting followed by a separately confirmed second meeting, plus stale actions against the first. This closes several manual follow-up gaps without depending on a new AI provider.
3. **Explicit adviser/office intake assignments.** Add authorized administration of student/adviser and office/department recipients. Preserve exact verified subject routing and existing referral privacy. Test two eligible staff accounts, missing/inactive/reassigned recipients and unchanged ownership/history of existing cases. Coordinate broader staff provisioning with this design; simply allowing more accounts makes the current single-recipient rule fail more often.

These slices can proceed independently of the current concern-model and reminder work, although the repeated-meeting slice must integrate with final reminder contracts. Summary generation remains a major manuscript gap; it cannot be removed from the acceptance scope merely because the three manual slices are easier to implement.

## Readiness gates beyond adding features

- Run application/schema/audit and lifecycle/concurrency checks on a disposable MySQL database when available. Current audit triggers are SQLite-specific. Do not switch or overwrite either working database to test parity.
- Rehearse the connected five-role workflow after final integrations, including OCR correction, review, scheduling, referral, plan/office publication and closure. Record actual failures and retests.
- Verify separate restoration of encrypted fictional data, private drafts, keys and scheduler/app restart.
- Reconcile the latest manuscript's mandatory capabilities, alternatives and optional recommendations. Resolve student-selected slots versus faculty proposals, remaining AI pipelines and approved urgency handling.
- Obtain institutional form/routing/priority/report acceptance and representative model evaluation. These remain external acceptance needs; they are not supplied by passing mocked tests.

## Meaning of the target without an adviser checklist

A defensible target needs a frozen acceptance denominator: named mandatory user outcomes, agreed priorities and observable pass/fail criteria. Count an outcome as complete only when its implementation, role/privacy/failure behavior and connected workflow have evidence; list each accepted deferral explicitly. Critical access, record integrity and confidentiality failures cannot be offset by many passing cosmetic items.

No approved denominator or weighting exists today, so this audit cannot substantiate a numerical 90% completion claim. A narrower demonstrated manual-workflow milestone can be stated accurately, while missing summary/audio/import/assignment requirements and external acceptance remain visible. Do not equate a feature-page count, test count or model installation with overall completion.

## Continuity corrections to carry forward

Historical handoffs and the demonstration checklist still mention an active/preserved port8001 copy and describe TrOCR as absent. Root/app instructions supersede those passages: port8001 is retired and must not restart; current OCR handoffs document student TrOCR integration and its limitations. The coordinating update should reconcile these descriptions and final concern/reminder results in the shared readiness and demonstration records. This audit intentionally does not edit those shared files.
