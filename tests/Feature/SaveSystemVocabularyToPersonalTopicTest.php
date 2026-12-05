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

class SaveSystemVocabularyToPersonalTopicTest extends TestCase
{
    use CreatesStudyPrepSchema;
    use RefreshDatabase;

    protected User $owner;

    protected User $otherStudent;

    protected Topic $systemTopic;

    protected Vocabulary $systemVocab;

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            $this->markTestSkipped('Bảo vệ an toàn: Test chỉ được phép chạy trên SQLite :memory:');
        }

        $this->createStudyPrepSchema();

        if (DB::getDriverName() === 'sqlite') {
            DB::statement('PRAGMA foreign_keys = ON;');
        }

        $this->owner = User::create([
            'user_name' => 'student_owner_'.uniqid(),
            'full_name' => 'Học viên Sở hữu',
            'email' => 'owner_'.uniqid().'@studyprep.test',
            'password_hash' => bcrypt('Password123!'),
            'role' => 'student',
            'status' => 'ACTIVE',
            'energy' => 5,
        ]);

        $this->otherStudent = User::create([
            'user_name' => 'student_other_'.uniqid(),
            'full_name' => 'Học viên Khác',
            'email' => 'other_'.uniqid().'@studyprep.test',
            'password_hash' => bcrypt('Password123!'),
            'role' => 'student',
            'status' => 'ACTIVE',
            'energy' => 5,
        ]);

        $this->systemTopic = Topic::create([
            'name' => 'Business & Office',
            'description' => 'Chủ đề hệ thống mẫu',
            'user_id' => null,
            'parent_topic_id' => null,
        ]);

        $this->systemVocab = Vocabulary::create([
            'topic_id' => $this->systemTopic->topic_id,
            'word' => 'accommodate',
            'meaning_vi' => 'Đáp ứng, chứa được || To provide space or meet a need',
            'part_of_speech' => 'Verb|650+',
            'pronunciation' => '/əˈkɑː.mə.deɪt/',
            'example_en' => 'The renovated hall can accommodate five hundred attendees.',
            'example_vi' => 'Hội trường có thể phục vụ năm trăm người tham dự.',
            'image_url' => 'https://example.com/images/accommodate.png',
            'audio_url' => 'audio/vocab/accommodate.mp3',
        ]);
    }

    public function test_authenticated_user_can_list_only_own_personal_topics_with_word_counts(): void
    {
        $myTopic1 = Topic::create([
            'name' => 'Từ vựng TOEIC Part 5',
            'user_id' => $this->owner->user_id,
        ]);
        $myTopic2 = Topic::create([
            'name' => 'Từ vựng Giao tiếp',
            'user_id' => $this->owner->user_id,
        ]);
        Topic::create([
            'name' => 'Chủ đề của người khác',
            'user_id' => $this->otherStudent->user_id,
        ]);

        Vocabulary::create([
            'topic_id' => $myTopic1->topic_id,
            'word' => 'invoice',
            'meaning_vi' => 'hóa đơn',
        ]);

        $response = $this->actingAs($this->owner)
            ->getJson(route('tu-vung.topics.mine'));

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
            ])
            ->assertJsonCount(2, 'topics')
            ->assertJsonFragment([
                'topic_id' => $myTopic1->topic_id,
                'name' => 'Từ vựng TOEIC Part 5',
                'total_vocabularies' => 1,
            ])
            ->assertJsonFragment([
                'topic_id' => $myTopic2->topic_id,
                'name' => 'Từ vựng Giao tiếp',
                'total_vocabularies' => 0,
            ])
            ->assertJsonMissing([
                'name' => 'Business & Office',
            ])
            ->assertJsonMissing([
                'name' => 'Chủ đề của người khác',
            ]);
    }

    public function test_user_without_personal_topics_receives_empty_list_and_flashcard_view_contains_empty_state_modal(): void
    {
        $apiResponse = $this->actingAs($this->owner)
            ->getJson(route('tu-vung.topics.mine'));

        $apiResponse->assertStatus(200)
            ->assertJson([
                'success' => true,
                'topics' => [],
            ]);

        $pageResponse = $this->actingAs($this->owner)
            ->get(route('tu-vung.flashcard', ['topicId' => $this->systemTopic->topic_id]));

        $pageResponse->assertStatus(200)
            ->assertSee('Lưu từ vựng vào chủ đề của tôi')
            ->assertSee('Chọn chủ đề bạn muốn lưu từ vựng này.')
            ->assertSee('Bạn chưa có chủ đề cá nhân nào!')
            ->assertSee('Vui lòng tạo chủ đề từ vựng cá nhân trước khi lưu từ vựng này.')
            ->assertSee('Tạo chủ đề')
            ->assertSee('btnFeedbackSaveVocab');
    }

    public function test_saving_system_vocabulary_creates_independent_copy_with_all_fields_in_personal_topic(): void
    {
        $personalTopic = Topic::create([
            'name' => 'Bộ từ của tôi',
            'user_id' => $this->owner->user_id,
        ]);

        $response = $this->actingAs($this->owner)
            ->postJson(route('tu-vung.topics.vocabularies.copy', $personalTopic->topic_id), [
                'vocabulary_id' => $this->systemVocab->vocabulary_id,
            ]);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'message' => 'Đã lưu từ vựng vào chủ đề thành công!',
                'topic' => [
                    'topic_id' => $personalTopic->topic_id,
                    'total_vocabularies' => 1,
                ],
            ]);

        $copiedId = $response->json('vocabulary.vocabulary_id');
        $this->assertNotNull($copiedId);
        $this->assertNotSame((int) $this->systemVocab->vocabulary_id, (int) $copiedId);

        $copied = Vocabulary::find($copiedId);
        $this->assertNotNull($copied);
        $this->assertSame((int) $personalTopic->topic_id, (int) $copied->topic_id);
        $this->assertSame((int) $this->owner->user_id, (int) $copied->topic->user_id);
        $this->assertSame($this->systemVocab->word, $copied->word);
        $this->assertSame($this->systemVocab->meaning_vi, $copied->meaning_vi);
        $this->assertSame($this->systemVocab->part_of_speech, $copied->part_of_speech);
        $this->assertSame($this->systemVocab->pronunciation, $copied->pronunciation);
        $this->assertSame($this->systemVocab->example_en, $copied->example_en);
        $this->assertSame($this->systemVocab->example_vi, $copied->example_vi);
        $this->assertSame($this->systemVocab->image_url, $copied->image_url);
        $this->assertSame($this->systemVocab->audio_url, $copied->audio_url);

        // Không tự tạo user_vocabulary mặc định hay làm thay đổi từ vựng gốc
        $this->assertSame(0, UserVocabulary::count());
        $this->assertDatabaseHas('vocabularies', [
            'vocabulary_id' => $this->systemVocab->vocabulary_id,
            'topic_id' => $this->systemTopic->topic_id,
            'word' => 'accommodate',
        ]);
    }

    public function test_copied_vocabulary_appears_in_personal_topic_list_and_flashcard(): void
    {
        $personalTopic = Topic::create([
            'name' => 'Từ hay dùng',
            'user_id' => $this->owner->user_id,
        ]);

        $this->actingAs($this->owner)
            ->postJson(route('tu-vung.topics.vocabularies.copy', $personalTopic->topic_id), [
                'vocabulary_id' => $this->systemVocab->vocabulary_id,
            ])
            ->assertStatus(201);

        $listResponse = $this->actingAs($this->owner)
            ->get(route('tu-vung.show', $personalTopic->topic_id));
        $listResponse->assertStatus(200)
            ->assertSee('accommodate')
            ->assertSee('Đáp ứng, chứa được');

        $flashcardResponse = $this->actingAs($this->owner)
            ->get(route('tu-vung.flashcard', $personalTopic->topic_id));
        $flashcardResponse->assertStatus(200)
            ->assertSee('accommodate');
    }

    public function test_editing_copied_vocabulary_does_not_affect_system_vocabulary(): void
    {
        $personalTopic = Topic::create([
            'name' => 'Từ cần ôn',
            'user_id' => $this->owner->user_id,
        ]);

        $copyRes = $this->actingAs($this->owner)
            ->postJson(route('tu-vung.topics.vocabularies.copy', $personalTopic->topic_id), [
                'vocabulary_id' => $this->systemVocab->vocabulary_id,
            ]);
        $copiedId = $copyRes->json('vocabulary.vocabulary_id');

        $updateRes = $this->actingAs($this->owner)
            ->patchJson(route('tu-vung.topics.vocabularies.update', [
                'topic' => $personalTopic->topic_id,
                'vocabulary' => $copiedId,
            ]), [
                'word' => 'accommodate updated',
                'meaning_vi' => 'thu xếp chỗ ở (đã sửa)',
                'part_of_speech' => 'Verb',
                'pronunciation' => '/əˈkɒm.ə.deɪt/',
                'example_en' => 'Updated personal example.',
                'example_vi' => 'Ví dụ cá nhân đã sửa.',
            ]);

        $updateRes->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseHas('vocabularies', [
            'vocabulary_id' => $copiedId,
            'word' => 'accommodate updated',
            'meaning_vi' => 'thu xếp chỗ ở (đã sửa)',
        ]);

        // Bản gốc hệ thống vẫn nguyên vẹn
        $this->assertDatabaseHas('vocabularies', [
            'vocabulary_id' => $this->systemVocab->vocabulary_id,
            'topic_id' => $this->systemTopic->topic_id,
            'word' => 'accommodate',
            'meaning_vi' => 'Đáp ứng, chứa được || To provide space or meet a need',
        ]);
    }

    public function test_deleting_copied_vocabulary_does_not_affect_system_vocabulary(): void
    {
        $personalTopic = Topic::create([
            'name' => 'Từ tạm thời',
            'user_id' => $this->owner->user_id,
        ]);

        $copyRes = $this->actingAs($this->owner)
            ->postJson(route('tu-vung.topics.vocabularies.copy', $personalTopic->topic_id), [
                'vocabulary_id' => $this->systemVocab->vocabulary_id,
            ]);
        $copiedId = $copyRes->json('vocabulary.vocabulary_id');

        $deleteRes = $this->actingAs($this->owner)
            ->deleteJson(route('tu-vung.topics.vocabularies.destroy', [
                'topic' => $personalTopic->topic_id,
                'vocabulary' => $copiedId,
            ]));

        $deleteRes->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->assertDatabaseMissing('vocabularies', [
            'vocabulary_id' => $copiedId,
        ]);

        // Từ hệ thống vẫn còn nguyên
        $this->assertDatabaseHas('vocabularies', [
            'vocabulary_id' => $this->systemVocab->vocabulary_id,
            'word' => 'accommodate',
        ]);
    }

    public function test_marking_status_on_copied_vocabulary_is_independent_from_system_vocabulary(): void
    {
        $personalTopic = Topic::create([
            'name' => 'Từ đánh dấu',
            'user_id' => $this->owner->user_id,
        ]);

        $copyRes = $this->actingAs($this->owner)
            ->postJson(route('tu-vung.topics.vocabularies.copy', $personalTopic->topic_id), [
                'vocabulary_id' => $this->systemVocab->vocabulary_id,
            ]);
        $copiedId = $copyRes->json('vocabulary.vocabulary_id');

        $this->actingAs($this->owner)
            ->patchJson(route('tu-vung.vocabularies.update-status', $copiedId), [
                'status' => 'mastered',
            ])
            ->assertStatus(200)
            ->assertJson(['success' => true, 'is_done' => 1]);

        $this->assertDatabaseHas('user_vocabulary', [
            'user_id' => $this->owner->user_id,
            'vocabulary_id' => $copiedId,
            'is_done' => 1,
        ]);

        $this->assertDatabaseMissing('user_vocabulary', [
            'user_id' => $this->owner->user_id,
            'vocabulary_id' => $this->systemVocab->vocabulary_id,
        ]);
    }

    public function test_cannot_save_duplicate_vocabulary_into_same_personal_topic(): void
    {
        $personalTopic = Topic::create([
            'name' => 'Chủ đề chống trùng',
            'user_id' => $this->owner->user_id,
        ]);

        $this->actingAs($this->owner)
            ->postJson(route('tu-vung.topics.vocabularies.copy', $personalTopic->topic_id), [
                'vocabulary_id' => $this->systemVocab->vocabulary_id,
            ])
            ->assertStatus(201);

        $duplicateRes = $this->actingAs($this->owner)
            ->postJson(route('tu-vung.topics.vocabularies.copy', $personalTopic->topic_id), [
                'vocabulary_id' => $this->systemVocab->vocabulary_id,
            ]);

        $duplicateRes->assertStatus(409)
            ->assertJson([
                'success' => false,
                'message' => 'Từ vựng này đã có trong chủ đề.',
            ]);

        $this->assertSame(1, Vocabulary::where('topic_id', $personalTopic->topic_id)->count());
    }

    public function test_can_save_same_system_vocabulary_into_two_different_personal_topics(): void
    {
        $topicA = Topic::create([
            'name' => 'Chủ đề A',
            'user_id' => $this->owner->user_id,
        ]);
        $topicB = Topic::create([
            'name' => 'Chủ đề B',
            'user_id' => $this->owner->user_id,
        ]);

        $resA = $this->actingAs($this->owner)
            ->postJson(route('tu-vung.topics.vocabularies.copy', $topicA->topic_id), [
                'vocabulary_id' => $this->systemVocab->vocabulary_id,
            ]);
        $resB = $this->actingAs($this->owner)
            ->postJson(route('tu-vung.topics.vocabularies.copy', $topicB->topic_id), [
                'vocabulary_id' => $this->systemVocab->vocabulary_id,
            ]);

        $resA->assertStatus(201);
        $resB->assertStatus(201);

        $idA = $resA->json('vocabulary.vocabulary_id');
        $idB = $resB->json('vocabulary.vocabulary_id');
        $this->assertNotSame((int) $idA, (int) $idB);

        $this->assertSame(1, Vocabulary::where('topic_id', $topicA->topic_id)->count());
        $this->assertSame(1, Vocabulary::where('topic_id', $topicB->topic_id)->count());
    }

    public function test_cannot_save_into_another_users_topic_or_system_topic(): void
    {
        $otherUserTopic = Topic::create([
            'name' => 'Chủ đề của người khác',
            'user_id' => $this->otherStudent->user_id,
        ]);

        $this->actingAs($this->owner)
            ->postJson(route('tu-vung.topics.vocabularies.copy', $otherUserTopic->topic_id), [
                'vocabulary_id' => $this->systemVocab->vocabulary_id,
            ])
            ->assertStatus(403);

        $this->actingAs($this->owner)
            ->postJson(route('tu-vung.topics.vocabularies.copy', $this->systemTopic->topic_id), [
                'vocabulary_id' => $this->systemVocab->vocabulary_id,
            ])
            ->assertStatus(403);

        $this->assertSame(0, Vocabulary::where('topic_id', $otherUserTopic->topic_id)->count());
        $this->assertSame(1, Vocabulary::where('topic_id', $this->systemTopic->topic_id)->count());
    }

    public function test_cannot_copy_vocabulary_belonging_to_another_users_private_topic(): void
    {
        $otherUserTopic = Topic::create([
            'name' => 'Từ riêng của người khác',
            'user_id' => $this->otherStudent->user_id,
        ]);
        $privateVocab = Vocabulary::create([
            'topic_id' => $otherUserTopic->topic_id,
            'word' => 'confidential',
            'meaning_vi' => 'bảo mật',
        ]);
        $myTopic = Topic::create([
            'name' => 'Chủ đề của tôi',
            'user_id' => $this->owner->user_id,
        ]);

        $this->actingAs($this->owner)
            ->postJson(route('tu-vung.topics.vocabularies.copy', $myTopic->topic_id), [
                'vocabulary_id' => $privateVocab->vocabulary_id,
            ])
            ->assertStatus(403);

        $this->assertSame(0, Vocabulary::where('topic_id', $myTopic->topic_id)->count());
    }

    public function test_guest_is_rejected_by_backend_and_flashcard_view_uses_existing_auth_modal(): void
    {
        $personalTopic = Topic::create([
            'name' => 'Chủ đề bất kỳ',
            'user_id' => $this->owner->user_id,
        ]);

        $this->getJson(route('tu-vung.topics.mine'))->assertStatus(401);

        $this->postJson(route('tu-vung.topics.vocabularies.copy', $personalTopic->topic_id), [
            'vocabulary_id' => $this->systemVocab->vocabulary_id,
        ])->assertStatus(401);

        $guestPage = $this->get(route('tu-vung.flashcard', ['topicId' => $this->systemTopic->topic_id]));
        $guestPage->assertStatus(200)
            ->assertSee('sp-auth-modal')
            ->assertSee('window.spOpenAuthModal')
            ->assertSee('handleFeedbackSaveClick()');
    }

    public function test_save_button_is_enabled_only_for_system_topic_vocabularies_and_hidden_for_personal_vocabularies(): void
    {
        $personalTopic = Topic::create([
            'name' => 'Chủ đề riêng của tôi',
            'user_id' => $this->owner->user_id,
        ]);
        $personalVocab = Vocabulary::create([
            'topic_id' => $personalTopic->topic_id,
            'word' => 'myword',
            'meaning_vi' => 'từ riêng của tôi',
        ]);

        // Học chủ đề hệ thống -> is_system_topic: true
        $systemFlashcard = $this->actingAs($this->owner)
            ->get(route('tu-vung.flashcard', ['topicId' => $this->systemTopic->topic_id]));
        $systemFlashcard->assertStatus(200)
            ->assertSee('"is_system_topic":true', false);

        // Học chủ đề cá nhân -> is_system_topic: false (không có is_system_topic: true)
        $personalFlashcard = $this->actingAs($this->owner)
            ->get(route('tu-vung.flashcard', ['topicId' => $personalTopic->topic_id]));
        $personalFlashcard->assertStatus(200)
            ->assertSee('"is_system_topic":false', false)
            ->assertDontSee('"is_system_topic":true', false);

        // Chế độ Từ vựng đã học (trộn cả từ hệ thống và từ cá nhân)
        UserVocabulary::create([
            'user_id' => $this->owner->user_id,
            'vocabulary_id' => $this->systemVocab->vocabulary_id,
            'is_done' => false,
            'learned_at' => now(),
        ]);
        UserVocabulary::create([
            'user_id' => $this->owner->user_id,
            'vocabulary_id' => $personalVocab->vocabulary_id,
            'is_done' => false,
            'learned_at' => now(),
        ]);

        $learnedFlashcard = $this->actingAs($this->owner)
            ->get(route('tu-vung.learned.flashcard'));
        $learnedFlashcard->assertStatus(200)
            ->assertSee('"word":"accommodate"', false)
            ->assertSee('"is_system_topic":true', false)
            ->assertSee('"word":"myword"', false)
            ->assertSee('"is_system_topic":false', false);

        // Backend cũng từ chối sao chép từ thuộc chủ đề cá nhân
        $anotherPersonalTopic = Topic::create([
            'name' => 'Chủ đề cá nhân khác',
            'user_id' => $this->owner->user_id,
        ]);

        $this->actingAs($this->owner)
            ->postJson(route('tu-vung.topics.vocabularies.copy', $anotherPersonalTopic->topic_id), [
                'vocabulary_id' => $personalVocab->vocabulary_id,
            ])
            ->assertStatus(403);
    }

    public function test_topic_detail_dropdown_shows_save_option_only_for_system_vocabularies(): void
    {
        $personalTopic = Topic::create([
            'name' => 'Chủ đề cá nhân chi tiết',
            'user_id' => $this->owner->user_id,
        ]);
        $personalVocab = Vocabulary::create([
            'topic_id' => $personalTopic->topic_id,
            'word' => 'personalitem',
            'meaning_vi' => 'từ cá nhân',
        ]);

        // Trang chi tiết chủ đề hệ thống -> Có nút Lưu vào chủ đề cá nhân & modal dùng chung
        $systemListPage = $this->actingAs($this->owner)
            ->get(route('tu-vung.show', $this->systemTopic->topic_id));
        $systemListPage->assertStatus(200)
            ->assertSee('Lưu vào chủ đề cá nhân')
            ->assertSee("openSaveVocabToTopicModal('{$this->systemVocab->vocabulary_id}')", false)
            ->assertSee('modalSaveToTopic');

        // Trang chi tiết chủ đề cá nhân -> Không có nút Lưu vào chủ đề cá nhân
        $personalListPage = $this->actingAs($this->owner)
            ->get(route('tu-vung.show', $personalTopic->topic_id));
        $personalListPage->assertStatus(200)
            ->assertDontSee('Lưu vào chủ đề cá nhân')
            ->assertDontSee("openSaveVocabToTopicModal('{$personalVocab->vocabulary_id}')", false);

        // Trang Từ vựng đã học (trộn 1 từ hệ thống + 1 từ cá nhân) -> Chỉ hiện cho từ hệ thống
        UserVocabulary::create([
            'user_id' => $this->owner->user_id,
            'vocabulary_id' => $this->systemVocab->vocabulary_id,
            'is_done' => false,
            'learned_at' => now(),
        ]);
        UserVocabulary::create([
            'user_id' => $this->owner->user_id,
            'vocabulary_id' => $personalVocab->vocabulary_id,
            'is_done' => false,
            'learned_at' => now(),
        ]);

        $learnedPage = $this->actingAs($this->owner)
            ->get(route('tu-vung.learned'));
        $learnedPage->assertStatus(200)
            ->assertSee("openSaveVocabToTopicModal('{$this->systemVocab->vocabulary_id}')", false)
            ->assertDontSee("openSaveVocabToTopicModal('{$personalVocab->vocabulary_id}')", false);
    }
}
