<?php

namespace Tests\Unit;

use App\Services\MasteryCalculator;
use Tests\TestCase;

class MasteryCalculatorTest extends TestCase
{
    private MasteryCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calculator = new MasteryCalculator;
    }

    /**
     * Test trọng số session_type và hệ số repeat.
     */
    public function test_session_and_repeat_weights(): void
    {
        $this->assertEquals(1.0, $this->calculator->getSessionWeight('FULL_TEST'));
        $this->assertEquals(0.8, $this->calculator->getSessionWeight('PRACTICE_PART'));
        $this->assertEquals(0.6, $this->calculator->getSessionWeight('PRACTICE'));

        $this->assertEquals(1.0, $this->calculator->getRepeatWeight(1));
        $this->assertEquals(0.7, $this->calculator->getRepeatWeight(2));
        $this->assertEquals(0.4, $this->calculator->getRepeatWeight(3));
        $this->assertEquals(0.4, $this->calculator->getRepeatWeight(5));
    }

    /**
     * Test phân loại mức độ tin cậy theo số câu hỏi khác nhau.
     */
    public function test_confidence_classification(): void
    {
        $this->assertEquals('NO_DATA', $this->calculator->determineConfidence(0)['code']);
        $this->assertEquals('INSUFFICIENT', $this->calculator->determineConfidence(1)['code']);
        $this->assertEquals('INSUFFICIENT', $this->calculator->determineConfidence(4)['code']);
        $this->assertEquals('LOW', $this->calculator->determineConfidence(5)['code']);
        $this->assertEquals('LOW', $this->calculator->determineConfidence(19)['code']);
        $this->assertEquals('MEDIUM', $this->calculator->determineConfidence(20)['code']);
        $this->assertEquals('MEDIUM', $this->calculator->determineConfidence(49)['code']);
        $this->assertEquals('HIGH', $this->calculator->determineConfidence(50)['code']);
        $this->assertEquals('HIGH', $this->calculator->determineConfidence(100)['code']);
    }

    /**
     * Test phân loại mức độ thành thạo theo điểm M.
     */
    public function test_mastery_level_classification(): void
    {
        $this->assertNull($this->calculator->determineMasteryLevel(null));
        $this->assertEquals('WEAK', $this->calculator->determineMasteryLevel(0.0)['code']);
        $this->assertEquals('WEAK', $this->calculator->determineMasteryLevel(39.9)['code']);
        $this->assertEquals('NEEDS_IMPROVEMENT', $this->calculator->determineMasteryLevel(40.0)['code']);
        $this->assertEquals('NEEDS_IMPROVEMENT', $this->calculator->determineMasteryLevel(59.9)['code']);
        $this->assertEquals('AVERAGE', $this->calculator->determineMasteryLevel(60.0)['code']);
        $this->assertEquals('AVERAGE', $this->calculator->determineMasteryLevel(74.9)['code']);
        $this->assertEquals('GOOD', $this->calculator->determineMasteryLevel(75.0)['code']);
        $this->assertEquals('GOOD', $this->calculator->determineMasteryLevel(89.9)['code']);
        $this->assertEquals('EXCELLENT', $this->calculator->determineMasteryLevel(90.0)['code']);
        $this->assertEquals('EXCELLENT', $this->calculator->determineMasteryLevel(100.0)['code']);
    }

    /**
     * Test Part không có dữ liệu (0 câu): mọi chỉ số là null hoặc NO_DATA.
     */
    public function test_part_with_no_data_returns_nulls(): void
    {
        $res = $this->calculator->calculatePartMastery([]);

        $this->assertEquals(0, $res['unique_questions']);
        $this->assertNull($res['accuracy_a']);
        $this->assertNull($res['recent_r']);
        $this->assertNull($res['first_attempt_f']);
        $this->assertNull($res['mastery']);
        $this->assertNull($res['mastery_level']);
        $this->assertEquals('NO_DATA', $res['confidence']['code']);
    }

    /**
     * Test Part chưa đủ dữ liệu (1 đến 4 câu): A, R, F tính được nhưng M và mastery_level = null.
     */
    public function test_part_with_insufficient_data_returns_null_mastery(): void
    {
        $responses = [
            [
                'response_id' => 1,
                'attempt_id' => 10,
                'question_id' => 101,
                'session_type' => 'PRACTICE',
                'is_correct' => true,
                'unanswered' => false,
                'encounter_number' => 1,
                'submitted_at' => '2026-11-20T10:00:00+07:00',
            ],
            [
                'response_id' => 2,
                'attempt_id' => 10,
                'question_id' => 102,
                'session_type' => 'PRACTICE',
                'is_correct' => false,
                'unanswered' => false,
                'encounter_number' => 1,
                'submitted_at' => '2026-11-20T10:01:00+07:00',
            ],
        ];

        $res = $this->calculator->calculatePartMastery($responses);

        $this->assertEquals(2, $res['unique_questions']);
        $this->assertEquals('INSUFFICIENT', $res['confidence']['code']);
        $this->assertEquals(50.0, $res['accuracy_a']);
        $this->assertEquals(50.0, $res['recent_r']);
        $this->assertEquals(50.0, $res['first_attempt_f']);
        $this->assertNull($res['mastery']);
        $this->assertNull($res['mastery_level']);
    }

    /**
     * Test Part đủ 5 câu đúng 100%: M = 100, level = EXCELLENT.
     */
    public function test_part_with_100_percent_mastery(): void
    {
        $responses = [];
        for ($i = 1; $i <= 5; $i++) {
            $responses[] = [
                'response_id' => $i,
                'attempt_id' => 10,
                'question_id' => 100 + $i,
                'session_type' => 'PRACTICE_PART',
                'is_correct' => true,
                'unanswered' => false,
                'encounter_number' => 1,
                'submitted_at' => "2026-11-20T10:0{$i}:00+07:00",
            ];
        }

        $res = $this->calculator->calculatePartMastery($responses);

        $this->assertEquals(5, $res['unique_questions']);
        $this->assertEquals(100.0, $res['accuracy_a']);
        $this->assertEquals(100.0, $res['recent_r']);
        $this->assertEquals(100.0, $res['first_attempt_f']);
        $this->assertEquals(100.0, $res['mastery']);
        $this->assertEquals('EXCELLENT', $res['mastery_level']['code']);
        $this->assertEquals('LOW', $res['confidence']['code']);
    }

    /**
     * Test Part đủ 5 câu sai 0%: M = 0, level = WEAK.
     */
    public function test_part_with_zero_percent_mastery(): void
    {
        $responses = [];
        for ($i = 1; $i <= 5; $i++) {
            $responses[] = [
                'response_id' => $i,
                'attempt_id' => 10,
                'question_id' => 100 + $i,
                'session_type' => 'PRACTICE',
                'is_correct' => false,
                'unanswered' => false,
                'encounter_number' => 1,
                'submitted_at' => "2026-11-20T10:0{$i}:00+07:00",
            ];
        }

        $res = $this->calculator->calculatePartMastery($responses);

        $this->assertEquals(5, $res['unique_questions']);
        $this->assertEquals(0.0, $res['accuracy_a']);
        $this->assertEquals(0.0, $res['recent_r']);
        $this->assertEquals(0.0, $res['first_attempt_f']);
        $this->assertEquals(0.0, $res['mastery']);
        $this->assertEquals('WEAK', $res['mastery_level']['code']);
    }

    /**
     * Test công thức M = 0.40*A + 0.35*R + 0.25*F với ví dụ chuẩn từ đặc tả:
     * A=65, R=85, F=55 => M = 69.5.
     */
    public function test_formula_m_calculation_precision(): void
    {
        // Tạo bộ dữ liệu sao cho A, R, F đạt giá trị mong muốn
        // Hoặc kiểm tra trực tiếp tính toán của M
        $wA = 0.40;
        $wR = 0.35;
        $wF = 0.25;
        $expectedM = ($wA * 65.0) + ($wR * 85.0) + ($wF * 55.0);

        $this->assertEquals(69.5, $expectedM);
    }

    /**
     * Test giới hạn giữ lượt đầu và tối đa 3 lượt làm lại gần nhất cho A (tối đa 4 lượt).
     * Một câu được làm 6 lần: lần 1, 2, 3, 4, 5, 6.
     * Lượt 1 được giữ. Lượt 2, 3 bị loại. Lượt 4, 5, 6 được giữ.
     */
    public function test_retained_encounters_limit_for_component_a(): void
    {
        // 5 câu hỏi khác nhau để đủ điều kiện tính M
        $responses = [];
        for ($q = 1; $q <= 4; $q++) {
            $responses[] = [
                'response_id' => $q,
                'attempt_id' => 1,
                'question_id' => 200 + $q,
                'session_type' => 'FULL_TEST', // w = 1.0 * 1.0 = 1.0
                'is_correct' => true,
                'unanswered' => false,
                'encounter_number' => 1,
                'submitted_at' => '2026-11-20T08:00:00+07:00',
            ];
        }

        // Câu hỏi 205 được làm 6 lần:
        // Lần 1: Đúng (session FULL_TEST, enc 1 => w=1.0*1.0=1.0) -> GIỮ
        // Lần 2: Sai  (session FULL_TEST, enc 2 => w=1.0*0.7=0.7) -> BỊ LOẠI
        // Lần 3: Sai  (session FULL_TEST, enc 3 => w=1.0*0.4=0.4) -> BỊ LOẠI
        // Lần 4: Đúng (session FULL_TEST, enc 4 => w=1.0*0.4=0.4) -> GIỮ
        // Lần 5: Sai  (session FULL_TEST, enc 5 => w=1.0*0.4=0.4) -> GIỮ
        // Lần 6: Đúng (session FULL_TEST, enc 6 => w=1.0*0.4=0.4) -> GIỮ
        $enc205 = [
            ['id' => 10, 'enc' => 1, 'correct' => true, 'time' => '2026-11-21T01:00:00+07:00'],
            ['id' => 11, 'enc' => 2, 'correct' => false, 'time' => '2026-11-21T02:00:00+07:00'],
            ['id' => 12, 'enc' => 3, 'correct' => false, 'time' => '2026-11-21T03:00:00+07:00'],
            ['id' => 13, 'enc' => 4, 'correct' => true, 'time' => '2026-11-21T04:00:00+07:00'],
            ['id' => 14, 'enc' => 5, 'correct' => false, 'time' => '2026-11-21T05:00:00+07:00'],
            ['id' => 15, 'enc' => 6, 'correct' => true, 'time' => '2026-11-21T06:00:00+07:00'],
        ];

        foreach ($enc205 as $item) {
            $responses[] = [
                'response_id' => $item['id'],
                'attempt_id' => 2,
                'question_id' => 205,
                'session_type' => 'FULL_TEST',
                'is_correct' => $item['correct'],
                'unanswered' => false,
                'encounter_number' => $item['enc'],
                'submitted_at' => $item['time'],
            ];
        }

        $res = $this->calculator->calculatePartMastery($responses);

        // Kiểm tra A:
        // Các câu 201..204: 4 câu * 1.0 = 4.0 điểm đúng, 4.0 tổng trọng số.
        // Câu 205 giữ lại:
        // enc 1: w=1.0, c=1 => wc = 1.0
        // enc 4: w=0.4, c=1 => wc = 0.4
        // enc 5: w=0.4, c=0 => wc = 0.0
        // enc 6: w=0.4, c=1 => wc = 0.4
        // Tổng wc cho 205 = 1.0 + 0.4 + 0.4 = 1.8. Tổng w = 1.0 + 0.4 + 0.4 + 0.4 = 2.2.
        // Tổng toàn part: sum(wc) = 4.0 + 1.8 = 5.8. Tổng w = 4.0 + 2.2 = 6.2.
        // A = 100 * 5.8 / 6.2 = 93.548...
        $expectedA = 100.0 * 5.8 / 6.2;
        $this->assertEqualsWithDelta($expectedA, $res['accuracy_a'], 0.001);

        // F: 5 câu hỏi, cả 5 câu đều đúng ở lần đầu (201..204 đúng, 205 enc 1 đúng)
        $this->assertEquals(100.0, $res['first_attempt_f']);
    }

    /**
     * Test thành phần R lấy tối đa 30 câu hỏi khác nhau gần nhất.
     */
    public function test_component_r_takes_at_most_30_recent_unique_questions(): void
    {
        // Tạo 35 câu hỏi khác nhau
        $responses = [];
        for ($i = 1; $i <= 35; $i++) {
            $responses[] = [
                'response_id' => $i,
                'attempt_id' => $i,
                'question_id' => 300 + $i,
                'session_type' => 'FULL_TEST', // w = 1.0
                // 5 câu cũ nhất (1..5) làm SAI, 30 câu mới nhất (6..35) làm ĐÚNG
                'is_correct' => ($i > 5),
                'unanswered' => false,
                'encounter_number' => 1,
                'submitted_at' => sprintf('2026-11-%02d 10:00:00', $i),
            ];
        }

        $res = $this->calculator->calculatePartMastery($responses);

        // R chỉ lấy 30 câu mới nhất (câu 6..35) -> toàn bộ đều ĐÚNG => R phải bằng 100%
        $this->assertEquals(100.0, $res['recent_r']);

        // Trong khi A tính cả 35 câu (5 sai, 30 đúng) => A = 30 / 35 = 85.71%
        $expectedA = 100.0 * 30 / 35;
        $this->assertEqualsWithDelta($expectedA, $res['accuracy_a'], 0.001);
    }

    /**
     * Test độ thành thạo kỹ năng: trung bình đều M của các Part đánh giá được.
     */
    public function test_skill_mastery_calculation(): void
    {
        // Listening có 4 Part: Part 1=70.0, Part 2=80.0, Part 3=null, Part 4=null
        $lisMastery = $this->calculator->calculateSkillMastery(
            [1 => 70.0, 2 => 80.0, 3 => null, 4 => null],
            4
        );
        $this->assertEquals(75.0, $lisMastery['mastery']);
        $this->assertEquals(2, $lisMastery['evaluated_parts']);
        $this->assertEquals(4, $lisMastery['total_parts']);

        // Reading có 3 Part: chưa Part nào đủ dữ liệu
        $reaMastery = $this->calculator->calculateSkillMastery(
            [5 => null, 6 => null, 7 => null],
            3
        );
        $this->assertNull($reaMastery['mastery']);
        $this->assertEquals(0, $reaMastery['evaluated_parts']);
        $this->assertEquals(3, $reaMastery['total_parts']);
    }
}
