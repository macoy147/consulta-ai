@extends('layouts.dashboard')
@section('title', 'Student overview - CONSULTA.AI')

@section('content')
<div class="page-heading">
    <div><h1>Student overview</h1><p>Track every consultation from submission and scheduling through action-plan acknowledgment and closure.</p></div>
    <div class="page-actions"><a href="{{ route('student.requests.create') }}" class="btn btn-charcoal">New consultation request</a></div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3"><div class="metric-card"><div class="metric-label">All requests</div><div class="metric-number">{{ $totalRequests }}</div><div class="metric-note">Complete history</div></div></div>
    <div class="col-6 col-xl-3"><div class="metric-card"><div class="metric-label">Awaiting review</div><div class="metric-number">{{ $pendingRequests }}</div><div class="metric-note">Submitted or under review</div></div></div>
    <div class="col-6 col-xl-3"><div class="metric-card"><div class="metric-label">Scheduled</div><div class="metric-number">{{ $scheduledRequests }}</div><div class="metric-note">Appointments in progress</div></div></div>
    <div class="col-6 col-xl-3"><div class="metric-card"><div class="metric-label">Plans to review</div><div class="metric-number">{{ $pendingPlans }}</div><div class="metric-note">Acknowledgment required</div></div></div>
</div>

@if($nextAppointment)
<div class="app-card mb-4">
    <div class="section-title">
        <div><h2>Next appointment</h2><p>{{ $nextAppointment->request?->request_number }} · {{ $nextAppointment->request?->concern_title }}</p></div>
        <span class="status-badge status-{{ strtolower($nextAppointment->appointment_status) }}">{{ str($nextAppointment->appointment_status)->replace('_', ' ') }}</span>
    </div>
    <div class="detail-grid">
        <div class="detail-item"><span>Faculty</span><strong>{{ $nextAppointment->faculty?->name }}</strong></div>
        <div class="detail-item"><span>Schedule</span><strong>{{ $nextAppointment->scheduled_date->format('M d, Y') }} · {{ \Carbon\Carbon::parse($nextAppointment->start_time)->format('g:i A') }}</strong></div>
        <div class="detail-item"><span>Mode</span><strong>{{ $nextAppointment->meeting_mode }}</strong></div>
        <div class="detail-item"><span>Location / Link</span><strong>{{ $nextAppointment->location_or_link ?: 'To be confirmed' }}</strong></div>
    </div>
    <div class="action-row mt-3"><a class="btn btn-outline-charcoal" href="{{ route('student.appointments.index') }}">Review appointment</a></div>
</div>
@endif

<div class="row g-4">
    <div class="col-xl-8">
        <div class="app-card">
            <div class="section-title"><div><h2>Recent requests</h2><p>Latest consultation and case activity</p></div><a href="{{ route('student.requests.index') }}" class="btn btn-sm btn-outline-charcoal">View all</a></div>
            <div class="table-responsive">
                <table class="table">
                    <thead><tr><th>Reference</th><th>Concern</th><th>Routing</th><th>Priority</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    @forelse($recentRequests as $item)
                        <tr>
                            <td><strong>{{ $item->request_number ?: 'Draft' }}</strong></td>
                            <td>{{ $item->concern_title }}<br><small class="text-muted">{{ ucfirst($item->request_type) }}</small></td>
                            <td>{{ $item->routing_destination ?: 'Awaiting routing' }}</td>
                            <td><span class="priority-badge priority-{{ strtolower($item->priority) }}">{{ $item->priority }}</span></td>
                            <td><span class="status-badge status-{{ strtolower($item->request_status) }}">{{ str($item->request_status)->replace('_', ' ') }}</span></td>
                            <td><a class="btn btn-sm btn-outline-charcoal" href="{{ route('student.requests.show', $item) }}">Open</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="empty-state"><strong>No consultation requests yet</strong>Start a request when you need academic consultation, advising, policy review, or student support.</div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="app-card">
            <div class="section-title"><div><h2>Latest alerts</h2><p>{{ $notifications->where('is_read', false)->count() }} unread in this preview</p></div><a href="{{ route('notifications.index') }}" class="btn btn-sm btn-outline-charcoal">All alerts</a></div>
            @forelse($notifications as $note)
                <a href="{{ route('notifications.read', $note) }}" onclick="event.preventDefault(); document.getElementById('note-{{ $note->id }}').submit();" class="d-block border-bottom py-3">
                    <strong class="d-block small">{{ $note->title }}</strong>
                    <span class="text-muted small">{{ $note->message }}</span>
                </a>
                <form id="note-{{ $note->id }}" method="POST" action="{{ route('notifications.read', $note) }}" class="d-none">@csrf</form>
            @empty
                <div class="empty-state"><strong>No alerts</strong>Updates will appear here.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection
