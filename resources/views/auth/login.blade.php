@extends('layouts.auth')
@section('title', ($portal === 'student' ? 'Student sign in' : ($portal === 'staff' ? 'Staff sign in' : 'Sign in')).' - CONSULTA.AI')

@section('content')
<h1>{{ $portal === 'student' ? 'Student sign in' : ($portal === 'staff' ? 'Staff sign in' : 'Sign in') }}</h1>
<p class="auth-audience" id="login-audience">
    @if($portal === 'staff')
        Faculty, Dean, Guidance / SAO, and Admin accounts sign in with your institutionally provisioned Google email or password to open your assigned workspace.
    @elseif($portal === 'student')
        Students sign in with Google to get started, or use your registered institutional password.
    @else
        Students sign in with Google to get started. Faculty, Dean, Guidance / SAO, and Admin accounts route automatically to your assigned workspace.
    @endif
</p>

@if($googleConfigured)
    <a class="btn-google" href="{{ route('auth.google.redirect') }}">
        @include('partials.icon', ['name' => 'google'])
        <span>Continue with Google</span>
    </a>
@else
    <div class="privacy-note mb-3" role="status">
        Google sign-in is not configured in this local environment. Use institutional password sign-in below.
    </div>
@endif

<details class="auth-password-disclosure"{{ ($errors->any() || ! $googleConfigured) ? ' open' : '' }}>
    <summary>
        <span>Sign in with institutional password</span>
        @include('partials.icon', ['name' => 'chevron-down'])
    </summary>
    <div class="auth-disclosure-body">
        <form method="POST" action="{{ route('login.submit') }}" aria-describedby="login-audience">
            @csrf
            <div class="mb-3">
                <label class="form-label" for="email">Email address</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" class="form-control" autocomplete="email" required @if($errors->any() || ! $googleConfigured) autofocus @endif>
            </div>
            <div class="mb-3">
                <label class="form-label" for="password">Password</label>
                <input id="password" type="password" name="password" class="form-control" autocomplete="current-password" required>
            </div>
            <button class="btn btn-charcoal w-100 py-2" type="submit">Sign in</button>
        </form>
        <div class="auth-meta-links">
            <a href="{{ route('password.request') }}">Forgot password?</a>
            @if($portal !== 'staff')
                <a href="{{ route('register') }}">Create a student account</a>
            @else
                <a href="{{ route('landing') }}#account-access">Staff account access</a>
            @endif
        </div>
    </div>
</details>

@if($portal === 'staff')
    <div class="auth-footer-note">
        Need a different workspace? <a href="{{ route('login') }}">Unified sign in</a>
    </div>
@elseif($portal === 'student')
    <div class="auth-footer-note">
        Faculty or office staff? <a href="{{ route('login') }}">Unified sign in</a>
    </div>
@endif
@endsection
