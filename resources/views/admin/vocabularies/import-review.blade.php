@extends('layouts.admin')

@section('title', 'Kiểm duyệt Từ vựng trước khi Lưu')

@section('breadcrumb')
    <a href="{{ route('admin.dashboard') }}" style="color: #64748b; text-decoration: none;">Admin</a>
    <span style="margin: 0 8px; color: #cbd5e1;">/</span>
    <a href="{{ route('admin.vocabularies.index') }}" style="color: #64748b; text-decoration: none;">Từ vựng &amp; Flashcards</a>
    <span style="margin: 0 8px; color: #cbd5e1;">/</span>
    <a href="{{ route('admin.vocabularies.import-view') }}" style="color: #64748b; text-decoration: none;">Nhập hàng loạt</a>
    <span style="margin: 0 8px; color: #cbd5e1;">/</span>
    <span style="color: #4f46e5; font-weight: 700;">Kiểm duyệt Staging</span>
@endsection

@section('content')
<div class="admin-container" style="padding: 20px 24px 40px 24px; max-width: 1480px; margin: 0 auto;">
    <form method="POST" action="{{ route('admin.vocabularies.import.commit', ['batchId' => $batchId]) }}" id="vocabStagingReviewForm">
        @csrf
        <input type="hidden" name="items_json" id="itemsJsonInput" value="">

        {{-- Header --}}
        <div style="display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap; margin-bottom: 16px;">
            <div>
                <h1 style="font-size: 22px; font-weight: 800; color: #0f172a; margin: 0 0 6px 0;">
                    Kiểm duyệt Dữ liệu Từ vựng (Staging Review)
                </h1>
                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; font-size: 13px; color: #475569;">
                    <span style="background: #eef2ff; color: #4338ca; padding: 3px 10px; border-radius: 999px; font-weight: 700;">
                        Tệp: {{ $staging['source_filename'] ?? 'upload' }}
                    </span>
                    <span style="background: #f1f5f9; color: #0f172a; padding: 3px 10px; border-radius: 999px; font-weight: 700;">
                        Tổng số dòng: <span id="headerTotalItemsCount">{{ number_format(count($staging['items'] ?? [])) }}</span>
                    </span>
                    @if (! empty($staging['deduplicated_in_file']))
                        <span style="background: #ecfeff; color: #0e7490; border: 1px solid #a5f3fc; padding: 3px 10px; border-radius: 999px; font-weight: 700;">
                            Đã gộp {{ number_format((int) $staging['deduplicated_in_file']) }} bản sao trùng trong file
                        </span>
                    @endif
                    @if ($warningCount > 0)
                        <span id="headerWarningBadge" style="background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; padding: 3px 10px; border-radius: 999px; font-weight: 700;">
                            {{ number_format($warningCount) }} dòng cần kiểm tra (thiếu nghĩa hoặc trùng từ trong bộ thẻ)
                        </span>
                    @else
                        <span style="background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; padding: 3px 10px; border-radius: 999px; font-weight: 700;">
                            Tất cả dòng hợp lệ
                        </span>
                    @endif
                </div>
            </div>

            <div style="display: flex; align-items: center; gap: 10px; flex-shrink: 0;">
                <a href="{{ route('admin.vocabularies.import-view') }}" class="btn-admin-action" style="text-decoration: none; padding: 9px 14px; border-radius: 10px; border: 1px solid #cbd5e1; background: #fff; color: #334155; font-weight: 700; font-size: 13.5px;">
                    &larr; Tải file khác
                </a>
                <button type="submit" id="btnSubmitStagingReview" style="padding: 10px 20px; border-radius: 10px; border: none; background: #4f46e5; color: #fff; font-weight: 800; font-size: 14px; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 4px 12px rgba(79, 70, 229, 0.25);">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="20 6 9 17 4 12"></polyline>
                    </svg>
                    <span>Duyệt &amp; Lưu vào CSDL</span>
                </button>
            </div>
        </div>

        {{-- Thanh tùy chọn TTS trước khi duyệt --}}
        <div style="background: #f0f9ff; border: 1px solid #bae6fd; border-radius: 12px; padding: 11px 16px; margin-bottom: 12px; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
            <label style="display: inline-flex; align-items: center; gap: 8px; font-size: 13.5px; font-weight: 700; color: #0c4a6e; cursor: pointer; margin: 0;">
                <input type="checkbox" name="auto_generate_tts" value="1" style="width: 17px; height: 17px; accent-color: #0284c7;">
                <span>Tự động sinh Audio TTS cho từ chưa có âm thanh khi duyệt</span>
            </label>
            <span style="font-size: 12.5px; color: #0369a1;">
                Dữ liệu hiện chỉ nằm ở bản nháp Staging và chỉ ghi vào MySQL trong giao dịch khi bạn bấm <strong>Duyệt &amp; Lưu</strong>.
            </span>
        </div>

        {{-- Thanh lọc nhanh + Nút dọn nhanh + Tìm kiếm --}}
        <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 12px 16px; margin-bottom: 12px; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <button type="button" class="srev-filter-pill active" data-filter="all" onclick="setStagingFilter('all')" style="padding: 6px 12px; border-radius: 999px; border: 1px solid #c7d2fe; background: #eef2ff; color: #4338ca; font-size: 12.5px; font-weight: 700; cursor: pointer;">
                    Tất cả (<span id="countFilterAll">0</span>)
                </button>
                <button type="button" class="srev-filter-pill" data-filter="missing" onclick="setStagingFilter('missing')" style="padding: 6px 12px; border-radius: 999px; border: 1px solid #fecaca; background: #fff; color: #dc2626; font-size: 12.5px; font-weight: 700; cursor: pointer;">
                    Từ lỗi / thiếu nghĩa (<span id="countFilterMissing">0</span>)
                </button>
                <button type="button" class="srev-filter-pill" data-filter="duplicate" onclick="setStagingFilter('duplicate')" style="padding: 6px 12px; border-radius: 999px; border: 1px solid #fed7aa; background: #fff; color: #c2410c; font-size: 12.5px; font-weight: 700; cursor: pointer;">
                    Từ trùng (<span id="countFilterDuplicate">0</span>)
                </button>

                <span style="color: #cbd5e1; margin: 0 2px;">|</span>

                <button type="button" id="btnPurgeMissing" onclick="purgeMissingMeaningItems()" style="padding: 6px 12px; border-radius: 8px; border: 1px solid #fecaca; background: #fef2f2; color: #b91c1c; font-size: 12.5px; font-weight: 700; cursor: pointer;">
                    Xóa tất cả từ lỗi / thiếu nghĩa
                </button>
                <button type="button" id="btnPurgeDuplicate" onclick="purgeDuplicateItems()" style="display: none; padding: 6px 12px; border-radius: 8px; border: 1px solid #fed7aa; background: #fff7ed; color: #c2410c; font-size: 12.5px; font-weight: 700; cursor: pointer;">
                    Xóa tất cả từ trùng
                </button>
            </div>

            <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                <input type="text" id="stagingSearchInput" placeholder="Tìm nhanh từ vựng hoặc nghĩa..." oninput="onStagingSearchInput()" style="padding: 7px 12px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 13px; min-width: 230px;">
                <span id="stagingPageSummary" style="font-size: 12.5px; color: #64748b; font-weight: 600;"></span>
            </div>
        </div>

        {{-- Thanh thao tác hàng loạt khi có dòng được chọn --}}
        <div id="stagingBulkBar" style="display: none; background: #eef2ff; border: 1px solid #c7d2fe; border-radius: 12px; padding: 10px 16px; margin-bottom: 12px; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
            <div style="display: flex; align-items: center; gap: 10px; font-size: 13px; font-weight: 700; color: #312e81;">
                <span id="stagingSelectedLabel">Đã chọn 0 dòng</span>
                <button type="button" id="btnSelectAllFiltered" onclick="selectAllFilteredStaging()" style="background: none; border: none; color: #4338ca; font-weight: 800; text-decoration: underline; cursor: pointer; padding: 0;">
                    Chọn tất cả kết quả đang lọc
                </button>
                <button type="button" onclick="clearStagingSelection()" style="background: none; border: none; color: #64748b; font-weight: 700; text-decoration: underline; cursor: pointer; padding: 0;">
                    Bỏ chọn
                </button>
            </div>

            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <select id="bulkTopicTargetSelect" style="padding: 6px 10px; border: 1px solid #a5b4fc; border-radius: 8px; background: #fff; font-size: 13px; font-weight: 600;">
                    @foreach ($topics as $t)
                        <option value="{{ $t->topic_id }}">{{ $t->name }}</option>
                    @endforeach
                </select>
                <button type="button" onclick="applyBulkTopicChange()" style="padding: 7px 13px; border-radius: 8px; border: 1px solid #4f46e5; background: #fff; color: #4338ca; font-size: 13px; font-weight: 700; cursor: pointer;">
                    Đổi bộ thẻ (Topic) hàng loạt
                </button>
                <button type="button" id="btnDeleteSelectedStaging" onclick="deleteSelectedStagingItems()" style="padding: 7px 14px; border-radius: 8px; border: none; background: #dc2626; color: #fff; font-size: 13px; font-weight: 700; cursor: pointer;">
                    Xóa đã chọn (0)
                </button>
            </div>
        </div>

        {{-- Bảng sửa trực tiếp từng dòng (sticky WORD trái + sticky Thao tác phải) --}}
        <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; overflow: hidden; box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);">
            <div class="table-responsive" style="overflow-x: auto; position: relative;">
                <table style="width: 100%; border-collapse: separate; border-spacing: 0; min-width: 1320px; font-size: 13px;">
                    <thead>
                        <tr style="background: #f8fafc; text-align: left; color: #475569; font-size: 11.5px; text-transform: uppercase;">
                            <th style="padding: 12px 10px; width: 44px; text-align: center; border-bottom: 1px solid #e2e8f0;">
                                <input type="checkbox" id="stagingSelectPageCheckbox" onchange="toggleSelectCurrentStagingPage(this.checked)" title="Chọn tất cả trang này" style="width: 16px; height: 16px; cursor: pointer;">
                            </th>
                            <th style="padding: 12px 10px; min-width: 175px; position: sticky; left: 0; z-index: 3; background: #f8fafc; border-bottom: 1px solid #e2e8f0; border-right: 1px solid #e2e8f0;">
                                Từ vựng (Word)
                            </th>
                            <th style="padding: 12px 10px; min-width: 140px; border-bottom: 1px solid #e2e8f0;">IPA</th>
                            <th style="padding: 12px 10px; min-width: 120px; border-bottom: 1px solid #e2e8f0;">Từ loại</th>
                            <th style="padding: 12px 10px; min-width: 90px; border-bottom: 1px solid #e2e8f0;">Level</th>
                            <th style="padding: 12px 10px; min-width: 220px; border-bottom: 1px solid #e2e8f0;">Nghĩa (Meaning)</th>
                            <th style="padding: 12px 10px; min-width: 220px; border-bottom: 1px solid #e2e8f0;">Ví dụ tiếng Anh</th>
                            <th style="padding: 12px 10px; min-width: 200px; border-bottom: 1px solid #e2e8f0;">Dịch ví dụ</th>
                            <th style="padding: 12px 10px; min-width: 175px; border-bottom: 1px solid #e2e8f0;">Bộ thẻ (Topic)</th>
                            <th style="padding: 12px 10px; width: 78px; text-align: center; position: sticky; right: 0; z-index: 3; background: #f8fafc; border-bottom: 1px solid #e2e8f0; border-left: 1px solid #e2e8f0;">
                                Thao tác
                            </th>
                        </tr>
                    </thead>
                    <tbody id="stagingReviewTableBody"></tbody>
                </table>
            </div>

            {{-- Phân trang client-side --}}
            <div style="padding: 12px 16px; border-top: 1px solid #e2e8f0; background: #f8fafc; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                <div id="stagingPaginationInfo" style="font-size: 13px; color: #475569;"></div>
                <div style="display: flex; align-items: center; gap: 8px;">
                    <button type="button" id="btnStagingPrevPage" onclick="changeStagingPage(-1)" style="padding: 6px 12px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; color: #334155; font-weight: 700; cursor: pointer;">
                        &larr; Trang trước
                    </button>
                    <span id="stagingPageNumberLabel" style="font-size: 13px; font-weight: 700; color: #0f172a;"></span>
                    <button type="button" id="btnStagingNextPage" onclick="changeStagingPage(1)" style="padding: 6px 12px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; color: #334155; font-weight: 700; cursor: pointer;">
                        Trang sau &rarr;
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>

