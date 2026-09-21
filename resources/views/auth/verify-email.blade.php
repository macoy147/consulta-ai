@extends('layouts.public')
@section('title', 'Email verification - CONSULTA.AI')
@section('content')
<section class="auth-card app-card">
    <h1>Email verification</h1>
    @if(session('status'))<div class="alert alert-{{ session('status_type') === 'warning' ? 'warning' : 'success' }} mt-3" role="status">{{ session('status') }}</div>@endif
    <div class="detail-item mt-3"><span>Email address</span><strong>{{ $user->email }}</strong></div>
    <div class="detail-item mt-3"><span>Status</span><strong>{{ $user->hasVerifiedEmail() ? 'Verified' : 'Not verified' }}</strong></div>
    @if(! $user->hasVerifiedEmail())
        @unless($available)<div class="alert alert-warning mt-3" role="status">Email verification is currently unavailable. Contact administration.</div>@endunless
        <form method="POST" action="{{ route('verification.send') }}" class="mt-4">@csrf<button class="btn btn-charcoal w-100" type="submit" @disabled(! $available)>Send verification email</button></form>
    @endif
    <div class="d-flex gap-3 flex-wrap mt-4">
        @if($user->hasVerifiedEmail() || ! app(\App\Services\AccountEmailService::class)->verificationRequired())<a href="{{ route('dashboard.redirect') }}">Open dashboard</a>@endif
        <a href="{{ route('profile.edit') }}">Profile</a>
        <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn btn-link p-0" type="submit">Sign out</button></form>
    </div>
</section>
@endsection
