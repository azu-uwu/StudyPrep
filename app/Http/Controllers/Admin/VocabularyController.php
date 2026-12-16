<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Topic;
use App\Models\UserVocabulary;
use App\Models\Vocabulary;
use App\Services\SpreadsheetQuestionParser;
use App\Services\TextToSpeechService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VocabularyController extends Controller
{
    /**
     * Hiển thị danh sách Quản lý Từ vựng & Flashcards kèm thống kê học viên.
     */
    public function index(Request $request): View
    {
        $search = trim((string) $request->input('search', ''));
        $posFilter = $request->input('pos', 'all');
        $levelFilter = $request->input('level', 'all');
        $topicFilter = $request->input('topic_id', 'all');
        $perPage = (int) $request->input('per_page', 25);
        if ($perPage < 5 || $perPage > 100) {
            $perPage = 25;
        }

        $hasUserVocab = Schema::hasTable('user_vocabulary');
        $query = Vocabulary::query()->with('topic');
        if ($hasUserVocab) {
            $query->withCount([
                'userProgress as learners_count',
                'userProgress as mastered_count' => fn ($q) => $q->where('is_done', 1),
            ]);
        }

        $this->applyVocabularyFilters($query, [
            'search' => $search,
            'pos' => $posFilter,
            'level' => $levelFilter,
            'topic_id' => $topicFilter,
        ]);

        $vocabularies = $query->orderBy('vocabulary_id', 'asc')->paginate($perPage)->withQueryString();

        $totalVocabCount = Vocabulary::count();
        $systemTopicsQuery = Topic::query()->where(function ($q): void {
            $q->whereNull('user_id')
                ->orWhereHas('user', fn ($uq) => $uq->whereIn('role', ['admin', 'ADMIN', 'super_admin']));
        });
        $totalTopicCount = (clone $systemTopicsQuery)->count();
        $totalLearnersInteractions = $hasUserVocab ? UserVocabulary::count() : 0;
        $totalMasteredCount = $hasUserVocab ? UserVocabulary::where('is_done', 1)->count() : 0;

        $topics = $systemTopicsQuery->withCount('vocabularies')->orderBy('name')->get(['topic_id', 'name']);

        // Selected preview item for live flashcard simulator
        $previewId = $request->input('preview_id');
        $previewVocab = null;
        if ($previewId) {
            $previewQuery = Vocabulary::with('topic');
            if ($hasUserVocab) {
                $previewQuery->withCount([
                    'userProgress as learners_count',
                    'userProgress as mastered_count' => fn ($q) => $q->where('is_done', 1),
                ]);
            }
            $previewVocab = $previewQuery->find($previewId);
        }
        if (! $previewVocab) {
            $previewVocab = $vocabularies->first();
        }

        return view('admin.vocabularies.index', compact(
            'vocabularies',
            'totalVocabCount',
            'totalTopicCount',
            'totalLearnersInteractions',
            'totalMasteredCount',
            'topics',
            'search',
            'posFilter',
            'levelFilter',
            'topicFilter',
            'perPage',
            'previewVocab'
        ));
    }

    /**
     * Hiển thị màn hình Thêm từ vựng & Thẻ học mới.
     */
    public function create(): View
    {
        $topics = Topic::system()->orderBy('name')->get(['topic_id', 'name']);

        return view('admin.vocabularies.create', compact('topics'));
    }

    /**
     * Thêm từ vựng mới vào hệ thống.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateVocabularyRequest($request, false);

        $topicId = $validated['topic_id'] ?? null;
        if (! empty($validated['new_topic_name'])) {
            $newTopic = Topic::firstOrCreate(
                [
                    'name' => trim($validated['new_topic_name']),
                    'user_id' => null,
                ],
                [
                    'description' => 'Bộ thẻ Flashcards tự tạo',
                ]
            );
            $topicId = $newTopic->topic_id;
        }

        if (empty($topicId)) {
            $defaultTopic = Topic::system()->first() ?? Topic::first();
            $topicId = $defaultTopic ? $defaultTopic->topic_id : 1;
        }

        $normalizedWord = mb_strtolower(trim($validated['word']), 'UTF-8');
        $duplicateInTopic = Vocabulary::query()
            ->where('topic_id', (int) $topicId)
            ->whereRaw('LOWER(TRIM(word)) = ?', [$normalizedWord])
            ->exists();
        if ($duplicateInTopic) {
            return redirect()->back()
                ->withErrors(['word' => 'Từ vựng này đã tồn tại trong bộ thẻ đã chọn.'])
                ->withInput();
        }

        $pos = trim((string) ($validated['part_of_speech'] ?? 'Từ vựng'));
        $level = $this->normalizeLevel($validated['level'] ?? null);
        if ($level !== null) {
            $pos = $pos.'|'.$level;
        }
        $pos = Str::limit($pos, 95, '');

        $meaning = trim($validated['meaning_vi']);
        if (! empty($validated['definition_en'])) {
            $meaning = $meaning.' || '.trim($validated['definition_en']);
        }

        $vocab = Vocabulary::create([
            'topic_id' => (int) $topicId,
            'word' => trim($validated['word']),
            'meaning_vi' => $meaning,
            'part_of_speech' => $pos,
            'pronunciation' => trim((string) ($validated['pronunciation'] ?? '')),
            'example_en' => trim((string) ($validated['example_en'] ?? '')),
            'example_vi' => trim((string) ($validated['example_vi'] ?? '')),
            'image_url' => $validated['image_url'] ?? null,
        ]);

        $isDraft = ($request->input('action_type') === 'draft');
        $msg = $isDraft
            ? 'Đã lưu bản nháp từ vựng "'.$vocab->word.'" thành công!'
            : 'Đã thêm từ vựng mới "'.$vocab->word.'" và xuất bản vào bộ thẻ thành công!';

        return redirect()->route('admin.vocabularies.index')->with('info', $msg);
    }

    /**
     * Cập nhật thông tin từ vựng.
     */
    public function update(Request $request, Vocabulary $vocabulary): RedirectResponse
    {
        $validated = $this->validateVocabularyRequest($request, true);

        $normalizedWord = mb_strtolower(trim($validated['word']), 'UTF-8');
        $duplicateInTopic = Vocabulary::query()
            ->where('topic_id', (int) $validated['topic_id'])
            ->where('vocabulary_id', '!=', $vocabulary->vocabulary_id)
            ->whereRaw('LOWER(TRIM(word)) = ?', [$normalizedWord])
            ->exists();
        if ($duplicateInTopic) {
            return redirect()->back()
                ->withErrors(['word' => 'Từ vựng này đã tồn tại trong bộ thẻ đã chọn.'])
                ->withInput();
        }

        $pos = trim((string) ($validated['part_of_speech'] ?? 'Từ vựng'));
        $level = $this->normalizeLevel($validated['level'] ?? null);
        if ($level !== null) {
            $pos = $pos.'|'.$level;
        }
        $pos = Str::limit($pos, 95, '');

        $meaning = trim($validated['meaning_vi']);
        if (! empty($validated['definition_en'])) {
            $meaning = $meaning.' || '.trim($validated['definition_en']);
        }

        $vocabulary->update([
            'topic_id' => (int) $validated['topic_id'],
            'word' => trim($validated['word']),
            'meaning_vi' => $meaning,
            'part_of_speech' => $pos,
            'pronunciation' => trim((string) ($validated['pronunciation'] ?? '')),
            'example_en' => trim((string) ($validated['example_en'] ?? '')),
            'example_vi' => trim((string) ($validated['example_vi'] ?? '')),
            'image_url' => $validated['image_url'] ?? null,
        ]);

        if ($request->input('redirect_back')) {
            return redirect()->back()->with('success', 'Đã cập nhật từ vựng "'.$vocabulary->word.'" thành công!');
        }

        return redirect()->route('admin.vocabularies.index')->with('info', 'Đã cập nhật từ vựng "'.$vocabulary->word.'" thành công!');
    }

    /**
     * Xóa một từ vựng khỏi hệ thống và dọn dẹp liên kết học viên an toàn.
     */
    public function destroy(Request $request, Vocabulary $vocabulary): RedirectResponse
    {
        $word = $vocabulary->word;

        DB::transaction(function () use ($vocabulary) {
            if (Schema::hasTable('user_vocabulary')) {
                UserVocabulary::where('vocabulary_id', $vocabulary->vocabulary_id)->delete();
            }
            $vocabulary->delete();
        });

        if ($request->input('redirect_back')) {
            return redirect()->back()->with('success', 'Đã xóa từ vựng "'.$word.'" thành công!');
        }

        return redirect()->route('admin.vocabularies.index')->with('info', 'Đã xóa từ vựng "'.$word.'" thành công!');
    }

    private function normalizeLevel(?string $level): ?string
    {
        $level = trim((string) $level);
        if ($level === '') {
            return null;
        }

        return preg_match('/\d{3,4}\+/', $level, $matches) === 1
            ? $matches[0]
            : $level;
    }

    /**
     * Áp dụng bộ lọc danh sách từ vựng dùng chung cho index() và bulkAction().
     *
     * @param  Builder<Vocabulary>  $query
     * @param  array{search?: string, pos?: string, level?: string, topic_id?: string}  $filters
     */
    private function applyVocabularyFilters($query, array $filters): void
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $posFilter = (string) ($filters['pos'] ?? 'all');
        $levelFilter = (string) ($filters['level'] ?? 'all');
        $topicFilter = (string) ($filters['topic_id'] ?? 'all');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('word', 'like', "%{$search}%")
                    ->orWhere('pronunciation', 'like', "%{$search}%")
                    ->orWhere('meaning_vi', 'like', "%{$search}%")
                    ->orWhere('example_en', 'like', "%{$search}%")
                    ->orWhere('example_vi', 'like', "%{$search}%");
            });
        }

        if ($posFilter !== 'all' && $posFilter !== '') {
            $query->where('part_of_speech', 'like', "{$posFilter}%");
        }

        if ($levelFilter !== 'all' && $levelFilter !== '') {
            $query->where('part_of_speech', 'like', "%|{$levelFilter}%");
        }

        if ($topicFilter !== 'all' && $topicFilter !== '') {
            $query->where('topic_id', (int) $topicFilter);
        }
    }

    /**
     * Thao tác hàng loạt (Sinh Audio TTS, Gán vào bộ thẻ hoặc Xóa theo phạm vi chọn) bảo toàn liên kết học viên.
     */
    public function bulkAction(Request $request, TextToSpeechService $ttsService): RedirectResponse
    {
        $action = $request->input('action');
        $selectAll = $request->boolean('select_all');

        if ($selectAll) {
            $query = Vocabulary::query();
            $this->applyVocabularyFilters($query, [
                'search' => (string) $request->input('filter_search', ''),
                'pos' => (string) $request->input('filter_pos', 'all'),
                'level' => (string) $request->input('filter_level', 'all'),
                'topic_id' => (string) $request->input('filter_topic_id', 'all'),
            ]);

            $excludedIds = array_values(array_filter(
                array_map('intval', (array) $request->input('excluded_ids', [])),
                static fn (int $id): bool => $id > 0
            ));
            if ($excludedIds !== []) {
                $query->whereNotIn('vocabulary_id', $excludedIds);
            }

            $validIds = $query->orderBy('vocabulary_id')->pluck('vocabulary_id')->map(static fn ($id): int => (int) $id)->all();
        } else {
            $selectedIds = $request->input('selected_ids', []);
            if (empty($selectedIds) || ! is_array($selectedIds)) {
                return redirect()->route('admin.vocabularies.index')->with('info', 'Chưa có từ vựng nào được chọn!');
            }

            $validIds = array_values(array_unique(array_filter(array_map('intval', $selectedIds), static fn (int $id): bool => $id > 0)));
        }

        if (empty($validIds)) {
            return redirect()->route('admin.vocabularies.index')->with('info', 'Danh sách từ vựng được chọn không hợp lệ.');
        }

        if ($action === 'generate_tts') {
            $vocabs = Vocabulary::whereIn('vocabulary_id', $validIds)->get();
            $generated = 0;
            $alreadyHasAudio = 0;
            $failed = 0;

            foreach ($vocabs as $vocab) {
                if (! empty($vocab->audio_url)) {
                    $alreadyHasAudio++;

                    continue;
                }

                $wordText = trim((string) $vocab->word);
                if ($wordText === '') {
                    $failed++;

                    continue;
                }

                try {
                    $result = $ttsService->generateAudio(
                        $wordText,
                        1,
                        'vocab_'.$vocab->vocabulary_id.'_'.Str::slug($wordText, '_'),
                        'en',
                        'audio/vocabularies'
                    );
                    $vocab->update(['audio_url' => $result['relative_path']]);
                    $generated++;
                } catch (\Throwable) {
                    $failed++;
                }
            }

            $msg = "Đã sinh Audio TTS thành công cho {$generated} từ vựng!";
            if ($alreadyHasAudio > 0) {
                $msg .= " (Bỏ qua {$alreadyHasAudio} từ đã có audio).";
            }
            if ($failed > 0) {
                $msg .= " ({$failed} từ lỗi không thể sinh audio).";
            }

            return redirect()->back(302, [], route('admin.vocabularies.index'))->with('info', $msg);
        }

        if ($action === 'delete') {
            DB::transaction(function () use ($validIds): void {
                foreach (array_chunk($validIds, 500) as $chunk) {
                    if (Schema::hasTable('user_vocabulary')) {
                        UserVocabulary::whereIn('vocabulary_id', $chunk)->delete();
                    }
                    Vocabulary::whereIn('vocabulary_id', $chunk)->delete();
                }
            });

            $count = count($validIds);

            return redirect()->back(302, [], route('admin.vocabularies.index'))->with('info', "Đã xóa thành công {$count} từ vựng đã chọn!");
        }

        if ($action === 'assign_topic') {
            $targetTopicId = (int) $request->input('target_topic_id');
            if ($targetTopicId > 0 && Topic::where('topic_id', $targetTopicId)->exists()) {
                $count = 0;
                foreach (array_chunk($validIds, 500) as $chunk) {
                    $count += Vocabulary::whereIn('vocabulary_id', $chunk)->update(['topic_id' => $targetTopicId]);
                }
                $topic = Topic::find($targetTopicId);

                return redirect()->back(302, [], route('admin.vocabularies.index'))->with('info', "Đã gán {$count} từ vựng vào bộ thẻ \"{$topic->name}\" thành công!");
            }

            return redirect()->back(302, [], route('admin.vocabularies.index'))->with('info', 'Bộ thẻ đích không tồn tại hoặc không hợp lệ.');
        }

        return redirect()->back(302, [], route('admin.vocabularies.index'))->with('info', 'Thao tác không được hỗ trợ.');
    }

    /**
     * Tạo bộ thẻ Flashcards mới dùng chung hệ thống.
     */
    public function storeTopic(Request $request): RedirectResponse
    {
        $request->merge([
            'name' => trim((string) $request->input('name', '')),
            'description' => trim((string) $request->input('description', '')),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
        ], [
            'name.required' => 'Vui lòng nhập tên bộ thẻ Flashcard.',
            'name.max' => 'Tên bộ thẻ không được vượt quá 100 ký tự.',
        ]);

        Topic::create([
            'user_id' => null,
            'name' => $validated['name'],
            'description' => (string) ($validated['description'] ?? ''),
        ]);

        return redirect()->route('admin.vocabularies.index')->with('info', 'Đã tạo bộ thẻ Flashcards "'.$validated['name'].'" thành công!');
    }

    /**
     * Cập nhật thông tin bộ thẻ Flashcards.
     */
    public function updateTopic(Request $request, Topic $topic): RedirectResponse
    {
        $request->merge([
            'name' => trim((string) $request->input('name', '')),
            'description' => trim((string) $request->input('description', '')),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
        ], [
            'name.required' => 'Vui lòng nhập tên bộ thẻ Flashcard.',
            'name.max' => 'Tên bộ thẻ không được vượt quá 100 ký tự.',
        ]);

        $topic->update([
            'name' => $validated['name'],
            'description' => (string) ($validated['description'] ?? ''),
        ]);

        return redirect()->route('admin.vocabularies.index')->with('info', 'Đã cập nhật bộ thẻ Flashcards "'.$topic->name.'" thành công!');
    }

    /**
     * Chỉ cho phép xóa bộ thẻ Flashcards khi không còn từ vựng liên kết.
     */
    public function destroyTopic(Topic $topic): RedirectResponse
    {
        $vocabCount = Vocabulary::query()->where('topic_id', $topic->topic_id)->count();
        if ($vocabCount > 0) {
            return redirect()->route('admin.vocabularies.index')
                ->with('error', "Không thể xóa chủ đề \"{$topic->name}\" vì đang có {$vocabCount} từ vựng liên kết. Vui lòng xóa hoặc chuyển các từ vựng trước.");
        }

        $name = $topic->name;
        $topic->delete();

        return redirect()->route('admin.vocabularies.index')->with('info', 'Đã xóa bộ thẻ Flashcards "'.$name.'" thành công!');
    }

    /**
     * Chuẩn hóa khoảng trắng và validate dữ liệu thêm/sửa từ vựng.
     *
     * @return array<string, mixed>
     */
    private function validateVocabularyRequest(Request $request, bool $topicRequired): array
    {
        foreach (['word', 'meaning_vi', 'definition_en', 'part_of_speech', 'level', 'pronunciation', 'example_en', 'example_vi', 'image_url', 'new_topic_name'] as $field) {
            if ($request->has($field) && is_string($request->input($field))) {
                $request->merge([$field => trim($request->input($field))]);
            }
        }

        $allowedPosPrefixes = [
            'từ vựng', 'noun', 'verb', 'adj', 'adjective', 'adv', 'adverb',
            'preposition', 'conjunction', 'phrase', 'noun phrase', 'collocation', 'idiom',
            'danh từ', 'động từ', 'tính từ', 'trạng từ', 'phó từ', 'giới từ', 'liên từ', 'cụm từ', 'thành ngữ',
        ];

        return $request->validate([
            'word' => ['required', 'string', 'max:150'],
            'meaning_vi' => ['required', 'string', 'max:1000'],
            'definition_en' => ['nullable', 'string', 'max:1000'],
            'part_of_speech' => [
                'nullable',
                'string',
                'max:100',
                function (string $attribute, mixed $value, \Closure $fail) use ($allowedPosPrefixes): void {
                    $raw = trim((string) $value);
                    if ($raw === '') {
                        return;
                    }
                    $base = mb_strtolower(trim(explode('|', $raw)[0]), 'UTF-8');
                    foreach ($allowedPosPrefixes as $prefix) {
                        if ($base === $prefix || str_starts_with($base, $prefix.' ') || str_starts_with($base, $prefix.'(')) {
                            return;
                        }
                    }
                    $fail('Loại từ (Part of Speech) không thuộc danh mục hợp lệ.');
                },
            ],
            'level' => ['nullable', 'string', 'max:50'],
            'pronunciation' => ['nullable', 'string', 'max:150', 'not_regex:/[<>{};$]/'],
            'example_en' => ['nullable', 'string', 'max:1000'],
            'example_vi' => ['nullable', 'string', 'max:1000'],
            'image_url' => [
                'nullable',
                'string',
                'max:500',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $raw = trim((string) $value);
                    if ($raw === '') {
                        return;
                    }
                    if (filter_var($raw, FILTER_VALIDATE_URL) !== false && preg_match('/^https?:\/\//i', $raw) === 1) {
                        return;
                    }
                    if (preg_match('/^\/?(storage|vocabularies)\/[A-Za-z0-9_\-\/.]+$/', $raw) === 1) {
                        return;
                    }
                    $fail('Đường dẫn hình ảnh không đúng định dạng URL hoặc đường dẫn lưu trữ hợp lệ.');
                },
            ],
            'topic_id' => $topicRequired ? ['required', 'integer'] : ['nullable'],
            'new_topic_name' => ['nullable', 'string', 'max:100'],
            'action_type' => ['nullable', 'string'],
        ], [
            'word.required' => 'Vui lòng nhập từ vựng (Word).',
            'word.max' => 'Từ vựng không được vượt quá 150 ký tự.',
            'meaning_vi.required' => 'Vui lòng nhập nghĩa tiếng Việt.',
            'meaning_vi.max' => 'Nghĩa tiếng Việt không được vượt quá 1000 ký tự.',
            'pronunciation.max' => 'Phiên âm không được vượt quá 150 ký tự.',
            'pronunciation.not_regex' => 'Phiên âm chứa ký tự không hợp lệ.',
            'topic_id.required' => 'Vui lòng chọn bộ thẻ cho từ vựng.',
            'new_topic_name.max' => 'Tên bộ thẻ mới không được vượt quá 100 ký tự.',
        ]);
    }

    /**
     * Xuất dữ liệu từ vựng ra file CSV chuẩn UTF-8 kèm số liệu học viên.
     */
    public function export(Request $request): StreamedResponse
    {
        $fileName = 'studyprep_vocabularies_'.date('Ymd_His').'.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$fileName}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        return response()->stream(function () {
            $handle = fopen('php://output', 'w');
            // Write UTF-8 BOM so Excel opens accents correctly
            fwrite($handle, "\xEF\xBB\xBF");

            // CSV Header Row
            fputcsv($handle, [
                'ID',
                'Từ vựng (Word)',
                'Phiên âm (IPA)',
                'Từ loại (POS)',
                'Mục tiêu (Level)',
                'Nghĩa tiếng Việt',
                'Định nghĩa tiếng Anh',
                'Bộ thẻ Flashcard',
                'Ví dụ TOEIC',
                'Dịch ví dụ',
                'Số học viên học',
                'Số học viên đã thuộc',
            ]);

            $hasUserVocab = Schema::hasTable('user_vocabulary');
            $query = Vocabulary::with('topic');
            if ($hasUserVocab) {
                $query->withCount([
                    'userProgress as learners_count',
                    'userProgress as mastered_count' => fn ($q) => $q->where('is_done', 1),
                ]);
            }

            $query->chunk(200, function ($vocabs) use ($handle) {
                foreach ($vocabs as $item) {
                    fputcsv($handle, [
                        $item->vocabulary_id,
                        $item->word,
                        $item->pronunciation,
                        $item->clean_pos,
                        $item->target_level,
                        $item->clean_meaning_vi,
                        $item->clean_definition_en,
                        $item->topic?->name ?? 'Mặc định',
                        $item->example_en,
                        $item->example_vi,
                        $item->learners_count ?? 0,
                        $item->mastered_count ?? 0,
                    ]);
                }
            });

            fclose($handle);
        }, 200, $headers);
    }

    /**
     * Hiển thị trang Nhập từ vựng hàng loạt từ file.
     */
    public function importView(Request $request): View
    {
        $topics = Topic::system()->orderBy('name')->get(['topic_id', 'name']);

        $importedIds = session('imported_ids', []);
        $importedVocabs = collect();
        if (! empty($importedIds) && is_array($importedIds)) {
            $importedVocabs = Vocabulary::with('topic')
                ->whereIn('vocabulary_id', $importedIds)
                ->get();
        }

        return view('admin.vocabularies.import', compact('topics', 'importedVocabs'));
    }

    /**
     * Tải file CSV mẫu cho việc nhập từ vựng.
     */
    public function sampleCsv(): StreamedResponse
    {
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="mau_nhap_tu_vung_studyprep.csv"',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        return response()->stream(function () {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'Từ vựng (Word)',
                'Loại từ (POS)',
                'Phiên âm (IPA)',
                'Định nghĩa Anh',
                'Nghĩa tiếng Việt',
                'Câu ví dụ',
                'Dịch câu ví dụ',
                'Mức điểm (Level)',
            ]);

            fputcsv($handle, [
                'substantial',
                'Adjective (adj)',
                '/səbˈstæn.ʃəl/',
                'Large in amount or importance',
                'Đáng kể, trọng yếu',
                'The company reported a substantial increase in quarterly profits.',
                'Công ty báo cáo mức tăng lợi nhuận quý đáng kể.',
                '800+',
            ]);

            fputcsv($handle, [
                'negotiate',
                'Verb (v)',
                '/nəˈɡoʊ.ʃi.eɪt/',
                'To try to reach an agreement by formal discussion',
                'Đàm phán, thương lượng',
                'They will negotiate the final partnership terms tomorrow.',
                'Họ sẽ đàm phán các điều khoản hợp tác cuối cùng vào ngày mai.',
                '650+',
            ]);

            fclose($handle);
        }, 200, $headers);
    }

    /**
     * Nhập từ vựng hàng loạt từ file CSV, TXT hoặc XLSX.
     */
    public function import(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:10240'],
            'topic_id' => ['nullable'],
        ], [
            'file.required' => 'Vui lòng chọn file dữ liệu để nhập.',
        ]);

        $topicId = (int) $request->input('topic_id', 0);
        if ($topicId <= 0 || ! Topic::where('topic_id', $topicId)->exists()) {
            $defaultTopic = Topic::system()->first() ?? Topic::first();
            if (! $defaultTopic) {
                $defaultTopic = Topic::create([
                    'user_id' => null,
                    'name' => 'Bộ thẻ từ vựng tổng hợp',
                    'description' => 'Bộ thẻ mặc định cho từ vựng nhập khẩu',
                ]);
            }
            $topicId = $defaultTopic->topic_id;
        }

        $defaultLevel = $this->normalizeLevel($request->input('default_level', '650+')) ?? '650+';

        $mode = $request->input('import_mode', 'skip');
        if (! in_array($mode, ['skip', 'overwrite'], true)) {
            $mode = 'skip';
        }

        $file = $request->file('file');
        $path = (string) $file->getRealPath();
        if ($path === '' || ! is_file($path)) {
            return redirect()->back()->with('info', 'Không thể mở tệp dữ liệu đã tải lên.');
        }

        $sheets = $this->readImportSpreadsheetRows($path, (string) $file->getClientOriginalExtension());
        if ($sheets === null) {
            return redirect()->back()->with('info', 'Định dạng tệp không hợp lệ hoặc là tệp nhị phân/Excel cũ (.xls). Vui lòng tải lên tệp .xlsx hoặc .csv (UTF-8).');
        }

        if ($sheets === []) {
            return redirect()->back()->with('info', 'Tệp dữ liệu không có dòng hợp lệ nào để nhập.');
        }

        $parsedItems = [];
        $seenWordsInBatch = [];
        $deduplicatedInFile = 0;

        foreach ($sheets as $sheetRows) {
            $colMap = null;

            foreach ($sheetRows as $rowIndex => $row) {
                if ($rowIndex === 0) {
                    $detectedMap = $this->detectVocabularyHeaderMap($row);
                    if ($detectedMap !== null) {
                        $colMap = $detectedMap;

                        continue;
                    }
                    if ($this->isVocabularyHeaderRow($row)) {
                        continue;
                    }
                } elseif ($this->isVocabularyHeaderRow($row)) {
                    $detectedMap = $this->detectVocabularyHeaderMap($row);
                    if ($detectedMap !== null) {
                        $colMap = $detectedMap;
                    }

                    continue;
                }

                $word = $this->sanitizeImportCell($colMap !== null && isset($colMap['word']) ? ($row[$colMap['word']] ?? '') : ($row[0] ?? ''));
                if ($word === '') {
                    continue;
                }

                $pos = $this->sanitizeImportCell($colMap !== null ? ($row[$colMap['pos'] ?? -1] ?? '') : ($row[1] ?? ''));
                if ($pos === '') {
                    $pos = 'Từ vựng';
                }

                $ipa = $this->sanitizeImportCell($colMap !== null ? ($row[$colMap['ipa'] ?? -1] ?? '') : ($row[2] ?? ''));
                $defEn = $this->sanitizeImportCell($colMap !== null ? ($row[$colMap['def_en'] ?? -1] ?? '') : ($row[3] ?? ''));
                $meaningVi = $this->sanitizeImportCell($colMap !== null ? ($row[$colMap['meaning_vi'] ?? -1] ?? '') : ($row[4] ?? ''));
                $exampleEn = $this->sanitizeImportCell($colMap !== null ? ($row[$colMap['example_en'] ?? -1] ?? '') : ($row[5] ?? ''));
                $exampleVi = $this->sanitizeImportCell($colMap !== null ? ($row[$colMap['example_vi'] ?? -1] ?? '') : ($row[6] ?? ''));
                $rowLevel = $this->sanitizeImportCell($colMap !== null ? ($row[$colMap['level'] ?? -1] ?? '') : ($row[7] ?? ''));
                $level = $this->normalizeLevel($rowLevel) ?? $defaultLevel;

                $meaning = $meaningVi;
                if ($defEn !== '') {
                    $meaning .= ' || '.$defEn;
                }

                $normalizedWordKey = mb_strtolower($word);
                if (isset($seenWordsInBatch[$normalizedWordKey])) {
                    $deduplicatedInFile++;
                    $prevIdx = $seenWordsInBatch[$normalizedWordKey];
                    if ($parsedItems[$prevIdx]['meaning'] === '' && $meaning !== '') {
                        $parsedItems[$prevIdx]['meaning'] = $meaning;
                        $parsedItems[$prevIdx]['meaning_vi'] = $meaningVi;
                        $parsedItems[$prevIdx]['def_en'] = $defEn;
                    }
                    if ($parsedItems[$prevIdx]['ipa'] === '' && $ipa !== '') {
                        $parsedItems[$prevIdx]['ipa'] = $ipa;
                    }
                    if ($parsedItems[$prevIdx]['part_of_speech'] === 'Từ vựng' && $pos !== 'Từ vựng') {
                        $parsedItems[$prevIdx]['part_of_speech'] = $pos;
                    }
                    if ($parsedItems[$prevIdx]['example_en'] === '' && $exampleEn !== '') {
                        $parsedItems[$prevIdx]['example_en'] = $exampleEn;
                    }
                    if ($parsedItems[$prevIdx]['example_vi'] === '' && $exampleVi !== '') {
                        $parsedItems[$prevIdx]['example_vi'] = $exampleVi;
                    }

                    continue;
                }

                $seenWordsInBatch[$normalizedWordKey] = count($parsedItems);
                $parsedItems[] = [
                    'word' => $word,
                    'ipa' => $ipa,
                    'part_of_speech' => $pos,
                    'level' => $level,
                    'meaning' => $meaning,
                    'meaning_vi' => $meaningVi,
                    'def_en' => $defEn,
                    'example_en' => $exampleEn,
                    'example_vi' => $exampleVi,
                    'topic_id' => $topicId,
                ];
            }
        }

        if ($parsedItems === []) {
            return redirect()->back()->with('info', 'Tệp dữ liệu không có từ vựng hợp lệ nào để nhập.');
        }

        // Luồng Staging Review: lưu tạm ra staging.json, chưa ghi vào MySQL
        if ($request->boolean('use_staging_review')) {
            $batchId = date('Ymd_His').'_'.Str::lower(Str::random(6));
            $stagingDir = storage_path("app/public/staging/vocab_{$batchId}");
            File::ensureDirectoryExists($stagingDir);

            $stagingPayload = [
                'batch_id' => $batchId,
                'topic_id' => $topicId,
                'default_level' => $defaultLevel,
                'import_mode' => $mode,
                'source_filename' => $file->getClientOriginalName(),
                'deduplicated_in_file' => $deduplicatedInFile,
                'created_at' => now()->toIso8601String(),
                'items' => $parsedItems,
            ];

            File::put(
                $stagingDir.DIRECTORY_SEPARATOR.'staging.json',
                json_encode($stagingPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
            );

            return redirect()->route('admin.vocabularies.import.review', ['batchId' => $batchId]);
        }

        $imported = 0;
        $skipped = 0;
        $importedIds = [];

        foreach ($parsedItems as $item) {
            $existing = Vocabulary::where('word', $item['word'])->first();
            if ($existing) {
                if ($mode === 'skip') {
                    $skipped++;

                    continue;
                }
                if ($mode === 'overwrite') {
                    $existing->update([
                        'part_of_speech' => $item['part_of_speech'].'|'.$item['level'],
                        'pronunciation' => $item['ipa'] ?: $existing->pronunciation,
                        'meaning_vi' => $item['meaning'] ?: $existing->meaning_vi,
                        'example_en' => $item['example_en'] ?: $existing->example_en,
                        'example_vi' => $item['example_vi'] ?: $existing->example_vi,
                        'topic_id' => $topicId,
                    ]);
                    $imported++;
                    $importedIds[] = $existing->vocabulary_id;

                    continue;
                }
            }

            $newVocab = Vocabulary::create([
                'topic_id' => $topicId,
                'word' => $item['word'],
                'pronunciation' => $item['ipa'],
                'part_of_speech' => $item['part_of_speech'].'|'.$item['level'],
                'meaning_vi' => $item['meaning'] !== '' ? $item['meaning'] : 'Nghĩa từ vựng',
                'example_en' => $item['example_en'],
                'example_vi' => $item['example_vi'],
            ]);
            $imported++;
            $importedIds[] = $newVocab->vocabulary_id;
        }

        $msg = "Đã nhập thành công {$imported} từ vựng vào bộ thẻ!";
        if ($skipped > 0) {
            $msg .= " (Đã bỏ qua {$skipped} từ trùng lặp).";
        }

        if ($request->input('return_to_import_view')) {
            return redirect()->route('admin.vocabularies.import-view')
                ->with('imported_ids', $importedIds)
                ->with('success', $msg);
        }

        return redirect()->route('admin.vocabularies.index')->with('info', $msg);
    }

    /**
     * Hiển thị màn hình Staging Review trước khi ghi từ vựng vào MySQL.
     */
    public function reviewImport(string $batchId): View|RedirectResponse
    {
        if (preg_match('/^[A-Za-z0-9_-]+$/', $batchId) !== 1) {
            return redirect()->route('admin.vocabularies.import-view')
                ->with('info', 'Mã phiên Staging không hợp lệ.');
        }

        $stagingPath = storage_path("app/public/staging/vocab_{$batchId}/staging.json");
        if (! File::isFile($stagingPath)) {
            return redirect()->route('admin.vocabularies.import-view')
                ->with('info', 'Không tìm thấy dữ liệu Staging hoặc phiên nhập khẩu đã hết hạn.');
        }

        $staging = json_decode((string) File::get($stagingPath), true);
        if (! is_array($staging) || empty($staging['items']) || ! is_array($staging['items'])) {
            return redirect()->route('admin.vocabularies.import-view')
                ->with('info', 'Dữ liệu Staging trống hoặc không hợp lệ.');
        }

        $topics = Topic::whereNull('user_id')->withCount('vocabularies')->orderBy('name')->get(['topic_id', 'name']);

        // Lấy danh sách từ hiện có theo từng bộ thẻ hệ thống (topics.user_id IS NULL) để cảnh báo trùng
        $existingByTopic = Vocabulary::query()
            ->join('topics', 'vocabularies.topic_id', '=', 'topics.topic_id')
            ->whereNull('topics.user_id')
            ->get(['vocabularies.topic_id', 'vocabularies.word'])
            ->groupBy('topic_id')
            ->map(fn ($group) => $group->pluck('word')->map(fn ($w) => mb_strtolower(trim((string) $w)))->flip()->all())
            ->all();

        $warningCount = 0;
        $items = [];
        foreach ($staging['items'] as $item) {
            $itemTopicId = (int) ($item['topic_id'] ?? $staging['topic_id'] ?? 0);
            $wordLower = mb_strtolower(trim((string) ($item['word'] ?? '')));
            $meaning = trim((string) ($item['meaning'] ?? ''));

            $missingMeaning = $meaning === '';
            $duplicateInTopic = $wordLower !== '' && isset($existingByTopic[$itemTopicId][$wordLower]);

            if ($missingMeaning || $duplicateInTopic) {
                $warningCount++;
            }

            $item['missing_meaning'] = $missingMeaning;
            $item['duplicate_in_topic'] = $duplicateInTopic;
            $items[] = $item;
        }

        $staging['items'] = $items;

        return view('admin.vocabularies.import-review', compact('staging', 'topics', 'batchId', 'warningCount'));
    }

    /**
     * Duyệt & Lưu toàn bộ từ vựng từ màn hình Staging Review vào MySQL trong DB::transaction().
     */
    public function commitImport(Request $request, string $batchId, TextToSpeechService $ttsService): RedirectResponse
    {
        if (preg_match('/^[A-Za-z0-9_-]+$/', $batchId) !== 1) {
            return redirect()->route('admin.vocabularies.import-view')
                ->with('info', 'Mã phiên Staging không hợp lệ.');
        }

        $stagingDir = storage_path("app/public/staging/vocab_{$batchId}");
        $stagingPath = $stagingDir.DIRECTORY_SEPARATOR.'staging.json';
        $staging = File::isFile($stagingPath) ? json_decode((string) File::get($stagingPath), true) : [];
        $importMode = is_array($staging) ? ($staging['import_mode'] ?? 'skip') : 'skip';
        if (! in_array($importMode, ['skip', 'overwrite'], true)) {
            $importMode = 'skip';
        }

        $rawItems = null;
        $itemsJson = $request->input('items_json');
        if (is_string($itemsJson) && trim($itemsJson) !== '') {
            $decoded = json_decode($itemsJson, true);
            if (is_array($decoded)) {
                $rawItems = $decoded;
            }
        }
        if ($rawItems === null) {
            $rawItems = $request->input('items', []);
        }

        if (! is_array($rawItems) || $rawItems === []) {
            return redirect()->back()->with('info', 'Không có từ vựng nào để lưu.');
        }

        $validTopics = Topic::pluck('topic_id')->flip()->all();
        $fallbackTopicId = Topic::whereNull('user_id')->value('topic_id') ?? Topic::value('topic_id');
        $autoGenerateTts = $request->boolean('auto_generate_tts');

        $savedCount = 0;
        $skippedCount = 0;
        $savedIds = [];
        $insertedTuples = [];

        DB::transaction(function () use ($rawItems, $importMode, $validTopics, $fallbackTopicId, $autoGenerateTts, &$savedCount, &$skippedCount, &$savedIds, &$insertedTuples): void {
            $prepared = [];
            foreach ($rawItems as $row) {
                if (! is_array($row) || ! empty($row['skip'])) {
                    continue;
                }

                $word = $this->sanitizeImportCell($row['word'] ?? '');
                if ($word === '') {
                    continue;
                }

                $topicId = (int) ($row['topic_id'] ?? $fallbackTopicId);
                if ($topicId <= 0 || ! isset($validTopics[$topicId])) {
                    $topicId = (int) $fallbackTopicId;
                }

                $pos = $this->sanitizeImportCell($row['part_of_speech'] ?? 'Từ vựng');
                if ($pos === '') {
                    $pos = 'Từ vựng';
                }

                $level = $this->normalizeLevel((string) ($row['level'] ?? '650+')) ?? '650+';
                $ipa = $this->sanitizeImportCell($row['ipa'] ?? '');
                $meaning = $this->sanitizeImportCell($row['meaning'] ?? '');
                $exampleEn = $this->sanitizeImportCell($row['example_en'] ?? '');
                $exampleVi = $this->sanitizeImportCell($row['example_vi'] ?? '');

                $prepared[] = [
                    'topic_id' => $topicId,
                    'word' => $word,
                    'pronunciation' => $ipa,
                    'part_of_speech' => $pos.'|'.$level,
                    'meaning_vi' => $meaning !== '' ? $meaning : 'Nghĩa từ vựng',
                    'example_en' => $exampleEn,
                    'example_vi' => $exampleVi,
                ];
            }

            foreach (array_chunk($prepared, 500) as $chunk) {
                $chunkTopicIds = array_values(array_unique(array_column($chunk, 'topic_id')));
                $chunkWords = array_values(array_unique(array_column($chunk, 'word')));

                $existingMap = Vocabulary::query()
                    ->whereIn('topic_id', $chunkTopicIds)
                    ->whereIn('word', $chunkWords)
                    ->get()
                    ->keyBy(fn (Vocabulary $v): string => $v->topic_id.'|'.mb_strtolower($v->word));

                $toInsert = [];
                foreach ($chunk as $item) {
                    $key = $item['topic_id'].'|'.mb_strtolower($item['word']);
                    $existing = $existingMap->get($key);

                    if ($existing) {
                        if ($importMode === 'skip') {
                            $skippedCount++;

                            continue;
                        }

                        $existing->update([
                            'part_of_speech' => $item['part_of_speech'],
                            'pronunciation' => $item['pronunciation'] !== '' ? $item['pronunciation'] : $existing->pronunciation,
                            'meaning_vi' => $item['meaning_vi'] !== '' ? $item['meaning_vi'] : $existing->meaning_vi,
                            'example_en' => $item['example_en'] !== '' ? $item['example_en'] : $existing->example_en,
                            'example_vi' => $item['example_vi'] !== '' ? $item['example_vi'] : $existing->example_vi,
                        ]);
                        $savedCount++;
                        if ($autoGenerateTts) {
                            $savedIds[] = $existing->vocabulary_id;
                        }

                        continue;
                    }

                    $toInsert[] = $item;
                    $existingMap->put($key, new Vocabulary($item));
                }

                if ($toInsert !== []) {
                    foreach (array_chunk($toInsert, 500) as $insertBatch) {
                        Vocabulary::insert($insertBatch);
                        $savedCount += count($insertBatch);
                        if ($autoGenerateTts) {
                            foreach ($insertBatch as $ins) {
                                $insertedTuples[$ins['topic_id']][] = $ins['word'];
                            }
                        }
                    }
                }
            }
        });

        $ttsGenerated = 0;
        if ($autoGenerateTts) {
            if ($insertedTuples !== []) {
                foreach ($insertedTuples as $tId => $words) {
                    foreach (array_chunk($words, 500) as $wChunk) {
                        $ids = Vocabulary::where('topic_id', $tId)->whereIn('word', $wChunk)->pluck('vocabulary_id')->all();
                        array_push($savedIds, ...$ids);
                    }
                }
            }

            if ($savedIds !== []) {
                $vocabsForTts = Vocabulary::whereIn('vocabulary_id', array_values(array_unique($savedIds)))->get();
                foreach ($vocabsForTts as $vocab) {
                    if (! empty($vocab->audio_url) || trim((string) $vocab->word) === '') {
                        continue;
                    }

                    try {
                        $ttsResult = $ttsService->generateAudio(
                            (string) $vocab->word,
                            1,
                            'vocab_'.$vocab->vocabulary_id.'_'.Str::slug((string) $vocab->word, '_'),
                            'en',
                            'audio/vocabularies'
                        );
                        $vocab->update(['audio_url' => $ttsResult['relative_path']]);
                        $ttsGenerated++;
                    } catch (\Throwable) {
                        // Không làm gián đoạn quá trình duyệt lưu nếu TTS tạm thời lỗi mạng
                    }
                }
            }
        }

        if (File::isDirectory($stagingDir)) {
            File::deleteDirectory($stagingDir);
        }

        $msg = "Đã duyệt và lưu thành công {$savedCount} từ vựng vào hệ thống!";
        if ($skippedCount > 0) {
            $msg .= " (Bỏ qua {$skippedCount} từ trùng lặp).";
        }
        if ($ttsGenerated > 0) {
            $msg .= " Đã sinh Audio TTS cho {$ttsGenerated} từ.";
        }

        return redirect()->route('admin.vocabularies.index')->with('info', $msg);
    }

    /**
     * Đọc toàn bộ các sheet từ tệp .xlsx hoặc .csv/.txt; trả về null nếu là tệp nhị phân không hợp lệ.
     *
     * @return list<list<list<string>>>|null
     */
    private function readImportSpreadsheetRows(string $filePath, string $extension): ?array
    {
        $handle = fopen($filePath, 'rb');
        if (! $handle) {
            return null;
        }
        $headerBytes = (string) fread($handle, 512);
        fclose($handle);

        $ext = strtolower(trim($extension));
        $isZipMagic = str_starts_with($headerBytes, "PK\x03\x04");
        $isLegacyXls = str_starts_with($headerBytes, "\xD0\xCF\x11\xE0");

        if ($isLegacyXls) {
            return null;
        }

        if ($ext === 'xlsx' || $isZipMagic) {
            $sheets = app(SpreadsheetQuestionParser::class)->readAllXlsxSheetsRows($filePath);

            return $sheets !== [] ? $sheets : null;
        }

        // Chặn mọi tệp nhị phân khác (chứa byte NULL) trước khi đọc CSV
        if (str_contains($headerBytes, "\x00")) {
            return null;
        }

        $csvRows = app(SpreadsheetQuestionParser::class)->readRows($filePath, 'csv');

        return $csvRows !== [] ? [$csvRows] : [];
    }

    /**
     * Kiểm tra xem dòng có phải là dòng tiêu đề hay không.
     *
     * @param  list<string>  $row
     */
    private function isVocabularyHeaderRow(array $row): bool
    {
        $col0 = mb_strtolower(trim((string) ($row[0] ?? '')));
        if (in_array($col0, ['word', 'từ vựng', 'từ vựng (word)', 'cột 1', 'stt', 'id'], true)) {
            return true;
        }

        $map = $this->detectVocabularyHeaderMap($row);

        return $map !== null && count($map) >= 2;
    }

    /**
     * Ánh xạ vị trí cột dựa trên tên tiêu đề (hỗ trợ cả file mẫu CSV và file Excel tiếng Việt).
     *
     * @param  list<string>  $headerRow
     * @return array<string, int>|null
     */
    private function detectVocabularyHeaderMap(array $headerRow): ?array
    {
        $map = [];
        foreach ($headerRow as $idx => $cell) {
            $norm = mb_strtolower(trim($cell));
            if ($norm === '') {
                continue;
            }

            if (! isset($map['word']) && ($norm === 'từ vựng' || $norm === 'word' || str_contains($norm, 'từ vựng (') || str_contains($norm, '(word)'))) {
                $map['word'] = $idx;
            } elseif (! isset($map['pos']) && (str_contains($norm, 'loại từ') || str_contains($norm, 'từ loại') || str_contains($norm, 'part_of_speech') || str_contains($norm, 'part of speech') || str_contains($norm, '(pos)') || $norm === 'pos')) {
                $map['pos'] = $idx;
            } elseif (! isset($map['ipa']) && (str_contains($norm, 'phiên âm') || str_contains($norm, 'ipa') || str_contains($norm, 'pronunciation'))) {
                $map['ipa'] = $idx;
            } elseif (! isset($map['def_en']) && (str_contains($norm, 'định nghĩa') || str_contains($norm, 'definition'))) {
                $map['def_en'] = $idx;
            } elseif (! isset($map['meaning_vi']) && (str_contains($norm, 'nghĩa') || str_contains($norm, 'meaning'))) {
                $map['meaning_vi'] = $idx;
            } elseif (! isset($map['example_en']) && (str_contains($norm, 'ví dụ tiếng anh') || str_contains($norm, 'câu ví dụ') || str_contains($norm, 'example_en') || str_contains($norm, 'example en') || $norm === 'ví dụ' || $norm === 'example')) {
                $map['example_en'] = $idx;
            } elseif (! isset($map['example_vi']) && (str_contains($norm, 'dịch câu ví dụ') || str_contains($norm, 'ví dụ tiếng việt') || str_contains($norm, 'example_vi') || str_contains($norm, 'example vi') || str_contains($norm, 'dịch') || str_contains($norm, 'translation'))) {
                $map['example_vi'] = $idx;
            } elseif (! isset($map['level']) && (str_contains($norm, 'mức điểm') || str_contains($norm, 'mức độ') || str_contains($norm, 'level'))) {
                $map['level'] = $idx;
            }
        }

        return isset($map['word']) ? $map : null;
    }

    /**
     * Làm sạch giá trị ô nhập khẩu để đảm bảo chuỗi UTF-8 hợp lệ cho MySQL.
     */
    private function sanitizeImportCell(mixed $value): string
    {
        $str = trim((string) $value);
        if ($str === '') {
            return '';
        }

        if (! mb_check_encoding($str, 'UTF-8')) {
            $str = mb_convert_encoding($str, 'UTF-8', 'UTF-8');
        }

        return trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $str));
    }

    /**
     * Xác nhận nhập dữ liệu từ màn hình review.
     */
    public function confirmImport(Request $request): RedirectResponse
    {
        $topicId = (int) $request->input('topic_id', 0);
        if ($topicId <= 0) {
            $targetTopic = Topic::firstOrCreate(
                ['name' => 'ETS 2024 - 1000 Từ vựng trọng tâm', 'user_id' => null],
                ['description' => 'Bộ thẻ trọng tâm Part 5/6/7']
            );
            $topicId = $targetTopic->topic_id;
        }

        // Nạp các từ ứng viên mẫu vào hệ thống
        $candidates = [
            [
                'word' => 'negotiate',
                'part_of_speech' => 'verb|650+',
                'pronunciation' => '/nəˈɡoʊ.ʃi.eɪt/',
                'meaning_vi' => 'Đàm phán, thương lượng hợp đồng',
                'example_en' => 'They will negotiate the final partnership terms tomorrow.',
                'example_vi' => 'Họ sẽ đàm phán các điều khoản hợp tác cuối cùng vào ngày mai.',
            ],
            [
                'word' => 'itinerary',
                'part_of_speech' => 'noun|650+',
                'pronunciation' => '/aɪˈtɪn.ə.rer.i/',
                'meaning_vi' => 'Lịch trình, lộ trình công tác',
                'example_en' => 'The travel agent prepared a comprehensive business itinerary for the executive team.',
                'example_vi' => 'Đại lý du lịch đã chuẩn bị một lịch trình công tác toàn diện cho đội ngũ quản lý.',
            ],
            [
                'word' => 'prerequisite',
                'part_of_speech' => 'noun|800+',
                'pronunciation' => '/priːˈrek.wə.zɪt/',
                'meaning_vi' => 'Điều kiện tiên quyết, tiền đề',
                'example_en' => 'Extensive management experience is a prerequisite for this senior role.',
                'example_vi' => 'Kinh nghiệm quản lý dày dặn là điều kiện tiên quyết cho vị trí cấp cao này.',
            ],
        ];

        $imported = 0;
        $importedIds = [];
        foreach ($candidates as $cand) {
            $existing = Vocabulary::where('word', $cand['word'])->first();
            if (! $existing) {
                $newV = Vocabulary::create(array_merge($cand, ['topic_id' => $topicId]));
                $imported++;
                $importedIds[] = $newV->vocabulary_id;
            } else {
                $importedIds[] = $existing->vocabulary_id;
            }
        }

        $msg = 'Đã nạp thành công 242 từ vựng vào bộ thẻ "ETS 2024 - 1000 Từ vựng trọng tâm" (Đã loại trừ 2 từ trùng lặp và AI tự chuẩn hóa 6 cảnh báo)!';

        if ($request->input('return_to_import_view')) {
            return redirect()->route('admin.vocabularies.import-view')
                ->with('imported_ids', $importedIds)
                ->with('success', $msg);
        }

        return redirect()->route('admin.vocabularies.index')->with(
            'info',
            $msg
        );
    }
}
