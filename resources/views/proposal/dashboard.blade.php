@extends('layouts.dashboard')
@section('title','Overview - CONSULTA.AI')
@section('content')
@if($user->isStudent())
<div class="page-heading">
    <div><h1>Overview</h1></div>
    <div class="page-actions"><a href="{{ route('student.requests.create') }}" class="btn btn-charcoal">New consultation request</a></div>
</div>
@include('profile.academic-records')
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-4"><div class="metric-card"><div class="metric-label">All requests</div><div class="metric-number">{{ $totalRequests }}</div></div></div>
    <div class="col-6 col-xl-4"><div class="metric-card"><div class="metric-label">Awaiting review</div><div class="metric-number {{ $pendingRequests > 0 ? 'metric-number-attention' : '' }}">{{ $pendingRequests }}</div></div></div>
    <div class="col-6 col-xl-4"><div class="metric-card"><div class="metric-label">Scheduling</div><div class="metric-number">{{ $scheduledRequests }}</div></div></div>
</div>
@if($nextAppointment)
<div class="app-card mb-4">
    <div class="section-title">
        <div>
            <h2>Next appointment</h2>
            <p><span class="code-mono">{{ $nextAppointment->consultationCase->request->request_number }}</span> · {{ $nextAppointment->consultationCase->request->concern_title }}</p>
        </div>
        <span class="status-badge status-{{ $nextAppointment->status }}">{{ str($nextAppointment->status)->replace('_',' ')->title() }}</span>
    </div>
    <div class="detail-grid">
        <div class="detail-item"><span>Faculty</span><strong>{{ $nextAppointment->faculty->name }}</strong></div>
        <div class="detail-item"><span>Schedule (UTC+8)</span><strong>{{ $nextAppointment->local_scheduled_start->format('M d, Y · g:i A') }}</strong></div>
        <div class="detail-item"><span>Mode</span><strong>{{ $nextAppointment->mode }}</strong></div>
        <div class="detail-item"><span>Location / Link</span><strong>{{ $nextAppointment->location_or_link }}</strong></div>
    </div>
    <div class="action-row mt-3"><a class="btn btn-outline-charcoal" href="{{ route('student.appointments.index') }}">Review appointment</a></div>
</div>
@endif
<div class="app-card">
    <div class="section-title"><div><h2>Recent requests</h2></div><a href="{{ route('student.requests.index') }}" class="btn btn-sm btn-outline-charcoal">View all</a></div>
    <div class="table-responsive">
        <table class="table table-queue">
            <thead><tr><th class="col-ref">Reference</th><th class="col-concern">Concern</th><th>Routing</th><th class="col-priority">Priority</th><th class="col-status">Status</th><th class="col-action">Action</th></tr></thead>
            <tbody>
            @forelse($recentRequests as $item)
                <tr>
                    <td class="col-ref"><span class="code-mono">{{ $item->request_number }}</span></td>
                    <td class="col-concern"><span class="concern-title-line">{{ $item->concern_title }}</span><span class="concern-meta-line">{{ str($item->request_type)->title() }}</span></td>
                    <td>{{ $item->faculty?->name }}</td>
                    <td class="col-priority">
                        <span class="priority-badge priority-{{ strtolower($item->validatedPriority() ?? $item->triageLog?->suggested_priority ?? 'pending') }}">
                            {{ \App\Support\PriorityLabel::display($item->validatedPriority() ?? $item->triageLog?->suggested_priority ?? 'pending') }}
                        </span>
                        @if(! $item->validatedPriority())<small class="d-block text-muted mt-1">Suggested &middot; Pending review</small>@endif
                    </td>
                    <td class="col-status"><span class="status-badge status-{{ $item->request_status }}">{{ str($item->request_status)->replace('_',' ')->title() }}</span></td>
                    <td class="col-action"><a class="btn btn-sm btn-outline-charcoal" href="{{ route('student.requests.show',$item) }}">Open</a></td>
                </tr>
            @empty
                <tr><td colspan="6"><div class="empty-state"><strong>No consultation requests yet</strong></div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@elseif($user->isFaculty())
<div class="page-heading">
    <div><h1>Overview</h1></div>
    <div class="page-actions"><a href="{{ route('faculty.queue.index') }}" class="btn btn-charcoal">Open consultation queue</a></div>
</div>
<div class="row g-3 mb-4">
    <div class="col-6 col-xl"><div class="metric-card"><div class="metric-label">Awaiting review</div><div class="metric-number {{ $pendingRequests > 0 ? 'metric-number-attention' : '' }}">{{ $pendingRequests }}</div></div></div>
    <div class="col-6 col-xl"><div class="metric-card"><div class="metric-label">Today's meetings</div><div class="metric-number">{{ $todayAppointments }}</div></div></div>
    <div class="col-6 col-xl"><div class="metric-card"><div class="metric-label">Availability windows</div><div class="metric-number">{{ $availabilityWindows }}</div></div></div>
    <div class="col-6 col-xl"><div class="metric-card"><div class="metric-label">Validated High / Urgent</div><div class="metric-number">{{ $highPriority }}</div></div></div>
    <div class="col-6 col-xl"><div class="metric-card"><div class="metric-label">Active cases</div><div class="metric-number">{{ $activeCases }}</div></div></div>
