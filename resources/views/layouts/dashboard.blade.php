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
<div class="dashboard-shell">
    <aside class="sidebar">
        <div class="brand">
            <span class="logo-mark">C</span>
            <span>CONSULTA.AI</span>
        </div>

        @if(auth()->user()->role === 'student')
            <a href="{{ route('student.dashboard') }}">Dashboard</a>
            <a href="{{ route('student.requests.create') }}">Submit Request</a>
            <a href="{{ route('student.requests.index') }}">My Requests</a>
            <a href="{{ route('student.appointments.index') }}">Appointment Status</a>
        @elseif(auth()->user()->role === 'faculty')
            <a href="{{ route('faculty.dashboard') }}">Dashboard</a>
            <a href="{{ route('faculty.availability.index') }}">Manage Availability</a>
            <a href="{{ route('faculty.queue.index') }}">Request Queue</a>
            <a href="{{ route('faculty.appointments.index') }}">Appointment Schedule</a>
        @elseif(auth()->user()->role === 'admin')
            <a href="{{ route('admin.dashboard') }}">Dashboard</a>
            <a href="{{ route('admin.faculty.index') }}">Faculty Accounts</a>
            <a href="{{ route('admin.faculty.create') }}">Create Faculty</a>
        @endif

        <form method="POST" action="{{ route('logout') }}" class="mt-4">
            @csrf
            <button class="btn btn-light w-100" type="submit">Logout</button>
        </form>
    </aside>

    <main class="main-content">
        <div class="topbar">
            <div>
                <strong>{{ auth()->user()->display_name ?? auth()->user()->name }}</strong>
                <div class="text-muted small">{{ ucfirst(auth()->user()->role) }} Account</div>
            </div>
            <span class="status-badge status-approved">{{ auth()->user()->account_status }}</span>
        </div>

        @yield('content')
    </main>
</div>
</body>
</html>
