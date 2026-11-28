<?php

namespace App\Services;

class MasteryCalculator
{
    /**
     * Lấy trọng số phiên làm bài dựa trên session_type.
     */
    public function getSessionWeight(string $sessionType): float
    {
        $weights = config('ai_analysis.weights.session_types', [
            'FULL_TEST' => 1.0,
            'PRACTICE_PART' => 0.8,
            'PRACTICE' => 0.6,
        ]);

        return (float) ($weights[strtoupper($sessionType)] ?? 0.6);
    }

    /**
     * Lấy hệ số trọng số câu hỏi lặp lại dựa trên số lần gặp (encounter_number >= 1).
     */
    public function getRepeatWeight(int $encounterNumber): float
    {
        $repeatWeights = config('ai_analysis.weights.repeat_encounters', [
            1 => 1.0,
            2 => 0.7,
            3 => 0.4,
        ]);

        if ($encounterNumber <= 1) {
            return (float) ($repeatWeights[1] ?? 1.0);
        }

        if ($encounterNumber === 2) {
            return (float) ($repeatWeights[2] ?? 0.7);
        }

        return (float) ($repeatWeights[3] ?? 0.4);
    }

    /**
     * Xác định mức độ tin cậy sơ bộ dựa trên số câu hỏi khác nhau.
     *
     * @return array{code: string, label: string}
     */
    public function determineConfidence(int $uniqueQuestionsCount): array
    {
        if ($uniqueQuestionsCount <= 0) {
            return ['code' => 'NO_DATA', 'label' => 'Chưa có dữ liệu'];
        }

        if ($uniqueQuestionsCount < 5) {
            return ['code' => 'INSUFFICIENT', 'label' => 'Chưa đủ dữ liệu'];
        }

        if ($uniqueQuestionsCount < 20) {
            return ['code' => 'LOW', 'label' => 'Thấp'];
        }

        if ($uniqueQuestionsCount < 50) {
            return ['code' => 'MEDIUM', 'label' => 'Trung bình'];
        }

        return ['code' => 'HIGH', 'label' => 'Cao hơn'];
    }

    /**
     * Xác định phân loại mức độ thành thạo dựa trên điểm M (chưa làm tròn).
     *
     * @return array{code: string, label: string}|null
     */
    public function determineMasteryLevel(?float $masteryScore): ?array
    {
        if ($masteryScore === null) {
            return null;
        }

        if ($masteryScore < 40.0) {
            return ['code' => 'WEAK', 'label' => 'Yếu'];
        }

        if ($masteryScore < 60.0) {
            return ['code' => 'NEEDS_IMPROVEMENT', 'label' => 'Cần cải thiện'];
        }

        if ($masteryScore < 75.0) {
            return ['code' => 'AVERAGE', 'label' => 'Trung bình'];
        }

        if ($masteryScore < 90.0) {
            return ['code' => 'GOOD', 'label' => 'Khá'];
        }

        return ['code' => 'EXCELLENT', 'label' => 'Tốt'];
    }

