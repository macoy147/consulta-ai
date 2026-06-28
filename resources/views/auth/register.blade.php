@extends('layouts.public')
@section('title', 'Student Registration - CONSULTA.AI')

@section('content')
<div class="auth-card prototype-card p-4">
    <h3 class="mb-1">Student Registration</h3>
    <p class="text-muted">Public registration is for students. Faculty accounts are created by the admin.</p>

    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('register.submit') }}">
        @csrf

        <div class="mb-3">
            <label class="form-label">Full Name</label>
            <input name="name" value="{{ old('name') }}" class="form-control" required>
        </div>

        <div class="mb-3">
            <label class="form-label">Student ID Number</label>
            <input name="school_id_number" value="{{ old('school_id_number') }}" class="form-control">
        </div>

        <div class="mb-3">
            <label class="form-label">Email</label>
            <input type="email" name="email" value="{{ old('email') }}" class="form-control" required>
        </div>

        <div class="mb-3">
            <label class="form-label">Password</label>
            <input type="password" name="password" class="form-control" required>
        </div>

        <div class="mb-3">
            <label class="form-label">Confirm Password</label>
            <input type="password" name="password_confirmation" class="form-control" required>
        </div>

        <button class="btn btn-primary w-100" type="submit">Create Student Account</button>
    </form>
</div>
@endsection
