@extends('layouts.dashboard')
@section('title', 'Create Faculty - CONSULTA.AI')

@section('content')
<div class="page-heading">
    <h1>Create Faculty Account</h1>
    <p>Faculty accounts are created by the admin.</p>
</div>

@if($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    </div>
@endif

<div class="prototype-card p-4">
    <form method="POST" action="{{ route('admin.faculty.store') }}">
        @csrf

        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label">Full Name</label>
                <input name="name" value="{{ old('name') }}" class="form-control" required>
            </div>

            <div class="col-md-6">
                <label class="form-label">Email</label>
                <input type="email" name="email" value="{{ old('email') }}" class="form-control" required>
            </div>

            <div class="col-md-6">
                <label class="form-label">Position</label>
                <input name="position_title" value="{{ old('position_title', 'Faculty Adviser') }}" class="form-control">
            </div>

            <div class="col-md-6">
                <label class="form-label">Office Location</label>
                <input name="office_location" value="{{ old('office_location', 'Faculty Office') }}" class="form-control">
            </div>

            <div class="col-md-6">
                <label class="form-label">Temporary Password</label>
                <input type="password" name="password" class="form-control" required>
            </div>

            <div class="col-md-6">
                <label class="form-label">Confirm Password</label>
                <input type="password" name="password_confirmation" class="form-control" required>
            </div>
        </div>

        <button class="btn btn-primary mt-4">Create Faculty Account</button>
    </form>
</div>
@endsection
