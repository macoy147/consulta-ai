# Repeated consultation appointments — proposed design

September 21, 2026. Historical design review. **Implemented status and final verification now live in [REPEATED_APPOINTMENTS_HANDOFF.md](REPEATED_APPOINTMENTS_HANDOFF.md).** The proposal below records the original analysis; the handoff governs current behavior.

## Objective and source

Allow an assigned faculty member to propose a follow-up meeting in an existing, reviewed case after its previous meeting finishes. Keep every prior meeting's schedule, response, attendance, cancellation and event history. A new meeting must never repurpose the previous appointment row.

The latest source is partial2: `new ver partial 2/I_O Requiem - CONSULTA.AI_ AN INTELLIGENT STUDENT-FACULTY CONSULTATION, ADVISING, and CASE MANAGEMENT SYSTEM.docx`. Using the paragraph convention in [MANUSCRIPT_SCOPE_BASELINE.md](MANUSCRIPT_SCOPE_BASELINE.md):

- P2 p18051, **Consultation Request and Scheduling Module**, describes student/faculty initiation and faculty scheduling for intervention or follow-up.
- P2 p18052, **Faculty Consultation Management**, describes recording discussion/recommendations/follow-up after each session.
- P2 p18054/p18056/p18059 describe documented follow-up schedules, case progress and student visibility.
- P2 p18092 describes consultation history, prior recommendations, absences and subsequent sessions.
- P2 p18103 and p19534–p19545 discuss suggested follow-up dates with staff judgment; these are not authorization to book meetings automatically.

This bounded design supplies repeated meetings for an existing assigned academic case. It does not implement faculty-originated intake without a student request, office-provider calendars, recurring calendar rules, automatic date acceptance or the manuscript's unresolved student-slot-selection alternative. No adviser approval is inferred.

## Risk and sequencing

**Implementation risk: high.** This affects two core tables, shared lifecycle locks, all appointment mutations, case closure, notification scheduling, historical displays and model history. Roughly a dozen active services/controllers/models plus several views and fixtures participate. Removing the unique index or changing a relation alone is unsafe.

Implement and verify in three dependent stages:

1. Schema/head/history invariants and locked lifecycle targeting, with migration-preservation and stale-action tests.
2. Explicit faculty follow-up proposal plus student response/history screens; keep existing first-meeting behavior covered.
3. Reminder/history/report integration, connected browser workflow, concurrency/rollback evidence and guarded deployment.

Parallel work is reasonable for read-only history UI/tests after the shared contracts are agreed. Do not split ownership of the lifecycle service or schema while those contracts are changing.

## Actual schema and singleton assumptions

| Location | Current behavior | Required treatment |
| --- | --- | --- |
| Initial migration, `consultation_cases` | `consultation_request_id` is unique; one case per request. | **Keep this constraint.** The intended chain is one request → one case → multiple meetings. |
| Initial migration, `appointments` | `consultation_case_id` is unique, with a cascading FK to cases. | Replace only this uniqueness after the history/current-meeting design is in place. |
| Active appointments schema | There is **no direct `consultation_request_id` column**. | Do not add/remove a supposed request-level appointment index based on legacy code. Request-level uniqueness is currently indirect through its single case and the appointment's unique case FK. |
| Appointments FKs | Student/provider cascade to users; proposed_by restricts; availability_slot_id is nullable with null-on-delete. Provider/student schedule/status indexes exist. | Preserve existing IDs, FKs, UTC times and conflict indexes. Do not delete or recreate appointment rows during backfill. |
| `case_events.appointment_id` | Nullable appointment FK, null-on-delete; events retain before/after metadata. | Keep each event linked to the original meeting; add explicit meeting identity to snapshots. |
| `system_notifications.appointment_id` | Nullable appointment FK, cascade-on-delete; delivery_key is unique. | Preserve notices/read state; no hard deletion or retargeting to a new meeting. |
| `AppointmentSchedule.revision` | Starts at1 and increments for schedule/status mutations. | Keep it as a **per-meeting** revision, not a case-wide version. |
| `ConsultationCase::appointment()` | Unordered hasOne. | Replace its meaning with the explicitly selected current/head meeting; add an all-meetings relation. |
| `ConsultationRequest::appointmentSchedule()` | hasOneThrough via case, without a current-meeting condition. | Make it explicitly select the case's head, or migrate all callers to case.currentAppointment. Add a separately named history relation if needed. |
| `CaseLifecycleService::withLockedCase()` | Snapshots one appointment, locks participants → request → case, then loads the first appointment by case. Sets case.appointment and request.appointmentSchedule. | Never use first(), max(date), or an unordered hasOne to decide which meeting a write targets. |
| `SmartSchedulingService::propose()` | updateOrCreate keyed only by consultation_case_id, overwriting schedule/response fields on reschedule. | Separate creation of a new meeting from updating the explicitly targeted current meeting. |
| Existing seed/test fixtures | Often create an appointment directly and infer it via a hasOne relation. | Set the case head and meeting number explicitly in fixtures. Do not add a silent model observer that makes every imported/historical row current. |

