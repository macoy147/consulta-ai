@extends('layouts.public')
@section('title', 'Sign in - CONSULTA.AI')

@section('content')
<section class="auth-card app-card">
    <h1>Welcome back</h1>
    @if(session('status'))<div class="alert alert-success mt-3" role="status">{{ session('status') }}</div>@endif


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
    <div class="text-center mt-3"><a href="{{ route('password.request') }}">Forgot password?</a></div>

    <div class="text-center mt-3 small text-muted">Student without an account? <a href="{{ route('register') }}"><strong>Register here</strong></a></div>

</section>
@endsection
