@extends('layouts.public')
@section('title', 'Complete student profile - CONSULTA.AI')

@section('content')
<section class="auth-card app-card">
    <h1>Complete your student profile</h1>
    <p>Signed in with Google as <strong>{{ $pending['email'] }}</strong>.</p>
    <form method="POST" action="{{ route('auth.google.onboarding.store') }}" class="mt-4">
        @csrf
        <div class="mb-3">
            <label class="form-label" for="name">Full name</label>
            <input id="name" name="name" value="{{ old('name', $pending['name']) }}" class="form-control" autocomplete="name" required>
        </div>
        <div class="mb-4">
            <label class="form-label" for="school_id_number">Student ID number (8 digits)</label>
            <input id="school_id_number" name="school_id_number" value="{{ old('school_id_number') }}" class="form-control" inputmode="numeric" pattern="[0-9]{8}" maxlength="8" required autofocus>
        </div>
        <button class="btn btn-charcoal w-100 py-2" type="submit">Complete setup &amp; continue</button>
    </form>
    <form method="POST" action="{{ route('auth.google.onboarding.cancel') }}" class="mt-3 text-center">
        @csrf
        <button class="btn btn-link btn-sm" type="submit">Cancel and use another account</button>
    </form>
</section>
@endsection
