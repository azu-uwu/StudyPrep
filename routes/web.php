<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\QuestionBulkImportController;
use App\Http\Controllers\Admin\QuestionController;
use App\Http\Controllers\Admin\SessionController;
use App\Http\Controllers\Admin\TestController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\VocabularyController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\GoalController;
use App\Http\Controllers\HistoryController;
use App\Http\Controllers\ImprovementController;
use App\Http\Controllers\ListeningPracticeController;
use App\Http\Controllers\MockTestController;
use App\Http\Controllers\PersonalTopicController;
use App\Http\Controllers\PracticeController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReadingPracticeController;
use App\Http\Controllers\SpeakingPracticeController;
use App\Http\Controllers\StatisticsController;
use App\Http\Controllers\StudySettingController;
use App\Http\Controllers\VocabularyPracticeController;
use App\Http\Controllers\StudyNotificationController;
use App\Http\Middleware\VerifyMockTestCsrfToken;
use App\Models\Question;
use App\Models\TestAttempt;
use App\Models\TestForm;
use App\Services\TestFormService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

// use Illuminate\Support\Facades\Route;

// Trang chủ mặc định chuyển hướng đến màn hình chính: Luyện tập
Route::get('/', function () {
    return redirect('/luyen-tap');
});

// Các màn hình chính trong Sidebar (HỌC & TIẾN ĐỘ)
Route::get('/luyen-tap', [PracticeController::class, 'index'])->name('luyen-tap');
Route::get('/luyen-tap/doc', [ReadingPracticeController::class, 'index'])->name('luyen-tap.doc');

// Luồng Luyện kỹ năng Nghe (Listening)
Route::get('/luyen-tap/nghe', [ListeningPracticeController::class, 'index'])->name('luyen-tap.nghe');

Route::get('/luyen-tap/nghe/lam-bai', [ListeningPracticeController::class, 'practice'])->name('luyen-tap.nghe.lam-bai');
Route::post('/luyen-tap/nghe/nop-bai', [ListeningPracticeController::class, 'submit'])->name('luyen-tap.nghe.nop-bai');
Route::get('/luyen-tap/nghe/ket-qua', [ListeningPracticeController::class, 'result'])->name('luyen-tap.nghe.ket-qua');
Route::get('/luyen-tap/nghe/xem-dap-an', [ListeningPracticeController::class, 'result'])->name('luyen-tap.nghe.xem-dap-an');

// Luồng Luyện kỹ năng Đọc (Part 5: Hoàn thành câu, Part 6: Hoàn thành đoạn văn & Kết quả)
Route::get('/luyen-tap/doc/hoan-thanh-cau', [ReadingPracticeController::class, 'practice'])->name('luyen-tap.doc.hoan-thanh-cau');
Route::get('/luyen-tap/doc/tiep-tuc', [ReadingPracticeController::class, 'resume'])->name('luyen-tap.doc.tiep-tuc');
Route::post('/luyen-tap/doc/luu-va-thoat', [ReadingPracticeController::class, 'saveAndExit'])->name('luyen-tap.doc.luu-va-thoat');
Route::post('/luyen-tap/doc/kiem-tra-cau-hoi', [ReadingPracticeController::class, 'checkAnswer'])->name('luyen-tap.doc.kiem-tra-cau-hoi');
Route::post('/luyen-tap/doc/kiem-tra-nhom', [ReadingPracticeController::class, 'checkGroupAnswers'])->name('luyen-tap.doc.kiem-tra-nhom');
Route::post('/luyen-tap/doc/nop-bai', [ReadingPracticeController::class, 'submit'])->name('luyen-tap.doc.nop-bai');
Route::get('/luyen-tap/doc/ket-qua', [ReadingPracticeController::class, 'result'])->name('luyen-tap.doc.ket-qua');

