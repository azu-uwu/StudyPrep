<x-layouts.app active="cai-thien" title="StudyPrep - Cải thiện">

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/pages/cai-thien.css') }}">
@endpush

{{-- ===== KHUNG CHÍNH TRANG CẢI THIỆN ===== --}}
<div id="ctMainWrapper">

{{-- ===== TIÊU ĐỀ TRANG (Đồng bộ chuẩn hệ thống StudyPrep) ===== --}}
<div class="ct-page-header-row">
    <h1 class="ct-page-title">Cải thiện</h1>
</div>

{{-- ===== HÀNG 2 THẺ THỐNG KÊ TỔNG HỢP ===== --}}
<div class="ct-stats-grid">
    {{-- Thẻ 1: Tổng câu sai --}}
    <div class="ct-stat-card" id="ctStatCardWrong">
        <div class="ct-stat-content">
            <p class="ct-stat-label">Tổng câu sai</p>
            <div class="ct-stat-value-wrap">
                <span class="ct-stat-number ct-stat-number--danger" id="statWrongCount">{{ $totalWrongCount ?? 0 }}</span>
                <span class="ct-stat-unit" id="statWrongUnit">câu</span>
            </div>
        </div>
        <div class="ct-stat-icon-wrap ct-stat-icon-wrap--amber">
            <svg viewBox="0 0 24 24" fill="currentColor">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8l-6-6zm1 6V3.5L18.5 8H15zM8 12h8v2H8v-2zm0 4h5v2H8v-2z"/>
            </svg>
        </div>
    </div>

    {{-- Thẻ 2: Điểm yếu nhất --}}
    @php
        $weakestPointName = 'Chưa xác định';
        $weakestPointBadge = 'Chưa có dữ liệu phân tích';
        $weakestBadgeClass = 'ct-stat-badge--neutral';

        if (!empty($analysisResult['has_analysis'])) {
            $allWeak = $analysisResult['weak_points'] ?? [];
            if (!empty($allWeak)) {
                $top1 = $allWeak[0];
                $weakestPointName = $top1['title'] ?? 'Điểm yếu';
                $pmStr = $top1['part_mastery'] !== null ? round((float)$top1['part_mastery'], 1).'%' : '---';
                $weakestPointBadge = 'Part ' . ($top1['part'] ?? '') . ' · ' . $pmStr;
                $weakestBadgeClass = 'ct-stat-badge--danger';
            } else {
                $weakestPointName = 'Không có điểm yếu';
                $weakestPointBadge = 'Độ thành thạo >= 60%';
                $weakestBadgeClass = 'ct-stat-badge--success';
            }
        }
    @endphp
    <div class="ct-stat-card ct-stat-card--danger" id="ctStatCardWeakness">
        <div class="ct-stat-content">
            <p class="ct-stat-label">Điểm yếu nhất</p>
            <div class="ct-stat-value-wrap">
                <span class="ct-stat-number ct-stat-number--danger" id="statWeaknessName" style="font-size: 20px;">{{ $weakestPointName }}</span>
                <span class="ct-stat-badge {{ $weakestBadgeClass }}" id="statWeaknessBadge">{{ $weakestPointBadge }}</span>
            </div>
        </div>
        <div class="ct-stat-icon-wrap ct-stat-icon-wrap--red" id="statWeaknessIconWrap">
            <svg viewBox="0 0 24 24" fill="currentColor">
                <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>
            </svg>
        </div>
    </div>
</div>

{{-- ===== BỘ CHUYỂN ĐỔI TAB: MẶC ĐỊNH LÀ "CÂU SAI" ===== --}}
<div class="ct-segmented-switcher-wrap">
    <div class="ct-segmented-switcher" role="tablist">
        {{-- Tab 1: Câu sai (Mặc định active) --}}
        <button type="button" class="ct-switcher-tab is-active" id="tab-btn-wrong" onclick="switchImproveTab('wrong')">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <rect x="3" y="3" width="18" height="18" rx="2" ry="2"/>
                <line x1="9" y1="9" x2="15" y2="15"/>
                <line x1="15" y1="9" x2="9" y2="15"/>
            </svg>
            <span>Câu sai</span>
        </button>

        {{-- Tab 2: Điểm yếu --}}
        <button type="button" class="ct-switcher-tab ct-switcher-tab--weakness" id="tab-btn-weakness" onclick="switchImproveTab('weakness')">
            <svg viewBox="0 0 24 24" fill="currentColor">
                <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>
            </svg>
            <span>Điểm yếu</span>
        </button>
    </div>
</div>

{{-- =========================================================================
     TAB CONTENT 1: CÂU SAI (TỔNG HỢP THEO PART, CÓ "XEM KẾT QUẢ" VÀ "LÀM LẠI")
     ========================================================================= --}}
