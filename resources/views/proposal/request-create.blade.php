@extends('layouts.dashboard')
@section('title','New consultation request - CONSULTA.AI')
@section('content')
@php
    $oldText = static function (string $key, string $default = ''): string {
        $value = old($key, $default);
        return is_string($value) || is_int($value) ? (string) $value : $default;
    };
@endphp
<div class="page-heading"><div><h1>New consultation request</h1><span class="small text-muted">Philippine time (UTC+8)</span></div></div>
<form id="open-times-form" hidden novalidate></form>
<form method="POST" action="{{ route('student.requests.store') }}" class="app-card" id="request-form">
    @csrf
    <div class="form-section">
        <div class="form-section-title">Related subject <span class="text-muted">(optional)</span></div>
        <label class="form-label" for="study_load_item_id">Verified study-load subject</label>
        <select id="study_load_item_id" name="study_load_item_id" class="form-select">
            <option value="">No specific subject</option>
            @foreach($studyLoad?->items ?? collect() as $item)
                <option value="{{ $item->id }}" @selected($oldText('study_load_item_id') === (string) $item->id)>{{ $item->classOffering->subject->subject_code }} · {{ $item->classOffering->subject->subject_title }} · EDP {{ $item->classOffering->edp_code }} · {{ $item->classOffering->activeFacultyAssignment?->faculty?->name }}</option>
            @endforeach
        </select>
    </div>
    <div class="form-section">
        <div class="form-section-title">Concern</div>
        <div class="mb-3"><label class="form-label" for="concern_title">Short title</label><input id="concern_title" name="concern_title" value="{{ $oldText('concern_title') }}" class="form-control" maxlength="180" required></div>
        <div class="mb-3"><label class="form-label" for="concern_description">Concern details</label><textarea id="concern_description" name="concern_description" class="form-control" rows="7" maxlength="3000" required>{{ $oldText('concern_description') }}</textarea></div>
    </div>
    <div class="form-section">
        <div class="form-section-title">Appointment preferences</div>
        <div class="mb-4" data-student-slot-picker data-endpoint="{{ route('student.requests.open-times') }}" hidden>
            <div class="row g-3 align-items-end">
                <div class="col-md-4"><label class="form-label" for="open_times_date">Open times on</label><input type="date" id="open_times_date" form="open-times-form" min="{{ \App\Support\SchoolTime::today()->toDateString() }}" value="{{ $oldText('preferred_date', \App\Support\SchoolTime::today()->toDateString()) }}" class="form-control"></div>
                <div class="col-md-4"><label class="form-label" for="open_times_mode">Meeting mode</label><select id="open_times_mode" form="open-times-form" class="form-select"><option>Either</option><option>Face-to-face</option><option>Online</option></select></div>
                <div class="col-md-4"><button type="button" class="btn btn-outline-charcoal" data-open-times-load>Show open times</button></div>
            </div>
            <div class="mt-3" data-open-times-results hidden>
                <label class="form-label" for="open_times_slot">Open times · Philippine time</label>
                <select id="open_times_slot" form="open-times-form" class="form-select" aria-describedby="open_times_status" disabled><option value="">Select a time</option></select>
                <div class="action-row mt-3"><button type="button" class="btn btn-outline-charcoal" data-open-times-use disabled>Use selected time</button><button type="button" class="btn btn-outline-charcoal" data-open-times-clear disabled>Clear selection</button></div>
            </div>
            <div id="open_times_status" class="small mt-2" role="status" aria-live="polite" aria-atomic="true"></div>
        </div>
        <input type="hidden" id="preferred_slot_selection" name="preferred_slot_selection" value="" autocomplete="off">
        <div class="row g-3">
            <div class="col-md-4"><label class="form-label" for="preferred_date">Preferred date</label><input type="date" id="preferred_date" name="preferred_date" min="{{ \App\Support\SchoolTime::today()->toDateString() }}" value="{{ $oldText('preferred_date') }}" class="form-control"></div>
            <div class="col-md-4"><label class="form-label" for="preferred_time">Preferred start time</label><input type="time" id="preferred_time" name="preferred_time" value="{{ $oldText('preferred_time') }}" class="form-control"></div>
            <div class="col-md-4"><label class="form-label" for="preferred_mode">Preferred mode</label><select id="preferred_mode" name="preferred_mode" class="form-select">@foreach(['Either', 'Face-to-face', 'Online'] as $mode)<option @selected($oldText('preferred_mode', 'Either') === $mode)>{{ $mode }}</option>@endforeach</select></div>
        </div>
    </div>
    <div class="form-section"><div class="form-check"><input class="form-check-input" type="checkbox" value="1" id="privacy_acknowledgment" name="privacy_acknowledgment" @checked($oldText('privacy_acknowledgment') === '1') required><label class="form-check-label small" for="privacy_acknowledgment">I agree to review by authorized staff.</label></div></div>
    <div class="action-row mt-4"><button class="btn btn-charcoal">Submit and route request</button><a class="btn btn-outline-charcoal" href="{{ route('student.requests.index') }}">Cancel</a></div>
</form>
@endsection
@push('scripts')
<script type="module" src="{{ asset('js/student-open-times.js') }}"></script>
@endpush
