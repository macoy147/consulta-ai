<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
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
<body class="app-body">
<script>
try {
    if (window.innerWidth > 980 && localStorage.getItem('consulta_sidebar_collapsed') === '1') {
        document.body.classList.add('sidebar-collapsed');
    }
} catch (e) {}
</script>
@php
    $u = auth()->user();
    $unreadCount = (int) ($notificationUnreadCount ?? 0);
    $workspaceSubtitle = match (true) {
        $u->isStudent() => 'Student Workspace',
        $u->isFaculty() => 'Faculty Workspace',
        $u->isDean() => 'Dean Workspace',
        $u->isGuidanceSao() => 'Guidance / SAO',
        $u->isAdmin() => 'Administration',
        default => 'Workspace',
    };

    $overviewRoute = match (true) {
        $u->isStudent() => 'student.dashboard',
        $u->isFaculty() => 'faculty.dashboard',
        $u->isDean() => 'dean.dashboard',
        $u->isGuidanceSao() => 'guidance.dashboard',
        default => 'admin.dashboard',
    };
    $overviewLabel = $u->isAdmin() ? 'System overview' : 'Overview';
    $overviewActive = request()->routeIs($overviewRoute);
    $settingsActive = request()->routeIs('settings.*', 'profile.*');

    if ($u->isStudent()) {
        $navGroups = [
            [
                'key' => 'student-consultations',
                'label' => 'Consultations',
                'icon' => 'queue',
                'items' => [
                    ['label' => 'New consultation request', 'route' => 'student.requests.create', 'active' => request()->routeIs('student.requests.create'), 'icon' => 'plus', 'guide' => 'nav-student-new'],
                    ['label' => 'My requests & cases', 'route' => 'student.requests.index', 'active' => request()->routeIs('student.requests.index', 'student.requests.show'), 'icon' => 'queue', 'guide' => 'nav-student-requests'],
                    ['label' => 'Case history', 'route' => 'student.cases.index', 'active' => request()->routeIs('student.cases.*'), 'icon' => 'cases', 'guide' => 'nav-student-cases'],
                ],
            ],
            [
                'key' => 'student-schedule',
                'label' => 'Schedule & Records',
                'icon' => 'calendar',
                'items' => [
                    ['label' => 'Appointments', 'route' => 'student.appointments.index', 'active' => request()->routeIs('student.appointments.*'), 'icon' => 'calendar', 'guide' => 'nav-student-appointments'],
                    ['label' => 'Study load', 'route' => 'student.study-load', 'active' => request()->routeIs('student.study-load'), 'icon' => 'verify', 'guide' => 'nav-student-studyload'],
                    ['label' => 'Study-load OCR', 'route' => 'student.study-load.ocr', 'active' => request()->routeIs('student.study-load.ocr*'), 'icon' => 'ocr', 'guide' => 'nav-student-ocr'],
                ],
            ],
            [
                'key' => 'student-account',
                'label' => 'Workspace & Settings',
                'icon' => 'settings',
                'items' => [
                    ['label' => 'Settings', 'route' => 'settings.index', 'active' => $settingsActive, 'icon' => 'sliders', 'guide' => 'nav-settings'],
                    ['type' => 'guide', 'label' => 'Workspace guide', 'icon' => 'compass', 'guide' => 'nav-guide'],
                ],
            ],
        ];
        $guideSteps = [
            ['target' => 'nav-overview', 'title' => 'Your Student Overview', 'body' => 'Track open consultation requests, upcoming appointments, and your verified study-load status at a glance.', 'url' => route('student.dashboard'), 'action' => 'Open overview'],
            ['target' => 'nav-student-new', 'title' => 'Submit a Consultation Request', 'body' => 'Describe a subject, advising, or office concern and pick a verified instructor open slot checked against your classes.', 'url' => route('student.requests.create'), 'action' => 'New request'],
            ['target' => 'nav-student-ocr', 'title' => 'Study Load & OCR Drafts', 'body' => 'View your verified classes under Study load, or scan a printed image/PDF in Study-load OCR to prepare a reviewed draft.', 'url' => route('student.study-load.ocr'), 'action' => 'Open OCR'],
            ['target' => 'nav-student-appointments', 'title' => 'Confirm & Manage Appointments', 'body' => 'Confirm slots proposed by faculty, request rescheduling if needed, and check meeting times in Philippine time (UTC+8).', 'url' => route('student.appointments.index'), 'action' => 'View appointments'],
            ['target' => 'topbar-notifications', 'title' => 'Top-Right Notifications', 'body' => 'Open the bell anytime to see alerts from faculty, offices, or administrators, mark them read, or open your full inbox.', 'url' => route('student.notifications.index'), 'action' => 'Open inbox'],
            ['target' => 'nav-settings', 'title' => 'Account Settings & Security', 'body' => 'Update profile info, set or change your password, toggle email alerts, or replay this guide anytime from Settings.', 'url' => route('settings.index'), 'action' => 'Open settings'],
        ];
    } elseif ($u->isFaculty()) {
        $navGroups = [
            [
                'key' => 'faculty-consultations',
                'label' => 'Consultations',
                'icon' => 'queue',
                'items' => [
                    ['label' => 'Consultation queue', 'route' => 'faculty.queue.index', 'active' => request()->routeIs('faculty.queue.*', 'faculty.requests.*'), 'icon' => 'queue', 'guide' => 'nav-faculty-queue'],
                    ['label' => 'Case documentation', 'route' => 'faculty.cases.index', 'active' => request()->routeIs('faculty.cases.*'), 'icon' => 'cases', 'guide' => 'nav-faculty-cases'],
                    ['label' => 'Referrals', 'route' => 'faculty.referrals.index', 'active' => request()->routeIs('faculty.referrals.*'), 'icon' => 'referrals', 'guide' => 'nav-faculty-referrals'],
                ],
            ],
            [
                'key' => 'faculty-scheduling',
                'label' => 'Scheduling',
                'icon' => 'calendar',
                'items' => [
                    ['label' => 'Availability & slots', 'route' => 'faculty.availability.index', 'active' => request()->routeIs('faculty.availability.*'), 'icon' => 'clock', 'guide' => 'nav-faculty-availability'],
                    ['label' => 'Appointment schedule', 'route' => 'faculty.appointments.index', 'active' => request()->routeIs('faculty.appointments.*'), 'icon' => 'calendar', 'guide' => 'nav-faculty-appointments'],
                ],
            ],
            [
                'key' => 'faculty-academic',
                'label' => 'Academic & Reports',
                'icon' => 'reports',
                'items' => [
                    ['label' => 'Teaching-load OCR', 'route' => 'faculty.teaching-load.ocr', 'active' => request()->routeIs('faculty.teaching-load.ocr*'), 'icon' => 'ocr', 'guide' => 'nav-faculty-ocr'],
                    ['label' => 'Reports', 'route' => 'faculty.reports.index', 'active' => request()->routeIs('faculty.reports.*'), 'icon' => 'reports', 'guide' => 'nav-faculty-reports'],
                ],
            ],
            [
                'key' => 'faculty-account',
                'label' => 'Workspace & Settings',
                'icon' => 'settings',
                'items' => [
                    ['label' => 'Settings', 'route' => 'settings.index', 'active' => $settingsActive, 'icon' => 'sliders', 'guide' => 'nav-settings'],
                    ['type' => 'guide', 'label' => 'Workspace guide', 'icon' => 'compass', 'guide' => 'nav-guide'],
                ],
            ],
        ];
        $guideSteps = [
            ['target' => 'nav-overview', 'title' => 'Your Faculty Overview', 'body' => 'See requests awaiting review, today\'s confirmed meetings, active cases, and open availability windows.', 'url' => route('faculty.dashboard'), 'action' => 'Open overview'],
            ['target' => 'nav-faculty-queue', 'title' => 'Review Consultation Queue', 'body' => 'Validate provisional priority/category suggestions, request clarification, or propose conflict-free slots.', 'url' => route('faculty.queue.index'), 'action' => 'Open queue'],
            ['target' => 'nav-faculty-cases', 'title' => 'Document Cases & Referrals', 'body' => 'Record session notes, publish student action plans, schedule follow-ups, or refer cases to the Dean or Guidance / SAO.', 'url' => route('faculty.cases.index'), 'action' => 'View cases'],
            ['target' => 'nav-faculty-availability', 'title' => 'Manage Availability & Slots', 'body' => 'Publish recurring or date-specific windows checked automatically against your verified class schedule.', 'url' => route('faculty.availability.index'), 'action' => 'Set availability'],
            ['target' => 'topbar-notifications', 'title' => 'Top-Right Notifications', 'body' => 'Check incoming student requests, confirmations, referral updates, and administrator account notices from the top-right bell.', 'url' => route('faculty.notifications.index'), 'action' => 'Open inbox'],
            ['target' => 'nav-settings', 'title' => 'Account Settings & Security', 'body' => 'Manage your office location, password/Google sign-in security, email notifications, and replay this guide anytime.', 'url' => route('settings.index'), 'action' => 'Open settings'],
        ];
    } elseif ($u->isDean()) {
        $navGroups = [
            [
                'key' => 'dean-oversight',
                'label' => 'Case Oversight',
                'icon' => 'cases',
                'items' => [
                    ['label' => 'Academic cases', 'route' => 'dean.cases.index', 'active' => request()->routeIs('dean.cases.*'), 'icon' => 'cases', 'guide' => 'nav-dean-cases'],
                    ['label' => 'Referral inbox', 'route' => 'dean.referrals.index', 'active' => request()->routeIs('dean.referrals.*'), 'icon' => 'referrals', 'guide' => 'nav-dean-referrals'],
                ],
            ],
            [
                'key' => 'dean-analytics',
                'label' => 'Analytics',
                'icon' => 'reports',
                'items' => [
                    ['label' => 'Department reports', 'route' => 'dean.reports.index', 'active' => request()->routeIs('dean.reports.*'), 'icon' => 'reports', 'guide' => 'nav-dean-reports'],
                ],
            ],
            [
                'key' => 'dean-account',
                'label' => 'Workspace & Settings',
                'icon' => 'settings',
                'items' => [
                    ['label' => 'Settings', 'route' => 'settings.index', 'active' => $settingsActive, 'icon' => 'sliders', 'guide' => 'nav-settings'],
                    ['type' => 'guide', 'label' => 'Workspace guide', 'icon' => 'compass', 'guide' => 'nav-guide'],
                ],
            ],
        ];
        $guideSteps = [
            ['target' => 'nav-overview', 'title' => 'Dean Workspace Overview', 'body' => 'Monitor escalated academic cases, pending referrals, and recent department consultation activity.', 'url' => route('dean.dashboard'), 'action' => 'Open overview'],
            ['target' => 'nav-dean-cases', 'title' => 'Review Academic Cases', 'body' => 'Inspect authorized cases, draft formal Dean decisions with reasons, and separate private notes from shared updates.', 'url' => route('dean.cases.index'), 'action' => 'Open cases'],
            ['target' => 'nav-dean-referrals', 'title' => 'Manage Referral Inbox', 'body' => 'Track incoming referrals from faculty and respond with structured decisions and status updates.', 'url' => route('dean.referrals.index'), 'action' => 'Open referrals'],
            ['target' => 'topbar-notifications', 'title' => 'Top-Right Notifications', 'body' => 'Receive instant alerts for new referrals, case updates, and administrator account notices from the top-right bell.', 'url' => route('dean.notifications.index'), 'action' => 'Open inbox'],
            ['target' => 'nav-settings', 'title' => 'Account Settings & Security', 'body' => 'Update your office details, password or Google sign-in method, and notification preferences.', 'url' => route('settings.index'), 'action' => 'Open settings'],
        ];
    } elseif ($u->isGuidanceSao()) {
        $navGroups = [
            [
                'key' => 'guidance-cases',
                'label' => 'Support Cases',
                'icon' => 'shield',
                'items' => [
                    ['label' => 'Authorized cases', 'route' => 'guidance.cases.index', 'active' => request()->routeIs('guidance.cases.*'), 'icon' => 'cases', 'guide' => 'nav-guidance-cases'],
                    ['label' => 'Referral inbox', 'route' => 'guidance.referrals.index', 'active' => request()->routeIs('guidance.referrals.*'), 'icon' => 'referrals', 'guide' => 'nav-guidance-referrals'],
                ],
            ],
            [
                'key' => 'guidance-analytics',
                'label' => 'Analytics',
                'icon' => 'reports',
                'items' => [
                    ['label' => 'Restricted reports', 'route' => 'guidance.reports.index', 'active' => request()->routeIs('guidance.reports.*'), 'icon' => 'reports', 'guide' => 'nav-guidance-reports'],
                ],
            ],
            [
                'key' => 'guidance-account',
                'label' => 'Workspace & Settings',
                'icon' => 'settings',
                'items' => [
                    ['label' => 'Settings', 'route' => 'settings.index', 'active' => $settingsActive, 'icon' => 'sliders', 'guide' => 'nav-settings'],
                    ['type' => 'guide', 'label' => 'Workspace guide', 'icon' => 'compass', 'guide' => 'nav-guide'],
                ],
            ],
        ];
        $guideSteps = [
            ['target' => 'nav-overview', 'title' => 'Guidance / SAO Overview', 'body' => 'Track authorized student-support cases, pending referrals, and follow-up reminders securely.', 'url' => route('guidance.dashboard'), 'action' => 'Open overview'],
            ['target' => 'nav-guidance-cases', 'title' => 'Confidential Case Interventions', 'body' => 'Record interventions, private office notes, follow-up dates, and separate updates shared with students or staff.', 'url' => route('guidance.cases.index'), 'action' => 'Open cases'],
            ['target' => 'nav-guidance-referrals', 'title' => 'Referral Inbox', 'body' => 'Review incoming student welfare referrals and track outcomes while protecting private counseling notes.', 'url' => route('guidance.referrals.index'), 'action' => 'Open referrals'],
            ['target' => 'topbar-notifications', 'title' => 'Top-Right Notifications', 'body' => 'View incoming welfare referrals, follow-up alerts, and account updates anytime from the top-right bell.', 'url' => route('guidance.notifications.index'), 'action' => 'Open inbox'],
            ['target' => 'nav-settings', 'title' => 'Account Settings & Security', 'body' => 'Manage profile details, sign-in security, email alert preferences, and replay this guide anytime.', 'url' => route('settings.index'), 'action' => 'Open settings'],
        ];
    } else {
        $navGroups = [
            [
                'key' => 'admin-users',
                'label' => 'Users & Access',
                'icon' => 'users',
                'items' => [
                    ['label' => 'Users & roles', 'route' => 'admin.users.index', 'active' => request()->routeIs('admin.users.*'), 'icon' => 'users', 'guide' => 'nav-admin-users'],
                    ['label' => 'Audit logs', 'route' => 'admin.audit.index', 'active' => request()->routeIs('admin.audit.*'), 'icon' => 'audit', 'guide' => 'nav-admin-audit'],
                ],
            ],
            [
                'key' => 'admin-academic',
                'label' => 'Academic Operations',
                'icon' => 'routing',
                'items' => [
                    ['label' => 'Academic routing data', 'route' => 'admin.academic.index', 'active' => request()->routeIs('admin.academic.*', 'admin.intake.*', 'admin.advisers.*'), 'icon' => 'routing', 'guide' => 'nav-admin-academic'],
                    ['label' => 'Study-load verification', 'route' => 'admin.study-load.submissions.index', 'active' => request()->routeIs('admin.study-load.submissions.*'), 'icon' => 'verify', 'guide' => 'nav-admin-verify'],
                    ['label' => 'Reports', 'route' => 'admin.reports.index', 'active' => request()->routeIs('admin.reports.*'), 'icon' => 'reports', 'guide' => 'nav-admin-reports'],
                ],
            ],
            [
                'key' => 'admin-system',
                'label' => 'System & Settings',
                'icon' => 'settings',
                'items' => [
                    ['label' => 'Settings', 'route' => 'settings.index', 'active' => $settingsActive, 'icon' => 'sliders', 'guide' => 'nav-settings'],
                    ['label' => 'Scheduling settings', 'route' => 'admin.settings', 'active' => request()->routeIs('admin.settings'), 'icon' => 'clock', 'guide' => 'nav-admin-scheduling'],
                    ['type' => 'guide', 'label' => 'Workspace guide', 'icon' => 'compass', 'guide' => 'nav-guide'],
                ],
            ],
        ];
        $guideSteps = [
            ['target' => 'nav-overview', 'title' => 'System Overview', 'body' => 'Monitor platform-wide consultation totals and jump straight to user management, routing, and reports.', 'url' => route('admin.dashboard'), 'action' => 'Open overview'],
            ['target' => 'nav-admin-users', 'title' => 'Provision Users & Roles', 'body' => 'Create Google Sign-In or institutional password accounts for Faculty, Dean, Guidance / SAO, and Students.', 'url' => route('admin.users.index'), 'action' => 'Manage users'],
            ['target' => 'nav-admin-academic', 'title' => 'Academic Routing & Schedules', 'body' => 'Configure academic terms, subjects, EDP offerings, instructor assignments, student advisers, and intake recipients.', 'url' => route('admin.academic.index'), 'action' => 'Open routing'],
            ['target' => 'nav-admin-verify', 'title' => 'Verify Student Study Loads', 'body' => 'Match submitted study-load drafts against institutional records before activating verified enrollment.', 'url' => route('admin.study-load.submissions.index'), 'action' => 'Review queue'],
            ['target' => 'topbar-notifications', 'title' => 'Top-Right Notifications', 'body' => 'See incoming study-load verification submissions and account notices directly from the top-right bell.', 'url' => route('admin.notifications.index'), 'action' => 'Open inbox'],
            ['target' => 'nav-settings', 'title' => 'Settings & Scheduling Policy', 'body' => 'Manage your profile, password security, notification preferences, and global scheduling policy rules in one Settings hub.', 'url' => route('settings.index'), 'action' => 'Open settings'],
        ];
    }
