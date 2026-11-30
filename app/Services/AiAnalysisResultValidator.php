<?php

namespace App\Services;

class AiAnalysisResultValidator
{
    public const STATUS_PASSED = 'ANALYSIS_VALIDATION_PASSED';

    public const STATUS_FAILED = 'ANALYSIS_VALIDATION_FAILED';

    public const STATUS_INVALID_HANDOFF = 'INVALID_ANALYSIS_HANDOFF';

    /**
     * Kiểm tra tính toàn vẹn và hợp đồng cấu trúc của gói dữ liệu handoff trước khi validate nghiệp vụ chi tiết.
     *
     * @param  array<string, mixed>  $handoff
     * @return array{valid: bool, reason_code: string, message: string}
     */
    public function validateHandoff(array $handoff): array
    {
        // 1. Kiểm tra ai_result
        if (! isset($handoff['ai_result']) || ! is_array($handoff['ai_result'])) {
            return [
                'valid' => false,
                'reason_code' => self::STATUS_INVALID_HANDOFF,
                'message' => 'Dữ liệu kết quả AI (ai_result) bị thiếu hoặc không phải mảng.',
            ];
        }

        $aiResult = $handoff['ai_result'];
        $requiredAiFields = ['schema_version', 'summary', 'strengths', 'part_insights', 'weak_points', 'recommendations'];
        foreach ($requiredAiFields as $field) {
            if (! array_key_exists($field, $aiResult)) {
                return [
                    'valid' => false,
                    'reason_code' => self::STATUS_INVALID_HANDOFF,
                    'message' => "Trường bắt buộc '{$field}' trong ai_result bị thiếu.",
                ];
            }
        }

        $expectedSchemaVersion = (string) config('ai_analysis.schema_version', '1.0');
        if ((string) $aiResult['schema_version'] !== $expectedSchemaVersion) {
            return [
                'valid' => false,
                'reason_code' => self::STATUS_INVALID_HANDOFF,
                'message' => "Phiên bản schema '{$aiResult['schema_version']}' không khớp với phiên bản hệ thống '{$expectedSchemaVersion}'.",
            ];
        }

        // 2. Kiểm tra analysis_input
        if (! isset($handoff['analysis_input']) || ! is_array($handoff['analysis_input'])) {
            return [
                'valid' => false,
                'reason_code' => self::STATUS_INVALID_HANDOFF,
                'message' => 'Dữ liệu đầu vào phân tích (analysis_input) bị thiếu hoặc không phải mảng.',
            ];
        }

        $input = $handoff['analysis_input'];
        if (! isset($input['metadata']) || ! is_array($input['metadata'])
            || ! isset($input['parts']) || ! is_array($input['parts'])) {
            return [
                'valid' => false,
                'reason_code' => self::STATUS_INVALID_HANDOFF,
                'message' => 'Cấu trúc metadata hoặc parts trong analysis_input không hợp lệ.',
            ];
        }

        // Kiểm tra danh sách Parts trong analysis_input: đúng 7 Part, không trùng lặp
        $partNumbers = [];
        foreach ($input['parts'] as $p) {
            if (! isset($p['part']) || ! is_int($p['part']) || $p['part'] < 1 || $p['part'] > 7) {
                return [
                    'valid' => false,
                    'reason_code' => self::STATUS_INVALID_HANDOFF,
                    'message' => 'Part trong analysis_input có định danh không hợp lệ (phải từ 1 đến 7).',
                ];
            }
            if (in_array($p['part'], $partNumbers, true)) {
                return [
                    'valid' => false,
                    'reason_code' => self::STATUS_INVALID_HANDOFF,
                    'message' => "Part {$p['part']} bị trùng lặp trong analysis_input.",
                ];
            }
            $partNumbers[] = $p['part'];
        }

        // 3. Kiểm tra internal_metadata
        if (! isset($handoff['internal_metadata']) || ! is_array($handoff['internal_metadata'])) {
            return [
                'valid' => false,
                'reason_code' => self::STATUS_INVALID_HANDOFF,
                'message' => 'Dữ liệu internal_metadata bị thiếu hoặc không phải mảng.',
            ];
        }

        $internal = $handoff['internal_metadata'];
        if (! isset($internal['mock_test_attempt_ids']) || ! is_array($internal['mock_test_attempt_ids']) || ! array_is_list($internal['mock_test_attempt_ids'])
            || ! isset($internal['response_pair_keys']) || ! is_array($internal['response_pair_keys']) || ! array_is_list($internal['response_pair_keys'])
            || ! isset($internal['data_fingerprint']) || ! is_string($internal['data_fingerprint']) || preg_match('/^[a-f0-9]{64}$/i', $internal['data_fingerprint']) !== 1) {
            return [
                'valid' => false,
                'reason_code' => self::STATUS_INVALID_HANDOFF,
                'message' => 'Cấu trúc mock_test_attempt_ids, response_pair_keys hoặc data_fingerprint trong internal_metadata không hợp lệ.',
            ];
        }

        // 4. Kiểm tra snapshot_metadata
        if (! isset($handoff['snapshot_metadata']) || ! is_array($handoff['snapshot_metadata'])) {
            return [
                'valid' => false,
                'reason_code' => self::STATUS_INVALID_HANDOFF,
                'message' => 'Dữ liệu snapshot_metadata bị thiếu hoặc không phải mảng.',
            ];
        }

        $snapMeta = $handoff['snapshot_metadata'];
        if (! array_key_exists('anchor_attempt_id', $snapMeta)
            || ! isset($snapMeta['data_cutoff_at'])
            || ! isset($snapMeta['data_fingerprint']) || ! is_string($snapMeta['data_fingerprint'])
            || ! isset($snapMeta['model_name']) || ! is_string($snapMeta['model_name']) || trim($snapMeta['model_name']) === '') {
            return [
                'valid' => false,
                'reason_code' => self::STATUS_INVALID_HANDOFF,
                'message' => 'snapshot_metadata thiếu anchor_attempt_id, data_cutoff_at, data_fingerprint hoặc model_name.',
            ];
        }

        // 5. Kiểm tra tính nhất quán của data_fingerprint giữa 3 nguồn
        $inputFp = $input['metadata']['data_fingerprint'] ?? null;
        $internalFp = $internal['data_fingerprint'] ?? null;
        $snapFp = $snapMeta['data_fingerprint'] ?? null;

        if ($inputFp !== $internalFp || $internalFp !== $snapFp) {
            return [
                'valid' => false,
                'reason_code' => self::STATUS_INVALID_HANDOFF,
                'message' => 'data_fingerprint không nhất quán giữa analysis_input, internal_metadata và snapshot_metadata.',
            ];
        }

        // 6. Kiểm tra sent_question_ids
        if (! array_key_exists('sent_question_ids', $handoff)
            || ! is_array($handoff['sent_question_ids'])
            || ! array_is_list($handoff['sent_question_ids'])) {
            return [
                'valid' => false,
                'reason_code' => self::STATUS_INVALID_HANDOFF,
                'message' => 'sent_question_ids bị thiếu hoặc không phải mảng tuần tự.',
            ];
        }

        foreach ($handoff['sent_question_ids'] as $qid) {
            if (! is_int($qid) || $qid <= 0) {
                return [
                    'valid' => false,
                    'reason_code' => self::STATUS_INVALID_HANDOFF,
                    'message' => 'sent_question_ids chứa phần tử không phải số nguyên dương hợp lệ.',
                ];
            }
        }

        // 7. Xác nhận callback giữ quota đã được thực thi thành công
        if (! isset($handoff['quota']) || ! is_array($handoff['quota']) || ($handoff['quota']['allowed'] ?? false) !== true) {
            return [
                'valid' => false,
                'reason_code' => self::STATUS_INVALID_HANDOFF,
                'message' => 'Handoff thiếu bằng chứng về việc thực hiện giữ quota thành công trước khi gửi AI.',
            ];
        }

        return [
            'valid' => true,
            'reason_code' => self::STATUS_PASSED,
            'message' => 'Handoff hợp lệ.',
        ];
    }

