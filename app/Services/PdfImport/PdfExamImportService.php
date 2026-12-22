<?php

namespace App\Services\PdfImport;

use App\Models\PdfImportSession;
use App\Models\PdfImportStagingQuestion;
use App\Services\DocxToStandardXmlService;
use App\Services\PdfImport\Contracts\PdfLayoutExtractorInterface;
use App\Services\PdfImport\Extractors\PythonPdfLayoutExtractor;
use App\Services\PdfImport\Parsers\PdfAnswerScriptParser;
use App\Services\PdfImport\Parsers\PdfListeningQuestionParser;
use App\Services\PdfImport\Parsers\PdfReadingQuestionParser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

/**
 * Pipeline điều phối toàn bộ quy trình Bulk Import đề thi TOEIC L&R từ PDF:
 * 1. Lưu file PDF theo import_session_id
 * 2. Extract & Parse PDF Đề (Listening / Reading Strategy)
 * 3. Extract & Parse PDF Đáp án/Script (nếu có)
 * 4. Merge theo question_number (ToeicExamMapper)
 * 5. Validate cấu trúc chuẩn TOEIC
 * 6. Lưu vào bảng Staging (pdf_import_sessions + pdf_import_staging_questions) & staging.json
 * 7. Trả về kết quả cho Staging Review UI
 */
class PdfExamImportService
{
    public function __construct(
        private readonly PdfLayoutExtractorInterface $extractor,
        private readonly PdfListeningQuestionParser $listeningParser,
        private readonly PdfReadingQuestionParser $readingParser,
        private readonly PdfAnswerScriptParser $answerScriptParser,
        private readonly ToeicExamMapper $mapper,
        private readonly DocxToStandardXmlService $stagingBridge,
    ) {}

    /**
     * @return array{
     *   import_session_id: string,
     *   batch_id: string,
     *   summary: array<string, mixed>,
     *   validation_errors: list<string>,
     *   sets: list<array<string, mixed>>
     * }
     */
    public function importToStaging(
        UploadedFile $questionPdf,
        ?UploadedFile $answerPdf = null,
        string $importScope = 'FULL_LR',
        ?int $targetTestId = null,
        string $publishStatus = 'ACTIVE',
        ?int $adminUserId = null
    ): array {
        $this->stagingBridge->cleanupExpiredStagingDirectories(24);

        $sessionId = 'pdf_'.now()->format('Ymd_His').'_'.Str::lower(Str::random(6));
        $scope = in_array(strtoupper($importScope), ['FULL_LR', 'LISTENING', 'READING'], true)
            ? strtoupper($importScope)
            : 'FULL_LR';

        $stagingDir = storage_path('app/public/staging/import_'.$sessionId);
        $imageDir = $stagingDir.'/images';
        File::ensureDirectoryExists($imageDir);

        // 1. Lưu file PDF theo import_session_id
        $qPdfName = $questionPdf->getClientOriginalName() ?: 'questions.pdf';
        $qPdfPath = $stagingDir.'/questions.pdf';
        File::copy($questionPdf->getRealPath(), $qPdfPath);

        $aPdfName = null;
        $aPdfPath = null;
        if ($answerPdf !== null) {
            $aPdfName = $answerPdf->getClientOriginalName() ?: 'answers.pdf';
            $aPdfPath = $stagingDir.'/answers.pdf';
            File::copy($answerPdf->getRealPath(), $aPdfPath);
        }

        $session = PdfImportSession::query()->create([
            'import_session_id' => $sessionId,
            'admin_user_id' => $adminUserId,
            'question_file_name' => $qPdfName,
            'question_pdf_path' => $qPdfPath,
            'answer_file_name' => $aPdfName,
            'answer_pdf_path' => $aPdfPath,
            'import_scope' => $scope,
            'target_test_id' => $targetTestId,
            'publish_status' => $publishStatus,
            'status' => PdfImportSession::STATUS_PARSING,
        ]);

        try {
            // 2. Extract & Parse PDF Đề qua các Strategy (Source-of-Truth Routing: Kịch bản A vs B)
            $relativeImgPrefix = 'storage/staging/import_'.$sessionId.'/images';
            $extractedQuestionDoc = $this->extractor->extract($qPdfPath, $imageDir, $relativeImgPrefix, $scope);

            // 3. Extract & Parse PDF Đáp án/Script (luôn dùng scope ANSWER để không cắt nhầm bảng đáp án thành ảnh)
            $answerData = ['answers' => [], 'transcripts' => [], 'explanations' => [], 'fallback_questions' => []];
            $extractedAnswerDoc = null;
            $smartGuardSwapped = false;
            if ($aPdfPath !== null) {
                $answerImgDir = $stagingDir.'/answer_images';
                $extractedAnswerDoc = $this->extractor->extract($aPdfPath, $answerImgDir, $relativeImgPrefix, 'ANSWER');

                // Smart Guard: nếu Admin chọn nhầm File Đáp án tiếng Việt vào ô 1 và File Đề tiếng Anh vào ô 2 -> tự động hoán đổi đúng chiều
                if ($this->looksLikeAnswerKeyDoc($extractedQuestionDoc) && ! $this->looksLikeAnswerKeyDoc($extractedAnswerDoc) && $this->hasSubstantialTextLayer($extractedAnswerDoc)) {
                    [$extractedQuestionDoc, $extractedAnswerDoc] = [$extractedAnswerDoc, $extractedQuestionDoc];
                    $smartGuardSwapped = true;
                    Log::warning('Smart Guard: Phát hiện Admin tải nhầm File Đáp án vào ô Đề thi -> tự động hoán đổi đúng chiều.', [
                        'import_session_id' => $sessionId,
                    ]);
                }

                $answerData = $this->answerScriptParser->parse($extractedAnswerDoc);
            }

            $hasTextLayer = $this->hasSubstantialTextLayer($extractedQuestionDoc);
            $parsedQuestions = [];
            if ($hasTextLayer) {
                // Kịch bản A: PDF Đề có text layer đầy đủ -> File 1 là nguồn chính cho content/options/stimulus/media
                foreach ([$this->listeningParser, $this->readingParser] as $strategy) {
                    if ($strategy->supportsScope($scope)) {
                        $parsedQuestions = array_merge($parsedQuestions, $strategy->parse($extractedQuestionDoc));
                    }
                }
            }

            // Kịch bản B (Scan PDF không có text layer hoặc không đọc được câu hỏi): fallback 0-token sang bảng Script/Key từ File 2
            $usedFallbackOnly = false;
            if ((! $hasTextLayer || empty($parsedQuestions)) && ! empty($answerData['fallback_questions'])) {
                $usedFallbackOnly = true;
                $parsedQuestions = $this->ensurePart1Slots($answerData['fallback_questions'], $answerData, $scope, $extractedQuestionDoc);
                $parsedQuestions = $this->attachScanImagesToFallbackQuestions(
                    $parsedQuestions,
                    $extractedQuestionDoc
                );
            } else {
                $parsedQuestions = $this->ensurePart1Slots($parsedQuestions, $answerData, $scope, $extractedQuestionDoc);
            }

            // Nếu Admin để mặc định FULL_LR nhưng file PDF chỉ chứa toàn bộ câu Reading (101..200), tự chuyển scope sang READING
            if ($scope === 'FULL_LR' && ! empty($parsedQuestions)) {
                $qNumbers = array_map(static fn (array $q): int => (int) ($q['question_number'] ?? 0), $parsedQuestions);
                $minQ = min($qNumbers);
                $maxQ = max($qNumbers);
                if ($minQ >= 101 && $maxQ <= 200 && count($parsedQuestions) >= 30) {
                    $scope = 'READING';
                    $session->update(['import_scope' => 'READING']);
                }
            }

            if (! empty($answerData['fallback_questions'])) {
                $parsedQuestions = $this->mergeReadingFallbackOptionsFromAnswerScript(
                    $parsedQuestions,
                    $answerData['fallback_questions'],
                    $scope,
                    $hasTextLayer
                );
            }

            $parsedQuestions = $this->mergeFragmentedQuestionsBySeq($parsedQuestions);
            $parsedQuestions = $this->repairMissingOptionsFromTranscript($parsedQuestions, $answerData['transcripts'] ?? []);
            $parsedQuestions = $this->recoverMissingOptionsFromExplanation($parsedQuestions, $answerData['explanations'] ?? []);
            $parsedQuestions = $this->normalizeReadingGroupsAndCrossCheckAnswers($parsedQuestions, $answerData, $usedFallbackOnly);

            // Khóa chặt phạm vi kỹ năng theo lựa chọn của Admin (không đoán bừa sang kỹ năng khác)
            $normalizedScope = strtoupper(trim($scope));
            if ($normalizedScope === 'LISTENING') {
                $parsedQuestions = array_values(array_filter(
                    $parsedQuestions,
                    static fn (array $q): bool => (int) ($q['question_number'] ?? 0) >= 1 && (int) ($q['question_number'] ?? 0) <= 100
                ));
            } elseif ($normalizedScope === 'READING') {
                $parsedQuestions = array_values(array_filter(
                    $parsedQuestions,
                    static fn (array $q): bool => (int) ($q['question_number'] ?? 0) >= 101 && (int) ($q['question_number'] ?? 0) <= 200
                ));
            }

            // 4 & 5. Merge theo question_number & Validate (thuần thuật toán, < 3s)
            $mapped = $this->mapper->mapAndValidate($parsedQuestions, $answerData, $scope, $aPdfPath !== null);

            // Khử lặp đôi & tách bạch transcript tiếng Anh (TTS) với dịch hội thoại tiếng Việt (đầu explanation câu 1 cụm)
            $mapped['sets'] = $this->sanitizeTranscriptAndExplanationSets($mapped['sets']);
            foreach ($mapped['questions'] as $mqIdx => $mqRow) {
                if (! empty($mqRow['transcript'])) {
                    $mapped['questions'][$mqIdx]['transcript'] = $this->deduplicateBlockText((string) $mqRow['transcript']);
                }
                if (! empty($mqRow['explanation'])) {
                    $mapped['questions'][$mqIdx]['explanation'] = $this->deduplicateBlockText((string) $mqRow['explanation']);
                }
            }

            if ($smartGuardSwapped) {
                array_unshift($mapped['validation_errors'], 'Smart Guard: Phát hiện File Đáp án được tải vào ô Đề thi và File Đề ở ô Đáp án -> Hệ thống đã tự động hoán đổi đúng chiều.');
            }

            // 6. Lưu vào bảng Staging DB + staging.json để hiển thị trên Review UI
            DB::transaction(function () use ($session, $sessionId, $mapped): void {
                foreach ($mapped['questions'] as $q) {
                    PdfImportStagingQuestion::query()->create([
                        'import_session_id' => $sessionId,
                        'question_number' => $q['question_number'],
                        'part_code' => $q['part_code'],
                        'group_key' => $q['group_key'],
                        'group_title' => $q['group_title'],
                        'stimulus_text' => $q['stimulus_text'],
                        'content' => $q['content'],
                        'options_json' => $q['options'],
                        'correct_answer' => $q['correct_answer'],
                        'transcript' => $q['transcript'],
                        'explanation' => $q['explanation'],
                        'media_url' => $q['media_url'],
                        'validation_status' => $q['validation_status'],
                        'validation_issues_json' => $q['validation_issues'],
                    ]);
                }

                $session->update([
                    'status' => PdfImportSession::STATUS_READY_FOR_REVIEW,
                    'summary_json' => $mapped['summary'],
                    'validation_errors_json' => $mapped['validation_errors'],
                ]);
            });

            $pdfLines = [];
            foreach ($extractedQuestionDoc['pages'] ?? [] as $p) {
                foreach ($p['blocks'] ?? [] as $b) {
                    foreach (preg_split('/\R/u', (string) ($b['text'] ?? '')) ?: [] as $ln) {
                        $pdfLines[] = $ln;
                    }
                }
            }
            $partCodesInBatch = collect($mapped['sets'])->pluck('part')->unique()->values()->all();
            $partDirections = $this->stagingBridge->extractPartDirectionsFromLines($pdfLines, $partCodesInBatch);

            $this->stagingBridge->saveStagingPayload($sessionId, [
                'batch_id' => $sessionId,
                'import_session_id' => $sessionId,
                'source_type' => 'PDF',
                'file_name' => $aPdfName ? "{$qPdfName} + {$aPdfName}" : $qPdfName,
                'import_scope' => $scope,
                'target_test_id' => $targetTestId,
                'publish_status' => $publishStatus,
                'sets' => $mapped['sets'],
                'part_directions' => $partDirections,
                'summary' => $mapped['summary'],
                'validation_errors' => $mapped['validation_errors'],
                'created_at' => now()->toIso8601String(),
            ]);

            return [
                'import_session_id' => $sessionId,
                'batch_id' => $sessionId,
                'summary' => $mapped['summary'],
                'validation_errors' => $mapped['validation_errors'],
                'sets' => $mapped['sets'],
                'part_directions' => $partDirections,
            ];
        } catch (\Throwable $e) {
            $session->update([
                'status' => PdfImportSession::STATUS_FAILED,
                'validation_errors_json' => [$e->getMessage()],
            ]);

            throw $e;
        }
    }

