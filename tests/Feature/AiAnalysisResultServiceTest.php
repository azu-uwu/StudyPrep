<?php

namespace Tests\Feature;

use App\Models\AiAnalysis;
use App\Models\TestAttempt;
use App\Models\User;
use App\Services\AiAnalysisDataService;
use App\Services\AiAnalysisResultService;
use App\Services\AiAnalysisResultValidator;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesStudyPrepSchema;
use Tests\TestCase;

class AiAnalysisResultServiceTest extends TestCase
{
    use CreatesStudyPrepSchema;
    use RefreshDatabase;

    private AiAnalysisResultService $resultService;

    private AiAnalysisResultValidator $validator;

    private AiAnalysisDataService $dataService;

    private User $user1;

    private User $user2;

    private TestAttempt $attempt1;

    private string $testFingerprint = 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855';

    protected function setUp(): void
    {
        parent::setUp();
        $this->createStudyPrepSchema();

        $this->validator = new AiAnalysisResultValidator;
        $this->dataService = app(AiAnalysisDataService::class);
        $this->resultService = new AiAnalysisResultService($this->validator, $this->dataService);

        $this->user1 = User::create([
            'user_name' => 'student1',
            'email' => 'student1@studyprep.test',
            'password_hash' => bcrypt('secret123'),
            'full_name' => 'Student One',
            'role' => 'student',
        ]);

        $this->user2 = User::create([
            'user_name' => 'student2',
            'email' => 'student2@studyprep.test',
            'password_hash' => bcrypt('secret123'),
            'full_name' => 'Student Two',
            'role' => 'student',
        ]);

        $this->attempt1 = TestAttempt::create([
            'user_id' => $this->user1->user_id,
            'session_type' => 'FULL_TEST',
            'status' => 'COMPLETED',
            'started_at' => now()->subHours(2),
            'submitted_at' => now()->subHour(),
        ]);
    }

