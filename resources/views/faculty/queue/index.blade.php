@extends('layouts.dashboard')
@section('title', 'Request Queue - CONSULTA.AI')

@section('content')
<div class="page-heading">
    <h1>Consultation Request Queue</h1>
    <p>High-priority requests are displayed first.</p>
</div>

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif

<div class="prototype-card p-3 mb-3">
    <form method="GET" class="row g-2">
        <div class="col-md-5">
            <input name="search" value="{{ request('search') }}" class="form-control" placeholder="Search student or concern">
        </div>
        <div class="col-md-3">
            <select name="priority" class="form-select">
                <option value="">All priorities</option>
                @foreach(['High','Moderate','Low'] as $priority)
                    <option value="{{ $priority }}" @selected(request('priority') === $priority)>{{ $priority }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3">
            <select name="category" class="form-select">
                <option value="">All categories</option>
                @foreach(['Academic','Attendance','Advising','Other'] as $category)
                    <option value="{{ $category }}" @selected(request('category') === $category)>{{ $category }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-1">
            <button class="btn btn-primary w-100">Go</button>
        </div>
    </form>
</div>

<div class="prototype-card">
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead><tr><th>Student</th><th>Concern</th><th>Category</th><th>Priority</th><th>Preferred</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse($requests as $request)
                <tr>
                    <td>{{ $request->student?->name }}</td>
                    <td>{{ $request->concern_title }}</td>
                    <td>{{ $request->category }}</td>
                    <td><span class="priority-badge priority-{{ strtolower($request->priority) }}">{{ $request->priority }}</span></td>
                    <td>
                        {{ $request->preferred_date?->format('M d, Y') ?? 'No date' }}
                        @if($request->preferred_time)
                            {{ \Carbon\Carbon::parse($request->preferred_time)->format('h:i A') }}
                        @endif
                    </td>
                    <td><span class="status-badge status-{{ strtolower($request->request_status) }}">{{ ucfirst($request->request_status) }}</span></td>
                    <td><a class="btn btn-sm btn-outline-primary" href="{{ route('faculty.requests.show', $request) }}">Review</a></td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-4">No requests found.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-3">{{ $requests->links() }}</div>
</div>
@endsection
