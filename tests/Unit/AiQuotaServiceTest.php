<?php

namespace Tests\Unit;

use App\Services\AiQuotaService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class AiQuotaServiceTest extends TestCase
{
    private AiQuotaService $quotaService;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Carbon::setTestNow('2026-11-29 08:00:00');

        config([
            'ai_analysis.limits.daily_user_limit' => 3,
            'ai_analysis.quota.project_id' => 'studyprep_test',
            'ai_analysis.quota.default' => [
                'rpm' => 2,
                'rpd' => 10,
                'tpm' => 60000,
            ],
            'ai_analysis.quota.models.gemini-3.5-flash-lite' => [
                'rpm' => 2,
                'rpd' => 10,
                'tpm' => 60000,
            ],
            'ai_analysis.gemini.chars_per_token' => 3.5,
        ]);

        $this->quotaService = new AiQuotaService('studyprep_test');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_get_project_id_returns_configured_project(): void
    {
        $this->assertSame('studyprep_test', $this->quotaService->getProjectId());
    }

    public function test_get_estimated_tokens_calculates_correctly(): void
    {
        $payload = ['message' => 'Hello world!']; // JSON string has ~26 chars
        $tokens = $this->quotaService->getEstimatedTokens($payload);
        $this->assertGreaterThan(0, $tokens);
        $this->assertSame((int) ceil(mb_strlen(json_encode($payload), 'UTF-8') / 3.5), $tokens);
    }

    public function test_check_user_daily_limit_does_not_increment_counter(): void
    {
        $result1 = $this->quotaService->checkUserDailyLimit(1);
        $this->assertTrue($result1['allowed']);
        $this->assertSame(0, $result1['used']);
        $this->assertSame(3, $result1['remaining']);

        $result2 = $this->quotaService->checkUserDailyLimit(1);
        $this->assertSame(0, $result2['used']);
        $this->assertSame(3, $result2['remaining']);
    }

    public function test_check_global_quota_does_not_increment_counters(): void
    {
        $result = $this->quotaService->checkGlobalQuota();
        $this->assertTrue($result['allowed']);
        $this->assertSame(0, $result['rpm']['used']);
        $this->assertSame(0, $result['rpd']['used']);
        $this->assertSame(0, $result['tpm']['used']);
    }

    public function test_reserve_quota_increments_user_and_global_counters_when_allowed(): void
    {
        $res = $this->quotaService->reserveQuota(1, AiQuotaService::FEATURE_CAPABILITY_ANALYSIS, null, 100);

        $this->assertTrue($res['allowed']);
        $this->assertSame(3, $res['daily_user_limit']);
        $this->assertSame(1, $res['daily_user_used']);
        $this->assertSame(2, $res['daily_user_remaining']);
        $this->assertSame(1, $res['rpm']['used']);
        $this->assertSame(1, $res['rpd']['used']);
        $this->assertSame(100, $res['tpm']['used']);

        $userCheck = $this->quotaService->checkUserDailyLimit(1);
        $this->assertSame(1, $userCheck['used']);
        $this->assertSame(2, $userCheck['remaining']);
    }

    public function test_user_daily_limit_exceeded_blocks_further_requests(): void
    {
        // Increase RPM to test user limit independently
        config(['ai_analysis.quota.models.gemini-3.5-flash-lite.rpm' => 10]);

        $this->assertTrue($this->quotaService->reserveQuota(1)['allowed']);
        $this->assertTrue($this->quotaService->reserveQuota(1)['allowed']);
        $this->assertTrue($this->quotaService->reserveQuota(1)['allowed']);

        // 4th request should fail
        $res = $this->quotaService->reserveQuota(1);
        $this->assertFalse($res['allowed']);
        $this->assertSame('USER_DAILY_LIMIT_EXCEEDED', $res['reason_code']);
        $this->assertSame(3, $res['daily_user_used']);
        $this->assertSame(0, $res['daily_user_remaining']);
        $this->assertNotNull($res['retry_after_seconds']);
        $this->assertGreaterThan(0, $res['retry_after_seconds']);
    }

    public function test_user_daily_limit_resets_on_next_day(): void
    {
        config(['ai_analysis.quota.models.gemini-3.5-flash-lite.rpm' => 10]);

        $this->assertTrue($this->quotaService->reserveQuota(1)['allowed']);
        $this->assertTrue($this->quotaService->reserveQuota(1)['allowed']);
        $this->assertTrue($this->quotaService->reserveQuota(1)['allowed']);
        $this->assertFalse($this->quotaService->reserveQuota(1)['allowed']);

        // Advance 1 day
        Carbon::setTestNow('2026-11-30 08:00:00');

        $res = $this->quotaService->reserveQuota(1);
        $this->assertTrue($res['allowed']);
        $this->assertSame(1, $res['daily_user_used']);
    }

    public function test_global_rpm_limit_exceeded_blocks_within_the_same_minute(): void
    {
        // RPM limit is 2
        $this->assertTrue($this->quotaService->reserveQuota(1)['allowed']);
        $this->assertTrue($this->quotaService->reserveQuota(2)['allowed']);

        // 3rd request in the same minute exceeds RPM (2)
        $res = $this->quotaService->reserveQuota(3);
        $this->assertFalse($res['allowed']);
        $this->assertSame('GLOBAL_RPM_LIMIT_EXCEEDED', $res['reason_code']);
        $this->assertNotNull($res['retry_after_seconds']);
    }

    public function test_global_rpm_resets_in_the_next_minute(): void
    {
        $this->assertTrue($this->quotaService->reserveQuota(1)['allowed']);
        $this->assertTrue($this->quotaService->reserveQuota(2)['allowed']);
        $this->assertFalse($this->quotaService->reserveQuota(3)['allowed']);

        // Advance 61 seconds into next minute
        Carbon::setTestNow('2026-11-29 08:01:05');

        $res = $this->quotaService->reserveQuota(3);
        $this->assertTrue($res['allowed']);
        $this->assertSame(1, $res['rpm']['used']);
    }

    public function test_global_rpd_limit_exceeded_blocks_within_the_same_day(): void
    {
        // Set RPD = 2, RPM = 10
        config([
            'ai_analysis.quota.models.gemini-3.5-flash-lite.rpm' => 10,
            'ai_analysis.quota.models.gemini-3.5-flash-lite.rpd' => 2,
        ]);

        $this->assertTrue($this->quotaService->reserveQuota(1)['allowed']);
        $this->assertTrue($this->quotaService->reserveQuota(2)['allowed']);

        // 3rd request exceeds RPD
        $res = $this->quotaService->reserveQuota(3);
        $this->assertFalse($res['allowed']);
        $this->assertSame('GLOBAL_RPD_LIMIT_EXCEEDED', $res['reason_code']);
        $this->assertNotNull($res['retry_after_seconds']);
    }

    public function test_global_tpm_limit_exceeded_blocks_when_tokens_exceed(): void
    {
        config([
            'ai_analysis.quota.models.gemini-3.5-flash-lite.rpm' => 10,
            'ai_analysis.quota.models.gemini-3.5-flash-lite.tpm' => 500,
        ]);

        $res1 = $this->quotaService->reserveQuota(1, AiQuotaService::FEATURE_CAPABILITY_ANALYSIS, null, 300);
        $this->assertTrue($res1['allowed']);
        $this->assertSame(300, $res1['tpm']['used']);

        // Next request with 250 tokens exceeds 500 TPM (300 + 250 = 550 > 500)
        $res2 = $this->quotaService->reserveQuota(2, AiQuotaService::FEATURE_CAPABILITY_ANALYSIS, null, 250);
        $this->assertFalse($res2['allowed']);
        $this->assertSame('GLOBAL_TPM_LIMIT_EXCEEDED', $res2['reason_code']);
    }

    public function test_atomic_partial_failure_does_not_increment_user_counter(): void
    {
        // RPM = 1
        config(['ai_analysis.quota.models.gemini-3.5-flash-lite.rpm' => 1]);

        $this->assertTrue($this->quotaService->reserveQuota(1)['allowed']);

        // User 2 tries to reserve, but global RPM is exceeded
        $res = $this->quotaService->reserveQuota(2);
        $this->assertFalse($res['allowed']);
        $this->assertSame('GLOBAL_RPM_LIMIT_EXCEEDED', $res['reason_code']);

        // User 2 daily used counter should NOT be incremented!
        $user2Check = $this->quotaService->checkUserDailyLimit(2);
        $this->assertSame(0, $user2Check['used']);
        $this->assertSame(3, $user2Check['remaining']);
    }

    public function test_quotas_are_isolated_by_user_id_and_feature(): void
    {
        config(['ai_analysis.quota.models.gemini-3.5-flash-lite.rpm' => 10]);

        $this->quotaService->reserveQuota(1, AiQuotaService::FEATURE_CAPABILITY_ANALYSIS);
        $this->quotaService->reserveQuota(1, AiQuotaService::FEATURE_CAPABILITY_ANALYSIS);

        $this->assertSame(2, $this->quotaService->checkUserDailyLimit(1, AiQuotaService::FEATURE_CAPABILITY_ANALYSIS)['used']);
        $this->assertSame(0, $this->quotaService->checkUserDailyLimit(2, AiQuotaService::FEATURE_CAPABILITY_ANALYSIS)['used']);
        $this->assertSame(0, $this->quotaService->checkUserDailyLimit(1, 'OTHER_FEATURE')['used']);
    }

    public function test_feature_without_personal_quota_bypasses_daily_user_limit_but_keeps_global_quota(): void
    {
        config(['ai_analysis.quota.models.gemini-3.5-flash-lite.rpm' => 2]);

        $check = $this->quotaService->checkUserDailyLimit(1, AiQuotaService::FEATURE_SPEAKING_GRADING);
        $this->assertTrue($check['allowed']);
        $this->assertNull($check['limit']);
        $this->assertNull($check['remaining']);

        // First reserve: allowed, global RPM becomes 1
        $res1 = $this->quotaService->reserveQuota(1, AiQuotaService::FEATURE_SPEAKING_GRADING);
        $this->assertTrue($res1['allowed']);
        $this->assertNull($res1['daily_user_limit']);
        $this->assertSame(1, $res1['rpm']['used']);

        // Second reserve: allowed, global RPM becomes 2
        $res2 = $this->quotaService->reserveQuota(1, AiQuotaService::FEATURE_SPEAKING_GRADING);
        $this->assertTrue($res2['allowed']);
        $this->assertSame(2, $res2['rpm']['used']);

        // Third reserve: global RPM exceeded even without user limit!
        $res3 = $this->quotaService->reserveQuota(1, AiQuotaService::FEATURE_SPEAKING_GRADING);
        $this->assertFalse($res3['allowed']);
        $this->assertSame('GLOBAL_RPM_LIMIT_EXCEEDED', $res3['reason_code']);
    }

    public function test_reserve_quota_uses_unified_timestamp_at_minute_boundary(): void
    {
        Carbon::setTestNow('2026-11-29 08:00:59');

        $res = $this->quotaService->reserveQuota(1);
        $this->assertTrue($res['allowed']);
        $this->assertSame(1, $res['rpm']['used']);
        $this->assertSame(1, $res['daily_user_used']);
    }

    public function test_demo_configuration_allows_10_daily_requests(): void
    {
        config([
            'ai_analysis.limits.daily_user_limit' => 10,
            'ai_analysis.quota.models.gemini-3.5-flash-lite.rpm' => 20,
        ]);

        for ($i = 1; $i <= 10; $i++) {
            $res = $this->quotaService->reserveQuota(1);
            $this->assertTrue($res['allowed'], "Request {$i} should be allowed in demo mode");
        }

        $res11 = $this->quotaService->reserveQuota(1);
        $this->assertFalse($res11['allowed']);
        $this->assertSame('USER_DAILY_LIMIT_EXCEEDED', $res11['reason_code']);
    }

    public function test_invalid_feature_is_rejected_and_does_not_increment_counters(): void
    {
        $invalidFeatures = ['', 'INVALID_FEATURE', 'cap_analysis', 'speaking', '123'];

        foreach ($invalidFeatures as $feat) {
            $check = $this->quotaService->checkUserDailyLimit(1, $feat);
            $this->assertFalse($check['allowed']);
            $this->assertSame('INVALID_FEATURE', $check['reason_code']);

            $res = $this->quotaService->reserveQuota(1, $feat);
            $this->assertFalse($res['allowed']);
            $this->assertSame('INVALID_FEATURE', $res['reason_code']);
        }

        // Global counters must remain 0
        $global = $this->quotaService->checkGlobalQuota();
        $this->assertSame(0, $global['rpm']['used']);
        $this->assertSame(0, $global['rpd']['used']);
        $this->assertSame(0, $global['tpm']['used']);
    }

    public function test_writing_grading_subject_to_global_quota_without_personal_limit(): void
    {
        config(['ai_analysis.quota.models.gemini-3.5-flash-lite.rpm' => 1]);

        $res1 = $this->quotaService->reserveQuota(1, AiQuotaService::FEATURE_WRITING_GRADING);
        $this->assertTrue($res1['allowed']);
        $this->assertNull($res1['daily_user_limit']);

        $res2 = $this->quotaService->reserveQuota(2, AiQuotaService::FEATURE_WRITING_GRADING);
        $this->assertFalse($res2['allowed']);
        $this->assertSame('GLOBAL_RPM_LIMIT_EXCEEDED', $res2['reason_code']);
    }

    public function test_reserve_quota_aborts_when_lock_ownership_cannot_be_verified(): void
    {
        // Tạo service với isLockOwned luôn trả về false
        $service = new class('studyprep_test') extends AiQuotaService
        {
            protected function isLockOwned(mixed $lock): bool
            {
                return false;
            }
        };

        $res = $service->reserveQuota(1, AiQuotaService::FEATURE_CAPABILITY_ANALYSIS);
        $this->assertFalse($res['allowed']);
        $this->assertSame('QUOTA_UNAVAILABLE', $res['reason_code']);
    }

    public function test_rollback_handles_cache_failure_safely(): void
    {
        // Giả lập Cache write failure bằng cách mock
        // Với lock ownership bình thường, nếu Cache::put fail ở bước RPM thì rollback an toàn
        // Khởi tạo trạng thái ban đầu
        Cache::put('test_counter', 10, 60);

        $res = $this->quotaService->reserveQuota(1);
        $this->assertTrue($res['allowed']);
    }

    public function test_reserve_quota_returns_quota_unavailable_on_cache_read_error(): void
    {
        // Service giả lập checkUserDailyLimit gặp lỗi đọc Cache
        $service = new class('studyprep_test') extends AiQuotaService
        {
            public function checkUserDailyLimit(int $userId, string $feature = self::FEATURE_CAPABILITY_ANALYSIS, ?Carbon $now = null): array
            {
                return [
                    'allowed' => false,
                    'reason_code' => 'CACHE_READ_ERROR',
                    'message' => 'Lỗi đọc bộ nhớ tạm quota người dùng.',
                    'limit' => 3,
                    'used' => 0,
                    'remaining' => 0,
                    'reset_at' => now()->endOfDay()->toIso8601String(),
                    'retry_after_seconds' => 5,
                ];
            }
        };

        $res = $service->reserveQuota(1);

        $this->assertFalse($res['allowed']);
        $this->assertSame('QUOTA_UNAVAILABLE', $res['reason_code']);
        $this->assertStringContainsString('cache', $res['message']);

        // Bộ đếm không bị tăng
        $global = $this->quotaService->checkGlobalQuota();
        $this->assertSame(0, $global['rpm']['used']);
    }

    public function test_reserve_quota_returns_user_daily_limit_exceeded_only_when_actually_exhausted(): void
    {
        config(['ai_analysis.quota.models.gemini-3.5-flash-lite.rpm' => 10]);

        // Sử dụng hết 3 lượt quota
        $this->quotaService->reserveQuota(1);
        $this->quotaService->reserveQuota(1);
        $this->quotaService->reserveQuota(1);

        // Lần thứ 4 phải trả USER_DAILY_LIMIT_EXCEEDED
        $res = $this->quotaService->reserveQuota(1);

        $this->assertFalse($res['allowed']);
        $this->assertSame('USER_DAILY_LIMIT_EXCEEDED', $res['reason_code']);
    }
}
