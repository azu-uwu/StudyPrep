@extends('layouts.admin', ['active' => 'ngan-hang-cau-hoi'])

@section('title', 'Nhập câu hỏi hàng loạt | StudyPrep')

@section('top_breadcrumb')
    <span>Hệ thống</span>
    <span class="crumb-arrow">></span>
    <a href="{{ route('admin.questions.index') }}" style="color: inherit; text-decoration: none;">Ngân hàng câu hỏi</a>
    <span class="crumb-arrow">></span>
    <span style="color: var(--admin-primary); font-weight: 600;">Nhập câu hỏi hàng loạt</span>
@endsection

@section('content')
@php
    /** @var \Illuminate\Support\Collection<int, \App\Models\TestForm> $testOptions */
    $testOptions = $availableTests ?? collect();
@endphp

<style>
    .bi-card-body {
        padding: 24px;
    }
    .bi-split-grid {
        display: grid;
        grid-template-columns: 3fr 2fr;
        gap: 24px;
        align-items: start;
    }
    @media (max-width: 960px) {
        .bi-split-grid {
            grid-template-columns: 1fr;
        }
    }
    .bi-dropzone {
        position: relative;
        border: 1.5px dashed #cbd5e1;
        border-radius: 12px;
        background: #f8fafc;
        padding: 24px 20px;
        text-align: center;
        transition: border-color 0.15s ease, background 0.15s ease;
    }
    .bi-dropzone.is-dragover {
        border-color: #0F62FE;
        background: #eff6ff;
    }
    .bi-dropzone.has-file {
        border-color: #0F62FE;
        background: #eef2ff;
    }
    .bi-dropzone-sm {
        padding: 18px 18px;
        text-align: left;
    }
    .bi-file-chip {
        display: none;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        margin-top: 10px;
        padding: 8px 12px;
        border-radius: 8px;
        background: #ffffff;
        border: 1px solid #bfdbfe;
        font-size: 13px;
        font-weight: 600;
        color: #1B365D;
    }
    .bi-file-chip.visible {
        display: flex;
    }
    .bi-clear-btn {
        border: none;
        background: #fee2e2;
        color: #b91c1c;
        width: 22px;
        height: 22px;
        border-radius: 999px;
        font-size: 14px;
        font-weight: 700;
        line-height: 1;
        cursor: pointer;
        flex-shrink: 0;
    }
    .bi-field-group {
        margin-bottom: 14px;
    }
    .bi-label {
        display: block;
        font-size: 12.5px;
        font-weight: 700;
        color: #1B365D;
        margin-bottom: 6px;
    }
    .bi-hint {
        font-size: 12px;
        color: #64748b;
        margin: 4px 0 0 0;
        line-height: 1.45;
    }
    .qbank-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 16px;
        margin-bottom: 24px;
        flex-wrap: wrap;
    }
    .qbank-title {
        font-size: 22px;
        font-weight: 700;
        color: #1B365D;
        margin: 0 0 4px 0;
        line-height: 1.3;
    }
    .qbank-subtitle {
        font-size: 13.5px;
        color: #64748b;
        margin: 0;
    }
    .qbank-header-actions {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-shrink: 0;
    }
    .btn-header-outline {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 8px 14px;
        font-size: 13px;
        font-weight: 600;
        color: #1B365D;
        background: #ffffff;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        cursor: pointer;
        text-decoration: none;
        white-space: nowrap;
        transition: all 0.15s ease;
    }
    .btn-header-outline:hover {
        background: #f8fafc;
        border-color: #0F62FE;
        color: #0F62FE;
    }
    .btn-header-outline.download {
        background: #1B365D;
        border-color: #1B365D;
        color: #ffffff;
    }
    .btn-header-outline.download:hover {
        background: #0F62FE;
        border-color: #0F62FE;
        color: #ffffff;
    }
    .sample-menu-item {
        display: block;
        padding: 8px 12px;
        border-radius: 8px;
        font-size: 13px;
        font-weight: 600;
        color: #334155;
        text-decoration: none;
        transition: background 0.15s;
    }
    .sample-menu-item:hover {
        background: #f1f5f9;
        color: #0F62FE;
    }
</style>

