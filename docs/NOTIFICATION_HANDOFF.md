# Notifications and reminders handoff

Updated: 2026-09-18. Active 90 Percent Development copy only.

September 18 follow-up: timestamps and new reminder messages now display Philippine time while UTC instants/deduplication stay unchanged. Historical stored messages retain their original labels. Full isolated suite passed 192 tests / 1,588 assertions; the five-role notification browser flow passed again in `.tmp/time-audit-browser-20260918/results/notification-results.json`. Time and audit behavior are detailed in TIME_HANDOFF.md and AUDIT_HANDOFF.md. The September 17 evidence below remains valid historical evidence.

## Completed behavior

All five roles now have a persistent personal Notifications inbox, replacing the old derived student/faculty lists and three placeholder pages. All/Unread filters, pagination, sidebar unread counts, Open, Mark all as read, and exact delivery/first-read timestamps are connected. Descriptions stay on the landing page; messages in the inbox are actual record updates.

- New request: student receipt and exact assigned owner, with no office-wide broadcast.
- Appointment proposals/replacements, attendance and case status/closure/reopening: permitted generic update to the student and current owner, excluding the actor.
- Student confirmation/reschedule/cancellation: assigned provider. Assessment review events stay staff-only.
- Referral creation: named recipient only. Referral response: original referrer only.
- Profile/password changes: affected account, including administrators. Unchanged profiles produce no duplicate status message. Administrators do not receive confidential case notifications.
- Stored messages omit concern text/titles, names, reasons, notes, referral summaries, passwords and meeting links. Current role, active status and case/referral access are rechecked in list, unread count, individual read and read-all. Action destinations are generated local routes; no stored arbitrary URL redirect is accepted.
- Delivery occurs inside the active workflow transaction. Failed notification insertion rolls back the workflow. Unique delivery keys prevent duplicates for replayed event/submission delivery and repeated reminder runs. Reading twice preserves the first read timestamp.

## Reminders and local startup

The formerly broken consulta:send-reminders command now calls NotificationService and reports new in-app deliveries. It checks confirmed appointments starting within 24 hours, excludes started/terminal/rescheduling/cancelled records, locks and rechecks the current case/appointment, and requires matching active student/provider assignments. Each confirmation version has its own delivery key. Rescheduling, cancellation, attendance and closure invalidate old reminders; expired or reassigned reminders also disappear at read time.

routes/console.php runs the command every minute with overlap prevention. The development launcher now starts tools/start-development-reminders.ps1, which launches the guarded tools/run-development-reminders.php wrapper hidden. An exclusive per-copy file lock permits one wrapper; it runs Laravel schedule:work, records output under storage/logs/development-reminders.log, and stops after the development web app has been unavailable for about three minutes. A stopped worker restarts through the normal development launcher.

Both initial launch and duplicate launch completed; the running log records successful minute ticks at 22:00 and 22:01 UTC on September 16 (September 17 in Manila). The fictional fixture also ran schedule:run successfully, delivering its two due reminders; the next direct command created zero duplicates.

This is local **in-app** delivery while the app/scheduler run. Email, SMS, browser push and a deployed always-on scheduler are not configured. The application/storage clock remains UTC; as of September 18 inbox timestamps and newly delivered reminders use Philippine time. No stored appointment instants were shifted. Older reminder text retains its original UTC label.

## Data preservation

Migration 2026_09_16_150000_create_system_notifications_table added one extension without changing the 18 core tables or case_events. At that milestone there were 20 application tables plus Laravel migrations bookkeeping. September 18 adds audit_logs, for 21 application tables plus bookkeeping (22 total).

tools/upgrade-development.php first backed up the development SQLite database, migrated and confirmed unchanged counts in all 18 core tables. Backup: storage/app/private/development-backups/before-migration-20260916-215621-ef156d.sqlite. The preserved version 2.0/MySQL database and code remain unchanged. No fictional browser records were added to the working development database and no notification history was fabricated for old transactions.

## Verification and evidence

Full isolated suite on September 17: **154 tests / 1,370 assertions passed** with SQLite in memory and separate test storage/compiled views.

The 35 NotificationTest scenarios cover five-role inboxes, exact routing/referral recipients, ownership, current role/assignment revocation, sensitive-content exclusion, saved read status, first-read preservation, read-all isolation, 24-hour boundary/expired/terminal reminders, duplicate prevention, reconfirmation, inactive participants, current provider matching, cancellation delivery, command execution and transaction rollback for workflow/password changes.

Browser evidence: workspace-root .tmp/notifications-browser-20260917/.

- results/capture-results.json: all 49 fictional pages passed desktop/mobile checks; the real sample OCR ran during capture.
- landing-results/landing-results.json: all 49 images and role/page navigation, keyboard enlargement/Escape, focus restoration, mobile and no-script fallback passed.
- flow-results/notification-results.json: all five inboxes, persisted reads, first-read preservation, mark-all/unread, actual scheduled reminders, named referrals, cancellation notification and removal of stale reminders passed. No browser errors, failed responses or external requests. Student and Guidance mobile screenshots were visually inspected.
- Reusable browser workflow: tools/ocr-assets/check-notification-flow.mjs; refuses writes except the isolated fixture on loopback8368.

## Remaining readiness work

This completes the local in-app notification/reminder milestone, not overall 90% readiness. Notification history is separate from the protected audit_logs added September 18. Appointment revision guards were then tested with notification rollback/deduplication in the final 204-test / 1,719-assertion suite. Production concurrency, full office actions, action plans, reports/exports, recovery/verification and remaining AI models stay on READINESS_PLAN.md. Student-visible note notifications are not yet connected; current notifications cover the explicit events above. No email delivery should be inferred from the profile's future email preference.

Reference: [Laravel 13 task scheduling](https://laravel.com/framework/docs/13.x/scheduling), consulted for every-minute scheduling, overlap protection and the local schedule:work runner.