    /**
     * Kiểm tra PDF Đề có text layer thực sự hay là file Scan (chỉ có ảnh).
     *
     * @param  array<string, mixed>  $extractedDoc
     */
    private function hasSubstantialTextLayer(array $extractedDoc): bool
    {
        $totalBlocks = 0;
        $totalChars = 0;

        foreach ($extractedDoc['pages'] ?? [] as $page) {
            foreach ($page['blocks'] ?? [] as $block) {
                $text = trim((string) ($block['text'] ?? ''));
                if ($text !== '') {
                    $totalBlocks++;
                    $totalChars += mb_strlen($text);
                }
            }
        }

        return $totalBlocks >= 1 && $totalChars >= 20;
    }

    /**
     * Nhận diện file PDF có phải là File Đáp án / Giải thích (KEY AND EXPLANATION, Nội dung đề, Giải thích) hay không.
     *
     * @param  array<string, mixed>  $extractedDoc
     */
    private function looksLikeAnswerKeyDoc(array $extractedDoc): bool
    {
        $sampleText = '';
        foreach (array_slice($extractedDoc['pages'] ?? [], 0, 3) as $page) {
            foreach ($page['blocks'] ?? [] as $block) {
                $sampleText .= ' '.(string) ($block['text'] ?? '');
            }
            foreach ($page['tables'] ?? [] as $table) {
                $sampleText .= ' '.(string) ($table['text'] ?? '');
            }
        }
        if (trim($sampleText) === '') {
            return false;
        }

        return preg_match('/(?:KEY\s+AND\s+EXPLANATION|Nội\s*dung\s*đề|Đáp\s*án\s*và\s*giải\s*thích|Giải\s*thích\s*:)/iu', $sampleText) === 1;
    }

