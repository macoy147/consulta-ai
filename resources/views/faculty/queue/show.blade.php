@extends('layouts.dashboard')
@section('title', 'Review Request - CONSULTA.AI')

@section('content')
<div class="page-heading">
    <h1>Review Request</h1>
    <p>{{ $requestItem->concern_title }}</p>
</div>

@if($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
@endif

<div class="row g-3">
    <div class="col-lg-6">
        <div class="prototype-card p-4 mb-3">
            <h4>Student Concern</h4>
            <p><strong>Student:</strong> {{ $requestItem->student?->name }}</p>
            <p><strong>Description:</strong></p>
            <p class="text-muted">{{ $requestItem->concern_description }}</p>

            <div class="d-flex gap-2 flex-wrap">
                <span class="status-badge status-approved">{{ $requestItem->category }}</span>
                <span class="priority-badge priority-{{ strtolower($requestItem->priority) }}">{{ $requestItem->priority }}</span>
                <span class="status-badge status-{{ strtolower($requestItem->request_status) }}">{{ ucfirst($requestItem->request_status) }}</span>
            </div>
        </div>

        <div class="prototype-card p-4">
            <h4>Reschedule</h4>
            <form method="POST" action="{{ route('faculty.requests.reschedule', $requestItem) }}">
                @csrf
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">New Date</label>
                        <input type="date" name="requested_date" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">New Time</label>
                        <input type="time" name="requested_time" class="form-control" required>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label">Reason</label>
                        <textarea name="reason" class="form-control" rows="3" required></textarea>
                    </div>
                </div>
                <button class="btn btn-outline-primary mt-3">Send Reschedule Update</button>
            </form>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="prototype-card p-4">
            <h4>Approve Using Available Slot</h4>

            <form method="POST" action="{{ route('faculty.requests.approve', $requestItem) }}">
                @csrf

                <div class="mb-3">
                    <label class="form-label">Available Slot</label>
                    <select name="appointment_slot_id" class="form-select" required>
                        <option value="">Select slot</option>
                        @foreach($availableSlots as $slot)
                            <option value="{{ $slot->id }}">
                                {{ $slot->slot_date->format('M d, Y') }}
                                {{ \Carbon\Carbon::parse($slot->start_time)->format('h:i A') }} -
                                {{ \Carbon\Carbon::parse($slot->end_time)->format('h:i A') }}
                                | {{ $slot->consultation_mode }}
                            </option>
                        @endforeach
                    </select>
                    @if($availableSlots->isEmpty())
                        <div class="text-muted small mt-2">No available slots. Add availability first.</div>
                    @endif
                </div>

                <div class="mb-3">
                    <label class="form-label">Faculty Note</label>
                    <textarea name="faculty_note" class="form-control" rows="4"></textarea>
                </div>

                <button class="btn btn-primary" type="submit" @disabled($availableSlots->isEmpty())>Approve and Schedule</button>
            </form>
        </div>
    </div>
</div>
@endsection
