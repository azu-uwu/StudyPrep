{{--
    StudyPrep - Modal dùng chung: Lưu từ vựng hệ thống vào chủ đề cá nhân.
    Tái sử dụng <x-modal>, <x-button>, <x-input> và modal đăng nhập spOpenAuthModal.
    Sử dụng trên cả trang Flashcard và trang Danh sách từ vựng.
--}}

@once
    <style>
        #modalSaveToTopic,
        #modalSaveToTopic *,
        #modalCreateTopicFromFlashcard,
        #modalCreateTopicFromFlashcard *,
        .tv-fc-toast,
        .tv-fc-toast * {
            font-family: var(--sp-font-family, 'Nunito', 'Instrument Sans', ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif) !important;
        }

        #modalSaveToTopic .tv-modal-close-icon,
        #modalCreateTopicFromFlashcard .tv-modal-close-icon {
            position: absolute;
            top: 22px;
            right: 22px;
            width: 36px;
            height: 36px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: none;
            background: transparent;
            border-radius: 10px;
            color: #64748B;
            cursor: pointer;
            transition: background-color 0.15s ease, color 0.15s ease, transform 0.1s ease;
            padding: 0;
            z-index: 10;
        }

        #modalSaveToTopic .tv-modal-close-icon:hover,
        #modalCreateTopicFromFlashcard .tv-modal-close-icon:hover {
            background-color: #F1F5F9;
            color: #0F172A;
        }

        #modalSaveToTopic .tv-modal-close-icon:active,
        #modalCreateTopicFromFlashcard .tv-modal-close-icon:active {
            transform: scale(0.92);
        }

        .tv-save-topic-desc {
            margin: 0 0 12px;
            font-size: 14.5px;
            font-weight: 600;
            color: #475569;
            line-height: 1.5;
        }

        .tv-save-topic-word-chip {
            display: flex;
            align-items: baseline;
            gap: 8px;
            flex-wrap: wrap;
            background: #F8FAFC;
            border: 1px solid #E2E8F0;
            border-radius: 12px;
            padding: 10px 14px;
            margin-bottom: 14px;
            font-size: 14px;
            color: #334155;
        }

        .tv-save-topic-word-chip strong {
            font-size: 15.5px;
            font-weight: 800;
            color: #0F172A;
        }

        .tv-save-topic-loading {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 28px 16px;
            color: #64748B;
            font-size: 14.5px;
            font-weight: 700;
        }

        .tv-save-topic-list {
            display: flex;
            flex-direction: column;
            gap: 10px;
            max-height: 290px;
            overflow-y: auto;
            padding-right: 2px;
        }

        .tv-save-topic-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 12px 14px;
            border-radius: 14px;
            border: 1.5px solid #E2E8F0;
            background: #FFFFFF;
            cursor: pointer;
            transition: border-color 0.15s ease, background-color 0.15s ease, box-shadow 0.15s ease;
            text-align: left;
            width: 100%;
            box-sizing: border-box;
        }

        .tv-save-topic-item:hover {
            border-color: #93C5FD;
            background: #F8FAFC;
        }

        .tv-save-topic-item.is-selected {
            border-color: #0076FE;
            background: #EFF6FF;
            box-shadow: 0 0 0 3px rgba(0, 118, 254, 0.12);
        }

        .tv-save-topic-item__left {
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 0;
            flex: 1;
        }

        .tv-save-topic-item__checkbox {
            width: 20px;
            height: 20px;
            border-radius: 6px;
            border: 2px solid #CBD5E1;
            background: #FFFFFF;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex: none;
            color: #FFFFFF;
            transition: all 0.15s ease;
        }

        .tv-save-topic-item.is-selected .tv-save-topic-item__checkbox {
            border-color: #0076FE;
            background: #0076FE;
        }

        .tv-save-topic-item__name {
            font-size: 15px;
            font-weight: 700;
            color: #0F172A;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .tv-save-topic-item__count {
            font-size: 12.5px;
            font-weight: 700;
            color: #64748B;
            background: #F1F5F9;
            padding: 4px 10px;
            border-radius: 999px;
            white-space: nowrap;
            flex: none;
        }

        .tv-save-topic-item.is-selected .tv-save-topic-item__count {
            background: #DBEAFE;
            color: #1D4ED8;
        }

        .tv-save-topic-empty {
            background: #F8FAFC;
            border: 1px dashed #CBD5E1;
            border-radius: 16px;
            padding: 24px 20px;
            text-align: center;
        }

        .tv-save-topic-empty__icon {
            width: 48px;
            height: 48px;
            margin: 0 auto 12px;
            border-radius: 14px;
            background: #E0F2FE;
            color: #0284C7;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .tv-save-topic-empty__title {
            margin: 0 0 6px;
            font-size: 16px;
            font-weight: 800;
            color: #0F172A;
        }

        .tv-save-topic-empty__desc {
            margin: 0;
            font-size: 14px;
            font-weight: 600;
            color: #64748B;
            line-height: 1.5;
        }

        .tv-save-topic-error {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            margin-top: 14px;
            padding: 11px 14px;
            border-radius: 12px;
            background: #FEF2F2;
            border: 1px solid #FECACA;
            color: #B91C1C;
            font-size: 13.5px;
            font-weight: 700;
            line-height: 1.45;
        }

        .tv-fc-toast {
            position: fixed;
            bottom: 24px;
            right: 24px;
            z-index: 10000;
            display: flex;
            align-items: center;
            gap: 10px;
            background: #111C2D;
            color: #FFFFFF;
            padding: 12px 18px;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 700;
            box-shadow: 0 10px 28px rgba(17, 28, 45, 0.25);
            opacity: 0;
            transform: translateY(16px);
            pointer-events: none;
            transition: all 0.28s cubic-bezier(0.16, 1, 0.3, 1);
        }

        .tv-fc-toast.show {
            opacity: 1;
            transform: translateY(0);
        }

        .tv-fc-toast.is-success svg {
            color: #34D399;
        }

        @media (max-width: 640px) {
            .tv-fc-toast {
                left: 16px;
                right: 16px;
                bottom: 16px;
            }
        }
    </style>
