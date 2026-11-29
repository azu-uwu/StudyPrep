<?php

namespace Tests\Feature\Admin;

use App\Models\ExamSection;
use App\Models\PdfImportSession;
use App\Models\PdfImportStagingQuestion;
use App\Models\Question;
use App\Models\QuestionSet;
use App\Models\QuestionType;
use App\Models\Skill;
use App\Models\TestBlueprint;
use App\Models\TestForm;
use App\Models\User;
use App\Services\DocxToStandardXmlService;
use App\Services\GoogleDriveMediaService;
use App\Services\PdfImport\Contracts\PdfLayoutExtractorInterface;
use App\Services\PdfImport\OptionalGeminiPatchService;
use App\Services\PdfImport\Parsers\PdfAnswerScriptParser;
use App\Services\PdfImport\Parsers\PdfListeningQuestionParser;
use App\Services\PdfImport\Parsers\PdfReadingQuestionParser;
use App\Services\PdfImport\PdfExamImportService;
use App\Services\WordQuestionImportService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\Concerns\CreatesStudyPrepSchema;
use Tests\TestCase;

class PdfExamImportTest extends TestCase
{
    use CreatesStudyPrepSchema;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createStudyPrepSchema();
    }

    private function seedToeicSections(): void
    {
        $lc = Skill::firstOrCreate(['code' => 'LC'], ['skill_id' => 1, 'skill_name' => 'Listening']);
        $rc = Skill::firstOrCreate(['code' => 'RC'], ['skill_id' => 2, 'skill_name' => 'Reading']);

        foreach ([
            ['section_id' => 1, 'skill_id' => $lc->skill_id, 'code' => 'PART1', 'name' => 'Photographs', 'sequence_no' => 1],
            ['section_id' => 2, 'skill_id' => $lc->skill_id, 'code' => 'PART2', 'name' => 'Question-Response', 'sequence_no' => 2],
            ['section_id' => 3, 'skill_id' => $lc->skill_id, 'code' => 'PART3', 'name' => 'Conversations', 'sequence_no' => 3],
            ['section_id' => 4, 'skill_id' => $lc->skill_id, 'code' => 'PART4', 'name' => 'Talks', 'sequence_no' => 4],
            ['section_id' => 5, 'skill_id' => $rc->skill_id, 'code' => 'PART5', 'name' => 'Incomplete Sentences', 'sequence_no' => 5],
            ['section_id' => 6, 'skill_id' => $rc->skill_id, 'code' => 'PART6', 'name' => 'Text Completion', 'sequence_no' => 6],
            ['section_id' => 7, 'skill_id' => $rc->skill_id, 'code' => 'PART7', 'name' => 'Reading Comprehension', 'sequence_no' => 7],
        ] as $sec) {
            ExamSection::firstOrCreate(['code' => $sec['code']], $sec);
        }

        QuestionType::firstOrCreate(['question_type_id' => 1], ['name' => 'Multiple Choice', 'response_mode' => 'SINGLE_CHOICE']);
    }

    public function test_full_200_lr_pdf_with_answer_script_maps_parts_accurately_and_commits_to_db(): void
    {
        $this->seedToeicSections();
        $admin = User::factory()->admin()->create();

        // Build synthetic 200-question layout (Listening 1-100, Reading 101-200)
        $listeningLines = [];
        $listeningImages = [];
        for ($i = 1; $i <= 6; $i++) {
            $y = 100.0 * $i;
            $listeningImages[] = [
                'file_name' => "p1_img{$i}.png",
                'relative_path' => "storage/staging/fake/p1_img{$i}.png",
                'page_no' => 1,
                'width' => 300,
                'height' => 200,
                'x0' => 40.0,
                'y0' => $y - 20.0,
                'x1' => 240.0,
                'y1' => $y + 10.0,
            ];
            $listeningLines[] = [
                'x0' => 40.0,
                'y0' => $y,
                'x1' => 400.0,
                'y1' => $y + 30.0,
                'column' => 'single',
                'text' => "{$i}.\n(A) Option A\n(B) Option B\n(C) Option C\n(D) Option D",
            ];
        }
        for ($i = 7; $i <= 31; $i++) {
            $listeningLines[] = [
                'x0' => 40.0,
                'y0' => 700.0 + ($i * 10),
                'x1' => 400.0,
                'y1' => 708.0 + ($i * 10),
                'column' => 'single',
                'text' => "{$i}. Listen and choose {$i}.\n(A) Yes\n(B) No\n(C) Tomorrow",
            ];
        }
        for ($start = 32; $start <= 98; $start += 3) {
            $end = $start + 2;
            $chunk = "Questions {$start}-{$end} refer to the following audio.\n";
            for ($q = $start; $q <= $end; $q++) {
                $chunk .= "{$q}. Listening question {$q}?\n(A) A{$q}\n(B) B{$q}\n(C) C{$q}\n(D) D{$q}\n";
            }
            $listeningLines[] = [
                'x0' => 40.0,
                'y0' => 1100.0 + $start,
                'x1' => 400.0,
                'y1' => 1120.0 + $start,
                'column' => 'single',
                'text' => $chunk,
            ];
        }

        $readingBlocks = [];
        for ($i = 101; $i <= 130; $i++) {
            $readingBlocks[] = [
                'x0' => 40.0,
                'y0' => 50.0 + ($i - 100) * 15,
                'x1' => 260.0,
                'y1' => 62.0 + ($i - 100) * 15,
                'column' => 'left',
                'text' => "{$i}. The manager {$i} ------- the report.\n(A) sign (B) signed (C) signing (D) signature",
            ];
        }
        for ($start = 131; $start <= 143; $start += 4) {
            $end = $start + 3;
            $chunk = "Questions {$start}-{$end} refer to the following memo.\nPlease review the updated policy.\n";
            for ($q = $start; $q <= $end; $q++) {
                $chunk .= "{$q}.\n(A) A{$q}\n(B) B{$q}\n(C) C{$q}\n(D) D{$q}\n";
            }
            $readingBlocks[] = [
                'x0' => 40.0,
                'y0' => 600.0 + $start,
                'x1' => 500.0,
                'y1' => 650.0 + $start,
                'column' => 'single',
                'text' => $chunk,
            ];
        }
        for ($start = 147; $start <= 198; $start += 3) {
            $end = $start + 2;
            $chunk = "Questions {$start}-{$end} refer to the following notice.\nNotice content for {$start}-{$end}.\n";
            for ($q = $start; $q <= $end; $q++) {
                $chunk .= "{$q}. Reading question {$q}?\n(A) A{$q}\n(B) B{$q}\n(C) C{$q}\n(D) D{$q}\n";
            }
            $readingBlocks[] = [
                'x0' => 40.0,
                'y0' => 900.0 + $start,
                'x1' => 500.0,
                'y1' => 950.0 + $start,
                'column' => 'single',
                'text' => $chunk,
            ];
        }

        $answerBlocks = [];
        for ($i = 1; $i <= 200; $i++) {
            $ans = $i <= 31 && $i >= 7 ? 'C' : 'B';
            $answerBlocks[] = [
                'x0' => 40.0,
                'y0' => (float) $i * 5,
                'x1' => 400.0,
                'y1' => (float) $i * 5 + 4,
                'column' => 'single',
                'text' => "{$i}. ({$ans}) Explanation for question {$i}.",
            ];
        }

        $this->app->instance(PdfLayoutExtractorInterface::class, new class($listeningLines, $listeningImages, $readingBlocks, $answerBlocks) implements PdfLayoutExtractorInterface
        {
            public function __construct(
                private array $listeningLines,
                private array $listeningImages,
                private array $readingBlocks,
                private array $answerBlocks
            ) {}

            public function extract(string $pdfAbsolutePath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                if (str_contains($pdfAbsolutePath, 'answers.pdf')) {
                    return [
                        'page_count' => 1,
                        'pages' => [[
                            'page_no' => 1,
                            'width' => 595.0,
                            'height' => 842.0,
                            'is_two_column' => false,
                            'blocks' => $this->answerBlocks,
                            'tables' => [],
                            'images' => [],
                        ]],
                    ];
                }

                return [
                    'page_count' => 2,
                    'pages' => [
                        [
                            'page_no' => 1,
                            'width' => 595.0,
                            'height' => 842.0,
                            'is_two_column' => false,
                            'blocks' => $this->listeningLines,
                            'tables' => [],
                            'images' => $this->listeningImages,
                        ],
                        [
                            'page_no' => 2,
                            'width' => 595.0,
                            'height' => 842.0,
                            'is_two_column' => true,
                            'blocks' => $this->readingBlocks,
                            'tables' => [],
                            'images' => [],
                        ],
                    ],
                ];
            }
        });

        $qPdf = UploadedFile::fake()->create('toeic_full_questions.pdf', 100, 'application/pdf');
        $aPdf = UploadedFile::fake()->create('toeic_full_answers.pdf', 50, 'application/pdf');

        $resp = $this->actingAs($admin)->post(route('admin.questions.import.pdf-preview'), [
            'question_pdf' => $qPdf,
            'answer_pdf' => $aPdf,
            'import_scope' => 'FULL_LR',
            'publish_status' => 'live',
        ]);

        $resp->assertRedirect();
        $batchId = basename((string) $resp->headers->get('Location'));

        $session = PdfImportSession::query()->find($batchId);
        $this->assertNotNull($session);
        $this->assertSame(PdfImportSession::STATUS_READY_FOR_REVIEW, $session->status);
        $this->assertSame(200, $session->summary_json['total_questions']);
        $this->assertSame(200, $session->summary_json['valid_questions']);
        $this->assertSame(0, $session->summary_json['error_questions']);
        $this->assertSame([
            'PART1' => 6,
            'PART2' => 25,
            'PART3' => 39,
            'PART4' => 30,
            'PART5' => 30,
            'PART6' => 16,
            'PART7' => 54,
        ], $session->summary_json['part_counts']);

        $this->assertSame(200, PdfImportStagingQuestion::query()->where('import_session_id', $batchId)->count());

        // Commit atomically via existing Staging Review commit route
        $commitResp = $this->actingAs($admin)->post(route('admin.questions.import.commit', ['batchId' => $batchId]), [
            'publish_status' => 'ACTIVE',
            'auto_generate_tts' => '0',
        ]);
        $commitResp->assertRedirect(route('admin.questions.index'));
        $this->assertSame(200, Question::query()->count());
        $this->assertSame(PdfImportSession::STATUS_COMMITTED, $session->fresh()->status);
    }

    public function test_single_pdf_without_answer_file_marks_missing_questions_and_needs_review(): void
    {
        $this->seedToeicSections();
        $admin = User::factory()->admin()->create();

        $this->app->instance(PdfLayoutExtractorInterface::class, new class implements PdfLayoutExtractorInterface
        {
            public function extract(string $pdfAbsolutePath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                return [
                    'page_count' => 1,
                    'pages' => [[
                        'page_no' => 1,
                        'width' => 595.0,
                        'height' => 842.0,
                        'is_two_column' => false,
                        'blocks' => [[
                            'x0' => 40.0,
                            'y0' => 50.0,
                            'x1' => 500.0,
                            'y1' => 200.0,
                            'column' => 'single',
                            'text' => "101. The CEO ------- tomorrow.\n(A) arrive\n(B) arrives\n(C) arriving\n(D) arrival",
                        ]],
                        'tables' => [],
                        'images' => [],
                    ]],
                ];
            }
        });

        $qPdf = UploadedFile::fake()->create('reading_partial.pdf', 50, 'application/pdf');
        $resp = $this->actingAs($admin)->post(route('admin.questions.import.pdf-preview'), [
            'question_pdf' => $qPdf,
            'import_scope' => 'READING',
            'publish_status' => 'draft',
        ]);

        $resp->assertRedirect();
        $batchId = basename((string) $resp->headers->get('Location'));
        $session = PdfImportSession::query()->findOrFail($batchId);

        $this->assertSame(1, $session->summary_json['total_questions']);
        $this->assertSame(99, $session->summary_json['missing_count']);
        $this->assertSame(1, $session->summary_json['needs_review_questions']);
        $this->assertNotEmpty($session->validation_errors_json);

        $q101 = PdfImportStagingQuestion::query()->where('import_session_id', $batchId)->firstOrFail();
        $this->assertSame(PdfImportStagingQuestion::VALIDATION_NEEDS_REVIEW, $q101->validation_status);
        $this->assertNull($q101->correct_answer);
    }

    public function test_answer_mismatch_and_two_column_table_layout_are_detected_without_off_by_one(): void
    {
        $this->seedToeicSections();
        $admin = User::factory()->admin()->create();

        $this->app->instance(PdfLayoutExtractorInterface::class, new class implements PdfLayoutExtractorInterface
        {
            public function extract(string $pdfAbsolutePath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                if (str_contains($pdfAbsolutePath, 'answers.pdf')) {
                    return [
                        'page_count' => 1,
                        'pages' => [[
                            'page_no' => 1,
                            'width' => 595.0,
                            'height' => 842.0,
                            'is_two_column' => false,
                            'blocks' => [[
                                'x0' => 40.0,
                                'y0' => 40.0,
                                'x1' => 500.0,
                                'y1' => 100.0,
                                'column' => 'single',
                                'text' => '102. B  147. D  148. C  199. A',
                            ]],
                            'tables' => [],
                            'images' => [],
                        ]],
                    ];
                }

                // Reading 2-column page + table in Part 7
                return [
                    'page_count' => 1,
                    'pages' => [[
                        'page_no' => 1,
                        'width' => 595.0,
                        'height' => 842.0,
                        'is_two_column' => true,
                        'blocks' => [
                            [
                                'x0' => 40.0,
                                'y0' => 60.0,
                                'x1' => 270.0,
                                'y1' => 160.0,
                                'column' => 'left',
                                'text' => "101. Left col Q101.\n(A) A1 (B) B1 (C) C1 (D) D1\n102. Left col Q102.\n(A) A2 (B) B2 (C) C2 (D) D2",
                            ],
                            [
                                'x0' => 310.0,
                                'y0' => 60.0,
                                'x1' => 550.0,
                                'y1' => 260.0,
                                'column' => 'right',
                                'text' => "Questions 147-148 refer to the following schedule.\nAnnual Conference Schedule\n147. When is the keynote?\n(A) 9 AM (B) 10 AM (C) 11 AM (D) 1 PM\n148. Where is lunch served?\n(A) Hall A (B) Hall B (C) Hall C (D) Hall D",
                            ],
                        ],
                        'tables' => [[
                            'table_index' => 0,
                            'x0' => 310.0,
                            'y0' => 110.0,
                            'x1' => 540.0,
                            'y1' => 150.0,
                            'rows' => ['Time | Event', '09:00 | Registration'],
                            'text' => "Time | Event\n09:00 | Registration",
                        ]],
                        'images' => [],
                    ]],
                ];
            }
        });

        $qPdf = UploadedFile::fake()->create('reading_2col.pdf', 50, 'application/pdf');
        $aPdf = UploadedFile::fake()->create('reading_2col_ans.pdf', 20, 'application/pdf');

        $resp = $this->actingAs($admin)->post(route('admin.questions.import.pdf-preview'), [
            'question_pdf' => $qPdf,
            'answer_pdf' => $aPdf,
            'import_scope' => 'READING',
        ]);
        $resp->assertRedirect();
        $batchId = basename((string) $resp->headers->get('Location'));
        $session = PdfImportSession::query()->findOrFail($batchId);

        // 199 is orphan answer; 101 has no answer in answer PDF -> ERROR
        $this->assertContains(199, $session->summary_json['orphan_answer_numbers']);
        $this->assertSame(1, $session->summary_json['error_questions']);

        $q101 = PdfImportStagingQuestion::query()->where('import_session_id', $batchId)->where('question_number', 101)->firstOrFail();
        $q102 = PdfImportStagingQuestion::query()->where('import_session_id', $batchId)->where('question_number', 102)->firstOrFail();
        $q147 = PdfImportStagingQuestion::query()->where('import_session_id', $batchId)->where('question_number', 147)->firstOrFail();

        $this->assertSame(PdfImportStagingQuestion::VALIDATION_ERROR, $q101->validation_status);
        $this->assertSame('B', $q102->correct_answer);
        $this->assertSame('D', $q147->correct_answer);
        $this->assertStringContainsString('<table class="table table-bordered table-sm my-2"><thead><tr><th>Time</th><th>Event</th></tr></thead><tbody><tr><td>09:00</td><td>Registration</td></tr></tbody></table>', (string) $q147->stimulus_text);
    }

    public function test_reading_two_column_pdf_with_part5_blanks_part6_groups_and_part7_tables_parses_all_100_questions(): void
    {
        $this->seedToeicSections();
        $admin = User::factory()->admin()->create();

        $leftBlocks = [];
        $rightBlocks = [];

        // Part 5 (101-115 left col, 116-130 right col) with ------- blanks & wrapped C/D options
        for ($i = 101; $i <= 115; $i++) {
            $leftBlocks[] = [
                'x0' => 40.0,
                'y0' => (float) (($i - 100) * 35),
                'x1' => 260.0,
                'y1' => (float) (($i - 100) * 35 + 30),
                'column' => 'left',
                'text' => "{$i}. The committee ------- the budget proposal\nyesterday afternoon.\n(A) approve (B) approved\n(C) approving with\nconfidence (D) approval",
            ];
        }
        for ($i = 116; $i <= 130; $i++) {
            $rightBlocks[] = [
                'x0' => 310.0,
                'y0' => (float) (($i - 115) * 35),
                'x1' => 550.0,
                'y1' => (float) (($i - 115) * 35 + 30),
                'column' => 'right',
                'text' => "{$i}. Please submit your travel receipts\n_____ Friday.\nA. before\nB. during\nC. among\nD. between",
            ];
        }

        // Part 6 (131-146: 4 passages x 4 blanks, bare numbers going straight to options)
        for ($start = 131; $start <= 143; $start += 4) {
            $end = $start + 3;
            $chunk = "Questions {$start}-{$end} refer to the following e-mail.\nTo: All Staff\nFrom: HR\nSubject: Policy Update\nPlease read carefully.\n";
            for ($q = $start; $q <= $end; $q++) {
                $chunk .= "{$q}.\n(A) OptA{$q} (B) OptB{$q}\n(C) OptC{$q} (D) OptD{$q}\n";
            }
            $leftBlocks[] = [
                'x0' => 40.0,
                'y0' => 650.0 + $start,
                'x1' => 260.0,
                'y1' => 690.0 + $start,
                'column' => 'left',
                'text' => $chunk,
            ];
        }

        // Part 7 (147-200: 18 passages x 3 questions = 54 questions)
        for ($start = 147; $start <= 198; $start += 3) {
            $end = $start + 2;
            $chunk = "Questions {$start}-{$end} refer to the following notice.\nFrom: Management\nSubject: Notice {$start}\n";
            for ($q = $start; $q <= $end; $q++) {
                $chunk .= "{$q}. What is announced in notice {$start}?\n(A) A{$q}\n(B) B{$q}\n(C) C{$q}\n(D) D{$q}\n";
            }
            $rightBlocks[] = [
                'x0' => 310.0,
                'y0' => 650.0 + $start,
                'x1' => 550.0,
                'y1' => 690.0 + $start,
                'column' => 'right',
                'text' => $chunk,
            ];
        }

        $ansLines = [];
        for ($i = 101; $i <= 200; $i++) {
            $ansLines[] = "{$i}. (B) Giải thích tiếng Việt câu {$i} không được ghi đè options.";
        }

        $this->app->instance(PdfLayoutExtractorInterface::class, new class($leftBlocks, $rightBlocks, $ansLines) implements PdfLayoutExtractorInterface
        {
            public function __construct(private array $leftBlocks, private array $rightBlocks, private array $ansLines) {}

            public function extract(string $pdfAbsolutePath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                if (str_contains($pdfAbsolutePath, 'answers.pdf')) {
                    return [
                        'page_count' => 1,
                        'pages' => [[
                            'page_no' => 1,
                            'width' => 595.0,
                            'height' => 842.0,
                            'is_two_column' => false,
                            'blocks' => [[
                                'x0' => 40.0,
                                'y0' => 40.0,
                                'x1' => 550.0,
                                'y1' => 800.0,
                                'column' => 'single',
                                'text' => implode("\n", $this->ansLines),
                            ]],
                            'tables' => [],
                            'images' => [],
                        ]],
                    ];
                }

                // Intentionally interleave right before left to verify buildOrderedTimeline sorts left before right
                return [
                    'page_count' => 1,
                    'pages' => [[
                        'page_no' => 1,
                        'width' => 595.0,
                        'height' => 842.0,
                        'is_two_column' => true,
                        'blocks' => array_merge($this->rightBlocks, $this->leftBlocks),
                        'tables' => [],
                        'images' => [],
                    ]],
                ];
            }
        });

        $resp = $this->actingAs($admin)->post(route('admin.questions.import.pdf-preview'), [
            'question_pdf' => UploadedFile::fake()->create('de1_2.pdf', 100, 'application/pdf'),
            'answer_pdf' => UploadedFile::fake()->create('RC_1.pdf', 50, 'application/pdf'),
            'import_scope' => 'READING',
        ]);
        $resp->assertRedirect();
        $batchId = basename((string) $resp->headers->get('Location'));
        $session = PdfImportSession::query()->findOrFail($batchId);

        $this->assertSame([], $session->summary_json['missing_numbers']);
        $this->assertSame(100, $session->summary_json['total_questions']);
        $this->assertSame(100, $session->summary_json['valid_questions']);
        $this->assertSame(0, $session->summary_json['error_questions']);
        $this->assertSame(30, $session->summary_json['part_counts']['PART5']);
        $this->assertSame(16, $session->summary_json['part_counts']['PART6']);
        $this->assertSame(54, $session->summary_json['part_counts']['PART7']);

        $q101 = PdfImportStagingQuestion::query()->where('import_session_id', $batchId)->where('question_number', 101)->firstOrFail();
        $this->assertSame('approving with confidence', $q101->options_json['C']);
        $this->assertSame('approval', $q101->options_json['D']);

        $q131 = PdfImportStagingQuestion::query()->where('import_session_id', $batchId)->where('question_number', 131)->firstOrFail();
        $this->assertSame('Blank 131', $q131->content);
        $this->assertStringContainsString('To: All Staff', (string) $q131->stimulus_text);
    }

    public function test_listening_scan_pdf_with_merged_script_table_parses_all_100_questions_and_6_part1_images(): void
    {
        $this->seedToeicSections();
        $admin = User::factory()->admin()->create();

        $scanImages = [];
        for ($i = 1; $i <= 6; $i++) {
            $scanImages[] = [
                'file_name' => "scan_p1_{$i}.jpeg",
                'relative_path' => "storage/staging/fake/scan_p1_{$i}.jpeg",
                'page_no' => $i,
                'width' => 1200,
                'height' => 900,
                'x0' => 40.0,
                'y0' => 50.0,
                'x1' => 500.0,
                'y1' => 400.0,
            ];
        }

        $tableRows = [];
        for ($i = 1; $i <= 6; $i++) {
            $tableRows[] = "{$i} | (A) A{$i} (B) B{$i} (C) C{$i} (D) D{$i} | B | Dịch câu {$i}";
        }
        for ($i = 7; $i <= 31; $i++) {
            $tableRows[] = "{$i} | Question {$i}? (A) Yes (B) No (C) Maybe | C | Dịch câu {$i}";
        }
        // Part 3 & 4 with merged rows (empty STT on 2nd row!)
        for ($start = 32; $start <= 98; $start += 3) {
            $q2 = $start + 1;
            $q3 = $start + 2;
            $tableRows[] = "{$start}-{$q3} | W: Dialogue for {$start}-{$q3}. | | Dịch hội thoại {$start}-{$q3}";
            $tableRows[] = " | {$start}. Q{$start}? (A) A1 (B) B1 (C) C1 (D) D1 {$q2}. Q{$q2}? (A) A2 (B) B2 (C) C2 (D) D2 {$q3}. Q{$q3}? (A) A3 (B) B3 (C) C3 (D) D3 | {$start}. A {$q2}. B {$q3}. C | Dịch câu {$start}-{$q3}";
        }

        $this->app->instance(PdfLayoutExtractorInterface::class, new class($scanImages, $tableRows) implements PdfLayoutExtractorInterface
        {
            public function __construct(private array $scanImages, private array $tableRows) {}

            public function extract(string $pdfAbsolutePath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                if (str_contains($pdfAbsolutePath, 'answers.pdf')) {
                    return [
                        'page_count' => 1,
                        'pages' => [[
                            'page_no' => 1,
                            'width' => 595.0,
                            'height' => 842.0,
                            'is_two_column' => false,
                            'blocks' => [],
                            'tables' => [[
                                'table_index' => 0,
                                'x0' => 40.0,
                                'y0' => 40.0,
                                'x1' => 550.0,
                                'y1' => 800.0,
                                'rows' => $this->tableRows,
                                'text' => implode("\n", $this->tableRows),
                            ]],
                            'images' => [],
                        ]],
                    ];
                }

                // Scan PDF: 0 text blocks, 6 Part 1 images
                return [
                    'page_count' => 1,
                    'pages' => [[
                        'page_no' => 1,
                        'width' => 595.0,
                        'height' => 842.0,
                        'is_two_column' => false,
                        'blocks' => [],
                        'tables' => [],
                        'images' => $this->scanImages,
                    ]],
                ];
            }
        });

        $resp = $this->actingAs($admin)->post(route('admin.questions.import.pdf-preview'), [
            'question_pdf' => UploadedFile::fake()->create('de1-L.pdf', 100, 'application/pdf'),
            'answer_pdf' => UploadedFile::fake()->create('LC_1.pdf', 50, 'application/pdf'),
            'import_scope' => 'LISTENING',
        ]);
        $resp->assertRedirect();
        $batchId = basename((string) $resp->headers->get('Location'));
        $session = PdfImportSession::query()->findOrFail($batchId);

        $this->assertSame([], $session->summary_json['missing_numbers']);
        $this->assertSame(100, $session->summary_json['total_questions']);
        $this->assertSame(100, $session->summary_json['valid_questions']);
        $this->assertSame(0, $session->summary_json['error_questions']);
        $this->assertSame(6, $session->summary_json['part_counts']['PART1']);
        $this->assertSame(25, $session->summary_json['part_counts']['PART2']);
        $this->assertSame(39, $session->summary_json['part_counts']['PART3']);
        $this->assertSame(30, $session->summary_json['part_counts']['PART4']);

        for ($i = 1; $i <= 6; $i++) {
            $q = PdfImportStagingQuestion::query()->where('import_session_id', $batchId)->where('question_number', $i)->firstOrFail();
            $this->assertSame("storage/staging/fake/scan_p1_{$i}.jpeg", $q->media_url);
        }
    }

    public function test_commit_is_blocked_when_part5_missing_cd_options_or_missing_more_than_5_questions(): void
    {
        $this->seedToeicSections();
        $admin = User::factory()->admin()->create();

        $this->app->instance(PdfLayoutExtractorInterface::class, new class implements PdfLayoutExtractorInterface
        {
            public function extract(string $pdfAbsolutePath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                if (str_contains($pdfAbsolutePath, 'answers.pdf')) {
                    return [
                        'page_count' => 1,
                        'pages' => [[
                            'page_no' => 1,
                            'width' => 595.0,
                            'height' => 842.0,
                            'is_two_column' => false,
                            'blocks' => [['x0' => 40, 'y0' => 40, 'x1' => 500, 'y1' => 100, 'column' => 'single', 'text' => '101. A']],
                            'tables' => [],
                            'images' => [],
                        ]],
                    ];
                }

                return [
                    'page_count' => 1,
                    'pages' => [[
                        'page_no' => 1,
                        'width' => 595.0,
                        'height' => 842.0,
                        'is_two_column' => false,
                        'blocks' => [[
                            'x0' => 40.0,
                            'y0' => 50.0,
                            'x1' => 500.0,
                            'y1' => 200.0,
                            'column' => 'single',
                            'text' => "101. Incomplete Part 5 missing C and D.\n(A) Only A\n(B) Only B",
                        ]],
                        'tables' => [],
                        'images' => [],
                    ]],
                ];
            }
        });

        $resp = $this->actingAs($admin)->post(route('admin.questions.import.pdf-preview'), [
            'question_pdf' => UploadedFile::fake()->create('bad_reading.pdf', 50, 'application/pdf'),
            'answer_pdf' => UploadedFile::fake()->create('bad_ans.pdf', 20, 'application/pdf'),
            'import_scope' => 'READING',
        ]);
        $resp->assertRedirect();
        $batchId = basename((string) $resp->headers->get('Location'));

        $q101 = PdfImportStagingQuestion::query()->where('import_session_id', $batchId)->where('question_number', 101)->firstOrFail();
        $this->assertSame(PdfImportStagingQuestion::VALIDATION_ERROR, $q101->validation_status);
        $this->assertStringContainsString('Thiếu phương án trả lời', implode(' ', $q101->validation_issues_json ?? []));

        // Attempt commit -> must be blocked and redirect back to review with error
        $commitResp = $this->actingAs($admin)->post(route('admin.questions.import.commit', ['batchId' => $batchId]), [
            'publish_status' => 'ACTIVE',
            'auto_generate_tts' => '0',
        ]);
        $commitResp->assertRedirect(route('admin.questions.import.review', ['batchId' => $batchId]));
        $commitResp->assertSessionHasErrors('commit');
        $this->assertSame(0, Question::query()->count());
    }

    public function test_part1_directions_example_page_images_are_skipped_and_6_real_images_map_sequentially(): void
    {
        $this->seedToeicSections();
        $admin = User::factory()->admin()->create();

        $this->app->instance(PdfLayoutExtractorInterface::class, new class implements PdfLayoutExtractorInterface
        {
            public function extract(string $pdfAbsolutePath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                return [
                    'page_count' => 4,
                    'pages' => [
                        [
                            'page_no' => 1,
                            'width' => 595.0,
                            'height' => 842.0,
                            'is_two_column' => false,
                            'blocks' => [[
                                'x0' => 40.0, 'y0' => 40.0, 'x1' => 550.0, 'y1' => 200.0, 'column' => 'single',
                                'text' => "PART 1\nDirections: For each question in this part...\nExample: Statement (C), \"They're sitting at a table,\" is the best description.",
                            ]],
                            'tables' => [],
                            'images' => [[
                                'file_name' => 'example_img.png',
                                'relative_path' => 'storage/staging/fake/example_img.png',
                                'page_no' => 1, 'width' => 600, 'height' => 400, 'x0' => 50, 'y0' => 250, 'x1' => 500, 'y1' => 550,
                            ]],
                        ],
                        [
                            'page_no' => 2,
                            'width' => 595.0,
                            'height' => 842.0,
                            'is_two_column' => false,
                            'blocks' => [[
                                'x0' => 40.0, 'y0' => 40.0, 'x1' => 550.0, 'y1' => 700.0, 'column' => 'single',
                                'text' => "1.\n(A) A1 (B) B1 (C) C1 (D) D1\n2.\n(A) A2 (B) B2 (C) C2 (D) D2",
                            ]],
                            'tables' => [],
                            'images' => [
                                ['file_name' => 'tiny_logo.png', 'relative_path' => 'storage/staging/fake/tiny_logo.png', 'page_no' => 2, 'width' => 50, 'height' => 50, 'x0' => 20, 'y0' => 780, 'x1' => 70, 'y1' => 830],
                                ['file_name' => 'real_2.png', 'relative_path' => 'storage/staging/fake/real_2.png', 'page_no' => 2, 'width' => 500, 'height' => 350, 'x0' => 50, 'y0' => 420, 'x1' => 500, 'y1' => 700],
                                ['file_name' => 'real_1.png', 'relative_path' => 'storage/staging/fake/real_1.png', 'page_no' => 2, 'width' => 500, 'height' => 350, 'x0' => 50, 'y0' => 80, 'x1' => 500, 'y1' => 350],
                            ],
                        ],
                        [
                            'page_no' => 3,
                            'width' => 595.0,
                            'height' => 842.0,
                            'is_two_column' => false,
                            'blocks' => [[
                                'x0' => 40.0, 'y0' => 40.0, 'x1' => 550.0, 'y1' => 700.0, 'column' => 'single',
                                'text' => "3.\n(A) A3 (B) B3 (C) C3 (D) D3\n4.\n(A) A4 (B) B4 (C) C4 (D) D4",
                            ]],
                            'tables' => [],
                            'images' => [
                                ['file_name' => 'real_3.png', 'relative_path' => 'storage/staging/fake/real_3.png', 'page_no' => 3, 'width' => 500, 'height' => 350, 'x0' => 50, 'y0' => 80, 'x1' => 500, 'y1' => 350],
                                ['file_name' => 'real_4.png', 'relative_path' => 'storage/staging/fake/real_4.png', 'page_no' => 3, 'width' => 500, 'height' => 350, 'x0' => 50, 'y0' => 420, 'x1' => 500, 'y1' => 700],
                            ],
                        ],
                        [
                            'page_no' => 4,
                            'width' => 595.0,
                            'height' => 842.0,
                            'is_two_column' => false,
                            'blocks' => [[
                                'x0' => 40.0, 'y0' => 40.0, 'x1' => 550.0, 'y1' => 700.0, 'column' => 'single',
                                'text' => "5.\n(A) A5 (B) B5 (C) C5 (D) D5\n6.\n(A) A6 (B) B6 (C) C6 (D) D6",
                            ]],
                            'tables' => [],
                            'images' => [
                                ['file_name' => 'real_5.png', 'relative_path' => 'storage/staging/fake/real_5.png', 'page_no' => 4, 'width' => 500, 'height' => 350, 'x0' => 50, 'y0' => 80, 'x1' => 500, 'y1' => 350],
                                ['file_name' => 'real_6.png', 'relative_path' => 'storage/staging/fake/real_6.png', 'page_no' => 4, 'width' => 500, 'height' => 350, 'x0' => 50, 'y0' => 420, 'x1' => 500, 'y1' => 700],
                            ],
                        ],
                    ],
                ];
            }
        });

        $resp = $this->actingAs($admin)->post(route('admin.questions.import.pdf-preview'), [
            'question_pdf' => UploadedFile::fake()->create('p1_directions.pdf', 50, 'application/pdf'),
            'import_scope' => 'LISTENING',
        ]);
        $resp->assertRedirect();
        $batchId = basename((string) $resp->headers->get('Location'));

        for ($i = 1; $i <= 6; $i++) {
            $q = PdfImportStagingQuestion::query()->where('import_session_id', $batchId)->where('question_number', $i)->firstOrFail();
            $this->assertSame("storage/staging/fake/real_{$i}.png", $q->media_url);
        }
    }

    public function test_listening_100_questions_with_empty_part1_content_and_needs_review_commits_all_100_to_db_and_test_form(): void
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

        $this->seedToeicSections();
        $admin = User::factory()->admin()->create();

        $blueprint = TestBlueprint::create([
            'name' => 'TOEIC Listening 100',
            'exam_type' => TestForm::EXAM_TYPE_LISTENING,
            'total_time' => 45,
            'status' => 'ACTIVE',
        ]);
        $testForm = TestForm::create([
            'blueprint_id' => $blueprint->blueprint_id,
            'title' => 'Listening 100 Commit Test',
            'exam_type' => TestForm::EXAM_TYPE_LISTENING,
            'status' => 'DRAFT',
        ]);

        $blocks = [];
        $images = [];
        for ($i = 1; $i <= 6; $i++) {
            $images[] = [
                'file_name' => "p1_{$i}.png",
                'relative_path' => "storage/staging/fake/p1_{$i}.png",
                'page_no' => 1, 'width' => 400, 'height' => 300, 'x0' => 40, 'y0' => (float) ($i * 100), 'x1' => 440, 'y1' => (float) ($i * 100 + 80),
            ];
            $blocks[] = [
                'x0' => 40, 'y0' => (float) ($i * 100), 'x1' => 400, 'y1' => (float) ($i * 100 + 20), 'column' => 'single',
                'text' => "{$i}.\n(A) A{$i} (B) B{$i} (C) C{$i} (D) D{$i}",
            ];
        }
        for ($i = 7; $i <= 31; $i++) {
            $blocks[] = [
                'x0' => 40, 'y0' => 800.0 + $i, 'x1' => 400, 'y1' => 805.0 + $i, 'column' => 'single',
                'text' => "{$i}. Listen {$i}.\n(A) Yes (B) No (C) Maybe",
            ];
        }
        for ($start = 32; $start <= 98; $start += 3) {
            $end = $start + 2;
            $txt = "Questions {$start}-{$end} refer to the following audio.\n";
            for ($q = $start; $q <= $end; $q++) {
                $txt .= "{$q}. Listening {$q}?\n(A) A{$q} (B) B{$q} (C) C{$q} (D) D{$q}\n";
            }
            $blocks[] = ['x0' => 40, 'y0' => 1000.0 + $start, 'x1' => 400, 'y1' => 1020.0 + $start, 'column' => 'single', 'text' => $txt];
        }

        $this->app->instance(PdfLayoutExtractorInterface::class, new class($blocks, $images) implements PdfLayoutExtractorInterface
        {
            public function __construct(private array $blocks, private array $images) {}

            public function extract(string $pdfAbsolutePath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                return [
                    'page_count' => 1,
                    'pages' => [[
                        'page_no' => 1, 'width' => 595.0, 'height' => 842.0, 'is_two_column' => false,
                        'blocks' => $this->blocks, 'tables' => [], 'images' => $this->images,
                    ]],
                ];
            }
        });

        // Single PDF (no answer file -> all 100 questions are NEEDS_REVIEW, Part 1 has empty content)
        $resp = $this->actingAs($admin)->post(route('admin.questions.import.pdf-preview'), [
            'question_pdf' => UploadedFile::fake()->create('listening_100_single.pdf', 100, 'application/pdf'),
            'import_scope' => 'LISTENING',
            'target_test_id' => $testForm->test_form_id,
        ]);
        $resp->assertRedirect();
        $batchId = basename((string) $resp->headers->get('Location'));

        $session = PdfImportSession::query()->findOrFail($batchId);
        $this->assertSame(100, $session->summary_json['total_questions']);
        $this->assertSame(100, $session->summary_json['needs_review_questions']);
        $this->assertSame(0, $session->summary_json['error_questions']);

        $stagingPayload = app(DocxToStandardXmlService::class)->getStagingPayload($batchId);
        $this->assertIsArray($stagingPayload);

        $commitResp = $this->actingAs($admin)->post(route('admin.questions.import.commit', ['batchId' => $batchId]), [
            'payload_json' => json_encode($stagingPayload['sets'], JSON_UNESCAPED_UNICODE),
            'publish_status' => 'ACTIVE',
            'target_test_id' => $testForm->test_form_id,
            'auto_generate_tts' => '0',
        ]);
        $commitResp->assertRedirect(route('admin.tests.show', $testForm->test_form_id));
        $commitResp->assertSessionHas('success');

        $this->assertSame(100, Question::query()->count());
        $this->assertSame(100, $testForm->questions()->count());
        $this->assertSame(PdfImportSession::STATUS_COMMITTED, $session->fresh()->status);
    }

    public function test_admin_can_replace_part1_image_via_set_images_on_staging_review_commit(): void
    {
        Storage::fake('public');
        $this->seedToeicSections();
        $admin = User::factory()->admin()->create();

        $batchId = 'test_replace_img_'.uniqid();
        $setsPayload = [[
            'part' => 'PART1',
            'title' => 'Part 1 Q1',
            'stimulus' => '',
            'transcript' => 'A woman is typing on a laptop.',
            'media_url' => 'storage/staging/import_'.$batchId.'/images/old_bad_crop.png',
            'audio_url' => '',
            'questions' => [[
                'seq' => 1,
                'difficulty' => 'EASY',
                'media_url' => 'storage/staging/import_'.$batchId.'/images/old_bad_crop.png',
                'content' => '',
                'explanation' => 'Giải thích câu 1',
                'correct' => 'A',
                'options' => [
                    'A' => 'Typing on a laptop',
                    'B' => 'Reading a book',
                    'C' => 'Drinking coffee',
                    'D' => 'Walking outside',
                ],
            ]],
        ]];

        app(DocxToStandardXmlService::class)->saveStagingPayload($batchId, [
            'batch_id' => $batchId,
            'file_name' => 'Part1_Replace.docx',
            'publish_status' => 'ACTIVE',
            'target_test_id' => null,
            'sets' => $setsPayload,
            'summary' => [
                'total_questions' => 1,
                'valid_questions' => 1,
                'error_questions' => 0,
                'image_count' => 1,
                'transcript_count' => 1,
            ],
        ]);

        $reviewResp = $this->actingAs($admin)->get(route('admin.questions.import.review', ['batchId' => $batchId]));
        $reviewResp->assertOk();
        $reviewResp->assertSee('Thay ảnh');
        $reviewResp->assertSee('Xóa ảnh');
        $reviewResp->assertSee('set_images[0]', false);

        $newUploadedImage = UploadedFile::fake()->image('manual_part1_q1.png', 640, 480);

        $commitResp = $this->actingAs($admin)->post(route('admin.questions.import.commit', ['batchId' => $batchId]), [
            'payload_json' => json_encode($setsPayload, JSON_UNESCAPED_UNICODE),
            'publish_status' => 'ACTIVE',
            'auto_generate_tts' => '0',
            'set_images' => [
                0 => $newUploadedImage,
            ],
        ]);
        $commitResp->assertRedirect(route('admin.questions.index'));

        $question = Question::query()->with('questionSet')->firstOrFail();
        $savedMediaUrl = (string) $question->questionSet?->media_url;
        $this->assertStringStartsWith('/storage/questions/images/', $savedMediaUrl);
        $this->assertStringNotContainsString('old_bad_crop.png', $savedMediaUrl);
        $this->assertTrue(Storage::disk('public')->exists(ltrim(str_replace('/storage/', '', $savedMediaUrl), '/')));
    }

    public function test_part2_with_invalid_d_answer_flags_clear_warning_and_allows_admin_to_select_abc_on_review(): void
    {
        $this->seedToeicSections();
        $admin = User::factory()->admin()->create();

        $this->app->instance(PdfLayoutExtractorInterface::class, new class implements PdfLayoutExtractorInterface
        {
            public function extract(string $pdfAbsolutePath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                if (str_contains($pdfAbsolutePath, 'answers.pdf')) {
                    return [
                        'page_count' => 1,
                        'pages' => [[
                            'page_no' => 1, 'width' => 595.0, 'height' => 842.0, 'is_two_column' => false,
                            'blocks' => [['x0' => 40, 'y0' => 40, 'x1' => 500, 'y1' => 100, 'column' => 'single', 'text' => '7. D']],
                            'tables' => [], 'images' => [],
                        ]],
                    ];
                }

                return [
                    'page_count' => 1,
                    'pages' => [[
                        'page_no' => 1, 'width' => 595.0, 'height' => 842.0, 'is_two_column' => false,
                        'blocks' => [[
                            'x0' => 40, 'y0' => 40, 'x1' => 500, 'y1' => 150, 'column' => 'single',
                            'text' => "7. Where is the conference?\n(A) At a hotel\n(B) Tomorrow\n(C) Yes, I did",
                        ]],
                        'tables' => [], 'images' => [],
                    ]],
                ];
            }
        });

        $resp = $this->actingAs($admin)->post(route('admin.questions.import.pdf-preview'), [
            'question_pdf' => UploadedFile::fake()->create('part2_bad_ans.pdf', 50, 'application/pdf'),
            'answer_pdf' => UploadedFile::fake()->create('part2_bad_key.pdf', 20, 'application/pdf'),
            'import_scope' => 'LISTENING',
        ]);
        $resp->assertRedirect();
        $batchId = basename((string) $resp->headers->get('Location'));

        $q7 = PdfImportStagingQuestion::query()->where('import_session_id', $batchId)->where('question_number', 7)->firstOrFail();
        $this->assertSame(PdfImportStagingQuestion::VALIDATION_ERROR, $q7->validation_status);
        $this->assertStringContainsString('Đáp án gốc là D nhưng Part 2 chỉ có A, B, C', implode(' ', $q7->validation_issues_json ?? []));

        $reviewResp = $this->actingAs($admin)->get(route('admin.questions.import.review', ['batchId' => $batchId]));
        $reviewResp->assertOk();
        $reviewResp->assertSee('handleCorrectOptionChange', false);
        $reviewResp->assertSee('addStagingOption', false);
        $reviewResp->assertSee('max-height: 256px', false);

        $staging = app(DocxToStandardXmlService::class)->getStagingPayload($batchId);
        $this->assertStringContainsString('three responses spoken in English', (string) ($staging['part_directions']['PART2'] ?? ''));
    }

    public function test_part7_double_passage_keeps_both_passages_in_stimulus_and_stitches_cross_page_split_question(): void
    {
        $parser = app(PdfReadingQuestionParser::class);
        $parsed = $parser->parse([
            'pages' => [
                [
                    'page_no' => 1,
                    'width' => 595,
                    'is_two_column' => false,
                    'blocks' => [[
                        'x0' => 40, 'y0' => 40, 'x1' => 550, 'y1' => 700, 'column' => 'single',
                        'text' => implode("\n", [
                            'Questions 176-180 refer to the following e-mail and notice.',
                            'E-mail',
                            'From: AT&T R&D Lead',
                            'Subject: Budget <= $5,000',
                            'Please review the attached schedule.',
                            'Notice',
                            'All R&D teams must submit forms by Friday.',
                            '176. What is mentioned about the budget?',
                            '(A) It is under $5,000',
                            '(B) It was rejected',
                        ]),
                    ]],
                    'tables' => [],
                    'images' => [],
                ],
                [
                    'page_no' => 2,
                    'width' => 595,
                    'is_two_column' => false,
                    'blocks' => [[
                        'x0' => 40, 'y0' => 40, 'x1' => 550, 'y1' => 400, 'column' => 'single',
                        'text' => implode("\n", [
                            'Page 2',
                            'ACTUAL TEST 1',
                            'GO ON TO THE NEXT PAGE',
                            '(C) It requires R&D approval',
                            '(D) It starts next month',
                            '177. When are forms due?',
                            'A. Monday B. Wednesday C. Friday D. Sunday',
                        ]),
                    ]],
                    'tables' => [],
                    'images' => [],
                ],
            ],
        ]);

        $this->assertCount(2, $parsed);
        $q176 = $parsed[0];
        $this->assertSame(176, $q176['question_number']);
        $this->assertStringContainsString('E-mail', (string) $q176['stimulus_text']);
        $this->assertStringContainsString('Notice', (string) $q176['stimulus_text']);
        $this->assertCount(4, $q176['options']);
        $this->assertSame('It requires R&D approval', $q176['options']['C']);
        $this->assertSame('It starts next month', $q176['options']['D']);

        $q177 = $parsed[1];
        $this->assertSame(['A' => 'Monday', 'B' => 'Wednesday', 'C' => 'Friday', 'D' => 'Sunday'], $q177['options']);

        // Kiểm tra mergeFragmentedQuestionsBySeq gộp 2 mảnh cùng seq
        $service = app(PdfExamImportService::class);
        $merged = $service->mergeFragmentedQuestionsBySeq([
            [
                'question_number' => 178,
                'part_code' => 'PART7',
                'content' => 'Who will attend the meeting?',
                'options' => ['A' => 'Ms. Kim', 'B' => 'Mr. Park'],
                'correct_answer' => null,
                'explanation' => null,
            ],
            [
                'question_number' => 178,
                'part_code' => 'PART7',
                'content' => '',
                'options' => ['C' => 'Dr. Lee', 'D' => 'Ms. Tran'],
                'correct_answer' => 'C',
                'explanation' => 'Đoạn 2 nhắc tới Dr. Lee.',
            ],
        ]);
        $this->assertCount(1, $merged);
        $this->assertSame('Who will attend the meeting?', $merged[0]['content']);
        $this->assertCount(4, $merged[0]['options']);
        $this->assertSame('C', $merged[0]['correct_answer']);
    }

    public function test_password_protected_pdf_returns_friendly_validation_error_without_500(): void
    {
        $admin = User::factory()->create(['role' => 'ADMIN']);

        $this->app->bind(PdfLayoutExtractorInterface::class, fn () => new class implements PdfLayoutExtractorInterface
        {
            public function extract(string $pdfAbsolutePath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                throw new \RuntimeException('File PDF đang được bảo vệ bằng mật khẩu hoặc không thể trích xuất, vui lòng mở khóa PDF hoặc chuyển sang file .docx.');
            }
        });

        $resp = $this->actingAs($admin)->post(route('admin.questions.import.pdf-preview'), [
            'question_pdf' => UploadedFile::fake()->create('locked.pdf', 50, 'application/pdf'),
            'import_scope' => 'READING',
        ]);

        $resp->assertRedirect(route('admin.questions.bulk-import'));
        $resp->assertSessionHasErrors('question_pdf');
    }

    public function test_scan_part1_with_cover_and_directions_example_fragments_keeps_only_6_real_photos_for_q1_to_q6(): void
    {
        $this->seedToeicSections();
        $admin = User::factory()->create(['role' => 'ADMIN']);

        $this->app->bind(PdfLayoutExtractorInterface::class, fn () => new class implements PdfLayoutExtractorInterface
        {
            public function extract(string $pdfAbsolutePath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                if (str_ends_with($pdfAbsolutePath, 'answers.pdf')) {
                    $rows = ['STT | Transcript | Đáp án | Dịch'];
                    for ($q = 1; $q <= 6; $q++) {
                        $rows[] = "{$q} | (A) Opt A{$q} (B) Opt B{$q} (C) Opt C{$q} (D) Opt D{$q} | B | Dịch {$q}";
                    }

                    return [
                        'pages' => [[
                            'page_no' => 1, 'width' => 595, 'is_two_column' => false,
                            'blocks' => [],
                            'tables' => [['table_index' => 0, 'x0' => 20, 'y0' => 20, 'x1' => 550, 'y1' => 700, 'rows' => $rows, 'text' => implode("\n", $rows)]],
                            'images' => [],
                        ]],
                    ];
                }

                // Scan PDF: page 1 cover, page 2 Directions/Example (2 fragments), pages 3-5 = 6 real Part 1 photos
                $makeImg = fn (int $page, string $name): array => [
                    'file_name' => $name,
                    'relative_path' => "{$relativeImagePrefix}/{$name}",
                    'page_no' => $page,
                    'width' => 600, 'height' => 400,
                    'x0' => 40, 'y0' => 50, 'x1' => 550, 'y1' => 350,
                ];

                return [
                    'pages' => [
                        ['page_no' => 1, 'width' => 595, 'is_two_column' => false, 'blocks' => [], 'tables' => [], 'images' => []],
                        ['page_no' => 2, 'width' => 595, 'is_two_column' => false, 'blocks' => [], 'tables' => [], 'images' => [$makeImg(2, 'dir_frag1.png'), $makeImg(2, 'example_frag2.png')]],
                        ['page_no' => 3, 'width' => 595, 'is_two_column' => false, 'blocks' => [], 'tables' => [], 'images' => [$makeImg(3, 'real_q1.png'), $makeImg(3, 'real_q2.png')]],
                        ['page_no' => 4, 'width' => 595, 'is_two_column' => false, 'blocks' => [], 'tables' => [], 'images' => [$makeImg(4, 'real_q3.png'), $makeImg(4, 'real_q4.png')]],
                        ['page_no' => 5, 'width' => 595, 'is_two_column' => false, 'blocks' => [], 'tables' => [], 'images' => [$makeImg(5, 'real_q5.png'), $makeImg(5, 'real_q6.png')]],
                    ],
                ];
            }
        });

        $resp = $this->actingAs($admin)->post(route('admin.questions.import.pdf-preview'), [
            'question_pdf' => UploadedFile::fake()->create('scan_p1.pdf', 50, 'application/pdf'),
            'answer_pdf' => UploadedFile::fake()->create('script_p1.pdf', 20, 'application/pdf'),
            'import_scope' => 'LISTENING',
        ]);
        $resp->assertRedirect();
        $batchId = basename((string) $resp->headers->get('Location'));

        for ($q = 1; $q <= 6; $q++) {
            $row = PdfImportStagingQuestion::query()->where('import_session_id', $batchId)->where('question_number', $q)->firstOrFail();
            $this->assertStringEndsWith("real_q{$q}.png", (string) $row->media_url, "Question {$q} should receive real_q{$q}.png");
        }

        $reviewResp = $this->actingAs($admin)->get(route('admin.questions.import.review', ['batchId' => $batchId]));
        $reviewResp->assertOk();
        $reviewResp->assertSee('Có ảnh: 6');
    }

    public function test_reading_pdf_pair_parses_all_100_questions_part5_part6_part7_with_cross_page_answers_and_fallback_options(): void
    {
        $this->seedToeicSections();
        $admin = User::factory()->create(['role' => 'ADMIN']);

        $this->app->bind(PdfLayoutExtractorInterface::class, fn () => new class implements PdfLayoutExtractorInterface
        {
            public function extract(string $pdfAbsolutePath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                if (str_ends_with($pdfAbsolutePath, 'answers.pdf')) {
                    // Mô phỏng bảng 3 cột RC 10.pdf bị ngắt trang giữa số câu 111 -> Chọn (B) ở trang sau
                    $rowsP1 = ['STT | Nội dung đề | Đáp án và giải thích'];
                    for ($q = 101; $q <= 111; $q++) {
                        $ansText = $q === 111 ? '' : 'Chọn (B) Giải thích câu '.$q;
                        $rowsP1[] = "{$q} | Câu {$q} (A) Opt A{$q} (B) Opt B{$q} (C) Opt C{$q} (D) Opt D{$q} | {$ansText}";
                    }
                    $rowsP2 = [
                        ' | (C) Opt C111 (D) Opt D111 | Chọn (B) Giải thích tiếp câu 111',
                    ];
                    for ($q = 112; $q <= 200; $q++) {
                        $ansCol = $q >= 147 ? 'C' : '→ Chọn (C) Giải thích câu '.$q;
                        $rowsP2[] = "{$q} | Câu {$q} (A) Opt A{$q} (B) Opt B{$q} (C) Opt C{$q} (D) Opt D{$q} | {$ansCol}";
                    }

                    return [
                        'pages' => [
                            [
                                'page_no' => 1, 'width' => 595, 'is_two_column' => false,
                                'blocks' => [],
                                'tables' => [['table_index' => 0, 'x0' => 20, 'y0' => 20, 'x1' => 550, 'y1' => 780, 'rows' => $rowsP1, 'text' => implode("\n", $rowsP1)]],
                                'images' => [],
                            ],
                            [
                                'page_no' => 2, 'width' => 595, 'is_two_column' => false,
                                'blocks' => [],
                                'tables' => [['table_index' => 0, 'x0' => 20, 'y0' => 20, 'x1' => 550, 'y1' => 780, 'rows' => $rowsP2, 'text' => implode("\n", $rowsP2)]],
                                'images' => [],
                            ],
                        ],
                    ];
                }

                // Mô phỏng de10.pdf:
                // - Part 5 (101..130), trong đó câu 118 bị ngắt cột (chỉ có A, B ở cột 1; C, D ở cột 2), câu 122 chỉ có A, B ở đề (lấy bù C, D từ RC 10)
                $p5Col1 = ['PART 5'];
                for ($q = 101; $q <= 118; $q++) {
                    $p5Col1[] = "{$q}. Sample Part 5 stem {$q} -------.";
                    $p5Col1[] = "(A) Opt A{$q}";
                    $p5Col1[] = "(B) Opt B{$q}";
                    if ($q !== 118) {
                        $p5Col1[] = "(C) Opt C{$q}";
                        $p5Col1[] = "(D) Opt D{$q}";
                    }
                }
                $p5Col2 = [
                    '(C) Opt C118',
                    '(D) Opt D118',
                ];
                for ($q = 119; $q <= 130; $q++) {
                    $p5Col2[] = "{$q}. Sample Part 5 stem {$q} -------.";
                    $p5Col2[] = "(A) Opt A{$q}";
                    $p5Col2[] = "(B) Opt B{$q}";
                    if ($q !== 122) {
                        $p5Col2[] = "(C) Opt C{$q}";
                        $p5Col2[] = "(D) Opt D{$q}";
                    }
                }

                // - Part 6 (131..146): dạng "131." không có văn bản câu hỏi, chỉ có (A)..(D)
                $p6Lines = ['PART 6'];
                for ($g = 131; $g <= 146; $g += 4) {
                    $gEnd = $g + 3;
                    $p6Lines[] = "Questions {$g}-{$gEnd} refer to the following notice.";
                    $p6Lines[] = "Notice content for blanks {$g} to {$gEnd}.";
                    for ($q = $g; $q <= $gEnd; $q++) {
                        $p6Lines[] = "{$q}.";
                        $p6Lines[] = "(A) Opt A{$q} (B) Opt B{$q} (C) Opt C{$q} (D) Opt D{$q}";
                    }
                }

                // - Part 7 (147..200): các cụm Questions X-Y refer to...
                $p7Lines = ['PART 7'];
                $ranges = [
                    [147, 148], [149, 150], [151, 152], [153, 154], [155, 157],
                    [158, 160], [161, 163], [164, 167], [168, 171], [172, 175],
                    [176, 180], [181, 185], [186, 190], [191, 195], [196, 200],
                ];
                foreach ($ranges as [$rStart, $rEnd]) {
                    $p7Lines[] = "Questions {$rStart}-{$rEnd} refer to the following passage.";
                    $p7Lines[] = "Passage text for {$rStart}-{$rEnd}.";
                    for ($q = $rStart; $q <= $rEnd; $q++) {
                        $p7Lines[] = "{$q}. What is indicated about item {$q}?";
                        $p7Lines[] = "(A) Opt A{$q} (B) Opt B{$q} (C) Opt C{$q} (D) Opt D{$q}";
                    }
                }

                return [
                    'pages' => [
                        [
                            'page_no' => 1, 'width' => 595, 'is_two_column' => true,
                            'blocks' => [
                                ['x0' => 30, 'y0' => 40, 'x1' => 270, 'y1' => 760, 'column' => 'left', 'text' => implode("\n", $p5Col1)],
                                ['x0' => 300, 'y0' => 40, 'x1' => 560, 'y1' => 760, 'column' => 'right', 'text' => implode("\n", $p5Col2)],
                            ],
                            'tables' => [], 'images' => [],
                        ],
                        [
                            'page_no' => 2, 'width' => 595, 'is_two_column' => false,
                            'blocks' => [
                                ['x0' => 30, 'y0' => 40, 'x1' => 560, 'y1' => 760, 'column' => 'single', 'text' => implode("\n", $p6Lines)],
                            ],
                            'tables' => [], 'images' => [],
                        ],
                        [
                            'page_no' => 3, 'width' => 595, 'is_two_column' => false,
                            'blocks' => [
                                ['x0' => 30, 'y0' => 40, 'x1' => 560, 'y1' => 760, 'column' => 'single', 'text' => implode("\n", $p7Lines)],
                            ],
                            'tables' => [], 'images' => [],
                        ],
                    ],
                ];
            }
        });

        $resp = $this->actingAs($admin)->post(route('admin.questions.import.pdf-preview'), [
            'question_pdf' => UploadedFile::fake()->create('de10.pdf', 100, 'application/pdf'),
            'answer_pdf' => UploadedFile::fake()->create('RC 10.pdf', 100, 'application/pdf'),
            'import_scope' => 'FULL_LR',
        ]);
        $resp->assertRedirect();
        $batchId = basename((string) $resp->headers->get('Location'));

        $session = PdfImportSession::query()->where('import_session_id', $batchId)->firstOrFail();
        $this->assertSame('READING', $session->import_scope);
        $this->assertSame(100, $session->summary_json['total_questions']);
        $this->assertSame(30, $session->summary_json['part_counts']['PART5']);
        $this->assertSame(16, $session->summary_json['part_counts']['PART6']);
        $this->assertSame(54, $session->summary_json['part_counts']['PART7']);
        $this->assertSame(0, $session->summary_json['error_questions']);

        $allRows = PdfImportStagingQuestion::query()
            ->where('import_session_id', $batchId)
            ->orderBy('question_number')
            ->get();
        $this->assertCount(100, $allRows);

        foreach ($allRows as $row) {
            $this->assertCount(4, $row->options_json ?? [], "Question {$row->question_number} missing options");
            $this->assertContains($row->correct_answer, ['A', 'B', 'C', 'D'], "Question {$row->question_number} missing correct_answer");
        }

        $q111 = $allRows->firstWhere('question_number', 111);
        $this->assertSame('B', $q111->correct_answer);
        $q118 = $allRows->firstWhere('question_number', 118);
        $this->assertSame('Opt C118', $q118->options_json['C']);
        $q122 = $allRows->firstWhere('question_number', 122);
        $this->assertSame('Opt D122', $q122->options_json['D']);
        $q131 = $allRows->firstWhere('question_number', 131);
        $this->assertSame('PART6', $q131->part_code);
        $this->assertSame('Blank 131', $q131->content);
    }

    public function test_unified_preview_returns_guidance_when_scanned_pdf_has_no_text_layer(): void
    {
        $this->seedToeicSections();
        $admin = User::factory()->admin()->create();

        $this->app->bind(PdfLayoutExtractorInterface::class, static fn () => new class implements PdfLayoutExtractorInterface
        {
            public function extract(string $pdfPath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                return [
                    'page_count' => 1,
                    'pages' => [
                        ['page_no' => 1, 'width' => 612, 'height' => 792, 'blocks' => [], 'tables' => [], 'images' => []],
                    ],
                ];
            }
        });

        $pdfFile = UploadedFile::fake()->create('scanned_only.pdf', 100, 'application/pdf');
        $resp = $this->actingAs($admin)->post(route('admin.questions.import.unified-preview'), [
            'import_file' => $pdfFile,
            'import_scope' => 'AUTO',
            'publish_status' => 'ACTIVE',
        ]);

        $resp->assertRedirect(route('admin.questions.bulk-import'));
        $resp->assertSessionHasErrors('import_file');
    }

    public function test_unified_preview_succeeds_for_pdf_and_redirects_to_staging_review(): void
    {
        $this->seedToeicSections();
        $admin = User::factory()->admin()->create();

        $this->app->bind(PdfLayoutExtractorInterface::class, static fn () => new class implements PdfLayoutExtractorInterface
        {
            public function extract(string $pdfPath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                return [
                    'page_count' => 1,
                    'pages' => [
                        [
                            'page_no' => 1,
                            'width' => 612,
                            'height' => 792,
                            'blocks' => [
                                ['x0' => 40.0, 'y0' => 50.0, 'x1' => 300.0, 'y1' => 90.0, 'column' => 'left', 'text' => "101. The manager ------- the report.\n(A) sign (B) signed (C) signing (D) signature"],
                            ],
                            'tables' => [],
                            'images' => [],
                        ],
                    ],
                ];
            }
        });

        $pdfFile = UploadedFile::fake()->create('de_reading.pdf', 100, 'application/pdf');
        $resp = $this->actingAs($admin)->post(route('admin.questions.import.unified-preview'), [
            'import_file' => $pdfFile,
            'import_scope' => 'READING',
            'publish_status' => 'ACTIVE',
        ]);

        $resp->assertRedirect();
        $reviewUrl = (string) $resp->headers->get('Location');
        $this->assertStringContainsString('/admin/questions/import/review/', $reviewUrl);

        $reviewPage = $this->actingAs($admin)->get($reviewUrl);
        $reviewPage->assertOk();
        $reviewPage->assertSee('de_reading.pdf');
    }

    public function test_part4_83_85_deduplicates_repeated_question_and_does_not_absorb_86_and_98_100_keeps_3_after_table(): void
    {
        $this->seedToeicSections();
        $admin = User::factory()->admin()->create();

        $this->app->bind(PdfLayoutExtractorInterface::class, static fn () => new class implements PdfLayoutExtractorInterface
        {
            public function extract(string $pdfPath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                if (str_contains(basename($pdfPath), 'answers')) {
                    return [
                        'page_count' => 1,
                        'pages' => [[
                            'page_no' => 1,
                            'width' => 612,
                            'height' => 792,
                            'blocks' => [
                                ['x0' => 40, 'y0' => 40, 'x1' => 500, 'y1' => 80, 'column' => 'single', 'text' => '83 A workshop on soil testing is described here.'],
                                ['x0' => 40, 'y0' => 90, 'x1' => 500, 'y1' => 140, 'column' => 'single', 'text' => "84. (B)\n85. (C)\n98. (D)\n99. (B)\n100. (C)"],
                            ],
                            'tables' => [],
                            'images' => [],
                        ]],
                    ];
                }

                return [
                    'page_count' => 1,
                    'pages' => [[
                        'page_no' => 1,
                        'width' => 612,
                        'height' => 792,
                        'blocks' => [
                            [
                                'x0' => 40.0,
                                'y0' => 50.0,
                                'x1' => 500.0,
                                'y1' => 220.0,
                                'column' => 'single',
                                'text' => "Questions 83-85 refer to the following talk.\n"
                                    ."83. What is the topic of the workshop?\n(A) Budget planning\n(B) Safety rules\n(C) Marketing\n(D) Software\n"
                                    ."84. What is the topic of the workshop?\n(A) Budget planning\n(B) Safety rules\n(C) Marketing\n(D) Software\n"
                                    ."85. When will the session end?\n(A) 2 PM\n(B) 3 PM\n(C) 4 PM\n(D) 5 PM\n"
                                    ."86. Who is the speaker?\n(A) A chef\n(B) A pilot\n(C) An engineer\n(D) A nurse",
                            ],
                            [
                                'x0' => 40.0,
                                'y0' => 260.0,
                                'x1' => 500.0,
                                'y1' => 300.0,
                                'column' => 'single',
                                'text' => 'Questions 98-100 refer to the following chart.',
                            ],
                            [
                                'x0' => 40.0,
                                'y0' => 430.0,
                                'x1' => 500.0,
                                'y1' => 580.0,
                                'column' => 'single',
                                'text' => "99. Which month has the highest sample count?\n(A) May\n(B) June\n(C) July\n(D) August\n"
                                    ."100. What should listeners do next?\n(A) Submit a form\n(B) Call a lab\n(C) Send an e-mail\n(D) Attend a meeting",
                            ],
                        ],
                        'tables' => [[
                            'x0' => 40.0,
                            'y0' => 320.0,
                            'x1' => 500.0,
                            'y1' => 410.0,
                            'text' => "Soil Sampling Timeline\nMonth | Count\nJune | 45\n98. What is the chart about?\n(A) Sales\n(B) Attendance\n(C) Weather\n(D) Soil samples",
                            'rows' => ['Soil Sampling Timeline', 'Month | Count', 'June | 45'],
                        ]],
                        'images' => [],
                    ]],
                ];
            }
        });

        $resp = $this->actingAs($admin)->post(route('admin.questions.import.unified-preview'), [
            'import_file' => UploadedFile::fake()->create('de_p4.pdf', 100, 'application/pdf'),
            'answer_file' => UploadedFile::fake()->create('answers_p4.pdf', 100, 'application/pdf'),
            'import_scope' => 'LISTENING',
            'publish_status' => 'ACTIVE',
        ]);

        $resp->assertRedirect();
        $batchId = basename((string) $resp->headers->get('Location'));
        $staging = app(DocxToStandardXmlService::class)->getStagingPayload($batchId);
        $this->assertIsArray($staging);

        // 1. Cụm 83-85 bị loại bỏ bản sao 84 trùng nội dung với 83 (chỉ còn 83 & 85 => gắn cờ sai sĩ số cụm 3 câu!), và KHÔNG hút câu 86 vào cụm 83-85!
        $set8385 = collect($staging['sets'])->first(fn (array $s): bool => str_contains((string) ($s['title'] ?? ''), '83-85'));
        $this->assertIsArray($set8385);
        $seqs8385 = array_column($set8385['questions'], 'seq');
        $this->assertNotContains(86, $seqs8385);
        $this->assertNotEmpty($set8385['errors']);
        $this->assertStringContainsString('Cụm Questions 83–85 yêu cầu 3 câu', implode(' ', $set8385['errors']));

        // 2. Câu 83 có dòng "83 A workshop..." KHÔNG bị gán nhầm 'A' -> phải là null!
        $q83 = collect($set8385['questions'])->firstWhere('seq', 83);
        $this->assertNull($q83['correct']);

        // 3. Cụm 98-100 có bảng Soil Sampling Timeline vẫn bắt đủ cả 3 câu 98, 99, 100 và giữ bảng trong stimulus
        $set98100 = collect($staging['sets'])->first(fn (array $s): bool => str_contains((string) ($s['title'] ?? ''), '98-100'));
        $this->assertIsArray($set98100);
        $this->assertCount(3, $set98100['questions']);
        $this->assertSame([98, 99, 100], array_column($set98100['questions'], 'seq'));
        $this->assertStringContainsString('Soil Sampling Timeline', (string) ($set98100['stimulus'] ?? ''));

        // 4. Chặn commit khi còn cụm sai sĩ số / câu thiếu đáp án đúng
        $commitResp = $this->actingAs($admin)->post(route('admin.questions.import.commit', ['batchId' => $batchId]), [
            'payload_json' => json_encode($staging['sets'], JSON_UNESCAPED_UNICODE),
            'publish_status' => 'ACTIVE',
        ]);
        $commitResp->assertRedirect(route('admin.questions.import.review', ['batchId' => $batchId]));
        $commitResp->assertSessionHasErrors('commit');
        $this->assertSame(0, Question::query()->count());
    }

    public function test_reading_pdf_with_interleaved_vietnamese_explanations_and_html_table_groups_part6_and_part7_cleanly(): void
    {
        $this->seedToeicSections();
        $admin = User::factory()->admin()->create();

        $blocks = [];
        $y = 50.0;
        for ($i = 101; $i <= 130; $i++) {
            $blocks[] = [
                'x0' => 40.0, 'y0' => $y, 'x1' => 260.0, 'y1' => $y + 8, 'column' => 'left',
                'text' => "{$i}. Question {$i} stem ------- here.\n(A) optA{$i} (B) optB{$i} (C) optC{$i} (D) optD{$i}\nGiải thích chi tiết\n(A) optA{$i} → Sai.\nChọn (B)",
            ];
            $y += 10.0;
        }
        for ($start = 131; $start <= 143; $start += 4) {
            $end = $start + 3;
            $blocks[] = [
                'x0' => 40.0, 'y0' => $y, 'x1' => 500.0, 'y1' => $y + 15, 'column' => 'single',
                'text' => "Questions {$start}-{$end} refer to the following notice.\nEnglish passage for {$start}-{$end}.",
            ];
            $y += 20.0;
            for ($q = $start; $q <= $end; $q++) {
                $blocks[] = [
                    'x0' => 40.0, 'y0' => $y, 'x1' => 500.0, 'y1' => $y + 10, 'column' => 'single',
                    'text' => "{$q}.\n(A) A{$q} (B) B{$q} (C) C{$q} (D) D{$q}\nDịch nghĩa: Phương án C phù hợp ngữ cảnh.\nĐáp án: C",
                ];
                $y += 12.0;
            }
        }

        // Part 7 (147-200 = 54 câu) with HTML table in stimulus of 176-180 and interleaved Vietnamese explanation with "(A) ... -> Sai" + standalone "D"
        $part7Ranges = [
            [147, 148], [149, 150], [151, 152], [153, 155], [156, 158],
            [159, 161], [162, 164], [165, 167], [168, 171], [172, 175],
            [176, 180], [181, 185], [186, 190], [191, 195], [196, 200],
        ];

        $tables = [];
        foreach ($part7Ranges as [$rStart, $rEnd]) {
            $blocks[] = [
                'x0' => 40.0, 'y0' => $y, 'x1' => 500.0, 'y1' => $y + 15, 'column' => 'single',
                'text' => "Questions {$rStart}-{$rEnd} refer to the following schedule.\nPlease review the schedule below.",
            ];
            $y += 20.0;
            if ($rStart === 176) {
                $tables[] = [
                    'x0' => 40.0, 'y0' => $y, 'x1' => 500.0, 'y1' => $y + 25,
                    'text' => "Item | Price\nDesk | $200",
                    'html' => '<table><thead><tr><th>Item</th><th>Price</th></tr></thead><tbody><tr><td>Desk</td><td>$200</td></tr></tbody></table>',
                ];
                $y += 30.0;
            }
            for ($q = $rStart; $q <= $rEnd; $q++) {
                $blocks[] = [
                    'x0' => 40.0, 'y0' => $y, 'x1' => 500.0, 'y1' => $y + 12, 'column' => 'single',
                    'text' => "{$q}. What is indicated in {$q}?\n(A) A{$q} (B) B{$q} (C) C{$q} (D) D{$q}\nGiải thích: (A) không đúng → Sai.\nD",
                ];
                $y += 15.0;
            }
        }

        $this->app->bind(PdfLayoutExtractorInterface::class, static fn () => new class($blocks, $tables) implements PdfLayoutExtractorInterface
        {
            public function __construct(private array $blocks, private array $tables) {}

            public function extract(string $pdfPath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                return [
                    'page_count' => 1,
                    'pages' => [[
                        'page_no' => 1,
                        'width' => 612,
                        'height' => 900,
                        'is_two_column' => false,
                        'blocks' => $this->blocks,
                        'tables' => $this->tables,
                        'images' => [],
                    ]],
                ];
            }
        });

        $resp = $this->actingAs($admin)->post(route('admin.questions.import.unified-preview'), [
            'import_file' => UploadedFile::fake()->create('de10.pdf', 150, 'application/pdf'),
            'import_scope' => 'READING',
            'publish_status' => 'ACTIVE',
        ]);
        $resp->assertRedirect();
        $batchId = basename((string) $resp->headers->get('Location'));

        $staging = app(DocxToStandardXmlService::class)->getStagingPayload($batchId);
        $this->assertIsArray($staging);
        $this->assertSame(100, $staging['summary']['total_questions']);

        // Part 6: 4 cụm x 4 câu, có stimulus, content là "Blank X"
        $part6Sets = collect($staging['sets'])->where('part', 'PART6')->values();
        $this->assertCount(4, $part6Sets);
        foreach ($part6Sets as $p6Set) {
            $this->assertCount(4, $p6Set['questions']);
            $this->assertStringContainsString('English passage', (string) ($p6Set['stimulus'] ?? ''));
            $this->assertSame('Blank '.$p6Set['questions'][0]['seq'], $p6Set['questions'][0]['content']);
            $this->assertSame('C', $p6Set['questions'][0]['correct']);
        }

        // Part 7 cụm 176-180: đủ 5 câu, chứa <table> trong stimulus, bắt đúng 'D' chứ không bắt nhầm '(A)' trong "(A) không đúng -> Sai"
        $set176 = collect($staging['sets'])->first(fn (array $s): bool => str_contains((string) ($s['title'] ?? ''), '176-180'));
        $this->assertIsArray($set176);
        $this->assertCount(5, $set176['questions']);
        $this->assertStringContainsString('<table><thead><tr><th>Item</th><th>Price</th></tr></thead>', (string) ($set176['stimulus'] ?? ''));
        $this->assertSame('D', $set176['questions'][0]['correct']);
    }

    public function test_cross_page_stitching_repairs_split_option_d_part2_options_part3_stem_and_unclosed_answer_paren(): void
    {
        $this->seedToeicSections();
        $admin = User::factory()->admin()->create();

        $this->app->bind(PdfLayoutExtractorInterface::class, static fn () => new class implements PdfLayoutExtractorInterface
        {
            public function extract(string $pdfPath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                if (str_contains(basename($pdfPath), 'answers')) {
                    return [
                        'page_count' => 1,
                        'pages' => [[
                            'page_no' => 1,
                            'width' => 612,
                            'height' => 792,
                            'blocks' => [
                                ['x0' => 40, 'y0' => 50, 'x1' => 500, 'y1' => 120, 'column' => 'single', 'text' => "6. (D)\n13. (B)\n32. (A)\n33. (C)\n34. (D)\n88 (B"],
                            ],
                            'tables' => [],
                            'images' => [],
                        ]],
                    ];
                }

                return [
                    'page_count' => 2,
                    'pages' => [
                        [
                            'page_no' => 1,
                            'width' => 612,
                            'height' => 792,
                            'blocks' => [
                                ['x0' => 40, 'y0' => 50, 'x1' => 500, 'y1' => 150, 'column' => 'single', 'text' => "6.\n(A) Boats are docked.\n(B) People are swimming.\n(C) Trees are blocking a road.\n(D) There are buildings along the side of a"],
                            ],
                            'tables' => [],
                            'images' => [['file_name' => 'p1_6.png', 'relative_path' => 'storage/staging/fake/p1_6.png', 'page_no' => 1, 'width' => 300, 'height' => 200, 'x0' => 40, 'y0' => 20, 'x1' => 240, 'y1' => 120]],
                        ],
                        [
                            'page_no' => 2,
                            'width' => 612,
                            'height' => 792,
                            'blocks' => [
                                ['x0' => 40, 'y0' => 20, 'x1' => 500, 'y1' => 40, 'column' => 'single', 'text' => "ETS 2026\nTEST 10\nriver."],
                                ['x0' => 40, 'y0' => 60, 'x1' => 500, 'y1' => 120, 'column' => 'single', 'text' => "13. Where is the nearest subway station?\n(A) Across from the bank."],
                                ['x0' => 40, 'y0' => 130, 'x1' => 500, 'y1' => 170, 'column' => 'single', 'text' => "(B) At 2:00 PM.\n(C) Yes, I took the train."],
                                ['x0' => 40, 'y0' => 200, 'x1' => 500, 'y1' => 250, 'column' => 'single', 'text' => "Questions 32-34 refer to the following conversation.\n32. What is the speakers’ business"],
                                ['x0' => 40, 'y0' => 260, 'x1' => 500, 'y1' => 420, 'column' => 'single', 'text' => "planning to do in June?\n(A) Open a branch\n(B) Hire staff\n(C) Move offices\n(D) Launch a site\n33. What does the woman ask about?\n(A) A1 (B) B1 (C) C1 (D) D1\n34. What will the man send?\n(A) A2 (B) B2 (C) C2 (D) D2"],
                                ['x0' => 40, 'y0' => 450, 'x1' => 500, 'y1' => 520, 'column' => 'single', 'text' => "88. Why did the speaker call?\n(A) To cancel\n(B) To confirm\n(C) To order\n(D) To complain"],
                            ],
                            'tables' => [],
                            'images' => [],
                        ],
                    ],
                ];
            }
        });

        $resp = $this->actingAs($admin)->post(route('admin.questions.import.unified-preview'), [
            'import_file' => UploadedFile::fake()->create('de10_split.pdf', 100, 'application/pdf'),
            'answer_file' => UploadedFile::fake()->create('answers_split.pdf', 100, 'application/pdf'),
            'import_scope' => 'LISTENING',
            'publish_status' => 'ACTIVE',
        ]);

        $resp->assertRedirect();
        $batchId = basename((string) $resp->headers->get('Location'));
        $staging = app(DocxToStandardXmlService::class)->getStagingPayload($batchId);
        $this->assertIsArray($staging);

        $allQuestions = [];
        foreach ($staging['sets'] as $s) {
            foreach ($s['questions'] as $q) {
                $allQuestions[(int) $q['seq']] = $q;
            }
        }

        // 1. Câu 6 nối trọn vẹn "There are buildings along the side of a river."
        $this->assertSame('There are buildings along the side of a river.', $allQuestions[6]['options']['D']);

        // 2. Câu 13 giữ đủ 3 phương án A, B, C xuyên trang
        $this->assertCount(3, $allQuestions[13]['options']);
        $this->assertSame('At 2:00 PM.', $allQuestions[13]['options']['B']);
        $this->assertSame('Yes, I took the train.', $allQuestions[13]['options']['C']);

        // 3. Câu 32 nối trọn vẹn thân câu hỏi xuyên trang
        $this->assertSame('What is the speakers’ business planning to do in June?', $allQuestions[32]['content']);

        // 4. Câu 88 bắt đúng 'B' dù bị mất dấu ')' ở "88 (B"
        $this->assertSame('B', $allQuestions[88]['correct']);
    }

    public function test_rc9_distractor_analysis_does_not_override_correct_and_part6_part7_keep_stimulus(): void
    {
        $this->seedToeicSections();
        $admin = User::factory()->admin()->create();

        $questionDoc = [
            'page_count' => 2,
            'pages' => [
                [
                    'page_no' => 1,
                    'width' => 595.0,
                    'height' => 842.0,
                    'is_two_column' => false,
                    'blocks' => [
                        ['x0' => 40, 'y0' => 50, 'x1' => 550, 'y1' => 120, 'text' => "PART 5\n101. The manager ------- the report yesterday.\n(A) reviewed (B) recording (C) attends (D) conducts"],
                        ['x0' => 40, 'y0' => 140, 'x1' => 550, 'y1' => 300, 'text' => "PART 6\nQuestions 131-134 refer to the following memo.\nAll employees must submit their travel receipts by Friday.\n131. (A) submit (B) submitted (C) submitting (D) submission\n132. (A) at (B) on (C) in (D) by\n133. (A) quickly (B) quick (C) quicker (D) quickest\n134. (A) Therefore (B) However (C) In addition (D) Otherwise"],
                    ],
                    'tables' => [],
                    'images' => [],
                ],
                [
                    'page_no' => 2,
                    'width' => 595.0,
                    'height' => 842.0,
                    'is_two_column' => false,
                    'blocks' => [
                        ['x0' => 40, 'y0' => 50, 'x1' => 550, 'y1' => 260, 'text' => "PART 7\nQuestions 167-168 refer to the following notice.\nThe Main Street Library will close at 5:00 P.M. on Tuesday for electrical maintenance.\n167. Why will the library close early?\n(A) For a staff meeting (B) For a holiday (C) For a book fair (D) For electrical maintenance\n168. When will the closure occur?\n(A) Monday (B) Wednesday (C) Tuesday (D) Friday"],
                        ['x0' => 40, 'y0' => 280, 'x1' => 550, 'y1' => 480, 'text' => "Questions 171-172 refer to the following email.\nFrom: hr@company.com\nPlease complete the annual safety training before June 30.\n171. What is the email mainly about?\n(A) A new cafeteria menu (B) Office relocation (C) Annual safety training (D) Parking permits\n172. What is the deadline?\n(A) June 30 (B) July 15 (C) May 1 (D) August 10"],
                    ],
                    'tables' => [],
                    'images' => [],
                ],
            ],
        ];

        $answerDoc = [
            'page_count' => 1,
            'pages' => [
                [
                    'page_no' => 1,
                    'width' => 595.0,
                    'height' => 842.0,
                    'is_two_column' => false,
                    'blocks' => [
                        ['x0' => 40, 'y0' => 50, 'x1' => 550, 'y1' => 250, 'text' => "101. Cần động từ chia quá khứ.\n● (B) recording (sai thì)\n(D) conducts (sai nghĩa)\nĐáp án (B) sai vì không hợp ngữ cảnh.\nĐáp án đúng: A\n131. ● (A) submit (sai)\nChọn (B)\n132. Chọn (D)\n133. Chọn (A)\n134. Chọn (C)"],
                    ],
                    'tables' => [
                        [
                            'table_index' => 0,
                            'x0' => 40,
                            'y0' => 260,
                            'x1' => 550,
                            'y1' => 600,
                            'rows' => [
                                'STT | Câu hỏi & Giải thích | Đáp án',
                                '167 | Vì sao thư viện đóng cửa sớm? ● (B) sai | Chọn (D)',
                                "168 | Khi nào thư viện đóng cửa?\n● (A) sai\nC | ",
                                '171 | Email nói về điều gì? | Đáp án đúng: C',
                                "172 | Hạn chót là khi nào?\nA | ",
                            ],
                            'text' => "STT | Câu hỏi & Giải thích | Đáp án\n167 | Vì sao thư viện đóng cửa sớm? ● (B) sai | Chọn (D)\n168 | Khi nào thư viện đóng cửa?\n● (A) sai\nC | \n171 | Email nói về điều gì? | Đáp án đúng: C\n172 | Hạn chót là khi nào?\nA | ",
                        ],
                    ],
                    'images' => [],
                ],
            ],
        ];

        $this->app->bind(PdfLayoutExtractorInterface::class, static fn () => new class($questionDoc, $answerDoc) implements PdfLayoutExtractorInterface
        {
            /**
             * @param  array<string, mixed>  $questionDoc
             * @param  array<string, mixed>  $answerDoc
             */
            public function __construct(
                private array $questionDoc,
                private array $answerDoc,
            ) {}

            public function extract(string $pdfPath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                return str_contains(basename($pdfPath), 'answers') ? $this->answerDoc : $this->questionDoc;
            }
        });

        $resp = $this->actingAs($admin)->post(route('admin.questions.import.unified-preview'), [
            'import_file' => UploadedFile::fake()->create('de9.pdf', 100, 'application/pdf'),
            'answer_file' => UploadedFile::fake()->create('RC 9.pdf', 100, 'application/pdf'),
            'import_scope' => 'READING',
            'publish_status' => 'ACTIVE',
        ]);

        $resp->assertRedirect();
        $batchId = basename((string) $resp->headers->get('Location'));
        $staging = app(DocxToStandardXmlService::class)->getStagingPayload($batchId);
        $this->assertIsArray($staging);

        $allQuestions = [];
        $part6Set = null;
        $part7Sets = [];
        foreach ($staging['sets'] as $s) {
            if ($s['part'] === 'PART6') {
                $part6Set = $s;
            } elseif ($s['part'] === 'PART7') {
                $part7Sets[] = $s;
            }
            foreach ($s['questions'] as $q) {
                $allQuestions[(int) $q['seq']] = $q;
            }
        }

        // 1. Đáp án đúng không bị ghi đè bởi dòng loại trừ "● (B)..." hay "Đáp án (B) sai"
        $this->assertSame('A', $allQuestions[101]['correct']);
        $this->assertSame('B', $allQuestions[131]['correct']);
        $this->assertSame('D', $allQuestions[132]['correct']);
        $this->assertSame('A', $allQuestions[133]['correct']);
        $this->assertSame('C', $allQuestions[134]['correct']);
        $this->assertSame('D', $allQuestions[167]['correct']);
        $this->assertSame('C', $allQuestions[168]['correct']);
        $this->assertSame('C', $allQuestions[171]['correct']);
        $this->assertSame('A', $allQuestions[172]['correct']);

        // 2. Part 6 gom đủ 4 câu với stimulus và Blank 131..134
        $this->assertNotNull($part6Set);
        $this->assertCount(4, $part6Set['questions']);
        $this->assertStringContainsString('All employees must submit their travel receipts by Friday.', (string) $part6Set['stimulus']);
        $this->assertSame('Blank 131', $allQuestions[131]['content']);

        // 3. Part 7 cụm 2 cụm (167-168, 171-172) kèm stimulus đầy đủ
        $this->assertCount(2, $part7Sets);
        $this->assertStringContainsString('Main Street Library', (string) $part7Sets[0]['stimulus']);
        $this->assertStringContainsString('annual safety training', (string) $part7Sets[1]['stimulus']);
    }

    public function test_part1_empty_content_receives_all_6_answers_and_reading_recovers_table_and_truncated_options(): void
    {
        $this->seedToeicSections();
        $admin = User::factory()->admin()->create();

        // Case 1: Part 1 (1..6) content rỗng (scan/image-only) + 6 đáp án từ bảng lời giải
        $part1QuestionDoc = [
            'page_count' => 1,
            'pages' => [[
                'page_no' => 1,
                'width' => 595.0,
                'height' => 842.0,
                'is_two_column' => false,
                'blocks' => [],
                'tables' => [],
                'images' => [
                    ['relative_path' => 'storage/staging/p1_1.jpg', 'y0' => 50, 'x0' => 50, 'width' => 300, 'height' => 200],
                    ['relative_path' => 'storage/staging/p1_2.jpg', 'y0' => 260, 'x0' => 50, 'width' => 300, 'height' => 200],
                    ['relative_path' => 'storage/staging/p1_3.jpg', 'y0' => 470, 'x0' => 50, 'width' => 300, 'height' => 200],
                    ['relative_path' => 'storage/staging/p1_4.jpg', 'y0' => 50, 'x0' => 360, 'width' => 300, 'height' => 200],
                    ['relative_path' => 'storage/staging/p1_5.jpg', 'y0' => 260, 'x0' => 360, 'width' => 300, 'height' => 200],
                    ['relative_path' => 'storage/staging/p1_6.jpg', 'y0' => 470, 'x0' => 360, 'width' => 300, 'height' => 200],
                ],
            ]],
        ];
        $part1AnswerDoc = [
            'page_count' => 1,
            'pages' => [[
                'page_no' => 1,
                'width' => 595.0,
                'height' => 842.0,
                'is_two_column' => false,
                'blocks' => [],
                'tables' => [[
                    'table_index' => 0,
                    'x0' => 40,
                    'y0' => 50,
                    'x1' => 550,
                    'y1' => 600,
                    'rows' => [
                        'STT | Transcript | Đáp án | Dịch nghĩa',
                        '1 | (A) A1 (B) B1 (C) C1 (D) D1 | A | Dịch 1',
                        '2 | (A) A2 (B) B2 (C) C2 (D) D2 | Chọn (B) | Dịch 2',
                        '3 | (A) A3 (B) B3 (C) C3 (D) D3 | C | Dịch 3',
                        '4 | (A) A4 (B) B4 (C) C4 (D) D4 | Đáp án đúng: D | Dịch 4',
                        '5 | (A) A5 (B) B5 (C) C5 (D) D5 | B | Dịch 5',
                        '6 | (A) A6 (B) B6 (C) C6 (D) D6 | (C) | Dịch 6',
                    ],
                    'text' => '',
                ]],
                'images' => [],
            ]],
        ];

        $this->app->bind(PdfLayoutExtractorInterface::class, static fn () => new class($part1QuestionDoc, $part1AnswerDoc) implements PdfLayoutExtractorInterface
        {
            /**
             * @param  array<string, mixed>  $qDoc
             * @param  array<string, mixed>  $aDoc
             */
            public function __construct(private array $qDoc, private array $aDoc) {}

            public function extract(string $pdfPath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                return str_contains(basename($pdfPath), 'answers') ? $this->aDoc : $this->qDoc;
            }
        });

        $p1Resp = $this->actingAs($admin)->post(route('admin.questions.import.unified-preview'), [
            'import_file' => UploadedFile::fake()->create('de1_p1.pdf', 100, 'application/pdf'),
            'answer_file' => UploadedFile::fake()->create('answers_p1.pdf', 100, 'application/pdf'),
            'import_scope' => 'LISTENING',
            'publish_status' => 'ACTIVE',
        ]);
        $p1Resp->assertRedirect();
        $p1Staging = app(DocxToStandardXmlService::class)->getStagingPayload(basename((string) $p1Resp->headers->get('Location')));
        $this->assertIsArray($p1Staging);

        $p1Questions = [];
        foreach ($p1Staging['sets'] as $s) {
            foreach ($s['questions'] as $q) {
                $p1Questions[(int) $q['seq']] = $q;
            }
        }
        $this->assertSame('A', $p1Questions[1]['correct']);
        $this->assertSame('B', $p1Questions[2]['correct']);
        $this->assertSame('C', $p1Questions[3]['correct']);
        $this->assertSame('D', $p1Questions[4]['correct']);
        $this->assertSame('B', $p1Questions[5]['correct']);
        $this->assertSame('C', $p1Questions[6]['correct']);

        // Case 2 & 3: Reading Part 7 có <table> trong stimulus + bù option bị thiếu/cắt chữ (câu 129, 190) từ RC
        $readingQDoc = [
            'page_count' => 1,
            'pages' => [[
                'page_no' => 1,
                'width' => 595.0,
                'height' => 842.0,
                'is_two_column' => false,
                'blocks' => [
                    ['x0' => 40, 'y0' => 40, 'x1' => 550, 'y1' => 110, 'text' => "PART 5\n129. Please submit the form ------- Friday.\n(A) on (B) in"],
                    ['x0' => 40, 'y0' => 130, 'x1' => 550, 'y1' => 180, 'text' => "PART 7\nQuestions 189-190 refer to the following schedule."],
                    ['x0' => 40, 'y0' => 300, 'x1' => 550, 'y1' => 460, 'text' => "189. Where is the keynote held?\n(A) Room A (B) Room B (C) Room C (D) Room D\n190. When does the workshop start?\n(A) At 10:00\n(B) At 11:00 A.M.\n(C) At 1:00 P.M.\n(D) At 3:00 P.M."],
                ],
                'tables' => [[
                    'table_index' => 0,
                    'x0' => 40,
                    'y0' => 190,
                    'x1' => 550,
                    'y1' => 280,
                    'rows' => ['Time | Session', '10:00 A.M. | Workshop'],
                    'text' => "Time | Session\n10:00 A.M. | Workshop",
                    'html' => '<table class="table table-bordered"><thead><tr><th>Time</th><th>Session</th></tr></thead><tbody><tr><td>10:00 A.M.</td><td>Workshop</td></tr></tbody></table>',
                ]],
                'images' => [],
            ]],
        ];
        $readingADoc = [
            'page_count' => 1,
            'pages' => [[
                'page_no' => 1,
                'width' => 595.0,
                'height' => 842.0,
                'is_two_column' => false,
                'blocks' => [
                    ['x0' => 40, 'y0' => 40, 'x1' => 550, 'y1' => 240, 'text' => "129. (A) on (B) in (C) at (D) by\n→ Chọn (D)\n189. Chọn (B)\n190. (A) At 10:00 A.M. (B) At 11:00 A.M. (C) At 1:00 P.M. (D) At 3:00 P.M.\nĐáp án đúng: A"],
                ],
                'tables' => [],
                'images' => [],
            ]],
        ];

        $this->app->bind(PdfLayoutExtractorInterface::class, static fn () => new class($readingQDoc, $readingADoc) implements PdfLayoutExtractorInterface
        {
            /**
             * @param  array<string, mixed>  $qDoc
             * @param  array<string, mixed>  $aDoc
             */
            public function __construct(private array $qDoc, private array $aDoc) {}

            public function extract(string $pdfPath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                return str_contains(basename($pdfPath), 'answers') ? $this->aDoc : $this->qDoc;
            }
        });

        $rResp = $this->actingAs($admin)->post(route('admin.questions.import.unified-preview'), [
            'import_file' => UploadedFile::fake()->create('de_reading.pdf', 100, 'application/pdf'),
            'answer_file' => UploadedFile::fake()->create('answers_reading.pdf', 100, 'application/pdf'),
            'import_scope' => 'READING',
            'publish_status' => 'ACTIVE',
        ]);
        $rResp->assertRedirect();
        $rStaging = app(DocxToStandardXmlService::class)->getStagingPayload(basename((string) $rResp->headers->get('Location')));
        $this->assertIsArray($rStaging);

        $rQuestions = [];
        $set189 = null;
        foreach ($rStaging['sets'] as $s) {
            if ($s['part'] === 'PART7') {
                $set189 = $s;
            }
            foreach ($s['questions'] as $q) {
                $rQuestions[(int) $q['seq']] = $q;
            }
        }

        // Bù đủ option C/D cho câu 129 và khôi phục option A bị cắt chữ ở câu 190
        $this->assertSame('at', $rQuestions[129]['options']['C']);
        $this->assertSame('by', $rQuestions[129]['options']['D']);
        $this->assertSame('D', $rQuestions[129]['correct']);
        $this->assertSame('At 10:00 A.M.', $rQuestions[190]['options']['A']);
        $this->assertSame('A', $rQuestions[190]['correct']);

        // Stimulus Part 7 giữ nguyên <table> HTML và không trôi vào explanation
        $this->assertNotNull($set189);
        $this->assertStringContainsString('<table class="table table-bordered">', (string) $set189['stimulus']);
        $this->assertStringNotContainsString('<table', (string) ($rQuestions[189]['explanation'] ?? ''));
    }

    public function test_multi_column_table_deduplicates_raw_blocks_and_triple_passage_196_200_keeps_3_framed_boxes_across_pages(): void
    {
        $this->seedToeicSections();
        $admin = User::factory()->admin()->create();

        $questionDoc = [
            'page_count' => 2,
            'pages' => [
                [
                    'page_no' => 1,
                    'width' => 595.0,
                    'height' => 842.0,
                    'is_two_column' => false,
                    'blocks' => [
                        ['x0' => 40, 'y0' => 40, 'x1' => 550, 'y1' => 65, 'text' => 'PART 7'],
                        ['x0' => 40, 'y0' => 70, 'x1' => 550, 'y1' => 95, 'text' => 'Questions 191-195 refer to the following table and order form.'],
                        // Block text nằm trùng bên trong vùng bảng -> phải bị loại khỏi text thô bên ngoài <table>
                        ['x0' => 50, 'y0' => 110, 'x1' => 540, 'y1' => 200, 'text' => "Cover Design Name Central Image Background Color\nClassic Blue Tree Navy"],
                        ['x0' => 40, 'y0' => 230, 'x1' => 550, 'y1' => 360, 'text' => "191. Which design has a navy background?\n(A) Classic Blue (B) Sunset Gold (C) Forest Green (D) Ocean Pearl"],
                        ['x0' => 40, 'y0' => 380, 'x1' => 550, 'y1' => 405, 'text' => 'Questions 196-200 refer to the following Web review, e-mail, and receipt.'],
                        ['x0' => 45, 'y0' => 420, 'x1' => 545, 'y1' => 540, 'text' => "https://www.westchesterreviews.com\nGreat dining experience at Harbor Bistro."],
                        ['x0' => 45, 'y0' => 560, 'x1' => 545, 'y1' => 680, 'text' => "To: manager@harborbistro.com\nFrom: guest@mail.com\nSubject: Feedback\nThank you for the wonderful dinner."],
                    ],
                    'tables' => [
                        [
                            'table_index' => 0,
                            'kind' => 'table',
                            'x0' => 40,
                            'y0' => 100,
                            'x1' => 550,
                            'y1' => 210,
                            'rows' => [
                                'Cover Design Name | Central Image | Background Color',
                                'Classic Blue | Tree | Navy',
                            ],
                            'rows_matrix' => [
                                ['Cover Design Name', 'Central Image', 'Background Color'],
                                ['Classic Blue', 'Tree', 'Navy'],
                            ],
                            'text' => "Cover Design Name | Central Image | Background Color\nClassic Blue | Tree | Navy",
                            'html' => '',
                        ],
                        [
                            'table_index' => 1,
                            'kind' => 'box',
                            'x0' => 40,
                            'y0' => 415,
                            'x1' => 550,
                            'y1' => 545,
                            'rows' => ['https://www.westchesterreviews.com', 'Great dining experience at Harbor Bistro.'],
                            'rows_matrix' => [["https://www.westchesterreviews.com\nGreat dining experience at Harbor Bistro."]],
                            'text' => "https://www.westchesterreviews.com\nGreat dining experience at Harbor Bistro.",
                            'html' => '<table class="table table-bordered my-2"><tbody><tr><td>https://www.westchesterreviews.com<br>Great dining experience at Harbor Bistro.</td></tr></tbody></table>',
                        ],
                        [
                            'table_index' => 2,
                            'kind' => 'box',
                            'x0' => 40,
                            'y0' => 555,
                            'x1' => 550,
                            'y1' => 685,
                            'rows' => ['To: manager@harborbistro.com', 'From: guest@mail.com', 'Subject: Feedback', 'Thank you for the wonderful dinner.'],
                            'rows_matrix' => [["To: manager@harborbistro.com\nFrom: guest@mail.com\nSubject: Feedback\nThank you for the wonderful dinner."]],
                            'text' => "To: manager@harborbistro.com\nFrom: guest@mail.com\nSubject: Feedback\nThank you for the wonderful dinner.",
                            'html' => '<table class="table table-bordered my-2"><tbody><tr><td>To: manager@harborbistro.com<br>From: guest@mail.com<br>Subject: Feedback<br>Thank you for the wonderful dinner.</td></tr></tbody></table>',
                        ],
                    ],
                    'images' => [],
                ],
                [
                    'page_no' => 2,
                    'width' => 595.0,
                    'height' => 842.0,
                    'is_two_column' => false,
                    'blocks' => [
                        ['x0' => 45, 'y0' => 50, 'x1' => 545, 'y1' => 150, 'text' => "Order Receipt #402\nItem: Seafood Pasta - \$24.00"],
                        ['x0' => 40, 'y0' => 180, 'x1' => 550, 'y1' => 450, 'text' => "196. What website is the review posted on?\n(A) Harbor Bistro (B) Westchester Reviews (C) City Guide (D) Food Blog\n197. Who wrote the e-mail?\n(A) A chef (B) A supplier (C) A guest (D) A manager\n198. What is mentioned in the receipt?\n(A) Soup (B) Salad (C) Steak (D) Seafood Pasta\n199. How much was the pasta?\n(A) \$14 (B) \$24 (C) \$34 (D) \$44\n200. What is the purpose of the e-mail?\n(A) A complaint (B) A reservation (C) Positive feedback (D) A refund"],
                    ],
                    'tables' => [
                        [
                            'table_index' => 0,
                            'kind' => 'box',
                            'x0' => 40,
                            'y0' => 45,
                            'x1' => 550,
                            'y1' => 155,
                            'rows' => ['Order Receipt #402', 'Item: Seafood Pasta - $24.00'],
                            'rows_matrix' => [["Order Receipt #402\nItem: Seafood Pasta - \$24.00"]],
                            'text' => "Order Receipt #402\nItem: Seafood Pasta - \$24.00",
                            'html' => '<table class="table table-bordered my-2"><tbody><tr><td>Order Receipt #402<br>Item: Seafood Pasta - $24.00</td></tr></tbody></table>',
                        ],
                    ],
                    'images' => [],
                ],
            ],
        ];

        $answerDoc = [
            'page_count' => 1,
            'pages' => [[
                'page_no' => 1,
                'width' => 595.0,
                'height' => 842.0,
                'is_two_column' => false,
                'blocks' => [
                    ['x0' => 40, 'y0' => 40, 'x1' => 550, 'y1' => 200, 'text' => "191. (A)\n196. (B)\n197. (C)\n198. (D)\n199. (B)\n200. (C)"],
                ],
                'tables' => [],
                'images' => [],
            ]],
        ];

        $this->app->bind(PdfLayoutExtractorInterface::class, static fn () => new class($questionDoc, $answerDoc) implements PdfLayoutExtractorInterface
        {
            /**
             * @param  array<string, mixed>  $qDoc
             * @param  array<string, mixed>  $aDoc
             */
            public function __construct(private array $qDoc, private array $aDoc) {}

            public function extract(string $pdfPath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                return str_contains(basename($pdfPath), 'answers') ? $this->aDoc : $this->qDoc;
            }
        });

        $resp = $this->actingAs($admin)->post(route('admin.questions.import.unified-preview'), [
            'import_file' => UploadedFile::fake()->create('de1_boxes.pdf', 100, 'application/pdf'),
            'answer_file' => UploadedFile::fake()->create('answers_boxes.pdf', 100, 'application/pdf'),
            'import_scope' => 'READING',
            'publish_status' => 'ACTIVE',
        ]);
        $resp->assertRedirect();

        $staging = app(DocxToStandardXmlService::class)->getStagingPayload(basename((string) $resp->headers->get('Location')));
        $this->assertIsArray($staging);

        $set191 = collect($staging['sets'])->first(fn (array $s): bool => str_contains((string) ($s['title'] ?? ''), '191-195'));
        $set196 = collect($staging['sets'])->first(fn (array $s): bool => str_contains((string) ($s['title'] ?? ''), '196-200'));

        // 1. Bảng nhiều cột render chuẩn HTML <table>, đủ 3 cột, không lặp text thô ngoài <table>
        $this->assertIsArray($set191);
        $stim191 = (string) ($set191['stimulus'] ?? '');
        $this->assertStringContainsString('<table class="table table-bordered table-sm my-2"><thead><tr><th>Cover Design Name</th><th>Central Image</th><th>Background Color</th></tr></thead>', $stim191);
        $this->assertSame(1, substr_count($stim191, 'Classic Blue'));

        // 2. Triple Passage 196-200 giữ đủ 3 khung bảng tách biệt xuyên trang
        $this->assertIsArray($set196);
        $this->assertCount(5, $set196['questions']);
        $stim196 = (string) ($set196['stimulus'] ?? '');
        $this->assertSame(3, substr_count($stim196, '<table '));
        $this->assertStringContainsString('https://www.westchesterreviews.com', $stim196);
        $this->assertStringContainsString('To: manager@harborbistro.com', $stim196);
        $this->assertStringContainsString('Order Receipt #402', $stim196);
    }

    public function test_de10_and_rc10_structure_extracts_all_stimuli_tables_and_chosen_answers_with_spaces(): void
    {
        $this->seedToeicSections();
        $admin = User::factory()->admin()->create();

        $questionDoc = [
            'page_count' => 2,
            'pages' => [
                [
                    'page_no' => 1,
                    'width' => 595.0,
                    'height' => 842.0,
                    'is_two_column' => false,
                    'blocks' => [
                        ['x0' => 40, 'y0' => 40, 'x1' => 550, 'y1' => 120, 'text' => "PART 5\n102. Last summer, jazz musician Jay Deswani ------- on the main concert stage.\n(A) located (B) requested (C) supplied (D) performed\n104. Please complete the questionnaire to help our team ------- understand the services.\n(A) better (B) more (C) very (D) surely"],
                        ['x0' => 40, 'y0' => 140, 'x1' => 550, 'y1' => 360, 'text' => "PART 6\nQuestions 131-134 refer to the following notice.\nFlexmerge crates are collapsible. These ---131--- simplify shipping.\n131. (A) desks (B) programs (C) agencies (D) containers\n132. (A) on (B) in (C) at (D) by\n133. (A) to (B) for (C) among (D) besides\n134. (A) However (B) Therefore (C) In addition (D) Otherwise"],
                    ],
                    'tables' => [],
                    'images' => [],
                ],
                [
                    'page_no' => 2,
                    'width' => 595.0,
                    'height' => 842.0,
                    'is_two_column' => false,
                    'blocks' => [
                        ['x0' => 40, 'y0' => 40, 'x1' => 550, 'y1' => 90, 'text' => "PART 7\nQuestions 147-148 refer to the following form.\nCrystal Brothers Satisfaction Survey"],
                        ['x0' => 40, 'y0' => 250, 'x1' => 550, 'y1' => 400, 'text' => "147. What service did Crystal Brothers provide?\n(A) Catering (B) Building cleaning (C) Landscaping (D) Accounting\n148. What are customers asked to do?\n(A) Call support (B) Circle a rating (C) Send an e-mail (D) Visit an office"],
                    ],
                    'tables' => [[
                        'table_index' => 0,
                        'kind' => 'table',
                        'x0' => 40,
                        'y0' => 100,
                        'x1' => 550,
                        'y1' => 230,
                        'rows' => ['Criteria | Rating', 'Appointment scheduling | 1 2 3 4 5'],
                        'rows_matrix' => [['Criteria', 'Rating'], ['Appointment scheduling', '1 2 3 4 5']],
                        'text' => "Criteria | Rating\nAppointment scheduling | 1 2 3 4 5",
                        'html' => '<table class="table table-bordered table-sm my-2"><thead><tr><th>Criteria</th><th>Rating</th></tr></thead><tbody><tr><td>Appointment scheduling</td><td>1 2 3 4 5</td></tr></tbody></table>',
                    ]],
                    'images' => [],
                ],
            ],
        ];

        $answerDoc = [
            'page_count' => 1,
            'pages' => [[
                'page_no' => 1,
                'width' => 595.0,
                'height' => 842.0,
                'is_two_column' => false,
                'blocks' => [
                    ['x0' => 40, 'y0' => 40, 'x1' => 550, 'y1' => 400, 'text' => "102. Giải thích: performed on a stage → Chọn ( D)\n104. Giải thích: bổ nghĩa cho động từ → chọn ( A)\n131. Chọn (D) containers ● Giải thích: vật chứa ● Phân tích đáp án sai: (A) desks\n132. Chọn (C)\n133. Chọn (B) for ● Giải thích: need for ● Phân tích đáp án sai: (A) to\n134. Chọn (B)\n147. Dịch vụ nào? (A) Ăn uống (B) Vệ sinh tòa nhà (C) Cảnh quan (D) Kế toán B\n148. B Khách hàng được yêu cầu làm gì? (A) Gọi hỗ trợ (B) Khoanh tròn số (C) Gửi email (D) Đến văn phòng"],
                ],
                'tables' => [],
                'images' => [],
            ]],
        ];

        $this->app->bind(PdfLayoutExtractorInterface::class, static fn () => new class($questionDoc, $answerDoc) implements PdfLayoutExtractorInterface
        {
            /**
             * @param  array<string, mixed>  $qDoc
             * @param  array<string, mixed>  $aDoc
             */
            public function __construct(private array $qDoc, private array $aDoc) {}

            public function extract(string $pdfPath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                return str_contains(basename($pdfPath), 'answers') ? $this->aDoc : $this->qDoc;
            }
        });

        $resp = $this->actingAs($admin)->post(route('admin.questions.import.unified-preview'), [
            'import_file' => UploadedFile::fake()->create('de10.pdf', 100, 'application/pdf'),
            'answer_file' => UploadedFile::fake()->create('answers_rc10.pdf', 100, 'application/pdf'),
            'import_scope' => 'READING',
            'publish_status' => 'ACTIVE',
        ]);
        $resp->assertRedirect();

        $staging = app(DocxToStandardXmlService::class)->getStagingPayload(basename((string) $resp->headers->get('Location')));
        $this->assertIsArray($staging);

        $allQuestions = [];
        $part6Set = null;
        $part7Set = null;
        foreach ($staging['sets'] as $s) {
            if ($s['part'] === 'PART6') {
                $part6Set = $s;
            } elseif ($s['part'] === 'PART7') {
                $part7Set = $s;
            }
            foreach ($s['questions'] as $q) {
                $allQuestions[(int) $q['seq']] = $q;
            }
        }

        // Part 6 & Part 7 stimulus đầy đủ, có <table> ở Part 7
        $this->assertNotNull($part6Set);
        $this->assertStringContainsString('Flexmerge crates are collapsible', (string) $part6Set['stimulus']);
        $this->assertNotNull($part7Set);
        $this->assertStringContainsString('<table class="table table-bordered table-sm my-2">', (string) $part7Set['stimulus']);

        // Đáp án bắt chính xác cả "( D)", "( A)", "Chọn (D) ... sai", và chữ cái đầu/cuối dòng Part 7
        $this->assertSame('D', $allQuestions[102]['correct']);
        $this->assertSame('A', $allQuestions[104]['correct']);
        $this->assertSame('D', $allQuestions[131]['correct']);
        $this->assertSame('C', $allQuestions[132]['correct']);
        $this->assertSame('B', $allQuestions[133]['correct']);
        $this->assertSame('B', $allQuestions[134]['correct']);
        $this->assertSame('B', $allQuestions[147]['correct']);
        $this->assertSame('B', $allQuestions[148]['correct']);
    }

    public function test_scan_reading_pdf_with_zero_text_layer_extracts_part6_part7_stimulus_and_groups_from_rc_table(): void
    {
        $this->seedToeicSections();
        $admin = User::factory()->admin()->create();

        // de10.pdf là PDF scan 100% (blocks rỗng trên mọi trang)
        $scanQuestionDoc = [
            'page_count' => 2,
            'pages' => [
                ['page_no' => 1, 'width' => 595.0, 'height' => 842.0, 'is_two_column' => false, 'blocks' => [], 'tables' => [], 'images' => []],
                ['page_no' => 2, 'width' => 595.0, 'height' => 842.0, 'is_two_column' => false, 'blocks' => [], 'tables' => [], 'images' => []],
            ],
        ];

        $rcAnswerDoc = [
            'page_count' => 1,
            'pages' => [[
                'page_no' => 1,
                'width' => 595.0,
                'height' => 842.0,
                'is_two_column' => false,
                'blocks' => [],
                'tables' => [[
                    'table_index' => 0,
                    'x0' => 40,
                    'y0' => 40,
                    'x1' => 550,
                    'y1' => 700,
                    'rows' => [
                        'STT | Nội dung đề | Đáp án và giải thích',
                        'PART 6',
                        'Các thùng Flexmerge có thể gấp gọn và giúp tiết kiệm không gian.',
                        '131 | (A) desks (B) programs (C) agencies (D) containers | Chọn (D) containers',
                        '132 | (A) on (B) in (C) at (D) by | Chọn (C)',
                        'PART 7',
                        'Dịch: Khảo sát mức độ hài lòng – Crystal Brothers',
                        '147 | Dịch vụ nào? (A) Ăn uống (B) Vệ sinh tòa nhà (C) Cảnh quan (D) Kế toán | B',
                        '148 | Khách hàng cần làm gì? (A) Gọi (B) Khoanh tròn số (C) Gửi email (D) Đến văn phòng | B',
                    ],
                    'text' => '',
                ]],
                'images' => [],
            ]],
        ];

        $this->app->bind(PdfLayoutExtractorInterface::class, static fn () => new class($scanQuestionDoc, $rcAnswerDoc) implements PdfLayoutExtractorInterface
        {
            /**
             * @param  array<string, mixed>  $qDoc
             * @param  array<string, mixed>  $aDoc
             */
            public function __construct(private array $qDoc, private array $aDoc) {}

            public function extract(string $pdfPath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                return str_contains(basename($pdfPath), 'answers') ? $this->aDoc : $this->qDoc;
            }
        });

        $resp = $this->actingAs($admin)->post(route('admin.questions.import.unified-preview'), [
            'import_file' => UploadedFile::fake()->create('de10_scan.pdf', 100, 'application/pdf'),
            'answer_file' => UploadedFile::fake()->create('answers_rc10_scan.pdf', 100, 'application/pdf'),
            'import_scope' => 'READING',
            'publish_status' => 'ACTIVE',
        ]);
        $resp->assertRedirect();

        $staging = app(DocxToStandardXmlService::class)->getStagingPayload(basename((string) $resp->headers->get('Location')));
        $this->assertIsArray($staging);

        $part6Set = collect($staging['sets'])->firstWhere('part', 'PART6');
        $part7Set = collect($staging['sets'])->firstWhere('part', 'PART7');

        $this->assertIsArray($part6Set);
        $this->assertStringContainsString('Flexmerge', (string) ($part6Set['stimulus'] ?? ''));

        $this->assertIsArray($part7Set);
        $this->assertSame('Questions 147-148', $part7Set['title']);
        $this->assertCount(2, $part7Set['questions']);
        $this->assertStringContainsString('Crystal Brothers', (string) ($part7Set['stimulus'] ?? ''));
        $this->assertSame('B', $part7Set['questions'][0]['correct']);
        $this->assertSame('B', $part7Set['questions'][1]['correct']);
    }

    public function test_reading_context_image_embeds_png_deduplicates_inner_text_and_promotes_url_on_commit(): void
    {
        $this->seedToeicSections();
        $admin = User::factory()->admin()->create();

        $fillerBlocks = [];
        $fillerAnswers = [];
        for ($q = 101; $q <= 195; $q++) {
            $fillerBlocks[] = "{$q}. Sample question {$q}?\n(A) Opt A{$q} (B) Opt B{$q} (C) Opt C{$q} (D) Opt D{$q}";
            $fillerAnswers[] = "{$q}. (A)";
        }

        $questionDoc = [
            'page_count' => 2,
            'pages' => [
                [
                    'page_no' => 1,
                    'width' => 595.0,
                    'height' => 842.0,
                    'is_two_column' => false,
                    'blocks' => [
                        ['x0' => 40, 'y0' => 10, 'x1' => 550, 'y1' => 35, 'text' => "PART 5\n".implode("\n", $fillerBlocks)],
                        ['x0' => 40, 'y0' => 40, 'x1' => 550, 'y1' => 70, 'text' => "PART 7\nQuestions 196-200 refer to the following article, table, and e-mail."],
                        ['x0' => 40, 'y0' => 80, 'x1' => 550, 'y1' => 130, 'text' => 'Harbor Bistro opened a new patio last month for weekend guests.'],
                        // Block text nằm bên trong bbox của context_image -> phải bị loại bỏ không lặp lại ngoài ảnh
                        ['x0' => 50, 'y0' => 150, 'x1' => 540, 'y1' => 240, 'text' => 'INNER_DUPLICATE_TABLE_TEXT_SHOULD_NOT_REPEAT'],
                    ],
                    'tables' => [],
                    'context_images' => [[
                        'type' => 'context_image',
                        'file_name' => 'r_p1_ctx1.png',
                        'page' => 1,
                        'col' => 'single',
                        'x0' => 40,
                        'y0' => 140,
                        'x1' => 550,
                        'y1' => 250,
                        'bbox' => [40, 140, 550, 250],
                    ]],
                    'images' => [],
                ],
                [
                    'page_no' => 2,
                    'width' => 595.0,
                    'height' => 842.0,
                    'is_two_column' => false,
                    'blocks' => [
                        ['x0' => 40, 'y0' => 50, 'x1' => 550, 'y1' => 100, 'text' => 'Please reply to confirm your reservation by Friday.'],
                        ['x0' => 40, 'y0' => 120, 'x1' => 550, 'y1' => 450, 'text' => "196. When did the patio open?\n(A) Last week (B) Last month (C) Last year (D) Yesterday\n197. What is shown in the schedule?\n(A) A1 (B) B1 (C) C1 (D) D1\n198. Who should confirm?\n(A) Guests (B) Chefs (C) Drivers (D) Staff\n199. By which day?\n(A) Monday (B) Tuesday (C) Friday (D) Sunday\n200. What is the tone?\n(A) Angry (B) Polite (C) Sad (D) Urgent"],
                    ],
                    'tables' => [],
                    'context_images' => [],
                    'images' => [],
                ],
            ],
        ];

        $answerDoc = [
            'page_count' => 1,
            'pages' => [[
                'page_no' => 1,
                'width' => 595.0,
                'height' => 842.0,
                'is_two_column' => false,
                'blocks' => [
                    ['x0' => 40, 'y0' => 40, 'x1' => 550, 'y1' => 160, 'text' => implode("\n", $fillerAnswers)."\n196. (B)\n197. (A)\n198. (A)\n199. (C)\n200. (B)"],
                ],
                'tables' => [],
                'images' => [],
            ]],
        ];

        $this->app->bind(PdfLayoutExtractorInterface::class, static fn () => new class($questionDoc, $answerDoc) implements PdfLayoutExtractorInterface
        {
            /**
             * @param  array<string, mixed>  $qDoc
             * @param  array<string, mixed>  $aDoc
             */
            public function __construct(private array $qDoc, private array $aDoc) {}

            public function extract(string $pdfPath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                $doc = str_contains(basename($pdfPath), 'answers') ? $this->aDoc : $this->qDoc;
                $prefix = rtrim(str_replace('\\', '/', $relativeImagePrefix), '/');
                foreach ($doc['pages'] as $pIdx => $page) {
                    foreach ($page['context_images'] ?? [] as $cIdx => $ci) {
                        $fn = (string) ($ci['file_name'] ?? '');
                        $rel = $fn !== '' ? $prefix.'/'.$fn : '';
                        $doc['pages'][$pIdx]['context_images'][$cIdx]['relative_path'] = $rel;
                        $doc['pages'][$pIdx]['context_images'][$cIdx]['url'] = '/'.ltrim($rel, '/');
                        if ($fn !== '') {
                            File::ensureDirectoryExists($imageOutputDir);
                            File::put($imageOutputDir.DIRECTORY_SEPARATOR.$fn, 'fake-png-bytes');
                        }
                    }
                }

                return $doc;
            }
        });

        $resp = $this->actingAs($admin)->post(route('admin.questions.import.unified-preview'), [
            'import_file' => UploadedFile::fake()->create('de1_ctx.pdf', 100, 'application/pdf'),
            'answer_file' => UploadedFile::fake()->create('answers_ctx.pdf', 100, 'application/pdf'),
            'import_scope' => 'READING',
            'publish_status' => 'ACTIVE',
        ]);
        $resp->assertRedirect();

        $batchId = basename((string) $resp->headers->get('Location'));
        $staging = app(DocxToStandardXmlService::class)->getStagingPayload($batchId);
        $this->assertIsArray($staging);

        $set196 = collect($staging['sets'])->first(fn (array $s): bool => str_contains((string) ($s['title'] ?? ''), '196-200'));
        $this->assertIsArray($set196);
        $stim = (string) ($set196['stimulus'] ?? '');

        // 1. Chứa thẻ ảnh context_image, không lặp text bên trong bbox, giữ đúng thứ tự text -> ảnh -> text trang 2
        $this->assertStringContainsString('<div class="toeic-context-image my-2"><img src="/storage/staging/import_'.$batchId.'/images/r_p1_ctx1.png"', $stim);
        $this->assertStringNotContainsString('INNER_DUPLICATE_TABLE_TEXT_SHOULD_NOT_REPEAT', $stim);
        $pos1 = strpos($stim, 'Harbor Bistro opened');
        $posImg = strpos($stim, 'r_p1_ctx1.png');
        $pos2 = strpos($stim, 'Please reply to confirm');
        $this->assertNotFalse($pos1);
        $this->assertNotFalse($posImg);
        $this->assertNotFalse($pos2);
        $this->assertLessThan($posImg, $pos1);
        $this->assertLessThan($pos2, $posImg);

        // 2. Commit vào DB -> tự động promote đường dẫn ảnh trong stimulus_text sang /storage/questions/images/
        $commitResp = $this->actingAs($admin)->post(route('admin.questions.import.commit', ['batchId' => $batchId]), [
            'payload_json' => json_encode($staging['sets']),
            'publish_status' => 'ACTIVE',
        ]);
        $commitResp->assertRedirect();

        $savedSet = QuestionSet::query()->where('title', 'Questions 196-200')->latest('question_set_id')->first();
        $this->assertNotNull($savedSet);
        $this->assertStringContainsString('/storage/questions/images/', (string) $savedSet->stimulus_text);
        $this->assertStringNotContainsString('/storage/staging/', (string) $savedSet->stimulus_text);
    }

    public function test_general_purpose_three_layer_tables_and_star_marked_answers(): void
    {
        $this->seedToeicSections();
        $admin = User::factory()->admin()->create();

        $questionDoc = [
            'page_count' => 2,
            'pages' => [
                [
                    'page_no' => 1,
                    'width' => 595.0,
                    'height' => 842.0,
                    'is_two_column' => false,
                    'blocks' => [
                        ['x0' => 40, 'y0' => 40, 'x1' => 550, 'y1' => 80, 'text' => "PART 6\nQuestions 131-134 refer to the following notice."],
                        ['x0' => 40, 'y0' => 220, 'x1' => 550, 'y1' => 360, 'text' => "131. (A) a1 (B) b1 (C) c1 (D) d1\n132. (A) a2 (B) b2 (C) c2 (D) d2\n133. (A) a3 (B) b3 (C) c3 (D) d3\n134. (A) a4 (B) b4 (C) c4 (D) d4"],
                        ['x0' => 40, 'y0' => 380, 'x1' => 550, 'y1' => 410, 'text' => "PART 7\nQuestions 147-148 refer to the following schedule."],
                        ['x0' => 40, 'y0' => 550, 'x1' => 550, 'y1' => 660, 'text' => "147. When is the session?\n(A) 9:00 (B) 10:00 (C) 11:00 (D) 12:00\n148. Who leads the session?\n(A) Kim (B) Lee (C) Park (D) Choi"],
                    ],
                    'tables' => [
                        // Lớp 3: Khung hộp văn bản (Part 6 notice)
                        [
                            'table_index' => 0,
                            'kind' => 'box',
                            'x0' => 40,
                            'y0' => 90,
                            'x1' => 550,
                            'y1' => 200,
                            'rows' => ['Notice: Office renovation starts 131. next Monday.'],
                            'rows_matrix' => [['Notice: Office renovation starts 131. next Monday.']],
                            'text' => 'Notice: Office renovation starts 131. next Monday.',
                            'html' => '<table class="table table-bordered my-2"><tbody><tr><td>Notice: Office renovation starts 131. next Monday.</td></tr></tbody></table>',
                        ],
                        // Lớp 2: Bảng không kẻ cột dọc (>= 3 hàng, >= 2 cột)
                        [
                            'table_index' => 1,
                            'kind' => 'table',
                            'x0' => 40,
                            'y0' => 420,
                            'x1' => 550,
                            'y1' => 530,
                            'rows' => ['Time | Speaker', '09:00 | Kim', '10:00 | Lee'],
                            'rows_matrix' => [['Time', 'Speaker'], ['09:00', 'Kim'], ['10:00', 'Lee']],
                            'text' => "Time | Speaker\n09:00 | Kim\n10:00 | Lee",
                            'html' => '<table class="table table-bordered table-sm my-2"><thead><tr><th>Time</th><th>Speaker</th></tr></thead><tbody><tr><td>09:00</td><td>Kim</td></tr><tr><td>10:00</td><td>Lee</td></tr></tbody></table>',
                        ],
                    ],
                    'images' => [],
                ],
            ],
        ];

        $answerDoc = [
            'page_count' => 1,
            'pages' => [[
                'page_no' => 1,
                'width' => 595.0,
                'height' => 842.0,
                'is_two_column' => false,
                'blocks' => [
                    ['x0' => 40, 'y0' => 40, 'x1' => 550, 'y1' => 220, 'text' => "131. *(B)\n132. (C)*\n133. Đáp án: A\n134. Chọn (D)\n147. *(A)\n148. B"],
                ],
                'tables' => [],
                'images' => [],
            ]],
        ];

        $this->app->bind(PdfLayoutExtractorInterface::class, static fn () => new class($questionDoc, $answerDoc) implements PdfLayoutExtractorInterface
        {
            /**
             * @param  array<string, mixed>  $qDoc
             * @param  array<string, mixed>  $aDoc
             */
            public function __construct(private array $qDoc, private array $aDoc) {}

            public function extract(string $pdfPath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                return str_contains(basename($pdfPath), 'answers') ? $this->aDoc : $this->qDoc;
            }
        });

        $resp = $this->actingAs($admin)->post(route('admin.questions.import.unified-preview'), [
            'import_file' => UploadedFile::fake()->create('de_general.pdf', 100, 'application/pdf'),
            'answer_file' => UploadedFile::fake()->create('answers_general.pdf', 100, 'application/pdf'),
            'import_scope' => 'READING',
            'publish_status' => 'ACTIVE',
        ]);
        $resp->assertRedirect();

        $staging = app(DocxToStandardXmlService::class)->getStagingPayload(basename((string) $resp->headers->get('Location')));
        $this->assertIsArray($staging);

        $p6 = collect($staging['sets'])->firstWhere('part', 'PART6');
        $p7 = collect($staging['sets'])->firstWhere('part', 'PART7');

        $this->assertIsArray($p6);
        $this->assertStringContainsString('<table class="table table-bordered my-2">', (string) $p6['stimulus']);
        $this->assertSame('B', $p6['questions'][0]['correct']);
        $this->assertSame('C', $p6['questions'][1]['correct']);

        $this->assertIsArray($p7);
        $this->assertStringContainsString('<table class="table table-bordered table-sm my-2">', (string) $p7['stimulus']);
        $this->assertSame('A', $p7['questions'][0]['correct']);
        $this->assertSame('B', $p7['questions'][1]['correct']);
    }

    public function test_optional_gemini_patch_gracefully_skips_without_key_and_patches_only_missing_fields_when_configured(): void
    {
        $patcher = app(OptionalGeminiPatchService::class);
        $doc = [
            'pages' => [[
                'page_no' => 1,
                'blocks' => [['text' => "101. Sample question?\n(A) A1 (B) B1 (C) C1 (D) D1"]],
            ]],
        ];
        $broken = [[
            'question_number' => 101,
            'part_code' => 'PART5',
            'content' => 'Sample question?',
            'options' => ['A' => 'A1', 'B' => 'B1'],
            'stimulus_text' => null,
        ]];

        // 1. Không có GEMINI_API_KEY -> trả về nguyên vẹn, không crash
        config(['services.gemini.key' => '']);
        $unchanged = $patcher->patchMissingData($broken, $doc);
        $this->assertCount(2, $unchanged[0]['options']);

        // 2. Có GEMINI_API_KEY -> chỉ vá các option còn thiếu, không ghi đè A/B đã có
        config(['services.gemini.key' => 'fake-test-key', 'services.gemini.model' => 'gemini-2.0-flash']);
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'patches' => [[
                                    'seq' => 101,
                                    'options' => ['A' => 'SHOULD_NOT_OVERWRITE', 'C' => 'C1', 'D' => 'D1'],
                                ]],
                            ]),
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $patched = $patcher->patchMissingData($broken, $doc);
        $this->assertSame('A1', $patched[0]['options']['A']);
        $this->assertSame('B1', $patched[0]['options']['B']);
        $this->assertSame('C1', $patched[0]['options']['C']);
        $this->assertSame('D1', $patched[0]['options']['D']);
    }

    public function test_de1_single_source_of_truth_parses_100_reading_questions_with_2col_split_and_rc1_multi_seq_stt(): void
    {
        $this->seedToeicSections();
        $admin = User::factory()->admin()->create();
        config(['services.gemini.key' => '']);

        $p5Lines = ['PART 5'];
        $rcRows = ['STT | Nội dung đề | Đáp án | Dịch nghĩa'];
        for ($q = 101; $q <= 130; $q++) {
            $p5Lines[] = "{$q}. Sample Part 5 question {$q} ------- here.\n(A) OptA{$q} (B) OptB{$q} (C) OptC{$q} (D) OptD{$q}";
            $rcRows[] = "{$q}. | Vietnamese should NOT overwrite {$q} | A | Giải thích {$q}";
        }

        $p6Blocks = [];
        foreach ([[131, 134], [135, 138], [139, 142], [143, 146]] as [$s, $e]) {
            $lines = ["Questions {$s}-{$e} refer to the following memo.", "English Part 6 stimulus for {$s}-{$e}."];
            for ($q = $s; $q <= $e; $q++) {
                $lines[] = "{$q}. (A) P6A{$q} (B) P6B{$q} (C) P6C{$q} (D) P6D{$q}";
                $rcRows[] = "{$q}: | Vietnamese P6 {$q} | B | Giải thích {$q}";
            }
            $p6Blocks[] = implode("\n", $lines);
        }

        // Part 7 (147..200 = 54 câu), gồm cả cặp câu 147-148 bị dính ngang và cặp 149-150 gộp STT trong RC 1
        $p7Lines = [
            'PART 7',
            'Questions 147-150 refer to the following notice.',
            'English Part 7 stimulus for 147-150.',
            '147. What is announced? (A) A147 (B) B147 (C) C147 (D) D147 148. Who is invited? (A) A148 (B) B148 (C) C148 (D) D148',
            '149. When does it start? (A) A149 (B) B149 (C) C149 (D) D149',
            '150. Where is it held? (A) A150 (B) B150 (C) C150 (D) D150',
        ];
        $rcRows[] = '147. | Vietnamese 147 | C | Giải thích 147';
        $rcRows[] = '148: | Vietnamese 148 | D | Giải thích 148';
        $rcRows[] = "149.\n150: | Vietnamese 149-150 | A\nB | Giải thích 149-150";

        for ($s = 151; $s <= 200; $s += 5) {
            $e = min(200, $s + 4);
            $p7Lines[] = "Questions {$s}-{$e} refer to the following article.";
            $p7Lines[] = "English Part 7 stimulus for {$s}-{$e}.";
            for ($q = $s; $q <= $e; $q++) {
                $p7Lines[] = "{$q}. Question {$q}?\n(A) A{$q} (B) B{$q} (C) C{$q} (D) D{$q}";
                $rcRows[] = "{$q} | Vietnamese {$q} | D | Giải thích {$q}";
            }
        }

        $questionDoc = [
            'page_count' => 2,
            'pages' => [
                [
                    'page_no' => 1,
                    'width' => 595.0,
                    'height' => 842.0,
                    'is_two_column' => false,
                    'blocks' => [
                        ['x0' => 40, 'y0' => 40, 'x1' => 550, 'y1' => 400, 'text' => implode("\n", $p5Lines)],
                        ['x0' => 40, 'y0' => 420, 'x1' => 550, 'y1' => 780, 'text' => "PART 6\n".implode("\n", $p6Blocks)],
                    ],
                    'tables' => [],
                    'images' => [],
                ],
                [
                    'page_no' => 2,
                    'width' => 595.0,
                    'height' => 842.0,
                    'is_two_column' => false,
                    'blocks' => [
                        ['x0' => 40, 'y0' => 40, 'x1' => 550, 'y1' => 780, 'text' => implode("\n", $p7Lines)],
                    ],
                    'tables' => [],
                    'images' => [],
                ],
            ],
        ];

        $answerDoc = [
            'page_count' => 1,
            'pages' => [[
                'page_no' => 1,
                'width' => 595.0,
                'height' => 842.0,
                'is_two_column' => false,
                'blocks' => [],
                'tables' => [[
                    'table_index' => 0,
                    'x0' => 40,
                    'y0' => 40,
                    'x1' => 550,
                    'y1' => 780,
                    'rows' => $rcRows,
                    'text' => implode("\n", $rcRows),
                ]],
                'images' => [],
            ]],
        ];

        $this->app->bind(PdfLayoutExtractorInterface::class, static fn () => new class($questionDoc, $answerDoc) implements PdfLayoutExtractorInterface
        {
            /**
             * @param  array<string, mixed>  $qDoc
             * @param  array<string, mixed>  $aDoc
             */
            public function __construct(private array $qDoc, private array $aDoc) {}

            public function extract(string $pdfPath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                return str_contains(basename($pdfPath), 'answers') ? $this->aDoc : $this->qDoc;
            }
        });

        $resp = $this->actingAs($admin)->post(route('admin.questions.import.unified-preview'), [
            'import_file' => UploadedFile::fake()->create('de1_real.pdf', 100, 'application/pdf'),
            'answer_file' => UploadedFile::fake()->create('answers_rc1.pdf', 100, 'application/pdf'),
            'import_scope' => 'READING',
            'publish_status' => 'ACTIVE',
        ]);
        $resp->assertRedirect();

        $staging = app(DocxToStandardXmlService::class)->getStagingPayload(basename((string) $resp->headers->get('Location')));
        $this->assertIsArray($staging);
        $this->assertSame(100, $staging['summary']['total_questions']);
        $this->assertSame(0, $staging['summary']['error_questions']);

        $allQuestions = [];
        foreach ($staging['sets'] as $s) {
            if (in_array($s['part'], ['PART6', 'PART7'], true)) {
                $this->assertNotEmpty(trim((string) ($s['stimulus'] ?? '')), "Empty stimulus in {$s['title']}");
                $this->assertStringContainsString('English Part', (string) $s['stimulus']);
            }
            foreach ($s['questions'] as $q) {
                $allQuestions[(int) $q['seq']] = $q;
            }
        }

        $this->assertCount(100, $allQuestions);
        $this->assertSame('What is announced?', $allQuestions[147]['content']);
        $this->assertSame('C', $allQuestions[147]['correct']);
        $this->assertSame('Who is invited?', $allQuestions[148]['content']);
        $this->assertSame('D', $allQuestions[148]['correct']);
        $this->assertSame('A', $allQuestions[149]['correct']);
        $this->assertSame('B', $allQuestions[150]['correct']);
        $this->assertSame('OptA101', $allQuestions[101]['options']['A']);
    }

    public function test_part6_standalone_blank_numbers_keep_full_stimulus_and_reading_crops_200dpi_region_png_with_alt(): void
    {
        $this->seedToeicSections();
        $admin = User::factory()->admin()->create();

        $questionDoc = [
            'page_count' => 1,
            'pages' => [[
                'page_no' => 1,
                'width' => 595.0,
                'height' => 842.0,
                'is_two_column' => false,
                'blocks' => [
                    [
                        'x0' => 40,
                        'y0' => 40,
                        'x1' => 550,
                        'y1' => 280,
                        'text' => "PART 6\nQuestions 131-134 refer to the following notice.\nWelcome to our new office.\n131.\nAll staff should pick up their new badges at reception.\n132.\nPlease check the schedule below.\n131. (A) Welcome (B) Arrival (C) Notice (D) Update\n132. (A) In addition (B) However (C) Therefore (D) Otherwise\n133. (A) pick (B) picked (C) picking (D) picks\n134. (A) below (B) above (C) beside (D) behind",
                    ],
                ],
                'tables' => [],
                'context_images' => [[
                    'type' => 'context_image',
                    'file_name' => 'page_1_region_1.png',
                    'page' => 1,
                    'col' => 'single',
                    'x0' => 40,
                    'y0' => 160,
                    'x1' => 550,
                    'y1' => 200,
                    'bbox' => [40, 160, 550, 200],
                ]],
                'images' => [],
            ]],
        ];

        $answerDoc = [
            'page_count' => 1,
            'pages' => [[
                'page_no' => 1,
                'width' => 595.0,
                'height' => 842.0,
                'is_two_column' => false,
                'blocks' => [
                    ['x0' => 40, 'y0' => 40, 'x1' => 550, 'y1' => 120, 'text' => "131. (C)\n132. (A)\n133. (A)\n134. (A)"],
                ],
                'tables' => [],
                'images' => [],
            ]],
        ];

        $this->app->bind(PdfLayoutExtractorInterface::class, static fn () => new class($questionDoc, $answerDoc) implements PdfLayoutExtractorInterface
        {
            /**
             * @param  array<string, mixed>  $qDoc
             * @param  array<string, mixed>  $aDoc
             */
            public function __construct(private array $qDoc, private array $aDoc) {}

            public function extract(string $pdfPath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                $doc = str_contains(basename($pdfPath), 'answers') ? $this->aDoc : $this->qDoc;
                $prefix = rtrim(str_replace('\\', '/', $relativeImagePrefix), '/');
                foreach ($doc['pages'] as $pIdx => $page) {
                    foreach ($page['context_images'] ?? [] as $cIdx => $ci) {
                        $fn = (string) ($ci['file_name'] ?? '');
                        $rel = $fn !== '' ? $prefix.'/'.$fn : '';
                        $doc['pages'][$pIdx]['context_images'][$cIdx]['relative_path'] = $rel;
                        $doc['pages'][$pIdx]['context_images'][$cIdx]['url'] = '/'.ltrim($rel, '/');
                    }
                }

                return $doc;
            }
        });

        $resp = $this->actingAs($admin)->post(route('admin.questions.import.unified-preview'), [
            'import_file' => UploadedFile::fake()->create('de1_p6_blanks.pdf', 100, 'application/pdf'),
            'answer_file' => UploadedFile::fake()->create('answers_p6_blanks.pdf', 100, 'application/pdf'),
            'import_scope' => 'READING',
            'publish_status' => 'ACTIVE',
        ]);
        $resp->assertRedirect();

        $batchId = basename((string) $resp->headers->get('Location'));
        $staging = app(DocxToStandardXmlService::class)->getStagingPayload($batchId);
        $this->assertIsArray($staging);

        $p6 = collect($staging['sets'])->firstWhere('part', 'PART6');
        $this->assertIsArray($p6);
        $stim = (string) ($p6['stimulus'] ?? '');

        // Số chỗ trống "131." và "132." đứng riêng dòng trong đoạn văn không làm đứt <stimulus>
        $this->assertStringContainsString('Welcome to our new office.', $stim);
        $this->assertStringContainsString('All staff should pick up their new badges at reception.', $stim);
        $this->assertStringContainsString('Please check the schedule below.', $stim);
        $this->assertStringContainsString('page_1_region_1.png', $stim);
        $this->assertStringContainsString('alt="Bảng dữ liệu"', $stim);

        $xml = app(DocxToStandardXmlService::class)->toStandardXml($staging['sets']);
        $this->assertStringContainsString('<stimulus><![CDATA[', $xml);
        $this->assertStringContainsString('alt="Bảng dữ liệu"', $xml);
    }

    public function test_smart_guard_auto_swaps_swapped_answer_and_exam_pdfs_and_forces_answer_scope_on_file2(): void
    {
        $this->seedToeicSections();
        $admin = User::factory()->admin()->create();

        // Box 1 (questions.pdf) vô tình chứa bảng Đáp án & Giải thích tiếng Việt
        $swappedAnswerDocInBox1 = [
            'page_count' => 1,
            'pages' => [[
                'page_no' => 1,
                'width' => 595.0,
                'height' => 842.0,
                'is_two_column' => false,
                'blocks' => [
                    ['x0' => 40, 'y0' => 40, 'x1' => 550, 'y1' => 140, 'text' => "139\n(A) finalizing\n(B) finalize\n(C) finalized\n(D) finalizes\nChọn A\nCụm từ cố định in the process of + V-ing."],
                ],
                'tables' => [[
                    'rows' => [
                        'STT | Nội dung đề | Đáp án & Giải thích',
                        "101 | Ms. Sato _____ the budget report.\n(A) reviewed\n(B) review\n(C) reviewing\n(D) reviews | Đáp án: A\nGiải thích: Cần động từ quá khứ đơn.",
                    ],
                    'text' => "STT | Nội dung đề | Đáp án & Giải thích\n101 | Ms. Sato _____ the budget report. | Đáp án: A",
                ]],
                'images' => [],
            ]],
        ];

        // Box 2 (answers.pdf) thực chất là Đề thi gốc tiếng Anh
        $swappedExamDocInBox2 = [
            'page_count' => 1,
            'pages' => [[
                'page_no' => 1,
                'width' => 595.0,
                'height' => 842.0,
                'is_two_column' => false,
                'blocks' => [
                    ['x0' => 40, 'y0' => 40, 'x1' => 550, 'y1' => 120, 'text' => "PART 5\n101. Ms. Sato _____ the annual budget report yesterday.\n(A) reviewed\n(B) review\n(C) reviewing\n(D) reviews"],
                    ['x0' => 40, 'y0' => 140, 'x1' => 550, 'y1' => 220, 'text' => "139. Our team is in the process of _____ the living room plans.\n(A) finalizing\n(B) finalize\n(C) finalized\n(D) finalizes"],
                ],
                'tables' => [],
                'images' => [],
            ]],
        ];

        $capturedScopes = new \ArrayObject;

        $this->app->bind(PdfLayoutExtractorInterface::class, static fn () => new class($swappedAnswerDocInBox1, $swappedExamDocInBox2, $capturedScopes) implements PdfLayoutExtractorInterface
        {
            /**
             * @param  array<string, mixed>  $box1Doc
             * @param  array<string, mixed>  $box2Doc
             * @param  \ArrayObject<string, string>  $capturedScopes
             */
            public function __construct(private array $box1Doc, private array $box2Doc, private \ArrayObject $capturedScopes) {}

            public function extract(string $pdfPath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                $base = basename($pdfPath);
                $this->capturedScopes[$base] = $importScope;

                return str_contains($base, 'answers') ? $this->box2Doc : $this->box1Doc;
            }
        });

        $resp = $this->actingAs($admin)->post(route('admin.questions.import.unified-preview'), [
            'import_file' => UploadedFile::fake()->create('rc_answer_key.pdf', 100, 'application/pdf'),
            'answer_file' => UploadedFile::fake()->create('de1_exam.pdf', 100, 'application/pdf'),
            'import_scope' => 'READING',
            'publish_status' => 'ACTIVE',
        ]);
        $resp->assertRedirect();

        // File 2 (answers.pdf) luôn phải được extract với scope 'ANSWER' dù import_scope là 'READING'
        $this->assertSame('ANSWER', $capturedScopes['answers.pdf'] ?? null);

        $location = (string) $resp->headers->get('Location');
        $this->assertStringContainsString('/review/', $location, 'Unexpected redirect: '.$location.' | errors='.json_encode(session('errors'), JSON_UNESCAPED_UNICODE));
        $batchId = basename($location);
        $staging = app(DocxToStandardXmlService::class)->getStagingPayload($batchId);
        $this->assertIsArray($staging);

        $questions = collect($staging['sets'])->flatMap(static fn (array $s) => $s['questions'] ?? [])->keyBy('seq');
        $this->assertSame('Ms. Sato _____ the annual budget report yesterday.', $questions[101]['content'] ?? null);
        $this->assertSame('A', $questions[101]['correct'] ?? null);
        $this->assertStringContainsString('Cần động từ quá khứ đơn', (string) ($questions[101]['explanation'] ?? ''));

        // Số câu 139 đứng riêng dòng không bị isPageNoiseLine bỏ qua và bắt được "Chọn A"
        $this->assertSame('A', $questions[139]['correct'] ?? null);

        $warningsText = implode("\n", $staging['validation_errors'] ?? []);
        $this->assertStringContainsString('tự động hoán đổi', $warningsText);
    }

    public function test_gemini_vision_reads_scan_pdf_verbatim_english_and_filters_false_positive_table_images(): void
    {
        $this->seedToeicSections();
        $admin = User::factory()->admin()->create();
        config()->set('services.gemini.key', 'fake-gemini-key-for-test');
        config()->set('services.gemini.model', 'gemini-2.5-flash');

        $tmpScanDir = storage_path('app/public/staging/test_gemini_scan_'.uniqid());
        File::ensureDirectoryExists($tmpScanDir);
        $p24Img = $tmpScanDir.'/scan_page_24_full.jpg';
        $p25Img = $tmpScanDir.'/scan_page_25_full.jpg';
        $p24FalseTable = $tmpScanDir.'/scan_page_24_table_1.png';
        $p25RealTable = $tmpScanDir.'/scan_page_25_table_1.png';
        file_put_contents($p24Img, 'fake-jpg-24');
        file_put_contents($p25Img, 'fake-jpg-25');
        file_put_contents($p24FalseTable, 'fake-png-24');
        file_put_contents($p25RealTable, 'fake-png-25');

        $scanQuestionDoc = [
            'page_count' => 25,
            'pages' => [
                [
                    'page_no' => 24,
                    'width' => 595.0,
                    'height' => 842.0,
                    'is_two_column' => false,
                    'blocks' => [],
                    'tables' => [],
                    'images' => [],
                    'scan_page_image' => ['file_name' => 'scan_page_24_full.jpg', 'path' => $p24Img, 'page' => 24],
                    'scan_table_regions' => [['file_name' => 'scan_page_24_table_1.png', 'path' => $p24FalseTable, 'page' => 24, 'url' => '/storage/staging/test_gemini_scan/scan_page_24_table_1.png']],
                ],
                [
                    'page_no' => 25,
                    'width' => 595.0,
                    'height' => 842.0,
                    'is_two_column' => false,
                    'blocks' => [],
                    'tables' => [],
                    'images' => [],
                    'scan_page_image' => ['file_name' => 'scan_page_25_full.jpg', 'path' => $p25Img, 'page' => 25],
                    'scan_table_regions' => [['file_name' => 'scan_page_25_table_1.png', 'path' => $p25RealTable, 'page' => 25, 'url' => '/storage/staging/test_gemini_scan/scan_page_25_table_1.png']],
                ],
            ],
        ];

        $answerDoc = [
            'page_count' => 1,
            'pages' => [[
                'page_no' => 1,
                'width' => 595.0,
                'height' => 842.0,
                'is_two_column' => false,
                'blocks' => [],
                'tables' => [[
                    'rows' => [
                        'STT | Nội dung đề | Đáp án & Giải thích',
                        "181 | Truncated question?\n(A) Short A\n(B) Short B | Đáp án: B\nGiải thích: Chọn B vì thông tin trong email.",
                        "186 | Truncated form question?\n(A) Trunc A | Đáp án: D\nGiải thích: Chọn D theo biểu mẫu đơn hàng.",
                    ],
                    'text' => "STT | Nội dung đề | Đáp án & Giải thích\n181 | Truncated | Đáp án: B",
                ]],
                'images' => [],
            ]],
        ];

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [[
                            'text' => json_encode([
                                'groups' => [
                                    [
                                        'part' => 'PART7',
                                        'pages' => [24],
                                        'has_table_or_form' => false,
                                        'stimulus' => 'To: Staff\nFrom: Manager\nSubject: Office Renovation Schedule',
                                        'questions' => [[
                                            'seq' => 181,
                                            'content' => 'What is the purpose of the e-mail?',
                                            'options' => [
                                                'A' => 'To announce a new cafeteria menu',
                                                'B' => 'To inform staff about upcoming office renovations',
                                                'C' => 'To request feedback on a marketing plan',
                                                'D' => 'To schedule a quarterly budget meeting',
                                            ],
                                        ]],
                                    ],
                                    [
                                        'part' => 'PART7',
                                        'pages' => [25],
                                        'has_table_or_form' => true,
                                        'stimulus' => 'Customer Order Form - Please complete all fields.',
                                        'questions' => [[
                                            'seq' => 186,
                                            'content' => 'What item was ordered in the largest quantity?',
                                            'options' => [
                                                'A' => 'Laser printers',
                                                'B' => 'Ergonomic chairs',
                                                'C' => 'Standing desks',
                                                'D' => 'Wireless keyboards',
                                            ],
                                        ]],
                                    ],
                                ],
                            ], JSON_UNESCAPED_UNICODE),
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $this->app->bind(PdfLayoutExtractorInterface::class, static fn () => new class($scanQuestionDoc, $answerDoc) implements PdfLayoutExtractorInterface
        {
            /**
             * @param  array<string, mixed>  $qDoc
             * @param  array<string, mixed>  $aDoc
             */
            public function __construct(private array $qDoc, private array $aDoc) {}

            public function extract(string $pdfPath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                return str_contains(basename($pdfPath), 'answers') ? $this->aDoc : $this->qDoc;
            }
        });

        try {
            $resp = $this->actingAs($admin)->post(route('admin.questions.import.unified-preview'), [
                'import_file' => UploadedFile::fake()->create('de1_scan.pdf', 100, 'application/pdf'),
                'answer_file' => UploadedFile::fake()->create('rc1_answers.pdf', 100, 'application/pdf'),
                'import_scope' => 'READING',
                'publish_status' => 'ACTIVE',
            ]);
            $resp->assertRedirect();

            Http::assertNothingSent();

            $batchId = basename((string) $resp->headers->get('Location'));
            $staging = app(DocxToStandardXmlService::class)->getStagingPayload($batchId);
            $this->assertIsArray($staging);

            $setsBySeq = [];
            foreach ($staging['sets'] as $s) {
                foreach ($s['questions'] ?? [] as $q) {
                    $setsBySeq[(int) $q['seq']] = ['set' => $s, 'q' => $q];
                }
            }

            // Thuần thuật toán 0-token: không gọi Gemini API, dùng fallback từ File 2 và giữ nguyên không cắt viền
            $this->assertSame('Truncated question?', $setsBySeq[181]['q']['content'] ?? null);
            $this->assertSame('Short B', $setsBySeq[181]['q']['options']['B'] ?? null);
            $this->assertSame('B', $setsBySeq[181]['q']['correct'] ?? null);
            $this->assertStringContainsString('thông tin trong email', (string) ($setsBySeq[181]['q']['explanation'] ?? ''));

            $this->assertSame('Truncated form question?', $setsBySeq[186]['q']['content'] ?? null);
            $this->assertSame('D', $setsBySeq[186]['q']['correct'] ?? null);
        } finally {
            File::deleteDirectory($tmpScanDir);
        }
    }

    public function test_listening_parser_sorts_two_columns_and_attaches_cropped_vector_graphic(): void
    {
        $parser = app(PdfListeningQuestionParser::class);

        $extracted = [
            'pages' => [
                [
                    'page_no' => 5,
                    'width' => 600.0,
                    'height' => 800.0,
                    'blocks' => [
                        // Cột trái (x0=40)
                        ['x0' => 40.0, 'y0' => 100.0, 'x1' => 260.0, 'y1' => 130.0, 'text' => "42. What does the woman mean?\n(A) She cannot attend.\n(B) System is broken.\n(C) Meeting ends soon.\n(D) Change seating."],
                        // Cột phải (x0=320) ở cùng y0=100 (không được chen ngang cột trái)
                        ['x0' => 320.0, 'y0' => 100.0, 'x1' => 560.0, 'y1' => 130.0, 'text' => 'Questions 62-64 refer to the following price list.'],
                        ['x0' => 320.0, 'y0' => 260.0, 'x1' => 560.0, 'y1' => 330.0, 'text' => "62. Who is the gift for?\n(A) Donors\n(B) Volunteers\n(C) Employees\n(D) Clients"],
                        ['x0' => 320.0, 'y0' => 340.0, 'x1' => 560.0, 'y1' => 410.0, 'text' => "63. Look at the graphic. What is the price?\n(A) \$21\n(B) \$18\n(C) \$24\n(D) \$15"],
                        ['x0' => 320.0, 'y0' => 420.0, 'x1' => 560.0, 'y1' => 490.0, 'text' => "64. What will the woman send?\n(A) A graphic file\n(B) A list\n(C) An address\n(D) A number"],
                    ],
                    'tables' => [],
                    'images' => [],
                    'context_images' => [
                        [
                            'type' => 'listening_graphic',
                            'file_name' => 'page_5_graphic_1.png',
                            'relative_path' => 'storage/staging/import_test/page_5_graphic_1.png',
                            'page' => 5,
                            'col' => 'right',
                            'x0' => 320.0,
                            'y0' => 140.0,
                            'x1' => 560.0,
                            'y1' => 250.0,
                        ],
                    ],
                ],
            ],
        ];

        $questions = $parser->parse($extracted);
        $bySeq = [];
        foreach ($questions as $q) {
            $bySeq[(int) $q['question_number']] = $q;
        }

        // Câu 42 giữ đủ 4 đáp án A-D không bị cột phải ngắt ngang
        $this->assertCount(4, $bySeq[42]['options']);
        $this->assertSame('Change seating.', $bySeq[42]['options']['D']);

        // Cụm 62-64 được gắn đúng ảnh vector graphic
        $this->assertSame('storage/staging/import_test/page_5_graphic_1.png', $bySeq[62]['media_url']);
        $this->assertSame('storage/staging/import_test/page_5_graphic_1.png', $bySeq[63]['media_url']);
        $this->assertSame('storage/staging/import_test/page_5_graphic_1.png', $bySeq[64]['media_url']);
    }

    public function test_answer_script_parser_isolates_listening_explanations_across_groups(): void
    {
        $parser = app(PdfAnswerScriptParser::class);

        $extracted = [
            'pages' => [
                [
                    'page_no' => 1,
                    'blocks' => [],
                    'tables' => [
                        [
                            'rows' => [
                                '35-37 | M: Expense report. W: Hotel receipt. | | M: Báo cáo chi phí. W: Hóa đơn khách sạn.',
                                '35-37 | 35. What department? (B) 36. What problem? (C) 37. What will he do? (B) | B | 35. Bộ phận kế toán. 36. Chính sách không được tuân theo. 37. Phê duyệt hoàn tiền.',
                                '38-40 | M: Good morning, Demolola. | | M: Chào buổi sáng, Demolola.',
                                '38-40 | 38. What industry? (A) | A | 38. Ngành vận chuyển.',
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $parsed = $parser->parse($extracted);

        // Hội thoại dịch không nhồi vào explanation của 35-37; mỗi câu chỉ nhận đúng phần giải thích của chính nó
        $this->assertStringNotContainsString('Demolola', (string) ($parsed['explanations'][37] ?? ''));
        $this->assertStringNotContainsString('36.', (string) ($parsed['explanations'][35] ?? ''));
        $this->assertStringContainsString('Bộ phận kế toán', (string) ($parsed['explanations'][35] ?? ''));
        $this->assertStringContainsString('Phê duyệt hoàn tiền', (string) ($parsed['explanations'][37] ?? ''));
        $this->assertStringNotContainsString('Chào buổi sáng, Demolola', (string) ($parsed['transcripts'][38] ?? ''));
        $this->assertStringContainsString('Chào buổi sáng, Demolola', (string) ($parsed['explanations'][38] ?? ''));
    }

    public function test_google_drive_media_service_uploads_and_returns_lh3_url_with_cache(): void
    {
        $tmpDir = storage_path('app/public/staging/import_drive_test');
        File::ensureDirectoryExists($tmpDir);
        $credPath = $tmpDir.DIRECTORY_SEPARATOR.'service_account.json';
        $imgPath = $tmpDir.DIRECTORY_SEPARATOR.'graphic_test.png';

        File::put($credPath, '{"client_email":"test@studyprep.iam.gserviceaccount.com","private_key":"dummy"}');
        File::put($imgPath, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));

        config([
            'services.google_drive.credentials_path' => $credPath,
            'services.google_drive.shared_folder_id' => 'folder_123',
        ]);

        Http::fake([
            'https://www.googleapis.com/upload/drive/v3/files*' => Http::response(['id' => 'DRIVE_FILE_999'], 200),
            'https://www.googleapis.com/drive/v3/files/DRIVE_FILE_999/permissions' => Http::response(['id' => 'anyone'], 200),
        ]);

        try {
            $drive = new class extends GoogleDriveMediaService
            {
                protected function getAccessToken(): ?string
                {
                    return 'drive_tok_123';
                }
            };
            $docxService = app(DocxToStandardXmlService::class);

            $url1 = $drive->promoteStagingImage('storage/staging/import_drive_test/graphic_test.png', 'drive_test', $docxService);
            $url2 = $drive->promoteStagingImage('storage/staging/import_drive_test/graphic_test.png', 'drive_test', $docxService);

            $this->assertSame('https://lh3.googleusercontent.com/d/DRIVE_FILE_999', $url1);
            $this->assertSame($url1, $url2);
            // Đảm bảo cache hoạt động: chỉ upload đúng 1 lần (1 upload + 1 permission)
            Http::assertSentCount(2);

            $docxService->cleanupStagingDirectory('drive_test');
            $this->assertFalse(File::isDirectory($tmpDir));
        } finally {
            File::deleteDirectory($tmpDir);
        }
    }

    public function test_gemini_vision_visual_regions_crops_box_2d_with_python_and_attaches_to_stimulus_and_media_url(): void
    {
        $tmpDir = storage_path('app/public/staging/import_box2d_test');
        File::ensureDirectoryExists($tmpDir);

        $createBlankJpg = static function (string $path): void {
            $im = imagecreatetruecolor(1000, 1200);
            $white = imagecolorallocate($im, 255, 255, 255);
            imagefill($im, 0, 0, $white);
            imagejpeg($im, $path, 90);
            imagedestroy($im);
        };

        $fullP2 = $tmpDir.DIRECTORY_SEPARATOR.'scan_page_2_full.jpg';
        $fullP25 = $tmpDir.DIRECTORY_SEPARATOR.'scan_page_25_full.jpg';
        $createBlankJpg($fullP2);
        $createBlankJpg($fullP25);

        config(['services.gemini.key' => 'test-gemini-key', 'services.gemini.model' => 'gemini-2.5-flash']);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => json_encode([
                                    'groups' => [
                                        [
                                            'part' => 'PART1',
                                            'pages' => [2],
                                            'has_table_or_form' => true,
                                            'stimulus' => '',
                                            'visual_regions' => [
                                                ['page' => 2, 'box_2d' => [100, 100, 450, 550], 'type' => 'photo', 'question_seqs' => [1]],
                                            ],
                                            'questions' => [
                                                ['seq' => 1, 'content' => '', 'options' => ['A' => 'A1', 'B' => 'B1', 'C' => 'C1', 'D' => 'D1']],
                                            ],
                                        ],
                                        [
                                            'part' => 'PART7',
                                            'pages' => [25],
                                            'has_table_or_form' => true,
                                            'stimulus' => 'Please review the order form below.',
                                            'visual_regions' => [
                                                ['page' => 25, 'box_2d' => [480, 80, 880, 920], 'type' => 'table', 'question_seqs' => [186, 187]],
                                            ],
                                            'questions' => [
                                                ['seq' => 186, 'content' => 'What was ordered?', 'options' => ['A' => 'Desks', 'B' => 'Chairs', 'C' => 'Lamps', 'D' => 'Rugs']],
                                                ['seq' => 187, 'content' => 'When will it ship?', 'options' => ['A' => 'Monday', 'B' => 'Tuesday', 'C' => 'Wednesday', 'D' => 'Friday']],
                                            ],
                                        ],
                                    ],
                                ])],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        try {
            $patcher = app(OptionalGeminiPatchService::class);
            $extractedDoc = [
                'pages' => [
                    ['page_no' => 2, 'blocks' => [], 'scan_page_image' => ['path' => $fullP2], 'scan_table_regions' => []],
                    ['page_no' => 25, 'blocks' => [], 'scan_page_image' => ['path' => $fullP25], 'scan_table_regions' => []],
                ],
            ];

            $geminiQuestions = $patcher->extractQuestionsFromScanPages($extractedDoc, 'FULL_LR');
            $service = app(PdfExamImportService::class);
            $method = new \ReflectionMethod($service, 'attachVerifiedScanTableImages');
            $method->setAccessible(true);
            $attached = $method->invoke($service, $geminiQuestions, $extractedDoc);

            $bySeq = [];
            foreach ($attached as $q) {
                $bySeq[(int) $q['question_number']] = $q;
            }

            // Part 1 gắn vào media_url; Part 7 gắn thẻ <img> vào stimulus
            $this->assertStringContainsString('scan_page_2_crop_1.png', (string) ($bySeq[1]['media_url'] ?? ''));
            $this->assertFileExists($tmpDir.DIRECTORY_SEPARATOR.'scan_page_2_crop_1.png');

            $this->assertStringContainsString('scan_page_25_crop_1.png', (string) ($bySeq[186]['stimulus_text'] ?? ''));
            $this->assertStringContainsString('scan_page_25_crop_1.png', (string) ($bySeq[187]['stimulus_text'] ?? ''));
            $this->assertFileExists($tmpDir.DIRECTORY_SEPARATOR.'scan_page_25_crop_1.png');

            // Ảnh full tạm phải bị xóa sau khi cắt xong
            $this->assertFileDoesNotExist($fullP2);
            $this->assertFileDoesNotExist($fullP25);
        } finally {
            File::deleteDirectory($tmpDir);
        }
    }

    public function test_gemini_sliding_window_merges_part5_question_split_across_pages(): void
    {
        $tmpDir = storage_path('app/public/staging/import_sw_test');
        File::ensureDirectoryExists($tmpDir);
        $pages = [];
        for ($p = 1; $p <= 4; $p++) {
            $imgPath = $tmpDir.DIRECTORY_SEPARATOR."scan_page_{$p}_full.jpg";
            File::put($imgPath, 'dummy_jpg');
            $pages[] = ['page_no' => $p, 'scan_page_image' => ['path' => $imgPath]];
        }

        config(['services.gemini.key' => 'test-gemini-key', 'services.gemini.model' => 'gemini-2.5-flash']);

        $callIndex = 0;
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => function () use (&$callIndex) {
                $callIndex++;
                if ($callIndex === 1) {
                    // Cửa sổ [1, 2, 3]: câu 122 có content đầy đủ nhưng mới có A, B ở cuối trang 3
                    $payload = [
                        'groups' => [[
                            'part' => 'PART5',
                            'pages' => [3],
                            'stimulus' => '',
                            'questions' => [[
                                'seq' => 122,
                                'content' => 'Mr. Tanaka asked the team to ------- the quarterly report.',
                                'options' => ['A' => 'finalize', 'B' => 'finalizing', 'C' => '', 'D' => ''],
                            ]],
                        ]],
                    ];
                } else {
                    // Cửa sổ [3, 4]: trang 4 có trọn vẹn A, B, C, D của câu 122
                    $payload = [
                        'groups' => [[
                            'part' => 'PART5',
                            'pages' => [4],
                            'stimulus' => '',
                            'questions' => [[
                                'seq' => 122,
                                'content' => '',
                                'options' => ['A' => 'finalize', 'B' => 'finalizing', 'C' => 'finalized', 'D' => 'finalization'],
                            ]],
                        ]],
                    ];
                }

                return Http::response([
                    'candidates' => [['content' => ['parts' => [['text' => json_encode($payload)]]]]],
                ], 200);
            },
        ]);

        try {
            $questions = app(OptionalGeminiPatchService::class)->extractQuestionsFromScanPages(['pages' => $pages], 'READING');

            $this->assertCount(1, $questions);
            $this->assertSame(122, $questions[0]['question_number']);
            $this->assertSame('Mr. Tanaka asked the team to ------- the quarterly report.', $questions[0]['content']);
            $this->assertSame([
                'A' => 'finalize',
                'B' => 'finalizing',
                'C' => 'finalized',
                'D' => 'finalization',
            ], $questions[0]['options']);
        } finally {
            File::deleteDirectory($tmpDir);
        }
    }

    public function test_bulk_import_hides_gemini_key_ui_and_enforces_strict_skill_locking_and_manual_drive_upload(): void
    {
        $admin = User::factory()->admin()->create();

        // 1. Giao diện Bulk Import sạch sẽ, không còn ô nhập GEMINI_API_KEY
        $pageResp = $this->actingAs($admin)->get(route('admin.questions.bulk-import'));
        $pageResp->assertOk();
        $pageResp->assertDontSee('geminiApiKeyInput', false);

        // 2. Khóa chặt kỹ năng trong WordQuestionImportService: chọn LISTENING phải loại bỏ câu Reading 101+
        $wordParser = app(WordQuestionImportService::class);
        $listeningOnly = $wordParser->parseLines([
            '1. Look at the picture.',
            '(A) One (B) Two (C) Three (D) Four',
            'ACTUAL TEST 1 - READING',
            '101. She ------- to the office yesterday.',
            '(A) go (B) went (C) gone (D) going',
        ], 'LISTENING');
        $this->assertCount(1, $listeningOnly);
        $this->assertSame('PART1', $listeningOnly[0]['part_code']);

        // 3. Ảnh cắt thủ công (set_images) khi Lưu phải đẩy lên Google Drive (1Ocn0ETqzFEs5mHPAqCn67qNRtG_cXWpa) và xóa file tạm
        Storage::fake('public');
        $tmpSaDir = storage_path('app/public/staging/sa_manual_'.uniqid());
        File::ensureDirectoryExists($tmpSaDir);
        $credPath = $tmpSaDir.DIRECTORY_SEPARATOR.'sa.json';
        File::put($credPath, json_encode([
            'client_email' => 'studyprep-bot@example.iam.gserviceaccount.com',
            'private_key' => 'dummy-key',
        ]));

        config([
            'services.google_drive.credentials_path' => $credPath,
            'services.google_drive.folder_id' => '1Ocn0ETqzFEs5mHPAqCn67qNRtG_cXWpa',
        ]);

        $this->app->instance(GoogleDriveMediaService::class, new class extends GoogleDriveMediaService
        {
            protected function getAccessToken(): ?string
            {
                return 'drive_tok_manual_123';
            }
        });

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'fake-access-token'], 200),
            'https://www.googleapis.com/upload/drive/v3/files*' => Http::response(['id' => 'manual_drive_img_999'], 200),
            'https://www.googleapis.com/drive/v3/files/manual_drive_img_999/permissions*' => Http::response(['id' => 'perm_1'], 200),
        ]);

        $batchId = 'manual_drive_test_'.uniqid();
        app(DocxToStandardXmlService::class)->saveStagingPayload($batchId, [
            'batch_id' => $batchId,
            'target_test_id' => null,
            'target_section_id' => null,
            'publish_status' => 'ACTIVE',
            'sets' => [[
                'part' => 'PART7',
                'group_title' => 'Passage 147-148',
                'stimulus' => 'Manual screenshot needed.',
                'media_url' => null,
                'questions' => [[
                    'seq' => 147,
                    'content' => 'What is the notice about?',
                    'options' => ['A' => 'A', 'B' => 'B', 'C' => 'C', 'D' => 'D'],
                    'correct' => 'A',
                    'explanation' => '',
                ]],
            ]],
        ]);

        $manualPng = UploadedFile::fake()->image('manual_table.png', 400, 300);
        $commitResp = $this->actingAs($admin)->post(route('admin.questions.import.commit', ['batchId' => $batchId]), [
            'publish_status' => 'ACTIVE',
            'set_images' => [0 => $manualPng],
            'sets' => [[
                'part' => 'PART7',
                'group_title' => 'Passage 147-148',
                'stimulus' => 'Manual screenshot needed.',
                'questions' => [[
                    'seq' => 147,
                    'content' => 'What is the notice about?',
                    'options' => ['A' => 'A', 'B' => 'B', 'C' => 'C', 'D' => 'D'],
                    'correct' => 'A',
                    'explanation' => '',
                ]],
            ]],
        ]);
        $commitResp->assertRedirect();

        $savedSet = QuestionSet::query()->latest('id')->first();
        $this->assertNotNull($savedSet);
        $this->assertSame('https://lh3.googleusercontent.com/d/manual_drive_img_999', $savedSet->media_url);
        $this->assertCount(0, Storage::disk('public')->files('questions/images'));
        File::deleteDirectory($tmpSaDir);
    }

    public function test_gemini_vision_filters_out_full_page_box_2d_over_85_percent_area(): void
    {
        $tmpDir = storage_path('app/public/staging/import_filter85_test');
        File::ensureDirectoryExists($tmpDir);
        $imgPath = $tmpDir.DIRECTORY_SEPARATOR.'scan_page_25_full.jpg';
        File::put($imgPath, 'dummy_jpg');

        config(['services.gemini.key' => 'test-gemini-key', 'services.gemini.model' => 'gemini-2.5-flash']);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => json_encode([
                                    'groups' => [
                                        [
                                            'part' => 'PART7',
                                            'pages' => [25],
                                            'has_table_or_form' => true,
                                            'stimulus' => 'Order form details.',
                                            'visual_regions' => [
                                                // Viền toàn trang (> 85% diện tích) -> phải bị loại
                                                ['page' => 25, 'box_2d' => [10, 10, 990, 990], 'type' => 'table', 'question_seqs' => [186]],
                                                // Bảng thực sự bên trong (< 85%) -> phải được giữ lại
                                                ['page' => 25, 'box_2d' => [450, 100, 820, 880], 'type' => 'table', 'question_seqs' => [186]],
                                            ],
                                            'questions' => [
                                                ['seq' => 186, 'content' => 'What was ordered?', 'options' => ['A' => 'Desks', 'B' => 'Chairs', 'C' => 'Lamps', 'D' => 'Rugs']],
                                            ],
                                        ],
                                    ],
                                ])],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        try {
            $questions = app(OptionalGeminiPatchService::class)->extractQuestionsFromScanPages([
                'pages' => [
                    ['page_no' => 25, 'scan_page_image' => ['path' => $imgPath]],
                ],
            ], 'READING');

            $this->assertCount(1, $questions);
            $this->assertCount(1, $questions[0]['visual_regions']);
            $this->assertSame([450, 100, 820, 880], $questions[0]['visual_regions'][0]['box_2d']);
        } finally {
            File::deleteDirectory($tmpDir);
        }
    }

    public function test_python_pdf_extractor_enforces_75_percent_area_and_conditional_cropping(): void
    {
        $tmpDir = storage_path('app/public/staging/py_filter75_'.uniqid());
        File::ensureDirectoryExists($tmpDir);
        $pdfPath = $tmpDir.DIRECTORY_SEPARATOR.'sample_conditional.pdf';

        $pythonBin = trim((string) config('services.pdf_import.python_binary', 'python'));
        if ($pythonBin === 'python' && is_file('D:\\laragon\\bin\\python\\python-3.10\\python.exe')) {
            $pythonBin = 'D:\\laragon\\bin\\python\\python-3.10\\python.exe';
            config(['services.pdf_import.python_binary' => $pythonBin]);
        }
        $buildScript = <<<'PY'
import sys, fitz
from PIL import Image
import io

pdf_path = sys.argv[1]
doc = fitz.open()

# Page 1: Part 1 with 1 valid bitmap (160x120) and 1 >90% full-page bitmap (580x810 on 595x842)
p1 = doc.new_page(width=595, height=842)
p1.insert_text((50, 40), "PART 1\n1. Look at the picture.\n(A) A (B) B (C) C (D) D")
buf_small = io.BytesIO()
Image.new("RGB", (160, 120), (30, 100, 200)).save(buf_small, format="PNG")
p1.insert_image(fitz.Rect(60, 100, 220, 220), stream=buf_small.getvalue())

buf_huge = io.BytesIO()
Image.new("RGB", (580, 810), (220, 220, 220)).save(buf_huge, format="PNG")
p1.insert_image(fitz.Rect(8, 16, 588, 826), stream=buf_huge.getvalue())

# Page 2: Part 7 with 1 >75% page border frame + 1 real 2x2 table (<75%)
p2 = doc.new_page(width=595, height=842)
p2.insert_text((50, 40), "PART 7\nQuestions 147-148 refer to the following notice.\n147. What is listed?\n(A) A (B) B (C) C (D) D")
# Real 2x2 table grid
for x in (60, 220, 380):
    p2.draw_line((x, 200), (x, 340))
for y in (200, 270, 340):
    p2.draw_line((60, y), (380, y))
p2.insert_text((70, 230), "Item")
p2.insert_text((230, 230), "Price")
p2.insert_text((70, 300), "Desk")
p2.insert_text((230, 300), "$200")

# Whole-page border (>75% area)
p2.draw_rect(fitz.Rect(10, 10, 585, 830))

doc.save(pdf_path)
PY;
        $buildPy = $tmpDir.DIRECTORY_SEPARATOR.'make_pdf.py';
        File::put($buildPy, $buildScript);

        try {
            $proc = new Process([$pythonBin, $buildPy, $pdfPath]);
            $proc->run();
            if (! $proc->isSuccessful() || ! File::exists($pdfPath)) {
                $this->markTestSkipped('Python PyMuPDF/Pillow not available in this environment.');
            }

            $outDir = $tmpDir.DIRECTORY_SEPARATOR.'out';
            File::ensureDirectoryExists($outDir);
            $extracted = app(PdfLayoutExtractorInterface::class)->extract($pdfPath, $outDir, '/storage/staging/py_filter75_out', 'AUTO');

            // Không bao giờ render full-page 250 DPI
            $this->assertEmpty(glob($outDir.DIRECTORY_SEPARATOR.'scan_page_*_full.jpg'));

            // Trang 1: chỉ giữ ảnh 160x120, lọc bỏ ảnh >75% diện tích trang
            $p1Images = $extracted['pages'][0]['images'] ?? [];
            $this->assertCount(1, $p1Images);
            $this->assertSame(160, (int) ($p1Images[0]['width'] ?? 0));

            // Trang 2 (Part 7): chỉ giữ bảng 2x2 thực sự (<75% trang), không cắt khung viền cả trang
            $p2Tables = $extracted['pages'][1]['tables'] ?? [];
            $this->assertCount(1, $p2Tables);
            $this->assertLessThan(0.75 * 595 * 842, ($p2Tables[0]['x1'] - $p2Tables[0]['x0']) * ($p2Tables[0]['y1'] - $p2Tables[0]['y0']));
        } finally {
            File::deleteDirectory($tmpDir);
        }
    }

    public function test_listening_parsers_preserve_part_boundaries_wrapped_options_and_deduplicate_text(): void
    {
        $admin = User::factory()->admin()->create();

        $questionDoc = [
            'page_count' => 2,
            'pages' => [
                [
                    'page_no' => 1,
                    'width' => 595.0,
                    'height' => 842.0,
                    'is_two_column' => false,
                    'blocks' => [
                        ['x0' => 50, 'y0' => 50, 'x1' => 500, 'y1' => 120, 'col' => 'single', 'text' => "29. Where is the new printer?\n(A) In the copy room.\n(B) Next Tuesday.\n(C) Yes, I printed it."],
                        ['x0' => 50, 'y0' => 130, 'x1' => 500, 'y1' => 200, 'col' => 'single', 'text' => "30. When does the flight leave?\n(A) At 9 A.M.\n(B) Gate 4.\n(C) By train."],
                        ['x0' => 50, 'y0' => 210, 'x1' => 500, 'y1' => 280, 'col' => 'single', 'text' => "31. Who called earlier?\n(A) The supplier.\n(B) In an hour.\n(C) Yes, please."],
                    ],
                    'tables' => [],
                    'images' => [],
                ],
                [
                    'page_no' => 2,
                    'width' => 595.0,
                    'height' => 842.0,
                    'is_two_column' => false,
                    'blocks' => [
                        ['x0' => 50, 'y0' => 50, 'x1' => 500, 'y1' => 160, 'col' => 'single', 'text' => "32 - 34\n32. Why is the man calling?\n(A) To book a room (B) To cancel an order (C) To check hours (D) To confirm a price\n33. What does the woman offer?\n(A) A refund (B) A discount (C) Free shipping (D) An upgrade\n34. What will happen next?\n(A) An email will be sent (B) A form will be signed (C) A call will be returned (D) A payment will be processed"],
                        ['x0' => 50, 'y0' => 180, 'x1' => 500, 'y1' => 280, 'col' => 'single', 'text' => "56 - 58\n56. What is unique about the woman's cookbook recipes?\n(A) Simple\ningredients\n(B) Wedding\ncelebrations\n(C) Regional\ndishes\n(D) Quick\npreparation"],
                    ],
                    'tables' => [],
                    'images' => [],
                ],
            ],
        ];

        $answerDoc = [
            'page_count' => 1,
            'pages' => [[
                'page_no' => 1,
                'width' => 595.0,
                'height' => 842.0,
                'is_two_column' => false,
                'blocks' => [
                    ['x0' => 50, 'y0' => 40, 'x1' => 500, 'y1' => 300, 'col' => 'single', 'text' => "35 - 37\nTranscript:\nM: Welcome to the studio.\nM: Welcome to the studio.\n35. (A)\n36. (B)\n37. (C)\nGiải thích: Chọn C vì khách mời đến phòng thu.\nGiải thích: Chọn C vì khách mời đến phòng thu.\n38 - 40 M So-Jin, did you finish the report?\nW: Yes, I sent it this morning."],
                ],
                'tables' => [[
                    'rows' => [
                        'STT | Nội dung | Đáp án | Giải thích',
                        '29 | Where is the new printer? | A | Chọn A.',
                        '30 | When does the flight leave? | A | Chọn A.',
                        '31 | Who called earlier? | A | Chọn A.',
                        "32 - 34 | 32. Why?\n33. Offer?\n34. Next? | 32. A\n33. B\n34. D | 32. Chọn A\n33. Chọn B\n34. Chọn D",
                        "92 - 94 | 94. What is announced?\n(A) New\npolicy\n(B) Office\nrelocation\n(C) Staff\ntraining\n(D) Holiday\nschedule | 94. B | 94. Chọn B",
                        "98 - 100 | 98. What should listeners do?\n(A) Visit a\nwebsite\n(B) Call an\nagent\n(C) Send a\nletter\n(D) Fill a\nform | 98. A | 98. Chọn A",
                    ],
                    'text' => 'Listening answer script',
                ]],
                'images' => [],
            ]],
        ];

        $this->app->bind(PdfLayoutExtractorInterface::class, static fn () => new class($questionDoc, $answerDoc) implements PdfLayoutExtractorInterface
        {
            /**
             * @param  array<string, mixed>  $qDoc
             * @param  array<string, mixed>  $aDoc
             */
            public function __construct(private array $qDoc, private array $aDoc) {}

            public function extract(string $pdfPath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                return str_contains(basename($pdfPath), 'answers') ? $this->aDoc : $this->qDoc;
            }
        });

        $resp = $this->actingAs($admin)->post(route('admin.questions.import.unified-preview'), [
            'import_file' => UploadedFile::fake()->create('listening_test.pdf', 100, 'application/pdf'),
            'answer_file' => UploadedFile::fake()->create('listening_answers.pdf', 100, 'application/pdf'),
            'import_scope' => 'LISTENING',
            'publish_status' => 'ACTIVE',
        ]);
        $resp->assertRedirect();

        $batchId = basename((string) $resp->headers->get('Location'));
        $staging = app(DocxToStandardXmlService::class)->getStagingPayload($batchId);
        $this->assertIsArray($staging);

        $bySeq = [];
        foreach ($staging['sets'] as $s) {
            foreach ($s['questions'] ?? [] as $q) {
                $bySeq[(int) $q['seq']] = ['set' => $s, 'q' => $q];
            }
        }

        // 1. Part 2 (29..31) giữ đúng 3 options, không bị câu 34 ghi đè, không mất 30..34
        $this->assertArrayHasKey(29, $bySeq);
        $this->assertArrayHasKey(30, $bySeq);
        $this->assertArrayHasKey(31, $bySeq);
        $this->assertArrayHasKey(32, $bySeq);
        $this->assertArrayHasKey(34, $bySeq);
        $this->assertSame('In the copy room.', $bySeq[29]['q']['options']['A'] ?? null);
        $this->assertCount(3, $bySeq[29]['q']['options'] ?? []);
        $this->assertSame('PART3', $bySeq[32]['set']['part'] ?? null);
        $this->assertSame('L_32_34', $bySeq[32]['set']['group_key'] ?? $bySeq[32]['set']['group_key'] ?? 'L_32_34');

        // 2. Câu 56, 94, 98 gãy dòng vẫn bóc đủ 4 options A..D
        $this->assertSame('Wedding celebrations', $bySeq[56]['q']['options']['B'] ?? null);
        $this->assertCount(4, $bySeq[56]['q']['options'] ?? []);

        // 3. Không lặp đôi transcript/explanation và không tràn 38 - 40 vào explanation câu 37
        $scriptParsed = app(PdfAnswerScriptParser::class)->parse($answerDoc);
        $this->assertSame('M: Welcome to the studio.', $scriptParsed['transcripts'][35] ?? null);
        $exp37 = (string) ($scriptParsed['explanations'][37] ?? '');
        $this->assertStringNotContainsString('38 - 40', $exp37);
        $this->assertStringNotContainsString('So-Jin', $exp37);
        $this->assertSame(1, substr_count($exp37, 'Chọn C vì khách mời đến phòng thu.'));

        // Bảng hẹp 94 & 98 từ File 2 fallback vẫn đủ 4 options
        $fbBySeq = [];
        foreach ($scriptParsed['fallback_questions'] as $fq) {
            $fbBySeq[(int) $fq['question_number']] = $fq;
        }
        $this->assertSame('Office relocation', $fbBySeq[94]['options']['B'] ?? null);
        $this->assertSame('Fill a form', $fbBySeq[98]['options']['D'] ?? null);
    }

    public function test_listening_parsers_extract_part1_without_stem_wrapped_group_headers_and_clean_vn_dialogue_split(): void
    {
        $admin = User::factory()->admin()->create();

        $questionDoc = [
            'page_count' => 2,
            'pages' => [
                [
                    'page_no' => 1,
                    'width' => 595.0,
                    'height' => 842.0,
                    'is_two_column' => false,
                    'blocks' => [
                        ['x0' => 50, 'y0' => 40, 'x1' => 500, 'y1' => 180, 'col' => 'single', 'text' => "PART 1\n1.\n(A) He is typing.\n(B) He is reading.\n(C) He is walking.\n(D) He is driving.\n2.\n(A) Cars are parked.\n(B) Trees are trimmed.\n(C) People are seated.\n(D) Boats are docked."],
                        ['x0' => 50, 'y0' => 200, 'x1' => 500, 'y1' => 320, 'col' => 'single', 'text' => "PART 2\n7.\nWhere is the conference room?\n(A) Down the hall.\n(B) At 2 P.M.\n(C) Yes, it is.\n28.\nWho will lead the workshop?\n(A) Ms. Tran will.\n(B) Next Monday.\n(C) In Room 302."],
                    ],
                    'tables' => [],
                    'images' => [],
                ],
                [
                    'page_no' => 2,
                    'width' => 595.0,
                    'height' => 842.0,
                    'is_two_column' => false,
                    'blocks' => [
                        ['x0' => 50, 'y0' => 40, 'x1' => 500, 'y1' => 180, 'col' => 'single', 'text' => "32 -\n34\n32. What is the problem?\n(A) A delayed flight (B) A lost badge (C) A broken printer (D) A closed road\n33. What does the woman suggest?\n(A) Call IT (B) Restart it (C) Use another floor (D) Wait an hour\n34. What will the man do?\n(A) Send a ticket (B) Go upstairs (C) Leave early (D) Buy paper"],
                        ['x0' => 50, 'y0' => 200, 'x1' => 500, 'y1' => 340, 'col' => 'single', 'text' => "68 -\n70\n68. Where is the speaker?\n(A) At a museum (B) At a station (C) At a hotel (D) At a bank\n69. What is mentioned?\n(A) Free tours (B) Late closing (C) New exhibits (D) Group rates\n70. What should visitors do?\n(A) Sign in (B) Show tickets (C) Check bags (D) Stay together"],
                    ],
                    'tables' => [],
                    'images' => [],
                ],
            ],
        ];

        $answerDoc = [
            'page_count' => 1,
            'pages' => [[
                'page_no' => 1,
                'width' => 595.0,
                'height' => 842.0,
                'is_two_column' => false,
                'blocks' => [],
                'tables' => [[
                    'rows' => [
                        'STT | Nội dung | Đáp án | Giải thích',
                        '1 | (A) He is typing. (B) He is reading. (C) He is walking. (D) He is driving. | A | Anh ấy đang gõ phím.',
                        '2 | (A) Cars are parked. (B) Trees are trimmed. (C) People are seated. (D) Boats are docked. | C | Mọi người đang ngồi.',
                        '7 | Where is the conference room? | A | Phòng họp ở cuối hành lang.',
                        '28 | Who will lead the workshop? | A | Cô Trần sẽ chủ trì.',
                        "32 - 34 | M: The printer is jammed.\nW: Use the one on floor 3. | 32. C\n33. C\n34. B | Nam: Máy in bị kẹt.\nNữ: Dùng máy ở tầng 3.",
                        "32 - 34 | 32. What is the problem?\n33. What does the woman suggest?\n34. What will the man do? | | 32. Vấn đề là gì?\n(C) Máy in hỏng\n(C) A broken printer\n33. Cô ấy gợi ý gì?\n(C) Dùng tầng khác\n34. Anh ấy sẽ làm gì?\n(B) Lên lầu",
                        "68 - 70 | M: Welcome to the museum. | 68. A\n69. A\n70. B | Nam: Chào mừng đến bảo tàng.",
                    ],
                    'text' => 'Answer script table',
                ]],
                'images' => [],
            ]],
        ];

        $this->app->bind(PdfLayoutExtractorInterface::class, static fn () => new class($questionDoc, $answerDoc) implements PdfLayoutExtractorInterface
        {
            /**
             * @param  array<string, mixed>  $qDoc
             * @param  array<string, mixed>  $aDoc
             */
            public function __construct(private array $qDoc, private array $aDoc) {}

            public function extract(string $pdfPath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
            {
                return str_contains(basename($pdfPath), 'answers') ? $this->aDoc : $this->qDoc;
            }
        });

        $resp = $this->actingAs($admin)->post(route('admin.questions.import.unified-preview'), [
            'import_file' => UploadedFile::fake()->create('listening_full.pdf', 100, 'application/pdf'),
            'answer_file' => UploadedFile::fake()->create('listening_full_answers.pdf', 100, 'application/pdf'),
            'import_scope' => 'LISTENING',
            'publish_status' => 'ACTIVE',
        ]);
        $resp->assertRedirect();

        $batchId = basename((string) $resp->headers->get('Location'));
        $staging = app(DocxToStandardXmlService::class)->getStagingPayload($batchId);
        $this->assertIsArray($staging);

        $bySeq = [];
        foreach ($staging['sets'] as $s) {
            foreach ($s['questions'] ?? [] as $q) {
                $bySeq[(int) $q['seq']] = ['set' => $s, 'q' => $q];
            }
        }

        // 1. Part 1 (1..2) không có câu hỏi dẫn vẫn có đủ 4 options và content rỗng
        $this->assertSame('', $bySeq[1]['q']['content']);
        $this->assertCount(4, $bySeq[1]['q']['options']);
        $this->assertCount(4, $bySeq[2]['q']['options']);

        // 2. Số câu đứng riêng dòng (7., 28.) và tiêu đề nhóm ngắt dòng (32 -\n34, 68 -\n70) đủ hết
        $this->assertSame('Where is the conference room?', $bySeq[7]['q']['content']);
        $this->assertSame('Who will lead the workshop?', $bySeq[28]['q']['content']);
        $this->assertArrayHasKey(32, $bySeq);
        $this->assertArrayHasKey(34, $bySeq);
        $this->assertArrayHasKey(68, $bySeq);
        $this->assertArrayHasKey(70, $bySeq);

        // 3. <transcript> chỉ giữ lời thoại tiếng Anh; dịch hội thoại Nam:/Nữ: chuyển xuống đầu explanation câu 32 (câu đầu cụm)
        $tr32 = (string) ($bySeq[32]['set']['transcript'] ?? '');
        $this->assertStringContainsString('M: The printer is jammed.', $tr32);
        $this->assertStringNotContainsString('Nam:', $tr32);
        $this->assertStringNotContainsString('Nữ:', $tr32);

        $exp32 = (string) ($bySeq[32]['q']['explanation'] ?? '');
        $this->assertStringContainsString('Nam: Máy in bị kẹt.', $exp32);
        $this->assertStringNotContainsString('(C) A broken printer', $exp32);
        $this->assertStringNotContainsString('M: The printer is jammed.', $exp32);
        $this->assertStringNotContainsString('Nam:', (string) ($bySeq[33]['q']['explanation'] ?? ''));
    }
}
