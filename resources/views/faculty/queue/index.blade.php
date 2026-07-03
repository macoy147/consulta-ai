@extends('layouts.dashboard')
@section('title', 'Consultation queue - CONSULTA.AI')

@section('content')
<div class="page-heading"><div><h1>Consultation queue</h1><p>Requests are ordered by authorized priority and then submission time.</p></div></div>

<div class="app-card">
    <form method="GET" class="row g-2 mb-3">
        <div class="col-lg-4"><input name="search" value="{{ request('search') }}" class="form-control" placeholder="Reference, concern, or student"></div>
        <div class="col-lg-2"><select name="priority" class="form-select"><option value="">All priorities</option>@foreach(['Urgent','High','Moderate','Normal','Low'] as $priority)<option @selected(request('priority') === $priority)>{{ $priority }}</option>@endforeach</select></div>
        <div class="col-lg-2"><select name="status" class="form-select"><option value="">All statuses</option>@foreach(['pending','under_review','scheduled','rescheduled','completed','referred','closed'] as $status)<option value="{{ $status }}" @selected(request('status') === $status)>{{ str($status)->replace('_', ' ')->title() }}</option>@endforeach</select></div>
        <div class="col-lg-2"><input name="category" value="{{ request('category') }}" class="form-control" placeholder="Category"></div>
        <div class="col-lg-2 d-grid"><button class="btn btn-outline-charcoal">Apply</button></div>
    </form>
    <div class="table-responsive"><table class="table"><thead><tr><th>Reference</th><th>Student</th><th>Concern</th><th>Study-load context</th><th>Suggestion</th><th>Priority</th><th>Status</th><th></th></tr></thead><tbody>
        @forelse($requests as $item)
        <tr>
            <td><strong>{{ $item->request_number }}</strong><br><small class="text-muted">{{ $item->created_at->diffForHumans() }}</small></td>
            <td>{{ $item->student?->name }}<br><small class="text-muted">{{ $item->student?->school_id_number }}</small></td>
            <td>{{ $item->concern_title }}<br><span class="type-badge mt-1">{{ str($item->request_type)->replace('_', ' ') }}</span></td>
            <td>@if($item->studyLoadItem){{ $item->studyLoadItem->classOffering?->subject?->code }} · EDP {{ $item->studyLoadItem->classOffering?->edp_code }}@else<span class="text-muted">Not subject-specific</span>@endif</td>
            <td>{{ $item->category }}</td>
            <td><span class="priority-badge priority-{{ strtolower($item->priority) }}">{{ $item->priority }}</span></td>
            <td><span class="status-badge status-{{ strtolower($item->request_status) }}">{{ str($item->request_status)->replace('_', ' ') }}</span></td>
            <td><a class="btn btn-sm btn-charcoal" href="{{ route('faculty.requests.show', $item) }}">Review</a></td>
        </tr>
        @empty<tr><td colspan="8"><div class="empty-state"><strong>No matching requests</strong>The queue is clear or your filters returned no results.</div></td></tr>@endforelse
    </tbody></table></div>
    {{ $requests->links() }}
</div>
@endsection
