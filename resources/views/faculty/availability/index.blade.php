@extends('layouts.dashboard')
@section('title', 'Manage Availability - CONSULTA.AI')

@section('content')
<div class="page-heading">
    <h1>Manage Availability</h1>
    <p>Set consultation hours and manage generated appointment slots.</p>
</div>

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif

@if($errors->any())
    <div class="alert alert-danger">
        <strong>Action needed:</strong>
        <ul class="mb-0">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    </div>
@endif

<div class="prototype-card p-4 mb-4">
    <h4 class="mb-2">How this works</h4>
    <p class="text-muted mb-0">
        Save one available time block. The system splits it into appointment slots.
        Edit or delete is allowed while none of its slots are booked.
    </p>
</div>

<div class="prototype-card p-4 mb-4">
    <h4>Add Availability</h4>
    <form method="POST" action="{{ route('faculty.availability.store') }}" class="row g-3 align-items-end">
        @csrf
        <div class="col-md-2">
            <label class="form-label">Day</label>
            <select name="day_of_week" class="form-select">
                @foreach(['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'] as $day)
                    <option>{{ $day }}</option>
                @endforeach
            </select>
        </div>

        <div class="col-md-2">
            <label class="form-label">Start</label>
            <input type="time" name="start_time" class="form-control" value="09:00">
        </div>

        <div class="col-md-2">
            <label class="form-label">End</label>
            <input type="time" name="end_time" class="form-control" value="12:00">
        </div>

        <div class="col-md-2">
            <label class="form-label">Duration</label>
            <input type="number" name="slot_duration_minutes" class="form-control" value="60" min="15" max="120" step="15">
        </div>

        <div class="col-md-2">
            <label class="form-label">Mode</label>
            <select name="consultation_mode" class="form-select">
                <option>Face-to-face</option>
                <option>Online</option>
            </select>
        </div>

        <div class="col-md-2">
            <label class="form-label">Location / Link</label>
            <input type="text" name="location_or_link" class="form-control" value="Faculty Office">
        </div>

        <div class="col-md-12">
            <button class="btn btn-primary" type="submit">Save and Generate Slots</button>
        </div>
    </form>
</div>

@if($editAvailability)
<div class="prototype-card p-4 mb-4 border-primary">
    <h4>Edit Availability</h4>
    <form method="POST" action="{{ route('faculty.availability.update', $editAvailability) }}" class="row g-3 align-items-end">
        @csrf
        @method('PUT')

        <div class="col-md-2">
            <label class="form-label">Day</label>
            <select name="day_of_week" class="form-select">
                @foreach(['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'] as $day)
                    <option value="{{ $day }}" @selected($editAvailability->day_of_week === $day)>{{ $day }}</option>
                @endforeach
            </select>
        </div>

        <div class="col-md-2">
            <label class="form-label">Start</label>
            <input type="time" name="start_time" class="form-control" value="{{ \Carbon\Carbon::parse($editAvailability->start_time)->format('H:i') }}">
        </div>

        <div class="col-md-2">
            <label class="form-label">End</label>
            <input type="time" name="end_time" class="form-control" value="{{ \Carbon\Carbon::parse($editAvailability->end_time)->format('H:i') }}">
        </div>

        <div class="col-md-2">
            <label class="form-label">Duration</label>
            <input type="number" name="slot_duration_minutes" class="form-control" value="{{ $editAvailability->slot_duration_minutes }}" min="15" max="120" step="15">
        </div>

        <div class="col-md-2">
            <label class="form-label">Mode</label>
            <select name="consultation_mode" class="form-select">
                <option @selected($editAvailability->consultation_mode === 'Face-to-face')>Face-to-face</option>
                <option @selected($editAvailability->consultation_mode === 'Online')>Online</option>
            </select>
        </div>

        <div class="col-md-2">
            <label class="form-label">Location / Link</label>
            <input type="text" name="location_or_link" class="form-control" value="{{ $editAvailability->location_or_link }}">
        </div>

        <div class="col-md-12 d-flex gap-2">
            <button class="btn btn-primary" type="submit">Update Availability</button>
            <a href="{{ route('faculty.availability.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
</div>
@endif

<div class="prototype-card mb-4">
    <div class="card-header bg-white">
        <h4 class="mb-0">Saved Availability</h4>
    </div>
    <div class="table-responsive">
        <table class="table mb-0 align-middle">
            <thead><tr><th>Day</th><th>Start</th><th>End</th><th>Duration</th><th>Mode</th><th>Location / Link</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
            @forelse($availabilities as $availability)
                <tr>
                    <td>{{ $availability->day_of_week }}</td>
                    <td>{{ \Carbon\Carbon::parse($availability->start_time)->format('h:i A') }}</td>
                    <td>{{ \Carbon\Carbon::parse($availability->end_time)->format('h:i A') }}</td>
                    <td>{{ $availability->slot_duration_minutes }} mins</td>
                    <td>{{ $availability->consultation_mode }}</td>
                    <td>{{ $availability->location_or_link }}</td>
                    <td><span class="status-badge status-approved">{{ $availability->is_active ? 'Active' : 'Inactive' }}</span></td>
                    <td>
                        <div class="action-row">
                            <a class="btn btn-sm btn-outline-primary" href="{{ route('faculty.availability.index', ['edit' => $availability->id]) }}">Edit</a>
                            <form method="POST" action="{{ route('faculty.availability.destroy', $availability) }}" onsubmit="return confirm('Delete this availability and its unused slots?');">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger" type="submit">Delete</button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-muted py-4">No availability yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="prototype-card">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <h4 class="mb-0">Generated Appointment Slots</h4>
        <small class="text-muted">Showing future available/booked slots only</small>
    </div>
    <div class="table-scroll">
        <table class="table mb-0 align-middle">
            <thead><tr><th>Date</th><th>Start</th><th>End</th><th>Mode</th><th>Location / Link</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($slots as $slot)
                <tr>
                    <td>{{ $slot->slot_date->format('M d, Y') }}</td>
                    <td>{{ \Carbon\Carbon::parse($slot->start_time)->format('h:i A') }}</td>
                    <td>{{ \Carbon\Carbon::parse($slot->end_time)->format('h:i A') }}</td>
                    <td>{{ $slot->consultation_mode }}</td>
                    <td>{{ $slot->location_or_link }}</td>
                    <td><span class="status-badge status-{{ strtolower($slot->slot_status) }}">{{ ucfirst($slot->slot_status) }}</span></td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted py-4">No generated slots yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
