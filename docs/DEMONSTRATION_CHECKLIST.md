# Five-role demonstration checklist

Updated September 28, 2026. The supplied schedule lists Dean checking on September 21–26 and the first adviser check on September 28–30, 2026.

This is an internal rehearsal record. Unchecked items are not accepted or verified by a demonstrator. Automated evidence is recorded separately in the feature handoffs; it does not establish institutional acceptance.

## Select the correct application

| Application | Address | Scope |
| --- | --- | --- |
| Active 3.0 | http://127.0.0.1:8002 | OCR/PDF drafts, local concern review, office workflows, reminders, intake assignments and account administration. Recovery/verification requires configured email delivery. The current working schema is through000100, including multi-day meetings, reviewed enrollment and teaching assignments, current-term student advisers, request clarification, consultation author tracking and scheduling settings. |
| Frozen 2.0 milestone | GitHub tag v2.0.1 | Historical checkpoint. Its former port8001 copy was retired and deleted; do not recreate or restart it. |
| Historical earlier copy named 2.0 | http://127.0.0.1:8000 | Earlier MySQL application; do not use it for this rehearsal. |

- [ ] Record the tested branch/commit, app address and Philippine date/time below.
- [ ] Use designated fictional accounts and records for all five roles. Keep separate browser profiles for role comparisons.
- [ ] Use an isolated rehearsal database/storage for failure scenarios and record changes; never reset or reseed either working database. Do not use real student records for screenshots.
- [ ] Prepare one current verified enrollment with an exact term/EDP/instructor mapping, one open academic case, one named office referral and one past confirmed appointment for attendance. Do not change the computer clock or invent attendance on a real record.
- [ ] Confirm the landing walkthrough loads. Working pages should show controls, records and necessary statuses; system explanations belong on the landing page.

## Run the connected scenario

Start with Administrator enrollment verification, then Student request, Faculty review/scheduling, Student confirmation, Faculty documentation/referral, office response and Student feedback. Finish action-plan tasks, office follow-up and referrals before closing the fictional case.

