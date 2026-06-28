@extends('layouts.dashboard')
@section('title', 'Appointment Status - CONSULTA.AI')

@section('content')
<div class="page-heading">
    <h1>Appointment Status</h1>
    <p>Scheduled and active consultation appointments.</p>
</div>

<div class="prototype-card">
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead><tr><th>Concern</th><th>Faculty</th><th>Date</th><th>Time</th><th>Mode</th><th>Location / Link</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($appointments as $appointment)
                <tr>
                    <td>{{ $appointment->request?->concern_title }}</td>
                    <td>{{ $appointment->faculty?->name }}</td>
                    <td>{{ $appointment->scheduled_date->format('M d, Y') }}</td>
                    <td>{{ \Carbon\Carbon::parse($appointment->start_time)->format('h:i A') }} - {{ \Carbon\Carbon::parse($appointment->end_time)->format('h:i A') }}</td>
                    <td>{{ $appointment->meeting_mode }}</td>
                    <td>{{ $appointment->location_or_link }}</td>
                    <td><span class="status-badge status-{{ strtolower($appointment->appointment_status) }}">{{ ucfirst($appointment->appointment_status) }}</span></td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-4">No active appointments yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-3">{{ $appointments->links() }}</div>
</div>
@endsection
