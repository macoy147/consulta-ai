# Five-role demonstration checklist

Rehearsal date: September 20, 2026. Dean checking begins September 21, 2026.

This is an internal rehearsal record. Unchecked items are not accepted or verified by a demonstrator. Automated evidence is recorded separately in the feature handoffs; it does not establish institutional acceptance.

## Select the correct application

| Application | Address | Scope |
| --- | --- | --- |
| Active 3.0 | http://127.0.0.1:8002 | Existing 2.0 capabilities plus tested manual Dean decisions and Guidance interventions/aftercare. The working database has the office migration. See OFFICE_WORKFLOW_HANDOFF.md for scope and evidence. |
| Preserved 2.0 milestone | http://127.0.0.1:8001 | Verified enrollment/routing, scheduling, protected cases/referrals, OCR drafts, notifications, audit, Excel reports and manual action plans. New 3.0 office records are absent. |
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
| [ ] | **Student:** Verified study load → New consultation request. Select that subject and submit a fictional academic concern. | The request routes to the exact assigned instructor. No arbitrary instructor is chosen for an invalid or missing mapping. |
| [ ] | **Faculty:** Consultation queue → request. Review category/priority, record a correction if needed, and propose a valid future slot. | The reviewed assessment and proposed time appear consistently. Overlapping or unavailable times are rejected. |
| [ ] | **Student:** My requests & cases → request, or Appointments. Confirm the proposal. | Request, appointment and case states agree. The displayed time is Philippine time. The relevant inbox contains a generic update. |
| [ ] | **Faculty:** Appointment schedule → prepared past confirmed appointment → Save attendance. Then Case documentation → its case. | Completed/no-show attendance is retained. Recording attendance alone does not close the case. |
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
- [ ] **Reports and inboxes:** permitted staff can filter reports and download Excel. All five roles can read their own notifications and retain read state after signing in again. A limited referral does not expand report scope.
- [ ] **Direct access:** an unrelated account cannot read another student's OCR draft, private case or office record through a copied URL. Administrator receives no case-decision controls.
- [ ] **Mobile and keyboard:** check navigation, long records, form errors and landing screenshot enlargement without horizontal page overflow or lost keyboard focus.

## Backup and restart rehearsal — remaining manual checks

An automated database-only snapshot/restore check passed on September 20 in separate disposable files: schema/content and byte hashes matched, and integrity/foreign-key checks passed for 25 application/bookkeeping tables, 10 triggers and eight migrations. It did not replace the working database. No encrypted records were present, so key recovery was not exercised; private filesystem files, offsite recovery and restart are not covered. The checkboxes below remain for a demonstrator to complete the broader rehearsal.

- [ ] Record a consistent backup of the 3.0 database and its private storage before deployment changes. Retain the current and required previous decryption keys securely outside Git and screenshots.
- [ ] Restore that backup into a separate disposable location. Confirm integrity, core record counts, appointment instants and decryption of a fictional encrypted record. Do not overwrite a working database to prove restoration.
- [ ] Restart only the 3.0 app using its local launcher. Confirm port 8002, its own SQLite/storage and `consulta30_session`; port 8001 must keep its preserved data/configuration.
- [ ] Sign in as each role after restart and open a permitted case or administrative page. A healthy landing/health endpoint alone is insufficient.
- [ ] Confirm the local reminder worker resumes and records a fresh successful tick. In the isolated fixture, a due appointment reminder is delivered once and survives restart without duplication.
- [ ] Confirm actual sample OCR still works with locally bundled assets. Save the launch/restart result and any failures in the evidence record.

## Claims and known limits

- OCR executes **Tesseract.js** on printed study-load images. **TrOCR, RoBERTa, Whisper/WhisperX and LLM integrations are not implemented.** Classification uses rules; action plans, Dean decisions and Guidance records are written by authorized staff.
- Official forms and real-format accuracy evaluation are unavailable. Use original fictional materials marked `FICTIONAL SAMPLE - NOT AN OFFICIAL SCHOOL RECORD`; follow SAMPLE_DOCUMENT_POLICY.md. Sample success is not measured official-document accuracy.
- Reminders currently run locally and appear in the application. Email/SMS/push delivery, automatic task/aftercare reminders and a deployed production scheduler are not included.
- Each case currently has one appointment. Follow-up dates and reopening do not create a repeated meeting series. Concurrent-load evidence remains separate from sequential or outdated-tab checks.
- Recovery/email verification, broader staff administration, faculty-initiated intake, configured adviser/office assignments and an approved urgent-response workflow remain readiness gaps. A Dean's Clarification requested decision does not implement a complete clarification exchange.
- Manuscript model claims, teaching-load ingestion and the appointment-selection workflow still require reconciliation with the implementation. No adviser acceptance is implied by this checklist.

## Rehearsal evidence

Automated evidence is separate from the unchecked human rehearsal: the complete isolated suite passed **324 tests / 2,855 assertions**; the five-role office workflow, all 49 fictional walkthrough captures, sample OCR and landing checks passed. Working app 8002 passed five-role sign-in/navigation and sample OCR without case-record changes. Evidence is under workspace-root `.tmp/office-workflow-browser-20260920/results/`, including `office-browser-results.json`, `phpunit-results.json` and `working-smoke.json`. Database-only recovery evidence is `recovery-result-20260920-012330-3cad8a62.json` in that folder's parent. No adviser or demonstrator approval is recorded by these results.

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
