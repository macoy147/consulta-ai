@extends('layouts.public')
@section('title', 'CONSULTA.AI - Consultation and Smart Scheduling')
@push('styles')
<link href="{{ asset('css/landing-tour.css') }}" rel="stylesheet">
<script>
if (!window.matchMedia || !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    document.documentElement.classList.add('has-motion');
}
</script>
@endpush

@section('content')
<div class="landing-page" id="top">
    <div class="landing-hero-band">
        <section class="landing-hero">
        <div class="landing-hero-copy">
            <span class="landing-hero-eyebrow hero-enter hero-enter-1">University of Cebu Lapu-Lapu &amp; Mandaue · Consultation &amp; Advising</span>
            <h1 class="hero-enter hero-enter-2">A clearer path to <span>student consultation.</span></h1>
            <p class="hero-enter hero-enter-3">CONSULTA.AI connects students, faculty, the Dean, and Guidance / SAO in one calm workspace for verified requests, conflict-checked scheduling, and human-reviewed case records.</p>
            <div class="action-row hero-enter hero-enter-4">
                @guest
                    <a class="btn btn-charcoal btn-lg btn-arrow" href="{{ route('register') }}">
                        <span>Get started</span>
                        @include('partials.icon', ['name' => 'arrow-right'])
                    </a>
                @else
                    <a class="btn btn-charcoal btn-lg btn-arrow" href="{{ route('dashboard.redirect') }}">
                        <span>Open dashboard</span>
                        @include('partials.icon', ['name' => 'arrow-right'])
                    </a>
                @endguest
                <a class="btn btn-outline-charcoal btn-lg" href="#how-it-works">See how it works</a>
            </div>
            @guest
                <p class="landing-hero-sublink hero-enter hero-enter-4">Already have an account? <a href="{{ route('login') }}">Sign in</a></p>
            @endguest
            <ul class="hero-assurances hero-enter hero-enter-5" aria-label="Platform highlights">
                <li>@include('partials.icon', ['name' => 'shield'])<span>5 role-scoped workspaces</span></li>
                <li>@include('partials.icon', ['name' => 'calendar'])<span>UTC+8 conflict-checked slots</span></li>
                <li>@include('partials.icon', ['name' => 'check'])<span>Human-approved intake &amp; referrals</span></li>
            </ul>
        </div>

        <div class="hero-preview-wrap hero-enter hero-enter-3" data-hero-parallax>
            <div class="hero-preview-shell" role="region" aria-label="Illustrative consultation workflow sample">
                <div class="auth-preview-head">
                    <div>
                        <span class="code-mono auth-preview-ref">SAMPLE · CR-260918-0001 · IT311</span>
                        <strong>Subject Consultation — Systems Analysis</strong>
                    </div>
                    <span class="auth-preview-status">Submitted</span>
                </div>
                <div class="hero-timeline">
                    <div class="hero-stage auth-drop-1">
                        <div class="hero-stage-rail" aria-hidden="true">
                            <span class="auth-preview-dot is-sage"></span>
                        </div>
                        <div class="hero-stage-card">
                            <div>
                                <strong>Verified study-load routing</strong>
                                <small>Matched via EDP-311-A to assigned instructor</small>
                            </div>
                            <span class="auth-preview-tag">Verified</span>
                        </div>
                    </div>
                    <div class="hero-stage auth-drop-2">
                        <div class="hero-stage-rail" aria-hidden="true">
                            <span class="auth-preview-dot is-amber"></span>
                        </div>
                        <div class="hero-stage-card">
                            <div>
                                <strong>Human-in-the-loop triage review</strong>
                                <small>Subject Consultation · Moderate (needs approval)</small>
                            </div>
                            <span class="auth-preview-tag is-amber">Pending review</span>
                        </div>
                    </div>
                    <div class="hero-stage auth-drop-3">
                        <div class="hero-stage-rail" aria-hidden="true">
                            <span class="auth-preview-dot is-sage"></span>
                        </div>
                        <div class="hero-stage-card">
                            <div>
                                <strong>Tue, 1:00 PM – 1:30 PM (PHT)</strong>
                                <small>Face-to-face · Checked against classes &amp; bookings</small>
                            </div>
                            <span class="auth-preview-tag">Conflict-free</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
        <div class="hero-fold-cue hero-enter hero-enter-5">
            <a href="#how-it-works" class="hero-scroll-cue">
                <span>How CONSULTA.AI works</span>
                @include('partials.icon', ['name' => 'chevron-down'])
            </a>
        </div>
    </div>

    <div class="landing-band-subtle" id="how-it-works">
        <section class="landing-section" aria-labelledby="how-it-works-title">
            <div class="landing-section-heading is-centered" data-reveal="fade-up">
                <span class="eyebrow">HOW IT WORKS</span>
                <h2 id="how-it-works-title">From first concern to confirmed follow-up.</h2>
                <p>Four structured handoffs keep students, faculty, and support offices aligned without scattered messages.</p>
            </div>
            <div class="steps-grid-wrap" data-steps-track>
                <div class="steps-progress-track" aria-hidden="true">
                    <div class="steps-progress-fill"></div>
                </div>
                <div class="steps-grid-4" data-reveal-group>
                    <article class="step-card" data-reveal="fade-up">
                        <div class="step-card-top">
                            <span class="step-card-num">01</span>
                            <span class="step-actor-badge">Student</span>
                        </div>
                        <h3>Submit concern</h3>
                        <p>Describe an academic, advising, or office concern and choose a preferred time or open instructor slot.</p>
                    </article>
                    <article class="step-card" data-reveal="fade-up">
                        <div class="step-card-top">
                            <span class="step-card-num">02</span>
                            <span class="step-actor-badge">Verified Load</span>
                        </div>
                        <h3>Verify &amp; route</h3>
                        <p>Verified enrollment and teaching assignments direct each request to the right instructor or designated office.</p>
                    </article>
                    <article class="step-card" data-reveal="fade-up">
                        <div class="step-card-top">
                            <span class="step-card-num">03</span>
                            <span class="step-actor-badge">Faculty &amp; Student</span>
                        </div>
                        <h3>Schedule conflict-free</h3>
                        <p>Class blocks, open availability, and booked meetings are checked before a slot is proposed and confirmed.</p>
                    </article>
                    <article class="step-card" data-reveal="fade-up">
                        <div class="step-card-top">
                            <span class="step-card-num">04</span>
                            <span class="step-actor-badge">Faculty &amp; Offices</span>
                        </div>
                        <h3>Document &amp; follow through</h3>
                        <p>Record outcomes, publish action plans, or arrange confidential referrals to the Dean or Guidance / SAO.</p>
                    </article>
                </div>
            </div>
        </section>
    </div>

    <section class="landing-section" id="capabilities" aria-labelledby="capabilities-title">
        <div class="engine-split">
            <div class="engine-split-copy" data-reveal="fade-right">
                <span class="eyebrow">HUMAN-IN-THE-LOOP GOVERNANCE</span>
                <h2 id="capabilities-title">Assisted review. Humans make every decision.</h2>
                <p>CONSULTA.AI organizes academic context, detects scheduling conflicts, and prepares provisional intake suggestions—while authorized faculty, the Dean, and Guidance / SAO approve every classification, schedule proposal, action plan, and referral.</p>
                <ul class="engine-checks">
                    <li>
                        <span class="engine-check-icon">@include('partials.icon', ['name' => 'check'])</span>
                        <span>Provisional category and priority suggestions assist intake triage without auto-routing or auto-booking</span>
                    </li>
                    <li>
                        <span class="engine-check-icon">@include('partials.icon', ['name' => 'check'])</span>
                        <span>Every review keeps the initial suggestion, reviewer decision, and reason recorded for audit clarity</span>
                    </li>
                    <li>
                        <span class="engine-check-icon">@include('partials.icon', ['name' => 'check'])</span>
                        <span>Private office notes remain strictly separate from messages shared with students and referring staff</span>
                    </li>
                </ul>
                <div class="engine-pills" role="group" aria-label="Core assurances">
                    <span>Verified Routing</span>
                    <span>Zero Slot Overlap</span>
                    <span>Human-Approved Triage</span>
                    <span>Audit-Ready History</span>
                </div>
            </div>

            <div class="triage-proof-card" role="region" aria-label="Illustrative faculty intake review example" data-reveal="fade-left">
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
                        <strong>Moderate · Provisional aid</strong>
                    </div>
                    <div class="triage-proof-row">
                        <span>Scheduling gate</span>
                        <strong>Review required before proposing slot</strong>
                    </div>
                </div>
                <div class="triage-proof-foot">
                    <span>Suggestions never finalize a case</span>
                    <strong>Human review &amp; confirmation</strong>
                </div>
            </div>
        </div>

        <div class="pillars-grid-4" data-reveal-group>
            <article class="pillar-card" data-reveal="fade-up">
                <span class="capability-icon">@include('partials.icon', ['name' => 'routing'])</span>
                <div>
                    <h3>Verified Academic Routing &amp; OCR Drafts</h3>
                    <p>Subject requests route to verified EDP instructors and advising concerns route to assigned advisers. Printed English study or teaching-load scans (image or single PDF page up to 8 MB) open as private editable drafts prior to administrator verification.</p>
                </div>
            </article>
            <article class="pillar-card" data-reveal="fade-up">
                <span class="capability-icon">@include('partials.icon', ['name' => 'calendar'])</span>
                <div>
                    <h3>Conflict-Aware Smart Scheduling</h3>
                    <p>Cross-checks student class meetings, faculty availability windows, and active appointments in Philippine time (UTC+8) before proposing a slot for student confirmation.</p>
                </div>
            </article>
            <article class="pillar-card" data-reveal="fade-up">
                <span class="capability-icon">@include('partials.icon', ['name' => 'cases'])</span>
                <div>
                    <h3>Connected Case History &amp; Action Plans</h3>
                    <p>Keeps numbered consultation meetings, clarifications, attendance records, published student tasks, and follow-up reminders inside one continuous longitudinal record.</p>
                </div>
            </article>
            <article class="pillar-card" data-reveal="fade-up">
                <span class="capability-icon">@include('partials.icon', ['name' => 'reports'])</span>
                <div>
                    <h3>Confidential Referrals &amp; Scoped Reports</h3>
                    <p>Supports minimum-necessary escalations to the Dean or Guidance / SAO with private office notes separated from shared updates, plus anonymized Philippine date-range Excel workbooks.</p>
                </div>
            </article>
        </div>
    </section>

    <div class="landing-band-subtle" id="roles">
        <section class="landing-section" aria-labelledby="roles-title">
            <div class="landing-section-heading is-centered" data-reveal="fade-up">
                <span class="eyebrow">ROLE-BASED ACCESS</span>
                <h2 id="roles-title">One workspace, five focused roles.</h2>
                <p>Each account role opens only the tools and records assigned to its responsibility. Select a role to preview its screens below.</p>
            </div>
            <div class="roles-grid-5" data-reveal-group>
                <article class="role-card" data-reveal="fade-up">
                    <span class="role-card-icon">@include('partials.icon', ['name' => 'graduation'])</span>
                    <h3>Student</h3>
                    <p>Submit concerns, confirm bookings, acknowledge action plans, and draft study-load OCR.</p>
                    <button type="button" class="role-card-jump" data-tour-role-jump="student">
                        <span>Preview workspace</span>
                        @include('partials.icon', ['name' => 'arrow-right'])
                    </button>
                </article>
                <article class="role-card" data-reveal="fade-up">
                    <span class="role-card-icon">@include('partials.icon', ['name' => 'queue'])</span>
                    <h3>Faculty</h3>
                    <p>Review assigned concerns, propose conflict-free slots, log sessions, and initiate referrals.</p>
                    <button type="button" class="role-card-jump" data-tour-role-jump="faculty">
                        <span>Preview workspace</span>
                        @include('partials.icon', ['name' => 'arrow-right'])
                    </button>
                </article>
                <article class="role-card" data-reveal="fade-up">
                    <span class="role-card-icon">@include('partials.icon', ['name' => 'audit'])</span>
                    <h3>Dean</h3>
                    <p>Review escalated academic referrals, record formal office decisions, and share updates.</p>
                    <button type="button" class="role-card-jump" data-tour-role-jump="dean">
                        <span>Preview workspace</span>
                        @include('partials.icon', ['name' => 'arrow-right'])
                    </button>
                </article>
                <article class="role-card" data-reveal="fade-up">
                    <span class="role-card-icon">@include('partials.icon', ['name' => 'shield'])</span>
                    <h3>Guidance / SAO</h3>
                    <p>Manage student-support referrals, interventions, follow-up dates, and private office notes.</p>
                    <button type="button" class="role-card-jump" data-tour-role-jump="guidance">
                        <span>Preview workspace</span>
                        @include('partials.icon', ['name' => 'arrow-right'])
                    </button>
                </article>
                <article class="role-card" data-reveal="fade-up">
                    <span class="role-card-icon">@include('partials.icon', ['name' => 'settings'])</span>
                    <h3>Administrator</h3>
                    <p>Verify enrollment, configure schedules, review audit logs, and provision staff accounts.</p>
                    <button type="button" class="role-card-jump" data-tour-role-jump="admin">
                        <span>Preview workspace</span>
                        @include('partials.icon', ['name' => 'arrow-right'])
                    </button>
                </article>
            </div>
        </section>
    </div>

    <div data-reveal="fade-up">
        @include('partials.page-tour')
    </div>

    <div class="landing-band-subtle" id="faq">
        <section class="landing-section" aria-labelledby="questions-title">
            <div class="landing-faq-grid">
                <div class="landing-section-heading" data-reveal="fade-right">
                    <span class="eyebrow">ESSENTIAL DETAILS</span>
                    <h2 id="questions-title">Account access, privacy, and workflow rules.</h2>
                    <p>Straightforward answers on provisioning, human-reviewed triage, OCR verification, and record confidentiality.</p>
                </div>
                <div class="landing-faq-list" data-reveal-group>
                    <details id="account-access" data-reveal="fade-up" open>
                        <summary>How do students and staff get an account?</summary>
                        <div class="faq-answer"><p>Students can sign in with Google or register a student account from Get started or Sign in. Faculty, Dean and Guidance / SAO accounts are created by an administrator. Administrator access requires an existing institutionally authorized account; contact the system owner for access. Each account's assigned role determines its workspace automatically upon sign-in.</p></div>
                    </details>
                    <details data-reveal="fade-up">
                        <summary>How are consultation routing, triage suggestions, and scheduling decided?</summary>
                        <div class="faq-answer"><p>Verified academic assignments govern routing for subject and advising requests. Provisional category and priority suggestions assist intake review and are saved only after staff confirmation—they never auto-book appointments or replace professional judgment. Scheduling checks availability, class blocks, and existing appointments in Philippine time (UTC+8).</p></div>
                    </details>
                    <details data-reveal="fade-up">
                        <summary>How do study-load and teaching-load OCR uploads work?</summary>
                        <div class="faq-answer"><p>Uploaded printed English images or a single selected PDF page (up to 8 MB, 1–20 pages) generate a private, editable draft for side-by-side review. Administrators separately match reviewed drafts against institutional records to save verified enrollment and teaching assignments.</p></div>
                    </details>
                    <details data-reveal="fade-up">
                        <summary>How is student confidentiality protected in referrals and reports?</summary>
                        <div class="faq-answer"><p>Dean decisions and Guidance / SAO interventions keep private office notes separate from updates shared with students or referring faculty. Role-scoped Excel workbooks export aggregate Philippine date-range totals without student names, case narratives, or private notes.</p></div>
                    </details>
                </div>
            </div>
        </section>
    </div>

    <section class="landing-cta-band" aria-labelledby="landing-cta-title">
        <div class="landing-cta-card" data-reveal="scale-up">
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
            <div class="site-footer-grid">
                <div class="site-footer-col site-footer-identity">
                    <div class="site-footer-brand">
                        <img src="{{ asset('images/consulta-logo.jpg') }}" class="site-footer-logo" alt="CONSULTA logo">
                        <div class="site-footer-brand-text">
                            <strong>CONSULTA.AI</strong>
                            <span>Student–Faculty Consultation, Advising &amp; Case Management</span>
                        </div>
                    </div>
                    <p class="site-footer-summary">
                        A centralized web platform built for the University of Cebu Lapu-Lapu and Mandaue to organize academic consultations, conflict-checked scheduling, advising records, and confidential office referrals.
                    </p>
                    <address class="site-footer-locale">
                        <strong>College of Computer Studies, UCLM</strong>
                        <span>A.C. Cortes Ave., Looc, Mandaue City, Cebu</span>
                    </address>
                </div>

                <nav class="site-footer-col" aria-labelledby="footer-explore-heading">
                    <h2 class="site-footer-heading" id="footer-explore-heading">Explore</h2>
                    <ul class="site-footer-list">
                        <li><a href="#how-it-works">How it works</a></li>
                        <li><a href="#capabilities">Capabilities</a></li>
                        <li><a href="#roles">Five roles</a></li>
                        <li><a href="#walkthrough">Workspace walkthrough</a></li>
                        <li><a href="#faq">Essential FAQ</a></li>
                        <li><a href="#account-access">Account provisioning</a></li>
                    </ul>
                </nav>

                <nav class="site-footer-col" aria-labelledby="footer-workspaces-heading">
                    <h2 class="site-footer-heading" id="footer-workspaces-heading">Workspaces</h2>
                    <ul class="site-footer-list">
                        <li>
                            <button type="button" class="site-footer-action" data-tour-role-jump="student">
                                <span>Student workspace</span>
                                @include('partials.icon', ['name' => 'arrow-right'])
                            </button>
                        </li>
                        <li>
                            <button type="button" class="site-footer-action" data-tour-role-jump="faculty">
                                <span>Faculty workspace</span>
                                @include('partials.icon', ['name' => 'arrow-right'])
                            </button>
                        </li>
                        <li>
                            <button type="button" class="site-footer-action" data-tour-role-jump="dean">
                                <span>Dean workspace</span>
                                @include('partials.icon', ['name' => 'arrow-right'])
                            </button>
                        </li>
                        <li>
                            <button type="button" class="site-footer-action" data-tour-role-jump="guidance">
                                <span>Guidance / SAO</span>
                                @include('partials.icon', ['name' => 'arrow-right'])
                            </button>
                        </li>
                        <li>
                            <button type="button" class="site-footer-action" data-tour-role-jump="admin">
                                <span>Administrator</span>
                                @include('partials.icon', ['name' => 'arrow-right'])
                            </button>
                        </li>
                    </ul>
                    <div class="site-footer-auth-links">
                        @guest
                            <a href="{{ route('login') }}">Sign in</a>
                            <a href="{{ route('register') }}">Get started</a>
                        @else
                            <a href="{{ route('dashboard.redirect') }}">Open dashboard</a>
                        @endguest
                    </div>
                </nav>

                <div class="site-footer-col site-footer-safeguards" aria-labelledby="footer-safeguards-heading">
                    <h2 class="site-footer-heading" id="footer-safeguards-heading">Safeguards and scope</h2>
                    <ul class="site-footer-safeguard-list">
                        <li>
                            <span class="site-footer-safeguard-icon">@include('partials.icon', ['name' => 'shield'])</span>
                            <div>
                                <strong>Human-in-the-loop review</strong>
                                <p>Authorized faculty and office staff confirm every triage suggestion, schedule, and referral.</p>
                            </div>
                        </li>
                        <li>
                            <span class="site-footer-safeguard-icon">@include('partials.icon', ['name' => 'verify'])</span>
                            <div>
                                <strong>Role-scoped confidentiality</strong>
                                <p>Private Dean and Guidance / SAO notes stay separated from shared updates and aggregate exports.</p>
                            </div>
                        </li>
                        <li>
                            <span class="site-footer-safeguard-icon">@include('partials.icon', ['name' => 'clock'])</span>
                            <div>
                                <strong>Decision-support boundary</strong>
                                <p>Supports UCLM advising and student wellness workflows (RA 11036 context); does not replace clinical counseling or formal disciplinary proceedings.</p>
                            </div>
                        </li>
                    </ul>
                </div>
            </div>

            <div class="site-footer-attribution">
                <p class="site-footer-credit">
                    <strong>BS in Information Technology Capstone</strong> — Developed by <strong>Team I/O REQuiem</strong>
                    (Earl Christian B. Uy, Justin Clyde C. Tago, Marv Gian T. Go, and Carl France L. Tano), College of Computer Studies, UCLM.
                </p>
                <a href="#top" class="site-footer-top-link">
                    <span>Back to top</span>
                    @include('partials.icon', ['name' => 'arrow-up'])
                </a>
            </div>

            <div class="site-footer-bottom">
                <p class="site-footer-copy">© {{ now()->year }} CONSULTA.AI, University of Cebu Lapu-Lapu and Mandaue.</p>
                <p class="site-footer-disclaimer">Public walkthrough uses fictional demonstration records.</p>
            </div>
        </div>
    </footer>
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/landing-tour.js') }}" defer></script>
<script src="{{ asset('js/landing-motion.js') }}" defer></script>
@endpush
