@extends('layouts.dashboard')
@section('title',$title.' - CONSULTA.AI')
@section('content')
<div class="page-heading"><div><span class="wip-badge">Work in Progress</span><h1 class="mt-3">{{ $title }}</h1><p>{{ $description }}</p></div></div>
<div class="app-card">
    <div class="section-title"><div><h2>{{ $roleLabel }} post-MVP module</h2><p>This page is retained to match the complete storyboard and five-role navigation structure.</p></div><span class="wip-badge">WIP</span></div>
    <div class="system-note"><strong>Proposal-demo boundary:</strong> This module is visible for presentation and design continuity, but its transactions are intentionally disabled. Student and Faculty contain the active request-routing and smart-scheduling transaction.</div>
    <a class="btn btn-outline-charcoal mt-4" href="{{ route('dashboard.redirect') }}">Return to overview</a>
</div>
@endsection