| Done | Role and click steps | Expected result |
| --- | --- | --- |
| [ ] | **Administrator:** Academic routing data → Enrollments. Open the fictional student's current term and verify the intended class. Check Classes & instructors. | The student has the correct current class/EDP and assigned instructor. OCR drafts have not created verified enrollment. |
| [ ] | **Administrator:** Classes & instructors → Import a teaching load. Read a fictional image or PDF page, correct the Faculty ID and rows, select the exact Faculty account and review matches. Verify the source and any explicit restorations. | Repeated EDP rows form complete class schedules. Printed units/types require source review; different lecture/lab component units do not overwrite catalog totals. The complete batch saves together with verifier/source/time, omissions stay unchanged and private Faculty drafts remain separate. |
| [ ] | **Administrator:** Academic routing data → Intake recipients. Designate the faculty adviser and office recipients using fictional active accounts. | New non-subject requests use the designated recipient; ambiguity/deactivation prevents fallback. Existing cases retain ownership and subject requests retain their instructor. |
| [ ] | **Administrator:** Academic routing data → Student advisers. Assign different advisers to two fictional students, then submit a general request as each Student. Change one assignment and submit another request. | New general/advising requests follow the current-term individual assignment. Earlier cases keep their original owner. A subject request still reaches its instructor; disabling global Faculty intake blocks individual overrides. |
| [ ] | **Administrator:** Users & roles → create a fictional Dean or Guidance/SAO account → Edit. Open the edit screen in two tabs and change a field in one. | The staff profile matches the account. Role/department stay fixed; the outdated second form is rejected. Active assignments prevent deletion. No private case content appears in account administration. |
| [ ] | **Administrator:** Scheduling settings. Change the allowed weekdays, suggestion window, new-availability duration and reminder timing in the isolated fixture; try saving an older second tab. **Faculty:** open Availability & slots and recheck a previously offered candidate. | Fresh controls follow the policy; outdated Admin saves and now-disallowed new proposals are rejected. Saved availability/bookings remain unchanged, existing proposals remain confirmable, and conflict checks stay enabled. |
| [ ] | **Student:** Verified study load → New consultation request. Select that subject and submit a fictional academic concern. | The request routes to the exact assigned instructor. No arbitrary instructor is chosen for an invalid or missing mapping. |
| [ ] | **Faculty:** Consultation queue → Initiate consultation. Select a current class or assigned advisee, choose an eligible student, enter an academic concern and acknowledge Student visibility. | The request records the actual Faculty author. Unrelated students remain absent, changed academic authority rejects the form, and no appointment is automatically confirmed. |
| [ ] | **Student:** Open the Faculty-initiated request and compare the author and concern. **Faculty:** Review, propose a slot; **Student:** confirm it. | The Faculty text is labeled accurately, its AI preview omits Student sentiment, and review plus Student confirmation remain required. |
| [ ] | **Faculty:** Consultation queue → submitted request → Clarification. Ask a fictional question. **Student:** open its notification and send a response. **Faculty:** reopen the request and review it. | Only the current participants see the exchange. Unanswered questions block review and scheduling. The original concern and ownership remain unchanged, and an older review tab is rejected. |
| [ ] | **Faculty:** Consultation queue → request. Review category/priority, record a correction if needed, and propose a valid future slot. | The reviewed assessment and proposed time appear consistently. Overlapping or unavailable times are rejected. |
| [ ] | **Faculty:** Pending assigned request → AI concern review → Analyze. Compare the category/sentiment and provisional priority with the original text. | Analysis saves nothing. Uncertain output needs manual category selection; eligible suggestions require a reason and explicit reviewed save. The model does not change routing or make an urgency decision. |
| [ ] | **Student:** My requests & cases → request, or Appointments. Confirm the proposal. | Request, appointment and case states agree. The displayed time is Philippine time. The relevant inbox contains a generic update. |
| [ ] | **Faculty:** Appointment schedule → prepared past confirmed appointment → Save attendance. Then Case documentation → its case. | Completed/no-show attendance is retained. Recording attendance alone does not close the case. |
| [ ] | **Faculty:** Case documentation → an owned open academic case → Transcribe recording. Select a prepared completed meeting provided by that Faculty member, confirm recording permission, upload a supported fictional WAV and Transcribe. Edit the preview, confirm review, Append to documentation, then separately Save documentation. | Previewing writes no note; edits clear review, cancel/source changes discard late text, and only the separate save persists the chosen visibility. Wrong providers, closed cases and meetings without completed attendance have no transcription control. |
| [ ] | **Faculty:** Case documentation → open case → Action plans → New action plan. Save a draft, edit it and Publish to student. | The student cannot see the draft. After publication, the student sees the plan and tasks; private staff outcomes remain restricted. |
| [ ] | **Student:** Case history → published plan → Acknowledge plan. | Acknowledgment is retained for the published revision. Task dates and pending/completed states remain visible as permitted. |
| [ ] | **Faculty:** Case documentation → open case → send a minimal referral to a named Dean or Guidance recipient. | Only eligible recipients can act. A referral does not expose unrelated private notes or grant full access to the originating case. |
| [ ] | **Dean — new in 3.0:** Academic cases → authorized open case → Office records → New Dean decision. Enter a private title/reason, select a decision, and add distinct optional student/staff messages. Save office draft → Edit draft → Save draft changes → Publish record. | Draft content stays private. Publication records the decision; only the explicitly supplied messages reach the eligible student/case staff. Private title, reason and outcome are not included in their shared view. |
| [ ] | **Guidance/SAO — new in 3.0:** Referral inbox → exact named referral → accept it. Open its case → Office records → New intervention. Choose the referral, Follow-up planned and a current/future Philippine date; add private notes and optional shared messages. Save office draft → Publish record. | The record becomes Follow-up pending. Guidance can use its authorized referral context without reading unrelated originating-office records. An unfinished office record blocks terminal referral/case actions. |
| [ ] | **Guidance/SAO — new in 3.0:** The same record → Complete follow-up → enter Private follow-up result → Save follow-up result. Then resolve the referral when its work is finished. | Follow-up completion and history are retained. The private result stays restricted; finishing follow-up does not automatically resolve the referral, close the case or book another appointment. |
| [ ] | **Student and referring Faculty — new in 3.0:** Reopen the same case after publication. Compare Office records and Notifications with the office account. | Each sees only the message intentionally shared with that audience. Private office drafts, reasons, notes and follow-up results remain absent. Blank audience messages produce no shared office content for that audience. |
| [ ] | **Faculty or other authorized case manager:** Finish/cancel outstanding action-plan tasks, resolve remaining referrals and office work, then Update case with a closure reason. | Premature closure is rejected. Eligible closure succeeds without deleting history. Reopening requires a reason and retains prior outcomes. |
| [ ] | **Administrator:** Audit logs → filter actor/action/date. Then Reports → select dates → Download Excel. | Audit entries identify actions without private office text. Excel contains aggregate summaries. Administrator cannot open or decide private cases through direct links. |