<div id="view-wrong" class="ct-tab-view is-active">

    {{-- Trạng thái CÓ DỮ LIỆU: Một khung card chung chứa danh sách Part phân cách nhẹ --}}
    <div class="ct-wrong-card-group" id="ctWrongDataContainer" style="{{ ($totalWrongCount ?? 0) > 0 ? '' : 'display: none;' }}">
        @if(!empty($wrongParts))
            @foreach($wrongParts as $part)
                <div class="ct-wrong-part-row" data-part="{{ $part['part_number'] }}" data-section="{{ $part['section_code'] }}">
                    <div class="ct-wrong-part-left">
                        <div class="ct-part-icon" style="background: {{ $part['icon_bg'] }};">
                            {!! $part['icon_svg'] !!}
                        </div>
                        <div class="ct-wrong-part-info">
                            <h3 class="ct-wrong-part-title">{{ $part['display_title'] }}</h3>
                            <p class="ct-wrong-part-count">Số câu sai: <span class="ct-wrong-num">{{ $part['wrong_count'] }}</span></p>
                            <button type="button" class="ct-link-view-result" onclick="openPartResult('{{ $part['section_key'] }}')">Xem kết quả</button>
                        </div>
                    </div>
                    <div class="ct-wrong-part-actions">
                        <x-button variant="primary" size="small" type="button" onclick="goToRedoSetup('{{ $part['section_key'] }}', {{ $part['wrong_count'] }})">
                            Làm lại
                        </x-button>
                    </div>
                </div>
            @endforeach
        @endif
    </div>

    {{-- Trạng thái CHƯA CÓ DỮ LIỆU (EMPTY STATE) --}}
    <div class="ct-empty-state-box" id="ctWrongEmptyState" style="{{ ($totalWrongCount ?? 0) > 0 ? 'display: none;' : '' }}">
        <div class="ct-empty-state-icon">
            <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                <polyline points="22 4 12 14.01 9 11.01"/>
            </svg>
        </div>
        <h3 class="ct-empty-state-title">Hiện chưa có câu sai</h3>
        <p class="ct-empty-state-desc">Hãy luyện tập hoặc làm đề thi thử để kiểm tra kiến thức và cải thiện kỹ năng của bạn.</p>
        <div class="ct-empty-state-actions">
            <x-button variant="primary" size="medium" href="{{ url('/luyen-tap') }}">
                Luyện tập
            </x-button>
            <x-button variant="neutral" size="medium" href="{{ url('/thi-thu') }}">
                Thi thử
            </x-button>
        </div>
    </div>

</div>

{{-- =========================================================================
     TAB CONTENT 2: ĐIỂM YẾU (KẾT NỐI AI ANALYSIS SNAPSHOT - BE-023.3)
     ========================================================================= --}}
@php
    $hasAnalysis = !empty($analysisResult['has_analysis']);
    $allWeakPoints = $hasAnalysis ? ($analysisResult['weak_points'] ?? []) : [];
    $allRecommendations = $hasAnalysis ? ($analysisResult['recommendations'] ?? []) : [];

    // Ánh xạ recommendations theo part, skill_code, weakness_code (Section 10.2)
    $recsMap = [];
    foreach ($allRecommendations as $rec) {
        $mapKey = ($rec['part'] ?? '') . '_' . ($rec['skill_code'] ?? '') . '_' . ($rec['weakness_code'] ?? '');
        $recsMap[$mapKey] = $rec;
    }

    $totalWeakCount = count($allWeakPoints);
    $listeningWeakCount = count(array_filter($allWeakPoints, fn($w) => ($w['skill_code'] ?? '') === 'LISTENING'));
    $readingWeakCount = count(array_filter($allWeakPoints, fn($w) => ($w['skill_code'] ?? '') === 'READING'));

    $priorityWeak = $totalWeakCount > 0 ? $allWeakPoints[0] : null;
    $remainingWeak = $totalWeakCount > 1 ? array_slice($allWeakPoints, 1) : [];
@endphp

