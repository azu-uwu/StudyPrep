<?php

namespace Tests\Feature;

use App\Models\TestAttempt;
use App\Models\TestForm;
use App\Models\User;
use App\Services\TestFormService;
use Tests\TestCase;

class MockTestPart1Test extends TestCase
{
    protected ?User $user = null;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'mysql',
            'database.connections.mysql.database' => 'studyprep',
        ]);
        $this->user = User::first();
        if ($this->user) {
            $this->user->update(['energy' => 100]);
        }

        // Mock riêng cổng kiểm định publish trong bộ test giao diện Part 1 trên dữ liệu mẫu test #7
        $mock = \Mockery::mock(TestFormService::class)->makePartial();
        $mock->shouldReceive('isPublicForMockTest')
            ->with(\Mockery::on(fn ($tf): bool => $tf instanceof TestForm && (int) $tf->test_form_id === 7))
            ->andReturn(true);
        $this->app->instance(TestFormService::class, $mock);
    }

    public function test_exam_intro_page_renders_successfully(): void
    {
        if (! $this->user) {
            $this->markTestSkipped('No user found in MySQL database.');
        }

        $response = $this->actingAs($this->user)
            ->get(route('thi-thu.gioi-thieu-de', 7));

        $response->assertStatus(200);
        $response->assertSee('Part 1');
    }

    public function test_can_start_part1_practice_with_six_photograph_questions(): void
    {
        if (! $this->user) {
            $this->markTestSkipped('No user found in MySQL database.');
        }

        $response = $this->actingAs($this->user)
            ->post(route('thi-thu.bat-dau', 7), [
                'exam_mode' => 'selected_parts',
                'exam_parts' => ['PART1'],
            ]);

        $response->assertStatus(302);

        $attempt = TestAttempt::where('user_id', $this->user->user_id)
            ->where('test_form_id', 7)
            ->latest('attempt_id')
            ->first();

        $this->assertNotNull($attempt);
        $this->assertSame('IN_PROGRESS', $attempt->status);

        // Verify attempt has exactly 6 questions
        $qIds = session("attempt_{$attempt->attempt_id}_question_ids");
        $this->assertCount(6, $qIds ?? $attempt->responses);
    }

    public function test_part1_exam_interface_contains_photo_audio_and_circle_options(): void
    {
        if (! $this->user) {
            $this->markTestSkipped('No user found in MySQL database.');
        }

        $this->actingAs($this->user)
            ->post(route('thi-thu.bat-dau', 7), [
                'exam_mode' => 'selected_parts',
                'exam_parts' => ['PART1'],
            ]);

        $attempt = TestAttempt::where('user_id', $this->user->user_id)
            ->where('test_form_id', 7)
            ->latest('attempt_id')
            ->first();

        $response = $this->actingAs($this->user)
            ->get(route('thi-thu.giao-dien-thi', $attempt->attempt_id));

        $response->assertStatus(200);
        $response->assertSee('circle-only-mode');
        $response->assertSee('palettePopover');
        $response->assertSee('audioPlayerBar');
        $response->assertSee('part1_q1.png', false);
        $response->assertSee('part1_q2.jpg', false);

        // Chế độ toàn màn hình khóa thoát: không hiển thị navbar, header, cài đặt hay link thoát trực tiếp
        $response->assertDontSee('id="sp-sidebar"', false);
        $response->assertDontSee('class="sp-header"', false);
        $response->assertDontSee('/cai-dat', false);
        $response->assertDontSee('<a href="'.url('/thi-thu').'" class="topbar-logo"', false);
        $response->assertSee('exitConfirmModal', false);
        $response->assertSee('z-index: 10050;', false);
        $response->assertSee('exitExamDiscardImmediately', false);
        $response->assertSee('beforeunload', false);
        $response->assertSee('antiCheatFullscreenGate', false);
        $response->assertSee('antiCheatMouseBanner', false);
        $response->assertDontSee("showMouseLeaveWarning('⚠️", false);
        $response->assertSee('ToeicAudioPlayer.playSpeech', false);
        $response->assertSee('ToeicAudioPlayer.playMp3', false);
        $response->assertDontSee('new SpeechSynthesisUtterance', false);
        $response->assertSee('visibilitychange', false);
        $response->assertSee('requestFullscreen', false);

        // Kiểm tra đồng bộ font chữ, đồng hồ nguyên (không số thập phân), lưới tiến độ và tự chuyển câu Listening
        $response->assertSee('--sp-font-family', false);
        $response->assertSee('listeningAutoNextBar', false);
        $response->assertSee('startListeningAutoNext', false);
        $response->assertSee('palette-popover-summary', false);
        $this->assertMatchesRegularExpression('/id="topbarTimer">◷ \d{2}:\d{2}:\d{2}<\/span>/', $response->getContent());
        $this->assertDoesNotMatchRegularExpression('/id="topbarTimer">[^<]*\.\d+/', $response->getContent());
    }

    public function test_exam_timer_stays_integer_when_attempt_started_with_microseconds(): void
    {
        if (! $this->user) {
            $this->markTestSkipped('No user found in MySQL database.');
        }

        $this->actingAs($this->user)
            ->post(route('thi-thu.bat-dau', 7), [
                'exam_mode' => 'selected_parts',
                'exam_parts' => ['PART1'],
            ]);

        $attempt = TestAttempt::where('user_id', $this->user->user_id)
            ->where('test_form_id', 7)
            ->latest('attempt_id')
            ->first();

        $this->assertNotNull($attempt);

        $attempt->forceFill([
            'started_at' => now()->subSeconds(73)->subMicroseconds(470418),
        ])->save();

        $response = $this->actingAs($this->user)
            ->get(route('thi-thu.giao-dien-thi', $attempt->attempt_id));

        $response->assertStatus(200);
        $this->assertMatchesRegularExpression('/id="topbarTimer">◷ \d{2}:\d{2}:\d{2}<\/span>/', $response->getContent());
        $this->assertDoesNotMatchRegularExpression('/let remainingSeconds = Math\.max\(0, Math\.floor\(Number\(\d+\.\d+\)/', $response->getContent());

        $playerJs = file_get_contents(public_path('js/toeic-audio-player.js'));
        $this->assertIsString($playerJs);
        $this->assertStringContainsString('activeHtmlAudio.onerror = null;', $playerJs);
        $this->assertStringContainsString('activeSessionId', $playerJs);
    }
}
