# Case and referral access handoff

Updated: 2026-09-16. Applies to the 90 Percent Development copy only.

## Implemented access rules

CaseAccess centralizes list, detail, report, note and write authorization. Active route controllers enforce it, including faculty dashboards, queues, notifications and appointment actions.

- Student: own cases and notes explicitly marked student-visible. Internal notes, referral reasons and shared staff summaries are excluded.
- Faculty: assigned academic cases only. A historical welfare case mistakenly assigned to faculty is excluded from list, report, dashboard and direct-action access.
- Dean: academic cases assigned personally or within the account's department; no blanket access to counseling records or other departments.
- Guidance/SAO: personally assigned office cases. A shared role alone does not grant another counselor's case access.
- Administrator: aggregate case/report counts. No identifiable case feed, confidential notes, case updates or referral decisions.

New referrals require an active named recipient matching the target role. Cross-office recipients get the selected referral context rather than the original concern, appointment, resolution or office notes. Accepting a limited referral allows the exact recipient to write their own documentation; it does not expose another recipient's notes or transfer the original case's ownership. Restricted notes remain author-only. Student-visible notes remain readable by the student.

Referral transitions are pending → accepted/declined; accepted → in-progress/resolved/declined; in-progress → resolved. Terminal records cannot be reopened through this action. A legacy role-wide pending referral is claimed atomically when one recipient responds, after which other same-role accounts lose access. New role-wide referrals cannot be created.

## Evidence

Latest combined run: **119 tests / 1,148 assertions passed**. LifecycleTest also covers provider-only attendance, authorization of closure/reopening, hidden staff reasons and limited-referral history exclusion. A real student browser check confirmed that private attendance/closure/reopening reasons are absent. See LIFECYCLE_HANDOFF.md. The earlier count below records the original access milestone.

CaseAccessTest covers 11 confidentiality and transition scenarios, including other-recipient and outside-department notes, direct writes, named-recipient validation, legacy claiming and aggregate-only administration. ExpandedWorkflowTest covers the authorized documentation/referral transaction. The combined application suite passed **92 tests / 896 assertions** on 2026-09-16 using isolated SQLite in memory and separate storage.

## Limits

This is a tested application policy, not an official institutional consent/visibility approval. Role/department changes and account reassignment require further audit handling. Referral ownership transfer and structured receiving-office action plans remain separate requirements. Attendance, closure/reopening and appointment/request/case consistency are now tested as described in LIFECYCLE_HANDOFF.md; repeated appointments and complete audit coverage remain pending. See READINESS_PLAN.md.
