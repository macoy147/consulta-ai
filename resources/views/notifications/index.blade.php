@extends('layouts.dashboard')
@section('title', 'Notifications - CONSULTA.AI')

@section('content')
<div class="page-heading"><div><h1>Notifications</h1><p>Appointment updates, referrals, escalations, action plans, reminders, and system notices.</p></div><div class="page-actions"><form method="POST" action="{{ route('notifications.read-all') }}">@csrf<button class="btn btn-outline-charcoal">Mark all as read</button></form></div></div>

<div class="app-card">
    <div class="action-row mb-3"><a class="btn btn-sm {{ request('unread') ? 'btn-outline-charcoal' : 'btn-charcoal' }}" href="{{ route('notifications.index') }}">All</a><a class="btn btn-sm {{ request('unread') ? 'btn-charcoal' : 'btn-outline-charcoal' }}" href="{{ route('notifications.index', ['unread' => 1]) }}">Unread only</a></div>
    @forelse($notifications as $notification)
        <form method="POST" action="{{ route('notifications.read', $notification) }}" class="border-bottom py-3">@csrf
            <button type="submit" class="w-100 border-0 bg-transparent text-start p-0">
                <div class="d-flex justify-content-between gap-3"><div><strong>{{ $notification->title }}</strong>@if(!$notification->is_read)<span class="type-badge ms-2">New</span>@endif<p class="mb-0 mt-1 text-muted small">{{ $notification->message }}</p></div><div class="text-end"><span class="status-badge status-{{ $notification->priority === 'urgent' ? 'cancelled' : 'pending' }}">{{ $notification->notification_type }}</span><div class="text-muted small mt-1">{{ $notification->created_at->diffForHumans() }}</div></div></div>
            </button>
        </form>
    @empty
        <div class="empty-state"><strong>No notifications</strong>New workflow updates will appear here.</div>
    @endforelse
    {{ $notifications->links() }}
</div>
@endsection
