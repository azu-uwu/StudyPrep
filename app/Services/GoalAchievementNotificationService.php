<?php

namespace App\Services;

use App\Models\Goal;
use App\Models\TestAttempt;

class GoalAchievementNotificationService
{
    // Cấu trúc đề thi đầy đủ Listening & Reading
    private const LR_PARTS = [
        'PART1' => 6,
        'PART2' => 25,
        'PART3' => 39,
        'PART4' => 30,
        'PART5' => 30,
        'PART6' => 16,
        'PART7' => 54,
    ];

    // Cấu trúc đề thi đầy đủ Speaking & Writing
    private const SW_PARTS = [
        'SPK_T1' => 2,
        'SPK_T2' => 2,
        'SPK_T3' => 3,
        'SPK_T4' => 3,
        'SPK_T5' => 1,
        'WRITING_T1' => 5,
        'WRITING_T2' => 2,
        'WRITING_T3' => 1,
    ];

    public function __construct(
        private StudyNotificationService $notifications
    ) {}

    // Kiểm tra kết quả thi có đạt mục tiêu không
    public function check(int $attemptId): void
    {
        // 1. Lấy lượt thi và kết quả mới nhất
        $attempt = TestAttempt::query()
            ->with([
                'scoreResult',
                'responses.question.section',
            ])
            ->find($attemptId);

        if (!$attempt) {
            return;
        }

        // 2. Chỉ kiểm tra bài thi đầy đủ đã hoàn thành
        if (
            $attempt->status !== TestAttempt::STATUS_COMPLETED
            || $attempt->session_type !== TestAttempt::SESSION_TYPE_FULL_TEST
            || $attempt->submitted_at === null
        ) {
            return;
        }

        // 3. Kiểm tra cài đặt thông báo
        if (!$this->notifications->canSend(
            $attempt->user_id,
            'goal_progress_notifications'
        )) {
            return;
        }

        // 4. Kiểm tra đã có kết quả hay chưa
        if (!$attempt->scoreResult) {
            return;
        }

        // 5. Lấy mục tiêu mới nhất của người dùng
        $goal = Goal::where(
            'user_id',
            $attempt->user_id
        )
            ->orderByDesc('goal_id')
            ->first();

        if (!$goal) {
            return;
        }

        // 6. Xác định loại bài thi dựa trên cấu trúc
        $parts = [];

        foreach ($attempt->responses as $response) {

            $code = strtoupper(
                (string) (
                    $response->question?->section?->code ?? ''
                )
            );

            if ($code === '') {
                return;
            }

            // Chưa nộp hoặc chưa được chấm điểm
            if (
                $response->submitted_at === null
                || $response->score === null
            ) {
                return;
            }

            $parts[$code] = ($parts[$code] ?? 0) + 1;
        }

        // 7. Kiểm tra mục tiêu LR
        if ($this->matchParts($parts, self::LR_PARTS)) {
            $this->checkLR($attempt, $goal);

            return;
        }

        // 8. Kiểm tra mục tiêu SW
        if ($this->matchParts($parts, self::SW_PARTS)) {

            // Phải chờ toàn bộ bài Nói và Viết
            // được AI chấm hoàn chỉnh
            if (!$this->isSWFullyGraded($attempt)) {
                return;
            }

            $this->checkSW($attempt, $goal);
        }
    }

    // ==========================================
    // KIỂM TRA CẤU TRÚC BÀI THI
    // ==========================================

    private function matchParts(
        array $actual,
        array $expected
    ): bool {

        ksort($actual);
        ksort($expected);

        return $actual === $expected;
    }

    // ==========================================
    // KIỂM TRA SW ĐÃ CHẤM HOÀN TẤT
    // ==========================================

    private function isSWFullyGraded(
        TestAttempt $attempt
    ): bool {

        foreach ($attempt->responses as $response) {

            $code = strtoupper(
                (string) (
                    $response->question?->section?->code ?? ''
                )
            );

            $feedback = json_decode(
                (string) $response->feedback,
                true
            );

            $source = $feedback['source'] ?? null;

            if (
                str_starts_with($code, 'SPK_')
                && $source !== 'mock-speaking-ai'
            ) {
                return false;
            }

            if (
                str_starts_with($code, 'WRITING_')
                && $source !== 'mock-writing-ai'
            ) {
                return false;
            }
        }

        return true;
    }

