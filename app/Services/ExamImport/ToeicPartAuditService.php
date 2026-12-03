<?php

namespace App\Services\ExamImport;

/**
 * Bộ kiểm toán cấu trúc chuẩn từng Part TOEIC (Listening, Reading, Writing, Speaking)
 * và nguồn định nghĩa tập trung dải số câu hỏi ETS.
 */
class ToeicPartAuditService
{
    /**
     * Dải số câu hỏi chuẩn ETS TOEIC Listening & Reading.
     *
     * @var array<string, array{min: int, max: int}>
     */
    public const ETS_PART_RANGES = [
        'PART1' => ['min' => 1, 'max' => 6],
        'PART2' => ['min' => 7, 'max' => 31],
        'PART3' => ['min' => 32, 'max' => 70],
        'PART4' => ['min' => 71, 'max' => 100],
        'PART5' => ['min' => 101, 'max' => 130],
        'PART6' => ['min' => 131, 'max' => 146],
        'PART7' => ['min' => 147, 'max' => 200],
    ];

    /**
     * Suy ra mã Part TOEIC L&R chuẩn theo số thứ tự câu ETS (1–200).
     */
    public static function resolvePartByQuestionNumber(int $qNum): ?string
    {
        foreach (self::ETS_PART_RANGES as $partCode => $range) {
            if ($qNum >= $range['min'] && $qNum <= $range['max']) {
                return $partCode;
            }
        }

        return null;
    }

