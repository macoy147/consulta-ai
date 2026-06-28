@extends('layouts.dashboard')
@section('title', 'Request Details - CONSULTA.AI')

@section('content')
<div class="page-heading">
    <h1>Request Details</h1>
    <p>{{ $requestItem->concern_title }}</p>
</div>

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif

<div class="row g-3">
    <div class="col-lg-7">
        <div class="prototype-card p-4 mb-3">
            <h4>Concern</h4>
            <p class="mb-1"><strong>Title:</strong> {{ $requestItem->concern_title }}</p>
            <p class="mb-1"><strong>Description:</strong></p>
            <p class="text-muted">{{ $requestItem->concern_description }}</p>

            <div class="d-flex gap-2 flex-wrap">
                <span class="status-badge status-{{ strtolower($requestItem->request_status) }}">{{ ucfirst($requestItem->request_status) }}</span>
                <span class="priority-badge priority-{{ strtolower($requestItem->priority) }}">{{ $requestItem->priority }}</span>
                <span class="status-badge status-approved">{{ $requestItem->category }}</span>
            </div>
        </div>

        @if($requestItem->appointmentSchedule)
            <div class="prototype-card p-4">
                <h4>Appointment</h4>
                <p class="mb-1"><strong>Faculty:</strong> {{ $requestItem->appointmentSchedule->faculty?->name }}</p>
                <p class="mb-1"><strong>Date:</strong> {{ $requestItem->appointmentSchedule->scheduled_date->format('M d, Y') }}</p>
                <p class="mb-1"><strong>Time:</strong> {{ \Carbon\Carbon::parse($requestItem->appointmentSchedule->start_time)->format('h:i A') }} - {{ \Carbon\Carbon::parse($requestItem->appointmentSchedule->end_time)->format('h:i A') }}</p>
                <p class="mb-1"><strong>Mode:</strong> {{ $requestItem->appointmentSchedule->meeting_mode }}</p>
                <p class="mb-0"><strong>Location / Link:</strong> {{ $requestItem->appointmentSchedule->location_or_link }}</p>
            </div>
        @endif
    </div>

    <div class="col-lg-5">
        <div class="prototype-card p-4 mb-3">
            <h4>System Category & Priority</h4>
            @if($requestItem->triageLog)
                <p class="mb-1"><strong>Category:</strong> {{ $requestItem->triageLog->detected_category }}</p>
                <p class="mb-1"><strong>Priority:</strong> {{ $requestItem->triageLog->detected_priority }}</p>
                <p class="text-muted mb-0">{{ $requestItem->triageLog->triage_reason }}</p>
            @else
                <p class="text-muted mb-0">No triage result recorded.</p>
            @endif
        </div>

        <div class="prototype-card p-4">
            <h4>Status History</h4>
            @forelse($logs as $log)
                <div class="border-bottom py-2">
                    <strong>{{ ucfirst($log->status) }}</strong>
                    <div class="text-muted small">{{ $log->message }}</div>
                    <div class="text-muted small">{{ $log->created_at->format('M d, Y h:i A') }}</div>
                </div>
            @empty
                <p class="text-muted mb-0">No status logs yet.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
