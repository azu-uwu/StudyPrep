<?php

namespace Tests\Feature;

use App\Models\AttemptResponse;
use App\Models\ExamSection;
use App\Models\Question;
use App\Models\QuestionSet;
use App\Models\QuestionType;
use App\Models\ScoreResult;
use App\Models\Skill;
use App\Models\TestAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesStudyPrepSchema;
use Tests\TestCase;

class WritingHistorySyncTest extends TestCase
{
    use CreatesStudyPrepSchema;
    use RefreshDatabase;

    private User $user;

    private User $otherUser;

    private Skill $wrtSkill;

    private Skill $spkSkill;

    private ExamSection $task1Section;

    private ExamSection $task2Section;

    private ExamSection $task3Section;

    private ExamSection $spkSection;

    private QuestionType $textType;

    private QuestionType $audioType;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createStudyPrepSchema();

        Config::set('danh-gia-viet.api_key', 'test-gemini-key');
        Config::set('danh-gia-viet.model', 'gemini-2.5-flash');

        $this->user = User::query()->create([
            'user_name' => 'writing_student',
            'email' => 'writing@studyprep.test',
            'password_hash' => bcrypt('secret123'),
            'full_name' => 'Writing Student',
            'energy' => 5,
        ]);

        $this->otherUser = User::query()->create([
            'user_name' => 'other_student',
            'email' => 'other@studyprep.test',
            'password_hash' => bcrypt('secret123'),
            'full_name' => 'Other Student',
            'energy' => 5,
        ]);

        $this->wrtSkill = Skill::query()->create([
            'skill_id' => 11,
            'code' => 'WRT',
            'skill_name' => 'Writing',
        ]);

        $this->spkSkill = Skill::query()->create([
            'skill_id' => 10,
            'code' => 'SPK',
            'skill_name' => 'Speaking',
        ]);

        $this->task1Section = ExamSection::query()->create([
            'skill_id' => $this->wrtSkill->skill_id,
            'code' => 'WRITING_T1',
            'name' => 'Writing - Part 1: Write a Sentence (Viết câu theo tranh)',
            'sequence_no' => 8,
        ]);

        $this->task2Section = ExamSection::query()->create([
            'skill_id' => $this->wrtSkill->skill_id,
            'code' => 'WRITING_T2',
            'name' => 'Writing - Part 2: Respond to a Request (Viết email phản hồi)',
            'sequence_no' => 9,
        ]);

        $this->task3Section = ExamSection::query()->create([
            'skill_id' => $this->wrtSkill->skill_id,
            'code' => 'WRITING_T3',
            'name' => 'Writing - Part 3: Opinion Essay (Viết bài luận)',
            'sequence_no' => 10,
        ]);

        $this->spkSection = ExamSection::query()->create([
            'skill_id' => $this->spkSkill->skill_id,
            'code' => 'SPK_T1',
            'name' => 'Speaking - Part 1: Read a Text Aloud',
            'sequence_no' => 11,
        ]);

        $this->textType = QuestionType::query()->create([
            'name' => 'TOEIC Writing - Nhập câu trả lời',
            'response_mode' => 'TEXT',
        ]);

