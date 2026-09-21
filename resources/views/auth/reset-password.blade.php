@extends('layouts.public')
@section('title', 'Choose a new password - CONSULTA.AI')
@section('content')
<section class="auth-card app-card">
    <h1>Choose a new password</h1>
    <form method="POST" action="{{ route('password.update') }}" class="mt-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div class="mb-3"><label class="form-label" for="email">Email address</label><input id="email" type="email" name="email" value="{{ old('email', $email) }}" class="form-control" autocomplete="email" maxlength="255" required></div>
        <div class="mb-3"><label class="form-label" for="password">New password</label><input id="password" type="password" name="password" class="form-control" autocomplete="new-password" minlength="8" maxlength="72" required autofocus><div class="form-text">At least 8 characters</div></div>
        <div class="mb-4"><label class="form-label" for="password_confirmation">Confirm new password</label><input id="password_confirmation" type="password" name="password_confirmation" class="form-control" autocomplete="new-password" minlength="8" maxlength="72" required></div>
        <button class="btn btn-charcoal w-100" type="submit">Save new password</button>
    </form>
    <a class="d-inline-block mt-3" href="{{ route('password.request') }}">Request a new link</a>
</section>
@endsection
