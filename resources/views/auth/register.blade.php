@extends('layouts.auth')
@section('title', 'Get started - CONSULTA.AI')
@section('showcase_eyebrow', 'FOR STUDENTS')
@section('showcase_title', 'Support that starts')
@section('showcase_accent', 'with one request.')
@section('showcase_copy', 'Create your student account to submit consultation requests, upload your study load for verification, and confirm conflict-free appointments.')

@section('showcase_pillars')
    <div class="auth-pillar">
        <span class="auth-pillar-icon">@include('partials.icon', ['name' => 'ocr'])</span>
        <strong>Verified study load</strong>
        <small>Read and review your classes so subject requests route accurately.</small>
    </div>
    <div class="auth-pillar">
        <span class="auth-pillar-icon">@include('partials.icon', ['name' => 'calendar'])</span>
        <strong>Open time slots</strong>
        <small>Choose preferred instructor windows checked against your classes.</small>
    </div>
    <div class="auth-pillar">
        <span class="auth-pillar-icon">@include('partials.icon', ['name' => 'cases'])</span>
        <strong>Visible case history</strong>
        <small>Track appointments, action plans, and updates in one place.</small>
    </div>
@endsection

@section('content')
<h1>Create your student account</h1>
<p class="auth-inline-switch">Already have an account? <a href="{{ route('login') }}">Sign in</a></p>

@if($googleConfigured ?? false)
    <a class="btn-google" href="{{ route('auth.google.redirect') }}">
        @include('partials.icon', ['name' => 'google'])
        <span>Continue with Google</span>
    </a>
    <div class="auth-divider" aria-hidden="true"><span>or register with email</span></div>
@endif

<form method="POST" action="{{ route('register.submit') }}" id="student-register-form">
    @csrf
    <div class="auth-step-head">
        <span class="auth-step-num">1</span>
        <span>About you</span>
    </div>

    <div class="mb-3">
        <label class="form-label" for="name">Full name</label>
        <div class="input-icon-wrap">
            <span class="input-prefix-icon">@include('partials.icon', ['name' => 'user'])</span>
            <input id="name" name="name" value="{{ old('name') }}" class="form-control" placeholder="Juan Dela Cruz" autocomplete="name" required autofocus>
        </div>
    </div>

    <div class="mb-3">
        <label class="form-label" for="school_id_number">Student ID number</label>
        <div class="input-icon-wrap">
            <span class="input-prefix-icon">@include('partials.icon', ['name' => 'id-card'])</span>
            <input id="school_id_number" name="school_id_number" value="{{ old('school_id_number') }}" class="form-control code-mono" placeholder="20260001" inputmode="numeric" pattern="[0-9]{8}" maxlength="8" required>
        </div>
        <div class="form-text">8 digits, as printed on your school ID.</div>
    </div>

    <div class="auth-step-head">
        <span class="auth-step-num">2</span>
        <span>Your login</span>
    </div>

    <div class="mb-3">
        <label class="form-label" for="email">Email address</label>
        <div class="input-icon-wrap">
            <span class="input-prefix-icon">@include('partials.icon', ['name' => 'mail'])</span>
            <input id="email" type="email" name="email" value="{{ old('email') }}" class="form-control" placeholder="you@uclm.edu.ph" autocomplete="email" required>
        </div>
    </div>

    <div class="mb-3">
        <label class="form-label" for="password">Password</label>
        <div class="input-icon-wrap has-toggle">
            <span class="input-prefix-icon">@include('partials.icon', ['name' => 'lock'])</span>
            <input id="password" type="password" name="password" class="form-control" placeholder="Create a password" autocomplete="new-password" minlength="8" maxlength="72" required>
            <button type="button" class="password-toggle-btn" data-password-toggle="password" aria-label="Show password" aria-pressed="false">
                <span data-icon-show>@include('partials.icon', ['name' => 'eye'])</span>
                <span data-icon-hide hidden>@include('partials.icon', ['name' => 'eye-off'])</span>
            </button>
        </div>
        <div class="pw-strength-bars" id="pw-strength-bars" data-score="0" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
        <ul class="pw-checklist" id="pw-checklist" aria-live="polite">
            <li data-rule="length">8+ characters</li>
            <li data-rule="case">Upper &amp; lowercase</li>
            <li data-rule="number">A number</li>
            <li data-rule="symbol">A symbol</li>
        </ul>
    </div>

    <div class="mb-4">
        <label class="form-label" for="password_confirmation">Confirm password</label>
        <div class="input-icon-wrap has-toggle">
            <span class="input-prefix-icon">@include('partials.icon', ['name' => 'lock'])</span>
            <input id="password_confirmation" type="password" name="password_confirmation" class="form-control" placeholder="Repeat your password" autocomplete="new-password" minlength="8" maxlength="72" required>
            <button type="button" class="password-toggle-btn" data-password-toggle="password_confirmation" aria-label="Show confirm password" aria-pressed="false">
                <span data-icon-show>@include('partials.icon', ['name' => 'eye'])</span>
                <span data-icon-hide hidden>@include('partials.icon', ['name' => 'eye-off'])</span>
            </button>
        </div>
    </div>

    <button class="btn {{ ($googleConfigured ?? false) ? 'btn-outline-charcoal' : 'btn-charcoal' }} w-100 py-2" type="submit">Create student account</button>
</form>

<div class="auth-footer-note">
    Faculty, Dean, Guidance / SAO, and Admin accounts are provisioned by an administrator.
</div>
@endsection

@push('scripts')
<script>
(() => {
    const input = document.getElementById('password');
    const bars = document.getElementById('pw-strength-bars');
    const list = document.getElementById('pw-checklist');
    if (!input || !bars || !list) return;
    function updateStrength() {
        const v = input.value || '';
        const rules = {
            length: v.length >= 8,
            case: /[a-z]/.test(v) && /[A-Z]/.test(v),
            number: /[0-9]/.test(v),
            symbol: /[^A-Za-z0-9]/.test(v),
        };
        let score = 0;
        Object.keys(rules).forEach((key) => {
            const li = list.querySelector('[data-rule="' + key + '"]');
            if (li) li.classList.toggle('is-met', rules[key]);
            if (rules[key]) score++;
        });
        bars.setAttribute('data-score', String(score));
    }
    input.addEventListener('input', updateStrength);
    updateStrength();
})();
</script>
@endpush
