<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Sign in - CONSULTA.AI')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Gelasio:wght@500;600;700&family=Lato:wght@400;700&family=Spline+Sans+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link href="{{ asset('vendor/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('css/consulta.css') }}" rel="stylesheet">
    @stack('styles')
</head>
<body class="auth-split-body">
<div class="auth-split">
    <aside class="auth-sanctuary-panel" aria-label="Institutional portal branding">
        <div class="auth-sanctuary-top">
            <a class="auth-sanctuary-badge" href="{{ route('landing') }}">
                <span class="auth-shield-mark">@include('partials.icon', ['name' => 'shield'])</span>
                <span>UNIVERSITY PORTAL</span>
            </a>
        </div>
        <div class="auth-sanctuary-brand">
            <div class="auth-brand-wordmark">CONSULTA.AI</div>
            <p class="auth-brand-tagline">Academic Consultation, Advising &amp; Case Management</p>
        </div>
        <div class="auth-sanctuary-foot">
            <span>Role-verified institutional access · Philippine time (UTC+8)</span>
        </div>
    </aside>

    <main class="auth-workspace-pane">
        <header class="auth-workspace-topbar">
            <a class="auth-back-link" href="{{ route('landing') }}">
                @include('partials.icon', ['name' => 'arrow-left'])
                <span>Back to system overview</span>
            </a>
        </header>

        <div class="auth-center-wrap">
            <section class="auth-panel">
                @if(session('status'))
                    <div class="alert alert-{{ session('status_type') === 'warning' ? 'warning' : 'success' }} app-alert mb-3" role="status">{{ session('status') }}</div>
                @endif
                @if($errors->any())
                    <div class="alert alert-danger app-alert mb-3" role="alert">
                        <ul class="mb-0 ps-3">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    </div>
                @endif

                @yield('content')
            </section>
        </div>
    </main>
</div>
@stack('scripts')
</body>
</html>
