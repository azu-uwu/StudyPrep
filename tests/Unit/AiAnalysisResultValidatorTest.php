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
    private function createValidHandoff(): array
    {
        $fp = $this->testFingerprint;

        $parts = [];
        for ($p = 1; $p <= 7; $p++) {
            $skill = $p <= 4 ? 'LISTENING' : 'READING';
            // Giả lập Part 5 có mastery thấp (42%)
            $mastery = $p === 5 ? 42.0 : 75.0;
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
        $handoff['sent_question_ids'] = [501, -1, 502]; // chứa số âm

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
        $handoff = $this->createValidHandoff();
        // Gán sai Skill READING cho Part 1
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
        $handoff = $this->createValidHandoff();
        // Part 1 có mastery = 75 >= 60, không thể gán là điểm yếu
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
        // Đặt Part 5 thành INSUFFICIENT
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

    public function test_invalid_weakness_code_is_rejected(): void
    {
        $handoff = $this->createValidHandoff();
        // Mã không tồn tại
        $handoff['ai_result']['weak_points'][0]['weakness_code'] = 'P5_RANDOM_FAKE_CODE';

        $result = $this->validator->validate($handoff);
        $this->assertTrue($result['valid']);
        $this->assertEmpty($result['validated_data']['weak_points']);
        $this->assertStringContainsString('không tồn tại trong danh mục', $result['audit_log']['rejected_weak_points'][0]['reason']);
    }

    public function test_weakness_code_from_other_part_is_rejected(): void
    {
        $handoff = $this->createValidHandoff();
        // Mã Part 7 đặt vào Part 5
        $handoff['ai_result']['weak_points'][0]['weakness_code'] = 'P7_INFERENCE';

        $result = $this->validator->validate($handoff);
        $this->assertTrue($result['valid']);
        $this->assertEmpty($result['validated_data']['weak_points']);
    }

    public function test_evidence_not_in_sent_questions_is_excluded(): void
    {
        $handoff = $this->createValidHandoff();
        // 999 không có trong sent_question_ids
        $handoff['ai_result']['weak_points'][0]['evidence_question_ids'] = [501, 999];

        $result = $this->validator->validate($handoff);
        $this->assertTrue($result['valid']);
        // Chỉ còn 1 evidence hợp lệ (501) -> không đủ 2 câu -> hạ cấp xuống GENERAL!
        $this->assertSame('GENERAL', $result['validated_data']['weak_points'][0]['analysis_level']);
        $this->assertSame('P5_GENERAL', $result['validated_data']['weak_points'][0]['weakness_code']);
    }

    public function test_unanswered_question_cannot_be_used_as_wrong_answer_evidence(): void
    {
        $handoff = $this->createValidHandoff();
        // Đặt câu 502 thành unanswered = true
        foreach ($handoff['analysis_input']['sample_questions'] as &$sq) {
            if ($sq['question_id'] === 502) {
                $sq['unanswered'] = true;
            }
        }

        $result = $this->validator->validate($handoff);
        $this->assertTrue($result['valid']);
        // Chỉ còn 501 là câu sai thực tế -> không đủ 2 câu -> hạ cấp xuống GENERAL!
        $this->assertSame('GENERAL', $result['validated_data']['weak_points'][0]['analysis_level']);
        $this->assertSame('P5_GENERAL', $result['validated_data']['weak_points'][0]['weakness_code']);
    }

    public function test_duplicate_question_id_does_not_count_as_two_different_questions(): void
    {
        $handoff = $this->createValidHandoff();
        // AI gửi trùng câu 501 hai lần
        $handoff['ai_result']['weak_points'][0]['evidence_question_ids'] = [501, 501];

        $result = $this->validator->validate($handoff);
        $this->assertTrue($result['valid']);
        // Bị deduplicate còn 1 câu -> hạ cấp xuống GENERAL!
        $this->assertSame('GENERAL', $result['validated_data']['weak_points'][0]['analysis_level']);
    }

    public function test_recommendation_linked_to_accepted_weak_point_is_kept(): void
    {
        $handoff = $this->createValidHandoff();
        $result = $this->validator->validate($handoff);

        $this->assertCount(1, $result['validated_data']['recommendations']);
        $rec = $result['validated_data']['recommendations'][0];
        $this->assertSame('PRACTICE_PART_SELECT', $rec['action']);
        $this->assertSame('P5_PREPOSITION', $rec['weakness_code']);
        $this->assertSame(15, $rec['recommended_count']);
    }

    public function test_recommendation_for_non_weak_part_is_rejected_when_weak_points_exist(): void
    {
        $handoff = $this->createValidHandoff();
        // Thêm recommendation cho Part 1 (mastery 75) trong khi user có điểm yếu Part 5
        $handoff['ai_result']['recommendations'][] = [
            'skill_code' => 'LISTENING',
            'part' => 1,
            'weakness_code' => 'P1_ACTION',
            'suggestion' => 'Luyện thêm Part 1',
            'recommended_count' => 10,
        ];

        $result = $this->validator->validate($handoff);
        $this->assertCount(1, $result['validated_data']['recommendations']);
        $this->assertSame(5, $result['validated_data']['recommendations'][0]['part']);
    }

    public function test_sanitize_text_strips_html_and_spaces(): void
    {
        $raw = "  <script>alert('xss')</script><b>Học ngữ pháp</b> \n\t Part 5   ";
        $cleaned = $this->validator->sanitizeText($raw);

        $this->assertSame('Học ngữ pháp Part 5', $cleaned);
    }
}
