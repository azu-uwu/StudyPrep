<?php

namespace App\Services\PdfImport\Parsers;

/**
 * Parser cho file PDF Đáp án + Transcript + Giải thích (1..200).
 * Hỗ trợ nhiều định dạng phổ biến:
 * - Bảng Answer Key dạng lưới: "1. (B)  2. (A)  3. C" hoặc "101. B"
 * - Bảng Script & Key 3-4 cột (STT | Transcript/Câu hỏi | Đáp án | Dịch nghĩa tiếng Việt),
 *   kể cả trường hợp ô STT bị gộp/trống qua nhiều hàng hoặc tách qua trang mới (Part 3: 32-70, Part 4: 71-100).
 * - Khối văn bản thường & Transcript nhóm "Questions 32-34 refer to...".
 */
class PdfAnswerScriptParser
{
    /**
     * @param  array<string, mixed>  $extractedDocument
     * @return array{
     *   answers: array<int, string>,
     *   transcripts: array<int, string>,
     *   explanations: array<int, string>,
     *   fallback_questions: list<array<string, mixed>>
     * }
     */
    public function parse(array $extractedDocument): array
    {
        $answers = [];
        $transcripts = [];
        $explanations = [];
        $transcriptBuffers = [];
        $explanationBuffers = [];
        $fallbackQuestions = [];

        $activeRangeStart = null;
        $activeRangeEnd = null;
        $activeQuestionNumber = null;
        $activeReadingSeq = null;
        $captureMode = null; // 'transcript' | 'explanation' | null

        // Giữ trạng thái nhóm Part 3/4 và câu Reading (101-200) xuyên suốt các bảng qua nhiều trang
        $tableState = [
            'range_start' => null,
            'range_end' => null,
            'group_key' => null,
            'group_title' => null,
            'last_q_num' => null,
            'active_reading_seq' => null,
            'pending_reading_stimulus' => [],
            'in_reading_passage_section' => false,
            'current_p7_group_key' => null,
            'current_p7_stimulus' => null,
        ];

        $pages = is_array($extractedDocument['pages'] ?? null) ? $extractedDocument['pages'] : [];
        $totalPages = count($pages);

        foreach ($pages as $page) {
            $blocks = is_array($page['blocks'] ?? null) ? $page['blocks'] : [];
            $tables = is_array($page['tables'] ?? null) ? $page['tables'] : [];

            foreach ($tables as $tbl) {
                $handledAsScriptTable = $this->parseStructuredScriptTable(
                    $tbl,
                    $answers,
                    $transcriptBuffers,
                    $explanationBuffers,
                    $fallbackQuestions,
                    $tableState
                );
                if (! $handledAsScriptTable) {
                    $this->extractGridAnswers($this->stripWatermarks((string) ($tbl['text'] ?? '')), $answers);
                }
            }

            foreach ($blocks as $block) {
                $cleanBlock = $this->stripWatermarks(str_replace("\f", "\n", (string) ($block['text'] ?? '')));
                $cleanBlock = preg_replace('/(?m)^(\s*(?:Questions?|Q\.?|Câu|Đoạn)?\s*\d{1,3})\s*[\-\–\—]\s*\R+\s*(\d{1,3}\b)/iu', '$1 - $2', $cleanBlock) ?? $cleanBlock;
                $lines = preg_split('/\R/u', $cleanBlock) ?: [];

                foreach ($lines as $rawLine) {
                    $line = trim($rawLine);
                    if ($line !== '' && (str_contains($line, '  ') || str_contains($line, "\t") || str_contains($line, "\xc2\xa0"))) {
                        $line = trim((string) preg_replace('/\s+/u', ' ', $line));
                    }
                    $isStandaloneReadingSeq = preg_match('/^(1\d{2}|200)$/u', $line, $rqm) === 1 && ((int) $rqm[1] > $totalPages || $totalPages <= 100);
                    if ($line === '' || (! $isStandaloneReadingSeq && $this->isPageNoiseLine($line))) {
                        continue;
                    }

                    // 1. Dạng lưới nhiều đáp án trên 1 dòng: "1. B  2. A  3. C  4. D" hoặc "101 (A) 102 (C)"
                    if (preg_match_all('/(?:^|\s)(\d{1,3})\s*[\.\:\-\)]?\s*\(?([A-D])\)?(?=\s+\d{1,3}\b|\s*$)/u', $line, $gridMatches, PREG_SET_ORDER) && count($gridMatches) >= 2) {
                        foreach ($gridMatches as $gm) {
                            $qNum = (int) $gm[1];
                            if ($qNum >= 1 && $qNum <= 200) {
                                $answers[$qNum] = strtoupper($gm[2]);
                            }
                        }

                        continue;
                    }

                    // 1b. Dòng đơn dạng "88 (B)" hoặc "88 (B" bị cắt mất dấu ")" ở cuối trang
                    if (preg_match('/^(\d{1,3})\s*\(([A-D])\)?\s*$/u', $line, $singleParenAns)) {
                        $qNum = (int) $singleParenAns[1];
                        if ($qNum >= 1 && $qNum <= 200) {
                            $answers[$qNum] = strtoupper($singleParenAns[2]);
                            $activeQuestionNumber = $qNum;
                            $captureMode = 'explanation';
                        }

                        continue;
                    }

                    // 2. Dòng tiêu đề nhóm Transcript hoặc đoạn đọc Reading: "Questions 32-34...", "38 - 40 M So-Jin...", hoặc mốc rút gọn "35-"
                    if (
                        preg_match('/^(?:(?:Questions?|Q\.?|Câu|Đoạn)\s*)?(\d{1,3})\s*(?:[\-\–\—~]|to|through|and|&)\s*(\d{1,3})\b(.*)$/iu', $line, $gm)
                        || preg_match('/^(\d{1,3})\s*[\-\–\—]\s*(\d{0,3})\s*$/u', $line, $gm)
                    ) {
                        $start = (int) $gm[1];
                        $end = isset($gm[2]) && $gm[2] !== '' ? (int) $gm[2] : ($start + 2);
                        if ($end < $start && $start <= 100) {
                            $end = min(100, $start + 2);
                        }
                        if ($start >= 1 && $end <= 200 && $end >= $start && ($end - $start) <= 10) {
                            $activeRangeStart = $start;
                            $activeRangeEnd = $end;
                            $activeQuestionNumber = null;
                            if ($start >= 101) {
                                $activeReadingSeq = null;
                                $captureMode = 'reading_passage';
                            } else {
                                $captureMode = 'transcript';
                                $tail = trim((string) ($gm[3] ?? ''));
                                if ($tail !== '') {
                                    $this->appendTargetText($tail, null, $activeRangeStart, $activeRangeEnd, $transcriptBuffers);
                                }
                            }

                            continue;
                        }
                    }

                    // 3. Dòng bắt đầu câu đơn trong file đáp án/script: "1. (B) ...", "Question 101: ..." hoặc số câu Reading đứng riêng dòng ("139")
                    if (preg_match('/^(?:Question\s+|Câu\s+|Q)?(\d{1,3})\s*[\.\)\:]\s*(.*)$/iu', $line, $qm) || preg_match('/^(1\d{2}|200)$/u', $line, $qm)) {
                        $qNum = (int) $qm[1];
                        $qmBody = $qm[2] ?? '';
                        if ($qNum >= 1 && $qNum <= 200) {
                            $body = trim($qmBody);
                            $activeQuestionNumber = $qNum;
                            if ($qNum >= 101 && $qNum <= 200) {
                                $activeReadingSeq = $qNum;
                            }
                            $activeRangeStart = null;
                            $activeRangeEnd = null;
                            $captureMode = 'explanation';

                            if ($qNum >= 101 && $qNum <= 200 && preg_match('/(?:^|\s)(?:\(A\)|A[\.\)]\s).*(?:\(B\)|B[\.\)]\s)/u', $body) === 1) {
                                if (($bodyAns = $this->extractAnswerLetterFromText($body)) !== null) {
                                    $answers[$qNum] = $bodyAns;
                                }
                                $this->appendReadingOptionsToFallback($qNum, $body, $fallbackQuestions);
                            } elseif (preg_match('/^\(?([A-D])\)?(?:\s+(.*))?$/u', $body, $am)) {
                                $answers[$qNum] = strtoupper($am[1]);
                                $rest = trim((string) ($am[2] ?? ''));
                                if ($rest !== '') {
                                    $this->appendLineToBuffer($explanationBuffers, $qNum, $rest);
                                }
                            } elseif (($bodyAns = $this->extractAnswerLetterFromText($body)) !== null) {
                                $answers[$qNum] = $bodyAns;
                            } elseif ($body !== '') {
                                if (preg_match('/^(?:Đáp\s*án|Answer|Key)\s*[:\-]\s*\(?([A-D])\)?(.*)$/iu', $body, $akm)) {
                                    $answers[$qNum] = strtoupper($akm[1]);
                                    $rest = trim($akm[2]);
                                    if ($rest !== '') {
                                        $this->appendLineToBuffer($explanationBuffers, $qNum, $rest);
                                    }
                                } else {
                                    $this->appendLineToBuffer($explanationBuffers, $qNum, $body);
                                }
                            }

                            continue;
                        }
                    }

                    // 4. Mốc chuyển sang Transcript / Audio Script
                    if (preg_match('/^(?:Transcript|Audio\s*Script|Script)\s*[:\-]?\s*(.*)$/iu', $line, $tm)) {
                        $captureMode = 'transcript';
                        $body = trim($tm[1]);
                        if ($body !== '') {
                            $this->appendTargetText($body, $activeQuestionNumber, $activeRangeStart, $activeRangeEnd, $transcriptBuffers);
                        }

                        continue;
                    }

                    // 5. Mốc chuyển sang Giải thích / Explanation
                    if (preg_match('/^(?:Giải\s*thích(?:\s*chi\s*tiết)?|Lời\s*giải|Dịch\s*nghĩa|Từ\s*vựng|Dẫn\s*chứng|Trích\s*dẫn|Evidence|Vocabulary|Explanation)\s*[:\-]?\s*(.*)$/iu', $line, $em)) {
                        $captureMode = 'explanation';
                        $body = trim($em[1]);
                        if ($body !== '') {
                            $this->appendTargetText($body, $activeQuestionNumber, $activeRangeStart, $activeRangeEnd, $explanationBuffers);
                        }

                        continue;
                    }

                    // 6. Dòng Đáp án riêng: "Đáp án: C" / "Answer: C" / "Chọn (B)" / "→ Chọn ( D)" / chữ cái đứng riêng đầu dòng
                    $targetSeq = $activeQuestionNumber ?? $activeReadingSeq;
                    if ($targetSeq !== null && ($ansLetter = $this->extractAnswerLetterFromText($line)) !== null) {
                        $answers[$targetSeq] = $ansLetter;
                        if ($targetSeq >= 101 && ! preg_match('/^\s*\(?\s*[A-D]\s*\)?\s*$/u', $line)) {
                            $this->appendLineToBuffer($explanationBuffers, $targetSeq, $line);
                        }

                        continue;
                    }

                    // 7. Nối tiếp nội dung Transcript hoặc Explanation đang mở
                    if ($captureMode === 'transcript') {
                        $this->appendTargetText($line, $activeQuestionNumber, $activeRangeStart, $activeRangeEnd, $transcriptBuffers);
                    } elseif ($captureMode === 'explanation' && $activeQuestionNumber !== null) {
                        // Dừng explanation ngay khi gặp mốc người nói hội thoại mới (tránh tràn transcript cụm sau vào explanation)
                        if (preg_match('/^(?:M|W|M1|M2|W1|W2|M\-Au|M\-Cn|W\-Am|W\-Br)\s*:?\s+[A-Z]/u', $line) === 1) {
                            $captureMode = 'transcript';
                            $activeQuestionNumber = null;
                            if ($activeRangeStart !== null && $activeRangeEnd !== null) {
                                $this->appendTargetText($line, null, $activeRangeStart, $activeRangeEnd, $transcriptBuffers);
                            }

                            continue;
                        }
                        $this->appendLineToBuffer($explanationBuffers, $activeQuestionNumber, $line);
                        if (
                            $activeQuestionNumber >= 101
                            && $activeQuestionNumber <= 200
                            && ! $this->looksLikeExplanationOptionText($line)
                            && count($fallbackQuestions[$activeQuestionNumber]['options'] ?? []) < 4
                        ) {
                            $this->appendReadingOptionsToFallback($activeQuestionNumber, $line, $fallbackQuestions);
                        }
                    } elseif ($captureMode === 'reading_passage' && $activeRangeStart !== null && $activeRangeStart >= 131) {
                        // Nội dung dưới tiêu đề nhóm trong file lời giải là phần dịch/gợi ý, không phải stimulus đề thi.
                        if (! $this->looksLikeVietnameseText($line)) {
                            for ($rq = $activeRangeStart; $rq <= ($activeRangeEnd ?? $activeRangeStart); $rq++) {
                                if (isset($fallbackQuestions[$rq])) {
                                    $fallbackQuestions[$rq]['stimulus_text'] = $this->appendLine(
                                        (string) ($fallbackQuestions[$rq]['stimulus_text'] ?? ''),
                                        $line
                                    );
                                }
                            }
                        }

                        continue;
                    }
                }
            }
        }

        if (! empty($tableState['pending_reading_stimulus'])) {
            $pendingReadingStimulus = implode("\n", $tableState['pending_reading_stimulus']);
            for ($stimSeq = 131; $stimSeq <= 146; $stimSeq++) {
                if (isset($fallbackQuestions[$stimSeq])) {
                    $fallbackQuestions[$stimSeq]['stimulus_text'] = $this->appendLine(
                        (string) ($fallbackQuestions[$stimSeq]['stimulus_text'] ?? ''),
                        $pendingReadingStimulus
                    );
                }
            }
        }

        foreach ($pages as $answerPage) {
            foreach (is_array($answerPage['tables'] ?? null) ? $answerPage['tables'] : [] as $answerTable) {
                $rows = is_array($answerTable['rows'] ?? null) ? $answerTable['rows'] : [];
                $inPart6 = false;
                $inPart7 = false;
                $p7Stimulus = '';
                $seenP7Question = false;
                foreach ($rows as $answerRow) {
                    $rowText = trim(strip_tags((string) $answerRow));
                    if (preg_match('/^PART\s*6\b/iu', $rowText) === 1) {
                        $inPart6 = true;
                        $inPart7 = false;
                        $p7Stimulus = '';
                        $seenP7Question = false;

                        continue;
                    }
                    if (preg_match('/^PART\s*7\b/iu', $rowText) === 1) {
                        $inPart6 = false;
                        $inPart7 = true;
                        $p7Stimulus = '';
                        $seenP7Question = false;

                        continue;
                    }
                    if ($rowText === '') {
                        continue;
                    }
                    if (preg_match('/^(\d{1,3})\s*\|/u', $rowText, $rowSeqMatch) === 1) {
                        $qSeq = (int) $rowSeqMatch[1];
                        if ($inPart7 && $qSeq >= 147 && $qSeq <= 200 && $p7Stimulus !== '' && isset($fallbackQuestions[$qSeq])) {
                            $fallbackQuestions[$qSeq]['stimulus_text'] = $this->appendLine(
                                (string) ($fallbackQuestions[$qSeq]['stimulus_text'] ?? ''),
                                $p7Stimulus
                            );
                            $seenP7Question = true;
                        }

                        continue;
                    }
                    if ($inPart6) {
                        for ($stimSeq = 131; $stimSeq <= 146; $stimSeq++) {
                            if (isset($fallbackQuestions[$stimSeq])) {
                                $fallbackQuestions[$stimSeq]['stimulus_text'] = $this->appendLine(
                                    (string) ($fallbackQuestions[$stimSeq]['stimulus_text'] ?? ''),
                                    $rowText
                                );
                            }
                        }
                    } elseif ($inPart7) {
                        if ($seenP7Question) {
                            $p7Stimulus = $rowText;
                            $seenP7Question = false;
                        } else {
                            $p7Stimulus = $this->appendLine($p7Stimulus, $rowText);
                        }
                    }
                }
            }
        }

        foreach ($transcriptBuffers as $qNum => $lines) {
            if (! empty($lines)) {
                $deduped = $this->deduplicateBlockText(implode("\n", $lines));
                if ($deduped !== '') {
                    $transcripts[$qNum] = $deduped;
                }
            }
        }
        foreach ($explanationBuffers as $qNum => $lines) {
            if (! empty($lines)) {
                $explanations[$qNum] = implode("\n", $lines);
            }
        }
        foreach ($explanations as $qNum => $expText) {
            $cleanedExp = $this->cleanExplanationText((string) $expText, $fallbackQuestions[$qNum] ?? null);
            $cleanedExp = $this->deduplicateBlockText($cleanedExp);
            if ($cleanedExp !== '') {
                $explanations[$qNum] = $cleanedExp;
            } else {
                unset($explanations[$qNum]);
            }
        }
        foreach ($transcripts as $qNum => $trText) {
            $transcripts[$qNum] = $this->deduplicateBlockText((string) $trText);
        }

        // Bắt buộc giữ đủ 6 câu Part 1 (seq = 1..6) nếu file Script/Key có bất kỳ dữ liệu Part 1 nào
        $hasPart1InScript = false;
        for ($p1 = 1; $p1 <= 6; $p1++) {
            if (isset($fallbackQuestions[$p1]) || isset($answers[$p1]) || isset($transcripts[$p1]) || isset($explanations[$p1])) {
                $hasPart1InScript = true;
                break;
            }
        }
        if ($hasPart1InScript) {
            for ($p1 = 1; $p1 <= 6; $p1++) {
                $existingP1 = $fallbackQuestions[$p1] ?? null;
                $optsP1 = is_array($existingP1['options'] ?? null) ? $existingP1['options'] : [];
                $trP1 = (string) ($transcripts[$p1] ?? '');
                if (count($optsP1) < 4 && $trP1 !== '') {
                    if (preg_match_all('/(?:^|\s)(?:\(([A-D])\)|([A-D])[\.\)])\s*(.+?)(?=(?:\s+(?:\([A-D]\)|[A-D][\.\)]))|\s*$)/su', $trP1, $om, PREG_SET_ORDER)) {
                        foreach ($om as $m) {
                            $lbl = strtoupper($m[1] !== '' ? $m[1] : $m[2]);
                            $val = trim((string) preg_replace('/\s+/u', ' ', $m[3]));
                            if (in_array($lbl, ['A', 'B', 'C', 'D'], true) && empty($optsP1[$lbl]) && $val !== '' && ! $this->looksLikeExplanationOptionText($val)) {
                                $optsP1[$lbl] = $val;
                            }
                        }
                    }
                }
                ksort($optsP1);
                $fallbackQuestions[$p1] = [
                    'question_number' => $p1,
                    'part_code' => 'PART1',
                    'group_key' => null,
                    'group_title' => null,
                    'stimulus_text' => null,
                    'content' => '',
                    'options' => $optsP1,
                    'correct_answer' => $answers[$p1] ?? ($existingP1['correct_answer'] ?? null),
                    'transcript' => $trP1 !== '' ? $trP1 : ($existingP1['transcript'] ?? null),
                    'explanation' => $explanations[$p1] ?? ($existingP1['explanation'] ?? null),
                    'media_url' => $existingP1['media_url'] ?? null,
                ];
            }
        }

        ksort($answers);
        ksort($transcripts);
        ksort($explanations);
        ksort($fallbackQuestions);

        // Chuẩn hóa group_key & group_title cho các cụm Part 7 fallback ("R_P7_FB_{start}" -> "R_P7_{start}_{end}")
        $p7GroupRanges = [];
        foreach ($fallbackQuestions as $qNum => $fq) {
            $gk = (string) ($fq['group_key'] ?? '');
            if (str_starts_with($gk, 'R_P7_FB_')) {
                $p7GroupRanges[$gk]['min'] = isset($p7GroupRanges[$gk]['min']) ? min($p7GroupRanges[$gk]['min'], $qNum) : $qNum;
                $p7GroupRanges[$gk]['max'] = isset($p7GroupRanges[$gk]['max']) ? max($p7GroupRanges[$gk]['max'], $qNum) : $qNum;
            }
        }
        foreach ($fallbackQuestions as $qNum => $fq) {
            $gk = (string) ($fq['group_key'] ?? '');
            if (isset($p7GroupRanges[$gk])) {
                $min = $p7GroupRanges[$gk]['min'];
                $max = $p7GroupRanges[$gk]['max'];
                $fallbackQuestions[$qNum]['group_key'] = "R_P7_{$min}_{$max}";
                $fallbackQuestions[$qNum]['group_title'] = "Questions {$min}-{$max}";
            }
        }

        return [
            'answers' => $answers,
            'transcripts' => $transcripts,
            'explanations' => $explanations,
            'fallback_questions' => array_values($fallbackQuestions),
        ];
    }