<div class="qbank-page">
    {{-- Header 1 hàng ngang chuẩn Admin --}}
    <div class="qbank-header">
        <div>
            <h1 class="qbank-title">Nhập câu hỏi hàng loạt</h1>
            <p class="qbank-subtitle">Tải lên đề thi (.docx, .xlsx, .csv, .pdf) để phân tích thuần thuật toán và đối chiếu trước khi lưu vào Ngân hàng đề.</p>
        </div>

        <div class="qbank-header-actions">
            {{-- Dropdown Tải file mẫu --}}
            <div style="position: relative; display: inline-block;">
                <button type="button"
                        class="btn-header-outline download"
                        onclick="event.stopPropagation(); var m = document.getElementById('biSampleMenu'); m.style.display = (m.style.display === 'block') ? 'none' : 'block';">
                    <span>Tải file mẫu ▾</span>
                </button>
                <div id="biSampleMenu" style="display: none; position: absolute; right: 0; top: calc(100% + 6px); min-width: 190px; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; box-shadow: 0 12px 30px rgba(15, 23, 42, 0.12); padding: 6px; z-index: 60;">
                    <a href="{{ route('admin.questions.sample-docx', ['skill' => 'listening']) }}" class="sample-menu-item">Mẫu Listening (.docx)</a>
                    <a href="{{ route('admin.questions.sample-docx', ['skill' => 'reading']) }}" class="sample-menu-item">Mẫu Reading (.docx)</a>
                    <a href="{{ route('admin.questions.sample-docx', ['skill' => 'speaking']) }}" class="sample-menu-item">Mẫu Speaking (.docx)</a>
                    <a href="{{ route('admin.questions.sample-docx', ['skill' => 'writing']) }}" class="sample-menu-item">Mẫu Writing (.docx)</a>
                    <div style="height: 1px; background: #e2e8f0; margin: 4px 0;"></div>
                    <a href="{{ route('admin.questions.sample-docx', ['skill' => 'all']) }}" class="sample-menu-item" style="color: #047857;">Mẫu Full L&amp;R</a>
                </div>
            </div>

            {{-- Nút Quay lại --}}
            <a href="{{ route('admin.questions.index') }}" class="btn-header-outline">
                <span>&larr; Quay lại danh sách</span>
            </a>
        </div>
    </div>

    @if (session('success'))
        <div class="alert-admin-success" style="display: flex; align-items: center; gap: 10px; background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; padding: 12px 16px; border-radius: 12px; margin-bottom: 18px; font-size: 13.5px;">
            <span>{{ session('success') }}</span>
        </div>
    @endif

    @if (isset($errors) && $errors->any())
        <div class="alert-admin-error" style="background: #fee2e2; border: 1px solid #fecaca; color: #991b1b; padding: 12px 16px; border-radius: 12px; margin-bottom: 18px; font-size: 13.5px;">
            <strong>Đã có lỗi xảy ra:</strong>
            <ul style="margin: 6px 0 0 18px; padding: 0;">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- 1 Form Card thống nhất duy nhất (Unified Bulk Import) --}}
    <div class="qbank-card" style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 16px; overflow: hidden;">
        <div style="padding: 16px 24px; border-bottom: 1px solid #e2e8f0; background: #f8fafc; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
            <div style="font-size: 14.5px; font-weight: 700; color: #1B365D;">
                Tải lên Tệp Đề Thi &amp; Đáp Án (Tự động phân luồng Word / Excel / CSV / PDF)
            </div>
        </div>

        <div class="bi-card-body">
            <form id="bulkImportForm" action="{{ route('admin.questions.import.unified-preview') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="bi-split-grid">
                    {{-- Cột trái (60%): 2 vùng tải tệp thống nhất --}}
                    <div style="display: flex; flex-direction: column; gap: 16px;">
                        {{-- Ô 1: Tệp đề thi chính * --}}
                        <div class="bi-dropzone" id="mainExamDropzone">
                            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#0F62FE" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" style="margin: 0 auto 10px; display: block;">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                <polyline points="14 2 14 8 20 8"></polyline>
                                <line x1="12" y1="18" x2="12" y2="12"></line>
                                <line x1="9" y1="15" x2="15" y2="15"></line>
                            </svg>
                            <label class="bi-label" for="mainExamInput" style="font-size: 14px; margin-bottom: 4px;">
                                Tệp đề thi chính <span style="color: #dc2626;">*</span>
                            </label>
                            <p class="bi-hint" style="margin-bottom: 12px;">
                                Kéo thả hoặc chọn 1 tệp định dạng <strong>.docx</strong> (Word), <strong>.xlsx</strong> (Excel), <strong>.csv</strong> hoặc <strong>.pdf</strong>.
                            </p>
                            <input type="file"
                                   name="import_file"
                                   id="mainExamInput"
                                   accept=".docx,.xlsx,.csv,.pdf"
                                   required
                                   class="form-control-admin"
                                   style="max-width: 380px; margin: 0 auto; background: #ffffff;"
                                   onchange="handleBiFileChange(this, 'mainExamChip', 'mainExamName', 'mainExamDropzone')">

                            <div class="bi-file-chip" id="mainExamChip">
                                <span id="mainExamName"></span>
                                <button type="button" class="bi-clear-btn" onclick="clearBiFile('mainExamInput', 'mainExamChip', 'mainExamDropzone')" title="Bỏ chọn file">&times;</button>
                            </div>
                        </div>

                        {{-- Ô 2: Tệp Đáp án & Lời giải (Tùy chọn) --}}
                        <div class="bi-dropzone bi-dropzone-sm" id="answerFileDropzone">
                            <label class="bi-label" for="answerFileInput" style="margin-bottom: 4px;">
                                Tệp Đáp án &amp; Lời giải <span style="color: #64748b; font-weight: 500;">(Tùy chọn)</span>
                            </label>
                            <p class="bi-hint" style="margin-bottom: 10px;">
                                Nếu có file đáp án/lời giải rời thì tải lên để hệ thống tự động ghép theo số thứ tự câu; có thể để trống nếu đã có sẵn trong file đề hoặc bổ sung ở bước kiểm tra. (Chấp nhận <strong>.pdf, .docx, .xlsx, .csv, .zip</strong>)
                            </p>
                            <input type="file"
                                   name="answer_file"
                                   id="answerFileInput"
                                   accept=".pdf,.docx,.xlsx,.csv,.zip"
                                   class="form-control-admin"
                                   style="width: 100%; background: #ffffff;"
                                   onchange="handleBiFileChange(this, 'answerFileChip', 'answerFileName', 'answerFileDropzone')">

                            <div class="bi-file-chip" id="answerFileChip">
                                <span id="answerFileName"></span>
                                <button type="button" class="bi-clear-btn" onclick="clearBiFile('answerFileInput', 'answerFileChip', 'answerFileDropzone')" title="Bỏ chọn file">&times;</button>
                            </div>
                        </div>
                    </div>

                    {{-- Cột phải (40%): Cấu hình & 1 nút hành động duy nhất --}}
                    <div>
                        <div class="bi-field-group">
                            <label class="bi-label" for="importScopeSelect">Phạm vi / Kỹ năng nhận diện</label>
                            <select name="import_scope" id="importScopeSelect" class="form-control-admin" style="width: 100%;">
                                @include('admin.questions.partials.import-scope-options')
                            </select>
                        </div>

                        <div class="bi-field-group">
                            <label class="bi-label" for="targetTestSelect">Gắn vào đề thi (Tùy chọn)</label>
                            <select name="target_test_id" id="targetTestSelect" class="form-control-admin" style="width: 100%;">
                                <option value="">-- Chỉ lưu vào ngân hàng câu hỏi --</option>
                                @foreach ($testOptions as $testOption)
                                    <option value="{{ $testOption->test_form_id }}" {{ (string) old('target_test_id') === (string) $testOption->test_form_id ? 'selected' : '' }}>
                                        [{{ str_replace(['—', '–'], '-', $testOption->test_code) }}] {{ $testOption->title }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="bi-field-group">
                            <label class="bi-label" for="publishStatusSelect">Trạng thái sau khi duyệt</label>
                            <select name="publish_status" id="publishStatusSelect" class="form-control-admin" style="width: 100%;">
                                <option value="ACTIVE" {{ old('publish_status', 'ACTIVE') === 'ACTIVE' ? 'selected' : '' }}>Xuất bản ngay (ACTIVE)</option>
                                <option value="DRAFT" {{ old('publish_status') === 'DRAFT' ? 'selected' : '' }}>Lưu bản nháp (DRAFT)</option>
                            </select>
                        </div>

                        <div style="padding-top: 8px;">
                            <button type="submit" class="btn-admin-primary" style="width: 100%; justify-content: center; padding: 11px 18px; font-size: 14px; background: #0F62FE; border-color: #0F62FE;">
                                <span>Phân tích &amp; Kiểm tra đề</span>
                            </button>
                        </div>
                    </div>
                </div>
                    </form>
        </div>
    </div>
</div>

{{-- Loading Overlay với bộ đếm giây trực quan --}}
<div id="biLoadingOverlay" style="display: none; position: fixed; inset: 0; z-index: 9999; background: rgba(15, 23, 42, 0.55); backdrop-filter: blur(3px); align-items: center; justify-content: center; padding: 20px;">
    <div style="background: #ffffff; border-radius: 16px; padding: 28px 32px; max-width: 440px; width: 100%; box-shadow: 0 20px 45px rgba(15, 23, 42, 0.25); text-align: center; border: 1px solid #dbeafe;">
        <div style="width: 48px; height: 48px; margin: 0 auto 14px; border: 4px solid #dbeafe; border-top-color: #0F62FE; border-radius: 50%; animation: biSpin 0.8s linear infinite;"></div>
        <div style="font-size: 16px; font-weight: 800; color: #1B365D; margin-bottom: 6px;">Đang tải tệp lên và bóc tách dữ liệu đề thi...</div>
        <div style="font-size: 13px; color: #475569; line-height: 1.5; margin-bottom: 14px;">Vui lòng chờ trong giây lát </div>
        <div style="height: 8px; background: #eff6ff; border-radius: 999px; overflow: hidden; margin-bottom: 10px;">
            <div id="biLoadingBar" style="height: 100%; width: 35%; background: linear-gradient(90deg, #0F62FE, #3b82f6); border-radius: 999px; transition: width 0.4s ease;"></div>
        </div>
        <div style="font-size: 12.5px; font-weight: 700; color: #0F62FE;">Thời gian xử lý: <span id="biLoadingTimer">0s</span></div>
    </div>
</div>
<style>@keyframes biSpin { to { transform: rotate(360deg); } }</style>

@push('scripts')
<script>
    function handleBiFileChange(input, chipId, nameId, zoneId) {
        var chip = document.getElementById(chipId);
        var nameEl = document.getElementById(nameId);
        var zone = document.getElementById(zoneId);
        var file = input && input.files && input.files[0] ? input.files[0] : null;

        if (file) {
            if (nameEl) nameEl.textContent = file.name;
            if (chip) chip.classList.add('visible');
            if (zone) zone.classList.add('has-file');
        } else {
            if (nameEl) nameEl.textContent = '';
            if (chip) chip.classList.remove('visible');
            if (zone) zone.classList.remove('has-file');
        }
    }

    function clearBiFile(inputId, chipId, zoneId) {
        var input = document.getElementById(inputId);
        var chip = document.getElementById(chipId);
        var zone = document.getElementById(zoneId);
        if (input) input.value = '';
        if (chip) chip.classList.remove('visible');
        if (zone) zone.classList.remove('has-file');
    }

    function bindDropzone(zoneId, inputId, chipId, nameId) {
        var zone = document.getElementById(zoneId);
        var input = document.getElementById(inputId);
        if (!zone || !input) return;

        zone.addEventListener('dragover', function (e) {
            e.preventDefault();
            zone.classList.add('is-dragover');
        });
        zone.addEventListener('dragleave', function () {
            zone.classList.remove('is-dragover');
        });
        zone.addEventListener('drop', function (e) {
            e.preventDefault();
            zone.classList.remove('is-dragover');
            if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
                input.files = e.dataTransfer.files;
                handleBiFileChange(input, chipId, nameId, zoneId);
            }
        });
    }

    bindDropzone('mainExamDropzone', 'mainExamInput', 'mainExamChip', 'mainExamName');
    bindDropzone('answerFileDropzone', 'answerFileInput', 'answerFileChip', 'answerFileName');

    document.addEventListener('click', function () {
        var menu = document.getElementById('biSampleMenu');
        if (menu) menu.style.display = 'none';
    });

    var biForm = document.getElementById('bulkImportForm');
    if (biForm) {
        biForm.addEventListener('submit', function () {
            var overlay = document.getElementById('biLoadingOverlay');
            var timerEl = document.getElementById('biLoadingTimer');
            var barEl = document.getElementById('biLoadingBar');
            if (overlay) overlay.style.display = 'flex';
            var sec = 0;
            setInterval(function () {
                sec++;
                if (timerEl) timerEl.textContent = sec + 's';
                if (barEl) barEl.style.width = Math.min(94, 35 + sec * 5) + '%';
            }, 1000);
        });
    }
</script>
@endpush
@endsection