    /**
     * Kịch bản B (Scan Listening PDF): Gắn tuần tự 6 ảnh Part 1 (câu 1..6) từ File 1 vào khung câu hỏi từ File 2.
     *
     * @param  list<array<string, mixed>>  $fallbackQuestions
     * @param  array<string, mixed>  $extractedQuestionDoc
     * @return list<array<string, mixed>>
     */
    private function attachScanImagesToFallbackQuestions(array $fallbackQuestions, array $extractedQuestionDoc): array
    {
        $pages = $extractedQuestionDoc['pages'] ?? [];
        $pageCount = count($pages);
        $hasAnyText = false;
        foreach ($pages as $p) {
            if (! empty($p['blocks'])) {
                $hasAnyText = true;
                break;
            }
        }

        $candidates = [];
        foreach ($pages as $page) {
            if (! empty($page['is_directions_or_example'])) {
                continue;
            }
            $pageNo = (int) ($page['page_no'] ?? 1);
            // Với PDF Scan nguyên cuốn đề Listening (>= 10 trang, 0 text layer): trang 1 là bìa, trang 2 là Directions/Example (trừ khi đã cắt được >= 2 ảnh thật)
            if (! $hasAnyText && $pageCount >= 10 && $pageNo <= 2 && count($page['images'] ?? []) < 2) {
                continue;
            }
            $pageText = '';
            foreach ($page['blocks'] ?? [] as $b) {
                $pageText .= ' '.(string) ($b['text'] ?? '');
            }
            $lowerText = mb_strtolower($pageText);
            $hasPart1Question = preg_match('/(?:question\s+[1-6]\b|\b[1-6]\s*[\.\)])/iu', $pageText) === 1;
            if (
                ! $hasPart1Question
                && (
                    str_contains($lowerText, 'directions')
                    || str_contains($lowerText, 'example')
                    || str_contains($lowerText, 'statement (c)')
                )
            ) {
                continue;
            }

            foreach ($page['images'] ?? [] as $img) {
                $w = (int) ($img['width'] ?? 0);
                $h = (int) ($img['height'] ?? 0);
                $relPath = (string) ($img['relative_path'] ?? '');
                if ($relPath !== '' && $w >= 80 && $h >= 80) {
                    $candidates[] = [
                        'page_no' => $pageNo,
                        'y0' => (float) ($img['y0'] ?? 0),
                        'x0' => (float) ($img['x0'] ?? 0),
                        'path' => $relPath,
                    ];
                }
            }
        }

        usort($candidates, static function (array $a, array $b): int {
            return ($a['page_no'] <=> $b['page_no'])
                ?: ($a['y0'] <=> $b['y0'])
                ?: ($a['x0'] <=> $b['x0']);
        });

        $part1Window = array_slice($candidates, 0, 8);
        $part1Paths = array_column($part1Window, 'path');
        // Nếu vùng Part 1 có 7 hoặc 8 ảnh (do trang Directions/Example tạo ra 1-2 mảnh trước 6 ảnh thật) -> luôn giữ 6 ảnh cuối cùng cho Câu 1..6
        $contentImages = count($part1Paths) > 6
            ? array_slice($part1Paths, -6)
            : $part1Paths;

        $byPart1Seq = [];
        foreach ($fallbackQuestions as $idx => $q) {
            $qNum = (int) ($q['question_number'] ?? 0);
            if ($qNum >= 1 && $qNum <= 6) {
                $byPart1Seq[$qNum] = $idx;
            }
        }
        for ($p1Seq = 1; $p1Seq <= 6; $p1Seq++) {
            if (isset($byPart1Seq[$p1Seq], $contentImages[$p1Seq - 1]) && empty($fallbackQuestions[$byPart1Seq[$p1Seq]]['media_url'])) {
                $fallbackQuestions[$byPart1Seq[$p1Seq]]['media_url'] = $contentImages[$p1Seq - 1];
            }
        }

        // Gắn ảnh đồ họa Listening Part 3-4 (trang 6 .. trước Part 5/7) vào các cụm câu "Look at the graphic"
        $hasListening = ! empty($byPart1Seq);
        $hasReading = false;
        foreach ($fallbackQuestions as $q) {
            $qn = (int) ($q['question_number'] ?? 0);
            if ($qn >= 101) {
                $hasReading = true;
            } elseif ($qn >= 1 && $qn <= 100) {
                $hasListening = true;
            }
        }

        $part7StartPage = $hasListening && $hasReading
            ? max(2, (int) floor($pageCount * 0.48))
            : ($hasReading ? max(2, (int) floor($pageCount * 0.35)) : ($pageCount + 1));

        $listeningGraphicRegions = [];
        $scanTableRegions = [];
        foreach ($pages as $page) {
            $pNo = (int) ($page['page_no'] ?? 1);
            foreach ($page['scan_table_regions'] ?? [] as $reg) {
                $url = (string) ($reg['url'] ?? '');
                if ($url === '' && ! empty($reg['relative_path'])) {
                    $url = '/'.ltrim((string) $reg['relative_path'], '/');
                }
                if ($url === '') {
                    continue;
                }
                if ($pNo >= 6 && $pNo < $part7StartPage) {
                    $listeningGraphicRegions[] = [
                        'page_no' => $pNo,
                        'y0' => (float) ($reg['y0'] ?? 0),
                        'url' => $url,
                    ];
                } elseif ($pNo >= $part7StartPage) {
                    $scanTableRegions[] = [
                        'page_no' => $pNo,
                        'y0' => (float) ($reg['y0'] ?? 0),
                        'url' => $url,
                    ];
                }
            }
        }

        if (! empty($listeningGraphicRegions)) {
            $graphicGroups = [];
            foreach ($fallbackQuestions as $idx => $q) {
                $qNum = (int) ($q['question_number'] ?? 0);
                if ($qNum < 32 || $qNum > 100) {
                    continue;
                }
                $gKey = (string) ($q['group_key'] ?? ('L_'.$qNum));
                if (! isset($graphicGroups[$gKey])) {
                    $graphicGroups[$gKey] = [
                        'min_seq' => $qNum,
                        'has_cue' => false,
                        'indices' => [],
                    ];
                }
                if (preg_match('/look\s+at\s+the\s+(?:graphic|chart|map|table|schedule|diagram)/iu', (string) ($q['content'] ?? '')) === 1) {
                    $graphicGroups[$gKey]['has_cue'] = true;
                }
                $graphicGroups[$gKey]['indices'][] = $idx;
            }
            $cueGroups = array_values(array_filter($graphicGroups, static fn (array $g): bool => $g['has_cue']));
            $targetGroups = ! empty($cueGroups) ? $cueGroups : array_values($graphicGroups);
            foreach ($listeningGraphicRegions as $gIdx => $reg) {
                if (! isset($targetGroups[$gIdx])) {
                    break;
                }
                foreach ($targetGroups[$gIdx]['indices'] as $qIdx) {
                    if (empty($fallbackQuestions[$qIdx]['media_url'])) {
                        $fallbackQuestions[$qIdx]['media_url'] = ltrim($reg['url'], '/');
                    }
                }
            }
        }

        if (! empty($scanTableRegions)) {
            $part7Groups = [];
            foreach ($fallbackQuestions as $idx => $q) {
                $qNum = (int) ($q['question_number'] ?? 0);
                if ($qNum < 131 || $qNum > 200) {
                    continue;
                }
                $gKey = (string) ($q['group_key'] ?? ('PART7_Q'.$qNum));
                if (! isset($part7Groups[$gKey])) {
                    $part7Groups[$gKey] = [
                        'min_seq' => $qNum,
                        'max_seq' => $qNum,
                        'indices' => [],
                    ];
                }
                $part7Groups[$gKey]['min_seq'] = min($part7Groups[$gKey]['min_seq'], $qNum);
                $part7Groups[$gKey]['max_seq'] = max($part7Groups[$gKey]['max_seq'], $qNum);
                $part7Groups[$gKey]['indices'][] = $idx;
            }

            if (! empty($part7Groups)) {
                $p7GroupList = array_values($part7Groups);
                $spanPages = max(1, $pageCount - $part7StartPage);

                foreach ($scanTableRegions as $reg) {
                    $pNo = $reg['page_no'];
                    $targetSeq = 147.0 + (($pNo - $part7StartPage) / $spanPages) * (200.0 - 147.0);

                    $bestGroup = null;
                    $bestDist = PHP_FLOAT_MAX;
                    foreach ($p7GroupList as $grp) {
                        if ($targetSeq >= $grp['min_seq'] && $targetSeq <= $grp['max_seq']) {
                            $bestGroup = $grp;
                            break;
                        }
                        $mid = ($grp['min_seq'] + $grp['max_seq']) / 2.0;
                        $dist = abs($targetSeq - $mid);
                        if ($dist < $bestDist) {
                            $bestDist = $dist;
                            $bestGroup = $grp;
                        }
                    }

                    if ($bestGroup !== null) {
                        $imgTag = '<div class="toeic-context-image my-2"><img src="'.e($reg['url']).'" class="img-fluid rounded border" alt="Reading context"></div>';
                        foreach ($bestGroup['indices'] as $qIdx) {
                            $existingStim = $this->sanitizeReadingStimulus((string) ($fallbackQuestions[$qIdx]['stimulus_text'] ?? ''));
                            if (str_contains($existingStim, $reg['url'])) {
                                continue;
                            }
                            $fallbackQuestions[$qIdx]['stimulus_text'] = $existingStim === ''
                                ? $imgTag
                                : $existingStim."\n".$imgTag;
                        }
                    }
                }
            }
        }

        return $fallbackQuestions;
    }

