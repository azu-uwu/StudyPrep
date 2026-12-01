@if ($group['image'])
    <img class="listening-photo" src="{{ $group['image'] }}"
         alt="Hình minh họa cho bài nghe" loading="lazy">
@endif

<div class="listening-player" data-listening-player
     data-clips="{{ json_encode($group['clips'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) }}">
    @if ($group['audio'])
        <audio controls preload="none" src="{{ $group['audio'] }}"></audio>
    @endif

    @if ($group['clips'])
        <div class="listening-controls" data-listening-tts-controls hidden>
            <button type="button" class="listening-button" data-listening-play>
                {{ $group['audio'] ? 'Đọc lời thoại' : 'Nghe' }}
            </button>

            <button type="button" class="listening-button listening-button--secondary"
                    data-listening-stop disabled>
                Dừng
            </button>
        </div>

        <noscript>Bật JavaScript để phát giọng đọc.</noscript>
    @endif

    <p class="listening-status" data-listening-status role="status"></p>
</div>
