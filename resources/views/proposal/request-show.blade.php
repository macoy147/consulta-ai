@extends('layouts.dashboard')
@section('title', $item->request_number.' - CONSULTA.AI')
@section('content')
@php
    $appointment = $item->appointmentSchedule;
    $assessment = $item->triageLog;
    $subject = $item->studyLoadItem?->classOffering?->subject;
    $case = $item->consultationCase;
    $caseOpen = $case && !in_array($case->case_status, ['resolved', 'closed', 'rejected', 'cancelled'], true);
    $hasMeetings = $case && $case->appointments()->exists();
    $canReview = !$clarificationState['pending_id'] && $facultyView && $caseOpen && (in_array($item->request_status, ['submitted', 'faculty_review'], true) || (($hasMeetings || $case->referrals()->exists()) && !in_array($item->request_status, ['closed', 'rejected', 'cancelled'], true)));
    $canPropose = !$clarificationState['pending_id'] && $facultyView && $caseOpen && !$hasMeetings && $item->reviewed_at && $item->request_status === 'faculty_review' && !$appointment;
    $canReschedule = $facultyView && $caseOpen && $item->request_status === 'reschedule_requested'
        && $appointment?->status === 'reschedule_requested';
@endphp

<div class="page-heading">
    <div><h1>{{ $item->request_number }}</h1><span class="small text-muted">Philippine time (UTC+8)</span><p>{{ $item->concern_title }}</p></div>
    <div class="page-actions">
        <span class="priority-badge priority-{{ strtolower($item->validatedPriority() ?? 'pending') }}">{{ $item->validatedPriority() ? \App\Support\PriorityLabel::display($item->validatedPriority()) : 'Pending review' }}</span>
        <span class="status-badge status-{{ strtolower($item->request_status) }}">{{ str($item->request_status)->replace('_',' ')->title() }}</span>
        @if($case)<a class="btn btn-outline-charcoal" href="{{ route(($facultyView ? 'faculty' : 'student').'.cases.show', $case) }}">View case</a>@endif
        <a class="btn btn-outline-charcoal" href="{{ $facultyView ? route('faculty.queue.index') : route('student.requests.index') }}">Back</a>
    </div>
</div>

@if(!$item->reviewed_at && $caseOpen && in_array($item->request_status, ['submitted', 'faculty_review'], true) && in_array($assessment?->suggested_priority, ['High','Urgent']))
<div class="urgent-note mb-3"><strong>{{ $assessment->suggested_priority }} priority</strong> · Staff review required</div>
@endif

