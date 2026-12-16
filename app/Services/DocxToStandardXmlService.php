<?php

declare(strict_types=1);

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use ZipArchive;

class DocxToStandardXmlService
{
    public const CACHE_PREFIX = 'import_staging_';

    public const CACHE_TTL_SECONDS = 7200;

    /**
     * Bộ khung Directions chuẩn ETS (dùng làm fallback khi file Word/PDF thiếu hoặc là trang scan).
     */
    public const DEFAULT_PART_DIRECTIONS = [
        'PART1' => 'Directions: For each question in this part, you will hear four statements about a picture in your test book. When you hear the statements, you must select the one statement that best describes what you see in the picture. Then find the number of the question on your answer sheet and mark your answer. The statements will not be printed in your test book and will be spoken only one time.',
        'PART2' => 'Directions: You will hear a question or statement and three responses spoken in English. They will not be printed in your test book and will be spoken only one time. Select the best response to the question or statement and mark the letter (A), (B), or (C) on your answer sheet.',
        'PART3' => 'Directions: You will hear some conversations between two or more people. You will be asked to answer three questions about what the speakers say in each conversation. Select the best response to each question and mark the letter (A), (B), (C), or (D) on your answer sheet. The conversations will not be printed in your test book and will be spoken only one time.',
        'PART4' => 'Directions: You will hear some talks given by a single speaker. You will be asked to answer three questions about what the speaker says in each talk. Select the best response to each question and mark the letter (A), (B), (C), or (D) on your answer sheet. The talks will not be printed in your test book and will be spoken only one time.',
    ];

    public function __construct(
        protected WordQuestionImportService $wordParser
    ) {}

    /**
     * Phân tích file .docx theo thuật toán thuần (DOM + Regex, không gọi LLM),
     * trích xuất ảnh vào storage/app/public/staging/import_{batch_id}/,
     * chuyển đổi sang cấu trúc QuestionSet chuẩn StudyPrep và lưu vào Cache 2 giờ.
     *
     * @return array<string, mixed>
     */
    public function stageDocxImport(
        UploadedFile $file,
        string $importScope = 'AUTO',
        ?int $targetTestId = null,
        string $publishStatus = 'ACTIVE'
    ): array {
        $batchId = date('Ymd_His').'_'.Str::lower(Str::random(6));
        $extracted = $this->extractSequentialDocxContent($file->getRealPath(), $batchId);
        $cleanLines = $this->stripWebUiNoiseLines($extracted['parser_lines']);

        $effectiveScope = strtoupper(trim($importScope)) ?: 'AUTO';
        if ($effectiveScope === 'AUTO' && $this->isReadingContext($file->getClientOriginalName(), $cleanLines)) {
            $effectiveScope = 'READING';
        }

        $parsedQuestions = $this->wordParser->parseLines($cleanLines, $effectiveScope);
        if (empty($parsedQuestions)) {
            $parsedQuestions = $this->wordParser->parseFreeformLines($cleanLines, $effectiveScope);
        }

        // Ép chuẩn 3 Part Reading (101-130 -> PART5, 131-146 -> PART6, 147-200 -> PART7) & gom nhóm Part 6 mỗi 4 câu
        if ($effectiveScope === 'READING' || ($effectiveScope === 'AUTO' && $this->hasReadingNumberRange($parsedQuestions))) {
            $parsedQuestions = $this->enforceReadingPartsAndGrouping($parsedQuestions);
        }

        // Áp dụng nhận diện đáp án in đậm <w:b/> nếu câu chưa có đáp án đúng rõ ràng
        $boldHints = $extracted['bold_option_hints'];
        foreach ($parsedQuestions as $idx => $q) {
            if (! empty($boldHints)) {
                $qNorm = $this->normalizeText((string) ($q['content'] ?? ''));
                foreach ($boldHints as $hint) {
                    if ($hint['question_norm'] !== '' && str_contains($qNorm, $hint['question_norm'])) {
                        $parsedQuestions[$idx]['correct'] = $hint['label'];
                        break;
                    }
                }
            }
        }

        $sets = $this->buildStandardSets($parsedQuestions, $extracted['blocks']);
        $sets = $this->validateSets($sets);
        $summary = $this->summarizeSets($sets);
        $partCodesInBatch = collect($sets)->pluck('part')->unique()->values()->all();
        $partDirections = $this->extractPartDirectionsFromLines($cleanLines, $partCodesInBatch);

        $payload = [
            'batch_id' => $batchId,
            'file_name' => $file->getClientOriginalName(),
            'import_scope' => strtoupper(trim($importScope)) ?: 'AUTO',
            'target_test_id' => $targetTestId,
            'publish_status' => strtoupper($publishStatus) === 'DRAFT' ? 'DRAFT' : 'ACTIVE',
            'staging_dir' => 'storage/staging/import_'.$batchId,
            'created_at' => now()->toIso8601String(),
            'expires_at' => now()->addSeconds(self::CACHE_TTL_SECONDS)->timestamp,
            'sets' => $sets,
            'part_directions' => $partDirections,
            'summary' => $summary,
        ];

        $this->saveStagingPayload($batchId, $payload);

        return $payload;
    }