<div id="view-weakness" class="ct-tab-view" style="display: none;">

    {{-- 1. Hàng bộ lọc kỹ năng: Tất cả | Nghe | Đọc --}}
    <div class="ct-filter-pills-row" id="ctWeaknessFilterRow">
        <button type="button" class="ct-filter-pill is-active" data-filter="all" onclick="filterWeakness('all', this)">
            <svg viewBox="0 0 24 24" fill="currentColor">
                <rect x="3" y="3" width="7" height="7" rx="1.5"/>
                <rect x="14" y="3" width="7" height="7" rx="1.5"/>
                <rect x="3" y="14" width="7" height="7" rx="1.5"/>
                <rect x="14" y="14" width="7" height="7" rx="1.5"/>
            </svg>
            <span>Tất cả</span>
            <span class="ct-pill-badge" id="badgeCountAll">{{ $totalWeakCount }}</span>
        </button>

        <button type="button" class="ct-filter-pill" data-filter="listen" onclick="filterWeakness('listen', this)">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M3 18v-6a9 9 0 0 1 18 0v6"/>
                <path d="M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3zM3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3z"/>
            </svg>
            <span>Nghe</span>
            <span class="ct-pill-badge" id="badgeCountListen">{{ $listeningWeakCount }}</span>
        </button>

        <button type="button" class="ct-filter-pill" data-filter="read" onclick="filterWeakness('read', this)">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/>
                <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>
            </svg>
            <span>Đọc</span>
            <span class="ct-pill-badge" id="badgeCountRead">{{ $readingWeakCount }}</span>
        </button>
    </div>

    {{-- 2. Tiêu đề phân mục: ⚡ Điểm yếu cần được cải thiện | TOP N & Tìm hiểu thêm --}}
    <div class="ct-section-meta-header" id="ctWeaknessMetaHeader">
        <h2 class="ct-section-meta-title">
            <svg viewBox="0 0 24 24" fill="currentColor">
                <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>
            </svg>
            <span>Điểm yếu cần được cải thiện | <span class="ct-top-highlight" id="ctWeaknessTopLabel">TOP {{ $totalWeakCount }}</span></span>
        </h2>
        <a href="javascript:void(0)" class="ct-learn-more-link" onclick="openLearnMoreModal()" data-sp-modal-open="ct-info-modal">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="10"/>
                <line x1="12" y1="16" x2="12" y2="12"/>
                <line x1="12" y1="8" x2="12.01" y2="8"/>
            </svg>
            <span>Tìm hiểu thêm</span>
        </a>
    </div>

    {{-- Trạng thái 1: CHƯA TỪNG PHÂN TÍCH AI (Section 11) --}}
    @if(!$hasAnalysis)
        <div class="ct-empty-state-box" id="ctWeaknessEmptyState">
            <div class="ct-empty-state-icon">
                <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>
                </svg>
            </div>
            <h3 class="ct-empty-state-title">Chưa có kết quả phân tích năng lực AI</h3>
            <p class="ct-empty-state-desc">Bạn chưa có kết quả phân tích năng lực AI. Hãy thực hiện phân tích để nhận diện các điểm yếu và nhận đề xuất luyện tập phù hợp.</p>
            <div class="ct-empty-state-actions">
                <x-button variant="primary" size="medium" href="{{ url('/phan-tich#section-diem-yeu') }}">
                    Đến trang Phân tích &rarr;
                </x-button>
            </div>
        </div>

    {{-- Trạng thái 2: ĐÃ PHÂN TÍCH NHƯNG KHÔNG CÓ ĐIỂM YẾU DƯỚI NGƯỠNG (M < 60) --}}
    @elseif($totalWeakCount === 0)
        <div class="ct-empty-state-box" id="ctWeaknessNoWeakState" style="border-color: #86EFAC; background: #F0FDF4;">
            <div class="ct-empty-state-icon" style="color: #16A34A;">
                <svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                    <polyline points="22 4 12 14.01 9 11.01"/>
                </svg>
            </div>
            <h3 class="ct-empty-state-title" style="color: #166534;">Không có điểm yếu dưới ngưỡng cần cải thiện</h3>
            <p class="ct-empty-state-desc" style="color: #15803D;">Độ thành thạo của bạn trên các phần thi đã làm đều đạt từ 60% trở lên. Bạn đang có nền tảng kiến thức khá vững vàng!</p>
            @if(!empty($allRecommendations))
                <div style="margin: 16px auto 20px; max-width: 600px; text-align: left; background: #FFFFFF; border-radius: 12px; padding: 16px; border: 1px solid #BBF7D0;">
                    <div style="font-size: 13.5px; font-weight: 800; color: #166534; margin-bottom: 8px;">Đề xuất duy trì &amp; củng cố kiến thức:</div>
                    @foreach($allRecommendations as $rec)
                        <div style="font-size: 13px; color: #374151; margin-bottom: 6px; line-height: 1.45;">
                            • Part {{ $rec['part'] }}: {{ $rec['suggestion'] }}
                        </div>
                    @endforeach
                </div>
            @endif
            <div class="ct-empty-state-actions">
                <x-button variant="primary" size="medium" href="{{ url('/luyen-tap') }}">
                    Tiếp tục luyện tập &rarr;
                </x-button>
            </div>
        </div>

    {{-- Trạng thái 3: CÓ ĐIỂM YẾU HỢP LỆ (Section 10.1) --}}
    @else
        <div id="ctWeaknessDataContainer">

            {{-- 3. Điểm yếu cần ưu tiên nhất (Rank 1): Hiển thị trong Card nền đỏ viền đỏ nhẹ --}}
            @if($priorityWeak)
                @php
                    $pSkill = ($priorityWeak['skill_code'] ?? '') === 'LISTENING' ? 'listen' : 'read';
                    $pSkillLabel = ($priorityWeak['skill_code'] ?? '') === 'LISTENING' ? 'NGHE' : 'ĐỌC';
                    $pPart = (int) ($priorityWeak['part'] ?? 1);
                    $pRank = (int) ($priorityWeak['rank'] ?? 1);
                    $pRecKey = $pPart . '_' . ($priorityWeak['skill_code'] ?? '') . '_' . ($priorityWeak['weakness_code'] ?? '');
                    $pRec = $recsMap[$pRecKey] ?? null;
                    $pPracticeUrl = $pSkill === 'listen' ? url('/luyen-tap/nghe?part=' . $pPart) : url('/luyen-tap/doc?part=' . $pPart);
                    $pMasteryStr = $priorityWeak['part_mastery'] !== null ? round((float) $priorityWeak['part_mastery'], 1) . '%' : '---';
                @endphp
                <div class="ct-weakness-priority-card" id="ctWeaknessPriorityWrap" data-skill="{{ $pSkill }}" data-part="{{ $pPart }}">
                    <div class="ct-weakness-left">
                        <div class="ct-rank-circle ct-rank-circle--red" id="priorityRankNum">{{ $pRank }}</div>
                        <div class="ct-weakness-details">
                            <span class="ct-weakness-tag" id="priorityMetaTag">
                                {{ $pSkillLabel }} · PART {{ $pPart }}
                                <span class="pt-badge-level {{ ($priorityWeak['analysis_level'] ?? '') === 'DETAILED' ? 'pt-badge-level--detailed' : 'pt-badge-level--general' }}" style="margin-left: 6px;">
                                    {{ ($priorityWeak['analysis_level'] ?? '') === 'DETAILED' ? 'Chi tiết' : 'Tổng quan' }}
                                </span>
                            </span>
                            <h3 class="ct-weakness-title" id="priorityTitle">{{ $priorityWeak['title'] ?? 'Điểm yếu' }}</h3>
                            @if(!empty($priorityWeak['reason']))
                                <p class="ct-weakness-reason">{{ $priorityWeak['reason'] }}</p>
                            @endif
                            <p class="ct-weakness-proficiency" id="priorityProficiency">Độ thành thạo Part {{ $pPart }}: {{ $pMasteryStr }}</p>
                            @if(!empty($pRec['suggestion']))
                                <div class="ct-weakness-rec-box">
                                    <strong>💡 Đề xuất:</strong> {{ $pRec['suggestion'] }}
                                    @if(!empty($pRec['recommended_count']))
                                        (Gợi ý: {{ $pRec['recommended_count'] }} câu)
                                    @endif
                                </div>
                            @else
                                <div class="ct-weakness-rec-box">
                                    <strong>💡 Hướng dẫn luyện tập:</strong> Luyện tập thêm các câu hỏi thuộc Part {{ $pPart }} để củng cố kiến thức và cải thiện độ thành thạo.
                                </div>
                            @endif
                        </div>
                    </div>
                    <div class="ct-weakness-actions">
                        <x-button variant="danger" size="small" href="{{ $pPracticeUrl }}" id="priorityActionBtn">
                            Luyện ngay &rarr;
                        </x-button>
                    </div>
                </div>
            @endif

            {{-- 4. Các điểm yếu còn lại (Rank 2 trở đi): Đặt chung trong Card có đường phân cách nhẹ --}}
            @if(!empty($remainingWeak))
                <div class="ct-weakness-grouped-card" id="ctWeaknessGroupedCard">
                    @foreach($remainingWeak as $rWeak)
                        @php
                            $rSkill = ($rWeak['skill_code'] ?? '') === 'LISTENING' ? 'listen' : 'read';
                            $rSkillLabel = ($rWeak['skill_code'] ?? '') === 'LISTENING' ? 'NGHE' : 'ĐỌC';
                            $rPart = (int) ($rWeak['part'] ?? 1);
                            $rRank = (int) ($rWeak['rank'] ?? ($loop->index + 2));
                            $rRecKey = $rPart . '_' . ($rWeak['skill_code'] ?? '') . '_' . ($rWeak['weakness_code'] ?? '');
                            $rRec = $recsMap[$rRecKey] ?? null;
                            $rPracticeUrl = $rSkill === 'listen' ? url('/luyen-tap/nghe?part=' . $rPart) : url('/luyen-tap/doc?part=' . $rPart);
                            $rMasteryStr = $rWeak['part_mastery'] !== null ? round((float) $rWeak['part_mastery'], 1) . '%' : '---';
                        @endphp
                        <div class="ct-weakness-row" data-skill="{{ $rSkill }}" data-part="{{ $rPart }}">
                            <div class="ct-weakness-left">
                                <div class="ct-rank-circle ct-rank-circle--red">{{ $rRank }}</div>
                                <div class="ct-weakness-details">
                                    <span class="ct-weakness-tag">
                                        {{ $rSkillLabel }} · PART {{ $rPart }}
                                        <span class="pt-badge-level {{ ($rWeak['analysis_level'] ?? '') === 'DETAILED' ? 'pt-badge-level--detailed' : 'pt-badge-level--general' }}" style="margin-left: 6px;">
                                            {{ ($rWeak['analysis_level'] ?? '') === 'DETAILED' ? 'Chi tiết' : 'Tổng quan' }}
                                        </span>
                                    </span>
                                    <h3 class="ct-weakness-title">{{ $rWeak['title'] ?? 'Điểm yếu' }}</h3>
                                    @if(!empty($rWeak['reason']))
                                        <p class="ct-weakness-reason">{{ $rWeak['reason'] }}</p>
                                    @endif
                                    <p class="ct-weakness-proficiency">Độ thành thạo Part {{ $rPart }}: {{ $rMasteryStr }}</p>
                                    @if(!empty($rRec['suggestion']))
                                        <div class="ct-weakness-rec-box">
                                            <strong>💡 Đề xuất:</strong> {{ $rRec['suggestion'] }}
                                            @if(!empty($rRec['recommended_count']))
                                                (Gợi ý: {{ $rRec['recommended_count'] }} câu)
                                            @endif
                                        </div>
                                    @else
                                        <div class="ct-weakness-rec-box">
                                            <strong>💡 Hướng dẫn luyện tập:</strong> Luyện tập thêm các câu hỏi thuộc Part {{ $rPart }} để củng cố kiến thức và cải thiện độ thành thạo.
                                        </div>
                                    @endif
                                </div>
                            </div>
                            <div class="ct-weakness-actions">
                                <x-button variant="danger" size="small" href="{{ $rPracticeUrl }}">
                                    Luyện
                                </x-button>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

        </div>
    @endif