    /**
     * Thực hiện kiểm tra nghiệp vụ chuyên sâu toàn bộ kết quả phân tích AI:
     * - Tính hợp lệ của Part (1..7) và Skill (LISTENING: 1..4, READING: 5..7).
     * - Điều kiện dữ liệu của Part (không đánh giá điểm yếu khi thiếu dữ liệu hoặc mastery >= 60).
     * - Danh mục weakness_code chuẩn từ config.
     * - Bằng chứng câu hỏi từ tập sent_question_ids thực tế.
     * - Phân biệt DETAILED và GENERAL (hạ cấp an toàn khi thiếu bằng chứng).
     * - Chuẩn hóa điểm mạnh, nhận xét và khuyến nghị.
     *
     * @param  array<string, mixed>  $handoff
     * @return array{
     *     valid: bool,
     *     reason_code: string,
     *     message: string,
     *     validated_data?: array{
     *         summary: string,
     *         strengths: list<array<string, mixed>>,
     *         part_insights: list<array<string, mixed>>,
     *         weak_points: list<array<string, mixed>>,
     *         recommendations: list<array<string, mixed>>
     *     },
     *     audit_log?: array<string, mixed>
     * }
     */
    public function validate(array $handoff): array
    {
        // 1. Kiểm tra cấu trúc hợp đồng handoff
        $contractCheck = $this->validateHandoff($handoff);
        if (! $contractCheck['valid']) {
            return [
                'valid' => false,
                'reason_code' => $contractCheck['reason_code'],
                'message' => $contractCheck['message'],
            ];
        }

        $aiResult = $handoff['ai_result'];
        $analysisInput = $handoff['analysis_input'];
        $sentQuestionIds = $handoff['sent_question_ids'];

        // 2. Xây dựng bảng tra cứu câu hỏi gửi thực tế từ sample_questions và sent_question_ids
        $sentQuestionIdSet = array_flip($sentQuestionIds);
        $allowedQuestions = [];
        $sampleQuestions = $analysisInput['sample_questions'] ?? [];
        foreach ($sampleQuestions as $sq) {
            $qid = $sq['question_id'] ?? null;
            if ($qid !== null && isset($sentQuestionIdSet[$qid])) {
                $allowedQuestions[$qid] = $sq;
            }
        }

        // 3. Xây dựng bảng tra cứu số liệu Backend theo Part (1..7)
        $partsByNumber = [];
        foreach ($analysisInput['parts'] as $p) {
            $partsByNumber[$p['part']] = $p;
        }

        $weaknessCatalog = config('ai_analysis.weakness_catalog', []);
        $weaknessThreshold = (float) config('ai_analysis.limits.weakness_threshold', 60.0);

        $auditLog = [
            'downgraded_weak_points' => [],
            'rejected_weak_points' => [],
            'rejected_strengths' => [],
            'rejected_recommendations' => [],
        ];

        // 4. Validate Strengths
        $validatedStrengths = $this->validateStrengths(
            $aiResult['strengths'] ?? [],
            $partsByNumber,
            $allowedQuestions,
            $auditLog
        );

        // 5. Validate Part Insights
        $validatedPartInsights = $this->validatePartInsights(
            $aiResult['part_insights'] ?? [],
            $partsByNumber
        );

        // 6. Validate Weak Points
        $validatedWeakPoints = $this->validateWeakPoints(
            $aiResult['weak_points'] ?? [],
            $partsByNumber,
            $allowedQuestions,
            $weaknessCatalog,
            $weaknessThreshold,
            $auditLog
        );

        // 7. Validate Recommendations
        $validatedRecommendations = $this->validateRecommendations(
            $aiResult['recommendations'] ?? [],
            $validatedWeakPoints,
            $partsByNumber,
            $weaknessCatalog,
            $auditLog
        );

        // 8. Validate & Chuẩn hóa Summary
        $summary = $this->sanitizeText($aiResult['summary'] ?? null);
        if ($summary === null || trim($summary) === '') {
            $summary = 'Tổng quan năng lực TOEIC Listening và Reading dựa trên kết quả luyện tập và thi thử gần nhất.';
        }

        return [
            'valid' => true,
            'reason_code' => self::STATUS_PASSED,
            'message' => 'Kết quả phân tích AI đã vượt qua kiểm tra nghiệp vụ thành công.',
            'validated_data' => [
                'summary' => $summary,
                'strengths' => $validatedStrengths,
                'part_insights' => $validatedPartInsights,
                'weak_points' => $validatedWeakPoints,
                'recommendations' => $validatedRecommendations,
            ],
            'audit_log' => $auditLog,
        ];
    }

