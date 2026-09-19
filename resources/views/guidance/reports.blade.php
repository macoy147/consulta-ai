@extends('layouts.dashboard')
@section('title','Restricted support reports - CONSULTA.AI')
@section('content')
<div class="page-heading"><div><h1>Restricted reports</h1></div><div class="page-actions"><a href="{{ route('guidance.reports.export') }}" class="btn btn-charcoal">Export safe CSV</a></div></div><div class="row g-3 mb-4">@foreach(['total'=>'Total cases','open'=>'Open cases','closed'=>'Closed cases','urgent'=>'High priority'] as $key=>$label)<div class="col-6 col-xl-3"><div class="metric-card"><div class="metric-label">{{ $label }}</div><div class="metric-number">{{ $summary[$key] }}</div></div></div>@endforeach</div><section class="app-card"><div class="section-title"><h2>Cases by status</h2></div><div class="table-responsive"><table class="table"><thead><tr><th>Status</th><th>Total</th></tr></thead><tbody>@forelse($summary['byStatus'] as $row)<tr><td>{{ str($row->case_status)->replace('_',' ')->title() }}</td><td><strong>{{ $row->total }}</strong></td></tr>@empty<tr><td colspan="2"><div class="empty-state">No case data yet.</div></td></tr>@endforelse</tbody></table></div></section>

@endsection
