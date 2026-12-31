@extends('layouts.auth')
@section('title', 'Email verification - CONSULTA.AI')
@section('showcase_eyebrow', 'EMAIL VERIFICATION')
@section('showcase_title', 'Confirm your address,')
@section('showcase_accent', 'unlock your workspace.')
@section('showcase_copy', 'Verified addresses keep consultation schedules, appointment confirmations, and reminders reliable.')

@section('content')
<h1>Email verification</h1>
<div class="detail-item mt-3"><span>Email address</span><strong>{{ $user->email }}</strong></div>
<div class="detail-item mt-3"><span>Status</span><strong>{{ $user->hasVerifiedEmail() ? 'Verified' : 'Pending email verification' }}</strong></div>

@if(! $user->hasVerifiedEmail())
    @unless($available)
        <div class="alert alert-warning app-alert mt-3" role="status">{{ $verificationMethod === 'code' ? 'Verification email is currently unavailable. Contact administration.' : 'Email verification is currently unavailable. Contact administration.' }}</div>
    @endunless
    @if($verificationMethod === 'code' && $challenge)
        <form method="POST" action="{{ route('verification.code') }}" class="mt-4">
            @csrf
            <input type="hidden" name="challenge_id" value="{{ $challenge['challenge_id'] }}">
            <label for="verification_code" class="form-label">Verification code</label>
            <input id="verification_code" name="verification_code" type="text" class="form-control code-mono @error('verification_code') is-invalid @enderror" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{8}" minlength="8" maxlength="8" aria-describedby="verification-code-expiry" aria-invalid="{{ $errors->has('verification_code') ? 'true' : 'false' }}" required>
            <div class="form-text" id="verification-code-expiry">Expires {{ \App\Support\SchoolTime::display(\Carbon\Carbon::createFromTimestampUTC($challenge['expires_at']), 'g:i A') }} Philippine time · {{ $challenge['attempts_remaining'] }} attempts remaining</div>
            <button class="btn btn-charcoal w-100 mt-3" type="submit">Verify email</button>
        </form>
    @endif
    <form method="POST" action="{{ route('verification.send') }}" class="mt-3">
        @csrf
        <button class="btn {{ $challenge ? 'btn-outline-charcoal' : 'btn-charcoal' }} w-100" type="submit" @disabled(! $available)>{{ $verificationMethod === 'code' ? ($challenge ? 'Send a new code' : 'Send verification code') : 'Send verification email' }}</button>
    </form>
@endif

@if($user->hasVerifiedEmail() && $user->isStudent())
    <a class="btn btn-charcoal w-100 mt-4" href="{{ route($academicStudyLoad ? 'student.study-load' : 'student.study-load.ocr') }}">{{ $academicStudyLoad ? 'View verified study load' : 'Upload study load' }}</a>
@endif

<div class="auth-meta-links mt-4 pt-3 border-top">
    @if($user->hasVerifiedEmail() || ! app(\App\Services\AccountEmailService::class)->verificationRequired())<a href="{{ route('dashboard.redirect') }}">Open dashboard</a>@endif
    <a href="{{ route('profile.edit') }}">Profile</a>
    <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn btn-link btn-sm p-0 text-decoration-none" type="submit">Sign out</button></form>
</div>
@endsection
