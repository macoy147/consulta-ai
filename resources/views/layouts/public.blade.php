<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'CONSULTA.AI')</title>
    <link href="{{ asset('vendor/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('css/consulta.css') }}" rel="stylesheet">
</head>
<body class="public-body">
<header class="public-header">
    <a class="public-brand" href="{{ route('landing') }}">
        <img src="{{ asset('images/consulta-logo.jpg') }}" alt="CONSULTA logo">
        <span><strong>CONSULTA.AI</strong><small>Consultation, Advising & Case Management</small></span>
    </a>
    <nav>
        @guest
            <a class="btn btn-outline-dark" href="{{ route('login') }}">Sign in</a>
            <a class="btn btn-charcoal" href="{{ route('register') }}">Student registration</a>
        @else
            <a class="btn btn-charcoal" href="{{ route('dashboard.redirect') }}">Open dashboard</a>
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
</body>
</html>