    // ==========================================
    // KIỂM TRA MỤC TIÊU LISTENING & READING
    // ==========================================

    private function checkLR(
        TestAttempt $attempt,
        Goal $goal
    ): void {

        // Chưa thiết lập mục tiêu LR
        if (
            $goal->target_listening === null
            || $goal->target_reading === null
        ) {
            return;
        }

        $result = $attempt->scoreResult;

        // Kiểm tra dữ liệu điểm
        if (
            !is_numeric($result->listening_score)
            || !is_numeric($result->reading_score)
        ) {
            return;
        }

        $listening = (float) $result->listening_score;
        $reading = (float) $result->reading_score;

        if (
            $listening < 0 || $listening > 495
            || $reading < 0 || $reading > 495
        ) {
            return;
        }

        $targetListening = (int) $goal->target_listening;
        $targetReading = (int) $goal->target_reading;

        // Kiểm tra từng kỹ năng
        if (
            $listening < $targetListening
            || $reading < $targetReading
        ) {
            return;
        }

        $total = $listening + $reading;

        $target = $targetListening + $targetReading;

        // Tạo khóa riêng cho mục tiêu hiện tại
        $dedupeKey = implode(':', [
            'LR',
            $goal->goal_id,
            $targetListening,
            $targetReading,
            $goal->target_date_lr?->format('Y-m-d') ?? '',
        ]);

        // Gửi thông báo
        $this->notifications->send(
            userId: $attempt->user_id,
            category: 'goal',
            eventKey: 'goal_achieved_lr',
            title: 'Chúc mừng! Bạn đã đạt mục tiêu TOEIC LR',
            message: "Bạn đã đạt {$total}/990 điểm "
                . "trong bài thi thử, đáp ứng mục tiêu {$target} điểm. "
                . "Listening: {$listening}/{$targetListening}, "
                . "Reading: {$reading}/{$targetReading}. "
                . 'Hãy tiếp tục duy trì phong độ nhé!',
            actionUrl: route(
                'thi-thu.ket-qua',
                [$attempt->attempt_id],
                false
            ),
            dedupeKey: $dedupeKey,
            preferenceKey: 'goal_progress_notifications'
        );
    }

    // ==========================================
    // KIỂM TRA MỤC TIÊU SPEAKING & WRITING
    // ==========================================

    private function checkSW(
        TestAttempt $attempt,
        Goal $goal
    ): void {

        // Chưa thiết lập mục tiêu SW
        if (
            $goal->target_speaking === null
            || $goal->target_writing === null
        ) {
            return;
        }

        $result = $attempt->scoreResult;

        if (
            !is_numeric($result->speaking_score)
            || !is_numeric($result->writing_score)
        ) {
            return;
        }

        $speaking = (float) $result->speaking_score;
        $writing = (float) $result->writing_score;

        // Kiểm tra phạm vi điểm
        if (
            $speaking < 0 || $speaking > 200
            || $writing < 0 || $writing > 200
        ) {
            return;
        }

        $targetSpeaking = (int) $goal->target_speaking;
        $targetWriting = (int) $goal->target_writing;

        // Kiểm tra từng kỹ năng
        if (
            $speaking < $targetSpeaking
            || $writing < $targetWriting
        ) {
            return;
        }

        $total = $speaking + $writing;

        $target = $targetSpeaking + $targetWriting;

        $dedupeKey = implode(':', [
            'SW',
            $goal->goal_id,
            $targetSpeaking,
            $targetWriting,
            $goal->target_date_sw?->format('Y-m-d') ?? '',
        ]);

        // Gửi thông báo
        $this->notifications->send(
            userId: $attempt->user_id,
            category: 'goal',
            eventKey: 'goal_achieved_sw',
            title: 'Chúc mừng! Bạn đã đạt mục tiêu TOEIC SW',
            message: "Bạn đã đạt {$total}/400 điểm "
                . "trong bài thi thử, đáp ứng mục tiêu {$target} điểm. "
                . "Speaking: {$speaking}/{$targetSpeaking}, "
                . "Writing: {$writing}/{$targetWriting}. "
                . 'Hãy tiếp tục phát huy nhé!',
            actionUrl: route(
                'thi-thu.ket-qua',
                [$attempt->attempt_id],
                false
            ),
            dedupeKey: $dedupeKey,
            preferenceKey: 'goal_progress_notifications'
        );
    }
}