@endonce

{{-- ===== MODAL CHỌN CHỦ ĐỀ LƯU TỪ VỰNG CÁ NHÂN ===== --}}
<x-modal id="modalSaveToTopic" title="Lưu từ vựng vào chủ đề của tôi" maxWidth="480px">
    <button type="button" class="tv-modal-close-icon" data-sp-modal-close aria-label="Đóng modal">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <line x1="18" y1="6" x2="6" y2="18"></line>
            <line x1="6" y1="6" x2="18" y2="18"></line>
        </svg>
    </button>

    <div id="saveToTopicLoading" class="tv-save-topic-loading" style="display: none;">
        <span>Đang tải danh sách chủ đề cá nhân...</span>
    </div>

    <div id="saveToTopicListSection" style="display: none;">
        <p class="tv-save-topic-desc">Chọn chủ đề bạn muốn lưu từ vựng này.</p>
        <div class="tv-save-topic-word-chip" id="saveToTopicWordChip" style="display: none;"></div>
        <div class="tv-save-topic-list" id="saveToTopicList" role="radiogroup" aria-label="Danh sách chủ đề cá nhân"></div>
    </div>

    <div id="saveToTopicEmptySection" class="tv-save-topic-empty" style="display: none;">
        <div class="tv-save-topic-empty__icon">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"></path>
            </svg>
        </div>
        <h4 class="tv-save-topic-empty__title">Bạn chưa có chủ đề cá nhân nào!</h4>
        <p class="tv-save-topic-empty__desc">Vui lòng tạo chủ đề từ vựng cá nhân trước khi lưu từ vựng này.</p>
    </div>

    <div id="saveToTopicError" class="tv-save-topic-error" style="display: none;" role="alert">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" style="flex: none; margin-top: 1px;">
            <circle cx="12" cy="12" r="10"></circle>
            <line x1="12" y1="8" x2="12" y2="12"></line>
            <line x1="12" y1="16" x2="12.01" y2="16"></line>
        </svg>
        <span id="saveToTopicErrorText"></span>
    </div>

    <x-slot:actions>
        <div id="saveToTopicListActions" style="display: none; gap: 12px; align-items: center;">
            <x-button variant="neutral" size="medium" data-sp-modal-close id="btnCancelSaveToTopic">
                Hủy
            </x-button>
            <x-button variant="primary" size="medium" id="btnSubmitSaveToTopic" disabled onclick="submitSaveVocabToTopic()">
                Lưu
            </x-button>
        </div>
        <div id="saveToTopicEmptyActions" style="display: none; gap: 12px; align-items: center;">
            <x-button variant="neutral" size="medium" data-sp-modal-close id="btnCloseEmptySaveToTopic">
                Đóng
            </x-button>
            <x-button variant="primary" size="medium" id="btnOpenCreateTopicFromSave" onclick="openCreateTopicFromSaveModal()">
                Tạo chủ đề
            </x-button>
        </div>
    </x-slot:actions>
