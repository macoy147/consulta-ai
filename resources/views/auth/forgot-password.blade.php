@extends('layouts.public')
@section('title', 'Reset password - CONSULTA.AI')
@section('content')
<section class="auth-card app-card">
    <h1>Reset password</h1>
    @if(session('status'))<div class="alert alert-success mt-3" role="status">{{ session('status') }}</div>@endif
    @unless($available)<div class="alert alert-warning mt-3" role="status">Password recovery is currently unavailable. Contact administration.</div>@endunless
    <form method="POST" action="{{ route('password.email') }}" class="mt-4">
        @csrf
        <div class="mb-3"><label class="form-label" for="email">Email address</label><input id="email" type="email" name="email" value="{{ old('email') }}" class="form-control" autocomplete="email" maxlength="255" required autofocus></div>
        <button class="btn btn-charcoal w-100" type="submit" @disabled(! $available)>Send reset link</button>
    </form>
    <a class="d-inline-block mt-3" href="{{ route('login') }}">Back to sign in</a>
</section>
@endsection