    /**
     * Tính toán các thành phần A, R, F và độ thành thạo M cho một Part.
     *
     * Quy tắc:
     * - A: Tỉ lệ đúng có trọng số toàn lịch sử, giữ lượt đầu và tối đa 3 lượt làm lại gần nhất.
     * - R: Tỉ lệ đúng có trọng số của tối đa 30 câu khác nhau có lượt làm gần nhất, mỗi câu lấy lượt mới nhất.
     * - F: 100 * số câu đúng ngay lần đầu / số câu khác nhau đã gặp (không áp trọng số).
     * - M = 0.40*A + 0.35*R + 0.25*F. Nếu unique_questions < 5 hoặc không có mẫu số hợp lệ, M = null.
     *
     * @param array<int, array{
     *     response_id: int,
     *     attempt_id: int,
     *     question_id: int,
     *     session_type: string,
     *     is_correct: bool,
     *     unanswered: bool,
     *     encounter_number: int,
     *     submitted_at: ?string
     * }> $partResponses Danh sách lượt làm bài của Part sắp xếp tăng dần theo thời gian.
     * @return array{
     *     unique_questions: int,
     *     accuracy_a: ?float,
     *     recent_r: ?float,
     *     first_attempt_f: ?float,
     *     mastery: ?float,
     *     confidence: array{code: string, label: string},
     *     mastery_level: ?array{code: string, label: string}
     * }
     */
    public function calculatePartMastery(array $partResponses): array
    {
        // 1. Nhóm theo question_id để xác định các lượt làm của từng câu
        $byQuestion = [];
        foreach ($partResponses as $resp) {
            $qid = $resp['question_id'];
            $byQuestion[$qid][] = $resp;
        }

        $uniqueQuestionsCount = count($byQuestion);
        $confidence = $this->determineConfidence($uniqueQuestionsCount);

        if ($uniqueQuestionsCount === 0) {
            return [
                'unique_questions' => 0,
                'accuracy_a' => null,
                'recent_r' => null,
                'first_attempt_f' => null,
                'mastery' => null,
                'confidence' => $confidence,
                'mastery_level' => null,
            ];
        }

        // 2. Tính thành phần A:
        // Giữ lượt đầu và tối đa 3 lượt làm lại gần nhất của mỗi câu
        $maxRetainedRepeats = (int) config('ai_analysis.limits.max_retained_repeats', 3);
        $sumWaCa = 0.0;
        $sumWa = 0.0;

        foreach ($byQuestion as $qid => $encounters) {
            // encounters đã sắp xếp tăng dần theo thời gian
            $first = $encounters[0];
            $repeats = array_slice($encounters, 1);

            if (count($repeats) > $maxRetainedRepeats) {
                $repeats = array_slice($repeats, -$maxRetainedRepeats);
            }

            $retainedEncounters = array_merge([$first], $repeats);

            foreach ($retainedEncounters as $enc) {
                $sw = $this->getSessionWeight($enc['session_type']);
                $rw = $this->getRepeatWeight($enc['encounter_number']);
                $w = $sw * $rw;
                $c = $enc['is_correct'] ? 1.0 : 0.0;

                $sumWaCa += ($w * $c);
                $sumWa += $w;
            }
        }

        $a = $sumWa > 0.0 ? (100.0 * $sumWaCa / $sumWa) : null;

        // 3. Tính thành phần R:
        // Tối đa 30 question_id khác nhau có lượt làm gần nhất trong Part, mỗi câu lấy lượt mới nhất
        $recentLimit = (int) config('ai_analysis.limits.recent_unique_questions_per_part', 30);
        $latestPerQuestion = [];

        foreach ($byQuestion as $qid => $encounters) {
            // Lượt mới nhất là phần tử cuối cùng
            $latest = end($encounters);
            $latestPerQuestion[] = $latest;
        }

        // Sắp xếp các câu mới nhất theo thời gian giảm dần (mới nhất trước)
        usort($latestPerQuestion, function ($x, $y) {
            $timeX = $x['submitted_at'] ?? '';
            $timeY = $y['submitted_at'] ?? '';
            if ($timeX !== $timeY) {
                return strcmp($timeY, $timeX);
            }

            if ($x['attempt_id'] !== $y['attempt_id']) {
                return $y['attempt_id'] <=> $x['attempt_id'];
            }

            return $y['response_id'] <=> $x['response_id'];
        });

        $recentSubset = array_slice($latestPerQuestion, 0, $recentLimit);

        $sumWrCr = 0.0;
        $sumWr = 0.0;
        foreach ($recentSubset as $enc) {
            $sw = $this->getSessionWeight($enc['session_type']);
            $rw = $this->getRepeatWeight($enc['encounter_number']);
            $w = $sw * $rw;
            $c = $enc['is_correct'] ? 1.0 : 0.0;

            $sumWrCr += ($w * $c);
            $sumWr += $w;
        }

        $r = $sumWr > 0.0 ? (100.0 * $sumWrCr / $sumWr) : null;

        // 4. Tính thành phần F:
        // 100 * số câu đúng ngay lần đầu / số question_id khác nhau đã gặp
        $firstTimeCorrectCount = 0;
        foreach ($byQuestion as $qid => $encounters) {
            $first = $encounters[0];
            if ($first['is_correct']) {
                $firstTimeCorrectCount++;
            }
        }

        $f = 100.0 * ($firstTimeCorrectCount / $uniqueQuestionsCount);

        // 5. Tính độ thành thạo M:
        // M = 0.40*A + 0.35*R + 0.25*F
        // Ngưỡng tối thiểu để công bố M: min_unique_questions (5 câu)
        $minQuestions = (int) config('ai_analysis.limits.min_unique_questions', 5);
        $mastery = null;

        if ($uniqueQuestionsCount >= $minQuestions && $a !== null && $r !== null && $f !== null) {
            $wA = (float) config('ai_analysis.weights.components.accuracy_a', 0.40);
            $wR = (float) config('ai_analysis.weights.components.recent_r', 0.35);
            $wF = (float) config('ai_analysis.weights.components.first_attempt_f', 0.25);

            $mRaw = ($wA * $a) + ($wR * $r) + ($wF * $f);
            // Giới hạn trong khoảng [0.0, 100.0]
            $mastery = max(0.0, min(100.0, $mRaw));
        }

        $masteryLevel = $this->determineMasteryLevel($mastery);

        return [
            'unique_questions' => $uniqueQuestionsCount,
            'accuracy_a' => $a,
            'recent_r' => $r,
            'first_attempt_f' => $f,
            'mastery' => $mastery,
            'confidence' => $confidence,
            'mastery_level' => $masteryLevel,
        ];
    }

    /**
     * Tính toán độ thành thạo kỹ năng (Listening hoặc Reading).
     *
     * Quy tắc:
     * - Trung bình đều M của các Part thuộc kỹ năng có M khác null.
     * - Nếu chưa có Part nào đủ dữ liệu (evaluated_parts = 0) => M = null.
     *
     * @param  array<int, float|null>  $partMasteries  Mảng ánh xạ part_number => mastery_score (hoặc null).
     * @param  int  $totalPartsInSkill  Tổng số Part của kỹ năng (Listening: 4, Reading: 3).
     * @return array{
     *     mastery: ?float,
     *     evaluated_parts: int,
     *     total_parts: int
     * }
     */
    public function calculateSkillMastery(array $partMasteries, int $totalPartsInSkill): array
    {
        $evaluatedScores = [];
        foreach ($partMasteries as $m) {
            if ($m !== null) {
                $evaluatedScores[] = (float) $m;
            }
        }

        $evaluatedCount = count($evaluatedScores);
        if ($evaluatedCount === 0) {
            return [
                'mastery' => null,
                'evaluated_parts' => 0,
                'total_parts' => $totalPartsInSkill,
            ];
        }

        $avg = array_sum($evaluatedScores) / $evaluatedCount;

        return [
            'mastery' => max(0.0, min(100.0, $avg)),
            'evaluated_parts' => $evaluatedCount,
            'total_parts' => $totalPartsInSkill,
        ];
    }
}