@endphp

<button class="mobile-menu-button" type="button" onclick="document.body.classList.toggle('sidebar-open')" aria-label="Toggle navigation menu">Menu</button>
<div class="sidebar-scrim" onclick="document.body.classList.remove('sidebar-open')"></div>

<div class="dashboard-shell">
    <aside class="sidebar" id="app-sidebar" aria-label="Workspace navigation" data-role-label="{{ $u->roleLabel() }}" data-guide-steps='@json($guideSteps)'>
        <div class="sidebar-header">
            <a class="brand" href="{{ route('dashboard.redirect') }}" title="CONSULTA.AI">
                <img src="{{ asset('images/consulta-logo.jpg') }}" class="brand-logo" alt="">
                <span class="brand-text">
                    <strong>CONSULTA.AI</strong>
                    <small>{{ $workspaceSubtitle }}</small>
                </span>
            </a>
        </div>

        <div class="sidebar-quickbar">
            <a class="sidebar-overview-link {{ $overviewActive ? 'active' : '' }}" href="{{ route($overviewRoute) }}" data-guide-target="nav-overview" title="{{ $overviewLabel }}">
                @include('partials.icon', ['name' => 'overview'])
                <span class="nav-label">{{ $overviewLabel }}</span>
            </a>
        </div>

        <nav class="sidebar-nav" id="sidebar-nav">
            @foreach($navGroups as $group)
                @php
                    $groupHasActive = collect($group['items'])->contains(fn (array $item): bool => (bool) ($item['active'] ?? false));
                @endphp
                <div class="nav-group" data-nav-group="{{ $group['key'] }}" data-has-active="{{ $groupHasActive ? 'true' : 'false' }}">
                    <button type="button" class="nav-group-toggle" data-nav-group-toggle="{{ $group['key'] }}" aria-expanded="true" aria-controls="nav-group-{{ $group['key'] }}">
                        <span class="nav-group-icon">@include('partials.icon', ['name' => $group['icon']])</span>
                        <span class="nav-group-label">{{ $group['label'] }}</span>
                        <span class="nav-group-chevron">@include('partials.icon', ['name' => 'chevron-down'])</span>
                    </button>
                    <div class="nav-group-divider" aria-hidden="true"></div>
                    <div class="nav-group-items" id="nav-group-{{ $group['key'] }}">
                        @foreach($group['items'] as $item)
                            @if(($item['type'] ?? 'link') === 'guide')
                                <button type="button" class="sidebar-nav-item sidebar-nav-action" data-guide-trigger data-guide-target="{{ $item['guide'] }}" title="{{ $item['label'] }}">
                                    @include('partials.icon', ['name' => $item['icon']])
                                    <span class="nav-label">{{ $item['label'] }}</span>
                                </button>
                            @else
                                <a class="sidebar-nav-item {{ ($item['active'] ?? false) ? 'active' : '' }}" href="{{ route($item['route']) }}" data-guide-target="{{ $item['guide'] }}" title="{{ $item['label'] }}">
                                    @include('partials.icon', ['name' => $item['icon']])
                                    <span class="nav-label">{{ $item['label'] }}</span>
                                    @if(($item['count'] ?? 0) > 0)
                                        <span class="nav-count"><span aria-hidden="true">{{ $item['count'] }}</span><span class="visually-hidden">{{ $item['count'] }} unread notifications</span></span>
                                    @endif
                                </a>
                            @endif
                        @endforeach
                    </div>
                </div>
            @endforeach
        </nav>

        <div class="sidebar-footer">
            <form method="POST" action="{{ route('logout') }}" class="sidebar-logout" id="sidebar-logout-form" data-signout-form>
                @csrf
                <button type="submit" data-signout-trigger title="Sign out">
                    @include('partials.icon', ['name' => 'logout'])
                    <span class="sidebar-logout-label">Sign out</span>
                </button>
            </form>
            <button type="button" class="sidebar-collapse-btn" data-sidebar-collapse aria-label="Collapse sidebar" aria-expanded="true" title="Collapse sidebar">
                <span data-collapse-icon-close>@include('partials.icon', ['name' => 'panel-left-close'])</span>
                <span data-collapse-icon-open hidden>@include('partials.icon', ['name' => 'panel-left-open'])</span>
            </button>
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

                @php
                    $inboxRouteName = $notificationInboxRoute ?? \App\Models\SystemNotification::inboxRoute($u);
                    $recentItems = $recentNotifications ?? collect();
                    $notificationsActive = request()->routeIs('*.notifications.*');
                @endphp
                <div class="topbar-notif" data-notif-widget data-summary-url="{{ route('notifications.summary') }}">
                    <button
                        type="button"
                        class="topbar-notif-btn {{ $notificationsActive ? 'is-active' : '' }}"
                        data-notif-toggle
                        data-guide-target="topbar-notifications"
                        aria-expanded="false"
                        aria-haspopup="dialog"
                        aria-controls="topbar-notif-popover"
                        aria-label="Notifications{{ $unreadCount > 0 ? ' ('.$unreadCount.' unread)' : '' }}"
                        title="Notifications"
                    >
                        @include('partials.icon', ['name' => 'bell'])
                        <span class="topbar-notif-badge" data-notif-badge @if($unreadCount === 0) hidden @endif>{{ $unreadCount > 99 ? '99+' : $unreadCount }}</span>
                    </button>

                    <div class="topbar-notif-popover" id="topbar-notif-popover" role="dialog" aria-label="Notifications" hidden>
                        <div class="topbar-notif-head">
                            <div class="topbar-notif-title">
                                <strong>Notifications</strong>
                                <span class="topbar-notif-pill" data-notif-pill @if($unreadCount === 0) hidden @endif>{{ $unreadCount }} unread</span>
                            </div>
                            <form method="POST" action="{{ route('notifications.read-all') }}" class="topbar-notif-readall-form" data-notif-read-all @if($unreadCount === 0) hidden @endif>
                                @csrf
                                <button type="submit" class="topbar-notif-readall">Mark all read</button>
                            </form>
                        </div>

                        <div class="topbar-notif-list" data-notif-list>
                            @forelse($recentItems as $notice)
                                <form method="POST" action="{{ route('notifications.read', $notice) }}" class="topbar-notif-form">
                                    @csrf
                                    <button type="submit" class="topbar-notif-item {{ $notice->is_read ? '' : 'is-unread' }}">
                                        <span class="topbar-notif-dot" aria-hidden="true"></span>
                                        <span class="topbar-notif-copy">
                                            <span class="topbar-notif-item-title">{{ $notice->title }}</span>
                                            <span class="topbar-notif-item-msg">{{ $notice->message }}</span>
                                            @if($notice->delivered_at)
                                                <span class="topbar-notif-item-time">{{ \App\Support\SchoolTime::display($notice->delivered_at, 'M j · g:i A') }} PHT</span>
                                            @endif
                                        </span>
                                    </button>
                                </form>
                            @empty
                                <div class="topbar-notif-empty">
                                    <strong>All caught up</strong>
                                    <span>New consultation, referral, and account alerts will appear here.</span>
                                </div>
                            @endforelse
                        </div>

                        <div class="topbar-notif-foot">
                            <a class="topbar-notif-all" href="{{ route($inboxRouteName) }}">
                                <span>View all notifications</span>
                                @include('partials.icon', ['name' => 'arrow-right'])
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        @if(session('success'))<div class="alert alert-success app-alert" role="status">{{ session('success') }}</div>@endif
        @if($errors->any())<div class="alert alert-danger app-alert" role="alert"><strong>Please check:</strong><ul class="mb-0 mt-1">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
        @yield('content')
    </main>
