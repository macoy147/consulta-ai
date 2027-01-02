<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'CONSULTA.AI')</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/jpeg" href="{{ asset('images/consulta-logo.jpg') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/consulta-logo.jpg') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Gelasio:wght@500;600;700&family=Lato:wght@400;700&family=Spline+Sans+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link href="{{ asset('vendor/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('css/consulta.css') }}" rel="stylesheet">
    @stack('styles')
</head>
<body class="public-body">
<div class="scroll-progress-bar" id="scroll-progress" aria-hidden="true"></div>
<header class="public-header" id="public-header">
    <a class="public-brand" href="{{ route('landing') }}" aria-label="CONSULTA.AI home">
        <img src="{{ asset('images/consulta-logo.jpg') }}" class="public-brand-logo" alt="CONSULTA logo">
        <span><strong>CONSULTA.AI</strong>@if(request()->routeIs('landing'))<small>Academic Consultation &amp; Advising</small>@endif</span>
    </a>
    <nav class="public-nav-center" aria-label="Public navigation">
        @if(request()->routeIs('landing'))
            <a class="public-nav-link" href="#how-it-works">How it works</a>
            <a class="public-nav-link" href="#capabilities">Capabilities</a>
            <a class="public-nav-link" href="#roles">Roles</a>
            <a class="public-nav-link" href="#walkthrough">Walkthrough</a>
            <a class="public-nav-link" href="#faq">FAQ</a>
        @else
            <a class="public-nav-link" href="{{ route('landing') }}">System overview</a>
        @endif
    </nav>
    <div class="public-nav-actions">
        @guest
            <a class="btn btn-outline-charcoal" href="{{ route('login') }}">Sign in</a>
            <a class="btn btn-charcoal btn-arrow" href="{{ route('register') }}"><span>Get started</span>@include('partials.icon', ['name' => 'arrow-right'])</a>
        @else
            <a class="btn btn-charcoal" href="{{ route('dashboard.redirect') }}">Open dashboard</a>
        @endguest
    </div>
</header>

<main class="public-main">
    @if($errors->any())
        <div class="alert alert-danger auth-alert">
            <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    @yield('content')
</main>
<script>
(() => {
    const header = document.getElementById('public-header');
    const bar = document.getElementById('scroll-progress');
    if (!header && !bar) return;
    function syncScroll() {
        const y = window.scrollY || 0;
        if (header) header.toggleAttribute('data-scrolled', y > 18);
        if (bar) {
            const max = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
            bar.style.transform = 'scaleX(' + Math.min(1, Math.max(0, y / max)) + ')';
        }
    }
    window.addEventListener('scroll', syncScroll, { passive: true });
    syncScroll();
})();
</script>
@stack('scripts')
</body>
</html>
