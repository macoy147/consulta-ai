@extends('layouts.dashboard')
@section('title',$title.' - CONSULTA.AI')
@section('content')
<div class="page-heading"><div><h1>{{ $title }}</h1></div><span class="wip-badge">Coming soon</span></div>
<div class="app-card">
    <div class="empty-state"><strong>This module is not available yet</strong></div>
    <a class="btn btn-outline-charcoal" href="{{ route('dashboard.redirect') }}">Return to overview</a>
</div>
@endsection
