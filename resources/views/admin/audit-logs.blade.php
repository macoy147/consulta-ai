@extends('layouts.dashboard')
@section('title', 'Audit logs - CONSULTA.AI')
@section('content')
<div class="page-heading"><div><h1>Audit logs</h1></div></div>
<section class="app-card">
<form method="GET" action="{{ route('admin.audit.index') }}" class="row g-3 mb-4">
<div class="col-md-4"><label class="form-label" for="action">Action</label><select class="form-select" id="action" name="action"><option value="">All actions</option>@foreach($actions as $action)<option value="{{ $action }}" @selected(request('action') === $action)>{{ str($action)->replace('case.case_', 'case.')->replace(['.', '_'], ' ')->title() }}</option>@endforeach</select></div>
<div class="col-md-2"><label class="form-label" for="actor_id">Account ID</label><input class="form-control" id="actor_id" name="actor_id" type="number" min="1" value="{{ request('actor_id') }}"></div>
<div class="col-md-2"><label class="form-label" for="from">From (PHT)</label><input class="form-control" id="from" name="from" type="date" value="{{ request('from') }}"></div>
<div class="col-md-2"><label class="form-label" for="to">To (PHT)</label><input class="form-control" id="to" name="to" type="date" value="{{ request('to') }}"></div>
<div class="col-md-2 d-flex align-items-end gap-2"><button class="btn btn-charcoal">Filter</button><a class="btn btn-outline-charcoal" href="{{ route('admin.audit.index') }}">Clear</a></div>
</form>
<div class="table-responsive"><table class="table"><thead><tr><th>Time (PHT)</th><th>Account</th><th>Action</th><th>Record</th><th>Changes</th></tr></thead><tbody>
@forelse($logs as $log)
<tr><td class="text-nowrap">{{ $log->occurred_at->setTimezone('Asia/Manila')->format('M j, Y g:i:s A') }}</td><td>{{ $log->actor_user_id ? '#'.$log->actor_user_id : 'Unauthenticated' }}@if($log->actor_role)<small class="d-block text-muted">{{ \App\Models\User::roleDisplayName($log->actor_role) }}</small>@endif</td><td>{{ str($log->action)->replace('case.case_', 'case.')->replace(['.', '_'], ' ')->title() }}</td><td>{{ $log->subject_type ? str($log->subject_type)->replace('_', ' ')->title().' #'.$log->subject_id : '—' }}</td><td>@forelse($log->facts as $key => $value)<small class="d-block">{{ str($key)->replace('_', ' ')->title() }}: {{ is_array($value) ? implode(', ', $value) : (is_bool($value) ? ($value ? 'Yes' : 'No') : $value) }}</small>@empty<span>—</span>@endforelse</td></tr>
@empty<tr><td colspan="5"><div class="empty-state">No audit records found.</div></td></tr>@endforelse
</tbody></table></div>{{ $logs->links() }}
</section>
@endsection
