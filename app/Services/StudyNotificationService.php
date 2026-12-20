<?php

namespace App\Services;

use App\Models\StudyNotification;
use App\Models\StudySetting;
use App\Models\User;

class StudyNotificationService
{
    // Cài đặt mặc định
    private const DEFAULTS = [
        'notifications_enabled' => true,
        'system_notifications' => true,
        'exam_reminder_30_days' => true,
        'exam_reminder_7_days' => true,
        'exam_reminder_3_days' => true,
        'exam_reminder_1_day' => true,
        'practice_reminders' => true,
        'exam_result_notifications' => true,
        'goal_progress_notifications' => true,
        'browser_study_notifications' => true,
        'weekly_progress_email' => true,
        'daily_reminder_time' => '20:00',
    ];

    // Lấy cài đặt thông báo của người dùng
    public function getPreferences(int $userId): array
    {
        $setting = StudySetting::where(
            'user_id',
            $userId
        )->first();

        return array_replace(
            self::DEFAULTS,
            $setting?->preferences ?? []
        );
    }

    // Kiểm tra người dùng có cho phép nhận thông báo
    public function canSend(
        int $userId,
        ?string $preferenceKey = null
    ): bool {
        $preferences = $this->getPreferences($userId);

        if (! $preferences['notifications_enabled']) {
            return false;
        }

        if ($preferenceKey !== null) {
            return (bool) ($preferences[$preferenceKey] ?? false);
        }

        return true;
    }

    // Tạo thông báo
    public function send(
        int $userId,
        string $category,
        string $eventKey,
        string $title,
        string $message,
        ?string $actionUrl = null,
        ?string $dedupeKey = null,
        ?string $preferenceKey = null
    ): ?StudyNotification {

        // Kiểm tra người dùng tồn tại
        if (! User::where('user_id', $userId)->exists()) {
            return null;
        }

        // Kiểm tra cài đặt
        if (! $this->canSend($userId, $preferenceKey)) {
            return null;
        }

        // Chỉ chấp nhận đường dẫn nội bộ
        if (
            $actionUrl !== null
            && (
                ! str_starts_with($actionUrl, '/')
                || str_starts_with($actionUrl, '//')
                || str_contains($actionUrl, '\\')
                || preg_match('/[\x00-\x20\x7f]/', $actionUrl)
            )
        ) {
            throw new \InvalidArgumentException(
                'Đường dẫn thông báo không hợp lệ.'
            );
        }

        $data = [
            'user_id' => $userId,
            'category' => $category,
            'event_key' => $eventKey,
            'title' => $title,
            'message' => $message,
            'action_url' => $actionUrl,
            'read_at' => null,
        ];

        // Chống tạo thông báo trùng lặp
        if ($dedupeKey !== null) {
            $uniqueKey = hash(
                'sha256',
                $userId . ':' . $eventKey . ':' . $dedupeKey
            );

            return StudyNotification::firstOrCreate(
                ['dedupe_key' => $uniqueKey],
                $data
            );
        }

        // Kiểm tra cài đặt
        if (! $this->canSend($userId, $preferenceKey)) {
            return null;
        }

        // Kiểm tra người dùng có bật thông báo website không
        $preferences = $this->getPreferences($userId);

        if (! $preferences['system_notifications']) {
            return null;
        }

        return StudyNotification::create($data);
    }
}
