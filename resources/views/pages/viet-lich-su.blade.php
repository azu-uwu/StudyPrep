<section id="lich-su" class="viet-history" aria-labelledby="viet-lich-su-title" data-viet-history>
    <h2 id="viet-lich-su-title">{{ $historyTitle ?? 'Bài làm của tôi' }}</h2>

    @if (session('viet-message'))
        <p role="status">{{ session('viet-message') }}</p>
    @endif

    @forelse ($submissions as $submission)
        <article class="viet-history__item">
            @if ($showAnswer ?? true)
                @php
                    $name = auth()->user()->full_name ?? 'Bạn';
                    $submittedAt = \Illuminate\Support\Carbon::parse($submission->submitted_at);
                @endphp

                <header class="viet-history__meta">
                    <span class="viet-history__avatar" aria-hidden="true">
                        {{ mb_substr($name, 0, 1) }}
                    </span>
                    <div>
                        <strong>{{ $name }}</strong>
                        <time datetime="{{ $submittedAt->toIso8601String() }}">
                            {{ $submittedAt->format('d/m/Y H:i') }}
                        </time>
                    </div>
                </header>

                <p class="viet-history__answer" lang="en">{{ $submission->text_response }}</p>
            @endif

            <div class="viet-history__actions">
                <form method="POST" data-viet-evaluate
                      action="{{ route('luyen-tap.viet.danh-gia', ['attempt' => $submission->attempt_id]) }}">
                    @csrf

                    <button class="viet-history__button" type="submit" aria-haspopup="dialog"
                            data-scored="{{ $submission->score !== null ? 'true' : 'false' }}">
                        {{ $submission->score !== null ? (int) $submission->score.'/100 điểm' : 'Đánh giá AI' }}
                    </button>
                </form>

                <form method="POST" data-viet-delete
                      action="{{ route('luyen-tap.viet.xoa-bai', ['attempt' => $submission->attempt_id]) }}">
                    @csrf
                    @method('DELETE')

                    @isset($currentAttempt)
                        <input type="hidden" name="dang_lam" value="{{ $currentAttempt }}">
                    @endisset

                    <button type="submit" class="viet-history__button viet-history__button--delete">
                        Xóa bài
                    </button>
                </form>
            </div>
        </article>
    @empty
        <p>Bạn chưa nộp bài cho câu này.</p>
    @endforelse
</section>

<dialog class="viet-evaluation" aria-labelledby="viet-evaluation-title" data-viet-dialog>
    <header class="viet-evaluation__header">
        <h2 id="viet-evaluation-title">Kết quả đánh giá AI</h2>

        <form method="dialog">
            <button class="viet-history__button" type="submit">Đóng</button>
        </form>
    </header>

    <div class="viet-evaluation__body" data-viet-evaluation-content aria-live="polite"></div>
</dialog>

@once
    @push('scripts')
        <script src="{{ asset('js/danh-gia-viet.js') }}" defer></script>
    @endpush
@endonce
