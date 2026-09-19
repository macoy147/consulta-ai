# September 20 system readiness plan

> Versioning decision, September 19: this is active **3.0 development**, branched from the frozen **v2.0.1** milestone. Its own SQLite database, storage and `consulta30_session` cookie use port **8002**. Older port8001/90 Percent Development checkpoints below describe the preserved 2.0 milestone. See VERSION_HANDOFF.md.

Updated: 2026-09-19
Status: active development. The folder name describes the target, not verified completion.

## Deadline and rules

Dean manuscript/system checking is September 21–26, 2026 in the supplied `images/capstone40 deadlines.jpg`. The user's target is 90% completion before September 21. Use September 20 for readiness and demonstration rehearsal. No adviser checklist is available; reconcile the latest manuscript with the agreed five-role workflow. Do not infer completion from page counts or passing render tests.

All deadline work belongs in this copy. Version 2.0 and its MySQL database remain the preserved baseline. This copy has its own SQLite database, private storage, application key, session cookie, and local port 8001. Never run tests, resets or seeds on the working MySQL database.

User rule: descriptions and system overviews belong only on the landing page. Other pages contain concise labels, controls, records and necessary status/validation messages. Official forms are unavailable; use clearly labeled fictional documents and record public references. Keep sample OCR results separate from verified academic data. Keep checkpoints current because usage limits may interrupt work.

## Current milestone

- September 19 latest complete: manual action plans with private drafts/corrections, explicit publication, student acknowledgment, Philippine task due dates/outcomes, cancellation/history, generic notices/audits and stale-page guards. Final full isolated suite: **261 tests / 2,395 assertions passed** (38 plan scenarios / 349 assertions). All 49 refreshed fictional screens, actual sample OCR, landing and cross-role browser workflow passed. Closing is blocked while draft/published plans remain; appointment cancellation preserves unfinished plan cases. Guarded migration added two tables after a backup, preserving 18 core counts and existing appointment instants. ACTION_PLAN_HANDOFF.md records exact scope/evidence. AI suggestions and automatic task-deadline reminders remain pending.
- September 19 previous complete: dated role-scoped report summaries/trends and actual aggregate-only XLSX downloads with export audit. Final full suite then: **223 tests / 2,046 assertions passed**. All 49 refreshed screens, actual OCR, landing and four-role report browser checks passed; independent openpyxl reads of five downloads matched page totals and contained no private record markers/formulas. No migration or working database reset. REPORTS_HANDOFF.md records exact scope and evidence.
- September 18 complete: Philippine-time input/display with unchanged UTC appointment instants; transactional account/academic/request/case audit with protected SQLite storage and admin-only filters; required appointment revisions rejecting outdated browser actions. Final full isolated suite: **204 tests / 1,719 assertions passed**. All 49 screenshots, actual OCR, landing checks, five-role notifications and proposal/confirmation/audit-filter browser checks passed. Real outdated-tab confirmation/cancellation were rejected and refreshed confirmation worked. See TIME_HANDOFF.md, AUDIT_HANDOFF.md and PROPOSAL_VERSION_HANDOFF.md. All 18 core counts and appointment instants remained unchanged through three backed-up additive migrations. App8001 and reminder worker are running.
- September 17 complete: persistent five-role in-app inboxes, read state/unread counts, exact-recipient notifications and working deduplicated 24-hour appointment reminders. Full suite: **154 tests / 1,370 assertions passed**. All 49 refreshed fictional pages, landing checks and five-role notification browser workflow passed. See NOTIFICATION_HANDOFF.md. Backup preceded the additive system_notifications migration; existing core counts remained unchanged. Earlier milestones below retain their original evidence.
- Completed: separate application copy with PHP dependencies and local OCR assets; independent development database initialized with demo records; independent application key/session cookie.
- Tested September 16: case/note/referral authorization, exact referral recipients and controlled status transitions; academic administration and explicit verified enrollment encoding; current verified term/EDP/instructor routing; historical-class/availability filtering; reschedule preference ranking; login throttling and session protection.
- Latest completed: synchronized confirmation/rescheduling/cancellation; completed/no-show attendance; reasoned closure/reopening; private case activity history and retained old/new schedule evidence. Browser lifecycle and student-privacy checks passed. See LIFECYCLE_HANDOFF.md for exact scope and remaining limitations.
- Combined development suite: **119 tests / 1,148 assertions passed**, SQLite in memory and separate storage. The development SQLite was backed up before adding case_events; all core record counts remained unchanged.
- Browser verification completed: all 49 pages passed desktop/mobile checks and all gallery navigation/image/keyboard/no-script checks passed. A new student registration → administrator enrollment verification → exact-instructor request transaction also passed in the browser. No browser errors, failed responses or external runtime requests occurred. INTERFACE_HANDOFF.md records the isolated evidence.
- Development startup isolation passed; app started at http://127.0.0.1:8001. Version 2.0/MySQL remains untouched.
- Inherited baseline: 32 tests / 336 assertions and OCR/interface browser checks. These do not establish that the newly discovered access, routing and lifecycle gaps are fixed.

## Acceptance checklist

