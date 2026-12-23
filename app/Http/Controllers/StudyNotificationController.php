<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class StudyNotificationController extends Controller
{
    // Lấy danh sách thông báo
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'filter' => ['nullable', 'in:all,unread,read'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $user = $request->user();

        $filter = $input['filter'] ?? 'all';
        $limit = $input['limit'] ?? 10;

        $query = $user->studyNotifications();

        if ($filter === 'unread') {
            $query->unread();
        }

        if ($filter === 'read') {
            $query->read();
        }

        $notifications = $query
            ->orderByDesc('created_at')
            ->orderByDesc('notification_id')
            ->paginate($limit)
            ->withQueryString();

        return response()->json([
            'success' => true,
            'notifications' => $notifications,
            'unread_count' => $user
                ->studyNotifications()
                ->unread()
                ->count(),
        ]);
    }

    // Đếm thông báo chưa đọc
    public function unreadCount(
        Request $request
    ): JsonResponse {
        $count = $request->user()
            ->studyNotifications()
            ->unread()
            ->count();

        return response()->json([
            'success' => true,
            'unread_count' => $count,
        ]);
    }

    // Đánh dấu một thông báo đã đọc
    public function markAsRead(
        Request $request,
        int $id
    ): JsonResponse {
        $user = $request->user();

        $notification = $user
            ->studyNotifications()
            ->findOrFail($id);

        if ($notification->read_at === null) {
            $notification->update([
                'read_at' => now(),
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Đã đánh dấu thông báo là đã đọc.',
            'notification' => $notification,
            'unread_count' => $user
                ->studyNotifications()
                ->unread()
                ->count(),
        ]);
    }

    // Đánh dấu một thông báo chưa đọc
    public function markAsUnread(
        Request $request,
        int $id
    ): JsonResponse {
        $user = $request->user();

        $notification = $user
            ->studyNotifications()
            ->findOrFail($id);

        $notification->update([
            'read_at' => null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Đã đánh dấu thông báo là chưa đọc.',
            'unread_count' => $user
                ->studyNotifications()
                ->unread()
                ->count(),
        ]);
    }

    // Đánh dấu tất cả đã đọc
    public function markAllAsRead(
        Request $request
    ): JsonResponse {
        $request->user()
            ->studyNotifications()
            ->unread()
            ->update([
                'read_at' => now(),
            ]);

        return response()->json([
            'success' => true,
            'message' => 'Đã đọc tất cả thông báo.',
            'unread_count' => $request->user()
                ->studyNotifications()
                ->unread()
                ->count(),
        ]);
    }

    // Xóa một thông báo
    public function destroy(
        Request $request,
        int $id
    ): JsonResponse {
        $user = $request->user();

        $notification = $user
            ->studyNotifications()
            ->findOrFail($id);

        $notification->delete();

        return response()->json([
            'success' => true,
            'message' => 'Đã xóa thông báo.',
            'unread_count' => $user
                ->studyNotifications()
                ->unread()
                ->count(),
        ]);
    }

    // Xóa tất cả thông báo đã đọc
    public function destroyRead(
        Request $request
    ): JsonResponse {
        $deleted = $request->user()
            ->studyNotifications()
            ->read()
            ->delete();

        return response()->json([
            'success' => true,
            'message' => 'Đã xóa các thông báo đã đọc.',
            'deleted_count' => $deleted,
        ]);
    }
}