## Check errors, privacy and retained features

- [ ] **Office drafts:** leave a required reason blank or choose a future record date. A concise validation message appears and safe field values remain available for correction.
- [ ] **Office sharing:** publish a fictional record with both audience messages empty. It stays office-private; it does not produce a student/referrer message.
- [ ] **Outdated tabs:** open the same office draft in two tabs; save a change in one, then submit the older tab. The older action is rejected. Repeat the comparison for a changed appointment proposal.
- [ ] **Cancellation history:** cancel a published fictional office record with a private reason. Its published history remains marked Cancelled; the reason stays restricted.
- [ ] **Unfinished work:** attempt closure or terminal referral status while its office draft/follow-up is outstanding. The action is blocked. Cancel a future fictional appointment with unfinished office work; the case remains open.
- [ ] **Student OCR:** Study-load OCR → Try the sample. Confirm Alex Sample, sample ID and all three subject rows; correct a field, review, save, reopen and download JSON. The draft remains unverified and verified enrollment is unchanged.
- [ ] **PDF and faculty OCR:** choose a fictional PDF page; compare the rendered page with the extracted fields. Faculty Teaching-load OCR includes class sections and meetings. Correct uncertain codes before saving. TrOCR is optional and has documented recognition errors.
- [ ] **Account recovery:** use an isolated fixture with a bounded local SMTP capture to request a reset, follow the delivered link and sign in with the new password. Old links, old password sessions and wrong-account verification links must fail. A controlled delivery rejection must preserve the unverified account for resend. [Local SMTP acceptance](SMTP_ACCEPTANCE_HANDOFF.md) records the automated rehearsal; external inbox delivery is a separate deployment check.
- [ ] **Task and aftercare reminders:** in the isolated fixture, publish a due task and Guidance follow-up, run reminders twice, then complete/cancel the work. Notices must be deduplicated, role-scoped and unavailable after their source work ceases to qualify.
- [ ] **Reports and inboxes:** permitted staff can filter reports and download Excel. All five roles can read their own notifications and retain read state after signing in again. A limited referral does not expand report scope.
- [ ] **Direct access:** an unrelated account cannot read another student's OCR draft, private case or office record through a copied URL. Administrator receives no case-decision controls.
- [ ] **Mobile and keyboard:** check navigation, long records, form errors and landing screenshot enlargement without horizontal page overflow or lost keyboard focus.

## Backup and restart rehearsal — remaining manual checks

An automated database-only snapshot/restore check passed on September 20 in separate disposable files: schema/content and byte hashes matched, and integrity/foreign-key checks passed for 25 application/bookkeeping tables, 10 triggers and eight migrations. It did not replace the working database. No encrypted records were present, so key recovery was not exercised; private filesystem files, offsite recovery and restart are not covered. The checkboxes below remain for a demonstrator to complete the broader rehearsal.

- [ ] Record a consistent backup of the 3.0 database and its private storage before deployment changes. Retain the current and required previous decryption keys securely outside Git and screenshots.
- [ ] Restore that backup into a separate disposable location. Confirm integrity, core record counts, appointment instants and decryption of a fictional encrypted record. Do not overwrite a working database to prove restoration.
- [ ] Restart only the 3.0 app using its local launcher. Confirm port 8002, its own SQLite/storage and `consulta30_session`; retired port8001 must stay stopped.
- [ ] Sign in as each role after restart and open a permitted case or administrative page. A healthy landing/health endpoint alone is insufficient.
- [ ] Confirm the local reminder worker resumes and records a fresh successful tick. In the isolated fixture, a due appointment reminder is delivered once and survives restart without duplication.
- [ ] Confirm actual sample OCR still works with locally bundled assets. Save the launch/restart result and any failures in the evidence record.

## Claims and known limits

