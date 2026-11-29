<?php

declare(strict_types=1);

namespace App\Services;

use DOMDocument;
use DOMXPath;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use ZipArchive;

/**
 * Bộ phân tích bảng tính thuần thuật toán (.xlsx, .csv) không dùng LLM/AI API.
 * Hỗ trợ đọc sheet đầu tiên của .xlsx bằng ZipArchive + DOMXPath (không cần thư viện ngoài)
 * và giải nén tệp .zip media (ảnh/audio) kèm theo.
 */
class SpreadsheetQuestionParser
{
    /**
     * Đọc danh sách dòng thô (mỗi dòng là mảng giá trị ô) từ file .xlsx hoặc .csv.
     *
     * @return list<list<string>>
     */
    public function readRows(string $filePath, string $extension): array
    {
        $ext = strtolower(trim($extension));
        if ($ext === 'xlsx') {
            return $this->readXlsxRows($filePath);
        }

        return $this->readCsvRows($filePath);
    }

    /**
     * Phân tích file bảng tính câu hỏi (.xlsx / .csv) thành danh sách câu hỏi chuẩn hóa.
     *
     * @param  array<string, string>  $mediaMap  Map [lowercase_filename => relative_storage_path]
     * @return list<array<string, mixed>>
     */
    public function parseQuestions(UploadedFile $file, array $mediaMap = []): array
    {
        $ext = strtolower((string) $file->getClientOriginalExtension());
        $rows = $this->readRows((string) $file->getRealPath(), $ext);
        if (empty($rows)) {
            return [];
        }

        $headerMap = null;
        $startIndex = 0;
        $firstRow = $rows[0] ?? [];
        if ($this->looksLikeHeaderRow($firstRow)) {
            $headerMap = $this->buildHeaderMap($firstRow);
            $startIndex = 1;
        }

        $questions = [];
        $autoSeq = 0;

        for ($i = $startIndex; $i < count($rows); $i++) {
            $row = $rows[$i];
            if ($this->isEmptyRow($row)) {
                continue;
            }

            $mapped = $headerMap !== null
                ? $this->extractRowByHeader($row, $headerMap)
                : $this->extractRowByPosition($row);

            $partCode = strtoupper(trim((string) ($mapped['part_code'] ?? '')));
            if ($partCode === '' || ! $this->isValidPartCode($partCode)) {
                $seqProbe = (int) ($mapped['seq'] ?? 0);
                $partCode = $seqProbe > 0 ? $this->inferPartFromSeq($seqProbe) : 'PART5';
            }

            $isProductive = in_array($partCode, WordQuestionImportService::PRODUCTIVE_PART_CODES, true);
            $content = trim((string) ($mapped['content'] ?? ''));
            $stimulus = trim((string) ($mapped['stimulus'] ?? ''));
            $transcript = trim((string) ($mapped['transcript'] ?? ''));
            $options = $isProductive ? [] : array_filter([
                'A' => trim((string) ($mapped['option_a'] ?? '')),
                'B' => trim((string) ($mapped['option_b'] ?? '')),
                'C' => trim((string) ($mapped['option_c'] ?? '')),
                'D' => $partCode === 'PART2' ? '' : trim((string) ($mapped['option_d'] ?? '')),
            ], static fn (string $v): bool => $v !== '');

            if ($content === '' && $stimulus === '' && empty($options) && $transcript === '') {
                continue;
            }

            $autoSeq++;
            $seq = (int) ($mapped['seq'] ?? 0);
            if ($seq <= 0) {
                $seq = $autoSeq;
            }

            $rawCorrect = strtoupper(trim((string) ($mapped['correct'] ?? '')));
            $correct = in_array($rawCorrect, ['A', 'B', 'C', 'D'], true) ? $rawCorrect : null;

            $imageFile = trim((string) ($mapped['image_filename'] ?? ''));
            $audioFile = trim((string) ($mapped['audio_filename'] ?? ''));
            $mediaUrl = $this->resolveMediaFromMap($imageFile, $mediaMap);
            $audioUrl = $this->resolveMediaFromMap($audioFile, $mediaMap);

            $difficulty = strtoupper(trim((string) ($mapped['difficulty'] ?? 'UNSET')));
            if (! in_array($difficulty, ['UNSET', 'EASY', 'MEDIUM', 'HARD'], true)) {
                $difficulty = 'UNSET';
            }

            $questions[] = [
                'question_number' => $seq,
                'part_code' => $partCode,
                'group_key' => trim((string) ($mapped['group_key'] ?? '')) ?: null,
                'group_title' => trim((string) ($mapped['group_title'] ?? '')) ?: null,
                'stimulus_text' => $stimulus !== '' ? $stimulus : null,
                'image_url' => $mediaUrl,
                'audio_url' => $audioUrl,
                'audio_transcript' => $transcript !== '' ? $transcript : null,
                'content' => $content,
                'options' => $options,
                'correct' => $isProductive ? null : $correct,
                'difficulty' => $difficulty,
                'explanation' => trim((string) ($mapped['explanation'] ?? '')) ?: null,
            ];
        }

        return $questions;
    }