Route::get('/luyen-tap/doc-cau', [SpeakingPracticeController::class, 'indexSentences'])->name('luyen-tap.doc-cau');
Route::get('/luyen-tap/doc-doan', [SpeakingPracticeController::class, 'indexPassages'])->name('luyen-tap.doc-doan');
Route::view('/luyen-tap/noi', 'pages.luyen-tap-noi')->name('luyen-tap.noi');
Route::get('/luyen-tap/noi/phat-am', [SpeakingPracticeController::class, 'practice'])->name('luyen-tap.noi.phat-am');
Route::get('/luyen-tap/phat-am', [SpeakingPracticeController::class, 'practice'])->name('luyen-tap.phat-am');
Route::post('/luyen-tap/noi/danh-gia', [SpeakingPracticeController::class, 'evaluate'])->name('luyen-tap.noi.danh-gia');
require __DIR__.'/writing-practice.php';

// Luồng Thi Thử TOEIC (Mock Test)
Route::get('/thi-thu', [MockTestController::class, 'index'])->name('thi-thu');

Route::middleware('auth')->group(function () {
    Route::get('/thi-thu/gioi-thieu-de/{id}', [MockTestController::class, 'intro'])->name('thi-thu.gioi-thieu-de');
    Route::get('/thi-thu/gioi-thieu-de', function (TestFormService $testFormService) {
        $candidates = TestForm::query()
            ->with(['blueprint', 'questions.section', 'questions.questionSet', 'questions.options'])
            ->when(Schema::hasColumn('test_form', 'is_published'), fn ($q) => $q->where('is_published', true))
            ->orderByDesc('test_form_id')
            ->get();

        $firstPublic = $candidates->first(fn (TestForm $t): bool => $testFormService->isPublicForMockTest($t));
        if (! $firstPublic) {
            return redirect('/thi-thu')->with('error', 'Hiện chưa có đề thi đạt chuẩn nào được xuất bản.');
        }

        return redirect()->route('thi-thu.gioi-thieu-de', $firstPublic->test_form_id);
    })->name('thi-thu-gioi-thieu-de');

    Route::middleware(VerifyMockTestCsrfToken::class)->group(function () {
        Route::post('/thi-thu/bat-dau/{id}', [MockTestController::class, 'start'])->name('thi-thu.bat-dau');
        Route::post('/thi-thu/tao-de-moi', [MockTestController::class, 'createDynamicTest'])->name('thi-thu.tao-de-moi');
        Route::post('/thi-thu/luu-va-thoat/{attemptId}', [MockTestController::class, 'saveAndExit'])->name('thi-thu.luu-va-thoat');
        Route::post('/thi-thu/thoat-khong-luu/{attemptId}', [MockTestController::class, 'discardAttempt'])->name('thi-thu.thoat-khong-luu');
        Route::post('/thi-thu/vi-pham/{attemptId}', [MockTestController::class, 'recordViolation'])->name('thi-thu.vi-pham');
    });
    Route::get('/thi-thu/refresh-csrf', [MockTestController::class, 'refreshCsrf'])->name('thi-thu.refresh-csrf');

    Route::get('/thi-thu/giao-dien-thi/{attemptId}', [MockTestController::class, 'exam'])
        ->whereNumber('attemptId')
        ->name('thi-thu.giao-dien-thi');
    Route::get('/thi-thu/giao-dien-thi', function (Request $request) {
        if ($request->filled('test_id') && Schema::hasTable('test_form')) {
            if (! $request->user()?->isAdmin()) {
                abort(403, 'Chỉ quản trị viên mới được phép xem trước phòng thi.');
            }

            $examTestForm = TestForm::query()
                ->with('blueprint')
                ->find((int) $request->query('test_id'));
            $examQuestions = [];

            $clustersPayload = [];
            if ($examTestForm && Schema::hasTable('test_form_question')) {
                $loadedQuestions = $examTestForm->questions()
                    ->where('questions.status', Question::STATUS_ACTIVE)
                    ->with([
                        'section',
                        'questionSet',
                        'options' => fn ($opt) => $opt->select(['option_id', 'question_id', 'label', 'content']),
                    ])
                    ->orderBy('test_form_question.sequence_no')
                    ->get();

                foreach ($loadedQuestions as $idx => $q) {
                    $opts = [];
                    foreach ($q->options->sortBy('label') as $opt) {
                        $opts[strtoupper(trim((string) $opt->label))] = (string) $opt->content;
                    }
                    $partCode = strtoupper((string) ($q->section?->code ?? 'PART5'));
                    $item = [
                        'id' => (int) $q->question_id,
                        'question_id' => (int) $q->question_id,
                        'sequence_no' => $idx + 1,
                        'part_code' => $partCode,
                        'content' => (string) $q->content,
                        'stimulus_text' => $q->questionSet?->stimulus_text,
                        'transcript' => $q->questionSet?->transcript,
                        'media_url' => $q->questionSet?->resolved_media_url,
                        'audio_url' => $q->questionSet?->resolved_audio_url,
                        'part_directions_text' => $q->section?->directions_text,
                        'part_directions_audio_url' => $q->section?->resolved_directions_audio_url,
                        'options' => $opts,
                    ];
                    $examQuestions[] = $item;
                    $clustersPayload[] = [
                        'part_code' => $partCode,
                        'transcript' => $q->questionSet?->transcript,
                        'part_directions_text' => $q->section?->directions_text,
                        'part_directions_audio_url' => $q->section?->resolved_directions_audio_url,
                        'questions' => [$item],
                    ];
                }
            }

            return view('pages.thi-thu-giao-dien-thi', [
                'attempt' => (object) ['attempt_id' => 0],
                'test' => $examTestForm,
                'clustersPayload' => $clustersPayload,
                'flatQuestions' => $examQuestions,
                'partDirections' => [],
                'totalQuestions' => count($examQuestions),
                'remainingSeconds' => 2700,
                'durationMinutes' => 45,
                'initialViolationCount' => 0,
                'examTestForm' => $examTestForm,
                'examQuestions' => $examQuestions,
            ]);
        }

        $lastAttemptId = TestAttempt::query()
            ->where('user_id', $request->user()->user_id)
            ->latest('attempt_id')
            ->value('attempt_id');
        if (! $lastAttemptId) {
            return redirect('/thi-thu');
        }

        return redirect()->route('thi-thu.giao-dien-thi', $lastAttemptId);
    })->name('thi-thu-giao-dien-thi');

    Route::middleware(VerifyMockTestCsrfToken::class)->group(function () {
        Route::post('/thi-thu/ghi-am-noi/{attemptId}', [MockTestController::class, 'uploadSpeakingRecording'])->name('thi-thu.ghi-am-noi');
        Route::post('/thi-thu/nop-bai/{attemptId}', [MockTestController::class, 'submit'])->name('thi-thu.nop-bai');
        Route::post('/thi-thu/ket-qua/{attemptId}/cham-viet', [MockTestController::class, 'gradeWriting'])->name('thi-thu.cham-viet');
        Route::post('/thi-thu/ket-qua/{attemptId}/cham-noi', [MockTestController::class, 'gradeSpeaking'])->name('thi-thu.cham-noi');
    });

    Route::get('/thi-thu/ket-qua/{attemptId}', [MockTestController::class, 'result'])
        ->whereNumber('attemptId')
        ->name('thi-thu.ket-qua');
    Route::get('/thi-thu/ket-qua', function (Request $request) {
        $lastAttemptId = TestAttempt::query()
            ->where('user_id', $request->user()->user_id)
            ->where('status', 'COMPLETED')
            ->latest('attempt_id')
            ->value('attempt_id')
            ?? TestAttempt::query()
                ->where('user_id', $request->user()->user_id)
                ->latest('attempt_id')
                ->value('attempt_id');
        if (! $lastAttemptId) {
            return redirect('/thi-thu');
        }

        return redirect()->route('thi-thu.ket-qua', $lastAttemptId);
    })->name('thi-thu-ket-qua');
});

