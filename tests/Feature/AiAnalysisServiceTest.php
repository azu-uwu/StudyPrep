<?php

namespace Tests\Feature;

use App\Models\AiAnalysis;
use App\Models\AnswerOption;
use App\Models\AttemptResponse;
use App\Models\ExamSection;
use App\Models\Question;
use App\Models\QuestionType;
use App\Models\ScoreResult;
use App\Models\Skill;
use App\Models\TestAttempt;
use App\Models\User;
use App\Models\UserVocabulary;
use App\Models\Vocabulary;
use App\Services\AiAnalysisDataService;
use App\Services\AiAnalysisResultValidator;
use App\Services\AiAnalysisService;
use App\Services\AiQuotaService;
use App\Services\GeminiAiService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\Concerns\CreatesStudyPrepSchema;
use Tests\TestCase;

class AiAnalysisServiceTest extends TestCase
{
    use CreatesStudyPrepSchema;
    use RefreshDatabase;

    private AiAnalysisService $service;

    private AiAnalysisDataService $dataService;

    private AiQuotaService $quotaService;

    private GeminiAiService $geminiService;

    private User $user1;

    private User $user2;

    private Skill $lcSkill;

    private Skill $rcSkill;

    private ExamSection $part1Section;

    private ExamSection $part5Section;

    private QuestionType $mcType;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createStudyPrepSchema();
        Cache::flush();
        Carbon::setTestNow('2026-11-29 08:00:00');

        config([
            'ai_analysis.limits.cooldown_hours' => 24,
            'ai_analysis.limits.new_responses_for_update' => 50,
            'ai_analysis.limits.daily_user_limit' => 3,
            'ai_analysis.limits.lock_seconds' => 120,
            'ai_analysis.limits.min_unique_questions' => 5,
            'ai_analysis.quota.project_id' => 'studyprep_test',
            'ai_analysis.quota.default' => [
                'rpm' => 10,
                'rpd' => 50,
                'tpm' => 60000,
            ],
            'ai_analysis.quota.models.gemini-3.5-flash-lite' => [
                'rpm' => 10,
                'rpd' => 50,
                'tpm' => 60000,
            ],
            'services.gemini.key' => 'test_gemini_key',
            'services.gemini.model' => 'gemini-3.5-flash-lite',
        ]);

        $this->dataService = app(AiAnalysisDataService::class);
        $this->quotaService = new AiQuotaService('studyprep_test');
        $this->geminiService = Mockery::mock(GeminiAiService::class);

        $this->service = new AiAnalysisService(
            $this->dataService,
            $this->geminiService,
            $this->quotaService
        );

        $this->user1 = User::query()->create([
            'user_name' => 'student_one',
            'email' => 'student1@example.com',
            'password_hash' => bcrypt('password'),
            'full_name' => 'Student One',
            'energy' => 10,
        ]);

        $this->user2 = User::query()->create([
            'user_name' => 'student_two',
            'email' => 'student2@example.com',
            'password_hash' => bcrypt('password'),
            'full_name' => 'Student Two',
            'energy' => 10,
        ]);

        $this->lcSkill = Skill::query()->create([
            'skill_id' => 1,
            'code' => 'LC',
            'skill_name' => 'Listening',
        ]);

        $this->rcSkill = Skill::query()->create([
            'skill_id' => 2,
            'code' => 'RC',
            'skill_name' => 'Reading',
        ]);

        $this->part1Section = ExamSection::query()->create([
            'skill_id' => $this->lcSkill->skill_id,
            'code' => 'PART1',
            'name' => 'Part 1: Photographs',
            'sequence_no' => 1,
        ]);

        $this->part5Section = ExamSection::query()->create([
            'skill_id' => $this->rcSkill->skill_id,
            'code' => 'PART5',
            'name' => 'Part 5: Incomplete Sentences',
            'sequence_no' => 5,
        ]);

