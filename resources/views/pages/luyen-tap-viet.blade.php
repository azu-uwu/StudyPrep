<x-layouts.app active="luyen-tap" title="StudyPrep - Luyện theo Kỹ năng Viết">

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/pages/ky-nang.css') }}">
    <link rel="stylesheet" href="{{ asset('css/pages/writing-toeic.css') }}">
@endpush

<div class="sp-skill-card-wrapper">
    <div class="sp-skill-card">
        <div class="sp-skill-header">
            <a href="{{ url('/luyen-tap') }}" class="sp-skill-back-btn"
               aria-label="Quay lại Luyện tập">
                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M15 19l-7-7 7-7" stroke="#111C2D" stroke-width="2.5"
                          stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </a>
            <h1 class="sp-skill-title">Luyện theo Kỹ năng</h1>
        </div>

        <nav class="sp-skill-tabs" aria-label="Danh sách kỹ năng">
            <a href="{{ route('luyen-tap.nghe') }}" class="sp-skill-tab-item">
                <div class="sp-skill-tab-icon sp-skill-tab-icon--nghe">
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M12 4a8 8 0 0 0-8 8v3a3 3 0 0 0 3 3h1a1 1 0 0 0 1-1v-4a1 1 0 0 0-1-1H5.07A7 7 0 0 1 19 12v.07A1 1 0 0 0 18 13h-1a1 1 0 0 0-1 1v4a1 1 0 0 0 1 1h1a3 3 0 0 0 3-3v-3a8 8 0 0 0-8-8Z"
                              fill="white"/>
                    </svg>
                </div>
                <span>NGHE</span>
            </a>

            <a href="{{ url('/luyen-tap/doc') }}" class="sp-skill-tab-item">
                <div class="sp-skill-tab-icon sp-skill-tab-icon--doc">
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M4 4.5A2.5 2.5 0 0 1 6.5 2H20a1 1 0 0 1 1 1v18a1 1 0 0 1-1 1H6.5A2.5 2.5 0 0 1 4 19.5V4.5ZM6.5 4A.5.5 0 0 0 6 4.5v15a.5.5 0 0 0 .5.5H19V4H6.5Z"
                              fill="white"/>
                        <path d="M9 8h6M9 12h6M9 16h4" stroke="white"
                              stroke-width="1.5" stroke-linecap="round"/>
                    </svg>
                </div>
                <span>ĐỌC</span>
            </a>

            <a href="{{ url('/luyen-tap/noi') }}" class="sp-skill-tab-item">
                <div class="sp-skill-tab-icon sp-skill-tab-icon--noi">
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M12 2a4 4 0 0 1 4 4v6a4 4 0 0 1-8 0V6a4 4 0 0 1 4-4Z"
                              fill="white"/>
                        <path d="M6 10a6 6 0 0 0 12 0M8 22h8M12 18v4" stroke="white"
                              stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </div>
                <span>NÓI</span>
            </a>

            <a href="{{ route('luyen-tap.viet') }}"
               class="sp-skill-tab-item is-active" aria-current="page">
                <div class="sp-skill-tab-icon sp-skill-tab-icon--viet">
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M17 3a2.83 2.83 0 0 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3Z"
                              fill="white"/>
                    </svg>
                </div>
                <span>VIẾT</span>
            </a>
        </nav>

        @if (session('writing_error'))
            <p role="alert" class="wp-toeic-error">{{ session('writing_error') }}</p>
        @endif

        @php
            $cardTitles = [
                'mo-ta-hinh' => 'Viết câu mô tả tranh',
                'tra-loi-email' => 'Viết email',
                'bai-luan' => 'Viết bài luận',
            ];

            $cardIcons = [
                'mo-ta-hinh' => '▧',
                'tra-loi-email' => '✉',
                'bai-luan' => '¶',
            ];
        @endphp

        <div class="viet-menu">
            @foreach ($tasks as $type => $task)
                <a id="{{ $type }}" class="viet-menu__card"
                   href="{{ auth()->check()
                       ? route('luyen-tap.viet.danh-sach', ['type' => $type])
                       : route('login') }}">
                    <span class="viet-menu__icon viet-menu__icon--{{ $type }}"
                          aria-hidden="true">
                        {{ $cardIcons[$type] }}
                    </span>

                    <div>
                        <h2>{{ $cardTitles[$type] }}</h2>
                        <p>{{ $task['description'] }}</p>
                    </div>

                    <span class="viet-menu__arrow" aria-hidden="true">&rsaquo;</span>
                </a>
            @endforeach
        </div>

        <!-- @if ($recent->isNotEmpty())
            <section class="wp-toeic-history" aria-labelledby="writing-history-title">
                <h2 id="writing-history-title">Bài viết gần đây</h2>
                <ul>
                    @foreach ($recent as $item)
                        <li>
                            <a href="{{ route('luyen-tap.viet.ket-qua', ['attempt' => $item->attempt_id]) }}">
                                {{ $item->title }}
                                · {{ \Illuminate\Support\Carbon::parse($item->submitted_at)->format('d/m/Y H:i') }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif -->
    </div>
</div>

</x-layouts.app>
