@extends('layouts.auth')
@section('title', 'Complete student profile - CONSULTA.AI')

@section('content')
<h1>Complete your student profile</h1>
<p class="auth-audience">Enter your 8-digit Student ID to finish creating your Student workspace.</p>

<div class="auth-google-pill">
    @include('partials.icon', ['name' => 'google'])
    <span>{{ $pending['email'] }}</span>
</div>

<form method="POST" action="{{ route('auth.google.onboarding.store') }}">
    @csrf
    <div class="mb-3">
        <label class="form-label" for="name">Full name</label>
        <input id="name" name="name" value="{{ old('name', $pending['name']) }}" class="form-control" autocomplete="name" maxlength="255" required>
    </div>
    <div class="mb-4">
        <label class="form-label" for="school_id_number">Student ID number</label>
        <input id="school_id_number" name="school_id_number" value="{{ old('school_id_number') }}" class="form-control code-mono" inputmode="numeric" pattern="[0-9]{8}" maxlength="8" placeholder="20260001" required autofocus>
        <div class="form-text">Exactly 8 digits. Verified program and schedule details update once your study load is reviewed.</div>
    </div>
    <button class="btn btn-charcoal w-100 py-2" type="submit">Complete setup &amp; continue</button>
</form>

<form method="POST" action="{{ route('auth.google.onboarding.cancel') }}" class="auth-footer-note">
    @csrf
    <button class="btn btn-link btn-sm p-0 text-decoration-none" type="submit">Cancel and use another Google account</button>
</form>
@endsection