    /**
     * Xác định Skill tương ứng với Part theo quy tắc chuẩn TOEIC Listening & Reading.
     */
    public function getExpectedSkillForPart(int $part): ?string
    {
        if ($part >= 1 && $part <= 4) {
            return 'LISTENING';
        }
        if ($part >= 5 && $part <= 7) {
            return 'READING';
        }

        return null;
    }

    /**
     * Validate danh sách strengths.
     *
     * @param  list<array<string, mixed>>  $rawStrengths
     * @param  array<int, array<string, mixed>>  $partsByNumber
     * @param  array<int, array<string, mixed>>  $allowedQuestions
     * @param  array<string, mixed>  $auditLog
     * @return list<array<string, mixed>>
     */
    protected function validateStrengths(
        array $rawStrengths,
        array $partsByNumber,
        array $allowedQuestions,
        array &$auditLog
    ): array {
        $validated = [];

        foreach ($rawStrengths as $item) {
            if (! is_array($item)) {
                continue;
            }

            $part = $item['part'] ?? null;
            $skillCode = $item['skill_code'] ?? null;
            $title = $this->sanitizeText($item['title'] ?? null);
            $description = $this->sanitizeText($item['description'] ?? null);

            // Kiểm tra Part và Skill
            if (! is_int($part) || $part < 1 || $part > 7) {
                $auditLog['rejected_strengths'][] = ['item' => $item, 'reason' => 'Part ngoài phạm vi 1-7.'];

                continue;
            }

            $expectedSkill = $this->getExpectedSkillForPart($part);
            if ($skillCode !== $expectedSkill) {
                $auditLog['rejected_strengths'][] = ['item' => $item, 'reason' => "Skill {$skillCode} không khớp với Part {$part}."];

                continue;
            }

            // Kiểm tra điều kiện dữ liệu của Part từ Backend
            $partData = $partsByNumber[$part] ?? null;
            if ($partData === null || $partData['mastery'] === null || in_array($partData['confidence'], ['NO_DATA', 'INSUFFICIENT'], true)) {
                $auditLog['rejected_strengths'][] = ['item' => $item, 'reason' => "Part {$part} chưa đủ dữ liệu đánh giá điểm mạnh."];

                continue;
            }

            // Validate bằng chứng câu hỏi (phải đúng trong tập đã gửi và là câu trả lời đúng)
            $rawEvidence = $item['evidence_question_ids'] ?? [];
            $validEvidenceIds = [];
            if (is_array($rawEvidence)) {
                foreach ($rawEvidence as $qid) {
                    if (is_int($qid) && isset($allowedQuestions[$qid])) {
                        $q = $allowedQuestions[$qid];
                        if (($q['part'] ?? null) === $part && ($q['is_correct'] ?? false) === true) {
                            $validEvidenceIds[] = $qid;
                        }
                    }
                }
            }
            $validEvidenceIds = array_values(array_unique($validEvidenceIds));

            $validated[] = [
                'skill_code' => $expectedSkill,
                'part' => $part,
                'title' => $title ?? "Điểm mạnh Part {$part}",
                'description' => $description ?? "Nắm vững kỹ năng ở Part {$part}.",
                'evidence_question_ids' => $validEvidenceIds,
            ];
        }

        return $validated;
    }

