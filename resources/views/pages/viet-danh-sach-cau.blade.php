<x-layouts.app active="luyen-tap" :title="'StudyPrep - '.$task['title']">
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/pages/writing-toeic.css') }}">
    @endpush

    @php
        $levels = ['easy' => 'Dễ', 'medium' => 'Trung bình', 'hard' => 'Khó'];
    @endphp

    <div class="wp-toeic-workspace viet-page">
        <header class="viet-heading">
            <a class="wp-toeic-back" href="{{ route('luyen-tap.viet') }}" aria-label="Quay lại Luyện viết">&larr;</a>
            <h1>{{ $type === 'mo-ta-hinh' ? 'Viết câu mô tả tranh' : $task['title'] }}</h1>
        </header>

        @if ($selectedQuestion)
            @include('pages.viet-lich-su', [
                'submissions' => $history,
                'historyTitle' => 'Lịch sử Câu '.$selectedQuestion->number,
            ])
        @elseif (session('viet-message'))
            <p role="status">{{ session('viet-message') }}</p>
        @endif

        <div class="viet-toolbar">
            <span id="viet-so-cau" role="status">{{ $questions->count() }} câu</span>
            <select id="viet-do-kho" aria-label="Lọc theo độ khó">
                <option value="">Độ khó</option>
                @foreach ($levels as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
            <select id="viet-tien-do" aria-label="Lọc theo tiến độ">
                <option value="">Tiến độ</option>
                <option value="done">Đã nộp</option>
                <option value="todo">Chưa nộp</option>
            </select>
            <select id="viet-da-luu" aria-label="Lọc theo câu đã đánh dấu">
                <option value="">Đánh dấu</option>
                <option value="saved">Đã đánh dấu</option>
            </select>
        </div>

        <ol id="viet-danh-sach" class="viet-list" data-user="{{ auth()->id() }}" aria-label="Danh sách câu hỏi">
            @forelse ($questions as $question)
                @php
                    $level = strtolower(trim((string) $question->difficulty));
                    $count = (int) $question->submission_count;
                    $words = preg_replace('/^Keywords\s*:\s*/i', '', trim((string) $question->stimulus_text));
                    $title = preg_replace('/^StudyPrep Demo \| W[123]-\d+ \| /i', '', trim((string) $question->title));
                    $label = $type === 'mo-ta-hinh' && $words !== ''
                        ? implode(' / ', preg_split('/\s*,\s*/', $words, -1, PREG_SPLIT_NO_EMPTY))
                        : ($title ?: \Illuminate\Support\Str::limit($question->content, 100));
                @endphp

                <li class="viet-row" data-cau="{{ $question->question_id }}"
                    data-difficulty="{{ $level }}" data-progress="{{ $count > 0 ? 'done' : 'todo' }}">
                    <form method="POST" action="{{ route('luyen-tap.viet.bat-dau', [
                        'type' => $type,
                        'question' => $question->question_id,
                    ]) }}">
                        @csrf
                        <button class="viet-row__open" type="submit">
                            <span class="viet-row__status" aria-hidden="true">{{ $count > 0 ? '✓' : '' }}</span>
                            <span class="viet-row__title" title="{{ $label }}">{{ $question->number }}. {{ $label }}</span>
                            @isset($levels[$level])
                                <span class="viet-badge viet-badge--{{ $level }}">{{ $levels[$level] }}</span>
                            @endisset
                            <span class="viet-row__arrow" aria-hidden="true">&rsaquo;</span>
                        </button>
                    </form>

                    @if ($count > 0)
                        <a class="viet-row__count" href="{{ route('luyen-tap.viet.danh-sach', [
                            'type' => $type,
                            'cau' => $question->question_id,
                        ]) }}#lich-su" aria-label="Lịch sử Câu {{ $question->number }}, {{ $count }} lượt nộp">
                            #{{ $count }}
                        </a>
                    @else
                        <span class="viet-row__count" title="Chưa nộp bài">#0</span>
                    @endif

                    <button type="button" class="viet-row__save" data-luu
                            aria-label="Đánh dấu Câu {{ $question->number }}" aria-pressed="false">
                        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M6 4h12v16l-6-4-6 4z" fill="var(--viet-bookmark-fill, none)"
                                  stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/>
                        </svg>
                    </button>
                </li>
            @empty
                <li>Dạng bài này chưa có câu hỏi.</li>
            @endforelse
        </ol>

        <p id="viet-danh-sach-trong" hidden>Không có câu phù hợp với bộ lọc.</p>
    </div>

    @push('scripts')
        <script src="{{ asset('js/loc-cau-viet.js') }}" defer></script>
    @endpush
</x-layouts.app>
