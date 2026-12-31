@extends('layouts.dashboard')
@section('title', 'Profile and preferences - CONSULTA.AI')

@section('content')
<div class="page-heading"><div><h1>Profile & preferences</h1></div></div>

<div class="row g-4">
    <div class="col-xl-8">
        <form method="POST" action="{{ route('profile.update') }}" class="app-card">@csrf @method('PUT')
            <div class="section-title"><div><h2>Account profile</h2></div></div>
            <div class="row g-3">
                <div class="col-md-6"><label class="form-label" for="name">Full name</label><input id="name" name="name" value="{{ old('name', $user->name) }}" class="form-control" required></div>
                <div class="col-md-6"><label class="form-label" for="display_name">Display name</label><input id="display_name" name="display_name" value="{{ old('display_name', $user->display_name) }}" class="form-control"></div>
                <div class="col-md-6"><label class="form-label">Email</label><input value="{{ $user->email }}" class="form-control" disabled><div class="d-flex align-items-center flex-wrap gap-2 mt-2"><span class="status-badge {{ $user->hasVerifiedEmail() ? 'status-active' : 'status-rescheduled' }}">{{ $user->hasVerifiedEmail() ? 'Verified' : 'Not verified' }}</span><a href="{{ route('verification.notice') }}" class="auth-forgot-link">Email verification</a></div></div>
                <div class="col-md-6"><label class="form-label">Institutional ID</label><input value="{{ $user->institutional_id ?? $user->school_id_number ?? 'Not assigned' }}" class="form-control" disabled></div>
                <div class="col-md-6"><label class="form-label" for="contact_number">Contact number</label><input id="contact_number" name="contact_number" value="{{ old('contact_number', $user->contact_number) }}" class="form-control"></div>
                <div class="col-md-6"><label class="form-label">Role</label><input value="{{ $user->roleLabel() }}" class="form-control" disabled></div>
                @unless($user->isStudent())
                <div class="col-md-6"><label class="form-label" for="position_title">Position title</label>@if($user->isFaculty())<input id="position_title" value="{{ $user->position_title }}" class="form-control" readonly aria-readonly="true">@else<input id="position_title" name="position_title" value="{{ old('position_title', $user->position_title) }}" class="form-control">@endif</div>
                <div class="col-md-6"><label class="form-label" for="office_location">Office location</label><input id="office_location" name="office_location" value="{{ old('office_location', $user->office_location) }}" class="form-control"></div>
                @endunless
            </div>
            <div class="form-section mt-4"><div class="form-check"><input type="hidden" name="notification_email_enabled" value="0"><input class="form-check-input" type="checkbox" name="notification_email_enabled" value="1" id="notification_email_enabled" @checked(old('notification_email_enabled', $user->notification_email_enabled))><label class="form-check-label" for="notification_email_enabled">Email notifications (when available)</label></div></div>
            <button class="btn btn-charcoal mt-4">Save profile</button>
        </form>

        <form method="POST" action="{{ route('profile.password.update') }}" class="app-card" onsubmit="return window.confirm('{{ $user->usesLocalPassword() ? 'Are you sure you want to change your CONSULTA.AI password?' : 'Save a backup institutional password for your CONSULTA.AI account?' }}');">@csrf @method('PUT')
            <div class="section-title">
                <div>
                    <h2>{{ $user->usesLocalPassword() ? 'Change password' : 'Set backup password' }}</h2>
                    @unless($user->usesLocalPassword())
                        <p>Your account currently signs in with Google. You may optionally set a backup institutional password below.</p>
                    @endunless
                </div>
            </div>
            <div class="row g-3">
                @if($user->usesLocalPassword())
                <div class="col-12">
                    <label class="form-label" for="current_password">Current password</label>
                    <input id="current_password" name="current_password" type="password" class="form-control" autocomplete="current-password" required>
                </div>
                @endif
                <div class="col-md-6">
                    <label class="form-label" for="password">New password</label>
                    <input id="password" name="password" type="password" class="form-control" autocomplete="new-password" minlength="8" required>
                    <div class="form-text">8+ characters; include letters and numbers</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="password_confirmation">Confirm new password</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" class="form-control" autocomplete="new-password" minlength="8" required>
                </div>
            </div>
            <button class="btn btn-charcoal mt-4" type="submit">{{ $user->usesLocalPassword() ? 'Change password' : 'Set backup password' }}</button>
        </form>
    </div>
    <div class="col-xl-4">
        <div class="app-card">
            <div class="section-title"><div><h2>Account access</h2></div></div>
            <div class="detail-item"><span>Role</span><strong>{{ $user->roleLabel() }}</strong></div>
            <div class="detail-item mt-3"><span>Status</span><strong>{{ $user->account_status !== 'active' ? 'Inactive' : (app(\App\Services\AccountEmailService::class)->verificationRequired() && !$user->hasVerifiedEmail() ? 'Pending email verification' : 'Active') }}</strong></div>
            <div class="detail-item mt-3"><span>Sign-in method</span><strong>{{ $user->authMethodLabel() }}</strong></div>
            @if($user->office_type)<div class="detail-item mt-3"><span>Office scope</span><strong>{{ str($user->office_type)->replace('_', ' ')->title() }}</strong></div>@endif
        </div>
        @if($user->isStudent())
            @include('profile.academic-records')
        @elseif($user->isFaculty())
        <section class="app-card">
            <div class="section-title"><h2>Academic records</h2></div>
            <div class="d-flex flex-column gap-3">
                <a href="{{ route('faculty.teaching-load.ocr') }}">Upload teaching load</a>
                <a href="{{ route('faculty.availability.index') }}">Manage availability</a>
            </div>
        </section>
        @endif
    </div>
</div>
@endsection
