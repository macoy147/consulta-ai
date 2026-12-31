@extends('layouts.dashboard')
@section('title', 'Settings - CONSULTA.AI')

@section('content')
@php
    $tab = $activeTab ?? 'profile';
    $emailService = app(\App\Services\AccountEmailService::class);
    $unreadCount = (int) ($notificationUnreadCount ?? 0);
@endphp

<div class="page-heading">
    <div>
        <h1>Settings</h1>
        <p>Manage your account details, sign-in security, notification preferences, and workspace controls.</p>
    </div>
    <div class="page-actions">
        <button type="button" class="btn btn-outline-charcoal" data-guide-trigger>
            @include('partials.icon', ['name' => 'compass'])
            <span>Launch workspace guide</span>
        </button>
    </div>
</div>

<nav class="settings-tabs" role="tablist" aria-label="Settings sections" data-settings-tabs>
    <button type="button" role="tab" class="settings-tab {{ $tab === 'profile' ? 'is-active' : '' }}" data-settings-tab="profile" aria-selected="{{ $tab === 'profile' ? 'true' : 'false' }}" aria-controls="settings-panel-profile" id="settings-tab-profile">
        @include('partials.icon', ['name' => 'user'])
        <span>Profile &amp; account</span>
    </button>
    <button type="button" role="tab" class="settings-tab {{ $tab === 'security' ? 'is-active' : '' }}" data-settings-tab="security" aria-selected="{{ $tab === 'security' ? 'true' : 'false' }}" aria-controls="settings-panel-security" id="settings-tab-security">
        @include('partials.icon', ['name' => 'lock'])
        <span>Sign-in &amp; security</span>
    </button>
    <button type="button" role="tab" class="settings-tab {{ $tab === 'notifications' ? 'is-active' : '' }}" data-settings-tab="notifications" aria-selected="{{ $tab === 'notifications' ? 'true' : 'false' }}" aria-controls="settings-panel-notifications" id="settings-tab-notifications">
        @include('partials.icon', ['name' => 'bell'])
        <span>Notifications &amp; workspace</span>
    </button>
    @if($user->isAdmin() && $schedulingData)
    <button type="button" role="tab" class="settings-tab {{ $tab === 'scheduling' ? 'is-active' : '' }}" data-settings-tab="scheduling" aria-selected="{{ $tab === 'scheduling' ? 'true' : 'false' }}" aria-controls="settings-panel-scheduling" id="settings-tab-scheduling">
        @include('partials.icon', ['name' => 'clock'])
        <span>Scheduling policy</span>
    </button>
    @endif
</nav>

