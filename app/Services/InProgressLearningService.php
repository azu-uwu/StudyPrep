<?php

namespace App\Services;

use App\Models\AttemptResponse;
use App\Models\Question;
use App\Models\TestAttempt;
use App\Models\TestForm;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class InProgressLearningService
{
    /**
     * Lấy danh sách các mục học đang làm dang dở gần nhất của người dùng.
     *
     * @return array<int, array{
     *     title: string,
     *     meta: string,
     *     progress_pct: int,
     *     url: string,
     *     icon_type: string
     * }>
     */
    public function getRecentInProgressItems(int $userId, int $limit = 3): array
    {
        if ($userId <= 0 || $limit <= 0) {
            return [];
        }

        $items = array_merge(
            $this->collectInProgressAttemptItems($userId),
            $this->collectInProgressVocabularyItems($userId)
        );

        usort($items, static function (array $first, array $second): int {
            $timeComparison = $second['sort_timestamp'] <=> $first['sort_timestamp'];
            if ($timeComparison !== 0) {
                return $timeComparison;
            }

            return $second['sort_id'] <=> $first['sort_id'];
        });

        return array_map(
            static fn (array $item): array => [
                'title' => $item['title'],
                'meta' => $item['meta'],
                'progress_pct' => $item['progress_pct'],
                'url' => $item['url'],
                'icon_type' => $item['icon_type'],
            ],
            array_slice($items, 0, $limit)
        );
    }

    /**
     * Thu thập các lượt luyện tập và đề thi thử đang ở trạng thái IN_PROGRESS.
     *
     * @return array<int, array{
     *     title: string,
     *     meta: string,
     *     progress_pct: int,
     *     url: string,
     *     icon_type: string,
     *     sort_timestamp: int,
     *     sort_id: int
     * }>
     */
    private function collectInProgressAttemptItems(int $userId): array
    {
        if (! Schema::hasTable('attempts') || ! Schema::hasTable('attempt_response')) {
            return [];
        }

        $hasTestForms = Schema::hasTable('test_form') && Schema::hasTable('test_blueprint');

        $relations = [
            'attemptResponses' => static function ($query): void {
                $query->orderBy('sequence_no', 'asc')
                    ->with('question.section.skill');
            },
        ];

        if ($hasTestForms) {
            $relations[] = 'testForm.blueprint';
        }

        $attempts = TestAttempt::query()
            ->where('user_id', $userId)
            ->where('status', TestAttempt::STATUS_IN_PROGRESS)
            ->with($relations)
            ->orderByDesc('started_at')
            ->orderByDesc('attempt_id')
            ->get();

        if ($attempts->isEmpty()) {
            return [];
        }

        $testFormIds = $attempts
            ->pluck('test_form_id')
            ->filter(static fn ($id): bool => $id !== null)
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $latestCompletedByForm = [];
        $formQuestionCounts = [];

        if (! empty($testFormIds)) {
            $latestCompletedByForm = TestAttempt::query()
                ->where('user_id', $userId)
                ->whereIn('test_form_id', $testFormIds)
                ->whereIn('status', [TestAttempt::STATUS_COMPLETED, 'SUBMITTED'])
                ->groupBy('test_form_id')
                ->select('test_form_id')
                ->selectRaw('MAX(started_at) as latest_started_at')
                ->pluck('latest_started_at', 'test_form_id')
                ->all();

            if (Schema::hasTable('test_form_question') && Schema::hasTable('questions')) {
                $formQuestionCounts = DB::table('test_form_question as tfq')
                    ->join('questions as q', 'q.question_id', '=', 'tfq.question_id')
                    ->whereIn('tfq.test_form_id', $testFormIds)
                    ->where('q.status', Question::STATUS_ACTIVE)
                    ->groupBy('tfq.test_form_id')
                    ->select('tfq.test_form_id')
                    ->selectRaw('COUNT(*) as question_count')
                    ->pluck('question_count', 'tfq.test_form_id')
                    ->map(static fn ($count): int => (int) $count)
                    ->all();
            }
        }

        $items = [];

        foreach ($attempts as $attempt) {
            $mapped = $attempt->test_form_id !== null
                ? $this->mapMockTestAttempt($attempt, $latestCompletedByForm, $formQuestionCounts)
                : $this->mapPracticeAttempt($attempt);

            if ($mapped !== null) {
                $items[] = $mapped;
            }
        }

        return $items;
    }

    /**
     * Chuẩn hóa dữ liệu một lượt thi thử đang làm dở.
     *
     * @param  array<int, mixed>  $latestCompletedByForm
     * @param  array<int, int>  $formQuestionCounts
     * @return array{
     *     title: string,
     *     meta: string,
     *     progress_pct: int,
     *     url: string,
     *     icon_type: string,
     *     sort_timestamp: int,
     *     sort_id: int
     * }|null
     */
    private function mapMockTestAttempt(
        TestAttempt $attempt,
        array $latestCompletedByForm,
        array $formQuestionCounts
    ): ?array {
        $testForm = $attempt->testForm;
        if (! $testForm) {
            return null;
        }

        $testFormId = (int) $attempt->test_form_id;
        $latestCompletedAt = $latestCompletedByForm[$testFormId] ?? null;

        if ($latestCompletedAt !== null && $attempt->started_at !== null) {
            if ($attempt->started_at->lte(Carbon::parse((string) $latestCompletedAt))) {
                return null;
            }
        }

        $examType = (string) ($testForm->blueprint?->exam_type ?? TestForm::EXAM_TYPE_LR);
        $definition = ExamSampleDataService::BLUEPRINTS[$examType] ?? ExamSampleDataService::BLUEPRINTS[TestForm::EXAM_TYPE_LR];
        $totalMinutes = (int) ($definition['total_time'] ?? 120);

        if ($attempt->started_at !== null && $attempt->started_at->lt(now()->subMinutes($totalMinutes + 30))) {
            return null;
        }

        $responses = $attempt->attemptResponses;
        $totalCount = $responses->count();
        $answeredCount = 0;

        if ($totalCount > 0) {
            $answeredCount = $responses->filter(fn (AttemptResponse $response): bool => $this->isResponseFilled($response))->count();
        } else {
            $sessionQuestionIds = session("attempt_{$attempt->attempt_id}_question_ids");
            if (is_array($sessionQuestionIds) && ! empty($sessionQuestionIds)) {
                $totalCount = count($sessionQuestionIds);
            } else {
                $totalCount = $formQuestionCounts[$testFormId] ?? 0;
            }
        }

        if ($totalCount <= 0) {
            return null;
        }

        $modeLabel = $attempt->session_type === TestAttempt::SESSION_TYPE_PARTIAL
            ? 'Luyện từng phần'
            : 'Full Test';

        return [
            'title' => 'Thi thử: '.$testForm->title.' ('.$modeLabel.')',
            'meta' => "Bài thi đang làm dở • {$answeredCount}/{$totalCount} câu",
            'progress_pct' => $this->calculateProgressPercent($answeredCount, $totalCount),
            'url' => route('thi-thu.giao-dien-thi', $attempt->attempt_id),
            'icon_type' => 'exam',
            'sort_timestamp' => $attempt->started_at?->timestamp ?? 0,
            'sort_id' => (int) $attempt->attempt_id,
        ];
    }

    /**
     * Chuẩn hóa dữ liệu một lượt luyện tập kỹ năng đang làm dở.
     *
     * @return array{
     *     title: string,
     *     meta: string,
     *     progress_pct: int,
     *     url: string,
     *     icon_type: string,
     *     sort_timestamp: int,
     *     sort_id: int
     * }|null
     */
    private function mapPracticeAttempt(TestAttempt $attempt): ?array
    {
        $responses = $attempt->attemptResponses;
        if ($responses->isEmpty()) {
            return null;
        }

        $firstSection = $responses->first()?->question?->section;
        if (! $firstSection) {
            return null;
        }

        $sectionCode = strtoupper((string) $firstSection->code);
        $skillCode = strtoupper((string) ($firstSection->skill?->code ?? ''));
        $totalCount = $responses->count();
        $answeredCount = $responses->filter(fn (AttemptResponse $response): bool => $this->isResponseFilled($response))->count();

        if ($skillCode === 'WRT' || str_starts_with($sectionCode, 'WRITING_')) {
            if ($answeredCount === 0) {
                return null;
            }

            $title = match ($sectionCode) {
                'WRITING_T1' => 'Viết: Part 1 – Viết câu theo hình',
                'WRITING_T2' => 'Viết: Part 2 – Trả lời email',
                'WRITING_T3' => 'Viết: Part 3 – Viết bài luận',
                default => 'Viết: '.($firstSection->name ?: 'Luyện viết'),
            };

            return [
                'title' => $title,
                'meta' => "Bài đang học dang dở • {$answeredCount}/{$totalCount} câu",
                'progress_pct' => $this->calculateProgressPercent($answeredCount, $totalCount),
                'url' => route('luyen-tap.viet.lam-bai', ['attempt' => $attempt->attempt_id]),
                'icon_type' => 'viet',
                'sort_timestamp' => $attempt->started_at?->timestamp ?? 0,
                'sort_id' => (int) $attempt->attempt_id,
            ];
        }

        if ($skillCode === 'RC' || in_array($sectionCode, ['PART5', 'PART6', 'PART7'], true)) {
            $title = match ($sectionCode) {
                'PART5' => 'Đọc: Part 5 – Hoàn thành câu',
                'PART6' => 'Đọc: Part 6 – Hoàn thành đoạn văn',
                'PART7' => 'Đọc: Part 7 – Đọc hiểu đoạn văn',
                default => 'Đọc: '.($firstSection->name ?: $sectionCode),
            };

            return [
                'title' => $title,
                'meta' => "Bài đang học dang dở • {$answeredCount}/{$totalCount} câu",
                'progress_pct' => $this->calculateProgressPercent($answeredCount, $totalCount),
                'url' => route('luyen-tap.doc.tiep-tuc', ['attempt_id' => $attempt->attempt_id]),
                'icon_type' => 'doc',
                'sort_timestamp' => $attempt->started_at?->timestamp ?? 0,
                'sort_id' => (int) $attempt->attempt_id,
            ];
        }

        if ($skillCode === 'LC' || in_array($sectionCode, ['PART1', 'PART2', 'PART3', 'PART4'], true)) {
            $partNumber = (int) substr($sectionCode, -1);
            $title = match ($sectionCode) {
                'PART1' => 'Nghe: Part 1 – Mô tả hình',
                'PART2' => 'Nghe: Part 2 – Hỏi và đáp',
                'PART3' => 'Nghe: Part 3 – Hội thoại',
                'PART4' => 'Nghe: Part 4 – Bài nói ngắn',
                default => 'Nghe: '.($firstSection->name ?: $sectionCode),
            };

            return [
                'title' => $title,
                'meta' => "Bài đang học dang dở • {$answeredCount}/{$totalCount} câu",
                'progress_pct' => $this->calculateProgressPercent($answeredCount, $totalCount),
                'url' => route('luyen-tap.nghe.lam-bai', ['part' => $partNumber > 0 ? $partNumber : 1]),
                'icon_type' => 'nghe',
                'sort_timestamp' => $attempt->started_at?->timestamp ?? 0,
                'sort_id' => (int) $attempt->attempt_id,
            ];
        }

        if ($skillCode === 'SPK' || str_starts_with($sectionCode, 'SPK_')) {
            $partNumber = (int) preg_replace('/\D+/', '', $sectionCode);

            return [
                'title' => 'Nói: '.($firstSection->name ?: 'Part '.($partNumber > 0 ? $partNumber : 1)),
                'meta' => "Bài đang học dang dở • {$answeredCount}/{$totalCount} câu",
                'progress_pct' => $this->calculateProgressPercent($answeredCount, $totalCount),
                'url' => route('luyen-tap.noi.phat-am', ['part' => $partNumber > 0 ? $partNumber : 1]),
                'icon_type' => 'noi',
                'sort_timestamp' => $attempt->started_at?->timestamp ?? 0,
                'sort_id' => (int) $attempt->attempt_id,
            ];
        }

        return null;
    }

    /**
     * Thu thập các chủ đề từ vựng mà người dùng đã học nhưng chưa hoàn thành toàn bộ.
     *
     * @return array<int, array{
     *     title: string,
     *     meta: string,
     *     progress_pct: int,
     *     url: string,
     *     icon_type: string,
     *     sort_timestamp: int,
     *     sort_id: int
     * }>
     */
    private function collectInProgressVocabularyItems(int $userId): array
    {
        if (
            ! Schema::hasTable('topics')
            || ! Schema::hasTable('vocabularies')
            || ! Schema::hasTable('user_vocabulary')
        ) {
            return [];
        }

        $rows = DB::table('topics as t')
            ->join('vocabularies as v', 'v.topic_id', '=', 't.topic_id')
            ->leftJoin('user_vocabulary as uv', static function ($join) use ($userId): void {
                $join->on('uv.vocabulary_id', '=', 'v.vocabulary_id')
                    ->where('uv.user_id', '=', $userId);
            })
            ->where(static function ($query) use ($userId): void {
                $query->whereNull('t.user_id')
                    ->orWhere('t.user_id', $userId);
            })
            ->groupBy('t.topic_id', 't.name')
            ->select('t.topic_id', 't.name')
            ->selectRaw('COUNT(DISTINCT v.vocabulary_id) AS total_words')
            ->selectRaw('COUNT(DISTINCT uv.user_voca_id) AS practiced_words')
            ->selectRaw('SUM(CASE WHEN uv.is_done = 1 THEN 1 ELSE 0 END) AS done_words')
            ->selectRaw('MAX(uv.learned_at) AS last_learned_at')
            ->selectRaw('MAX(uv.user_voca_id) AS last_user_voca_id')
            ->havingRaw('COUNT(DISTINCT v.vocabulary_id) > 0')
            ->havingRaw('COUNT(DISTINCT uv.user_voca_id) > 0')
            ->havingRaw('SUM(CASE WHEN uv.is_done = 1 THEN 1 ELSE 0 END) < COUNT(DISTINCT v.vocabulary_id)')
            ->get();

        $items = [];

        foreach ($rows as $row) {
            $totalWords = (int) $row->total_words;
            $doneWords = (int) $row->done_words;

            $items[] = [
                'title' => 'Từ vựng: '.$row->name,
                'meta' => "Chủ đề đang học dang dở • {$doneWords}/{$totalWords} từ",
                'progress_pct' => $this->calculateProgressPercent($doneWords, $totalWords),
                'url' => route('tu-vung.show', ['topicId' => $row->topic_id]),
                'icon_type' => 'vocab',
                'sort_timestamp' => $row->last_learned_at !== null
                    ? Carbon::parse((string) $row->last_learned_at)->timestamp
                    : 0,
                'sort_id' => (int) ($row->last_user_voca_id ?? $row->topic_id),
            ];
        }

        return $items;
    }

    private function isResponseFilled(AttemptResponse $response): bool
    {
        return trim((string) $response->text_response) !== ''
            || trim((string) $response->media_url) !== '';
    }

    private function calculateProgressPercent(int $completed, int $total): int
    {
        if ($total <= 0) {
            return 0;
        }

        return max(0, min(100, (int) round(($completed / $total) * 100)));
    }
}