    /**
     * Đảm bảo luôn có đủ 6 slot Part 1 (seq = 1..6) khi đề có phạm vi Listening, kể cả khi content rỗng.
     *
     * @param  list<array<string, mixed>>  $parsedQuestions
     * @param  array<string, mixed>  $answerData
     * @param  array<string, mixed>  $extractedQuestionDoc
     * @return list<array<string, mixed>>
     */
    private function ensurePart1Slots(array $parsedQuestions, array $answerData, string $scope, array $extractedQuestionDoc): array
    {
        $normalizedScope = strtoupper(trim($scope));
        if (! in_array($normalizedScope, ['FULL_LR', 'LISTENING', 'AUTO'], true)) {
            return $parsedQuestions;
        }

        $hasListeningSignal = false;
        $existingBySeq = [];
        foreach ($parsedQuestions as $q) {
            $qn = (int) ($q['question_number'] ?? 0);
            if ($qn > 0) {
                $existingBySeq[$qn] = $q;
            }
            if ($qn >= 1 && $qn <= 100) {
                $hasListeningSignal = true;
            }
        }
        if (! $hasListeningSignal) {
            for ($i = 1; $i <= 6; $i++) {
                if (isset($answerData['answers'][$i]) || isset($answerData['transcripts'][$i])) {
                    $hasListeningSignal = true;
                    break;
                }
            }
        }
        if (! $hasListeningSignal) {
            return $parsedQuestions;
        }

        $fallbackBySeq = [];
        foreach ($answerData['fallback_questions'] ?? [] as $fq) {
            $fqNum = (int) ($fq['question_number'] ?? 0);
            if ($fqNum >= 1 && $fqNum <= 31) {
                $fallbackBySeq[$fqNum] = $fq;
            }
        }

        for ($seq = 1; $seq <= 31; $seq++) {
            $isPart2 = $seq >= 7;
            $allowedLetters = $isPart2 ? ['A', 'B', 'C'] : ['A', 'B', 'C', 'D'];
            $fbP = $fallbackBySeq[$seq] ?? null;
            $tr = (string) ($answerData['transcripts'][$seq] ?? ($fbP['transcript'] ?? ''));

            if ($isPart2 && ! isset($existingBySeq[$seq]) && $fbP === null && ! isset($answerData['answers'][$seq]) && $tr === '') {
                continue;
            }

            $parsedOpts = [];
            if ($tr !== '' && preg_match_all('/(?:^|\s)(?:\(([A-D])\)|([A-D])[\.\)])\s*(.+?)(?=(?:\s+(?:\([A-D]\)|[A-D][\.\)]))|\s*$)/su', $tr, $om, PREG_SET_ORDER)) {
                foreach ($om as $m) {
                    $lbl = strtoupper($m[1] !== '' ? $m[1] : $m[2]);
                    $val = trim((string) preg_replace('/\s+/u', ' ', $m[3]));
                    if (in_array($lbl, $allowedLetters, true) && $val !== '') {
                        $parsedOpts[$lbl] = $val;
                    }
                }
            }
            $fbOpts = is_array($fbP['options'] ?? null) ? $fbP['options'] : [];

            if (! isset($existingBySeq[$seq])) {
                $opts = ! empty($fbOpts) ? $fbOpts : $parsedOpts;
                if ($isPart2) {
                    unset($opts['D']);
                }
                ksort($opts);
                $existingBySeq[$seq] = [
                    'question_number' => $seq,
                    'part_code' => $isPart2 ? 'PART2' : 'PART1',
                    'group_key' => null,
                    'group_title' => null,
                    'stimulus_text' => null,
                    'content' => $isPart2 ? (string) ($fbP['content'] ?? '') : '',
                    'options' => $opts,
                    'correct_answer' => $answerData['answers'][$seq] ?? ($fbP['correct_answer'] ?? null),
                    'transcript' => $tr !== '' ? $tr : null,
                    'explanation' => $answerData['explanations'][$seq] ?? ($fbP['explanation'] ?? null),
                    'media_url' => null,
                ];
            } else {
                $curOpts = is_array($existingBySeq[$seq]['options'] ?? null) ? $existingBySeq[$seq]['options'] : [];
                $filledCount = count(array_filter($curOpts, static fn (mixed $v): bool => trim((string) $v) !== ''));
                if ($filledCount < count($allowedLetters)) {
                    $mergedOpts = $curOpts;
                    foreach ($allowedLetters as $lbl) {
                        if (trim((string) ($mergedOpts[$lbl] ?? '')) === '') {
                            $mergedOpts[$lbl] = trim((string) ($fbOpts[$lbl] ?? $parsedOpts[$lbl] ?? ''));
                        }
                    }
                    if ($isPart2) {
                        unset($mergedOpts['D']);
                    }
                    ksort($mergedOpts);
                    $existingBySeq[$seq]['options'] = $mergedOpts;
                }
            }
        }

        ksort($existingBySeq);

        return array_values($existingBySeq);
    }

    /**
     * Kế thừa stimulus cho cụm Part 6/7 vắt sang trang mới, cắt ảnh từ tọa độ `box_2d` (250 DPI)
     * gắn vào `media_url` (Part 1, 3, 4) hoặc `<stimulus>` (Part 6, 7), và dọn ảnh tạm `scan_page_*_full.jpg`.
     *
     * @param  list<array<string, mixed>>  $geminiQuestions
     * @param  array<string, mixed>  $extractedQuestionDoc
     * @return list<array<string, mixed>>
     */
    private function attachVerifiedScanTableImages(array $geminiQuestions, array $extractedQuestionDoc): array
    {
        // 1. Kế thừa stimulus nếu cụm Part 6/7 đầu trang mới không có đoạn văn đi kèm mà nối tiếp bài đọc trước
        $lastReadingStimulus = null;
        $lastReadingMaxSeq = null;
        $lastReadingPart = null;
        foreach ($geminiQuestions as $idx => $q) {
            $pCode = strtoupper((string) ($q['part_code'] ?? ''));
            $qNum = (int) ($q['question_number'] ?? 0);
            if (! in_array($pCode, ['PART6', 'PART7'], true)) {
                continue;
            }
            $currStim = trim((string) ($q['stimulus_text'] ?? ''));
            if ($currStim !== '') {
                $lastReadingStimulus = $currStim;
                $lastReadingMaxSeq = $qNum;
                $lastReadingPart = $pCode;
            } elseif ($lastReadingStimulus !== null && $lastReadingPart === $pCode && $lastReadingMaxSeq !== null && $qNum <= $lastReadingMaxSeq + 4) {
                $geminiQuestions[$idx]['stimulus_text'] = $lastReadingStimulus;
                $lastReadingMaxSeq = max($lastReadingMaxSeq, $qNum);
            }
        }

        $pages = $extractedQuestionDoc['pages'] ?? [];
        $pagesByNo = [];
        foreach ($pages as $page) {
            $pNo = (int) ($page['page_no'] ?? 0);
            if ($pNo > 0) {
                $pagesByNo[$pNo] = $page;
            }
        }

        // 2. Gom các visual_regions (box_2d) từ Gemini Vision để cắt chính xác từ ảnh 250 DPI
        $regionsByPage = [];
        $seenRegionKeys = [];
        foreach ($geminiQuestions as $q) {
            foreach ((array) ($q['visual_regions'] ?? []) as $vr) {
                if (! is_array($vr) || ! is_array($vr['box_2d'] ?? null) || count($vr['box_2d']) !== 4) {
                    continue;
                }
                $pNo = (int) ($vr['page'] ?? 0);
                if ($pNo <= 0 || empty($pagesByNo[$pNo]['scan_page_image']['path'])) {
                    continue;
                }
                $key = $pNo.'|'.implode(',', array_map('intval', $vr['box_2d']));
                if (isset($seenRegionKeys[$key])) {
                    $seenRegionKeys[$key]['question_seqs'] = array_values(array_unique(array_merge(
                        $seenRegionKeys[$key]['question_seqs'],
                        array_map('intval', (array) ($vr['question_seqs'] ?? []))
                    )));

                    continue;
                }
                $entry = [
                    'box_2d' => array_map('intval', $vr['box_2d']),
                    'type' => (string) ($vr['type'] ?? 'table'),
                    'question_seqs' => array_map('intval', (array) ($vr['question_seqs'] ?? [])),
                ];
                $seenRegionKeys[$key] = &$entry;
                $regionsByPage[$pNo][] = &$entry;
                unset($entry);
            }
        }

        $croppedAnyFromBox2d = false;
        if (! empty($regionsByPage)) {
            $croppedResults = $this->cropVisualRegionsWithPython($regionsByPage, $pagesByNo);
            if (! empty($croppedResults)) {
                $croppedAnyFromBox2d = true;
                $qIndexBySeq = [];
                foreach ($geminiQuestions as $idx => $q) {
                    $qIndexBySeq[(int) ($q['question_number'] ?? 0)][] = $idx;
                }

                foreach ($croppedResults as $crop) {
                    $cropPath = (string) ($crop['path'] ?? '');
                    $url = $this->toPublicStorageUrl($cropPath);
                    if ($url === '') {
                        continue;
                    }
                    $pNo = (int) ($crop['page'] ?? 0);
                    foreach ((array) ($crop['question_seqs'] ?? []) as $seq) {
                        foreach ($qIndexBySeq[(int) $seq] ?? [] as $qIdx) {
                            $partCode = strtoupper((string) ($geminiQuestions[$qIdx]['part_code'] ?? ''));
                            if (in_array($partCode, ['PART1', 'PART3', 'PART4'], true)) {
                                if (empty($geminiQuestions[$qIdx]['media_url'])) {
                                    $geminiQuestions[$qIdx]['media_url'] = ltrim($url, '/');
                                }
                            } else {
                                $existingStim = $this->sanitizeReadingStimulus((string) ($geminiQuestions[$qIdx]['stimulus_text'] ?? ''));
                                if (! str_contains($existingStim, $url)) {
                                    $imgTag = '<img src="'.e($url).'" class="img-fluid rounded border my-2" alt="Bảng biểu đề thi (Trang '.$pNo.')" />';
                                    $geminiQuestions[$qIdx]['stimulus_text'] = $existingStim === '' ? $imgTag : $existingStim."\n".$imgTag;
                                }
                            }
                        }
                    }
                }
            }
        }

        // 3. Fallback cho scan_table_regions (nếu Gemini không trả box_2d) & dọn file thừa/tạm
        $groupIndicesByPage = [];
        foreach ($geminiQuestions as $idx => $q) {
            $qNum = (int) ($q['question_number'] ?? 0);
            if ($qNum < 147 || $qNum > 200 || empty($q['has_table_or_form'])) {
                continue;
            }
            foreach ((array) ($q['source_pages'] ?? []) as $pNo) {
                $pInt = (int) $pNo;
                if ($pInt > 0) {
                    $groupIndicesByPage[$pInt][] = $idx;
                }
            }
        }

        foreach ($pages as $page) {
            $pNo = (int) ($page['page_no'] ?? 0);
            foreach ($page['scan_table_regions'] ?? [] as $reg) {
                $url = (string) ($reg['url'] ?? '');
                if ($url === '' && ! empty($reg['relative_path'])) {
                    $url = '/'.ltrim((string) $reg['relative_path'], '/');
                }
                $diskPath = (string) ($reg['path'] ?? '');
                $targetIndices = $groupIndicesByPage[$pNo] ?? [];

                if ($croppedAnyFromBox2d || empty($targetIndices) || $url === '') {
                    if ($diskPath !== '' && File::exists($diskPath)) {
                        File::delete($diskPath);
                    }

                    continue;
                }

                $imgTag = '<img src="'.e($url).'" class="img-fluid rounded border my-2" alt="Bảng biểu đề thi (Trang '.$pNo.')" />';
                foreach ($targetIndices as $qIdx) {
                    $existingStim = $this->sanitizeReadingStimulus((string) ($geminiQuestions[$qIdx]['stimulus_text'] ?? ''));
                    if (str_contains($existingStim, $url)) {
                        continue;
                    }
                    $geminiQuestions[$qIdx]['stimulus_text'] = $existingStim === ''
                        ? $imgTag
                        : $existingStim."\n".$imgTag;
                }
            }

            // Xóa file tạm scan_page_{p}_full.jpg sau khi đã cắt xong
            $fullImgPath = (string) ($page['scan_page_image']['path'] ?? '');
            if ($fullImgPath !== '' && File::exists($fullImgPath)) {
                File::delete($fullImgPath);
            }
        }

        return $geminiQuestions;
    }

