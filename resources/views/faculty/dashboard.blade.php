@extends('layouts.dashboard')
@section('title', 'Faculty overview - CONSULTA.AI')

@section('content')
<div class="page-heading"><div><h1>Faculty overview</h1><p>Review routed concerns, validate automated suggestions, coordinate smart schedules, and document consultation outcomes.</p></div><div class="page-actions"><a href="{{ route('faculty.queue.index') }}" class="btn btn-charcoal">Open consultation queue</a></div></div>

<div class="row g-3 mb-4">
    <div class="col-6 col-xl"><div class="metric-card"><div class="metric-label">Awaiting review</div><div class="metric-number">{{ $pendingRequests }}</div></div></div>
    <div class="col-6 col-xl"><div class="metric-card"><div class="metric-label">Today</div><div class="metric-number">{{ $todayAppointments }}</div></div></div>
    <div class="col-6 col-xl"><div class="metric-card"><div class="metric-label">Available slots</div><div class="metric-number">{{ $availableSlots }}</div></div></div>
    <div class="col-6 col-xl"><div class="metric-card"><div class="metric-label">High / Urgent</div><div class="metric-number">{{ $highPriority }}</div></div></div>
    <div class="col-6 col-xl"><div class="metric-card"><div class="metric-label">Active cases</div><div class="metric-number">{{ $activeCases }}</div></div></div>
</div>

<div class="row g-4">
    <div class="col-xl-8">
        <div class="app-card">
            <div class="section-title"><div><h2>Priority queue</h2><p>Human review is required before scheduling</p></div><a class="btn btn-sm btn-outline-charcoal" href="{{ route('faculty.queue.index') }}">Full queue</a></div>
            <div class="table-responsive"><table class="table"><thead><tr><th>Reference</th><th>Student</th><th>Concern</th><th>Academic context</th><th>Priority</th><th>Status</th><th></th></tr></thead><tbody>
                @forelse($requests as $item)
                    <tr><td><strong>{{ $item->request_number }}</strong></td><td>{{ $item->student?->name }}</td><td>{{ $item->concern_title }}<br><small class="text-muted">{{ $item->category }}</small></td><td>{{ $item->studyLoadItem?->classOffering?->subject?->code ?? 'General' }}</td><td><span class="priority-badge priority-{{ strtolower($item->priority) }}">{{ $item->priority }}</span></td><td><span class="status-badge status-{{ strtolower($item->request_status) }}">{{ str($item->request_status)->replace('_', ' ') }}</span></td><td><a class="btn btn-sm btn-outline-charcoal" href="{{ route('faculty.requests.show', $item) }}">Review</a></td></tr>
                @empty<tr><td colspan="7"><div class="empty-state"><strong>Queue is clear</strong>No consultation requests are currently assigned to you.</div></td></tr>@endforelse
            </tbody></table></div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="app-card">
            <div class="section-title"><div><h2>Today’s schedule</h2><p>Confirmed and proposed appointments</p></div><a class="btn btn-sm btn-outline-charcoal" href="{{ route('faculty.appointments.index') }}">All</a></div>
            @forelse($todaysSchedules as $schedule)
                <div class="border-bottom py-3"><div class="d-flex justify-content-between gap-2"><strong>{{ $schedule->student?->name }}</strong><span class="status-badge status-{{ strtolower($schedule->appointment_status) }}">{{ str($schedule->appointment_status)->replace('_', ' ') }}</span></div><div class="text-muted small mt-1">{{ \Carbon\Carbon::parse($schedule->start_time)->format('g:i A') }}–{{ \Carbon\Carbon::parse($schedule->end_time)->format('g:i A') }} · {{ $schedule->meeting_mode }}</div></div>
            @empty<div class="empty-state"><strong>No appointments today</strong>Your confirmed schedule will appear here.</div>@endforelse
        </div>
    </div>
</div>
@endsection
