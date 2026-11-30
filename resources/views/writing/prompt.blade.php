@php
    $prompt = $item->content;
    $keywords = preg_replace('/^Keywords\s*:\s*/i', '', $item->stimulus_text);

    if ($item->type === 'tra-loi-email' && $item->stimulus_text !== '') {
        $emailStart = strpos($prompt, $item->stimulus_text);

        if ($emailStart !== false) {
            $prompt = trim(substr($prompt, $emailStart + strlen($item->stimulus_text)));
        }
    }
@endphp

<section class="wp-prompt-box" aria-labelledby="writing-prompt-title">
    <h2 id="writing-prompt-title" class="wp-prompt-title">Đề bài</h2>

    @if ($item->type === 'mo-ta-hinh')
        @if ($item->image_url)
            <img class="wp-toeic-image" src="{{ $item->image_url }}"
                 alt="Ảnh dùng để viết câu" referrerpolicy="no-referrer">
        @endif

        @if ($keywords !== '')
            <p class="wp-toeic-keywords">
                Từ bắt buộc <strong lang="en">{{ $keywords }}</strong>
            </p>
        @endif
    @elseif ($item->type === 'tra-loi-email' && $item->stimulus_text !== '')
        <div class="wp-toeic-email">
            <h3>Email gốc</h3>
            <p class="wp-toeic-text" lang="en">{{ $item->stimulus_text }}</p>
        </div>
    @endif

    @if ($prompt !== '')
        <p class="wp-prompt-instruction wp-toeic-text" lang="en">{{ $prompt }}</p>
    @endif
</section>