The current active schema comes from the proposal migration and mounted web routes. Older StudentController/FacultyController, AppointmentChange and views under student/requests or faculty/queue refer to legacy fields such as appointment_schedule_id, appointment_status or direct request IDs. They are not mounted appointment implementations and must not be revived as shortcuts.

## Recommended minimal data model

Use existing tables; no new table is required for this design.

1. Add nullable `consultation_cases.current_appointment_id`.
2. Add positive `appointments.meeting_number`, unique together with `consultation_case_id`.
3. Add a nonunique case/history index before removing the existing unique case index, preserving support for the appointment→case FK.
4. Add an explicit FK for the head pointer. The pointer must reference an appointment in the **same case**, and application reads/writes must reject inconsistent pointers.

The head is the current **or most recently selected** meeting. It remains set when that meeting completes, is missed or is cancelled; it is null only for a case that has never had a meeting. When a follow-up is created, the pointer advances atomically to the new row. Keeping a terminal head allows forms to identify which prior state they reviewed.

Existing appointments become meeting1; each existing case points to its sole existing appointment. Cases without appointments remain null. Allocate the next meeting number under the case lock. Retain the old row's number, schedule, revision, timestamps and attendance.

### Pointer integrity and foreign keys

A simple FK to appointment ID proves that the row exists, but not that it belongs to the same case. Do not treat that as sufficient authorization. Load the head with both ID and consultation_case_id, fail closed if they disagree, and use an owner-scoped relation/query for read/eager-load paths too.

A composite same-case FK can enforce more in the database, but introduces cyclic case↔appointment references and deletion-order questions. It requires an explicit index and tested SQLite/MySQL DDL; do not assume a composite SET NULL is valid when it would also null a case primary key. For the smallest initial design, an ID FK plus mandatory same-case scoping and transaction-only pointer assignment is acceptable for application writes, with the database-level limitation documented. A nullable unique index on the pointer can also prevent two case heads from selecting the same meeting, but does not replace the ownership check.

Choose and test deletion behavior deliberately. There is no appointment-delete UI in this slice. Never allow deleting a current meeting to silently change the selected head or remove historical notices/events. Existing account administration uses soft deletion; raw database-owner deletion behavior is not an application history-retention guarantee.

### Why not latestOfMany/max(date)?

Scheduled times change during rescheduling and follow-ups can be proposed for dates earlier than some historical/cancelled slot. created_at can tie; importing a historical row should not change the current workflow. An explicit pointer makes advancement a controlled transaction and supports stale-form comparison. A latest-ID relation can support ordered display, but should not select the write target implicitly.

A request relation kept for compatibility must point to exactly the same owner-scoped head as the case relation, including eager loads and whereHas queries. Do not keep an arbitrary hasOneThrough alias alongside a correct currentAppointment relation.

## Invariants and locked actions

Required invariants:

