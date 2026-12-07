@props([
    'filterCounts' => [],
    'initialTab' => 'all',
    'totalCount' => 0,
])

@php
    $activeTab = in_array($initialTab, ['all', 'mastered', 'review'], true) ? $initialTab : 'all';
    $allCount = $filterCounts['all'] ?? $totalCount;
    $masteredCount = $filterCounts['mastered'] ?? 0;
    $reviewCount = $filterCounts['review'] ?? 0;
@endphp

<div {{ $attributes->merge(['class' => 'tv-filter-nav-wrap']) }}>
    <div class="tv-filter-tabs" role="tablist">
        {{-- Tab 1: Tất cả --}}
        <button type="button"
                class="tv-filter-tab-btn {{ $activeTab === 'all' ? 'is-active' : '' }}"
                role="tab"
                aria-selected="{{ $activeTab === 'all' ? 'true' : 'false' }}"
                data-filter="all"
                onclick="setFilterTab('all', this)">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <line x1="8" y1="6" x2="21" y2="6"></line>
                <line x1="8" y1="12" x2="21" y2="12"></line>
                <line x1="8" y1="18" x2="21" y2="18"></line>
                <line x1="3" y1="6" x2="3.01" y2="6"></line>
                <line x1="3" y1="12" x2="3.01" y2="12"></line>
                <line x1="3" y1="18" x2="3.01" y2="18"></line>
            </svg>
            <span>Tất cả</span>
            <span class="tv-tab-count-badge" id="count-all">{{ $allCount }}</span>
        </button>

        {{-- Tab 2: Nắm vững --}}
        <button type="button"
                class="tv-filter-tab-btn {{ $activeTab === 'mastered' ? 'is-active' : '' }}"
                role="tab"
                aria-selected="{{ $activeTab === 'mastered' ? 'true' : 'false' }}"
                data-filter="mastered"
                onclick="setFilterTab('mastered', this)">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round">
                <polyline points="20 6 9 17 4 12"></polyline>
            </svg>
            <span>Nắm vững</span>
            <span class="tv-tab-count-badge" id="count-mastered">{{ $masteredCount }}</span>
        </button>

        {{-- Tab 3: Dễ quên --}}
        <button type="button"
                class="tv-filter-tab-btn {{ $activeTab === 'review' ? 'is-active' : '' }}"
                role="tab"
                aria-selected="{{ $activeTab === 'review' ? 'true' : 'false' }}"
                data-filter="review"
                onclick="setFilterTab('review', this)">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                <line x1="12" y1="9" x2="12" y2="13"></line>
                <line x1="12" y1="17" x2="12.01" y2="17"></line>
            </svg>
            <span>Dễ quên</span>
            <span class="tv-tab-count-badge" id="count-review">{{ $reviewCount }}</span>
        </button>
    </div>
</div>
