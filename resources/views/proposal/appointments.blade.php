@extends('layouts.dashboard')
@section('title','Appointments - CONSULTA.AI')
@section('content')
<div class="page-heading"><div><h1>{{ $facultyView ? 'Appointment schedule' : 'Appointments' }}</h1><p>{{ $facultyView ? 'Smart-scheduling proposals and student confirmations.' : 'Confirm proposed schedules, request a change, and review appointment history.' }}</p></div></div>

<div class="app-card">
    @if($facultyView)
    <div class="table-responsive"><table class="table"><thead><tr><th>Student / Request</th><th>Schedule</th><th>Mode / Location</th><th>Student response</th><th>Status</th><th>Action</th></tr></thead><tbody>
    @forelse($appointments as $appointment)
        <tr>
            <td><strong>{{ $appointment->student->name }}</strong><br><small>{{ $appointment->consultationCase->request->request_number }} · {{ $appointment->consultationCase->request->concern_title }}</small></td>
            <td>{{ $appointment->scheduled_start->format('M d, Y') }}<br><small>{{ $appointment->scheduled_start->format('g:i A') }}-{{ $appointment->scheduled_end->format('g:i A') }}</small></td>
            <td>{{ $appointment->mode }}<br><small>{{ $appointment->location_or_link }}</small></td>
            <td>{{ $appointment->status==='reschedule_requested' ? 'Requested another schedule' : ($appointment->student_confirmed_at ? 'Confirmed' : 'Pending') }}</td>
            <td><span class="status-badge status-{{ $appointment->status }}">{{ str($appointment->status)->replace('_',' ')->title() }}</span></td>
            <td><a class="btn btn-sm btn-outline-charcoal" href="{{ route('faculty.requests.show',$appointment->consultationCase->request) }}">{{ $appointment->status==='reschedule_requested'?'Review reschedule':'View request' }}</a></td>
        </tr>
    @empty<tr><td colspan="6"><div class="empty-state"><strong>No appointments yet</strong>Accepted requests appear here after a conflict-free slot is proposed.</div></td></tr>@endforelse
    </tbody></table></div>
    @else
    <div class="table-responsive"><table class="table"><thead><tr><th>Request</th><th>Faculty</th><th>Schedule</th><th>Mode / Location</th><th>Status</th><th>Actions</th></tr></thead><tbody>
    @forelse($appointments as $appointment)
        <tr>
            <td><strong>{{ $appointment->consultationCase->request->request_number }}</strong><br><small class="text-muted">{{ $appointment->consultationCase->request->concern_title }}</small></td>
            <td>{{ $appointment->faculty->name }}</td>
            <td>{{ $appointment->scheduled_start->format('M d, Y') }}<br><small>{{ $appointment->scheduled_start->format('g:i A') }}-{{ $appointment->scheduled_end->format('g:i A') }}</small></td>
            <td>{{ $appointment->mode }}<br><small class="text-muted">{{ $appointment->location_or_link ?: 'To be confirmed' }}</small></td>
            <td><span class="status-badge status-{{ $appointment->status }}">{{ str($appointment->status)->replace('_',' ')->title() }}</span></td>
            <td style="min-width:250px">
                @if($appointment->status==='pending_student_confirmation')
                    <form method="POST" action="{{ route('student.appointments.confirm',$appointment) }}" class="d-inline" onsubmit="return confirm('Confirm this appointment schedule?')">@csrf<button class="btn btn-sm btn-charcoal">Confirm</button></form>
                @endif
                @if(in_array($appointment->status,['pending_student_confirmation','confirmed']))
                    <details class="mt-2"><summary class="small"><strong>Request another schedule</strong></summary>
                        <form method="POST" action="{{ route('student.appointments.reschedule',$appointment) }}" class="form-section mt-2">@csrf
                            <div class="mb-2"><label class="form-label">Preferred new date</label><input type="date" name="requested_date" min="{{ today()->toDateString() }}" class="form-control" required></div>
                            <div class="mb-2"><label class="form-label">Preferred time (optional)</label><input type="time" name="requested_time" class="form-control"></div>
                            <div class="mb-2"><label class="form-label">Reason</label><textarea name="reason" class="form-control" rows="2" minlength="5" required></textarea></div>
                            <button class="btn btn-sm btn-outline-charcoal">Send request</button>
                        </form>
                    </details>
                    <details class="mt-2"><summary class="small text-danger"><strong>Cancel appointment</strong></summary><form method="POST" action="{{ route('student.appointments.cancel',$appointment) }}" class="mt-2" onsubmit="return confirm('Cancel this appointment?')">@csrf<textarea name="reason" class="form-control mb-2" rows="2" minlength="5" placeholder="Reason for cancellation" required></textarea><button class="btn btn-sm btn-danger">Cancel appointment</button></form></details>
                @elseif($appointment->status==='reschedule_requested')
                    <div class="small"><strong>Waiting for faculty response</strong><br>{{ $appointment->reschedule_reason }}</div>
                @endif
                @if($appointment->reschedule_decision_note)<div class="small mt-2"><strong>Faculty response:</strong> {{ $appointment->reschedule_decision_note }}</div>@endif
            </td>
        </tr>
    @empty<tr><td colspan="6"><div class="empty-state"><strong>No appointments yet</strong>Appointments appear after faculty accepts a request and proposes a conflict-free slot.</div></td></tr>@endforelse
    </tbody></table></div>
    @endif
</div>
@endsection
