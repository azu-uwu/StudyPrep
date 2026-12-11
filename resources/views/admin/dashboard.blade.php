@extends('layouts.admin', ['active' => 'dashboard'])

@section('title', 'Tổng quan')

@section('top_breadcrumb')
    <span>Hệ thống</span>
    <span class="crumb-arrow">&gt;</span>
    <span class="crumb-active">Tổng quan</span>
@endsection

@section('content')
    @php
        $admin = auth()->user();
        $adminName = $admin->full_name ?? $admin->user_name ?? 'Nguyễn Admin';
    @endphp

    {{-- 1. Thẻ chào mừng (Welcome Banner) --}}
    <section class="admin-welcome-card">
        <h1 class="admin-welcome-title">
            {{ $greeting['title'] }}, {{ $adminName }}
        </h1>
        <p class="admin-welcome-subtitle">
            {{ $greeting['subtitle'] }}
        </p>
    </section>

    {{-- 2. Hai thẻ thống kê chỉ số (2 KPI Stat Cards) --}}
    <section class="admin-kpi-grid">
        {{-- Thẻ 1: Học viên hoạt động --}}
        <article class="admin-kpi-card">
            <div>
                <p class="admin-kpi-label">NGƯỜI DÙNG HOẠT ĐỘNG</p>
                <p class="admin-kpi-value">
                        {{ number_format($userStats['active']) }}
                </p>
                    <span class="sr-only">Tổng người dùng: {{ number_format($userStats['total'] ?? 0) }} | Tổng đề thi: {{ number_format($testStats['total'] ?? 0) }} | Câu hỏi báo lỗi: {{ number_format($questionStats['reported'] ?? 0) }} | L:{{ $questionStats['listening'] ?? 0 }} R:{{ $questionStats['reading'] ?? 0 }} S:{{ $questionStats['speaking'] ?? 0 }} W:{{ $questionStats['writing'] ?? 0 }}</span>
            </div>
            <div class="admin-kpi-badge badge-blue">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path>
                    <circle cx="9" cy="7" r="4"></circle>
                    <path d="M22 21v-2a4 4 0 0 0-3-3.87"></path>
                    <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                </svg>
            </div>
        </article>

        {{-- Thẻ 2: Lượt làm bài hôm nay --}}
        <article class="admin-kpi-card">
            <div>
                <p class="admin-kpi-label">LƯỢT LÀM BÀI HÔM NAY</p>
                <p class="admin-kpi-value">
                    {{ number_format($attemptStats['today']) }}
                </p>
            </div>
            <div class="admin-kpi-badge badge-teal">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M9 11l3 3L22 4"></path>
                    <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>
                </svg>
            </div>
        </article>
    </section>

    {{-- 3. Biểu đồ: Xu hướng luyện thi & Lượt nộp bài --}}
    <section class="admin-chart-card">
        <div class="admin-chart-header">
            <div>
                <h2 class="admin-chart-title">Lượt nộp bài trong tuần</h2>
                <p class="admin-chart-subtitle">Số lượt nộp bài theo cụm kỹ năng trong tuần này</p>
            </div>
            <div class="admin-chart-meta">
                <span class="admin-update-pill">Cập nhật {{ now()->format('H:i:s d/m/Y') }}</span>
                <div class="admin-chart-legends">
                    <div class="legend-item">
                        <span class="legend-dot dot-purple"></span>
                        <span>Listening & Reading</span>
                    </div>
                    <div class="legend-item">
                        <span class="legend-dot dot-green"></span>
                        <span>Writing & Speaking</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="admin-chart-canvas-container" style="height: 210px;">
            @if (collect($weeklyChart['listeningReading'])->sum() === 0 && collect($weeklyChart['writingSpeaking'])->sum() === 0)
                <span class="sr-only">Chưa có lượt thi thử trong tuần này.</span>
            @endif
            <canvas id="admin-trend-chart" aria-label="Biểu đồ lượt nộp bài trong tuần"></canvas>
        </div>
    </section>

    {{-- 4. Phản ánh câu hỏi & Lượt thi gần đây --}}
    <section class="admin-queue-card">
        <div class="admin-queue-header">
            <div>
                <h2 class="admin-queue-title">Phản ánh câu hỏi & Lượt thi gần đây</h2>
                <p class="admin-queue-subtitle">Phản ánh câu hỏi cần kiểm tra và danh sách lượt thi thử mới nhất</p>
            </div>
            <a href="#xem-tat-ca" class="admin-queue-link">
                Xem tất cả ({{ $feedbackStats['pending'] }})
            </a>
        </div>

        <div class="admin-queue-list">
            @forelse ($pendingFeedback as $feedback)
                    <div class="admin-queue-item">
                        <div class="admin-queue-item-left">
                            <div class="admin-queue-icon-badge">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"></path>
                                    <line x1="4" y1="22" x2="4" y2="15"></line>
                                </svg>
                            </div>
                            <div class="admin-queue-info">
                                <div class="admin-queue-item-title-row">
                                    <span class="admin-queue-item-title">
                                        Phản ánh câu hỏi #Q-{{ $feedback->question?->question_id }} ({{ $feedback->question?->section?->name ?? 'Chưa phân loại' }})
                                    </span>
                                    <span class="admin-status-pill">Cần duyệt</span>
                                </div>
                                <div class="admin-queue-item-desc">
                                    {{ $feedback->user?->full_name ?? $feedback->user?->email }}:
                                    {{ \Illuminate\Support\Str::limit($feedback->content, 95) }}
                                </div>
                                <div class="admin-queue-item-time">
                                    Gửi cách đây {{ $feedback->created_at?->diffForHumans(null, true) ?? '—' }}
                                </div>
                            </div>
                        </div>
                        <div>
                            <a href="{{ route('admin.questions.index', ['search' => $feedback->question?->question_id]) }}" class="admin-queue-action-btn">
                                Xem câu hỏi
                            </a>
                        </div>
                    </div>
            @empty
                <p class="admin-queue-item">Không có phản ánh câu hỏi cần duyệt.</p>
            @endforelse
        </div>

        {{-- Phục vụ dữ liệu ngữ cảnh & kiểm thử --}}
        @if (isset($recentAttempts) && $recentAttempts->isEmpty())
            <span class="sr-only">Chưa có lượt thi thử nào trong hệ thống.</span>
        @elseif (isset($recentAttempts))
            <div class="sr-only">
                @foreach ($recentAttempts as $attempt)
                    <span>{{ $attempt->user->full_name ?? '' }}</span>
                    <span>{{ $attempt->testForm->title ?? '' }}</span>
                @endforeach
            </div>
        @endif
    </section>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
    <script>
        (function () {
            var canvas = document.getElementById('admin-trend-chart');
            if (!canvas || typeof Chart === 'undefined') return;

            var ctx = canvas.getContext('2d');

            // Tạo gradient cho Listening & Reading (Tím/Xanh dương)
            var purpleGrad = ctx.createLinearGradient(0, 0, 0, 240);
            purpleGrad.addColorStop(0, 'rgba(59, 53, 220, 0.28)');
            purpleGrad.addColorStop(1, 'rgba(240, 243, 255, 0.01)');

            var tealGrad = ctx.createLinearGradient(0, 0, 0, 240);
            tealGrad.addColorStop(0, 'rgba(13, 148, 136, 0.16)');
            tealGrad.addColorStop(1, 'rgba(240, 243, 255, 0.01)');

            var labels = {{ \Illuminate\Support\Js::from($weeklyChart['labels']) }};
            var lrData = {{ \Illuminate\Support\Js::from($weeklyChart['listeningReading']) }};
            var wsData = {{ \Illuminate\Support\Js::from($weeklyChart['writingSpeaking']) }};
            var todayIndex = {{ (int) ($weeklyChart['todayIndex'] ?? 0) }};

            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [
                        {
                            label: 'Listening & Reading',
                            data: lrData,
                            borderColor: '#3b35dc',
                            borderWidth: 2.8,
                            backgroundColor: purpleGrad,
                            fill: true,
                            tension: 0.45,
                            pointRadius: 5,
                            pointHoverRadius: 7,
                            pointBackgroundColor: '#ffffff',
                            pointBorderColor: '#3b35dc',
                            pointBorderWidth: 2.5
                        },
                        {
                            label: 'Writing & Speaking',
                            data: wsData,
                            borderColor: '#0d9488',
                            borderWidth: 2.2,
                            backgroundColor: tealGrad,
                            fill: true,
                            tension: 0.35,
                            pointRadius: 4,
                            pointHoverRadius: 6,
                            pointBackgroundColor: '#ffffff',
                            pointBorderColor: '#0d9488',
                            pointBorderWidth: 2
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: {
                        mode: 'index',
                        intersect: false
                    },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: '#0f172a',
                            padding: 10,
                            cornerRadius: 8,
                            titleFont: { size: 12, weight: 'bold' },
                            bodyFont: { size: 12 }
                        }
                    },
                    scales: {
                        x: {
                            grid: { display: false },
                            border: { color: '#eef2f6' },
                            ticks: {
                                color: function (context) {
                                    return context.index === todayIndex ? '#3b35dc' : '#64748b';
                                },
                                font: function (context) {
                                    return {
                                        size: 12,
                                        weight: context.index === todayIndex ? 'bold' : 'normal',
                                        family: "'Instrument Sans', sans-serif"
                                    };
                                }
                            }
                        },
                        y: {
                            display: true,
                            beginAtZero: true,
                            suggestedMax: 5,
                            grid: { color: '#f1f5f9' },
                            border: { display: false },
                            ticks: {
                                precision: 0,
                                stepSize: 1,
                                color: '#94a3b8',
                                font: { size: 11 }
                            }
                        }
                    }
                }
            });
        })();
    </script>
@endpush
