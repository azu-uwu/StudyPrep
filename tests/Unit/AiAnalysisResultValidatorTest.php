<?php

namespace Tests\Unit;

use App\Services\AiAnalysisResultValidator;
use Tests\TestCase;

class AiAnalysisResultValidatorTest extends TestCase
{
    private AiAnalysisResultValidator $validator;

    private string $testFingerprint = 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855';

    protected function setUp(): void
    {
        parent::setUp();
        $this->validator = new AiAnalysisResultValidator;
    }

    /**
     * Tạo dữ liệu handoff mẫu hợp lệ cho các test case.
     *
     * @return array<string, mixed>
     */
    private function createValidHandoff(float $part5Mastery = 42.0): array
    {
        $fp = $this->testFingerprint;

        $parts = [];
        for ($p = 1; $p <= 7; $p++) {
            $skill = $p <= 4 ? 'LISTENING' : 'READING';
            $mastery = $p === 5 ? $part5Mastery : 75.0;
            $conf = 'HIGH';

            $parts[] = [
                'part' => $p,
                'skill_code' => $skill,
                'total_responses' => 50,
                'unique_questions' => 50,
                'correct' => (int) round(50 * $mastery / 100),
                'wrong' => (int) round(50 * (100 - $mastery) / 100),
                'unanswered' => 0,
                'accuracy' => $mastery,
                'mastery' => $mastery,
                'mastery_level' => $mastery < 60 ? 'NEEDS_IMPROVEMENT' : 'GOOD',
                'confidence' => $conf,
            ];
        }

        $sampleQuestions = [
            [
                'question_id' => 501,
                'part' => 5,
                'skill_code' => 'READING',
                'is_correct' => false,
                'unanswered' => false,
                'selected_answer' => 'A',
                'correct_answer' => 'B',
            ],
            [
                'question_id' => 502,
                'part' => 5,
                'skill_code' => 'READING',
                'is_correct' => false,
                'unanswered' => false,
                'selected_answer' => 'C',
                'correct_answer' => 'D',
            ],
            [
                'question_id' => 101,
                'part' => 1,
                'skill_code' => 'LISTENING',
                'is_correct' => true,
                'unanswered' => false,
                'selected_answer' => 'A',
                'correct_answer' => 'A',
            ],
        ];

        return [
            'success' => true,
            'reason_code' => 'AI_RESULT_READY',
            'ai_result' => [
                'schema_version' => '1.0',
                'summary' => 'Người học cần cải thiện kỹ năng ngữ pháp Part 5.',
                'strengths' => [
                    [
                        'skill_code' => 'LISTENING',
                        'part' => 1,
                        'title' => 'Mô tả tranh Part 1',
                        'description' => 'Làm tốt các câu hỏi mô tả vị trí và hành động.',
                        'evidence_question_ids' => [101],
                    ],
                ],
                'part_insights' => [
                    [
                        'part' => 5,
                        'analysis_level' => 'DETAILED',
                        'comment' => 'Sai nhiều câu liên quan đến giới từ.',
                    ],
                ],
                'weak_points' => [
                    [
                        'skill_code' => 'READING',
                        'part' => 5,
                        'weakness_code' => 'P5_PREPOSITION',
                        'title' => 'Giới từ',
                        'reason' => 'Sai ở các câu giới từ chỉ vị trí.',
                        'analysis_level' => 'DETAILED',
                        'evidence_question_ids' => [501, 502],
                        'confidence' => 'MEDIUM',
                    ],
                ],
                'recommendations' => [
                    [
                        'skill_code' => 'READING',
                        'part' => 5,
                        'weakness_code' => 'P5_PREPOSITION',
                        'suggestion' => 'Ôn tập giới từ đi kèm danh từ và động từ.',
                        'recommended_count' => 15,
                    ],
                ],
            ],
            'analysis_input' => [
                'metadata' => [
                    'schema_version' => '1.0',
                    'formula_version' => '1.0',
                    'analysis_scope' => 'CUMULATIVE_LR',
                    'data_cutoff_at' => '2026-11-30T10:00:00+07:00',
                    'data_fingerprint' => $fp,
                    'anchor_attempt_id' => 100,
                ],
                'overview' => [
                    'total_attempts' => 10,
                    'total_responses' => 350,
                    'unique_questions' => 300,
                ],
                'parts' => $parts,
                'sample_questions' => $sampleQuestions,
            ],
            'internal_metadata' => [
                'mock_test_attempt_ids' => [90, 100],
                'response_pair_keys' => ['100_501', '100_502'],
                'data_fingerprint' => $fp,
            ],
            'snapshot_metadata' => [
                'anchor_attempt_id' => 100,
                'data_cutoff_at' => '2026-11-30T10:00:00+07:00',
                'data_fingerprint' => $fp,
                'model_name' => 'gemini-3.5-flash-lite',
            ],
            'sent_question_ids' => [501, 502, 101],
            'quota' => [
                'allowed' => true,
                'reason_code' => null,
            ],
        ];
    }