{{-- Panel 1: Profile & Account --}}
<section class="settings-panel" id="settings-panel-profile" role="tabpanel" aria-labelledby="settings-tab-profile" @if($tab !== 'profile') hidden @endif>
    <div class="row g-4">
        <div class="col-xl-8">
            <form method="POST" action="{{ route('profile.update') }}" class="app-card">
                @csrf @method('PUT')
                <input type="hidden" name="notification_email_enabled" value="{{ $user->notification_email_enabled ? '1' : '0' }}">
                <div class="section-title">
                    <div>
                        <h2>Account profile</h2>
                        <p>Details shown on consultation requests, appointments, and case records.</p>
                    </div>
                </div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="name">Full name</label>
                        <input id="name" name="name" value="{{ old('name', $user->name) }}" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="display_name">Display name</label>
                        <input id="display_name" name="display_name" value="{{ old('display_name', $user->display_name) }}" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="profile_email">Email address</label>
                        <input id="profile_email" value="{{ $user->email }}" class="form-control" disabled>
                        <div class="d-flex align-items-center flex-wrap gap-2 mt-2">
                            <span class="status-badge {{ $user->hasVerifiedEmail() ? 'status-active' : 'status-rescheduled' }}">{{ $user->hasVerifiedEmail() ? 'Verified' : 'Not verified' }}</span>
                            <a href="{{ route('verification.notice') }}" class="auth-forgot-link">Email verification</a>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="profile_institutional_id">Institutional ID</label>
                        <input id="profile_institutional_id" value="{{ $user->institutional_id ?? $user->school_id_number ?? 'Not assigned' }}" class="form-control code-mono" disabled>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="contact_number">Contact number</label>
                        <input id="contact_number" name="contact_number" value="{{ old('contact_number', $user->contact_number) }}" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="profile_role">Assigned role</label>
                        <input id="profile_role" value="{{ $user->roleLabel() }}" class="form-control" disabled>
                    </div>
                    @unless($user->isStudent())
                    <div class="col-md-6">
                        <label class="form-label" for="position_title">Position title</label>
                        @if($user->isFaculty())
                            <input id="position_title" value="{{ $user->position_title }}" class="form-control" readonly aria-readonly="true">
                        @else
                            <input id="position_title" name="position_title" value="{{ old('position_title', $user->position_title) }}" class="form-control">
                        @endif
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="office_location">Office location</label>
                        <input id="office_location" name="office_location" value="{{ old('office_location', $user->office_location) }}" class="form-control">
                    </div>
                    @endunless
                </div>
                <div class="action-row mt-4">
                    <button class="btn btn-charcoal" type="submit">Save profile</button>
                </div>
            </form>
        </div>

        <div class="col-xl-4">
            <div class="app-card">
                <div class="section-title"><div><h2>Account access</h2></div></div>
                <div class="detail-item"><span>Role</span><strong>{{ $user->roleLabel() }}</strong></div>
                <div class="detail-item mt-3"><span>Status</span><strong>{{ $user->account_status !== 'active' ? 'Inactive' : ($emailService->verificationRequired() && !$user->hasVerifiedEmail() ? 'Pending email verification' : 'Active') }}</strong></div>
                <div class="detail-item mt-3"><span>Sign-in method</span><strong>{{ $user->authMethodLabel() }}</strong></div>
                @if($user->office_type)<div class="detail-item mt-3"><span>Office scope</span><strong>{{ str($user->office_type)->replace('_', ' ')->title() }}</strong></div>@endif
            </div>
            @if($user->isStudent())
                @include('profile.academic-records')
            @elseif($user->isFaculty())
            <section class="app-card">
                <div class="section-title"><h2>Faculty shortcuts</h2></div>
                <div class="d-flex flex-column gap-2">
                    <a class="btn btn-outline-charcoal text-start" href="{{ route('faculty.availability.index') }}">Manage consultation availability</a>
                    <a class="btn btn-outline-charcoal text-start" href="{{ route('faculty.teaching-load.ocr') }}">Open teaching-load OCR</a>
                </div>
            </section>
            @endif
        </div>
    </div>
</section>

{{-- Panel 2: Sign-in & Security --}}
<section class="settings-panel" id="settings-panel-security" role="tabpanel" aria-labelledby="settings-tab-security" @if($tab !== 'security') hidden @endif>
    <div class="row g-4">
        <div class="col-xl-8">
            <form method="POST" action="{{ route('profile.password.update') }}" class="app-card" onsubmit="return window.confirm('{{ $user->usesLocalPassword() ? 'Are you sure you want to change your CONSULTA.AI password?' : 'Save a backup institutional password for your CONSULTA.AI account?' }}');">
                @csrf @method('PUT')
                <div class="section-title">
                    <div>
                        <h2>{{ $user->usesLocalPassword() ? 'Change password' : 'Set backup password' }}</h2>
                        @if($user->usesLocalPassword())
                            <p>Changing your password automatically invalidates older active sessions.</p>
                        @else
                            <p>Your account currently signs in with Google. You may optionally save a backup institutional password below.</p>
                        @endif
                    </div>
                </div>
                <div class="row g-3">
                    @if($user->usesLocalPassword())
                    <div class="col-12">
                        <label class="form-label" for="current_password">Current password</label>
                        <div class="input-icon-wrap has-toggle">
                            <span class="input-prefix-icon">@include('partials.icon', ['name' => 'lock'])</span>
                            <input id="current_password" name="current_password" type="password" class="form-control" autocomplete="current-password" required>
                            <button type="button" class="password-toggle-btn" data-password-toggle="current_password" aria-label="Show current password" aria-pressed="false">
                                <span data-icon-show>@include('partials.icon', ['name' => 'eye'])</span>
                                <span data-icon-hide hidden>@include('partials.icon', ['name' => 'eye-off'])</span>
                            </button>
                        </div>
                    </div>
                    @endif
                    <div class="col-md-6">
                        <label class="form-label" for="password">New password</label>
                        <div class="input-icon-wrap has-toggle">
                            <span class="input-prefix-icon">@include('partials.icon', ['name' => 'lock'])</span>
                            <input id="password" name="password" type="password" class="form-control" autocomplete="new-password" minlength="8" required>
                            <button type="button" class="password-toggle-btn" data-password-toggle="password" aria-label="Show new password" aria-pressed="false">
                                <span data-icon-show>@include('partials.icon', ['name' => 'eye'])</span>
                                <span data-icon-hide hidden>@include('partials.icon', ['name' => 'eye-off'])</span>
                            </button>
                        </div>
                        <div class="form-text">8+ characters; include letters and numbers.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="password_confirmation">Confirm new password</label>
                        <div class="input-icon-wrap has-toggle">
                            <span class="input-prefix-icon">@include('partials.icon', ['name' => 'lock'])</span>
                            <input id="password_confirmation" name="password_confirmation" type="password" class="form-control" autocomplete="new-password" minlength="8" required>
                            <button type="button" class="password-toggle-btn" data-password-toggle="password_confirmation" aria-label="Show confirm password" aria-pressed="false">
                                <span data-icon-show>@include('partials.icon', ['name' => 'eye'])</span>
                                <span data-icon-hide hidden>@include('partials.icon', ['name' => 'eye-off'])</span>
                            </button>
                        </div>
                    </div>
                </div>
                <div class="action-row mt-4">
                    <button class="btn btn-charcoal" type="submit">{{ $user->usesLocalPassword() ? 'Change password' : 'Set backup password' }}</button>
                </div>
            </form>
        </div>

        <div class="col-xl-4">
            <div class="app-card">
                <div class="section-title"><div><h2>Authentication summary</h2></div></div>
                <div class="detail-item"><span>Sign-in method</span><strong>{{ $user->authMethodLabel() }}</strong></div>
                <div class="detail-item mt-3">
                    <span>Google account link</span>
                    <strong>{{ $user->hasGoogleLinked() ? 'Connected' : 'Not linked yet' }}</strong>
                </div>
                <div class="detail-item mt-3">
                    <span>Email verification</span>
                    <div class="d-flex align-items-center flex-wrap gap-2 mt-1">
                        <span class="status-badge {{ $user->hasVerifiedEmail() ? 'status-active' : 'status-rescheduled' }}">{{ $user->hasVerifiedEmail() ? 'Verified' : 'Not verified' }}</span>
                        <a href="{{ route('verification.notice') }}" class="auth-forgot-link">Manage</a>
                    </div>
                </div>
                @if($user->last_login_at)
                <div class="detail-item mt-3">
                    <span>Last sign-in (PHT)</span>
                    <strong>{{ \App\Support\SchoolTime::display($user->last_login_at, 'M j, Y g:i A') }}</strong>
                </div>
                @endif
            </div>
        </div>
    </div>