</x-modal>

{{-- ===== MODAL TẠO CHỦ ĐỀ CÁ NHÂN NHANH ===== --}}
<x-modal id="modalCreateTopicFromFlashcard" title="Thêm chủ đề mới" maxWidth="480px">
    <button type="button" class="tv-modal-close-icon" onclick="closeCreateTopicFromFlashcardModal()" aria-label="Đóng modal">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <line x1="18" y1="6" x2="6" y2="18"></line>
            <line x1="6" y1="6" x2="18" y2="18"></line>
        </svg>
    </button>

    <form id="formCreateTopicFromFlashcard" onsubmit="return false;" novalidate>
        <x-input
            id="fcCreateTopicNameInput"
            name="name"
            label="Tên chủ đề *"
            placeholder="Ví dụ: TOEIC 600 Essential Words, Kinh doanh..."
            maxlength="100"
            :show-count="true"
            size="md"
            autocomplete="off"
        />

        <x-input
            type="textarea"
            id="fcCreateTopicDescInput"
            name="description"
            label="Mô tả"
            placeholder="Nhập mô tả ngắn gọn về chủ đề này (không bắt buộc)..."
            rows="3"
            size="md"
            maxlength="255"
        />

        <div id="fcCreateTopicError" class="tv-save-topic-error" style="display: none;" role="alert">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" style="flex: none; margin-top: 1px;">
                <circle cx="12" cy="12" r="10"></circle>
                <line x1="12" y1="8" x2="12" y2="12"></line>
                <line x1="12" y1="16" x2="12.01" y2="16"></line>
            </svg>
            <span id="fcCreateTopicErrorText"></span>
        </div>
    </form>

    <x-slot:actions>
        <x-button variant="neutral" size="medium" onclick="closeCreateTopicFromFlashcardModal()">
            Hủy
        </x-button>
        <x-button variant="primary" size="medium" id="btnSubmitCreateTopicFromFc" onclick="submitCreateTopicFromFlashcard()">
            + Tạo chủ đề
        </x-button>
    </x-slot:actions>
</x-modal>

{{-- Toast thông báo lưu từ vựng --}}
<div class="tv-fc-toast" id="tvFcToast" role="status" aria-live="polite">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
        <polyline points="20 6 9 17 4 12"></polyline>
    </svg>
    <span id="tvFcToastMessage">Thông báo</span>
</div>