    public function test_valid_handoff_passes_contract_validation(): void
    {
        $handoff = $this->createValidHandoff();
        $result = $this->validator->validateHandoff($handoff);

        $this->assertTrue($result['valid']);
        $this->assertSame(AiAnalysisResultValidator::STATUS_PASSED, $result['reason_code']);
    }

    public function test_missing_ai_result_fails_contract(): void
    {
        $handoff = $this->createValidHandoff();
        unset($handoff['ai_result']);

        $result = $this->validator->validateHandoff($handoff);
        $this->assertFalse($result['valid']);
        $this->assertSame(AiAnalysisResultValidator::STATUS_INVALID_HANDOFF, $result['reason_code']);
    }

    public function test_missing_required_field_in_ai_result_fails(): void
    {
        $handoff = $this->createValidHandoff();
        unset($handoff['ai_result']['weak_points']);

        $result = $this->validator->validateHandoff($handoff);
        $this->assertFalse($result['valid']);
        $this->assertSame(AiAnalysisResultValidator::STATUS_INVALID_HANDOFF, $result['reason_code']);
    }

    public function test_invalid_schema_version_fails(): void
    {
        $handoff = $this->createValidHandoff();
        $handoff['ai_result']['schema_version'] = '9.9';

        $result = $this->validator->validateHandoff($handoff);
        $this->assertFalse($result['valid']);
        $this->assertSame(AiAnalysisResultValidator::STATUS_INVALID_HANDOFF, $result['reason_code']);
    }

    public function test_missing_or_duplicate_parts_in_input_fails(): void
    {
        $handoff = $this->createValidHandoff();
        // Giả lập trùng lặp Part 1
        $handoff['analysis_input']['parts'][1]['part'] = 1;

        $result = $this->validator->validateHandoff($handoff);
        $this->assertFalse($result['valid']);
        $this->assertSame(AiAnalysisResultValidator::STATUS_INVALID_HANDOFF, $result['reason_code']);
    }

    public function test_dataset_missing_part_fails_contract(): void
    {
        $handoff = $this->createValidHandoff();
        // Xóa Part 7
        array_pop($handoff['analysis_input']['parts']);

        $result = $this->validator->validateHandoff($handoff);
        $this->assertFalse($result['valid']);
        $this->assertSame(AiAnalysisResultValidator::STATUS_INVALID_HANDOFF, $result['reason_code']);
        $this->assertStringContainsString('đúng 7 Part', $result['message']);
    }

    public function test_fingerprint_mismatch_fails(): void
    {
        $handoff = $this->createValidHandoff();
        $handoff['snapshot_metadata']['data_fingerprint'] = str_repeat('a', 64);

        $result = $this->validator->validateHandoff($handoff);
        $this->assertFalse($result['valid']);
        $this->assertSame(AiAnalysisResultValidator::STATUS_INVALID_HANDOFF, $result['reason_code']);
    }

