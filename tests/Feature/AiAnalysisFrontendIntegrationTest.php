<?php

namespace Tests\Feature;

use App\Models\AiAnalysis;
use App\Models\ExamSection;
use App\Models\QuestionType;
use App\Models\Skill;
use App\Models\TestAttempt;
use App\Models\User;
use App\Services\AiAnalysisResultService;
use App\Services\AiAnalysisService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesStudyPrepSchema;
use Tests\TestCase;

class AiAnalysisFrontendIntegrationTest extends TestCase
{
    use CreatesStudyPrepSchema;
    use RefreshDatabase;

    private User $user1;

    private User $user2;

    private Skill $lcSkill;

    private Skill $rcSkill;

    private ExamSection $part1Section;

    private ExamSection $part5Section;

    private QuestionType $mcType;

    private string $testFingerprint = 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855';

    protected function setUp(): void
    {
        parent::setUp();
        $this->createStudyPrepSchema();

        $this->user1 = User::create([
            'user_name' => 'student_frontend_1',
            'email' => 'fe1@studyprep.test',
            'password_hash' => bcrypt('secret123'),
            'full_name' => 'Student Frontend One',
            'role' => 'student',
            'energy' => 10,
        ]);

        $this->user2 = User::create([
            'user_name' => 'student_frontend_2',
            'email' => 'fe2@studyprep.test',
            'password_hash' => bcrypt('secret123'),
            'full_name' => 'Student Frontend Two',
            'role' => 'student',
            'energy' => 10,
        ]);

        $this->lcSkill = Skill::create([
            'skill_id' => 8,
            'code' => 'LC',
            'skill_name' => 'Listening',
        ]);

        $this->rcSkill = Skill::create([
            'skill_id' => 9,
            'code' => 'RC',
            'skill_name' => 'Reading',
        ]);

        $this->part1Section = ExamSection::create([
            'skill_id' => $this->lcSkill->skill_id,
            'code' => 'PART1',
            'name' => 'Part 1: Mô tả hình ảnh',
            'sequence_no' => 1,
        ]);

        $this->part5Section = ExamSection::create([
            'skill_id' => $this->rcSkill->skill_id,
            'code' => 'PART5',
            'name' => 'Part 5: Hoàn thành câu',
            'sequence_no' => 5,
        ]);

        $this->mcType = QuestionType::create([
            'name' => 'Multiple Choice',
            'response_mode' => 'SINGLE_CHOICE',
        ]);
    }

    /**
     * Nhóm A: Route và xác thực
     */
    public function test_guest_cannot_access_ai_analysis_endpoints(): void
    {
        $this->post('/phan-tich/ai-analysis')->assertRedirect('/login');
        $this->get('/phan-tich/ai-status')->assertRedirect('/login');
        $this->get('/phan-tich/ai-result')->assertRedirect('/login');
    }

    public function test_analysis_endpoint_requires_post_method(): void
    {
        $this->actingAs($this->user1)
            ->get('/phan-tich/ai-analysis')
            ->assertStatus(405);
    }

    public function test_cannot_pass_arbitrary_user_id_to_analyze_other_user(): void
    {
        // Yêu cầu phân tích luôn lấy user từ phiên đăng nhập (auth()->id())
        $this->actingAs($this->user1)
            ->postJson('/phan-tich/ai-analysis', ['user_id' => $this->user2->user_id])
            ->assertStatus(422); // user1 chưa có dữ liệu hợp lệ -> ineligible
    }

    public function test_read_endpoints_do_not_call_gemini(): void
    {
        Http::fake();

        $this->actingAs($this->user1)->get('/phan-tich');
        $this->actingAs($this->user1)->get('/phan-tich/ai-status');
        $this->actingAs($this->user1)->get('/phan-tich/ai-result');
        $this->actingAs($this->user1)->get('/cai-thien');

        Http::assertNothingSent();
    }

    /**
     * Nhóm B & C: Trang Phân tích & Nút Phân tích AI khi chưa có snapshot
     */
    public function test_analysis_page_shows_ai_button_and_reasons_when_ineligible(): void
    {
        $response = $this->actingAs($this->user1)->get('/phan-tich');

        $response->assertOk();
        $response->assertSee('Phân tích AI');
        $response->assertSee('StudyPrep AI');
        $response->assertSee('disabled');
        // Chưa có bài thi thử nào
        $response->assertSee('Cần hoàn thành ít nhất một bài Luyện từng phần hoặc Thi thử hợp lệ');
        // Không hiển thị mastery giả mạo (0% hay mức đánh giá sai)
        $response->assertSee('Chưa có dữ liệu');
        $response->assertSee('---');
    }

