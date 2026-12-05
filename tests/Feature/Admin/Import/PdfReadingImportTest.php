<?php

namespace Tests\Feature\Admin\Import;

use App\Models\PdfImportSession;
use App\Models\PdfImportStagingQuestion;
use App\Models\Question;
use App\Models\QuestionSet;
use App\Models\User;
use App\Services\DocxToStandardXmlService;
use App\Services\PdfImport\Contracts\PdfLayoutExtractorInterface;
use App\Services\PdfImport\OptionalGeminiPatchService;
use App\Services\PdfImport\Parsers\PdfAnswerScriptParser;
use App\Services\PdfImport\Parsers\PdfReadingQuestionParser;
use App\Services\PdfImport\PdfExamImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsImportFixtures;
use Tests\Concerns\CreatesStudyPrepSchema;
use Tests\TestCase;

class PdfReadingImportTest extends TestCase
{
    use BuildsImportFixtures;
    use CreatesStudyPrepSchema;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createStudyPrepSchema();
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

    public function test_reading_part6_locks_4x4_groups_without_header_and_part7_has_zero_orphan_single_questions(): void
    {
        $this->seedToeicSections();
        $admin = User::factory()->admin()->create();

        $qDoc = [
            'page_count' => 2,
            'has_text_layer' => true,
            'pages' => [
                [
                    'page_no' => 1,
                    'page_number' => 1,
                    'width' => 600.0,
                    'height' => 840.0,
                    'is_two_column' => true,
                    'blocks' => [
                        ['x0' => 40, 'y0' => 40, 'x1' => 280, 'y1' => 90, 'text' => "101. The manager ------- the schedule.\n(A) approve (B) approved (C) approving (D) approval"],
                        ['x0' => 40, 'y0' => 100, 'x1' => 280, 'y1' => 150, 'text' => "102. Please submit the form ------- Friday.\n(A) by (B) on (C) at (D) for"],
                        ['x0' => 40, 'y0' => 180, 'x1' => 280, 'y1' => 360, 'text' => "PART 6\nMemo: Office renovation starts Monday.\n131. -------\n(A) is (B) are (C) was (D) were\n132. -------\n(A) will (B) would (C) can (D) should\n133. -------\n(A) in (B) on (C) at (D) by\n134. -------\n(A) We will relocate temporarily. (B) Thanks. (C) Call later. (D) Closed."],
                        ['x0' => 310, 'y0' => 40, 'x1' => 560, 'y1' => 300, 'text' => "Questions 196-200 refer to the following notice and table.\nNotice: Annual Conference Schedule.\n196. What is the main topic?\n(A) Conference (B) Budget (C) Hiring (D) Travel\n197. When does it start?\n(A) 9 AM (B) 10 AM (C) 11 AM (D) 1 PM"],
                    ],
                    'tables' => [
                        ['table_index' => 0, 'kind' => 'grid', 'x0' => 310, 'y0' => 120, 'x1' => 560, 'y1' => 170, 'rows_matrix' => [['Session', 'Room'], ['Keynote', 'Hall A']], 'rows' => ['Session | Room', 'Keynote | Hall A'], 'text' => "Session | Room\nKeynote | Hall A", 'html' => ''],
                    ],
                    'images' => [],
                    'context_images' => [],
                ],
                [
                    'page_no' => 2,
                    'page_number' => 2,
                    'width' => 600.0,
                    'height' => 840.0,
                    'is_two_column' => false,
                    'blocks' => [
                        ['x0' => 40, 'y0' => 40, 'x1' => 280, 'y1' => 220, 'text' => "198. Where is the keynote held?\n(A) Hall A (B) Hall B (C) Room 2 (D) Lobby\n199. Who should register?\n(A) Staff (B) Guests (C) Vendors (D) Interns\n200. What is required?\n(A) Badge (B) Ticket (C) Receipt (D) Form"],
                    ],
                    'tables' => [],
                    'images' => [],
                    'context_images' => [],
                ],
            ],
        ];

        $aDoc = [
            'page_count' => 1,
            'has_text_layer' => true,
            'pages' => [
                [
                    'page_no' => 1,
                    'page_number' => 1,
                    'width' => 600.0,
                    'height' => 840.0,
                    'is_two_column' => false,
                    'blocks' => [
                        ['x0' => 40, 'y0' => 40, 'x1' => 560, 'y1' => 200, 'text' => "101. B\n102. A\n131. A\n132. A\n133. B\n134. A\n196. A\n197. A\n198. A\n199. A\n200. A"],
                    ],
                    'tables' => [],
                    'images' => [],
                    'context_images' => [],
                ],
            ],
        ];

        $this->bindFakePdfExtractor(static function (string $pdfPath) use ($qDoc, $aDoc): array {
            return str_contains(basename($pdfPath), 'ans') ? $aDoc : $qDoc;
        });

        $response = $this->actingAs($admin)->post(route('admin.questions.import.unified-preview'), [
            'import_file' => UploadedFile::fake()->create('reading_q.pdf', 100, 'application/pdf'),
            'answer_file' => UploadedFile::fake()->create('reading_ans.pdf', 100, 'application/pdf'),
            'import_scope' => 'READING',
            'publish_status' => 'ACTIVE',
        ]);

        $response->assertRedirect();
        $staging = app(DocxToStandardXmlService::class)->getStagingPayload(basename((string) $response->headers->get('Location')));
        $this->assertIsArray($staging);

        $sets = collect($staging['sets'] ?? []);
        $part5Sets = $sets->where('part', 'PART5');
        $this->assertCount(2, $part5Sets);
        foreach ($part5Sets as $set) {
            $this->assertCount(1, $set['questions']);
        }

        $part6Sets = $sets->where('part', 'PART6');
        $this->assertCount(1, $part6Sets);
        $this->assertCount(4, $part6Sets->first()['questions']);
        $this->assertSame('Questions 131-134', $part6Sets->first()['title']);

        $part7Sets = $sets->where('part', 'PART7');
        $this->assertGreaterThanOrEqual(1, $part7Sets->count());
        foreach ($part7Sets as $set) {
            $this->assertGreaterThanOrEqual(2, count($set['questions']), 'Orphan single-question PART7 set found: '.($set['title'] ?? ''));
        }
        $this->assertStringContainsString('<table', (string) ($part7Sets->first()['stimulus'] ?? ''));
    }

