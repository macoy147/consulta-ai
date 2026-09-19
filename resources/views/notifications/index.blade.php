@extends('layouts.dashboard')
@section('title', 'Notifications - CONSULTA.AI')

@section('content')
<div class="page-heading">
    <div><h1>Notifications</h1><span class="small text-muted">Philippine time (UTC+8)</span></div>
    @if($unreadCount > 0)
        <div class="page-actions">
            <form method="POST" action="{{ route('notifications.read-all') }}">
                @csrf
                <button class="btn btn-outline-charcoal" type="submit">Mark all as read</button>
            </form>
        </div>
    @endif
</div>

<div class="app-card notification-inbox">
    <nav class="action-row mb-3" aria-label="Notification filters">
        <a class="btn btn-sm {{ request()->boolean('unread') ? 'btn-outline-charcoal' : 'btn-charcoal' }}" href="{{ route($inboxRoute) }}" @if(!request()->boolean('unread')) aria-current="page" @endif>All</a>
        <a class="btn btn-sm {{ request()->boolean('unread') ? 'btn-charcoal' : 'btn-outline-charcoal' }}" href="{{ route($inboxRoute, ['unread' => 1]) }}" @if(request()->boolean('unread')) aria-current="page" @endif>Unread <span aria-hidden="true">({{ $unreadCount }})</span><span class="visually-hidden">: {{ $unreadCount }} notifications</span></a>
    </nav>

    <div class="notification-list">
        @forelse($notifications as $notification)
            @php($actionPath = $notification->actionPath())
            <article class="notification-item {{ $notification->is_read ? '' : 'notification-unread' }}" aria-labelledby="notification-title-{{ $notification->id }}">
                <div class="notification-item-body">
                    <div class="notification-item-heading">
                        <h2 id="notification-title-{{ $notification->id }}">{{ $notification->title }}</h2>
                        @if(!$notification->is_read)<span class="status-badge status-pending">Unread</span>@endif
                    </div>
                    <p class="notification-message">{{ $notification->message }}</p>
                    <dl class="notification-timestamps">
                        <div><dt>Delivered</dt><dd>@if($notification->delivered_at)<time datetime="{{ $notification->delivered_at->toIso8601String() }}">{{ \App\Support\SchoolTime::display($notification->delivered_at, 'M j, Y · g:i:s A') }}</time>@else Not delivered @endif</dd></div>
                        @if($notification->read_at)
                            <div><dt>Read</dt><dd><time datetime="{{ $notification->read_at->toIso8601String() }}">{{ \App\Support\SchoolTime::display($notification->read_at, 'M j, Y · g:i:s A') }}</time></dd></div>
                        @endif
                    </dl>
                </div>
                @if($actionPath || !$notification->is_read)
                    <form method="POST" action="{{ route('notifications.read', $notification) }}" class="notification-item-action">
                        @csrf
                        <button class="btn btn-outline-charcoal btn-sm" type="submit" aria-label="{{ $actionPath ? 'Open: ' : 'Mark as read: ' }}{{ $notification->title }}">{{ $actionPath ? 'Open' : 'Mark as read' }}</button>
                    </form>
                @endif
            </article>
        @empty
            <div class="empty-state"><strong>{{ request()->boolean('unread') ? 'No unread notifications' : 'No notifications' }}</strong></div>
        @endforelse
    </div>

    {{ $notifications->links() }}
</div>
@endsection