- One case per request remains true.
- Every appointment belongs permanently to its case and student; meeting numbers are unique and never recycled.
- At most one appointment per case is active. All older meetings must be terminal before advancing the head.
- The pointer selects the same-case head. A missing pointer with existing rows, a foreign-case pointer or multiple active rows is an error, not a request to guess/repair.
- A new meeting does not rerun or overwrite the original concern assessment/review or transfer case ownership.
- Old meetings are read-only through ordinary scheduling/attendance routes once a newer head exists.

Retain the established participant → request → case → appointment → referral/plan/office-record lock order. Re-read the case/head after locks, and load any target appointment by both route ID and case ID. The bounded follow-up provider remains the assigned faculty already included in participant locks. Supporting a different future provider requires extending the locked participant set before taking case locks; do not bolt that on afterwards.

All request/case-level schedule forms must submit **current_appointment_id plus appointment_revision**. For a never-scheduled case use explicit 0/0. Compare both values with the locked current head. A new meeting can have revision1 just like an earlier meeting, so revision alone cannot identify it. Existing appointment routes already include their ID; continue validating that ID equals the head and then compare the row revision. Missing IDs/revisions fail validation rather than receiving a compatibility bypass.

Consider naming the hidden field `current_appointment_id` to distinguish its stale-form purpose from the route's target appointment. Ignore any submitted case/student/provider identity; derive these from authorized locked records.

## First meeting versus follow-up

### Existing first meeting and rescheduling

Keep the reviewed first-request path: reviewed request awaiting faculty scheduling, open case, no existing appointment and expected 0/0. Create meeting1, set the head, then record proposal/event/notification/audit in the same transaction.

Rescheduling changes the **same current meeting**, retaining its ID/number and increasing its revision. Use an explicit update of that row; updateOrCreate by case is no longer valid. Preserve prior/new schedule evidence and reset only that row's confirmation/reschedule fields.

### New follow-up path

Add a separate faculty action, for example **Propose follow-up**, on an authorized case/request with a terminal head and open case. A new route such as POST /faculty/cases/{case}/appointments may be clearer than broadening the meaning of the original accept-request action.

Requirements:

- Active assigned faculty, full case management permission, original review recorded, and the original request still assigned to that faculty.
- Case open; a closed/resolved/rejected/cancelled case must first use the existing reasoned reopening action.
- Current head completed, no_show or cancelled, and no other active meeting anywhere in the case.
- Submitted head ID/revision matches; require a brief staff follow-up reason and a currently valid candidate.
- Create meeting N+1 with a fresh revision1, no inherited student confirmation/attendance/cancellation data, and the current case/student/provider identities.
- Advance the head and set the request/case to the ordinary proposed/scheduled states atomically.
- Confirming/rescheduling/recording attendance for meeting N+1 uses the existing guarded workflow against that new ID.

A meeting can finish while the case remains in progress. Do not force staff to close and reopen an otherwise active case merely to schedule the next meeting.

Follow-up candidates must be recalculated under locks and respect current verified student classes, current faculty classes, availability, active bookings and Philippine-time input/UTC persistence. Do not reuse the completed meeting's reschedule preferences or rewrite the original request's preferred date as new historical evidence. Optional follow-up preferences should have an explicit separate context; a first increment can simply offer current conflict-free candidates.

## State transitions and case-wide guards

| Action | Appointment effect | Request/case effect |
| --- | --- | --- |
| Propose first/follow-up | New row pending_student_confirmation; advance head | request schedule_proposed; case scheduled |
| Confirm head | confirmed; revision increments | request/case appointment_confirmed |
| Ask/reschedule/decline | Mutate only head; preserve meeting identity | Existing reschedule_requested/schedule_proposed transitions |
| Complete/no-show head | Terminal row; keep pointer | request completed/no_show; case in_progress/awaiting_student or referred |
| Cancel follow-up | Cancel only head | Keep case open (in_progress or referred); request follow_up. Case closure is a separate staff decision. |
| Cancel first meeting | Preserve existing behavior unless outstanding case work prevents closure | Existing first-meeting cancellation rules remain regression-tested |
| Close case | Cancel eligible future/current active meeting only | Preserve all earlier meetings; require current head ID/revision and existing closure reason/work guards |
| Reopen case | No meeting row changes; preserve pointer/history | request follow_up; case in_progress; next meeting requires explicit proposal |

