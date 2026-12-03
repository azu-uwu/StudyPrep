<?php

namespace Tests\Feature;

use App\Models\Question;
use App\Models\TestAttempt;
use App\Models\TestForm;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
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
     * Test nút Tiếp tục làm bài hiển thị khi có attempt IN_PROGRESS
     */
    public function test_intro_page_shows_continue_button_for_in_progress_attempt(): void
    {
        if (! Schema::hasTable('test_form') || ! Schema::hasTable('attempts')) {
            $this->markTestSkipped('Database tables not migrated in current environment.');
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
            'started_at' => now(),
            'status' => 'IN_PROGRESS',
        ]);

        $response = $this->actingAs(User::find($userId) ?? new User(['user_id' => $userId]))
            ->get(route('thi-thu.gioi-thieu-de', $testForm->test_form_id));

        $response->assertStatus(200);
        $response->assertSee('Tiếp tục làm bài');

        // Cleanup
        $attempt->delete();
    }

    /**
     * Test màn hình giới thiệu đề thi KHÔNG hiển thị banner "bài thi làm dở" nếu lượt thi gần nhất đã COMPLETED
     */
    public function test_intro_page_does_not_show_continue_button_when_latest_attempt_is_completed(): void
    {
        if (! Schema::hasTable('test_form') || ! Schema::hasTable('attempts')) {
            $this->markTestSkipped('Database tables not migrated in current environment.');
        }

        $testForm = TestForm::query()->first();
        if (! $testForm) {
            $this->markTestSkipped('No test form in DB.');
        }

        $userId = User::query()->value('user_id') ?? 1;

        // Attempt cũ từ nhiều ngày trước đang IN_PROGRESS
        $oldAttempt = TestAttempt::query()->create([
            'user_id' => $userId,
            'test_form_id' => $testForm->test_form_id,
            'session_type' => 'FULL_TEST',
            'started_at' => now()->subDays(6),
            'status' => 'IN_PROGRESS',
        ]);

        // Attempt mới hơn đã hoàn thành COMPLETED
        $completedAttempt = TestAttempt::query()->create([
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

        // Cleanup
        $oldAttempt->delete();
        $completedAttempt->delete();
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
}
