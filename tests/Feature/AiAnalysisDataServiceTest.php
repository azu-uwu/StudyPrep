<?php

namespace Tests\Feature;

use App\Models\AnswerOption;
use App\Models\AttemptResponse;
use App\Models\ExamSection;
use App\Models\Question;
use App\Models\QuestionSet;
use App\Models\QuestionType;
use App\Models\ScoreResult;
use App\Models\Skill;
use App\Models\TestAttempt;
use App\Models\User;
use App\Services\AiAnalysisDataService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesStudyPrepSchema;
use Tests\TestCase;

class AiAnalysisDataServiceTest extends TestCase
{
    use CreatesStudyPrepSchema;
    use RefreshDatabase;

    private AiAnalysisDataService $service;

    private User $user1;

    private User $user2;

    private Skill $lcSkill;

    private Skill $rcSkill;

    private Skill $spSkill;

    private ExamSection $part1Section;

    private ExamSection $part2Section;

    private ExamSection $part5Section;

    private ExamSection $part6Section;

    private ExamSection $speakingSection;

    private QuestionType $mcType;

    private QuestionType $speakType;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createStudyPrepSchema();

        $this->service = app(AiAnalysisDataService::class);

        $this->user1 = User::query()->create([
            'user_name' => 'ai_user_1',
            'email' => 'ai1@studyprep.test',
            'password_hash' => bcrypt('password'),
            'full_name' => 'AI Test Student One',
            'energy' => 10,
        ]);