    /**
     * Gọi Python `scripts/pdf_toeic_extract.py --crop-regions=...` cắt vùng tọa độ chuẩn hóa box_2d (0..1000).
     *
     * @param  array<int, list<array<string, mixed>>>  $regionsByPage
     * @param  array<int, array<string, mixed>>  $pagesByNo
     * @return list<array<string, mixed>>
     */
    private function cropVisualRegionsWithPython(array $regionsByPage, array $pagesByNo): array
    {
        $payloadPages = [];
        $firstOutDir = '';
        foreach ($regionsByPage as $pNo => $regions) {
            $fullPath = (string) ($pagesByNo[$pNo]['scan_page_image']['path'] ?? '');
            if ($fullPath === '' || ! File::exists($fullPath)) {
                continue;
            }
            $outDir = dirname($fullPath);
            if ($firstOutDir === '') {
                $firstOutDir = $outDir;
            }
            $payloadPages[] = [
                'page' => $pNo,
                'full_image_path' => $fullPath,
                'output_dir' => $outDir,
                'regions' => $regions,
            ];
        }

        if (empty($payloadPages) || $firstOutDir === '') {
            return [];
        }

        $cfgPath = $firstOutDir.DIRECTORY_SEPARATOR.'crop_regions_'.Str::random(6).'.json';
        File::put($cfgPath, (string) json_encode(['pages' => $payloadPages], JSON_UNESCAPED_UNICODE));

        $scriptPath = base_path('scripts/pdf_toeic_extract.py');
        $resolvedPython = app(PythonPdfLayoutExtractor::class)->resolvePythonBinary();
        $pythonBins = array_values(array_filter(array_unique([
            $resolvedPython,
            trim((string) config('services.python_bin', '')),
            'python',
            'py',
            'python3',
        ])));

        try {
            foreach ($pythonBins as $bin) {
                try {
                    $process = new Process([$bin, $scriptPath, "--crop-regions={$cfgPath}"]);
                    $process->setTimeout(60);
                    $process->run();
                    if ($process->isSuccessful()) {
                        $decoded = json_decode(trim($process->getOutput()), true);
                        if (is_array($decoded) && is_array($decoded['cropped'] ?? null)) {
                            return $decoded['cropped'];
                        }
                    }
                } catch (\Throwable) {
                    continue;
                }
            }
        } finally {
            if (File::exists($cfgPath)) {
                File::delete($cfgPath);
            }
        }

        return [];
    }

    private function toPublicStorageUrl(string $diskPath): string
    {
        $normDisk = str_replace('\\', '/', $diskPath);
        $publicRoot = str_replace('\\', '/', storage_path('app/public')).'/';
        if (str_starts_with(strtolower($normDisk), strtolower($publicRoot))) {
            return '/storage/'.ltrim(substr($normDisk, strlen($publicRoot)), '/');
        }
        if (preg_match('#/storage/app/public/(.+)$#i', $normDisk, $m) === 1) {
            return '/storage/'.ltrim($m[1], '/');
        }

        return '';
    }

    /**
     * Hợp nhất các mảnh câu hỏi bị tách do ngắt trang hoặc chia ô bảng có cùng question_number (seq).
     *
     * @param  list<array<string, mixed>>  $questions
     * @return list<array<string, mixed>>
     */
    public function mergeFragmentedQuestionsBySeq(array $questions): array
    {
        $bySeq = [];

        foreach ($questions as $q) {
            $seq = (int) ($q['question_number'] ?? 0);
            if ($seq <= 0) {
                continue;
            }

            if (! isset($bySeq[$seq])) {
                $bySeq[$seq] = $q;

                continue;
            }

            $base = $bySeq[$seq];
            if (trim((string) ($base['content'] ?? '')) === '' && trim((string) ($q['content'] ?? '')) !== '') {
                $base['content'] = $q['content'];
            }
            if (trim((string) ($base['stimulus_text'] ?? '')) === '' && trim((string) ($q['stimulus_text'] ?? '')) !== '') {
                $base['stimulus_text'] = $q['stimulus_text'];
            }
            if (empty($base['media_url']) && ! empty($q['media_url'])) {
                $base['media_url'] = $q['media_url'];
            }
            if (empty($base['correct_answer']) && ! empty($q['correct_answer'])) {
                $base['correct_answer'] = $q['correct_answer'];
            }
            if (trim((string) ($base['explanation'] ?? '')) === '' && trim((string) ($q['explanation'] ?? '')) !== '') {
                $base['explanation'] = $q['explanation'];
            }
            if (trim((string) ($base['transcript'] ?? '')) === '' && trim((string) ($q['transcript'] ?? '')) !== '') {
                $base['transcript'] = $q['transcript'];
            }

            $baseOpts = is_array($base['options'] ?? null) ? $base['options'] : [];
            $newOpts = is_array($q['options'] ?? null) ? $q['options'] : [];
            foreach ($newOpts as $lbl => $txt) {
                if (trim((string) ($baseOpts[$lbl] ?? '')) === '' && trim((string) $txt) !== '') {
                    $baseOpts[$lbl] = $txt;
                }
            }
            ksort($baseOpts);
            $base['options'] = $baseOpts;

            $bySeq[$seq] = $base;
        }

        ksort($bySeq);

        return array_values($bySeq);
    }

    /**
     * Bù phương án (A..D) hoặc câu hỏi Reading (101..200) bị khuyết từ file lời giải (RC 10)
     * khi file đề (de10) bị ngắt cột / ngắt trang.
     *
     * @param  list<array<string, mixed>>  $parsedQuestions
     * @param  list<array<string, mixed>>  $fallbackQuestions
     * @return list<array<string, mixed>>
     */
    private function mergeReadingFallbackOptionsFromAnswerScript(
        array $parsedQuestions,
        array $fallbackQuestions,
        string $scope,
        bool $hasTextLayer = false
    ): array {
        $fallbackByNum = [];
        foreach ($fallbackQuestions as $fq) {
            $num = (int) ($fq['question_number'] ?? 0);
            if ($num >= 101 && $num <= 200) {
                $fallbackByNum[$num] = $fq;
            }
        }

        if (empty($fallbackByNum)) {
            return $parsedQuestions;
        }

        $hasReadingQuestions = $scope === 'READING';
        $presentReadingNums = [];
        foreach ($parsedQuestions as $idx => $q) {
            $num = (int) ($q['question_number'] ?? 0);
            if ($num < 101 || $num > 200) {
                continue;
            }
            $hasReadingQuestions = true;
            $presentReadingNums[$num] = true;

            if (! isset($fallbackByNum[$num])) {
                continue;
            }

            $fb = $fallbackByNum[$num];
            $opts = is_array($q['options'] ?? null) ? $q['options'] : [];
            $fbOpts = is_array($fb['options'] ?? null) ? $fb['options'] : [];
            foreach (['A', 'B', 'C', 'D'] as $letter) {
                $curVal = trim((string) ($opts[$letter] ?? ''));
                $fbVal = trim((string) ($fbOpts[$letter] ?? ''));
                if ($fbVal === '') {
                    continue;
                }
                if ($curVal === '' || (mb_strlen($fbVal) > mb_strlen($curVal) && str_starts_with(mb_strtolower($fbVal), mb_strtolower($curVal)))) {
                    $opts[$letter] = $fbOpts[$letter];
                }
            }
            ksort($opts);
            $parsedQuestions[$idx]['options'] = $opts;

            if (! $hasTextLayer && trim((string) ($q['content'] ?? '')) === '' && trim((string) ($fb['content'] ?? '')) !== '') {
                $parsedQuestions[$idx]['content'] = $fb['content'];
            }
        }

        // Chỉ bổ sung toàn bộ câu từ File 2 khi File 1 là PDF scan không có text layer
        if ($hasReadingQuestions && ! $hasTextLayer) {
            foreach ($fallbackByNum as $num => $fb) {
                if (! isset($presentReadingNums[$num])) {
                    $parsedQuestions[] = $fb;
                }
            }
        }

        return $parsedQuestions;
    }

