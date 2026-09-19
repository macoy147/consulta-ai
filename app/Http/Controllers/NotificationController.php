<?php

namespace App\Http\Controllers;

use App\Models\SystemNotification;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $query = SystemNotification::visibleTo($request->user());
        $unreadCount = (clone $query)->where('is_read', false)->count();
        if ($request->boolean('unread')) $query->where('is_read', false);
        return view('notifications.index', [
            'notifications' => $query->latest('delivered_at')->orderByDesc('id')->paginate(20)->withQueryString(),
            'unreadCount' => $unreadCount, 'inboxRoute' => SystemNotification::inboxRoute($request->user()),
        ]);
    }

    public function read(Request $request, SystemNotification $notification)
    {
        $query = SystemNotification::visibleTo($request->user())->whereKey($notification->id);
        abort_unless((clone $query)->exists(), 403);
        $query->where('is_read', false)->update(['is_read' => true, 'read_at' => now()]);
        return redirect()->to($notification->actionPath() ?? route(SystemNotification::inboxRoute($request->user())));
    }

    public function readAll(Request $request)
    {
        SystemNotification::visibleTo($request->user())->where('is_read', false)
            ->update(['is_read' => true, 'read_at' => now()]);
        return redirect()->route(SystemNotification::inboxRoute($request->user()))->with('success', 'All notifications marked as read.');
    }
}
