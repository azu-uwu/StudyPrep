<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>StudyPrep - Giao diện làm bài thi</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link rel="stylesheet" href="https://fonts.bunny.net/css?family=nunito:400,600,700,800|instrument-sans:400,500,600,700">
    <link rel="stylesheet" href="{{ asset('css/studyprep-core.css') }}">
<style>
    :root {
        --primary: #4f46e5;
        --primary-dark: #4338ca;
        --blue-btn: #0284c7;
        --blue-btn-hover: #0369a1;
        --explain-bg: #0284c7;
        --ink: #0f172a;
        --muted: #64748b;
        --border-color: #e2e8f0;
        --bg-page: #f8fafc;
        --panel-bg: #ffffff;
        --success: #10b981;
        --danger: #ef4444;
        --warning: #f59e0b;
    }

    * { box-sizing: border-box; }
    body {
        margin: 0;
        background: var(--bg-page);
        color: var(--ink);
        font-family: var(--sp-font-family, 'Nunito', 'Instrument Sans', ui-sans-serif, system-ui, 'Segoe UI', sans-serif);
        font-size: 13px;
        line-height: 1.5;
    }
    button, input, textarea, select {
        font-family: inherit;
    }

    /* TOP BAR */
    .exam-topbar {
        height: 52px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 0 18px;
        background: #ffffff;
        border-bottom: 1px solid var(--border-color);
        position: sticky;
        top: 0;
        z-index: 100;
    }
    .topbar-left {
        display: flex;
        align-items: center;
        gap: 14px;
    }
    .topbar-logo {
        font-size: 17px;
        font-weight: 900;
        letter-spacing: -0.5px;
        text-decoration: none;
        white-space: nowrap;
    }
    .topbar-logo .blue-text { color: #2563eb; }
    .topbar-logo .orange-text { color: #f59e0b; }
    .topbar-btn-close {
        border: none;
        background: transparent;
        color: #94a3b8;
        font-size: 20px;
        cursor: pointer;
        padding: 4px;
        display: flex;
        align-items: center;
        transition: color 0.15s;
    }
    .topbar-btn-close:hover { color: #ef4444; }
    .topbar-question-badge {
        font-weight: 800;
        font-size: 12px;
        color: #334155;
        white-space: nowrap;
    }
    .topbar-timer-badge {
        background: #ef4444;
        color: #ffffff;
        font-weight: 800;
        font-size: 11px;
        font-variant-numeric: tabular-nums;
        padding: 4px 9px;
        border-radius: 6px;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        white-space: nowrap;
    }

    .topbar-center {
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .topbar-nav-btn {
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #475569;
        font-size: 11.5px;
        font-weight: 700;
        padding: 6px 12px;
        border-radius: 7px;
        cursor: pointer;
        transition: all 0.15s;
    }
    .topbar-nav-btn:hover {
        background: #f1f5f9;
        color: #1e293b;
    }
    .topbar-nav-btn:disabled {
        opacity: 0.4;
        cursor: not-allowed;
    }
    .topbar-explain-btn {
        border: 1px solid #0284c7;
        background: #0284c7;
        color: #ffffff;
        font-size: 11.5px;
        font-weight: 800;
        padding: 6px 14px;
        border-radius: 20px;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        transition: all 0.15s;
    }
    .topbar-explain-btn.active {
        background: #0369a1;
        box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.25);
    }

    .topbar-right {
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .topbar-action-icon {
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #475569;
        font-size: 14px;
        padding: 7px 10px;
        border-radius: 8px;
        cursor: pointer;
        display: flex;
        align-items: center;
        gap: 6px;
        transition: all 0.15s;
    }
    .topbar-action-icon:hover {
        border-color: #cbd5e1;
        background: #f8fafc;
        color: #1e293b;
    }
    .topbar-action-icon.flagged {
        background: #fef3c7;
        border-color: #f59e0b;
        color: #d97706;
    }

    /* DIRECTIONS SCREEN (Screenshots 3, 5, 7, 9) */
    .directions-container {
        max-width: 680px;
        margin: 40px auto;
        padding: 0 16px;
    }
    .directions-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        box-shadow: 0 8px 30px rgba(0, 0, 0, 0.04);
        padding: 34px 30px;
        display: flex;
        flex-direction: column;
        min-height: 440px;
    }
    .directions-card-title {
        font-size: 18px;
        font-weight: 850;
        color: #0f172a;
        margin: 0 0 18px;
        letter-spacing: -0.2px;
    }
    .directions-card-body {
        flex: 1;
        font-size: 13.5px;
        line-height: 1.85;
        color: #334155;
        white-space: pre-line;
    }
    .directions-btn-start {
        margin-top: 28px;
        width: 100%;
        background: #0284c7;
        color: #ffffff;
        border: none;
        border-radius: 9px;
        padding: 13px 20px;
        font-size: 14px;
        font-weight: 850;
        letter-spacing: 0.5px;
        cursor: pointer;
        transition: background 0.15s;
    }
    .directions-btn-start:hover {
        background: #0369a1;
    }
    .directions-audio-bar {
        margin-top: 20px;
        padding: 12px 14px;
        border: 1px solid #bae6fd;
        border-radius: 10px;
        background: #f0f9ff;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
    }
    .directions-audio-btn {
        border: none;
        border-radius: 8px;
        background: #0284c7;
        color: #ffffff;
        font-size: 12.5px;
        font-weight: 750;
        padding: 8px 14px;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        transition: background 0.15s;
    }
    .directions-audio-btn:hover {
        background: #0369a1;
    }
    .directions-audio-status {
        font-size: 12px;
        font-weight: 650;
        color: #0369a1;
        flex: 1;
        min-width: 160px;
    }
    .network-status-banner {
        position: fixed;
        top: 56px;
        left: 50%;
        transform: translateX(-50%);
        z-index: 12000;
        max-width: min(92vw, 680px);
        padding: 11px 16px;
        border-radius: 10px;
        border: 1px solid #fca5a5;
        background: #fef2f2;
        color: #991b1b;
        box-shadow: 0 10px 28px rgba(15, 23, 42, 0.16);
        font-size: 12.5px;
        font-weight: 700;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }
    .network-status-banner.is-online {
        border-color: #86efac;
        background: #f0fdf4;
        color: #166534;
    }
    .network-status-banner[hidden] {
        display: none !important;
    }
    .network-status-close {
        border: none;
        background: transparent;
        color: inherit;
        font-size: 16px;
        font-weight: 800;
        cursor: pointer;
        padding: 2px 6px;
        line-height: 1;
    }

    /* MAIN EXAM WORKSPACE */
    .exam-workspace {
        display: grid;
        grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr);
        gap: 14px;
        padding: 14px 18px 24px;
        min-height: calc(100vh - 52px);
    }
    .exam-workspace.with-explanation {
        grid-template-columns: minmax(0, 1fr) minmax(0, 0.95fr) minmax(0, 1.05fr);
    }
    @media (max-width: 1024px) {
        .exam-workspace, .exam-workspace.with-explanation {
            grid-template-columns: 1fr;
        }
    }

    .exam-panel {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 18px;
        overflow-y: auto;
        min-height: calc(100vh - 84px);
    }

    /* LEFT PANEL */
    .left-panel-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 14px;
    }
    .left-panel-title {
        font-size: 14px;
        font-weight: 850;
        color: #0f172a;
        margin: 0;
    }
    .left-part-badge {
        font-size: 11px;
        font-weight: 700;
        color: #0284c7;
        background: #f0f9ff;
        border: 1px solid #bae6fd;
        padding: 2px 8px;
        border-radius: 6px;
    }

    /* AUDIO PLAYER (Screenshots 4, 6, 8, 10) */
    .exam-audio-bar {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 10px 14px;
        display: flex;
        align-items: center;
        gap: 10px;
        margin-bottom: 16px;
    }
    .listening-autonext-bar {
        background: #eff6ff;
        border: 1px solid #bfdbfe;
        color: #1e40af;
        border-radius: 10px;
        padding: 8px 12px;
        margin: -8px 0 14px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        flex-wrap: wrap;
        font-size: 12px;
        font-weight: 700;
    }
    .listening-autonext-actions {
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }
    .listening-autonext-btn {
        border: 1px solid #93c5fd;
        background: #ffffff;
        color: #1d4ed8;
        font-size: 11px;
        font-weight: 700;
        padding: 4px 9px;
        border-radius: 6px;
        cursor: pointer;
    }
    .listening-autonext-btn.primary {
        background: #0284c7;
        border-color: #0284c7;
        color: #ffffff;
    }
    .palette-popover-summary {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        padding: 8px 10px;
        margin-bottom: 10px;
        border-radius: 8px;
        background: #f0f9ff;
        border: 1px solid #bae6fd;
        font-size: 11.5px;
        font-weight: 800;
        color: #0369a1;
    }
    .audio-btn-circle {
        width: 32px;
        height: 32px;
        border-radius: 50%;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #334155;
        font-size: 13px;
        display: grid;
        place-items: center;
        cursor: pointer;
        flex: 0 0 32px;
        transition: all 0.15s;
    }
    .audio-btn-circle:hover {
        background: #f1f5f9;
        border-color: #94a3b8;
    }
    .audio-btn-circle.play-btn {
        background: #0284c7;
        border-color: #0284c7;
        color: #ffffff;
    }
    .audio-btn-circle.play-btn:hover {
        background: #0369a1;
    }
    .audio-time-label {
        font-size: 11px;
        font-variant-numeric: tabular-nums;
        color: #475569;
        font-weight: 600;
        white-space: nowrap;
    }
    .audio-slider {
        flex: 1;
        accent-color: #0284c7;
        cursor: pointer;
    }

    /* LEFT CONTENT BOXES */
    .image-preview-container {
        text-align: center;
        margin-bottom: 16px;
    }
    .image-preview-container img {
        max-width: 100%;
        max-height: 380px;
        border-radius: 8px;
        border: 1px solid #e2e8f0;
        object-fit: contain;
    }
    .prompt-text-box {
        font-size: 13px;
        color: #334155;
        line-height: 1.7;
        padding: 14px;
        border: 1px solid #e2e8f0;
        border-radius: 9px;
        background: #ffffff;
        margin-bottom: 14px;
    }
    .stimulus-reading-box {
        background: #fdfefe;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 16px;
        max-height: 520px;
        overflow-y: auto;
        font-size: 13px;
        line-height: 1.8;
        color: #1e293b;
        white-space: pre-wrap;
    }
    .stimulus-reading-title {
        font-weight: 800;
        font-size: 13px;
        color: #0f172a;
        margin-bottom: 10px;
        display: block;
    }

    /* MIDDLE PANEL (GIẢI THÍCH - Screenshots 4, 6, 8, 10) */
    .explain-panel {
        background: var(--explain-bg);
        color: #ffffff;
        border-radius: 12px;
        padding: 16px;
        display: flex;
        flex-direction: column;
        overflow-y: auto;
        min-height: calc(100vh - 84px);
    }
    .explain-header-tabs {
        display: flex;
        align-items: center;
        gap: 6px;
        border-bottom: 1px solid rgba(255, 255, 255, 0.2);
        padding-bottom: 10px;
        margin-bottom: 14px;
    }
    .explain-tab-btn {
        background: transparent;
        color: #ffffff;
        border: 1px solid rgba(255, 255, 255, 0.4);
        padding: 4px 10px;
        border-radius: 6px;
        font-size: 11px;
        font-weight: 700;
        cursor: pointer;
    }
    .explain-tab-btn.active {
        background: #ffffff;
        color: #0284c7;
        border-color: #ffffff;
    }
    .explain-tab-close {
        margin-left: auto;
        background: transparent;
        border: none;
        color: #ffffff;
        font-size: 16px;
        cursor: pointer;
        padding: 2px 6px;
    }
    .explain-content-box {
        flex: 1;
        font-size: 12px;
        line-height: 1.7;
    }
    .explain-badge-correct {
        background: rgba(255, 255, 255, 0.2);
        border: 1px solid rgba(255, 255, 255, 0.4);
        padding: 4px 8px;
        border-radius: 6px;
        display: inline-block;
        font-weight: 800;
        margin-bottom: 12px;
    }
    .explain-section-title {
        font-weight: 800;
        margin-top: 10px;
        margin-bottom: 4px;
        color: #e0f2fe;
    }
    .explain-bottom-pill {
        margin-top: 14px;
        background: rgba(0, 0, 0, 0.2);
        padding: 8px 12px;
        border-radius: 20px;
        font-size: 10.5px;
        text-align: center;
        display: flex;
        align-items: center;
        justify-content: space-between;
    }

    /* RIGHT PANEL ("CHỌN ĐÁP ÁN") */
    .right-panel-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 10px;
    }
    .right-panel-title {
        font-size: 14px;
        font-weight: 850;
        color: #0f172a;
        margin: 0;
    }
    .helper-tooltip-banner {
        background: #fffbeb;
        border: 1px solid #fef3c7;
        color: #b45309;
        font-size: 11px;
        padding: 7px 10px;
        border-radius: 8px;
        margin-bottom: 14px;
        display: flex;
        align-items: center;
        gap: 6px;
    }

    /* QUESTIONS IN CLUSTER */
    .sub-question-card {
        padding: 12px 0 16px;
        border-bottom: 1px solid #edf2f7;
    }
    .sub-question-card:last-child {
        border-bottom: none;
    }
    .sub-question-prompt {
        font-size: 13px;
        font-weight: 750;
        color: #1e293b;
        margin: 0 0 10px;
    }
    .choice-list {
        display: grid;
        gap: 8px;
    }
    .choice-row {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 8px 12px;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        background: #ffffff;
        cursor: pointer;
        transition: all 0.15s ease;
        text-align: left;
    }
    .choice-row:hover {
        border-color: #94a3b8;
        background: #f8fafc;
    }
    .choice-row.selected {
        border-color: var(--primary);
        background: #eef2ff;
        color: var(--primary);
        font-weight: 700;
        box-shadow: 0 0 0 1px var(--primary);
    }
    .choice-circle-badge {
        width: 24px;
        height: 24px;
        border-radius: 50%;
        border: 1px solid currentColor;
        display: grid;
        place-items: center;
        font-size: 11px;
        font-weight: 850;
        flex: 0 0 24px;
    }
    .choice-row.selected .choice-circle-badge {
        background: var(--primary);
        color: #ffffff;
        border-color: var(--primary);
    }
    .choice-text {
        font-size: 12.5px;
        line-height: 1.45;
    }

    /* PART 1 CIRCLE-ONLY OPTIONS (Screenshot 9) */
    .choice-list.circle-only-mode {
        display: flex;
        flex-direction: column;
        gap: 16px;
        align-items: flex-start;
        padding-top: 8px;
    }
    .choice-list.circle-only-mode .choice-row {
        width: 38px;
        height: 38px;
        border-radius: 50%;
        padding: 0;
        margin: 0;
        display: grid;
        place-items: center;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #475569;
        font-size: 13.5px;
        font-weight: 700;
        cursor: pointer;
        box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
        transition: all 0.15s ease;
    }
    .choice-list.circle-only-mode .choice-row:hover {
        border-color: #0284c7;
        background: #f0f9ff;
        color: #0284c7;
    }
    .choice-list.circle-only-mode .choice-row.selected {
        background: #0284c7;
        color: #ffffff;
        border-color: #0284c7;
        box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.25);
    }
    .choice-list.circle-only-mode .choice-circle-badge {
        border: none;
        width: auto;
        height: auto;
        font-size: 13.5px;
        font-weight: 700;
        color: inherit;
        background: transparent;
    }
    .choice-list.circle-only-mode .choice-row.is-correct {
        background: #22c55e !important;
        color: #ffffff !important;
        border-color: #22c55e !important;
    }
    .choice-list.circle-only-mode .choice-row.is-wrong {
        background: #ef4444 !important;
        color: #ffffff !important;
        border-color: #ef4444 !important;
    }

    /* PALETTE POPOVER DROPDOWN (Screenshot 9) */
    .palette-popover {
        position: absolute;
        top: calc(100% + 8px);
        right: 0;
        width: 350px;
        max-height: 480px;
        overflow-y: auto;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 14px 16px;
        box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.15), 0 8px 10px -6px rgba(0, 0, 0, 0.08);
        z-index: 1000;
    }
    .palette-popover::-webkit-scrollbar {
        width: 6px;
    }
    .palette-popover::-webkit-scrollbar-track {
        background: #f1f5f9;
        border-radius: 4px;
    }
    .palette-popover::-webkit-scrollbar-thumb {
        background: #cbd5e1;
        border-radius: 4px;
    }
    .palette-popover-section {
        margin-bottom: 14px;
    }
    .palette-popover-section:last-child {
        margin-bottom: 0;
    }
    .palette-popover-section + .palette-popover-section {
        padding-top: 12px;
        border-top: 1px dashed #e2e8f0;
    }
    .palette-popover-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        font-size: 11.5px;
        font-weight: 800;
        color: #1e293b;
        margin-bottom: 8px;
    }
    .palette-popover-part {
        color: #0f172a;
        font-size: 12px;
        font-weight: 800;
        letter-spacing: 0.02em;
    }
    .palette-popover-progress {
        color: #64748b;
        font-size: 11px;
        font-weight: 600;
    }
    .palette-popover-caret {
        color: #94a3b8;
        font-size: 11px;
    }
    .palette-popover-grid {
        display: grid;
        grid-template-columns: repeat(6, 1fr);
        gap: 6px;
    }
    .palette-popover-cell {
        position: relative;
        height: 34px;
        border-radius: 7px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #334155;
        font-size: 11.5px;
        font-weight: 750;
        display: grid;
        place-items: center;
        cursor: pointer;
        transition: all 0.15s ease;
    }
    .palette-popover-cell:hover {
        border-color: #0284c7;
        background: #f0f9ff;
        color: #0284c7;
    }
    .palette-popover-cell.current {
        background: #0284c7 !important;
        color: #ffffff !important;
        border-color: #0284c7 !important;
        box-shadow: 0 0 0 2px rgba(2, 132, 199, 0.25);
    }
    .palette-popover-cell.answered {
        background: #4f46e5;
        color: #ffffff;
        border-color: #4f46e5;
    }
    .palette-popover-cell.flagged::after {
        content: '';
        position: absolute;
        top: 2px;
        right: 2px;
        width: 6px;
        height: 6px;
        border-radius: 50%;
        background: #eab308;
    }

    /* SPEAKING / WRITING */
    .speaking-box, .writing-box {
        padding: 14px;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        background: #f8fafc;
    }
    .writing-textarea {
        width: 100%;
        min-height: 260px;
        padding: 12px;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        font-size: 13px;
        line-height: 1.7;
        outline: none;
    }
    .writing-textarea:focus {
        border-color: var(--primary);
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.15);
    }
    .writing-stats {
        display: flex;
        justify-content: space-between;
        font-size: 11px;
        color: #64748b;
        margin-top: 6px;
    }
    .writing-task-hint {
        font-size: 11.5px;
        color: #4338ca;
        background: #eef2ff;
        border: 1px solid #c7d2fe;
        border-radius: 8px;
        padding: 7px 10px;
        margin-bottom: 10px;
        line-height: 1.5;
        font-weight: 600;
    }
    .writing-keywords-card {
        margin-top: 12px;
        padding: 14px 16px;
        border-radius: 12px;
        border: 1.5px solid #c7d2fe;
        background: linear-gradient(180deg, #f5f7ff 0%, #ffffff 100%);
    }
    .writing-card-eyebrow {
        font-size: 11px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #4338ca;
        margin-bottom: 8px;
        display: flex;
        align-items: center;
        gap: 6px;
    }
    .writing-keyword-pills {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-bottom: 8px;
    }
    .writing-keyword-pill {
        display: inline-flex;
        align-items: center;
        padding: 5px 14px;
        border-radius: 999px;
        background: #4f46e5;
        color: #ffffff;
        font-size: 13.5px;
        font-weight: 800;
        letter-spacing: 0.01em;
        box-shadow: 0 2px 6px rgba(79, 70, 229, 0.22);
    }
    .writing-keyword-note {
        margin: 0;
        font-size: 12px;
        color: #475569;
        line-height: 1.55;
    }
    .writing-email-card {
        border: 1px solid #cbd5e1;
        border-radius: 12px;
        overflow: hidden;
        background: #ffffff;
        box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
        margin-bottom: 12px;
    }
    .writing-email-topbar {
        background: #f1f5f9;
        border-bottom: 1px solid #e2e8f0;
        padding: 9px 14px;
        font-size: 11.5px;
        font-weight: 800;
        color: #334155;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        display: flex;
        align-items: center;
        gap: 6px;
    }
    .writing-email-headers {
        padding: 12px 16px;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        display: grid;
        gap: 6px;
    }
    .writing-email-header-row {
        display: grid;
        grid-template-columns: 74px 1fr;
        gap: 8px;
        font-size: 13px;
        line-height: 1.5;
        align-items: baseline;
    }
    .writing-email-header-label {
        font-weight: 800;
        color: #475569;
    }
    .writing-email-header-value {
        color: #0f172a;
        font-weight: 600;
        word-break: break-word;
    }
    .writing-email-body {
        padding: 14px 16px;
        font-size: 13.5px;
        color: #1e293b;
        line-height: 1.75;
        white-space: pre-line;
    }
    .writing-directions-card {
        padding: 13px 16px;
        border-radius: 12px;
        border: 1px solid #bae6fd;
        border-left: 4px solid #0284c7;
        background: #f0f9ff;
        color: #0c4a6e;
        font-size: 13.5px;
        line-height: 1.65;
    }
    .writing-directions-label {
        font-size: 11px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #0369a1;
        margin-bottom: 5px;
    }
    .writing-essay-card {
        padding: 16px 18px;
        border-radius: 12px;
        border: 1px solid #cbd5e1;
        border-left: 4px solid #4f46e5;
        background: #f8fafc;
        color: #0f172a;
        font-size: 14px;
        line-height: 1.75;
        white-space: pre-line;
    }

    /* MODAL */
    .exam-modal-backdrop {
        position: fixed;
        inset: 0;
        z-index: 10050;
        display: grid;
        place-items: center;
        padding: 18px;
        background: rgba(15, 23, 42, 0.55);
        backdrop-filter: blur(2px);
    }
    .exam-modal-backdrop[hidden] { display: none !important; }
    .exam-modal-dialog {
        width: min(100%, 460px);
        background: #ffffff;
        border-radius: 14px;
        padding: 24px;
        box-shadow: 0 20px 60px rgba(0, 0, 0, 0.2);
    }
    .exam-modal-title {
        margin: 0 0 10px;
        font-size: 16px;
        font-weight: 850;
        color: #0f172a;
    }
    .exam-modal-body {
        margin: 0;
        color: #475569;
        font-size: 12.5px;
        line-height: 1.65;
    }
    .exam-modal-actions {
        display: flex;
        justify-content: flex-end;
        gap: 10px;
        margin-top: 22px;
    }

    /* QUESTION PALETTE MODAL */
    .palette-dialog {
        width: min(100%, 640px);
        max-height: 85vh;
        background: #ffffff;
        border-radius: 16px;
        padding: 22px;
        overflow-y: auto;
    }
    .palette-part-section {
        margin-bottom: 16px;
    }
    .palette-part-title {
        font-size: 12px;
        font-weight: 800;
        color: #334155;
        margin-bottom: 8px;
        display: flex;
        justify-content: space-between;
    }
    .palette-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(38px, 1fr));
        gap: 6px;
    }
    .palette-cell {
        height: 36px;
        border-radius: 7px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #334155;
        font-size: 11px;
        font-weight: 750;
        display: grid;
        place-items: center;
        cursor: pointer;
        position: relative;
        transition: all 0.15s;
    }
    .palette-cell:hover {
        border-color: var(--primary);
        background: #f8fafc;
    }
    .palette-cell.answered {
        background: #4f46e5;
        border-color: #4f46e5;
        color: #ffffff;
    }
    .palette-cell.current {
        box-shadow: 0 0 0 2px #0284c7;
        border-color: #0284c7;
        font-weight: 900;
    }
    .palette-cell.flagged::after {
        content: "⚑";
        position: absolute;
        top: -3px;
        right: 2px;
        font-size: 9px;
        color: #f59e0b;
    }

    .hidden { display: none !important; }

    /* CHỐNG GIAN LẬN: TOÀN MÀN HÌNH & CẢNH BÁO DI CHUỘT / CHUYỂN TAB */
    body.exam-fullscreen-body {
        user-select: none;
        -webkit-user-select: none;
    }
    body.exam-fullscreen-body textarea,
    body.exam-fullscreen-body input {
        user-select: text;
        -webkit-user-select: text;
    }
    .anticheat-mouse-banner {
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
    .anticheat-mouse-banner[hidden] {
        display: none !important;
    }
    .anticheat-gate-overlay {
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
    .anticheat-gate-overlay[hidden] {
        display: none !important;
    }
    .anticheat-gate-card {
        width: min(100%, 480px);
        background: #ffffff;
        border-radius: 16px;
        padding: 28px 26px;
        text-align: center;
        box-shadow: 0 24px 60px rgba(0, 0, 0, 0.35);
    }
    .anticheat-gate-icon {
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
    .anticheat-gate-title {
        margin: 0 0 10px;
        font-size: 18px;
        font-weight: 850;
        color: #0f172a;
    }
    .anticheat-gate-desc {
        margin: 0 0 16px;
        font-size: 13px;
        line-height: 1.65;
        color: #475569;
    }
    .anticheat-violation-pill {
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
    .anticheat-violation-pill[hidden] {
        display: none !important;
    }
    .anticheat-gate-actions {
        display: flex;
        flex-direction: column;
        gap: 10px;
    }
    .anticheat-btn-fullscreen {
        width: 100%;
        border: none;
        background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
        color: #ffffff;
        font-size: 14px;
        font-weight: 800;
        padding: 12px 18px;
        border-radius: 10px;
        cursor: pointer;
        box-shadow: 0 4px 14px rgba(37, 99, 235, 0.35);
    }
    .anticheat-btn-fullscreen:hover {
        opacity: 0.95;
    }
    .anticheat-btn-exit-alt {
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
    .anticheat-btn-exit-alt:hover {
        background: #f1f5f9;
        color: #0f172a;
    }

    /* RESPONSIVE MOBILE 375x812 (US07_68) */
    html, body {
        max-width: 100%;
        overflow-x: hidden;
    }
    @media (max-width: 768px) {
        .exam-topbar {
            height: auto;
            flex-wrap: wrap;
            gap: 8px;
            padding: 8px 10px;
        }
        .topbar-left, .topbar-center, .topbar-right {
            flex-wrap: wrap;
            gap: 6px;
        }
        .topbar-logo {
            font-size: 15px;
        }
        .topbar-nav-btn, .topbar-explain-btn, .topbar-action-icon {
            font-size: 11px;
            padding: 6px 8px;
        }
        .exam-workspace, .exam-workspace.with-explanation {
            grid-template-columns: 1fr;
            padding: 10px;
            gap: 10px;
            min-height: auto;
        }
        .exam-panel, .explain-panel {
            padding: 12px;
            min-width: 0;
            max-width: 100%;
        }
        .palette-popover {
            position: fixed;
            top: 96px;
            left: 10px;
            right: 10px;
            width: auto;
            max-width: calc(100vw - 20px);
        }
        .directions-container {
            margin: 16px auto;
            padding: 0 10px;
        }
        .directions-card {
            padding: 20px 14px;
            min-height: auto;
        }
        .exam-audio-bar {
            flex-wrap: wrap;
            gap: 6px;
            padding: 8px 10px;
        }
        .choice-row {
            width: 100%;
            word-break: break-word;
        }
        .exam-modal-actions {
            flex-direction: column-reverse;
            align-items: stretch;
        }
        .exam-modal-actions button {
            width: 100%;
            justify-content: center;
        }
    }
</style>
</head>
<body class="exam-fullscreen-body">

<!-- CẢNH BÁO TỨC THÌ KHI DI CHUỘT RA KHỎI MÀN HÌNH -->
<div class="anticheat-mouse-banner" id="antiCheatMouseBanner" hidden>
    <span>⚠️</span>
    <span id="antiCheatMouseText">Cảnh báo chống gian lận: Không được di chuột ra khỏi màn hình làm bài hoặc mở tab khác!</span>
</div>

<!-- THÔNG BÁO MẤT MẠNG / LƯU NHÁP AN TOÀN -->
<div class="network-status-banner" id="networkStatusBanner" role="alert" hidden>
    <span id="networkStatusText">Mất kết nối mạng! Đáp án đã được lưu nháp an toàn trên trình duyệt.</span>
    <button type="button" class="network-status-close" id="btnCloseNetworkBanner" aria-label="Đóng thông báo">×</button>
</div>

<!-- MÀN HÌNH KHÓA TOÀN MÀN HÌNH CHỐNG GIAN LẬN -->
<div class="anticheat-gate-overlay" id="antiCheatFullscreenGate">
    <div class="anticheat-gate-card" role="dialog" aria-modal="true" aria-labelledby="antiCheatGateTitle">
        <div class="anticheat-gate-icon">🔒</div>
        <h2 class="anticheat-gate-title" id="antiCheatGateTitle">Chế độ thi toàn màn hình chống gian lận</h2>
        <div class="anticheat-violation-pill" id="antiCheatViolationPill" hidden>Vi phạm: 0/3 lần</div>
        <p class="anticheat-gate-desc" id="antiCheatGateDesc">
            Để đảm bảo công bằng, bài thi yêu cầu bật <strong>Toàn màn hình</strong> (ẩn thanh Tab và thanh địa chỉ trình duyệt). Không di chuột ra ngoài màn hình, không chuyển tab hoặc thoát toàn màn hình. Vi phạm quá <strong>3 lần</strong> hệ thống sẽ tự động nộp bài.
        </p>
        <div class="anticheat-gate-actions">
            <button type="button" class="anticheat-btn-fullscreen" id="btnEnterExamFullscreen">
                Vào toàn màn hình &amp; Làm bài
            </button>
            <button type="button" class="anticheat-btn-exit-alt" id="btnGateExitExam">
                Thoát bài thi
            </button>
        </div>
    </div>
</div>
@if (! empty($examTestForm))
<header class="topbar">
  <button class="close" id="exitBtn" title="Thoát" aria-label="Thoát">×</button>
  <span class="top-sep"></span>
  <strong style="font-size: 11px; color: #171a35;">{{ $examTestForm->title }}</strong>
  <span class="top-sep"></span>
  <span class="question-count" id="questionCount">Q 1/{{ count($examQuestions ?? []) }}</span>
  <span class="timer" id="timer">◷ {{ sprintf('%02d:%02d:%02d', floor($remainingSeconds / 3600), floor(($remainingSeconds % 3600) / 60), $remainingSeconds % 60) }}</span>
</header>
<main class="workspace">
  <section class="panel left-panel">
    @php $prevExamPartCode = null; @endphp
    @forelse ($examQuestions as $qItem)
      @if ($qItem['part_code'] !== $prevExamPartCode && ! empty($qItem['part_directions_text']))
        <div class="prompt-box" style="margin-bottom: 12px; background: #f0f9ff; border: 1px solid #bae6fd;">
          <strong style="display: block; margin-bottom: 4px; color: #0369a1;">{{ $qItem['part_code'] }} — Directions</strong>
          <p style="margin: 0 0 8px 0;">{{ $qItem['part_directions_text'] }}</p>
          @if (! empty($qItem['part_directions_audio_url']))
            <audio controls preload="none" src="{{ $qItem['part_directions_audio_url'] }}" style="width: 100%; height: 34px;"></audio>
          @endif
        </div>
      @endif
      @php $prevExamPartCode = $qItem['part_code']; @endphp
      <article class="question-item" style="margin-bottom: 12px;">
        <h2 class="panel-title">Câu {{ $qItem['sequence_no'] }} ({{ $qItem['part_code'] }})</h2>
        @if (! empty($qItem['stimulus_text']))
          @php
            $studentStimulusHtml = strip_tags((string) $qItem['stimulus_text'], '<div><img><table><thead><tbody><tfoot><tr><th><td><p><br><strong><em>');
            $studentStimulusHtml = preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/iu', '', $studentStimulusHtml) ?? $studentStimulusHtml;
            $studentStimulusHtml = preg_replace_callback('/<img\b[^>]*>/iu', static function (array $matches): string {
              if (preg_match('/\bsrc\s*=\s*(?:"([^"]+)"|\'([^\']+)\')/iu', $matches[0], $srcMatch) !== 1) {
                return '';
              }
              $src = trim($srcMatch[1] !== '' ? $srcMatch[1] : ($srcMatch[2] ?? ''));
              $resolvedSrc = preg_match('/^(?:https?:\/\/|data:image\/)/i', $src) === 1
                ? $src
                : asset(ltrim(str_starts_with($src, 'storage/') ? $src : ('storage/'.ltrim($src, '/')), '/'));
              return '<img src="'.e($resolvedSrc).'" alt="Reading passage visual" style="max-width:100%;height:auto;display:block;margin:6px 0;border-radius:8px;border:1px solid #cbd5e1;">';
            }, $studentStimulusHtml) ?? $studentStimulusHtml;
          @endphp
          <div class="prompt-box" style="margin-bottom: 8px; overflow-x: auto;">{!! $studentStimulusHtml !!}</div>
        @endif
        <div class="prompt-box"><p>{{ $qItem['content'] }}</p></div>
        @if (! empty($qItem['options']))
          <div class="left-choices">
            @foreach ($qItem['options'] as $lbl => $optContent)
              <div data-answer="{{ $lbl }}">{{ $lbl }}. {{ $optContent }}</div>
            @endforeach
          </div>
        @endif
      </article>
    @empty
      <div class="prompt-box"><p>Đề thi này hiện chưa có câu hỏi trạng thái ACTIVE.</p></div>
    @endforelse
  </section>
  <section class="panel right-panel">
    <div class="right-content">
      <h2 class="answer-heading">Phiếu trả lời ({{ count($examQuestions) }} câu)</h2>
      <div class="question-list">
        @foreach ($examQuestions as $qItem)
          <div class="question-item">
            <p><strong>Câu {{ $qItem['sequence_no'] }}</strong></p>
            <div class="mini-answers">
              @foreach (array_keys($qItem['options']) as $lbl)
                <button type="button" class="mini-answer" data-q="{{ $qItem['id'] }}" data-answer="{{ $lbl }}">{{ $lbl }}</button>
              @endforeach
            </div>
          </div>
        @endforeach
      </div>
    </div>
  </section>
</main>
@endif

<!-- TOP BAR -->
<header class="exam-topbar">
    <div class="topbar-left">
        <div class="topbar-logo" style="cursor: default; user-select: none;" aria-label="StudyPrep">
            <span class="blue-text">Study</span><span class="orange-text">Prep</span>
        </div>
        <button type="button" class="topbar-btn-close" id="btnExit" title="Thoát bài thi" aria-label="Thoát">×</button>
        @php
            $remainingSecondsInt = max(0, (int) floor((float) $remainingSeconds));
        @endphp
        <span class="topbar-question-badge" id="topbarQuestionBadge">Câu 1/{{ $totalQuestions }}</span>
        <span class="topbar-timer-badge" id="topbarTimer">◷ {{ sprintf('%02d:%02d:%02d', intdiv($remainingSecondsInt, 3600), intdiv($remainingSecondsInt % 3600, 60), $remainingSecondsInt % 60) }}</span>
    </div>

    <div class="topbar-center">
        <button type="button" class="topbar-nav-btn" id="btnPrev">← Câu trước</button>
        <button type="button" class="topbar-explain-btn" id="btnToggleExplain">
            <span>💡</span> <span>Giải thích</span>
        </button>
        <button type="button" class="topbar-nav-btn" id="btnNext">Câu sau →</button>
    </div>

    <div class="topbar-right" style="position: relative;">
        <button type="button" class="topbar-action-icon" id="btnPalette" title="Tổng quan tiến độ & danh sách câu hỏi">
            <span>⊞</span> <span id="paletteCountText">1/{{ $totalQuestions }} · Đã làm 0</span>
        </button>
        <button type="button" class="topbar-action-icon" id="btnBookmark" title="Đánh dấu câu hỏi này">
            <span id="bookmarkIcon">⚐</span>
        </button>
        <button type="button" class="topbar-action-icon" id="btnSubmitExam" style="background:#0284c7; color:#fff; border-color:#0284c7; font-weight:800;" title="Nộp bài">
            <span>✈</span> <span>Nộp bài</span>
        </button>

        <!-- PALETTE POPOVER DROPDOWN (Cả 7 Part) -->
        <div class="palette-popover" id="palettePopover" style="display: none;">
            <div id="popoverPartsContainer"></div>
        </div>
    </div>
</header>

<!-- KHUNG HƯỚNG DẪN PART (DIRECTIONS OVERLAY - Screenshots 3, 5, 7, 9) -->
<div class="directions-container" id="directionsView" style="display: none;">
    <div class="directions-card">
        <h2 class="directions-card-title" id="dirPartTitle">PART 1: PHOTOGRAPHS</h2>
        <div class="directions-card-body" id="dirPartBody">
            Directions: For each question, you will listen to four short statements about a picture in your test book...
        </div>
        <div class="directions-audio-bar" id="dirAudioBar" style="display: none;">
            <button type="button" class="directions-audio-btn" id="btnDirAudioPlay">▶ Nghe hướng dẫn ETS</button>
            <span class="directions-audio-status" id="dirAudioStatus">Nhấn để nghe audio hướng dẫn chuẩn TOEIC ETS</span>
            <audio id="dirAudioElement" preload="none"></audio>
        </div>
        <button type="button" class="directions-btn-start" id="btnStartPart">BẮT ĐẦU</button>
    </div>
</div>

<!-- KHUNG LÀM BÀI CHÍNH (Screenshots 4, 6, 8, 10) -->
<main class="exam-workspace" id="examWorkspace">
    <!-- CỘT 1: NỘI DUNG ĐỀ BÀI (BÊN TRÁI) -->
    <section class="exam-panel left-panel">
        <div class="left-panel-header">
            <h1 class="left-panel-title" id="leftDisplayTitle">Câu 1</h1>
            <span class="left-part-badge" id="leftPartBadge">PART 1</span>
        </div>

        <!-- Audio Player (cho Listening) -->
        <div class="exam-audio-bar" id="audioPlayerBar" style="display: none;">
            <button type="button" class="audio-btn-circle" id="audioRewind10" title="Lùi 10s">↺</button>
            <button type="button" class="audio-btn-circle play-btn" id="audioPlayBtn" title="Phát audio">▶</button>
            <button type="button" class="audio-btn-circle" id="audioForward10" title="Tiến 10s">↻</button>
            <span class="audio-time-label" id="audioCurrentTime">00:00</span>
            <input type="range" class="audio-slider" id="audioProgress" min="0" max="100" value="0" step="0.1">
            <span class="audio-time-label" id="audioDuration">00:00</span>
            <audio id="audioElement" preload="none"></audio>
        </div>
        <div class="listening-autonext-bar" id="listeningAutoNextBar" style="display: none;">
            <span id="listeningAutoNextText">⏳ Đã nghe xong — tự động chuyển câu sau 5s</span>
            <span class="listening-autonext-actions">
                <button type="button" class="listening-autonext-btn primary" id="btnListeningAutoNextNow">Chuyển ngay →</button>
                <button type="button" class="listening-autonext-btn" id="btnListeningAutoNextCancel">Ở lại câu này</button>
            </span>
        </div>

        <!-- Hình ảnh câu hỏi (Part 1, v.v.) -->
        <div class="image-preview-container" id="imageBox" style="display: none;">
            <img id="imageElement" src="" alt="Hình ảnh câu hỏi">
            <div id="imageFallbackNotice" style="display: none; padding: 14px 16px; border-radius: 10px; border: 1px dashed #cbd5e1; background: #f8fafc; color: #475569; font-size: 12px; text-align: center;">
                Không tải được tệp hình ảnh minh họa từ máy chủ. Bạn vẫn có thể nghe audio và chọn đáp án bình thường.
            </div>
        </div>

        <!-- Stimulus Reading Comprehension (Part 6, Part 7) -->
        <div id="stimulusBox" style="display: none; margin-bottom: 14px;">
            <div class="stimulus-reading-box">
                <span class="stimulus-reading-title" id="stimulusTitle"></span>
                <div id="stimulusText"></div>
            </div>
        </div>

        <!-- Prompt box (Part 2, Part 5) -->
        <div class="prompt-text-box" id="promptBox" style="display: none;">
            <p id="promptTextContent" style="margin: 0; font-size: 13.5px;"></p>
        </div>

        <!-- Khung đề bài chuyên biệt cho TOEIC Writing (Part 1: Từ gợi ý, Part 2: Email + Yêu cầu, Part 3: Bài luận) -->
        <div id="writingPromptContainer" style="display: none;"></div>
    </section>

    <!-- CỘT 2: GIẢI THÍCH (Ở GIỮA - TOGGLEABLE) -->
    <section class="explain-panel" id="explainPanel" style="display: none;">
        <div class="explain-header-tabs">
            <button type="button" class="explain-tab-btn active" id="tabTranscript">Transcript</button>
            <button type="button" class="explain-tab-btn" id="tabDich">Dịch</button>
            <div id="clusterQuestionTabs" style="display: flex; gap: 4px; margin-left: 6px;"></div>
            <button type="button" class="explain-tab-close" id="btnCloseExplain">✕</button>
        </div>

        <div class="explain-content-box">
            <div class="explain-badge-correct" id="explainCorrectBadge">✪ Giải thích chi tiết</div>
            <div id="explainDynamicBody" style="margin-top: 10px;">
                <div class="explain-section-title">✪ Mẹo làm bài & căn cứ:</div>
                <p id="explainHintText" style="margin: 0 0 10px;">Chú ý các từ khóa chính và ngữ cảnh câu hỏi.</p>
                <div class="explain-section-title">✪ Dịch nghĩa / Nội dung:</div>
                <div id="explainContentText" style="white-space: pre-wrap;">Đang cập nhật...</div>
            </div>
        </div>
    </section>

    <!-- CỘT 3: CHỌN ĐÁP ÁN (BÊN PHẢI) -->
    <section class="exam-panel right-panel">
        <div class="right-panel-header">
            <h2 class="right-panel-title" id="rightPanelTitle">Chọn đáp án</h2>
            <button type="button" id="btnDirectionsReview" style="border:none; background:transparent; color:#0284c7; font-size:11px; font-weight:700; cursor:pointer;">Hướng dẫn Part</button>
        </div>

        <!-- Danh sách các câu hỏi trong cụm (Multiple Choice) -->
        <div id="clusterQuestionsList"></div>

        <!-- Chế độ Ghi âm Speaking -->
        <div class="speaking-box hidden" id="speakingModeBox">
            <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; margin-bottom: 8px;">
                <h3 style="margin: 0; font-size: 13px;">🎙 Ghi âm câu trả lời Speaking:</h3>
                <span id="speakingPartTimingBadge" style="font-size: 11px; font-weight: 700; color: #0369a1; background: #e0f2fe; border: 1px solid #bae6fd; padding: 2px 8px; border-radius: 6px;">Chuẩn bị: 45s • Trả lời: 45s</span>
            </div>
            <p id="speakingGuideText" style="font-size: 11.5px; color: #475569; margin: 0 0 10px; line-height: 1.55;">Nhấn <strong>"Bắt đầu ghi âm"</strong> và nói rõ ràng bằng tiếng Anh vào micro. Nhấn <strong>"Dừng"</strong> để lưu bản ghi âm cho câu này.</p>
            <div id="speakingPhaseTimerBar" style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 10px; padding: 8px 10px; border-radius: 8px; background: #ffffff; border: 1px solid #e2e8f0; font-size: 12px; font-weight: 700; color: #334155;">
                <span id="speakingPrepCountdown" style="color: #0369a1;">⏳ Chuẩn bị: 45s</span>
                <span style="color: #cbd5e1;">|</span>
                <span id="speakingRespCountdown" style="color: #475569;">🎙 Trả lời: 45s</span>
            </div>
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-top: 10px;">
                <button type="button" class="topbar-nav-btn" id="btnRecordStart" style="background: #dc2626; border-color: #dc2626; color: #ffffff;">● Bắt đầu ghi âm</button>
                <button type="button" class="topbar-nav-btn" id="btnRecordStop" disabled>■ Dừng &amp; Lưu</button>
                <span id="speakingRecordStatus" style="font-size: 11.5px; font-weight: 700; color: #64748b;">Chưa ghi âm</span>
            </div>
            <audio id="audioSpeakingPlayback" controls class="hidden" style="width: 100%; margin-top: 12px;"></audio>
            <div id="speakingVoiceNotice" class="hidden" style="margin-top: 8px; padding: 8px 10px; border-radius: 8px; font-size: 11.5px; line-height: 1.5;"></div>
        </div>

        <!-- Chế độ Viết Writing -->
        <div class="writing-box hidden" id="writingModeBox">
            <h3 style="margin: 0 0 8px; font-size: 13px;" id="writingBoxHeading">Bài viết của bạn:</h3>
            <div class="writing-task-hint" id="writingTaskHint" style="display: none;"></div>
            <textarea class="writing-textarea" id="writingInputArea" placeholder="Nhập bài viết của bạn tại đây..."></textarea>
            <div class="writing-stats">
                <span id="writingWordCount">0 từ</span>
                <span id="writingCharCount">0 ký tự</span>
            </div>
        </div>
    </section>
</main>

<!-- MODAL BẢNG DANH SÁCH CÂU HỎI -->
<div class="exam-modal-backdrop" id="paletteModal" hidden>
    <div class="palette-dialog" role="dialog" aria-modal="true">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <h2 style="margin: 0; font-size: 16px; font-weight: 850; color: #0f172a;">Bảng danh sách câu hỏi</h2>
            <button type="button" class="topbar-btn-close" id="btnClosePalette" style="font-size: 24px;">×</button>
        </div>
        <div style="display: flex; align-items: center; gap: 16px; margin-bottom: 16px; font-size: 11.5px; color: #64748b;">
            <span style="display: inline-flex; align-items: center; gap: 5px;"><span style="width: 12px; height: 12px; border-radius: 3px; background: #4f46e5; display: inline-block;"></span> Đã làm</span>
            <span style="display: inline-flex; align-items: center; gap: 5px;"><span style="width: 12px; height: 12px; border-radius: 3px; background: #fff; border: 1px solid #cbd5e1; display: inline-block;"></span> Chưa làm</span>
            <span style="display: inline-flex; align-items: center; gap: 5px;"><span style="width: 12px; height: 12px; border-radius: 3px; border: 2px solid #0284c7; display: inline-block;"></span> Đang xem</span>
            <span style="display: inline-flex; align-items: center; gap: 5px;"><span style="color: #f59e0b; font-weight: bold;">⚑</span> Đã đánh dấu</span>
        </div>
        <div id="palettePartContainer"></div>
    </div>
</div>

<!-- MODAL XÁC NHẬN NỘP BÀI -->
<div class="exam-modal-backdrop" id="submitConfirmModal" hidden>
    <div class="exam-modal-dialog" role="dialog" aria-modal="true">
        <h2 class="exam-modal-title">Xác nhận nộp bài thi</h2>
        <div class="exam-modal-body" id="submitConfirmBody">
            Bạn có chắc chắn muốn nộp bài thi không?
        </div>
        <div class="exam-modal-actions">
            <button type="button" class="topbar-nav-btn" id="btnCancelSubmit">Tiếp tục làm bài</button>
            <button type="button" class="topbar-explain-btn" id="btnConfirmSubmit" style="background: #10b981; border-color: #10b981;">Nộp bài ngay</button>
        </div>
    </div>
</div>

<!-- MODAL XÁC NHẬN THOÁT -->
<div class="exam-modal-backdrop" id="exitConfirmModal" hidden>
    <div class="exam-modal-dialog" role="dialog" aria-modal="true">
        <h2 class="exam-modal-title">Rời khỏi bài thi?</h2>
        <p class="exam-modal-body">
            Bạn có thể chọn <strong>Lưu & Thoát</strong> để lưu lại các câu đã làm và tiếp tục sau, hoặc <strong>Thoát không lưu</strong> để hủy bài thi này mà không làm rác hệ thống.
        </p>
        <div class="exam-modal-actions" style="display: flex; gap: 8px; flex-wrap: wrap; justify-content: flex-end;">
            <button type="button" class="topbar-nav-btn" id="btnCancelExit">Ở lại làm tiếp</button>
            <button type="button" class="topbar-nav-btn" id="btnDiscardExit" style="background: #fef2f2; color: #dc2626; border-color: #fca5a5;">Thoát không lưu</button>
            <button type="button" class="topbar-explain-btn" id="btnSaveExit" style="background: #0284c7; border-color: #0284c7; color: #ffffff;">Lưu & Thoát</button>
        </div>
    </div>
</div>

<!-- FORM THOÁT KHÔNG LƯU -->
<form id="discardForm" method="POST" action="{{ route('thi-thu.thoat-khong-luu', $attempt->attempt_id) }}" style="display: none;">
    @csrf
</form>

<!-- FORM LƯU VÀ THOÁT -->
<form id="saveAndExitForm" method="POST" action="{{ route('thi-thu.luu-va-thoat', $attempt->attempt_id) }}" style="display: none;">
    @csrf
    <div id="saveExitHiddenInputs"></div>
</form>

<!-- FORM NỘP BÀI GỬI LÊN SERVER -->
<form id="realSubmitForm" method="POST" action="{{ route('thi-thu.nop-bai', $attempt->attempt_id) }}" style="display: none;">
    @csrf
    <div id="formHiddenInputs"></div>
</form>

<script src="{{ asset('js/toeic-audio-player.js') }}"></script>
<script src="{{ asset('js/studyprep-audio.js') }}"></script>
<script>
(function () {
    const clusters = @json($clustersPayload);
    const flatQuestions = @json($flatQuestions);
    const partDirections = @json($partDirections);
    const totalQuestions = {{ (int) $totalQuestions }};
    const examListUrl = @json(route('thi-thu'));
    const currentAttemptId = {{ (int) ($attempt->attempt_id ?? 0) }};
    const draftStorageKey = currentAttemptId > 0 ? ('studyprep_exam_draft_' + currentAttemptId) : null;
    let remainingSeconds = Math.max(0, Math.floor(Number({{ max(0, (int) floor((float) $remainingSeconds)) }}) || 0));

    let currentClusterIdx = 0;
    let showExplanation = false;
    const userAnswers = {};
    const speakingMetaByQuestion = {};
    const speakingLocalUrlByQuestion = {};
    const bookmarkedQuestions = {};
    const seenDirections = {};

    // Khởi tạo câu trả lời đã lưu từ server
    flatQuestions.forEach(function (fq) {
        if (fq.saved_answer) {
            userAnswers[fq.question_id] = fq.saved_answer;
        } else if (fq.saved_media_url) {
            userAnswers[fq.question_id] = fq.saved_media_url;
        }
        if (fq.saved_speaking_meta) {
            speakingMetaByQuestion[fq.question_id] = fq.saved_speaking_meta;
        }
    });

    function saveDraftToLocalStorage() {
        if (!draftStorageKey) return;
        try {
            window.localStorage.setItem(draftStorageKey, JSON.stringify({
                answers: userAnswers,
                speakingMeta: speakingMetaByQuestion,
                updatedAt: Date.now()
            }));
        } catch (e) {}
    }

    function clearDraftFromLocalStorage() {
        if (!draftStorageKey) return;
        try {
            window.localStorage.removeItem(draftStorageKey);
            if (currentAttemptId > 0) {
                window.localStorage.removeItem('studyprep_exam_violations_' + currentAttemptId);
            }
        } catch (e) {}
    }

    function restoreDraftFromLocalStorage() {
        if (!draftStorageKey) return false;
        try {
            const raw = window.localStorage.getItem(draftStorageKey);
            if (!raw) return false;
            const parsed = JSON.parse(raw);
            let restored = false;
            if (parsed && parsed.answers && typeof parsed.answers === 'object') {
                Object.keys(parsed.answers).forEach(function (qId) {
                    const val = parsed.answers[qId];
                    if (val !== null && val !== undefined && String(val).trim() !== '' && !userAnswers[qId]) {
                        userAnswers[qId] = val;
                        restored = true;
                    }
                });
            }
            if (parsed && parsed.speakingMeta && typeof parsed.speakingMeta === 'object') {
                Object.keys(parsed.speakingMeta).forEach(function (qId) {
                    if (!speakingMetaByQuestion[qId]) {
                        speakingMetaByQuestion[qId] = parsed.speakingMeta[qId];
                    }
                });
            }
            return restored;
        } catch (e) {
            return false;
        }
    }

    const restoredLocalDraft = restoreDraftFromLocalStorage();

    // Các phần tử DOM
    const topbarQuestionBadge = document.getElementById('topbarQuestionBadge');
    const topbarTimer = document.getElementById('topbarTimer');
    const btnPrev = document.getElementById('btnPrev');
    const btnNext = document.getElementById('btnNext');
    const btnToggleExplain = document.getElementById('btnToggleExplain');
    const btnCloseExplain = document.getElementById('btnCloseExplain');
    const btnPalette = document.getElementById('btnPalette');
    const btnBookmark = document.getElementById('btnBookmark');
    const bookmarkIcon = document.getElementById('bookmarkIcon');
    const btnSubmitExam = document.getElementById('btnSubmitExam');
    const btnExit = document.getElementById('btnExit');

    const directionsView = document.getElementById('directionsView');
    const dirPartTitle = document.getElementById('dirPartTitle');
    const dirPartBody = document.getElementById('dirPartBody');
    const dirAudioBar = document.getElementById('dirAudioBar');
    const btnDirAudioPlay = document.getElementById('btnDirAudioPlay');
    const dirAudioStatus = document.getElementById('dirAudioStatus');
    const dirAudioElement = document.getElementById('dirAudioElement');
    const btnStartPart = document.getElementById('btnStartPart');
    const btnDirectionsReview = document.getElementById('btnDirectionsReview');
    const networkStatusBanner = document.getElementById('networkStatusBanner');
    const networkStatusText = document.getElementById('networkStatusText');
    const btnCloseNetworkBanner = document.getElementById('btnCloseNetworkBanner');

    function showNetworkBanner(message, isOnlineStyle) {
        if (!networkStatusBanner || !networkStatusText) return;
        networkStatusText.textContent = message;
        networkStatusBanner.classList.toggle('is-online', Boolean(isOnlineStyle));
        networkStatusBanner.hidden = false;
    }

    function hideNetworkBanner() {
        if (networkStatusBanner) {
            networkStatusBanner.hidden = true;
        }
    }

    if (btnCloseNetworkBanner) {
        btnCloseNetworkBanner.addEventListener('click', hideNetworkBanner);
    }

    window.addEventListener('offline', function () {
        saveDraftToLocalStorage();
        showNetworkBanner('Mất kết nối Internet! Đáp án của bạn đang được tự động lưu nháp trên máy. Giữ nguyên trang và bấm Nộp bài / Lưu & Thoát lại khi có mạng.', false);
    });

    window.addEventListener('online', function () {
        showNetworkBanner('Đã khôi phục kết nối Internet! Bạn có thể tiếp tục làm bài hoặc bấm Nộp bài / Lưu & Thoát ngay bây giờ.', true);
        setTimeout(hideNetworkBanner, 5000);
    });

    if (restoredLocalDraft) {
        showNetworkBanner('Đã khôi phục các đáp án lưu nháp gần nhất từ trình duyệt của bạn.', true);
        setTimeout(hideNetworkBanner, 5000);
    }

    const examWorkspace = document.getElementById('examWorkspace');
    const explainPanel = document.getElementById('explainPanel');
    const leftDisplayTitle = document.getElementById('leftDisplayTitle');
    const leftPartBadge = document.getElementById('leftPartBadge');

    const audioPlayerBar = document.getElementById('audioPlayerBar');
    const audioElement = document.getElementById('audioElement');
    const audioPlayBtn = document.getElementById('audioPlayBtn');
    const audioRewind10 = document.getElementById('audioRewind10');
    const audioForward10 = document.getElementById('audioForward10');
    const audioProgress = document.getElementById('audioProgress');
    const audioCurrentTime = document.getElementById('audioCurrentTime');
    const audioDuration = document.getElementById('audioDuration');
    const listeningAutoNextBar = document.getElementById('listeningAutoNextBar');
    const listeningAutoNextText = document.getElementById('listeningAutoNextText');
    const btnListeningAutoNextNow = document.getElementById('btnListeningAutoNextNow');
    const btnListeningAutoNextCancel = document.getElementById('btnListeningAutoNextCancel');

    const imageBox = document.getElementById('imageBox');
    const imageElement = document.getElementById('imageElement');
    const imageFallbackNotice = document.getElementById('imageFallbackNotice');
    const stimulusBox = document.getElementById('stimulusBox');
    const stimulusTitle = document.getElementById('stimulusTitle');
    const stimulusText = document.getElementById('stimulusText');
    const promptBox = document.getElementById('promptBox');
    const promptTextContent = document.getElementById('promptTextContent');
    const writingPromptContainer = document.getElementById('writingPromptContainer');
    const rightPanelTitle = document.getElementById('rightPanelTitle');

    const clusterQuestionsList = document.getElementById('clusterQuestionsList');
    const speakingModeBox = document.getElementById('speakingModeBox');
    const writingModeBox = document.getElementById('writingModeBox');
    const writingBoxHeading = document.getElementById('writingBoxHeading');
    const writingTaskHint = document.getElementById('writingTaskHint');
    const writingInputArea = document.getElementById('writingInputArea');
    const writingWordCount = document.getElementById('writingWordCount');
    const writingCharCount = document.getElementById('writingCharCount');

    const paletteModal = document.getElementById('paletteModal');
    const btnClosePalette = document.getElementById('btnClosePalette');
    const palettePartContainer = document.getElementById('palettePartContainer');
    const paletteCountText = document.getElementById('paletteCountText');

    const submitConfirmModal = document.getElementById('submitConfirmModal');
    const submitConfirmBody = document.getElementById('submitConfirmBody');
    const btnCancelSubmit = document.getElementById('btnCancelSubmit');
    const btnConfirmSubmit = document.getElementById('btnConfirmSubmit');

    const exitConfirmModal = document.getElementById('exitConfirmModal');
    const btnCancelExit = document.getElementById('btnCancelExit');

    // 1. Đồng hồ đếm ngược (định dạng nguyên HH:mm:ss cập nhật từng giây)
    function formatTime(sec) {
        const total = Math.max(0, Math.floor(Number(sec) || 0));
        const h = Math.floor(total / 3600);
        const m = Math.floor((total % 3600) / 60);
        const s = total % 60;
        return [
            String(h).padStart(2, '0'),
            String(m).padStart(2, '0'),
            String(s).padStart(2, '0')
        ].join(':');
    }

    const timerInterval = setInterval(function () {
        if (remainingSeconds <= 0) {
            clearInterval(timerInterval);
            alert('Đã hết thời gian làm bài! Hệ thống sẽ tự động nộp bài.');
            submitForm();
            return;
        }
        remainingSeconds--;
        if (topbarTimer) topbarTimer.textContent = '◷ ' + formatTime(remainingSeconds);
        const legacyTimer = document.getElementById('timer');
        if (legacyTimer) legacyTimer.textContent = '◷ ' + formatTime(remainingSeconds);
    }, 1000);
    if (topbarTimer) topbarTimer.textContent = '◷ ' + formatTime(remainingSeconds);

    // 2. Audio Player
    function formatAudioTime(seconds) {
        if (isNaN(seconds)) return '00:00';
        const m = Math.floor(seconds / 60);
        const s = Math.floor(seconds % 60);
        return String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
    }

    let isAudioPlaying = false;
    let isAudioPaused = false;
    let currentAudioDuration = 30;
    let currentExplainTab = 'transcript';
    let currentExplainQuestion = null;
    let listeningAutoNextTimer = null;
    let listeningAutoNextRemaining = 0;
    let listeningAutoPlayTimeout = null;

    function hasValidMp3Url(url) {
        const cleaned = String(url || '').trim();
        return cleaned !== '' && !cleaned.endsWith('/null') && !cleaned.endsWith('#');
    }

    function isListeningCluster(c) {
        return Boolean(c && (c.is_listening || ['PART1', 'PART2', 'PART3', 'PART4'].includes(String(c.section_code || '').toUpperCase())));
    }

    function cancelListeningAutoNext() {
        if (listeningAutoNextTimer) {
            clearInterval(listeningAutoNextTimer);
            listeningAutoNextTimer = null;
        }
        if (listeningAutoPlayTimeout) {
            clearTimeout(listeningAutoPlayTimeout);
            listeningAutoPlayTimeout = null;
        }
        listeningAutoNextRemaining = 0;
        if (listeningAutoNextBar) {
            listeningAutoNextBar.style.display = 'none';
        }
    }

    function advanceFromListeningAutoNext() {
        cancelListeningAutoNext();
        if (currentClusterIdx >= clusters.length - 1) {
            return;
        }
        currentClusterIdx++;
        const nextC = clusters[currentClusterIdx];
        const nextDirectionsAlreadySeen = Boolean(nextC && seenDirections[nextC.section_code]);
        renderCurrentCluster();
        if (nextC && isListeningCluster(nextC) && nextDirectionsAlreadySeen) {
            listeningAutoPlayTimeout = setTimeout(function () {
                if (clusters[currentClusterIdx] === nextC && !isAudioPlaying) {
                    playClusterAudio(nextC);
                }
            }, 350);
        }
    }

    function startListeningAutoNext(c) {
        cancelListeningAutoNext();
        if (!isListeningCluster(c) || currentClusterIdx >= clusters.length - 1) {
            return;
        }
        const delaySeconds = (c.is_group || (c.questions && c.questions.length > 1)) ? 8 : 5;
        listeningAutoNextRemaining = delaySeconds;
        if (listeningAutoNextBar && listeningAutoNextText) {
            listeningAutoNextText.textContent = `⏳ Đã nghe xong — chọn đáp án, tự động chuyển sang câu sau trong ${listeningAutoNextRemaining}s`;
            listeningAutoNextBar.style.display = 'flex';
        }
        listeningAutoNextTimer = setInterval(function () {
            listeningAutoNextRemaining -= 1;
            if (listeningAutoNextRemaining <= 0) {
                advanceFromListeningAutoNext();
                return;
            }
            if (listeningAutoNextText) {
                listeningAutoNextText.textContent = `⏳ Đã nghe xong — chọn đáp án, tự động chuyển sang câu sau trong ${listeningAutoNextRemaining}s`;
            }
        }, 1000);
    }

    if (btnListeningAutoNextNow) {
        btnListeningAutoNextNow.addEventListener('click', function () {
            advanceFromListeningAutoNext();
        });
    }

    if (btnListeningAutoNextCancel) {
        btnListeningAutoNextCancel.addEventListener('click', function () {
            cancelListeningAutoNext();
        });
    }

    function cleanEnglishOptionForTts(raw) {
        return String(raw || '')
            .replace(/\s*\([^)]*[\u00C0-\u1EF9][^)]*\)\s*/g, ' ')
            .replace(/\s+/g, ' ')
            .trim();
    }

    function buildClusterSpeechText(c) {
        if (!c) return '';
        const secCode = String(c.section_code || '').toUpperCase();
        const firstQ = (c.questions && c.questions[0]) ? c.questions[0] : null;
        const rawDirectTranscript = String(
            c.transcript || (firstQ && firstQ.transcript) || ''
        ).trim();
        const directTranscript = rawDirectTranscript ? extractTranscriptParts(rawDirectTranscript).english : '';

        if (directTranscript !== '') {
            if (secCode === 'PART2' && !/\(A\)/i.test(directTranscript) && firstQ && Array.isArray(firstQ.options) && firstQ.options.length) {
                const optionsSpeech = firstQ.options
                    .map(function (opt) {
                        const cleanOpt = cleanEnglishOptionForTts(opt && opt.content ? opt.content : '');
                        return cleanOpt ? `(${opt.label}) ${cleanOpt}.` : '';
                    })
                    .filter(Boolean)
                    .join(' ');
                return optionsSpeech ? `${directTranscript} ${optionsSpeech}`.trim() : directTranscript;
            }
            return directTranscript;
        }

        if (!firstQ) {
            return String(c.stimulus_text || '').trim();
        }

        const num = firstQ.part_q_num || firstQ.sequence_no || 1;
        if (secCode === 'PART1') {
            let text = `Number ${num}. Look at the picture marked number ${num} in your test book. `;
            if (Array.isArray(firstQ.options) && firstQ.options.length) {
                firstQ.options.forEach(function (opt) {
                    const cleanOpt = cleanEnglishOptionForTts(opt && opt.content ? opt.content : '');
                    if (cleanOpt) {
                        text += `(${opt.label}) ${cleanOpt}. `;
                    }
                });
            }
            return text.trim();
        }

        if (secCode === 'PART2') {
            let text = `Number ${num}. ${firstQ.content || ''} `;
            if (Array.isArray(firstQ.options) && firstQ.options.length) {
                firstQ.options.forEach(function (opt) {
                    const cleanOpt = cleanEnglishOptionForTts(opt && opt.content ? opt.content : '');
                    if (cleanOpt) {
                        text += `(${opt.label}) ${cleanOpt}. `;
                    }
                });
            }
            return text.trim();
        }

        if (c.stimulus_text && String(c.stimulus_text).trim() !== '') {
            return String(c.stimulus_text).trim();
        }

        return (c.questions || []).map(function (q) {
            const qNum = q.part_q_num || q.sequence_no || '';
            return `Question ${qNum}. ${q.content || ''}`;
        }).join(' ').trim();
    }

    function stopSimulatedAudio() {
        cancelListeningAutoNext();
        isAudioPlaying = false;
        isAudioPaused = false;
        if (audioElement) {
            audioElement.onloadedmetadata = null;
            audioElement.ontimeupdate = null;
            audioElement.onended = null;
            audioElement.onerror = null;
        }
        if (window.ToeicAudioPlayer && typeof window.ToeicAudioPlayer.stop === 'function') {
            window.ToeicAudioPlayer.stop();
        } else {
            try { audioElement.pause(); } catch (e) {}
            if ('speechSynthesis' in window) {
                window.speechSynthesis.cancel();
            }
        }
        if (audioPlayBtn) {
            audioPlayBtn.textContent = '▶';
        }
    }

    function buildAudioCallbacks(c) {
        const expectedCluster = c;
        return {
            fallbackText: buildClusterSpeechText(c),
            onMetadata: function (dur) {
                if (clusters[currentClusterIdx] !== expectedCluster) return;
                if (dur > 0) {
                    currentAudioDuration = dur;
                    audioDuration.textContent = formatAudioTime(dur);
                }
            },
            onPlay: function (dur) {
                if (clusters[currentClusterIdx] !== expectedCluster) return;
                cancelListeningAutoNext();
                isAudioPlaying = true;
                isAudioPaused = false;
                audioPlayBtn.textContent = '⏸';
                if (dur > 0) {
                    currentAudioDuration = dur;
                    audioDuration.textContent = formatAudioTime(dur);
                }
            },
            onPause: function () {
                if (clusters[currentClusterIdx] !== expectedCluster) return;
                isAudioPlaying = false;
                isAudioPaused = true;
                audioPlayBtn.textContent = '▶';
            },
            onProgress: function (cur, dur) {
                if (clusters[currentClusterIdx] !== expectedCluster) return;
                const total = dur > 0 ? dur : currentAudioDuration;
                if (total > 0) {
                    currentAudioDuration = total;
                    audioDuration.textContent = formatAudioTime(total);
                    audioProgress.value = Math.min(100, (cur / total) * 100);
                }
                audioCurrentTime.textContent = formatAudioTime(cur);
            },
            onEnded: function () {
                if (clusters[currentClusterIdx] !== expectedCluster) return;
                isAudioPlaying = false;
                isAudioPaused = false;
                audioPlayBtn.textContent = '▶';
                audioProgress.value = 100;
                audioCurrentTime.textContent = formatAudioTime(currentAudioDuration);
                startListeningAutoNext(expectedCluster);
            },
            onError: function () {
                if (clusters[currentClusterIdx] !== expectedCluster) return;
                isAudioPlaying = false;
                isAudioPaused = false;
                audioPlayBtn.textContent = '▶';
            }
        };
    }

    function startSimulatedAudio(c) {
        stopSimulatedAudio();
        const speechText = buildClusterSpeechText(c);
        if (!speechText) {
            return;
        }
        if (window.ToeicAudioPlayer && typeof window.ToeicAudioPlayer.playSpeech === 'function') {
            window.ToeicAudioPlayer.playSpeech(speechText, buildAudioCallbacks(c));
        }
    }

    function playClusterAudio(c) {
        if (!c) return;
        cancelListeningAutoNext();
        if (hasValidMp3Url(c.audio_url) && window.ToeicAudioPlayer && typeof window.ToeicAudioPlayer.playMp3 === 'function') {
            window.ToeicAudioPlayer.playMp3(audioElement, c.audio_url, buildAudioCallbacks(c));
            return;
        }
        startSimulatedAudio(c);
    }

    audioPlayBtn.addEventListener('click', function () {
        const c = clusters[currentClusterIdx];
        if (!c) return;

        if (isAudioPlaying && !isAudioPaused) {
            if (window.ToeicAudioPlayer && typeof window.ToeicAudioPlayer.pause === 'function') {
                window.ToeicAudioPlayer.pause();
            } else {
                stopSimulatedAudio();
            }
            return;
        }

        if (isAudioPaused && window.ToeicAudioPlayer && typeof window.ToeicAudioPlayer.resume === 'function') {
            window.ToeicAudioPlayer.resume();
            return;
        }

        playClusterAudio(c);
    });

    audioRewind10.addEventListener('click', function () {
        if (window.ToeicAudioPlayer && typeof window.ToeicAudioPlayer.seekBy === 'function') {
            const nextSec = window.ToeicAudioPlayer.seekBy(-10);
            if (nextSec !== null && currentAudioDuration > 0) {
                audioCurrentTime.textContent = formatAudioTime(nextSec);
                audioProgress.value = Math.min(100, (nextSec / currentAudioDuration) * 100);
            }
        }
    });

    audioForward10.addEventListener('click', function () {
        if (window.ToeicAudioPlayer && typeof window.ToeicAudioPlayer.seekBy === 'function') {
            const nextSec = window.ToeicAudioPlayer.seekBy(10);
            if (nextSec !== null && currentAudioDuration > 0) {
                audioCurrentTime.textContent = formatAudioTime(nextSec);
                audioProgress.value = Math.min(100, (nextSec / currentAudioDuration) * 100);
            }
        }
    });

    audioProgress.addEventListener('input', function () {
        if (window.ToeicAudioPlayer && typeof window.ToeicAudioPlayer.seekTo === 'function' && currentAudioDuration > 0) {
            const targetSec = Math.round((audioProgress.value / 100) * currentAudioDuration);
            window.ToeicAudioPlayer.seekTo(targetSec);
            audioCurrentTime.textContent = formatAudioTime(targetSec);
        }
    });

    function setupAudio(url, c) {
        stopSimulatedAudio();
        const isListening = isListeningCluster(c);

        if (hasValidMp3Url(url) || isListening) {
            audioPlayerBar.style.display = 'flex';
            audioPlayBtn.textContent = '▶';
            audioProgress.value = 0;
            audioCurrentTime.textContent = '00:00';

            const speechText = buildClusterSpeechText(c);
            const wordCount = speechText ? speechText.split(/\s+/).filter(Boolean).length : 0;
            currentAudioDuration = wordCount > 0 ? Math.max(4, Math.round((wordCount / 130) * 60)) : 30;
            audioDuration.textContent = formatAudioTime(currentAudioDuration);

            // Không load trước MP3 khi mới chuyển câu để tránh kích hoạt lỗi 404 ngoài ý muốn;
            // MP3 hoặc TTS chỉ được nạp khi thí sinh bấm phát hoặc tự động phát theo luồng Listening.
            audioElement.pause();
            audioElement.removeAttribute('src');
        } else {
            audioPlayerBar.style.display = 'none';
            audioElement.pause();
            audioElement.removeAttribute('src');
        }
    }

    // 3. Hiển thị cụm câu hỏi (Render Cluster)
    function renderCurrentCluster() {
        if (!clusters.length) return;
        const c = clusters[currentClusterIdx];

        // Kiểm tra xem đã xem hướng dẫn của Part này chưa
        if (!seenDirections[c.section_code]) {
            stopSimulatedAudio();
            showPartDirections(c.section_code);
            return;
        }

        directionsView.style.display = 'none';
        examWorkspace.style.display = 'grid';

        // Cập nhật Top bar (hiển thị rõ tiến độ trên tổng số câu của đề)
        const seqRangeText = (c.start_seq === c.end_seq)
            ? `Câu ${c.start_seq}/${totalQuestions}`
            : `Câu ${c.start_seq}–${c.end_seq}/${totalQuestions}`;
        topbarQuestionBadge.textContent = `${seqRangeText} · ${c.badge_label}`;
        btnPrev.disabled = (currentClusterIdx === 0);
        btnNext.disabled = (currentClusterIdx === clusters.length - 1);

        // Đánh dấu bookmark
        const isCurrentClusterFlagged = c.questions.some(q => bookmarkedQuestions[q.question_id]);
        if (isCurrentClusterFlagged) {
            btnBookmark.classList.add('flagged');
            bookmarkIcon.textContent = '⚑';
        } else {
            btnBookmark.classList.remove('flagged');
            bookmarkIcon.textContent = '⚐';
        }

        // Cập nhật Cột Trái
        leftDisplayTitle.textContent = c.display_label;
        leftPartBadge.textContent = c.section_code;
        if (c.section_code === 'PART1') {
            leftPartBadge.style.display = 'none';
        } else {
            leftPartBadge.style.display = 'inline-block';
        }

        // Audio
        setupAudio(c.audio_url, c);

        // Hình ảnh (Part 1, v.v.) — fallback thân thiện nếu tệp ảnh bị thiếu trên ổ đĩa (US07_64)
        if (c.media_url) {
            imageBox.style.display = 'block';
            imageElement.style.display = 'block';
            if (imageFallbackNotice) {
                imageFallbackNotice.style.display = 'none';
            }
            imageElement.onload = function () {
                imageElement.style.display = 'block';
                if (imageFallbackNotice) imageFallbackNotice.style.display = 'none';
            };
            imageElement.onerror = function () {
                imageElement.style.display = 'none';
                if (imageFallbackNotice) imageFallbackNotice.style.display = 'block';
            };
            imageElement.src = c.media_url;
        } else {
            imageElement.onload = null;
            imageElement.onerror = null;
            imageBox.style.display = 'none';
        }

        // Ẩn tiêu đề kỹ thuật nội bộ của Admin (VD: "Cụm WRITING_T1 #30", "Cụm SPK_T2 #5")
        function isInternalClusterTitle(titleStr) {
            const t = String(titleStr || '').trim();
            if (!t) return true;
            return /^Cụm\s+(?:PART\d+|WRITING_T\d+|SPK_T\d+)\s*#\d+$/i.test(t);
        }

        // Tách cấu trúc Email TOEIC Writing Part 2 từ stimulus_text (kể cả trường hợp dính 1 dòng hoặc nằm trong content)
        function parseWritingEmailData(rawStimulus, rawContent) {
            const stim = String(rawStimulus || '').trim();
            const cont = String(rawContent || '').trim();

            function extractHeadersAndBody(text) {
                if (!text) return { headers: [], body: '', prefix: '' };
                // Chuẩn hóa trường hợp From:/To:/Subject:/Sent:/Date: bị nối liền không có dấu xuống dòng
                const normalized = text
                    .replace(/\r\n/g, '\n')
                    .replace(/([^\n])((?:From|To|Subject|Sent|Date)\s*:)/gi, '$1\n$2');
                const lines = normalized.split('\n');
                const headers = [];
                const bodyLines = [];
                const prefixLines = [];
                let seenHeader = false;
                let endedHeaders = false;

                for (let i = 0; i < lines.length; i++) {
                    const line = lines[i].trim();
                    const m = !endedHeaders ? line.match(/^(From|To|Subject|Sent|Date)\s*:\s*(.*)$/i) : null;
                    if (m) {
                        seenHeader = true;
                        const label = m[1].charAt(0).toUpperCase() + m[1].slice(1).toLowerCase();
                        headers.push({ label, value: (m[2] || '').trim() });
                    } else if (!seenHeader) {
                        if (line !== '') prefixLines.push(line);
                    } else {
                        endedHeaders = true;
                        bodyLines.push(lines[i]);
                    }
                }
                return {
                    headers,
                    body: bodyLines.join('\n').trim(),
                    prefix: prefixLines.join('\n').trim(),
                };
            }

            if (stim) {
                const parsed = extractHeadersAndBody(stim);
                return {
                    headers: parsed.headers,
                    body: parsed.body || (parsed.headers.length === 0 ? stim : ''),
                    directions: cont,
                };
            }

            // Fallback khi Admin lưu cả Directions + From/To/Subject/Sent chung trong questions.content
            const parsedCont = extractHeadersAndBody(cont);
            if (parsedCont.headers.length > 0) {
                return {
                    headers: parsedCont.headers,
                    body: parsedCont.body,
                    directions: parsedCont.prefix,
                };
            }

            return { headers: [], body: '', directions: cont };
        }

        function renderWritingLeftPanel(cluster) {
            if (!writingPromptContainer) return;
            writingPromptContainer.innerHTML = '';
            const q = cluster.questions[0] || {};
            const qContent = String(q.content || '').trim();
            const qStimulus = String(cluster.stimulus_text || '').trim();
            const sec = String(cluster.section_code || '').toUpperCase();

            if (sec === 'WRITING_T1') {
                const card = document.createElement('div');
                card.className = 'writing-keywords-card';

                const eyebrow = document.createElement('div');
                eyebrow.className = 'writing-card-eyebrow';
                eyebrow.textContent = 'TỪ GỢI Ý BẮT BUỘC (PROMPT WORDS)';
                card.appendChild(eyebrow);

                // Tách danh sách từ gợi ý (VD: "students, homework" hoặc "word1 / word2")
                const rawWords = qContent || qStimulus;
                const looksLikeKeywordList = rawWords.length > 0 && rawWords.length <= 90 && !/[.?!]/.test(rawWords);
                const tokens = looksLikeKeywordList
                    ? rawWords.split(/[,/;|]+/).map(function (s) { return s.trim(); }).filter(Boolean)
                    : [];

                if (tokens.length >= 2) {
                    const pillsWrap = document.createElement('div');
                    pillsWrap.className = 'writing-keyword-pills';
                    tokens.forEach(function (kw) {
                        const pill = document.createElement('span');
                        pill.className = 'writing-keyword-pill';
                        pill.textContent = kw;
                        pillsWrap.appendChild(pill);
                    });
                    card.appendChild(pillsWrap);
                } else if (rawWords) {
                    const p = document.createElement('p');
                    p.style.cssText = 'margin: 0 0 8px; font-size: 14px; font-weight: 700; color: #1e1b4b; line-height: 1.6;';
                    p.textContent = rawWords;
                    card.appendChild(p);
                }

                const note = document.createElement('p');
                note.className = 'writing-keyword-note';
                note.textContent = 'Viết 1 câu hoàn chỉnh dựa vào bức tranh trên và sử dụng đầy đủ các từ gợi ý này (có thể chia thì/dạng từ phù hợp).';
                card.appendChild(note);

                writingPromptContainer.appendChild(card);
                writingPromptContainer.style.display = 'block';
                return;
            }

            if (sec === 'WRITING_T2') {
                const emailData = parseWritingEmailData(qStimulus, qContent);

                if (emailData.headers.length > 0 || emailData.body) {
                    const emailCard = document.createElement('div');
                    emailCard.className = 'writing-email-card';

                    const topbar = document.createElement('div');
                    topbar.className = 'writing-email-topbar';
                    topbar.textContent = '✉ EMAIL ĐỀ BÀI (WRITTEN REQUEST)';
                    emailCard.appendChild(topbar);

                    if (emailData.headers.length > 0) {
                        const headersBox = document.createElement('div');
                        headersBox.className = 'writing-email-headers';
                        emailData.headers.forEach(function (h) {
                            const row = document.createElement('div');
                            row.className = 'writing-email-header-row';
                            const lbl = document.createElement('span');
                            lbl.className = 'writing-email-header-label';
                            lbl.textContent = h.label + ':';
                            const val = document.createElement('span');
                            val.className = 'writing-email-header-value';
                            val.textContent = h.value;
                            row.appendChild(lbl);
                            row.appendChild(val);
                            headersBox.appendChild(row);
                        });
                        emailCard.appendChild(headersBox);
                    }

                    if (emailData.body) {
                        const bodyDiv = document.createElement('div');
                        bodyDiv.className = 'writing-email-body';
                        bodyDiv.textContent = emailData.body;
                        emailCard.appendChild(bodyDiv);
                    }

                    writingPromptContainer.appendChild(emailCard);
                }

                if (emailData.directions) {
                    const dirCard = document.createElement('div');
                    dirCard.className = 'writing-directions-card';
                    const dirLbl = document.createElement('div');
                    dirLbl.className = 'writing-directions-label';
                    dirLbl.textContent = 'Yêu cầu trả lời (Directions)';
                    const dirText = document.createElement('div');
                    dirText.style.whiteSpace = 'pre-line';
                    dirText.textContent = emailData.directions;
                    dirCard.appendChild(dirLbl);
                    dirCard.appendChild(dirText);
                    writingPromptContainer.appendChild(dirCard);
                }

                writingPromptContainer.style.display = 'block';
                return;
            }

            // WRITING_T3 (Opinion Essay) hoặc các part Writing khác
            const essayCard = document.createElement('div');
            essayCard.className = 'writing-essay-card';
            const essayEyebrow = document.createElement('div');
            essayEyebrow.className = 'writing-card-eyebrow';
            essayEyebrow.textContent = 'ĐỀ BÀI VIẾT LUẬN (OPINION ESSAY)';
            essayCard.appendChild(essayEyebrow);

            const essayBody = document.createElement('div');
            essayBody.textContent = qContent || qStimulus;
            essayCard.appendChild(essayBody);

            writingPromptContainer.appendChild(essayCard);
            writingPromptContainer.style.display = 'block';
        }

        function normalizeStimulusCompare(str) {
            return String(str || '')
                .replace(/<[^>]+>/g, ' ')
                .replace(/\s+/g, ' ')
                .trim()
                .toLowerCase();
        }

        // Nhận diện dòng dẫn đánh số gốc của file đề Listening Part 3/4 (VD: "Questions 44-46 refer to the following conversation.")
        function isGenericListeningReferHeader(str) {
            const clean = normalizeStimulusCompare(str);
            if (!clean) return false;
            return /^questions?\s+\d+\s*(?:[-–—]|to)\s*\d+\s+refer\s+to\s+the\s+following\b[^.\n]*\.?$/i.test(clean);
        }

        // Stimulus (Part 3, 4, 6, 7; ẩn tiêu đề nội bộ question_set.title ở Part 1/Part 2 & Writing; khử trùng lặp giữa title và stimulus_text)
        const hasStimulusText = Boolean(c.stimulus_text && String(c.stimulus_text).trim() !== '');
        const hasCleanTitle = !isInternalClusterTitle(c.title);

        if (c.is_writing) {
            // Với Writing: dùng bộ hiển thị chuyên biệt cho từng Part (T1: Ảnh + Từ gợi ý, T2: Khung Email + Yêu cầu, T3: Đề luận)
            if (c.section_code === 'WRITING_T3' && hasStimulusText) {
                const wTitle = hasCleanTitle ? String(c.title || '').trim() : '';
                const wBody = String(c.stimulus_text || '').trim();
                const isDupW = wTitle !== '' && normalizeStimulusCompare(wTitle) === normalizeStimulusCompare(wBody);
                stimulusBox.style.display = 'block';
                stimulusTitle.textContent = wTitle;
                stimulusTitle.style.display = wTitle !== '' ? 'block' : 'none';
                stimulusTitle.style.marginBottom = (wTitle !== '' && !isDupW && wBody !== '') ? '10px' : '0';
                stimulusText.textContent = isDupW ? '' : wBody;
                stimulusText.style.display = (!isDupW && wBody !== '') ? 'block' : 'none';
            } else {
                stimulusBox.style.display = 'none';
            }
            promptBox.style.display = 'none';
            renderWritingLeftPanel(c);
        } else {
            if (writingPromptContainer) {
                writingPromptContainer.style.display = 'none';
                writingPromptContainer.innerHTML = '';
            }
            const isPart1Or2 = c.section_code === 'PART1' || c.section_code === 'PART2';
            const shouldShowStimulus = !isPart1Or2 && (hasStimulusText || hasCleanTitle);
            if (shouldShowStimulus) {
                let displayTitle = (['PART1', 'PART2'].includes(c.section_code) || !hasCleanTitle) ? '' : String(c.title || '').trim();
                let stimulusHtml = String(c.stimulus_text || '').trim();
                const isRichHtml = /<(?:table|img|div)\b/i.test(stimulusHtml);

                // Với Listening Part 3/4: ẩn dòng dẫn đánh số gốc ("Questions 44-46 refer to the following conversation/talk.")
                // vì số câu thực tế đã hiển thị ở tiêu đề "Câu X–Y"; chỉ giữ khung khi có bảng biểu / đồ thị / nội dung thực sự kèm theo
                if (c.section_code === 'PART3' || c.section_code === 'PART4') {
                    if (isGenericListeningReferHeader(displayTitle)) {
                        displayTitle = '';
                    }
                    if (!isRichHtml && stimulusHtml !== '') {
                        if (isGenericListeningReferHeader(stimulusHtml)) {
                            stimulusHtml = '';
                        } else {
                            const p34Lines = stimulusHtml.replace(/\r\n/g, '\n').split('\n');
                            if (p34Lines.length > 0 && isGenericListeningReferHeader(p34Lines[0])) {
                                p34Lines.shift();
                                stimulusHtml = p34Lines.join('\n').trim();
                            }
                        }
                    }
                }

                const normTitle = normalizeStimulusCompare(displayTitle);
                const normBody = normalizeStimulusCompare(stimulusHtml);

                if (normTitle !== '' && normBody !== '') {
                    if (normTitle === normBody) {
                        stimulusHtml = '';
                    } else if (normBody.startsWith(normTitle)) {
                        if (!isRichHtml) {
                            const lines = stimulusHtml.replace(/\r\n/g, '\n').split('\n');
                            if (lines.length > 0 && normalizeStimulusCompare(lines[0]) === normTitle) {
                                lines.shift();
                                stimulusHtml = lines.join('\n').trim();
                            } else {
                                displayTitle = '';
                            }
                        } else {
                            displayTitle = '';
                        }
                    }
                }

                const hasDisplayTitle = displayTitle !== '';
                const hasDisplayBody = stimulusHtml !== '';

                if (!hasDisplayTitle && !hasDisplayBody) {
                    stimulusBox.style.display = 'none';
                    stimulusTitle.textContent = '';
                    stimulusText.textContent = '';
                } else {
                    stimulusBox.style.display = 'block';
                    stimulusTitle.textContent = displayTitle;
                    stimulusTitle.style.display = hasDisplayTitle ? 'block' : 'none';
                    stimulusTitle.style.marginBottom = (hasDisplayTitle && hasDisplayBody) ? '10px' : '0';

                    if (!hasDisplayBody) {
                        stimulusText.textContent = '';
                        stimulusText.style.display = 'none';
                    } else if (isRichHtml) {
                        var tmpStimulus = document.createElement('div');
                        tmpStimulus.innerHTML = stimulusHtml
                            .replace(/<script[\s\S]*?<\/script>/gi, '')
                            .replace(/\s+on[a-z]+\s*=\s*(?:"[^"]*"|'[^']*'|[^\s>]+)/gi, '');
                        Array.from(tmpStimulus.querySelectorAll('*')).forEach(function (el) {
                            if (!({DIV:1,IMG:1,TABLE:1,THEAD:1,TBODY:1,TFOOT:1,TR:1,TH:1,TD:1,P:1,BR:1,STRONG:1,EM:1}[el.tagName])) {
                                el.replaceWith(document.createTextNode(el.textContent || ''));
                            } else if (el.tagName === 'IMG') {
                                el.style.maxWidth = '100%';
                                el.style.height = 'auto';
                                el.style.display = 'block';
                            }
                        });
                        stimulusText.innerHTML = tmpStimulus.innerHTML;
                        stimulusText.style.display = 'block';
                    } else {
                        stimulusText.textContent = stimulusHtml;
                        stimulusText.style.display = 'block';
                    }
                }
            } else {
                stimulusBox.style.display = 'none';
            }

            // Prompt text cho Part 2 / Part 5 / Speaking (kể cả SPK_T2 có ảnh + đề bài)
            if (c.is_speaking && c.questions[0]?.content) {
                promptBox.style.display = 'block';
                promptTextContent.textContent = c.questions[0].content;
            } else if (!c.stimulus_text && !c.media_url && !c.is_group && c.questions[0]?.content) {
                promptBox.style.display = 'block';
                promptTextContent.textContent = c.questions[0].content;
            } else if (c.section_code === 'PART2') {
                promptBox.style.display = 'block';
                promptTextContent.textContent = 'Listen and choose correct answer';
            } else {
                promptBox.style.display = 'none';
            }
        }

        // Render Cột Phải: Các câu hỏi trắc nghiệm / Speaking / Writing
        stopActiveSpeakingRecording(true);
        clusterQuestionsList.innerHTML = '';
        speakingModeBox.classList.add('hidden');
        writingModeBox.classList.add('hidden');

        if (rightPanelTitle) {
            if (c.is_writing) {
                rightPanelTitle.textContent = 'Bài viết của bạn';
            } else if (c.is_speaking) {
                rightPanelTitle.textContent = 'Ghi âm trả lời';
            } else {
                rightPanelTitle.textContent = 'Chọn đáp án';
            }
        }

        if (c.is_speaking) {
            speakingModeBox.classList.remove('hidden');
            renderSpeakingQuestionPanel(c);
        } else if (c.is_writing) {
            writingModeBox.classList.remove('hidden');
            const q = c.questions[0];
            if (writingBoxHeading && writingTaskHint) {
                if (c.section_code === 'WRITING_T1') {
                    writingBoxHeading.textContent = 'Câu trả lời (Part 1 – Viết câu theo tranh):';
                    writingTaskHint.textContent = 'Mục tiêu: Viết 1 câu tiếng Anh hoàn chỉnh mô tả bức tranh và dùng đủ các từ gợi ý.';
                    writingTaskHint.style.display = 'block';
                    writingInputArea.placeholder = 'Nhập 1 câu hoàn chỉnh dựa trên bức tranh và từ gợi ý...';
                } else if (c.section_code === 'WRITING_T2') {
                    writingBoxHeading.textContent = 'Email phản hồi (Part 2 – Respond to a Written Request):';
                    writingTaskHint.textContent = 'Mục tiêu: Viết email phản hồi đúng ngữ cảnh, đầy đủ các yêu cầu trong phần Directions (gợi ý ~80–150 từ).';
                    writingTaskHint.style.display = 'block';
                    writingInputArea.placeholder = 'Dear ...,\n\nNhập nội dung email phản hồi của bạn tại đây...\n\nBest regards,';
                } else {
                    writingBoxHeading.textContent = 'Bài luận (Part 3 – Opinion Essay):';
                    writingTaskHint.textContent = 'Mục tiêu: Trình bày rõ quan điểm, lập luận và ví dụ hỗ trợ (tối thiểu 300 từ).';
                    writingTaskHint.style.display = 'block';
                    writingInputArea.placeholder = 'Nhập bài luận tiếng Anh của bạn tại đây (tối thiểu 300 từ)...';
                }
            }
            writingInputArea.value = userAnswers[q.question_id] || '';
            updateWordCount();
        } else {
            // Render trắc nghiệm Multiple Choice
            c.questions.forEach(function (q) {
                const qCard = document.createElement('div');
                qCard.className = 'sub-question-card';

                // Nếu là bài đọc cụm hoặc Part 3/4/6/7, hiển thị số câu + đề
                if (c.is_group || c.questions.length > 1) {
                    const promptEl = document.createElement('h3');
                    promptEl.className = 'sub-question-prompt';
                    promptEl.textContent = q.sequence_no + '. ' + (q.content || '');
                    qCard.appendChild(promptEl);
                }

                const choiceList = document.createElement('div');
                choiceList.className = 'choice-list';
                if (c.section_code === 'PART1') {
                    choiceList.classList.add('circle-only-mode');
                }

                q.options.forEach(function (opt) {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'choice-row';
                    const isSelected = (userAnswers[q.question_id] === opt.label);
                    if (isSelected) btn.classList.add('selected');

                    const badge = document.createElement('span');
                    badge.className = 'choice-circle-badge';
                    badge.textContent = opt.label;

                    btn.appendChild(badge);
                    // Ở Part 1, đề thi thật chỉ nghe qua audio, không in nội dung câu lên màn hình
                    if (c.section_code !== 'PART1' && opt.content) {
                        const labelText = document.createElement('span');
                        labelText.className = 'choice-text';
                        labelText.textContent = opt.content || '';
                        btn.appendChild(labelText);
                    }

                    btn.addEventListener('click', function () {
                        userAnswers[q.question_id] = opt.label;
                        saveDraftToLocalStorage();
                        choiceList.querySelectorAll('.choice-row').forEach(el => el.classList.remove('selected'));
                        btn.classList.add('selected');
                        updateAnsweredBadge();
                        renderPopoverPalette();
                    });

                    choiceList.appendChild(btn);
                });

                qCard.appendChild(choiceList);
                clusterQuestionsList.appendChild(qCard);
            });
        }

        // Cập nhật Cột Giải thích (Middle panel)
        renderExplanationPanel(c);
        updateAnsweredBadge();
        renderPopoverPalette();
    }

    // 4. Hướng dẫn Part + Audio Directions chuẩn ETS
    let isDirectionsAudioPlaying = false;
    let currentDirectionsSpec = null;

    function stopDirectionsAudio() {
        isDirectionsAudioPlaying = false;
        if (dirAudioElement) {
            dirAudioElement.onended = null;
            dirAudioElement.onerror = null;
            try {
                dirAudioElement.pause();
                dirAudioElement.currentTime = 0;
            } catch (e) {}
        }
        if (window.ToeicAudioPlayer && typeof window.ToeicAudioPlayer.stop === 'function') {
            window.ToeicAudioPlayer.stop();
        } else if ('speechSynthesis' in window) {
            try { window.speechSynthesis.cancel(); } catch (e) {}
        }
        if (btnDirAudioPlay) {
            btnDirAudioPlay.textContent = '▶ Nghe hướng dẫn ETS';
        }
    }

    function playDirectionsAudio(dir) {
        if (!dir) return;
        stopSimulatedAudio();
        stopDirectionsAudio();

        const hasMp3 = hasValidMp3Url(dir.audio_url);
        const dirText = String(dir.text || '').trim();
        if (!hasMp3 && !dirText) {
            return;
        }

        const callbacks = {
            fallbackText: dirText,
            onPlay: function () {
                isDirectionsAudioPlaying = true;
                if (btnDirAudioPlay) btnDirAudioPlay.textContent = '⏹ Dừng audio hướng dẫn';
                if (dirAudioStatus) {
                    dirAudioStatus.textContent = hasMp3
                        ? '🔊 Đang phát audio hướng dẫn chuẩn TOEIC ETS...'
                        : '🔊 Đang đọc hướng dẫn Part bằng giọng chuẩn...';
                }
            },
            onEnded: function () {
                isDirectionsAudioPlaying = false;
                if (btnDirAudioPlay) btnDirAudioPlay.textContent = '▶ Nghe lại hướng dẫn';
                if (dirAudioStatus) dirAudioStatus.textContent = 'Đã phát xong hướng dẫn. Nhấn BẮT ĐẦU để vào làm bài.';
            },
            onError: function () {
                isDirectionsAudioPlaying = false;
                if (btnDirAudioPlay) btnDirAudioPlay.textContent = '▶ Nghe hướng dẫn ETS';
                if (dirAudioStatus) dirAudioStatus.textContent = 'Nhấn nút để phát audio hướng dẫn Part.';
            }
        };

        if (hasMp3 && dirAudioElement && window.ToeicAudioPlayer && typeof window.ToeicAudioPlayer.playMp3 === 'function') {
            window.ToeicAudioPlayer.playMp3(dirAudioElement, dir.audio_url, callbacks);
            return;
        }
        if (dirText && window.ToeicAudioPlayer && typeof window.ToeicAudioPlayer.playSpeech === 'function') {
            window.ToeicAudioPlayer.playSpeech(dirText, callbacks);
        }
    }

    if (btnDirAudioPlay) {
        btnDirAudioPlay.addEventListener('click', function () {
            if (isDirectionsAudioPlaying) {
                stopDirectionsAudio();
                if (dirAudioStatus) dirAudioStatus.textContent = 'Đã dừng audio hướng dẫn.';
                return;
            }
            if (currentDirectionsSpec) {
                playDirectionsAudio(currentDirectionsSpec);
            }
        });
    }

    function showPartDirections(partCode) {
        stopSimulatedAudio();
        stopDirectionsAudio();
        const dir = partDirections[partCode] || {
            title: partCode,
            text: 'Directions: Answer the questions according to the instructions.',
            audio_url: null
        };
        currentDirectionsSpec = dir;
        dirPartTitle.textContent = dir.title;
        dirPartBody.textContent = dir.text;
        examWorkspace.style.display = 'none';
        directionsView.style.display = 'block';

        if (dirAudioBar) {
            const hasAnyAudio = hasValidMp3Url(dir.audio_url) || Boolean(String(dir.text || '').trim());
            dirAudioBar.style.display = hasAnyAudio ? 'flex' : 'none';
            if (dirAudioStatus) {
                dirAudioStatus.textContent = hasValidMp3Url(dir.audio_url)
                    ? 'Có sẵn audio hướng dẫn chuẩn TOEIC ETS — nhấn để nghe.'
                    : 'Nhấn để nghe đọc hướng dẫn Part (giọng chuẩn ETS).';
            }
        }
    }

    btnStartPart.addEventListener('click', function () {
        stopDirectionsAudio();
        const c = clusters[currentClusterIdx];
        seenDirections[c.section_code] = true;
        renderCurrentCluster();
        if (isListeningCluster(c)) {
            listeningAutoPlayTimeout = setTimeout(function () {
                if (clusters[currentClusterIdx] === c && !isAudioPlaying) {
                    playClusterAudio(c);
                }
            }, 300);
        }
    });

    btnDirectionsReview.addEventListener('click', function () {
        const c = clusters[currentClusterIdx];
        showPartDirections(c.section_code);
    });

    // 5. Cột giải thích & Transcript
    const tabTranscriptBtn = document.getElementById('tabTranscript');
    const tabDichBtn = document.getElementById('tabDich');

    function extractTranscriptParts(rawTranscript) {
        const text = String(rawTranscript || '').trim();
        if (!text) {
            return { english: '', vietnamese: '' };
        }
        const splitMatch = text.match(/(?:^|\n)(?:---|\[Dịch[^\]]*\])\s*/i);
        if (splitMatch && typeof splitMatch.index === 'number') {
            return {
                english: text.slice(0, splitMatch.index).trim(),
                vietnamese: text.slice(splitMatch.index + splitMatch[0].length).trim()
            };
        }
        return { english: text, vietnamese: '' };
    }

    function renderExplanationPanel(c) {
        const tabContainer = document.getElementById('clusterQuestionTabs');
        tabContainer.innerHTML = '';

        if (c.questions.length > 1) {
            c.questions.forEach(function (q, i) {
                const tab = document.createElement('button');
                tab.type = 'button';
                tab.className = 'explain-tab-btn' + (i === 0 ? ' active' : '');
                tab.textContent = q.sequence_no;
                tab.addEventListener('click', function () {
                    tabContainer.querySelectorAll('.explain-tab-btn').forEach(t => t.classList.remove('active'));
                    tab.classList.add('active');
                    showQuestionExplanation(q, c);
                });
                tabContainer.appendChild(tab);
            });
        }

        showQuestionExplanation(c.questions[0], c);
    }

    function showQuestionExplanation(q, cluster) {
        const c = cluster || clusters[currentClusterIdx] || {};
        currentExplainQuestion = q;

        const hintEl = document.getElementById('explainHintText');
        const contentEl = document.getElementById('explainContentText');
        const correctBadge = document.getElementById('explainCorrectBadge');

        const rawTranscript = (c.transcript || (q && q.transcript) || '').trim();
        const transcriptParts = extractTranscriptParts(rawTranscript);

        correctBadge.textContent = '✪ Câu ' + (q ? q.sequence_no : '');

        if (currentExplainTab === 'transcript') {
            hintEl.textContent = transcriptParts.english
                ? 'Lời thoại (Transcript) của bài nghe'
                : 'Chế độ thi nghiêm túc';
            contentEl.textContent = transcriptParts.english
                || 'Đáp án và lời giải chi tiết được ẩn trong suốt thời gian làm bài và sẽ hiển thị đầy đủ sau khi bạn nộp bài.';
        } else {
            hintEl.textContent = 'Đáp án & lời giải bị khóa khi đang thi';
            contentEl.textContent = 'Đáp án đúng, dịch nghĩa và giải thích chi tiết sẽ được mở khóa đầy đủ ngay sau khi bạn nộp bài thi.';
        }
    }

    if (tabTranscriptBtn) {
        tabTranscriptBtn.addEventListener('click', function () {
            currentExplainTab = 'transcript';
            tabTranscriptBtn.classList.add('active');
            if (tabDichBtn) tabDichBtn.classList.remove('active');
            showQuestionExplanation(currentExplainQuestion || (clusters[currentClusterIdx]?.questions?.[0]), clusters[currentClusterIdx]);
        });
    }

    if (tabDichBtn) {
        tabDichBtn.addEventListener('click', function () {
            currentExplainTab = 'dich';
            tabDichBtn.classList.add('active');
            if (tabTranscriptBtn) tabTranscriptBtn.classList.remove('active');
            showQuestionExplanation(currentExplainQuestion || (clusters[currentClusterIdx]?.questions?.[0]), clusters[currentClusterIdx]);
        });
    }

    btnToggleExplain.addEventListener('click', function () {
        showExplanation = !showExplanation;
        if (showExplanation) {
            btnToggleExplain.classList.add('active');
            explainPanel.style.display = 'flex';
            examWorkspace.classList.add('with-explanation');
        } else {
            btnToggleExplain.classList.remove('active');
            explainPanel.style.display = 'none';
            examWorkspace.classList.remove('with-explanation');
        }
    });

    btnCloseExplain.addEventListener('click', function () {
        showExplanation = false;
        btnToggleExplain.classList.remove('active');
        explainPanel.style.display = 'none';
        examWorkspace.classList.remove('with-explanation');
    });

    // 6. Điều hướng Câu trước / Câu sau
    btnPrev.addEventListener('click', function () {
        if (currentClusterIdx > 0) {
            currentClusterIdx--;
            renderCurrentCluster();
        }
    });

    btnNext.addEventListener('click', function () {
        if (currentClusterIdx < clusters.length - 1) {
            currentClusterIdx++;
            renderCurrentCluster();
        }
    });

    // 7. Bookmark / Đánh dấu
    btnBookmark.addEventListener('click', function () {
        const c = clusters[currentClusterIdx];
        const isFlagged = c.questions.some(q => bookmarkedQuestions[q.question_id]);
        c.questions.forEach(q => {
            bookmarkedQuestions[q.question_id] = !isFlagged;
        });
        if (!isFlagged) {
            btnBookmark.classList.add('flagged');
            bookmarkIcon.textContent = '⚑';
        } else {
            btnBookmark.classList.remove('flagged');
            bookmarkIcon.textContent = '⚐';
        }
    });

    // 8. Đếm số câu hiện tại & số câu đã làm trên nút lưới tổng quan
    function updateAnsweredBadge() {
        const answeredCount = Object.keys(userAnswers).filter(k => userAnswers[k] && String(userAnswers[k]).trim() !== '').length;
        const currentC = clusters[currentClusterIdx];
        const currentSeq = currentC ? (currentC.end_seq || currentC.start_seq || 1) : 1;
        paletteCountText.textContent = `${currentSeq}/${totalQuestions} · Đã làm ${answeredCount}`;
    }

    // 9. Writing textarea input
    function updateWordCount() {
        const text = writingInputArea.value.trim();
        const words = text ? text.split(/\s+/).length : 0;
        writingWordCount.textContent = words + ' từ';
        writingCharCount.textContent = text.length + ' ký tự';
    }
    writingInputArea.addEventListener('input', function () {
        updateWordCount();
        const c = clusters[currentClusterIdx];
        if (c.questions[0]) {
            userAnswers[c.questions[0].question_id] = writingInputArea.value;
            saveDraftToLocalStorage();
            updateAnsweredBadge();
        }
    });

    // 9b. Speaking MediaRecorder + Web Audio đo âm lượng thật + SpeechRecognition en-US + Upload tự động
    const btnRecordStart = document.getElementById('btnRecordStart');
    const btnRecordStop = document.getElementById('btnRecordStop');
    const speakingRecordStatus = document.getElementById('speakingRecordStatus');
    const speakingPartTimingBadge = document.getElementById('speakingPartTimingBadge');
    const speakingPrepCountdown = document.getElementById('speakingPrepCountdown');
    const speakingRespCountdown = document.getElementById('speakingRespCountdown');
    const speakingVoiceNotice = document.getElementById('speakingVoiceNotice');
    const audioSpeakingPlayback = document.getElementById('audioSpeakingPlayback');
    const speakingUploadUrl = @json(route('thi-thu.ghi-am-noi', $attempt->attempt_id ?? 0));
    const refreshCsrfUrl = @json(route('thi-thu.refresh-csrf'));
    let examCsrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';

    function syncCsrfTokenAcrossForms(newToken) {
        if (!newToken) return;
        examCsrfToken = newToken;
        const meta = document.querySelector('meta[name="csrf-token"]');
        if (meta) {
            meta.setAttribute('content', newToken);
        }
        document.querySelectorAll('#realSubmitForm input[name="_token"], #saveAndExitForm input[name="_token"], #discardForm input[name="_token"]').forEach(function (inp) {
            inp.value = newToken;
        });
    }

    async function refreshExamCsrfToken() {
        if (navigator.onLine === false) {
            return null;
        }
        try {
            const resp = await fetch(refreshCsrfUrl, {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });
            if (!resp.ok) {
                return null;
            }
            const data = await resp.json().catch(function () { return {}; });
            if (data && data.csrf_token) {
                syncCsrfTokenAcrossForms(data.csrf_token);
                return data.csrf_token;
            }
        } catch (e) {}
        return null;
    }

    // Gia hạn phiên làm việc & làm mới CSRF token định kỳ mỗi 10 phút trong bài thi 120 phút (US07_65)
    setInterval(function () {
        if (navigator.onLine !== false) {
            refreshExamCsrfToken();
        }
    }, 10 * 60 * 1000);

    const speakingPartTimings = {
        SPK_T1: { prep: 45, resp: 45, label: 'Part 1: Chuẩn bị 45s • Đọc to 45s (Thang ETS 0–3)' },
        SPK_T2: { prep: 45, resp: 30, label: 'Part 2: Chuẩn bị 45s • Mô tả tranh 30s (Thang ETS 0–3)' },
        SPK_T3: { prep: 3, resp: 30, label: 'Part 3: Chuẩn bị 3s • Trả lời 15–30s (Thang ETS 0–3)' },
        SPK_T4: { prep: 45, resp: 30, label: 'Part 4: Đọc bảng 45s • Trả lời 15–30s (Thang ETS 0–3)' },
        SPK_T5: { prep: 30, resp: 60, label: 'Part 5: Chuẩn bị 30s • Quan điểm 60s (Thang ETS 0–5)' }
    };

    let speakingMediaRecorder = null;
    let speakingStream = null;
    let speakingChunks = [];
    let speakingIsRecording = false;
    let speakingDiscardOnStop = false;
    let speakingRecordStartAt = 0;
    let speakingTimerInterval = null;
    let speakingPrepTimerInterval = null;
    let speakingAudioContext = null;
    let speakingVolumeInterval = null;
    let speakingSpeechRecognition = null;
    let speakingFinalTranscript = '';
    let speakingInterimTranscript = '';
    let speakingPeakVolume = 0;
    let speakingSpeechSeconds = 0;
    let speakingActiveQuestionId = null;

    function stopSpeakingPrepTimer() {
        if (speakingPrepTimerInterval) {
            clearInterval(speakingPrepTimerInterval);
            speakingPrepTimerInterval = null;
        }
    }

    function stopSpeakingMonitors() {
        stopSpeakingPrepTimer();
        if (speakingTimerInterval) {
            clearInterval(speakingTimerInterval);
            speakingTimerInterval = null;
        }
        if (speakingVolumeInterval) {
            clearInterval(speakingVolumeInterval);
            speakingVolumeInterval = null;
        }
        if (speakingAudioContext) {
            try { speakingAudioContext.close(); } catch (e) {}
            speakingAudioContext = null;
        }
        if (speakingSpeechRecognition) {
            try { speakingSpeechRecognition.stop(); } catch (e) {}
            speakingSpeechRecognition = null;
        }
        if (speakingStream) {
            try { speakingStream.getTracks().forEach(function (t) { t.stop(); }); } catch (e) {}
            speakingStream = null;
        }
    }

    function stopActiveSpeakingRecording(discard) {
        stopSpeakingPrepTimer();
        if (!speakingIsRecording) {
            return;
        }
        speakingDiscardOnStop = Boolean(discard);
        speakingIsRecording = false;
        if (btnRecordStart) btnRecordStart.disabled = false;
        if (btnRecordStop) btnRecordStop.disabled = true;
        if (speakingMediaRecorder && speakingMediaRecorder.state !== 'inactive') {
            try { speakingMediaRecorder.stop(); } catch (e) {}
        } else {
            stopSpeakingMonitors();
        }
    }

    function showSpeakingMicError(message) {
        if (speakingRecordStatus) {
            speakingRecordStatus.textContent = '⚠ Không truy cập được Microphone';
            speakingRecordStatus.style.color = '#dc2626';
        }
        if (speakingVoiceNotice) {
            speakingVoiceNotice.classList.remove('hidden');
            speakingVoiceNotice.style.background = '#fef2f2';
            speakingVoiceNotice.style.border = '1px solid #fecaca';
            speakingVoiceNotice.style.color = '#b91c1c';
            speakingVoiceNotice.textContent = message;
        }
    }

    function renderSpeakingQuestionPanel(c) {
        stopSpeakingPrepTimer();
        const q = c && c.questions && c.questions[0] ? c.questions[0] : null;
        const timing = speakingPartTimings[c.section_code] || speakingPartTimings.SPK_T1;
        if (speakingPartTimingBadge) {
            speakingPartTimingBadge.textContent = timing.label;
        }
        if (speakingPrepCountdown) {
            speakingPrepCountdown.textContent = '⏳ Chuẩn bị: ' + timing.prep + 's';
            speakingPrepCountdown.style.color = '#0369a1';
        }
        if (speakingRespCountdown) {
            speakingRespCountdown.textContent = '🎙 Trả lời: ' + timing.resp + 's';
            speakingRespCountdown.style.color = '#475569';
        }
        if (!q) return;

        const savedUrl = speakingLocalUrlByQuestion[q.question_id] || userAnswers[q.question_id] || q.saved_media_url || '';
        const meta = speakingMetaByQuestion[q.question_id] || null;

        if (btnRecordStart) {
            btnRecordStart.disabled = false;
            btnRecordStart.textContent = savedUrl ? '● Ghi âm lại' : '● Bắt đầu ghi âm';
        }
        if (btnRecordStop) {
            btnRecordStop.disabled = true;
        }

        if (savedUrl) {
            if (speakingPrepCountdown) {
                speakingPrepCountdown.textContent = '✅ Đã hoàn tất chuẩn bị';
                speakingPrepCountdown.style.color = '#059669';
            }
            if (audioSpeakingPlayback) {
                audioSpeakingPlayback.src = savedUrl;
                audioSpeakingPlayback.classList.remove('hidden');
            }
            if (speakingRecordStatus) {
                const durText = meta && meta.duration_seconds ? ' (' + Math.round(meta.duration_seconds) + 's)' : '';
                speakingRecordStatus.textContent = '✅ Đã lưu bản ghi âm' + durText;
                speakingRecordStatus.style.color = '#059669';
            }
            if (speakingVoiceNotice) {
                if (meta && meta.has_speech === false) {
                    speakingVoiceNotice.classList.remove('hidden');
                    speakingVoiceNotice.style.background = '#fef2f2';
                    speakingVoiceNotice.style.border = '1px solid #fecaca';
                    speakingVoiceNotice.style.color = '#b91c1c';
                    speakingVoiceNotice.textContent = 'Cảnh báo: Không phát hiện âm lượng giọng nói trong bản ghi (im lặng). Bạn nên ghi âm lại để không bị 0 điểm.';
                } else {
                    speakingVoiceNotice.classList.remove('hidden');
                    speakingVoiceNotice.style.background = '#f0fdf4';
                    speakingVoiceNotice.style.border = '1px solid #bbf7d0';
                    speakingVoiceNotice.style.color = '#166534';
                    speakingVoiceNotice.textContent = meta && meta.transcription
                        ? 'Đã nhận tín hiệu giọng nói: "' + meta.transcription + '"'
                        : 'Đã thu âm thành công. Bản ghi sẽ được AI chấm điểm theo chuẩn ETS sau khi bạn nộp bài.';
                }
            }
        } else {
            if (audioSpeakingPlayback) {
                audioSpeakingPlayback.pause();
                audioSpeakingPlayback.removeAttribute('src');
                audioSpeakingPlayback.classList.add('hidden');
            }
            if (speakingRecordStatus) {
                speakingRecordStatus.textContent = 'Chưa ghi âm';
                speakingRecordStatus.style.color = '#64748b';
            }
            if (speakingVoiceNotice) {
                speakingVoiceNotice.classList.add('hidden');
            }

            // Đếm ngược thời gian chuẩn bị (Preparation Time) chuẩn ETS cho câu chưa ghi âm
            let prepRemaining = Number(timing.prep) || 45;
            speakingPrepTimerInterval = setInterval(function () {
                if (speakingIsRecording) {
                    stopSpeakingPrepTimer();
                    return;
                }
                prepRemaining = Math.max(0, prepRemaining - 1);
                if (speakingPrepCountdown) {
                    if (prepRemaining > 0) {
                        speakingPrepCountdown.textContent = '⏳ Chuẩn bị: ' + prepRemaining + 's';
                    } else {
                        speakingPrepCountdown.textContent = '🔔 Hết giờ chuẩn bị — Sẵn sàng trả lời!';
                        speakingPrepCountdown.style.color = '#d97706';
                        stopSpeakingPrepTimer();
                    }
                }
            }, 1000);
        }
    }

    async function uploadRecordedSpeakingBlob(questionId, audioBlob, meta) {
        const localUrl = URL.createObjectURL(audioBlob);
        speakingLocalUrlByQuestion[questionId] = localUrl;
        speakingMetaByQuestion[questionId] = meta;

        if (audioSpeakingPlayback) {
            audioSpeakingPlayback.src = localUrl;
            audioSpeakingPlayback.classList.remove('hidden');
        }

        if (currentAttemptId <= 0) {
            userAnswers[questionId] = localUrl;
            updateAnsweredBadge();
            renderPopoverPalette();
            renderSpeakingQuestionPanel(clusters[currentClusterIdx]);
            return;
        }

        if (speakingRecordStatus) {
            speakingRecordStatus.textContent = '⏳ Đang tải bản ghi âm lên máy chủ...';
            speakingRecordStatus.style.color = '#0284c7';
        }

        const formData = new FormData();
        formData.append('question_id', String(questionId));
        formData.append('audio', audioBlob, 'speaking_q' + questionId + '.webm');
        formData.append('duration_seconds', String(meta.duration_seconds));
        formData.append('speech_seconds', String(meta.speech_seconds));
        formData.append('peak_volume', String(meta.peak_volume));
        formData.append('has_speech', meta.has_speech ? '1' : '0');
        if (meta.transcription) {
            formData.append('transcription', meta.transcription);
        }

        try {
            const resp = await fetch(speakingUploadUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': examCsrfToken
                },
                body: formData
            });
            const data = await resp.json().catch(function () { return {}; });
            if (resp.ok && data.success && data.audio_url) {
                userAnswers[questionId] = data.audio_url;
                saveDraftToLocalStorage();
                updateAnsweredBadge();
                renderPopoverPalette();
                renderSpeakingQuestionPanel(clusters[currentClusterIdx]);
            } else {
                if (speakingRecordStatus) {
                    speakingRecordStatus.textContent = '❌ Lưu bản ghi âm thất bại. Vui lòng thử ghi lại.';
                    speakingRecordStatus.style.color = '#dc2626';
                }
            }
        } catch (err) {
            console.error('Upload speaking audio error:', err);
            if (speakingRecordStatus) {
                speakingRecordStatus.textContent = '❌ Lỗi mạng khi lưu bản ghi âm. Vui lòng thử lại.';
                speakingRecordStatus.style.color = '#dc2626';
            }
        }
    }

    if (btnRecordStart) {
        btnRecordStart.addEventListener('click', async function () {
            const c = clusters[currentClusterIdx];
            const q = c && c.questions && c.questions[0] ? c.questions[0] : null;
            if (!q || speakingIsRecording) return;

            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                showSpeakingMicError('Trình duyệt của bạn chưa hỗ trợ ghi âm Microphone (MediaRecorder). Vui lòng dùng Chrome hoặc Edge phiên bản mới trên HTTPS/localhost.');
                return;
            }

            stopSpeakingPrepTimer();
            if (speakingVoiceNotice) {
                speakingVoiceNotice.classList.add('hidden');
            }

            // Tạm tắt kiểm tra blur để hộp thoại "Cho phép Microphone" của trình duyệt không bị tính vi phạm chống gian lận
            suppressAntiCheat = true;
            try {
                const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
                setTimeout(function () { suppressAntiCheat = false; }, 350);

                speakingStream = stream;
                speakingChunks = [];
                speakingDiscardOnStop = false;
                speakingActiveQuestionId = q.question_id;
                speakingFinalTranscript = '';
                speakingInterimTranscript = '';
                speakingPeakVolume = 0;
                speakingSpeechSeconds = 0;

                // 1. Đo âm lượng thực tế bằng Web Audio API để chống ghi âm im lặng
                try {
                    const AudioCtx = window.AudioContext || window.webkitAudioContext;
                    if (AudioCtx) {
                        speakingAudioContext = new AudioCtx();
                        const source = speakingAudioContext.createMediaStreamSource(stream);
                        const analyser = speakingAudioContext.createAnalyser();
                        analyser.fftSize = 1024;
                        source.connect(analyser);
                        const timeData = new Uint8Array(analyser.fftSize);
                        speakingVolumeInterval = setInterval(function () {
                            analyser.getByteTimeDomainData(timeData);
                            let sumSq = 0;
                            for (let i = 0; i < timeData.length; i++) {
                                const norm = (timeData[i] - 128) / 128;
                                sumSq += norm * norm;
                            }
                            const rms = Math.sqrt(sumSq / timeData.length);
                            if (rms > speakingPeakVolume) speakingPeakVolume = rms;
                            if (rms > 0.018) speakingSpeechSeconds += 0.1;
                        }, 100);
                    }
                } catch (e) {}

                // 2. Nhận diện giọng nói en-US song song (nếu trình duyệt hỗ trợ)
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
                                const piece = event.results[i][0] ? event.results[i][0].transcript : '';
                                if (event.results[i].isFinal) finalStr += piece + ' ';
                                else interimStr += piece + ' ';
                            }
                            speakingFinalTranscript = finalStr.trim();
                            speakingInterimTranscript = interimStr.trim();
                        };
                        rec.onerror = function () {};
                        rec.start();
                        speakingSpeechRecognition = rec;
                    }
                } catch (e) {}

                const mimeCandidate = (typeof MediaRecorder.isTypeSupported === 'function' && MediaRecorder.isTypeSupported('audio/webm;codecs=opus'))
                    ? { mimeType: 'audio/webm;codecs=opus' }
                    : undefined;
                speakingMediaRecorder = mimeCandidate ? new MediaRecorder(stream, mimeCandidate) : new MediaRecorder(stream);

                speakingMediaRecorder.ondataavailable = function (e) {
                    if (e.data && e.data.size > 0) {
                        speakingChunks.push(e.data);
                    }
                };

                speakingMediaRecorder.onstop = function () {
                    const qId = speakingActiveQuestionId;
                    const capturedTranscript = (speakingFinalTranscript + ' ' + speakingInterimTranscript).trim();
                    const capturedDuration = Math.max(0.2, (Date.now() - speakingRecordStartAt) / 1000);
                    const capturedSpeechSec = Number(speakingSpeechSeconds.toFixed(2));
                    const capturedPeak = Number(speakingPeakVolume.toFixed(4));
                    const capturedHasSpeech = (capturedTranscript.length > 0) || (capturedSpeechSec >= 0.35 && capturedPeak >= 0.015);
                    const chunksCopy = speakingChunks.slice();
                    const shouldDiscard = speakingDiscardOnStop;

                    stopSpeakingMonitors();
                    speakingDiscardOnStop = false;
                    speakingChunks = [];

                    if (shouldDiscard || !chunksCopy.length || !qId) {
                        return;
                    }

                    const blobType = (speakingMediaRecorder && speakingMediaRecorder.mimeType) || 'audio/webm';
                    const audioBlob = new Blob(chunksCopy, { type: blobType });
                    uploadRecordedSpeakingBlob(qId, audioBlob, {
                        duration_seconds: Number(capturedDuration.toFixed(1)),
                        speech_seconds: capturedSpeechSec,
                        peak_volume: capturedPeak,
                        has_speech: capturedHasSpeech,
                        transcription: capturedTranscript
                    });
                };

                speakingMediaRecorder.start();
                speakingIsRecording = true;
                speakingRecordStartAt = Date.now();
                btnRecordStart.disabled = true;
                if (btnRecordStop) btnRecordStop.disabled = false;
                if (speakingRecordStatus) {
                    speakingRecordStatus.textContent = '🔴 Đang ghi âm (00:00)...';
                    speakingRecordStatus.style.color = '#dc2626';
                }

                const respSecLimit = speakingPartTimings[c.section_code]?.resp || 60;
                const maxSec = respSecLimit + 15;
                if (speakingPrepCountdown) {
                    speakingPrepCountdown.textContent = '✅ Đang trong thời gian trả lời';
                    speakingPrepCountdown.style.color = '#059669';
                }
                if (speakingRespCountdown) {
                    speakingRespCountdown.textContent = '🎙 Trả lời: còn ' + respSecLimit + 's';
                    speakingRespCountdown.style.color = '#dc2626';
                }
                speakingTimerInterval = setInterval(function () {
                    const sec = Math.floor((Date.now() - speakingRecordStartAt) / 1000);
                    const mm = String(Math.floor(sec / 60)).padStart(2, '0');
                    const ss = String(sec % 60).padStart(2, '0');
                    if (speakingRecordStatus) {
                        speakingRecordStatus.textContent = `🔴 Đang ghi âm (${mm}:${ss})...`;
                    }
                    if (speakingRespCountdown) {
                        const rem = Math.max(0, respSecLimit - sec);
                        speakingRespCountdown.textContent = rem > 0
                            ? ('🎙 Trả lời: còn ' + rem + 's')
                            : '⏰ Đã hết thời gian trả lời chuẩn (đang tự động lưu...)';
                    }
                    if (sec >= maxSec) {
                        stopActiveSpeakingRecording(false);
                    }
                }, 500);
            } catch (err) {
                stopSpeakingMonitors();
                setTimeout(function () { suppressAntiCheat = false; }, 250);
                const errName = (err && err.name) ? String(err.name) : '';
                if (errName === 'NotAllowedError' || errName === 'PermissionDeniedError' || errName === 'SecurityError') {
                    showSpeakingMicError('Trình duyệt đang chặn quyền truy cập Microphone. Vui lòng bấm vào biểu tượng ổ khóa trên thanh địa chỉ, chọn "Cho phép (Allow)" cho Micro rồi nhấn "Bắt đầu ghi âm" lại.');
                } else if (errName === 'NotFoundError' || errName === 'DevicesNotFoundError') {
                    showSpeakingMicError('Không tìm thấy thiết bị Microphone nào đang kết nối với máy tính. Vui lòng cắm micro/tai nghe rồi thử lại.');
                } else {
                    showSpeakingMicError('Không thể truy cập Microphone. Vui lòng kiểm tra quyền micro của trình duyệt (biểu tượng ổ khóa trên thanh địa chỉ) rồi thử lại.');
                }
                console.error('Mock Test Speaking microphone error:', err);
            }
        });
    }

    if (btnRecordStop) {
        btnRecordStop.addEventListener('click', function () {
            stopActiveSpeakingRecording(false);
        });
    }

    // 10. Question Palette Modal & Popover (Hiển thị tổng quan cả 7 Part)
    const palettePopover = document.getElementById('palettePopover');
    const popoverPartsContainer = document.getElementById('popoverPartsContainer');

    function renderPopoverPalette() {
        if (!palettePopover || !popoverPartsContainer) return;
        const currentC = clusters[currentClusterIdx];

        // Nhóm tất cả các câu hỏi theo Part (PART 1 đến PART 7)
        const groupedByPart = {};
        flatQuestions.forEach(function (fq) {
            const sec = fq.section_code || 'PART';
            if (!groupedByPart[sec]) {
                groupedByPart[sec] = [];
            }
            groupedByPart[sec].push(fq);
        });

        popoverPartsContainer.innerHTML = '';

        const totalAnsweredAll = Object.keys(userAnswers).filter(k => userAnswers[k] && String(userAnswers[k]).trim() !== '').length;
        const currentSeqLabel = currentC
            ? (currentC.start_seq === currentC.end_seq ? `Câu ${currentC.start_seq}` : `Câu ${currentC.start_seq}–${currentC.end_seq}`)
            : 'Câu 1';
        const summaryEl = document.createElement('div');
        summaryEl.className = 'palette-popover-summary';
        summaryEl.innerHTML = `
            <span>Đang ở: ${currentSeqLabel}/${totalQuestions}</span>
            <span>Đã làm: ${totalAnsweredAll}/${totalQuestions}</span>
        `;
        popoverPartsContainer.appendChild(summaryEl);

        Object.keys(groupedByPart).forEach(function (secCode) {
            const partQuestions = groupedByPart[secCode];
            const answeredInPart = partQuestions.filter(q => userAnswers[q.question_id] && userAnswers[q.question_id].trim() !== '').length;
            const totalInPart = partQuestions.length;
            const pct = totalInPart > 0 ? Math.round((answeredInPart / totalInPart) * 100) : 0;

            const sectionEl = document.createElement('div');
            sectionEl.className = 'palette-popover-section';

            const headerEl = document.createElement('div');
            headerEl.className = 'palette-popover-header';
            headerEl.innerHTML = `
                <span class="palette-popover-part">${secCode}</span>
                <span class="palette-popover-progress">Hoàn thành ${pct}% (${answeredInPart}/${totalInPart})</span>
            `;
            sectionEl.appendChild(headerEl);

            const gridEl = document.createElement('div');
            gridEl.className = 'palette-popover-grid';

            partQuestions.forEach(function (fq) {
                const cell = document.createElement('div');
                cell.className = 'palette-popover-cell';
                cell.textContent = fq.sequence_no;
                cell.title = `Câu ${fq.sequence_no} (${secCode})`;

                const isCurrent = currentC && currentC.questions.some(q => q.question_id === fq.question_id);
                if (isCurrent) cell.classList.add('current');

                const hasAns = (userAnswers[fq.question_id] && userAnswers[fq.question_id].trim() !== '');
                if (hasAns) cell.classList.add('answered');

                if (bookmarkedQuestions[fq.question_id]) cell.classList.add('flagged');

                cell.addEventListener('click', function (e) {
                    e.stopPropagation();
                    palettePopover.style.display = 'none';
                    currentClusterIdx = fq.cluster_index;
                    seenDirections[fq.section_code] = true;
                    renderCurrentCluster();
                });

                gridEl.appendChild(cell);
            });

            sectionEl.appendChild(gridEl);
            popoverPartsContainer.appendChild(sectionEl);
        });
    }

    btnPalette.addEventListener('click', function (e) {
        e.stopPropagation();
        if (palettePopover && (palettePopover.style.display === 'none' || !palettePopover.style.display)) {
            renderPopoverPalette();
            palettePopover.style.display = 'block';
        } else if (palettePopover) {
            palettePopover.style.display = 'none';
        }
    });

    document.addEventListener('click', function (e) {
        if (palettePopover && !palettePopover.contains(e.target) && e.target !== btnPalette && !btnPalette.contains(e.target)) {
            palettePopover.style.display = 'none';
        }
    });

    btnClosePalette.addEventListener('click', function () {
        paletteModal.hidden = true;
    });

    function renderPalette() {
        palettePartContainer.innerHTML = '';

        // Nhóm các câu hỏi theo Part
        const groupedByPart = {};
        flatQuestions.forEach(function (fq) {
            if (!groupedByPart[fq.section_code]) {
                groupedByPart[fq.section_code] = [];
            }
            groupedByPart[fq.section_code].push(fq);
        });

        Object.keys(groupedByPart).forEach(function (secCode) {
            const list = groupedByPart[secCode];
            const partSec = document.createElement('div');
            partSec.className = 'palette-part-section';

            const partTitle = document.createElement('div');
            partTitle.className = 'palette-part-title';
            partTitle.innerHTML = '<span>' + secCode + '</span><span>' + list.length + ' câu</span>';
            partSec.appendChild(partTitle);

            const grid = document.createElement('div');
            grid.className = 'palette-grid';

            list.forEach(function (fq) {
                const cell = document.createElement('div');
                cell.className = 'palette-cell';
                cell.textContent = fq.sequence_no;

                const hasAns = (userAnswers[fq.question_id] && userAnswers[fq.question_id].trim() !== '');
                if (hasAns) cell.classList.add('answered');

                const currentC = clusters[currentClusterIdx];
                const isCurrent = currentC.questions.some(q => q.question_id === fq.question_id);
                if (isCurrent) cell.classList.add('current');

                if (bookmarkedQuestions[fq.question_id]) cell.classList.add('flagged');

                cell.addEventListener('click', function () {
                    paletteModal.hidden = true;
                    currentClusterIdx = fq.cluster_index;
                    seenDirections[fq.section_code] = true;
                    renderCurrentCluster();
                });

                grid.appendChild(cell);
            });

            partSec.appendChild(grid);
            palettePartContainer.appendChild(partSec);
        });
    }

    // 11. Nộp bài thi
    btnSubmitExam.addEventListener('click', function () {
        const answeredCount = Object.keys(userAnswers).filter(k => userAnswers[k] && userAnswers[k].trim() !== '').length;
        const unansweredCount = totalQuestions - answeredCount;

        submitConfirmBody.innerHTML = `
            <p style="margin:0 0 10px;">Bạn đã hoàn thành <strong>${answeredCount}/${totalQuestions}</strong> câu.</p>
            ${unansweredCount > 0 ? `<p style="color:#ef4444; margin:0;">Còn <strong>${unansweredCount}</strong> câu chưa có đáp án.</p>` : `<p style="color:#10b981; margin:0;">Tuyệt vời! Bạn đã hoàn thành toàn bộ bài thi.</p>`}
            <p style="margin:12px 0 0; color:#64748b; font-size:12px;">Bạn có chắc chắn muốn nộp bài để xem điểm số và kết quả chi tiết?</p>
        `;
        submitConfirmModal.hidden = false;
    });

    btnCancelSubmit.addEventListener('click', function () {
        submitConfirmModal.hidden = true;
    });

    btnConfirmSubmit.addEventListener('click', function () {
        submitForm();
    });

    let isIntentionalNavigation = false;
    let suppressAntiCheat = false;
    let examAntiCheatActive = false;
    const MAX_VIOLATIONS = 3;
    const serverInitialViolationCount = Math.max(0, Math.min(MAX_VIOLATIONS, Number(@json($initialViolationCount ?? 0)) || 0));
    const violationStorageKey = currentAttemptId > 0 ? ('studyprep_exam_violations_' + currentAttemptId) : null;
    const recordViolationUrl = @json(($attempt->attempt_id ?? 0) > 0 ? route('thi-thu.vi-pham', $attempt->attempt_id) : '');

    function readLocalViolationCount() {
        if (!violationStorageKey) return 0;
        try {
            return Math.max(0, Math.min(MAX_VIOLATIONS, Number(window.localStorage.getItem(violationStorageKey)) || 0));
        } catch (e) {
            return 0;
        }
    }

    function persistViolationCount(count) {
        if (violationStorageKey) {
            try { window.localStorage.setItem(violationStorageKey, String(count)); } catch (e) {}
        }
        if (recordViolationUrl && navigator.onLine !== false) {
            fetch(recordViolationUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': examCsrfToken
                },
                body: JSON.stringify({ count: count })
            }).catch(function () {});
        }
    }

    let violationCount = Math.min(MAX_VIOLATIONS, Math.max(serverInitialViolationCount, readLocalViolationCount()));
    let lastViolationAt = 0;
    let mouseBannerHideTimer = null;

    const antiCheatMouseBanner = document.getElementById('antiCheatMouseBanner');
    const antiCheatMouseText = document.getElementById('antiCheatMouseText');
    const antiCheatGate = document.getElementById('antiCheatFullscreenGate');
    const antiCheatGateTitle = document.getElementById('antiCheatGateTitle');
    const antiCheatGateDesc = document.getElementById('antiCheatGateDesc');
    const antiCheatViolationPill = document.getElementById('antiCheatViolationPill');
    const btnEnterExamFullscreen = document.getElementById('btnEnterExamFullscreen');
    const btnGateExitExam = document.getElementById('btnGateExitExam');

    // Khôi phục hiển thị số lần vi phạm sau khi thí sinh F5 tải lại trang (US07_74)
    if (violationCount > 0 && antiCheatViolationPill) {
        antiCheatViolationPill.hidden = false;
        antiCheatViolationPill.textContent = 'Cảnh báo vi phạm: ' + violationCount + '/' + MAX_VIOLATIONS + ' lần';
    }

    function allowExamNavigation() {
        isIntentionalNavigation = true;
        suppressAntiCheat = true;
        stopDirectionsAudio();
        stopSimulatedAudio();
        stopActiveSpeakingRecording(true);
        try {
            if (document.fullscreenElement && document.exitFullscreen) {
                document.exitFullscreen().catch(function () {});
            }
        } catch (e) {}
    }

    function isInFullscreen() {
        return Boolean(document.fullscreenElement || document.webkitFullscreenElement || document.msFullscreenElement);
    }

    function requestExamFullscreen() {
        const el = document.documentElement;
        const req = el.requestFullscreen || el.webkitRequestFullscreen || el.msRequestFullscreen;
        if (typeof req === 'function') {
            try {
                const promise = req.call(el);
                if (promise && typeof promise.then === 'function') {
                    return promise.then(function () {
                        examAntiCheatActive = true;
                        if (antiCheatGate) antiCheatGate.hidden = true;
                        if (antiCheatMouseBanner) antiCheatMouseBanner.hidden = true;
                    }).catch(function () {
                        examAntiCheatActive = true;
                        if (antiCheatGate) antiCheatGate.hidden = true;
                    });
                }
            } catch (e) {}
        }
        examAntiCheatActive = true;
        if (antiCheatGate) antiCheatGate.hidden = true;
        return Promise.resolve();
    }

    function showMouseLeaveWarning(msg) {
        if (!examAntiCheatActive || isIntentionalNavigation || suppressAntiCheat) {
            return;
        }
        if (antiCheatMouseText && msg) {
            antiCheatMouseText.textContent = String(msg).replace(/^\s*⚠️\s*/u, '');
        }
        if (antiCheatMouseBanner) {
            antiCheatMouseBanner.hidden = false;
        }
        clearTimeout(mouseBannerHideTimer);
        mouseBannerHideTimer = setTimeout(function () {
            if (antiCheatMouseBanner) {
                antiCheatMouseBanner.hidden = true;
            }
        }, 4000);
    }

    function recordAntiCheatViolation(reasonText) {
        if (!examAntiCheatActive || isIntentionalNavigation || suppressAntiCheat) {
            return;
        }
        if (!exitConfirmModal.hidden || !submitConfirmModal.hidden) {
            return;
        }
        const now = Date.now();
        if (now - lastViolationAt < 1500) {
            return;
        }
        lastViolationAt = now;
        violationCount = Math.min(MAX_VIOLATIONS, violationCount + 1);
        persistViolationCount(violationCount);

        if (antiCheatViolationPill) {
            antiCheatViolationPill.hidden = false;
            antiCheatViolationPill.textContent = 'Cảnh báo vi phạm: ' + violationCount + '/' + MAX_VIOLATIONS + ' lần';
        }
        if (antiCheatGateTitle) {
            antiCheatGateTitle.textContent = 'Phát hiện rời khỏi màn hình thi!';
        }

        if (violationCount >= MAX_VIOLATIONS) {
            if (antiCheatGateDesc) {
                antiCheatGateDesc.innerHTML = '<strong>' + reasonText + '</strong><br>Bạn đã vi phạm quy chế thi <strong>' + violationCount + '/' + MAX_VIOLATIONS + ' lần</strong>. Hệ thống đang tự động nộp bài thi ngay lập tức!';
            }
            if (btnEnterExamFullscreen) {
                btnEnterExamFullscreen.disabled = true;
                btnEnterExamFullscreen.textContent = 'Đang tự động nộp bài...';
            }
            if (antiCheatGate) {
                antiCheatGate.hidden = false;
            }
            setTimeout(function () {
                submitForm();
            }, 1200);
            return;
        }

        if (antiCheatGateDesc) {
            antiCheatGateDesc.innerHTML = '<strong>' + reasonText + '</strong><br>Không được di chuột lên thanh tab, chuyển tab hoặc thoát chế độ toàn màn hình. Nếu tiếp tục vi phạm đủ <strong>' + MAX_VIOLATIONS + ' lần</strong>, hệ thống sẽ tự động nộp bài!';
        }
        if (btnEnterExamFullscreen) {
            btnEnterExamFullscreen.textContent = 'Quay lại toàn màn hình & Tiếp tục thi';
        }
        if (antiCheatGate) {
            antiCheatGate.hidden = false;
        }
    }

    if (btnEnterExamFullscreen) {
        btnEnterExamFullscreen.addEventListener('click', function () {
            requestExamFullscreen();
        });
    }

    function exitExamDiscardImmediately() {
        clearDraftFromLocalStorage();
        allowExamNavigation();
        const discardForm = document.getElementById('discardForm');
        if (currentAttemptId > 0 && discardForm) {
            discardForm.submit();
            return;
        }
        window.location.href = examListUrl;
    }

    if (btnGateExitExam) {
        btnGateExitExam.addEventListener('click', function () {
            const hasAnsweredAnything = Object.keys(userAnswers).some(function (k) {
                return String(userAnswers[k] || '').trim() !== '';
            });
            if (!examAntiCheatActive && !hasAnsweredAnything) {
                exitExamDiscardImmediately();
                return;
            }
            exitConfirmModal.hidden = false;
        });
    }

    // 1. Phát hiện di chuột ra khỏi khung màn hình (đặc biệt mép trên lên thanh Tab trình duyệt)
    document.documentElement.addEventListener('mouseleave', function (e) {
        if (!examAntiCheatActive || isIntentionalNavigation || suppressAntiCheat) {
            return;
        }
        if (e.clientY <= 4) {
            showMouseLeaveWarning('CẢNH BÁO: Không được đưa chuột lên thanh Tab / thanh địa chỉ trình duyệt!');
            if (!isInFullscreen()) {
                recordAntiCheatViolation('Bạn đã đưa chuột ra mép trên màn hình để truy cập thanh Tab trình duyệt.');
            }
        } else {
            showMouseLeaveWarning('Cảnh báo: Vui lòng giữ con trỏ chuột bên trong khu vực làm bài thi!');
        }
    });

    document.documentElement.addEventListener('mouseenter', function () {
        if (antiCheatMouseBanner) {
            antiCheatMouseBanner.hidden = true;
        }
    });

    // 2. Phát hiện chuyển Tab trình duyệt
    document.addEventListener('visibilitychange', function () {
        if (document.hidden) {
            recordAntiCheatViolation('Hệ thống phát hiện bạn vừa chuyển sang Tab khác hoặc thu nhỏ cửa sổ trình duyệt.');
        }
    });

    // 3. Phát hiện rời focus sang cửa sổ / ứng dụng khác (Alt+Tab, click ngoài màn hình)
    window.addEventListener('blur', function () {
        setTimeout(function () {
            if (!document.hasFocus()) {
                recordAntiCheatViolation('Hệ thống phát hiện bạn đã rời khỏi cửa sổ làm bài thi.');
            }
        }, 120);
    });

    // 4. Phát hiện bấm Esc / F11 thoát chế độ Toàn màn hình
    function handleFullscreenChange() {
        if (examAntiCheatActive && !isInFullscreen() && !isIntentionalNavigation && !suppressAntiCheat) {
            recordAntiCheatViolation('Bạn vừa thoát khỏi chế độ Toàn màn hình khi đang làm bài thi.');
        }
    }
    document.addEventListener('fullscreenchange', handleFullscreenChange);
    document.addEventListener('webkitfullscreenchange', handleFullscreenChange);

    // 5. Chặn chuột phải & các phím tắt gian lận / mở tab / DevTools
    document.addEventListener('contextmenu', function (e) {
        e.preventDefault();
        showMouseLeaveWarning('Chuột phải đã bị vô hiệu hóa trong quá trình làm bài thi.');
    });

    // Khóa rời màn hình thi: chặn đóng tab / tải lại trang nhầm
    window.addEventListener('beforeunload', function (e) {
        if (isIntentionalNavigation) {
            return;
        }
        e.preventDefault();
        e.returnValue = '';
    });

    // Khóa nút Back của trình duyệt: mở hộp thoại xác nhận thay vì thoát khỏi phòng thi
    try {
        window.history.pushState({ examLocked: true }, '', window.location.href);
        window.addEventListener('popstate', function () {
            if (isIntentionalNavigation) {
                return;
            }
            window.history.pushState({ examLocked: true }, '', window.location.href);
            exitConfirmModal.hidden = false;
        });
    } catch (e) {}

    // Chặn phím tắt điều hướng & phím tắt gian lận
    document.addEventListener('keydown', function (e) {
        const key = (e.key || '').toLowerCase();
        const tag = (e.target && e.target.tagName) ? e.target.tagName.toUpperCase() : '';
        const isTypingField = (tag === 'TEXTAREA' || tag === 'INPUT');

        if (e.altKey && (e.key === 'ArrowLeft' || e.key === 'ArrowRight')) {
            e.preventDefault();
            exitConfirmModal.hidden = false;
            return;
        }

        if (
            e.key === 'F12' ||
            (e.ctrlKey && e.shiftKey && ['i', 'j', 'c'].includes(key)) ||
            (e.ctrlKey && ['u', 't', 'n'].includes(key)) ||
            (!isTypingField && e.ctrlKey && ['c', 'v', 'x'].includes(key))
        ) {
            e.preventDefault();
            showMouseLeaveWarning('Phím tắt này đã bị khóa trong chế độ thi chống gian lận.');
        }
    });

    let isSubmittingExamRequest = false;

    async function postExamFormSafely(formEl, triggerBtn, actionLabel) {
        if (!formEl || isSubmittingExamRequest) return;

        // Luôn lưu nháp xuống localStorage trước khi gửi để bảo toàn 100% đáp án khi rớt mạng hoặc hết phiên
        saveDraftToLocalStorage();

        if (navigator.onLine === false) {
            submitConfirmModal.hidden = true;
            exitConfirmModal.hidden = true;
            showNetworkBanner(
                'Không thể ' + actionLabel + ' vì đang mất kết nối mạng (Offline). Toàn bộ đáp án đã được lưu nháp an toàn trên trình duyệt — hãy giữ nguyên trang và thử lại khi có mạng.',
                false
            );
            return;
        }

        isSubmittingExamRequest = true;
        const oldBtnText = triggerBtn ? triggerBtn.textContent : '';
        if (triggerBtn) {
            triggerBtn.disabled = true;
            triggerBtn.textContent = '⏳ Đang gửi...';
        }

        const sendPost = async function () {
            const formData = new FormData(formEl);
            formData.set('_token', examCsrfToken);
            return fetch(formEl.action, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': examCsrfToken
                },
                body: formData
            });
        };

        try {
            let res = await sendPost();

            // Tự động làm mới CSRF token và gửi lại 1 lần nếu gặp HTTP 419 Page Expired (US07_65)
            if (res.status === 419) {
                const freshToken = await refreshExamCsrfToken();
                if (freshToken) {
                    res = await sendPost();
                }
            }

            const data = await res.json().catch(function () { return {}; });

            if (res.status === 419 || res.status === 401) {
                isSubmittingExamRequest = false;
                if (triggerBtn) {
                    triggerBtn.disabled = false;
                    triggerBtn.textContent = oldBtnText;
                }
                submitConfirmModal.hidden = true;
                exitConfirmModal.hidden = true;
                showNetworkBanner(
                    'Phiên làm việc (CSRF/Session) đã hết hạn nhưng toàn bộ đáp án đã được lưu nháp an toàn trong localStorage. Hãy tải lại trang hoặc đăng nhập lại ở tab khác rồi bấm ' + actionLabel + ' lại mà không lo mất bài!',
                    false
                );
                return;
            }

            if (res.status === 422 && data && data.code === 'EXAM_TIME_EXPIRED') {
                clearDraftFromLocalStorage();
                isSubmittingExamRequest = false;
                if (triggerBtn) {
                    triggerBtn.disabled = false;
                    triggerBtn.textContent = oldBtnText;
                }
                submitConfirmModal.hidden = true;
                exitConfirmModal.hidden = true;
                showNetworkBanner(data.message || 'Bài thi đã vượt quá thời gian cho phép (vi phạm quá giờ).', false);
                return;
            }

            if (!res.ok) {
                throw new Error('HTTP ' + res.status);
            }

            clearDraftFromLocalStorage();
            allowExamNavigation();
            window.location.href = data.redirect || examListUrl;
        } catch (err) {
            isSubmittingExamRequest = false;
            if (triggerBtn) {
                triggerBtn.disabled = false;
                triggerBtn.textContent = oldBtnText;
            }
            submitConfirmModal.hidden = true;
            exitConfirmModal.hidden = true;
            showNetworkBanner(
                'Lỗi kết nối mạng khi ' + actionLabel + '. Đáp án của bạn vẫn được giữ nguyên trên màn hình và lưu nháp localStorage — vui lòng kiểm tra mạng và bấm lại!',
                false
            );
            console.error('Exam form network submit failed:', err);
        }
    }

    function submitForm() {
        const form = document.getElementById('realSubmitForm');
        const container = document.getElementById('formHiddenInputs');
        container.innerHTML = '';

        Object.keys(userAnswers).forEach(function (qId) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'answers[' + qId + ']';
            input.value = userAnswers[qId];
            container.appendChild(input);
        });

        Object.keys(speakingMetaByQuestion).forEach(function (qId) {
            const metaInput = document.createElement('input');
            metaInput.type = 'hidden';
            metaInput.name = 'speaking_meta[' + qId + ']';
            metaInput.value = JSON.stringify(speakingMetaByQuestion[qId]);
            container.appendChild(metaInput);
        });

        postExamFormSafely(form, btnConfirmSubmit, 'nộp bài');
    }

    // 12. Thoát bài thi
    btnExit.addEventListener('click', function () {
        exitConfirmModal.hidden = false;
    });

    const legacyExitBtn = document.getElementById('exitBtn');
    if (legacyExitBtn) {
        legacyExitBtn.addEventListener('click', function () {
            exitConfirmModal.hidden = false;
        });
    }

    btnCancelExit.addEventListener('click', function () {
        exitConfirmModal.hidden = true;
    });

    const btnDiscardExit = document.getElementById('btnDiscardExit');
    if (btnDiscardExit) {
        btnDiscardExit.addEventListener('click', function () {
            exitExamDiscardImmediately();
        });
    }

    const btnSaveExit = document.getElementById('btnSaveExit');
    if (btnSaveExit) {
        btnSaveExit.addEventListener('click', function () {
            if (currentAttemptId <= 0) {
                allowExamNavigation();
                window.location.href = examListUrl;
                return;
            }
            const form = document.getElementById('saveAndExitForm');
            const container = document.getElementById('saveExitHiddenInputs');
            container.innerHTML = '';

            Object.keys(userAnswers).forEach(function (qId) {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'answers[' + qId + ']';
                input.value = userAnswers[qId];
                container.appendChild(input);
            });

            postExamFormSafely(form, btnSaveExit, 'lưu và thoát');
        });
    }

    // Khởi động
    renderCurrentCluster();
})();
</script>
</body>
</html>