    /**
     * Phân tích tệp bảng tính Đáp án & Lời giải rời thành map theo seq.
     *
     * @return array<int, array{correct?: string, transcript?: string, explanation?: string}>
     */
    public function parseAnswerKeyFile(UploadedFile $file): array
    {
        $ext = strtolower((string) $file->getClientOriginalExtension());
        $rows = $this->readRows((string) $file->getRealPath(), $ext);
        if (empty($rows)) {
            return [];
        }

        $headerMap = null;
        $startIndex = 0;
        if ($this->looksLikeHeaderRow($rows[0] ?? [])) {
            $headerMap = $this->buildHeaderMap($rows[0]);
            $startIndex = 1;
        }

        $map = [];
        for ($i = $startIndex; $i < count($rows); $i++) {
            $row = $rows[$i];
            if ($this->isEmptyRow($row)) {
                continue;
            }

            $seq = 0;
            $correct = '';
            $transcript = '';
            $explanation = '';

            if ($headerMap !== null) {
                $data = $this->extractRowByHeader($row, $headerMap);
                $seq = (int) ($data['seq'] ?? 0);
                $correct = strtoupper(trim((string) ($data['correct'] ?? '')));
                $transcript = trim((string) ($data['transcript'] ?? ''));
                $explanation = trim((string) ($data['explanation'] ?? ''));
            } else {
                $seq = (int) preg_replace('/\D+/', '', (string) ($row[0] ?? ''));
                $correct = strtoupper(trim((string) ($row[1] ?? '')));
                $explanation = trim((string) ($row[2] ?? ''));
                $transcript = trim((string) ($row[3] ?? ''));
            }

            if ($seq <= 0) {
                continue;
            }

            $entry = [];
            if (in_array($correct, ['A', 'B', 'C', 'D'], true)) {
                $entry['correct'] = $correct;
            }
            if ($transcript !== '') {
                $entry['transcript'] = $transcript;
            }
            if ($explanation !== '') {
                $entry['explanation'] = $explanation;
            }
            if (! empty($entry)) {
                $map[$seq] = $entry;
            }
        }

        return $map;
    }