    /**
     * Nhóm C & D: Hiển thị dữ liệu snapshot thật trên cả hai trang
     */
    public function test_analysis_and_improvement_pages_render_real_snapshot_consistently(): void
    {
        // 1. Tạo snapshot phân tích hợp lệ cho User 1
        $attempt = TestAttempt::create([
            'user_id' => $this->user1->user_id,
            'session_type' => 'FULL_TEST',
            'status' => 'COMPLETED',
            'started_at' => now()->subHours(2),
            'submitted_at' => now()->subHour(),
        ]);

        $handoff = $this->createHandoffForUser($this->user1->user_id, $attempt->attempt_id);
        $resultService = app(AiAnalysisResultService::class);
        $saved = $resultService->saveAnalysisSnapshot($this->user1->user_id, $handoff);
        $this->assertTrue($saved['success']);

        // 2. Kiểm tra Trang Phân tích (/phan-tich)
        $responsePhanTich = $this->actingAs($this->user1)->get('/phan-tich');
        $responsePhanTich->assertOk();
        $responsePhanTich->assertSee('Cập nhật phân tích AI');
        $responsePhanTich->assertSee('Part 5: Hoàn thành câu');
        $responsePhanTich->assertSee('42%'); // Part 5 mastery
        $responsePhanTich->assertSee('Cần cải thiện'); // Mastery level
        $responsePhanTich->assertSee('Giới từ'); // Top weak point
        $responsePhanTich->assertSee('Xem tất cả điểm yếu &amp; Đề xuất luyện tập', false);
        $responsePhanTich->assertSee('Tổng quan năng lực TOEIC Listening và Reading'); // Summary

        // 3. Kiểm tra Trang Cải thiện (/cai-thien)
        $responseCaiThien = $this->actingAs($this->user1)->get('/cai-thien');
        $responseCaiThien->assertOk();
        $responseCaiThien->assertSee('Giới từ');
        $responseCaiThien->assertSee('ĐỌC · PART 5');
        $responseCaiThien->assertSee('Độ thành thạo Part 5: 42%');
        $responseCaiThien->assertSee('Ôn tập giới từ đi kèm động từ.');
        $responseCaiThien->assertSee(url('/luyen-tap/doc?part=5'));

        // 4. Kiểm tra User 2 không nhìn thấy snapshot của User 1
        $responseUser2 = $this->actingAs($this->user2)->get('/phan-tich');
        $responseUser2->assertOk();
        $responseUser2->assertDontSee('Giới từ');
        $responseUser2->assertSee('Phân tích AI'); // User 2 chưa từng phân tích
        $user2HtmlWithoutScripts = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $responseUser2->getContent()) ?? '';
        $this->assertStringNotContainsString('Xem tất cả điểm yếu', $user2HtmlWithoutScripts);
    }

    public function test_analysis_page_hides_all_weaknesses_button_when_analysis_has_no_weak_points(): void
    {
        $attempt = TestAttempt::create([
            'user_id' => $this->user1->user_id,
            'session_type' => 'FULL_TEST',
            'status' => 'COMPLETED',
            'started_at' => now()->subHours(2),
            'submitted_at' => now()->subHour(),
        ]);

        $handoff = $this->createHandoffForUser($this->user1->user_id, $attempt->attempt_id, 85.0);
        $handoff['ai_result']['weak_points'] = [];
        $handoff['ai_result']['recommendations'] = [];

        $saved = app(AiAnalysisResultService::class)->saveAnalysisSnapshot($this->user1->user_id, $handoff);
        $this->assertTrue($saved['success']);

        $response = $this->actingAs($this->user1)->get('/phan-tich');

        $response->assertOk();
        $response->assertSee('Không có điểm yếu dưới ngưỡng cần cải thiện');

        $htmlWithoutScripts = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $response->getContent()) ?? '';
        $this->assertStringNotContainsString('Xem tất cả điểm yếu', $htmlWithoutScripts);
        $this->assertStringNotContainsString(url('/cai-thien?tab=weakness'), $htmlWithoutScripts);
    }

    /**
     * Nhóm D: Trang Cải thiện khi chưa có snapshot hiển thị hướng dẫn sang trang Phân tích
     */
    public function test_improvement_page_empty_state_links_to_analysis_page(): void
    {
        $response = $this->actingAs($this->user2)->get('/cai-thien');

        $response->assertOk();
        $response->assertSee('Chưa có kết quả phân tích năng lực AI');
        $response->assertSee(url('/phan-tich#section-diem-yeu'));
    }

    /**
     * Nhóm E: Đồng bộ dữ liệu JSON giữa 2 trang qua endpoint API
     */
    public function test_latest_result_endpoint_returns_identical_snapshot(): void
    {
        $attempt = TestAttempt::create([
            'user_id' => $this->user1->user_id,
            'session_type' => 'FULL_TEST',
            'status' => 'COMPLETED',
            'started_at' => now()->subHours(2),
            'submitted_at' => now()->subHour(),
        ]);

        $handoff = $this->createHandoffForUser($this->user1->user_id, $attempt->attempt_id);
        $resultService = app(AiAnalysisResultService::class);
        $resultService->saveAnalysisSnapshot($this->user1->user_id, $handoff);

        $res = $this->actingAs($this->user1)->getJson('/phan-tich/ai-result');
        $res->assertOk();
        $res->assertJsonPath('success', true);
        $res->assertJsonPath('result.has_analysis', true);
        $res->assertJsonPath('result.weak_points.0.title', 'Giới từ');
        $res->assertJsonPath('result.weak_points.0.part', 5);
    }

    /**
     * Nhóm E: Không đủ điều kiện cập nhật (cooldown còn hiệu lực) trả về 429 và lý do
     */
    public function test_reanalysis_ineligible_due_to_cooldown(): void
    {
        $attempt = TestAttempt::create([
            'user_id' => $this->user1->user_id,
            'session_type' => 'FULL_TEST',
            'status' => 'COMPLETED',
            'started_at' => now()->subHours(2),
            'submitted_at' => now()->subHour(),
        ]);

        $handoff = $this->createHandoffForUser($this->user1->user_id, $attempt->attempt_id);
        $resultService = app(AiAnalysisResultService::class);
        $saved = $resultService->saveAnalysisSnapshot($this->user1->user_id, $handoff);
        $this->assertTrue($saved['success']);

        // Vừa lưu xong -> Cooldown 24h đang kích hoạt
        $res = $this->actingAs($this->user1)->postJson('/phan-tich/ai-analysis');
        $res->assertStatus(429);
        $res->assertJsonPath('success', false);
        $res->assertJsonPath('reason_code', AiAnalysisService::STATUS_COOLDOWN_ACTIVE);
    }

    /**
     * Nhóm F: Regression test sửa lỗi hiển thị độ thành thạo kỹ năng Reading (BE-023.3 Issue 1)
     * - Part 5, 6, 7 đều có mastery hợp lệ.
     * - Reading phải có evaluated_parts = 3.
     * - Reading mastery bằng trung bình cộng mastery của ba Part (25.38% -> hiển thị ~25.4%).
     * - Listening chưa có dữ liệu thì mastery = null, evaluated_parts = 0.
     * - Không xác định weakest_skill khi chưa đủ độ phủ để so sánh.
     */
    public function test_reading_skill_mastery_and_coverage_regression_when_listening_has_no_data(): void
    {
        $attempt = TestAttempt::create([
            'user_id' => $this->user1->user_id,
            'session_type' => 'FULL_TEST',
            'status' => 'COMPLETED',
            'started_at' => now()->subHours(2),
            'submitted_at' => now()->subHour(),
        ]);

        $fp = $this->testFingerprint;

        $p5Mastery = 26.88;
        $p6Mastery = 21.29;
        $p7Mastery = 27.97;
        $expectedReadingMastery = ($p5Mastery + $p6Mastery + $p7Mastery) / 3; // 25.38

        $parts = [
            [
                'part' => 1,
                'skill_code' => 'LISTENING',
                'total_responses' => 0,
                'unique_questions' => 0,
                'correct' => 0,
                'wrong' => 0,
                'unanswered' => 0,
                'accuracy' => null,
                'mastery' => null,
                'mastery_level' => null,
                'confidence' => 'NO_DATA',
            ],
            [
                'part' => 2,
                'skill_code' => 'LISTENING',
                'total_responses' => 0,
                'unique_questions' => 0,
                'correct' => 0,
                'wrong' => 0,
                'unanswered' => 0,
                'accuracy' => null,
                'mastery' => null,
                'mastery_level' => null,
                'confidence' => 'NO_DATA',
            ],
            [
                'part' => 3,
                'skill_code' => 'LISTENING',
                'total_responses' => 0,
                'unique_questions' => 0,
                'correct' => 0,
                'wrong' => 0,
                'unanswered' => 0,
                'accuracy' => null,
                'mastery' => null,
                'mastery_level' => null,
                'confidence' => 'NO_DATA',
            ],
            [
                'part' => 4,
                'skill_code' => 'LISTENING',
                'total_responses' => 0,
                'unique_questions' => 0,
                'correct' => 0,
                'wrong' => 0,
                'unanswered' => 0,
                'accuracy' => null,
                'mastery' => null,
                'mastery_level' => null,
                'confidence' => 'NO_DATA',
            ],
            [
                'part' => 5,
                'skill_code' => 'READING',
                'total_responses' => 68,
                'unique_questions' => 15,
                'correct' => 18,
                'wrong' => 50,
                'unanswered' => 0,
                'accuracy' => 26.47,
                'mastery' => $p5Mastery,
                'mastery_level' => 'WEAK',
                'confidence' => 'LOW',
            ],
            [
                'part' => 6,
                'skill_code' => 'READING',
                'total_responses' => 52,
                'unique_questions' => 16,
                'correct' => 12,
                'wrong' => 38,
                'unanswered' => 2,
                'accuracy' => 23.08,
                'mastery' => $p6Mastery,
                'mastery_level' => 'WEAK',
                'confidence' => 'LOW',
            ],
            [
                'part' => 7,
                'skill_code' => 'READING',
                'total_responses' => 172,
                'unique_questions' => 54,
                'correct' => 51,
                'wrong' => 119,
                'unanswered' => 2,
                'accuracy' => 29.65,
                'mastery' => $p7Mastery,
                'mastery_level' => 'WEAK',
                'confidence' => 'HIGH',
            ],
        ];

        // Format skills tuần tự đúng như AiAnalysisDataService trả về
        $handoff = [
            'success' => true,
            'reason_code' => 'AI_RESULT_READY',
            'ai_result' => [
                'schema_version' => '1.0',
                'summary' => 'Cần cải thiện kỹ năng đọc.',
                'strengths' => [],
                'part_insights' => [
                    [
                        'part' => 6,
                        'analysis_level' => 'DETAILED',
                        'comment' => 'Khó khăn ở Part 6.',
                    ],
                ],
                'weak_points' => [
                    [
                        'skill_code' => 'READING',
                        'part' => 6,
                        'weakness_code' => 'P6_CONTEXT',
                        'title' => 'Ngữ cảnh đoạn văn',
                        'reason' => 'Sai câu hỏi liên kết câu trong Part 6.',
                        'analysis_level' => 'DETAILED',
                        'evidence_question_ids' => [501, 502],
                        'confidence' => 'LOW',
                    ],
                ],
                'recommendations' => [
                    [
                        'skill_code' => 'READING',
                        'part' => 6,
                        'weakness_code' => 'P6_CONTEXT',
                        'suggestion' => 'Luyện tập đọc hiểu liên kết câu trong đoạn.',
                        'recommended_count' => 12,
                    ],
                ],
            ],
            'analysis_input' => [
                'metadata' => [
                    'schema_version' => '1.0',
                    'formula_version' => '1.0',
                    'analysis_scope' => 'CUMULATIVE_LR',
                    'data_cutoff_at' => now()->toIso8601String(),
                    'data_fingerprint' => $fp,
                    'anchor_attempt_id' => $attempt->attempt_id,
                ],
                'overview' => [
                    'total_attempts' => 9,
                    'total_responses' => 292,
                    'unique_questions' => 85,
                ],
                'skills' => [
                    ['skill_code' => 'LISTENING', 'mastery' => null, 'evaluated_parts' => 0, 'total_parts' => 4],
                    ['skill_code' => 'READING', 'mastery' => $expectedReadingMastery, 'evaluated_parts' => 3, 'total_parts' => 3],
                ],
                'parts' => $parts,
                'sample_questions' => [
                    [
                        'question_id' => 501,
                        'part' => 6,
                        'skill_code' => 'READING',
                        'is_correct' => false,
                        'unanswered' => false,
                        'selected_answer' => 'A',
                        'correct_answer' => 'B',
                    ],
                    [
                        'question_id' => 502,
                        'part' => 6,
                        'skill_code' => 'READING',
                        'is_correct' => false,
                        'unanswered' => false,
                        'selected_answer' => 'C',
                        'correct_answer' => 'D',
                    ],
                ],
            ],
            'internal_metadata' => [
                'mock_test_attempt_ids' => [$attempt->attempt_id],
                'response_pair_keys' => ["{$attempt->attempt_id}_501", "{$attempt->attempt_id}_502"],
                'data_fingerprint' => $fp,
            ],
            'snapshot_metadata' => [
                'anchor_attempt_id' => $attempt->attempt_id,
                'data_cutoff_at' => now()->toIso8601String(),
                'data_fingerprint' => $fp,
                'model_name' => 'gemini-3.5-flash-lite',
            ],
            'sent_question_ids' => [501, 502],
            'quota' => [
                'allowed' => true,
                'reason_code' => null,
            ],
        ];

        $resultService = app(AiAnalysisResultService::class);
        $saved = $resultService->saveAnalysisSnapshot($this->user1->user_id, $handoff);
        $this->assertTrue($saved['success']);

        // 1. Kiểm tra getLatestAnalysisResult trả về số liệu chính xác
        $latest = $resultService->getLatestAnalysisResult($this->user1->user_id);
        $this->assertTrue($latest['has_analysis']);
        $this->assertNull($latest['weakest_skill']); // Chưa đủ độ phủ 7 Part để so sánh kỹ năng yếu

        $skillsMap = collect($latest['skill_mastery'])->keyBy('skill_code');
        $this->assertEquals(0, $skillsMap['LISTENING']['evaluated_parts']);
        $this->assertNull($skillsMap['LISTENING']['mastery']);

        $this->assertEquals(3, $skillsMap['READING']['evaluated_parts']);
        $this->assertEqualsWithDelta($expectedReadingMastery, $skillsMap['READING']['mastery'], 0.01);

        // 2. Kiểm tra hiển thị trên Trang Phân tích
        $res = $this->actingAs($this->user1)->get('/phan-tich');
        $res->assertOk();
        $res->assertSee('Đã đánh giá 3/3 Part');
        $res->assertSee('25.4%'); // round(25.38, 1) = 25.4%
        $res->assertSee('Đã đánh giá 0/4 Part');
        $res->assertSee('Chưa đủ dữ liệu');
    }

    /**
     * Kiểm tra trường hợp snapshot cũ trong CSDL từng bị lưu skill_mastery là null/0
     * Backend getLatestAnalysisResult vẫn khôi phục chính xác từ part_mastery mà không cần can thiệp CSDL.
     */
    public function test_legacy_snapshot_with_null_skill_mastery_is_resolved_cleanly(): void
    {
        $attempt = TestAttempt::create([
            'user_id' => $this->user1->user_id,
            'session_type' => 'FULL_TEST',
            'status' => 'COMPLETED',
            'started_at' => now()->subHours(2),
            'submitted_at' => now()->subHour(),
        ]);

        $handoff = $this->createHandoffForUser($this->user1->user_id, $attempt->attempt_id);
        $resultService = app(AiAnalysisResultService::class);
        $resultService->saveAnalysisSnapshot($this->user1->user_id, $handoff);

        // Mô phỏng snapshot cũ bị lỗi skill_mastery trong CSDL
        $record = AiAnalysis::where('attempt_id', $attempt->attempt_id)->first();
        $weaknesses = $record->weaknesses;
        $weaknesses['skill_mastery'] = [
            ['skill_code' => 'LISTENING', 'mastery' => null, 'evaluated_parts' => 0, 'total_parts' => 4],
            ['skill_code' => 'READING', 'mastery' => null, 'evaluated_parts' => 0, 'total_parts' => 3],
        ];
        $record->weaknesses = $weaknesses;
        $record->save();

        // getLatestAnalysisResult vẫn an toàn khôi phục độ thành thạo từ part_mastery
        $latest = $resultService->getLatestAnalysisResult($this->user1->user_id);
        $skillsMap = collect($latest['skill_mastery'])->keyBy('skill_code');

        $this->assertEquals(3, $skillsMap['READING']['evaluated_parts']);
        $this->assertNotNull($skillsMap['READING']['mastery']);
        $this->assertEquals(4, $skillsMap['LISTENING']['evaluated_parts']);
        $this->assertNotNull($skillsMap['LISTENING']['mastery']);
    }

    /**
     * Helper tạo Handoff hợp lệ để lưu snapshot phân tích
     */
    private function createHandoffForUser(int $userId, int $attemptId, float $part5Mastery = 42.0): array
    {
        $fp = $this->testFingerprint;

        $parts = [];
        for ($p = 1; $p <= 7; $p++) {
            $skill = $p <= 4 ? 'LISTENING' : 'READING';
            $mastery = $p === 5 ? $part5Mastery : 75.0;
            $conf = 'HIGH';

            $parts[] = [
                'part' => $p,
                'skill_code' => $skill,
                'total_responses' => 50,
                'unique_questions' => 50,
                'correct' => (int) round(50 * $mastery / 100),
                'wrong' => (int) round(50 * (100 - $mastery) / 100),
                'unanswered' => 0,
                'accuracy' => $mastery,
                'mastery' => $mastery,
                'mastery_level' => $mastery < 60 ? 'NEEDS_IMPROVEMENT' : 'GOOD',
                'confidence' => $conf,
            ];
        }

        $sampleQuestions = [
            [
                'question_id' => 501,
                'part' => 5,
                'skill_code' => 'READING',
                'is_correct' => false,
                'unanswered' => false,
                'selected_answer' => 'A',
                'correct_answer' => 'B',
            ],
            [
                'question_id' => 502,
                'part' => 5,
                'skill_code' => 'READING',
                'is_correct' => false,
                'unanswered' => false,
                'selected_answer' => 'C',
                'correct_answer' => 'D',
            ],
            [
                'question_id' => 101,
                'part' => 1,
                'skill_code' => 'LISTENING',
                'is_correct' => true,
                'unanswered' => false,
                'selected_answer' => 'A',
                'correct_answer' => 'A',
            ],
        ];

        return [
            'success' => true,
            'reason_code' => 'AI_RESULT_READY',
            'ai_result' => [
                'schema_version' => '1.0',
                'summary' => 'Người học cần cải thiện kỹ năng Part 5.',
                'strengths' => [
                    [
                        'skill_code' => 'LISTENING',
                        'part' => 1,
                        'title' => 'Mô tả tranh',
                        'description' => 'Làm tốt câu hỏi Part 1.',
                        'evidence_question_ids' => [101],
                    ],
                ],
                'part_insights' => [
                    [
                        'part' => 5,
                        'analysis_level' => 'DETAILED',
                        'comment' => 'Khó khăn ở câu giới từ.',
                    ],
                ],
                'weak_points' => [
                    [
                        'skill_code' => 'READING',
                        'part' => 5,
                        'weakness_code' => 'P5_PREPOSITION',
                        'title' => 'Giới từ',
                        'reason' => 'Sai câu giới từ.',
                        'analysis_level' => 'DETAILED',
                        'evidence_question_ids' => [501, 502],
                        'confidence' => 'MEDIUM',
                    ],
                ],
                'recommendations' => [
                    [
                        'skill_code' => 'READING',
                        'part' => 5,
                        'weakness_code' => 'P5_PREPOSITION',
                        'suggestion' => 'Ôn tập giới từ đi kèm động từ.',
                        'recommended_count' => 15,
                    ],
                ],
            ],
            'analysis_input' => [
                'metadata' => [
                    'schema_version' => '1.0',
                    'formula_version' => '1.0',
                    'analysis_scope' => 'CUMULATIVE_LR',
                    'data_cutoff_at' => now()->toIso8601String(),
                    'data_fingerprint' => $fp,
                    'anchor_attempt_id' => $attemptId,
                ],
                'overview' => [
                    'total_attempts' => 10,
                    'total_responses' => 350,
                    'unique_questions' => 300,
                ],
                'skills' => [
                    'LISTENING' => ['mastery' => 75.0, 'evaluated_parts' => 4, 'total_parts' => 4],
                    'READING' => ['mastery' => 64.0, 'evaluated_parts' => 3, 'total_parts' => 3],
                ],
                'parts' => $parts,
                'sample_questions' => $sampleQuestions,
            ],
            'internal_metadata' => [
                'mock_test_attempt_ids' => [$attemptId],
                'response_pair_keys' => ["{$attemptId}_501", "{$attemptId}_502"],
                'data_fingerprint' => $fp,
            ],
            'snapshot_metadata' => [
                'anchor_attempt_id' => $attemptId,
                'data_cutoff_at' => now()->toIso8601String(),
                'data_fingerprint' => $fp,
                'model_name' => 'gemini-3.5-flash-lite',
            ],
            'sent_question_ids' => [501, 502, 101],
            'quota' => [
                'allowed' => true,
                'reason_code' => null,
            ],
        ];
    }
}
