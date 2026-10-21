@php
    $canVerify = $enrollmentTerm && $enrollmentTerm->is_active && $enrollmentTerm->start_date->toDateString() <= \App\Support\SchoolTime::today()->toDateString() && $enrollmentTerm->end_date->toDateString() >= \App\Support\SchoolTime::today()->toDateString();
    $enrollmentValue = static function ($key, $default = '') { $value = old($key, $default); return is_scalar($value) ? (string)$value : ''; };
    $selectedInput = old('class_offering_ids', $editing?->items->where('enrollment_status', 'enrolled')->pluck('class_offering_id')->all() ?? []);
    $selectedClasses = is_array($selectedInput) ? array_map('strval', array_filter($selectedInput, 'is_scalar')) : [];
@endphp
<div class="mb-3"><a class="btn btn-outline-charcoal" href="{{ route('admin.academic.import') }}">Import a study load</a> <a class="btn btn-outline-secondary" href="{{ route('admin.study-load.submissions.index') }}">Review submitted study loads</a></div>
<div class="row g-4">
    <div class="col-xl-5">
        <form method="POST" action="{{ $editing ? route('admin.academic.enrollments.update', $editing) : route('admin.academic.enrollments.store') }}" class="app-card">
            @csrf @if($editing) @method('PATCH') @endif
            <input type="hidden" name="enrollment_revision" value="{{ $enrollmentValue('enrollment_revision', $editing?->enrollment_revision ?? 0) }}">
            <div class="section-title"><h2>{{ $editing ? 'Edit enrollment' : 'Verify enrollment' }}</h2></div>
            <div class="mb-3"><label class="form-label">Academic term</label><div class="form-control-plaintext">{{ $enrollmentTerm?->term_name ?? 'No term available' }}</div><input type="hidden" name="academic_term_id" value="{{ $termId }}"></div>
            @if(!$canVerify)<div class="alert alert-warning">Enrollment changes require the current active term.</div>@endif
            <fieldset @disabled(!$canVerify)>
                <div class="mb-3"><label for="enrollment-student" class="form-label">Student</label>
                    @if($editing)
                        <input id="enrollment-student" class="form-control" value="{{ $editing->student?->name ?? 'Unavailable account' }} · {{ $editing->student?->institutional_id }}" readonly>
                        <input type="hidden" name="student_user_id" value="{{ $editing->student_user_id }}">
                    @else
                        <select id="enrollment-student" name="student_user_id" class="form-select" required><option value="">Select student</option>@foreach($students as $student)<option value="{{ $student->id }}" @selected($enrollmentValue('student_user_id') === (string)$student->id)>{{ $student->name }} · {{ $student->institutional_id }}</option>@endforeach</select>
                    @endif
                </div>
                <div class="row g-2 mb-3"><div class="col-sm-6"><label for="enrollment-program" class="form-label">Program code</label><input id="enrollment-program" name="program_code" value="{{ $enrollmentValue('program_code', $editing?->program_code) }}" class="form-control" maxlength="30" required></div><div class="col-sm-6"><label for="enrollment-year" class="form-label">Year level</label><input id="enrollment-year" name="year_level" value="{{ $enrollmentValue('year_level', $editing?->year_level) }}" class="form-control" maxlength="30" required></div></div>
                <div class="mb-3"><label for="enrollment-program-name" class="form-label">Program name</label><input id="enrollment-program-name" name="program_name" value="{{ $enrollmentValue('program_name', $editing?->program_name) }}" class="form-control" maxlength="255" required></div>
                <div class="mb-3"><label for="enrollment-section" class="form-label">Section</label><input id="enrollment-section" name="section_code" value="{{ $enrollmentValue('section_code', $editing?->section_code) }}" class="form-control" maxlength="30"></div>
                <fieldset class="mb-3"><legend class="form-label">Enrolled classes</legend>
                    @forelse($enrollmentOfferings as $offering)
                        <div class="form-check py-2 border-bottom"><input class="form-check-input" type="checkbox" name="class_offering_ids[]" value="{{ $offering->id }}" id="enrollment-class-{{ $offering->id }}" @checked(in_array((string)$offering->id, $selectedClasses, true))><label class="form-check-label" for="enrollment-class-{{ $offering->id }}"><strong>{{ $offering->edp_code }} · {{ $offering->subject->subject_code }}</strong><br><small>{{ $offering->section_code }}</small>@include('proposal.partials.class-meeting-list', ['offering' => $offering])</label></div>
                    @empty<div class="empty-state">No active classes in this term.</div>@endforelse
                </fieldset>
                <div class="mb-3"><label for="enrollment-source" class="form-label">Verification source / reference</label><input id="enrollment-source" name="source_reference" value="{{ $enrollmentValue('source_reference', $editing?->source_reference) }}" class="form-control" maxlength="255" required></div>
                <div class="form-check mb-3"><input id="enrollment-verified" name="verified" type="checkbox" value="1" class="form-check-input" required><label for="enrollment-verified" class="form-check-label">I verified these records against the institutional source.</label></div>
                <button class="btn btn-charcoal">Save verified enrollment</button>
            </fieldset>
            @if($editing)<a class="btn btn-outline-charcoal mt-2" href="{{ route('admin.academic.index', ['tab' => 'enrollments', 'term_id' => $termId]) }}">Cancel</a>@endif
        </form>
        @if($editing)
            <div class="app-card mt-4"><div class="section-title"><h2>Enrollment record</h2></div><div class="table-responsive"><table class="table"><thead><tr><th>Class</th><th>Status</th></tr></thead><tbody>@foreach($editing->items as $item)<tr><td>{{ $item->classOffering?->edp_code }} · {{ $item->classOffering?->subject?->subject_code }}</td><td>{{ ucfirst($item->enrollment_status) }}</td></tr>@endforeach</tbody></table></div></div>
        @endif
    </div>
    <div class="col-xl-7"><div class="app-card">
        <div class="section-title"><h2>Enrollments</h2><span class="status-badge">{{ $rows->total() }} records</span></div>
        <form method="GET" class="row g-2 mb-3"><input type="hidden" name="tab" value="enrollments"><div class="col-md-5"><label for="enrollment-filter-term" class="visually-hidden">Academic term</label><select id="enrollment-filter-term" name="term_id" class="form-select">@foreach($terms as $term)<option value="{{ $term->id }}" @selected((string)$termId === (string)$term->id)>{{ $term->term_name }}</option>@endforeach</select></div><div class="col-md-5"><label for="enrollment-search" class="visually-hidden">Student name or ID</label><input id="enrollment-search" name="search" value="{{ $search }}" class="form-control" maxlength="100" placeholder="Student name or ID"></div><div class="col-md-2 d-grid"><button class="btn btn-outline-charcoal">Filter</button></div></form>
        <div class="table-responsive"><table class="table align-middle"><thead><tr><th scope="col">Student</th><th scope="col">Program</th><th scope="col">Classes</th><th scope="col">Verification</th><th scope="col">Action</th></tr></thead><tbody>
            @forelse($rows as $row)<tr><td><strong>{{ $row->student?->name ?? 'Unavailable account' }}</strong><br><small>{{ $row->student?->institutional_id }}</small></td><td>{{ $row->program_code }}<br><small>{{ $row->year_level }} · {{ $row->section_code }}</small></td><td>{{ $row->enrolled_items_count }}</td><td>@if($row->verified_at && $row->enrollment_status === 'officially_enrolled')<span class="status-badge status-active">Verified</span><br><small>{{ \App\Support\SchoolTime::display($row->verified_at, 'M j, Y') }}</small>@else<span class="status-badge">Unverified</span>@endif</td><td><a class="btn btn-sm btn-outline-charcoal" href="{{ route('admin.academic.index', ['tab' => 'enrollments', 'edit' => $row->id]) }}" aria-label="Edit enrollment for {{ $row->student?->name }}">Edit</a></td></tr>@empty<tr><td colspan="5"><div class="empty-state">No matching enrollments.</div></td></tr>@endforelse
        </tbody></table></div>
        @if($rows->hasPages())<nav class="action-row mt-3" aria-label="Enrollment pages">@if($rows->previousPageUrl())<a class="btn btn-sm btn-outline-charcoal" href="{{ $rows->previousPageUrl() }}">Previous</a>@endif<span>Page {{ $rows->currentPage() }} of {{ $rows->lastPage() }}</span>@if($rows->nextPageUrl())<a class="btn btn-sm btn-outline-charcoal" href="{{ $rows->nextPageUrl() }}">Next</a>@endif</nav>@endif
    </div></div>
</div>
