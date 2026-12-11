@extends('layouts.admin', ['active' => 'ngan-hang-cau-hoi'])

@section('title', 'Kiểm tra và lưu câu hỏi | StudyPrep')

@section('top_breadcrumb')
    <span>Hệ thống</span>
    <span class="crumb-arrow">></span>
    <a href="{{ route('admin.questions.index') }}" style="color: inherit; text-decoration: none;">Ngân hàng câu hỏi</a>
    <span class="crumb-arrow">></span>
    <a href="{{ route('admin.questions.bulk-import') }}" style="color: inherit; text-decoration: none;">Nhập hàng loạt</a>
    <span class="crumb-arrow">></span>
    <span style="color: var(--admin-primary); font-weight: 600;">Kiểm tra và lưu câu hỏi</span>
@endsection

@section('content')
@php
    $sets = $staging['sets'] ?? [];
    $summary = $staging['summary'] ?? ['total_questions' => 0, 'valid_questions' => 0, 'error_questions' => 0, 'image_count' => 0, 'transcript_count' => 0];
    $partCodesInBatch = collect($sets)->pluck('part')->unique()->values()->all();
    $hasTtsTranscripts = (int) ($summary['transcript_count'] ?? 0) > 0;
    $initialImageUrls = [];
    foreach ($sets as $s) {
        $sMedia = trim((string) ($s['media_url'] ?? ''));
        if ($sMedia !== '') {
            $initialImageUrls[$sMedia] = true;
        }
        foreach ($s['questions'] ?? [] as $q) {
            $qMedia = trim((string) ($q['media_url'] ?? ''));
            if ($qMedia !== '') {
                $initialImageUrls[$qMedia] = true;
            }
        }
    }
    $initialImageCount = count($initialImageUrls);
@endphp

