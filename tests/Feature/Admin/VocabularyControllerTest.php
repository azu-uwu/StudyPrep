<?php

namespace Tests\Feature\Admin;

use App\Models\Topic;
use App\Models\User;
use App\Models\Vocabulary;
use App\Services\TextToSpeechService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\Concerns\CreatesStudyPrepSchema;
use Tests\TestCase;

class VocabularyControllerTest extends TestCase
{
    use CreatesStudyPrepSchema;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createStudyPrepSchema();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $response = $this->get(route('admin.vocabularies.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_student_cannot_access_vocabulary_management(): void
    {
        $student = User::factory()->create(['role' => 'user']);

        $response = $this->actingAs($student)->get(route('admin.vocabularies.index'));

        $response->assertForbidden();
    }

    public function test_admin_can_view_vocabulary_management_screen(): void
    {
        $admin = User::factory()->admin()->create();

        $topic = Topic::create([
            'user_id' => $admin->user_id,
            'name' => 'Finance & Budget',
            'description' => 'Tài chính doanh nghiệp',
        ]);

        Vocabulary::create([
            'topic_id' => $topic->topic_id,
            'word' => 'extraordinarily',
            'part_of_speech' => 'Adv|750+',
            'pronunciation' => '/ɪkˈstrɔːr.dən.er.əl.i/',
            'meaning_vi' => 'Đặc biệt, phi thường || To a very unusual or remarkable degree',
            'example_en' => 'The quarter report demonstrated an extraordinarily high return on investment.',
            'example_vi' => 'Báo cáo quý tăng trưởng vượt trội...',
            'image_url' => 'https://example.test/extraordinarily.jpg',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.vocabularies.index'));

        $response->assertOk();
        $response->assertViewIs('admin.vocabularies.index');
        $response->assertSee('Quản lý Từ vựng & Flashcards');
        $response->assertSee('Tổng số từ vựng');
        $response->assertSee('Bộ thẻ Flashcards mở');
        $response->assertSee('Xem trước Flashcard');
        $response->assertSee('LIVE PREVIEW');
        $response->assertSee('extraordinarily');
        $response->assertSee('Finance & Budget');
        $response->assertSee('https://example.test/extraordinarily.jpg');
    }

    public function test_admin_can_search_and_filter_vocabularies(): void
    {
        $admin = User::factory()->admin()->create();

        $topic = Topic::create([
            'user_id' => $admin->user_id,
            'name' => 'Contracts & Finance',
        ]);

        Vocabulary::create([
            'topic_id' => $topic->topic_id,
            'word' => 'fiscal quarter',
            'part_of_speech' => 'Noun Phrase|800+',
            'pronunciation' => '/ˈfɪs.kəl ˈkwɔːr.tər/',
            'meaning_vi' => 'Quý tài chính',
        ]);

        Vocabulary::create([
            'topic_id' => $topic->topic_id,
            'word' => 'commute',
            'part_of_speech' => 'Verb|450+',
            'pronunciation' => '/kəˈmjuːt/',
            'meaning_vi' => 'Đi lại hàng ngày',
        ]);

        // Search for 'fiscal'
        $response = $this->actingAs($admin)->get(route('admin.vocabularies.index', ['search' => 'fiscal']));
        $response->assertOk();
        $response->assertSee('fiscal quarter');
        $response->assertDontSee('commute');
    }

    public function test_admin_can_view_create_vocabulary_screen(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('admin.vocabularies.create'));

        $response->assertOk();
        $response->assertViewIs('admin.vocabularies.create');
        $response->assertSee('Thêm từ vựng & Thẻ học mới', false);
        $response->assertSee('1. Thông tin cơ bản');
        $response->assertSee('2. Nghĩa, Giải thích');
        $response->assertSee('Mô phỏng Thẻ học (Live Preview)');
        $response->assertSee('Xuất bản vào bộ thẻ');
        $response->assertSee('Lưu bản nháp');
    }

    public function test_validation_errors_when_creating_vocabulary_without_required_fields(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post(route('admin.vocabularies.store'), []);

        $response->assertSessionHasErrors(['word', 'meaning_vi']);
    }

    public function test_admin_can_save_vocabulary_as_draft(): void
    {
        $admin = User::factory()->admin()->create();

        $topic = Topic::create([
            'user_id' => $admin->user_id,
            'name' => 'ETS 2024 Business & Finance',
        ]);

        $response = $this->actingAs($admin)->post(route('admin.vocabularies.store'), [
            'word' => 'substantially',
            'meaning_vi' => 'Đáng kể, về căn bản',
            'definition_en' => 'To a great or significant degree',
            'part_of_speech' => 'Adverb (Phó từ / Trạng từ)',
            'level' => 'Target 800+ (High B2 / C1)',
            'pronunciation' => '/səbˈstæn.ʃəl.i/',
            'topic_id' => $topic->topic_id,
            'action_type' => 'draft',
        ]);

        $response->assertRedirect(route('admin.vocabularies.index'));
        $response->assertSessionHas('info');
        $this->assertDatabaseHas('vocabularies', [
            'word' => 'substantially',
            'part_of_speech' => 'Adverb (Phó từ / Trạng từ)|800+',
        ]);
    }

    public function test_admin_can_create_new_vocabulary(): void
    {
        $admin = User::factory()->admin()->create();

        $topic = Topic::create([
            'user_id' => $admin->user_id,
            'name' => 'Office & Workplaces',
        ]);

        $response = $this->actingAs($admin)->post(route('admin.vocabularies.store'), [
            'word' => 'substantial',
            'meaning_vi' => 'Đáng kể, trọng yếu',
            'definition_en' => 'Large in amount, value, or importance',
            'part_of_speech' => 'Adj',
            'level' => '800+',
            'pronunciation' => '/səbˈstæn.ʃəl/',
            'topic_id' => $topic->topic_id,
            'example_en' => 'The corporation gained a substantial market share.',
            'example_vi' => 'Tập đoàn đạt thị phần đáng kể.',
            'image_url' => 'https://example.test/substantial.jpg',
        ]);

        $response->assertRedirect(route('admin.vocabularies.index'));
        $this->assertDatabaseHas('vocabularies', [
            'word' => 'substantial',
            'part_of_speech' => 'Adj|800+',
            'image_url' => 'https://example.test/substantial.jpg',
        ]);
    }

    public function test_admin_can_create_new_topic(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post(route('admin.vocabularies.topics.store'), [
            'name' => 'ETS 2024 Test 3',
            'description' => 'Bộ đề thi chuẩn',
        ]);

        $response->assertRedirect(route('admin.vocabularies.index'));
        $this->assertDatabaseHas('topics', [
            'name' => 'ETS 2024 Test 3',
            'user_id' => null,
        ]);
    }

    public function test_admin_topic_list_excludes_personal_student_topics(): void
    {
        $admin = User::factory()->admin()->create();
        $student = User::factory()->create();

        Topic::create([
            'user_id' => null,
            'name' => 'System TOEIC Core',
        ]);
        Topic::create([
            'user_id' => $student->user_id,
            'name' => 'Student Personal Deck',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.vocabularies.index'));

        $response->assertOk();
        $response->assertViewHas('topics', function ($topics): bool {
            return $topics->count() === 1 && $topics->first()->name === 'System TOEIC Core';
        });
    }

    public function test_admin_can_delete_vocabulary(): void
    {
        $admin = User::factory()->admin()->create();

        $topic = Topic::create([
            'user_id' => $admin->user_id,
            'name' => 'General Topic',
        ]);

        $vocab = Vocabulary::create([
            'topic_id' => $topic->topic_id,
            'word' => 'accommodate',
            'meaning_vi' => 'Chứa đựng, đáp ứng',
        ]);

        $response = $this->actingAs($admin)->delete(route('admin.vocabularies.destroy', $vocab));

        $response->assertRedirect(route('admin.vocabularies.index'));
        $this->assertDatabaseMissing('vocabularies', [
            'vocabulary_id' => $vocab->vocabulary_id,
        ]);
    }

    public function test_admin_can_bulk_delete_vocabularies(): void
    {
        $admin = User::factory()->admin()->create();

        $topic = Topic::create([
            'user_id' => $admin->user_id,
            'name' => 'General Topic',
        ]);

        $v1 = Vocabulary::create(['topic_id' => $topic->topic_id, 'word' => 'word_one', 'meaning_vi' => 'Từ một']);
        $v2 = Vocabulary::create(['topic_id' => $topic->topic_id, 'word' => 'word_two', 'meaning_vi' => 'Từ hai']);

        $response = $this->actingAs($admin)->post(route('admin.vocabularies.bulk-action'), [
            'action' => 'delete',
            'selected_ids' => [$v1->vocabulary_id, $v2->vocabulary_id],
        ]);

        $response->assertRedirect(route('admin.vocabularies.index'));
        $this->assertDatabaseMissing('vocabularies', ['vocabulary_id' => $v1->vocabulary_id]);
        $this->assertDatabaseMissing('vocabularies', ['vocabulary_id' => $v2->vocabulary_id]);
    }

    public function test_admin_can_export_vocabularies_csv(): void
    {
        $admin = User::factory()->admin()->create();

        $topic = Topic::create([
            'user_id' => $admin->user_id,
            'name' => 'General Topic',
        ]);

        Vocabulary::create([
            'topic_id' => $topic->topic_id,
            'word' => 'renovation',
            'meaning_vi' => 'Sự đổi mới, trùng tu',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.vocabularies.export'));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('content-type'));
    }

    public function test_admin_can_view_bulk_import_screen(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('admin.vocabularies.import-view'));

        $response->assertOk();
        $response->assertViewIs('admin.vocabularies.import');
        $response->assertSee('Nhập từ vựng hàng loạt');
        $response->assertSee('Chọn tệp từ vựng cần nhập');
        $response->assertSee('Cấu hình Bộ thẻ &amp; Xử lý trùng lặp', false);
        $response->assertSee('Tải file Excel/CSV mẫu');
        $response->assertSee('Tải lên &amp; Nhập từ vựng', false);
    }

    public function test_admin_can_download_sample_csv(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('admin.vocabularies.sample-csv'));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('content-type'));
        $this->assertStringContainsString('Từ vựng (Word)', $response->streamedContent());
    }

    public function test_admin_can_confirm_import_batch(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post(route('admin.vocabularies.import-confirm'));

        $response->assertRedirect(route('admin.vocabularies.index'));
        $response->assertSessionHas('info');
        $this->assertDatabaseHas('vocabularies', [
            'word' => 'negotiate',
        ]);
    }

    public function test_admin_can_import_csv_and_render_imported_table_in_view(): void
    {
        $admin = User::factory()->admin()->create();
        $topic = Topic::create([
            'user_id' => null,
            'name' => 'ETS TOEIC Import Test',
            'description' => 'Test bộ thẻ',
        ]);

        $csv = "Word,POS,IPA,Definition,Meaning,Example,Translation,Level\naccelerate,Verb,/əkˈsel.ə.reɪt/,Increase speed,Tăng tốc độ,The firm accelerated growth,Công ty tăng trưởng nhanh,750+";
        $file = UploadedFile::fake()->createWithContent('import.csv', $csv);

        $response = $this->actingAs($admin)->post(route('admin.vocabularies.import'), [
            'file' => $file,
            'topic_id' => $topic->topic_id,
            'import_mode' => 'skip',
            'return_to_import_view' => 1,
        ]);

        $response->assertRedirect(route('admin.vocabularies.import-view'));
        $response->assertSessionHas('imported_ids');
        $response->assertSessionHas('success');

        $viewResponse = $this->actingAs($admin)->get(route('admin.vocabularies.import-view'));
        $viewResponse->assertOk();
        $viewResponse->assertSee('accelerate');
        $viewResponse->assertSee('/əkˈsel.ə.reɪt/');
        $viewResponse->assertSee('Tăng tốc độ');
        $viewResponse->assertSee('Danh sách từ vựng vừa Import');
    }

    public function test_admin_can_quick_edit_imported_vocab_with_redirect_back(): void
    {
        $admin = User::factory()->admin()->create();
        $topic = Topic::create([
            'user_id' => null,
            'name' => 'Topic Quick Edit',
            'description' => 'Mô tả',
        ]);
        $vocab = Vocabulary::create([
            'word' => 'quick_edit_me',
            'meaning_vi' => 'Nghĩa ban đầu',
            'topic_id' => $topic->topic_id,
        ]);

        $response = $this->actingAs($admin)->from(route('admin.vocabularies.import-view'))->put(route('admin.vocabularies.update', $vocab->vocabulary_id), [
            'word' => 'quick_edited_done',
            'meaning_vi' => 'Nghĩa đã sửa',
            'topic_id' => $topic->topic_id,
            'redirect_back' => 1,
        ]);

        $response->assertRedirect(route('admin.vocabularies.import-view'));
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('vocabularies', [
            'vocabulary_id' => $vocab->vocabulary_id,
            'word' => 'quick_edited_done',
        ]);
    }

    public function test_admin_can_quick_delete_imported_vocab_with_redirect_back(): void
    {
        $admin = User::factory()->admin()->create();
        $topic = Topic::create([
            'user_id' => null,
            'name' => 'Topic Quick Del',
            'description' => 'Mô tả',
        ]);
        $vocab = Vocabulary::create([
            'word' => 'quick_delete_me',
            'meaning_vi' => 'Nghĩa xóa',
            'topic_id' => $topic->topic_id,
        ]);

        $response = $this->actingAs($admin)->from(route('admin.vocabularies.import-view'))->delete(route('admin.vocabularies.destroy', $vocab->vocabulary_id), [
            'redirect_back' => 1,
        ]);

        $response->assertRedirect(route('admin.vocabularies.import-view'));
        $response->assertSessionHas('success');
        $this->assertDatabaseMissing('vocabularies', [
            'vocabulary_id' => $vocab->vocabulary_id,
        ]);
    }

    public function test_blocks_duplicate_word_in_same_topic_allows_different_topic_and_renders_flash_alerts(): void
    {
        $admin = User::factory()->admin()->create();
        $topicA = Topic::create(['user_id' => null, 'name' => 'Contracts', 'description' => 'System topic A']);
        $topicB = Topic::create(['user_id' => null, 'name' => 'Marketing', 'description' => 'System topic B']);

        // Tạo lần 1 thành công & kiểm tra Flash Alert hiển thị thực tế trên HTML
        $firstResp = $this->actingAs($admin)
            ->followingRedirects()
            ->post(route('admin.vocabularies.store'), [
                'word' => 'Stipulate',
                'meaning_vi' => 'Quy định rõ trong hợp đồng',
                'topic_id' => $topicA->topic_id,
            ]);
        $firstResp->assertOk();
        $firstResp->assertSee('Đã thêm từ vựng mới');
        $firstResp->assertSee('Stipulate');

        // Tạo trùng từ (không phân biệt hoa thường) trong cùng Topic A -> bị chặn
        $dupResp = $this->actingAs($admin)->post(route('admin.vocabularies.store'), [
            'word' => '  stipulate  ',
            'meaning_vi' => 'Nghĩa trùng',
            'topic_id' => $topicA->topic_id,
        ]);
        $dupResp->assertSessionHasErrors('word');
        $this->assertSame(1, Vocabulary::query()->where('topic_id', $topicA->topic_id)->count());

        // Cùng từ đó nhưng ở Topic B khác -> cho phép
        $otherTopicResp = $this->actingAs($admin)->post(route('admin.vocabularies.store'), [
            'word' => 'stipulate',
            'meaning_vi' => 'Quy định điều khoản tiếp thị',
            'topic_id' => $topicB->topic_id,
        ]);
        $otherTopicResp->assertRedirect(route('admin.vocabularies.index'));
        $this->assertSame(1, Vocabulary::query()->where('topic_id', $topicB->topic_id)->count());
    }

    public function test_vocabularies_index_renders_edit_topic_options_real_pagination_and_no_mobile_preview_bar(): void
    {
        $admin = User::factory()->admin()->create();
        $topicA = Topic::create(['user_id' => null, 'name' => 'Business Core', 'description' => 'System A']);
        $topicB = Topic::create(['user_id' => null, 'name' => 'Travel Core', 'description' => 'System B']);

        for ($i = 1; $i <= 10; $i++) {
            Vocabulary::create([
                'word' => "word_real_{$i}",
                'meaning_vi' => "Nghĩa {$i}",
                'topic_id' => $topicA->topic_id,
            ]);
        }

        $response = $this->actingAs($admin)->get(route('admin.vocabularies.index', ['per_page' => 25]));

        $response->assertOk();
        $response->assertSee('edit_vocab_topic', false);
        $response->assertSee('Business Core');
        $response->assertSee('Travel Core');
        $response->assertDontSee('1,845');
        $response->assertDontSee('Xem trước thẻ:');
        $response->assertDontSee('Mở xem trước');
        // Thanh phân trang luôn hiển thị kể cả khi chỉ có 1 trang (10 bản ghi / 25 dòng)
        $response->assertSee('user-pagination', false);
        $response->assertSee('<span class="page-btn active">1</span>', false);
        $response->assertSee('aria-disabled="true"', false);
        $response->assertDontSee('<th>HỌC VIÊN</th>', false);
        $response->assertSee('Thao tác khác');
        $response->assertSee('Thêm từ vựng');
        $response->assertSee('repeat(4, minmax(0, 1fr))', false);
        $response->assertSee('modalPrevVocabBtn', false);
        $response->assertSee('modalNextVocabBtn', false);
    }

    public function test_admin_can_import_xlsx_with_vietnamese_headers(): void
    {
        $admin = User::factory()->admin()->create();
        $topic = Topic::create([
            'user_id' => null,
            'name' => 'XLSX Vocabulary Topic',
            'description' => 'Test import xlsx',
        ]);

        $tmpXlsx = tempnam(sys_get_temp_dir(), 'vocab_').'.xlsx';
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($tmpXlsx, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true);

        $strings = [
            'Cột 1',
            'Từ vựng',
            'Phiên âm',
            'Từ loại',
            'Nghĩa',
            'Ví dụ tiếng anh',
            'Mức độ ước lượng',
            '1',
            'collaborate',
            '/kəˈlæb.ə.reɪt/',
            'Verb',
            'Hợp tác, cộng tác',
            'Teams collaborate on quarterly reports.',
            '750+',
        ];
        $sharedXml = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="14" uniqueCount="14">';
        foreach ($strings as $str) {
            $sharedXml .= '<si><t>'.htmlspecialchars($str, ENT_XML1).'</t></si>';
        }
        $sharedXml .= '</sst>';

        $sheetXml = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .'<row r="1">'
            .'<c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c>'
            .'<c r="D1" t="s"><v>3</v></c><c r="E1" t="s"><v>4</v></c><c r="F1" t="s"><v>5</v></c><c r="G1" t="s"><v>6</v></c>'
            .'</row>'
            .'<row r="2">'
            .'<c r="A2" t="s"><v>7</v></c><c r="B2" t="s"><v>8</v></c><c r="C2" t="s"><v>9</v></c>'
            .'<c r="D2" t="s"><v>10</v></c><c r="E2" t="s"><v>11</v></c><c r="F2" t="s"><v>12</v></c><c r="G2" t="s"><v>13</v></c>'
            .'</row>'
            .'</sheetData></worksheet>';

        $zip->addFromString('xl/sharedStrings.xml', $sharedXml);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $file = new UploadedFile(
            $tmpXlsx,
            'Tu_vung.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $response = $this->actingAs($admin)->post(route('admin.vocabularies.import'), [
            'file' => $file,
            'topic_id' => $topic->topic_id,
            'import_mode' => 'skip',
            'return_to_import_view' => 1,
        ]);

        @unlink($tmpXlsx);

        $response->assertRedirect(route('admin.vocabularies.import-view'));
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('vocabularies', [
            'topic_id' => $topic->topic_id,
            'word' => 'collaborate',
            'pronunciation' => '/kəˈlæb.ə.reɪt/',
            'meaning_vi' => 'Hợp tác, cộng tác',
            'example_en' => 'Teams collaborate on quarterly reports.',
        ]);
    }

    public function test_admin_import_rejects_binary_legacy_xls_file_safely(): void
    {
        $admin = User::factory()->admin()->create();
        $topic = Topic::create([
            'user_id' => null,
            'name' => 'Binary Guard Topic',
            'description' => 'Test binary guard',
        ]);

        $file = UploadedFile::fake()->createWithContent('legacy.xls', "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1\x00binary");

        $response = $this->actingAs($admin)->from(route('admin.vocabularies.import-view'))->post(route('admin.vocabularies.import'), [
            'file' => $file,
            'topic_id' => $topic->topic_id,
        ]);

        $response->assertRedirect(route('admin.vocabularies.import-view'));
        $response->assertSessionHas('info');
        $this->assertSame(0, Vocabulary::where('topic_id', $topic->topic_id)->count());
    }

    public function test_admin_import_with_staging_review_writes_json_then_commits_to_db(): void
    {
        $admin = User::factory()->admin()->create();
        $topic = Topic::create([
            'user_id' => null,
            'name' => 'Staging Review Topic',
            'description' => 'Test staging flow',
        ]);
        Vocabulary::create([
            'topic_id' => $topic->topic_id,
            'word' => 'existing_word',
            'meaning_vi' => 'Từ đã có sẵn',
        ]);

        $csv = "Word,POS,IPA,Definition,Meaning,Example,Translation,Level\n"
            ."staging_new,Verb,/ˈsteɪ.dʒɪŋ/,,Từ mới chờ duyệt,Stage it first,Duyệt trước khi lưu,750+\n"
            .'existing_word,Noun,/ɪɡˈzɪs.tɪŋ/,,,Example,,650+';
        $file = UploadedFile::fake()->createWithContent('staging_vocab.csv', $csv);

        $response = $this->actingAs($admin)->post(route('admin.vocabularies.import'), [
            'file' => $file,
            'topic_id' => $topic->topic_id,
            'use_staging_review' => 1,
        ]);

        $response->assertRedirect();
        $redirectUrl = (string) $response->headers->get('Location');
        $this->assertStringContainsString('/admin/vocabularies/import/review/', $redirectUrl);

        // Chưa ghi vào MySQL ở bước staging
        $this->assertDatabaseMissing('vocabularies', ['word' => 'staging_new']);

        preg_match('/review\/([A-Za-z0-9_-]+)/', $redirectUrl, $matches);
        $batchId = $matches[1] ?? '';
        $this->assertNotEmpty($batchId);

        $stagingFile = storage_path("app/public/staging/vocab_{$batchId}/staging.json");
        $this->assertFileExists($stagingFile);

        $reviewResponse = $this->actingAs($admin)->get(route('admin.vocabularies.import.review', ['batchId' => $batchId]));
        $reviewResponse->assertOk();
        $reviewResponse->assertSee('staging_new');
        $reviewResponse->assertSee('existing_word');
        $reviewResponse->assertSee('dòng cần kiểm tra');
        $reviewResponse->assertSee('Tự động sinh Audio TTS cho từ chưa có âm thanh khi duyệt');

        $mockTts = $this->mock(TextToSpeechService::class);
        $mockTts->shouldReceive('generateAudio')
            ->once()
            ->andReturn(['relative_path' => 'storage/audio/vocabularies/staging_new.mp3']);

        $commitResponse = $this->actingAs($admin)->post(route('admin.vocabularies.import.commit', ['batchId' => $batchId]), [
            'auto_generate_tts' => 1,
            'items' => [
                [
                    'word' => 'staging_new',
                    'ipa' => '/ˈsteɪ.dʒɪŋ/',
                    'part_of_speech' => 'Verb',
                    'level' => '750+',
                    'meaning' => 'Nghĩa đã chỉnh sửa trên Review',
                    'example_en' => 'Stage it first',
                    'example_vi' => 'Duyệt trước khi lưu',
                    'topic_id' => $topic->topic_id,
                ],
                [
                    'word' => 'existing_word',
                    'skip' => 1,
                    'topic_id' => $topic->topic_id,
                ],
            ],
        ]);

        $commitResponse->assertRedirect(route('admin.vocabularies.index'));
        $this->assertDatabaseHas('vocabularies', [
            'word' => 'staging_new',
            'meaning_vi' => 'Nghĩa đã chỉnh sửa trên Review',
            'audio_url' => 'storage/audio/vocabularies/staging_new.mp3',
        ]);
        $this->assertFileDoesNotExist($stagingFile);
    }

    public function test_admin_can_bulk_generate_tts_for_selected_vocabularies(): void
    {
        $admin = User::factory()->admin()->create();
        $topic = Topic::create([
            'user_id' => null,
            'name' => 'Bulk TTS Topic',
            'description' => 'Test TTS',
        ]);

        $vocabWithoutAudio = Vocabulary::create([
            'topic_id' => $topic->topic_id,
            'word' => 'synthesize',
            'meaning_vi' => 'Tổng hợp',
            'audio_url' => null,
        ]);
        $vocabWithAudio = Vocabulary::create([
            'topic_id' => $topic->topic_id,
            'word' => 'existing_audio',
            'meaning_vi' => 'Đã có âm thanh',
            'audio_url' => 'storage/audio/vocabularies/existing.mp3',
        ]);

        $mockTts = $this->mock(TextToSpeechService::class);
        $mockTts->shouldReceive('generateAudio')
            ->once()
            ->withArgs(fn (string $text, int $part, string $filename, string $lang, string $folder): bool => $text === 'synthesize' && $folder === 'audio/vocabularies')
            ->andReturn(['relative_path' => 'storage/audio/vocabularies/vocab_synthesize.mp3']);

        $response = $this->actingAs($admin)->from(route('admin.vocabularies.index'))->post(route('admin.vocabularies.bulk-action'), [
            'action' => 'generate_tts',
            'selected_ids' => [$vocabWithoutAudio->vocabulary_id, $vocabWithAudio->vocabulary_id],
        ]);

        $response->assertRedirect(route('admin.vocabularies.index'));
        $this->assertDatabaseHas('vocabularies', [
            'vocabulary_id' => $vocabWithoutAudio->vocabulary_id,
            'audio_url' => 'storage/audio/vocabularies/vocab_synthesize.mp3',
        ]);
        $this->assertDatabaseHas('vocabularies', [
            'vocabulary_id' => $vocabWithAudio->vocabulary_id,
            'audio_url' => 'storage/audio/vocabularies/existing.mp3',
        ]);
    }

    public function test_admin_bulk_delete_supports_filtered_select_all_scope(): void
    {
        $admin = User::factory()->admin()->create();
        $topicA = Topic::create(['user_id' => null, 'name' => 'Scope Topic A', 'description' => 'A']);
        $topicB = Topic::create(['user_id' => null, 'name' => 'Scope Topic B', 'description' => 'B']);

        $vA1 = Vocabulary::create(['topic_id' => $topicA->topic_id, 'word' => 'scope_a1', 'meaning_vi' => 'A1']);
        $vA2 = Vocabulary::create(['topic_id' => $topicA->topic_id, 'word' => 'scope_a2', 'meaning_vi' => 'A2']);
        $vB1 = Vocabulary::create(['topic_id' => $topicB->topic_id, 'word' => 'scope_b1', 'meaning_vi' => 'B1']);

        $response = $this->actingAs($admin)->from(route('admin.vocabularies.index'))->post(route('admin.vocabularies.bulk-action'), [
            'action' => 'delete',
            'select_all' => 1,
            'filter_topic_id' => (string) $topicA->topic_id,
        ]);

        $response->assertRedirect(route('admin.vocabularies.index'));
        $this->assertDatabaseMissing('vocabularies', ['vocabulary_id' => $vA1->vocabulary_id]);
        $this->assertDatabaseMissing('vocabularies', ['vocabulary_id' => $vA2->vocabulary_id]);
        $this->assertDatabaseHas('vocabularies', ['vocabulary_id' => $vB1->vocabulary_id]);
    }

    public function test_admin_vocabularies_index_passes_system_topics_only_and_renders_3d_modal(): void
    {
        $admin = User::factory()->admin()->create();
        $student = User::factory()->create();
        $systemTopic = Topic::create(['user_id' => null, 'name' => 'System Official Deck', 'description' => 'Sys']);
        Topic::create(['user_id' => $student->user_id, 'name' => 'Student Private Deck', 'description' => 'Priv']);

        Vocabulary::create(['topic_id' => $systemTopic->topic_id, 'word' => 'render_3d', 'meaning_vi' => 'Hiển thị 3D']);

        $response = $this->actingAs($admin)->get(route('admin.vocabularies.index'));
        $response->assertOk();
        $response->assertSee('System Official Deck');
        $response->assertDontSee('Student Private Deck');
        $response->assertSee('Tạo âm thanh');
        $response->assertSee('vcb-fc-stage-3d', false);
    }

    public function test_admin_import_reads_all_worksheets_from_multi_sheet_xlsx(): void
    {
        $admin = User::factory()->admin()->create();
        $topic = Topic::create([
            'user_id' => null,
            'name' => 'Multi-sheet XLSX Topic',
            'description' => 'Test multi sheet',
        ]);

        $tmpXlsx = tempnam(sys_get_temp_dir(), 'multisheet_').'.xlsx';
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($tmpXlsx, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true);

        $strings = [
            'Từ vựng',
            'Nghĩa',
            'sheet_one_a',
            'Nghĩa sheet 1A',
            'sheet_one_b',
            'Nghĩa sheet 1B',
            'sheet_two_a',
            'Nghĩa sheet 2A',
            'sheet_two_b',
            'Nghĩa sheet 2B',
        ];
        $sharedXml = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="10" uniqueCount="10">';
        foreach ($strings as $str) {
            $sharedXml .= '<si><t>'.htmlspecialchars($str, ENT_XML1).'</t></si>';
        }
        $sharedXml .= '</sst>';

        $sheet1Xml = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .'<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c></row>'
            .'<row r="2"><c r="A2" t="s"><v>2</v></c><c r="B2" t="s"><v>3</v></c></row>'
            .'<row r="3"><c r="A3" t="s"><v>4</v></c><c r="B3" t="s"><v>5</v></c></row>'
            .'</sheetData></worksheet>';

        $sheet2Xml = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .'<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c></row>'
            .'<row r="2"><c r="A2" t="s"><v>6</v></c><c r="B2" t="s"><v>7</v></c></row>'
            .'<row r="3"><c r="A3" t="s"><v>8</v></c><c r="B3" t="s"><v>9</v></c></row>'
            .'</sheetData></worksheet>';

        $zip->addFromString('xl/sharedStrings.xml', $sharedXml);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet1Xml);
        $zip->addFromString('xl/worksheets/sheet2.xml', $sheet2Xml);
        $zip->close();

        $file = new UploadedFile(
            $tmpXlsx,
            'multi_sheet_vocab.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $response = $this->actingAs($admin)->post(route('admin.vocabularies.import'), [
            'file' => $file,
            'topic_id' => $topic->topic_id,
            'use_staging_review' => 1,
        ]);

        @unlink($tmpXlsx);

        $response->assertRedirect();
        $redirectUrl = (string) $response->headers->get('Location');
        preg_match('/review\/([A-Za-z0-9_-]+)/', $redirectUrl, $matches);
        $batchId = $matches[1] ?? '';
        $this->assertNotEmpty($batchId);

        $stagingPath = storage_path("app/public/staging/vocab_{$batchId}/staging.json");
        $this->assertFileExists($stagingPath);
        $staging = json_decode((string) file_get_contents($stagingPath), true);
        $this->assertCount(4, $staging['items']);
        $words = array_column($staging['items'], 'word');
        $this->assertSame(['sheet_one_a', 'sheet_one_b', 'sheet_two_a', 'sheet_two_b'], $words);

        File::deleteDirectory(dirname($stagingPath));
    }

    public function test_admin_commit_import_handles_items_json_over_1500_vocabularies(): void
    {
        $admin = User::factory()->admin()->create();
        $topic = Topic::create([
            'user_id' => null,
            'name' => 'Bulk 1500+ JSON Topic',
            'description' => 'Test bypassing max_input_vars',
        ]);

        $batchId = 'test_bulk_1500';
        $stagingDir = storage_path("app/public/staging/vocab_{$batchId}");
        File::ensureDirectoryExists($stagingDir);
        file_put_contents($stagingDir.DIRECTORY_SEPARATOR.'staging.json', json_encode(['import_mode' => 'skip']));

        $items = [];
        for ($i = 1; $i <= 1550; $i++) {
            $items[] = [
                'word' => "bulk_word_{$i}",
                'ipa' => "/w{$i}/",
                'part_of_speech' => 'Noun',
                'level' => '650+',
                'meaning' => "Nghĩa số {$i}",
                'example_en' => "Example {$i}",
                'example_vi' => "Dịch {$i}",
                'topic_id' => $topic->topic_id,
            ];
        }

        $response = $this->actingAs($admin)->post(route('admin.vocabularies.import.commit', ['batchId' => $batchId]), [
            'items_json' => json_encode($items, JSON_UNESCAPED_UNICODE),
        ]);

        $response->assertRedirect(route('admin.vocabularies.index'));
        $this->assertSame(1550, Vocabulary::where('topic_id', $topic->topic_id)->count());
        $this->assertDatabaseHas('vocabularies', [
            'topic_id' => $topic->topic_id,
            'word' => 'bulk_word_1550',
            'meaning_vi' => 'Nghĩa số 1550',
        ]);
    }

    public function test_admin_import_deduplicates_identical_words_across_multi_sheet_xlsx(): void
    {
        $admin = User::factory()->admin()->create();
        $topic = Topic::create([
            'user_id' => null,
            'name' => 'Deduplicate XLSX Topic',
            'description' => 'Test intra-file dedup',
        ]);

        $tmpXlsx = tempnam(sys_get_temp_dir(), 'dedup_').'.xlsx';
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($tmpXlsx, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true);

        $strings = [
            'Từ vựng',
            'Nghĩa',
            'Phiên âm',
            'unique_one',
            'Nghĩa một',
            '/wʌn/',
            'shared_word',
            '',
            '',
            'Nghĩa đầy đủ từ sheet 2',
            '/ʃerd/',
            'unique_two',
            'Nghĩa hai',
        ];
        $sharedXml = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="13" uniqueCount="13">';
        foreach ($strings as $str) {
            $sharedXml .= '<si><t>'.htmlspecialchars($str, ENT_XML1).'</t></si>';
        }
        $sharedXml .= '</sst>';

        $sheet1Xml = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .'<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c></row>'
            .'<row r="2"><c r="A2" t="s"><v>3</v></c><c r="B2" t="s"><v>4</v></c><c r="C2" t="s"><v>5</v></c></row>'
            .'<row r="3"><c r="A3" t="s"><v>6</v></c><c r="B3" t="s"><v>7</v></c><c r="C3" t="s"><v>8</v></c></row>'
            .'</sheetData></worksheet>';

        $sheet2Xml = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .'<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c></row>'
            .'<row r="2"><c r="A2" t="s"><v>6</v></c><c r="B2" t="s"><v>9</v></c><c r="C2" t="s"><v>10</v></c></row>'
            .'<row r="3"><c r="A3" t="s"><v>11</v></c><c r="B3" t="s"><v>12</v></c><c r="C3" t="s"><v>8</v></c></row>'
            .'</sheetData></worksheet>';

        $zip->addFromString('xl/sharedStrings.xml', $sharedXml);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet1Xml);
        $zip->addFromString('xl/worksheets/sheet2.xml', $sheet2Xml);
        $zip->close();

        $file = new UploadedFile(
            $tmpXlsx,
            'dedup_vocab.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $response = $this->actingAs($admin)->post(route('admin.vocabularies.import'), [
            'file' => $file,
            'topic_id' => $topic->topic_id,
            'use_staging_review' => 1,
        ]);