Cancellation of a follow-up must not erase an earlier completed consultation by automatically marking the whole case cancelled. There is a behavior choice here, so implement it explicitly and test the first-meeting and follow-up cases separately.

Closure must inspect **all active appointments**, not only the pointer, and reject an inconsistent legacy state rather than silently ignoring another active meeting. Existing referral, action-plan and office-record completion requirements remain. A started confirmed head needs attendance before closure. Future eligible head cancellation on closure must update only that row and emit the correct meeting-specific evidence.

Reopening should gain the same submitted head ID/revision guard so an old closed-case page cannot reopen a later re-closed state after intervening meetings. A general case revision would additionally protect narrative-only changes; that is broader than this slice and is not supplied by appointment revisions alone.

## Consumer/file map

| Active file/area | Change or regression required |
| --- | --- |
| [CaseLifecycleService.php](../app/Services/CaseLifecycleService.php) | withLockedCase head lookup, owner checks, identity+revision comparison, snapshots with appointment ID/meeting number, all targeted transitions, closure/reopen and cancellation rules. authorizeStudent/authorizeProvider already compare bound/current ID; preserve that safety. |
| [SmartSchedulingService.php](../app/Services/SmartSchedulingService.php) | Separate first/new-follow-up creation from current reschedule update; context-aware candidate preferences; conflict exclusion must apply only to the exact current row being rescheduled. New proposals exclude no active booking. |
| [ConsultationCase.php](../app/Models/ConsultationCase.php), [ConsultationRequest.php](../app/Models/ConsultationRequest.php), [AppointmentSchedule.php](../app/Models/AppointmentSchedule.php) | Current/head versus all-meetings relations, consistent eager loading/whereHas, meeting number cast and stable identity. |
| [ProposalDemoController.php](../app/Http/Controllers/ProposalDemoController.php) | Proposal input/state gate; follow-up action; request/details/queue eager loads; current-only candidate maps and appointment actions. Lists may show history, but controls must require head identity. Existing request review/rejection stays first-intake-only. |
| [WorkflowExtensionController.php](../app/Http/Controllers/WorkflowExtensionController.php) | Case detail loads authorized history; case updates/reopening parse head ID+revision; attendance continues targeting the route appointment. Limited referral recipients still receive neither full request nor appointment history. |
| [request-show.blade.php](../resources/views/proposal/request-show.blade.php) | Replace first-meeting-only canPropose assumptions; separate follow-up controls; add head ID to proposal forms; current summary and read-only prior meetings. |
| [case-show.blade.php](../resources/views/proposal/case-show.blade.php) | Current meeting, authorized history, head ID in close/update/reopen forms, current-only attendance. Student event metadata filtering must remain intact. |
| [appointments.blade.php](../resources/views/proposal/appointments.blade.php) | Distinguish meeting number/current/history. Show controls only for the head; historical rows remain legible and link to the correct case/history. |
| [NotificationService.php](../app/Services/NotificationService.php) | Reminder loop currently iterates one appointment but then operates on a fresh case current row without comparing the iterated ID. Capture and compare the ID under lock. Continue deduplication by appointment/confirmation identity, not just case. Invalidate only the affected meeting's reminders. |
| [SystemNotification.php](../app/Models/SystemNotification.php) | Appointment reminders must require appointment_id equal to the case head, as well as current status/time/access checks. Preserve historical event notifications without exposing private content. |
| [ActionPlanService.php](../app/Services/ActionPlanService.php) | Uses withLockedCase during plan writes and records a current appointment context. Keep plans case-wide; advancing the head does not complete/reassign plan tasks. Do not present all plan events as if they were meeting-specific attendance history. |
| [OfficeRecordService.php](../app/Services/OfficeRecordService.php) | Wrapper snapshots current appointment provider before locking participants. Keep that consistent with the new head; office records/follow-ups remain case/referral work, not implicitly new appointments. |
| [AftercareReminderService.php](../app/Services/AftercareReminderService.php) | Shares lifecycle/participant locking. Preserve publication/due-date dedupe and audience rules; creating another meeting must not resend unchanged task/office reminders. |
| [ConcernReviewService.php](../app/Services/ConcernReviewService.php) | Missed-history currently uses whereHas('appointment'). Query permitted appointment history deliberately so a later meeting does not hide an earlier no-show. Keep recurrence as count of cases, not count of meetings, unless the separately reviewed score policy changes. |
| [ConcernAnalysisController.php](../app/Http/Controllers/ConcernAnalysisController.php) | Initial model preview requires no appointment. Check no meeting history exists, not merely a null head; never re-enable initial triage after a meeting completes. |
| [ReportService.php](../app/Services/ReportService.php), dashboards | Reports currently count cases/referrals, not sessions. Two meetings must still count as one case/request. Dashboard appointment totals should count qualifying meetings, without duplicate joins. A new session report is optional separate scope. |
| Seeders, feature fixtures, browser helpers | Direct appointment creation must set a consistent head/meeting number. Refresh prior appointment-revision/lifecycle/privacy/reminder/office/action-plan/concern-history tests. Keep per-role browser sessions isolated. |
| [tools/upgrade-development.php](../tools/upgrade-development.php) | Existing guard checks core row counts and appointment instants. Extend evidence to all prior appointment fields, head backfill, constraints, events/notifications and private records; existing checks alone are insufficient. |

