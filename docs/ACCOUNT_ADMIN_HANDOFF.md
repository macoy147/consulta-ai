# Account administration handoff

Updated: September 21, 2026.

## Implemented scope

Administrator > Users & roles now creates, lists, filters, edits, activates, deactivates and soft-deletes Student, Faculty, Dean and Guidance / SAO accounts. Administrator accounts and self-management are excluded from these administrative forms; personal profile and password flows remain separate. No new roles, table or migration was added.

The active routes use `AdminAccountController` through `routes/accounts.php`. The existing route names and URLs are preserved; `admin.users.edit` and `admin.users.update` were added. Older account methods in `ProposalDemoController` are no longer routed.

Creation provisions the existing student or staff profile. Staff IDs, department and office location synchronize with `staff_profiles`; existing consultation eligibility/specialization values are preserved on edit. Student academic enrollment data is not changed by account editing.

Editable details are name, email, institutional ID, contact number and staff position/office location. Role and department are deliberately immutable after creation. A Dean's department affects academic case visibility; changing it belongs in a separately designed scope-transfer workflow with review of existing access. Existing `office_type` is also preserved because older office paths use it as an access scope. These forms do not introduce permission transfers.

## Security and data behavior

- Account writes run in a transaction and recheck a locked, active Administrator actor and allowed target role. Targets cannot be the actor or any Administrator.
- HMAC account revisions reject stale edits, status changes and deletion after account/security details change.
- Email addresses normalize to lowercase. Email/identifier duplicate checks include soft-deleted users and case variants; staff-profile employee IDs cannot be reused under another account.
- An email change clears email verification, rotates the remember token, and revokes password-reset records for both the previous and replacement address, including legacy case variants. No messages are automatically sent by account creation or editing.
- Status changes and deletion rotate the remember token and revoke outstanding reset records. Active-status middleware retains its existing session denial behavior.
- Deletion is soft deletion. An explicit intake assignment, nonterminal owned/student case, active targeted referral or current active teaching assignment blocks it until resolved.
- Deactivating an explicit intake recipient preserves the configuration and makes intake unavailable. It does not select a substitute. Creating a second active office recipient leaves the default intake ambiguous until an Administrator explicitly assigns one.
- Audit entries contain the action, actor/target identifiers and allowlisted roles/statuses/changed field names. They do not include names, addresses, passwords, contact details or replacement field values.
- Working pages contain controls and necessary status/error text only.

The small intake configuration table is documented separately in `INTAKE_ROUTING_HANDOFF.md`. No per-student adviser assignment or department-transfer workflow is claimed here.

## Verification

All account checks used isolated databases and fictional records. This account extension requires no schema migration. Root subsequently verified the combined application suite (**485 tests / 4,200 assertions passed**) and applied the two separate intake/recovery additive migrations to the working copy using the guarded backup `before-migration-20260921-101951-6ae162.sqlite`; all 18 core-table counts and appointment instants remained unchanged. No account emails were sent.

- `ManagedAccountTest`: **21 tests / 163 assertions passed**.
- Combined `ManagedAccountTest|FullWorkflowTest|IntakeRoutingTest|AuditLogTest`: **69 tests / 585 assertions passed**.
- Actual browser on disposable port **8372**: **8 checks passed**, no JavaScript errors and no external requests. Created Dean/Guidance accounts, edited staff details, rejected stale edits and assigned-account deletion, verified deliberate multiple-Dean intake configuration, verified deactivation with no fallback and reactivation, tested the new Dean sign-in/Admin denial, and checked desktop/mobile layouts.
- Desktop edit, mobile edit and mobile account-list screenshots were visually inspected. The account table scrolls within its container on small screens.

Browser runner: `tools/accounts/check-browser.mjs`. It refuses working ports 8000/8001/8002 and requires the disposable fixture flag. Evidence resides in the workspace's ignored `.tmp/intake-20260921/results/accounts/`: `browser-results.json`, `admin-account-edit-desktop.png`, `admin-account-edit-mobile.png`, `admin-accounts-desktop.png`, `admin-accounts-mobile.png`.

The shared disposable fixture remains running on port 8372 for root integration checks. It contains only fictional records, including new test office accounts and an explicit fictional Dean intake assignment. Production SMTP delivery and real-user account provisioning were not performed.
