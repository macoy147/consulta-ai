# Action-plan and office follow-up reminders

Updated September 21, 2026. Active version 3.0 only.

## Implemented behavior

The existing `consulta:send-reminders` command now also creates in-app reminders for published action-plan tasks and published Guidance follow-ups. The existing appointment reminder calculation and 24-hour default remain unchanged. The scheduled command still runs every minute with overlap prevention.

- A pending task produces one due-today reminder on its Philippine calendar due date, followed by one overdue reminder if it remains pending after that date. Repeated minute or daily runs do not produce repeated overdue notices.
- Task recipients are the owning student and the exact current case owner, subject to active account, role and full-case access. The existing task schema has no separate responsible-person field. There is no department-wide broadcast or automatic delivery to a former plan author.
- Guidance follow-ups notify only their current authorized writer: the owner of an assigned Guidance case, or the exact recipient of an accepted/in-progress Guidance referral. Students, referrers and administrators do not receive these reminders, even when a published office summary was shared with them. Private drafts never generate reminders.
- Notification text contains a generic task/follow-up status and a local case link. It omits task instructions, titles, office details, summaries, private results, student names and concern text.
- Reminder creation changes no source task, plan, office record, case or appointment. Student acknowledgment is not task completion; acknowledgment therefore does not invalidate an otherwise pending task reminder.

There are no email, SMS, browser-push or external-message deliveries. Reminders require the app's existing scheduler to run.

## Current access and lifecycle checks

Delivery occurs under the existing case lifecycle lock order, with plan/item or referral/office-record locks and fresh eligibility checks. Office reminders include the same participant locking order used by office mutations. Duplicate protection uses the existing unique notification delivery key, which binds the source ID, publication revision, due date, due/overdue phase, recipient ID and recipient role. Keys fit the existing 180-character column; no migration or new table was added.

The inbox, unread count, individual read, read-all and generated case link all use the same current-source visibility query. Cancelled/completed work, closed cases, future/replaced due dates, changed recipient roles and revoked assignments are withheld immediately. A due-today reminder stops appearing at Philippine midnight; a new overdue reminder appears when the scheduler next runs. Stored historical notification rows are retained.

Published task/follow-up dates remain immutable through the existing forms. To postpone published work, cancel the existing plan/office record and publish its replacement with a later date. The old reminder is withheld and the replacement becomes eligible on its own due date. Maintenance-style source-date changes also fail the old key match.

SQL key matching uses SQLite concatenation or MySQL `CONCAT` as appropriate and binds the current Philippine date. The focused checks exercised SQLite; MySQL compatibility has not been certified by this milestone.

## Files

- `app/Services/AftercareReminderService.php`: bounded scans, locked delivery, phase/key construction and current-source visibility.
- `app/Services/NotificationService.php`: restricted aftercare delivery wrapper using the existing deduplicated notification insert.
- `app/Models/SystemNotification.php`: adds current aftercare checks to the established access query.
- `app/Console/Commands/SendAppointmentReminders.php`: adds aftercare delivery to the existing scheduled command and total.
- `tests/Feature/AftercareReminderTest.php`: isolated behavioral and privacy coverage.

## Verification

The focused regression run passed **152 tests / 1,117 assertions**, including 16 new aftercare tests and all existing notification, action-plan, office-record and office-lifecycle tests. Database isolation used SQLite in memory and a separate compiled-view directory. No working database was reset, reseeded or migrated. Evidence: ignored `storage/testing-aftercare/results.xml`.

Covered exact recipients, private-content omission, key-length bounds, repeated-run deduplication, Philippine midnight, single overdue delivery, acknowledgment stability, completed/cancelled/draft/closed-case exclusion, postponement by replacement, direct source-date change, assignment/role/account changes, exact referral-recipient replacement, referral resolution, owned Guidance records, delivery rollback, stale read/read-all denial, inbox rendering and command integration. Existing appointment reminder regressions also pass.

The actual browser workflow passed **7 checks** on the isolated port8371 fixture: the real command delivered three reminders and then zero duplicates; four-role recipient/privacy checks; authorized case navigation and persisted read status; mobile layout; Faculty task completion; Guidance follow-up cancellation; and rejection of stale reminder read links. There were no browser script errors or external requests. Fictional records were created through application services in a separate case with exact database/storage/environment guards; the working port8002 database was untouched. Screenshots were visually inspected, including the mobile layout after its sidebar transition settled.

Browser evidence is in workspace-root `.tmp/concern-ai-20260921/results/aftercare-browser/aftercare-browser-results.json`, alongside student/faculty/Guidance reminder captures and a student mobile inbox capture. The reusable helper is `tools/reminders/check-aftercare-browser.mjs`; it requires an explicitly prepared disposable fixture and refuses working ports8000–8002. An initial helper run used `/guidance` instead of the existing `/guidance-sao` URL; this test-helper route was corrected before the passing run.

The broader application suite, MySQL validation, deployed scheduling, concurrency/load testing and institutional acceptance are separate checks. This milestone does not establish overall system completion or add AI-generated action plans.