</div>

<div class="guide-overlay" id="workspace-guide-overlay" hidden>
    <div class="guide-spotlight" id="workspace-guide-spotlight" aria-hidden="true"></div>
    <div class="guide-popover" id="workspace-guide-popover" role="dialog" aria-modal="true" aria-labelledby="guide-step-title" aria-describedby="guide-step-body" tabindex="-1">
        <div class="guide-popover-head">
            <div class="guide-popover-meta">
                <span class="guide-step-counter code-mono" id="guide-step-counter">STEP 1 OF 6</span>
                <span class="guide-role-pill" id="guide-role-pill">{{ $u->roleLabel() }}</span>
            </div>
            <button type="button" class="guide-close-btn" data-guide-close aria-label="Close workspace guide">×</button>
        </div>
        <h2 class="guide-step-title" id="guide-step-title"></h2>
        <p class="guide-step-body" id="guide-step-body"></p>
        <div class="guide-popover-link-row" id="guide-link-row" hidden>
            <a class="guide-step-link" id="guide-step-link" href="#">
                <span id="guide-step-link-label">Open page</span>
                @include('partials.icon', ['name' => 'arrow-right'])
            </a>
        </div>
        <div class="guide-popover-foot">
            <div class="guide-dots" id="guide-step-dots" aria-hidden="true"></div>
            <div class="guide-popover-actions">
                <button type="button" class="btn btn-sm btn-outline-charcoal" data-guide-prev>Back</button>
                <button type="button" class="btn btn-sm btn-charcoal" data-guide-next>Next</button>
            </div>
        </div>
    </div>
