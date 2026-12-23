(function () {
    'use strict';

    const roots = document.querySelectorAll(
        '[data-sp-notifications]'
    );

    roots.forEach(initNotifications);

    function initNotifications(root) {

        const role = (name) =>
            root.querySelector(`[data-role="${name}"]`);

        const compact = root.dataset.compact === '1';

        const panel = role('panel');
        const badge = role('badge');
        const list = role('list');
        const empty = role('empty');
        const emptyText = role('empty-text');
        const status = role('status');

        const unreadCount = role('unread-count');
        const pagination = role('pagination');
        const pageNumber = role('page-number');

        const state = {
            filter: 'all',
            page: 1,
            lastPage: 1,
            unread: 0,
            busy: false,
            countBusy: false,
            revision: 0,
        };

        const limit = compact ? 5 : 10;

        // ============================
        // 1. Gọi API
        // ============================

        async function request(url, method = 'GET') {

            const response = await fetch(url, {
                method,

                credentials: 'same-origin',

                cache: 'no-store',

                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': root.dataset.csrf,
                },
            });

            if (response.status === 401) {
                throw new Error(
                    'Phiên đăng nhập đã hết hạn.'
                );
            }

            if (response.status === 419) {
                throw new Error(
                    'Phiên làm việc đã hết hạn. Vui lòng tải lại trang.'
                );
            }

            if (response.status === 404) {
                throw new Error(
                    'Không tìm thấy thông báo.'
                );
            }

            const data = await response.json();

            if (!response.ok || data.success !== true) {
                throw new Error(
                    data.message || 'Đã xảy ra lỗi.'
                );
            }

            return data;
        }

        // ============================
        // 2. Cập nhật số lượng chưa đọc
        // ============================

        function updateUnreadCount(count) {

            state.unread = Math.max(
                0,
                Number(count) || 0
            );

            unreadCount.textContent = state.unread;

            if (badge) {
                badge.textContent = state.unread > 99
                    ? '99+'
                    : state.unread;

                badge.hidden = state.unread === 0;

                role('bell').setAttribute(
                    'aria-label',
                    `Thông báo, ${state.unread} chưa đọc`
                );
            }

            syncControls();
        }

        async function refreshCount() {

            if (state.busy || state.countBusy) {
                return;
            }

            state.countBusy = true;

            const revision = state.revision;

            try {
                const data = await request(
                    root.dataset.countUrl
                );

                if (
                    revision === state.revision
                    && !state.busy
                ) {
                    updateUnreadCount(
                        data.unread_count
                    );
                }

            } catch (error) {
                console.warn(
                    'Không thể tải số thông báo:',
                    error.message
                );

            } finally {
                state.countBusy = false;
            }
        }

        // ============================
        // 3. Trạng thái
        // ============================

        function setStatus(message = '', isError = false) {

            status.textContent = message;
            status.hidden = message === '';

            status.classList.toggle(
                'is-error',
                isError
            );
        }

        function syncControls() {

            root.querySelectorAll(
                'button[data-action]'
            ).forEach(button => {
                button.disabled = state.busy;
            });

            const previous = root.querySelector(
                '[data-action="previous"]'
            );

            const next = root.querySelector(
                '[data-action="next"]'
            );

            const readAll = root.querySelector(
                '[data-action="read-all"]'
            );

            if (previous) {
                previous.disabled =
                    state.busy || state.page <= 1;
            }

            if (next) {
                next.disabled =
                    state.busy
                    || state.page >= state.lastPage;
            }

            if (readAll) {
                readAll.disabled =
                    state.busy || state.unread === 0;
            }
        }

        async function run(task) {

            if (state.busy) {
                return;
            }

            state.busy = true;
            state.revision++;

            syncControls();

            setStatus('Đang tải dữ liệu...');

            try {
                await task();

                setStatus();

            } catch (error) {

                setStatus(error.message, true);

            } finally {

                state.busy = false;

                syncControls();
            }
        }

        // ============================
        // 4. Định dạng thời gian
        // ============================

        function formatTime(value) {

            if (!value) {
                return '';
            }

            const date = new Date(value);

            if (Number.isNaN(date.getTime())) {
                return '';
            }

            const minutes = Math.floor(
                (Date.now() - date.getTime()) / 60000
            );

            if (minutes < 1) {
                return 'Vừa xong';
            }

            if (minutes < 60) {
                return `${minutes} phút trước`;
            }

            if (minutes < 1440) {
                return `${Math.floor(minutes / 60)} giờ trước`;
            }

            if (minutes < 10080) {
                return `${Math.floor(minutes / 1440)} ngày trước`;
            }

            return date.toLocaleString('vi-VN', {
                hour: '2-digit',
                minute: '2-digit',
                day: '2-digit',
                month: '2-digit',
                year: 'numeric',
            });
        }

        // ============================
        // 5. Tạo phần tử HTML an toàn
        // ============================

        function element(tag, className, content = '') {

            const node = document.createElement(tag);

            if (className) {
                node.className = className;
            }

            node.textContent = content;

            return node;
        }

        function actionButton(label, action, id, danger = false) {

            const button = element(
                'button',
                'sp-notification-action',
                label
            );

            button.type = 'button';

            button.dataset.action = action;
            button.dataset.id = id;

            if (danger) {
                button.classList.add(
                    'sp-notification-action--danger'
                );
            }

            return button;
        }

        function safeUrl(value) {

            if (
                typeof value !== 'string'
                || !value.startsWith('/')
                || value.startsWith('//')
                || value.includes('\\')
                || /[\x00-\x20\x7f]/.test(value)
            ) {
                return null;
            }

            try {
                const url = new URL(
                    value,
                    window.location.origin
                );

                return url.origin === window.location.origin
                    ? url.href
                    : null;

            } catch {
                return null;
            }
        }

        // ============================
        // 6. Hiển thị thông báo
        // ============================

        function renderNotifications(notifications) {

            list.replaceChildren();

            empty.hidden = notifications.length > 0;

            emptyText.textContent =
                state.filter === 'unread'
                    ? 'Bạn không có thông báo chưa đọc.'
                    : 'Bạn chưa có thông báo nào.';

            notifications.forEach(notification => {

                const id = notification.notification_id;

                const isUnread = !notification.read_at;

                const item = element(
                    'li',
                    'sp-notification-item'
                );

                item.classList.toggle(
                    'is-unread',
                    isUnread
                );

                const dot = element(
                    'span',
                    'sp-notification-dot'
                );

                dot.setAttribute(
                    'aria-hidden',
                    'true'
                );

                const content = element(
                    'div',
                    'sp-notification-content'
                );

                const openButton = element(
                    'button',
                    'sp-notification-open'
                );

                openButton.type = 'button';

                openButton.dataset.action = 'open';
                openButton.dataset.id = id;

                const url = safeUrl(
                    notification.action_url
                );

                if (url) {
                    openButton.dataset.url = url;
                }

                const title = element(
                    'span',
                    'sp-notification-title',
                    notification.title || ''
                );

                const message = element(
                    'span',
                    'sp-notification-message',
                    notification.message || ''
                );

                openButton.append(
                    title,
                    message
                );

                const time = element(
                    'span',
                    'sp-notification-time',
                    formatTime(notification.created_at)
                );

                const actions = element(
                    'div',
                    'sp-notification-actions'
                );

                const readButton = actionButton(
                    isUnread
                        ? 'Đánh dấu đã đọc'
                        : 'Đánh dấu chưa đọc',

                    isUnread
                        ? 'read'
                        : 'unread',

                    id
                );

                const deleteButton = actionButton(
                    'Xóa',
                    'delete',
                    id,
                    true
                );

                actions.append(
                    readButton,
                    deleteButton
                );

                content.append(
                    openButton,
                    time,
                    actions
                );

                item.append(dot, content);

                list.append(item);
            });

            syncControls();
        }

        // ============================
        // 7. Lấy danh sách thông báo
        // ============================

        async function fetchNotifications(
            filter = state.filter,
            page = state.page
        ) {

            const url = new URL(
                root.dataset.indexUrl,
                window.location.origin
            );

            url.searchParams.set('filter', filter);
            url.searchParams.set('page', page);
            url.searchParams.set('limit', limit);

            const data = await request(url.href);

            const result = data.notifications;

            // Nếu xóa hết thông báo ở trang cuối,
            // tự động quay về trang còn dữ liệu.

            if (page > result.last_page) {

                return fetchNotifications(
                    filter,
                    result.last_page
                );
            }

            state.filter = filter;
            state.page = result.current_page;
            state.lastPage = result.last_page;

            updateUnreadCount(
                data.unread_count
            );

            root.querySelectorAll(
                '[data-action="filter"]'
            ).forEach(button => {

                const active =
                    button.dataset.filter === state.filter;

                button.classList.toggle(
                    'is-active',
                    active
                );

                button.setAttribute(
                    'aria-pressed',
                    String(active)
                );
            });

            renderNotifications(result.data);

            if (pagination) {

                pagination.hidden =
                    state.lastPage <= 1;

                pageNumber.textContent =
                    `Trang ${state.page}/${state.lastPage}`;
            }

            syncControls();
        }

        // ============================
        // 8. Đọc / chưa đọc / xóa
        // ============================

        async function mutate(action, id = null) {

            const encodedId = encodeURIComponent(
                String(id)
            );

            let url;
            let method = 'PATCH';

            switch (action) {

                case 'read':
                    url = root.dataset.readUrl.replace(
                        '__ID__',
                        encodedId
                    );
                    break;

                case 'unread':
                    url = root.dataset.unreadUrl.replace(
                        '__ID__',
                        encodedId
                    );
                    break;

                case 'read-all':
                    url = root.dataset.readAllUrl;
                    break;

                case 'delete':
                    url = root.dataset.deleteUrl.replace(
                        '__ID__',
                        encodedId
                    );

                    method = 'DELETE';
                    break;

                default:
                    throw new Error(
                        'Thao tác không hợp lệ.'
                    );
            }

            const data = await request(
                url,
                method
            );

            if (data.unread_count !== undefined) {
                updateUnreadCount(
                    data.unread_count
                );
            }

            // Đồng bộ chuông khi đang mở
            // trang xem tất cả thông báo.

            document.dispatchEvent(
                new CustomEvent(
                    'sp:notifications-changed',
                    {
                        detail: {
                            source: root,
                            unreadCount: data.unread_count,
                        },
                    }
                )
            );

            return data;
        }

        // ============================
        // 9. Xử lý sự kiện click
        // ============================

        root.addEventListener('click', event => {

            const button = event.target.closest('button');

            if (!button || state.busy) {
                return;
            }

            // Giữ nguyên cơ chế mở dropdown
            // của header hiện tại.

            if (button.dataset.role === 'bell') {

                if (panel.hidden) {

                    run(() =>
                        fetchNotifications(
                            state.filter,
                            1
                        )
                    );
                }

                return;
            }

            const action = button.dataset.action;
            const id = button.dataset.id;

            switch (action) {

                case 'filter':

                    run(() =>
                        fetchNotifications(
                            button.dataset.filter,
                            1
                        )
                    );

                    break;

                case 'previous':

                    if (state.page > 1) {

                        run(() =>
                            fetchNotifications(
                                state.filter,
                                state.page - 1
                            )
                        );
                    }

                    break;

                case 'next':

                    if (state.page < state.lastPage) {

                        run(() =>
                            fetchNotifications(
                                state.filter,
                                state.page + 1
                            )
                        );
                    }

                    break;

                case 'open':

                    run(async () => {

                        await mutate('read', id);

                        if (button.dataset.url) {

                            window.location.assign(
                                button.dataset.url
                            );

                            return;
                        }

                        await fetchNotifications();
                    });

                    break;

                case 'read':
                case 'unread':

                    run(async () => {

                        await mutate(action, id);

                        await fetchNotifications();
                    });

                    break;

                case 'read-all':

                    run(async () => {

                        await mutate('read-all');

                        await fetchNotifications(
                            state.filter,
                            1
                        );
                    });

                    break;

                case 'delete':

                    if (!window.confirm(
                        'Bạn có muốn xóa thông báo này không?'
                    )) {
                        return;
                    }

                    run(async () => {

                        await mutate('delete', id);

                        await fetchNotifications();
                    });

                    break;
            }
        });

        // ============================
        // 10. Đồng bộ các component
        // ============================

        document.addEventListener(
            'sp:notifications-changed',
            event => {

                if (event.detail.source === root) {
                    return;
                }

                state.revision++;

                if (event.detail.unreadCount !== undefined) {
                    updateUnreadCount(
                        event.detail.unreadCount
                    );
                }

                if (!panel.hidden) {

                    run(() =>
                        fetchNotifications()
                    );
                }
            }
        );

        // ============================
        // 11. Tải dữ liệu ban đầu
        // ============================

        syncControls();

        if (compact) {

            refreshCount();

        } else {

            run(() =>
                fetchNotifications()
            );
        }

        // ============================
        // 12. Tự cập nhật mỗi 30 giây
        // ============================

        window.setInterval(() => {

            if (document.hidden) {
                return;
            }

            if (compact && panel.hidden) {

                refreshCount();

            } else {

                run(() =>
                    fetchNotifications()
                );
            }

        }, 30000);

        window.addEventListener('focus', () => {

            if (compact && panel.hidden) {

                refreshCount();

            } else {

                run(() =>
                    fetchNotifications()
                );
            }
        });
    }
})();
