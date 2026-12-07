<?php

namespace App\Services;

use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class IpaPronunciationService
{
    private const CACHE_PREFIX = 'ipa_lookup:v1:';

    private const LOCK_PREFIX = 'ipa_lock:v1:';

    private const COOLDOWN_PREFIX = 'ipa_refresh_cooldown:v1:';

    /**
     * Bộ nhớ đệm trong phạm vi một request cho các bucket từ điển đã nạp.
     *
     * @var array<string, array<string, list<string>>>
     */
    private array $loadedBuckets = [];

    public function __construct(
        private ?string $dictionaryDir = null,
        private ?string $apiBaseUrl = null,
        private ?bool $espeakEnabled = null,
        private ?string $espeakBinary = null,
    ) {}

    /**
     * Tra cứu hoặc sinh phiên âm IPA theo kiến trúc 3 tầng kết hợp Laravel Cache:
     * 1. Free Dictionary API
     * 2. ipa-dict offline (storage/app/dictionaries)
     * 3. eSpeak NG (Symfony Process, bỏ qua an toàn nếu không khả dụng)
     *
     * @return array{
     *     success: bool,
     *     status: string,
     *     found: bool,
     *     word: string,
     *     is_phrase: bool,
     *     ipa: ?string,
     *     variants: list<array{ipa: string, label: ?string}>,
     *     parts: list<array{word: string, found: bool, ipa: ?string, variants: list<array{ipa: string, label: ?string}>, source: ?string}>,
     *     source: ?string,
     *     fallback_used: bool,
     *     cached: bool,
     *     message: string
     * }
     */
    public function lookup(string $rawWord, ?string $partOfSpeech = null, bool $forceRefresh = false): array
    {
        $normalizedWord = $this->normalizeInput($rawWord);

        if ($normalizedWord === '' || preg_match('/[a-zA-Z]/', $normalizedWord) !== 1 || mb_strlen($normalizedWord, 'UTF-8') > 150) {
            return $this->buildNotFoundResponse(
                $normalizedWord,
                false,
                [],
                false,
                'Từ tiếng Anh không hợp lệ để tạo phiên âm tự động.'
            );
        }

        $hash = sha1(mb_strtolower($normalizedWord, 'UTF-8'));
        $cacheKey = self::CACHE_PREFIX.$hash;
        $cooldownKey = self::COOLDOWN_PREFIX.$hash;
        $lockKey = self::LOCK_PREFIX.$hash;

        if (! $forceRefresh) {
            $cached = $this->readValidCache($cacheKey);
            if ($cached !== null) {
                return $this->finalizeResponse($cached, $partOfSpeech, true);
            }
        }

        $result = $this->runWithAtomicLock($lockKey, $cacheKey, function () use ($normalizedWord, $cacheKey, $cooldownKey, $forceRefresh): array {
            if (! $forceRefresh) {
                $cachedInsideLock = $this->readValidCache($cacheKey);
                if ($cachedInsideLock !== null) {
                    return [
                        'payload' => $cachedInsideLock,
                        'cached' => true,
                    ];
                }
            } else {
                $cachedInsideLock = $this->readValidCache($cacheKey);
                if ($cachedInsideLock !== null && Cache::has($cooldownKey)) {
                    return [
                        'payload' => $cachedInsideLock,
                        'cached' => true,
                    ];
                }
            }

            $resolved = $this->resolveWordOrPhrase($normalizedWord);

            if (($resolved['found'] ?? false) === true && ! empty($resolved['ipa'])) {
                $ttl = max(60, (int) config('services.ipa.cache_ttl_seconds', 2592000));
                $toCache = $resolved;
                $toCache['cached'] = false;

                Cache::put($cacheKey, $toCache, $ttl);

                if ($forceRefresh) {
                    $cooldown = max(1, (int) config('services.ipa.refresh_cooldown_seconds', 10));
                    Cache::put($cooldownKey, 1, $cooldown);
                }

                return [
                    'payload' => $toCache,
                    'cached' => false,
                ];
            }

            return [
                'payload' => $resolved,
                'cached' => false,
            ];
        });

        $payload = $result['payload'];
        $isCached = (bool) ($result['cached'] ?? false);

        if (($payload['found'] ?? false) === true) {
            return $this->finalizeResponse($payload, $partOfSpeech, $isCached);
        }

        return $payload;
    }

    /**
     * Chuẩn hóa chuỗi từ/cụm từ đầu vào.
     */
    public function normalizeInput(string $rawWord): string
    {
        $stripped = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $rawWord) ?? '';
        $collapsed = preg_replace('/\s+/u', ' ', trim($stripped)) ?? '';

        return trim($collapsed);
    }

    /**
     * Kiểm tra chuỗi IPA có hợp lệ theo chuẩn hiển thị trong hệ thống hay không.
     */
    public function isValidIpa(string $ipa): bool
    {
        $trimmed = trim($ipa);
        if ($trimmed === '' || mb_strlen($trimmed, 'UTF-8') > 150) {
            return false;
        }

        if (preg_match('/[\x00-\x1F\x7F<>]/u', $trimmed) === 1) {
            return false;
        }

        $inner = trim($trimmed, "/[] \t\n\r");
        if ($inner === '') {
            return false;
        }

        if (preg_match('/\b(?:error|failed|fatal|warning|exception|unknown|not\s+found|cannot)\b/i', $inner) === 1) {
            return false;
        }

        return preg_match('/^[a-zA-Zɑɒæɔəɚɛɜɝɪʊʌʉɨɵɞœøɐɤɯʏɑ̃æ̃ɔ̃ɑːɑɑɹɾɫɬɮʈɖɟɡɢʔɱɲŋɴʙʀɾɽɸβθðʃʒʂʐçʝxɣχʁħʕhɦʋɰjwlʎʟˈˌːˑ‿͡.\-\' ]+$/u', $inner) === 1
            && preg_match('/[a-zɑɒæɔəɚɛɜɝɪʊʌʉɨɵɞœøɐɤɯʏ]/iu', $inner) === 1;
    }

    /**
     * Xây dựng hoặc cập nhật chỉ mục 27 bucket JSON cho bộ từ điển ipa-dict.
     */
    public function buildIpaDictBucketsIfNeeded(?string $directory = null): bool
    {
        $dir = rtrim($directory ?? $this->getDictionaryDir(), '/\\');
        $sources = $this->getDictionarySourceFiles($dir);

        if ($sources === []) {
            return false;
        }

        $bucketDir = $dir.DIRECTORY_SEPARATOR.'buckets';
        $manifestPath = $bucketDir.DIRECTORY_SEPARATOR.'.manifest.json';
        $currentSignature = $this->computeSourcesSignature($sources);

        if (is_file($manifestPath)) {
            $manifestRaw = @file_get_contents($manifestPath);
            $manifest = is_string($manifestRaw) ? json_decode($manifestRaw, true) : null;
            if (is_array($manifest) && ($manifest['signature'] ?? '') === $currentSignature) {
                return true;
            }
        }

        $buildLockKey = 'ipa_dict_build:'.sha1($dir);

        $builder = function () use ($sources, $bucketDir, $manifestPath, $currentSignature): bool {
            if (is_file($manifestPath)) {
                $manifestRaw = @file_get_contents($manifestPath);
                $manifest = is_string($manifestRaw) ? json_decode($manifestRaw, true) : null;
                if (is_array($manifest) && ($manifest['signature'] ?? '') === $currentSignature) {
                    return true;
                }
            }

            if (! is_dir($bucketDir) && ! @mkdir($bucketDir, 0755, true) && ! is_dir($bucketDir)) {
                return false;
            }

            /** @var array<string, array<string, list<string>>> $buckets */
            $buckets = [];

            foreach ($sources as $sourcePath) {
                $handle = @fopen($sourcePath, 'rb');
                if ($handle === false) {
                    continue;
                }

                try {
                    while (($line = fgets($handle)) !== false) {
                        $parsed = $this->parseIpaDictLine($line);
                        if ($parsed === null) {
                            continue;
                        }

                        [$wordKey, $ipas] = $parsed;
                        $bucketName = $this->resolveBucketName($wordKey);

                        if (! isset($buckets[$bucketName][$wordKey])) {
                            $buckets[$bucketName][$wordKey] = $ipas;
                        }
                    }
                } finally {
                    fclose($handle);
                }
            }

            foreach ($buckets as $bucketName => $entries) {
                $encoded = json_encode($entries, JSON_UNESCAPED_UNICODE);
                if (! is_string($encoded)) {
                    return false;
                }

                $targetFile = $bucketDir.DIRECTORY_SEPARATOR.$bucketName.'.json';
                if (@file_put_contents($targetFile, $encoded, LOCK_EX) === false) {
                    return false;
                }
            }

            $manifestPayload = json_encode([
                'signature' => $currentSignature,
                'built_at' => date('c'),
            ], JSON_UNESCAPED_UNICODE);

            if (is_string($manifestPayload)) {
                @file_put_contents($manifestPath, $manifestPayload, LOCK_EX);
            }

            $this->loadedBuckets = [];

            return true;
        };

        try {
            $store = Cache::getStore();
            if ($store instanceof LockProvider) {
                return Cache::lock($buildLockKey, 30)->block(10, $builder);
            }
        } catch (\Throwable $e) {
            Log::debug('IpaPronunciationService bucket build lock fallback: '.$e->getMessage());
        }

        return $builder();
    }

    /**
     * Giải quyết từ đơn hoặc cụm từ theo quy tắc toàn vẹn.
     *
     * @return array<string, mixed>
     */
    private function resolveWordOrPhrase(string $normalizedWord): array
    {
        $hasSpaces = str_contains($normalizedWord, ' ');

        // Bước 1: Luôn thử tra nguyên cụm/từ trước (kể cả từ ghép có gạch nối như well-known)
        $directResult = $this->lookupSingleToken($normalizedWord);
        if ($directResult['found'] === true) {
            $directResult['is_phrase'] = $hasSpaces;
            $directResult['parts'] = [];

            return $directResult;
        }

        // Bước 2: Tách thành các từ thành phần nếu có khoảng trắng hoặc dấu gạch nối chưa tìm thấy nguyên cụm
        $tokens = $this->splitIntoPhraseTokens($normalizedWord);
        if (count($tokens) < 2) {
            return $this->buildNotFoundResponse(
                $normalizedWord,
                $hasSpaces,
                [],
                (bool) ($directResult['fallback_used'] ?? false),
                (string) ($directResult['message'] ?? 'Không tìm thấy phiên âm tự động. Bạn có thể nhập IPA thủ công.')
            );
        }

        $parts = [];
        $joinedInnerIpas = [];
        $allFound = true;
        $anyFallback = false;

        foreach ($tokens as $token) {
            $tokenResult = $this->lookupTokenWithCache($token);
            $tokenFound = ($tokenResult['found'] ?? false) === true && ! empty($tokenResult['ipa']);

            if (($tokenResult['fallback_used'] ?? false) === true) {
                $anyFallback = true;
            }

            if ($tokenFound) {
                $joinedInnerIpas[] = trim((string) $tokenResult['ipa'], '/ ');
            } else {
                $allFound = false;
            }

            $parts[] = [
                'word' => $token,
                'found' => $tokenFound,
                'ipa' => $tokenFound ? $tokenResult['ipa'] : null,
                'variants' => $tokenFound ? ($tokenResult['variants'] ?? []) : [],
                'source' => $tokenFound ? ($tokenResult['source'] ?? null) : null,
            ];
        }

        if (! $allFound || $joinedInnerIpas === []) {
            $missingWords = array_values(array_map(
                static fn (array $part): string => $part['word'],
                array_filter($parts, static fn (array $part): bool => ! $part['found'])
            ));

            $missingText = $missingWords !== []
                ? 'Thiếu phiên âm cho từ: '.implode(', ', $missingWords).'. Bạn có thể nhập IPA thủ công.'
                : 'Không thể tạo phiên âm đầy đủ cho cụm từ. Bạn có thể nhập IPA thủ công.';

            return $this->buildNotFoundResponse(
                $normalizedWord,
                true,
                $parts,
                $anyFallback,
                $missingText
            );
        }

        $compositeIpa = '/'.implode(' ', $joinedInnerIpas).'/';
        if (mb_strlen($compositeIpa, 'UTF-8') > 150) {
            return $this->buildNotFoundResponse(
                $normalizedWord,
                true,
                $parts,
                $anyFallback,
                'Phiên âm cụm từ vượt quá 150 ký tự. Vui lòng rút gọn hoặc nhập thủ công.'
            );
        }

        return [
            'success' => true,
            'status' => $anyFallback ? 'fallback_success' : 'found',
            'found' => true,
            'word' => $normalizedWord,
            'is_phrase' => true,
            'ipa' => $compositeIpa,
            'variants' => [
                ['ipa' => $compositeIpa, 'label' => null],
            ],
            'parts' => $parts,
            'source' => 'phrase_composite',
            'fallback_used' => $anyFallback,
            'cached' => false,
            'message' => $anyFallback ? 'Đã tạo phiên âm cụm từ (có sử dụng nguồn dự phòng).' : '',
        ];
    }

    /**
     * Tra cứu một token có tận dụng cache riêng cho token để tái sử dụng giữa các cụm từ.
     *
     * @return array<string, mixed>
     */
    private function lookupTokenWithCache(string $token): array
    {
        $hash = sha1(mb_strtolower($token, 'UTF-8'));
        $cacheKey = self::CACHE_PREFIX.$hash;

        $cached = $this->readValidCache($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        $resolved = $this->lookupSingleToken($token);

        if (($resolved['found'] ?? false) === true && ! empty($resolved['ipa'])) {
            $ttl = max(60, (int) config('services.ipa.cache_ttl_seconds', 2592000));
            Cache::put($cacheKey, $resolved, $ttl);
        }

        return $resolved;
    }

    /**
     * Thực hiện tra cứu 3 tầng cho một từ/chuỗi đơn lẻ.
     *
     * @return array<string, mixed>
     */
    private function lookupSingleToken(string $word): array
    {
        $apiError = false;

        // Tầng 1: Free Dictionary API
        $apiResult = $this->lookupFromDictionaryApi($word, $apiError);
        if ($apiResult !== null) {
            return [
                'success' => true,
                'status' => 'found',
                'found' => true,
                'word' => $word,
                'is_phrase' => false,
                'ipa' => $apiResult['ipa'],
                'variants' => $apiResult['variants'],
                'parts' => [],
                'source' => 'dictionary_api',
                'fallback_used' => false,
                'cached' => false,
                'message' => '',
            ];
        }

        // Tầng 2: ipa-dict offline
        $dictResult = $this->lookupFromIpaDict($word);
        if ($dictResult !== null) {
            return [
                'success' => true,
                'status' => 'fallback_success',
                'found' => true,
                'word' => $word,
                'is_phrase' => false,
                'ipa' => $dictResult['ipa'],
                'variants' => $dictResult['variants'],
                'parts' => [],
                'source' => 'ipa_dict',
                'fallback_used' => true,
                'cached' => false,
                'message' => $apiError
                    ? 'API tra cứu đang bận, đã lấy phiên âm từ từ điển dự phòng.'
                    : 'Đã lấy phiên âm từ từ điển ngoại tuyến.',
            ];
        }

        // Tầng 3: eSpeak NG
        $espeakIpa = $this->lookupFromEspeakNg($word);
        if ($espeakIpa !== null) {
            return [
                'success' => true,
                'status' => 'fallback_success',
                'found' => true,
                'word' => $word,
                'is_phrase' => false,
                'ipa' => $espeakIpa,
                'variants' => [
                    ['ipa' => $espeakIpa, 'label' => null],
                ],
                'parts' => [],
                'source' => 'espeak_ng',
                'fallback_used' => true,
                'cached' => false,
                'message' => 'Đã tạo phiên âm bằng bộ sinh quy tắc dự phòng.',
            ];
        }

        return $this->buildNotFoundResponse(
            $word,
            false,
            [],
            $apiError,
            $apiError
                ? 'Dịch vụ tra cứu tạm thời không khả dụng. Bạn vẫn có thể nhập IPA thủ công và lưu từ vựng.'
                : 'Không tìm thấy phiên âm tự động. Bạn có thể nhập IPA thủ công.'
        );
    }

    /**
     * Tầng 1: Tra cứu Free Dictionary API.
     *
     * @return array{ipa: string, variants: list<array{ipa: string, label: ?string}>}|null
     */
    private function lookupFromDictionaryApi(string $word, bool &$apiError): ?array
    {
        $baseUrl = rtrim($this->apiBaseUrl ?? (string) config('services.ipa.dictionary_api_url', 'https://api.dictionaryapi.dev/api/v2/entries/en'), '/');
        if ($baseUrl === '') {
            return null;
        }

        $connectTimeout = max(1, (int) config('services.ipa.http_connect_timeout', 3));
        $timeout = max(1, (int) config('services.ipa.http_timeout', 5));
        $url = $baseUrl.'/'.rawurlencode(mb_strtolower($word, 'UTF-8'));

        try {
            $response = Http::acceptJson()
                ->connectTimeout($connectTimeout)
                ->timeout($timeout)
                ->get($url);
        } catch (ConnectionException $e) {
            $apiError = true;
            Log::debug('Free Dictionary API connection error: '.$e->getMessage());

            return null;
        } catch (\Throwable $e) {
            $apiError = true;
            Log::debug('Free Dictionary API unexpected error: '.$e->getMessage());

            return null;
        }

        if ($response->status() === 429 || $response->serverError()) {
            $apiError = true;

            return null;
        }

        if (! $response->successful()) {
            if ($response->status() !== 404) {
                $apiError = true;
            }

            return null;
        }

        $data = $response->json();
        if (! is_array($data)) {
            return null;
        }

        /** @var array<string, array{ipa: string, label: ?string}> $uniqueVariants */
        $uniqueVariants = [];

        foreach ($data as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $entryPos = $this->extractEntryPosLabel($entry);

            if (is_string($entry['phonetic'] ?? null)) {
                $this->collectValidVariant($uniqueVariants, (string) $entry['phonetic'], $entryPos);
            }

            $phonetics = $entry['phonetics'] ?? [];
            if (is_array($phonetics)) {
                foreach ($phonetics as $phoneticItem) {
                    if (! is_array($phoneticItem) || ! is_string($phoneticItem['text'] ?? null)) {
                        continue;
                    }
                    $this->collectValidVariant($uniqueVariants, (string) $phoneticItem['text'], $entryPos);
                }
            }
        }

        if ($uniqueVariants === []) {
            return null;
        }

        $variants = array_values($uniqueVariants);

        return [
            'ipa' => $variants[0]['ipa'],
            'variants' => $variants,
        ];
    }

    /**
     * Tầng 2: Tra cứu từ điển ngoại tuyến ipa-dict thông qua bucket chỉ mục 1 ký tự.
     *
     * @return array{ipa: string, variants: list<array{ipa: string, label: ?string}>}|null
     */
    private function lookupFromIpaDict(string $word): ?array
    {
        $lookupKey = mb_strtolower(trim($word), 'UTF-8');
        if ($lookupKey === '') {
            return null;
        }

        $dir = rtrim($this->getDictionaryDir(), '/\\');
        $sources = $this->getDictionarySourceFiles($dir);
        if ($sources === []) {
            return null;
        }

        $bucketName = $this->resolveBucketName($lookupKey);
        $ipas = null;

        if ($this->buildIpaDictBucketsIfNeeded($dir)) {
            $bucket = $this->loadBucket($dir, $bucketName);
            if ($bucket !== null) {
                $ipas = $bucket[$lookupKey] ?? null;
            }
        }

        // Fallback an toàn nếu hosting không cho ghi thư mục buckets/
        if ($ipas === null && ! isset($this->loadedBuckets[$dir.'::'.$bucketName])) {
            $ipas = $this->streamLookupInSourceFiles($sources, $lookupKey);
        }

        if (! is_array($ipas) || $ipas === []) {
            return null;
        }

        $variants = [];
        foreach ($ipas as $ipa) {
            $normalized = $this->normalizeIpaString((string) $ipa);
            if ($normalized !== '' && $this->isValidIpa($normalized)) {
                $variants[$normalized] = [
                    'ipa' => $normalized,
                    'label' => null,
                ];
            }
        }

        if ($variants === []) {
            return null;
        }

        $variantList = array_values($variants);

        return [
            'ipa' => $variantList[0]['ipa'],
            'variants' => $variantList,
        ];
    }

    /**
     * Tầng 3: Sinh phiên âm IPA bằng eSpeak NG thông qua Symfony Process.
     */
    private function lookupFromEspeakNg(string $word): ?string
    {
        $enabled = $this->espeakEnabled ?? (bool) config('services.ipa.espeak_enabled', true);
        if (! $enabled || ! function_exists('proc_open')) {
            return null;
        }

        $resolvedBinary = $this->resolveEspeakBinary();
        if ($resolvedBinary === null) {
            return null;
        }

        $timeout = max(1, (int) config('services.ipa.espeak_timeout', 4));

        try {
            $process = new Process([$resolvedBinary, '-v', 'en', '--ipa', '-q', $word]);
            $process->setTimeout($timeout);
            $process->run();

            if (! $process->isSuccessful()) {
                return null;
            }

            $rawOutput = trim($process->getOutput());
            if ($rawOutput === '') {
                return null;
            }

            $collapsed = preg_replace('/\s+/u', ' ', $rawOutput) ?? '';
            // Bỏ ký tự nối âm đặc thù của espeak nếu có để chuẩn hóa hiển thị
            $cleaned = str_replace('͡', '', trim($collapsed));
            $normalized = $this->normalizeIpaString($cleaned);

            return $this->isValidIpa($normalized) ? $normalized : null;
        } catch (\Throwable $e) {
            Log::debug('eSpeak NG execution skipped: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Chạy callback trong atomic lock nếu cache driver hỗ trợ, kèm double-checked locking và fallback an toàn.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function runWithAtomicLock(string $lockKey, string $cacheKey, callable $callback): mixed
    {
        try {
            $store = Cache::getStore();
            if ($store instanceof LockProvider) {
                return Cache::lock($lockKey, 10)->block(5, $callback);
            }
        } catch (\Throwable $e) {
            Log::debug('IpaPronunciationService atomic lock fallback: '.$e->getMessage());

            // Nếu hết thời gian chờ lock, tiến trình giữ lock có thể đã kịp ghi vào cache
            $cachedAfterWait = $this->readValidCache($cacheKey);
            if ($cachedAfterWait !== null) {
                return [
                    'payload' => $cachedAfterWait,
                    'cached' => true,
                ];
            }
        }

        return $callback();
    }

    /**
     * Đọc cache và đảm bảo dữ liệu hợp lệ.
     *
     * @return array<string, mixed>|null
     */
    private function readValidCache(string $cacheKey): ?array
    {
        $cached = Cache::get($cacheKey);

        if (
            is_array($cached)
            && ($cached['found'] ?? false) === true
            && is_string($cached['ipa'] ?? null)
            && $this->isValidIpa($cached['ipa'])
        ) {
            return $cached;
        }

        return null;
    }

    /**
     * Điều chỉnh biến thể ưu tiên theo loại từ (nếu người dùng đã chọn) mà không cần gọi lại API.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function finalizeResponse(array $payload, ?string $partOfSpeech, bool $cached): array
    {
        $payload['cached'] = $cached;

        $variants = $payload['variants'] ?? [];
        if ($partOfSpeech !== null && trim($partOfSpeech) !== '' && is_array($variants) && count($variants) > 1) {
            $needle = mb_strtolower(trim($partOfSpeech), 'UTF-8');
            foreach ($variants as $variant) {
                $label = mb_strtolower((string) ($variant['label'] ?? ''), 'UTF-8');
                if ($label !== '' && str_contains($label, $needle)) {
                    $payload['ipa'] = $variant['ipa'];
                    break;
                }
            }
        }

        return $payload;
    }

    /**
     * Tạo cấu trúc response chuẩn khi không tìm thấy IPA.
     *
     * @param  list<array<string, mixed>>  $parts
     * @return array<string, mixed>
     */
    private function buildNotFoundResponse(
        string $word,
        bool $isPhrase,
        array $parts,
        bool $fallbackUsed,
        string $message
    ): array {
        return [
            'success' => true,
            'status' => 'not_found',
            'found' => false,
            'word' => $word,
            'is_phrase' => $isPhrase,
            'ipa' => null,
            'variants' => [],
            'parts' => $parts,
            'source' => null,
            'fallback_used' => $fallbackUsed,
            'cached' => false,
            'message' => $message,
        ];
    }

    /**
     * Tách cụm từ thành các từ thành phần hợp lệ giữ nguyên thứ tự.
     *
     * @return list<string>
     */
    private function splitIntoPhraseTokens(string $phrase): array
    {
        $rawParts = preg_split('/\s+/u', $phrase, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        // Nếu chỉ là 1 chuỗi nối bằng gạch nối (vd: state-of-the-art) mà tra nguyên cụm không thấy
        if (count($rawParts) === 1 && str_contains($rawParts[0], '-')) {
            $rawParts = preg_split('/-+/u', $rawParts[0], -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }

        $tokens = [];
        foreach ($rawParts as $part) {
            $cleaned = trim($part, " \t\n\r\0\x0B.,!?;:\"'()[]{}");
            if ($cleaned !== '' && preg_match('/[a-zA-Z]/', $cleaned) === 1) {
                $tokens[] = $cleaned;
            }
        }

        return $tokens;
    }

    /**
     * Chuẩn hóa chuỗi IPA về định dạng /.../.
     */
    private function normalizeIpaString(string $rawIpa): string
    {
        $trimmed = trim($rawIpa);
        if ($trimmed === '') {
            return '';
        }

        $inner = trim($trimmed, "/[] \t\n\r");
        $inner = preg_replace('/\s+/u', ' ', $inner) ?? '';

        return $inner !== '' ? '/'.$inner.'/' : '';
    }

    /**
     * Thu thập và gộp nhãn loại từ cho một biến thể IPA từ Free Dictionary API.
     *
     * @param  array<string, array{ipa: string, label: ?string}>  $uniqueVariants
     */
    private function collectValidVariant(array &$uniqueVariants, string $rawIpa, ?string $posLabel): void
    {
        $normalized = $this->normalizeIpaString($rawIpa);
        if ($normalized === '' || ! $this->isValidIpa($normalized)) {
            return;
        }

        if (! isset($uniqueVariants[$normalized])) {
            $uniqueVariants[$normalized] = [
                'ipa' => $normalized,
                'label' => $posLabel,
            ];

            return;
        }

        if ($posLabel !== null && $uniqueVariants[$normalized]['label'] === null) {
            $uniqueVariants[$normalized]['label'] = $posLabel;
        } elseif (
            $posLabel !== null
            && $uniqueVariants[$normalized]['label'] !== null
            && ! str_contains($uniqueVariants[$normalized]['label'], $posLabel)
        ) {
            $uniqueVariants[$normalized]['label'] .= ' / '.$posLabel;
        }
    }

    /**
     * Trích xuất nhãn loại từ từ entry của Free Dictionary API.
     *
     * @param  array<string, mixed>  $entry
     */
    private function extractEntryPosLabel(array $entry): ?string
    {
        $meanings = $entry['meanings'] ?? [];
        if (! is_array($meanings) || $meanings === []) {
            return null;
        }

        $labels = [];
        foreach ($meanings as $meaning) {
            if (! is_array($meaning) || ! is_string($meaning['partOfSpeech'] ?? null)) {
                continue;
            }
            $pos = ucfirst(strtolower(trim($meaning['partOfSpeech'])));
            if ($pos !== '' && ! in_array($pos, $labels, true)) {
                $labels[] = $pos;
            }
        }

        return $labels !== [] ? implode(' / ', $labels) : null;
    }

    private function getDictionaryDir(): string
    {
        return $this->dictionaryDir ?? (string) config('services.ipa.dictionary_dir', storage_path('app/dictionaries'));
    }

    /**
     * @return list<string>
     */
    private function getDictionarySourceFiles(string $dir): array
    {
        $candidates = [
            $dir.DIRECTORY_SEPARATOR.'en_US.txt',
            $dir.DIRECTORY_SEPARATOR.'en_UK.txt',
        ];

        $existing = [];
        foreach ($candidates as $path) {
            if (is_file($path) && is_readable($path)) {
                $existing[] = $path;
            }
        }

        return $existing;
    }

    /**
     * @param  list<string>  $sources
     */
    private function computeSourcesSignature(array $sources): string
    {
        $parts = [];
        foreach ($sources as $path) {
            $parts[] = basename($path).':'.(@filemtime($path) ?: 0).':'.(@filesize($path) ?: 0);
        }

        return sha1(implode('|', $parts));
    }

    /**
     * Phân tích một dòng thực tế của tệp ipa-dict: "word\t/ipa1/, /ipa2/".
     *
     * @return array{0: string, 1: list<string>}|null
     */
    private function parseIpaDictLine(string $line): ?array
    {
        $trimmedLine = trim($line, "\r\n");
        if ($trimmedLine === '' || ! str_contains($trimmedLine, "\t")) {
            return null;
        }

        [$rawWord, $rawIpas] = explode("\t", $trimmedLine, 2);
        $wordKey = mb_strtolower(trim($rawWord), 'UTF-8');
        if ($wordKey === '') {
            return null;
        }

        $rawVariants = explode(',', $rawIpas);
        $validIpas = [];
        foreach ($rawVariants as $rawVariant) {
            $normalized = $this->normalizeIpaString($rawVariant);
            if ($normalized !== '' && $this->isValidIpa($normalized) && ! in_array($normalized, $validIpas, true)) {
                $validIpas[] = $normalized;
            }
        }

        return $validIpas !== [] ? [$wordKey, $validIpas] : null;
    }

    private function resolveBucketName(string $wordKey): string
    {
        $firstChar = substr($wordKey, 0, 1);

        return preg_match('/^[a-z]$/', $firstChar) === 1 ? $firstChar : '_';
    }

    /**
     * @return array<string, list<string>>|null
     */
    private function loadBucket(string $dir, string $bucketName): ?array
    {
        $cacheMemoKey = $dir.'::'.$bucketName;
        if (array_key_exists($cacheMemoKey, $this->loadedBuckets)) {
            return $this->loadedBuckets[$cacheMemoKey];
        }

        $bucketPath = $dir.DIRECTORY_SEPARATOR.'buckets'.DIRECTORY_SEPARATOR.$bucketName.'.json';
        if (! is_file($bucketPath)) {
            // Bucket hợp lệ có thể rỗng nếu không có từ nào bắt đầu bằng ký tự này
            $this->loadedBuckets[$cacheMemoKey] = [];

            return [];
        }

        $raw = @file_get_contents($bucketPath);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (! is_array($decoded)) {
            return null;
        }

        $this->loadedBuckets[$cacheMemoKey] = $decoded;

        return $decoded;
    }

    /**
     * Fallback đọc tuần tự chỉ khi không thể ghi chỉ mục bucket lên đĩa.
     *
     * @param  list<string>  $sources
     * @return list<string>|null
     */
    private function streamLookupInSourceFiles(array $sources, string $lookupKey): ?array
    {
        foreach ($sources as $sourcePath) {
            $handle = @fopen($sourcePath, 'rb');
            if ($handle === false) {
                continue;
            }

            try {
                while (($line = fgets($handle)) !== false) {
                    $parsed = $this->parseIpaDictLine($line);
                    if ($parsed !== null && $parsed[0] === $lookupKey) {
                        return $parsed[1];
                    }
                }
            } finally {
                fclose($handle);
            }
        }

        return null;
    }

    private function resolveEspeakBinary(): ?string
    {
        $configured = trim($this->espeakBinary ?? (string) config('services.ipa.espeak_binary', 'espeak-ng'));
        if ($configured === '') {
            return null;
        }

        if (str_contains($configured, '/') || str_contains($configured, '\\')) {
            if (! is_file($configured)) {
                return null;
            }

            if (DIRECTORY_SEPARATOR !== '\\' && ! is_executable($configured)) {
                return null;
            }

            return $configured;
        }

        return (new ExecutableFinder)->find($configured);
    }
}