        $this->mcType = QuestionType::query()->create([
            'name' => 'Single Choice',
            'response_mode' => 'SINGLE_CHOICE',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Mockery::close();
        parent::tearDown();
    }

    private function createQuestion(ExamSection $section, string $content, string $correctLabel = 'A'): Question
    {
        $q = Question::query()->create([
            'section_id' => $section->section_id,
            'question_type_id' => $this->mcType->question_type_id,
            'content' => $content,
            'explanation' => 'Explanation for '.$content,
            'difficulty' => 'MEDIUM',
            'points' => 1.0,
            'status' => 'ACTIVE',
        ]);

        foreach (['A', 'B', 'C', 'D'] as $label) {
            AnswerOption::query()->create([
                'question_id' => $q->question_id,
                'label' => $label,
                'content' => "Option {$label} for {$content}",
                'is_correct' => ($label === $correctLabel),
            ]);
        }

        return $q;
    }

    private function createAttemptWithResponses(
        User $user,
        string $sessionType,
        array $questions,
        bool $isCompleted = true,
        bool $isGraded = true
    ): TestAttempt {
        $status = $isCompleted ? TestAttempt::STATUS_COMPLETED : TestAttempt::STATUS_IN_PROGRESS;
        $submittedAt = $isCompleted ? now() : null;

        $attempt = TestAttempt::query()->create([
            'user_id' => $user->user_id,
            'session_type' => $sessionType,
            'status' => $status,
            'started_at' => now()->subMinutes(30),
            'ended_at' => $submittedAt,
            'submitted_at' => $submittedAt,
        ]);

        $seq = 1;
        foreach ($questions as $q) {
            AttemptResponse::query()->create([
                'attempt_id' => $attempt->attempt_id,
                'question_id' => $q->question_id,
                'sequence_no' => $seq++,
                'text_response' => 'A',
                'score' => $isGraded ? 1.0 : null,
                'submitted_at' => $submittedAt,
            ]);
        }

        if ($isGraded) {
            ScoreResult::query()->create([
                'attempt_id' => $attempt->attempt_id,
                'total_score' => count($questions),
                'listening_score' => 100,
                'reading_score' => 100,
                'graded_at' => now(),
            ]);
        }

        return $attempt;
    }

    private function createCumulativeSnapshot(
        User $user,
        TestAttempt $anchorAttempt,
        Carbon $createdAt,
        string $fingerprint,
        array $internalMetadata
    ): int {
        if (strlen($fingerprint) !== 64 || ! ctype_xdigit($fingerprint)) {
            $fingerprint = hash('sha256', $fingerprint);
        }
        $internalMetadata['data_fingerprint'] = $fingerprint;

        return DB::table('ai_analysis')->insertGetId([
            'attempt_id' => $anchorAttempt->attempt_id,
            'skill_id' => null,
            'model_name' => 'gemini-3.5-flash-lite',
            'created_at' => $createdAt,
            'strengths' => json_encode(['schema_version' => '1.0', 'items' => []]),
            'weaknesses' => json_encode([
                'schema_version' => '1.0',
                'formula_version' => '1.0',
                'analysis_scope' => AiAnalysis::SCOPE_CUMULATIVE_LR,
                'anchor_attempt_id' => $anchorAttempt->attempt_id,
                'data_cutoff_at' => $createdAt->toIso8601String(),
                'data_fingerprint' => $fingerprint,
                'internal_metadata' => $internalMetadata,
            ]),
            'recommendations' => json_encode(['schema_version' => '1.0', 'items' => []]),
        ]);
    }

    // ==========================================
    // 17.1. KIỂM THỬ ĐIỀU KIỆN LẦN ĐẦU
    // ==========================================

    public function test_new_user_without_attempts_fails_with_mock_test_required(): void
    {
        $res = $this->service->checkEligibility($this->user1->user_id);

        $this->assertFalse($res['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_MOCK_TEST_REQUIRED, $res['reason_code']);
        $this->assertTrue($res['is_first_analysis']);
        $this->assertNull($res['last_analysis_at']);
        $this->assertSame(0, $res['cooldown_remaining_seconds']);
    }

    public function test_user_with_only_vocabulary_fails_with_mock_test_required(): void
    {
        $topicId = DB::table('topics')->insertGetId(['name' => 'Business']);
        $voca = Vocabulary::query()->create([
            'topic_id' => $topicId,
            'word' => 'Contract',
            'meaning_vi' => 'Hợp đồng',
        ]);
        UserVocabulary::query()->create([
            'user_id' => $this->user1->user_id,
            'vocabulary_id' => $voca->vocabulary_id,
            'learned_at' => now(),
            'is_done' => true,
        ]);

        $res = $this->service->checkEligibility($this->user1->user_id);
        $this->assertFalse($res['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_MOCK_TEST_REQUIRED, $res['reason_code']);
    }

    public function test_user_with_only_practice_fails_with_mock_test_required(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Practice Q{$i}");
        }

        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE, $questions);

        $res = $this->service->checkEligibility($this->user1->user_id);
        $this->assertFalse($res['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_MOCK_TEST_REQUIRED, $res['reason_code']);
    }

    public function test_unsubmitted_mock_test_is_not_counted(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Part 5 Q{$i}");
        }

        $this->createAttemptWithResponses(
            $this->user1,
            TestAttempt::SESSION_TYPE_PRACTICE_PART,
            $questions,
            isCompleted: false,
            isGraded: false
        );

        $res = $this->service->checkEligibility($this->user1->user_id);
        $this->assertFalse($res['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_MOCK_TEST_REQUIRED, $res['reason_code']);
    }

    public function test_ungraded_mock_test_is_not_counted(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Part 5 Q{$i}");
        }

        // FULL_TEST submitted but score_result not created
        $this->createAttemptWithResponses(
            $this->user1,
            TestAttempt::SESSION_TYPE_FULL_TEST,
            $questions,
            isCompleted: true,
            isGraded: false
        );

        $res = $this->service->checkEligibility($this->user1->user_id);
        $this->assertFalse($res['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_MOCK_TEST_REQUIRED, $res['reason_code']);
    }

    public function test_mock_test_with_less_than_five_questions_fails_with_insufficient_data(): void
    {
        $questions = [];
        for ($i = 1; $i <= 4; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Part 5 Q{$i}");
        }

        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);

        $res = $this->service->checkEligibility($this->user1->user_id);
        $this->assertFalse($res['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_INSUFFICIENT_DATA, $res['reason_code']);
    }

    public function test_eligible_first_analysis_when_valid_mock_test_and_five_questions(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Part 5 Q{$i}");
        }

        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);

        $res = $this->service->checkEligibility($this->user1->user_id);
        $this->assertTrue($res['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_ELIGIBLE_FIRST_ANALYSIS, $res['reason_code']);
        $this->assertTrue($res['is_first_analysis']);
        $this->assertSame(0, $res['cooldown_remaining_seconds']);
        $this->assertTrue($res['has_new_mock_test']);
    }

    // ==========================================
    // 17.2. KIỂM THỬ CẬP NHẬT PHÂN TÍCH
    // ==========================================

    public function test_reanalysis_fails_with_no_new_data_when_fingerprint_unchanged(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Part 5 Q{$i}");
        }

        $attempt = $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);
        $dataset = $this->dataService->buildAnalysisInputWithMetadata($this->user1->user_id);

        // Snapshot created 25 hours ago with the exact current fingerprint
        $snapshotTime = now()->subHours(25);
        $this->createCumulativeSnapshot(
            $this->user1,
            $attempt,
            $snapshotTime,
            $dataset['internal_metadata']['data_fingerprint'],
            $dataset['internal_metadata']
        );

        $res = $this->service->checkEligibility($this->user1->user_id);
        $this->assertFalse($res['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_NO_NEW_DATA, $res['reason_code']);
        $this->assertFalse($res['is_first_analysis']);
        $this->assertFalse($res['fingerprint_changed']);
    }

    public function test_reanalysis_fails_with_cooldown_active_within_24_hours(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Part 5 Q{$i}");
        }

        $attempt = $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);
        $dataset = $this->dataService->buildAnalysisInputWithMetadata($this->user1->user_id);

        // Snapshot created 10 hours ago
        $snapshotTime = now()->subHours(10);
        $this->createCumulativeSnapshot(
            $this->user1,
            $attempt,
            $snapshotTime,
            'old_fake_fingerprint',
            $dataset['internal_metadata']
        );

        $res = $this->service->checkEligibility($this->user1->user_id);
        $this->assertFalse($res['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_COOLDOWN_ACTIVE, $res['reason_code']);
        $this->assertGreaterThan(0, $res['cooldown_remaining_seconds']);
        $this->assertSame(14 * 3600, $res['cooldown_remaining_seconds']); // 24 - 10 = 14 hours
    }

    public function test_reanalysis_fails_with_insufficient_new_responses_when_only_49_responses(): void
    {
        $initialQuestions = [];
        for ($i = 1; $i <= 5; $i++) {
            $initialQuestions[] = $this->createQuestion($this->part5Section, "Initial Q{$i}");
        }
        $attempt1 = $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $initialQuestions);
        $dataset1 = $this->dataService->buildAnalysisInputWithMetadata($this->user1->user_id);

        // Snapshot created 25 hours ago
        $this->createCumulativeSnapshot(
            $this->user1,
            $attempt1,
            now()->subHours(25),
            $dataset1['internal_metadata']['data_fingerprint'],
            $dataset1['internal_metadata']
        );

        // Add 49 new practice responses (not a new mock test)
        $newQuestions = [];
        for ($i = 1; $i <= 49; $i++) {
            $newQuestions[] = $this->createQuestion($this->part5Section, "Practice Q{$i}");
        }
        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE, $newQuestions);

        $res = $this->service->checkEligibility($this->user1->user_id);
        $this->assertFalse($res['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_INSUFFICIENT_NEW_RESPONSES, $res['reason_code']);
        $this->assertSame(49, $res['new_question_responses']);
        $this->assertSame(50, $res['required_new_question_responses']);
    }

    public function test_reanalysis_succeeds_after_cooldown_and_50_new_responses(): void
    {
        $initialQuestions = [];
        for ($i = 1; $i <= 5; $i++) {
            $initialQuestions[] = $this->createQuestion($this->part5Section, "Initial Q{$i}");
        }
        $attempt1 = $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $initialQuestions);
        $dataset1 = $this->dataService->buildAnalysisInputWithMetadata($this->user1->user_id);

        $this->createCumulativeSnapshot(
            $this->user1,
            $attempt1,
            now()->subHours(25),
            $dataset1['internal_metadata']['data_fingerprint'],
            $dataset1['internal_metadata']
        );

        // Add 50 new practice responses
        $newQuestions = [];
        for ($i = 1; $i <= 50; $i++) {
            $newQuestions[] = $this->createQuestion($this->part5Section, "Practice Q{$i}");
        }
        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE, $newQuestions);

        $res = $this->service->checkEligibility($this->user1->user_id);
        $this->assertTrue($res['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_ELIGIBLE_REANALYSIS, $res['reason_code']);
        $this->assertSame(50, $res['new_question_responses']);
    }

    public function test_reanalysis_succeeds_with_new_mock_test_even_if_under_50_responses(): void
    {
        $initialQuestions = [];
        for ($i = 1; $i <= 5; $i++) {
            $initialQuestions[] = $this->createQuestion($this->part5Section, "Initial Q{$i}");
        }
        $attempt1 = $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $initialQuestions);
        $dataset1 = $this->dataService->buildAnalysisInputWithMetadata($this->user1->user_id);

        $this->createCumulativeSnapshot(
            $this->user1,
            $attempt1,
            now()->subHours(25),
            $dataset1['internal_metadata']['data_fingerprint'],
            $dataset1['internal_metadata']
        );

        // Add only 3 questions, but in a new PRACTICE_PART (mock test)
        $newQuestions = [];
        for ($i = 1; $i <= 3; $i++) {
            $newQuestions[] = $this->createQuestion($this->part5Section, "Part 5 New Q{$i}");
        }
        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $newQuestions);

        $res = $this->service->checkEligibility($this->user1->user_id);
        $this->assertTrue($res['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_ELIGIBLE_REANALYSIS, $res['reason_code']);
        $this->assertTrue($res['has_new_mock_test']);
        $this->assertSame(3, $res['new_question_responses']);
    }

    public function test_reanalysis_fails_if_has_new_mock_test_but_cooldown_active(): void
    {
        $initialQuestions = [];
        for ($i = 1; $i <= 5; $i++) {
            $initialQuestions[] = $this->createQuestion($this->part5Section, "Initial Q{$i}");
        }
        $attempt1 = $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $initialQuestions);
        $dataset1 = $this->dataService->buildAnalysisInputWithMetadata($this->user1->user_id);

        // Snapshot created 2 hours ago
        $this->createCumulativeSnapshot(
            $this->user1,
            $attempt1,
            now()->subHours(2),
            $dataset1['internal_metadata']['data_fingerprint'],
            $dataset1['internal_metadata']
        );

        // Complete a new mock test
        $newQuestions = [];
        for ($i = 1; $i <= 5; $i++) {
            $newQuestions[] = $this->createQuestion($this->part5Section, "Part 5 Q{$i}");
        }
        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_FULL_TEST, $newQuestions);

        $res = $this->service->checkEligibility($this->user1->user_id);
        $this->assertFalse($res['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_COOLDOWN_ACTIVE, $res['reason_code']);
    }

    public function test_deleting_attempt_changes_fingerprint_but_does_not_qualify_as_new_data(): void
    {
        $q1 = $this->createQuestion($this->part5Section, 'Q1');
        $q2 = $this->createQuestion($this->part5Section, 'Q2');
        $q3 = $this->createQuestion($this->part5Section, 'Q3');
        $q4 = $this->createQuestion($this->part5Section, 'Q4');
        $q5 = $this->createQuestion($this->part5Section, 'Q5');
        $qExtra = $this->createQuestion($this->part5Section, 'QExtra');

        $att1 = $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, [$q1, $q2, $q3, $q4, $q5]);
        $att2 = $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE, [$qExtra]);

        $dataset = $this->dataService->buildAnalysisInputWithMetadata($this->user1->user_id);

        $this->createCumulativeSnapshot(
            $this->user1,
            $att1,
            now()->subHours(25),
            $dataset['internal_metadata']['data_fingerprint'],
            $dataset['internal_metadata']
        );

        // Delete attempt 2 -> fingerprint changes because data changed, but no new responses were added
        AttemptResponse::query()->where('attempt_id', $att2->attempt_id)->delete();
        $att2->delete();

        $res = $this->service->checkEligibility($this->user1->user_id);
        $this->assertFalse($res['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_INSUFFICIENT_NEW_RESPONSES, $res['reason_code']);
        $this->assertSame(0, $res['new_question_responses']);
    }

    public function test_retaking_same_questions_in_new_attempt_counts_as_new_responses(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Q{$i}");
        }

        $att1 = $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);
        $dataset1 = $this->dataService->buildAnalysisInputWithMetadata($this->user1->user_id);

        $this->createCumulativeSnapshot(
            $this->user1,
            $att1,
            now()->subHours(25),
            $dataset1['internal_metadata']['data_fingerprint'],
            $dataset1['internal_metadata']
        );

        // Retake the same 5 questions in a new PRACTICE attempt
        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE, $questions);

        $dataset2 = $this->dataService->buildAnalysisInputWithMetadata($this->user1->user_id);
        $diff = array_diff($dataset2['internal_metadata']['response_pair_keys'], $dataset1['internal_metadata']['response_pair_keys']);

        $this->assertCount(5, $diff);
    }

    public function test_snapshot_of_another_user_is_not_used(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Q{$i}");
        }

        // User 2 has snapshot
        $attUser2 = $this->createAttemptWithResponses($this->user2, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);
        $datasetUser2 = $this->dataService->buildAnalysisInputWithMetadata($this->user2->user_id);

        $this->createCumulativeSnapshot(
            $this->user2,
            $attUser2,
            now()->subHours(1),
            $datasetUser2['internal_metadata']['data_fingerprint'],
            $datasetUser2['internal_metadata']
        );

        // User 1 has attempt but NO snapshot of their own
        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);

        $res = $this->service->checkEligibility($this->user1->user_id);
        $this->assertTrue($res['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_ELIGIBLE_FIRST_ANALYSIS, $res['reason_code']);
        $this->assertTrue($res['is_first_analysis']);
    }

    public function test_speaking_writing_analysis_is_not_used_as_cumulative_lr_snapshot(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Q{$i}");
        }

        $att = $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);

        // Insert a Speaking snapshot (skill_id = 3, analysis_scope = SPEAKING_TEST)
        DB::table('ai_analysis')->insert([
            'attempt_id' => $att->attempt_id,
            'skill_id' => 3,
            'model_name' => 'gemini-3.5-flash-lite',
            'created_at' => now()->subHours(1),
            'weaknesses' => json_encode(['analysis_scope' => 'SPEAKING_TEST']),
        ]);

        $snapshot = $this->service->getLatestCumulativeSnapshot($this->user1->user_id);
        $this->assertNull($snapshot);

        $res = $this->service->checkEligibility($this->user1->user_id);
        $this->assertTrue($res['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_ELIGIBLE_FIRST_ANALYSIS, $res['reason_code']);
    }

    // ==========================================
    // 17.3. KIỂM THỬ COOLDOWN VÀ CẤU HÌNH
    // ==========================================

    public function test_cooldown_exactly_24_hours_passes(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Q{$i}");
        }

        $att = $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);
        $dataset = $this->dataService->buildAnalysisInputWithMetadata($this->user1->user_id);

        $this->createCumulativeSnapshot(
            $this->user1,
            $att,
            now()->subHours(24), // Exactly 24 hours ago
            'old_fake_fingerprint',
            $dataset['internal_metadata']
        );

        // Add 1 more question in mock test
        $qExtra = $this->createQuestion($this->part5Section, 'QExtra');
        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, [$qExtra]);

        $res = $this->service->checkEligibility($this->user1->user_id);
        $this->assertTrue($res['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_ELIGIBLE_REANALYSIS, $res['reason_code']);
    }

    public function test_cooldown_zero_bypasses_time_wait(): void
    {
        config(['ai_analysis.limits.cooldown_hours' => 0]);

        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Q{$i}");
        }

        $att = $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);
        $dataset = $this->dataService->buildAnalysisInputWithMetadata($this->user1->user_id);

        // Snapshot created 10 minutes ago
        $this->createCumulativeSnapshot(
            $this->user1,
            $att,
            now()->subMinutes(10),
            'old_fake_fingerprint',
            $dataset['internal_metadata']
        );

        $qExtra = $this->createQuestion($this->part5Section, 'QExtra');
        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, [$qExtra]);

        $res = $this->service->checkEligibility($this->user1->user_id);
        $this->assertTrue($res['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_ELIGIBLE_REANALYSIS, $res['reason_code']);
        $this->assertSame(0, $res['cooldown_remaining_seconds']);
    }

    public function test_demo_configuration_threshold_5_responses(): void
    {
        config(['ai_analysis.limits.new_responses_for_update' => 5]);

        $initialQuestions = [];
        for ($i = 1; $i <= 5; $i++) {
            $initialQuestions[] = $this->createQuestion($this->part5Section, "Initial Q{$i}");
        }
        $att = $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $initialQuestions);
        $dataset = $this->dataService->buildAnalysisInputWithMetadata($this->user1->user_id);

        $this->createCumulativeSnapshot(
            $this->user1,
            $att,
            now()->subHours(25),
            $dataset['internal_metadata']['data_fingerprint'],
            $dataset['internal_metadata']
        );

        // Add 5 new practice questions
        $newQuestions = [];
        for ($i = 1; $i <= 5; $i++) {
            $newQuestions[] = $this->createQuestion($this->part5Section, "Practice Q{$i}");
        }
        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE, $newQuestions);

        $res = $this->service->checkEligibility($this->user1->user_id);
        $this->assertTrue($res['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_ELIGIBLE_REANALYSIS, $res['reason_code']);
        $this->assertSame(5, $res['new_question_responses']);
    }

    // ==========================================
    // 17.4. KIỂM THỬ QUOTA
    // ==========================================

    public function test_check_eligibility_does_not_consume_quota(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Q{$i}");
        }
        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);

        $this->service->checkEligibility($this->user1->user_id);
        $this->service->checkEligibility($this->user1->user_id);

        $quotaStatus = $this->quotaService->checkUserDailyLimit($this->user1->user_id);
        $this->assertSame(0, $quotaStatus['used']);
        $this->assertSame(3, $quotaStatus['remaining']);
    }

    public function test_user_daily_limit_exceeded_blocks_eligibility(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Q{$i}");
        }
        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);

