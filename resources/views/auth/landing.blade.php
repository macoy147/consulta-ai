@extends('layouts.public')
@section('title', 'CONSULTA.AI - Consultation and Smart Scheduling')
@push('styles')
<link href="{{ asset('css/landing-tour.css') }}" rel="stylesheet">
@endpush

@section('content')
<div class="landing-page">
    <section class="landing-hero">
        <div class="landing-hero-copy">
            <span class="type-badge mb-3">Student–faculty consultation platform</span>
            <h1>A clearer path to student support.</h1>
            <p>From the first concern to the next follow-up, CONSULTA.AI connects students, faculty, the Dean, and Guidance / SAO through consultation requests, scheduling, and case records.</p>
            <div class="action-row">
                <a class="btn btn-charcoal btn-lg" href="{{ route('student.login') }}">Student sign in</a>
                <a class="btn btn-outline-charcoal btn-lg" href="{{ route('staff.login') }}">Staff sign in</a>
                <a class="btn btn-outline-charcoal btn-lg" href="#walkthrough">Explore the pages <span aria-hidden="true">↗</span></a>
            </div>
            <div class="landing-proof-row" aria-label="Platform highlights">
                <span><i class="proof-dot"></i>Role-based access</span>
                <span><i class="proof-dot"></i>Verified routing</span>
                <span><i class="proof-dot"></i>Smart scheduling</span>
            </div>
        </div>
        <div class="landing-hero-visual" aria-label="Consultation workflow preview">
            <div class="workflow-card">
                <div class="workflow-card-head">
                    <div><span class="eyebrow">CONSULTATION WORKFLOW</span><strong>Request to appointment</strong></div>
                    <span class="status-badge status-confirmed">On track</span>
                </div>
                <div class="workflow-track">
                    <div class="workflow-step is-complete"><span>01</span><div><strong>Submit concern</strong><small>Student request received</small></div></div>
                    <div class="workflow-step is-complete"><span>02</span><div><strong>Verify and route</strong><small>Academic context matched</small></div></div>
                    <div class="workflow-step is-current"><span>03</span><div><strong>Find a clear slot</strong><small>Conflicts checked automatically</small></div></div>
                    <div class="workflow-step"><span>04</span><div><strong>Confirm appointment</strong><small>Both sides see the final schedule</small></div></div>
                </div>
                <div class="workflow-foot"><span>People make the decisions.</span><strong>The workspace connects the steps.</strong></div>
            </div>
            <div class="hero-orbit orbit-one"></div>
            <div class="hero-orbit orbit-two"></div>
        </div>
    </section>

    <section class="landing-trust" aria-label="Platform principles">
        <span>Designed around the complete institutional transaction</span>
        <div><strong>Request</strong><b>→</b><strong>Review</strong><b>→</b><strong>Schedule</strong><b>→</b><strong>Confirm</strong></div>
    </section>

    <section class="landing-section landing-features" id="features">
        <div class="landing-section-heading">
            <span class="eyebrow">EVERYTHING IN ONE PLACE</span>
            <h2>A clearer way to coordinate student support.</h2>
            <p>Each part of the workspace is organized around the people, records, and decisions that move a consultation forward.</p>
        </div>
        <div class="landing-feature-grid">
            <article class="landing-feature-card">
                <span class="feature-number">01</span>
                <h3>Structured consultation requests</h3>
                <p>Students submit concerns with verified academic context. Faculty can also initiate a consultation for an eligible class student or assigned advisee, then request clarification when needed.</p>
                <a href="{{ route('register') }}">Start a request <span>→</span></a>
            </article>
            <article class="landing-feature-card feature-card-accent">
                <span class="feature-number">02</span>
                <h3>Conflict-aware smart scheduling</h3>
                <p>Students can browse their verified subject instructor’s open times and choose a preference. Class schedules and appointments are checked for both participants; Faculty review and Student confirmation complete the booking.</p>
                <a href="{{ route('login') }}">View the workspace <span>→</span></a>
            </article>
            <article class="landing-feature-card">
                <span class="feature-number">03</span>
                <h3>Visible progress and records</h3>
                <p>Students and authorized staff can follow request status, numbered meetings, appointment decisions and consultation history. Each follow-up retains the earlier meeting’s schedule and attendance.</p>
                <a href="#workflow">See how it works <span>→</span></a>
            </article>
            <article class="landing-feature-card">
                <span class="feature-number">04</span>
                <h3>Study-load and teaching-load OCR</h3>
                <p>Students review study-load details and subjects; faculty review teaching assignments and class sections. Read an image or a selected PDF page, correct the result, and keep a private draft.</p>
                <a href="#ocr-guide">Learn about OCR <span>→</span></a>
            </article>
            <article class="landing-feature-card">
                <span class="feature-number">05</span>
                <h3>Connected case follow-up</h3>
                <p>Keep consultation notes and case status together. The Dean records decisions and Guidance / SAO records interventions and follow-up, with private office notes and separately shared messages.</p>
                <a href="#walkthrough" data-tour-shortcut="faculty-case-show">Explore a case <span>→</span></a>
            </article>
            <article class="landing-feature-card">
                <span class="feature-number">06</span>
                <h3>A workspace for every role</h3>
                <p>Students track their consultations, staff manage their work, and administrators maintain academic records, verified enrollment, and accounts.</p>
                <a href="#walkthrough" data-tour-shortcut="admin-users">See account management <span>→</span></a>
            </article>
        </div>
    </section>

    <section class="landing-section landing-process" id="workflow">
        <div class="landing-process-intro">
            <span class="eyebrow">HOW IT WORKS</span>
            <h2>One shared flow from concern to resolution.</h2>
            <p>The workspace keeps each handoff visible while leaving important decisions with the authorized people responsible for them.</p>
            <a class="text-link" href="{{ route('login') }}">Open your workspace <span>→</span></a>
        </div>
        <div class="process-list">
            <div class="process-item"><span>01</span><div><strong>Student submits</strong><p>The student describes a concern and chooses an open subject-instructor time or enters a meeting preference.</p></div></div>
            <div class="process-item"><span>02</span><div><strong>Faculty reviews</strong><p>Verified academic context supports the assigned faculty member’s review.</p></div></div>
            <div class="process-item"><span>03</span><div><strong>Schedule together</strong><p>A conflict-free slot is proposed, accepted, or sent back for rescheduling.</p></div></div>
            <div class="process-item"><span>04</span><div><strong>Confirm and follow through</strong><p>The student confirms the appointment. Staff record the consultation, update the case, and arrange a referral or follow-up when needed.</p></div></div>
        </div>
    </section>

    @include('partials.page-tour')

    <section class="landing-section landing-ocr" id="ocr-guide" aria-labelledby="ocr-guide-title">
        <div class="landing-section-heading">
            <span class="eyebrow">DOCUMENT REVIEW</span>
            <h2 id="ocr-guide-title">Read. Review. Keep the details.</h2>
            <p>OCR converts printed study loads and teaching loads into editable details from an image or selected PDF page. Students and faculty compare the preview, correct the extracted fields, and retain a private, unverified draft.</p>
            <div class="action-row"><a class="text-link" href="#walkthrough" data-tour-shortcut="student-study-load-ocr">Preview study-load OCR <span>→</span></a><a class="text-link" href="#walkthrough" data-tour-shortcut="faculty-teaching-load-ocr">Preview teaching-load OCR <span>→</span></a></div>
            <div class="landing-ocr-specs"><strong>Supported now</strong><br>Printed English · PDF, JPG, PNG, WebP · up to 8 MB<br>PDFs: 1-20 pages, read one selected page at a time<br>Images: up to 24 megapixels · drafts: up to 40 subjects</div>
        </div>
        <ol class="landing-ocr-steps">
            <li><span>01</span><div><h3>Choose a file and read</h3><p>Open <strong>Study-load OCR</strong> in the Student workspace or <strong>Teaching-load OCR</strong> in the Faculty workspace. Choose an image and press <strong>Read image</strong>, or choose a PDF, select its page and press <strong>Read page</strong>. <strong>Try the sample</strong> reads a fictional image automatically. Standard is the default reader; optional TrOCR uses a locally installed model.</p></div></li>
            <li><span>02</span><div><h3>Check the result against the original</h3><p>Compare identity, term and every class row with the document. Check EDP and subject codes, units, days, times and rooms; faculty should also check each class section. Open the original image or extracted text to resolve missing or uncertain fields.</p></div></li>
            <li><span>03</span><div><h3>Correct, confirm, and save</h3><p>Edit a field or subject, confirm that you reviewed it, and choose <strong>Save reviewed draft</strong>. Reopen the page to check the saved details, or choose <strong>Download draft</strong> to export them. Editing again requires another review confirmation.</p></div></li>
            <li><span>04</span><div><h3>Verify academic records</h3><p>Students can supply their downloaded review draft and original study load to an administrator. The administrator loads the draft, matches the corrected details to academic records and confirms the institutional source before saving verified enrollment. Teaching assignments use their own reviewed import.</p></div></li>
        </ol>
    </section>

    <section class="landing-section landing-questions" aria-labelledby="questions-title">
        <div class="landing-section-heading"><span class="eyebrow">BEFORE YOU START</span><h2 id="questions-title">Know what each result means.</h2><p>Understand document review, privacy, academic verification and the responsibilities behind each workflow.</p></div>
        <div class="landing-question-list">
            <details id="account-access"><summary>How do students and staff get an account?</summary><p>Students can create an account through Student sign in. Faculty, Dean and Guidance / SAO accounts are created by an administrator. Administrator access requires an existing institutionally authorized account; contact the system owner for access. Each account's assigned role determines its workspace, and required email verification applies to students and staff.</p></details>
            <details><summary>Does an OCR draft verify enrollment or teaching assignments?</summary><p>No. The draft is a personal review copy. It does not change a verified study load, profile, enrollment, faculty assignment, class schedule, consultation availability or record permissions. Faculty routing continues to use verified EDP codes and academic-term assignments. The sample documents are fictional; official institutional formats still require evaluation.</p></details>
            <details><summary>What is saved when I read a document?</summary><p>PDFs are opened and rendered in your browser; the original file is not uploaded. Standard reads the image or selected PDF page in the browser and sends extracted text to CONSULTA.AI. TrOCR sends only the prepared image to the application server for local recognition without an external inference service; its temporary image is removed after processing. Saving keeps one private, unverified draft for the account's document type: a student study load or faculty teaching load. A later save replaces that draft. Reviewed fields and extracted text return when you reopen the page, but the document preview does not.</p></details>
            <details><summary>How are PDF pages handled?</summary><p>Choose an unlocked PDF of up to 8 MB with 1-20 pages, select the required page, and read its preview. Scanned pages and pages with printed text both pass through image recognition. Each reading produces one review; pages are not combined automatically. Review and save or download any details you need before replacing them with another page.</p></details>
            <details><summary>Which reader can I use?</summary><p>Standard uses Tesseract and is selected by default. It rereads uncertain text regions and uses agreement between stronger readings to improve the result. TrOCR is an optional printed-text reader available when its local model is installed. Both readers can misread names, numbers or subject codes, so compare every field with the document before saving. Handwriting is not supported. Verified academic import requires a separate administrator review.</p></details>
            <details><summary>How are routing and scheduling decisions made?</summary><p>Academic routing uses verified subject and faculty assignments. Initial category and priority suggestions use classification rules. Assigned faculty can also run local mDeBERTa category analysis on pending academic requests. XLM-RoBERTa sentiment analysis applies to Student-authored concerns; Faculty-authored concerns omit sentiment and its priority contribution. Uncertain results require manual selection; usable suggestions fill a review form and are saved only after faculty review. Priority scores are provisional review aids, and sentiment does not diagnose a condition or establish an emergency. Analysis does not change routing. Scheduling considers consultation availability, every class meeting block, existing appointments and meeting mode before offering a slot.</p></details>
            <details><summary>Who verifies academic records?</summary><p>An administrator maintains academic terms, subjects, EDP offerings with multiple meeting days and times, instructor assignments, and enrollment. Study-load and teaching-load imports match reviewed document details against those records before saving. Verification requires a source reference and an explicit confirmation against institutional records. Verified enrollment updates the student's academic profile; the dashboard and Profile show current approved details. Removing a class preserves its historical enrollment record. Student and faculty personal OCR drafts remain separate and unverified.</p></details>
            <details><summary>How do I keep track of updates?</summary><p>Every role has a personal notification inbox with an unread count. Open an available record from a notice, filter unread items, or mark notices as read. Delivery and read times show the notice’s history, while record access follows your assigned responsibilities.</p></details>
            <details><summary>Which time zone do schedules use?</summary><p>Appointment schedules, class times, availability, and new reminders use Philippine time (UTC+8). Historical schedule changes retain their original time-zone label.</p></details>
            <details><summary>Can a case have more than one meeting?</summary><p>Yes. After a meeting finishes, the assigned faculty member can choose an earliest available time or select a specific date for a follow-up in the same open case. Each proposal requires a reason and a fresh conflict check; the student confirms every new meeting. Earlier schedules, attendance and activity remain in the case history. Rescheduling changes the current meeting; it does not create a new meeting.</p></details>
            <details><summary>What do the reports include?</summary><p>Faculty, Dean, Guidance / SAO, and Administrator accounts can select a Philippine date range and download an Excel workbook of totals, status, priority, and daily activity. Cases are selected by opening date and referrals by referral date. Status counts show the selected cases’ current status. Staff see only their permitted case scope; administrators see system totals. Excel sheets exclude student names, individual case records, and private notes. These are recorded-activity reports, not AI-generated forecasts or an approved institutional compliance form.</p></details>
            <details><summary>How do action plans work?</summary><p>Authorized case staff prepare a private draft with task deadlines, then publish it to the student. Students acknowledge the plan; staff record completed or cancelled tasks and keep their results private. Published tasks produce due-day and overdue reminders for the student and current case owner. Outstanding plans must be finished or cancelled before case closure, and cancelling an appointment keeps a case open when a plan remains unfinished. Plans are written by staff; AI-generated recommendations remain planned.</p></details>
            <details><summary>How do office decisions and follow-up work?</summary><p>The Dean drafts a decision with its reason. Guidance / SAO records an intervention and, when needed, a follow-up date and outcome. Staff choose separate messages to share with the student and referring staff; office notes remain private. Due and overdue follow-up reminders reach only the responsible authorized office account. Published history is retained, and outstanding work must be finished or cancelled before closing the case or linked referral. A follow-up date does not book another appointment. Official institutional forms still await evaluation.</p></details>
            <details><summary>Who receives a general or office request?</summary><p>Administrators designate intake recipients and can assign a current-term adviser to an individual student. General advising requests use that student's assignment when applicable; subject requests use verified instructor assignments, and office concerns follow the appropriate office route. An ambiguous or unavailable assignment requires administration to resolve it before submission. Existing cases keep their recorded owner.</p></details>
            <details><summary>Can I recover my account?</summary><p>When email delivery is configured, Forgot password sends an expiring link for resetting an active account. Email verification uses a signed link or an eight-digit code and can be required by the institution. Codes expire after ten minutes and have resend and attempt limits. Password changes invalidate sessions carrying the previous password. If sending is unavailable, the access pages show the current status; a previously delivered, unexpired code can still be used.</p></details>
            <details><summary>Can a recorded consultation be transcribed?</summary><p>The current Faculty case owner can preview an English transcript from a supported WAV recording of a completed meeting they conducted. Permission from everyone recorded is required. The transcript can be corrected, reviewed and appended to a note before a separate documentation save. Audio is temporary. Live recording and speaker identification are not provided.</p></details>
            <details><summary>Who controls scheduling settings?</summary><p>Administrators set the scheduling horizon, allowed weekdays, default duration for new availability and appointment reminder timing. Saved availability and existing bookings retain their recorded values. New proposals still check class and appointment conflicts and require student confirmation.</p></details>
            <details><summary>Which capabilities remain in development?</summary><p>AI-generated summaries and intervention recommendations, semantic case retrieval, learned trend grouping, live transcription and speaker identification remain unavailable. Document recognition, local concern-analysis previews and recorded English transcription require human review. Official forms and representative language evaluation remain pending.</p></details>
        </div>
    </section>

    <section class="landing-security" id="security">
        <div class="security-mark">✓</div>
        <div><span class="eyebrow">A WORKSPACE FOR EACH ROLE</span><h2>Sign in to the tools for your responsibilities.</h2><p>Your assigned role controls the available workspace and actions. This public walkthrough uses fictional records; your consultation work takes place after sign-in.</p></div>
        <a class="btn btn-outline-charcoal" href="{{ route('staff.login') }}">Staff sign in</a>
    </section>

    <section class="landing-cta">
        <span class="eyebrow">READY WHEN YOU ARE</span>
        <h2>Start with a better consultation workflow.</h2>
        <p>Students can sign in or register. Faculty, Dean, Guidance / SAO and Admin use Staff sign in.</p>
        <div class="action-row justify-content-center"><a class="btn btn-charcoal btn-lg" href="{{ route('student.login') }}">Student sign in</a><a class="btn btn-outline-charcoal btn-lg" href="{{ route('staff.login') }}">Staff sign in</a><a class="btn btn-outline-charcoal btn-lg" href="{{ route('register') }}">Create student account</a></div>
    </section>
    <footer class="landing-footer"><span>CONSULTA.AI · Consultation, Advising & Case Management</span><a href="#walkthrough">Explore the workspace ↑</a></footer>
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/landing-tour.js') }}" defer></script>
@endpush