<div class="row g-4">
    <div class="col-xl-7">
        <section class="app-card">
            <div class="section-title"><div><h2>{{ $item->initiation_source === 'faculty' ? 'Faculty concern' : ($item->initiation_source === 'student' ? 'Student concern' : 'Concern') }}</h2></div></div>
            <div class="detail-grid mb-3">
                <div class="detail-item"><span>Student</span><strong>{{ $item->student?->name ?? auth()->user()->name }}</strong></div>
                <div class="detail-item"><span>Institutional ID</span><strong>{{ $item->student?->institutional_id ?? auth()->user()->institutional_id }}</strong></div>
                <div class="detail-item"><span>Origin</span><strong>{{ $item->initiationLabel() }}</strong>@if($item->initiated_by)<small class="d-block">{{ $item->initiatedBy?->name ?? 'Unavailable account' }}</small>@endif</div>
                <div class="detail-item"><span>Request type</span><strong>{{ str($item->request_type)->replace('_',' ')->title() }}</strong></div>
                <div class="detail-item"><span>Verified subject / EDP</span><strong>{{ $subject ? $subject->subject_code.' - '.$subject->subject_title : 'Not subject-specific' }}{{ $item->studyLoadItem?->classOffering?->edp_code ? ' / '.$item->studyLoadItem->classOffering->edp_code : '' }}</strong></div>
                @if($item->initiation_source !== 'faculty')
                <div class="detail-item"><span>Preferred schedule</span><strong>{{ $item->preferred_date?->format('M d, Y') ?? 'Flexible' }} · {{ $item->preferred_time ? \Carbon\Carbon::parse($item->preferred_time)->format('g:i A') : 'Any time' }}</strong></div>
                <div class="detail-item"><span>Preferred mode</span><strong>{{ $item->preferred_mode }}</strong></div>
                @endif
            </div>
            <div class="form-section"><div class="form-section-title">{{ $item->concern_title }}</div><p class="mb-0">{{ $item->concern_description }}</p></div>
            @if($item->routingDecisions->first())<div class="system-note mt-3"><strong>Initial intake delivery:</strong> {{ $item->routingDecisions->first()->routing_reason }}</div>@endif
        </section>

        @include('proposal.partials.request-clarifications')

        @if($facultyView)
        @include('proposal.partials.priority-ai-review')
        @if(!$item->reviewed_at && $canReview)
        <section id="concern-ai-review" class="app-card" data-analyze-url="{{ route('faculty.requests.analyze', $item) }}">
            <div class="section-title"><div><h2>Category and sentiment preview</h2></div><span class="status-badge status-pending">Needs review</span></div>
            <div class="action-row">
                <button id="concern-ai-analyze" type="button" class="btn btn-outline-charcoal">Analyze concern</button>
                <button id="concern-ai-cancel" type="button" class="btn btn-outline-secondary" hidden>Cancel</button>
            </div>
            <p id="concern-ai-status" class="small mt-3 mb-0" role="status" aria-live="polite" aria-atomic="true"></p>
            <div id="concern-ai-result" class="mt-3" hidden>
                <p id="concern-ai-source" class="small text-muted" hidden></p>
                <div class="detail-grid">
                    <div class="detail-item" id="concern-ai-semantic-field" hidden><span>Suggested concern</span><strong id="concern-ai-semantic" class="d-block"></strong><small id="concern-ai-semantic-score" class="d-block mt-1 text-muted"></small></div>
                    <div class="detail-item"><span id="concern-ai-category-label">Suggested category</span><strong id="concern-ai-category" class="d-block"></strong><small id="concern-ai-category-score" class="d-block mt-1 text-muted"></small></div>
                    <div class="detail-item" id="concern-ai-sentiment-field"><span>Sentiment</span><strong id="concern-ai-sentiment" class="d-block"></strong><small id="concern-ai-sentiment-score" class="d-block mt-1 text-muted"></small></div>
                    <div class="detail-item"><span>Intake review baseline</span><strong id="concern-ai-priority" class="d-block"></strong><small id="concern-ai-priority-score" class="d-block mt-1 text-muted"></small></div>
                </div>
                <ul id="concern-ai-factors" class="small mt-3"></ul>
                <p id="concern-ai-warning" class="small" hidden></p>
                <button id="concern-ai-use" type="button" class="btn btn-outline-charcoal" disabled>Use in review</button>
            </div>
            <noscript><p class="small mt-3 mb-0">Enable JavaScript to analyze this concern.</p></noscript>
        </section>
        @endif
        <section id="intake-human-review" class="app-card">
            <div class="section-title"><div><h2>Human review of automated suggestion</h2></div></div>
            <div class="system-note mb-3">
                <strong>Automatically suggested category:</strong> {{ $assessment?->suggestedCategory?->category_name }}<br>
                <strong>Automatically suggested priority:</strong> {{ \App\Support\PriorityLabel::display($assessment?->suggested_priority) }}<br>
                <strong>Intake recipient to confirm:</strong> {{ $item->faculty?->name }}<br>
                <span>{{ $assessment?->explanation }}</span>
            </div>

            @if(!$item->reviewed_at && $canReview)
                <div class="action-row">
                    <form method="POST" action="{{ route('faculty.requests.accept',$item) }}" onsubmit="return confirm('Confirm the displayed category, priority and intake recipient?')">@csrf
                        <input type="hidden" name="assessment_revision" value="{{ app(\App\Services\HitlReviewService::class)->revision($item, $case) }}">
                        <input type="hidden" name="clarification_id" value="{{ $clarificationState['latest_id'] }}"><input type="hidden" name="clarification_revision" value="{{ $clarificationState['revision'] }}">
                        <button class="btn btn-charcoal">{{ $assessment?->priority_ai_review ? 'Confirm category and intake recipient' : 'Accept automated suggestion' }}</button>
                    </form>
                    <details id="concern-review-details" class="flex-grow-1">
                        <summary class="btn btn-outline-charcoal">Modify suggestion</summary>
                        <form id="concern-review-form" method="POST" action="{{ route('faculty.requests.review',$item) }}" class="form-section mt-3">@csrf
                        <input type="hidden" name="assessment_revision" value="{{ app(\App\Services\HitlReviewService::class)->revision($item, $case) }}">
                        <input type="hidden" name="clarification_id" value="{{ $clarificationState['latest_id'] }}"><input type="hidden" name="clarification_revision" value="{{ $clarificationState['revision'] }}">
                            <div class="row g-3">
                                <div class="col-md-6"><label for="concern-review-category" class="form-label">Correct category</label><select id="concern-review-category" name="concern_category_id" class="form-select" required>@foreach(\App\Models\ConcernCategory::where('is_active',true)->where('category_code','!=','student_welfare')->get() as $category)<option value="{{ $category->id }}" @selected($category->id===($item->concern_category_id ?? $assessment?->suggested_category_id))>{{ $category->category_name }}</option>@endforeach</select></div>
                                <div class="col-md-6"><label for="concern-review-priority" class="form-label">Correct priority</label><select id="concern-review-priority" name="priority" class="form-select" required @disabled((bool) $assessment?->priority_ai_review)>@foreach(['Low','Normal','High','Urgent'] as $priority)<option value="{{ $priority }}" @selected($priority===($item->validatedPriority() ?? $assessment?->suggested_priority))>{{ \App\Support\PriorityLabel::display($priority) }}</option>@endforeach</select>@if($assessment?->priority_ai_review)<input type="hidden" name="priority" value="{{ $item->priority }}"><small>Separately validated priority; amendment is unavailable here.</small>@endif</div>
                                <div class="col-12"><label for="concern-review-notes" class="form-label">Reason for override</label><textarea id="concern-review-notes" name="review_notes" class="form-control" minlength="5" required></textarea></div>
                            </div><button class="btn btn-charcoal mt-3">Save modified review</button>
                        </form>
                    </details>
                </div>
            @elseif($item->reviewed_at)
                <div class="alert alert-success mb-0"><strong>Faculty review recorded:</strong> {{ str($assessment?->review_status)->title() }} by {{ $item->reviewer?->name ?? 'Reviewer unavailable' }}. @if($item->validatedPriority())Official priority: {{ \App\Support\PriorityLabel::display($item->validatedPriority()) }}.@else No priority approved.@endif</div>
            @endif
        </section>

        @if(!$appointment && $canReview)
        <section class="app-card border-danger">
            <div class="section-title"><div><h2>Reject consultation request</h2></div></div>
            <form method="POST" action="{{ route('faculty.requests.reject',$item) }}" onsubmit="return confirm('Reject this consultation request?')">@csrf
                        <input type="hidden" name="assessment_revision" value="{{ app(\App\Services\HitlReviewService::class)->revision($item, $case) }}">
                        <input type="hidden" name="clarification_id" value="{{ $clarificationState['latest_id'] }}"><input type="hidden" name="clarification_revision" value="{{ $clarificationState['revision'] }}">
                <label for="rejection-reason" class="form-label">Rejection reason</label><div class="input-group"><input id="rejection-reason" name="reason" class="form-control" minlength="5" maxlength="2000" required><button class="btn btn-outline-danger">Reject request</button></div>
            </form>
        </section>
        @endif
        @endif
    </div>

    <div class="col-xl-5">
        @if($facultyView)
        <section class="app-card">
            <div class="section-title"><div><h2>{{ $appointment ? 'Appointment' : 'Schedule appointment' }}</h2></div></div>
            @if($canPropose)
                <form method="POST" action="{{ route('faculty.requests.propose',$item) }}">@csrf<input type="hidden" name="appointment_revision" value="{{ $appointment?->revision ?? 0 }}"><input type="hidden" name="current_appointment_id" value="{{ $appointment?->id ?? 0 }}">
                    <label class="form-label">Recommended conflict-free slot</label>
                    <div class="d-grid gap-2 mb-3">
                        @forelse($candidates as $slot)
                        <label class="form-section d-flex gap-3 align-items-start"><input class="form-check-input mt-1" type="radio" name="candidate_key" value="{{ $slot->key }}" @checked($loop->first) required><span><strong>{{ $slot->start->format('D, M d, Y') }} · {{ $slot->start->format('g:i A') }}-{{ $slot->end->format('g:i A') }}</strong><br><small class="text-muted">{{ $slot->mode }} · {{ $slot->location_or_link }}<br>Score {{ $slot->score }}: {{ $slot->reason }}</small></span></label>
                        @empty<div class="empty-state"><strong>No conflict-free slots</strong></div>@endforelse
                    </div>
                    <label class="form-label">Note for student</label><textarea name="faculty_note" class="form-control mb-3"></textarea>
                    <button class="btn btn-charcoal w-100" @disabled($candidates->isEmpty())>Accept request & propose selected schedule</button>
                </form>
            @elseif($appointment)
                <div class="mb-3"><strong>Meeting {{ $appointment->meeting_number }}</strong></div>
                <div class="detail-grid">
                    <div class="detail-item"><span>Date</span><strong>{{ $appointment->local_scheduled_start->format('M d, Y') }}</strong></div>
                    <div class="detail-item"><span>Time</span><strong>{{ $appointment->local_scheduled_start->format('g:i A') }}-{{ $appointment->local_scheduled_end->format('g:i A') }}</strong></div>
                    <div class="detail-item"><span>Mode</span><strong>{{ $appointment->mode }}</strong></div>
                    <div class="detail-item"><span>Status</span><strong>{{ str($appointment->status)->replace('_',' ')->title() }}</strong></div>
                </div>
                @if($canReschedule)
                    <hr><h3>Student rescheduling request</h3>
                    <div class="system-note mb-3"><strong>Preferred date:</strong> {{ $appointment->requested_date?->format('M d, Y') }} · {{ $appointment->requested_time ? \Carbon\Carbon::parse($appointment->requested_time)->format('g:i A') : 'Any time' }}<br><strong>Reason:</strong> {{ $appointment->reschedule_reason }}</div>
                    <form method="POST" action="{{ route('faculty.requests.propose',$item) }}">@csrf<input type="hidden" name="appointment_revision" value="{{ $appointment?->revision ?? 0 }}"><input type="hidden" name="current_appointment_id" value="{{ $appointment?->id ?? 0 }}">
                        <select name="candidate_key" class="form-select mb-2" required><option value="">Choose a replacement slot</option>@foreach($candidates as $slot)<option value="{{ $slot->key }}">{{ $slot->start->format('M d · g:i A') }} · {{ $slot->mode }}</option>@endforeach</select>
                        <textarea name="faculty_note" class="form-control mb-2" required>Reschedule request accepted; a new conflict-free slot is proposed.</textarea>
                        <button class="btn btn-charcoal w-100" @disabled($candidates->isEmpty())>Accept reschedule & propose replacement</button>
                    </form>
                    @if($appointment->scheduled_start->isFuture())
                    <form class="mt-3" method="POST" action="{{ route('faculty.appointments.reject-reschedule',$appointment) }}" onsubmit="return confirm('Decline this rescheduling request and keep the original schedule?')">@csrf<input type="hidden" name="appointment_revision" value="{{ $appointment->revision }}">
                        <label for="reschedule-decline-reason" class="form-label">Reason for declining</label><div class="input-group"><input id="reschedule-decline-reason" name="reason" class="form-control" minlength="5" maxlength="2000" required><button class="btn btn-outline-danger">Decline reschedule</button></div>
                    </form>
                    @endif
                @endif
                @if($caseOpen && in_array($appointment->status, ['completed', 'no_show', 'cancelled'], true))
                    <a class="btn btn-outline-charcoal mt-3" href="{{ route('faculty.cases.show', $case) }}#follow-up">Schedule follow-up</a>
                @endif
            @elseif($canReview && !$item->reviewed_at)
                <div class="system-note">Review required before scheduling.</div>
            @else
                <div class="empty-state"><strong>No appointment scheduled</strong></div>
            @endif
        </section>
        @else
        <section class="app-card"><div class="section-title"><div><h2>Automated assessment</h2></div></div><div class="detail-item"><span>Suggested category</span><strong>{{ $assessment?->suggestedCategory?->category_name }}</strong></div><div class="detail-item mt-3"><span>Suggested priority</span><strong>{{ \App\Support\PriorityLabel::display($assessment?->suggested_priority) }}</strong></div><div class="system-note mt-3">{{ $assessment?->explanation }}</div></section>
        @endif

        @if($item->rejection_reason)<div class="alert alert-danger mt-4"><strong>Request rejected:</strong> {{ $item->rejection_reason }}</div>@endif
    </div>
</div>

@endsection

@if(!$item->reviewed_at && $canReview)
@push('scripts')
<script src="{{ asset('js/concern-review.js') }}" defer></script>
@endpush
@endif

@if($facultyView)
@push('scripts')
<script src="{{ asset('js/priority-review.js') }}" defer></script>
@endpush
@endif
