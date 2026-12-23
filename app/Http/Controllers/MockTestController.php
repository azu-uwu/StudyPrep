<?php

namespace App\Http\Controllers;

use App\Models\ExamSection;
use App\Models\Question;
use App\Models\QuestionSet;
use App\Models\ScoreResult;
use App\Models\TestAttempt;
use App\Models\TestForm;
use App\Models\User;
use App\Services\ExamSampleDataService;
use App\Services\MockTestSpeakingGradingService;
use App\Services\MockTestWritingGradingService;
use App\Services\TestFormService;
use App\Services\StudyNotificationService;
use App\Services\GoalAchievementNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class MockTestController extends Controller
{
    public function __construct(
        protected TestFormService $testFormService,
        protected MockTestWritingGradingService $writingGradingService,
        protected MockTestSpeakingGradingService $speakingGradingService
    ) {}

    /**
     * Bản đồ thời lượng ước tính chuẩn cho từng Part (phút).
     */
    public const PART_MINUTES = [
        'PART1' => 3,
        'PART2' => 10,
        'PART3' => 17,
        'PART4' => 15,
        'PART5' => 20,
        'PART6' => 15,
        'PART7' => 40,
        'SPK_T1' => 3,
        'SPK_T2' => 3,
        'SPK_T3' => 5,
        'SPK_T4' => 5,
        'SPK_T5' => 4,
        'WRITING_T1' => 15,
        'WRITING_T2' => 20,
        'WRITING_T3' => 25,
    ];

    /**
     * Hướng dẫn chính thức chuẩn ETS cho từng Part TOEIC.
     */
    public const PART_DIRECTIONS = [
        'PART1' => [
            'title' => 'Part 1: PHOTOGRAPHS',
            'text' => 'Directions: For each question, you will listen to four short statements about a picture in your test book. These statements will not be printed and will only be spoken one time. Select the statement that best describes what is happening in the picture and mark the corresponding letter (A), (B), (C), or (D) on the answer sheet. The statement that best describes the picture is (B), "The man is sitting at the desk." So, you should mark letter (B) on the answer sheet.',
        ],
        'PART2' => [
            'title' => 'PART 2: QUESTION & RESPONSE',
            'text' => 'Directions: For each question, you will listen to a statement or question followed by three possible responses spoken in English. They will not be printed and will only be spoken one time. Select the best response and mark the corresponding letter (A), (B), or (C) on your answer sheet.',
        ],
        'PART3' => [
            'title' => 'PART 3: CONVERSATIONS',
            'text' => 'Directions: In this part, you will listen to several conversations between two or more speakers. These conversations will not be printed and will only be spoken one time. For each conversation, you will be asked to answer three questions. Select the best response and mark the corresponding letter (A), (B), (C), or (D) on your answer sheet.',
        ],
        'PART4' => [
            'title' => 'PART 4: SHORT TALKS',
            'text' => 'Directions: In this part, you will listen to several short talks by a single speaker. These talks will not be printed and will only be spoken one time. For each talk, you will be asked to answer three questions. Select the best response and mark the corresponding letter (A), (B), (C), or (D) on your answer sheet.',
        ],
        'PART5' => [
            'title' => 'PART 5: INCOMPLETE SENTENCES',
            'text' => 'Directions: A word or phrase is missing in each of the sentences below. Four answer choices are given below each sentence. Select the best answer to complete the sentence. Then mark the letter (A), (B), (C), or (D) on your answer sheet.',
        ],
        'PART6' => [
            'title' => 'PART 6: TEXT COMPLETION',
            'text' => 'Directions: Read the texts that follow. A word, phrase, or sentence is missing in parts of each text. Four answer choices for each question are given below the text. Select the best answer to complete the text. Then mark the letter (A), (B), (C), or (D) on your answer sheet.',
        ],
        'PART7' => [
            'title' => 'PART 7: READING COMPREHENSION',
            'text' => 'Directions: In this part you will read a selection of texts, such as magazine and newspaper articles, letters, and advertisements. Each text is followed by several questions. Select the best answer for each question and mark the letter (A), (B), (C), or (D) on your answer sheet.',
        ],
        'SPK_T1' => [
            'title' => 'Part 1: READ A TEXT ALOUD',
            'text' => 'Directions: In this part, you will read aloud the text on the screen. You will have 45 seconds to prepare. Then you will have 45 seconds to read the text aloud.',
        ],
        'SPK_T2' => [
            'title' => 'Part 2: DESCRIBE A PICTURE',
            'text' => 'Directions: In this part, you will describe the picture on your screen in as much detail as you can. You will have 45 seconds to prepare your response. Then you will have 30 seconds to speak about the picture.',
        ],
        'SPK_T3' => [
            'title' => 'Part 3: RESPOND TO QUESTIONS',
            'text' => 'Directions: In this part, you will answer three questions. You will have 3 seconds to prepare after you hear each question. You will have 15 seconds to respond to Questions 5 and 6, and 30 seconds to respond to Question 7.',
        ],
        'SPK_T4' => [
            'title' => 'Part 4: RESPOND TO QUESTIONS USING INFORMATION PROVIDED',
            'text' => 'Directions: In this part, you will answer three questions based on the information provided. You will have 45 seconds to read the information before the questions begin. You will have 15 seconds to respond to Questions 8 and 9, and 30 seconds to respond to Question 10.',
        ],
        'SPK_T5' => [
            'title' => 'Part 5: EXPRESS AN OPINION',
            'text' => 'Directions: In this part, you will give your opinion about a specific topic. Be sure to say as much as you can in the time allowed. You will have 30 seconds to prepare. Then you will have 60 seconds to speak.',
        ],
        'WRITING_T1' => [
            'title' => 'Part 1: WRITE A SENTENCE BASED ON A PICTURE',
            'text' => 'Directions: In this part, you will write one sentence that is based on a picture. With each picture you will be given two words or phrases that you must use in your sentence.',
        ],
        'WRITING_T2' => [
            'title' => 'Part 2: RESPOND TO A WRITTEN REQUEST',
            'text' => 'Directions: In this part, you will show how well you can write a response to an email. Your response will be scored on the quality and variety of your sentences, vocabulary, and organization.',
        ],
        'WRITING_T3' => [
            'title' => 'Part 3: WRITE AN OPINION ESSAY',
            'text' => 'Directions: In this part, you will write an essay in response to a question that asks you to state, explain, and support your opinion on an issue. Typically, an effective essay will contain a minimum of 300 words.',
        ],
    ];

    /**
     * BƯỚC 1: Danh sách đề thi đạt chuẩn 100% và đã được Admin duyệt xuất bản từ CSDL
     */
    public function index(): View
    {
        $query = TestForm::query()
            ->with([
                'blueprint',
                'questions' => fn ($q) => $q->select('questions.question_id', 'questions.section_id', 'questions.question_set_id', 'questions.status', 'questions.content')
                    ->with([
                        'section:section_id,code',
                        'questionSet:question_set_id,media_type,media_url,audio_url,transcript,stimulus_text',
                        'options',
                    ]),
            ])
            ->whereHas('blueprint', fn ($q) => $q->where('status', 'ACTIVE'));

        if (Schema::hasColumn('test_form', 'is_published')) {
            $query->where('is_published', true);
        }

        $allTests = $query->orderByDesc('test_form_id')
            ->get()
            ->filter(fn (TestForm $test): bool => $this->testFormService->isPublicForMockTest($test))
            ->values();

        $placementTests = [];
        $miniTests = [];
        $lrTests = [];
        $swTests = [];

        foreach ($allTests as $test) {
            $examType = (string) ($test->blueprint?->exam_type ?? TestForm::EXAM_TYPE_LR);
            $definition = ExamSampleDataService::BLUEPRINTS[$examType] ?? ExamSampleDataService::BLUEPRINTS[TestForm::EXAM_TYPE_LR];

            $activeCount = $test->questions->filter(fn ($q) => strtoupper((string) $q->status) === Question::STATUS_ACTIVE)->count();
            $targetCount = (int) ($definition['total_questions'] ?? 200);

            $presentPartCodes = $test->questions
                ->map(fn ($q) => strtoupper((string) ($q->section?->code ?? '')))
                ->filter()
                ->unique()
                ->values()
                ->all();

            $partsSummary = ! empty($presentPartCodes)
                ? (count($presentPartCodes) > 1 ? min($presentPartCodes).'–'.max($presentPartCodes) : $presentPartCodes[0])
                : 'Chưa có câu hỏi';

            $cardData = [
                'id' => $test->test_form_id,
                'title' => $test->title,
                'code' => $test->test_code,
                'exam_type' => $examType,
                'type_name' => $definition['name'],
                'duration' => (int) ($definition['total_time'] ?? 120),
                'questions_count' => $activeCount,
                'target_questions' => $targetCount,
                'parts_summary' => $partsSummary,
                'attempts_count' => $test->attempts()->count(),
                'created_at' => $test->created_at?->format('d/m/Y') ?? '-',
            ];

            if ($examType === 'PLACEMENT_TEST') {
                $placementTests[] = $cardData;
            } elseif ($examType === 'MINI_TEST') {
                $miniTests[] = $cardData;
            } elseif (in_array($examType, [TestForm::EXAM_TYPE_LR, TestForm::EXAM_TYPE_LISTENING, TestForm::EXAM_TYPE_READING], true)) {
                $lrTests[] = $cardData;
            } else {
                $swTests[] = $cardData;
            }
        }

        $availableAttempts = 5;
        if (auth()->check()) {
            $availableAttempts = auth()->user()->energy ?? 5;
        }

        return view('pages.thi-thu', compact('placementTests', 'miniTests', 'lrTests', 'swTests', 'availableAttempts'));
    }

    /**
     * BƯỚC 2: Trang giới thiệu đề thi thực tế và chọn 3 hình thức thi
     */
    public function intro(int $id): View|RedirectResponse
    {
        $test = TestForm::query()
            ->with([
                'blueprint',
                'questions' => fn ($q) => $q->orderBy('test_form_question.sequence_no')
                    ->with(['section', 'questionSet', 'options']),
            ])
            ->findOrFail($id);

        if (! $this->testFormService->isPublicForMockTest($test)) {
            return redirect()->route('thi-thu')
                ->with('error', 'Đề thi này chưa đạt tiêu chuẩn hoặc chưa được Admin duyệt xuất bản.');
        }

        $examType = (string) ($test->blueprint?->exam_type ?? TestForm::EXAM_TYPE_LR);
        $definition = ExamSampleDataService::BLUEPRINTS[$examType] ?? ExamSampleDataService::BLUEPRINTS[TestForm::EXAM_TYPE_LR];

        // Đếm câu hỏi theo mã Part thực tế có trong đề
        $questionCountsByPart = [];
        foreach ($test->questions as $q) {
            $code = strtoupper((string) ($q->section?->code ?? ''));
            if ($code !== '' && strtoupper((string) $q->status) === Question::STATUS_ACTIVE) {
                $questionCountsByPart[$code] = ($questionCountsByPart[$code] ?? 0) + 1;
            }
        }

        // Tạo danh sách cấu trúc các Part cho đề
        $parts = [];
        $totalQuestionsInTest = 0;
        $listeningQuestions = 0;
        $readingQuestions = 0;
        $speakingQuestions = 0;
        $writingQuestions = 0;
        $listeningPartsCount = 0;
        $readingPartsCount = 0;
        $speakingPartsCount = 0;
        $writingPartsCount = 0;

        foreach ($definition['skills'] as $skillKey => $skill) {
            foreach ($skill['parts'] as $p) {
                $code = strtoupper((string) $p['code']);
                $actualCount = $questionCountsByPart[$code] ?? 0;
                $totalQuestionsInTest += $actualCount;

                $skillCode = $skill['skill_code'] ?? 'LC';
                if (str_starts_with($code, 'SPK_')) {
                    $speakingQuestions += $actualCount;
                    if ($actualCount > 0) {
                        $speakingPartsCount++;
                    }
                } elseif (str_starts_with($code, 'WRITING_')) {
                    $writingQuestions += $actualCount;
                    if ($actualCount > 0) {
                        $writingPartsCount++;
                    }
                } elseif ($skillCode === 'LC' || in_array($code, ['PART1', 'PART2', 'PART3', 'PART4'], true)) {
                    $listeningQuestions += $actualCount;
                    if ($actualCount > 0) {
                        $listeningPartsCount++;
                    }
                } else {
                    $readingQuestions += $actualCount;
                    if ($actualCount > 0) {
                        $readingPartsCount++;
                    }
                }

                $parts[] = [
                    'code' => $code,
                    'part_number' => $p['part_number'] ?? null,
                    'name' => $p['name'] ?? $code,
                    'description' => $p['description'] ?? '',
                    'target_count' => (int) ($p['target_count'] ?? 0),
                    'actual_count' => $actualCount,
                    'time_minutes' => self::PART_MINUTES[$code] ?? 15,
                    'has_questions' => $actualCount > 0,
                    'skill_code' => $skillCode,
                    'skill_name' => $skill['name'] ?? '',
                ];
            }
        }

        // Lịch sử thi của user đối với đề này
        $userId = auth()->id() ?? 0;

        // Lấy lượt thi gần nhất của user đối với đề này để xử lý các lượt bỏ dở trước khi hiển thị lịch sử
        $latestAttempt = TestAttempt::query()
            ->where('test_form_id', $id)
            ->where('user_id', $userId)
            ->latest('started_at')
            ->first();

        // Đánh dấu ABANDONED (không đánh COMPLETED giả) cho các lượt thi cũ bị bỏ quên hoặc quá hạn
        TestAttempt::query()
            ->where('test_form_id', $id)
            ->where('user_id', $userId)
            ->where('status', TestAttempt::STATUS_IN_PROGRESS)
            ->where(function ($q) use ($latestAttempt, $definition): void {
                $totalMinutes = (int) ($definition['total_time'] ?? 120);
                if ($latestAttempt && $latestAttempt->status === TestAttempt::STATUS_COMPLETED) {
                    $q->where('started_at', '<=', $latestAttempt->started_at);
                } else {
                    $q->where('started_at', '<', now()->subMinutes($totalMinutes + 30));
                }
            })
            ->update([
                'status' => TestAttempt::STATUS_ABANDONED,
                'ended_at' => now(),
            ]);

        // Chỉ hiển thị "Tiếp tục làm bài" nếu lượt thi mới nhất của user ĐANG LÀM DỞ và CHƯA hết hạn
        $inProgressAttempt = null;
        if ($latestAttempt && $latestAttempt->status === TestAttempt::STATUS_IN_PROGRESS) {
            $totalMinutes = (int) ($definition['total_time'] ?? 120);
            $isExpired = $latestAttempt->started_at && now()->diffInMinutes($latestAttempt->started_at) > ($totalMinutes + 30);
            if (! $isExpired) {
                $inProgressAttempt = $latestAttempt;
            } else {
                $latestAttempt->update([
                    'status' => TestAttempt::STATUS_ABANDONED,
                    'ended_at' => now(),
                ]);
            }
        }

        $historyRows = TestAttempt::query()
            ->where('test_form_id', $id)
            ->where('user_id', $userId)
            ->with('scoreResult')
            ->orderByDesc('started_at')
            ->take(10)
            ->get();

        $examHistory = [];
        foreach ($historyRows as $attempt) {
            $statusLabel = match ($attempt->status) {
                TestAttempt::STATUS_COMPLETED => 'Đã hoàn thành',
                TestAttempt::STATUS_ABANDONED => 'Đã hủy',
                default => 'Đang làm',
            };

            $scoreDisplay = $attempt->status === TestAttempt::STATUS_ABANDONED ? 'Đã bỏ dở' : 'Chưa hoàn thành';
            if ($attempt->scoreResult && $attempt->status === TestAttempt::STATUS_COMPLETED) {
                $scoreDisplay = (int) $attempt->scoreResult->total_score.' điểm';
            }

            if ($attempt->ended_at && $attempt->started_at) {
                $totalSec = max(0, $attempt->started_at->diffInSeconds($attempt->ended_at));
                $h = (int) floor($totalSec / 3600);
                $m = (int) floor(($totalSec % 3600) / 60);
                $durationDisplay = sprintf('%02d:%02d', $h, $m);
            } else {
                $durationDisplay = $attempt->status === TestAttempt::STATUS_ABANDONED ? '-' : 'Đang làm';
            }

            $examHistory[] = [
                'id' => $attempt->attempt_id,
                'date' => $attempt->started_at?->format('d/m/Y H:i') ?? '-',
                'mode' => $attempt->session_type === 'FULL_TEST' ? 'Full Test' : 'Luyện từng phần',
                'duration' => $durationDisplay,
                'score' => $scoreDisplay,
                'status' => $statusLabel,
            ];
        }

        $highestScore = ScoreResult::query()
            ->whereHas('attempt', fn ($q) => $q->where('test_form_id', $id)->where('user_id', $userId))
            ->max('total_score');

        return view('pages.thi-thu-gioi-thieu-de', [
            'test' => $test,
            'examType' => $examType,
            'definition' => $definition,
            'parts' => $parts,
            'totalQuestionsInTest' => $totalQuestionsInTest,
            'totalDuration' => (int) ($definition['total_time'] ?? 120),
            'listeningQuestions' => $listeningQuestions,
            'readingQuestions' => $readingQuestions,
            'speakingQuestions' => $speakingQuestions,
            'writingQuestions' => $writingQuestions,
            'listeningPartsCount' => $listeningPartsCount,
            'readingPartsCount' => $readingPartsCount,
            'speakingPartsCount' => $speakingPartsCount,
            'writingPartsCount' => $writingPartsCount,
            'examHistory' => $examHistory,
            'highestScore' => $highestScore !== null ? (int) $highestScore : null,
            'inProgressAttempt' => $inProgressAttempt,
        ]);
    }

    /**
     * BƯỚC 3: Xử lý bắt đầu thi (Hỗ trợ 3 hình thức: Full Test, Luyện kỹ năng, Luyện riêng từng Part)
     */
    public function start(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'exam_mode' => 'required|in:fulltest,skill,selected_parts',
            'selected_skill' => 'nullable|in:listening,reading,speaking,writing',
            'exam_parts' => 'nullable|array',
            'exam_parts.*' => 'string',
        ]);

        $test = TestForm::query()
            ->with(['blueprint', 'questions.section', 'questions.questionSet', 'questions.options'])
            ->findOrFail($id);

        if (! $this->testFormService->isPublicForMockTest($test)) {
            return redirect()->route('thi-thu')
                ->with('error', 'Đề thi này chưa đạt tiêu chuẩn hoặc chưa được Admin duyệt xuất bản.');
        }

        $examMode = $validated['exam_mode'];
        $selectedSkill = $validated['selected_skill'] ?? null;
        $selectedParts = array_map('strtoupper', (array) ($validated['exam_parts'] ?? []));

        $questionQuery = $test->questions()
            ->where('questions.status', Question::STATUS_ACTIVE)
            ->with(['section']);

        $durationMinutes = 120;
        $sessionType = TestAttempt::SESSION_TYPE_FULL_TEST;

        if ($examMode === 'skill') {
            $sessionType = TestAttempt::SESSION_TYPE_PARTIAL;
            if ($selectedSkill === 'listening') {
                $questionQuery->whereHas('section', fn ($q) => $q->whereIn('code', ['PART1', 'PART2', 'PART3', 'PART4']));
                $durationMinutes = 45;
            } elseif ($selectedSkill === 'reading') {
                $questionQuery->whereHas('section', fn ($q) => $q->whereIn('code', ['PART5', 'PART6', 'PART7']));
                $durationMinutes = 75;
            } elseif ($selectedSkill === 'speaking') {
                $questionQuery->whereHas('section', fn ($q) => $q->where('code', 'like', 'SPK_%'));
                $durationMinutes = 20;
            } elseif ($selectedSkill === 'writing') {
                $questionQuery->whereHas('section', fn ($q) => $q->where('code', 'like', 'WRITING_%'));
                $durationMinutes = 60;
            }
        } elseif ($examMode === 'selected_parts') {
            $sessionType = TestAttempt::SESSION_TYPE_PARTIAL;
            if (empty($selectedParts)) {
                return back()->with('error', 'Vui lòng chọn ít nhất một phần thi (Part) để bắt đầu.');
            }

            $questionQuery->whereHas('section', fn ($q) => $q->whereIn('code', $selectedParts));

            $durationMinutes = 0;
            foreach ($selectedParts as $partCode) {
                $durationMinutes += self::PART_MINUTES[$partCode] ?? 15;
            }
            if ($durationMinutes <= 0) {
                $durationMinutes = 30;
            }
        } else {
            // Full Test
            $examType = (string) ($test->blueprint?->exam_type ?? TestForm::EXAM_TYPE_LR);
            $definition = ExamSampleDataService::BLUEPRINTS[$examType] ?? ExamSampleDataService::BLUEPRINTS[TestForm::EXAM_TYPE_LR];
            $durationMinutes = (int) ($definition['total_time'] ?? 120);
        }

        $rawQuestions = $questionQuery->get();

        if ($rawQuestions->isEmpty()) {
            return back()->with('error', 'Phần thi bạn chọn hiện chưa có câu hỏi nào trong đề. Vui lòng chọn phần khác.');
        }

        // Sắp xếp câu hỏi tuyệt đối theo trình tự chuẩn ETS:
        // PART1 -> PART2 -> PART3 -> PART4 -> PART5 -> PART6 -> PART7 -> SPK_* -> WRITING_*
        $etsOrder = [
            'PART1' => 1, 'PART2' => 2, 'PART3' => 3, 'PART4' => 4,
            'PART5' => 5, 'PART6' => 6, 'PART7' => 7,
            'SPK_T1' => 8, 'SPK_T2' => 9, 'SPK_T3' => 10, 'SPK_T4' => 11, 'SPK_T5' => 12,
            'WRITING_T1' => 13, 'WRITING_T2' => 14, 'WRITING_T3' => 15,
        ];

        $sortedQuestions = $rawQuestions->sort(function ($a, $b) use ($etsOrder) {
            $secA = strtoupper((string) ($a->section?->code ?? 'PART5'));
            $secB = strtoupper((string) ($b->section?->code ?? 'PART5'));
            $orderA = $etsOrder[$secA] ?? 99;
            $orderB = $etsOrder[$secB] ?? 99;
            if ($orderA !== $orderB) {
                return $orderA <=> $orderB;
            }

            return ($a->pivot->sequence_no ?? $a->sequence_no ?? 0) <=> ($b->pivot->sequence_no ?? $b->sequence_no ?? 0);
        })->values();

        // Bắt buộc đăng nhập trước khi bắt đầu làm bài thi thử
        if (! auth()->check()) {
            return redirect()->route('login')
                ->with('error', 'Vui lòng đăng nhập để bắt đầu làm bài thi thử.');
        }

        // Trừ 1 lượt thi nếu user có tài khoản
        $userId = auth()->id();
        $user = User::query()->find($userId);
        if ($user && isset($user->energy) && $user->energy <= 0) {
            return back()->with('error', 'Bạn đã hết lượt thi khả dụng. Hãy hoàn thành Flashcard từ vựng để nhận thêm lượt.');
        }
        if ($user && isset($user->energy)) {
            $user->decrement('energy', 1);
        }

        // Chuyển các lượt thi cũ còn đang dở của user với đề này sang ABANDONED trước khi bắt đầu lượt mới
        TestAttempt::query()
            ->where('user_id', $userId)
            ->where('test_form_id', $test->test_form_id)
            ->where('status', TestAttempt::STATUS_IN_PROGRESS)
            ->update([
                'status' => TestAttempt::STATUS_ABANDONED,
                'ended_at' => now(),
            ]);

        // Khởi tạo bản ghi Attempt ở trạng thái IN_PROGRESS (không chèn sẵn các dòng NULL vào attempt_response để tránh rác CSDL)
        $attempt = TestAttempt::query()->create([
            'user_id' => $userId,
            'test_form_id' => $test->test_form_id,
            'session_type' => $sessionType,
            'started_at' => now(),
            'status' => 'IN_PROGRESS',
        ]);

        $sortedQuestionIds = $sortedQuestions->pluck('question_id')->all();

        // Lưu danh sách câu hỏi theo thứ tự và thời lượng vào session
        session([
            "attempt_{$attempt->attempt_id}_question_ids" => $sortedQuestionIds,
            "attempt_{$attempt->attempt_id}_duration" => $durationMinutes,
        ]);

        return redirect()->route('thi-thu.giao-dien-thi', $attempt->attempt_id);
    }

    /**
     * Xác thực quyền sở hữu lượt thi để chống lỗ hổng IDOR (US07_71, US07_82, US07_84).
     */
    private function authorizeAttemptOwner(TestAttempt $attempt): void
    {
        $userId = auth()->id();
        if (! $userId || (int) $attempt->user_id !== (int) $userId) {
            abort(403, 'Bạn không có quyền truy cập bài thi của học viên khác.');
        }
    }

    /**
     * BƯỚC 4: Kết nối giao diện làm bài thi chuẩn cấu trúc TOEIC & Clustered Items
     */
    public function exam(int $attemptId): View|RedirectResponse
    {
        if ($attemptId <= 0) {
            abort(403, 'Mã lượt thi không hợp lệ.');
        }

        $attempt = TestAttempt::query()
            ->with([
                'testForm.blueprint',
                'responses' => fn ($q) => $q->orderBy('sequence_no')
                    ->with([
                        'question.options',
                        'question.questionSet',
                        'question.section.skill',
                        'question.questionType',
                    ]),
            ])
            ->findOrFail($attemptId);

        $this->authorizeAttemptOwner($attempt);

        if ($attempt->status === TestAttempt::STATUS_COMPLETED) {
            return redirect()->route('thi-thu.ket-qua', $attemptId);
        }

        if ($attempt->status === TestAttempt::STATUS_ABANDONED) {
            return redirect()->route('thi-thu')
                ->with('error', 'Lượt thi này đã bị hủy do bạn đã bắt đầu lượt thi mới hoặc hết thời gian làm bài.');
        }

        $durationMinutes = (int) session("attempt_{$attemptId}_duration", 120);
        $startedAt = $attempt->started_at ?? now();
        $elapsedSeconds = (int) floor(max(0, $startedAt->diffInSeconds(now(), false)));
        $totalSeconds = max(1, $durationMinutes) * 60;
        $remainingSeconds = (int) max(0, $totalSeconds - $elapsedSeconds);

        // Chuẩn hóa danh sách câu hỏi: ưu tiên đủ danh sách câu hỏi từ session (kèm dữ liệu đã lưu từng câu),
        // fallback về responses đã lưu trong DB hoặc toàn bộ đề test_form.
        $questionItems = collect();
        $responsesByQuestionId = $attempt->responses->keyBy('question_id');
        $sessionQuestionIds = session("attempt_{$attemptId}_question_ids");

        if (! empty($sessionQuestionIds) && is_array($sessionQuestionIds)) {
            $rawQuestions = Question::query()
                ->whereIn('question_id', $sessionQuestionIds)
                ->with([
                    'options',
                    'questionSet',
                    'section.skill',
                    'questionType',
                ])
                ->get()
                ->keyBy('question_id');

            $seq = 1;
            foreach ($sessionQuestionIds as $qId) {
                $qId = (int) $qId;
                if (isset($rawQuestions[$qId])) {
                    $savedResp = $responsesByQuestionId->get($qId);
                    $decodedFb = $savedResp ? json_decode((string) $savedResp->feedback, true) : null;
                    $savedSpeakingMeta = (is_array($decodedFb) && isset($decodedFb['meta']) && is_array($decodedFb['meta']))
                        ? $decodedFb['meta']
                        : null;

                    $questionItems->push([
                        'question' => $rawQuestions[$qId],
                        'sequence_no' => $seq++,
                        'saved_answer' => $savedResp?->text_response,
                        'saved_media_url' => $savedResp?->media_url,
                        'saved_speaking_meta' => $savedSpeakingMeta,
                    ]);
                }
            }
        } elseif ($attempt->responses->isNotEmpty()) {
            foreach ($attempt->responses as $resp) {
                if ($resp->question) {
                    $decodedFb = json_decode((string) $resp->feedback, true);
                    $savedSpeakingMeta = (is_array($decodedFb) && isset($decodedFb['meta']) && is_array($decodedFb['meta']))
                        ? $decodedFb['meta']
                        : null;

                    $questionItems->push([
                        'question' => $resp->question,
                        'sequence_no' => (int) $resp->sequence_no,
                        'saved_answer' => $resp->text_response,
                        'saved_media_url' => $resp->media_url,
                        'saved_speaking_meta' => $savedSpeakingMeta,
                    ]);
                }
            }
        } elseif ($attempt->test_form_id && $attempt->testForm) {
            $etsOrder = [
                'PART1' => 1, 'PART2' => 2, 'PART3' => 3, 'PART4' => 4,
                'PART5' => 5, 'PART6' => 6, 'PART7' => 7,
                'SPK_T1' => 8, 'SPK_T2' => 9, 'SPK_T3' => 10, 'SPK_T4' => 11, 'SPK_T5' => 12,
                'WRITING_T1' => 13, 'WRITING_T2' => 14, 'WRITING_T3' => 15,
            ];

            $rawQuestions = $attempt->testForm->questions()
                ->where('questions.status', Question::STATUS_ACTIVE)
                ->with([
                    'options',
                    'questionSet',
                    'section.skill',
                    'questionType',
                ])
                ->orderBy('test_form_question.sequence_no')
                ->get()
                ->sort(function ($a, $b) use ($etsOrder) {
                    $secA = strtoupper((string) ($a->section?->code ?? 'PART5'));
                    $secB = strtoupper((string) ($b->section?->code ?? 'PART5'));
                    $orderA = $etsOrder[$secA] ?? 99;
                    $orderB = $etsOrder[$secB] ?? 99;
                    if ($orderA !== $orderB) {
                        return $orderA <=> $orderB;
                    }

                    return ($a->pivot->sequence_no ?? $a->sequence_no ?? 0) <=> ($b->pivot->sequence_no ?? $b->sequence_no ?? 0);
                })
                ->values();

            $seq = 1;
            foreach ($rawQuestions as $q) {
                $questionItems->push([
                    'question' => $q,
                    'sequence_no' => $seq++,
                    'saved_answer' => null,
                    'saved_media_url' => null,
                    'saved_speaking_meta' => null,
                ]);
            }
        }

        // Đếm tổng số câu theo từng Part trong bài thi này
        $partTotals = [];
        foreach ($questionItems as $item) {
            $code = strtoupper((string) ($item['question']?->section?->code ?? 'PART5'));
            $partTotals[$code] = ($partTotals[$code] ?? 0) + 1;
        }

        // BƯỚC QUAN TRỌNG: Gom nhóm các câu hỏi theo cụm (Clusters)
        // - Part 1, 2, 5: Mỗi câu là 1 cụm độc lập (is_group = false)
        // - Part 3, 4, 6, 7: Nhóm các câu liên tiếp dùng chung đoạn văn/bài nói
        $clusters = [];
        $currentCluster = null;
        $partCurrentCounts = [];
        $flatQuestions = [];

        foreach ($questionItems as $item) {
            $q = $item['question'];
            $seqNo = $item['sequence_no'];
            $savedAnswer = $item['saved_answer'];
            $savedMediaUrl = $item['saved_media_url'] ?? null;
            $savedSpeakingMeta = $item['saved_speaking_meta'] ?? null;
            if (! $q) {
                continue;
            }

            $secCode = strtoupper((string) ($q->section?->code ?? 'PART5'));
            $skillCode = strtoupper((string) ($q->section?->skill?->code ?? 'RC'));
            $partCurrentCounts[$secCode] = ($partCurrentCounts[$secCode] ?? 0) + 1;
            $partQNum = $partCurrentCounts[$secCode];
            $totalInThisPart = $partTotals[$secCode] ?? 1;

            $isSpeaking = str_starts_with($secCode, 'SPK_');
            $isWriting = str_starts_with($secCode, 'WRITING_');
            $isListening = $skillCode === 'LC' || in_array($secCode, ['PART1', 'PART2', 'PART3', 'PART4'], true);
            $isReading = $skillCode === 'RC' || in_array($secCode, ['PART5', 'PART6', 'PART7'], true);
            $isGroupable = in_array($secCode, ['PART3', 'PART4', 'PART6', 'PART7'], true);

            // BẢO MẬT & ĐÚNG ĐỊNH DẠNG:
            // 1. Không gửi `is_correct` xuống Client
            // 2. Part 2 chỉ có 3 đáp án: A, B, C (Loại bỏ đáp án D nếu có)
            $safeOptions = $q->options
                ->filter(function ($opt) use ($secCode) {
                    if ($secCode === 'PART2') {
                        return in_array(strtoupper(trim((string) $opt->label)), ['A', 'B', 'C'], true);
                    }

                    return true;
                })
                ->map(fn ($opt): array => [
                    'option_id' => $opt->option_id,
                    'label' => $opt->label,
                    'content' => $opt->content,
                ])
                ->values()
                ->all();

            $mediaUrl = $q->questionSet?->resolved_media_url ?? ($q->media_url ?? null ? asset(ltrim($q->media_url, '/')) : null);
            $audioUrl = $q->questionSet?->resolved_audio_url ?? ($q->audio_url ?? null ? asset(ltrim($q->audio_url, '/')) : null);

            $setTitle = trim((string) ($q->questionSet?->title ?? ''));
            $stimulusText = QuestionSet::resolveHtmlMediaUrls($q->questionSet?->stimulus_text);
            $rawTranscript = trim((string) ($q->questionSet?->transcript ?? ''));
            $transcript = $rawTranscript !== '' ? $rawTranscript : null;

            // Xác định khoá nhóm
            if ($isGroupable && $setTitle !== '') {
                $clusterKey = $secCode.'_'.md5($setTitle);
            } elseif ($isGroupable && $q->question_set_id) {
                $clusterKey = $secCode.'_qs_'.$q->question_set_id;
            } else {
                $clusterKey = 'single_'.$seqNo;
            }

            $questionItem = [
                'question_id' => $q->question_id,
                'sequence_no' => (int) $seqNo,
                'part_q_num' => $partQNum,
                'content' => $q->content,
                'options' => $safeOptions,
                'saved_answer' => $savedAnswer,
                'saved_media_url' => $savedMediaUrl,
                'is_speaking' => $isSpeaking,
                'is_writing' => $isWriting,
                'transcript' => $transcript,
            ];

            if ($currentCluster && $currentCluster['key'] === $clusterKey) {
                $currentCluster['questions'][] = $questionItem;
                $currentCluster['end_seq'] = (int) $seqNo;
                $currentCluster['end_part_num'] = $partQNum;
                if (empty($currentCluster['transcript']) && $transcript !== null) {
                    $currentCluster['transcript'] = $transcript;
                }
            } else {
                if ($currentCluster) {
                    $clusters[] = $currentCluster;
                }
                $currentCluster = [
                    'key' => $clusterKey,
                    'cluster_index' => count($clusters),
                    'section_code' => $secCode,
                    'section_name' => $q->section?->name ?? $secCode,
                    'is_group' => $isGroupable,
                    'is_listening' => $isListening,
                    'is_reading' => $isReading,
                    'is_speaking' => $isSpeaking,
                    'is_writing' => $isWriting,
                    'start_seq' => (int) $seqNo,
                    'end_seq' => (int) $seqNo,
                    'start_part_num' => $partQNum,
                    'end_part_num' => $partQNum,
                    'total_part_questions' => $totalInThisPart,
                    'title' => $setTitle,
                    'stimulus_text' => $stimulusText,
                    'transcript' => $transcript,
                    'audio_url' => $audioUrl,
                    'media_url' => $mediaUrl,
                    'questions' => [$questionItem],
                ];
            }

            $flatQuestions[] = [
                'question_id' => $q->question_id,
                'sequence_no' => (int) $seqNo,
                'section_code' => $secCode,
                'cluster_index' => count($clusters),
                'saved_answer' => $savedAnswer,
                'saved_media_url' => $savedMediaUrl,
                'saved_speaking_meta' => $savedSpeakingMeta,
            ];
        }

        if ($currentCluster) {
            $clusters[] = $currentCluster;
        }

        // Hoàn thiện thông tin nhãn hiển thị cho từng cụm
        foreach ($clusters as $idx => &$cluster) {
            $cluster['cluster_index'] = $idx;
            $startSeq = $cluster['start_seq'];
            $endSeq = $cluster['end_seq'];
            $startP = $cluster['start_part_num'];
            $endP = $cluster['end_part_num'];
            $totP = $cluster['total_part_questions'];

            if ($startSeq === $endSeq) {
                $cluster['display_label'] = "Câu {$startSeq}";
                $cluster['badge_label'] = "Q {$startP}/{$totP}";
            } else {
                $cluster['display_label'] = "Câu {$startSeq}–{$endSeq}";
                $cluster['badge_label'] = "Q {$startP}-{$endP}/{$totP}";
            }
        }
        unset($cluster);

        // Cập nhật đúng `cluster_index` cho `flatQuestions`
        $seqToClusterMap = [];
        foreach ($clusters as $cIdx => $c) {
            foreach ($c['questions'] as $qItem) {
                $seqToClusterMap[$qItem['sequence_no']] = $cIdx;
            }
        }
        foreach ($flatQuestions as &$fq) {
            $fq['cluster_index'] = $seqToClusterMap[$fq['sequence_no']] ?? 0;
        }
        unset($fq);

        $testForm = $attempt->testForm ?? (object) [
            'test_form_id' => 0,
            'title' => session("attempt_{$attemptId}_title", 'Đề thi TOEIC Ngẫu nhiên'),
            'test_code' => 'DYNAMIC',
        ];

        $resolvedPartDirections = self::PART_DIRECTIONS;
        $examSections = ExamSection::query()->get();
        foreach ($examSections as $section) {
            $secCode = strtoupper((string) $section->code);
            if ($secCode === '') {
                continue;
            }
            $baseDir = $resolvedPartDirections[$secCode] ?? [
                'title' => strtoupper((string) ($section->name ?: $secCode)),
                'text' => 'Directions: Answer the questions according to the instructions.',
            ];
            $dbText = trim((string) ($section->directions_text ?? ''));
            $safeText = $this->resolveSafePartDirectionText($secCode, $dbText, (string) $baseDir['text']);
            $resolvedPartDirections[$secCode] = [
                'title' => $baseDir['title'],
                'text' => $safeText,
                'audio_url' => $section->resolved_directions_audio_url,
            ];
        }
        foreach ($resolvedPartDirections as $secCode => $dirItem) {
            if (! array_key_exists('audio_url', $dirItem)) {
                $resolvedPartDirections[$secCode]['audio_url'] = null;
            }
        }

        return view('pages.thi-thu-giao-dien-thi', [
            'attempt' => $attempt,
            'test' => $testForm,
            'clustersPayload' => $clusters,
            'flatQuestions' => $flatQuestions,
            'partDirections' => $resolvedPartDirections,
            'totalQuestions' => count($flatQuestions),
            'remainingSeconds' => $remainingSeconds,
            'durationMinutes' => $durationMinutes,
            'initialViolationCount' => (int) session("attempt_{$attemptId}_violations", 0),
        ]);
    }

    /**
     * Lưu số lần vi phạm Anti-cheat vào session phía server để không bị reset khi thí sinh F5 (US07_74).
     */
    public function recordViolation(Request $request, int $attemptId): JsonResponse
    {
        if ($attemptId <= 0) {
            abort(403, 'Mã lượt thi không hợp lệ.');
        }

        $attempt = TestAttempt::query()->findOrFail($attemptId);
        $this->authorizeAttemptOwner($attempt);

        $sessionKey = "attempt_{$attemptId}_violations";
        $current = (int) session($sessionKey, 0);
        $requestedCount = (int) $request->input('count', $current + 1);
        $nextCount = min(3, max($current + 1, $requestedCount));

        session([$sessionKey => $nextCount]);

        return response()->json([
            'success' => true,
            'violation_count' => $nextCount,
            'max_violations' => 3,
        ]);
    }

    /**
     * BƯỚC 4b: Tải tệp ghi âm Speaking lên máy chủ ngay trong lúc thi để lưu chắc chắn & phục vụ chấm điểm AI.
     */
    public function uploadSpeakingRecording(Request $request, int $attemptId): JsonResponse
    {
        if ($attemptId <= 0) {
            abort(403, 'Mã lượt thi không hợp lệ.');
        }

        $attempt = TestAttempt::query()->findOrFail($attemptId);
        $this->authorizeAttemptOwner($attempt);

        if ($attempt->status === TestAttempt::STATUS_COMPLETED) {
            return response()->json([
                'success' => false,
                'message' => 'Bài thi đã kết thúc nên không thể ghi âm bổ sung.',
            ], 422);
        }

        $validated = $request->validate([
            'question_id' => 'required|integer|exists:questions,question_id',
            'audio' => 'required|file|max:20480',
            'transcription' => 'nullable|string|max:4000',
            'duration_seconds' => 'nullable|numeric|min:0|max:300',
            'speech_seconds' => 'nullable|numeric|min:0|max:300',
            'peak_volume' => 'nullable|numeric|min:0|max:1',
            'has_speech' => 'nullable|boolean',
        ]);

        $questionId = (int) $validated['question_id'];
        $question = Question::query()->with('section')->findOrFail($questionId);
        $normPart = $this->speakingGradingService->normalizePartCode($question->section?->code);
        $spec = $this->speakingGradingService->specFor($normPart);

        $file = $request->file('audio');
        $storedPath = $file->store('mock_speaking_records', 'public');
        $audioUrl = Storage::url($storedPath);

        $meta = [
            'duration_seconds' => isset($validated['duration_seconds']) ? (float) $validated['duration_seconds'] : null,
            'speech_seconds' => isset($validated['speech_seconds']) ? (float) $validated['speech_seconds'] : null,
            'peak_volume' => isset($validated['peak_volume']) ? (float) $validated['peak_volume'] : null,
            'has_speech' => $request->has('has_speech') ? filter_var($request->input('has_speech'), FILTER_VALIDATE_BOOLEAN) : null,
            'transcription' => trim((string) ($validated['transcription'] ?? '')),
        ];

        $questionIds = session("attempt_{$attemptId}_question_ids", []);
        $seqIndex = is_array($questionIds) ? array_search($questionId, array_map('intval', $questionIds), true) : false;
        $seqNo = $seqIndex !== false ? ($seqIndex + 1) : ((int) DB::table('attempt_response')->where('attempt_id', $attemptId)->max('sequence_no') + 1);

        DB::table('attempt_response')->updateOrInsert(
            [
                'attempt_id' => $attempt->attempt_id,
                'question_id' => $questionId,
            ],
            [
                'sequence_no' => $seqNo,
                'media_url' => $audioUrl,
                'feedback' => json_encode([
                    'source' => 'mock-speaking-ai-pending',
                    'part_code' => $normPart,
                    'part_title' => $spec['title'],
                    'ets_max' => $spec['ets_max'],
                    'meta' => $meta,
                ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ]
        );

        return response()->json([
            'success' => true,
            'audio_url' => $audioUrl,
            'meta' => $meta,
        ]);
    }

    /**
     * Làm mới CSRF token / giữ phiên làm việc khi thí sinh thi Full Test 120 phút (US07_65).
     */
    public function refreshCsrf(): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'csrf_token' => csrf_token(),
        ]);
    }

    /**
     * Xác định thời lượng làm bài cho phép (phút) của lượt thi để đối chiếu phía server.
     */
    private function resolveAttemptDurationMinutes(TestAttempt $attempt): int
    {
        $sessionDuration = session("attempt_{$attempt->attempt_id}_duration");
        if (is_numeric($sessionDuration) && (int) $sessionDuration > 0) {
            return (int) $sessionDuration;
        }

        if ($attempt->session_type === TestAttempt::SESSION_TYPE_MINI_TEST) {
            return 60;
        }

        if ($attempt->session_type === TestAttempt::SESSION_TYPE_PLACEMENT_TEST) {
            return 45;
        }

        $examType = $attempt->testForm?->blueprint?->exam_type;
        if ($examType && isset(ExamSampleDataService::BLUEPRINTS[$examType]['total_time'])) {
            $blueprintMinutes = (int) ExamSampleDataService::BLUEPRINTS[$examType]['total_time'];
            if ($attempt->session_type === TestAttempt::SESSION_TYPE_FULL_TEST || $attempt->responses->isEmpty()) {
                return $blueprintMinutes;
            }
        }

        if ($attempt->session_type === TestAttempt::SESSION_TYPE_PARTIAL && $attempt->responses->isNotEmpty()) {
            $sum = 0;
            $seenCodes = [];
            foreach ($attempt->responses as $resp) {
                $code = strtoupper((string) ($resp->question?->section?->code ?? ''));
                if ($code !== '' && ! isset($seenCodes[$code])) {
                    $seenCodes[$code] = true;
                    $sum += self::PART_MINUTES[$code] ?? 15;
                }
            }
            if ($sum > 0) {
                return $sum;
            }
        }

        return 120;
    }

    /**
     * BƯỚC 5: Xử lý nộp bài thi và chấm điểm Server-side
     */
    public function submit(Request $request, int $attemptId): RedirectResponse|JsonResponse
    {
        if ($attemptId <= 0) {
            abort(403, 'Mã lượt thi không hợp lệ.');
        }

        $attempt = TestAttempt::query()
            ->with([
                'testForm.blueprint',
                'responses.question.options',
                'responses.question.section.skill',
            ])
            ->findOrFail($attemptId);

        $this->authorizeAttemptOwner($attempt);

        if ($attempt->status === TestAttempt::STATUS_COMPLETED) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'redirect' => route('thi-thu.ket-qua', $attemptId),
                ]);
            }

            return redirect()->route('thi-thu.ket-qua', $attemptId);
        }

        // Đối chiếu thời gian làm bài phía server để chống gian lận tạm dừng đồng hồ JS (US07_60)
        $durationMinutes = $this->resolveAttemptDurationMinutes($attempt);
        $graceSeconds = 120;
        if ($attempt->started_at && $durationMinutes > 0) {
            $elapsedSeconds = (int) floor($attempt->started_at->diffInSeconds(now(), false));
            if ($elapsedSeconds > (($durationMinutes * 60) + $graceSeconds)) {
                $attempt->update([
                    'status' => TestAttempt::STATUS_ABANDONED,
                    'ended_at' => now(),
                ]);

                $expiredMsg = "Bài thi đã vượt quá thời gian cho phép ({$durationMinutes} phút) nên hệ thống từ chối ghi nhận nộp bài (vi phạm quá giờ).";
                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json([
                        'success' => false,
                        'code' => 'EXAM_TIME_EXPIRED',
                        'message' => $expiredMsg,
                        'redirect' => route('thi-thu'),
                    ], 422);
                }

                return redirect()->route('thi-thu')->with('error', $expiredMsg);
            }
        }

        // Đảm bảo tất cả các câu hỏi của bài thi đều có dòng response trong DB (kể cả câu bỏ trống chưa từng ghi âm/lưu)
        $questionIds = session("attempt_{$attemptId}_question_ids");
        if (empty($questionIds) && $attempt->responses->isEmpty() && $attempt->test_form_id && $attempt->testForm) {
            $questionIds = $attempt->testForm->questions()->pluck('questions.question_id')->all();
        }
        if (! empty($questionIds) && is_array($questionIds)) {
            $existingQIds = $attempt->responses->pluck('question_id')->map(fn ($id): int => (int) $id)->all();
            $existingLookup = array_flip($existingQIds);
            $insertRows = [];
            $seq = 1;

            foreach ($questionIds as $qId) {
                $qId = (int) $qId;
                if (! isset($existingLookup[$qId])) {
                    $insertRows[] = [
                        'attempt_id' => $attempt->attempt_id,
                        'question_id' => $qId,
                        'sequence_no' => $seq,
                    ];
                }
                $seq++;
            }

            if (! empty($insertRows)) {
                DB::table('attempt_response')->insert($insertRows);
                $attempt->load([
                    'responses.question.options',
                    'responses.question.section.skill',
                ]);
            }
        }

        $answers = (array) $request->input('answers', []);
        $writingTexts = (array) $request->input('writing_text', []);
        $speakingMetas = (array) $request->input('speaking_meta', []);

        $correctCount = 0;
        $lcCorrect = 0;
        $rcCorrect = 0;
        $lcTotal = 0;
        $rcTotal = 0;
        $spkScore = 0.0;
        $wrtScore = 0.0;

        DB::transaction(function () use ($attempt, $answers, $writingTexts, $speakingMetas, &$correctCount, &$lcCorrect, &$rcCorrect, &$lcTotal, &$rcTotal, &$spkScore, &$wrtScore): void {
            foreach ($attempt->responses as $response) {
                $q = $response->question;
                if (! $q) {
                    continue;
                }

                $qId = $q->question_id;
                $secCode = strtoupper((string) ($q->section?->code ?? ''));
                $skillCode = strtoupper((string) ($q->section?->skill?->code ?? ''));

                $isSpeaking = str_starts_with($secCode, 'SPK_');
                $isWriting = str_starts_with($secCode, 'WRITING_');

                if ($isWriting) {
                    $text = trim((string) ($writingTexts[$qId] ?? $answers[$qId] ?? ''));
                    $normPart = $this->writingGradingService->normalizePartCode($secCode);
                    $spec = $this->writingGradingService->specFor($normPart);

                    if ($text === '' || ! preg_match('/[^\p{Z}\s]/u', $text)) {
                        $emptyEval = $this->writingGradingService->buildEmptyResponseEvaluation($normPart);
                        $response->update([
                            'text_response' => null,
                            'score' => 0.00,
                            'feedback' => json_encode($emptyEval, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                            'submitted_at' => now(),
                        ]);
                    } else {
                        $response->update([
                            'text_response' => $text,
                            'score' => null,
                            'feedback' => json_encode([
                                'source' => 'mock-writing-ai-pending',
                                'part_code' => $normPart,
                                'part_title' => $spec['title'],
                                'ets_max' => $spec['ets_max'],
                            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                            'submitted_at' => now(),
                        ]);
                    }
                } elseif ($isSpeaking) {
                    $submittedMedia = trim((string) ($answers[$qId] ?? ''));
                    $mediaPath = $submittedMedia !== '' ? $submittedMedia : trim((string) ($response->media_url ?? ''));
                    $normPart = $this->speakingGradingService->normalizePartCode($secCode);
                    $spec = $this->speakingGradingService->specFor($normPart);

                    $existingFb = json_decode((string) $response->feedback, true);
                    $meta = is_array($existingFb['meta'] ?? null) ? $existingFb['meta'] : [];
                    if (isset($speakingMetas[$qId])) {
                        $decodedMeta = is_string($speakingMetas[$qId])
                            ? json_decode($speakingMetas[$qId], true)
                            : (is_array($speakingMetas[$qId]) ? $speakingMetas[$qId] : null);
                        if (is_array($decodedMeta)) {
                            $meta = array_merge($meta, $decodedMeta);
                        }
                    }

                    $hasSpeechFlag = array_key_exists('has_speech', $meta)
                        ? filter_var($meta['has_speech'], FILTER_VALIDATE_BOOLEAN)
                        : null;
                    $clientTr = trim((string) ($meta['transcription'] ?? ''));

                    if ($mediaPath === '') {
                        $emptyEval = $this->speakingGradingService->buildEmptyOrSilenceEvaluation($normPart, 'no_audio');
                        $response->update([
                            'media_url' => null,
                            'score' => 0.00,
                            'feedback' => json_encode($emptyEval, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                            'submitted_at' => now(),
                        ]);
                    } elseif ($clientTr === '' && $hasSpeechFlag === false) {
                        $silenceEval = $this->speakingGradingService->buildEmptyOrSilenceEvaluation($normPart, 'silence');
                        $response->update([
                            'media_url' => $mediaPath,
                            'score' => 0.00,
                            'feedback' => json_encode($silenceEval, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                            'submitted_at' => now(),
                        ]);
                    } else {
                        $response->update([
                            'media_url' => $mediaPath,
                            'score' => null,
                            'feedback' => json_encode([
                                'source' => 'mock-speaking-ai-pending',
                                'part_code' => $normPart,
                                'part_title' => $spec['title'],
                                'ets_max' => $spec['ets_max'],
                                'meta' => $meta,
                            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                            'submitted_at' => now(),
                        ]);
                    }
                } else {
                    $userChoice = trim((string) ($answers[$qId] ?? ''));
                    $correctOption = $q->options->firstWhere('is_correct', true);
                    $correctLabel = strtoupper((string) ($correctOption?->label ?? ''));

                    $isCorrect = (! empty($userChoice) && strtoupper($userChoice) === $correctLabel);
                    $score = $isCorrect ? (float) ($q->points ?? 1.00) : 0.00;

                    $response->update([
                        'text_response' => ! empty($userChoice) ? strtoupper($userChoice) : null,
                        'score' => $score,
                        'submitted_at' => now(),
                    ]);

                    $isListening = ($skillCode === 'LC' || in_array($secCode, ['PART1', 'PART2', 'PART3', 'PART4'], true));
                    if ($isListening) {
                        $lcTotal++;
                    } else {
                        $rcTotal++;
                    }

                    if ($isCorrect) {
                        $correctCount++;
                        if ($isListening) {
                            $lcCorrect++;
                        } else {
                            $rcCorrect++;
                        }
                    }
                }
            }

            // Quy đổi điểm TOEIC theo số câu thực tế từng kỹ năng (thang 5–495, làm tròn bội số của 5)
            $lcScore = ($lcTotal > 0 && $lcCorrect > 0)
                ? (int) max(5, min(495, round((($lcCorrect / $lcTotal) * 495) / 5) * 5))
                : 0;
            $rcScore = ($rcTotal > 0 && $rcCorrect > 0)
                ? (int) max(5, min(495, round((($rcCorrect / $rcTotal) * 495) / 5) * 5))
                : 0;
            $totalScore = $lcScore + $rcScore;
            if ($totalScore <= 0 && $correctCount > 0) {
                $totalScore = $correctCount;
            }

            ScoreResult::query()->updateOrCreate(
                ['attempt_id' => $attempt->attempt_id],
                [
                    'listening_score' => $lcScore,
                    'reading_score' => $rcScore,
                    'speaking_score' => $spkScore,
                    'writing_score' => $wrtScore,
                    'total_score' => $totalScore,
                    'graded_at' => now(),
                ]
            );

            $attempt->update([
                'status' => 'COMPLETED',
                'ended_at' => now(),
                'submitted_at' => now(),
            ]);
        });

        // Kiểm tra đạt mục tiêu sau khi lưu kết quả thi
        $this->notifyGoalAchievement($attemptId);

        session()->forget("attempt_{$attemptId}_violations");

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Đã nộp bài thi thành công.',
                'redirect' => route('thi-thu.ket-qua', $attemptId),
            ]);
        }

        return redirect()->route('thi-thu.ket-qua', $attemptId);
    }

    /**
     * BƯỚC 5b: Chấm điểm AI chuẩn ETS TOEIC Writing (0–200) cho các câu Viết trong bài thi thử.
     */
    public function gradeWriting(Request $request, int $attemptId): JsonResponse
    {
        if ($attemptId <= 0) {
            abort(403, 'Mã lượt thi không hợp lệ.');
        }

        $attempt = TestAttempt::query()
            ->with([
                'scoreResult',
                'responses' => fn ($q) => $q->orderBy('sequence_no')->with([
                    'question.section',
                    'question.questionSet',
                ]),
            ])
            ->findOrFail($attemptId);

        $this->authorizeAttemptOwner($attempt);

        if ($attempt->status !== TestAttempt::STATUS_COMPLETED) {
            return response()->json([
                'success' => false,
                'message' => 'Bài thi chưa được nộp nên chưa thể chấm điểm AI.',
            ], 422);
        }

        $targetResponseId = $request->filled('response_id') ? (int) $request->input('response_id') : null;
        $forceRegrade = (bool) $request->boolean('force', false);

        $writingResponses = $attempt->responses->filter(function ($resp): bool {
            $code = strtoupper((string) ($resp->question?->section?->code ?? ''));

            return str_starts_with($code, 'WRITING_');
        })->values();

        if ($writingResponses->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Bài thi này không có câu hỏi kỹ năng Viết.',
            ], 404);
        }

        $itemsOut = [];
        $errors = [];

        foreach ($writingResponses as $resp) {
            $existing = json_decode((string) $resp->feedback, true);
            $alreadyGraded = is_array($existing) && ($existing['source'] ?? null) === 'mock-writing-ai';

            $shouldGrade = ($targetResponseId === null || (int) $resp->response_id === $targetResponseId)
                && ($forceRegrade || ! $alreadyGraded);

            if ($shouldGrade) {
                $result = $this->writingGradingService->gradeResponse($resp);

                if (($result['success'] ?? false) && isset($result['evaluation'])) {
                    $eval = $result['evaluation'];
                    $resp->update([
                        'score' => (float) $eval['ets_score'],
                        'feedback' => json_encode($eval, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    ]);
                    $itemsOut[] = [
                        'response_id' => (int) $resp->response_id,
                        'status' => 'graded',
                        'evaluation' => $eval,
                    ];
                } else {
                    $errMsg = (string) ($result['message'] ?? 'Chấm điểm AI thất bại. Vui lòng thử lại.');
                    $normPart = $this->writingGradingService->normalizePartCode($resp->question?->section?->code);
                    $spec = $this->writingGradingService->specFor($normPart);

                    if (! $alreadyGraded) {
                        $resp->update([
                            'feedback' => json_encode([
                                'source' => 'mock-writing-ai-error',
                                'part_code' => $normPart,
                                'part_title' => $spec['title'],
                                'ets_max' => $spec['ets_max'],
                                'message' => $errMsg,
                            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                        ]);
                    }

                    $errors[] = $errMsg;
                    $itemsOut[] = [
                        'response_id' => (int) $resp->response_id,
                        'status' => 'failed',
                        'message' => $errMsg,
                    ];
                }
            } elseif ($alreadyGraded) {
                $itemsOut[] = [
                    'response_id' => (int) $resp->response_id,
                    'status' => 'graded',
                    'evaluation' => $existing,
                ];
            }
        }

        // Tính lại điểm tổng Writing thang ETS 0–200 trên toàn bộ các câu Writing của lượt thi
        $attempt->load('responses.question.section', 'scoreResult');
        $etsSummaryItems = [];
        $gradedCount = 0;
        $totalWritingCount = 0;

        foreach ($attempt->responses as $resp) {
            $code = strtoupper((string) ($resp->question?->section?->code ?? ''));
            if (! str_starts_with($code, 'WRITING_')) {
                continue;
            }
            $totalWritingCount++;
            $spec = $this->writingGradingService->specFor($code);
            $decoded = json_decode((string) $resp->feedback, true);
            $isGraded = is_array($decoded) && ($decoded['source'] ?? null) === 'mock-writing-ai';

            if ($isGraded) {
                $gradedCount++;
                $etsSummaryItems[] = [
                    'ets_score' => (int) ($decoded['ets_score'] ?? 0),
                    'ets_max' => (int) ($decoded['ets_max'] ?? $spec['ets_max']),
                ];
            } else {
                $etsSummaryItems[] = [
                    'ets_score' => 0,
                    'ets_max' => $spec['ets_max'],
                ];
            }
        }

        $writingScore200 = $this->writingGradingService->calculateToeicWritingScaleScore($etsSummaryItems);

        if ($gradedCount > 0) {
            $existingScore = $attempt->scoreResult;
            $lcScore = (float) ($existingScore?->listening_score ?? 0);
            $rcScore = (float) ($existingScore?->reading_score ?? 0);
            $spkScore = (float) ($existingScore?->speaking_score ?? 0);
            $totalScore = $lcScore + $rcScore + $spkScore + $writingScore200;

            ScoreResult::query()->updateOrCreate(
                ['attempt_id' => $attempt->attempt_id],
                [
                    'listening_score' => $lcScore,
                    'reading_score' => $rcScore,
                    'speaking_score' => $spkScore,
                    'writing_score' => $writingScore200,
                    'total_score' => $totalScore,
                    'graded_at' => now(),
                ]
            );
        }

        // Kiểm tra mục tiêu sau khi chấm Writing
        if (empty($errors)) {
            $this->notifyGoalAchievement($attemptId);
        }

        return response()->json([
            'success' => empty($errors),
            'message' => empty($errors)
                ? 'Đã chấm điểm TOEIC Writing chuẩn ETS hoàn tất.'
                : $errors[0],
            'writing_score_200' => $writingScore200,
            'graded_count' => $gradedCount,
            'total_writing_count' => $totalWritingCount,
            'items' => $itemsOut,
        ], empty($errors) ? 200 : 502);
    }

    /**
     * BƯỚC 5c: Chấm điểm AI chuẩn ETS TOEIC Speaking (0–200) cho các câu Nói trong bài thi thử.
     */
    public function gradeSpeaking(Request $request, int $attemptId): JsonResponse
    {
        if ($attemptId <= 0) {
            abort(403, 'Mã lượt thi không hợp lệ.');
        }

        $attempt = TestAttempt::query()
            ->with([
                'scoreResult',
                'responses' => fn ($q) => $q->orderBy('sequence_no')->with([
                    'question.section',
                    'question.questionSet',
                ]),
            ])
            ->findOrFail($attemptId);

        $this->authorizeAttemptOwner($attempt);

        if ($attempt->status !== TestAttempt::STATUS_COMPLETED) {
            return response()->json([
                'success' => false,
                'message' => 'Bài thi chưa được nộp nên chưa thể chấm điểm AI.',
            ], 422);
        }

        $targetResponseId = $request->filled('response_id') ? (int) $request->input('response_id') : null;
        $forceRegrade = (bool) $request->boolean('force', false);

        $speakingResponses = $attempt->responses->filter(function ($resp): bool {
            $code = strtoupper((string) ($resp->question?->section?->code ?? ''));

            return str_starts_with($code, 'SPK_');
        })->values();

        if ($speakingResponses->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Bài thi này không có câu hỏi kỹ năng Nói.',
            ], 404);
        }

        $itemsOut = [];
        $errors = [];

        foreach ($speakingResponses as $resp) {
            $existing = json_decode((string) $resp->feedback, true);
            $alreadyGraded = is_array($existing) && ($existing['source'] ?? null) === 'mock-speaking-ai';
            $recordingMeta = is_array($existing['meta'] ?? null) ? $existing['meta'] : [];

            $shouldGrade = ($targetResponseId === null || (int) $resp->response_id === $targetResponseId)
                && ($forceRegrade || ! $alreadyGraded);

            if ($shouldGrade) {
                $result = $this->speakingGradingService->gradeResponse($resp, $recordingMeta);

                if (($result['success'] ?? false) && isset($result['evaluation'])) {
                    $eval = $result['evaluation'];
                    $eval['meta'] = $recordingMeta;
                    $resp->update([
                        'score' => (float) $eval['ets_score'],
                        'feedback' => json_encode($eval, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    ]);
                    $itemsOut[] = [
                        'response_id' => (int) $resp->response_id,
                        'status' => 'graded',
                        'evaluation' => $eval,
                    ];
                } else {
                    $errMsg = (string) ($result['message'] ?? 'Chấm điểm AI thất bại. Vui lòng thử lại.');
                    $normPart = $this->speakingGradingService->normalizePartCode($resp->question?->section?->code);
                    $spec = $this->speakingGradingService->specFor($normPart);

                    if (! $alreadyGraded) {
                        $resp->update([
                            'feedback' => json_encode([
                                'source' => 'mock-speaking-ai-error',
                                'part_code' => $normPart,
                                'part_title' => $spec['title'],
                                'ets_max' => $spec['ets_max'],
                                'meta' => $recordingMeta,
                                'message' => $errMsg,
                            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                        ]);
                    }

                    $errors[] = $errMsg;
                    $itemsOut[] = [
                        'response_id' => (int) $resp->response_id,
                        'status' => 'failed',
                        'message' => $errMsg,
                    ];
                }
            } elseif ($alreadyGraded) {
                $itemsOut[] = [
                    'response_id' => (int) $resp->response_id,
                    'status' => 'graded',
                    'evaluation' => $existing,
                ];
            }
        }

        // Tính lại điểm tổng Speaking thang ETS 0–200 trên toàn bộ các câu Speaking của lượt thi
        $attempt->load('responses.question.section', 'scoreResult');
        $etsSummaryItems = [];
        $gradedCount = 0;
        $totalSpeakingCount = 0;

        foreach ($attempt->responses as $resp) {
            $code = strtoupper((string) ($resp->question?->section?->code ?? ''));
            if (! str_starts_with($code, 'SPK_')) {
                continue;
            }
            $totalSpeakingCount++;
            $spec = $this->speakingGradingService->specFor($code);
            $decoded = json_decode((string) $resp->feedback, true);
            $isGraded = is_array($decoded) && ($decoded['source'] ?? null) === 'mock-speaking-ai';

            if ($isGraded) {
                $gradedCount++;
                $etsSummaryItems[] = [
                    'ets_score' => (int) ($decoded['ets_score'] ?? 0),
                    'ets_max' => (int) ($decoded['ets_max'] ?? $spec['ets_max']),
                ];
            } else {
                $etsSummaryItems[] = [
                    'ets_score' => 0,
                    'ets_max' => $spec['ets_max'],
                ];
            }
        }

        $speakingScore200 = $this->speakingGradingService->calculateToeicSpeakingScaleScore($etsSummaryItems);

        if ($gradedCount > 0) {
            $existingScore = $attempt->scoreResult;
            $lcScore = (float) ($existingScore?->listening_score ?? 0);
            $rcScore = (float) ($existingScore?->reading_score ?? 0);
            $wrtScore = (float) ($existingScore?->writing_score ?? 0);
            $totalScore = $lcScore + $rcScore + $speakingScore200 + $wrtScore;

            ScoreResult::query()->updateOrCreate(
                ['attempt_id' => $attempt->attempt_id],
                [
                    'listening_score' => $lcScore,
                    'reading_score' => $rcScore,
                    'speaking_score' => $speakingScore200,
                    'writing_score' => $wrtScore,
                    'total_score' => $totalScore,
                    'graded_at' => now(),
                ]
            );
        }

        // Kiểm tra mục tiêu sau khi chấm Speaking
        if (empty($errors)) {
            $this->notifyGoalAchievement($attemptId);
        }

        return response()->json([
            'success' => empty($errors),
            'message' => empty($errors)
                ? 'Đã chấm điểm TOEIC Speaking chuẩn ETS hoàn tất.'
                : $errors[0],
            'speaking_score_200' => $speakingScore200,
            'graded_count' => $gradedCount,
            'total_speaking_count' => $totalSpeakingCount,
            'items' => $itemsOut,
        ], empty($errors) ? 200 : 502);
    }

    /**
     * BƯỚC 5 (tiếp): Xem kết quả chi tiết bài thi
     */
    public function result(int $attemptId): View
    {
        if ($attemptId <= 0) {
            abort(403, 'Mã lượt thi không hợp lệ.');
        }

        $attempt = TestAttempt::query()
            ->with([
                'testForm.blueprint',
                'scoreResult',
                'responses' => fn ($q) => $q->orderBy('sequence_no')->with([
                    'question.section.skill',
                    'question.questionSet',
                    'question.options',
                ]),
            ])
            ->findOrFail($attemptId);

        $this->authorizeAttemptOwner($attempt);

        $totalQuestions = $attempt->responses->count();
        $answeredCount = 0;
        $correctCount = 0;
        $objectiveCount = 0;
        $partStats = [];
        $questionResults = [];
        $resultParts = [];
        $writingResults = [];
        $writingEarnedRaw = 0;
        $writingMaxRaw = 0;
        $writingGradedCount = 0;
        $writingPendingCount = 0;
        $speakingResults = [];
        $speakingEarnedRaw = 0;
        $speakingMaxRaw = 0;
        $speakingGradedCount = 0;
        $speakingPendingCount = 0;

        foreach ($attempt->responses as $resp) {
            $q = $resp->question;
            if (! $q) {
                continue;
            }

            $partCode = strtoupper((string) ($q->section?->code ?? 'UNKNOWN'));
            $isWriting = str_starts_with($partCode, 'WRITING_');
            $isSpeaking = str_starts_with($partCode, 'SPK_');

            if (! isset($partStats[$partCode])) {
                $partStats[$partCode] = [
                    'code' => $partCode,
                    'name' => $q->section?->name ?? $partCode,
                    'total' => 0,
                    'correct' => 0,
                    'percentage' => 0,
                    'is_writing' => $isWriting,
                    'is_speaking' => $isSpeaking,
                    'graded_count' => 0,
                    'pending_count' => 0,
                ];
            }

            $hasAnswered = ! empty(trim((string) ($resp->text_response ?? ''))) || ! empty($resp->media_url);
            if ($hasAnswered) {
                $answeredCount++;
            }

            if ($isSpeaking) {
                $normPart = $this->speakingGradingService->normalizePartCode($partCode);
                $spec = $this->speakingGradingService->specFor($normPart);
                $decoded = json_decode((string) $resp->feedback, true);

                $status = 'pending';
                $evaluation = null;
                $errorMessage = null;

                if (is_array($decoded) && ($decoded['source'] ?? null) === 'mock-speaking-ai') {
                    $status = 'graded';
                    $evaluation = $decoded;
                    $earned = (int) ($decoded['ets_score'] ?? 0);
                    $max = (int) ($decoded['ets_max'] ?? $spec['ets_max']);
                    $speakingEarnedRaw += $earned;
                    $speakingMaxRaw += $max;
                    $speakingGradedCount++;
                    $partStats[$partCode]['correct'] += $earned;
                    $partStats[$partCode]['total'] += $max;
                    $partStats[$partCode]['graded_count']++;
                } else {
                    $speakingMaxRaw += $spec['ets_max'];
                    $partStats[$partCode]['total'] += $spec['ets_max'];
                    $speakingPendingCount++;
                    $partStats[$partCode]['pending_count']++;
                    if (is_array($decoded) && ($decoded['source'] ?? null) === 'mock-speaking-ai-error') {
                        $status = 'failed';
                        $errorMessage = (string) ($decoded['message'] ?? 'Chấm điểm AI thất bại. Vui lòng thử lại.');
                    }
                }

                $speakingResults[] = [
                    'response_id' => (int) $resp->response_id,
                    'sequence_no' => (int) $resp->sequence_no,
                    'part_code' => $normPart,
                    'part_title' => $spec['title'],
                    'ets_max' => $spec['ets_max'],
                    'prompt' => trim((string) ($q->content ?? '')),
                    'stimulus_text' => trim((string) (QuestionSet::resolveHtmlMediaUrls($q->questionSet?->stimulus_text) ?? '')),
                    'image_url' => $q->questionSet?->resolved_media_url,
                    'audio_url' => $resp->media_url,
                    'status' => $status,
                    'evaluation' => $evaluation,
                    'error_message' => $errorMessage,
                ];

                continue;
            }

            if ($isWriting) {
                $normPart = $this->writingGradingService->normalizePartCode($partCode);
                $spec = $this->writingGradingService->specFor($normPart);
                $decoded = json_decode((string) $resp->feedback, true);

                $status = 'pending';
                $evaluation = null;
                $errorMessage = null;

                if (is_array($decoded) && ($decoded['source'] ?? null) === 'mock-writing-ai') {
                    $status = 'graded';
                    $evaluation = $decoded;
                    $earned = (int) ($decoded['ets_score'] ?? 0);
                    $max = (int) ($decoded['ets_max'] ?? $spec['ets_max']);
                    $writingEarnedRaw += $earned;
                    $writingMaxRaw += $max;
                    $writingGradedCount++;
                    $partStats[$partCode]['correct'] += $earned;
                    $partStats[$partCode]['total'] += $max;
                    $partStats[$partCode]['graded_count']++;
                } else {
                    $writingMaxRaw += $spec['ets_max'];
                    $partStats[$partCode]['total'] += $spec['ets_max'];
                    $writingPendingCount++;
                    $partStats[$partCode]['pending_count']++;
                    if (is_array($decoded) && ($decoded['source'] ?? null) === 'mock-writing-ai-error') {
                        $status = 'failed';
                        $errorMessage = (string) ($decoded['message'] ?? 'Chấm điểm AI thất bại. Vui lòng thử lại.');
                    }
                }

                $writingResults[] = [
                    'response_id' => (int) $resp->response_id,
                    'sequence_no' => (int) $resp->sequence_no,
                    'part_code' => $normPart,
                    'part_title' => $spec['title'],
                    'ets_max' => $spec['ets_max'],
                    'prompt' => trim((string) ($q->content ?? '')),
                    'stimulus_text' => trim((string) (QuestionSet::resolveHtmlMediaUrls($q->questionSet?->stimulus_text) ?? '')),
                    'image_url' => $q->questionSet?->resolved_media_url,
                    'text_response' => trim((string) ($resp->text_response ?? '')),
                    'status' => $status,
                    'evaluation' => $evaluation,
                    'error_message' => $errorMessage,
                ];

                continue;
            }

            $objectiveCount++;
            $partStats[$partCode]['total']++;

            $correctOption = $q->options->firstWhere('is_correct', true);
            $correctLabel = strtoupper((string) ($correctOption?->label ?? ''));
            $userAns = strtoupper(trim((string) ($resp->text_response ?? '')));

            $isUnanswered = ($userAns === '');
            $isCorrect = (! $isUnanswered && $userAns === $correctLabel);

            if ($isCorrect) {
                $correctCount++;
                $partStats[$partCode]['correct']++;
            }

            $questionResults[] = [
                'sequence_no' => (int) $resp->sequence_no,
                'question_id' => (int) $q->question_id,
                'part_code' => $partCode,
                'content' => trim((string) ($q->content ?? '')),
                'user_answer' => $isUnanswered ? null : $userAns,
                'correct_answer' => $correctLabel !== '' ? $correctLabel : null,
                'status' => $isUnanswered ? 'unanswered' : ($isCorrect ? 'correct' : 'incorrect'),
                'explanation' => trim((string) ($q->explanation ?? '')),
                'options' => $q->options->sortBy('label')->map(fn ($opt): array => [
                    'label' => strtoupper((string) $opt->label),
                    'content' => trim((string) ($opt->content ?? '')),
                    'is_correct' => (bool) $opt->is_correct,
                ])->values()->all(),
            ];
            $resultParts[$partCode] = $partCode;
        }

        foreach ($partStats as &$stat) {
            $stat['percentage'] = $stat['total'] > 0 ? (int) round(($stat['correct'] / $stat['total']) * 100) : 0;
        }
        unset($stat);

        $hasWritingQuestions = ! empty($writingResults);
        $writingScaleScore = $hasWritingQuestions
            ? ($attempt->scoreResult && $attempt->scoreResult->writing_score > 0
                ? (int) round((float) $attempt->scoreResult->writing_score)
                : $this->writingGradingService->calculateToeicWritingScaleScore(
                    array_map(fn (array $w): array => [
                        'ets_score' => (int) ($w['evaluation']['ets_score'] ?? 0),
                        'ets_max' => (int) $w['ets_max'],
                    ], $writingResults)
                ))
            : 0;

        $hasSpeakingQuestions = ! empty($speakingResults);
        $speakingScaleScore = $hasSpeakingQuestions
            ? ($attempt->scoreResult && $attempt->scoreResult->speaking_score > 0
                ? (int) round((float) $attempt->scoreResult->speaking_score)
                : $this->speakingGradingService->calculateToeicSpeakingScaleScore(
                    array_map(fn (array $s): array => [
                        'ets_score' => (int) ($s['evaluation']['ets_score'] ?? 0),
                        'ets_max' => (int) $s['ets_max'],
                    ], $speakingResults)
                ))
            : 0;

        if ($objectiveCount > 0) {
            $accuracy = (int) round(($correctCount / $objectiveCount) * 100);
            $incorrectCount = max(0, min($answeredCount, $objectiveCount) - $correctCount);
        } elseif ($hasSpeakingQuestions && ! $hasWritingQuestions && $speakingMaxRaw > 0) {
            $accuracy = (int) round(($speakingEarnedRaw / $speakingMaxRaw) * 100);
            $incorrectCount = 0;
        } elseif ($hasWritingQuestions && ! $hasSpeakingQuestions && $writingMaxRaw > 0) {
            $accuracy = (int) round(($writingEarnedRaw / $writingMaxRaw) * 100);
            $incorrectCount = 0;
        } elseif (($writingMaxRaw + $speakingMaxRaw) > 0) {
            $accuracy = (int) round((($writingEarnedRaw + $speakingEarnedRaw) / ($writingMaxRaw + $speakingMaxRaw)) * 100);
            $incorrectCount = 0;
        } else {
            $accuracy = 0;
            $incorrectCount = 0;
        }
        $unansweredCount = max(0, $totalQuestions - $answeredCount);

        $durationFormatted = '00:00';
        $durationMinutes = 0;
        if ($attempt->ended_at && $attempt->started_at) {
            $totalSec = max(0, $attempt->started_at->diffInSeconds($attempt->ended_at));
            $h = (int) floor($totalSec / 3600);
            $m = (int) floor(($totalSec % 3600) / 60);
            $durationFormatted = sprintf('%02d:%02d', $h, $m);
            $durationMinutes = (int) max(1, round($totalSec / 60));
        }

        return view('pages.thi-thu-ket-qua', [
            'attempt' => $attempt,
            'test' => $attempt->testForm,
            'totalQuestions' => $totalQuestions,
            'answeredCount' => $answeredCount,
            'correctCount' => $correctCount,
            'incorrectCount' => $incorrectCount,
            'unansweredCount' => $unansweredCount,
            'accuracy' => $accuracy,
            'durationFormatted' => $durationFormatted,
            'durationMinutes' => $durationMinutes,
            'partStats' => $partStats,
            'questionResults' => $questionResults,
            'resultParts' => array_values($resultParts),
            'scoreResult' => $attempt->scoreResult,
            'hasWritingQuestions' => $hasWritingQuestions,
            'writingResults' => $writingResults,
            'writingScaleScore' => $writingScaleScore,
            'writingEarnedRaw' => $writingEarnedRaw,
            'writingMaxRaw' => $writingMaxRaw,
            'writingGradedCount' => $writingGradedCount,
            'writingPendingCount' => $writingPendingCount,
            'hasSpeakingQuestions' => $hasSpeakingQuestions,
            'speakingResults' => $speakingResults,
            'speakingScaleScore' => $speakingScaleScore,
            'speakingEarnedRaw' => $speakingEarnedRaw,
            'speakingMaxRaw' => $speakingMaxRaw,
            'speakingGradedCount' => $speakingGradedCount,
            'speakingPendingCount' => $speakingPendingCount,
        ]);
    }

    /**
     * BƯỚC 6: Lưu tiến trình làm bài dở (Lưu & Thoát)
     */
    public function saveAndExit(Request $request, int $attemptId)
    {
        if ($attemptId <= 0) {
            abort(403, 'Mã lượt thi không hợp lệ.');
        }

        $attempt = TestAttempt::query()->findOrFail($attemptId);
        $this->authorizeAttemptOwner($attempt);
        $answers = (array) $request->input('answers', []);
        $writingTexts = (array) $request->input('writing_text', []);

        $questionIds = session("attempt_{$attemptId}_question_ids");
        if (empty($questionIds) && $attempt->test_form_id && $attempt->testForm) {
            $questionIds = $attempt->testForm->questions()->pluck('questions.question_id')->all();
        }
        if (empty($questionIds)) {
            $questionIds = array_keys($answers);
        }

        DB::transaction(function () use ($attempt, $answers, $writingTexts, $questionIds): void {
            $seq = 1;
            foreach ($questionIds as $qId) {
                $qId = (int) $qId;
                $userAns = $answers[$qId] ?? $writingTexts[$qId] ?? null;
                $textResponse = ! empty($userAns) ? trim((string) $userAns) : null;

                DB::table('attempt_response')->updateOrInsert(
                    [
                        'attempt_id' => $attempt->attempt_id,
                        'question_id' => $qId,
                    ],
                    [
                        'sequence_no' => $seq++,
                        'text_response' => $textResponse,
                    ]
                );
            }

            $attempt->update([
                'status' => 'IN_PROGRESS',
            ]);
        });

        // Thông báo nhắc quay lại bài thi đang làm dở
        try {

            // Lấy thời lượng thực tế của bài thi
            $durationMinutes = $this
                ->resolveAttemptDurationMinutes($attempt);

            // Kiểm tra thời gian còn lại
            $deadline = $attempt->started_at
                ? $attempt->started_at
                    ->copy()
                    ->addMinutes($durationMinutes)
                : null;

            if (
                $deadline
                && $attempt->status === TestAttempt::STATUS_IN_PROGRESS
                && $attempt->submitted_at === null
                && $attempt->ended_at === null
                && now()->lt($deadline)
            ) {
                app(StudyNotificationService::class)->send(
                    userId: $attempt->user_id,
                    category: 'study',
                    eventKey: 'unfinished_exam',
                    title: 'Bạn có bài thi chưa hoàn thành',
                    message: 'Bạn đã lưu tiến trình bài thi. '
                        . 'Hãy quay lại nếu vẫn còn thời gian làm bài.',
                    actionUrl: route('thi-thu', [], false),
                    dedupeKey: 'attempt:' . $attempt->attempt_id,
                    preferenceKey: 'practice_reminders'
                );
            }

        } catch (\Throwable $e) {
            report($e);
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Đã lưu tiến trình bài thi thành công.',
                'redirect' => route('thi-thu'),
            ]);
        }

        return redirect()->route('thi-thu')->with('success', 'Đã lưu tiến trình bài thi thành công. Bạn có thể tiếp tục làm bất cứ lúc nào!');
    }

    /**
     * BƯỚC 7: Hủy bài thi (Thoát không lưu)
     */
    public function discardAttempt(Request $request, int $attemptId)
    {
        if ($attemptId <= 0) {
            abort(403, 'Mã lượt thi không hợp lệ.');
        }

        $attempt = TestAttempt::query()->findOrFail($attemptId);
        $this->authorizeAttemptOwner($attempt);

        DB::transaction(function () use ($attempt): void {
            $attempt->responses()->delete();
            $attempt->scoreResult()->delete();
            $attempt->delete();
        });

        session()->forget([
            "attempt_{$attemptId}_question_ids",
            "attempt_{$attemptId}_duration",
            "attempt_{$attemptId}_title",
            "attempt_{$attemptId}_violations",
        ]);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Đã hủy bài thi.',
                'redirect' => route('thi-thu'),
            ]);
        }

        return redirect()->route('thi-thu')->with('success', 'Đã hủy bài thi.');
    }

    /**
     * BƯỚC 8: Tạo đề thi mới ngẫu nhiên từ ngân hàng câu hỏi (giữ nguyên cụm câu hỏi cùng question_set_id)
     */
    public function createDynamicTest(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'type' => 'required|string|max:100',
        ]);

        $examTitle = trim((string) $validated['name']);
        $examType = trim((string) $validated['type']);

        $config = match ($examType) {
            'TOEIC Mini Test', 'MINI_TEST' => [
                'session_type' => TestAttempt::SESSION_TYPE_MINI_TEST,
                'duration' => 60,
                'parts' => ['PART1', 'PART2', 'PART3', 'PART4', 'PART5', 'PART6', 'PART7'],
                'limits' => [
                    'PART1' => 3,
                    'PART2' => 12,
                    'PART3' => 18,
                    'PART4' => 15,
                    'PART5' => 15,
                    'PART6' => 8,
                    'PART7' => 27,
                ],
            ],
            'Kiểm tra đầu vào', 'PLACEMENT_TEST' => [
                'session_type' => TestAttempt::SESSION_TYPE_PLACEMENT_TEST,
                'duration' => 45,
                'parts' => ['PART1', 'PART2', 'PART3', 'PART4', 'PART5', 'PART6', 'PART7'],
                'limits' => [
                    'PART1' => 3,
                    'PART2' => 8,
                    'PART3' => 9,
                    'PART4' => 9,
                    'PART5' => 10,
                    'PART6' => 8,
                    'PART7' => 13,
                ],
            ],
            'TOEIC Speaking & Writing' => [
                'session_type' => TestAttempt::SESSION_TYPE_FULL_TEST,
                'duration' => 80,
                'parts' => ['SPK_T1', 'SPK_T2', 'SPK_T3', 'SPK_T4', 'SPK_T5', 'WRITING_T1', 'WRITING_T2', 'WRITING_T3'],
                'limits' => [
                    'SPK_T1' => 2,
                    'SPK_T2' => 2,
                    'SPK_T3' => 3,
                    'SPK_T4' => 3,
                    'SPK_T5' => 1,
                    'WRITING_T1' => 5,
                    'WRITING_T2' => 2,
                    'WRITING_T3' => 1,
                ],
            ],
            'TOEIC Listening' => [
                'session_type' => TestAttempt::SESSION_TYPE_PARTIAL,
                'duration' => 45,
                'parts' => ['PART1', 'PART2', 'PART3', 'PART4'],
                'limits' => [
                    'PART1' => 6,
                    'PART2' => 25,
                    'PART3' => 39,
                    'PART4' => 30,
                ],
            ],
            'TOEIC Reading' => [
                'session_type' => TestAttempt::SESSION_TYPE_PARTIAL,
                'duration' => 75,
                'parts' => ['PART5', 'PART6', 'PART7'],
                'limits' => [
                    'PART5' => 30,
                    'PART6' => 16,
                    'PART7' => 54,
                ],
            ],
            'TOEIC Speaking' => [
                'session_type' => TestAttempt::SESSION_TYPE_PARTIAL,
                'duration' => 20,
                'parts' => ['SPK_T1', 'SPK_T2', 'SPK_T3', 'SPK_T4', 'SPK_T5'],
                'limits' => [
                    'SPK_T1' => 2,
                    'SPK_T2' => 2,
                    'SPK_T3' => 3,
                    'SPK_T4' => 3,
                    'SPK_T5' => 1,
                ],
            ],
            'TOEIC Writing' => [
                'session_type' => TestAttempt::SESSION_TYPE_PARTIAL,
                'duration' => 60,
                'parts' => ['WRITING_T1', 'WRITING_T2', 'WRITING_T3'],
                'limits' => [
                    'WRITING_T1' => 5,
                    'WRITING_T2' => 2,
                    'WRITING_T3' => 1,
                ],
            ],
            default => [
                'session_type' => TestAttempt::SESSION_TYPE_FULL_TEST,
                'duration' => 120,
                'parts' => ['PART1', 'PART2', 'PART3', 'PART4', 'PART5', 'PART6', 'PART7'],
                'limits' => [
                    'PART1' => 6,
                    'PART2' => 25,
                    'PART3' => 39,
                    'PART4' => 30,
                    'PART5' => 30,
                    'PART6' => 16,
                    'PART7' => 54,
                ],
            ],
        };

        // Kiểm tra lượt thi (users.energy) trước khi sinh đề ngẫu nhiên
        $userId = auth()->id();
        $user = $userId ? User::query()->find($userId) : null;
        if ($user && isset($user->energy) && $user->energy <= 0) {
            return redirect()->route('thi-thu')
                ->with('error', 'Bạn đã hết lượt thi khả dụng. Hãy hoàn thành Flashcard từ vựng để nhận thêm lượt.');
        }

        $selectedQuestions = collect();

        foreach ($config['parts'] as $code) {
            $partQuestions = Question::query()
                ->where('status', Question::STATUS_ACTIVE)
                ->whereHas('section', fn ($q) => $q->where('code', $code))
                ->with(['section', 'questionSet'])
                ->get();

            if ($partQuestions->isEmpty()) {
                continue;
            }

            $partLimit = (int) ($config['limits'][$code] ?? 0);

            if (in_array($code, ['PART3', 'PART4', 'PART6', 'PART7', 'SPK_T4'], true)) {
                // Giữ nguyên vẹn 100% các câu cùng question_set_id, không cắt lẻ cụm (US07_81)
                $setIdsInPart = $partQuestions
                    ->pluck('question_set_id')
                    ->filter()
                    ->unique()
                    ->values();

                $fullSetsById = $setIdsInPart->isNotEmpty()
                    ? Question::query()
                        ->where('status', Question::STATUS_ACTIVE)
                        ->whereIn('question_set_id', $setIdsInPart)
                        ->with(['section', 'questionSet'])
                        ->orderBy('question_id')
                        ->get()
                        ->groupBy('question_set_id')
                    : collect();

                $groupedSets = collect();
                foreach ($setIdsInPart as $setId) {
                    $fullSet = $fullSetsById->get($setId);
                    if ($fullSet && $fullSet->isNotEmpty()) {
                        $groupedSets->push($fullSet->sortBy('question_id')->values());
                    }
                }
                foreach ($partQuestions->whereNull('question_set_id') as $singleQ) {
                    $groupedSets->push(collect([$singleQ]));
                }
                $groupedSets = $groupedSets->shuffle();

                $pickedInPart = collect();
                foreach ($groupedSets as $orderedSet) {
                    if ($partLimit > 0 && $pickedInPart->isNotEmpty() && ($pickedInPart->count() + $orderedSet->count()) > $partLimit) {
                        continue;
                    }
                    $pickedInPart = $pickedInPart->concat($orderedSet);
                    if ($partLimit > 0 && $pickedInPart->count() >= $partLimit) {
                        break;
                    }
                }
                $selectedQuestions = $selectedQuestions->concat($pickedInPart);
            } else {
                $shuffled = $partQuestions->shuffle();
                $pickedInPart = $partLimit > 0 ? $shuffled->take($partLimit) : $shuffled;
                $selectedQuestions = $selectedQuestions->concat($pickedInPart);
            }
        }

        $selectedQuestions = $selectedQuestions->unique('question_id')->values();

        if ($selectedQuestions->isEmpty()) {
            return redirect()->route('thi-thu')->with('error', 'Ngân hàng câu hỏi hiện chưa có câu hỏi nào khả dụng cho loại đề "'.$examType.'".');
        }

        if ($user && isset($user->energy)) {
            $user->decrement('energy', 1);
        } elseif (! $userId) {
            $userId = User::query()->value('user_id') ?? 1;
        }

        $durationMinutes = (int) $config['duration'];

        // Chuyển các lượt thi tự sinh cũ còn dở của user sang ABANDONED (không ghi nhầm COMPLETED)
        TestAttempt::query()
            ->where('user_id', $userId)
            ->whereNull('test_form_id')
            ->where('status', TestAttempt::STATUS_IN_PROGRESS)
            ->update([
                'status' => TestAttempt::STATUS_ABANDONED,
                'ended_at' => now(),
            ]);

        // test_form_id để trống (null) theo yêu cầu cho đề thi tự sinh ngẫu nhiên
        $attempt = TestAttempt::query()->create([
            'user_id' => $userId,
            'test_form_id' => null,
            'session_type' => $config['session_type'],
            'started_at' => now(),
            'status' => TestAttempt::STATUS_IN_PROGRESS,
        ]);

        $sortedQuestionIds = $selectedQuestions->pluck('question_id')->all();

        session([
            "attempt_{$attempt->attempt_id}_question_ids" => $sortedQuestionIds,
            "attempt_{$attempt->attempt_id}_duration" => $durationMinutes,
            "attempt_{$attempt->attempt_id}_title" => $examTitle,
        ]);

        return redirect()->route('thi-thu.giao-dien-thi', $attempt->attempt_id);
    }

    /**
     * Lọc dữ liệu directions_text từ DB để tránh hiển thị nhầm chuỗi kỹ thuật staging
     * ([IMAGE_URL:...], bảng Markdown đáp án) hoặc hướng dẫn bị ghi đè nhầm kỹ năng từ lần import trước.
     */
    protected function resolveSafePartDirectionText(string $secCode, string $dbText, string $fallbackText): string
    {
        if ($dbText === '') {
            return $fallbackText;
        }

        // Chặn dữ liệu rác từ staging/import hoặc bảng đáp án Markdown bị ghi nhầm vào directions_text
        if (
            mb_strlen($dbText) > 750
            || preg_match('/\[(?:IMAGE_URL|AUDIO_URL)\s*:|storage\/staging\/|\|\s*Questions\s*\|\s*Answers\s*\||\|\s*---+\s*\|/iu', $dbText) === 1
        ) {
            return $fallbackText;
        }

        // Chặn trường hợp directions của kỹ năng Writing bị ghi đè nhầm vào Listening Part 1–4
        if (in_array($secCode, ['PART1', 'PART2', 'PART3', 'PART4'], true)) {
            if (preg_match('/\bwrite\s+(?:one\s+sentence|a\s+response\s+to\s+an?\s+e-?mail|an\s+essay|an\s+opinion)\b|\brespond\s+to\s+an?\s+e-?mail\b/iu', $dbText) === 1) {
                return $fallbackText;
            }
        }

        // Chặn trường hợp directions Listening/Writing bị ghi đè nhầm vào Reading Part 5–7
        if (in_array($secCode, ['PART5', 'PART6', 'PART7'], true)) {
            if (preg_match('/\byou\s+will\s+(?:hear|listen\s+to|write\s+one\s+sentence|write\s+a\s+response)\b/iu', $dbText) === 1) {
                return $fallbackText;
            }
        }

        // Chặn trường hợp directions Listening bị ghi đè nhầm vào Writing/Speaking
        if (str_starts_with($secCode, 'WRITING_') || str_starts_with($secCode, 'SPK_')) {
            if (preg_match('/\bmark\s+the\s+(?:corresponding\s+)?letter\s*\(A\)/iu', $dbText) === 1) {
                return $fallbackText;
            }
        }

        return $dbText;
    }

    // Kiểm tra và gửi thông báo đạt mục tiêu
    private function notifyGoalAchievement(int $attemptId): void
    {
        try {
            app(GoalAchievementNotificationService::class)
                ->check($attemptId);

        } catch (\Throwable $e) {
            report($e);
        }
    }
}
