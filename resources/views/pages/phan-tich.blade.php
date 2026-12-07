<x-layouts.app active="phan-tich" title="StudyPrep - Phân tích">

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/pages/phan-tich.css') }}">
@endpush

<div class="pt-page-wrapper">

    {{-- ===== TIÊU ĐỀ TRANG (Đồng nhất với Lịch sử & Cải thiện) ===== --}}
    <div class="pt-page-header-row">
        <h1 class="pt-page-title">Phân tích</h1>
    </div>

    {{-- ===== THANH ĐIỀU HƯỚNG 5 MỤC (STICKY NAVIGATION) ===== --}}
    <div class="pt-sticky-nav-wrapper" id="ptStickyNavWrapper">
        <nav class="pt-sticky-nav" id="ptStickyNav" aria-label="Điều hướng các phần phân tích">
            <button type="button" class="pt-nav-item is-active" data-target="section-phan-thi" onclick="scrollToSection('section-phan-thi')">
                Phần thi
            </button>
            <button type="button" class="pt-nav-item" data-target="section-luyen-de" onclick="scrollToSection('section-luyen-de')">
                Luyện đề
            </button>
            <button type="button" class="pt-nav-item" data-target="section-diem-yeu" onclick="scrollToSection('section-diem-yeu')">
                Điểm yếu
            </button>
            <button type="button" class="pt-nav-item" data-target="section-tu-vung" onclick="scrollToSection('section-tu-vung')">
                Từ vựng
            </button>
            <button type="button" class="pt-nav-item" data-target="section-hoat-dong" onclick="scrollToSection('section-hoat-dong')">
                Hoạt động
            </button>
        </nav>
    </div>

    {{-- =========================================================================
         PHẦN 1: PHẦN THI
         ========================================================================= --}}
    <section class="pt-section" id="section-phan-thi">
        {{-- Hàng 3 thẻ thống kê tổng quan --}}
        <div class="pt-stats-grid-3">
            {{-- Thẻ 1: Điểm cao nhất --}}
            <div class="pt-stat-card">
                <span class="pt-stat-label">Điểm cao nhất</span>
                <div class="pt-stat-val-row">
                    <span class="pt-stat-big-val">{{ $analyticsStats['highest_score'] ?? '---' }}</span>
                </div>
                <p class="pt-stat-desc">
                    @if(!empty($analyticsStats['highest_test_name']))
                        {{ $analyticsStats['highest_test_name'] }} · {{ $analyticsStats['highest_test_date'] }}
                    @else
                        Chưa có bài thi Full Test nào
                    @endif
                </p>
            </div>

            {{-- Thẻ 2: Tỉ lệ đúng trung bình --}}
            <div class="pt-stat-card">
                <span class="pt-stat-label">Tỉ lệ đúng trung bình</span>
                <div class="pt-stat-val-row">
                    <span class="pt-stat-big-val pt-stat-big-val--blue">{{ $analyticsStats['avg_accuracy'] }}%</span>
                    <span class="pt-stat-sub-val">({{ $analyticsStats['correct_questions'] }}/{{ $analyticsStats['total_questions'] }} câu)</span>
                </div>
                <p class="pt-stat-desc">Tính trên toàn bộ các câu hỏi đã làm</p>
            </div>

            {{-- Thẻ 3: Điểm yếu nhất (Viền vàng cam nổi bật) --}}
            @php
                $weakestSkillTitle = 'Chưa xác định';
                $weakestSkillDesc = 'Dữ liệu phân tích điểm yếu sẽ được cập nhật khi có kết quả đánh giá AI.';

                if (!empty($analysisResult['has_analysis'])) {
                    $lisMastery = $analysisResult['skill_mastery'][0]['mastery'] ?? null;
                    $reaMastery = $analysisResult['skill_mastery'][1]['mastery'] ?? null;
                    $lisParts = $analysisResult['skill_mastery'][0]['evaluated_parts'] ?? 0;
                    $reaParts = $analysisResult['skill_mastery'][1]['evaluated_parts'] ?? 0;

                    if ($analysisResult['weakest_skill'] === 'LISTENING') {
                        $weakestSkillTitle = 'Kỹ năng nghe';
                        $weakestSkillDesc = 'Độ thành thạo: ' . ($lisMastery !== null ? $lisMastery.'%' : '---') . ' · Đã đánh giá ' . $lisParts . '/4 Part';
                    } elseif ($analysisResult['weakest_skill'] === 'READING') {
                        $weakestSkillTitle = 'Kỹ năng đọc';
                        $weakestSkillDesc = 'Độ thành thạo: ' . ($reaMastery !== null ? $reaMastery.'%' : '---') . ' · Đã đánh giá ' . $reaParts . '/3 Part';
                    } else {
                        if ($lisParts < 4 || $reaParts < 3) {
                            $weakestSkillTitle = 'Chưa đủ dữ liệu';
                            $weakestSkillDesc = 'Cần hoàn thành đủ 7 Part để so sánh hai kỹ năng (Nghe: ' . $lisParts . '/4, Đọc: ' . $reaParts . '/3 Part).';
                        } elseif ($lisMastery !== null && $reaMastery !== null && $lisMastery >= 60 && $reaMastery >= 60) {
                            $weakestSkillTitle = 'Không có kỹ năng yếu';
                            $weakestSkillDesc = 'Cả hai kỹ năng Nghe (' . $lisMastery . '%) và Đọc (' . $reaMastery . '%) đều đạt mức khá/tốt.';
                        } else {
                            $weakestSkillTitle = 'Hai kỹ năng cân bằng';
                            $weakestSkillDesc = 'Độ thành thạo Nghe và Đọc tương đương nhau (Nghe: ' . ($lisMastery ?? '---') . '%, Đọc: ' . ($reaMastery ?? '---') . '%).';
                        }
                    }
                }
            @endphp
            <div class="pt-stat-card pt-stat-card--amber" id="cardWeakestSkill">
                <span class="pt-stat-label">Điểm yếu nhất</span>
                <div class="pt-stat-val-row">
                    <span class="pt-stat-big-val pt-stat-big-val--amber" id="weakestSkillVal" style="font-size: 21px;">{{ $weakestSkillTitle }}</span>
                </div>
                <p class="pt-stat-desc" id="weakestSkillDesc">{{ $weakestSkillDesc }}</p>
            </div>
        </div>

        {{-- Biểu đồ tỉ lệ đúng theo Part --}}
        <div class="pt-section-header">
            <h2 class="pt-section-title">Tỉ lệ đúng theo Part</h2>
            <p class="pt-section-desc">
                Tính trên mọi Part bạn đã làm (tối thiểu 5 câu) trên các mục: Bài học, Luyện đề từng Part và Full Test.
            </p>
        </div>

        <div class="pt-card-box">
            <div class="pt-part-chart-wrap">
                <div class="pt-chart-area">
                    {{-- Trục tung Y-Axis --}}
                    <div class="pt-y-axis">
                        <span>100</span>
                        <span>75</span>
                        <span>50</span>
                        <span>25</span>
                        <span>0</span>
                    </div>

                    {{-- Đường lưới ngang đứt nét --}}
                    <div class="pt-grid-lines">
                        <div class="pt-grid-line"></div>
                        <div class="pt-grid-line"></div>
                        <div class="pt-grid-line"></div>
                        <div class="pt-grid-line"></div>
                        <div class="pt-grid-line pt-grid-line--base"></div>
                    </div>

                    {{-- Cột biểu đồ 7 Parts --}}
                    <div class="pt-chart-columns">
                        @foreach($partAccuracyList as $item)
                            <div class="pt-col-item">
                                @if($item['has_data'])
                                    <span class="pt-col-val">{{ $item['rate'] }}%</span>
                                    <div class="pt-col-pillar" style="height: {{ $item['rate'] }}%;" title="{{ $item['part'] }}: {{ $item['correct'] }}/{{ $item['total'] }} câu đúng"></div>
                                @else
                                    <span class="pt-col-val pt-col-val--empty">---</span>
                                    <div class="pt-col-pillar pt-col-pillar--unrated" style="height: 4px;" title="{{ $item['part'] }}: Chưa đủ 5 câu"></div>
                                @endif
                                <span class="pt-col-label">{{ $item['part'] }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        {{-- Thẻ thông báo câu sai cần ôn lại (Chỉ hiển thị khi có câu sai) --}}
        @if(($analyticsStats['wrong_questions_count'] ?? 0) > 0)
            <div class="pt-wrong-alert-banner">
                <div class="pt-wrong-alert-left">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="12" y1="16" x2="12" y2="12"></line>
                        <line x1="12" y1="8" x2="12.01" y2="8"></line>
                    </svg>
                    <span>Bạn có {{ $analyticsStats['wrong_questions_count'] }} câu sai cần ôn lại</span>
                </div>
                <x-button variant="primary" size="small" :href="url('/cai-thien')">
                    Xem chi tiết
                </x-button>
            </div>
        @endif
    </section>

    {{-- =========================================================================
         PHẦN 2: LUYỆN ĐỀ
         ========================================================================= --}}
    <section class="pt-section" id="section-luyen-de">
        <div class="pt-section-header-split">
            <div>
                <h2 class="pt-section-title">Điểm bài thi Full Test</h2>
                <p class="pt-section-desc">Chỉ tính các bài thi làm ở chế độ Full Test.</p>
            </div>
            <div class="pt-filter-pills" role="tablist">
                <button type="button" class="pt-filter-pill-btn {{ ($period ?? '90') === '7' ? 'is-active' : '' }}" onclick="switchFilterPeriod(this, '7')">7 ngày</button>
                <button type="button" class="pt-filter-pill-btn {{ ($period ?? '90') === '30' ? 'is-active' : '' }}" onclick="switchFilterPeriod(this, '30')">30 ngày</button>
                <button type="button" class="pt-filter-pill-btn {{ ($period ?? '90') === '90' ? 'is-active' : '' }}" onclick="switchFilterPeriod(this, '90')">90 ngày</button>
                <button type="button" class="pt-filter-pill-btn {{ ($period ?? '90') === 'all' ? 'is-active' : '' }}" onclick="switchFilterPeriod(this, 'all')">Tất cả</button>
            </div>
        </div>

        <div class="pt-card-box">
            <div class="pt-score-chart-box" id="ptScoreChartBox">
                @if(empty($fullTestData['has_attempts']))
                    {{-- Trạng thái chưa có bài thi Full Test trong khoảng thời gian --}}
                    <div class="pt-trend-empty-wrap" style="padding: 42px 16px; text-align: center;">
                        <div style="width: 52px; height: 52px; border-radius: 50%; background: #F1F5F9; color: #64748B; display: inline-flex; align-items: center; justify-content: center; margin-bottom: 12px;">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M3 3v18h18"></path>
                                <path d="m19 9-5 5-4-4-3 3"></path>
                            </svg>
                        </div>
                        <h3 style="font-size: 16px; font-weight: 800; color: #111C2D; margin: 0 0 6px;">Chưa có bài thi Full Test nào</h3>
                        <p style="font-size: 13.5px; color: #64748B; margin: 0 0 16px; max-width: 440px; margin-left: auto; margin-right: auto;">
                            Hãy làm bài thi thử ở chế độ Full Test để bắt đầu theo dõi biểu đồ xu hướng điểm số của bạn.
                        </p>
                        <x-button variant="primary" size="small" :href="url('/thi-thu')">
                            Làm bài thi thử
                        </x-button>
                    </div>
                @else
                    {{-- SVG Score Chart responsive --}}
                    <div class="pt-score-chart-canvas-area" id="ptScoreChartCanvasArea">
                        <svg viewBox="0 0 760 200" preserveAspectRatio="none" style="width: 100%; height: 100%;">
                            {{-- Đường lưới Y (990, 495, 0) --}}
                            <line x1="40" y1="20" x2="740" y2="20" stroke="#CBD5E1" stroke-width="1.2" stroke-dasharray="0" />
                            <text x="30" y="24" fill="#94A3B8" font-size="11" font-weight="600" text-anchor="end">990</text>

                            <line x1="40" y1="95" x2="740" y2="95" stroke="#E2E8F0" stroke-width="1" stroke-dasharray="3 3" />
                            <text x="30" y="99" fill="#94A3B8" font-size="11" font-weight="600" text-anchor="end">495</text>

                            <line x1="40" y1="170" x2="740" y2="170" stroke="#CBD5E1" stroke-width="1.2" stroke-dasharray="0" />
                            <text x="30" y="174" fill="#94A3B8" font-size="11" font-weight="600" text-anchor="end">0</text>

                            {{-- Đường kẻ nối khi có từ 2 bài thi trở lên --}}
                            @if(!empty($fullTestData['listening_path']))
                                <path d="{{ $fullTestData['listening_path'] }}" fill="none" stroke="#6366F1" stroke-width="2" stroke-dasharray="4 4" />
                            @endif
                            @if(!empty($fullTestData['reading_path']))
                                <path d="{{ $fullTestData['reading_path'] }}" fill="none" stroke="#06B6D4" stroke-width="2" stroke-dasharray="4 4" />
                            @endif
                            @if(!empty($fullTestData['total_path']))
                                <path d="{{ $fullTestData['total_path'] }}" fill="none" stroke="#22C55E" stroke-width="2.5" />
                            @endif

                            {{-- Các điểm thi --}}
                            @foreach($fullTestData['points'] as $pt)
                                <text x="{{ $pt['x'] }}" y="190" fill="#64748B" font-size="12" font-weight="700" text-anchor="middle">{{ $pt['date_label'] }}</text>

                                {{-- Điểm Full Test --}}
                                <text x="{{ $pt['x'] }}" y="{{ max(14, $pt['y_total'] - 10) }}" fill="#111C2D" font-size="13" font-weight="800" text-anchor="middle">{{ $pt['total_score'] }}</text>
                                <circle cx="{{ $pt['x'] }}" cy="{{ $pt['y_total'] }}" r="4.5" fill="#FFFFFF" stroke="#22C55E" stroke-width="3">
                                    <title>{{ $pt['test_title'] }}: {{ $pt['total_score'] }} điểm ({{ $pt['full_date'] }})</title>
                                </circle>

                                {{-- Điểm Đọc --}}
                                <circle cx="{{ $pt['x'] }}" cy="{{ $pt['y_reading'] }}" r="4" fill="#FFFFFF" stroke="#06B6D4" stroke-width="2.5">
                                    <title>Đọc: {{ $pt['reading_score'] }} điểm</title>
                                </circle>

                                {{-- Điểm Nghe --}}
                                <circle cx="{{ $pt['x'] }}" cy="{{ $pt['y_listening'] }}" r="3.5" fill="#6366F1">
                                    <title>Nghe: {{ $pt['listening_score'] }} điểm</title>
                                </circle>
                            @endforeach
                        </svg>
                    </div>

                    {{-- Chú thích màu sắc --}}
                    <div class="pt-chart-legends">
                        <span class="pt-legend-item">
                            <span class="pt-legend-dot pt-legend-dot--listening"></span>
                            Nghe
                        </span>
                        <span class="pt-legend-item">
                            <span class="pt-legend-dot pt-legend-dot--reading"></span>
                            Đọc
                        </span>
                        <span class="pt-legend-item">
                            <span class="pt-legend-dot pt-legend-dot--fulltest"></span>
                            Full Test
                        </span>
                    </div>

                    {{-- Thông báo khi chỉ có 1 lần thi --}}
                    @if(!empty($fullTestData['is_single_attempt']))
                        <div class="pt-trend-notice-banner" id="ptTrendNoticeBanner">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="10"></circle>
                                <line x1="12" y1="16" x2="12" y2="12"></line>
                                <line x1="12" y1="8" x2="12.01" y2="8"></line>
                            </svg>
                            <span>Chỉ có 1 lần thi trong khoảng này — chưa đủ để thấy xu hướng.</span>
                        </div>
                    @endif
                @endif
            </div>
        </div>

        {{-- Card kết quả lần thi hoàn chỉnh gần nhất --}}
        <div class="pt-card-box">
            @if(!empty($fullTestData['recent_test']))
                <div class="pt-recent-test-card">
                    {{-- Cột trái: Tiến độ 2 kỹ năng --}}
                    <div class="pt-recent-test-left">
                        <div style="display: flex; align-items: center; justify-content: space-between;">
                            <span class="pt-stat-label">Lần thi hoàn chỉnh gần nhất</span>
                            <span style="font-size: 12.5px; font-weight: 700; color: #64748B;">{{ $fullTestData['recent_test']['date'] }} · {{ $fullTestData['recent_test']['total_score'] }} điểm</span>
                        </div>

                        {{-- Kỹ năng Nghe --}}
                        <div class="pt-test-skill-row" style="margin-top: 10px;">
                            <div class="pt-test-skill-header">
                                <span>Nghe</span>
                                <span class="pt-test-skill-score">{{ $fullTestData['recent_test']['listening_score'] }}/{{ $fullTestData['recent_test']['max_skill_score'] }}</span>
                            </div>
                            <div class="pt-progress-track">
                                <div class="pt-progress-fill pt-progress-fill--listening" style="width: {{ round(($fullTestData['recent_test']['listening_score'] / $fullTestData['recent_test']['max_skill_score']) * 100, 1) }}%;"></div>
                            </div>
                        </div>

                        {{-- Kỹ năng Đọc --}}
                        <div class="pt-test-skill-row">
                            <div class="pt-test-skill-header">
                                <span>Đọc</span>
                                <span class="pt-test-skill-score">{{ $fullTestData['recent_test']['reading_score'] }}/{{ $fullTestData['recent_test']['max_skill_score'] }}</span>
                            </div>
                            <div class="pt-progress-track">
                                <div class="pt-progress-fill pt-progress-fill--reading" style="width: {{ round(($fullTestData['recent_test']['reading_score'] / $fullTestData['recent_test']['max_skill_score']) * 100, 1) }}%;"></div>
                            </div>
                        </div>
                    </div>

                    {{-- Cột phải: Nhận xét tương quan --}}
                    <div class="pt-recent-test-right">
                        <h3 class="pt-recent-test-status-title">{{ $fullTestData['recent_test']['balance_title'] }}</h3>
                        <p class="pt-recent-test-status-desc">{{ $fullTestData['recent_test']['balance_desc'] }}</p>
                    </div>
                </div>
            @else
                <div style="padding: 24px 16px; text-align: center; color: var(--sp-text-muted, #64748B);">
                    <p style="font-size: 14.5px; font-weight: 700; margin: 0 0 4px; color: var(--sp-text-main, #111C2D);">Chưa có kết quả bài thi Full Test nào</p>
                    <p style="font-size: 13px; margin: 0; color: var(--sp-text-light, #94A3B8);">Hãy hoàn thành một bài thi thử để xem điểm số chi tiết từng kỹ năng Nghe và Đọc.</p>
                </div>
            @endif
        </div>
    </section>

    {{-- =========================================================================
         PHẦN 3: ĐIỂM YẾU (KẾT NỐI AI ANALYSIS SNAPSHOT - BE-023.3)
         ========================================================================= --}}
    <section class="pt-section" id="section-diem-yeu">
        <div class="pt-section-header">
            <div class="pt-section-title-row">
                <h2 class="pt-section-title" style="margin-bottom: 0;">Độ thành thạo</h2>
                <button type="button" class="pt-link-learn-more" onclick="openMasteryModal()" aria-label="Tìm hiểu thêm về Độ thành thạo">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="12" y1="16" x2="12" y2="12"></line>
                        <line x1="12" y1="8" x2="12.01" y2="8"></line>
                    </svg>
                    <span>Tìm hiểu thêm</span>
                </button>
            </div>
            <p class="pt-section-desc" style="margin-top: 6px;">
                StudyPrep AI đánh giá năng lực thật của bạn trên từng Part và chỉ ra dạng câu cần luyện trước. Độ thành thạo phản ánh kết quả các bài thi đã làm và snapshot phân tích gần nhất.
            </p>
        </div>

        {{-- KHU VỰC ĐIỀU KHIỂN PHÂN TÍCH AI (NÚT PHÂN TÍCH / CẬP NHẬT PHÂN TÍCH AI) --}}
        @php
            $hasAnalysis = !empty($analysisResult['has_analysis']);
            $isEligible = !empty($aiEligibility['eligible']);
            $reasonCode = (string) ($aiEligibility['reason_code'] ?? '');
            $cooldownRemaining = (int) ($aiEligibility['cooldown_remaining_seconds'] ?? 0);
            $newResponses = (int) ($aiEligibility['new_question_responses'] ?? 0);
            $requiredResponses = (int) ($aiEligibility['required_new_question_responses'] ?? 50);

            $analyzedAtFormatted = $hasAnalysis && !empty($analysisResult['analyzed_at'])
                ? \Carbon\Carbon::parse($analysisResult['analyzed_at'])->format('d/m/Y H:i')
                : null;
            $dataCutoffFormatted = $hasAnalysis && !empty($analysisResult['data_cutoff_at'])
                ? \Carbon\Carbon::parse($analysisResult['data_cutoff_at'])->format('d/m/Y H:i')
                : null;
        @endphp

        <div class="pt-ai-card" id="ptAiControlCard">
            <div class="pt-ai-header-row">
                <div class="pt-ai-header-left">
                    <div class="pt-ai-icon-badge">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon>
                        </svg>
                    </div>
                    <div class="pt-ai-title-wrap">
                        <h3 class="pt-ai-card-title">
                            Phân tích năng lực AI
                            <span class="pt-ai-badge-ai">StudyPrep AI</span>
                        </h3>
                        <p class="pt-ai-card-desc" id="ptAiCardDesc">
                            @if($hasAnalysis)
                                Phân tích gần nhất: <strong id="ptAnalyzedAtText">{{ $analyzedAtFormatted }}</strong>
                                @if($dataCutoffFormatted)
                                    · Dữ liệu chốt: <span id="ptDataCutoffText">{{ $dataCutoffFormatted }}</span>
                                @endif
                            @else
                                Phân tích kết quả luyện tập và thi thử để nhận diện điểm mạnh, điểm yếu và đề xuất hướng cải thiện phù hợp.
                            @endif
                        </p>
                    </div>
                </div>

                <div class="pt-ai-action-wrap">
                    <button type="button"
                            class="pt-ai-btn"
                            id="btnAiAnalyze"
                            onclick="triggerAiAnalysis()"
                            {{ !$isEligible ? 'disabled' : '' }}>
                        <span class="pt-ai-btn-spinner" id="btnAiAnalyzeSpinner" style="display: none;"></span>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" id="btnAiAnalyzeIcon">
                            <path d="m12 3-1.9 5.8a2 2 0 0 1-1.3 1.3L3 12l5.8 1.9a2 2 0 0 1 1.3 1.3L12 21l1.9-5.8a2 2 0 0 1 1.3-1.3L21 12l-5.8-1.9a2 2 0 0 1-1.3-1.3Z"/>
                        </svg>
                        <span id="btnAiAnalyzeText">{{ $hasAnalysis ? 'Cập nhật phân tích AI' : 'Phân tích AI' }}</span>
                    </button>
                </div>
            </div>

            {{-- Thông báo trạng thái / điều kiện cập nhật --}}
            <div id="aiStatusNotice" class="pt-ai-notice-box {{ $isEligible ? 'pt-ai-notice-box--success' : ($reasonCode === 'COOLDOWN_ACTIVE' || $reasonCode === 'MOCK_TEST_REQUIRED' || $reasonCode === 'INSUFFICIENT_DATA' ? 'pt-ai-notice-box--warning' : 'pt-ai-notice-box--info') }}"
                 style="{{ ($hasAnalysis && $reasonCode === 'NO_NEW_DATA' && !$isEligible) || $isEligible || $reasonCode ? '' : 'display: none;' }}">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink: 0;" id="aiStatusNoticeIcon">
                    <circle cx="12" cy="12" r="10"></circle>
                    <line x1="12" y1="16" x2="12" y2="12"></line>
                    <line x1="12" y1="8" x2="12.01" y2="8"></line>
                </svg>
                <div id="aiStatusNoticeContent">
                    @if($reasonCode === 'COOLDOWN_ACTIVE')
                        Thời gian giãn cách: còn <strong id="cooldownCountdown" data-remaining="{{ $cooldownRemaining }}">...</strong> trước khi có thể cập nhật phân tích mới.
                    @elseif($reasonCode === 'MOCK_TEST_REQUIRED')
                        Cần hoàn thành ít nhất một bài Luyện từng phần hoặc Thi thử hợp lệ trước khi phân tích AI. <a href="{{ route('thi-thu') }}">Làm bài thi thử ngay &rarr;</a>
                    @elseif($reasonCode === 'INSUFFICIENT_DATA')
                        Cần có ít nhất một Part hoàn thành tối thiểu 5 câu hỏi để đủ dữ liệu đánh giá độ thành thạo. <a href="{{ route('luyen-tap') }}">Luyện tập ngay &rarr;</a>
                    @elseif($reasonCode === 'INSUFFICIENT_NEW_RESPONSES')
                        Cần hoàn thành thêm ít nhất 1 bài thi thử mới hoặc tối thiểu {{ $requiredResponses }} lượt câu hỏi mới để cập nhật phân tích (Hiện có {{ $newResponses }}/{{ $requiredResponses }} câu mới).
                    @elseif($reasonCode === 'NO_NEW_DATA')
                        Dữ liệu học tập chưa có sự thay đổi kể từ lần phân tích gần nhất.
                    @elseif($reasonCode === 'USER_DAILY_LIMIT_EXCEEDED')
                        Đã đạt giới hạn số lần phân tích AI trong ngày. Vui lòng quay lại vào ngày mai.
                    @elseif($reasonCode === 'GLOBAL_RPM_LIMIT_EXCEEDED' || $reasonCode === 'GLOBAL_RPD_LIMIT_EXCEEDED' || $reasonCode === 'GLOBAL_TPM_LIMIT_EXCEEDED')
                        Hạn mức hệ thống AI đang tạm thời đạt giới hạn, vui lòng thử lại sau giây lát.
                    @elseif($isEligible && $hasAnalysis)
                        Có dữ liệu học tập mới. Bạn có thể cập nhật phân tích AI để xem kết quả mới nhất.
                    @elseif($isEligible && !$hasAnalysis)
                        Bạn đã đủ điều kiện để thực hiện phân tích năng lực lần đầu!
                    @else
                        {{ $aiEligibility['message'] ?? 'Trạng thái phân tích AI' }}
                    @endif
                </div>
            </div>
        </div>

        {{-- TỔNG QUAN ĐỘ THÀNH THẠO 2 KỸ NĂNG NGHE & ĐỌC --}}
        @php
            $listeningSkill = collect($analysisResult['skill_mastery'] ?? [])->firstWhere('skill_code', 'LISTENING')
                ?? ($analysisResult['skill_mastery'][0] ?? null);
            $readingSkill = collect($analysisResult['skill_mastery'] ?? [])->firstWhere('skill_code', 'READING')
                ?? ($analysisResult['skill_mastery'][1] ?? null);
            $listeningMastery = $listeningSkill['mastery'] ?? null;
            $listeningEvaluated = (int) ($listeningSkill['evaluated_parts'] ?? 0);
            $readingMastery = $readingSkill['mastery'] ?? null;
            $readingEvaluated = (int) ($readingSkill['evaluated_parts'] ?? 0);
        @endphp
        <div class="pt-skill-summary-grid" id="ptSkillSummaryGrid">
            <div class="pt-skill-summary-card">
                <div class="pt-skill-summary-left">
                    <span class="pt-skill-summary-title">Kỹ năng nghe (Listening)</span>
                    <span class="pt-skill-summary-meta" id="listeningEvaluatedMeta">Đã đánh giá {{ $listeningEvaluated }}/4 Part</span>
                </div>
                <div class="pt-skill-summary-score pt-skill-summary-score--listening" id="listeningMasteryVal">
                    {{ $listeningMastery !== null ? round($listeningMastery, 1).'%' : 'Chưa đủ dữ liệu' }}
                </div>
            </div>

            <div class="pt-skill-summary-card">
                <div class="pt-skill-summary-left">
                    <span class="pt-skill-summary-title">Kỹ năng đọc (Reading)</span>
                    <span class="pt-skill-summary-meta" id="readingEvaluatedMeta">Đã đánh giá {{ $readingEvaluated }}/3 Part</span>
                </div>
                <div class="pt-skill-summary-score pt-skill-summary-score--reading" id="readingMasteryVal">
                    {{ $readingMastery !== null ? round($readingMastery, 1).'%' : 'Chưa đủ dữ liệu' }}
                </div>
            </div>
        </div>

        {{-- DANH SÁCH 7 PART THỂ HIỆN ĐỘ THÀNH THẠO --}}
        @php
            $partNames = [
                1 => 'Part 1: Mô tả tranh',
                2 => 'Part 2: Hỏi & Đáp',
                3 => 'Part 3: Hội thoại',
                4 => 'Part 4: Bài nói ngắn',
                5 => 'Part 5: Hoàn thành câu',
                6 => 'Part 6: Hoàn thành đoạn văn',
                7 => 'Part 7: Đọc hiểu',
            ];

            // Ánh xạ part insights theo part number
            $insightsByPart = [];
            if (!empty($analysisResult['part_insights'])) {
                foreach ($analysisResult['part_insights'] as $pi) {
                    $insightsByPart[(int) $pi['part']] = $pi;
                }
            }

            // Danh sách 7 Part thực tế từ snapshot hoặc fallback cấu trúc chuẩn
            $partsList = [];
            if ($hasAnalysis && !empty($analysisResult['part_mastery']) && count($analysisResult['part_mastery']) === 7) {
                $partsList = $analysisResult['part_mastery'];
            } else {
                for ($pNum = 1; $pNum <= 7; $pNum++) {
                    $partsList[] = [
                        'part' => $pNum,
                        'skill_code' => $pNum <= 4 ? 'LISTENING' : 'READING',
                        'mastery' => null,
                        'mastery_level' => null,
                        'confidence' => 'NO_DATA',
                        'unique_questions' => 0,
                    ];
                }
            }
        @endphp

        <div class="pt-card-box pt-card-box--flush" id="ptPartMasteryBox">
            @foreach($partsList as $pItem)
                @php
                    $pNum = (int) $pItem['part'];
                    $pMastery = $pItem['mastery'] ?? null;
                    $pLevel = $pItem['mastery_level'] ?? null;
                    $pConf = $pItem['confidence'] ?? 'NO_DATA';
                    $pUnique = (int) ($pItem['unique_questions'] ?? 0);

                    $pillClass = 'pt-status-pill--neutral';
                    $pillText = 'Chưa có dữ liệu';
                    $fillClass = 'pt-mastery-fill--striped';
                    $fillWidth = '100%';

                    if ($pMastery !== null) {
                        $fillWidth = max(0, min(100, round((float) $pMastery, 1))) . '%';
                        if ($pLevel === 'WEAK') {
                            $pillClass = 'pt-status-pill--red';
                            $pillText = 'Yếu';
                            $fillClass = 'pt-mastery-fill--red';
                        } elseif ($pLevel === 'NEEDS_IMPROVEMENT') {
                            $pillClass = 'pt-status-pill--orange';
                            $pillText = 'Cần cải thiện';
                            $fillClass = 'pt-mastery-fill--orange';
                        } elseif ($pLevel === 'AVERAGE') {
                            $pillClass = 'pt-status-pill--orange';
                            $pillText = 'Trung bình';
                            $fillClass = 'pt-mastery-fill--orange';
                        } elseif ($pLevel === 'GOOD') {
                            $pillClass = 'pt-status-pill--green';
                            $pillText = 'Khá';
                            $fillClass = 'pt-mastery-fill--green';
                        } elseif ($pLevel === 'EXCELLENT') {
                            $pillClass = 'pt-status-pill--green';
                            $pillText = 'Tốt';
                            $fillClass = 'pt-mastery-fill--green';
                        }
                    } else {
                        if ($pConf === 'INSUFFICIENT') {
                            $pillText = 'Chưa đủ dữ liệu';
                        }
                    }

                    $partInsight = $insightsByPart[$pNum] ?? null;
                @endphp
                <div class="pt-mastery-row" data-part="{{ $pNum }}">
                    <div class="pt-mastery-left">
                        <span class="pt-mastery-part-title">{{ $partNames[$pNum] ?? "Part {$pNum}" }}</span>
                        <span class="pt-status-pill {{ $pillClass }}">{{ $pillText }}</span>
                        @if($pUnique > 0)
                            <span style="font-size: 11.5px; color: #94A3B8; font-weight: 600;">(Đã đánh giá {{ $pUnique }} câu)</span>
                        @endif
                    </div>
                    <div class="pt-mastery-mid">
                        <span class="pt-mastery-label">Độ thành thạo</span>
                        <div class="pt-mastery-track">
                            <div class="pt-mastery-fill {{ $fillClass }}" style="width: {{ $fillWidth }};"></div>
                        </div>
                    </div>
                    <div class="pt-mastery-percent">
                        @if($pMastery !== null)
                            {{ round((float) $pMastery, 1) }}%
                        @else
                            <span class="pt-mastery-percent--unrated">---</span>
                        @endif
                    </div>

                    @if(!empty($partInsight['comment']))
                        <div style="grid-column: 1 / -1; margin-top: 4px;">
                            <div class="pt-part-insight-comment">
                                <span class="pt-badge-level {{ ($partInsight['analysis_level'] ?? '') === 'DETAILED' ? 'pt-badge-level--detailed' : 'pt-badge-level--general' }}">
                                    {{ ($partInsight['analysis_level'] ?? '') === 'DETAILED' ? 'Chi tiết' : 'Tổng quan' }}
                                </span>
                                <span>{{ $partInsight['comment'] }}</span>
                            </div>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>

        {{-- NHẬN XÉT TỔNG QUAN TỪ AI (NẾU CÓ) --}}
        @if(!empty($analysisResult['summary']))
            <div class="pt-ai-summary-card" id="ptAiSummaryCard">
                <div class="pt-ai-summary-header">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                        <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>
                    </svg>
                    <span>Nhận xét tổng quan từ AI</span>
                </div>
                <p class="pt-ai-summary-text" id="ptAiSummaryText">{{ $analysisResult['summary'] }}</p>
            </div>
        @else
            <div class="pt-ai-summary-card" id="ptAiSummaryCard" style="display: none;">
                <div class="pt-ai-summary-header">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor">
                        <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>
                    </svg>
                    <span>Nhận xét tổng quan từ AI</span>
                </div>
                <p class="pt-ai-summary-text" id="ptAiSummaryText"></p>
            </div>
        @endif

        {{-- TOP 3 ĐIỂM YẾU ẢNH HƯỞNG ĐẾN ĐỘ THÀNH THẠO --}}
        <div style="margin-top: 32px;">
            <h2 class="pt-section-title" style="font-size: 19px;">Top 3 điểm yếu ảnh hưởng đến Độ thành thạo của bạn</h2>

            @php
                $topWeakPoints = $analysisResult['top_weak_points'] ?? [];
            @endphp

            <div id="ptTopWeaknessesContainer">
                @if(empty($topWeakPoints))
                    <div class="pt-card-box pt-card-box--flush" style="margin-top: 14px; margin-bottom: 16px; padding: 28px 16px; text-align: center;">
                        <p style="font-size: 14.5px; font-weight: 700; margin: 0 0 4px; color: var(--sp-text-main, #111C2D);">
                            {{ $hasAnalysis ? 'Không có điểm yếu dưới ngưỡng cần cải thiện' : 'Chưa có dữ liệu phân tích điểm yếu' }}
                        </p>
                        <p style="font-size: 13px; margin: 0; color: var(--sp-text-light, #94A3B8);">
                            {{ $hasAnalysis ? 'Bạn đang duy trì độ thành thạo tốt trên các phần thi đã làm (đều từ 60% trở lên).' : 'StudyPrep AI sẽ phân tích các dạng câu còn yếu sau khi bạn hoàn thành thêm bài thi thử hoặc nhấn nút Phân tích AI.' }}
                        </p>
                    </div>
                @else
                    <div class="pt-card-box pt-card-box--flush" style="margin-top: 14px; margin-bottom: 16px;">
                        @foreach($topWeakPoints as $twp)
                            <div class="pt-weakness-row">
                                <div class="pt-weakness-rank-badge">{{ $twp['rank'] ?? ($loop->index + 1) }}</div>
                                <div class="pt-weakness-info">
                                    <div class="pt-weakness-meta">
                                        {{ ($twp['skill_code'] ?? '') === 'LISTENING' ? 'NGHE' : 'ĐỌC' }} · PART {{ $twp['part'] ?? '' }}
                                        <span class="pt-badge-level {{ ($twp['analysis_level'] ?? '') === 'DETAILED' ? 'pt-badge-level--detailed' : 'pt-badge-level--general' }}" style="margin-left: 6px;">
                                            {{ ($twp['analysis_level'] ?? '') === 'DETAILED' ? 'Chi tiết' : 'Tổng quan' }}
                                        </span>
                                    </div>
                                    <div class="pt-weakness-name-row">
                                        <h3 class="pt-weakness-name">{{ $twp['title'] ?? 'Điểm yếu' }}</h3>
                                    </div>
                                    @if(!empty($twp['reason']))
                                        <p style="font-size: 13px; color: #64748B; margin: 2px 0 4px; line-height: 1.45;">{{ $twp['reason'] }}</p>
                                    @endif
                                    <p class="pt-weakness-rate-text">
                                        Độ thành thạo Part {{ $twp['part'] ?? '' }}: {{ isset($twp['part_mastery']) && $twp['part_mastery'] !== null ? round((float) $twp['part_mastery'], 1).'%' : '---' }}
                                    </p>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <div id="ptAllWeaknessesBtnWrap" @if(empty($topWeakPoints)) style="display: none;" @else style="margin-top: 18px;" @endif>
                @if(!empty($topWeakPoints))
                    <x-button variant="primary" size="medium" class="pt-btn-full-width" :href="url('/cai-thien?tab=weakness')">
                        Xem tất cả điểm yếu &amp; Đề xuất luyện tập
                    </x-button>
                @endif
            </div>
        </div>
    </section>

    {{-- =========================================================================
         PHẦN 4: TỪ VỰNG (THEO CƠ CHẾ STUDYPREP: ĐÃ HỌC, NẮM VỮNG, DỄ QUÊN)
         ========================================================================= --}}
    <section class="pt-section" id="section-tu-vung">
        <div class="pt-section-header">
            <h2 class="pt-section-title">Từ vựng</h2>
            <p class="pt-section-desc">Thống kê từ vựng đã học và mức độ ghi nhớ trong khoá học.</p>
        </div>

        <div class="pt-card-box">
            {{-- 4 chỉ số thống kê từ vựng theo cơ chế hệ thống StudyPrep --}}
            <div class="pt-vocab-stats-grid-4">
                {{-- Tổng số từ đã học --}}
                <div class="pt-vocab-stat-col">
                    <span class="pt-vocab-stat-label">Đã học</span>
                    <span class="pt-vocab-stat-number">{{ $vocabStats['total_learned'] }}</span>
                    <span class="pt-vocab-stat-sub">tổng số từ</span>
                </div>

                {{-- Số từ nắm vững --}}
                <div class="pt-vocab-stat-col">
                    <span class="pt-vocab-stat-label">Nắm vững</span>
                    <span class="pt-vocab-stat-number pt-vocab-stat-number--green">{{ $vocabStats['mastered'] }}</span>
                    <span class="pt-vocab-stat-sub">{{ $vocabStats['mastery_rate'] }}% tổng số từ</span>
                </div>

                {{-- Số từ dễ quên --}}
                <div class="pt-vocab-stat-col">
                    <span class="pt-vocab-stat-label">Dễ quên</span>
                    <span class="pt-vocab-stat-number pt-vocab-stat-number--orange">{{ $vocabStats['forgotten'] }}</span>
                    <span class="pt-vocab-stat-sub">cần ôn luyện</span>
                </div>

                {{-- Tỉ lệ nắm vững --}}
                <div class="pt-vocab-stat-col">
                    <span class="pt-vocab-stat-label">Tỉ lệ nắm vững</span>
                    <span class="pt-vocab-stat-number pt-vocab-stat-number--blue">{{ $vocabStats['mastery_rate'] }}%</span>
                    <span class="pt-vocab-stat-sub">tiến độ học từ</span>
                </div>
            </div>

            {{-- Biểu đồ Doughnut thể hiện tỉ lệ từ nắm vững và dễ quên --}}
            @php
                $forgottenRate = $vocabStats['total_learned'] > 0 ? (100 - $vocabStats['mastery_rate']) : 0;
            @endphp
            <div class="pt-vocab-chart-row">
                <div class="pt-donut-container">
                    <svg viewBox="0 0 44 44" class="pt-donut-svg">
                        {{-- Vòng nền xám dày --}}
                        <circle cx="22" cy="22" r="15.91549430918954" fill="none" stroke="#F1F5F9" stroke-width="7.5"></circle>

                        @if($vocabStats['total_learned'] > 0)
                            {{-- Phân khúc Dễ quên (Cam) --}}
                            <circle cx="22" cy="22" r="15.91549430918954" fill="none" stroke="#F59E0B" stroke-width="7.5"
                                    stroke-dasharray="{{ $forgottenRate }} {{ 100 - $forgottenRate }}" stroke-dashoffset="-{{ $vocabStats['mastery_rate'] }}"></circle>

                            {{-- Phân khúc Nắm vững (Xanh lá) --}}
                            <circle cx="22" cy="22" r="15.91549430918954" fill="none" stroke="#22C55E" stroke-width="7.5"
                                    stroke-dasharray="{{ $vocabStats['mastery_rate'] }} {{ 100 - $vocabStats['mastery_rate'] }}"
                                    stroke-dashoffset="0"></circle>
                        @endif
                    </svg>
                    <div class="pt-donut-center-info">
                        <span class="pt-donut-center-val">{{ $vocabStats['mastery_rate'] }}%</span>
                        <span class="pt-donut-center-label">{{ $vocabStats['total_learned'] > 0 ? 'Nắm vững' : 'Chưa học' }}</span>
                    </div>
                </div>

                {{-- Chú giải số lượng từ --}}
                <div class="pt-vocab-chart-legends">
                    <div class="pt-vocab-legend-card">
                        <div class="pt-vocab-legend-left">
                            <span class="pt-vocab-legend-indicator pt-vocab-legend-indicator--green"></span>
                            <span class="pt-vocab-legend-title">Nắm vững</span>
                        </div>
                        <span class="pt-vocab-legend-val">{{ $vocabStats['mastered'] }} từ</span>
                    </div>

                    <div class="pt-vocab-legend-card">
                        <div class="pt-vocab-legend-left">
                            <span class="pt-vocab-legend-indicator pt-vocab-legend-indicator--orange"></span>
                            <span class="pt-vocab-legend-title">Dễ quên</span>
                        </div>
                        <span class="pt-vocab-legend-val">{{ $vocabStats['forgotten'] }} từ</span>
                    </div>
                </div>
            </div>

            {{-- Nút Xem chi tiết từ vựng --}}
            @if(($vocabStats['total_learned'] ?? 0) > 0)
                <div style="margin-top: 18px;">
                    <x-button variant="primary" size="medium" class="pt-btn-full-width" :href="url('/tu-vung')">
                        Xem chi tiết từ vựng
                    </x-button>
                </div>
            @endif
        </div>
    </section>

    {{-- =========================================================================
         PHẦN 5: HOẠT ĐỘNG GẦN ĐÂY
         ========================================================================= --}}
    <section class="pt-section" id="section-hoat-dong">
        <div class="pt-section-header">
            <h2 class="pt-section-title">Hoạt động gần đây</h2>
        </div>

        <div class="pt-card-box pt-card-box--flush" style="margin-bottom: 16px;">
            @forelse($recentActivities as $act)
                <a href="{{ $act['result_url'] }}" class="pt-activity-row" style="text-decoration: none; color: inherit; display: flex;">
                    <div class="pt-activity-left">
                        @if($act['icon'] === 'photo')
                            <div class="pt-activity-icon-wrap pt-activity-icon-wrap--photo">
                                {{-- Icon ảnh / tranh cho Part 1 --}}
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect>
                                    <circle cx="8.5" cy="8.5" r="1.5"></circle>
                                    <polyline points="21 15 16 10 5 21"></polyline>
                                </svg>
                            </div>
                        @else
                            <div class="pt-activity-icon-wrap pt-activity-icon-wrap--test">
                                {{-- Icon bài kiểm tra / đề thi --}}
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                    <polyline points="14 2 14 8 20 8"></polyline>
                                    <line x1="16" y1="13" x2="8" y2="13"></line>
                                    <line x1="16" y1="17" x2="8" y2="17"></line>
                                    <polyline points="10 9 9 9 8 9"></polyline>
                                </svg>
                            </div>
                        @endif

                        <div>
                            <h3 class="pt-activity-name">{{ $act['title'] }}</h3>
                            <p class="pt-activity-time">{{ $act['time'] }}</p>
                        </div>
                    </div>

                    <div class="pt-activity-right">
                        <span class="pt-activity-score-label">{{ $act['score_label'] }}</span>
                        <span class="pt-activity-score-number">{{ $act['score_val'] }}</span>
                    </div>
                </a>
            @empty
                <div style="padding: 32px 16px; text-align: center; color: var(--sp-text-muted, #64748B);">
                    <p style="font-size: 14.5px; font-weight: 700; margin: 0 0 4px; color: var(--sp-text-main, #111C2D);">Chưa có hoạt động nào</p>
                    <p style="font-size: 13px; margin: 0; color: var(--sp-text-light, #94A3B8);">Hãy bắt đầu luyện tập hoặc làm bài thi thử để theo dõi hoạt động học tập.</p>
                </div>
            @endforelse
        </div>

        @if(!empty($recentActivities))
            <div style="margin-top: 18px;">
                <x-button variant="primary" size="medium" class="pt-btn-full-width" :href="url('/lich-su')">
                    Xem tất cả
                </x-button>
            </div>
        @endif
    </section>

</div>

{{-- MODAL GIẢI THÍCH ĐỘ THÀNH THẠO --}}
<div class="pt-modal-overlay" id="ptMasteryModal" onclick="closeMasteryModal(event)">
    <div class="pt-modal-content" onclick="event.stopPropagation()">
        <div class="pt-modal-header">
            <h3 class="pt-modal-title">Về chỉ số Độ thành thạo</h3>
            <button type="button" class="pt-modal-close-btn" onclick="closeMasteryModal()" aria-label="Đóng popup">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="18" y1="6" x2="6" y2="18"></line>
                    <line x1="6" y1="6" x2="18" y2="18"></line>
                </svg>
            </button>
        </div>
        <div class="pt-modal-body">
            <p><strong>Độ thành thạo</strong> phản ánh năng lực thực tế của bạn trên từng phần thi dựa trên kết quả các lượt làm bài gần nhất kết hợp thuật toán đánh giá trọng số độ khó.</p>
            <p>Với các phần chưa thực hiện đủ số lượng câu tối thiểu, hệ thống sẽ hiển thị trạng thái <em>Chưa đánh giá</em> hoặc dự đoán tạm thời qua các câu hỏi tương quan.</p>
            <p>Hãy luyện tập thêm các câu hỏi trong mục <strong>Cải thiện</strong> để nâng cao độ thành thạo cho các Part còn yếu.</p>
        </div>
    </div>
</div>

@push('scripts')
<script>
    /**
     * StudyPrep Analytics - Sticky Navigation & Scroll Spy Controller
     */
    const sectionIds = [
        'section-phan-thi',
        'section-luyen-de',
        'section-diem-yeu',
        'section-tu-vung',
        'section-hoat-dong'
    ];

    let isManualScrolling = false;
    let manualScrollTimer = null;

    /**
     * Cuộn mượt đến phần nội dung tương ứng và trừ hao Header + Sticky Nav
     */
    function scrollToSection(targetId) {
        const targetEl = document.getElementById(targetId);
        if (!targetEl) return;

        isManualScrolling = true;
        clearTimeout(manualScrollTimer);

        // Cập nhật tab active ngay lập tức trên UI
        updateActiveNav(targetId);

        // Cuộn mượt (scroll-margin-top đã định nghĩa sẵn trên CSS)
        targetEl.scrollIntoView({
            behavior: 'smooth',
            block: 'start'
        });

        // Tự động mở khoá sau khi cuộn kết thúc
        manualScrollTimer = setTimeout(() => {
            isManualScrolling = false;
        }, 800);
    }

    /**
     * Cập nhật trạng thái active trên thanh điều hướng
     */
    function updateActiveNav(activeId) {
        const navButtons = document.querySelectorAll('.pt-nav-item');
        navButtons.forEach(btn => {
            const target = btn.getAttribute('data-target');
            if (target === activeId) {
                btn.classList.add('is-active');
                // Tự động cuộn thanh nav ngang nếu bị che trên mobile
                btn.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
            } else {
                btn.classList.remove('is-active');
            }
        });
    }

    /**
     * Scroll Spy: Lắng nghe sự kiện scroll của trang
     */
    function handleScrollSpy() {
        if (isManualScrolling) return;

        const navWrapper = document.getElementById('ptStickyNavWrapper');
        const headerOffset = window.innerWidth <= 768 ? 68 : 80;
        const navHeight = navWrapper ? navWrapper.offsetHeight : 50;
        const scrollThreshold = headerOffset + navHeight + 30;

        // Xử lý hiệu ứng khi dính sticky
        if (navWrapper) {
            const rect = navWrapper.getBoundingClientRect();
            if (rect.top <= headerOffset + 1) {
                navWrapper.classList.add('pt-sticky-nav-scrolled');
            } else {
                navWrapper.classList.remove('pt-sticky-nav-scrolled');
            }
        }

        // Kiểm tra xem đã cuộn đến sát đáy trang chưa (đảm bảo mục Hoạt động active chính xác)
        const isBottom = (window.innerHeight + window.scrollY) >= (document.documentElement.scrollHeight - 50);
        if (isBottom) {
            updateActiveNav('section-hoat-dong');
            return;
        }

        // Duyệt qua từng section để tìm vị trí hiện tại
        let currentSectionId = sectionIds[0];
        for (let i = 0; i < sectionIds.length; i++) {
            const sectionEl = document.getElementById(sectionIds[i]);
            if (sectionEl) {
                const rect = sectionEl.getBoundingClientRect();
                if (rect.top <= scrollThreshold) {
                    currentSectionId = sectionIds[i];
                }
            }
        }

        updateActiveNav(currentSectionId);
    }

    // Gắn sự kiện cuộn với requestAnimationFrame tối ưu hiệu năng
    let scrollRafId = null;
    window.addEventListener('scroll', () => {
        if (scrollRafId) return;
        scrollRafId = requestAnimationFrame(() => {
            handleScrollSpy();
            scrollRafId = null;
        });
    }, { passive: true });

    // Khởi tạo Scroll Spy ban đầu
    document.addEventListener('DOMContentLoaded', () => {
        handleScrollSpy();
    });

    /**
     * Chuyển đổi bộ lọc thời gian bài thi Full Test (AJAX cập nhật biểu đồ không nhảy trang)
     */
    function switchFilterPeriod(btn, period) {
        document.querySelectorAll('.pt-filter-pill-btn').forEach(b => b.classList.remove('is-active'));
        btn.classList.add('is-active');

        const box = document.getElementById('ptScoreChartBox');
        if (!box) return;

        fetch(`{{ route('phan-tich.chart-data') }}?period=${encodeURIComponent(period)}`, {
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            }
        })
        .then(response => response.json())
        .then(res => {
            if (res.success && res.data) {
                renderScoreChart(res.data);
            }
        })
        .catch(err => {
            console.error('Lỗi tải dữ liệu biểu đồ:', err);
        });
    }

    /**
     * Render lại SVG biểu đồ Full Test từ dữ liệu JSON trả về
     */
    function renderScoreChart(data) {
        const box = document.getElementById('ptScoreChartBox');
        if (!box) return;

        if (!data.has_attempts || !data.points || data.points.length === 0) {
            box.innerHTML = `
                <div class="pt-trend-empty-wrap" style="padding: 42px 16px; text-align: center;">
                    <div style="width: 52px; height: 52px; border-radius: 50%; background: #F1F5F9; color: #64748B; display: inline-flex; align-items: center; justify-content: center; margin-bottom: 12px;">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M3 3v18h18"></path>
                            <path d="m19 9-5 5-4-4-3 3"></path>
                        </svg>
                    </div>
                    <h3 style="font-size: 16px; font-weight: 800; color: #111C2D; margin: 0 0 6px;">Chưa có bài thi Full Test nào trong khoảng này</h3>
                    <p style="font-size: 13.5px; color: #64748B; margin: 0 0 16px; max-width: 440px; margin-left: auto; margin-right: auto;">
                        Hãy hoàn thành bài thi thử ở chế độ Full Test để theo dõi xu hướng điểm số.
                    </p>
                    <a href="{{ url('/thi-thu') }}" class="sp-btn sp-btn-primary sp-btn-small" style="text-decoration: none; display: inline-flex;">
                        Làm bài thi thử
                    </a>
                </div>
            `;
            return;
        }

        let linesHtml = '';
        if (data.listening_path) {
            linesHtml += `<path d="${data.listening_path}" fill="none" stroke="#6366F1" stroke-width="2" stroke-dasharray="4 4" />`;
        }
        if (data.reading_path) {
            linesHtml += `<path d="${data.reading_path}" fill="none" stroke="#06B6D4" stroke-width="2" stroke-dasharray="4 4" />`;
        }
        if (data.total_path) {
            linesHtml += `<path d="${data.total_path}" fill="none" stroke="#22C55E" stroke-width="2.5" />`;
        }

        let pointsHtml = '';
        data.points.forEach(pt => {
            const safeY = Math.max(14, pt.y_total - 10);
            pointsHtml += `
                <text x="${pt.x}" y="190" fill="#64748B" font-size="12" font-weight="700" text-anchor="middle">${pt.date_label}</text>
                <text x="${pt.x}" y="${safeY}" fill="#111C2D" font-size="13" font-weight="800" text-anchor="middle">${pt.total_score}</text>
                <circle cx="${pt.x}" cy="${pt.y_total}" r="4.5" fill="#FFFFFF" stroke="#22C55E" stroke-width="3">
                    <title>${pt.test_title}: ${pt.total_score} điểm (${pt.full_date})</title>
                </circle>
                <circle cx="${pt.x}" cy="${pt.y_reading}" r="4" fill="#FFFFFF" stroke="#06B6D4" stroke-width="2.5">
                    <title>Đọc: ${pt.reading_score} điểm</title>
                </circle>
                <circle cx="${pt.x}" cy="${pt.y_listening}" r="3.5" fill="#6366F1">
                    <title>Nghe: ${pt.listening_score} điểm</title>
                </circle>
            `;
        });

        let bannerHtml = '';
        if (data.is_single_attempt) {
            bannerHtml = `
                <div class="pt-trend-notice-banner" id="ptTrendNoticeBanner">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="12" y1="16" x2="12" y2="12"></line>
                        <line x1="12" y1="8" x2="12.01" y2="8"></line>
                    </svg>
                    <span>Chỉ có 1 lần thi trong khoảng này — chưa đủ để thấy xu hướng.</span>
                </div>
            `;
        }

        box.innerHTML = `
            <div class="pt-score-chart-canvas-area" id="ptScoreChartCanvasArea">
                <svg viewBox="0 0 760 200" preserveAspectRatio="none" style="width: 100%; height: 100%;">
                    <line x1="40" y1="20" x2="740" y2="20" stroke="#CBD5E1" stroke-width="1.2" stroke-dasharray="0" />
                    <text x="30" y="24" fill="#94A3B8" font-size="11" font-weight="600" text-anchor="end">990</text>

                    <line x1="40" y1="95" x2="740" y2="95" stroke="#E2E8F0" stroke-width="1" stroke-dasharray="3 3" />
                    <text x="30" y="99" fill="#94A3B8" font-size="11" font-weight="600" text-anchor="end">495</text>

                    <line x1="40" y1="170" x2="740" y2="170" stroke="#CBD5E1" stroke-width="1.2" stroke-dasharray="0" />
                    <text x="30" y="174" fill="#94A3B8" font-size="11" font-weight="600" text-anchor="end">0</text>

                    ${linesHtml}
                    ${pointsHtml}
                </svg>
            </div>
            <div class="pt-chart-legends">
                <span class="pt-legend-item">
                    <span class="pt-legend-dot pt-legend-dot--listening"></span>
                    Nghe
                </span>
                <span class="pt-legend-item">
                    <span class="pt-legend-dot pt-legend-dot--reading"></span>
                    Đọc
                </span>
                <span class="pt-legend-item">
                    <span class="pt-legend-dot pt-legend-dot--fulltest"></span>
                    Full Test
                </span>
            </div>
            ${bannerHtml}
        `;
    }

    /**
     * Quản lý modal Tìm hiểu thêm Độ thành thạo
     */
    function openMasteryModal() {
        const modal = document.getElementById('ptMasteryModal');
        if (modal) {
            modal.classList.add('is-open');
            document.body.style.overflow = 'hidden';
        }
    }

    function closeMasteryModal(e) {
        if (e && e.target !== e.currentTarget && !e.target.closest('.pt-modal-close-btn')) {
            return;
        }
        const modal = document.getElementById('ptMasteryModal');
        if (modal) {
            modal.classList.remove('is-open');
            document.body.style.overflow = '';
        }
    }

    // Đóng modal bằng phím Escape
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            closeMasteryModal();
        }
    });

    /**
     * =========================================================================
     * AI ANALYSIS CONTROLLER (BE-023.3)
     * Xử lý luồng Phân tích AI, countdown cooldown, cập nhật UI và xử lý lỗi
     * =========================================================================
     */
    let isAiAnalyzing = false;
    let cooldownTimerInterval = null;

    const PART_NAMES = {
        1: 'Part 1: Mô tả tranh',
        2: 'Part 2: Hỏi & Đáp',
        3: 'Part 3: Hội thoại',
        4: 'Part 4: Bài nói ngắn',
        5: 'Part 5: Hoàn thành câu',
        6: 'Part 6: Hoàn thành đoạn văn',
        7: 'Part 7: Đọc hiểu'
    };

    /**
     * Định dạng số giây thành chuỗi hh:mm:ss hoặc mm:ss
     */
    function formatCooldownSeconds(totalSec) {
        if (totalSec <= 0) return '00:00';
        const h = Math.floor(totalSec / 3600);
        const m = Math.floor((totalSec % 3600) / 60);
        const s = totalSec % 60;
        if (h > 0) {
            return `${h} giờ ${m.toString().padStart(2, '0')} phút ${s.toString().padStart(2, '0')} giây`;
        }
        return `${m} phút ${s.toString().padStart(2, '0')} giây`;
    }

    /**
     * Khởi tạo bộ đếm ngược Cooldown
     */
    function initCooldownCountdown() {
        const timerEl = document.getElementById('cooldownCountdown');
        if (!timerEl) return;

        let remainingSec = parseInt(timerEl.getAttribute('data-remaining') || '0', 10);
        if (remainingSec <= 0) return;

        timerEl.textContent = formatCooldownSeconds(remainingSec);

        clearInterval(cooldownTimerInterval);
        cooldownTimerInterval = setInterval(() => {
            remainingSec -= 1;
            if (remainingSec <= 0) {
                clearInterval(cooldownTimerInterval);
                timerEl.textContent = '00:00';
                // Kiểm tra lại điều kiện thực tế từ Backend khi hết countdown
                checkAiEligibilityStatus();
            } else {
                timerEl.textContent = formatCooldownSeconds(remainingSec);
            }
        }, 1000);
    }

    /**
     * Kiểm tra điều kiện phân tích AI từ Backend (GET chỉ đọc)
     */
    function checkAiEligibilityStatus() {
        fetch('{{ route('phan-tich.ai-status') }}', {
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            }
        })
        .then(res => res.json())
        .then(data => {
            if (data.success && data.eligibility) {
                applyEligibilityState(data.eligibility);
            }
        })
        .catch(err => {
            console.error('Lỗi kiểm tra điều kiện AI:', err);
        });
    }

    /**
     * Áp dụng trạng thái điều kiện phân tích lên giao diện
     */
    function applyEligibilityState(eligibility) {
        const btn = document.getElementById('btnAiAnalyze');
        const noticeBox = document.getElementById('aiStatusNotice');
        const noticeContent = document.getElementById('aiStatusNoticeContent');

        if (!btn || !noticeBox || !noticeContent) return;

        if (eligibility.eligible) {
            btn.disabled = false;
            noticeBox.className = 'pt-ai-notice-box pt-ai-notice-box--success';
            noticeBox.style.display = 'flex';
            if (eligibility.is_first_analysis) {
                noticeContent.textContent = 'Bạn đã đủ điều kiện để thực hiện phân tích năng lực lần đầu!';
            } else {
                noticeContent.textContent = 'Có dữ liệu học tập mới. Bạn có thể cập nhật phân tích AI để xem kết quả mới nhất.';
            }
        } else {
            btn.disabled = true;
            const code = eligibility.reason_code;
            if (code === 'COOLDOWN_ACTIVE') {
                noticeBox.className = 'pt-ai-notice-box pt-ai-notice-box--warning';
                noticeBox.style.display = 'flex';
                noticeContent.innerHTML = `Thời gian giãn cách: còn <strong id="cooldownCountdown" data-remaining="${eligibility.cooldown_remaining_seconds}">...</strong> trước khi có thể cập nhật phân tích mới.`;
                initCooldownCountdown();
            } else if (code === 'MOCK_TEST_REQUIRED') {
                noticeBox.className = 'pt-ai-notice-box pt-ai-notice-box--warning';
                noticeBox.style.display = 'flex';
                noticeContent.innerHTML = 'Cần hoàn thành ít nhất một bài Luyện từng phần hoặc Thi thử hợp lệ trước khi phân tích AI. <a href="{{ route('thi-thu') }}">Làm bài thi thử ngay &rarr;</a>';
            } else if (code === 'INSUFFICIENT_DATA') {
                noticeBox.className = 'pt-ai-notice-box pt-ai-notice-box--warning';
                noticeBox.style.display = 'flex';
                noticeContent.innerHTML = 'Cần có ít nhất một Part hoàn thành tối thiểu 5 câu hỏi để đủ dữ liệu đánh giá độ thành thạo. <a href="{{ route('luyen-tap') }}">Luyện tập ngay &rarr;</a>';
            } else if (code === 'INSUFFICIENT_NEW_RESPONSES') {
                noticeBox.className = 'pt-ai-notice-box pt-ai-notice-box--info';
                noticeBox.style.display = 'flex';
                const cur = eligibility.new_question_responses || 0;
                const req = eligibility.required_new_question_responses || 50;
                noticeContent.textContent = `Cần hoàn thành thêm ít nhất 1 bài thi thử mới hoặc tối thiểu ${req} lượt câu hỏi mới để cập nhật phân tích (Hiện có ${cur}/${req} câu mới).`;
            } else if (code === 'NO_NEW_DATA') {
                noticeBox.className = 'pt-ai-notice-box pt-ai-notice-box--info';
                noticeBox.style.display = 'flex';
                noticeContent.textContent = 'Dữ liệu học tập chưa có sự thay đổi kể từ lần phân tích gần nhất.';
            } else if (code === 'USER_DAILY_LIMIT_EXCEEDED') {
                noticeBox.className = 'pt-ai-notice-box pt-ai-notice-box--warning';
                noticeBox.style.display = 'flex';
                noticeContent.textContent = 'Bạn đã đạt giới hạn số lần phân tích AI trong ngày. Vui lòng quay lại vào ngày mai.';
            } else if (code === 'GLOBAL_RPM_LIMIT_EXCEEDED' || code === 'GLOBAL_RPD_LIMIT_EXCEEDED' || code === 'GLOBAL_TPM_LIMIT_EXCEEDED') {
                noticeBox.className = 'pt-ai-notice-box pt-ai-notice-box--warning';
                noticeBox.style.display = 'flex';
                noticeContent.textContent = 'Hạn mức hệ thống AI đang tạm thời đạt giới hạn, vui lòng thử lại sau giây lát.';
            } else {
                noticeBox.className = 'pt-ai-notice-box pt-ai-notice-box--warning';
                noticeBox.style.display = 'flex';
                noticeContent.textContent = eligibility.message || 'Chưa đủ điều kiện phân tích AI.';
            }
        }
    }

    /**
     * Kích hoạt tiến trình phân tích AI khi người dùng chủ động nhấn nút
     */
    function triggerAiAnalysis() {
        if (isAiAnalyzing) return;

        const btn = document.getElementById('btnAiAnalyze');
        const btnText = document.getElementById('btnAiAnalyzeText');
        const btnSpinner = document.getElementById('btnAiAnalyzeSpinner');
        const btnIcon = document.getElementById('btnAiAnalyzeIcon');
        const noticeBox = document.getElementById('aiStatusNotice');
        const noticeContent = document.getElementById('aiStatusNoticeContent');

        isAiAnalyzing = true;
        btn.disabled = true;
        if (btnSpinner) btnSpinner.style.display = 'inline-block';
        if (btnIcon) btnIcon.style.display = 'none';
        if (btnText) btnText.textContent = 'Đang phân tích...';

        if (noticeBox && noticeContent) {
            noticeBox.className = 'pt-ai-notice-box pt-ai-notice-box--info';
            noticeBox.style.display = 'flex';
            noticeContent.textContent = 'StudyPrep AI đang tổng hợp kết quả học tập và phân tích điểm mạnh, điểm yếu... Vui lòng không đóng trình duyệt.';
        }

        fetch('{{ route('phan-tich.ai-analysis') }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            }
        })
        .then(async response => {
            const data = await response.json().catch(() => ({}));
            return { ok: response.ok, status: response.status, data: data };
        })
        .then(res => {
            const data = res.data;
            if (res.ok && data.success && data.result) {
                // Phân tích thành công -> Cập nhật kết quả trên giao diện ngay lập tức
                handleAiAnalysisSuccess(data.result);
                if (noticeBox && noticeContent) {
                    noticeBox.className = 'pt-ai-notice-box pt-ai-notice-box--success';
                    noticeBox.style.display = 'flex';
                    noticeContent.textContent = 'Phân tích năng lực bằng AI thành công!';
                }
                // Sau 2 giây, cập nhật trạng thái điều kiện (bật cooldown)
                setTimeout(() => {
                    checkAiEligibilityStatus();
                }, 1500);
            } else {
                handleAiAnalysisFailure(data, res.status);
            }
        })
        .catch(err => {
            console.error('Lỗi gửi yêu cầu phân tích AI:', err);
            if (noticeBox && noticeContent) {
                noticeBox.className = 'pt-ai-notice-box pt-ai-notice-box--danger';
                noticeBox.style.display = 'flex';
                noticeContent.textContent = 'Không thể kết nối đến máy chủ. Vui lòng kiểm tra đường truyền và thử lại.';
            }
            checkAiEligibilityStatus();
        })
        .finally(() => {
            isAiAnalyzing = false;
            if (btnSpinner) btnSpinner.style.display = 'none';
            if (btnIcon) btnIcon.style.display = 'inline-block';
            if (btnText) btnText.textContent = 'Cập nhật phân tích AI';
        });
    }

    /**
     * Xử lý cập nhật DOM khi phân tích thành công
     */
    function handleAiAnalysisSuccess(result) {
        // 1. Cập nhật ngày giờ phân tích
        const descEl = document.getElementById('ptAiCardDesc');
        if (descEl && result.analyzed_at) {
            const d = new Date(result.analyzed_at);
            const dStr = ('0' + d.getDate()).slice(-2) + '/' + ('0' + (d.getMonth() + 1)).slice(-2) + '/' + d.getFullYear() + ' ' + ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2);
            descEl.innerHTML = `Phân tích gần nhất: <strong id="ptAnalyzedAtText">${dStr}</strong>`;
        }

        // 2. Cập nhật Thẻ KPI Kỹ năng yếu nhất
        const valEl = document.getElementById('weakestSkillVal');
        const descWeakEl = document.getElementById('weakestSkillDesc');
        if (valEl && descWeakEl) {
            const smLis = (result.skill_mastery || []).find(s => s.skill_code === 'LISTENING') || (result.skill_mastery && result.skill_mastery[0]);
            const smRea = (result.skill_mastery || []).find(s => s.skill_code === 'READING') || (result.skill_mastery && result.skill_mastery[1]);
            const lisM = smLis ? smLis.mastery : null;
            const reaM = smRea ? smRea.mastery : null;
            const lisP = smLis ? (smLis.evaluated_parts || 0) : 0;
            const reaP = smRea ? (smRea.evaluated_parts || 0) : 0;

            if (result.weakest_skill === 'LISTENING') {
                valEl.textContent = 'Kỹ năng nghe';
                descWeakEl.textContent = `Độ thành thạo: ${lisM !== null ? Math.round(lisM * 10) / 10 + '%' : '---'} · Đã đánh giá ${lisP}/4 Part`;
            } else if (result.weakest_skill === 'READING') {
                valEl.textContent = 'Kỹ năng đọc';
                descWeakEl.textContent = `Độ thành thạo: ${reaM !== null ? Math.round(reaM * 10) / 10 + '%' : '---'} · Đã đánh giá ${reaP}/3 Part`;
            } else {
                if (lisP < 4 || reaP < 3) {
                    valEl.textContent = 'Chưa đủ dữ liệu';
                    descWeakEl.textContent = `Cần đánh giá đủ 7 Part để so sánh kỹ năng (Nghe: ${lisP}/4, Đọc: ${reaP}/3 Part).`;
                } else if (lisM !== null && reaM !== null && lisM >= 60 && reaM >= 60) {
                    valEl.textContent = 'Không có kỹ năng yếu';
                    descWeakEl.textContent = `Cả hai kỹ năng Nghe (${Math.round(lisM * 10) / 10}%) và Đọc (${Math.round(reaM * 10) / 10}%) đều đạt mức khá/tốt.`;
                } else {
                    valEl.textContent = 'Hai kỹ năng cân bằng';
                    descWeakEl.textContent = `Độ thành thạo Nghe và Đọc tương đương nhau (Nghe: ${lisM !== null ? Math.round(lisM * 10) / 10 + '%' : '---'}, Đọc: ${reaM !== null ? Math.round(reaM * 10) / 10 + '%' : '---'}).`;
                }
            }
        }

        // 3. Cập nhật Thẻ Kỹ năng Nghe & Đọc
        const lisValEl = document.getElementById('listeningMasteryVal');
        const lisMetaEl = document.getElementById('listeningEvaluatedMeta');
        const reaValEl = document.getElementById('readingMasteryVal');
        const reaMetaEl = document.getElementById('readingEvaluatedMeta');

        const smLis = (result.skill_mastery || []).find(s => s.skill_code === 'LISTENING') || (result.skill_mastery && result.skill_mastery[0]);
        const smRea = (result.skill_mastery || []).find(s => s.skill_code === 'READING') || (result.skill_mastery && result.skill_mastery[1]);

        if (smLis) {
            if (lisValEl) lisValEl.textContent = smLis.mastery !== null ? Math.round(smLis.mastery * 10) / 10 + '%' : 'Chưa đủ dữ liệu';
            if (lisMetaEl) lisMetaEl.textContent = `Đã đánh giá ${smLis.evaluated_parts || 0}/4 Part`;
        }
        if (smRea) {
            if (reaValEl) reaValEl.textContent = smRea.mastery !== null ? Math.round(smRea.mastery * 10) / 10 + '%' : 'Chưa đủ dữ liệu';
            if (reaMetaEl) reaMetaEl.textContent = `Đã đánh giá ${smRea.evaluated_parts || 0}/3 Part`;
        }

        // 4. Cập nhật Bảng 7 Part Mastery
        const boxEl = document.getElementById('ptPartMasteryBox');
        if (boxEl && result.part_mastery && result.part_mastery.length === 7) {
            const insightsMap = {};
            if (result.part_insights) {
                result.part_insights.forEach(pi => { insightsMap[pi.part] = pi; });
            }

            let newHtml = '';
            result.part_mastery.forEach(p => {
                const pNum = p.part;
                const m = p.mastery;
                const lvl = p.mastery_level;
                const conf = p.confidence;
                const uq = p.unique_questions || 0;

                let pillClass = 'pt-status-pill--neutral';
                let pillText = conf === 'INSUFFICIENT' ? 'Chưa đủ dữ liệu' : 'Chưa có dữ liệu';
                let fillClass = 'pt-mastery-fill--striped';
                let fillWidth = '100%';
                let pctText = '<span class="pt-mastery-percent--unrated">---</span>';

                if (m !== null) {
                    const roundedM = Math.round(m * 10) / 10;
                    fillWidth = Math.max(0, Math.min(100, roundedM)) + '%';
                    pctText = roundedM + '%';

                    if (lvl === 'WEAK') {
                        pillClass = 'pt-status-pill--red';
                        pillText = 'Yếu';
                        fillClass = 'pt-mastery-fill--red';
                    } else if (lvl === 'NEEDS_IMPROVEMENT') {
                        pillClass = 'pt-status-pill--orange';
                        pillText = 'Cần cải thiện';
                        fillClass = 'pt-mastery-fill--orange';
                    } else if (lvl === 'AVERAGE') {
                        pillClass = 'pt-status-pill--orange';
                        pillText = 'Trung bình';
                        fillClass = 'pt-mastery-fill--orange';
                    } else if (lvl === 'GOOD') {
                        pillClass = 'pt-status-pill--green';
                        pillText = 'Khá';
                        fillClass = 'pt-mastery-fill--green';
                    } else if (lvl === 'EXCELLENT') {
                        pillClass = 'pt-status-pill--green';
                        pillText = 'Tốt';
                        fillClass = 'pt-mastery-fill--green';
                    }
                }

                const pi = insightsMap[pNum];
                let insightHtml = '';
                if (pi && pi.comment) {
                    const isDet = (pi.analysis_level === 'DETAILED');
                    insightHtml = `
                        <div style="grid-column: 1 / -1; margin-top: 4px;">
                            <div class="pt-part-insight-comment">
                                <span class="pt-badge-level ${isDet ? 'pt-badge-level--detailed' : 'pt-badge-level--general'}">
                                    ${isDet ? 'Chi tiết' : 'Tổng quan'}
                                </span>
                                <span>${escapeHtml(pi.comment)}</span>
                            </div>
                        </div>
                    `;
                }

                newHtml += `
                    <div class="pt-mastery-row" data-part="${pNum}">
                        <div class="pt-mastery-left">
                            <span class="pt-mastery-part-title">${PART_NAMES[pNum] || 'Part ' + pNum}</span>
                            <span class="pt-status-pill ${pillClass}">${pillText}</span>
                            ${uq > 0 ? `<span style="font-size: 11.5px; color: #94A3B8; font-weight: 600;">(Đã đánh giá ${uq} câu)</span>` : ''}
                        </div>
                        <div class="pt-mastery-mid">
                            <span class="pt-mastery-label">Độ thành thạo</span>
                            <div class="pt-mastery-track">
                                <div class="pt-mastery-fill ${fillClass}" style="width: ${fillWidth};"></div>
                            </div>
                        </div>
                        <div class="pt-mastery-percent">${pctText}</div>
                        ${insightHtml}
                    </div>
                `;
            });
            boxEl.innerHTML = newHtml;
        }

        // 5. Cập nhật AI Summary Card
        const sumCard = document.getElementById('ptAiSummaryCard');
        const sumText = document.getElementById('ptAiSummaryText');
        if (sumCard && sumText) {
            if (result.summary) {
                sumText.textContent = result.summary;
                sumCard.style.display = 'block';
            } else {
                sumCard.style.display = 'none';
            }
        }

        // 6. Cập nhật Top 3 Điểm yếu
        const topWeakContainer = document.getElementById('ptTopWeaknessesContainer');
        const allWeaknessesBtnWrap = document.getElementById('ptAllWeaknessesBtnWrap');
        const weaknessDetailUrl = @json(url('/cai-thien?tab=weakness'));
        if (topWeakContainer) {
            const twp = result.top_weak_points || [];
            if (twp.length === 0) {
                topWeakContainer.innerHTML = `
                    <div class="pt-card-box pt-card-box--flush" style="margin-top: 14px; margin-bottom: 16px; padding: 28px 16px; text-align: center;">
                        <p style="font-size: 14.5px; font-weight: 700; margin: 0 0 4px; color: var(--sp-text-main, #111C2D);">Không có điểm yếu dưới ngưỡng cần cải thiện</p>
                        <p style="font-size: 13px; margin: 0; color: var(--sp-text-light, #94A3B8);">Bạn đang duy trì độ thành thạo tốt trên các phần thi đã làm (đều từ 60% trở lên).</p>
                    </div>
                `;
                if (allWeaknessesBtnWrap) {
                    allWeaknessesBtnWrap.innerHTML = '';
                    allWeaknessesBtnWrap.style.display = 'none';
                    allWeaknessesBtnWrap.style.marginTop = '';
                }
            } else {
                let weakHtml = '<div class="pt-card-box pt-card-box--flush" style="margin-top: 14px; margin-bottom: 16px;">';
                twp.forEach((item, idx) => {
                    const r = item.rank || (idx + 1);
                    const sk = item.skill_code === 'LISTENING' ? 'NGHE' : 'ĐỌC';
                    const pt = item.part || '';
                    const isDet = (item.analysis_level === 'DETAILED');
                    const pm = item.part_mastery !== null ? Math.round(item.part_mastery * 10) / 10 + '%' : '---';

                    weakHtml += `
                        <div class="pt-weakness-row">
                            <div class="pt-weakness-rank-badge">${r}</div>
                            <div class="pt-weakness-info">
                                <div class="pt-weakness-meta">
                                    ${sk} · PART ${pt}
                                    <span class="pt-badge-level ${isDet ? 'pt-badge-level--detailed' : 'pt-badge-level--general'}" style="margin-left: 6px;">
                                        ${isDet ? 'Chi tiết' : 'Tổng quan'}
                                    </span>
                                </div>
                                <div class="pt-weakness-name-row">
                                    <h3 class="pt-weakness-name">${escapeHtml(item.title || 'Điểm yếu')}</h3>
                                </div>
                                ${item.reason ? `<p style="font-size: 13px; color: #64748B; margin: 2px 0 4px; line-height: 1.45;">${escapeHtml(item.reason)}</p>` : ''}
                                <p class="pt-weakness-rate-text">Độ thành thạo Part ${pt}: ${pm}</p>
                            </div>
                        </div>
                    `;
                });
                weakHtml += '</div>';
                topWeakContainer.innerHTML = weakHtml;
                if (allWeaknessesBtnWrap) {
                    allWeaknessesBtnWrap.style.display = '';
                    allWeaknessesBtnWrap.style.marginTop = '18px';
                    allWeaknessesBtnWrap.innerHTML = `<a href="${weaknessDetailUrl}" class="pt-btn-full-width sp-btn sp-btn--primary sp-btn--medium">Xem tất cả điểm yếu &amp; Đề xuất luyện tập</a>`;
                }
            }
        }
    }

    /**
     * Xử lý khi yêu cầu phân tích thất bại
     */
    function handleAiAnalysisFailure(data, status) {
        const noticeBox = document.getElementById('aiStatusNotice');
        const noticeContent = document.getElementById('aiStatusNoticeContent');

        if (!noticeBox || !noticeContent) return;

        noticeBox.className = 'pt-ai-notice-box pt-ai-notice-box--danger';
        noticeBox.style.display = 'flex';

        const code = data ? data.reason_code : '';
        let msg = (data && data.message) ? data.message : 'Yêu cầu phân tích AI không thành công. Vui lòng thử lại sau.';

        if (code === 'ANALYSIS_IN_PROGRESS') {
            msg = 'Tiến trình phân tích đang được xử lý bởi một phiên khác. Vui lòng chờ trong giây lát.';
        } else if (code === 'COOLDOWN_ACTIVE') {
            msg = 'Bạn cần chờ hết thời gian giãn cách trước khi cập nhật phân tích mới.';
        } else if (code === 'USER_DAILY_LIMIT_EXCEEDED') {
            msg = 'Bạn đã đạt giới hạn số lần phân tích AI trong ngày. Vui lòng quay lại vào ngày mai.';
        } else if (code === 'GLOBAL_RPM_LIMIT_EXCEEDED' || code === 'GLOBAL_RPD_LIMIT_EXCEEDED' || code === 'GLOBAL_TPM_LIMIT_EXCEEDED') {
            msg = 'Hệ thống AI đang tạm thời đạt giới hạn xử lý. Vui lòng thử lại sau giây lát.';
        }

        noticeContent.textContent = msg;

        // Khôi phục trạng thái nút dựa trên điều kiện hiện tại
        checkAiEligibilityStatus();
    }

    /**
     * Escape HTML an toàn
     */
    function escapeHtml(str) {
        if (!str) return '';
        const div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }

    // Khởi tạo trạng thái ban đầu khi tải trang
    document.addEventListener('DOMContentLoaded', () => {
        initCooldownCountdown();
    });
</script>
@endpush

</x-layouts.app>
