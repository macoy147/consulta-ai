@extends('layouts.dashboard')
@section('title', 'Appointments - CONSULTA.AI')

@section('content')
<div class="page-heading"><div><h1>Appointments</h1><p>Confirm proposed schedules, request a change, and review appointment history.</p></div></div>

<div class="app-card">
    <div class="table-responsive"><table class="table">
        <thead><tr><th>Request</th><th>Faculty</th><th>Schedule</th><th>Mode / Location</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
        @forelse($appointments as $appointment)
            <tr>
                <td><strong>{{ $appointment->request?->request_number }}</strong><br><small class="text-muted">{{ $appointment->request?->concern_title }}</small></td>
                <td>{{ $appointment->faculty?->name }}</td>
                <td>{{ $appointment->scheduled_date->format('M d, Y') }}<br><small>{{ \Carbon\Carbon::parse($appointment->start_time)->format('g:i A') }}–{{ \Carbon\Carbon::parse($appointment->end_time)->format('g:i A') }}</small></td>
                <td>{{ $appointment->meeting_mode }}<br><small class="text-muted">{{ $appointment->location_or_link ?: 'To be confirmed' }}</small></td>
                <td><span class="status-badge status-{{ strtolower($appointment->appointment_status) }}">{{ str($appointment->appointment_status)->replace('_', ' ') }}</span></td>
                <td style="min-width:240px">
                    @if(in_array($appointment->appointment_status, ['pending_confirmation','rescheduled']))
                        <form method="POST" action="{{ route('student.appointments.confirm', $appointment) }}" class="d-inline">@csrf<button class="btn btn-sm btn-charcoal">Confirm</button></form>
                    @endif
                    @if(in_array($appointment->appointment_status, ['pending_confirmation','confirmed','rescheduled']))
                        <details class="mt-2"><summary class="small"><strong>Request another schedule</strong></summary><form method="POST" action="{{ route('student.appointments.reschedule', $appointment) }}" class="form-section mt-2">@csrf<div class="mb-2"><label class="form-label">Preferred new date</label><input type="date" name="requested_date" min="{{ today()->format('Y-m-d') }}" class="form-control" required></div><div class="mb-2"><label class="form-label">Preferred time (optional)</label><input type="time" name="requested_start_time" class="form-control"></div><div class="mb-2"><label class="form-label">Reason</label><textarea name="reason" class="form-control" rows="2" required></textarea></div><button class="btn btn-sm btn-outline-charcoal">Send request</button></form></details>
                        <details class="mt-2"><summary class="small text-danger"><strong>Cancel appointment</strong></summary><form method="POST" action="{{ route('student.appointments.cancel', $appointment) }}" class="mt-2">@csrf<textarea name="reason" class="form-control mb-2" rows="2" placeholder="Reason for cancellation" required></textarea><button class="btn btn-sm btn-danger">Cancel appointment</button></form></details>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="6"><div class="empty-state"><strong>No appointments yet</strong>Appointments appear after an authorized reviewer proposes a conflict-checked slot.</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $appointments->links() }}
</div>
@endsection
