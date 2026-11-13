@extends('layouts.public')
@section('title', 'Email verification - CONSULTA.AI')
@section('content')
<section class="auth-card app-card">
    <h1>Email verification</h1>
    @if(session('status'))<div class="alert alert-{{ session('status_type') === 'warning' ? 'warning' : 'success' }} mt-3" role="status">{{ session('status') }}</div>@endif
    <div class="detail-item mt-3"><span>Email address</span><strong>{{ $user->email }}</strong></div>
    <div class="detail-item mt-3"><span>Status</span><strong>{{ $user->hasVerifiedEmail() ? 'Verified' : 'Pending email verification' }}</strong></div>
    @if(! $user->hasVerifiedEmail())
        <div class="alert alert-info mt-3" role="status">
            Verify your email before using consultation workflows. You can verify now or return later; protected workflows will remain unavailable until verification succeeds.
        </div>
        @unless($available)<div class="alert alert-warning mt-3" role="status">{{ $verificationMethod === 'code' ? 'Verification email is currently unavailable. Contact administration.' : 'Email verification is currently unavailable. Contact administration.' }}</div>@endunless
        @if($verificationMethod === 'link')
            <p class="mt-3">A secure verification link will be sent to this registered email address. Sending the email does not verify your account; open the link to complete verification.</p>
        @endif
        @if($verificationMethod === 'code' && $challenge)
            <form method="POST" action="{{ route('verification.code') }}" class="mt-4">
                @csrf
                <input type="hidden" name="challenge_id" value="{{ $challenge['challenge_id'] }}">
                <label for="verification_code" class="form-label">Verification code</label>
                <input id="verification_code" name="verification_code" type="text" class="form-control @error('verification_code') is-invalid @enderror" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{8}" minlength="8" maxlength="8" aria-describedby="verification-code-expiry" aria-invalid="{{ $errors->has('verification_code') ? 'true' : 'false' }}" required>
                <div class="form-text" id="verification-code-expiry">Expires {{ \App\Support\SchoolTime::display(\Carbon\Carbon::createFromTimestampUTC($challenge['expires_at']), 'g:i A') }} Philippine time · {{ $challenge['attempts_remaining'] }} attempts remaining</div>
                <button class="btn btn-charcoal w-100 mt-3" type="submit">Verify email</button>
            </form>
        @endif
        <form method="POST" action="{{ route('verification.send') }}" class="mt-4">
            @csrf
            <button class="btn {{ $challenge ? 'btn-outline-dark' : 'btn-charcoal' }} w-100" type="submit" @disabled(! $available)>{{ $verificationMethod === 'code' ? ($challenge ? 'Send a new code' : 'Send verification code') : 'Verify now' }}</button>
        </form>
        <a class="btn btn-outline-dark w-100 mt-3" href="{{ route('profile.edit') }}">Verify later</a>
        <p class="form-text mt-2">You can return to email verification from your profile. Consultation workflows will remain unavailable until your email is verified.</p>
    @endif
    @if($user->hasVerifiedEmail() && $user->isStudent())
        <a class="btn btn-charcoal w-100 mt-4" href="{{ route($academicStudyLoad ? 'student.study-load' : 'student.study-load.ocr') }}">{{ $academicStudyLoad ? 'View verified study load' : 'Upload study load' }}</a>
    @endif
    <div class="d-flex gap-3 flex-wrap mt-4">
        @if($user->hasVerifiedEmail() || ! app(\App\Services\AccountEmailService::class)->verificationRequired())<a href="{{ route('dashboard.redirect') }}">Open dashboard</a>@endif
        <a href="{{ route('profile.edit') }}">Profile</a>
        <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn btn-link p-0" type="submit">Sign out</button></form>
    </div>
</section>
@endsection
