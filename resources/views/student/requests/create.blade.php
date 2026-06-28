@extends('layouts.dashboard')
@section('title', 'Submit Request - CONSULTA.AI')

@section('content')
<div class="page-heading">
    <h1>Submit Consultation Request</h1>
    <p>Describe your concern and select your preferred schedule.</p>
</div>

@if($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    </div>
@endif

<div class="prototype-card p-4">
    <form method="POST" action="{{ route('student.requests.store') }}">
        @csrf

        <div class="mb-3">
            <label class="form-label">Concern Title</label>
            <input name="concern_title" value="{{ old('concern_title') }}" class="form-control" required>
        </div>

        <div class="mb-3">
            <label class="form-label">Concern Description</label>
            <textarea name="concern_description" class="form-control" rows="5" required>{{ old('concern_description') }}</textarea>
        </div>

        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label">Preferred Faculty</label>
                <select name="assigned_faculty_id" class="form-select">
                    <option value="">Any available faculty</option>
                    @foreach($facultyMembers as $faculty)
                        <option value="{{ $faculty->id }}">{{ $faculty->name }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-md-3">
                <label class="form-label">Preferred Date</label>
                <input type="date" name="preferred_date" value="{{ old('preferred_date') }}" class="form-control">
            </div>

            <div class="col-md-2">
                <label class="form-label">Preferred Time</label>
                <input type="time" name="preferred_time" value="{{ old('preferred_time') }}" class="form-control">
            </div>

            <div class="col-md-3">
                <label class="form-label">Mode</label>
                <select name="preferred_mode" class="form-select">
                    <option>Face-to-face</option>
                    <option>Online</option>
                </select>
            </div>
        </div>

        <div class="mt-4">
            <button class="btn btn-primary" type="submit">Submit Request</button>
        </div>
    </form>
</div>
@endsection
