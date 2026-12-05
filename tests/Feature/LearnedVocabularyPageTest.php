<?php

namespace Tests\Feature;

use App\Models\Topic;
use App\Models\User;
use App\Models\UserVocabulary;
use App\Models\Vocabulary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesStudyPrepSchema;
use Tests\TestCase;

class LearnedVocabularyPageTest extends TestCase
{
    use CreatesStudyPrepSchema;
    use RefreshDatabase;

    protected User $userA;

    protected User $userB;

    protected Topic $systemTopicOne;

    protected Topic $systemTopicTwo;

    protected Topic $personalTopicA;

    protected Topic $personalTopicB;

    protected Vocabulary $vocabLearnedMasteredSys1;

    protected Vocabulary $vocabLearnedReviewSys2;

    protected Vocabulary $vocabLearnedMasteredPersonalA;

    protected Vocabulary $vocabUnlearnedSys1;

    protected Vocabulary $vocabOtherUserOnly;

    protected Vocabulary $vocabOtherUserPersonal;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            $this->markTestSkipped('Bảo vệ an toàn: Test chỉ được phép chạy trên SQLite :memory: độc lập.');
        }

        $this->createStudyPrepSchema();

        $this->userA = User::create([
            'user_name' => 'student_a',
            'email' => 'student_a@studyprep.test',
            'password_hash' => bcrypt('Password123!'),
            'full_name' => 'Student A',
            'role' => 'student',
            'energy' => 5,
        ]);

        $this->userB = User::create([
            'user_name' => 'student_b',
            'email' => 'student_b@studyprep.test',
            'password_hash' => bcrypt('Password123!'),
            'full_name' => 'Student B',
            'role' => 'student',
            'energy' => 5,
        ]);

        $this->systemTopicOne = Topic::create([
            'name' => 'Office Operations',
            'description' => 'System topic 1',
            'user_id' => null,
        ]);

        $this->systemTopicTwo = Topic::create([
            'name' => 'Business Travel',
            'description' => 'System topic 2',
            'user_id' => null,
        ]);

        $this->personalTopicA = Topic::create([
            'name' => 'Personal Notes A',
            'description' => 'Personal topic A',
            'user_id' => $this->userA->user_id,
        ]);

        $this->personalTopicB = Topic::create([
            'name' => 'Personal Notes B',
            'description' => 'Personal topic B',
            'user_id' => $this->userB->user_id,
        ]);

        $this->vocabLearnedMasteredSys1 = Vocabulary::create([
            'topic_id' => $this->systemTopicOne->topic_id,
            'word' => 'deadline',
            'meaning_vi' => 'hạn chót',
            'part_of_speech' => 'Noun',
            'pronunciation' => '/ˈdedlaɪn/',
            'example_en' => 'We must meet the project deadline.',
            'example_vi' => 'Chúng ta phải kịp hạn chót dự án.',
        ]);

        $this->vocabLearnedReviewSys2 = Vocabulary::create([
            'topic_id' => $this->systemTopicTwo->topic_id,
            'word' => 'departure',
            'meaning_vi' => 'sự khởi hành',
            'part_of_speech' => 'Noun',
            'pronunciation' => '/dɪˈpɑːrtʃər/',
            'example_en' => 'The departure gate is number 4.',
            'example_vi' => 'Cổng khởi hành là cổng số 4.',
        ]);

        $this->vocabLearnedMasteredPersonalA = Vocabulary::create([
            'topic_id' => $this->personalTopicA->topic_id,
            'word' => 'collaborate',
            'meaning_vi' => 'hợp tác',
            'part_of_speech' => 'Verb',
            'pronunciation' => '/kəˈlæbəreɪt/',
            'example_en' => 'Both teams collaborate closely.',
            'example_vi' => 'Hai nhóm hợp tác chặt chẽ.',
        ]);

        $this->vocabUnlearnedSys1 = Vocabulary::create([
            'topic_id' => $this->systemTopicOne->topic_id,
            'word' => 'unlearnedword',
            'meaning_vi' => 'từ chưa học',
            'part_of_speech' => 'Noun',
            'pronunciation' => '/ʌnˈlɜːrnd/',
            'example_en' => 'This is an unlearnedword example.',
            'example_vi' => 'Ví dụ từ chưa học.',
        ]);

        $this->vocabOtherUserOnly = Vocabulary::create([
            'topic_id' => $this->systemTopicTwo->topic_id,
            'word' => 'itinerary',
            'meaning_vi' => 'lịch trình',
            'part_of_speech' => 'Noun',
            'pronunciation' => '/aɪˈtɪnəreri/',
            'example_en' => 'Check your travel itinerary carefully.',
            'example_vi' => 'Kiểm tra kỹ lịch trình chuyến đi.',
        ]);

        $this->vocabOtherUserPersonal = Vocabulary::create([
            'topic_id' => $this->personalTopicB->topic_id,
            'word' => 'confidentialb',
            'meaning_vi' => 'từ bí mật của B',
            'part_of_speech' => 'Adjective',
        ]);

        // Dữ liệu đã học của User A (từ 3 chủ đề khác nhau: 2 mastered, 1 review)
        UserVocabulary::create([
            'user_id' => $this->userA->user_id,
            'vocabulary_id' => $this->vocabLearnedMasteredSys1->vocabulary_id,
            'is_done' => 1,
            'learned_at' => now()->subDays(2),
        ]);

        UserVocabulary::create([
            'user_id' => $this->userA->user_id,
            'vocabulary_id' => $this->vocabLearnedReviewSys2->vocabulary_id,
            'is_done' => 0,
            'learned_at' => now()->subDay(),
        ]);

        UserVocabulary::create([
            'user_id' => $this->userA->user_id,
            'vocabulary_id' => $this->vocabLearnedMasteredPersonalA->vocabulary_id,
            'is_done' => 1,
            'learned_at' => now()->subHours(3),
        ]);

        // Dữ liệu đã học của User B (User A tuyệt đối không được nhìn thấy)
        UserVocabulary::create([
            'user_id' => $this->userB->user_id,
            'vocabulary_id' => $this->vocabOtherUserOnly->vocabulary_id,
            'is_done' => 1,
            'learned_at' => now(),
        ]);

        UserVocabulary::create([
            'user_id' => $this->userB->user_id,
            'vocabulary_id' => $this->vocabOtherUserPersonal->vocabulary_id,
            'is_done' => 1,
            'learned_at' => now(),
        ]);
    }

    public function test_guest_is_redirected_to_login_from_learned_routes(): void
    {
        $this->get('/tu-vung/da-hoc')->assertRedirect(route('login'));
        $this->get('/tu-vung/da-hoc/chon-tu')->assertRedirect(route('login'));
        $this->get('/tu-vung/da-hoc/flashcard')->assertRedirect(route('login'));
    }

    public function test_vocabulary_overview_links_xem_chi_tiet_to_learned_page(): void
    {
        $response = $this->actingAs($this->userA)->get(route('tu-vung'));

        $response->assertOk();
        $response->assertSee(route('tu-vung.learned'));
        $response->assertSee('XEM CHI TIẾT');
        $response->assertSee('3');
        $response->assertSee('ĐỘ THÀNH THẠO');
        $response->assertDontSee('KIỂM TRA');
        $response->assertSee('tv-review-banner');
        $response->assertSee('Ôn lại 1 từ vựng dễ quên');
        $response->assertSee(route('tu-vung.learned', ['tab' => 'review']));
    }

    public function test_vocabulary_overview_hides_forgotten_banner_when_no_forgotten_words(): void
    {
        $response = $this->actingAs($this->userB)->get(route('tu-vung'));

        $response->assertOk();
        $response->assertDontSee('tv-review-banner');
        $response->assertDontSee('từ vựng dễ quên');
    }

    public function test_learned_page_opens_review_tab_when_tab_query_is_review(): void
    {
        $response = $this->actingAs($this->userA)->get(route('tu-vung.learned', ['tab' => 'review']));

        $response->assertOk();
        $response->assertViewHas('initialTab', 'review');
        $response->assertSee('data-filter="review"', false);
        $response->assertSee('let currentFilter = "review"', false);
    }

    public function test_learned_page_displays_only_authenticated_users_learned_words_across_topics(): void
    {
        $response = $this->actingAs($this->userA)->get(route('tu-vung.learned'));

        $response->assertOk();
        $response->assertViewIs('pages.tu-vung-danh-sach');
        $response->assertViewHas('isLearnedMode', true);
        $response->assertViewHas('filterCounts', [
            'all' => 3,
            'mastered' => 2,
            'review' => 1,
            'skipped' => 0,
        ]);

        // Header & description
        $response->assertSee('Từ vựng đã học');
        $response->assertSee('Quản lý và ôn tập toàn bộ từ vựng bạn đã học.');
        $response->assertSee(route('tu-vung'));

        // Learned words from all 3 topics are shown with full metadata & topic tag (without status badge next to word)
        $response->assertSee('deadline');
        $response->assertSee('hạn chót');
        $response->assertSee('/ˈdedlaɪn/');
        $response->assertSee('Office Operations');

        $response->assertSee('departure');
        $response->assertSee('sự khởi hành');
        $response->assertSee('Business Travel');

        $response->assertSee('collaborate');
        $response->assertSee('hợp tác');
        $response->assertSee('Personal Notes A');

        $response->assertDontSee('tv-vocab-status-badge');

        // Review button replaces "HỌC TỪ MỚI" and navigates to word selection page first
        $response->assertSee('ÔN LẠI TỪ VỰNG');
        $response->assertSee(route('tu-vung.learned.chon-tu'));
        $response->assertDontSee('HỌC TỪ MỚI');

        // Unlearned words and User B's words MUST NOT appear
        $response->assertDontSee('unlearnedword');
        $response->assertDontSee('itinerary');
        $response->assertDontSee('confidentialb');
    }

    public function test_learned_page_progress_statistics_match_database(): void
    {
        $response = $this->actingAs($this->userA)->get(route('tu-vung.learned'));

        $response->assertOk();
        $response->assertViewHas('learnedStats', [
            'learned' => 3,
            'mastered' => 2,
            'forgotten' => 1,
            'mastery_score' => 3.3,
            'completed_pct' => 67,
            'accuracy_pct' => 67,
        ]);
        $response->assertSee('67%');
        $response->assertSee('3.3');
    }

    public function test_learned_flashcard_includes_only_learned_words_and_prioritizes_forgotten_words(): void
    {
        $response = $this->actingAs($this->userA)->get(route('tu-vung.learned.flashcard'));

        $response->assertOk();
        $response->assertViewIs('pages.tu-vung-flashcard');
        $response->assertViewHas('isLearnedMode', true);

        $vocabularies = $response->viewData('vocabularies');
        $this->assertCount(3, $vocabularies);

        // Từ ở trạng thái dễ quên (is_done = 0) phải đứng đầu danh sách ôn tập
        $this->assertSame($this->vocabLearnedReviewSys2->vocabulary_id, $vocabularies[0]['vocabulary_id']);
        $this->assertSame('review', $vocabularies[0]['status']);

        $returnedIds = array_column($vocabularies, 'vocabulary_id');
        $this->assertNotContains($this->vocabUnlearnedSys1->vocabulary_id, $returnedIds);
        $this->assertNotContains($this->vocabOtherUserOnly->vocabulary_id, $returnedIds);
        $this->assertNotContains($this->vocabOtherUserPersonal->vocabulary_id, $returnedIds);

        // Nút quay lại về trang chọn từ và về danh sách từ vựng đã học
        $response->assertSee(route('tu-vung.learned.chon-tu'));
        $response->assertSee(route('tu-vung.learned'));
    }

    public function test_learned_select_words_page_lists_only_learned_words_prioritizing_forgotten(): void
    {
        $response = $this->actingAs($this->userA)->get(route('tu-vung.learned.chon-tu'));

        $response->assertOk();
        $response->assertViewIs('pages.tu-vung-chon-tu');
        $response->assertViewHas('isLearnedMode', true);
        $response->assertSee('Chọn từ muốn ôn lại');
        $response->assertSee(route('tu-vung.learned'));
        $response->assertSee(route('tu-vung.learned.flashcard'));

        $vocabularies = $response->viewData('vocabularies');
        $this->assertCount(3, $vocabularies);
        $this->assertSame($this->vocabLearnedReviewSys2->vocabulary_id, $vocabularies[0]['vocabulary_id']);

        $response->assertDontSee('unlearnedword');
        $response->assertDontSee('itinerary');
        $response->assertDontSee('confidentialb');
    }

    public function test_learned_flashcard_respects_selected_words_and_ignores_unlearned_ids(): void
    {
        $selectedIds = implode(',', [
            $this->vocabLearnedMasteredSys1->vocabulary_id,
            $this->vocabUnlearnedSys1->vocabulary_id,
            $this->vocabOtherUserOnly->vocabulary_id,
        ]);

        $response = $this->actingAs($this->userA)->get(route('tu-vung.learned.flashcard', ['words' => $selectedIds]));

        $response->assertOk();
        $vocabularies = $response->viewData('vocabularies');
        $this->assertCount(1, $vocabularies);
        $this->assertSame($this->vocabLearnedMasteredSys1->vocabulary_id, $vocabularies[0]['vocabulary_id']);
    }

    public function test_learned_page_empty_state_for_user_without_learned_words(): void
    {
        $freshUser = User::create([
            'user_name' => 'fresh_student',
            'email' => 'fresh_student@studyprep.test',
            'password_hash' => bcrypt('Password123!'),
            'full_name' => 'Fresh Student',
            'role' => 'student',
            'energy' => 5,
        ]);

        $listResponse = $this->actingAs($freshUser)->get(route('tu-vung.learned'));
        $listResponse->assertOk();
        $listResponse->assertSee('Bạn chưa có từ vựng nào đã học.');
        $listResponse->assertViewHas('filterCounts', [
            'all' => 0,
            'mastered' => 0,
            'review' => 0,
            'skipped' => 0,
        ]);

        $fcResponse = $this->actingAs($freshUser)->get(route('tu-vung.learned.flashcard'));
        $fcResponse->assertOk();
        $fcResponse->assertSee('Chưa có từ vựng nào để ôn tập');
    }

    public function test_updating_vocabulary_status_returns_synced_learned_progress(): void
    {
        $response = $this->actingAs($this->userA)->patchJson(
            route('tu-vung.vocabularies.update-status', $this->vocabLearnedReviewSys2->vocabulary_id),
            ['status' => 'mastered']
        );

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'status' => 'mastered',
                'is_done' => 1,
                'learned_progress' => [
                    'learned' => 3,
                    'mastered' => 3,
                    'forgotten' => 0,
                    'mastery_score' => 5.0,
                    'completed_pct' => 100,
                    'accuracy_pct' => 100,
                ],
            ]);

        $this->assertDatabaseHas('user_vocabulary', [
            'user_id' => $this->userA->user_id,
            'vocabulary_id' => $this->vocabLearnedReviewSys2->vocabulary_id,
            'is_done' => 1,
        ]);
    }

    public function test_topic_detail_page_remains_unchanged_and_shows_unlearned_topic_words(): void
    {
        $response = $this->actingAs($this->userA)->get(route('tu-vung.show', $this->systemTopicOne->topic_id));

        $response->assertOk();
        $response->assertViewIs('pages.tu-vung-danh-sach');
        $response->assertViewHas('isLearnedMode', false);
        $response->assertSee('Danh sách từ vựng');
        $response->assertSee('HỌC TỪ MỚI');
        $response->assertSee('deadline');
        $response->assertSee('unlearnedword');
        $response->assertDontSee('ÔN LẠI TỪ VỰNG');
    }
}
