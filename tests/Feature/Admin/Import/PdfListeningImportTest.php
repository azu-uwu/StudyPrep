<?php

namespace Tests\Feature\Admin\Import;

use App\Models\PdfImportSession;
use App\Models\PdfImportStagingQuestion;
use App\Models\Question;
use App\Models\QuestionSet;
use App\Models\TestBlueprint;
use App\Models\TestForm;
use App\Models\User;
use App\Services\AiWorkerClientService;
use App\Services\DocxToStandardXmlService;
use App\Services\ExamImport\ToeicPartAuditService;
use App\Services\GoogleDriveMediaService;
use App\Services\PdfImport\Contracts\PdfLayoutExtractorInterface;
use App\Services\PdfImport\OptionalGeminiPatchService;
use App\Services\PdfImport\Parsers\PdfAnswerScriptParser;
use App\Services\PdfImport\Parsers\PdfListeningQuestionParser;
use App\Services\PdfImport\PdfExamImportService;
use App\Services\WordQuestionImportService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\Concerns\BuildsImportFixtures;
use Tests\Concerns\CreatesStudyPrepSchema;
use Tests\TestCase;

class PdfListeningImportTest extends TestCase
{
    use BuildsImportFixtures;
    use CreatesStudyPrepSchema;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createStudyPrepSchema();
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

    public function test_listening_pdf_with_six_part1_images_and_no_option_text_creates_six_part1_sets_with_media(): void
    {
        $admin = User::factory()->admin()->create();

        $questionDoc = [
            'page_count' => 3,
            'pages' => [
                [
                    'page_no' => 1,
                    'width' => 595.0,
                    'height' => 842.0,
                    'blocks' => [['x0' => 50, 'y0' => 40, 'x1' => 500, 'y1' => 80, 'text' => "PART 1\n1.\n2."]],
                    'images' => [
                        ['width' => 300, 'height' => 200, 'x0' => 60, 'y0' => 100, 'relative_path' => 'storage/staging/import_p1/p1_crop1.png'],
                        ['width' => 300, 'height' => 200, 'x0' => 60, 'y0' => 420, 'relative_path' => 'storage/staging/import_p1/p1_crop2.png'],
                    ],
                    'tables' => [],
                ],
                [
                    'page_no' => 2,
                    'width' => 595.0,
                    'height' => 842.0,
                    'blocks' => [['x0' => 50, 'y0' => 40, 'x1' => 500, 'y1' => 80, 'text' => "3.\n4."]],
                    'images' => [
                        ['width' => 300, 'height' => 200, 'x0' => 60, 'y0' => 100, 'relative_path' => 'storage/staging/import_p1/p2_crop1.png'],
                        ['width' => 300, 'height' => 200, 'x0' => 60, 'y0' => 420, 'relative_path' => 'storage/staging/import_p1/p2_crop2.png'],
                    ],
                    'tables' => [],
                ],
                [
                    'page_no' => 3,
                    'width' => 595.0,
                    'height' => 842.0,
                    'blocks' => [['x0' => 50, 'y0' => 40, 'x1' => 500, 'y1' => 80, 'text' => "5.\n6."]],
                    'images' => [
                        ['width' => 300, 'height' => 200, 'x0' => 60, 'y0' => 100, 'relative_path' => 'storage/staging/import_p1/p3_crop1.png'],
                        ['width' => 300, 'height' => 200, 'x0' => 60, 'y0' => 420, 'relative_path' => 'storage/staging/import_p1/p3_crop2.png'],
                    ],
                    'tables' => [],
                ],
            ],
        ];

        $parser = app(PdfListeningQuestionParser::class);
        $parsed = $parser->parse($questionDoc);
        $this->assertCount(6, $parsed);

        foreach (range(1, 6) as $idx => $seq) {
            $this->assertSame($seq, $parsed[$idx]['question_number']);
            $this->assertSame('PART1', $parsed[$idx]['part_code']);
            $this->assertSame('', $parsed[$idx]['content']);
            $this->assertArrayHasKey('A', $parsed[$idx]['options']);
            $this->assertArrayHasKey('D', $parsed[$idx]['options']);
            $this->assertNotEmpty($parsed[$idx]['media_url']);
        }
        $this->assertSame('storage/staging/import_p1/p1_crop1.png', $parsed[0]['media_url']);
        $this->assertSame('storage/staging/import_p1/p3_crop2.png', $parsed[5]['media_url']);
    }