    public function test_malformed_sent_question_ids_fails(): void
    {
        $handoff = $this->createValidHandoff();
        $handoff['sent_question_ids'] = [501, -1, 502];

        $result = $this->validator->validateHandoff($handoff);
        $this->assertFalse($result['valid']);
        $this->assertSame(AiAnalysisResultValidator::STATUS_INVALID_HANDOFF, $result['reason_code']);
    }

    public function test_sent_question_ids_with_id_outside_sample_questions_fails(): void
    {
        $handoff = $this->createValidHandoff();
        $handoff['sent_question_ids'] = [501, 502, 9999]; // 9999 không có trong sample_questions

        $result = $this->validator->validateHandoff($handoff);
        $this->assertFalse($result['valid']);
        $this->assertSame(AiAnalysisResultValidator::STATUS_INVALID_HANDOFF, $result['reason_code']);
        $this->assertStringContainsString('không tồn tại trong sample_questions', $result['message']);
    }

    public function test_sent_question_ids_with_duplicates_fails(): void
    {
        $handoff = $this->createValidHandoff();
        $handoff['sent_question_ids'] = [501, 501, 101];

        $result = $this->validator->validateHandoff($handoff);
        $this->assertFalse($result['valid']);
        $this->assertSame(AiAnalysisResultValidator::STATUS_INVALID_HANDOFF, $result['reason_code']);
        $this->assertStringContainsString('trùng lặp', $result['message']);
    }

    public function test_anchor_inconsistency_fails_contract(): void
    {
        $handoff = $this->createValidHandoff();
        $handoff['snapshot_metadata']['anchor_attempt_id'] = 999; // khác với 100 trong input

        $result = $this->validator->validateHandoff($handoff);
        $this->assertFalse($result['valid']);
        $this->assertSame(AiAnalysisResultValidator::STATUS_INVALID_HANDOFF, $result['reason_code']);
    }

    public function test_missing_quota_reservation_fails(): void
    {
        $handoff = $this->createValidHandoff();
        $handoff['quota']['allowed'] = false;

        $result = $this->validator->validateHandoff($handoff);
        $this->assertFalse($result['valid']);
        $this->assertSame(AiAnalysisResultValidator::STATUS_INVALID_HANDOFF, $result['reason_code']);
    }

    public function test_full_business_validation_passes_for_valid_data(): void
    {
        $handoff = $this->createValidHandoff();
        $result = $this->validator->validate($handoff);

        $this->assertTrue($result['valid']);
        $this->assertSame(AiAnalysisResultValidator::STATUS_PASSED, $result['reason_code']);
        $data = $result['validated_data'];

        $this->assertCount(1, $data['strengths']);
        $this->assertCount(1, $data['weak_points']);
        $this->assertSame('DETAILED', $data['weak_points'][0]['analysis_level']);
        $this->assertSame('P5_PREPOSITION', $data['weak_points'][0]['weakness_code']);
        $this->assertEquals([501, 502], $data['weak_points'][0]['evidence_question_ids']);
    }

    public function test_part_and_skill_consistency_rules(): void
    {
        $this->assertSame('LISTENING', $this->validator->getExpectedSkillForPart(1));
        $this->assertSame('LISTENING', $this->validator->getExpectedSkillForPart(2));
        $this->assertSame('LISTENING', $this->validator->getExpectedSkillForPart(3));
        $this->assertSame('LISTENING', $this->validator->getExpectedSkillForPart(4));
        $this->assertSame('READING', $this->validator->getExpectedSkillForPart(5));
        $this->assertSame('READING', $this->validator->getExpectedSkillForPart(6));
        $this->assertSame('READING', $this->validator->getExpectedSkillForPart(7));
        $this->assertNull($this->validator->getExpectedSkillForPart(8));
    }

    public function test_mismatched_part_and_skill_is_rejected(): void
    {
        $handoff = $this->createValidHandoff(75.0); // tất cả các part đều >= 60
        $handoff['ai_result']['weak_points'] = [
            [
                'skill_code' => 'READING',
                'part' => 1,
                'weakness_code' => 'P1_ACTION',
                'title' => 'Mô tả hành động',
                'reason' => 'Nhầm lẫn hành động',
                'analysis_level' => 'DETAILED',
                'evidence_question_ids' => [501, 502],
            ],
        ];

        $result = $this->validator->validate($handoff);
        $this->assertTrue($result['valid']);
        $this->assertEmpty($result['validated_data']['weak_points']);
        $this->assertNotEmpty($result['audit_log']['rejected_weak_points']);
    }

