<?php

namespace App\Http\Controllers;

use App\Services\AiAnalysisResultService;
use App\Services\AiAnalysisService;
use App\Services\StatisticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StatisticsController extends Controller
{
    public function __construct(
        public StatisticsService $statisticsService,
        public AiAnalysisService $aiAnalysisService,
        public AiAnalysisResultService $aiAnalysisResultService,
    ) {}

    /**
     * Màn hình chính trang Phân tích kết quả học tập.
     */
    public function index(Request $request): View|JsonResponse
    {
        $userId = (int) auth()->id();
        $period = (string) $request->query('period', '90');

        if (! in_array($period, ['7', '30', '90', 'all'], true)) {
            $period = '90';
        }

        $analyticsStats = $this->statisticsService->getOverviewStats($userId);
        $partAccuracyList = $this->statisticsService->getPartAccuracyList($userId);
        $fullTestData = $this->statisticsService->getFullTestData($userId, $period);
        $masteryParts = $this->statisticsService->getMasteryParts();
        $topWeaknesses = $this->statisticsService->getTopWeaknesses();
        $vocabStats = $this->statisticsService->getVocabularyStats($userId);
        $recentActivities = $this->statisticsService->getRecentActivities($userId, 3);

        $analysisResult = $this->aiAnalysisResultService->getLatestAnalysisResult($userId);
        $aiEligibility = $this->aiAnalysisService->checkEligibility($userId);

        if ($request->wantsJson() || $request->query('format') === 'json') {
            return response()->json([
                'success' => true,
                'period' => $period,
                'fullTestData' => $fullTestData,
                'analyticsStats' => $analyticsStats,
                'partAccuracyList' => $partAccuracyList,
                'vocabStats' => $vocabStats,
                'recentActivities' => $recentActivities,
                'analysisResult' => $analysisResult,
                'aiEligibility' => $aiEligibility,
            ]);
        }

        return view('pages.phan-tich', [
            'period' => $period,
            'analyticsStats' => $analyticsStats,
            'partAccuracyList' => $partAccuracyList,
            'fullTestData' => $fullTestData,
            'masteryParts' => $masteryParts,
            'topWeaknesses' => $topWeaknesses,
            'vocabStats' => $vocabStats,
            'recentActivities' => $recentActivities,
            'analysisResult' => $analysisResult,
            'aiEligibility' => $aiEligibility,
        ]);
    }

    /**
     * API tải dữ liệu biểu đồ Luyện đề theo bộ lọc thời gian.
     */
    public function chartData(Request $request): JsonResponse
    {
        $userId = (int) auth()->id();
        $period = (string) $request->query('period', '90');

        if (! in_array($period, ['7', '30', '90', 'all'], true)) {
            $period = '90';
        }

        $fullTestData = $this->statisticsService->getFullTestData($userId, $period);

        return response()->json([
            'success' => true,
            'period' => $period,
            'data' => $fullTestData,
        ]);
    }

    /**
     * Yêu cầu phân tích AI hoặc cập nhật phân tích AI.
     */
    public function analyze(Request $request): JsonResponse
    {
        $userId = (int) auth()->id();

        $result = $this->aiAnalysisService->analyzeAndSave($userId);

        if (! ($result['success'] ?? false)) {
            $statusCode = match ($result['reason_code'] ?? '') {
                AiAnalysisService::STATUS_COOLDOWN_ACTIVE,
                AiAnalysisService::STATUS_USER_DAILY_LIMIT_EXCEEDED,
                AiAnalysisService::STATUS_GLOBAL_RPM_LIMIT_EXCEEDED,
                AiAnalysisService::STATUS_GLOBAL_RPD_LIMIT_EXCEEDED,
                AiAnalysisService::STATUS_GLOBAL_TPM_LIMIT_EXCEEDED => 429,
                AiAnalysisService::STATUS_ANALYSIS_IN_PROGRESS => 409,
                default => 422,
            };

            return response()->json($result, $statusCode);
        }

        return response()->json($result, 200);
    }

    /**
     * Kiểm tra điều kiện phân tích AI (chỉ đọc, không gọi Gemini).
     */
    public function checkEligibility(Request $request): JsonResponse
    {
        $userId = (int) auth()->id();

        $eligibility = $this->aiAnalysisService->checkEligibility($userId);

        return response()->json([
            'success' => true,
            'eligibility' => $eligibility,
        ]);
    }

    /**
     * Đọc kết quả phân tích AI mới nhất (chỉ đọc, không gọi Gemini).
     */
    public function latestResult(Request $request): JsonResponse
    {
        $userId = (int) auth()->id();

        $result = $this->aiAnalysisResultService->getLatestAnalysisResult($userId);

        return response()->json([
            'success' => true,
            'result' => $result,
        ]);
    }
}
