<?php

namespace App\Services;

use App\Models\AiAnalysis;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AiAnalysisResultService
{
    public const STATUS_ANALYSIS_COMPLETED = 'ANALYSIS_COMPLETED';

    public const STATUS_VALIDATION_FAILED = 'ANALYSIS_VALIDATION_FAILED';

    public const STATUS_SAVE_FAILED = 'ANALYSIS_SAVE_FAILED';

    public const STATUS_INVALID_ANCHOR = 'INVALID_ANCHOR_ATTEMPT';

    public const STATUS_IN_PROGRESS = 'ANALYSIS_IN_PROGRESS';

    public function __construct(
        protected AiAnalysisResultValidator $validator,
        protected AiAnalysisDataService $dataService
    ) {}

    /**
     * Xác thực kết quả phân tích AI và lưu snapshot phân tích vào CSDL trong cùng phiên làm việc an toàn.
     *
     * @param  array<string, mixed>  $handoff
     * @param  (callable(): bool)|null  $lockVerifier
     * @return array{
     *     success: bool,
     *     reason_code: string,
     *     message: string,
     *     analysis_id?: int,
     *     snapshot?: array<string, mixed>,
     *     audit_log?: array<string, mixed>
     * }
     */
    public function saveAnalysisSnapshot(int $userId, array $handoff, ?callable $lockVerifier = null): array
    {
        // 1. Kiểm tra nghiệp vụ chuyên sâu kết quả AI
        $validation = $this->validator->validate($handoff);
        if (! $validation['valid']) {
            return [
                'success' => false,
                'reason_code' => $validation['reason_code'] ?? self::STATUS_VALIDATION_FAILED,
                'message' => $validation['message'] ?? 'Không thể xác thực kết quả phân tích AI.',
            ];
        }

        $validatedData = $validation['validated_data'] ?? [];
        $analysisInput = $handoff['analysis_input'];
        $snapMeta = $handoff['snapshot_metadata'];

        // 2. Xác minh tính hợp lệ và quyền sở hữu của anchor_attempt_id
        $anchorAttemptId = $snapMeta['anchor_attempt_id'] ?? null;
        if (! is_int($anchorAttemptId) || $anchorAttemptId <= 0) {
            return [
                'success' => false,
                'reason_code' => self::STATUS_INVALID_ANCHOR,
                'message' => 'Lượt làm bài đại diện (anchor_attempt_id) trong snapshot không hợp lệ.',
            ];
        }

        try {
            $attemptRow = DB::table('attempts')
                ->where('attempt_id', $anchorAttemptId)
                ->first(['attempt_id', 'user_id', 'session_type']);
        } catch (\Throwable $e) {
            Log::warning('AiAnalysisResultService: Database exception querying anchor attempt.');

            return [
                'success' => false,
                'reason_code' => self::STATUS_SAVE_FAILED,
                'message' => 'Không thể xác thực lượt thi đại diện do lỗi cơ sở dữ liệu.',
            ];
        }

        if ($attemptRow === null || (int) $attemptRow->user_id !== $userId) {
            return [
                'success' => false,
                'reason_code' => self::STATUS_INVALID_ANCHOR,
                'message' => 'Lượt làm bài đại diện (anchor_attempt_id) không tồn tại hoặc không thuộc người dùng yêu cầu.',
            ];
        }

        // 3. Xếp hạng điểm yếu bằng Backend
        $rankedWeakPoints = $this->rankWeakPoints(
            $validatedData['weak_points'] ?? [],
            $analysisInput
        );

        // 4. Xây dựng cấu trúc snapshot hoàn chỉnh
        $snapshotPayloads = $this->buildSnapshotPayloads(
            $handoff,
            $validatedData,
            $rankedWeakPoints
        );

        // 5. Kiểm tra quyền sở hữu lock trước khi bắt đầu transaction CSDL
        if ($lockVerifier !== null && ! $lockVerifier()) {
            return [
                'success' => false,
                'reason_code' => self::STATUS_IN_PROGRESS,
                'message' => 'Đã mất quyền sở hữu khóa cache phân tích trước khi lưu cơ sở dữ liệu.',
            ];
        }

        // 6. Thực hiện lưu CSDL trong DB::transaction() an toàn
        try {
            $savedRecord = DB::transaction(function () use ($anchorAttemptId, $snapshotPayloads, $snapMeta, $lockVerifier) {
                if ($lockVerifier !== null && ! $lockVerifier()) {
                    throw new \RuntimeException('Lost cache lock ownership during database transaction.');
                }

                $record = new AiAnalysis;
                $record->attempt_id = $anchorAttemptId;
                $record->skill_id = null; // null đối với phân tích tích lũy CUMULATIVE_LR
                $record->strengths = $snapshotPayloads['strengths'];
                $record->weaknesses = $snapshotPayloads['weaknesses'];
                $record->recommendations = $snapshotPayloads['recommendations'];
                $record->model_name = (string) $snapMeta['model_name'];
                $record->created_at = now();
                $record->save();

                return $record;
            });
        } catch (\Throwable $e) {
            Log::warning('AiAnalysisResultService: Database error while saving AI snapshot: '.$e->getMessage());

            return [
                'success' => false,
                'reason_code' => self::STATUS_SAVE_FAILED,
                'message' => 'Lỗi khi lưu bản ghi snapshot phân tích vào cơ sở dữ liệu.',
            ];
        }

        return [
            'success' => true,
            'reason_code' => self::STATUS_ANALYSIS_COMPLETED,
            'message' => 'Phân tích năng lực bằng AI thành công và đã được lưu trữ.',
            'analysis_id' => (int) $savedRecord->analysis_id,
            'snapshot' => [
                'analysis_id' => (int) $savedRecord->analysis_id,
                'attempt_id' => (int) $savedRecord->attempt_id,
                'created_at' => $savedRecord->created_at,
                'model_name' => $savedRecord->model_name,
                'strengths' => $savedRecord->strengths,
                'weaknesses' => $savedRecord->weaknesses,
                'recommendations' => $savedRecord->recommendations,
            ],
            'audit_log' => $validation['audit_log'] ?? [],
        ];
    }

    /**
     * Xếp hạng điểm yếu dựa hoàn toàn trên số liệu Backend:
     * - Tối đa 1 điểm yếu ưu tiên mỗi Part.
     * - Ưu tiên Part có mastery thấp hơn.
     * - Nếu mastery bằng nhau, ưu tiên Part có độ tin cậy dữ liệu cao hơn (HIGH > MEDIUM > LOW).
     * - Nếu tiếp tục bằng nhau, sắp xếp theo số thứ tự Part tăng dần (1..7).
     * - Gán rank tăng dần 1, 2, 3...
     *
     * @param  list<array<string, mixed>>  $validatedWeakPoints
     * @param  array<string, mixed>  $analysisInput
     * @return list<array<string, mixed>>
     */
    public function rankWeakPoints(array $validatedWeakPoints, array $analysisInput): array
    {
        if (empty($validatedWeakPoints)) {
            return [];
        }

        // 1. Nhóm theo Part để chọn duy nhất 1 điểm yếu đại diện tốt nhất cho mỗi Part
        $groupedByPart = [];
        foreach ($validatedWeakPoints as $wp) {
            $part = $wp['part'];
            $groupedByPart[$part][] = $wp;
        }

        $representatives = [];
        foreach ($groupedByPart as $part => $points) {
            if (count($points) === 1) {
                $representatives[] = $points[0];

                continue;
            }

            // Nếu một Part có nhiều nhận định, ưu tiên DETAILED có nhiều bằng chứng sai hơn
            usort($points, function ($a, $b) {
                $isDetailedA = ($a['analysis_level'] ?? '') === 'DETAILED' ? 1 : 0;
                $isDetailedB = ($b['analysis_level'] ?? '') === 'DETAILED' ? 1 : 0;
                if ($isDetailedA !== $isDetailedB) {
                    return $isDetailedB <=> $isDetailedA;
                }

                $evidenceCountA = count($a['evidence_question_ids'] ?? []);
                $evidenceCountB = count($b['evidence_question_ids'] ?? []);
                if ($evidenceCountA !== $evidenceCountB) {
                    return $evidenceCountB <=> $evidenceCountA;
                }

                return strcmp((string) ($a['weakness_code'] ?? ''), (string) ($b['weakness_code'] ?? ''));
            });

            $representatives[] = $points[0];
        }

        // 2. Tra cứu độ tin cậy Backend của từng Part
        $confidenceByPart = [];
        foreach ($analysisInput['parts'] ?? [] as $p) {
            $confidenceByPart[$p['part']] = $p['confidence'] ?? 'LOW';
        }

        $confRank = [
            'HIGH' => 4,
            'MEDIUM' => 3,
            'LOW' => 2,
            'INSUFFICIENT' => 1,
            'NO_DATA' => 0,
        ];

        // 3. Sắp xếp các điểm yếu theo quy tắc nghiệp vụ Section 19
        usort($representatives, function ($a, $b) use ($confidenceByPart, $confRank) {
            // Quy tắc 1: Mastery thấp hơn ưu tiên cao hơn
            $masteryA = (float) ($a['part_mastery'] ?? 0.0);
            $masteryB = (float) ($b['part_mastery'] ?? 0.0);
            if ($masteryA !== $masteryB) {
                return $masteryA <=> $masteryB;
            }

            // Quy tắc 2: Độ tin cậy dữ liệu cao hơn ưu tiên cao hơn
            $partA = $a['part'];
            $partB = $b['part'];
            $confA = $confRank[$confidenceByPart[$partA] ?? 'LOW'] ?? 0;
            $confB = $confRank[$confidenceByPart[$partB] ?? 'LOW'] ?? 0;
            if ($confA !== $confB) {
                return $confB <=> $confA;
            }

            // Quy tắc 3: Sắp xếp theo số Part tăng dần để đảm bảo kết quả ổn định
            return $partA <=> $partB;
        });

        // 4. Gán rank tuần tự bằng Backend
        $ranked = [];
        $currentRank = 1;
        foreach ($representatives as $item) {
            $item['rank'] = $currentRank++;
            $ranked[] = $item;
        }

        return $ranked;
    }

    /**
     * Xác định Part yếu nhất theo quy tắc Section 21:
     * - Chỉ xét các Part đủ dữ liệu và có mastery < 60.
     * - Nếu không có Part nào dưới ngưỡng, trả về null.
     *
     * @param  array<string, mixed>  $analysisInput
     * @param  list<array<string, mixed>>  $rankedWeakPoints
     */
    public function determineWeakestPart(array $analysisInput, array $rankedWeakPoints): ?int
    {
        if (! empty($rankedWeakPoints)) {
            return (int) $rankedWeakPoints[0]['part'];
        }

        $threshold = (float) config('ai_analysis.limits.weakness_threshold', 60.0);
        $candidates = [];
        foreach ($analysisInput['parts'] ?? [] as $p) {
            if ($p['mastery'] !== null && $p['mastery'] < $threshold) {
                $candidates[] = $p;
            }
        }

        if (empty($candidates)) {
            return null;
        }

        $confRank = ['HIGH' => 4, 'MEDIUM' => 3, 'LOW' => 2, 'INSUFFICIENT' => 1, 'NO_DATA' => 0];
        usort($candidates, function ($a, $b) use ($confRank) {
            if ($a['mastery'] !== $b['mastery']) {
                return $a['mastery'] <=> $b['mastery'];
            }
            $cRankA = $confRank[$a['confidence'] ?? 'LOW'] ?? 0;
            $cRankB = $confRank[$b['confidence'] ?? 'LOW'] ?? 0;
            if ($cRankA !== $cRankB) {
                return $cRankB <=> $cRankA;
            }

            return $a['part'] <=> $b['part'];
        });

        return (int) $candidates[0]['part'];
    }

    /**
     * Xác định Kỹ năng yếu nhất theo quy tắc Section 22:
     * - Phải có đủ dữ liệu đánh giá cả 4 Part Listening và cả 3 Part Reading.
     * - Nếu chưa đủ độ phủ, trả về null.
     * - Nếu cả hai kỹ năng đều >= 60.0 hoặc bằng nhau, trả về null.
     *
     * @param  array<string, mixed>  $analysisInput
     */
    public function determineWeakestSkill(array $analysisInput): ?string
    {
        $skills = $analysisInput['skills'] ?? [];
        $listening = $skills['LISTENING'] ?? null;
        $reading = $skills['READING'] ?? null;

        if ($listening === null || $reading === null) {
            return null;
        }

        // Bắt buộc đủ độ bao phủ 4/4 Part Listening và 3/3 Part Reading
        if (($listening['evaluated_parts'] ?? 0) < 4 || ($reading['evaluated_parts'] ?? 0) < 3) {
            return null;
        }

        $listeningMastery = $listening['mastery'] ?? null;
        $readingMastery = $reading['mastery'] ?? null;

        if ($listeningMastery === null || $readingMastery === null) {
            return null;
        }

        $threshold = (float) config('ai_analysis.limits.weakness_threshold', 60.0);

        // Cả hai kỹ năng đạt từ 60 trở lên: không gắn nhãn kỹ năng yếu
        if ($listeningMastery >= $threshold && $readingMastery >= $threshold) {
            return null;
        }

        // Điểm bằng nhau: không suy diễn ngẫu nhiên
        if ($listeningMastery === $readingMastery) {
            return null;
        }

        if ($listeningMastery < $readingMastery && $listeningMastery < $threshold) {
            return 'LISTENING';
        }

        if ($readingMastery < $listeningMastery && $readingMastery < $threshold) {
            return 'READING';
        }

        return null;
    }

    /**
     * Xây dựng cấu trúc dữ liệu JSON để lưu vào các cột strengths, weaknesses, recommendations.
     *
     * @param  array<string, mixed>  $handoff
     * @param  array<string, mixed>  $validatedData
     * @param  list<array<string, mixed>>  $rankedWeakPoints
     * @return array{
     *     strengths: array<string, mixed>,
     *     weaknesses: array<string, mixed>,
     *     recommendations: array<string, mixed>
     * }
     */
    public function buildSnapshotPayloads(
        array $handoff,
        array $validatedData,
        array $rankedWeakPoints
    ): array {
        $analysisInput = $handoff['analysis_input'];
        $snapMeta = $handoff['snapshot_metadata'];
        $schemaVersion = (string) config('ai_analysis.schema_version', '1.0');
        $formulaVersion = (string) config('ai_analysis.formula_version', '1.0');

        $weakestPart = $this->determineWeakestPart($analysisInput, $rankedWeakPoints);
        $weakestSkill = $this->determineWeakestSkill($analysisInput);

        // 1. Cấu trúc trường strengths
        $strengthsPayload = [
            'schema_version' => $schemaVersion,
            'items' => array_values($validatedData['strengths'] ?? []),
        ];

        // 2. Cấu trúc trường weaknesses (Snapshot phân tích chính)
        $weaknessesPayload = [
            'schema_version' => $schemaVersion,
            'formula_version' => $formulaVersion,
            'analysis_scope' => AiAnalysis::SCOPE_CUMULATIVE_LR,
            'anchor_attempt_id' => (int) $snapMeta['anchor_attempt_id'],
            'data_cutoff_at' => $snapMeta['data_cutoff_at'],
            'data_fingerprint' => $snapMeta['data_fingerprint'],
            'internal_metadata' => [
                'mock_test_attempt_ids' => array_values($handoff['internal_metadata']['mock_test_attempt_ids'] ?? []),
                'response_pair_keys' => array_values($handoff['internal_metadata']['response_pair_keys'] ?? []),
                'data_fingerprint' => $snapMeta['data_fingerprint'],
            ],
            'overview' => $analysisInput['overview'] ?? [],
            'summary' => $validatedData['summary'] ?? '',
            'skill_mastery' => [
                [
                    'skill_code' => 'LISTENING',
                    'mastery' => $analysisInput['skills']['LISTENING']['mastery'] ?? null,
                    'evaluated_parts' => $analysisInput['skills']['LISTENING']['evaluated_parts'] ?? 0,
                    'total_parts' => 4,
                ],
                [
                    'skill_code' => 'READING',
                    'mastery' => $analysisInput['skills']['READING']['mastery'] ?? null,
                    'evaluated_parts' => $analysisInput['skills']['READING']['evaluated_parts'] ?? 0,
                    'total_parts' => 3,
                ],
            ],
            'part_mastery' => array_values($analysisInput['parts'] ?? []),
            'weakest_skill' => $weakestSkill,
            'weakest_part' => $weakestPart,
            'part_insights' => array_values($validatedData['part_insights'] ?? []),
            'weak_points' => array_values($rankedWeakPoints),
            'sent_question_ids' => array_values($handoff['sent_question_ids'] ?? []),
        ];

        // 3. Cấu trúc trường recommendations
        $rankByPart = [];
        foreach ($rankedWeakPoints as $wp) {
            $rankByPart[$wp['part']] = $wp['rank'];
        }

        $rawRecs = $validatedData['recommendations'] ?? [];
        $recommendationItems = [];
        $recSeq = 1;

        foreach ($rawRecs as $rec) {
            $part = $rec['part'];
            $priority = $rankByPart[$part] ?? ($recSeq + count($rankByPart));
            $rec['priority'] = $priority;
            $recommendationItems[] = $rec;
            $recSeq++;
        }

        usort($recommendationItems, fn ($a, $b) => $a['priority'] <=> $b['priority']);

        // Gán lại priority tuần tự 1, 2, 3...
        $finalRecs = [];
        $p = 1;
        foreach ($recommendationItems as $item) {
            $item['priority'] = $p++;
            $finalRecs[] = $item;
        }

        $recommendationsPayload = [
            'schema_version' => $schemaVersion,
            'items' => array_values($finalRecs),
        ];

        return [
            'strengths' => $strengthsPayload,
            'weaknesses' => $weaknessesPayload,
            'recommendations' => $recommendationsPayload,
        ];
    }

    /**
     * Truy xuất kết quả phân tích AI thành công gần nhất và chuẩn bị dữ liệu dùng chung cho Frontend (BE-023.3).
     *
     * @return array{
     *     has_analysis: bool,
     *     analysis_id: ?int,
     *     analysis_scope: ?string,
     *     analyzed_at: ?string,
     *     data_cutoff_at: ?string,
     *     model_name: ?string,
     *     summary: ?string,
     *     overview: ?array<string, mixed>,
     *     skill_mastery: list<array<string, mixed>>,
     *     part_mastery: list<array<string, mixed>>,
     *     weakest_skill: ?string,
     *     weakest_part: ?int,
     *     strengths: list<array<string, mixed>>,
     *     weak_points: list<array<string, mixed>>,
     *     top_weak_points: list<array<string, mixed>>,
     *     recommendations: list<array<string, mixed>>
     * }
     */
    public function getLatestAnalysisResult(int $userId): array
    {
        try {
            $snapshot = app(AiAnalysisService::class)->getLatestCumulativeSnapshot($userId);
        } catch (\Throwable) {
            Log::warning('AiAnalysisResultService: Failed to retrieve cumulative snapshot.');

            throw new \RuntimeException('Không thể truy vấn snapshot phân tích gần nhất từ cơ sở dữ liệu.');
        }

        // Trường hợp người dùng chưa từng có snapshot phân tích
        if ($snapshot === null) {
            return [
                'has_analysis' => false,
                'analysis_id' => null,
                'analysis_scope' => null,
                'analyzed_at' => null,
                'data_cutoff_at' => null,
                'model_name' => null,
                'summary' => null,
                'overview' => null,
                'skill_mastery' => [],
                'part_mastery' => [],
                'weakest_skill' => null,
                'weakest_part' => null,
                'strengths' => [],
                'weak_points' => [],
                'top_weak_points' => [],
                'recommendations' => [],
            ];
        }

        $weaknesses = $snapshot['weaknesses'] ?? [];
        $strengths = $snapshot['strengths'] ?? [];
        $recommendations = $snapshot['recommendations'] ?? [];

        $weakPoints = is_array($weaknesses['weak_points'] ?? null)
            ? array_values($weaknesses['weak_points'])
            : [];

        $topWeakPoints = array_slice($weakPoints, 0, 3);

        return [
            'has_analysis' => true,
            'analysis_id' => (int) $snapshot['analysis_id'],
            'analysis_scope' => (string) ($weaknesses['analysis_scope'] ?? AiAnalysis::SCOPE_CUMULATIVE_LR),
            'analyzed_at' => $snapshot['created_at']->toIso8601String(),
            'data_cutoff_at' => $snapshot['data_cutoff_at'],
            'model_name' => (string) $snapshot['model_name'],
            'summary' => $weaknesses['summary'] ?? null,
            'overview' => $weaknesses['overview'] ?? null,
            'skill_mastery' => is_array($weaknesses['skill_mastery'] ?? null) ? array_values($weaknesses['skill_mastery']) : [],
            'part_mastery' => is_array($weaknesses['part_mastery'] ?? null) ? array_values($weaknesses['part_mastery']) : [],
            'weakest_skill' => $weaknesses['weakest_skill'] ?? null,
            'weakest_part' => $weaknesses['weakest_part'] ?? null,
            'strengths' => is_array($strengths['items'] ?? null) ? array_values($strengths['items']) : [],
            'weak_points' => $weakPoints,
            'top_weak_points' => $topWeakPoints,
            'recommendations' => is_array($recommendations['items'] ?? null) ? array_values($recommendations['items']) : [],
        ];
    }
}
