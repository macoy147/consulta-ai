@extends('layouts.dashboard')
@section('title', ($requestItem->request_number ?? 'Request').' - CONSULTA.AI')

@section('content')
@php($case = $requestItem->consultationCase)
<div class="page-heading">
    <div><h1>{{ $requestItem->request_number }}</h1><p>{{ $requestItem->concern_title }}</p></div>
    <div class="page-actions"><span class="priority-badge priority-{{ strtolower($requestItem->priority) }}">{{ $requestItem->priority }} priority</span><span class="status-badge status-{{ strtolower($case?->case_status ?? $requestItem->request_status) }}">{{ str($case?->case_status ?? $requestItem->request_status)->replace('_', ' ') }}</span></div>
</div>

@if($requestItem->priority === 'Urgent')
<div class="urgent-note mb-4"><strong>Urgent review flag:</strong> This request has been placed at the top of the authorized review queue. If there is immediate danger, use your institution’s approved emergency contact process rather than relying only on this web queue.</div>
@endif

<div class="row g-4">
    <div class="col-xl-8">
        <div class="app-card">
            <div class="section-title"><div><h2>Request details</h2><p>Submitted {{ $requestItem->submitted_at?->format('M d, Y g:i A') }}</p></div></div>
            <div class="detail-grid mb-4">
                <div class="detail-item"><span>Type</span><strong>{{ str($requestItem->request_type)->replace('_', ' ')->title() }}</strong></div>
                <div class="detail-item"><span>Category</span><strong>{{ $requestItem->category }}</strong></div>
                <div class="detail-item"><span>Routed to</span><strong>{{ $requestItem->routing_destination }}</strong></div>
                <div class="detail-item"><span>Preferred appointment</span><strong>{{ $requestItem->preferred_date?->format('M d, Y') ?? 'Flexible' }} {{ $requestItem->preferred_time ? '· '.\Carbon\Carbon::parse($requestItem->preferred_time)->format('g:i A') : '' }} · {{ $requestItem->preferred_mode }}</strong></div>
                @if($requestItem->studyLoadItem)
                <div class="detail-item"><span>Verified subject</span><strong>{{ $requestItem->studyLoadItem->classOffering?->subject?->code }} · {{ $requestItem->studyLoadItem->classOffering?->subject?->title }}</strong></div>
                <div class="detail-item"><span>EDP / Official faculty</span><strong>{{ $requestItem->studyLoadItem->classOffering?->edp_code }} · {{ $requestItem->studyLoadItem->classOffering?->activeFacultyAssignment?->faculty?->name }}</strong></div>
                @endif
            </div>
            <div class="form-section"><div class="form-section-title">Concern description</div><p class="mb-0" style="white-space: pre-wrap">{{ $requestItem->concern_description }}</p></div>
            @if($requestItem->attachments->isNotEmpty())
                <div class="mt-4"><strong class="small">Supporting files</strong><div class="action-row mt-2">@foreach($requestItem->attachments as $attachment)<a class="btn btn-sm btn-outline-charcoal" href="{{ route('attachments.download', $attachment) }}">{{ $attachment->original_filename }}</a>@endforeach</div></div>
            @endif
        </div>

        @if($requestItem->appointmentSchedule)
        @php($appointment = $requestItem->appointmentSchedule)
        <div class="app-card">
            <div class="section-title"><div><h2>Appointment</h2><p>Smart-scheduling result</p></div><span class="status-badge status-{{ strtolower($appointment->appointment_status) }}">{{ str($appointment->appointment_status)->replace('_', ' ') }}</span></div>
            <div class="detail-grid">
                <div class="detail-item"><span>Faculty</span><strong>{{ $appointment->faculty?->name }}</strong></div>
                <div class="detail-item"><span>Date and time</span><strong>{{ $appointment->scheduled_date->format('M d, Y') }} · {{ \Carbon\Carbon::parse($appointment->start_time)->format('g:i A') }}–{{ \Carbon\Carbon::parse($appointment->end_time)->format('g:i A') }}</strong></div>
                <div class="detail-item"><span>Mode</span><strong>{{ $appointment->meeting_mode }}</strong></div>
                <div class="detail-item"><span>Location / Link</span><strong>{{ $appointment->location_or_link ?: 'To be confirmed' }}</strong></div>
            </div>
            <div class="action-row mt-3"><a class="btn btn-outline-charcoal" href="{{ route('student.appointments.index') }}">Manage appointment</a></div>
        </div>
        @endif

        @foreach($case?->actionPlans ?? [] as $plan)
        <div class="app-card wip-section">
            <div class="section-title"><div><h2>{{ $plan->title }}</h2><p>Action plan · {{ str($plan->status)->title() }}</p></div><div class="action-row"><span class="wip-badge">Work in Progress</span><span class="status-badge status-{{ $plan->student_acknowledgment_status }}">{{ str($plan->student_acknowledgment_status)->replace('_', ' ') }}</span></div></div>
            <p>{{ $plan->summary }}</p>
            @if($plan->items->isNotEmpty())<ol class="mb-3">@foreach($plan->items as $item)<li class="mb-2">{{ $item->description }} @if($item->due_date)<small class="text-muted">— due {{ $item->due_date->format('M d, Y') }}</small>@endif</li>@endforeach</ol>@endif
            @if($plan->student_acknowledgment_status === 'pending')
                <form method="POST" action="{{ route('student.action-plans.acknowledge', $plan) }}" class="form-section">@csrf
                    <div class="row g-2 align-items-end"><div class="col-md-4"><label class="form-label">Your response</label><select name="response" class="form-select" required><option value="acknowledged">Acknowledge plan</option><option value="clarification_requested">Request clarification</option></select></div><div class="col-md-6"><label class="form-label">Clarification note (if needed)</label><input name="clarification_note" class="form-control" maxlength="1000"></div><div class="col-md-2 d-grid"><button class="btn btn-charcoal">Submit</button></div></div>
                </form>
            @endif
        </div>
        @endforeach
    </div>

    <div class="col-xl-4">
        <div class="app-card">
            <div class="section-title"><div><h2>Routing & review</h2><p>Automated suggestions remain advisory</p></div></div>
            <div class="system-note mb-3"><strong>Automated suggestion</strong><br>{{ $requestItem->triageLog?->detected_category }} · {{ $requestItem->triageLog?->detected_priority }}<br><span>{{ $requestItem->triageLog?->triage_reason }}</span></div>
            <div class="detail-item"><span>Human review</span><strong>{{ str($requestItem->triageLog?->review_status ?? 'pending')->replace('_', ' ')->title() }}</strong></div>
            @if($requestItem->triageLog?->reviewer)<div class="detail-item mt-3"><span>Reviewed by</span><strong>{{ $requestItem->triageLog->reviewer->name }}</strong></div>@endif
            <div class="privacy-note mt-3">Sensitive case notes are not shown in the student view. You will receive only the statuses, decisions, action plans, and follow-up information authorized for you.</div>
        </div>

        <div class="app-card">
            <div class="section-title"><div><h2>Case timeline</h2><p>{{ $case?->case_number }}</p></div></div>
            <div class="timeline">
                @forelse(($case?->statusHistory ?? collect())->sortByDesc('changed_at') as $history)
                    <div class="timeline-item"><strong>{{ str($history->to_status)->replace('_', ' ')->title() }}</strong><p>{{ $history->reason }}<br>{{ $history->changed_at?->format('M d, Y g:i A') }}</p></div>
                @empty
                    @foreach($logs as $log)<div class="timeline-item"><strong>{{ str($log->status)->replace('_', ' ')->title() }}</strong><p>{{ $log->message }}<br>{{ $log->created_at->format('M d, Y g:i A') }}</p></div>@endforeach
                @endforelse
            </div>
        </div>

        @if(($case?->referrals ?? collect())->isNotEmpty())
        <div class="app-card wip-section"><div class="section-title"><div><h2>Referrals</h2><p>Only minimum-necessary status information is shown</p></div><span class="wip-badge">Work in Progress</span></div>@foreach($case->referrals as $referral)<div class="border-bottom py-3"><strong>{{ $referral->referral_number }}</strong><br><small>{{ \App\Models\User::roleDisplayName($referral->target_role) }} · {{ ucfirst($referral->urgency) }}</small><br><span class="status-badge status-{{ $referral->status }} mt-2">{{ $referral->status }}</span></div>@endforeach</div>
        @endif
    </div>
</div>
@endsection