@once
    <script>
        (function () {
            'use strict';

            const isAuthenticated = @json(Auth::check());
            const loginUrl = @json(route('login'));
            const myTopicsApiUrl = @json(route('tu-vung.topics.mine'));
            const createTopicApiUrl = @json(route('tu-vung.topics.store'));
            const copyVocabApiTemplate = @json(route('tu-vung.topics.vocabularies.copy', ['topic' => '__TOPIC_ID__']));

            let pendingSaveVocab = null;
            let selectedPersonalTopicId = null;
            let isSavingVocabToTopic = false;
            let isCreatingTopicFromFc = false;
            let fcToastTimeout = null;

            function escapeHtmlSafe(string) {
                const div = document.createElement('div');
                div.textContent = string || '';
                return div.innerHTML;
            }

            function formatPosSafe(pos) {
                if (!pos) return '';
                const map = {
                    'noun': 'n',
                    'verb': 'v',
                    'adjective': 'adj',
                    'adverb': 'adv',
                    'preposition': 'prep',
                    'conjunction': 'conj'
                };
                const lower = String(pos).toLowerCase();
                return map[lower] || lower;
            }

            function getCsrfToken() {
                return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
                    || '{{ csrf_token() }}';
            }

            function showFcToast(message, isSuccess = true) {
                const toast = document.getElementById('tvFcToast');
                const msgEl = document.getElementById('tvFcToastMessage');
                if (!toast || !msgEl) return;

                msgEl.textContent = message;
                toast.classList.toggle('is-success', isSuccess);
                toast.classList.add('show');

                if (fcToastTimeout) clearTimeout(fcToastTimeout);
                fcToastTimeout = setTimeout(() => {
                    toast.classList.remove('show');
                }, 3500);
            }

            function openSpModalById(modalId) {
                const modal = document.getElementById(modalId);
                if (!modal) return;
                modal.hidden = false;
                document.body.style.overflow = 'hidden';
            }

            function closeSpModalById(modalId) {
                const modal = document.getElementById(modalId);
                if (!modal) return;
                modal.hidden = true;
                if (!document.querySelector('.sp-modal:not([hidden])')) {
                    document.body.style.overflow = '';
                }
            }

            function openAuthPrompt() {
                if (typeof window.spOpenAuthModal === 'function') {
                    window.spOpenAuthModal();
                } else {
                    window.location.href = loginUrl;
                }
            }

            function showSaveModalError(message) {
                const errWrap = document.getElementById('saveToTopicError');
                const errText = document.getElementById('saveToTopicErrorText');
                if (errText) errText.textContent = message;
                if (errWrap) errWrap.style.display = 'flex';
            }

            function hideSaveModalError() {
                const errWrap = document.getElementById('saveToTopicError');
                const errText = document.getElementById('saveToTopicErrorText');
                if (errText) errText.textContent = '';
                if (errWrap) errWrap.style.display = 'none';
            }

            function selectPersonalTopicForSave(topicId) {
                selectedPersonalTopicId = Number(topicId);
                hideSaveModalError();

                const items = document.querySelectorAll('#saveToTopicList .tv-save-topic-item');
                items.forEach(item => {
                    const isMatch = Number(item.dataset.topicId) === selectedPersonalTopicId;
                    item.classList.toggle('is-selected', isMatch);
                    item.setAttribute('aria-checked', isMatch ? 'true' : 'false');
                    const checkIcon = item.querySelector('.tv-save-topic-item__checkbox svg');
                    if (checkIcon) {
                        checkIcon.style.display = isMatch ? 'block' : 'none';
                    }
                });

                const submitBtn = document.getElementById('btnSubmitSaveToTopic');
                if (submitBtn) {
                    submitBtn.disabled = false;
                }
            }

            function renderSaveToTopicContent(topics, preselectTopicId = null) {
                const loadingEl = document.getElementById('saveToTopicLoading');
                const listSection = document.getElementById('saveToTopicListSection');
                const emptySection = document.getElementById('saveToTopicEmptySection');
                const listActions = document.getElementById('saveToTopicListActions');
                const emptyActions = document.getElementById('saveToTopicEmptyActions');
                const listEl = document.getElementById('saveToTopicList');
                const submitBtn = document.getElementById('btnSubmitSaveToTopic');
                const createBtn = document.getElementById('btnOpenCreateTopicFromSave');

                if (loadingEl) loadingEl.style.display = 'none';
                if (createBtn) createBtn.style.display = '';

                if (!topics || topics.length === 0) {
                    selectedPersonalTopicId = null;
                    if (listSection) listSection.style.display = 'none';
                    if (listActions) listActions.style.display = 'none';
                    if (emptySection) emptySection.style.display = 'block';
                    if (emptyActions) emptyActions.style.display = 'flex';
                    return;
                }

                if (emptySection) emptySection.style.display = 'none';
                if (emptyActions) emptyActions.style.display = 'none';
                if (listSection) listSection.style.display = 'block';
                if (listActions) listActions.style.display = 'flex';

                if (!listEl) return;
                listEl.innerHTML = '';

                const matchedPreselect = preselectTopicId !== null
                    && topics.some(t => Number(t.topic_id) === Number(preselectTopicId));
                selectedPersonalTopicId = matchedPreselect ? Number(preselectTopicId) : null;

                topics.forEach(topic => {
                    const topicId = Number(topic.topic_id);
                    const isSelected = selectedPersonalTopicId === topicId;
                    const itemBtn = document.createElement('button');
                    itemBtn.type = 'button';
                    itemBtn.className = 'tv-save-topic-item' + (isSelected ? ' is-selected' : '');
                    itemBtn.setAttribute('role', 'radio');
                    itemBtn.setAttribute('aria-checked', isSelected ? 'true' : 'false');
                    itemBtn.dataset.topicId = String(topicId);

                    itemBtn.innerHTML = `
                        <span class="tv-save-topic-item__left">
                            <span class="tv-save-topic-item__checkbox" aria-hidden="true">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round" style="display: ${isSelected ? 'block' : 'none'};">
                                    <polyline points="20 6 9 17 4 12"></polyline>
                                </svg>
                            </span>
                            <span class="tv-save-topic-item__name">${escapeHtmlSafe(topic.name || '')}</span>
                        </span>
                        <span class="tv-save-topic-item__count">${Number(topic.total_vocabularies || 0)} từ</span>
                    `;

                    itemBtn.addEventListener('click', function () {
                        selectPersonalTopicForSave(topicId);
                    });

                    listEl.appendChild(itemBtn);
                });

                if (submitBtn) {
                    submitBtn.disabled = selectedPersonalTopicId === null;
                }
            }

            async function openSaveToTopicModal(preselectTopicId = null) {
                hideSaveModalError();

                const loadingEl = document.getElementById('saveToTopicLoading');
                const listSection = document.getElementById('saveToTopicListSection');
                const emptySection = document.getElementById('saveToTopicEmptySection');
                const listActions = document.getElementById('saveToTopicListActions');
                const emptyActions = document.getElementById('saveToTopicEmptyActions');
                const submitBtn = document.getElementById('btnSubmitSaveToTopic');
                const wordChip = document.getElementById('saveToTopicWordChip');

                if (wordChip && pendingSaveVocab) {
                    const posTag = pendingSaveVocab.part_of_speech ? ` (${formatPosSafe(pendingSaveVocab.part_of_speech)})` : '';
                    const meaningText = pendingSaveVocab.meaning_vi ? ` — ${pendingSaveVocab.meaning_vi}` : '';
                    wordChip.innerHTML = `<strong>${escapeHtmlSafe(pendingSaveVocab.word || '')}${escapeHtmlSafe(posTag)}</strong><span>${escapeHtmlSafe(meaningText)}</span>`;
                    wordChip.style.display = 'flex';
                }

                if (loadingEl) loadingEl.style.display = 'flex';
                if (listSection) listSection.style.display = 'none';
                if (emptySection) emptySection.style.display = 'none';
                if (listActions) listActions.style.display = 'none';
                if (emptyActions) emptyActions.style.display = 'none';
                if (submitBtn) {
                    submitBtn.disabled = true;
                    submitBtn.textContent = 'Lưu';
                }

                openSpModalById('modalSaveToTopic');

                try {
                    const response = await fetch(myTopicsApiUrl, {
                        method: 'GET',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });

                    if (response.status === 401) {
                        closeSpModalById('modalSaveToTopic');
                        openAuthPrompt();
                        return;
                    }

                    const data = await response.json().catch(() => ({}));
                    if (!response.ok) {
                        throw new Error(data.message || 'Không thể tải danh sách chủ đề cá nhân.');
                    }

                    const topics = Array.isArray(data.topics) ? data.topics : [];
                    renderSaveToTopicContent(topics, preselectTopicId);
                } catch (error) {
                    if (loadingEl) loadingEl.style.display = 'none';
                    if (emptyActions) emptyActions.style.display = 'flex';
                    const closeEmptyBtn = document.getElementById('btnCloseEmptySaveToTopic');
                    const createBtn = document.getElementById('btnOpenCreateTopicFromSave');
                    if (closeEmptyBtn) closeEmptyBtn.style.display = '';
                    if (createBtn) createBtn.style.display = 'none';
                    showSaveModalError(error.message || 'Đã có lỗi xảy ra khi tải danh sách chủ đề.');
                }
            }

            window.spOpenSaveVocabToTopicModal = function (vocab) {
                if (!vocab || vocab.is_system_topic !== true) {
                    return;
                }

                if (!isAuthenticated) {
                    openAuthPrompt();
                    return;
                }

                if (!vocab.vocabulary_id) {
                    showFcToast('Không tìm thấy thông tin từ vựng hiện tại.', false);
                    return;
                }

                pendingSaveVocab = vocab;
                selectedPersonalTopicId = null;
                openSaveToTopicModal();
            };

            window.submitSaveVocabToTopic = async function () {
                if (isSavingVocabToTopic) return;
                if (!pendingSaveVocab || !pendingSaveVocab.vocabulary_id) {
                    showSaveModalError('Không tìm thấy thông tin từ vựng cần lưu.');
                    return;
                }
                if (!selectedPersonalTopicId) {
                    showSaveModalError('Vui lòng chọn một chủ đề cá nhân.');
                    return;
                }

                hideSaveModalError();
                isSavingVocabToTopic = true;

                const submitBtn = document.getElementById('btnSubmitSaveToTopic');
                if (submitBtn) {
                    submitBtn.disabled = true;
                    submitBtn.textContent = 'Đang lưu...';
                }

                const url = copyVocabApiTemplate.replace('__TOPIC_ID__', encodeURIComponent(String(selectedPersonalTopicId)));

                try {
                    const response = await fetch(url, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': getCsrfToken(),
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: JSON.stringify({
                            vocabulary_id: pendingSaveVocab.vocabulary_id
                        })
                    });

                    if (response.status === 401) {
                        closeSpModalById('modalSaveToTopic');
                        openAuthPrompt();
                        return;
                    }

                    const data = await response.json().catch(() => ({}));

                    if (!response.ok) {
                        const errMsg = data.message || 'Không thể lưu từ vựng vào chủ đề. Vui lòng thử lại.';
                        showSaveModalError(errMsg);
                        return;
                    }

                    closeSpModalById('modalSaveToTopic');
                    showFcToast(data.message || 'Đã lưu từ vựng vào chủ đề thành công!', true);
                } catch (error) {
                    showSaveModalError('Không thể kết nối đến máy chủ. Vui lòng thử lại.');
                } finally {
                    isSavingVocabToTopic = false;
                    if (submitBtn) {
                        submitBtn.disabled = selectedPersonalTopicId === null;
                        submitBtn.textContent = 'Lưu';
                    }
                }
            };

            window.openCreateTopicFromSaveModal = function () {
                closeSpModalById('modalSaveToTopic');

                const nameInput = document.getElementById('fcCreateTopicNameInput');
                const descInput = document.getElementById('fcCreateTopicDescInput');
                const errWrap = document.getElementById('fcCreateTopicError');
                const countEl = document.getElementById('fcCreateTopicNameInput-count');

                if (nameInput) nameInput.value = '';
                if (descInput) descInput.value = '';
                if (errWrap) errWrap.style.display = 'none';
                if (countEl) countEl.textContent = '0 / 100 ký tự';

                openSpModalById('modalCreateTopicFromFlashcard');
                setTimeout(() => {
                    if (nameInput) nameInput.focus();
                }, 100);
            };

            window.closeCreateTopicFromFlashcardModal = function () {
                closeSpModalById('modalCreateTopicFromFlashcard');
                if (pendingSaveVocab) {
                    openSaveToTopicModal();
                }
            };

            window.submitCreateTopicFromFlashcard = async function () {
                if (isCreatingTopicFromFc) return;

                const nameInput = document.getElementById('fcCreateTopicNameInput');
                const descInput = document.getElementById('fcCreateTopicDescInput');
                const errWrap = document.getElementById('fcCreateTopicError');
                const errText = document.getElementById('fcCreateTopicErrorText');
                const submitBtn = document.getElementById('btnSubmitCreateTopicFromFc');

                const trimmedName = nameInput ? nameInput.value.trim() : '';
                const trimmedDesc = descInput ? descInput.value.trim() : '';

                if (!trimmedName) {
                    if (errText) errText.textContent = 'Vui lòng nhập tên chủ đề.';
                    if (errWrap) errWrap.style.display = 'flex';
                    if (nameInput) nameInput.focus();
                    return;
                }

                if (trimmedName.length > 100) {
                    if (errText) errText.textContent = 'Tên chủ đề không được vượt quá 100 ký tự.';
                    if (errWrap) errWrap.style.display = 'flex';
                    if (nameInput) nameInput.focus();
                    return;
                }

                if (errWrap) errWrap.style.display = 'none';
                isCreatingTopicFromFc = true;
                if (submitBtn) {
                    submitBtn.disabled = true;
                    submitBtn.textContent = 'Đang tạo...';
                }

                try {
                    const response = await fetch(createTopicApiUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': getCsrfToken(),
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: JSON.stringify({
                            name: trimmedName,
                            description: trimmedDesc
                        })
                    });

                    if (response.status === 401) {
                        closeSpModalById('modalCreateTopicFromFlashcard');
                        openAuthPrompt();
                        return;
                    }

                    const data = await response.json().catch(() => ({}));
                    if (!response.ok) {
                        const msg = (data.errors && data.errors.name && data.errors.name[0])
                            || data.message
                            || 'Không thể tạo chủ đề. Vui lòng thử lại.';
                        if (errText) errText.textContent = msg;
                        if (errWrap) errWrap.style.display = 'flex';
                        return;
                    }

                    closeSpModalById('modalCreateTopicFromFlashcard');
                    showFcToast('Tạo chủ đề thành công!', true);
                    const createdTopicId = data.topic ? data.topic.topic_id : null;
                    await openSaveToTopicModal(createdTopicId);
                } catch (error) {
                    if (errText) errText.textContent = 'Không thể kết nối đến máy chủ. Vui lòng thử lại.';
                    if (errWrap) errWrap.style.display = 'flex';
                } finally {
                    isCreatingTopicFromFc = false;
                    if (submitBtn) {
                        submitBtn.disabled = false;
                        submitBtn.textContent = '+ Tạo chủ đề';
                    }
                }
            };
        })();
    </script>
@endonce
