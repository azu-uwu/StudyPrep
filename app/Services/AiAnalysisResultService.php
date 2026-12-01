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

    public const STATUS_ANALYSIS_NOT_FOUND = 'ANALYSIS_NOT_FOUND';

    public const STATUS_INVALID_SNAPSHOT = 'INVALID_ANALYSIS_SNAPSHOT';

    public const STATUS_SNAPSHOT_UNAVAILABLE = 'SNAPSHOT_UNAVAILABLE';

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

        // 2. Xác minh tính hợp lệ và quyền sở hữu của anchor_attempt_id (Section 11)
        $anchorAttemptId = $snapMeta['anchor_attempt_id'] ?? null;
        if (! is_int($anchorAttemptId) || $anchorAttemptId <= 0) {
            return [
                'success' => false,
                'reason_code' => self::STATUS_INVALID_ANCHOR,
                'message' => 'Lượt làm bài đại diện (anchor_attempt_id) trong snapshot không hợp lệ.',
            ];
        }

        $inputAnchor = $analysisInput['metadata']['anchor_attempt_id'] ?? null;
        if ($anchorAttemptId !== $inputAnchor) {
            return [
                'success' => false,
                'reason_code' => self::STATUS_INVALID_ANCHOR,
                'message' => 'anchor_attempt_id trong snapshot_metadata không nhất quán với analysis_input.',
            ];
        }

        $includedAttempts = $handoff['internal_metadata']['included_attempt_ids']
            ?? $handoff['internal_metadata']['mock_test_attempt_ids']
            ?? [];
        if (! empty($includedAttempts) && ! in_array($anchorAttemptId, $includedAttempts, true)) {
            return [
                'success' => false,
                'reason_code' => self::STATUS_INVALID_ANCHOR,
                'message' => 'anchor_attempt_id không nằm trong danh sách bài làm đã tổng hợp của dataset.',
            ];
        }

        try {
            $attemptRow = DB::table('attempts')
                ->where('attempt_id', $anchorAttemptId)
                ->first(['attempt_id', 'user_id', 'session_type']);
        } catch (\Throwable) {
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
                'message' => 'Lượt làm bài đại diện không tồn tại hoặc không thuộc người dùng yêu cầu.',
            ];
        }

        $validSessionTypes = ['PRACTICE', 'PRACTICE_PART', 'FULL_TEST'];
        if (! in_array($attemptRow->session_type, $validSessionTypes, true)) {
            return [
                'success' => false,
                'reason_code' => self::STATUS_INVALID_ANCHOR,
                'message' => "Lượt làm bài đại diện có session_type '{$attemptRow->session_type}' không thuộc phạm vi Listening/Reading.",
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

        // 6. Thực hiện lưu CSDL trong DB::transaction() an toàn (Section 12)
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

                $saved = $record->save();
                if (! $saved || ! is_numeric($record->analysis_id) || (int) $record->analysis_id <= 0) {
                    throw new \RuntimeException('Failed to persist ai_analysis record.');
                }

                return $record;
            });
        } catch (\Throwable) {
            Log::warning('AiAnalysisResultService: Transaction failure during AI snapshot save.');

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
            $masteryA = (float) ($a['part_mastery'] ?? 0.0);
            $masteryB = (float) ($b['part_mastery'] ?? 0.0);
            if ($masteryA !== $masteryB) {
                return $masteryA <=> $masteryB;
            }

            $partA = $a['part'];
            $partB = $b['part'];
            $confA = $confRank[$confidenceByPart[$partA] ?? 'LOW'] ?? 0;
            $confB = $confRank[$confidenceByPart[$partB] ?? 'LOW'] ?? 0;
            if ($confA !== $confB) {
                return $confB <=> $confA;
            }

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
     * Xác định Part yếu nhất theo quy tắc Section 3:
     * - Luôn xác định từ toàn bộ số liệu Part do Backend tính toán.
     * - Chỉ xét các Part đủ dữ liệu và có mastery < weakness_threshold.
     * - Ưu tiên: mastery thấp nhất -> confidence Backend cao hơn -> số Part nhỏ hơn.
     * - Nếu không có Part nào dưới ngưỡng, trả về null.
     *
     * @param  array<string, mixed>  $analysisInput
     * @param  list<array<string, mixed>>  $rankedWeakPoints
     */
    public function determineWeakestPart(array $analysisInput, array $rankedWeakPoints = []): ?int
    {
        $threshold = (float) config('ai_analysis.limits.weakness_threshold', 60.0);
        $candidates = [];
        foreach ($analysisInput['parts'] ?? [] as $p) {
            if ($p['mastery'] !== null
                && (float) $p['mastery'] < $threshold
                && ! in_array($p['confidence'] ?? '', ['NO_DATA', 'INSUFFICIENT'], true)) {
                $candidates[] = $p;
            }
        }

        if (empty($candidates)) {
            return null;
        }

        $confRank = ['HIGH' => 4, 'MEDIUM' => 3, 'LOW' => 2, 'INSUFFICIENT' => 1, 'NO_DATA' => 0];
        usort($candidates, function ($a, $b) use ($confRank) {
            $masteryA = (float) $a['mastery'];
            $masteryB = (float) $b['mastery'];
            if ($masteryA !== $masteryB) {
                return $masteryA <=> $masteryB;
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
     * Chuẩn hóa mảng skills từ analysis_input thành mảng tra cứu theo skill_code.
     * Hỗ trợ cả 2 định dạng:
     * - List tuần tự: [['skill_code' => 'LISTENING', ...], ['skill_code' => 'READING', ...]]
     * - Keyed map: ['LISTENING' => [...], 'READING' => [...]]
     *
     * @param  array<mixed>  $skills
     * @return array<string, array<string, mixed>>
     */
    public function extractSkillsMap(array $skills): array
    {
        $map = [];
        foreach ($skills as $key => $item) {
            if (is_array($item) && isset($item['skill_code'])) {
                $map[strtoupper((string) $item['skill_code'])] = $item;
            } elseif (is_string($key) && is_array($item)) {
                $map[strtoupper($key)] = $item;
            }
        }

        return $map;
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
        $skillsMap = $this->extractSkillsMap($analysisInput['skills'] ?? []);
        $listening = $skillsMap['LISTENING'] ?? null;
        $reading = $skillsMap['READING'] ?? null;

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
     * Xây dựng cấu trúc dữ liệu JSON để lưu vào các cột strengths, weaknesses, recommendations (Section 5 & 25).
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

        // Chuẩn hóa skill_mastery từ analysis_input
        $skillsMap = $this->extractSkillsMap($analysisInput['skills'] ?? []);
        $listeningData = $skillsMap['LISTENING'] ?? null;
        $readingData = $skillsMap['READING'] ?? null;

        // Nếu thiếu hoặc chưa tính, tự tính từ analysisInput['parts']
        $partsByNum = [];
        foreach ($analysisInput['parts'] ?? [] as $p) {
            if (isset($p['part'])) {
                $partsByNum[(int) $p['part']] = $p['mastery'] ?? null;
            }
        }
        $calculator = app(MasteryCalculator::class);

        if ($listeningData === null || (! isset($listeningData['evaluated_parts']) && ! isset($listeningData['mastery']))) {
            $calcL = $calculator->calculateSkillMastery([
                1 => $partsByNum[1] ?? null,
                2 => $partsByNum[2] ?? null,
                3 => $partsByNum[3] ?? null,
                4 => $partsByNum[4] ?? null,
            ], 4);
            $listeningData = [
                'skill_code' => 'LISTENING',
                'mastery' => $calcL['mastery'] !== null ? round($calcL['mastery'], 2) : null,
                'evaluated_parts' => $calcL['evaluated_parts'],
                'total_parts' => 4,
            ];
        }

        if ($readingData === null || (! isset($readingData['evaluated_parts']) && ! isset($readingData['mastery']))) {
            $calcR = $calculator->calculateSkillMastery([
                5 => $partsByNum[5] ?? null,
                6 => $partsByNum[6] ?? null,
                7 => $partsByNum[7] ?? null,
            ], 3);
            $readingData = [
                'skill_code' => 'READING',
                'mastery' => $calcR['mastery'] !== null ? round($calcR['mastery'], 2) : null,
                'evaluated_parts' => $calcR['evaluated_parts'],
                'total_parts' => 3,
            ];
        }

        $skillMasteryPayload = [
            [
                'skill_code' => 'LISTENING',
                'mastery' => $listeningData['mastery'] !== null ? (float) $listeningData['mastery'] : null,
                'evaluated_parts' => (int) ($listeningData['evaluated_parts'] ?? 0),
                'total_parts' => 4,
            ],
            [
                'skill_code' => 'READING',
                'mastery' => $readingData['mastery'] !== null ? (float) $readingData['mastery'] : null,
                'evaluated_parts' => (int) ($readingData['evaluated_parts'] ?? 0),
                'total_parts' => 3,
            ],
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
            'skill_mastery' => $skillMasteryPayload,
            'part_mastery' => array_values($analysisInput['parts'] ?? []),
            'weakest_skill' => $weakestSkill,
            'weakest_part' => $weakestPart,
            'part_insights' => array_values($validatedData['part_insights'] ?? []),
            'weak_points' => array_values($rankedWeakPoints),
            'sent_question_ids' => array_values($handoff['sent_question_ids'] ?? []),
        ];

        // 3. Cấu trúc trường recommendations (Section 5: Phải khớp chính xác với điểm yếu cuối cùng)
        $rawRecs = $validatedData['recommendations'] ?? [];
        $finalRecs = [];

        if (! empty($rankedWeakPoints)) {
            foreach ($rankedWeakPoints as $wp) {
                $p = $wp['part'];
                $matchedRec = null;

                // Tìm recommendation của đúng Part và đúng weakness_code
                foreach ($rawRecs as $candidateRec) {
                    if ($candidateRec['part'] === $p && $candidateRec['weakness_code'] === $wp['weakness_code']) {
                        $matchedRec = $candidateRec;

                        break;
                    }
                }

                if ($matchedRec !== null) {
                    $matchedRec['priority'] = $wp['rank'];
                    $finalRecs[] = $matchedRec;
                } else {
                    // Nếu không có recommendation khớp, tạo recommendation chuẩn khớp điểm yếu đã chọn
                    $suggestion = ($wp['analysis_level'] === 'GENERAL' || str_ends_with($wp['weakness_code'], '_GENERAL'))
                        ? "Luyện tập thêm các câu thuộc Part {$p} để củng cố kiến thức và cải thiện khả năng hoàn thành bài thi."
                        : "Luyện tập thêm các câu hỏi liên quan đến {$wp['title']} của Part {$p}.";

                    $finalRecs[] = [
                        'skill_code' => $wp['skill_code'],
                        'part' => $p,
                        'weakness_code' => $wp['weakness_code'],
                        'suggestion' => $suggestion,
                        'recommended_count' => 10,
                        'action' => 'PRACTICE_PART_SELECT',
                        'priority' => $wp['rank'],
                    ];
                }
            }
        } else {
            // Trường hợp người dùng không có điểm yếu nào: giữ các khuyến nghị củng cố
            $pSeq = 1;
            foreach ($rawRecs as $rec) {
                $rec['priority'] = $pSeq++;
                $finalRecs[] = $rec;
            }
        }

        usort($finalRecs, fn ($a, $b) => $a['priority'] <=> $b['priority']);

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
     * Truy xuất kết quả phân tích AI thành công gần nhất và chuẩn bị dữ liệu dùng chung cho Frontend (Sections 13 & 14).
     *
     * @return array{
     *     has_analysis: bool,
     *     status: string,
     *     message: string,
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
     *     part_insights: list<array<string, mixed>>,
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

            return [
                'has_analysis' => false,
                'status' => self::STATUS_SNAPSHOT_UNAVAILABLE,
                'message' => 'Không thể truy vấn snapshot phân tích gần nhất từ cơ sở dữ liệu.',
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
                'part_insights' => [],
                'strengths' => [],
                'weak_points' => [],
                'top_weak_points' => [],
                'recommendations' => [],
            ];
        }

        // Trường hợp người dùng chưa từng có snapshot phân tích
        if ($snapshot === null) {
            return [
                'has_analysis' => false,
                'status' => self::STATUS_ANALYSIS_NOT_FOUND,
                'message' => 'Chưa có kết quả phân tích năng lực.',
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
                'part_insights' => [],
                'strengths' => [],
                'weak_points' => [],
                'top_weak_points' => [],
                'recommendations' => [],
            ];
        }

        // Kiểm tra tính hợp lệ của snapshot đã lưu (Section 13)
        $weaknesses = $snapshot['weaknesses'] ?? null;
        $strengths = $snapshot['strengths'] ?? null;
        $recommendations = $snapshot['recommendations'] ?? null;

        $isMalformed = ! is_array($weaknesses)
            || ! is_array($strengths)
            || ! is_array($recommendations)
            || ($weaknesses['analysis_scope'] ?? null) !== AiAnalysis::SCOPE_CUMULATIVE_LR
            || ! isset($weaknesses['schema_version'])
            || ! isset($weaknesses['data_fingerprint'])
            || ! isset($weaknesses['internal_metadata']) || ! is_array($weaknesses['internal_metadata'])
            || ! isset($weaknesses['part_mastery']) || ! is_array($weaknesses['part_mastery']) || count($weaknesses['part_mastery']) !== 7
            || ! isset($weaknesses['weak_points']) || ! is_array($weaknesses['weak_points'])
            || ! isset($strengths['items']) || ! is_array($strengths['items'])
            || ! isset($recommendations['items']) || ! is_array($recommendations['items']);

        if ($isMalformed) {
            return [
                'has_analysis' => false,
                'status' => self::STATUS_INVALID_SNAPSHOT,
                'message' => 'Bản ghi snapshot phân tích bị lỗi cấu trúc dữ liệu hoặc không đầy đủ.',
                'analysis_id' => (int) $snapshot['analysis_id'],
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
                'part_insights' => [],
                'strengths' => [],
                'weak_points' => [],
                'top_weak_points' => [],
                'recommendations' => [],
            ];
        }

        $weakPoints = array_values($weaknesses['weak_points']);
        $topWeakPoints = array_slice($weakPoints, 0, 3);

        $partMastery = array_values($weaknesses['part_mastery']);
        $skillMastery = array_values($weaknesses['skill_mastery'] ?? []);

        // Đồng bộ và bảo đảm tính chính xác của skill_mastery dựa trên các Part thực tế trong snapshot
        $skillsMap = $this->extractSkillsMap($skillMastery);
        $partsByNum = [];
        foreach ($partMastery as $p) {
            if (isset($p['part'])) {
                $partsByNum[(int) $p['part']] = $p['mastery'] ?? null;
            }
        }

        $calculator = app(MasteryCalculator::class);
        $listeningItem = $skillsMap['LISTENING'] ?? null;
        $readingItem = $skillsMap['READING'] ?? null;

        $readingEvaluatedParts = count(array_filter([$partsByNum[5] ?? null, $partsByNum[6] ?? null, $partsByNum[7] ?? null], fn ($m) => $m !== null));
        if ($readingItem === null || (($readingItem['evaluated_parts'] ?? 0) === 0 && $readingEvaluatedParts > 0)) {
            $calcR = $calculator->calculateSkillMastery([
                5 => $partsByNum[5] ?? null,
                6 => $partsByNum[6] ?? null,
                7 => $partsByNum[7] ?? null,
            ], 3);
            $readingItem = [
                'skill_code' => 'READING',
                'mastery' => $calcR['mastery'],
                'evaluated_parts' => $calcR['evaluated_parts'],
                'total_parts' => 3,
            ];
        }

        $listeningEvaluatedParts = count(array_filter([$partsByNum[1] ?? null, $partsByNum[2] ?? null, $partsByNum[3] ?? null, $partsByNum[4] ?? null], fn ($m) => $m !== null));
        if ($listeningItem === null || (($listeningItem['evaluated_parts'] ?? 0) === 0 && $listeningEvaluatedParts > 0)) {
            $calcL = $calculator->calculateSkillMastery([
                1 => $partsByNum[1] ?? null,
                2 => $partsByNum[2] ?? null,
                3 => $partsByNum[3] ?? null,
                4 => $partsByNum[4] ?? null,
            ], 4);
            $listeningItem = [
                'skill_code' => 'LISTENING',
                'mastery' => $calcL['mastery'],
                'evaluated_parts' => $calcL['evaluated_parts'],
                'total_parts' => 4,
            ];
        }

        $resolvedSkillMastery = [
            $listeningItem ?? ['skill_code' => 'LISTENING', 'mastery' => null, 'evaluated_parts' => 0, 'total_parts' => 4],
            $readingItem ?? ['skill_code' => 'READING', 'mastery' => null, 'evaluated_parts' => 0, 'total_parts' => 3],
        ];

        return [
            'has_analysis' => true,
            'status' => self::STATUS_ANALYSIS_COMPLETED,
            'message' => 'Truy xuất kết quả phân tích năng lực thành công.',
            'analysis_id' => (int) $snapshot['analysis_id'],
            'analysis_scope' => AiAnalysis::SCOPE_CUMULATIVE_LR,
            'analyzed_at' => $snapshot['created_at']->toIso8601String(),
            'data_cutoff_at' => $snapshot['data_cutoff_at'],
            'model_name' => (string) $snapshot['model_name'],
            'summary' => $weaknesses['summary'] ?? null,
            'overview' => $weaknesses['overview'] ?? null,
            'skill_mastery' => $resolvedSkillMastery,
            'part_mastery' => $partMastery,
            'weakest_skill' => $weaknesses['weakest_skill'] ?? null,
            'weakest_part' => $weaknesses['weakest_part'] ?? null,
            'part_insights' => array_values($weaknesses['part_insights'] ?? []),
            'strengths' => array_values($strengths['items']),
            'weak_points' => $weakPoints,
            'top_weak_points' => $topWeakPoints,
            'recommendations' => array_values($recommendations['items']),
        ];
    }
}
