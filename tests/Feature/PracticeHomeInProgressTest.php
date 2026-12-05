<?php

namespace Tests\Feature;

use App\Models\AttemptResponse;
use App\Models\ExamSection;
use App\Models\Question;
use App\Models\QuestionType;
use App\Models\Skill;
use App\Models\TestAttempt;
use App\Models\TestBlueprint;
use App\Models\TestForm;
use App\Models\Topic;
use App\Models\User;
use App\Models\UserVocabulary;
use App\Models\Vocabulary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesStudyPrepSchema;
use Tests\TestCase;

class PracticeHomeInProgressTest extends TestCase
{
    use CreatesStudyPrepSchema;
    use RefreshDatabase;

    private User $user1;

    private User $user2;

    private ExamSection $part5Section;

    private ExamSection $part6Section;

    private ExamSection $writingSection;

    private QuestionType $mcType;

    private QuestionType $textType;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createStudyPrepSchema();

        $this->user1 = User::query()->create([
            'user_name' => 'learner1',
            'email' => 'learner1@example.com',
            'password_hash' => bcrypt('password'),
            'full_name' => 'Learner One',
            'energy' => 5,
        ]);

        $this->user2 = User::query()->create([
            'user_name' => 'learner2',
            'email' => 'learner2@example.com',
            'password_hash' => bcrypt('password'),
            'full_name' => 'Learner Two',
            'energy' => 5,
        ]);

        $rcSkill = Skill::query()->create([
            'skill_id' => 2,
            'code' => 'RC',
            'skill_name' => 'Reading',
        ]);

        $wrtSkill = Skill::query()->create([
            'skill_id' => 11,
            'code' => 'WRT',
            'skill_name' => 'Writing',
        ]);

        $this->part5Section = ExamSection::query()->create([
            'skill_id' => $rcSkill->skill_id,
            'code' => 'PART5',
            'name' => 'Incomplete Sentences',
            'sequence_no' => 5,
        ]);

        $this->part6Section = ExamSection::query()->create([
            'skill_id' => $rcSkill->skill_id,
            'code' => 'PART6',
            'name' => 'Text Completion',
            'sequence_no' => 6,
        ]);

        $this->writingSection = ExamSection::query()->create([
            'skill_id' => $wrtSkill->skill_id,
            'code' => 'WRITING_T1',
            'name' => 'Writing Task 1',
            'sequence_no' => 8,
        ]);

        $this->mcType = QuestionType::query()->create([
            'name' => 'Multiple Choice',
            'response_mode' => 'SINGLE_CHOICE',
        ]);

