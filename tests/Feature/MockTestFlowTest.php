<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyMockTestCsrfToken;
use App\Models\ExamSection;
use App\Models\Question;
use App\Models\QuestionSet;
use App\Models\TestAttempt;
use App\Models\TestForm;
use App\Models\User;
use App\Services\TestFormService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MockTestFlowTest extends TestCase
{
    protected ?User $user = null;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'mysql',
            'database.connections.mysql.database' => 'studyprep',
        ]);
        DB::purge('mysql');
        $this->user = User::first();
    }

    /**
     * Tạo tạm 1 đề TOEIC Writing đạt chuẩn 100% (5 T1 có ảnh + 2 T2 + 1 T3) để test luồng kiểm định & xuất bản.
     *
     * @return array{test_form: TestForm, question_ids: list<int>, set_ids: list<int>}
     */
    private function createStandardWritingTest(bool $published = false): array
    {
        /** @var TestFormService $service */
        $service = app(TestFormService::class);
        $testForm = $service->create([
            'title' => 'Standard Writing Test '.uniqid(),
            'exam_type' => TestForm::EXAM_TYPE_WRITING,
        ]);

        $sections = ExamSection::query()
            ->whereIn('code', ['WRITING_T1', 'WRITING_T2', 'WRITING_T3'])
            ->pluck('section_id', 'code');
        $questionTypeId = (int) (DB::table('question_type')->value('question_type_id') ?? 1);

        $questionIds = [];
        $setIds = [];

        // 5 câu WRITING_T1 (có ảnh + từ khóa)
        for ($i = 1; $i <= 5; $i++) {
            $qSet = QuestionSet::query()->create([
                'title' => "Writing T1 Picture {$i} ".uniqid(),
                'media_type' => 'IMAGE',
                'media_url' => 'images/part1_q1.png',
                'stimulus_text' => "Keywords: office{$i}, laptop{$i}",
            ]);
            $setIds[] = (int) $qSet->question_set_id;

            $q = Question::query()->create([
                'section_id' => $sections['WRITING_T1'],
                'question_type_id' => $questionTypeId,
                'question_set_id' => $qSet->question_set_id,
                'content' => "Write ONE sentence describing picture {$i} using office{$i} and laptop{$i}.",
                'difficulty' => 'MEDIUM',
                'points' => 1.00,
                'status' => Question::STATUS_ACTIVE,
                'created_at' => now(),
            ]);
            $questionIds[] = (int) $q->question_id;
        }

        // 2 câu WRITING_T2
        for ($i = 1; $i <= 2; $i++) {
            $q = Question::query()->create([
                'section_id' => $sections['WRITING_T2'],
                'question_type_id' => $questionTypeId,
                'content' => "Direction: Reply to client email #{$i} regarding schedule confirmation and room booking.",
                'explanation' => "Dear Client, Thank you for email #{$i}. We confirm the room booking.",
                'difficulty' => 'MEDIUM',
                'points' => 1.00,
                'status' => Question::STATUS_ACTIVE,
                'created_at' => now(),
            ]);
            $questionIds[] = (int) $q->question_id;
        }

        // 1 câu WRITING_T3
        $q3 = Question::query()->create([
            'section_id' => $sections['WRITING_T3'],
            'question_type_id' => $questionTypeId,
            'content' => 'Do you agree or disagree that remote work increases employee productivity? Give specific reasons and examples.',
            'difficulty' => 'HARD',
            'points' => 1.00,
            'status' => Question::STATUS_ACTIVE,
            'created_at' => now(),
        ]);
        $questionIds[] = (int) $q3->question_id;

        $service->attachQuestions($testForm, $questionIds);

        if ($published && Schema::hasColumn('test_form', 'is_published')) {
            $testForm->update([
                'is_published' => true,
                'published_at' => now(),
            ]);
        }

        return [
            'test_form' => $testForm->fresh(['blueprint', 'questions']),
            'question_ids' => $questionIds,
            'set_ids' => $setIds,
        ];
    }

    /**
     * @param  array{test_form: TestForm, question_ids: list<int>, set_ids: list<int>}  $fixture
     */
    private function cleanupStandardWritingTest(array $fixture): void
    {
        $testId = $fixture['test_form']->test_form_id;
        $attemptIds = TestAttempt::query()->where('test_form_id', $testId)->pluck('attempt_id')->all();
        if (! empty($attemptIds)) {
            DB::table('attempt_response')->whereIn('attempt_id', $attemptIds)->delete();
            DB::table('score_result')->whereIn('attempt_id', $attemptIds)->delete();
            DB::table('attempts')->whereIn('attempt_id', $attemptIds)->delete();
        }
        DB::table('test_form_question')->where('test_form_id', $testId)->delete();
        TestForm::query()->where('test_form_id', $testId)->delete();
        if (! empty($fixture['question_ids'])) {
            Question::query()->whereIn('question_id', $fixture['question_ids'])->delete();
        }
        if (! empty($fixture['set_ids'])) {
            QuestionSet::query()->whereIn('question_set_id', $fixture['set_ids'])->delete();
        }
    }

    /**
     * Test nút Tiếp tục làm bài hiển thị khi có attempt IN_PROGRESS
     */
    public function test_intro_page_shows_continue_button_for_in_progress_attempt(): void
    {
        if (! Schema::hasTable('test_form') || ! Schema::hasTable('attempts')) {
            $this->markTestSkipped('Database tables not migrated in current environment.');
        }

        $fixture = $this->createStandardWritingTest(published: true);

        try {
            $testForm = $fixture['test_form'];
            $userId = User::query()->value('user_id') ?? 1;

            $attempt = TestAttempt::query()->create([
                'user_id' => $userId,
                'test_form_id' => $testForm->test_form_id,
                'session_type' => 'FULL_TEST',
                'started_at' => now(),
                'status' => 'IN_PROGRESS',
            ]);

            $response = $this->actingAs(User::find($userId) ?? new User(['user_id' => $userId]))
                ->get(route('thi-thu.gioi-thieu-de', $testForm->test_form_id));

            $response->assertStatus(200);
            $response->assertSee('Tiếp tục làm bài');
        } finally {
            $this->cleanupStandardWritingTest($fixture);
        }
    }

    /**
     * Test màn hình giới thiệu đề thi KHÔNG hiển thị banner "bài thi làm dở" nếu lượt thi gần nhất đã COMPLETED
     */
    public function test_intro_page_does_not_show_continue_button_when_latest_attempt_is_completed(): void
    {
        if (! Schema::hasTable('test_form') || ! Schema::hasTable('attempts')) {
            $this->markTestSkipped('Database tables not migrated in current environment.');
        }

        $fixture = $this->createStandardWritingTest(published: true);

        try {
            $testForm = $fixture['test_form'];
            $userId = User::query()->value('user_id') ?? 1;

            TestAttempt::query()->create([
                'user_id' => $userId,
                'test_form_id' => $testForm->test_form_id,
                'session_type' => 'FULL_TEST',
                'started_at' => now()->subDays(6),
                'status' => 'IN_PROGRESS',
            ]);

            TestAttempt::query()->create([
                'user_id' => $userId,
                'test_form_id' => $testForm->test_form_id,
                'session_type' => 'FULL_TEST',
                'started_at' => now()->subMinutes(30),
                'ended_at' => now()->subMinutes(10),
                'status' => 'COMPLETED',
            ]);

            $response = $this->actingAs(User::find($userId) ?? new User(['user_id' => $userId]))
                ->get(route('thi-thu.gioi-thieu-de', $testForm->test_form_id));

            $response->assertStatus(200);
            $response->assertDontSee('Tiếp tục làm bài');
            $response->assertDontSee('Bạn có bài thi đang làm dở');
        } finally {
            $this->cleanupStandardWritingTest($fixture);
        }
    }

    /**
     * Test thoát không lưu (discard attempt) xóa sạch bản ghi và không để lại rác CSDL
     */
    public function test_discard_attempt_removes_attempt_cleanly(): void
    {
        if (! Schema::hasTable('attempts')) {
            $this->markTestSkipped('Database tables not migrated.');
        }

        $user = User::query()->first();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $attempt = TestAttempt::query()->create([
            'user_id' => $user->user_id,
            'test_form_id' => null,
            'session_type' => 'FULL_TEST',
            'started_at' => now(),
            'status' => 'IN_PROGRESS',
        ]);

        $attemptId = $attempt->attempt_id;

        $response = $this->actingAs($user)->post(route('thi-thu.thoat-khong-luu', $attemptId));
        $response->assertRedirect(route('thi-thu'));

        $this->assertDatabaseMissing('attempts', [
            'attempt_id' => $attemptId,
        ]);
    }

    /**
     * Test lưu và thoát (save & exit) cập nhật đáp án vào attempt_response
     */
    public function test_save_and_exit_stores_answers_snapshot(): void
    {
        if (! Schema::hasTable('attempts') || ! Schema::hasTable('attempt_response')) {
            $this->markTestSkipped('Database tables not migrated.');
        }

        $user = User::query()->first();
        if (! $user) {
            $this->markTestSkipped('No user found.');
        }

        $attempt = TestAttempt::query()->create([
            'user_id' => $user->user_id,
            'test_form_id' => null,
            'session_type' => 'FULL_TEST',
            'started_at' => now(),
            'status' => 'IN_PROGRESS',
        ]);

        $attemptId = $attempt->attempt_id;

        $realQuestions = Question::query()->limit(2)->get();
        if ($realQuestions->count() < 2) {
            $this->markTestSkipped('Not enough questions in DB.');
        }

        $q1 = $realQuestions[0]->question_id;
        $q2 = $realQuestions[1]->question_id;

        $response = $this->actingAs($user)->post(route('thi-thu.luu-va-thoat', $attemptId), [
            'answers' => [
                $q1 => 'A',
                $q2 => 'B',
            ],
        ]);

        $response->assertRedirect(route('thi-thu'));

        $this->assertDatabaseHas('attempt_response', [
            'attempt_id' => $attemptId,
            'question_id' => $q1,
            'text_response' => 'A',
        ]);

        // Cleanup
        $attempt->responses()->delete();
        $attempt->delete();
    }

    /**
     * Test endpoint đánh giá phát âm bằng AI trả về JSON chuẩn
     */
    public function test_speaking_evaluation_returns_valid_json(): void
    {
        if (! Schema::hasTable('questions')) {
            $this->markTestSkipped('Questions table not migrated.');
        }

        $question = Question::query()->first();
        if (! $question) {
            $this->markTestSkipped('No questions in DB.');
        }

        $file = UploadedFile::fake()->create('test_audio.webm', 100, 'audio/webm');

        $response = $this->postJson(route('luyen-tap.noi.danh-gia'), [
            'question_id' => $question->question_id,
            'audio' => $file,
            'type' => 'sentence',
            'transcription' => 'If you have a good job think smart',
        ]);

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'success',
            'evaluation' => [
                'overall_score',
                'pronunciation_score',
                'fluency_score',
                'accuracy_score',
                'feedback',
                'tips',
            ],
        ]);
    }

    /**
     * Test chống chấm điểm ảo: khi không nói gì (im lặng / không có giọng nói) phải chấm đúng 0 điểm
     */
    public function test_speaking_evaluation_gives_zero_when_silent_or_no_speech(): void
    {
        if (! Schema::hasTable('questions')) {
            $this->markTestSkipped('Questions table not migrated.');
        }

        $question = Question::query()->first();
        if (! $question) {
            $this->markTestSkipped('No questions in DB.');
        }

        $file = UploadedFile::fake()->create('silent_audio.webm', 10, 'audio/webm');

        $response = $this->postJson(route('luyen-tap.noi.danh-gia'), [
            'question_id' => $question->question_id,
            'audio' => $file,
            'part' => 1,
            'type' => 'passage',
            'target_text' => 'Good morning everyone, please welcome our keynote speaker to the annual conference.',
            'transcription' => '',
            'duration_seconds' => 4.0,
            'speech_seconds' => 0.0,
            'peak_volume' => 0.002,
            'has_speech' => 0,
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('evaluation.overall_score', 0);
        $response->assertJsonPath('evaluation.pronunciation_score', 0);
        $response->assertJsonPath('evaluation.fluency_score', 0);
        $response->assertJsonPath('evaluation.accuracy_score', 0);
        $response->assertJsonPath('evaluation.transcription', '');
    }

    /**
     * Test chống chấm điểm ảo: nói rất ít / sai lệch cho bài đọc dài phải có điểm thấp thực tế, không bị ép sàn cao
     */
    public function test_speaking_evaluation_scores_proportionally_to_actual_speech(): void
    {
        if (! Schema::hasTable('questions')) {
            $this->markTestSkipped('Questions table not migrated.');
        }

        $question = Question::query()->first();
        if (! $question) {
            $this->markTestSkipped('No questions in DB.');
        }

        $targetText = 'Good morning everyone, please welcome our keynote speaker to the annual business conference today.';
        $file = UploadedFile::fake()->create('short_audio.webm', 50, 'audio/webm');

        // Trường hợp 1: Chỉ nói 1 từ không khớp -> điểm phải rất thấp (< 25/200)
        $poorResponse = $this->postJson(route('luyen-tap.noi.danh-gia'), [
            'question_id' => $question->question_id,
            'audio' => $file,
            'part' => 1,
            'type' => 'passage',
            'target_text' => $targetText,
            'transcription' => 'hello',
            'duration_seconds' => 3.0,
            'speech_seconds' => 0.8,
            'peak_volume' => 0.12,
            'has_speech' => 1,
        ]);

        $poorResponse->assertStatus(200);
        $this->assertLessThanOrEqual(25, (int) $poorResponse->json('evaluation.overall_score'));

        // Trường hợp 2: Đọc chuẩn đầy đủ đúng thứ tự -> điểm phải cao (>= 170/200)
        $goodResponse = $this->postJson(route('luyen-tap.noi.danh-gia'), [
            'question_id' => $question->question_id,
            'audio' => $file,
            'part' => 1,
            'type' => 'passage',
            'target_text' => $targetText,
            'transcription' => $targetText,
            'duration_seconds' => 7.0,
            'speech_seconds' => 6.5,
            'peak_volume' => 0.25,
            'has_speech' => 1,
        ]);

        $goodResponse->assertStatus(200);
        $this->assertGreaterThanOrEqual(170, (int) $goodResponse->json('evaluation.overall_score'));
    }

    /**
     * Test nộp bài thi trực tiếp (chưa bấm lưu trước đó) không bị lỗi QueryException created_at
     * và chuyển hướng chính xác đến trang kết quả bài thi với thời gian làm bài dạng HH:mm.
     */
    public function test_submit_exam_without_prior_responses_inserts_cleanly(): void
    {
        if (! Schema::hasTable('attempts') || ! Schema::hasTable('test_form') || ! Schema::hasTable('attempt_response')) {
            $this->markTestSkipped('Database tables not migrated.');
        }

        $testForm = TestForm::query()->first();
        if (! $testForm) {
            $this->markTestSkipped('No test form in DB.');
        }

        $userId = User::query()->value('user_id') ?? 1;

        $attempt = TestAttempt::query()->create([
            'user_id' => $userId,
            'test_form_id' => $testForm->test_form_id,
            'session_type' => 'FULL_TEST',
            'started_at' => now()->subMinutes(15),
            'status' => 'IN_PROGRESS',
        ]);

        $attemptId = $attempt->attempt_id;

        $response = $this->actingAs(User::find($userId) ?? new User(['user_id' => $userId]))
            ->post(route('thi-thu.nop-bai', $attemptId), [
                'answers' => [],
            ]);

        $response->assertRedirect(route('thi-thu.ket-qua', $attemptId));

        $attempt->refresh();
        $this->assertEquals('COMPLETED', $attempt->status);
        $this->assertNotNull($attempt->ended_at);

        // Kiểm tra trang kết quả hiển thị HTTP 200 và thời gian định dạng HH:mm
        $resResult = $this->get(route('thi-thu.ket-qua', $attemptId));
        $resResult->assertStatus(200);
        $resResult->assertSee('00:15');

        // Cleanup
        $attempt->responses()->delete();
        $attempt->scoreResult()->delete();
        $attempt->delete();
    }

    /**
     * Test kiểm định xuất bản đề thi:
     * - Đề chưa đạt chuẩn hoặc chưa được Admin duyệt phải bị ẩn khỏi /thi-thu và chặn vào làm bài.
     * - Admin không thể duyệt xuất bản đề còn thiếu câu hỏi.
     * - Đề đạt chuẩn 100% + 0 lỗi sau khi Admin duyệt xuất bản mới hiển thị cho người dùng.
     */
    public function test_only_standard_admin_approved_tests_are_public_on_mock_test(): void
    {
        if (! Schema::hasTable('test_form') || ! Schema::hasColumn('test_form', 'is_published')) {
            $this->markTestSkipped('test_form.is_published column not migrated.');
        }

        $admin = User::query()->where('role', 'ADMIN')->first() ?? User::query()->first();
        if (! $admin) {
            $this->markTestSkipped('No user found in DB.');
        }

        $fixture = $this->createStandardWritingTest(published: false);
        $incompleteTest = app(TestFormService::class)->create([
            'title' => 'Incomplete Test '.uniqid(),
            'exam_type' => TestForm::EXAM_TYPE_WRITING,
        ]);

        try {
            $standardTest = $fixture['test_form'];

            $this->actingAs($admin)
                ->withSession(['admin_authenticated' => true])
                ->post(route('admin.tests.save', $standardTest->test_form_id), ['action_type' => 'save'])
                ->assertRedirect(route('admin.tests.show', $standardTest->test_form_id))
                ->assertSessionHas('success', 'Đã lưu đề thi thành công.');

            $standardTest->refresh();
            $this->assertFalse((bool) $standardTest->is_published);

            // 1. Admin bấm duyệt đề rỗng -> bị chặn kèm thông báo lỗi
            $this->actingAs($admin)
                ->withSession(['admin_authenticated' => true])
                ->post(route('admin.tests.save', $incompleteTest->test_form_id), ['action_type' => 'approve'])
                ->assertRedirect(route('admin.tests.show', $incompleteTest->test_form_id))
                ->assertSessionHas('error');

            $incompleteTest->refresh();
            $this->assertFalse((bool) $incompleteTest->is_published);

            // 2. Đề đạt chuẩn 100% nhưng CHƯA được Admin duyệt -> vẫn bị ẩn khỏi /thi-thu và bị chặn intro
            $this->get(route('thi-thu'))
                ->assertStatus(200)
                ->assertDontSee($standardTest->title);

            $this->get(route('thi-thu.gioi-thieu-de', $standardTest->test_form_id))
                ->assertRedirect(route('thi-thu'));

            // 3. Admin bấm Duyệt & Xuất bản đề đạt chuẩn -> thành công và hiển thị lên /thi-thu
            $this->actingAs($admin)
                ->withSession(['admin_authenticated' => true])
                ->post(route('admin.tests.save', $standardTest->test_form_id), ['action_type' => 'approve'])
                ->assertRedirect(route('admin.tests.index'))
                ->assertSessionHas('success');

            $standardTest->refresh();
            $this->assertTrue((bool) $standardTest->is_published);

            $this->get(route('thi-thu'))
                ->assertStatus(200)
                ->assertSee($standardTest->title);

            $this->get(route('thi-thu.gioi-thieu-de', $standardTest->test_form_id))
                ->assertStatus(200)
                ->assertSee($standardTest->title);

            // 4. Admin gỡ xuất bản -> lập tức ẩn khỏi người dùng
            $this->actingAs($admin)
                ->withSession(['admin_authenticated' => true])
                ->post(route('admin.tests.save', $standardTest->test_form_id), ['action_type' => 'unpublish'])
                ->assertRedirect(route('admin.tests.show', $standardTest->test_form_id));

            $standardTest->refresh();
            $this->assertFalse((bool) $standardTest->is_published);

            $this->get(route('thi-thu'))
                ->assertStatus(200)
                ->assertDontSee(route('thi-thu.gioi-thieu-de', $standardTest->test_form_id));

            $this->get(route('thi-thu.gioi-thieu-de', $standardTest->test_form_id))
                ->assertRedirect(route('thi-thu'));
        } finally {
            TestForm::query()->where('test_form_id', $incompleteTest->test_form_id)->delete();
            $this->cleanupStandardWritingTest($fixture);
        }
    }

    /**
     * Test chấm điểm AI chuẩn ETS (0–200) cho bài Thi thử kỹ năng Viết:
     * - Câu bỏ trống bị chấm 0 điểm ngay lập tức (không cộng 1 điểm ảo).
     * - Câu có bài viết được chấm qua Gemini API với 4 tiêu chí + điểm ETS (0–3/0–4/0–5) và quy đổi thang 0–200.
     */
    public function test_mock_test_writing_grading_scores_ets_scale_without_fake_points(): void
    {
        if (! Schema::hasTable('test_form') || ! Schema::hasTable('attempts')) {
            $this->markTestSkipped('Database tables not migrated.');
        }

        $fixture = $this->createStandardWritingTest(published: true);
        $userId = User::query()->value('user_id') ?? 1;

        try {
            $testForm = $fixture['test_form'];
            $qT1 = $fixture['question_ids'][0]; // WRITING_T1 (max 3)
            $qT2 = $fixture['question_ids'][5]; // WRITING_T2 (max 4)
            $qT3 = $fixture['question_ids'][7]; // WRITING_T3 (max 5)

            $attempt = TestAttempt::query()->create([
                'user_id' => $userId,
                'test_form_id' => $testForm->test_form_id,
                'session_type' => 'PARTIAL',
                'started_at' => now()->subMinutes(10),
                'status' => 'IN_PROGRESS',
            ]);

            session([
                "attempt_{$attempt->attempt_id}_question_ids" => [$qT1, $qT2, $qT3],
                "attempt_{$attempt->attempt_id}_duration" => 60,
            ]);

            // Nộp bài: qT1 bỏ trống, qT2 có bài viết email, qT3 có bài luận
            $owner = User::query()->findOrFail($userId);
            $this->actingAs($owner)->post(route('thi-thu.nop-bai', $attempt->attempt_id), [
                'answers' => [
                    $qT1 => '',
                    $qT2 => 'Dear Client, Thank you for your message. I confirm that Conference Room B has been reserved for Tuesday at 10 AM.',
                    $qT3 => 'I strongly agree that remote work improves employee productivity because it saves commuting time and allows focused work.',
                ],
            ])->assertRedirect(route('thi-thu.ket-qua', $attempt->attempt_id));

            // Câu bỏ trống phải có score = 0 ngay lập tức; câu có bài viết chưa chấm phải có score = null (không phải 1.00 ảo!)
            $respT1 = DB::table('attempt_response')->where('attempt_id', $attempt->attempt_id)->where('question_id', $qT1)->first();
            $respT2 = DB::table('attempt_response')->where('attempt_id', $attempt->attempt_id)->where('question_id', $qT2)->first();
            $this->assertEquals(0.0, (float) $respT1->score);
            $this->assertNull($respT2->score);

            // Mock phản hồi Gemini JSON chuẩn cho 2 câu còn lại (T2 = 3/4, T3 = 4/5)
            config([
                'services.gemini.key' => 'fake-test-key',
                'services.gemini.model' => 'gemini-2.5-flash',
            ]);

            $buildFakeGemini = static fn (int $etsScore): array => [
                'candidates' => [[
                    'finishReason' => 'STOP',
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'ets_score' => $etsScore,
                                'summary' => 'Bài viết rõ ý, bám sát yêu cầu đề bài.',
                                'criteria' => [
                                    'task' => ['score' => 20, 'feedback' => 'Đáp ứng tốt yêu cầu.', 'suggestion' => 'Bổ sung chi tiết cụ thể hơn.'],
                                    'organization' => ['score' => 19, 'feedback' => 'Bố cục rõ ràng.', 'suggestion' => 'Thêm từ nối giữa các ý.'],
                                    'grammar' => ['score' => 21, 'feedback' => 'Ngữ pháp chính xác.', 'suggestion' => 'Dùng thêm câu phức.'],
                                    'vocabulary' => ['score' => 18, 'feedback' => 'Từ vựng phù hợp ngữ cảnh.', 'suggestion' => 'Đa dạng hóa động từ.'],
                                ],
                                'corrections' => [],
                            ], JSON_UNESCAPED_UNICODE),
                        ]],
                    ],
                ]],
            ];

            Http::fakeSequence('https://generativelanguage.googleapis.com/*')
                ->push($buildFakeGemini(3), 200)
                ->push($buildFakeGemini(4), 200);

            $gradeResp = $this->postJson(route('thi-thu.cham-viet', $attempt->attempt_id));
            $gradeResp->assertStatus(200);
            $gradeResp->assertJsonPath('success', true);
            $gradeResp->assertJsonPath('graded_count', 3);
            // Tổng ETS: (0 + 3 + 4) / (3 + 4 + 5) = 7/12 -> 116.67 -> làm tròn bội số 10 = 120/200
            $gradeResp->assertJsonPath('writing_score_200', 120);

            $scoreRow = DB::table('score_result')->where('attempt_id', $attempt->attempt_id)->first();
            $this->assertEquals(120.0, (float) $scoreRow->writing_score);

            // Trang kết quả hiển thị điểm 120/200 và nhận xét chi tiết
            $this->get(route('thi-thu.ket-qua', $attempt->attempt_id))
                ->assertStatus(200)
                ->assertSee('120/200')
                ->assertSee('ETS: 3/4')
                ->assertSee('ETS: 4/5')
                ->assertSee('Đáp ứng yêu cầu đề bài');
        } finally {
            $this->cleanupStandardWritingTest($fixture);
        }
    }

    /**
     * Test giao diện thi thử phía User nhận đầy đủ transcript từ question_set và phát qua ToeicAudioPlayer (2 giọng Nam/Nữ).
     */
    public function test_mock_test_exam_passes_transcript_to_clusters_and_uses_toeic_audio_player(): void
    {
        if (! Schema::hasTable('questions') || ! Schema::hasTable('question_set') || ! Schema::hasTable('attempts')) {
            $this->markTestSkipped('Database tables not migrated.');
        }

        $part3SectionId = ExamSection::query()->where('code', 'PART3')->value('section_id');
        if (! $part3SectionId) {
            $this->markTestSkipped('PART3 section not found.');
        }

        $userId = User::query()->value('user_id') ?? 1;
        $questionTypeId = (int) (DB::table('question_type')->value('question_type_id') ?? 1);
        $sampleTranscript = "W: Excuse me, is the quarterly sales report ready?\nM: Yes, I just uploaded the final spreadsheet to the shared drive.";

        $qSet = QuestionSet::query()->create([
            'title' => 'Part 3 Dual Voice Transcript Test '.uniqid(),
            'media_type' => 'AUDIO',
            'transcript' => $sampleTranscript,
        ]);

        $question = Question::query()->create([
            'section_id' => $part3SectionId,
            'question_type_id' => $questionTypeId,
            'question_set_id' => $qSet->question_set_id,
            'content' => 'What did the man just upload?',
            'difficulty' => 'MEDIUM',
            'points' => 1.00,
            'status' => Question::STATUS_ACTIVE,
            'created_at' => now(),
        ]);

        $attempt = TestAttempt::query()->create([
            'user_id' => $userId,
            'test_form_id' => null,
            'session_type' => 'PARTIAL',
            'started_at' => now(),
            'status' => 'IN_PROGRESS',
        ]);

        try {
            session([
                "attempt_{$attempt->attempt_id}_question_ids" => [$question->question_id],
                "attempt_{$attempt->attempt_id}_duration" => 15,
            ]);

            $response = $this->actingAs(User::find($userId) ?? new User(['user_id' => $userId]))
                ->get(route('thi-thu.giao-dien-thi', $attempt->attempt_id));

            $response->assertStatus(200);
            $response->assertSee('Excuse me, is the quarterly sales report ready?', false);
            $response->assertSee('ToeicAudioPlayer.playSpeech', false);
            $response->assertSee('ToeicAudioPlayer.playMp3', false);
            $response->assertDontSee('new SpeechSynthesisUtterance', false);
            $response->assertSee('buildClusterSpeechText', false);
            $response->assertSee('extractTranscriptParts', false);
        } finally {
            DB::table('attempt_response')->where('attempt_id', $attempt->attempt_id)->delete();
            $attempt->delete();
            $question->delete();
            $qSet->delete();
        }
    }

    /**
     * Test luồng Thi thử Speaking:
     * - Giao diện thi có đầy đủ handler ghi âm MediaRecorder + upload endpoint.
     * - Upload bản ghi âm thật lưu thành công vào attempt_response.media_url.
     * - Câu chưa ghi âm & bản ghi im lặng bị chấm 0 điểm ngay (không cộng 1 điểm ảo).
     * - Endpoint /cham-noi chấm AI theo thang ETS (Part 1: 0–3, Part 5: 0–5) và quy đổi 0–200.
     */
    public function test_mock_test_speaking_recording_upload_and_ets_ai_grading(): void
    {
        if (! Schema::hasTable('questions') || ! Schema::hasTable('attempts') || ! Schema::hasTable('attempt_response')) {
            $this->markTestSkipped('Database tables not migrated.');
        }

        $sections = ExamSection::query()
            ->whereIn('code', ['SPK_T1', 'SPK_T5'])
            ->pluck('section_id', 'code');
        if (! isset($sections['SPK_T1'], $sections['SPK_T5'])) {
            $this->markTestSkipped('SPK_T1 / SPK_T5 sections not found.');
        }

        $userId = User::query()->value('user_id') ?? 1;
        $questionTypeId = (int) (DB::table('question_type')->value('question_type_id') ?? 1);

        $q1 = Question::query()->create([
            'section_id' => $sections['SPK_T1'],
            'question_type_id' => $questionTypeId,
            'content' => 'Welcome aboard Flight 408 with nonstop service to Seattle.',
            'explanation' => 'Tiêu chí chấm: Phát âm rõ phụ âm cuối và nhấn trọng âm.',
            'difficulty' => 'MEDIUM',
            'points' => 1.00,
            'status' => Question::STATUS_ACTIVE,
            'created_at' => now(),
        ]);

        $q5 = Question::query()->create([
            'section_id' => $sections['SPK_T5'],
            'question_type_id' => $questionTypeId,
            'content' => 'Do you agree or disagree that remote work improves work-life balance?',
            'explanation' => 'Dàn ý mẫu: Nêu rõ quan điểm kèm 2 lý do và ví dụ cụ thể.',
            'difficulty' => 'HARD',
            'points' => 1.00,
            'status' => Question::STATUS_ACTIVE,
            'created_at' => now(),
        ]);

        $attempt = TestAttempt::query()->create([
            'user_id' => $userId,
            'test_form_id' => null,
            'session_type' => 'PARTIAL',
            'started_at' => now()->subMinutes(5),
            'status' => 'IN_PROGRESS',
        ]);

        try {
            $owner = User::query()->findOrFail($attempt->user_id);
            $this->actingAs($owner);

            session([
                "attempt_{$attempt->attempt_id}_question_ids" => [$q1->question_id, $q5->question_id],
                "attempt_{$attempt->attempt_id}_duration" => 20,
            ]);

            // 1. Giao diện thi thử Speaking hiển thị nút ghi âm có gắn MediaRecorder + route upload
            $this->get(route('thi-thu.giao-dien-thi', $attempt->attempt_id))
                ->assertStatus(200)
                ->assertSee('btnRecordStart', false)
                ->assertSee('uploadRecordedSpeakingBlob', false)
                ->assertSee('navigator.mediaDevices.getUserMedia', false);

            // 2. Upload tệp ghi âm thật cho câu SPK_T5
            $audioFile = UploadedFile::fake()->create('speaking_q5.webm', 80, 'audio/webm');
            $uploadResp = $this->postJson(route('thi-thu.ghi-am-noi', $attempt->attempt_id), [
                'question_id' => $q5->question_id,
                'audio' => $audioFile,
                'duration_seconds' => 25.4,
                'speech_seconds' => 21.0,
                'peak_volume' => 0.24,
                'has_speech' => 1,
                'transcription' => 'I strongly agree that remote work improves work-life balance because employees save commuting time.',
            ]);

            $uploadResp->assertStatus(200);
            $uploadResp->assertJsonPath('success', true);
            $uploadedUrl = (string) $uploadResp->json('audio_url');
            $this->assertNotEmpty($uploadedUrl);

            // 3. Nộp bài: q1 bỏ trống (chưa ghi âm), q5 đã có bản ghi âm thật
            $this->post(route('thi-thu.nop-bai', $attempt->attempt_id), [
                'answers' => [
                    $q5->question_id => $uploadedUrl,
                ],
                'speaking_meta' => [
                    $q5->question_id => json_encode([
                        'duration_seconds' => 25.4,
                        'speech_seconds' => 21.0,
                        'peak_volume' => 0.24,
                        'has_speech' => true,
                        'transcription' => 'I strongly agree that remote work improves work-life balance because employees save commuting time.',
                    ]),
                ],
            ])->assertRedirect(route('thi-thu.ket-qua', $attempt->attempt_id));

            // Đảm bảo câu q1 (chưa ghi âm) nhận 0 điểm ngay; câu q5 chưa chấm AI -> score = null (không phải 1.00 ảo!)
            $resp1 = DB::table('attempt_response')->where('attempt_id', $attempt->attempt_id)->where('question_id', $q1->question_id)->first();
            $resp5 = DB::table('attempt_response')->where('attempt_id', $attempt->attempt_id)->where('question_id', $q5->question_id)->first();
            $this->assertEquals(0.0, (float) $resp1->score);
            $this->assertNull($resp5->score);

            // 4. Khi model cấu hình trong .env bị 404 (vd gemini-2.0-flash đã ngừng hỗ trợ), tự fallback sang gemini-2.5-flash
            config([
                'services.gemini.key' => 'fake-test-key',
                'services.gemini.model' => 'gemini-2.0-flash',
            ]);

            // Trước khi chấm AI, trang kết quả phải hiển thị rõ "Chờ chấm AI" thay vì "0/200" hay "0/6 (0%)"
            $this->get(route('thi-thu.ket-qua', $attempt->attempt_id))
                ->assertStatus(200)
                ->assertSee('Chờ chấm AI');

            Http::fakeSequence('https://generativelanguage.googleapis.com/*')
                ->push(['error' => ['code' => 404, 'message' => 'Model not found']], 404)
                ->push([
                    'candidates' => [[
                        'finishReason' => 'STOP',
                        'content' => [
                            'parts' => [[
                                'text' => json_encode([
                                    'ets_score' => 4,
                                    'transcription' => 'I strongly agree that remote work improves work-life balance because employees save commuting time.',
                                    'summary' => 'Nêu quan điểm rõ ràng, phát âm dễ nghe và lý lẽ hợp lý.',
                                    'tips' => 'Bổ sung thêm ví dụ thực tế để đạt 5/5 điểm ETS.',
                                    'criteria' => [
                                        'pronunciation' => ['score' => 20, 'feedback' => 'Phát âm rõ ràng.', 'suggestion' => 'Nhấn mạnh hơn từ khóa chính.'],
                                        'fluency' => ['score' => 19, 'feedback' => 'Nói mạch lạc, ít ngập ngừng.', 'suggestion' => 'Giữ nhịp đều hơn ở cuối câu.'],
                                        'grammar_vocabulary' => ['score' => 20, 'feedback' => 'Ngữ pháp chính xác.', 'suggestion' => 'Dùng thêm từ nối nâng cao.'],
                                        'task_content' => ['score' => 21, 'feedback' => 'Trả lời đúng trọng tâm câu hỏi.', 'suggestion' => 'Thêm lý do thứ hai.'],
                                    ],
                                ], JSON_UNESCAPED_UNICODE),
                            ]],
                        ],
                    ]],
                ], 200);

            $gradeResp = $this->postJson(route('thi-thu.cham-noi', $attempt->attempt_id));
            $gradeResp->assertStatus(200);
            $gradeResp->assertJsonPath('success', true);
            $gradeResp->assertJsonPath('graded_count', 2);
            // Tổng điểm thô ETS: (0 + 4) / (3 + 5) = 4/8 = 50% -> 100/200 điểm TOEIC Speaking
            $gradeResp->assertJsonPath('speaking_score_200', 100);

            $scoreRow = DB::table('score_result')->where('attempt_id', $attempt->attempt_id)->first();
            $this->assertEquals(100.0, (float) $scoreRow->speaking_score);

            // Trang kết quả hiển thị điểm Speaking 100/200, điểm ETS 4/5 và 4 tiêu chí
            $this->get(route('thi-thu.ket-qua', $attempt->attempt_id))
                ->assertStatus(200)
                ->assertSee('100/200')
                ->assertSee('ETS: 4/5')
                ->assertSee('Phát âm &amp; Ngữ điệu', false);
        } finally {
            DB::table('attempt_response')->where('attempt_id', $attempt->attempt_id)->delete();
            DB::table('score_result')->where('attempt_id', $attempt->attempt_id)->delete();
            $attempt->delete();
            $q1->delete();
            $q5->delete();
        }
    }

    /**
     * BUG-US07-03: Tạo đề ngẫu nhiên phải kiểm tra và trừ 1 users.energy; chặn khi energy <= 0.
     */
    public function test_create_dynamic_test_deducts_user_energy_and_blocks_when_zero(): void
    {
        if (! Schema::hasTable('users') || ! Schema::hasTable('questions') || ! $this->user) {
            $this->markTestSkipped('Required tables or user not available.');
        }

        $user = User::query()->findOrFail($this->user->user_id);
        $originalEnergy = (int) ($user->energy ?? 5);
        $createdAttemptIds = [];

        try {
            // 1. Khi energy = 0 phải bị chặn và không tạo attempt mới
            $user->update(['energy' => 0]);

            $blockedResp = $this->actingAs($user)->post(route('thi-thu.tao-de-moi'), [
                'name' => 'Đề L&R Energy 0',
                'type' => 'TOEIC Listening & Reading',
            ]);
            $blockedResp->assertRedirect(route('thi-thu'));
            $blockedResp->assertSessionHas('error');
            $this->assertSame(0, (int) $user->fresh()->energy);

            // 2. Khi energy = 5 phải trừ còn 4, tạo attempt test_form_id = null và thời lượng 120 phút
            $user->update(['energy' => 5]);
            $beforeMaxId = (int) (TestAttempt::query()->max('attempt_id') ?? 0);

            $okResp = $this->actingAs($user)->post(route('thi-thu.tao-de-moi'), [
                'name' => 'Đề L&R 01',
                'type' => 'TOEIC Listening & Reading',
            ]);

            $newAttempt = TestAttempt::query()
                ->where('user_id', $user->user_id)
                ->where('attempt_id', '>', $beforeMaxId)
                ->latest('attempt_id')
                ->first();

            $this->assertNotNull($newAttempt, 'Dynamic L&R attempt should be created.');
            $createdAttemptIds[] = $newAttempt->attempt_id;
            $okResp->assertRedirect(route('thi-thu.giao-dien-thi', $newAttempt->attempt_id));
            $this->assertNull($newAttempt->test_form_id);
            $this->assertSame(TestAttempt::SESSION_TYPE_FULL_TEST, $newAttempt->session_type);
            $this->assertSame(4, (int) $user->fresh()->energy);
            $this->assertSame(120, (int) session("attempt_{$newAttempt->attempt_id}_duration"));
        } finally {
            if (! empty($createdAttemptIds)) {
                DB::table('attempt_response')->whereIn('attempt_id', $createdAttemptIds)->delete();
                DB::table('score_result')->whereIn('attempt_id', $createdAttemptIds)->delete();
                DB::table('attempts')->whereIn('attempt_id', $createdAttemptIds)->delete();
            }
            $user->update(['energy' => $originalEnergy]);
        }
    }

    /**
     * BUG-US07-06 & BUG-US07-09: Hỗ trợ đầy đủ Mini Test, Placement Test và 4 đơn kỹ năng trên /thi-thu & POST /thi-thu/tao-de-moi.
     */
    public function test_create_dynamic_test_supports_single_skills_mini_test_and_placement_test(): void
    {
        if (! Schema::hasTable('questions') || ! $this->user) {
            $this->markTestSkipped('Required tables or user not available.');
        }

        $user = User::query()->findOrFail($this->user->user_id);
        $originalEnergy = (int) ($user->energy ?? 5);
        $createdAttemptIds = [];
        $tempQuestionIds = [];

        try {
            // Đảm bảo DB có ít nhất 1 câu ACTIVE cho mỗi kỹ năng (PART1, PART5, SPK_T1, WRITING_T1)
            // để test không bao giờ phụ thuộc vào dữ liệu sẵn có trên máy kiểm thử
            $sections = ExamSection::query()
                ->whereIn('code', ['PART1', 'PART5', 'SPK_T1', 'WRITING_T1'])
                ->pluck('section_id', 'code');
            $qTypeId = (int) (DB::table('question_type')->value('question_type_id') ?? 1);

            foreach (['PART1', 'PART5', 'SPK_T1', 'WRITING_T1'] as $code) {
                $secId = $sections[$code] ?? null;
                if (! $secId) {
                    continue;
                }
                $hasActive = Question::query()
                    ->where('status', Question::STATUS_ACTIVE)
                    ->where('section_id', $secId)
                    ->exists();
                if (! $hasActive) {
                    $q = Question::query()->create([
                        'section_id' => $secId,
                        'question_type_id' => $qTypeId,
                        'content' => "Auto seed active question for {$code} ".uniqid(),
                        'difficulty' => 'MEDIUM',
                        'points' => 1.00,
                        'status' => Question::STATUS_ACTIVE,
                        'created_at' => now(),
                    ]);
                    $tempQuestionIds[] = (int) $q->question_id;
                }
            }

            // Trang /thi-thu phải hiển thị đủ tùy chọn 4 kỹ năng đơn lẻ, Mini Test và Placement Test
            $indexResp = $this->actingAs($user)->get(route('thi-thu'));
            $indexResp->assertStatus(200);
            $indexResp->assertSee('value="TOEIC Listening & Reading"', false);
            $indexResp->assertSee('value="TOEIC Mini Test"', false);
            $indexResp->assertSee('value="Kiểm tra đầu vào"', false);
            $indexResp->assertSee('value="TOEIC Listening"', false);
            $indexResp->assertSee('value="TOEIC Reading"', false);
            $indexResp->assertSee('value="TOEIC Speaking"', false);
            $indexResp->assertSee('value="TOEIC Writing"', false);
            $indexResp->assertSee('value="TOEIC Speaking & Writing"', false);

            $user->update(['energy' => 10]);

            $cases = [
                ['type' => 'TOEIC Mini Test', 'session_type' => TestAttempt::SESSION_TYPE_MINI_TEST, 'duration' => 60],
                ['type' => 'Kiểm tra đầu vào', 'session_type' => TestAttempt::SESSION_TYPE_PLACEMENT_TEST, 'duration' => 45],
                ['type' => 'TOEIC Listening', 'session_type' => TestAttempt::SESSION_TYPE_PARTIAL, 'duration' => 45],
                ['type' => 'TOEIC Reading', 'session_type' => TestAttempt::SESSION_TYPE_PARTIAL, 'duration' => 75],
                ['type' => 'TOEIC Speaking', 'session_type' => TestAttempt::SESSION_TYPE_PARTIAL, 'duration' => 20],
                ['type' => 'TOEIC Writing', 'session_type' => TestAttempt::SESSION_TYPE_PARTIAL, 'duration' => 60],
            ];

            foreach ($cases as $case) {
                $beforeMaxId = (int) (TestAttempt::query()->max('attempt_id') ?? 0);
                $resp = $this->actingAs($user)->post(route('thi-thu.tao-de-moi'), [
                    'name' => 'Auto '.$case['type'],
                    'type' => $case['type'],
                ]);

                $attempt = TestAttempt::query()
                    ->where('user_id', $user->user_id)
                    ->where('attempt_id', '>', $beforeMaxId)
                    ->latest('attempt_id')
                    ->first();

                $this->assertNotNull($attempt, 'Expected attempt created for '.$case['type']);
                $createdAttemptIds[] = $attempt->attempt_id;
                $resp->assertRedirect(route('thi-thu.giao-dien-thi', $attempt->attempt_id));
                $this->assertSame($case['session_type'], $attempt->session_type);
                $this->assertSame($case['duration'], (int) session("attempt_{$attempt->attempt_id}_duration"));
            }

            // Đảm bảo lượt tự sinh cũ trước đó chuyển sang ABANDONED chứ KHÔNG phải COMPLETED
            $previousAttempt = TestAttempt::query()->find($createdAttemptIds[0]);
            $this->assertSame(TestAttempt::STATUS_ABANDONED, $previousAttempt?->status);
        } finally {
            if (! empty($createdAttemptIds)) {
                DB::table('attempt_response')->whereIn('attempt_id', $createdAttemptIds)->delete();
                DB::table('score_result')->whereIn('attempt_id', $createdAttemptIds)->delete();
                DB::table('attempts')->whereIn('attempt_id', $createdAttemptIds)->delete();
            }
            if (! empty($tempQuestionIds)) {
                DB::table('questions')->whereIn('question_id', $tempQuestionIds)->delete();
            }
            $user->update(['energy' => $originalEnergy]);
        }
    }

    /**
     * BUG-US07-04: Bắt đầu lượt thi mới trên cùng đề phải đánh dấu lượt IN_PROGRESS cũ là ABANDONED (không ghi nhầm COMPLETED).
     */
    public function test_starting_new_attempt_marks_previous_in_progress_as_abandoned_not_completed(): void
    {
        if (! Schema::hasTable('test_form') || ! Schema::hasTable('attempts') || ! $this->user) {
            $this->markTestSkipped('Required tables or user not available.');
        }

        $user = User::query()->findOrFail($this->user->user_id);
        $originalEnergy = (int) ($user->energy ?? 5);
        $fixture = $this->createStandardWritingTest(published: true);

        try {
            $user->update(['energy' => 5]);
            $testForm = $fixture['test_form'];

            $oldAttempt = TestAttempt::query()->create([
                'user_id' => $user->user_id,
                'test_form_id' => $testForm->test_form_id,
                'session_type' => TestAttempt::SESSION_TYPE_FULL_TEST,
                'started_at' => now()->subMinutes(10),
                'status' => TestAttempt::STATUS_IN_PROGRESS,
            ]);

            $startResp = $this->actingAs($user)->post(route('thi-thu.bat-dau', $testForm->test_form_id), [
                'exam_mode' => 'fulltest',
            ]);
            $startResp->assertRedirect();

            $oldAttempt->refresh();
            $this->assertSame(TestAttempt::STATUS_ABANDONED, $oldAttempt->status);
            $this->assertNull($oldAttempt->submitted_at);
            $this->assertNotNull($oldAttempt->ended_at);
        } finally {
            $this->cleanupStandardWritingTest($fixture);
            $user->update(['energy' => $originalEnergy]);
        }
    }

    /**
     * BUG-US07-10 & Directions Audio: Màn hình thi hỗ trợ lưu nháp localStorage, nộp bài JSON an toàn khi mất mạng và phát audio Directions chuẩn ETS.
     */
    public function test_exam_view_has_offline_protection_directions_audio_and_json_submit(): void
    {
        if (! Schema::hasTable('attempts') || ! Schema::hasTable('questions') || ! $this->user) {
            $this->markTestSkipped('Required tables or user not available.');
        }

        $part1Section = ExamSection::query()->where('code', 'PART1')->first();
        $part1Question = Question::query()
            ->where('status', Question::STATUS_ACTIVE)
            ->whereHas('section', fn ($q) => $q->where('code', 'PART1'))
            ->first();

        if (! $part1Section || ! $part1Question) {
            $this->markTestSkipped('No active PART1 question available.');
        }

        $originalDirectionsAudio = $part1Section->directions_audio_url;
        $attempt = TestAttempt::query()->create([
            'user_id' => $this->user->user_id,
            'test_form_id' => null,
            'session_type' => TestAttempt::SESSION_TYPE_PARTIAL,
            'started_at' => now(),
            'status' => TestAttempt::STATUS_IN_PROGRESS,
        ]);

        try {
            $part1Section->update(['directions_audio_url' => 'audio/directions_part1_test.mp3']);

            $examResp = $this->actingAs($this->user)
                ->withSession([
                    "attempt_{$attempt->attempt_id}_question_ids" => [$part1Question->question_id],
                    "attempt_{$attempt->attempt_id}_duration" => 10,
                ])
                ->get(route('thi-thu.giao-dien-thi', $attempt->attempt_id));

            $examResp->assertStatus(200);
            $examResp->assertSee('networkStatusBanner');
            $examResp->assertSee('studyprep_exam_draft_');
            $examResp->assertSee('dirAudioBar');
            $examResp->assertSee('btnDirAudioPlay');
            $examResp->assertSee('directions_part1_test.mp3');

            // Nộp bài qua AJAX/JSON (luồng offline-safe fetch) phải trả về JSON chứa redirect tới trang kết quả
            $submitResp = $this->actingAs($this->user)
                ->withSession([
                    "attempt_{$attempt->attempt_id}_question_ids" => [$part1Question->question_id],
                ])
                ->postJson(route('thi-thu.nop-bai', $attempt->attempt_id), [
                    'answers' => [$part1Question->question_id => 'A'],
                ]);

            $submitResp->assertStatus(200);
            $submitResp->assertJson([
                'success' => true,
                'redirect' => route('thi-thu.ket-qua', $attempt->attempt_id),
            ]);
        } finally {
            $part1Section->update(['directions_audio_url' => $originalDirectionsAudio]);
            DB::table('attempt_response')->where('attempt_id', $attempt->attempt_id)->delete();
            DB::table('score_result')->where('attempt_id', $attempt->attempt_id)->delete();
            $attempt->delete();
        }
    }

    /**
     * Trang Kết quả (/thi-thu/ket-qua/{attemptId}) hiển thị bộ lọc theo trạng thái (Tất cả / Đúng / Sai / Chưa trả lời) và theo Part.
     */
    public function test_result_page_renders_question_review_filter_by_status_and_part(): void
    {
        if (! Schema::hasTable('attempts') || ! Schema::hasTable('questions') || ! $this->user) {
            $this->markTestSkipped('Required tables or user not available.');
        }

        $qPart1 = Question::query()
            ->where('status', Question::STATUS_ACTIVE)
            ->whereHas('section', fn ($q) => $q->where('code', 'PART1'))
            ->with('options')
            ->first();
        $qPart5 = Question::query()
            ->where('status', Question::STATUS_ACTIVE)
            ->whereHas('section', fn ($q) => $q->where('code', 'PART5'))
            ->with('options')
            ->first();

        if (! $qPart1 || ! $qPart5) {
            $this->markTestSkipped('Need active PART1 and PART5 questions.');
        }

        $correctP1 = strtoupper((string) ($qPart1->options->firstWhere('is_correct', true)?->label ?? 'A'));
        $correctP5 = strtoupper((string) ($qPart5->options->firstWhere('is_correct', true)?->label ?? 'A'));
        $wrongP5 = $correctP5 === 'A' ? 'B' : 'A';

        $qPart5Unanswered = Question::query()
            ->where('status', Question::STATUS_ACTIVE)
            ->where('question_id', '!=', $qPart5->question_id)
            ->whereHas('section', fn ($q) => $q->where('code', 'PART5'))
            ->first();

        $attempt = TestAttempt::query()->create([
            'user_id' => $this->user->user_id,
            'test_form_id' => null,
            'session_type' => TestAttempt::SESSION_TYPE_FULL_TEST,
            'started_at' => now()->subMinutes(15),
            'ended_at' => now(),
            'submitted_at' => now(),
            'status' => TestAttempt::STATUS_COMPLETED,
        ]);

        try {
            $rows = [
                [
                    'attempt_id' => $attempt->attempt_id,
                    'question_id' => $qPart1->question_id,
                    'sequence_no' => 1,
                    'text_response' => $correctP1,
                    'score' => 1.0,
                    'submitted_at' => now(),
                ],
                [
                    'attempt_id' => $attempt->attempt_id,
                    'question_id' => $qPart5->question_id,
                    'sequence_no' => 2,
                    'text_response' => $wrongP5,
                    'score' => 0.0,
                    'submitted_at' => now(),
                ],
            ];
            if ($qPart5Unanswered) {
                $rows[] = [
                    'attempt_id' => $attempt->attempt_id,
                    'question_id' => $qPart5Unanswered->question_id,
                    'sequence_no' => 3,
                    'text_response' => null,
                    'score' => 0.0,
                    'submitted_at' => now(),
                ];
            }
            DB::table('attempt_response')->insert($rows);

            $resp = $this->actingAs($this->user)->get(route('thi-thu.ket-qua', $attempt->attempt_id));
            $resp->assertStatus(200);
            $resp->assertSee('resultFilterBar');
            $resp->assertSee('resultPartFilter');
            $resp->assertSee('data-status-filter="all"', false);
            $resp->assertSee('data-status-filter="correct"', false);
            $resp->assertSee('data-status-filter="incorrect"', false);
            $resp->assertSee('data-status-filter="unanswered"', false);
            $resp->assertSee('Đúng (1)');
            $resp->assertSee('Sai (1)');
            $resp->assertSee('<option value="PART1">PART1</option>', false);
            $resp->assertSee('<option value="PART5">PART5</option>', false);
            if ($qPart5Unanswered) {
                $resp->assertSee('Chưa trả lời (1)');
            }
        } finally {
            DB::table('attempt_response')->where('attempt_id', $attempt->attempt_id)->delete();
            DB::table('score_result')->where('attempt_id', $attempt->attempt_id)->delete();
            $attempt->delete();
        }
    }

    /**
     * US07_23: Thoát không lưu xóa sạch attempts/attempt_response, flash thông báo "Đã hủy bài thi." và KHÔNG hoàn users.energy.
     */
    public function test_discard_attempt_flashes_cancel_message_and_does_not_refund_energy(): void
    {
        if (! Schema::hasTable('attempts') || ! $this->user) {
            $this->markTestSkipped('Required tables or user not available.');
        }

        $user = User::query()->findOrFail($this->user->user_id);
        $originalEnergy = (int) ($user->energy ?? 5);

        try {
            $user->update(['energy' => 4]);

            $attempt = TestAttempt::query()->create([
                'user_id' => $user->user_id,
                'test_form_id' => null,
                'session_type' => TestAttempt::SESSION_TYPE_FULL_TEST,
                'started_at' => now(),
                'status' => TestAttempt::STATUS_IN_PROGRESS,
            ]);

            $resp = $this->actingAs($user)->post(route('thi-thu.thoat-khong-luu', $attempt->attempt_id));
            $resp->assertRedirect(route('thi-thu'));
            $resp->assertSessionHas('success', 'Đã hủy bài thi.');

            $this->assertDatabaseMissing('attempts', ['attempt_id' => $attempt->attempt_id]);
            $this->assertSame(4, (int) $user->fresh()->energy);
        } finally {
            $user->update(['energy' => $originalEnergy]);
        }
    }

    /**
     * US07_29: Nộp bài Partial (< 100 câu, VD: Part 5 làm đúng 50%) quy đổi theo số câu thực tế và làm tròn bội số của 5 (50% -> 250 điểm).
     */
    public function test_partial_test_scales_score_by_actual_question_count_and_rounds_to_multiple_of_five(): void
    {
        if (! Schema::hasTable('attempts') || ! Schema::hasTable('questions') || ! $this->user) {
            $this->markTestSkipped('Required tables or user not available.');
        }

        $part5Questions = Question::query()
            ->where('status', Question::STATUS_ACTIVE)
            ->whereHas('section', fn ($q) => $q->where('code', 'PART5'))
            ->whereHas('options', fn ($q) => $q->where('is_correct', true))
            ->with('options')
            ->take(30)
            ->get();

        if ($part5Questions->count() < 2) {
            $this->markTestSkipped('Need at least 2 active PART5 questions.');
        }

        // Lấy số lượng câu chẵn (ưu tiên 30 câu) để kiểm thử chính xác tỷ lệ 50% -> 250 điểm
        $count = $part5Questions->count() - ($part5Questions->count() % 2);
        $selected = $part5Questions->take($count)->values();
        $half = (int) ($count / 2);

        $attempt = TestAttempt::query()->create([
            'user_id' => $this->user->user_id,
            'test_form_id' => null,
            'session_type' => TestAttempt::SESSION_TYPE_PARTIAL,
            'started_at' => now()->subMinutes(5),
            'status' => TestAttempt::STATUS_IN_PROGRESS,
        ]);

        try {
            $answers = [];
            foreach ($selected as $idx => $q) {
                $correctLabel = strtoupper((string) ($q->options->firstWhere('is_correct', true)?->label ?? 'A'));
                $wrongLabel = $correctLabel === 'A' ? 'B' : 'A';
                $answers[$q->question_id] = $idx < $half ? $correctLabel : $wrongLabel;
            }

            $resp = $this->actingAs($this->user)
                ->withSession([
                    "attempt_{$attempt->attempt_id}_question_ids" => $selected->pluck('question_id')->all(),
                    "attempt_{$attempt->attempt_id}_duration" => 20,
                ])
                ->post(route('thi-thu.nop-bai', $attempt->attempt_id), [
                    'answers' => $answers,
                ]);

            $resp->assertRedirect(route('thi-thu.ket-qua', $attempt->attempt_id));

            $scoreRow = DB::table('score_result')->where('attempt_id', $attempt->attempt_id)->first();
            $this->assertNotNull($scoreRow);
            $this->assertSame(250, (int) round((float) $scoreRow->reading_score));
            $this->assertSame(250, (int) round((float) $scoreRow->total_score));
            $this->assertSame(0, ((int) round((float) $scoreRow->reading_score)) % 5);
        } finally {
            DB::table('attempt_response')->where('attempt_id', $attempt->attempt_id)->delete();
            DB::table('score_result')->where('attempt_id', $attempt->attempt_id)->delete();
            $attempt->delete();
        }
    }

    /**
     * US07_60: Chống gian lận tạm dừng JS timer — server từ chối nộp bài khi quá hạn 120 phút (VD: 180 phút) và đánh dấu ABANDONED.
     */
    public function test_submit_rejects_expired_attempt_on_server_side_timeout(): void
    {
        if (! Schema::hasTable('attempts') || ! Schema::hasTable('questions') || ! $this->user) {
            $this->markTestSkipped('Required tables or user not available.');
        }

        $q = Question::query()->where('status', Question::STATUS_ACTIVE)->first();
        if (! $q) {
            $this->markTestSkipped('No active question available.');
        }

        $attempt = TestAttempt::query()->create([
            'user_id' => $this->user->user_id,
            'test_form_id' => null,
            'session_type' => TestAttempt::SESSION_TYPE_FULL_TEST,
            'started_at' => now()->subMinutes(180),
            'status' => TestAttempt::STATUS_IN_PROGRESS,
        ]);

        try {
            $jsonResp = $this->actingAs($this->user)
                ->withSession([
                    "attempt_{$attempt->attempt_id}_question_ids" => [$q->question_id],
                    "attempt_{$attempt->attempt_id}_duration" => 120,
                ])
                ->postJson(route('thi-thu.nop-bai', $attempt->attempt_id), [
                    'answers' => [$q->question_id => 'A'],
                ]);

            $jsonResp->assertStatus(422);
            $jsonResp->assertJsonPath('success', false);
            $jsonResp->assertJsonPath('code', 'EXAM_TIME_EXPIRED');

            $attempt->refresh();
            $this->assertSame(TestAttempt::STATUS_ABANDONED, $attempt->status);
            $this->assertNull($attempt->submitted_at);
            $this->assertDatabaseMissing('score_result', ['attempt_id' => $attempt->attempt_id]);
        } finally {
            DB::table('attempt_response')->where('attempt_id', $attempt->attempt_id)->delete();
            DB::table('score_result')->where('attempt_id', $attempt->attempt_id)->delete();
            $attempt->delete();
        }
    }

    /**
     * US07_65 & US07_64: Endpoint làm mới CSRF token hoạt động, phòng thi có xử lý 419/localStorage và fallback khi thiếu ảnh Part 1.
     */
    public function test_refresh_csrf_endpoint_and_exam_view_419_and_image_fallback(): void
    {
        if (! Schema::hasTable('attempts') || ! Schema::hasTable('questions') || ! $this->user) {
            $this->markTestSkipped('Required tables or user not available.');
        }

        $csrfResp = $this->actingAs($this->user)->getJson(route('thi-thu.refresh-csrf'));
        $csrfResp->assertStatus(200);
        $csrfResp->assertJsonStructure(['ok', 'csrf_token']);
        $csrfResp->assertJsonPath('ok', true);

        $q = Question::query()->where('status', Question::STATUS_ACTIVE)->first();
        if (! $q) {
            return;
        }

        $attempt = TestAttempt::query()->create([
            'user_id' => $this->user->user_id,
            'test_form_id' => null,
            'session_type' => TestAttempt::SESSION_TYPE_FULL_TEST,
            'started_at' => now(),
            'status' => TestAttempt::STATUS_IN_PROGRESS,
        ]);

        try {
            $examResp = $this->actingAs($this->user)
                ->withSession([
                    "attempt_{$attempt->attempt_id}_question_ids" => [$q->question_id],
                    "attempt_{$attempt->attempt_id}_duration" => 120,
                ])
                ->get(route('thi-thu.giao-dien-thi', $attempt->attempt_id));

            $examResp->assertStatus(200);
            $examResp->assertSee('refreshExamCsrfToken');
            $examResp->assertSee('res.status === 419', false);
            $examResp->assertSee('imageFallbackNotice');
        } finally {
            DB::table('attempt_response')->where('attempt_id', $attempt->attempt_id)->delete();
            DB::table('score_result')->where('attempt_id', $attempt->attempt_id)->delete();
            $attempt->delete();
        }
    }

    /**
     * US07_66 & US07_68: Xóa ghi chú kỹ thuật nội bộ trên /thi-thu và hỗ trợ Responsive Mobile 375x812.
     */
    public function test_thi_thu_removes_dev_note_and_has_mobile_responsive_styles(): void
    {
        if (! Schema::hasTable('test_form') || ! $this->user) {
            $this->markTestSkipped('Required tables or user not available.');
        }

        $resp = $this->actingAs($this->user)->get(route('thi-thu'));
        $resp->assertStatus(200);
        $resp->assertDontSee('cần được kết nối với backend');
        $resp->assertSee('overflow-x: hidden', false);
    }

    /**
     * US07_70: Chặn khách chưa đăng nhập (Guest) truy cập /thi-thu/gioi-thieu-de/{id} và POST /thi-thu/bat-dau/{id}.
     */
    public function test_guest_is_redirected_to_login_on_protected_mock_test_routes(): void
    {
        $this->get(route('thi-thu.gioi-thieu-de', 1))->assertRedirect(route('login'));
        $this->post(route('thi-thu.bat-dau', 1), ['exam_mode' => 'fulltest'])->assertRedirect(route('login'));
        $this->post(route('thi-thu.tao-de-moi'), ['name' => 'Guest Exam', 'type' => 'TOEIC Listening'])->assertRedirect(route('login'));
        $this->get(route('thi-thu.giao-dien-thi', 1))->assertRedirect(route('login'));
    }

    /**
     * US07_71 & US07_84: Chặn lỗ hổng IDOR (HTTP 403 Forbidden) khi học viên khác xem/nộp/hủy/chấm AI bài thi.
     */
    public function test_idor_is_blocked_with_403_across_exam_result_discard_and_ai_grading(): void
    {
        if (! Schema::hasTable('attempts') || ! Schema::hasTable('users')) {
            $this->markTestSkipped('Required tables not available.');
        }

        $users = User::query()->take(2)->get();
        if ($users->count() < 2) {
            $this->markTestSkipped('Need at least 2 users in DB to test IDOR.');
        }

        $userA = $users[0];
        $userB = $users[1];

        $attempt = TestAttempt::query()->create([
            'user_id' => $userA->user_id,
            'test_form_id' => null,
            'session_type' => TestAttempt::SESSION_TYPE_FULL_TEST,
            'started_at' => now(),
            'status' => TestAttempt::STATUS_IN_PROGRESS,
        ]);

        try {
            $this->actingAs($userB)->get(route('thi-thu.giao-dien-thi', $attempt->attempt_id))->assertStatus(403);
            $this->actingAs($userB)->get(route('thi-thu.ket-qua', $attempt->attempt_id))->assertStatus(403);
            $this->actingAs($userB)->post(route('thi-thu.nop-bai', $attempt->attempt_id), [])->assertStatus(403);
            $this->actingAs($userB)->post(route('thi-thu.luu-va-thoat', $attempt->attempt_id), [])->assertStatus(403);
            $this->actingAs($userB)->post(route('thi-thu.thoat-khong-luu', $attempt->attempt_id))->assertStatus(403);
            $this->actingAs($userB)->postJson(route('thi-thu.cham-viet', $attempt->attempt_id))->assertStatus(403);
            $this->actingAs($userB)->postJson(route('thi-thu.cham-noi', $attempt->attempt_id))->assertStatus(403);

            // Bài của User A vẫn còn nguyên trong DB
            $this->assertDatabaseHas('attempts', [
                'attempt_id' => $attempt->attempt_id,
                'status' => TestAttempt::STATUS_IN_PROGRESS,
            ]);
        } finally {
            DB::table('attempt_response')->where('attempt_id', $attempt->attempt_id)->delete();
            DB::table('score_result')->where('attempt_id', $attempt->attempt_id)->delete();
            $attempt->delete();
        }
    }

    /**
     * US07_72: Ẩn hoàn toàn is_correct và explanation trong payload JS khi đang làm bài thi.
     */
    public function test_exam_payload_hides_is_correct_and_explanation_while_taking_test(): void
    {
        if (! Schema::hasTable('attempts') || ! Schema::hasTable('questions') || ! $this->user) {
            $this->markTestSkipped('Required tables or user not available.');
        }

        $secretExplanation = 'SECRET_EXPLANATION_LEAK_CHECK_'.uniqid();
        $section = ExamSection::query()->where('code', 'PART5')->first();
        $qTypeId = (int) (DB::table('question_type')->value('question_type_id') ?? 1);
        if (! $section) {
            $this->markTestSkipped('PART5 section not found.');
        }

        $q = Question::query()->create([
            'section_id' => $section->section_id,
            'question_type_id' => $qTypeId,
            'content' => 'The manager _____ the report before noon.',
            'explanation' => $secretExplanation,
            'difficulty' => 'EASY',
            'points' => 1.0,
            'status' => Question::STATUS_ACTIVE,
            'created_at' => now(),
        ]);

        $attempt = TestAttempt::query()->create([
            'user_id' => $this->user->user_id,
            'test_form_id' => null,
            'session_type' => TestAttempt::SESSION_TYPE_PARTIAL,
            'started_at' => now(),
            'status' => TestAttempt::STATUS_IN_PROGRESS,
        ]);

        try {
            $resp = $this->actingAs($this->user)
                ->withSession([
                    "attempt_{$attempt->attempt_id}_question_ids" => [$q->question_id],
                    "attempt_{$attempt->attempt_id}_duration" => 15,
                ])
                ->get(route('thi-thu.giao-dien-thi', $attempt->attempt_id));

            $resp->assertStatus(200);
            $resp->assertDontSee($secretExplanation, false);
            $resp->assertDontSee('"is_correct"', false);
            $resp->assertDontSee('"explanation"', false);
        } finally {
            DB::table('attempt_response')->where('attempt_id', $attempt->attempt_id)->delete();
            $attempt->delete();
            $q->delete();
        }
    }

    /**
     * US07_74: Lưu trạng thái số lần vi phạm Anti-cheat vào session server để không reset về 0/3 khi F5.
     */
    public function test_anticheat_violation_count_persists_in_session_across_reload(): void
    {
        if (! Schema::hasTable('attempts') || ! Schema::hasTable('questions') || ! $this->user) {
            $this->markTestSkipped('Required tables or user not available.');
        }

        $q = Question::query()->where('status', Question::STATUS_ACTIVE)->first();
        if (! $q) {
            $this->markTestSkipped('No active question found.');
        }

        $attempt = TestAttempt::query()->create([
            'user_id' => $this->user->user_id,
            'test_form_id' => null,
            'session_type' => TestAttempt::SESSION_TYPE_FULL_TEST,
            'started_at' => now(),
            'status' => TestAttempt::STATUS_IN_PROGRESS,
        ]);

        try {
            $this->actingAs($this->user)
                ->postJson(route('thi-thu.vi-pham', $attempt->attempt_id), ['count' => 1])
                ->assertStatus(200)
                ->assertJsonPath('violation_count', 1);

            $this->actingAs($this->user)
                ->postJson(route('thi-thu.vi-pham', $attempt->attempt_id), ['count' => 2])
                ->assertStatus(200)
                ->assertJsonPath('violation_count', 2);

            // Mô phỏng F5 tải lại phòng thi — số lần vi phạm 2 vẫn được khôi phục từ session server
            $reloadResp = $this->actingAs($this->user)
                ->withSession([
                    "attempt_{$attempt->attempt_id}_question_ids" => [$q->question_id],
                    "attempt_{$attempt->attempt_id}_duration" => 120,
                    "attempt_{$attempt->attempt_id}_violations" => 2,
                ])
                ->get(route('thi-thu.giao-dien-thi', $attempt->attempt_id));

            $reloadResp->assertStatus(200);
            $reloadResp->assertSee('Number(2)', false);
        } finally {
            DB::table('attempt_response')->where('attempt_id', $attempt->attempt_id)->delete();
            $attempt->delete();
        }
    }

    /**
     * US07_81: Tạo đề ngẫu nhiên giữ trọn bộ các câu cùng question_set_id ở Part 3, 4, 6, 7 (không cắt lẻ cụm).
     */
    public function test_create_dynamic_test_preserves_full_question_set_clusters(): void
    {
        if (! Schema::hasTable('questions') || ! $this->user) {
            $this->markTestSkipped('Required tables or user not available.');
        }

        $user = User::query()->findOrFail($this->user->user_id);
        $originalEnergy = (int) ($user->energy ?? 5);
        $createdAttemptId = null;

        try {
            $user->update(['energy' => 5]);
            $beforeMaxId = (int) (TestAttempt::query()->max('attempt_id') ?? 0);

            $this->actingAs($user)->post(route('thi-thu.tao-de-moi'), [
                'name' => 'Cluster Integrity Test',
                'type' => 'TOEIC Listening & Reading',
            ])->assertRedirect();

            $attempt = TestAttempt::query()
                ->where('user_id', $user->user_id)
                ->where('attempt_id', '>', $beforeMaxId)
                ->latest('attempt_id')
                ->first();

            $this->assertNotNull($attempt);
            $createdAttemptId = $attempt->attempt_id;

            $pickedIds = (array) session("attempt_{$attempt->attempt_id}_question_ids", []);
            $this->assertNotEmpty($pickedIds);

            $pickedQuestions = Question::query()
                ->whereIn('question_id', $pickedIds)
                ->with('section')
                ->get();

            $pickedSetIds = $pickedQuestions
                ->filter(fn (Question $q): bool => in_array(strtoupper((string) ($q->section?->code ?? '')), ['PART3', 'PART4', 'PART6', 'PART7'], true) && $q->question_set_id !== null)
                ->pluck('question_set_id')
                ->unique()
                ->values();

            foreach ($pickedSetIds as $setId) {
                $expectedActiveIds = Question::query()
                    ->where('status', Question::STATUS_ACTIVE)
                    ->where('question_set_id', $setId)
                    ->pluck('question_id')
                    ->map(fn ($id): int => (int) $id)
                    ->sort()
                    ->values()
                    ->all();

                $actualPickedInSet = $pickedQuestions
                    ->where('question_set_id', $setId)
                    ->pluck('question_id')
                    ->map(fn ($id): int => (int) $id)
                    ->sort()
                    ->values()
                    ->all();

                $this->assertSame($expectedActiveIds, $actualPickedInSet, "Question set #{$setId} must not be split.");
            }
        } finally {
            if ($createdAttemptId) {
                DB::table('attempt_response')->where('attempt_id', $createdAttemptId)->delete();
                DB::table('score_result')->where('attempt_id', $createdAttemptId)->delete();
                DB::table('attempts')->where('attempt_id', $createdAttemptId)->delete();
            }
            $user->update(['energy' => $originalEnergy]);
        }
    }

    /**
     * US07_82: Chặn học viên truy cập chế độ xem trước /thi-thu/giao-dien-thi?test_id=1 và chặn nộp bài với attempt_id = 0.
     */
    public function test_student_cannot_open_preview_mode_or_submit_attempt_zero(): void
    {
        if (! Schema::hasTable('users')) {
            $this->markTestSkipped('Users table not available.');
        }

        $student = User::query()->where('role', '!=', 'admin')->first();
        if (! $student) {
            $this->markTestSkipped('No student user found.');
        }

        $this->actingAs($student)->get('/thi-thu/giao-dien-thi?test_id=1')->assertStatus(403);
        $this->actingAs($student)->post(route('thi-thu.nop-bai', 0), ['answers' => []])->assertStatus(403);
        $this->actingAs($student)->post(route('thi-thu.luu-va-thoat', 0), ['answers' => []])->assertStatus(403);
    }

    /**
     * US07_83: Các endpoint POST phòng thi bắt buộc kiểm tra CSRF token (VerifyMockTestCsrfToken), từ chối request thiếu CSRF bằng HTTP 419 kể cả khi có Sec-Fetch-Site: same-origin.
     */
    public function test_post_endpoints_have_csrf_protection_middleware_enabled(): void
    {
        $submitRoute = app('router')->getRoutes()->getByName('thi-thu.nop-bai');
        $saveExitRoute = app('router')->getRoutes()->getByName('thi-thu.luu-va-thoat');

        $this->assertNotNull($submitRoute);
        $this->assertNotNull($saveExitRoute);
        $this->assertContains('web', $submitRoute->gatherMiddleware());
        $this->assertContains('web', $saveExitRoute->gatherMiddleware());
        $this->assertContains('auth', $submitRoute->gatherMiddleware());
        $this->assertContains('auth', $saveExitRoute->gatherMiddleware());
        $this->assertContains(VerifyMockTestCsrfToken::class, $submitRoute->gatherMiddleware());
        $this->assertContains(VerifyMockTestCsrfToken::class, $saveExitRoute->gatherMiddleware());

        // Kiểm chứng trực tiếp middleware VerifyMockTestCsrfToken từ chối POST thiếu _token / X-CSRF-TOKEN (TokenMismatchException -> HTTP 419)
        // ngay cả khi trình duyệt gửi header Sec-Fetch-Site: same-origin (DevTools console)
        $middleware = new class(app(), app('encrypter')) extends VerifyMockTestCsrfToken
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        };

        $fakeRequest = Request::create('/thi-thu/nop-bai/1', 'POST', [], [], [], [
            'HTTP_SEC_FETCH_SITE' => 'same-origin',
        ]);
        $fakeRequest->setLaravelSession(app('session.store'));
        $fakeRequest->session()->put('_token', 'valid-server-session-token');

        $this->expectException(TokenMismatchException::class);
        $middleware->handle($fakeRequest, fn () => response('ok'));
    }

    /**
     * US07_20: Phòng thi thử Writing hiển thị đầy đủ ảnh + từ gợi ý (WRITING_T1), khung Email + yêu cầu trả lời (WRITING_T2),
     * đề bài luận (WRITING_T3), bộ đếm từ realtime (#writingInputArea/#writingWordCount/#writingCharCount)
     * và luôn sắp xếp đúng thứ tự ETS (T1 -> T2 -> T3) kể cả khi thứ tự sequence_no trong test_form_question bị đảo.
     */
    public function test_writing_exam_displays_picture_keywords_structured_email_and_sorts_ets_order(): void
    {
        if (! Schema::hasTable('test_form') || ! Schema::hasTable('attempts') || ! $this->user) {
            $this->markTestSkipped('Required tables or user not available.');
        }

        // Tạo fixture Writing độc lập đầy đủ 8 câu (5 T1 + 2 T2 + 1 T3), không phụ thuộc dữ liệu sẵn trong DB
        $fixture = $this->createStandardWritingTest(published: true);
        $writingTest = $fixture['test_form'];

        // Cố tình đảo sequence_no đặt WRITING_T2 lên trước WRITING_T1 để kiểm chứng nhánh fallback vẫn sort đúng ETS
        $t2Ids = Question::query()
            ->whereIn('question_id', $fixture['question_ids'])
            ->whereHas('section', fn ($q) => $q->where('code', 'WRITING_T2'))
            ->pluck('question_id')
            ->all();
        foreach ($t2Ids as $idx => $qid) {
            DB::table('test_form_question')
                ->where('test_form_id', $writingTest->test_form_id)
                ->where('question_id', $qid)
                ->update(['sequence_no' => $idx + 1]);
        }

        $attempt = TestAttempt::query()->create([
            'user_id' => $this->user->user_id,
            'test_form_id' => $writingTest->test_form_id,
            'session_type' => TestAttempt::SESSION_TYPE_FULL_TEST,
            'started_at' => now(),
            'status' => TestAttempt::STATUS_IN_PROGRESS,
        ]);

        try {
            // Không truyền session question_ids để kiểm chứng luôn nhánh fallback load trực tiếp từ test_form
            $response = $this->actingAs($this->user)
                ->get(route('thi-thu.giao-dien-thi', $attempt->attempt_id));

            $response->assertStatus(200);
            $response->assertSee('writingPromptContainer');
            $response->assertSee('parseWritingEmailData');
            $response->assertSee('renderWritingLeftPanel');
            $response->assertSee('TỪ GỢI Ý BẮT BUỘC (PROMPT WORDS)');
            $response->assertSee('EMAIL ĐỀ BÀI (WRITTEN REQUEST)');
            $response->assertSee('id="writingInputArea"', false);
            $response->assertSee('id="writingWordCount"', false);
            $response->assertSee('id="writingCharCount"', false);
            $response->assertSee('updateWordCount');

            $clusters = $response->viewData('clustersPayload');
            $this->assertCount(8, $clusters);

            $sectionCodes = array_values(array_map(fn ($c) => $c['section_code'], $clusters));
            $this->assertSame(
                ['WRITING_T1', 'WRITING_T1', 'WRITING_T1', 'WRITING_T1', 'WRITING_T1', 'WRITING_T2', 'WRITING_T2', 'WRITING_T3'],
                $sectionCodes,
                'Phòng thi Writing phải sắp xếp đúng thứ tự ETS: 5 câu WRITING_T1 -> 2 câu WRITING_T2 -> 1 câu WRITING_T3.'
            );

            foreach ($clusters as $c) {
                if ($c['section_code'] === 'WRITING_T1') {
                    $this->assertNotEmpty($c['media_url'] ?? '', 'Câu WRITING_T1 phải có ảnh minh họa.');
                    $this->assertNotEmpty($c['questions'][0]['content'] ?? '', 'Câu WRITING_T1 phải có từ gợi ý trong content.');
                }
                if ($c['section_code'] === 'WRITING_T2') {
                    $this->assertNotEmpty($c['questions'][0]['content'] ?? '', 'Câu WRITING_T2 phải có yêu cầu trả lời (Directions) trong content.');
                }
                if ($c['section_code'] === 'WRITING_T3') {
                    $this->assertNotEmpty($c['questions'][0]['content'] ?? '', 'Câu WRITING_T3 phải có đề bài luận trong content.');
                }
            }
        } finally {
            DB::table('attempt_response')->where('attempt_id', $attempt->attempt_id)->delete();
            $attempt->delete();
            $this->cleanupStandardWritingTest($fixture);
        }
    }

    /**
     * US07_11: Bắt đầu chế độ Thi theo kỹ năng (exam_mode = skill) trên đề TOEIC Speaking & Writing:
     * - Trang giới thiệu đề hiển thị đủ 2 tùy chọn Speaking (20 phút) và Writing (60 phút).
     * - Chọn Speaking tải đúng cụm SPK_T1..SPK_T5 (20 phút).
     * - Chọn Writing tải đúng cụm WRITING_T1..WRITING_T3 (60 phút).
     */
    public function test_skill_mode_on_speaking_and_writing_test_loads_speaking_20m_and_writing_60m(): void
    {
        if (! Schema::hasTable('test_form') || ! Schema::hasTable('attempts') || ! $this->user) {
            $this->markTestSkipped('Required tables or user not available.');
        }

        /** @var TestFormService $service */
        $service = app(TestFormService::class);
        $testForm = $service->create([
            'title' => 'Standard S&W Skill Mode Test '.uniqid(),
            'exam_type' => TestForm::EXAM_TYPE_SW,
        ]);

        $sectionCounts = [
            'SPK_T1' => 2,
            'SPK_T2' => 2,
            'SPK_T3' => 3,
            'SPK_T4' => 3,
            'SPK_T5' => 1,
            'WRITING_T1' => 5,
            'WRITING_T2' => 2,
            'WRITING_T3' => 1,
        ];
        $sections = ExamSection::query()
            ->whereIn('code', array_keys($sectionCounts))
            ->pluck('section_id', 'code');
        $qTypeId = (int) (DB::table('question_type')->value('question_type_id') ?? 1);

        $questionIds = [];
        $setIds = [];
        $createdAttemptIds = [];
        $user = User::query()->findOrFail($this->user->user_id);
        $originalEnergy = (int) ($user->energy ?? 5);

        try {
            foreach ($sectionCounts as $code => $cnt) {
                if (! isset($sections[$code])) {
                    $this->markTestSkipped("Missing exam_section {$code}.");
                }
                for ($i = 1; $i <= $cnt; $i++) {
                    $setId = null;
                    if (in_array($code, ['SPK_T2', 'WRITING_T1'], true)) {
                        $qSet = QuestionSet::query()->create([
                            'title' => "{$code} Picture {$i} ".uniqid(),
                            'media_type' => 'IMAGE',
                            'media_url' => 'images/part1_q1.png',
                            'stimulus_text' => $code === 'WRITING_T1' ? "keyword{$i}, phrase{$i}" : null,
                        ]);
                        $setId = (int) $qSet->question_set_id;
                        $setIds[] = $setId;
                    } elseif ($code === 'WRITING_T2') {
                        $qSet = QuestionSet::query()->create([
                            'title' => "Email {$i} ".uniqid(),
                            'media_type' => 'READING_PASSAGE',
                            'stimulus_text' => "From: Manager\nTo: Staff\nSubject: Meeting {$i}\nSent: May {$i}\n\nPlease reply with your availability.",
                        ]);
                        $setId = (int) $qSet->question_set_id;
                        $setIds[] = $setId;
                    }

                    $q = Question::query()->create([
                        'section_id' => $sections[$code],
                        'question_type_id' => $qTypeId,
                        'question_set_id' => $setId,
                        'content' => "Sample {$code} prompt #{$i}",
                        'difficulty' => 'MEDIUM',
                        'points' => 1.00,
                        'status' => Question::STATUS_ACTIVE,
                        'created_at' => now(),
                    ]);
                    $questionIds[] = (int) $q->question_id;
                }
            }

            $service->attachQuestions($testForm, $questionIds);
            $testForm->update(['is_published' => true, 'published_at' => now()]);
            $user->update(['energy' => 10]);

            // 1. Trang giới thiệu đề S&W phải hiển thị đúng radio Speaking (11 câu · 20 phút) và Writing (8 câu · 60 phút)
            $introResp = $this->actingAs($user)->get(route('thi-thu.gioi-thieu-de', $testForm->test_form_id));
            $introResp->assertStatus(200);
            $introResp->assertSee('value="speaking"', false);
            $introResp->assertSee('value="writing"', false);
            $introResp->assertSee('Speaking (Task 1 – Task 5)');
            $introResp->assertSee('11 câu · 20 phút');
            $introResp->assertSee('Writing (Task 1 – Task 3)');
            $introResp->assertSee('8 câu · 60 phút');

            // 2. Bắt đầu kỹ năng Speaking (20 phút)
            $beforeSpk = (int) (TestAttempt::query()->max('attempt_id') ?? 0);
            $spkStart = $this->actingAs($user)->post(route('thi-thu.bat-dau', $testForm->test_form_id), [
                'exam_mode' => 'skill',
                'selected_skill' => 'speaking',
            ]);
            $spkAttempt = TestAttempt::query()
                ->where('user_id', $user->user_id)
                ->where('test_form_id', $testForm->test_form_id)
                ->where('attempt_id', '>', $beforeSpk)
                ->latest('attempt_id')
                ->first();
            $this->assertNotNull($spkAttempt);
            $createdAttemptIds[] = $spkAttempt->attempt_id;
            $spkStart->assertRedirect(route('thi-thu.giao-dien-thi', $spkAttempt->attempt_id));
            $this->assertSame(20, (int) session("attempt_{$spkAttempt->attempt_id}_duration"));

            $spkExam = $this->actingAs($user)->get(route('thi-thu.giao-dien-thi', $spkAttempt->attempt_id));
            $spkExam->assertStatus(200);
            $spkClusters = $spkExam->viewData('clustersPayload');
            $this->assertCount(11, $spkClusters);
            foreach ($spkClusters as $c) {
                $this->assertStringStartsWith('SPK_', $c['section_code']);
            }

            // 3. Bắt đầu kỹ năng Writing (60 phút)
            $beforeWrt = (int) (TestAttempt::query()->max('attempt_id') ?? 0);
            $wrtStart = $this->actingAs($user)->post(route('thi-thu.bat-dau', $testForm->test_form_id), [
                'exam_mode' => 'skill',
                'selected_skill' => 'writing',
            ]);
            $wrtAttempt = TestAttempt::query()
                ->where('user_id', $user->user_id)
                ->where('test_form_id', $testForm->test_form_id)
                ->where('attempt_id', '>', $beforeWrt)
                ->latest('attempt_id')
                ->first();
            $this->assertNotNull($wrtAttempt);
            $createdAttemptIds[] = $wrtAttempt->attempt_id;
            $wrtStart->assertRedirect(route('thi-thu.giao-dien-thi', $wrtAttempt->attempt_id));
            $this->assertSame(60, (int) session("attempt_{$wrtAttempt->attempt_id}_duration"));

            $wrtExam = $this->actingAs($user)->get(route('thi-thu.giao-dien-thi', $wrtAttempt->attempt_id));
            $wrtExam->assertStatus(200);
            $wrtClusters = $wrtExam->viewData('clustersPayload');
            $this->assertCount(8, $wrtClusters);
            foreach ($wrtClusters as $c) {
                $this->assertStringStartsWith('WRITING_', $c['section_code']);
            }
        } finally {
            if (! empty($createdAttemptIds)) {
                DB::table('attempt_response')->whereIn('attempt_id', $createdAttemptIds)->delete();
                DB::table('score_result')->whereIn('attempt_id', $createdAttemptIds)->delete();
                DB::table('attempts')->whereIn('attempt_id', $createdAttemptIds)->delete();
            }
            DB::table('test_form_question')->where('test_form_id', $testForm->test_form_id)->delete();
            $testForm->delete();
            if (! empty($questionIds)) {
                DB::table('questions')->whereIn('question_id', $questionIds)->delete();
            }
            if (! empty($setIds)) {
                DB::table('question_set')->whereIn('question_set_id', $setIds)->delete();
            }
            $user->update(['energy' => $originalEnergy]);
        }
    }

    /**
     * Phòng thi thử tự động fallback về hướng dẫn chuẩn ETS nếu exam_section.directions_text trong DB
     * bị nhiễm chuỗi kỹ thuật [IMAGE_URL: storage/staging/...] hoặc ghi đè nhầm hướng dẫn kỹ năng khác.
     */
    public function test_exam_sanitizes_corrupted_or_mismatched_part_directions_from_database(): void
    {
        if (! Schema::hasTable('exam_section') || ! Schema::hasTable('attempts') || ! $this->user) {
            $this->markTestSkipped('Required tables or user not available.');
        }

        $part1Question = Question::query()
            ->where('status', Question::STATUS_ACTIVE)
            ->whereHas('section', fn ($q) => $q->where('code', 'PART1'))
            ->first();

        if (! $part1Question) {
            $this->markTestSkipped('Need active PART1 question.');
        }

        $attempt = TestAttempt::query()->create([
            'user_id' => $this->user->user_id,
            'test_form_id' => null,
            'session_type' => TestAttempt::SESSION_TYPE_PARTIAL,
            'started_at' => now(),
            'status' => TestAttempt::STATUS_IN_PROGRESS,
        ]);

        try {
            $response = $this->actingAs($this->user)
                ->withSession([
                    "attempt_{$attempt->attempt_id}_question_ids" => [$part1Question->question_id],
                    "attempt_{$attempt->attempt_id}_duration" => 10,
                ])
                ->get(route('thi-thu.giao-dien-thi', $attempt->attempt_id));

            $response->assertStatus(200);
            $partDirections = $response->viewData('partDirections');

            $this->assertStringNotContainsString('[IMAGE_URL:', $partDirections['PART1']['text']);
            $this->assertStringNotContainsString('storage/staging/', $partDirections['PART1']['text']);
            $this->assertStringNotContainsString('write ONE sentence', $partDirections['PART1']['text']);
            $this->assertStringContainsString('four short statements about a picture', $partDirections['PART1']['text']);

            $this->assertStringNotContainsString('write a response to an email', $partDirections['PART2']['text']);
            $this->assertStringContainsString('three possible responses', $partDirections['PART2']['text']);
        } finally {
            DB::table('attempt_response')->where('attempt_id', $attempt->attempt_id)->delete();
            $attempt->delete();
        }
    }
}