    public function test_part_with_mastery_above_threshold_cannot_be_weakness(): void
    {
        $handoff = $this->createValidHandoff(75.0);
        $handoff['ai_result']['weak_points'] = [
            [
                'skill_code' => 'LISTENING',
                'part' => 1,
                'weakness_code' => 'P1_ACTION',
                'title' => 'Mô tả hành động',
                'reason' => 'Không tốt',
                'analysis_level' => 'GENERAL',
                'evidence_question_ids' => [],
            ],
        ];

        $result = $this->validator->validate($handoff);
        $this->assertTrue($result['valid']);
        $this->assertEmpty($result['validated_data']['weak_points']);
        $this->assertStringContainsString('60', $result['audit_log']['rejected_weak_points'][0]['reason']);
    }

    public function test_part_with_insufficient_data_cannot_be_weakness_or_strength(): void
    {
        $handoff = $this->createValidHandoff();
        foreach ($handoff['analysis_input']['parts'] as &$p) {
            if ($p['part'] === 5) {
                $p['confidence'] = 'INSUFFICIENT';
                $p['mastery'] = null;
            }
        }

        $result = $this->validator->validate($handoff);
        $this->assertTrue($result['valid']);
        $this->assertEmpty($result['validated_data']['weak_points']);
        $this->assertStringContainsString('chưa đủ dữ liệu', $result['audit_log']['rejected_weak_points'][0]['reason']);
    }

    public function test_invalid_weakness_code_is_rejected_and_backend_adds_general(): void
    {
        $handoff = $this->createValidHandoff(42.0);
        $handoff['ai_result']['weak_points'][0]['weakness_code'] = 'P5_RANDOM_FAKE_CODE';

        $result = $this->validator->validate($handoff);
        $this->assertTrue($result['valid']);
        // Mã sai bị loại bỏ
        $this->assertNotEmpty($result['audit_log']['rejected_weak_points']);
        // Do Part 5 có mastery = 42 < 60, Backend tự động bổ sung P5_GENERAL
        $this->assertCount(1, $result['validated_data']['weak_points']);
        $this->assertSame('P5_GENERAL', $result['validated_data']['weak_points'][0]['weakness_code']);
        $this->assertNull($result['validated_data']['weak_points'][0]['confidence']);
    }

    public function test_weakness_code_from_other_part_is_rejected(): void
    {
        $handoff = $this->createValidHandoff(75.0); // tất cả part >= 60
        $handoff['ai_result']['weak_points'][0]['weakness_code'] = 'P7_INFERENCE';

        $result = $this->validator->validate($handoff);
        $this->assertTrue($result['valid']);
        $this->assertEmpty($result['validated_data']['weak_points']);
    }

    public function test_backend_adds_general_when_ai_misses_weak_part(): void
    {
        $handoff = $this->createValidHandoff(25.0); // Part 5 rất yếu (25%)
        // Giả lập AI không trả bất kỳ weak_point nào
        $handoff['ai_result']['weak_points'] = [];
        $handoff['ai_result']['recommendations'] = [];

        $result = $this->validator->validate($handoff);
        $this->assertTrue($result['valid']);

        // Backend phải tự động bổ sung P5_GENERAL
        $this->assertCount(1, $result['validated_data']['weak_points']);
        $wp = $result['validated_data']['weak_points'][0];
        $this->assertSame(5, $wp['part']);
        $this->assertSame('P5_GENERAL', $wp['weakness_code']);
        $this->assertSame('GENERAL', $wp['analysis_level']);
        $this->assertSame(25.0, $wp['part_mastery']);
        $this->assertNull($wp['confidence']); // Không gán confidence AI

        // Backend tự bổ sung cả recommendation cho Part 5
        $this->assertCount(1, $result['validated_data']['recommendations']);
        $this->assertSame(5, $result['validated_data']['recommendations'][0]['part']);
        $this->assertSame('P5_GENERAL', $result['validated_data']['recommendations'][0]['weakness_code']);
    }