    public function test_pdf_reading_splits_six_questions_under_one_passage_header_into_groups_of_at_most_five(): void
    {
        $this->seedToeicSections();
        $admin = User::factory()->admin()->create();
        $questionText = "PART 7\nQuestions 147-152 refer to the following notice.\nNotice: The office will change its hours next month.";
        for ($seq = 147; $seq <= 152; $seq++) {
            $questionText .= "\n{$seq}. What is stated in the notice?\n(A) Choice A{$seq} (B) Choice B{$seq} (C) Choice C{$seq} (D) Choice D{$seq}";
        }
        $questionDoc = [
            'page_count' => 1,
            'has_text_layer' => true,
            'pages' => [[
                'page_no' => 1,
                'width' => 595.0,
                'height' => 842.0,
                'is_two_column' => false,
                'blocks' => [
                    ['x0' => 40, 'y0' => 40, 'x1' => 550, 'y1' => 780, 'text' => $questionText],
                ],
                'tables' => [],
                'images' => [],
                'context_images' => [],
            ]],
        ];

        $this->bindFakePdfExtractor(static fn (string $pdfPath): array => $questionDoc);

        $response = $this->actingAs($admin)->post(route('admin.questions.import.unified-preview'), [
            'import_file' => UploadedFile::fake()->create('reading_groups.pdf', 100, 'application/pdf'),
            'import_scope' => 'READING',
            'publish_status' => 'ACTIVE',
        ]);
        $response->assertRedirect();

        $staging = app(DocxToStandardXmlService::class)->getStagingPayload(basename((string) $response->headers->get('Location')));
        $part7Sets = collect($staging['sets'] ?? [])->where('part', 'PART7')->values();
        $groupSizes = $part7Sets->map(static fn (array $set): int => count($set['questions']))->all();

        $this->assertSame([3, 3], $groupSizes);
        $this->assertLessThanOrEqual(5, max($groupSizes));

        app(DocxToStandardXmlService::class)->forgetStagingPayload(basename((string) $response->headers->get('Location')));
    }

    public function test_answer_script_vietnamese_reading_passage_never_becomes_fallback_stimulus(): void
    {
        $parsed = app(PdfAnswerScriptParser::class)->parse([
            'page_count' => 1,
            'pages' => [[
                'page_no' => 1,
                'blocks' => [[
                    'text' => "Questions 167-171 refer to the following notice.\nTrở lại vào cuối tháng 6 để hoàn thành đăng ký.\nNgười nhận: Doug Abruzzo\n167. (A)\n168. (B)\n169. (C)",
                ]],
                'tables' => [],
            ]],
        ]);

        foreach ([167, 168, 169] as $seq) {
            $stimulus = (string) ($parsed['fallback_questions'][$seq]['stimulus_text'] ?? '');
            $this->assertSame('', $stimulus);
            $this->assertStringNotContainsString('Trở lại', $stimulus);
            $this->assertStringNotContainsString('Người nhận', $stimulus);
        }
    }

    public function test_pdf_answer_script_keeps_multiline_explanation_paragraphs_until_the_next_sequence(): void
    {
        $parsed = app(PdfAnswerScriptParser::class)->parse([
            'page_count' => 1,
            'pages' => [[
                'page_no' => 1,
                'blocks' => [[
                    'text' => "155. (A)\nGiải thích: Chọn A vì thông báo xác nhận ngày khai trương.\n\nDịch nghĩa: Cửa hàng sẽ khai trương vào thứ Hai.\nTừ vựng: grand opening nghĩa là lễ khai trương.\nDẫn chứng: The grand opening will take place on Monday.\n156. (B)\nGiải thích: This belongs to the next question.",
                ]],
                'tables' => [],
            ]],
        ]);
        $explanation = (string) ($parsed['explanations'][155] ?? '');

        $this->assertSame('A', $parsed['answers'][155]);
        $this->assertStringContainsString('Chọn A vì thông báo xác nhận ngày khai trương.', $explanation);
        $this->assertStringContainsString('Cửa hàng sẽ khai trương vào thứ Hai.', $explanation);
        $this->assertStringContainsString('grand opening nghĩa là lễ khai trương.', $explanation);
        $this->assertStringContainsString('The grand opening will take place on Monday.', $explanation);
        $this->assertStringNotContainsString('This belongs to the next question.', $explanation);
    }
}
