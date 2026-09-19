# Audit handoff

Updated: 2026-09-18
Scope: the isolated 90 Percent Development copy only.

## Implemented

- Added `audit_logs` as an additive application table. Existing 18 core tables remain unchanged; alongside `case_events` and `system_notifications`, there are now 21 application tables plus migrations bookkeeping.
- `AuditService::log(action, actor, subject, facts)` accepts only enumerated actions/model types and structured safe metadata. Stored fields are actor numeric ID/role snapshot, action/category, subject type/ID, UTC timestamp, and allowlisted status/boolean/count/ID facts. Profile logs list changed field names, not values.
- No passwords, email addresses, names, contact values, IP addresses, user agents, concern text, note text, referral summaries, closure reasons, or raw before/after records enter these audit records. Failed/throttled login logs are anonymous, even when an account exists.
- SQLite triggers reject UPDATE and DELETE, including direct query-builder/quiet writes. A second additive migration rejects INSERT OR REPLACE for existing audit IDs. Eloquent guards also reject model updates/deletes. Numeric actor/subject references survive record deletion without cascading audit deletion.
- Admin → Audit logs is read-only, with action/account-ID/Philippine-date filters and pagination. Date filters convert inclusive Manila calendar dates to half-open UTC bounds. Display is Philippine time. No private records or case narrative are linked from this page.
- Transactional hooks: registration; profile/password changes; administrative account changes; terms/subjects/offerings/instructor assignments; verified enrollment; availability; new requests; case notes; and lifecycle case events. Root integration owns the active routing/controllers for these last categories.
- Successful sign-in records its audit entry and last-login timestamp together. If this fails, the session is invalidated. Logout and inactive-login rejection invalidate sessions even when their audit write fails. On such a storage error, the response remains a server error rather than claiming a successful audited operation.

## Verification

Isolated audit suite passed 29 tests / 165 assertions (includes three root integration scenarios picked up by the Audit filter), including numeric HTML-form ID normalization and raw SQL replacement rejection. The full combined suite subsequently passed **192 tests / 1,588 assertions**. The real browser proposed/confirmed a consultation and filtered its audit record by action, account and local date, with private note text absent; desktop/mobile controls passed. Evidence: workspace-root `.tmp/time-audit-browser-20260918/results/time-audit-results.json`.

Tests cover strict metadata filtering, anonymous failures/throttling, immutable Eloquent/SQL/quiet/replacement writes, retained source IDs after deletion, registration/login/profile/password rollback, safe logout failure, role access and read-only routes, Manila midnight date boundaries, term activation records, instructor removal and rollback, enrollment and note privacy/rollback. Database tests use SQLite in memory and separate testing storage. Root applied both additive migrations through the guarded development upgrade after backups; all 18 core counts and appointment instant hashes remained unchanged. Backup paths are in TIME_HANDOFF.md. No version 2.0/MySQL changes.

## Limits

- These records are prospective; no invented historical backfill.
- Database owner privileges can drop a trigger/table or replace the database file. This is application-level audit integrity, not cryptographic tamper evidence or off-site archival.
- The SQLite trigger protection is tested for this development database. Other database engines require equivalent write restrictions before deployment.
- Failed validation/authorization, record reads, external delivery, downloads, and runtime infrastructure changes are not comprehensive security audit coverage. Existing unmounted legacy controllers/services are not claims of implemented features and their obsolete `AuditService::record` calls are not part of the active routes.
- No email/password/IP/narrative search or export is provided. Broader reporting/export and retention policy remain separate readiness work.