No active route was found for the old StudentController/FacultyController appointment methods or legacy CaseWorkflowService. Keep them unmounted; do not mix their old schema/status vocabulary into this implementation. Re-scan shared-service references immediately before implementation because summary/admin work is occurring in parallel.

## Migration and rollback plan

1. Stop this application's scheduling writers/reminder worker for the guarded upgrade; keep older copies untouched. Snapshot its database, relevant private storage and secure key recovery material.
2. Preflight existing schema/index names, one-appointment-per-case integrity, request/case identities and all referenced rows. Preserve a full digest of existing appointment rows and event/notification IDs/content.
3. Add the nullable head and meeting number fields. Backfill only existing relationships: each existing appointment gets1; each associated case points to that exact ID. Do not synthesize appointments or revise original timestamps.
4. Create history/meeting-number indexes and the chosen pointer FK after testing their order. Ensure an appropriate case index remains for the appointment→case FK before dropping the old case uniqueness.
5. Verify every pointer belongs to its case; no case with history lacks a head; all original rows/dates/revisions are unchanged; all FKs/triggers still exist and integrity checks pass.
6. Start only code that writes the new invariant. Old code using updateOrCreate by case or direct creates without setting the head must not run during a mixed deployment.
7. Enable follow-up UI only after migration and first/full-flow checks pass. Save exact migration/runtime evidence.

SQLite may rebuild tables when constraints change; exercise preservation of inbound event/notification FKs and existing triggers on a disposable copy. MySQL needs independent index/FK-order validation and real locked-transaction tests. Do not assume transactional DDL rollback or claim parity from SQLite tests. MySQL is still the intended project database; this design does not authorize switching the local runtime.

The coordinating task's read-only probe identified local **MariaDB10.4.32 on port3307** as an available compatibility-test candidate. That is not MySQL8. Any subsequent disposable-database result must identify the actual engine/version; passing MariaDB tests alone would not establish MySQL8 parity. No database creation, migration or configuration change was performed for this design.