<style>
    .srev-sticky-bar { position: sticky; top: 10px; z-index: 40; background: #ffffff; border: 1.5px solid #cbd5e1; border-radius: 14px; padding: 12px 18px; margin-bottom: 18px; box-shadow: 0 8px 22px rgba(15, 23, 42, 0.08); }
    .srev-stat-pill { display: inline-flex; align-items: center; padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: 700; border: 1px solid #e2e8f0; background: #f8fafc; color: #334155; white-space: nowrap; }
    .srev-stat-valid { background: #ecfdf5; color: #047857; border-color: #a7f3d0; }
    .srev-stat-error { background: #fef2f2; color: #b91c1c; border-color: #fecaca; }
    .srev-filter-btn { padding: 5px 11px; border-radius: 8px; border: 1px solid #cbd5e1; background: #ffffff; color: #334155; font-size: 12px; font-weight: 700; cursor: pointer; white-space: nowrap; }
    .srev-filter-btn.active { background: #4338ca; color: #ffffff; border-color: #4338ca; }
    .srev-set-card { background: #ffffff; border: 1.5px solid #e2e8f0; border-radius: 14px; overflow: hidden; margin-bottom: 16px; box-shadow: 0 2px 6px rgba(15, 23, 42, 0.03); content-visibility: auto; contain-intrinsic-size: 280px; }
    .srev-set-card.has-error { border-color: #ef4444; box-shadow: 0 4px 12px rgba(239, 68, 68, 0.10); }
    .srev-set-head { padding: 10px 16px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; }
    .srev-split-grid { display: grid; grid-template-columns: 40% 60%; }
    @media (max-width: 1024px) { .srev-split-grid { grid-template-columns: 1fr; } }
    .srev-col-left { padding: 14px 16px; background: #f8fafc; border-right: 1px solid #e2e8f0; }
    .srev-col-right { padding: 14px 16px; background: #ffffff; }
    .srev-raw-box { background: #f1f5f9; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12.5px; line-height: 1.55; color: #1e293b; white-space: pre-wrap; max-height: 360px; overflow-y: auto; }
    .srev-field-label { display: block; font-size: 11.5px; font-weight: 700; color: #475569; margin-bottom: 4px; text-transform: uppercase; letter-spacing: 0.3px; }
    .srev-input { width: 100%; padding: 7px 10px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 13px; color: #0f172a; background: #fff; }
    .srev-input.is-invalid { border-color: #ef4444; background: #fef2f2; }
    .srev-q-box { border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px; margin-top: 10px; background: #fcfcfd; }
    .srev-q-box.has-error { border-color: #ef4444; background: #fffafa; }
    .srev-err-badge { display: inline-flex; align-items: center; gap: 4px; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 700; background: #fee2e2; color: #b91c1c; border: 1px solid #fecaca; }
    .srev-field-err { font-size: 11.5px; font-weight: 700; color: #b91c1c; margin-top: 4px; }
    .srev-field-err.srev-is-hidden { display: none; }
    .srev-xml-pre { background: #0f172a; color: #e2e8f0; padding: 12px; border-radius: 10px; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12px; line-height: 1.5; white-space: pre-wrap; max-height: 420px; overflow-y: auto; }
    .srev-table-preview table { width: 100%; border-collapse: collapse; background: #fff; }
    .srev-table-preview th, .srev-table-preview td { border: 1px solid #cbd5e1; padding: 5px 8px; text-align: left; }
    .srev-table-preview th { background: #f1f5f9; font-weight: 700; }
    .srev-split-grid.is-collapsed { display: none; }
    .srev-opt-pill.is-correct { border-color: #10b981; background: #ecfdf5; }
    .srev-is-hidden { display: none !important; }
    .srev-part-empty-label { font-size: 11.5px; color: #64748b; font-weight: 600; }
    .srev-part-empty-label.is-part1 { color: #b91c1c; }
    .srev-review-layout { display: grid; grid-template-columns: minmax(0, 1fr) 220px; gap: 14px; align-items: start; }
    .srev-review-main { min-width: 0; }
    .srev-question-nav { position: sticky; top: 150px; max-height: calc(100vh - 170px); overflow-y: auto; padding: 12px; border: 1px solid #cbd5e1; border-radius: 12px; background: #fff; box-shadow: 0 6px 20px rgba(15, 23, 42, .08); }
    .srev-question-nav.is-hidden { display: none; }
    .srev-question-nav-head { position: sticky; top: -12px; z-index: 2; display: flex; justify-content: space-between; gap: 6px; align-items: start; padding: 2px 0 10px; background: #fff; }
    .srev-question-nav-search { width: 100%; padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 12px; }
    .srev-question-nav-group { padding-top: 8px; margin-top: 8px; border-top: 1px solid #e2e8f0; }
    .srev-question-nav-title { margin-bottom: 6px; font-size: 10.5px; font-weight: 800; color: #475569; }
    .srev-question-nav-grid { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 5px; }
    .srev-question-nav-cell { min-width: 0; aspect-ratio: 1; padding: 0; border: 1px solid #86efac; border-radius: 6px; background: #dcfce7; color: #166534; font-size: 11px; font-weight: 800; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; }
    .srev-question-nav-cell[data-nav-status="warning"] { border-color: #f59e0b; background: #fef3c7; color: #92400e; }
    .srev-question-nav-cell[data-nav-status="error"] { border-color: #ef4444; background: #fee2e2; color: #b91c1c; }
    .srev-question-nav-cell.is-selected { box-shadow: 0 0 0 2.5px #0F62FE; font-weight: 900; }
    .srev-question-nav-legend { padding-top: 8px; margin-top: 8px; border-top: 1px solid #e2e8f0; color: #64748b; font-size: 10px; line-height: 1.5; }
    .srev-explanation-warning { display: inline-flex; align-items: center; padding: 2px 7px; border: 1px solid #f59e0b; border-radius: 999px; background: #fef3c7; color: #92400e; font-size: 10.5px; font-weight: 700; }
    .srev-q-box.is-nav-selected { outline: 3px solid #0F62FE; outline-offset: 2px; }
    @media (max-width: 1100px) {
        .srev-review-layout { grid-template-columns: 1fr; }
        .srev-question-nav { position: relative; top: auto; max-height: 340px; order: -1; }
    }
</style>

<div class="qbank-page">
    <form method="POST" action="{{ route('admin.questions.import.commit', ['batchId' => $batchId]) }}" id="stagingCommitForm" enctype="multipart/form-data" data-asset-base="{{ rtrim(asset(''), '/') }}" data-tts-url="{{ url('/api/admin/questions/generate-tts') }}" data-upload-image-url="{{ route('admin.questions.import.upload-image', ['batchId' => $batchId]) }}">
        @csrf
        <input type="hidden" name="payload_json" id="commit-payload-json" value="">

        {{-- 1. STICKY HEADER GỌN 1 HÀNG ĐIỀU KHIỂN CHÍNH --}}
        <div class="srev-sticky-bar">
            <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px;">
                <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 8px;">
                    <span style="font-size: 14.5px; font-weight: 800; color: #0f172a;" title="Batch #{{ $batchId }}">
                        {{ $staging['file_name'] }}
                    </span>
                    <span class="srev-stat-pill" id="srev-stat-total">Tổng: {{ $summary['total_questions'] }}</span>
                    <span class="srev-stat-pill srev-stat-valid" id="srev-stat-valid">Hợp lệ: {{ $summary['valid_questions'] }}</span>
                    <span class="srev-stat-pill srev-stat-error" id="srev-stat-error">Lỗi: {{ $summary['error_questions'] }}</span>
                    <span class="srev-stat-pill" id="srev-stat-images" style="background: #f0f9ff; color: #0369a1; border-color: #bae6fd;">Có ảnh: {{ $initialImageCount }}</span>
                    <span class="srev-stat-pill" id="srev-stat-transcripts" style="background: #f5f3ff; color: #6d28d9; border-color: #ddd6fe;">Có lời thoại: {{ $summary['transcript_count'] }}</span>
                </div>

                <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 6px;">
                    <button type="button" class="srev-filter-btn active" onclick="filterStagingSets('all', this)">Tất cả</button>
                    <button type="button" class="srev-filter-btn" onclick="filterStagingSets('error', this)">Câu bị lỗi</button>
                    <button type="button" class="srev-filter-btn" id="srev-toggle-all-btn" onclick="toggleAllValidSets(this)">Mở rộng tất cả</button>
                    <select id="partFilterSelect" class="srev-input" style="width: auto; padding: 5px 9px; font-size: 12px; font-weight: 700;" onchange="filterStagingByPart(this.value)">
                        <option value="ALL">Tất cả Part</option>
                        @foreach ($partCodesInBatch as $pCode)
                            <option value="{{ $pCode }}">{{ $pCode }}</option>
                        @endforeach
                    </select>
                    <a href="{{ route('admin.questions.bulk-import') }}" class="btn-admin-action" style="text-decoration: none; padding: 6px 12px; font-size: 12.5px; color: #1E293B; border-color: #CBD5E1; background: #FFFFFF; font-weight: 700;">
                        &larr; Quay lại
                    </a>
                    <a href="{{ route('admin.questions.import.xml', ['batchId' => $batchId]) }}" class="btn-admin-action" style="text-decoration: none; padding: 6px 12px; font-size: 12.5px; color: #0F62FE; border-color: #93C5FD; background: #EFF6FF; font-weight: 700;">
                        Tải gói dữ liệu
                    </a>
                    <button type="submit" class="btn-admin-primary" style="background: #0F62FE; border-color: #0F62FE; font-size: 13px; padding: 7px 14px;">
                        Lưu câu hỏi
                    </button>
                </div>
            </div>

            {{-- Tùy chọn phụ gọn nhẹ (ẩn checkbox TTS nếu file không có Transcript Listening/Speaking) --}}
            <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; margin-top: 8px; padding-top: 8px; border-top: 1px dashed #e2e8f0; font-size: 12.5px;">
                <div>
                    <span style="color: #64748b; font-weight: 600;">
                        <a href="{{ route('admin.questions.bulk-import') }}" style="color: #0F62FE; text-decoration: none; font-weight: 700;">&larr; Chọn tệp khác</a>
                        &bull; Ảnh trích xuất: {{ $summary['image_count'] }}
                    </span>
                </div>

                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                    <select name="publish_status" class="srev-input" style="width: auto; padding: 4px 8px; font-size: 12px; font-weight: 700;">
                        <option value="ACTIVE" {{ ($staging['publish_status'] ?? 'ACTIVE') === 'ACTIVE' ? 'selected' : '' }}>Công khai</option>
                        <option value="DRAFT" {{ ($staging['publish_status'] ?? 'ACTIVE') === 'DRAFT' ? 'selected' : '' }}>Bản nháp</option>
                    </select>

                    <select name="target_test_id" id="srev-target-test-id" class="srev-input" style="width: auto; max-width: 240px; padding: 4px 8px; font-size: 12px; font-weight: 700;">
                        <option value="">-- Chỉ lưu vào ngân hàng câu hỏi --</option>
                        @foreach ($availableTests as $testOption)
                            <option value="{{ $testOption->test_form_id }}" {{ (int) ($staging['target_test_id'] ?? 0) === (int) $testOption->test_form_id ? 'selected' : '' }}>
                                [{{ str_replace(['—', '–'], '-', $testOption->test_code) }}] {{ $testOption->title }}
                            </option>
                        @endforeach
                    </select>

                    <select name="target_attach_mode" id="srev-target-attach-mode" class="srev-input" style="width: auto; max-width: 210px; padding: 4px 8px; font-size: 12px; font-weight: 700; {{ empty($staging['target_test_id']) ? 'display: none;' : '' }}">
                        <option value="replace_parts" selected>Thay câu cũ cùng Part</option>
                        <option value="replace_all">Thay toàn bộ câu của đề</option>
                        <option value="append">Chỉ gắn thêm vào chỗ trống</option>
                    </select>
                </div>
            </div>
            <script>
                (function () {
                    const testSelect = document.getElementById('srev-target-test-id');
                    const modeSelect = document.getElementById('srev-target-attach-mode');
                    if (testSelect && modeSelect) {
                        const syncModeVisibility = () => {
                            modeSelect.style.display = testSelect.value ? '' : 'none';
                        };
                        testSelect.addEventListener('change', syncModeVisibility);
                        syncModeVisibility();
                    }
                })();
            </script>

            {{-- Thanh số lượng theo Part --}}
            <div id="srev-part-quota-bar" style="display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin-top: 8px; padding-top: 8px; border-top: 1px dashed #e2e8f0; font-size: 11.5px;">
                <span style="font-weight: 700; color: #475569;">Số lượng theo Part:</span>
                <span id="srev-part-quota-pills" style="display: inline-flex; flex-wrap: wrap; gap: 6px;"></span>
            </div>
        </div>

        {{-- 2. KHUNG ĐỐI CHIẾU 2 CỘT (40% TRÁI / 60% PHẢI) --}}
        <div class="srev-review-layout">
        <main class="srev-review-main">
        @if (isset($errors) && $errors->any())
            <div style="background: #fef2f2; border: 1.5px solid #fecaca; color: #b91c1c; padding: 12px 16px; border-radius: 12px; margin-bottom: 14px; font-size: 13px;">
                <strong>Không thể lưu vào Ngân hàng đề:</strong>
                <ul style="margin: 6px 0 0 18px; padding: 0;">
                    @foreach ($errors->all() as $errMsg)
                        <li>{{ $errMsg }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        @if (! empty($staging['validation_errors']))
            <div style="background: #fffbeb; border: 1.5px solid #fcd34d; color: #92400e; padding: 12px 16px; border-radius: 12px; margin-bottom: 14px; font-size: 13px;">
                <strong>Cảnh báo kiểm tra cấu trúc đề TOEIC:</strong>
                <ul style="margin: 6px 0 0 18px; padding: 0;">
                    @foreach ($staging['validation_errors'] as $vErr)
                        <li>{{ $vErr }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        @php
            $partDirections = $staging['part_directions'] ?? [];
            $renderedDirectionsParts = [];
            $validSetCount = 0;
        @endphp
        @foreach ($sets as $sIdx => $set)
            @php
                $setHasError = ! empty($set['errors']);
                if (! $setHasError) {
                    $validSetCount++;
                }
                $isCollapsedByDefault = ! $setHasError && $validSetCount > 5;
                $partCode = $set['part'] ?? 'PART5';
                $showStimulus = in_array($partCode, ['PART3', 'PART4', 'PART6', 'PART7'], true) || ! empty($set['stimulus']);
                $showTranscript = in_array($partCode, ['PART1', 'PART2', 'PART3', 'PART4', 'SPK_T3', 'SPK_T4'], true);
                $showPartDirectionsBanner = ! in_array($partCode, $renderedDirectionsParts, true)
                    && (in_array($partCode, ['PART1', 'PART2', 'PART3', 'PART4'], true) || ! empty($partDirections[$partCode]));
                if ($showPartDirectionsBanner) {
                    $renderedDirectionsParts[] = $partCode;
                }
            @endphp
            @if ($showPartDirectionsBanner)
                <div style="background: #f0f9ff; border: 1.5px solid #bae6fd; border-radius: 12px; padding: 12px 16px; margin-bottom: 12px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 6px; flex-wrap: wrap;">
                        <strong style="font-size: 13px; color: #0369a1;">Hướng dẫn {{ str_replace('PART', 'Part ', $partCode) }}</strong>
                        @if (in_array($partCode, ['PART1', 'PART2', 'PART3', 'PART4'], true))
                            <button type="button" class="btn-admin-action" style="padding: 3px 10px; font-size: 11.5px; color: #0369a1; border-color: #7dd3fc; background: #fff; font-weight: 700;" onclick="previewPartDirectionsTts('{{ $partCode }}')">
                                Nghe hướng dẫn
                            </button>
                        @endif
                    </div>
                    <textarea name="part_directions[{{ $partCode }}]" id="part-directions-{{ $partCode }}" rows="2" class="srev-input" style="background: #fff; font-size: 12.5px;">{{ $partDirections[$partCode] ?? '' }}</textarea>
                    <div id="part-directions-audio-wrap-{{ $partCode }}" style="margin-top: 6px; display: none;">
                        <audio id="part-directions-audio-{{ $partCode }}" controls style="height: 30px; width: 100%;"></audio>
                    </div>
                </div>
            @endif
            <div class="srev-set-card review-set-card {{ $setHasError ? 'has-error' : '' }}" data-part="{{ $partCode }}" data-has-error="{{ $setHasError ? '1' : '0' }}" data-collapsed="{{ $isCollapsedByDefault ? '1' : '0' }}" id="srev-set-{{ $sIdx }}">
                <div class="srev-set-head">
                    <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                        <span class="q-part-pill">{{ $partCode }}</span>
                        <strong style="font-size: 13.5px; color: #0f172a;">Cụm #{{ $sIdx + 1 }}: {{ $set['title'] ?? $partCode }}</strong>
                        <span class="srev-set-q-count" style="font-size: 12px; color: #64748b;">({{ count($set['questions'] ?? []) }} câu)</span>
                        <span class="srev-valid-badge {{ $setHasError ? 'srev-is-hidden' : '' }}" style="display: inline-flex; align-items: center; gap: 4px; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 700; background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0;">Hợp lệ</span>
                        <span class="srev-err-badge srev-set-group-err srev-is-hidden"></span>
                    </div>

                    <div style="display: inline-flex; gap: 4px; align-items: center;">
                        <button type="button" class="srev-filter-btn srev-collapse-btn" style="padding: 3px 9px; font-size: 11.5px; color: #1e293b; border-color: #cbd5e1; background: #ffffff;" data-sidx="{{ $sIdx }}" onclick="toggleSetCollapse(Number(this.dataset.sidx), this)">
                            {{ $isCollapsedByDefault ? 'Mở rộng để sửa' : 'Thu gọn' }}
                        </button>
                        <button type="button" class="srev-filter-btn" style="padding: 3px 9px; font-size: 11.5px; color: #0f766e; border-color: #99f6e4; background: #f0fdfa; display: inline-flex; align-items: center; gap: 4px;" data-sidx="{{ $sIdx }}" onclick="previewStagingQuestion(Number(this.dataset.sidx), 0)" title="Xem trước cụm câu hỏi theo giao diện phòng thi">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                <circle cx="12" cy="12" r="3"></circle>
                            </svg>
                            <span>Xem trước</span>
                        </button>
                        <button type="button" class="srev-filter-btn active" style="padding: 3px 9px; font-size: 11.5px;" data-sidx="{{ $sIdx }}" onclick="toggleSetViewMode(Number(this.dataset.sidx), 'form', this)">Chỉnh sửa</button>
                        <button type="button" class="srev-filter-btn" style="padding: 3px 9px; font-size: 11.5px;" data-sidx="{{ $sIdx }}" onclick="toggleSetViewMode(Number(this.dataset.sidx), 'xml', this)">Xem dữ liệu</button>
                        <button type="button" class="srev-filter-btn" style="padding: 3px 9px; font-size: 11.5px; color: #b91c1c; border-color: #fecaca; background: #fef2f2; display: inline-flex; align-items: center; gap: 4px;" data-sidx="{{ $sIdx }}" onclick="removeStagingSet(Number(this.dataset.sidx))" title="Xóa toàn bộ cụm câu hỏi này">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="3 6 5 6 21 6"></polyline>
                                <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"></path>
                                <path d="M10 11v6"></path>
                                <path d="M14 11v6"></path>
                                <path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"></path>
                            </svg>
                            <span>Xóa cụm</span>
                        </button>
                    </div>
                </div>

                <div class="srev-split-grid {{ $isCollapsedByDefault ? 'is-collapsed' : '' }}" id="srev-split-grid-{{ $sIdx }}">
                    {{-- CỘT TRÁI (40%): NỘI DUNG GỐC --}}
                    <div class="srev-col-left">
                        <div class="srev-field-label" style="margin-bottom: 6px;">Nội dung gốc</div>
                        @if (! empty($set['raw_images']))
                            <div style="display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 8px;">
                                @foreach ($set['raw_images'] as $rawImg)
                                    <img src="{{ asset(ltrim($rawImg, '/')) }}" loading="lazy" alt="Ảnh gốc" style="max-width: 100%; width: auto; height: auto; max-height: 180px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; object-fit: contain;">
                                @endforeach
                            </div>
                        @endif
                        <div class="srev-raw-box">{{ $set['raw_source'] ?? '(Không có nội dung gốc)' }}</div>
                    </div>

                    {{-- CỘT PHẢI (60%): FORM TRỰC QUAN MẶC ĐỊNH --}}
                    <div class="srev-col-right">
                        <div id="srev-form-pane-{{ $sIdx }}">
                            @if (! empty($set['audit_warnings']))
                                <div class="srev-audit-warnings" style="background: #fffbeb; border: 1px solid #fcd34d; color: #92400e; padding: 8px 12px; border-radius: 8px; margin-bottom: 10px; font-size: 12px;">
                                    <ul style="margin: 0 0 0 16px; padding: 0;">
                                        @foreach ($set['audit_warnings'] as $auditWarn)
                                            <li>{{ $auditWarn }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                            <input type="hidden" name="sets[{{ $sIdx }}][title]" value="{{ $set['title'] ?? '' }}">
                            <input type="hidden" name="sets[{{ $sIdx }}][audio_url]" value="{{ $set['audio_url'] ?? '' }}">

                            {{-- 1. Chọn Part & Hình ảnh cụm (Hỗ trợ Thay ảnh / Upload mới / Kéo thả / Xóa ảnh) --}}
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 10px; align-items: start;">
                                <div>
                                    <label class="srev-field-label">Chọn Part</label>
                                    <select name="sets[{{ $sIdx }}][part]" class="srev-input">
                                        @foreach ($sections as $sec)
                                            <option value="{{ $sec->code }}" {{ strtoupper($sec->code) === strtoupper($partCode) ? 'selected' : '' }}>
                                                {{ $sec->code }} — {{ $sec->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                @php
                                    $hasSetMedia = ! empty($set['media_url']);
                                    $rawSetMediaUrl = trim((string) ($set['media_url'] ?? ''));
                                    $resolvedSetMediaPreview = '';
                                    if ($hasSetMedia) {
                                        if (preg_match('/^https?:\/\//i', $rawSetMediaUrl)) {
                                            $resolvedSetMediaPreview = $rawSetMediaUrl;
                                        } else {
                                            $normRel = ltrim($rawSetMediaUrl, '/');
                                            if (! str_starts_with($normRel, 'storage/')) {
                                                $normRel = 'storage/'.$normRel;
                                            }
                                            $resolvedSetMediaPreview = asset($normRel);
                                        }
                                    }
                                @endphp
                                <div>
                                    <label class="srev-field-label">Hình ảnh cụm</label>
                                    <input type="hidden"
                                           name="sets[{{ $sIdx }}][media_url]"
                                           id="set-media-{{ $sIdx }}"
                                           value="{{ $set['media_url'] ?? '' }}">
                                    <input type="file"
                                           name="set_images[{{ $sIdx }}]"
                                           id="set-image-file-{{ $sIdx }}"
                                           class="srev-set-image-input"
                                           accept=".jpg,.jpeg,.png,.webp,image/*"
                                           style="display: none;"
                                           data-sidx="{{ $sIdx }}"
                                           onchange="handleStagingImageSelected(Number(this.dataset.sidx), this)">

                                    <div id="set-image-dropzone-{{ $sIdx }}"
                                         tabindex="0"
                                         ondragover="event.preventDefault(); this.style.borderColor='#0F62FE'; this.style.background='#EFF6FF';"
                                         ondragleave="this.style.borderColor='#cbd5e1'; this.style.background='#f8fafc';"
                                         data-sidx="{{ $sIdx }}"
                                         onpaste="handleStagingImagePaste(event, Number(this.dataset.sidx))"
                                         ondrop="handleStagingImageDrop(event, Number(this.dataset.sidx), this)"
                                         style="border: 1.5px dashed #cbd5e1; border-radius: 10px; padding: 8px; background: #f8fafc; transition: all 0.15s ease; outline: none;">

                                        <div id="set-image-preview-wrap-{{ $sIdx }}" class="{{ $hasSetMedia ? '' : 'srev-is-hidden' }}">
                                            <img id="set-image-preview-{{ $sIdx }}"
                                                 src="{{ $resolvedSetMediaPreview }}"
                                                 loading="lazy"
                                                 data-blob-url=""
                                                 alt="Ảnh cụm #{{ $sIdx + 1 }}"
                                                 style="width: 100%; max-height: 256px; object-fit: contain; border-radius: 6px; background: #fff; border: 1px solid #e2e8f0; display: block; margin-bottom: 6px;">
                                            <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                                <button type="button"
                                                        class="btn-admin-action"
                                                        style="padding: 4px 10px; font-size: 11.5px; color: #4338ca; border-color: #c7d2fe; background: #eef2ff; font-weight: 700;"
                                                        data-sidx="{{ $sIdx }}"
                                                        onclick="document.getElementById('set-image-file-' + this.dataset.sidx).click()">
                                                    Thay ảnh
                                                </button>
                                                <button type="button"
                                                        class="btn-admin-action"
                                                        style="padding: 4px 10px; font-size: 11.5px; color: #b91c1c; border-color: #fecaca; background: #fef2f2; font-weight: 700;"
                                                        data-sidx="{{ $sIdx }}"
                                                        onclick="removeStagingImage(Number(this.dataset.sidx))">
                                                    Xóa ảnh
                                                </button>
                                            </div>
                                        </div>

                                        <div id="set-image-empty-{{ $sIdx }}" class="{{ $hasSetMedia ? 'srev-is-hidden' : '' }}" style="display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 10px 6px; text-align: center; gap: 6px;">
                                            <span class="srev-part-empty-label {{ $partCode === 'PART1' ? 'is-part1' : '' }}">
                                                {{ $partCode === 'PART1' ? 'Chưa có ảnh' : 'Chưa có ảnh (tùy chọn)' }}
                                            </span>
                                            <button type="button"
                                                    class="btn-admin-action"
                                                    style="padding: 5px 11px; font-size: 11.5px; color: #0369a1; border-color: #bae6fd; background: #f0f9ff; font-weight: 700;"
                                                    data-sidx="{{ $sIdx }}"
                                                    onclick="document.getElementById('set-image-file-' + this.dataset.sidx).click()">
                                                Tải ảnh lên
                                            </button>
                                            <span style="font-size: 11px; color: #64748b;">Hoặc bấm vào khung này &amp; nhấn <strong>Ctrl + V</strong> để dán ảnh (Win + Shift + S)</span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- 2. Đoạn văn / Ngữ cảnh (Stimulus) - chỉ hiện với Part 3, 4, 6, 7 --}}
                            @if ($showStimulus)
                                @php
                                    $rawStimulusVal = (string) ($set['stimulus'] ?? '');
                                    $hasStimulusVisual = stripos($rawStimulusVal, '<table') !== false || stripos($rawStimulusVal, '<img') !== false;
                                    $safeStimulusTableHtml = '';
                                    if ($hasStimulusVisual) {
                                        $stripped = strip_tags($rawStimulusVal, '<div><img><table><thead><tbody><tfoot><tr><th><td><br><p><strong><em>');
                                        $stripped = (string) preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/iu', '', $stripped);
                                        $safeStimulusTableHtml = (string) preg_replace_callback('/<img\b[^>]*>/iu', static function (array $m): string {
                                            if (preg_match('/\bsrc\s*=\s*(?:"([^"]+)"|\'([^\']+)\')/iu', $m[0], $sm) !== 1) {
                                                return '';
                                            }
                                            $src = trim($sm[1] !== '' ? $sm[1] : ($sm[2] ?? ''));
                                            if (! str_starts_with($src, '/storage/') && ! str_starts_with($src, 'storage/')) {
                                                return '';
                                            }
                                            $normSrc = '/'.ltrim($src, '/');

                                            $assetSrc = asset(ltrim($normSrc, '/'));

                                            return '<img src="'.e($assetSrc).'" class="img-fluid rounded border" style="max-width:100%;height:auto;display:block;margin:6px 0;" alt="Reading passage visual">';
                                        }, $stripped);
                                    }
                                @endphp
                                <div style="margin-bottom: 10px;">
                                    <label class="srev-field-label">Đoạn văn / Ngữ cảnh</label>
                                    <textarea name="sets[{{ $sIdx }}][stimulus]" id="set-stimulus-{{ $sIdx }}" rows="3" class="srev-input">{{ $rawStimulusVal }}</textarea>
                                    <div class="srev-field-err srev-is-hidden" id="set-stimulus-err-{{ $sIdx }}"></div>
                                    @if ($hasStimulusVisual && $safeStimulusTableHtml !== '')
                                        <div class="srev-table-preview" style="margin-top: 8px; padding: 10px; border: 1px solid #cbd5e1; border-radius: 8px; background: #f8fafc; overflow-x: auto; font-size: 12.5px;">
                                            {!! $safeStimulusTableHtml !!}
                                        </div>
                                    @endif
                                </div>
                            @endif

                            {{-- Transcript cho Listening / Speaking --}}
                            @if ($showTranscript)
                                <div style="margin-bottom: 10px;">
                                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px;">
                                        <label class="srev-field-label" style="margin: 0;">Lời thoại</label>
                                        <button type="button" class="btn-admin-action" style="padding: 2px 9px; font-size: 11.5px; color: #0369a1; border-color: #bae6fd; background: #f0f9ff; font-weight: 700;" data-sidx="{{ $sIdx }}" data-part="{{ $partCode }}" onclick="previewStagingTts(Number(this.dataset.sidx), this.dataset.part)">
                                            Nghe thử
                                        </button>
                                    </div>
                                    <textarea name="sets[{{ $sIdx }}][transcript]" id="set-transcript-{{ $sIdx }}" rows="2" class="srev-input {{ (in_array($partCode, ['PART1', 'PART2', 'PART3', 'PART4'], true) && empty($set['audio_url']) && empty($set['transcript'])) ? 'is-invalid' : '' }}">{{ $set['transcript'] ?? '' }}</textarea>
                                    <div class="srev-field-err {{ (in_array($partCode, ['PART1', 'PART2', 'PART3', 'PART4'], true) && empty($set['audio_url']) && empty($set['transcript'])) ? '' : 'srev-is-hidden' }}" id="set-transcript-err-{{ $sIdx }}">Chưa có âm thanh hoặc lời thoại.</div>
                                    <div id="tts-preview-wrap-{{ $sIdx }}" style="margin-top: 6px; display: none;">
                                        <audio id="tts-preview-audio-{{ $sIdx }}" controls style="height: 30px; width: 100%;"></audio>
                                    </div>
                                </div>
                            @endif

                            {{-- 3. Danh sách từng câu hỏi con --}}
                            @foreach ($set['questions'] ?? [] as $qIdx => $q)
                                @php
                                    $qErrors = $q['errors'] ?? [];
                                    $isProductive = in_array($partCode, ['SPK_T1', 'SPK_T2', 'SPK_T3', 'SPK_T4', 'SPK_T5', 'WRITING_T1', 'WRITING_T2', 'WRITING_T3'], true);
                                @endphp
                                <div class="srev-q-box {{ ! empty($qErrors) ? 'has-error' : '' }}" id="srev-question-{{ $sIdx }}-{{ $qIdx }}" data-sidx="{{ $sIdx }}" data-qidx="{{ $qIdx }}" data-seq="{{ $q['seq'] ?? ($qIdx + 1) }}">
                                    @php
                                        $qSeqVal = (int) ($q['seq'] ?? ($qIdx + 1));
                                        $qSourceSeq = array_key_exists('source_seq', $q) ? $q['source_seq'] : $qSeqVal;
                                        $qSuggestedSeq = isset($q['suggested_seq']) && (int) $q['suggested_seq'] > 0 ? (int) $q['suggested_seq'] : null;
                                    @endphp
                                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px; gap: 6px; flex-wrap: wrap;">
                                        <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                                            <label style="font-size: 13px; font-weight: 800; color: #4338ca; display: inline-flex; align-items: center; gap: 4px; margin: 0;">
                                                <span>Câu #</span>
                                                <input type="number"
                                                       min="1"
                                                       max="250"
                                                       name="sets[{{ $sIdx }}][questions][{{ $qIdx }}][seq]"
                                                       value="{{ $qSeqVal }}"
                                                       class="srev-input srev-seq-input"
                                                       aria-label="Số thứ tự câu hỏi"
                                                       style="width: 64px; padding: 2px 6px; font-size: 12.5px; font-weight: 800; color: #4338ca;"
                                                       oninput="recalculateReviewStats()"
                                                       onchange="recalculateReviewStats()">
                                            </label>
                                            @if ($qSourceSeq === null)
                                                <span style="font-size: 11px; color: #64748b; background: #f1f5f9; padding: 1px 6px; border-radius: 6px;">Gốc: Không đánh số</span>
                                            @elseif ((int) $qSourceSeq !== $qSeqVal)
                                                <span style="font-size: 11px; color: #64748b; background: #f1f5f9; padding: 1px 6px; border-radius: 6px;">Gốc: #{{ (int) $qSourceSeq }}</span>
                                            @endif
                                            @if ($qSuggestedSeq !== null && $qSuggestedSeq !== $qSeqVal)
                                                <button type="button"
                                                        class="btn-admin-action srev-suggest-seq-btn"
                                                        data-suggested="{{ $qSuggestedSeq }}"
                                                        onclick="applySuggestedSeq(this)"
                                                        style="padding: 2px 7px; font-size: 11px; color: #0369a1; border-color: #bae6fd; background: #f0f9ff; font-weight: 700;"
                                                        title="Áp dụng số thứ tự đề xuất theo ngữ cảnh">
                                                    Đề xuất: #{{ $qSuggestedSeq }}
                                                </button>
                                            @endif
                                            <span class="srev-explanation-warning srev-seq-dup-warn srev-is-hidden">Trùng số thứ tự</span>
                                            <span class="srev-explanation-warning srev-exp-warn {{ ! empty($q['correct']) && trim((string) ($q['explanation'] ?? '')) === '' ? '' : 'srev-is-hidden' }}">Chưa có giải thích.</span>
                                        </div>
                                        <div style="display: inline-flex; align-items: center; gap: 4px;">
                                            <button type="button" class="btn-admin-action" style="padding: 3px 8px; font-size: 11.5px; color: #0f766e; border-color: #99f6e4; background: #f0fdfa; font-weight: 700; display: inline-flex; align-items: center; gap: 4px;" data-sidx="{{ $sIdx }}" data-qidx="{{ $qIdx }}" onclick="previewStagingQuestion(Number(this.dataset.sidx), Number(this.dataset.qidx))" title="Xem trước câu hỏi này theo giao diện phòng thi">
                                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                    <circle cx="12" cy="12" r="3"></circle>
                                                </svg>
                                                <span>Xem trước</span>
                                            </button>
                                            <button type="button" class="btn-admin-action" style="padding: 3px 8px; font-size: 11.5px; color: #b91c1c; border-color: #fecaca; background: #fef2f2; font-weight: 700; display: inline-flex; align-items: center; gap: 4px;" data-sidx="{{ $sIdx }}" onclick="removeStagingQuestion(this, Number(this.dataset.sidx))" title="Xóa câu hỏi này khỏi cụm">
                                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                    <polyline points="3 6 5 6 21 6"></polyline>
                                                    <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"></path>
                                                    <path d="M10 11v6"></path>
                                                    <path d="M14 11v6"></path>
                                                </svg>
                                                <span>Xóa câu</span>
                                            </button>
                                        </div>
                                    </div>

                                    <input type="hidden" name="sets[{{ $sIdx }}][questions][{{ $qIdx }}][internal_id]" value="{{ $q['internal_id'] ?? ('q_'.$sIdx.'_'.$qIdx) }}">
                                    <input type="hidden" name="sets[{{ $sIdx }}][questions][{{ $qIdx }}][source_seq]" value="{{ $q['source_seq'] ?? '' }}">
                                    <input type="hidden" name="sets[{{ $sIdx }}][questions][{{ $qIdx }}][difficulty]" value="{{ $q['difficulty'] ?? 'UNSET' }}">
                                    <input type="hidden" name="sets[{{ $sIdx }}][questions][{{ $qIdx }}][media_url]" value="{{ $q['media_url'] ?? '' }}">

                                    <div style="margin-bottom: 8px;">
                                        <label class="srev-field-label">Nội dung câu hỏi</label>
                                        <textarea name="sets[{{ $sIdx }}][questions][{{ $qIdx }}][content]" rows="2" class="srev-input {{ (empty(trim((string) ($q['content'] ?? ''))) && ! ($partCode === 'PART6' && ! empty(trim((string) ($set['stimulus'] ?? '')))) && ! in_array($partCode, ['PART1', 'PART2'], true)) ? 'is-invalid' : '' }}">{{ $q['content'] ?? '' }}</textarea>
                                        <div class="srev-field-err srev-q-content-err srev-is-hidden"></div>
                                    </div>

                                    @if (! $isProductive)
                                        @php
                                            $letters = $partCode === 'PART2' ? ['A', 'B', 'C'] : ['A', 'B', 'C', 'D'];
                                            $opts = $q['options'] ?? [];
                                        @endphp
                                        <div class="srev-options-grid" data-sidx="{{ $sIdx }}" data-qidx="{{ $qIdx }}" style="display: grid; grid-template-columns: 1fr 1fr; gap: 6px; margin-bottom: 6px;">
                                            @foreach ($letters as $letter)
                                                @php $isCorrect = strtoupper((string) ($q['correct'] ?? '')) === $letter; @endphp
                                                <div class="srev-opt-pill {{ $isCorrect ? 'is-correct' : '' }}" data-letter="{{ $letter }}" style="display: flex; align-items: center; gap: 6px; padding: 4px 7px; border-radius: 7px; border: 1px solid #e2e8f0; background: #fff;">
                                                    <input type="radio"
                                                           name="sets[{{ $sIdx }}][questions][{{ $qIdx }}][correct]"
                                                           value="{{ $letter }}"
                                                           {{ $isCorrect ? 'checked' : '' }}
                                                           data-sidx="{{ $sIdx }}"
                                                           onchange="handleCorrectOptionChange(this, Number(this.dataset.sidx))"
                                                           style="cursor: pointer;"
                                                           title="Chọn {{ $letter }} làm đáp án đúng">
                                                    <strong style="font-size: 12px; color: #334155;">({{ $letter }})</strong>
                                                    <input type="text"
                                                           name="sets[{{ $sIdx }}][questions][{{ $qIdx }}][options][{{ $letter }}]"
                                                           value="{{ $opts[$letter] ?? '' }}"
                                                           class="srev-input"
                                                           style="padding: 4px 6px; font-size: 12.5px;">
                                                    @if ($loop->last && count($letters) > 3)
                                                        <button type="button" data-sidx="{{ $sIdx }}" onclick="removeStagingOption(this, Number(this.dataset.sidx))" title="Xóa phương án {{ $letter }}" style="border: none; background: transparent; color: #dc2626; font-weight: 700; cursor: pointer; padding: 0 3px;">&times;</button>
                                                    @endif
                                                </div>
                                            @endforeach
                                        </div>
                                        <div class="srev-field-err srev-q-options-err srev-is-hidden" style="margin-bottom: 6px;"></div>
                                        @if (count($letters) < 4)
                                            <div style="margin-bottom: 8px;">
                                                <button type="button" class="btn-admin-action" style="padding: 2px 8px; font-size: 11px; color: #4338ca; border-color: #c7d2fe; background: #eef2ff;" data-sidx="{{ $sIdx }}" data-qidx="{{ $qIdx }}" onclick="addStagingOption(this, Number(this.dataset.sidx), Number(this.dataset.qidx))">+ Thêm đáp án</button>
                                            </div>
                                        @endif
                                    @endif

                                    <div>
                                        <label class="srev-field-label">Giải thích</label>
                                        <textarea name="sets[{{ $sIdx }}][questions][{{ $qIdx }}][explanation]" rows="2" class="srev-input">{{ $q['explanation'] ?? '' }}</textarea>
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        {{-- Tab xem cấu trúc chuẩn hóa gọn nhẹ --}}
                        <div id="srev-xml-pane-{{ $sIdx }}" style="display: none;">
                            <div class="srev-field-label" style="margin-bottom: 6px;">Cấu trúc chuẩn hóa StudyPrep của cụm #{{ $sIdx + 1 }}</div>
                            <pre class="srev-xml-pre">{{ app(\App\Services\DocxToStandardXmlService::class)->toStandardXml([$set]) }}</pre>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
        </main>

        <aside class="srev-question-nav" id="srev-question-nav" aria-label="Danh sách câu hỏi">
            <div class="srev-question-nav-head">
                <div style="flex: 1; min-width: 0;">
                    <strong style="display: block; margin-bottom: 7px; color: #0f172a; font-size: 13px;">Danh sách câu hỏi</strong>
                    <input type="search" class="srev-question-nav-search" id="srev-question-nav-search" inputmode="numeric" placeholder="Tìm theo số câu" aria-label="Tìm theo số câu">
                </div>
                <button type="button" class="srev-filter-btn" style="padding: 2px 7px;" onclick="toggleQuestionNavigator(false)" aria-label="Ẩn danh sách câu hỏi">×</button>
            </div>
            @php
                $navIndex = 0;
                $navStandaloneTitles = [
                    'PART1' => 'Part 1',
                    'PART2' => 'Part 2',
                    'PART5' => 'Part 5',
                    'SPK_T1' => 'Speaking Task 1',
                    'SPK_T2' => 'Speaking Task 2',
                    'SPK_T5' => 'Speaking Task 5',
                    'WRITING_T1' => 'Writing Task 1',
                    'WRITING_T2' => 'Writing Task 2',
                    'WRITING_T3' => 'Writing Task 3',
                ];
                $navGroups = [];
                foreach ($sets as $navSetIdx => $navSet) {
                    $navPart = strtoupper((string) ($navSet['part'] ?? 'PART5'));
                    $navQuestions = $navSet['questions'] ?? [];
                    if (count($navQuestions) === 0) {
                        continue;
                    }
                    $navGroupCount = count($navQuestions);
                    $navGroupWarning = ($navPart === 'PART6' && $navGroupCount !== 4)
                        || ($navPart === 'PART7' && ($navGroupCount < 2 || $navGroupCount > 5));
                    $navProductive = in_array($navPart, ['SPK_T1', 'SPK_T2', 'SPK_T3', 'SPK_T4', 'SPK_T5', 'WRITING_T1', 'WRITING_T2', 'WRITING_T3'], true);
                    $navHasSetMedia = trim((string) ($navSet['media_url'] ?? '')) !== '';
                    $navHasSetAudioOrTrans = trim((string) ($navSet['audio_url'] ?? '')) !== '' || trim((string) ($navSet['transcript'] ?? '')) !== '';
                    $navHasStimulus = trim((string) ($navSet['stimulus'] ?? '')) !== '' || $navHasSetMedia;
                    $navExpectedLetters = $navPart === 'PART2' ? ['A', 'B', 'C'] : ['A', 'B', 'C', 'D'];
                    $navMissingPart1Img = $navPart === 'PART1' && ! $navHasSetMedia;
                    $navMissingAudio = in_array($navPart, ['PART1', 'PART2', 'PART3', 'PART4'], true) && ! $navHasSetAudioOrTrans;
                    $navMissingStimulus = in_array($navPart, ['PART6', 'PART7'], true) && ! $navHasStimulus;

                    $isStandalone = isset($navStandaloneTitles[$navPart]);
                    $groupKey = $isStandalone ? ('part:' . $navPart) : ('set:' . $navSetIdx);
                    if (! isset($navGroups[$groupKey])) {
                        $navGroups[$groupKey] = [
                            'title' => $isStandalone ? $navStandaloneTitles[$navPart] : ($navPart . ' · ' . ($navSet['title'] ?? ('Cụm #' . ($navSetIdx + 1)))),
                            'items' => [],
                        ];
                    }

                    foreach ($navQuestions as $navQIdx => $navQuestion) {
                        $navOptions = is_array($navQuestion['options'] ?? null) ? $navQuestion['options'] : [];
                        $navMissingContent = trim((string) ($navQuestion['content'] ?? '')) === ''
                            && ! ($navPart === 'PART6' && $navHasStimulus)
                            && $navPart !== 'PART1'
                            && $navPart !== 'PART2';
                        $navMissingOptions = ! $navProductive && array_filter($navExpectedLetters, static fn (string $letter): bool => trim((string) ($navOptions[$letter] ?? '')) === '') !== [];
                        $navMissingCorrect = ! $navProductive && trim((string) ($navQuestion['correct'] ?? '')) === '';
                        $navMissingExplanation = trim((string) ($navQuestion['explanation'] ?? '')) === '';
                        $navHasErr = $navMissingPart1Img
                            || $navMissingAudio
                            || $navMissingStimulus
                            || $navMissingContent
                            || $navMissingOptions
                            || $navMissingCorrect;
                        $navStatus = $navHasErr
                            ? 'error'
                            : (($navMissingExplanation || $navGroupWarning) ? 'warning' : 'complete');
                        $navSeq = (int) ($navQuestion['seq'] ?? ($navQIdx + 1));

                        $navGroups[$groupKey]['items'][] = [
                            'index' => $navIndex++,
                            'seq' => $navSeq,
                            'sIdx' => $navSetIdx,
                            'qIdx' => $navQIdx,
                            'status' => $navStatus,
                        ];
                    }
                }
            @endphp
            @foreach ($navGroups as $navGroup)
                <div class="srev-question-nav-group">
                    <div class="srev-question-nav-title">{{ $navGroup['title'] }}</div>
                    <div class="srev-question-nav-grid">
                        @foreach ($navGroup['items'] as $navItem)
                            <button type="button"
                                    class="srev-question-nav-cell"
                                    id="srev-nav-q-{{ $navItem['sIdx'] }}-{{ $navItem['qIdx'] }}"
                                    data-nav-index="{{ $navItem['index'] }}"
                                    data-nav-seq="{{ $navItem['seq'] }}"
                                    data-nav-sidx="{{ $navItem['sIdx'] }}"
                                    data-nav-qidx="{{ $navItem['qIdx'] }}"
                                    data-nav-status="{{ $navItem['status'] }}"
                                    aria-label="Đi tới câu {{ $navItem['seq'] }} ({{ $navItem['status'] }})"
                                    onclick="navigateToStagingQuestion(Number(this.dataset.navSidx), Number(this.dataset.navQidx), Number(this.dataset.navIndex))">{{ $navItem['seq'] }}</button>
                        @endforeach
                    </div>
                </div>
            @endforeach
            <div class="srev-question-nav-legend">
                <div>Xanh: Đủ dữ liệu · Vàng: Cảnh báo · Đỏ: Thiếu bắt buộc</div>
                <div>Alt+←/→: câu trước/sau · Alt+E: câu cần sửa</div>
            </div>
        </aside>
        </div>
    </form>
</div>

{{-- Loading Overlay khi Duyệt & Lưu --}}
<div id="srevLoadingOverlay" style="display: none; position: fixed; inset: 0; z-index: 9999; background: rgba(15, 23, 42, 0.55); backdrop-filter: blur(3px); align-items: center; justify-content: center; padding: 20px;">
    <div style="background: #ffffff; border-radius: 16px; padding: 28px 32px; max-width: 440px; width: 100%; box-shadow: 0 20px 45px rgba(15, 23, 42, 0.25); text-align: center; border: 1px solid #dbeafe;">
        <div style="width: 48px; height: 48px; margin: 0 auto 14px; border: 4px solid #dbeafe; border-top-color: #0F62FE; border-radius: 50%; animation: srevSpin 0.8s linear infinite;"></div>
        <div style="font-size: 16px; font-weight: 800; color: #1B365D; margin-bottom: 6px;">Đang lưu đề thi và đồng bộ hình ảnh...</div>
        <div style="font-size: 13px; color: #475569; line-height: 1.5; margin-bottom: 14px;">Vui lòng chờ trong giây lát (thường mất 3–10 giây). Không đóng trình duyệt trong lúc lưu.</div>
        <div style="height: 8px; background: #eff6ff; border-radius: 999px; overflow: hidden; margin-bottom: 10px;">
            <div id="srevLoadingBar" style="height: 100%; width: 40%; background: linear-gradient(90deg, #0F62FE, #3b82f6); border-radius: 999px; transition: width 0.4s ease;"></div>
        </div>
        <div style="font-size: 12.5px; font-weight: 700; color: #0F62FE;">Thời gian xử lý: <span id="srevLoadingTimer">0s</span></div>
    </div>
</div>
<style>@keyframes srevSpin { to { transform: rotate(360deg); } }</style>

@include('admin.questions.partials.question-preview-modal')

@push('scripts')
<script>
    var selectedQuestionNavIndex = -1;

    function toggleQuestionNavigator(forceOpen) {
        var navigator = document.getElementById('srev-question-nav');
        if (!navigator) return;

        var shouldOpen = typeof forceOpen === 'boolean'
            ? forceOpen
            : navigator.classList.contains('is-hidden');
        navigator.classList.toggle('is-hidden', !shouldOpen);
        if (shouldOpen) {
            var search = document.getElementById('srev-question-nav-search');
            if (search) search.focus();
        }
    }

    function navigateToStagingQuestion(sIdx, qIdx, navIndex) {
        var question = document.getElementById('srev-question-' + sIdx + '-' + qIdx);
        var card = document.getElementById('srev-set-' + sIdx);
        if (!question || !card) return;

        document.querySelectorAll('.srev-set-card').forEach(function (setCard) {
            setCard.style.display = 'block';
        });
        var partFilter = document.getElementById('partFilterSelect');
        if (partFilter) partFilter.value = 'ALL';

        var splitGrid = document.getElementById('srev-split-grid-' + sIdx);
        if (splitGrid && card.getAttribute('data-collapsed') === '1') {
            var collapseButton = card.querySelector('.srev-collapse-btn');
            if (collapseButton) toggleSetCollapse(sIdx, collapseButton);
        }

        var formPane = document.getElementById('srev-form-pane-' + sIdx);
        var xmlPane = document.getElementById('srev-xml-pane-' + sIdx);
        if (formPane) formPane.style.display = 'block';
        if (xmlPane) xmlPane.style.display = 'none';

        document.querySelectorAll('.srev-q-box.is-nav-selected').forEach(function (box) {
            box.classList.remove('is-nav-selected');
        });
        document.querySelectorAll('.srev-question-nav-cell.is-selected').forEach(function (cell) {
            cell.classList.remove('is-selected');
        });
        question.classList.add('is-nav-selected');
        var navCell = document.getElementById('srev-nav-q-' + sIdx + '-' + qIdx);
        if (navCell) navCell.classList.add('is-selected');
        selectedQuestionNavIndex = navIndex;

        question.scrollIntoView({ behavior: 'smooth', block: 'center' });
        var firstInput = question.querySelector('textarea[name$="[content]"], input[type="text"]');
        if (firstInput) firstInput.focus({ preventScroll: true });
    }

    function navigateQuestionByOffset(offset) {
        var cells = Array.prototype.slice.call(document.querySelectorAll('.srev-question-nav-cell'));
        if (cells.length === 0) return;
        var nextIndex = selectedQuestionNavIndex < 0
            ? (offset < 0 ? cells.length - 1 : 0)
            : (selectedQuestionNavIndex + offset + cells.length) % cells.length;
        var cell = cells[nextIndex];
        navigateToStagingQuestion(
            Number(cell.dataset.navSidx),
            Number(cell.dataset.navQidx),
            nextIndex
        );
    }

    function navigateToNextQuestionNeedingReview() {
        var cells = Array.prototype.slice.call(document.querySelectorAll('.srev-question-nav-cell'));
        if (cells.length === 0) return;
        var startIndex = selectedQuestionNavIndex < 0 ? 0 : (selectedQuestionNavIndex + 1) % cells.length;

        for (var offset = 0; offset < cells.length; offset++) {
            var index = (startIndex + offset) % cells.length;
            if (cells[index].dataset.navStatus !== 'complete') {
                navigateToStagingQuestion(
                    Number(cells[index].dataset.navSidx),
                    Number(cells[index].dataset.navQidx),
                    index
                );
                return;
            }
        }
    }

    function refreshQuestionNavigator() {
        recalculateReviewStats();
    }

    function toggleSetCollapse(sIdx, btn) {
        var card = document.getElementById('srev-set-' + sIdx);
        var grid = document.getElementById('srev-split-grid-' + sIdx);
        if (!card || !grid) return;

        var isCollapsed = card.getAttribute('data-collapsed') === '1';
        var nextCollapsed = !isCollapsed;
        card.setAttribute('data-collapsed', nextCollapsed ? '1' : '0');
        grid.classList.toggle('is-collapsed', nextCollapsed);
        grid.style.display = nextCollapsed ? 'none' : '';
        if (btn) {
            btn.textContent = nextCollapsed ? 'Mở rộng để sửa' : 'Thu gọn';
        }
        updateToggleAllButtonLabel();
    }

    function updateToggleAllButtonLabel() {
        var btn = document.getElementById('srev-toggle-all-btn');
        if (!btn) return;
        var hasCollapsed = document.querySelector('.srev-set-card[data-collapsed="1"]') !== null;
        btn.textContent = hasCollapsed ? 'Mở rộng tất cả' : 'Thu gọn cụm hợp lệ';
    }

    function toggleAllValidSets(btn) {
        var hasCollapsed = document.querySelector('.srev-set-card[data-collapsed="1"]') !== null;
        var shouldExpand = hasCollapsed;

        document.querySelectorAll('.srev-set-card').forEach(function (card) {
            var sIdx = card.id.replace('srev-set-', '');
            var grid = document.getElementById('srev-split-grid-' + sIdx);
            var collapseBtn = card.querySelector('.srev-collapse-btn');
            var hasError = card.getAttribute('data-has-error') === '1';
            if (!grid) return;

            if (shouldExpand) {
                card.setAttribute('data-collapsed', '0');
                grid.classList.remove('is-collapsed');
                grid.style.display = '';
                if (collapseBtn) collapseBtn.textContent = 'Thu gọn';
            } else if (!hasError) {
                card.setAttribute('data-collapsed', '1');
                grid.classList.add('is-collapsed');
                grid.style.display = 'none';
                if (collapseBtn) collapseBtn.textContent = 'Mở rộng để sửa';
            }
        });

        updateToggleAllButtonLabel();
    }

    function filterStagingSets(mode, btn) {
        document.querySelectorAll('.srev-sticky-bar .srev-filter-btn').forEach(function (b) { b.classList.remove('active'); });
        if (btn) btn.classList.add('active');
        document.getElementById('partFilterSelect').value = 'ALL';

        document.querySelectorAll('.srev-set-card').forEach(function (card) {
            if (mode === 'error') {
                card.style.display = card.getAttribute('data-has-error') === '1' ? 'block' : 'none';
            } else {
                card.style.display = 'block';
            }
        });
    }

    function filterStagingByPart(partCode) {
        document.querySelectorAll('.srev-set-card').forEach(function (card) {
            if (partCode === 'ALL' || card.getAttribute('data-part') === partCode) {
                card.style.display = 'block';
            } else {
                card.style.display = 'none';
            }
        });
    }

    function toggleSetViewMode(sIdx, mode, btn) {
        var formPane = document.getElementById('srev-form-pane-' + sIdx);
        var xmlPane = document.getElementById('srev-xml-pane-' + sIdx);
        if (!formPane || !xmlPane) return;

        var parent = btn.parentElement;
        if (parent) {
            parent.querySelectorAll('.srev-filter-btn').forEach(function (b) { b.classList.remove('active'); });
            btn.classList.add('active');
        }

        formPane.style.display = mode === 'form' ? 'block' : 'none';
        xmlPane.style.display = mode === 'xml' ? 'block' : 'none';
    }

    function normalizeStagingAssetUrl(rawUrl) {
        var val = String(rawUrl || '').trim();
        if (!val) return '';
        if (/^https?:\/\//i.test(val) || val.startsWith('/')) return val;
        var formEl = document.getElementById('stagingCommitForm');
        var base = formEl ? String(formEl.getAttribute('data-asset-base') || '') : window.location.origin;
        return base + '/' + val.replace(/^\/+/, '');
    }

    function getStagingSkillMeta(partCode) {
        var code = String(partCode || 'PART5').toUpperCase();
        var spkTimings = {
            SPK_T1: { prep: '45 giây', response: '45 giây', hint: 'Đọc to, rõ ràng, chú ý phát âm và ngữ điệu.' },
            SPK_T2: { prep: '45 giây', response: '30 giây', hint: 'Mô tả chi tiết bức tranh theo bố cục tổng quát đến chi tiết.' },
            SPK_T3: { prep: '3 giây', response: '15–30 giây', hint: 'Trả lời trực tiếp câu hỏi theo ngữ cảnh giao tiếp.' },
            SPK_T4: { prep: '45 giây', response: '15–30 giây', hint: 'Đọc kỹ bảng thông tin/lịch trình và trả lời chính xác.' },
            SPK_T5: { prep: '30 giây', response: '60 giây', hint: 'Nêu rõ quan điểm kèm 2 lý do và ví dụ minh họa.' }
        };
        var wrtTimings = {
            WRITING_T1: { time: '8 phút (5 câu)', min_words: 12, hint: 'Viết 1 câu hoàn chỉnh sử dụng đúng 2 từ khóa cho sẵn.' },
            WRITING_T2: { time: '10 phút / email', min_words: 80, hint: 'Phản hồi email lịch sự, đáp ứng đủ các yêu cầu đề bài.' },
            WRITING_T3: { time: '30 phút', min_words: 300, hint: 'Viết bài luận nêu quan điểm rõ ràng kèm lập luận và dẫn chứng.' }
        };
        if (code.startsWith('SPK_')) {
            return { skill_key: 'speaking', skill_label: 'Speaking', ets_timing: spkTimings[code] || spkTimings.SPK_T2 };
        }
        if (code.startsWith('WRITING_')) {
            return { skill_key: 'writing', skill_label: 'Writing', ets_timing: wrtTimings[code] || wrtTimings.WRITING_T2 };
        }
        if (['PART1', 'PART2', 'PART3', 'PART4'].indexOf(code) !== -1) {
            return { skill_key: 'listening', skill_label: 'Listening', ets_timing: null };
        }
        return { skill_key: 'reading', skill_label: 'Reading', ets_timing: null };
    }

    function previewStagingQuestion(sIdx, qIdx) {
        if (typeof window.openPreviewModal !== 'function') return;

        var formPane = document.getElementById('srev-form-pane-' + sIdx);
        if (!formPane) return;

        var partSelect = formPane.querySelector('select[name="sets[' + sIdx + '][part]"]');
        var partCode = partSelect ? String(partSelect.value || 'PART5').toUpperCase() : 'PART5';
        var setMediaInput = formPane.querySelector('input[name="sets[' + sIdx + '][media_url]"]');
        var setAudioInput = formPane.querySelector('input[name="sets[' + sIdx + '][audio_url]"]');
        var stimInput = formPane.querySelector('textarea[name="sets[' + sIdx + '][stimulus]"]');
        var transInput = formPane.querySelector('textarea[name="sets[' + sIdx + '][transcript]"]');

        var setMedia = setMediaInput ? setMediaInput.value : '';
        var setAudio = setAudioInput ? setAudioInput.value : '';
        var stimulusText = stimInput ? stimInput.value : '';
        var transcriptText = transInput ? transInput.value : '';

        var qBoxes = formPane.querySelectorAll('.srev-q-box');
        var groupQuestions = [];
        var selectedQ = null;

        qBoxes.forEach(function (box, idx) {
            var seqEl = box.querySelector('input[name="sets[' + sIdx + '][questions][' + idx + '][seq]"]');
            var diffEl = box.querySelector('input[name="sets[' + sIdx + '][questions][' + idx + '][difficulty]"]');
            var qMediaEl = box.querySelector('input[name="sets[' + sIdx + '][questions][' + idx + '][media_url]"]');
            var contentEl = box.querySelector('textarea[name="sets[' + sIdx + '][questions][' + idx + '][content]"]');
            var expEl = box.querySelector('textarea[name="sets[' + sIdx + '][questions][' + idx + '][explanation]"]');
            var checkedOpt = box.querySelector('input[name="sets[' + sIdx + '][questions][' + idx + '][correct]"]:checked');
            var correctLetter = checkedOpt ? String(checkedOpt.value).toUpperCase() : '';

            var opts = [];
            ['A', 'B', 'C', 'D'].forEach(function (letter) {
                var optInput = box.querySelector('input[name="sets[' + sIdx + '][questions][' + idx + '][options][' + letter + ']"]');
                if (optInput && (optInput.value.trim() !== '' || ['PART1', 'PART2', 'PART3', 'PART4', 'PART5', 'PART6', 'PART7'].indexOf(partCode) !== -1)) {
                    if (partCode === 'PART2' && letter === 'D' && optInput.value.trim() === '') return;
                    opts.push({
                        label: letter,
                        content: optInput.value,
                        is_correct: correctLetter === letter
                    });
                }
            });

            var qObj = {
                question_id: (sIdx + 1) * 1000 + idx + 1,
                question_code: 'Câu #' + (seqEl ? seqEl.value : (idx + 1)),
                seq: seqEl ? seqEl.value : (idx + 1),
                difficulty: diffEl ? diffEl.value : 'UNSET',
                media_url: qMediaEl ? qMediaEl.value : '',
                content: contentEl ? contentEl.value : '',
                explanation: expEl ? expEl.value : '',
                options: opts
            };
            groupQuestions.push(qObj);
            if (idx === Number(qIdx)) {
                selectedQ = qObj;
            }
        });

        if (!selectedQ) {
            selectedQ = groupQuestions[0] || {
                question_id: (sIdx + 1) * 1000 + 1,
                question_code: 'Câu #1',
                difficulty: 'UNSET',
                media_url: '',
                content: '',
                explanation: '',
                options: []
            };
        }

        var meta = getStagingSkillMeta(partCode);
        var previewImgEl = document.getElementById('set-image-preview-' + sIdx);
        var blobUrl = previewImgEl ? String(previewImgEl.getAttribute('data-blob-url') || '').trim() : '';
        var effectiveMedia = blobUrl !== ''
            ? blobUrl
            : normalizeStagingAssetUrl(selectedQ.media_url || setMedia);
        var effectiveAudio = normalizeStagingAssetUrl(setAudio);

        window.openPreviewModal({
            question_id: selectedQ.question_id,
            question_code: selectedQ.question_code,
            part_code: partCode,
            part_full_label: partCode + ' — Xem trước từ Form đối chiếu',
            skill_key: meta.skill_key,
            skill_label: meta.skill_label,
            ets_timing: meta.ets_timing,
            source_tag: 'Bản nháp đối chiếu (Chưa lưu DB)',
            status: 'DRAFT',
            status_label: 'Đang đối chiếu',
            difficulty: selectedQ.difficulty || 'UNSET',
            content: selectedQ.content || '',
            explanation: selectedQ.explanation || '',
            options: selectedQ.options || [],
            group_count: groupQuestions.length,
            question_set: {
                question_set_id: null,
                media_url: effectiveMedia,
                resolved_media_url: effectiveMedia,
                resolved_audio_url: effectiveAudio,
                stimulus_text: stimulusText,
                transcript: transcriptText,
                group_count: groupQuestions.length,
                questions: groupQuestions
            }
        });
    }

    async function previewPartDirectionsTts(partCode) {
        var textEl = document.getElementById('part-directions-' + partCode);
        var wrapEl = document.getElementById('part-directions-audio-wrap-' + partCode);
        var audioEl = document.getElementById('part-directions-audio-' + partCode);
        if (!textEl || !textEl.value.trim()) {
            alert('Vui lòng nhập hướng dẫn trước khi nghe thử.');
            return;
        }
        var partNum = parseInt(String(partCode).replace(/[^0-9]/g, ''), 10) || 1;
        var formEl = document.getElementById('stagingCommitForm');
        var ttsUrl = formEl ? String(formEl.getAttribute('data-tts-url') || '/api/admin/questions/generate-tts') : '/api/admin/questions/generate-tts';
        var csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        try {
            var resp = await fetch(ttsUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify({ text: textEl.value.trim(), part_number: partNum })
            });
            var data = await resp.json();
            if (resp.ok && data && data.audio_url) {
                wrapEl.style.display = 'block';
                audioEl.src = data.audio_url;
                audioEl.play();
            } else {
                alert((data && data.message) ? data.message : 'Không thể phát âm thanh.');
            }
        } catch (err) {
            alert('Không thể phát âm thanh.');
        }
    }

    async function previewStagingTts(sIdx, partCode) {
        var textEl = document.getElementById('set-transcript-' + sIdx);
        var wrapEl = document.getElementById('tts-preview-wrap-' + sIdx);
        var audioEl = document.getElementById('tts-preview-audio-' + sIdx);
        if (!textEl || !textEl.value.trim()) {
            alert('Vui lòng nhập lời thoại trước khi nghe thử.');
            return;
        }

        var partNum = parseInt(String(partCode).replace(/[^0-9]/g, ''), 10) || 1;
        if (partNum < 1 || partNum > 4) partNum = 1;

        var formEl = document.getElementById('stagingCommitForm');
        var ttsUrl = formEl ? String(formEl.getAttribute('data-tts-url') || '/api/admin/questions/generate-tts') : '/api/admin/questions/generate-tts';
        var csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        try {
            var resp = await fetch(ttsUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({
                    text: textEl.value.trim(),
                    part_number: partNum
                })
            });
            var data = await resp.json();
            if (resp.ok && data && data.audio_url) {
                wrapEl.style.display = 'block';
                audioEl.src = data.audio_url;
                audioEl.play();
            } else {
                alert((data && data.message) ? data.message : 'Không thể phát âm thanh.');
            }
        } catch (err) {
            alert('Không thể phát âm thanh.');
        }
    }

    var PRODUCTIVE_PARTS_JS = ['SPK_T1', 'SPK_T2', 'SPK_T3', 'SPK_T4', 'SPK_T5', 'WRITING_T1', 'WRITING_T2', 'WRITING_T3'];

    function removeStagingSet(sIdx) {
        if (!confirm('Xóa toàn bộ cụm câu hỏi này khỏi danh sách đối chiếu?')) {
            return;
        }
        var card = document.getElementById('srev-set-' + sIdx);
        if (card) {
            card.remove();
            recalculateReviewStats();
        }
    }

    function removeStagingQuestion(btn, sIdx) {
        var qBox = btn ? btn.closest('.srev-q-box') : null;
        if (!qBox) return;
        var card = document.getElementById('srev-set-' + sIdx);
        qBox.remove();

        if (card) {
            var remaining = card.querySelectorAll('.srev-q-box').length;
            if (remaining === 0) {
                card.remove();
            } else {
                var countSpan = card.querySelector('.srev-set-q-count');
                if (countSpan) {
                    countSpan.textContent = '(' + remaining + ' câu)';
                }
            }
        }
        recalculateReviewStats();
    }

    function applySuggestedSeq(btn) {
        var box = btn ? btn.closest('.srev-q-box') : null;
        var suggested = btn ? Number(btn.getAttribute('data-suggested') || 0) : 0;
        if (!box || !suggested) return;
        var seqInput = box.querySelector('input[name$="[seq]"]');
        if (seqInput) {
            seqInput.value = String(suggested);
        }
        btn.remove();
        recalculateReviewStats();
    }

    function recalculateReviewStats() {
        var commitForm = document.getElementById('stagingCommitForm');
        if (!commitForm) return;

        var totalQuestions = 0;
        var validQuestions = 0;
        var errorQuestions = 0;
        var uniqueMediaUrls = {};
        var transcriptCount = 0;

        var seenFingerprints = {};
        var seqFrequency = {};
        commitForm.querySelectorAll('.srev-q-box input[name$="[seq]"]').forEach(function (el) {
            var v = parseInt(el.value, 10);
            if (v > 0) seqFrequency[v] = (seqFrequency[v] || 0) + 1;
        });
        var partCounts = {};
        var ETS_TARGETS = { PART1: 6, PART2: 25, PART3: 39, PART4: 30, PART5: 30, PART6: 16, PART7: 54 };

        commitForm.querySelectorAll('.srev-set-card').forEach(function (card) {
            var partEl = card.querySelector('select[name$="[part]"]');
            var partCode = partEl ? String(partEl.value || 'PART5').toUpperCase() : 'PART5';
            card.setAttribute('data-part', partCode);

            var titleEl = card.querySelector('input[name$="[title]"]');
            var titleVal = titleEl ? titleEl.value.trim() : '';
            var mediaEl = card.querySelector('input[name$="[media_url]"]');
            var audioEl = card.querySelector('input[name$="[audio_url]"]');
            var transEl = card.querySelector('textarea[name$="[transcript]"]');
            var stimEl = card.querySelector('textarea[name$="[stimulus]"]');

            var setMedia = mediaEl ? mediaEl.value.trim() : '';
            var setAudio = audioEl ? audioEl.value.trim() : '';
            var setTrans = transEl ? transEl.value.trim() : '';
            var setStim = stimEl ? stimEl.value.trim() : '';

            if (setMedia !== '') uniqueMediaUrls[setMedia] = true;
            if (setTrans !== '') transcriptCount++;

            var setCardIdx = card.id.replace('srev-set-', '');
            var setHasError = false;
            var groupCountErr = '';
            var missingPart1Media = partCode === 'PART1' && setMedia === '';
            if (missingPart1Media) {
                setHasError = true;
            }
            var missingListeningAudio = ['PART1', 'PART2', 'PART3', 'PART4'].indexOf(partCode) !== -1 && setAudio === '' && setTrans === '';
            if (missingListeningAudio) {
                setHasError = true;
            }
            var missingReadingStimulus = ['PART6', 'PART7'].indexOf(partCode) !== -1 && setStim === '' && setMedia === '';
            if (missingReadingStimulus) {
                setHasError = true;
            }

            if (transEl) {
                transEl.classList.toggle('is-invalid', missingListeningAudio);
            }
            var transErrEl = document.getElementById('set-transcript-err-' + setCardIdx);
            if (transErrEl) {
                transErrEl.textContent = 'Chưa có âm thanh hoặc lời thoại.';
                transErrEl.classList.toggle('srev-is-hidden', !missingListeningAudio);
            }
            if (stimEl) {
                stimEl.classList.toggle('is-invalid', missingReadingStimulus);
            }
            var stimErrEl = document.getElementById('set-stimulus-err-' + setCardIdx);
            if (stimErrEl) {
                stimErrEl.textContent = 'Chưa có đoạn văn.';
                stimErrEl.classList.toggle('srev-is-hidden', !missingReadingStimulus);
            }
            var emptyImgLabel = card.querySelector('.srev-part-empty-label');
            if (emptyImgLabel) {
                emptyImgLabel.classList.toggle('is-part1', partCode === 'PART1');
                emptyImgLabel.textContent = partCode === 'PART1' ? 'Chưa có ảnh' : 'Chưa có ảnh (tùy chọn)';
            }

            var qBoxesInCard = card.querySelectorAll('.srev-q-box');
            if (['PART3', 'PART4', 'PART6', 'PART7'].indexOf(partCode) !== -1) {
                var rangeMatch = titleVal.match(/Questions?\s+(\d{1,3})\s*[\-\–\—]\s*(\d{1,3})/i);
                if (rangeMatch) {
                    var rStart = parseInt(rangeMatch[1], 10);
                    var rEnd = parseInt(rangeMatch[2], 10);
                    var expectedInGroup = Math.max(1, rEnd - rStart + 1);
                    if (qBoxesInCard.length !== expectedInGroup) {
                        setHasError = true;
                        groupCountErr = 'Cụm Questions ' + rStart + '–' + rEnd + ' yêu cầu ' + expectedInGroup + ' câu nhưng đang có ' + qBoxesInCard.length + ' câu.';
                    }
                }
            }

            var isProductive = PRODUCTIVE_PARTS_JS.indexOf(partCode) !== -1;
            var expectedLetters = partCode === 'PART2' ? ['A', 'B', 'C'] : ['A', 'B', 'C', 'D'];
            var unusualGroup = (partCode === 'PART6' && qBoxesInCard.length !== 4)
                || (partCode === 'PART7' && (qBoxesInCard.length < 2 || qBoxesInCard.length > 5));

            qBoxesInCard.forEach(function (box) {
                totalQuestions++;
                partCounts[partCode] = (partCounts[partCode] || 0) + 1;
                var seqEl = box.querySelector('input[name$="[seq]"]');
                var qSeqNum = seqEl ? parseInt(seqEl.value, 10) : 0;
                var qSeq = (qSeqNum > 0) ? qSeqNum : totalQuestions;
                box.setAttribute('data-seq', String(qSeq));
                var isDuplicateSeq = qSeqNum > 0 && (seqFrequency[qSeqNum] || 0) > 1;
                var dupSeqWarnEl = box.querySelector('.srev-seq-dup-warn');
                if (dupSeqWarnEl) {
                    dupSeqWarnEl.classList.toggle('srev-is-hidden', !isDuplicateSeq);
                }
                var qMediaEl = box.querySelector('input[name$="[media_url]"]');
                var qMedia = qMediaEl ? qMediaEl.value.trim() : '';
                if (qMedia !== '') uniqueMediaUrls[qMedia] = true;

                var contentEl = box.querySelector('textarea[name$="[content]"]');
                var qContent = contentEl ? contentEl.value.trim() : '';
                var qHasError = false;
                var qContentErrMsg = '';
                var qOptionsErrMsgs = [];

                if (missingPart1Media) {
                    qHasError = true;
                }
                if (missingListeningAudio) {
                    qHasError = true;
                }
                if (missingReadingStimulus) {
                    qHasError = true;
                }

                var isContentMissing = qContent === '' && !(partCode === 'PART6' && (setStim !== '' || setMedia !== '')) && partCode !== 'PART1' && partCode !== 'PART2';
                if (isContentMissing) {
                    qHasError = true;
                    qContentErrMsg = 'Chưa có nội dung câu hỏi.';
                }
                if (contentEl) {
                    contentEl.classList.toggle('is-invalid', isContentMissing);
                }

                var optValues = [];
                if (!isProductive) {
                    var filled = 0;
                    expectedLetters.forEach(function (letter) {
                        var optEl = box.querySelector('input[name$="[options][' + letter + ']"]');
                        var val = optEl ? optEl.value.trim() : '';
                        optValues.push(val.toLowerCase().replace(/\s+/g, ' '));
                        if (val !== '') filled++;
                    });
                    if (filled < expectedLetters.length) {
                        qHasError = true;
                        qOptionsErrMsgs.push('Chưa đủ phương án trả lời.');
                    }

                    var checkedOpt = box.querySelector('input[name$="[correct]"]:checked');
                    var correctVal = checkedOpt ? String(checkedOpt.value).toUpperCase() : '';
                    if (!correctVal || expectedLetters.indexOf(correctVal) === -1) {
                        qHasError = true;
                        qOptionsErrMsgs.push('Chưa chọn đáp án đúng.');
                    }
                } else {
                    if ((partCode === 'SPK_T2' || partCode === 'WRITING_T1') && qMedia === '' && setMedia === '') {
                        qHasError = true;
                    }
                }

                var expEl = box.querySelector('textarea[name$="[explanation]"]');
                var missingExplanation = !expEl || expEl.value.trim() === '';
                var expWarnEl = box.querySelector('.srev-exp-warn');
                if (expWarnEl) {
                    expWarnEl.classList.toggle('srev-is-hidden', isProductive || !box.querySelector('input[name$="[correct]"]:checked') || !missingExplanation);
                }

                var contentNorm = qContent.toLowerCase().replace(/\s+/g, ' ');
                var optsNorm = optValues.join('|');
                if (contentNorm !== '' || optsNorm !== '') {
                    var fp = [
                        partCode,
                        contentNorm,
                        qMedia || setMedia,
                        setAudio,
                        setStim.toLowerCase().replace(/\s+/g, ' '),
                        setTrans.toLowerCase().replace(/\s+/g, ' '),
                        optsNorm
                    ].join('||');
                    if (seenFingerprints[fp]) {
                        qHasError = true;
                        qOptionsErrMsgs.push('Câu hỏi bị trùng lặp với câu #' + seenFingerprints[fp] + '.');
                    } else {
                        seenFingerprints[fp] = qSeq;
                    }
                }

                var contentErrEl = box.querySelector('.srev-q-content-err');
                if (contentErrEl) {
                    contentErrEl.textContent = qContentErrMsg;
                    contentErrEl.classList.toggle('srev-is-hidden', qContentErrMsg === '');
                }
                var optionsErrEl = box.querySelector('.srev-q-options-err');
                if (optionsErrEl) {
                    optionsErrEl.textContent = qOptionsErrMsgs.join(' ');
                    optionsErrEl.classList.toggle('srev-is-hidden', qOptionsErrMsgs.length === 0);
                }

                if (qHasError) {
                    errorQuestions++;
                    setHasError = true;
                    box.classList.add('has-error');
                } else {
                    validQuestions++;
                    box.classList.remove('has-error');
                }

                var navSIdx = box.getAttribute('data-sidx');
                var navQIdx = box.getAttribute('data-qidx');
                var navCell = document.getElementById('srev-nav-q-' + navSIdx + '-' + navQIdx);
                if (navCell) {
                    navCell.dataset.navSeq = String(qSeq);
                    var navStatus = qHasError ? 'error' : ((missingExplanation || unusualGroup || isDuplicateSeq) ? 'warning' : 'complete');
                    navCell.dataset.navStatus = navStatus;
                    navCell.setAttribute('aria-label', 'Đi tới câu ' + qSeq + ' (' + navStatus + ')');
                    navCell.textContent = String(qSeq);
                }
            });

            var validBadge = card.querySelector('.srev-valid-badge');
            if (validBadge) {
                validBadge.classList.toggle('srev-is-hidden', setHasError);
            }
            var groupErrEl = card.querySelector('.srev-set-group-err');
            if (groupErrEl) {
                groupErrEl.textContent = groupCountErr;
                groupErrEl.classList.toggle('srev-is-hidden', groupCountErr === '');
            }

            card.setAttribute('data-has-error', setHasError ? '1' : '0');
            if (setHasError) {
                card.classList.add('has-error');
            } else {
                card.classList.remove('has-error');
            }
        });

        var quotaBarEl = document.getElementById('srev-part-quota-bar');
        var quotaPillsEl = document.getElementById('srev-part-quota-pills');
        if (quotaPillsEl) {
            var quotaHtml = '';
            Object.keys(ETS_TARGETS).forEach(function (p) {
                var cnt = partCounts[p] || 0;
                var target = ETS_TARGETS[p];
                if (cnt === 0) return;
                var isMatch = cnt === target;
                var bg = isMatch ? '#ecfdf5' : '#fffbeb';
                var fg = isMatch ? '#047857' : '#b45309';
                var bd = isMatch ? '#a7f3d0' : '#fcd34d';
                quotaHtml += '<span style="padding:2px 8px;border-radius:999px;font-weight:700;background:' + bg + ';color:' + fg + ';border:1px solid ' + bd + ';">' + p + ': ' + cnt + '/' + target + '</span>';
            });
            quotaPillsEl.innerHTML = quotaHtml;
            if (quotaBarEl) {
                quotaBarEl.style.display = quotaHtml !== '' ? 'flex' : 'none';
            }
        }

        document.querySelectorAll('.srev-question-nav-cell').forEach(function (cell, index) {
            var sIdx = cell.dataset.navSidx;
            var qIdx = cell.dataset.navQidx;
            if (!document.getElementById('srev-question-' + sIdx + '-' + qIdx)) {
                cell.remove();
            } else {
                cell.dataset.navIndex = String(index);
            }
        });

        var elTotal = document.getElementById('srev-stat-total');
        var elValid = document.getElementById('srev-stat-valid');
        var elError = document.getElementById('srev-stat-error');
        var elImg = document.getElementById('srev-stat-images');
        var elTrs = document.getElementById('srev-stat-transcripts');
        var imageCount = Object.keys(uniqueMediaUrls).length;
        if (elTotal) elTotal.textContent = 'Tổng: ' + totalQuestions;
        if (elValid) elValid.textContent = 'Hợp lệ: ' + validQuestions;
        if (elError) elError.textContent = 'Lỗi: ' + errorQuestions;
        if (elImg) elImg.textContent = 'Có ảnh: ' + imageCount;
        if (elTrs) elTrs.textContent = 'Có lời thoại: ' + transcriptCount;
    }

    function handleStagingImageSelected(sIdx, input) {
        var file = input && input.files && input.files[0] ? input.files[0] : null;
        if (!file) return;

        var commitForm = document.getElementById('stagingCommitForm');
        var uploadUrl = commitForm ? commitForm.getAttribute('data-upload-image-url') : '';
        if (uploadUrl && window.fetch) {
            uploadClipboardOrFileToStaging(sIdx, file);
            return;
        }

        var blobUrl = URL.createObjectURL(file);
        var previewImg = document.getElementById('set-image-preview-' + sIdx);
        var previewWrap = document.getElementById('set-image-preview-wrap-' + sIdx);
        var emptyWrap = document.getElementById('set-image-empty-' + sIdx);
        var mediaHidden = document.getElementById('set-media-' + sIdx);

        if (previewImg) {
            var oldBlob = previewImg.getAttribute('data-blob-url');
            if (oldBlob) URL.revokeObjectURL(oldBlob);
            previewImg.src = blobUrl;
            previewImg.setAttribute('data-blob-url', blobUrl);
        }
        if (previewWrap) {
            previewWrap.classList.remove('srev-is-hidden');
            previewWrap.style.display = 'block';
        }
        if (emptyWrap) {
            emptyWrap.classList.add('srev-is-hidden');
            emptyWrap.style.display = 'none';
        }
        recalculateReviewStats();
        if (mediaHidden) mediaHidden.value = '__PENDING_UPLOAD__:' + file.name;

        var setCard = document.getElementById('srev-set-' + sIdx);
        if (setCard) {
            setCard.querySelectorAll('.srev-q-box input[name$="[media_url]"]').forEach(function (qMediaInput) {
                qMediaInput.value = '__PENDING_UPLOAD__:' + file.name;
            });
        }

        recalculateReviewStats();
    }

    function handleStagingImageDrop(event, sIdx, zone) {
        event.preventDefault();
        if (zone) {
            zone.style.borderColor = '#cbd5e1';
            zone.style.background = '#f8fafc';
        }
        var files = event.dataTransfer ? event.dataTransfer.files : null;
        if (!files || !files.length) return;
        var file = files[0];
        if (!/^image\//i.test(file.type || '')) return;

        uploadClipboardOrFileToStaging(sIdx, file);
    }

    function handleStagingImagePaste(event, sIdx) {
        var items = (event.clipboardData || (event.originalEvent && event.originalEvent.clipboardData) || {}).items;
        if (!items) return;
        for (var i = 0; i < items.length; i++) {
            if (items[i].type && items[i].type.indexOf('image/') === 0) {
                var file = items[i].getAsFile();
                if (file) {
                    event.preventDefault();
                    uploadClipboardOrFileToStaging(sIdx, file);
                    return;
                }
            }
        }
    }

    var pendingImageUploads = {};

    function uploadClipboardOrFileToStaging(sIdx, file) {
        var commitForm = document.getElementById('stagingCommitForm');
        var uploadUrl = commitForm ? commitForm.getAttribute('data-upload-image-url') : '';
        var csrfToken = commitForm ? (commitForm.querySelector('input[name="_token"]') || {}).value : '';
        var blobUrl = URL.createObjectURL(file);
        var previewImg = document.getElementById('set-image-preview-' + sIdx);
        var previewWrap = document.getElementById('set-image-preview-wrap-' + sIdx);
        var emptyWrap = document.getElementById('set-image-empty-' + sIdx);
        var mediaHidden = document.getElementById('set-media-' + sIdx);
        var fileInput = document.getElementById('set-image-file-' + sIdx);

        if (fileInput && typeof DataTransfer !== 'undefined') {
            try {
                var dt = new DataTransfer();
                dt.items.add(file);
                fileInput.files = dt.files;
            } catch (e) {}
        }
        if (mediaHidden) mediaHidden.value = '__PENDING_UPLOAD__:' + (file.name || ('clipboard_' + sIdx + '.png'));
        var setCardInit = document.getElementById('srev-set-' + sIdx);
        if (setCardInit) {
            setCardInit.querySelectorAll('.srev-q-box input[name$="[media_url]"]').forEach(function (qMediaInput) {
                qMediaInput.value = mediaHidden ? mediaHidden.value : '';
            });
        }

        if (previewImg) {
            var oldBlob = previewImg.getAttribute('data-blob-url');
            if (oldBlob) URL.revokeObjectURL(oldBlob);
            previewImg.src = blobUrl;
            previewImg.setAttribute('data-blob-url', blobUrl);
        }
        if (previewWrap) {
            previewWrap.classList.remove('srev-is-hidden');
            previewWrap.style.display = 'block';
        }
        if (emptyWrap) {
            emptyWrap.classList.add('srev-is-hidden');
            emptyWrap.style.display = 'none';
        }
        recalculateReviewStats();

        if (uploadUrl && csrfToken && window.fetch) {
            var fd = new FormData();
            fd.append('image', file, file.name || ('clipboard_' + sIdx + '.png'));
            var uploadPromise = fetch(uploadUrl, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                body: fd
            }).then(function (res) {
                return res.ok ? res.json() : null;
            }).then(function (data) {
                if (data && data.ok && data.media_url) {
                    if (mediaHidden) mediaHidden.value = data.media_url;
                    if (previewImg && data.url) previewImg.src = data.url;
                    if (fileInput) fileInput.value = '';
                    var setCard = document.getElementById('srev-set-' + sIdx);
                    if (setCard) {
                        setCard.querySelectorAll('.srev-q-box input[name$="[media_url]"]').forEach(function (qMediaInput) {
                            qMediaInput.value = data.media_url;
                        });
                    }
                    recalculateReviewStats();
                }
            }).catch(function () {}).finally(function () {
                delete pendingImageUploads[sIdx];
            });
            pendingImageUploads[sIdx] = uploadPromise;
        }
    }

    function removeStagingImage(sIdx) {
        var fileInput = document.getElementById('set-image-file-' + sIdx);
        var previewImg = document.getElementById('set-image-preview-' + sIdx);
        var previewWrap = document.getElementById('set-image-preview-wrap-' + sIdx);
        var emptyWrap = document.getElementById('set-image-empty-' + sIdx);
        var mediaHidden = document.getElementById('set-media-' + sIdx);

        if (fileInput) fileInput.value = '';
        if (previewImg) {
            var oldBlob = previewImg.getAttribute('data-blob-url');
            if (oldBlob) URL.revokeObjectURL(oldBlob);
            previewImg.src = '';
            previewImg.setAttribute('data-blob-url', '');
        }
        if (previewWrap) {
            previewWrap.classList.add('srev-is-hidden');
            previewWrap.style.display = 'none';
        }
        if (emptyWrap) {
            emptyWrap.classList.remove('srev-is-hidden');
            emptyWrap.style.display = 'flex';
        }
        if (mediaHidden) mediaHidden.value = '';

        var setCard = document.getElementById('srev-set-' + sIdx);
        if (setCard) {
            setCard.querySelectorAll('.srev-q-box input[name$="[media_url]"]').forEach(function (qMediaInput) {
                qMediaInput.value = '';
            });
        }

        recalculateReviewStats();
    }

    function handleCorrectOptionChange(radioEl, sIdx) {
        var qBox = radioEl ? radioEl.closest('.srev-q-box') : null;
        if (!qBox) return;

        qBox.querySelectorAll('.srev-opt-pill').forEach(function (pill) {
            var r = pill.querySelector('input[type="radio"]');
            var active = r && r.checked;
            pill.style.borderColor = active ? '#10b981' : '#e2e8f0';
            pill.style.background = active ? '#ecfdf5' : '#fff';
        });

        qBox.querySelectorAll('.srev-err-badge').forEach(function (badge) {
            var txt = (badge.textContent || '').toLowerCase();
            if (txt.indexOf('đáp án') !== -1 || txt.indexOf('part 2') !== -1) {
                badge.remove();
            }
        });

        recalculateReviewStats();

        var setCard = document.getElementById('srev-set-' + sIdx);
        if (setCard && setCard.getAttribute('data-has-error') === '0') {
            var head = setCard.querySelector('.srev-set-head');
            if (head) {
                head.querySelectorAll('.srev-err-badge').forEach(function (b) { b.remove(); });
            }
        }
    }

    function addStagingOption(btn, sIdx, qIdx) {
        var qBox = btn ? btn.closest('.srev-q-box') : null;
        var grid = qBox ? qBox.querySelector('.srev-options-grid') : null;
        if (!grid) return;

        var existingLetters = Array.from(grid.querySelectorAll('.srev-opt-pill')).map(function (p) {
            return p.getAttribute('data-letter');
        });
        var nextLetter = ['A', 'B', 'C', 'D'].find(function (l) { return existingLetters.indexOf(l) === -1; });
        if (!nextLetter) return;

        var pill = document.createElement('div');
        pill.className = 'srev-opt-pill';
        pill.setAttribute('data-letter', nextLetter);
        pill.style.cssText = 'display: flex; align-items: center; gap: 6px; padding: 4px 7px; border-radius: 7px; border: 1px solid #e2e8f0; background: #fff;';
        pill.innerHTML = '<input type="radio" name="sets[' + sIdx + '][questions][' + qIdx + '][correct]" value="' + nextLetter + '" onchange="handleCorrectOptionChange(this, ' + sIdx + ')" style="cursor: pointer;" title="Chọn ' + nextLetter + ' làm đáp án đúng">'
            + '<strong style="font-size: 12px; color: #334155;">(' + nextLetter + ')</strong>'
            + '<input type="text" name="sets[' + sIdx + '][questions][' + qIdx + '][options][' + nextLetter + ']" value="" class="srev-input" style="padding: 4px 6px; font-size: 12.5px;">'
            + '<button type="button" onclick="removeStagingOption(this, ' + sIdx + ')" title="Xóa phương án ' + nextLetter + '" style="border: none; background: transparent; color: #dc2626; font-weight: 700; cursor: pointer; padding: 0 3px;">&times;</button>';

        grid.appendChild(pill);
        if (existingLetters.length + 1 >= 4 && btn.parentElement) {
            btn.parentElement.style.display = 'none';
        }
        recalculateReviewStats();
    }

    function removeStagingOption(btn, sIdx) {
        var pill = btn ? btn.closest('.srev-opt-pill') : null;
        var qBox = btn ? btn.closest('.srev-q-box') : null;
        if (!pill || !qBox) return;
        pill.remove();
        var addBtn = qBox.querySelector('button[onclick^="addStagingOption"]');
        if (addBtn && addBtn.parentElement) {
            addBtn.parentElement.style.display = 'block';
        }
        recalculateReviewStats();
    }

    (function () {
        var commitForm = document.getElementById('stagingCommitForm');
        var payloadInput = document.getElementById('commit-payload-json');
        if (!commitForm || !payloadInput) return;

        var recalcTimer = null;
        commitForm.addEventListener('input', function () {
            if (recalcTimer) clearTimeout(recalcTimer);
            recalcTimer = setTimeout(recalculateReviewStats, 180);
        });
        commitForm.addEventListener('change', recalculateReviewStats);
        updateToggleAllButtonLabel();

        commitForm.addEventListener('submit', function (e) {
            var activeUploads = Object.keys(pendingImageUploads).map(function (k) { return pendingImageUploads[k]; });
            if (activeUploads.length > 0) {
                e.preventDefault();
                Promise.all(activeUploads).then(function () {
                    commitForm.requestSubmit ? commitForm.requestSubmit() : commitForm.submit();
                });
                return;
            }
            recalculateReviewStats();
            var blockingCards = commitForm.querySelectorAll('.review-set-card[data-has-error="1"]');
            var criticalBadges = [];
            blockingCards.forEach(function (c) {
                c.querySelectorAll('.srev-field-err:not(.srev-is-hidden), .srev-set-group-err:not(.srev-is-hidden)').forEach(function (b) {
                    var txt = b.textContent.trim();
                    if (txt.indexOf('Cụm Questions') !== -1 || txt.indexOf('trùng lặp') !== -1 || txt.indexOf('Chưa chọn đáp án đúng') !== -1 || txt.indexOf('Chưa đủ phương án') !== -1) {
                        criticalBadges.push(txt);
                    }
                });
            });
            if (criticalBadges.length > 0) {
                e.preventDefault();
                alert('Vui lòng kiểm tra các câu bị lỗi trước khi lưu:\n\n- ' + criticalBadges.slice(0, 5).join('\n- '));
                if (blockingCards[0]) {
                    blockingCards[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                return;
            }

            var setsPayload = [];
            var srevOverlay = document.getElementById('srevLoadingOverlay');
            var srevTimerEl = document.getElementById('srevLoadingTimer');
            var srevBarEl = document.getElementById('srevLoadingBar');
            if (srevOverlay) {
                srevOverlay.style.display = 'flex';
                var sec = 0;
                setInterval(function () {
                    sec++;
                    if (srevTimerEl) srevTimerEl.textContent = sec + 's';
                    if (srevBarEl) srevBarEl.style.width = Math.min(95, 40 + sec * 6) + '%';
                }, 1000);
            }
            var formPanes = commitForm.querySelectorAll('[id^="srev-form-pane-"]');

            formPanes.forEach(function (formPane) {
                var partEl = formPane.querySelector('select[name$="[part]"]');
                var titleEl = formPane.querySelector('input[name$="[title]"]');
                var stimEl = formPane.querySelector('textarea[name$="[stimulus]"]');
                var transEl = formPane.querySelector('textarea[name$="[transcript]"]');
                var mediaEl = formPane.querySelector('input[name$="[media_url]"]');
                var audioEl = formPane.querySelector('input[name$="[audio_url]"]');

                var questionsPayload = [];
                var qBoxes = formPane.querySelectorAll('.srev-q-box');
                qBoxes.forEach(function (box, idx) {
                    var seqEl = box.querySelector('input[name$="[seq]"]');
                    var internalIdEl = box.querySelector('input[name$="[internal_id]"]');
                    var sourceSeqEl = box.querySelector('input[name$="[source_seq]"]');
                    var diffEl = box.querySelector('input[name$="[difficulty]"]');
                    var qMediaEl = box.querySelector('input[name$="[media_url]"]');
                    var contentEl = box.querySelector('textarea[name$="[content]"]');
                    var expEl = box.querySelector('textarea[name$="[explanation]"]');
                    var checkedOpt = box.querySelector('input[name$="[correct]"]:checked');

                    var optionsMap = {};
                    ['A', 'B', 'C', 'D'].forEach(function (letter) {
                        var optInput = box.querySelector('input[name$="[options][' + letter + ']"]');
                        if (optInput) {
                            optionsMap[letter] = optInput.value;
                        }
                    });

                    questionsPayload.push({
                        internal_id: internalIdEl ? internalIdEl.value : ('q_' + idx),
                        source_seq: (sourceSeqEl && sourceSeqEl.value !== '') ? Number(sourceSeqEl.value) : null,
                        seq: seqEl ? seqEl.value : (idx + 1),
                        difficulty: diffEl ? diffEl.value : 'UNSET',
                        media_url: qMediaEl ? qMediaEl.value : '',
                        content: contentEl ? contentEl.value : '',
                        explanation: expEl ? expEl.value : '',
                        correct: checkedOpt ? checkedOpt.value : null,
                        options: optionsMap
                    });
                });

                if (questionsPayload.length === 0) {
                    return;
                }

                var setFileInput = formPane.querySelector('.srev-set-image-input');
                if (setFileInput) {
                    setFileInput.setAttribute('name', 'set_images[' + setsPayload.length + ']');
                }

                setsPayload.push({
                    part: partEl ? partEl.value : 'PART5',
                    title: titleEl ? titleEl.value : '',
                    stimulus: stimEl ? stimEl.value : '',
                    transcript: transEl ? transEl.value : '',
                    media_url: mediaEl ? mediaEl.value : '',
                    audio_url: audioEl ? audioEl.value : '',
                    questions: questionsPayload
                });
            });

            payloadInput.value = JSON.stringify(setsPayload);
            commitForm.querySelectorAll('[name^="sets["]').forEach(function (el) {
                el.disabled = true;
            });
        });
    })();

    (function () {
        var search = document.getElementById('srev-question-nav-search');
        var form = document.getElementById('stagingCommitForm');
        if (search) {
            search.addEventListener('keydown', function (event) {
                if (event.key !== 'Enter') return;
                event.preventDefault();
                var sequence = search.value.trim();
                var match = Array.prototype.slice.call(document.querySelectorAll('.srev-question-nav-cell'))
                    .find(function (cell) { return cell.dataset.navSeq === sequence; });
                if (match) {
                    navigateToStagingQuestion(
                        Number(match.dataset.navSidx),
                        Number(match.dataset.navQidx),
                        Number(match.dataset.navIndex)
                    );
                }
            });
        }

        if (form) {
            form.addEventListener('input', refreshQuestionNavigator);
            form.addEventListener('change', refreshQuestionNavigator);
        }

        document.addEventListener('keydown', function (event) {
            var target = event.target;
            var isTyping = target instanceof HTMLElement
                && (target.matches('input, textarea, select') || target.isContentEditable);

            if ((event.key.toLowerCase() === 'g' && !isTyping) || (event.altKey && event.key.toLowerCase() === 'g')) {
                event.preventDefault();
                toggleQuestionNavigator();
                return;
            }
            if (event.altKey && event.key === 'ArrowLeft') {
                event.preventDefault();
                navigateQuestionByOffset(-1);
                return;
            }
            if (event.altKey && event.key === 'ArrowRight') {
                event.preventDefault();
                navigateQuestionByOffset(1);
                return;
            }
            if (event.altKey && event.key.toLowerCase() === 'e') {
                event.preventDefault();
                navigateToNextQuestionNeedingReview();
                return;
            }
            if (!isTyping && event.key === '[') {
                navigateQuestionByOffset(-1);
            } else if (!isTyping && event.key === ']') {
                navigateQuestionByOffset(1);
            }
        });

        refreshQuestionNavigator();
    })();
</script>
@endpush
@endsection
