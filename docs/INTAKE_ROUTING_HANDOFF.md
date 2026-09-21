# Intake recipient configuration

Updated September 21, 2026. Active version 3.0 only. Isolated browser verification is complete; working database migration remains pending until recorded below.

## Scope

Administrator → Academic routing → Intake recipients configures three separate destinations: Faculty adviser, Dean, and Guidance / SAO. Each has an explicit recipient, a disabled state, or the existing single-eligible-account behavior. Changes affect new requests only; existing case ownership, referrals, verified subject instructors and academic records remain unchanged.

Default behavior is preserved: adviser intake requires exactly one active Faculty account titled `Faculty Adviser`; office intake requires exactly one active account in its corresponding role. Missing or multiple recipients block submission. An administrator can deliberately designate any active Faculty account as intake adviser, or the matching active Dean/Guidance account, to resolve ambiguity. A user-editable title alone cannot override an explicit assignment.

An explicit assignment whose account is inactive, soft-deleted, hard-deleted or changes role blocks new intake. It never falls back to another account. Administrators must select a replacement or deliberately restore the default mode. Disabled and missing configurations also block submission with a concise validation message.

Per-student/per-program adviser assignment and office departmental allocation are not implemented by this slice. The advisory designation is a global intake destination; it does not prove completion of the full advising requirements.

## Schema and ERD

Additive migration: `2026_09_21_000010_create_intake_routes_table.php`.

`intake_routes` contains three uniquely keyed configuration rows with `route_code`, `mode`, nullable `recipient_user_id`, `revision`, nullable `updated_by`, and timestamps. Both user references point to `users`; hard deletion sets them null. The route row and its assigned/disabled mode remain, which prevents a deleted designated recipient from silently restoring default routing.

This is one new application table. The existing student/staff profile tables describe individual people and have cascading deletion; they cannot retain this global assignment state after a recipient is deleted. No new consultation, enrollment, or AI data table is introduced. The ERD needs the two optional user relationships: designated recipient and last administrator to update the configuration.

The migration seeds all three routes in `single_eligible` mode without assigning a new recipient or modifying existing records. Working migration must follow the application's backup/isolation procedure; tests never reset or reseed working data.

## Implementation

- `IntakeRoutingService`: shared eligibility/selection, fail-closed state checks, and optional row/user locking.
- `IntakeRoutingController`, `IntakeRoute`, `routes/intake.php`, and the `proposal.intake-routing` view: administrator configuration, active-role validation, and optimistic revision checks.
- `ProposalDemoController::storeRequest`: resolves non-subject intake inside the request-creation transaction with configuration and recipient locks.
- The unrouted legacy `ConsultationRoutingService` delegates its non-subject recipient selection to the same service and rejects subject requests without a valid assigned instructor instead of falling back.
- `academic.intake_updated` records administrator, assignment role/user, mode and revision through the existing allowlisted audit service. No concern text or private case content appears in this audit.

The administration page contains controls, current recipient and status only. Case content is not exposed to administrators. Student/faculty/Dean/Guidance accounts cannot read or modify intake configuration. A stale configuration form cannot overwrite a newer assignment.

## Verification

Isolated SQLite feature suite: **16 tests / 166 assertions passed**. Coverage includes the three preserved defaults, each ambiguous multi-staff route, explicit adviser/office assignments, active-role checks, soft/hard deletion, inactivation, changed role, disabled/missing configuration, stale revisions, ignored forged fields, unchanged existing cases/subject instructors, audit facts, access control and the legacy non-subject resolver.

The broader routing/academic/enrollment run initially passed 53 of 54 tests; the existing new-student enrollment navigation check returned 302 after an authentication middleware change. That unrelated failure was sent to the authentication agent for resolution. Record the final combined rerun below after it passes.

The actual browser workflow passed **8 checks** in the disposable fictional fixture on port 8372: two eligible advisers block unconfigured intake; explicit assignment persists; a stale form is rejected; the chosen adviser alone can open the new general request; a verified-subject request retains its exact instructor; students cannot access configuration; the admin page exposes no concern content; desktop/mobile controls fit. No browser errors or external requests were recorded. Desktop and mobile captures were visually inspected after the existing sidebar transition completed.

Evidence: workspace-root `.tmp/intake-20260921/results/browser/browser-results.json`, `admin-intake-desktop.png`, and `admin-intake-mobile.png`. The committed helper is `tools/intake/check-browser.mjs`; it rejects working application ports and requires explicit disposable-fixture settings. The fixture contains only generated seed accounts and fictional requests, with its own SQLite file, storage, session cookie and key.

Production MySQL compatibility and concurrency/load testing remain pending. PHP row locks and sequential stale-form tests do not establish production race coverage. Working migration remains pending; no working database was changed by this subtask.
