@extends('layouts.dashboard')
@section('title','Study-load verification - CONSULTA.AI')
@section('content')
<div class="page-heading"><h1>Study-load verification</h1><a class="btn btn-outline-secondary" href="{{ route('admin.academic.index', ['tab'=>'enrollments']) }}">Enrollments</a></div>
<div class="app-card"><div class="table-responsive"><table class="table app-table"><thead><tr><th>Student</th><th>Student ID</th><th>Academic term</th><th>Status</th><th></th></tr></thead><tbody>
@forelse($submissions as $submission)
<tr><td>{{ $submission->student?->name }}</td><td>{{ $submission->student?->institutional_id }}</td><td>{{ $submission->term?->term_name }}</td><td>{{ ['pending'=>'Pending verification','returned'=>'Returned for correction','approved'=>'Verified'][$submission->submission_status] ?? 'Submitted' }}</td><td><a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.study-load.submissions.show', $submission) }}" aria-label="Review {{ $submission->student?->name }}">Review</a></td></tr>
@empty<tr><td colspan="5" class="empty-state">No study loads have been submitted.</td></tr>@endforelse
</tbody></table></div>{{ $submissions->links() }}</div>
@endsection