    public function test_part_with_low_mastery_cannot_be_strength(): void
    {
        $handoff = $this->createValidHandoff(30.0);
        // AI tự nhận xét Part 5 là điểm mạnh trong khi mastery = 30
        $handoff['ai_result']['strengths'] = [
            [
                'skill_code' => 'READING',
                'part' => 5,
                'title' => 'Ngữ pháp Part 5',
                'description' => 'Tốt',
                'evidence_question_ids' => [501],
            ],
        ];

        $result = $this->validator->validate($handoff);
        $this->assertTrue($result['valid']);
        $this->assertEmpty($result['validated_data']['strengths']);
        $this->assertNotEmpty($result['audit_log']['rejected_strengths']);
    }

    public function test_strength_with_empty_evidence_question_ids_is_discarded(): void
    {
        $handoff = $this->createValidHandoff(75.0);
        // AI gửi mảng evidence_question_ids rỗng ngay từ đầu
        $handoff['ai_result']['strengths'] = [
            [
                'skill_code' => 'LISTENING',
                'part' => 1,
                'title' => 'Mô tả tranh',
                'description' => 'Làm tốt câu hỏi Part 1.',
                'evidence_question_ids' => [],
            ],
        ];

        $result = $this->validator->validate($handoff);
        $this->assertTrue($result['valid']);
        $this->assertEmpty($result['validated_data']['strengths']);
        $this->assertNotEmpty($result['audit_log']['rejected_strengths']);
        $this->assertStringContainsString('không có bằng chứng câu trả lời đúng hợp lệ', $result['audit_log']['rejected_strengths'][0]['reason']);
    }

    public function test_strength_without_valid_evidence_is_discarded(): void
    {
        $handoff = $this->createValidHandoff(75.0);
        // AI đưa bằng chứng câu 999 không có trong sent questions
        $handoff['ai_result']['strengths'] = [
            [
                'skill_code' => 'LISTENING',
                'part' => 1,
                'title' => 'Mô tả tranh',
                'description' => 'Chi tiết',
                'evidence_question_ids' => [999],
            ],
        ];

        $result = $this->validator->validate($handoff);
        $this->assertTrue($result['valid']);
        $this->assertEmpty($result['validated_data']['strengths']);
        $this->assertNotEmpty($result['audit_log']['rejected_strengths']);
    }

    public function test_strength_with_valid_correct_evidence_is_retained(): void
    {
        $handoff = $this->createValidHandoff(75.0);
        // Câu 101 là câu đúng của Part 1 trong danh sách câu hỏi đã gửi
        $handoff['ai_result']['strengths'] = [
            [
                'skill_code' => 'LISTENING',
                'part' => 1,
                'title' => 'Mô tả tranh',
                'description' => 'Làm tốt các câu hỏi mô tả vị trí và hành động.',
                'evidence_question_ids' => [101],
            ],
        ];

        $result = $this->validator->validate($handoff);
        $this->assertTrue($result['valid']);
        $this->assertCount(1, $result['validated_data']['strengths']);
        $strength = $result['validated_data']['strengths'][0];
        $this->assertSame(1, $strength['part']);
        $this->assertSame('LISTENING', $strength['skill_code']);
        $this->assertSame([101], $strength['evidence_question_ids']);
    }