Route::get('/tu-vung', [VocabularyPracticeController::class, 'index'])->name('tu-vung');
Route::post('/tu-vung/tao-phien-am', [PersonalTopicController::class, 'generatePronunciation'])
    ->middleware(['auth', 'throttle:45,1'])
    ->name('tu-vung.pronunciation.generate');
Route::post('/tu-vung/check-answer', [VocabularyPracticeController::class, 'checkAnswer'])->name('tu-vung.check-answer');
Route::get('/tu-vung/chu-de-ca-nhan', [PersonalTopicController::class, 'myTopics'])->middleware('auth')->name('tu-vung.topics.mine');
Route::post('/tu-vung/chu-de', [PersonalTopicController::class, 'store'])->middleware('auth')->name('tu-vung.topics.store');
Route::match(['put', 'patch'], '/tu-vung/chu-de/{topic}', [PersonalTopicController::class, 'update'])->middleware('auth')->name('tu-vung.topics.update');
Route::post('/tu-vung/chu-de/{topic}/tu-vung', [PersonalTopicController::class, 'storeVocabulary'])->middleware('auth')->name('tu-vung.topics.vocabularies.store');
Route::post('/tu-vung/chu-de/{topic}/luu-tu-vung', [PersonalTopicController::class, 'copySystemVocabulary'])->middleware('auth')->name('tu-vung.topics.vocabularies.copy');
Route::match(['put', 'patch'], '/tu-vung/chu-de/{topic}/tu-vung/{vocabulary}', [PersonalTopicController::class, 'updateVocabulary'])->middleware('auth')->name('tu-vung.topics.vocabularies.update');
Route::delete('/tu-vung/chu-de/{topic}/tu-vung/{vocabulary}', [PersonalTopicController::class, 'destroyVocabulary'])->middleware('auth')->name('tu-vung.topics.vocabularies.destroy');
Route::delete('/tu-vung/chu-de/{topic}/tu-vung', [PersonalTopicController::class, 'bulkDeleteVocabularies'])->middleware('auth')->name('tu-vung.topics.vocabularies.bulk-delete');
Route::delete('/tu-vung/chu-de/{topic}', [PersonalTopicController::class, 'destroy'])->middleware('auth')->name('tu-vung.topics.destroy');
Route::patch('/tu-vung/tu/{vocabulary}/trang-thai', [VocabularyPracticeController::class, 'updateVocabularyStatus'])->middleware('auth')->name('tu-vung.vocabularies.update-status');
Route::get('/tu-vung/da-hoc', [VocabularyPracticeController::class, 'learned'])->middleware('auth')->name('tu-vung.learned');
Route::get('/tu-vung/da-hoc/chon-tu', [VocabularyPracticeController::class, 'selectLearnedWords'])->middleware('auth')->name('tu-vung.learned.chon-tu');
Route::get('/tu-vung/da-hoc/flashcard', [VocabularyPracticeController::class, 'learnedFlashcard'])->middleware('auth')->name('tu-vung.learned.flashcard');
Route::get('/tu-vung/{topicId}/chon-tu', [VocabularyPracticeController::class, 'selectWords'])->name('tu-vung.chon-tu');
Route::get('/tu-vung/{topicId}/flashcard', [VocabularyPracticeController::class, 'flashcard'])->name('tu-vung.flashcard');
Route::get('/tu-vung/{topicId}', [VocabularyPracticeController::class, 'show'])->name('tu-vung.show');
Route::redirect('/flashcard', '/tu-vung');
Route::redirect('/chon-tu', '/tu-vung');