        $this->user2 = User::query()->create([
            'user_name' => 'ai_user_2',
            'email' => 'ai2@studyprep.test',
            'password_hash' => bcrypt('password'),
            'full_name' => 'AI Test Student Two',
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

        $this->spSkill = Skill::query()->create([
            'skill_id' => 3,
            'code' => 'SPEAKING',
            'skill_name' => 'Speaking',
        ]);

        $this->part1Section = ExamSection::query()->create([
            'skill_id' => $this->lcSkill->skill_id,
            'code' => 'PART1',
            'name' => 'Part 1: Photographs',
            'sequence_no' => 1,
        ]);

        $this->part2Section = ExamSection::query()->create([
            'skill_id' => $this->lcSkill->skill_id,
            'code' => 'PART2',
            'name' => 'Part 2: Question-Response',
            'sequence_no' => 2,
        ]);

        $this->part5Section = ExamSection::query()->create([
            'skill_id' => $this->rcSkill->skill_id,
            'code' => 'PART5',
            'name' => 'Part 5: Incomplete Sentences',
            'sequence_no' => 5,
        ]);

        $this->part6Section = ExamSection::query()->create([
            'skill_id' => $this->rcSkill->skill_id,
            'code' => 'PART6',
            'name' => 'Part 6: Text Completion',
            'sequence_no' => 6,
        ]);

        $this->speakingSection = ExamSection::query()->create([
            'skill_id' => $this->spSkill->skill_id,
            'code' => 'SPEAKING_P1',
            'name' => 'Speaking Part 1',
            'sequence_no' => 10,
        ]);

        $this->mcType = QuestionType::query()->create([
            'name' => 'Single Choice',
            'response_mode' => 'SINGLE_CHOICE',
        ]);

        $this->speakType = QuestionType::query()->create([
            'name' => 'Speaking Recording',
            'response_mode' => 'AUDIO_RECORD',
        ]);
    }

    /**
     * Tạo câu hỏi trắc nghiệm kèm các phương án A, B, C, D.
     */
    private function createQuestion(
        ExamSection $section,
        string $content,
        string $correctLabel = 'A',
        ?string $difficulty = 'MEDIUM',
        ?string $explanation = 'Giải thích chi tiết',
        ?int $questionSetId = null
    ): Question {
        $q = Question::query()->create([
            'section_id' => $section->section_id,
            'question_type_id' => $this->mcType->question_type_id,
            'question_set_id' => $questionSetId,
            'content' => $content,
            'explanation' => $explanation,
            'difficulty' => $difficulty ?? '',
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

    /**
     * Test cấu trúc JSON đầu vào chuẩn xác theo hợp đồng đặc tả khi chưa có dữ liệu.
     */
    public function test_json_structure_with_empty_user_data(): void
    {
        $input = $this->service->buildAnalysisInput($this->user1->user_id);

        // 1. Root structure
        $this->assertEquals('1.0', $input['schema_version']);
        $this->assertEquals('CUMULATIVE_LR', $input['analysis_scope']);
        $this->assertArrayHasKey('metadata', $input);
        $this->assertArrayHasKey('overview', $input);
        $this->assertArrayHasKey('skills', $input);
        $this->assertArrayHasKey('parts', $input);
        $this->assertArrayHasKey('question_sets', $input);
        $this->assertArrayHasKey('sample_questions', $input);

        // 2. Metadata
        $this->assertNull($input['metadata']['anchor_attempt_id']);
        $this->assertEquals('1.0', $input['metadata']['mastery_formula_version']);
        $this->assertEquals('vi', $input['metadata']['analysis_language']);
        $this->assertTrue($input['metadata']['text_only']);
        $this->assertNotEmpty($input['metadata']['data_fingerprint']);

        // 3. Overview
        $this->assertEquals(0, $input['overview']['total_attempts']);
        $this->assertEquals(0, $input['overview']['total_question_responses']);
        $this->assertEquals(0, $input['overview']['total_unique_questions']);
        $this->assertEquals(0, $input['overview']['total_correct']);
        $this->assertNull($input['overview']['overall_accuracy']);
        $this->assertEquals(0, $input['overview']['session_counts']['PRACTICE']);

        // 4. Skills (2 skills: LISTENING, READING)
        $this->assertCount(2, $input['skills']);
        $this->assertEquals('LISTENING', $input['skills'][0]['skill_code']);
        $this->assertNull($input['skills'][0]['mastery']);
        $this->assertEquals(0, $input['skills'][0]['evaluated_parts']);
        $this->assertEquals(4, $input['skills'][0]['total_parts']);

        $this->assertEquals('READING', $input['skills'][1]['skill_code']);
        $this->assertNull($input['skills'][1]['mastery']);
        $this->assertEquals(0, $input['skills'][1]['evaluated_parts']);
        $this->assertEquals(3, $input['skills'][1]['total_parts']);

        // 5. Parts (Đủ 7 Part từ 1 đến 7)
        $this->assertCount(7, $input['parts']);
        for ($p = 1; $p <= 7; $p++) {
            $partData = $input['parts'][$p - 1];
            $this->assertEquals($p, $partData['part']);
            $this->assertEquals(0, $partData['total_responses']);
            $this->assertEquals(0, $partData['unique_questions']);
            $this->assertNull($partData['accuracy']);
            $this->assertNull($partData['mastery']);
            $this->assertNull($partData['mastery_level']);
            $this->assertEquals('NO_DATA', $partData['confidence']);
            $this->assertNull($partData['difficulty_stats']);
            $this->assertEquals(0, $partData['sample_summary']['sample_count']);
        }
    }

    /**
     * Test tổng hợp dữ liệu với nhiều phiên làm bài (PRACTICE, PRACTICE_PART, FULL_TEST)
     * và tính toán đúng các chỉ số A, R, F, M.
     */
    public function test_full_cumulative_aggregation_and_mastery(): void
    {
        // Tạo 6 câu hỏi Part 5 (Reading)
        $p5Questions = [];
        for ($i = 1; $i <= 6; $i++) {
            $p5Questions[$i] = $this->createQuestion(
                $this->part5Section,
                "Part 5 Question {$i}",
                'A',
                'EASY'
            );
        }

        // Lượt 1: PRACTICE_PART làm 5 câu đầu (1..5), làm đúng hết
        $att1 = TestAttempt::query()->create([
            'user_id' => $this->user1->user_id,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE_PART,
            'status' => TestAttempt::STATUS_COMPLETED,
            'started_at' => Carbon::parse('2026-11-20 10:00:00'),
            'submitted_at' => Carbon::parse('2026-11-20 10:15:00'),
        ]);

        foreach (range(1, 5) as $idx => $qi) {
            AttemptResponse::query()->create([
                'attempt_id' => $att1->attempt_id,
                'question_id' => $p5Questions[$qi]->question_id,
                'sequence_no' => $idx + 1,
                'text_response' => 'A', // Đúng
                'score' => 1.0,
                'submitted_at' => Carbon::parse('2026-11-20 10:15:00'),
            ]);
        }

        // Lượt 2: FULL_TEST làm câu 6 (đúng) và làm lại câu 1 (làm sai)
        $att2 = TestAttempt::query()->create([
            'user_id' => $this->user1->user_id,
            'session_type' => TestAttempt::SESSION_TYPE_FULL_TEST,
            'status' => TestAttempt::STATUS_COMPLETED,
            'started_at' => Carbon::parse('2026-11-21 14:00:00'),
            'submitted_at' => Carbon::parse('2026-11-21 16:00:00'),
        ]);

        ScoreResult::query()->create([
            'attempt_id' => $att2->attempt_id,
            'reading_score' => 200,
            'listening_score' => 200,
            'total_score' => 400,
            'graded_at' => Carbon::parse('2026-11-21 16:05:00'),
        ]);

        AttemptResponse::query()->create([
            'attempt_id' => $att2->attempt_id,
            'question_id' => $p5Questions[6]->question_id,
            'sequence_no' => 1,
            'text_response' => 'A', // Đúng (lần đầu câu 6)
            'score' => 1.0,
            'submitted_at' => Carbon::parse('2026-11-21 16:00:00'),
        ]);

        AttemptResponse::query()->create([
            'attempt_id' => $att2->attempt_id,
            'question_id' => $p5Questions[1]->question_id,
            'sequence_no' => 2,
            'text_response' => 'B', // Sai (lần 2 của câu 1)
            'score' => 0.0,
            'submitted_at' => Carbon::parse('2026-11-21 16:00:00'),
        ]);

        $input = $this->service->buildAnalysisInput($this->user1->user_id);

        // Kiểm tra overview
        $this->assertEquals(2, $input['overview']['total_attempts']);
        $this->assertEquals(7, $input['overview']['total_question_responses']); // 5 + 2 = 7
        $this->assertEquals(6, $input['overview']['total_unique_questions']); // 6 câu khác nhau
        $this->assertEquals(6, $input['overview']['total_correct']); // 5 đúng lượt 1 + 1 đúng lượt 2
        $this->assertEquals(1, $input['overview']['session_counts']['PRACTICE_PART']);
        $this->assertEquals(1, $input['overview']['session_counts']['FULL_TEST']);
        $this->assertEquals($att2->attempt_id, $input['metadata']['anchor_attempt_id']);

        // Kiểm tra Part 5
        $p5 = $input['parts'][4]; // Part 5 ở index 4
        $this->assertEquals(5, $p5['part']);
        $this->assertEquals(7, $p5['total_responses']);
        $this->assertEquals(6, $p5['unique_questions']);
        $this->assertEquals(6, $p5['correct']);
        $this->assertEquals(1, $p5['wrong']);
        $this->assertEquals(0, $p5['unanswered']);
        $this->assertEquals(85.71, $p5['accuracy']); // 6/7 * 100 = 85.71%
        $this->assertEquals('LOW', $p5['confidence']); // 6 câu => LOW (5..19)
        $this->assertNotNull($p5['mastery']);
        $this->assertNotNull($p5['mastery_level']);

        // F: cả 6 câu đều đúng ở lần đầu gặp => F = 100.0%
        $this->assertEquals(100.0, $p5['mastery_components']['first_attempt_accuracy']);

        // difficulty_stats được tổng hợp
        $this->assertNotNull($p5['difficulty_stats']);
        $this->assertEquals(7, $p5['difficulty_stats']['known_count']);
        $this->assertEquals(0, $p5['difficulty_stats']['unknown_count']);
        $this->assertEquals(7, $p5['difficulty_stats']['by_level']['EASY']['total']);
        $this->assertEquals(6, $p5['difficulty_stats']['by_level']['EASY']['correct']);

        // Reading Skill có evaluated_parts = 1, total_parts = 3
        $readingSkill = $input['skills'][1];
        $this->assertEquals(1, $readingSkill['evaluated_parts']);
        $this->assertEquals(3, $readingSkill['total_parts']);
        $this->assertEquals($p5['mastery'], $readingSkill['mastery']);
    }

    /**
     * Test câu hỏi bỏ trống (unanswered) được phân biệt rõ với câu làm sai.
     */
    public function test_unanswered_question_handling(): void
    {
        $q = $this->createQuestion($this->part1Section, 'Photo question', 'A');

        $att = TestAttempt::query()->create([
            'user_id' => $this->user1->user_id,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
            'status' => TestAttempt::STATUS_COMPLETED,
            'started_at' => now(),
            'submitted_at' => now(),
        ]);

        AttemptResponse::query()->create([
            'attempt_id' => $att->attempt_id,
            'question_id' => $q->question_id,
            'sequence_no' => 1,
            'text_response' => null, // Không trả lời
            'score' => 0.0,
            'submitted_at' => now(),
        ]);

        $input = $this->service->buildAnalysisInput($this->user1->user_id);
        $p1 = $input['parts'][0];

        $this->assertEquals(1, $p1['total_responses']);
        $this->assertEquals(0, $p1['correct']);
        $this->assertEquals(0, $p1['wrong']);
        $this->assertEquals(1, $p1['unanswered']);

        $sample = $input['sample_questions'][0];
        $this->assertTrue($sample['unanswered']);
        $this->assertNull($sample['selected_answer']);
        $this->assertFalse($sample['is_correct']);
        $this->assertEquals(1, $sample['encounter_summary']['unanswered']);
    }

    /**
     * Test loại trừ câu hỏi Speaking, Writing và Flashcard.
     */
    public function test_speaking_and_writing_are_excluded(): void
    {
        // Tạo câu hỏi Speaking
        $spQuestion = Question::query()->create([
            'section_id' => $this->speakingSection->section_id,
            'question_type_id' => $this->speakType->question_type_id,
            'content' => 'Speaking question 1',
            'difficulty' => 'MEDIUM',
            'status' => 'ACTIVE',
        ]);

        $att = TestAttempt::query()->create([
            'user_id' => $this->user1->user_id,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
            'status' => TestAttempt::STATUS_COMPLETED,
            'started_at' => now(),
            'submitted_at' => now(),
        ]);

        AttemptResponse::query()->create([
            'attempt_id' => $att->attempt_id,
            'question_id' => $spQuestion->question_id,
            'sequence_no' => 1,
            'text_response' => 'my speech',
            'score' => 1.0,
            'submitted_at' => now(),
        ]);

        $input = $this->service->buildAnalysisInput($this->user1->user_id);

        // Speaking không được đưa vào tổng hợp
        $this->assertEquals(0, $input['overview']['total_question_responses']);
        $this->assertEquals(0, $input['overview']['total_unique_questions']);
    }

    /**
     * Test loại trừ phiên làm dở (IN_PROGRESS), FULL_TEST chưa chấm điểm, và PRACTICE chưa có kết quả chấm.
     */
    public function test_in_progress_and_ungraded_attempts_are_excluded(): void
    {
        $q = $this->createQuestion($this->part1Section, 'Photo Q', 'A');

        // 1. Bài IN_PROGRESS
        $attInProg = TestAttempt::query()->create([
            'user_id' => $this->user1->user_id,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
            'status' => TestAttempt::STATUS_IN_PROGRESS,
            'started_at' => now(),
        ]);

        AttemptResponse::query()->create([
            'attempt_id' => $attInProg->attempt_id,
            'question_id' => $q->question_id,
            'sequence_no' => 1,
            'text_response' => 'A',
            'submitted_at' => now(),
        ]);

        // 2. Bài FULL_TEST SUBMITTED nhưng không có ScoreResult (chưa chấm)
        $attFull = TestAttempt::query()->create([
            'user_id' => $this->user1->user_id,
            'session_type' => TestAttempt::SESSION_TYPE_FULL_TEST,
            'status' => 'SUBMITTED',
            'started_at' => now(),
            'submitted_at' => now(),
        ]);

        AttemptResponse::query()->create([
            'attempt_id' => $attFull->attempt_id,
            'question_id' => $q->question_id,
            'sequence_no' => 1,
            'text_response' => 'A',
            'submitted_at' => now(),
        ]);

        // 3. Bài PRACTICE COMPLETED nhưng responses chưa được chấm điểm (score null và không có ScoreResult)
        $attPracticeUngraded = TestAttempt::query()->create([
            'user_id' => $this->user1->user_id,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
            'status' => TestAttempt::STATUS_COMPLETED,
            'started_at' => now(),
            'submitted_at' => now(),
        ]);

        AttemptResponse::query()->create([
            'attempt_id' => $attPracticeUngraded->attempt_id,
            'question_id' => $q->question_id,
            'sequence_no' => 1,
            'text_response' => 'A',
            'score' => null,
            'submitted_at' => null,
        ]);

        $input = $this->service->buildAnalysisInput($this->user1->user_id);

        $this->assertEquals(0, $input['overview']['total_attempts']);
        $this->assertEquals(0, $input['overview']['total_question_responses']);
    }

    /**
     * Test session_type EXAM bị loại bỏ hoàn toàn khỏi phân tích và điều kiện phân tích lần đầu.
     */
    public function test_exam_session_type_is_completely_excluded(): void
    {
        $q = $this->createQuestion($this->part1Section, 'Exam Q', 'A');

        $attExam = TestAttempt::query()->create([
            'user_id' => $this->user1->user_id,
            'session_type' => 'EXAM',
            'status' => TestAttempt::STATUS_COMPLETED,
            'started_at' => now(),
            'submitted_at' => now(),
        ]);

        ScoreResult::query()->create([
            'attempt_id' => $attExam->attempt_id,
            'listening_score' => 100,
            'total_score' => 100,
            'graded_at' => now(),
        ]);

        AttemptResponse::query()->create([
            'attempt_id' => $attExam->attempt_id,
            'question_id' => $q->question_id,
            'sequence_no' => 1,
            'text_response' => 'A',
            'score' => 1.0,
            'submitted_at' => now(),
        ]);

        // 1. Không xuất hiện trong dữ liệu phân tích
        $input = $this->service->buildAnalysisInput($this->user1->user_id);
        $this->assertEquals(0, $input['overview']['total_attempts']);
        $this->assertEquals(0, $input['overview']['total_question_responses']);

        // 2. Không được tính vào điều kiện phân tích lần đầu
        $eligibility = $this->service->checkFirstAnalysisEligibility($this->user1->user_id);
        $this->assertFalse($eligibility['eligible']);
    }

    /**
     * Test lọc thời điểm chốt data_cutoff_at theo thời điểm hoàn thành (submitted_at/ended_at),
     * không sử dụng started_at.
     */
    public function test_cutoff_filters_by_completion_time_not_started_at(): void
    {
        $q1 = $this->createQuestion($this->part5Section, 'Before Cutoff Q', 'A');
        $q2 = $this->createQuestion($this->part5Section, 'After Cutoff Q', 'B');

        // Mốc chốt dữ liệu: 19:30
        $cutoff = Carbon::parse('2026-11-20 19:30:00');

        // Bài 1: Bắt đầu 19:00, nộp 19:20 (trước cutoff) -> ĐƯỢC CHỌN
        $attBefore = TestAttempt::query()->create([
            'user_id' => $this->user1->user_id,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
            'status' => TestAttempt::STATUS_COMPLETED,
            'started_at' => Carbon::parse('2026-11-20 19:00:00'),
            'ended_at' => Carbon::parse('2026-11-20 19:20:00'),
            'submitted_at' => Carbon::parse('2026-11-20 19:20:00'),
        ]);

        AttemptResponse::query()->create([
            'attempt_id' => $attBefore->attempt_id,
            'question_id' => $q1->question_id,
            'sequence_no' => 1,
            'text_response' => 'A',
            'score' => 1.0,
            'submitted_at' => Carbon::parse('2026-11-20 19:20:00'),
        ]);

        // Bài 2: Bắt đầu 19:00 (trước cutoff), nhưng nộp 20:00 (sau cutoff) -> BỊ LOẠI BỎ
        $attAfter = TestAttempt::query()->create([
            'user_id' => $this->user1->user_id,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
            'status' => TestAttempt::STATUS_COMPLETED,
            'started_at' => Carbon::parse('2026-11-20 19:00:00'),
            'ended_at' => Carbon::parse('2026-11-20 20:00:00'),
            'submitted_at' => Carbon::parse('2026-11-20 20:00:00'),
        ]);

        AttemptResponse::query()->create([
            'attempt_id' => $attAfter->attempt_id,
            'question_id' => $q2->question_id,
            'sequence_no' => 1,
            'text_response' => 'B',
            'score' => 1.0,
            'submitted_at' => Carbon::parse('2026-11-20 20:00:00'),
        ]);

        $input = $this->service->buildAnalysisInput($this->user1->user_id, $cutoff);

        // Chỉ chứa bài 1
        $this->assertEquals(1, $input['overview']['total_attempts']);
        $this->assertEquals(1, $input['overview']['total_question_responses']);
        $this->assertEquals($attBefore->attempt_id, $input['metadata']['anchor_attempt_id']);
        $this->assertEquals($q1->question_id, $input['sample_questions'][0]['question_id']);
    }

    /**
     * Test câu bỏ trống (unanswered) không bị đưa vào recent_wrong
     * và không làm tăng số lần sai trong repeat_wrong.
     */
    public function test_unanswered_question_is_not_recent_wrong_or_repeat_wrong(): void
    {
        // Tạo câu hỏi Part 5
        $q = $this->createQuestion($this->part5Section, 'Skipped Q', 'A');

        // Lần 1: Làm đúng
        $att1 = TestAttempt::query()->create([
            'user_id' => $this->user1->user_id,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
            'status' => TestAttempt::STATUS_COMPLETED,
            'started_at' => Carbon::parse('2026-11-20 10:00:00'),
            'submitted_at' => Carbon::parse('2026-11-20 10:10:00'),
        ]);
        AttemptResponse::query()->create([
            'attempt_id' => $att1->attempt_id,
            'question_id' => $q->question_id,
            'sequence_no' => 1,
            'text_response' => 'A', // Đúng
            'score' => 1.0,
            'submitted_at' => Carbon::parse('2026-11-20 10:10:00'),
        ]);

        // Lần 2: Bỏ trống (không chọn đáp án)
        $att2 = TestAttempt::query()->create([
            'user_id' => $this->user1->user_id,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
            'status' => TestAttempt::STATUS_COMPLETED,
            'started_at' => Carbon::parse('2026-11-20 11:00:00'),
            'submitted_at' => Carbon::parse('2026-11-20 11:10:00'),
        ]);
        AttemptResponse::query()->create([
            'attempt_id' => $att2->attempt_id,
            'question_id' => $q->question_id,
            'sequence_no' => 1,
            'text_response' => null, // Bỏ trống
            'score' => 0.0,
            'submitted_at' => Carbon::parse('2026-11-20 11:10:00'),
        ]);

        $input = $this->service->buildAnalysisInput($this->user1->user_id);

        $sample = $input['sample_questions'][0];
        $this->assertEquals(0, $sample['encounter_summary']['wrong']); // wrong không tăng vì bỏ trống
        $this->assertEquals(1, $sample['encounter_summary']['unanswered']);
        $this->assertEquals(1, $sample['encounter_summary']['correct']);
        $this->assertEquals(2, $sample['encounter_summary']['total']);
    }

    /**
     * Test cô lập dữ liệu người dùng: không bị trộn dữ liệu của user khác.
     */
    public function test_user_data_isolation(): void
    {
        $q1 = $this->createQuestion($this->part5Section, 'User 1 Q', 'A');
        $q2 = $this->createQuestion($this->part5Section, 'User 2 Q', 'B');

        $att1 = TestAttempt::query()->create([
            'user_id' => $this->user1->user_id,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
            'status' => TestAttempt::STATUS_COMPLETED,
            'started_at' => now(),
            'submitted_at' => now(),
        ]);

        AttemptResponse::query()->create([
            'attempt_id' => $att1->attempt_id,
            'question_id' => $q1->question_id,
            'sequence_no' => 1,
            'text_response' => 'A',
            'score' => 1.0,
            'submitted_at' => now(),
        ]);

        $att2 = TestAttempt::query()->create([
            'user_id' => $this->user2->user_id,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
            'status' => TestAttempt::STATUS_COMPLETED,
            'started_at' => now(),
            'submitted_at' => now(),
        ]);

        AttemptResponse::query()->create([
            'attempt_id' => $att2->attempt_id,
            'question_id' => $q2->question_id,
            'sequence_no' => 1,
            'text_response' => 'B',
            'score' => 1.0,
            'submitted_at' => now(),
        ]);

        $input1 = $this->service->buildAnalysisInput($this->user1->user_id);
        $this->assertEquals(1, $input1['overview']['total_question_responses']);
        $this->assertEquals($q1->question_id, $input1['sample_questions'][0]['question_id']);

        $input2 = $this->service->buildAnalysisInput($this->user2->user_id);
        $this->assertEquals(1, $input2['overview']['total_question_responses']);
        $this->assertEquals($q2->question_id, $input2['sample_questions'][0]['question_id']);
    }

    /**
     * Test lựa chọn câu hỏi đại diện: không trùng question_id, không lặp question_set,
     * tối đa 10 câu/Part, trích xuất stimulus_text và transcript (không có media).
     */
    public function test_sample_questions_and_question_set_handling(): void
    {
        $qSet = QuestionSet::query()->create([
            'title' => 'Set Part 6 Reading',
            'stimulus_text' => 'Passage text about office renovation.',
            'transcript' => null,
            'media_url' => 'https://example.com/image.jpg',
            'audio_url' => 'https://example.com/audio.mp3',
        ]);

        // Tạo 12 câu hỏi cho Part 6 (cùng question_set)
        for ($i = 1; $i <= 12; $i++) {
            $this->createQuestion(
                $this->part6Section,
                "Part 6 Question #{$i}",
                'A',
                'HARD',
                "Explanation for question #{$i}",
                $qSet->question_set_id
            );
        }

        $att = TestAttempt::query()->create([
            'user_id' => $this->user1->user_id,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE_PART,
            'status' => TestAttempt::STATUS_COMPLETED,
            'started_at' => now(),
            'submitted_at' => now(),
        ]);

        $allP6 = Question::query()->where('section_id', $this->part6Section->section_id)->get();
        foreach ($allP6 as $idx => $q) {
            AttemptResponse::query()->create([
                'attempt_id' => $att->attempt_id,
                'question_id' => $q->question_id,
                'sequence_no' => $idx + 1,
                'text_response' => ($idx < 5 ? 'A' : 'B'), // 5 câu đúng, 7 câu sai
                'score' => ($idx < 5 ? 1.0 : 0.0),
                'submitted_at' => now(),
            ]);
        }

        $input = $this->service->buildAnalysisInput($this->user1->user_id);

        // 1. Số câu đại diện Part 6 không vượt quá giới hạn 10 câu
        $p6Samples = array_filter($input['sample_questions'], fn ($s) => $s['part'] === 6);
        $this->assertCount(10, $p6Samples);

        // 2. Không có question_id bị trùng lặp
        $sampleQids = array_column($p6Samples, 'question_id');
        $this->assertEquals(count($sampleQids), count(array_unique($sampleQids)));

        // 3. Question set chỉ xuất hiện 1 lần duy nhất trong mảng question_sets
        $this->assertCount(1, $input['question_sets']);
        $this->assertEquals($qSet->question_set_id, $input['question_sets'][0]['question_set_id']);
        $this->assertEquals('Passage text about office renovation.', $input['question_sets'][0]['stimulus_text']);

        // 4. Tuyệt đối không gửi đường dẫn media trong question_sets
        $this->assertArrayNotHasKey('media_url', $input['question_sets'][0]);
        $this->assertArrayNotHasKey('audio_url', $input['question_sets'][0]);
    }

    /**
     * Test tính nhất quán (idempotence): chạy lại với cùng dữ liệu tạo ra kết quả giống nhau
     * và cùng data_fingerprint.
     */
    public function test_data_consistency_and_fingerprint_stability(): void
    {
        $q = $this->createQuestion($this->part1Section, 'Consistency Q', 'A');

        $att = TestAttempt::query()->create([
            'user_id' => $this->user1->user_id,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
            'status' => TestAttempt::STATUS_COMPLETED,
            'started_at' => Carbon::parse('2026-11-25 10:00:00'),
            'submitted_at' => Carbon::parse('2026-11-25 10:05:00'),
        ]);

        AttemptResponse::query()->create([
            'attempt_id' => $att->attempt_id,
            'question_id' => $q->question_id,
            'sequence_no' => 1,
            'text_response' => 'A',
            'score' => 1.0,
            'submitted_at' => Carbon::parse('2026-11-25 10:05:00'),
        ]);

        $cutoff = Carbon::parse('2026-11-25 12:00:00');
        $run1 = $this->service->buildAnalysisInput($this->user1->user_id, $cutoff);
        $run2 = $this->service->buildAnalysisInput($this->user1->user_id, $cutoff);

        $this->assertEquals($run1['metadata']['data_fingerprint'], $run2['metadata']['data_fingerprint']);
        $this->assertEquals($run1['overview'], $run2['overview']);
        $this->assertEquals($run1['parts'], $run2['parts']);
        $this->assertEquals($run1['skills'], $run2['skills']);
    }

    /**
     * Test danh sách Part ưu tiên cải thiện (M < 60 và đủ dữ liệu).
     */
    public function test_priority_improvement_parts_selection(): void
    {
        // Tạo 5 câu Part 5 (làm đúng 1/5 => M thấp < 60)
        for ($i = 1; $i <= 5; $i++) {
            $q = $this->createQuestion($this->part5Section, "P5 Q {$i}", 'A');
            $att = TestAttempt::query()->create([
                'user_id' => $this->user1->user_id,
                'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
                'status' => TestAttempt::STATUS_COMPLETED,
                'started_at' => now(),
                'submitted_at' => now(),
            ]);

            AttemptResponse::query()->create([
                'attempt_id' => $att->attempt_id,
                'question_id' => $q->question_id,
                'sequence_no' => 1,
                'text_response' => ($i === 1 ? 'A' : 'B'), // 1 câu đúng, 4 câu sai
                'score' => ($i === 1 ? 1.0 : 0.0),
                'submitted_at' => now(),
            ]);
        }

        $input = $this->service->buildAnalysisInput($this->user1->user_id);
        $priorityParts = $this->service->getPriorityImprovementParts($input);

        $this->assertNotEmpty($priorityParts);
        $this->assertEquals(5, $priorityParts[0]['part']);
        $this->assertLessThan(60.0, $priorityParts[0]['mastery']);
    }

    /**
     * Test điều kiện kiểm tra phân tích lần đầu.
     */
    public function test_first_analysis_eligibility_check(): void
    {
        // 1. Chưa làm bài nào
        $check1 = $this->service->checkFirstAnalysisEligibility($this->user1->user_id);
        $this->assertFalse($check1['eligible']);
        $this->assertStringContainsString('PRACTICE_PART', $check1['reason']);

        // 2. Làm PRACTICE nhưng không phải PRACTICE_PART / FULL_TEST
        $q = $this->createQuestion($this->part5Section, 'Eligible Q', 'A');
        $att = TestAttempt::query()->create([
            'user_id' => $this->user1->user_id,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
            'status' => TestAttempt::STATUS_COMPLETED,
            'started_at' => now(),
            'submitted_at' => now(),
        ]);
        AttemptResponse::query()->create([
            'attempt_id' => $att->attempt_id,
            'question_id' => $q->question_id,
            'sequence_no' => 1,
            'text_response' => 'A',
            'submitted_at' => now(),
        ]);

        $check2 = $this->service->checkFirstAnalysisEligibility($this->user1->user_id);
        $this->assertFalse($check2['eligible']);

        // 3. Làm 5 câu PRACTICE_PART => Đủ điều kiện!
        $attPart = TestAttempt::query()->create([
            'user_id' => $this->user1->user_id,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE_PART,
            'status' => TestAttempt::STATUS_COMPLETED,
            'started_at' => now(),
            'submitted_at' => now(),
        ]);

        for ($i = 1; $i <= 5; $i++) {
            $qPart = $this->createQuestion($this->part1Section, "Photo P1 Q{$i}", 'A');
            AttemptResponse::query()->create([
                'attempt_id' => $attPart->attempt_id,
                'question_id' => $qPart->question_id,
                'sequence_no' => $i,
                'text_response' => 'A',
                'submitted_at' => now(),
            ]);
        }

        $check3 = $this->service->checkFirstAnalysisEligibility($this->user1->user_id);
        $this->assertTrue($check3['eligible']);
        $this->assertNull($check3['reason']);
    }

    /**
     * Test toàn diện hợp đồng JSON đầu vào thỏa mãn đầy đủ 11 điều kiện kiểm tra của quy chuẩn nghiệm thu.
     */
    public function test_complete_json_contract_and_spec_requirements_verification(): void
    {
        $qSet = QuestionSet::query()->create([
            'title' => 'Reading Set',
            'stimulus_text' => 'Announcement text for employees.',
            'transcript' => null,
            'media_url' => 'https://example.com/image.png',
            'audio_url' => 'https://example.com/audio.mp3',
        ]);

        // Part 1: 5 câu (Listening) -> đủ dữ liệu
        for ($i = 1; $i <= 5; $i++) {
            $q = $this->createQuestion($this->part1Section, "P1 Q{$i}", 'A', 'EASY', 'P1 explanation');
            $att = TestAttempt::query()->create([
                'user_id' => $this->user1->user_id,
                'session_type' => TestAttempt::SESSION_TYPE_PRACTICE_PART,
                'status' => TestAttempt::STATUS_COMPLETED,
                'started_at' => now()->subHours(5),
                'submitted_at' => now()->subHours(5),
            ]);
            AttemptResponse::query()->create([
                'attempt_id' => $att->attempt_id,
                'question_id' => $q->question_id,
                'sequence_no' => $i,
                'text_response' => 'A',
                'score' => 1.0,
                'submitted_at' => now()->subHours(5),
            ]);
        }

        // Part 2: 2 câu (Listening) -> INSUFFICIENT
        for ($i = 1; $i <= 2; $i++) {
            $q = $this->createQuestion($this->part2Section, "P2 Q{$i}", 'B', null, null); // Thiếu độ khó, thiếu explanation
            $att = TestAttempt::query()->create([
                'user_id' => $this->user1->user_id,
                'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
                'status' => TestAttempt::STATUS_COMPLETED,
                'started_at' => now()->subHours(4),
                'submitted_at' => now()->subHours(4),
            ]);
            AttemptResponse::query()->create([
                'attempt_id' => $att->attempt_id,
                'question_id' => $q->question_id,
                'sequence_no' => $i,
                'text_response' => 'B',
                'score' => 1.0,
                'submitted_at' => now()->subHours(4),
            ]);
        }

        // Part 5: 6 câu (Reading) -> đủ dữ liệu
        for ($i = 1; $i <= 6; $i++) {
            $q = $this->createQuestion($this->part5Section, "P5 Q{$i}", 'C', 'HARD', 'P5 explanation');
            $att = TestAttempt::query()->create([
                'user_id' => $this->user1->user_id,
                'session_type' => TestAttempt::SESSION_TYPE_FULL_TEST,
                'status' => TestAttempt::STATUS_COMPLETED,
                'started_at' => now()->subHours(2),
                'submitted_at' => now()->subHours(1),
            ]);
            ScoreResult::query()->create([
                'attempt_id' => $att->attempt_id,
                'reading_score' => 250,
                'total_score' => 250,
                'graded_at' => now()->subHours(1),
            ]);
            AttemptResponse::query()->create([
                'attempt_id' => $att->attempt_id,
                'question_id' => $q->question_id,
                'sequence_no' => $i,
                'text_response' => ($i <= 4 ? 'C' : 'A'),
                'score' => ($i <= 4 ? 1.0 : 0.0),
                'submitted_at' => now()->subHours(1),
            ]);
        }

        // Part 6: 4 câu thuộc QuestionSet (Reading)
        for ($i = 1; $i <= 4; $i++) {
            $q = $this->createQuestion($this->part6Section, "P6 Q{$i}", 'D', 'MEDIUM', null, $qSet->question_set_id);
            $att = TestAttempt::query()->create([
                'user_id' => $this->user1->user_id,
                'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
                'status' => TestAttempt::STATUS_COMPLETED,
                'started_at' => now()->subMinutes(30),
                'submitted_at' => now()->subMinutes(20),
            ]);
            AttemptResponse::query()->create([
                'attempt_id' => $att->attempt_id,
                'question_id' => $q->question_id,
                'sequence_no' => $i,
                'text_response' => 'D',
                'score' => 1.0,
                'submitted_at' => now()->subMinutes(20),
            ]);
        }

        $input = $this->service->buildAnalysisInput($this->user1->user_id);

        // 1. Đủ 7 Part theo thứ tự 1..7
        $this->assertCount(7, $input['parts']);
        for ($p = 1; $p <= 7; $p++) {
            $this->assertEquals($p, $input['parts'][$p - 1]['part']);
        }

        // 2. Đủ 2 kỹ năng Listening và Reading
        $this->assertCount(2, $input['skills']);
        $this->assertEquals('LISTENING', $input['skills'][0]['skill_code']);
        $this->assertEquals('READING', $input['skills'][1]['skill_code']);

        // 3. sample_count trong part khớp với số câu đại diện thực tế của Part
        foreach ($input['parts'] as $partData) {
            $actualSamplesForPart = array_filter($input['sample_questions'], fn ($s) => $s['part'] === $partData['part']);
            $this->assertEquals(count($actualSamplesForPart), $partData['sample_summary']['sample_count']);
        }

        // 4. Không trùng question_id trong sample_questions
        $sampleQids = array_column($input['sample_questions'], 'question_id');
        $this->assertEquals(count($sampleQids), count(array_unique($sampleQids)));

        // 5. Không trùng question_set_id trong question_sets
        $setIds = array_column($input['question_sets'], 'question_set_id');
        $this->assertEquals(count($setIds), count(array_unique($setIds)));

        // 6. Tối đa 10 câu/Part và 70 câu tổng cộng
        $this->assertLessThanOrEqual(70, count($input['sample_questions']));
        for ($p = 1; $p <= 7; $p++) {
            $partSamples = array_filter($input['sample_questions'], fn ($s) => $s['part'] === $p);
            $this->assertLessThanOrEqual(10, count($partSamples));
        }

        // 7. Tuyệt đối không gửi URL hoặc file media
        foreach ($input['question_sets'] as $set) {
            $this->assertArrayNotHasKey('media_url', $set);
            $this->assertArrayNotHasKey('audio_url', $set);
            $this->assertArrayHasKey('stimulus_text', $set);
            $this->assertArrayHasKey('transcript', $set);
        }

        // 8. Thiếu độ khó, transcript hoặc explanation vẫn hoạt động tốt
        $this->assertNotNull($input['overview']);
        $p2Samples = array_filter($input['sample_questions'], fn ($s) => $s['part'] === 2);
        foreach ($p2Samples as $s) {
            $this->assertNull($s['difficulty']); // Không tự ý gán MEDIUM
            $this->assertNull($s['explanation']);
        }

        // 9. Có thông tin số Part đã được đánh giá của từng kỹ năng
        $this->assertEquals(1, $input['skills'][0]['evaluated_parts']); // Part 1 đủ, Part 2 thiếu
        $this->assertEquals(4, $input['skills'][0]['total_parts']);
        $this->assertEquals(1, $input['skills'][1]['evaluated_parts']); // Part 5 đủ, Part 6 thiếu
        $this->assertEquals(3, $input['skills'][1]['total_parts']);

        // 10. Part chưa đủ dữ liệu (Part 2, 6) có mastery = null, confidence = INSUFFICIENT
        $this->assertNull($input['parts'][1]['mastery']);
        $this->assertEquals('INSUFFICIENT', $input['parts'][1]['confidence']);
        $this->assertNull($input['parts'][5]['mastery']);
        $this->assertEquals('INSUFFICIENT', $input['parts'][5]['confidence']);

        // 11. Cấu trúc đặc tả metadata và overview hợp lệ
        $this->assertEquals('1.0', $input['schema_version']);
        $this->assertEquals('CUMULATIVE_LR', $input['analysis_scope']);
        $this->assertNotEmpty($input['metadata']['data_fingerprint']);
    }
}
