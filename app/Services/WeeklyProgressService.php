<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class WeeklyProgressService
{
    public function summarize(
        int $userId,
        CarbonImmutable $start,
        CarbonImmutable $end
    ): array {

        // Chuyển thời gian sang múi giờ lưu dữ liệu của ứng dụng
        $from = $start
            ->setTimezone(config('app.timezone', 'UTC'))
            ->toDateTimeString();

        $to = $end
            ->setTimezone(config('app.timezone', 'UTC'))
            ->toDateTimeString();

        // 1. Lấy các bài học, bài thi đã hoàn thành
        $attempts = DB::table('attempts')
            ->where('user_id', $userId)
            ->where('status', 'COMPLETED')
            ->whereRaw(
                'COALESCE(submitted_at, ended_at) >= ?',
                [$from]
            )
            ->whereRaw(
                'COALESCE(submitted_at, ended_at) < ?',
                [$to]
            );

        $completedAttempts = (clone $attempts)->count();

        // 2. Thống kê câu đúng Listening & Reading
        $answers = DB::table('attempt_response as r')

            ->join(
                'questions as q',
                'q.question_id',
                '=',
                'r.question_id'
            )

            ->join(
                'exam_section as s',
                's.section_id',
                '=',
                'q.section_id'
            )

            ->whereIn(
                'r.attempt_id',
                (clone $attempts)->select('attempt_id')
            )

            ->whereIn('s.code', [
                'PART1',
                'PART2',
                'PART3',
                'PART4',
                'PART5',
                'PART6',
                'PART7',
            ])

            ->whereNotNull('r.score')
            ->where('q.points', '>', 0)

            ->selectRaw('
                COUNT(*) AS total_questions,

                COALESCE(
                    SUM(
                        CASE
                            WHEN r.score >= q.points
                            THEN 1
                            ELSE 0
                        END
                    ),
                    0
                ) AS correct_questions
            ')

            ->first();

        $totalQuestions =
            (int) ($answers->total_questions ?? 0);

        $correctQuestions =
            (int) ($answers->correct_questions ?? 0);

        // 3. Tính tỷ lệ trả lời đúng
        $accuracy = $totalQuestions > 0
            ? round(
                $correctQuestions / $totalQuestions * 100,
                1
            )
            : null;

        // 4. Đếm từ vựng được đánh dấu đã nhớ
        $learnedVocabulary = DB::table('user_vocabulary')
            ->where('user_id', $userId)
            ->where('is_done', 1)
            ->where('learned_at', '>=', $from)
            ->where('learned_at', '<', $to)
            ->distinct()
            ->count('vocabulary_id');

        // 5. Trả về báo cáo tổng kết
        return [
            'completed_attempts' => $completedAttempts,
            'total_questions' => $totalQuestions,
            'correct_questions' => $correctQuestions,
            'accuracy' => $accuracy,
            'learned_vocabulary' => $learnedVocabulary,

            'start_date' => $start->format('d/m/Y'),
            'end_date' => $end->subSecond()->format('d/m/Y'),

            'has_activity' =>
                $completedAttempts > 0
                || $learnedVocabulary > 0,
        ];
    }
}