Route::middleware('auth')->group(function () {
    Route::get('/phan-tich', [StatisticsController::class, 'index'])->name('phan-tich');
    Route::get('/phan-tich/chart-data', [StatisticsController::class, 'chartData'])->name('phan-tich.chart-data');
    Route::post('/phan-tich/ai-analysis', [StatisticsController::class, 'analyze'])->name('phan-tich.ai-analysis');
    Route::get('/phan-tich/ai-status', [StatisticsController::class, 'checkEligibility'])->name('phan-tich.ai-status');
    Route::get('/phan-tich/ai-result', [StatisticsController::class, 'latestResult'])->name('phan-tich.ai-result');
    Route::redirect('/phan-tich/chi-tiet', '/phan-tich');
    Route::get('/lich-su', [HistoryController::class, 'index'])->name('lich-su');
    Route::get('/lich-su/{attemptId}', [HistoryController::class, 'show'])->name('lich-su.show')->whereNumber('attemptId');
    Route::get('/lich-su/{attemptId}/on-lai', [HistoryController::class, 'retry'])->name('lich-su.retry')->whereNumber('attemptId');

    Route::get('/cai-thien', [ImprovementController::class, 'index'])->name('cai-thien');
    Route::get('/cai-thien/cau-sai/{sectionId}', [ImprovementController::class, 'wrongQuestionsByPart'])->name('cai-thien.cau-sai.part');
});