</section>

{{-- Panel 3: Notifications & Workspace Preferences --}}
<section class="settings-panel" id="settings-panel-notifications" role="tabpanel" aria-labelledby="settings-tab-notifications" @if($tab !== 'notifications') hidden @endif>
    <div class="row g-4">
        <div class="col-xl-7">
            <form method="POST" action="{{ route('settings.preferences.update') }}" class="app-card">
                @csrf @method('PUT')
                <div class="section-title">
                    <div>
                        <h2>Notification preferences</h2>
                        <p>Control email alerts for consultation updates, schedules, and action-plan reminders.</p>
                    </div>
                </div>
                <div class="form-section">
                    <div class="form-check">
                        <input type="hidden" name="notification_email_enabled" value="0">
                        <input class="form-check-input" type="checkbox" name="notification_email_enabled" value="1" id="notification_email_enabled" @checked(old('notification_email_enabled', $user->notification_email_enabled))>
                        <label class="form-check-label fw-bold" for="notification_email_enabled">Email notifications (when available)</label>
                        <div class="form-text mt-1">In-app notifications are always recorded in your personal inbox regardless of email delivery status.</div>
                    </div>
                </div>
                <div class="action-row mt-4">
                    <button class="btn btn-charcoal" type="submit">Save preferences</button>
                    <a class="btn btn-outline-charcoal" href="{{ route($notificationsRoute) }}">Open notification inbox @if($unreadCount > 0)({{ $unreadCount }} unread)@endif</a>
                </div>
            </form>
        </div>

        <div class="col-xl-5">
            <div class="app-card">
                <div class="section-title">
                    <div>
                        <h2>Workspace display &amp; guide</h2>
                        <p>Local browser controls for navigation layout and interactive onboarding.</p>
                    </div>
                </div>
                <div class="settings-pref-row">
                    <div>
                        <strong>Compact sidebar rail</strong>
                        <small class="d-block text-muted">Collapse the left navigation to icons on desktop screens.</small>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-charcoal" data-sidebar-pref-toggle>Collapse sidebar</button>
                </div>
                <div class="settings-pref-row">
                    <div>
                        <strong>Interactive workspace guide</strong>
                        <small class="d-block text-muted">Highlight key features in your {{ $user->roleLabel() }} workspace with coach marks.</small>
                    </div>
                    <button type="button" class="btn btn-sm btn-charcoal" data-guide-trigger>Start guide</button>
                </div>
                <div class="settings-pref-row">
                    <div>
                        <strong>Institutional time zone</strong>
                        <small class="d-block text-muted">Schedules, slots, and reminders use Philippine time (UTC+8).</small>
                    </div>
                    <span class="type-badge">Asia/Manila</span>
                </div>
            </div>
        </div>
    </div>