    /**
     * Bóc tách bảng Script & Key dạng cột: STT | Transcript / Câu hỏi | Đáp án | Dịch nghĩa tiếng Việt.
     * Tự động nhận diện và gắn các bảng Graphic (2 cột: Day|Time|Activity, Location|Grams...) vào stimulus_text.
     *
     * @param  array<string, mixed>  $tbl
     * @param  array<int, string>  $answers
     * @param  array<int, string>  $transcripts
     * @param  array<int, string>  $explanations
     * @param  array<int, array<string, mixed>>  $fallbackQuestions
     * @param  array{range_start: ?int, range_end: ?int, group_key: ?string, group_title: ?string, last_q_num: ?int}  $tableState
     */
    private function parseStructuredScriptTable(
        array $tbl,
        array &$answers,
        array &$transcripts,
        array &$explanations,
        array &$fallbackQuestions,
        array &$tableState
    ): bool {
        $rows = $tbl['rows'] ?? [];
        if (empty($rows)) {
            return false;
        }

        // Nếu là bảng Graphic nhỏ (VD: "Day | Time | Activity", "Location | Grams per Ton", "Tenant | Floors")
        // nằm xen giữa cụm Part 3/4 -> gắn vào stimulus_text của cụm hiện tại, không làm ngắt cụm.
        $firstRowCells = array_map('trim', explode('|', $this->stripWatermarks((string) $rows[0])));
        $firstColNorm = (string) preg_replace('/\s+/u', '', $firstRowCells[0] ?? '');
        $looksLikeGraphicTable = count($firstRowCells) >= 2
            && count($firstRowCells) <= 3
            && $firstColNorm !== ''
            && preg_match('/^(?:\d{1,3}(?:[\-\–\—]\d{1,3})?|STT|No\.?|Question)$/iu', $firstColNorm) !== 1
            && count($rows) <= 10;

        if ($looksLikeGraphicTable && $tableState['range_start'] !== null && $tableState['range_end'] !== null) {
            $graphicText = "[Bảng biểu]\n".$this->stripWatermarks((string) ($tbl['text'] ?? implode("\n", $rows)));
            for ($q = $tableState['range_start']; $q <= $tableState['range_end']; $q++) {
                if ($q >= 131) {
                    continue;
                }
                if (isset($fallbackQuestions[$q])) {
                    $fallbackQuestions[$q]['stimulus_text'] = $this->appendLine(
                        (string) ($fallbackQuestions[$q]['stimulus_text'] ?? ''),
                        $graphicText
                    );
                }
            }

            return true;
        }

        $handledStructuredRows = false;

        foreach ($rows as $rowStr) {
            $cleanRow = $this->stripWatermarks((string) $rowStr);
            $cells = array_map('trim', explode('|', $cleanRow));
            if (count($cells) < 3) {
                $joinedRow = trim(implode(' ', array_filter($cells, static fn (string $c): bool => $c !== '')));
                if ($joinedRow !== '' && ! $this->isPageNoiseLine($joinedRow) && $tableState['range_start'] === null) {
                    if (preg_match('/^PART\s*[67]\b/iu', $joinedRow) === 1) {
                        $tableState['in_reading_passage_section'] = true;
                        $tableState['active_reading_seq'] = null;
                    } elseif (! empty($tableState['in_reading_passage_section']) || ($tableState['active_reading_seq'] ?? 0) >= 130 || preg_match('/^(?:Dịch\s*:|To\s*:|From\s*:|Subject\s*:)/iu', $joinedRow) === 1) {
                        $tableState['in_reading_passage_section'] = true;
                        $tableState['pending_reading_stimulus'][] = $joinedRow;
                        $tableState['active_reading_seq'] = null;
                    }
                }

                continue;
            }
            $handledStructuredRows = true;

            $sttCell = (string) preg_replace('/\s+/u', '', $cells[0]);
            $mainCell = $cells[1] ?? '';
            $ansCell = $cells[2] ?? '';
            $vnCell = $cells[3] ?? '';

            if (preg_match('/^(?:STT|No\.?|Question)$/iu', $sttCell)) {
                continue;
            }

            // Nếu cột 1 trống do câu hỏi bị ngắt trang giữa chừng (Part 3/4 hoặc Reading 101-200)
            if ($sttCell === '') {
                if ($tableState['range_start'] !== null && $tableState['range_end'] !== null) {
                    $this->extractInlineAnswers($ansCell, $answers);
                    $this->processGroupCellContent(
                        $mainCell,
                        $vnCell,
                        $tableState['range_start'],
                        $tableState['range_end'],
                        (string) $tableState['group_key'],
                        (string) $tableState['group_title'],
                        $transcripts,
                        $explanations,
                        $fallbackQuestions,
                        $tableState['last_q_num']
                    );

                    continue;
                }

                $activeReadingSeq = $tableState['active_reading_seq'] ?? null;
                if ($activeReadingSeq !== null && $activeReadingSeq >= 101 && $activeReadingSeq <= 200) {
                    $ansLetter = $this->extractAnswerLetterFromText($ansCell)
                        ?? $this->extractAnswerLetterFromText($mainCell)
                        ?? $this->extractAnswerLetterFromText($vnCell);
                    if ($ansLetter !== null) {
                        $answers[$activeReadingSeq] = $ansLetter;
                    }
                    if ($ansCell !== '') {
                        $this->appendLineToBuffer($explanations, $activeReadingSeq, $ansCell);
                    }
                    if ($vnCell !== '') {
                        $this->appendLineToBuffer($explanations, $activeReadingSeq, $vnCell);
                    }
                    if ($mainCell !== '') {
                        $this->appendReadingOptionsToFallback($activeReadingSeq, $mainCell, $fallbackQuestions);
                    }

                    continue;
                }

                // Nối tiếp câu Part 1 / Part 2 (<= 31) bị cắt trang trong bảng script
                $lastQ = $tableState['last_q_num'] ?? null;
                if ($lastQ !== null && $lastQ >= 1 && $lastQ <= 31 && isset($fallbackQuestions[$lastQ])) {
                    $ansLetter = $this->extractAnswerLetterFromText($ansCell);
                    if ($ansLetter !== null && empty($answers[$lastQ])) {
                        $answers[$lastQ] = $ansLetter;
                    }
                    if ($vnCell !== '') {
                        $this->appendLineToBuffer($explanations, $lastQ, $vnCell);
                    }
                    if ($mainCell !== '') {
                        $this->appendContinuationToFallbackQuestion($fallbackQuestions[$lastQ], $mainCell);
                    }

                    continue;
                }
            }

            // Nhóm câu Part 3/4: "32-34", "62-64", "98-100" hoặc cụm Reading "147-148"
            if (preg_match('/^(\d{1,3})[\-\–\—](\d{1,3})$/', $sttCell, $rm)) {
                $rStart = (int) $rm[1];
                $rEnd = (int) $rm[2];
                if ($rStart >= 101) {
                    $tableState['range_start'] = null;
                    $tableState['range_end'] = null;
                    $tableState['group_key'] = null;
                    $tableState['group_title'] = null;
                    $tableState['active_reading_seq'] = null;

                    continue;
                }

                $groupKey = "SCRIPT_{$rStart}_{$rEnd}";
                $groupTitle = "Questions {$rStart}-{$rEnd}";

                $tableState['range_start'] = $rStart;
                $tableState['range_end'] = $rEnd;
                $tableState['group_key'] = $groupKey;
                $tableState['group_title'] = $groupTitle;

                $this->extractInlineAnswers($ansCell, $answers);
                $this->processGroupCellContent(
                    $mainCell,
                    $vnCell,
                    $rStart,
                    $rEnd,
                    $groupKey,
                    $groupTitle,
                    $transcripts,
                    $explanations,
                    $fallbackQuestions,
                    $tableState['last_q_num']
                );

                continue;
            }

            // Hỗ trợ ô STT chứa nhiều số câu Reading gộp trên nhiều dòng (VD: "149.\n150:" trong RC 1.pdf)
            if (preg_match_all('/\b(1\d{2}|200)\b/', $cells[0], $multiSeqMatches) && count($multiSeqMatches[1]) >= 2) {
                $seqList = array_map('intval', $multiSeqMatches[1]);
                $ansLines = array_values(array_filter(
                    preg_split('/\R/u', trim($ansCell)) ?: [],
                    static fn (string $l): bool => trim($l) !== ''
                ));
                $this->extractInlineAnswers($ansCell, $answers);
                foreach ($seqList as $sIdx => $qNum) {
                    if ($qNum < 101 || $qNum > 200) {
                        continue;
                    }
                    if (empty($answers[$qNum]) && isset($ansLines[$sIdx])) {
                        $lineAns = $this->extractAnswerLetterFromText($ansLines[$sIdx]);
                        if ($lineAns !== null) {
                            $answers[$qNum] = $lineAns;
                        }
                    }
                    if ($ansCell !== '') {
                        $this->appendLineToBuffer($explanations, $qNum, $ansCell);
                    }
                    if ($vnCell !== '') {
                        $this->appendLineToBuffer($explanations, $qNum, $vnCell);
                    }
                    $tableState['active_reading_seq'] = $qNum;
                    $tableState['last_q_num'] = $qNum;
                }

                continue;
            }

            // Câu đơn Part 1 (1-6), Part 2 (7-31) hoặc ô STT chỉ ghi số đầu cụm (32..100) hoặc 101..200 (kể cả "149.", "150:")
            $sttNormSingle = (string) preg_replace('/[\.\:\)]+$/u', '', $sttCell);
            if (preg_match('/^(\d{1,3})$/', $sttNormSingle, $sm)) {
                $qNum = (int) $sm[1];
                if ($qNum < 1 || $qNum > 200) {
                    continue;
                }

                if ($qNum >= 32 && $qNum <= 100) {
                    $tableState['range_start'] = $qNum;
                    $tableState['range_end'] = min(100, $qNum + 2);
                    $tableState['group_key'] = "SCRIPT_{$tableState['range_start']}_{$tableState['range_end']}";
                    $tableState['group_title'] = "Questions {$tableState['range_start']}-{$tableState['range_end']}";
                    $tableState['active_reading_seq'] = null;
                } elseif ($qNum >= 101 && $qNum <= 200) {
                    $tableState['range_start'] = null;
                    $tableState['range_end'] = null;
                    $tableState['group_key'] = null;
                    $tableState['group_title'] = null;
                    $tableState['active_reading_seq'] = $qNum;
                } else {
                    $tableState['range_start'] = null;
                    $tableState['range_end'] = null;
                    $tableState['group_key'] = null;
                    $tableState['group_title'] = null;
                    $tableState['active_reading_seq'] = null;
                }

                $prevQ = $tableState['last_q_num'];
                if (
                    $qNum >= 101
                    && $prevQ !== null
                    && $prevQ === $qNum - 1
                    && empty($answers[$prevQ])
                    && preg_match('/^\s*\(?\s*([A-D])\s*\)?\s*\R+(.+)$/su', $ansCell, $spillMatch)
                ) {
                    $spilledLetter = strtoupper($spillMatch[1]);
                    $answers[$prevQ] = $spilledLetter;
                    if (isset($fallbackQuestions[$prevQ])) {
                        $fallbackQuestions[$prevQ]['correct_answer'] = $spilledLetter;
                    }
                    $ansCell = trim($spillMatch[2]);
                }

                $ansLetter = $this->extractAnswerLetterFromText($ansCell);
                if ($ansLetter === null && ($qNum <= 6 || $qNum >= 101)) {
                    $ansLetter = $this->extractAnswerLetterFromText($mainCell) ?? $this->extractAnswerLetterFromText($vnCell);
                }
                if ($ansLetter !== null) {
                    $answers[$qNum] = $ansLetter;
                }

                if ($qNum >= 101 && $qNum <= 200) {
                    if ($ansCell !== '') {
                        $this->appendLineToBuffer($explanations, $qNum, $ansCell);
                    }
                    if ($vnCell !== '') {
                        $this->appendLineToBuffer($explanations, $qNum, $vnCell);
                    }
                    $this->extractSingleQuestionFromCell($qNum, $mainCell, $fallbackQuestions);
                    if ($ansLetter !== null && isset($fallbackQuestions[$qNum])) {
                        $fallbackQuestions[$qNum]['correct_answer'] = $ansLetter;
                    }
                    if (! empty($tableState['pending_reading_stimulus']) && $qNum >= 131) {
                        $stimText = implode("\n", $tableState['pending_reading_stimulus']);
                        if ($qNum >= 147) {
                            $tableState['pending_reading_stimulus'] = [];
                        }
                        if ($qNum < 147 || ! $this->looksLikeVietnameseText($stimText)) {
                            if ($qNum >= 147) {
                                $tableState['current_p7_group_key'] = "R_P7_FB_{$qNum}";
                                $tableState['current_p7_stimulus'] = $stimText;
                            } else {
                                $fallbackQuestions[$qNum]['stimulus_text'] = $stimText;
                                for ($stimSeq = 131; $stimSeq <= 146; $stimSeq++) {
                                    if (isset($fallbackQuestions[$stimSeq])) {
                                        $fallbackQuestions[$stimSeq]['stimulus_text'] = $stimText;
                                    }
                                }
                            }
                        }
                    }
                    $tableState['last_q_num'] = $qNum;
                } else {
                    $this->appendLineToBuffer($transcripts, $qNum, $mainCell);
                    if ($vnCell !== '') {
                        $this->appendLineToBuffer($explanations, $qNum, $vnCell);
                    }

                    if ($qNum <= 31) {
                        $this->extractSingleQuestionFromCell($qNum, $mainCell, $fallbackQuestions);
                        if ($ansLetter !== null && isset($fallbackQuestions[$qNum])) {
                            $fallbackQuestions[$qNum]['correct_answer'] = $ansLetter;
                        }
                        $tableState['last_q_num'] = $qNum;
                    } else {
                        $this->processGroupCellContent(
                            $mainCell,
                            $vnCell,
                            (int) $tableState['range_start'],
                            (int) $tableState['range_end'],
                            (string) $tableState['group_key'],
                            (string) $tableState['group_title'],
                            $transcripts,
                            $explanations,
                            $fallbackQuestions,
                            $tableState['last_q_num']
                        );
                    }
                }
            }
        }

        return $handledStructuredRows;
    }