<script type="application/json" id="stagingItemsData">{!! json_encode($staging['items'] ?? [], JSON_UNESCAPED_UNICODE) !!}</script>
<script type="application/json" id="stagingTopicsData">{!! json_encode($topics ?? [], JSON_UNESCAPED_UNICODE) !!}</script>

@push('scripts')
<script>
    (function () {
        var PER_PAGE = 100;
        var currentFilter = 'all';
        var currentSearch = '';
        var currentPage = 1;
        var selectedIndices = new Set();

        var rawItemsNode = document.getElementById('stagingItemsData');
        var rawTopicsNode = document.getElementById('stagingTopicsData');

        window.stagingItems = rawItemsNode ? JSON.parse(rawItemsNode.textContent || '[]') : [];
        window.stagingTopics = rawTopicsNode ? JSON.parse(rawTopicsNode.textContent || '[]') : [];

        function escapeHtml(str) {
            return String(str == null ? '' : str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function getFilteredIndices() {
            var q = currentSearch.trim().toLowerCase();
            var indices = [];
            for (var i = 0; i < window.stagingItems.length; i++) {
                var item = window.stagingItems[i];
                var isMissing = !String(item.meaning || '').trim();
                var isDup = Boolean(item.duplicate_in_topic);

                if (currentFilter === 'missing' && !isMissing) continue;
                if (currentFilter === 'duplicate' && !isDup) continue;

                if (q !== '') {
                    var hay = (String(item.word || '') + ' ' + String(item.meaning || '') + ' ' + String(item.example_en || '')).toLowerCase();
                    if (hay.indexOf(q) === -1) continue;
                }
                indices.push(i);
            }
            return indices;
        }

        function updateFilterCounts() {
            var missing = 0;
            var dup = 0;
            for (var i = 0; i < window.stagingItems.length; i++) {
                var item = window.stagingItems[i];
                if (!String(item.meaning || '').trim()) missing++;
                if (item.duplicate_in_topic) dup++;
            }
            var elAll = document.getElementById('countFilterAll');
            var elMis = document.getElementById('countFilterMissing');
            var elDup = document.getElementById('countFilterDuplicate');
            var hdrTotal = document.getElementById('headerTotalItemsCount');
            var btnPurgeMissing = document.getElementById('btnPurgeMissing');
            var btnPurgeDup = document.getElementById('btnPurgeDuplicate');

            if (elAll) elAll.textContent = String(window.stagingItems.length);
            if (elMis) elMis.textContent = String(missing);
            if (elDup) elDup.textContent = String(dup);
            if (hdrTotal) hdrTotal.textContent = String(window.stagingItems.length);
            if (btnPurgeMissing) btnPurgeMissing.style.display = missing > 0 ? 'inline-block' : 'none';
            if (btnPurgeDup) btnPurgeDup.style.display = dup > 0 ? 'inline-block' : 'none';
        }

        function updateBulkBar() {
            var bar = document.getElementById('stagingBulkBar');
            var lbl = document.getElementById('stagingSelectedLabel');
            var delBtn = document.getElementById('btnDeleteSelectedStaging');
            var count = selectedIndices.size;

            if (bar) bar.style.display = count > 0 ? 'flex' : 'none';
            if (lbl) lbl.textContent = 'Đã chọn ' + count + ' dòng';
            if (delBtn) delBtn.textContent = 'Xóa đã chọn (' + count + ')';
        }

        window.setStagingFilter = function (filter) {
            currentFilter = filter;
            currentPage = 1;
            document.querySelectorAll('.srev-filter-pill').forEach(function (btn) {
                var isActive = btn.dataset.filter === filter;
                btn.style.background = isActive ? '#eef2ff' : '#fff';
            });
            renderStagingTable();
        };

        window.onStagingSearchInput = function () {
            var input = document.getElementById('stagingSearchInput');
            currentSearch = input ? input.value : '';
            currentPage = 1;
            renderStagingTable();
        };

        window.changeStagingPage = function (delta) {
            var filtered = getFilteredIndices();
            var totalPages = Math.max(1, Math.ceil(filtered.length / PER_PAGE));
            var next = currentPage + delta;
            if (next < 1 || next > totalPages) return;
            currentPage = next;
            renderStagingTable();
        };

        window.syncStagingField = function (idx, field, value) {
            if (!window.stagingItems[idx]) return;
            if (field === 'topic_id') {
                window.stagingItems[idx].topic_id = Number(value);
                return;
            }
            window.stagingItems[idx][field] = value;
            if (field === 'meaning') {
                window.stagingItems[idx].missing_meaning = !String(value || '').trim();
                updateFilterCounts();
            }
        };

        window.toggleStagingRowSelection = function (idx, checked) {
            if (checked) {
                selectedIndices.add(idx);
            } else {
                selectedIndices.delete(idx);
            }
            updateBulkBar();
            syncHeaderSelectCheckbox();
        };

        window.toggleSelectCurrentStagingPage = function (checked) {
            var filtered = getFilteredIndices();
            var start = (currentPage - 1) * PER_PAGE;
            var end = Math.min(start + PER_PAGE, filtered.length);
            for (var pos = start; pos < end; pos++) {
                var idx = filtered[pos];
                if (checked) {
                    selectedIndices.add(idx);
                } else {
                    selectedIndices.delete(idx);
                }
            }
            renderStagingTable();
        };

        window.selectAllFilteredStaging = function () {
            var filtered = getFilteredIndices();
            for (var i = 0; i < filtered.length; i++) {
                selectedIndices.add(filtered[i]);
            }
            renderStagingTable();
        };

        window.clearStagingSelection = function () {
            selectedIndices.clear();
            renderStagingTable();
        };

        window.deleteSingleStagingRow = function (idx) {
            if (!window.stagingItems[idx]) return;
            window.stagingItems.splice(idx, 1);

            var nextSelected = new Set();
            selectedIndices.forEach(function (selIdx) {
                if (selIdx < idx) nextSelected.add(selIdx);
                else if (selIdx > idx) nextSelected.add(selIdx - 1);
            });
            selectedIndices = nextSelected;
            renderStagingTable();
        };

        window.deleteSelectedStagingItems = function () {
            if (selectedIndices.size === 0) return;
            if (!confirm('Xóa ' + selectedIndices.size + ' dòng đã chọn khỏi danh sách kiểm duyệt?')) return;

            window.stagingItems = window.stagingItems.filter(function (_, idx) {
                return !selectedIndices.has(idx);
            });
            selectedIndices.clear();
            renderStagingTable();
        };

        window.applyBulkTopicChange = function () {
            if (selectedIndices.size === 0) return;
            var sel = document.getElementById('bulkTopicTargetSelect');
            var targetTopicId = sel ? Number(sel.value) : 0;
            if (!targetTopicId) return;

            selectedIndices.forEach(function (idx) {
                if (window.stagingItems[idx]) {
                    window.stagingItems[idx].topic_id = targetTopicId;
                }
            });
            renderStagingTable();
        };

        window.purgeMissingMeaningItems = function () {
            var count = window.stagingItems.filter(function (item) {
                return !String(item.meaning || '').trim();
            }).length;
            if (count === 0) return;
            if (!confirm('Xóa nhanh toàn bộ ' + count + ' từ bị thiếu nghĩa?')) return;

            window.stagingItems = window.stagingItems.filter(function (item) {
                return String(item.meaning || '').trim() !== '';
            });
            selectedIndices.clear();
            currentPage = 1;
            renderStagingTable();
        };

        window.purgeDuplicateItems = function () {
            var count = window.stagingItems.filter(function (item) {
                return Boolean(item.duplicate_in_topic);
            }).length;
            if (count === 0) return;
            if (!confirm('Xóa nhanh toàn bộ ' + count + ' từ trùng trong bộ thẻ?')) return;

            window.stagingItems = window.stagingItems.filter(function (item) {
                return !item.duplicate_in_topic;
            });
            selectedIndices.clear();
            currentPage = 1;
            renderStagingTable();
        };

        function syncHeaderSelectCheckbox() {
            var master = document.getElementById('stagingSelectPageCheckbox');
            if (!master) return;
            var filtered = getFilteredIndices();
            var start = (currentPage - 1) * PER_PAGE;
            var end = Math.min(start + PER_PAGE, filtered.length);
            if (end <= start) {
                master.checked = false;
                return;
            }
            var allChecked = true;
            for (var pos = start; pos < end; pos++) {
                if (!selectedIndices.has(filtered[pos])) {
                    allChecked = false;
                    break;
                }
            }
            master.checked = allChecked;
        }

        function buildTopicOptions(selectedTopicId) {
            var html = '';
            for (var t = 0; t < window.stagingTopics.length; t++) {
                var tp = window.stagingTopics[t];
                var sel = Number(selectedTopicId) === Number(tp.topic_id) ? ' selected' : '';
                html += '<option value="' + escapeHtml(tp.topic_id) + '"' + sel + '>' + escapeHtml(tp.name) + '</option>';
            }
            return html;
        }

        function renderStagingTable() {
            updateFilterCounts();
            updateBulkBar();

            var tbody = document.getElementById('stagingReviewTableBody');
            if (!tbody) return;

            var filtered = getFilteredIndices();
            var total = filtered.length;
            var totalPages = Math.max(1, Math.ceil(total / PER_PAGE));
            if (currentPage > totalPages) currentPage = totalPages;

            var start = (currentPage - 1) * PER_PAGE;
            var end = Math.min(start + PER_PAGE, total);

            var rowsHtml = '';
            if (total === 0) {
                rowsHtml = '<tr><td colspan="10" style="padding: 32px; text-align: center; color: #64748b;">Không có dòng từ vựng nào khớp điều kiện lọc.</td></tr>';
            } else {
                for (var pos = start; pos < end; pos++) {
                    var idx = filtered[pos];
                    var item = window.stagingItems[idx];
                    var isMissing = !String(item.meaning || '').trim();
                    var isDup = Boolean(item.duplicate_in_topic);
                    var hasWarn = isMissing || isDup;
                    var rowBg = hasWarn ? '#fef2f2' : '#ffffff';
                    var isChecked = selectedIndices.has(idx);

                    rowsHtml += '<tr style="background: ' + rowBg + ';">'
                        + '<td style="padding: 10px; text-align: center; vertical-align: top; border-bottom: 1px solid #f1f5f9;">'
                        + '<input type="checkbox" ' + (isChecked ? 'checked' : '') + ' onchange="toggleStagingRowSelection(' + idx + ', this.checked)" style="width: 16px; height: 16px; margin-top: 6px; cursor: pointer;">'
                        + '<div style="font-size: 11px; color: #94a3b8; margin-top: 4px;">#' + (idx + 1) + '</div>'
                        + '</td>'
                        + '<td style="padding: 8px 8px; vertical-align: top; position: sticky; left: 0; z-index: 2; background: ' + rowBg + '; border-bottom: 1px solid #f1f5f9; border-right: 1px solid #e2e8f0;">'
                        + '<input type="text" data-staging-input="1" value="' + escapeHtml(item.word) + '" oninput="syncStagingField(' + idx + ', \'word\', this.value)" style="width: 100%; padding: 6px 8px; border: 1px solid ' + (isDup ? '#ef4444' : '#cbd5e1') + '; border-radius: 7px; font-weight: 700;">'
                        + (isDup ? '<div style="color: #dc2626; font-size: 11px; font-weight: 700; margin-top: 3px;">Trùng từ trong bộ thẻ</div>' : '')
                        + '</td>'
                        + '<td style="padding: 8px 6px; vertical-align: top; border-bottom: 1px solid #f1f5f9;">'
                        + '<input type="text" data-staging-input="1" value="' + escapeHtml(item.ipa) + '" oninput="syncStagingField(' + idx + ', \'ipa\', this.value)" style="width: 100%; padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 7px;">'
                        + '</td>'
                        + '<td style="padding: 8px 6px; vertical-align: top; border-bottom: 1px solid #f1f5f9;">'
                        + '<input type="text" data-staging-input="1" value="' + escapeHtml(item.part_of_speech || 'Từ vựng') + '" oninput="syncStagingField(' + idx + ', \'part_of_speech\', this.value)" style="width: 100%; padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 7px;">'
                        + '</td>'
                        + '<td style="padding: 8px 6px; vertical-align: top; border-bottom: 1px solid #f1f5f9;">'
                        + '<input type="text" data-staging-input="1" value="' + escapeHtml(item.level || '650+') + '" oninput="syncStagingField(' + idx + ', \'level\', this.value)" style="width: 100%; padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 7px;">'
                        + '</td>'
                        + '<td style="padding: 8px 6px; vertical-align: top; border-bottom: 1px solid #f1f5f9;">'
                        + '<input type="text" data-staging-input="1" value="' + escapeHtml(item.meaning) + '" oninput="syncStagingField(' + idx + ', \'meaning\', this.value)" style="width: 100%; padding: 6px 8px; border: 1px solid ' + (isMissing ? '#ef4444' : '#cbd5e1') + '; border-radius: 7px;">'
                        + (isMissing ? '<div style="color: #dc2626; font-size: 11px; font-weight: 700; margin-top: 3px;">Thiếu nghĩa tiếng Việt</div>' : '')
                        + '</td>'
                        + '<td style="padding: 8px 6px; vertical-align: top; border-bottom: 1px solid #f1f5f9;">'
                        + '<input type="text" data-staging-input="1" value="' + escapeHtml(item.example_en) + '" oninput="syncStagingField(' + idx + ', \'example_en\', this.value)" style="width: 100%; padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 7px;">'
                        + '</td>'
                        + '<td style="padding: 8px 6px; vertical-align: top; border-bottom: 1px solid #f1f5f9;">'
                        + '<input type="text" data-staging-input="1" value="' + escapeHtml(item.example_vi) + '" oninput="syncStagingField(' + idx + ', \'example_vi\', this.value)" style="width: 100%; padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 7px;">'
                        + '</td>'
                        + '<td style="padding: 8px 6px; vertical-align: top; border-bottom: 1px solid #f1f5f9;">'
                        + '<select data-staging-input="1" onchange="syncStagingField(' + idx + ', \'topic_id\', this.value)" style="width: 100%; padding: 6px 8px; border: 1px solid #cbd5e1; border-radius: 7px; background: #fff;">'
                        + buildTopicOptions(item.topic_id)
                        + '</select>'
                        + '</td>'
                        + '<td style="padding: 8px 6px; text-align: center; vertical-align: top; position: sticky; right: 0; z-index: 2; background: #ffffff; border-bottom: 1px solid #f1f5f9; border-left: 1px solid #e2e8f0;">'
                        + '<button type="button" onclick="deleteSingleStagingRow(' + idx + ')" title="Xóa dòng này" style="width: 32px; height: 32px; border-radius: 8px; border: 1px solid #fecaca; background: #fef2f2; color: #dc2626; display: inline-flex; align-items: center; justify-content: center; cursor: pointer;">'
                        + '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>'
                        + '</button>'
                        + '</td>'
                        + '</tr>';
                }
            }

            tbody.innerHTML = rowsHtml;
            syncHeaderSelectCheckbox();

            var infoEl = document.getElementById('stagingPaginationInfo');
            var pageLbl = document.getElementById('stagingPageNumberLabel');
            var summaryEl = document.getElementById('stagingPageSummary');
            var prevBtn = document.getElementById('btnStagingPrevPage');
            var nextBtn = document.getElementById('btnStagingNextPage');

            if (infoEl) {
                infoEl.textContent = total === 0
                    ? '0 dòng'
                    : ('Hiển thị ' + (start + 1) + '–' + end + ' / ' + total + ' dòng');
            }
            if (pageLbl) pageLbl.textContent = 'Trang ' + currentPage + ' / ' + totalPages;
            if (summaryEl) summaryEl.textContent = '100 từ/trang • Trang ' + currentPage + '/' + totalPages;
            if (prevBtn) {
                prevBtn.disabled = currentPage <= 1;
                prevBtn.style.opacity = currentPage <= 1 ? '0.45' : '1';
            }
            if (nextBtn) {
                nextBtn.disabled = currentPage >= totalPages;
                nextBtn.style.opacity = currentPage >= totalPages ? '0.45' : '1';
            }
        }

        var form = document.getElementById('vocabStagingReviewForm');
        if (form) {
            form.addEventListener('submit', function () {
                var hidden = document.getElementById('itemsJsonInput');
                if (hidden) {
                    hidden.value = JSON.stringify(window.stagingItems || []);
                }
                var tbody = document.getElementById('stagingReviewTableBody');
                if (tbody) {
                    tbody.querySelectorAll('input, select, textarea').forEach(function (el) {
                        el.disabled = true;
                    });
                }
                var btn = document.getElementById('btnSubmitStagingReview');
                if (btn) btn.disabled = true;
            });
        }

        renderStagingTable();
    })();
</script>
@endpush
@endsection
