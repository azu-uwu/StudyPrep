<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class AiQuotaService
{
    public const FEATURE_CAPABILITY_ANALYSIS = 'CAPABILITY_ANALYSIS';

    public const FEATURE_SPEAKING_GRADING = 'SPEAKING_GRADING';

    public const FEATURE_WRITING_GRADING = 'WRITING_GRADING';

    public const ALLOWED_FEATURES = [
        self::FEATURE_CAPABILITY_ANALYSIS,
        self::FEATURE_SPEAKING_GRADING,
        self::FEATURE_WRITING_GRADING,
    ];

    public function __construct(
        protected ?string $projectId = null
    ) {
        $this->projectId = $this->projectId ?? (string) config('ai_analysis.quota.project_id', 'studyprep');
    }

    /**
     * Xác thực xem chức năng AI có nằm trong danh mục được hỗ trợ hay không.
     */
    public function isValidFeature(string $feature): bool
    {
        return in_array($feature, self::ALLOWED_FEATURES, true);
    }

    /**
     * Lấy định danh project phục vụ quản lý quota dùng chung.
     */
    public function getProjectId(): string
    {
        return $this->projectId;
    }

    /**
     * Ước tính số token đầu vào từ payload theo tỷ lệ ký tự/token cấu hình.
     *
     * @param  array<string, mixed>|string  $payload
     */
    public function getEstimatedTokens(array|string $payload): int
    {
        $charsPerToken = (float) config('ai_analysis.gemini.chars_per_token', 3.5);
        if ($charsPerToken <= 0.0) {
            $charsPerToken = 3.5;
        }

        $text = is_array($payload)
            ? (json_encode($payload, JSON_UNESCAPED_UNICODE) ?: '')
            : $payload;

        $length = mb_strlen($text, 'UTF-8');

        return (int) ceil($length / $charsPerToken);
    }

    /**
     * Kiểm tra trạng thái quota của người dùng (chỉ đọc, không tăng bộ đếm).
     *
     * @return array{
     *     allowed: bool,
     *     limit: ?int,
     *     used: int,
     *     remaining: ?int,
     *     reset_at: string,
     *     retry_after_seconds: ?int
     * }
     */
    public function checkUserDailyLimit(
        int $userId,
        string $feature = self::FEATURE_CAPABILITY_ANALYSIS,
        ?Carbon $now = null
    ): array {
        $time = $now ?? now();
        $resetAt = $time->copy()->endOfDay();

        if (! $this->isValidFeature($feature)) {
            return [
                'allowed' => false,
                'reason_code' => 'INVALID_FEATURE',
                'message' => "Chức năng AI '{$feature}' không hợp lệ hoặc chưa được hỗ trợ.",
                'limit' => null,
                'used' => 0,
                'remaining' => null,
                'reset_at' => $resetAt->toIso8601String(),
                'retry_after_seconds' => null,
            ];
        }

        $limit = $this->getUserDailyLimit($feature);

        // Nếu feature không có cấu hình quota cá nhân, bỏ qua giới hạn cá nhân
        if ($limit === null) {
            return [
                'allowed' => true,
                'limit' => null,
                'used' => 0,
                'remaining' => null,
                'reset_at' => $resetAt->toIso8601String(),
                'retry_after_seconds' => null,
            ];
        }

        $dateKey = $time->toDateString();
        $cacheKey = $this->buildUserCacheKey($userId, $feature, $dateKey);

        try {
            $used = (int) Cache::get($cacheKey, 0);
        } catch (\Throwable $e) {
            Log::warning('AiQuotaService: Cache read error in checkUserDailyLimit.');

            return [
                'allowed' => false,
                'reason_code' => 'CACHE_READ_ERROR',
                'message' => 'Lỗi đọc bộ nhớ tạm quota người dùng.',
                'limit' => $limit,
                'used' => 0,
                'remaining' => 0,
                'reset_at' => $resetAt->toIso8601String(),
                'retry_after_seconds' => 5,
            ];
        }

        $remaining = max(0, $limit - $used);
        $allowed = ($used < $limit);
        $retryAfterSeconds = $allowed ? null : max(1, $time->diffInSeconds($resetAt));

        return [
            'allowed' => $allowed,
            'limit' => $limit,
            'used' => $used,
            'remaining' => $remaining,
            'reset_at' => $resetAt->toIso8601String(),
            'retry_after_seconds' => $retryAfterSeconds,
        ];
    }

    /**
     * Kiểm tra trạng thái quota chung Gemini: RPM, RPD, TPM (chỉ đọc, không tăng bộ đếm).
     *
     * @return array{
     *     allowed: bool,
     *     reason_code: ?string,
     *     retry_after_seconds: ?int,
     *     rpm: array{limit: int, used: int, remaining: int},
     *     rpd: array{limit: int, used: int, remaining: int, reset_at: string},
     *     tpm: array{limit: int, used: int, remaining: int}
     * }
     */
    public function checkGlobalQuota(?string $model = null, int $estimatedTokens = 0, ?Carbon $now = null): array
    {
        $time = $now ?? now();
        $targetModel = $model ?? $this->getDefaultModel();
        $limits = $this->getGlobalLimits($targetModel);

        $minuteKey = $time->format('YmdHi');
        $dateKey = $time->toDateString();

        $rpmKey = $this->buildRpmCacheKey($targetModel, $minuteKey);
        $rpdKey = $this->buildRpdCacheKey($targetModel, $dateKey);
        $tpmKey = $this->buildTpmCacheKey($targetModel, $minuteKey);

        try {
            $rpmUsed = (int) Cache::get($rpmKey, 0);
            $rpdUsed = (int) Cache::get($rpdKey, 0);
            $tpmUsed = (int) Cache::get($tpmKey, 0);
        } catch (\Throwable $e) {
            Log::warning('AiQuotaService: Cache read error in checkGlobalQuota.');

            return [
                'allowed' => false,
                'reason_code' => 'QUOTA_UNAVAILABLE',
                'retry_after_seconds' => 5,
                'rpm' => ['limit' => $limits['rpm'], 'used' => 0, 'remaining' => 0],
                'rpd' => ['limit' => $limits['rpd'], 'used' => 0, 'remaining' => 0, 'reset_at' => $time->copy()->endOfDay()->toIso8601String()],
                'tpm' => ['limit' => $limits['tpm'], 'used' => 0, 'remaining' => 0],
            ];
        }

        $rpmRemaining = max(0, $limits['rpm'] - $rpmUsed);
        $rpdRemaining = max(0, $limits['rpd'] - $rpdUsed);
        $tpmRemaining = max(0, $limits['tpm'] - $tpmUsed);

        $secondsUntilMinuteEnd = max(1, 60 - $time->second);
        $endOfDay = $time->copy()->endOfDay();
        $secondsUntilDayEnd = max(1, $time->diffInSeconds($endOfDay));

        $allowed = true;
        $reasonCode = null;
        $retryAfterSeconds = null;

        if ($rpmUsed >= $limits['rpm']) {
            $allowed = false;
            $reasonCode = 'GLOBAL_RPM_LIMIT_EXCEEDED';
            $retryAfterSeconds = $secondsUntilMinuteEnd;
        } elseif ($rpdUsed >= $limits['rpd']) {
            $allowed = false;
            $reasonCode = 'GLOBAL_RPD_LIMIT_EXCEEDED';
            $retryAfterSeconds = $secondsUntilDayEnd;
        } elseif (($tpmUsed + $estimatedTokens) > $limits['tpm']) {
            $allowed = false;
            $reasonCode = 'GLOBAL_TPM_LIMIT_EXCEEDED';
            $retryAfterSeconds = $secondsUntilMinuteEnd;
        }

        return [
            'allowed' => $allowed,
            'reason_code' => $reasonCode,
            'retry_after_seconds' => $retryAfterSeconds,
            'rpm' => [
                'limit' => $limits['rpm'],
                'used' => $rpmUsed,
                'remaining' => $rpmRemaining,
            ],
            'rpd' => [
                'limit' => $limits['rpd'],
                'used' => $rpdUsed,
                'remaining' => $rpdRemaining,
                'reset_at' => $endOfDay->toIso8601String(),
            ],
            'tpm' => [
                'limit' => $limits['tpm'],
                'used' => $tpmUsed,
                'remaining' => $tpmRemaining,
            ],
        ];
    }

    /**
     * Kiểm tra và giữ quota nguyên tử ngay trước khi gửi HTTP request.
     * Áp dụng atomic lock để đảm bảo không bị vượt giới hạn khi nhiều request đồng thời.
     * Sử dụng duy nhất một mốc thời gian ($now) được chụp sau khi lấy lock.
     * Kiểm tra kết quả ghi của từng thao tác Cache::put() và khôi phục an toàn nếu có lỗi.
     *
     * @return array{
     *     allowed: bool,
     *     reason_code: ?string,
     *     message: string,
     *     daily_user_limit?: ?int,
     *     daily_user_used?: int,
     *     daily_user_remaining?: ?int,
     *     quota_reset_at?: string,
     *     retry_after_seconds?: ?int,
     *     rpm?: array{limit: int, used: int, remaining: int},
     *     rpd?: array{limit: int, used: int, remaining: int},
     *     tpm?: array{limit: int, used: int, remaining: int}
     * }
     */
    public function reserveQuota(
        int $userId,
        string $feature = self::FEATURE_CAPABILITY_ANALYSIS,
        ?string $model = null,
        int $estimatedTokens = 0
    ): array {
        if (! $this->isValidFeature($feature)) {
            return [
                'allowed' => false,
                'reason_code' => 'INVALID_FEATURE',
                'message' => "Chức năng AI '{$feature}' không hợp lệ hoặc chưa được hỗ trợ.",
                'retry_after_seconds' => null,
            ];
        }

        $lockKey = "ai_quota_lock:{$this->projectId}";

        try {
            $lock = Cache::lock($lockKey, 5);
            $lock->block(3);
        } catch (LockTimeoutException $e) {
            return [
                'allowed' => false,
                'reason_code' => 'QUOTA_UNAVAILABLE',
                'message' => 'Hệ thống đang bận xử lý hạn mức quota, vui lòng thử lại sau giây lát.',
                'retry_after_seconds' => 3,
            ];
        } catch (\Throwable $e) {
            Log::warning('AiQuotaService: Cache infrastructure failure during lock acquisition.');

            return [
                'allowed' => false,
                'reason_code' => 'QUOTA_UNAVAILABLE',
                'message' => 'Không thể kết nối dịch vụ cache để kiểm tra quota.',
                'retry_after_seconds' => 5,
            ];
        }

        try {
            // Chụp một mốc thời gian duy nhất trong suốt quá trình kiểm tra và ghi nhận
            $now = now();

            // 1. Kiểm tra Quota người dùng với mốc thời gian cố định
            $userQuota = $this->checkUserDailyLimit($userId, $feature, $now);
            if (! $userQuota['allowed']) {
                $isCacheError = ($userQuota['reason_code'] ?? null) === 'CACHE_READ_ERROR';
                if ($isCacheError) {
                    return [
                        'allowed' => false,
                        'reason_code' => 'QUOTA_UNAVAILABLE',
                        'message' => 'Dịch vụ cache tạm thời không khả dụng khi kiểm tra quota người dùng.',
                        'daily_user_limit' => $userQuota['limit'],
                        'daily_user_used' => 0,
                        'daily_user_remaining' => 0,
                        'quota_reset_at' => $userQuota['reset_at'],
                        'retry_after_seconds' => $userQuota['retry_after_seconds'],
                    ];
                }

                return [
                    'allowed' => false,
                    'reason_code' => 'USER_DAILY_LIMIT_EXCEEDED',
                    'message' => 'Đã đạt giới hạn số lần phân tích AI trong ngày (tối đa '.$userQuota['limit'].' lần/ngày).',
                    'daily_user_limit' => $userQuota['limit'],
                    'daily_user_used' => $userQuota['used'],
                    'daily_user_remaining' => 0,
                    'quota_reset_at' => $userQuota['reset_at'],
                    'retry_after_seconds' => $userQuota['retry_after_seconds'],
                ];
            }

            // 2. Kiểm tra Quota chung Gemini với cùng mốc thời gian
            $globalQuota = $this->checkGlobalQuota($model, $estimatedTokens, $now);
            if (! $globalQuota['allowed']) {
                $msg = match ($globalQuota['reason_code']) {
                    'GLOBAL_RPM_LIMIT_EXCEEDED' => 'Hệ thống đang xử lý nhiều yêu cầu AI cùng lúc (đạt giới hạn RPM), vui lòng thử lại sau giây lát.',
                    'GLOBAL_RPD_LIMIT_EXCEEDED' => 'Hạn mức phân tích AI toàn hệ thống trong ngày đã đạt giới hạn (RPD).',
                    'GLOBAL_TPM_LIMIT_EXCEEDED' => 'Lượng token xử lý trong một phút đã đạt giới hạn (TPM), vui lòng thử lại sau giây lát.',
                    default => 'Hạn mức AI tạm thời không khả dụng.',
                };

                return [
                    'allowed' => false,
                    'reason_code' => $globalQuota['reason_code'],
                    'message' => $msg,
                    'retry_after_seconds' => $globalQuota['retry_after_seconds'],
                    'rpm' => $globalQuota['rpm'],
                    'rpd' => $globalQuota['rpd'],
                    'tpm' => $globalQuota['tpm'],
                ];
            }

            // 3. Toàn bộ điều kiện đều đạt -> Kiểm tra quyền sở hữu quota lock trước khi ghi các bộ đếm
            if (! $this->isLockOwned($lock)) {
                Log::warning('AiQuotaService: Lost quota lock before writing counters.');

                return [
                    'allowed' => false,
                    'reason_code' => 'QUOTA_UNAVAILABLE',
                    'message' => 'Đã mất quyền sở hữu khóa quota trước khi cập nhật bộ đếm.',
                    'retry_after_seconds' => 3,
                ];
            }

            $targetModel = $model ?? $this->getDefaultModel();
            $minuteKey = $now->format('YmdHi');
            $dateKey = $now->toDateString();
            $endOfDay = $now->copy()->endOfDay();

            $userKey = $this->buildUserCacheKey($userId, $feature, $dateKey);
            $rpmKey = $this->buildRpmCacheKey($targetModel, $minuteKey);
            $rpdKey = $this->buildRpdCacheKey($targetModel, $dateKey);
            $tpmKey = $this->buildTpmCacheKey($targetModel, $minuteKey);

            $oldUserUsed = $userQuota['used'];
            $oldRpmUsed = $globalQuota['rpm']['used'];
            $oldRpdUsed = $globalQuota['rpd']['used'];
            $oldTpmUsed = $globalQuota['tpm']['used'];

            $newUserUsed = $oldUserUsed + 1;
            $newRpmUsed = $oldRpmUsed + 1;
            $newRpdUsed = $oldRpdUsed + 1;
            $newTpmUsed = $oldTpmUsed + $estimatedTokens;

            $writtenRecords = [];

            try {
                if ($userQuota['limit'] !== null) {
                    if (! $this->isLockOwned($lock)) {
                        throw new \RuntimeException('Lost quota lock before writing user quota cache.');
                    }
                    $putUser = Cache::put($userKey, $newUserUsed, $endOfDay);
                    if (! $putUser) {
                        throw new \RuntimeException('Failed to write user quota cache.');
                    }
                    $writtenRecords[] = ['key' => $userKey, 'old' => $oldUserUsed, 'ttl' => $endOfDay];
                }

                if (! $this->isLockOwned($lock)) {
                    throw new \RuntimeException('Lost quota lock before writing RPM quota cache.');
                }
                $putRpm = Cache::put($rpmKey, $newRpmUsed, $now->copy()->addSeconds(65));
                if (! $putRpm) {
                    throw new \RuntimeException('Failed to write RPM quota cache.');
                }
                $writtenRecords[] = ['key' => $rpmKey, 'old' => $oldRpmUsed, 'ttl' => $now->copy()->addSeconds(65)];

                if (! $this->isLockOwned($lock)) {
                    throw new \RuntimeException('Lost quota lock before writing RPD quota cache.');
                }
                $putRpd = Cache::put($rpdKey, $newRpdUsed, $endOfDay);
                if (! $putRpd) {
                    throw new \RuntimeException('Failed to write RPD quota cache.');
                }
                $writtenRecords[] = ['key' => $rpdKey, 'old' => $oldRpdUsed, 'ttl' => $endOfDay];

                if (! $this->isLockOwned($lock)) {
                    throw new \RuntimeException('Lost quota lock before writing TPM quota cache.');
                }
                $putTpm = Cache::put($tpmKey, $newTpmUsed, $now->copy()->addSeconds(65));
                if (! $putTpm) {
                    throw new \RuntimeException('Failed to write TPM quota cache.');
                }
                $writtenRecords[] = ['key' => $tpmKey, 'old' => $oldTpmUsed, 'ttl' => $now->copy()->addSeconds(65)];
            } catch (\Throwable $e) {
                // Kiểm tra quyền sở hữu quota lock trước và trong quá trình rollback
                if (! $this->isLockOwned($lock)) {
                    Log::warning('AiQuotaService: Lost quota lock before rollback; aborting rollback to prevent overwriting other processes.');
                } else {
                    foreach ($writtenRecords as $w) {
                        if (! $this->isLockOwned($lock)) {
                            Log::warning('AiQuotaService: Lost quota lock during rollback; stopping further rollback.');
                            break;
                        }

                        try {
                            if ($w['old'] === 0) {
                                $forgotten = Cache::forget($w['key']);
                                if (! $forgotten) {
                                    Log::warning('AiQuotaService: Cache::forget returned false during rollback for key: '.$w['key']);
                                }
                            } else {
                                $restored = Cache::put($w['key'], $w['old'], $w['ttl']);
                                if (! $restored) {
                                    Log::warning('AiQuotaService: Cache::put returned false during rollback for key: '.$w['key']);
                                }
                            }
                        } catch (\Throwable) {
                            Log::warning('AiQuotaService: Exception occurred during quota rollback for key: '.$w['key']);
                        }
                    }
                }

                Log::warning('AiQuotaService: Cache write failure during quota reservation.');

                return [
                    'allowed' => false,
                    'reason_code' => 'QUOTA_UNAVAILABLE',
                    'message' => 'Không thể lưu trữ trạng thái quota vào cache.',
                    'retry_after_seconds' => 5,
                ];
            }

            // 4. Kiểm tra lại quyền sở hữu quota lock trước khi xác nhận allowed = true
            if (! $this->isLockOwned($lock)) {
                Log::warning('AiQuotaService: Lost quota lock after writing counters but before confirmation.');

                return [
                    'allowed' => false,
                    'reason_code' => 'QUOTA_UNAVAILABLE',
                    'message' => 'Đã mất quyền sở hữu khóa quota sau khi ghi nhận bộ đếm.',
                    'retry_after_seconds' => 3,
                ];
            }

            return [
                'allowed' => true,
                'reason_code' => null,
                'message' => 'Giữ quota thành công.',
                'daily_user_limit' => $userQuota['limit'],
                'daily_user_used' => $userQuota['limit'] !== null ? $newUserUsed : 0,
                'daily_user_remaining' => $userQuota['limit'] !== null ? max(0, $userQuota['limit'] - $newUserUsed) : null,
                'quota_reset_at' => $userQuota['reset_at'],
                'retry_after_seconds' => null,
                'rpm' => [
                    'limit' => $globalQuota['rpm']['limit'],
                    'used' => $newRpmUsed,
                    'remaining' => max(0, $globalQuota['rpm']['limit'] - $newRpmUsed),
                ],
                'rpd' => [
                    'limit' => $globalQuota['rpd']['limit'],
                    'used' => $newRpdUsed,
                    'remaining' => max(0, $globalQuota['rpd']['limit'] - $newRpdUsed),
                ],
                'tpm' => [
                    'limit' => $globalQuota['tpm']['limit'],
                    'used' => $newTpmUsed,
                    'remaining' => max(0, $globalQuota['tpm']['limit'] - $newTpmUsed),
                ],
            ];
        } finally {
            if ($this->isLockOwned($lock)) {
                try {
                    $lock->release();
                } catch (\Throwable) {
                    Log::warning('AiQuotaService: Error releasing quota lock.');
                }
            }
        }
    }

    /**
     * Kiểm tra quyền sở hữu khóa cache an toàn theo cơ chế fail-closed.
     */
    protected function isLockOwned(mixed $lock): bool
    {
        if (! is_object($lock) || ! method_exists($lock, 'isOwnedByCurrentProcess')) {
            Log::warning('AiQuotaService: Invalid lock instance or missing ownership check support.');

            return false;
        }

        try {
            return (bool) $lock->isOwnedByCurrentProcess();
        } catch (\Throwable) {
            Log::warning('AiQuotaService: Cache exception while checking quota lock ownership.');

            return false;
        }
    }

    /**
     * Lấy giới hạn số request/ngày của người dùng theo chức năng.
     * Trả về null nếu tính năng không áp dụng giới hạn cá nhân riêng (như Speaking/Writing).
     */
    protected function getUserDailyLimit(string $feature): ?int
    {
        if ($feature === self::FEATURE_CAPABILITY_ANALYSIS) {
            $limit = config('ai_analysis.limits.daily_user_limit', 3);

            return is_numeric($limit) ? max(1, (int) $limit) : 3;
        }

        // Không áp đặt quota cá nhân mặc định cho các tính năng khác khi chưa được cấu hình
        return null;
    }

    /**
     * Lấy các giới hạn RPM, RPD, TPM cho model mục tiêu.
     *
     * @return array{rpm: int, rpd: int, tpm: int}
     */
    protected function getGlobalLimits(string $model): array
    {
        $rpm = (int) (config("ai_analysis.quota.models.{$model}.rpm")
            ?? config('ai_analysis.quota.default.rpm', 2));

        $rpd = (int) (config("ai_analysis.quota.models.{$model}.rpd")
            ?? config('ai_analysis.quota.default.rpd', 10));

        $tpm = (int) (config("ai_analysis.quota.models.{$model}.tpm")
            ?? config('ai_analysis.quota.default.tpm', 60000));

        return [
            'rpm' => max(1, $rpm),
            'rpd' => max(1, $rpd),
            'tpm' => max(100, $tpm),
        ];
    }

    protected function getDefaultModel(): string
    {
        return (string) config('services.gemini.model', 'gemini-3.5-flash-lite');
    }

    protected function buildUserCacheKey(int $userId, string $feature, string $dateKey): string
    {
        return "ai_quota:user:{$feature}:{$userId}:{$dateKey}";
    }

    protected function buildRpmCacheKey(string $model, string $minuteKey): string
    {
        return "ai_quota:rpm:{$this->projectId}:{$model}:{$minuteKey}";
    }

    protected function buildRpdCacheKey(string $model, string $dateKey): string
    {
        return "ai_quota:rpd:{$this->projectId}:{$model}:{$dateKey}";
    }

    protected function buildTpmCacheKey(string $model, string $minuteKey): string
    {
        return "ai_quota:tpm:{$this->projectId}:{$model}:{$minuteKey}";
    }
}
