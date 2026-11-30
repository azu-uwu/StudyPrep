(() => {
    const history = document.querySelector('[data-viet-history]');
    const dialog = document.querySelector('[data-viet-dialog]');

    if (!history || !dialog) return;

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

        if (result.corrections.length > 0) {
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

    dialog.addEventListener('close', () => currentRequest?.abort());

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
})();
