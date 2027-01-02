<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Sign in - CONSULTA.AI')</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/jpeg" href="{{ asset('images/consulta-logo.jpg') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/consulta-logo.jpg') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Gelasio:wght@500;600;700&family=Lato:wght@400;700&family=Spline+Sans+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link href="{{ asset('vendor/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('css/consulta.css') }}" rel="stylesheet">
    @stack('styles')
</head>
<body class="auth-split-body">
@php
    $readSection = static fn (string $name, string $default): string =>
        html_entity_decode(trim($__env->yieldContent($name)) ?: $default, ENT_QUOTES, 'UTF-8');
    $showcaseEyebrow = $readSection('showcase_eyebrow', 'CONSULTATION WORKSPACE');
    $showcaseTitle = $readSection('showcase_title', 'Every consultation,');
    $showcaseAccent = $readSection('showcase_accent', 'clearly guided.');
    $showcaseCopy = $readSection('showcase_copy', 'Sign in to review requests, confirm conflict-free slots, and keep every consultation record organized.');
@endphp
<div class="auth-split">
    <main class="auth-form-pane">
        <header class="auth-pane-top">
            <a class="auth-back-link" href="{{ route('landing') }}">
                @include('partials.icon', ['name' => 'arrow-left'])
                <span>Back to home</span>
            </a>
        </header>

        <div class="auth-form-wrap">
            <a class="auth-brand-lockup" href="{{ route('landing') }}">
                <img src="{{ asset('images/consulta-logo.jpg') }}" class="auth-brand-logo" alt="CONSULTA logo">
                <span>
                    <strong>CONSULTA.AI</strong>
                    <small>Academic Consultation &amp; Advising</small>
                </span>
            </a>

            @if(session('status'))
                <div class="alert alert-{{ session('status_type') === 'warning' ? 'warning' : 'success' }} app-alert mb-3" role="status">{{ session('status') }}</div>
            @endif
            @if($errors->any())
                <div class="alert alert-danger app-alert mb-3" role="alert">
                    <ul class="mb-0 ps-3">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif

            @yield('content')
        </div>
    </main>

    <aside class="auth-showcase-pane" aria-label="CONSULTA.AI workspace overview">
        <div class="auth-showcase-glow" aria-hidden="true"></div>
        <div class="auth-showcase-inner">
            <div class="auth-showcase-head">
                <span class="auth-showcase-eyebrow">{{ $showcaseEyebrow }}</span>
                <h2>{{ $showcaseTitle }} <span>{{ $showcaseAccent }}</span></h2>
                <p>{{ $showcaseCopy }}</p>
            </div>

            <div class="auth-preview-card" aria-hidden="true">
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

            <div class="auth-pillars">
                @hasSection('showcase_pillars')
                    @yield('showcase_pillars')
                @else
                    <div class="auth-pillar">
                        <span class="auth-pillar-icon">@include('partials.icon', ['name' => 'routing'])</span>
                        <strong>Verified routing</strong>
                        <small>Connects concerns to the right instructor or office.</small>
                    </div>
                    <div class="auth-pillar">
                        <span class="auth-pillar-icon">@include('partials.icon', ['name' => 'calendar'])</span>
                        <strong>Conflict-free slots</strong>
                        <small>Every proposal checks classes and booked meetings.</small>
                    </div>
                    <div class="auth-pillar">
                        <span class="auth-pillar-icon">@include('partials.icon', ['name' => 'shield'])</span>
                        <strong>Human-reviewed AI</strong>
                        <small>Staff validate every tag, priority, and referral.</small>
                    </div>
                @endif
            </div>

            <div class="auth-showcase-foot">
                <span>© 2026 CONSULTA.AI · University of Cebu Lapu-Lapu and Mandaue Context</span>
            </div>
        </div>
    </aside>
</div>

<script>
document.querySelectorAll('[data-password-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var input = document.getElementById(btn.getAttribute('data-password-toggle'));
        if (!input) return;
        var reveal = input.type === 'password';
        input.type = reveal ? 'text' : 'password';
        btn.setAttribute('aria-pressed', reveal ? 'true' : 'false');
        btn.setAttribute('aria-label', reveal ? 'Hide password' : 'Show password');
        var showIcon = btn.querySelector('[data-icon-show]');
        var hideIcon = btn.querySelector('[data-icon-hide]');
        if (showIcon && hideIcon) {
            showIcon.hidden = reveal;
            hideIcon.hidden = !reveal;
        }
    });
});
</script>
@stack('scripts')
</body>
</html>
