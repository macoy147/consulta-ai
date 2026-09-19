# Case and appointment lifecycle handoff

Updated: 2026-09-16. Active 90 Percent Development copy only.

## Completed behavior

- Confirmation, reschedule requests/decisions, schedule replacement and cancellation synchronize request, appointment and case states. Participant/request/case/appointment locks re-read current records. Invalid, unauthorized and terminal-state transitions fail without partial writes.
- Replacement keeps the prior and new schedule in dated activity and clears stale confirmation/completion/cancellation fields. Cancelling releases the slot. An active receiving-office referral keeps the case open even when the student cancels the meeting.
- Only the assigned provider can record completed/no-show attendance, after a confirmed meeting ends. Attendance requires a reason. Completed meetings leave the case in progress; no-show leaves it awaiting the student (or referred if another office is still working).
- Authorized staff can close/resolve/reject a case with a reason. Active referrals must first finish. A started confirmed meeting needs attendance recorded before closure. Future or unconfirmed appointments are cancelled on closure; staff-only closure details are not placed in student-facing cancellation text.
- Explicit reopening requires a reason, sets the request to follow-up, clears the current resolution/closed timestamp, and retains prior resolution and appointment results in event history. Generic status changes and referral actions cannot silently revive a finished case.
- Case activity records actor, time, transition, reason and before/after snapshots transactionally. Students see only permitted public event labels/schedule changes; staff reasons are hidden. Limited cross-office recipients do not receive the original case's activity history. There are no event edit/delete UI actions.

## Navigation

Faculty → Appointment schedule → Save attendance after a confirmed meeting ends. The assigned provider can also record attendance inside the case. Authorized staff → Case documentation → case → Update case / Reopen case / Case activity. Student appointment actions remain under Appointments; permitted activity is visible in their case.

## Implementation and data preservation

Core: CaseLifecycleService, SmartSchedulingService, ProposalDemoController, WorkflowExtensionController, CaseEvent, web routes, proposal appointment/request/case/queue views and consulta.css.

Migration 2026_09_16_120000_create_case_events_table adds one extension table. The 18 core application tables remain (19 application tables plus migrations bookkeeping). Historical activity before this migration is not fabricated or backfilled.

The guarded tools/upgrade-development.php verified this copy's SQLite/storage/cookie, created a SQLite backup, applied the additive migration and verified all 18 core record counts were unchanged. Backup: storage/app/private/development-backups/before-migration-20260916-110159-63f334.sqlite. The development isolation check and both migration statuses passed; port8001 returned HTTP200. No preserved version 2.0 code or MySQL data changed.

## Verification

- Full suite: **119 tests / 1,148 assertions passed** with SQLite in memory and separate storage/compiled views.
- LifecycleTest includes **27 scenarios**, covering role/ownership restrictions, expired/duplicate transitions, attendance timing, active-referral closure blocking, cancellation with active referrals, reason validation, retained history, stale bound models and transactional rollback when event insertion fails.
- Isolated browser passed completed/no-show attendance, closure, reopening with retained attendance, student confirmation/cancellation, cancellation history, hidden private reasons and mobile width checks. All 49 refreshed fictional pages and landing gallery checks passed. No browser errors, failed responses or external requests.
- Evidence: workspace-root .tmp/lifecycle-browser-20260916/{results,flow-results,landing-results}. tools/ocr-assets/check-lifecycle-flow.mjs refuses writes unless explicitly aimed at the isolated fixture on loopback8368. Screenshot capture preceded write scenarios. The actual OCR fixture also ran during capture.

## Remaining limits and next work

- Reopening supports documented follow-up; the current unique appointment-per-case schema does not support another meeting series. Attendance amendments/corrections also need a deliberate authorized workflow.
- September 18 appointment revisions now reject old pending-proposal responses, including return to the same status/time, stale staff responses, attendance and closure against a newer appointment. Automated and real multiple-tab checks passed; see PROPOSAL_VERSION_HANDOFF.md. Locks and sequential/multiple-tab checks are not concurrent-load evidence, which remains under R08.
- Case events are application history. September 18 adds transactional audit_logs for active account/academic/lifecycle actions with protected SQLite records; see AUDIT_HANDOFF.md for coverage and privileged-database limits. No historical audit is reconstructed.
- Full office review/scheduling/decisions, urgent handling, action plans and complete five-role acceptance remain on READINESS_PLAN.md. Legacy inconsistent terminal cases with active appointments are rejected rather than silently repaired.
- September 18 follow-up: local R15 notification delivery/read evidence, Philippine-time scheduling, active R16 audit and proposal revision protection are implemented and tested; see the corresponding handoffs. Final combined suite passed 204 tests / 1,719 assertions. No claim of measured 90% readiness.