    /**
     * Validate danh sách part_insights.
     *
     * @param  list<array<string, mixed>>  $rawInsights
     * @param  array<int, array<string, mixed>>  $partsByNumber
     * @return list<array<string, mixed>>
     */
    protected function validatePartInsights(array $rawInsights, array $partsByNumber): array
    {
        $validated = [];
        $seenParts = [];

        foreach ($rawInsights as $item) {
            if (! is_array($item)) {
                continue;
            }

            $part = $item['part'] ?? null;
            if (! is_int($part) || $part < 1 || $part > 7) {
                continue;
            }

            // Tránh nhận xét trùng lặp trên cùng Part
            if (isset($seenParts[$part])) {
                continue;
            }

            $partData = $partsByNumber[$part] ?? null;
            if ($partData === null) {
                continue;
            }

            $level = in_array($item['analysis_level'] ?? null, ['DETAILED', 'GENERAL'], true)
                ? $item['analysis_level']
                : 'GENERAL';

            $comment = $this->sanitizeText($item['comment'] ?? null);
            if ($comment === null || trim($comment) === '') {
                continue;
            }

            // Nếu Part thiếu dữ liệu, đảm bảo nhận xét không khẳng định năng lực mâu thuẫn
            if (in_array($partData['confidence'], ['NO_DATA', 'INSUFFICIENT'], true)) {
                $comment = "Part {$part} chưa đủ dữ liệu câu hỏi để đánh giá chi tiết.";
                $level = 'GENERAL';
            }

            $seenParts[$part] = true;
            $validated[] = [
                'part' => $part,
                'analysis_level' => $level,
                'comment' => $comment,
            ];
        }

        return $validated;
    }

