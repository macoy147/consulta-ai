@extends('layouts.dashboard')
@section('title','Appointments - CONSULTA.AI')
@section('content')
<div class="page-heading"><div><h1>{{ $facultyView ? 'Appointment schedule' : 'Appointments' }}</h1><span class="small text-muted">Philippine time (UTC+8)</span></div></div>

<div class="app-card">
    @if($facultyView)
    <div class="table-responsive"><table class="table"><thead><tr><th>Student / Request</th><th>Schedule</th><th>Mode / Location</th><th>Student response</th><th>Status</th><th>Action</th></tr></thead><tbody>
    @forelse($appointments as $appointment)
        @php
            $caseOpen = !in_array($appointment->consultationCase->case_status, ['resolved', 'closed', 'rejected', 'cancelled'], true);
            $isCurrent = (int) $appointment->consultationCase->current_appointment_id === (int) $appointment->id;
            $canRecordAttendance = $isCurrent && $caseOpen && $appointment->status === 'confirmed' && $appointment->scheduled_end->lte(now())
                && (int) $appointment->provider_user_id === (int) auth()->id()
                && \App\Support\CaseAccess::canManage($appointment->consultationCase, auth()->user());
        @endphp
        <tr data-appointment-id="{{ $appointment->id }}">
            <td><strong>{{ $appointment->student->name }}</strong><br><small>{{ $appointment->consultationCase->request->request_number }} · {{ $appointment->consultationCase->request->concern_title }}</small></td>
            <td>{{ $appointment->local_scheduled_start->format('M d, Y') }}<br><small>{{ $appointment->local_scheduled_start->format('g:i A') }}-{{ $appointment->local_scheduled_end->format('g:i A') }}</small></td>
            <td>{{ $appointment->mode }}<br><small>{{ $appointment->location_or_link }}</small></td>
            <td>{{ $appointment->status==='reschedule_requested' ? 'Requested another schedule' : ($appointment->student_confirmed_at ? 'Confirmed' : 'Pending') }}</td>
            <td><strong>Meeting {{ $appointment->meeting_number }}</strong><br><span class="status-badge status-{{ $appointment->status }}">{{ str($appointment->status)->replace('_',' ')->title() }}</span>@unless($isCurrent)<br><small>Previous meeting</small>@endunless</td>
            <td class="appointment-actions"><a class="btn btn-sm btn-outline-charcoal" href="{{ route('faculty.requests.show',$appointment->consultationCase->request) }}">{{ $isCurrent && $caseOpen && $appointment->status==='reschedule_requested' && $appointment->scheduled_start->isFuture() ? 'Review reschedule' : 'View request' }}</a>
                <a class="btn btn-sm btn-outline-charcoal mt-2" href="{{ route('faculty.cases.show', $appointment->consultationCase) }}#meeting-history">View case</a>
                @if($canRecordAttendance)
                    <details class="mt-2"><summary class="small"><strong>Record attendance</strong></summary>
                        <form method="POST" action="{{ route('workflow.appointments.attendance', $appointment) }}" class="form-section mt-2">@csrf<input type="hidden" name="appointment_revision" value="{{ $appointment->revision }}">
                            <label for="attendance-outcome-{{ $appointment->id }}" class="form-label">Outcome</label><select id="attendance-outcome-{{ $appointment->id }}" name="outcome" class="form-select mb-2" required><option value="">Select outcome</option><option value="completed">Completed</option><option value="no_show">No-show</option></select>
                            <label for="attendance-reason-{{ $appointment->id }}" class="form-label">Attendance note</label><textarea id="attendance-reason-{{ $appointment->id }}" name="reason" class="form-control mb-2" rows="2" minlength="5" maxlength="500" required></textarea>
                            <button class="btn btn-sm btn-charcoal">Save attendance</button>
                        </form>
                    </details>
                @endif
            </td>
        </tr>
    @empty<tr><td colspan="6"><div class="empty-state"><strong>No appointments yet</strong></div></td></tr>@endforelse
    </tbody></table></div>
    @else
    <div class="table-responsive"><table class="table"><thead><tr><th>Request</th><th>Assigned staff</th><th>Schedule</th><th>Mode / Location</th><th>Status</th><th>Actions</th></tr></thead><tbody>
    @forelse($appointments as $appointment)
        @php
            $isCurrent = (int) $appointment->consultationCase->current_appointment_id === (int) $appointment->id;
            $canRespond = $isCurrent && $appointment->scheduled_start->isFuture() && !in_array($appointment->consultationCase->case_status, ['resolved', 'closed', 'rejected', 'cancelled'], true);
        @endphp
        <tr data-appointment-id="{{ $appointment->id }}">
            <td><strong>{{ $appointment->consultationCase->request->request_number }}</strong><br><small class="text-muted">{{ $appointment->consultationCase->request->concern_title }}</small></td>
            <td>{{ $appointment->faculty->name }}</td>
            <td>{{ $appointment->local_scheduled_start->format('M d, Y') }}<br><small>{{ $appointment->local_scheduled_start->format('g:i A') }}-{{ $appointment->local_scheduled_end->format('g:i A') }}</small></td>
            <td>{{ $appointment->mode }}<br><small class="text-muted">{{ $appointment->location_or_link ?: 'To be confirmed' }}</small></td>
            <td><strong>Meeting {{ $appointment->meeting_number }}</strong><br><span class="status-badge status-{{ $appointment->status }}">{{ str($appointment->status)->replace('_',' ')->title() }}</span>@unless($isCurrent)<br><small>Previous meeting</small>@endunless</td>
            <td style="min-width:250px">
                <a class="btn btn-sm btn-outline-charcoal mb-2" href="{{ route('student.cases.show', $appointment->consultationCase) }}#meeting-history">View case</a>
                @if($canRespond && $appointment->status==='pending_student_confirmation')
                    <form method="POST" action="{{ route('student.appointments.confirm',$appointment) }}" class="d-inline" onsubmit="return confirm('Confirm this appointment schedule?')">@csrf<input type="hidden" name="appointment_revision" value="{{ $appointment->revision }}"><button class="btn btn-sm btn-charcoal">Confirm</button></form>
                @endif
                @if($canRespond && in_array($appointment->status,['pending_student_confirmation','confirmed']))
                    <details class="mt-2"><summary class="small"><strong>Request another schedule</strong></summary>
                        <form method="POST" action="{{ route('student.appointments.reschedule',$appointment) }}" class="form-section mt-2">@csrf<input type="hidden" name="appointment_revision" value="{{ $appointment->revision }}">
                            <div class="mb-2"><label for="reschedule-date-{{ $appointment->id }}" class="form-label">Preferred new date</label><input id="reschedule-date-{{ $appointment->id }}" type="date" name="requested_date" min="{{ \App\Support\SchoolTime::today()->toDateString() }}" class="form-control" required></div>
                            <div class="mb-2"><label for="reschedule-time-{{ $appointment->id }}" class="form-label">Preferred time (optional)</label><input id="reschedule-time-{{ $appointment->id }}" type="time" name="requested_time" class="form-control"></div>
                            <div class="mb-2"><label for="reschedule-reason-{{ $appointment->id }}" class="form-label">Reason</label><textarea id="reschedule-reason-{{ $appointment->id }}" name="reason" class="form-control" rows="2" minlength="5" maxlength="500" required></textarea></div>
                            <button class="btn btn-sm btn-outline-charcoal">Send request</button>
                        </form>
                    </details>
                @elseif($canRespond && $appointment->status==='reschedule_requested')
                    <div class="small"><strong>Waiting for staff response</strong><br>{{ $appointment->reschedule_reason }}</div>
                @endif
                @if($canRespond && in_array($appointment->status, ['pending_student_confirmation', 'confirmed', 'reschedule_requested'], true))
                    <details class="mt-2"><summary class="small text-danger"><strong>Cancel appointment</strong></summary><form method="POST" action="{{ route('student.appointments.cancel',$appointment) }}" class="mt-2" onsubmit="return confirm('Cancel this appointment?')">@csrf<input type="hidden" name="appointment_revision" value="{{ $appointment->revision }}"><label for="cancel-reason-{{ $appointment->id }}" class="form-label">Cancellation reason</label><textarea id="cancel-reason-{{ $appointment->id }}" name="reason" class="form-control mb-2" rows="2" minlength="5" maxlength="500" required></textarea><button class="btn btn-sm btn-danger">Cancel appointment</button></form></details>
                @endif
                @if($appointment->reschedule_decision_note)<div class="small mt-2"><strong>Staff response:</strong> {{ $appointment->reschedule_decision_note }}</div>@endif
            </td>
        </tr>
    @empty<tr><td colspan="6"><div class="empty-state"><strong>No appointments yet</strong></div></td></tr>@endforelse
    </tbody></table></div>
    @endif
</div>
@endsection
