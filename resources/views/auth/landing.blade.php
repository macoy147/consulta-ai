@extends('layouts.public')
@section('title', 'CONSULTA.AI - Consultation and Smart Scheduling')
@push('styles')
<link href="{{ asset('css/landing-tour.css') }}" rel="stylesheet">
@endpush

@section('content')
<div class="landing-page">
    <section class="landing-hero">
        <div class="landing-hero-copy">
            <span class="landing-hero-eyebrow">Student–Faculty Consultation Platform</span>
            <h1>A clearer path to <span>student consultation.</span></h1>
            <p>Connect students, faculty, the Dean, and Guidance / SAO through verified consultation requests, conflict-aware scheduling, and human-reviewed case records.</p>
            <div class="action-row">
                @guest
                    <a class="btn btn-charcoal btn-lg btn-arrow px-4" href="{{ route('register') }}">
                        <span>Get started</span>
                        @include('partials.icon', ['name' => 'arrow-right'])
                    </a>
                @else
                    <a class="btn btn-charcoal btn-lg btn-arrow px-4" href="{{ route('dashboard.redirect') }}">
                        <span>Open dashboard</span>
                        @include('partials.icon', ['name' => 'arrow-right'])
                    </a>
                @endguest
                <a class="btn btn-outline-charcoal btn-lg" href="#how-it-works">See how it works</a>
            </div>
            @guest
                <p class="landing-hero-sublink">Already have an account? <a href="{{ route('login') }}">Sign in</a></p>
            @endguest
        </div>

        <div class="hero-preview-shell" role="region" aria-label="Illustrative consultation workflow sample">
            <div class="auth-preview-head">
                <div>
                    <span class="code-mono auth-preview-ref">SAMPLE · CR-260918-0001 · IT311</span>
                    <strong>Subject Consultation — Systems Analysis</strong>
                </div>
                <span class="auth-preview-status">Submitted</span>
            </div>
            <div class="auth-preview-steps">
                <div class="auth-preview-row auth-drop-1">
                    <span class="auth-preview-dot is-sage"></span>
                    <div>
                        <strong>Verified study-load routing</strong>
                        <small>Matched via EDP-311-A to assigned instructor</small>
                    </div>
                    <span class="auth-preview-tag">Verified</span>
                </div>
                <div class="auth-preview-row auth-drop-2">
                    <span class="auth-preview-dot is-amber"></span>
                    <div>
                        <strong>Provisional triage suggestion</strong>
                        <small>Subject Consultation · Moderate (needs approval)</small>
                    </div>
                    <span class="auth-preview-tag is-amber">Pending review</span>
                </div>
                <div class="auth-preview-row auth-drop-3">
                    <span class="auth-preview-dot is-sage"></span>
                    <div>
                        <strong>Tue, 1:00 PM – 1:30 PM (PHT)</strong>
                        <small>Face-to-face · Checked against classes &amp; bookings</small>
                    </div>
                    <span class="auth-preview-tag">Conflict-free</span>
                </div>
            </div>
        </div>
    </section>

    <div class="landing-band-subtle" id="how-it-works">
        <section class="landing-section" aria-labelledby="how-it-works-title">
            <div class="landing-section-heading is-centered">
                <span class="eyebrow">HOW IT WORKS</span>
                <h2 id="how-it-works-title">From first concern to confirmed follow-up.</h2>
                <p>Four clear handoffs keep students, faculty, and support offices aligned without scattered messages.</p>
            </div>
            <div class="steps-grid-4">
                <article class="step-card">
                    <span class="step-card-num">01</span>
                    <h3>Submit concern</h3>
                    <p>Describe an academic, advising, or office concern and choose a preferred time or open instructor slot.</p>
                </article>
                <article class="step-card">
                    <span class="step-card-num">02</span>
                    <h3>Verify &amp; route</h3>
                    <p>Verified enrollment and teaching assignments direct each request to the right instructor or office.</p>
                </article>
                <article class="step-card">
                    <span class="step-card-num">03</span>
                    <h3>Schedule conflict-free</h3>
                    <p>Class schedules, open availability, and booked meetings are checked before a slot is proposed and confirmed.</p>
                </article>
                <article class="step-card">
                    <span class="step-card-num">04</span>
                    <h3>Review &amp; follow through</h3>
                    <p>Record outcomes, publish action plans, or arrange confidential referrals to the Dean or Guidance / SAO.</p>
                </article>
            </div>
        </section>
    </div>

    <section class="landing-section" id="capabilities" aria-labelledby="capabilities-title">
        <div class="engine-split">
            <div class="engine-split-copy">
                <span class="eyebrow">HUMAN-IN-THE-LOOP TRIAGE</span>
                <h2 id="capabilities-title">Assisted review. Humans make every decision.</h2>
                <p>CONSULTA.AI organizes academic context, flags scheduling conflicts, and prepares provisional concern suggestions—while faculty and office staff approve every classification, booking, and referral.</p>
                <ul class="engine-checks">
                    <li>
                        <span class="engine-check-icon">@include('partials.icon', ['name' => 'check'])</span>
                        <span>Conflict-aware slot checks across class blocks, availability, and existing appointments (UTC+8)</span>
                    </li>
                    <li>
                        <span class="engine-check-icon">@include('partials.icon', ['name' => 'check'])</span>
                        <span>Rule-based priority aids plus optional local mDeBERTa category and XLM-RoBERTa sentiment previews</span>
                    </li>
                    <li>
                        <span class="engine-check-icon">@include('partials.icon', ['name' => 'check'])</span>
                        <span>Study-load and teaching-load OCR drafts with side-by-side review before saving</span>
                    </li>
                    <li>
                        <span class="engine-check-icon">@include('partials.icon', ['name' => 'check'])</span>
                        <span>Private office notes kept separate from updates shared with students and referring staff</span>
                    </li>
                </ul>
                <div class="engine-pills" role="group" aria-label="Core assurances">
                    <span>Verified Routing</span>
                    <span>Zero Slot Overlap</span>
                    <span>Human-Approved Triage</span>
                    <span>Audit-Ready History</span>
                </div>
            </div>

            <div class="triage-proof-card" role="region" aria-label="Illustrative faculty intake review example">
                <div class="triage-proof-head">
                    <div>
                        <span class="code-mono text-muted">SAMPLE · CR-260918-0001</span>
                        <strong class="d-block">Faculty intake review</strong>
                    </div>
                    <span class="priority-badge priority-pending">Pending review</span>
                </div>
                <div class="triage-proof-body">
                    <div class="triage-proof-row">
                        <span>Verified subject / EDP</span>
                        <strong>IT311 · EDP-311-A</strong>
                    </div>
                    <div class="triage-proof-row">
                        <span>Suggested priority</span>
                        <strong>Moderate · Provisional rule aid</strong>
                    </div>
                    <div class="triage-proof-row">
                        <span>Scheduling gate</span>
                        <strong>Review required before proposing slot</strong>
                    </div>
                </div>
                <div class="triage-proof-foot">
                    <span>Suggestions never auto-book or finalize</span>
                    <strong>Human review &amp; confirmation</strong>
                </div>
            </div>
        </div>

        <div class="capabilities-grid-6">
            <article class="capability-card">
                <span class="capability-icon">@include('partials.icon', ['name' => 'routing'])</span>
                <h3>Verified Academic Routing</h3>
                <p>Matches subject requests to verified instructors, advising requests to assigned advisers, and office concerns to designated intake accounts.</p>
            </article>
            <article class="capability-card">
                <span class="capability-icon">@include('partials.icon', ['name' => 'calendar'])</span>
                <h3>Conflict-Aware Scheduling</h3>
                <p>Checks every class meeting block, faculty availability window, and existing appointment before proposing a slot for student confirmation.</p>
            </article>
            <article class="capability-card">
                <span class="capability-icon">@include('partials.icon', ['name' => 'ocr'])</span>
                <h3>Study &amp; Teaching Load OCR</h3>
                <p>Reads printed English images or single PDF pages (up to 8 MB) into private editable drafts—always verified separately by an administrator.</p>
            </article>
            <article class="capability-card">
                <span class="capability-icon">@include('partials.icon', ['name' => 'cases'])</span>
                <h3>Connected Case History</h3>
                <p>Tracks multi-meeting consultations, attendance, published action plans, and due-date reminders inside one continuous record.</p>
            </article>
            <article class="capability-card">
                <span class="capability-icon">@include('partials.icon', ['name' => 'referrals'])</span>
                <h3>Confidential Office Referrals</h3>
                <p>Supports Dean decisions and Guidance / SAO interventions with private office notes and separately shared updates.</p>
            </article>
            <article class="capability-card">
                <span class="capability-icon">@include('partials.icon', ['name' => 'reports'])</span>
                <h3>Scoped Activity Reports</h3>
                <p>Exports Philippine date-range Excel workbooks of recorded totals by role scope, excluding student names and private notes.</p>
            </article>
        </div>
    </section>

    <div class="landing-band-subtle" id="roles">
        <section class="landing-section" aria-labelledby="roles-title">
            <div class="landing-section-heading is-centered">
                <span class="eyebrow">ROLE-BASED ACCESS</span>
                <h2 id="roles-title">One workspace, five focused roles.</h2>
                <p>Your assigned account role loads the right tools and record boundaries automatically on sign-in.</p>
            </div>
            <div class="roles-grid-5">
                <article class="role-card">
                    <span class="role-card-icon">@include('partials.icon', ['name' => 'graduation'])</span>
                    <h3>Student</h3>
                    <p>Submit concerns, confirm bookings, acknowledge action plans, and draft study-load OCR.</p>
                </article>
                <article class="role-card">
                    <span class="role-card-icon">@include('partials.icon', ['name' => 'queue'])</span>
                    <h3>Faculty</h3>
                    <p>Review assigned concerns, propose conflict-free slots, log sessions, and initiate referrals.</p>
                </article>
                <article class="role-card">
                    <span class="role-card-icon">@include('partials.icon', ['name' => 'audit'])</span>
                    <h3>Dean</h3>
                    <p>Review escalated academic referrals, record formal office decisions, and share updates.</p>
                </article>
                <article class="role-card">
                    <span class="role-card-icon">@include('partials.icon', ['name' => 'shield'])</span>
                    <h3>Guidance / SAO</h3>
                    <p>Manage student-support referrals, interventions, follow-up dates, and private office notes.</p>
                </article>
                <article class="role-card">
                    <span class="role-card-icon">@include('partials.icon', ['name' => 'settings'])</span>
                    <h3>Administrator</h3>
                    <p>Verify enrollment, configure schedules, review audit logs, and provision staff accounts.</p>
                </article>
            </div>
        </section>
    </div>

    @include('partials.page-tour')

    <div class="landing-band-subtle" id="faq">
        <section class="landing-section" aria-labelledby="questions-title">
            <div class="landing-faq-grid">
                <div class="landing-section-heading">
                    <span class="eyebrow">ESSENTIAL DETAILS</span>
                    <h2 id="questions-title">Account access, privacy, and scope.</h2>
                    <p>Clear answers on who can register, how suggestions are reviewed, and which capabilities remain planned.</p>
                </div>
                <div class="landing-faq-list">
                    <details id="account-access" open>
                        <summary>How do students and staff get an account?</summary>
                        <p>Students can sign in with Google or register a student account from Get started or Sign in. Faculty, Dean and Guidance / SAO accounts are created by an administrator. Administrator access requires an existing institutionally authorized account; contact the system owner for access. Each account's assigned role determines its workspace automatically upon sign-in.</p>
                    </details>
                    <details>
                        <summary>How are routing, triage suggestions, and scheduling decided?</summary>
                        <p>Academic routing uses verified subject and faculty assignments. Initial category and priority suggestions use classification rules, and assigned faculty can run optional local mDeBERTa category and XLM-RoBERTa sentiment aids on pending student concerns. All suggestions are provisional and saved only after human review; they never auto-route or diagnose a condition. Scheduling checks availability, class blocks, and existing bookings in Philippine time (UTC+8).</p>
                    </details>
                    <details>
                        <summary>Does an OCR draft verify enrollment or teaching assignments?</summary>
                        <p>No. Standard browser Tesseract (and optional local TrOCR) reads printed English images or a single selected PDF page (up to 8 MB, 1–20 pages) into one private, unverified draft. Administrators separately match reviewed drafts against institutional records to save verified enrollment or teaching assignments.</p>
                    </details>
                    <details>
                        <summary>How are confidential notes, referrals, and reports handled?</summary>
                        <p>The Dean records office decisions and Guidance / SAO records interventions and follow-up dates with private office notes kept separate from messages shared with students or referring faculty. Role-scoped Excel reports export aggregate counts by Philippine date range without student names, case transcripts, or private notes.</p>
                    </details>
                    <details>
                        <summary>Which capabilities remain in development?</summary>
                        <p>AI-generated case summaries and intervention recommendations, semantic case retrieval, learned trend grouping, live transcription, and speaker identification remain unavailable. OCR drafts, local concern-analysis previews, and recorded WAV English transcription always require human review; official institutional forms still await evaluation.</p>
                    </details>
                </div>
            </div>
        </section>
    </div>

    <section class="landing-cta-band" aria-labelledby="landing-cta-title">
        <div class="landing-cta-card">
            <span class="eyebrow">READY TO BEGIN</span>
            <h2 id="landing-cta-title">Start with a calmer consultation workflow.</h2>
            <p>Students get started in under a minute with Google or email. Provisioned faculty and office staff sign in straight to their role workspace.</p>
            <div class="action-row justify-content-center">
                @guest
                    <a class="btn btn-sanctuary-light btn-arrow" href="{{ route('register') }}">
                        <span>Get started</span>
                        @include('partials.icon', ['name' => 'arrow-right'])
                    </a>
                @else
                    <a class="btn btn-sanctuary-light btn-arrow" href="{{ route('dashboard.redirect') }}">
                        <span>Open dashboard</span>
                        @include('partials.icon', ['name' => 'arrow-right'])
                    </a>
                @endguest
            </div>
            @guest
                <p class="landing-cta-sublink">Already have an account? <a href="{{ route('login') }}">Sign in</a></p>
            @endguest
        </div>
    </section>

    <footer class="site-footer">
        <div class="site-footer-inner">
            <div class="site-footer-brand">
                <img src="{{ asset('images/consulta-logo.jpg') }}" class="site-footer-logo" alt="CONSULTA logo">
                <span><strong>CONSULTA.AI</strong> · Academic Consultation, Advising &amp; Case Management</span>
            </div>
            <nav class="site-footer-links" aria-label="Footer navigation">
                <a href="#how-it-works">How it works</a>
                <a href="#capabilities">Capabilities</a>
                <a href="#roles">Roles</a>
                <a href="#walkthrough">Walkthrough</a>
                <a href="#account-access">Account access</a>
                @guest
                    <a href="{{ route('login') }}">Sign in</a>
                    <a href="{{ route('register') }}">Get started</a>
                @else
                    <a href="{{ route('dashboard.redirect') }}">Dashboard</a>
                @endguest
            </nav>
            <div class="site-footer-copy">© {{ now()->year }} CONSULTA.AI · University of Cebu Lapu-Lapu and Mandaue Context · Public walkthrough uses fictional demonstration records.</div>
        </div>
    </footer>
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/landing-tour.js') }}" defer></script>
@endpush