    /**
     * Validate danh sách weak_points.
     *
     * @param  list<array<string, mixed>>  $rawWeakPoints
     * @param  array<int, array<string, mixed>>  $partsByNumber
     * @param  array<int, array<string, mixed>>  $allowedQuestions
     * @param  array<int, array<string, string>>  $weaknessCatalog
     * @param  array<string, mixed>  $auditLog
     * @return list<array<string, mixed>>
     */
    protected function validateWeakPoints(
        array $rawWeakPoints,
        array $partsByNumber,
        array $allowedQuestions,
        array $weaknessCatalog,
        float $weaknessThreshold,
        array &$auditLog
    ): array {
        $validated = [];

        foreach ($rawWeakPoints as $item) {
            if (! is_array($item)) {
                continue;
            }

            $part = $item['part'] ?? null;
            $skillCode = $item['skill_code'] ?? null;
            $weaknessCode = $item['weakness_code'] ?? null;

            // 1. Kiểm tra Part 1..7
            if (! is_int($part) || $part < 1 || $part > 7) {
                $auditLog['rejected_weak_points'][] = ['item' => $item, 'reason' => 'Part ngoài phạm vi 1-7.'];

                continue;
            }

            // 2. Kiểm tra Skill tương ứng với Part
            $expectedSkill = $this->getExpectedSkillForPart($part);
            if ($skillCode !== $expectedSkill) {
                $auditLog['rejected_weak_points'][] = ['item' => $item, 'reason' => "Skill {$skillCode} không khớp với Part {$part}."];

                continue;
            }

            // 3. Kiểm tra điều kiện dữ liệu của Part từ Backend
            $partData = $partsByNumber[$part] ?? null;
            if ($partData === null || $partData['mastery'] === null || in_array($partData['confidence'], ['NO_DATA', 'INSUFFICIENT'], true)) {
                $auditLog['rejected_weak_points'][] = ['item' => $item, 'reason' => "Part {$part} chưa đủ dữ liệu đánh giá điểm yếu."];

                continue;
            }

            // 4. Kiểm tra ngưỡng độ thành thạo (chỉ Part có mastery < threshold mới là ứng viên điểm yếu)
            if ($partData['mastery'] >= $weaknessThreshold) {
                $auditLog['rejected_weak_points'][] = [
                    'item' => $item,
                    'reason' => "Part {$part} có mastery = {$partData['mastery']} >= {$weaknessThreshold}, không thể coi là điểm yếu.",
                ];

                continue;
            }

            // 5. Kiểm tra weakness_code trong danh mục chuẩn của Part
            $partCatalog = $weaknessCatalog[$part] ?? [];
            if (! is_string($weaknessCode) || ! isset($partCatalog[$weaknessCode])) {
                $auditLog['rejected_weak_points'][] = [
                    'item' => $item,
                    'reason' => "Mã điểm yếu '{$weaknessCode}' không tồn tại trong danh mục chuẩn của Part {$part}.",
                ];

                continue;
            }

            // 6. Validate bằng chứng câu hỏi (evidence_question_ids)
            $rawEvidence = $item['evidence_question_ids'] ?? [];
            $validWrongQuestionIds = [];
            if (is_array($rawEvidence)) {
                foreach ($rawEvidence as $qid) {
                    if (is_int($qid) && isset($allowedQuestions[$qid])) {
                        $q = $allowedQuestions[$qid];
                        // Bằng chứng sai thực tế: đúng Part, is_correct = false, unanswered = false
                        if (($q['part'] ?? null) === $part
                            && ($q['is_correct'] ?? false) === false
                            && ($q['unanswered'] ?? false) === false) {
                            $validWrongQuestionIds[] = $qid;
                        }
                    }
                }
            }
            $validWrongQuestionIds = array_values(array_unique($validWrongQuestionIds));

            $requestedLevel = ($item['analysis_level'] ?? null) === 'DETAILED' ? 'DETAILED' : 'GENERAL';
            $isSpecificCode = ($weaknessCode !== "P{$part}_GENERAL");

            // 7. Quy tắc phân biệt DETAILED và GENERAL:
            // DETAILED cần ít nhất 2 câu hỏi sai thực tế khác nhau và mã chuyên sâu.
            if ($requestedLevel === 'DETAILED' && $isSpecificCode && count($validWrongQuestionIds) >= 2) {
                // Đủ điều kiện DETAILED
                $finalLevel = 'DETAILED';
                $finalCode = $weaknessCode;
                $finalTitle = $partCatalog[$weaknessCode];
                $finalEvidence = $validWrongQuestionIds;
                $finalReason = $this->sanitizeText($item['reason'] ?? null)
                    ?? "Gặp khó khăn ở dạng kiến thức {$finalTitle} (có bằng chứng từ ".count($validWrongQuestionIds).' câu hỏi sai).';
            } else {
                // Không đủ điều kiện DETAILED -> Hạ cấp an toàn xuống GENERAL theo Section 14
                $finalLevel = 'GENERAL';
                $finalCode = "P{$part}_GENERAL";
                $finalTitle = $partCatalog["P{$part}_GENERAL"] ?? "Tổng quan Part {$part}";
                $finalEvidence = [];
                $finalReason = "Kết quả Part {$part} còn thấp (độ thành thạo {$partData['mastery']}%), cần củng cố tổng quan kỹ năng làm bài.";

                if ($requestedLevel === 'DETAILED') {
                    $auditLog['downgraded_weak_points'][] = [
                        'original_code' => $weaknessCode,
                        'part' => $part,
                        'reason' => 'Không đủ tối thiểu 2 câu hỏi sai thực tế khác nhau làm bằng chứng; hạ xuống GENERAL.',
                    ];
                }
            }

            $confidence = in_array($item['confidence'] ?? null, ['LOW', 'MEDIUM', 'HIGH'], true)
                ? $item['confidence']
                : 'MEDIUM';

            $validated[] = [
                'skill_code' => $expectedSkill,
                'part' => $part,
                'weakness_code' => $finalCode,
                'title' => $finalTitle,
                'reason' => $finalReason,
                'analysis_level' => $finalLevel,
                'part_mastery' => (float) $partData['mastery'],
                'category_mastery' => null, // Backend chưa có công thức category, bắt buộc null
                'evidence_question_ids' => $finalEvidence,
                'confidence' => $confidence,
            ];
        }

        return $validated;
    }

