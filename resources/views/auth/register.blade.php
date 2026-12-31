@extends('layouts.auth')
@section('title', 'Student registration - CONSULTA.AI')

@section('content')
<h1>Create a student account</h1>
<p class="auth-audience">Students can sign up with Google or create an institutional email and password account below.</p>

@if($googleConfigured ?? false)
    <a class="btn-google mb-3" href="{{ route('auth.google.redirect') }}">
        @include('partials.icon', ['name' => 'google'])
        <span>Continue with Google</span>
    </a>
@endif

<form method="POST" action="{{ route('register.submit') }}" class="mt-3">
    @csrf
    <div class="mb-3">
        <label class="form-label" for="name">Full name</label>
        <input id="name" name="name" value="{{ old('name') }}" class="form-control" autocomplete="name" required>
    </div>
    <div class="mb-3">
        <label class="form-label" for="school_id_number">Student ID number (8 digits)</label>
        <input id="school_id_number" name="school_id_number" value="{{ old('school_id_number') }}" class="form-control code-mono" inputmode="numeric" pattern="[0-9]{8}" maxlength="8" required>
    </div>
    <div class="mb-3">
        <label class="form-label" for="email">Email address</label>
        <input id="email" type="email" name="email" value="{{ old('email') }}" class="form-control" autocomplete="email" required>
    </div>
    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <label class="form-label" for="password">Password</label>
            <input id="password" type="password" name="password" class="form-control" autocomplete="new-password" required>
        </div>
        <div class="col-md-6">
            <label class="form-label" for="password_confirmation">Confirm password</label>
            <input id="password_confirmation" type="password" name="password_confirmation" class="form-control" autocomplete="new-password" required>
        </div>
    </div>
    <button class="btn btn-charcoal w-100 py-2" type="submit">Create student account</button>
</form>

<div class="auth-footer-note">
    Already registered? <a href="{{ route('login') }}">Sign in</a>
</div>
@endsection
