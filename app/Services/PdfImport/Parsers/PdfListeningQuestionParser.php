<?php

namespace App\Services\PdfImport\Parsers;

use App\Services\PdfImport\Contracts\ToeicPdfSectionParserInterface;

/**
 * Strategy phân tích phần TOEIC Listening (Question 1 - 100) từ layout PDF:
 * - Part 1 (1-6): Gắn ảnh theo tọa độ Y gần nhất trên trang, không tự chèn text mặc định.
 * - Part 2 (7-31): 3 lựa chọn A/B/C.
 * - Part 3 (32-70) & Part 4 (71-100): Nhóm 3 câu theo mốc "Questions X-Y" kèm graphic/bảng biểu.
 */
class PdfListeningQuestionParser implements ToeicPdfSectionParserInterface
{
    public function supportsScope(string $importScope): bool
    {
        return in_array(strtoupper($importScope), ['FULL_LR', 'LISTENING'], true);
    }

    public function parse(array $extractedDocument): array
    {
        $questions = [];
        $currentGroupKey = null;
        $currentGroupTitle = null;
        $currentGroupRangeStart = null;
        $currentGroupRangeEnd = null;
        $currentGroupStimulus = null;
        $currentGroupMedia = null;
        $activeQuestionNumber = null;
        $activeOptionLetter = null;
        $part1ContentImages = $this->collectPart1ContentImages($extractedDocument);

        foreach ($extractedDocument['pages'] ?? [] as $page) {
            $pageNo = (int) ($page['page_no'] ?? 1);
            $pageWidth = (float) ($page['width'] ?? 595.0);
            $blocks = is_array($page['blocks'] ?? null) ? $page['blocks'] : [];
            $tables = is_array($page['tables'] ?? null) ? $page['tables'] : [];
            $images = is_array($page['images'] ?? null) ? $page['images'] : [];
            foreach ($page['context_images'] ?? [] as $cImg) {
                if (! is_array($cImg)) {
                    continue;
                }
                $relPath = (string) ($cImg['relative_path'] ?? ltrim((string) ($cImg['url'] ?? ''), '/'));
                if ($relPath === '') {
                    continue;
                }
                $cImg['relative_path'] = $relPath;
                $images[] = $cImg;
            }
            $usedImages = [];

            // Ghép bảng vào danh sách phần tử có tọa độ & sắp xếp theo từng cột (trái trước -> phải sau) để không rớt options
            $splitX = $pageWidth * 0.48;
            $timelineItems = [];
            foreach ($blocks as $b) {
                $x0 = (float) ($b['x0'] ?? 0);
                $x1 = (float) ($b['x1'] ?? 0);
                $col = (string) ($b['column'] ?? '');
                if ($col === '') {
                    if ($x0 < $pageWidth * 0.42 && $x1 > $pageWidth * 0.58) {
                        $col = 'full';
                    } elseif ($x0 < $splitX) {
                        $col = 'left';
                    } else {
                        $col = 'right';
                    }
                }
                $timelineItems[] = [
                    'kind' => 'block',
                    'col_rank' => ($col === 'full' || $col === 'single') ? 0 : ($col === 'left' ? 1 : 2),
                    'y0' => (float) ($b['y0'] ?? 0),
                    'x0' => $x0,
                    'text' => (string) ($b['text'] ?? ''),
                ];
            }
            foreach ($tables as $t) {
                $x0 = (float) ($t['x0'] ?? 0);
                $x1 = (float) ($t['x1'] ?? 0);
                $colRank = ($x0 < $pageWidth * 0.42 && $x1 > $pageWidth * 0.58) ? 0 : ($x0 < $splitX ? 1 : 2);
                $timelineItems[] = [
                    'kind' => 'table',
                    'col_rank' => $colRank,
                    'y0' => (float) ($t['y0'] ?? 0),
                    'x0' => $x0,
                    'text' => (string) ($t['text'] ?? ''),
                ];
            }

            usort($timelineItems, static function (array $a, array $b): int {
                return ($a['col_rank'] <=> $b['col_rank'])
                    ?: ($a['y0'] <=> $b['y0'])
                    ?: ($a['x0'] <=> $b['x0']);
            });

            foreach ($timelineItems as $item) {
                if ($item['kind'] === 'table') {
                    $rawTableText = trim((string) $item['text']);
                    if ($rawTableText === '') {
                        continue;
                    }

                    $tableLines = preg_split('/\R/u', $rawTableText) ?: [];
                    $stimulusLines = [];
                    $questionLinesFromTable = [];
                    $inTableQuestions = false;

                    foreach ($tableLines as $tLine) {
                        $tTrim = trim(preg_replace('/\s+/u', ' ', $tLine) ?? '');
                        if ($tTrim === '') {
                            continue;
                        }
                        if (
                            $currentGroupRangeStart !== null
                            && $currentGroupRangeEnd !== null
                            && preg_match('/^(?:Question\s+|Q)?(\d{1,3})\s*[\.\)\:]\s*/iu', $tTrim, $tqm) === 1
                        ) {
                            $tNum = (int) $tqm[1];
                            if ($tNum >= $currentGroupRangeStart && $tNum <= $currentGroupRangeEnd) {
                                $inTableQuestions = true;
                            }
                        }

                        if ($inTableQuestions) {
                            $questionLinesFromTable[] = $tTrim;
                        } else {
                            $stimulusLines[] = $tTrim;
                        }
                    }

                    if ($currentGroupKey !== null && ! empty($stimulusLines)) {
                        $currentGroupStimulus = $this->appendText($currentGroupStimulus, "[Bảng/Graphic]\n".implode("\n", $stimulusLines));
                        $this->syncGroupStimulus($questions, $currentGroupKey, $currentGroupStimulus);
                    }

                    if (empty($questionLinesFromTable)) {
                        continue;
                    }

                    $lines = $questionLinesFromTable;
                } else {
                    $normalizedText = preg_replace('/(?m)^(\s*(?:Questions?|Q\.?)?\s*\d{1,3})\s*[\-\–\—]\s*\R+\s*(\d{1,3}\b)/iu', '$1 - $2', $item['text']) ?? $item['text'];
                    $lines = preg_split('/\R/u', $normalizedText) ?: [];
                }
                $blockY = $item['y0'];

                foreach ($lines as $rawLine) {
                    $line = trim(preg_replace('/\s+/u', ' ', $rawLine) ?? '');
                    if ($line === '' || $this->isBoilerplateLine($line)) {
                        continue;
                    }

                    // Dừng nếu sang vùng Reading (Part 5 trở đi: câu 101+)
                    if (preg_match('/^\s*(?:PART\s*[567]\b|READING\s+TEST\b)/iu', $line)) {
                        if (count(array_filter(array_keys($questions), 'is_string')) === 0) {
                            ksort($questions);
                        }

                        return $this->deduplicateGroupQuestions(array_values($questions));
                    }

                    // Nhận diện tiêu đề nhóm Part 3 / Part 4: "Questions 32-34 refer to..." hoặc "32 - 34" hoặc "38 - 40 M So-Jin..."
                    if (preg_match('/^(?:(?:Questions?|Q\.?)\s*)?(\d{1,3})\s*[\-\–\—]\s*(\d{1,3})\b(.*)$/iu', $line, $gm)) {
                        $start = (int) $gm[1];
                        $end = (int) $gm[2];
                        if ($start >= 101) {
                            if (count(array_filter(array_keys($questions), 'is_string')) === 0) {
                                ksort($questions);
                            }

                            return $this->deduplicateGroupQuestions(array_values($questions));
                        }
                        if ($start >= 32 && $end <= 100 && $end >= $start && ($end - $start) <= 5) {
                            $currentGroupRangeStart = $start;
                            $currentGroupRangeEnd = $end;
                            $currentGroupKey = "L_{$start}_{$end}";
                            $currentGroupTitle = "Questions {$start}-{$end}";
                            $currentGroupStimulus = null;
                            $currentGroupMedia = $this->findNearestImage($images, $usedImages, $blockY, 220.0);
                            $activeQuestionNumber = null;
                            $activeOptionLetter = null;
                            $part1ContentImages = $this->collectPart1ContentImages($extractedDocument);

                            // Nếu cùng dòng tiêu đề có dính luôn câu hỏi đầu cụm (VD: "...refer to the following chart. 98. What...")
                            $tail = trim((string) $gm[3]);
                            if (preg_match('/\b('.implode('|', range($start, $end)).')\s*[\.\)\:]\s*(.+)$/iu', $tail, $inlineQ)) {
                                $line = $inlineQ[1].'. '.$inlineQ[2];
                            } else {
                                continue;
                            }
                        }
                    }

                    // Nhận diện dòng bắt đầu câu hỏi Listening (1..100)
                    if (preg_match('/^(?:Question\s+|Q)?(\d{1,3})\s*[\.\)\:]\s*(.*)$/iu', $line, $qm)) {
                        $qNum = (int) $qm[1];
                        $stem = trim($qm[2]);

                        if ($qNum >= 101) {
                            if (count(array_filter(array_keys($questions), 'is_string')) === 0) {
                                ksort($questions);
                            }

                            return $this->deduplicateGroupQuestions(array_values($questions));
                        }

                        if ($qNum >= 1 && $qNum <= 100) {
                            $partCode = $this->resolveListeningPart($qNum);

                            if ($partCode === 'PART1' || $partCode === 'PART2') {
                                $currentGroupKey = null;
                                $currentGroupTitle = null;
                                $currentGroupRangeStart = null;
                                $currentGroupRangeEnd = null;
                                $currentGroupStimulus = null;
                                $currentGroupMedia = null;
                            } elseif ($currentGroupRangeStart !== null && $currentGroupRangeEnd !== null && ($qNum < $currentGroupRangeStart || $qNum > $currentGroupRangeEnd)) {
                                $currentGroupKey = null;
                                $currentGroupTitle = null;
                                $currentGroupRangeStart = null;
                                $currentGroupRangeEnd = null;
                                $currentGroupStimulus = null;
                                $currentGroupMedia = null;
                            }

                            // Nếu gặp câu Part 3/4 (32..100) mà chưa có tiêu đề nhóm (do mất header "32 - 34" hoặc "68 - 70"), tự mở nhóm 3 câu chuẩn ETS
                            if ($qNum >= 32 && $qNum <= 100 && $currentGroupKey === null) {
                                $gStart = 32 + 3 * intdiv($qNum - 32, 3);
                                $gEnd = min(100, $gStart + 2);
                                $currentGroupRangeStart = $gStart;
                                $currentGroupRangeEnd = $gEnd;
                                $currentGroupKey = "L_{$gStart}_{$gEnd}";
                                $currentGroupTitle = "Questions {$gStart}-{$gEnd}";
                                $currentGroupStimulus = null;
                                $currentGroupMedia = null;
                            }

                            $mediaUrl = null;
                            if ($partCode === 'PART1') {
                                // Khóa cứng gắn ảnh Part 1 tuần tự theo question_number (1..6)
                                $mediaUrl = $part1ContentImages[$qNum - 1] ?? null;
                                // Part 1 giữ nguyên stem rỗng nếu đề gốc chỉ có ảnh + số câu
                                if (preg_match('/^Look\s+at\s+the\s+picture/iu', $stem)) {
                                    $stem = '';
                                }
                            } elseif ($currentGroupKey !== null) {
                                if ($currentGroupMedia === null && preg_match('/Look\s+at\s+the\s+(?:graphic|chart|map|table|schedule|diagram|list)/iu', $stem)) {
                                    $currentGroupMedia = $this->findNearestImage($images, $usedImages, $blockY, 450.0);
                                    if ($currentGroupMedia !== null) {
                                        $this->syncGroupMedia($questions, $currentGroupKey, $currentGroupMedia);
                                    }
                                }
                                $mediaUrl = $currentGroupMedia;
                            }

                            $targetKey = $qNum;
                            $existingQ = $questions[$targetKey] ?? null;
                            if (
                                is_array($existingQ)
                                && count($existingQ['options'] ?? []) >= ($partCode === 'PART2' ? 3 : 4)
                                && trim((string) ($existingQ['content'] ?? '')) !== ''
                                && $stem !== ''
                                && mb_strtolower(trim((string) $existingQ['content'])) !== mb_strtolower($stem)
                            ) {
                                $targetKey = 'dup_'.$qNum.'_'.count($questions);
                                $existingQ = null;
                            }
                            $questions[$targetKey] = [
                                'question_number' => $qNum,
                                'source_seq' => $qNum,
                                'part_code' => $partCode,
                                'group_key' => $currentGroupKey ?? ($existingQ['group_key'] ?? null),
                                'group_title' => $currentGroupTitle ?? ($existingQ['group_title'] ?? null),
                                'stimulus_text' => $currentGroupStimulus ?? ($existingQ['stimulus_text'] ?? null),
                                'content' => $stem !== '' ? $stem : (string) ($existingQ['content'] ?? ''),
                                'options' => is_array($existingQ['options'] ?? null) ? $existingQ['options'] : [],
                                'correct_answer' => $existingQ['correct_answer'] ?? null,
                                'transcript' => $existingQ['transcript'] ?? null,
                                'explanation' => $existingQ['explanation'] ?? null,
                                'media_url' => $mediaUrl ?? ($existingQ['media_url'] ?? null),
                            ];
                            $activeQuestionNumber = $targetKey;
                            $activeOptionLetter = null;

                            continue;
                        }
                    }

                    // Nhiều lựa chọn trên cùng 1 dòng: (A) ... (B) ... (C) ... (D) ...
                    if ($activeQuestionNumber !== null && preg_match_all('/(?:^|\s)\(?([A-D])\)?[\.\)\:]\s*(.+?)(?=\s+\(?[B-D]\)?[\.\)\:]|\s*$)/su', $line, $multiOpts, PREG_SET_ORDER) && count($multiOpts) >= 2) {
                        $partCode = $questions[$activeQuestionNumber]['part_code'];
                        $allowed = $partCode === 'PART2' ? ['A', 'B', 'C'] : ['A', 'B', 'C', 'D'];
                        $isPart2Locked = $partCode === 'PART2' && (count($questions[$activeQuestionNumber]['options'] ?? []) >= 3 || max(array_keys($questions)) >= 32);
                        if (! $isPart2Locked) {
                            foreach ($multiOpts as $om) {
                                $lbl = strtoupper($om[1]);
                                if (in_array($lbl, $allowed, true) && empty($questions[$activeQuestionNumber]['options'][$lbl])) {
                                    $questions[$activeQuestionNumber]['options'][$lbl] = trim((string) preg_replace('/\s+/u', ' ', $om[2]));
                                    $activeOptionLetter = $lbl;
                                }
                            }
                        }

                        continue;
                    }

                    // Từng lựa chọn riêng dòng: (A) ... / A. ...
                    if ($activeQuestionNumber !== null && preg_match('/^\(?([A-D])\)?[\.\)\:]\s*(.+)$/u', $line, $om)) {
                        $lbl = strtoupper($om[1]);
                        $partCode = $questions[$activeQuestionNumber]['part_code'];
                        $allowed = $partCode === 'PART2' ? ['A', 'B', 'C'] : ['A', 'B', 'C', 'D'];
                        $isPart2Locked = $partCode === 'PART2' && (count($questions[$activeQuestionNumber]['options'] ?? []) >= 3 || max(array_keys($questions)) >= 32);
                        if (! $isPart2Locked && in_array($lbl, $allowed, true) && empty($questions[$activeQuestionNumber]['options'][$lbl])) {
                            $questions[$activeQuestionNumber]['options'][$lbl] = trim($om[2]);
                            $activeOptionLetter = $lbl;
                        }

                        continue;
                    }

                    // Nối tiếp nội dung phương án (A/B/C/D) bị gãy dòng hoặc ngắt trang giữa chừng
                    if ($activeQuestionNumber !== null && $activeOptionLetter !== null) {
                        $partCode = $questions[$activeQuestionNumber]['part_code'];
                        if ($partCode === 'PART2' && count($questions[$activeQuestionNumber]['options'] ?? []) >= 3 && max(array_keys($questions)) >= 30) {
                            $activeQuestionNumber = null;
                            $activeOptionLetter = null;

                            continue;
                        }
                        if (preg_match('/^(?:\([MW]-[A-Za-z]+\)|Speaker\s+\d+|Man:|Woman:|Audio\s*Script|Transcript\b|Questions?\s+\d+)/iu', $line) === 1) {
                            $activeOptionLetter = null;

                            continue;
                        }
                        $existingOpt = (string) ($questions[$activeQuestionNumber]['options'][$activeOptionLetter] ?? '');
                        $isTerminalLastOpt = in_array($activeOptionLetter, ['D', 'C'], true)
                            && (
                                mb_strlen($existingOpt, 'UTF-8') >= 80
                                || preg_match('/[\.\?\!]\s*$/u', $existingOpt) === 1
                                || mb_strlen($line, 'UTF-8') > 90
                                || preg_match('/[\.\?\!]\s+[A-Z]/u', $line) === 1
                            );
                        if ($isTerminalLastOpt) {
                            $activeOptionLetter = null;

                            continue;
                        }
                        if (preg_match('/[àáạảãâầấậẩẫăằắặẳẵèéẹẻẽêềếệểễìíịỉĩòóọỏõôồốộổỗơờớợởỡùúụủũưừứựửữỳýỵỷỹđ]/iu', $line) !== 1) {
                            $questions[$activeQuestionNumber]['options'][$activeOptionLetter] = trim($existingOpt.' '.$line);
                        }

                        continue;
                    }

                    // Nối tiếp nội dung thân câu hỏi nếu chưa vào options (xuyên trang)
                    if ($activeQuestionNumber !== null && empty($questions[$activeQuestionNumber]['options'])) {
                        $existing = (string) $questions[$activeQuestionNumber]['content'];
                        $questions[$activeQuestionNumber]['content'] = $existing === '' ? $line : ($existing.' '.$line);
                    }
                }
            }
        }

        // Nếu phát hiện ảnh Part 1 ở phần đầu đề (trang 1-4) mà không có text (A)-(D) đi kèm -> tự khởi tạo đủ 6 câu PART1 (seq 1..6)
        $part1ImagesAll = $this->collectPart1ContentImages($extractedDocument);
        if (! empty($part1ImagesAll)) {
            $part1Six = count($part1ImagesAll) > 6 ? array_slice($part1ImagesAll, -6) : $part1ImagesAll;
            for ($p1Seq = 1; $p1Seq <= 6; $p1Seq++) {
                if (! isset($questions[$p1Seq])) {
                    $questions[$p1Seq] = [
                        'question_number' => $p1Seq,
                        'part_code' => 'PART1',
                        'group_key' => null,
                        'group_title' => null,
                        'stimulus_text' => null,
                        'content' => '',
                        'options' => ['A' => '', 'B' => '', 'C' => '', 'D' => ''],
                        'correct_answer' => null,
                        'transcript' => null,
                        'explanation' => null,
                        'media_url' => $part1Six[$p1Seq - 1] ?? null,
                    ];
                } else {
                    if (empty($questions[$p1Seq]['options'])) {
                        $questions[$p1Seq]['options'] = ['A' => '', 'B' => '', 'C' => '', 'D' => ''];
                    }
                    if (empty($questions[$p1Seq]['media_url']) && isset($part1Six[$p1Seq - 1])) {
                        $questions[$p1Seq]['media_url'] = $part1Six[$p1Seq - 1];
                    }
                }
            }
        }

        if (count(array_filter(array_keys($questions), 'is_string')) === 0) {
            ksort($questions);
        }

        return $this->deduplicateGroupQuestions(array_values($questions));
    }

