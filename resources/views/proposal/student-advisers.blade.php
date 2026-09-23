@extends('layouts.dashboard')
@section('title', 'Student advisers - CONSULTA.AI')
@section('content')
@php
    $inputValue = static function ($key, $default = '') { $value = old($key, $default); return is_scalar($value) ? (string) $value : ''; };
@endphp
<div class="page-heading"><div><h1>Student advisers</h1></div></div>
<nav class="action-row mb-4" aria-label="Academic records">
    @foreach(['offerings' => 'Classes & instructors', 'subjects' => 'Subjects', 'terms' => 'Academic terms', 'enrollments' => 'Enrollments'] as $key => $label)
        <a class="btn btn-outline-charcoal" href="{{ route('admin.academic.index', ['tab' => $key]) }}">{{ $label }}</a>
    @endforeach
    <a class="btn btn-outline-charcoal" href="{{ route('admin.intake.index') }}">Intake recipients</a>
    <a class="btn btn-charcoal" href="{{ route('admin.advisers.index') }}" aria-current="page">Student advisers</a>
</nav>
<div class="app-card mb-4">
    <form method="GET" class="row g-3 align-items-end" data-adviser-filters>
        <div class="col-md-5"><label for="adviser-term" class="form-label">Academic term</label><select id="adviser-term" name="term_id" class="form-select" required>
            @forelse($terms as $choice)<option value="{{ $choice->id }}" @selected($term?->id === $choice->id)>{{ $choice->term_name }}</option>@empty<option value="">No academic terms</option>@endforelse
        </select></div>
        <div class="col-md-5"><label for="adviser-student" class="form-label">Student</label><select id="adviser-student" name="student_id" class="form-select"><option value="">Select student</option>
            @if($student && !$students->contains('id', $student->id))<option value="{{ $student->id }}" selected>{{ $student->name }} · {{ $student->institutional_id }} (Unavailable)</option>@endif
            @foreach($students as $choice)<option value="{{ $choice->id }}" @selected($student?->id === $choice->id)>{{ $choice->name }} · {{ $choice->institutional_id }}</option>@endforeach
        </select></div>
        <div class="col-md-2 d-grid"><button class="btn btn-outline-charcoal">Open record</button></div>
    </form>
</div>
@if(!$canEdit)<div class="alert alert-warning">Adviser changes require the current active academic term.</div>@endif
@if(!$channelEnabled)<div class="alert alert-warning">Faculty intake is unavailable. <a href="{{ route('admin.intake.index') }}">Review intake recipients</a></div>@endif
<div class="row g-4">
    <div class="col-xl-5"><section class="app-card">
        <div class="section-title"><h2>{{ $assignment ? 'Adviser assignment' : 'Assign adviser' }}</h2></div>
        @if($student && $term)
            <p class="fw-semibold">{{ $student->name }}<br><span class="small text-muted">{{ $student->institutional_id }} · {{ $term->term_name }}</span></p>
            @if(!$studentAvailable)<div class="alert alert-warning">This student is unavailable. Only an existing assignment can be cleared.</div>@endif
            <form id="student-adviser-form" method="POST" action="{{ route('admin.advisers.save', ['student' => $student->id, 'term' => $term->id]) }}">
                @csrf
                <input type="hidden" name="revision" value="{{ $inputValue('revision', $assignment?->revision ?? 0) }}">
                <fieldset @disabled(!$canEdit || (!$studentAvailable && !$assignment))>
                    <div class="mb-3"><label for="adviser-mode" class="form-label">Assignment mode</label><select id="adviser-mode" name="mode" class="form-select" required>
                        <option value="assigned" @selected($inputValue('mode', $assignment?->mode ?? 'assigned') === 'assigned') @disabled(!$studentAvailable)>Designated adviser</option>
                        <option value="global_default" @selected($inputValue('mode', $assignment?->mode ?? 'assigned') === 'global_default')>Use global recipient</option>
                    </select></div>
                    <div class="mb-3"><label for="adviser-faculty" class="form-label">Designated adviser</label><select id="adviser-faculty" name="faculty_user_id" class="form-select"><option value="">Select Faculty</option>
                        @if($assignment?->mode === 'assigned' && !$faculty->contains('id', $assignment->faculty_user_id))<option value="{{ $assignment->faculty_user_id }}" selected disabled>{{ $assignment->faculty?->name ?? 'Deleted account' }} (Unavailable)</option>@endif
                        @foreach($faculty as $choice)<option value="{{ $choice->id }}" @selected($inputValue('faculty_user_id', $assignment?->faculty_user_id) === (string) $choice->id)>{{ $choice->name }} · {{ $choice->institutional_id }}</option>@endforeach
                    </select></div>
                    <button class="btn btn-charcoal" data-adviser-save>Save adviser</button>
                </fieldset>
            </form>
            @if($assignment)<p class="small text-muted mt-3 mb-0">Updated by {{ $assignment->updatedBy?->name ?? 'Unavailable account' }} · {{ \App\Support\SchoolTime::display($assignment->updated_at) }}</p>@endif
        @else<div class="empty-state">Select a student and academic term.</div>@endif
    </section></div>
    <div class="col-xl-7"><section class="app-card">
        <div class="section-title"><h2>Adviser records</h2><span class="status-badge">{{ $rows->total() }} records</span></div>
        <form method="GET" class="d-flex gap-2 mb-3"><input type="hidden" name="term_id" value="{{ $term?->id }}"><label for="adviser-search" class="visually-hidden">Student name or ID</label><input id="adviser-search" name="search" value="{{ $search }}" class="form-control" placeholder="Student name or ID" maxlength="100"><button class="btn btn-outline-charcoal">Search</button></form>
        <div class="table-responsive"><table class="table align-middle"><thead><tr><th scope="col">Student</th><th scope="col">Adviser</th><th scope="col">Action</th></tr></thead><tbody>
            @forelse($rows as $row)
                @php($available = $row->faculty && !$row->faculty->trashed() && $row->faculty->isFaculty() && $row->faculty->account_status === 'active')
                <tr data-adviser-row data-student-id="{{ $row->student_user_id }}" data-term-id="{{ $row->academic_term_id }}"><td><strong>{{ $row->student?->name ?? 'Unavailable account' }}</strong><br><small>{{ $row->student?->institutional_id }}</small></td><td>
                    @if($row->mode === 'global_default')<span class="status-badge">Global recipient</span>
                    @else{{ $row->faculty?->name ?? 'Deleted account' }}@if(!$available)<br><span class="status-badge status-inactive">Unavailable</span>@endif @endif
                </td><td><a class="btn btn-sm btn-outline-charcoal" href="{{ route('admin.advisers.index', ['student_id' => $row->student_user_id, 'term_id' => $row->academic_term_id]) }}" aria-label="View adviser for {{ $row->student?->name }}">View</a></td></tr>
            @empty<tr><td colspan="3"><div class="empty-state">No matching adviser records.</div></td></tr>@endforelse
        </tbody></table></div>
        @if($rows->hasPages())<nav class="action-row mt-3" aria-label="Adviser record pages">@if($rows->previousPageUrl())<a class="btn btn-sm btn-outline-charcoal" href="{{ $rows->previousPageUrl() }}">Previous</a>@endif<span>Page {{ $rows->currentPage() }} of {{ $rows->lastPage() }}</span>@if($rows->nextPageUrl())<a class="btn btn-sm btn-outline-charcoal" href="{{ $rows->nextPageUrl() }}">Next</a>@endif</nav>@endif
    </section></div>
</div>
@endsection
