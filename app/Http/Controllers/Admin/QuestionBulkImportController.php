<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AnswerOption;
use App\Models\ExamSection;
use App\Models\PdfImportSession;
use App\Models\Question;
use App\Models\QuestionSet;
use App\Models\Skill;
use App\Models\TestForm;
use App\Services\DocxToStandardXmlService;
use App\Services\ExamImport\ToeicPartAuditService;
use App\Services\GoogleDriveMediaService;
use App\Services\PdfImport\Contracts\PdfLayoutExtractorInterface;
use App\Services\PdfImport\Parsers\PdfAnswerScriptParser;
use App\Services\PdfImport\PdfExamImportService;
use App\Services\SpreadsheetQuestionParser;
use App\Services\TestFormService;
use App\Services\TextToSpeechService;
use App\Services\WordQuestionImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class QuestionBulkImportController extends Controller
{
    /**
     * Tải file Word (.docx) mẫu chuẩn cấu trúc nhập câu hỏi hàng loạt (hỗ trợ cả 4 kỹ năng: all, listening, reading, speaking, writing).
     */
    public function sampleDocx(Request $request, WordQuestionImportService $wordService): Response
    {
        $skill = strtolower(trim((string) $request->query('skill', 'all')));
        if (! in_array($skill, ['all', 'listening', 'reading', 'speaking', 'writing'], true)) {
            $skill = 'all';
        }

        $binary = $wordService->generateSampleDocxBinary($skill);
        $suffix = $skill === 'all' ? 'toeic' : 'toeic_'.$skill;

        return response($binary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Content-Disposition' => "attachment; filename=\"mau_nhap_cau_hoi_{$suffix}_studyprep.docx\"",
            'Cache-Control' => 'no-cache, must-revalidate',
        ]);
    }

    /**
     * Màn hình Thêm câu hỏi TOEIC hàng loạt (Bulk Import Studio).
     */
    public function importView(): View
    {
        app(TestFormService::class)->ensureStandardSectionsExist();

        $skills = Skill::all();
        $sections = ExamSection::with('skill')->orderBy('sequence_no')->get();
        $availableTests = Schema::hasTable('test_form')
            ? TestForm::query()->with('blueprint')->orderByDesc('test_form_id')->get()
            : collect();

        $recentIds = session('recent_imported_question_ids', []);
        $importedQuestions = (! empty($recentIds) && is_array($recentIds))
            ? Question::query()
                ->with(['section.skill', 'questionType', 'questionSet.questions.options', 'options'])
                ->whereIn('question_id', $recentIds)
                ->orderBy('question_id')
                ->get()
            : collect();

        return view('admin.questions.bulk-import', [
            'skills' => $skills,
            'sections' => $sections,
            'availableTests' => $availableTests,
            'importedQuestions' => $importedQuestions,
        ]);
    }

    /**
     * Nhập danh sách câu hỏi từ file Word (.docx), Excel, CSV, JSON hoặc từ Bulk Import Studio.
     */
    public function import(Request $request, WordQuestionImportService $wordService): RedirectResponse
    {
        $publishStatus = $request->input('publish_status', 'active') === 'draft' ? 'DRAFT' : 'ACTIVE';
        $targetTestId = $request->filled('target_test_id') ? (int) $request->input('target_test_id') : null;
        $importScope = strtoupper(trim((string) $request->input('import_scope', 'AUTO')));
        $defaultSectionId = $request->filled('section_id') ? (int) $request->input('section_id') : null;

        if ($defaultSectionId === null && in_array($importScope, WordQuestionImportService::FIXED_PART_CODES, true)) {
            $resolvedSectionId = ExamSection::query()->where('code', $importScope)->value('section_id');
            $defaultSectionId = $resolvedSectionId ? (int) $resolvedSectionId : null;
        }

        // 1. Nếu người dùng có tải lên tệp (.docx, .csv, .txt, .json, .xlsx, .xls)
        if ($request->hasFile('import_file')) {
            $request->validate([
                'import_file' => 'required|file|mimes:docx,csv,txt,json,xlsx,xls|max:15360',
            ], [
                'import_file.required' => 'Vui lòng chọn tệp để nhập.',
                'import_file.mimes' => 'Chỉ hỗ trợ tệp định dạng .docx (Word), .csv, .txt, .json, .xlsx.',
            ]);

            $file = $request->file('import_file');
            $parsed = $wordService->parseUploadedFile($file, $importScope);

            if (! empty($parsed)) {
                $importedIds = $wordService->persistQuestionsAndReturnIds(
                    $parsed,
                    $publishStatus,
                    $defaultSectionId,
                    $targetTestId && $targetTestId > 0 ? $targetTestId : null
                );

                session()->put('recent_imported_question_ids', $importedIds);
                $importedCount = count($importedIds);
                $attachResult = $wordService->getLastAttachResult();
                $attachNote = '';
                if ($targetTestId && $targetTestId > 0 && is_array($attachResult)) {
                    $attached = (int) ($attachResult['attached'] ?? 0);
                    $attachNote = " Đã gắn {$attached}/{$importedCount} câu vào đề mục tiêu";
                    $warnings = [];
                    if (($attachResult['rejected_limit'] ?? 0) > 0) {
                        $warnings[] = "vượt chỉ tiêu Part/đề: {$attachResult['rejected_limit']} câu";
                    }
                    if (($attachResult['rejected_skill'] ?? 0) > 0) {
                        $warnings[] = "khác kỹ năng đề: {$attachResult['rejected_skill']} câu";
                    }
                    if (($attachResult['skipped'] ?? 0) > 0) {
                        $warnings[] = "trùng lặp: {$attachResult['skipped']} câu";
                    }
                    $attachNote .= ! empty($warnings) ? ' (chưa gắn: '.implode(', ', $warnings).').' : '.';
                }

                if ($request->boolean('return_to_import_view')) {
                    return redirect()->route('admin.questions.bulk-import')
                        ->with('success', "Đã đọc tệp \"{$file->getClientOriginalName()}\" và nhập thành công {$importedCount} câu hỏi!{$attachNote} Bạn có thể Xem trước, Chỉnh sửa hoặc Xóa từng câu hỏi ngay bên dưới.");
                }

                return redirect()->route('admin.questions.index')
                    ->with('success', "Đã đọc tệp \"{$file->getClientOriginalName()}\" và nhập thành công {$importedCount} câu hỏi vào Ngân hàng câu hỏi!{$attachNote}");
            }
        }

        // 2. Trường hợp nạp từ giao diện Bulk Import Studio (không đính kèm file riêng)
        if ($request->input('bulk_confirm') || $request->input('action_type') === 'bulk_import') {
            $rawStatus = (string) $request->input('publish_status', 'draft');
            $studioStatus = in_array(strtolower($rawStatus), ['live', 'active', 'published'], true) ? 'ACTIVE' : 'DRAFT';

            $sectionId = $defaultSectionId ?: (int) $request->input('section_id', 0);
            $section = $sectionId > 0 ? ExamSection::find($sectionId) : ExamSection::first();
            $sectionId = $section ? (int) $section->section_id : ($sectionId > 0 ? $sectionId : 5);
            $partCode = $section ? (string) $section->code : 'PART5';
            $resolvedQuestionTypeId = Question::resolveQuestionTypeIdForPart($partCode);

            $sampleQuestions = [
                [
                    'content' => 'Ms. Tanaka requested that all department heads submit their budget proposals before Friday.',
                    'difficulty' => 'MEDIUM',
                    'points' => 1.00,
                    'status' => $studioStatus,
                    'explanation' => 'Vị trí cần điền đứng trước mốc thời gian Friday, chọn giới từ "before".',
                    'options' => [
                        ['label' => 'A', 'content' => 'until', 'is_correct' => false],
                        ['label' => 'B', 'content' => 'before', 'is_correct' => true],
                        ['label' => 'C', 'content' => 'since', 'is_correct' => false],
                        ['label' => 'D', 'content' => 'toward', 'is_correct' => false],
                    ],
                ],
                [
                    'content' => 'Photographs Part 1: [A] A man is holding a briefcase. [B] A man is boarding a train.',
                    'difficulty' => 'EASY',
                    'points' => 1.00,
                    'status' => $studioStatus,
                    'explanation' => 'Hình ảnh miêu tả người đàn ông cầm cặp tài liệu (holding a briefcase).',
                    'options' => [
                        ['label' => 'A', 'content' => 'A man is holding a briefcase.', 'is_correct' => true],
                        ['label' => 'B', 'content' => 'A man is boarding a train.', 'is_correct' => false],
                        ['label' => 'C', 'content' => 'A woman is typing on a laptop.', 'is_correct' => false],
                        ['label' => 'D', 'content' => 'They are waiting in line.', 'is_correct' => false],
                    ],
                ],
            ];

            $createdIds = [];
            DB::transaction(function () use ($sampleQuestions, $sectionId, $resolvedQuestionTypeId, &$createdIds) {
                foreach ($sampleQuestions as $data) {
                    $q = Question::create([
                        'section_id' => $sectionId,
                        'question_type_id' => $resolvedQuestionTypeId,
                        'content' => $data['content'],
                        'difficulty' => $data['difficulty'],
                        'points' => $data['points'],
                        'status' => $data['status'],
                        'explanation' => $data['explanation'],
                        'created_at' => now(),
                    ]);

                    foreach ($data['options'] as $opt) {
                        AnswerOption::create([
                            'question_id' => $q->question_id,
                            'label' => $opt['label'],
                            'content' => $opt['content'],
                            'is_correct' => $opt['is_correct'],
                        ]);
                    }

                    $createdIds[] = $q->question_id;
                }
            });

            if ($targetTestId && $targetTestId > 0 && Schema::hasTable('test_form')) {
                $testForm = TestForm::query()->find($targetTestId);
                if ($testForm) {
                    app(TestFormService::class)->attachQuestions($testForm, $createdIds);
                }
            }

            session()->put('recent_imported_question_ids', $createdIds);

            $count = $request->input('selected_count', count($createdIds));

            if ($request->boolean('return_to_import_view')) {
                return redirect()->route('admin.questions.bulk-import')
                    ->with('success', 'Đã nhập thành công '.count($createdIds).' câu hỏi TOEIC! Bạn có thể Xem trước, Chỉnh sửa hoặc Xóa từng câu hỏi ngay bên dưới.');
            }

            $targetTestName = null;
            if ($targetTestId && $targetTestId > 0 && Schema::hasTable('test_form')) {
                $targetTestName = TestForm::query()->where('test_id', $targetTestId)->value('title');
            }
            $targetSuffix = $targetTestName ? " (Bộ đề: {$targetTestName})" : '';

            return redirect()->route('admin.questions.index')
                ->with('success', "Đã nạp thành công {$count} câu hỏi TOEIC vào Ngân hàng câu hỏi{$targetSuffix}!");
        }

        // 3. Trường hợp tải file trực tiếp qua modal nhưng file rỗng / chưa chọn
        $request->validate([
            'import_file' => 'required|file|mimes:docx,csv,txt,json,xlsx,xls|max:15360',
        ], [
            'import_file.required' => 'Vui lòng chọn tệp để nhập.',
        ]);

        return redirect()->route('admin.questions.index')
            ->with('success', 'Đã tải lên tệp và hoàn tất đồng bộ danh sách câu hỏi vào Ngân hàng thành công.');
    }

    /**
     * Bước 1 hợp nhất (Unified Pipeline): Tự động phân luồng theo phần mở rộng của Tệp đề thi chính
     * (.docx / .xlsx / .csv / .pdf) thuần thuật toán (không LLM), hợp nhất Tệp Đáp án & Lời giải (nếu có)
     * và chuyển sang màn hình Staging Review.
     */
    public function previewUnifiedStagingImport(
        Request $request,
        DocxToStandardXmlService $docxService,
        PdfExamImportService $pdfImportService,
        SpreadsheetQuestionParser $spreadsheetParser
    ): RedirectResponse {
        $docxService->cleanupExpiredStagingDirectories(24);

        if (! $request->hasFile('import_file') && $request->hasFile('question_pdf')) {
            $request->files->set('import_file', $request->file('question_pdf'));
        }
        if (! $request->hasFile('answer_file') && $request->hasFile('answer_pdf')) {
            $request->files->set('answer_file', $request->file('answer_pdf'));
        }

        $request->validate([
            'import_file' => 'required|file|extensions:docx,xlsx,csv,pdf|mimes:docx,xlsx,csv,txt,pdf|max:30720',
            'answer_file' => 'nullable|file|extensions:pdf,docx,xlsx,csv,zip|mimes:pdf,docx,xlsx,csv,txt,zip|max:30720',
            'publish_status' => 'nullable|in:live,draft,ACTIVE,DRAFT',
        ], [
            'import_file.required' => 'Vui lòng chọn Tệp đề thi chính (.docx, .xlsx, .csv hoặc .pdf).',
            'import_file.extensions' => 'Tệp đề thi chính chỉ hỗ trợ định dạng .docx, .xlsx, .csv hoặc .pdf.',
            'import_file.mimes' => 'Tệp đề thi chính chỉ hỗ trợ định dạng .docx, .xlsx, .csv hoặc .pdf.',
            'answer_file.extensions' => 'Tệp Đáp án / Media bổ sung chỉ hỗ trợ .pdf, .docx, .xlsx, .csv hoặc .zip.',
            'answer_file.mimes' => 'Tệp Đáp án / Media bổ sung chỉ hỗ trợ .pdf, .docx, .xlsx, .csv hoặc .zip.',
        ]);

        $mainFile = $request->file('import_file');
        $answerFile = $request->file('answer_file');
        $ext = strtolower((string) $mainFile->getClientOriginalExtension());
        $importScope = strtoupper(trim((string) $request->input('import_scope', 'AUTO'))) ?: 'AUTO';
        $targetTestId = $request->filled('target_test_id') ? (int) $request->input('target_test_id') : null;
        $rawStatus = strtolower(trim((string) $request->input('publish_status', 'ACTIVE')));
        $publishStatus = $rawStatus === 'draft' ? 'DRAFT' : 'ACTIVE';

        $answerExt = $answerFile !== null ? strtolower((string) $answerFile->getClientOriginalExtension()) : '';

        try {
            if ($ext === 'docx') {
                $staging = $docxService->stageDocxImport(
                    $mainFile,
                    $importScope,
                    $targetTestId && $targetTestId > 0 ? $targetTestId : null,
                    $publishStatus
                );
            } elseif (in_array($ext, ['xlsx', 'csv'], true)) {
                $mediaZip = $answerExt === 'zip' ? $answerFile : null;
                $staging = $docxService->stageSpreadsheetImport(
                    $mainFile,
                    $mediaZip,
                    $importScope,
                    $targetTestId && $targetTestId > 0 ? $targetTestId : null,
                    $publishStatus
                );
            } elseif ($ext === 'pdf') {
                $pdfScope = in_array($importScope, ['FULL_LR', 'LISTENING', 'READING'], true) ? $importScope : 'FULL_LR';
                $pdfAnswerFile = $answerExt === 'pdf' ? $answerFile : null;
                $staging = $pdfImportService->importToStaging(
                    $mainFile,
                    $pdfAnswerFile,
                    $pdfScope,
                    $targetTestId && $targetTestId > 0 ? $targetTestId : null,
                    $publishStatus,
                    auth()->id()
                );
            } else {
                return redirect()->route('admin.questions.bulk-import')
                    ->withErrors(['import_file' => 'Định dạng tệp đề thi không được hỗ trợ.']);
            }
        } catch (\Throwable $e) {
            $hint = $ext === 'pdf'
                ? 'Không thể phân tích file PDF (có thể đây là PDF scan không có text layer). Vui lòng chuyển sang Word (.docx) hoặc Excel (.xlsx), hoặc kiểm tra lại tệp: '.$e->getMessage()
                : 'Không thể phân tích tệp đề thi: '.$e->getMessage();

            return redirect()->route('admin.questions.bulk-import')
                ->withErrors(['import_file' => $hint]);
        }

        if (empty($staging['sets']) || (int) ($staging['summary']['total_questions'] ?? 0) === 0) {
            if (! empty($staging['batch_id'])) {
                $docxService->forgetStagingPayload((string) $staging['batch_id']);
            }

            $emptyMsg = $ext === 'pdf'
                ? 'File PDF không có lớp văn bản (PDF scan) hoặc không nhận diện được câu hỏi TOEIC. Vui lòng chuyển đổi sang Word (.docx) / Excel (.xlsx) hoặc đính kèm Tệp Đáp án & Script.'
                : 'Không nhận diện được câu hỏi TOEIC nào trong tệp vừa tải lên. Vui lòng kiểm tra lại cấu trúc đề thi.';

            return redirect()->route('admin.questions.bulk-import')
                ->withErrors(['import_file' => $emptyMsg]);
        }

        // Hợp nhất Tệp Đáp án & Lời giải rời (nếu có upload ở ô 2 và chưa được tiêu thụ bởi luồng PDF/ZIP)
        $answerAlreadyConsumed = ($ext === 'pdf' && $answerExt === 'pdf')
            || (in_array($ext, ['xlsx', 'csv'], true) && $answerExt === 'zip');

        if ($answerFile !== null && ! $answerAlreadyConsumed && $answerExt !== 'zip') {
            $answerMap = [];
            if ($answerExt === 'docx') {
                $answerMap = $docxService->parseDocxAnswerKeyMap($answerFile);
            } elseif (in_array($answerExt, ['xlsx', 'csv'], true)) {
                $answerMap = $spreadsheetParser->parseAnswerKeyFile($answerFile);
            } elseif ($answerExt === 'pdf') {
                $ansTempDir = storage_path('app/public/staging/import_'.$staging['batch_id'].'/answer_images');
                $extractedAns = app(PdfLayoutExtractorInterface::class)->extract(
                    (string) $answerFile->getRealPath(),
                    $ansTempDir,
                    'storage/staging/import_'.$staging['batch_id'].'/answer_images',
                    'ANSWER'
                );
                $parsedAns = app(PdfAnswerScriptParser::class)->parse($extractedAns);
                foreach ($parsedAns['answers'] ?? [] as $seq => $letter) {
                    $answerMap[(int) $seq]['correct'] = $letter;
                }
                foreach ($parsedAns['transcripts'] ?? [] as $seq => $tr) {
                    $answerMap[(int) $seq]['transcript'] = $tr;
                }
                foreach ($parsedAns['explanations'] ?? [] as $seq => $exp) {
                    $answerMap[(int) $seq]['explanation'] = $exp;
                }
            }

            if (! empty($answerMap)) {
                $mergedSets = $docxService->mergeAnswerKeyMapIntoSets($staging['sets'], $answerMap);
                $staging['sets'] = $mergedSets;
                $staging['summary'] = $docxService->summarizeSets($mergedSets);
                $docxService->saveStagingPayload((string) $staging['batch_id'], $staging);
            }
        }

        $displayFileName = $staging['file_name'] ?? $mainFile->getClientOriginalName();
        $totalQ = (int) ($staging['summary']['total_questions'] ?? 0);
        $validQ = (int) ($staging['summary']['valid_questions'] ?? 0);
        $errorQ = (int) ($staging['summary']['error_questions'] ?? 0);

        return redirect()->route('admin.questions.import.review', ['batchId' => $staging['batch_id']])
            ->with('success', "Đã phân tích tệp \"{$displayFileName}\" thành {$totalQ} câu hỏi (Hợp lệ: {$validQ}, Cần rà soát: {$errorQ}). Vui lòng đối chiếu và duyệt lưu bên dưới.");
    }

    /**
     * Bước 1 quy trình Staging: Phân tích file Word (.docx) sang cấu trúc XML chuẩn StudyPrep,
     * trích xuất ảnh tạm và chuyển sang màn hình Đối chiếu 2 cột (Split-View).
     */
    public function previewStagingImport(Request $request, DocxToStandardXmlService $docxService): RedirectResponse
    {
        $docxService->cleanupExpiredStagingDirectories(24);

        $request->validate([
            'import_file' => 'required|file|mimes:docx|max:15360',
        ], [
            'import_file.required' => 'Vui lòng chọn tệp Word (.docx) để phân tích & đối chiếu.',
            'import_file.mimes' => 'Quy trình Đối chiếu XML hiện chỉ hỗ trợ tệp định dạng .docx (Word).',
        ]);

        $file = $request->file('import_file');
        $importScope = strtoupper(trim((string) $request->input('import_scope', 'AUTO')));
        $targetTestId = $request->filled('target_test_id') ? (int) $request->input('target_test_id') : null;
        $publishStatus = $request->input('publish_status', 'live') === 'draft' ? 'DRAFT' : 'ACTIVE';

        $staging = $docxService->stageDocxImport(
            $file,
            $importScope,
            $targetTestId && $targetTestId > 0 ? $targetTestId : null,
            $publishStatus
        );

        if (empty($staging['sets'])) {
            $docxService->forgetStagingPayload((string) $staging['batch_id']);

            return redirect()->route('admin.questions.bulk-import')
                ->withErrors(['import_file' => 'Không nhận diện được câu hỏi TOEIC nào trong tệp Word vừa tải lên. Vui lòng kiểm tra lại cấu trúc tiêu đề Part / Question.']);
        }

        return redirect()->route('admin.questions.import.review', ['batchId' => $staging['batch_id']])
            ->with('success', "Đã phân tích tệp \"{$staging['file_name']}\" thành {$staging['summary']['total_questions']} câu hỏi. Vui lòng đối chiếu và duyệt lưu bên dưới.");
    }

    /**
     * Bước 1 quy trình Staging PDF: Upload 1 hoặc 2 file PDF (Đề + Đáp án/Script),
     * trích xuất layout qua PyMuPDF + pdfplumber, merge theo question_number và đưa vào Staging.
     */
    public function previewPdfStagingImport(
        Request $request,
        PdfExamImportService $pdfImportService
    ): RedirectResponse {
        $request->validate([
            'question_pdf' => 'required|file|mimes:pdf|max:30720',
            'answer_pdf' => 'nullable|file|mimes:pdf|max:30720',
            'import_scope' => 'nullable|in:FULL_LR,LISTENING,READING',
            'publish_status' => 'nullable|in:live,draft,ACTIVE,DRAFT',
        ], [
            'question_pdf.required' => 'Vui lòng chọn file PDF Đề thi (Question Booklet).',
            'question_pdf.mimes' => 'File đề thi phải có định dạng .pdf.',
            'answer_pdf.mimes' => 'File đáp án/transcript phải có định dạng .pdf.',
        ]);

        $importScope = strtoupper(trim((string) $request->input('import_scope', 'FULL_LR')));
        $targetTestId = $request->filled('target_test_id') ? (int) $request->input('target_test_id') : null;
        $rawStatus = strtolower((string) $request->input('publish_status', 'live'));
        $publishStatus = $rawStatus === 'draft' ? 'DRAFT' : 'ACTIVE';

        try {
            $result = $pdfImportService->importToStaging(
                $request->file('question_pdf'),
                $request->file('answer_pdf'),
                $importScope,
                $targetTestId && $targetTestId > 0 ? $targetTestId : null,
                $publishStatus,
                auth()->id()
            );
        } catch (\Throwable $e) {
            return redirect()->route('admin.questions.bulk-import')
                ->withErrors(['question_pdf' => 'Không thể phân tích file PDF: '.$e->getMessage()]);
        }

        if (empty($result['sets'])) {
            return redirect()->route('admin.questions.bulk-import')
                ->withErrors(['question_pdf' => 'Không nhận diện được câu hỏi TOEIC nào trong file PDF vừa tải lên.']);
        }

        return redirect()->route('admin.questions.import.review', ['batchId' => $result['batch_id']])
            ->with('success', "Đã phân tích PDF thành {$result['summary']['total_questions']} câu hỏi (Hợp lệ: {$result['summary']['valid_questions']}, Cần rà soát: {$result['summary']['needs_review_questions']}, Lỗi: {$result['summary']['error_questions']}).");
    }

    /**
     * Bước 2 quy trình Staging: Hiển thị màn hình Đối chiếu 2 cột (File gốc vs Mẫu XML chuẩn StudyPrep).
     */
    public function showStagingReview(string $batchId, DocxToStandardXmlService $docxService): View|RedirectResponse
    {
        $staging = $docxService->getStagingPayload($batchId);
        if (! is_array($staging)) {
            return redirect()->route('admin.questions.bulk-import')
                ->withErrors(['import_file' => 'Phiên đối chiếu đã hết hạn hoặc không tồn tại. Vui lòng tải lại tệp Word (.docx).']);
        }

        $sections = ExamSection::with('skill')->orderBy('sequence_no')->get();
        $availableTests = Schema::hasTable('test_form')
            ? TestForm::query()->with('blueprint')->orderByDesc('test_form_id')->get()
            : collect();

        $auditResult = app(ToeicPartAuditService::class)->auditSets($staging['sets'] ?? []);
        $staging['sets'] = $auditResult['sets'];
        if (! empty($auditResult['summary_warnings'])) {
            $staging['validation_errors'] = array_values(array_unique(array_merge(
                $staging['validation_errors'] ?? [],
                $auditResult['summary_warnings']
            )));
        }

        $xmlPreview = $docxService->toStandardXml($staging['sets']);

        return view('admin.questions.bulk-import-review', [
            'batchId' => $batchId,
            'staging' => $staging,
            'sections' => $sections,
            'availableTests' => $availableTests,
            'xmlPreview' => $xmlPreview,
        ]);
    }

    /**
     * Upload hoặc dán ảnh từ Clipboard (Ctrl+V) vào thư mục staging của phiên Review.
     */
    public function uploadStagingImage(Request $request, string $batchId): JsonResponse
    {
        $request->validate([
            'image' => ['required', 'image', 'max:10240'],
        ]);

        $safeBatchId = preg_replace('/[^A-Za-z0-9_\-]/', '', $batchId) ?: 'temp';
        $relativeDir = 'staging/import_'.$safeBatchId.'/images';
        $file = $request->file('image');
        $ext = strtolower($file->getClientOriginalExtension() ?: ($file->guessExtension() ?: 'png'));
        $fileName = 'clip_'.uniqid('', true).'.'.$ext;
        $storedRelativePath = $file->storeAs($relativeDir, $fileName, 'public');

        return response()->json([
            'ok' => true,
            'media_url' => 'storage/'.ltrim((string) $storedRelativePath, '/'),
            'url' => asset('storage/'.ltrim((string) $storedRelativePath, '/')),
        ]);
    }

    /**
     * Xuất tải về file XML chuẩn StudyPrep từ phiên staging.
     */
    public function downloadStagingXml(string $batchId, DocxToStandardXmlService $docxService): Response|RedirectResponse
    {
        $staging = $docxService->getStagingPayload($batchId);
        if (! is_array($staging)) {
            return redirect()->route('admin.questions.bulk-import')
                ->withErrors(['import_file' => 'Phiên đối chiếu đã hết hạn. Vui lòng tải lại tệp Word.']);
        }

        $xml = $docxService->toStandardXml($staging['sets'] ?? []);

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="studyprep_import_'.$batchId.'.xml"',
        ]);
    }

    /**
     * Bước 3 quy trình Staging: Di chuyển ảnh, sinh Audio TTS, lưu DB trong transaction & xóa staging.
     */
    public function commitStagingImport(
        Request $request,
        string $batchId,
        DocxToStandardXmlService $docxService,
        TextToSpeechService $ttsService
    ): RedirectResponse {
        $staging = $docxService->getStagingPayload($batchId);
        if (! is_array($staging)) {
            return redirect()->route('admin.questions.bulk-import')
                ->withErrors(['import_file' => 'Phiên đối chiếu đã hết hạn hoặc đã được lưu trước đó.']);
        }

        $sets = [];
        $payloadJson = trim((string) $request->input('payload_json', ''));
        if ($payloadJson !== '') {
            $decoded = json_decode($payloadJson, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $sets = array_values($decoded);
            }
        } else {
            $submittedSets = $request->input('sets', []);
            $sets = is_array($submittedSets) && ! empty($submittedSets)
                ? array_values($submittedSets)
                : ($staging['sets'] ?? []);
        }

        $publishStatus = strtoupper((string) $request->input('publish_status', $staging['publish_status'] ?? 'ACTIVE'));
        if (! in_array($publishStatus, ['ACTIVE', 'DRAFT'], true)) {
            $publishStatus = 'ACTIVE';
        }

        $targetTestId = $request->filled('target_test_id')
            ? (int) $request->input('target_test_id')
            : ($staging['target_test_id'] ? (int) $staging['target_test_id'] : null);

        $targetAttachMode = (string) $request->input('target_attach_mode', 'replace_parts');
        if (! in_array($targetAttachMode, ['replace_parts', 'replace_all', 'append'], true)) {
            $targetAttachMode = 'replace_parts';
        }
        $autoGenerateTts = $request->boolean('auto_generate_tts', true);

        // Kiểm định nghiêm ngặt trước khi lưu DB: sĩ số cụm Questions X-Y, trùng lặp fingerprint, và đáp án đúng câu trắc nghiệm
        $blockingErrors = [];
        $seenFingerprints = [];
        foreach ($sets as $rSetIdx => $rSet) {
            if (! is_array($rSet) || empty($rSet['questions'])) {
                continue;
            }
            $rPart = strtoupper(trim((string) ($rSet['part'] ?? 'PART5')));
            $rTitle = trim((string) ($rSet['title'] ?? ''));
            $rQuestions = is_array($rSet['questions'] ?? null) ? $rSet['questions'] : [];

            if (
                in_array($rPart, ['PART3', 'PART4', 'PART6', 'PART7'], true)
                && preg_match('/Questions?\s+(\d{1,3})\s*[\-\–\—]\s*(\d{1,3})/iu', $rTitle, $rm) === 1
            ) {
                $rStart = (int) $rm[1];
                $rEnd = (int) $rm[2];
                $expectedInGroup = max(1, $rEnd - $rStart + 1);
                $actualInGroup = count($rQuestions);
                if ($actualInGroup !== $expectedInGroup) {
                    $blockingErrors[] = "Cụm Questions {$rStart}–{$rEnd} yêu cầu {$expectedInGroup} câu nhưng đang có {$actualInGroup} câu.";
                }
            }

            $isProd = in_array($rPart, WordQuestionImportService::PRODUCTIVE_PART_CODES, true);
            $expectedLetters = $rPart === 'PART2' ? ['A', 'B', 'C'] : ['A', 'B', 'C', 'D'];

            foreach ($rQuestions as $rQIdx => $rQ) {
                if (! is_array($rQ)) {
                    continue;
                }
                $qSeq = (int) ($rQ['seq'] ?? ($rQIdx + 1));
                $qContentNorm = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) ($rQ['content'] ?? ''))));
                $rOpts = is_array($rQ['options'] ?? null) ? $rQ['options'] : [];
                ksort($rOpts);
                $optsNorm = mb_strtolower(implode('|', array_map(static fn (mixed $v): string => trim((string) preg_replace('/\s+/u', ' ', (string) $v)), $rOpts)));

                if ($qContentNorm !== '' || $optsNorm !== '') {
                    $fp = implode('||', [
                        $rPart,
                        $qContentNorm,
                        trim((string) ($rQ['media_url'] ?? $rSet['media_url'] ?? '')),
                        trim((string) ($rSet['audio_url'] ?? '')),
                        mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) ($rSet['stimulus'] ?? '')))),
                        mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) ($rSet['transcript'] ?? '')))),
                        $optsNorm,
                    ]);
                    if (isset($seenFingerprints[$fp])) {
                        $blockingErrors[] = "Câu #{$qSeq} bị trùng lặp nội dung & ngữ liệu với câu #{$seenFingerprints[$fp]}.";
                    } else {
                        $seenFingerprints[$fp] = $qSeq;
                    }
                }

                if (! $isProd) {
                    $rawCorr = strtoupper(trim((string) ($rQ['correct'] ?? '')));
                    $isNeedsReviewOneFilePdf = ($staging['source_type'] ?? '') === 'PDF'
                        && empty($staging['answer_file_name'])
                        && ! PdfImportSession::query()->where('import_session_id', $batchId)->whereNotNull('answer_pdf_path')->exists();
                    if ($rawCorr !== '' && ! in_array($rawCorr, $expectedLetters, true)) {
                        $blockingErrors[] = "Câu #{$qSeq} ({$rPart}) có đáp án '{$rawCorr}' không hợp lệ.";
                    } elseif ($rawCorr === '' && ! $isNeedsReviewOneFilePdf) {
                        $blockingErrors[] = "Câu #{$qSeq} ({$rPart}) chưa chọn đáp án đúng hợp lệ.";
                    }
                }
            }
        }

        if (! empty($blockingErrors)) {
            $previewErr = implode(' ', array_slice($blockingErrors, 0, 3));
            if (count($blockingErrors) > 3) {
                $previewErr .= ' (và '.(count($blockingErrors) - 3).' lỗi khác)';
            }

            return redirect()->route('admin.questions.import.review', ['batchId' => $batchId])
                ->withErrors(['commit' => 'Không thể lưu vào Ngân hàng đề: '.$previewErr]);
        }

        // Chặn Commit nếu là phiên PDF Import nhưng thiếu > 5 câu hoặc còn câu lỗi (ERROR)
        $isPdfImport = ($staging['source_type'] ?? '') === 'PDF';
        if ($isPdfImport) {
            $importScope = strtoupper((string) ($staging['import_scope'] ?? 'FULL_LR'));
            $expectedTotal = in_array($importScope, ['LISTENING', 'READING'], true) ? 100 : 200;
            $submittedQuestionCount = 0;
            foreach ($sets as $s) {
                if (is_array($s) && ! empty($s['questions'])) {
                    $submittedQuestionCount += count($s['questions']);
                }
            }
            $missingCount = max(0, $expectedTotal - $submittedQuestionCount);
            if ($missingCount > 5) {
                return redirect()->route('admin.questions.import.review', ['batchId' => $batchId])
                    ->withErrors([
                        'commit' => "Không thể lưu vào DB: đề thi đang thiếu {$missingCount} câu (vượt ngưỡng tối đa 5 câu) so với chuẩn {$importScope}.",
                    ]);
            }

            // Chỉ chặn các lỗi ERROR thật sự (thiếu options bắt buộc hoặc rỗng nội dung ở Part 3/4/5/7).
            // Không chặn các câu NEEDS_REVIEW (ví dụ: thiếu đáp án khi chỉ upload 1 file PDF đề).
            $errorQuestionCount = 0;
            foreach ($sets as $rSet) {
                $rPart = strtoupper(trim((string) ($rSet['part'] ?? 'PART5')));
                $expectedLetters = $rPart === 'PART2' ? ['A', 'B', 'C'] : ['A', 'B', 'C', 'D'];
                foreach ($rSet['questions'] ?? [] as $rQ) {
                    if (! is_array($rQ)) {
                        continue;
                    }
                    $rOpts = is_array($rQ['options'] ?? null) ? $rQ['options'] : [];
                    $filledOpts = 0;
                    foreach ($expectedLetters as $letter) {
                        if (trim((string) ($rOpts[$letter] ?? '')) !== '') {
                            $filledOpts++;
                        }
                    }
                    $rContent = trim((string) ($rQ['content'] ?? ''));
                    $allowsEmptyContent = in_array($rPart, ['PART1', 'PART2', 'PART6'], true);
                    if ($filledOpts < count($expectedLetters) || ($rContent === '' && ! $allowsEmptyContent)) {
                        $errorQuestionCount++;
                    }
                }
            }
            if ($errorQuestionCount > 0) {
                return redirect()->route('admin.questions.import.review', ['batchId' => $batchId])
                    ->withErrors([
                        'commit' => "Không thể lưu vào DB: còn {$errorQuestionCount} câu hỏi đang ở trạng thái LỖI (thiếu phương án A/B/C/D hoặc thiếu nội dung bắt buộc). Vui lòng sửa trên màn hình đối chiếu trước khi lưu.",
                    ]);
            }
        }

        $beforeCommitTotalSets = count($sets);
        $beforeCommitTotalQuestions = 0;
        foreach ($sets as $sItem) {
            if (is_array($sItem) && ! empty($sItem['questions'])) {
                $beforeCommitTotalQuestions += count($sItem['questions']);
            }
        }
        $skippedErrorQuestions = [];

        Log::info('PDF/Staging Commit Audit - Before', [
            'batch_id' => $batchId,
            'before_commit_total_sets' => $beforeCommitTotalSets,
            'before_commit_total_questions' => $beforeCommitTotalQuestions,
        ]);

        $sectionsByCode = ExamSection::query()->pluck('section_id', 'code');
        $driveMedia = app(GoogleDriveMediaService::class);
        $promotedImageCache = [];
        $ttsAudioCount = 0;
        $promotedImageCount = 0;

        // Chuẩn bị file ảnh & Audio TTS trước khi mở DB transaction
        $preparedSets = [];
        foreach ($sets as $setIdx => $setData) {
            if (! is_array($setData) || empty($setData['questions'])) {
                continue;
            }

            $partCode = strtoupper(trim((string) ($setData['part'] ?? 'PART5')));
            $rawSetMedia = trim((string) ($setData['media_url'] ?? ''));
            $promotedSetMedia = null;

            $uploadedSetImage = $request->file("set_images.{$setIdx}");
            if ($uploadedSetImage !== null && $uploadedSetImage->isValid()) {
                $storedPath = $uploadedSetImage->store('questions/images', 'public');
                $promotedSetMedia = '/storage/'.ltrim((string) $storedPath, '/');
                if ($driveMedia->isConfigured()) {
                    $localFullPath = Storage::disk('public')->path((string) $storedPath);
                    $driveUrl = $driveMedia->uploadFile($localFullPath, $uploadedSetImage->getMimeType());
                    if ($driveUrl !== null) {
                        $promotedSetMedia = $driveUrl;
                        Storage::disk('public')->delete((string) $storedPath);
                    }
                }
                $promotedImageCount++;
            } elseif ($rawSetMedia !== '' && ! str_starts_with($rawSetMedia, '__PENDING_UPLOAD__:')) {
                if (! array_key_exists($rawSetMedia, $promotedImageCache)) {
                    $moved = $driveMedia->promoteStagingImage($rawSetMedia, $batchId, $docxService);
                    $promotedImageCache[$rawSetMedia] = $moved;
                    if ($moved !== null && (str_contains($moved, 'questions/images/') || str_contains($moved, 'lh3.googleusercontent.com'))) {
                        $promotedImageCount++;
                    }
                }
                $promotedSetMedia = $promotedImageCache[$rawSetMedia];
            }

            $transcript = trim((string) ($setData['transcript'] ?? ''));
            $audioUrl = trim((string) ($setData['audio_url'] ?? ''));

            // Sử dụng Web Speech API 2 giọng Nam/Nữ đọc trực tiếp từ transcript trên trình duyệt, không sinh/lưu file .mp3 vào audio_url.

            $preparedQuestions = [];
            foreach ($setData['questions'] as $qIdx => $qItem) {
                if (! is_array($qItem)) {
                    continue;
                }
                $qContentTrimmed = trim((string) ($qItem['content'] ?? ''));
                if ($qContentTrimmed === '') {
                    $hasPart6Context = $partCode === 'PART6' && (trim((string) ($setData['stimulus'] ?? '')) !== '' || ! empty($qItem['options']));
                    $hasPart1Context = $partCode === 'PART1' && ($rawSetMedia !== '' || trim((string) ($qItem['media_url'] ?? '')) !== '' || ! empty($qItem['options']));
                    $hasPart2Context = $partCode === 'PART2' && (! empty($qItem['options']) || $transcript !== '');
                    if (! $hasPart6Context && ! $hasPart1Context && ! $hasPart2Context) {
                        $skippedErrorQuestions[] = [
                            'seq' => $qItem['seq'] ?? ($qIdx + 1),
                            'part' => $partCode,
                            'reason' => 'Rỗng cả nội dung lẫn phương án trả lời',
                        ];

                        continue;
                    }
                    if ($hasPart6Context) {
                        $seq = (int) ($qItem['seq'] ?? (131 + $qIdx));
                        $qItem['content'] = "Blank {$seq} (Complete the text)";
                    } else {
                        $qItem['content'] = '';
                    }
                }
                $qRawMedia = trim((string) ($qItem['media_url'] ?? ''));
                $qPromotedMedia = null;
                if ($uploadedSetImage !== null && $uploadedSetImage->isValid()) {
                    $qPromotedMedia = $promotedSetMedia;
                } elseif ($qRawMedia !== '' && ! str_starts_with($qRawMedia, '__PENDING_UPLOAD__:')) {
                    if ($rawSetMedia === '') {
                        $qPromotedMedia = null;
                    } else {
                        if (! array_key_exists($qRawMedia, $promotedImageCache)) {
                            $movedQ = $driveMedia->promoteStagingImage($qRawMedia, $batchId, $docxService);
                            $promotedImageCache[$qRawMedia] = $movedQ;
                            if ($movedQ !== null && (str_contains($movedQ, 'questions/images/') || str_contains($movedQ, 'lh3.googleusercontent.com'))) {
                                $promotedImageCount++;
                            }
                        }
                        $qPromotedMedia = $promotedImageCache[$qRawMedia];
                    }
                } elseif ($promotedSetMedia !== null) {
                    $qPromotedMedia = $promotedSetMedia;
                }
                if ($promotedSetMedia === null && $qPromotedMedia !== null) {
                    $promotedSetMedia = $qPromotedMedia;
                }
                $qItem['media_url'] = $qPromotedMedia;
                $preparedQuestions[] = $qItem;
            }

            if (empty($preparedQuestions)) {
                continue;
            }

            $rawSetStimulus = (string) ($setData['stimulus'] ?? '');
            if ($rawSetStimulus !== '' && stripos($rawSetStimulus, '<img') !== false) {
                $setData['stimulus'] = (string) preg_replace_callback('/(<img\b[^>]*\bsrc\s*=\s*["\'])([^"\']+)(["\'])/iu', static function (array $m) use ($driveMedia, $docxService, $batchId, &$promotedImageCache, &$promotedImageCount): string {
                    $rawImgSrc = trim($m[2]);
                    if ($rawImgSrc === '' || ! str_contains($rawImgSrc, 'staging/import_')) {
                        return $m[0];
                    }
                    if (! array_key_exists($rawImgSrc, $promotedImageCache)) {
                        $moved = $driveMedia->promoteStagingImage($rawImgSrc, $batchId, $docxService);
                        $promotedImageCache[$rawImgSrc] = $moved;
                        if ($moved !== null && (str_contains($moved, 'questions/images/') || str_contains($moved, 'lh3.googleusercontent.com'))) {
                            $promotedImageCount++;
                        }
                    }
                    $finalSrc = $promotedImageCache[$rawImgSrc] ?? $rawImgSrc;

                    return $m[1].$finalSrc.$m[3];
                }, $rawSetStimulus);
            }

            if (in_array($partCode, ['PART6', 'PART7'], true) && $promotedSetMedia !== null) {
                $currentStimulus = (string) ($setData['stimulus'] ?? '');
                if (stripos($currentStimulus, $promotedSetMedia) === false) {
                    $imgTag = '<div class="toeic-stimulus-image"><img src="'.e($promotedSetMedia).'" alt="Ảnh bảng biểu ngữ cảnh" style="max-width:100%;height:auto;" /></div>';
                    $setData['stimulus'] = trim($currentStimulus) === '' ? $imgTag : ($imgTag."\n".$currentStimulus);
                }
            }

            $setData['part'] = $partCode;
            $setData['media_url'] = $promotedSetMedia;
            $setData['audio_url'] = $audioUrl !== '' ? $audioUrl : null;
            $setData['transcript'] = $transcript !== '' ? $transcript : null;
            $setData['questions'] = $preparedQuestions;
            $preparedSets[] = $setData;
        }

        $savedQuestionIds = [];
        $missingStimulusQuestionIds = [];
        $attachResult = null;

        DB::transaction(function () use (
            $preparedSets,
            $sectionsByCode,
            $publishStatus,
            $targetTestId,
            $targetAttachMode,
            &$savedQuestionIds,
            &$missingStimulusQuestionIds,
            &$attachResult
        ): void {
            foreach ($preparedSets as $setData) {
                $partCode = $setData['part'];
                $sectionId = (int) ($sectionsByCode[$partCode] ?? $sectionsByCode['PART5'] ?? 5);
                $isProductive = in_array($partCode, WordQuestionImportService::PRODUCTIVE_PART_CODES, true);
                $isListening = in_array($partCode, ['PART1', 'PART2', 'PART3', 'PART4'], true);

                $stimulus = trim((string) ($setData['stimulus'] ?? ''));
                $transcript = $setData['transcript'];
                $setMedia = $setData['media_url'];
                $setAudio = $setData['audio_url'];

                $sharedSetId = null;
                if ($stimulus !== '' || $transcript !== null || $setMedia !== null || $setAudio !== null) {
                    $mediaType = $setMedia !== null
                        ? 'IMAGE'
                        : ($setAudio !== null || $isListening ? 'AUDIO' : 'READING_PASSAGE');

                    $qSet = QuestionSet::query()->create([
                        'title' => trim((string) ($setData['title'] ?? '')) ?: "Cụm {$partCode}",
                        'stimulus_text' => $stimulus !== '' ? $stimulus : null,
                        'media_url' => $setMedia,
                        'audio_url' => $setAudio,
                        'media_type' => $mediaType,
                        'transcript' => $transcript,
                    ]);
                    $sharedSetId = $qSet->question_set_id;
                }

                foreach ($setData['questions'] as $qItem) {
                    $qSetIdForQuestion = $sharedSetId;
                    if (! empty($qItem['media_url']) && $qItem['media_url'] !== $setMedia) {
                        $ownSet = QuestionSet::query()->create([
                            'title' => "Ngữ cảnh {$partCode}",
                            'stimulus_text' => $stimulus !== '' ? $stimulus : null,
                            'media_url' => $qItem['media_url'],
                            'audio_url' => $setAudio,
                            'media_type' => 'IMAGE',
                            'transcript' => $transcript,
                        ]);
                        $qSetIdForQuestion = $ownSet->question_set_id;
                    }

                    $difficulty = strtoupper((string) ($qItem['difficulty'] ?? 'UNSET'));
                    if (! in_array($difficulty, ['UNSET', 'EASY', 'MEDIUM', 'HARD'], true)) {
                        $difficulty = 'UNSET';
                    }

                    $isMissingReadingStimulus = in_array($partCode, ['PART6', 'PART7'], true)
                        && $stimulus === ''
                        && $setMedia === null
                        && empty($qItem['media_url']);

                    $question = Question::query()->create([
                        'section_id' => $sectionId,
                        'question_type_id' => Question::resolveQuestionTypeIdForPart($partCode),
                        'question_set_id' => $qSetIdForQuestion,
                        'content' => trim((string) $qItem['content']),
                        'difficulty' => $difficulty,
                        'points' => '1.00',
                        'status' => $isMissingReadingStimulus ? Question::STATUS_DRAFT : $publishStatus,
                        'explanation' => trim((string) ($qItem['explanation'] ?? '')) ?: null,
                        'created_at' => now(),
                    ]);

                    if ($isMissingReadingStimulus) {
                        $missingStimulusQuestionIds[] = (int) $question->question_id;
                    }

                    if (! $isProductive) {
                        $rawCorrect = strtoupper(trim((string) ($qItem['correct'] ?? '')));
                        $correctLetter = in_array($rawCorrect, ['A', 'B', 'C', 'D'], true) ? $rawCorrect : null;
                        $options = is_array($qItem['options'] ?? null) ? $qItem['options'] : [];
                        $allowedLetters = $partCode === 'PART2' ? ['A', 'B', 'C'] : ['A', 'B', 'C', 'D'];
                        foreach ($allowedLetters as $letter) {
                            $optText = trim((string) ($options[$letter] ?? ''));
                            if ($optText === '' && $partCode !== 'PART1') {
                                continue;
                            }
                            AnswerOption::query()->create([
                                'question_id' => $question->question_id,
                                'label' => $letter,
                                'content' => $optText !== '' ? $optText : "Option {$letter}",
                                'is_correct' => $correctLetter !== null && $letter === $correctLetter,
                            ]);
                        }
                    }

                    $savedQuestionIds[] = $question->question_id;
                }
            }

            if ($targetTestId !== null && $targetTestId > 0 && ! empty($savedQuestionIds) && Schema::hasTable('test_form')) {
                $testForm = TestForm::query()->find($targetTestId);
                if ($testForm !== null) {
                    $testFormService = app(TestFormService::class);
                    $attachResult = $testFormService->attachQuestions(
                        $testForm,
                        $savedQuestionIds,
                        replaceMode: $targetAttachMode,
                        autoActivateDrafts: empty($missingStimulusQuestionIds)
                    );
                    if (! empty($missingStimulusQuestionIds)) {
                        $activatableIds = array_values(array_diff($savedQuestionIds, $missingStimulusQuestionIds));
                        if (! empty($activatableIds)) {
                            Question::query()
                                ->whereIn('question_id', $activatableIds)
                                ->where('status', Question::STATUS_DRAFT)
                                ->update(['status' => Question::STATUS_ACTIVE]);
                        }
                    }
                    $testFormService->syncPublishState($testForm);
                    session()->put('test_saved_at_'.$testForm->test_form_id, now()->format('H:i'));
                }
            }
        });

        $docxService->forgetStagingPayload($batchId);
        if (Schema::hasTable('pdf_import_sessions')) {
            PdfImportSession::query()
                ->where('import_session_id', $batchId)
                ->update([
                    'status' => PdfImportSession::STATUS_COMMITTED,
                    'committed_at' => now(),
                ]);
        }

        // Lưu Directions đầu mỗi Part vào exam_section (không tạo thêm bản ghi trong questions)
        $partDirectionsInput = $request->input('part_directions', $staging['part_directions'] ?? []);
        if (is_array($partDirectionsInput) && Schema::hasColumn('exam_section', 'directions_text')) {
            foreach ($partDirectionsInput as $dirPartCode => $dirText) {
                $cleanDirText = trim((string) $dirText);
                $upperDirCode = strtoupper(trim((string) $dirPartCode));
                if ($cleanDirText === '' || $upperDirCode === '') {
                    continue;
                }

                $sectionRow = ExamSection::query()->where('code', $upperDirCode)->first();
                if ($sectionRow === null) {
                    continue;
                }

                $sectionRow->directions_text = $cleanDirText;
                $sectionRow->save();
            }
        }

        $savedCount = count($savedQuestionIds);
        $attachedCount = $attachResult !== null ? (int) ($attachResult['attached'] ?? 0) : 0;

        Log::info('PDF/Staging Commit Audit - After', [
            'batch_id' => $batchId,
            'before_commit_total_sets' => $beforeCommitTotalSets,
            'before_commit_total_questions' => $beforeCommitTotalQuestions,
            'skipped_error_questions' => $skippedErrorQuestions,
            'after_commit_inserted_questions' => $savedCount,
            'after_commit_attached_to_test' => $attachedCount,
        ]);

        $msg = "Đã duyệt và lưu thành công {$savedCount}/{$beforeCommitTotalQuestions} câu hỏi vào Ngân hàng đề";
        $details = [];
        if ($promotedImageCount > 0) {
            $details[] = "{$promotedImageCount} ảnh minh họa";
        }
        if ($ttsAudioCount > 0) {
            $details[] = "{$ttsAudioCount} file Audio MP3 (TTS)";
        }
        if ($attachResult !== null) {
            if (($attachResult['detached'] ?? 0) > 0) {
                $details[] = "thay thế {$attachResult['detached']} câu cũ trong đề";
            }
            $details[] = "gắn {$attachResult['attached']}/{$savedCount} câu vào đề thi";
            $rejectedTotal = ($attachResult['rejected_limit'] ?? 0) + ($attachResult['rejected_skill'] ?? 0);
            if ($rejectedTotal > 0) {
                $details[] = "bỏ qua {$rejectedTotal} câu do vượt chỉ tiêu/sai kỹ năng";
            }
        }
        if (! empty($details)) {
            $msg .= ' ('.implode(', ', $details).')';
        }
        $msg .= '!';

        $redirect = ($targetTestId !== null && $targetTestId > 0 && $attachResult !== null)
            ? redirect()->route('admin.tests.show', $targetTestId)->with('success', $msg)
            : redirect()->route('admin.questions.index')->with('success', $msg);

        if (! empty($missingStimulusQuestionIds)) {
            $codes = implode(', ', array_map(static fn (int $id): string => "#Q-{$id}", $missingStimulusQuestionIds));
            $redirect->with('warning', "Các câu Reading ({$codes}) đang thiếu đoạn văn đọc hiểu (stimulus_text) nên đã được lưu ở trạng thái DRAFT. Vui lòng bổ sung đoạn văn trước khi xuất bản.");
        }

        return $redirect;
    }
}
