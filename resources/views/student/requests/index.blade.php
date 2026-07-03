@extends('layouts.dashboard')
@section('title', 'My requests and cases - CONSULTA.AI')

@section('content')
<div class="page-heading"><div><h1>My requests & cases</h1><p>Search, filter, and follow every submitted concern through the complete lifecycle.</p></div><div class="page-actions"><a href="{{ route('student.requests.create') }}" class="btn btn-charcoal">New request</a></div></div>

<div class="app-card">
    <form method="GET" class="row g-2 mb-3">
        <div class="col-md-7"><input name="search" value="{{ request('search') }}" class="form-control" placeholder="Search reference or concern title"></div>
        <div class="col-md-3"><select name="status" class="form-select"><option value="">All statuses</option>@foreach(['pending','under_review','scheduled','rescheduled','completed','referred','closed','cancelled'] as $status)<option value="{{ $status }}" @selected(request('status') === $status)>{{ str($status)->replace('_', ' ')->title() }}</option>@endforeach</select></div>
        <div class="col-md-2 d-grid"><button class="btn btn-outline-charcoal">Apply filters</button></div>
    </form>
    <div class="table-responsive"><table class="table">
        <thead><tr><th>Reference</th><th>Concern</th><th>Academic context</th><th>Routing</th><th>Priority</th><th>Case status</th><th></th></tr></thead>
        <tbody>
        @forelse($requests as $item)
            <tr>
                <td><strong>{{ $item->request_number }}</strong><br><small class="text-muted">{{ $item->created_at->format('M d, Y') }}</small></td>
                <td>{{ $item->concern_title }}<br><span class="type-badge mt-1">{{ str($item->request_type)->replace('_', ' ') }}</span></td>
                <td>@if($item->studyLoadItem){{ $item->studyLoadItem->classOffering?->subject?->code }}<br><small class="text-muted">EDP {{ $item->studyLoadItem->classOffering?->edp_code }}</small>@else<span class="text-muted">Not subject-specific</span>@endif</td>
                <td>{{ $item->routing_destination ?: 'Awaiting routing' }}</td>
                <td><span class="priority-badge priority-{{ strtolower($item->priority) }}">{{ $item->priority }}</span></td>
                <td><span class="status-badge status-{{ strtolower($item->consultationCase?->case_status ?? $item->request_status) }}">{{ str($item->consultationCase?->case_status ?? $item->request_status)->replace('_', ' ') }}</span></td>
                <td><a class="btn btn-sm btn-outline-charcoal" href="{{ route('student.requests.show', $item) }}">Open</a></td>
            </tr>
        @empty
            <tr><td colspan="7"><div class="empty-state"><strong>No matching requests</strong>Adjust the filters or submit a new consultation request.</div></td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $requests->links() }}
</div>
@endsection
