<?php

namespace App\Console\Commands;

use App\Mail\WeeklyProgressMail;
use App\Models\User;
use App\Services\StudyNotificationService;
use App\Services\WeeklyProgressService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class SendWeeklyProgress extends Command
{
    protected $signature = 'studyprep:weekly-progress
                        {--user= : ID người dùng cần gửi}
                        {--dry-run : Chỉ kiểm tra không gửi email}
                        {--current-week : Kiểm thử báo cáo tuần hiện tại}';

    protected $description =
        'Gửi email tổng kết học tập hằng tuần';

    private const TIMEZONE = 'Asia/Ho_Chi_Minh';

    public function handle(
        WeeklyProgressService $progressService,
        StudyNotificationService $notificationService
    ): int {

        // 1. Xác định tuần trước
        $now = CarbonImmutable::now(self::TIMEZONE);

        $userId = $this->option('user');
        $dryRun = (bool) $this->option('dry-run');
        $currentWeek = (bool) $this->option('current-week');

        // Chỉ cho phép kiểm thử tuần hiện tại
        // trên một tài khoản cụ thể
        if ($currentWeek && $userId === null) {
            $this->error(
                'Vui lòng chỉ định --user khi kiểm thử tuần hiện tại.'
            );

            return self::FAILURE;
        }

        $startOfCurrentWeek = $now->startOfWeek(
            CarbonInterface::MONDAY
        );

        if ($currentWeek) {

            // Thống kê từ thứ Hai đến thời điểm hiện tại
            $start = $startOfCurrentWeek;
            $end = $now;

        } else {

            // Báo cáo chính thức của tuần trước
            $end = $startOfCurrentWeek;
            $start = $end->subWeek();
        }

        // Tách lịch sử gửi thử khỏi báo cáo chính thức
        $weekKey = ($currentWeek ? 'test:' : '')
            . $start->toDateString();

        // Kiểm tra ID nếu chạy cho một tài khoản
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

        // Kiểm tra mailer
        if (
            !$dryRun
            && in_array(
                config('mail.default'),
                ['log', 'array'],
                true
            )
        ) {
            $this->error(
                'Mail hiện chỉ chạy ở chế độ giả lập. '
                . 'Hãy kiểm tra cấu hình SMTP.'
            );

            return self::FAILURE;
        }

        if ($currentWeek) {
            $this->warn('CHẾ ĐỘ KIỂM THỬ TUẦN HIỆN TẠI');
        }

        $this->info(
            'Tổng kết từ '
            . $start->format('d/m/Y')
            . ' đến '
            . $end->subSecond()->format('d/m/Y')
        );

        $sent = 0;
        $skipped = 0;
        $failed = 0;
        $eligible = 0;
        $matched = 0;

        // 2. Lấy học viên đang hoạt động
        $query = User::query()
            ->active()
            ->whereIn('role', [
                'student',
                'learner',
                'user',
            ])
            ->whereNotNull('email_verified_at');

        // Chạy riêng cho một tài khoản
        if ($userId !== null) {
            $query->where(
                'user_id',
                (int) $userId
            );
        }

        $query->chunkById(
            100,

            function ($users) use (
                $progressService,
                $notificationService,
                $start,
                $end,
                $weekKey,
                $dryRun,
                &$sent,
                &$skipped,
                &$failed,
                &$eligible,
                &$matched
            ) {

                foreach ($users as $user) {

                    $matched++;

                    try {
                        // 3. Kiểm tra cài đặt email
                        $preferences = $notificationService
                            ->getPreferences($user->user_id);

                        if (
                            !$preferences['notifications_enabled']
                            || !$preferences['weekly_progress_email']
                        ) {
                            $skipped++;

                            $this->warn(
                                'User #' . $user->user_id
                                . ': Đã tắt thông báo hoặc báo cáo tuần.'
                            );

                            continue;
                        }

                        // 4. Kiểm tra địa chỉ email
                        if (!filter_var(
                            $user->email,
                            FILTER_VALIDATE_EMAIL
                        )) {
                            $skipped++;

                            $this->warn(
                                'User #' . $user->user_id
                                . ': Địa chỉ email không hợp lệ.'
                            );

                            continue;
                        }

                        // 5. Tổng hợp dữ liệu học tập
                        $summary = $progressService->summarize(
                            $user->user_id,
                            $start,
                            $end
                        );

                        $this->info(
                            'User #' . $user->user_id
                            . ' | Bài hoàn thành: '
                            . $summary['completed_attempts']
                            . ' | Từ vựng đã nhớ: '
                            . $summary['learned_vocabulary']
                        );

                        if (!$summary['has_activity']) {
                            $skipped++;

                            $this->warn(
                                'User #' . $user->user_id
                                . ': Không có dữ liệu học tập trong tuần thống kê.'
                            );

                            continue;
                        }

                        // Kiểm tra lịch sử gửi trước khi chạy dry-run
                        $alreadySent = DB::table('activity_log')
                            ->where('user_id', $user->user_id)
                            ->where('action', 'weekly_progress_email_sent')
                            ->where('description', $weekKey)
                            ->exists();

                        if ($alreadySent) {
                            $skipped++;

                            $this->warn(
                                'User #' . $user->user_id
                                . ': Báo cáo của kỳ này đã được gửi.'
                            );

                            continue;
                        }

                        $eligible++;

                        // 6. Chế độ kiểm thử
                        if ($dryRun) {

                            $this->info(
                                'User #' . $user->user_id
                                . ': Đủ điều kiện gửi báo cáo.'
                            );

                            $this->info(
                                'User #' . $user->user_id
                                . ' | Bài hoàn thành: '
                                . $summary['completed_attempts']
                                . ' | Câu đúng LR: '
                                . $summary['correct_questions']
                                . ' | Từ vựng: '
                                . $summary['learned_vocabulary']
                            );

                            continue;
                        }

                        // 7. Khóa tránh gửi đồng thời
                        $lockKey = 'weekly-progress:'
                            . $user->user_id
                            . ':'
                            . $weekKey;

                        $result = Cache::store('file')
                            ->lock($lockKey, 600)
                            ->get(function () use (
                                $user,
                                $summary,
                                $weekKey,
                                $notificationService
                            ) {

                                // Kiểm tra tuần này đã gửi chưa
                                $alreadySent = DB::table('activity_log')
                                    ->where('user_id', $user->user_id)
                                    ->where(
                                        'action',
                                        'weekly_progress_email_sent'
                                    )
                                    ->where(
                                        'description',
                                        $weekKey
                                    )
                                    ->exists();

                                if ($alreadySent) {
                                    return false;
                                }

                                // Lấy lại email và cài đặt mới nhất
                                $currentUser = User::query()
                                    ->active()
                                    ->find($user->user_id);

                                if (
                                    !$currentUser
                                    || $currentUser->email_verified_at === null
                                    || !filter_var(
                                        $currentUser->email,
                                        FILTER_VALIDATE_EMAIL
                                    )
                                ) {
                                    return false;
                                }

                                $prefs = $notificationService
                                    ->getPreferences($currentUser->user_id);

                                if (
                                    !$prefs['notifications_enabled']
                                    || !$prefs['weekly_progress_email']
                                ) {
                                    return false;
                                }

                                // 8. Gửi email
                                $message = Mail::to(
                                    $currentUser->email
                                )->send(
                                    new WeeklyProgressMail(
                                        $currentUser,
                                        $summary
                                    )
                                );

                                if ($message === null) {
                                    throw new \RuntimeException(
                                        'Email không được gửi.'
                                    );
                                }

                                // 9. Ghi nhận email đã gửi
                                DB::table('activity_log')->insert([
                                    'user_id' => $currentUser->user_id,

                                    'action' =>
                                        'weekly_progress_email_sent',

                                    'description' => $weekKey,

                                    'created_at' => now(),
                                ]);

                                return true;
                            });

                        if ($result === true) {

                            $sent++;

                            $this->info(
                                'Đã gửi email cho User #'
                                . $user->user_id
                            );

                        }  else {

                            $skipped++;

                            $this->warn(
                                'User #' . $user->user_id
                                . ': Báo cáo đã gửi, điều kiện đã thay đổi '
                                . 'hoặc đang được xử lý bởi tiến trình khác.'
                            );
                        }

                    } catch (\Throwable $e) {

                        $failed++;

                        report($e);

                        $this->error(
                            'Gửi email thất bại cho User #'
                            . $user->user_id
                        );
                    }
                }
            },

            'user_id'
        );

        $this->newLine();

        if ($matched === 0) {
            $this->warn(
                'Không tìm thấy học viên đang hoạt động '
                . 'và đã xác thực email phù hợp.'
            );
        }

        $this->info("Tài khoản được xét: {$matched}");
        $this->info("Đủ điều kiện ban đầu: {$eligible}");
        $this->info("Đã gửi: {$sent}");
        $this->info("Bỏ qua: {$skipped}");
        $this->info("Thất bại: {$failed}");

        if ($dryRun) {
            $this->info(
                'Đây là chế độ kiểm thử, chưa gửi email.'
            );
        }

        return $failed > 0
            ? self::FAILURE
            : self::SUCCESS;
    }
}
