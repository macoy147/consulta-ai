# Manual action plans handoff

Updated: 2026-09-19
Active development copy only; no legacy action-plan routes are enabled.

## Completed integration checkpoint

September 19: **261 tests / 2,395 assertions passed** in the full isolated application suite, including **38 action-plan tests / 349 assertions**. All 49 fictional walkthrough captures, actual sample OCR and landing navigation/image/keyboard/mobile/no-script checks passed. The real browser workflow passed draft add/remove/edit/publication, student acknowledgment, outdated-page rejection, private-result omission, staff outcomes, Dean publication and recipient notices, cancellation/history, closure guards and final case closure. Screenshots were visually checked at desktop and mobile widths; explanations remain on the landing page only.

Navigation: Faculty → **Case documentation → case → Action plans → New action plan**. Dean and Guidance/SAO use their permitted case workspace. Save a draft, correct it if necessary, then **Publish to student**. Student → **Case history → case → Acknowledge plan**. Staff use **Update task** to save an outcome, or **Cancel plan** with a private reason. The finished-plan label does not change an individual cancelled task into a completed task.

Evidence is under workspace-root `.tmp/action-plans-browser-20260919/results/`: `phpunit-results.json`, `phpunit.xml`, `capture-results.json`, `actual-ocr-extraction.json`, `landing-results.json`, `action-plan-results.json`, `development-smoke.json` and the desktop/mobile action-plan screenshots. An initial run caught a Blade rendering error, fixed before the successful full run. An appointment in the disposable browser fixture expired across a usage interruption; only that explicitly guarded test fixture was refreshed before the successful browser run. The retained initial failure log is historical, not the final result.

The working development database was upgraded with `tools/upgrade-development.php` after the passing checks. Backup: `storage/app/private/development-backups/before-migration-20260919-044355-e4e9e8.sqlite`. All 18 core record counts and existing appointment instants matched before/after. Seven migrations are now recorded as run; 23 application tables plus migrations bookkeeping. No working reset/reseed or version 2.0/MySQL changes occurred. Browser navigation on actual app8001 passed for Student and Faculty case pages and Administrator audit logs without changing case records. The local appointment reminder worker was still ticking successfully.

## Scope and model

This is a human-authored action-plan workflow. It does not execute an AI model or create transcript-derived suggestions.

New models `CaseActionPlan` / `CaseActionPlanItem` use `case_action_plans` / `case_action_plan_items`, deliberately separate from the inactive legacy ActionPlan models. The additive `2026_09_19_100000_create_case_action_plans.php` migration adds these two tables, producing 23 application tables plus migrations bookkeeping. Existing records are not reset, reseeded or converted.

Plan titles, task text, private task results and private retirement reasons use encrypted long-text storage. Tasks have Philippine calendar due dates, status and completion/cancellation timestamps/actors. A plan holds its current revision, immutable published-content revision after publication, acknowledgment revision/time/actor, publication actor/time, and completion/retirement timestamps. One unfinished draft/published plan per case is checked under the case lock and enforced by an additional SQLite partial unique index. Application guards and SQLite delete triggers protect stored plan/task history from deletion.

## Behavior

- Authorized full-case staff can create a private draft with a title and 1–10 tasks, each with text and a due date on or after the current Philippine date.
- Draft corrections require the exact current task ID set and plan revision. Title, task text and due dates can change. Task IDs/count are fixed; changing the count requires retiring the draft and creating another. Draft history records generic change events; it does not retain every previous draft text value.
- Publication is explicit. If a draft task has become past-due, publication requires correcting its due date first. Published title/task text/due dates cannot be edited. Staff retire a plan and create a new draft when published instructions need replacement.
- The owning student can acknowledge a published/completed plan's latest immutable publication. Acknowledgment is a receipt; it is not agreement with a diagnosis or a waiver. Receipt may be recorded for a completed plan after case closure.
- Staff can mark pending tasks completed or cancelled with a required private result. Completed/cancelled tasks are retained and cannot be overwritten or reopened. The plan becomes completed when every task is terminal; the page calls this Finished, while individual cancelled outcomes remain visible as cancelled.
- Retirement preserves completed/cancelled evidence and cancels remaining pending tasks. An unpublished retired draft stays hidden from students. Retired published plans remain visible as history, without staff-private reasons.
- Due-today/overdue states are derived from `SchoolTime::today()` and task due-date strings. Terminal tasks are never marked overdue.
- All plan mutations increment the optimistic plan revision. Publication saves `published_revision`; acknowledgment records that publication revision. Task progress does not invalidate an acknowledgment of unchanged published instructions.

