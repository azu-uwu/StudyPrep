<?php

namespace Tests\Feature\Admin;

use App\Models\AnswerOption;
use App\Models\ExamSection;
use App\Models\Question;
use App\Models\QuestionSet;
use App\Models\QuestionType;
use App\Models\Skill;
use App\Models\TestBlueprint;
use App\Models\TestForm;
use App\Models\User;
use App\Services\TestFormService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesStudyPrepSchema;
use Tests\TestCase;

class QuestionControllerTest extends TestCase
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
        $response = $this->get(route('admin.questions.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_student_cannot_access_question_bank(): void
    {
        $student = User::factory()->create(['role' => 'user']);

        $response = $this->actingAs($student)->get(route('admin.questions.index'));

        $response->assertForbidden();
    }

    public function test_admin_can_view_question_bank(): void
    {
        $admin = User::factory()->admin()->create();

        $skill = Skill::create(['skill_id' => 1, 'code' => 'LC', 'skill_name' => 'Listening']);
        $section = ExamSection::create(['section_id' => 1, 'skill_id' => 1, 'code' => 'PART1', 'name' => 'Part 1', 'sequence_no' => 1]);
        $type = QuestionType::create(['question_type_id' => 1, 'name' => 'Multiple Choice', 'response_mode' => 'SINGLE_CHOICE']);
        $questionSet = QuestionSet::create([
            'title' => 'Admin test set',
            'media_url' => 'https://example.test/question.png',
            'media_type' => 'image',
        ]);

        Question::create([
            'question_id' => 10892,
            'section_id' => 1,
            'question_type_id' => 1,
            'question_set_id' => $questionSet->question_set_id,
            'content' => 'Sample Question Content for TOEIC test',
            'difficulty' => 'MEDIUM',
            'points' => 1,
            'status' => 'ACTIVE',
        ]);
        AnswerOption::create([
            'question_id' => 10892,
            'label' => 'A',
            'content' => 'Sample option A',
            'is_correct' => true,
        ]);
        AnswerOption::create([
            'question_id' => 10892,
            'label' => 'B',
            'content' => 'Sample option B',
            'is_correct' => false,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.questions.index'));

        $response->assertOk();
        $response->assertViewIs('admin.questions.index');
        $response->assertSee('Kho Đề thi');
        $response->assertSee('Câu hỏi Chuẩn hóa');
        $response->assertSee('Tổng số câu hỏi');
        $response->assertSee('TOEIC Listening');
        $response->assertSee('TOEIC Speaking');
        $response->assertSee('Cần kiểm duyệt');
        $response->assertSee('Xuất Excel');
        $response->assertSee('Sample Question Content for TOEIC test');
        $response->assertSee('Sample option A');
        $response->assertSee('https://example.test/question.png');
    }

    public function test_admin_can_filter_archived_questions_by_part_and_skill(): void
    {
        $admin = User::factory()->admin()->create();
        Skill::create(['skill_id' => 1, 'code' => 'LC', 'skill_name' => 'Listening']);
        ExamSection::create([
            'section_id' => 1,
            'skill_id' => 1,
            'code' => 'PART5',
            'name' => 'Part 5',
            'sequence_no' => 5,
        ]);
        QuestionType::create([
            'question_type_id' => 1,
            'name' => 'Multiple Choice',
            'response_mode' => 'SINGLE_CHOICE',
        ]);

        Question::create([
            'section_id' => 1,
            'question_type_id' => 1,
            'content' => 'Archived filtered question',
            'difficulty' => 'MEDIUM',
            'status' => 'ARCHIVED',
        ]);
        Question::create([
            'section_id' => 1,
            'question_type_id' => 1,
            'content' => 'Active unfiltered question',
            'difficulty' => 'MEDIUM',
            'status' => 'ACTIVE',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.questions.index', [
            'skill' => 'LC',
            'part' => 'PART5',
            'status' => 'ARCHIVED',
        ]));

        $response->assertOk();
        $response->assertSee('Archived filtered question');
        $response->assertDontSee('Active unfiltered question');
    }

    public function test_admin_can_create_new_question(): void
    {
        $admin = User::factory()->admin()->create();

        $skill = Skill::create(['skill_id' => 2, 'code' => 'RC', 'skill_name' => 'Reading']);
        $section = ExamSection::create(['skill_id' => $skill->skill_id, 'code' => 'PART5', 'name' => 'Part 5', 'sequence_no' => 5]);
        $type = QuestionType::create(['name' => 'Multiple Choice', 'response_mode' => 'SINGLE_CHOICE']);

        $response = $this->actingAs($admin)->post(route('admin.questions.store'), [
            'content' => 'The manager requested that all employees submit their reports by Friday.',
            'section_id' => $section->section_id,
            'question_type_id' => $type->question_type_id,
            'difficulty' => 'MEDIUM',
            'points' => 1.00,
            'status' => 'ACTIVE',
            'explanation' => 'Kiểm tra cấu trúc câu subjunctive.',
            'opt_a' => 'submits',
            'opt_b' => 'submit',
            'opt_c' => 'submitted',
            'opt_d' => 'submitting',
            'correct_opt' => 'B',
        ]);

        $response->assertRedirect(route('admin.questions.index'));
        $this->assertDatabaseHas('questions', [
            'content' => 'The manager requested that all employees submit their reports by Friday.',
            'difficulty' => 'MEDIUM',
            'status' => 'ACTIVE',
        ]);
    }

    public function test_admin_can_update_question(): void
    {
        $admin = User::factory()->admin()->create();

        $skill = Skill::create(['skill_id' => 2, 'code' => 'RC', 'skill_name' => 'Reading']);
        $section = ExamSection::create(['skill_id' => $skill->skill_id, 'code' => 'PART5', 'name' => 'Part 5', 'sequence_no' => 5]);
        $type = QuestionType::create(['name' => 'Multiple Choice', 'response_mode' => 'SINGLE_CHOICE']);

        $question = Question::create([
            'section_id' => $section->section_id,
            'question_type_id' => $type->question_type_id,
            'content' => 'Nội dung câu hỏi cũ',
            'difficulty' => 'EASY',
            'points' => 1,
            'status' => 'ACTIVE',
        ]);

        $response = $this->actingAs($admin)->put(route('admin.questions.update', $question->question_id), [
            'content' => 'Nội dung câu hỏi mới đã sửa',
            'section_id' => $section->section_id,
            'difficulty' => 'HARD',
            'status' => 'ACTIVE',
        ]);

        $response->assertRedirect(route('admin.questions.index'));
        $this->assertEquals('Nội dung câu hỏi mới đã sửa', $question->fresh()->content);
        $this->assertEquals('HARD', $question->fresh()->difficulty);
    }

    public function test_admin_can_toggle_question_status(): void
    {
        $admin = User::factory()->admin()->create();

        $skill = Skill::create(['skill_id' => 2, 'code' => 'RC', 'skill_name' => 'Reading']);
        $section = ExamSection::create(['section_id' => 5, 'skill_id' => 2, 'code' => 'PART5', 'name' => 'Part 5', 'sequence_no' => 5]);
        $type = QuestionType::create(['question_type_id' => 1, 'name' => 'Multiple Choice', 'response_mode' => 'SINGLE_CHOICE']);

        $question = Question::create([
            'section_id' => 5,
            'question_type_id' => 1,
            'content' => 'Nội dung kiểm tra duyệt',
            'difficulty' => 'EASY',
            'points' => 1,
            'status' => 'PENDING',
        ]);

        $response = $this->actingAs($admin)->patch(route('admin.questions.toggle-status', $question->question_id), [
            'status' => 'ACTIVE',
        ]);

        $response->assertRedirect();
        $this->assertEquals('ACTIVE', $question->fresh()->status);
    }

    public function test_admin_can_delete_question(): void
    {
        $admin = User::factory()->admin()->create();

        $skill = Skill::create(['skill_id' => 2, 'code' => 'RC', 'skill_name' => 'Reading']);
        $section = ExamSection::create(['section_id' => 5, 'skill_id' => 2, 'code' => 'PART5', 'name' => 'Part 5', 'sequence_no' => 5]);
        $type = QuestionType::create(['question_type_id' => 1, 'name' => 'Multiple Choice', 'response_mode' => 'SINGLE_CHOICE']);

        $question = Question::create([
            'section_id' => 5,
            'question_type_id' => 1,
            'content' => 'Câu hỏi cần xóa',
            'difficulty' => 'EASY',
            'points' => 1,
            'status' => 'ACTIVE',
        ]);

        $response = $this->actingAs($admin)->delete(route('admin.questions.destroy', $question->question_id));

        $response->assertRedirect(route('admin.questions.index'));
        $this->assertDatabaseMissing('questions', ['question_id' => $question->question_id]);
    }

    public function test_admin_can_export_questions_to_csv(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('admin.questions.export'));

        $response->assertOk();
        $this->assertTrue(str_contains((string) $response->headers->get('Content-Disposition'), 'ngan_hang_cau_hoi_studyprep_'));
    }

    public function test_admin_can_view_create_question_page(): void
    {
        $admin = User::factory()->admin()->create();

        $skill = Skill::create(['skill_id' => 2, 'code' => 'RC', 'skill_name' => 'Reading']);
        ExamSection::create(['section_id' => 5, 'skill_id' => $skill->skill_id, 'code' => 'PART5', 'name' => 'Part 5', 'sequence_no' => 5]);
        QuestionType::create(['question_type_id' => 1, 'name' => 'Multiple Choice', 'response_mode' => 'SINGLE_CHOICE']);

        $response = $this->actingAs($admin)->get(route('admin.questions.create'));

        $response->assertOk();
        $response->assertViewIs('admin.questions.create');
        $response->assertSee('Thêm câu hỏi TOEIC mới');
        $response->assertSee('Cấu hình thông tin danh mục & Chuẩn kiểm định', false);
        $response->assertSee('Mô phỏng giao diện học viên');
        $response->assertSee('Lưu & Xuất bản câu hỏi', false);
    }

    public function test_admin_can_save_draft_question(): void
    {
        $admin = User::factory()->admin()->create();

        $skill = Skill::create(['skill_id' => 2, 'code' => 'RC', 'skill_name' => 'Reading']);
        $section = ExamSection::create(['section_id' => 5, 'skill_id' => $skill->skill_id, 'code' => 'PART5', 'name' => 'Part 5', 'sequence_no' => 5]);
        $type = QuestionType::create(['question_type_id' => 1, 'name' => 'Multiple Choice', 'response_mode' => 'SINGLE_CHOICE']);

        $response = $this->actingAs($admin)->post(route('admin.questions.store'), [
            'content' => 'Because the recent marketing campaign was extraordinarily -------, the board approved...',
            'section_id' => $section->section_id,
            'question_type_id' => $type->question_type_id,
            'action_type' => 'draft',
            'opt_a' => 'success',
            'opt_b' => 'successful',
            'opt_c' => 'successfully',
            'opt_d' => 'succeed',
            'correct_option' => 'B',
        ]);

        $response->assertRedirect(route('admin.questions.index'));
        $this->assertDatabaseHas('questions', [
            'status' => 'DRAFT',
        ]);
        $this->assertDatabaseHas('answer_option', [
            'label' => 'B',
            'content' => 'successful',
            'is_correct' => 1,
        ]);
    }

    public function test_admin_can_view_create_question_group_page(): void
    {
        $admin = User::factory()->admin()->create();

        $skill = Skill::create(['skill_id' => 2, 'code' => 'RC', 'skill_name' => 'Reading']);
        ExamSection::create(['section_id' => 7, 'skill_id' => $skill->skill_id, 'code' => 'PART7', 'name' => 'Part 7', 'sequence_no' => 7]);

        $response = $this->actingAs($admin)->get(route('admin.questions.group.create'));

        $response->assertOk();
        $response->assertViewIs('admin.questions.create-group');
        $response->assertSee('Tạo nhóm câu hỏi TOEIC');
        $response->assertSee('#GRP-2025-RC07-M2');
        $response->assertSee('Phân loại & Ngữ cảnh nhóm câu hỏi', false);
        $response->assertSee('Dữ liệu ngữ cảnh dùng chung (Stimulus)', false);
        $response->assertSee('Danh sách 5 câu hỏi con', false);
    }

    public function test_admin_can_store_question_group_with_sub_questions(): void
    {
        $admin = User::factory()->admin()->create();

        $skill = Skill::create(['skill_id' => 2, 'code' => 'RC', 'skill_name' => 'Reading']);
        $section = ExamSection::create(['section_id' => 7, 'skill_id' => $skill->skill_id, 'code' => 'PART7', 'name' => 'Part 7', 'sequence_no' => 7]);
        QuestionType::create(['question_type_id' => 1, 'name' => 'Multiple Choice', 'response_mode' => 'SINGLE_CHOICE']);

        $response = $this->actingAs($admin)->post(route('admin.questions.group.store'), [
            'group_title' => 'Thông báo tuyển dụng & Email trao đổi lịch phỏng vấn',
            'section_id' => $section->section_id,
            'test_pack' => 'ETS TOEIC 2024 - Test 03 #02',
            'passage_1_title' => 'BrightTech Solutions - Senior Frontend Developer Opening',
            'passage_1_content' => 'BrightTech Solutions is seeking an accomplished Senior Frontend Developer...',
            'passage_2_from' => 'Clara Sanders <c.sanders@techmail.org>',
            'passage_2_to' => 'BrightTech HR Department <hr@brighttech-solutions.com>',
            'passage_2_content' => 'Dear Hiring Committee: Thank you for reviewing my credentials...',
            'action_type' => 'publish',
        ]);

        $response->assertRedirect(route('admin.questions.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('question_set', [
            'title' => 'Thông báo tuyển dụng & Email trao đổi lịch phỏng vấn',
        ]);

        $this->assertDatabaseHas('questions', [
            'section_id' => $section->section_id,
            'status' => 'ACTIVE',
        ]);

        $this->assertDatabaseHas('answer_option', [
            'content' => 'It is actively expanding its engineering staff.',
            'is_correct' => 1,
        ]);
    }

    public function test_admin_can_assign_questions_from_bank_to_test_and_avoid_duplicates(): void
    {
        if (! Schema::hasTable('test_form_question')) {
            Schema::create('test_form_question', function (Blueprint $table): void {
                $table->unsignedBigInteger('test_form_id');
                $table->unsignedBigInteger('question_id');
                $table->integer('sequence_no');
                $table->decimal('point', 6, 2)->default(1);
                $table->primary(['test_form_id', 'question_id']);
            });
        }

        $admin = User::factory()->admin()->create();
        $skill = Skill::create(['skill_id' => 2, 'code' => 'RC', 'skill_name' => 'Reading']);
        $section = ExamSection::create(['section_id' => 5, 'skill_id' => $skill->skill_id, 'code' => 'PART5', 'name' => 'Part 5', 'sequence_no' => 5]);
        QuestionType::create(['question_type_id' => 1, 'name' => 'Multiple Choice', 'response_mode' => 'SINGLE_CHOICE']);

        $blueprint = TestBlueprint::create([
            'name' => 'TOEIC Listening & Reading (Full Test)',
            'exam_type' => 'TOEIC_LR',
            'total_time' => 120,
            'status' => 'ACTIVE',
        ]);
        $testForm = TestForm::create([
            'blueprint_id' => $blueprint->blueprint_id,
            'title' => 'ETS Official Test 10',
        ]);

        $q1 = Question::create([
            'section_id' => $section->section_id,
            'question_type_id' => 1,
            'content' => 'Question 1 to attach',
            'difficulty' => 'EASY',
            'status' => 'ACTIVE',
        ]);
        $q2 = Question::create([
            'section_id' => $section->section_id,
            'question_type_id' => 1,
            'content' => 'Question 2 to attach',
            'difficulty' => 'MEDIUM',
            'status' => 'ACTIVE',
        ]);

        // Gắn lần 1 từ Ngân hàng câu hỏi
        $response = $this->actingAs($admin)->post(route('admin.questions.bulk-action'), [
            'action' => 'assign',
            'test_id' => $testForm->test_form_id,
            'question_ids' => [$q1->question_id, $q2->question_id],
        ]);

        $response->assertRedirect();
        $this->assertEquals(2, $testForm->questions()->count());

        // Gắn lần 2 trùng lặp câu q1 -> không bị lỗi duplicate PK và giữ nguyên 2 câu
        $this->actingAs($admin)->post(route('admin.tests.questions.attach', $testForm->test_form_id), [
            'question_ids' => [$q1->question_id],
        ]);

        $this->assertEquals(2, $testForm->questions()->count());
    }

    public function test_question_set_resolved_media_url_normalizes_legacy_and_relative_paths(): void
    {
        $legacy = new QuestionSet(['media_url' => '/storage/questions/imported/old/image7.png']);
        $relative = new QuestionSet(['media_url' => 'storage/questions/imported/new/image8.png']);
        $external = new QuestionSet(['media_url' => 'https://cdn.example.com/a.png']);

        $this->assertEquals(asset('storage/questions/imported/old/image7.png'), $legacy->resolved_media_url);
        $this->assertEquals(asset('storage/questions/imported/new/image8.png'), $relative->resolved_media_url);
        $this->assertEquals('https://cdn.example.com/a.png', $external->resolved_media_url);
    }

    public function test_store_supports_part2_three_options_and_speaking_without_mcq_and_auto_attaches_to_test(): void
    {
        if (! Schema::hasTable('test_form_question')) {
            Schema::create('test_form_question', function (Blueprint $table): void {
                $table->unsignedBigInteger('test_form_id');
                $table->unsignedBigInteger('question_id');
                $table->integer('sequence_no');
                $table->decimal('point', 6, 2)->default(1);
                $table->primary(['test_form_id', 'question_id']);
            });
        }

        $admin = User::factory()->admin()->create();
        app(TestFormService::class)->ensureStandardSectionsExist();
        QuestionType::create(['question_type_id' => 1, 'name' => 'Multiple Choice', 'response_mode' => 'SINGLE_CHOICE']);

        // 1. Part 2: chỉ cần 3 phương án A, B, C (ẩn D) + lưu transcript vào QuestionSet
        $part2 = ExamSection::where('code', 'PART2')->firstOrFail();
        $respP2 = $this->actingAs($admin)->post(route('admin.questions.store'), [
            'section_id' => $part2->section_id,
            'content' => 'Where is the quarterly meeting being held?',
            'transcript' => 'Where is the quarterly meeting being held? A. In Room 202. B. At 3 PM. C. Yes, I did.',
            'opt_a' => 'In Room 202.',
            'opt_b' => 'At 3 PM.',
            'opt_c' => 'Yes, I did.',
            'correct_option' => 'A',
        ]);
        $respP2->assertRedirect(route('admin.questions.index'));

        $p2Question = Question::where('content', 'Where is the quarterly meeting being held?')->with(['options', 'questionSet'])->firstOrFail();
        $this->assertCount(3, $p2Question->options);
        $this->assertNotNull($p2Question->questionSet);
        $this->assertEquals('AUDIO', $p2Question->questionSet->media_type);

        // 2. Speaking Part 1 gắn trực tiếp vào đề TOEIC_SPEAKING (không cần phương án A-D)
        $spk1 = ExamSection::where('code', 'SPK_T1')->firstOrFail();
        $spkTest = app(TestFormService::class)->create([
            'title' => 'Speaking Auto Attach Test',
            'exam_type' => TestForm::EXAM_TYPE_SPEAKING,
        ]);

        // Mở form /admin/questions/create?test_id=... -> tự động lọc đúng các Part của đề Speaking
        $createPage = $this->actingAs($admin)->get(route('admin.questions.create', ['test_id' => $spkTest->test_form_id]));
        $createPage->assertOk();
        $createPage->assertSee('Speaking Auto Attach Test');
        $createPage->assertSee('data-code="SPK_T1"', false);
        $createPage->assertDontSee('data-code="PART5"', false);

        $respSpk = $this->actingAs($admin)->post(route('admin.questions.store'), [
            'test_id' => $spkTest->test_form_id,
            'section_id' => $spk1->section_id,
            'content' => 'Read the airport announcement aloud clearly.',
            'stimulus_text' => 'Welcome aboard Flight 408 bound for Seattle.',
            'explanation' => 'Focus on clear consonant endings.',
        ]);
        $respSpk->assertRedirect(route('admin.tests.show', $spkTest->test_form_id));
        $this->assertEquals(1, $spkTest->questions()->count());

        $spkQ = $spkTest->questions()->with(['options', 'questionSet'])->firstOrFail();
        $this->assertCount(0, $spkQ->options);
        $this->assertEquals('Welcome aboard Flight 408 bound for Seattle.', $spkQ->questionSet->stimulus_text);
    }

    public function test_question_preview_payload_includes_sibling_group_questions_and_ets_timing(): void
    {
        app(TestFormService::class)->ensureStandardSectionsExist();
        QuestionType::create(['question_type_id' => 1, 'name' => 'Multiple Choice', 'response_mode' => 'SINGLE_CHOICE']);

        $part3 = ExamSection::where('code', 'PART3')->firstOrFail();
        $spk2 = ExamSection::where('code', 'SPK_T2')->firstOrFail();

        $set = QuestionSet::create([
            'title' => 'Part 3 Group',
            'transcript' => 'M: Where is the invoice? W: On your desk.',
            'media_url' => 'storage/questions/imported/demo/chart.png',
            'media_type' => 'IMAGE',
        ]);

        $q1 = Question::create([
            'section_id' => $part3->section_id,
            'question_type_id' => 1,
            'question_set_id' => $set->question_set_id,
            'content' => 'What is the man looking for?',
            'difficulty' => 'MEDIUM',
            'status' => 'ACTIVE',
        ]);
        $q2 = Question::create([
            'section_id' => $part3->section_id,
            'question_type_id' => 1,
            'question_set_id' => $set->question_set_id,
            'content' => 'Where is the document located?',
            'difficulty' => 'MEDIUM',
            'status' => 'ACTIVE',
        ]);
        AnswerOption::create(['question_id' => $q1->question_id, 'label' => 'A', 'content' => 'An invoice', 'is_correct' => true]);
        AnswerOption::create(['question_id' => $q2->question_id, 'label' => 'B', 'content' => 'On a desk', 'is_correct' => true]);

        $loadedQ1 = Question::with(['section.skill', 'options', 'questionSet.questions.options'])->findOrFail($q1->question_id);
        $payload = $loadedQ1->toPreviewPayload();

        $this->assertEquals('listening', $payload['skill_key']);
        $this->assertEquals(2, $payload['group_count']);
        $this->assertCount(2, $payload['question_set']['questions']);
        $this->assertTrue($payload['question_set']['is_image']);
        $this->assertEquals('What is the man looking for?', $payload['question_set']['questions'][0]['content']);
        $this->assertEquals('Where is the document located?', $payload['question_set']['questions'][1]['content']);

        $spkQ = Question::create([
            'section_id' => $spk2->section_id,
            'question_type_id' => 1,
            'content' => 'Describe this picture.',
            'explanation' => 'Sample answer text.',
            'difficulty' => 'MEDIUM',
            'status' => 'ACTIVE',
        ]);
        $spkPayload = Question::with(['section.skill', 'options'])->findOrFail($spkQ->question_id)->toPreviewPayload();

        $this->assertEquals('speaking', $spkPayload['skill_key']);
        $this->assertEquals('SPK Task 2', $spkPayload['part_badge']);
        $this->assertEquals('45 giây', $spkPayload['ets_timing']['prep']);
        $this->assertEquals('30 giây', $spkPayload['ets_timing']['response']);
    }

    public function test_bulk_action_select_all_applies_to_all_matching_questions_beyond_page_limit(): void
    {
        $admin = User::factory()->admin()->create();
        app(TestFormService::class)->ensureStandardSectionsExist();
        QuestionType::create(['question_type_id' => 1, 'name' => 'Multiple Choice', 'response_mode' => 'SINGLE_CHOICE']);

        $part1 = ExamSection::where('code', 'PART1')->firstOrFail();
        $part5 = ExamSection::where('code', 'PART5')->firstOrFail();

        // Tạo 15 câu Part 5 và 10 câu Part 1 (tổng 25 câu, vượt giới hạn mặc định 10 câu/trang)
        for ($i = 1; $i <= 15; $i++) {
            Question::create([
                'section_id' => $part5->section_id,
                'question_type_id' => 1,
                'content' => "Part 5 bulk question #{$i}",
                'difficulty' => 'MEDIUM',
                'status' => 'DRAFT',
            ]);
        }

        for ($i = 1; $i <= 10; $i++) {
            Question::create([
                'section_id' => $part1->section_id,
                'question_type_id' => 1,
                'content' => "Part 1 bulk question #{$i}",
                'difficulty' => 'EASY',
                'status' => 'DRAFT',
            ]);
        }

        // 1. Chọn tất cả (không lọc) -> Phê duyệt cả 25 câu, không bị giới hạn 10 câu
        $approveResponse = $this->actingAs($admin)->post(route('admin.questions.bulk-action'), [
            'action' => 'approve',
            'select_all' => '1',
            'filter_search' => '',
            'filter_skill' => 'all',
            'filter_part' => 'all',
            'filter_difficulty' => 'all',
            'filter_status' => 'all',
            'filter_tag' => 'all',
        ]);

        $approveResponse->assertRedirect(route('admin.questions.index'));
        $this->assertEquals(25, Question::where('status', 'ACTIVE')->count());

        // 2. Chọn tất cả theo bộ lọc Part 5 -> Xóa sạch cả 15 câu Part 5, giữ nguyên 10 câu Part 1
        $deleteResponse = $this->actingAs($admin)->post(route('admin.questions.bulk-action'), [
            'action' => 'delete',
            'select_all' => '1',
            'filter_search' => '',
            'filter_skill' => 'all',
            'filter_part' => 'PART5',
            'filter_difficulty' => 'all',
            'filter_status' => 'all',
            'filter_tag' => 'all',
        ]);

        $deleteResponse->assertRedirect(route('admin.questions.index'));
        $this->assertEquals(0, Question::where('section_id', $part5->section_id)->count());
        $this->assertEquals(10, Question::where('section_id', $part1->section_id)->count());
    }

    public function test_question_bank_shows_real_stats_and_filters_four_skills_independently(): void
    {
        $admin = User::factory()->admin()->create();
        app(TestFormService::class)->ensureStandardSectionsExist();
        QuestionType::create(['question_type_id' => 1, 'name' => 'Multiple Choice', 'response_mode' => 'SINGLE_CHOICE']);

        $spk1 = ExamSection::where('code', 'SPK_T1')->firstOrFail();
        $wrt1 = ExamSection::where('code', 'WRITING_T1')->firstOrFail();

        Question::create([
            'section_id' => $spk1->section_id,
            'question_type_id' => 1,
            'content' => 'Speaking unique prompt alpha',
            'difficulty' => 'UNSET',
            'status' => 'DRAFT',
        ]);
        Question::create([
            'section_id' => $wrt1->section_id,
            'question_type_id' => 1,
            'content' => 'Writing unique prompt beta',
            'difficulty' => 'UNSET',
            'status' => 'ACTIVE',
        ]);

        // Mặc định không filter -> hiển thị cả DRAFT & ACTIVE, không còn số liệu giả
        $indexRes = $this->actingAs($admin)->get(route('admin.questions.index'));
        $indexRes->assertOk();
        $indexRes->assertSee('Speaking unique prompt alpha');
        $indexRes->assertSee('Writing unique prompt beta');
        $indexRes->assertSee('Không có câu hỏi báo lỗi');
        $indexRes->assertDontSee('32 phản hồi');
        $indexRes->assertDontSee('8,210 audio');

        // Lọc riêng Speaking
        $spkRes = $this->actingAs($admin)->get(route('admin.questions.index', ['skill' => 'SPK']));
        $spkRes->assertOk();
        $spkRes->assertSee('Speaking unique prompt alpha');
        $spkRes->assertDontSee('Writing unique prompt beta');

        // Lọc riêng Writing
        $wrtRes = $this->actingAs($admin)->get(route('admin.questions.index', ['skill' => 'WRT']));
        $wrtRes->assertOk();
        $wrtRes->assertSee('Writing unique prompt beta');
        $wrtRes->assertDontSee('Speaking unique prompt alpha');
    }

    public function test_question_type_auto_resolves_per_skill_and_assign_auto_activates_draft_or_returns_error_on_mismatch(): void
    {
        if (! Schema::hasTable('test_form_question')) {
            Schema::create('test_form_question', function (Blueprint $table): void {
                $table->unsignedBigInteger('test_form_id');
                $table->unsignedBigInteger('question_id');
                $table->integer('sequence_no');
                $table->decimal('point', 6, 2)->default(1);
                $table->primary(['test_form_id', 'question_id']);
            });
        }

        $admin = User::factory()->admin()->create();
        app(TestFormService::class)->ensureStandardSectionsExist();
        QuestionType::create(['question_type_id' => 1, 'name' => 'Multiple Choice', 'response_mode' => 'SINGLE_CHOICE']);

        // 1. Tạo câu Writing & Speaking -> tự động map đúng question_type_id (không phải Multiple Choice)
        $wrt1 = ExamSection::where('code', 'WRITING_T1')->firstOrFail();
        $spk1 = ExamSection::where('code', 'SPK_T1')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.questions.store'), [
            'section_id' => $wrt1->section_id,
            'content' => 'Write a sentence using coffee / morning.',
            'action_type' => 'draft',
        ])->assertRedirect(route('admin.questions.index'));

        $this->actingAs($admin)->post(route('admin.questions.store'), [
            'section_id' => $spk1->section_id,
            'content' => 'Read the museum announcement aloud.',
            'action_type' => 'draft',
        ])->assertRedirect(route('admin.questions.index'));

        $wrtQ = Question::with('questionType')->where('section_id', $wrt1->section_id)->firstOrFail();
        $spkQ = Question::with('questionType')->where('section_id', $spk1->section_id)->firstOrFail();

        $this->assertEquals('Written Response', $wrtQ->questionType->name);
        $this->assertEquals('Speaking Response', $spkQ->questionType->name);
        $this->assertEquals('DRAFT', $wrtQ->status);

        // 2. Tạo đề TOEIC Writing
        $wrtTest = app(TestFormService::class)->create([
            'title' => 'TOEIC Writing Sync Test',
            'exam_type' => TestForm::EXAM_TYPE_WRITING,
        ]);

        // Gắn câu Speaking vào đề Writing -> phải báo lỗi (session error), giữ nguyên URL bộ lọc
        $filterUrl = route('admin.questions.index', ['skill' => 'SPK', 'status' => 'DRAFT']);
        $mismatchRes = $this->actingAs($admin)->from($filterUrl)->post(route('admin.questions.bulk-action'), [
            'action' => 'assign',
            'test_id' => $wrtTest->test_form_id,
            'question_ids' => [$spkQ->question_id],
            'auto_activate_drafts' => '1',
        ]);
        $mismatchRes->assertRedirect($filterUrl);
        $mismatchRes->assertSessionHas('error');

        // Gắn câu Writing DRAFT vào đề Writing -> thành công & tự động duyệt sang ACTIVE
        $wrtFilterUrl = route('admin.questions.index', ['skill' => 'WRT']);
        $okRes = $this->actingAs($admin)->from($wrtFilterUrl)->post(route('admin.questions.bulk-action'), [
            'action' => 'assign',
            'test_id' => $wrtTest->test_form_id,
            'question_ids' => [$wrtQ->question_id],
            'auto_activate_drafts' => '1',
        ]);
        $okRes->assertRedirect($wrtFilterUrl);
        $okRes->assertSessionHas('success');
        $this->assertEquals('ACTIVE', $wrtQ->fresh()->status);
        $this->assertEquals(1, $wrtTest->questions()->count());
    }

    public function test_admin_can_search_questions_by_transcript(): void
    {
        $admin = User::factory()->admin()->create();
        $skill = Skill::create(['skill_id' => 1, 'code' => 'LC', 'skill_name' => 'Listening']);
        $section = ExamSection::create(['section_id' => 3, 'skill_id' => $skill->skill_id, 'code' => 'PART3', 'name' => 'Part 3', 'sequence_no' => 3]);
        QuestionType::create(['question_type_id' => 3, 'name' => 'Audio Listening', 'response_mode' => 'SINGLE_CHOICE']);

        $qSet = QuestionSet::create([
            'title' => 'Office Printer Conversation',
            'transcript' => 'W: Excuse me, the quarterly budget binder is missing from room 402.',
            'media_type' => 'AUDIO',
        ]);

        Question::create([
            'section_id' => $section->section_id,
            'question_type_id' => 3,
            'question_set_id' => $qSet->question_set_id,
            'content' => 'What are the speakers discussing?',
            'difficulty' => 'MEDIUM',
            'points' => 1.0,
            'status' => 'ACTIVE',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.questions.index', [
            'search' => 'quarterly budget binder',
        ]));

        $response->assertOk();
        $response->assertSee('What are the speakers discussing?');
        $response->assertDontSee('Bộ lọc nâng cao');
    }

    public function test_question_validation_boundaries_media_limits_type_mapping_multidimensional_search_and_bom_csv(): void
    {
        Storage::fake('public');
        $admin = User::factory()->admin()->create();
        $lcSkill = Skill::create(['skill_id' => 1, 'code' => 'LC', 'skill_name' => 'Listening']);
        $rcSkill = Skill::create(['skill_id' => 2, 'code' => 'RC', 'skill_name' => 'Reading']);
        $spkSkill = Skill::create(['skill_id' => 3, 'code' => 'SPK', 'skill_name' => 'Speaking']);

        $part2Sec = ExamSection::create(['section_id' => 2, 'skill_id' => $lcSkill->skill_id, 'code' => 'PART2', 'name' => 'Question-Response', 'sequence_no' => 2]);
        $part5Sec = ExamSection::create(['section_id' => 5, 'skill_id' => $rcSkill->skill_id, 'code' => 'PART5', 'name' => 'Incomplete Sentences', 'sequence_no' => 5]);
        $spkSec = ExamSection::create(['section_id' => 11, 'skill_id' => $spkSkill->skill_id, 'code' => 'SPK_T1', 'name' => 'Read Aloud', 'sequence_no' => 11]);

        // 1. Kiểm tra tự động ánh xạ question_type_id theo Part (resolveQuestionTypeIdForPart)
        $part5TypeId = Question::resolveQuestionTypeIdForPart('PART5');
        $spkTypeId = Question::resolveQuestionTypeIdForPart('SPK_T1');
        $wrtTypeId = Question::resolveQuestionTypeIdForPart('WRITING_T3');
        $this->assertGreaterThan(0, $part5TypeId);
        $this->assertGreaterThan(0, $spkTypeId);
        $this->assertNotSame($part5TypeId, $spkTypeId);
        $this->assertNotSame($part5TypeId, $wrtTypeId);

        // 2. Validation biên: thiếu nội dung, thiếu đáp án A/B/C/D ở Part 5
        $missingFieldsResp = $this->actingAs($admin)->post(route('admin.questions.store'), [
            'section_id' => $part5Sec->section_id,
            'content' => '',
        ]);
        $missingFieldsResp->assertSessionHasErrors(['content', 'opt_a', 'opt_b', 'opt_c', 'opt_d']);

        // Validation biên: upload ảnh > 5MB (5200 KB), audio > 15MB (15500 KB) và sai MIME
        $oversizedImage = UploadedFile::fake()->image('huge.png')->size(5200);
        $oversizedAudio = UploadedFile::fake()->create('huge.mp3', 15500, 'audio/mpeg');
        $oversizedResp = $this->actingAs($admin)->post(route('admin.questions.store'), [
            'section_id' => $spkSec->section_id,
            'content' => 'Read the announcement aloud.',
            'image_file' => $oversizedImage,
            'audio_file' => $oversizedAudio,
        ]);
        $oversizedResp->assertSessionHasErrors(['image_file', 'audio_file']);

        $wrongMimeResp = $this->actingAs($admin)->post(route('admin.questions.store'), [
            'section_id' => $spkSec->section_id,
            'content' => 'Read the announcement aloud.',
            'image_file' => UploadedFile::fake()->create('malware.pdf', 100, 'application/pdf'),
            'audio_file' => UploadedFile::fake()->create('script.exe', 100, 'application/x-msdownload'),
        ]);
        $wrongMimeResp->assertSessionHasErrors(['image_file', 'audio_file']);

        // 3. Tìm kiếm đa chiều (#Q-ID, content, explanation, question_set.transcript) & giữ query string khi phân trang
        $qSet = QuestionSet::query()->create([
            'title' => 'Part 2 Audio Set',
            'transcript' => 'UNIQUE_TRANSCRIPT_TOKEN_98765',
            'media_type' => 'AUDIO',
        ]);
        $targetQ = Question::query()->create([
            'section_id' => $part2Sec->section_id,
            'question_set_id' => $qSet->question_set_id,
            'question_type_id' => $part5TypeId,
            'content' => 'Where did you park the delivery van?',
            'explanation' => 'UNIQUE_EXPLANATION_TOKEN_54321',
            'difficulty' => 'HARD',
            'status' => 'ACTIVE',
            'created_at' => now(),
        ]);

        // Tìm theo #Q-ID
        $byIdResp = $this->actingAs($admin)->get(route('admin.questions.index', ['search' => '#Q-'.$targetQ->question_id]));
        $byIdResp->assertOk()->assertSee('Where did you park the delivery van?');

        // Tìm theo explanation
        $byExpResp = $this->actingAs($admin)->get(route('admin.questions.index', ['search' => 'UNIQUE_EXPLANATION_TOKEN_54321']));
        $byExpResp->assertOk()->assertSee('Where did you park the delivery van?');

        // Tìm xuyên bảng question_set.transcript + kết hợp 5 bộ lọc + phân trang giữ query string
        for ($i = 1; $i <= 11; $i++) {
            Question::query()->create([
                'section_id' => $part2Sec->section_id,
                'question_set_id' => $qSet->question_set_id,
                'question_type_id' => $part5TypeId,
                'content' => "Filtered Pagination Question {$i}",
                'difficulty' => 'HARD',
                'status' => 'ACTIVE',
                'created_at' => now(),
            ]);
        }

        $comboResp = $this->actingAs($admin)->get(route('admin.questions.index', [
            'search' => 'UNIQUE_TRANSCRIPT_TOKEN_98765',
            'skill' => 'LC',
            'part' => 'PART2',
            'difficulty' => 'HARD',
            'status' => 'ACTIVE',
        ]));
        $comboResp->assertOk();
        $this->assertStringContainsString('search=UNIQUE_TRANSCRIPT_TOKEN_98765', $comboResp->getContent());
        $this->assertStringContainsString('difficulty=HARD', $comboResp->getContent());

        // 4. Export CSV bắt đầu bằng UTF-8 BOM (\xEF\xBB\xBF)
        $csvResp = $this->actingAs($admin)->get(route('admin.questions.export'));
        $csvResp->assertOk();
        $csvContent = $csvResp->streamedContent();
        $this->assertTrue(str_starts_with($csvContent, "\xEF\xBB\xBF"));
    }

    public function test_questions_index_shows_separate_listening_reading_counts_and_filters_by_test_form(): void
    {
        if (! Schema::hasTable('test_form_question')) {
            Schema::create('test_form_question', function (Blueprint $table): void {
                $table->unsignedBigInteger('test_form_id');
                $table->unsignedBigInteger('question_id');
                $table->integer('sequence_no');
                $table->decimal('point', 6, 2)->default(1);
                $table->primary(['test_form_id', 'question_id']);
            });
        }

        $admin = User::factory()->admin()->create();
        $lcSkill = Skill::create(['skill_id' => 1, 'code' => 'LC', 'skill_name' => 'Listening']);
        $rcSkill = Skill::create(['skill_id' => 2, 'code' => 'RC', 'skill_name' => 'Reading']);
        $part1 = ExamSection::create(['section_id' => 1, 'skill_id' => $lcSkill->skill_id, 'code' => 'PART1', 'name' => 'Part 1', 'sequence_no' => 1]);
        $part5 = ExamSection::create(['section_id' => 5, 'skill_id' => $rcSkill->skill_id, 'code' => 'PART5', 'name' => 'Part 5', 'sequence_no' => 5]);
        $qType = QuestionType::create(['question_type_id' => 1, 'name' => 'MCQ', 'response_mode' => 'SINGLE_CHOICE']);

        $bp = TestBlueprint::create(['blueprint_id' => 1, 'name' => 'TOEIC LR', 'exam_type' => 'TOEIC_LR', 'status' => 'ACTIVE']);
        $testA = TestForm::create(['blueprint_id' => $bp->blueprint_id, 'title' => 'ETS Filter Test A']);

        $qL1 = Question::create(['section_id' => $part1->section_id, 'question_type_id' => $qType->question_type_id, 'content' => 'Listening Q1', 'difficulty' => 'EASY', 'status' => 'ACTIVE', 'created_at' => now()]);
        $qL2 = Question::create(['section_id' => $part1->section_id, 'question_type_id' => $qType->question_type_id, 'content' => 'Listening Q2', 'difficulty' => 'EASY', 'status' => 'ACTIVE', 'created_at' => now()]);
        $qR1 = Question::create(['section_id' => $part5->section_id, 'question_type_id' => $qType->question_type_id, 'content' => 'Reading Q1 Attached', 'difficulty' => 'MEDIUM', 'status' => 'ACTIVE', 'created_at' => now()]);

        DB::table('test_form_question')->insert([
            'test_form_id' => $testA->test_form_id,
            'question_id' => $qR1->question_id,
            'sequence_no' => 1,
            'point' => 1,
        ]);

        $indexResp = $this->actingAs($admin)->get(route('admin.questions.index'));
        $indexResp->assertOk();
        $indexResp->assertSee('câu L&amp;R', false);
        $indexResp->assertSee('câu S&amp;W', false);
        $indexResp->assertSee('Listening: 2');
        $indexResp->assertSee('Reading: 1');
        $indexResp->assertSee('#0369a1', false);
        $indexResp->assertSee('#047857', false);
        $indexResp->assertDontSee('Đã chuẩn hóa thang điểm 990');
        $indexResp->assertDontSee('qbank-breadcrumb-sub', false);
        $indexResp->assertSee('Thao tác khác');
        $indexResp->assertSee('Thêm câu hỏi mới');

        $filteredResp = $this->actingAs($admin)->get(route('admin.questions.index', ['tag' => $testA->test_form_id]));
        $filteredResp->assertOk();
        $filteredResp->assertSee('Reading Q1 Attached');
        $filteredResp->assertDontSee('Listening Q1');
        $filteredResp->assertDontSee('Listening Q2');
    }

    public function test_bulk_delete_and_destroy_archive_questions_referenced_in_attempt_response(): void
    {
        $admin = User::factory()->admin()->create();
        $skill = Skill::create(['skill_id' => 2, 'code' => 'RC', 'skill_name' => 'Reading']);
        $part5 = ExamSection::create(['section_id' => 5, 'skill_id' => $skill->skill_id, 'code' => 'PART5', 'name' => 'Part 5', 'sequence_no' => 5]);
        $qType = QuestionType::create(['question_type_id' => 1, 'name' => 'MCQ', 'response_mode' => 'SINGLE_CHOICE']);

        $lockedQuestion = Question::create([
            'section_id' => $part5->section_id,
            'question_type_id' => $qType->question_type_id,
            'content' => 'Question with attempt history',
            'difficulty' => 'MEDIUM',
            'status' => Question::STATUS_ACTIVE,
            'created_at' => now(),
        ]);
        $freeQuestion = Question::create([
            'section_id' => $part5->section_id,
            'question_type_id' => $qType->question_type_id,
            'content' => 'Question without attempt history',
            'difficulty' => 'EASY',
            'status' => Question::STATUS_ACTIVE,
            'created_at' => now(),
        ]);

        if (! Schema::hasTable('attempt_response')) {
            Schema::create('attempt_response', function (Blueprint $table): void {
                $table->id('response_id');
                $table->unsignedBigInteger('attempt_id');
                $table->unsignedBigInteger('question_id');
                $table->integer('sequence_no')->nullable();
            });
        }

        DB::table('attempt_response')->insert([
            'attempt_id' => 999,
            'question_id' => $lockedQuestion->question_id,
            'sequence_no' => 1,
        ]);

        $bulkResp = $this->actingAs($admin)->post(route('admin.questions.bulk-action'), [
            'action' => 'delete',
            'question_ids' => [$lockedQuestion->question_id, $freeQuestion->question_id],
        ]);
        $bulkResp->assertRedirect(route('admin.questions.index'));
        $bulkResp->assertSessionHas('success', 'Đã xóa vĩnh viễn 1 câu hỏi và chuyển 1 câu hỏi đã có lịch sử làm bài sang trạng thái lưu trữ (ARCHIVED).');

        $this->assertDatabaseHas('questions', [
            'question_id' => $lockedQuestion->question_id,
            'status' => Question::STATUS_ARCHIVED,
        ]);
        $this->assertDatabaseMissing('questions', [
            'question_id' => $freeQuestion->question_id,
        ]);

        // Kiểm tra xóa đơn lẻ đối với câu đã có attempt_response cũng chuyển sang ARCHIVED thay vì lỗi FK
        $singleResp = $this->actingAs($admin)->delete(route('admin.questions.destroy', $lockedQuestion->question_id));
        $singleResp->assertRedirect(route('admin.questions.index'));
        $singleResp->assertSessionHas('success');
        $this->assertDatabaseHas('questions', [
            'question_id' => $lockedQuestion->question_id,
            'status' => Question::STATUS_ARCHIVED,
        ]);
    }

    public function test_archived_questions_are_hidden_by_default_restorable_and_force_deletable(): void
    {
        $admin = User::factory()->admin()->create();
        $skill = Skill::create(['skill_id' => 2, 'code' => 'RC', 'skill_name' => 'Reading']);
        $part5 = ExamSection::create(['section_id' => 5, 'skill_id' => $skill->skill_id, 'code' => 'PART5', 'name' => 'Part 5', 'sequence_no' => 5]);
        $qType = QuestionType::create(['question_type_id' => 1, 'name' => 'MCQ', 'response_mode' => 'SINGLE_CHOICE']);

        $activeQuestion = Question::create([
            'section_id' => $part5->section_id,
            'question_type_id' => $qType->question_type_id,
            'content' => 'Visible Active Question',
            'difficulty' => 'EASY',
            'status' => Question::STATUS_ACTIVE,
            'created_at' => now(),
        ]);
        $archivedQuestion = Question::create([
            'section_id' => $part5->section_id,
            'question_type_id' => $qType->question_type_id,
            'content' => 'Hidden Archived Question',
            'difficulty' => 'MEDIUM',
            'status' => Question::STATUS_ARCHIVED,
            'created_at' => now(),
        ]);

        if (! Schema::hasTable('attempt_response')) {
            Schema::create('attempt_response', function (Blueprint $table): void {
                $table->id('response_id');
                $table->unsignedBigInteger('attempt_id');
                $table->unsignedBigInteger('question_id');
                $table->integer('sequence_no')->nullable();
            });
        }

        DB::table('attempt_response')->insert([
            'attempt_id' => 777,
            'question_id' => $archivedQuestion->question_id,
            'sequence_no' => 1,
        ]);

        // 1. Mặc định (/admin/questions) ẩn câu ARCHIVED
        $defaultResp = $this->actingAs($admin)->get(route('admin.questions.index'));
        $defaultResp->assertOk();
        $defaultResp->assertSee('Visible Active Question');
        $defaultResp->assertDontSee('Hidden Archived Question');

        // 2. Khi chọn bộ lọc status=ARCHIVED thì hiển thị kèm nút Khôi phục & Xóa vĩnh viễn kèm lịch sử
        $archivedResp = $this->actingAs($admin)->get(route('admin.questions.index', ['status' => 'ARCHIVED']));
        $archivedResp->assertOk();
        $archivedResp->assertSee('Hidden Archived Question');
        $archivedResp->assertDontSee('Visible Active Question');
        $archivedResp->assertSee('Khôi phục (ACTIVE)');
        $archivedResp->assertSee('Xóa vĩnh viễn kèm lịch sử');

        // 3. Khôi phục về ACTIVE qua toggleStatus
        $restoreResp = $this->actingAs($admin)->patch(route('admin.questions.toggle-status', $archivedQuestion->question_id), [
            'status' => 'ACTIVE',
        ]);
        $restoreResp->assertRedirect();
        $this->assertDatabaseHas('questions', [
            'question_id' => $archivedQuestion->question_id,
            'status' => Question::STATUS_ACTIVE,
        ]);

        // 4. force_delete_with_history xóa sạch cả attempt_response và questions
        $forceDeleteResp = $this->actingAs($admin)->post(route('admin.questions.bulk-action'), [
            'action' => 'force_delete_with_history',
            'question_ids' => [$archivedQuestion->question_id],
        ]);
        $forceDeleteResp->assertRedirect(route('admin.questions.index', ['status' => 'ARCHIVED']));
        $this->assertDatabaseMissing('attempt_response', [
            'question_id' => $archivedQuestion->question_id,
        ]);
        $this->assertDatabaseMissing('questions', [
            'question_id' => $archivedQuestion->question_id,
        ]);
        $this->assertDatabaseHas('questions', [
            'question_id' => $activeQuestion->question_id,
        ]);
    }

    public function test_admin_tts_api_endpoints_require_authentication_and_admin_role(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $teacher = User::factory()->create(['role' => 'teacher']);

        // 1. Unauthenticated guest -> 401 JSON
        $this->post('/api/admin/questions/generate-tts', ['text' => 'Hello'])
            ->assertStatus(401)
            ->assertJson(['message' => 'Unauthenticated.']);

        $this->post('/api/admin/questions/batch-generate-tts', ['question_ids' => [1]])
            ->assertStatus(401)
            ->assertJson(['message' => 'Unauthenticated.']);

        // 2. Non-admin roles -> 403 JSON
        $this->actingAs($student)
            ->post('/api/admin/questions/generate-tts', ['text' => 'Hello'])
            ->assertStatus(403)
            ->assertJson(['message' => 'Bạn không có quyền truy cập khu vực quản trị.']);

        $this->actingAs($teacher)
            ->post('/api/admin/questions/batch-generate-tts', ['question_ids' => [1]])
            ->assertStatus(403)
            ->assertJson(['message' => 'Bạn không có quyền truy cập khu vực quản trị.']);
    }

    public function test_toggle_status_rejects_invalid_status_and_accepts_valid_statuses(): void
    {
        $admin = User::factory()->admin()->create();
        $rcSkill = Skill::create(['skill_id' => 2, 'code' => 'RC', 'skill_name' => 'Reading']);
        $part5 = ExamSection::create(['section_id' => 5, 'skill_id' => $rcSkill->skill_id, 'code' => 'PART5', 'name' => 'Part 5', 'sequence_no' => 5]);
        $type = QuestionType::create(['question_type_id' => 1, 'name' => 'Multiple Choice', 'response_mode' => 'SINGLE_CHOICE']);
        $set = QuestionSet::create(['title' => 'Status Test Set', 'media_type' => 'NONE']);
        $question = Question::create([
            'question_set_id' => $set->question_set_id,
            'section_id' => $part5->section_id,
            'question_type_id' => $type->question_type_id,
            'content' => 'Status validation check question.',
            'difficulty' => 'MEDIUM',
            'status' => Question::STATUS_ACTIVE,
        ]);

        // Invalid status must be rejected with validation error and DB unchanged
        $this->actingAs($admin)
            ->patch(route('admin.questions.toggle-status', $question), ['status' => 'INVALID_STATUS_XYZ'])
            ->assertSessionHasErrors('status');

        $this->assertDatabaseHas('questions', [
            'question_id' => $question->question_id,
            'status' => Question::STATUS_ACTIVE,
        ]);

        // Valid statuses must update properly
        $this->actingAs($admin)
            ->patch(route('admin.questions.toggle-status', $question), ['status' => Question::STATUS_DRAFT])
            ->assertRedirect();

        $this->assertDatabaseHas('questions', [
            'question_id' => $question->question_id,
            'status' => Question::STATUS_DRAFT,
        ]);
    }
}
