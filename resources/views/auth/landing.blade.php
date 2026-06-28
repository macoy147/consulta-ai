@extends('layouts.public')
@section('title', 'CONSULTA.AI')

@section('content')
<section class="hero mt-3">
    <div class="row align-items-center g-4">
        <div class="col-lg-7">
            <h1 class="display-5 fw-bold">Student-Faculty Consultation Scheduling</h1>
            <p class="lead text-muted">
                A web-based system for consultation requests, faculty availability, appointment scheduling, and status tracking.
            </p>

            <div class="d-flex gap-2 mt-4">
                <a href="{{ route('register') }}" class="btn btn-primary btn-lg">Register as Student</a>
                <a href="{{ route('login') }}" class="btn btn-outline-primary btn-lg">Login</a>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="prototype-card p-4">
                <h5>Prototype Flow</h5>
                <ol class="mb-0 text-muted">
                    <li>Student submits a consultation request.</li>
                    <li>The system assigns category and priority.</li>
                    <li>Faculty reviews the request queue.</li>
                    <li>Faculty approves or reschedules.</li>
                    <li>Student checks the appointment update.</li>
                </ol>
            </div>
        </div>
    </div>
</section>

<div class="row g-3 mt-3">
    <div class="col-md-4">
        <div class="prototype-card p-4 h-100">
            <h5>Student Requests</h5>
            <p class="text-muted mb-0">Students submit concerns and track their request status.</p>
        </div>
    </div>
    <div class="col-md-4">
        <div class="prototype-card p-4 h-100">
            <h5>Faculty Scheduling</h5>
            <p class="text-muted mb-0">Faculty sets availability and uses generated slots for appointments.</p>
        </div>
    </div>
    <div class="col-md-4">
        <div class="prototype-card p-4 h-100">
            <h5>Admin Accounts</h5>
            <p class="text-muted mb-0">Faculty accounts are created by an admin, not through public registration.</p>
        </div>
    </div>
</div>
@endsection