    /**
     * Giải nén tệp .zip chứa ảnh/audio cho file Excel/CSV vào thư mục staging/import_{batchId}/media/.
     *
     * @return array<string, string> Map [lowercase_basename => relative_storage_path]
     */
    public function extractMediaZipToStaging(UploadedFile $zipFile, string $batchId): array
    {
        $zip = new ZipArchive;
        if ($zip->open((string) $zipFile->getRealPath()) !== true) {
            return [];
        }

        $stagingRelDir = 'staging/import_'.$batchId.'/media';
        $stagingDiskDir = storage_path('app/public/'.$stagingRelDir);
        if (! File::isDirectory($stagingDiskDir)) {
            File::makeDirectory($stagingDiskDir, 0755, true, true);
        }

        $allowedExts = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp', 'mp3', 'wav', 'm4a', 'ogg'];
        $mediaMap = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = (string) $zip->getNameIndex($i);
            if ($entryName === '' || str_ends_with($entryName, '/')) {
                continue;
            }

            $baseName = basename(str_replace('\\', '/', $entryName));
            if ($baseName === '' || str_starts_with($baseName, '._')) {
                continue;
            }

            $ext = strtolower(pathinfo($baseName, PATHINFO_EXTENSION));
            if (! in_array($ext, $allowedExts, true)) {
                continue;
            }

            $binary = $zip->getFromIndex($i);
            if (! is_string($binary) || $binary === '') {
                continue;
            }

            File::put($stagingDiskDir.DIRECTORY_SEPARATOR.$baseName, $binary);
            $mediaMap[mb_strtolower($baseName)] = 'storage/'.$stagingRelDir.'/'.$baseName;
        }

        $zip->close();

