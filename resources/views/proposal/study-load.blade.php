@extends('layouts.dashboard')
@section('title','Study load - CONSULTA.AI')
@section('content')
<div class="page-heading"><div><h1>Study load</h1><span class="small text-muted">Philippine time (UTC+8)</span></div><a class="btn btn-primary" href="{{ route('student.study-load.ocr') }}">Read a study load</a></div>
@if($draftError ?? null)<div class="alert alert-warning">{{ $draftError }}</div>@endif
@php
    $alreadyVerified = $draft && $submissions->contains(fn ($entry) => $entry->submission_status === 'approved' && ($entry->verification_submission['draft'] ?? null) === $draft);
    $today = \App\Support\SchoolTime::today()->toDateString();
    $pendingCurrent = $submissions->contains(fn ($entry) => $entry->submission_status === 'pending' && $entry->term?->is_active && $entry->term->start_date->toDateString() <= $today && $entry->term->end_date->toDateString() >= $today);
@endphp
@if($draft && !$alreadyVerified)
<section class="app-card mb-4" aria-labelledby="saved-draft-title">
<div class="section-title"><h2 id="saved-draft-title">Saved draft</h2><span class="status-badge">Unverified</span></div>
@include('proposal.partials.study-load-draft-details', ['draft'=>$draft])
<a class="btn btn-outline-secondary mb-3" href="{{ route('student.study-load.ocr') }}">Edit draft</a>
@if($pendingCurrent)
<div class="alert alert-info mb-0">A study load is awaiting verification. Changes to this draft do not change the submitted copy.</div>
@elseif($draft['is_sample'] ?? false)
<div class="alert alert-warning mb-0">Sample documents cannot be submitted for verification.</div>
@elseif($draft['truncated'] ?? false)
<div class="alert alert-warning mb-0">The document is incomplete. Read the complete study load before submitting.</div>
@else
<form method="POST" action="{{ route('student.study-load.submissions.store') }}" enctype="multipart/form-data">
@csrf<input type="hidden" name="draft_revision" value="{{ $draftRevision }}">
<div class="mb-3"><label for="study-load-document" class="form-label">Original study-load document</label><input id="study-load-document" class="form-control" type="file" name="document" accept=".pdf,.jpg,.jpeg,.png,.webp" required aria-describedby="document-formats"><div id="document-formats" class="form-text">PDF, JPG, PNG or WebP · up to 8 MB</div></div>
<div class="form-check mb-3"><input id="submission-reviewed" class="form-check-input" type="checkbox" name="review_confirmed" value="1" required><label for="submission-reviewed" class="form-check-label">I checked these details against my original document.</label></div>
<button class="btn btn-primary" type="submit">Submit for verification</button>
</form>
@endif
</section>
@endif
@foreach($submissions as $submission)
@php($snapshot = $submission->verification_submission)
<section class="app-card mb-4" aria-labelledby="submission-{{ $submission->id }}">
<div class="section-title"><h2 id="submission-{{ $submission->id }}">{{ $submission->term?->term_name ?? 'Study-load submission' }}</h2><span class="status-badge">{{ ['pending'=>'Pending verification','returned'=>'Returned for correction','approved'=>'Verified'][$submission->submission_status] ?? 'Submitted' }}</span></div>
<div class="small text-muted mb-3">Submitted {{ \App\Support\SchoolTime::display(isset($snapshot['submitted_at']) ? \Carbon\Carbon::parse($snapshot['submitted_at']) : null, 'M d, Y g:i A') }}</div>
@if($submission->submission_status === 'returned')<div class="alert alert-warning">{{ $snapshot['review_notes'] ?? '' }}</div>@endif
<a class="btn btn-outline-secondary mb-3" href="{{ route('study-load.submissions.document', [$submission, $snapshot['id']]) }}">Download submitted document</a>
<details><summary>Submitted details</summary><div class="mt-3">@include('proposal.partials.study-load-draft-details', ['draft'=>$snapshot['draft']])</div></details>
</section>
@endforeach
<section class="app-card" aria-labelledby="verified-load-title">
<div class="section-title"><h2 id="verified-load-title">Verified study load</h2>@if($studyLoad)<span class="status-badge status-active">Verified</span>@endif</div>
@if(!$studyLoad)<div class="empty-state">No verified study load is linked to this account.</div>@else
<div class="detail-grid"><div class="detail-item"><span>Academic term</span><strong>{{ $studyLoad->term->term_name }}</strong></div><div class="detail-item"><span>Course</span><strong>{{ $studyLoad->program_code }}</strong></div><div class="detail-item"><span>Year level</span><strong>{{ $studyLoad->year_level }}</strong></div><div class="detail-item"><span>Section</span><strong>{{ $studyLoad->section_code }}</strong></div><div class="detail-item"><span>Verified</span><strong>{{ \App\Support\SchoolTime::display($studyLoad->verified_at, 'M d, Y g:i A') }}</strong></div></div>
<div class="table-responsive mt-3"><table class="table app-table"><thead><tr><th>EDP</th><th>Subject</th><th>Schedule</th><th>Faculty</th></tr></thead><tbody>
@foreach($studyLoad->items as $item) @php($o=$item->classOffering)
<tr data-offering-id="{{ $o->id }}"><td>{{ $o->edp_code }}</td><td>{{ $o->subject->subject_code }} — {{ $o->subject->subject_title }}</td><td>@include('proposal.partials.class-meeting-list', ['offering'=>$o])</td><td>{{ $o->activeFacultyAssignment?->faculty?->name }}</td></tr>
@endforeach</tbody></table></div>
@endif
</section>
@endsection
