<?php

namespace Tests\Feature;

use App\Models\Topic;
use App\Models\User;
use App\Models\UserVocabulary;
use App\Models\Vocabulary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesStudyPrepSchema;
use Tests\TestCase;

class FlashcardWordSelectionFilterTest extends TestCase
{
    use CreatesStudyPrepSchema;
    use RefreshDatabase;

    protected User $userA;

    protected User $userB;

    protected Topic $systemTopic;

    protected Topic $personalTopicB;

    protected Vocabulary $vocabMastered;

    protected Vocabulary $vocabReview;

    protected Vocabulary $vocabUnlearned;

    protected Vocabulary $vocabOtherUserMastered;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            $this->markTestSkipped('Bảo vệ an toàn: Test chỉ được phép chạy trên SQLite :memory: độc lập.');
        }

        $this->createStudyPrepSchema();

        $this->userA = User::create([
            'user_name' => 'select_filter_a',
            'email' => 'select_filter_a@studyprep.test',
            'password_hash' => bcrypt('Password123!'),
            'full_name' => 'Student A',
            'role' => 'student',
            'energy' => 5,
        ]);

        $this->userB = User::create([
            'user_name' => 'select_filter_b',
            'email' => 'select_filter_b@studyprep.test',
            'password_hash' => bcrypt('Password123!'),
            'full_name' => 'Student B',
            'role' => 'student',
            'energy' => 5,
        ]);

        $this->systemTopic = Topic::create([
            'name' => 'Workplace Communication',
            'description' => 'System topic for selection filter tests',
            'user_id' => null,
        ]);

        $this->personalTopicB = Topic::create([
            'name' => 'Private Topic B',
            'description' => 'Owned by user B',
            'user_id' => $this->userB->user_id,
        ]);

        $this->vocabMastered = Vocabulary::create([
            'topic_id' => $this->systemTopic->topic_id,
            'word' => 'agenda',
            'meaning_vi' => 'chương trình nghị sự',
            'part_of_speech' => 'Noun',
            'pronunciation' => '/əˈdʒendə/',
        ]);

        $this->vocabReview = Vocabulary::create([
            'topic_id' => $this->systemTopic->topic_id,
            'word' => 'consensus',
            'meaning_vi' => 'sự đồng thuận',
            'part_of_speech' => 'Noun',
            'pronunciation' => '/kənˈsensəs/',
        ]);

        $this->vocabUnlearned = Vocabulary::create([
            'topic_id' => $this->systemTopic->topic_id,
            'word' => 'minutes',
            'meaning_vi' => 'biên bản cuộc họp',
            'part_of_speech' => 'Noun',
            'pronunciation' => '/ˈmɪnɪts/',
        ]);

        $this->vocabOtherUserMastered = Vocabulary::create([
            'topic_id' => $this->systemTopic->topic_id,
            'word' => 'delegate',
            'meaning_vi' => 'ủy quyền',
            'part_of_speech' => 'Verb',
            'pronunciation' => '/ˈdelɪɡeɪt/',
        ]);

        // Trạng thái của User A: 1 mastered, 1 review, 2 từ chưa có bản ghi (new)
        UserVocabulary::create([
            'user_id' => $this->userA->user_id,
            'vocabulary_id' => $this->vocabMastered->vocabulary_id,
            'is_done' => 1,
            'learned_at' => now()->subDay(),
        ]);

        UserVocabulary::create([
            'user_id' => $this->userA->user_id,
            'vocabulary_id' => $this->vocabReview->vocabulary_id,
            'is_done' => 0,
            'learned_at' => now()->subHours(5),
        ]);

        // Trạng thái của User B trên cùng chủ đề: không được ảnh hưởng tới User A
        UserVocabulary::create([
            'user_id' => $this->userB->user_id,
            'vocabulary_id' => $this->vocabOtherUserMastered->vocabulary_id,
            'is_done' => 1,
            'learned_at' => now(),
        ]);

        UserVocabulary::create([
            'user_id' => $this->userB->user_id,
            'vocabulary_id' => $this->vocabUnlearned->vocabulary_id,
            'is_done' => 0,
            'learned_at' => now(),
        ]);
    }

    public function test_topic_word_selection_displays_filter_tabs_with_accurate_user_counts_and_statuses(): void
    {
        $response = $this->actingAs($this->userA)
            ->get(route('tu-vung.chon-tu', ['topicId' => $this->systemTopic->topic_id]));

        $response->assertOk();
        $response->assertViewIs('pages.tu-vung-chon-tu');
        $response->assertViewHas('filterCounts', [
            'all' => 4,
            'mastered' => 1,
            'review' => 1,
            'skipped' => 0,
        ]);

        // Kiểm tra 3 tab lọc và số lượng hiển thị trên từng tab
        $response->assertSee('data-filter="all"', false);
        $response->assertSee('data-filter="mastered"', false);
        $response->assertSee('data-filter="review"', false);
        $response->assertSee('<span class="tv-tab-count-badge" id="count-all">4</span>', false);
        $response->assertSee('<span class="tv-tab-count-badge" id="count-mastered">1</span>', false);
        $response->assertSee('<span class="tv-tab-count-badge" id="count-review">1</span>', false);

        // Kiểm tra từng từ có đúng data-status của User A (không lẫn dữ liệu User B, từ chưa học là 'new')
        $response->assertSeeInOrder([
            'id="select-item-'.$this->vocabMastered->vocabulary_id.'"',
            'data-status="mastered"',
            'id="select-item-'.$this->vocabReview->vocabulary_id.'"',
            'data-status="review"',
            'id="select-item-'.$this->vocabUnlearned->vocabulary_id.'"',
            'data-status="new"',
            'id="select-item-'.$this->vocabOtherUserMastered->vocabulary_id.'"',
            'data-status="new"',
        ], false);

        // Kiểm tra các thành phần UI empty filter & bảo toàn chọn từ
        $response->assertSee('id="emptyFilterState"', false);
        $response->assertSee('function setFilterTab(', false);
        $response->assertSee('function toggleSelectAll()', false);
        $response->assertSee('function handleStartLearningSession()', false);
    }

    public function test_guest_on_topic_word_selection_sees_all_words_as_new_without_other_users_progress(): void
    {
        $response = $this->get(route('tu-vung.chon-tu', ['topicId' => $this->systemTopic->topic_id]));

        $response->assertOk();
        $response->assertViewHas('filterCounts', [
            'all' => 4,
            'mastered' => 0,
            'review' => 0,
            'skipped' => 0,
        ]);
        $response->assertDontSee('data-status="mastered"', false);
        $response->assertDontSee('data-status="review"', false);
    }

    public function test_user_cannot_access_another_users_personal_topic_word_selection(): void
    {
        $this->actingAs($this->userA)
            ->get(route('tu-vung.chon-tu', ['topicId' => $this->personalTopicB->topic_id]))
            ->assertForbidden();
    }

    public function test_learned_word_selection_displays_filter_tabs_with_accurate_counts(): void
    {
        $response = $this->actingAs($this->userA)
            ->get(route('tu-vung.learned.chon-tu'));

        $response->assertOk();
        $response->assertViewIs('pages.tu-vung-chon-tu');
        $response->assertViewHas('isLearnedMode', true);
        $response->assertViewHas('filterCounts', [
            'all' => 2,
            'mastered' => 1,
            'review' => 1,
            'skipped' => 0,
        ]);

        $response->assertSee('<span class="tv-tab-count-badge" id="count-all">2</span>', false);
        $response->assertSee('<span class="tv-tab-count-badge" id="count-mastered">1</span>', false);
        $response->assertSee('<span class="tv-tab-count-badge" id="count-review">1</span>', false);

        // Chế độ đã học ưu tiên Dễ quên lên trước Nắm vững
        $response->assertSeeInOrder([
            'id="select-item-'.$this->vocabReview->vocabulary_id.'"',
            'data-status="review"',
            'id="select-item-'.$this->vocabMastered->vocabulary_id.'"',
            'data-status="mastered"',
        ], false);
    }

    public function test_topic_word_selection_does_not_cause_n_plus_one_queries_or_modify_user_vocabulary(): void
    {
        // Thêm thêm từ vựng để kiểm chứng số lượng truy vấn không tăng tuyến tính theo số từ
        for ($i = 1; $i <= 10; $i++) {
            $vocab = Vocabulary::create([
                'topic_id' => $this->systemTopic->topic_id,
                'word' => 'extra_word_'.$i,
                'meaning_vi' => 'nghĩa '.$i,
            ]);

            UserVocabulary::create([
                'user_id' => $this->userA->user_id,
                'vocabulary_id' => $vocab->vocabulary_id,
                'is_done' => $i % 2,
                'learned_at' => now(),
            ]);
        }

        $beforeCount = UserVocabulary::query()->count();

        DB::enableQueryLog();
        $response = $this->actingAs($this->userA)
            ->get(route('tu-vung.chon-tu', ['topicId' => $this->systemTopic->topic_id]));
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $response->assertOk();
        $response->assertViewHas('filterCounts', [
            'all' => 14,
            'mastered' => 6,
            'review' => 6,
            'skipped' => 0,
        ]);

        // Query count cố định (không tăng theo số lượng từ vựng)
        $this->assertLessThanOrEqual(8, count($queries));
        $this->assertSame($beforeCount, UserVocabulary::query()->count());
    }

    public function test_flashcard_starts_only_with_selected_words_across_statuses(): void
    {
        $selectedIds = implode(',', [
            $this->vocabMastered->vocabulary_id,
            $this->vocabReview->vocabulary_id,
        ]);

        $response = $this->actingAs($this->userA)->get(route('tu-vung.flashcard', [
            'topicId' => $this->systemTopic->topic_id,
            'words' => $selectedIds,
        ]));

        $response->assertOk();
        $response->assertViewIs('pages.tu-vung-flashcard');

        $vocabularies = $response->viewData('vocabularies');
        $this->assertCount(2, $vocabularies);

        $returnedIds = array_column($vocabularies, 'vocabulary_id');
        $this->assertSame([
            $this->vocabMastered->vocabulary_id,
            $this->vocabReview->vocabulary_id,
        ], $returnedIds);
        $this->assertNotContains($this->vocabUnlearned->vocabulary_id, $returnedIds);
        $this->assertNotContains($this->vocabOtherUserMastered->vocabulary_id, $returnedIds);
    }
}
