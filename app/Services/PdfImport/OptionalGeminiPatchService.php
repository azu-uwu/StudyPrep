<?php

namespace App\Services\PdfImport;

use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Optional Hybrid AI Fallback (tiết kiệm token):
 * - Chỉ kích hoạt khi `.env` có `GEMINI_API_KEY`.
 * - Chỉ gửi các câu bị khuyết options hoặc khuyết stimulus sau lớp thuật toán để tự động vá.
 * - Nếu không có key hoặc API lỗi -> bỏ qua mượt mà, không bao giờ crash.
 */
class OptionalGeminiPatchService
{
    /**
     * @param  list<array<string, mixed>>  $questions
     * @param  array<string, mixed>  $extractedQuestionDoc
     * @return list<array<string, mixed>>
     */
    public function patchMissingData(array $questions, array $extractedQuestionDoc): array
    {
        $apiKey = trim((string) config('services.gemini.key', ''));
        if ($apiKey === '' || empty($questions)) {
            return $questions;
        }

        $brokenIndexes = [];
        foreach ($questions as $idx => $q) {
            $partCode = strtoupper((string) ($q['part_code'] ?? ''));
            $expectedOpts = $partCode === 'PART2' ? 3 : 4;
            $opts = is_array($q['options'] ?? null) ? $q['options'] : [];
            $filledOpts = count(array_filter($opts, static fn (mixed $v): bool => trim((string) $v) !== ''));
            $missingStimulus = in_array($partCode, ['PART6', 'PART7'], true)
                && trim((string) ($q['stimulus_text'] ?? '')) === '';

            if ($filledOpts < $expectedOpts || $missingStimulus) {
                $brokenIndexes[$idx] = (int) ($q['question_number'] ?? 0);
            }
        }

        if (empty($brokenIndexes)) {
            return $questions;
        }

        $contextSnippets = $this->collectPageSnippetsForQuestions(array_values($brokenIndexes), $extractedQuestionDoc);
        if ($contextSnippets === '') {
            return $questions;
        }

        $model = trim((string) config('services.gemini.model', 'gemini-2.0-flash')) ?: 'gemini-2.0-flash';
        $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";

        $prompt = "You are repairing ONLY missing TOEIC question fields from raw OCR/PDF text.\n"
            .'Target question numbers needing repair: '.implode(', ', array_values($brokenIndexes)).".\n"
            ."Return STRICT JSON: {\"patches\":[{\"seq\":101,\"stimulus\":\"...\",\"options\":{\"A\":\"...\",\"B\":\"...\",\"C\":\"...\",\"D\":\"...\"}}]}.\n"
            ."Only include fields you can verify from the text below:\n\n".$contextSnippets;

        try {
            $response = Http::timeout(15)->post($endpoint, [
                'contents' => [['parts' => [['text' => $prompt]]]],
                'generationConfig' => ['responseMimeType' => 'application/json'],
            ]);

            if (! $response->successful()) {
                return $questions;
            }

            $rawText = (string) data_get($response->json(), 'candidates.0.content.parts.0.text', '');
            $decoded = json_decode($rawText, true);
            $patches = is_array($decoded['patches'] ?? null) ? $decoded['patches'] : [];

            $patchBySeq = [];
            foreach ($patches as $patch) {
                $seq = (int) ($patch['seq'] ?? 0);
                if ($seq > 0) {
                    $patchBySeq[$seq] = $patch;
                }
            }

            foreach ($brokenIndexes as $idx => $seq) {
                if (! isset($patchBySeq[$seq])) {
                    continue;
                }
                $patch = $patchBySeq[$seq];
                if (trim((string) ($questions[$idx]['stimulus_text'] ?? '')) === '' && ! empty($patch['stimulus'])) {
                    $questions[$idx]['stimulus_text'] = trim((string) $patch['stimulus']);
                }
                if (is_array($patch['options'] ?? null)) {
                    $opts = is_array($questions[$idx]['options'] ?? null) ? $questions[$idx]['options'] : [];
                    foreach (['A', 'B', 'C', 'D'] as $letter) {
                        if (trim((string) ($opts[$letter] ?? '')) === '' && ! empty($patch['options'][$letter])) {
                            $opts[$letter] = trim((string) $patch['options'][$letter]);
                        }
                    }
                    ksort($opts);
                    $questions[$idx]['options'] = $opts;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('OptionalGeminiPatchService skipped: '.$e->getMessage());
        }

        return $questions;
    }

    /**
     * @param  list<int>  $targetSeqs
     * @param  array<string, mixed>  $extractedDoc
     */
    private function collectPageSnippetsForQuestions(array $targetSeqs, array $extractedDoc): string
    {
        $snippets = [];
        foreach ($extractedDoc['pages'] ?? [] as $page) {
            $pageText = implode("\n", array_map(
                static fn (array $b): string => (string) ($b['text'] ?? ''),
                is_array($page['blocks'] ?? null) ? $page['blocks'] : []
            ));
            if ($pageText === '') {
                continue;
            }
            foreach ($targetSeqs as $seq) {
                if (preg_match('/\b'.$seq.'\b/', $pageText) === 1) {
                    $snippets[] = '--- Page '.($page['page_no'] ?? '?')." ---\n".$pageText;
                    break;
                }
            }
            if (count($snippets) >= 4) {
                break;
            }
        }

        return mb_substr(implode("\n\n", $snippets), 0, 14000);
    }

    /**
     * Đọc trực tiếp các trang ảnh PDF scan bằng Gemini Vision (chạy song song theo cụm 3 trang)
     * để bóc tách 100% nguyên bản tiếng Anh (Part 5/6/7) và đánh dấu trang nào thực sự có bảng/biểu mẫu.
     *
     * @param  array<string, mixed>  $extractedQuestionDoc
     * @return list<array<string, mixed>>
     */
    public function extractQuestionsFromScanPages(array $extractedQuestionDoc, string $scope = 'READING'): array
    {
        $apiKey = trim((string) config('services.gemini.key', ''));
        if ($apiKey === '') {
            return [];
        }

        $scanPages = [];
        foreach ($extractedQuestionDoc['pages'] ?? [] as $page) {
            $imgInfo = $page['scan_page_image'] ?? null;
            if (! is_array($imgInfo)) {
                continue;
            }
            $imgPath = (string) ($imgInfo['path'] ?? '');
            $pageNo = (int) ($page['page_no'] ?? 0);
            if ($pageNo <= 0 || $imgPath === '' || ! File::exists($imgPath)) {
                continue;
            }
            $scanPages[] = [
                'page_no' => $pageNo,
                'path' => $imgPath,
            ];
        }

        if (empty($scanPages)) {
            return [];
        }

        $model = trim((string) config('services.gemini.model', 'gemini-2.5-flash')) ?: 'gemini-2.5-flash';
        $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";

        // Sliding window 3 trang gối đầu 1 trang ([0,1,2], [2,3,4], [4,5,6]...) để không đứt gãy câu vắt ngang mép trang
        $chunks = [];
        $totalPages = count($scanPages);
        if ($totalPages <= 3) {
            $chunks[] = $scanPages;
        } else {
            for ($i = 0; $i < $totalPages; $i += 2) {
                $slice = array_slice($scanPages, $i, 3);
                if (! empty($slice)) {
                    $chunks[] = $slice;
                }
                if ($i + 3 >= $totalPages) {
                    break;
                }
            }
        }

        try {
            $responses = Http::pool(function (Pool $pool) use ($chunks, $endpoint, $scope): array {
                $requests = [];
                foreach ($chunks as $chunkIdx => $chunk) {
                    $pageNums = array_map(static fn (array $p): int => $p['page_no'], $chunk);
                    $prompt = "You are an expert TOEIC exam OCR & layout parser (scope: {$scope}).\n"
                        .'The attached images are consecutive scanned TOEIC exam pages: '.implode(', ', $pageNums).".\n"
                        ."Extract ALL TOEIC questions and passages in 100% VERBATIM English (NEVER translate to Vietnamese, NEVER truncate words).\n"
                        ."Rules:\n"
                        ."1. If a question or reading passage starts near the bottom of one page and finishes at the top of the next page in this batch, MERGE them into ONE complete question / ONE complete stimulus.\n"
                        ."2. Group Part 3 (32-70), Part 4 (71-100), Part 6 (131-146), and Part 7 (147-200) questions by their shared passage(s). Leave stimulus empty for Part 1, Part 2, and Part 5 (101-130).\n"
                        ."3. Include complete English stimulus text (all emails, letters, notices, articles, [1]..[4] markers, or [131]..[146] blank markers).\n"
                        ."4. Set \"has_table_or_form\": true ONLY if the passage contains an actual bordered table, form, invoice, order form, schedule grid, chart, map, or photo.\n"
                        ."5. Extract \"visual_regions\": list ALL bordered tables, forms, invoices, schedules, charts, maps, or photos on these pages. STRICTLY wrap ONLY the inner content of the table/form/chart/map/photo — NEVER include outer page borders, NEVER wrap plain-text emails/letters/articles, and NEVER include A/B/C/D multiple-choice questions. For Listening Part 1/3/4, NEVER split a single photograph or graphic into 2 separate boxes (keep 1 unified box_2d per photo/graphic). Each item must have: {\"page\": 25, \"box_2d\": [ymin, xmin, ymax, xmax], \"type\": \"table|form|chart|map|photo\", \"question_seqs\": [186,187,188,189,190]} where box_2d uses 0..1000 normalized coordinates.\n"
                        ."6. Include \"pages\": [page_number] indicating which page(s) contain the passage/questions.\n"
                        ."7. Extract complete question \"content\" (leave empty string \"\" for Part 1) and all options (A, B, C for Part 2; A, B, C, D for others).\n"
                        ."8. Skip pure \"Directions\" or sample/example pages (including the 1 sample Part 1 Example photo — NEVER include it in visual_regions or questions).\n"
                        .'Return STRICT JSON: {"groups":[{"part":"PART5|PART6|PART7|PART1|PART2|PART3|PART4","pages":[25],"has_table_or_form":false,"stimulus":"","visual_regions":[{"page":25,"box_2d":[100,80,450,920],"type":"table","question_seqs":[186,187,188,189,190]}],"questions":[{"seq":101,"content":"","options":{"A":"","B":"","C":"","D":""}}]}]}.';

                    $parts = [['text' => $prompt]];
                    foreach ($chunk as $p) {
                        $bytes = File::get($p['path']);
                        $parts[] = [
                            'inlineData' => [
                                'mimeType' => 'image/jpeg',
                                'data' => base64_encode($bytes),
                            ],
                        ];
                    }

                    $requests[] = $pool->as((string) $chunkIdx)
                        ->timeout(60)
                        ->post($endpoint, [
                            'contents' => [['parts' => $parts]],
                            'generationConfig' => ['responseMimeType' => 'application/json'],
                        ]);
                }

                return $requests;
            });
        } catch (\Throwable $e) {
            Log::warning('OptionalGeminiPatchService::extractQuestionsFromScanPages pool failed: '.$e->getMessage());

            return [];
        }

        $questionsBySeq = [];
        foreach ($chunks as $chunkIdx => $chunk) {
            $resp = $responses[(string) $chunkIdx] ?? null;
            if (! $resp || ! method_exists($resp, 'successful') || ! $resp->successful()) {
                continue;
            }

            $rawText = (string) data_get($resp->json(), 'candidates.0.content.parts.0.text', '');
            $decoded = json_decode($rawText, true);
            $groups = is_array($decoded['groups'] ?? null) ? $decoded['groups'] : [];
            $topVisualRegions = is_array($decoded['visual_regions'] ?? null) ? $decoded['visual_regions'] : [];

            foreach ($groups as $grp) {
                $grpQuestions = is_array($grp['questions'] ?? null) ? $grp['questions'] : [];
                if (empty($grpQuestions)) {
                    continue;
                }

                $seqs = [];
                foreach ($grpQuestions as $gq) {
                    $s = (int) ($gq['seq'] ?? 0);
                    if ($s >= 1 && $s <= 200) {
                        $seqs[] = $s;
                    }
                }
                if (empty($seqs)) {
                    continue;
                }

                $minSeq = min($seqs);
                $maxSeq = max($seqs);
                $partCode = strtoupper(trim((string) ($grp['part'] ?? '')));
                if (! in_array($partCode, ['PART1', 'PART2', 'PART3', 'PART4', 'PART5', 'PART6', 'PART7'], true)) {
                    $partCode = match (true) {
                        $minSeq <= 6 => 'PART1',
                        $minSeq <= 31 => 'PART2',
                        $minSeq <= 70 => 'PART3',
                        $minSeq <= 100 => 'PART4',
                        $minSeq <= 130 => 'PART5',
                        $minSeq <= 146 => 'PART6',
                        default => 'PART7',
                    };
                }

                $isGroupPart = in_array($partCode, ['PART3', 'PART4', 'PART6', 'PART7'], true);
                $groupKey = $isGroupPart ? "GEMINI_{$partCode}_{$minSeq}_{$maxSeq}" : null;
                $groupTitle = $isGroupPart ? "Questions {$minSeq}-{$maxSeq}" : null;
                $stimulus = trim((string) ($grp['stimulus'] ?? ''));
                $sourcePages = array_values(array_unique(array_filter(
                    array_map('intval', is_array($grp['pages'] ?? null) ? $grp['pages'] : []),
                    static fn (int $p): bool => $p > 0
                )));

                $grpVisualRegions = is_array($grp['visual_regions'] ?? null) ? $grp['visual_regions'] : [];
                foreach ($topVisualRegions as $tvr) {
                    if (is_array($tvr) && ! empty(array_intersect($seqs, array_map('intval', (array) ($tvr['question_seqs'] ?? []))))) {
                        $grpVisualRegions[] = $tvr;
                    }
                }
                $normalizedRegions = [];
                foreach ($grpVisualRegions as $vr) {
                    if (! is_array($vr) || ! is_array($vr['box_2d'] ?? null) || count($vr['box_2d']) !== 4) {
                        continue;
                    }
                    $box = array_map('intval', $vr['box_2d']);
                    [$ymin, $xmin, $ymax, $xmax] = $box;
                    if ($ymax <= $ymin || $xmax <= $xmin) {
                        continue;
                    }
                    // Loại bỏ tự động mọi box_2d > 85% diện tích trang (tránh cắt nhầm viền ngoài cả trang giấy)
                    $areaRatio = (($ymax - $ymin) / 1000.0) * (($xmax - $xmin) / 1000.0);
                    if ($areaRatio > 0.85) {
                        continue;
                    }
                    $rPage = (int) ($vr['page'] ?? ($sourcePages[0] ?? 0));
                    if ($rPage <= 0) {
                        continue;
                    }
                    $rSeqs = array_values(array_unique(array_filter(array_map('intval', (array) ($vr['question_seqs'] ?? $seqs)), static fn (int $s): bool => $s > 0)));
                    $normalizedRegions[] = [
                        'page' => $rPage,
                        'box_2d' => $box,
                        'type' => strtolower(trim((string) ($vr['type'] ?? 'table'))),
                        'question_seqs' => $rSeqs !== [] ? $rSeqs : $seqs,
                    ];
                }
                $hasTableOrForm = (bool) ($grp['has_table_or_form'] ?? false) || $normalizedRegions !== [];

                foreach ($grpQuestions as $gq) {
                    $seq = (int) ($gq['seq'] ?? 0);
                    if ($seq < 1 || $seq > 200) {
                        continue;
                    }
                    $opts = [];
                    $allowed = $partCode === 'PART2' ? ['A', 'B', 'C'] : ['A', 'B', 'C', 'D'];
                    foreach ($allowed as $lbl) {
                        $val = trim((string) ($gq['options'][$lbl] ?? ''));
                        if ($val !== '') {
                            $opts[$lbl] = $val;
                        }
                    }

                    $candidate = [
                        'question_number' => $seq,
                        'part_code' => $partCode,
                        'group_key' => $groupKey,
                        'group_title' => $groupTitle,
                        'stimulus_text' => $stimulus !== '' ? $stimulus : null,
                        'content' => $partCode === 'PART1' ? '' : trim((string) ($gq['content'] ?? '')),
                        'options' => $opts,
                        'correct_answer' => null,
                        'transcript' => null,
                        'explanation' => null,
                        'media_url' => null,
                        'source_pages' => $sourcePages,
                        'has_table_or_form' => $hasTableOrForm,
                        'visual_regions' => array_values(array_filter(
                            $normalizedRegions,
                            static fn (array $r): bool => in_array($seq, $r['question_seqs'], true)
                        )),
                    ];

                    if (! isset($questionsBySeq[$seq])) {
                        $questionsBySeq[$seq] = $candidate;
                    } else {
                        $existing = $questionsBySeq[$seq];
                        // Gộp thông minh qua các cửa sổ gối đầu: nối content + options nếu bị cắt ngang trang
                        if (mb_strlen($candidate['content']) > mb_strlen((string) $existing['content'])) {
                            $existing['content'] = $candidate['content'];
                        }
                        foreach ($candidate['options'] as $k => $v) {
                            if (trim((string) ($existing['options'][$k] ?? '')) === '' || mb_strlen($v) > mb_strlen((string) ($existing['options'][$k] ?? ''))) {
                                $existing['options'][$k] = $v;
                            }
                        }
                        if (mb_strlen((string) ($candidate['stimulus_text'] ?? '')) > mb_strlen((string) ($existing['stimulus_text'] ?? ''))) {
                            $existing['stimulus_text'] = $candidate['stimulus_text'];
                        }
                        $existing['source_pages'] = array_values(array_unique(array_merge($existing['source_pages'], $candidate['source_pages'])));
                        $existing['has_table_or_form'] = $existing['has_table_or_form'] || $candidate['has_table_or_form'];
                        $existing['visual_regions'] = array_merge($existing['visual_regions'] ?? [], $candidate['visual_regions']);
                        $questionsBySeq[$seq] = $existing;
                    }
                }
            }
        }

        ksort($questionsBySeq);

        return array_values($questionsBySeq);
    }

    /**
     * Suy luận đáp án đúng (A-D) theo lô bằng Gemini text cho các câu có transcript/stimulus nhưng thiếu correct.
     *
     * @param  list<array<string, mixed>>  $sets
     * @return list<array<string, mixed>>
     */
    public function inferMissingAnswersFromSets(array $sets): array
    {
        $apiKey = trim((string) config('services.gemini.key', ''));
        if ($apiKey === '' || $sets === []) {
            return $sets;
        }

        $targetBatches = [];
        foreach ($sets as $sIdx => $set) {
            $part = strtoupper((string) ($set['part'] ?? 'PART5'));
            if (in_array($part, ['SPK_T1', 'SPK_T2', 'SPK_T3', 'SPK_T4', 'SPK_T5', 'WRITING_T1', 'WRITING_T2', 'WRITING_T3'], true)) {
                continue;
            }

            $context = trim((string) ($set['transcript'] ?? $set['stimulus'] ?? ''));
            $missingQuestions = [];

            foreach ($set['questions'] ?? [] as $qIdx => $q) {
                $currCorrect = strtoupper(trim((string) ($q['correct'] ?? '')));
                $opts = is_array($q['options'] ?? null) ? $q['options'] : [];
                if ($currCorrect !== '' || empty($opts)) {
                    continue;
                }
                if ($context === '' && trim((string) ($q['content'] ?? '')) === '') {
                    continue;
                }
                $missingQuestions[] = [
                    'sIdx' => $sIdx,
                    'qIdx' => $qIdx,
                    'seq' => (int) ($q['seq'] ?? 0),
                    'part' => $part,
                    'content' => (string) ($q['content'] ?? ''),
                    'options' => $opts,
                    'context' => mb_substr($context, 0, 2500),
                ];
            }

            foreach ($missingQuestions as $mq) {
                $targetBatches[] = $mq;
            }
        }

        if ($targetBatches === []) {
            return $sets;
        }

        $model = trim((string) config('services.gemini.model', 'gemini-2.5-flash')) ?: 'gemini-2.5-flash';
        $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";

        foreach (array_chunk($targetBatches, 15) as $chunk) {
            $promptLines = [
                'You are a TOEIC answer-key solver. For each TOEIC question below, determine the single best answer letter (A, B, C, or D; for PART2 only A, B, or C).',
                'Return ONLY a JSON array of objects: [{"seq": 7, "correct": "B"}].',
                '',
            ];
            foreach ($chunk as $item) {
                $promptLines[] = "Seq {$item['seq']} ({$item['part']}):";
                if ($item['context'] !== '') {
                    $promptLines[] = 'Context/Transcript: '.$item['context'];
                }
                if ($item['content'] !== '') {
                    $promptLines[] = 'Question: '.$item['content'];
                }
                foreach ($item['options'] as $k => $v) {
                    if ($v !== null && $v !== '') {
                        $promptLines[] = "({$k}) {$v}";
                    }
                }
                $promptLines[] = '';
            }

            try {
                $resp = Http::timeout(25)->post($endpoint, [
                    'contents' => [['parts' => [['text' => implode("\n", $promptLines)]]]],
                    'generationConfig' => ['temperature' => 0.1, 'responseMimeType' => 'application/json'],
                ]);
                if (! $resp->successful()) {
                    continue;
                }
                $rawText = (string) ($resp->json('candidates.0.content.parts.0.text') ?? '');
                $decoded = json_decode($rawText, true);
                if (! is_array($decoded)) {
                    continue;
                }

                $ansBySeq = [];
                foreach ($decoded as $row) {
                    if (! is_array($row)) {
                        continue;
                    }
                    $seq = (int) ($row['seq'] ?? 0);
                    $letter = strtoupper(trim((string) ($row['correct'] ?? '')));
                    if ($seq > 0 && in_array($letter, ['A', 'B', 'C', 'D'], true)) {
                        $ansBySeq[$seq] = $letter;
                    }
                }

                foreach ($chunk as $item) {
                    $seq = $item['seq'];
                    if (! isset($ansBySeq[$seq])) {
                        continue;
                    }
                    $letter = $ansBySeq[$seq];
                    if ($item['part'] === 'PART2' && $letter === 'D') {
                        continue;
                    }
                    $sets[$item['sIdx']]['questions'][$item['qIdx']]['correct'] = $letter;
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return $sets;
    }
}
