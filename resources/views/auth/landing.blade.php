@extends('layouts.public')
@section('title', 'CONSULTA.AI - 10% Functional Prototype')

@section('content')
<div class="hero-wrap">
    <section class="hero">
        <div>
            <span class="type-badge mb-3">Five-role 10% functional prototype</span>
            <h1>From student concern to a confirmed smart schedule.</h1>
            <p>The working demonstration covers verified consultation routing, human review, conflict-aware smart scheduling, and student confirmation. Full-system features remain visible and are clearly marked as work in progress.</p>
            <div class="action-row">
                <a class="btn btn-charcoal btn-lg" href="{{ route('login') }}">Sign in to your workspace</a>
                <a class="btn btn-outline-charcoal btn-lg" href="{{ route('register') }}">Register as a student</a>
            </div>
            <div class="feature-strip">
                <div><strong>Smart scheduling · Core</strong><span>Availability, verified class conflicts, appointment conflicts, ranking, and confirmation.</span></div>
                <div><strong>Five protected roles</strong><span>Student, Faculty, Dean, Guidance/SAO, and Administrator.</span></div>
                <div><strong>Full-system preview · WIP</strong><span>Cases, referrals, outcomes, action plans, follow-ups, and reports remain visible for storyboarding.</span></div>
            </div>
        </div>
        <img src="{{ asset('images/consulta-logo.jpg') }}" alt="CONSULTA handshake mark" class="hero-logo">
    </section>
</div>
@endsection
