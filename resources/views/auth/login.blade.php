@extends('layouts.public')
@section('title', ($portal === 'student' ? 'Student sign in' : ($portal === 'staff' ? 'Staff sign in' : 'Sign in')).' - CONSULTA.AI')

@section('content')
<section class="auth-card app-card">
    <h1>{{ $portal === 'student' ? 'Student sign in' : ($portal === 'staff' ? 'Staff sign in' : 'Sign in') }}</h1>
    <p id="login-audience">{{ $portal === 'student' ? 'Student accounts' : ($portal === 'staff' ? 'Faculty · Dean · Guidance / SAO · Admin' : 'Student · Faculty · Dean · Guidance / SAO · Admin') }}</p>
    <nav class="auth-entry-links" aria-label="Sign-in options">
        <a href="{{ route('student.login') }}" @if($portal === 'student') aria-current="page" @endif>Student sign in</a>
        <a href="{{ route('staff.login') }}" @if($portal === 'staff') aria-current="page" @endif>Staff sign in</a>
    </nav>
    @if(session('status'))<div class="alert alert-success mt-3" role="status">{{ session('status') }}</div>@endif


    <form method="POST" action="{{ route('login.submit') }}" class="mt-4" aria-describedby="login-audience">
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

    @if($portal !== 'staff')
    <div class="text-center mt-3 small text-muted">New student? <a href="{{ route('register') }}"><strong>Create a student account</strong></a></div>
    @else
    <div class="text-center mt-3 small"><a href="{{ route('landing') }}#account-access">Staff account access</a></div>
    @endif
    @if($portal !== 'all')<div class="text-center mt-2 small"><a href="{{ route('login') }}">Shared sign in for all accounts</a></div>@endif

</section>
@endsection