        $this->textType = QuestionType::query()->create([
            'name' => 'Written Response',
            'response_mode' => 'TEXT',
        ]);
    }

    private function createQuestion(ExamSection $section, ?QuestionType $type = null, string $content = 'Sample question'): Question
    {
        return Question::query()->create([
            'section_id' => $section->section_id,
            'question_type_id' => ($type ?? $this->mcType)->question_type_id,
            'content' => $content,
            'difficulty' => 'MEDIUM',
            'status' => Question::STATUS_ACTIVE,
        ]);
    }

    public function test_guest_does_not_see_in_progress_section_on_practice_page(): void
    {
        $question = $this->createQuestion($this->part5Section);
        $attempt = TestAttempt::query()->create([
            'user_id' => $this->user1->user_id,
            'test_form_id' => null,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
            'started_at' => now()->subMinutes(10),
            'status' => TestAttempt::STATUS_IN_PROGRESS,
        ]);
        AttemptResponse::query()->create([
            'attempt_id' => $attempt->attempt_id,
            'question_id' => $question->question_id,
            'sequence_no' => 1,
            'text_response' => 'A',
        ]);

        $response = $this->get(route('luyen-tap'));

        $response->assertOk();
        $response->assertDontSee('data-section="dang-hoc"', false);
        $response->assertDontSee('Đang học');
        $response->assertSee('Luyện theo kỹ năng');
        $response->assertSee('Củng cố từ vựng');
    }

    public function test_authenticated_user_with_no_in_progress_items_does_not_see_in_progress_section(): void
    {
        $question = $this->createQuestion($this->part5Section);
        $completedAttempt = TestAttempt::query()->create([
            'user_id' => $this->user1->user_id,
            'test_form_id' => null,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
            'started_at' => now()->subHour(),
            'ended_at' => now()->subMinutes(40),
            'submitted_at' => now()->subMinutes(40),
            'status' => TestAttempt::STATUS_COMPLETED,
        ]);
        AttemptResponse::query()->create([
            'attempt_id' => $completedAttempt->attempt_id,
            'question_id' => $question->question_id,
            'sequence_no' => 1,
            'text_response' => 'A',
        ]);

        // Draft viết rỗng được tạo tự động không được tính là đang làm dang dở
        $writingQuestion = $this->createQuestion($this->writingSection, $this->textType, 'Write a sentence');
        $emptyWritingDraft = TestAttempt::query()->create([
            'user_id' => $this->user1->user_id,
            'test_form_id' => null,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
            'started_at' => now()->subMinutes(5),
            'status' => TestAttempt::STATUS_IN_PROGRESS,
        ]);
        AttemptResponse::query()->create([
            'attempt_id' => $emptyWritingDraft->attempt_id,
            'question_id' => $writingQuestion->question_id,
            'sequence_no' => 1,
            'text_response' => null,
        ]);

        $response = $this->actingAs($this->user1)->get(route('luyen-tap'));

        $response->assertOk();
        $response->assertDontSee('data-section="dang-hoc"', false);
        $response->assertDontSee('Đang học');
        $response->assertDontSee('0 mục');
        $response->assertDontSee('Bạn chưa có mục nào đang làm dang dở');
        $response->assertSee('Luyện theo kỹ năng');
        $response->assertSee('Củng cố từ vựng');
        $response->assertDontSee('Nghe: Part 1 – Mô tả tranh');
        $response->assertDontSee('12/20 câu');
    }

    public function test_authenticated_user_sees_top_three_most_recent_in_progress_items_with_real_data(): void
    {
        $q5a = $this->createQuestion($this->part5Section, $this->mcType, 'P5 Q1');
        $q5b = $this->createQuestion($this->part5Section, $this->mcType, 'P5 Q2');
        $q5c = $this->createQuestion($this->part5Section, $this->mcType, 'P5 Q3');
        $q5d = $this->createQuestion($this->part5Section, $this->mcType, 'P5 Q4');

        // 1. Cũ nhất (4 giờ trước): Reading Part 5 (1/4 câu = 25%) -> phải bị loại khi chỉ lấy 3 mục gần nhất
        $oldestReading = TestAttempt::query()->create([
            'user_id' => $this->user1->user_id,
            'test_form_id' => null,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
            'started_at' => now()->subHours(4),
            'status' => TestAttempt::STATUS_IN_PROGRESS,
        ]);
        foreach ([$q5a, $q5b, $q5c, $q5d] as $idx => $q) {
            AttemptResponse::query()->create([
                'attempt_id' => $oldestReading->attempt_id,
                'question_id' => $q->question_id,
                'sequence_no' => $idx + 1,
                'text_response' => $idx === 0 ? 'B' : null,
            ]);
        }

        // 2. Gần thứ 3 (3 giờ trước): Chủ đề từ vựng Business Meetings (1/4 từ = 25%)
        $topic = Topic::query()->create([
            'user_id' => null,
            'name' => 'Business Meetings',
        ]);
        $vocabWords = [];
        for ($i = 1; $i <= 4; $i++) {
            $vocabWords[] = Vocabulary::query()->create([
                'topic_id' => $topic->topic_id,
                'word' => "word{$i}",
                'meaning_vi' => "nghia {$i}",
            ]);
        }
        UserVocabulary::query()->create([
            'user_id' => $this->user1->user_id,
            'vocabulary_id' => $vocabWords[0]->vocabulary_id,
            'is_done' => true,
            'learned_at' => now()->subHours(3),
        ]);

        // 3. Gần thứ 2 (2 giờ trước): Reading Part 6 (1/2 câu = 50%)
        $q6a = $this->createQuestion($this->part6Section, $this->mcType, 'P6 Q1');
        $q6b = $this->createQuestion($this->part6Section, $this->mcType, 'P6 Q2');
        $readingPart6 = TestAttempt::query()->create([
            'user_id' => $this->user1->user_id,
            'test_form_id' => null,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
            'started_at' => now()->subHours(2),
            'status' => TestAttempt::STATUS_IN_PROGRESS,
        ]);
        AttemptResponse::query()->create([
            'attempt_id' => $readingPart6->attempt_id,
            'question_id' => $q6a->question_id,
            'sequence_no' => 1,
            'text_response' => 'A',
        ]);
        AttemptResponse::query()->create([
            'attempt_id' => $readingPart6->attempt_id,
            'question_id' => $q6b->question_id,
            'sequence_no' => 2,
            'text_response' => null,
        ]);

        // 4. Gần nhất (30 phút trước): Đề thi thử IN_PROGRESS (2/3 câu = 67%)
        $blueprint = TestBlueprint::query()->create([
            'name' => 'TOEIC LR Standard',
            'exam_type' => TestForm::EXAM_TYPE_LR,
            'total_time' => 120,
            'status' => 'ACTIVE',
        ]);
        $testForm = TestForm::query()->create([
            'blueprint_id' => $blueprint->blueprint_id,
            'title' => 'TOEIC Actual Test 2026',
        ]);
        $mockAttempt = TestAttempt::query()->create([
            'user_id' => $this->user1->user_id,
            'test_form_id' => $testForm->test_form_id,
            'session_type' => TestAttempt::SESSION_TYPE_FULL_TEST,
            'started_at' => now()->subMinutes(30),
            'status' => TestAttempt::STATUS_IN_PROGRESS,
        ]);
        foreach ([$q5a, $q5b, $q5c] as $idx => $q) {
            AttemptResponse::query()->create([
                'attempt_id' => $mockAttempt->attempt_id,
                'question_id' => $q->question_id,
                'sequence_no' => $idx + 1,
                'text_response' => $idx < 2 ? 'C' : null,
            ]);
        }

        // Đề thi thử đã hết hạn (6 giờ trước) không được hiển thị
        $expiredForm = TestForm::query()->create([
            'blueprint_id' => $blueprint->blueprint_id,
            'title' => 'Expired Mock Test',
        ]);
        $expiredAttempt = TestAttempt::query()->create([
            'user_id' => $this->user1->user_id,
            'test_form_id' => $expiredForm->test_form_id,
            'session_type' => TestAttempt::SESSION_TYPE_FULL_TEST,
            'started_at' => now()->subHours(6),
            'status' => TestAttempt::STATUS_IN_PROGRESS,
        ]);
        AttemptResponse::query()->create([
            'attempt_id' => $expiredAttempt->attempt_id,
            'question_id' => $q5a->question_id,
            'sequence_no' => 1,
            'text_response' => 'A',
        ]);

        // Dữ liệu của người dùng khác không được hiển thị
        $otherUserTopic = Topic::query()->create([
            'user_id' => $this->user2->user_id,
            'name' => 'Private User2 Topic',
        ]);
        $otherVocab = Vocabulary::query()->create([
            'topic_id' => $otherUserTopic->topic_id,
            'word' => 'secret',
            'meaning_vi' => 'bi mat',
        ]);
        $otherVocab2 = Vocabulary::query()->create([
            'topic_id' => $otherUserTopic->topic_id,
            'word' => 'hidden',
            'meaning_vi' => 'an',
        ]);
        UserVocabulary::query()->create([
            'user_id' => $this->user2->user_id,
            'vocabulary_id' => $otherVocab->vocabulary_id,
            'is_done' => true,
            'learned_at' => now()->subMinute(),
        ]);

        $response = $this->actingAs($this->user1)->get(route('luyen-tap'));

        $response->assertOk();
        $response->assertSee('3 mục');
        $response->assertSeeInOrder([
            'Thi thử: TOEIC Actual Test 2026 (Full Test)',
            '2/3 câu',
            '67% hoàn thành',
            'Đọc: Part 6 – Hoàn thành đoạn văn',
            '1/2 câu',
            '50% hoàn thành',
            'Từ vựng: Business Meetings',
            '1/4 từ',
            '25% hoàn thành',
        ]);

        $response->assertSee(route('thi-thu.giao-dien-thi', $mockAttempt->attempt_id), false);
        $response->assertSee(route('luyen-tap.doc.tiep-tuc', ['attempt_id' => $readingPart6->attempt_id]), false);
        $response->assertSee(route('tu-vung.show', ['topicId' => $topic->topic_id]), false);

        $response->assertDontSee('Đọc: Part 5 – Hoàn thành câu');
        $response->assertDontSee('Expired Mock Test');
        $response->assertDontSee('Private User2 Topic');
    }

    public function test_completed_attempt_no_longer_appears_in_in_progress_section(): void
    {
        $q = $this->createQuestion($this->part5Section);
        $attempt = TestAttempt::query()->create([
            'user_id' => $this->user1->user_id,
            'test_form_id' => null,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
            'started_at' => now()->subMinutes(15),
            'status' => TestAttempt::STATUS_IN_PROGRESS,
        ]);
        AttemptResponse::query()->create([
            'attempt_id' => $attempt->attempt_id,
            'question_id' => $q->question_id,
            'sequence_no' => 1,
            'text_response' => 'A',
        ]);

        $this->actingAs($this->user1)
            ->get(route('luyen-tap'))
            ->assertSee('Đọc: Part 5 – Hoàn thành câu')
            ->assertSee('1 mục');

        $attempt->update([
            'status' => TestAttempt::STATUS_COMPLETED,
            'ended_at' => now(),
            'submitted_at' => now(),
        ]);

        $this->actingAs($this->user1)
            ->get(route('luyen-tap'))
            ->assertDontSee('data-section="dang-hoc"', false)
            ->assertDontSee('Đang học')
            ->assertDontSee('Đọc: Part 5 – Hoàn thành câu')
            ->assertDontSee('0 mục');
    }
}
