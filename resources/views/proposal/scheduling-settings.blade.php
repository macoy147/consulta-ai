@extends('layouts.dashboard')
@section('title', 'Scheduling settings - CONSULTA.AI')
@section('content')
<div class="page-heading"><h1>Scheduling settings</h1><span class="status-badge status-active">Conflict checks enabled</span></div>
@php
    $oldDays = old('allowed_weekdays', $allowedDays);
    $selectedDays = is_array($oldDays) ? array_filter($oldDays, 'is_string') : [];
    $value = fn($key, $fallback) => is_scalar(old($key, $fallback)) ? old($key, $fallback) : '';
@endphp
<form id="scheduling-policy-form" class="app-card" method="POST" action="{{ route('admin.settings.update') }}">
    @csrf @method('PUT')
    <input type="hidden" name="revision" value="{{ $value('revision', $policy->revision) }}">
    <div class="row g-4">
        <div class="col-md-6"><label for="availability-preview-days" class="form-label">Availability preview days ahead</label><input id="availability-preview-days" name="availability_preview_days" type="number" min="1" max="90" required class="form-control" value="{{ $value('availability_preview_days', $policy->availability_preview_days) }}"></div>
        <div class="col-md-6"><label for="appointment-suggestion-days" class="form-label">Appointment suggestion days ahead</label><input id="appointment-suggestion-days" name="appointment_suggestion_days" type="number" min="1" max="90" required class="form-control" value="{{ $value('appointment_suggestion_days', $policy->appointment_suggestion_days) }}"></div>
        <div class="col-md-6"><label for="default-slot-duration" class="form-label">Default new availability duration</label><select id="default-slot-duration" name="default_slot_duration_minutes" required class="form-select">@foreach($durations as $minutes)<option value="{{ $minutes }}" @selected((string)$value('default_slot_duration_minutes', $policy->default_slot_duration_minutes)===(string)$minutes)>{{ $minutes }} minutes</option>@endforeach</select></div>
        <div class="col-md-6"><label for="appointment-reminder-hours" class="form-label">Appointment reminder hours before</label><input id="appointment-reminder-hours" name="appointment_reminder_hours" type="number" min="1" max="168" required class="form-control" value="{{ $value('appointment_reminder_hours', $policy->appointment_reminder_hours) }}"></div>
    </div>
    <fieldset class="mt-4"><legend class="h6">Allowed weekdays</legend><div class="d-flex flex-wrap gap-3">@foreach($days as $day)<label class="form-check"><input class="form-check-input" type="checkbox" name="allowed_weekdays[]" value="{{ $day }}" @checked(in_array($day, $selectedDays, true))><span class="form-check-label">{{ $day }}</span></label>@endforeach</div></fieldset>
    <div class="action-row mt-4"><button class="btn btn-charcoal" data-scheduling-policy-save>Save settings</button></div>
    <dl class="small mt-4 mb-0"><dt>Revision</dt><dd>{{ $policy->revision }}</dd><dt>Updated by</dt><dd>{{ $policy->revision === 1 ? 'System defaults' : ($policy->updater?->name ?? 'Unavailable account') }}</dd><dt>Updated on</dt><dd>{{ \App\Support\SchoolTime::display($policy->updated_at, 'M j, Y g:i A') }}</dd></dl>
</form>
@endsection
