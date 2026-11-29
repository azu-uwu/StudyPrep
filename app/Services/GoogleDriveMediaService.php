<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

/**
 * Đẩy ảnh đề thi (Part 1, sơ đồ Part 3-4, bảng biểu Part 7) lên Google Drive dùng chung
 * và trả về đường dẫn trực tiếp `https://lh3.googleusercontent.com/d/{fileId}`.
 */
class GoogleDriveMediaService
{
    /** @var array<string, string> */
    private array $uploadedCache = [];

    private ?string $cachedAccessToken = null;

    public function isConfigured(): bool
    {
        $credPath = trim((string) config('services.google_drive.credentials_path', ''));
        $folderId = $this->resolveFolderId();

        if ($credPath === '' || $folderId === '') {
            return false;
        }

        $resolvedPath = $this->resolveCredentialsPath($credPath);

        return is_file($resolvedPath) && is_readable($resolvedPath);
    }

    private function resolveFolderId(): string
    {
        $folderId = trim((string) config('services.google_drive.folder_id', ''));
        if ($folderId === '') {
            $folderId = trim((string) config('services.google_drive.shared_folder_id', ''));
        }

        return $folderId !== '' ? $folderId : '1Ocn0ETqzFEs5mHPAqCn67qNRtG_cXWpa';
    }

    /**
     * Chuyển ảnh từ thư mục staging lên Google Drive (nếu đã cấu hình) hoặc fallback lưu local.
     */
    public function promoteStagingImage(?string $mediaUrl, string $batchId, DocxToStandardXmlService $docxService): ?string
    {
        $raw = trim((string) $mediaUrl);
        if ($raw === '') {
            return null;
        }

        if (str_starts_with($raw, 'http://') || str_starts_with($raw, 'https://')) {
            return $raw;
        }

        if ($this->isConfigured()) {
            $localPath = $this->resolveLocalMediaPath($raw);
            if ($localPath !== null && is_file($localPath)) {
                $driveUrl = $this->uploadFile($localPath);
                if ($driveUrl !== null) {
                    return $driveUrl;
                }
            }
        }

        return $docxService->promoteStagingImage($mediaUrl, $batchId);
    }

    /**
     * Upload tệp ảnh cục bộ lên Google Drive dùng chung, cấp quyền anyone(reader), trả về URL trực tiếp.
     */
    public function uploadFile(string $localPath, ?string $mimeType = null): ?string
    {
        if (! $this->isConfigured() || ! is_file($localPath)) {
            return null;
        }

        $cacheKey = realpath($localPath) ?: $localPath;
        if (isset($this->uploadedCache[$cacheKey])) {
            return $this->uploadedCache[$cacheKey];
        }

        $accessToken = $this->getAccessToken();
        if ($accessToken === null) {
            return null;
        }

        $folderId = $this->resolveFolderId();
        $fileName = basename($localPath);
        $detectedMime = $mimeType ?: (File::mimeType($localPath) ?: 'image/png');
        $binary = (string) File::get($localPath);
        if ($binary === '') {
            return null;
        }

        $boundary = 'studyprep_drive_'.bin2hex(random_bytes(8));
        $metadataJson = (string) json_encode([
            'name' => $fileName,
            'parents' => [$folderId],
        ], JSON_UNESCAPED_UNICODE);

        $multipartBody = "--{$boundary}\r\n"
            ."Content-Type: application/json; charset=UTF-8\r\n\r\n"
            ."{$metadataJson}\r\n"
            ."--{$boundary}\r\n"
            ."Content-Type: {$detectedMime}\r\n\r\n"
            ."{$binary}\r\n"
            ."--{$boundary}--";

        try {
            $uploadResp = Http::withToken($accessToken)
                ->withBody($multipartBody, "multipart/related; boundary={$boundary}")
                ->timeout(30)
                ->post('https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart&fields=id');

            if (! $uploadResp->successful()) {
                return null;
            }

            $fileId = trim((string) ($uploadResp->json('id') ?? ''));
            if ($fileId === '') {
                return null;
            }

            Http::withToken($accessToken)
                ->timeout(15)
                ->post("https://www.googleapis.com/drive/v3/files/{$fileId}/permissions", [
                    'role' => 'reader',
                    'type' => 'anyone',
                ]);

            $publicUrl = "https://lh3.googleusercontent.com/d/{$fileId}";
            $this->uploadedCache[$cacheKey] = $publicUrl;

            return $publicUrl;
        } catch (\Throwable) {
            return null;
        }
    }

    protected function getAccessToken(): ?string
    {
        if ($this->cachedAccessToken !== null) {
            return $this->cachedAccessToken;
        }

        $credPath = $this->resolveCredentialsPath(trim((string) config('services.google_drive.credentials_path', '')));
        $creds = json_decode((string) @file_get_contents($credPath), true);
        if (! is_array($creds) || empty($creds['client_email']) || empty($creds['private_key'])) {
            return null;
        }

        $now = time();
        $header = $this->base64UrlEncode((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claims = $this->base64UrlEncode((string) json_encode([
            'iss' => $creds['client_email'],
            'scope' => 'https://www.googleapis.com/auth/drive',
            'aud' => $creds['token_uri'] ?? 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3600,
        ]));

        $unsigned = "{$header}.{$claims}";
        $signature = '';
        if (! @openssl_sign($unsigned, $signature, (string) $creds['private_key'], OPENSSL_ALGO_SHA256)) {
            return null;
        }

        $jwt = $unsigned.'.'.$this->base64UrlEncode($signature);

        try {
            $tokenResp = Http::asForm()->timeout(15)->post($creds['token_uri'] ?? 'https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]);

            if (! $tokenResp->successful()) {
                return null;
            }

            $token = trim((string) ($tokenResp->json('access_token') ?? ''));
            if ($token === '') {
                return null;
            }

            $this->cachedAccessToken = $token;

            return $token;
        } catch (\Throwable) {
            return null;
        }
    }

    private function resolveCredentialsPath(string $path): string
    {
        if (is_file($path)) {
            return $path;
        }

        return base_path(ltrim($path, '/\\'));
    }

    private function resolveLocalMediaPath(string $rawUrl): ?string
    {
        $clean = ltrim(str_replace('\\', '/', $rawUrl), '/');
        if (str_starts_with($clean, 'storage/')) {
            $rel = substr($clean, strlen('storage/'));

            return storage_path('app/public/'.$rel);
        }

        return public_path($clean);
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
