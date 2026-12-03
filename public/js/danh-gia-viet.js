(() => {
    const history = document.querySelector('[data-viet-history]');
    const dialog = document.querySelector('[data-viet-dialog]');

    if (!dialog) return;

    const content = dialog.querySelector('[data-viet-evaluation-content]');
    let currentRequest = null;

    function add(parent, tag, text, className) {
        const element = document.createElement(tag);
        element.textContent = text;

        if (className) element.className = className;

        parent.append(element);

        return element;
    }

    function render(result) {
        content.replaceChildren();
        content.scrollTop = 0;

        add(content, 'p', `${result.score}/100 điểm`, 'viet-evaluation__score');
        add(content, 'h3', 'Đánh giá chung');
        add(content, 'p', result.summary);

        for (const criterion of result.criteria) {
            const block = add(content, 'section', '', 'viet-evaluation__criterion');

            add(block, 'h3', `${criterion.title} · ${criterion.score}/25`);
            add(block, 'p', criterion.feedback);
            add(block, 'p', `Gợi ý: ${criterion.suggestion}`);
        }

        if (Array.isArray(result.corrections) && result.corrections.length > 0) {
            add(content, 'h3', 'Gợi ý sửa câu');

            const corrections = add(content, 'ul', '', 'viet-evaluation__corrections');

            for (const correction of result.corrections) {
                const row = add(corrections, 'li', '');

                add(row, 'p', `Câu gốc: ${correction.original}`);
                add(row, 'p', `Câu sửa: ${correction.replacement}`);
                add(row, 'p', correction.reason);
            }
        }
    }

    function updateHistoryCardAfterGrade(attemptId, result, payloadScript, payload) {
        if (payloadScript && payload) {
            payload.status = 'graded';
            payload.status_label = 'Đã chấm';
            payload.score = result.score;
            payload.evaluation = result;
            payload.error_message = null;
            payloadScript.textContent = JSON.stringify(payload);
        }

        const card = document.querySelector(`.ls-activity-card[data-attempt-id="${attemptId}"]`);
        if (!card) return;

        const scoreValue = card.querySelector('.ls-rate-value');
        if (scoreValue) scoreValue.textContent = `${result.score}/100`;

        const submeta = card.querySelector('.ls-activity-submeta');
        if (submeta) submeta.textContent = 'Đã chấm điểm hoàn tất';

        const statusBadge = card.querySelector('[data-writing-status-badge]');
        if (statusBadge) {
            statusBadge.textContent = 'Đã chấm';
            statusBadge.className = 'ls-badge-success';
        }

        const trigger = card.querySelector('[data-writing-result-trigger]');
        if (trigger) trigger.dataset.writingStatus = 'graded';
    }

    async function runManualEvaluation(payload, payloadScript, triggerButton) {
        if (!payload?.evaluate_url || triggerButton.disabled) return;

        currentRequest?.abort();
        const request = new AbortController();
        currentRequest = request;
        triggerButton.disabled = true;
        triggerButton.textContent = 'Đang chấm bài…';

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        try {
            const response = await fetch(payload.evaluate_url, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                signal: request.signal,
            });

            const result = await response.json().catch(() => ({}));

            if (currentRequest !== request || request.signal.aborted) return;

            if (!response.ok || !Array.isArray(result.criteria) || !Array.isArray(result.corrections)) {
                const hasMessage = [409, 422, 502].includes(response.status) && result.message;

                throw new Error(hasMessage
                    ? result.message
                    : 'Chưa tải được kết quả. Bạn hãy thử lại.');
            }

            render(result);
            updateHistoryCardAfterGrade(payload.attempt_id, result, payloadScript, payload);
        } catch (error) {
            if (!request.signal.aborted && currentRequest === request) {
                const msg = error instanceof TypeError
                    ? 'Mất kết nối. Bạn hãy thử lại.'
                    : error.message;
                payload.status = 'failed';
                payload.error_message = msg;
                if (payloadScript) payloadScript.textContent = JSON.stringify(payload);
                renderStoredOrPending(payload, payloadScript);
            }
        } finally {
            if (currentRequest === request) currentRequest = null;
        }
    }

    function renderStoredOrPending(payload, payloadScript) {
        if (payload.status === 'graded'
            && payload.evaluation
            && Array.isArray(payload.evaluation.criteria)) {
            render(payload.evaluation);
            return;
        }

        content.replaceChildren();
        content.scrollTop = 0;

        if (payload.status === 'graded' && payload.score !== null && payload.score !== undefined) {
            add(content, 'p', `${payload.score}/100 điểm`, 'viet-evaluation__score');
            if (payload.error_message) {
                add(content, 'h3', 'Đánh giá chung');
                add(content, 'p', payload.error_message);
            }
        } else {
            const boxClass = payload.status === 'failed'
                ? 'viet-evaluation__status-box viet-evaluation__status-box--error'
                : 'viet-evaluation__status-box';
            const box = add(content, 'div', '', boxClass);

            if (payload.status === 'failed') {
                add(box, 'strong', 'Chấm điểm AI thất bại');
                add(box, 'p', payload.error_message || 'AI gặp lỗi khi chấm bài. Bài viết của bạn vẫn được lưu nguyên vẹn.');
            } else if (payload.status === 'grading') {
                add(box, 'strong', 'Đang chấm');
                add(box, 'p', 'Bài viết đang được AI xử lý chấm điểm. Bạn vui lòng đợi giây lát.');
            } else {
                add(box, 'strong', 'Đang chấm');
                add(box, 'p', 'Bài viết chưa có kết quả đánh giá AI.');
            }
        }

        if (payload.text_response) {
            add(content, 'h3', 'Bài viết của bạn');
            add(content, 'p', payload.text_response, 'viet-evaluation__essay');
        }

        if (payload.status !== 'graded' && payload.evaluate_url) {
            const actionBtn = add(
                content,
                'button',
                payload.status === 'failed' ? 'Chấm lại bằng AI' : 'Chấm điểm AI ngay',
                'viet-history__button'
            );
            actionBtn.type = 'button';
            actionBtn.addEventListener('click', () => runManualEvaluation(payload, payloadScript, actionBtn));
        }
    }

    dialog.addEventListener('close', () => currentRequest?.abort());

    window.StudyPrepWritingDialog = {
        render,
        openFromPayload(payload, payloadScript = null) {
            renderStoredOrPending(payload, payloadScript);
            if (!dialog.open) dialog.showModal();
        },
    };

    document.addEventListener('click', event => {
        const trigger = event.target?.closest?.('[data-writing-result-trigger]');
        if (!trigger) return;

        const attemptId = trigger.getAttribute('data-writing-result-trigger');
        const payloadScript = document.querySelector(`script[data-writing-eval-payload="${attemptId}"]`);
        if (!payloadScript) return;

        try {
            const payload = JSON.parse(payloadScript.textContent || '{}');
            renderStoredOrPending(payload, payloadScript);
            if (!dialog.open) dialog.showModal();
        } catch {
            content.textContent = 'Không đọc được dữ liệu kết quả đánh giá AI.';
            if (!dialog.open) dialog.showModal();
        }
    });

    if (history) {
        history.addEventListener('submit', async event => {
            const form = event.target;

            if (form.matches('[data-viet-delete]')) {
                if (!window.confirm('Xóa bài viết này và kết quả đánh giá của bài?')) {
                    event.preventDefault();
                }
                return;
            }

            if (!form.matches('[data-viet-evaluate]')) return;

            event.preventDefault();

            const button = form.querySelector('button[type="submit"]');

            if (button.disabled) return;

            currentRequest?.abort();
            const request = new AbortController();
            currentRequest = request;
            button.disabled = true;

            content.textContent = button.dataset.scored === 'true'
                ? 'Đang tải kết quả…'
                : 'Đang chấm bài…';

            if (!dialog.open) dialog.showModal();

            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    headers: { Accept: 'application/json' },
                    signal: request.signal,
                });

                const result = await response.json().catch(() => ({}));

                if (currentRequest !== request || request.signal.aborted) return;

                if (!response.ok || !Array.isArray(result.criteria) || !Array.isArray(result.corrections)) {
                    const hasMessage = [409, 422, 502].includes(response.status) && result.message;

                    throw new Error(hasMessage
                        ? result.message
                        : 'Chưa tải được kết quả. Bạn hãy thử lại.');
                }

                render(result);
                button.textContent = `${result.score}/100 điểm`;
                button.dataset.scored = 'true';
            } catch (error) {
                if (!request.signal.aborted && currentRequest === request) {
                    content.textContent = error instanceof TypeError
                        ? 'Mất kết nối. Bạn hãy thử lại.'
                        : error.message;
                }
            } finally {
                button.disabled = false;

                if (currentRequest === request) currentRequest = null;
            }
        });
    }
})();