    /**
     * @param  array<int, string>  $transcripts
     * @param  array<int, string>  $explanations
     * @param  array<int, array<string, mixed>>  $fallbackQuestions
     */
    private function processGroupCellContent(
        string $mainCell,
        string $vnCell,
        int $rStart,
        int $rEnd,
        string $groupKey,
        string $groupTitle,
        array &$transcripts,
        array &$explanations,
        array &$fallbackQuestions,
        ?int &$lastQNum
    ): void {
        if ($mainCell === '') {
            return;
        }

        // Kiểm tra xem cột 2 có chứa câu hỏi hoặc options bị tách trang của nhóm [rStart..rEnd] hay không
        $hasQuestionInRange = false;
        for ($q = $rStart; $q <= $rEnd; $q++) {
            if (preg_match('/(?:^|\s)'.$q.'\s*[\.\)]\s*\S/u', $mainCell) === 1) {
                $hasQuestionInRange = true;
                break;
            }
        }
        $hasLeadingOptions = preg_match('/^\s*(?:\([A-D]\)|[A-D][\.\)])/u', $mainCell) === 1;

        if ($hasQuestionInRange || $hasLeadingOptions) {
            $this->extractQuestionsFromBlock($mainCell, $rStart, $rEnd, $groupKey, $groupTitle, $fallbackQuestions, $lastQNum);
            if ($vnCell !== '') {
                $splitByQ = $this->splitExplanationByQuestionNumbers($vnCell, $rStart, $rEnd);
                if ($splitByQ !== []) {
                    foreach ($splitByQ as $qNum => $qVn) {
                        $this->appendLineToBuffer($explanations, $qNum, $qVn);
                    }
                } elseif ($lastQNum !== null && $lastQNum >= $rStart && $lastQNum <= $rEnd) {
                    $this->appendLineToBuffer($explanations, $lastQNum, $vnCell);
                }
            }
        } elseif ($lastQNum !== null && $lastQNum >= $rStart && $lastQNum <= $rEnd && isset($fallbackQuestions[$lastQNum]) && $this->looksLikeQuestionContinuation($fallbackQuestions[$lastQNum], $mainCell)) {
            $this->appendContinuationToFallbackQuestion($fallbackQuestions[$lastQNum], $mainCell);
            if ($vnCell !== '') {
                $this->appendLineToBuffer($explanations, $lastQNum, $vnCell);
            }
        } else {
            // Chỉ giữ nguyên văn lời thoại tiếng Anh trong transcript để chạy TTS;
            // đoạn dịch hội thoại tiếng Việt (Nam: ... Nữ: ...) chuyển xuống đầu explanation của câu đầu cụm.
            for ($q = $rStart; $q <= $rEnd; $q++) {
                $this->appendLineToBuffer($transcripts, $q, $mainCell);
            }
            if ($vnCell !== '') {
                $existingFirstExp = $explanations[$rStart] ?? [];
                array_unshift($existingFirstExp, trim($vnCell));
                $explanations[$rStart] = $existingFirstExp;
            }
        }
    }

