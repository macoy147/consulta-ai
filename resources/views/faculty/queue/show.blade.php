@extends('layouts.dashboard')
@section('title', 'Review '.$requestItem->request_number.' - CONSULTA.AI')

@section('content')
@php
    $case = $requestItem->consultationCase;
    $appointment = $requestItem->appointmentSchedule;
    $triage = $requestItem->triageLog;
    $subject = $requestItem->studyLoadItem?->classOffering?->subject;
@endphp

<div class="page-heading">
    <div><h1>{{ $requestItem->request_number }}</h1><p>{{ $requestItem->concern_title }}</p></div>
    <div class="page-actions">
        <span class="priority-badge priority-{{ strtolower($requestItem->priority) }}">{{ $requestItem->priority }}</span>
        <span class="status-badge status-{{ strtolower($requestItem->request_status) }}">{{ str($requestItem->request_status)->replace('_', ' ')->title() }}</span>
        <a href="{{ route('faculty.queue.index') }}" class="btn btn-outline-charcoal">Back to queue</a>
    </div>
</div>

@if(in_array($requestItem->priority, ['High', 'Urgent']))
    <div class="urgent-note mb-3"><strong>Priority attention:</strong> this request is shown early in the queue. Follow the institution's emergency procedure if anyone is in immediate danger.</div>
@endif

