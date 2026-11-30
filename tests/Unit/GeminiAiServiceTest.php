<?php

namespace Tests\Unit;

use App\Prompts\CapabilityAnalysisPrompt;
use App\Services\GeminiAiService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeminiAiServiceTest extends TestCase
{
    private GeminiAiService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();

        // Cấu hình mock mặc định an toàn cho test
        Config::set('services.gemini.key', 'test-gemini-key-12345');
        Config::set('services.gemini.model', 'gemini-3.5-flash-lite');
        Config::set('ai_analysis.gemini.endpoint', 'https://generativelanguage.googleapis.com/v1beta');
        Config::set('ai_analysis.gemini.connect_timeout', 10);
        Config::set('ai_analysis.gemini.timeout', 60);
        Config::set('ai_analysis.gemini.max_input_tokens', 30000);
        Config::set('ai_analysis.gemini.chars_per_token', 3.5);
        Config::set('ai_analysis.gemini.use_response_schema', true);
        Config::set('ai_analysis.limits.weakness_threshold', 60.0);

        $this->service = new GeminiAiService;
    }

    /**
     * Helper tạo dữ liệu phân tích mẫu đầy đủ 7 Part.
     *
     * @return array<string, mixed>
     */
    private function createSampleAnalysisInput(): array
    {
        $parts = [];
        for ($p = 1; $p <= 7; $p++) {
            $parts[] = [
                'part' => $p,
                'skill_code' => $p <= 4 ? 'LISTENING' : 'READING',
                'total_responses' => 50,
                'unique_questions' => 40,
                'correct' => 30,
                'wrong' => 18,
                'unanswered' => 2,
                'accuracy' => 60.0,
                'mastery_components' => [
                    'weighted_accuracy' => 62.0,
                    'recent_weighted_accuracy' => 65.0,
                    'first_attempt_accuracy' => 55.0,
                ],
                'mastery' => 61.3,
                'mastery_level' => 'AVERAGE',
                'confidence' => 'MEDIUM',
                'difficulty_stats' => null,
                'sample_summary' => [
                    'sample_count' => 1,
                    'has_explanation' => true,
                ],
            ];
        }

        return [
            'schema_version' => '1.0',
            'analysis_scope' => 'CUMULATIVE_LR',
            'metadata' => [
                'anchor_attempt_id' => 120,
                'data_cutoff_at' => '2026-11-28T20:30:00+07:00',
                'mastery_formula_version' => '1.0',
                'analysis_language' => 'vi',
                'text_only' => true,
                'data_fingerprint' => 'fingerprint-sha256-test',
            ],
            'overview' => [
                'total_attempts' => 15,
                'total_question_responses' => 300,
                'total_unique_questions' => 250,
                'total_correct' => 180,
                'overall_accuracy' => 60.0,
                'session_counts' => [
                    'PRACTICE' => 12,
                    'PRACTICE_PART' => 2,
                    'FULL_TEST' => 1,
                ],
            ],
            'skills' => [
                ['skill_code' => 'LISTENING', 'mastery' => 65.0, 'evaluated_parts' => 4, 'total_parts' => 4],
                ['skill_code' => 'READING', 'mastery' => 53.0, 'evaluated_parts' => 3, 'total_parts' => 3],
            ],
            'parts' => $parts,
            'question_sets' => [
                [
                    'question_set_id' => 10,
                    'part' => 6,
                    'transcript' => null,
                    'stimulus_text' => 'Passage text for set 10.',
                ],
            ],
            'sample_questions' => [
                [
                    'question_id' => 501,
                    'part' => 5,
                    'question_set_id' => null,
                    'difficulty' => null,
                    'content' => 'She is responsible ___ the project.',
                    'options' => ['A' => 'to', 'B' => 'for', 'C' => 'at', 'D' => 'with'],
                    'selected_answer' => 'A',
                    'correct_answer' => 'B',
                    'is_correct' => false,
                    'explanation' => 'Responsible for something.',
                    'encounter_number' => 1,
                    'session_type' => 'PRACTICE',
                    'unanswered' => false,
                    'encounter_summary' => ['total' => 1, 'correct' => 0, 'wrong' => 1, 'unanswered' => 0],
                ],
                [
                    'question_id' => 601,
                    'part' => 6,
                    'question_set_id' => 10,
                    'difficulty' => null,
                    'content' => 'Choose the best connector.',
                    'options' => ['A' => 'However', 'B' => 'Therefore'],
                    'selected_answer' => 'A',
                    'correct_answer' => 'B',
                    'is_correct' => false,
                    'explanation' => 'Cần liên từ nguyên nhân kết quả.',
                    'encounter_number' => 2,
                    'session_type' => 'PRACTICE_PART',
                    'unanswered' => false,
                    'encounter_summary' => ['total' => 2, 'correct' => 0, 'wrong' => 2, 'unanswered' => 0],
                ],
            ],
        ];
    }

    /**
     * Helper tạo phản hồi JSON Gemini hợp lệ.
     *
     * @param  array<string, mixed>|string  $jsonBody
     * @return array<string, mixed>
     */
    private function createGeminiApiResponse(array|string $jsonBody, string $finishReason = 'STOP'): array
    {
        $text = is_array($jsonBody) ? json_encode($jsonBody, JSON_UNESCAPED_UNICODE) : $jsonBody;

        return [
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            ['text' => $text],
                        ],
                        'role' => 'model',
                    ],
                    'finishReason' => $finishReason,
                    'index' => 0,
                ],
            ],
            'usageMetadata' => [
                'promptTokenCount' => 1200,
                'candidatesTokenCount' => 350,
                'totalTokenCount' => 1550,
            ],
            'modelVersion' => 'gemini-3.5-flash-lite',
        ];
    }

    /**
     * Helper tạo JSON kết quả phân tích chuẩn theo đặc tả Section 9.
     *
     * @return array<string, mixed>
     */
    private function createValidAnalysisJson(): array
    {
        return [
            'schema_version' => '1.0',
            'summary' => 'Người học có kỹ năng Listening tốt hơn Reading, cần cải thiện liên kết câu ở Part 6.',
            'strengths' => [
                [
                    'skill_code' => 'LISTENING',
                    'part' => 1,
                    'title' => 'Mô tả hành động tốt',
                    'description' => 'Nắm chắc các động từ mô tả hành động nhân vật trong tranh.',
                    'evidence_question_ids' => [],
                ],
            ],
            'part_insights' => [
                [
                    'part' => 6,
                    'analysis_level' => 'GENERAL',
                    'comment' => 'Điểm số Part 6 chưa cao, cần lưu ý liên kết ý giữa các câu.',
                ],
            ],
            'weak_points' => [
                [
                    'weakness_code' => 'P6_COHERENCE',
                    'skill_code' => 'READING',
                    'part' => 6,
                    'analysis_level' => 'DETAILED',
                    'category' => null,
                    'subcategory' => null,
                    'title' => 'Liên kết đoạn văn',
                    'reason' => 'Thường chọn sai liên từ và câu điền vào chỗ trống.',
                    'evidence_question_ids' => [601],
                    'confidence' => 'MEDIUM',
                ],
            ],
            'recommendations' => [
                [
                    'weakness_code' => 'P6_COHERENCE',
                    'skill_code' => 'READING',
                    'part' => 6,
                    'suggestion' => 'Luyện tập thêm 10 câu hỏi Part 6.',
                    'recommended_count' => 10,
                ],
            ],
        ];
    }

    // ------------------------------------------------------------------------
    // Nhóm 1: Kiểm tra cấu hình và Endpoint (Test 1 - 4)
    // ------------------------------------------------------------------------

    /**
     * Test 1: Gọi đúng endpoint và model từ cấu hình.
     */
    public function test_calls_correct_endpoint_and_model_from_config(): void
    {
        Config::set('services.gemini.model', 'gemini-3.5-flash-lite');
        $expectedUrl = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent';

        Http::fake([
            $expectedUrl => Http::response($this->createGeminiApiResponse($this->createValidAnalysisJson()), 200),
        ]);

        $res = $this->service->analyzeCapability($this->createSampleAnalysisInput());

        $this->assertTrue($res['success']);
        Http::assertSent(fn (Request $request) => $request->url() === $expectedUrl);
    }

    /**
     * Test 2: Đọc đúng API Key từ cấu hình và truyền qua header x-goog-api-key.
     */
    public function test_reads_correct_api_key_from_config(): void
    {
        Config::set('services.gemini.key', 'my-secret-gemini-api-key');

        Http::fake([
            '*' => Http::response($this->createGeminiApiResponse($this->createValidAnalysisJson()), 200),
        ]);

        $res = $this->service->analyzeCapability($this->createSampleAnalysisInput());

        $this->assertTrue($res['success']);
        Http::assertSent(function (Request $request) {
            return $request->hasHeader('x-goog-api-key', 'my-secret-gemini-api-key');
        });
    }

    /**
     * Test 3: Thiếu API Key thì trả lỗi rõ ràng, không gửi request.
     */
    public function test_aborts_without_sending_request_when_api_key_is_missing(): void
    {
        Config::set('services.gemini.key', null);

        Http::fake();

        $res = $this->service->analyzeCapability($this->createSampleAnalysisInput());

        $this->assertFalse($res['success']);
        $this->assertEquals('MISSING_CONFIG', $res['error']['code']);
        $this->assertStringContainsString('API Key', $res['error']['message']);
        Http::assertNothingSent();
    }

    /**
     * Test 4: Thiếu model thì trả lỗi rõ ràng, không gửi request.
     */
    public function test_aborts_without_sending_request_when_model_is_missing(): void
    {
        Config::set('services.gemini.model', '');

        Http::fake();

        $res = $this->service->analyzeCapability($this->createSampleAnalysisInput());

        $this->assertFalse($res['success']);
        $this->assertEquals('MISSING_CONFIG', $res['error']['code']);
        $this->assertStringContainsString('Model', $res['error']['message']);
        Http::assertNothingSent();
    }

    // ------------------------------------------------------------------------
    // Nhóm 2: Nội dung request và tách Prompt (Test 5 - 6 & Prompt tests)
    // ------------------------------------------------------------------------

    /**
     * Test 5: Gửi đúng responseMimeType: application/json.
     */
    public function test_sends_correct_response_mime_type(): void
    {
        Http::fake([
            '*' => Http::response($this->createGeminiApiResponse($this->createValidAnalysisJson()), 200),
        ]);

        $res = $this->service->analyzeCapability($this->createSampleAnalysisInput());

        $this->assertTrue($res['success']);
        Http::assertSent(function (Request $request) {
            $data = $request->data();

            return isset($data['generationConfig']['responseMimeType']) &&
                $data['generationConfig']['responseMimeType'] === 'application/json';
        });
    }

    /**
     * Test 6: Gửi đúng system instruction và dữ liệu JSON.
     */
    public function test_sends_correct_system_instruction_and_json_data(): void
    {
        Http::fake([
            '*' => Http::response($this->createGeminiApiResponse($this->createValidAnalysisJson()), 200),
        ]);

        $res = $this->service->analyzeCapability($this->createSampleAnalysisInput());

        $this->assertTrue($res['success']);
        Http::assertSent(function (Request $request) {
            $data = $request->data();
            $systemInstruction = $data['systemInstruction']['parts'][0]['text'] ?? '';
            $userText = $data['contents'][0]['parts'][0]['text'] ?? '';

            $hasRoleInstruction = str_contains($systemInstruction, 'chuyên gia phân tích năng lực TOEIC');
            $hasWeaknessCatalog = str_contains($userText, 'P6_COHERENCE') || str_contains($userText, 'Danh mục điểm yếu');
            $hasOverview = str_contains($userText, '"total_attempts"') || str_contains($userText, 'Dữ liệu phân tích');

            return $hasRoleInstruction && $hasWeaknessCatalog && $hasOverview;
        });
    }

    /**
     * Test tách Prompt: CapabilityAnalysisPrompt chứa đầy đủ các quy tắc nghiệp vụ theo Section 4.
     */
    public function test_capability_analysis_prompt_contains_full_business_rules(): void
    {
        $promptObj = new CapabilityAnalysisPrompt;
        $instruction = $promptObj->getSystemInstruction();

        // 1. Quy tắc ít nhất 2 câu hỏi sai khác nhau
        $this->assertStringContainsString('ít nhất 2 câu hỏi khác nhau', $instruction);

        // 2. Không dùng câu bỏ trống làm bằng chứng nhầm lẫn kiến thức
        $this->assertStringContainsString('unanswered = true', $instruction);
        $this->assertStringContainsString('không sử dụng câu chưa trả lời', $instruction);

        // 3. Quy tắc ngưỡng điểm yếu lấy từ cấu hình
        $this->assertStringContainsString('60%', $instruction);

        // 4. Không đánh giá Part chưa đủ dữ liệu (NO_DATA / INSUFFICIENT)
        $this->assertStringContainsString('NO_DATA', $instruction);
        $this->assertStringContainsString('INSUFFICIENT', $instruction);

        // 5. Không kết luận kỹ năng yếu nhất khi chưa đủ độ bao phủ
        $this->assertStringContainsString('chưa đủ độ bao phủ dữ liệu', $instruction);

        // 6. Không tạo điểm yếu giả khi không có Part yếu
        $this->assertStringContainsString('củng cố kiến thức thay vì tạo điểm yếu giả', $instruction);

        // 7. Schema và hợp đồng mẫu
        $schema = $promptObj->getResponseSchema();
        $this->assertEquals('OBJECT', $schema['type']);
        $this->assertArrayHasKey('weak_points', $schema['properties']);

        $contract = $promptObj->getOutputContractExample();
        $this->assertStringContainsString('"schema_version": "1.0"', $contract);
    }

    /**
     * Test GeminiAiService sử dụng CapabilityAnalysisPrompt thông qua DI.
     */
    public function test_gemini_service_delegates_to_capability_analysis_prompt(): void
    {
        $customPrompt = new CapabilityAnalysisPrompt;
        $service = new GeminiAiService($customPrompt);

        $built = $service->buildCapabilityPrompt(['sample_key' => 'sample_val']);
        $this->assertArrayHasKey('system_instruction', $built);
        $this->assertArrayHasKey('user_prompt', $built);
        $this->assertStringContainsString('sample_key', $built['user_prompt']);

        $schema = $service->getResponseSchema();
        $this->assertEquals('OBJECT', $schema['type']);
    }

    // ------------------------------------------------------------------------
    // Nhóm 3: Parse và kiểm tra phản hồi JSON (Test 7 - 11)
    // ------------------------------------------------------------------------

    /**
     * Test 7: Nhận và parse JSON hợp lệ.
     */
    public function test_receives_and_parses_valid_json(): void
    {
        $validData = $this->createValidAnalysisJson();

        Http::fake([
            '*' => Http::response($this->createGeminiApiResponse($validData), 200),
        ]);

        $res = $this->service->analyzeCapability($this->createSampleAnalysisInput());

        $this->assertTrue($res['success']);
        $this->assertEquals('1.0', $res['data']['schema_version']);
        $this->assertEquals($validData['summary'], $res['data']['summary']);
        $this->assertCount(1, $res['data']['weak_points']);
        $this->assertEquals('P6_COHERENCE', $res['data']['weak_points'][0]['weakness_code']);
    }

    /**
     * Test 8: Xử lý JSON có Markdown code fence hợp lệ (```json ... ```).
     */
    public function test_handles_markdown_code_fence_in_response(): void
    {
        $validJsonString = json_encode($this->createValidAnalysisJson(), JSON_UNESCAPED_UNICODE);
        $fencedText = "```json\n".$validJsonString."\n```";

        Http::fake([
            '*' => Http::response($this->createGeminiApiResponse($fencedText), 200),
        ]);

        $res = $this->service->analyzeCapability($this->createSampleAnalysisInput());

        $this->assertTrue($res['success']);
        $this->assertEquals('1.0', $res['data']['schema_version']);
        $this->assertEquals('P6_COHERENCE', $res['data']['weak_points'][0]['weakness_code']);
    }

    /**
     * Test 9: Xử lý JSON sai định dạng (không phải JSON hợp lệ).
     */
    public function test_handles_invalid_json_format(): void
    {
        $brokenJson = '{"schema_version": "1.0", "summary": "Không đóng ngoặc...';

        Http::fake([
            '*' => Http::response($this->createGeminiApiResponse($brokenJson), 200),
        ]);

        $res = $this->service->analyzeCapability($this->createSampleAnalysisInput());

        $this->assertFalse($res['success']);
        $this->assertEquals('INVALID_JSON', $res['error']['code']);
    }

    /**
     * Test 10: Xử lý JSON thiếu trường bắt buộc (ví dụ thiếu weak_points).
     */
    public function test_handles_json_missing_required_fields(): void
    {
        $missingFields = $this->createValidAnalysisJson();
        unset($missingFields['weak_points']);

        Http::fake([
            '*' => Http::response($this->createGeminiApiResponse($missingFields), 200),
        ]);

        $res = $this->service->analyzeCapability($this->createSampleAnalysisInput());

        $this->assertFalse($res['success']);
        $this->assertEquals('SCHEMA_MISSING_REQUIRED_FIELDS', $res['error']['code']);
        $this->assertStringContainsString('weak_points', $res['error']['message']);
    }

    /**
     * Test 11a: Từ chối Part sai kiểu dữ liệu (chuỗi số, float, boolean, null, array).
     */
    public function test_rejects_non_integer_part_types(): void
    {
        $invalidPartValues = ['1', '1abc', 1.8, true, null, []];

        foreach ($invalidPartValues as $val) {
            $invalidData = $this->createValidAnalysisJson();
            $invalidData['strengths'][0]['part'] = $val;

            $validation = $this->service->validateAnalysisResponseStructure($invalidData);
            $this->assertFalse($validation['valid']);
            $this->assertEquals('SCHEMA_INVALID_DATA_TYPE', $validation['error_code']);
        }
    }

    /**
     * Test 11b: Từ chối các trường văn bản sai kiểu.
     */
    public function test_rejects_invalid_text_field_types(): void
    {
        $invalidData = $this->createValidAnalysisJson();
        $invalidData['summary'] = ['not_a_string'];

        $validation = $this->service->validateAnalysisResponseStructure($invalidData);
        $this->assertFalse($validation['valid']);
        $this->assertEquals('SCHEMA_INVALID_DATA_TYPE', $validation['error_code']);
    }

    /**
     * Test 11c: Từ chối evidence_question_ids chứa phần tử không phải số nguyên.
     */
    public function test_rejects_non_integer_evidence_question_ids(): void
    {
        $invalidData = $this->createValidAnalysisJson();
        $invalidData['weak_points'][0]['evidence_question_ids'] = ['601']; // string thay vì int

        $validation = $this->service->validateAnalysisResponseStructure($invalidData);
        $this->assertFalse($validation['valid']);
        $this->assertEquals('SCHEMA_INVALID_DATA_TYPE', $validation['error_code']);
    }

    /**
     * Test 11d: Từ chối JSON object thay thế JSON array cho các trường danh sách cấp cao.
     */
    public function test_rejects_json_object_replacing_json_array(): void
    {
        $rawJsonWithObject = '{"schema_version": "1.0", "summary": "Tóm tắt", "strengths": {}, "part_insights": [], "weak_points": [], "recommendations": []}';
        $decoded = json_decode($rawJsonWithObject, true);

        $validation = $this->service->validateAnalysisResponseStructure($decoded, $rawJsonWithObject);
        $this->assertFalse($validation['valid']);
        $this->assertEquals('SCHEMA_INVALID_DATA_TYPE', $validation['error_code']);
    }

    /**
     * Test 11e: Từ chối JSON object {} hoặc {"0": 101} cho evidence_question_ids trong strengths.
     */
    public function test_rejects_evidence_question_ids_as_json_object_in_strengths(): void
    {
        // Case 1: evidence_question_ids là object rỗng {}
        $rawJsonEmptyObj = '{"schema_version": "1.0", "summary": "Tóm tắt", "strengths": [{"skill_code": "LISTENING", "part": 1, "title": "Mạnh", "description": "Tốt", "evidence_question_ids": {}}], "part_insights": [], "weak_points": [], "recommendations": []}';
        $decodedEmpty = json_decode($rawJsonEmptyObj, true);

        $validationEmpty = $this->service->validateAnalysisResponseStructure($decodedEmpty, $rawJsonEmptyObj);
        $this->assertFalse($validationEmpty['valid']);
        $this->assertEquals('SCHEMA_INVALID_DATA_TYPE', $validationEmpty['error_code']);
        $this->assertStringContainsString('evidence_question_ids', $validationEmpty['message']);

        // Case 2: evidence_question_ids là object có key số {"0": 101}
        $rawJsonNumericObj = '{"schema_version": "1.0", "summary": "Tóm tắt", "strengths": [{"skill_code": "LISTENING", "part": 1, "title": "Mạnh", "description": "Tốt", "evidence_question_ids": {"0": 101}}], "part_insights": [], "weak_points": [], "recommendations": []}';
        $decodedNumeric = json_decode($rawJsonNumericObj, true);

        $validationNumeric = $this->service->validateAnalysisResponseStructure($decodedNumeric, $rawJsonNumericObj);
        $this->assertFalse($validationNumeric['valid']);
        $this->assertEquals('SCHEMA_INVALID_DATA_TYPE', $validationNumeric['error_code']);
        $this->assertStringContainsString('evidence_question_ids', $validationNumeric['message']);
    }

    /**
     * Test 11f: Từ chối JSON object {} hoặc {"0": 601} cho evidence_question_ids trong weak_points.
     */
    public function test_rejects_evidence_question_ids_as_json_object_in_weak_points(): void
    {
        // Case 1: evidence_question_ids là object rỗng {}
        $rawJsonEmptyObj = '{"schema_version": "1.0", "summary": "Tóm tắt", "strengths": [], "part_insights": [], "weak_points": [{"weakness_code": "P6_COHERENCE", "skill_code": "READING", "part": 6, "analysis_level": "GENERAL", "category": null, "subcategory": null, "title": "Yếu", "reason": "Lý do", "evidence_question_ids": {}, "confidence": "MEDIUM"}], "recommendations": []}';
        $decodedEmpty = json_decode($rawJsonEmptyObj, true);

        $validationEmpty = $this->service->validateAnalysisResponseStructure($decodedEmpty, $rawJsonEmptyObj);
        $this->assertFalse($validationEmpty['valid']);
        $this->assertEquals('SCHEMA_INVALID_DATA_TYPE', $validationEmpty['error_code']);
        $this->assertStringContainsString('evidence_question_ids', $validationEmpty['message']);

        // Case 2: evidence_question_ids là object có key số {"0": 601}
        $rawJsonNumericObj = '{"schema_version": "1.0", "summary": "Tóm tắt", "strengths": [], "part_insights": [], "weak_points": [{"weakness_code": "P6_COHERENCE", "skill_code": "READING", "part": 6, "analysis_level": "GENERAL", "category": null, "subcategory": null, "title": "Yếu", "reason": "Lý do", "evidence_question_ids": {"0": 601}, "confidence": "MEDIUM"}], "recommendations": []}';
        $decodedNumeric = json_decode($rawJsonNumericObj, true);

        $validationNumeric = $this->service->validateAnalysisResponseStructure($decodedNumeric, $rawJsonNumericObj);
        $this->assertFalse($validationNumeric['valid']);
        $this->assertEquals('SCHEMA_INVALID_DATA_TYPE', $validationNumeric['error_code']);
        $this->assertStringContainsString('evidence_question_ids', $validationNumeric['message']);
    }

    /**
     * Test 11g: Chấp nhận mảng rỗng hợp lệ và trường nullable đúng hợp đồng.
     */
    public function test_accepts_valid_empty_arrays_and_nullable_fields(): void
    {
        $data = [
            'schema_version' => '1.0',
            'summary' => 'Học viên chưa có dữ liệu điểm yếu.',
            'strengths' => [],
            'part_insights' => [],
            'weak_points' => [
                [
                    'weakness_code' => 'P1_GENERAL',
                    'skill_code' => 'LISTENING',
                    'part' => 1,
                    'analysis_level' => 'GENERAL',
                    'category' => null,
                    'subcategory' => null,
                    'title' => 'Tổng quan Part 1',
                    'reason' => 'Thống kê còn thấp.',
                    'evidence_question_ids' => [],
                    'confidence' => 'LOW',
                ],
            ],
            'recommendations' => [],
        ];

        $validation = $this->service->validateAnalysisResponseStructure($data);
        $this->assertTrue($validation['valid']);
    }

    // ------------------------------------------------------------------------
    // Nhóm 4: Xử lý các phản hồi đặc biệt từ AI (Test 12 - 13)
    // ------------------------------------------------------------------------

    /**
     * Test 12: Xử lý phản hồi không có candidates.
     */
    public function test_handles_response_without_candidates(): void
    {
        $emptyCandidates = [
            'candidates' => [],
            'promptFeedback' => [
                'blockReason' => 'SAFETY',
            ],
        ];

        Http::fake([
            '*' => Http::response($emptyCandidates, 200),
        ]);

        $res = $this->service->analyzeCapability($this->createSampleAnalysisInput());

        $this->assertFalse($res['success']);
        $this->assertEquals('RESPONSE_BLOCKED', $res['error']['code']);
    }

    /**
     * Test 13a: Xử lý phản hồi bị cắt ngắn do vượt token đầu ra (MAX_TOKENS).
     */
    public function test_handles_response_truncated_due_to_max_tokens(): void
    {
        Http::fake([
            '*' => Http::response($this->createGeminiApiResponse('{}', 'MAX_TOKENS'), 200),
        ]);

        $res = $this->service->analyzeCapability($this->createSampleAnalysisInput());

        $this->assertFalse($res['success']);
        $this->assertEquals('RESPONSE_TRUNCATED', $res['error']['code']);
    }

    /**
     * Test 13b: Xử lý phản hồi bị chặn bởi chính sách an toàn (SAFETY).
     */
    public function test_handles_response_blocked_by_safety(): void
    {
        Http::fake([
            '*' => Http::response($this->createGeminiApiResponse('{}', 'SAFETY'), 200),
        ]);

        $res = $this->service->analyzeCapability($this->createSampleAnalysisInput());

        $this->assertFalse($res['success']);
        $this->assertEquals('RESPONSE_BLOCKED', $res['error']['code']);
    }

    /**
     * Test 13c: Ghép nhiều content.parts text theo đúng thứ tự.
     */
    public function test_handles_multiple_text_parts(): void
    {
        $validJson = $this->createValidAnalysisJson();
        $jsonStr = json_encode($validJson, JSON_UNESCAPED_UNICODE);

        $mid = (int) floor(strlen($jsonStr) / 2);
        $part1 = substr($jsonStr, 0, $mid);
        $part2 = substr($jsonStr, $mid);

        $multiPartResponse = [
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            ['text' => $part1],
                            ['text' => $part2],
                        ],
                        'role' => 'model',
                    ],
                    'finishReason' => 'STOP',
                    'index' => 0,
                ],
            ],
        ];

        Http::fake([
            '*' => Http::response($multiPartResponse, 200),
        ]);

        $res = $this->service->analyzeCapability($this->createSampleAnalysisInput());

        $this->assertTrue($res['success']);
        $this->assertEquals('1.0', $res['data']['schema_version']);
    }

    /**
     * Test 13d: Bỏ qua content.parts có thought = true.
     */
    public function test_ignores_thought_parts(): void
    {
        $validJsonStr = json_encode($this->createValidAnalysisJson(), JSON_UNESCAPED_UNICODE);

        $responseWithThought = [
            'candidates' => [
                [
                    'content' => [
                        'parts' => [
                            ['thought' => true, 'text' => 'Suy luận nội bộ của model...'],
                            ['text' => $validJsonStr],
                        ],
                        'role' => 'model',
                    ],
                    'finishReason' => 'STOP',
                    'index' => 0,
                ],
            ],
        ];

        Http::fake([
            '*' => Http::response($responseWithThought, 200),
        ]);

        $res = $this->service->analyzeCapability($this->createSampleAnalysisInput());

        $this->assertTrue($res['success']);
        $this->assertEquals('1.0', $res['data']['schema_version']);
    }

    // ------------------------------------------------------------------------
    // Nhóm 5: Xử lý các mã lỗi HTTP (Test 14 - 17)
    // ------------------------------------------------------------------------

    /**
     * Test 14a: Xử lý HTTP 400 (Bad Request).
     */
    public function test_handles_http_400(): void
    {
        Http::fake([
            '*' => Http::response(['error' => ['message' => 'Bad Request']], 400),
        ]);

        $res = $this->service->analyzeCapability($this->createSampleAnalysisInput());
        $this->assertFalse($res['success']);
        $this->assertEquals('BAD_REQUEST', $res['error']['code']);
        $this->assertEquals(400, $res['error']['http_status']);
    }

    /**
     * Test 14b: Xử lý HTTP 401 (Unauthorized).
     */
    public function test_handles_http_401(): void
    {
        Http::fake([
            '*' => Http::response(['error' => ['message' => 'Unauthorized']], 401),
        ]);

        $res = $this->service->analyzeCapability($this->createSampleAnalysisInput());
        $this->assertFalse($res['success']);
        $this->assertEquals('UNAUTHORIZED', $res['error']['code']);
        $this->assertEquals(401, $res['error']['http_status']);
    }

    /**
     * Test 14c: Xử lý HTTP 403 (Forbidden).
     */
    public function test_handles_http_403(): void
    {
        Http::fake([
            '*' => Http::response(['error' => ['message' => 'Forbidden']], 403),
        ]);

        $res = $this->service->analyzeCapability($this->createSampleAnalysisInput());
        $this->assertFalse($res['success']);
        $this->assertEquals('FORBIDDEN', $res['error']['code']);
        $this->assertEquals(403, $res['error']['http_status']);
    }

    /**
     * Test 14d: Xử lý HTTP 404 (Not Found).
     */
    public function test_handles_http_404(): void
    {
        Http::fake([
            '*' => Http::response(['error' => ['message' => 'Model Not Found']], 404),
        ]);

        $res = $this->service->analyzeCapability($this->createSampleAnalysisInput());
        $this->assertFalse($res['success']);
        $this->assertEquals('NOT_FOUND', $res['error']['code']);
        $this->assertEquals(404, $res['error']['http_status']);
    }

    /**
     * Test 15: Xử lý HTTP 429 (Rate Limit).
     */
    public function test_handles_http_429(): void
    {
        Http::fake([
            '*' => Http::response(['error' => ['message' => 'Resource exhausted']], 429),
        ]);

        $res = $this->service->analyzeCapability($this->createSampleAnalysisInput());

        $this->assertFalse($res['success']);
        $this->assertEquals('RATE_LIMIT_EXCEEDED', $res['error']['code']);
        $this->assertEquals(429, $res['error']['http_status']);
    }

    /**
     * Test 16a: Xử lý HTTP 500 (Internal Server Error).
     */
    public function test_handles_http_500(): void
    {
        Http::fake([
            '*' => Http::response(['error' => ['message' => 'Internal server error']], 500),
        ]);

        $res = $this->service->analyzeCapability($this->createSampleAnalysisInput());
        $this->assertFalse($res['success']);
        $this->assertEquals('SERVER_ERROR', $res['error']['code']);
        $this->assertEquals(500, $res['error']['http_status']);
    }

    /**
     * Test 16b: Xử lý HTTP 502 (Bad Gateway).
     */
    public function test_handles_http_502(): void
    {
        Http::fake([
            '*' => Http::response(['error' => ['message' => 'Bad gateway']], 502),
        ]);

        $res = $this->service->analyzeCapability($this->createSampleAnalysisInput());
        $this->assertFalse($res['success']);
        $this->assertEquals('SERVER_ERROR', $res['error']['code']);
        $this->assertEquals(502, $res['error']['http_status']);
    }

    /**
     * Test 16c: Xử lý HTTP 503 (Service Unavailable).
     */
    public function test_handles_http_503(): void
    {
        Http::fake([
            '*' => Http::response(['error' => ['message' => 'Service unavailable']], 503),
        ]);

        $res = $this->service->analyzeCapability($this->createSampleAnalysisInput());
        $this->assertFalse($res['success']);
        $this->assertEquals('SERVER_ERROR', $res['error']['code']);
        $this->assertEquals(503, $res['error']['http_status']);
    }

    /**
     * Test 17a: Xử lý timeout (cURL error 28 / Operation timed out).
     */
    public function test_handles_timeout_exception(): void
    {
        Http::fake([
            '*' => fn () => throw new ConnectionException('cURL error 28: Operation timed out after 60000 milliseconds with 0 bytes received'),
        ]);

        $resTimeout = $this->service->analyzeCapability($this->createSampleAnalysisInput());
        $this->assertFalse($resTimeout['success']);
        $this->assertEquals('TIMEOUT', $resTimeout['error']['code']);
    }

    /**
     * Test 17b: Xử lý ConnectionException khác (Network unreachable / DNS error).
     * Đảm bảo không để lộ message nhạy cảm trong exception.
     */
    public function test_handles_connection_exception_safely_without_leaking_message(): void
    {
        Http::fake([
            '*' => fn () => throw new ConnectionException('Fatal connection failure with secret_api_token_xyz'),
        ]);

        $resConn = $this->service->analyzeCapability($this->createSampleAnalysisInput());
        $this->assertFalse($resConn['success']);
        $this->assertEquals('CONNECTION_ERROR', $resConn['error']['code']);
        // Thông báo lỗi cố định, không lộ chuỗi nhạy cảm
        $this->assertEquals('Không thể kết nối đến máy chủ Gemini API.', $resConn['error']['message']);
        $this->assertStringNotContainsString('secret_api_token_xyz', $resConn['error']['message']);
    }

    // ------------------------------------------------------------------------
    // Nhóm 6: Quy tắc hành vi API (Test 18 - 20)
    // ------------------------------------------------------------------------

    /**
     * Test 18: Không tự động retry khi gặp lỗi.
     */
    public function test_does_not_automatically_retry_on_failure(): void
    {
        Http::fake([
            '*' => Http::response(['error' => ['message' => 'Server Error']], 500),
        ]);

        $this->service->analyzeCapability($this->createSampleAnalysisInput());

        Http::assertSentCount(1);
    }

    /**
     * Test 19: Không tự động chuyển model khi gặp lỗi.
     */
    public function test_does_not_automatically_fallback_to_another_model(): void
    {
        Config::set('services.gemini.model', 'gemini-3.5-flash-lite');

        Http::fake([
            '*' => Http::response(['error' => ['message' => 'Model not found']], 404),
        ]);

        $this->service->analyzeCapability($this->createSampleAnalysisInput());

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'gemini-3.5-flash-lite'));
        Http::assertSentCount(1);
    }

    /**
     * Test 20: Mỗi lần gọi Service chỉ thực hiện tối đa một request generateContent.
     */
    public function test_only_sends_maximum_one_request_per_call(): void
    {
        Http::fake([
            '*' => Http::response($this->createGeminiApiResponse($this->createValidAnalysisJson()), 200),
        ]);

        $this->service->analyzeCapability($this->createSampleAnalysisInput());

        Http::assertSentCount(1);
    }

    // ------------------------------------------------------------------------
    // Nhóm 7: Xử lý kích thước dữ liệu và câu hỏi đại diện (Test 21 - 25)
    // ------------------------------------------------------------------------

    /**
     * Test 21: Giới hạn tối đa 10 câu/Part và 70 câu toàn bộ request; đồng bộ ngay sample_summary.
     */
    public function test_limits_sample_questions_and_syncs_sample_summary_immediately(): void
    {
        $input = $this->createSampleAnalysisInput();

        // Tạo 15 câu cho Part 1
        $excessSamples = [];
        for ($i = 1; $i <= 15; $i++) {
            $excessSamples[] = [
                'question_id' => 100 + $i,
                'part' => 1,
                'question_set_id' => null,
                'is_correct' => false,
                'content' => "Part 1 question {$i}",
                'options' => ['A' => '1', 'B' => '2'],
                'selected_answer' => 'A',
                'correct_answer' => 'B',
                'explanation' => $i === 1 ? 'Giải thích câu 1' : null,
                'encounter_number' => 1,
                'session_type' => 'PRACTICE',
                'unanswered' => false,
                'encounter_summary' => ['total' => 1, 'correct' => 0, 'wrong' => 1, 'unanswered' => 0],
            ];
        }
        $input['sample_questions'] = $excessSamples;

        $prepared = $this->service->prepareAnalysisPayload($input);

        // Kiểm tra Part 1 bị giới hạn tối đa 10 câu
        $p1Count = 0;
        foreach ($prepared['sample_questions'] as $sq) {
            if ($sq['part'] === 1) {
                $p1Count++;
            }
        }
        $this->assertEquals(10, $p1Count);
        $this->assertLessThanOrEqual(70, count($prepared['sample_questions']));

        // Kiểm tra sample_summary được đồng bộ ngay lập tức thành 10
        $p1Summary = null;
        foreach ($prepared['parts'] as $partRow) {
            if ($partRow['part'] === 1) {
                $p1Summary = $partRow['sample_summary'];
                break;
            }
        }
        $this->assertNotNull($p1Summary);
        $this->assertEquals(10, $p1Summary['sample_count']);
        $this->assertTrue($p1Summary['has_explanation']);
    }

    /**
     * Test 22: Thứ tự ưu tiên khi cắt giảm payload theo Section 8:
     * - Câu bỏ trống (unanswered = true) bị loại đầu tiên (tier 5).
     * - Câu sai lặp lại (wrong > 1, unanswered = false) được giữ lâu nhất (tier 40).
     */
    public function test_trimming_priority_order_drops_unanswered_first_and_keeps_repeat_wrong(): void
    {
        $samples = [
            // 1. Câu sai lặp lại (wrong = 2) -> ưu tiên giữ cao nhất
            [
                'question_id' => 1,
                'part' => 1,
                'is_correct' => false,
                'unanswered' => false,
                'encounter_summary' => ['total' => 2, 'correct' => 0, 'wrong' => 2, 'unanswered' => 0],
            ],
            // 2. Câu đúng lần đầu -> ưu tiên thấp hơn câu sai
            [
                'question_id' => 2,
                'part' => 1,
                'is_correct' => true,
                'unanswered' => false,
                'encounter_summary' => ['total' => 1, 'correct' => 1, 'wrong' => 0, 'unanswered' => 0],
            ],
            // 3. Câu bỏ trống (unanswered = true) -> ưu tiên thấp nhất, loại đầu tiên
            [
                'question_id' => 3,
                'part' => 1,
                'is_correct' => false,
                'unanswered' => true,
                'encounter_summary' => ['total' => 1, 'correct' => 0, 'wrong' => 0, 'unanswered' => 1],
            ],
        ];

        // Câu bị loại đầu tiên phải là câu bỏ trống (index 2)
        $lowestIdx = $this->service->findLowestPrioritySampleIndex($samples);
        $this->assertEquals(2, $lowestIdx);

        // Sau khi loại câu bỏ trống, câu bị loại tiếp theo là câu đúng lần đầu (index 1)
        unset($samples[2]);
        $samples = array_values($samples);
        $nextLowestIdx = $this->service->findLowestPrioritySampleIndex($samples);
        $this->assertEquals(1, $nextLowestIdx); // Câu đúng lần đầu bị loại trước câu sai lặp lại
    }

    /**
     * Test 23: Giới hạn kích thước payload (khi vượt ngưỡng token cho phép).
     */
    public function test_trims_payload_size_when_exceeding_token_budget(): void
    {
        $input = $this->createSampleAnalysisInput();

        $initialPayload = $this->service->prepareAnalysisPayload($input);
        $initialTokens = $this->service->estimatePayloadTokens($initialPayload);

        $targetTokens = $initialTokens - 50;
        $trimmed = $this->service->trimPayloadToTokenBudget($initialPayload, $targetTokens);

        $this->assertLessThan(count($initialPayload['sample_questions']), count($trimmed['sample_questions']));

        // Nếu payload tối thiểu (ngay cả khi 0 câu) vẫn vượt ngưỡng -> báo lỗi an toàn PAYLOAD_TOO_LARGE
        Config::set('ai_analysis.gemini.max_input_tokens', 10); // Quá thấp

        Http::fake();
        $res = $this->service->analyzeCapability($input);

        $this->assertFalse($res['success']);
        $this->assertEquals('PAYLOAD_TOO_LARGE', $res['error']['code']);
        Http::assertNothingSent();
    }

    /**
     * Test 24: Loại bỏ question_set không còn được tham chiếu.
     */
    public function test_prunes_unreferenced_question_sets(): void
    {
        $input = $this->createSampleAnalysisInput();

        // Thêm question_set 999 không được câu nào tham chiếu
        $input['question_sets'][] = [
            'question_set_id' => 999,
            'part' => 7,
            'transcript' => null,
            'stimulus_text' => 'Passage 999 not referenced',
        ];

        $prepared = $this->service->prepareAnalysisPayload($input);

        $setIds = array_column($prepared['question_sets'], 'question_set_id');
        $this->assertNotContains(999, $setIds);
        $this->assertContains(10, $setIds); // Câu 601 tham chiếu set 10
    }

    /**
     * Test 25: Giữ nguyên dữ liệu đầu vào gốc (không làm thay đổi dữ liệu hoặc fingerprint).
     */
    public function test_does_not_mutate_original_input_data(): void
    {
        $input = $this->createSampleAnalysisInput();
        $inputCopy = $input;

        Http::fake([
            '*' => Http::response($this->createGeminiApiResponse($this->createValidAnalysisJson()), 200),
        ]);

        $this->service->analyzeCapability($input);

        $this->assertEquals($inputCopy, $input);
    }

    // ------------------------------------------------------------------------
    // Nhóm 8: Bảo mật và định danh (Test 26 - 27)
    // ------------------------------------------------------------------------

    /**
     * Test 26: Không đưa thông tin cá nhân, media hoặc API Key vào nội dung prompt.
     */
    public function test_does_not_leak_personal_info_media_or_api_key_in_prompt(): void
    {
        $input = $this->createSampleAnalysisInput();
        $input['user_email'] = 'secret_user@example.com';
        $input['user_fullname'] = 'Nguyen Van A';

        Http::fake([
            '*' => Http::response($this->createGeminiApiResponse($this->createValidAnalysisJson()), 200),
        ]);

        $this->service->analyzeCapability($input);

        Http::assertSent(function (Request $request) {
            $bodyText = json_encode($request->data(), JSON_UNESCAPED_UNICODE);

            $noEmail = ! str_contains($bodyText, 'secret_user@example.com');
            $noName = ! str_contains($bodyText, 'Nguyen Van A');
            $noApiKeyInPrompt = ! str_contains($bodyText, 'test-gemini-key-12345');
            $noFingerprint = ! str_contains($bodyText, 'fingerprint-sha256-test');
            $noAnchorAttemptId = ! str_contains($bodyText, '"anchor_attempt_id"');

            return $noEmail && $noName && $noApiKeyInPrompt && $noFingerprint && $noAnchorAttemptId;
        });
    }

    /**
     * Test 27: Có thể xác định chính xác tập câu hỏi thực tế đã gửi AI.
     */
    public function test_identifies_exact_actual_sent_question_ids(): void
    {
        $input = $this->createSampleAnalysisInput();

        Http::fake([
            '*' => Http::response($this->createGeminiApiResponse($this->createValidAnalysisJson()), 200),
        ]);

        $res = $this->service->analyzeCapability($input);

        $this->assertTrue($res['success']);
        $this->assertArrayHasKey('sent_question_ids', $res);
        $this->assertEquals([501, 601], $res['sent_question_ids']);
    }

    /**
     * Test 28: analyzeCapability gọi beforeSendCallback với estimated_tokens và sent_question_ids chính xác trước khi gửi HTTP.
     */
    public function test_analyze_capability_calls_before_send_callback_with_estimated_tokens_and_sent_question_ids(): void
    {
        $input = $this->createSampleAnalysisInput();

        Http::fake([
            '*' => Http::response($this->createGeminiApiResponse($this->createValidAnalysisJson()), 200),
        ]);

        $callbackCalled = false;
        $capturedTokens = 0;
        $capturedContext = [];

        $res = $this->service->analyzeCapability($input, function (int $tokens, array $context) use (&$callbackCalled, &$capturedTokens, &$capturedContext) {
            $callbackCalled = true;
            $capturedTokens = $tokens;
            $capturedContext = $context;

            return ['allowed' => true];
        });

        $this->assertTrue($res['success']);
        $this->assertTrue($callbackCalled);
        $this->assertGreaterThan(0, $capturedTokens);
        $this->assertEquals([501, 601], $capturedContext['sent_question_ids']);
        Http::assertSentCount(1);
    }

    /**
     * Test 29: analyzeCapability huỷ yêu cầu và KHÔNG gửi HTTP nếu beforeSendCallback trả allowed = false.
     */
    public function test_analyze_capability_aborts_without_sending_http_if_before_send_callback_disallows(): void
    {
        $input = $this->createSampleAnalysisInput();

        Http::fake();

        $res = $this->service->analyzeCapability($input, function () {
            return [
                'allowed' => false,
                'reason_code' => 'GLOBAL_RPM_LIMIT_EXCEEDED',
                'message' => 'RPM limit exceeded.',
            ];
        });

        $this->assertFalse($res['success']);
        $this->assertEquals('GLOBAL_RPM_LIMIT_EXCEEDED', $res['error']['code']);
        $this->assertEquals('RPM limit exceeded.', $res['error']['message']);
        Http::assertSentCount(0); // Tuyệt đối không gửi HTTP
    }

    /**
     * Test 30: analyzeCapability thất bại trước callback nếu thiếu API Key.
     */
    public function test_analyze_capability_fails_before_callback_if_missing_config(): void
    {
        config(['services.gemini.key' => '']);
        $input = $this->createSampleAnalysisInput();

        Http::fake();

        $callbackCalled = false;
        $res = $this->service->analyzeCapability($input, function () use (&$callbackCalled) {
            $callbackCalled = true;

            return ['allowed' => true];
        });

        $this->assertFalse($res['success']);
        $this->assertEquals('MISSING_CONFIG', $res['error']['code']);
        $this->assertFalse($callbackCalled); // Callback giữ quota không được gọi
        Http::assertSentCount(0);
    }

    /**
     * Test 31: analyzeCapability thất bại trước callback nếu payload vượt giới hạn sau khi đã giảm câu mẫu.
     */
    public function test_analyze_capability_fails_before_callback_if_payload_too_large(): void
    {
        config(['ai_analysis.gemini.max_input_tokens' => 5]); // Cực nhỏ để bắt buộc quá token
        $input = $this->createSampleAnalysisInput();

        Http::fake();

        $callbackCalled = false;
        $res = $this->service->analyzeCapability($input, function () use (&$callbackCalled) {
            $callbackCalled = true;

            return ['allowed' => true];
        });

        $this->assertFalse($res['success']);
        $this->assertEquals('PAYLOAD_TOO_LARGE', $res['error']['code']);
        $this->assertFalse($callbackCalled); // Callback giữ quota không được gọi
        Http::assertSentCount(0);
    }

    /**
     * Test 32: analyzeCapability từ chối gửi HTTP nếu callback trả về null, false, mảng rỗng, thiếu allowed hoặc allowed sai kiểu boolean.
     */
    public function test_analyze_capability_aborts_http_when_callback_returns_non_boolean_true(): void
    {
        $input = $this->createSampleAnalysisInput();
        $invalidReturns = [
            null,
            false,
            true,
            [],
            ['allowed' => false],
            ['allowed' => 'true'],
            ['allowed' => 'false'],
            ['allowed' => 1],
            ['allowed' => null],
            ['reason_code' => 'CUSTOM_CODE'], // thiếu allowed
        ];

        foreach ($invalidReturns as $index => $returnVal) {
            Http::fake();
            $res = $this->service->analyzeCapability($input, function () use ($returnVal) {
                return $returnVal;
            });

            $this->assertFalse($res['success'], "Failed for index {$index}");
            $this->assertArrayHasKey('error', $res);
            Http::assertNothingSent();
        }
    }

    /**
     * Test 33: analyzeCapability không gửi HTTP và trả QUOTA_UNAVAILABLE nếu callback phát sinh exception.
     */
    public function test_analyze_capability_aborts_http_when_callback_throws_exception(): void
    {
        $input = $this->createSampleAnalysisInput();
        Http::fake();

        $res = $this->service->analyzeCapability($input, function () {
            throw new \RuntimeException('Database deadlock during quota reservation.');
        });

        $this->assertFalse($res['success']);
        $this->assertEquals('QUOTA_UNAVAILABLE', $res['error']['code']);
        Http::assertNothingSent();
    }

    /**
     * Test 34: analyzeCapability không có callback vẫn gửi HTTP tương thích cách gọi BE-023.2.1.
     */
    public function test_analyze_capability_without_callback_remains_backward_compatible(): void
    {
        $input = $this->createSampleAnalysisInput();
        $validAiResponseJson = json_encode([
            'candidates' => [
                [
                    'finishReason' => 'STOP',
                    'content' => [
                        'parts' => [
                            [
                                'text' => json_encode($this->createValidAnalysisJson()),
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        Http::fake([
            '*' => Http::response($validAiResponseJson, 200),
        ]);

        $res = $this->service->analyzeCapability($input);

        $this->assertTrue($res['success']);
        Http::assertSentCount(1);
    }
}
