@props([
    'compact' => false,
])

@once
    <link rel="stylesheet"
          href="{{ asset('css/thong-bao.css') }}">

    <script src="{{ asset('js/thong-bao.js') }}"
            defer></script>
@endonce

<div
    class="sp-notifications {{ $compact
        ? 'sp-header__dropdown-wrap'
        : 'sp-notifications--page' }}"

    data-sp-notifications
    data-compact="{{ $compact ? '1' : '0' }}"

    data-index-url="{{ route('notifications.index') }}"
    data-count-url="{{ route('notifications.unread-count') }}"
    data-read-all-url="{{ route('notifications.read-all') }}"

    data-read-url="{{ route('notifications.read', ['id' => '__ID__']) }}"
    data-unread-url="{{ route('notifications.unread', ['id' => '__ID__']) }}"
    data-delete-url="{{ route('notifications.destroy', ['id' => '__ID__']) }}"

    data-csrf="{{ csrf_token() }}"
>

    @if ($compact)
        {{-- Nút chuông thông báo --}}

        <button
            type="button"
            class="sp-header__icon-btn sp-notification-bell"
            title="Thông báo"
            aria-label="Thông báo"
            aria-haspopup="dialog"
            aria-expanded="false"
            aria-controls="sp-header-notifications"
            data-sp-header-dropdown
            data-role="bell"
        >
            <svg viewBox="0 0 24 24"
                 fill="none"
                 aria-hidden="true">

                <path
                    d="M12 3a6 6 0 0 0-6 6v3.2L4.4 15a1 1 0 0 0 .9 1.5h13.4a1 1 0 0 0 .9-1.5L18 12.2V9a6 6 0 0 0-6-6Z"
                    fill="#FFB800"
                />

                <path
                    d="M9.8 18.5a2.3 2.3 0 0 0 4.4 0"
                    stroke="#FFB800"
                    stroke-width="1.9"
                    stroke-linecap="round"
                />
            </svg>

            <span
                class="sp-notification-badge"
                data-role="badge"
                hidden
            >0</span>
        </button>

        <div
            id="sp-header-notifications"
            class="sp-header__panel sp-notification-panel"
            role="dialog"
            aria-label="Danh sách thông báo"
            data-role="panel"
            hidden
        >
    @else
        <div
            class="sp-notification-panel sp-notification-panel--full"
            data-role="panel"
        >
    @endif

        {{-- Tiêu đề --}}

        <div class="sp-notification-heading">

            @if ($compact)
                <h2>Thông báo</h2>
            @else
                <h1>Thông báo</h1>
            @endif

            <button
                type="button"
                class="sp-notification-text-btn"
                data-action="read-all"
            >
                Đọc tất cả
            </button>
        </div>

        {{-- Bộ lọc --}}

        <div class="sp-notification-tabs">

            <button
                type="button"
                class="sp-notification-tab is-active"
                data-action="filter"
                data-filter="all"
                aria-pressed="true"
            >
                Tất cả
            </button>

            <button
                type="button"
                class="sp-notification-tab"
                data-action="filter"
                data-filter="unread"
                aria-pressed="false"
            >
                Chưa đọc
                (<span data-role="unread-count">0</span>)
            </button>

        </div>

        {{-- Trạng thái tải dữ liệu --}}

        <p
            class="sp-notification-status"
            data-role="status"
            aria-live="polite"
            hidden
        ></p>

        {{-- Danh sách thông báo --}}

        <ul
            class="sp-notification-list"
            data-role="list"
        ></ul>

        {{-- Trạng thái rỗng --}}

        <div
            class="sp-notification-empty"
            data-role="empty"
            hidden
        >
            <svg
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.5"
                aria-hidden="true"
            >
                <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/>
                <path d="M10 21h4"/>
            </svg>

            <p data-role="empty-text">
                Bạn chưa có thông báo nào.
            </p>
        </div>

        @if ($compact)

            <div class="sp-notification-footer">
                <a href="{{ route('notifications.page') }}">
                    Xem tất cả thông báo
                </a>
            </div>

        @else

            {{-- Phân trang --}}

            <div
                class="sp-notification-pagination"
                data-role="pagination"
                hidden
            >
                <button
                    type="button"
                    data-action="previous"
                    disabled
                >
                    Trang trước
                </button>

                <span data-role="page-number">
                    Trang 1/1
                </span>

                <button
                    type="button"
                    data-action="next"
                    disabled
                >
                    Trang sau
                </button>
            </div>

        @endif

    </div>
</div>
