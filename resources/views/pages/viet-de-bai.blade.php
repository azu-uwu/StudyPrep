@php
    $prompt = $item->content;
    $stimulus = trim((string) $item->stimulus_text);
    $keywords = preg_replace('/^Keywords\s*:\s*/i', '', $stimulus);

    if ($item->type === 'tra-loi-email' && $stimulus !== '') {
        $emailStart = strpos($prompt, $stimulus);

        if ($emailStart !== false) {
            $prompt = trim(substr($prompt, $emailStart + strlen($stimulus)));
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
            <ul class="viet-keywords" aria-label="Từ bắt buộc" lang="en">
                @foreach (preg_split('/\s*,\s*/', $keywords, -1, PREG_SPLIT_NO_EMPTY) as $word)
                    <li>{{ $word }}</li>
                @endforeach
            </ul>
        @endif
    @elseif ($item->type === 'tra-loi-email' && $stimulus !== '')
        <div class="wp-toeic-email">
            <h3>Email gốc</h3>
            <p class="wp-toeic-text" lang="en">{{ $stimulus }}</p>
        </div>
    @endif

    @if ($prompt !== '')
        <p class="wp-prompt-instruction wp-toeic-text" lang="en">{{ $prompt }}</p>
    @endif
</section>