**Rollback must be non-destructive.** Before changing any schema in down(), reject rollback if any case has multiple appointment rows or any row has a meeting number above1. Never delete later meetings, retain only max(id), or merge attendance to recreate the old unique constraint. If still safely single-meeting, drop the pointer FK/column in the proven order, restore original uniqueness and remove only the new schema artifacts. Once new meeting data exists, prefer a forward fix; restoring an old backup would lose new work and is not an automatic rollback option.

## Required acceptance tests

| ID | Scenario and concrete expected result |
| --- | --- |
| M01 | Migrate a single-meeting fixture with completed/confirmed/cancelled/no-show examples plus no-meeting cases. Original appointment bytes, IDs, UTC instants, revisions, events and notices are unchanged; head/meeting number backfill is exact. |
| M02 | Fresh install and migration rollback with no repeated data both work; rollback after meeting2 exists refuses before deleting data or partially altering schema. |
| M03 | Review → propose meeting1 → confirm → complete → propose meeting2 → confirm. Both IDs remain; meeting1's complete row/history is unchanged; head is meeting2; original concern review/ownership remains unchanged. |
| M04 | A no-show can be followed by a new meeting while preserving the no-show. A closed case requires explicit reopening; opening alone creates no appointment. |
| M05 | Replay meeting1 confirm, cancel, reschedule, reschedule-decline and attendance routes after meeting2 exists. Each rejects without changing either meeting, case/request state, notifications or audit counts. Include equal revision values across the two rows. |
| M06 | An old case/proposal/reopen form with meeting1 ID/revision cannot act on meeting2 even if the revision integers coincide. Missing/foreign/mismatched head ID and revision also fail. |
| M07 | Two follow-up submissions from the same old page produce one new meeting. The second returns a stale-state error. Independent concurrent requests on a disposable MySQL fixture must prove this, not just sequential replay. |
| M08 | An active current meeting blocks a new follow-up; all-active-row scans reject a deliberately inconsistent case with a second active row rather than guessing. |
| M09 | Conflicting student/provider appointments, current classes, inactive windows and stale candidate keys are rejected. Exact reschedule exclusion works only for its own head. Two cases cannot concurrently reserve overlapping time for the same participant. |
| M10 | Rescheduling meeting2 updates meeting2 only, keeps its number and increments its revision. Meeting1's times, confirmation, attendance and prior events remain unchanged. |
| M11 | Cancel meeting2 keeps previous completion/history and the open case; outstanding referral/plan/office guards still apply. First-meeting cancellation keeps its explicitly tested prior behavior. |
| M12 | Case closure with future meeting2 cancels only meeting2. A started confirmed head requires attendance. Unfinished referrals/plans/office records block closure; old meeting completion does not satisfy current attendance. |
| M13 | Two scheduler ticks deliver one pair of meeting2 reminders; meeting1 notices/history are not retargeted. A stale iterated appointment cannot cause delivery for a different head. Reschedule/cancel invalidation is meeting-specific. |
| M14 | Adding meeting2 does not resend unchanged action-task/office-aftercare reminders or complete their work. Audit/event failure rolls back new row, head advancement, sequence, statuses and all notifications together. |
| M15 | Student sees only own history and allowed schedule/status fields. Assigned faculty sees authorized history; other faculty/Admin and limited office recipients cannot gain full request/meeting/attendance detail through lists, routes or notification links. |
| M16 | Case/request/report totals remain one for two meetings; scheduled/attendance counts use meetings deliberately. No join duplicates a case. An authorized prior no-show remains available to the existing concern-history rule even when the new head is completed. |
| M17 | Wrong-case/nonexistent head pointers fail closed on read and write; code never follows another case's appointment from a submitted ID. Eager-loaded and lazy current relations agree. |
| M18 | Actual multi-browser workflow preserves stale-page rejection, same-time rescheduling, mobile history readability and Philippine-time display. Stop/restart and rerun reminders; no duplicate meeting or notification appears. |

Completion of these tests would establish the bounded faculty follow-up workflow. It would not establish recurring schedules, office-provider meetings, broad faculty-originated intake, measured production capacity or institutional acceptance.