</div>

<div class="signout-modal-backdrop" id="signout-confirm-modal" hidden>
    <div class="signout-modal-card" role="dialog" aria-modal="true" aria-labelledby="signout-modal-title" aria-describedby="signout-modal-desc" tabindex="-1">
        <div class="signout-modal-head">
            <img src="{{ asset('images/consulta-logo.jpg') }}" class="signout-modal-logo" alt="">
            <span class="signout-modal-badge" aria-hidden="true">@include('partials.icon', ['name' => 'logout'])</span>
        </div>
        <h2 class="signout-modal-title" id="signout-modal-title">Sign out of CONSULTA.AI?</h2>
        <p class="signout-modal-desc" id="signout-modal-desc">
            You are currently signed in as <strong>{{ $u->display_name ?? $u->name }}</strong> ({{ $u->roleLabel() }}). Signing out ends your active session and returns you to the home page.
        </p>
        <div class="signout-modal-actions">
            <button type="button" class="btn btn-outline-charcoal" data-signout-cancel>Stay signed in</button>
            <button type="button" class="btn btn-signout-confirm" data-signout-confirm>
                @include('partials.icon', ['name' => 'logout'])
                <span>Sign out</span>
            </button>
        </div>
    </div>
</div>

<script src="{{ asset('js/workspace-guide.js') }}" defer></script>
@stack('scripts')
</body>
</html>
