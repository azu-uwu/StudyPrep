<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Client giao tiếp với dịch vụ AI Microservice (FastAPI local: http://127.0.0.1:8001)
 * cho 2 tác vụ: bóc tách layout PDF (/ai/extract-layout) và sinh TTS đa giọng (/ai/tts).
 * Luôn có cơ chế fallback an toàn (trả về null) khi worker chưa khởi chạy.
 */
class AiWorkerClientService
{
    public function isEnabled(): bool
    {
        return (bool) config('services.ai_worker.enabled', true)
            && trim((string) config('services.ai_worker.url', '')) !== '';
    }

    public function baseUrl(): string
    {
        return rtrim(trim((string) config('services.ai_worker.url', 'http://127.0.0.1:8001')), '/');
    }

    /**
     * Gọi FastAPI /ai/extract-layout để bóc tách text 2 cột và cắt ảnh Table/Figure.
     * Trả về null nếu worker chưa bật hoặc gặp lỗi kết nối để fallback về CLI script.
     *
     * @return array<string, mixed>|null
     */
    public function extractLayout(
        string $pdfAbsolutePath,
        string $imageOutputDir,
        string $importScope = 'AUTO'
    ): ?array {
        if (! $this->isEnabled() || ! File::isFile($pdfAbsolutePath)) {
            return null;
        }

        try {
            $timeout = max(10, (int) config('services.ai_worker.timeout', 60));
            $response = Http::timeout($timeout)
                ->connectTimeout(2)
                ->acceptJson()
                ->post($this->baseUrl().'/ai/extract-layout', [
                    'pdf_path' => $pdfAbsolutePath,
                    'image_output_dir' => $imageOutputDir,
                    'import_scope' => strtoupper($importScope),
                ]);

            if (! $response->successful()) {
                return null;
            }

            $decoded = $response->json();

            return is_array($decoded) && isset($decoded['pages']) && is_array($decoded['pages'])
                ? $decoded
                : null;
        } catch (\Throwable $e) {
            Log::debug('AiWorkerClientService::extractLayout fallback: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Sinh audio TTS qua FastAPI /ai/tts và lưu cache tại storage/app/public/tts_cache/{md5}.mp3.
     * Tự động dọn file cache cũ > 7 ngày. Trả về null nếu worker chưa bật.
     *
     * @param  array<string, string>|list<string>  $voices
     * @return array{audio_url: string, relative_path: string, file_path: string, file_size: int}|null
     */
    public function synthesizeTts(
        string $text,
        string $mode = 'single',
        float $rate = 1.0,
        array $voices = []
    ): ?array {
        $trimmed = trim($text);
        if ($trimmed === '' || ! $this->isEnabled()) {
            return null;
        }

        $cacheDir = storage_path('app/public/tts_cache');
        if (! File::isDirectory($cacheDir)) {
            File::makeDirectory($cacheDir, 0755, true, true);
        }

        $this->pruneExpiredTtsCache($cacheDir);

        $hashPayload = json_encode([
            'text' => $trimmed,
            'mode' => strtolower($mode),
            'rate' => round($rate, 2),
            'voices' => $voices,
        ]);
        $hash = md5((string) $hashPayload);
        $fileName = $hash.'.mp3';
        $fullPath = $cacheDir.DIRECTORY_SEPARATOR.$fileName;
        $relativePath = 'storage/tts_cache/'.$fileName;

        if (File::isFile($fullPath) && File::size($fullPath) > 0) {
            return [
                'audio_url' => asset($relativePath),
                'relative_path' => $relativePath,
                'file_path' => $fullPath,
                'file_size' => (int) File::size($fullPath),
            ];
        }

        try {
            $timeout = max(10, (int) config('services.ai_worker.timeout', 60));
            $response = Http::timeout($timeout)
                ->connectTimeout(2)
                ->acceptJson()
                ->post($this->baseUrl().'/ai/tts', [
                    'text' => $trimmed,
                    'mode' => strtolower($mode),
                    'rate' => $rate,
                    'voices' => empty($voices) ? null : $voices,
                    'output_path' => $fullPath,
                ]);

            if (! $response->successful()) {
                return null;
            }

            $data = $response->json();
            if (! File::isFile($fullPath) && is_array($data) && ! empty($data['audio_base64'])) {
                $decoded = base64_decode((string) $data['audio_base64'], true);
                if ($decoded !== false && $decoded !== '') {
                    File::put($fullPath, $decoded);
                }
            }

            if (! File::isFile($fullPath) || File::size($fullPath) <= 0) {
                return null;
            }

            return [
                'audio_url' => asset($relativePath),
                'relative_path' => $relativePath,
                'file_path' => $fullPath,
                'file_size' => (int) File::size($fullPath),
            ];
        } catch (\Throwable $e) {
            Log::debug('AiWorkerClientService::synthesizeTts fallback: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Dọn dẹp các file audio cache cũ quá 7 ngày (604800 giây).
     */
    private function pruneExpiredTtsCache(string $cacheDir, int $maxAgeSeconds = 604800): void
    {
        if (! File::isDirectory($cacheDir)) {
            return;
        }

        $cutoff = time() - $maxAgeSeconds;
        foreach (File::files($cacheDir) as $file) {
            if (strtolower($file->getExtension()) !== 'mp3') {
                continue;
            }
            if ($file->getMTime() < $cutoff) {
                @unlink($file->getPathname());
            }
        }
    }
}