    /**
     * Hậu kiểm vá phương án bị cắt cụt (A/B/C/D) từ transcript của chính câu hỏi đó.
     *
     * @param  list<array<string, mixed>>  $parsedQuestions
     * @param  array<int, string>  $answerTranscripts
     * @return list<array<string, mixed>>
     */
    private function repairMissingOptionsFromTranscript(array $parsedQuestions, array $answerTranscripts): array
    {
        foreach ($parsedQuestions as $idx => $q) {
            $qNum = (int) ($q['question_number'] ?? 0);
            $partCode = strtoupper((string) ($q['part_code'] ?? ''));
            $allowed = $partCode === 'PART2' ? ['A', 'B', 'C'] : ['A', 'B', 'C', 'D'];
            $opts = is_array($q['options'] ?? null) ? $q['options'] : [];

            if (count($opts) >= count($allowed)) {
                continue;
            }

            $transcript = trim((string) ($q['transcript'] ?? $answerTranscripts[$qNum] ?? ''));
            if ($transcript === '') {
                continue;
            }

            if (preg_match_all('/(?:^|\s)(?:\(([A-D])\)|([A-D])[\.\)])\s*(.+?)(?=(?:\s+(?:\([A-D]\)|[A-D][\.\)]))|$)/us', $transcript, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $m) {
                    $lbl = strtoupper($m[1] !== '' ? $m[1] : $m[2]);
                    $val = trim((string) preg_replace('/\s+/u', ' ', $m[3]));
                    if (in_array($lbl, $allowed, true) && trim((string) ($opts[$lbl] ?? '')) === '' && $val !== '') {
                        $opts[$lbl] = $val;
                    }
                }
                ksort($opts);
                $parsedQuestions[$idx]['options'] = $opts;
            }
        }

        return $parsedQuestions;
    }

    /**
     * Hậu kiểm khôi phục option tiếng Anh bị rớt nếu vẫn còn nằm trong explanation của chính câu đó.
     *
     * @param  list<array<string, mixed>>  $parsedQuestions
     * @param  array<int, string>  $answerExplanations
     * @return list<array<string, mixed>>
     */
    private function recoverMissingOptionsFromExplanation(array $parsedQuestions, array $answerExplanations): array
    {
        foreach ($parsedQuestions as $idx => $q) {
            $qNum = (int) ($q['question_number'] ?? 0);
            $partCode = strtoupper((string) ($q['part_code'] ?? ''));
            $allowed = $partCode === 'PART2' ? ['A', 'B', 'C'] : ['A', 'B', 'C', 'D'];
            $opts = is_array($q['options'] ?? null) ? $q['options'] : [];

            if (count($opts) >= count($allowed)) {
                continue;
            }

            $explanation = trim((string) ($q['explanation'] ?? $answerExplanations[$qNum] ?? ''));
            if ($explanation === '') {
                continue;
            }

            if (preg_match_all('/(?:^|\s)(?:\(([A-D])\)|([A-D])[\.\)])\s*(.+?)(?=(?:\s+(?:\([A-D]\)|[A-D][\.\)]))|\s*$)/su', $explanation, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $m) {
                    $lbl = strtoupper($m[1] !== '' ? $m[1] : $m[2]);
                    $val = trim((string) preg_replace('/\s+/u', ' ', $m[3]));
                    if (in_array($lbl, $allowed, true) && trim((string) ($opts[$lbl] ?? '')) === '' && $val !== '') {
                        $opts[$lbl] = $val;
                    }
                }
                ksort($opts);
                $parsedQuestions[$idx]['options'] = $opts;
            }
        }

        return $parsedQuestions;
    }

    /**
     * Khử lặp đôi các dòng/khối văn bản trùng lặp y hệt trong transcript và explanation.
     */
    private function deduplicateBlockText(string $text): string
    {
        $trimmed = trim($text);
        if ($trimmed === '') {
            return '';
        }

        $lines = preg_split('/\R+/u', $trimmed) ?: [];
        $uniqueLines = [];
        $seen = [];
        foreach ($lines as $ln) {
            $t = trim($ln);
            if ($t === '') {
                continue;
            }
            $norm = mb_strtolower((string) preg_replace('/\s+/u', ' ', $t));
            if (isset($seen[$norm])) {
                continue;
            }
            $seen[$norm] = true;
            $uniqueLines[] = $t;
        }

        return implode("\n", $uniqueLines);
    }

    /**
     * Giữ nguyên văn tiếng Anh trong transcript để chạy TTS; chuyển dịch hội thoại tiếng Việt (Nam:/Nữ:)
     * xuống đầu explanation của câu đầu tiên trong cụm và xóa các đoạn trùng transcript / hội thoại lẫn.
     *
     * @param  list<array<string, mixed>>  $sets
     * @return list<array<string, mixed>>
     */
    private function sanitizeTranscriptAndExplanationSets(array $sets): array
    {
        foreach ($sets as $sIdx => $mSet) {
            $rawTranscript = $this->deduplicateBlockText((string) ($mSet['transcript'] ?? ''));
            $enLines = [];
            $vnDialogueLines = [];

            if ($rawTranscript !== '') {
                $inVnSpeaker = false;
                foreach (preg_split('/\R+/u', $rawTranscript) ?: [] as $ln) {
                    $t = trim($ln);
                    if ($t === '') {
                        continue;
                    }
                    if (preg_match('/^(?:Nam|Nữ)\s*\d*\s*:/iu', $t) === 1) {
                        $inVnSpeaker = true;
                        $vnDialogueLines[] = $t;

                        continue;
                    }
                    if ($inVnSpeaker) {
                        if (preg_match('/^(?:M|W|M1|M2|W1|W2|M\-Au|M\-Cn|W\-Am|W\-Br)\s*\d*\s*:/u', $t) === 1) {
                            $inVnSpeaker = false;
                            $enLines[] = $t;
                        } elseif (preg_match('/[àáạảãâầấậẩẫăằắặẳẵèéẹẻẽêềếệểễìíịỉĩòóọỏõôồốộổỗơờớợởỡùúụủũưừứựửữỳýỵỷỹđ]/iu', $t) === 1) {
                            $vnDialogueLines[] = $t;
                        } else {
                            $inVnSpeaker = false;
                            $enLines[] = $t;
                        }

                        continue;
                    }
                    $enLines[] = $t;
                }
            }

            $cleanTranscript = $this->deduplicateBlockText(implode("\n", $enLines));
            $sets[$sIdx]['transcript'] = $cleanTranscript !== '' ? $cleanTranscript : null;
            $transcriptLineSet = array_flip(array_map(
                static fn (string $v): string => mb_strtolower((string) preg_replace('/\s+/u', ' ', trim($v))),
                $enLines
            ));

            $vnDialogueBlock = $this->deduplicateBlockText(implode("\n", $vnDialogueLines));
            $questions = $mSet['questions'] ?? [];
            foreach ($questions as $qIdx => $mq) {
                $exp = $this->deduplicateBlockText((string) ($mq['explanation'] ?? ''));
                if ($exp !== '') {
                    $filteredExp = [];
                    foreach (preg_split('/\R+/u', $exp) ?: [] as $ln) {
                        $t = trim($ln);
                        if ($t === '') {
                            continue;
                        }
                        $norm = mb_strtolower((string) preg_replace('/\s+/u', ' ', $t));
                        if (isset($transcriptLineSet[$norm])) {
                            continue;
                        }
                        if (preg_match('/^(?:M|W|M1|M2|W1|W2|M\-Au|M\-Cn|W\-Am|W\-Br)\s*\d*\s*:/u', $t) === 1 && preg_match('/[àáạảãâầấậẩẫăằắặẳẵèéẹẻẽêềếệểễìíịỉĩòóọỏõôồốộổỗơờớợởỡùúụủũưừứựửữỳýỵỷỹđ]/iu', $t) !== 1) {
                            continue;
                        }
                        if ($qIdx > 0 && preg_match('/^(?:Nam|Nữ)\s*\d*\s*:/iu', $t) === 1) {
                            continue;
                        }
                        $filteredExp[] = $t;
                    }
                    $exp = implode("\n", $filteredExp);
                }

                if ($qIdx === 0 && $vnDialogueBlock !== '' && ! str_contains($exp, $vnDialogueBlock)) {
                    $exp = $exp === '' ? $vnDialogueBlock : ($vnDialogueBlock."\n".$exp);
                }

                $sets[$sIdx]['questions'][$qIdx]['explanation'] = $this->deduplicateBlockText($exp);
            }
        }

        return $sets;
    }

