@extends('layouts.auth')
@section('title', 'Reset password - CONSULTA.AI')
@section('showcase_eyebrow', 'ACCOUNT RECOVERY')
@section('showcase_title', 'Locked out?')
@section('showcase_accent', "Let's get you back in.")
@section('showcase_copy', 'Institutional password accounts can request an expiring recovery link. Google-only accounts sign in directly through Google.')

@section('showcase_pillars')
    <div class="auth-pillar">
        <span class="auth-pillar-icon">@include('partials.icon', ['name' => 'mail'])</span>
        <strong>Link by email</strong>
        <small>Sent only to active institutional password accounts.</small>
    </div>
    <div class="auth-pillar">
        <span class="auth-pillar-icon">@include('partials.icon', ['name' => 'key'])</span>
        <strong>Google SSO safe</strong>
        <small>Google-only accounts cannot be bypassed via password reset.</small>
    </div>
    <div class="auth-pillar">
        <span class="auth-pillar-icon">@include('partials.icon', ['name' => 'shield'])</span>
        <strong>Private by design</strong>
        <small>We never reveal whether an address exists in the directory.</small>
    </div>
@endsection

@section('content')
<h1>Reset password</h1>
<p class="auth-audience">Enter the email address for your institutional password account to receive a recovery link.</p>

@unless($available)
    <div class="alert alert-warning app-alert mb-3" role="status">Password recovery is currently unavailable. Contact administration.</div>
@endunless

<form method="POST" action="{{ route('password.email') }}">
    @csrf
    <div class="mb-4">
        <label class="form-label" for="email">Email address</label>
        <div class="input-icon-wrap">
            <span class="input-prefix-icon">@include('partials.icon', ['name' => 'mail'])</span>
            <input id="email" type="email" name="email" value="{{ old('email') }}" class="form-control" placeholder="you@uclm.edu.ph" autocomplete="email" maxlength="255" required autofocus>
        </div>
    </div>
    <button class="btn btn-charcoal w-100 py-2" type="submit" @disabled(! $available)>Send reset link</button>
</form>

<div class="auth-footer-note">
    Remembered it? <a href="{{ route('login') }}">Back to sign in</a>
</div>
@endsection
