@extends('layouts.dashboard')
@section('title',$title.' - CONSULTA.AI')
@section('content')
<div class="page-heading"><div><span class="wip-badge">Work in Progress</span><h1 class="mt-3">{{ $title }}</h1><p>{{ $description }}</p></div></div>
<div class="app-card">
    <div class="section-title"><div><h2>Post-MVP administrator module</h2><p>This page is retained to show the intended full-system structure.</p></div><span class="wip-badge">WIP</span></div>
    <div class="system-note"><strong>Proposal-demo boundary:</strong> The module is visible for storyboard and navigation continuity, but its data-changing operations are intentionally disabled. The active 10% transaction remains request submission, verified routing, faculty review, smart scheduling, and student confirmation.</div>
    <a class="btn btn-outline-charcoal mt-4" href="{{ route('admin.dashboard') }}">Return to system overview</a>
</div>
@endsection