    /**
     * Tách phần giải thích/dịch theo từng số thứ tự câu hỏi trong dải [rStart..rEnd].
     *
     * @return array<int, string>
     */
    private function splitExplanationByQuestionNumbers(string $vnText, int $rStart, int $rEnd): array
    {
        $range = range($rStart, $rEnd);
        $alt = implode('|', $range);
        if (preg_match_all('/(?:^|\R|\s)('.$alt.')\s*[\.\)\:]\s*(.+?)(?=(?:\R|\s)(?:'.$alt.')\s*[\.\)\:]\s*|\z)/su', trim($vnText), $matches, PREG_SET_ORDER) === false || empty($matches)) {
            return [];
        }

        $out = [];
        foreach ($matches as $m) {
            $qNum = (int) $m[1];
            $body = trim((string) $m[2]);
            if ($qNum >= $rStart && $qNum <= $rEnd && $body !== '') {
                $out[$qNum] = isset($out[$qNum]) ? ($out[$qNum]."\n".$body) : $body;
            }
        }

        return $out;
    }

    /**
     * @param  array<int, array<string, mixed>>  $fallbackQuestions
     */
    private function extractSingleQuestionFromCell(int $qNum, string $cellText, array &$fallbackQuestions): void
    {
        $partCode = match (true) {
            $qNum <= 6 => 'PART1',
            $qNum <= 31 => 'PART2',
            $qNum <= 70 => 'PART3',
            $qNum <= 100 => 'PART4',
            $qNum <= 130 => 'PART5',
            $qNum <= 146 => 'PART6',
            default => 'PART7',
        };
        $allowed = $partCode === 'PART2' ? ['A', 'B', 'C'] : ['A', 'B', 'C', 'D'];
        $options = [];

        if (preg_match_all('/(?:^|\s)(?:\(([A-D])\)|([A-D])[\.\)](?=\s))\s*(.+?)(?=(?:\s+(?:\([A-D]\)|[A-D][\.\)]\s))|$)/su', $cellText, $om, PREG_SET_ORDER)) {
            foreach ($om as $m) {
                $lbl = strtoupper($m[1] !== '' ? $m[1] : $m[2]);
                $optVal = trim((string) preg_replace('/\s+/u', ' ', $m[3]));
                if (in_array($lbl, $allowed, true) && $optVal !== '' && ! $this->looksLikeExplanationOptionText($optVal)) {
                    $options[$lbl] = $optVal;
                }
            }
        }

        $stem = '';
        if ($partCode !== 'PART1') {
            if (preg_match('/(?:^|\s)(?:\(A\)|A[\.\)])\s*/u', $cellText, $posMatch, PREG_OFFSET_CAPTURE) === 1) {
                $stem = trim(substr($cellText, 0, (int) $posMatch[0][1]));
            } else {
                $stem = trim($cellText);
            }
        }

        $fallbackQuestions[$qNum] = [
            'question_number' => $qNum,
            'part_code' => $partCode,
            'group_key' => null,
            'group_title' => null,
            'stimulus_text' => null,
            'content' => $stem,
            'options' => $options,
            'correct_answer' => null,
            'transcript' => null,
            'explanation' => null,
            'media_url' => null,
        ];
    }

