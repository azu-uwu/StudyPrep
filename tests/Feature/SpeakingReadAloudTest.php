<?php

namespace Tests\Feature;

use Tests\TestCase;

class SpeakingReadAloudTest extends TestCase
{
    /**
     * Test màn hình danh sách Đọc Câu (Ảnh 1).
     */
    public function test_sentence_list_page_renders_correctly(): void
    {
        $response = $this->get('/luyen-tap/doc-cau');

        $response->assertStatus(200);
        $response->assertSee('Read Aloud');
        $response->assertSee('Đọc Câu');
        $response->assertSee('Đọc Đoạn');
        $response->assertSee('200 Basic Words');
        $response->assertSee('TOEIC Speaking');
        $response->assertSee('Độ khó');
        $response->assertSee('Tiến độ');
        $response->assertSee('Bookmark');
        $response->assertSee('Học trên Điện');
        $response->assertSee('AppStore');
        $response->assertSee('Google Play');
        $response->assertSee('If you have a good job, think smart.');
        $response->assertSee('ra-bookmark-btn');
    }

    /**
     * Test màn hình danh sách Đọc Đoạn (Ảnh 3).
     */
    public function test_passage_list_page_renders_correctly(): void
    {
        $response = $this->get('/luyen-tap/doc-doan');

        $response->assertStatus(200);
        $response->assertSee('Read Aloud');
        $response->assertSee('Đọc Câu');
        $response->assertSee('Đọc Đoạn');
        $response->assertSee('44 Bài học');
        $response->assertSee('Did you all pay off your debts?');
        $response->assertSee('Học trên Điện');
        $response->assertSee('AppStore');
        $response->assertSee('Google Play');
    }

    /**
     * Test màn hình chi tiết luyện nói Đọc Câu (Ảnh 2).
     */
    public function test_sentence_detail_practice_page_renders_correctly(): void
    {
        $response = $this->get('/luyen-tap/noi/phat-am?type=sentence&id=1');

        $response->assertStatus(200);
        $response->assertSee('Phát âm');
        $response->assertSee('Shadowing');
        $response->assertSee('Lưu');
        $response->assertSee('Báo cáo');
        $response->assertSee('Dịch');
        $response->assertDontSee('id="ipaToggleBtn"', false);
        $response->assertSee('Ghi âm của tôi');
        $response->assertSee('Bạn chưa có ghi âm nào');
        $response->assertSee('mainMicBtn');
    }

    /**
     * Test màn hình chi tiết luyện nói Đọc Đoạn (Ảnh 4).
     */
    public function test_passage_detail_practice_page_renders_correctly(): void
    {
        $response = $this->get('/luyen-tap/noi/phat-am?type=passage&id=1');

        $response->assertStatus(200);
        $response->assertSee('Phát âm');
        $response->assertSee('Shadowing');
        $response->assertSee('Lưu');
        $response->assertSee('Báo cáo');
        $response->assertSee('Did you all pay off your debts?');
        $response->assertSee('Think Wise Financial!');
        $response->assertSee('Ghi âm của tôi');
        $response->assertSee('mainMicBtn');
    }

    /**
     * Test màn hình kỹ năng Nói chia theo 5 Part TOEIC Speaking chuẩn ETS.
     */
    public function test_speaking_skill_page_links_to_all_five_parts(): void
    {
        $response = $this->get('/luyen-tap/noi');

        $response->assertStatus(200);
        $response->assertSee('Luyện theo Kỹ năng');
        $response->assertSee('Part 1: Read a Text Aloud');
        $response->assertSee('Câu 1–2');
        $response->assertSee('Part 2: Describe a Picture');
        $response->assertSee('Câu 3–4');
        $response->assertSee('Part 3: Respond to Questions');
        $response->assertSee('Câu 5–7');
        $response->assertSee('Part 4: Respond Using Information Provided');
        $response->assertSee('Câu 8–10');
        $response->assertSee('Part 5: Express an Opinion');
        $response->assertSee('Câu 11');

        $response->assertSee(route('luyen-tap.noi.phat-am', ['part' => 1]));
        $response->assertSee(route('luyen-tap.noi.phat-am', ['part' => 2]));
        $response->assertSee(route('luyen-tap.noi.phat-am', ['part' => 3]));
        $response->assertSee(route('luyen-tap.noi.phat-am', ['part' => 4]));
        $response->assertSee(route('luyen-tap.noi.phat-am', ['part' => 5]));
    }

    /**
     * Test màn hình luyện từng Part (Part 2, 3, 4, 5) hiển thị đúng thông tin.
     */
    public function test_all_speaking_parts_practice_pages_render_correctly(): void
    {
        // Part 2: Describe a Picture
        $resPart2 = $this->get('/luyen-tap/noi/phat-am?part=2');
        $resPart2->assertStatus(200);
        $resPart2->assertSee('Part 2: Describe a Picture');
        $resPart2->assertSee('Ghi âm của tôi');

        // Part 3: Respond to Questions
        $resPart3 = $this->get('/luyen-tap/noi/phat-am?part=3');
        $resPart3->assertStatus(200);
        $resPart3->assertSee('Part 3: Respond to Questions');
        $resPart3->assertSee('Ghi âm của tôi');

        // Part 4: Information Provided
        $resPart4 = $this->get('/luyen-tap/noi/phat-am?part=4');
        $resPart4->assertStatus(200);
        $resPart4->assertSee('Part 4: Respond to Questions Using Information Provided');
        $resPart4->assertSee('Ghi âm của tôi');

        // Part 5: Express an Opinion
        $resPart5 = $this->get('/luyen-tap/noi/phat-am?part=5');
        $resPart5->assertStatus(200);
        $resPart5->assertSee('Part 5: Express an Opinion');
        $resPart5->assertSee('Ghi âm của tôi');
    }

    /**
     * Test màn hình luyện tập Nói ở chế độ toàn màn hình khóa thoát (không navbar, không cài đặt, có xác nhận thoát).
     */
    public function test_speaking_practice_screen_hides_navbar_settings_and_locks_exit(): void
    {
        foreach ([1, 2, 3, 4, 5] as $part) {
            $response = $this->get('/luyen-tap/noi/phat-am?part='.$part);

            $response->assertStatus(200);
            $response->assertDontSee('id="sp-sidebar"', false);
            $response->assertDontSee('class="sp-header"', false);
            $response->assertDontSee('/cai-dat', false);
            $response->assertDontSee('<a href="'.url('/luyen-tap').'"', false);
            $response->assertSee('speakingExitModal', false);
            $response->assertSee('beforeunload', false);
            $response->assertSee('speakingFullscreenGate', false);
            $response->assertSee('speakingMouseBanner', false);
            $response->assertSee('visibilitychange', false);
            $response->assertSee('requestFullscreen', false);
        }
    }
}
