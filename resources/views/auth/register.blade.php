@extends('layouts.public')
@section('title', 'Student registration - CONSULTA.AI')

@section('content')
<section class="auth-card app-card">
    <span class="type-badge mb-3">Student self-registration</span>
    <h1>Create your account</h1>
    <p>Institutional staff accounts are created by an administrator. This form is only for students.</p>

    <form method="POST" action="{{ route('register.submit') }}" class="mt-4">
        @csrf
        <div class="mb-3">
            <label class="form-label" for="name">Full name</label>
            <input id="name" name="name" value="{{ old('name') }}" class="form-control" autocomplete="name" required>
        </div>
        <div class="mb-3">
            <label class="form-label" for="school_id_number">Student ID number</label>
            <input id="school_id_number" name="school_id_number" value="{{ old('school_id_number') }}" class="form-control" inputmode="numeric" pattern="[0-9]{8}" maxlength="8" required>
            <div class="form-text">Enter the exact 8-digit Student ID, for example: 19106517. Your verified study load will be linked by an authorized administrator.</div>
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
    <div class="text-center mt-3 small text-muted">Already registered? <a href="{{ route('login') }}"><strong>Sign in</strong></a></div>
</section>
@endsection
