@extends('layouts.dashboard')
@section('title', 'Initiate consultation - CONSULTA.AI')
@section('content')
@php($restore = old('_faculty_intake_scope') === $inputScope)
<div class="page-heading"><div><h1>Initiate consultation</h1></div><a class="btn btn-outline-charcoal" href="{{ route('faculty.requests.create', ['context' => $selection['context'], 'class_offering_id' => $selection['class_offering_id']]) }}">Change student</a></div>
<form method="POST" action="{{ route('faculty.requests.store') }}" class="app-card" id="faculty-intake-form">@csrf
    <input type="hidden" name="student_id" value="{{ $selection['student_id'] }}"><input type="hidden" name="context" value="{{ $selection['context'] }}"><input type="hidden" name="context_version" value="{{ $selection['context_version'] }}">
    @if($selection['study_load_item_id'])<input type="hidden" name="study_load_item_id" value="{{ $selection['study_load_item_id'] }}">@endif
    <div class="detail-grid mb-4"><div class="detail-item"><span>Student</span><strong>{{ $selection['student_name'] }}</strong></div><div class="detail-item"><span>Institutional ID</span><strong>{{ $selection['institutional_id'] }}</strong></div><div class="detail-item"><span>Program / year</span><strong>{{ $selection['program_code'] }} · {{ $selection['year_level'] }}</strong></div><div class="detail-item"><span>Academic context</span><strong>{{ $selection['context_label'] }}</strong></div></div>
    <div class="form-section"><div class="form-section-title">Faculty concern</div><div class="mb-3"><label for="intake-title" class="form-label">Short title</label><input id="intake-title" name="concern_title" class="form-control" minlength="5" maxlength="180" value="{{ $restore ? old('concern_title') : '' }}" required></div><div class="mb-3"><label for="intake-description" class="form-label">Concern details</label><textarea id="intake-description" name="concern_description" class="form-control" rows="7" minlength="15" maxlength="3000" required>{{ $restore ? old('concern_description') : '' }}</textarea></div></div>
    <div class="form-section"><div class="form-check"><input id="student-visibility" name="student_visibility_acknowledgment" type="checkbox" class="form-check-input" value="1" @checked($restore && old('student_visibility_acknowledgment')) required><label for="student-visibility" class="form-check-label">I confirm this academic concern may be shared with the student.</label></div></div>
    <div class="action-row mt-4"><button class="btn btn-charcoal">Initiate consultation</button><a class="btn btn-outline-charcoal" href="{{ route('faculty.queue.index') }}">Cancel</a></div>
</form>
@endsection
