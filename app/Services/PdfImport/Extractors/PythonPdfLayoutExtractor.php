<?php

namespace App\Services\PdfImport\Extractors;

use App\Services\AiWorkerClientService;
use App\Services\PdfImport\Contracts\PdfLayoutExtractorInterface;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Adapter gọi script Python (PyMuPDF + pdfplumber) để trích xuất layout PDF chính xác.
 */
class PythonPdfLayoutExtractor implements PdfLayoutExtractorInterface
{
    public function extract(string $pdfAbsolutePath, string $imageOutputDir, string $relativeImagePrefix, string $importScope = 'AUTO'): array
    {
        if (! File::isFile($pdfAbsolutePath)) {
            throw new RuntimeException("Không tìm thấy file PDF tại đường dẫn: {$pdfAbsolutePath}");
        }

        File::ensureDirectoryExists($imageOutputDir);

        // Ưu tiên gọi FastAPI AI Worker (/ai/extract-layout) nếu dịch vụ đang chạy; fallback CLI script nếu chưa bật
        $decoded = app(AiWorkerClientService::class)->extractLayout($pdfAbsolutePath, $imageOutputDir, $importScope);

        if (! is_array($decoded)) {
            $scriptPath = base_path('scripts/pdf_toeic_extract.py');
            if (! File::isFile($scriptPath)) {
                throw new RuntimeException('Thiếu script trích xuất PDF: scripts/pdf_toeic_extract.py');
            }

            $pythonBin = $this->resolvePythonBinary();
            $systemRoot = (string) (getenv('SystemRoot') ?: getenv('SYSTEMROOT') ?: 'C:\\Windows');
            $winDir = (string) (getenv('WINDIR') ?: $systemRoot);
            $tempDir = (string) (getenv('TEMP') ?: getenv('TMP') ?: sys_get_temp_dir());

            $result = Process::timeout(120)
                ->env([
                    'SystemRoot' => $systemRoot,
                    'SYSTEMROOT' => $systemRoot,
                    'WINDIR' => $winDir,
                    'TEMP' => $tempDir,
                    'TMP' => $tempDir,
                    'PYTHONHASHSEED' => '0',
                    'PYTHONIOENCODING' => 'utf-8',
                ])
                ->run([
                    $pythonBin,
                    $scriptPath,
                    $pdfAbsolutePath,
                    $imageOutputDir,
                    '--scope='.strtoupper($importScope),
                ]);

            if (! $result->successful()) {
                $err = trim($result->errorOutput() ?: $result->output());
                $decodedErr = json_decode($err, true);
                $errorCode = is_array($decodedErr) ? (string) ($decodedErr['error_code'] ?? '') : '';

                if (
                    $errorCode === 'PDF_PASSWORD_PROTECTED'
                    || str_contains(strtolower($err), 'needs_pass')
                    || str_contains(strtolower($err), 'password')
                    || str_contains(strtolower($err), 'encrypted')
                ) {
                    throw new RuntimeException('File PDF đang được bảo vệ bằng mật khẩu hoặc không thể trích xuất, vui lòng mở khóa PDF hoặc chuyển sang file .docx.');
                }

                if (
                    str_contains($err, 'ModuleNotFoundError')
                    || str_contains($err, 'No module named')
                    || str_contains($err, 'is not recognized')
                    || str_contains($err, 'No such file or directory')
                ) {
                    throw new RuntimeException('Môi trường trích xuất PDF chưa sẵn sàng (thiếu Python/PyMuPDF/pdfplumber). Vui lòng kiểm tra cấu hình hoặc chuyển sang file .docx.');
                }

                $friendlyMsg = is_array($decodedErr) && ! empty($decodedErr['error'])
                    ? (string) $decodedErr['error']
                    : $err;

                throw new RuntimeException('File PDF không thể trích xuất, vui lòng kiểm tra lại file hoặc chuyển sang file .docx. Chi tiết: '.$friendlyMsg);
            }

            $rawOutput = trim($result->output());
            $jsonStart = strpos($rawOutput, '{');
            if ($jsonStart !== false && $jsonStart > 0) {
                $rawOutput = substr($rawOutput, $jsonStart);
            }

            $decoded = json_decode($rawOutput, true);
        }
        if (! is_array($decoded) || ! isset($decoded['pages']) || ! is_array($decoded['pages'])) {
            throw new RuntimeException('Dữ liệu JSON trả về từ trình trích xuất PDF không hợp lệ.');
        }

        $prefix = rtrim(str_replace('\\', '/', $relativeImagePrefix), '/');
        foreach ($decoded['pages'] as $pIdx => $page) {
            if (isset($page['images']) && is_array($page['images'])) {
                foreach ($page['images'] as $iIdx => $img) {
                    $fileName = (string) ($img['file_name'] ?? '');
                    $decoded['pages'][$pIdx]['images'][$iIdx]['relative_path'] = $fileName !== ''
                        ? $prefix.'/'.$fileName
                        : '';
                }
            }
            if (isset($page['context_images']) && is_array($page['context_images'])) {
                foreach ($page['context_images'] as $cIdx => $ctxImg) {
                    $fileName = (string) ($ctxImg['file_name'] ?? '');
                    $relPath = $fileName !== '' ? $prefix.'/'.$fileName : '';
                    $decoded['pages'][$pIdx]['context_images'][$cIdx]['relative_path'] = $relPath;
                    $decoded['pages'][$pIdx]['context_images'][$cIdx]['url'] = $relPath !== ''
                        ? '/'.ltrim($relPath, '/')
                        : '';
                }
            }
            if (isset($page['scan_table_regions']) && is_array($page['scan_table_regions'])) {
                foreach ($page['scan_table_regions'] as $sIdx => $scanReg) {
                    $fileName = (string) ($scanReg['file_name'] ?? '');
                    $relPath = $fileName !== '' ? $prefix.'/'.$fileName : '';
                    $decoded['pages'][$pIdx]['scan_table_regions'][$sIdx]['relative_path'] = $relPath;
                    $decoded['pages'][$pIdx]['scan_table_regions'][$sIdx]['url'] = $relPath !== ''
                        ? '/'.ltrim($relPath, '/')
                        : '';
                }
            }
            if (isset($page['scan_page_image']) && is_array($page['scan_page_image'])) {
                $fileName = (string) ($page['scan_page_image']['file_name'] ?? '');
                $relPath = $fileName !== '' ? $prefix.'/'.$fileName : '';
                $decoded['pages'][$pIdx]['scan_page_image']['relative_path'] = $relPath;
                $decoded['pages'][$pIdx]['scan_page_image']['url'] = $relPath !== ''
                    ? '/'.ltrim($relPath, '/')
                    : '';
            }
        }

        return $decoded;
    }

    public function resolvePythonBinary(): string
    {
        $configured = (string) env('PDF_IMPORT_PYTHON_BIN', '');
        if ($configured !== '' && File::exists($configured)) {
            return $configured;
        }

        $localAppData = (string) (getenv('LOCALAPPDATA') ?: '');
        $candidates = array_merge(
            [
                'D:\\laragon\\bin\\python\\python-3.10\\python.exe',
                'C:\\laragon\\bin\\python\\python-3.10\\python.exe',
                'D:\\HoangMyLinh\\laragon\\bin\\python\\python-3.10\\python.exe',
            ],
            glob('D:\\laragon\\bin\\python\\*\\python.exe') ?: [],
            glob('C:\\laragon\\bin\\python\\*\\python.exe') ?: [],
            $localAppData !== '' ? (glob($localAppData.'\\Programs\\Python\\Python*\\python.exe') ?: []) : []
        );

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && $candidate !== '' && File::exists($candidate)) {
                return $candidate;
            }
        }

        return PHP_OS_FAMILY === 'Windows' ? 'python' : 'python3';
    }
}
