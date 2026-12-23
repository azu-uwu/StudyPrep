<?php

namespace App\Console\Commands;

use App\Models\Goal;
use App\Models\User;
use App\Services\StudyNotificationService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class SendStudyReminders extends Command
{
    protected $signature = 'studyprep:send-reminders
                            {--user= : ID người dùng cần kiểm tra}
                            {--now : Bỏ qua giờ gửi để kiểm thử}';

    protected $description =
        'Gửi thông báo nhắc học và nhắc lịch thi TOEIC';

    private const TIMEZONE = 'Asia/Ho_Chi_Minh';

    // Các mốc thời gian nhắc lịch thi
    private const EXAM_REMINDERS = [
        30 => 'exam_reminder_30_days',
        7  => 'exam_reminder_7_days',
        3  => 'exam_reminder_3_days',
        1  => 'exam_reminder_1_day',
    ];

    // Các khung giờ nhắc học được hỗ trợ
    private const REMINDER_TIMES = [
        '07:00',
        '19:00',
        '20:00',
        '21:00',
    ];

    public function handle(
        StudyNotificationService $service
    ): int {

        // 1. Lấy thời gian hiện tại theo giờ Việt Nam
        $now = CarbonImmutable::now(self::TIMEZONE);

        $currentTime = $now->format('H:i');

        $forceNow = (bool) $this->option('now');

        $userId = $this->option('user');

        // Chỉ cho phép kiểm thử ngay với một tài khoản
        if ($forceNow && !$userId) {
            $this->error(
                'Khi dùng --now, cần chỉ định --user.'
            );

            return self::FAILURE;
        }

        if (
            $userId !== null
            && (
                !ctype_digit((string) $userId)
                || (int) $userId <= 0
            )
        ) {
            $this->error('ID người dùng không hợp lệ.');

            return self::FAILURE;
        }

        // 2. Kiểm tra xem có đến giờ gửi không
        $checkDaily = $forceNow || in_array(
            $currentTime,
            self::REMINDER_TIMES,
            true
        );

        // Nhắc lịch thi lúc 07:00 sáng
        $checkExam = $forceNow
            || $currentTime === '07:00';

        if (!$checkDaily && !$checkExam) {
            return self::SUCCESS;
        }

        $sent = 0;
        $errors = 0;

        // 3. Lấy danh sách học viên đang hoạt động
        $query = User::query()
            ->active()
            ->whereIn('role', [
                'student',
                'learner',
                'user',
            ]);

        // Kiểm thử một tài khoản cụ thể
        if ($userId !== null) {
            $query->where(
                'user_id',
                (int) $userId
            );
        }

        // Chia nhỏ danh sách để tránh tải toàn bộ
        // người dùng vào bộ nhớ.
        $query->chunkById(
            100,
            function ($users) use (
                $service,
                $now,
                $currentTime,
                $forceNow,
                $checkDaily,
                $checkExam,
                &$sent,
                &$errors
            ) {
                foreach ($users as $user) {
                    try {

                        // 4. Lấy cài đặt riêng của học viên
                        $preferences = $service
                            ->getPreferences($user->user_id);

                        // Kiểm tra công tắc tổng
                        if (
                            !$preferences['notifications_enabled']
                            || !$preferences['system_notifications']
                        ) {
                            continue;
                        }

                        // 5. Nhắc học hằng ngày
                        if ($checkDaily) {
                            $sent += $this->sendDailyReminder(
                                $service,
                                $user,
                                $preferences,
                                $now,
                                $currentTime,
                                $forceNow
                            );
                        }

                        // 6. Nhắc lịch thi LR và SW
                        if ($checkExam) {
                            $sent += $this->sendExamReminders(
                                $service,
                                $user,
                                $preferences,
                                $now
                            );
                        }

                    } catch (\Throwable $e) {

                        $errors++;

                        report($e);

                        $this->error(
                            'Lỗi xử lý tài khoản '
                            . $user->user_id
                        );
                    }
                }
            },
            'user_id'
        );

        $this->info(
            "Hoàn tất. Đã tạo {$sent} thông báo mới."
        );

        return $errors > 0
            ? self::FAILURE
            : self::SUCCESS;
    }

    // ===========================================
    // NHẮC HỌC HẰNG NGÀY
    // ===========================================

    private function sendDailyReminder(
        StudyNotificationService $service,
        User $user,
        array $preferences,
        CarbonImmutable $now,
        string $currentTime,
        bool $forceNow
    ): int {

        // Người dùng đã tắt nhắc học
        if (!$preferences['browser_study_notifications']) {
            return 0;
        }

        $reminderTime =
            $preferences['daily_reminder_time']
            ?? '20:00';

        // Chưa đến giờ đã thiết lập
        if (!$forceNow && $currentTime !== $reminderTime) {
            return 0;
        }

        $date = $now->toDateString();

        return $this->sendOnce(
            service: $service,
            userId: $user->user_id,
            category: 'study',
            eventKey: 'daily_study_reminder',
            title: 'Đến giờ học TOEIC rồi!',
            message: 'Xin chào ' . $user->full_name
                . '! Hãy dành thời gian luyện tập TOEIC '
                . 'và duy trì thói quen học tập hôm nay nhé!',
            actionUrl: route('luyen-tap', [], false),
            dedupeKey: 'daily:' . $date,
            preferenceKey: 'browser_study_notifications'
        );
    }

    // ===========================================
    // NHẮC LỊCH THI TOEIC
    // ===========================================

    private function sendExamReminders(
        StudyNotificationService $service,
        User $user,
        array $preferences,
        CarbonImmutable $now
    ): int {

        // Lấy mục tiêu mới nhất của người dùng
        $goal = Goal::where(
            'user_id',
            $user->user_id
        )
            ->orderByDesc('goal_id')
            ->first();

        if (!$goal) {
            return 0;
        }

        $sent = 0;

        // Nhắc lịch thi Listening & Reading
        if ($goal->target_date_lr) {

            $sent += $this->sendExamReminder(
                service: $service,
                user: $user,
                preferences: $preferences,
                examDate: $goal->target_date_lr
                    ->format('Y-m-d'),
                examType: 'LR',
                examName: 'Listening & Reading',
                now: $now
            );
        }

        // Nhắc lịch thi Speaking & Writing
        if ($goal->target_date_sw) {

            $sent += $this->sendExamReminder(
                service: $service,
                user: $user,
                preferences: $preferences,
                examDate: $goal->target_date_sw
                    ->format('Y-m-d'),
                examType: 'SW',
                examName: 'Speaking & Writing',
                now: $now
            );
        }

        return $sent;
    }

    private function sendExamReminder(
        StudyNotificationService $service,
        User $user,
        array $preferences,
        string $examDate,
        string $examType,
        string $examName,
        CarbonImmutable $now
    ): int {

        $targetDate = CarbonImmutable::parse(
            $examDate,
            self::TIMEZONE
        )->startOfDay();

        $today = $now->startOfDay();

        // Tính số ngày còn lại
        $days = (int) $today->diffInDays(
            $targetDate,
            false
        );

        // Không gửi nếu ngày thi đã qua
        // hoặc chưa đến một trong các mốc nhắc.
        if (!isset(self::EXAM_REMINDERS[$days])) {
            return 0;
        }

        $preferenceKey =
            self::EXAM_REMINDERS[$days];

        // Kiểm tra người dùng đã bật mốc nhắc này chưa
        if (!$preferences[$preferenceKey]) {
            return 0;
        }

        $message = match ($days) {
            30 => 'Hãy lập kế hoạch và tăng tốc ôn luyện.',
            7  => 'Hãy rà soát kiến thức trước kỳ thi.',
            3  => 'Hãy tập trung ôn lại những phần còn yếu.',
            1  => 'Hãy chuẩn bị đầy đủ cho kỳ thi ngày mai.',
        };

        return $this->sendOnce(
            service: $service,
            userId: $user->user_id,
            category: 'exam',
            eventKey: 'exam_reminder_' . strtolower($examType),
            title: "Còn {$days} ngày đến kỳ thi TOEIC {$examType}",
            message: "Kỳ thi {$examName} của bạn dự kiến vào ngày "
                . $targetDate->format('d/m/Y')
                . '. ' . $message,
            actionUrl: route('muc-tieu-trang-chu', [], false),
            dedupeKey: $examType . ':' . $examDate . ':' . $days,
            preferenceKey: $preferenceKey
        );
    }

    // ===========================================
    // CHỐNG GỬI THÔNG BÁO TRÙNG LẶP
    // ===========================================

    private function sendOnce(
        StudyNotificationService $service,
        int $userId,
        string $category,
        string $eventKey,
        string $title,
        string $message,
        string $actionUrl,
        string $dedupeKey,
        string $preferenceKey
    ): int {

        $cacheKey = 'studyprep:reminder:'
            . hash(
                'sha256',
                $userId . ':' . $eventKey . ':' . $dedupeKey
            );

        $cache = Cache::store('file');

        // Tránh tạo lại ngay cả khi thông báo
        // vừa bị người dùng xóa.
        if ($cache->has($cacheKey)) {
            return 0;
        }

        $notification = $service->send(
            userId: $userId,
            category: $category,
            eventKey: $eventKey,
            title: $title,
            message: $message,
            actionUrl: $actionUrl,
            dedupeKey: $dedupeKey,
            preferenceKey: $preferenceKey
        );

        if (!$notification) {
            return 0;
        }

        // Lưu dấu đã gửi trong 2 ngày
        $cache->put(
            $cacheKey,
            true,
            now()->addDays(2)
        );

        return $notification->wasRecentlyCreated ? 1 : 0;
    }
}