    /**
     * Đối chiếu chéo đáp án từ lời giải (Đáp án đúng: X / Chọn (X)), chuẩn hóa nhóm Part 6/7 & làm sạch explanation.
     *
     * @param  list<array<string, mixed>>  $parsedQuestions
     * @param  array<string, mixed>  $answerData
     * @return list<array<string, mixed>>
     */
    private function normalizeReadingGroupsAndCrossCheckAnswers(array $parsedQuestions, array &$answerData, bool $preserveVietnameseStimulus = false): array
    {
        $groupStimuli = [];
        $answers = is_array($answerData['answers'] ?? null) ? $answerData['answers'] : [];
        $explanations = is_array($answerData['explanations'] ?? null) ? $answerData['explanations'] : [];

        foreach ($parsedQuestions as $idx => $q) {
            $qNum = (int) ($q['question_number'] ?? 0);
            if ($qNum >= 101 && $qNum <= 130) {
                $parsedQuestions[$idx]['part_code'] = 'PART5';
                $parsedQuestions[$idx]['group_key'] = null;
                $parsedQuestions[$idx]['group_title'] = null;
                $parsedQuestions[$idx]['stimulus_text'] = null;
            } elseif ($qNum >= 131 && $qNum <= 146) {
                $parsedQuestions[$idx]['part_code'] = 'PART6';
                $blockIdx = intdiv($qNum - 131, 4);
                $gStart = 131 + ($blockIdx * 4);
                $gEnd = min(146, $gStart + 3);
                $parsedQuestions[$idx]['group_key'] = "R_{$gStart}_{$gEnd}";
                $parsedQuestions[$idx]['group_title'] = "Questions {$gStart}-{$gEnd}";
                if (trim((string) ($q['content'] ?? '')) === '') {
                    $parsedQuestions[$idx]['content'] = "Blank {$qNum}";
                }
            }

            $gKey = (string) ($parsedQuestions[$idx]['group_key'] ?? '');
            $rawStim = trim((string) ($parsedQuestions[$idx]['stimulus_text'] ?? ''));
            $stim = $preserveVietnameseStimulus ? $rawStim : $this->sanitizeReadingStimulus($rawStim);
            $parsedQuestions[$idx]['stimulus_text'] = $stim !== '' ? $stim : null;
            if ($gKey !== '' && $stim !== '') {
                if (! isset($groupStimuli[$gKey])) {
                    $groupStimuli[$gKey] = $stim;
                } elseif (! str_contains($groupStimuli[$gKey], $stim)) {
                    $hasMediaNew = str_contains($stim, '<img') || str_contains($stim, '<table');
                    $hasMediaOld = str_contains($groupStimuli[$gKey], '<img') || str_contains($groupStimuli[$gKey], '<table');
                    if ($hasMediaNew && ! $hasMediaOld) {
                        $groupStimuli[$gKey] = $groupStimuli[$gKey]."\n".$stim;
                    } elseif (mb_strlen($stim) > mb_strlen($groupStimuli[$gKey])) {
                        $groupStimuli[$gKey] = $hasMediaOld ? ($stim."\n".$groupStimuli[$gKey]) : $stim;
                    }
                }
            }

            // Làm sạch phần dịch đoạn văn tiếng Việt của cụm tiếp theo nếu lỡ dính vào cuối explanation
            if ($qNum >= 131 && isset($explanations[$qNum]) && is_string($explanations[$qNum])) {
                $cleanedExp = preg_replace('/\R(?:Questions?|Câu|Đoạn)\s+\d{3}\s*(?:[\-\–\—~]|to|through|and|&)\s*\d{3}\b.*$/isu', '', $explanations[$qNum]);
                if (is_string($cleanedExp)) {
                    $explanations[$qNum] = trim($cleanedExp);
                }
            }

            // Đối chiếu chéo: nếu explanation có dòng chốt "Đáp án đúng: X" / "Chọn ( X)", bắt buộc correct = X
            $expText = (string) ($explanations[$qNum] ?? $q['explanation'] ?? '');
            if ($expText !== '') {
                if (preg_match('/(?:→|➡)?\s*(?:Đáp\s*án(?:\s*đúng)?|Answer|Key|Correct)\s*[:\-]\s*\(?\s*([A-D])\s*\)?(?![^\r\n●]{0,30}(?:\bsai\b|\bwrong\b|\bloại\b))/iu', $expText, $em)) {
                    $answers[$qNum] = strtoupper($em[1]);
                } elseif (preg_match('/(?:→|➡)?\s*Chọn(?:\s*đáp\s*án)?\s*[:\-]?\s*\(?\s*([A-D])\s*\)?(?![^\r\n●]{0,30}(?:\bsai\b|\bwrong\b|\bloại\b))/iu', $expText, $em)) {
                    $answers[$qNum] = strtoupper($em[1]);
                } elseif (empty($answers[$qNum]) && preg_match('/(?:^|\R)\s*\(?\s*([A-D])\s*\)?\s*(?=\R|$)/u', $expText, $em)) {
                    $answers[$qNum] = strtoupper($em[1]);
                } elseif (empty($answers[$qNum]) && preg_match('/(?:^|\R)\s*([A-D])\s+(?=[^\r\n]*\?)/u', $expText, $em)) {
                    $answers[$qNum] = strtoupper($em[1]);
                } elseif (empty($answers[$qNum]) && preg_match('/(?:\([D]\)|\?)\s+[^\r\n]*?\s+([A-D])\s*$/u', $expText, $em)) {
                    $answers[$qNum] = strtoupper($em[1]);
                }
            }

            if (empty($answers[$qNum]) && ! empty($q['correct_answer'])) {
                $answers[$qNum] = strtoupper(trim((string) $q['correct_answer']));
            }
        }

        foreach ($parsedQuestions as $idx => $q) {
            $gKey = (string) ($q['group_key'] ?? '');
            if ($gKey !== '' && isset($groupStimuli[$gKey])) {
                $parsedQuestions[$idx]['stimulus_text'] = $groupStimuli[$gKey];
            }
        }

        $parsedQuestions = $this->splitOversizedPart7Questions($parsedQuestions);

        // Chống rơi câu đơn Part 7 (147..200): không cho phép bất kỳ câu Part 7 nào đứng đơn lẻ 1 câu
        $parsedQuestions = $this->mergeOrphanPart7Questions($parsedQuestions);

        $answerData['answers'] = $answers;
        $answerData['explanations'] = $explanations;

        return $parsedQuestions;
    }

    /**
     * Splits oversized Part 7 groups into balanced passage groups of no more than five questions.
     *
     * @param  list<array<string, mixed>>  $parsedQuestions
     * @return list<array<string, mixed>>
     */
    private function splitOversizedPart7Questions(array $parsedQuestions): array
    {
        $indicesByGroup = [];
        foreach ($parsedQuestions as $index => $question) {
            if ((int) ($question['question_number'] ?? 0) < 147) {
                continue;
            }

            $groupKey = (string) ($question['group_key'] ?? '');
            if ($groupKey === '') {
                continue;
            }
            $indicesByGroup[$groupKey][] = $index;
        }

        foreach ($indicesByGroup as $indices) {
            if (count($indices) <= 5) {
                continue;
            }

            usort($indices, static fn (int $left, int $right): int => ((int) ($parsedQuestions[$left]['question_number'] ?? 0)) <=> ((int) ($parsedQuestions[$right]['question_number'] ?? 0))
            );
            $groupCount = (int) ceil(count($indices) / 5);
            $baseSize = intdiv(count($indices), $groupCount);
            $remainder = count($indices) % $groupCount;
            $offset = 0;

            for ($groupIndex = 0; $groupIndex < $groupCount; $groupIndex++) {
                $groupSize = $baseSize + ($groupIndex < $remainder ? 1 : 0);
                $groupIndices = array_slice($indices, $offset, $groupSize);
                $offset += $groupSize;
                $firstSeq = (int) ($parsedQuestions[$groupIndices[0]]['question_number'] ?? 0);
                $lastSeq = (int) ($parsedQuestions[$groupIndices[count($groupIndices) - 1]]['question_number'] ?? $firstSeq);
                $groupKey = "R_P7_{$firstSeq}_{$lastSeq}";
                $groupTitle = "Questions {$firstSeq}-{$lastSeq}";

                foreach ($groupIndices as $questionIndex) {
                    $parsedQuestions[$questionIndex]['group_key'] = $groupKey;
                    $parsedQuestions[$questionIndex]['group_title'] = $groupTitle;
                }
            }
        }

        return $parsedQuestions;
    }

