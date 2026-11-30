<?php

namespace App\Services;

use App\Models\AiAnalysis;
use App\Models\TestAttempt;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AiAnalysisService
{
    // Status Codes
    public const STATUS_ELIGIBLE_FIRST_ANALYSIS = 'ELIGIBLE_FIRST_ANALYSIS';

    public const STATUS_ELIGIBLE_REANALYSIS = 'ELIGIBLE_REANALYSIS';

    public const STATUS_MOCK_TEST_REQUIRED = 'MOCK_TEST_REQUIRED';

    public const STATUS_INSUFFICIENT_DATA = 'INSUFFICIENT_DATA';

    public const STATUS_NO_NEW_DATA = 'NO_NEW_DATA';

    public const STATUS_INSUFFICIENT_NEW_RESPONSES = 'INSUFFICIENT_NEW_RESPONSES';

    public const STATUS_COOLDOWN_ACTIVE = 'COOLDOWN_ACTIVE';

    public const STATUS_USER_DAILY_LIMIT_EXCEEDED = 'USER_DAILY_LIMIT_EXCEEDED';

    public const STATUS_GLOBAL_RPM_LIMIT_EXCEEDED = 'GLOBAL_RPM_LIMIT_EXCEEDED';

    public const STATUS_GLOBAL_RPD_LIMIT_EXCEEDED = 'GLOBAL_RPD_LIMIT_EXCEEDED';

    public const STATUS_GLOBAL_TPM_LIMIT_EXCEEDED = 'GLOBAL_TPM_LIMIT_EXCEEDED';

    public const STATUS_ANALYSIS_IN_PROGRESS = 'ANALYSIS_IN_PROGRESS';

    public const STATUS_QUOTA_UNAVAILABLE = 'QUOTA_UNAVAILABLE';

    public const STATUS_AI_REQUEST_FAILED = 'AI_REQUEST_FAILED';

    public const STATUS_PAYLOAD_TOO_LARGE = 'PAYLOAD_TOO_LARGE';

    public const STATUS_AI_RESULT_READY = 'AI_RESULT_READY';

    public const STATUS_ANALYSIS_COMPLETED = 'ANALYSIS_COMPLETED';

    public const STATUS_POST_PROCESS_FAILED = 'POST_PROCESS_FAILED';

    public const STATUS_SNAPSHOT_UNAVAILABLE = 'SNAPSHOT_UNAVAILABLE';

    public const STATUS_ANALYSIS_VALIDATION_FAILED = 'ANALYSIS_VALIDATION_FAILED';

    public const STATUS_INVALID_ANALYSIS_HANDOFF = 'INVALID_ANALYSIS_HANDOFF';

    public const STATUS_INVALID_ANCHOR_ATTEMPT = 'INVALID_ANCHOR_ATTEMPT';

    public const STATUS_ANALYSIS_SAVE_FAILED = 'ANALYSIS_SAVE_FAILED';

    public function __construct(
        protected AiAnalysisDataService $dataService,
        protected GeminiAiService $geminiService,
        protected AiQuotaService $quotaService
    ) {}

    /**
     * Đọc snapshot phân tích năng lực tích lũy (Listening & Reading) thành công gần nhất của người dùng.
     * Phân biệt bằng analysis_scope = CUMULATIVE_LR trong metadata snapshot.
     * Không sử dụng kết quả Speaking/Writing, không nhầm anchor_attempt_id là phạm vi toàn bộ.
     *
     * @return array{
     *     analysis_id: int,
     *     attempt_id: int,
     *     created_at: Carbon,
     *     data_fingerprint: ?string,
     *     data_cutoff_at: ?string,
     *     internal_metadata: ?array<string, mixed>,
     *     model_name: string,
     *     weaknesses: ?array<string, mixed>,
     *     strengths: ?array<string, mixed>,
     *     recommendations: ?array<string, mixed>
     * }|null
     */
    public function getLatestCumulativeSnapshot(int $userId): ?array
    {
        try {
            $records = DB::table('ai_analysis')
                ->join('attempts', 'ai_analysis.attempt_id', '=', 'attempts.attempt_id')
                ->where('attempts.user_id', $userId)
                ->whereNull('ai_analysis.skill_id')
                ->orderBy('ai_analysis.created_at', 'desc')
                ->orderBy('ai_analysis.analysis_id', 'desc')
                ->select([
                    'ai_analysis.analysis_id',
                    'ai_analysis.attempt_id',
                    'ai_analysis.skill_id',
                    'ai_analysis.strengths',
                    'ai_analysis.weaknesses',
                    'ai_analysis.recommendations',
                    'ai_analysis.model_name',
                    'ai_analysis.created_at',
                ])
                ->get();
        } catch (\Throwable) {
            Log::warning('AiAnalysisService: Database error querying cumulative snapshot.');

            throw new \RuntimeException('Không thể truy vấn snapshot phân tích gần nhất từ cơ sở dữ liệu.');
        }

        foreach ($records as $row) {
            $weaknesses = is_string($row->weaknesses) ? json_decode($row->weaknesses, true) : (array) $row->weaknesses;
            $strengths = is_string($row->strengths) ? json_decode($row->strengths, true) : (array) $row->strengths;
            $recommendations = is_string($row->recommendations) ? json_decode($row->recommendations, true) : (array) $row->recommendations;

            // Xác định phạm vi phân tích: bắt buộc là CUMULATIVE_LR
            $scope = $weaknesses['analysis_scope']
                ?? $strengths['analysis_scope']
                ?? $weaknesses['metadata']['analysis_scope']
                ?? null;

            if ($scope !== AiAnalysis::SCOPE_CUMULATIVE_LR) {
                continue;
            }

            $fingerprint = $weaknesses['data_fingerprint']
                ?? $weaknesses['metadata']['data_fingerprint']
                ?? $strengths['data_fingerprint']
                ?? null;

            $cutoffAt = $weaknesses['data_cutoff_at']
                ?? $weaknesses['metadata']['data_cutoff_at']
                ?? null;

            $internalMeta = $weaknesses['internal_metadata']
                ?? $weaknesses['metadata']['internal_metadata']
                ?? null;

            return [
                'analysis_id' => (int) $row->analysis_id,
                'attempt_id' => (int) $row->attempt_id,
                'created_at' => Carbon::parse($row->created_at),
                'data_fingerprint' => $fingerprint,
                'data_cutoff_at' => $cutoffAt,
                'internal_metadata' => $internalMeta,
                'model_name' => (string) $row->model_name,
                'weaknesses' => $weaknesses,
                'strengths' => $strengths,
                'recommendations' => $recommendations,
            ];
        }

        return null;
    }

    /**
     * Kiểm tra tính đầy đủ và hợp lệ của metadata từ snapshot phân tích trước đó.
     *
     * @param  array<string, mixed>|null  $snapshot
     * @return array{valid: bool, reason_code: string, message: string}
     */
    public function validateSnapshotMetadata(?array $snapshot): array
    {
        if ($snapshot === null) {
            return ['valid' => false, 'reason_code' => self::STATUS_INSUFFICIENT_DATA, 'message' => 'Snapshot không tồn tại.'];
        }

        $fingerprint = $snapshot['data_fingerprint'] ?? null;
        if (! is_string($fingerprint) || preg_match('/^[a-f0-9]{64}$/i', $fingerprint) !== 1) {
            return [
                'valid' => false,
                'reason_code' => self::STATUS_INSUFFICIENT_DATA,
                'message' => 'Mã fingerprint dữ liệu của snapshot trước thiếu hoặc không đúng định dạng SHA-256.',
            ];
        }

        $internalMeta = $snapshot['internal_metadata'] ?? null;
        if (! is_array($internalMeta)) {
            return [
                'valid' => false,
                'reason_code' => self::STATUS_INSUFFICIENT_DATA,
                'message' => 'Metadata nội bộ của snapshot trước không tồn tại hoặc sai định dạng.',
            ];
        }

        // Kiểm tra mock_test_attempt_ids
        if (! array_key_exists('mock_test_attempt_ids', $internalMeta)
            || ! is_array($internalMeta['mock_test_attempt_ids'])
            || ! array_is_list($internalMeta['mock_test_attempt_ids'])) {
            return [
                'valid' => false,
                'reason_code' => self::STATUS_INSUFFICIENT_DATA,
                'message' => 'Trường mock_test_attempt_ids trong metadata snapshot trước bị thiếu, không phải mảng tuần tự hoặc sai kiểu dữ liệu.',
            ];
        }

        foreach ($internalMeta['mock_test_attempt_ids'] as $testId) {
            if (! is_int($testId) || $testId <= 0) {
                return [
                    'valid' => false,
                    'reason_code' => self::STATUS_INSUFFICIENT_DATA,
                    'message' => 'Phần tử trong mock_test_attempt_ids không phải số nguyên dương hợp lệ.',
                ];
            }
        }

        // Kiểm tra response_pair_keys
        if (! array_key_exists('response_pair_keys', $internalMeta)
            || ! is_array($internalMeta['response_pair_keys'])
            || ! array_is_list($internalMeta['response_pair_keys'])) {
            return [
                'valid' => false,
                'reason_code' => self::STATUS_INSUFFICIENT_DATA,
                'message' => 'Trường response_pair_keys trong metadata snapshot trước bị thiếu, không phải mảng tuần tự hoặc sai kiểu dữ liệu.',
            ];
        }

        foreach ($internalMeta['response_pair_keys'] as $pairKey) {
            if (! is_string($pairKey) || preg_match('/^[1-9]\d*_[1-9]\d*$/', $pairKey) !== 1) {
                return [
                    'valid' => false,
                    'reason_code' => self::STATUS_INSUFFICIENT_DATA,
                    'message' => 'Phần tử trong response_pair_keys không đúng định dạng attempt_id_question_id nguyên dương chuẩn.',
                ];
            }
        }

        // Kiểm tra data_fingerprint trong internal_metadata nếu tồn tại
        if (array_key_exists('data_fingerprint', $internalMeta)) {
            $metaFp = $internalMeta['data_fingerprint'];
            if (! is_string($metaFp) || preg_match('/^[a-f0-9]{64}$/i', $metaFp) !== 1 || $metaFp !== $fingerprint) {
                return [
                    'valid' => false,
                    'reason_code' => self::STATUS_INSUFFICIENT_DATA,
                    'message' => 'Fingerprint trong internal_metadata sai kiểu, không đúng định dạng SHA-256 hoặc không nhất quán với snapshot.',
                ];
            }
        }

        // Kiểm tra tính nhất quán nếu fingerprint được lưu tại các vị trí khác
        $weaknessesFp = $snapshot['weaknesses']['data_fingerprint']
            ?? $snapshot['weaknesses']['metadata']['data_fingerprint']
            ?? null;
        if ($weaknessesFp !== null && (! is_string($weaknessesFp) || $weaknessesFp !== $fingerprint)) {
            return [
                'valid' => false,
                'reason_code' => self::STATUS_INSUFFICIENT_DATA,
                'message' => 'Fingerprint trong weaknesses không nhất quán với snapshot.',
            ];
        }

        return ['valid' => true, 'reason_code' => '', 'message' => ''];
    }

    /**
     * Đánh giá điều kiện phân tích dựa trên snapshot và dataset đã có sẵn.
     * Phương thức dùng chung cho cả checkEligibility() và orchestrateAnalysis() để đảm bảo
     * không chạy lặp lại quá trình tổng hợp lịch sử học tập.
     *
     * @param  array<string, mixed>|null  $snapshot
     * @param  array{input: array<string, mixed>, internal_metadata: array<string, mixed>}  $dataset
     * @return array{
     *     eligible: bool,
     *     reason_code: string,
     *     message: string,
     *     is_first_analysis: bool,
     *     last_analysis_at: ?string,
     *     next_analysis_at: ?string,
     *     cooldown_remaining_seconds: int,
     *     has_new_mock_test: bool,
     *     new_question_responses: int,
     *     required_new_question_responses: int,
     *     fingerprint_changed: bool,
     *     daily_user_remaining: ?int,
     *     retry_after_seconds: ?int
     * }
     */
    public function evaluateEligibility(int $userId, ?array $snapshot, array $dataset): array
    {
        $input = $dataset['input'];
        $currentMeta = $dataset['internal_metadata'];

        $userQuota = $this->quotaService->checkUserDailyLimit($userId);
        $globalQuota = $this->quotaService->checkGlobalQuota();

        $cooldownHours = max(0, (int) config('ai_analysis.limits.cooldown_hours', 24));
        $requiredNewResponses = max(1, (int) config('ai_analysis.limits.new_responses_for_update', 50));

        // TRƯỜNG HỢP 1: PHÂN TÍCH LẦN ĐẦU (Chưa có snapshot phân tích tích lũy L&R thành công trước đó)
        if ($snapshot === null) {
            $sessionCounts = $input['overview']['session_counts'] ?? [];
            $hasMockTest = (($sessionCounts[TestAttempt::SESSION_TYPE_PRACTICE_PART] ?? 0) > 0)
                || (($sessionCounts[TestAttempt::SESSION_TYPE_FULL_TEST] ?? 0) > 0);

            if (! $hasMockTest) {
                return $this->buildEligibilityResult(
                    eligible: false,
                    reasonCode: self::STATUS_MOCK_TEST_REQUIRED,
                    message: 'Cần hoàn thành ít nhất một bài Luyện từng phần (PRACTICE_PART) hoặc Thi thử (FULL_TEST) trước khi phân tích AI.',
                    isFirstAnalysis: true,
                    lastAnalysisAt: null,
                    nextAnalysisAt: null,
                    cooldownRemainingSeconds: 0,
                    hasNewMockTest: false,
                    newQuestionResponses: $input['overview']['total_question_responses'] ?? 0,
                    requiredNewResponses: 0,
                    fingerprintChanged: true,
                    dailyUserRemaining: $userQuota['remaining'],
                    retryAfterSeconds: null
                );
            }

            // Kiểm tra Part tối thiểu 5 câu và mastery !== null
            $hasEvaluatedPart = false;
            foreach ($input['parts'] as $p) {
                if ($p['mastery'] !== null) {
                    $hasEvaluatedPart = true;
                    break;
                }
            }

            if (! $hasEvaluatedPart) {
                return $this->buildEligibilityResult(
                    eligible: false,
                    reasonCode: self::STATUS_INSUFFICIENT_DATA,
                    message: 'Cần có ít nhất một Part hoàn thành tối thiểu 5 câu hỏi để đủ dữ liệu đánh giá độ thành thạo.',
                    isFirstAnalysis: true,
                    lastAnalysisAt: null,
                    nextAnalysisAt: null,
                    cooldownRemainingSeconds: 0,
                    hasNewMockTest: false,
                    newQuestionResponses: $input['overview']['total_question_responses'] ?? 0,
                    requiredNewResponses: 0,
                    fingerprintChanged: true,
                    dailyUserRemaining: $userQuota['remaining'],
                    retryAfterSeconds: null
                );
            }

            // Kiểm tra Quota người dùng
            if (! $userQuota['allowed']) {
                $isCacheReadError = ($userQuota['reason_code'] ?? null) === 'CACHE_READ_ERROR';
                $reasonCode = $isCacheReadError
                    ? self::STATUS_QUOTA_UNAVAILABLE
                    : self::STATUS_USER_DAILY_LIMIT_EXCEEDED;
                $message = $isCacheReadError
                    ? 'Dịch vụ cache tạm thời không khả dụng khi kiểm tra quota người dùng.'
                    : 'Đã đạt giới hạn số lần phân tích AI trong ngày (tối đa '.$userQuota['limit'].' lần/ngày).';

                return $this->buildEligibilityResult(
                    eligible: false,
                    reasonCode: $reasonCode,
                    message: $message,
                    isFirstAnalysis: true,
                    lastAnalysisAt: null,
                    nextAnalysisAt: null,
                    cooldownRemainingSeconds: 0,
                    hasNewMockTest: true,
                    newQuestionResponses: $input['overview']['total_question_responses'] ?? 0,
                    requiredNewResponses: 0,
                    fingerprintChanged: true,
                    dailyUserRemaining: $isCacheReadError ? null : 0,
                    retryAfterSeconds: $userQuota['retry_after_seconds']
                );
            }

            // Kiểm tra Quota chung Gemini
            if (! $globalQuota['allowed']) {
                return $this->buildEligibilityResult(
                    eligible: false,
                    reasonCode: $globalQuota['reason_code'] ?? self::STATUS_QUOTA_UNAVAILABLE,
                    message: 'Hạn mức hệ thống AI đang tạm thời đạt giới hạn, vui lòng thử lại sau giây lát.',
                    isFirstAnalysis: true,
                    lastAnalysisAt: null,
                    nextAnalysisAt: null,
                    cooldownRemainingSeconds: 0,
                    hasNewMockTest: true,
                    newQuestionResponses: $input['overview']['total_question_responses'] ?? 0,
                    requiredNewResponses: 0,
                    fingerprintChanged: true,
                    dailyUserRemaining: $userQuota['remaining'],
                    retryAfterSeconds: $globalQuota['retry_after_seconds']
                );
            }

            return $this->buildEligibilityResult(
                eligible: true,
                reasonCode: self::STATUS_ELIGIBLE_FIRST_ANALYSIS,
                message: 'Đủ điều kiện thực hiện phân tích năng lực lần đầu.',
                isFirstAnalysis: true,
                lastAnalysisAt: null,
                nextAnalysisAt: null,
                cooldownRemainingSeconds: 0,
                hasNewMockTest: true,
                newQuestionResponses: $input['overview']['total_question_responses'] ?? 0,
                requiredNewResponses: 0,
                fingerprintChanged: true,
                dailyUserRemaining: $userQuota['remaining'],
                retryAfterSeconds: null
            );
        }

        // TRƯỜNG HỢP 2: CẬP NHẬT PHÂN TÍCH (Người dùng đã có snapshot phân tích thành công trước đó)
        $lastAnalysisAt = $snapshot['created_at'];
        $nextAnalysisAt = $cooldownHours > 0 ? $lastAnalysisAt->copy()->addHours($cooldownHours) : $lastAnalysisAt;
        $isCooldownActive = $cooldownHours > 0 && now()->lt($nextAnalysisAt);
        $cooldownRemainingSeconds = $isCooldownActive ? max(0, now()->diffInSeconds($nextAnalysisAt)) : 0;

        $currentFingerprint = $input['metadata']['data_fingerprint'];
        $prevFingerprint = $snapshot['data_fingerprint'];
        $fingerprintChanged = ($currentFingerprint !== $prevFingerprint);

        // 1. Kiểm tra Cooldown
        if ($isCooldownActive) {
            return $this->buildEligibilityResult(
                eligible: false,
                reasonCode: self::STATUS_COOLDOWN_ACTIVE,
                message: "Bạn cần chờ hết thời gian giãn cách ({$cooldownHours} giờ) trước khi cập nhật phân tích mới.",
                isFirstAnalysis: false,
                lastAnalysisAt: $lastAnalysisAt->toIso8601String(),
                nextAnalysisAt: $nextAnalysisAt->toIso8601String(),
                cooldownRemainingSeconds: $cooldownRemainingSeconds,
                hasNewMockTest: false,
                newQuestionResponses: 0,
                requiredNewResponses: $requiredNewResponses,
                fingerprintChanged: $fingerprintChanged,
                dailyUserRemaining: $userQuota['remaining'],
                retryAfterSeconds: $cooldownRemainingSeconds
            );
        }

        // 2. Kiểm tra tính toàn vẹn của metadata snapshot trước
        $snapshotValidation = $this->validateSnapshotMetadata($snapshot);
        if (! $snapshotValidation['valid']) {
            return $this->buildEligibilityResult(
                eligible: false,
                reasonCode: $snapshotValidation['reason_code'],
                message: $snapshotValidation['message'],
                isFirstAnalysis: false,
                lastAnalysisAt: $lastAnalysisAt->toIso8601String(),
                nextAnalysisAt: null,
                cooldownRemainingSeconds: 0,
                hasNewMockTest: false,
                newQuestionResponses: 0,
                requiredNewResponses: $requiredNewResponses,
                fingerprintChanged: true,
                dailyUserRemaining: $userQuota['remaining'],
                retryAfterSeconds: null
            );
        }

        // 3. Kiểm tra Part tối thiểu 5 câu và mastery !== null cho cập nhật phân tích
        $hasEvaluatedPart = false;
        foreach ($input['parts'] as $p) {
            if ($p['mastery'] !== null) {
                $hasEvaluatedPart = true;
                break;
            }
        }

        if (! $hasEvaluatedPart) {
            return $this->buildEligibilityResult(
                eligible: false,
                reasonCode: self::STATUS_INSUFFICIENT_DATA,
                message: 'Cần có ít nhất một Part hoàn thành tối thiểu 5 câu hỏi để đủ dữ liệu đánh giá độ thành thạo.',
                isFirstAnalysis: false,
                lastAnalysisAt: $lastAnalysisAt->toIso8601String(),
                nextAnalysisAt: $nextAnalysisAt->toIso8601String(),
                cooldownRemainingSeconds: 0,
                hasNewMockTest: false,
                newQuestionResponses: $input['overview']['total_question_responses'] ?? 0,
                requiredNewResponses: $requiredNewResponses,
                fingerprintChanged: true,
                dailyUserRemaining: $userQuota['remaining'],
                retryAfterSeconds: null
            );
        }

        // 3. Kiểm tra Fingerprint dữ liệu
        if (! $fingerprintChanged) {
            return $this->buildEligibilityResult(
                eligible: false,
                reasonCode: self::STATUS_NO_NEW_DATA,
                message: 'Dữ liệu học tập chưa có sự thay đổi kể từ lần phân tích gần nhất.',
                isFirstAnalysis: false,
                lastAnalysisAt: $lastAnalysisAt->toIso8601String(),
                nextAnalysisAt: $nextAnalysisAt->toIso8601String(),
                cooldownRemainingSeconds: 0,
                hasNewMockTest: false,
                newQuestionResponses: 0,
                requiredNewResponses: $requiredNewResponses,
                fingerprintChanged: false,
                dailyUserRemaining: $userQuota['remaining'],
                retryAfterSeconds: null
            );
        }

        // 4. Kiểm tra Dữ liệu học tập mới (Có bài thi thử mới HOẶC đủ 50 lượt câu hỏi mới)
        $prevInternalMeta = $snapshot['internal_metadata'];
        $prevMockTestIds = $prevInternalMeta['mock_test_attempt_ids'] ?? [];
        $newMockTestIds = array_diff($currentMeta['mock_test_attempt_ids'], $prevMockTestIds);
        $hasNewMockTest = count($newMockTestIds) > 0;

        $prevResponseKeys = $prevInternalMeta['response_pair_keys'] ?? [];
        $newResponseKeys = array_diff($currentMeta['response_pair_keys'], $prevResponseKeys);
        $newResponseCount = count($newResponseKeys);
        $hasEnoughNewResponses = ($newResponseCount >= $requiredNewResponses);

        if (! $hasNewMockTest && ! $hasEnoughNewResponses) {
            return $this->buildEligibilityResult(
                eligible: false,
                reasonCode: self::STATUS_INSUFFICIENT_NEW_RESPONSES,
                message: "Cần hoàn thành thêm ít nhất 1 bài thi thử mới hoặc tối thiểu {$requiredNewResponses} lượt câu hỏi mới để cập nhật phân tích.",
                isFirstAnalysis: false,
                lastAnalysisAt: $lastAnalysisAt->toIso8601String(),
                nextAnalysisAt: $nextAnalysisAt->toIso8601String(),
                cooldownRemainingSeconds: 0,
                hasNewMockTest: false,
                newQuestionResponses: $newResponseCount,
                requiredNewResponses: $requiredNewResponses,
                fingerprintChanged: true,
                dailyUserRemaining: $userQuota['remaining'],
                retryAfterSeconds: null
            );
        }

        // 5. Kiểm tra Quota người dùng
        if (! $userQuota['allowed']) {
            $isCacheReadError = ($userQuota['reason_code'] ?? null) === 'CACHE_READ_ERROR';
            $reasonCode = $isCacheReadError
                ? self::STATUS_QUOTA_UNAVAILABLE
                : self::STATUS_USER_DAILY_LIMIT_EXCEEDED;
            $message = $isCacheReadError
                ? 'Dịch vụ cache tạm thời không khả dụng khi kiểm tra quota người dùng.'
                : 'Đã đạt giới hạn số lần phân tích AI trong ngày (tối đa '.$userQuota['limit'].' lần/ngày).';

            return $this->buildEligibilityResult(
                eligible: false,
                reasonCode: $reasonCode,
                message: $message,
                isFirstAnalysis: false,
                lastAnalysisAt: $lastAnalysisAt->toIso8601String(),
                nextAnalysisAt: $nextAnalysisAt->toIso8601String(),
                cooldownRemainingSeconds: 0,
                hasNewMockTest: $hasNewMockTest,
                newQuestionResponses: $newResponseCount,
                requiredNewResponses: $requiredNewResponses,
                fingerprintChanged: true,
                dailyUserRemaining: $isCacheReadError ? null : 0,
                retryAfterSeconds: $userQuota['retry_after_seconds']
            );
        }

        // 6. Kiểm tra Quota chung Gemini
        if (! $globalQuota['allowed']) {
            return $this->buildEligibilityResult(
                eligible: false,
                reasonCode: $globalQuota['reason_code'] ?? self::STATUS_QUOTA_UNAVAILABLE,
                message: 'Hạn mức hệ thống AI đang tạm thời đạt giới hạn, vui lòng thử lại sau giây lát.',
                isFirstAnalysis: false,
                lastAnalysisAt: $lastAnalysisAt->toIso8601String(),
                nextAnalysisAt: $nextAnalysisAt->toIso8601String(),
                cooldownRemainingSeconds: 0,
                hasNewMockTest: $hasNewMockTest,
                newQuestionResponses: $newResponseCount,
                requiredNewResponses: $requiredNewResponses,
                fingerprintChanged: true,
                dailyUserRemaining: $userQuota['remaining'],
                retryAfterSeconds: $globalQuota['retry_after_seconds']
            );
        }

        return $this->buildEligibilityResult(
            eligible: true,
            reasonCode: self::STATUS_ELIGIBLE_REANALYSIS,
            message: 'Đủ điều kiện cập nhật phân tích năng lực.',
            isFirstAnalysis: false,
            lastAnalysisAt: $lastAnalysisAt->toIso8601String(),
            nextAnalysisAt: $nextAnalysisAt->toIso8601String(),
            cooldownRemainingSeconds: 0,
            hasNewMockTest: $hasNewMockTest,
            newQuestionResponses: $newResponseCount,
            requiredNewResponses: $requiredNewResponses,
            fingerprintChanged: true,
            dailyUserRemaining: $userQuota['remaining'],
            retryAfterSeconds: null
        );
    }

    /**
     * Kiểm tra điều kiện phân tích năng lực (chỉ đọc dữ liệu, không gọi AI, không giữ quota, không tạo lock dài).
     * Phục vụ tải trang Phân tích, trang Cải thiện hoặc trước khi kích hoạt phân tích.
     *
     * @return array{
     *     eligible: bool,
     *     reason_code: string,
     *     message: string,
     *     is_first_analysis: bool,
     *     last_analysis_at: ?string,
     *     next_analysis_at: ?string,
     *     cooldown_remaining_seconds: int,
     *     has_new_mock_test: bool,
     *     new_question_responses: int,
     *     required_new_question_responses: int,
     *     fingerprint_changed: bool,
     *     daily_user_remaining: ?int,
     *     retry_after_seconds: ?int
     * }
     */
    public function checkEligibility(int $userId): array
    {
        try {
            $snapshot = $this->getLatestCumulativeSnapshot($userId);
        } catch (\Throwable) {
            Log::warning('AiAnalysisService: Snapshot query failed in checkEligibility.');

            return $this->buildEligibilityResult(
                eligible: false,
                reasonCode: self::STATUS_SNAPSHOT_UNAVAILABLE,
                message: 'Không thể truy vấn snapshot phân tích gần nhất, vui lòng thử lại sau.',
                isFirstAnalysis: false,
                lastAnalysisAt: null,
                nextAnalysisAt: null,
                cooldownRemainingSeconds: 0,
                hasNewMockTest: false,
                newQuestionResponses: 0,
                requiredNewResponses: 0,
                fingerprintChanged: false,
                dailyUserRemaining: null,
                retryAfterSeconds: null
            );
        }

        $dataset = $this->dataService->buildAnalysisInputWithMetadata($userId);

        return $this->evaluateEligibility($userId, $snapshot, $dataset);
    }

    /**
     * Thực hiện điều phối toàn bộ luồng phân tích năng lực AI.
     * Đảm bảo:
     * - Chỉ gọi buildAnalysisInputWithMetadata duy nhất 1 lần trong suốt tiến trình.
     * - Giữ Cache Lock an toàn, kiểm tra quyền sở hữu lock tại các mốc quan trọng.
     * - Ước lượng token trên request cuối cùng và chỉ giữ quota ngay trước khi gửi HTTP request.
     * - Handoff đầy đủ sent_question_ids cho BE-023.2.3.
     * - Chuẩn hóa hợp đồng postProcessCallback: nếu không có callback, trả AI_RESULT_READY.
     *
     * @param  (callable(array<string, mixed>): mixed)|null  $postProcessCallback  Hook cho BE-023.2.3 thực hiện validate và lưu snapshot trước khi giải phóng lock
     * @return array{
     *     success: bool,
     *     reason_code: string,
     *     message: string,
     *     ai_result?: ?array<string, mixed>,
     *     analysis_input?: array<string, mixed>,
     *     internal_metadata?: array<string, mixed>,
     *     snapshot_metadata?: array{
     *         anchor_attempt_id: ?int,
     *         data_cutoff_at: string,
     *         data_fingerprint: string,
     *         model_name: string
     *     },
     *     sent_question_ids?: list<int>,
     *     quota?: array<string, mixed>,
     *     metadata?: array<string, mixed>,
     *     error?: ?array{code: string, message: string, http_status: ?int},
     *     callback_result?: mixed
     * }
     */
    public function orchestrateAnalysis(int $userId, ?callable $postProcessCallback = null): array
    {
        // 1. Tính toán thời gian lock an toàn tối thiểu: timeout API + 60s dự phòng
        $apiTimeout = (int) config('ai_analysis.gemini.timeout', 60);
        $minSafeLockSeconds = $apiTimeout + 60;
        $configuredLock = config('ai_analysis.limits.lock_seconds');
        $lockSeconds = is_numeric($configuredLock) && (int) $configuredLock >= $minSafeLockSeconds
            ? (int) $configuredLock
            : $minSafeLockSeconds;

        $lockKey = "ai_analysis_lock:user_{$userId}";

        try {
            $lock = Cache::lock($lockKey, $lockSeconds);
            $acquired = $lock->get();
        } catch (\Throwable $e) {
            Log::warning('AiAnalysisService: Cache infrastructure failure during lock acquisition.');

            return [
                'success' => false,
                'reason_code' => self::STATUS_QUOTA_UNAVAILABLE,
                'message' => 'Không thể kết nối dịch vụ cache để xử lý yêu cầu.',
            ];
        }

        if (! $acquired) {
            return [
                'success' => false,
                'reason_code' => self::STATUS_ANALYSIS_IN_PROGRESS,
                'message' => 'Tiến trình phân tích năng lực đang được xử lý, vui lòng chờ trong giây lát.',
            ];
        }

        try {
            // 2. Đọc snapshot phân tích thành công gần nhất
            try {
                $snapshot = $this->getLatestCumulativeSnapshot($userId);
            } catch (\Throwable) {
                Log::warning('AiAnalysisService: Snapshot query failed in orchestrateAnalysis.');

                return [
                    'success' => false,
                    'reason_code' => self::STATUS_SNAPSHOT_UNAVAILABLE,
                    'message' => 'Không thể truy vấn snapshot phân tích gần nhất, vui lòng thử lại sau.',
                ];
            }

            // 3. Tổng hợp dữ liệu học tập DUY NHẤT 1 LẦN trong suốt tiến trình
            $dataset = $this->dataService->buildAnalysisInputWithMetadata($userId);

            // 4. Kiểm tra điều kiện nghiệp vụ trên chính dataset vừa tổng hợp
            $eligibility = $this->evaluateEligibility($userId, $snapshot, $dataset);
            if (! $eligibility['eligible']) {
                return [
                    'success' => false,
                    'reason_code' => $eligibility['reason_code'],
                    'message' => $eligibility['message'],
                    'metadata' => $eligibility,
                ];
            }

            // 5. Chuẩn bị callback giữ quota ngay trước khi gửi HTTP request trong GeminiAiService
            $reservedQuota = null;
            $beforeSendContextQuestionIds = null;
            $beforeSendCallback = function (int $estimatedTokens, array $context) use ($userId, $lock, &$reservedQuota, &$beforeSendContextQuestionIds) {
                // 5.1. Kiểm tra quyền sở hữu lock ngay trước khi giữ quota
                if (! $this->isLockOwned($lock)) {
                    return [
                        'allowed' => false,
                        'reason_code' => self::STATUS_ANALYSIS_IN_PROGRESS,
                        'message' => 'Đã mất quyền sở hữu khóa cache phân tích trước khi giữ quota.',
                    ];
                }

                $beforeSendContextQuestionIds = $context['sent_question_ids'] ?? [];

                $reservedQuota = $this->quotaService->reserveQuota(
                    $userId,
                    AiQuotaService::FEATURE_CAPABILITY_ANALYSIS,
                    $context['model'] ?? null,
                    $estimatedTokens
                );

                // 5.2. Kiểm tra lại quyền sở hữu lock sau khi giữ quota thành công và trước khi cho phép gửi HTTP
                if (is_array($reservedQuota) && ($reservedQuota['allowed'] ?? false) === true) {
                    if (! $this->isLockOwned($lock)) {
                        return [
                            'allowed' => false,
                            'reason_code' => self::STATUS_ANALYSIS_IN_PROGRESS,
                            'message' => 'Đã mất quyền sở hữu khóa cache phân tích sau khi giữ quota.',
                        ];
                    }
                }

                return $reservedQuota;
            };

            // 6. Kiểm tra quyền sở hữu lock trước khi gọi GeminiAiService
            if (! $this->isLockOwned($lock)) {
                return [
                    'success' => false,
                    'reason_code' => self::STATUS_ANALYSIS_IN_PROGRESS,
                    'message' => 'Đã mất quyền sở hữu khóa cache phân tích trước khi gửi yêu cầu.',
                ];
            }

            // 7. Gọi GeminiAiService với dataset đầu vào và hook giữ quota
            $aiResponse = $this->geminiService->analyzeCapability($dataset['input'], $beforeSendCallback);

            if (! $aiResponse['success']) {
                $errorCode = $aiResponse['error']['code'] ?? self::STATUS_AI_REQUEST_FAILED;
                $passThroughCodes = [
                    self::STATUS_USER_DAILY_LIMIT_EXCEEDED,
                    self::STATUS_GLOBAL_RPM_LIMIT_EXCEEDED,
                    self::STATUS_GLOBAL_RPD_LIMIT_EXCEEDED,
                    self::STATUS_GLOBAL_TPM_LIMIT_EXCEEDED,
                    self::STATUS_QUOTA_UNAVAILABLE,
                    self::STATUS_PAYLOAD_TOO_LARGE,
                    self::STATUS_ANALYSIS_IN_PROGRESS,
                ];

                $finalReason = in_array($errorCode, $passThroughCodes, true) ? $errorCode : self::STATUS_AI_REQUEST_FAILED;

                return [
                    'success' => false,
                    'reason_code' => $finalReason,
                    'message' => $aiResponse['error']['message'] ?? 'Yêu cầu phân tích từ Gemini API không thành công.',
                    'error' => $aiResponse['error'] ?? null,
                    'metadata' => $aiResponse['metadata'] ?? [],
                    'quota' => $reservedQuota ?? ($aiResponse['metadata']['quota'] ?? []),
                ];
            }

            // 8. Trích xuất và kiểm tra nghiêm ngặt danh sách sent_question_ids thực tế từ phản hồi Gemini
            if (! array_key_exists('sent_question_ids', $aiResponse)
                || ! is_array($aiResponse['sent_question_ids'])
                || ! array_is_list($aiResponse['sent_question_ids'])) {
                Log::warning('AiAnalysisService: Missing or malformed sent_question_ids in AI response.');

                return [
                    'success' => false,
                    'reason_code' => self::STATUS_AI_REQUEST_FAILED,
                    'message' => 'Dữ liệu danh sách câu hỏi gửi AI trả về từ GeminiAiService không đúng định dạng hợp lệ.',
                    'quota' => $reservedQuota ?? ($aiResponse['metadata']['quota'] ?? []),
                    'metadata' => $aiResponse['metadata'] ?? [],
                ];
            }

            $sentQuestionIds = $aiResponse['sent_question_ids'];
            foreach ($sentQuestionIds as $qid) {
                if (! is_int($qid) || $qid <= 0) {
                    Log::warning('AiAnalysisService: Invalid element in sent_question_ids (must be positive integer).');

                    return [
                        'success' => false,
                        'reason_code' => self::STATUS_AI_REQUEST_FAILED,
                        'message' => 'Phần tử trong sent_question_ids không phải số nguyên dương hợp lệ.',
                        'quota' => $reservedQuota ?? ($aiResponse['metadata']['quota'] ?? []),
                        'metadata' => $aiResponse['metadata'] ?? [],
                    ];
                }
            }

            // Đối chiếu với danh sách câu hỏi trong context trước khi gửi để đảm bảo tính nhất quán
            if ($beforeSendContextQuestionIds === null || $sentQuestionIds !== $beforeSendContextQuestionIds) {
                Log::warning('AiAnalysisService: Inconsistency between beforeSendCallback sent_question_ids and aiResponse sent_question_ids.');

                return [
                    'success' => false,
                    'reason_code' => self::STATUS_AI_REQUEST_FAILED,
                    'message' => 'Danh sách sent_question_ids trong phản hồi không khớp với dữ liệu đã gửi.',
                    'quota' => $reservedQuota ?? ($aiResponse['metadata']['quota'] ?? []),
                    'metadata' => $aiResponse['metadata'] ?? [],
                ];
            }

            // Xác nhận beforeSendCallback đã thực thi thành công và đã giữ quota thực tế
            if ($reservedQuota === null || ! is_array($reservedQuota) || ($reservedQuota['allowed'] ?? false) !== true) {
                Log::warning('AiAnalysisService: beforeSendCallback was not executed or failed to reserve quota.');

                return [
                    'success' => false,
                    'reason_code' => self::STATUS_AI_REQUEST_FAILED,
                    'message' => 'Không thể xác nhận quá trình giữ quota trước khi gửi yêu cầu AI.',
                    'quota' => $reservedQuota ?? [],
                    'metadata' => $aiResponse['metadata'] ?? [],
                ];
            }

            // 9. Chuẩn bị kết quả đầu ra sẵn sàng cho BE-023.2.3 validate và lưu CSDL
            $preparedHandoff = [
                'success' => true,
                'reason_code' => self::STATUS_AI_RESULT_READY,
                'message' => 'Đã nhận kết quả phân tích AI và sẵn sàng cho bước kiểm tra nghiệp vụ và lưu trữ.',
                'ai_result' => $aiResponse['data'] ?? null,
                'analysis_input' => $dataset['input'],
                'internal_metadata' => $dataset['internal_metadata'],
                'snapshot_metadata' => [
                    'anchor_attempt_id' => $dataset['input']['metadata']['anchor_attempt_id'] ?? null,
                    'data_cutoff_at' => $dataset['input']['metadata']['data_cutoff_at'],
                    'data_fingerprint' => $dataset['input']['metadata']['data_fingerprint'],
                    'model_name' => (string) ($aiResponse['metadata']['model'] ?? config('services.gemini.model')),
                ],
                'sent_question_ids' => $sentQuestionIds,
                'quota' => $reservedQuota ?? ($aiResponse['metadata']['quota'] ?? []),
                'metadata' => $aiResponse['metadata'] ?? [],
            ];

            // 10. Thực thi callback nghiệp vụ bổ sung (nếu có, để BE-023.2.3 validate & lưu trong cùng lock)
            if ($postProcessCallback !== null) {
                // Kiểm tra lại lock ownership trước khi thực hiện callback lưu CSDL
                if (! $this->isLockOwned($lock)) {
                    return [
                        'success' => false,
                        'reason_code' => self::STATUS_ANALYSIS_IN_PROGRESS,
                        'message' => 'Đã mất quyền sở hữu khóa cache phân tích trước khi lưu kết quả.',
                    ];
                }

                try {
                    $lockVerifier = fn (): bool => $this->isLockOwned($lock);
                    $preparedHandoff['lock_verifier'] = $lockVerifier;
                    $callbackResult = $postProcessCallback($preparedHandoff, $lockVerifier);
                } catch (\Throwable $e) {
                    Log::warning('AiAnalysisService: postProcessCallback threw an exception.');

                    return [
                        'success' => false,
                        'reason_code' => self::STATUS_POST_PROCESS_FAILED,
                        'message' => 'Xảy ra lỗi trong quá trình xử lý và lưu snapshot phân tích.',
                        'quota' => $preparedHandoff['quota'] ?? [],
                        'sent_question_ids' => $preparedHandoff['sent_question_ids'],
                    ];
                }

                $isCallbackSuccess = is_array($callbackResult)
                    && array_key_exists('success', $callbackResult)
                    && $callbackResult['success'] === true;

                if (! $isCallbackSuccess) {
                    $cbReason = self::STATUS_POST_PROCESS_FAILED;
                    $cbMessage = 'Xử lý và lưu snapshot phân tích thất bại.';

                    if (is_array($callbackResult)) {
                        if (! empty($callbackResult['reason_code']) && is_string($callbackResult['reason_code'])) {
                            $cbReason = $callbackResult['reason_code'];
                        }
                        if (! empty($callbackResult['message']) && is_string($callbackResult['message'])) {
                            $cbMessage = $callbackResult['message'];
                        }
                    }

                    return [
                        'success' => false,
                        'reason_code' => $cbReason,
                        'message' => $cbMessage,
                        'quota' => $preparedHandoff['quota'] ?? [],
                        'sent_question_ids' => $preparedHandoff['sent_question_ids'],
                        'callback_result' => $callbackResult,
                    ];
                }

                $preparedHandoff['reason_code'] = self::STATUS_ANALYSIS_COMPLETED;
                $preparedHandoff['message'] = (! empty($callbackResult['message']) && is_string($callbackResult['message']))
                    ? $callbackResult['message']
                    : 'Phân tích năng lực bằng AI thành công và đã được lưu trữ.';

                if (is_array($callbackResult)) {
                    $preparedHandoff['callback_result'] = $callbackResult;
                    if (isset($callbackResult['analysis_id'])) {
                        $preparedHandoff['analysis_id'] = $callbackResult['analysis_id'];
                    }
                    if (isset($callbackResult['snapshot'])) {
                        $preparedHandoff['snapshot'] = $callbackResult['snapshot'];
                    }
                }
            }

            // Loại bỏ Closure lock_verifier trước khi trả kết quả để đảm bảo an toàn dữ liệu
            unset($preparedHandoff['lock_verifier']);

            return $preparedHandoff;
        } finally {
            if ($this->isLockOwned($lock)) {
                try {
                    $lock->release();
                } catch (\Throwable) {
                    Log::warning('AiAnalysisService: Error releasing cache lock.');
                }
            }
        }
    }

    /**
     * Thực hiện toàn bộ quy trình phân tích và lưu trữ năng lực AI:
     * - Điều phối dữ liệu, lock, quota và gọi Gemini API qua orchestrateAnalysis().
     * - Tích hợp postProcessCallback với AiAnalysisResultService để validate nghiệp vụ chuyên sâu,
     *   xếp hạng điểm yếu bằng Backend và ghi snapshot vào bảng ai_analysis trong một giao dịch an toàn.
     * - Trả về hợp đồng kết quả chuẩn hóa cho Controller và giao diện.
     *
     * @return array{
     *     success: bool,
     *     reason_code: string,
     *     message: string,
     *     analysis_id?: ?int,
     *     result?: array<string, mixed>
     * }
     */
    public function analyzeAndSave(int $userId): array
    {
        $resultService = app(AiAnalysisResultService::class);

        $orchestrated = $this->orchestrateAnalysis($userId, function (array $handoff, ?callable $lockVerifier = null) use ($userId, $resultService) {
            $verifier = $lockVerifier ?? ($handoff['lock_verifier'] ?? null);

            return $resultService->saveAnalysisSnapshot($userId, $handoff, $verifier);
        });

        if (! ($orchestrated['success'] ?? false)) {
            return [
                'success' => false,
                'reason_code' => $orchestrated['reason_code'] ?? self::STATUS_AI_REQUEST_FAILED,
                'message' => $orchestrated['message'] ?? 'Phân tích năng lực không thành công.',
            ];
        }

        $analysisId = $orchestrated['analysis_id'] ?? ($orchestrated['callback_result']['analysis_id'] ?? null);
        $latestResult = $resultService->getLatestAnalysisResult($userId);

        return [
            'success' => true,
            'reason_code' => self::STATUS_ANALYSIS_COMPLETED,
            'message' => $orchestrated['message'] ?? 'Phân tích năng lực thành công.',
            'analysis_id' => $analysisId,
            'result' => $latestResult,
        ];
    }

    /**
     * Kiểm tra quyền sở hữu của cache lock hiện tại theo cơ chế fail-closed.
     * Chỉ trả về true khi đối tượng lock hợp lệ và xác nhận thành công quyền sở hữu.
     */
    protected function isLockOwned(mixed $lock): bool
    {
        if (! is_object($lock) || ! method_exists($lock, 'isOwnedByCurrentProcess')) {
            Log::warning('AiAnalysisService: Invalid lock instance or missing ownership check support.');

            return false;
        }

        try {
            return (bool) $lock->isOwnedByCurrentProcess();
        } catch (\Throwable) {
            Log::warning('AiAnalysisService: Cache exception while checking lock ownership.');

            return false;
        }
    }

    /**
     * Định dạng kết quả kiểm tra điều kiện chuẩn.
     *
     * @return array{
     *     eligible: bool,
     *     reason_code: string,
     *     message: string,
     *     is_first_analysis: bool,
     *     last_analysis_at: ?string,
     *     next_analysis_at: ?string,
     *     cooldown_remaining_seconds: int,
     *     has_new_mock_test: bool,
     *     new_question_responses: int,
     *     required_new_question_responses: int,
     *     fingerprint_changed: bool,
     *     daily_user_remaining: ?int,
     *     retry_after_seconds: ?int
     * }
     */
    protected function buildEligibilityResult(
        bool $eligible,
        string $reasonCode,
        string $message,
        bool $isFirstAnalysis,
        ?string $lastAnalysisAt,
        ?string $nextAnalysisAt,
        int $cooldownRemainingSeconds,
        bool $hasNewMockTest,
        int $newQuestionResponses,
        int $requiredNewResponses,
        bool $fingerprintChanged,
        ?int $dailyUserRemaining,
        ?int $retryAfterSeconds
    ): array {
        return [
            'eligible' => $eligible,
            'reason_code' => $reasonCode,
            'message' => $message,
            'is_first_analysis' => $isFirstAnalysis,
            'last_analysis_at' => $lastAnalysisAt,
            'next_analysis_at' => $nextAnalysisAt,
            'cooldown_remaining_seconds' => $cooldownRemainingSeconds,
            'has_new_mock_test' => $hasNewMockTest,
            'new_question_responses' => $newQuestionResponses,
            'required_new_question_responses' => $requiredNewResponses,
            'fingerprint_changed' => $fingerprintChanged,
            'daily_user_remaining' => $dailyUserRemaining,
            'retry_after_seconds' => $retryAfterSeconds,
        ];
    }
}
