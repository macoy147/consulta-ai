@extends('layouts.dashboard')
@section('title', 'My Requests - CONSULTA.AI')

@section('content')
<div class="page-heading">
    <h1>My Consultation Requests</h1>
    <p>Requests are sorted by priority and latest activity.</p>
</div>

<div class="prototype-card">
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead><tr><th>Concern</th><th>Faculty</th><th>Category</th><th>Priority</th><th>Status</th><th>Submitted</th><th></th></tr></thead>
            <tbody>
            @forelse($requests as $request)
                <tr>
                    <td>{{ $request->concern_title }}</td>
                    <td>{{ $request->faculty?->name ?? 'Not assigned' }}</td>
                    <td>{{ $request->category }}</td>
                    <td><span class="priority-badge priority-{{ strtolower($request->priority) }}">{{ $request->priority }}</span></td>
                    <td><span class="status-badge status-{{ strtolower($request->request_status) }}">{{ ucfirst($request->request_status) }}</span></td>
                    <td>{{ $request->created_at->format('M d, Y') }}</td>
                    <td><a href="{{ route('student.requests.show', $request) }}" class="btn btn-sm btn-outline-primary">View</a></td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-4">No requests yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-3">{{ $requests->links() }}</div>
</div>
@endsection
