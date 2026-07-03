@extends('layouts.dashboard')
@section('title', $item->request_number.' - CONSULTA.AI')
@section('content')
@php
    $appointment = $item->appointmentSchedule;
    $assessment = $item->triageLog;
    $subject = $item->studyLoadItem?->classOffering?->subject;
@endphp

<div class="page-heading">
    <div><h1>{{ $item->request_number }}</h1><p>{{ $item->concern_title }}</p></div>
    <div class="page-actions">
        <span class="priority-badge priority-{{ strtolower($item->priority) }}">{{ $item->priority }}</span>
        <span class="status-badge status-{{ strtolower($item->request_status) }}">{{ str($item->request_status)->replace('_',' ')->title() }}</span>
        <a class="btn btn-outline-charcoal" href="{{ $facultyView ? route('faculty.queue.index') : route('student.requests.index') }}">Back</a>
    </div>
</div>

@if(in_array($assessment?->suggested_priority, ['High','Urgent']))
<div class="urgent-note mb-3"><strong>Automated priority alert:</strong> this request was placed early in the queue for prompt human review.</div>
@endif

<div class="row g-4">
    <div class="col-xl-7">
        <section class="app-card">
            <div class="section-title"><div><h2>Student concern</h2><p>Authorized academic and consultation context.</p></div></div>
            <div class="detail-grid mb-3">
                <div class="detail-item"><span>Student</span><strong>{{ $item->student?->name ?? auth()->user()->name }}</strong></div>
                <div class="detail-item"><span>Institutional ID</span><strong>{{ $item->student?->institutional_id ?? auth()->user()->institutional_id }}</strong></div>
                <div class="detail-item"><span>Request type</span><strong>{{ str($item->request_type)->replace('_',' ')->title() }}</strong></div>
                <div class="detail-item"><span>Verified subject / EDP</span><strong>{{ $subject ? $subject->subject_code.' - '.$subject->subject_title : 'Not subject-specific' }}{{ $item->studyLoadItem?->classOffering?->edp_code ? ' / '.$item->studyLoadItem->classOffering->edp_code : '' }}</strong></div>
                <div class="detail-item"><span>Preferred schedule</span><strong>{{ $item->preferred_date?->format('M d, Y') ?? 'Flexible' }} · {{ $item->preferred_time ? \Carbon\Carbon::parse($item->preferred_time)->format('g:i A') : 'Any time' }}</strong></div>
                <div class="detail-item"><span>Preferred mode</span><strong>{{ $item->preferred_mode }}</strong></div>
            </div>
            <div class="form-section"><div class="form-section-title">{{ $item->concern_title }}</div><p class="mb-0">{{ $item->concern_description }}</p></div>
            @if($item->routingDecisions->first())<div class="system-note mt-3"><strong>Routing basis:</strong> {{ $item->routingDecisions->first()->routing_reason }}</div>@endif
        </section>

        @if($facultyView)
        <section class="app-card">
            <div class="section-title"><div><h2>Human review of automated suggestion</h2><p>The system generated the category and priority. Faculty accepts it, modifies it with a reason, or rejects the request.</p></div></div>
            <div class="system-note mb-3">
                <strong>Automatically suggested category:</strong> {{ $assessment?->suggestedCategory?->category_name }}<br>
                <strong>Automatically suggested priority:</strong> {{ $assessment?->suggested_priority }}<br>
                <span>{{ $assessment?->explanation }}</span>
            </div>

            @if(!$item->reviewed_at && $item->request_status !== 'rejected')
                <div class="action-row">
                    <form method="POST" action="{{ route('faculty.requests.accept',$item) }}" onsubmit="return confirm('Accept the automatically generated category and priority?')">@csrf
                        <button class="btn btn-charcoal">Accept automated suggestion</button>
                    </form>
                    <details class="flex-grow-1">
                        <summary class="btn btn-outline-charcoal">Modify suggestion</summary>
                        <form method="POST" action="{{ route('faculty.requests.review',$item) }}" class="form-section mt-3">@csrf
                            <div class="row g-3">
                                <div class="col-md-6"><label class="form-label">Correct category</label><select name="concern_category_id" class="form-select" required>@foreach(\App\Models\ConcernCategory::where('is_active',true)->get() as $category)<option value="{{ $category->id }}" @selected($category->id===$item->concern_category_id)>{{ $category->category_name }}</option>@endforeach</select></div>
                                <div class="col-md-6"><label class="form-label">Correct priority</label><select name="priority" class="form-select" required>@foreach(['Low','Normal','High','Urgent'] as $priority)<option @selected($priority===$item->priority)>{{ $priority }}</option>@endforeach</select></div>
                                <div class="col-12"><label class="form-label">Reason for override</label><textarea name="review_notes" class="form-control" minlength="5" required></textarea></div>
                            </div><button class="btn btn-charcoal mt-3">Save modified review</button>
                        </form>
                    </details>
                </div>
            @elseif($item->reviewed_at)
                <div class="alert alert-success mb-0"><strong>Faculty review recorded:</strong> {{ str($assessment?->review_status)->title() }} by {{ $item->reviewer?->name ?? auth()->user()->name }}. Official priority: {{ $item->priority }}.</div>
            @endif
        </section>

        @if(!$appointment && $item->request_status !== 'rejected')
        <section class="app-card border-danger">
            <div class="section-title"><div><h2>Reject consultation request</h2><p>Use only when the request is invalid, outside scope, or requires correction.</p></div></div>
            <form method="POST" action="{{ route('faculty.requests.reject',$item) }}" onsubmit="return confirm('Reject this consultation request?')">@csrf
                <div class="input-group"><input name="reason" class="form-control" minlength="5" placeholder="Required rejection reason" required><button class="btn btn-outline-danger">Reject request</button></div>
            </form>
        </section>
        @endif
        @endif
    </div>

    <div class="col-xl-5">
        @if($facultyView)
        <section class="app-card">
            <div class="section-title"><div><h2>Smart scheduling</h2><p>Only slots without student, faculty, appointment, or verified class conflicts are listed.</p></div><span class="status-badge status-active">10% core</span></div>
            @if(!$item->reviewed_at)
                <div class="system-note">Accept or modify the automated suggestion before proposing a schedule.</div>
            @elseif(!$appointment)
                <form method="POST" action="{{ route('faculty.requests.propose',$item) }}">@csrf
                    <label class="form-label">Recommended conflict-free slot</label>
                    <div class="d-grid gap-2 mb-3">
                        @forelse($candidates as $slot)
                        <label class="form-section d-flex gap-3 align-items-start"><input class="form-check-input mt-1" type="radio" name="candidate_key" value="{{ $slot->key }}" @checked($loop->first) required><span><strong>{{ $slot->start->format('D, M d, Y') }} · {{ $slot->start->format('g:i A') }}-{{ $slot->end->format('g:i A') }}</strong><br><small class="text-muted">{{ $slot->mode }} · {{ $slot->location_or_link }}<br>Score {{ $slot->score }}: {{ $slot->reason }}</small></span></label>
                        @empty<div class="empty-state"><strong>No conflict-free slots</strong>Add or adjust availability first.</div>@endforelse
                    </div>
                    <label class="form-label">Note for student</label><textarea name="faculty_note" class="form-control mb-3"></textarea>
                    <button class="btn btn-charcoal w-100" @disabled($candidates->isEmpty())>Accept request & propose selected schedule</button>
                </form>
            @else
                <div class="detail-grid">
                    <div class="detail-item"><span>Date</span><strong>{{ $appointment->scheduled_start->format('M d, Y') }}</strong></div>
                    <div class="detail-item"><span>Time</span><strong>{{ $appointment->scheduled_start->format('g:i A') }}-{{ $appointment->scheduled_end->format('g:i A') }}</strong></div>
                    <div class="detail-item"><span>Mode</span><strong>{{ $appointment->mode }}</strong></div>
                    <div class="detail-item"><span>Status</span><strong>{{ str($appointment->status)->replace('_',' ')->title() }}</strong></div>
                </div>
                @if($appointment->status === 'reschedule_requested')
                    <hr><h3>Student rescheduling request</h3>
                    <div class="system-note mb-3"><strong>Preferred date:</strong> {{ $appointment->requested_date?->format('M d, Y') }} · {{ $appointment->requested_time ? \Carbon\Carbon::parse($appointment->requested_time)->format('g:i A') : 'Any time' }}<br><strong>Reason:</strong> {{ $appointment->reschedule_reason }}</div>
                    <form method="POST" action="{{ route('faculty.requests.propose',$item) }}">@csrf
                        <select name="candidate_key" class="form-select mb-2" required><option value="">Choose a replacement slot</option>@foreach($candidates as $slot)<option value="{{ $slot->key }}">{{ $slot->start->format('M d · g:i A') }} · {{ $slot->mode }}</option>@endforeach</select>
                        <textarea name="faculty_note" class="form-control mb-2" required>Reschedule request accepted; a new conflict-free slot is proposed.</textarea>
                        <button class="btn btn-charcoal w-100" @disabled($candidates->isEmpty())>Accept reschedule & propose replacement</button>
                    </form>
                    <form class="mt-3" method="POST" action="{{ route('faculty.appointments.reject-reschedule',$appointment) }}" onsubmit="return confirm('Decline this rescheduling request and keep the original schedule?')">@csrf
                        <div class="input-group"><input name="reason" class="form-control" minlength="5" placeholder="Reason for declining" required><button class="btn btn-outline-danger">Decline reschedule</button></div>
                    </form>
                @endif
            @endif
        </section>
        @else
        <section class="app-card"><div class="section-title"><div><h2>Automated assessment</h2><p>Generated after request submission for faculty review.</p></div></div><div class="detail-item"><span>Suggested category</span><strong>{{ $assessment?->suggestedCategory?->category_name }}</strong></div><div class="detail-item mt-3"><span>Suggested priority</span><strong>{{ $assessment?->suggested_priority }}</strong></div><div class="system-note mt-3">{{ $assessment?->explanation }}</div></section>
        @endif

        @if($item->rejection_reason)<div class="alert alert-danger mt-4"><strong>Request rejected:</strong> {{ $item->rejection_reason }}</div>@endif
    </div>
</div>
@endsection