- Standard **Tesseract.js** reads student/faculty images and selected PDF pages. Optional local **TrOCR** has measured errors; the Faculty profile improves tested table cells while names and IDs still need correction. Two supplied student images matched8fields/35cells each with Standard. Broader institutional accuracy remains unverified.
- Local **mDeBERTa/XLM-RoBERTa** runs a transient faculty concern preview; initial routing remains rule-based. Staff review is mandatory and multilingual errors are documented. Bounded local English WAV transcription has actual model and application evidence; live capture, speaker identification and representative language quality remain open. Semantic retrieval and approved generated recommendations remain unfinished. Local summary candidates failed semantic evaluation and remain disabled.
- Official institutional forms and representative authorized evaluation sets remain pending. Use labeled fictional materials for public screenshots and demos; follow SAMPLE_DOCUMENT_POLICY.md.
- Appointment, published task and office follow-up reminders operate in-app with current-access and deduplication checks. External consultation email/SMS/push and production scheduling remain unverified.
- Cases retain multiple numbered appointments and an explicit current meeting. Faculty propose follow-ups after a terminal meeting; students confirm each separately. Six controlled MariaDB process races passed; production load capacity remains unverified.
- Recovery and signed verification workflows passed isolated tests, browser workflows and actual local SMTP acceptance. External inbox delivery and numeric-code/activation reconciliation remain open. Four-role account administration and global intake assignments are implemented. Per-student adviser assignments and the Faculty/Student request clarification exchange are implemented. Faculty-originated intake is integrated, with working acceptance tracked in FACULTY_INTAKE_HANDOFF.md; an approved urgency protocol remains a gap. A Dean's Clarification requested decision remains separate from the academic request exchange.
- Manuscript model claims, teaching-load ingestion and the appointment-selection workflow still require reconciliation with the implementation. No adviser acceptance is implied by this checklist.

## Optional email-code rehearsal

Use a separate fictional fixture with migration000110, configured local delivery, `AUTH_EMAIL_VERIFICATION_METHOD=code` and explicitly required verification. This source increment's native/browser/deployment status is recorded in [EMAIL_CODE_HANDOFF.md](EMAIL_CODE_HANDOFF.md); the working app's current defaults are unchanged.

- [ ] Register a fictional Student. Confirm that the verification page opens, a code arrives through the test mail service and protected workflows stay unavailable before verification.
- [ ] Enter one incorrect code. The page must show an error, keep the code field blank and reduce the remaining attempts. Enter the actual unexpired code and confirm access opens without changing the account's role.
- [ ] On another fictional account, request a replacement after the resend interval. The original form/code must not verify the replacement challenge. Check expiry and five incorrect attempts using the isolated test controls.
- [ ] As Administrator, change the account email away and back, or deactivate and reactivate it. The earlier code must remain invalid; issuance limits must remain in place.
- [ ] With a valid code already delivered, temporarily disable sending in the fixture. Send must be unavailable while the valid code remains usable and unverified workflows stay gated.
- [ ] Record the tested settings and results. Local SMTP capture does not establish external inbox delivery or institutional account-activation approval.

## Repeated-meeting rehearsal

- [ ] After recording attendance for the fictional first meeting, open its case and Schedule follow-up. Check that the earliest times appear first. Choose a later date and Show times; only that day's conflict-free choices should appear. A day without availability must stay empty. Select a valid time, enter the reason and propose it.
- [ ] Confirm the second meeting as Student, request rescheduling, then replace the slot as Faculty and reconfirm as Student. The first meeting must remain unchanged.
- [ ] Submit a case form opened before the follow-up. It must fail even if the two meetings share a revision number.
- [ ] Check student/faculty history, unrelated-faculty denial and limited referral privacy. Finish outstanding tasks before closing; only the future current meeting is cancelled.

## Multi-day class rehearsal

- [ ] Admin → Classes & instructors: add Monday/Wednesday/Friday blocks, save, assign an eligible instructor and reload. All blocks must remain under one EDP.
- [ ] Open two edit tabs. Save one and submit the other; the stale class/instructor action must fail. A second/third-day instructor overlap must fail too.
- [ ] Verify the fictional enrollment and open Student → Verified study load. Compare every day/time/room/mode.
- [ ] Attempt overlapping faculty availability and a class edit onto an existing fictional booked consultation. Both must reject with retained records; room-only changes must keep the same schedule.

## Rehearsal evidence

