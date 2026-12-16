<x-layouts.app active="thi-thu" title="StudyPrep - Kết quả bài thi">
@push('styles')
@php
    $isSpeakingOnly = ! empty($hasSpeakingQuestions) && empty($hasWritingQuestions) && $correctCount === 0 && $incorrectCount === 0;
    $isWritingOnly = ! empty($hasWritingQuestions) && empty($hasSpeakingQuestions) && $correctCount === 0 && $incorrectCount === 0;
    $isAwaitingAllSpeaking = $isSpeakingOnly && (($speakingGradedCount ?? 0) === 0) && (($speakingPendingCount ?? 0) > 0);
    $isAwaitingAllWriting = $isWritingOnly && (($writingGradedCount ?? 0) === 0) && (($writingPendingCount ?? 0) > 0);
    $isAwaitingAi = $isAwaitingAllSpeaking || $isAwaitingAllWriting;
@endphp
<style>
:root{--purple:#5b50ff;--purple-dark:#493de0;--ink:#171a35;--muted:#7c8499;--line:#e9ebf2;--red:#ff2e0b;--green:#059669;--blue:#2864ff;--amber:#d97706}
*{box-sizing:border-box}body{margin:0;background:#fff;color:var(--ink);font-family:var(--sp-font-family,'Nunito','Instrument Sans',ui-sans-serif,system-ui,'Segoe UI',sans-serif);font-size:12px}
button,input,textarea,select{font-family:inherit}
button{font:inherit;cursor:pointer}.close{position:fixed;top:15px;left:22px;border:0;background:transparent;color:#77819b;font-size:16px;font-weight:300;padding:3px 5px}
main{width:min(100% - 28px,{{ (!empty($hasWritingQuestions) || !empty($hasSpeakingQuestions) || !empty($questionResults)) ? '780px' : '340px' }});margin:30px auto 48px;text-align:center}
.eyebrow{font-size:9px;color:#7e879c;letter-spacing:.5px;margin-bottom:7px;font-weight:700}
h1{font-size:15px;line-height:1.4;font-weight:800;margin:0 0 4px;letter-spacing:-.2px;color:#1e293b}
.subtitle{font-size:11px;color:#64748b;margin-bottom:12px}
.score-wrap{height:115px;display:grid;place-items:center;position:relative;margin:10px 0 14px}
.score-ring{width:84px;height:84px;position:relative}
.score-ring svg{width:84px;height:84px;transform:rotate(-90deg)}
.ring-track{fill:none;stroke:#f0f2f6;stroke-width:8}
.ring-progress{fill:none;stroke:{{ $isAwaitingAi ? 'var(--amber)' : ($accuracy >= 50 ? 'var(--green)' : 'var(--red)') }};stroke-width:8;stroke-linecap:round;stroke-dasharray:{{ $isAwaitingAi ? 45 : (int) round(($accuracy / 100) * 195) }} 220}
.score-center{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center}
.score{font-size:{{ $isAwaitingAi ? '14px' : '18px' }};font-weight:850;color:{{ $isAwaitingAi ? 'var(--amber)' : ($accuracy >= 50 ? 'var(--green)' : 'var(--red)') }};line-height:1.2}
.score-label{font-size:8px;color:#8a91a3;margin-top:2px;font-weight:600}
.stats-card,.parts-card,.writing-review-card{border:1px solid var(--line);border-radius:12px;text-align:left;overflow:hidden;box-shadow:0 2px 8px #1e293b05;background:#fff}
.stats-row{display:grid;grid-template-columns:repeat(3,1fr);padding:10px 6px;text-align:center}
.stat+.stat{border-left:1px solid #f0f1f5}
.stat-number{font-size:15px;font-weight:800;line-height:1.35;color:#1e293b}
.stat-label{font-size:9px;color:#7d869b;margin-top:2px;font-weight:600}
.stats-note{border-top:1px solid #f0f1f5;text-align:center;color:#858da0;font-size:10px;padding:8px 10px;background:#fafafa}
.parts-card{margin-top:12px;padding:14px 12px 12px}
.parts-title{text-transform:uppercase;letter-spacing:.3px;font-size:9px;color:#7b8499;margin-bottom:14px;font-weight:750}
.part-row{display:grid;grid-template-columns:82px minmax(0,1fr) 124px;gap:8px;align-items:center;margin:0 0 12px}
.part-row:last-child{margin-bottom:2px}
.part-name{font-size:10px;font-weight:700;color:#334155}
.bar-track{height:6px;border-radius:5px;background:#f0f1f5;overflow:hidden}
.bar{height:100%;border-radius:5px;background:var(--red)}
.bar.green{background:var(--green)}
.part-pct{text-align:right;font-size:10px;font-weight:700;color:#475569}
.writing-section{margin-top:18px;text-align:left;display:grid;gap:14px}
.writing-toolbar{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:14px 16px;border:1px solid #e0e7ff;border-radius:12px;background:#f5f7ff}
.writing-toolbar-title{margin:0;font-size:13.5px;font-weight:800;color:#1e1b4b}
.writing-toolbar-sub{margin:3px 0 0;font-size:11.5px;color:#475569}
.btn-ai-grade{border:none;border-radius:9px;background:linear-gradient(135deg,#4f46e5 0%,#4338ca 100%);color:#fff;font-size:12px;font-weight:750;padding:8px 14px;display:inline-flex;align-items:center;gap:6px;cursor:pointer}
.btn-ai-grade:disabled{opacity:.6;cursor:wait}
.writing-review-card{padding:16px}
.wr-head{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;padding-bottom:10px;margin-bottom:10px;border-bottom:1px solid #f1f5f9}
.wr-title{font-size:13px;font-weight:800;color:#0f172a;margin:0}
.wr-badge{font-size:11px;font-weight:800;padding:4px 10px;border-radius:999px;background:#eef2ff;color:#4338ca;border:1px solid #c7d2fe}
.wr-badge--pending{background:#fffbeb;color:#b45309;border-color:#fde68a}
.wr-badge--error{background:#fef2f2;color:#b91c1c;border-color:#fecaca}
.wr-box{background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:10px 12px;margin-bottom:10px;font-size:12px;line-height:1.6;color:#334155;white-space:pre-wrap}
.wr-criteria-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:10px;margin:10px 0}
.wr-crit{background:#f8fafc;border:1px solid #e2e8f0;border-left:3px solid #5b50ff;border-radius:8px;padding:10px 12px}
.wr-crit-head{display:flex;justify-content:space-between;font-size:11.5px;font-weight:800;color:#1e293b;margin-bottom:4px}
.wr-crit-text{margin:4px 0 0;font-size:11.5px;line-height:1.55;color:#475569}
.wr-corrections{margin:10px 0 0;padding-left:18px;font-size:11.5px;color:#334155;display:grid;gap:6px}
.actions{border-top:1px solid #f2f3f7;margin-top:16px;padding-top:16px;display:grid;grid-template-columns:1fr 1fr;gap:10px}
.btn{height:34px;border-radius:9px;font-size:11px;font-weight:750;display:inline-flex;align-items:center;justify-content:center;text-decoration:none}
.btn-primary{border:0;color:#fff;background:var(--purple);box-shadow:0 2px 0 var(--purple-dark)}
.btn-secondary{border:1px solid #e0e4ee;background:#fff;color:#222b48;box-shadow:0 2px 0 #d8ddea}
.continue{display:inline-block;border:0;background:transparent;color:var(--blue);font-size:11px;margin-top:14px;padding:4px 12px;text-decoration:none;font-weight:600}
.review-section{margin-top:18px;text-align:left;border:1px solid var(--line);border-radius:12px;background:#fff;box-shadow:0 2px 8px #1e293b05;padding:16px}
.review-head{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:12px}
.review-heading{margin:0;font-size:13px;font-weight:850;color:#0f172a;text-transform:uppercase;letter-spacing:.25px}
.review-visible-count{font-size:11px;font-weight:700;color:#64748b}
.review-filter-bar{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;padding:10px 12px;border:1px solid #e2e8f0;border-radius:10px;background:#f8fafc;margin-bottom:12px}
.review-status-tabs{display:flex;align-items:center;gap:6px;flex-wrap:wrap}
.review-filter-btn{border:1px solid #cbd5e1;background:#fff;color:#475569;border-radius:999px;padding:6px 12px;font-size:11.5px;font-weight:750;transition:all .15s}
.review-filter-btn:hover{border-color:#94a3b8;color:#0f172a}
.review-filter-btn.active{background:#4f46e5;border-color:#4f46e5;color:#fff}
.review-part-select{min-height:32px;padding:4px 10px;border:1px solid #cbd5e1;border-radius:8px;background:#fff;color:#1e293b;font-size:11.5px;font-weight:700}
.review-list{display:grid;gap:10px}
.review-item{border:1px solid #e2e8f0;border-radius:10px;padding:12px 14px;background:#fff}
.review-item[hidden]{display:none !important}
.review-item--correct{border-left:3px solid var(--green)}
.review-item--incorrect{border-left:3px solid var(--red)}
.review-item--unanswered{border-left:3px solid #94a3b8}
.review-item-head{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:6px}
.review-q-label{font-size:12px;font-weight:800;color:#0f172a}
.review-pill{font-size:10.5px;font-weight:800;padding:3px 9px;border-radius:999px}
.review-pill--correct{background:#ecfdf5;color:#047857;border:1px solid #a7f3d0}
.review-pill--incorrect{background:#fef2f2;color:#b91c1c;border:1px solid #fecaca}
.review-pill--unanswered{background:#f1f5f9;color:#475569;border:1px solid #cbd5e1}
.review-q-content{margin:0 0 8px;font-size:12px;line-height:1.55;color:#334155}
.review-answers-row{display:flex;align-items:center;gap:14px;flex-wrap:wrap;font-size:11.5px;color:#475569}
.review-explain{margin-top:8px;font-size:11.5px;color:#475569}
.review-explain summary{cursor:pointer;font-weight:750;color:#4f46e5}
.review-explain-body{margin-top:6px;padding:8px 10px;border-radius:8px;background:#f8fafc;border:1px solid #e2e8f0;line-height:1.55;white-space:pre-wrap}
.review-empty{padding:20px 12px;text-align:center;color:#64748b;font-size:12px;background:#f8fafc;border-radius:10px;border:1px dashed #cbd5e1}
html,body{max-width:100%;overflow-x:hidden}
@media (max-width:520px){
main{width:calc(100% - 20px);margin:18px auto 32px}
.stats-row{grid-template-columns:1fr;padding:4px 0}
.stat{padding:8px 6px}
.stat+.stat{border-left:0;border-top:1px solid #f0f1f5}
.part-row{grid-template-columns:64px minmax(0,1fr) 86px;gap:6px}
.review-section{padding:12px}
.review-filter-bar{flex-direction:column;align-items:stretch}
.review-status-tabs{justify-content:flex-start}
.review-part-select{width:100%}
.actions{grid-template-columns:1fr}
}
</style>
@endpush

<a href="{{ route('thi-thu') }}" class="close" aria-label="Đóng" title="Về danh sách đề thi">✕</a>

<main>
  <div class="eyebrow">KẾT QUẢ BÀI THI THỬ</div>
  <h1>{{ $test?->title ?? 'Bài thi thử ngẫu nhiên' }}</h1>
  @php
    $sessionTypeLabel = match ($attempt->session_type) {
      'FULL_TEST' => 'Full Test',
      'MINI_TEST' => 'Mini Test',
      'PLACEMENT_TEST' => 'Kiểm tra đầu vào',
      default => 'Luyện từng phần',
    };
  @endphp
  <div class="subtitle">{{ $totalQuestions }} câu · {{ $durationFormatted ?? sprintf('%02d:%02d', 0, $durationMinutes ?? 0) }} · {{ $sessionTypeLabel }}</div>

  <div class="score-wrap" aria-label="Độ chính xác {{ $accuracy }}%">
    <div class="score-ring">
      <svg viewBox="0 0 84 84" aria-hidden="true">
        <circle class="ring-track" cx="42" cy="42" r="31"></circle>
        <circle class="ring-progress" cx="42" cy="42" r="31"></circle>
      </svg>
      <div class="score-center">
        @if($isAwaitingAi)
          <div class="score">Chờ AI</div>
          <div class="score-label">chưa chấm</div>
        @elseif($isSpeakingOnly)
          <div class="score" id="speakingHeroScore">{{ $speakingScaleScore ?? 0 }}</div>
          <div class="score-label">/ 200 ETS</div>
        @elseif($isWritingOnly)
          <div class="score" id="writingHeroScore">{{ $writingScaleScore ?? 0 }}</div>
          <div class="score-label">/ 200 ETS</div>
        @else
          <div class="score">{{ $accuracy }}%</div>
          <div class="score-label">độ chính xác</div>
        @endif
      </div>
    </div>
  </div>

  <section class="stats-card" aria-label="Tổng kết kết quả">
    <div class="stats-row">
      @if($isSpeakingOnly)
        <div class="stat">
          <div class="stat-number" style="color:{{ $isAwaitingAllSpeaking ? 'var(--amber)' : 'var(--purple)' }}">{{ $isAwaitingAllSpeaking ? 'Chờ chấm AI' : (($speakingScaleScore ?? 0).'/200') }}</div>
          <div class="stat-label">Điểm ETS Speaking</div>
        </div>
        <div class="stat">
          <div class="stat-number" style="color:{{ $isAwaitingAllSpeaking ? 'var(--amber)' : 'var(--green)' }}">{{ $isAwaitingAllSpeaking ? 'Chờ chấm' : (($speakingEarnedRaw ?? 0).'/'.($speakingMaxRaw ?? 0)) }}</div>
          <div class="stat-label">Điểm thô ETS</div>
        </div>
        <div class="stat">
          <div class="stat-number" style="color:#64748b">{{ ($speakingPendingCount ?? 0) > 0 ? $speakingPendingCount : $unansweredCount }}</div>
          <div class="stat-label">{{ ($speakingPendingCount ?? 0) > 0 ? 'Câu chờ chấm AI' : 'Chưa ghi âm' }}</div>
        </div>
      @elseif($isWritingOnly)
        <div class="stat">
          <div class="stat-number" style="color:{{ $isAwaitingAllWriting ? 'var(--amber)' : 'var(--purple)' }}">{{ $isAwaitingAllWriting ? 'Chờ chấm AI' : (($writingScaleScore ?? 0).'/200') }}</div>
          <div class="stat-label">Điểm ETS Writing</div>
        </div>
        <div class="stat">
          <div class="stat-number" style="color:{{ $isAwaitingAllWriting ? 'var(--amber)' : 'var(--green)' }}">{{ $isAwaitingAllWriting ? 'Chờ chấm' : (($writingEarnedRaw ?? 0).'/'.($writingMaxRaw ?? 0)) }}</div>
          <div class="stat-label">Điểm thô ETS</div>
        </div>
        <div class="stat">
          <div class="stat-number" style="color:#64748b">{{ ($writingPendingCount ?? 0) > 0 ? $writingPendingCount : $unansweredCount }}</div>
          <div class="stat-label">{{ ($writingPendingCount ?? 0) > 0 ? 'Câu chờ chấm AI' : 'Bỏ trống' }}</div>
        </div>
      @else
        <div class="stat"><div class="stat-number" style="color:var(--green)">{{ $correctCount }}</div><div class="stat-label">Đúng</div></div>
        <div class="stat"><div class="stat-number" style="color:var(--red)">{{ $incorrectCount }}</div><div class="stat-label">Sai</div></div>
        <div class="stat"><div class="stat-number" style="color:#64748b">{{ $unansweredCount }}</div><div class="stat-label">Chưa làm</div></div>
      @endif
    </div>
    @if($isAwaitingAi)
    <div class="stats-note" style="font-weight:700; color:#b45309; background:#fffbeb;">
        Bài làm đã được lưu đầy đủ. Nhấn nút “Chấm điểm AI” bên dưới để nhận điểm ETS (0–200) và nhận xét chi tiết.
    </div>
    @elseif(isset($scoreResult) && $scoreResult->total_score > 0)
    <div class="stats-note" style="font-weight:700; color:#1e293b;">
        Điểm ước lượng: {{ (int) $scoreResult->total_score }} điểm
        @if($scoreResult->listening_score > 0 || $scoreResult->reading_score > 0)
            (LC: {{ (int) $scoreResult->listening_score }} | RC: {{ (int) $scoreResult->reading_score }})
        @endif
        @if($scoreResult->speaking_score > 0)
            (Speaking: {{ (int) $scoreResult->speaking_score }}/200)
        @endif
        @if($scoreResult->writing_score > 0)
            (Writing: {{ (int) $scoreResult->writing_score }}/200)
        @endif
    </div>
    @else
    <div class="stats-note">
        {{ $unansweredCount > 0 ? "Còn {$unansweredCount} câu chưa trả lời." : "Đã hoàn thành toàn bộ câu hỏi." }}
    </div>
    @endif
  </section>

  @if(!empty($partStats))
  <section class="parts-card">
    <div class="parts-title">KẾT QUẢ CHI TIẾT THEO PART</div>
    @foreach($partStats as $part)
    @php
      $partIsPendingOnly = (($part['pending_count'] ?? 0) > 0) && (($part['graded_count'] ?? 0) === 0);
      $partIsPartialPending = (($part['pending_count'] ?? 0) > 0) && (($part['graded_count'] ?? 0) > 0);
    @endphp
    <div class="part-row">
      <div class="part-name">{{ $part['code'] }}</div>
      <div class="bar-track">
        @if($partIsPendingOnly)
          <div class="bar" style="width:100%; background:#fde68a;"></div>
        @else
          <div class="bar {{ $part['percentage'] >= 50 ? 'green' : '' }}" style="width:{{ $part['percentage'] }}%"></div>
        @endif
      </div>
      @if($partIsPendingOnly)
        <div class="part-pct" style="color:#b45309;">Chờ chấm AI</div>
      @elseif($partIsPartialPending)
        <div class="part-pct" style="color:#0369a1;">{{ $part['correct'] }}/{{ $part['total'] }} (chờ {{ $part['pending_count'] }})</div>
      @else
        <div class="part-pct">{{ $part['correct'] }}/{{ $part['total'] }} ({{ $part['percentage'] }}%)</div>
      @endif
    </div>
    @endforeach
  </section>
  @endif

  @if(!empty($hasSpeakingQuestions) && !empty($speakingResults))
  <section class="writing-section" id="mockSpeakingSection">
    <div class="writing-toolbar" style="background:#f0f9ff; border-color:#bae6fd;">
      <div>
        <h2 class="writing-toolbar-title" style="color:#0c4a6e;">Đánh giá TOEIC Speaking chuẩn ETS (Thang 0–200)</h2>
        <p class="writing-toolbar-sub">
          Chấm theo trọng số ETS từng Part (Part 1–4: 0–3đ, Part 5: 0–5đ) và 4 tiêu chí chi tiết (Phát âm &amp; Ngữ điệu, Độ trôi chảy, Ngữ pháp &amp; Từ vựng, Nội dung).
        </p>
      </div>
      @if(($speakingPendingCount ?? 0) > 0)
        <button type="button" class="btn-ai-grade" id="btnGradeAllSpeaking" style="background:linear-gradient(135deg,#0284c7 0%,#0369a1 100%);" data-grade-url="{{ route('thi-thu.cham-noi', $attempt->attempt_id) }}">
          <span>🎙</span> <span>Chấm điểm AI toàn bộ bài Nói ({{ $speakingPendingCount }} câu)</span>
        </button>
      @endif
    </div>

    <div id="mockSpeakingStatusMsg" style="display:none; padding:10px 14px; border-radius:9px; font-size:12px; font-weight:700;"></div>

    @foreach($speakingResults as $sr)
      <article class="writing-review-card" data-speaking-response-id="{{ $sr['response_id'] }}">
        <div class="wr-head">
          <h3 class="wr-title">Câu {{ $sr['sequence_no'] }} · {{ $sr['part_title'] }}</h3>
          <div style="display:flex; align-items:center; gap:8px;">
            @if($sr['status'] === 'graded' && !empty($sr['evaluation']))
              <span class="wr-badge" style="background:#e0f2fe; color:#0369a1; border-color:#bae6fd;">ETS: {{ $sr['evaluation']['ets_score'] }}/{{ $sr['ets_max'] }} điểm · {{ $sr['evaluation']['score_100'] }}/100</span>
            @elseif($sr['status'] === 'failed')
              <span class="wr-badge wr-badge--error">Chấm AI thất bại</span>
              <button type="button" class="btn-ai-grade" style="padding:5px 10px; font-size:11px; background:#0284c7;" data-grade-speaking-one="{{ $sr['response_id'] }}" data-grade-url="{{ route('thi-thu.cham-noi', $attempt->attempt_id) }}">Thử chấm lại</button>
            @else
              <span class="wr-badge wr-badge--pending">Chờ chấm AI</span>
              <button type="button" class="btn-ai-grade" style="padding:5px 10px; font-size:11px; background:#0284c7;" data-grade-speaking-one="{{ $sr['response_id'] }}" data-grade-url="{{ route('thi-thu.cham-noi', $attempt->attempt_id) }}">Chấm câu này</button>
            @endif
          </div>
        </div>

        @if(!empty($sr['image_url']))
          <div style="margin-bottom:10px;">
            <img src="{{ $sr['image_url'] }}" alt="Ảnh đề bài Speaking" style="max-width:100%; max-height:220px; border-radius:8px; border:1px solid #e2e8f0;">
          </div>
        @endif

        @if(!empty($sr['stimulus_text']))
          <div class="wr-box"><strong>Đoạn văn / Bảng thông tin:</strong> {{ $sr['stimulus_text'] }}</div>
        @endif

        @if(!empty($sr['prompt']))
          <div class="wr-box"><strong>Đề bài:</strong> {{ $sr['prompt'] }}</div>
        @endif

        <div class="wr-box" style="background:#f0f9ff; border-color:#bae6fd;">
          <strong>Bản ghi âm của bạn:</strong>
          @if(!empty($sr['audio_url']))
            <div style="margin-top:6px;">
              <audio src="{{ $sr['audio_url'] }}" controls style="width:100%; height:36px;"></audio>
            </div>
          @else
            <div style="color:#b91c1c; font-weight:700;">(Chưa ghi âm câu trả lời)</div>
          @endif
        </div>

        @if($sr['status'] === 'graded' && !empty($sr['evaluation']))
          <div class="wr-box" style="background:#ffffff;">
            <strong>🎙 Lời nói nhận dạng được:</strong>
            <div>{{ !empty($sr['evaluation']['transcription']) ? '"'.$sr['evaluation']['transcription'].'"' : '(Không phát hiện lời nói tiếng Anh rõ ràng)' }}</div>
          </div>

          <p style="margin:6px 0 8px; font-size:12px; color:#1e293b;"><strong>Nhận xét chung:</strong> {{ $sr['evaluation']['summary'] ?? '' }}</p>

          @if(!empty($sr['evaluation']['criteria']))
            <div class="wr-criteria-grid">
              @foreach($sr['evaluation']['criteria'] as $crit)
                <div class="wr-crit" style="border-left-color:#0284c7;">
                  <div class="wr-crit-head">
                    <span>{{ $crit['title'] }}</span>
                    <span>{{ $crit['score'] }}/{{ $crit['max'] ?? 25 }}</span>
                  </div>
                  <p class="wr-crit-text">{{ $crit['feedback'] }}</p>
                  <p class="wr-crit-text" style="color:#0369a1;"><strong>Gợi ý:</strong> {{ $crit['suggestion'] }}</p>
                </div>
              @endforeach
            </div>
          @endif

          @if(!empty($sr['evaluation']['tips']))
            <div class="wr-box" style="background:#fffbeb; border-color:#fde68a; margin-top:8px;">
              <strong>🎯 Gợi ý nâng band TOEIC Speaking:</strong> {{ $sr['evaluation']['tips'] }}
            </div>
          @endif
        @elseif($sr['status'] === 'failed' && !empty($sr['error_message']))
          <p style="margin:6px 0 0; font-size:12px; color:#b91c1c; font-weight:700;">{{ $sr['error_message'] }}</p>
        @endif
      </article>
    @endforeach
  </section>
  @endif

  @if(!empty($hasWritingQuestions) && !empty($writingResults))
  <section class="writing-section" id="mockWritingSection">
    <div class="writing-toolbar">
      <div>
        <h2 class="writing-toolbar-title">Đánh giá TOEIC Writing chuẩn ETS (Thang 0–200)</h2>
        <p class="writing-toolbar-sub">
          Chấm theo trọng số ETS từng Part (Part 1: 0–3đ, Part 2: 0–4đ, Part 3: 0–5đ) và 4 tiêu chí chi tiết (0–25đ/tiêu chí).
        </p>
      </div>
      @if(($writingPendingCount ?? 0) > 0)
        <button type="button" class="btn-ai-grade" id="btnGradeAllWriting" data-grade-url="{{ route('thi-thu.cham-viet', $attempt->attempt_id) }}">
          <span>✨</span> <span>Chấm điểm AI toàn bộ ({{ $writingPendingCount }} câu)</span>
        </button>
      @endif
    </div>

    <div id="mockWritingStatusMsg" style="display:none; padding:10px 14px; border-radius:9px; font-size:12px; font-weight:700;"></div>

    @foreach($writingResults as $wr)
      <article class="writing-review-card" data-writing-response-id="{{ $wr['response_id'] }}">
        <div class="wr-head">
          <h3 class="wr-title">Câu {{ $wr['sequence_no'] }} · {{ $wr['part_title'] }}</h3>
          <div style="display:flex; align-items:center; gap:8px;">
            @if($wr['status'] === 'graded' && !empty($wr['evaluation']))
              <span class="wr-badge">ETS: {{ $wr['evaluation']['ets_score'] }}/{{ $wr['ets_max'] }} điểm · {{ $wr['evaluation']['score_100'] }}/100</span>
            @elseif($wr['status'] === 'failed')
              <span class="wr-badge wr-badge--error">Chấm AI thất bại</span>
              <button type="button" class="btn-ai-grade" style="padding:5px 10px; font-size:11px;" data-grade-one="{{ $wr['response_id'] }}" data-grade-url="{{ route('thi-thu.cham-viet', $attempt->attempt_id) }}">Thử chấm lại</button>
            @else
              <span class="wr-badge wr-badge--pending">Chờ chấm AI</span>
              <button type="button" class="btn-ai-grade" style="padding:5px 10px; font-size:11px;" data-grade-one="{{ $wr['response_id'] }}" data-grade-url="{{ route('thi-thu.cham-viet', $attempt->attempt_id) }}">Chấm câu này</button>
            @endif
          </div>
        </div>

        @if(!empty($wr['image_url']))
          <div style="margin-bottom:10px;">
            <img src="{{ $wr['image_url'] }}" alt="Ảnh đề bài Writing" style="max-width:100%; max-height:220px; border-radius:8px; border:1px solid #e2e8f0;">
          </div>
        @endif

        @if(!empty($wr['stimulus_text']))
          @php
            $formattedWrStimulus = preg_replace('/([^\n])((?:From|To|Subject|Sent|Date)\s*:)/iu', "$1\n$2", (string) $wr['stimulus_text']) ?? (string) $wr['stimulus_text'];
          @endphp
          <div class="wr-box" style="white-space: pre-line;"><strong>{{ ($wr['part_code'] ?? '') === 'WRITING_T2' ? 'Email đề bài:' : 'Ngữ cảnh / Từ khóa:' }}</strong>
{{ trim($formattedWrStimulus) }}</div>
        @endif

        @if(!empty($wr['prompt']))
          <div class="wr-box" style="white-space: pre-line;"><strong>{{ ($wr['part_code'] ?? '') === 'WRITING_T1' ? 'Từ gợi ý:' : (($wr['part_code'] ?? '') === 'WRITING_T2' ? 'Yêu cầu trả lời (Directions):' : 'Đề bài:') }}</strong> {{ $wr['prompt'] }}</div>
        @endif

        <div class="wr-box" style="background:#f5f7ff; border-color:#dbeafe;">
          <strong>Bài viết của bạn:</strong>
          <div>{{ $wr['text_response'] !== '' ? $wr['text_response'] : '(Bỏ trống)' }}</div>
        </div>

        @if($wr['status'] === 'graded' && !empty($wr['evaluation']))
          <p style="margin:6px 0 8px; font-size:12px; color:#1e293b;"><strong>Nhận xét chung:</strong> {{ $wr['evaluation']['summary'] ?? '' }}</p>

          @if(!empty($wr['evaluation']['criteria']))
            <div class="wr-criteria-grid">
              @foreach($wr['evaluation']['criteria'] as $crit)
                <div class="wr-crit">
                  <div class="wr-crit-head">
                    <span>{{ $crit['title'] }}</span>
                    <span>{{ $crit['score'] }}/{{ $crit['max'] ?? 25 }}</span>
                  </div>
                  <p class="wr-crit-text">{{ $crit['feedback'] }}</p>
                  <p class="wr-crit-text" style="color:#4338ca;"><strong>Gợi ý:</strong> {{ $crit['suggestion'] }}</p>
                </div>
              @endforeach
            </div>
          @endif

          @if(!empty($wr['evaluation']['corrections']))
            <div style="margin-top:8px;">
              <strong style="font-size:12px; color:#0f172a;">Gợi ý sửa câu cụ thể:</strong>
              <ul class="wr-corrections">
                @foreach($wr['evaluation']['corrections'] as $corr)
                  <li>
                    <div><span style="color:#dc2626; font-weight:700;">Gốc:</span> {{ $corr['original'] }}</div>
                    <div><span style="color:#059669; font-weight:700;">Sửa:</span> {{ $corr['replacement'] }}</div>
                    <div style="color:#64748b;">{{ $corr['reason'] }}</div>
                  </li>
                @endforeach
              </ul>
            </div>
          @endif
        @elseif($wr['status'] === 'failed' && !empty($wr['error_message']))
          <p style="margin:6px 0 0; font-size:12px; color:#b91c1c; font-weight:700;">{{ $wr['error_message'] }}</p>
        @endif
      </article>
    @endforeach
  </section>
  @endif

  @if(!empty($questionResults))
  <section class="review-section" id="questionReviewSection" aria-label="Chi tiết câu hỏi và bộ lọc kết quả">
    <div class="review-head">
      <h2 class="review-heading">Chi tiết câu hỏi &amp; Lọc kết quả</h2>
      <span class="review-visible-count" id="resultVisibleCount">Hiển thị {{ count($questionResults) }}/{{ count($questionResults) }} câu</span>
    </div>

    <div class="review-filter-bar" id="resultFilterBar">
      <div class="review-status-tabs" role="group" aria-label="Lọc theo trạng thái câu trả lời">
        <button type="button" class="review-filter-btn active" data-status-filter="all">Tất cả ({{ count($questionResults) }})</button>
        <button type="button" class="review-filter-btn" data-status-filter="correct">Đúng ({{ $correctCount }})</button>
        <button type="button" class="review-filter-btn" data-status-filter="incorrect">Sai ({{ $incorrectCount }})</button>
        <button type="button" class="review-filter-btn" data-status-filter="unanswered">Chưa trả lời ({{ $unansweredCount }})</button>
      </div>

      <select id="resultPartFilter" class="review-part-select" aria-label="Lọc theo Part">
        <option value="all">Tất cả Part</option>
        @foreach($resultParts ?? [] as $partCode)
          <option value="{{ $partCode }}">{{ $partCode }}</option>
        @endforeach
      </select>
    </div>

    <div class="review-list" id="resultQuestionsList">
      @foreach($questionResults as $qr)
        <article class="review-item review-item--{{ $qr['status'] }}" data-status="{{ $qr['status'] }}" data-part="{{ $qr['part_code'] }}">
          <div class="review-item-head">
            <span class="review-q-label">Câu {{ $qr['sequence_no'] }} · {{ $qr['part_code'] }}</span>
            @if($qr['status'] === 'correct')
              <span class="review-pill review-pill--correct">Đúng</span>
            @elseif($qr['status'] === 'incorrect')
              <span class="review-pill review-pill--incorrect">Sai</span>
            @else
              <span class="review-pill review-pill--unanswered">Chưa trả lời</span>
            @endif
          </div>

          @if(!empty($qr['content']))
            <p class="review-q-content">{{ $qr['content'] }}</p>
          @endif

          <div class="review-answers-row">
            <span>
              Bạn chọn:
              <strong style="color:{{ $qr['status'] === 'correct' ? 'var(--green)' : ($qr['status'] === 'incorrect' ? 'var(--red)' : '#64748b') }}">
                {{ $qr['user_answer'] ?? 'Chưa chọn' }}
              </strong>
            </span>
            @if(!empty($qr['correct_answer']))
              <span>Đáp án đúng: <strong style="color:var(--green)">{{ $qr['correct_answer'] }}</strong></span>
            @endif
          </div>

          @if(!empty($qr['options']) || !empty($qr['explanation']))
            <details class="review-explain">
              <summary>Xem đáp án chi tiết &amp; giải thích</summary>
              <div class="review-explain-body">
                @foreach($qr['options'] as $opt)
                  <div style="margin-bottom:3px; {{ $opt['is_correct'] ? 'color:#047857; font-weight:750;' : '' }}">
                    {{ $opt['label'] }}. {{ $opt['content'] }}{{ $opt['is_correct'] ? ' ✓' : '' }}
                  </div>
                @endforeach
                @if(!empty($qr['explanation']))
                  <div style="margin-top:6px; padding-top:6px; border-top:1px solid #e2e8f0;">
                    <strong>Giải thích:</strong> {{ $qr['explanation'] }}
                  </div>
                @endif
              </div>
            </details>
          @endif
        </article>
      @endforeach
    </div>

    <div class="review-empty" id="resultFilterEmpty" hidden>
      Không có câu hỏi nào khớp với bộ lọc hiện tại.
    </div>
  </section>
  @endif

  <div class="actions">
    <a href="{{ $test ? route('thi-thu.gioi-thieu-de', $test->test_form_id) : route('thi-thu') }}" class="btn btn-primary">Làm lại đề này</a>
    <a href="{{ route('thi-thu') }}" class="btn btn-secondary">Danh sách đề</a>
  </div>
  <a href="{{ url('/luyen-tap') }}" class="continue">Về trang Luyện tập →</a>
</main>

@if(!empty($questionResults))
@push('scripts')
<script>
(function () {
    const filterButtons = document.querySelectorAll('#resultFilterBar [data-status-filter]');
    const partSelect = document.getElementById('resultPartFilter');
    const items = document.querySelectorAll('#resultQuestionsList .review-item');
    const visibleCountEl = document.getElementById('resultVisibleCount');
    const emptyEl = document.getElementById('resultFilterEmpty');

    if (!items.length) return;

    let activeStatus = 'all';
    let activePart = 'all';

    function applyResultFilter() {
        let visible = 0;
        items.forEach(function (item) {
            const matchStatus = activeStatus === 'all' || item.dataset.status === activeStatus;
            const matchPart = activePart === 'all' || item.dataset.part === activePart;
            const show = matchStatus && matchPart;
            item.hidden = !show;
            if (show) visible++;
        });
        if (visibleCountEl) {
            visibleCountEl.textContent = 'Hiển thị ' + visible + '/' + items.length + ' câu';
        }
        if (emptyEl) {
            emptyEl.hidden = visible > 0;
        }
    }

    filterButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            activeStatus = btn.dataset.statusFilter || 'all';
            filterButtons.forEach(function (b) { b.classList.remove('active'); });
            btn.classList.add('active');
            applyResultFilter();
        });
    });

    if (partSelect) {
        partSelect.addEventListener('change', function () {
            activePart = partSelect.value || 'all';
            applyResultFilter();
        });
    }
})();
</script>
@endpush
@endif

@if(!empty($hasWritingQuestions) || !empty($hasSpeakingQuestions))
@push('scripts')
<script>
(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';

    function showBoxStatus(boxId, msg, isError) {
        const box = document.getElementById(boxId);
        if (!box) return;
        box.style.display = 'block';
        box.style.background = isError ? '#fef2f2' : '#ecfdf5';
        box.style.color = isError ? '#b91c1c' : '#065f46';
        box.style.border = isError ? '1px solid #fecaca' : '1px solid #a7f3d0';
        box.textContent = msg;
    }

    async function triggerAiGrade(url, responseId, btn, statusBoxId, successMsg) {
        if (!url || !btn || btn.disabled) return;
        const oldHtml = btn.innerHTML;
        btn.disabled = true;
        btn.textContent = '⏳ Đang chấm AI...';

        try {
            const payload = responseId ? { response_id: Number(responseId), force: true } : {};
            const res = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf
                },
                body: JSON.stringify(payload)
            });
            const data = await res.json().catch(() => ({}));
            if (res.ok && data.success) {
                showBoxStatus(statusBoxId, successMsg, false);
                window.location.reload();
                return;
            }
            showBoxStatus(statusBoxId, data.message || 'Chưa thể chấm điểm AI. Vui lòng kiểm tra GEMINI_API_KEY và thử lại.', true);
            btn.disabled = false;
            btn.innerHTML = oldHtml;
        } catch (err) {
            showBoxStatus(statusBoxId, 'Lỗi kết nối tới máy chủ chấm điểm AI. Vui lòng thử lại.', true);
            btn.disabled = false;
            btn.innerHTML = oldHtml;
        }
    }

    const gradeAllWritingBtn = document.getElementById('btnGradeAllWriting');
    if (gradeAllWritingBtn) {
        gradeAllWritingBtn.addEventListener('click', function () {
            triggerAiGrade(gradeAllWritingBtn.dataset.gradeUrl, null, gradeAllWritingBtn, 'mockWritingStatusMsg', 'Đã chấm điểm TOEIC Writing hoàn tất! Đang cập nhật kết quả...');
        });
    }

    document.querySelectorAll('[data-grade-one]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            triggerAiGrade(btn.dataset.gradeUrl, btn.dataset.gradeOne, btn, 'mockWritingStatusMsg', 'Đã chấm câu Writing hoàn tất! Đang cập nhật...');
        });
    });

    const gradeAllSpeakingBtn = document.getElementById('btnGradeAllSpeaking');
    if (gradeAllSpeakingBtn) {
        gradeAllSpeakingBtn.addEventListener('click', function () {
            triggerAiGrade(gradeAllSpeakingBtn.dataset.gradeUrl, null, gradeAllSpeakingBtn, 'mockSpeakingStatusMsg', 'Đã chấm điểm TOEIC Speaking hoàn tất! Đang cập nhật kết quả...');
        });
    }

    document.querySelectorAll('[data-grade-speaking-one]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            triggerAiGrade(btn.dataset.gradeUrl, btn.dataset.gradeSpeakingOne, btn, 'mockSpeakingStatusMsg', 'Đã chấm câu Speaking hoàn tất! Đang cập nhật...');
        });
    });
})();
</script>
@endpush
@endif
</x-layouts.app>
