<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'CONSULTA.AI')</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="{{ asset('css/consulta.css') }}" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-lg bg-white border-bottom">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center gap-2" href="{{ route('landing') }}">
            <span class="logo-mark">C</span>
            <span>CONSULTA.AI</span>
        </a>
        <div class="d-flex gap-2">
            @guest
                <a class="btn btn-outline-primary" href="{{ route('login') }}">Login</a>
                <a class="btn btn-primary" href="{{ route('register') }}">Register as Student</a>
            @else
                <a class="btn btn-primary" href="{{ route('dashboard.redirect') }}">Dashboard</a>
            @endguest
        </div>
    </div>
</nav>

<main class="container py-4">
    @yield('content')
</main>
</body>
</html>
