@extends('layouts.dashboard')
@section('title', 'Reports - CONSULTA.AI')
@section('content')
@php
    $reportRole = auth()->user()->isGuidanceSao() ? 'guidance' : auth()->user()->role;
    $days = collect($report['daily']);
    $monthly = $days->count() > 62;
    $chart = $monthly ? $days->groupBy(fn($row) => substr($row['date'], 0, 7))->map(fn($rows, $month) => [
        'date' => $month.'-01', 'cases' => $rows->sum('cases'), 'referrals' => $rows->sum('referrals'),
    ])->values() : $days;
    $maximum = max(1, $chart->max('cases') ?? 0);
    $counts = $report['counts'];
@endphp
<div class="page-heading">
    <div><h1>{{ $report['roleLabel'] }} reports</h1><span class="small text-muted">{{ $report['scopeLabel'] }} · Philippine time (UTC+8)</span></div>
    <div class="page-actions"><a class="btn btn-charcoal" href="{{ route($reportRole.'.reports.export', $filters) }}">Download Excel</a></div>
</div>

<section class="app-card report-filter mb-4">
    <form method="GET" action="{{ route($reportRole.'.reports.index') }}" class="row g-3 align-items-end">
        <div class="col-sm-4"><label for="report-from" class="form-label">From (PHT)</label><input id="report-from" type="date" name="from" class="form-control" value="{{ $filters['from'] }}" required></div>
        <div class="col-sm-4"><label for="report-to" class="form-label">To (PHT)</label><input id="report-to" type="date" name="to" class="form-control" value="{{ $filters['to'] }}" required></div>
        <div class="col-sm-4 d-flex gap-2"><button class="btn btn-charcoal">Apply dates</button><a class="btn btn-outline-charcoal" href="{{ route($reportRole.'.reports.index') }}">This month</a></div>
    </form>
    <div class="small text-muted mt-3">Date basis: Cases opened · Referrals sent</div>
</section>

<div class="row g-3 mb-4">
    @foreach([['Consultation cases', $counts['requests']], ['Open / active cases', $counts['openCases']], ['Resolved / closed', $counts['resolvedCases']], ['Referrals', $counts['referrals']]] as $metric)
    <div class="col-6 col-xl-3"><div class="metric-card"><div class="metric-label">{{ $metric[0] }}</div><div class="metric-number">{{ $metric[1] }}</div></div></div>
    @endforeach
</div>

<section class="app-card mb-4">
    <div class="section-title flex-wrap gap-2"><div><h2>Cases opened by {{ $monthly ? 'month' : 'day' }}</h2></div><span class="small text-muted text-nowrap">{{ $filters['from'] }} — {{ $filters['to'] }}</span></div>
    <div class="report-chart" role="group" aria-label="Cases opened in the selected period">
        @foreach($chart as $point)
        @php
            $pointDate = \Carbon\CarbonImmutable::parse($point['date']);
            $pointLabel = $pointDate->format($monthly ? 'M Y' : 'M d');
            $axisLabel = $monthly
                ? $pointDate->format('M Y')
                : ($chart->count() > 16
                    ? (($loop->first || $pointDate->day === 1) ? $pointDate->format('M j') : $pointDate->format('j'))
                    : $pointDate->format('M d'));
        @endphp
        <div class="report-chart-column" tabindex="0" aria-label="{{ $pointLabel }}: {{ $point['cases'] }} cases" title="{{ $pointLabel }}: {{ $point['cases'] }} cases">
            <span class="report-chart-value">{{ $point['cases'] }}</span>
            <span class="report-chart-track"><span class="report-chart-bar" style="height: {{ max(0, min(100, $point['cases'] / $maximum * 100)) }}%"></span></span>
            <span class="report-chart-label">{{ $axisLabel }}</span>
        </div>
        @endforeach
    </div>
    <details class="mt-3"><summary class="small"><strong>Daily totals</strong></summary>
        <div class="table-responsive report-daily-table mt-3"><table class="table"><thead><tr><th>Date (PHT)</th><th>Cases opened</th><th>Referrals sent</th></tr></thead><tbody>
            @foreach($days as $point)<tr><td>{{ $point['date'] }}</td><td>{{ $point['cases'] }}</td><td>{{ $point['referrals'] }}</td></tr>@endforeach
        </tbody></table></div>
    </details>
</section>

<div class="row g-4 mb-4">
    @foreach(['byStatus' => 'Current case status', 'byPriority' => 'Case priority'] as $group => $title)
    <div class="col-lg-6"><section class="app-card"><div class="section-title"><div><h2>{{ $title }}</h2></div></div>
        <div class="table-responsive"><table class="table"><thead><tr><th>{{ $group === 'byStatus' ? 'Status' : 'Priority' }}</th><th>Cases</th></tr></thead><tbody>
            @forelse($report[$group] as $row)<tr><td>{{ $row['label'] }}</td><td>{{ $row['total'] }}</td></tr>
            @empty<tr><td colspan="2"><div class="empty-state"><strong>No cases in this period</strong></div></td></tr>@endforelse
        </tbody></table></div>
    </section></div>
    @endforeach
</div>

@unless(auth()->user()->isAdmin())
<section class="app-card"><div class="section-title"><div><h2>Recent cases in this period</h2></div></div>
    <div class="table-responsive"><table class="table"><thead><tr><th>Case</th><th>Student</th><th>Concern</th><th>Status</th><th>Opened (PHT)</th></tr></thead><tbody>
    @forelse($report['recentCases'] as $case)
        <tr><td><a href="{{ route($reportRole.'.cases.show', $case) }}"><strong>{{ $case->case_number }}</strong></a></td><td>{{ $case->student?->name }}</td><td>{{ $case->request?->concern_title }}</td><td><span class="status-badge status-{{ $case->case_status }}">{{ str($case->case_status)->replace('_', ' ')->title() }}</span></td><td>{{ \App\Support\SchoolTime::display($case->opened_at) }}</td></tr>
    @empty<tr><td colspan="5"><div class="empty-state"><strong>No cases in this period</strong></div></td></tr>@endforelse
    </tbody></table></div>
</section>
@endunless
@endsection
