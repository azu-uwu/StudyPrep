<?php

namespace App\Services;

use App\Models\AnswerOption;
use App\Models\QuestionSet;
use App\Models\TestAttempt;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AiAnalysisDataService
{
    public function __construct(
        public MasteryCalculator $calculator
    ) {}

    /**
     * Chuẩn hóa mã phần thi thành số Part từ 1 đến 7.
     */
    public function resolvePartNumber(?string $sectionCode, int|string|null $sequenceNo): ?int
    {
        if ($sectionCode !== null && preg_match('/(?:PART|P)?(\d+)/i', $sectionCode, $m) === 1) {
            $p = (int) $m[1];
            if ($p >= 1 && $p <= 7) {
                return $p;
            }
        }

        $seq = (int) $sequenceNo;
        if ($seq >= 1 && $seq <= 7) {
            return $seq;
        }

        return null;
    }

    /**
     * Chuẩn hóa và làm sạch chuỗi văn bản an toàn (loại bỏ thẻ HTML và khoảng trắng thừa nếu cần).
     */
    public function sanitizeText(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        $trimmed = trim($text);

        return $trimmed !== '' ? $trimmed : null;
    }

    /**
     * Tổng hợp toàn bộ dữ liệu người dùng và tạo JSON đầu vào chuẩn theo hợp đồng đặc tả BE-023.
     *
     * @return array{
     *     schema_version: string,
     *     analysis_scope: string,
     *     metadata: array{
     *         anchor_attempt_id: ?int,
     *         data_cutoff_at: string,
     *         mastery_formula_version: string,
     *         analysis_language: string,
     *         text_only: bool,
     *         data_fingerprint: string
     *     },
     *     overview: array{
     *         total_attempts: int,
     *         total_question_responses: int,
     *         total_unique_questions: int,
     *         total_correct: int,
     *         overall_accuracy: ?float,
     *         session_counts: array<string, int>
     *     },
     *     skills: list<array{
     *         skill_code: string,
     *         mastery: ?float,
     *         evaluated_parts: int,
     *         total_parts: int
     *     }>,
     *     parts: list<array{
     *         part: int,
     *         skill_code: string,
     *         total_responses: int,
     *         unique_questions: int,
     *         correct: int,
     *         wrong: int,
     *         unanswered: int,
     *         accuracy: ?float,
     *         mastery_components: array{
     *             weighted_accuracy: ?float,
     *             recent_weighted_accuracy: ?float,
     *             first_attempt_accuracy: ?float
     *         },
     *         mastery: ?float,
     *         mastery_level: ?string,
     *         confidence: string,
     *         difficulty_stats: ?array{
     *             known_count: int,
     *             unknown_count: int,
     *             by_level: array<string, array{total: int, correct: int}>
     *         },
     *         sample_summary: array{
     *             sample_count: int,
     *             has_explanation: bool
     *         }
     *     }>,
     *     question_sets: list<array{
     *         question_set_id: int,
     *         part: int,
     *         transcript: ?string,
     *         stimulus_text: ?string
     *     }>,
     *     sample_questions: list<array{
     *         question_id: int,
     *         part: int,
     *         question_set_id: ?int,
     *         difficulty: ?string,
     *         content: string,
     *         options: array<string, string>,
     *         selected_answer: ?string,
     *         correct_answer: ?string,
     *         is_correct: bool,
     *         explanation: ?string,
     *         encounter_number: int,
     *         session_type: string,
     *         unanswered: bool,
     *         encounter_summary: array{
     *             total: int,
     *             correct: int,
     *             wrong: int,
     *             unanswered: int
     *         }
     *     }>
     * }
     */
    /**
     * Tổng hợp toàn bộ dữ liệu người dùng và tạo JSON đầu vào chuẩn theo hợp đồng đặc tả BE-023.
     */
    public function buildAnalysisInput(int $userId, ?Carbon $cutoffAt = null): array
    {
        return $this->buildAnalysisInputWithMetadata($userId, $cutoffAt)['input'];
    }

    /**
     * Tổng hợp dữ liệu đầu vào chuẩn kèm metadata nội bộ để phục vụ theo dõi dữ liệu mới và so sánh snapshot (BE-023.2.2).
     *
     * @return array{
     *     input: array<string, mixed>,
     *     internal_metadata: array{
     *         included_attempt_ids: list<int>,
     *         mock_test_attempt_ids: list<int>,
     *         response_pair_keys: list<string>,
     *         total_responses: int,
     *         data_fingerprint: string,
     *         anchor_attempt_id: ?int,
     *         data_cutoff_at: string
     *     }
     * }
     */
    public function buildAnalysisInputWithMetadata(int $userId, ?Carbon $cutoffAt = null): array
    {
        $cutoff = $cutoffAt ?? now();

        // 1. Lấy danh sách lượt phản hồi hợp lệ đã làm bài và nộp bài
        $rawRecords = $this->fetchRawUserResponses($userId, $cutoff);

        // 2. Tải trước các phương án trả lời để xác định đáp án đúng và tránh trùng lặp do JOIN
        $questionIds = array_unique(array_column($rawRecords, 'question_id'));
        $optionsByQuestion = $this->loadQuestionOptions($questionIds);

        // 3. Xử lý logic câu trả lời, lọc Part 1..7, xác định đúng/sai/bỏ trống và sắp xếp thời gian
        $processedResponses = $this->processResponses($rawRecords, $optionsByQuestion);

        // 4. Nhóm theo Part và tính toán encounter_number cho từng câu hỏi
        $partGrouped = [1 => [], 2 => [], 3 => [], 4 => [], 5 => [], 6 => [], 7 => []];
        $allEncounterSummaries = []; // question_id => ['total' => x, 'correct' => y, 'wrong' => z, 'unanswered' => w]
        $encountersByQuestion = []; // question_id => list of encounters

        foreach ($processedResponses as $resp) {
            $qid = $resp['question_id'];
            $part = $resp['part'];

            $currentEncounter = count($encountersByQuestion[$qid] ?? []) + 1;
            $resp['encounter_number'] = $currentEncounter;

            $encountersByQuestion[$qid][] = $resp;
            $partGrouped[$part][] = $resp;

            if (! isset($allEncounterSummaries[$qid])) {
                $allEncounterSummaries[$qid] = ['total' => 0, 'correct' => 0, 'wrong' => 0, 'unanswered' => 0];
            }
            $allEncounterSummaries[$qid]['total']++;
            if ($resp['is_correct']) {
                $allEncounterSummaries[$qid]['correct']++;
            } elseif ($resp['unanswered']) {
                $allEncounterSummaries[$qid]['unanswered']++;
            } else {
                $allEncounterSummaries[$qid]['wrong']++;
            }
        }

        // 5. Xác định anchor_attempt_id (lượt làm hợp lệ mới nhất)
        $anchorAttemptId = null;
        if (! empty($processedResponses)) {
            $latestAttemptRow = end($processedResponses);
            $anchorAttemptId = $latestAttemptRow['attempt_id'];
        }

        // 6. Tính toán Overview
        $attemptIds = array_unique(array_column($processedResponses, 'attempt_id'));
        $totalAttempts = count($attemptIds);
        $totalResponses = count($processedResponses);
        $totalUniqueQuestions = count($encountersByQuestion);

        $totalCorrect = 0;
        $sessionCounts = [
            'PRACTICE' => 0,
            'PRACTICE_PART' => 0,
            'FULL_TEST' => 0,
        ];

        // Đếm session theo từng attempt_id duy nhất
        $attemptSessionTypes = [];
        foreach ($processedResponses as $resp) {
            if ($resp['is_correct']) {
                $totalCorrect++;
            }
            $attId = $resp['attempt_id'];
            if (! isset($attemptSessionTypes[$attId])) {
                $st = strtoupper((string) $resp['session_type']);
                $attemptSessionTypes[$attId] = $st;
                if (isset($sessionCounts[$st])) {
                    $sessionCounts[$st]++;
                }
            }
        }

        $overallAccuracy = $totalResponses > 0
            ? round(($totalCorrect / $totalResponses) * 100.0, 2)
            : null;

        // 7. Lựa chọn câu hỏi đại diện cho từng Part và chuẩn bị Question Sets
        $sampleQuestions = [];
        $selectedQuestionSetIds = [];

        for ($p = 1; $p <= 7; $p++) {
            $partSamples = $this->selectSampleQuestionsForPart(
                $p,
                $partGrouped[$p],
                $allEncounterSummaries,
                $optionsByQuestion
            );

            foreach ($partSamples as $s) {
                $sampleQuestions[] = $s;
                if ($s['question_set_id'] !== null) {
                    $selectedQuestionSetIds[$s['question_set_id']] = $p;
                }
            }
        }

        // Tải thông tin question_set cho các câu đại diện
        $questionSets = $this->loadQuestionSets($selectedQuestionSetIds);

        // 8. Tính toán các chỉ số và độ thành thạo cho từng Part (Part 1 -> Part 7)
        $partsOutput = [];
        $partMasteryScores = [];

        for ($p = 1; $p <= 7; $p++) {
            $pResponses = $partGrouped[$p];
            $skillCode = $p <= 4 ? 'LISTENING' : 'READING';

            $totalPResponses = count($pResponses);
            $pUniqueQids = array_unique(array_column($pResponses, 'question_id'));
            $uniquePQuestions = count($pUniqueQids);

            $pCorrect = 0;
            $pWrong = 0;
            $pUnanswered = 0;

            $knownDiffCount = 0;
            $unknownDiffCount = 0;
            $diffByLevel = [];

            foreach ($pResponses as $pr) {
                if ($pr['is_correct']) {
                    $pCorrect++;
                } elseif ($pr['unanswered']) {
                    $pUnanswered++;
                } else {
                    $pWrong++;
                }

                $diff = $this->normalizeDifficulty($pr['difficulty'] ?? null);
                if ($diff !== null) {
                    $knownDiffCount++;
                    if (! isset($diffByLevel[$diff])) {
                        $diffByLevel[$diff] = ['total' => 0, 'correct' => 0];
                    }
                    $diffByLevel[$diff]['total']++;
                    if ($pr['is_correct']) {
                        $diffByLevel[$diff]['correct']++;
                    }
                } else {
                    $unknownDiffCount++;
                }
            }

            $pAccuracy = $totalPResponses > 0
                ? round(($pCorrect / $totalPResponses) * 100.0, 2)
                : null;

            // Tính độ thành thạo thông qua MasteryCalculator
            $masteryCalc = $this->calculator->calculatePartMastery($pResponses);
            $partMasteryScores[$p] = $masteryCalc['mastery'];

            $diffStats = null;
            if ($knownDiffCount > 0) {
                $diffStats = [
                    'known_count' => $knownDiffCount,
                    'unknown_count' => $unknownDiffCount,
                    'by_level' => $diffByLevel,
                ];
            }

            // Đếm số câu mẫu của Part và kiểm tra explanation
            $partSampleCount = 0;
            $hasExplanation = false;
            foreach ($sampleQuestions as $sq) {
                if ($sq['part'] === $p) {
                    $partSampleCount++;
                    if (! empty($sq['explanation'])) {
                        $hasExplanation = true;
                    }
                }
            }

            $partsOutput[] = [
                'part' => $p,
                'skill_code' => $skillCode,
                'total_responses' => $totalPResponses,
                'unique_questions' => $uniquePQuestions,
                'correct' => $pCorrect,
                'wrong' => $pWrong,
                'unanswered' => $pUnanswered,
                'accuracy' => $pAccuracy,
                'mastery_components' => [
                    'weighted_accuracy' => $masteryCalc['accuracy_a'] !== null ? round($masteryCalc['accuracy_a'], 2) : null,
                    'recent_weighted_accuracy' => $masteryCalc['recent_r'] !== null ? round($masteryCalc['recent_r'], 2) : null,
                    'first_attempt_accuracy' => $masteryCalc['first_attempt_f'] !== null ? round($masteryCalc['first_attempt_f'], 2) : null,
                ],
                'mastery' => $masteryCalc['mastery'] !== null ? round($masteryCalc['mastery'], 2) : null,
                'mastery_level' => $masteryCalc['mastery_level']['code'] ?? null,
                'confidence' => $masteryCalc['confidence']['code'],
                'difficulty_stats' => $diffStats,
                'sample_summary' => [
                    'sample_count' => $partSampleCount,
                    'has_explanation' => $hasExplanation,
                ],
            ];
        }

        // 9. Tính độ thành thạo kỹ năng (Listening & Reading)
        $listeningMastery = $this->calculator->calculateSkillMastery(
            [
                1 => $partMasteryScores[1],
                2 => $partMasteryScores[2],
                3 => $partMasteryScores[3],
                4 => $partMasteryScores[4],
            ],
            4
        );

        $readingMastery = $this->calculator->calculateSkillMastery(
            [
                5 => $partMasteryScores[5],
                6 => $partMasteryScores[6],
                7 => $partMasteryScores[7],
            ],
            3
        );

        $skillsOutput = [
            [
                'skill_code' => 'LISTENING',
                'mastery' => $listeningMastery['mastery'] !== null ? round($listeningMastery['mastery'], 2) : null,
                'evaluated_parts' => $listeningMastery['evaluated_parts'],
                'total_parts' => 4,
            ],
            [
                'skill_code' => 'READING',
                'mastery' => $readingMastery['mastery'] !== null ? round($readingMastery['mastery'], 2) : null,
                'evaluated_parts' => $readingMastery['evaluated_parts'],
                'total_parts' => 3,
            ],
        ];

        // 10. Tạo fingerprint dữ liệu đầu vào ổn định
        $fingerprint = $this->generateDataFingerprint($processedResponses);

        // 11. Chuẩn bị metadata nội bộ phục vụ theo dõi dữ liệu mới và so sánh snapshot
        $mockTestAttemptIds = [];
        $responsePairKeys = [];

        foreach ($processedResponses as $resp) {
            $attId = (int) $resp['attempt_id'];
            $qid = (int) $resp['question_id'];
            $st = strtoupper((string) $resp['session_type']);

            if (in_array($st, [TestAttempt::SESSION_TYPE_PRACTICE_PART, TestAttempt::SESSION_TYPE_FULL_TEST], true)) {
                $mockTestAttemptIds[$attId] = true;
            }

            $responsePairKeys[] = "{$attId}_{$qid}";
        }

        $internalMetadata = [
            'included_attempt_ids' => array_values(array_map('intval', $attemptIds)),
            'mock_test_attempt_ids' => array_values(array_map('intval', array_keys($mockTestAttemptIds))),
            'response_pair_keys' => array_values(array_unique($responsePairKeys)),
            'total_responses' => count($processedResponses),
            'data_fingerprint' => $fingerprint,
            'anchor_attempt_id' => $anchorAttemptId,
            'data_cutoff_at' => $cutoff->toIso8601String(),
        ];

        $analysisInput = [
            'schema_version' => (string) config('ai_analysis.schema_version', '1.0'),
            'analysis_scope' => (string) config('ai_analysis.analysis_scope', 'CUMULATIVE_LR'),
            'metadata' => [
                'anchor_attempt_id' => $anchorAttemptId,
                'data_cutoff_at' => $cutoff->toIso8601String(),
                'mastery_formula_version' => (string) config('ai_analysis.formula_version', '1.0'),
                'analysis_language' => (string) config('ai_analysis.analysis_language', 'vi'),
                'text_only' => (bool) config('ai_analysis.text_only', true),
                'data_fingerprint' => $fingerprint,
            ],
            'overview' => [
                'total_attempts' => $totalAttempts,
                'total_question_responses' => $totalResponses,
                'total_unique_questions' => $totalUniqueQuestions,
                'total_correct' => $totalCorrect,
                'overall_accuracy' => $overallAccuracy,
                'session_counts' => $sessionCounts,
            ],
            'skills' => $skillsOutput,
            'parts' => $partsOutput,
            'question_sets' => $questionSets,
            'sample_questions' => $sampleQuestions,
        ];

        return [
            'input' => $analysisInput,
            'internal_metadata' => $internalMetadata,
        ];
    }

    /**
     * Truy vấn danh sách các lượt làm bài trắc nghiệm của người dùng (Listening & Reading).
     *
     * @return list<array<string, mixed>>
     */
    protected function fetchRawUserResponses(int $userId, Carbon $cutoff): array
    {
        $rows = DB::table('attempt_response')
            ->join('attempts', 'attempt_response.attempt_id', '=', 'attempts.attempt_id')
            ->join('questions', 'attempt_response.question_id', '=', 'questions.question_id')
            ->join('question_type', 'questions.question_type_id', '=', 'question_type.question_type_id')
            ->join('exam_section', 'questions.section_id', '=', 'exam_section.section_id')
            ->join('skills', 'exam_section.skill_id', '=', 'skills.skill_id')
            ->leftJoin('score_result', 'attempts.attempt_id', '=', 'score_result.attempt_id')
            ->where('attempts.user_id', $userId)
            ->whereIn('attempts.status', [TestAttempt::STATUS_COMPLETED, 'SUBMITTED'])
            ->whereIn('attempts.session_type', [
                TestAttempt::SESSION_TYPE_PRACTICE,
                TestAttempt::SESSION_TYPE_PRACTICE_PART,
                TestAttempt::SESSION_TYPE_FULL_TEST,
            ])
            ->where('question_type.response_mode', 'SINGLE_CHOICE')
            ->whereIn('skills.code', ['LC', 'RC'])
            ->where(function ($q) use ($cutoff): void {
                $q->where(function ($sub) use ($cutoff): void {
                    $sub->whereNotNull('attempts.submitted_at')
                        ->where('attempts.submitted_at', '<=', $cutoff);
                })->orWhere(function ($sub) use ($cutoff): void {
                    $sub->whereNull('attempts.submitted_at')
                        ->whereNotNull('attempts.ended_at')
                        ->where('attempts.ended_at', '<=', $cutoff);
                });
            })
            ->where(function ($q): void {
                // 1. FULL_TEST: bắt buộc có score_result đã chấm
                $q->where(function ($sub): void {
                    $sub->where('attempts.session_type', TestAttempt::SESSION_TYPE_FULL_TEST)
                        ->whereNotNull('score_result.result_id')
                        ->where(function ($s): void {
                            $s->whereNotNull('score_result.total_score')
                                ->orWhereNotNull('score_result.graded_at')
                                ->orWhereNotNull('score_result.listening_score')
                                ->orWhereNotNull('score_result.reading_score');
                        });
                })
                // 2. PRACTICE_PART & PRACTICE: phải có score_result đã chấm HOẶC attempt_response đã được chấm điểm
                    ->orWhere(function ($sub): void {
                        $sub->whereIn('attempts.session_type', [
                            TestAttempt::SESSION_TYPE_PRACTICE,
                            TestAttempt::SESSION_TYPE_PRACTICE_PART,
                        ])
                            ->where(function ($s): void {
                                $s->where(function ($s1): void {
                                    $s1->whereNotNull('score_result.result_id')
                                        ->where(function ($s2): void {
                                            $s2->whereNotNull('score_result.total_score')
                                                ->orWhereNotNull('score_result.graded_at')
                                                ->orWhereNotNull('score_result.listening_score')
                                                ->orWhereNotNull('score_result.reading_score');
                                        });
                                })->orWhere(function ($s1): void {
                                    $s1->whereNotNull('attempt_response.score')
                                        ->orWhereNotNull('attempt_response.submitted_at');
                                });
                            });
                    });
            })
            ->select([
                'attempt_response.response_id',
                'attempt_response.attempt_id',
                'attempt_response.question_id',
                'attempt_response.sequence_no',
                'attempt_response.text_response',
                'attempt_response.score',
                'attempt_response.submitted_at as response_submitted_at',
                'attempts.session_type',
                'attempts.started_at as attempt_started_at',
                'attempts.ended_at as attempt_ended_at',
                'attempts.submitted_at as attempt_submitted_at',
                'exam_section.code as section_code',
                'exam_section.sequence_no as section_seq',
                'skills.code as skill_code',
                'questions.question_set_id',
                'questions.content as question_content',
                'questions.explanation as question_explanation',
                'questions.difficulty as question_difficulty',
            ])
            ->orderByRaw('COALESCE(attempts.submitted_at, attempts.ended_at) ASC')
            ->orderBy('attempts.attempt_id', 'asc')
            ->orderBy('attempt_response.sequence_no', 'asc')
            ->orderBy('attempt_response.response_id', 'asc')
            ->get();

        return $rows->map(fn ($r) => (array) $r)->all();
    }

    /**
     * Tải trước các lựa chọn đáp án của câu hỏi để xác định đáp án đúng và danh sách options A/B/C/D.
     *
     * @param  array<int>  $questionIds
     * @return array<int, array{
     *     correct_label: ?string,
     *     options_map: array<string, string>
     * }>
     */
    protected function loadQuestionOptions(array $questionIds): array
    {
        if (empty($questionIds)) {
            return [];
        }

        $options = AnswerOption::query()
            ->whereIn('question_id', $questionIds)
            ->orderBy('option_id', 'asc')
            ->get();

        $result = [];
        foreach ($options as $opt) {
            $qid = (int) $opt->question_id;
            $label = trim((string) $opt->label);
            $content = trim((string) $opt->content);

            if (! isset($result[$qid])) {
                $result[$qid] = [
                    'correct_label' => null,
                    'options_map' => [],
                ];
            }

            if ($label !== '') {
                $result[$qid]['options_map'][$label] = $content;
            }

            if ($opt->is_correct) {
                $result[$qid]['correct_label'] = $label;
            }
        }

        return $result;
    }

    /**
     * Xử lý và chuẩn hóa các bản ghi response thô, lọc bỏ trùng lặp và xác định đúng/sai/bỏ trống.
     *
     * @param  list<array<string, mixed>>  $rawRecords
     * @param  array<int, array{correct_label: ?string, options_map: array<string, string>}>  $optionsByQuestion
     * @return list<array<string, mixed>>
     */
    protected function processResponses(array $rawRecords, array $optionsByQuestion): array
    {
        $seenAttemptQuestion = [];
        $processed = [];

        foreach ($rawRecords as $row) {
            $attId = (int) $row['attempt_id'];
            $qid = (int) $row['question_id'];

            // "mỗi cặp attempt_id/question_id chỉ tính một lượt"
            $pairKey = "{$attId}_{$qid}";
            if (isset($seenAttemptQuestion[$pairKey])) {
                continue;
            }
            $seenAttemptQuestion[$pairKey] = true;

            $part = $this->resolvePartNumber(
                (string) ($row['section_code'] ?? ''),
                $row['section_seq'] ?? null
            );

            // Bỏ qua nếu không thuộc Part 1 đến Part 7
            if ($part === null || $part < 1 || $part > 7) {
                continue;
            }

            $userText = $row['text_response'];
            $isUnanswered = ($userText === null || trim((string) $userText) === '');

            $correctLabel = $optionsByQuestion[$qid]['correct_label'] ?? null;

            $isCorrect = false;
            $selectedAnswer = null;

            if (! $isUnanswered) {
                $selectedAnswer = trim((string) $userText);
                if ($correctLabel !== null && strtoupper($selectedAnswer) === strtoupper($correctLabel)) {
                    $isCorrect = true;
                }
            }

            $submittedAt = $row['response_submitted_at']
                ?? $row['attempt_submitted_at']
                ?? $row['attempt_ended_at']
                ?? $row['attempt_started_at'];

            $processed[] = [
                'response_id' => (int) $row['response_id'],
                'attempt_id' => $attId,
                'question_id' => $qid,
                'part' => $part,
                'session_type' => (string) $row['session_type'],
                'submitted_at' => $submittedAt ? Carbon::parse($submittedAt)->toIso8601String() : null,
                'is_correct' => $isCorrect,
                'unanswered' => $isUnanswered,
                'selected_answer' => $selectedAnswer,
                'correct_answer' => $correctLabel,
                'content' => (string) ($row['question_content'] ?? ''),
                'explanation' => $this->sanitizeText($row['question_explanation'] ?? null),
                'difficulty' => $row['question_difficulty'] ?? null,
                'question_set_id' => $row['question_set_id'] ? (int) $row['question_set_id'] : null,
            ];
        }

        return $processed;
    }

    /**
     * Lựa chọn danh sách câu hỏi đại diện cho một Part theo phân bổ mục tiêu:
     * - recent_wrong: 4
     * - repeat_wrong: 2
     * - first_time_correct: 3
     * - improved: 1
     * Bổ sung từ câu hợp lệ khác nếu thiếu để đạt tối đa 10 câu/Part.
     *
     * @param  list<array<string, mixed>>  $partResponses
     * @param  array<int, array{total: int, correct: int, wrong: int, unanswered: int}>  $allEncounterSummaries
     * @param  array<int, array{correct_label: ?string, options_map: array<string, string>}>  $optionsByQuestion
     * @return list<array<string, mixed>>
     */
    protected function selectSampleQuestionsForPart(
        int $part,
        array $partResponses,
        array $allEncounterSummaries,
        array $optionsByQuestion
    ): array {
        if (empty($partResponses)) {
            return [];
        }

        // Nhóm các encounter theo từng question_id trong Part
        $byQuestion = [];
        foreach ($partResponses as $resp) {
            $qid = $resp['question_id'];
            $byQuestion[$qid][] = $resp;
        }

        $questionStats = [];
        foreach ($byQuestion as $qid => $encounters) {
            $first = $encounters[0];
            $latest = end($encounters);

            $summary = $allEncounterSummaries[$qid] ?? [
                'total' => count($encounters),
                'correct' => 0,
                'wrong' => 0,
                'unanswered' => 0,
            ];

            $isFirstCorrect = $first['is_correct'];
            $isLatestCorrect = $latest['is_correct'];
            $isLatestWrong = ! $latest['is_correct']
                && ! $latest['unanswered'];
            $isRepeatWrong = ($summary['wrong'] >= 2);
            $isImproved = ($summary['wrong'] > 0 && $isLatestCorrect);

            $questionStats[$qid] = [
                'question_id' => $qid,
                'encounters' => $encounters,
                'first' => $first,
                'latest' => $latest,
                'summary' => $summary,
                'is_recent_wrong' => $isLatestWrong,
                'is_repeat_wrong' => $isRepeatWrong,
                'is_first_time_correct' => $isFirstCorrect,
                'is_improved' => $isImproved,
                'has_explanation' => ! empty($latest['explanation']),
            ];
        }

        $selectedQids = [];
        $chosenSamples = [];

        $allocation = config('ai_analysis.sample_allocation', [
            'recent_wrong' => 4,
            'repeat_wrong' => 2,
            'first_time_correct' => 3,
            'improved' => 1,
        ]);

        $maxPartLimit = (int) config('ai_analysis.limits.sample_limit_per_part', 10);

        // 1. Nhóm recent_wrong (mục tiêu 4)
        $recentWrongCandidates = array_filter($questionStats, fn ($q) => $q['is_recent_wrong']);
        usort($recentWrongCandidates, function ($a, $b) {
            $timeA = $a['latest']['submitted_at'] ?? '';
            $timeB = $b['latest']['submitted_at'] ?? '';
            if ($timeA !== $timeB) {
                return strcmp($timeB, $timeA);
            }

            return $a['question_id'] <=> $b['question_id'];
        });

        foreach ($recentWrongCandidates as $cand) {
            if (count($chosenSamples) >= $allocation['recent_wrong']) {
                break;
            }
            $qid = $cand['question_id'];
            if (! isset($selectedQids[$qid])) {
                $selectedQids[$qid] = true;
                $chosenSamples[] = $this->formatSampleQuestion($cand['latest'], $cand['summary'], $optionsByQuestion);
            }
        }

        // 2. Nhóm repeat_wrong (mục tiêu 2)
        $repeatWrongCandidates = array_filter(
            $questionStats,
            fn ($q) => $q['is_repeat_wrong'] && ! isset($selectedQids[$q['question_id']])
        );
        usort($repeatWrongCandidates, function ($a, $b) {
            if ($a['summary']['wrong'] !== $b['summary']['wrong']) {
                return $b['summary']['wrong'] <=> $a['summary']['wrong'];
            }
            $timeA = $a['latest']['submitted_at'] ?? '';
            $timeB = $b['latest']['submitted_at'] ?? '';
            if ($timeA !== $timeB) {
                return strcmp($timeB, $timeA);
            }

            return $a['question_id'] <=> $b['question_id'];
        });

        $repeatWrongCount = 0;
        foreach ($repeatWrongCandidates as $cand) {
            if ($repeatWrongCount >= $allocation['repeat_wrong']) {
                break;
            }
            $qid = $cand['question_id'];
            if (! isset($selectedQids[$qid])) {
                $selectedQids[$qid] = true;
                $repeatWrongCount++;
                $chosenSamples[] = $this->formatSampleQuestion($cand['latest'], $cand['summary'], $optionsByQuestion);
            }
        }

        // 3. Nhóm first_time_correct (mục tiêu 3)
        $firstCorrectCandidates = array_filter(
            $questionStats,
            fn ($q) => $q['is_first_time_correct'] && ! isset($selectedQids[$q['question_id']])
        );
        usort($firstCorrectCandidates, function ($a, $b) {
            $timeA = $a['latest']['submitted_at'] ?? '';
            $timeB = $b['latest']['submitted_at'] ?? '';
            if ($timeA !== $timeB) {
                return strcmp($timeB, $timeA);
            }

            return $a['question_id'] <=> $b['question_id'];
        });

        $firstCorrectCount = 0;
        foreach ($firstCorrectCandidates as $cand) {
            if ($firstCorrectCount >= $allocation['first_time_correct']) {
                break;
            }
            $qid = $cand['question_id'];
            if (! isset($selectedQids[$qid])) {
                $selectedQids[$qid] = true;
                $firstCorrectCount++;
                $chosenSamples[] = $this->formatSampleQuestion($cand['first'], $cand['summary'], $optionsByQuestion);
            }
        }

        // 4. Nhóm improved (mục tiêu 1)
        $improvedCandidates = array_filter(
            $questionStats,
            fn ($q) => $q['is_improved'] && ! isset($selectedQids[$q['question_id']])
        );
        usort($improvedCandidates, function ($a, $b) {
            $timeA = $a['latest']['submitted_at'] ?? '';
            $timeB = $b['latest']['submitted_at'] ?? '';
            if ($timeA !== $timeB) {
                return strcmp($timeB, $timeA);
            }

            return $a['question_id'] <=> $b['question_id'];
        });

        $improvedCount = 0;
        foreach ($improvedCandidates as $cand) {
            if ($improvedCount >= $allocation['improved']) {
                break;
            }
            $qid = $cand['question_id'];
            if (! isset($selectedQids[$qid])) {
                $selectedQids[$qid] = true;
                $improvedCount++;
                $chosenSamples[] = $this->formatSampleQuestion($cand['latest'], $cand['summary'], $optionsByQuestion);
            }
        }

        // 5. Bổ sung từ các câu còn lại nếu chưa đủ tối đa 10 câu (ưu tiên có explanation, sau đó theo thời gian và ID)
        if (count($chosenSamples) < $maxPartLimit && count($selectedQids) < count($questionStats)) {
            $remaining = array_filter($questionStats, fn ($q) => ! isset($selectedQids[$q['question_id']]));
            usort($remaining, function ($a, $b) {
                if ($a['has_explanation'] !== $b['has_explanation']) {
                    return $b['has_explanation'] ? 1 : -1;
                }
                $timeA = $a['latest']['submitted_at'] ?? '';
                $timeB = $b['latest']['submitted_at'] ?? '';
                if ($timeA !== $timeB) {
                    return strcmp($timeB, $timeA);
                }

                return $a['question_id'] <=> $b['question_id'];
            });

            foreach ($remaining as $cand) {
                if (count($chosenSamples) >= $maxPartLimit) {
                    break;
                }
                $qid = $cand['question_id'];
                if (! isset($selectedQids[$qid])) {
                    $selectedQids[$qid] = true;
                    $chosenSamples[] = $this->formatSampleQuestion($cand['latest'], $cand['summary'], $optionsByQuestion);
                }
            }
        }

        return $chosenSamples;
    }

    /**
     * Định dạng đối tượng sample_question đúng chuẩn schema JSON.
     *
     * @param  array<string, mixed>  $encounter
     * @param  array{total: int, correct: int, wrong: int, unanswered: int}  $summary
     * @param  array<int, array{correct_label: ?string, options_map: array<string, string>}>  $optionsByQuestion
     * @return array<string, mixed>
     */
    protected function formatSampleQuestion(array $encounter, array $summary, array $optionsByQuestion): array
    {
        $qid = (int) $encounter['question_id'];
        $optionsMap = $optionsByQuestion[$qid]['options_map'] ?? [];

        return [
            'question_id' => $qid,
            'part' => (int) $encounter['part'],
            'question_set_id' => $encounter['question_set_id'] ? (int) $encounter['question_set_id'] : null,
            'difficulty' => $this->normalizeDifficulty($encounter['difficulty'] ?? null),
            'content' => (string) ($encounter['content'] ?? ''),
            'options' => $optionsMap,
            'selected_answer' => $encounter['selected_answer'],
            'correct_answer' => $encounter['correct_answer'],
            'is_correct' => (bool) $encounter['is_correct'],
            'explanation' => $encounter['explanation'],
            'encounter_number' => (int) $encounter['encounter_number'],
            'session_type' => (string) $encounter['session_type'],
            'unanswered' => (bool) $encounter['unanswered'],
            'encounter_summary' => [
                'total' => (int) $summary['total'],
                'correct' => (int) $summary['correct'],
                'wrong' => (int) $summary['wrong'],
                'unanswered' => (int) $summary['unanswered'],
            ],
        ];
    }

    /**
     * Tải danh sách Question Sets đại diện (chỉ văn bản stimulus_text và transcript, không chứa media).
     *
     * @param  array<int, int>  $selectedQuestionSetIds  Mảng [question_set_id => part_number]
     * @return list<array{question_set_id: int, part: int, transcript: ?string, stimulus_text: ?string}>
     */
    protected function loadQuestionSets(array $selectedQuestionSetIds): array
    {
        if (empty($selectedQuestionSetIds)) {
            return [];
        }

        $setIds = array_keys($selectedQuestionSetIds);
        $sets = QuestionSet::query()
            ->whereIn('question_set_id', $setIds)
            ->get();

        $result = [];
        foreach ($sets as $set) {
            $sid = (int) $set->question_set_id;
            $part = $selectedQuestionSetIds[$sid] ?? 1;

            $result[] = [
                'question_set_id' => $sid,
                'part' => $part,
                'transcript' => $this->sanitizeText($set->transcript),
                'stimulus_text' => $this->sanitizeText($set->stimulus_text),
            ];
        }

        // Sắp xếp ổn định theo part ASC, question_set_id ASC
        usort($result, function ($a, $b) {
            if ($a['part'] !== $b['part']) {
                return $a['part'] <=> $b['part'];
            }

            return $a['question_set_id'] <=> $b['question_set_id'];
        });

        return $result;
    }

    /**
     * Chuẩn hóa độ khó: chỉ chấp nhận giá trị hợp lệ, không tự gán mặc định nếu thiếu hoặc rỗng.
     */
    public function normalizeDifficulty(?string $difficulty): ?string
    {
        if ($difficulty === null) {
            return null;
        }

        $trimmed = strtoupper(trim($difficulty));
        if ($trimmed === '' || in_array($trimmed, ['UNKNOWN', 'NULL', 'NONE'], true)) {
            return null;
        }

        return $trimmed;
    }

    /**
     * Tạo mã nhận diện (fingerprint) SHA-256 từ tập hợp các lượt làm bài đã chuẩn hóa.
     *
     * @param  list<array<string, mixed>>  $processedResponses
     */
    public function generateDataFingerprint(array $processedResponses): string
    {
        if (empty($processedResponses)) {
            return hash('sha256', 'EMPTY_ANALYSIS_DATA');
        }

        $items = [];
        foreach ($processedResponses as $r) {
            $items[] = sprintf(
                '%d:%d:%s:%d:%s',
                $r['attempt_id'],
                $r['question_id'],
                $r['session_type'],
                $r['is_correct'] ? 1 : 0,
                (string) ($r['selected_answer'] ?? 'NULL')
            );
        }

        return hash('sha256', implode('|', $items));
    }

    /**
     * Xác định danh sách các Part cần ưu tiên cải thiện (M < 60 và đủ dữ liệu đánh giá).
     * Sắp xếp: M tăng dần, nếu bằng nhau ưu tiên độ tin cậy và Part tăng dần.
     *
     * @param  array<string, mixed>  $analysisInput  Kết quả từ buildAnalysisInput()
     * @return list<array<string, mixed>>
     */
    public function getPriorityImprovementParts(array $analysisInput): array
    {
        $threshold = (float) config('ai_analysis.limits.weakness_threshold', 60.0);
        $parts = $analysisInput['parts'] ?? [];

        $candidates = [];
        foreach ($parts as $p) {
            if ($p['mastery'] !== null && $p['mastery'] < $threshold) {
                $candidates[] = $p;
            }
        }

        $confRank = ['HIGH' => 3, 'MEDIUM' => 2, 'LOW' => 1, 'INSUFFICIENT' => 0, 'NO_DATA' => -1];

        usort($candidates, function ($a, $b) use ($confRank) {
            if ($a['mastery'] !== $b['mastery']) {
                return $a['mastery'] <=> $b['mastery'];
            }
            $rankA = $confRank[$a['confidence']] ?? 0;
            $rankB = $confRank[$b['confidence']] ?? 0;
            if ($rankA !== $rankB) {
                return $rankB <=> $rankA;
            }

            return $a['part'] <=> $b['part'];
        });

        return $candidates;
    }

    /**
     * Kiểm tra điều kiện yêu cầu phân tích lần đầu (Section 3 of spec).
     * Có ít nhất một PRACTICE_PART hoặc FULL_TEST L&R hợp lệ đã chấm, và ít nhất một Part đủ dữ liệu đánh giá (>= 5 câu).
     *
     * @return array{eligible: bool, reason: ?string}
     */
    public function checkFirstAnalysisEligibility(int $userId): array
    {
        $input = $this->buildAnalysisInput($userId);
        $sessionCounts = $input['overview']['session_counts'] ?? [];

        $hasTestOrPart = (($sessionCounts['PRACTICE_PART'] ?? 0) > 0) || (($sessionCounts['FULL_TEST'] ?? 0) > 0);
        if (! $hasTestOrPart) {
            return [
                'eligible' => false,
                'reason' => 'Cần hoàn thành ít nhất một bài Luyện từng phần (PRACTICE_PART) hoặc Thi thử (FULL_TEST) trước khi phân tích AI.',
            ];
        }

        $hasEvaluatedPart = false;
        foreach ($input['parts'] as $p) {
            if ($p['mastery'] !== null) {
                $hasEvaluatedPart = true;
                break;
            }
        }

        if (! $hasEvaluatedPart) {
            return [
                'eligible' => false,
                'reason' => 'Cần có ít nhất một Part hoàn thành tối thiểu 5 câu hỏi để đủ dữ liệu đánh giá độ thành thạo.',
            ];
        }

        return ['eligible' => true, 'reason' => null];
    }
}
