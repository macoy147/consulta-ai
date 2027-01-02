@extends('layouts.auth')
@section('title', 'Choose a new password - CONSULTA.AI')
@section('showcase_eyebrow', 'ACCOUNT RECOVERY')
@section('showcase_title', 'Set a fresh')
@section('showcase_accent', 'institutional password.')
@section('showcase_copy', 'Updating your password invalidates older sessions automatically so your consultation records remain protected.')

@section('content')
<h1>Choose a new password</h1>
<p class="auth-audience">Enter and confirm a new password for your institutional account.</p>

<form method="POST" action="{{ route('password.update') }}">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <div class="mb-3">
        <label class="form-label" for="email">Email address</label>
        <div class="input-icon-wrap">
            <span class="input-prefix-icon">@include('partials.icon', ['name' => 'mail'])</span>
            <input id="email" type="email" name="email" value="{{ old('email', $email) }}" class="form-control" autocomplete="email" maxlength="255" required>
        </div>
    </div>
    <div class="mb-3">
        <label class="form-label" for="password">New password</label>
        <div class="input-icon-wrap has-toggle">
            <span class="input-prefix-icon">@include('partials.icon', ['name' => 'lock'])</span>
            <input id="password" type="password" name="password" class="form-control" autocomplete="new-password" minlength="8" maxlength="72" required autofocus>
            <button type="button" class="password-toggle-btn" data-password-toggle="password" aria-label="Show password" aria-pressed="false">
                <span data-icon-show>@include('partials.icon', ['name' => 'eye'])</span>
                <span data-icon-hide hidden>@include('partials.icon', ['name' => 'eye-off'])</span>
            </button>
        </div>
        <div class="form-text">At least 8 characters</div>
    </div>
    <div class="mb-4">
        <label class="form-label" for="password_confirmation">Confirm new password</label>
        <div class="input-icon-wrap has-toggle">
            <span class="input-prefix-icon">@include('partials.icon', ['name' => 'lock'])</span>
            <input id="password_confirmation" type="password" name="password_confirmation" class="form-control" autocomplete="new-password" minlength="8" maxlength="72" required>
            <button type="button" class="password-toggle-btn" data-password-toggle="password_confirmation" aria-label="Show confirm password" aria-pressed="false">
                <span data-icon-show>@include('partials.icon', ['name' => 'eye'])</span>
                <span data-icon-hide hidden>@include('partials.icon', ['name' => 'eye-off'])</span>
            </button>
        </div>
    </div>
    <button class="btn btn-charcoal w-100 py-2" type="submit">Save new password</button>
</form>

<div class="auth-footer-note">
    <a href="{{ route('password.request') }}">Request a new link</a>
</div>
@endsection