</section>

{{-- Panel 4 (Admin only): Global Scheduling Policy --}}
@if($user->isAdmin() && $schedulingData)
@php
    $policy = $schedulingData['policy'];
    $oldDays = old('allowed_weekdays', $schedulingData['allowedDays']);
    $selectedDays = is_array($oldDays) ? array_filter($oldDays, 'is_string') : [];
    $policyVal = fn (string $key, mixed $fallback) => is_scalar(old($key, $fallback)) ? old($key, $fallback) : '';
@endphp
<section class="settings-panel" id="settings-panel-scheduling" role="tabpanel" aria-labelledby="settings-tab-scheduling" @if($tab !== 'scheduling') hidden @endif>
    <form id="scheduling-policy-form" class="app-card" method="POST" action="{{ route('admin.settings.update') }}">
        @csrf @method('PUT')
        <input type="hidden" name="revision" value="{{ $policyVal('revision', $policy->revision) }}">
        <div class="section-title">
            <div>
                <h2>Global scheduling policy</h2>
                <p>Controls preview horizons, allowed weekdays, default slot duration, and reminder lead time.</p>
            </div>
            <span class="status-badge status-active">Conflict checks enabled</span>
        </div>
        <div class="row g-4">
            <div class="col-md-6">
                <label for="availability-preview-days" class="form-label">Availability preview days ahead</label>
                <input id="availability-preview-days" name="availability_preview_days" type="number" min="1" max="90" required class="form-control" value="{{ $policyVal('availability_preview_days', $policy->availability_preview_days) }}">
            </div>
            <div class="col-md-6">
                <label for="appointment-suggestion-days" class="form-label">Appointment suggestion days ahead</label>
                <input id="appointment-suggestion-days" name="appointment_suggestion_days" type="number" min="1" max="90" required class="form-control" value="{{ $policyVal('appointment_suggestion_days', $policy->appointment_suggestion_days) }}">
            </div>
            <div class="col-md-6">
                <label for="default-slot-duration" class="form-label">Default new availability duration</label>
                <select id="default-slot-duration" name="default_slot_duration_minutes" required class="form-select">
                    @foreach($schedulingData['durations'] as $minutes)
                        <option value="{{ $minutes }}" @selected((string) $policyVal('default_slot_duration_minutes', $policy->default_slot_duration_minutes) === (string) $minutes)>{{ $minutes }} minutes</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label for="appointment-reminder-hours" class="form-label">Appointment reminder hours before</label>
                <input id="appointment-reminder-hours" name="appointment_reminder_hours" type="number" min="1" max="168" required class="form-control" value="{{ $policyVal('appointment_reminder_hours', $policy->appointment_reminder_hours) }}">
            </div>
        </div>
        <fieldset class="mt-4">
            <legend class="form-label mb-2">Allowed weekdays</legend>
            <div class="d-flex flex-wrap gap-3">
                @foreach($schedulingData['days'] as $day)
                    <label class="form-check">
                        <input class="form-check-input" type="checkbox" name="allowed_weekdays[]" value="{{ $day }}" @checked(in_array($day, $selectedDays, true))>
                        <span class="form-check-label">{{ $day }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>
        <div class="action-row mt-4">
            <button class="btn btn-charcoal" type="submit" data-scheduling-policy-save>Save scheduling policy</button>
            <a class="btn btn-outline-charcoal" href="{{ route('admin.settings') }}">Open standalone view</a>
        </div>
        <dl class="notification-timestamps mt-4 pt-3 border-top">
            <div><dt>Revision</dt><dd>{{ $policy->revision }}</dd></div>
            <div><dt>Updated by</dt><dd>{{ $policy->revision === 1 ? 'System defaults' : ($policy->updater?->name ?? 'Unavailable account') }}</dd></div>
            <div><dt>Updated on (PHT)</dt><dd>{{ \App\Support\SchoolTime::display($policy->updated_at, 'M j, Y g:i A') }}</dd></div>
        </dl>
    </form>
</section>
@endif
@endsection
