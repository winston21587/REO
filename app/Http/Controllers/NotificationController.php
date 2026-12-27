<?php

namespace App\Http\Controllers;

use App\Models\UserNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        $userId = (int) Auth::id();
        $unreadCount = UserNotification::where('user_id', $userId)->unread()->count();

        if ($request->expectsJson()) {
            $items = UserNotification::where('user_id', $userId)
                ->with('protocol:id,protocol_code,reoc_code,study_title')
                ->latest('created_at')
                ->limit(25)
                ->get()
                ->map(static fn (UserNotification $n): array => [
                    'id' => $n->id,
                    'protocol_id' => $n->protocol_id,
                    'protocol_code' => $n->protocol?->display_code,
                    'title' => $n->title,
                    'message' => $n->message,
                    'type' => $n->type,
                    'action_url' => $n->action_url,
                    'is_read' => (bool) $n->is_read,
                    'read_at' => $n->read_at?->toIso8601String(),
                    'created_at' => $n->created_at?->toIso8601String(),
                ])
                ->values()
                ->all();

            return response()->json([
                'unread_count' => $unreadCount,
                'items' => $items,
            ], 200, [
                'Cache-Control' => 'no-store, private',
            ]);
        }

        $filter = (string) $request->query('filter', 'all');
        $query = UserNotification::where('user_id', $userId)
            ->with('protocol:id,protocol_code,reoc_code,study_title')
            ->latest('created_at');

        if ($filter === 'unread') {
            $query->unread();
        }

        $notifications = $query->paginate(20)->withQueryString();

        return view('notifications.index', [
            'notifications' => $notifications,
            'unreadCount' => $unreadCount,
            'filter' => $filter,
        ]);
    }

    public function markRead(Request $request, UserNotification $notification): JsonResponse|RedirectResponse
    {
        abort_unless((int) $notification->user_id === (int) Auth::id(), 403, 'Unauthorized notification access.');

        $notification->markAsRead();

        if ($request->expectsJson()) {
            $unreadCount = UserNotification::where('user_id', Auth::id())->unread()->count();

            return response()->json([
                'ok' => true,
                'id' => $notification->id,
                'is_read' => true,
                'unread_count' => $unreadCount,
            ]);
        }

        if ($request->boolean('redirect') && filled($notification->action_url)) {
            $target = (string) $notification->action_url;
            if (str_starts_with($target, '/')) {
                return redirect($target);
            }
        }

        return redirect()->back()->with('success', 'Notification marked as read.');
    }

    public function markAllRead(Request $request): JsonResponse|RedirectResponse
    {
        UserNotification::where('user_id', Auth::id())
            ->unread()
            ->update([
                'is_read' => true,
                'read_at' => now(),
            ]);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'unread_count' => 0,
            ]);
        }

        return redirect()->back()->with('success', 'All notifications marked as read.');
    }
}