    /**
     * Bóc tách đủ 3 câu (rStart..rEnd) trong Part 3/4, hỗ trợ trường hợp câu bị ngắt trang giữa chừng.
     *
     * @param  array<int, array<string, mixed>>  $fallbackQuestions
     */
    private function extractQuestionsFromBlock(
        string $text,
        int $rStart,
        int $rEnd,
        string $groupKey,
        string $groupTitle,
        array &$fallbackQuestions,
        ?int &$lastQNum = null
    ): void {
        $partCode = match (true) {
            $rStart <= 70 => 'PART3',
            $rStart <= 100 => 'PART4',
            $rStart <= 146 => 'PART6',
            default => 'PART7',
        };

        // Nếu đầu ô có các options bị ngắt trang hoặc chữ bị rớt dòng từ câu trước (VD: "(D) Near..." hoặc "celebrations")
        if ($lastQNum !== null && isset($fallbackQuestions[$lastQNum])) {
            $firstQPos = null;
            if (preg_match('/(?:^|\s)('.implode('|', range($rStart, $rEnd)).')\s*\.\s+/u', $text, $fm, PREG_OFFSET_CAPTURE) === 1) {
                $firstQPos = (int) $fm[0][1];
            }
            $prefix = $firstQPos !== null ? trim(substr($text, 0, $firstQPos)) : trim($text);
            if ($prefix !== '') {
                $this->appendContinuationToFallbackQuestion($fallbackQuestions[$lastQNum], $prefix);
            }
        }

        $rangeNums = range($rStart, $rEnd);
        $numAlternation = implode('|', $rangeNums);
        if (! preg_match_all('/(?:^|\s)('.$numAlternation.')\s*[\.\)]\s*(?=\S)/u', $text, $qMatches, PREG_OFFSET_CAPTURE)) {
            return;
        }

        $segments = [];
        $matchCount = count($qMatches[0]);
        for ($i = 0; $i < $matchCount; $i++) {
            $q = (int) $qMatches[1][$i][0];
            $bodyStart = (int) $qMatches[0][$i][1] + strlen($qMatches[0][$i][0]);
            $bodyEnd = ($i + 1 < $matchCount) ? (int) $qMatches[0][$i + 1][1] : strlen($text);
            $segments[$q] = trim(substr($text, $bodyStart, max(0, $bodyEnd - $bodyStart)));
        }

        foreach ($rangeNums as $q) {
            if (! isset($segments[$q]) || $segments[$q] === '') {
                continue;
            }

            $qBody = $segments[$q];
            $stem = $qBody;
            if (preg_match('/(?:^|\s)(?:\(A\)|A[\.\)])\s*/u', $qBody, $posMatch, PREG_OFFSET_CAPTURE) === 1) {
                $stem = trim(substr($qBody, 0, (int) $posMatch[0][1]));
            }
            $options = [];
            if (preg_match_all('/(?:^|\s)(?:\(([A-D])\)|([A-D])[\.\)])\s*(.+?)(?=(?:\s+(?:\([A-D]\)|[A-D][\.\)]))|$)/su', $qBody, $om, PREG_SET_ORDER)) {
                foreach ($om as $m) {
                    $lbl = strtoupper($m[1] !== '' ? $m[1] : $m[2]);
                    $options[$lbl] = trim((string) preg_replace('/\s+/u', ' ', $m[3]));
                }
            }

            $existing = $fallbackQuestions[$q] ?? null;
            $fallbackQuestions[$q] = [
                'question_number' => $q,
                'part_code' => $partCode,
                'group_key' => $groupKey,
                'group_title' => $groupTitle,
                'stimulus_text' => $existing['stimulus_text'] ?? null,
                'content' => $stem !== '' ? $stem : ($existing['content'] ?? ''),
                'options' => array_merge($existing['options'] ?? [], $options),
                'correct_answer' => null,
                'transcript' => null,
                'explanation' => null,
                'media_url' => null,
            ];
            $lastQNum = $q;
        }
    }

