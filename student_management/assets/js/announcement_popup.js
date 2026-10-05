(function () {
    'use strict';

    const modalElement = document.getElementById('accountAnnouncementModal');
    if (!modalElement || !window.bootstrap || !window.bootstrap.Modal) return;

    const modal = new window.bootstrap.Modal(modalElement, { backdrop: 'static', keyboard: false });
    const title = document.getElementById('accountAnnouncementTitle');
    const message = document.getElementById('accountAnnouncementMessage');
    const category = document.getElementById('accountAnnouncementCategory');
    const date = document.getElementById('accountAnnouncementDate');
    const attachment = document.getElementById('accountAnnouncementAttachment');
    const button = document.getElementById('accountAnnouncementAcknowledge');
    const progress = document.getElementById('accountAnnouncementProgress');
    let current = null;
    let timer = null;

    modalElement.addEventListener('show.bs.modal', function () {
        document.body.classList.add('announcement-popup-open');
    });
    modalElement.addEventListener('hidden.bs.modal', function () {
        document.body.classList.remove('announcement-popup-open');
    });

    function endpoint() {
        return '../api/announcement_popup.php';
    }

    function csrfToken() {
        return window.currentCsrfToken || document.body.dataset.csrfToken || document.querySelector('meta[name="csrf-token"]')?.content || '';
    }

    function startTimer(seconds) {
        if (timer) window.clearInterval(timer);
        const duration = Math.max(0, Number(seconds) || 0);
        const started = Date.now();
        button.disabled = duration > 0;

        function render() {
            const elapsed = Math.max(0, (Date.now() - started) / 1000);
            const remaining = Math.max(0, Math.ceil(duration - elapsed));
            progress.style.width = (duration === 0 ? 100 : Math.min(100, elapsed / duration * 100)) + '%';
            button.textContent = remaining > 0 ? 'I Understand (' + remaining + 's)' : 'I Understand';
            button.disabled = remaining > 0;
            if (remaining === 0 && timer) {
                window.clearInterval(timer);
                timer = null;
            }
        }

        render();
        if (duration > 0) timer = window.setInterval(render, 200);
    }

    function present(item) {
        current = item;
        title.textContent = item.title || 'Announcement';
        message.textContent = item.message || '';
        category.textContent = (item.category || 'General') + ' announcement';
        date.textContent = item.created_at || '';
        attachment.classList.toggle('d-none', !item.attachment_url);
        if (item.attachment_url) attachment.href = item.attachment_url;
        modalElement.dataset.priority = item.priority || 'info';
        startTimer(item.remaining_seconds);
        modal.show();
    }

    async function loadNext() {
        try {
            const response = await fetch(endpoint(), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
            if (!response.ok) return;
            const payload = await response.json();
            if (payload.status === 'success' && payload.announcement) present(payload.announcement);
        } catch (error) {}
    }

    button.addEventListener('click', async function () {
        if (!current || button.disabled) return;
        button.disabled = true;
        button.textContent = 'Saving...';
        const body = new FormData();
        body.append('csrf_token', csrfToken());
        body.append('announcement_id', String(current.id));
        try {
            const response = await fetch(endpoint(), { method: 'POST', body: body, credentials: 'same-origin', headers: { Accept: 'application/json' } });
            const payload = await response.json();
            if (!response.ok || payload.status !== 'success') {
                startTimer(payload.remaining_seconds || 0);
                if (typeof window.showToast === 'function') window.showToast(payload.message || 'Could not acknowledge the announcement.', 'error');
                return;
            }
            current = null;
            modalElement.addEventListener('hidden.bs.modal', loadNext, { once: true });
            modal.hide();
        } catch (error) {
            button.disabled = false;
            button.textContent = 'Try Again';
        }
    });

    let initialLoadStarted = false;
    function loadInitial() {
        if (initialLoadStarted) return;
        initialLoadStarted = true;
        loadNext();
    }

    function scheduleInitial() {
        window.setTimeout(loadInitial, 850);
    }

    document.addEventListener('DOMContentLoaded', function () {
        if (document.getElementById('module-content')) {
            window.addEventListener('scholaraims:module-loaded', scheduleInitial, { once: true });
            window.setTimeout(loadInitial, 5000);
        } else if (document.readyState === 'complete') {
            scheduleInitial();
        } else {
            window.addEventListener('load', scheduleInitial, { once: true });
        }
    });
}());
