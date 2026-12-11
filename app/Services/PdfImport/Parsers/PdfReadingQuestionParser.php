<?php

namespace App\Services\PdfImport\Parsers;

use App\Services\PdfImport\Contracts\ToeicPdfSectionParserInterface;

/**
 * Strategy phân tích phần TOEIC Reading (Question 101 - 200) từ layout PDF:
 * - Xử lý chuẩn layout 2 cột (nhờ thứ tự block cột trái x0 < 0.48*W trước, cột phải sau).
 * - Part 5 (101-130): Hỗ trợ dấu ------- / _____ / ---, thân câu nhiều dòng, options 1/2/4 dòng & ngắt dòng.
 * - Part 6 (131-146): Tự điền "Blank X" nếu câu chỉ có số thứ tự + 4 options, gom toàn bộ đoạn văn vào stimulus_text.
 * - Part 7 (147-200): Gom đoạn văn, email (To/From/Date/Subject), bài báo và bảng biểu pdfplumber vào stimulus_text.
 */
class PdfReadingQuestionParser implements ToeicPdfSectionParserInterface
{
    public function supportsScope(string $importScope): bool
    {
        return in_array(strtoupper($importScope), ['FULL_LR', 'READING'], true);
    }

    public function parse(array $extractedDocument): array
    {
        $questions = [];
        $currentGroupKey = null;
        $currentGroupTitle = null;
        $currentGroupRangeStart = null;
        $currentGroupRangeEnd = null;
        $currentGroupStimulus = null;
        $currentGroupStimulusLines = [];
        $currentGroupMedia = null;
        $capturingStimulus = false;
        $activeQuestionNumber = null;
        $questionsInCurrentGroup = 0;
        $activeOptionLetter = null;
        $inExplanation = false;
        $lastQuestionNumber = 100;
        $explanationBuffers = [];
        $contentBuffers = [];

        foreach ($extractedDocument['pages'] ?? [] as $page) {
            $pageNo = (int) ($page['page_no'] ?? 1);
            $pageWidth = (float) ($page['width'] ?? 595.0);
            $blocks = is_array($page['blocks'] ?? null) ? $page['blocks'] : [];
            $tables = is_array($page['tables'] ?? null) ? $page['tables'] : [];
            $contextImages = is_array($page['context_images'] ?? null) ? $page['context_images'] : [];
            $images = is_array($page['images'] ?? null) ? $page['images'] : [];
            $usedImages = [];

            $timelineItems = $this->buildOrderedTimeline($blocks, $tables, $pageWidth, ! empty($page['is_two_column']), $contextImages);

            foreach ($timelineItems as $item) {
                if ($item['kind'] === 'context_image') {
                    if ($currentGroupKey !== null) {
                        $rawUrl = trim((string) ($item['url'] ?? ''));
                        if ($rawUrl !== '') {
                            $publicUrl = preg_match('/^(?:https?:\/\/|\/)/i', $rawUrl) === 1
                                ? $rawUrl
                                : '/'.ltrim($rawUrl, '/');
                            $safeUrl = htmlspecialchars($publicUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                            $imgHtml = '<div class="toeic-context-image my-2"><img src="'.$safeUrl.'" class="img-fluid rounded border" alt="Bảng dữ liệu" /></div>';
                            $currentGroupStimulusLines[] = $imgHtml;
                            $currentGroupStimulus = implode("\n", $currentGroupStimulusLines);
                            $this->syncGroupStimulus($questions, $currentGroupKey, $currentGroupStimulus);
                        }
                    }

                    continue;
                }

                if ($item['kind'] === 'table') {
                    if ($currentGroupKey !== null && (trim((string) ($item['text'] ?? '')) !== '' || trim((string) ($item['html'] ?? '')) !== '')) {
                        $tableContent = $this->formatTableOrBoxAsHtml($item);
                        if ($tableContent !== '') {
                            $currentGroupStimulusLines[] = $tableContent;
                            $currentGroupStimulus = implode("\n", $currentGroupStimulusLines);
                            $this->syncGroupStimulus($questions, $currentGroupKey, $currentGroupStimulus);
                        }
                    }

                    continue;
                }

                if (! empty($item['inside_table'])) {
                    continue;
                }

                $itemText = str_replace("\f", "\n", $item['text']);
                $itemText = (string) preg_replace(
                    '/(?im)^\s*(Questions?\s+\d{3}\s*[-–—])\s*\R\s*(\d{3}\s+refer\s+to\b)/u',
                    '$1$2',
                    $itemText
                );
                $itemText = (string) preg_replace(
                    '/(?im)^\s*(Questions?)\s*\R\s*(\d{3}\s*[-–—]\s*\d{3}\s+refer\s+to\b)/u',
                    '$1 $2',
                    $itemText
                );
                $rawLines = preg_split('/\R/u', $itemText) ?: [];
                $lines = [];
                foreach ($rawLines as $rl) {
                    // Tách các câu hỏi bị dính ngang do 2 cột gộp (VD: "(D) ... 148. What ...")
                    $splitLine = (string) preg_replace('/(?<=\S)\s+(?=(?:1[0-9]{2}|200)\s*[\.\)]\s*(?:\([A-D]\)|What|Which|Who|Where|When|Why|How|According|In|The|At|To|For|On|By|From))/u', "\n", $rl);
                    foreach (explode("\n", $splitLine) as $subLn) {
                        $lines[] = $subLn;
                    }
                }
                $blockY = $item['y0'];

                $lineCount = count($lines);
                for ($lineIdx = 0; $lineIdx < $lineCount; $lineIdx++) {
                    $rawLine = $lines[$lineIdx];
                    $line = trim($rawLine);
                    if ($line !== '' && (str_contains($line, '  ') || str_contains($line, "\t") || str_contains($line, "\xc2\xa0"))) {
                        $line = trim((string) preg_replace('/\s+/u', ' ', $line));
                    }
                    if ($line === '' || $this->isBoilerplateLine($line)) {
                        continue;
                    }

                    // 1. Tiêu đề Part 5 / 6 / 7
                    if (preg_match('/^PART\s*([567])\b/iu', $line, $pm)) {
                        if ((int) $pm[1] === 5) {
                            $currentGroupKey = null;
                            $currentGroupTitle = null;
                            $currentGroupRangeStart = null;
                            $currentGroupRangeEnd = null;
                            $currentGroupStimulus = null;
                            $currentGroupStimulusLines = [];
                            $questionsInCurrentGroup = 0;
                            $capturingStimulus = false;
                            $activeOptionLetter = null;
                            $inExplanation = false;
                        }

                        continue;
                    }

                    // 2. Tiêu đề nhóm Part 6 / Part 7 (hỗ trợ -, –, —, ~, through, to, and, & và lỗi OCR l/I thay số 1)
                    $normalizedHeaderLine = $this->normalizeOcrNumbersInHeader(ltrim($line, "•●▶■-* \t"));
                    if (preg_match('/^(?:Questions?|Q\.?)\s*(\d{3})\s*(?:[\-\–\—~]|through|to|and|&)\s*(\d{3})\b(.*)$/iu', $normalizedHeaderLine, $gm)) {
                        $start = (int) $gm[1];
                        $end = (int) $gm[2];
                        if ($start >= 131 && $end <= 200 && $end >= $start) {
                            $partPrefix = $start <= 146 ? 'P6' : 'P7';
                            $isSameActiveGroup = $currentGroupRangeStart === $start && $currentGroupRangeEnd === $end && $currentGroupKey !== null;
                            if (! $isSameActiveGroup) {
                                $currentGroupRangeStart = $start;
                                $currentGroupRangeEnd = $end;
                                $currentGroupKey = "R_{$partPrefix}_{$start}_{$end}";
                                $currentGroupTitle = "Questions {$start}-{$end}";
                                $currentGroupStimulus = null;
                                $currentGroupStimulusLines = [];
                                $questionsInCurrentGroup = 0;
                                $currentGroupMedia = $this->findNearestImage($images, $usedImages, $blockY, 240.0);
                            }
                            $capturingStimulus = true;
                            $activeQuestionNumber = null;
                            $activeOptionLetter = null;
                            $inExplanation = false;

                            continue;
                        }
                    }

                    // 3. Dòng bắt đầu câu hỏi Reading (101..200)
                    if (preg_match('/^(?:(Question|Q)\s*)?(\d{3})\s*[\.\)\:](?:\s+(.*)|(?=\([A-D]\))(.*)|$)$/iu', $line, $qm)) {
                        $hasExplicitPrefix = trim((string) $qm[1]) !== '';
                        $qNum = (int) $qm[2];
                        $stem = trim((string) (($qm[3] ?? '') !== '' ? $qm[3] : ($qm[4] ?? '')));

                        // Tránh nhận nhầm số nhà/năm/giá tiền hoặc số chỗ trống đứng riêng dòng ("131.") bên trong đoạn văn Part 6/7
                        $isInsideActiveGroup = $currentGroupRangeStart !== null && $currentGroupRangeEnd !== null
                            && $qNum >= $currentGroupRangeStart && $qNum <= $currentGroupRangeEnd;

                        $nextNonEmptyLine = '';
                        for ($peek = $lineIdx + 1; $peek < $lineCount; $peek++) {
                            $cand = trim($lines[$peek]);
                            if ($cand !== '' && ! $this->isBoilerplateLine($cand)) {
                                $nextNonEmptyLine = $cand;
                                break;
                            }
                        }
                        $hasOptionAOnLine = preg_match('/^(?:\([A-D]\)|[A-D][\.\)]\s)/u', $stem) === 1;
                        $hasOptionAOnNextLine = $stem === '' && preg_match('/^\s*(?:\(A\)|A[\.\)]\s)/u', $nextNonEmptyLine) === 1;
                        $looksLikePart6Blank = $qNum >= 131 && $qNum <= 146 && ($hasOptionAOnLine || $hasOptionAOnNextLine);
                        if ($capturingStimulus && $qNum >= 131 && $qNum <= 146 && ! $looksLikePart6Blank && ! $hasExplicitPrefix) {
                            $isInsideActiveGroup = false;
                        }
                        $looksLikeSequentialPart7Q = $qNum >= 147 && $qNum <= 200
                            && $qNum > $lastQuestionNumber
                            && $qNum <= $lastQuestionNumber + 8
                            && ($qNum === $lastQuestionNumber + 1 || str_contains($stem, '?') || preg_match('/^(?:What|Which|Who|Where|When|Why|How|According|In|The|At|To|For|On|By|From|Why|\([A-D]\))/i', $stem) === 1);

                        $isAllowedReadingQuestion = $qNum >= 101 && $qNum <= 200 && (
                            $hasExplicitPrefix
                            || ! $capturingStimulus
                            || $isInsideActiveGroup
                            || $looksLikePart6Blank
                            || $looksLikeSequentialPart7Q
                        );

                        if ($isAllowedReadingQuestion) {
                            $partCode = $this->resolveReadingPart($qNum);
                            $capturingStimulus = false;
                            $activeOptionLetter = null;
                            $inExplanation = false;
                            $lastQuestionNumber = max($lastQuestionNumber, $qNum);

                            if ($partCode === 'PART5') {
                                $currentGroupKey = null;
                                $currentGroupTitle = null;
                                $currentGroupRangeStart = null;
                                $currentGroupRangeEnd = null;
                                $currentGroupStimulus = null;
                                $currentGroupStimulusLines = [];
                                $currentGroupMedia = null;
                            } elseif ($partCode === 'PART6' && ($currentGroupKey === null || $currentGroupRangeStart === null || $qNum < $currentGroupRangeStart || $qNum > $currentGroupRangeEnd)) {
                                if ($currentGroupRangeStart !== null && ($qNum < $currentGroupRangeStart || $qNum > $currentGroupRangeEnd)) {
                                    $currentGroupStimulus = null;
                                    $currentGroupStimulusLines = [];
                                    $currentGroupMedia = null;
                                }
                                $blockIdx = intdiv($qNum - 131, 4);
                                $gStart = 131 + ($blockIdx * 4);
                                $gEnd = min(146, $gStart + 3);
                                $currentGroupRangeStart = $gStart;
                                $currentGroupRangeEnd = $gEnd;
                                $currentGroupKey = "R_{$gStart}_{$gEnd}";
                                $currentGroupTitle = "Questions {$gStart}-{$gEnd}";
                                $questionsInCurrentGroup = 0;
                            } elseif ($currentGroupRangeStart !== null && ($qNum < $currentGroupRangeStart || $qNum > $currentGroupRangeEnd)) {
                                $currentGroupKey = null;
                                $currentGroupTitle = null;
                                $currentGroupStimulus = null;
                                $currentGroupStimulusLines = [];
                                $currentGroupMedia = null;
                                $questionsInCurrentGroup = 0;
                            }

                            // Nếu options dính ngay cùng dòng với số câu (VD: "131. (A) foo (B) bar")
                            $inlineOptsTail = null;
                            if (preg_match('/^(.*?)(\([A-D]\)\s*.+)$/u', $stem, $splitM)) {
                                $stem = trim($splitM[1]);
                                $inlineOptsTail = trim($splitM[2]);
                            }

                            if ($partCode === 'PART6' && $stem === '') {
                                $stem = "Blank {$qNum}";
                            }

                            if ($currentGroupStimulus === null && ! empty($currentGroupStimulusLines)) {
                                $currentGroupStimulus = implode("\n", $currentGroupStimulusLines);
                            }

                            $targetKey = $qNum;
                            if (
                                isset($questions[$targetKey])
                                && count($questions[$targetKey]['options'] ?? []) >= 4
                                && trim((string) ($questions[$targetKey]['content'] ?? '')) !== ''
                                && $stem !== ''
                                && mb_strtolower(trim((string) $questions[$targetKey]['content'])) !== mb_strtolower($stem)
                            ) {
                                $targetKey = 'dup_'.$qNum.'_'.count($questions);
                            }

                            $contentBuffers[$targetKey] = $stem !== '' ? [$stem] : [];
                            $questions[$targetKey] = [
                                'question_number' => $qNum,
                                'source_seq' => $qNum,
                                'part_code' => $partCode,
                                'group_key' => $currentGroupKey,
                                'group_title' => $currentGroupTitle,
                                'stimulus_text' => $currentGroupStimulus,
                                'content' => $stem,
                                'options' => [],
                                'correct_answer' => null,
                                'transcript' => null,
                                'explanation' => null,
                                'media_url' => $currentGroupMedia,
                            ];
                            if ($currentGroupKey !== null) {
                                $questionsInCurrentGroup++;
                            }
                            $activeQuestionNumber = $targetKey;

                            if ($inlineOptsTail !== null && $inlineOptsTail !== '') {
                                $this->parseOptionsFromLine($inlineOptsTail, $questions[$targetKey], $activeOptionLetter);
                            }

                            continue;
                        }
                    }

                    if (
                        $currentGroupKey !== null
                        && $questionsInCurrentGroup > 0
                        && $lastQuestionNumber >= 147
                        && $activeQuestionNumber !== null
                        && isset($questions[$activeQuestionNumber])
                        && count($questions[$activeQuestionNumber]['options'] ?? []) >= 4
                        && (
                            preg_match('/^(?:From|To|Subject|Date|NOTICE\b|MEMO\b|E-?mail\b|Advertisement\b|Article\b|Passage\b)/iu', $line) === 1
                            || (
                                mb_strlen($line) >= 80
                                && preg_match('/[đăơưạảãầấậẩẫằắặẳẵẹẻẽềếệểễịỉĩọỏõồốộổỗơờớợởỡụủũừứựửữỳýỵỷỹ]/iu', $line) !== 1
                                && preg_match('/^(?:\(?[A-D]\)|(?:Question|Q|Câu)\b|\d{3}[\.\)])/iu', $line) !== 1
                            )
                        )
                    ) {
                        $currentGroupRangeStart = $lastQuestionNumber + 1;
                        $currentGroupRangeEnd = 200;
                        $currentGroupKey = "R_P7_FB_{$currentGroupRangeStart}";
                        $currentGroupTitle = null;
                        $currentGroupStimulusLines = [$line];
                        $currentGroupStimulus = $line;
                        $currentGroupMedia = $this->findNearestImage($images, $usedImages, $blockY, 240.0);
                        $questionsInCurrentGroup = 0;
                        $capturingStimulus = true;
                        $activeQuestionNumber = null;
                        $activeOptionLetter = null;
                        $inExplanation = false;

                        continue;
                    }

                    // 4. Đang thu thập đoạn văn / email / bảng biểu cho Part 6 / Part 7
                    if ($capturingStimulus && $currentGroupKey !== null) {
                        $currentGroupStimulusLines[] = $line;
                        $currentGroupStimulus = null;

                        continue;
                    }

                    // 4b. Phát hiện khối Giải thích / Dịch nghĩa tiếng Việt xen giữa các câu trong đề (không bao giờ đóng cụm Part 6/7!)
                    if ($activeQuestionNumber !== null && $this->isExplanationTriggerLine($line, ! empty($questions[$activeQuestionNumber]['options']))) {
                        $inExplanation = true;
                        $activeOptionLetter = null;
                    }

                    if ($inExplanation && $activeQuestionNumber !== null) {
                        $extractedAns = $this->extractCorrectFromExplanationLine($line);
                        if ($extractedAns !== null) {
                            $questions[$activeQuestionNumber]['correct_answer'] = $extractedAns;
                        }
                        $cleanExpLine = $this->cleanExplanationLine($line);
                        if ($cleanExpLine !== '') {
                            $explanationBuffers[$activeQuestionNumber][] = $cleanExpLine;
                        }

                        continue;
                    }

                    // 5. Nhận diện 1 hoặc nhiều options trên dòng: (A)...(D)... hoặc A. ... D. ...
                    if ($activeQuestionNumber !== null && $this->parseOptionsFromLine($line, $questions[$activeQuestionNumber], $activeOptionLetter)) {
                        continue;
                    }

                    // 6. Nối tiếp nội dung option bị ngắt xuống dòng (tránh mất chữ ở C/D)
                    if ($activeQuestionNumber !== null && $activeOptionLetter !== null) {
                        $existingOpt = (string) ($questions[$activeQuestionNumber]['options'][$activeOptionLetter] ?? '');
                        $questions[$activeQuestionNumber]['options'][$activeOptionLetter] = trim($existingOpt.' '.$line);

                        continue;
                    }

                    // 7. Nối tiếp thân câu hỏi nhiều dòng (chưa vào options)
                    if ($activeQuestionNumber !== null && empty($questions[$activeQuestionNumber]['options'])) {
                        $contentBuffers[$activeQuestionNumber][] = $line;
                    }
                }
            }
        }

        foreach ($contentBuffers as $qNum => $parts) {
            if (isset($questions[$qNum]) && ! empty($parts)) {
                $questions[$qNum]['content'] = implode(' ', $parts);
            }
        }

        foreach ($explanationBuffers as $qNum => $lines) {
            if (isset($questions[$qNum]) && ! empty($lines)) {
                $questions[$qNum]['explanation'] = implode("\n", $lines);
            }
        }

        if (count(array_filter(array_keys($questions), 'is_string')) === 0) {
            ksort($questions);
        }

        return array_values($questions);
    }

    /**
     * Sắp xếp timeline blocks + tables + context_images theo cột trái (x0 < 0.48*W) trước, cột phải sau nếu là trang 2 cột.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @param  list<array<string, mixed>>  $tables
     * @param  list<array<string, mixed>>  $contextImages
     * @return list<array<string, mixed>>
     */
    private function buildOrderedTimeline(array $blocks, array $tables, float $pageWidth, bool $isTwoColumn, array $contextImages = []): array
    {
        $splitX = $pageWidth * 0.48;
        $items = [];

        foreach ($blocks as $b) {
            $x0 = (float) ($b['x0'] ?? 0);
            $x1 = (float) ($b['x1'] ?? 0);
            $col = (string) ($b['column'] ?? '');
            if ($col === '') {
                if (! $isTwoColumn) {
                    $col = 'single';
                } elseif ($x0 < $pageWidth * 0.42 && $x1 > $pageWidth * 0.58) {
                    $col = 'full';
                } else {
                    $col = $x0 < $splitX ? 'left' : 'right';
                }
            }

            $isInsideTable = false;
            $blockTextTrim = trim((string) ($b['text'] ?? ''));
            $blockLooksLikeQuestionList = preg_match('/(?:^|\n)\s*(?:Question\s*)?\d{3}\s*[\.\)]\s+.*\(\s*A\s*\)/us', $blockTextTrim) === 1;
            $by0 = (float) ($b['y0'] ?? 0);
            $by1 = (float) ($b['y1'] ?? 0);
            $cx = ($x0 + $x1) / 2.0;
            $cy = ($by0 + $by1) / 2.0;
            if (! $blockLooksLikeQuestionList) {
                foreach ($tables as $tbl) {
                    $tx0 = (float) ($tbl['x0'] ?? 0);
                    $ty0 = (float) ($tbl['y0'] ?? 0);
                    $tx1 = (float) ($tbl['x1'] ?? 0);
                    $ty1 = (float) ($tbl['y1'] ?? 0);
                    $withinBounds = ($x0 >= $tx0 - 4 && $x1 <= $tx1 + 4 && $by0 >= $ty0 - 4 && $by1 <= $ty1 + 4);
                    $centerInside = ($cx >= $tx0 - 4 && $cx <= $tx1 + 4 && $cy >= $ty0 - 4 && $cy <= $ty1 + 4);
                    if ($withinBounds || $centerInside) {
                        $isInsideTable = true;
                        break;
                    }
                }
                if (! $isInsideTable) {
                    foreach ($contextImages as $ci) {
                        $bbox = is_array($ci['bbox'] ?? null) ? $ci['bbox'] : [
                            (float) ($ci['x0'] ?? 0),
                            (float) ($ci['y0'] ?? 0),
                            (float) ($ci['x1'] ?? 0),
                            (float) ($ci['y1'] ?? 0),
                        ];
                        if (count($bbox) >= 4) {
                            [$cx0, $cy0, $cx1, $cy1] = [(float) $bbox[0], (float) $bbox[1], (float) $bbox[2], (float) $bbox[3]];
                            if ($cx >= $cx0 - 4 && $cx <= $cx1 + 4 && $cy >= $cy0 - 4 && $cy <= $cy1 + 4) {
                                $isInsideTable = true;
                                break;
                            }
                        }
                    }
                }
            }

            $items[] = [
                'kind' => 'block',
                'column' => $col,
                'y0' => (float) ($b['y0'] ?? 0),
                'x0' => $x0,
                'text' => (string) ($b['text'] ?? ''),
                'inside_table' => $isInsideTable,
            ];
        }

        foreach ($tables as $t) {
            $x0 = (float) ($t['x0'] ?? 0);
            $x1 = (float) ($t['x1'] ?? 0);
            $col = ! $isTwoColumn ? 'single' : (($x0 < $pageWidth * 0.42 && $x1 > $pageWidth * 0.58) ? 'full' : ($x0 < $splitX ? 'left' : 'right'));
            $items[] = [
                'kind' => 'table',
                'table_kind' => (string) ($t['kind'] ?? 'table'),
                'column' => $col,
                'y0' => (float) ($t['y0'] ?? 0),
                'x0' => $x0,
                'text' => (string) ($t['text'] ?? ''),
                'html' => (string) ($t['html'] ?? ''),
                'rows' => is_array($t['rows'] ?? null) ? $t['rows'] : [],
                'rows_matrix' => is_array($t['rows_matrix'] ?? null) ? $t['rows_matrix'] : [],
            ];
        }

        foreach ($contextImages as $ci) {
            $bbox = is_array($ci['bbox'] ?? null) ? $ci['bbox'] : [];
            $x0 = (float) ($ci['x0'] ?? ($bbox[0] ?? 0));
            $x1 = (float) ($ci['x1'] ?? ($bbox[2] ?? 0));
            $y0 = (float) ($ci['y0'] ?? ($bbox[1] ?? 0));
            $col = (string) ($ci['col'] ?? $ci['column'] ?? '');
            if ($col === '') {
                $col = ! $isTwoColumn ? 'single' : (($x0 < $pageWidth * 0.42 && $x1 > $pageWidth * 0.58) ? 'full' : ($x0 < $splitX ? 'left' : 'right'));
            }
            $items[] = [
                'kind' => 'context_image',
                'column' => $col,
                'y0' => $y0,
                'x0' => $x0,
                'url' => (string) ($ci['url'] ?? $ci['relative_path'] ?? ''),
            ];
        }

        if (! $isTwoColumn) {
            usort($items, static fn (array $a, array $b): int => ($a['y0'] <=> $b['y0']) ?: ($a['x0'] <=> $b['x0']));

            return $items;
        }

        $colWeight = ['full' => 0, 'left' => 1, 'right' => 2, 'single' => 1];
        usort($items, static function (array $a, array $b) use ($colWeight): int {
            $wa = $colWeight[$a['column']] ?? 1;
            $wb = $colWeight[$b['column']] ?? 1;
            if ($wa !== $wb) {
                return $wa <=> $wb;
            }

            return ($a['y0'] <=> $b['y0']) ?: ($a['x0'] <=> $b['x0']);
        });

        return $items;
    }

    /**
     * Bóc 1 hoặc nhiều options từ một dòng: hỗ trợ (A)...(D)... và A. ... D. ...
     *
     * @param  array<string, mixed>  $question
     */
    private function parseOptionsFromLine(string $line, array &$question, ?string &$activeOptionLetter): bool
    {
        if (strpbrk($line, '().') === false) {
            return false;
        }

        // Nhiều options trên cùng 1 dòng: "(A) foo (B) bar" hoặc "A. foo B. bar"
        if (preg_match_all('/(?:^|\s)(?:\(([A-D])\)|([A-D])[\.\)](?=\s))\s*(.+?)(?=(?:\s+(?:\([A-D]\)|[A-D][\.\)]\s))|$)/u', $line, $multiOpts, PREG_SET_ORDER) && count($multiOpts) >= 2) {
            foreach ($multiOpts as $om) {
                $letter = strtoupper($om[1] !== '' ? $om[1] : $om[2]);
                $question['options'][$letter] = trim($om[3]);
                $activeOptionLetter = $letter;
            }

            return true;
        }

        // 1 option bắt đầu dòng: "(A) foo" hoặc "A. foo" hoặc "A) foo"
        if (preg_match('/^\s*(?:\(([A-D])\)|([A-D])[\.\)](?=\s))\s*(.+)$/u', $line, $singleOpt)) {
            $letter = strtoupper($singleOpt[1] !== '' ? $singleOpt[1] : $singleOpt[2]);
            $question['options'][$letter] = trim($singleOpt[3]);
            $activeOptionLetter = $letter;

            return true;
        }

        // Trường hợp phần đầu dòng là đoạn ngắt của option trước, theo sau bởi "(D) ..."
        if ($activeOptionLetter !== null && preg_match('/^(.+?)\s+\(([A-D])\)\s+(.+)$/u', $line, $midOpt)) {
            $prevText = (string) ($question['options'][$activeOptionLetter] ?? '');
            $question['options'][$activeOptionLetter] = trim($prevText.' '.trim($midOpt[1]));
            $nextLetter = strtoupper($midOpt[2]);
            $question['options'][$nextLetter] = trim($midOpt[3]);
            $activeOptionLetter = $nextLetter;

            return true;
        }

        return false;
    }

    private function normalizeOcrNumbersInHeader(string $line): string
    {
        return (string) preg_replace_callback('/\b(Questions|Q)\s+([lI1]\d{2})\s*([\-\–\—])\s*([lI1]\d{2})\b/iu', static function (array $m): string {
            $start = str_replace(['l', 'I'], '1', $m[2]);
            $end = str_replace(['l', 'I'], '1', $m[4]);

            return "{$m[1]} {$start}{$m[3]}{$end}";
        }, $line);
    }

    private function resolveReadingPart(int $questionNumber): string
    {
        return match (true) {
            $questionNumber >= 101 && $questionNumber <= 130 => 'PART5',
            $questionNumber >= 131 && $questionNumber <= 146 => 'PART6',
            default => 'PART7',
        };
    }

    /**
     * @param  list<array<string, mixed>>  $images
     * @param  array<int, bool>  $usedImages
     */
    private function findNearestImage(array $images, array &$usedImages, float $targetY, float $maxDistance): ?string
    {
        $bestIdx = null;
        $bestDist = $maxDistance;

        foreach ($images as $idx => $img) {
            if (! empty($usedImages[$idx])) {
                continue;
            }
            $imgCenterY = (((float) ($img['y0'] ?? 0)) + ((float) ($img['y1'] ?? 0))) / 2.0;
            $dist = abs($targetY - $imgCenterY);
            if ($dist <= $bestDist) {
                $bestDist = $dist;
                $bestIdx = $idx;
            }
        }

        if ($bestIdx === null) {
            return null;
        }

        $usedImages[$bestIdx] = true;

        return (string) ($images[$bestIdx]['relative_path'] ?? '');
    }

    private function isBoilerplateLine(string $line): bool
    {
        return preg_match('/^(?:Directions\s*:|GO\s+ON\s+TO\s+THE\s+NEXT\s+PAGE\b.*|READING\s+TEST|STOP!\s*Do\s+not\s+turn.*|(?:ACTUAL\s+)?TEST\s+\d+.*|ETS\s+(?:TOEIC|\d{4}).*|(?:Page\s*)?\d{1,3}(?:\s*\/\s*\d{1,3})?)$/iu', $line) === 1;
    }

    private function appendText(?string $base, string $addition): string
    {
        $baseTrim = trim((string) $base);
        $addTrim = trim($addition);
        if ($baseTrim === '') {
            return $addTrim;
        }

        return $baseTrim."\n".$addTrim;
    }

    /**
     * @param  array<int, array<string, mixed>>  $questions
     */
    private function syncGroupStimulus(array &$questions, string $groupKey, string $stimulus): void
    {
        foreach ($questions as $qNum => $q) {
            if (($q['group_key'] ?? null) === $groupKey) {
                $questions[$qNum]['stimulus_text'] = $stimulus;
            }
        }
    }

    private function isExplanationTriggerLine(string $line, bool $hasOptionsAlready): bool
    {
        if (preg_match('/^(?:Giải\s*thích(?:\s*chi\s*tiết)?|Lời\s*giải|Dịch\s*nghĩa|Từ\s*vựng|Dẫn\s*chứng|Trích\s*dẫn|Evidence|Vocabulary|Tạm\s*dịch|Đáp\s*án(?:\s*đúng)?|Chọn\s*\(?[A-D]\)?|→\s*Chọn)\b/iu', $line) === 1) {
            return true;
        }

        if ($hasOptionsAlready && preg_match('/[àáạảãâầấậẩẫăằắặẳẵèéẹẻẽêềếệểễìíịỉĩòóọỏõôồốộổỗơờớợởỡùúụủũưừứựửữỳýỵỷỹđĐ]/u', $line) === 1) {
            return true;
        }

        return false;
    }

    private function extractCorrectFromExplanationLine(string $line): ?string
    {
        $trimmed = trim($line);
        if ($trimmed === '') {
            return null;
        }

        // Ưu tiên 1: Chọn (D) / Đáp án: B / Đáp án đúng: A (không bắt nhầm "Đáp án (B) sai")
        if (preg_match('/(?:→|➡)?\s*(?:Đáp\s*án(?:\s*đúng)?|Answer|Key|Correct)\s*[:\-]\s*\(?([A-D])\)?(?![^\r\n]*(?:\bsai\b|\bwrong\b|\bloại\b))/iu', $trimmed, $m) === 1) {
            return strtoupper($m[1]);
        }
        if (preg_match('/(?:→|➡)?\s*Chọn(?:\s*đáp\s*án)?\s*[:\-]?\s*\(?([A-D])\)?(?![^\r\n]*(?:\bsai\b|\bwrong\b|\bloại\b))/iu', $trimmed, $m) === 1) {
            return strtoupper($m[1]);
        }

        // Tuyệt đối không bắt nhầm "(A) ... -> Sai"
        if (preg_match('/(?:→\s*Sai|\bsai\b|\bwrong\b|\bloại\b)/iu', $trimmed) === 1) {
            return null;
        }

        // Ưu tiên 2: Chữ cái A|B|C|D đứng độc lập
        if (preg_match('/^\s*\(?([A-D])\)?\s*$/u', $trimmed, $m) === 1) {
            return strtoupper($m[1]);
        }

        return null;
    }

    /**
     * Chuyển bảng nhiều cột hoặc khung văn bản đơn (Email, Review, Notice, Form) thành HTML <table> chuẩn.
     *
     * @param  array<string, mixed>  $item
     */
    private function formatTableOrBoxAsHtml(array $item): string
    {
        $existingHtml = trim((string) ($item['html'] ?? ''));
        if ($existingHtml !== '' && stripos($existingHtml, '<table') !== false) {
            return $existingHtml;
        }

        $tableKind = (string) ($item['table_kind'] ?? 'table');
        $matrix = is_array($item['rows_matrix'] ?? null) ? $item['rows_matrix'] : [];

        if (empty($matrix) && ! empty($item['rows']) && is_array($item['rows'])) {
            foreach ($item['rows'] as $rowStr) {
                $rowStr = (string) $rowStr;
                if (str_contains($rowStr, '|')) {
                    $matrix[] = array_map('trim', explode('|', $rowStr));
                }
            }
        }

        if ($tableKind !== 'box' && ! empty($matrix) && count($matrix[0] ?? []) >= 2) {
            $header = $matrix[0];
            $body = array_slice($matrix, 1);
            $html = '<table class="table table-bordered table-sm my-2"><thead><tr>';
            foreach ($header as $cell) {
                $html .= '<th>'.htmlspecialchars((string) $cell, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</th>';
            }
            $html .= '</tr></thead>';
            if (! empty($body)) {
                $html .= '<tbody>';
                foreach ($body as $row) {
                    $html .= '<tr>';
                    foreach ($row as $cell) {
                        $html .= '<td>'.htmlspecialchars((string) $cell, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</td>';
                    }
                    $html .= '</tr>';
                }
                $html .= '</tbody>';
            }
            $html .= '</table>';

            return $html;
        }

        $rawText = trim((string) ($item['text'] ?? ''));
        if ($rawText === '') {
            return '';
        }

        $escaped = htmlspecialchars($rawText, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $escaped = str_replace(["\r\n", "\r", "\n"], '<br>', $escaped);

        return '<table class="table table-bordered my-2"><tbody><tr><td>'.$escaped.'</td></tr></tbody></table>';
    }

    private function cleanExplanationLine(string $line): string
    {
        $clean = trim($line);
        $clean = (string) preg_replace('/^(?:Giải\s*thích(?:\s*chi\s*tiết)?\s*[▲▼]?|Lời\s*giải)\s*[:\-]?\s*/iu', '', $clean);

        return trim($clean);
    }
}