    private function extractAnswerLetterFromText(string $text): ?string
    {
        $trimmed = trim($text);
        if ($trimmed === '') {
            return null;
        }

        // Ưu tiên 1: Dòng chốt đáp án chính thức ("Đáp án đúng: A", "Đáp án: B", "Chọn (D)", "→ Chọn ( D)", "=> C")
        if (preg_match('/(?:→|➡|=>)?\s*(?:Đáp\s*án(?:\s*đúng)?|Answer|Key|Correct)\s*[:\-]\s*\(?\s*([A-D])\s*\)?(?![^\r\n●]{0,30}(?:\bsai\b|\bwrong\b|\bloại\b))/iu', $trimmed, $m)) {
            return strtoupper($m[1]);
        }
        if (preg_match('/(?:→|➡|=>)?\s*Chọn(?:\s*đáp\s*án)?\s*[:\-]?\s*\(?\s*([A-D])\s*\)?(?![^\r\n●]{0,30}(?:\bsai\b|\bwrong\b|\bloại\b))/iu', $trimmed, $m)) {
            return strtoupper($m[1]);
        }
        if (preg_match('/(?:→|➡|=>)\s*\(?\s*([A-D])\s*\)?(?![^\r\n●]{0,30}(?:\bsai\b|\bwrong\b|\bloại\b))/iu', $trimmed, $m)) {
            return strtoupper($m[1]);
        }

        // Ưu tiên 2: Chữ cái đứng độc lập một mình (A / (A) / B / ( B)...), hoặc đứng riêng 1 dòng trong ô Part 7 (VD: câu 168, 172), hoặc "B Điều gì...?"
        if (preg_match('/^\s*\(?\s*([A-D])\s*\)?\s*$/u', $trimmed, $m)) {
            return strtoupper($m[1]);
        }
        if (preg_match('/(?:^|\R)\s*\(?\s*([A-D])\s*\)?\s*(?=\R|$)/u', $trimmed, $m)) {
            return strtoupper($m[1]);
        }
        // Ưu tiên 3: Đáp án đánh dấu * ("*(A)" hoặc "(A)*")
        if (preg_match('/(?:\*\s*\(?\s*([A-D])\s*\)?|\(\s*([A-D])\s*\)\s*\*)/u', $trimmed, $m)) {
            $starLetter = $m[1] !== '' ? $m[1] : ($m[2] ?? '');
            if ($starLetter !== '') {
                return strtoupper($starLetter);
            }
        }
        if (preg_match('/(?:^|\R)\s*([A-D])\s+(?=[^\r\n]*\?)/u', $trimmed, $m)) {
            return strtoupper($m[1]);
        }
        if (preg_match('/(?:\([D]\)|\?)\s+[^\r\n]*?\s+([A-D])\s*$/u', $trimmed, $m)) {
            return strtoupper($m[1]);
        }

        return null;
    }

