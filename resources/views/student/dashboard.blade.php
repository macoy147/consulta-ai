@extends('layouts.dashboard')
@section('title', 'Student Dashboard - CONSULTA.AI')

@section('content')
<div class="page-heading">
    <h1>Student Dashboard</h1>
    <p>Track consultation requests and appointment updates.</p>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4"><div class="metric-card"><div class="text-muted">Total Requests</div><div class="metric-number">{{ $totalRequests }}</div></div></div>
    <div class="col-md-4"><div class="metric-card"><div class="text-muted">Pending</div><div class="metric-number">{{ $pendingRequests }}</div></div></div>
    <div class="col-md-4"><div class="metric-card"><div class="text-muted">Scheduled</div><div class="metric-number">{{ $scheduledRequests }}</div></div></div>
</div>

<div class="row g-3">
    <div class="col-lg-8">
        <div class="prototype-card p-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h4 class="mb-0">Recent Requests</h4>
                <a href="{{ route('student.requests.create') }}" class="btn btn-primary btn-sm">Submit Request</a>
            </div>

            <div class="table-responsive">
                <table class="table align-middle">
                    <thead><tr><th>Concern</th><th>Category</th><th>Priority</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    @forelse($recentRequests as $request)
                        <tr>
                            <td>{{ $request->concern_title }}</td>
                            <td>{{ $request->category }}</td>
                            <td><span class="priority-badge priority-{{ strtolower($request->priority) }}">{{ $request->priority }}</span></td>
                            <td><span class="status-badge status-{{ strtolower($request->request_status) }}">{{ ucfirst($request->request_status) }}</span></td>
                            <td><a href="{{ route('student.requests.show', $request) }}" class="btn btn-sm btn-outline-primary">View</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">No requests yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="prototype-card p-4">
            <h4>Updates</h4>
            @forelse($notifications as $note)
                <div class="border-bottom py-2">
                    <strong>{{ $note->title }}</strong>
                    <div class="text-muted small">{{ $note->message }}</div>
                </div>
            @empty
                <p class="text-muted mb-0">No updates yet.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
