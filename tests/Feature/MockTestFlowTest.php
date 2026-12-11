<?php

namespace Tests\Feature;

use App\Models\ExamSection;
use App\Models\Question;
use App\Models\QuestionSet;
use App\Models\TestAttempt;
use App\Models\TestForm;
use App\Models\User;
use App\Services\TestFormService;
use Illuminate\Http\UploadedFile;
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

        $userId = User::query()->value('user_id') ?? 1;

        $attempt = TestAttempt::query()->create([
            'user_id' => $userId,
            'test_form_id' => null,
            'session_type' => 'FULL_TEST',
            'started_at' => now(),
            'status' => 'IN_PROGRESS',
        ]);

        $attemptId = $attempt->attempt_id;

        $response = $this->post(route('thi-thu.thoat-khong-luu', $attemptId));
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

        $userId = User::query()->value('user_id') ?? 1;

        $attempt = TestAttempt::query()->create([
            'user_id' => $userId,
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

        $response = $this->post(route('thi-thu.luu-va-thoat', $attemptId), [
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
            $this->post(route('thi-thu.nop-bai', $attempt->attempt_id), [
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
}
