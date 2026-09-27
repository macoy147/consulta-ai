# Follow-up date selection

Updated September 28, 2026. Follow-up choices are chronological and can be filtered to an exact Philippine calendar date. Application, browser, working-navigation, native concurrency and public walkthrough checks have passed. No migration, table, model download or environment change is required.

## Workflow

Open **Faculty → Case documentation → a case → Schedule follow-up**. The earliest conflict-free choices appear first. **Choose date → Show times** lists choices for that date within the current scheduling horizon; **Earliest times** returns to the default list. A day with no choices stays empty. Faculty explicitly select a time, enter a reason and propose the meeting. The Student must confirm it.

The form is available only to the current Faculty case/request owner who provided the current completed, no-show or cancelled meeting. The case must remain open, its request reviewed, with no active meeting or unanswered clarification. Every submission repeats current authority, head/revision, policy, availability and participant conflict checks. Earlier meetings retain their schedules, attendance and documentation.

## Corrected behavior

Two failures were reproduced against the preceding source. When later availability was inserted first, equal follow-up scores caused later times to occupy the limited list ahead of earlier ones. A valid later-date proposal also failed when more than250 earlier choices filled the write lookup.

Follow-ups now sort by start instant, end instant and availability ID before limiting. An explicitly chosen day is validated as a real `YYYY-MM-DD` school date within today's inclusive suggestion horizon. The proposal parses its canonical availability/time key only after authority and lifecycle checks, then filters the exact day and saved window before the existing bounded lookup. It still regenerates and matches the complete key; a parsed timestamp does not authorize an arbitrary time. Initial consultation preference ranking is unchanged.

The follow-up writer reuses the already locked participant set instead of taking a late actor lock. Availability deletion now locks a fresh active Faculty account before its currently owned availability row, then deletes and audits atomically. Missing or foreign-owned stale rows return the same not-found response. Deleting availability retains existing bookings; the existing nullable reference to the deleted window becomes null without changing the appointment's time or status.

## Verification

- Full active isolated SQLite regression: **1,083 tests /7,871 assertions**, all passed.
- Private service/regression selection:97 tests/459 assertions; page checks13/71; deletion checks8/32. These selections overlap the full suite and must not be added to it.
- Actual MySQL8.0.46 active focused selection:108 tests/515 assertions, no failures or skips. Eight independent-process scenarios passed with observed lock waits and distinct connections: horizon/weekday changes, competing cases, duplicate current-head submissions, closure, and both proposal/deletion orderings. A policy change after a committed proposal preserved Student confirmation. Two real audit-trigger refusals rolled back availability deletion, including linked foreign-key changes, and the complete follow-up proposal. The isolated31-table/13-guard/zero-user/default-policy baseline was restored exactly; source and migration hashes stayed unchanged.
- Nine actual isolated browser groups passed: chronological choices, later day beyond288 earlier choices, final horizon day, empty/invalid dates, role/referral restrictions, changed policy, competing booking, proposal/confirmation, stale replay, rescheduling, retained history and mobile layout. All five original completed meetings remained unchanged; no browser errors, unexpected500 responses or external requests occurred.
- The refreshed fictional follow-up screenshot passed visual review. All65 landing images passed navigation, keyboard zoom/escape/focus, mobile and no-script checks without errors or external requests. Final captures selected a real available time and typed a fictional reason without submitting; all31 table hashes stayed unchanged after the authentication baseline. A separately recorded fixture timestamp correction made case/request creation precede the completed meeting and changed no appointment values.
- Working8002 verification passed five-role navigation across ten pages and three case details without case/note/draft saves, unexpected non-login record changes or private-file changes. Normal login audit/timestamp changes are accounted for. No model inference was repeated. The working copy has no eligible completed meeting for a successful follow-up demonstration; that workflow was exercised only with fictional isolated records.

The first browser helper incorrectly expected a JSON422 for a stale-head validation failure on an ordinary web route. The application correctly redirected with its changed-appointment message. The original fixture, script and failure were preserved; a fresh isolated run checked that exact message and unchanged records. No product status behavior or authorization assertion was relaxed.

Private evidence is retained under the workspace's ignored `.tmp/follow-up-rules-20260928` directory. Its integration manifest hashes the seven source/test files. The full-suite report is `.tmp/adviser-20260924/follow-up-full-first.xml`. Earlier frozen version folders, the retired application and historical databases remain unchanged.

## Scope

This is deterministic scheduling assistance. Partial2 manuscript paragraph anchors19534–19545 propose rules first and Faculty confirmation, but do not specify approved urgency-to-day intervals. This change does not invent such intervals, infer clinical urgency, generate intervention advice or complete every manuscript recommendation input. A preview reserves no time; proposal and Student confirmation remain separate decisions.
