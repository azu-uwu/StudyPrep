<x-layouts.app active="luyen-tap" :title="'StudyPrep - Kết quả '.$item->title">

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/pages/writing-practice.css') }}">
    <link rel="stylesheet" href="{{ asset('css/pages/writing-toeic.css') }}">
@endpush

@php
    $fromHistory = request()->query('from') === 'history';
    $backUrl = $fromHistory
        ? route('lich-su')
        : route('luyen-tap.viet.danh-sach', ['type' => $item->type, 'cau' => $item->question_id]);
    $backLabel = $fromHistory ? '← Quay lại Lịch sử' : '← Quay lại danh sách câu';

    $scoreValue = $item->score !== null ? (int) round((float) $item->score) : null;
    $statusLabel = match ($evaluationStatus) {
        'graded' => 'Đã chấm',
        'grading' => 'Đang chấm',
        'failed' => 'Chấm điểm thất bại',
        default => 'Đang chấm',
    };

    $popupPayload = [
        'attempt_id' => (int) $item->attempt_id,
        'status' => $evaluationStatus,
        'status_label' => $statusLabel,
        'score' => $scoreValue,
        'title' => $item->title,
        'text_response' => (string) ($item->text_response ?? ''),
        'evaluation' => $evaluation,
        'error_message' => $errorMessage,
        'evaluate_url' => route('luyen-tap.viet.danh-gia', ['attempt' => $item->attempt_id]),
        'result_url' => route('luyen-tap.viet.ket-qua', ['attempt' => $item->attempt_id, 'from' => 'history']),
    ];
@endphp

<div class="wp-card-container wp-toeic-workspace">
    <a class="wp-toeic-back" href="{{ $backUrl }}">{{ $backLabel }}</a>
    <h1 class="wp-header-title">Kết quả: {{ $item->title }}</h1>

    @include('pages.viet-de-bai', ['item' => $item])

    <section class="viet-history" aria-labelledby="viet-ket-qua-bai-lam">
        <h2 id="viet-ket-qua-bai-lam">Bài viết đã nộp</h2>

        <article class="viet-history__item">
            @if ($item->response_submitted_at)
                @php
                    $submittedAt = \Illuminate\Support\Carbon::parse($item->response_submitted_at);
                @endphp
                <header class="viet-history__meta">
                    <span class="viet-history__avatar" aria-hidden="true">
                        {{ mb_substr(auth()->user()->full_name ?? 'B', 0, 1) }}
                    </span>
                    <div>
                        <strong>{{ auth()->user()->full_name ?? 'Bạn' }}</strong>
                        <time datetime="{{ $submittedAt->toIso8601String() }}">
                            {{ $submittedAt->format('d/m/Y H:i') }}
                        </time>
                    </div>
                </header>
            @endif

            <p class="viet-history__answer" lang="en">{{ $item->text_response }}</p>

            <div class="viet-history__actions">
                <div>
                    @if ($evaluationStatus === 'graded' && $scoreValue !== null)
                        <span class="viet-evaluation__score">{{ $scoreValue }}/100</span>
                    @elseif ($evaluationStatus === 'failed')
                        <span class="wp-toeic-error">{{ $errorMessage ?: 'Chấm điểm thất bại' }}</span>
                    @else
                        <span><strong>Trạng thái:</strong> {{ $statusLabel }}</span>
                    @endif
                </div>

                <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                    <button
                        type="button"
                        class="viet-history__button"
                        data-writing-result-trigger="{{ $item->attempt_id }}"
                        data-writing-status="{{ $evaluationStatus }}"
                        aria-haspopup="dialog"
                    >
                        {{ $evaluationStatus === 'graded' ? 'Xem kết quả AI' : 'Xem trạng thái chấm AI' }}
                    </button>
                    <script type="application/json" data-writing-eval-payload="{{ $item->attempt_id }}">@json($popupPayload)</script>

                    <form method="POST" action="{{ route('luyen-tap.viet.bat-dau', ['type' => $item->type, 'question' => $item->question_id]) }}">
                        @csrf
                        <button type="submit" class="wp-toeic-button">Ôn lại câu này</button>
                    </form>
                </div>
            </div>
        </article>
    </section>
</div>

<x-writing-ai-evaluation-dialog />

</x-layouts.app>