        @unlink($tmpXlsx);

        $response->assertRedirect();
        preg_match('/review\/([A-Za-z0-9_-]+)/', (string) $response->headers->get('Location'), $matches);
        $batchId = $matches[1] ?? '';
        $this->assertNotEmpty($batchId);

        $stagingPath = storage_path("app/public/staging/vocab_{$batchId}/staging.json");
        $staging = json_decode((string) file_get_contents($stagingPath), true);

        $this->assertSame(1, $staging['deduplicated_in_file']);
        $this->assertCount(3, $staging['items']);
        $this->assertSame(['unique_one', 'shared_word', 'unique_two'], array_column($staging['items'], 'word'));
        $this->assertSame('Nghĩa đầy đủ từ sheet 2', $staging['items'][1]['meaning']);
        $this->assertSame('/ʃerd/', $staging['items'][1]['ipa']);

        $reviewResponse = $this->actingAs($admin)->get(route('admin.vocabularies.import.review', ['batchId' => $batchId]));
        $reviewResponse->assertOk();
        $reviewResponse->assertSee('Đã gộp 1 bản sao trùng trong file');
        $reviewResponse->assertSee('Xóa tất cả từ lỗi / thiếu nghĩa');
        $reviewResponse->assertSee('Đổi bộ thẻ (Topic) hàng loạt');

