@extends('layouts.dashboard')
@section('title', 'Academic routing data - CONSULTA.AI')
@section('content')
<div class="page-heading"><div><h1>Academic routing data</h1><span class="small text-muted">Philippine time (UTC+8)</span></div></div>
<nav class="action-row mb-4" aria-label="Academic records">
    @foreach(['offerings' => 'Classes & instructors', 'subjects' => 'Subjects', 'terms' => 'Academic terms', 'enrollments' => 'Enrollments'] as $key => $label)
        <a class="btn {{ $tab === $key ? 'btn-charcoal' : 'btn-outline-charcoal' }}" href="{{ route('admin.academic.index', ['tab' => $key]) }}" @if($tab === $key) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
    <a class="btn btn-outline-charcoal" href="{{ route('admin.intake.index') }}">Intake recipients</a>
</nav>
@if($tab === 'enrollments')
    @include('proposal.academic-enrollments')
@else
<div class="row g-4">
    <div class="col-xl-4">
        @if($tab === 'terms')
        <form method="POST" action="{{ $editing ? route('admin.academic.terms.update', $editing) : route('admin.academic.terms.store') }}" class="app-card">
            @csrf @if($editing) @method('PATCH') @endif
            <div class="section-title"><h2>{{ $editing ? 'Edit term' : 'New term' }}</h2></div>
            <div class="mb-3"><label for="term-name" class="form-label">Term name</label><input id="term-name" name="term_name" value="{{ old('term_name', $editing?->term_name) }}" class="form-control" maxlength="255" required></div>
            <div class="mb-3"><label for="academic-year" class="form-label">Academic year</label><input id="academic-year" name="academic_year" value="{{ old('academic_year', $editing?->academic_year ?? now()->year.'-'.(now()->year + 1)) }}" class="form-control" pattern="[0-9]{4}-[0-9]{4}" maxlength="9" placeholder="2026-2027" @readonly($termIdentityLocked) required></div>
            <div class="mb-3"><label for="semester" class="form-label">Semester</label><select id="semester" name="semester" class="form-select" @disabled($termIdentityLocked) required>@foreach(['First Semester', 'Second Semester', 'Summer'] as $semester)<option @selected(old('semester', $editing?->semester) === $semester)>{{ $semester }}</option>@endforeach</select>@if($termIdentityLocked)<input type="hidden" name="semester" value="{{ $editing->semester }}">@endif</div>
            <div class="row g-2 mb-3"><div class="col-sm-6"><label for="term-start" class="form-label">Starts</label><input type="date" id="term-start" name="start_date" value="{{ old('start_date', $editing?->start_date?->format('Y-m-d')) }}" class="form-control" required></div><div class="col-sm-6"><label for="term-end" class="form-label">Ends</label><input type="date" id="term-end" name="end_date" value="{{ old('end_date', $editing?->end_date?->format('Y-m-d')) }}" class="form-control" required></div></div>
            <div class="form-check mb-3"><input type="hidden" name="is_active" value="0"><input id="current-term" name="is_active" type="checkbox" value="1" class="form-check-input" @checked(old('is_active', $editing?->is_active ?? false))><label for="current-term" class="form-check-label">Make current term</label></div>
            <div class="action-row"><button class="btn btn-charcoal">Save term</button>@if($editing)<a class="btn btn-outline-charcoal" href="{{ route('admin.academic.index', ['tab' => 'terms']) }}">Cancel</a>@endif</div>
        </form>
        @elseif($tab === 'subjects')
        <form method="POST" action="{{ $editing ? route('admin.academic.subjects.update', $editing) : route('admin.academic.subjects.store') }}" class="app-card">
            @csrf @if($editing) @method('PATCH') @endif
            <div class="section-title"><h2>{{ $editing ? 'Edit subject' : 'New subject' }}</h2></div>
            <div class="mb-3"><label for="subject-code" class="form-label">Subject code</label><input id="subject-code" name="subject_code" value="{{ old('subject_code', $editing?->subject_code) }}" class="form-control" maxlength="30" @readonly($subjectCodeLocked) required></div>
            <div class="mb-3"><label for="subject-title" class="form-label">Subject title</label><input id="subject-title" name="subject_title" value="{{ old('subject_title', $editing?->subject_title) }}" class="form-control" maxlength="255" required></div>
            <div class="row g-2 mb-3"><div class="col-sm-5"><label for="subject-units" class="form-label">Units</label><input id="subject-units" type="number" name="units" value="{{ old('units', $editing?->units ?? 3) }}" class="form-control" min="0" max="99.9" step="0.1" required></div><div class="col-sm-7"><label for="subject-active" class="form-label">Status</label><select id="subject-active" name="is_active" class="form-select"><option value="1" @selected(old('is_active', $editing?->is_active ?? true))>Active</option><option value="0" @selected(!old('is_active', $editing?->is_active ?? true))>Inactive</option></select></div></div>
            <div class="action-row"><button class="btn btn-charcoal">Save subject</button>@if($editing)<a class="btn btn-outline-charcoal" href="{{ route('admin.academic.index', ['tab' => 'subjects']) }}">Cancel</a>@endif</div>
        </form>
        @else
        <form method="POST" action="{{ $editing ? route('admin.academic.offerings.update', $editing) : route('admin.academic.offerings.store') }}" class="app-card">
            @csrf @if($editing) @method('PATCH') @endif
            <div class="section-title"><h2>{{ $editing ? 'Edit class' : 'New class' }}</h2></div>
            <div class="mb-3"><label for="offering-term" class="form-label">Academic term</label><select id="offering-term" name="academic_term_id" class="form-select" @disabled($identityLocked) required><option value="">Select term</option>@foreach($terms as $term)<option value="{{ $term->id }}" @selected((string)old('academic_term_id', $editing?->academic_term_id ?? $termId) === (string)$term->id)>{{ $term->term_name }}</option>@endforeach</select>@if($identityLocked)<input type="hidden" name="academic_term_id" value="{{ $editing->academic_term_id }}">@endif</div>
            <div class="mb-3"><label for="offering-subject" class="form-label">Subject</label><select id="offering-subject" name="subject_id" class="form-select" @disabled($identityLocked) required><option value="">Select subject</option>@foreach($subjects as $subject)<option value="{{ $subject->id }}" @selected((string)old('subject_id', $editing?->subject_id) === (string)$subject->id)>{{ $subject->subject_code }} · {{ $subject->subject_title }}{{ $subject->is_active ? '' : ' (Inactive)' }}</option>@endforeach</select>@if($identityLocked)<input type="hidden" name="subject_id" value="{{ $editing->subject_id }}">@endif</div>
            <div class="mb-3"><label for="edp-code" class="form-label">EDP code</label><input id="edp-code" name="edp_code" value="{{ old('edp_code', $editing?->edp_code) }}" class="form-control" maxlength="50" @readonly($identityLocked) required></div>
            <div class="row g-2 mb-3"><div class="col-sm-6"><label for="program-code" class="form-label">Program</label><input id="program-code" name="program_code" value="{{ old('program_code', $editing?->program_code) }}" class="form-control" maxlength="30"></div><div class="col-sm-6"><label for="section-code" class="form-label">Section</label><input id="section-code" name="section_code" value="{{ old('section_code', $editing?->section_code) }}" class="form-control" maxlength="30"></div></div>
            <div class="mb-3"><label for="class-day" class="form-label">Class day</label><select id="class-day" name="day_of_week" class="form-select" required><option value="">Select day</option>@foreach($days as $day)<option @selected(old('day_of_week', $editing?->day_of_week) === $day)>{{ $day }}</option>@endforeach</select></div>
            <div class="row g-2 mb-3"><div class="col-sm-6"><label for="class-start" class="form-label">Start time</label><input id="class-start" type="time" name="start_time" value="{{ old('start_time', $editing ? substr($editing->start_time, 0, 5) : '') }}" class="form-control" required></div><div class="col-sm-6"><label for="class-end" class="form-label">End time</label><input id="class-end" type="time" name="end_time" value="{{ old('end_time', $editing ? substr($editing->end_time, 0, 5) : '') }}" class="form-control" required></div></div>
            <div class="mb-3"><label for="class-room" class="form-label">Room or meeting link</label><input id="class-room" name="room_or_link" value="{{ old('room_or_link', $editing?->room_or_link) }}" class="form-control" maxlength="255"></div>
            <div class="row g-2 mb-3"><div class="col-sm-6"><label for="class-mode" class="form-label">Mode</label><select id="class-mode" name="delivery_mode" class="form-select">@foreach(['Face-to-face', 'Online', 'Hybrid'] as $mode)<option @selected(old('delivery_mode', $editing?->delivery_mode) === $mode)>{{ $mode }}</option>@endforeach</select></div><div class="col-sm-6"><label for="class-status" class="form-label">Status</label><select id="class-status" name="status" class="form-select">@foreach(['active', 'inactive'] as $status)<option value="{{ $status }}" @selected(old('status', $editing?->status) === $status)>{{ ucfirst($status) }}</option>@endforeach</select></div></div>
            <div class="action-row"><button class="btn btn-charcoal">Save class</button>@if($editing)<a class="btn btn-outline-charcoal" href="{{ route('admin.academic.index', ['term_id' => $termId]) }}">Cancel</a>@endif</div>
        </form>
        @if($editing)
        @php($currentAssignment = $editing->facultyAssignments->firstWhere('is_active', true))
        <form method="POST" action="{{ route('admin.academic.offerings.instructor', $editing) }}" class="app-card mt-4">
            @csrf @method('PUT')
            <div class="section-title"><h2>Instructor assignment</h2></div>
            <div class="mb-3"><label for="class-instructor" class="form-label">Faculty member</label><select id="class-instructor" name="faculty_user_id" class="form-select"><option value="">Unassigned</option>@if($currentAssignment && !$faculty->contains('id', $currentAssignment->faculty_user_id))<option value="{{ $currentAssignment->faculty_user_id }}" selected disabled>{{ $currentAssignment->faculty?->name ?? 'Unavailable account' }} (Inactive)</option>@endif @foreach($faculty as $member)<option value="{{ $member->id }}" @selected((string)old('faculty_user_id', $currentAssignment?->faculty_user_id) === (string)$member->id)>{{ $member->name }} · {{ $member->institutional_id }}</option>@endforeach</select></div>
            <button class="btn btn-charcoal">Save instructor</button>
            @if($editing->facultyAssignments->isNotEmpty())<div class="mt-4"><h3 class="h6">Assignment records</h3><ul class="list-unstyled mb-0">@foreach($editing->facultyAssignments->sortByDesc('updated_at') as $assignment)<li class="py-2 border-top"><span>{{ $assignment->faculty?->name ?? 'Unavailable account' }}</span> <span class="status-badge {{ $assignment->is_active ? 'status-active' : 'status-inactive' }}">{{ $assignment->is_active ? 'Current' : 'Previous' }}</span></li>@endforeach</ul></div>@endif
        </form>
        @endif
        @endif
    </div>
    <div class="col-xl-8"><div class="app-card">
        <div class="section-title"><h2>{{ ['terms' => 'Academic terms', 'subjects' => 'Subject catalog', 'offerings' => 'Class offerings'][$tab] }}</h2><span class="status-badge">{{ $rows->total() }} records</span></div>
        @if($tab !== 'terms')
        <form method="GET" class="row g-2 mb-3">
            <input type="hidden" name="tab" value="{{ $tab }}">
            @if($tab === 'offerings')<div class="col-md-5"><label for="filter-term" class="visually-hidden">Filter by term</label><select id="filter-term" name="term_id" class="form-select">@foreach($terms as $term)<option value="{{ $term->id }}" @selected((string)$termId === (string)$term->id)>{{ $term->term_name }}</option>@endforeach</select></div>@endif
            <div class="{{ $tab === 'offerings' ? 'col-md-5' : 'col-md-10' }}"><label for="academic-search" class="visually-hidden">Search {{ $tab === 'offerings' ? 'EDP, subject or section' : 'subjects' }}</label><input id="academic-search" name="search" value="{{ $search }}" class="form-control" maxlength="100" placeholder="{{ $tab === 'offerings' ? 'EDP, subject or section' : 'Subject code or title' }}"></div><div class="col-md-2 d-grid"><button class="btn btn-outline-charcoal">Filter</button></div>
        </form>
        @endif
        <div class="table-responsive"><table class="table align-middle">
            @if($tab === 'terms')
            <thead><tr><th scope="col">Term</th><th scope="col">Dates</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead><tbody>
                @forelse($rows as $row)<tr><td><strong>{{ $row->term_name }}</strong><br><small>{{ $row->academic_year }} · {{ $row->semester }}</small></td><td>{{ $row->start_date->format('M j, Y') }}<br>{{ $row->end_date->format('M j, Y') }}</td><td><span class="status-badge {{ $row->is_active ? 'status-active' : 'status-inactive' }}">{{ $row->is_active ? 'Current' : 'Inactive' }}</span></td><td><a class="btn btn-sm btn-outline-charcoal" href="{{ route('admin.academic.index', ['tab' => $tab, 'edit' => $row->id]) }}" aria-label="Edit {{ $row->term_name }}">Edit</a></td></tr>@empty<tr><td colspan="4"><div class="empty-state"><strong>No academic terms</strong></div></td></tr>@endforelse
            @elseif($tab === 'subjects')
            <thead><tr><th scope="col">Subject</th><th scope="col">Units</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead><tbody>
                @forelse($rows as $row)<tr><td><strong>{{ $row->subject_code }}</strong><br><small>{{ $row->subject_title }}</small></td><td>{{ $row->units }}</td><td><span class="status-badge {{ $row->is_active ? 'status-active' : 'status-inactive' }}">{{ $row->is_active ? 'Active' : 'Inactive' }}</span></td><td><a class="btn btn-sm btn-outline-charcoal" href="{{ route('admin.academic.index', ['tab' => $tab, 'edit' => $row->id]) }}" aria-label="Edit {{ $row->subject_code }}">Edit</a></td></tr>@empty<tr><td colspan="4"><div class="empty-state"><strong>No matching subjects</strong></div></td></tr>@endforelse
            @else
            <thead><tr><th scope="col">Class</th><th scope="col">Schedule</th><th scope="col">Instructor</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead><tbody>
                @forelse($rows as $row)<tr><td><strong>{{ $row->edp_code }}</strong><br><small>{{ $row->subject->subject_code }} · {{ $row->program_code }} {{ $row->section_code }}</small></td><td>{{ $row->day_of_week }}<br><small>{{ substr($row->start_time, 0, 5) }}–{{ substr($row->end_time, 0, 5) }}</small></td><td>@if($row->activeFacultyAssignment?->faculty){{ $row->activeFacultyAssignment->faculty->name }}@if($row->activeFacultyAssignment->faculty->account_status !== 'active')<br><span class="status-badge status-inactive">Inactive account</span>@endif @else<span class="status-badge status-inactive">Unassigned</span>@endif</td><td><span class="status-badge {{ $row->status === 'active' ? 'status-active' : 'status-inactive' }}">{{ ucfirst($row->status) }}</span></td><td><a class="btn btn-sm btn-outline-charcoal" href="{{ route('admin.academic.index', ['tab' => $tab, 'term_id' => $termId, 'edit' => $row->id]) }}" aria-label="Edit {{ $row->edp_code }}">Edit</a></td></tr>@empty<tr><td colspan="5"><div class="empty-state"><strong>No matching class offerings</strong></div></td></tr>@endforelse
            @endif
            </tbody>
        </table></div>
        @if($rows->hasPages())<nav class="action-row mt-3" aria-label="Academic record pages">@if($rows->previousPageUrl())<a class="btn btn-sm btn-outline-charcoal" href="{{ $rows->previousPageUrl() }}">Previous</a>@endif<span>Page {{ $rows->currentPage() }} of {{ $rows->lastPage() }}</span>@if($rows->nextPageUrl())<a class="btn btn-sm btn-outline-charcoal" href="{{ $rows->nextPageUrl() }}">Next</a>@endif</nav>@endif
    </div></div>
</div>
@endif
@endsection