// Các màn hình quản lý trong Header (Hồ sơ & Cài đặt)
Route::middleware('auth')->group(function () {
    // Hiển thị hồ sơ người dùng
    Route::get('/ho-so', [ProfileController::class, 'show'])->name('ho-so');

    // Cập nhật thông tin cá nhân
    Route::post('/ho-so', [ProfileController::class, 'update'])->name('profile.update');

    // Đổi mật khẩu
    Route::post('/ho-so/doi-mat-khau', [ProfileController::class, 'changePassword'])->middleware('throttle:5,1')->name('profile.password');

    // Cập nhật ảnh đại diện
    Route::post('/ho-so/anh-dai-dien', [ProfileController::class, 'uploadAvatar'])->name('profile.avatar');
});
Route::middleware('auth')->group(function () {
    Route::get('/ho-so/muc-tieu-thiet-lap', [GoalController::class, 'edit'])->name('profile.goal.edit');
    Route::post('/ho-so/muc-tieu-thiet-lap', [GoalController::class, 'store'])->name('profile.goal.update');
});

Route::middleware('auth')->group(function () {
    Route::get('/muc-tieu-trang-chu', [GoalController::class, 'index'])->name('muc-tieu-trang-chu');
});

Route::middleware('auth')->group(function () {
    // Hiển thị trang cài đặt
    Route::get('/cai-dat', [StudySettingController::class, 'index'])->name('cai-dat');
    // Xử lý lưu cài đặt
    Route::put('/cai-dat', [StudySettingController::class, 'update'])->name('settings.update');
});

// Trang demo component của nhóm (giữ nguyên không làm ảnh hưởng)
Route::view('/component-demo', 'components.component-demo');

