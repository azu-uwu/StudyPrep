<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>StudyPrep - Luyện nói (Speaking Practice)</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">

    {{-- Nunito & Instrument Sans Fonts --}}
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link rel="stylesheet" href="https://fonts.bunny.net/css?family=nunito:400,600,700,800|instrument-sans:400,500,600,700">

    {{-- Core Design System --}}
    <link rel="stylesheet" href="{{ asset('css/studyprep-core.css') }}">

    {{-- CSS riêng của trang Luyện nói (Full screen, no sidebar) --}}
    <link rel="stylesheet" href="{{ asset('css/pages/luyen-noi.css') }}">

    <style>
        .sp-ai-eval-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%);
            color: #ffffff;
            border: none;
            padding: 6px 14px;
            border-radius: 8px;
            font-size: 12.5px;
            font-weight: 750;
            cursor: pointer;
            transition: all 0.2s ease;
            box-shadow: 0 2px 4px rgba(2, 132, 199, 0.25);
        }
        .sp-ai-eval-btn:hover {
            opacity: 0.95;
            transform: translateY(-1px);
            box-shadow: 0 4px 8px rgba(2, 132, 199, 0.35);
        }
        .sp-ai-eval-btn:disabled {
            opacity: 0.65;
            cursor: not-allowed;
            transform: none;
        }
        .sp-ai-card {
            background: #ffffff;
            border: 1.5px solid #e0f2fe;
            border-radius: 14px;
            padding: 18px 20px;
            box-shadow: 0 4px 15px -3px rgba(2, 132, 199, 0.08), 0 2px 6px -2px rgba(0, 0, 0, 0.04);
            margin-top: 10px;
        }
        .sp-ai-card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            border-bottom: 1px solid #f1f5f9;
            padding-bottom: 14px;
            margin-bottom: 14px;
            flex-wrap: wrap;
        }
        .sp-ai-icon-badge {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            background: #f0f9ff;
            display: grid;
            place-items: center;
            font-size: 20px;
            border: 1px solid #bae6fd;
        }
        .sp-ai-card-title {
            margin: 0;
            font-size: 14.5px;
            font-weight: 800;
            color: #0f172a;
        }
        .sp-ai-card-subtitle {
            font-size: 11.5px;
            color: #64748b;
        }
        .sp-ai-total-score {
            padding: 6px 14px;
            border-radius: 10px;
            border: 2px solid;
            background: #f8fafc;
            display: flex;
            align-items: baseline;
            gap: 4px;
        }
        .sp-ai-score-num {
            font-size: 22px;
            font-weight: 900;
            line-height: 1;
        }
        .sp-ai-score-max {
            font-size: 11.5px;
            font-weight: 700;
            color: #64748b;
        }
        .sp-ai-criteria-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 12px;
            margin-bottom: 16px;
        }
        .sp-ai-crit-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 10px 14px;
        }
        .sp-ai-crit-title {
            display: flex;
            justify-content: space-between;
            font-size: 12px;
            font-weight: 700;
            color: #334155;
            margin-bottom: 6px;
        }
        .sp-ai-crit-bar {
            height: 7px;
            border-radius: 999px;
            background: #e2e8f0;
            overflow: hidden;
        }
        .sp-ai-crit-fill {
            height: 100%;
            border-radius: 999px;
            transition: width 0.6s ease;
        }
        .sp-ai-section {
            background: #f8fafc;
            border-left: 3px solid #0284c7;
            border-radius: 0 8px 8px 0;
            padding: 10px 14px;
            margin-bottom: 10px;
        }
        .sp-ai-section--tip {
            border-left-color: #f59e0b;
            background: #fffbeb;
        }
        .sp-ai-sec-title {
            font-size: 12.5px;
            color: #1e293b;
            display: block;
            margin-bottom: 4px;
        }
        .sp-ai-sec-body {
            font-size: 13px;
            color: #475569;
            line-height: 1.55;
        }
        @keyframes spSpin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        .sp-exit-modal-backdrop {
            position: fixed;
            inset: 0;
            z-index: 9999;
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(15, 23, 42, 0.55);
            backdrop-filter: blur(2px);
            padding: 16px;
        }
        .sp-exit-modal-backdrop[hidden] {
            display: none !important;
        }
        .sp-exit-modal-dialog {
            width: min(100%, 440px);
            background: #ffffff;
            border-radius: 14px;
            padding: 24px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.22);
        }
        .sp-exit-modal-title {
            margin: 0 0 10px;
            font-size: 17px;
            font-weight: 800;
            color: #0f172a;
        }
        .sp-exit-modal-body {
            margin: 0;
            font-size: 13.5px;
            line-height: 1.6;
            color: #475569;
        }
        .sp-exit-modal-actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 20px;
        }
        .sp-exit-btn-stay {
            border: 1px solid #cbd5e1;
            background: #ffffff;
            color: #334155;
            font-size: 13px;
            font-weight: 700;
            padding: 8px 16px;
            border-radius: 8px;
            cursor: pointer;
        }
        .sp-exit-btn-stay:hover {
            background: #f1f5f9;
        }
        .sp-exit-btn-leave {
            border: 1px solid #dc2626;
            background: #dc2626;
            color: #ffffff;
            font-size: 13px;
            font-weight: 700;
            padding: 8px 16px;
            border-radius: 8px;
            cursor: pointer;
        }
        .sp-exit-btn-leave:hover {
            background: #b91c1c;
        }
        /* CHỐNG GIAN LẬN: TOÀN MÀN HÌNH & CẢNH BÁO DI CHUỘT / CHUYỂN TAB */
        body.sp-speaking-locked {
            user-select: none;
            -webkit-user-select: none;
        }
        body.sp-speaking-locked textarea,
        body.sp-speaking-locked input {
            user-select: text;
            -webkit-user-select: text;
        }
        .sp-anticheat-mouse-banner {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 10020;
            background: linear-gradient(90deg, #dc2626 0%, #b91c1c 100%);
            color: #ffffff;
            font-size: 13px;
            font-weight: 800;
            text-align: center;
            padding: 10px 16px;
            box-shadow: 0 4px 18px rgba(220, 38, 38, 0.35);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }
        .sp-anticheat-mouse-banner[hidden] {
            display: none !important;
        }
        .sp-anticheat-gate-overlay {
            position: fixed;
            inset: 0;
            z-index: 10010;
            background: rgba(15, 23, 42, 0.88);
            backdrop-filter: blur(8px);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .sp-anticheat-gate-overlay[hidden] {
            display: none !important;
        }
        .sp-anticheat-gate-card {
            width: min(100%, 470px);
            background: #ffffff;
            border-radius: 16px;
            padding: 28px 26px;
            text-align: center;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.35);
        }
        .sp-anticheat-gate-icon {
            width: 56px;
            height: 56px;
            margin: 0 auto 14px;
            border-radius: 14px;
            background: #fef2f2;
            color: #dc2626;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 26px;
            border: 1.5px solid #fecaca;
        }
        .sp-anticheat-gate-title {
            margin: 0 0 10px;
            font-size: 18px;
            font-weight: 800;
            color: #0f172a;
        }
        .sp-anticheat-gate-desc {
            margin: 0 0 16px;
            font-size: 13.5px;
            line-height: 1.65;
            color: #475569;
        }
        .sp-anticheat-violation-pill {
            display: inline-block;
            background: #fef2f2;
            color: #dc2626;
            border: 1px solid #fca5a5;
            border-radius: 999px;
            padding: 4px 12px;
            font-size: 12px;
            font-weight: 800;
            margin-bottom: 16px;
        }
        .sp-anticheat-violation-pill[hidden] {
            display: none !important;
        }
        .sp-anticheat-btn-primary {
            width: 100%;
            border: none;
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
            color: #ffffff;
            font-size: 14px;
            font-weight: 800;
            padding: 12px 18px;
            border-radius: 10px;
            cursor: pointer;
            margin-bottom: 10px;
            box-shadow: 0 4px 14px rgba(37, 99, 235, 0.35);
        }
        .sp-anticheat-btn-primary:hover {
            opacity: 0.95;
        }
        .sp-anticheat-btn-secondary {
            width: 100%;
            border: 1px solid #e2e8f0;
            background: #f8fafc;
            color: #64748b;
            font-size: 12.5px;
            font-weight: 700;
            padding: 9px 14px;
            border-radius: 9px;
            cursor: pointer;
        }
        .sp-anticheat-btn-secondary:hover {
            background: #f1f5f9;
            color: #0f172a;
        }
    </style>
</head>
<body class="sp-speaking-locked">

    {{-- Cảnh báo tức thì khi di chuột ra khỏi màn hình luyện Nói --}}
    <div class="sp-anticheat-mouse-banner" id="speakingMouseBanner" hidden>
        <span>⚠️</span>
        <span id="speakingMouseBannerText">Cảnh báo chống gian lận: Không được di chuột ra khỏi màn hình luyện tập hoặc mở tab khác!</span>
    </div>

    {{-- Màn hình khóa Toàn màn hình chống gian lận --}}
    <div class="sp-anticheat-gate-overlay" id="speakingFullscreenGate">
        <div class="sp-anticheat-gate-card" role="dialog" aria-modal="true" aria-labelledby="speakingGateTitle">
            <div class="sp-anticheat-gate-icon">🔒</div>
            <h2 class="sp-anticheat-gate-title" id="speakingGateTitle">Chế độ luyện Nói toàn màn hình</h2>
            <div class="sp-anticheat-violation-pill" id="speakingViolationPill" hidden>Vi phạm: 0 lần</div>
            <p class="sp-anticheat-gate-desc" id="speakingGateDesc">
                Nhấn nút bên dưới để bật <strong>Toàn màn hình</strong> (ẩn thanh Tab &amp; thanh địa chỉ trình duyệt). Không di chuột ra ngoài màn hình, không chuyển tab khi đang luyện tập hoặc ghi âm.
            </p>
            <button type="button" class="sp-anticheat-btn-primary" id="btnEnterSpeakingFullscreen" onclick="enterSpeakingFullscreen()">
                🔒 Vào toàn màn hình &amp; Bắt đầu luyện Nói
            </button>
            <button type="button" class="sp-anticheat-btn-secondary" onclick="openSpeakingExitModal()">
                Thoát phòng luyện Nói
            </button>
        </div>
    </div>

    @php
        $type = request('type', 'sentence'); // 'sentence' hoặc 'passage'
        $reqId = (int)request('id', 1);
        $backUrl = url('/luyen-tap/noi');
    @endphp

    <div class="sp-speaking-page">

        {{-- 1. Top Header Bar: Logo (không link thoát) + Nút ✕ có xác nhận + Tiêu đề bài + Bookmark/Báo cáo --}}
        <header class="sp-speaking-header">
            <div class="sp-speaking-logo-wrap" style="cursor: default; user-select: none;" aria-label="StudyPrep">
                <img class="sp-speaking-logo" src="{{ asset('images/logo.svg') }}" alt="StudyPrep">
            </div>

            <button type="button" id="speakingExitBtn" class="sp-speaking-close-btn" onclick="openSpeakingExitModal()" title="Thoát bài luyện nói" aria-label="Đóng bài luyện nói">
                <svg viewBox="0 0 24 24" fill="none">
                    <path d="M18 6L6 18M6 6l12 12" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </button>

            <h2 class="sp-speaking-header-title" id="speakingHeaderTitle">1. If you have a good job, think smart.</h2>

            {{-- Các nút hành động bên phải: Lưu (Bookmark) và Báo cáo (Ảnh 2 & Ảnh 4) --}}
            <div class="sp-speaking-header-actions">
                <button type="button" class="sp-header-action-btn" id="headerBookmarkBtn" onclick="toggleHeaderBookmark()" title="Lưu bài học vào danh sách yêu thích">
                    <svg viewBox="0 0 24 24">
                        <path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"></path>
                    </svg>
                    <span id="headerBookmarkLabel">Lưu</span>
                </button>

                <button type="button" class="sp-header-action-btn" onclick="openReportModal()" title="Báo cáo lỗi nội dung hoặc âm thanh">
                    <svg viewBox="0 0 24 24">
                        <path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"></path>
                        <line x1="4" y1="22" x2="4" y2="15"></line>
                    </svg>
                    <span>Báo cáo</span>
                </button>
            </div>
        </header>

        {{-- 2. Vùng nội dung chính --}}
        <main class="sp-speaking-main">

            {{-- Tiêu đề trang: Part Title & Timing Badge --}}
            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; margin-bottom: 12px;">
                <h1 class="sp-speaking-title" style="margin: 0;">{{ $partTitle ?? 'Luyện nói TOEIC Speaking' }}</h1>
                <div id="partTimingGuide" style="display: inline-flex; align-items: center; gap: 8px; font-size: 12px; font-weight: 750; color: #0284c7; background: #f0f9ff; border: 1px solid #bae6fd; padding: 5px 12px; border-radius: 8px;">
                    <span>⏱</span> <span id="partTimingText">Chuẩn bị: 45s • Trả lời: 45s</span>
                </div>
            </div>

            {{-- Dòng chọn chế độ: Phát âm / Shadowing --}}
            <div class="sp-speaking-mode-row">
                <span class="sp-speaking-mode-label">Chế độ</span>
                <button type="button" class="sp-mode-btn sp-mode-btn--active" id="modePronounceBtn" onclick="switchMode('pronounce')">
                    <svg viewBox="0 0 24 24">
                        <path d="M3 9v6h4l5 5V4L7 9H3zm13.5 3c0-1.77-1.02-3.29-2.5-4.03v8.05c1.48-.73 2.5-2.25 2.5-4.02zM14 3.23v2.06c2.89.86 5 3.54 5 6.71s-2.11 5.85-5 6.71v2.06c4.01-.91 7-4.49 7-8.77s-2.99-7.86-7-8.77z"/>
                    </svg>
                    <span>Phát âm</span>
                </button>
                <button type="button" class="sp-mode-btn sp-mode-btn--inactive" id="modeShadowingBtn" onclick="switchMode('shadowing')">
                    <svg viewBox="0 0 24 24">
                        <path d="M16 11c1.66 0 2.99-1.34 2.99-3S17.66 5 16 5c-1.66 0-3 1.34-3 3s1.34 3 3 3zm-8 0c1.66 0 2.99-1.34 2.99-3S9.66 5 8 5C6.34 5 5 6.34 5 8s1.34 3 3 3zm0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5c0-2.33-4.67-3.5-7-3.5zm8 0c-.29 0-.62.02-.97.05 1.16.84 1.97 1.97 1.97 3.45V19h6v-2.5c0-2.33-4.67-3.5-7-3.5z"/>
                    </svg>
                    <span>Shadowing</span>
                </button>
            </div>

            {{-- 3. Thanh Audio Player Controller --}}
            <div class="sp-audio-player-bar">
                <button type="button" class="sp-player-play-btn" id="playerPlayBtn" onclick="togglePlayAudio()" aria-label="Phát âm thanh">
                    <svg viewBox="0 0 24 24" id="playIcon">
                        <polygon points="5 3 19 12 5 21 5 3"></polygon>
                    </svg>
                </button>

                <button type="button" class="sp-player-speed-btn" id="playerSpeedBtn" onclick="toggleSpeed()" title="Tốc độ phát">
                    1x
                </button>

                <span class="sp-player-time" id="playerCurrentTime">00:00</span>

                <div class="sp-player-track-container" id="playerTrackContainer" onclick="seekAudio(event)">
                    <div class="sp-player-track">
                        <div class="sp-player-fill" id="playerFill"></div>
                    </div>
                    <div class="sp-player-thumb" id="playerThumb"></div>
                </div>

                <span class="sp-player-time" id="playerDuration">00:02</span>

                <button type="button" class="sp-player-voice-btn" id="playerVoiceBtn" onclick="toggleVoiceDropdown()" title="Chọn giọng đọc thử TTS">
                    <span id="voiceName">John</span>
                    <svg viewBox="0 0 24 24" fill="none">
                        <path d="M6 9l6 6 6-6" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </button>
            </div>

            {{-- Ghi chú phân biệt rõ TTS phát âm thử vs Audio chuẩn --}}
            <div style="font-size: 12px; color: #64748B; margin: -16px 0 16px 12px; display: flex; align-items: center; gap: 6px;">
                <span style="display: inline-block; width: 6px; height: 6px; border-radius: 50%; background: #0076FE;"></span>
                <span>Giọng đọc phát âm thử (Web Speech TTS). Audio chính thức đang chờ dữ liệu xuất bản từ Admin.</span>
            </div>

            {{-- 4. Khung nội dung luyện tập chính (Viền nét đứt chuẩn Ảnh 2 & Ảnh 4) --}}
            <div class="sp-sentence-box">
                {{-- Hiển thị câu đơn (Sentence) hoặc đoạn văn (Passage) --}}
                <div class="sp-sentence-text" id="sentenceDisplay"></div>

                {{-- Khung hiển thị bản dịch tiếng Việt khi nhấn Dịch --}}
                <div class="sp-sentence-translation" id="sentenceTranslation"></div>
            </div>

            {{-- 5. Hàng công cụ phụ trợ: Dịch và Lời nhắc --}}
            <div class="sp-tools-row">
                <div class="sp-tools-left">
                    <button type="button" class="sp-tool-btn sp-tool-btn--outline" id="translateBtn" onclick="toggleTranslation()">
                        <svg viewBox="0 0 24 24" fill="none">
                            <path d="M5 8h14M12 4v4m-4 8c1.5-2 3.5-3.5 6-4M7 19c2-1.5 3.5-3.5 4.5-6M15 11l4 9M19 18h-6" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                        <span>Dịch</span>
                    </button>
                </div>

                <p class="sp-tools-hint">Ấn vào từ để nghe phát âm.</p>
            </div>

            {{-- 6. Điều hướng câu trước / câu tiếp --}}
            <div class="sp-nav-buttons-row">
                <button type="button" class="sp-nav-btn" id="prevQuestionBtn" onclick="navigateItem(-1)">
                    ← Câu trước
                </button>
                <button type="button" class="sp-nav-btn" id="nextQuestionBtn" onclick="navigateItem(1)">
                    Câu tiếp →
                </button>
            </div>

            {{-- Đường phân cách --}}
            <hr class="sp-section-divider">

            {{-- 7. Khu vực "Ghi âm của tôi" (Microphone thật qua MediaRecorder API) --}}
            <section class="sp-recordings-section" aria-label="Ghi âm của tôi">
                <div class="sp-recordings-header">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/>
                        <path d="M19 10v2a7 7 0 0 1-14 0v-2"/>
                        <line x1="12" y1="19" x2="12" y2="23"/>
                        <line x1="8" y1="23" x2="16" y2="23"/>
                    </svg>
                    <span>Ghi âm của tôi</span>
                </div>

                {{-- Khung rỗng ban đầu chuẩn Ảnh 2 & 4 --}}
                <div class="sp-recordings-empty" id="recordingsEmpty">
                    <svg class="sp-empty-folder-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>
                    </svg>
                    <p class="sp-recordings-empty-text">
                        Bạn chưa có ghi âm nào. Hãy bắt đầu ghi âm để kiểm tra kỹ năng phát âm của bạn.
                    </p>
                </div>

                {{-- Danh sách bài ghi âm thực tế của người dùng --}}
                <div id="recordingsList" style="display: none;"></div>
            </section>

        </main>

        {{-- 8. Fixed Bottom Bar: Nút (+) bên trái & Nút Micro lớn ở giữa --}}
        <footer class="sp-speaking-bottom-bar">
            <div class="sp-bottom-left-action">
                <button type="button" class="sp-circle-plus-btn" title="Thêm ghi chú bài học" onclick="showNoteToast()" aria-label="Thêm ghi chú">
                    <svg viewBox="0 0 24 24" fill="none">
                        <path d="M12 5v14M5 12h14" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </button>
            </div>

            <div class="sp-bottom-center-action">
                <div class="sp-recording-status-toast" id="recordingToast">
                    🎙 Đang ghi âm... Nhấn lại để hoàn tất
                </div>

                <button type="button" class="sp-main-mic-btn" id="mainMicBtn" onclick="toggleRealRecording()" aria-label="Ghi âm giọng nói qua Microphone">
                    <svg viewBox="0 0 24 24">
                        <path d="M12 14c1.66 0 3-1.34 3-3V5c0-1.66-1.34-3-3-3S9 3.34 9 5v6c0 1.66 1.34 3 3 3z"/>
                        <path d="M17 11c0 2.76-2.24 5-5 5s-5-2.24-5-5H5c0 3.53 2.61 6.43 6 6.92V21h2v-3.08c3.39-.49 6-3.39 6-6.92h-2z"/>
                    </svg>
                </button>
            </div>
        </footer>

    </div>

    {{-- Modal xác nhận thoát khỏi màn hình luyện tập Nói --}}
    <div class="sp-exit-modal-backdrop" id="speakingExitModal" hidden>
        <div class="sp-exit-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="speakingExitModalTitle">
            <h2 class="sp-exit-modal-title" id="speakingExitModalTitle">Rời khỏi bài luyện tập Nói?</h2>
            <p class="sp-exit-modal-body">
                Bạn đang ở trong phòng luyện tập kỹ năng Nói. Các bản ghi âm chưa gửi chấm điểm sẽ không được lưu nếu bạn rời khỏi màn hình này.
            </p>
            <div class="sp-exit-modal-actions">
                <button type="button" class="sp-exit-btn-stay" onclick="closeSpeakingExitModal()">Ở lại luyện tiếp</button>
                <button type="button" class="sp-exit-btn-leave" onclick="confirmSpeakingExit()">Xác nhận thoát</button>
            </div>
        </div>
    </div>

    {{-- JavaScript điều khiển toàn bộ tương tác --}}
    <script>
        const currentPracticeType = "{{ $type }}"; // 'sentence' hoặc 'passage'
        const currentPart = {{ $part ?? 1 }};
        const initialId = {{ $reqId }};

        // Dữ liệu câu hỏi thực tế tải từ Database (bảng questions)
        const dbDataset = @json($dataset ?? []);
        const activeDataset = (Array.isArray(dbDataset) && dbDataset.length > 0) ? dbDataset : [
            {
                id: 1,
                title: "1. If you have a good job, think smart.",
                fullText: "If you have a good job, think smart.",
                chunks: [
                    { text: "If you have a good job,", color: "red" },
                    { text: "think smart.", color: "green" }
                ],
                translation: "Nếu bạn có một công việc tốt, hãy suy nghĩ thông minh."
            }
        ];
        const storageBookmarkKey = 'studyprep_speaking_part_' + currentPart + '_bookmarks';
        const storageCountKey = 'studyprep_speaking_part_' + currentPart + '_counts';

        // Tìm chỉ số phần tử theo id
        let currentIndex = activeDataset.findIndex(item => item.id === initialId);
        if (currentIndex === -1) currentIndex = 0;

        // Trạng thái Audio Player
        let isPlaying = false;
        let playInterval = null;
        let playProgress = 0;
        let currentSpeed = 1;
        const speeds = [0.75, 1, 1.25];
        let voicesList = ['John (US)', 'Emma (UK)', 'Alex (AU)'];
        let currentVoiceIndex = 0;

        // Trạng thái MediaRecorder Microphone
        let mediaRecorder = null;
        let audioChunks = [];
        let isRecording = false;
        let recordStartTime = 0;
        let recordTimerInterval = null;

        // Render bài học hiện tại
        function renderItem(index) {
            const data = activeDataset[index];
            if (!data) return;

            document.getElementById('speakingHeaderTitle').textContent = data.title;

            // Render Chunks màu sắc và từ có thể click nghe
            const displayEl = document.getElementById('sentenceDisplay');
            displayEl.className = (currentPracticeType === 'passage') ? 'sp-passage-display' : 'sp-sentence-text';
            displayEl.innerHTML = '';

            // Hiển thị hình ảnh tranh nếu có (Part 2: Describe a Picture)
            if (data.image_url) {
                const imgWrap = document.createElement('div');
                imgWrap.style.cssText = 'text-align: center; margin-bottom: 18px; background: #f8fafc; border: 1.5px solid #e2e8f0; border-radius: 14px; padding: 14px;';
                const img = document.createElement('img');
                img.src = data.image_url;
                img.alt = 'Hình ảnh bài thi Speaking';
                img.style.cssText = 'max-width: 100%; max-height: 380px; object-fit: contain; border-radius: 8px; box-shadow: 0 4px 12px rgba(0,0,0,0.06);';
                imgWrap.appendChild(img);
                displayEl.appendChild(imgWrap);
            }

            // Hiển thị ngữ cảnh / tài liệu văn bản nếu có (Part 4: Information Provided)
            if (data.stimulus_text) {
                const stimWrap = document.createElement('div');
                stimWrap.style.cssText = 'margin-bottom: 16px; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 10px; padding: 14px; font-size: 13.5px; white-space: pre-wrap; line-height: 1.55; color: #1e293b;';
                stimWrap.textContent = data.stimulus_text;
                displayEl.appendChild(stimWrap);
            }

            // Cập nhật hướng dẫn thời gian chuẩn bị & thời gian nói
            const timingTextEl = document.getElementById('partTimingText');
            if (timingTextEl && (data.prep_time || data.response_time)) {
                timingTextEl.textContent = `Chuẩn bị: ${data.prep_time || 0}s • Thời gian nói: ${data.response_time || 0}s`;
            }

            if (data.chunks && Array.isArray(data.chunks)) {
                data.chunks.forEach((chunk, cIdx) => {
                    const chunkSpan = document.createElement('span');
                    chunkSpan.className = 'sp-chunk-' + chunk.color;
                    chunkSpan.title = 'Bấm để nghe cụm này';

                    // Tách từng từ chuẩn khoảng trắng để giữ đúng khoảng cách chữ tiêu chuẩn
                    const words = String(chunk.text || '').trim().split(/\s+/).filter(Boolean);
                    words.forEach((w, wIdx) => {
                        const wordSpan = document.createElement('span');
                        wordSpan.className = 'sp-clickable-word';
                        wordSpan.textContent = w;
                        wordSpan.onclick = function(e) {
                            e.stopPropagation();
                            speakWord(w.replace(/[.,/#!$%^&*;:{}=\-_`~()?'"]/g, ""));
                        };
                        chunkSpan.appendChild(wordSpan);
                        if (wIdx < words.length - 1) {
                            chunkSpan.appendChild(document.createTextNode(' '));
                        }
                    });

                    // Click cả cụm để nghe toàn cụm
                    chunkSpan.onclick = function() {
                        speakText(chunk.text);
                    };

                    displayEl.appendChild(chunkSpan);
                    if (cIdx < data.chunks.length - 1) {
                        displayEl.appendChild(document.createTextNode(' '));
                    }
                });
            } else if (data.fullText) {
                displayEl.appendChild(document.createTextNode(data.fullText));
            }

            // Bản dịch
            document.getElementById('sentenceTranslation').innerHTML = `💡 <strong>Bản dịch:</strong> ${data.translation || ''}`;

            // Nút chuyển bài
            const prevBtn = document.getElementById('prevQuestionBtn');
            const nextBtn = document.getElementById('nextQuestionBtn');
            prevBtn.disabled = (index === 0);
            prevBtn.className = (index === 0) ? 'sp-nav-btn sp-nav-btn--disabled' : 'sp-nav-btn';
            nextBtn.disabled = (index === activeDataset.length - 1);
            nextBtn.className = (index === activeDataset.length - 1) ? 'sp-nav-btn sp-nav-btn--disabled' : 'sp-nav-btn';

            // Cập nhật trạng thái Bookmark
            updateBookmarkButtonState(data.id);

            // Reset Audio player
            resetPlayer();
        }

        // Bookmark Header
        function getStoredBookmarks() {
            try {
                return JSON.parse(localStorage.getItem(storageBookmarkKey) || '[]');
            } catch (e) {
                return [];
            }
        }

        function updateBookmarkButtonState(id) {
            const bookmarks = getStoredBookmarks();
            const btn = document.getElementById('headerBookmarkBtn');
            const label = document.getElementById('headerBookmarkLabel');
            if (bookmarks.includes(id)) {
                btn.classList.add('is-active');
                label.textContent = 'Đã lưu';
            } else {
                btn.classList.remove('is-active');
                label.textContent = 'Lưu';
            }
        }

        function toggleHeaderBookmark() {
            const curItem = activeDataset[currentIndex];
            if (!curItem) return;
            let bookmarks = getStoredBookmarks();

            if (bookmarks.includes(curItem.id)) {
                bookmarks = bookmarks.filter(bId => bId !== curItem.id);
                showToastNotification('Đã gỡ bài học khỏi danh mục Bookmark');
            } else {
                bookmarks.push(curItem.id);
                showToastNotification('⭐ Đã thêm bài học vào danh mục Bookmark');
            }

            localStorage.setItem(storageBookmarkKey, JSON.stringify(bookmarks));
            updateBookmarkButtonState(curItem.id);
        }

        // Điều hướng câu trước / câu sau
        function navigateItem(direction) {
            const nextIdx = currentIndex + direction;
            if (nextIdx >= 0 && nextIdx < activeDataset.length) {
                currentIndex = nextIdx;
                renderItem(currentIndex);
                // Cập nhật URL mà không reload trang
                const newUrl = `${window.location.pathname}?part=${currentPart}&type=${currentPracticeType}&id=${activeDataset[currentIndex].id}`;
                window.history.pushState({ path: newUrl }, '', newUrl);
            }
        }

        // Chuyển đổi chế độ (Phát âm / Shadowing)
        function switchMode(mode) {
            const btnPronounce = document.getElementById('modePronounceBtn');
            const btnShadowing = document.getElementById('modeShadowingBtn');
            if (mode === 'pronounce') {
                btnPronounce.className = 'sp-mode-btn sp-mode-btn--active';
                btnShadowing.className = 'sp-mode-btn sp-mode-btn--inactive';
            } else {
                btnPronounce.className = 'sp-mode-btn sp-mode-btn--inactive';
                btnShadowing.className = 'sp-mode-btn sp-mode-btn--active';
            }
        }

        // Audio Player Controls (Web SpeechSynthesis)
        function togglePlayAudio() {
            if (isPlaying) {
                pauseAudio();
            } else {
                playAudio();
            }
        }

        function playAudio() {
            isPlaying = true;
            document.getElementById('playIcon').innerHTML = '<rect x="6" y="4" width="4" height="16"></rect><rect x="14" y="4" width="4" height="16"></rect>';

            const text = activeDataset[currentIndex].fullText;
            speakText(text, function() {
                pauseAudio();
            });

            // Ước lượng độ dài dựa theo số lượng từ
            const wordCount = text.split(' ').length;
            const estimatedDurationSec = Math.max(2, Math.round(wordCount / (2.5 * currentSpeed)));
            document.getElementById('playerDuration').textContent = `00:${estimatedDurationSec < 10 ? '0' + estimatedDurationSec : estimatedDurationSec}`;

            clearInterval(playInterval);
            const totalDurationMs = estimatedDurationSec * 1000;
            const startTime = Date.now() - (playProgress * totalDurationMs);

            playInterval = setInterval(() => {
                const elapsed = Date.now() - startTime;
                playProgress = Math.min(1, elapsed / totalDurationMs);

                const fillPercent = (playProgress * 100).toFixed(1) + '%';
                document.getElementById('playerFill').style.width = fillPercent;
                document.getElementById('playerThumb').style.left = fillPercent;

                const curSec = Math.floor(playProgress * estimatedDurationSec);
                document.getElementById('playerCurrentTime').textContent = `00:${curSec < 10 ? '0' + curSec : curSec}`;

                if (playProgress >= 1) {
                    pauseAudio();
                    resetPlayer();
                }
            }, 60);
        }

        function pauseAudio() {
            isPlaying = false;
            clearInterval(playInterval);
            document.getElementById('playIcon').innerHTML = '<polygon points="5 3 19 12 5 21 5 3"></polygon>';
            if ('speechSynthesis' in window) {
                window.speechSynthesis.cancel();
            }
        }

        function resetPlayer() {
            pauseAudio();
            playProgress = 0;
            document.getElementById('playerFill').style.width = '0%';
            document.getElementById('playerThumb').style.left = '0%';
            document.getElementById('playerCurrentTime').textContent = '00:00';
        }

        function toggleSpeed() {
            const curIdx = speeds.indexOf(currentSpeed);
            currentSpeed = speeds[(curIdx + 1) % speeds.length];
            document.getElementById('playerSpeedBtn').textContent = currentSpeed + 'x';
            if (isPlaying) {
                playAudio();
            }
        }

        function toggleVoiceDropdown() {
            currentVoiceIndex = (currentVoiceIndex + 1) % voicesList.length;
            const voice = voicesList[currentVoiceIndex];
            document.getElementById('voiceName').textContent = voice.split(' ')[0];
            showToastNotification(`Đã chuyển giọng đọc thử sang: ${voice}`);
        }

        function seekAudio(e) {
            const rect = document.getElementById('playerTrackContainer').getBoundingClientRect();
            const clickX = e.clientX - rect.left;
            playProgress = Math.max(0, Math.min(1, clickX / rect.width));
            const fillPercent = (playProgress * 100).toFixed(1) + '%';
            document.getElementById('playerFill').style.width = fillPercent;
            document.getElementById('playerThumb').style.left = fillPercent;
        }

        // Phát âm từ hoặc đoạn
        function speakWord(word) {
            if (!word) return;
            speakText(word);
        }

        function speakText(text, onEndCallback) {
            if ('speechSynthesis' in window) {
                window.speechSynthesis.cancel();
                const utterance = new SpeechSynthesisUtterance(text);
                utterance.lang = (currentVoiceIndex === 1) ? 'en-GB' : (currentVoiceIndex === 2 ? 'en-AU' : 'en-US');
                utterance.rate = currentSpeed;
                if (onEndCallback) {
                    utterance.onend = onEndCallback;
                    utterance.onerror = onEndCallback;
                }
                window.speechSynthesis.speak(utterance);
            } else {
                alert('Trình duyệt của bạn không hỗ trợ tính năng Web Speech.');
            }
        }

        // Bật / tắt Dịch
        function toggleTranslation() {
            const transBox = document.getElementById('sentenceTranslation');
            const btn = document.getElementById('translateBtn');
            if (transBox.style.display === 'block') {
                transBox.style.display = 'none';
                btn.classList.remove('is-active');
            } else {
                transBox.style.display = 'block';
                btn.classList.add('is-active');
            }
        }

        let recordingBlobs = {};
        let recordingMeta = {};
        let activeSpeechRecognition = null;
        let activeFinalTranscript = '';
        let activeInterimTranscript = '';
        let activeAudioContext = null;
        let activeVolumeMonitor = null;
        let activePeakVolume = 0;
        let activeSpeechSeconds = 0;

        function stopAudioAndSpeechMonitors() {
            if (activeVolumeMonitor) {
                clearInterval(activeVolumeMonitor);
                activeVolumeMonitor = null;
            }
            if (activeAudioContext) {
                try { activeAudioContext.close(); } catch (e) {}
                activeAudioContext = null;
            }
            if (activeSpeechRecognition) {
                try { activeSpeechRecognition.stop(); } catch (e) {}
                activeSpeechRecognition = null;
            }
        }

        // Ghi âm Micro thực tế với MediaRecorder API + đo âm lượng thật & nhận diện giọng nói en-US
        async function toggleRealRecording() {
            const micBtn = document.getElementById('mainMicBtn');
            const toast = document.getElementById('recordingToast');

            if (!isRecording) {
                // Yêu cầu quyền Micro thật từ trình duyệt (tạm bỏ qua blur do hộp thoại xin quyền micro)
                suppressSpeakingAntiCheat = true;
                try {
                    const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
                    setTimeout(() => { suppressSpeakingAntiCheat = false; }, 350);
                    audioChunks = [];
                    activeFinalTranscript = '';
                    activeInterimTranscript = '';
                    activePeakVolume = 0;
                    activeSpeechSeconds = 0;

                    // 1. Phân tích âm lượng thực tế bằng Web Audio API để phát hiện bản ghi im lặng
                    try {
                        const AudioCtx = window.AudioContext || window.webkitAudioContext;
                        if (AudioCtx) {
                            activeAudioContext = new AudioCtx();
                            const source = activeAudioContext.createMediaStreamSource(stream);
                            const analyser = activeAudioContext.createAnalyser();
                            analyser.fftSize = 1024;
                            source.connect(analyser);
                            const timeData = new Uint8Array(analyser.fftSize);
                            activeVolumeMonitor = setInterval(() => {
                                analyser.getByteTimeDomainData(timeData);
                                let sumSq = 0;
                                for (let i = 0; i < timeData.length; i++) {
                                    const norm = (timeData[i] - 128) / 128;
                                    sumSq += norm * norm;
                                }
                                const rms = Math.sqrt(sumSq / timeData.length);
                                if (rms > activePeakVolume) {
                                    activePeakVolume = rms;
                                }
                                // Ngưỡng tín hiệu tiếng nói vượt tiếng ồn nền
                                if (rms > 0.018) {
                                    activeSpeechSeconds += 0.1;
                                }
                            }, 100);
                        }
                    } catch (e) {
                        console.warn('AudioContext monitor unavailable:', e);
                    }

                    // 2. Nhận diện giọng nói tiếng Anh song song (Chrome/Edge SpeechRecognition)
                    try {
                        const SpeechRec = window.SpeechRecognition || window.webkitSpeechRecognition;
                        if (SpeechRec) {
                            const rec = new SpeechRec();
                            rec.lang = 'en-US';
                            rec.continuous = true;
                            rec.interimResults = true;
                            rec.onresult = function (event) {
                                let finalStr = '';
                                let interimStr = '';
                                for (let i = 0; i < event.results.length; i++) {
                                    const transcriptPiece = event.results[i][0] ? event.results[i][0].transcript : '';
                                    if (event.results[i].isFinal) {
                                        finalStr += transcriptPiece + ' ';
                                    } else {
                                        interimStr += transcriptPiece + ' ';
                                    }
                                }
                                activeFinalTranscript = finalStr.trim();
                                activeInterimTranscript = interimStr.trim();
                            };
                            rec.onerror = function () {};
                            rec.start();
                            activeSpeechRecognition = rec;
                        }
                    } catch (e) {
                        console.warn('SpeechRecognition unavailable:', e);
                    }

                    mediaRecorder = new MediaRecorder(stream);

                    mediaRecorder.ondataavailable = function(e) {
                        if (e.data && e.data.size > 0) {
                            audioChunks.push(e.data);
                        }
                    };

                    mediaRecorder.onstop = function() {
                        const capturedTranscript = (activeFinalTranscript + ' ' + activeInterimTranscript).trim();
                        const capturedDuration = Math.max(0.1, (Date.now() - recordStartTime) / 1000);
                        const capturedSpeechSec = Number(activeSpeechSeconds.toFixed(2));
                        const capturedPeak = Number(activePeakVolume.toFixed(4));
                        const capturedHasSpeech = (capturedTranscript.length > 0) || (capturedSpeechSec >= 0.35 && capturedPeak >= 0.015);

                        stopAudioAndSpeechMonitors();

                        if (discardCurrentRecording) {
                            discardCurrentRecording = false;
                            audioChunks = [];
                            stream.getTracks().forEach(track => track.stop());
                            return;
                        }
                        const audioBlob = new Blob(audioChunks, { type: 'audio/webm;codecs=opus' });
                        const audioUrl = URL.createObjectURL(audioBlob);
                        const durationSec = Math.max(1, Math.round(capturedDuration));
                        const recId = 'rec_' + Date.now();
                        recordingBlobs[recId] = audioBlob;
                        recordingMeta[recId] = {
                            durationSeconds: Number(capturedDuration.toFixed(1)),
                            speechSeconds: capturedSpeechSec,
                            peakVolume: capturedPeak,
                            hasSpeech: capturedHasSpeech,
                            transcription: capturedTranscript,
                        };
                        addRealRecordingItem(audioUrl, durationSec, recId, recordingMeta[recId]);

                        // Tắt các track micro
                        stream.getTracks().forEach(track => track.stop());
                    };

                    mediaRecorder.start();
                    isRecording = true;
                    recordStartTime = Date.now();
                    micBtn.classList.add('is-recording');
                    toast.classList.add('is-visible');
                    toast.textContent = '🎙 Đang ghi âm (00:00)... Nhấn lại để hoàn tất';

                    clearInterval(recordTimerInterval);
                    recordTimerInterval = setInterval(() => {
                        const elapsedSec = Math.round((Date.now() - recordStartTime) / 1000);
                        const s = elapsedSec < 10 ? '0' + elapsedSec : elapsedSec;
                        toast.textContent = `🎙 Đang ghi âm (00:${s})... Nhấn lại để hoàn tất`;

                        // Tự động dừng sau 60 giây nếu người dùng quên nhấn
                        if (elapsedSec >= 60) {
                            toggleRealRecording();
                        }
                    }, 1000);

                } catch (err) {
                    stopAudioAndSpeechMonitors();
                    setTimeout(() => { suppressSpeakingAntiCheat = false; }, 200);
                    alert('Không thể truy cập microphone. Vui lòng cấp quyền micro trên trình duyệt để ghi âm.');
                    console.error('Microphone access error:', err);
                }
            } else {
                // Dừng ghi âm
                clearInterval(recordTimerInterval);
                isRecording = false;
                micBtn.classList.remove('is-recording');
                toast.textContent = '✅ Đang lưu bản ghi âm...';

                if (mediaRecorder && mediaRecorder.state !== 'inactive') {
                    mediaRecorder.stop();
                }

                setTimeout(() => {
                    toast.classList.remove('is-visible');
                }, 600);
            }
        }

        function escapeEvalHtml(str) {
            return String(str == null ? '' : str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        // Thêm bản ghi âm thật vào danh sách "Ghi âm của tôi"
        function addRealRecordingItem(audioUrl, durationSec, recId, meta) {
            document.getElementById('recordingsEmpty').style.display = 'none';
            const list = document.getElementById('recordingsList');
            list.style.display = 'block';

            const item = document.createElement('div');
            item.className = 'sp-recording-item';
            item.id = `item-${recId}`;
            item.style.flexDirection = 'column';
            item.style.alignItems = 'stretch';
            item.style.gap = '12px';

            const timeStr = new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' });
            const hasSpeech = meta ? meta.hasSpeech : true;
            const statusHint = hasSpeech
                ? `Đã thu qua Microphone (tín hiệu nói: ${meta ? meta.speechSeconds : 0}s) • Bấm Chấm điểm AI để đánh giá`
                : '⚠️ Cảnh báo: Không phát hiện âm lượng giọng nói (bản ghi im lặng)';

            item.innerHTML = `
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
                    <div class="sp-recording-info">
                        <button type="button" class="sp-circle-plus-btn" style="width: 32px; height: 32px; border-color: #0076FE; color: #0076FE;" onclick="playRecordedAudio('${audioUrl}', this)">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><polygon points="5 3 19 12 5 21 5 3"></polygon></svg>
                        </button>
                        <div>
                            <div style="font-size: 14.5px; font-weight: 700; color: #1E293B;">Bản ghi âm ${timeStr} (${durationSec}s)</div>
                            <div style="font-size: 12px; color: ${hasSpeech ? '#64748B' : '#DC2626'}; font-weight: ${hasSpeech ? '500' : '700'};">${statusHint}</div>
                        </div>
                    </div>
                    <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                        <audio src="${audioUrl}" controls class="sp-recording-audio" style="height: 32px; max-width: 200px;"></audio>
                        <button type="button" class="sp-ai-eval-btn" id="evalBtn-${recId}" onclick="evaluateWithGemini('${recId}')">
                            <span>✨</span> <span>Chấm điểm AI</span>
                        </button>
                        <button type="button" class="sp-recording-delete-btn" title="Xóa bản ghi âm này" onclick="document.getElementById('item-${recId}').remove(); checkRecordingsEmpty();">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                        </button>
                    </div>
                </div>
                <div id="evalResult-${recId}" style="display: none; width: 100%;"></div>
            `;
            list.prepend(item);

            // Cập nhật số lần luyện tập vào LocalStorage
            incrementPracticeCount(activeDataset[currentIndex].id);
        }

        async function evaluateWithGemini(recId) {
            const btn = document.getElementById(`evalBtn-${recId}`);
            const resultWrap = document.getElementById(`evalResult-${recId}`);
            const blob = recordingBlobs[recId];
            const meta = recordingMeta[recId] || {};

            if (!blob) {
                alert('Không tìm thấy tệp âm thanh của bản ghi âm để chấm điểm.');
                return;
            }

            const currentItem = activeDataset[currentIndex];
            const questionId = currentItem.db_id || currentItem.id;

            btn.disabled = true;
            btn.innerHTML = `<span style="display:inline-block; animation: spSpin 1s linear infinite;">⏳</span> AI đang chấm điểm...`;

            const formData = new FormData();
            formData.append('audio', blob, 'speaking_record.webm');
            formData.append('question_id', questionId);
            formData.append('part', currentPart);
            formData.append('type', currentPracticeType);
            if (currentItem && currentItem.fullText) {
                formData.append('target_text', currentItem.fullText);
            }
            if (meta.transcription) {
                formData.append('transcription', meta.transcription);
            }
            if (typeof meta.durationSeconds === 'number') {
                formData.append('duration_seconds', String(meta.durationSeconds));
            }
            if (typeof meta.speechSeconds === 'number') {
                formData.append('speech_seconds', String(meta.speechSeconds));
            }
            if (typeof meta.peakVolume === 'number') {
                formData.append('peak_volume', String(meta.peakVolume));
            }
            if (typeof meta.hasSpeech === 'boolean') {
                formData.append('has_speech', meta.hasSpeech ? '1' : '0');
            }
            formData.append('_token', '{{ csrf_token() }}');

            try {
                const response = await fetch('{{ route("luyen-tap.noi.danh-gia") }}', {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'Accept': 'application/json'
                    }
                });

                const data = await response.json();

                if (data.success && data.evaluation) {
                    btn.innerHTML = `✅ Đã chấm điểm`;
                    btn.style.background = '#10B981';
                    btn.style.borderColor = '#10B981';
                    btn.style.color = '#ffffff';

                    renderAiEvaluationCard(resultWrap, data.evaluation);
                } else {
                    alert(data.message || 'Chưa thể chấm điểm bài thi. Vui lòng thử lại.');
                    btn.disabled = false;
                    btn.innerHTML = `<span>✨</span> <span>Thử chấm điểm lại</span>`;
                }
            } catch (err) {
                console.error('AI Evaluation error:', err);
                alert('Có lỗi kết nối khi chấm điểm bằng AI. Vui lòng thử lại.');
                btn.disabled = false;
                btn.innerHTML = `<span>✨</span> <span>Thử chấm điểm lại</span>`;
            }
        }

        function renderAiEvaluationCard(container, ev) {
            container.style.display = 'block';
            const overall = Number(ev.overall_score ?? 0);
            const pron = Number(ev.pronunciation_score ?? 0);
            const flu = Number(ev.fluency_score ?? 0);
            const acc = Number(ev.accuracy_score ?? 0);

            let scoreColor = '#10B981';
            if (overall < 80) scoreColor = '#EF4444';
            else if (overall < 140) scoreColor = '#F59E0B';

            const modeLabel = escapeEvalHtml(ev.grading_mode_label || 'Đánh giá TOEIC Speaking theo chuẩn ETS');
            const criteriaSummary = ev.criteria_summary ? escapeEvalHtml(ev.criteria_summary) : '';
            const transcriptHtml = ev.transcription
                ? `"${escapeEvalHtml(ev.transcription)}"`
                : '<span style="color:#DC2626; font-weight:700;">(Không phát hiện lời nói tiếng Anh rõ ràng trong bản ghi âm)</span>';

            container.innerHTML = `
                <div class="sp-ai-card">
                    <div class="sp-ai-card-header">
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <div class="sp-ai-icon-badge">🤖</div>
                            <div>
                                <h4 class="sp-ai-card-title">Kết quả chấm điểm TOEIC Speaking</h4>
                                <span class="sp-ai-card-subtitle">${modeLabel}</span>
                            </div>
                        </div>
                        <div class="sp-ai-total-score" style="color: ${scoreColor}; border-color: ${scoreColor};">
                            <span class="sp-ai-score-num">${overall}</span>
                            <span class="sp-ai-score-max">/ 200 điểm</span>
                        </div>
                    </div>

                    ${criteriaSummary ? `
                        <div style="font-size: 12px; color: #475569; background: #F1F5F9; border-radius: 8px; padding: 8px 12px; margin-bottom: 14px; font-weight: 600;">
                            📊 ${criteriaSummary}
                        </div>
                    ` : ''}

                    <div class="sp-ai-criteria-grid">
                        <div class="sp-ai-crit-box">
                            <div class="sp-ai-crit-title">
                                <span>Phát âm (Pronunciation - 35%)</span>
                                <strong>${pron}/100</strong>
                            </div>
                            <div class="sp-ai-crit-bar">
                                <div class="sp-ai-crit-fill" style="width: ${pron}%; background: #0076FE;"></div>
                            </div>
                        </div>

                        <div class="sp-ai-crit-box">
                            <div class="sp-ai-crit-title">
                                <span>Độ trôi chảy (Fluency - 30%)</span>
                                <strong>${flu}/100</strong>
                            </div>
                            <div class="sp-ai-crit-bar">
                                <div class="sp-ai-crit-fill" style="width: ${flu}%; background: #10B981;"></div>
                            </div>
                        </div>

                        <div class="sp-ai-crit-box">
                            <div class="sp-ai-crit-title">
                                <span>Độ chính xác (Accuracy - 35%)</span>
                                <strong>${acc}/100</strong>
                            </div>
                            <div class="sp-ai-crit-bar">
                                <div class="sp-ai-crit-fill" style="width: ${acc}%; background: #F59E0B;"></div>
                            </div>
                        </div>
                    </div>

                    <div class="sp-ai-section">
                        <strong class="sp-ai-sec-title">🎙 Nội dung nhận dạng được từ bài nói:</strong>
                        <div class="sp-ai-sec-body">${transcriptHtml}</div>
                    </div>

                    <div class="sp-ai-section">
                        <strong class="sp-ai-sec-title">💡 Nhận xét chi tiết:</strong>
                        <div class="sp-ai-sec-body">${escapeEvalHtml(ev.feedback || 'Chưa có nhận xét chi tiết.')}</div>
                    </div>

                    <div class="sp-ai-section sp-ai-section--tip">
                        <strong class="sp-ai-sec-title">🎯 Gợi ý cải thiện band điểm TOEIC:</strong>
                        <div class="sp-ai-sec-body">${escapeEvalHtml(ev.tips || 'Hãy luyện phát âm rõ ràng và ngắt nghỉ tự nhiên theo cụm từ.')}</div>
                    </div>
                </div>
            `;
        }

        function playRecordedAudio(url, btn) {
            const audio = new Audio(url);
            audio.play();
        }

        function checkRecordingsEmpty() {
            const list = document.getElementById('recordingsList');
            if (!list.children.length) {
                list.style.display = 'none';
                document.getElementById('recordingsEmpty').style.display = 'flex';
            }
        }

        function incrementPracticeCount(id) {
            try {
                const counts = JSON.parse(localStorage.getItem(storageCountKey) || '{}');
                counts[id] = (counts[id] || 0) + 1;
                localStorage.setItem(storageCountKey, JSON.stringify(counts));
            } catch (e) {}
        }

        // Báo cáo & Ghi chú Toast
        function openReportModal() {
            suppressSpeakingAntiCheat = true;
            const reason = prompt('Nhập nội dung báo cáo góp ý cho bài học này:', 'Lỗi phát âm / lỗi hiển thị từ vựng');
            setTimeout(() => { suppressSpeakingAntiCheat = false; }, 300);
            if (reason) {
                showToastNotification('Cảm ơn bạn! Báo cáo đã được ghi nhận.');
            }
        }

        function showNoteToast() {
            suppressSpeakingAntiCheat = true;
            prompt('Ghi chú của bạn cho bài học này:', '');
            setTimeout(() => { suppressSpeakingAntiCheat = false; }, 300);
        }

        function showToastNotification(msg) {
            const toast = document.getElementById('recordingToast');
            toast.textContent = msg;
            toast.classList.add('is-visible');
            setTimeout(() => {
                toast.classList.remove('is-visible');
            }, 2500);
        }

        // Khóa thoát màn hình luyện tập Nói & Chống gian lận (Toàn màn hình, chặn di chuột ra ngoài, chuyển tab)
        const speakingBackUrl = @json($backUrl);
        let allowSpeakingExit = false;
        let suppressSpeakingAntiCheat = false;
        let speakingAntiCheatActive = false;
        let speakingViolationCount = 0;
        let lastSpeakingViolationAt = 0;
        let speakingMouseTimer = null;
        let discardCurrentRecording = false;

        function isSpeakingInFullscreen() {
            return Boolean(document.fullscreenElement || document.webkitFullscreenElement || document.msFullscreenElement);
        }

        function enterSpeakingFullscreen() {
            const el = document.documentElement;
            const req = el.requestFullscreen || el.webkitRequestFullscreen || el.msRequestFullscreen;
            const gate = document.getElementById('speakingFullscreenGate');
            const banner = document.getElementById('speakingMouseBanner');
            if (typeof req === 'function') {
                try {
                    const p = req.call(el);
                    if (p && typeof p.then === 'function') {
                        p.then(function () {
                            speakingAntiCheatActive = true;
                            if (gate) gate.hidden = true;
                            if (banner) banner.hidden = true;
                        }).catch(function () {
                            speakingAntiCheatActive = true;
                            if (gate) gate.hidden = true;
                        });
                        return;
                    }
                } catch (e) {}
            }
            speakingAntiCheatActive = true;
            if (gate) gate.hidden = true;
        }

        function showSpeakingMouseWarning(msg) {
            if (!speakingAntiCheatActive || allowSpeakingExit || suppressSpeakingAntiCheat) {
                return;
            }
            const banner = document.getElementById('speakingMouseBanner');
            const textEl = document.getElementById('speakingMouseBannerText');
            if (textEl && msg) textEl.textContent = msg;
            if (banner) banner.hidden = false;
            clearTimeout(speakingMouseTimer);
            speakingMouseTimer = setTimeout(function () {
                if (banner) banner.hidden = true;
            }, 4000);
        }

        function abortRecordingOnViolation() {
            if (typeof isRecording !== 'undefined' && isRecording && mediaRecorder && mediaRecorder.state !== 'inactive') {
                discardCurrentRecording = true;
                isRecording = false;
                clearInterval(recordTimerInterval);
                const micBtn = document.getElementById('mainMicBtn');
                const toast = document.getElementById('recordingToast');
                if (micBtn) micBtn.classList.remove('is-recording');
                if (toast) toast.classList.remove('is-visible');
                try { mediaRecorder.stop(); } catch (e) {}
            }
        }

        function recordSpeakingViolation(reasonText) {
            if (!speakingAntiCheatActive || allowSpeakingExit || suppressSpeakingAntiCheat) {
                return;
            }
            const exitModal = document.getElementById('speakingExitModal');
            if (exitModal && !exitModal.hidden) {
                return;
            }
            const now = Date.now();
            if (now - lastSpeakingViolationAt < 1500) {
                return;
            }
            lastSpeakingViolationAt = now;
            speakingViolationCount += 1;

            abortRecordingOnViolation();

            const gate = document.getElementById('speakingFullscreenGate');
            const titleEl = document.getElementById('speakingGateTitle');
            const descEl = document.getElementById('speakingGateDesc');
            const pillEl = document.getElementById('speakingViolationPill');
            const btnEl = document.getElementById('btnEnterSpeakingFullscreen');

            if (pillEl) {
                pillEl.hidden = false;
                pillEl.textContent = 'Cảnh báo vi phạm: ' + speakingViolationCount + ' lần';
            }
            if (titleEl) titleEl.textContent = 'Phát hiện rời khỏi màn hình luyện Nói!';
            if (descEl) {
                descEl.innerHTML = '<strong>' + reasonText + '</strong><br>Bản ghi âm đang chạy (nếu có) đã bị hủy để chống gian lận. Vui lòng quay lại chế độ toàn màn hình để tiếp tục.';
            }
            if (btnEl) btnEl.textContent = '🔒 Quay lại toàn màn hình & Tiếp tục';
            if (gate) gate.hidden = false;
        }

        function openSpeakingExitModal() {
            const modal = document.getElementById('speakingExitModal');
            if (modal) {
                modal.hidden = false;
            }
        }

        function closeSpeakingExitModal() {
            const modal = document.getElementById('speakingExitModal');
            if (modal) {
                modal.hidden = true;
            }
        }

        function confirmSpeakingExit() {
            allowSpeakingExit = true;
            suppressSpeakingAntiCheat = true;
            try {
                if (typeof isRecording !== 'undefined' && isRecording && mediaRecorder && mediaRecorder.state !== 'inactive') {
                    discardCurrentRecording = true;
                    mediaRecorder.stop();
                }
                if ('speechSynthesis' in window) {
                    window.speechSynthesis.cancel();
                }
                if (document.fullscreenElement && document.exitFullscreen) {
                    document.exitFullscreen().catch(function () {});
                }
            } catch (e) {}
            window.location.href = speakingBackUrl;
        }

        // 1. Phát hiện di chuột ra khỏi khung màn hình (đặc biệt mép trên lên thanh Tab trình duyệt)
        document.documentElement.addEventListener('mouseleave', function (e) {
            if (!speakingAntiCheatActive || allowSpeakingExit || suppressSpeakingAntiCheat) {
                return;
            }
            if (e.clientY <= 4) {
                showSpeakingMouseWarning('⚠️ CẢNH BÁO: Không được đưa chuột lên thanh Tab / thanh địa chỉ trình duyệt!');
                if (!isSpeakingInFullscreen()) {
                    recordSpeakingViolation('Bạn đã đưa chuột ra mép trên màn hình để truy cập thanh Tab trình duyệt.');
                }
            } else {
                showSpeakingMouseWarning('⚠️ Cảnh báo: Vui lòng giữ con trỏ chuột bên trong màn hình luyện tập Nói!');
            }
        });

        document.documentElement.addEventListener('mouseenter', function () {
            const banner = document.getElementById('speakingMouseBanner');
            if (banner) banner.hidden = true;
        });

        // 2. Phát hiện chuyển Tab trình duyệt
        document.addEventListener('visibilitychange', function () {
            if (document.hidden) {
                recordSpeakingViolation('Hệ thống phát hiện bạn vừa chuyển sang Tab khác hoặc thu nhỏ cửa sổ trình duyệt.');
            }
        });

        // 3. Phát hiện rời cửa sổ trình duyệt (Alt+Tab / click sang cửa sổ khác)
        window.addEventListener('blur', function () {
            setTimeout(function () {
                if (!document.hasFocus()) {
                    recordSpeakingViolation('Hệ thống phát hiện bạn đã rời khỏi cửa sổ luyện tập Nói.');
                }
            }, 120);
        });

        // 4. Phát hiện thoát chế độ Toàn màn hình
        function handleSpeakingFullscreenChange() {
            if (speakingAntiCheatActive && !isSpeakingInFullscreen() && !allowSpeakingExit && !suppressSpeakingAntiCheat) {
                recordSpeakingViolation('Bạn vừa thoát khỏi chế độ Toàn màn hình khi đang luyện tập Nói.');
            }
        }
        document.addEventListener('fullscreenchange', handleSpeakingFullscreenChange);
        document.addEventListener('webkitfullscreenchange', handleSpeakingFullscreenChange);

        // 5. Chặn chuột phải & phím tắt gian lận
        document.addEventListener('contextmenu', function (e) {
            e.preventDefault();
            showSpeakingMouseWarning('⚠️ Chuột phải đã bị vô hiệu hóa trong phòng luyện tập Nói.');
        });

        window.addEventListener('beforeunload', function (e) {
            if (allowSpeakingExit) {
                return;
            }
            e.preventDefault();
            e.returnValue = '';
        });

        try {
            window.history.pushState({ speakingLocked: true }, '', window.location.href);
            window.addEventListener('popstate', function () {
                if (allowSpeakingExit) {
                    return;
                }
                window.history.pushState({ speakingLocked: true }, '', window.location.href);
                openSpeakingExitModal();
            });
        } catch (e) {}

        document.addEventListener('keydown', function (e) {
            const key = (e.key || '').toLowerCase();
            if (e.altKey && (e.key === 'ArrowLeft' || e.key === 'ArrowRight')) {
                e.preventDefault();
                openSpeakingExitModal();
                return;
            }
            if (
                e.key === 'F12' ||
                (e.ctrlKey && e.shiftKey && ['i', 'j', 'c'].includes(key)) ||
                (e.ctrlKey && ['u', 't', 'n', 'c', 'v', 'x'].includes(key))
            ) {
                e.preventDefault();
                showSpeakingMouseWarning('⚠️ Phím tắt này đã bị khóa trong chế độ luyện tập chống gian lận.');
            }
        });

        // Khởi tạo
        document.addEventListener('DOMContentLoaded', function() {
            renderItem(currentIndex);
        });
    </script>
</body>
</html>