<div class="row g-4">
    <div class="col-xl-7">
        <section class="app-card">
            <div class="section-title"><div><h2>Student concern</h2><p>Authorized academic and consultation context.</p></div></div>
            <div class="detail-grid mb-3">
                <div class="detail-item"><span>Student</span><strong>{{ $requestItem->student?->name }}</strong></div>
                <div class="detail-item"><span>Institutional ID</span><strong>{{ $requestItem->student?->institutional_id ?? $requestItem->student?->school_id_number ?? 'Not supplied' }}</strong></div>
                <div class="detail-item"><span>Request type</span><strong>{{ str($requestItem->request_type)->replace('_', ' ')->title() }}</strong></div>
                <div class="detail-item"><span>Verified subject / EDP</span><strong>{{ $subject ? $subject->code.' — '.$subject->title : 'Not subject-specific' }}{{ $requestItem->studyLoadItem?->classOffering?->edp_code ? ' / '.$requestItem->studyLoadItem->classOffering->edp_code : '' }}</strong></div>
                <div class="detail-item"><span>Preferred schedule</span><strong>{{ $requestItem->preferred_date?->format('M d, Y') ?? 'Flexible' }} · {{ $requestItem->preferred_time ? \Carbon\Carbon::parse($requestItem->preferred_time)->format('g:i A') : 'Any time' }}</strong></div>
                <div class="detail-item"><span>Preferred mode</span><strong>{{ $requestItem->preferred_mode ?? 'No preference' }}</strong></div>
            </div>
            <div class="form-section"><div class="form-section-title">{{ $requestItem->concern_title }}</div><p class="mb-0">{{ $requestItem->concern_description }}</p></div>
            @if($requestItem->routing_reason)<div class="system-note mt-3"><strong>Routing basis:</strong> {{ $requestItem->routing_reason }}</div>@endif
            @if($requestItem->attachments->isNotEmpty())
                <div class="mt-3"><strong class="small">Supporting files</strong><div class="action-row mt-2">@foreach($requestItem->attachments as $attachment)<a class="btn btn-sm btn-outline-charcoal" href="{{ route('attachments.download', $attachment) }}">{{ $attachment->original_filename }}</a>@endforeach</div></div>
            @endif
        </section>

        <section class="app-card">
            <div class="section-title"><div><h2>Human review of automated suggestion</h2><p>The rules engine is advisory. Your validated category and priority become the official case values.</p></div></div>
            <div class="system-note mb-3">Suggested category: <strong>{{ $triage?->detected_category ?? $requestItem->category }}</strong> · Suggested priority: <strong>{{ $triage?->detected_priority ?? $requestItem->priority }}</strong><br><span>{{ $triage?->triage_reason ?? 'Suggestion generated from the request type and authorized routing rules.' }}</span></div>
            <form method="POST" action="{{ route('faculty.requests.validate', $requestItem) }}">@csrf
                <div class="row g-3">
                    <div class="col-md-5"><label class="form-label">Official category</label><select name="concern_category_id" class="form-select" required><option value="">Select category</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected(old('concern_category_id', $requestItem->concern_category_id) == $category->id)>{{ $category->name }}</option>@endforeach</select></div>
                    <div class="col-md-3"><label class="form-label">Official priority</label><select name="priority" class="form-select" required>@foreach(['Low','Normal','Moderate','High','Urgent'] as $priority)<option @selected(old('priority', $requestItem->priority) === $priority)>{{ $priority }}</option>@endforeach</select></div>
                    <div class="col-md-4"><label class="form-label">Review decision</label><select name="review_decision" class="form-select" required>@foreach(['accepted'=>'Accept suggestion','modified'=>'Modify suggestion','rejected'=>'Reject suggestion'] as $value=>$label)<option value="{{ $value }}" @selected(old('review_decision', $triage?->review_status) === $value)>{{ $label }}</option>@endforeach</select></div>
                    <div class="col-12"><label class="form-label">Review notes</label><textarea name="review_notes" class="form-control" placeholder="Required when modifying or rejecting">{{ old('review_notes', $triage?->review_notes) }}</textarea></div>
                    <div class="col-12"><button class="btn btn-charcoal">Save official review</button></div>
                </div>
            </form>
        </section>

        @if($case)
        <section class="app-card wip-section">
            <div class="section-title"><div><h2>Case progress</h2><p>{{ $case->case_number }} · {{ str($case->case_status)->replace('_', ' ')->title() }}</p></div><span class="wip-badge">Work in Progress</span></div>
            @forelse($case->actionPlans as $plan)
                <div class="form-section mb-3"><div class="d-flex justify-content-between gap-2"><strong>{{ $plan->title }}</strong><span class="status-badge status-{{ $plan->student_acknowledgment_status }}">{{ str($plan->student_acknowledgment_status)->replace('_', ' ')->title() }}</span></div><p class="small text-muted mt-2 mb-2">{{ $plan->summary }}</p>@if($plan->items->isNotEmpty())<ol class="small mb-0">@foreach($plan->items as $item)<li>{{ $item->description }}</li>@endforeach</ol>@endif</div>
            @empty
                <div class="empty-state"><strong>No action plan yet</strong>Document the consultation outcome after the appointment.</div>
            @endforelse
            @if($case->notes->isNotEmpty())<div class="privacy-note">{{ $case->notes->count() }} locked faculty/case-team note(s) are stored in this case record.</div>@endif
        </section>
        @endif
    </div>

    <div class="col-xl-5">
        <section class="app-card">
            <div class="section-title"><div><h2>Smart scheduling</h2><p>Only slots without student, faculty, appointment, or verified class conflicts are listed.</p></div><span class="status-badge status-active">10% core</span></div>
            @if(!$requestItem->human_validated_at)
                <div class="system-note">Complete the human review before proposing a schedule.</div>
            @elseif(!$appointment)
                <form method="POST" action="{{ route('faculty.requests.approve', $requestItem) }}">@csrf
                    <label class="form-label">Recommended conflict-free slot</label>
                    <div class="d-grid gap-2 mb-3">
                        @forelse($availableSlots as $slot)
                            <label class="form-section d-flex gap-3 align-items-start"><input class="form-check-input mt-1" type="radio" name="appointment_slot_id" value="{{ $slot->id }}" @checked(old('appointment_slot_id') == $slot->id || ($loop->first && !old('appointment_slot_id'))) required><span><strong>{{ $slot->slot_date->format('D, M d, Y') }} · {{ \Carbon\Carbon::parse($slot->start_time)->format('g:i A') }}–{{ \Carbon\Carbon::parse($slot->end_time)->format('g:i A') }}</strong><br><small class="text-muted">{{ $slot->consultation_mode }} · {{ $slot->location_or_link }}<br>Score {{ $slot->recommendation_score }}: {{ $slot->recommendation_reason }}</small></span></label>
                        @empty
                            <div class="empty-state"><strong>No conflict-free slots</strong>Add or adjust availability first.</div>
                        @endforelse
                    </div>
                    <label class="form-label">Note for student</label><textarea class="form-control mb-3" name="faculty_note">{{ old('faculty_note') }}</textarea>
                    <button class="btn btn-charcoal w-100" @disabled($availableSlots->isEmpty())>Propose selected schedule</button>
                </form>
            @else
                <div class="detail-grid"><div class="detail-item"><span>Date</span><strong>{{ $appointment->scheduled_date?->format('M d, Y') }}</strong></div><div class="detail-item"><span>Time</span><strong>{{ \Carbon\Carbon::parse($appointment->start_time)->format('g:i A') }}–{{ \Carbon\Carbon::parse($appointment->end_time)->format('g:i A') }}</strong></div><div class="detail-item"><span>Mode</span><strong>{{ $appointment->meeting_mode }}</strong></div><div class="detail-item"><span>Status</span><strong><span class="status-badge status-{{ $appointment->appointment_status }}">{{ str($appointment->appointment_status)->replace('_', ' ')->title() }}</span></strong></div></div>
                @if($appointment->appointment_status === 'reschedule_requested')
                    <hr><h3 class="mb-2">Respond to schedule change</h3><p class="small text-muted">Student note: {{ $appointment->student_response_note }}</p>
                    <form method="POST" action="{{ route('faculty.requests.reschedule', $requestItem) }}">@csrf<select name="appointment_slot_id" class="form-select mb-2" required><option value="">Choose a new conflict-free slot</option>@foreach($availableSlots as $slot)<option value="{{ $slot->id }}">{{ $slot->slot_date->format('M d') }} · {{ \Carbon\Carbon::parse($slot->start_time)->format('g:i A') }} · {{ $slot->consultation_mode }}</option>@endforeach</select><textarea name="reason" class="form-control mb-2" required placeholder="Reason or response for the new schedule">{{ old('reason') }}</textarea><button class="btn btn-charcoal w-100" @disabled($availableSlots->isEmpty())>Propose replacement slot</button></form>
                @endif
            @endif
        </section>

        @if($appointment && in_array($appointment->appointment_status, ['confirmed','scheduled','rescheduled']))
        <section class="app-card wip-section">
            <div class="section-title"><div><h2>Document consultation</h2><p>Record attendance, outcome, action plan, and follow-up in one transaction.</p></div><span class="wip-badge">Work in Progress</span></div>
            <form method="POST" action="{{ route('faculty.appointments.complete', $appointment) }}">@csrf
                <div class="mb-3"><label class="form-label">Attendance</label><select name="attendance_status" class="form-select" required>@foreach(['completed'=>'Completed','student_missed'=>'Student missed','provider_missed'=>'Provider missed','interrupted'=>'Interrupted'] as $value=>$label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></div>
                <div class="mb-3"><label class="form-label">Outcome summary</label><textarea name="outcome_summary" class="form-control" placeholder="Required for completed consultations">{{ old('outcome_summary') }}</textarea></div>
                <div class="mb-3"><label class="form-label">Locked faculty case note</label><textarea name="case_note" class="form-control">{{ old('case_note') }}</textarea></div>
                <div class="form-section"><div class="form-section-title">Optional action plan</div><input name="action_plan_title" class="form-control mb-2" placeholder="Action plan title" value="{{ old('action_plan_title') }}"><textarea name="action_plan_summary" class="form-control mb-2" placeholder="Plan summary">{{ old('action_plan_summary') }}</textarea><textarea name="action_items" class="form-control mb-2" placeholder="One action item per line">{{ old('action_items') }}</textarea><div class="row g-2"><div class="col-md-6"><label class="form-label">Target completion</label><input type="date" name="target_completion_date" class="form-control" value="{{ old('target_completion_date') }}"></div><div class="col-md-6"><label class="form-label">Follow-up date</label><input type="date" name="follow_up_at" class="form-control" value="{{ old('follow_up_at') }}"></div></div></div>
                <button class="btn btn-charcoal w-100 mt-3">Save consultation outcome</button>
            </form>
        </section>
        @endif

        @if($case && !in_array($case->case_status, ['closed','cancelled']))
        <section class="app-card wip-section">
            <div class="section-title"><div><h2>Refer or close case</h2><p>Only minimum-necessary information is shared with another office.</p></div><span class="wip-badge">Work in Progress</span></div>
            <details class="form-section"><summary class="form-section-title mb-0">Create referral</summary>
                <form class="mt-3" method="POST" action="{{ route('faculty.cases.refer', $case) }}">@csrf
                    <div class="row g-2"><div class="col-md-6"><label class="form-label">Destination</label><select name="target_role" class="form-select" required><option value="dean">Dean</option><option value="guidance_sao">Guidance / Student Affairs</option></select></div><div class="col-md-6"><label class="form-label">Named recipient (optional)</label><select name="target_user_id" class="form-select"><option value="">Office queue</option>@foreach($referralTargets as $target)<option value="{{ $target->id }}">{{ $target->name }} — {{ $target->roleLabel() }}</option>@endforeach</select></div></div>
                    <div class="row g-2 mt-1"><div class="col-md-6"><label class="form-label">Support office</label><select name="target_office_type" class="form-select"><option value="">Not applicable</option><option value="guidance">Guidance</option><option value="student_affairs">Student Affairs</option></select></div><div class="col-md-6"><label class="form-label">Urgency</label><select name="urgency" class="form-select">@foreach(['routine','priority','urgent','emergency'] as $value)<option value="{{ $value }}">{{ ucfirst($value) }}</option>@endforeach</select></div></div>
                    <label class="form-label mt-2">Referral reason</label><textarea name="referral_reason" class="form-control" required></textarea><label class="form-label mt-2">Minimum-necessary summary</label><textarea name="minimum_necessary_summary" class="form-control" required></textarea><label class="form-label mt-2">Consent status</label><select name="consent_status" class="form-select" required>@foreach(['not_required'=>'Not required','pending'=>'Pending','granted'=>'Granted','declined'=>'Declined','emergency_exception'=>'Emergency exception'] as $value=>$label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select><textarea name="consent_exception_reason" class="form-control mt-2" placeholder="Required for emergency exception"></textarea><button class="btn btn-charcoal mt-3">Send referral</button>
                </form>
            </details>
            <details class="form-section mt-3"><summary class="form-section-title mb-0">Close resolved case</summary><form class="mt-3" method="POST" action="{{ route('faculty.cases.close', $case) }}">@csrf<textarea name="closure_summary" class="form-control mb-2" minlength="20" required placeholder="Final resolution and closure basis"></textarea><button class="btn btn-outline-charcoal">Close case</button></form></details>
        </section>
        @endif
    </div>
</div>
@endsection