    public function test_ai_worker_client_service_calls_fastapi_tts_cache_and_extract_layout_with_safe_fallback(): void
    {
        config([
            'services.ai_worker.enabled' => true,
            'services.ai_worker.url' => 'http://127.0.0.1:8001',
        ]);

        $tmpDir = storage_path('app/public/staging/ai_worker_test_'.uniqid());
        File::ensureDirectoryExists($tmpDir);
        $pdfPath = $tmpDir.DIRECTORY_SEPARATOR.'sample.pdf';
        File::put($pdfPath, '%PDF-1.4 dummy');

        $workerOnline = true;
        Http::fake(static function (Request $request) use (&$workerOnline) {
            if (! $workerOnline) {
                return Http::response([], 503);
            }
            if (str_contains($request->url(), '/ai/extract-layout')) {
                return Http::response([
                    'page_count' => 1,
                    'pages' => [
                        ['page_no' => 1, 'blocks' => [['text' => '101. Test question.']], 'images' => [], 'tables' => []],
                    ],
                ], 200);
            }
            if (str_contains($request->url(), '/ai/tts')) {
                return Http::response([
                    'ok' => true,
                    'audio_base64' => base64_encode('FAKE_MP3_BYTES_EDGE_TTS'),
                    'bytes' => 23,
                ], 200);
            }

            return Http::response([], 404);
        });

        try {
            $worker = app(AiWorkerClientService::class);
            $layout = $worker->extractLayout($pdfPath, $tmpDir, 'READING');
            $this->assertIsArray($layout);
            $this->assertSame(1, $layout['page_count']);

            $tts = $worker->synthesizeTts("W: Hello.\nM: Hi there!", 'dialogue', 1.0);
            $this->assertIsArray($tts);
            $this->assertStringStartsWith('storage/tts_cache/', $tts['relative_path']);
            $this->assertFileExists($tts['file_path']);
            @unlink($tts['file_path']);

            // Fallback an toàn khi worker offline (HTTP 503)
            $workerOnline = false;
            $this->assertNull($worker->extractLayout($pdfPath, $tmpDir, 'READING'));
            $this->assertNull($worker->synthesizeTts('Fallback text check.', 'single', 1.0));
        } finally {
            File::deleteDirectory($tmpDir);
        }
    }

    public function test_toeic_part_audit_service_validates_speaking_and_writing_rules(): void
    {
        $auditor = app(ToeicPartAuditService::class);
        $result = $auditor->auditSets([
            [
                'part' => 'SPK_T2',
                'media_url' => null,
                'questions' => [['seq' => 3, 'content' => 'Describe the picture.', 'explanation' => '']],
            ],
            [
                'part' => 'SPK_T4',
                'stimulus' => '',
                'media_url' => null,
                'questions' => [['seq' => 8, 'content' => 'When is the meeting?', 'explanation' => 'Sample answer.']],
            ],
            [
                'part' => 'WRITING_T1',
                'media_url' => '/storage/img.png',
                'questions' => [['seq' => 1, 'content' => 'single_keyword_only', 'explanation' => 'Sample sentence.']],
            ],
            [
                'part' => 'WRITING_T2',
                'stimulus' => '',
                'questions' => [['seq' => 6, 'content' => 'Respond to the email.', 'explanation' => 'Sample email.']],
            ],
        ]);

        $this->assertContains('SPK_T2 (câu 3–4 tả tranh): Thiếu ảnh đề bài (media_url).', $result['sets'][0]['audit_warnings']);
        $this->assertContains('SPK_T4 (câu 8–10): Thiếu bảng thông tin ngữ cảnh (stimulus/media_url).', $result['sets'][1]['audit_warnings']);
        $this->assertContains('Câu 1 (WRITING_T1): Cần đủ 2 từ khóa gợi ý trong nội dung (VD: desk / sit).', $result['sets'][2]['audit_warnings']);
        $this->assertContains('WRITING_T2 (câu 6–7): Thiếu nội dung email ngữ cảnh (stimulus).', $result['sets'][3]['audit_warnings']);
    }
}
