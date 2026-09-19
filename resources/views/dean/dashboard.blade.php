@extends('layouts.dashboard')
@section('title', 'Dean overview - CONSULTA.AI')
@section('content')
<div class="page-heading"><div><h1>Dean overview</h1></div><div class="page-actions"><a href="{{ route('dean.cases.index') }}" class="btn btn-charcoal">Open academic cases</a></div></div>
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3"><div class="metric-card"><div class="metric-label">Active cases</div><div class="metric-number">{{ $activeCases }}</div></div></div>
    <div class="col-6 col-xl-3"><div class="metric-card"><div class="metric-label">High priority</div><div class="metric-number">{{ $urgentCases }}</div></div></div>
    <div class="col-6 col-xl-3"><div class="metric-card"><div class="metric-label">Referral inbox</div><div class="metric-number">{{ $pendingReferrals }}</div></div></div>
    <div class="col-6 col-xl-3"><div class="metric-card"><div class="metric-label">Closed this month</div><div class="metric-number">{{ $closedThisMonth }}</div></div></div>
</div>
<div class="row g-4">
    <div class="col-xl-8"><section class="app-card"><div class="section-title"><div><h2>Recent academic cases</h2></div><a href="{{ route('dean.cases.index') }}" class="btn btn-sm btn-outline-charcoal">View all</a></div><div class="table-responsive"><table class="table"><thead><tr><th>Case</th><th>Student</th><th>Category</th><th>Priority</th><th>Status</th><th></th></tr></thead><tbody>@forelse($recentCases as $case)<tr><td><strong>{{ $case->case_number }}</strong></td><td>{{ $case->student?->name }}</td><td>{{ $case->category?->name ?? $case->request?->category }}</td><td><span class="priority-badge priority-{{ strtolower($case->priority) }}">{{ $case->priority }}</span></td><td><span class="status-badge status-{{ $case->case_status }}">{{ str($case->case_status)->replace('_',' ')->title() }}</span></td><td><a href="{{ route('dean.cases.show',$case) }}" class="btn btn-sm btn-outline-charcoal">Review</a></td></tr>@empty<tr><td colspan="6"><div class="empty-state"><strong>No Dean-level cases</strong></div></td></tr>@endforelse</tbody></table></div></section></div>
    <div class="col-xl-4"><section class="app-card"><div class="section-title"><div><h2>Recent referrals</h2></div></div>@forelse($recentReferrals as $referral)<div class="form-section mb-2"><div class="d-flex justify-content-between gap-2"><strong>{{ $referral->referral_number }}</strong><span class="status-badge status-{{ $referral->status }}">{{ ucfirst($referral->status) }}</span></div><div class="small text-muted mt-1">{{ $referral->consultationCase?->student?->name }} · from {{ $referral->referredBy?->name }}</div><a class="small d-inline-block mt-2" href="{{ route('dean.referrals.show',$referral) }}">Open referral →</a></div>@empty<div class="empty-state"><strong>Inbox clear</strong></div>@endforelse</section></div>
</div>
@endsection
