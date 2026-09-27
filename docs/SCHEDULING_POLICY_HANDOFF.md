# Scheduling policy

## Status — September24,2026

Integrated, verified and working-deployed after source `6cc9e36bbada5c112a2e9df2b9f5d81b3e76a18b`. Active full regression passes **999 tests / 7,364 assertions**; focused scheduling/reminder regression passes136/644. Active populated SQLite/MySQL probes preserve all30 original tables and15/13 existing guards and add exactly one table. Actual MySQL53/179, native guards11/129 and five native races pass. Seven real browser workflow groups plus a final view-only correction check pass. Working000100, five-role no-save navigation and all64 landing images are verified. Published and verified at `f6126825a08cb09c9b6046217434f28ff6a9a09e`, with frozen2.0 references unchanged; no overall90% claim follows from these counts.

## Controls and behavior

Admin → Scheduling settings contains availability-preview days ahead, appointment-suggestion days ahead, default new-availability duration, appointment-reminder hours and allowed weekdays. Conflict checks remain enabled. The form is restricted to the active Admin role and uses an expected revision to reject outdated competing edits. Unknown controls are rejected. All five values and their bounded before/after audit facts are saved atomically.

Initial values preserve21 preview days ahead,28 suggestion days ahead,30 minutes for a fresh availability form,24 hours for reminders and all seven weekdays enabled. Day horizons include today through the selected offset. Horizons accept1–90, reminders1–168 and default durations15/30/45/60/90/120; at least one weekday is required. Sunday is selectable when allowed. Existing availability retains its saved duration and weekday; an explicit valid duration in a previously opened form is not overwritten by a new default.

Proposals regenerate their candidate list using current allowed days and horizons. A now-disallowed candidate is rejected. Existing proposals remain Student-confirmable, and saved bookings are not moved, resized or deleted. Unrelated default-duration or reminder edits do not invalidate an otherwise valid candidate. New availability checks its weekday again when saved. A reminder run takes one fresh policy snapshot; the following run observes subsequent edits. The existing appointment/confirmation/schedule delivery key prevents repeat delivery after a policy change. No real mail provider is configured by this feature.

## Persistence and concurrency

Migration000100 adds `scheduling_policies`, a typed singleton with id1, four bounded numeric settings, a weekday mask, positive revision, optional updater and timestamps. SQLite/MySQL constraints protect its shape. A nullable updater can be removed physically without removing settings; soft deletion retains history. Rollback refuses changed configuration or retained policy audit history. This is independent global configuration, not a field on one Faculty availability row. Schema totals become29application tables plus password-reset infrastructure and migration bookkeeping:31 tables.

Admin updates lock the current actor before the policy. Proposal and new-availability writers acquire the shared policy lock after their existing participant locks, then re-evaluate current eligibility. They never take a new participant lock after the policy. Missing or invalid policy fails with an unavailable status rather than silently recreating defaults. Runtime reads are fresh, with no process-level setting cache.

## Evidence

- Private implementation:136 tests/644 assertions, plus schema inventory1/20. Active focused replay also passes136/644.
- Private actual MySQL8.0.46:53 tests/179 assertions, with one audit-DDL skip replaced by a separate real-trigger rollback probe. Five actual independent-connection races passed. These precede active replay and are not working-deployment evidence.
- Active populated SQLite probe:30 prior tables/all original values and15 existing triggers preserved; exactly one new policy table. Ten invalid policy shapes, foreign-key integrity, readable encrypted records, pristine rollback/re-add, changed-history refusal and real audit-failure rollback pass.
- Active full regression:999 tests/7,364 assertions. Active actual MySQL focused selection:53 passed/179 assertions, with the SQLite-only audit-DDL skip replaced by the actual native fault probe. Native guard/inventory selection passes11/129. Active populated native migration and all five independent-connection races pass; earlier availability and appointment values remain intact. Tests operate only on explicitly isolated databases/storage with fictional records and array mail.
- Seven real8382 browser groups pass: role/no-store controls, actual Admin saves and stale tabs, malformed payload recovery, current Faculty defaults/weekdays, rejection of an old unbooked candidate while an existing proposal remains confirmable, actual reminder delivery/deduplication, desktop/mobile layouts. No external mail, browser/server error or external request occurred.
- Visual review found that date-specific availability rendered a blank weekday. The table now displays the actual date or recurring weekday and labels inactive records. A bounded view-only check verifies all four dates and two inactive rows,45-minute/Friday controls, desktop/mobile layouts and unchanged complete record hashes. Full regression above precedes only this display correction; the actual corrected view passed independently. Two inspected fictional1440×1100 captures replace the landing examples, and all64 images pass navigation, mobile, keyboard zoom/focus and no-script checks.

The private native constraint probe initially expected FK1452 but received1216/23000 for the correctly rejected absent updater; its allowlist now accepts those specific FK codes. The old regression forbidding every Sunday was changed to reject an unknown weekday, while separate new cases cover allowed and disabled Sunday. A private fixture missing a required institutional ID and a PowerShell multiline parse error were corrected before use. No failed attempt is counted as a pass.

The first active native inventory still expected11 guards from before000090; exact names verified both additional origin guards and the corrected13-guard test passed. The initial browser helper did not account for CSS capitalization, then used raw PUT rather than the page's POST/method-override transport for a validation redirect. Failed fixtures remain archived; the actual-form replay passed. An initial root-directory preflight correctly refused its relative database path before touching records; the private helper now selects the exact application directory before bootstrapping, and the fresh preflight passed.

Public verification helpers are documented in [tools/scheduling-policy/README.md](../tools/scheduling-policy/README.md). Private evidence and upgrade preparation live in workspace `.tmp/scheduling-settings-20260924`; actual MySQL fixture evidence is under `.tmp/mysql-compat-mysql8-20260924/scheduling-policy-active`. Coordinate the exclusive3318 lease before mutation. Browser8382 is a separate fictional fixture.

## Working upgrade

Working000100 was applied after verified backup `before-migration-20260923-231608-025319.sqlite`. All original column values in29 prior non-migration tables,18 core counts, UTC appointment instants and15 existing guards were preserved. The private OCR inventory contained0 files and remained unchanged. The one new singleton has exact accepted defaults, revision1/null updater and its shape constraint; integrity and foreign-key checks pass. The schema now contains31 total tables. No reset, reseed, historical-copy change or database conversion occurred.

The same isolated8002 app/reminder worker restarted with HTTP200. Five-role navigation passed25 list/form pages plus two request details, pristine Admin policy values, Faculty defaults and actual Student/Admin sample OCR. Record saves, forbidden writes, browser errors and external requests were all zero; normal sign-in/session/audit activity remains separate from that count. Evidence: workspace `.tmp/scheduling-settings-20260924/working-smoke.json` and the adjacent backup verification JSON. MySQL remains the intended project database; the local runtime keeps its separate SQLite/key/storage/session configuration.

## Source and remaining limits

P2 Figure38 at paragraphs1554–1601 describes scheduling controls, FunctionD p3932 requires non-overlap and FunctionL p3940 covers global parameters and audit. Source SHA256 and paragraph convention are in [MANUSCRIPT_SCOPE_BASELINE.md](MANUSCRIPT_SCOPE_BASELINE.md). Exact limits/defaults and mandatory conflict protection are bounded implementation choices, not institutional-policy approval.

The90-day horizon has not been load-tested. Existing availability has no edit route in this increment. Production delivery, institutional weekday/window policy, broader model quality and human acceptance remain separate readiness requirements.
