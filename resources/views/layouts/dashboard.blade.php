<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'CONSULTA.AI')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Gelasio:wght@500;600;700&family=Lato:wght@400;700&family=Spline+Sans+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link href="{{ asset('vendor/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('css/consulta.css') }}" rel="stylesheet">
    @stack('styles')
</head>
<body class="app-body">
@php
    $u = auth()->user();
    $workspaceSubtitle = match (true) {
        $u->isStudent() => 'Student Workspace',
        $u->isFaculty() => 'Faculty Workspace',
        $u->isDean() => 'Dean Workspace',
        $u->isGuidanceSao() => 'Guidance / SAO',
        $u->isAdmin() => 'Administration',
        default => 'Workspace',
    };
@endphp
<button class="mobile-menu-button" type="button" onclick="document.body.classList.toggle('sidebar-open')" aria-label="Toggle navigation menu">Menu</button>
<div class="sidebar-scrim" onclick="document.body.classList.remove('sidebar-open')"></div>

<div class="dashboard-shell">
    <aside class="sidebar" aria-label="Workspace navigation">
        <div class="sidebar-header">
            <a class="brand" href="{{ route('dashboard.redirect') }}">
                <span class="brand-mark">@include('partials.icon', ['name' => 'shield'])</span>
                <span>
                    <strong>CONSULTA.AI</strong>
                    <small>{{ $workspaceSubtitle }}</small>
                </span>
            </a>
        </div>

        <nav class="sidebar-nav">
            @if($u->isStudent())
                <span class="nav-heading">Student workspace</span>
                <a class="{{ request()->routeIs('student.dashboard') ? 'active' : '' }}" href="{{ route('student.dashboard') }}">@include('partials.icon', ['name' => 'overview'])<span class="nav-label">Overview</span></a>
                <a class="{{ request()->routeIs('student.requests.create') ? 'active' : '' }}" href="{{ route('student.requests.create') }}">@include('partials.icon', ['name' => 'plus'])<span class="nav-label">New consultation request</span></a>
                <a class="{{ request()->routeIs('student.requests.index','student.requests.show') ? 'active' : '' }}" href="{{ route('student.requests.index') }}">@include('partials.icon', ['name' => 'queue'])<span class="nav-label">My requests &amp; cases</span></a>
                <a class="{{ request()->routeIs('student.cases.*') ? 'active' : '' }}" href="{{ route('student.cases.index') }}">@include('partials.icon', ['name' => 'cases'])<span class="nav-label">Case history</span></a>
                <a class="{{ request()->routeIs('student.study-load') ? 'active' : '' }}" href="{{ route('student.study-load') }}">@include('partials.icon', ['name' => 'verify'])<span class="nav-label">Study load</span></a>
                <a class="{{ request()->routeIs('student.study-load.ocr*') ? 'active' : '' }}" href="{{ route('student.study-load.ocr') }}">@include('partials.icon', ['name' => 'ocr'])<span class="nav-label">Study-load OCR</span></a>
                <a class="{{ request()->routeIs('student.appointments.*') ? 'active' : '' }}" href="{{ route('student.appointments.index') }}">@include('partials.icon', ['name' => 'calendar'])<span class="nav-label">Appointments</span></a>
                <a class="{{ request()->routeIs('student.notifications.*') ? 'active' : '' }}" href="{{ route('student.notifications.index') }}">@include('partials.icon', ['name' => 'bell'])<span class="nav-label">Notifications</span>@if(($notificationUnreadCount ?? 0) > 0)<span class="nav-count"><span aria-hidden="true">{{ $notificationUnreadCount }}</span><span class="visually-hidden">{{ $notificationUnreadCount }} unread notifications</span></span>@endif</a>
            @elseif($u->isFaculty())
                <span class="nav-heading">Faculty workspace</span>
                <a class="{{ request()->routeIs('faculty.dashboard') ? 'active' : '' }}" href="{{ route('faculty.dashboard') }}">@include('partials.icon', ['name' => 'overview'])<span class="nav-label">Overview</span></a>
                <a class="{{ request()->routeIs('faculty.queue.*','faculty.requests.*') ? 'active' : '' }}" href="{{ route('faculty.queue.index') }}">@include('partials.icon', ['name' => 'queue'])<span class="nav-label">Consultation queue</span></a>
                <a class="{{ request()->routeIs('faculty.cases.*') ? 'active' : '' }}" href="{{ route('faculty.cases.index') }}">@include('partials.icon', ['name' => 'cases'])<span class="nav-label">Case documentation</span></a>
                <a class="{{ request()->routeIs('faculty.referrals.*') ? 'active' : '' }}" href="{{ route('faculty.referrals.index') }}">@include('partials.icon', ['name' => 'referrals'])<span class="nav-label">Referrals</span></a>
                <a class="{{ request()->routeIs('faculty.reports.*') ? 'active' : '' }}" href="{{ route('faculty.reports.index') }}">@include('partials.icon', ['name' => 'reports'])<span class="nav-label">Reports</span></a>
                <a class="{{ request()->routeIs('faculty.teaching-load.ocr*') ? 'active' : '' }}" href="{{ route('faculty.teaching-load.ocr') }}">@include('partials.icon', ['name' => 'ocr'])<span class="nav-label">Teaching-load OCR</span></a>
                <a class="{{ request()->routeIs('faculty.availability.*') ? 'active' : '' }}" href="{{ route('faculty.availability.index') }}">@include('partials.icon', ['name' => 'clock'])<span class="nav-label">Availability &amp; slots</span></a>
                <a class="{{ request()->routeIs('faculty.appointments.*') ? 'active' : '' }}" href="{{ route('faculty.appointments.index') }}">@include('partials.icon', ['name' => 'calendar'])<span class="nav-label">Appointment schedule</span></a>
                <a class="{{ request()->routeIs('faculty.notifications.*') ? 'active' : '' }}" href="{{ route('faculty.notifications.index') }}">@include('partials.icon', ['name' => 'bell'])<span class="nav-label">Notifications</span>@if(($notificationUnreadCount ?? 0) > 0)<span class="nav-count"><span aria-hidden="true">{{ $notificationUnreadCount }}</span><span class="visually-hidden">{{ $notificationUnreadCount }} unread notifications</span></span>@endif</a>
            @elseif($u->isDean())
                <span class="nav-heading">Dean workspace</span>
                <a class="{{ request()->routeIs('dean.dashboard') ? 'active' : '' }}" href="{{ route('dean.dashboard') }}">@include('partials.icon', ['name' => 'overview'])<span class="nav-label">Overview</span></a>
                <a class="{{ request()->routeIs('dean.cases.*') ? 'active' : '' }}" href="{{ route('dean.cases.index') }}">@include('partials.icon', ['name' => 'cases'])<span class="nav-label">Academic cases</span></a>
                <a class="{{ request()->routeIs('dean.referrals.*') ? 'active' : '' }}" href="{{ route('dean.referrals.index') }}">@include('partials.icon', ['name' => 'referrals'])<span class="nav-label">Referral inbox</span></a>
                <a class="{{ request()->routeIs('dean.reports.*') ? 'active' : '' }}" href="{{ route('dean.reports.index') }}">@include('partials.icon', ['name' => 'reports'])<span class="nav-label">Department reports</span></a>
            @elseif($u->isGuidanceSao())
                <span class="nav-heading">Restricted support workspace</span>
                <a class="{{ request()->routeIs('guidance.dashboard') ? 'active' : '' }}" href="{{ route('guidance.dashboard') }}">@include('partials.icon', ['name' => 'overview'])<span class="nav-label">Overview</span></a>
                <a class="{{ request()->routeIs('guidance.cases.*') ? 'active' : '' }}" href="{{ route('guidance.cases.index') }}">@include('partials.icon', ['name' => 'cases'])<span class="nav-label">Authorized cases</span></a>
                <a class="{{ request()->routeIs('guidance.referrals.*') ? 'active' : '' }}" href="{{ route('guidance.referrals.index') }}">@include('partials.icon', ['name' => 'referrals'])<span class="nav-label">Referral inbox</span></a>
                <a class="{{ request()->routeIs('guidance.reports.*') ? 'active' : '' }}" href="{{ route('guidance.reports.index') }}">@include('partials.icon', ['name' => 'reports'])<span class="nav-label">Restricted reports</span></a>
            @elseif($u->isAdmin())
                <span class="nav-heading">Administration</span>
                <a class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}">@include('partials.icon', ['name' => 'overview'])<span class="nav-label">System overview</span></a>
                <a class="{{ request()->routeIs('admin.users.*') ? 'active' : '' }}" href="{{ route('admin.users.index') }}">@include('partials.icon', ['name' => 'users'])<span class="nav-label">Users &amp; roles</span></a>
                <a class="{{ request()->routeIs('admin.academic.*','admin.intake.*','admin.advisers.*') ? 'active' : '' }}" href="{{ route('admin.academic.index') }}">@include('partials.icon', ['name' => 'routing'])<span class="nav-label">Academic routing data</span></a>
                <a class="{{ request()->routeIs('admin.study-load.submissions.*') ? 'active' : '' }}" href="{{ route('admin.study-load.submissions.index') }}">@include('partials.icon', ['name' => 'verify'])<span class="nav-label">Study-load verification</span></a>
                <a class="{{ request()->routeIs('admin.reports.*') ? 'active' : '' }}" href="{{ route('admin.reports.index') }}">@include('partials.icon', ['name' => 'reports'])<span class="nav-label">Reports</span></a>
                <a class="{{ request()->routeIs('admin.audit.*') ? 'active' : '' }}" href="{{ route('admin.audit.index') }}">@include('partials.icon', ['name' => 'audit'])<span class="nav-label">Audit logs</span></a>
                <a class="{{ request()->routeIs('admin.settings') ? 'active' : '' }}" href="{{ route('admin.settings') }}">@include('partials.icon', ['name' => 'settings'])<span class="nav-label">Scheduling settings</span></a>
            @endif

            <span class="nav-heading nav-heading-secondary">Account</span>
            @if($u->isAdmin())
                <a class="{{ request()->routeIs('admin.notifications.*') ? 'active' : '' }}" href="{{ route('admin.notifications.index') }}">@include('partials.icon', ['name' => 'bell'])<span class="nav-label">Notifications</span>@if(($notificationUnreadCount ?? 0) > 0)<span class="nav-count"><span aria-hidden="true">{{ $notificationUnreadCount }}</span><span class="visually-hidden">{{ $notificationUnreadCount }} unread notifications</span></span>@endif</a>
            @elseif($u->isDean())
                <a class="{{ request()->routeIs('dean.notifications.*') ? 'active' : '' }}" href="{{ route('dean.notifications.index') }}">@include('partials.icon', ['name' => 'bell'])<span class="nav-label">Notifications</span>@if(($notificationUnreadCount ?? 0) > 0)<span class="nav-count"><span aria-hidden="true">{{ $notificationUnreadCount }}</span><span class="visually-hidden">{{ $notificationUnreadCount }} unread notifications</span></span>@endif</a>
            @elseif($u->isGuidanceSao())
                <a class="{{ request()->routeIs('guidance.notifications.*') ? 'active' : '' }}" href="{{ route('guidance.notifications.index') }}">@include('partials.icon', ['name' => 'bell'])<span class="nav-label">Notifications</span>@if(($notificationUnreadCount ?? 0) > 0)<span class="nav-count"><span aria-hidden="true">{{ $notificationUnreadCount }}</span><span class="visually-hidden">{{ $notificationUnreadCount }} unread notifications</span></span>@endif</a>
            @endif
            <a class="{{ request()->routeIs('profile.*') ? 'active' : '' }}" href="{{ route('profile.edit') }}">@include('partials.icon', ['name' => 'user'])<span class="nav-label">Profile &amp; password</span></a>
            <a href="{{ route('landing') }}#walkthrough">@include('partials.icon', ['name' => 'book'])<span class="nav-label">System guide</span></a>
        </nav>

        <div class="sidebar-footer">
            <form method="POST" action="{{ route('logout') }}" class="sidebar-logout" onsubmit="return confirm('Are you sure you want to sign out of CONSULTA.AI?')">
                @csrf
                <button type="submit">@include('partials.icon', ['name' => 'logout'])<span>Sign out</span></button>
            </form>
        </div>
    </aside>

    <main class="main-content">
        <header class="topbar">
            <div class="topbar-context">{{ $workspaceSubtitle }}</div>
            <div class="topbar-user">
                <span class="topbar-user-name">{{ $u->display_name ?? $u->name }}</span>
                @if($u->institutional_id)<span class="topbar-user-id code-mono">{{ $u->institutional_id }}</span>@endif
                <span class="topbar-role-chip">{{ $u->roleLabel() }}</span>
                <span class="status-badge status-active">Active</span>
            </div>
        </header>

        @if(session('success'))<div class="alert alert-success app-alert" role="status">{{ session('success') }}</div>@endif
        @if($errors->any())<div class="alert alert-danger app-alert" role="alert"><strong>Please check:</strong><ul class="mb-0 mt-1">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
        @yield('content')
    </main>
</div>
@stack('scripts')
</body>
</html>
