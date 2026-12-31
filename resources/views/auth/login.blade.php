@extends('layouts.auth')
@section('title', ($portal === 'student' ? 'Student sign in' : ($portal === 'staff' ? 'Staff sign in' : 'Sign in')).' - CONSULTA.AI')
@section('showcase_eyebrow', 'CONSULTATION WORKSPACE')
@section('showcase_title', 'Every consultation,')
@section('showcase_accent', 'clearly guided.')
@section('showcase_copy', 'Sign in once—your assigned role automatically opens the Student, Faculty, Dean, Guidance / SAO, or Administrator workspace.')

@section('content')
<h1>{{ $portal === 'student' ? 'Student sign in' : ($portal === 'staff' ? 'Staff sign in' : 'Sign in') }}</h1>
<p class="auth-audience" id="login-audience">
    @if($portal === 'staff')
        Faculty, Dean, Guidance / SAO, and Admin accounts sign in with your provisioned Google email or institutional password.
    @elseif($portal === 'student')
        Students sign in with Google or your registered institutional email and password.
    @else
        Sign in with Google or your institutional account to continue to your workspace.
    @endif
</p>

@if($googleConfigured)
    <a class="btn-google" href="{{ route('auth.google.redirect') }}">
        @include('partials.icon', ['name' => 'google'])
        <span>Continue with Google</span>
    </a>
    <div class="auth-divider" aria-hidden="true"><span>or sign in with email</span></div>
@else
    <div class="privacy-note mb-3" role="status">
        Google sign-in is not configured in this local environment. Use your institutional email and password below.
    </div>
@endif

<form method="POST" action="{{ route('login.submit') }}" aria-describedby="login-audience">
    @csrf
    <div class="mb-3">
        <label class="form-label" for="email">Email address</label>
        <div class="input-icon-wrap">
            <span class="input-prefix-icon">@include('partials.icon', ['name' => 'mail'])</span>
            <input id="email" type="email" name="email" value="{{ old('email') }}" class="form-control" placeholder="you@uclm.edu.ph" autocomplete="email" required autofocus>
        </div>
    </div>

    <div class="mb-4">
        <div class="auth-label-row">
            <label class="form-label" for="password">Password</label>
            <a class="auth-forgot-link" href="{{ route('password.request') }}">Forgot password?</a>
        </div>
        <div class="input-icon-wrap has-toggle">
            <span class="input-prefix-icon">@include('partials.icon', ['name' => 'lock'])</span>
            <input id="password" type="password" name="password" class="form-control" placeholder="Enter your password" autocomplete="current-password" required>
            <button type="button" class="password-toggle-btn" data-password-toggle="password" aria-label="Show password" aria-pressed="false">
                <span data-icon-show>@include('partials.icon', ['name' => 'eye'])</span>
                <span data-icon-hide hidden>@include('partials.icon', ['name' => 'eye-off'])</span>
            </button>
        </div>
    </div>

    <button class="btn {{ $googleConfigured ? 'btn-outline-charcoal' : 'btn-charcoal' }} w-100 py-2" type="submit">Sign in with password</button>
</form>

<div class="auth-footer-note">
    @if($portal !== 'staff')
        New student? <a href="{{ route('register') }}">Create a student account</a>
    @else
        Need staff provisioning? <a href="{{ route('landing') }}#account-access">Staff account access</a>
    @endif
</div>
@endsection