    /**
     * Tạo handoff mẫu cho attempt1 của user1.
     *
     * @return array<string, mixed>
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

    public function test_rank_weak_points_prioritizes_mastery_then_confidence_then_part(): void
    {
        $input = [
            'parts' => [
                ['part' => 1, 'confidence' => 'HIGH'],
                ['part' => 2, 'confidence' => 'MEDIUM'],
                ['part' => 3, 'confidence' => 'HIGH'],
                ['part' => 5, 'confidence' => 'MEDIUM'],
                ['part' => 6, 'confidence' => 'HIGH'],
            ],
        ];

        $weakPoints = [
            // Part 1: mastery 50, confidence HIGH
            ['part' => 1, 'weakness_code' => 'P1_ACTION', 'part_mastery' => 50.0],
            // Part 2: mastery 50, confidence MEDIUM
            ['part' => 2, 'weakness_code' => 'P2_WH', 'part_mastery' => 50.0],
            // Part 5: mastery 40, confidence MEDIUM
            ['part' => 5, 'weakness_code' => 'P5_PREPOSITION', 'part_mastery' => 40.0],
            // Part 6: mastery 50, confidence HIGH (bằng Part 1 về mastery và confidence, nhưng Part 1 < Part 6)
            ['part' => 6, 'weakness_code' => 'P6_GRAMMAR', 'part_mastery' => 50.0],
        ];

        $ranked = $this->resultService->rankWeakPoints($weakPoints, $input);

        $this->assertCount(4, $ranked);
        // Rank 1: Part 5 (mastery 40 thấp nhất)
        $this->assertSame(5, $ranked[0]['part']);
        $this->assertSame(1, $ranked[0]['rank']);

        // Rank 2: Part 1 (mastery 50, conf HIGH, part 1 < 6)
        $this->assertSame(1, $ranked[1]['part']);
        $this->assertSame(2, $ranked[1]['rank']);

        // Rank 3: Part 6 (mastery 50, conf HIGH)
        $this->assertSame(6, $ranked[2]['part']);
        $this->assertSame(3, $ranked[2]['rank']);

        // Rank 4: Part 2 (mastery 50, conf MEDIUM thấp hơn HIGH)
        $this->assertSame(2, $ranked[3]['part']);
        $this->assertSame(4, $ranked[3]['rank']);
    }

    public function test_rank_weak_points_selects_at_most_one_representative_per_part(): void
    {
        $input = ['parts' => [['part' => 5, 'confidence' => 'HIGH']]];

        $weakPoints = [
            [
                'part' => 5,
                'weakness_code' => 'P5_TENSE',
                'analysis_level' => 'DETAILED',
                'evidence_question_ids' => [501, 502],
                'part_mastery' => 45.0,
            ],
            [
                'part' => 5,
                'weakness_code' => 'P5_PREPOSITION',
                'analysis_level' => 'DETAILED',
                'evidence_question_ids' => [501, 502, 503], // 3 bằng chứng, nhiều hơn
                'part_mastery' => 45.0,
            ],
        ];

        $ranked = $this->resultService->rankWeakPoints($weakPoints, $input);

        $this->assertCount(1, $ranked);
        $this->assertSame('P5_PREPOSITION', $ranked[0]['weakness_code']);
        $this->assertSame(1, $ranked[0]['rank']);
    }

    public function test_determine_weakest_part(): void
    {
        $input = [
            'parts' => [
                ['part' => 1, 'mastery' => 80.0, 'confidence' => 'HIGH'],
                ['part' => 5, 'mastery' => 45.0, 'confidence' => 'HIGH'],
                ['part' => 6, 'mastery' => 55.0, 'confidence' => 'HIGH'],
            ],
        ];

        $rankedWeakPoints = [
            ['part' => 5, 'rank' => 1, 'part_mastery' => 45.0],
            ['part' => 6, 'rank' => 2, 'part_mastery' => 55.0],
        ];

        $weakestPart = $this->resultService->determineWeakestPart($input, $rankedWeakPoints);
        $this->assertSame(5, $weakestPart);

        // Trường hợp không có Part nào dưới 60
        $inputAllGood = [
            'parts' => [
                ['part' => 1, 'mastery' => 80.0, 'confidence' => 'HIGH'],
                ['part' => 5, 'mastery' => 70.0, 'confidence' => 'HIGH'],
            ],
        ];
        $this->assertNull($this->resultService->determineWeakestPart($inputAllGood, []));
    }

    public function test_determine_weakest_skill(): void
    {
        // 1. Thiếu độ bao phủ: Listening chỉ có 3/4 Part
        $inputIncomplete = [
            'skills' => [
                'LISTENING' => ['mastery' => 45.0, 'evaluated_parts' => 3, 'total_parts' => 4],
                'READING' => ['mastery' => 70.0, 'evaluated_parts' => 3, 'total_parts' => 3],
            ],
        ];
        $this->assertNull($this->resultService->determineWeakestSkill($inputIncomplete));

        // 2. Đủ độ bao phủ, Listening < Reading và Listening < 60
        $inputComplete = [
            'skills' => [
                'LISTENING' => ['mastery' => 48.0, 'evaluated_parts' => 4, 'total_parts' => 4],
                'READING' => ['mastery' => 72.0, 'evaluated_parts' => 3, 'total_parts' => 3],
            ],
        ];
        $this->assertSame('LISTENING', $this->resultService->determineWeakestSkill($inputComplete));

        // 3. Cả hai kỹ năng đều >= 60 -> không kết luận yếu
        $inputBothGood = [
            'skills' => [
                'LISTENING' => ['mastery' => 75.0, 'evaluated_parts' => 4, 'total_parts' => 4],
                'READING' => ['mastery' => 80.0, 'evaluated_parts' => 3, 'total_parts' => 3],
            ],
        ];
        $this->assertNull($this->resultService->determineWeakestSkill($inputBothGood));

        // 4. Bằng nhau
        $inputEqual = [
            'skills' => [
                'LISTENING' => ['mastery' => 50.0, 'evaluated_parts' => 4, 'total_parts' => 4],
                'READING' => ['mastery' => 50.0, 'evaluated_parts' => 3, 'total_parts' => 3],
            ],
        ];
        $this->assertNull($this->resultService->determineWeakestSkill($inputEqual));
    }

    public function test_save_analysis_snapshot_successfully_creates_record(): void
    {
        $handoff = $this->createHandoffForUser($this->user1->user_id, $this->attempt1->attempt_id, 42.0);

        $result = $this->resultService->saveAnalysisSnapshot($this->user1->user_id, $handoff);

        $this->assertTrue($result['success']);
        $this->assertSame(AiAnalysisResultService::STATUS_ANALYSIS_COMPLETED, $result['reason_code']);
        $this->assertNotNull($result['analysis_id']);

        // Kiểm tra bản ghi trong bảng ai_analysis
        $saved = AiAnalysis::find($result['analysis_id']);
        $this->assertNotNull($saved);
        $this->assertSame($this->attempt1->attempt_id, $saved->attempt_id);
        $this->assertNull($saved->skill_id);
        $this->assertSame('gemini-3.5-flash-lite', $saved->model_name);

        // Kiểm tra JSON lưu trong strengths, weaknesses, recommendations
        $this->assertSame('1.0', $saved->strengths['schema_version']);
        $this->assertCount(1, $saved->strengths['items']);

        $this->assertSame('CUMULATIVE_LR', $saved->weaknesses['analysis_scope']);
        $this->assertSame($this->testFingerprint, $saved->weaknesses['data_fingerprint']);
        $this->assertSame($this->testFingerprint, $saved->weaknesses['internal_metadata']['data_fingerprint']);
        $this->assertCount(7, $saved->weaknesses['part_mastery']);
        $this->assertCount(1, $saved->weaknesses['weak_points']);
        $this->assertSame(1, $saved->weaknesses['weak_points'][0]['rank']);

        $this->assertSame(1, $saved->recommendations['items'][0]['priority']);
        $this->assertSame('PRACTICE_PART_SELECT', $saved->recommendations['items'][0]['action']);
    }

    public function test_save_analysis_fails_when_anchor_attempt_does_not_belong_to_user(): void
    {
        // attempt1 thuộc user1, nhưng handoff yêu cầu lưu cho user2
        $handoff = $this->createHandoffForUser($this->user1->user_id, $this->attempt1->attempt_id);

        $result = $this->resultService->saveAnalysisSnapshot($this->user2->user_id, $handoff);

        $this->assertFalse($result['success']);
        $this->assertSame(AiAnalysisResultService::STATUS_INVALID_ANCHOR, $result['reason_code']);
        $this->assertSame(0, AiAnalysis::count());
    }

    public function test_save_analysis_fails_when_lock_ownership_is_lost(): void
    {
        $handoff = $this->createHandoffForUser($this->user1->user_id, $this->attempt1->attempt_id);

        // lockVerifier giả lập trả về false
        $lockVerifier = fn (): bool => false;

        $result = $this->resultService->saveAnalysisSnapshot($this->user1->user_id, $handoff, $lockVerifier);

        $this->assertFalse($result['success']);
        $this->assertSame(AiAnalysisResultService::STATUS_IN_PROGRESS, $result['reason_code']);
        $this->assertSame(0, AiAnalysis::count());
    }

    public function test_saving_new_snapshot_does_not_overwrite_previous_snapshot(): void
    {
        $handoff1 = $this->createHandoffForUser($this->user1->user_id, $this->attempt1->attempt_id, 42.0);
        $res1 = $this->resultService->saveAnalysisSnapshot($this->user1->user_id, $handoff1);
        $this->assertTrue($res1['success']);

        // Tạo attempt thứ 2 cho user 1
        $attempt2 = TestAttempt::create([
            'user_id' => $this->user1->user_id,
            'session_type' => 'FULL_TEST',
            'status' => 'COMPLETED',
            'started_at' => now()->subMinutes(30),
            'submitted_at' => now()->subMinutes(10),
        ]);

        $handoff2 = $this->createHandoffForUser($this->user1->user_id, $attempt2->attempt_id, 55.0);
        $res2 = $this->resultService->saveAnalysisSnapshot($this->user1->user_id, $handoff2);
        $this->assertTrue($res2['success']);

        // Cả hai bản ghi đều phải tồn tại
        $this->assertSame(2, AiAnalysis::count());
        $this->assertNotSame($res1['analysis_id'], $res2['analysis_id']);
    }

    public function test_get_latest_analysis_result_when_user_has_no_analysis(): void
    {
        $data = $this->resultService->getLatestAnalysisResult($this->user1->user_id);

        $this->assertFalse($data['has_analysis']);
        $this->assertNull($data['analysis_id']);
        $this->assertNull($data['analyzed_at']);
        $this->assertNull($data['weakest_part']);
        $this->assertNull($data['weakest_skill']);
        $this->assertEmpty($data['strengths']);
        $this->assertEmpty($data['weak_points']);
        $this->assertEmpty($data['top_weak_points']);
        $this->assertEmpty($data['recommendations']);
    }

    public function test_get_latest_analysis_result_returns_most_recent_snapshot(): void
    {
        // Snapshot 1 (cũ hơn)
        $handoff1 = $this->createHandoffForUser($this->user1->user_id, $this->attempt1->attempt_id, 42.0);
        Carbon::setTestNow(now()->subDay());
        $res1 = $this->resultService->saveAnalysisSnapshot($this->user1->user_id, $handoff1);

        // Snapshot 2 (mới hơn)
        $attempt2 = TestAttempt::create([
            'user_id' => $this->user1->user_id,
            'session_type' => 'FULL_TEST',
            'status' => 'COMPLETED',
            'started_at' => now()->subHours(2),
            'submitted_at' => now()->subHour(),
        ]);
        Carbon::setTestNow(now());
        $handoff2 = $this->createHandoffForUser($this->user1->user_id, $attempt2->attempt_id, 55.0);
        $res2 = $this->resultService->saveAnalysisSnapshot($this->user1->user_id, $handoff2);

        $latest = $this->resultService->getLatestAnalysisResult($this->user1->user_id);

        $this->assertTrue($latest['has_analysis']);
        $this->assertSame($res2['analysis_id'], $latest['analysis_id']);
        $this->assertSame('CUMULATIVE_LR', $latest['analysis_scope']);
        $this->assertNotNull($latest['analyzed_at']);
        $this->assertCount(1, $latest['weak_points']);
        $this->assertCount(1, $latest['top_weak_points']);
        $this->assertSame(5, $latest['weak_points'][0]['part']);

        // Không để lộ internal_metadata hoặc quota nội bộ ra payload người dùng
        $this->assertArrayNotHasKey('internal_metadata', $latest);
        $this->assertArrayNotHasKey('mock_test_attempt_ids', $latest);
        $this->assertArrayNotHasKey('response_pair_keys', $latest);
    }

    public function test_determine_weakest_part_does_not_depend_on_ai_insights(): void
    {
        // Backend có Part 3 mastery 25, Part 5 mastery 42.
        // AI chỉ trả nhận định cho Part 5.
        $input = [
            'parts' => [
                ['part' => 1, 'mastery' => 80.0, 'confidence' => 'HIGH'],
                ['part' => 3, 'mastery' => 25.0, 'confidence' => 'HIGH'], // Thấp nhất
                ['part' => 5, 'mastery' => 42.0, 'confidence' => 'HIGH'],
            ],
        ];

        // AI chỉ trả điểm yếu cho Part 5
        $aiRankedWeakPoints = [
            ['part' => 5, 'rank' => 1, 'part_mastery' => 42.0],
        ];

        // determineWeakestPart phải trả về Part 3 (không phụ thuộc vào AI)
        $weakestPart = $this->resultService->determineWeakestPart($input, $aiRankedWeakPoints);
        $this->assertSame(3, $weakestPart);
    }

    public function test_recommendation_matches_final_selected_weak_point_code(): void
    {
        $handoff = $this->createHandoffForUser($this->user1->user_id, $this->attempt1->attempt_id, 42.0);

        $validatedData = [
            'strengths' => [],
            'part_insights' => [],
            'weak_points' => [
                [
                    'part' => 5,
                    'skill_code' => 'READING',
                    'weakness_code' => 'P5_PREPOSITION',
                    'title' => 'Giới từ',
                    'analysis_level' => 'DETAILED',
                    'part_mastery' => 42.0,
                ],
            ],
            // AI đưa ra recommendation với mã P5_TENSE (khác với điểm yếu được chọn P5_PREPOSITION)
            'recommendations' => [
                [
                    'part' => 5,
                    'skill_code' => 'READING',
                    'weakness_code' => 'P5_TENSE',
                    'suggestion' => 'Ôn tập thì động từ.',
                    'recommended_count' => 10,
                ],
            ],
            'summary' => 'Tóm tắt',
        ];

        $rankedWp = [
            [
                'rank' => 1,
                'part' => 5,
                'skill_code' => 'READING',
                'weakness_code' => 'P5_PREPOSITION',
                'title' => 'Giới từ',
                'analysis_level' => 'DETAILED',
                'part_mastery' => 42.0,
            ],
        ];

        $payloads = $this->resultService->buildSnapshotPayloads($handoff, $validatedData, $rankedWp);

        // Khuyến nghị cuối cùng phải khớp mã P5_PREPOSITION và có priority = 1
        $this->assertCount(1, $payloads['recommendations']['items']);
        $rec = $payloads['recommendations']['items'][0];
        $this->assertSame(5, $rec['part']);
        $this->assertSame('P5_PREPOSITION', $rec['weakness_code']);
        $this->assertSame(1, $rec['priority']);
    }

    public function test_anchor_attempt_with_speaking_session_type_is_rejected(): void
    {
        $speakingAttempt = TestAttempt::create([
            'user_id' => $this->user1->user_id,
            'session_type' => 'SPEAKING_TEST', // Ngoài phạm vi L&R
            'status' => 'COMPLETED',
            'started_at' => now()->subHours(2),
            'submitted_at' => now()->subHour(),
        ]);

        $handoff = $this->createHandoffForUser($this->user1->user_id, $speakingAttempt->attempt_id, 42.0);

        $res = $this->resultService->saveAnalysisSnapshot($this->user1->user_id, $handoff);

        $this->assertFalse($res['success']);
        $this->assertSame(AiAnalysisResultService::STATUS_INVALID_ANCHOR, $res['reason_code']);
        $this->assertStringContainsString('không thuộc phạm vi Listening/Reading', $res['message']);
        $this->assertSame(0, AiAnalysis::count());
    }

    public function test_get_latest_analysis_result_identifies_corrupted_snapshot(): void
    {
        // Tạo snapshot bị hỏng cấu trúc (thiếu part_mastery và strengths)
        $badAnalysis = new AiAnalysis;
        $badAnalysis->attempt_id = $this->attempt1->attempt_id;
        $badAnalysis->skill_id = null;
        $badAnalysis->strengths = ['schema_version' => '1.0']; // thiếu items
        $badAnalysis->weaknesses = [
            'analysis_scope' => 'CUMULATIVE_LR',
            'schema_version' => '1.0',
            // thiếu part_mastery, internal_metadata, data_fingerprint
        ];
        $badAnalysis->recommendations = ['schema_version' => '1.0', 'items' => []];
        $badAnalysis->model_name = 'gemini-3.5-flash-lite';
        $badAnalysis->created_at = now();
        $badAnalysis->save();

        $latest = $this->resultService->getLatestAnalysisResult($this->user1->user_id);

        $this->assertFalse($latest['has_analysis']);
        $this->assertSame(AiAnalysisResultService::STATUS_INVALID_SNAPSHOT, $latest['status']);
        $this->assertStringContainsString('bị lỗi cấu trúc dữ liệu', $latest['message']);
    }
}
