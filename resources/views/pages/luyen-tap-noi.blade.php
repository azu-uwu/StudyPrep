<x-layouts.app active="luyen-tap" title="StudyPrep - Luyện theo Kỹ năng Nói">

@push('styles')
    {{-- Trang Luyện Theo Kỹ Năng CSS (Bám sát 100% ảnh mẫu tham chiếu) --}}
    <link rel="stylesheet" href="{{ asset('css/pages/ky-nang.css') }}">
@endpush

<div class="sp-skill-card-wrapper">
    <div class="sp-skill-card">

        {{-- 1. Header: Nút quay lại & Tiêu đề --}}
        <div class="sp-skill-header">
            <a href="{{ url('/luyen-tap') }}" class="sp-skill-back-btn" title="Quay lại trang Luyện tập" aria-label="Quay lại Luyện tập">
                <svg viewBox="0 0 24 24" fill="none">
                    <path d="M15 19l-7-7 7-7" stroke="#111C2D" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </a>
            <h1 class="sp-skill-title">Luyện theo Kỹ năng</h1>
        </div>

        {{-- 2. Thanh điều hướng các kỹ năng (Skill Tabs) --}}
        <nav class="sp-skill-tabs" role="tablist" aria-label="Danh sách kỹ năng">
            {{-- Tab 1: NGHE --}}
            <a href="{{ route('luyen-tap.nghe') }}" class="sp-skill-tab-item" role="tab" aria-selected="false">
                <div class="sp-skill-tab-icon sp-skill-tab-icon--nghe">
                    <svg viewBox="0 0 24 24" fill="none">
                        <path d="M12 4a8 8 0 0 0-8 8v3a3 3 0 0 0 3 3h1a1 1 0 0 0 1-1v-4a1 1 0 0 0-1-1H5.07A7 7 0 0 1 19 12v.07A1 1 0 0 0 18 13h-1a1 1 0 0 0-1 1v4a1 1 0 0 0 1 1h1a3 3 0 0 0 3-3v-3a8 8 0 0 0-8-8Z" fill="white"/>
                    </svg>
                </div>
                <span>NGHE</span>
            </a>

            {{-- Tab 2: ĐỌC --}}
            <a href="{{ url('/luyen-tap/doc') }}" class="sp-skill-tab-item" role="tab" aria-selected="false">
                <div class="sp-skill-tab-icon sp-skill-tab-icon--doc">
                    <svg viewBox="0 0 24 24" fill="none">
                        <path d="M4 4.5A2.5 2.5 0 0 1 6.5 2H20a1 1 0 0 1 1 1v18a1 1 0 0 1-1 1H6.5A2.5 2.5 0 0 1 4 19.5v-15ZM6.5 4A.5.5 0 0 0 6 4.5v15a.5.5 0 0 0 .5.5H19V4H6.5Z" fill="white"/>
                        <path d="M9 8h6M9 12h6M9 16h4" stroke="white" stroke-width="1.5" stroke-linecap="round"/>
                    </svg>
                </div>
                <span>ĐỌC</span>
            </a>

            {{-- Tab 3: NÓI (Active bám sát ảnh mẫu) --}}
            <a href="{{ url('/luyen-tap/noi') }}" class="sp-skill-tab-item is-active" role="tab" aria-selected="true">
                <div class="sp-skill-tab-icon sp-skill-tab-icon--noi">
                    <svg viewBox="0 0 24 24" fill="none">
                        <path d="M12 2a4 4 0 0 1 4 4v6a4 4 0 0 1-8 0V6a4 4 0 0 1 4-4Z" fill="white"/>
                        <path d="M6 10a6 6 0 0 0 12 0M12 18v4M8 22h8" stroke="white" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </div>
                <span>NÓI</span>
            </a>

            {{-- Tab 4: VIẾT --}}
            <a href="{{ url('/luyen-tap/viet') }}" class="sp-skill-tab-item" role="tab" aria-selected="false">
                <div class="sp-skill-tab-icon sp-skill-tab-icon--viet">
                    <svg viewBox="0 0 24 24" fill="none">
                        <path d="M17 3a2.83 2.83 0 0 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3Z" fill="white"/>
                    </svg>
                </div>
                <span>VIẾT</span>
            </a>
        </nav>

        {{-- 3. Danh sách 5 Part luyện kỹ năng Nói theo chuẩn TOEIC ETS --}}
        <div class="sp-exercise-list">
            {{-- Part 1: Câu 1–2 - Read a Text Aloud --}}
            <a href="{{ route('luyen-tap.noi.phat-am', ['part' => 1]) }}" class="sp-exercise-card" role="button" aria-label="Luyện Part 1: Read a Text Aloud">
                <div class="sp-exercise-card__main">
                    <div class="sp-exercise-icon-wrap sp-exercise-icon-wrap--mint">
                        <svg viewBox="0 0 24 24" fill="none">
                            <rect x="3" y="4" width="18" height="15" rx="3.5" stroke="#059669" stroke-width="2"/>
                            <path d="M7 8.5h10M7 12.5h5.5" stroke="#059669" stroke-width="2" stroke-linecap="round"/>
                            <path d="M6.5 15.5c1.2-1 2.4-1 3.6 0s2.4 1 3.6 0" stroke="#059669" stroke-width="1.8" stroke-linecap="round"/>
                            <path d="M17 19.5l2-2.5 2 2.5" stroke="#059669" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </div>
                    <div class="sp-exercise-text">
                        <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 4px;">
                            <span style="display: inline-block; background: #E6F7F0; color: #059669; font-size: 11px; font-weight: 800; padding: 2px 8px; border-radius: 6px;">Câu 1–2</span>
                            <h2 class="sp-exercise-title" style="margin: 0;">Part 1: Read a Text Aloud</h2>
                        </div>
                        <p class="sp-exercise-desc">Đọc to đoạn văn bản hiển thị trên màn hình, luyện phát âm, trọng âm và ngữ điệu.</p>
                    </div>
                </div>
                <svg class="sp-exercise-chevron" viewBox="0 0 24 24" fill="none">
                    <path d="M9 18l6-6-6-6" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </a>

            {{-- Part 2: Câu 3–4 - Describe a Picture --}}
            <a href="{{ route('luyen-tap.noi.phat-am', ['part' => 2]) }}" class="sp-exercise-card" role="button" aria-label="Luyện Part 2: Describe a Picture">
                <div class="sp-exercise-card__main">
                    <div class="sp-exercise-icon-wrap sp-exercise-icon-wrap--lavender">
                        <svg viewBox="0 0 24 24" fill="none">
                            <rect x="3" y="3" width="18" height="18" rx="4" stroke="#4F46E5" stroke-width="2"/>
                            <circle cx="8.5" cy="8.5" r="2" fill="#4F46E5"/>
                            <path d="M21 16l-5-5-8 8" stroke="#4F46E5" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M14 14l3-3 4 4" stroke="#4F46E5" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </div>
                    <div class="sp-exercise-text">
                        <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 4px;">
                            <span style="display: inline-block; background: #EEF2FF; color: #4F46E5; font-size: 11px; font-weight: 800; padding: 2px 8px; border-radius: 6px;">Câu 3–4</span>
                            <h2 class="sp-exercise-title" style="margin: 0;">Part 2: Describe a Picture</h2>
                        </div>
                        <p class="sp-exercise-desc">Quan sát hình ảnh và miêu tả chi tiết trong thời gian quy định (người, hành động, vị trí, không gian).</p>
                    </div>
                </div>
                <svg class="sp-exercise-chevron" viewBox="0 0 24 24" fill="none">
                    <path d="M9 18l6-6-6-6" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </a>

            {{-- Part 3: Câu 5–7 - Respond to Questions --}}
            <a href="{{ route('luyen-tap.noi.phat-am', ['part' => 3]) }}" class="sp-exercise-card" role="button" aria-label="Luyện Part 3: Respond to Questions">
                <div class="sp-exercise-card__main">
                    <div class="sp-exercise-icon-wrap sp-exercise-icon-wrap--amber">
                        <svg viewBox="0 0 24 24" fill="none">
                            <path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z" stroke="#D97706" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M9.5 9.5c.3-.8 1-1.5 2-1.5 1.4 0 2.5 1 2.5 2.2 0 1.5-2 2-2 3M12 16h.01" stroke="#D97706" stroke-width="2" stroke-linecap="round"/>
                        </svg>
                    </div>
                    <div class="sp-exercise-text">
                        <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 4px;">
                            <span style="display: inline-block; background: #FEF3C7; color: #D97706; font-size: 11px; font-weight: 800; padding: 2px 8px; border-radius: 6px;">Câu 5–7</span>
                            <h2 class="sp-exercise-title" style="margin: 0;">Part 3: Respond to Questions</h2>
                        </div>
                        <p class="sp-exercise-desc">Trả lời các câu hỏi tình huống giao tiếp thường ngày hoặc công việc (thời gian trả lời 15s - 30s).</p>
                    </div>
                </div>
                <svg class="sp-exercise-chevron" viewBox="0 0 24 24" fill="none">
                    <path d="M9 18l6-6-6-6" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </a>

            {{-- Part 4: Câu 8–10 - Respond to Questions Using Information Provided --}}
            <a href="{{ route('luyen-tap.noi.phat-am', ['part' => 4]) }}" class="sp-exercise-card" role="button" aria-label="Luyện Part 4: Respond to Questions Using Information Provided">
                <div class="sp-exercise-card__main">
                    <div class="sp-exercise-icon-wrap" style="background: #E0F2FE; color: #0284C7;">
                        <svg viewBox="0 0 24 24" fill="none">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8l-6-6Z" stroke="#0284C7" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M14 2v6h6M16 13H8M16 17H8M10 9H8" stroke="#0284C7" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </div>
                    <div class="sp-exercise-text">
                        <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 4px;">
                            <span style="display: inline-block; background: #E0F2FE; color: #0284C7; font-size: 11px; font-weight: 800; padding: 2px 8px; border-radius: 6px;">Câu 8–10</span>
                            <h2 class="sp-exercise-title" style="margin: 0;">Part 4: Respond Using Information Provided</h2>
                        </div>
                        <p class="sp-exercise-desc">Đọc lịch trình, hóa đơn, thông báo và trả lời các câu hỏi dựa trên thông tin đã cung cấp.</p>
                    </div>
                </div>
                <svg class="sp-exercise-chevron" viewBox="0 0 24 24" fill="none">
                    <path d="M9 18l6-6-6-6" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </a>

            {{-- Part 5: Câu 11 - Express an Opinion --}}
            <a href="{{ route('luyen-tap.noi.phat-am', ['part' => 5]) }}" class="sp-exercise-card" role="button" aria-label="Luyện Part 5: Express an Opinion">
                <div class="sp-exercise-card__main">
                    <div class="sp-exercise-icon-wrap sp-exercise-icon-wrap--rose">
                        <svg viewBox="0 0 24 24" fill="none">
                            <path d="M12 2a7 7 0 0 0-7 7c0 2.5 1.3 4.7 3.2 5.9.8.5 1.3 1.4 1.4 2.4l.2 1.7h4.4l.2-1.7c.1-1 .6-1.9 1.4-2.4C17.7 13.7 19 11.5 19 9a7 7 0 0 0-7-7z" stroke="#E11D48" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M9 21h6" stroke="#E11D48" stroke-width="2" stroke-linecap="round"/>
                        </svg>
                    </div>
                    <div class="sp-exercise-text">
                        <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 4px;">
                            <span style="display: inline-block; background: #FFE4E6; color: #E11D48; font-size: 11px; font-weight: 800; padding: 2px 8px; border-radius: 6px;">Câu 11</span>
                            <h2 class="sp-exercise-title" style="margin: 0;">Part 5: Express an Opinion</h2>
                        </div>
                        <p class="sp-exercise-desc">Trình bày quan điểm cá nhân, lập luận và đưa ra lý do giải thích cho một vấn đề được đưa ra.</p>
                    </div>
                </div>
                <svg class="sp-exercise-chevron" viewBox="0 0 24 24" fill="none">
                    <path d="M9 18l6-6-6-6" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </a>
        </div>

    </div>
</div>

</x-layouts.app>