The interface calls retirement Cancel plan, with Action plan cancelled confirmations, activity and notifications. Stored `retired` statuses and event identifiers retain their original values.

Plan writes use existing lifecycle participant/request/case/appointment locks followed by the plan and task locks. Fresh active-account and current full-case permission checks run inside these transactions. Required `plan_revision` inputs prevent old pages from publishing, acknowledging, editing, completing or retiring newer work. The concise error asks the user to refresh.

## Access and disclosure

Staff use `CaseAccess::canManage`, not the broader referral-documentation permission. Faculty see their assigned academic cases, Dean their authorized academic scope, and Guidance/SAO their assigned support cases. A limited referral recipient does not receive the originating office's action plan. Admin receives no private plan content.

`ActionPlanService::forCase(case,user)` returns explicitly assembled presentation arrays. Unauthorized/limited/Admin roles get an empty list. Students receive only published plans for their own case; private fields are absent entirely. Staff receive private result/reason fields. Encrypted models are never returned directly as the page payload.

Generic case activity/audit events record actor, time, case, plan/task IDs and revision without copying titles, instructions, results or retirement reasons. Draft events remain staff-only. Student publication/progress/retirement notifications contain no plan text. Acknowledgment notifies current case owner and original creator only when they retain active full-case authority. All state, event, audit and notification changes roll back together if any write fails.

Root owns case lifecycle integration: manual closure is blocked while a draft/published plan remains unfinished; cancellation of an appointment preserves an open case when an unfinished plan remains (or keeps it referred when a referral also remains). Plan operations themselves do not rewrite appointment/request/case status.

## Integration contract

Controller: `ActionPlanController` methods `store`, `update`, `publish`, `acknowledge`, `updateItem`, `retire`.

- `store`: case binding; `title`, `items[][text,due_on]`.
- `update`: plan binding; `plan_revision`, `title`, `items[][id,text,due_on]`.
- `publish` / `acknowledge`: plan binding; `plan_revision`.
- `updateItem`: task binding; `plan_revision`, `status` (`completed` / `cancelled`), `private_result`.
- `retire`: plan binding; `plan_revision`, `private_reason`.

`forCase` returns a list with `id`, `title`, `status`, `revision`, `published_revision`, `acknowledged_revision`, `is_acknowledged`, ISO UTC lifecycle timestamps, `can_publish`, `can_edit`, `can_retire`, `can_update_items`, `can_acknowledge`, and nested `items`. Each task contains `id`, `text`, `due_on` (YYYY-MM-DD), `status`, `is_overdue`, `is_due_today`, and completion/cancellation timestamps. Only staff arrays include plan `private_reason` and item `private_result`.

## Verification

Focused `ActionPlanTest`: **38 tests / 349 assertions passed**, using SQLite in memory and separate testing storage.

Covered encrypted storage and sanitized disclosure; Faculty/Dean/Guidance scopes; rejected student/Admin/unrelated/limited-referral writes; stale actor/case permissions; draft publication/corrections and exact owned task IDs; immutable published content; optimistic revisions; acknowledgment history and completed-case receipt; completed/cancelled task preservation; one unfinished plan and SQL/model deletion guards; Philippine midnight due/overdue behavior; invalid inputs; generic notifications to eligible recipients; audit/notification failures rolling back draft, publication and task changes. HTTP checks also cover draft/edit/publish/acknowledge/task/retire routes, missing/stale tokens, student/unrelated-role denial, and student-page omission of drafts/private fields. Closure checks cover both unfinished draft/published plans and appointment cancellation keeping the plan case open. A past-due draft requires date correction before publication.

Validation-redisplay regressions cover array-valued titles, task text, dates, outcomes and private reasons, plus associative task keys. Invalid requests redisplay successfully with scalar guards, escaped content and no database changes. Stale task and plan cancellation forms preserve the selected outcome/private reason only in their own open form, display the current revision, and leave stored state unchanged. Plan validation never populates the separate consultation-note form. Root records later browser/full-suite results separately.

The backend subtask did not modify the working database. The later guarded root upgrade and browser/full-suite results are recorded in the completed integration checkpoint above.

## Remaining limits

No AI plan suggestions, automated due-date reminders, scheduled follow-up appointments, recurrence, file attachments, task reassignment, student task self-completion, or historical draft-text versions are implemented here. Record revision checks do not replace production concurrency/load testing. SQLite-specific uniqueness/delete protections need equivalent enforcement before a different database deployment. Database-owner privileges can still replace files or schema; this is not cryptographic tamper evidence.
