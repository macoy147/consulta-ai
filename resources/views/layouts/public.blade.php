<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'CONSULTA.AI')</title>
    <link href="{{ asset('vendor/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('css/consulta.css') }}" rel="stylesheet">
    @stack('styles')
</head>
<body class="public-body">
<header class="public-header">
    <a class="public-brand" href="{{ route('landing') }}">
        <img src="{{ asset('images/consulta-logo.jpg') }}" alt="CONSULTA logo">
        <span><strong>CONSULTA.AI</strong>@if(request()->routeIs('landing'))<small>Consultation, Advising & Case Management</small>@endif</span>
    </a>
    <nav>
        @guest
            @if(request()->routeIs('landing'))
            <a class="public-nav-link" href="{{ route('landing') }}#features">Features</a>
            <a class="public-nav-link" href="{{ route('landing') }}#workflow">How it works</a>
            <a class="public-nav-link" href="{{ route('landing') }}#walkthrough">Page walkthrough</a>
            @else
            <a class="public-nav-link" href="{{ route('landing') }}">System overview</a>
            @endif
            <a class="btn btn-outline-dark" href="{{ route('login') }}">Sign in</a>
            <a class="btn btn-charcoal" href="{{ route('register') }}">Student registration</a>
        @else
            @if(! request()->routeIs('verification.notice') || ! app(\App\Services\AccountEmailService::class)->verificationRequired() || auth()->user()->hasVerifiedEmail())
                <a class="btn btn-charcoal" href="{{ route('dashboard.redirect') }}">Open dashboard</a>
            @endif
        @endguest
    </nav>
</header>

<main class="public-main">
    @if($errors->any())
        <div class="alert alert-danger auth-alert">
            <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    @yield('content')
</main>
@stack('scripts')
</body>
</html>
