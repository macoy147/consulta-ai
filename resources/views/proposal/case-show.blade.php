@extends('layouts.dashboard')
@section('title',$case->case_number.' - CONSULTA.AI')
@section('content')
<link rel="stylesheet" href="{{ asset('css/office-records.css') }}">
@php
    $u = auth()->user();
    $rolePrefix = $u->isStudent() ? 'student' : ($u->isFaculty() ? 'faculty' : ($u->isGuidanceSao() ? 'guidance' : 'dean'));
    $terminalCase = in_array($case->case_status, ['resolved', 'closed', 'rejected', 'cancelled'], true);
    $appointment = $canViewFull ? $case->appointment : null;
    $editableStatuses = ['open', 'in_progress', 'awaiting_student', 'resolved', 'closed', 'rejected'];
    $canRecordAttendance = $canWrite && !$terminalCase && $appointment?->status === 'confirmed'
        && $appointment->scheduled_end->lte(now()) && (int) $appointment->provider_user_id === (int) $u->id;
    $noteOld = old('form_context') === 'consultation-note';
@endphp
<div class="page-heading">
    <div><h1>{{ $case->case_number }}</h1><span class="small text-muted">Philippine time (UTC+8)</span>@if($canViewFull)<p>{{ $case->request?->concern_title }}</p>@endif</div>
    <div class="page-actions">@unless($canViewFull)<span class="status-badge">Referral context</span>@endunless<span class="status-badge status-{{ $case->case_status }}">{{ str($case->case_status)->replace('_',' ')->title() }}</span><a class="btn btn-outline-charcoal" href="{{ route($rolePrefix.'.cases.index') }}">Back to cases</a></div>