        // Exhaust user quota
        $this->quotaService->reserveQuota($this->user1->user_id);
        $this->quotaService->reserveQuota($this->user1->user_id);
        $this->quotaService->reserveQuota($this->user1->user_id);

        $res = $this->service->checkEligibility($this->user1->user_id);
        $this->assertFalse($res['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_USER_DAILY_LIMIT_EXCEEDED, $res['reason_code']);
    }

    // ==========================================
    // 17.5. KIỂM THỬ CACHE LOCK
    // ==========================================

    public function test_concurrent_analysis_for_same_user_is_blocked_by_cache_lock(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Q{$i}");
        }
        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);

        // Acquire lock manually to simulate concurrent analysis
        $lockKey = "ai_analysis_lock:user_{$this->user1->user_id}";
        $lock = Cache::lock($lockKey, 120);
        $this->assertTrue($lock->get());

        $res = $this->service->orchestrateAnalysis($this->user1->user_id);
        $this->assertFalse($res['success']);
        $this->assertSame(AiAnalysisService::STATUS_ANALYSIS_IN_PROGRESS, $res['reason_code']);

        $lock->release();
    }

    public function test_different_users_do_not_block_each_other(): void
    {
        // Lock user 1
        $lock1 = Cache::lock("ai_analysis_lock:user_{$this->user1->user_id}", 120);
        $this->assertTrue($lock1->get());

        // User 2 lock can still be acquired
        $lock2 = Cache::lock("ai_analysis_lock:user_{$this->user2->user_id}", 120);
        $this->assertTrue($lock2->get());

        $lock1->release();
        $lock2->release();
    }

    // ==========================================
    // 17.6. KIỂM THỬ ĐIỀU PHỐI (ORCHESTRATION)
    // ==========================================

    public function test_ineligible_request_does_not_call_gemini_service(): void
    {
        // User 1 has no attempts -> ineligible
        $this->geminiService->shouldReceive('analyzeCapability')->never();

        $res = $this->service->orchestrateAnalysis($this->user1->user_id);
        $this->assertFalse($res['success']);
        $this->assertSame(AiAnalysisService::STATUS_MOCK_TEST_REQUIRED, $res['reason_code']);
    }

    public function test_orchestrate_analysis_calls_gemini_service_once_and_returns_handoff(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Q{$i}");
        }
        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);

        $fakeAiData = [
            'schema_version' => '1.0',
            'summary' => 'Học viên làm tốt Part 5.',
            'strengths' => [],
            'part_insights' => [],
            'weak_points' => [],
            'recommendations' => [],
        ];

        $this->geminiService->shouldReceive('analyzeCapability')
            ->once()
            ->andReturnUsing(function ($input, $callback = null) use ($fakeAiData) {
                if (is_callable($callback)) {
                    $callback(500, ['sent_question_ids' => [1, 2, 3, 4, 5]]);
                }

                return [
                    'success' => true,
                    'data' => $fakeAiData,
                    'sent_question_ids' => [1, 2, 3, 4, 5],
                    'metadata' => [
                        'model' => 'gemini-3.5-flash-lite',
                        'http_status' => 200,
                        'finish_reason' => 'STOP',
                    ],
                ];
            });

        $res = $this->service->orchestrateAnalysis($this->user1->user_id);

        $this->assertTrue($res['success']);
        $this->assertSame(AiAnalysisService::STATUS_AI_RESULT_READY, $res['reason_code']);
        $this->assertSame($fakeAiData, $res['ai_result']);
        $this->assertArrayHasKey('analysis_input', $res);
        $this->assertArrayHasKey('internal_metadata', $res);
        $this->assertArrayHasKey('snapshot_metadata', $res);
        $this->assertArrayHasKey('sent_question_ids', $res);
        $this->assertSame('gemini-3.5-flash-lite', $res['snapshot_metadata']['model_name']);

        // Check that quota was reserved
        $this->assertSame(1, $this->quotaService->checkUserDailyLimit($this->user1->user_id)['used']);

        // Check that NO record was written to ai_analysis table (left for BE-023.2.3)
        $this->assertDatabaseCount('ai_analysis', 0);
    }

    public function test_orchestrate_analysis_handles_gemini_failure_safely(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Q{$i}");
        }
        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);

        $this->geminiService->shouldReceive('analyzeCapability')
            ->once()
            ->andReturnUsing(function ($input, $callback = null) {
                if (is_callable($callback)) {
                    $callback(500, ['sent_question_ids' => [1, 2, 3, 4, 5]]);
                }

                return [
                    'success' => false,
                    'error' => [
                        'code' => 'RATE_LIMIT',
                        'message' => 'Quota 429 from Google',
                        'http_status' => 429,
                    ],
                    'metadata' => [
                        'model' => 'gemini-3.5-flash-lite',
                        'http_status' => 429,
                    ],
                ];
            });

        $res = $this->service->orchestrateAnalysis($this->user1->user_id);

        $this->assertFalse($res['success']);
        $this->assertSame(AiAnalysisService::STATUS_AI_REQUEST_FAILED, $res['reason_code']);
        $this->assertSame('Quota 429 from Google', $res['message']);

        // Quota was consumed conservatively (since HTTP request was sent)
        $this->assertSame(1, $this->quotaService->checkUserDailyLimit($this->user1->user_id)['used']);

        // No record was written to ai_analysis table
        $this->assertDatabaseCount('ai_analysis', 0);
    }

    public function test_orchestrate_analysis_blocks_oversized_payload_without_consuming_quota_or_calling_gemini(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Q{$i}");
        }
        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);

        // Configure max_input_tokens = 5 to force payload overflow
        config(['ai_analysis.gemini.max_input_tokens' => 5]);

        $realGemini = app(GeminiAiService::class);
        $serviceWithRealGemini = new AiAnalysisService(
            $this->dataService,
            $realGemini,
            $this->quotaService
        );

        $res = $serviceWithRealGemini->orchestrateAnalysis($this->user1->user_id);

        $this->assertFalse($res['success']);
        $this->assertSame(AiAnalysisService::STATUS_PAYLOAD_TOO_LARGE, $res['reason_code']);

        // Quota should NOT be consumed
        $this->assertSame(0, $this->quotaService->checkUserDailyLimit($this->user1->user_id)['used']);
    }

    public function test_orchestrate_analysis_releases_lock_even_when_exception_occurs(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Q{$i}");
        }
        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);

        $this->geminiService->shouldReceive('analyzeCapability')
            ->once()
            ->andThrow(new \RuntimeException('Unexpected AI driver crash'));

        try {
            $this->service->orchestrateAnalysis($this->user1->user_id);
            $this->fail('Expected RuntimeException was not thrown');
        } catch (\RuntimeException $e) {
            $this->assertSame('Unexpected AI driver crash', $e->getMessage());
        }

        // Lock must have been released! Let's verify by acquiring it
        $lockKey = "ai_analysis_lock:user_{$this->user1->user_id}";
        $lock = Cache::lock($lockKey, 120);
        $this->assertTrue($lock->get(), 'Lock should be acquirable after exception');
        $lock->release();
    }

    public function test_late_graded_attempt_is_properly_detected_as_new_data(): void
    {
        $q1 = $this->createQuestion($this->part5Section, 'Q1');
        $q2 = $this->createQuestion($this->part5Section, 'Q2');
        $q3 = $this->createQuestion($this->part5Section, 'Q3');
        $q4 = $this->createQuestion($this->part5Section, 'Q4');
        $q5 = $this->createQuestion($this->part5Section, 'Q5');

        $att1 = $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, [$q1, $q2, $q3, $q4, $q5]);
        $dataset1 = $this->dataService->buildAnalysisInputWithMetadata($this->user1->user_id);

        $this->createCumulativeSnapshot(
            $this->user1,
            $att1,
            now()->subHours(25),
            $dataset1['internal_metadata']['data_fingerprint'],
            $dataset1['internal_metadata']
        );

        // Attempt 2 was done BEFORE snapshot, but not graded until now!
        $qLate = $this->createQuestion($this->part5Section, 'QLate');
        $att2 = TestAttempt::query()->create([
            'user_id' => $this->user1->user_id,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE_PART,
            'status' => TestAttempt::STATUS_COMPLETED,
            'started_at' => now()->subHours(30),
            'ended_at' => now()->subHours(29),
            'submitted_at' => now()->subHours(29),
        ]);
        AttemptResponse::query()->create([
            'attempt_id' => $att2->attempt_id,
            'question_id' => $qLate->question_id,
            'sequence_no' => 1,
            'text_response' => 'A',
            'score' => 1.0,
            'submitted_at' => now()->subHours(29),
        ]);
        // Now graded!
        ScoreResult::query()->create([
            'attempt_id' => $att2->attempt_id,
            'total_score' => 1,
            'graded_at' => now(),
        ]);

        $res = $this->service->checkEligibility($this->user1->user_id);
        $this->assertTrue($res['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_ELIGIBLE_REANALYSIS, $res['reason_code']);
        $this->assertTrue($res['has_new_mock_test']);
    }

    public function test_snapshot_missing_internal_metadata_returns_safe_insufficient_data(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Q{$i}");
        }
        $att = $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);

        // Snapshot without internal_metadata
        DB::table('ai_analysis')->insert([
            'attempt_id' => $att->attempt_id,
            'skill_id' => null,
            'model_name' => 'gemini-3.5-flash-lite',
            'created_at' => now()->subHours(25),
            'weaknesses' => json_encode([
                'analysis_scope' => AiAnalysis::SCOPE_CUMULATIVE_LR,
                'data_fingerprint' => 'different_fingerprint',
                'internal_metadata' => null,
            ]),
        ]);

        $res = $this->service->checkEligibility($this->user1->user_id);
        $this->assertFalse($res['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_INSUFFICIENT_DATA, $res['reason_code']);
    }

    public function test_orchestrate_analysis_calls_data_service_build_metadata_only_once(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Q{$i}");
        }
        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);

        // Tạo spy cho AiAnalysisDataService
        $realDataService = app(AiAnalysisDataService::class);
        $spyDataService = Mockery::spy($realDataService);

        $serviceWithSpy = new AiAnalysisService(
            $spyDataService,
            $this->geminiService,
            $this->quotaService
        );

        $this->geminiService->shouldReceive('analyzeCapability')
            ->once()
            ->andReturnUsing(function ($input, $callback = null) {
                if (is_callable($callback)) {
                    $callback(500, ['sent_question_ids' => [1, 2, 3, 4, 5]]);
                }

                return [
                    'success' => true,
                    'data' => ['schema_version' => '1.0'],
                    'sent_question_ids' => [1, 2, 3, 4, 5],
                    'metadata' => ['model' => 'gemini-3.5-flash-lite'],
                ];
            });

        $res = $serviceWithSpy->orchestrateAnalysis($this->user1->user_id);

        $this->assertTrue($res['success']);
        // Khẳng định buildAnalysisInputWithMetadata() chỉ được gọi duy nhất 1 lần!
        $spyDataService->shouldHaveReceived('buildAnalysisInputWithMetadata')->once();
    }

    public function test_orchestrate_analysis_with_real_gemini_service_and_http_fake(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Real Q{$i}");
        }
        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);

        $realGemini = app(GeminiAiService::class);
        $realOrchestrator = new AiAnalysisService(
            $this->dataService,
            $realGemini,
            $this->quotaService
        );

        $validAiResponseJson = json_encode([
            'candidates' => [
                [
                    'finishReason' => 'STOP',
                    'content' => [
                        'parts' => [
                            [
                                'text' => json_encode([
                                    'schema_version' => '1.0',
                                    'summary' => 'Học viên làm tốt.',
                                    'strengths' => [],
                                    'part_insights' => [],
                                    'weak_points' => [],
                                    'recommendations' => [],
                                ]),
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        Http::fake([
            '*' => Http::response($validAiResponseJson, 200),
        ]);

        $res = $realOrchestrator->orchestrateAnalysis($this->user1->user_id);

        $this->assertTrue($res['success']);
        $this->assertSame(AiAnalysisService::STATUS_AI_RESULT_READY, $res['reason_code']);
        $this->assertNotEmpty($res['sent_question_ids']);
        $this->assertSame(1, $this->quotaService->checkUserDailyLimit($this->user1->user_id)['used']);
        Http::assertSentCount(1);
    }

    public function test_reanalysis_fails_if_no_part_has_at_least_five_questions_even_with_new_mock_test(): void
    {
        $q1 = $this->createQuestion($this->part5Section, 'Q1');
        $q2 = $this->createQuestion($this->part5Section, 'Q2');
        $q3 = $this->createQuestion($this->part5Section, 'Q3');
        $q4 = $this->createQuestion($this->part5Section, 'Q4');
        $q5 = $this->createQuestion($this->part5Section, 'Q5');

        $att1 = $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, [$q1, $q2, $q3, $q4, $q5]);
        $dataset1 = $this->dataService->buildAnalysisInputWithMetadata($this->user1->user_id);

        $this->createCumulativeSnapshot(
            $this->user1,
            $att1,
            now()->subHours(25),
            $dataset1['internal_metadata']['data_fingerprint'],
            $dataset1['internal_metadata']
        );

        // Người dùng xóa sạch 5 câu cũ khỏi DB
        AttemptResponse::query()->where('attempt_id', $att1->attempt_id)->delete();
        $att1->delete();

        // Bây giờ làm 1 bài mock test mới nhưng chỉ có 2 câu hỏi (chưa Part nào đủ 5 câu)
        $qNew1 = $this->createQuestion($this->part5Section, 'QNew1');
        $qNew2 = $this->createQuestion($this->part5Section, 'QNew2');
        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, [$qNew1, $qNew2]);

        $res = $this->service->checkEligibility($this->user1->user_id);
        $this->assertFalse($res['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_INSUFFICIENT_DATA, $res['reason_code']);
    }

    public function test_reanalysis_fails_if_snapshot_fingerprint_not_sha256(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Q{$i}");
        }
        $att = $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);
        $dataset = $this->dataService->buildAnalysisInputWithMetadata($this->user1->user_id);

        // Snapshot có fingerprint không phải 64 hex chars
        DB::table('ai_analysis')->insertGetId([
            'attempt_id' => $att->attempt_id,
            'skill_id' => null,
            'model_name' => 'gemini-3.5-flash-lite',
            'created_at' => now()->subHours(25),
            'strengths' => json_encode(['schema_version' => '1.0', 'items' => []]),
            'weaknesses' => json_encode([
                'schema_version' => '1.0',
                'formula_version' => '1.0',
                'analysis_scope' => AiAnalysis::SCOPE_CUMULATIVE_LR,
                'anchor_attempt_id' => $att->attempt_id,
                'data_cutoff_at' => now()->subHours(25)->toIso8601String(),
                'data_fingerprint' => 'invalid_short_fingerprint',
                'internal_metadata' => $dataset['internal_metadata'],
            ]),
            'recommendations' => json_encode(['schema_version' => '1.0', 'items' => []]),
        ]);

        $res = $this->service->checkEligibility($this->user1->user_id);
        $this->assertFalse($res['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_INSUFFICIENT_DATA, $res['reason_code']);
    }

    public function test_reanalysis_fails_if_mock_test_attempt_ids_missing_or_invalid(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Q{$i}");
        }
        $att = $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);
        $dataset = $this->dataService->buildAnalysisInputWithMetadata($this->user1->user_id);

        $invalidMeta = $dataset['internal_metadata'];
        $invalidMeta['mock_test_attempt_ids'] = ['invalid_string_id', -5];

        $this->createCumulativeSnapshot(
            $this->user1,
            $att,
            now()->subHours(25),
            $dataset['internal_metadata']['data_fingerprint'],
            $invalidMeta
        );

        $res = $this->service->checkEligibility($this->user1->user_id);
        $this->assertFalse($res['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_INSUFFICIENT_DATA, $res['reason_code']);
    }

    public function test_reanalysis_fails_if_response_pair_keys_missing_or_invalid(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Q{$i}");
        }
        $att = $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);
        $dataset = $this->dataService->buildAnalysisInputWithMetadata($this->user1->user_id);

        $invalidMeta = $dataset['internal_metadata'];
        $invalidMeta['response_pair_keys'] = 'not_an_array';

        $this->createCumulativeSnapshot(
            $this->user1,
            $att,
            now()->subHours(25),
            $dataset['internal_metadata']['data_fingerprint'],
            $invalidMeta
        );

        $res = $this->service->checkEligibility($this->user1->user_id);
        $this->assertFalse($res['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_INSUFFICIENT_DATA, $res['reason_code']);
    }

    public function test_empty_array_in_mock_test_attempt_ids_and_response_pair_keys_is_valid(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Q{$i}");
        }
        $att = $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);
        $dataset = $this->dataService->buildAnalysisInputWithMetadata($this->user1->user_id);

        $emptyMeta = [
            'included_attempt_ids' => [],
            'mock_test_attempt_ids' => [], // Mảng rỗng là hợp lệ!
            'response_pair_keys' => [],    // Mảng rỗng là hợp lệ!
            'total_responses' => 0,
            'data_fingerprint' => hash('sha256', 'old_empty_snapshot'),
        ];

        $this->createCumulativeSnapshot(
            $this->user1,
            $att,
            now()->subHours(25),
            hash('sha256', 'old_empty_snapshot'),
            $emptyMeta
        );

        $res = $this->service->checkEligibility($this->user1->user_id);
        $this->assertTrue($res['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_ELIGIBLE_REANALYSIS, $res['reason_code']);
    }

    public function test_orchestrate_analysis_with_successful_callback_returns_analysis_completed(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Q{$i}");
        }
        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);

        $this->geminiService->shouldReceive('analyzeCapability')
            ->once()
            ->andReturnUsing(function ($input, $callback = null) {
                if (is_callable($callback)) {
                    $callback(500, ['sent_question_ids' => [1, 2, 3, 4, 5]]);
                }

                return [
                    'success' => true,
                    'data' => ['schema_version' => '1.0'],
                    'sent_question_ids' => [1, 2, 3, 4, 5],
                    'metadata' => ['model' => 'gemini-3.5-flash-lite'],
                ];
            });

        $callbackExecuted = false;
        $res = $this->service->orchestrateAnalysis($this->user1->user_id, function (array $handoff) use (&$callbackExecuted) {
            $callbackExecuted = true;
            $this->assertArrayHasKey('sent_question_ids', $handoff);

            return [
                'success' => true,
                'message' => 'Lưu CSDL thành công bởi BE-023.2.3.',
            ];
        });

        $this->assertTrue($res['success']);
        $this->assertTrue($callbackExecuted);
        $this->assertSame(AiAnalysisService::STATUS_ANALYSIS_COMPLETED, $res['reason_code']);
        $this->assertSame('Lưu CSDL thành công bởi BE-023.2.3.', $res['message']);
    }

    public function test_orchestrate_analysis_with_failed_callback_returns_failure(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Q{$i}");
        }
        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);

        $this->geminiService->shouldReceive('analyzeCapability')
            ->once()
            ->andReturnUsing(function ($input, $callback = null) {
                if (is_callable($callback)) {
                    $callback(500, ['sent_question_ids' => [1, 2, 3, 4, 5]]);
                }

                return [
                    'success' => true,
                    'data' => ['schema_version' => '1.0'],
                    'sent_question_ids' => [1, 2, 3, 4, 5],
                    'metadata' => ['model' => 'gemini-3.5-flash-lite'],
                ];
            });

        $res = $this->service->orchestrateAnalysis($this->user1->user_id, function () {
            return [
                'success' => false,
                'reason_code' => 'BUSINESS_VALIDATION_FAILED',
                'message' => 'Chứng cứ không hợp lệ.',
            ];
        });

        $this->assertFalse($res['success']);
        $this->assertSame('BUSINESS_VALIDATION_FAILED', $res['reason_code']);
        $this->assertSame('Chứng cứ không hợp lệ.', $res['message']);
    }

    public function test_orchestrate_analysis_with_throwing_callback_handles_safely_and_releases_lock(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Q{$i}");
        }
        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);

        $this->geminiService->shouldReceive('analyzeCapability')
            ->once()
            ->andReturnUsing(function ($input, $callback = null) {
                if (is_callable($callback)) {
                    $callback(500, ['sent_question_ids' => [1, 2, 3, 4, 5]]);
                }

                return [
                    'success' => true,
                    'data' => ['schema_version' => '1.0'],
                    'sent_question_ids' => [1, 2, 3, 4, 5],
                    'metadata' => ['model' => 'gemini-3.5-flash-lite'],
                ];
            });

        $res = $this->service->orchestrateAnalysis($this->user1->user_id, function () {
            throw new \RuntimeException('Database transaction deadlock in postProcessCallback.');
        });

        $this->assertFalse($res['success']);
        $this->assertSame(AiAnalysisService::STATUS_POST_PROCESS_FAILED, $res['reason_code']);

        // Khóa phải được giải phóng
        $lockKey = "ai_analysis_lock:user_{$this->user1->user_id}";
        $lock = Cache::lock($lockKey, 120);
        $this->assertTrue($lock->get());
        $lock->release();
    }

    public function test_is_lock_owned_returns_false_when_lock_throws_exception_or_invalid(): void
    {
        $mockLock = Mockery::mock();
        $mockLock->shouldReceive('isOwnedByCurrentProcess')->andThrow(new \RuntimeException('Redis connection lost'));

        $reflection = new \ReflectionClass($this->service);
        $method = $reflection->getMethod('isLockOwned');
        $method->setAccessible(true);

        $this->assertFalse($method->invoke($this->service, $mockLock));
        $this->assertFalse($method->invoke($this->service, 'not_an_object'));
        $this->assertFalse($method->invoke($this->service, new \stdClass));
    }

    public function test_orchestrate_analysis_aborts_without_calling_gemini_if_lock_lost_before_send(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Q{$i}");
        }
        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);

        $this->geminiService->shouldReceive('analyzeCapability')->never();

        $service = new class($this->dataService, $this->geminiService, $this->quotaService) extends AiAnalysisService
        {
            protected function isLockOwned(mixed $lock): bool
            {
                // Trước khi gọi Gemini: mất lock!
                return false;
            }
        };

        $res = $service->orchestrateAnalysis($this->user1->user_id);
        $this->assertFalse($res['success']);
        $this->assertSame(AiAnalysisService::STATUS_ANALYSIS_IN_PROGRESS, $res['reason_code']);
    }

    public function test_orchestrate_analysis_does_not_execute_callback_if_lock_lost(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Q{$i}");
        }
        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);

        $this->geminiService->shouldReceive('analyzeCapability')
            ->once()
            ->andReturnUsing(function ($input, $callback = null) {
                if (is_callable($callback)) {
                    $callback(500, ['sent_question_ids' => [1, 2, 3, 4, 5]]);
                }

                return [
                    'success' => true,
                    'data' => ['schema_version' => '1.0'],
                    'sent_question_ids' => [1, 2, 3, 4, 5],
                    'metadata' => ['model' => 'gemini-3.5-flash-lite'],
                ];
            });

        $callbackExecuted = false;
        $service = new class($this->dataService, $this->geminiService, $this->quotaService) extends AiAnalysisService
        {
            private int $checks = 0;

            protected function isLockOwned(mixed $lock): bool
            {
                $this->checks++;

                // Cho qua trước gemini và quota (checks 1, 2, 3), nhưng tới trước postProcessCallback (check 4) thì mất lock
                return $this->checks < 4;
            }
        };

        $res = $service->orchestrateAnalysis($this->user1->user_id, function () use (&$callbackExecuted) {
            $callbackExecuted = true;

            return ['success' => true];
        });

        $this->assertFalse($res['success']);
        $this->assertSame(AiAnalysisService::STATUS_ANALYSIS_IN_PROGRESS, $res['reason_code']);
        $this->assertFalse($callbackExecuted);
    }

    public function test_orchestrate_analysis_rejects_callback_with_non_boolean_success(): void
    {
        config([
            'ai_analysis.limits.daily_user_limit' => 20,
            'ai_analysis.quota.models.gemini-3.5-flash-lite.rpm' => 30,
        ]);

        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Q{$i}");
        }
        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);

        $this->geminiService->shouldReceive('analyzeCapability')
            ->times(8)
            ->andReturnUsing(function ($input, $callback = null) {
                if (is_callable($callback)) {
                    $callback(500, ['sent_question_ids' => [1, 2, 3, 4, 5]]);
                }

                return [
                    'success' => true,
                    'data' => ['schema_version' => '1.0'],
                    'sent_question_ids' => [1, 2, 3, 4, 5],
                    'metadata' => ['model' => 'gemini-3.5-flash-lite'],
                ];
            });

        $invalidCallbacks = [
            fn () => null,
            fn () => false,
            fn () => true,
            fn () => [],
            fn () => ['success' => false],
            fn () => ['success' => 'true'],
            fn () => ['success' => 'false'],
            fn () => ['success' => 1],
        ];

        foreach ($invalidCallbacks as $cb) {
            $res = $this->service->orchestrateAnalysis($this->user1->user_id, $cb);
            $this->assertFalse($res['success']);
            $this->assertNotSame(AiAnalysisService::STATUS_ANALYSIS_COMPLETED, $res['reason_code']);
        }
    }

    public function test_validate_snapshot_metadata_rejects_strict_type_violations(): void
    {
        $validFingerprint = str_repeat('a', 64);
        $baseSnapshot = [
            'data_fingerprint' => $validFingerprint,
            'internal_metadata' => [
                'mock_test_attempt_ids' => [101, 102],
                'response_pair_keys' => ['101_501', '102_502'],
                'data_fingerprint' => $validFingerprint,
            ],
        ];

        // Hợp lệ ban đầu
        $this->assertTrue($this->service->validateSnapshotMetadata($baseSnapshot)['valid']);

        // Các vi phạm kiểm tra nghiêm ngặt:
        $cases = [
            ['mock_test_attempt_ids' => [1.5]], // float
            ['mock_test_attempt_ids' => ['101']], // chuỗi số
            ['mock_test_attempt_ids' => [0]], // <= 0
            ['mock_test_attempt_ids' => [-1]], // số âm
            ['mock_test_attempt_ids' => ['foo' => 1]], // mảng không tuần tự
            ['response_pair_keys' => ['0_501']], // attempt_id là 0
            ['response_pair_keys' => ['101_0']], // question_id là 0
            ['response_pair_keys' => ['001_501']], // số 0 đứng đầu
            ['response_pair_keys' => ['-1_501']], // số âm
            ['response_pair_keys' => ['abc_501']], // không phải số
            ['response_pair_keys' => ['key' => '101_501']], // mảng không tuần tự
            ['data_fingerprint' => null], // fingerprint nội bộ là null
            ['data_fingerprint' => 12345], // fingerprint nội bộ là số
            ['data_fingerprint' => str_repeat('b', 64)], // fingerprint nội bộ không khớp
        ];

        foreach ($cases as $override) {
            $testSnapshot = $baseSnapshot;
            foreach ($override as $key => $val) {
                $testSnapshot['internal_metadata'][$key] = $val;
            }
            $validation = $this->service->validateSnapshotMetadata($testSnapshot);
            $this->assertFalse($validation['valid']);
            $this->assertSame(AiAnalysisService::STATUS_INSUFFICIENT_DATA, $validation['reason_code']);
        }
    }

    public function test_orchestrate_analysis_aborts_callback_when_sent_question_ids_malformed(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Q{$i}");
        }
        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);

        $this->geminiService->shouldReceive('analyzeCapability')
            ->once()
            ->andReturn([
                'success' => true,
                'data' => ['schema_version' => '1.0'],
                'sent_question_ids' => ['1', '2'], // chuỗi thay vì int!
                'metadata' => ['model' => 'gemini-3.5-flash-lite'],
            ]);

        $callbackRan = false;
        $res = $this->service->orchestrateAnalysis($this->user1->user_id, function () use (&$callbackRan) {
            $callbackRan = true;

            return ['success' => true];
        });

        $this->assertFalse($res['success']);
        $this->assertSame(AiAnalysisService::STATUS_AI_REQUEST_FAILED, $res['reason_code']);
        $this->assertFalse($callbackRan);
    }

    public function test_database_error_querying_snapshot_returns_snapshot_unavailable_and_blocks_gemini(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Q{$i}");
        }
        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);

        $this->geminiService->shouldReceive('analyzeCapability')->never();

        // Service với getLatestCumulativeSnapshot ném ngoại lệ
        $service = new class($this->dataService, $this->geminiService, $this->quotaService) extends AiAnalysisService
        {
            public function getLatestCumulativeSnapshot(int $userId): ?array
            {
                throw new \RuntimeException('Database query connection timeout.');
            }
        };

        // 1. checkEligibility
        $eligibility = $service->checkEligibility($this->user1->user_id);
        $this->assertFalse($eligibility['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_SNAPSHOT_UNAVAILABLE, $eligibility['reason_code']);
        $this->assertFalse($eligibility['is_first_analysis']);

        // 2. orchestrateAnalysis
        $res = $service->orchestrateAnalysis($this->user1->user_id);
        $this->assertFalse($res['success']);
        $this->assertSame(AiAnalysisService::STATUS_SNAPSHOT_UNAVAILABLE, $res['reason_code']);

        // Quota không được tính
        $this->assertSame(0, $this->quotaService->checkUserDailyLimit($this->user1->user_id)['used']);
    }

    public function test_successful_query_with_no_snapshot_processes_first_analysis(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Q{$i}");
        }
        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);

        $eligibility = $this->service->checkEligibility($this->user1->user_id);
        $this->assertTrue($eligibility['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_ELIGIBLE_FIRST_ANALYSIS, $eligibility['reason_code']);
        $this->assertTrue($eligibility['is_first_analysis']);
    }

    public function test_analyze_and_save_full_pipeline_success(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Q{$i}");
        }
        $attempt = $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);

        $qIds = array_map(fn ($q) => (int) $q->question_id, $questions);

        $this->geminiService->shouldReceive('analyzeCapability')
            ->once()
            ->andReturnUsing(function ($input, $beforeSendCallback) use ($qIds) {
                // Thực thi hook giữ quota
                $quotaRes = $beforeSendCallback(500, [
                    'model' => 'gemini-3.5-flash-lite',
                    'sent_question_ids' => $qIds,
                ]);

                return [
                    'success' => true,
                    'data' => [
                        'schema_version' => '1.0',
                        'summary' => 'Cần cải thiện giới từ Part 5.',
                        'strengths' => [],
                        'part_insights' => [
                            [
                                'part' => 5,
                                'analysis_level' => 'DETAILED',
                                'comment' => 'Sai câu giới từ.',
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
                                'evidence_question_ids' => [$qIds[0], $qIds[1]],
                                'confidence' => 'HIGH',
                            ],
                        ],
                        'recommendations' => [
                            [
                                'skill_code' => 'READING',
                                'part' => 5,
                                'weakness_code' => 'P5_PREPOSITION',
                                'suggestion' => 'Luyện thêm giới từ.',
                                'recommended_count' => 15,
                            ],
                        ],
                    ],
                    'sent_question_ids' => $qIds,
                    'metadata' => [
                        'model' => 'gemini-3.5-flash-lite',
                        'quota' => $quotaRes,
                    ],
                ];
            });

        $res = $this->service->analyzeAndSave($this->user1->user_id);

        $this->assertTrue($res['success']);
        $this->assertSame(AiAnalysisService::STATUS_ANALYSIS_COMPLETED, $res['reason_code']);
        $this->assertNotNull($res['analysis_id']);
        $this->assertSame(1, AiAnalysis::count());

        $saved = AiAnalysis::find($res['analysis_id']);
        $this->assertSame($attempt->attempt_id, $saved->attempt_id);
        $this->assertSame('CUMULATIVE_LR', $saved->weaknesses['analysis_scope']);

        // Xác nhận dữ liệu trả về sạch: không chứa Closure hay dữ liệu nội bộ
        $this->assertArrayNotHasKey('lock_verifier', $res);
        $this->assertArrayNotHasKey('analysis_input', $res);
        $this->assertArrayNotHasKey('sent_question_ids', $res);
        $this->assertNotNull($res['result']);
        $this->assertTrue($res['result']['has_analysis']);
        $this->assertArrayHasKey('part_insights', $res['result']);

        // Sau khi lưu thành công, cooldown lập tức có hiệu lực
        $eligibility = $this->service->checkEligibility($this->user1->user_id);
        $this->assertFalse($eligibility['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_COOLDOWN_ACTIVE, $eligibility['reason_code']);
    }

    public function test_analyze_and_save_aborts_when_before_send_callback_did_not_run_or_failed(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Q{$i}");
        }
        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);

        $qIds = array_map(fn ($q) => (int) $q->question_id, $questions);

        // Giả lập GeminiService không thực thi callback giữ quota
        $this->geminiService->shouldReceive('analyzeCapability')
            ->once()
            ->andReturn([
                'success' => true,
                'data' => [
                    'schema_version' => '1.0',
                    'summary' => 'Học tốt.',
                    'strengths' => [],
                    'part_insights' => [],
                    'weak_points' => [],
                    'recommendations' => [],
                ],
                'sent_question_ids' => $qIds,
                'metadata' => [
                    'model' => 'gemini-3.5-flash-lite',
                ],
            ]);

        $res = $this->service->analyzeAndSave($this->user1->user_id);

        $this->assertFalse($res['success']);
        $this->assertSame(AiAnalysisService::STATUS_AI_REQUEST_FAILED, $res['reason_code']);
        $this->assertSame(0, AiAnalysis::count());
    }

    public function test_analyze_and_save_validation_failure_does_not_save_nor_trigger_cooldown(): void
    {
        $questions = [];
        for ($i = 1; $i <= 5; $i++) {
            $questions[] = $this->createQuestion($this->part5Section, "Q{$i}");
        }
        $this->createAttemptWithResponses($this->user1, TestAttempt::SESSION_TYPE_PRACTICE_PART, $questions);

        $qIds = array_map(fn ($q) => (int) $q->question_id, $questions);

        $this->geminiService->shouldReceive('analyzeCapability')
            ->once()
            ->andReturnUsing(function ($input, $beforeSendCallback) use ($qIds) {
                $quotaRes = $beforeSendCallback(500, [
                    'model' => 'gemini-3.5-flash-lite',
                    'sent_question_ids' => $qIds,
                ]);

                return [
                    'success' => true,
                    // Giả lập AI trả schema_version không hợp lệ
                    'data' => [
                        'schema_version' => '99.0',
                        'summary' => 'Invalid schema',
                        'strengths' => [],
                        'part_insights' => [],
                        'weak_points' => [],
                        'recommendations' => [],
                    ],
                    'sent_question_ids' => $qIds,
                    'metadata' => [
                        'model' => 'gemini-3.5-flash-lite',
                        'quota' => $quotaRes,
                    ],
                ];
            });

        $res = $this->service->analyzeAndSave($this->user1->user_id);

        $this->assertFalse($res['success']);
        $this->assertSame(AiAnalysisResultValidator::STATUS_INVALID_HANDOFF, $res['reason_code']);
        $this->assertSame(0, AiAnalysis::count());

        // Cooldown không bị kích hoạt vì chưa có snapshot thành công nào được lưu
        $eligibility = $this->service->checkEligibility($this->user1->user_id);
        $this->assertTrue($eligibility['eligible']);
        $this->assertSame(AiAnalysisService::STATUS_ELIGIBLE_FIRST_ANALYSIS, $eligibility['reason_code']);
    }
}