    /**
     * @param  array<int, array<string, mixed>>  $fallbackQuestions
     */
    private function appendReadingOptionsToFallback(int $qNum, string $cellText, array &$fallbackQuestions): void
    {
        if ($this->looksLikeExplanationOptionText($cellText)) {
            return;
        }
        if (! preg_match_all('/(?:^|\s)(?:\(([A-D])\)|([A-D])[\.\)](?=\s))\s*(.+?)(?=(?:\s+(?:\([A-D]\)|[A-D][\.\)]\s))|$)/u', $cellText, $om, PREG_SET_ORDER)) {
            return;
        }

        if (! isset($fallbackQuestions[$qNum])) {
            $this->extractSingleQuestionFromCell($qNum, $cellText, $fallbackQuestions);

            return;
        }

        foreach ($om as $m) {
            $lbl = strtoupper($m[1] !== '' ? $m[1] : $m[2]);
            $optVal = trim($m[3]);
            if ($optVal !== '' && ! $this->looksLikeExplanationOptionText($optVal) && empty($fallbackQuestions[$qNum]['options'][$lbl])) {
                $fallbackQuestions[$qNum]['options'][$lbl] = $optVal;
            }
        }
    }

    private function looksLikeExplanationOptionText(string $text): bool
    {
        if (preg_match('/[àáạảãâầấậẩẫăằắặẳẵèéẹẻẽêềếệểễìíịỉĩòóọỏõôồốộổỗơờớợởỡùúụủũưừứựửữỳýỵỷỹđ]/iu', $text) === 1) {
            return true;
        }

        return preg_match('/\((?:Danh\s*từ|Động\s*từ|Tính\s*từ|Trạng\s*từ|Giới\s*từ|Liên\s*từ|Đại\s*từ|Phân\s*từ|V-ing|V-ed|V2\/V3|prep|adv|adj|n|v)\s*[\)\:]/iu', $text) === 1;
    }

    /**
     * @param  array<string, mixed>|null  $fallbackQ
     */
    private function cleanExplanationText(string $expText, ?array $fallbackQ): string
    {
        $cleaned = trim($expText);
        if ($cleaned === '') {
            return '';
        }

        // Loại bỏ thân câu hỏi tiếng Anh bị lặp lại từ cột đề
        $stem = trim((string) ($fallbackQ['content'] ?? ''));
        if (mb_strlen($stem) >= 15) {
            $stemNorm = preg_replace('/\s+/u', ' ', $stem) ?? $stem;
            $stemPattern = preg_replace('/\s+/u', '\\s+', preg_quote($stemNorm, '/')) ?? '';
            if ($stemPattern !== '') {
                $cleaned = preg_replace('/(?:^|\R)\s*'.$stemPattern.'\s*(?=\R|$)/u', "\n", $cleaned) ?? $cleaned;
            }
        }

        // Loại bỏ các dòng hội thoại tiếng Anh (M:/W:), option tiếng Anh lặp lại, và đuôi thừa sau khối phương án tiếng Việt
        $lines = preg_split('/\R/u', $cleaned) ?: [];
        $keptLines = [];
        $inEnglishDialogue = false;
        $seenOptions = [];
        $expectedOptCount = (($fallbackQ['part_code'] ?? '') === 'PART2') ? 3 : 4;
        $qNumSelf = (int) ($fallbackQ['question_number'] ?? 0);

        foreach ($lines as $ln) {
            $t = trim($ln);
            if ($t === '') {
                continue;
            }

            if (preg_match('/^(?:M|W|M1|M2|W1|W2|M\-Au|M\-Cn|W\-Am|W\-Br)\s*\d*\s*:\s*.+/u', $t) === 1 && ! $this->looksLikeExplanationOptionText($t)) {
                $inEnglishDialogue = true;

                continue;
            }

            if ($inEnglishDialogue) {
                $isVnOrOptionStart = preg_match('/^(?:\([A-D]\)|Đáp\s*án|Chọn|Nam\s*\d*\s*:|Nữ\s*\d*\s*:|\d{1,3}\s*[\.\)])/iu', $t) === 1
                    || $this->looksLikeExplanationOptionText($t);
                if (! $isVnOrOptionStart) {
                    continue;
                }
                $inEnglishDialogue = false;
            }

            if (
                preg_match('/^\([A-D]\)\s+[A-Za-z0-9\[\]\'\"\-\,\.\?\s]+$/u', $t) === 1
                && ! $this->looksLikeExplanationOptionText($t)
                && ! str_contains($t, ':')
            ) {
                continue;
            }

            // Cắt đuôi thừa sau khi đã có đủ phương án tiếng Việt (VD: câu kế tiếp "33. ..." bị dính vào cuối)
            if (count($seenOptions) >= $expectedOptCount && preg_match('/^(\d{1,3})\s*[\.\)]\s+/u', $t, $nextQm) === 1) {
                if ((int) $nextQm[1] !== $qNumSelf) {
                    break;
                }
            }

            if (preg_match('/^\(?([A-D])\)?[\.\)\:]?\s+/u', $t, $optLabelM) === 1) {
                $seenOptions[strtoupper($optLabelM[1])] = true;
            }

            $keptLines[] = $t;
        }

        return trim(implode("\n", $keptLines));
    }

    private function isPageNoiseLine(string $line): bool
    {
        return preg_match('/^(?:(?:Page\s*)?\d{1,3}(?:\s*\/\s*\d{1,3})?|(?:ACTUAL\s+)?TEST\s+\d+.*|ETS\s+(?:TOEIC|\d{4}).*|GO\s+ON\s+TO\s+THE\s+NEXT\s+PAGE.*)$/iu', $line) === 1;
    }

