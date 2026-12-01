# CONSULTA.AI 3.0

CONSULTA.AI is a web-based consultation management system for students, faculty, the Dean, Guidance / Student Affairs Office (SAO), and administrators. It brings consultation requests, academic routing, appointments, referrals, documentation and follow-up tasks into a shared workflow with role-based access.

Version 3.0 includes student and faculty document OCR, verified academic profiles, email-code verification, local concern-analysis previews and recorded consultation transcription. Reviewed drafts, student time preferences, assigned office assessment review and dated reminders support consultation scheduling, documentation and follow-up.

[Installation](docs/LOCAL_SETUP.md) · [Testing guide](docs/DEMONSTRATION_CHECKLIST.md) · [Version 2.0 baseline](https://github.com/tanocarlfrance-debug/Capstone-Project-CONSULTA.AI/tree/v2.0.1)

Active development uses `main` in the private [project repository](https://github.com/tanocarlfrance-debug/Capstone-Project-CONSULTA.AI). Earlier version branches, feature checkpoints and milestone tags retain the original development history. New feature work should branch from `main`.

Current verification: [mandatory human review](docs/HITL_PHASE3A_HANDOFF.md), [priority dashboard](docs/PRIORITY_PHASE3B_HANDOFF.md), [native acceptance and browser limits](docs/PRIORITY_PHASE3B_ACCEPTANCE_ADDENDUM.md), and [student/staff sign-in](docs/AUTH_LOGIN_UI_HANDOFF.md). These records describe isolated development checks and remaining acceptance gaps.

The local functional-review installation temporarily permits unverified accounts through an ignored environment setting. Source defaults retain mandatory verification; [review-mode instructions](docs/LOCAL_FUNCTIONAL_REVIEW_MODE.md) explain the temporary override and restoration. Credentials, databases, uploads, installed private models and backups are not distributed with the source.

[Latest patch notes — October 21, 2026](docs/PATCH_NOTES_3.0_2026-10-21.txt)

## Features

| Module | Description |
| --- | --- |
| Study-load OCR | Reads printed study loads from images or a selected PDF page, then lets students review, correct, save and export a private draft. |
| Study-load submissions | Lets students submit a reviewed draft with the original document for Administrator verification or return with a correction reason. Approval updates verified enrollment and the academic profile; pending changes preserve existing verified records. |
| Reviewed enrollment import | Lets administrators read a supplied study load or load a student's exported correction draft, match it to current academic references, verify its institutional source and save enrollment while preserving omitted classes. |
| Teaching-load OCR | Reads faculty details and class rows from images or a selected PDF page, including sections and meeting times, for review, correction and private draft storage. |
| Reviewed teaching assignments | Matches an independently supplied teaching load to the selected Faculty account and complete current class schedules. Administrators verify the source, review printed units and class types, and explicitly restore inactive assignments when needed. Omitted classes remain unchanged. |
| Academic records and routing | Connects verified enrollment, academic terms, EDP offerings and instructor assignments. Each class supports multiple meeting days and times, and subject concerns route to the responsible faculty member. |
| Intake assignments | Lets administrators designate the faculty adviser, Dean and Guidance/SAO recipients for new non-subject requests. |
| Student advisers | Assigns a Faculty adviser to an individual student for the current academic term. General advising requests use the designated adviser while subject concerns retain their verified instructor. |
| Consultation requests | Organizes Student submissions and Faculty-initiated academic consultations by category and priority. Requests retain their recorded author and require faculty review, with reasoned assessment overrides. |
| Student time preferences | Shows open times for a verified subject's instructor after checking both participants' classes and appointments. A selected time becomes a preference for Faculty review; the appointment still requires a proposal and Student confirmation. |
| Request clarification | Lets the assigned faculty member ask the student a question before review. Answers and reasoned cancellations retain their history, and unanswered questions pause review and scheduling. |
| Appointment scheduling | Supports faculty proposals, student confirmation, rescheduling and numbered follow-up meetings. Follow-up choices show the earliest available times or a selected date. Each proposal checks current availability and conflicts while preserving earlier meetings. |
| Scheduling settings | Lets administrators set allowed weekdays, suggestion windows, the initial duration for new availability and reminder timing. Audited revisions protect competing edits, existing bookings retain their schedules, and conflict checks stay enabled. |
| Case documentation | Keeps consultation notes, attendance, case status and activity history within the authorized case workspace. |
| Recorded transcription | Produces a local, editable English transcript from a supported WAV recording of a completed Faculty consultation. Recording permission, transcript review and a separate documentation save are required. |
| Referrals | Shares the necessary case context with the designated Dean or Guidance/SAO recipient and tracks acceptance, progress and resolution. |
| Action plans | Lets authorized staff publish dated tasks, obtain student acknowledgment and record completion or cancellation outcomes. |
| Dean decisions | Records a private reason and decision, with optional messages published separately to the student and eligible case staff. |
| Guidance interventions | Records private intervention notes, planned follow-up dates and outcomes within an assigned case or accepted referral. |
| Office assessment review | Lets assigned Guidance/SAO and Dean staff accept initial welfare or policy assessments, or change priority with a reason. Pending owner review blocks case-status changes and records a private review history. |
| Notifications | Provides private inboxes, unread filters, read timestamps and reminders for upcoming appointments, published action-plan tasks and office follow-up dates. |
| Account access | Requires email verification by eight-digit code for new installations, with expiring password-reset links and password changes that invalidate older sessions. Profiles provide role-specific academic-upload links. Mail delivery and existing-installation settings are covered in the setup guide. |
| Reports | Provides Philippine-date filters, activity charts and aggregate Excel downloads for authorized staff and administrators. |
| Audit logs | Records the actor, time and action for supported account, academic and consultation operations, with administrator filtering. |

Appointment dates and times are displayed in Philippine time. Meeting identity and revision checks prevent an older appointment form from changing a newer meeting. Action-plan and office-record revisions also reject outdated responses. Case closure requires a reason, no active referrals and no unfinished plans or office work. Pending office records must be finished before their linked referral can be resolved or declined.

The landing page presents the system overview and visual walkthrough. Working pages focus on forms, records, actions and status messages.

## User roles

| Role | Responsibilities |
| --- | --- |
| Student | Submit concerns, respond to appointments, review personal case history, manage OCR drafts, submit study loads for verification and acknowledge published action plans. |
| Faculty | Initiate academic consultations for eligible current class students or explicitly assigned advisees, review assigned requests and teaching-load OCR drafts, propose schedules, record attendance and consultation notes, manage referrals and maintain action plans. |
| Dean | Review authorized academic cases, record decisions, coordinate referrals and monitor department activity. |
| Guidance / SAO | Manage assigned support cases and incoming referrals, document interventions, complete follow-up and review permitted reports. |
| Administrator | Manage Student, Faculty, Dean and Guidance/SAO accounts, intake recipients, academic routing data and verified enrollment; review audit logs and aggregate reports. |

Case access follows the assigned staff member, authorized office and referral recipient. Students receive only permitted content from their own records. Referral access does not automatically include the originating office's private notes, and administrators do not receive private consultation content.

Non-subject intake can use a designated active recipient or the sole eligible account for that role. Ambiguous, disabled or unavailable assignments prevent submission until administration resolves them. Assignment changes apply to new requests and preserve existing case ownership. Subject requests continue to use verified instructor mappings.

## Consultation workflow

1. **Academic verification:** the administrator maintains the current term and class offerings and verifies instructor assignments manually or through a reviewed teaching load. Students submit reviewed study-load details with the original document; the administrator checks the academic matches and verifies enrollment or returns the submission for correction. Manual enrollment entry and reviewed study-load import remain available.
2. **Consultation initiation:** a student submits a concern and selects a verified subject when relevant. For a subject request, the student can browse the instructor's open times and choose a preference, or enter meeting preferences manually. The system identifies the responsible instructor or office. Faculty can initiate an academic consultation for a student in their current verified class or explicit adviser roster. The student can read the Faculty-authored concern and see who initiated it.
3. **Faculty review:** the assigned faculty member can request clarification from the student, then review the suggested category and priority, accept the assessment or record an override. Each question must be answered or cancelled before review continues.
4. **Appointment agreement:** faculty propose an available time. The student confirms, requests a different schedule or cancels.
5. **Consultation documentation:** the provider records attendance after the meeting and maintains permitted case notes. For an eligible completed meeting, Faculty can transcribe a supported recording locally, correct the preview and append reviewed text before saving documentation.
6. **Referral and follow-up:** staff refer the case when another office is needed or publish an action plan for student acknowledgment and subsequent task updates. Assigned faculty can propose another meeting in the same open case after the previous meeting finishes; each meeting requires its own student confirmation.
7. **Case resolution:** authorized staff record a closure reason after outstanding work is addressed. Reopening retains the earlier case history.

Faculty initiation requires an explicit acknowledgment that its concern may be shared with the student. Current academic authority limits the selection list; historical case access or a Faculty title does not create a student directory. Sentiment is omitted from AI previews of Faculty-authored concerns, and Student confirmation remains required for an appointment. Older requests without recorded author metadata are labeled accordingly.

This sequence describes the academic consultation path. Office-routed concerns follow the receiving office's case and referral permissions. Assigned Guidance/SAO and Dean staff review eligible initial welfare and policy assessments before case-status changes. Request and case priorities update together; other staff cannot submit the owner's assessment review.

![A fictional Student chooses an open instructor time as a consultation preference](public/images/page-tour/student-time-preference.png)

Published action-plan tasks produce due-day and overdue reminders for the student and current case owner. Guidance follow-up reminders reach only the responsible authorized office account. Completed, cancelled or reassigned work is checked before delivery and before opening a notice. These reminders appear in the application; external delivery requires separate configuration.

## OCR and automation

| Function | Implementation |
| --- | --- |
| Printed study-load and teaching-load recognition | Standard/Tesseract.js 7.0.0 in the browser; optional local Microsoft TrOCR for printed text. |
| Field extraction | Document-specific parsing followed by the account holder's review and correction. |
| Category and priority suggestions | Keyword rules for initial intake; optional local mDeBERTa category and XLM-RoBERTa sentiment previews with a provisional priority score for faculty review. |
| Instructor routing and schedule selection | Verified academic mappings, availability checks and preference ranking. |
| Consultation notes and action plans | Written and approved by authorized staff. |
| Office decisions and interventions | Written by the authorized office, with explicit publication of selected messages. |
| Reports and trends | Aggregated activity from records within the viewer's permitted scope. |

The OCR reader accepts printed English PDF, JPG, PNG and WebP files up to 8 MB, with up to 40 subject rows per draft. Images are limited to 24 megapixels. PDFs may contain 1-20 pages: choose one page and read its rendered image. Pages are reviewed individually and are not automatically merged. Students compare the extracted identity and schedule with the preview, correct the fields and save a private, unverified draft. Portal layouts support parenthesized student IDs, spaced subject codes and separate room/course columns. Extracted drafts remain separate from verified enrollment.

Students open **Study load** to review their saved OCR draft, attach the original PDF or image and choose **Submit for verification**. Submission freezes a separate copy for the Administrator and displays **Pending verification**. Editing the private draft does not change that submitted copy. Administrators open **Study-load verification** to inspect the original document, check the academic matches, then verify the load or return it with a correction reason. Previously verified enrollment remains available while a new submission awaits review.

Each approved row must match the student's identity, current term, exact EDP, subject, complete meeting schedule and assigned instructor. A source reference and explicit institutional verification are required. Approval updates the verified study load and student academic profile with the approved program, year and section. Existing classes omitted from a page stay enrolled; restoring dropped classes requires confirmation. Changed references and outdated reviews require another check. Original submitted documents are available only to their owner and Administrators. OCR alone does not establish document authenticity.

The separate **Academic routing data → Enrollments → Import a study load** workflow remains available for Administrator entry. **Load reviewed draft** accepts a Student's exported JSON alongside an independently supplied original document, with the same matching and verification requirements.

![Administrator reviews a fictional exported study-load draft before institutional verification](public/images/page-tour/admin-study-load-import.png)

Faculty use **Teaching-load OCR** to review their name, faculty ID, department, semester and school year, together with EDP codes, subjects, lecture/laboratory types, units, sections, days, times and rooms. The workflow is **choose a file and PDF page if applicable → read → compare and correct → confirm review → save or download the draft**. A later save replaces that account's teaching-load draft. The private draft does not establish a verified teaching assignment or create consultation availability. A [fictional teaching-load sample](docs/TEACHING_LOAD_SAMPLE_SOURCES.md) is available while official institutional forms await evaluation.

Administrators use **Academic routing data → Classes & instructors → Import a teaching load** to verify instructor assignments from an independently supplied document. Exact identity and complete current class schedules must match; printed units and class types require explicit source review. The import preserves omitted assignments and requires confirmation to restore an inactive one. It records the source, reviewer and time while retaining separate private Faculty drafts. Consultation availability remains Faculty-managed.

Standard/Tesseract processes image pixels in the browser and sends extracted text to the application. It rereads uncertain text regions and accepts a replacement only when multiple stronger-confidence readings agree. This can improve small text but cannot guarantee accuracy. Optional TrOCR sends a prepared image to the application server, where a pinned local model reads text regions without an external inference service. During recognition, the original PDF stays in the browser; TrOCR receives only the selected page's rendered image. Temporary server images are removed after processing, and saved drafts retain reviewed fields and extracted text. TrOCR requires [local model setup](tools/trocr/README.md). Both readers require human review; Standard remains the default.

Assigned faculty can run **AI concern review** on a pending academic request. Local mDeBERTa compares five concern categories. For Student-authored concerns, XLM-RoBERTa suggests negative, neutral or positive sentiment; Faculty-authored concerns omit sentiment and its priority contribution. Uncertain and truncated results require manual review. Eligible category suggestions can fill the correction form, where faculty check the original concern, record a reason and explicitly save their decision. Analysis itself leaves routing and records unchanged. Priority uses provisional rules and only case history already accessible to the reviewer; sentiment is not a diagnosis or a validated urgency measure. [Model setup and limitations](tools/concern-ai/README.md) describe the local installation and measured language errors.

Requests, cases, review forms and reports display **Low, Moderate, High and Urgent** priorities. Moderate corresponds to the existing Normal record value, preserving earlier records and filters. Urgent records retain their priority; changing the wording does not change the scoring rules.

![A fictional Faculty request with an uncertain local category suggestion requiring manual review and a Moderate priority](public/images/page-tour/faculty-concern-review.png)

The optional Faculty TrOCR reader uses dedicated printed-table image processing. It recovered all subject cells in the evaluated fictional teaching-load images and selected PDF page, but some names and IDs still require correction. Student TrOCR retains its existing image processing. These limited samples do not establish accuracy on official institutional forms.

**Recorded transcription** uses local Whisper for an English WAV recording from a completed consultation. The current academic case owner must also be that meeting’s Faculty provider and confirm permission from everyone recorded. The transcript remains an editable preview; review, append and documentation save are separate actions. Audio is temporary and deleted after processing. The reader accepts 16 kHz, 16-bit PCM WAV up to 8 MB and three minutes. It does not provide live capture or speaker identification. [Setup and measured limitations](tools/transcription/README.md) cover supported input and recognition errors.

**LLM-generated summaries and recommendations, live transcription, speaker identification and semantic retrieval remain planned capabilities.** Handwriting support, automatic merging of PDF pages and representative institutional evaluation remain pending.

![Faculty reviews a fictional recorded transcript before appending it to documentation](public/images/page-tour/faculty-transcription-preview.png)

## Screenshots

The following screens use fictional demonstration records. The landing page includes a 66-screen walkthrough.

### Intake assignments and account administration

Designate the recipients for new non-subject concerns and maintain staff accounts without changing existing case ownership.

![Administrator intake recipients](public/images/page-tour/admin-intake-routing.png)

![Student adviser assignments for the current academic term](public/images/page-tour/admin-student-advisers.png)

![Administrator account management](public/images/page-tour/admin-users.png)

### Account recovery

Request a reset link when email delivery is configured. Email verification confirms the signed-in account's address through a link or an expiring eight-digit code. Resend and attempt limits protect the code form; changing an account's email or status invalidates outstanding codes.

![Password recovery request](public/images/page-tour/guest-forgot-password.png)

![Blank email-code verification form for a fictional account](public/images/page-tour/guest-email-code.png)

### Academic profile

The Student dashboard and Profile show email verification, current approved academic details, and controls for uploading or viewing a study load. Academic fields update after authorized enrollment verification.

![Student dashboard with fictional verified academic details](public/images/page-tour/student-academic-dashboard.png)

![Student profile with fictional account and academic records](public/images/page-tour/student-academic-profile.png)

### Request clarification

Ask for missing details before reviewing an academic concern. The student answers within the request, and completed exchanges remain available to its participants.

![Student responding to a faculty clarification](public/images/page-tour/student-request-clarification.png)

![Faculty reviewing a completed clarification](public/images/page-tour/faculty-request-clarification.png)

### AI concern review

Compare category and sentiment suggestions with the submitted concern. Uncertain results remain available for manual review.

![Faculty AI concern review with an uncertain category](public/images/page-tour/faculty-concern-ai.png)

### Study-load OCR

Review recognized student information and subject rows before saving a draft.

![Study-load OCR with fictional student and subject fields](public/images/page-tour/student-study-load-ocr.jpg)

Select a PDF page, compare its preview with the recognized details, and review the result before saving.

![PDF page selection and editable fictional study-load details](public/images/page-tour/student-study-load-pdf.png)

Optional TrOCR returns editable fields from a local printed-text model. The original reading remains available while the student checks and corrects the draft.

![Local TrOCR reader with fictional, unverified results](public/images/page-tour/student-study-load-trocr.png)

### Faculty-initiated consultations

Choose an eligible current class student or explicitly assigned advisee and record an academic concern for Student visibility.

![Faculty initiating a consultation for a fictional enrolled student](public/images/page-tour/faculty-initiate-consultation.png)

The student sees the Faculty author and concern. Faculty review and Student appointment confirmation remain separate steps.

![Student viewing a fictional Faculty-initiated consultation](public/images/page-tour/student-faculty-origin-request.png)

### Teaching-load OCR

Review faculty details, class sections and meeting times, correct recognition errors, and retain a private draft separate from verified teaching assignments.

![Teaching-load OCR with fictional faculty and class details](public/images/page-tour/faculty-teaching-load-ocr.jpg)

### Reviewed teaching assignments

Match an independently supplied teaching load to the Faculty account and complete class schedules. Review printed units and class types, verify the institutional source and explicitly restore inactive assignments when needed. Classes omitted from the selected page remain unchanged.

![Teaching-load matches with fictional Faculty and class records](public/images/page-tour/admin-teaching-load-import.png)

Each verified assignment records its source, reviewer and verification time. A later class change retains the previous verification for review.

![Assignment verification source, reviewer and time](public/images/page-tour/admin-teaching-verification.png)

### Verified enrollment

Match a corrected study load to its student, term, class meetings and assigned instructors before explicit institutional verification. Existing classes omitted from a selected page remain enrolled.

![Reviewed study-load enrollment matches with fictional records](public/images/page-tour/admin-study-load-import.png)

Maintain each class’s meeting days, times, rooms and instructor, then verify the student’s enrolled subjects against institutional records.

![Class offering with Monday, Wednesday and Friday meeting blocks](public/images/page-tour/admin-academic-routing.png)

![Verified enrollment administration with complete class schedules](public/images/page-tour/admin-academic-enrollments.png)

![Student verified study load with all meeting days and times](public/images/page-tour/student-study-load.png)

### Appointments

Review each meeting’s schedule and status, respond to the current proposal and retain previous attendance.

![Student appointments with completed and current meetings](public/images/page-tour/student-appointments.png)

![Faculty appointment schedule with numbered meeting history](public/images/page-tour/faculty-appointments.png)

### Follow-up meetings and case history

Choose the earliest conflict-free time or a specific date after the previous meeting finishes. Record the reason and propose the next consultation. Each follow-up requires student confirmation and preserves earlier attendance, notes and tasks in the same case.

![Faculty follow-up scheduling after a completed consultation](public/images/page-tour/faculty-follow-up.png)

### Scheduling settings

Administrators manage allowed weekdays, suggestion windows, the initial duration of new availability and appointment reminder timing. Changes retain an audited revision and preserve saved availability and bookings. Conflict checks remain enabled.

![Administrator scheduling settings](public/images/page-tour/admin-scheduling-settings.png)

![Faculty case workspace with current and completed meetings](public/images/page-tour/faculty-case-show.png)

![Student case history with shared notes and numbered meetings](public/images/page-tour/student-case-show.png)

### Action plans

Review published tasks, check deadlines and acknowledge receipt of the plan.

![Published action plan with student acknowledgment](docs/images/version-2/action-plan-student.png)

[Mobile view](docs/images/version-2/action-plan-student-mobile.png)

### Notifications

Track updates and open the related permitted records.

![Student notification inbox](public/images/page-tour/student-notifications.jpg)

### Dean decisions

Record a decision and private reason, then publish separate messages for the student and eligible staff.

![Dean decision and office record controls](public/images/page-tour/dean-case-show.jpg)

### Guidance interventions and follow-up

Document the intervention, set a follow-up date and record its outcome within the permitted referral context.

![Guidance intervention and follow-up records](public/images/page-tour/guidance-case-show.jpg)

### Reports

Filter activity by date and download aggregate Excel reports.

![Faculty report filters, activity chart and Excel export](public/images/page-tour/faculty-reports.jpg)

### Audit logs

Review recorded operations by account, action and date range.

![Administrator audit log](public/images/page-tour/admin-audit-logs.jpg)

[Additional screenshots and capture details](docs/INTERFACE_HANDOFF.md)

## Technology and installation

| Component | Technology |
| --- | --- |
| Backend | Laravel / PHP |
| Interface | Blade, Bootstrap and JavaScript |
| Intended project database | MySQL |
| Printed-text recognition | Tesseract.js; optional local TrOCR through Transformers/PyTorch |
| PDF page rendering | Bundled PDF.js 6.3.289 in the browser |

Environment configuration, installation requirements and local startup instructions are available in the [setup guide](docs/LOCAL_SETUP.md).

The [data model](docs/DATA_MODEL.md) describes academic records, consultation relationships, workflow extensions and account-recovery storage.

Demonstration documents follow the [fictional sample policy](docs/SAMPLE_DOCUMENT_POLICY.md). Test instructions and verification records are linked from the setup guide.

## Roadmap

Further development covers broader academic import and the planned AI pipelines. Real email delivery and deployment validation for account recovery remain open. Selected workflows, record guards, migration preservation and concurrent writes have passed isolated MariaDB 10.4.32 and [MySQL 8.0.46 checks](tools/mysql-compat/MYSQL8_RESULTS.md). External consultation notifications, official-form evaluation, production deployment and transfer of the working database remain pending.

Implementation details: [readiness checklist](docs/READINESS_PLAN.md), [OCR testing](docs/OCR_TEST_CHECKLIST.md), [action plans](docs/ACTION_PLAN_HANDOFF.md), [reports](docs/REPORTS_HANDOFF.md), [notifications](docs/NOTIFICATION_HANDOFF.md), [audit](docs/AUDIT_HANDOFF.md), and [case access](docs/CASE_ACCESS_HANDOFF.md).