Latest multi-day milestone:580tests/4757assertions,12actualbrowser scenarios,4native Admin/availability races,7native appointment races,56public screenshots and working17-page/five-role/sampleOCR checks passed. Backup before-migration-20260921-114804-006763.sqlite preceded000040; all original values and exact backfill were verified. See CLASS_MEETINGS_HANDOFF.md. Human/adviser checkboxes remain unaccepted unless completed by the demonstrator.

Latest repeated-appointment regression passed **524 tests / 4,477 assertions**, nine actual browser checks and six controlled MariaDB process races. All56fictional walkthrough images passed. The working upgrade preserved all prior record values,10triggers and UTC instants after verified backup before-migration-20260921-111824-241b34.sqlite. Five-role navigation and sample OCR passed without case/draft saves. See REPEATED_APPOINTMENTS_HANDOFF.md for scope, original race failure and retest evidence. Earlier milestone evidence follows.

September21 combined isolated suite passed **485 tests / 4,200 assertions**. Independent browser checks passed for concern preview/manual save, task/aftercare reminders, recovery/verification, intake assignments and account administration. All54walkthrough images and navigation/mobile/no-script behavior passed. Working8002passedfive-role navigation and actual fictional sample OCR without case/draft saves. Evidence: workspace-root `.tmp/concern-ai-20260921/results/`, `.tmp/intake-20260921/results/` and `.tmp/auth-20260921/results/`. The guarded working migration preserved18corecounts/appointmentinstants with backup `before-migration-20260921-101951-6ae162.sqlite`. These automated results do not tick the human/adviser acceptance boxes.

Complete fictional encrypted/private-file/key restore passed, including deliberately missing-file/key failures and successful corrections. All five sessions survived a real server restart; a second reminder run created no duplicate notices. See RECOVERY_REHEARSAL_HANDOFF.md for the 10 before-restart and 9 after-restart browser checks. Restricted MariaDB validation passed 218 tests / 1,925 assertions; it does not establish MySQL 8 or concurrency support. The final landing gallery includes 55 fictional screens and passed navigation, mobile and no-script checks.

Historical September20 evidence: **324 tests / 2,855 assertions**, the five-role office workflow,49fictional captures and working navigation/OCR passed. Evidence remains in workspace-root `.tmp/office-workflow-browser-20260920/results/`; database-only restore record `recovery-result-20260920-012330-3cad8a62.json` is in that folder's parent. No adviser or demonstrator approval is implied.

| Record | Entry |
| --- | --- |
| Date/time (Philippine time), demonstrator | Pending |
| App URL, branch and commit | Pending |
| Isolated fixture and fictional account identifiers | Pending — no passwords |
| Five-role results and screenshot/evidence location | Pending |
| Failed scenario, expected/actual result and retest evidence | Pending |
| Backup/isolated restore/restart evidence | Pending |
| Outstanding requirement IDs from READINESS_PLAN.md | Pending |
| Demonstrator review / adviser feedback | Not recorded |

Related records: [Readiness plan](READINESS_PLAN.md), [office workflow handoff](OFFICE_WORKFLOW_HANDOFF.md), [version separation](VERSION_HANDOFF.md), [manuscript scope](MANUSCRIPT_SCOPE_BASELINE.md), [sample policy](SAMPLE_DOCUMENT_POLICY.md).

## Reviewed study-load import rehearsal

- [ ] As Admin, open Academic routing data → Enrollments → Import a study load in an isolated fictional rehearsal.
- [ ] Supply an image or PDF page, compare every extracted field/row, and resolve mismatched student, EDP, subject, full weekday/time schedule and instructor before matching.
- [ ] Check additions/already-enrolled rows, confirm every dropped class to restore, provide a program name/source reference and explicitly verify before saving.
- [ ] Confirm omitted classes and old item IDs remain; as Student, inspect all meeting blocks and submit a subject concern to the exact assigned teacher.
- [ ] Reject samples, wrong roles, stale/expired/cross-Admin/replayed reviews and incomplete rows without academic writes. Rehearse390px controls.

Automated evidence is separate from these unchecked human steps: OCR_IMPORT_HANDOFF.md records684/5388full regression,13actualbrowser scenarios,5native races,57-image gallery, preserving000050upgrade and18-page working checks. No generalOCRaccuracy or institutional acceptance is inferred.
