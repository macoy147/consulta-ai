@extends('layouts.dashboard')
@section('title', 'Appointment schedule - CONSULTA.AI')

@section('content')
<div class="page-heading"><div><h1>Appointment schedule</h1><p>Smart-scheduling proposals and student confirmation are part of the 10% core. Consultation outcomes are retained as work in progress.</p></div></div>

<div class="app-card">
    <form method="GET" class="row g-2 mb-3"><div class="col-md-4"><select name="status" class="form-select"><option value="">All statuses</option>@foreach(['pending_confirmation','confirmed','reschedule_requested','rescheduled','completed','missed','cancelled'] as $status)<option value="{{ $status }}" @selected(request('status') === $status)>{{ str($status)->replace('_', ' ')->title() }}</option>@endforeach</select></div><div class="col-md-2 d-grid"><button class="btn btn-outline-charcoal">Filter</button></div></form>
    <div class="table-responsive"><table class="table"><thead><tr><th>Student / Request</th><th>Schedule</th><th>Mode / Location</th><th>Student response</th><th>Status</th><th>Consultation outcome · WIP</th></tr></thead><tbody>
        @forelse($appointments as $appointment)
        <tr>
            <td><strong>{{ $appointment->student?->name }}</strong><br><a href="{{ route('faculty.requests.show', $appointment->request) }}">{{ $appointment->request?->request_number }}</a><br><small class="text-muted">{{ $appointment->request?->concern_title }}</small></td>
            <td>{{ $appointment->scheduled_date->format('M d, Y') }}<br><small>{{ \Carbon\Carbon::parse($appointment->start_time)->format('g:i A') }}–{{ \Carbon\Carbon::parse($appointment->end_time)->format('g:i A') }}</small></td>
            <td>{{ $appointment->meeting_mode }}<br><small class="text-muted">{{ $appointment->location_or_link }}</small></td>
            <td><span class="status-badge status-{{ $appointment->student_response_status }}">{{ str($appointment->student_response_status)->replace('_', ' ') }}</span>@if($appointment->student_response_note)<div class="small text-muted mt-1">{{ $appointment->student_response_note }}</div>@endif</td>
            <td><span class="status-badge status-{{ strtolower($appointment->appointment_status) }}">{{ str($appointment->appointment_status)->replace('_', ' ') }}</span></td>
            <td style="min-width:320px">
                @if(in_array($appointment->appointment_status, ['confirmed','scheduled','rescheduled']))
                <details><summary class="small"><strong>Document consultation</strong> <span class="wip-badge">WIP</span></summary>
                    <form method="POST" action="{{ route('faculty.appointments.complete', $appointment) }}" class="form-section mt-2">@csrf
                        <div class="mb-2"><label class="form-label">Attendance</label><select name="attendance_status" class="form-select"><option value="completed">Completed</option><option value="student_missed">Student missed</option><option value="provider_missed">Provider missed</option><option value="interrupted">Interrupted</option></select></div>
                        <div class="mb-2"><label class="form-label">Outcome summary</label><textarea name="outcome_summary" class="form-control" rows="3" placeholder="Student-visible consultation outcome"></textarea></div>
                        <div class="mb-2"><label class="form-label">Restricted faculty case note</label><textarea name="case_note" class="form-control" rows="3" placeholder="Internal professional note (optional)"></textarea></div>
                        <div class="mb-2"><label class="form-label">Action plan title</label><input name="action_plan_title" class="form-control" placeholder="Optional action plan"></div>
                        <div class="mb-2"><label class="form-label">Action plan summary</label><textarea name="action_plan_summary" class="form-control" rows="2"></textarea></div>
                        <div class="mb-2"><label class="form-label">Action items (one per line)</label><textarea name="action_items" class="form-control" rows="3"></textarea></div>
                        <div class="row g-2 mb-2"><div class="col"><label class="form-label">Target completion</label><input type="date" name="target_completion_date" min="{{ today()->format('Y-m-d') }}" class="form-control"></div><div class="col"><label class="form-label">Follow-up date</label><input type="date" name="follow_up_at" min="{{ today()->addDay()->format('Y-m-d') }}" class="form-control"></div></div>
                        <button class="btn btn-sm btn-charcoal">Save outcome</button>
                    </form>
                </details>
                @else<span class="text-muted small">No action required</span>@endif
            </td>
        </tr>
        @empty<tr><td colspan="6"><div class="empty-state"><strong>No appointments</strong>Propose a recommended slot from the consultation queue.</div></td></tr>@endforelse
    </tbody></table></div>
    {{ $appointments->links() }}
</div>
@endsection