    /**
     * Kiểm toán danh sách question_sets chuẩn hóa theo luật từng Part TOEIC.
     *
     * @param  array<int, array<string, mixed>>  $sets
     * @return array{sets: array<int, array<string, mixed>>, summary_warnings: list<string>}
     */
    public function auditSets(array $sets): array
    {
        $summaryWarnings = [];
        $part2Seqs = [];

        foreach ($sets as $idx => $set) {
            if (! is_array($set)) {
                continue;
            }

            $partCode = strtoupper(trim((string) ($set['part'] ?? 'PART5')));
            $questions = is_array($set['questions'] ?? null) ? $set['questions'] : [];
            $mediaUrl = trim((string) ($set['media_url'] ?? ''));
            $stimulus = trim((string) ($set['stimulus'] ?? ''));
            $transcript = trim((string) ($set['transcript'] ?? ''));
            $warnings = [];

            $hasGraphicCue = stripos($stimulus, 'look at the graphic') !== false;
            foreach ($questions as $q) {
                if (stripos(trim((string) ($q['content'] ?? '')), 'look at the graphic') !== false) {
                    $hasGraphicCue = true;
                }
            }

            if ($partCode === 'PART1') {
                if ($mediaUrl === '') {
                    $warnings[] = 'Part 1 (1–6): Bắt buộc có ảnh (media_url). Vui lòng tải ảnh lên.';
                }
                foreach ($questions as $q) {
                    $seq = (int) ($q['seq'] ?? 0);
                    $filled = $this->countFilledOptions($q['options'] ?? [], ['A', 'B', 'C', 'D']);
                    if ($filled < 4) {
                        $warnings[] = "Câu {$seq} (Part 1): Cần đủ 4 phương án A–D (hiện có {$filled}).";
                    }
                    if (trim((string) ($q['content'] ?? '')) !== '') {
                        $warnings[] = "Câu {$seq} (Part 1): Nội dung câu hỏi (<content>) nên để rỗng.";
                    }
                }
            } elseif ($partCode === 'PART2') {
                foreach ($questions as $q) {
                    $seq = (int) ($q['seq'] ?? 0);
                    $p2Range = self::ETS_PART_RANGES['PART2'];
                    if ($seq >= $p2Range['min'] && $seq <= $p2Range['max']) {
                        $part2Seqs[] = $seq;
                    }
                    $filled = $this->countFilledOptions($q['options'] ?? [], ['A', 'B', 'C']);
                    if ($filled !== 3) {
                        $warnings[] = "Câu {$seq} (Part 2): Bắt buộc đúng 3 phương án A–C (hiện có {$filled}).";
                    }
                }
            } elseif (in_array($partCode, ['PART3', 'PART4'], true)) {
                if (count($questions) !== 3) {
                    $warnings[] = "{$partCode}: Cụm chuẩn gồm 3 câu (hiện có ".count($questions).' câu).';
                }
                if ($transcript === '') {
                    $warnings[] = "{$partCode}: Thiếu lời thoại (transcript) cho cụm.";
                }
                if ($hasGraphicCue && $mediaUrl === '') {
                    $warnings[] = 'Thiếu ảnh đồ họa cho câu Look at the graphic';
                }
            } elseif ($partCode === 'PART5') {
                foreach ($questions as $q) {
                    $seq = (int) ($q['seq'] ?? 0);
                    if ($this->countFilledOptions($q['options'] ?? [], ['A', 'B', 'C', 'D']) < 4) {
                        $warnings[] = "Câu {$seq} (Part 5): Cần đủ 4 phương án A–D.";
                    }
                }
            } elseif ($partCode === 'PART6') {
                if (count($questions) !== 4) {
                    $warnings[] = 'Part 6 (131–146): Cụm chuẩn gồm 4 câu (hiện có '.count($questions).' câu).';
                }
                if ($stimulus === '') {
                    $warnings[] = 'Part 6: Thiếu đoạn văn ngữ cảnh (stimulus).';
                }
                foreach ($questions as $q) {
                    $seq = (int) ($q['seq'] ?? 0);
                    if ($this->countFilledOptions($q['options'] ?? [], ['A', 'B', 'C', 'D']) < 4) {
                        $warnings[] = "Câu {$seq} (Part 6): Cần đủ 4 phương án A–D.";
                    }
                }
            } elseif ($partCode === 'PART7') {
                if (count($questions) < 2 || count($questions) > 5) {
                    $warnings[] = 'Part 7 (147–200): Cụm chuẩn gồm 2–5 câu (hiện có '.count($questions).' câu).';
                }
                if ($stimulus === '' && $mediaUrl === '') {
                    $warnings[] = 'Part 7: Thiếu đoạn văn hoặc ảnh bảng biểu (stimulus/media_url).';
                }
                foreach ($questions as $q) {
                    $seq = (int) ($q['seq'] ?? 0);
                    if (trim((string) ($q['content'] ?? '')) === '') {
                        $warnings[] = "Câu {$seq} (Part 7): Thiếu nội dung câu hỏi.";
                    }
                    if ($this->countFilledOptions($q['options'] ?? [], ['A', 'B', 'C', 'D']) < 4) {
                        $warnings[] = "Câu {$seq} (Part 7): Cần đủ 4 phương án A–D.";
                    }
                }
            } elseif (in_array($partCode, ['WRITING_T1', 'WRITING_T2', 'WRITING_T3', 'SPK_T1', 'SPK_T2', 'SPK_T3', 'SPK_T4', 'SPK_T5'], true)) {
                if ($partCode === 'WRITING_T1' && $mediaUrl === '') {
                    $warnings[] = 'WRITING_T1 (câu 1–5): Thiếu ảnh đề bài (media_url).';
                }
                if ($partCode === 'SPK_T2' && $mediaUrl === '') {
                    $warnings[] = 'SPK_T2 (câu 3–4 tả tranh): Thiếu ảnh đề bài (media_url).';
                }
                if ($partCode === 'WRITING_T2' && $stimulus === '') {
                    $warnings[] = 'WRITING_T2 (câu 6–7): Thiếu nội dung email ngữ cảnh (stimulus).';
                }
                if ($partCode === 'SPK_T4' && $stimulus === '' && $mediaUrl === '') {
                    $warnings[] = 'SPK_T4 (câu 8–10): Thiếu bảng thông tin ngữ cảnh (stimulus/media_url).';
                }
                foreach ($questions as $q) {
                    $seq = (int) ($q['seq'] ?? 0);
                    $qContent = trim((string) ($q['content'] ?? ''));
                    if ($partCode === 'WRITING_T1') {
                        $keywords = array_values(array_filter(
                            preg_split('/\s*(?:\/|,|;|\||\-)\s*/u', $qContent) ?: [],
                            static fn (string $k): bool => trim($k) !== ''
                        ));
                        if (count($keywords) < 2) {
                            $warnings[] = "Câu {$seq} (WRITING_T1): Cần đủ 2 từ khóa gợi ý trong nội dung (VD: desk / sit).";
                        }
                    }
                    if (trim((string) ($q['explanation'] ?? '')) === '') {
                        $warnings[] = "Câu {$seq} ({$partCode}): Thiếu bài mẫu tham khảo (explanation).";
                    }
                }
            }

            $sets[$idx]['audit_warnings'] = array_values(array_unique($warnings));
        }

        if (! empty($part2Seqs)) {
            $p2Range = self::ETS_PART_RANGES['PART2'];
            $missingPart2 = array_diff(range($p2Range['min'], $p2Range['max']), array_unique($part2Seqs));
            if (! empty($missingPart2) && count($part2Seqs) >= 10) {
                $summaryWarnings[] = 'Part 2 (7–31) đang thiếu câu số: '.implode(', ', $missingPart2).'.';
            }
        }

        return [
            'sets' => $sets,
            'summary_warnings' => $summaryWarnings,
        ];
    }

    /**
     * Đếm số phương án hợp lệ trong tập nhãn cho trước.
     *
     * @param  list<string>  $keys
     */
    private function countFilledOptions(mixed $options, array $keys): int
    {
        if (! is_array($options)) {
            return 0;
        }

        return count(array_filter(
            $keys,
            static fn (string $k): bool => trim((string) ($options[$k] ?? '')) !== ''
        ));
    }
}