| ID | Requirement to demonstrate and test | Status |
| --- | --- | --- |
| R01 | Five-role sign-in, inactive-account denial, own profile/password | Passed new-copy automated checks |
| R02 | Professional task pages, landing guide, responsive controls | Passed: 49 refreshed fictional screens and landing browser checks |
| R03 | Students cannot read staff-only notes; unrelated offices cannot open cases; Admin cannot decide cases | Passed scoped list/detail/report/write checks |
| R04 | Exact referral recipient, minimum-necessary context, valid acceptance/decline flow | Recipient/visibility/transitions passed; full handoff lifecycle pending |
| R05 | Requests use current verified enrollment and exact active term/EDP/instructor | Passed invalid/historical/dropped/ambiguous mapping checks |
| R06 | General/advising/Dean/Guidance routing has explicit ownership and no arbitrary faculty fallback | Partial: one active designated recipient; per-student adviser/office configuration pending |
| R07 | Human assessment review/override, priority queue, controlled urgent response | Review/state guards and case-priority sync passed; urgency path pending |
| R08 | Scheduling respects active classes, bookings, new reschedule preferences and concurrent proposals | Current-term/windows/preferences/stale-slot, Philippine-time/UTC preservation and outdated proposal revision checks passed; concurrent-load testing pending |
| R09 | Confirm/reschedule/cancel maintain consistent request/appointment/case states | Passed normal, invalid/terminal-state, outdated-browser revision and rollback checks; concurrent-load evidence remains under R08 |
| R10 | Attendance complete/no-show and consistent closure/reopening | Passed provider/time/reason/referral guards, retained history and browser workflow; repeated meeting series pending |
| R11 | Admin maintains terms, subjects, offerings and instructor assignments | Passed CRUD/identity/history/conflict checks; multi-meeting schema pending |
| R12 | Authorized verified enrollment encoding/import supports new students | Manual verified encoding passed end-to-end; external import pending |
| R13 | Real OCR reading, correction, private draft, restore/export and invalid-input/access checks | Verified on fictional sample baseline |
| R14 | Official-format/model accuracy evaluated on authorized material | Official forms unavailable; documented fictional samples meanwhile |
| R15 | All-role notifications and working scheduled reminders with delivery/read evidence | Passed local in-app inbox, delivery/read, recipient/privacy and reminder checks; note alerts and external/deployed delivery pending |
| R16 | Actor/time/action audit for account, routing, scheduling and case changes | Passed active account/authentication, academic/routing, availability, request/note/lifecycle audit with rollback/privacy/admin filters and protected SQLite records; comprehensive read/denied-access audit and retention policy remain outside tested scope; report export and action-plan changes are audited |
| R17 | Date-filtered, role-scoped reports and export without confidential leaks | Passed Philippine-date filters, scoped totals/current status/priority/trends, protected recent list, aggregate Excel export/privacy/audit and independent workbook reads; institutional template approval, PDF and AI forecasting remain outside scope |
| R18 | Action plans, student acknowledgment, due dates and follow-up | Passed manual drafts/edit/publication, acknowledgment, PHT due/overdue dates, staff outcomes/cancellation/history, closure/cancellation consistency, privacy/revision/audit/notification checks and browser workflow; AI suggestions, automatic task reminders and scheduled repeat meetings pending |
| R19 | Dean decisions with reason; Guidance interventions/aftercare | Partial generic notes/referrals |
| R20 | Login protection/recovery and authorized staff account administration | Login throttling/session checks passed; recovery/email verification/full staff management pending |
| R21 | Clarification, faculty-initiated intake, reopening/recurrence where required | Reasoned reopening passed; clarification, faculty intake and repeated appointments pending |
| R22 | AI requirements match manuscript; actual model execution and human review | OCR works; classification currently rules; remaining models pending |
| R23 | Complete five-role demonstration, restart/backup checks and user acceptance | Pending |
| R24 | Manuscript, diagrams, schema and feature claims match implementation | Pending reconciliation |

## Work order

| Target | Deliverable |
| --- | --- |
| September 16 | Complete isolation, confidentiality/access, authoritative academic data and office-routing foundations |
| September 17 | Referral/lifecycle/attendance consistency and enrollment administration |
| September 18 | Notifications/reminders, audit, settings, reports and exports |
| September 19 | Required AI/sample evaluation, cross-role scenarios and manuscript alignment |
| September 20 | Fix acceptance failures, refresh walkthrough, rehearse and save release evidence |

This is a priority schedule, not a promise that the broader manuscript is already covered. The 18 core application tables are preserved; case_events, system_notifications, audit_logs, case_action_plans and case_action_plan_items extend them (23 application tables, plus migrations bookkeeping). Adviser-assignment and multiple-meeting structures still need deliberate extensions and manuscript reconciliation. Audit records are prospective; no historical backfill or database-owner tamper-proof claim. Do not count inactive legacy models as completed features.

## Resume

Read root AGENTS.md and PROJECT_CONTEXT.md first. Continue in this folder only. Record actual changed files, tests, failures, source references and next action after each milestone. The September 15 partial access/academic code was completed and tested September 16, including enrollment and recipient-specific note fixes.

Next: R19 Dean decisions with reasons and Guidance interventions/aftercare, followed by unresolved manuscript AI and full acceptance requirements. Manual action plans, reports/Excel, Philippine-time input/display, active transactional audit and outdated plan/proposal responses are tested. Notifications/appointment reminders have real in-app delivery/read evidence and a working local scheduler. Preserve lifecycle privacy/history and the one-appointment-per-case limitation until a multiple-meeting design is implemented. R08 still needs concurrent-load evidence; passing sequential and multiple-tab tests does not establish production concurrency.
