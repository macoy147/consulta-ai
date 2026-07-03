@extends('layouts.dashboard')
@section('title', 'Availability and slots - CONSULTA.AI')

@section('content')
<div class="page-heading"><div><h1>Availability & slots</h1><p>Define recurring consultation windows. The system generates individual slots and prevents overlapping availability.</p></div></div>

<div class="row g-4">
    <div class="col-xl-4">
        <form method="POST" action="{{ $editAvailability ? route('faculty.availability.update', $editAvailability) : route('faculty.availability.store') }}" class="app-card">
            @csrf @if($editAvailability) @method('PUT') @endif
            <div class="section-title"><div><h2>{{ $editAvailability ? 'Edit availability' : 'Add availability' }}</h2><p>Recurring weekly schedule</p></div></div>
            <div class="mb-3"><label class="form-label">Day of week</label><select name="day_of_week" class="form-select" required>@foreach(['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'] as $day)<option @selected(old('day_of_week', $editAvailability?->day_of_week) === $day)>{{ $day }}</option>@endforeach</select></div>
            <div class="row g-2 mb-3"><div class="col"><label class="form-label">Start</label><input type="time" name="start_time" value="{{ old('start_time', $editAvailability?->start_time ? substr($editAvailability->start_time,0,5) : '') }}" class="form-control" required></div><div class="col"><label class="form-label">End</label><input type="time" name="end_time" value="{{ old('end_time', $editAvailability?->end_time ? substr($editAvailability->end_time,0,5) : '') }}" class="form-control" required></div></div>
            <div class="mb-3"><label class="form-label">Slot duration</label><select name="slot_duration_minutes" class="form-select">@foreach([15,30,45,60,90,120] as $minutes)<option value="{{ $minutes }}" @selected((int) old('slot_duration_minutes', $editAvailability?->slot_duration_minutes ?? 60) === $minutes)>{{ $minutes }} minutes</option>@endforeach</select></div>
            <div class="mb-3"><label class="form-label">Mode</label><select name="consultation_mode" class="form-select"><option @selected(old('consultation_mode', $editAvailability?->consultation_mode) === 'Face-to-face')>Face-to-face</option><option @selected(old('consultation_mode', $editAvailability?->consultation_mode) === 'Online')>Online</option></select></div>
            <div class="mb-3"><label class="form-label">Location or meeting link</label><input name="location_or_link" value="{{ old('location_or_link', $editAvailability?->location_or_link) }}" class="form-control"></div>
            <div class="action-row"><button class="btn btn-charcoal">{{ $editAvailability ? 'Save changes' : 'Generate slots' }}</button>@if($editAvailability)<a class="btn btn-outline-charcoal" href="{{ route('faculty.availability.index') }}">Cancel</a>@endif</div>
        </form>
    </div>
    <div class="col-xl-8">
        <div class="app-card mb-4">
            <div class="section-title"><div><h2>Recurring availability</h2><p>Booked availability cannot be changed or deleted</p></div></div>
            <div class="table-responsive"><table class="table"><thead><tr><th>Day</th><th>Window</th><th>Duration</th><th>Mode</th><th>Location</th><th></th></tr></thead><tbody>
                @forelse($availabilities as $availability)<tr><td><strong>{{ $availability->day_of_week }}</strong></td><td>{{ \Carbon\Carbon::parse($availability->start_time)->format('g:i A') }}–{{ \Carbon\Carbon::parse($availability->end_time)->format('g:i A') }}</td><td>{{ $availability->slot_duration_minutes }} min</td><td>{{ $availability->consultation_mode }}</td><td>{{ $availability->location_or_link }}</td><td><div class="action-row"><a class="btn btn-sm btn-outline-charcoal" href="{{ route('faculty.availability.index', ['edit' => $availability->id]) }}">Edit</a><form method="POST" action="{{ route('faculty.availability.destroy', $availability) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete this availability and its unbooked slots?')">Delete</button></form></div></td></tr>@empty<tr><td colspan="6"><div class="empty-state"><strong>No availability defined</strong>Add a weekly consultation window to generate slots.</div></td></tr>@endforelse
            </tbody></table></div>
        </div>
        <div class="app-card">
            <div class="section-title"><div><h2>Generated appointment slots</h2><p>Future available and booked slots</p></div></div>
            <div class="table-responsive"><table class="table"><thead><tr><th>Date</th><th>Time</th><th>Mode</th><th>Location</th><th>Status</th></tr></thead><tbody>
                @forelse($slots as $slot)<tr><td>{{ $slot->slot_date->format('M d, Y') }}</td><td>{{ \Carbon\Carbon::parse($slot->start_time)->format('g:i A') }}–{{ \Carbon\Carbon::parse($slot->end_time)->format('g:i A') }}</td><td>{{ $slot->consultation_mode }}</td><td>{{ $slot->location_or_link }}</td><td><span class="status-badge status-{{ $slot->slot_status === 'available' ? 'active' : 'pending' }}">{{ $slot->slot_status }}</span></td></tr>@empty<tr><td colspan="5"><div class="empty-state"><strong>No future slots</strong>Save an availability period to generate slots.</div></td></tr>@endforelse
            </tbody></table></div>
        </div>
    </div>
</div>
@endsection