    /**
     * Đảm bảo không có câu Part 7 (147..200) nào đứng đơn lẻ 1 câu / 1 cụm.
     *
     * @param  list<array<string, mixed>>  $parsedQuestions
     * @return list<array<string, mixed>>
     */
    private function mergeOrphanPart7Questions(array $parsedQuestions): array
    {
        $p7Clusters = [];
        $p7Order = [];

        foreach ($parsedQuestions as $idx => $q) {
            $qNum = (int) ($q['question_number'] ?? 0);
            $part = strtoupper((string) ($q['part_code'] ?? ''));
            if ($part !== 'PART7' && ($qNum < 147 || $qNum > 200)) {
                continue;
            }
            $parsedQuestions[$idx]['part_code'] = 'PART7';
            $gKey = trim((string) ($q['group_key'] ?? ''));
            if ($gKey === '') {
                $gKey = '__orphan_p7_'.$qNum;
                $parsedQuestions[$idx]['group_key'] = $gKey;
            }
            if (! isset($p7Clusters[$gKey])) {
                $p7Clusters[$gKey] = [
                    'key' => $gKey,
                    'min_seq' => $qNum,
                    'max_seq' => $qNum,
                    'indices' => [],
                    'stimulus' => $this->sanitizeReadingStimulus((string) ($q['stimulus_text'] ?? '')),
                    'group_title' => trim((string) ($q['group_title'] ?? '')),
                    'merged' => false,
                ];
                $p7Order[] = $gKey;
            }
            $p7Clusters[$gKey]['min_seq'] = min($p7Clusters[$gKey]['min_seq'], $qNum);
            $p7Clusters[$gKey]['max_seq'] = max($p7Clusters[$gKey]['max_seq'], $qNum);
            $p7Clusters[$gKey]['indices'][] = $idx;
        }

        if (count($p7Order) <= 1) {
            foreach ($p7Clusters as $cluster) {
                $newKey = 'R_'.$cluster['min_seq'].'_'.$cluster['max_seq'];
                $existingTitle = (string) ($cluster['group_title'] ?? '');
                $newTitle = preg_match('/\b\d+\s*[-–]\s*\d+\b/', $existingTitle)
                    ? $existingTitle
                    : 'Questions '.$cluster['min_seq'].'-'.$cluster['max_seq'];
                foreach ($cluster['indices'] as $qIdx) {
                    $parsedQuestions[$qIdx]['group_key'] = $newKey;
                    $parsedQuestions[$qIdx]['group_title'] = $newTitle;
                }
            }

            return $parsedQuestions;
        }

        // Gộp cụm Part 7 chỉ có 1 câu vào cụm liền kề (ưu tiên cụm trước nếu tổng <= 5, hoặc cụm sau nếu tổng <= 5)
        $mergedList = array_values($p7Clusters);
        $i = 0;
        while ($i < count($mergedList)) {
            $hasExplicitMultiRange = preg_match('/\b(\d+)\s*[-–]\s*(\d+)\b/', (string) ($mergedList[$i]['group_title'] ?? ''), $rm) === 1
                && (int) $rm[2] > (int) $rm[1];
            if (count($mergedList[$i]['indices']) === 1 && ! $hasExplicitMultiRange) {
                $targetIdx = null;
                $canMergeBefore = $i > 0
                    && count($mergedList[$i - 1]['indices']) + 1 <= 5
                    && $this->canMergePart7Stimuli($mergedList[$i - 1]['stimulus'], $mergedList[$i]['stimulus']);
                $canMergeAfter = $i + 1 < count($mergedList)
                    && count($mergedList[$i + 1]['indices']) + 1 <= 5
                    && $this->canMergePart7Stimuli($mergedList[$i + 1]['stimulus'], $mergedList[$i]['stimulus']);
                if ($canMergeBefore) {
                    $targetIdx = $i - 1;
                } elseif ($canMergeAfter) {
                    $targetIdx = $i + 1;
                }

                if ($targetIdx !== null) {
                    $orphan = $mergedList[$i];
                    $mergedList[$targetIdx]['indices'] = array_merge($mergedList[$targetIdx]['indices'], $orphan['indices']);
                    $mergedList[$targetIdx]['min_seq'] = min($mergedList[$targetIdx]['min_seq'], $orphan['min_seq']);
                    $mergedList[$targetIdx]['max_seq'] = max($mergedList[$targetIdx]['max_seq'], $orphan['max_seq']);
                    if ($orphan['stimulus'] !== '' && ! str_contains($mergedList[$targetIdx]['stimulus'], $orphan['stimulus'])) {
                        $mergedList[$targetIdx]['stimulus'] = $mergedList[$targetIdx]['stimulus'] === ''
                            ? $orphan['stimulus']
                            : ($mergedList[$targetIdx]['stimulus']."\n".$orphan['stimulus']);
                    }
                    $mergedList[$targetIdx]['merged'] = true;
                    array_splice($mergedList, $i, 1);
                    $i = max(0, $targetIdx);

                    continue;
                }
            }
            $i++;
        }

        foreach ($mergedList as $cluster) {
            $newKey = 'R_'.$cluster['min_seq'].'_'.$cluster['max_seq'];
            $existingTitle = (string) ($cluster['group_title'] ?? '');
            $newTitle = (! empty($cluster['merged']) || ! preg_match('/\b\d+\s*[-–]\s*\d+\b/', $existingTitle))
                ? 'Questions '.$cluster['min_seq'].'-'.$cluster['max_seq']
                : $existingTitle;
            foreach ($cluster['indices'] as $qIdx) {
                $parsedQuestions[$qIdx]['group_key'] = $newKey;
                $parsedQuestions[$qIdx]['group_title'] = $newTitle;
                if ($cluster['stimulus'] !== '') {
                    $parsedQuestions[$qIdx]['stimulus_text'] = $cluster['stimulus'];
                }
            }
        }

        return $parsedQuestions;
    }

    private function sanitizeReadingStimulus(string $stimulus): string
    {
        $stimulus = trim(str_replace("\r\n", "\n", $stimulus));
        if ($stimulus === '') {
            return '';
        }

        $blocks = preg_split('/\n{2,}|\r{2,}/u', $stimulus) ?: [];
        $kept = [];
        foreach ($blocks as $block) {
            $block = trim($block);
            if ($block === '') {
                continue;
            }

            if (stripos($block, '<img') !== false || stripos($block, '<table') !== false) {
                foreach (preg_split('/\R/u', $block) ?: [] as $htmlLine) {
                    $htmlLine = trim($htmlLine);
                    if ($htmlLine === '') {
                        continue;
                    }
                    if (stripos($htmlLine, '<table') !== false) {
                        if (! in_array($htmlLine, $kept, true)) {
                            $kept[] = $htmlLine;
                        }

                        continue;
                    }
                    if (stripos($htmlLine, '<img') !== false) {
                        preg_match_all('/<img\b[^>]*src=["\'][^"\']+["\'][^>]*>/iu', $htmlLine, $imgMatches);
                        foreach (array_unique(array_map('trim', $imgMatches[0])) as $imgTag) {
                            $imgHtml = str_contains($htmlLine, 'toeic-context-image')
                                ? $htmlLine
                                : '<div class="toeic-context-image my-2">'.$imgTag.'</div>';
                            if (! in_array($imgHtml, $kept, true)) {
                                $kept[] = $imgHtml;
                            }
                        }

                        continue;
                    }
                    $plainHtmlLine = trim(strip_tags($htmlLine));
                    if ($plainHtmlLine !== '' && ! $this->looksLikeVietnameseText($plainHtmlLine) && ! in_array($plainHtmlLine, $kept, true)) {
                        $kept[] = $plainHtmlLine;
                    }
                }

                continue;
            }

            foreach (preg_split('/\R/u', strip_tags($block)) ?: [] as $plainLine) {
                $plain = trim($plainLine);
                if ($plain === '' || $this->looksLikeVietnameseText($plain)) {
                    continue;
                }

                if (! in_array($plain, $kept, true)) {
                    $kept[] = $plain;
                }
            }
        }

        return implode("\n", $kept);
    }

    private function looksLikeVietnameseText(string $text): bool
    {
        if (preg_match('/[ăâđêôơưàáảãạằắẳẵặầấẩẫậèéẻẽẹềếểễệìíỉĩịòóỏõọồốổỗộờớởỡợùúủũụừứửữựỳýỷỹỵ]/iu', $text) === 1) {
            return true;
        }

        return preg_match('/\b(?:người nhận|trở lại|cuối tháng|hợp đồng|dịch nghĩa|bản dịch|nghĩa là|theo như|được gửi|nhận xét|lịch trình)\b/iu', $text) === 1;
    }

    private function canMergePart7Stimuli(string $targetStimulus, string $orphanStimulus): bool
    {
        $targetStimulus = trim($targetStimulus);
        $orphanStimulus = trim($orphanStimulus);

        return $targetStimulus === ''
            || $orphanStimulus === ''
            || $targetStimulus === $orphanStimulus
            || str_contains($targetStimulus, $orphanStimulus)
            || str_contains($orphanStimulus, $targetStimulus);
    }
}
