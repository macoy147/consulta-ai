@extends('layouts.dashboard')
@section('title', 'Faculty Dashboard - CONSULTA.AI')

@section('content')
<div class="page-heading">
    <h1>Faculty Dashboard</h1>
    <p>Review requests, manage availability, and track appointments.</p>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-3"><div class="metric-card"><div class="text-muted">Pending</div><div class="metric-number">{{ $pendingRequests }}</div></div></div>
    <div class="col-md-3"><div class="metric-card"><div class="text-muted">Today</div><div class="metric-number">{{ $todayAppointments }}</div></div></div>
    <div class="col-md-3"><div class="metric-card"><div class="text-muted">Available Slots</div><div class="metric-number">{{ $availableSlots }}</div></div></div>
    <div class="col-md-3"><div class="metric-card"><div class="text-muted">High Priority</div><div class="metric-number">{{ $highPriority }}</div></div></div>
</div>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="prototype-card p-4">
            <div class="d-flex justify-content-between mb-3">
                <h4 class="mb-0">Request Queue Preview</h4>
                <a href="{{ route('faculty.queue.index') }}" class="btn btn-sm btn-outline-primary">Open Queue</a>
            </div>

            <div class="table-responsive">
                <table class="table align-middle">
                    <thead><tr><th>Student</th><th>Concern</th><th>Priority</th><th>Status</th></tr></thead>
                    <tbody>
                    @forelse($requests as $request)
                        <tr>
                            <td>{{ $request->student?->name }}</td>
                            <td>{{ $request->concern_title }}</td>
                            <td><span class="priority-badge priority-{{ strtolower($request->priority) }}">{{ $request->priority }}</span></td>
                            <td><span class="status-badge status-{{ strtolower($request->request_status) }}">{{ ucfirst($request->request_status) }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-4">No requests yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="prototype-card p-4">
            <h4>Today’s Appointments</h4>
            @forelse($todaysSchedules as $schedule)
                <div class="border-bottom py-2">
                    <strong>{{ $schedule->student?->name }}</strong>
                    <div class="text-muted small">
                        {{ \Carbon\Carbon::parse($schedule->start_time)->format('h:i A') }} -
                        {{ \Carbon\Carbon::parse($schedule->end_time)->format('h:i A') }}
                    </div>
                </div>
            @empty
                <p class="text-muted mb-0">No appointments today.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