    public function test_part_with_mastery_25_discards_false_ai_mastery_insight(): void
    {
        $handoff = $this->createValidHandoff(25.0); // Part 5 mastery = 25%
        // AI nhận định sai lệch rằng học viên rất xuất sắc và thành thạo, không nhận diện điểm yếu
        $handoff['ai_result']['weak_points'] = [];
        $handoff['ai_result']['recommendations'] = [];
        $handoff['ai_result']['part_insights'] = [
            [
                'part' => 5,
                'analysis_level' => 'DETAILED',
                'comment' => 'Học viên hoàn toàn xuất sắc và thành thạo ngữ pháp Part 5.',
            ],
        ];

        $result = $this->validator->validate($handoff);
        $this->assertTrue($result['valid']);
        $insights = $result['validated_data']['part_insights'];
        $this->assertCount(1, $insights);

        $pi = $insights[0];
        $this->assertSame(5, $pi['part']);
        $this->assertSame('GENERAL', $pi['analysis_level']);
        $this->assertStringNotContainsString('xuất sắc', $pi['comment']);
        $this->assertStringNotContainsString('thành thạo ngữ pháp', $pi['comment']);
        $this->assertStringContainsString('kết quả còn thấp', $pi['comment']);
        $this->assertStringContainsString('25%', $pi['comment']);
    }

    public function test_part_insight_uses_detailed_when_valid_detailed_weak_point_exists(): void
    {
        $handoff = $this->createValidHandoff(42.0); // Part 5 mastery = 42%
        // AI có điểm yếu DETAILED hợp lệ (P5_PREPOSITION có 2 câu sai 501, 502)
        $handoff['ai_result']['part_insights'] = [
            [
                'part' => 5,
                'analysis_level' => 'DETAILED',
                'comment' => 'Học viên còn lúng túng khi làm câu hỏi Part 5.',
            ],
        ];

        $result = $this->validator->validate($handoff);
        $this->assertTrue($result['valid']);
        $insights = $result['validated_data']['part_insights'];
        $this->assertCount(1, $insights);

        $pi = $insights[0];
        $this->assertSame(5, $pi['part']);
        $this->assertSame('DETAILED', $pi['analysis_level']);
        $this->assertStringContainsString('Giới từ', $pi['comment']);
        $this->assertStringContainsString('42%', $pi['comment']);
        $this->assertStringContainsString('cần tập trung cải thiện', $pi['comment']);
    }

    public function test_part_with_mastery_90_discards_false_ai_weakness_insight(): void
    {
        $handoff = $this->createValidHandoff(75.0);
        // Đặt Part 1 đạt 90.0% mastery (EXCELLENT)
        foreach ($handoff['analysis_input']['parts'] as &$p) {
            if ($p['part'] === 1) {
                $p['mastery'] = 90.0;
                $p['mastery_level'] = 'EXCELLENT';
            }
        }
        unset($p);

        // AI chê Part 1 yếu kém sai lệch
        $handoff['ai_result']['part_insights'] = [
            [
                'part' => 1,
                'analysis_level' => 'DETAILED',
                'comment' => 'Part 1 rất yếu, học viên mất gốc nghe tranh hoàn toàn.',
            ],
        ];

        $result = $this->validator->validate($handoff);
        $this->assertTrue($result['valid']);
        $insights = $result['validated_data']['part_insights'];
        $this->assertCount(1, $insights);

        $pi = $insights[0];
        $this->assertSame(1, $pi['part']);
        $this->assertSame('GENERAL', $pi['analysis_level']);
        $this->assertStringNotContainsString('rất yếu', $pi['comment']);
        $this->assertStringNotContainsString('mất gốc', $pi['comment']);
        $this->assertStringContainsString('Tốt', $pi['comment']);
        $this->assertStringContainsString('90%', $pi['comment']);
    }

    public function test_part_with_insufficient_data_receives_neutral_notice_in_insights(): void
    {
        $handoff = $this->createValidHandoff(75.0);
        // Đặt Part 2 chưa đủ dữ liệu
        foreach ($handoff['analysis_input']['parts'] as &$p) {
            if ($p['part'] === 2) {
                $p['mastery'] = null;
                $p['confidence'] = 'INSUFFICIENT';
            }
        }
        unset($p);

        $handoff['ai_result']['part_insights'] = [
            [
                'part' => 2,
                'analysis_level' => 'DETAILED',
                'comment' => 'Kỹ năng nghe hỏi đáp Part 2 rất kém.',
            ],
        ];

        $result = $this->validator->validate($handoff);
        $this->assertTrue($result['valid']);
        $insights = $result['validated_data']['part_insights'];
        $this->assertCount(1, $insights);

        $pi = $insights[0];
        $this->assertSame(2, $pi['part']);
        $this->assertSame('GENERAL', $pi['analysis_level']);
        $this->assertStringContainsString('Part 2 chưa đủ dữ liệu câu hỏi để đánh giá chi tiết.', $pi['comment']);
    }

