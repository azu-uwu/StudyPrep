<x-layouts.app active="luyen-tap" :title="'StudyPrep - '.$item->title">

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/pages/writing-practice.css') }}">
    <link rel="stylesheet" href="{{ asset('css/pages/writing-toeic.css') }}">
@endpush

<div class="wp-card-container wp-toeic-workspace">
    <a class="wp-toeic-back" href="{{ route('luyen-tap.viet.danh-sach', ['type' => $item->type]) }}">
        &larr; Quay lại danh sách câu
    </a>
    <h1 class="wp-header-title">{{ $item->title }}</h1>

    @include('pages.viet-de-bai', ['item' => $item])

    @include('pages.viet-lich-su', [
        'submissions' => $history,
        'currentAttempt' => $item->attempt_id,
    ])

    <form method="POST" action="{{ route('luyen-tap.viet.nop-bai', ['attempt' => $item->attempt_id]) }}">
        @csrf

        <label for="writing-answer">Bài viết của bạn</label>
        <textarea id="writing-answer"
                  class="wp-textarea {{ $item->type === 'mo-ta-hinh' ? '' : 'wp-toeic-long-answer' }}"
                  name="answer" lang="en" maxlength="12000" required
                  aria-describedby="writing-word-count {{ $errors->has('answer') ? 'writing-answer-error' : '' }}">{{ old('answer', $item->text_response) }}</textarea>

        @error('answer')
            <p id="writing-answer-error" class="wp-toeic-error" role="alert">{{ $message }}</p>
        @enderror

        <div class="wp-toeic-actions">
            <span id="writing-word-count">0 từ</span>
            <button type="submit" class="wp-toeic-button">Nộp bài</button>
        </div>
    </form>
</div>

@push('scripts')
<script>
    (() => {
        const answer = document.getElementById('writing-answer');
        const counter = document.getElementById('writing-word-count');

        function updateWordCount() {
            const words = answer.value.match(/[\p{L}\p{N}]+(?:['’-][\p{L}\p{N}]+)*/gu) ?? [];
            counter.textContent = `${words.length} từ`;
        }

        answer.addEventListener('input', updateWordCount);
        updateWordCount();
    })();
</script>
@endpush

</x-layouts.app>
