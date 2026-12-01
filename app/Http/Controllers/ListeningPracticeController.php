<?php

namespace App\Http\Controllers;

use App\Models\TestAttempt;
use App\Services\HistoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ListeningPracticeController extends Controller
{
    private const PARTS = [
        1 => 'Part 1 · Mô tả hình',
        2 => 'Part 2 · Hỏi và đáp',
        3 => 'Part 3 · Hội thoại',
        4 => 'Part 4 · Bài nói ngắn',
    ];

    public function __construct(public HistoryService $historyService) {}

    public function index(\Illuminate\Http\Request $request): \Illuminate\View\View
    {
        $partCodes = [
            1 => 'PART1',
            2 => 'PART2',
            3 => 'PART3',
            4 => 'PART4',
        ];

        $wrongCountsByPart = array_fill_keys(array_keys($partCodes), 0);

        if ($request->user()) {
            $answers = \Illuminate\Support\Facades\DB::table('attempt_response as r')
                ->join('attempts as a', 'a.attempt_id', '=', 'r.attempt_id')
                ->join('questions as q', 'q.question_id', '=', 'r.question_id')
                ->join('exam_section as s', 's.section_id', '=', 'q.section_id')
                ->where('a.user_id', $request->user()->getAuthIdentifier())
                ->where('a.session_type', 'PRACTICE')
                ->whereNotNull('a.submitted_at')
                ->where('q.status', 'ACTIVE')
                ->whereIn('s.code', array_values($partCodes))
                ->whereNotNull('r.score')
                ->whereRaw("TRIM(r.text_response) <> ''")
                ->select('s.code as part_code', 'r.score')
                ->selectRaw(
                    'ROW_NUMBER() OVER (
                        PARTITION BY r.question_id
                        ORDER BY a.submitted_at DESC, r.response_id DESC
                    ) AS answer_rank'
                );

            $countsByCode = \Illuminate\Support\Facades\DB::query()
                ->fromSub($answers, 'ranked_answers')
                ->where('answer_rank', 1)
                ->where('score', 0)
                ->groupBy('part_code')
                ->select('part_code')
                ->selectRaw('COUNT(*) AS wrong_count')
                ->pluck('wrong_count', 'part_code');

            foreach ($partCodes as $part => $code) {
                $wrongCountsByPart[$part] = (int) $countsByCode->get($code, 0);
            }
        }

        return view('pages.luyen-tap-nghe', [
            'wrongCountsByPart' => $wrongCountsByPart,
        ]);
    }

    public function practice(Request $request): View|RedirectResponse
    {
        $filters = $request->validate([
            'part' => ['nullable', 'regex:/^(?:part\s*)?[1-4]$/i'],
            'count' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $part = isset($filters['part'])
            ? (int) substr((string) $filters['part'], -1)
            : null;

        $isReview = $request->query('mode') === 'review';
        $userId = $request->user()?->getAuthIdentifier();
        $count = (int) ($filters['count'] ?? ($part === null ? 10 : ($part >= 3 ? 21 : 20)));
        $ids = null;

        if ($isReview) {
            if ($userId === null) {
                return redirect()->guest(route('login'))
                    ->with('error', 'Vui lòng đăng nhập để ôn lại câu sai.');
            }

            $wrongIds = $this->historyService->getAccumulatedWrongQuestionIds(
                (int) $userId,
                sectionCode: $part === null ? null : 'PART'.$part,
            );

            if (empty($wrongIds)) {
                return redirect('/cai-thien')
                    ->with('practice_error', 'Bạn chưa có câu sai để ôn lại.');
            }

            $ids = collect($wrongIds)
                ->unique()
                ->shuffle()
                ->take($filters['count'] ?? 100)
                ->values()
                ->all();
        }

        $questions = $isReview
            ? $this->loadQuestions($part, $ids)
            : $this->selectListeningPracticeQuestions(
                $this->loadQuestions($part, null, PHP_INT_MAX),
                $count,
                $request->user()?->getAuthIdentifier(),
        );

        $runId = (string) Str::uuid();

        if ($questions !== []) {
            $runs = $request->session()->get('listening_practice_runs', []);
            $runs[$runId] = [
                'ids' => array_column($questions, 'id'),
                'started_at' => now()->timestamp,
                'user_id' => $userId,
                'part' => $part,
            ];

            $request->session()->put(
                'listening_practice_runs',
                array_slice($runs, -5, null, true),
            );
        }

        return view('pages.nghe-lam-bai', [
            'questions' => $this->questionsForView($questions),
            'partTitle' => $part === null ? 'Luyện nghe TOEIC' : self::PARTS[$part],
            'isReview' => $isReview,
            'runId' => $runId,
            'userAnswers' => $request->old('answers', []),
        ]);
    }

    public function submit(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'run_id' => ['required', 'uuid'],
            'answers' => ['sometimes', 'array'],
            'answers.*' => ['required', 'string', Rule::in(['A', 'B', 'C', 'D'])],
        ]);

        $runId = $input['run_id'];
        $session = $request->session();
        $userId = $request->user()?->getAuthIdentifier();
        $run = $session->get('listening_practice_runs.'.$runId);

        if (! $run || (string) $run['user_id'] !== (string) $userId) {
            if ($session->has('listening_practice_results.'.$runId)) {
                return redirect()->route('luyen-tap.nghe.ket-qua', ['run' => $runId]);
            }

            return redirect()->route('luyen-tap.nghe')
                ->with('practice_error', 'Phiên luyện tập đã hết. Hãy mở một bài nghe mới.');
        }

        $answers = $input['answers'] ?? [];
        $questions = $this->loadQuestions(null, $run['ids']);
        $questionsById = array_column($questions, null, 'id');

        if (count($questionsById) !== count($run['ids'])) {
            $session->forget('listening_practice_runs.'.$runId);

            return redirect()->route('luyen-tap.nghe')
                ->with('practice_error', 'Ngân hàng câu hỏi đã thay đổi. Hãy làm lại bài nghe.');
        }

        foreach ($answers as $id => $choice) {
            if (! isset($questionsById[$id]['options'][$choice])) {
                throw ValidationException::withMessages([
                    'answers' => 'Có lựa chọn không hợp lệ.',
                ]);
            }
        }

        $details = [];
        $correct = $incorrect = $unanswered = 0;

        foreach ($run['ids'] as $id) {
            $question = $questionsById[$id];
            $choice = $answers[$id] ?? null;

            $status = match (true) {
                $choice === null => 'unanswered',
                $choice === $question['correct'] => 'correct',
                default => 'incorrect',
            };

            $correct += (int) ($status === 'correct');
            $incorrect += (int) ($status === 'incorrect');
            $unanswered += (int) ($status === 'unanswered');

            $details[] = $question + [
                'selected' => $choice,
                'status' => $status,
            ];
        }

        $endedAt = now();
        $seconds = max(0, $endedAt->timestamp - $run['started_at']);
        $total = count($details);

        if ($userId !== null) {
            DB::transaction(function () use ($userId, $endedAt, $seconds, $details, $correct): void {
                $attemptId = DB::table('attempts')->insertGetId([
                    'user_id' => $userId,
                    'test_form_id' => null,
                    'session_type' => TestAttempt::SESSION_TYPE_PRACTICE,
                    'started_at' => $endedAt->copy()->subSeconds($seconds),
                    'ended_at' => $endedAt,
                    'submitted_at' => $endedAt,
                    'status' => TestAttempt::STATUS_COMPLETED,
                ], 'attempt_id');

                DB::table('attempt_response')->insert(array_map(
                    static fn (array $item): array => [
                        'attempt_id' => $attemptId,
                        'question_id' => $item['id'],
                        'text_response' => $item['selected'],
                        'score' => $item['status'] === 'correct' ? 1 : 0,
                        'submitted_at' => $endedAt,
                    ],
                    $details,
                ));

                DB::table('score_result')->insert([
                    'attempt_id' => $attemptId,
                    'listening_score' => $correct,
                    'total_score' => $correct,
                    'graded_at' => $endedAt,
                ]);
            });
        }

        $results = $session->get('listening_practice_results', []);
        $part = $run['part'] ?? null;
        $previous = '—';

        foreach (array_reverse($results) as $earlier) {
            if (
                isset($earlier['score_percent'])
                && ($earlier['part'] ?? null) === $part
                && (string) $earlier['user_id'] === (string) $userId
            ) {
                $previous = $earlier['score_percent'].'%';
                break;
            }
        }

        $results[$runId] = [
            'user_id' => $userId,
            'part' => $part,
            'part_name' => $part === null ? 'Luyện nghe TOEIC' : self::PARTS[$part],
            'retry' => array_filter([
                'part' => $part,
                'count' => min(100, $total),
            ], static fn ($value) => $value !== null),
            'details' => $this->questionsForView($details, showAnswers: true),
            'total' => $total,
            'correct_count' => $correct,
            'incorrect_count' => $incorrect,
            'unanswered_count' => $unanswered,
            'time_spent_text' => intdiv($seconds, 60).' phút '.($seconds % 60).' giây',
            'score_percent' => (int) round($correct * 100 / $total),
            'previous_percent' => $previous,
        ];

        $session->put('listening_practice_results', array_slice($results, -3, null, true));
        $session->put('listening_practice_latest_result', $runId);
        $session->forget('listening_practice_runs.'.$runId);

        return redirect()->route('luyen-tap.nghe.ket-qua', ['run' => $runId]);
    }

    public function result(Request $request): View|RedirectResponse
    {
        $runId = $request->query(
            'run',
            $request->session()->get('listening_practice_latest_result'),
        );

        $result = is_string($runId) && Str::isUuid($runId)
            ? $request->session()->get('listening_practice_results.'.$runId)
            : null;

        $userId = $request->user()?->getAuthIdentifier();

        if (! isset($result['details']) || (string) $result['user_id'] !== (string) $userId) {
            return redirect()->route('luyen-tap.nghe')
                ->with('practice_error', 'Hãy nộp bài nghe để xem kết quả.');
        }

        return view('pages.nghe-ket-qua', compact('result'));
    }

    /**
     * @param list<int>|null $ids
     * @return list<array<string, mixed>>
     */
    private function loadQuestions(?int $part, ?array $ids, ?int $limit = null): array
    {
        $codes = $part === null
            ? ['PART1', 'PART2', 'PART3', 'PART4']
            : ['PART'.$part];

        $query = DB::table('questions as q')
            ->join('exam_section as s', 's.section_id', '=', 'q.section_id')
            ->leftJoin('question_set as qs', 'qs.question_set_id', '=', 'q.question_set_id')
            ->where('q.status', 'ACTIVE')
            ->whereIn('s.code', $codes)
            ->select([
                'q.question_id as id',
                'q.section_id',
                'q.question_set_id',
                's.code',
                'q.content',
                'q.explanation',
                'qs.media_url',
                'qs.media_type',
                'qs.audio_url',
                'qs.transcript',
            ])
            ->orderBy('s.sequence_no')
            ->orderBy('q.section_id')
            ->orderByRaw('COALESCE(q.question_set_id, q.question_id)')
            ->orderBy('q.question_id');

        if ($ids !== null) {
            $rows = (clone $query)->whereIn('q.question_id', $ids)->get();
        } else {
            $rows = (clone $query)->limit($limit ?? 20)->get();
            $last = $rows->last();

            // Lấy hết các câu khi giới hạn rơi giữa một nhóm Part 3 hoặc 4.
            if (
                $last
                && in_array(strtoupper($last->code), ['PART3', 'PART4'], true)
                && $last->question_set_id !== null
            ) {
                $remaining = (clone $query)
                    ->where('q.section_id', $last->section_id)
                    ->where('q.question_set_id', $last->question_set_id)
                    ->where('q.question_id', '>', $last->id)
                    ->get();

                $rows = $rows->concat($remaining);
            }
        }

        if ($rows->isEmpty()) {
            return [];
        }

        $choices = DB::table('answer_option')
            ->whereIn('question_id', $rows->pluck('id')->all())
            ->orderBy('label')
            ->get(['question_id', 'label', 'content', 'is_correct'])
            ->groupBy('question_id');

        $questions = [];

        foreach ($rows as $row) {
            $partNumber = (int) substr($row->code, -1);
            $labels = $partNumber === 2 ? ['A', 'B', 'C'] : ['A', 'B', 'C', 'D'];
            $options = [];
            $correct = [];

            foreach ($choices->get($row->id, []) as $option) {
                $label = strtoupper(trim($option->label));
                $options[$label] = trim($option->content);

                if ((int) $option->is_correct === 1) {
                    $correct[] = $label;
                }
            }

            if (
                array_diff($labels, array_keys($options))
                || count($correct) !== 1
                || ! in_array($correct[0], $labels, true)
            ) {
                continue;
            }

            $options = array_intersect_key($options, array_flip($labels));
            ksort($options);

            if ($partNumber >= 3 && in_array('', $options, true)) {
                continue;
            }

            $content = trim($row->content);
            $mediaType = strtoupper(trim((string) $row->media_type));

            $audio = $this->mediaUrl($row->audio_url)
                ?? ($mediaType === 'AUDIO' ? $this->mediaUrl($row->media_url) : null);

            $image = $mediaType === 'IMAGE' || ($partNumber === 1 && $mediaType !== 'AUDIO')
                ? $this->mediaUrl($row->media_url)
                : null;

            $clips = $this->speechClips(
                $partNumber,
                $content,
                $options,
                (string) $row->transcript,
            );

            $grouped = $partNumber >= 3 && $row->question_set_id !== null;

            $questions[] = [
                'id' => (int) $row->id,
                'part' => $partNumber,
                'group' => $grouped
                    ? 'set-'.$row->section_id.'-'.$row->question_set_id
                    : 'question-'.$row->id,
                'content' => $content,
                'options' => $options,
                'correct' => $correct[0],
                'explanation' => trim((string) $row->explanation),
                'audio' => $audio,
                'image' => $image,
                'clips' => $clips,
            ];
        }

        return $questions;
    }

    private function speechClips(int $part, string $content, array $options, string $transcript): array
    {
        if (trim($transcript) !== '') {
            $lines = preg_split('/\R/u', trim($transcript), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $clips = [];

            foreach ($lines as $line) {
                $text = preg_replace(
                    '/^\s*(?:man|woman|speaker\s+[a-z0-9]+)\s*:\s*/i',
                    '',
                    trim($line),
                );

                if ($text !== '') {
                    $clips[] = [
                        'speaker' => $part === 3 ? count($clips) % 2 : 0,
                        'text' => $text,
                    ];
                }
            }

            if ($clips !== []) {
                return $clips;
            }
        }

        if ($part >= 3 || ($part === 2 && $content === '') || in_array('', $options, true)) {
            return [];
        }

        $clips = $part === 2 ? [['speaker' => 0, 'text' => $content]] : [];

        foreach ($options as $letter => $text) {
            $clips[] = [
                'speaker' => $part === 2 ? 1 : 0,
                'text' => 'Option '.$letter.'. '.$text,
            ];
        }

        return $clips;
    }

    private function mediaUrl(?string $value): ?string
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

        if (! str_starts_with($value, '/') && Storage::disk('public')->exists($path)) {
            return asset('storage/'.$path);
        }

        return asset($path);
    }

    private function questionsForView(array $questions, bool $showAnswers = false): array
    {
        $readAloudByGroup = [];

        foreach ($questions as $index => $question) {
            if ($question['part'] < 3) {
                continue;
            }

            $group = $question['group'];
            $number = $index + 1;
            $readAloudByGroup[$group][] = 'Question '.$number.'. '.$question['content'];

            foreach ($question['options'] as $letter => $text) {
                $readAloudByGroup[$group][] = 'Option '.$letter.'. '.$text;
            }
        }

        $items = [];

        foreach ($questions as $index => $question) {
            $part = $question['part'];

            $item = [
                'id' => $question['id'],
                'question_number' => $index + 1,
                'part_number' => $part,
                'part' => self::PARTS[$part],
                'content' => $showAnswers || $part >= 3 ? $question['content'] : '',
                'options' => $showAnswers || $part >= 3
                    ? $question['options']
                    : array_fill_keys(array_keys($question['options']), ''),
                'image' => $question['image'],
                'audio_url' => $question['audio'],
                'audio_key' => $question['group'],
                'clips' => $question['clips'],
                'read_aloud' => $readAloudByGroup[$question['group']] ?? [],
            ];

            if ($showAnswers) {
                $item += [
                    'correct_answer' => $question['correct'],
                    'user_answer' => $question['selected'],
                    'status' => $question['status'],
                    'explanation' => $question['explanation'],
                    'transcript' => array_column($question['clips'], 'text'),
                ];
            }

            $items[] = $item;
        }

        return $items;
    }

    private function selectListeningPracticeQuestions(
        array $bank,
        int $count,
        int|string|null $userId
    ): array {
        if ($bank === [] || $count < 1) {
            return [];
        }

        $history = collect();

        if ($userId !== null) {
            $history = \Illuminate\Support\Facades\DB::table('attempt_response as r')
                ->join('attempts as a', 'a.attempt_id', '=', 'r.attempt_id')
                ->where('a.user_id', $userId)
                ->where('a.session_type', 'PRACTICE')
                ->whereNotNull('a.submitted_at')
                ->whereNotNull('r.score')
                ->whereRaw("TRIM(r.text_response) <> ''")
                ->whereIn('r.question_id', array_column($bank, 'id'))
                ->groupBy('r.question_id')
                ->select('r.question_id')
                ->selectRaw(
                    'SUM(CASE WHEN r.score = 0 THEN 1 ELSE 0 END) AS wrong_count'
                )
                ->get()
                ->keyBy('question_id');
        }

        $groups = [];

        foreach ($bank as $question) {
            $questionId = (int) $question['id'];
            $groupKey = $question['group'] ?? 'question-'.$questionId;
            $answerHistory = $history->get($questionId);

            $groups[$groupKey] ??= [
                'questions' => [],
                'has_new_question' => false,
                'wrong_count' => 0,
            ];

            $groups[$groupKey]['questions'][] = $question;
            $groups[$groupKey]['has_new_question'] =
                $groups[$groupKey]['has_new_question'] || $answerHistory === null;
            $groups[$groupKey]['wrong_count'] += (int) ($answerHistory->wrong_count ?? 0);
        }

        $groups = array_values($groups);
        shuffle($groups);

        $newGroups = array_values(array_filter(
            $groups,
            static fn (array $group): bool => $group['has_new_question']
        ));

        if ($newGroups !== []) {
            $groups = $newGroups;
        } else {
            $wrongGroups = array_values(array_filter(
                $groups,
                static fn (array $group): bool => $group['wrong_count'] > 0
            ));

            if ($wrongGroups !== []) {
                usort(
                    $wrongGroups,
                    static fn (array $first, array $second): int =>
                        $second['wrong_count'] <=> $first['wrong_count']
                );

                $groups = $wrongGroups;
            }
        }

        $selected = [];

        foreach ($groups as $group) {
            foreach ($group['questions'] as $question) {
                $selected[] = $question;
            }

            if (count($selected) >= $count) {
                break;
            }
        }

        return $selected;
    }
}
