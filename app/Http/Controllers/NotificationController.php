<?php

namespace App\Http\Controllers;

use App\Models\SystemNotification;
use App\Support\SchoolTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $query = SystemNotification::visibleTo($request->user());
        $unreadCount = (clone $query)->where('is_read', false)->count();
        if ($request->boolean('unread')) {
            $query->where('is_read', false);
        }

        return view('notifications.index', [
            'notifications' => $query->latest('delivered_at')->orderByDesc('id')->paginate(20)->withQueryString(),
            'unreadCount' => $unreadCount,
            'inboxRoute' => SystemNotification::inboxRoute($request->user()),
        ]);
    }

    public function summary(Request $request): JsonResponse
    {
        $user = $request->user();
        $visible = SystemNotification::visibleTo($user);
        $unreadCount = (clone $visible)->where('is_read', false)->count();
        $items = (clone $visible)->latest('delivered_at')->orderByDesc('id')->limit(8)->get()
            ->map(function (SystemNotification $item): array {
                return [
                    'id' => $item->id,
                    'title' => $item->title,
                    'message' => $item->message,
                    'is_read' => (bool) $item->is_read,
                    'delivered_display' => $item->delivered_at ? SchoolTime::display($item->delivered_at, 'M j · g:i A') : '',
                    'read_url' => route('notifications.read', $item),
                    'has_action' => $item->actionPath() !== null,
                ];
            })
            ->values();

        return response()
            ->json([
                'unread_count' => $unreadCount,
                'inbox_url' => route(SystemNotification::inboxRoute($user)),
                'items' => $items,
            ])
            ->header('Cache-Control', 'no-store');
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

        return back()->with('success', 'All notifications marked as read.');
    }
}
