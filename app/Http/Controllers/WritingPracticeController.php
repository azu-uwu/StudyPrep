<?php

namespace App\Http\Controllers;

use App\Models\TestAttempt;
use App\Services\DanhGiaBaiViet;
use App\Services\LoiDanhGiaBaiViet;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class WritingPracticeController extends Controller
{
    private const TASKS = [
        'mo-ta-hinh' => [
            'code' => 'WRITING_PART1',
            'title' => 'Viết câu theo hình',
            'description' => 'Quan sát ảnh và viết một câu tiếng Anh dùng cả hai từ hoặc cụm từ cho sẵn.',
        ],
        'tra-loi-email' => [
            'code' => 'WRITING_PART2',
            'title' => 'Trả lời email',
            'description' => 'Đọc email gốc và viết phản hồi đáp ứng các yêu cầu trong đề.',
        ],
        'bai-luan' => [
            'code' => 'WRITING_PART3',
            'title' => 'Viết bài luận',
            'description' => 'Nêu quan điểm và dùng lý do hoặc ví dụ để giải thích.',
        ],
    ];

    public function index(Request $request): View
    {
        $recent = collect();

        if ($request->user()) {
            $recent = $this->writingAttempts($request, $this->writingSectionIds())
                ->where('a.status', TestAttempt::STATUS_COMPLETED)
                ->orderByDesc('a.submitted_at')
                ->orderByDesc('a.attempt_id')
                ->limit(5)
                ->get(['a.attempt_id', 'a.submitted_at', 's.name as title']);
        }

        return view('pages.luyen-tap-viet', [
            'tasks' => self::TASKS,
            'recent' => $recent,
        ]);
    }

    public function questions(Request $request, string $type): View
    {
        abort_unless(isset(self::TASKS[$type]), 404);

        $input = $request->validate([
            'cau' => ['nullable', 'integer', 'min:1'],
        ]);

        $sectionId = $this->writingSectionIds()[$type] ?? null;

        $completedAttempts = $this->completedAnswers($request, $sectionId);

        $submissionCounts = (clone $completedAttempts)
            ->groupBy('r.question_id')
            ->selectRaw('r.question_id, COUNT(*) AS submission_count');

        $questions = $this->questionBank($type, $sectionId)
            ->leftJoinSub($submissionCounts, 'counts', function ($join): void {
                $join->on('counts.question_id', '=', 'q.question_id');
            })
            ->orderBy('q.question_id')
            ->select([
                'q.question_id',
                'q.content',
                'q.difficulty',
                'qs.title',
                'qs.stimulus_text',
            ])
            ->selectRaw('COALESCE(counts.submission_count, 0) AS submission_count')
            ->get();

        foreach ($questions as $index => $question) {
            $question->number = $index + 1;
        }

        $selectedQuestion = null;
        $history = collect();

        if (isset($input['cau'])) {
            $selectedQuestion = $questions->first(
                fn (object $question): bool =>
                    (int) $question->question_id === (int) $input['cau']
            );

            abort_if($selectedQuestion === null, 404);

            $history = $this->questionHistory($completedAttempts, $selectedQuestion->question_id);
        }

        return view('pages.viet-danh-sach-cau', [
            'type' => $type,
            'task' => self::TASKS[$type],
            'questions' => $questions,
            'selectedQuestion' => $selectedQuestion,
            'history' => $history,
        ]);
    }

    public function start(Request $request, string $type, int $question): RedirectResponse
    {
        abort_unless(isset(self::TASKS[$type]), 404);

        $sectionId = $this->writingSectionIds()[$type] ?? null;
        $userId = $request->user()->getAuthIdentifier();

        $attemptId = DB::transaction(function () use ($type, $sectionId, $question, $userId) {
            $questionId = $this->questionBank($type, $sectionId)
                ->where('q.question_id', $question)
                ->value('q.question_id');

            abort_if($questionId === null, 404);

            return $this->createDraft($userId, $questionId);
        });

        return redirect()->route('luyen-tap.viet.lam-bai', [
            'attempt' => $attemptId,
        ]);
    }

    public function show(Request $request, int $attempt): View|RedirectResponse
    {
        $item = $this->loadAttempt($request, $attempt);

        if ($item->status === TestAttempt::STATUS_COMPLETED) {
            return redirect()->route('luyen-tap.viet.ket-qua', ['attempt' => $attempt]);
        }

        abort_unless($item->status === 'IN_PROGRESS', 404);

        return view('pages.viet-lam-bai', [
            'item' => $item,
            'history' => $this->questionHistory($this->completedAnswers($request, $item->section_id), $item->question_id),
        ]);
    }

    public function submit(Request $request, int $attempt): RedirectResponse
    {
        $userId = $request->user()->getAuthIdentifier();

        $nextAttempt = DB::transaction(function () use ($request, $attempt, $userId): int {
            $run = DB::table('attempts')
                ->where('attempt_id', $attempt)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            abort_if($run === null, 404);

            $item = $this->loadAttempt($request, $attempt);

            if ($run->status === TestAttempt::STATUS_COMPLETED) {
                $draft = $this->writingAttempts($request, [$item->section_id])
                    ->where('r.question_id', $item->question_id)
                    ->where('a.status', 'IN_PROGRESS')
                    ->orderByDesc('a.attempt_id')
                    ->value('a.attempt_id');

                return $draft ?? $this->createDraft($userId, $item->question_id);
            }

            abort_unless($run->status === 'IN_PROGRESS', 404);

            $input = $request->validate(
                ['answer' => ['required', 'string', 'max:12000']],
                [
                    'answer.required' => 'Bạn hãy nhập bài viết trước khi nộp.',
                    'answer.max' => 'Bài viết dài tối đa 12.000 ký tự.',
                ],
            );

            $answer = trim($input['answer']);

            if (! preg_match('/[^\p{Z}\s]/u', $answer)) {
                throw ValidationException::withMessages([
                    'answer' => 'Bạn hãy nhập bài viết trước khi nộp.',
                ]);
            }

            $submittedAt = now();

            DB::table('attempt_response')
                ->where('response_id', $item->response_id)
                ->update([
                    'text_response' => $answer,
                    'submitted_at' => $submittedAt,
                ]);

            DB::table('attempts')
                ->where('attempt_id', $attempt)
                ->update([
                    'status' => TestAttempt::STATUS_COMPLETED,
                    'ended_at' => $submittedAt,
                    'submitted_at' => $submittedAt,
                ]);

            return $this->createDraft($userId, $item->question_id);
        });

        return redirect()->to(route('luyen-tap.viet.lam-bai', ['attempt' => $nextAttempt]).'#lich-su')
            ->with('viet-message', 'Đã nộp bài. Bài viết mới nhất đã được lưu bên dưới.');
    }

    private function createDraft(int|string $userId, int $questionId): int
    {
        $attemptId = DB::table('attempts')->insertGetId([
            'user_id' => $userId,
            'test_form_id' => null,
            'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
            'started_at' => now(),
            'status' => 'IN_PROGRESS',
        ], 'attempt_id');

        DB::table('attempt_response')->insert([
            'attempt_id' => $attemptId,
            'question_id' => $questionId,
            'sequence_no' => 1,
        ]);

        return $attemptId;
    }

    public function result(Request $request, int $attempt): View|RedirectResponse
    {
        $item = $this->loadAttempt($request, $attempt);

        if ($item->status === 'IN_PROGRESS') {
            return redirect()->route('luyen-tap.viet.lam-bai', ['attempt' => $attempt]);
        }

        abort_unless($item->status === TestAttempt::STATUS_COMPLETED, 404);

        return view('pages.viet-ket-qua', ['item' => $item]);
    }

    public function evaluate(Request $request, int $attempt, DanhGiaBaiViet $grader): JsonResponse
    {
        $item = $this->loadAttempt($request, $attempt);
        abort_unless($item->status === TestAttempt::STATUS_COMPLETED && $item->response_submitted_at !== null, 404);

        $saved = $this->storedEvaluation($item);
        if ($saved !== null) {
            return response()->json($saved);
        }

        $lock = Cache::store('file')->lock('danh-gia-viet:'.$attempt, 90);
        if (! $lock->get()) {
            return response()->json(['message' => 'Bài viết đang được chấm. Bạn hãy thử lại sau giây lát.'], 409);
        }

        try {
            $item = $this->loadAttempt($request, $attempt);
            $saved = $this->storedEvaluation($item);
            if ($saved !== null) {
                return response()->json($saved);
            }

            $analysis = $grader->evaluate($item);
            $updated = DB::table('attempt_response')->where('response_id', $item->response_id)->update([
                'score' => $analysis['score'],
                'feedback' => json_encode($analysis, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ]);
            abort_if($updated === 0, 404);

            return response()->json($analysis);
        } catch (ConnectionException) {
            return response()->json(['message' => 'Chưa kết nối được tới AI. Bạn hãy thử lại.'], 502);
        } catch (LoiDanhGiaBaiViet $error) {
            return response()->json(['message' => $error->getMessage()], 502);
        } finally {
            $lock->release();
        }
    }

    public function destroy(Request $request, int $attempt): RedirectResponse
    {
        $input = $request->validate(['dang_lam' => ['nullable', 'integer', 'min:1']]);
        $item = DB::transaction(function () use ($request, $attempt) {
            $run = DB::table('attempts')->where('attempt_id', $attempt)
                ->where('user_id', $request->user()->getAuthIdentifier())->lockForUpdate()->first();
            abort_unless($run && $run->status === TestAttempt::STATUS_COMPLETED, 404);

            $item = $this->loadAttempt($request, $attempt);
            abort_if($item->response_submitted_at === null, 404);

            $responses = DB::table('attempt_response')->where('attempt_id', $attempt);
            (clone $responses)->where('response_id', $item->response_id)->delete();

            if (! $responses->exists()) {
                DB::table('attempts')->where('attempt_id', $attempt)->delete();
            }

            return $item;
        });

        if (isset($input['dang_lam']) && $this->writingAttempts($request, [$item->section_id])
            ->where('a.attempt_id', $input['dang_lam'])->where('r.question_id', $item->question_id)
            ->where('a.status', 'IN_PROGRESS')->exists()) {
            return redirect()->route('luyen-tap.viet.lam-bai', ['attempt' => $input['dang_lam']])
                ->with('viet-message', 'Đã xóa bài viết.');
        }

        $destination = ['type' => $item->type];
        if ($this->questionBank($item->type, $item->section_id)->where('q.question_id', $item->question_id)->exists()) {
            $destination['cau'] = $item->question_id;
        }

        return redirect()->route('luyen-tap.viet.danh-sach', $destination)->with('viet-message', 'Đã xóa bài viết.');
    }

    private function completedAnswers(Request $request, ?int $sectionId): Builder
    {
        return $this->writingAttempts($request, [$sectionId])
            ->where('a.status', TestAttempt::STATUS_COMPLETED)->whereNotNull('r.submitted_at');
    }

    private function questionHistory(Builder $completed, int $questionId): \Illuminate\Support\Collection
    {
        return $completed->where('r.question_id', $questionId)
            ->orderByDesc('r.submitted_at')->orderByDesc('a.attempt_id')
            ->get(['a.attempt_id', 'r.submitted_at', 'r.text_response', 'r.score']);
    }

    private function storedEvaluation(object $item): ?array
    {
        $analysis = json_decode((string) $item->feedback, true);

        return $item->score !== null && ($analysis['source'] ?? null) === 'writing-ai' ? $analysis : null;
    }

    private function questionBank(string $type, ?int $sectionId): Builder
    {
        $bank = DB::table('questions as q')
            ->leftJoin('question_set as qs', 'qs.question_set_id', '=', 'q.question_set_id')
            ->where('q.section_id', $sectionId)
            ->where('q.status', 'ACTIVE')
            ->whereRaw("TRIM(q.content) <> ''");

        if ($type === 'mo-ta-hinh') {
            $bank->whereRaw("TRIM(COALESCE(qs.media_url, '')) <> ''")
                ->whereRaw("TRIM(COALESCE(qs.stimulus_text, '')) <> ''");
        }

        return $bank;
    }

    private function writingSectionIds(): array
    {
        $skill = DB::table('skills')
            ->where(function (Builder $query): void {
                $query->whereRaw("UPPER(code) IN ('WRITING', 'WRITE', 'W', 'WC', 'WR')")
                    ->orWhere('skill_name', 'like', '%viết%')
                    ->orWhere('skill_name', 'like', 'Writing%');
            })
            ->orderByRaw("CASE WHEN UPPER(code) = 'WRITING' THEN 0 ELSE 1 END")
            ->orderBy('skill_id')
            ->value('skill_id');

        if ($skill === null) {
            return [];
        }

        $sections = DB::table('exam_section')
            ->where('skill_id', $skill)
            ->whereRaw("UPPER(code) NOT IN ('PART1', 'PART2', 'PART3', 'PART4')")
            ->orderBy('sequence_no')
            ->orderBy('section_id')
            ->get(['section_id', 'code']);

        if ($sections->count() === count(self::TASKS)) {
            return array_combine(array_keys(self::TASKS), $sections->pluck('section_id')->all());
        }

        $idsByCode = $sections->mapWithKeys(static fn (object $section): array => [
            strtoupper($section->code) => $section->section_id,
        ]);

        $ids = [];

        foreach (self::TASKS as $type => $task) {
            if ($idsByCode->has($task['code'])) {
                $ids[$type] = $idsByCode->get($task['code']);
            }
        }

        return $ids;
    }

    private function writingAttempts(Request $request, array $sections): Builder
    {
        return DB::table('attempts as a')
            ->join('attempt_response as r', 'r.attempt_id', '=', 'a.attempt_id')
            ->join('questions as q', 'q.question_id', '=', 'r.question_id')
            ->join('exam_section as s', 's.section_id', '=', 'q.section_id')
            ->where('a.user_id', $request->user()->getAuthIdentifier())
            ->where('a.session_type', TestAttempt::SESSION_TYPE_PRACTICE)
            ->whereNull('a.test_form_id')
            ->where('r.sequence_no', 1)
            ->whereIn('s.section_id', array_values($sections));
    }

    private function loadAttempt(Request $request, int $attempt): object
    {
        $sections = $this->writingSectionIds();

        $item = $this->writingAttempts($request, $sections)
            ->leftJoin('question_set as qs', 'qs.question_set_id', '=', 'q.question_set_id')
            ->where('a.attempt_id', $attempt)
            ->first([
                'a.attempt_id',
                'a.status',
                'r.response_id',
                'r.question_id',
                'r.text_response',
                'r.score',
                'r.feedback',
                'r.submitted_at as response_submitted_at',
                'q.section_id',
                'q.content',
                'q.explanation',
                'qs.stimulus_text',
                'qs.media_url',
            ]);

        abort_if($item === null, 404);

        $item->type = array_search((int) $item->section_id, array_map('intval', $sections), true);
        $item->title = self::TASKS[$item->type]['title'];
        $item->stimulus_text = trim((string) $item->stimulus_text);
        $item->image_url = $item->type === 'mo-ta-hinh' ? $this->imageUrl($item->media_url) : null;

        return $item;
    }

    private function imageUrl(?string $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '' || str_starts_with($value, '//')) {
            return null;
        }

        if (preg_match('~^https?://~i', $value)) {
            return $value;
        }

        if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $value)) {
            return null;
        }

        $path = ltrim($value, '/');

        return ! str_starts_with($value, '/') && Storage::disk('public')->exists($path)
            ? asset('storage/'.$path)
            : asset($path);
    }
}