</div>

</div> {{-- ĐÓNG #ctMainWrapper --}}

{{-- =========================================================================
     GIAO DIỆN XEM KẾT QUẢ BÀI LUYỆN (KHỚP ẢNH 2)
     Hiển thị khi bấm "Xem kết quả" ở bất kỳ Part nào trong danh sách câu sai
     ========================================================================= --}}
<div id="ctResultView" class="ct-result-view" style="display: none;">
    <div class="ct-result-topbar">
        <button type="button" class="ct-result-close-btn" onclick="closePartResult()" aria-label="Quay lại trang Cải thiện" title="Quay lại">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <line x1="18" y1="6" x2="6" y2="18"></line>
                <line x1="6" y1="6" x2="18" y2="18"></line>
            </svg>
        </button>
    </div>

    <div class="ct-result-heading">
        <div class="ct-result-eyebrow">KẾT QUẢ CÂU SAI TÍCH LŨY</div>
        <h1 class="ct-result-title" id="ctResultMainTitle">Part 1 — Nghe</h1>
    </div>

    {{-- Thanh Tabs lọc: Tất cả | Câu đúng | Câu sai | Chưa trả lời --}}
    <div class="ct-result-tabs" role="tablist">
        <button type="button" class="ct-result-tab-btn is-active" data-filter="all" onclick="filterResultQuestions('all', this)">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <line x1="8" y1="6" x2="21" y2="6"></line>
                <line x1="8" y1="12" x2="21" y2="12"></line>
                <line x1="8" y1="18" x2="21" y2="18"></line>
                <line x1="3" y1="6" x2="3.01" y2="6"></line>
                <line x1="3" y1="12" x2="3.01" y2="12"></line>
                <line x1="3" y1="18" x2="3.01" y2="18"></line>
            </svg>
            <span>Tất cả</span>
            <span class="ct-result-tab-badge" id="badgeResultAll">22</span>
        </button>

        <button type="button" class="ct-result-tab-btn" data-filter="correct" onclick="filterResultQuestions('correct', this)">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <polyline points="20 6 9 17 4 12"></polyline>
            </svg>
            <span>Câu đúng</span>
            <span class="ct-result-tab-badge" id="badgeResultCorrect">0</span>
        </button>

        <button type="button" class="ct-result-tab-btn" data-filter="incorrect" onclick="filterResultQuestions('incorrect', this)">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <line x1="18" y1="6" x2="6" y2="18"></line>
                <line x1="6" y1="6" x2="18" y2="18"></line>
            </svg>
            <span>Câu sai</span>
            <span class="ct-result-tab-badge" id="badgeResultIncorrect">22</span>
        </button>

        <button type="button" class="ct-result-tab-btn" data-filter="unanswered" onclick="filterResultQuestions('unanswered', this)">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="10"></circle>
                <line x1="12" y1="8" x2="12" y2="12"></line>
                <line x1="12" y1="16" x2="12.01" y2="16"></line>
            </svg>
            <span>Chưa trả lời</span>
            <span class="ct-result-tab-badge" id="badgeResultUnanswered">0</span>
        </button>
    </div>

    {{-- Khung hiển thị danh sách câu hỏi của Part (Ảnh 2) --}}
    <div class="ct-result-part-card">
        <div class="ct-result-part-header" onclick="toggleResultAccordion()">
            <h3 class="ct-result-part-title" id="ctResultCardTitle">Part 1: Mô tả hình</h3>
            <div class="ct-result-header-right">
                <span class="ct-result-pct-pill">0%</span>
                <span class="ct-result-score-text" id="ctResultScoreText">0/22 Câu đúng</span>
                <button type="button" class="ct-result-accordion-btn" id="ctResultAccordionBtn" aria-label="Thu gọn hoặc mở rộng danh sách">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="18 15 12 9 6 15"></polyline>
                    </svg>
                </button>
            </div>
        </div>

        <div class="ct-result-part-body" id="ctResultQuestionsBody">
            {{-- Đổ dữ liệu động các câu hỏi qua JS --}}
        </div>
        <div class="ct-result-empty-filter" id="ctResultEmptyFilter">
            Không có câu hỏi nào thuộc phân loại này trong danh sách câu sai đã lưu.
        </div>
    </div>

    {{-- Nút hành động ở cuối --}}
    <div class="ct-result-bottom-actions">
        <x-button variant="success" size="large" type="button" id="ctResultRedoBtn" onclick="redoFromCurrentResult()">
            ÔN LẠI CÁC CÂU NÀY &rarr;
        </x-button>
        <x-button variant="neutral" size="large" type="button" onclick="closePartResult()">
            Quay lại Cải thiện
        </x-button>
    </div>
</div>

{{-- ===== MODAL "TÌM HIỂU THÊM" (TÁI SỬ DỤNG COMPONENT X-MODAL) ===== --}}
<x-modal id="ct-info-modal" title="Thuật toán xếp hạng Điểm yếu" maxWidth="500px">
    <p style="font-size: 14px; line-height: 1.6; color: var(--sp-text-body, #334155); margin: 0 0 16px;">
        Sau này StudyPrep sẽ sử dụng AI để tự động tổng hợp và phân tích kết quả bài thi thử của bạn nhằm xác định chính xác các điểm yếu cụ thể theo từng dạng bài và từng Part.
    </p>
    <ul style="font-size: 13.5px; color: var(--sp-text-body, #334155); line-height: 1.6; padding-left: 20px; margin: 0 0 20px;">
        <li style="margin-bottom: 6px;"><strong style="color: var(--sp-danger, #DC2626);">Thành thạo &lt; 60%:</strong> Báo động đỏ, cần ưu tiên luyện tập ngay để không bị trừ điểm đáng tiếc.</li>
        <li style="margin-bottom: 6px;"><strong style="color: var(--sp-warning, #D97706);">Thành thạo 60% - 85%:</strong> Đang tiến bộ, cần làm thêm 10-15 câu để củng cố phản xạ.</li>
        <li><strong style="color: var(--sp-success, #059669);">Thành thạo &gt; 85%:</strong> Đã vững kỹ năng.</li>
    </ul>

    <x-slot:actions>
        <x-button variant="primary" size="medium" data-sp-modal-close type="button" onclick="closeLearnMoreModal()" style="width: 100%;">
            Đã hiểu
        </x-button>
    </x-slot:actions>
</x-modal>

@push('scripts')
<script>
    /**
     * Dữ liệu các câu sai theo Part được đổ từ Backend
     */
    window.WRONG_PARTS_DATA = @json($wrongPartsDetails ?? []);
    let currentResultKey = null;

    /**
     * Hàm an toàn mã hóa HTML
     */
    function escapeHtml(text) {
        if (!text) return '';
        var map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };
        return String(text).replace(/[&<>"']/g, function(m) { return map[m]; });
    }

    /**
     * Điều hướng sang trang chọn số câu ôn lại
     */
    function goToRedoSetup(sectionKey, wrongCount) {
        var info = window.WRONG_PARTS_DATA[sectionKey];
        var baseUrl = info ? info.redo_url : "{{ url('/luyen-tap/doc') }}";
        var count = wrongCount || (info ? info.count : 0);
        var partNum = info ? info.part_number : sectionKey;
        var sectionId = info ? info.section_id : '';

        window.location.href = baseUrl + '?part=' + partNum + '&mode=review&wrong=' + count + (sectionId ? '&section_id=' + sectionId : '');
    }

    /**
     * Mở giao diện xem kết quả câu sai của Part
     */
    function openPartResult(sectionKey) {
        var info = window.WRONG_PARTS_DATA[sectionKey];
        if (!info) {
            // Thử tìm theo part_number nếu truyền số (1..7)
            var foundKey = Object.keys(window.WRONG_PARTS_DATA).find(function(k) {
                return String(window.WRONG_PARTS_DATA[k].part_number) === String(sectionKey)
                    || String(window.WRONG_PARTS_DATA[k].section_id) === String(sectionKey)
                    || String(window.WRONG_PARTS_DATA[k].section_code) === String(sectionKey);
            });
            if (foundKey) {
                info = window.WRONG_PARTS_DATA[foundKey];
                sectionKey = foundKey;
            }
        }

        if (!info) return;

        currentResultKey = sectionKey;

        // Cập nhật Tiêu đề
        document.getElementById('ctResultMainTitle').textContent = info.header_title;
        document.getElementById('ctResultCardTitle').textContent = info.display_title;

        // Cập nhật Badges số lượng
        document.getElementById('badgeResultAll').textContent = info.count;
        document.getElementById('badgeResultIncorrect').textContent = info.count;
        document.getElementById('badgeResultCorrect').textContent = '0';
        document.getElementById('badgeResultUnanswered').textContent = '0';

        // Cập nhật Điểm số & Tỉ lệ đúng
        document.getElementById('ctResultScoreText').textContent = '0/' + info.count + ' Câu đúng';
        document.getElementById('ctResultRedoBtn').innerHTML = '<span>ÔN LẠI ' + info.count + ' CÂU NÀY &rarr;</span>';

        // Reset các tab filter
        document.querySelectorAll('.ct-result-tab-btn').forEach(function(b) { b.classList.remove('is-active'); });
        var firstTab = document.querySelector('.ct-result-tab-btn[data-filter="all"]');
        if (firstTab) firstTab.classList.add('is-active');

        // Render danh sách câu hỏi thật từ CSDL
        renderResultQuestions(info.questions);

        // Chuyển view: Ẩn trang chính Cải thiện, hiện View kết quả
        document.getElementById('ctMainWrapper').style.display = 'none';
        document.getElementById('ctResultView').style.display = 'block';

        // Cập nhật URL (?result_part=X)
        var newUrl = new URL(window.location);
        newUrl.searchParams.set('result_part', sectionKey);
        window.history.pushState({ result_part: sectionKey }, '', newUrl);

        // Cuộn mượt lên đầu
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    /**
     * Đóng giao diện xem kết quả, quay lại trang Cải thiện
     */
    function closePartResult() {
        document.getElementById('ctResultView').style.display = 'none';
        document.getElementById('ctMainWrapper').style.display = 'block';

        var newUrl = new URL(window.location);
        newUrl.searchParams.delete('result_part');
        window.history.pushState({}, '', newUrl.pathname);

        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    /**
     * Thu gọn hoặc mở rộng accordion danh sách câu hỏi
     */
    function toggleResultAccordion() {
        var body = document.getElementById('ctResultQuestionsBody');
        var btn = document.getElementById('ctResultAccordionBtn');
        if (body.style.display === 'none') {
            body.style.display = 'block';
            btn.classList.remove('is-collapsed');
        } else {
            body.style.display = 'none';
            btn.classList.add('is-collapsed');
        }
    }

    /**
     * Lọc danh sách câu hỏi theo tab (Tất cả / Câu đúng / Câu sai / Chưa trả lời)
     */
    function filterResultQuestions(filter, btn) {
        document.querySelectorAll('.ct-result-tab-btn').forEach(function(b) { b.classList.remove('is-active'); });
        if (btn) btn.classList.add('is-active');

        var body = document.getElementById('ctResultQuestionsBody');
        var emptyMsg = document.getElementById('ctResultEmptyFilter');

        if (filter === 'correct' || filter === 'unanswered') {
            body.style.display = 'none';
            emptyMsg.style.display = 'block';
        } else {
            body.style.display = 'block';
            emptyMsg.style.display = 'none';
        }
    }

    /**
     * Ôn lại các câu sai của Part hiện tại từ giao diện kết quả
     */
    function redoFromCurrentResult() {
        if (!currentResultKey) return;
        var info = window.WRONG_PARTS_DATA[currentResultKey];
        if (info) {
            goToRedoSetup(currentResultKey, info.count);
        }
    }

    /**
     * Mở / đóng chi tiết giải thích một câu hỏi
     */
    function toggleResultQuestionDetail(index) {
        var detail = document.getElementById('ctQDetail_' + index);
        var chevron = document.getElementById('ctQChevron_' + index);
        if (!detail) return;

        if (detail.classList.contains('is-open')) {
            detail.classList.remove('is-open');
            if (chevron) chevron.classList.remove('is-open');
        } else {
            detail.classList.add('is-open');
            if (chevron) chevron.classList.add('is-open');
        }
    }

    /**
     * Đổ danh sách câu hỏi thật vào View Kết quả
     */
    function renderResultQuestions(questions) {
        var container = document.getElementById('ctResultQuestionsBody');
        if (!container) return;

        if (!questions || questions.length === 0) {
            container.innerHTML = '<div style="padding: 24px; text-align: center; color: #64748B;">Không có câu hỏi nào.</div>';
            return;
        }

        var html = '';
        questions.forEach(function(q, idx) {
            var num = idx + 1;
            var optionsList = ['A', 'B', 'C', 'D'];
            if (q.options && typeof q.options === 'object') {
                optionsList = Object.keys(q.options).sort();
            }

            var optionCirclesHtml = '';
            optionsList.forEach(function(opt) {
                var cls = 'ct-result-opt-circle--neutral';
                if (opt === q.user_answer) {
                    cls = 'ct-result-opt-circle--user-wrong';
                } else if (opt === q.correct_answer) {
                    cls = 'ct-result-opt-circle--correct';
                }
                optionCirclesHtml += `<span class="ct-result-opt-circle ${cls}">${opt}</span>`;
            });

            var detailContentHtml = renderQuestionDetailContent(q, num, optionsList);

            html += `
                <div class="ct-result-q-item" id="ctQItem_${num}">
                    <div class="ct-result-q-row" onclick="toggleResultQuestionDetail(${num})">
                        <div class="ct-result-q-label">Câu ${num}</div>
                        <div class="ct-result-q-controls">
                            <span class="ct-result-status-icon ct-result-status-icon--incorrect" title="Câu sai">&times;</span>
                            ${optionCirclesHtml}
                            <span class="ct-result-chevron" id="ctQChevron_${num}">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                    <polyline points="9 18 15 12 9 6"></polyline>
                                </svg>
                            </span>
                        </div>
                    </div>
                    <div class="ct-result-q-detail" id="ctQDetail_${num}">
                        ${detailContentHtml}
                    </div>
                </div>
            `;
        });

        container.innerHTML = html;
    }

    /**
     * Render chi tiết giải thích cho từng câu hỏi thật
     */
    function renderQuestionDetailContent(q, num, optionsList) {
        var optListHtml = '';
        optionsList.forEach(function(opt) {
            var isCorrect = (opt === q.correct_answer);
            var isUserWrong = (opt === q.user_answer);
            var itemCls = isCorrect ? 'is-correct' : (isUserWrong ? 'is-user-wrong' : '');
            var badgeHtml = isCorrect 
                ? '<span class="ct-result-opt-badge ct-result-opt-badge--correct">Đáp án đúng</span>' 
                : (isUserWrong ? '<span class="ct-result-opt-badge ct-result-opt-badge--wrong">Bạn chọn</span>' : '');

            var optText = (q.options && q.options[opt]) ? q.options[opt] : ('Phương án ' + opt);
            optListHtml += `
                <div class="ct-result-opt-item ${itemCls}">
                    <strong>${opt}.</strong>
                    <span style="flex: 1;">${escapeHtml(optText)}</span>
                    ${badgeHtml}
                </div>
            `;
        });

        // Đoạn văn / stimulus_text nếu có
        var passageHtml = '';
        if (q.stimulus_text && q.stimulus_text.trim() !== '') {
            var safeStimulusHtml = '';
            var stimulusValue = String(q.stimulus_text);
            if (/<(?:table|img|div)\b/i.test(stimulusValue)) {
                var tmpStimulus = document.createElement('div');
                tmpStimulus.innerHTML = stimulusValue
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
                safeStimulusHtml = tmpStimulus.innerHTML;
            } else {
                safeStimulusHtml = escapeHtml(stimulusValue);
            }
            passageHtml = `
                <div class="ct-result-passage-box" style="margin-bottom: 14px; padding: 14px 16px; background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 8px; font-size: 14px; line-height: 1.6; color: #1E293B;">
                    <div style="font-weight: 700; margin-bottom: 6px; color: #475569; font-size: 13px; text-transform: uppercase;">📄 Đoạn văn / Ngữ cảnh chung:</div>
                    <div style="${/<(?:table|img|div)\b/i.test(stimulusValue) ? 'overflow-x:auto;' : 'white-space:pre-wrap;'}">${safeStimulusHtml}</div>
                </div>
            `;
        }

        // Hình ảnh nếu có
        var imageHtml = '';
        if (q.image_url) {
            imageHtml = `
                <div style="margin-bottom: 14px; text-align: center;">
                    <img src="${escapeHtml(q.image_url)}" alt="Hình ảnh câu hỏi" style="max-width: 100%; max-height: 280px; border-radius: 8px; border: 1px solid #E2E8F0;">
                </div>
            `;
        }

        // Audio nếu có
        var audioHtml = '';
        if (q.audio_url) {
            audioHtml = `
                <div style="margin-bottom: 14px;">
                    <audio controls src="${escapeHtml(q.audio_url)}" style="width: 100%; height: 40px;"></audio>
                </div>
            `;
        }

        // Transcript nếu có
        var transcriptHtml = '';
        if (q.transcript) {
            var transcriptText = Array.isArray(q.transcript) ? q.transcript.join('<br>') : escapeHtml(q.transcript);
            if (transcriptText.trim() !== '') {
                transcriptHtml = `
                    <div class="ct-result-transcript">
                        <strong>🎧 Audio Transcript:</strong><br>
                        ${transcriptText}
                    </div>
                `;
            }
        }

        var stemText = q.content ? escapeHtml(q.content) : `Câu hỏi ${num}`;
        var explanationText = q.explanation ? escapeHtml(q.explanation) : `Đáp án đúng là (${q.correct_answer}).`;

        return `
            ${passageHtml}
            ${imageHtml}
            ${audioHtml}
            <div class="ct-result-q-stem">${stemText}</div>
            <div class="ct-result-opt-list">${optListHtml}</div>
            <div class="ct-result-explanation">
                <strong>💡 Giải thích chi tiết:</strong> ${explanationText}
            </div>
            ${transcriptHtml}
        `;
    }

    /**
     * Chuyển đổi tab giữa "Câu sai" và "Điểm yếu"
     */
    function switchImproveTab(tab) {
        var btnWrong = document.getElementById('tab-btn-wrong');
        var btnWeakness = document.getElementById('tab-btn-weakness');
        var viewWrong = document.getElementById('view-wrong');
        var viewWeakness = document.getElementById('view-weakness');

        if (tab === 'weakness' || tab === 'diem-yeu') {
            btnWeakness.classList.add('is-active');
            btnWrong.classList.remove('is-active');
            viewWeakness.style.display = 'block';
            viewWrong.style.display = 'none';
        } else {
            btnWrong.classList.add('is-active');
            btnWeakness.classList.remove('is-active');
            viewWrong.style.display = 'block';
            viewWeakness.style.display = 'none';
        }
    }

    /**
     * Lọc danh sách điểm yếu (Tất cả / Nghe / Đọc)
     */
    function filterWeakness(skill, btn) {
        document.querySelectorAll('.ct-filter-pill').forEach(function(el) { el.classList.remove('is-active'); });
        if (btn) btn.classList.add('is-active');

        var priorityWrap = document.getElementById('ctWeaknessPriorityWrap');
        var groupedCard = document.getElementById('ctWeaknessGroupedCard');
        var topLabel = document.getElementById('ctWeaknessTopLabel');
        var rows = document.querySelectorAll('.ct-weakness-row');

        var prioritySkill = priorityWrap ? priorityWrap.getAttribute('data-skill') : null;
        var visibleCount = 0;

        if (skill === 'all') {
            if (priorityWrap) {
                priorityWrap.style.display = 'flex';
                visibleCount++;
            }
            var hasAnyRows = false;
            rows.forEach(function(r) {
                r.style.display = 'flex';
                hasAnyRows = true;
                visibleCount++;
            });
            if (groupedCard) groupedCard.style.display = hasAnyRows ? 'block' : 'none';
        } else {
            if (priorityWrap) {
                if (prioritySkill === skill) {
                    priorityWrap.style.display = 'flex';
                    visibleCount++;
                } else {
                    priorityWrap.style.display = 'none';
                }
            }
            var hasGroupedVisible = false;
            rows.forEach(function(r) {
                if (r.getAttribute('data-skill') === skill) {
                    r.style.display = 'flex';
                    hasGroupedVisible = true;
                    visibleCount++;
                } else {
                    r.style.display = 'none';
                }
            });
            if (groupedCard) {
                groupedCard.style.display = hasGroupedVisible ? 'block' : 'none';
            }
        }

        if (topLabel) {
            topLabel.textContent = 'TOP ' + visibleCount;
        }
    }

    /**
     * Modal tìm hiểu thêm (Tái sử dụng x-modal)
     */
    function openLearnMoreModal() {
        var modal = document.getElementById('ct-info-modal');
        if (modal) {
            if (window.spModal && typeof window.spModal.open === 'function') {
                window.spModal.open(modal);
            } else {
                modal.hidden = false;
            }
        }
    }

    function closeLearnMoreModal() {
        var modal = document.getElementById('ct-info-modal');
        if (modal) {
            if (window.spModal && typeof window.spModal.close === 'function') {
                window.spModal.close(modal);
            } else {
                modal.hidden = true;
            }
        }
    }

    // Đọc URL param khởi tạo ban đầu (?tab=...&result_part=...)
    window.addEventListener('DOMContentLoaded', function() {
        var params = new URLSearchParams(window.location.search);
        var tabParam = params.get('tab');
        if (tabParam === 'weakness' || tabParam === 'diem-yeu') {
            switchImproveTab('weakness');
        } else {
            switchImproveTab('wrong');
        }

        // Tự động mở View Kết quả nếu có param ?result_part=...
        var resultPartParam = params.get('result_part');
        if (resultPartParam) {
            openPartResult(resultPartParam);
        }
    });

    window.addEventListener('popstate', function(e) {
        var params = new URLSearchParams(window.location.search);
        var resultPartParam = params.get('result_part');
        if (resultPartParam) {
            openPartResult(resultPartParam);
        } else {
            closePartResult();
        }
    });
</script>
@endpush

</x-layouts.app>
