(function() {
    'use strict';

    const root = document.querySelector('.email-center');
    if (!root) return;

    const csrf = root.dataset.csrf || '';

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function statusClass(status) {
        return 'ec-status-' + String(status || 'failed').replace(/[^a-z0-9_-]/gi, '').toLowerCase();
    }

    function toast(message, type) {
        if (typeof showToast === 'function') showToast(message, type || 'success');
    }

    function getJson(url) {
        return fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(r => r.json());
    }

    function postAction(action, extra) {
        const fd = new FormData();
        fd.append('ajax', '1');
        fd.append('action', action);
        fd.append('csrf_token', csrf);
        Object.entries(extra || {}).forEach(([key, value]) => fd.append(key, value));
        return fetch('email_center.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(r => r.json());
    }

    function renderRows(target, rows, type) {
        const el = document.getElementById(target);
        if (!el) return;
        if (!rows || rows.length === 0) {
            el.innerHTML = '<div class="ec-empty">Nothing to show.</div>';
            return;
        }

        el.innerHTML = rows.map(row => {
            const status = escapeHtml(row.status || 'unknown');
            const time = escapeHtml(row.sent_at || row.scheduled_at || row.created_at || '');
            const error = row.error_message || row.last_error
                ? '<div class="ec-error">' + escapeHtml(row.error_message || row.last_error) + '</div>'
                : '';
            const actions = type === 'queue'
                ? '<div class="ec-actions">'
                    + (row.status === 'failed' ? '<button type="button" class="ec-row-btn" data-ec-action="retry" data-id="' + escapeHtml(row.id) + '">Retry</button>' : '')
                    + (row.status === 'pending' ? '<button type="button" class="ec-row-btn" data-ec-action="cancel" data-id="' + escapeHtml(row.id) + '">Cancel</button>' : '')
                    + '</div>'
                : '';

            return '<div class="ec-item">'
                + '<div>'
                + '<div class="ec-title">' + escapeHtml(row.subject || row.title || '(No subject)') + '</div>'
                + '<div class="ec-meta">' + escapeHtml(row.recipient || row.key || '') + ' · ' + escapeHtml(row.template_key || row.priority || '') + '</div>'
                + error
                + '</div>'
                + '<div class="ec-side">'
                + '<span class="ec-status ' + statusClass(row.status || 'template') + '">' + status + '</span>'
                + '<span class="ec-time">' + time + '</span>'
                + actions
                + '</div>'
                + '</div>';
        }).join('');
    }

    function loadOverview() {
        getJson('email_center.php?ajax=1&action=overview').then(data => {
            if (!data.success) return;
            document.getElementById('ecMetricSent').textContent = data.logs?.sent || 0;
            document.getElementById('ecMetricFailed').textContent = data.logs?.failed || 0;
            document.getElementById('ecMetricQueued').textContent = data.queue?.pending || 0;
        });
    }

    function loadLogs() {
        const status = document.getElementById('ecLogStatus')?.value || '';
        const q = document.getElementById('ecLogSearch')?.value || '';
        const params = new URLSearchParams({ ajax: '1', action: 'logs', status, q });
        getJson('email_center.php?' + params.toString()).then(data => {
            renderRows('ecLogsList', data.success ? (data.logs || []) : [], 'logs');
            if (!data.success) toast(data.message || 'Failed to load email logs.', 'error');
        });
    }

    function loadQueue() {
        const status = document.getElementById('ecQueueStatus')?.value || '';
        const q = document.getElementById('ecQueueSearch')?.value || '';
        const params = new URLSearchParams({ ajax: '1', action: 'queue', status, q });
        getJson('email_center.php?' + params.toString()).then(data => {
            renderRows('ecQueueList', data.success ? (data.queue || []) : [], 'queue');
            if (!data.success) toast(data.message || 'Failed to load email queue.', 'error');
        });
    }

    function loadTemplates() {
        getJson('email_center.php?ajax=1&action=templates').then(data => {
            if (!data.success) {
                renderRows('ecTemplatesList', [], 'templates');
                toast(data.message || 'Failed to load email templates.', 'error');
                return;
            }
            const rows = (data.templates || []).map(t => ({
                title: t.title,
                key: t.key,
                template_key: t.subject,
                status: 'template'
            }));
            renderRows('ecTemplatesList', rows, 'templates');
        });
    }

    function refreshActive() {
        loadOverview();
        const active = document.querySelector('.ec-tab.active')?.dataset.ecTab || 'logs';
        if (active === 'logs') loadLogs();
        if (active === 'queue') loadQueue();
        if (active === 'templates') loadTemplates();
    }

    document.addEventListener('click', function(e) {
        const tab = e.target.closest('.ec-tab');
        if (tab) {
            document.querySelectorAll('.ec-tab, .ec-panel').forEach(el => el.classList.remove('active'));
            tab.classList.add('active');
            document.getElementById('ecTab' + tab.dataset.ecTab.charAt(0).toUpperCase() + tab.dataset.ecTab.slice(1))?.classList.add('active');
            refreshActive();
            return;
        }

        const actionBtn = e.target.closest('[data-ec-action]');
        if (actionBtn) {
            postAction(actionBtn.dataset.ecAction, { id: actionBtn.dataset.id }).then(data => {
                toast(data.message || 'Action completed.', data.success ? 'success' : 'error');
                loadQueue();
                loadOverview();
            });
            return;
        }

        if (e.target.closest('#ecProcessQueueBtn')) {
            postAction('process_queue', { limit: 50 }).then(data => {
                const msg = data.success
                    ? `Processed ${data.processed || 0}. Sent ${data.sent || 0}, failed ${data.failed || 0}.`
                    : (data.message || 'Queue processing failed.');
                toast(msg, data.success ? 'success' : 'error');
                loadQueue();
                loadOverview();
            });
        }
    });

    document.getElementById('ecRefreshLogs')?.addEventListener('click', loadLogs);
    document.getElementById('ecRefreshQueue')?.addEventListener('click', loadQueue);
    document.getElementById('ecLogStatus')?.addEventListener('change', loadLogs);
    document.getElementById('ecQueueStatus')?.addEventListener('change', loadQueue);
    let logTimer;
    let queueTimer;
    document.getElementById('ecLogSearch')?.addEventListener('input', () => {
        clearTimeout(logTimer);
        logTimer = setTimeout(loadLogs, 250);
    });
    document.getElementById('ecQueueSearch')?.addEventListener('input', () => {
        clearTimeout(queueTimer);
        queueTimer = setTimeout(loadQueue, 250);
    });

    refreshActive();
})();
