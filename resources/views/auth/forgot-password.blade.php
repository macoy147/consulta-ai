@extends('layouts.auth')
@section('title', 'Reset password - CONSULTA.AI')

@section('content')
<h1>Reset password</h1>
<p class="auth-audience">Enter the email address for an active institutional password account. Accounts that use Google Sign-In only do not require a local password reset.</p>

@unless($available)
    <div class="alert alert-warning app-alert mb-3" role="status">Password recovery is currently unavailable. Contact administration.</div>
@endunless

<form method="POST" action="{{ route('password.email') }}">
    @csrf
    <div class="mb-3">
        <label class="form-label" for="email">Email address</label>
        <input id="email" type="email" name="email" value="{{ old('email') }}" class="form-control" autocomplete="email" maxlength="255" required autofocus>
    </div>
    <button class="btn btn-charcoal w-100 py-2" type="submit" @disabled(! $available)>Send reset link</button>
</form>

<div class="auth-footer-note">
    <a href="{{ route('login') }}">Back to sign in</a>
</div>
@endsection