    /**
     * Loại bỏ bản sao trùng lặp trong cùng cụm Part 3/4 (trùng nội dung chuẩn hóa hoặc trùng seq),
     * giữ bản đầy đủ nhất.
     *
     * @param  list<array<string, mixed>>  $questions
     * @return list<array<string, mixed>>
     */
    private function deduplicateGroupQuestions(array $questions): array
    {
        $seenInGroup = [];
        $result = [];

        foreach ($questions as $q) {
            $gKey = (string) ($q['group_key'] ?? '');
            $contentNorm = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) ($q['content'] ?? ''))));
            if ($gKey !== '' && $contentNorm !== '') {
                $dupKey = $gKey.'|'.$contentNorm;
                if (isset($seenInGroup[$dupKey])) {
                    $prevIdx = $seenInGroup[$dupKey];
                    $prevOpts = count($result[$prevIdx]['options'] ?? []);
                    $currOpts = count($q['options'] ?? []);
                    if ($currOpts > $prevOpts) {
                        $result[$prevIdx]['options'] = $q['options'];
                    }

                    continue;
                }
                $seenInGroup[$dupKey] = count($result);
            }

            $result[] = $q;
        }

        return $result;
    }

    private function resolveListeningPart(int $questionNumber): string
    {
        return match (true) {
            $questionNumber >= 1 && $questionNumber <= 6 => 'PART1',
            $questionNumber >= 7 && $questionNumber <= 31 => 'PART2',
            $questionNumber >= 32 && $questionNumber <= 70 => 'PART3',
            default => 'PART4',
        };
    }

    /**
     * Thu thập tuần tự các ảnh nội dung (>= 120x120px) ở vùng Part 1 để gắn cứng cho câu 1..6.
     * Bỏ qua tuyệt đối các trang Directions / Example / Statement (C).
     *
     * @param  array<string, mixed>  $extractedDocument
     * @return list<string>
     */
    private function collectPart1ContentImages(array $extractedDocument): array
    {
        $candidates = [];

        foreach ($extractedDocument['pages'] ?? [] as $page) {
            if (! empty($page['is_directions_or_example'])) {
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
            if (preg_match('/\bpart\s*1\b/iu', $pageText) === 1 && preg_match('/(?:question\s+[1-6]\b|\b[1-6]\s*[\.\)])/iu', $pageText) !== 1) {
                continue;
            }
            if (preg_match('/\bPART\s*[2-7]\b/iu', $pageText) === 1 && preg_match('/\bPART\s*1\b/iu', $pageText) !== 1) {
                break;
            }

            $pageNo = (int) ($page['page_no'] ?? 1);
            foreach ($page['images'] ?? [] as $img) {
                $w = (int) ($img['width'] ?? 0);
                $h = (int) ($img['height'] ?? 0);
                $relPath = (string) ($img['relative_path'] ?? '');
                if ($relPath !== '' && $w >= 120 && $h >= 120) {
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

        return array_slice(array_column($candidates, 'path'), 0, 6);
    }

    /**
     * Tìm ảnh chưa dùng có khoảng cách tọa độ Y gần nhất với block câu hỏi/nhóm.
     *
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
        return preg_match('/^(?:Directions\s*:|GO\s+ON\s+TO\s+THE\s+NEXT\s+PAGE|LISTENING\s+TEST|PART\s*[1-4]\b|Mark\s+your\s+answers\s+on\s+your\s+answer\s+sheet|ETS\s+(?:TOEIC|\d{4}).*|(?:ACTUAL\s+)?TEST\s+\d+\b.*|(?:Page\s*)?\d{1,3}(?:\s*\/\s*\d{1,3})?)$/iu', $line) === 1;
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

    /**
     * @param  array<int, array<string, mixed>>  $questions
     */
    private function syncGroupMedia(array &$questions, string $groupKey, string $mediaUrl): void
    {
        foreach ($questions as $qNum => $q) {
            if (($q['group_key'] ?? null) === $groupKey && empty($q['media_url'])) {
                $questions[$qNum]['media_url'] = $mediaUrl;
            }
        }
    }
}
