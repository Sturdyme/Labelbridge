<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class MessageNotificationController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        abort_unless(in_array($user->role, ['artist', 'label'], true), 403);

        $notifications = $user->notifications()
            ->latest()
            ->limit(30)
            ->get()
            ->map(fn ($notification) => [
                'id' => (string) $notification->id,
                'data' => [
                    'type' => $notification->data['type'] ?? 'notification',
                    'conversation_id' => $notification->data['conversation_id'] ?? null,
                    'message_id' => $notification->data['message_id'] ?? null,
                    'sender_name' => $notification->data['sender_name'] ?? 'New message',
                    'preview' => $notification->data['preview'] ?? '',
                ],
                'read_at' => $notification->read_at?->toISOString(),
                'created_at' => $notification->created_at?->toISOString(),
            ])
            ->values();

        return response()->json([
            'unread_count' => $user->unreadNotifications()->count(),
            'notifications' => $notifications,
        ]);
    }

    public function markRead(Request $request, string $notificationId)
    {
        $user = $request->user();

        abort_unless(in_array($user->role, ['artist', 'label'], true), 403);

        $notification = $user->notifications()
            ->whereKey($notificationId)
            ->firstOrFail();

        if (! $notification->read_at) {
            $notification->markAsRead();
        }

        return response()->noContent();
    }
}