        File::deleteDirectory(dirname($stagingPath));
    }

    public function test_vocabulary_validation_trims_whitespace_validates_pos_ipa_maxlength_and_resolves_images(): void
    {
        $admin = User::factory()->admin()->create();
        $topic = Topic::create(['user_id' => null, 'name' => 'QA Validation Topic', 'description' => 'Test']);

        // 1. Whitespace-only word & meaning_vi rejected
        $wsResp = $this->actingAs($admin)->post(route('admin.vocabularies.store'), [
            'word' => '   ',
            'meaning_vi' => '   ',
            'topic_id' => $topic->topic_id,
        ]);
        $wsResp->assertSessionHasErrors(['word', 'meaning_vi']);

        // 2. Invalid part_of_speech, invalid pronunciation, and word > 150 chars rejected
        $invalidResp = $this->actingAs($admin)->post(route('admin.vocabularies.store'), [
            'word' => str_repeat('a', 151),
            'meaning_vi' => 'Nghĩa hợp lệ',
            'part_of_speech' => 'InvalidPOS_XYZ',
            'pronunciation' => '<script>alert(1)</script>',
            'topic_id' => $topic->topic_id,
        ]);
        $invalidResp->assertSessionHasErrors(['word', 'part_of_speech', 'pronunciation']);

        // 3. Storage relative image_url accepted & resolved cleanly via asset()
        $okResp = $this->actingAs($admin)->post(route('admin.vocabularies.store'), [
            'word' => '  revenue  ',
            'meaning_vi' => '  Doanh thu  ',
            'part_of_speech' => 'Noun (Danh từ)',
            'pronunciation' => '/ˈrev.ə.njuː/',
            'image_url' => 'storage/vocabularies/revenue.jpg',
            'topic_id' => $topic->topic_id,
        ]);
        $okResp->assertRedirect(route('admin.vocabularies.index'));

        $vocab = Vocabulary::where('word', 'revenue')->firstOrFail();
        $this->assertStringContainsString('/storage/vocabularies/revenue.jpg', (string) $vocab->resolved_image_url);

        // 4. Create form does not contain misleading 13-char prefill/counter
        $createPage = $this->actingAs($admin)->get(route('admin.vocabularies.create'));
        $createPage->assertOk();
        $createPage->assertSee('maxlength="150"', false);
        $createPage->assertDontSee('>13 ký tự<', false);

        // 5. Destroy topic with linked vocabularies is blocked; empty topic can be deleted
        $blockedDel = $this->actingAs($admin)->delete(route('admin.vocabularies.topics.destroy', $topic));
        $blockedDel->assertRedirect(route('admin.vocabularies.index'));
        $blockedDel->assertSessionHas('error');
        $this->assertDatabaseHas('topics', ['topic_id' => $topic->topic_id]);

        $vocab->delete();
        $allowedDel = $this->actingAs($admin)->delete(route('admin.vocabularies.topics.destroy', $topic));
        $allowedDel->assertRedirect(route('admin.vocabularies.index'));
        $this->assertDatabaseMissing('topics', ['topic_id' => $topic->topic_id]);
    }
}
