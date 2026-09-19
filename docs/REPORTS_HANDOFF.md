# Reports and aggregate workbook handoff

Updated: 2026-09-19
Scope: active 90 Percent Development copy only. No schema changes.

## Report contract and date meaning

`ReportService::normalizeFilters(array $input)` returns normalized `from` / `to` dates. Empty inputs default to the first day of the current Philippine month through Philippine today. Dates must be exact `YYYY-MM-DD`; impossible dates, reversed intervals and inclusive ranges over 366 days are rejected. `build(User, from, to)` independently validates dates and reloads the active account/role.

A selected interval includes Manila midnight on the first day through the last second of the final day, implemented as UTC lower-inclusive/upper-exclusive bounds. Cases are selected by `opened_at`, referrals independently by `referred_at`. Counts and status/priority summaries describe the **current state of cases opened within the interval**; they do not count status-change or completion events occurring within that interval. Daily rows include dates with zero activity.

The report array contains:

- `counts`: `requests` (case count, retained key name), `openCases`, `resolvedCases`, `referrals`.
- `byStatus` and `byPriority`: controlled `label` / numeric `total` rows. Unknown stored values become `Other`.
- `daily`: `date`, `cases`, `referrals`, including all dates in the interval.
- `roleLabel`, `scopeLabel`, `from`, `to`, `generatedAt` in Manila time.
- `recentCases`: at most 15 authorized full-scope cases, newest opened first, with a stable ID tie-breaker. Admin receives an empty collection.

Open cases exclude resolved, closed, rejected and cancelled states; the resolved count includes resolved and closed states. These definitions preserve existing dashboard terminology.

## Scope and confidentiality

Faculty, Dean, Guidance/SAO and Admin have reports. Students and guests do not. The service reloads current account status and role and uses current case assignments on each request; query parameters cannot expand role, account or scope.

Staff case aggregates and recent cases use `CaseAccess::scopeFullCases`. Being an incoming referral recipient does not reveal the originating office's case classification, priority or narrative through analytics. Referrals are counted separately using `scopeReferrals`. Dean case scope remains academic cases in the authorized department; Guidance/SAO case scope remains its own assigned support cases. Admin receives system totals with no case/student identifiers or record list.

The aggregation queries retrieve only dates, current statuses and priorities. Categories, names, concern text, counseling notes and referral summaries are not part of aggregate report content. The authorized staff-only recent list stays on screen and is explicitly removed before invoking the workbook generator.

## Downloads and audit

`ReportController::index` passes `report` and `filters` to `proposal.reports`. `export` uses `ReportWorkbook::contents(array)` and returns an XLSX attachment with a generic date-only filename, `no-store, private`, no-cache headers and `nosniff`.

Only aggregates reach the workbook. After workbook generation but before any attachment is returned, `report.exported` must be written successfully. The audit stores role, valid ISO dates and numeric case/referral counts; no subject identifier or private text. An audit storage failure returns an error without attachment headers or workbook delivery. This records generation of a server response, not proof the user saved or opened the file.

## Verification

Focused `ReportTest`: **13 tests / 149 assertions passed** on SQLite in memory and separate testing storage.

Coverage: Manila date boundaries, default month/today, leap-year 366-day limit, invalid/reversed/oversized dates, current-status counts and daily totals, zero-activity days, independent referral timestamps, limited-referral privacy, department/owner scopes, Admin aggregates without identifiers, controlled unknown labels, recent-case cap/order, account/scope revocation, guest/student/cross-role denial, ignored scope override parameters, four-role workbook content inspection, response privacy headers, minimal audit facts and audit-failure non-delivery.

The workbook's six focused tests passed 178 assertions. Final combined suite: **223 tests / 2,046 assertions passed**. The initial full run found an older enrollment test constructing tomorrow in UTC after Philippine midnight; using SchoolTime for academic calendar fixtures corrected the test, and the full rerun passed. No application enrollment behavior was relaxed.

All 49 fictional page captures, actual sample OCR and landing gallery passed. After spacing refinements the four report pages and landing were rechecked. The real browser filtered all four report roles, compared daily totals, downloaded real XLSX attachments, checked an empty interval/reset/mobile layout and five export audit records. All final runs had no browser/server errors or external requests. Five downloaded files independently opened with openpyxl, reconciled counts/daily values with the UI and contained no formulas or private case/student markers. Desktop and mobile report layouts were visually inspected.

Evidence: workspace-root `.tmp/reports-browser-20260918/results/`: capture-results.json, report-capture-results.json, landing-results.json, report-results.json, workbook-validation.json, phpunit-results.json, screenshots and fictional XLSX samples. This fixture was created September 18 and verified across the September 19 local-date boundary. No working database was reset, migrated or seeded; no schema change was required. App8001 remains available with its local reminder worker.

Chart bins are daily for periods up to 62 days, monthly thereafter; the Daily totals table and workbook always preserve daily rows. Visible recent records stay in the authenticated staff page; public walkthrough screenshots use only fictional identities. Capture tool supports --reports-only to refresh those four images without rerunning unrelated pages.

## Remaining limits

No individual-record spreadsheet export, concern-category report, historical as-of status, resolution-time metric, custom report builder, PDF export or scheduled report delivery is included. Counts are current authorized aggregates and can change when assignments or statuses change. Separate concurrent-load and report-retention policy work remains. This milestone does not establish overall 90% readiness or additional AI capability.
