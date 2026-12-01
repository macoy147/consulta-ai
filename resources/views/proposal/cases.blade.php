@extends('layouts.dashboard')
@section('title','Case monitoring - CONSULTA.AI')
@section('content')
@php($rolePrefix = auth()->user()->isStudent() ? 'student' : (auth()->user()->isFaculty() ? 'faculty' : (auth()->user()->isGuidanceSao() ? 'guidance' : (auth()->user()->isDean() ? 'dean' : 'admin'))))
<div class="page-heading"><div><h1>{{ $roleLabel }} case monitoring</h1></div></div>
<div class="app-card">
    <form method="GET" class="row g-2 mb-3">
        <div class="col-lg-6"><input name="search" value="{{ request('search') }}" class="form-control" placeholder="Case number, request, or student" aria-label="Search cases"></div>
        <div class="col-lg-4"><select name="status" class="form-select" aria-label="Case status"><option value="">All case statuses</option>@foreach(['open','in_progress','awaiting_student','scheduled','appointment_confirmed','reschedule_requested','referred','resolved','closed','rejected','cancelled'] as $status)<option value="{{ $status }}" @selected(request('status') === $status)>{{ str($status)->replace('_',' ')->title() }}</option>@endforeach</select></div>
        <div class="col-lg-2 d-grid"><button class="btn btn-outline-charcoal">Filter</button></div>
    </form>
    <div class="table-responsive"><table class="table"><thead><tr><th>Case</th><th>Student / concern</th><th>Assigned role</th><th>Priority</th><th>Status</th><th>Updated</th><th></th></tr></thead><tbody>
    @forelse($cases as $case)
        <tr><td><strong>{{ $case->case_number }}</strong><br><small>{{ $case->request?->request_number }}</small></td><td>{{ $case->student?->name }}<br><small>{{ \App\Support\CaseAccess::canViewFull($case, auth()->user()) ? $case->request?->concern_title : 'Referral context' }}</small></td><td>{{ str($case->assigned_role)->replace('_',' ')->title() }}</td><td><span class="priority-badge priority-{{ strtolower($case->validatedPriority() ?? 'pending') }}">{{ $case->validatedPriority() ? \App\Support\PriorityLabel::display($case->validatedPriority()) : 'Pending review' }}</span></td><td><span class="status-badge status-{{ $case->case_status }}">{{ str($case->case_status)->replace('_',' ')->title() }}</span></td><td>{{ $case->updated_at?->diffForHumans() }}</td><td><a class="btn btn-sm btn-charcoal" href="{{ route($rolePrefix.'.cases.show', $case) }}">Open</a></td></tr>
    @empty<tr><td colspan="7"><div class="empty-state"><strong>No cases found</strong></div></td></tr>@endforelse
    </tbody></table></div>
</div>
@endsection