        return $mediaMap;
    }

    /**
     * @return list<list<string>>
     */
    private function readCsvRows(string $filePath): array
    {
        $handle = fopen($filePath, 'r');
        if ($handle === false) {
            return [];
        }

        $firstLine = fgets($handle);
        if ($firstLine === false) {
            fclose($handle);

            return [];
        }
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
        rewind($handle);

        $rows = [];
        while (($row = fgetcsv($handle, 8192, $delimiter)) !== false) {
            $rows[] = array_map(
                static fn (mixed $cell): string => trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $cell)),
                $row
            );
        }
        fclose($handle);

        return $rows;
    }

    /**
     * Đọc toàn bộ các worksheet (sheet1.xml, sheet2.xml, ...) trong file .xlsx theo thứ tự số sheet tăng dần.
     *
     * @return list<list<list<string>>>
     */
    public function readAllXlsxSheetsRows(string $filePath): array
    {
        $zip = new ZipArchive;
        if ($zip->open($filePath) !== true) {
            return [];
        }

        $sharedStrings = $this->extractXlsxSharedStrings($zip);
        $sheetEntries = [];

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (preg_match('#^xl/worksheets/sheet(\d+)\.xml$#i', $name, $m) === 1) {
                $sheetEntries[(int) $m[1]] = $name;
            }
        }

        ksort($sheetEntries, SORT_NUMERIC);

        $allSheets = [];
        foreach ($sheetEntries as $entryName) {
            $sheetXml = $zip->getFromName($entryName);
            if (! is_string($sheetXml) || $sheetXml === '') {
                continue;
            }
            $rows = $this->parseXlsxSheetXml($sheetXml, $sharedStrings);
            if ($rows !== []) {
                $allSheets[] = $rows;
            }
        }

        $zip->close();

        return $allSheets;
    }

    /**
     * Đọc sheet đầu tiên của file .xlsx bằng ZipArchive + DOMXPath.
     *
     * @return list<list<string>>
     */
    private function readXlsxRows(string $filePath): array
    {
        $zip = new ZipArchive;
        if ($zip->open($filePath) !== true) {
            return [];
        }

        $sharedStrings = $this->extractXlsxSharedStrings($zip);
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        if (! is_string($sheetXml) || $sheetXml === '') {
            return [];
        }

        return $this->parseXlsxSheetXml($sheetXml, $sharedStrings);
    }

    /**
     * @return list<string>
     */
    private function extractXlsxSharedStrings(ZipArchive $zip): array
    {
        $sharedStrings = [];
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        if (is_string($sharedXml) && $sharedXml !== '') {
            $sDom = new DOMDocument;
            @$sDom->loadXML($sharedXml);
            foreach ($sDom->getElementsByTagName('si') as $si) {
                $textParts = [];
                foreach ($si->getElementsByTagName('t') as $tNode) {
                    $textParts[] = $tNode->textContent;
                }
                $sharedStrings[] = implode('', $textParts);
            }
        }

        return $sharedStrings;
    }

    /**
     * @param  list<string>  $sharedStrings
     * @return list<list<string>>
     */
    private function parseXlsxSheetXml(string $sheetXml, array $sharedStrings): array
    {
        $dom = new DOMDocument;
        @$dom->loadXML($sheetXml);
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

        $rows = [];
        foreach ($xpath->query('//s:sheetData/s:row') as $rowNode) {
            $rowValues = [];
            $maxCol = -1;

            foreach ($xpath->query('./s:c', $rowNode) as $cellNode) {
                $ref = (string) $cellNode->attributes?->getNamedItem('r')?->nodeValue;
                $colIndex = $ref !== '' ? $this->columnRefToIndex($ref) : ($maxCol + 1);
                while ($maxCol + 1 < $colIndex) {
                    $maxCol++;
                    $rowValues[$maxCol] = '';
                }
                $maxCol = max($maxCol, $colIndex);

                $type = (string) $cellNode->attributes?->getNamedItem('t')?->nodeValue;
                $val = '';

                if ($type === 's') {
                    $vNode = $xpath->query('./s:v', $cellNode)->item(0);
                    $idx = $vNode ? (int) $vNode->textContent : -1;
                    $val = $sharedStrings[$idx] ?? '';
                } elseif ($type === 'inlineStr') {
                    $parts = [];
                    foreach ($xpath->query('.//s:t', $cellNode) as $tNode) {
                        $parts[] = $tNode->textContent;
                    }
                    $val = implode('', $parts);
                } else {
                    $vNode = $xpath->query('./s:v', $cellNode)->item(0);
                    $val = $vNode ? $vNode->textContent : '';
                }

                $rowValues[$colIndex] = trim($val);
            }

            if (! empty($rowValues)) {
                ksort($rowValues);
                $rows[] = array_values($rowValues);
            }
        }

        return $rows;
    }

    private function columnRefToIndex(string $cellRef): int
    {
        if (preg_match('/^([A-Z]+)/i', $cellRef, $m) !== 1) {
            return 0;
        }
        $letters = strtoupper($m[1]);
        $index = 0;
        for ($i = 0; $i < strlen($letters); $i++) {
            $index = ($index * 26) + (ord($letters[$i]) - ord('A') + 1);
        }

        return max(0, $index - 1);
    }

    /**
     * @param  list<string>  $row
     */
    private function isEmptyRow(array $row): bool
    {
        foreach ($row as $cell) {
            if (trim($cell) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<string>  $row
     */
    private function looksLikeHeaderRow(array $row): bool
    {
        $joined = mb_strtolower(implode(' ', $row));

        return str_contains($joined, 'part')
            || str_contains($joined, 'content')
            || str_contains($joined, 'nội dung')
            || str_contains($joined, 'question')
            || str_contains($joined, 'correct')
            || str_contains($joined, 'đáp án')
            || str_contains($joined, 'seq');
    }

    /**
     * @param  list<string>  $headerRow
     * @return array<string, int>
     */
    private function buildHeaderMap(array $headerRow): array
    {
        $map = [];
        foreach ($headerRow as $idx => $raw) {
            $key = mb_strtolower(trim($raw));
            $key = (string) preg_replace('/[\s\-]+/u', '_', $key);

            $canonical = match (true) {
                in_array($key, ['seq', 'stt', 'no', 'number', 'question_number', 'cau', 'câu'], true) => 'seq',
                in_array($key, ['part', 'part_code', 'section', 'section_code'], true) => 'part_code',
                in_array($key, ['group_key', 'group', 'cum'], true) => 'group_key',
                in_array($key, ['group_title', 'title', 'tieu_de'], true) => 'group_title',
                in_array($key, ['stimulus', 'stimulus_text', 'passage', 'doan_van'], true) => 'stimulus',
                in_array($key, ['transcript', 'audio_transcript', 'script', 'loi_thoai'], true) => 'transcript',
                in_array($key, ['content', 'question', 'stem', 'noi_dung', 'nội_dung', 'cau_hoi'], true) => 'content',
                in_array($key, ['a', 'option_a', 'opt_a', 'dap_an_a'], true) => 'option_a',
                in_array($key, ['b', 'option_b', 'opt_b', 'dap_an_b'], true) => 'option_b',
                in_array($key, ['c', 'option_c', 'opt_c', 'dap_an_c'], true) => 'option_c',
                in_array($key, ['d', 'option_d', 'opt_d', 'dap_an_d'], true) => 'option_d',
                in_array($key, ['correct', 'correct_answer', 'correct_option', 'answer', 'key', 'dap_an', 'đáp_án', 'dap_an_dung'], true) => 'correct',
                in_array($key, ['explanation', 'explain', 'giai_thich', 'giải_thích', 'loi_giai'], true) => 'explanation',
                in_array($key, ['difficulty', 'level', 'do_kho'], true) => 'difficulty',
                in_array($key, ['image', 'image_filename', 'image_url', 'media', 'media_url', 'hinh_anh'], true) => 'image_filename',
                in_array($key, ['audio', 'audio_filename', 'audio_url', 'am_thanh'], true) => 'audio_filename',
                default => null,
            };

            if ($canonical !== null && ! isset($map[$canonical])) {
                $map[$canonical] = $idx;
            }
        }

        return $map;
    }

    /**
     * @param  list<string>  $row
     * @param  array<string, int>  $headerMap
     * @return array<string, string>
     */
    private function extractRowByHeader(array $row, array $headerMap): array
    {
        $out = [];
        foreach ($headerMap as $field => $colIdx) {
            $out[$field] = trim((string) ($row[$colIdx] ?? ''));
        }

        return $out;
    }

    /**
     * @param  list<string>  $row
     * @return array<string, string>
     */
    private function extractRowByPosition(array $row): array
    {
        $first = strtoupper(trim((string) ($row[0] ?? '')));
        $hasPartCol = $this->isValidPartCode($first);
        $offset = $hasPartCol ? 1 : 0;

        return [
            'part_code' => $hasPartCol ? $first : 'PART5',
            'content' => trim((string) ($row[$offset] ?? '')),
            'option_a' => trim((string) ($row[$offset + 1] ?? '')),
            'option_b' => trim((string) ($row[$offset + 2] ?? '')),
            'option_c' => trim((string) ($row[$offset + 3] ?? '')),
            'option_d' => trim((string) ($row[$offset + 4] ?? '')),
            'correct' => trim((string) ($row[$offset + 5] ?? '')),
            'difficulty' => trim((string) ($row[$offset + 6] ?? 'UNSET')),
            'explanation' => trim((string) ($row[$offset + 7] ?? '')),
        ];
    }

    /**
     * @param  array<string, string>  $mediaMap
     */
    private function resolveMediaFromMap(string $rawName, array $mediaMap): ?string
    {
        $clean = trim($rawName);
        if ($clean === '') {
            return null;
        }

        $baseKey = mb_strtolower(basename(str_replace('\\', '/', $clean)));
        if (isset($mediaMap[$baseKey])) {
            return $mediaMap[$baseKey];
        }

        if (str_starts_with($clean, 'storage/') || str_starts_with($clean, '/storage/') || str_starts_with($clean, 'http')) {
            return $clean;
        }

        return null;
    }

    private function isValidPartCode(string $code): bool
    {
        return in_array($code, WordQuestionImportService::FIXED_PART_CODES, true)
            || str_starts_with($code, 'PART')
            || str_starts_with($code, 'WRITING')
            || str_starts_with($code, 'SPK_');
    }

    private function inferPartFromSeq(int $seq): string
    {
        return match (true) {
            $seq >= 1 && $seq <= 6 => 'PART1',
            $seq >= 7 && $seq <= 31 => 'PART2',
            $seq >= 32 && $seq <= 70 => 'PART3',
            $seq >= 71 && $seq <= 100 => 'PART4',
            $seq >= 101 && $seq <= 130 => 'PART5',
            $seq >= 131 && $seq <= 146 => 'PART6',
            $seq >= 147 && $seq <= 200 => 'PART7',
            default => 'PART5',
        };
    }
}
