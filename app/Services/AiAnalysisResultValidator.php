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

        // Kiểm tra danh sách Parts trong analysis_input: bắt buộc đúng 7 Part, đủ từ 1 đến 7, không thiếu, không trùng
        if (count($input['parts']) !== 7) {
            return [
                'valid' => false,
                'reason_code' => self::STATUS_INVALID_HANDOFF,
                'message' => 'analysis_input.parts phải có đúng 7 Part (Part 1 đến 7).',
            ];
        }

        $partNumbers = [];
        $validConfidenceCodes = ['NO_DATA', 'INSUFFICIENT', 'LOW', 'MEDIUM', 'HIGH'];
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

            // Kiểm tra các trường thống kê bắt buộc
            $requiredStatInts = ['total_responses', 'unique_questions', 'correct', 'wrong', 'unanswered'];
            foreach ($requiredStatInts as $statKey) {
                if (! isset($p[$statKey]) || ! is_int($p[$statKey]) || $p[$statKey] < 0) {
                    return [
                        'valid' => false,
                        'reason_code' => self::STATUS_INVALID_HANDOFF,
                        'message' => "Trường thống kê '{$statKey}' của Part {$p['part']} không phải số nguyên không âm hợp lệ.",
                    ];
                }
            }

            // Kiểm tra mastery (0..100 hoặc null)
            $mastery = $p['mastery'] ?? null;
            if ($mastery !== null && (! is_numeric($mastery) || (float) $mastery < 0.0 || (float) $mastery > 100.0)) {
                return [
                    'valid' => false,
                    'reason_code' => self::STATUS_INVALID_HANDOFF,
                    'message' => "Độ thành thạo (mastery) của Part {$p['part']} không hợp lệ (phải từ 0 đến 100 hoặc null).",
                ];
            }

            // Kiểm tra skill_code khớp với Part
            $expectedSkill = $this->getExpectedSkillForPart($p['part']);
            if (($p['skill_code'] ?? null) !== $expectedSkill) {
                return [
                    'valid' => false,
                    'reason_code' => self::STATUS_INVALID_HANDOFF,
                    'message' => "skill_code của Part {$p['part']} không khớp với phạm vi {$expectedSkill}.",
                ];
            }

            // Kiểm tra confidence
            $conf = $p['confidence'] ?? null;
            if (! is_string($conf) || ! in_array($conf, $validConfidenceCodes, true)) {
                return [
                    'valid' => false,
                    'reason_code' => self::STATUS_INVALID_HANDOFF,
                    'message' => "Độ tin cậy (confidence) của Part {$p['part']} không hợp lệ.",
                ];
            }

            // Part thiếu dữ liệu không được gán mastery bằng số
            if (in_array($conf, ['NO_DATA', 'INSUFFICIENT'], true) && $mastery !== null) {
                return [
                    'valid' => false,
                    'reason_code' => self::STATUS_INVALID_HANDOFF,
                    'message' => "Part {$p['part']} có confidence {$conf} thì mastery phải là null, không được gán giá trị số.",
                ];
            }
        }

        // Đảm bảo đủ tất cả các Part 1..7
        for ($chkPart = 1; $chkPart <= 7; $chkPart++) {
            if (! in_array($chkPart, $partNumbers, true)) {
                return [
                    'valid' => false,
                    'reason_code' => self::STATUS_INVALID_HANDOFF,
                    'message' => "analysis_input bị thiếu Part {$chkPart}.",
                ];
            }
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

        foreach ($internal['mock_test_attempt_ids'] as $mId) {
            if (! is_int($mId) || $mId <= 0) {
                return [
                    'valid' => false,
                    'reason_code' => self::STATUS_INVALID_HANDOFF,
                    'message' => 'mock_test_attempt_ids chứa phần tử không phải số nguyên dương hợp lệ.',
                ];
            }
        }

        foreach ($internal['response_pair_keys'] as $pairKey) {
            if (! is_string($pairKey) || preg_match('/^[1-9]\d*_[1-9]\d*$/', $pairKey) !== 1) {
                return [
                    'valid' => false,
                    'reason_code' => self::STATUS_INVALID_HANDOFF,
                    'message' => 'response_pair_keys chứa phần tử không đúng định dạng attempt_id_question_id.',
                ];
            }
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
        $inputAnchor = $input['metadata']['anchor_attempt_id'] ?? null;
        $snapAnchor = $snapMeta['anchor_attempt_id'] ?? null;

        if (! is_int($snapAnchor) || $snapAnchor <= 0 || $snapAnchor !== $inputAnchor) {
            return [
                'valid' => false,
                'reason_code' => self::STATUS_INVALID_HANDOFF,
                'message' => 'anchor_attempt_id trong snapshot_metadata không hợp lệ hoặc không nhất quán với analysis_input.',
            ];
        }

        if (! isset($snapMeta['data_cutoff_at']) || $snapMeta['data_cutoff_at'] !== ($input['metadata']['data_cutoff_at'] ?? null)) {
            return [
                'valid' => false,
                'reason_code' => self::STATUS_INVALID_HANDOFF,
                'message' => 'data_cutoff_at trong snapshot_metadata không nhất quán với analysis_input.',
            ];
        }

        if (! isset($snapMeta['data_fingerprint']) || ! is_string($snapMeta['data_fingerprint'])
            || ! isset($snapMeta['model_name']) || ! is_string($snapMeta['model_name']) || trim($snapMeta['model_name']) === '') {
            return [
                'valid' => false,
                'reason_code' => self::STATUS_INVALID_HANDOFF,
                'message' => 'snapshot_metadata thiếu data_fingerprint hoặc model_name không hợp lệ.',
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

        $sentQids = $handoff['sent_question_ids'];
        if (count($sentQids) !== count(array_unique($sentQids))) {
            return [
                'valid' => false,
                'reason_code' => self::STATUS_INVALID_HANDOFF,
                'message' => 'sent_question_ids chứa các ID bị trùng lặp.',
            ];
        }

        $sampleQids = array_flip(array_column($input['sample_questions'] ?? [], 'question_id'));
        foreach ($sentQids as $qid) {
            if (! is_int($qid) || $qid <= 0) {
                return [
                    'valid' => false,
                    'reason_code' => self::STATUS_INVALID_HANDOFF,
                    'message' => 'sent_question_ids chứa phần tử không phải số nguyên dương hợp lệ.',
                ];
            }
            if (! isset($sampleQids[$qid])) {
                return [
                    'valid' => false,
                    'reason_code' => self::STATUS_INVALID_HANDOFF,
                    'message' => "sent_question_ids chứa question_id {$qid} không tồn tại trong sample_questions.",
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
     * Thực hiện kiểm tra nghiệp vụ chuyên sâu toàn bộ kết quả phân tích AI.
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
            'backend_added_weak_points' => [],
            'rejected_strengths' => [],
            'rejected_recommendations' => [],
        ];

        // 4. Validate Strengths
        $validatedStrengths = $this->validateStrengths(
            $aiResult['strengths'] ?? [],
            $partsByNumber,
            $allowedQuestions,
            $weaknessThreshold,
            $auditLog
        );

        // 5. Validate Weak Points (chạy trước part_insights để đối chiếu nhận định chi tiết và hạ cấp)
        $validatedWeakPoints = $this->validateWeakPoints(
            $aiResult['weak_points'] ?? [],
            $partsByNumber,
            $allowedQuestions,
            $weaknessCatalog,
            $weaknessThreshold,
            $auditLog
        );

        // 6. Validate Part Insights (đối chiếu với weak_points đã xác thực và số liệu Backend)
        $validatedPartInsights = $this->validatePartInsights(
            $aiResult['part_insights'] ?? [],
            $partsByNumber,
            $validatedWeakPoints,
            $weaknessThreshold
        );

        // 7. Validate Recommendations (đồng bộ với weak_points cuối cùng)
        $validatedRecommendations = $this->validateRecommendations(
            $aiResult['recommendations'] ?? [],
            $validatedWeakPoints,
            $partsByNumber,
            $weaknessCatalog,
            $auditLog
        );

        // 8. Chuẩn hóa Summary dựa trên số liệu Backend an toàn
        $summary = $this->buildSafeSummary(
            $aiResult['summary'] ?? null,
            $partsByNumber,
            $weaknessThreshold
        );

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
        float $weaknessThreshold,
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

            // Phần bổ sung Section 7: Part có mastery < threshold (yếu) không được công nhận là điểm mạnh tổng thể
            if ((float) $partData['mastery'] < $weaknessThreshold) {
                $auditLog['rejected_strengths'][] = [
                    'item' => $item,
                    'reason' => "Part {$part} có mastery = {$partData['mastery']} < {$weaknessThreshold}, không thể công nhận là điểm mạnh.",
                ];

                continue;
            }

            // Validate bằng chứng câu hỏi (phải đúng trong tập đã gửi và là câu trả lời đúng, không bỏ trống)
            $rawEvidence = $item['evidence_question_ids'] ?? [];
            $validEvidenceIds = [];
            if (is_array($rawEvidence)) {
                foreach ($rawEvidence as $qid) {
                    if (is_int($qid) && isset($allowedQuestions[$qid])) {
                        $q = $allowedQuestions[$qid];
                        if (($q['part'] ?? null) === $part
                            && ($q['is_correct'] ?? false) === true
                            && ($q['unanswered'] ?? false) === false) {
                            $validEvidenceIds[] = $qid;
                        }
                    }
                }
            }
            $validEvidenceIds = array_values(array_unique($validEvidenceIds));

            // Nếu không có bằng chứng câu trả lời đúng hợp lệ, loại bỏ nhận định điểm mạnh chi tiết
            if (empty($validEvidenceIds)) {
                $auditLog['rejected_strengths'][] = [
                    'item' => $item,
                    'reason' => "Nhận định điểm mạnh Part {$part} không có bằng chứng câu trả lời đúng hợp lệ.",
                ];

                continue;
            }

            $validated[] = [
                'skill_code' => $expectedSkill,
                'part' => $part,
                'title' => $title ?? "Điểm mạnh Part {$part}",
                'description' => $description ?? "Có kết quả làm bài tốt ở các câu hỏi thực hành của Part {$part}.",
                'evidence_question_ids' => $validEvidenceIds,
            ];
        }

        return $validated;
    }

    /**
     * Validate danh sách part_insights dựa trên số liệu Backend và weak_points đã xác thực.
     *
     * @param  list<array<string, mixed>>  $rawInsights
     * @param  array<int, array<string, mixed>>  $partsByNumber
     * @param  list<array<string, mixed>>  $validatedWeakPoints
     * @return list<array<string, mixed>>
     */
    protected function validatePartInsights(
        array $rawInsights,
        array $partsByNumber,
        array $validatedWeakPoints,
        float $weaknessThreshold
    ): array {
        // Ánh xạ điểm yếu theo Part (ưu tiên điểm yếu DETAILED nếu có)
        $weakPointsByPart = [];
        foreach ($validatedWeakPoints as $wp) {
            $p = $wp['part'] ?? null;
            if (! is_int($p)) {
                continue;
            }
            if (! isset($weakPointsByPart[$p]) || ($wp['analysis_level'] ?? '') === 'DETAILED') {
                $weakPointsByPart[$p] = $wp;
            }
        }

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

            if (isset($seenParts[$part])) {
                continue;
            }

            $partData = $partsByNumber[$part] ?? null;
            if ($partData === null) {
                continue;
            }

            $seenParts[$part] = true;
            $mastery = $partData['mastery'] !== null ? (float) $partData['mastery'] : null;

            // 1. Part chưa đủ dữ liệu hoặc không có điểm số: thông báo trung tính chưa đủ dữ liệu
            if ($mastery === null || in_array($partData['confidence'], ['NO_DATA', 'INSUFFICIENT'], true)) {
                $validated[] = [
                    'part' => $part,
                    'analysis_level' => 'GENERAL',
                    'comment' => "Part {$part} chưa đủ dữ liệu câu hỏi để đánh giá chi tiết.",
                ];

                continue;
            }

            // 2. Part có mastery dưới 60: nhận xét cần củng cố hoặc cải thiện
            if ($mastery < $weaknessThreshold) {
                $wp = $weakPointsByPart[$part] ?? null;
                // Nếu có điểm yếu đại diện DETAILED đã vượt qua validate và không bị hạ cấp
                if ($wp !== null && ($wp['analysis_level'] ?? '') === 'DETAILED') {
                    $wpTitle = $wp['title'] ?? 'kỹ năng làm bài';
                    $validated[] = [
                        'part' => $part,
                        'analysis_level' => 'DETAILED',
                        'comment' => "Part {$part} gặp khó khăn ở dạng kiến thức {$wpTitle} (độ thành thạo {$mastery}%), cần tập trung cải thiện.",
                    ];
                } else {
                    // Nếu là GENERAL, bị hạ cấp, hoặc không có điểm yếu chi tiết xác thực
                    $validated[] = [
                        'part' => $part,
                        'analysis_level' => 'GENERAL',
                        'comment' => "Part {$part} có kết quả còn thấp (độ thành thạo {$mastery}%), cần củng cố kỹ năng làm bài.",
                    ];
                }

                continue;
            }

            // 3. Part có mastery từ 60 trở lên: nhận xét trung tính theo mastery_level thực tế
            $masteryLevel = $partData['mastery_level'] ?? '';
            $levelLabel = match ($masteryLevel) {
                'EXCELLENT', 'Xuất sắc' => 'Tốt',
                'GOOD', 'Khá' => 'Khá',
                default => 'Trung bình',
            };

            $validated[] = [
                'part' => $part,
                'analysis_level' => 'GENERAL',
                'comment' => "Part {$part} đạt mức độ thành thạo {$levelLabel} (độ thành thạo {$mastery}%).",
            ];
        }

        return $validated;
    }

    /**
     * Validate danh sách weak_points và bổ sung GENERAL cho các Part yếu bị AI bỏ sót (Section 4).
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
            if ((float) $partData['mastery'] >= $weaknessThreshold) {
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
            if ($requestedLevel === 'DETAILED' && $isSpecificCode && count($validWrongQuestionIds) >= 2) {
                $finalLevel = 'DETAILED';
                $finalCode = $weaknessCode;
                $finalTitle = $partCatalog[$weaknessCode];
                $finalEvidence = $validWrongQuestionIds;
                $finalReason = $this->sanitizeText($item['reason'] ?? null)
                    ?? "Gặp khó khăn ở dạng kiến thức {$finalTitle} (có bằng chứng từ ".count($validWrongQuestionIds).' câu hỏi sai).';
                $confidence = in_array($item['confidence'] ?? null, ['LOW', 'MEDIUM', 'HIGH'], true)
                    ? $item['confidence']
                    : 'MEDIUM';
            } else {
                // Hạ cấp an toàn xuống GENERAL
                $finalLevel = 'GENERAL';
                $finalCode = "P{$part}_GENERAL";
                $finalTitle = $partCatalog["P{$part}_GENERAL"] ?? "Tổng quan Part {$part}";
                $finalEvidence = [];
                $finalReason = "Kết quả Part {$part} còn thấp (độ thành thạo {$partData['mastery']}%), cần củng cố tổng quan kỹ năng làm bài.";
                $confidence = null; // Hạ cấp xuống GENERAL do Backend kiểm soát, không giữ confidence cao của chẩn đoán chi tiết

                if ($requestedLevel === 'DETAILED') {
                    $auditLog['downgraded_weak_points'][] = [
                        'original_code' => $weaknessCode,
                        'part' => $part,
                        'reason' => 'Không đủ tối thiểu 2 câu hỏi sai thực tế khác nhau làm bằng chứng; hạ xuống GENERAL.',
                    ];
                }
            }

            $validated[] = [
                'skill_code' => $expectedSkill,
                'part' => $part,
                'weakness_code' => $finalCode,
                'title' => $finalTitle,
                'reason' => $finalReason,
                'analysis_level' => $finalLevel,
                'part_mastery' => (float) $partData['mastery'],
                'category_mastery' => null,
                'evidence_question_ids' => $finalEvidence,
                'confidence' => $confidence,
            ];
        }

        // Section 4: Tự động bổ sung nhận định GENERAL cho các Part thực sự yếu mà AI bỏ sót
        $evaluatedWeakParts = [];
        foreach ($partsByNumber as $pNum => $pData) {
            if ($pData['mastery'] !== null
                && (float) $pData['mastery'] < $weaknessThreshold
                && ! in_array($pData['confidence'], ['NO_DATA', 'INSUFFICIENT'], true)) {
                $evaluatedWeakParts[] = $pNum;
            }
        }

        $validatedParts = array_column($validated, 'part');
        foreach ($evaluatedWeakParts as $weakPartNum) {
            if (! in_array($weakPartNum, $validatedParts, true)) {
                $pData = $partsByNumber[$weakPartNum];
                $expectedSkill = $this->getExpectedSkillForPart($weakPartNum);
                $partTitle = $weaknessCatalog[$weakPartNum]["P{$weakPartNum}_GENERAL"] ?? "Tổng quan Part {$weakPartNum}";

                $validated[] = [
                    'skill_code' => $expectedSkill,
                    'part' => $weakPartNum,
                    'weakness_code' => "P{$weakPartNum}_GENERAL",
                    'title' => $partTitle,
                    'reason' => "Kết quả Part {$weakPartNum} còn thấp (độ thành thạo {$pData['mastery']}%), cần củng cố kỹ năng làm bài.",
                    'analysis_level' => 'GENERAL',
                    'part_mastery' => (float) $pData['mastery'],
                    'category_mastery' => null,
                    'evidence_question_ids' => [],
                    'confidence' => null, // Backend tạo, không gán confidence AI
                ];

                $auditLog['backend_added_weak_points'][] = [
                    'part' => $weakPartNum,
                    'reason' => 'AI bỏ sót Part yếu; Backend tự động bổ sung nhận định GENERAL.',
                ];
            }
        }

        return $validated;
    }

    /**
     * Validate danh sách recommendations và đồng bộ với điểm yếu cuối cùng (Sections 5 & 6).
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

        // Lập bản đồ điểm yếu hợp lệ theo Part
        $weaknessByPart = [];
        foreach ($validatedWeakPoints as $wp) {
            $weaknessByPart[$wp['part']] = $wp;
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

            // Kiểm tra weakness_code gốc có thuộc danh mục của Part hay không
            $partCatalog = $weaknessCatalog[$part] ?? [];
            if (! is_string($weaknessCode) || ! isset($partCatalog[$weaknessCode])) {
                $auditLog['rejected_recommendations'][] = [
                    'item' => $item,
                    'reason' => "Mã điểm yếu trong recommendation '{$weaknessCode}' không thuộc danh mục Part {$part}.",
                ];

                continue;
            }

            if (isset($seenParts[$part])) {
                continue;
            }

            // Đồng bộ với điểm yếu của Part
            if (isset($weaknessByPart[$part])) {
                $wp = $weaknessByPart[$part];
                $finalWeaknessCode = $wp['weakness_code'];

                // Section 6: Nếu điểm yếu là GENERAL (hoặc bị hạ cấp xuống GENERAL):
                if ($wp['analysis_level'] === 'GENERAL' || str_ends_with($finalWeaknessCode, '_GENERAL')) {
                    $finalWeaknessCode = "P{$part}_GENERAL";
                    $suggestion = "Luyện tập thêm các câu thuộc Part {$part} để củng cố kiến thức và cải thiện khả năng hoàn thành bài thi.";
                } else {
                    // Nếu điểm yếu là DETAILED: kiểm tra weakness_code của recommendation có khớp không
                    if ($weaknessCode !== $finalWeaknessCode) {
                        $auditLog['rejected_recommendations'][] = [
                            'item' => $item,
                            'reason' => "Recommendation có weakness_code '{$weaknessCode}' không khớp với điểm yếu được chọn '{$finalWeaknessCode}'.",
                        ];

                        continue;
                    }

                    $suggestion = $this->sanitizeText($item['suggestion'] ?? null)
                        ?? "Luyện tập thêm các câu hỏi liên quan đến {$wp['title']} của Part {$part}.";
                }
            } else {
                // Part không thuộc nhóm điểm yếu: chỉ chấp nhận khi toàn bộ người học không có điểm yếu nào
                $partData = $partsByNumber[$part] ?? null;
                if ($partData === null || $partData['mastery'] === null || in_array($partData['confidence'], ['NO_DATA', 'INSUFFICIENT'], true)) {
                    $auditLog['rejected_recommendations'][] = ['item' => $item, 'reason' => "Part {$part} thiếu dữ liệu để đưa ra khuyến nghị."];

                    continue;
                }

                if (empty($validatedWeakPoints)) {
                    $finalWeaknessCode = "P{$part}_GENERAL";
                    $suggestion = "Luyện tập duy trì phong độ các câu hỏi thuộc Part {$part}.";
                } else {
                    $auditLog['rejected_recommendations'][] = ['item' => $item, 'reason' => "Part {$part} không thuộc nhóm điểm yếu cần cải thiện."];

                    continue;
                }
            }

            // Validate recommended_count (chọn số câu khả thi: 10..30)
            $count = $item['recommended_count'] ?? 10;
            if (! is_int($count) || $count <= 0) {
                $count = 10;
            }
            if ($count > 30) {
                $count = 30;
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

        // Section 5: Bổ sung khuyến nghị tổng quan cho các Part yếu chưa có recommendation
        $recommendedParts = array_column($validated, 'part');
        foreach ($validatedWeakPoints as $wp) {
            $p = $wp['part'];
            if (! in_array($p, $recommendedParts, true)) {
                $validated[] = [
                    'skill_code' => $wp['skill_code'],
                    'part' => $p,
                    'weakness_code' => $wp['weakness_code'],
                    'suggestion' => "Luyện tập thêm các câu thuộc Part {$p} để củng cố kiến thức và cải thiện khả năng hoàn thành bài thi.",
                    'recommended_count' => 10,
                    'action' => 'PRACTICE_PART_SELECT',
                ];
            }
        }

        return $validated;
    }

    /**
     * Chuẩn hóa summary an toàn dựa trên số liệu Backend (Section 8).
     *
     * @param  array<int, array<string, mixed>>  $partsByNumber
     */
    protected function buildSafeSummary(?string $aiSummary, array $partsByNumber, float $weaknessThreshold): string
    {
        $evaluatedCount = 0;
        $weakParts = [];
        foreach ($partsByNumber as $pNum => $pData) {
            if ($pData['mastery'] !== null && ! in_array($pData['confidence'], ['NO_DATA', 'INSUFFICIENT'], true)) {
                $evaluatedCount++;
                if ((float) $pData['mastery'] < $weaknessThreshold) {
                    $weakParts[] = "Part {$pNum}";
                }
            }
        }

        $baseSummary = "Tổng quan năng lực TOEIC Listening và Reading: đã đánh giá {$evaluatedCount}/7 Part.";
        if (! empty($weakParts)) {
            $baseSummary .= ' Các phần cần ưu tiên cải thiện: '.implode(', ', $weakParts).'.';
        } else {
            $baseSummary .= ' Các phần đã đánh giá đều đạt mức độ thành thạo từ trung bình trở lên.';
        }

        return $baseSummary;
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
