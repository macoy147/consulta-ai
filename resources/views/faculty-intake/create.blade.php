@extends('layouts.dashboard')
@section('title', 'Initiate consultation - CONSULTA.AI')
@section('content')
<div class="page-heading"><div><h1>Initiate consultation</h1></div><a class="btn btn-outline-charcoal" href="{{ route('faculty.queue.index') }}">Back to queue</a></div>
<section class="app-card">
    <form method="GET" action="{{ route('faculty.requests.create') }}" class="row g-3 mb-4">
        <div class="col-md-3"><label for="intake-context" class="form-label">Academic context</label><select id="intake-context" name="context" class="form-select"><option value="class" @selected($context === 'class')>My class</option>@if($contexts['advising_available'])<option value="advising" @selected($context === 'advising')>My assigned advisees</option>@endif</select></div>
        <div class="col-md-5"><label for="intake-class" class="form-label">Class</label><select id="intake-class" name="class_offering_id" class="form-select"><option value="">Select a class</option>@foreach($contexts['classes'] as $class)<option value="{{ $class['id'] }}" @selected($classId === $class['id'])>{{ $class['subject_code'] }} · {{ $class['subject_title'] }} · EDP {{ $class['edp_code'] }}</option>@endforeach</select></div>
        <div class="col-md-4"><label for="intake-search" class="form-label">Student name or ID</label><input id="intake-search" name="search" class="form-control" maxlength="100" value="{{ $search }}"></div>
        <div class="col-12"><button class="btn btn-charcoal">Find eligible students</button></div>
    </form>
    <div class="section-title"><h2>{{ $context === 'advising' ? 'Assigned advisees' : 'Enrolled students' }}</h2></div>
    @if($students)
    <div class="table-responsive"><table class="table app-table"><thead><tr><th>Student</th><th>Institutional ID</th><th><span class="visually-hidden">Action</span></th></tr></thead><tbody>
        @forelse($students as $student)<tr><td>{{ $student->name }}</td><td>{{ $student->institutional_id }}</td><td class="text-end"><a class="btn btn-outline-charcoal btn-sm" href="{{ route('faculty.requests.selection', ['context' => $context, 'student_id' => $student->id, 'study_load_item_id' => $student->study_load_item_id]) }}">Select<span class="visually-hidden"> {{ $student->name }}</span></a></td></tr>
        @empty<tr><td colspan="3" class="text-muted">No eligible students found.</td></tr>@endforelse
    </tbody></table></div>
    {{ $students->links() }}
    @else<p class="text-muted mb-0">Select a current class or assigned advisees.</p>@endif
</section>
@endsection
