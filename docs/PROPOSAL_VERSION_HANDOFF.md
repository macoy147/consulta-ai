# Appointment proposal revision handoff

Updated: 2026-09-18
Active copy: 90 Percent Development/Consulta.AI only.

## Implemented

Appointment responses now require an explicit `appointment_revision` field. Each active form contains its rendered appointment revision; a first proposal or a case without an appointment carries explicit `0`. Missing, null, non-integer, negative, or stale tokens cannot bypass validation. Users receive: “This appointment has changed. Refresh the page and try again.”

The additive `2026_09_18_120000_add_appointment_revision.php` migration adds an integer `revision` column with default `1`. Existing appointment dates, statuses, records and history remain unchanged; no new table is introduced. The model also supplies an initial value for newly constructed records.

Checks compare the submitted value with the fresh appointment loaded under the existing participant → request → case → appointment locks, after authorization. The value from a stale route/model object is not used as the current revision.

Every appointment state change increments the revision transactionally:

- Initial proposal starts at 1; replacing a proposal increments the existing revision.
- Student confirmation, reschedule request and cancellation increment it.
- Declining a reschedule and proposing the original time again increments it, even when the date/time remain identical.
- Attendance completion/no-show increments it.
- Case closure that cancels an active appointment increments it.

Required guarded actions are student confirmation/rescheduling/cancellation; faculty proposal/replacement/decline; staff attendance; and authorized case updates. The case update check prevents an old case page from silently cancelling a newer appointment. Review rejection only applies before an appointment exists and expects revision 0 after existing review-state guards.

Revisions appear in private lifecycle before/after snapshots. General audit facts remain minimal; revision values are not added to the administrative audit payload. Notifications, audit records and state/revision writes remain in the same transaction and roll back together. Existing UTC persistence and Philippine-time display are preserved.

## Verification

Focused `ProposalRevisionTest`: **12 tests / 131 assertions passed**, using SQLite in memory and separate testing storage.

Covered existing-record migration preservation; old student confirmation/reschedule/cancellation after replacement; original-time re-proposal; stale faculty responses across two reschedule cycles; stale case closure; duplicate response without extra history/notifications/audit; missing/invalid tokens; explicit initial 0 and hidden form values; attendance revision; confirmation and replacement audit-failure rollback; and stale model versus fresh locked revision.

Eight existing regression files were adapted to send current revision values while preserving their original assertions: AuditWorkflowTest, FullWorkflowTest, LifecycleTest, NotificationTest, SchoolTimeTest, VerifiedRoutingTest, CaseAccessTest and ExpandedWorkflowTest. The separate adaptation check passed 5 tests / 30 assertions. Final full isolated suite: **204 tests / 1,719 assertions passed**. Result saved in workspace-root `.tmp/time-audit-browser-20260918/results/phpunit-results.json`.

Root browser verification passed using real forms: pending proposal A → reschedule → replacement B; old-tab confirmation/cancellation rejected; refreshed confirmation accepted. Mobile width passed with no browser/server errors or external requests. Evidence: workspace-root `.tmp/time-audit-browser-20260918/results/proposal-version-results.json`.

After integration tests passed, root applied the migration through the guarded development upgrade. All 18 core table counts and appointment instant hashes remained unchanged. Backup: `storage/app/private/development-backups/before-migration-20260918-110109-2ebd6c.sqlite`. All six migrations report Ran; app8001 returns HTTP200 and the local reminder worker continues successful minute ticks. No version 2.0/MySQL edits or resets. Disposable browser data was migrated independently for verification.

## Boundaries

- Revisions prevent stale browser writes to appointments; they do not measure production database concurrency throughput or replace participant locks/conflict checks. Concurrent-load testing remains pending.
- This does not add recurrence or multiple appointments per case.
- Case notes, referral decisions, account/academic edits, and general case content do not receive independent record revisions in this slice. Case update checks guard appointment changes, not concurrent edits to case narrative when the appointment is unchanged.
- Old open pages must refresh; they cannot submit without a revision. There is no compatibility bypass or automatic action retry.
- Direct database maintenance can bypass application revision increments. Active application write paths are covered; unmounted legacy controllers are not supported as alternate routes.
