<?php

namespace App\Services;

use App\Prompts\CapabilityAnalysisPrompt;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiAiService
{
    public function __construct(
        protected ?CapabilityAnalysisPrompt $capabilityPrompt = null
    ) {
        $this->capabilityPrompt = $capabilityPrompt ?? app(CapabilityAnalysisPrompt::class);
    }

    /**
     * Gửi request generateContent tổng quát đến Gemini API.
     * Tách biệt với nghiệp vụ phân tích để các module khác (Speaking, Writing, v.v.) có thể tái sử dụng.
     *
     * @param  array<int, array{role?: string, parts: array<int, array{text: string}>}>  $contents
     * @param  array<string, mixed>  $generationConfig
     * @return array{
     *     success: bool,
     *     text?: string,
     *     finish_reason?: string,
     *     usage_metadata?: ?array<string, mixed>,
     *     http_status?: ?int,
     *     response_time_ms?: int,
     *     error?: array{
     *         code: string,
     *         message: string,
     *         http_status: ?int
     *     },
     *     metadata: array{
     *         model: ?string,
     *         http_status: ?int,
     *         response_time_ms?: int,
     *         finish_reason?: ?string,
     *         usage_metadata?: ?array<string, mixed>,
     *         error_code?: string
     *     }
     * }
     */
    public function sendGenerateContent(
        array $contents,
        ?string $systemInstruction = null,
        array $generationConfig = [],
        ?string $model = null
    ): array {
        $apiKey = $this->getApiKey();
        $targetModel = $model ?? $this->getModel();

        // 1. Kiểm tra cấu hình bắt buộc trước khi gửi request
        if ($apiKey === null || trim($apiKey) === '') {
            return $this->buildErrorResult(
                'MISSING_CONFIG',
                'Cấu hình Gemini API chưa đầy đủ: thiếu API Key (services.gemini.key).',
                null,
                $targetModel,
                0
            );
        }

        if ($targetModel === null || trim($targetModel) === '') {
            return $this->buildErrorResult(
                'MISSING_CONFIG',
                'Cấu hình Gemini API chưa đầy đủ: thiếu Model (services.gemini.model).',
                null,
                null,
                0
            );
        }

        $endpoint = $this->getEndpoint($targetModel);
        $connectTimeout = $this->getConnectTimeout();
        $timeout = $this->getTimeout();

        // 2. Chuẩn bị payload chuẩn theo tài liệu Gemini API generateContent
        $payload = [
            'contents' => $contents,
        ];

        if ($systemInstruction !== null && trim($systemInstruction) !== '') {
            $payload['systemInstruction'] = [
                'parts' => [
                    ['text' => $systemInstruction],
                ],
            ];
        }

        if (! empty($generationConfig)) {
            $payload['generationConfig'] = $generationConfig;
        }

        // 3. Gửi request HTTP (duy nhất 1 request, không retry, không chuyển model)
        $startTime = microtime(true);

        try {
            $response = Http::withHeaders([
                'x-goog-api-key' => $apiKey,
                'Content-Type' => 'application/json',
            ])
                ->connectTimeout($connectTimeout)
                ->timeout($timeout)
                ->post($endpoint, $payload);
        } catch (ConnectionException $e) {
            $durationMs = (int) round((microtime(true) - $startTime) * 1000);
            $msgLower = strtolower($e->getMessage());
            $isTimeout = str_contains($msgLower, 'timeout') || str_contains($msgLower, 'timed out');

            $code = $isTimeout ? 'TIMEOUT' : 'CONNECTION_ERROR';
            $message = $isTimeout
                ? 'Yêu cầu đến Gemini API bị quá thời gian chờ (timeout).'
                : 'Không thể kết nối đến máy chủ Gemini API.';

            $this->logSafeError($code, $message, null, $targetModel, $durationMs);

            return $this->buildErrorResult($code, $message, null, $targetModel, $durationMs);
        } catch (\Throwable $e) {
            $durationMs = (int) round((microtime(true) - $startTime) * 1000);
            $code = 'CONNECTION_ERROR';
            $message = 'Không thể kết nối đến máy chủ Gemini API.';

            $this->logSafeError($code, $message, null, $targetModel, $durationMs);

            return $this->buildErrorResult($code, $message, null, $targetModel, $durationMs);
        }

        $durationMs = (int) round((microtime(true) - $startTime) * 1000);
        $status = $response->status();

        // 4. Xử lý các mã trạng thái HTTP lỗi
        if ($response->failed()) {
            $errorCode = match ($status) {
                400 => 'BAD_REQUEST',
                401 => 'UNAUTHORIZED',
                403 => 'FORBIDDEN',
                404 => 'NOT_FOUND',
                429 => 'RATE_LIMIT_EXCEEDED',
                500, 502, 503, 504 => 'SERVER_ERROR',
                default => 'HTTP_ERROR',
            };

            $errorMessage = match ($status) {
                400 => 'Yêu cầu gửi đến Gemini API không hợp lệ (400).',
                401 => 'Xác thực Gemini API thất bại (401). Vui lòng kiểm tra API Key.',
                403 => 'Không có quyền truy cập Gemini API (403).',
                404 => "Model [{$targetModel}] hoặc endpoint Gemini API không khả dụng (404).",
                429 => 'Hệ thống AI đang quá tải hoặc vượt giới hạn yêu cầu (429). Vui lòng thử lại sau.',
                500, 502, 503, 504 => 'Dịch vụ Gemini API gặp sự cố phía máy chủ (5xx). Vui lòng thử lại sau.',
                default => "Yêu cầu Gemini API thất bại với mã trạng thái {$status}.",
            };

            $this->logSafeError($errorCode, $errorMessage, $status, $targetModel, $durationMs);

            return $this->buildErrorResult($errorCode, $errorMessage, $status, $targetModel, $durationMs);
        }

        // 5. Kiểm tra cấu trúc phản hồi JSON cơ bản từ Gemini
        $body = $response->json();
        if (! is_array($body)) {
            return $this->buildErrorResult(
                'INVALID_JSON',
                'Phản hồi từ Gemini API không đúng định dạng JSON.',
                $status,
                $targetModel,
                $durationMs
            );
        }

        $candidates = $body['candidates'] ?? [];
        if (! is_array($candidates) || empty($candidates)) {
            $blockReason = $body['promptFeedback']['blockReason'] ?? null;
            $code = $blockReason !== null ? 'RESPONSE_BLOCKED' : 'NO_CANDIDATES';
            $message = $blockReason !== null
                ? "Yêu cầu bị chặn bởi chính sách an toàn của Gemini API ({$blockReason})."
                : 'Gemini API không trả về bất kỳ kết quả phản hồi nào.';

            $this->logSafeError($code, $message, $status, $targetModel, $durationMs);

            return $this->buildErrorResult($code, $message, $status, $targetModel, $durationMs);
        }

        $candidate = $candidates[0];
        $finishReason = $candidate['finishReason'] ?? null;

        if ($finishReason === 'MAX_TOKENS') {
            return $this->buildErrorResult(
                'RESPONSE_TRUNCATED',
                'Phản hồi từ AI bị cắt ngắn do vượt quá giới hạn token đầu ra.',
                $status,
                $targetModel,
                $durationMs
            );
        }

        if (in_array($finishReason, ['SAFETY', 'RECITATION', 'BLOCKLIST', 'PROHIBITED_CONTENT', 'SPII'], true)) {
            return $this->buildErrorResult(
                'RESPONSE_BLOCKED',
                "Phản hồi từ AI bị chặn bởi chính sách an toàn ({$finishReason}).",
                $status,
                $targetModel,
                $durationMs
            );
        }

        if ($finishReason !== 'STOP') {
            return $this->buildErrorResult(
                'INVALID_FINISH_REASON',
                "Phản hồi AI kết thúc với lý do không hợp lệ: [{$finishReason}].",
                $status,
                $targetModel,
                $durationMs
            );
        }

        // 6. Xử lý an toàn content.parts: hỗ trợ nhiều text part, bỏ qua thought part
        $contentParts = $candidate['content']['parts'] ?? null;
        if (! is_array($contentParts) || empty($contentParts)) {
            return $this->buildErrorResult(
                'EMPTY_RESPONSE',
                'Nội dung phản hồi từ Gemini API không có parts hợp lệ.',
                $status,
                $targetModel,
                $durationMs
            );
        }

        $concatenatedText = '';
        $hasValidTextPart = false;

        foreach ($contentParts as $part) {
            if (! is_array($part)) {
                continue;
            }

            // Bỏ qua part suy luận nội bộ (thought = true) nếu có
            if (! empty($part['thought'])) {
                continue;
            }

            if (isset($part['text']) && is_string($part['text'])) {
                $concatenatedText .= $part['text'];
                $hasValidTextPart = true;
            }
        }

        $trimmedText = trim($concatenatedText);
        if (! $hasValidTextPart || $trimmedText === '') {
            return $this->buildErrorResult(
                'EMPTY_RESPONSE',
                'Nội dung phản hồi từ Gemini API bị rỗng hoặc không có text hợp lệ.',
                $status,
                $targetModel,
                $durationMs
            );
        }

        return [
            'success' => true,
            'text' => $trimmedText,
            'finish_reason' => $finishReason,
            'usage_metadata' => $body['usageMetadata'] ?? null,
            'http_status' => $status,
            'response_time_ms' => $durationMs,
            'metadata' => [
                'model' => $targetModel,
                'http_status' => $status,
                'response_time_ms' => $durationMs,
                'finish_reason' => $finishReason,
                'usage_metadata' => $body['usageMetadata'] ?? null,
            ],
        ];
    }

    /**
     * Nghiệp vụ phân tích năng lực người học Listening & Reading (BE-023).
     *
     * @param  array<string, mixed>  $analysisInput  Dữ liệu từ AiAnalysisDataService::buildAnalysisInput()
     * @return array{
     *     success: bool,
     *     data?: array<string, mixed>,
     *     sent_question_ids?: list<int>,
     *     error?: array{
     *         code: string,
     *         message: string,
     *         http_status: ?int
     *     },
     *     metadata: array<string, mixed>
     * }
     */
    /**
     * @param  array<string, mixed>  $analysisInput  Dữ liệu tổng hợp từ AiAnalysisDataService
     * @param  (callable(int, array<string, mixed>): (array<string, mixed>|bool))|null  $beforeSendCallback  Hook kiểm tra/giữ quota ngay trước khi gửi HTTP
     */
    public function analyzeCapability(array $analysisInput, ?callable $beforeSendCallback = null): array
    {
        // 0. Kiểm tra cấu hình bắt buộc trước khi chuẩn bị payload (thiếu config không tính quota)
        $apiKey = $this->getApiKey();
        $targetModel = $this->getModel();

        if ($apiKey === null || trim($apiKey) === '') {
            return [
                'success' => false,
                'error' => [
                    'code' => 'MISSING_CONFIG',
                    'message' => 'Cấu hình Gemini API chưa đầy đủ: thiếu API Key (services.gemini.key).',
                    'http_status' => null,
                ],
                'metadata' => [
                    'model' => $targetModel,
                    'http_status' => null,
                    'error_code' => 'MISSING_CONFIG',
                    'sent_question_ids' => [],
                ],
            ];
        }

        if ($targetModel === null || trim($targetModel) === '') {
            return [
                'success' => false,
                'error' => [
                    'code' => 'MISSING_CONFIG',
                    'message' => 'Cấu hình Gemini API chưa đầy đủ: thiếu Model (services.gemini.model).',
                    'http_status' => null,
                ],
                'metadata' => [
                    'model' => null,
                    'http_status' => null,
                    'error_code' => 'MISSING_CONFIG',
                    'sent_question_ids' => [],
                ],
            ];
        }

        // 1. Chuẩn bị payload dữ liệu sạch (loại bỏ thông tin định danh/nội bộ không cần thiết, đồng bộ sample_summary ngay)
        $cleanPayload = $this->prepareAnalysisPayload($analysisInput);

        // 2. Kiểm tra và áp dụng giới hạn kích thước / token budget
        $maxTokens = $this->getMaxInputTokens();
        $trimmedPayload = $this->trimPayloadToTokenBudget($cleanPayload, $maxTokens);

        // Nếu ngay cả khi loại bỏ toàn bộ câu mẫu mà payload tối thiểu vẫn vượt giới hạn -> trả lỗi an toàn
        $finalEstimatedTokens = $this->estimatePayloadTokens($trimmedPayload);
        if ($finalEstimatedTokens > $maxTokens) {
            $msg = 'Dữ liệu phân tích vượt quá giới hạn token đầu vào cho phép của hệ thống AI.';
            $this->logSafeError('PAYLOAD_TOO_LARGE', $msg, null, $targetModel, 0);

            return [
                'success' => false,
                'error' => [
                    'code' => 'PAYLOAD_TOO_LARGE',
                    'message' => $msg,
                    'http_status' => null,
                ],
                'metadata' => [
                    'model' => $targetModel,
                    'http_status' => null,
                    'error_code' => 'PAYLOAD_TOO_LARGE',
                    'sent_question_ids' => [],
                ],
            ];
        }

        // 3. Xác định tập question_id thực tế sẽ gửi đến AI để BE-023.2.3 có thể đối chiếu chứng cứ
        $sentQuestionIds = $this->getSentQuestionIds($trimmedPayload);

        // 4. Xây dựng prompt và instructions thông qua CapabilityAnalysisPrompt
        $promptBundle = $this->buildCapabilityPrompt($trimmedPayload);

        $contents = [
            [
                'role' => 'user',
                'parts' => [
                    ['text' => $promptBundle['user_prompt']],
                ],
            ],
        ];

        // 5. Chuẩn bị generationConfig
        $generationConfig = [
            'responseMimeType' => 'application/json',
            'temperature' => (float) config('ai_analysis.gemini.temperature', 0.2),
        ];

        if (config('ai_analysis.gemini.use_response_schema', true)) {
            $generationConfig['responseSchema'] = $this->getResponseSchema();
        }

        // 5.1. Thực hiện hook kiểm tra/giữ quota ngay trước thời điểm gửi HTTP request
        if ($beforeSendCallback !== null) {
            try {
                $quotaDecision = $beforeSendCallback($finalEstimatedTokens, [
                    'sent_question_ids' => $sentQuestionIds,
                    'model' => $targetModel,
                    'estimated_tokens' => $finalEstimatedTokens,
                ]);
            } catch (\Throwable) {
                $this->logSafeError('QUOTA_UNAVAILABLE', 'Lỗi ngoại lệ khi thực thi callback kiểm tra hoặc giữ quota.', null, $targetModel, 0);

                return [
                    'success' => false,
                    'error' => [
                        'code' => 'QUOTA_UNAVAILABLE',
                        'message' => 'Lỗi khi kiểm tra hoặc giữ quota AI trước khi gửi yêu cầu.',
                        'http_status' => null,
                    ],
                    'metadata' => [
                        'model' => $targetModel,
                        'http_status' => null,
                        'error_code' => 'QUOTA_UNAVAILABLE',
                        'sent_question_ids' => $sentQuestionIds,
                    ],
                ];
            }

            $isAllowed = is_array($quotaDecision)
                && array_key_exists('allowed', $quotaDecision)
                && $quotaDecision['allowed'] === true;

            if (! $isAllowed) {
                $errorCode = 'QUOTA_UNAVAILABLE';
                $errorMessage = 'Không đủ hạn mức quota AI để thực hiện yêu cầu.';

                if (is_array($quotaDecision)) {
                    if (! empty($quotaDecision['reason_code']) && is_string($quotaDecision['reason_code'])) {
                        $errorCode = $quotaDecision['reason_code'];
                    }
                    if (! empty($quotaDecision['message']) && is_string($quotaDecision['message'])) {
                        $errorMessage = $quotaDecision['message'];
                    }
                }

                $this->logSafeError($errorCode, $errorMessage, null, $targetModel, 0);

                return [
                    'success' => false,
                    'error' => [
                        'code' => $errorCode,
                        'message' => $errorMessage,
                        'http_status' => null,
                    ],
                    'metadata' => [
                        'model' => $targetModel,
                        'http_status' => null,
                        'error_code' => $errorCode,
                        'sent_question_ids' => $sentQuestionIds,
                        'quota' => is_array($quotaDecision) ? $quotaDecision : null,
                    ],
                ];
            }
        }

        // 6. Gửi request generateContent (duy nhất 1 request)
        $apiResult = $this->sendGenerateContent(
            $contents,
            $promptBundle['system_instruction'],
            $generationConfig,
            $targetModel
        );

        if (! $apiResult['success']) {
            return [
                'success' => false,
                'error' => $apiResult['error'],
                'metadata' => array_merge($apiResult['metadata'], [
                    'sent_question_ids' => $sentQuestionIds,
                ]),
            ];
        }

        // 7. Giải mã JSON và loại bỏ Markdown code fence hợp lệ nếu có
        $rawText = $apiResult['text'] ?? '';
        $decoded = $this->extractJsonFromResponse($rawText);

        if ($decoded === null) {
            $msg = 'Dữ liệu phản hồi từ AI không đúng định dạng JSON hợp lệ.';
            $this->logSafeError('INVALID_JSON', $msg, 200, $this->getModel(), $apiResult['response_time_ms'] ?? 0);

            return [
                'success' => false,
                'error' => [
                    'code' => 'INVALID_JSON',
                    'message' => $msg,
                    'http_status' => 200,
                ],
                'metadata' => array_merge($apiResult['metadata'], [
                    'sent_question_ids' => $sentQuestionIds,
                ]),
            ];
        }

        // 8. Kiểm tra cấu trúc hợp đồng đầu ra (các trường bắt buộc và kiểu dữ liệu cơ bản)
        $rawCleanJson = $this->getCleanJsonString($rawText);
        $validation = $this->validateAnalysisResponseStructure($decoded, $rawCleanJson);
        if (! $validation['valid']) {
            $errorCode = $validation['error_code'] ?? 'SCHEMA_INVALID';
            $errorMessage = $validation['message'] ?? 'Dữ liệu JSON phản hồi không thỏa mãn hợp đồng đầu ra.';

            $this->logSafeError($errorCode, $errorMessage, 200, $this->getModel(), $apiResult['response_time_ms'] ?? 0);

            return [
                'success' => false,
                'error' => [
                    'code' => $errorCode,
                    'message' => $errorMessage,
                    'http_status' => 200,
                ],
                'metadata' => array_merge($apiResult['metadata'], [
                    'sent_question_ids' => $sentQuestionIds,
                ]),
            ];
        }

        // 9. Trả kết quả thành công cùng metadata an toàn
        return [
            'success' => true,
            'data' => $decoded,
            'sent_question_ids' => $sentQuestionIds,
            'metadata' => array_merge($apiResult['metadata'], [
                'sent_questions_count' => count($sentQuestionIds),
            ]),
        ];
    }

    /**
     * Chuẩn bị dữ liệu phân tích sạch để gửi AI:
     * - Loại bỏ metadata nội bộ (anchor_attempt_id, data_fingerprint).
     * - Giữ nguyên overview, skills, 7 parts, question_sets, sample_questions.
     * - Áp dụng giới hạn 10 câu/Part và 70 câu toàn bộ.
     * - Đồng bộ sample_summary và loại bỏ question_sets mồ côi ngay tại bước này.
     * - Không thay đổi mảng đầu vào gốc.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function prepareAnalysisPayload(array $input): array
    {
        $payload = [];

        $payload['schema_version'] = $input['schema_version'] ?? '1.0';
        $payload['analysis_scope'] = $input['analysis_scope'] ?? 'CUMULATIVE_LR';

        // Chỉ gửi metadata cần thiết, không gửi anchor_attempt_id hoặc data_fingerprint
        $payload['metadata'] = [
            'data_cutoff_at' => $input['metadata']['data_cutoff_at'] ?? now()->toIso8601String(),
            'mastery_formula_version' => $input['metadata']['mastery_formula_version'] ?? '1.0',
            'analysis_language' => $input['metadata']['analysis_language'] ?? 'vi',
            'text_only' => true,
        ];

        $payload['overview'] = $input['overview'] ?? [];
        $payload['skills'] = $input['skills'] ?? [];
        $payload['parts'] = $input['parts'] ?? [];

        // Áp dụng giới hạn tối đa 10 câu/Part và 70 câu toàn bộ trước khi xử lý
        $sampleQuestions = $input['sample_questions'] ?? [];
        $partCounts = [];
        $filteredSamples = [];

        foreach ($sampleQuestions as $sq) {
            $part = (int) ($sq['part'] ?? 0);
            if (! isset($partCounts[$part])) {
                $partCounts[$part] = 0;
            }

            if ($partCounts[$part] < 10 && count($filteredSamples) < 70) {
                $partCounts[$part]++;
                $filteredSamples[] = $sq;
            }
        }

        $payload['sample_questions'] = $filteredSamples;
        $payload['question_sets'] = $input['question_sets'] ?? [];

        // Đồng bộ lại sample_summary và question_sets ngay sau bước giới hạn ban đầu
        $this->syncSampleSummary($payload);
        $this->pruneOrphanQuestionSets($payload);

        return $payload;
    }

    /**
     * Giảm dần số câu hỏi đại diện khi kích thước toàn bộ request vượt giới hạn token cho phép.
     * Ưu tiên giữ lại câu sai lặp lại và câu sai gần đây (bằng chứng điểm yếu quan trọng).
     * Cập nhật lại sample_summary cho các Part bị giảm câu và loại bỏ question_set mồ côi.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function trimPayloadToTokenBudget(array $payload, int $maxTokens): array
    {
        $currentPayload = $payload;

        while ($this->estimatePayloadTokens($currentPayload) > $maxTokens && ! empty($currentPayload['sample_questions'])) {
            // Tìm câu hỏi có độ ưu tiên thấp nhất để loại bỏ
            $dropIndex = $this->findLowestPrioritySampleIndex($currentPayload['sample_questions']);
            if ($dropIndex === null) {
                break;
            }

            array_splice($currentPayload['sample_questions'], $dropIndex, 1);

            // Cập nhật lại sample_summary cho 7 Part
            $this->syncSampleSummary($currentPayload);

            // Loại bỏ các question_set không còn được tham chiếu
            $this->pruneOrphanQuestionSets($currentPayload);
        }

        return $currentPayload;
    }

    /**
     * Tìm vị trí câu hỏi đại diện có độ ưu tiên thấp nhất để loại bớt khi vượt token:
     * - Dựa vào encounter_summary.wrong để xác định số lần sai thực tế (thay vì total).
     * - Phân biệt câu bỏ trống (unanswered = true) và câu thực sự chọn sai:
     *   1. Câu bỏ trống (unanswered = true) -> độ ưu tiên thấp nhất, loại trước.
     *   2. Câu đúng lần đầu (is_correct = true, wrong = 0) -> loại tiếp theo.
     *   3. Câu cải thiện (is_correct = true, wrong > 0) -> loại sau câu đúng lần đầu.
     *   4. Câu sai mới gặp 1 lần (is_correct = false, unanswered = false, wrong <= 1) -> ưu tiên giữ.
     *   5. Câu sai lặp lại (is_correct = false, unanswered = false, wrong > 1) -> giữ lại lâu nhất.
     * - Cân bằng giữa các Part: Part đang có nhiều câu hơn sẽ được ưu tiên loại bớt.
     *
     * @param  list<array<string, mixed>>  $samples
     */
    public function findLowestPrioritySampleIndex(array $samples): ?int
    {
        if (empty($samples)) {
            return null;
        }

        // Đếm số câu theo Part
        $partCounts = [];
        foreach ($samples as $s) {
            $p = (int) ($s['part'] ?? 0);
            $partCounts[$p] = ($partCounts[$p] ?? 0) + 1;
        }

        $bestIndex = null;
        $bestScore = PHP_INT_MAX;

        foreach ($samples as $idx => $s) {
            $isCorrect = (bool) ($s['is_correct'] ?? false);
            $unanswered = (bool) ($s['unanswered'] ?? false);
            $encSummary = $s['encounter_summary'] ?? [];
            $wrongCount = (int) ($encSummary['wrong'] ?? 0);
            $part = (int) ($s['part'] ?? 0);
            $partCount = $partCounts[$part] ?? 1;

            // Phân loại tier ưu tiên giữ lại (tier càng thấp càng dễ bị loại bỏ trước):
            // Tier 5:  Câu bỏ trống (không phải bằng chứng sai kiến thức) -> loại đầu tiên
            // Tier 10: Câu đúng lần đầu (wrong = 0) -> loại sớm
            // Tier 20: Câu đã cải thiện (từng sai, hiện tại đúng) -> giữ tốt hơn câu đúng lần đầu
            // Tier 30: Câu thực sự sai mới gặp 1 lần (wrong <= 1) -> ưu tiên cao
            // Tier 40: Câu thực sự sai lặp lại (wrong > 1) -> ưu tiên cao nhất, giữ lâu nhất
            $tier = 5;
            if ($unanswered) {
                $tier = 5;
            } elseif ($isCorrect && $wrongCount === 0) {
                $tier = 10;
            } elseif ($isCorrect && $wrongCount > 0) {
                $tier = 20;
            } elseif (! $isCorrect && $wrongCount <= 1) {
                $tier = 30;
            } elseif (! $isCorrect && $wrongCount > 1) {
                $tier = 40;
            }

            // Trừ điểm dựa trên partCount (Part có càng nhiều câu thì điểm càng giảm để ưu tiên loại)
            $score = $tier * 100 - $partCount;

            if ($score < $bestScore) {
                $bestScore = $score;
                $bestIndex = $idx;
            }
        }

        return $bestIndex;
    }

    /**
     * Đồng bộ lại trường sample_summary trong mảng parts sau khi loại bỏ bớt câu mẫu.
     *
     * @param  array<string, mixed>  $payload
     */
    public function syncSampleSummary(array &$payload): void
    {
        $partSamples = [];
        $partExplanations = [];

        foreach ($payload['sample_questions'] ?? [] as $sq) {
            $p = (int) ($sq['part'] ?? 0);
            $partSamples[$p] = ($partSamples[$p] ?? 0) + 1;
            if (! empty($sq['explanation'])) {
                $partExplanations[$p] = true;
            }
        }

        if (isset($payload['parts']) && is_array($payload['parts'])) {
            foreach ($payload['parts'] as &$partItem) {
                $p = (int) ($partItem['part'] ?? 0);
                $partItem['sample_summary'] = [
                    'sample_count' => $partSamples[$p] ?? 0,
                    'has_explanation' => $partExplanations[$p] ?? false,
                ];
            }
            unset($partItem);
        }
    }

    /**
     * Loại bỏ các question_set không còn được tham chiếu bởi bất kỳ sample_question nào.
     *
     * @param  array<string, mixed>  $payload
     */
    public function pruneOrphanQuestionSets(array &$payload): void
    {
        $activeSetIds = [];
        foreach ($payload['sample_questions'] ?? [] as $sq) {
            if (! empty($sq['question_set_id'])) {
                $activeSetIds[(int) $sq['question_set_id']] = true;
            }
        }

        $filteredSets = [];
        foreach ($payload['question_sets'] ?? [] as $qs) {
            $setId = (int) ($qs['question_set_id'] ?? 0);
            if (isset($activeSetIds[$setId])) {
                $filteredSets[] = $qs;
            }
        }

        $payload['question_sets'] = $filteredSets;
    }

    /**
     * Ước lượng tổng số token của toàn bộ request gửi đi (gồm instruction, prompt, catalog, schema và payload data).
     *
     * @param  array<string, mixed>  $payload
     */
    public function estimatePayloadTokens(array $payload): int
    {
        $promptBundle = $this->buildCapabilityPrompt($payload);
        $fullText = $promptBundle['system_instruction']."\n".$promptBundle['user_prompt'];

        if (config('ai_analysis.gemini.use_response_schema', true)) {
            $fullText .= "\n".(json_encode($this->getResponseSchema(), JSON_UNESCAPED_UNICODE) ?: '');
        }

        return $this->estimateTokenCount($fullText);
    }

    /**
     * Ước lượng số lượng token nội bộ dựa trên độ dài văn bản UTF-8 và hệ số cấu hình.
     */
    public function estimateTokenCount(string $text): int
    {
        $charsPerToken = $this->getCharsPerToken();
        $charCount = mb_strlen($text, 'UTF-8');

        return (int) ceil($charCount / max($charsPerToken, 1.0));
    }

    /**
     * Trích xuất danh sách ID câu hỏi thực tế có trong payload gửi AI.
     *
     * @param  array<string, mixed>  $payload
     * @return list<int>
     */
    public function getSentQuestionIds(array $payload): array
    {
        $ids = [];
        foreach ($payload['sample_questions'] ?? [] as $sq) {
            if (isset($sq['question_id']) && is_numeric($sq['question_id'])) {
                $ids[] = (int) $sq['question_id'];
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Xây dựng nội dung prompt nội bộ và system instruction.
     * Gọi sang lớp CapabilityAnalysisPrompt để thực hiện.
     *
     * @param  array<string, mixed>  $payloadData
     * @return array{
     *     system_instruction: string,
     *     user_prompt: string
     * }
     */
    public function buildCapabilityPrompt(array $payloadData): array
    {
        return $this->capabilityPrompt->build($payloadData);
    }

    /**
     * Bóc tách JSON từ văn bản phản hồi của AI.
     * Xử lý trường hợp phản hồi có chứa Markdown code fence ```json ... ``` hoặc ``` ... ```.
     *
     * @return ?array<string, mixed>
     */
    public function extractJsonFromResponse(string $rawText): ?array
    {
        $trimmed = $this->getCleanJsonString($rawText);

        if (! json_validate($trimmed)) {
            return null;
        }

        $decoded = json_decode($trimmed, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Loại bỏ Markdown code fence hợp lệ bao ngoài văn bản JSON.
     */
    public function getCleanJsonString(string $rawText): string
    {
        $trimmed = trim($rawText);

        if (preg_match('/^```(?:json)?\s*([\s\S]*?)\s*```$/i', $trimmed, $matches) === 1) {
            return trim($matches[1]);
        }

        return $trimmed;
    }

    /**
     * Kiểm tra cấu trúc JSON phản hồi từ AI theo hợp đồng đặc tả Section 9:
     * - Bắt buộc đủ 6 trường cấp cao: schema_version, summary, strengths, part_insights, weak_points, recommendations.
     * - Kiểm tra các trường danh sách phải là JSON array đúng cấu trúc (không chấp nhận JSON object thay thế JSON array).
     * - Kiểm tra nghiêm ngặt kiểu dữ liệu:
     *   + part phải là số nguyên thực sự từ 1 đến 7 (không nhận chuỗi số, float, boolean, null).
     *   + Các trường văn bản phải là chuỗi (string).
     *   + evidence_question_ids phải là mảng chứa các số nguyên (int).
     *   + category và subcategory có thể là string hoặc null.
     *
     * @param  array<string, mixed>  $decoded
     * @return array{valid: bool, error_code?: string, message?: string}
     */
    public function validateAnalysisResponseStructure(array $decoded, ?string $rawJsonString = null): array
    {
        $requiredTopFields = [
            'schema_version',
            'summary',
            'strengths',
            'part_insights',
            'weak_points',
            'recommendations',
        ];

        foreach ($requiredTopFields as $field) {
            if (! array_key_exists($field, $decoded)) {
                return [
                    'valid' => false,
                    'error_code' => 'SCHEMA_MISSING_REQUIRED_FIELDS',
                    'message' => "JSON phản hồi thiếu trường bắt buộc: [{$field}].",
                ];
            }
        }

        if (! is_string($decoded['schema_version']) || ! is_string($decoded['summary'])) {
            return [
                'valid' => false,
                'error_code' => 'SCHEMA_INVALID_DATA_TYPE',
                'message' => 'Các trường schema_version và summary phải có kiểu dữ liệu là chuỗi (string).',
            ];
        }

        // Kiểm tra 4 trường danh sách: phải là mảng và là JSON array (list), không chấp nhận object
        $listFields = ['strengths', 'part_insights', 'weak_points', 'recommendations'];
        foreach ($listFields as $lf) {
            if (! is_array($decoded[$lf]) || ! array_is_list($decoded[$lf])) {
                return [
                    'valid' => false,
                    'error_code' => 'SCHEMA_INVALID_DATA_TYPE',
                    'message' => "Trường [{$lf}] phải là một JSON array, không được là JSON object.",
                ];
            }
        }

        // Nếu có chuỗi JSON gốc, kiểm tra sâu cấu trúc AST để phân biệt {} rỗng với [] rỗng
        if ($rawJsonString !== null && $rawJsonString !== '') {
            $rawObj = json_decode($rawJsonString, false);
            if (is_object($rawObj)) {
                foreach ($listFields as $lf) {
                    if (property_exists($rawObj, $lf) && ! is_array($rawObj->{$lf})) {
                        return [
                            'valid' => false,
                            'error_code' => 'SCHEMA_INVALID_DATA_TYPE',
                            'message' => "Trường [{$lf}] phải là JSON array, không được là JSON object.",
                        ];
                    }
                }

                // Kiểm tra evidence_question_ids trong strengths không được là JSON object
                if (isset($rawObj->strengths) && is_array($rawObj->strengths)) {
                    foreach ($rawObj->strengths as $sIdx => $sItem) {
                        if (is_object($sItem) && property_exists($sItem, 'evidence_question_ids') && ! is_array($sItem->evidence_question_ids)) {
                            return [
                                'valid' => false,
                                'error_code' => 'SCHEMA_INVALID_DATA_TYPE',
                                'message' => "Trường evidence_question_ids trong strengths[{$sIdx}] phải là JSON array, không được là JSON object.",
                            ];
                        }
                    }
                }

                // Kiểm tra evidence_question_ids trong weak_points không được là JSON object
                if (isset($rawObj->weak_points) && is_array($rawObj->weak_points)) {
                    foreach ($rawObj->weak_points as $wIdx => $wItem) {
                        if (is_object($wItem) && property_exists($wItem, 'evidence_question_ids') && ! is_array($wItem->evidence_question_ids)) {
                            return [
                                'valid' => false,
                                'error_code' => 'SCHEMA_INVALID_DATA_TYPE',
                                'message' => "Trường evidence_question_ids trong weak_points[{$wIdx}] phải là JSON array, không được là JSON object.",
                            ];
                        }
                    }
                }
            }
        }

        // 1. Kiểm tra từng phần tử của strengths
        foreach ($decoded['strengths'] as $idx => $item) {
            if (! is_array($item) || array_is_list($item)) {
                return [
                    'valid' => false,
                    'error_code' => 'SCHEMA_INVALID_DATA_TYPE',
                    'message' => "Phần tử strengths[{$idx}] phải là một object.",
                ];
            }
            $req = ['skill_code', 'part', 'title', 'description', 'evidence_question_ids'];
            foreach ($req as $f) {
                if (! array_key_exists($f, $item)) {
                    return [
                        'valid' => false,
                        'error_code' => 'SCHEMA_MISSING_REQUIRED_FIELDS',
                        'message' => "Phần tử strengths[{$idx}] thiếu trường bắt buộc [{$f}].",
                    ];
                }
            }
            // Kiểm tra nghiêm ngặt kiểu số nguyên cho part
            if (! is_int($item['part']) || $item['part'] < 1 || $item['part'] > 7) {
                return [
                    'valid' => false,
                    'error_code' => 'SCHEMA_INVALID_DATA_TYPE',
                    'message' => "Trường part trong strengths[{$idx}] phải là số nguyên từ 1 đến 7.",
                ];
            }
            if (! is_string($item['skill_code']) || ! in_array($item['skill_code'], ['LISTENING', 'READING'], true)) {
                return [
                    'valid' => false,
                    'error_code' => 'SCHEMA_INVALID_DATA_TYPE',
                    'message' => "Trường skill_code trong strengths[{$idx}] không hợp lệ.",
                ];
            }
            if (! is_string($item['title']) || ! is_string($item['description'])) {
                return [
                    'valid' => false,
                    'error_code' => 'SCHEMA_INVALID_DATA_TYPE',
                    'message' => "Trường title và description trong strengths[{$idx}] phải là chuỗi.",
                ];
            }
            if (! is_array($item['evidence_question_ids']) || ! array_is_list($item['evidence_question_ids'])) {
                return [
                    'valid' => false,
                    'error_code' => 'SCHEMA_INVALID_DATA_TYPE',
                    'message' => "Trường evidence_question_ids trong strengths[{$idx}] phải là JSON array.",
                ];
            }
            foreach ($item['evidence_question_ids'] as $qIdx => $qid) {
                if (! is_int($qid)) {
                    return [
                        'valid' => false,
                        'error_code' => 'SCHEMA_INVALID_DATA_TYPE',
                        'message' => "Phần tử evidence_question_ids[{$qIdx}] trong strengths[{$idx}] phải là số nguyên.",
                    ];
                }
            }
        }

        // 2. Kiểm tra từng phần tử của part_insights
        foreach ($decoded['part_insights'] as $idx => $item) {
            if (! is_array($item) || array_is_list($item)) {
                return [
                    'valid' => false,
                    'error_code' => 'SCHEMA_INVALID_DATA_TYPE',
                    'message' => "Phần tử part_insights[{$idx}] phải là một object.",
                ];
            }
            $req = ['part', 'analysis_level', 'comment'];
            foreach ($req as $f) {
                if (! array_key_exists($f, $item)) {
                    return [
                        'valid' => false,
                        'error_code' => 'SCHEMA_MISSING_REQUIRED_FIELDS',
                        'message' => "Phần tử part_insights[{$idx}] thiếu trường bắt buộc [{$f}].",
                    ];
                }
            }
            if (! is_int($item['part']) || $item['part'] < 1 || $item['part'] > 7) {
                return [
                    'valid' => false,
                    'error_code' => 'SCHEMA_INVALID_DATA_TYPE',
                    'message' => "Trường part trong part_insights[{$idx}] phải là số nguyên từ 1 đến 7.",
                ];
            }
            if (! is_string($item['analysis_level']) || ! in_array($item['analysis_level'], ['GENERAL', 'DETAILED'], true)) {
                return [
                    'valid' => false,
                    'error_code' => 'SCHEMA_INVALID_DATA_TYPE',
                    'message' => "Trường analysis_level trong part_insights[{$idx}] không hợp lệ.",
                ];
            }
            if (! is_string($item['comment'])) {
                return [
                    'valid' => false,
                    'error_code' => 'SCHEMA_INVALID_DATA_TYPE',
                    'message' => "Trường comment trong part_insights[{$idx}] phải là chuỗi.",
                ];
            }
        }

        // 3. Kiểm tra từng phần tử của weak_points
        foreach ($decoded['weak_points'] as $idx => $item) {
            if (! is_array($item) || array_is_list($item)) {
                return [
                    'valid' => false,
                    'error_code' => 'SCHEMA_INVALID_DATA_TYPE',
                    'message' => "Phần tử weak_points[{$idx}] phải là một object.",
                ];
            }
            $req = ['weakness_code', 'skill_code', 'part', 'analysis_level', 'title', 'reason', 'evidence_question_ids', 'confidence'];
            foreach ($req as $f) {
                if (! array_key_exists($f, $item)) {
                    return [
                        'valid' => false,
                        'error_code' => 'SCHEMA_MISSING_REQUIRED_FIELDS',
                        'message' => "Phần tử weak_points[{$idx}] thiếu trường bắt buộc [{$f}].",
                    ];
                }
            }
            if (! is_int($item['part']) || $item['part'] < 1 || $item['part'] > 7) {
                return [
                    'valid' => false,
                    'error_code' => 'SCHEMA_INVALID_DATA_TYPE',
                    'message' => "Trường part trong weak_points[{$idx}] phải là số nguyên từ 1 đến 7.",
                ];
            }
            if (! is_string($item['weakness_code']) || ! is_string($item['title']) || ! is_string($item['reason'])) {
                return [
                    'valid' => false,
                    'error_code' => 'SCHEMA_INVALID_DATA_TYPE',
                    'message' => "Các trường weakness_code, title, reason trong weak_points[{$idx}] phải là chuỗi.",
                ];
            }
            if (! is_string($item['skill_code']) || ! in_array($item['skill_code'], ['LISTENING', 'READING'], true)) {
                return [
                    'valid' => false,
                    'error_code' => 'SCHEMA_INVALID_DATA_TYPE',
                    'message' => "Trường skill_code trong weak_points[{$idx}] không hợp lệ.",
                ];
            }
            if (! is_string($item['analysis_level']) || ! in_array($item['analysis_level'], ['GENERAL', 'DETAILED'], true)) {
                return [
                    'valid' => false,
                    'error_code' => 'SCHEMA_INVALID_DATA_TYPE',
                    'message' => "Trường analysis_level trong weak_points[{$idx}] không hợp lệ.",
                ];
            }
            if (! is_string($item['confidence']) || ! in_array($item['confidence'], ['LOW', 'MEDIUM', 'HIGH'], true)) {
                return [
                    'valid' => false,
                    'error_code' => 'SCHEMA_INVALID_DATA_TYPE',
                    'message' => "Trường confidence trong weak_points[{$idx}] không hợp lệ.",
                ];
            }
            if (array_key_exists('category', $item) && $item['category'] !== null && ! is_string($item['category'])) {
                return [
                    'valid' => false,
                    'error_code' => 'SCHEMA_INVALID_DATA_TYPE',
                    'message' => "Trường category trong weak_points[{$idx}] phải là chuỗi hoặc null.",
                ];
            }
            if (array_key_exists('subcategory', $item) && $item['subcategory'] !== null && ! is_string($item['subcategory'])) {
                return [
                    'valid' => false,
                    'error_code' => 'SCHEMA_INVALID_DATA_TYPE',
                    'message' => "Trường subcategory trong weak_points[{$idx}] phải là chuỗi hoặc null.",
                ];
            }
            if (! is_array($item['evidence_question_ids']) || ! array_is_list($item['evidence_question_ids'])) {
                return [
                    'valid' => false,
                    'error_code' => 'SCHEMA_INVALID_DATA_TYPE',
                    'message' => "Trường evidence_question_ids trong weak_points[{$idx}] phải là JSON array.",
                ];
            }
            foreach ($item['evidence_question_ids'] as $qIdx => $qid) {
                if (! is_int($qid)) {
                    return [
                        'valid' => false,
                        'error_code' => 'SCHEMA_INVALID_DATA_TYPE',
                        'message' => "Phần tử evidence_question_ids[{$qIdx}] trong weak_points[{$idx}] phải là số nguyên.",
                    ];
                }
            }
        }

        // 4. Kiểm tra từng phần tử của recommendations
        foreach ($decoded['recommendations'] as $idx => $item) {
            if (! is_array($item) || array_is_list($item)) {
                return [
                    'valid' => false,
                    'error_code' => 'SCHEMA_INVALID_DATA_TYPE',
                    'message' => "Phần tử recommendations[{$idx}] phải là một object.",
                ];
            }
            $req = ['weakness_code', 'skill_code', 'part', 'suggestion', 'recommended_count'];
            foreach ($req as $f) {
                if (! array_key_exists($f, $item)) {
                    return [
                        'valid' => false,
                        'error_code' => 'SCHEMA_MISSING_REQUIRED_FIELDS',
                        'message' => "Phần tử recommendations[{$idx}] thiếu trường bắt buộc [{$f}].",
                    ];
                }
            }
            if (! is_int($item['part']) || $item['part'] < 1 || $item['part'] > 7) {
                return [
                    'valid' => false,
                    'error_code' => 'SCHEMA_INVALID_DATA_TYPE',
                    'message' => "Trường part trong recommendations[{$idx}] phải là số nguyên từ 1 đến 7.",
                ];
            }
            if (! is_string($item['weakness_code']) || ! is_string($item['suggestion'])) {
                return [
                    'valid' => false,
                    'error_code' => 'SCHEMA_INVALID_DATA_TYPE',
                    'message' => "Các trường weakness_code và suggestion trong recommendations[{$idx}] phải là chuỗi.",
                ];
            }
            if (! is_string($item['skill_code']) || ! in_array($item['skill_code'], ['LISTENING', 'READING'], true)) {
                return [
                    'valid' => false,
                    'error_code' => 'SCHEMA_INVALID_DATA_TYPE',
                    'message' => "Trường skill_code trong recommendations[{$idx}] không hợp lệ.",
                ];
            }
            if (! is_int($item['recommended_count']) || $item['recommended_count'] < 1) {
                return [
                    'valid' => false,
                    'error_code' => 'SCHEMA_INVALID_DATA_TYPE',
                    'message' => "Trường recommended_count trong recommendations[{$idx}] phải là số nguyên dương.",
                ];
            }
        }

        return ['valid' => true];
    }

    /**
     * Cấu hình responseSchema cho Gemini structured output.
     * Gọi sang CapabilityAnalysisPrompt để lấy schema.
     *
     * @return array<string, mixed>
     */
    public function getResponseSchema(): array
    {
        return $this->capabilityPrompt->getResponseSchema();
    }

    /**
     * Đọc API Key từ config dịch vụ.
     */
    public function getApiKey(): ?string
    {
        return config('services.gemini.key');
    }

    /**
     * Đọc model từ config dịch vụ.
     */
    public function getModel(): ?string
    {
        return config('services.gemini.model');
    }

    /**
     * Endpoint URL chuẩn của Gemini API generateContent.
     */
    public function getEndpoint(?string $model = null): string
    {
        $baseEndpoint = rtrim((string) config('ai_analysis.gemini.endpoint', 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $targetModel = $model ?? $this->getModel() ?? 'gemini-3.5-flash-lite';

        return "{$baseEndpoint}/models/{$targetModel}:generateContent";
    }

    /**
     * Thời gian chờ kết nối (giây).
     */
    public function getConnectTimeout(): int
    {
        return (int) config('ai_analysis.gemini.connect_timeout', 10);
    }

    /**
     * Thời gian chờ phản hồi tối đa (giây).
     */
    public function getTimeout(): int
    {
        return (int) config('ai_analysis.gemini.timeout', 60);
    }

    /**
     * Ngưỡng token tối đa cho toàn bộ payload đầu vào.
     */
    public function getMaxInputTokens(): int
    {
        return (int) config('ai_analysis.gemini.max_input_tokens', 30000);
    }

    /**
     * Tỉ lệ ký tự ước tính trên mỗi token.
     */
    public function getCharsPerToken(): float
    {
        return (float) config('ai_analysis.gemini.chars_per_token', 3.5);
    }

    /**
     * Ghi log an toàn: KHÔNG log API key, header xác thực, dữ liệu học tập cá nhân, hoặc raw exception message.
     */
    protected function logSafeError(string $errorCode, string $message, ?int $httpStatus, ?string $model, int $durationMs): void
    {
        Log::warning('Gemini API Error', [
            'error_code' => $errorCode,
            'message' => $message,
            'http_status' => $httpStatus,
            'model' => $model,
            'response_time_ms' => $durationMs,
        ]);
    }

    /**
     * Helper tạo mảng lỗi có cấu trúc chuẩn.
     *
     * @return array{
     *     success: false,
     *     error: array{code: string, message: string, http_status: ?int},
     *     metadata: array{model: ?string, http_status: ?int, response_time_ms: int, error_code: string}
     * }
     */
    protected function buildErrorResult(string $code, string $message, ?int $status, ?string $model, int $durationMs): array
    {
        return [
            'success' => false,
            'error' => [
                'code' => $code,
                'message' => $message,
                'http_status' => $status,
            ],
            'metadata' => [
                'model' => $model,
                'http_status' => $status,
                'response_time_ms' => $durationMs,
                'error_code' => $code,
            ],
        ];
    }
}