    /**
     * Validate danh sách recommendations.
     *
     * @param  list<array<string, mixed>>  $rawRecommendations
     * @param  list<array<string, mixed>>  $validatedWeakPoints
     * @param  array<int, array<string, mixed>>  $partsByNumber
     * @param  array<int, array<string, string>>  $weaknessCatalog
     * @param  array<string, mixed>  $auditLog
     * @return list<array<string, mixed>>
     */
    protected function validateRecommendations(
        array $rawRecommendations,
        array $validatedWeakPoints,
        array $partsByNumber,
        array $weaknessCatalog,
        array &$auditLog
    ): array {
        $validated = [];

        // Lập bản đồ mã điểm yếu đã được chấp nhận theo Part
        $acceptedWeaknessByPart = [];
        foreach ($validatedWeakPoints as $wp) {
            $acceptedWeaknessByPart[$wp['part']] = $wp['weakness_code'];
        }

        $seenParts = [];

        foreach ($rawRecommendations as $item) {
            if (! is_array($item)) {
                continue;
            }

            $part = $item['part'] ?? null;
            $skillCode = $item['skill_code'] ?? null;
            $weaknessCode = $item['weakness_code'] ?? null;

            if (! is_int($part) || $part < 1 || $part > 7) {
                $auditLog['rejected_recommendations'][] = ['item' => $item, 'reason' => 'Part ngoài phạm vi 1-7.'];

                continue;
            }

            $expectedSkill = $this->getExpectedSkillForPart($part);
            if ($skillCode !== $expectedSkill) {
                $auditLog['rejected_recommendations'][] = ['item' => $item, 'reason' => "Skill {$skillCode} không khớp với Part {$part}."];

                continue;
            }

            // Tránh nhiều recommendation trên cùng một Part
            if (isset($seenParts[$part])) {
                continue;
            }

            // Kiểm tra liên kết điểm yếu:
            // Nếu Part có điểm yếu được chấp nhận, dùng mã điểm yếu đã được chuẩn hóa
            $finalWeaknessCode = null;
            if (isset($acceptedWeaknessByPart[$part])) {
                $finalWeaknessCode = $acceptedWeaknessByPart[$part];
            } else {
                // Nếu người dùng không có điểm yếu ở Part này: chỉ chấp nhận nếu là khuyến nghị củng cố cho Part đủ dữ liệu
                $partData = $partsByNumber[$part] ?? null;
                if ($partData === null || $partData['mastery'] === null || in_array($partData['confidence'], ['NO_DATA', 'INSUFFICIENT'], true)) {
                    $auditLog['rejected_recommendations'][] = ['item' => $item, 'reason' => "Part {$part} thiếu dữ liệu để đưa ra khuyến nghị."];

                    continue;
                }
                // Nếu toàn bộ người dùng không có điểm yếu nào, cho phép khuyến nghị củng cố Part tổng quát
                if (empty($validatedWeakPoints)) {
                    $finalWeaknessCode = "P{$part}_GENERAL";
                } else {
                    $auditLog['rejected_recommendations'][] = ['item' => $item, 'reason' => "Part {$part} không thuộc nhóm điểm yếu cần cải thiện."];

                    continue;
                }
            }

            // Validate recommended_count (chọn số câu khả thi trong flow luyện tập)
            $count = $item['recommended_count'] ?? 10;
            if (! is_int($count) || $count <= 0) {
                $count = 10;
            }
            if ($count > 30) {
                $count = 30; // Giới hạn số câu gợi ý tối đa một lượt
            }

            $suggestion = $this->sanitizeText($item['suggestion'] ?? null);
            if ($suggestion === null || trim($suggestion) === '') {
                $suggestion = "Luyện tập thêm Part {$part} để củng cố năng lực làm bài.";
            }

            $seenParts[$part] = true;
            $validated[] = [
                'skill_code' => $expectedSkill,
                'part' => $part,
                'weakness_code' => $finalWeaknessCode,
                'suggestion' => $suggestion,
                'recommended_count' => $count,
                'action' => 'PRACTICE_PART_SELECT',
            ];
        }

        return $validated;
    }

    /**
     * Làm sạch chuỗi văn bản, loại bỏ thẻ HTML, code fence hoặc ký tự nguy hiểm.
     */
    public function sanitizeText(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        $noScript = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $text) ?? $text;
        $noStyle = preg_replace('/<style\b[^>]*>(.*?)<\/style>/is', '', $noScript) ?? $noScript;
        $cleaned = strip_tags($noStyle);
        $cleaned = trim(preg_replace('/\s+/', ' ', $cleaned) ?? '');

        return $cleaned !== '' ? $cleaned : null;
    }
}
