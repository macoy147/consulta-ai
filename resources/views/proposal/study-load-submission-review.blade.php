@extends('layouts.dashboard')
@section('title','Review study load - CONSULTA.AI')
@section('content')
<div class="page-heading"><div><h1>Review study load</h1><span>{{ $submission->student?->name }} · {{ $submission->student?->institutional_id }}</span></div><a class="btn btn-outline-secondary" href="{{ route('admin.study-load.submissions.index') }}">Back to submissions</a></div>
<section class="app-card mb-4">
<div class="section-title"><h2>Submitted document</h2><span class="status-badge">{{ ['pending'=>'Pending verification','returned'=>'Returned for correction','approved'=>'Verified'][$submission->submission_status] ?? 'Submitted' }}</span></div>
<a class="btn btn-outline-secondary mb-3" href="{{ route('study-load.submissions.document', [$submission, $snapshot['id']]) }}">Download original document</a>
@include('proposal.partials.study-load-draft-details', ['draft'=>$snapshot['draft']])
@if($snapshot['review_notes'] ?? null)<div class="alert alert-warning">{{ $snapshot['review_notes'] }}</div>@endif
</section>
@if($submission->submission_status === 'pending')
<section class="app-card mb-4">
<div class="section-title"><h2>Academic record matches</h2></div>
@if(!empty($preview['issues']))<div class="alert alert-warning"><ul class="mb-0">@foreach($preview['issues'] as $issue)<li>{{ $issue }}</li>@endforeach</ul></div>@endif
<div class="table-responsive"><table class="table app-table"><thead><tr><th>EDP</th><th>Subject</th><th>Result</th></tr></thead><tbody>
@foreach($preview['rows'] ?? [] as $row)<tr><td>{{ $row['extracted']['edp_code'] ?? '' }}</td><td>{{ $row['extracted']['subject_code'] ?? '' }}</td><td>@if(!empty($row['issues']))@foreach($row['issues'] as $issue)<div>{{ $issue }}</div>@endforeach @else Matched @endif</td></tr>@endforeach
</tbody></table></div>
@if(!($preview['ready'] ?? false))<a class="btn btn-outline-secondary" href="{{ route('admin.academic.index') }}">Manage academic records</a>@endif
<form class="mt-3" method="POST" action="{{ route('admin.study-load.submissions.approve', $submission) }}">
@csrf<input type="hidden" name="submission_id" value="{{ $snapshot['id'] }}"><input type="hidden" name="review_fingerprint" value="{{ $preview['fingerprint'] ?? '' }}">
<fieldset @disabled(!($preview['ready'] ?? false))>
<div class="mb-3"><label class="form-label" for="verification-program">Program name</label><input id="verification-program" class="form-control" name="program_name" maxlength="255" required value="{{ is_string(old('program_name')) ? old('program_name') : ($submission->verified_at ? $submission->program_name : '') }}"></div>
<div class="mb-3"><label class="form-label" for="verification-reference">Verification reference</label><input id="verification-reference" class="form-control" name="source_reference" maxlength="255" required value="{{ is_string(old('source_reference')) ? old('source_reference') : '' }}"></div>
@foreach($preview['rows'] ?? [] as $row)
@if(($row['change'] ?? '') === 'restore')<div class="form-check mb-3"><input type="checkbox" class="form-check-input" name="restore_dropped_offering_ids[]" value="{{ $row['offering_id'] }}" id="restore-{{ $row['offering_id'] }}" required><label class="form-check-label" for="restore-{{ $row['offering_id'] }}">Restore previously dropped {{ $row['extracted']['edp_code'] }}</label></div>@endif
@endforeach
<div class="form-check mb-3"><input id="verification-confirmed" class="form-check-input" type="checkbox" name="verified" value="1" required><label class="form-check-label" for="verification-confirmed">I verified the original document and matched academic records.</label></div>
<button class="btn btn-primary" type="submit">Verify study load</button>
</fieldset></form></section>
<section class="app-card"><div class="section-title"><h2>Return for correction</h2></div>
<form method="POST" action="{{ route('admin.study-load.submissions.return', $submission) }}">
@csrf<input type="hidden" name="submission_id" value="{{ $snapshot['id'] }}">
<div class="mb-3"><label for="review-notes" class="form-label">Reason</label><textarea id="review-notes" class="form-control" name="review_notes" minlength="5" maxlength="1000" rows="3" required>{{ is_string(old('review_notes')) ? old('review_notes') : '' }}</textarea></div>
<button class="btn btn-outline-secondary" type="submit">Return for correction</button></form></section>
@endif
@endsection