Route::prefix('admin')->name('admin.')->group(function (): void {
    Route::middleware(['auth', 'admin'])->group(function (): void {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');

        // Quản lý người dùng
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::get('/users/export', [UserController::class, 'export'])->name('users.export');
        Route::get('/users/sample-csv', [UserController::class, 'sampleCsv'])->name('users.sample-csv');
        Route::post('/users/import', [UserController::class, 'import'])->name('users.import');
        Route::post('/users/bulk-action', [UserController::class, 'bulkAction'])->name('users.bulk-action');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::patch('/users/{user}/toggle-status', [UserController::class, 'toggleStatus'])->name('users.toggle-status');
        Route::patch('/users/{user}/reset-password', [UserController::class, 'resetPassword'])->name('users.reset-password');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');

        // Quản lý đề thi
        Route::get('/tests', [TestController::class, 'index'])->name('tests.index');
        Route::post('/tests', [TestController::class, 'store'])->name('tests.store');
        Route::get('/tests/{id}', [TestController::class, 'show'])->whereNumber('id')->name('tests.show');
        Route::put('/tests/{id}', [TestController::class, 'update'])->whereNumber('id')->name('tests.update');
        Route::delete('/tests/{id}', [TestController::class, 'destroy'])->whereNumber('id')->name('tests.destroy');
        Route::post('/tests/{id}/save', [TestController::class, 'saveState'])->whereNumber('id')->name('tests.save');
        Route::post('/tests/{id}/cleanup-issues', [TestController::class, 'cleanupIssues'])->whereNumber('id')->name('tests.cleanup-issues');
        Route::post('/tests/{id}/questions', [TestController::class, 'attachQuestions'])->whereNumber('id')->name('tests.questions.attach');
        Route::put('/tests/{id}/questions/{questionId}', [TestController::class, 'updateQuestion'])->whereNumber(['id', 'questionId'])->name('tests.questions.update');
        Route::delete('/tests/{id}/questions/{questionId}', [TestController::class, 'detachQuestion'])->whereNumber(['id', 'questionId'])->name('tests.questions.detach');
        Route::redirect('/de-thi', '/admin/tests');

        // Ngân hàng câu hỏi
        Route::get('/questions', [QuestionController::class, 'index'])->name('questions.index');
        Route::get('/questions/create', [QuestionController::class, 'create'])->name('questions.create');
        Route::post('/questions', [QuestionController::class, 'store'])->name('questions.store');
        Route::get('/questions/group/create', [QuestionController::class, 'createGroup'])->name('questions.group.create');
        Route::post('/questions/group', [QuestionController::class, 'storeGroup'])->name('questions.group.store');
        Route::get('/questions/bulk-action', fn () => redirect()->route('admin.questions.index'));
        Route::match(['post', 'delete', 'patch'], '/questions/bulk-action', [QuestionController::class, 'bulkAction'])->name('questions.bulk-action');
        Route::get('/questions/export', [QuestionController::class, 'export'])->name('questions.export');
        Route::get('/questions/sample-docx', [QuestionBulkImportController::class, 'sampleDocx'])->name('questions.sample-docx');
        Route::get('/questions/bulk-import', [QuestionBulkImportController::class, 'importView'])->name('questions.bulk-import');
        Route::post('/questions/import/preview', [QuestionBulkImportController::class, 'previewUnifiedStagingImport'])->name('questions.import.preview');
        Route::post('/questions/import/unified-preview', [QuestionBulkImportController::class, 'previewUnifiedStagingImport'])->name('questions.import.unified-preview');
        Route::post('/questions/import/pdf-preview', [QuestionBulkImportController::class, 'previewPdfStagingImport'])->name('questions.import.pdf-preview');
        Route::get('/questions/import/review/{batchId}', [QuestionBulkImportController::class, 'showStagingReview'])->name('questions.import.review');
        Route::post('/questions/import/review/{batchId}/upload-image', [QuestionBulkImportController::class, 'uploadStagingImage'])->name('questions.import.upload-image');
        Route::get('/questions/import/review/{batchId}/xml', [QuestionBulkImportController::class, 'downloadStagingXml'])->name('questions.import.xml');
        Route::post('/questions/import/review/{batchId}/commit', [QuestionBulkImportController::class, 'commitStagingImport'])->name('questions.import.commit');
        Route::post('/questions/import', [QuestionBulkImportController::class, 'import'])->name('questions.import');
        Route::put('/questions/{question}', [QuestionController::class, 'update'])->whereNumber('question')->name('questions.update');
        Route::patch('/questions/{question}/status', [QuestionController::class, 'toggleStatus'])->whereNumber('question')->name('questions.toggle-status');
        Route::delete('/questions/{question}', [QuestionController::class, 'destroy'])->whereNumber('question')->name('questions.destroy');
        Route::redirect('/ngan-hang-cau-hoi', '/admin/questions');

        // Từ vựng & Flashcards
        Route::get('/vocabularies', [VocabularyController::class, 'index'])->name('vocabularies.index');
        Route::get('/vocabularies/create', [VocabularyController::class, 'create'])->name('vocabularies.create');
        Route::post('/vocabularies', [VocabularyController::class, 'store'])->name('vocabularies.store');
        Route::put('/vocabularies/{vocabulary}', [VocabularyController::class, 'update'])->name('vocabularies.update');
        Route::delete('/vocabularies/{vocabulary}', [VocabularyController::class, 'destroy'])->name('vocabularies.destroy');
        Route::post('/vocabularies/bulk-action', [VocabularyController::class, 'bulkAction'])->name('vocabularies.bulk-action');
        Route::get('/vocabularies/export', [VocabularyController::class, 'export'])->name('vocabularies.export');
        Route::get('/vocabularies/import', [VocabularyController::class, 'importView'])->name('vocabularies.import-view');
        Route::get('/vocabularies/sample-csv', [VocabularyController::class, 'sampleCsv'])->name('vocabularies.sample-csv');
        Route::post('/vocabularies/import', [VocabularyController::class, 'import'])->name('vocabularies.import');
        Route::get('/vocabularies/import/review/{batchId}', [VocabularyController::class, 'reviewImport'])->name('vocabularies.import.review');
        Route::post('/vocabularies/import/commit/{batchId}', [VocabularyController::class, 'commitImport'])->name('vocabularies.import.commit');
        Route::post('/vocabularies/import-confirm', [VocabularyController::class, 'confirmImport'])->name('vocabularies.import-confirm');
        Route::post('/vocabularies/topics', [VocabularyController::class, 'storeTopic'])->name('vocabularies.topics.store');
        Route::put('/vocabularies/topics/{topic}', [VocabularyController::class, 'updateTopic'])->name('vocabularies.topics.update');
        Route::delete('/vocabularies/topics/{topic}', [VocabularyController::class, 'destroyTopic'])->name('vocabularies.topics.destroy');
        Route::redirect('/nhap-tu-vung-hang-loat', '/admin/vocabularies/import');
        Route::redirect('/tu-vung-flashcard', '/admin/vocabularies');
    });
});

