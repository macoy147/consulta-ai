@extends('layouts.dashboard')
@section('title', 'Appointment Schedule - CONSULTA.AI')

@section('content')
<div class="page-heading">
    <h1>Appointment Schedule</h1>
    <p>Active appointments sorted by nearest schedule.</p>
</div>

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif

<div class="prototype-card">
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead><tr><th>Student</th><th>Concern</th><th>Date</th><th>Time</th><th>Mode</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse($appointments as $appointment)
                <tr>
                    <td>{{ $appointment->student?->name }}</td>
                    <td>{{ $appointment->request?->concern_title }}</td>
                    <td>{{ $appointment->scheduled_date->format('M d, Y') }}</td>
                    <td>{{ \Carbon\Carbon::parse($appointment->start_time)->format('h:i A') }} - {{ \Carbon\Carbon::parse($appointment->end_time)->format('h:i A') }}</td>
                    <td>{{ $appointment->meeting_mode }}</td>
                    <td><span class="status-badge status-{{ strtolower($appointment->appointment_status) }}">{{ ucfirst($appointment->appointment_status) }}</span></td>
                    <td>
                        <form method="POST" action="{{ route('faculty.appointments.complete', $appointment) }}">
                            @csrf
                            <button class="btn btn-sm btn-outline-success" type="submit">Mark Completed</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-4">No active appointments.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-3">{{ $appointments->links() }}</div>
</div>
@endsection