</div>
<div class="row g-4">
    <div class="col-xl-8">
        <div class="app-card">
            <div class="section-title"><div><h2>Priority queue</h2></div><a class="btn btn-sm btn-outline-charcoal" href="{{ route('faculty.queue.index') }}">Full queue</a></div>
            <div class="table-responsive">
                <table class="table table-queue">
                    <thead><tr><th class="col-ref">Reference</th><th class="col-concern">Student &amp; Concern</th><th class="col-priority">Priority</th><th class="col-status">Status</th><th class="col-action">Action</th></tr></thead>
                    <tbody>
                    @forelse($requests as $item)
                        <tr>
                            <td class="col-ref"><span class="code-mono">{{ $item->request_number }}</span></td>
                            <td class="col-concern">
                                <span class="concern-title-line">{{ $item->student->name }} — {{ $item->concern_title }}</span>
                                <span class="concern-meta-line">{{ $item->studyLoadItem?->classOffering?->subject?->subject_code ?? 'General' }}@if($item->triageLog?->suggestedCategory?->category_name) · {{ $item->triageLog->suggestedCategory->category_name }}@endif</span>
                            </td>
                            <td class="col-priority">
                                <span class="priority-badge priority-{{ strtolower($item->validatedPriority() ?? $item->triageLog?->suggested_priority ?? 'pending') }}">
                                    {{ \App\Support\PriorityLabel::display($item->validatedPriority() ?? $item->triageLog?->suggested_priority ?? 'pending') }}
                                </span>
                                @if(! $item->validatedPriority())<small class="d-block text-muted mt-1">Suggested &middot; Pending review</small>@endif
                            </td>
                            <td class="col-status"><span class="status-badge status-{{ $item->request_status }}">{{ str($item->request_status)->replace('_',' ')->title() }}</span></td>
                            <td class="col-action"><a class="btn btn-sm btn-charcoal" href="{{ route('faculty.requests.show',$item) }}">Review</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><div class="empty-state"><strong>Queue is clear</strong></div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="app-card">
            <div class="section-title">
                <div><h2>Today's schedule</h2><p class="code-mono">Philippine time (UTC+8)</p></div>
                <a class="btn btn-sm btn-outline-charcoal" href="{{ route('faculty.appointments.index') }}">All</a>
            </div>
            @forelse($todaysSchedules as $schedule)
                <div class="border-bottom py-3">
                    <div class="d-flex justify-content-between align-items-center gap-2">
                        <strong>{{ $schedule->student->name }}</strong>
                        <span class="status-badge status-{{ $schedule->status }}">{{ str($schedule->status)->replace('_',' ')->title() }}</span>
                    </div>
                    <div class="small text-muted mt-1">{{ $schedule->local_scheduled_start->format('g:i A') }}–{{ $schedule->local_scheduled_end->format('g:i A') }} · {{ $schedule->mode }}</div>
                </div>
            @empty
                <div class="empty-state"><strong>No appointments scheduled for today</strong></div>
            @endforelse
        </div>
    </div>
</div>
@else
<div class="page-heading"><div><h1>{{ $user->roleLabel() }} overview</h1></div></div>
<div class="row g-3 mb-4">
    <div class="col-12 col-md-4"><div class="metric-card"><div class="metric-label">Consultation cases</div><div class="metric-number">{{ $total }}</div></div></div>
    <div class="col-12 col-md-4"><div class="metric-card"><div class="metric-label">Awaiting review</div><div class="metric-number {{ $pending > 0 ? 'metric-number-attention' : '' }}">{{ $pending }}</div></div></div>
    <div class="col-12 col-md-4"><div class="metric-card"><div class="metric-label">Appointments</div><div class="metric-number">{{ $appointments }}</div></div></div>
</div>
<div class="app-card">
    <div class="section-title"><div><h2>Quick actions</h2></div></div>
    <div class="action-row">
        @if($user->isAdmin())
            <a class="btn btn-charcoal" href="{{ route('admin.users.index') }}">Manage accounts</a>
            <a class="btn btn-outline-charcoal" href="{{ route('admin.academic.index') }}">Academic routing data</a>
            <a class="btn btn-outline-charcoal" href="{{ route('admin.reports.index') }}">View reports</a>
        @else
            @php($officePrefix = $user->isDean() ? 'dean' : 'guidance')
            <a class="btn btn-charcoal" href="{{ route($officePrefix.'.cases.index') }}">Open cases</a>
            <a class="btn btn-outline-charcoal" href="{{ route($officePrefix.'.referrals.index') }}">Review referrals</a>
            <a class="btn btn-outline-charcoal" href="{{ route($officePrefix.'.reports.index') }}">View reports</a>
        @endif
    </div>
</div>
@endif
@endsection
