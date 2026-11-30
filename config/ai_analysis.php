<?php

return [
    /*
    |--------------------------------------------------------------------------
    | AI Analysis Configuration (BE-023)
    |--------------------------------------------------------------------------
    |
    | Cấu hình các tham số phân tích năng lực và điểm yếu TOEIC theo đặc tả
    | docs/ai-analysis-spec.md. Các giá trị là căn cứ nghiệp vụ của StudyPrep.
    |
    */

    'schema_version' => '1.0',
    'formula_version' => '1.0',
    'analysis_scope' => 'CUMULATIVE_LR',
    'analysis_language' => 'vi',
    'text_only' => true,

    /*
    |--------------------------------------------------------------------------
    | Component Weights (M = 0.40*A + 0.35*R + 0.25*F)
    |--------------------------------------------------------------------------
    */
    'weights' => [
        'components' => [
            'accuracy_a' => 0.40,
            'recent_r' => 0.35,
            'first_attempt_f' => 0.25,
        ],

        // Trọng số theo session_type
        'session_types' => [
            'FULL_TEST' => 1.0,
            'PRACTICE_PART' => 0.8,
            'PRACTICE' => 0.6,
        ],

        // Hệ số giảm trọng số theo số lần gặp question_id
        'repeat_encounters' => [
            1 => 1.0, // Lần đầu
            2 => 0.7, // Lần hai
            3 => 0.4, // Lần ba trở đi
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Limits and Thresholds
    |--------------------------------------------------------------------------
    */
    'limits' => [
        // Giữ lượt đầu và tối đa số lượt làm lại gần nhất cho thành phần A
        'max_retained_repeats' => 3,

        // Số question_id khác nhau lấy lượt làm gần nhất cho thành phần R (mỗi Part)
        'recent_unique_questions_per_part' => 30,

        // Số câu hỏi khác nhau tối thiểu để công bố độ thành thạo M
        'min_unique_questions' => 5,

        // Giới hạn câu hỏi đại diện
        'sample_limit_per_part' => 10,
        'sample_limit_total' => 70,

        // Điều kiện cập nhật lần sau (BE-023.2.2)
        'new_responses_for_update' => is_numeric(env('AI_ANALYSIS_MIN_NEW_RESPONSES')) ? max(1, (int) env('AI_ANALYSIS_MIN_NEW_RESPONSES')) : 50,
        'cooldown_hours' => is_numeric(env('AI_ANALYSIS_COOLDOWN_HOURS')) ? max(0, (int) env('AI_ANALYSIS_COOLDOWN_HOURS')) : 24,
        'daily_user_limit' => is_numeric(env('AI_ANALYSIS_DAILY_USER_LIMIT')) ? max(1, (int) env('AI_ANALYSIS_DAILY_USER_LIMIT')) : 3,
        'lock_seconds' => is_numeric(env('AI_ANALYSIS_LOCK_SECONDS')) ? max(120, (int) env('AI_ANALYSIS_LOCK_SECONDS')) : 120,

        // Ngưỡng điểm yếu (M < 60)
        'weakness_threshold' => 60.0,
    ],

    /*
    |--------------------------------------------------------------------------
    | Gemini API Configuration (BE-023.2)
    |--------------------------------------------------------------------------
    */
    'gemini' => [
        'endpoint' => env('GEMINI_ENDPOINT', 'https://generativelanguage.googleapis.com/v1beta'),
        'connect_timeout' => 10,
        'timeout' => 60,
        'temperature' => 0.2,
        'max_input_tokens' => 30000,
        'chars_per_token' => 3.5,
        'use_response_schema' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Gemini Quota Management (BE-023.2.2)
    |--------------------------------------------------------------------------
    |
    | Cấu hình quản lý quota dùng chung: RPM, RPD, TPM theo từng project/model.
    | Lưu ý: Các giá trị mặc định là ngân sách nội bộ bảo thủ, chưa phải hạn mức
    | chính thức từ Google AI Studio.
    |
    */
    'quota' => [
        'project_id' => env('AI_GEMINI_QUOTA_PROJECT', 'studyprep'),
        'models' => [
            'gemini-3.5-flash-lite' => [
                'rpm' => max(1, (int) env('AI_GEMINI_QUOTA_RPM', 2)),
                'rpd' => max(1, (int) env('AI_GEMINI_QUOTA_RPD', 10)),
                'tpm' => max(100, (int) env('AI_GEMINI_QUOTA_TPM', 60000)),
            ],
        ],
        'default' => [
            'rpm' => max(1, (int) env('AI_GEMINI_QUOTA_RPM', 2)),
            'rpd' => max(1, (int) env('AI_GEMINI_QUOTA_RPD', 10)),
            'tpm' => max(100, (int) env('AI_GEMINI_QUOTA_TPM', 60000)),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Sample Questions Allocation per Part (Target distribution up to 10)
    |--------------------------------------------------------------------------
    */
    'sample_allocation' => [
        'recent_wrong' => 4,
        'repeat_wrong' => 2,
        'first_time_correct' => 3,
        'improved' => 1,
    ],

    /*
    |--------------------------------------------------------------------------
    | Confidence Thresholds by unique_questions count
    |--------------------------------------------------------------------------
    */
    'confidence_thresholds' => [
        'NO_DATA' => [
            'min' => 0,
            'max' => 0,
            'code' => 'NO_DATA',
            'label' => 'Chưa có dữ liệu',
        ],
        'INSUFFICIENT' => [
            'min' => 1,
            'max' => 4,
            'code' => 'INSUFFICIENT',
            'label' => 'Chưa đủ dữ liệu',
        ],
        'LOW' => [
            'min' => 5,
            'max' => 19,
            'code' => 'LOW',
            'label' => 'Thấp',
        ],
        'MEDIUM' => [
            'min' => 20,
            'max' => 49,
            'code' => 'MEDIUM',
            'label' => 'Trung bình',
        ],
        'HIGH' => [
            'min' => 50,
            'max' => null,
            'code' => 'HIGH',
            'label' => 'Cao hơn',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Mastery Level Thresholds by M score (0 - 100)
    |--------------------------------------------------------------------------
    */
    'mastery_levels' => [
        'WEAK' => [
            'min' => 0.0,
            'max' => 40.0,
            'code' => 'WEAK',
            'label' => 'Yếu',
        ],
        'NEEDS_IMPROVEMENT' => [
            'min' => 40.0,
            'max' => 60.0,
            'code' => 'NEEDS_IMPROVEMENT',
            'label' => 'Cần cải thiện',
        ],
        'AVERAGE' => [
            'min' => 60.0,
            'max' => 75.0,
            'code' => 'AVERAGE',
            'label' => 'Trung bình',
        ],
        'GOOD' => [
            'min' => 75.0,
            'max' => 90.0,
            'code' => 'GOOD',
            'label' => 'Khá',
        ],
        'EXCELLENT' => [
            'min' => 90.0,
            'max' => 100.0,
            'code' => 'EXCELLENT',
            'label' => 'Tốt',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Standard Weakness Catalog (Section 8 of spec)
    |--------------------------------------------------------------------------
    */
    'weakness_catalog' => [
        1 => [
            'P1_ACTION' => 'Mô tả hành động',
            'P1_POSITION' => 'Vị trí và trạng thái',
            'P1_GENERAL' => 'Tổng quan Part 1',
        ],
        2 => [
            'P2_WH' => 'Câu hỏi Wh-',
            'P2_YES_NO' => 'Câu hỏi Yes/No',
            'P2_INDIRECT' => 'Phản hồi gián tiếp',
            'P2_GENERAL' => 'Tổng quan Part 2',
        ],
        3 => [
            'P3_MAIN_IDEA' => 'Ý chính hội thoại',
            'P3_DETAIL' => 'Thông tin chi tiết',
            'P3_INFERENCE' => 'Suy luận',
            'P3_GENERAL' => 'Tổng quan Part 3',
        ],
        4 => [
            'P4_PURPOSE' => 'Mục đích bài nói',
            'P4_DETAIL' => 'Thông tin chi tiết',
            'P4_INFERENCE' => 'Suy luận',
            'P4_GENERAL' => 'Tổng quan Part 4',
        ],
        5 => [
            'P5_WORD_FORM' => 'Từ loại',
            'P5_TENSE' => 'Thì động từ',
            'P5_PREPOSITION' => 'Giới từ',
            'P5_CONJUNCTION' => 'Liên từ',
            'P5_VOCABULARY' => 'Từ vựng',
            'P5_GENERAL' => 'Tổng quan Part 5',
        ],
        6 => [
            'P6_GRAMMAR' => 'Ngữ pháp',
            'P6_VOCABULARY' => 'Từ vựng',
            'P6_COHERENCE' => 'Liên kết đoạn văn',
            'P6_SENTENCE_INSERTION' => 'Điền câu',
            'P6_GENERAL' => 'Tổng quan Part 6',
        ],
        7 => [
            'P7_MAIN_IDEA' => 'Ý chính',
            'P7_DETAIL' => 'Thông tin chi tiết',
            'P7_INFERENCE' => 'Suy luận',
            'P7_VOCABULARY' => 'Từ vựng trong ngữ cảnh',
            'P7_GENERAL' => 'Tổng quan Part 7',
        ],
    ],
];