    /**
     * Lưu dữ liệu staging vào file JSON trong thư mục tạm của batch (không phụ thuộc bảng cache trong DB).
     *
     * @param  array<string, mixed>  $payload
     */
    public function saveStagingPayload(string $batchId, array $payload): void
    {
        $this->pruneStaleStagingDirectories();

        $dir = storage_path('app/public/staging/import_'.$batchId);
        if (! File::isDirectory($dir)) {
            File::makeDirectory($dir, 0755, true, true);
        }

        File::put(
            $dir.DIRECTORY_SEPARATOR.'staging.json',
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) ?: '{}'
        );
    }

    /**
     * Dọn dẹp các thư mục staging cũ quá 24 giờ để tránh tích tụ file tạm.
     */
    private function pruneStaleStagingDirectories(int $maxAgeSeconds = 86400): void
    {
        $root = storage_path('app/public/staging');
        if (! File::isDirectory($root)) {
            return;
        }

        $cutoff = time() - $maxAgeSeconds;
        foreach (File::directories($root) as $subDir) {
            $name = basename($subDir);
            if (! str_starts_with($name, 'import_') || str_contains($name, '20261129_005525')) {
                continue;
            }
            $mtime = @filemtime($subDir) ?: time();
            if ($mtime < $cutoff) {
                File::deleteDirectory($subDir);
            }
        }
    }

    /**
     * Đọc dữ liệu staging của batch (kiểm tra hạn 2 giờ).
     *
     * @return array<string, mixed>|null
     */
    public function getStagingPayload(string $batchId): ?array
    {
        $safeBatchId = preg_replace('/[^A-Za-z0-9_\-]/', '', $batchId);
        if ($safeBatchId === '' || $safeBatchId !== $batchId) {
            return null;
        }

        $filePath = storage_path('app/public/staging/import_'.$safeBatchId.'/staging.json');
        if (! File::isFile($filePath)) {
            return null;
        }

        $decoded = json_decode((string) File::get($filePath), true);
        if (! is_array($decoded)) {
            return null;
        }

        $expiresAt = (int) ($decoded['expires_at'] ?? 0);
        if ($expiresAt > 0 && time() > $expiresAt) {
            $this->cleanupStagingDirectory($safeBatchId);

            return null;
        }

        return $decoded;
    }

    /**
     * Xóa dữ liệu staging của batch sau khi duyệt lưu hoặc hủy.
     */
    public function forgetStagingPayload(string $batchId): void
    {
        $this->cleanupStagingDirectory($batchId);
    }

    /**
     * Đọc tuần tự <w:p> và <w:tbl> trong word/document.xml, giải nén ảnh từ word/media/
     * vào storage/app/public/staging/import_{batch_id}/.
     *
     * @return array{
     *     parser_lines: list<string>,
     *     blocks: list<array{type: string, text: string, rows?: list<list<string>>, images: list<string>}>,
     *     bold_option_hints: list<array{question_norm: string, label: string}>
     * }
     */
    public function extractSequentialDocxContent(string $filePath, string $batchId): array
    {
        $zip = new ZipArchive;
        if ($zip->open($filePath) !== true) {
            return ['parser_lines' => [], 'blocks' => [], 'bold_option_hints' => []];
        }

        $relMap = [];
        $relsXml = $zip->getFromName('word/_rels/document.xml.rels');
        if (is_string($relsXml) && $relsXml !== '') {
            $relsDom = new DOMDocument;
            @$relsDom->loadXML($relsXml);
            $stagingRelDir = 'staging/import_'.$batchId;
            $stagingDiskDir = storage_path('app/public/'.$stagingRelDir);

            foreach ($relsDom->getElementsByTagName('Relationship') as $relNode) {
                if (! $relNode instanceof DOMElement) {
                    continue;
                }
                $rId = $relNode->getAttribute('Id');
                $target = $relNode->getAttribute('Target');
                if ($rId === '' || ! str_contains(strtolower($target), 'media/')) {
                    continue;
                }

                $zipMediaPath = 'word/'.ltrim(str_replace('\\', '/', $target), '/');
                $mediaBinary = $zip->getFromName($zipMediaPath);
                if (! is_string($mediaBinary) || $mediaBinary === '') {
                    continue;
                }

                $ext = strtolower(pathinfo($zipMediaPath, PATHINFO_EXTENSION));
                if (! in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp'], true)) {
                    continue;
                }

                if (! File::isDirectory($stagingDiskDir)) {
                    File::makeDirectory($stagingDiskDir, 0755, true, true);
                }

                $fileName = basename($zipMediaPath);
                File::put($stagingDiskDir.DIRECTORY_SEPARATOR.$fileName, $mediaBinary);
                $relMap[$rId] = 'storage/'.$stagingRelDir.'/'.$fileName;
            }
        }

        $xmlContent = $zip->getFromName('word/document.xml');
        $zip->close();

        if (! is_string($xmlContent) || $xmlContent === '') {
            return ['parser_lines' => [], 'blocks' => [], 'bold_option_hints' => []];
        }

        $dom = new DOMDocument;
        @$dom->loadXML($xmlContent);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $xpath->registerNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');
        $xpath->registerNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $xpath->registerNamespace('v', 'urn:schemas-microsoft-com:vml');

        $extractImagesFromNode = static function (\DOMNode $node) use ($xpath, $relMap): array {
            $found = [];
            foreach ($xpath->query('.//a:blip/@r:embed', $node) as $attr) {
                $rId = $attr->nodeValue;
                if ($rId && isset($relMap[$rId])) {
                    $found[] = $relMap[$rId];
                }
            }
            foreach ($xpath->query('.//v:imagedata/@r:id', $node) as $attr) {
                $rId = $attr->nodeValue;
                if ($rId && isset($relMap[$rId])) {
                    $found[] = $relMap[$rId];
                }
            }

            return array_values(array_unique($found));
        };

        $extractParagraphTextAndBold = static function (\DOMNode $pNode) use ($xpath): array {
            $fullText = '';
            $boldSegments = [];

            foreach ($xpath->query('.//w:r', $pNode) as $run) {
                $runText = '';
                foreach ($xpath->query('./w:t | ./w:tab | ./w:br', $run) as $tNode) {
                    $runText .= match ($tNode->localName) {
                        'tab' => ' ',
                        'br' => "\n",
                        default => $tNode->textContent,
                    };
                }
                if ($runText === '') {
                    continue;
                }
                $fullText .= $runText;

                $isBold = $xpath->query('./w:rPr/w:b[not(@w:val="0") and not(@w:val="false")]', $run)->length > 0;
                if ($isBold) {
                    $boldSegments[] = trim($runText);
                }
            }

            return [
                'text' => trim($fullText),
                'bold_segments' => array_values(array_filter($boldSegments, static fn (string $s): bool => $s !== '')),
            ];
        };

        $parserLines = [];
        $blocks = [];
        $boldOptionHints = [];
        $lastQuestionNorm = '';

        $bodyNodes = $xpath->query('/w:document/w:body/*');
        if ($bodyNodes->length === 0) {
            return ['parser_lines' => [], 'blocks' => [], 'bold_option_hints' => []];
        }

        $orderedNodes = [];
        foreach ($bodyNodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            if ($node->localName === 'sdt') {
                foreach ($xpath->query('./w:sdtContent/*', $node) as $innerNode) {
                    if ($innerNode instanceof DOMElement) {
                        $orderedNodes[] = $innerNode;
                    }
                }
            } else {
                $orderedNodes[] = $node;
            }
        }

        foreach ($orderedNodes as $node) {

            if ($node->localName === 'p') {
                $pData = $extractParagraphTextAndBold($node);
                $images = $extractImagesFromNode($node);
                $text = $pData['text'];

                foreach ($images as $imgUrl) {
                    $parserLines[] = '[IMAGE_URL: '.$imgUrl.']';
                }

                if ($text !== '') {
                    foreach (preg_split('/\R/u', $text) ?: [] as $subLine) {
                        $trimmed = trim($subLine);
                        if ($trimmed === '') {
                            continue;
                        }
                        $parserLines[] = $trimmed;

                        if (preg_match('/^(?:Question|Câu|Q)?\s*\d{1,3}\s*[:\.\)]\s*(.+)$/iu', $trimmed, $qm)) {
                            $lastQuestionNorm = $this->normalizeText($qm[1]);
                        }
                    }

                    // Phát hiện đáp án in đậm dạng "(B) ..." hoặc "B. ..." khi không phải cả dòng đều in đậm
                    foreach ($pData['bold_segments'] as $bSeg) {
                        if (preg_match('/^\(?([A-D])[\.\)\:]\s*/iu', $bSeg, $bm) && mb_strlen($bSeg) < mb_strlen($text)) {
                            $boldOptionHints[] = [
                                'question_norm' => $lastQuestionNorm,
                                'label' => strtoupper($bm[1]),
                            ];
                        }
                    }
                }

                if ($text !== '' || ! empty($images)) {
                    $blocks[] = [
                        'type' => 'paragraph',
                        'text' => $text,
                        'images' => $images,
                    ];
                }
            } elseif ($node->localName === 'tbl') {
                $tableRows = [];
                $tableImages = [];
                $pendingTableTextLines = [];

                foreach ($xpath->query('./w:tr', $node) as $rowNode) {
                    $rowCellsText = [];
                    $rowCellsImages = [];

                    foreach ($xpath->query('./w:tc', $rowNode) as $cellNode) {
                        $cellLines = [];
                        foreach ($xpath->query('.//w:p', $cellNode) as $cellP) {
                            $pData = $extractParagraphTextAndBold($cellP);
                            if ($pData['text'] !== '') {
                                $cellLines[] = $pData['text'];
                            }
                        }
                        $cellImgs = $extractImagesFromNode($cellNode);
                        $cellText = trim(implode("\n", $cellLines));
                        $rowCellsText[] = $cellText;
                        $rowCellsImages[] = $cellImgs;
                        foreach ($cellImgs as $ci) {
                            $tableImages[] = $ci;
                        }
                    }

                    $tableRows[] = $rowCellsText;

                    // Kiểm tra bảng 2 cột chỉ chứa ảnh (Speaking Task 2 / Writing Task 1)
                    $allCellsEmptyText = count(array_filter($rowCellsText, static fn (string $t): bool => $t !== '')) === 0;
                    $flattenedImgs = [];
                    foreach ($rowCellsImages as $cImgs) {
                        foreach ($cImgs as $ci) {
                            $flattenedImgs[] = $ci;
                        }
                    }

                    if ($allCellsEmptyText && ! empty($flattenedImgs)) {
                        foreach ($flattenedImgs as $img) {
                            $parserLines[] = '[SPLIT_IMAGE_CELL]';
                            $parserLines[] = '[IMAGE_URL: '.$img.']';
                        }
                    } else {
                        foreach ($flattenedImgs as $img) {
                            $parserLines[] = '[IMAGE_URL: '.$img.']';
                        }
                        $nonEmptyCells = array_values(array_filter($rowCellsText, static fn (string $t): bool => trim($t) !== ''));
                        if (! empty($nonEmptyCells)) {
                            $pendingTableTextLines[] = array_map(
                                static fn (string $c): string => preg_replace('/\s+/u', ' ', $c) ?? $c,
                                $nonEmptyCells
                            );
                        }
                    }
                }

                // Nếu là bảng dữ liệu >= 2 hàng và >= 2 cột (không phải bảng câu hỏi), xuất dạng Markdown Table chuẩn
                $isDataTable = count($pendingTableTextLines) >= 2
                    && count($pendingTableTextLines[0]) >= 2
                    && preg_match('/^(?:STT|Question\s+\d|\d{1,3}\.|\(A\))/iu', $pendingTableTextLines[0][0] ?? '') !== 1;
                if ($isDataTable) {
                    $colCount = count($pendingTableTextLines[0]);
                    foreach ($pendingTableTextLines as $rIdx => $cells) {
                        $parserLines[] = '| '.implode(' | ', $cells).' |';
                        if ($rIdx === 0) {
                            $parserLines[] = '| '.implode(' | ', array_fill(0, $colCount, '---')).' |';
                        }
                    }
                } else {
                    foreach ($pendingTableTextLines as $cells) {
                        $parserLines[] = implode(' | ', $cells);
                    }
                }

                if (! empty($tableRows) || ! empty($tableImages)) {
                    $blocks[] = [
                        'type' => 'table',
                        'text' => implode("\n", array_map(static fn (array $r): string => implode(' | ', array_filter($r)), $tableRows)),
                        'rows' => $tableRows,
                        'images' => array_values(array_unique($tableImages)),
                    ];
                }
            }
        }

        return [
            'parser_lines' => $parserLines,
            'blocks' => $blocks,
            'bold_option_hints' => $boldOptionHints,
        ];
    }

    /**
     * Gom danh sách câu hỏi đã parse thành các QuestionSet chuẩn hóa,
     * đồng thời gán block gốc (raw_source) cho giao diện đối chiếu 2 cột.
     *
     * @param  list<array<string, mixed>>  $flatQuestions
     * @param  list<array<string, mixed>>  $rawBlocks
     * @return list<array<string, mixed>>
     */
    public function buildStandardSets(array $flatQuestions, array $rawBlocks = []): array
    {
        $sets = [];
        $groupKeyMap = [];

        foreach ($flatQuestions as $idx => $q) {
            $partCode = strtoupper((string) ($q['part_code'] ?? 'PART5'));
            $seqNum = (int) ($q['question_number'] ?? ($idx + 1));
            $rawGroupKey = trim((string) ($q['group_key'] ?? ''));

            if ($partCode === 'PART6' && $seqNum >= 131 && $seqNum <= 146) {
                $blockIdx = intdiv($seqNum - 131, 4);
                $gStart = 131 + ($blockIdx * 4);
                $gEnd = min(146, $gStart + 3);
                $rawGroupKey = "R_{$gStart}_{$gEnd}";
                $q['group_title'] = "Questions {$gStart}-{$gEnd}";
            }

            $isGrouped = in_array($partCode, ['PART3', 'PART4', 'PART6', 'PART7', 'SPK_T3', 'SPK_T4'], true);

            if ($isGrouped && $rawGroupKey !== '') {
                $setKey = $partCode.'_'.$rawGroupKey;
            } elseif ($isGrouped && (! empty($q['stimulus_text']) || ! empty($q['audio_transcript']))) {
                $setKey = $partCode.'_'.md5((string) ($q['stimulus_text'] ?? '').'|'.(string) ($q['audio_transcript'] ?? ''));
            } else {
                $setKey = 'single_'.$idx;
            }

            $qMediaUrl = $q['image_url'] ?? null;
            $qTranscript = $this->cleanSpeechTranscript((string) ($q['audio_transcript'] ?? ''), $partCode, $q);

            if (! isset($groupKeyMap[$setKey])) {
                $groupKeyMap[$setKey] = count($sets);
                $sets[] = [
                    'set_key' => $setKey,
                    'part' => $partCode,
                    'title' => $q['group_title'] ?? ('Cụm '.$partCode.' #'.(count($sets) + 1)),
                    'media_url' => $qMediaUrl,
                    'audio_url' => $q['audio_url'] ?? null,
                    'transcript' => $qTranscript,
                    'stimulus' => $q['stimulus_text'] ?? null,
                    'raw_source' => '',
                    'raw_images' => $qMediaUrl ? [$qMediaUrl] : [],
                    'questions' => [],
                    'errors' => [],
                ];
            } else {
                $setIdx = $groupKeyMap[$setKey];
                $newStim = trim((string) ($q['stimulus_text'] ?? ''));
                $oldStim = trim((string) ($sets[$setIdx]['stimulus'] ?? ''));
                if ($newStim !== '' && $newStim !== $oldStim && ! str_contains($oldStim, $newStim)) {
                    $hasMediaNew = str_contains($newStim, '<img') || str_contains($newStim, '<table');
                    $hasMediaOld = str_contains($oldStim, '<img') || str_contains($oldStim, '<table');
                    if ($oldStim === '') {
                        $sets[$setIdx]['stimulus'] = $newStim;
                    } elseif ($hasMediaNew && ! $hasMediaOld) {
                        $sets[$setIdx]['stimulus'] = $oldStim."\n".$newStim;
                    } elseif (mb_strlen($newStim) > mb_strlen($oldStim)) {
                        $sets[$setIdx]['stimulus'] = $hasMediaOld ? ($newStim."\n".$oldStim) : $newStim;
                    }
                }
                if (empty($sets[$setIdx]['media_url']) && ! empty($qMediaUrl)) {
                    $sets[$setIdx]['media_url'] = $qMediaUrl;
                }
                if (! empty($qMediaUrl) && ! in_array($qMediaUrl, $sets[$setIdx]['raw_images'], true)) {
                    $sets[$setIdx]['raw_images'][] = $qMediaUrl;
                }
            }

            $setIdx = $groupKeyMap[$setKey];
            $options = is_array($q['options'] ?? null) ? $q['options'] : [];
            $hasExplicitSourceSeq = array_key_exists('source_seq', $q);
            $sourceSeq = $hasExplicitSourceSeq
                ? ($q['source_seq'] !== null ? (int) $q['source_seq'] : null)
                : (isset($q['question_number']) && (int) $q['question_number'] > 0 ? (int) $q['question_number'] : null);
            $seq = $sourceSeq !== null && $sourceSeq > 0 ? $sourceSeq : (int) ($q['question_number'] ?? ($idx + 1));
            $qContent = $partCode === 'PART1' ? '' : trim((string) ($q['content'] ?? ''));
            if ($partCode === 'PART6' && $qContent === '') {
                $qContent = "Blank {$seq} (Complete the text)";
            }

            $sets[$setIdx]['questions'][] = [
                'internal_id' => 'q_'.($idx + 1),
                'source_seq' => $sourceSeq,
                'seq' => $seq,
                'suggested_seq' => null,
                'content' => $qContent,
                'options' => $options,
                'correct' => $q['correct'] ?? null,
                'explanation' => $q['explanation'] ?? null,
                'media_url' => $qMediaUrl,
                'difficulty' => strtoupper((string) ($q['difficulty'] ?? 'UNSET')),
                'errors' => [],
            ];
        }

        // Sắp xếp câu hỏi con tăng dần theo seq nếu tất cả đều có source_seq duy nhất; nếu thiếu/trùng số thì giữ nguyên thứ tự tài liệu
        foreach ($sets as $i => $set) {
            $qs = $set['questions'] ?? [];
            $seqList = array_map(static fn (array $sq): int => (int) ($sq['source_seq'] ?? 0), $qs);
            $allHavePositiveSeq = ! empty($seqList) && ! in_array(0, $seqList, true);
            $hasUniqueSeqs = count($seqList) === count(array_unique($seqList));
            if ($allHavePositiveSeq && $hasUniqueSeqs) {
                usort($sets[$i]['questions'], static fn (array $a, array $b): int => ((int) ($a['seq'] ?? 0)) <=> ((int) ($b['seq'] ?? 0)));
            }
            if (in_array($sets[$i]['part'] ?? '', ['PART6', 'PART7'], true) && count($sets[$i]['questions']) > 0) {
                $firstSeq = (int) ($sets[$i]['questions'][0]['seq'] ?? 0);
                $lastSeq = (int) ($sets[$i]['questions'][count($sets[$i]['questions']) - 1]['seq'] ?? $firstSeq);
                if ($firstSeq > 0) {
                    if (($sets[$i]['part'] ?? '') === 'PART6' && count($sets[$i]['questions']) !== 4) {
                        $sets[$i]['title'] = $firstSeq === $lastSeq
                            ? "Question {$firstSeq}"
                            : "Questions {$firstSeq}-{$lastSeq}";
                    }
                    if (empty($sets[$i]['group_key'])) {
                        $sets[$i]['group_key'] = "R_{$firstSeq}_{$lastSeq}";
                    }
                    $currentTitle = trim((string) ($sets[$i]['title'] ?? ''));
                    if ($currentTitle === '' || ! preg_match('/\b\d+\s*[-–]\s*\d+\b/', $currentTitle)) {
                        $sets[$i]['title'] = $firstSeq === $lastSeq ? "Question {$firstSeq}" : "Questions {$firstSeq}-{$lastSeq}";
                    }
                }
            }
        }

        $sets = $this->splitOversizedPart7StandardSets($sets);

        // Gộp các cụm Part 7 bị rớt thành 1 câu đơn lẻ vào cụm Part 7 liền kề (tối đa 5 câu/cụm)
        $sets = $this->mergeOrphanPart7StandardSets($sets);

        // Gắn đoạn raw_source tương ứng từ các block gốc của file Word cho cột đối chiếu bên trái
        foreach ($sets as $i => $set) {
            $matchedChunks = [];
            if (! empty($set['stimulus'])) {
                $matchedChunks[] = trim((string) $set['stimulus']);
            }
            if (! empty($set['transcript'])) {
                $matchedChunks[] = 'Transcript: '.trim((string) $set['transcript']);
            }
            foreach ($set['questions'] as $sq) {
                $qLine = 'Question '.$sq['seq'].': '.$sq['content'];
                if (! empty($sq['options'])) {
                    $optLines = [];
                    foreach ($sq['options'] as $k => $v) {
                        if ($v !== null && $v !== '') {
                            $prefix = ($sq['correct'] === $k) ? '*' : '';
                            $optLines[] = "{$prefix}({$k}) {$v}";
                        }
                    }
                    if (! empty($optLines)) {
                        $qLine .= "\n".implode('  ', $optLines);
                    }
                }
                if (! empty($sq['explanation'])) {
                    $qLine .= "\nGiải thích: ".$sq['explanation'];
                }
                $matchedChunks[] = $qLine;
            }

            // Tìm thêm block bảng biểu gốc nếu có từ khóa trùng khớp
            foreach ($rawBlocks as $block) {
                if (($block['type'] ?? '') === 'table' && ! empty($block['text'])) {
                    $firstCell = $this->normalizeText(mb_substr($block['text'], 0, 40));
                    if ($firstCell !== '' && str_contains($this->normalizeText((string) ($set['stimulus'] ?? '')), $firstCell)) {
                        $matchedChunks[] = "[Bảng gốc trong Word]\n".$block['text'];
                        break;
                    }
                }
            }

            $sets[$i]['raw_source'] = implode("\n\n", array_filter($matchedChunks));
        }

        $deduped = $this->deduplicateSetsBySeq($sets);

        return $this->annotateSuggestedSequences($deduped);
    }

    /**
     * Đề xuất số thứ tự phù hợp theo ngữ cảnh cụm/liền kề mà không tự ý ghi đè số gốc.
     *
     * @param  list<array<string, mixed>>  $sets
     * @return list<array<string, mixed>>
     */
    private function annotateSuggestedSequences(array $sets): array
    {
        $seenSeqs = [];
        $runningSeq = 0;

        foreach ($sets as $sIdx => $set) {
            $title = trim((string) ($set['title'] ?? ''));
            $rangeStart = null;
            $rangeEnd = null;
            if (preg_match('/Questions?\s+(\d{1,3})\s*[\-\–\—]\s*(\d{1,3})/iu', $title, $rm) === 1) {
                $rangeStart = (int) $rm[1];
                $rangeEnd = (int) $rm[2];
            }

            foreach ($set['questions'] ?? [] as $qIdx => $q) {
                $sourceSeq = isset($q['source_seq']) && $q['source_seq'] !== null ? (int) $q['source_seq'] : null;
                $currentSeq = (int) ($q['seq'] ?? 0);
                $isDuplicate = $currentSeq > 0 && isset($seenSeqs[$currentSeq]);
                $outOfGroupRange = $rangeStart !== null && $rangeEnd !== null
                    && ($sourceSeq === null || $sourceSeq < $rangeStart || $sourceSeq > $rangeEnd);

                if ($sourceSeq === null || $isDuplicate || $outOfGroupRange) {
                    $candidate = ($rangeStart !== null && $rangeEnd !== null)
                        ? ($rangeStart + $qIdx)
                        : ($runningSeq + 1);
                    while (isset($seenSeqs[$candidate])) {
                        $candidate++;
                    }
                    if ($candidate !== $currentSeq) {
                        $sets[$sIdx]['questions'][$qIdx]['suggested_seq'] = $candidate;
                    }
                }

                if ($currentSeq > 0) {
                    $seenSeqs[$currentSeq] = true;
                    $runningSeq = max($runningSeq, $currentSeq);
                } else {
                    $runningSeq++;
                }
            }
        }

        return $sets;
    }

    /**
     * Splits accidentally combined Part 7 passages into balanced groups of no more than five questions.
     *
     * @param  list<array<string, mixed>>  $sets
     * @return list<array<string, mixed>>
     */
    private function splitOversizedPart7StandardSets(array $sets): array
    {
        $splitSets = [];

        foreach ($sets as $set) {
            $questions = $set['questions'] ?? [];
            $questionCount = count($questions);
            if (($set['part'] ?? '') !== 'PART7' || $questionCount <= 5) {
                $splitSets[] = $set;

                continue;
            }

            $groupCount = (int) ceil($questionCount / 5);
            $baseSize = intdiv($questionCount, $groupCount);
            $remainder = $questionCount % $groupCount;
            $offset = 0;

            for ($groupIndex = 0; $groupIndex < $groupCount; $groupIndex++) {
                $groupSize = $baseSize + ($groupIndex < $remainder ? 1 : 0);
                $groupQuestions = array_slice($questions, $offset, $groupSize);
                $offset += $groupSize;
                $firstSeq = (int) ($groupQuestions[0]['seq'] ?? 0);
                $lastSeq = (int) ($groupQuestions[count($groupQuestions) - 1]['seq'] ?? $firstSeq);
                $group = $set;
                $group['questions'] = $groupQuestions;
                $group['set_key'] = 'PART7_R_'.$firstSeq.'_'.$lastSeq;
                $group['group_key'] = "R_{$firstSeq}_{$lastSeq}";
                $group['title'] = "Questions {$firstSeq}-{$lastSeq}";
                $splitSets[] = $group;
            }
        }

        return $splitSets;
    }

    /**
     * Gộp các cụm PART7 chỉ có 1 câu đơn lẻ vào cụm PART7 liền kề (ưu tiên cụm trước nếu tổng <= 5 câu).
     *
     * @param  list<array<string, mixed>>  $sets
     * @return list<array<string, mixed>>
     */
    private function mergeOrphanPart7StandardSets(array $sets): array
    {
        $total = count($sets);
        if ($total < 2) {
            return $sets;
        }

        $mergedIndices = [];
        for ($i = 0; $i < $total; $i++) {
            if (isset($mergedIndices[$i])) {
                continue;
            }
            $set = $sets[$i];
            $hasExplicitMultiRange = preg_match('/\b(\d+)\s*[-–]\s*(\d+)\b/', (string) ($set['title'] ?? ''), $rm) === 1
                && (int) $rm[2] > (int) $rm[1];
            if (($set['part'] ?? '') !== 'PART7' || count($set['questions'] ?? []) !== 1 || $hasExplicitMultiRange) {
                continue;
            }

            $targetIdx = null;
            for ($p = $i - 1; $p >= 0; $p--) {
                if (
                    ! isset($mergedIndices[$p])
                    && ($sets[$p]['part'] ?? '') === 'PART7'
                    && count($sets[$p]['questions'] ?? []) <= 4
                    && $this->canMergePart7Stimuli($sets[$p], $set)
                ) {
                    $targetIdx = $p;
                    break;
                }
                if (! isset($mergedIndices[$p]) && ($sets[$p]['part'] ?? '') === 'PART7') {
                    break;
                }
            }

            if ($targetIdx === null) {
                for ($n = $i + 1; $n < $total; $n++) {
                    if (
                        ! isset($mergedIndices[$n])
                        && ($sets[$n]['part'] ?? '') === 'PART7'
                        && count($sets[$n]['questions'] ?? []) <= 4
                        && $this->canMergePart7Stimuli($sets[$n], $set)
                    ) {
                        $targetIdx = $n;
                        break;
                    }
                    if (! isset($mergedIndices[$n]) && ($sets[$n]['part'] ?? '') === 'PART7') {
                        break;
                    }
                }
            }

            if ($targetIdx === null) {
                continue;
            }

            $sets[$targetIdx]['questions'] = array_merge($sets[$targetIdx]['questions'], $set['questions']);
            usort($sets[$targetIdx]['questions'], static fn (array $a, array $b): int => ((int) ($a['seq'] ?? 0)) <=> ((int) ($b['seq'] ?? 0)));

            $existingStimulus = trim((string) ($sets[$targetIdx]['stimulus'] ?? ''));
            $orphanStimulus = trim((string) ($set['stimulus'] ?? ''));
            if ($orphanStimulus !== '' && ! str_contains($existingStimulus, $orphanStimulus)) {
                $sets[$targetIdx]['stimulus'] = $existingStimulus === ''
                    ? $orphanStimulus
                    : $existingStimulus."\n\n".$orphanStimulus;
            }

            if (empty($sets[$targetIdx]['media_url']) && ! empty($set['media_url'])) {
                $sets[$targetIdx]['media_url'] = $set['media_url'];
            }

            $firstSeq = (int) ($sets[$targetIdx]['questions'][0]['seq'] ?? 0);
            $lastSeq = (int) ($sets[$targetIdx]['questions'][count($sets[$targetIdx]['questions']) - 1]['seq'] ?? $firstSeq);
            if ($firstSeq > 0) {
                $sets[$targetIdx]['group_key'] = "R_{$firstSeq}_{$lastSeq}";
                $sets[$targetIdx]['title'] = "Questions {$firstSeq}-{$lastSeq}";
            }

            $mergedIndices[$i] = true;
        }

        $result = [];
        foreach ($sets as $idx => $set) {
            if (! isset($mergedIndices[$idx])) {
                $result[] = $set;
            }
        }

        return $result;
    }

    /**
     * Prevents an orphan question from being merged across a distinct passage boundary.
     *
     * @param  array<string, mixed>  $target
     * @param  array<string, mixed>  $orphan
     */
    private function canMergePart7Stimuli(array $target, array $orphan): bool
    {
        $targetStimulus = trim((string) ($target['stimulus'] ?? ''));
        $orphanStimulus = trim((string) ($orphan['stimulus'] ?? ''));

        return $targetStimulus === ''
            || $orphanStimulus === ''
            || $targetStimulus === $orphanStimulus
            || str_contains($targetStimulus, $orphanStimulus)
            || str_contains($orphanStimulus, $targetStimulus);
    }

    /**
     * Khử trùng lặp câu hỏi theo số thứ tự seq trong cùng batch trước khi xuất XML/Staging.
     *
     * @param  list<array<string, mixed>>  $sets
     * @return list<array<string, mixed>>
     */
    private function deduplicateSetsBySeq(array $sets): array
    {
        $seenByKey = [];

        foreach ($sets as $sIdx => $set) {
            $part = strtoupper((string) ($set['part'] ?? 'PART5'));
            $keptQuestions = [];

            foreach ($set['questions'] ?? [] as $q) {
                $seq = (int) ($q['seq'] ?? 0);
                if ($seq <= 0) {
                    $keptQuestions[] = $q;

                    continue;
                }

                $dedupKey = $part.'#'.$seq;
                if (! isset($seenByKey[$dedupKey])) {
                    $seenByKey[$dedupKey] = [
                        'sIdx' => $sIdx,
                        'qIdx' => count($keptQuestions),
                    ];
                    $keptQuestions[] = $q;

                    continue;
                }

                // Chỉ hợp nhất khi nội dung thực sự giống nhau hoặc một trong hai bản đang trống nội dung/phương án (bù answer key).
                // Nếu 2 câu trùng số nhưng nội dung/phương án khác nhau -> giữ cả 2 để Admin kiểm tra trên Review!
                $targetLoc = $seenByKey[$dedupKey];
                $targetSetIdx = $targetLoc['sIdx'];
                $targetQIdx = $targetLoc['qIdx'];
                $existingQ = $targetSetIdx === $sIdx
                    ? $keptQuestions[$targetQIdx]
                    : $sets[$targetSetIdx]['questions'][$targetQIdx];

                $existingContentNorm = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) ($existingQ['content'] ?? ''))));
                $newContentNorm = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) ($q['content'] ?? ''))));
                $existingOpts = is_array($existingQ['options'] ?? null) ? $existingQ['options'] : [];
                $newOpts = is_array($q['options'] ?? null) ? $q['options'] : [];
                $existingOptsCount = count(array_filter($existingOpts, static fn (mixed $v): bool => trim((string) $v) !== ''));
                $newOptsCount = count(array_filter($newOpts, static fn (mixed $v): bool => trim((string) $v) !== ''));

                $isDistinctDuplicateSeq = $existingContentNorm !== ''
                    && $newContentNorm !== ''
                    && $existingContentNorm !== $newContentNorm
                    && $existingOptsCount >= 2
                    && $newOptsCount >= 2;
                if ($isDistinctDuplicateSeq) {
                    $keptQuestions[] = $q;

                    continue;
                }

                foreach ($newOpts as $letter => $optVal) {
                    if (trim((string) ($existingOpts[$letter] ?? '')) === '' && trim((string) $optVal) !== '') {
                        $existingOpts[$letter] = $optVal;
                    }
                }
                $existingQ['options'] = $existingOpts;

                if (trim((string) ($existingQ['content'] ?? '')) === '' && trim((string) ($q['content'] ?? '')) !== '') {
                    $existingQ['content'] = $q['content'];
                }
                if (empty($existingQ['correct']) && ! empty($q['correct'])) {
                    $existingQ['correct'] = $q['correct'];
                }
                if (empty($existingQ['media_url']) && ! empty($q['media_url'])) {
                    $existingQ['media_url'] = $q['media_url'];
                }

                $oldExp = trim((string) ($existingQ['explanation'] ?? ''));
                $newExp = trim((string) ($q['explanation'] ?? ''));
                if ($newExp !== '') {
                    if ($oldExp === '') {
                        $existingQ['explanation'] = $newExp;
                    } elseif (! str_contains($oldExp, $newExp)) {
                        $existingQ['explanation'] = $oldExp."\n".$newExp;
                    }
                }

                if ($targetSetIdx === $sIdx) {
                    $keptQuestions[$targetQIdx] = $existingQ;
                } else {
                    $sets[$targetSetIdx]['questions'][$targetQIdx] = $existingQ;
                    if (empty($sets[$targetSetIdx]['transcript']) && ! empty($set['transcript'])) {
                        $sets[$targetSetIdx]['transcript'] = $set['transcript'];
                    }
                    if (empty($sets[$targetSetIdx]['media_url']) && ! empty($set['media_url'])) {
                        $sets[$targetSetIdx]['media_url'] = $set['media_url'];
                    }
                }
            }

            $sets[$sIdx]['questions'] = $keptQuestions;
        }

        return array_values(array_filter($sets, static fn (array $s): bool => ! empty($s['questions'])));
    }

    /**
     * Trích xuất đoạn Directions: đầu mỗi Part từ các dòng text gốc (Word hoặc PDF),
     * tự động fallback về bộ Directions chuẩn ETS nếu file nguồn thiếu hoặc là trang scan.
     *
     * @param  list<string>  $lines
     * @param  list<string>  $partCodes
     * @return array<string, string>
     */
    public function extractPartDirectionsFromLines(array $lines, array $partCodes = []): array
    {
        $extracted = [];
        $currentPart = null;
        $capturingDir = false;
        $buffer = [];

        $flushDir = static function () use (&$extracted, &$currentPart, &$capturingDir, &$buffer): void {
            if ($currentPart !== null && ! empty($buffer) && empty($extracted[$currentPart])) {
                $extracted[$currentPart] = trim(implode(' ', $buffer));
            }
            $capturingDir = false;
            $buffer = [];
        };

        foreach ($lines as $rawLine) {
            $line = trim((string) preg_replace('/\s+/u', ' ', $rawLine));
            if ($line === '') {
                continue;
            }

            if (preg_match('/^(?:PART|Part)\s*([1-7])\b/u', $line, $pm)) {
                $flushDir();
                $currentPart = 'PART'.$pm[1];

                continue;
            }

            // Dừng thu thập Directions ngay khi chạm câu hỏi đầu tiên hoặc Example
            if (preg_match('/^(?:Question\s+\d+|Câu\s+\d+|Questions\s+\d+|\d{1,3}\s*[\.\):]|Example\s*:|Statement\s*\(C\))/iu', $line) === 1) {
                $flushDir();

                continue;
            }

            if ($currentPart !== null && preg_match('/^(?:Directions?|Hướng\s*dẫn)\s*[:\-]\s*(.+)$/iu', $line, $dm)) {
                $capturingDir = true;
                $buffer = ['Directions: '.trim($dm[1])];

                continue;
            }

            if ($capturingDir) {
                $buffer[] = $line;
            }
        }
        $flushDir();

        foreach ($partCodes as $code) {
            $upper = strtoupper(trim((string) $code));
            if ($upper !== '' && empty($extracted[$upper]) && isset(self::DEFAULT_PART_DIRECTIONS[$upper])) {
                $extracted[$upper] = self::DEFAULT_PART_DIRECTIONS[$upper];
            }
        }

        return $extracted;
    }

    /**
     * Kiểm tra tính hợp lệ từng cụm và từng câu hỏi (viền đỏ + lý do lỗi).
     *
     * @param  list<array<string, mixed>>  $sets
     * @return list<array<string, mixed>>
     */
    public function validateSets(array $sets): array
    {
        $seenFingerprints = [];

        foreach ($sets as $sIdx => $set) {
            $part = strtoupper((string) ($set['part'] ?? 'PART5'));
            $title = (string) ($set['title'] ?? '');
            $setErrors = [];

            if (
                in_array($part, ['PART3', 'PART4', 'PART6', 'PART7'], true)
                && preg_match('/Questions?\s+(\d{1,3})\s*[\-\–\—]\s*(\d{1,3})/iu', $title, $rm) === 1
            ) {
                $start = (int) $rm[1];
                $end = (int) $rm[2];
                $expectedCount = max(1, $end - $start + 1);
                $actualCount = count($set['questions'] ?? []);
                if ($actualCount !== $expectedCount) {
                    $setErrors[] = "Cụm Questions {$start}–{$end} yêu cầu {$expectedCount} câu nhưng đang nhận diện {$actualCount} câu.";
                }
            }

            if ($part === 'PART1' && empty($set['media_url'])) {
                $setErrors[] = 'Chưa có ảnh.';
            }
            if (in_array($part, ['PART1', 'PART2', 'PART3', 'PART4'], true) && empty($set['audio_url']) && trim((string) ($set['transcript'] ?? '')) === '') {
                $setErrors[] = 'Chưa có âm thanh hoặc lời thoại.';
            }
            if (in_array($part, ['PART6', 'PART7'], true) && trim((string) ($set['stimulus'] ?? '')) === '' && empty($set['media_url'])) {
                $setErrors[] = 'Chưa có đoạn văn.';
            }

            foreach ($set['questions'] as $qIdx => $q) {
                $qErrors = [];
                $hasPart6Stimulus = $part === 'PART6' && (trim((string) ($set['stimulus'] ?? '')) !== '' || ! empty($set['media_url']));
                $isPart1 = $part === 'PART1';
                if (trim((string) ($q['content'] ?? '')) === '' && ! $hasPart6Stimulus && ! $isPart1) {
                    $qErrors[] = 'Chưa có nội dung câu hỏi.';
                }

                $isProductive = in_array($part, WordQuestionImportService::PRODUCTIVE_PART_CODES, true);
                if (! $isProductive) {
                    $opts = is_array($q['options'] ?? null) ? $q['options'] : [];
                    $expectedLetters = $part === 'PART2' ? ['A', 'B', 'C'] : ['A', 'B', 'C', 'D'];
                    $filledCount = 0;
                    foreach ($expectedLetters as $letter) {
                        if (isset($opts[$letter]) && trim((string) $opts[$letter]) !== '') {
                            $filledCount++;
                        }
                    }
                    if ($filledCount < count($expectedLetters)) {
                        $qErrors[] = 'Chưa đủ phương án trả lời.';
                    }
                    if (empty($q['correct'])) {
                        $qErrors[] = 'Chưa chọn đáp án đúng.';
                    } elseif (! in_array(strtoupper((string) $q['correct']), $expectedLetters, true)) {
                        $badAns = strtoupper((string) $q['correct']);
                        $qErrors[] = $part === 'PART2'
                            ? "Đáp án {$badAns} không hợp lệ với Part 2 (chỉ có A, B, C)."
                            : "Đáp án {$badAns} không hợp lệ.";
                    }
                } else {
                    if (in_array($part, ['SPK_T2', 'WRITING_T1'], true) && empty($q['media_url']) && empty($set['media_url'])) {
                        $qErrors[] = 'Chưa có ảnh.';
                    }
                }

                $contentNorm = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) ($q['content'] ?? ''))));
                $optsForFp = is_array($q['options'] ?? null) ? $q['options'] : [];
                ksort($optsForFp);
                $optsNorm = mb_strtolower(implode('|', array_map(static fn (mixed $v): string => trim((string) preg_replace('/\s+/u', ' ', (string) $v)), $optsForFp)));
                if ($contentNorm !== '' || $optsNorm !== '') {
                    $fingerprint = implode('||', [
                        $part,
                        $contentNorm,
                        trim((string) ($q['media_url'] ?? $set['media_url'] ?? '')),
                        trim((string) ($set['audio_url'] ?? '')),
                        mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) ($set['stimulus'] ?? '')))),
                        mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) ($set['transcript'] ?? '')))),
                        $optsNorm,
                    ]);
                    $seqLabel = (int) ($q['seq'] ?? ($qIdx + 1));
                    if (isset($seenFingerprints[$fingerprint])) {
                        $qErrors[] = "Câu hỏi bị trùng lặp nội dung & ngữ liệu với câu #{$seenFingerprints[$fingerprint]}.";
                    } else {
                        $seenFingerprints[$fingerprint] = $seqLabel;
                    }
                }

                $sets[$sIdx]['questions'][$qIdx]['errors'] = $qErrors;
                if (! empty($qErrors)) {
                    $setErrors = array_merge($setErrors, $qErrors);
                }
            }

            $sets[$sIdx]['errors'] = array_values(array_unique($setErrors));
        }

        return $sets;
    }

    /**
     * Thống kê tổng quan bộ staging cho Sticky Header.
     *
     * @param  list<array<string, mixed>>  $sets
     * @return array{total_questions: int, valid_questions: int, error_questions: int, image_count: int, transcript_count: int}
     */
    public function summarizeSets(array $sets): array
    {
        $total = 0;
        $valid = 0;
        $error = 0;
        $images = [];
        $transcripts = 0;

        foreach ($sets as $set) {
            if (! empty($set['media_url'])) {
                $images[$set['media_url']] = true;
            }
            if (trim((string) ($set['transcript'] ?? '')) !== '') {
                $transcripts++;
            }

            $setLevelHasError = ! empty(array_filter($set['errors'] ?? [], static fn (string $e): bool => str_contains($e, 'Part 1') || str_contains($e, 'Transcript') || str_contains($e, 'đoạn văn')));
            foreach ($set['questions'] as $q) {
                $total++;
                if (! empty($q['media_url'])) {
                    $images[$q['media_url']] = true;
                }
                if (! empty($q['errors']) || $setLevelHasError) {
                    $error++;
                } else {
                    $valid++;
                }
            }
        }

        return [
            'total_questions' => $total,
            'valid_questions' => $valid,
            'error_questions' => $error,
            'image_count' => count($images),
            'transcript_count' => $transcripts,
        ];
    }

    /**
     * Dọn dẹp các thư mục staging/import_* đã quá hạn (mặc định 24 giờ) để tránh phình dung lượng ổ đĩa.
     */
    public function cleanupExpiredStagingDirectories(int $maxAgeHours = 24): int
    {
        $stagingRoot = storage_path('app/public/staging');
        if (! File::isDirectory($stagingRoot)) {
            return 0;
        }

        $cutoff = time() - (max(1, $maxAgeHours) * 3600);
        $deleted = 0;

        foreach (glob($stagingRoot.'/import_*', GLOB_ONLYDIR) ?: [] as $dir) {
            $mtime = @filemtime($dir);
            if ($mtime !== false && $mtime < $cutoff && File::deleteDirectory($dir)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * Lọc ký tự điều khiển không hợp lệ trong XML 1.0 trước khi xuất.
     */
    private function sanitizeXmlText(string $text): string
    {
        $cleaned = preg_replace('/[^\x{0009}\x{000A}\x{000D}\x{0020}-\x{D7FF}\x{E000}-\x{FFFD}]+/u', '', $text);

        return $cleaned ?? '';
    }

    /**
     * Tạo XML element có nội dung text đã lọc control chars và escape XML 1.0 an toàn (&, <, >, ").
     */
    private function appendEscapedXmlElement(DOMDocument $dom, DOMElement $parent, string $tagName, string $text): DOMElement
    {
        $el = $dom->createElement($tagName);
        $escaped = htmlspecialchars($this->sanitizeXmlText($text), ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $fragment = $dom->createDocumentFragment();
        if ($escaped !== '' && @$fragment->appendXML($escaped)) {
            $el->appendChild($fragment);
        } else {
            $el->appendChild($dom->createTextNode($this->sanitizeXmlText($text)));
        }
        $parent->appendChild($el);

        return $el;
    }

    /**
     * Xuất tài liệu XML chuẩn StudyPrep từ danh sách QuestionSet.
     *
     * @param  list<array<string, mixed>>  $parsedSets
     */
    public function toStandardXml(array $parsedSets): string
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = true;

        $root = $dom->createElement('studyprep_exam');
        $dom->appendChild($root);

        foreach ($parsedSets as $set) {
            $setEl = $dom->createElement('question_set');
            $setEl->setAttribute('part', $this->sanitizeXmlText((string) ($set['part'] ?? 'PART5')));
            if (! empty($set['media_url'])) {
                $setEl->setAttribute('media_url', $this->sanitizeXmlText((string) $set['media_url']));
            }
            if (! empty($set['audio_url'])) {
                $setEl->setAttribute('audio_url', $this->sanitizeXmlText((string) $set['audio_url']));
            }

            if (trim((string) ($set['transcript'] ?? '')) !== '') {
                $this->appendEscapedXmlElement($dom, $setEl, 'transcript', (string) $set['transcript']);
            }

            if (trim((string) ($set['stimulus'] ?? '')) !== '') {
                $stimClean = $this->sanitizeXmlText((string) $set['stimulus']);
                $stimEl = $dom->createElement('stimulus');
                if (str_contains($stimClean, '<')) {
                    $stimEl->appendChild($dom->createCDATASection(str_replace(']]>', ']]]]><![CDATA[>', $stimClean)));
                } else {
                    $stimEl->appendChild($dom->createTextNode($stimClean));
                }
                $setEl->appendChild($stimEl);
            }

            foreach ($set['questions'] ?? [] as $q) {
                $qEl = $dom->createElement('question');
                $qEl->setAttribute('seq', $this->sanitizeXmlText((string) ($q['seq'] ?? 1)));
                if (! empty($q['correct'])) {
                    $qEl->setAttribute('correct', $this->sanitizeXmlText((string) $q['correct']));
                }

                $this->appendEscapedXmlElement($dom, $qEl, 'content', (string) ($q['content'] ?? ''));

                foreach (($q['options'] ?? []) as $key => $optText) {
                    if ($optText === null || $optText === '') {
                        continue;
                    }
                    $optEl = $this->appendEscapedXmlElement($dom, $qEl, 'option', (string) $optText);
                    $optEl->setAttribute('key', $this->sanitizeXmlText((string) $key));
                }

                if (trim((string) ($q['explanation'] ?? '')) !== '') {
                    $this->appendEscapedXmlElement($dom, $qEl, 'explanation', (string) $q['explanation']);
                }

                $setEl->appendChild($qEl);
            }

            $root->appendChild($setEl);
        }

        return (string) $dom->saveXML();
    }

    /**
     * Di chuyển ảnh được giữ lại từ thư mục staging sang storage/app/public/questions/images/.
     */
    public function promoteStagingImage(?string $mediaUrl, string $batchId): ?string
    {
        if ($mediaUrl === null || trim($mediaUrl) === '') {
            return null;
        }

        $clean = ltrim(str_replace('\\', '/', trim($mediaUrl)), '/');
        $stagingPrefix = 'storage/staging/import_'.$batchId.'/';
        if (! str_starts_with($clean, $stagingPrefix)) {
            if (preg_match('/^(?:https?:\/\/|data:|\/storage\/)/i', trim($mediaUrl)) === 1) {
                return trim($mediaUrl);
            }
            if (str_starts_with($clean, 'storage/')) {
                return '/'.$clean;
            }

            return '/storage/'.$clean;
        }

        $relativeInBatch = substr($clean, strlen($stagingPrefix));
        $fileName = basename($clean);
        $sourcePath = storage_path('app/public/staging/import_'.$batchId.'/'.$relativeInBatch);
        if (! File::isFile($sourcePath)) {
            $fallbackPath = storage_path('app/public/staging/import_'.$batchId.'/'.$fileName);
            if (! File::isFile($fallbackPath)) {
                return '/'.$clean;
            }
            $sourcePath = $fallbackPath;
        }

        $targetDir = storage_path('app/public/questions/images');
        if (! File::isDirectory($targetDir)) {
            File::makeDirectory($targetDir, 0755, true, true);
        }

        $newFileName = 'imp_'.$batchId.'_'.$fileName;
        $targetPath = $targetDir.DIRECTORY_SEPARATOR.$newFileName;
        File::move($sourcePath, $targetPath);

        return '/storage/questions/images/'.$newFileName;
    }

    /**
     * Dọn dẹp thư mục tạm staging của batch sau khi duyệt lưu.
     */
    public function cleanupStagingDirectory(string $batchId): void
    {
        $stagingDir = storage_path('app/public/staging/import_'.$batchId);
        if (File::isDirectory($stagingDir)) {
            File::deleteDirectory($stagingDir);
        }
    }

    /**
     * Làm sạch lời thoại Listening / Speaking để sẵn sàng cho Text-to-Speech.
     *
     * @param  array<string, mixed>  $question
     */
    private function cleanSpeechTranscript(string $rawTranscript, string $partCode, array $question): string
    {
        $clean = trim($rawTranscript);
        if ($clean !== '') {
            $clean = (string) preg_replace('/^(?:Transcript|Audio\s*Script)\s*:\s*/iu', '', $clean);
            $clean = (string) preg_replace('/^\s*(?:M-Au|W-Am|W-Br|Narrator|Speaker\s*\d*)\s*:\s*/imu', '', $clean);

            return trim($clean);
        }

        // Part 1 & Part 2 nếu chưa có transcript riêng -> tự ghép từ câu hỏi + phương án A/B/C(/D)
        if (in_array($partCode, ['PART1', 'PART2'], true)) {
            $parts = [];
            if ($partCode === 'PART2' && ! empty($question['content'])) {
                $parts[] = trim((string) $question['content']);
            }
            $opts = is_array($question['options'] ?? null) ? $question['options'] : [];
            foreach (['A', 'B', 'C', 'D'] as $letter) {
                if (! empty($opts[$letter])) {
                    $parts[] = "({$letter}) ".trim((string) $opts[$letter]);
                }
            }

            return implode('. ', $parts);
        }

        if ($partCode === 'SPK_T3' && ! empty($question['stimulus_text'])) {
            return trim((string) $question['stimulus_text']);
        }

        return '';
    }

    private function normalizeText(string $text): string
    {
        return mb_strtolower((string) preg_replace('/\s+/u', ' ', trim($text)));
    }

    /**
     * Loại bỏ các dòng nhiễu copy từ giao diện web (0/100, Audio 00:00 / 00:00, ▶, Tốc độ: 1x, Giải thích chi tiết ▲).
     *
     * @param  list<string>  $lines
     * @return list<string>
     */
    private function stripWebUiNoiseLines(array $lines): array
    {
        $cleaned = [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }
            if (
                preg_match('/^\d{1,3}\s*\/\s*\d{1,3}$/', $trimmed) === 1
                || preg_match('/^Audio\s+\d{2}:\d{2}\s*\/\s*\d{2}:\d{2}$/iu', $trimmed) === 1
                || preg_match('/^(?:▶|►|⏸|⏹|🔊)$/u', $trimmed) === 1
                || preg_match('/^Tốc\s*độ\s*:\s*[\d\.]+x$/iu', $trimmed) === 1
                || preg_match('/^Giải\s*thích\s*chi\s*tiết\s*[▲▼]?$/iu', $trimmed) === 1
                || $trimmed === '|'
            ) {
                continue;
            }
            $cleaned[] = $trimmed;
        }

        return $cleaned;
    }

    /**
     * Nhận diện ngữ cảnh Reading qua tên file (R, Reading, RC) hoặc dải số câu 101-200.
     *
     * @param  list<string>  $lines
     */
    private function isReadingContext(string $fileName, array $lines): bool
    {
        $baseName = pathinfo($fileName, PATHINFO_FILENAME);
        if (preg_match('/(?:reading|\bRC\b|\bR\d*\b)/iu', $baseName) === 1) {
            return true;
        }

        $readingHits = 0;
        foreach ($lines as $line) {
            if (preg_match('/^(?:Questions\s+1(?:0[1-9]|[1-9]\d)|(?:Question\s+)?1(?:0[1-9]|[1-9]\d)[\.\:]|200[\.\:])/iu', $line) === 1) {
                $readingHits++;
                if ($readingHits >= 2) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  list<array<string, mixed>>  $questions
     */
    public function hasReadingNumberRange(array $questions): bool
    {
        foreach ($questions as $q) {
            $num = (int) ($q['question_number'] ?? 0);
            if ($num >= 101 && $num <= 200) {
                return true;
            }
        }

        return false;
    }

    /**
     * Ép chuẩn 3 Part Reading theo dải số câu TOEIC (101-130 -> PART5, 131-146 -> PART6, 147-200 -> PART7)
     * và tự gom nhóm mỗi 4 câu cho Part 6 nếu chưa có group_key.
     *
     * @param  list<array<string, mixed>>  $questions
     * @return list<array<string, mixed>>
     */
    public function enforceReadingPartsAndGrouping(array $questions): array
    {
        foreach ($questions as $idx => $q) {
            $num = (int) ($q['question_number'] ?? 0);
            if ($num >= 101 && $num <= 130) {
                $questions[$idx]['part_code'] = 'PART5';
                $questions[$idx]['group_key'] = null;
            } elseif ($num >= 131 && $num <= 146) {
                $questions[$idx]['part_code'] = 'PART6';
                $blockIndex = intdiv($num - 131, 4);
                $start = 131 + ($blockIndex * 4);
                $end = $start + 3;
                $questions[$idx]['group_key'] = "range_{$start}_{$end}";
                $questions[$idx]['group_title'] = "Questions {$start}-{$end}";
            } elseif ($num >= 147 && $num <= 200) {
                $questions[$idx]['part_code'] = 'PART7';
            }
        }

        return $questions;
    }

    /**
     * Phân tích tệp bảng tính (.xlsx / .csv) kèm tùy chọn .zip media sang Staging chuẩn StudyPrep.
     *
     * @return array<string, mixed>
     */
    public function stageSpreadsheetImport(
        UploadedFile $file,
        ?UploadedFile $mediaZip = null,
        string $importScope = 'AUTO',
        ?int $targetTestId = null,
        string $publishStatus = 'ACTIVE'
    ): array {
        $batchId = date('Ymd_His').'_'.Str::lower(Str::random(6));
        $spreadsheetParser = app(SpreadsheetQuestionParser::class);
        $mediaMap = $mediaZip !== null ? $spreadsheetParser->extractMediaZipToStaging($mediaZip, $batchId) : [];
        $parsedQuestions = $spreadsheetParser->parseQuestions($file, $mediaMap);

        $effectiveScope = strtoupper(trim($importScope)) ?: 'AUTO';
        if ($effectiveScope === 'READING' || ($effectiveScope === 'AUTO' && $this->hasReadingNumberRange($parsedQuestions))) {
            $parsedQuestions = $this->enforceReadingPartsAndGrouping($parsedQuestions);
        }

        $sets = $this->buildStandardSets($parsedQuestions);
        $sets = $this->validateSets($sets);
        $summary = $this->summarizeSets($sets);

        $payload = [
            'batch_id' => $batchId,
            'source_type' => 'SPREADSHEET',
            'file_name' => $file->getClientOriginalName(),
            'import_scope' => $effectiveScope,
            'target_test_id' => $targetTestId,
            'publish_status' => strtoupper($publishStatus) === 'DRAFT' ? 'DRAFT' : 'ACTIVE',
            'staging_dir' => 'storage/staging/import_'.$batchId,
            'created_at' => now()->toIso8601String(),
            'expires_at' => now()->addSeconds(self::CACHE_TTL_SECONDS)->timestamp,
            'sets' => $sets,
            'part_directions' => [],
            'summary' => $summary,
        ];

        $this->saveStagingPayload($batchId, $payload);

        return $payload;
    }

    /**
     * Phân tích file Word (.docx) Đáp án & Lời giải rời thành map theo số thứ tự câu (seq).
     *
     * @return array<int, array{correct?: string, transcript?: string, explanation?: string}>
     */
    public function parseDocxAnswerKeyMap(UploadedFile $answerDocx): array
    {
        $tempBatch = 'ans_'.Str::lower(Str::random(6));
        $extracted = $this->extractSequentialDocxContent((string) $answerDocx->getRealPath(), $tempBatch);
        $this->cleanupStagingDirectory($tempBatch);

        $lines = $this->stripWebUiNoiseLines($extracted['parser_lines']);
        $map = [];
        $parsed = $this->wordParser->parseLines($lines, 'AUTO');

        foreach ($parsed as $q) {
            $seq = (int) ($q['question_number'] ?? 0);
            if ($seq <= 0) {
                continue;
            }
            $entry = [];
            $corr = strtoupper(trim((string) ($q['correct'] ?? '')));
            if (in_array($corr, ['A', 'B', 'C', 'D'], true)) {
                $entry['correct'] = $corr;
            }
            $tr = trim((string) ($q['audio_transcript'] ?? ''));
            if ($tr !== '') {
                $entry['transcript'] = $tr;
            }
            $exp = trim((string) ($q['explanation'] ?? ''));
            if ($exp !== '') {
                $entry['explanation'] = $exp;
            }
            if (! empty($entry)) {
                $map[$seq] = $entry;
            }
        }

        // Bổ sung quét nhanh các dòng bảng/cặp đáp án dạng "101. B | Giải thích..." hoặc "101 (B)"
        foreach ($lines as $line) {
            if (preg_match_all('/(?:^|\s|\|)(\d{1,3})\s*[\.\:\)\-]?\s*\(?([A-D])\)?(?=\s|$|\||[.,;])/iu', $line, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $m) {
                    $seq = (int) $m[1];
                    $letter = strtoupper($m[2]);
                    if ($seq >= 1 && $seq <= 200 && empty($map[$seq]['correct'])) {
                        $map[$seq]['correct'] = $letter;
                    }
                }
            }
        }

        return $map;
    }

    /**
     * Hợp nhất map Đáp án / Transcript / Giải thích (theo seq) vào danh sách QuestionSet staging
     * và chạy lại validateSets().
     *
     * @param  list<array<string, mixed>>  $sets
     * @param  array<int, array{correct?: string, transcript?: string, explanation?: string}>  $answerMap
     * @return list<array<string, mixed>>
     */
    public function mergeAnswerKeyMapIntoSets(array $sets, array $answerMap): array
    {
        if (empty($answerMap)) {
            return $sets;
        }

        foreach ($sets as $sIdx => $set) {
            $setTranscript = trim((string) ($set['transcript'] ?? ''));
            foreach ($set['questions'] ?? [] as $qIdx => $q) {
                $seq = (int) ($q['seq'] ?? 0);
                if ($seq <= 0 || ! isset($answerMap[$seq])) {
                    continue;
                }
                $ans = $answerMap[$seq];
                if (! empty($ans['correct'])) {
                    $sets[$sIdx]['questions'][$qIdx]['correct'] = strtoupper((string) $ans['correct']);
                }
                if (! empty($ans['explanation']) && trim((string) ($q['explanation'] ?? '')) === '') {
                    $sets[$sIdx]['questions'][$qIdx]['explanation'] = (string) $ans['explanation'];
                }
                if (! empty($ans['transcript']) && $setTranscript === '') {
                    $setTranscript = (string) $ans['transcript'];
                    $sets[$sIdx]['transcript'] = $setTranscript;
                }
            }
        }

        return $this->validateSets($sets);
    }
}