</div>
<div class="row g-4">
    <div class="col-xl-7">
        <section class="app-card">
            <div class="section-title"><h2>{{ $canViewFull ? 'Consultation case' : 'Referred case' }}</h2></div>
            <div class="detail-grid">
                <div class="detail-item"><span>Student</span><strong>{{ $case->student?->name }}</strong></div>
                <div class="detail-item"><span>Validated priority</span><strong>{{ $case->validatedPriority() ? \App\Support\PriorityLabel::display($case->validatedPriority()) : 'Pending review' }}</strong></div>
                <div class="detail-item"><span>Opened</span><strong>{{ \App\Support\SchoolTime::display($case->opened_at, 'M d, Y g:i A') }}</strong></div>
                @if($canViewFull)
                    <div class="detail-item"><span>Request</span><strong>{{ $case->request?->request_number }}</strong></div>
                    <div class="detail-item"><span>Assigned staff</span><strong>{{ $case->assignedUser?->name }}</strong></div>
                    <div class="detail-item"><span>Appointment</span><strong>{{ $appointment?->local_scheduled_start?->format('M d, Y g:i A') ?? 'Not scheduled' }}</strong>@if($appointment)<br><small>{{ str($appointment->status)->replace('_', ' ')->title() }}</small>@endif</div>
                @endif
            </div>
            @if($canViewFull)<div class="form-section mt-3"><div class="form-section-title">Concern</div><p class="mb-0">{{ $case->request?->concern_description }}</p></div>@endif
            @if($canViewFull && $u->isFaculty() && (int) $case->request?->assigned_faculty_id === (int) $u->id)
                <a class="btn btn-outline-charcoal mt-3" href="{{ route('faculty.requests.show', $case->request) }}#priority-ai-review">Review academic priority</a>
            @endif
        </section>
        @include('proposal.partials.guidance-intake-review')
        @include('proposal.partials.dean-intake-review')
        @if($canViewFull && $case->appointments->isNotEmpty())
            @include('proposal.partials.appointment-history')
        @endif
        <section class="app-card">
            <div class="section-title"><h2>Consultation documentation</h2></div>
            @forelse($case->notes as $note)
                <div class="timeline-item mb-3">
                    <div class="d-flex justify-content-between gap-3"><strong>{{ $note->title ?: str($note->note_type)->title() }}</strong><small>{{ \App\Support\SchoolTime::display($note->created_at, 'M d, Y g:i A') }}</small></div>
                    <div class="small text-muted">{{ $note->author?->name }} · {{ $note->visibility_scope === 'restricted' ? 'Only me' : str($note->visibility_scope)->replace('_',' ')->title() }}</div>
                    <p class="mb-0 mt-1">{{ $note->content }}</p>
                </div>
            @empty<div class="empty-state"><strong>No notes yet</strong></div>@endforelse
            @if($canDocument)
                <form method="POST" action="{{ route('workflow.cases.notes.store',$case) }}" class="form-section mt-3">
                    @csrf
                    <input type="hidden" name="form_context" value="consultation-note">
                    <div class="row g-3">
                        <div class="col-md-5"><label for="note-type" class="form-label">Note type</label><select id="note-type" name="note_type" class="form-select">@foreach(['consultation','follow_up','intervention','resolution','general'] as $type)<option value="{{ $type }}">{{ str($type)->replace('_',' ')->title() }}</option>@endforeach</select></div>
                        <div class="col-md-7"><label for="note-visibility" class="form-label">Visibility</label><select id="note-visibility" name="visibility_scope" class="form-select"><option value="case_team">Case team · same office</option><option value="student_visible">Student-visible</option><option value="restricted">Only me</option></select></div>
                        <div class="col-12"><label for="note-title" class="form-label">Title (optional)</label><input id="note-title" name="title" class="form-control" maxlength="255" value="{{ $noteOld && is_string(old('title')) ? old('title') : '' }}"></div>
                        <div class="col-12"><label for="note-content" class="form-label">Documentation</label><textarea id="note-content" name="content" class="form-control" rows="4" minlength="5" maxlength="5000" required>{{ $noteOld && is_string(old('content')) ? old('content') : '' }}</textarea></div>
                    </div>
                    @if($transcriptionAppointments->isNotEmpty())
                        @include('proposal.partials.session-transcription')
                    @endif
                    @if(config('session_summary.enabled'))
                        @include('proposal.partials.session-summary')
                    @endif
                    <button class="btn btn-charcoal mt-3">Save documentation</button>
                </form>
            @endif
        </section>
        @include('proposal.partials.office-records')
        @if($canViewFull)
            @include('proposal.partials.action-plans')
            <section class="app-card">
                <div class="section-title"><h2>Case activity</h2></div>
                @if(($caseEvents ?? collect())->isNotEmpty())
                    <ol class="case-activity">
                        @foreach($caseEvents as $event)
                            <li class="timeline-item">
                                <div class="d-flex justify-content-between flex-wrap gap-2"><strong>{{ $event->label }}</strong><time datetime="{{ $event->occurred_at?->toIso8601String() }}">{{ \App\Support\SchoolTime::display($event->occurred_at, 'M d, Y g:i A') }}</time></div>
                                <div class="small text-muted">{{ $event->actor?->name ?? 'System' }}</div>
                                @if($event->reason)<p>{{ $event->reason }}</p>@endif
                                @if(data_get($event->metadata, 'previous_schedule') || data_get($event->metadata, 'new_schedule'))
                                    <div class="schedule-change">
                                        <small>{{ data_get($event->metadata, 'schedule_timezone', 'UTC') === 'Asia/Manila' ? 'Philippine time (UTC+8)' : 'UTC' }}</small>
                                        @if(data_get($event->metadata, 'previous_schedule'))<div><strong>Previous schedule:</strong> {{ data_get($event->metadata, 'previous_schedule') }}</div>@endif
                                        @if(data_get($event->metadata, 'new_schedule'))<div><strong>New schedule:</strong> {{ data_get($event->metadata, 'new_schedule') }}</div>@endif
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                @else
                    <div class="empty-state"><strong>No activity recorded</strong></div>
                @endif
            </section>
        @endif
    </div>
    <div class="col-xl-5">
        @if($canWrite)
            @if($canProposeFollowUp ?? false)
                <section class="app-card" id="follow-up">
                    <div class="section-title"><h2>Schedule follow-up</h2></div>
                    <form method="GET" action="{{ route('faculty.cases.show', $case) }}#follow-up" class="mb-3">
                        <label for="follow-up-date" class="form-label">Choose date</label>
                        <input id="follow-up-date" name="follow_up_date" type="date" class="form-control" min="{{ $followUpMinimumDate }}" max="{{ $followUpMaximumDate }}" value="{{ $followUpDate }}" required @if($followUpDateError) aria-invalid="true" aria-describedby="follow-up-date-error" @endif>
                        <div class="d-flex flex-wrap gap-2 mt-2"><button class="btn btn-outline-charcoal">Show times</button><a class="btn btn-outline-charcoal" href="{{ route('faculty.cases.show', $case) }}#follow-up">Earliest times</a></div>
                    </form>
                    @if($followUpDateError)<div id="follow-up-date-error" class="alert alert-warning" role="alert">{{ $followUpDateError }}</div>
                    @elseif($followUpCandidates->isEmpty())<div class="alert alert-info" role="status">{{ $followUpDate ? 'No conflict-free times on this date.' : 'No conflict-free times are available.' }}</div>@endif
                    <form method="POST" action="{{ route('faculty.cases.appointments.store', $case) }}">
                        @csrf
                        <input type="hidden" name="form_context" value="follow-up-appointment">
                        <input type="hidden" name="current_appointment_id" value="{{ $appointment->id }}">
                        <input type="hidden" name="appointment_revision" value="{{ $appointment->revision }}">
                        <label for="follow-up-slot" class="form-label">Available time</label>
                        <select id="follow-up-slot" name="candidate_key" class="form-select mb-3" required>
                            <option value="">Select a time</option>
                            @foreach($followUpCandidates as $slot)<option value="{{ $slot->key }}">{{ $slot->start->format('D, M d · g:i A') }}–{{ $slot->end->format('g:i A') }} · {{ $slot->mode }}</option>@endforeach
                        </select>
                        <label for="follow-up-reason" class="form-label">Reason for follow-up</label>
                        <textarea id="follow-up-reason" name="reason" class="form-control" rows="3" minlength="5" maxlength="500" required>{{ old('form_context') === 'follow-up-appointment' && is_string(old('reason')) ? old('reason') : '' }}</textarea>
                        <button class="btn btn-charcoal mt-3" @disabled($followUpCandidates->isEmpty())>Propose follow-up</button>
                    </form>
                </section>
            @endif
            @if($canRecordAttendance)
                <section class="app-card">
                    <div class="section-title"><h2>Record attendance</h2></div>
                    <form method="POST" action="{{ route('workflow.appointments.attendance', $appointment) }}">@csrf<input type="hidden" name="appointment_revision" value="{{ $appointment->revision }}">
                        <label for="attendance-outcome" class="form-label">Outcome</label><select id="attendance-outcome" name="outcome" class="form-select mb-3" required><option value="">Select outcome</option><option value="completed">Completed</option><option value="no_show">No-show</option></select>
                        <label for="attendance-reason" class="form-label">Attendance note</label><textarea id="attendance-reason" name="reason" class="form-control" rows="3" minlength="5" maxlength="2000" required></textarea>
                        <button class="btn btn-charcoal mt-3">Save attendance</button>
                    </form>
                </section>
            @endif
            <section class="app-card">
                <div class="section-title"><h2>Case status</h2></div>
                @if($terminalCase)
                    @if($case->resolution_summary)<p>{{ $case->resolution_summary }}</p>@endif
                    <form method="POST" action="{{ route('workflow.cases.reopen', $case) }}">@csrf
                        <input type="hidden" name="current_appointment_id" value="{{ $appointment?->id ?? 0 }}"><input type="hidden" name="appointment_revision" value="{{ $appointment?->revision ?? 0 }}">
                        <label for="reopen-reason" class="form-label">Reason for reopening</label><textarea id="reopen-reason" name="reason" class="form-control" rows="3" minlength="5" maxlength="2000" required></textarea>
                        <button class="btn btn-outline-charcoal mt-3">Reopen case</button>
                    </form>
                @else
                <form method="POST" action="{{ route('workflow.cases.update',$case) }}">
                    @csrf<input type="hidden" name="appointment_revision" value="{{ $appointment?->revision ?? 0 }}"><input type="hidden" name="current_appointment_id" value="{{ $appointment?->id ?? 0 }}"> @method('PATCH')
                    <label for="case-status" class="form-label">Change status</label><select id="case-status" name="case_status" class="form-select mb-3" required onchange="document.getElementById('case-resolution').required = ['resolved', 'closed', 'rejected'].includes(this.value)"><option value="" @selected(!in_array($case->case_status, $editableStatuses, true))>Select status</option>@foreach($editableStatuses as $status)<option value="{{ $status }}" @selected($case->case_status === $status)>{{ str($status)->replace('_',' ')->title() }}</option>@endforeach</select>
                    <label for="case-resolution" class="form-label">Resolution / status note</label><textarea id="case-resolution" name="resolution_summary" class="form-control" rows="4" minlength="5" maxlength="5000">{{ $case->resolution_summary }}</textarea>
                    <button class="btn btn-charcoal mt-3">Update case</button>
                </form>
                @endif
            </section>
            @unless($terminalCase)
            <section class="app-card">
                <div class="section-title"><h2>Refer this case</h2></div>
                <form method="POST" action="{{ route('workflow.cases.referrals.store',$case) }}">
                    @csrf
                    <label for="referral-role" class="form-label">Target role</label><select id="referral-role" name="target_role" class="form-select mb-3"><option value="dean">Dean</option><option value="guidance_sao">Guidance / SAO</option></select>
                    <label for="referral-recipient" class="form-label">Recipient</label><select id="referral-recipient" name="target_user_id" class="form-select mb-3" required><option value="">Select recipient</option>@foreach($recipients as $recipient)<option value="{{ $recipient->id }}" @selected((string) old('target_user_id') === (string) $recipient->id)>{{ $recipient->name }} · {{ $recipient->roleLabel() }}</option>@endforeach</select>
                    <label for="referral-office" class="form-label">Target office (optional)</label><input id="referral-office" name="target_office" class="form-control mb-3" maxlength="255" value="{{ old('target_office') }}">
                    <label for="referral-reason" class="form-label">Reason</label><textarea id="referral-reason" name="reason" class="form-control mb-3" rows="3" minlength="5" maxlength="2000" required>{{ old('reason') }}</textarea>
                    <label for="referral-summary" class="form-label">Minimum necessary summary</label><textarea id="referral-summary" name="minimum_necessary_summary" class="form-control" rows="3" minlength="5" maxlength="3000" required>{{ old('minimum_necessary_summary') }}</textarea>
                    @include('proposal.partials.hitl-safety-handoff')
                    <button class="btn btn-outline-charcoal mt-3">Create referral</button>
                </form>
            </section>
            @endunless
        @endif
        <section class="app-card">
            <div class="section-title"><h2>Referral history</h2></div>
            @forelse($case->referrals as $referral)
                <div class="form-section mb-2">
                    <strong>{{ $referral->referral_number }}</strong><br><small>{{ str($referral->target_role)->replace('_',' ')->title() }} · {{ str($referral->status)->replace('_',' ')->title() }}</small>
                    @unless($u->isStudent())
                        <p class="mb-2 mt-1">{{ $referral->reason }}</p>
                        <div class="form-section-title">Shared summary</div><p class="mb-0">{{ $referral->minimum_necessary_summary }}</p>
                        @if(\App\Support\CaseAccess::canUpdateReferral($referral, $u))
                            <form method="POST" action="{{ route('workflow.referrals.update', $referral) }}" class="mt-3">
                                @csrf @method('PATCH')
                                <label for="referral-status-{{ $referral->id }}" class="form-label">Referral status</label><select id="referral-status-{{ $referral->id }}" name="status" class="form-select mb-2">@foreach(\App\Support\CaseAccess::referralStatuses($referral) as $status)<option value="{{ $status }}" @selected($referral->status === $status)>{{ str($status)->replace('_',' ')->title() }}</option>@endforeach</select>
                                <button class="btn btn-outline-charcoal btn-sm">Update referral</button>
                            </form>
                        @endif
                    @endunless
                </div>
            @empty<div class="empty-state"><strong>No referrals</strong></div>@endforelse
        </section>
    </div>
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/office-records.js') }}" defer></script>
@if($canDocument && config('session_summary.enabled'))<script src="{{ asset('js/session-summary.js') }}" defer></script>@endif
@if($canDocument && $transcriptionAppointments->isNotEmpty())<script src="{{ asset('js/session-transcription.js') }}" defer></script>@endif
@endpush