// AUTHENTICATION - STUDYPREP

// Khách chưa đăng nhập
Route::middleware('guest')->group(function () {

    // Đăng ký
    Route::get('/register', [AuthController::class, 'showRegister'])
        ->name('register');

    Route::post('/register', [AuthController::class, 'register'])
        ->name('register.store');

    // Đăng nhập
    Route::get('/login', [AuthController::class, 'showLogin'])
        ->name('login');

    Route::post('/login', [AuthController::class, 'login'])
        ->name('login.store');

    // Giao diện quên mật khẩu
    Route::view('/forgot-password', 'auth.forgot-password')
        ->name('password.request');
});

// Đăng xuất người dùng
Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

// Đường dẫn thay thế
Route::redirect('/quen-mat-khau', '/forgot-password');
Route::redirect('/admin/login', '/login')->name('admin.login');
Route::view('/forgot-password', 'auth.forgot-password')
    ->name('password.request');
require __DIR__.'/auth.php';
require __DIR__.'/listening-practice.php';

// ========================================
// QUẢN LÝ THÔNG BÁO
// ========================================

Route::middleware('auth')
    ->prefix('thong-bao')
    ->name('notifications.')
    ->group(function () {

        // Trang xem tất cả thông báo
        Route::view('/', 'pages.thong-bao')
            ->name('page');

        // Lấy danh sách thông báo
        Route::get('/danh-sach', [StudyNotificationController::class, 'index'])
            ->name('index');

        // Đếm số thông báo chưa đọc
        Route::get('/chua-doc', [StudyNotificationController::class, 'unreadCount'])
            ->name('unread-count');

        // Đánh dấu tất cả đã đọc
        Route::patch('/doc-tat-ca', [StudyNotificationController::class, 'markAllAsRead'])
            ->name('read-all');

        // Xóa tất cả thông báo đã đọc
        Route::delete('/xoa-da-doc', [StudyNotificationController::class, 'destroyRead'])
            ->name('delete-read');

        // Đánh dấu một thông báo đã đọc
        Route::patch('/{id}/doc', [StudyNotificationController::class, 'markAsRead'])
            ->whereNumber('id')
            ->name('read');

        // Đánh dấu một thông báo chưa đọc
        Route::patch('/{id}/chua-doc', [StudyNotificationController::class, 'markAsUnread'])
            ->whereNumber('id')
            ->name('unread');

        // Xóa một thông báo
        Route::delete('/{id}', [StudyNotificationController::class, 'destroy'])
            ->whereNumber('id')
            ->name('destroy');
    });
