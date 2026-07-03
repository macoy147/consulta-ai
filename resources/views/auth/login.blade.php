@extends('layouts.public')
@section('title', 'Sign in - CONSULTA.AI')

@section('content')
<section class="auth-card app-card">
    <span class="type-badge mb-3">Secure role-based access</span>
    <h1>Welcome back</h1>
    <p>Sign in with your CONSULTA.AI account to open the correct role workspace.</p>

    <form method="POST" action="{{ route('login.submit') }}" class="mt-4">
        @csrf
        <div class="mb-3">
            <label class="form-label" for="email">Email address</label>
            <input id="email" type="email" name="email" value="{{ old('email') }}" class="form-control" autocomplete="email" required autofocus>
        </div>
        <div class="mb-4">
            <label class="form-label" for="password">Password</label>
            <input id="password" type="password" name="password" class="form-control" autocomplete="current-password" required>
        </div>
        <button class="btn btn-charcoal w-100 py-2" type="submit">Sign in</button>
    </form>

    <div class="text-center mt-3 small text-muted">Student without an account? <a href="{{ route('register') }}"><strong>Register here</strong></a></div>

    <details class="mt-4 privacy-note">
        <summary><strong>Local demonstration accounts</strong></summary>
        <div class="mt-2">
            Admin: admin@consulta.ai<br>
            Faculty: faculty@consulta.ai<br>
            Dean: dean@consulta.ai<br>
            Guidance: guidance@consulta.ai<br>
            Student: student@consulta.ai<br>
            Password for local demo accounts: <strong>password123</strong>
        </div>
    </details>
</section>
@endsection