    public function test_downgraded_weak_point_ensures_part_insight_does_not_retain_specific_diagnosis(): void
    {
        $handoff = $this->createValidHandoff(42.0); // Part 5 mastery = 42%
        // Chỉ có 1 câu sai (501) -> weak_point bị hạ cấp xuống GENERAL
        $handoff['ai_result']['weak_points'][0]['evidence_question_ids'] = [501];
        // AI gửi part_insight với chẩn đoán chi tiết dạng bài
        $handoff['ai_result']['part_insights'] = [
            [
                'part' => 5,
                'analysis_level' => 'DETAILED',
                'comment' => 'Học viên gặp lỗi nghiêm trọng ở các câu hỏi giới từ in on at.',
            ],
        ];

        $result = $this->validator->validate($handoff);
        $this->assertTrue($result['valid']);

        // Weak point bị hạ cấp thành GENERAL
        $this->assertSame('GENERAL', $result['validated_data']['weak_points'][0]['analysis_level']);

        // Part insight tương ứng cũng không được giữ chẩn đoán cụ thể về giới từ
        $insights = $result['validated_data']['part_insights'];
        $this->assertCount(1, $insights);
        $this->assertSame(5, $insights[0]['part']);
        $this->assertSame('GENERAL', $insights[0]['analysis_level']);
        $this->assertStringNotContainsString('giới từ', $insights[0]['comment']);
        $this->assertStringNotContainsString('in on at', $insights[0]['comment']);
        $this->assertStringContainsString('còn thấp', $insights[0]['comment']);
        $this->assertStringContainsString('42%', $insights[0]['comment']);
    }

    public function test_backend_stats_are_not_mutated_during_validation(): void
    {
        $handoff = $this->createValidHandoff(42.0);
        $originalParts = $handoff['analysis_input']['parts'];
        $originalOverview = $handoff['analysis_input']['overview'];

        $result = $this->validator->validate($handoff);
        $this->assertTrue($result['valid']);

        // Dữ liệu Backend ban đầu không bị biến đổi
        $this->assertSame($originalParts, $handoff['analysis_input']['parts']);
        $this->assertSame($originalOverview, $handoff['analysis_input']['overview']);
    }

    public function test_recommendation_suggestion_is_neutral_when_downgraded_to_general(): void
    {
        $handoff = $this->createValidHandoff(42.0);
        // Chỉ có 1 câu sai làm bằng chứng -> bị hạ cấp xuống GENERAL
        $handoff['ai_result']['weak_points'][0]['evidence_question_ids'] = [501];
        $handoff['ai_result']['recommendations'][0]['suggestion'] = 'Học kỹ các giới từ in on at.';

        $result = $this->validator->validate($handoff);
        $this->assertTrue($result['valid']);

        $rec = $result['validated_data']['recommendations'][0];
        $this->assertSame('P5_GENERAL', $rec['weakness_code']);
        // Gợi ý không được giữ chẩn đoán cụ thể về giới từ
        $this->assertStringNotContainsString('in on at', $rec['suggestion']);
        $this->assertStringContainsString('Part 5', $rec['suggestion']);
    }

    public function test_summary_is_built_from_backend_stats_accurately(): void
    {
        $handoff = $this->createValidHandoff(42.0);
        $result = $this->validator->validate($handoff);

        $summary = $result['validated_data']['summary'];
        $this->assertStringContainsString('đã đánh giá 7/7 Part', $summary);
        $this->assertStringContainsString('Part 5', $summary);
    }
}