    /**
     * @param  array<string, mixed>  $question
     */
    private function looksLikeQuestionContinuation(array $question, string $text): bool
    {
        $trimmed = trim($text);
        if ($trimmed === '') {
            return false;
        }
        // Không phải lời thoại M:/W: hay đoạn văn dài tiếng Việt
        if (preg_match('/^(?:M|W|Man|Woman|M\-[A-Za-z]+|W\-[A-Za-z]+)\s*[:\-]/i', $trimmed) === 1) {
            return false;
        }
        $opts = is_array($question['options'] ?? null) ? $question['options'] : [];
        $expectedCount = ($question['part_code'] ?? '') === 'PART2' ? 3 : 4;

        // Đang thiếu options hoặc thân câu hỏi chưa kết thúc bằng dấu ?/.
        $content = trim((string) ($question['content'] ?? ''));
        if (empty($opts) && $content !== '' && ! str_ends_with($content, '?')) {
            return mb_strlen($trimmed) <= 180;
        }

        return count($opts) < $expectedCount && mb_strlen($trimmed) <= 180;
    }

    /**
     * @param  array<string, mixed>  $question
     */
    private function appendContinuationToFallbackQuestion(array &$question, string $text): void
    {
        $trimmed = trim($text);
        if ($trimmed === '') {
            return;
        }

        $partCode = strtoupper((string) ($question['part_code'] ?? 'PART5'));
        $allowed = $partCode === 'PART2' ? ['A', 'B', 'C'] : ['A', 'B', 'C', 'D'];

        if (preg_match_all('/(?:^|\s)(?:\(([A-D])\)|([A-D])[\.\)])\s*(.+?)(?=(?:\s+(?:\([A-D]\)|[A-D][\.\)]))|$)/su', $trimmed, $om, PREG_SET_ORDER)) {
            foreach ($om as $m) {
                $lbl = strtoupper($m[1] !== '' ? $m[1] : $m[2]);
                if (in_array($lbl, $allowed, true) && empty($question['options'][$lbl])) {
                    $question['options'][$lbl] = trim((string) preg_replace('/\s+/u', ' ', $m[3]));
                }
            }

            return;
        }

        $opts = is_array($question['options'] ?? null) ? $question['options'] : [];
        if (! empty($opts)) {
            if ($partCode === 'PART2' && count($opts) >= 3) {
                return;
            }
            $keys = array_keys($opts);
            $lastKey = end($keys);
            if ($lastKey !== false && preg_match('/[àáạảãâầấậẩẫăằắặẳẵèéẹẻẽêềếệểễìíịỉĩòóọỏõôồốộổỗơờớợởỡùúụủũưừứựửữỳýỵỷỹđ]/iu', $trimmed) !== 1) {
                $question['options'][$lastKey] = trim((string) $opts[$lastKey].' '.preg_replace('/\s+/u', ' ', $trimmed));
            }

            return;
        }

        $existing = trim((string) ($question['content'] ?? ''));
        $question['content'] = $existing === '' ? $trimmed : ($existing.' '.$trimmed);
    }

    /**
     * Làm sạch chuỗi watermark lặp lại khỏi text PDF.
     */
    private function stripWatermarks(string $text): string
    {
        if (stripos($text, 'Hien') === false && stripos($text, 'Nhung') === false && stripos($text, 'Teach') === false && stripos($text, 'Heart') === false) {
            return (str_contains($text, '  ') || str_contains($text, "\t"))
                ? trim((string) preg_replace('/[ \t]{2,}/u', ' ', $text))
                : trim($text);
        }

        $cleaned = preg_replace('/Hien\s*Nhung\s*TOEIC/iu', '', $text) ?? $text;
        $cleaned = preg_replace('/Teach\s*By\s*Heart/iu', '', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\b(?:Hien|Nhung|Nh|Teach|By|Heart)\b(?=\s+(?:Hien|Nhung|Nh|Teach|By|Heart)\b)/iu', '', $cleaned) ?? $cleaned;

        return trim((string) preg_replace('/[ \t]{2,}/u', ' ', $cleaned));
    }

    /**
     * @param  array<int, string>  $answers
     */
    private function extractInlineAnswers(string $ansCell, array &$answers): void
    {
        if (preg_match_all('/\b(\d{1,3})\s*(?:[\.\:\-\)]\s*\(?([A-D])\)?|\(([A-D])\)?)(?=\s|$|[,;])/u', $ansCell, $am, PREG_SET_ORDER)) {
            foreach ($am as $m) {
                $qn = (int) $m[1];
                $letter = $m[2] !== '' ? $m[2] : ($m[3] ?? '');
                if ($qn >= 1 && $qn <= 200 && $letter !== '') {
                    $answers[$qn] = strtoupper($letter);
                }
            }
        }
    }

    /**
     * @param  array<int, string>  $answers
     */
    private function extractGridAnswers(string $text, array &$answers): void
    {
        // Bắt buộc có dấu phân cách (., :, -, |) hoặc ngoặc đơn mở (để bắt được cả "88 (B" bị cắt mất dấu ")")
        if (preg_match_all('/(?:^|\s)(\d{1,3})\s*(?:[\.\:\-\|]\s*\(?([A-D])\)?|\(([A-D])\)?)(?=\s|$|[,;])/u', $text, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $qNum = (int) $m[1];
                $letter = $m[2] !== '' ? $m[2] : ($m[3] ?? '');
                if ($qNum >= 1 && $qNum <= 200 && $letter !== '') {
                    $answers[$qNum] = strtoupper($letter);
                }
            }
        }
    }

    /**
     * @param  array<int, list<string>>  $buffers
     */
    private function appendTargetText(string $text, ?int $activeQ, ?int $rangeStart, ?int $rangeEnd, array &$buffers): void
    {
        if ($rangeStart !== null && $rangeEnd !== null) {
            for ($q = $rangeStart; $q <= $rangeEnd; $q++) {
                $this->appendLineToBuffer($buffers, $q, $text);
            }

            return;
        }

        if ($activeQ !== null) {
            $this->appendLineToBuffer($buffers, $activeQ, $text);
        }
    }

    /**
     * @param  array<int, list<string>>  $buffers
     */
    private function appendLineToBuffer(array &$buffers, int $qNum, string $line): void
    {
        $lineTrim = trim($line);
        if ($lineTrim === '') {
            return;
        }

        $existing = $buffers[$qNum] ?? [];
        if (! empty($existing)) {
            $normNew = mb_strtolower((string) preg_replace('/\s+/u', ' ', $lineTrim));
            $last = mb_strtolower((string) preg_replace('/\s+/u', ' ', (string) end($existing)));
            if ($normNew === $last) {
                return;
            }
        }

        $buffers[$qNum][] = $lineTrim;
    }

    /**
     * Khử lặp đôi các dòng hoặc khối văn bản trùng lặp y hệt trong transcript / explanation.
     */
    private function looksLikeVietnameseText(string $text): bool
    {
        if (preg_match('/[ăâđêôơưàáảãạằắẳẵặầấẩẫậèéẻẽẹềếểễệìíỉĩịòóỏõọồốổỗộờớởỡợùúủũụừứửữựỳýỷỹỵ]/iu', $text) === 1) {
            return true;
        }

        return preg_match('/\b(?:người nhận|trở lại|cuối tháng|hợp đồng|dịch nghĩa|bản dịch|nghĩa là|theo như|được gửi|nhận xét|lịch trình)\b/iu', $text) === 1;
    }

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

    private function appendLine(string $existing, string $line): string
    {
        $existingTrim = trim($existing);
        $lineTrim = trim($line);
        if ($existingTrim === '') {
            return $lineTrim;
        }
        if ($lineTrim === '') {
            return $existingTrim;
        }

        return $existingTrim."\n".$lineTrim;
    }
}
