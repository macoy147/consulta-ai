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
                <a class="btn btn-charcoal btn-lg" href="{{ route('login') }}">Sign in to your workspace</a>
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
                <p>Students describe their concern once, with the academic details needed for accurate routing and faculty review.</p>
                <a href="{{ route('register') }}">Start a request <span>→</span></a>
            </article>
            <article class="landing-feature-card feature-card-accent">
                <span class="feature-number">02</span>
                <h3>Conflict-aware smart scheduling</h3>
                <p>Availability windows, class schedules, existing appointments, and preferred meeting modes are considered together.</p>
                <a href="{{ route('login') }}">View the workspace <span>→</span></a>
            </article>
            <article class="landing-feature-card">
                <span class="feature-number">03</span>
                <h3>Visible progress and records</h3>
                <p>Students and authorized staff can follow request status, appointment decisions, notes, and consultation history.</p>
                <a href="#workflow">See how it works <span>→</span></a>
            </article>
            <article class="landing-feature-card">
                <span class="feature-number">04</span>
                <h3>Study-load image reading</h3>
                <p>Extract student details and subjects from a printed study-load image, correct the result, and keep a reviewed draft.</p>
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
            <div class="process-item"><span>01</span><div><strong>Student submits</strong><p>A concern and preferred meeting details enter the consultation queue.</p></div></div>
            <div class="process-item"><span>02</span><div><strong>Faculty reviews</strong><p>Verified academic context supports the assigned faculty member’s review.</p></div></div>
            <div class="process-item"><span>03</span><div><strong>Schedule together</strong><p>A conflict-free slot is proposed, accepted, or sent back for rescheduling.</p></div></div>
            <div class="process-item"><span>04</span><div><strong>Confirm and follow through</strong><p>The student confirms the appointment. Staff record the consultation, update the case, and arrange a referral or follow-up when needed.</p></div></div>
        </div>
    </section>

    @include('partials.page-tour')

    <section class="landing-section landing-ocr" id="ocr-guide" aria-labelledby="ocr-guide-title">
        <div class="landing-section-heading">
            <span class="eyebrow">YOUR FIRST OCR CHECK</span>
            <h2 id="ocr-guide-title">Read. Review. Keep the details.</h2>
            <p>OCR converts text in an image into editable information. Start with our fictional study load, then compare the result with a clear image of your own document.</p>
            <a class="text-link" href="#walkthrough" data-tour-shortcut="student-study-load-ocr">Preview the OCR page <span>→</span></a>
            <div class="landing-ocr-specs"><strong>Supported now</strong><br>Printed English · JPG, PNG, WebP<br>Up to 8 MB and 24 megapixels · up to 40 subjects<br>For a PDF, use a clear screenshot of the page.</div>
        </div>
        <ol class="landing-ocr-steps">
            <li><span>01</span><div><h3>Choose and read an image</h3><p>Sign in as a student and select <strong>Study-load OCR → Try the sample</strong>; the sample reads automatically. For your own document, choose an image and press <strong>Read image</strong>. Use a straight, well-lit image with all text visible.</p></div></li>
            <li><span>02</span><div><h3>Check the result against the original</h3><p>The sample should show <strong>Alex Sample</strong>, student ID <strong>20000001</strong>, program <strong>BSIT</strong>, and three subjects: <strong>IT311, IT312, GE107</strong>. Check every EDP code, unit count, day, time, and room. Open the original image or extracted text when a field needs correction.</p></div></li>
            <li><span>03</span><div><h3>Correct, confirm, and save</h3><p>Edit a field or subject, confirm that you reviewed it, and choose <strong>Save reviewed draft</strong>. Reopen the page to check the saved details, or choose <strong>Download draft</strong> to export them. Editing again requires another review confirmation.</p></div></li>
            <li><span>04</span><div><h3>Try a less readable image</h3><p>Check a blurry photo, a cropped page, or an image without text. Look for missing fields and warnings, and compare any result with the original. A successful scan alone does not prove that every detail is correct.</p></div></li>
        </ol>
    </section>

    <section class="landing-section landing-questions" aria-labelledby="questions-title">
        <div class="landing-section-heading"><span class="eyebrow">BEFORE YOU START</span><h2 id="questions-title">Know what each result means.</h2><p>The overview explains the system here, so each working page can stay focused on the task at hand.</p></div>
        <div class="landing-question-list">
            <details><summary>Does an OCR draft verify my enrollment?</summary><p>No. The draft is a personal review copy. It does not change your verified study load, profile, enrollment, faculty assignment, or consultation routing. Faculty routing continues to use verified EDP codes and academic-term assignments. The example document is fictional while an official school format is unavailable.</p></details>
            <details><summary>What is saved when I read a study load?</summary><p>Standard reads the image in your browser and sends extracted text to CONSULTA.AI. TrOCR sends a prepared image to the application server for local recognition; the temporary image is removed after processing. Saving keeps one private, unverified draft per student account; a later save replaces it. Reviewed fields and original extracted text return when you reopen the page, but the image preview does not.</p></details>
            <details><summary>Which image reader can I use?</summary><p>Standard uses Tesseract and is selected by default. TrOCR is an optional printed-text reader available when its local model is installed. Each reader can misread names, numbers or subject codes, so compare every field with the image before saving. Handwriting, direct PDF reading, multi-page documents and importing a draft as an official record are not yet supported.</p></details>
            <details><summary>How are routing and scheduling decisions made?</summary><p>Academic routing uses verified subject and faculty assignments. The system suggests a concern category and priority using the current classification rules; faculty can review and adjust the assessment. Scheduling considers consultation availability, class times, existing appointments, and the meeting mode before offering a slot.</p></details>
            <details><summary>Who verifies academic records?</summary><p>An administrator maintains academic terms, subjects, EDP offerings, instructor assignments, and enrollment. Verification requires a source reference and an explicit confirmation against institutional records. Removing a class preserves its historical enrollment record. Student OCR drafts remain separate and unverified.</p></details>
            <details><summary>How do I keep track of updates?</summary><p>Every role has a personal notification inbox with an unread count. Open an available record from a notice, filter unread items, or mark notices as read. Delivery and read times show the notice’s history, while record access follows your assigned responsibilities.</p></details>
            <details><summary>Which time zone do schedules use?</summary><p>Appointment schedules, class times, availability, and new reminders use Philippine time (UTC+8). Historical schedule changes retain their original time-zone label.</p></details>
            <details><summary>What do the reports include?</summary><p>Faculty, Dean, Guidance / SAO, and Administrator accounts can select a Philippine date range and download an Excel workbook of totals, status, priority, and daily activity. Cases are selected by opening date and referrals by referral date. Status counts show the selected cases’ current status. Staff see only their permitted case scope; administrators see system totals. Excel sheets exclude student names, individual case records, and private notes. These are recorded-activity reports, not AI-generated forecasts or an approved institutional compliance form.</p></details>
            <details><summary>How do action plans work?</summary><p>Authorized case staff prepare a private draft with task deadlines, then publish it to the student. Students acknowledge that they have read the plan; staff record completed or cancelled tasks and keep their results private. Published instructions stay in the case history. Outstanding plans must be finished or cancelled before case closure, and cancelling an appointment keeps a case open when it still has an outstanding plan. These plans are written by staff. AI-generated recommendations and automatic task-deadline reminders remain planned.</p></details>
            <details><summary>How do office decisions and follow-up work?</summary><p>The Dean drafts a decision with its reason. Guidance / SAO records an intervention and, when needed, a follow-up date and outcome. Office notes stay private. Staff choose separate messages to share with the student and referring staff before publishing. Published content is preserved; an incorrect record can be cancelled with a private reason. Outstanding office work must be completed or cancelled before closing its case or linked referral. These are human-authored records using fictional samples while official forms are unavailable. A follow-up date does not book another appointment or send an automatic deadline reminder.</p></details>
            <details><summary>Which modules are still coming soon?</summary><p>Administrator scheduling settings are planned and labeled <strong>Coming soon</strong>. Advanced AI classification, summarization, and model-based recommendations are also planned; the current OCR reader is available to try.</p></details>
        </div>
    </section>

    <section class="landing-security" id="security">
        <div class="security-mark">✓</div>
        <div><span class="eyebrow">A WORKSPACE FOR EACH ROLE</span><h2>Sign in to the tools for your responsibilities.</h2><p>Your assigned role controls the available workspace and actions. This public walkthrough uses fictional records; your consultation work takes place after sign-in.</p></div>
        <a class="btn btn-outline-charcoal" href="{{ route('login') }}">Sign in securely</a>
    </section>

    <section class="landing-cta">
        <span class="eyebrow">READY WHEN YOU ARE</span>
        <h2>Start with a better consultation workflow.</h2>
        <p>Sign in to your workspace, or create a student account to begin with your first request.</p>
        <div class="action-row justify-content-center"><a class="btn btn-charcoal btn-lg" href="{{ route('login') }}">Open the workspace</a><a class="btn btn-outline-charcoal btn-lg" href="{{ route('register') }}">Register as a student</a></div>
    </section>
    <footer class="landing-footer"><span>CONSULTA.AI · Consultation, Advising & Case Management</span><a href="#walkthrough">Explore the workspace ↑</a></footer>
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/landing-tour.js') }}" defer></script>
@endpush