        $this->audioType = QuestionType::query()->create([
            'name' => 'Speaking Audio Response',
            'response_mode' => 'AUDIO',
        ]);
    }

    private function createWritingQuestion(
        ExamSection $section,
        string $content,
        ?string $stimulusText = null,
        ?string $mediaUrl = null
    ): Question {
        $questionSet = QuestionSet::query()->create([
            'title' => 'Set for '.$content,
            'stimulus_text' => $stimulusText,
            'media_url' => $mediaUrl,
            'media_type' => $mediaUrl !== null ? 'IMAGE' : null,
        ]);

        return Question::query()->create([
            'section_id' => $section->section_id,
            'question_type_id' => $this->textType->question_type_id,
            'question_set_id' => $questionSet->question_set_id,
            'content' => $content,
            'difficulty' => 'MEDIUM',
            'status' => Question::STATUS_ACTIVE,
        ]);
    }

    private function fakeGeminiResponse(int $taskScore, int $orgScore, int $grammarScore, int $vocabScore, string $summary): void
    {
        $payload = [
            'summary' => $summary,
            'criteria' => [
                'task' => [
                    'score' => $taskScore,
                    'feedback' => 'Nhận xét đáp ứng đề bài.',
                    'suggestion' => 'Gợi ý đáp ứng đề bài.',
                ],
                'organization' => [
                    'score' => $orgScore,
                    'feedback' => 'Nhận xét độ mạch lạc.',
                    'suggestion' => 'Gợi ý độ mạch lạc.',
                ],
                'grammar' => [
                    'score' => $grammarScore,
                    'feedback' => 'Nhận xét ngữ pháp.',
                    'suggestion' => 'Gợi ý ngữ pháp.',
                ],
                'vocabulary' => [
                    'score' => $vocabScore,
                    'feedback' => 'Nhận xét từ vựng.',
                    'suggestion' => 'Gợi ý từ vựng.',
                ],
            ],
            'corrections' => [
                [
                    'original' => 'Original sample sentence.',
                    'replacement' => 'Improved sample sentence.',
                    'reason' => 'Cải thiện cấu trúc câu.',
                ],
            ],
        ];

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'finishReason' => 'STOP',
                        'content' => [
                            'parts' => [
                                ['text' => json_encode($payload, JSON_UNESCAPED_UNICODE)],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);
    }

    /**
     * TC01: Bài Writing đã được AI chấm 100/100 được lưu đầy đủ và hiển thị 100/100 + Đã chấm trong Lịch sử.
     */
    public function test_tc01_writing_graded_100_persists_to_db_and_displays_in_history(): void
    {
        $question = $this->createWritingQuestion(
            $this->task2Section,
            'Reply to the customer inquiry about shipping delay.',
            'Dear Support, Where is my package?'
        );

        $this->actingAs($this->user)
            ->post(route('luyen-tap.viet.bat-dau', ['type' => 'tra-loi-email', 'question' => $question->question_id]))
            ->assertRedirect();

        $draft = TestAttempt::query()->where('user_id', $this->user->user_id)->firstOrFail();

        $this->actingAs($this->user)
            ->post(route('luyen-tap.viet.nop-bai', ['attempt' => $draft->attempt_id]), [
                'answer' => 'Dear Customer, Your package is on the way and will arrive tomorrow.',
            ])
            ->assertRedirect();

        $this->fakeGeminiResponse(25, 25, 25, 25, 'Bài viết xuất sắc, đạt 100 điểm.');

        $evalResponse = $this->actingAs($this->user)
            ->postJson(route('luyen-tap.viet.danh-gia', ['attempt' => $draft->attempt_id]));

        $evalResponse->assertOk()->assertJsonPath('score', 100);

        $this->assertDatabaseHas('attempts', [
            'attempt_id' => $draft->attempt_id,
            'status' => TestAttempt::STATUS_COMPLETED,
        ]);

        $this->assertDatabaseHas('attempt_response', [
            'attempt_id' => $draft->attempt_id,
            'question_id' => $question->question_id,
            'score' => 100.00,
        ]);

        $this->assertDatabaseHas('score_result', [
            'attempt_id' => $draft->attempt_id,
            'writing_score' => 100.00,
            'total_score' => 100.00,
        ]);

        $historyResponse = $this->actingAs($this->user)->get(route('lich-su'));
        $historyResponse->assertOk();
        $historyResponse->assertSee('100/100');
        $historyResponse->assertSee('Đã chấm');
        $historyResponse->assertDontSee('Đang chấm');
    }

    /**
     * TC02: Nhấn Xem kết quả từ Lịch sử mở popup AI với đầy đủ dữ liệu đã lưu và không gọi lại AI.
     */
    public function test_tc02_view_writing_result_from_history_uses_stored_data_without_calling_ai(): void
    {
        Http::fake();

        $question = $this->createWritingQuestion($this->task3Section, 'Do you agree that remote work improves productivity?');

        $attempt = TestAttempt::query()->create([
            'user_id' => $this->user->user_id,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
            'started_at' => now()->subMinutes(10),
            'ended_at' => now()->subMinutes(5),
            'submitted_at' => now()->subMinutes(5),
            'status' => TestAttempt::STATUS_COMPLETED,
        ]);

        $storedFeedback = [
            'source' => 'writing-ai',
            'model' => 'gemini-2.5-flash',
            'score' => 100,
            'summary' => 'Lập luận chặt chẽ và thuyết phục.',
            'criteria' => [
                [
                    'title' => 'Đáp ứng yêu cầu đề bài',
                    'score' => 25,
                    'feedback' => 'Trả lời trúng trọng tâm.',
                    'suggestion' => 'Duy trì cách triển khai ý.',
                ],
                [
                    'title' => 'Độ rõ ràng và mạch lạc',
                    'score' => 25,
                    'feedback' => 'Bố cục rõ ràng.',
                    'suggestion' => 'Tiếp tục sử dụng từ nối tự nhiên.',
                ],
                [
                    'title' => 'Ngữ pháp và chính tả',
                    'score' => 25,
                    'feedback' => 'Không có lỗi ngữ pháp.',
                    'suggestion' => 'Giữ vững độ chính xác.',
                ],
                [
                    'title' => 'Từ vựng và cách diễn đạt',
                    'score' => 25,
                    'feedback' => 'Từ vựng học thuật phong phú.',
                    'suggestion' => 'Mở rộng thêm collocations.',
                ],
            ],
            'corrections' => [],
        ];

        AttemptResponse::query()->create([
            'attempt_id' => $attempt->attempt_id,
            'question_id' => $question->question_id,
            'sequence_no' => 1,
            'text_response' => 'Remote work increases focus and reduces commuting stress.',
            'score' => 100,
            'feedback' => json_encode($storedFeedback, JSON_UNESCAPED_UNICODE),
            'submitted_at' => now()->subMinutes(5),
        ]);

        // Even when score_result is null (legacy record), History must display 100/100 and embed popup payload
        $historyResponse = $this->actingAs($this->user)->get(route('lich-su'));
        $historyResponse->assertOk();
        $historyResponse->assertSee('100/100');
        $historyResponse->assertSee('Đã chấm');
        $historyResponse->assertSee('data-viet-dialog', false);
        $historyResponse->assertSee("data-writing-result-trigger=\"{$attempt->attempt_id}\"", false);
        $historyResponse->assertSee("data-writing-eval-payload=\"{$attempt->attempt_id}\"", false);

        $embeddedPayload = $this->extractEmbeddedPayload($historyResponse->getContent(), $attempt->attempt_id);
        $this->assertSame('graded', $embeddedPayload['status']);
        $this->assertSame(100, $embeddedPayload['evaluation']['score']);
        $this->assertSame('Lập luận chặt chẽ và thuyết phục.', $embeddedPayload['evaluation']['summary']);
        $this->assertSame('Đáp ứng yêu cầu đề bài', $embeddedPayload['evaluation']['criteria'][0]['title']);

        // Direct route /lich-su/{attemptId} redirects to Writing result page (never Reading 0 điểm)
        $showResponse = $this->actingAs($this->user)->get(route('lich-su.show', ['attemptId' => $attempt->attempt_id]));
        $showResponse->assertRedirect(route('luyen-tap.viet.ket-qua', ['attempt' => $attempt->attempt_id, 'from' => 'history']));

        $resultPage = $this->actingAs($this->user)->get(route('luyen-tap.viet.ket-qua', ['attempt' => $attempt->attempt_id, 'from' => 'history']));
        $resultPage->assertOk();
        $resultPage->assertSee('100/100');
        $resultPayload = $this->extractEmbeddedPayload($resultPage->getContent(), $attempt->attempt_id);
        $this->assertSame('Lập luận chặt chẽ và thuyết phục.', $resultPayload['evaluation']['summary']);

        Http::assertNothingSent();
    }

    /**
     * TC03: Bài Writing có điểm khác 100 (75/100) hiển thị đúng 75/100 và chi tiết tiêu chí.
     */
    public function test_tc03_writing_score_75_displays_accurately_in_history_and_payload(): void
    {
        $question = $this->createWritingQuestion($this->task2Section, 'Respond to the meeting reschedule email.');

        $attempt = TestAttempt::query()->create([
            'user_id' => $this->user->user_id,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
            'started_at' => now()->subMinutes(15),
            'ended_at' => now()->subMinutes(10),
            'submitted_at' => now()->subMinutes(10),
            'status' => TestAttempt::STATUS_COMPLETED,
        ]);

        AttemptResponse::query()->create([
            'attempt_id' => $attempt->attempt_id,
            'question_id' => $question->question_id,
            'sequence_no' => 1,
            'text_response' => 'I can join the meeting on Tuesday at 2 PM.',
            'submitted_at' => now()->subMinutes(10),
        ]);

        $this->fakeGeminiResponse(20, 18, 19, 18, 'Bài viết khá tốt, đạt 75/100 điểm.');

        $this->actingAs($this->user)
            ->postJson(route('luyen-tap.viet.danh-gia', ['attempt' => $attempt->attempt_id]))
            ->assertOk()
            ->assertJsonPath('score', 75);

        $historyResponse = $this->actingAs($this->user)->get(route('lich-su'));
        $historyResponse->assertOk();
        $historyResponse->assertSee('75/100');
        $historyResponse->assertSee('Đã chấm');

        $embeddedPayload = $this->extractEmbeddedPayload($historyResponse->getContent(), $attempt->attempt_id);
        $this->assertSame(75, $embeddedPayload['evaluation']['score']);
        $this->assertSame('Bài viết khá tốt, đạt 75/100 điểm.', $embeddedPayload['evaluation']['summary']);
        $this->assertSame(20, $embeddedPayload['evaluation']['criteria'][0]['score']);
        $this->assertSame(18, $embeddedPayload['evaluation']['criteria'][1]['score']);
    }

    /**
     * TC04: Bài Writing chưa có kết quả AI hiển thị trạng thái Đang chấm, không hiển thị 0/100.
     */
    public function test_tc04_pending_writing_attempt_shows_grading_status_never_zero(): void
    {
        $question = $this->createWritingQuestion($this->task3Section, 'Discuss benefits of public libraries.');

        $attempt = TestAttempt::query()->create([
            'user_id' => $this->user->user_id,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
            'started_at' => now()->subMinutes(5),
            'ended_at' => now()->subMinutes(2),
            'submitted_at' => now()->subMinutes(2),
            'status' => TestAttempt::STATUS_COMPLETED,
        ]);

        AttemptResponse::query()->create([
            'attempt_id' => $attempt->attempt_id,
            'question_id' => $question->question_id,
            'sequence_no' => 1,
            'text_response' => 'Public libraries provide free access to knowledge.',
            'score' => null,
            'feedback' => null,
            'submitted_at' => now()->subMinutes(2),
        ]);

        $historyResponse = $this->actingAs($this->user)->get(route('lich-su'));
        $historyResponse->assertOk();
        $historyResponse->assertSee('Đang chấm');
        $historyResponse->assertDontSee('0/100');
        $historyResponse->assertDontSee('0 điểm');
    }

    /**
     * TC05: Khi AI gặp lỗi, bài viết gốc được giữ nguyên, điểm không bị đặt thành 0, trạng thái hiển thị thất bại.
     */
    public function test_tc05_ai_failure_preserves_essay_and_marks_failed_status_without_zero_score(): void
    {
        $question = $this->createWritingQuestion($this->task2Section, 'Write an email requesting a refund.');

        $attempt = TestAttempt::query()->create([
            'user_id' => $this->user->user_id,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
            'started_at' => now()->subMinutes(8),
            'ended_at' => now()->subMinutes(4),
            'submitted_at' => now()->subMinutes(4),
            'status' => TestAttempt::STATUS_COMPLETED,
        ]);

        $originalEssay = 'Dear Manager, I would like to request a full refund for my order #1234.';

        AttemptResponse::query()->create([
            'attempt_id' => $attempt->attempt_id,
            'question_id' => $question->question_id,
            'sequence_no' => 1,
            'text_response' => $originalEssay,
            'score' => null,
            'feedback' => null,
            'submitted_at' => now()->subMinutes(4),
        ]);

        Http::fake(function () {
            throw new ConnectionException('Timeout connecting to Gemini');
        });

        $evalResponse = $this->actingAs($this->user)
            ->postJson(route('luyen-tap.viet.danh-gia', ['attempt' => $attempt->attempt_id]));

        $evalResponse->assertStatus(502);

        $responseRow = AttemptResponse::query()->where('attempt_id', $attempt->attempt_id)->firstOrFail();
        $this->assertSame($originalEssay, $responseRow->text_response);
        $this->assertNull($responseRow->score);
        $decoded = json_decode((string) $responseRow->feedback, true);
        $this->assertSame('writing-ai-error', $decoded['source'] ?? null);
        $this->assertDatabaseMissing('score_result', ['attempt_id' => $attempt->attempt_id]);

        $historyResponse = $this->actingAs($this->user)->get(route('lich-su'));
        $historyResponse->assertOk();
        $historyResponse->assertSee('Chấm điểm thất bại');
        $historyResponse->assertSee('Chờ chấm lại');
        $historyResponse->assertDontSee('0/100');
    }

    /**
     * Bảo toàn kết quả AI hợp lệ: khi bài đã chấm xong, gọi evaluate không gọi lại AI và không ghi đè điểm 0/NULL.
     */
    public function test_existing_valid_ai_evaluation_is_never_overwritten_with_zero_or_null(): void
    {
        $question = $this->createWritingQuestion($this->task2Section, 'Protect existing score prompt.');

        $attempt = TestAttempt::query()->create([
            'user_id' => $this->user->user_id,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
            'started_at' => now()->subMinutes(10),
            'ended_at' => now()->subMinutes(5),
            'submitted_at' => now()->subMinutes(5),
            'status' => TestAttempt::STATUS_COMPLETED,
        ]);

        $validFeedback = json_encode([
            'source' => 'writing-ai',
            'model' => 'gemini-2.5-flash',
            'score' => 88,
            'summary' => 'Existing valid AI summary.',
            'criteria' => [
                ['title' => 'Đáp ứng yêu cầu đề bài', 'score' => 22, 'feedback' => 'Tốt', 'suggestion' => 'Gợi ý 1'],
                ['title' => 'Độ rõ ràng và mạch lạc', 'score' => 22, 'feedback' => 'Tốt', 'suggestion' => 'Gợi ý 2'],
                ['title' => 'Ngữ pháp và chính tả', 'score' => 22, 'feedback' => 'Tốt', 'suggestion' => 'Gợi ý 3'],
                ['title' => 'Từ vựng và cách diễn đạt', 'score' => 22, 'feedback' => 'Tốt', 'suggestion' => 'Gợi ý 4'],
            ],
            'corrections' => [],
        ], JSON_UNESCAPED_UNICODE);

        AttemptResponse::query()->create([
            'attempt_id' => $attempt->attempt_id,
            'question_id' => $question->question_id,
            'sequence_no' => 1,
            'text_response' => 'Valid existing essay.',
            'score' => 88,
            'feedback' => $validFeedback,
            'submitted_at' => now()->subMinutes(5),
        ]);

        Http::fake(function () {
            throw new ConnectionException('Should not be called');
        });

        $this->actingAs($this->user)
            ->postJson(route('luyen-tap.viet.danh-gia', ['attempt' => $attempt->attempt_id]))
            ->assertOk()
            ->assertJsonPath('score', 88);

        Http::assertNothingSent();

        $this->assertDatabaseHas('attempt_response', [
            'attempt_id' => $attempt->attempt_id,
            'score' => 88.00,
            'feedback' => $validFeedback,
        ]);
        $this->assertDatabaseHas('score_result', [
            'attempt_id' => $attempt->attempt_id,
            'writing_score' => 88.00,
            'total_score' => 88.00,
        ]);
    }

    /**
     * TC06 & TC07: Ôn tập lại từ Lịch sử mở đúng question_id theo từng Task (1/2/3) và không ghi đè bài cũ.
     */
    public function test_tc06_tc07_retry_opens_exact_question_id_and_preserves_old_attempt(): void
    {
        // Create 2 questions in Task 1 and 2 questions in Task 2 so first-of-part is NOT the target
        $this->createWritingQuestion($this->task1Section, 'Task 1 First Distractor', 'Keywords: cat, sofa', '/images/q1.jpg');
        $targetTask1 = $this->createWritingQuestion($this->task1Section, 'Task 1 Target Question', 'Keywords: laptop, office', '/images/q2.jpg');

        $this->createWritingQuestion($this->task2Section, 'Task 2 First Distractor', 'Email 1');
        $targetTask2 = $this->createWritingQuestion($this->task2Section, 'Task 2 Target Question', 'Email 2: Urgent meeting');

        // Old graded attempt on targetTask2
        $oldAttempt = TestAttempt::query()->create([
            'user_id' => $this->user->user_id,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
            'started_at' => now()->subDay(),
            'ended_at' => now()->subDay()->addMinutes(5),
            'submitted_at' => now()->subDay()->addMinutes(5),
            'status' => TestAttempt::STATUS_COMPLETED,
        ]);

        $oldEssay = 'Old essay answer that must never be overwritten.';
        $oldFeedback = json_encode([
            'source' => 'writing-ai',
            'model' => 'gemini-2.5-flash',
            'score' => 85,
            'summary' => 'Old feedback summary.',
            'criteria' => [
                ['title' => 'Đáp ứng yêu cầu đề bài', 'score' => 22, 'feedback' => 'Tốt', 'suggestion' => 'Thêm chi tiết'],
                ['title' => 'Độ rõ ràng và mạch lạc', 'score' => 21, 'feedback' => 'Tốt', 'suggestion' => 'Thêm liên từ'],
                ['title' => 'Ngữ pháp và chính tả', 'score' => 21, 'feedback' => 'Tốt', 'suggestion' => 'Kiểm tra thì'],
                ['title' => 'Từ vựng và cách diễn đạt', 'score' => 21, 'feedback' => 'Tốt', 'suggestion' => 'Đa dạng hơn'],
            ],
            'corrections' => [],
        ], JSON_UNESCAPED_UNICODE);

        AttemptResponse::query()->create([
            'attempt_id' => $oldAttempt->attempt_id,
            'question_id' => $targetTask2->question_id,
            'sequence_no' => 1,
            'text_response' => $oldEssay,
            'score' => 85,
            'feedback' => $oldFeedback,
            'submitted_at' => now()->subDay()->addMinutes(5),
        ]);

        ScoreResult::query()->create([
            'attempt_id' => $oldAttempt->attempt_id,
            'writing_score' => 85,
            'total_score' => 85,
            'graded_at' => now()->subDay()->addMinutes(5),
        ]);

        // Retry Task 2 attempt
        $retryResponse = $this->actingAs($this->user)->get(route('lich-su.retry', ['attemptId' => $oldAttempt->attempt_id]));
        $retryResponse->assertRedirect();

        $newAttempt = TestAttempt::query()
            ->where('user_id', $this->user->user_id)
            ->where('attempt_id', '!=', $oldAttempt->attempt_id)
            ->latest('attempt_id')
            ->firstOrFail();

        $this->assertSame(TestAttempt::STATUS_IN_PROGRESS, $newAttempt->status);
        $this->assertDatabaseHas('attempt_response', [
            'attempt_id' => $newAttempt->attempt_id,
            'question_id' => $targetTask2->question_id,
        ]);

        $practicePage = $this->actingAs($this->user)->get(route('luyen-tap.viet.lam-bai', ['attempt' => $newAttempt->attempt_id]));
        $practicePage->assertOk();
        $practicePage->assertSee('Task 2 Target Question');
        $practicePage->assertSee('Email 2: Urgent meeting');
        $practicePage->assertDontSee('Task 2 First Distractor');

        // Submit new essay and grade it 92/100
        $newEssay = 'Brand new improved email response with full details.';
        $this->actingAs($this->user)
            ->post(route('luyen-tap.viet.nop-bai', ['attempt' => $newAttempt->attempt_id]), [
                'answer' => $newEssay,
            ])
            ->assertRedirect();

        $this->fakeGeminiResponse(23, 23, 23, 23, 'Bài viết mới đạt 92 điểm.');
        $this->actingAs($this->user)
            ->postJson(route('luyen-tap.viet.danh-gia', ['attempt' => $newAttempt->attempt_id]))
            ->assertOk()
            ->assertJsonPath('score', 92);

        // Verify old attempt is completely untouched
        $this->assertDatabaseHas('attempt_response', [
            'attempt_id' => $oldAttempt->attempt_id,
            'question_id' => $targetTask2->question_id,
            'text_response' => $oldEssay,
            'score' => 85.00,
            'feedback' => $oldFeedback,
        ]);
        $this->assertDatabaseHas('score_result', [
            'attempt_id' => $oldAttempt->attempt_id,
            'writing_score' => 85.00,
            'total_score' => 85.00,
        ]);

        // Verify new attempt is independent
        $this->assertDatabaseHas('attempt_response', [
            'attempt_id' => $newAttempt->attempt_id,
            'question_id' => $targetTask2->question_id,
            'text_response' => $newEssay,
            'score' => 92.00,
        ]);
        $this->assertDatabaseHas('score_result', [
            'attempt_id' => $newAttempt->attempt_id,
            'writing_score' => 92.00,
            'total_score' => 92.00,
        ]);

        // Also verify Task 1 retry opens exact Task 1 target question with keywords & image
        $task1Attempt = TestAttempt::query()->create([
            'user_id' => $this->user->user_id,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
            'started_at' => now()->subHours(2),
            'ended_at' => now()->subHours(2)->addMinute(),
            'submitted_at' => now()->subHours(2)->addMinute(),
            'status' => TestAttempt::STATUS_COMPLETED,
        ]);
        AttemptResponse::query()->create([
            'attempt_id' => $task1Attempt->attempt_id,
            'question_id' => $targetTask1->question_id,
            'sequence_no' => 1,
            'text_response' => 'A laptop is on the office desk.',
            'submitted_at' => now()->subHours(2)->addMinute(),
        ]);

        $retryT1 = $this->actingAs($this->user)->get(route('lich-su.retry', ['attemptId' => $task1Attempt->attempt_id]));
        $retryT1->assertRedirect();
        $t1Location = $retryT1->headers->get('Location');
        $t1Page = $this->actingAs($this->user)->get($t1Location);
        $t1Page->assertOk();
        $t1Page->assertSee('Task 1 Target Question');
        $t1Page->assertSee('laptop');
        $t1Page->assertSee('office');
        $t1Page->assertDontSee('Task 1 First Distractor');
    }

    /**
     * TC08: Kiểm tra hồi quy: Speaking, quyền truy cập user khác, và không làm hỏng thang điểm khác.
     */
    public function test_tc08_regression_speaking_and_authorization_remain_intact(): void
    {
        $spkQuestion = Question::query()->create([
            'section_id' => $this->spkSection->section_id,
            'question_type_id' => $this->audioType->question_type_id,
            'content' => 'Welcome to our annual conference.',
            'difficulty' => 'EASY',
            'status' => Question::STATUS_ACTIVE,
        ]);

        $spkAttempt = TestAttempt::query()->create([
            'user_id' => $this->user->user_id,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
            'started_at' => now()->subMinutes(20),
            'ended_at' => now()->subMinutes(18),
            'submitted_at' => now()->subMinutes(18),
            'status' => TestAttempt::STATUS_COMPLETED,
        ]);

        AttemptResponse::query()->create([
            'attempt_id' => $spkAttempt->attempt_id,
            'question_id' => $spkQuestion->question_id,
            'sequence_no' => 1,
            'text_response' => 'Welcome to our annual conference.',
            'score' => 150,
            'submitted_at' => now()->subMinutes(18),
        ]);

        ScoreResult::query()->create([
            'attempt_id' => $spkAttempt->attempt_id,
            'speaking_score' => 150,
            'total_score' => 150,
            'graded_at' => now()->subMinutes(18),
        ]);

        // Writing attempt owned by otherUser
        $wrtQuestion = $this->createWritingQuestion($this->task2Section, 'Other user email prompt.');
        $otherAttempt = TestAttempt::query()->create([
            'user_id' => $this->otherUser->user_id,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
            'started_at' => now()->subMinutes(10),
            'ended_at' => now()->subMinutes(9),
            'submitted_at' => now()->subMinutes(9),
            'status' => TestAttempt::STATUS_COMPLETED,
        ]);
        AttemptResponse::query()->create([
            'attempt_id' => $otherAttempt->attempt_id,
            'question_id' => $wrtQuestion->question_id,
            'sequence_no' => 1,
            'text_response' => 'Private writing response.',
            'score' => 88,
            'submitted_at' => now()->subMinutes(9),
        ]);

        $historyResponse = $this->actingAs($this->user)->get(route('lich-su'));
        $historyResponse->assertOk();
        $historyResponse->assertSee('150 đ');
        $historyResponse->assertDontSee('Private writing response.');

        // Forbidden checks for other user's Writing attempt
        $this->actingAs($this->user)->get(route('lich-su.show', ['attemptId' => $otherAttempt->attempt_id]))->assertStatus(403);
        $this->actingAs($this->user)->get(route('lich-su.retry', ['attemptId' => $otherAttempt->attempt_id]))->assertStatus(403);
        $this->actingAs($this->user)->get(route('luyen-tap.viet.ket-qua', ['attempt' => $otherAttempt->attempt_id]))->assertStatus(404);
    }

    /**
     * @return array<string, mixed>
     */
    private function extractEmbeddedPayload(string $html, int $attemptId): array
    {
        $pattern = sprintf(
            '/<script[^>]*data-writing-eval-payload="%d"[^>]*>(.*?)<\/script>/s',
            $attemptId
        );
        $this->assertSame(1, preg_match($pattern, $html, $matches));
        $decoded = json_decode($matches[1], true);
        $this->assertIsArray($decoded);

        return $decoded;
    }
}
