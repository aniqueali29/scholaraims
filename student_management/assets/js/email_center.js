(function() {
    'use strict';

    const root = document.querySelector('.email-center[data-csrf]');
    if (!root) return;

    window.__emailCenterEventController?.abort();
    const eventController = new AbortController();
    window.__emailCenterEventController = eventController;
    const eventOptions = { signal: eventController.signal };

    const csrf = root.dataset.csrf || '';
    const activeMutations = new Set();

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
        const mutationKey = action + ':' + JSON.stringify(extra || {});
        if (activeMutations.has(mutationKey)) return Promise.resolve(null);
        activeMutations.add(mutationKey);

        const fd = new FormData();
        fd.append('ajax', '1');
        fd.append('action', action);
        fd.append('csrf_token', csrf);
        Object.entries(extra || {}).forEach(([key, value]) => fd.append(key, value));
        return fetch('email_center.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(r => r.json())
            .finally(() => activeMutations.delete(mutationKey));
    }

    function ensureDetailModal() {
        let modal = document.getElementById('ecDetailModal');
        if (modal) return modal;

        modal = document.createElement('div');
        modal.className = 'ec-detail-modal';
        modal.id = 'ecDetailModal';
        modal.hidden = true;
        modal.innerHTML = '<div class="ec-detail-modal-backdrop" data-ec-modal-close></div>'
            + '<div class="ec-detail-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="ecDetailModalTitle">'
            + '<div class="ec-detail-modal-header">'
            + '<h6 id="ecDetailModalTitle">Email Detail</h6>'
            + '<button type="button" class="ec-detail-modal-close" data-ec-modal-close aria-label="Close detail"><i class="fas fa-times"></i></button>'
            + '</div>'
            + '<div class="ec-detail-modal-body" id="ecDetailModalBody"></div>'
            + '</div>';
        document.body.appendChild(modal);
        return modal;
    }

    function detailHtml(row) {
        const items = [
            ['Email Type', row.template],
            ['Recipient', row.label],
            ['Subject', row.subject],
            ['Status', row.status],
            ['Created', row.raw_created_at || row.created_at],
            ['Processed', row.raw_processed_at || row.processed_at || 'Not processed'],
            ['Scheduled', row.raw_scheduled_at]
        ].filter(item => item[1] !== undefined && item[1] !== null && String(item[1]) !== '');
        const retry = row.status === 'failed' && row.retryable && row.id
            ? '<div class="ec-detail-actions"><button type="button" class="ec-row-action" data-ec-retry-type="' + escapeHtml(row.type) + '" data-ec-retry-id="' + escapeHtml(row.id) + '"><i class="fas fa-rotate-right"></i><span>Retry</span></button></div>'
            : '';
        const error = row.raw_error
            ? '<div class="ec-detail-error"><strong>Error Details</strong><p>' + escapeHtml(row.raw_error) + '</p></div>'
            : '';
        return '<dl class="ec-detail-grid">'
            + items.map(([label, value]) => '<div><dt>' + escapeHtml(label) + '</dt><dd>' + escapeHtml(value) + '</dd></div>').join('')
            + '</dl>' + error + retry;
    }

    function openDetailModal(title, html) {
        const modal = ensureDetailModal();
        const titleEl = document.getElementById('ecDetailModalTitle');
        const bodyEl = document.getElementById('ecDetailModalBody');
        if (titleEl) titleEl.textContent = title || 'Email Detail';
        if (bodyEl) bodyEl.innerHTML = html || '';
        modal.hidden = false;
    }

    function closeDetailModal() {
        const modal = document.getElementById('ecDetailModal');
        if (modal) modal.hidden = true;
    }

    function labelTemplate(key) {
        const labels = {
            fee_invoice: 'Fee Invoice',
            payment_confirmation: 'Payment Receipt',
            smtp_test: 'SMTP Test',
            staff_password_reset: 'Staff Password Reset',
            custom_notification: 'Custom Email',
            admission_credentials: 'Admission Credentials',
            library_reservation_available: 'Library Reservation',
            library_book_due_tomorrow: 'Library Reminder'
        };
        return labels[key] || String(key || '')
            .replace(/_/g, ' ')
            .replace(/\b\w/g, char => char.toUpperCase());
    }

    let records = [];
    let currentPage = 1;
    let pageSize = 10;
    let activeStatusFilter = '';
    let totalRecords = 0;
    let totalPages = 1;
    let searchTimer = null;

    function normalizeRecord(row) {
        const source = row.source || 'log';
        const rawError = row.error_message || row.last_error || '';
        const templateLabel = labelTemplate(row.template_key || row.priority || '');
        const rawSubject = row.subject || '';
        const subject = !rawSubject || rawSubject === row.template_key ? templateLabel : rawSubject;
        return {
            id: row.id || '',
            type: source,
            label: row.recipient || '',
            subject: subject || '(No subject)',
            template: templateLabel,
            status: row.status || 'unknown',
            attempts: row.attempts ?? '',
            created_at: row.created_at || '',
            processed_at: row.processed_at || row.sent_at || '',
            raw_created_at: row.created_at || '',
            raw_processed_at: row.processed_at || row.sent_at || '',
            raw_error: rawError,
            retryable: root.dataset.canRetry === '1' && Boolean(row.retryable),
            raw_scheduled_at: row.scheduled_at || ''
        };
    }

    function paginationHtml(total, totalPages, start, end) {
        if (total === 0) return '';
        const prevDisabled = currentPage <= 1 ? ' disabled' : '';
        const nextDisabled = currentPage >= totalPages ? ' disabled' : '';
        const from = Math.max(1, start + 1);
        const to = Math.min(end, total);
        const firstPage = Math.max(1, currentPage - 2);
        const lastPage = Math.min(totalPages, currentPage + 2);
        let pages = '';

        for (let page = firstPage; page <= lastPage; page++) {
            pages += '<button type="button" class="ec-page-btn' + (page === currentPage ? ' active' : '') + '" data-ec-page="' + page + '">' + page + '</button>';
        }

        return '<div class="ec-pagination">'
            + '<div class="ec-page-info">Showing ' + from + '-' + to + ' of ' + total + ' records</div>'
            + '<div class="ec-page-controls">'
            + '<button type="button" class="ec-page-btn' + prevDisabled + '" data-ec-page="' + (currentPage - 1) + '">Prev</button>'
            + pages
            + '<button type="button" class="ec-page-btn' + nextDisabled + '" data-ec-page="' + (currentPage + 1) + '">Next</button>'
            + '</div>'
            + '</div>';
    }

    function renderRows(target, rows) {
        const el = document.getElementById(target);
        if (!el) return;
        if (!rows || rows.length === 0) {
            el.innerHTML = '<div class="ec-empty">Nothing to show.</div>';
            return;
        }

        currentPage = Math.min(Math.max(1, currentPage), totalPages);
        const start = (currentPage - 1) * pageSize;
        const end = start + rows.length;
        const visibleRows = rows;
        const headers = ['Type', 'Recipient / Item', 'Subject / Value', 'Status', 'Created', 'Processed', 'Action'];
        const body = visibleRows.map(row => {
            const status = escapeHtml(row.status || 'unknown');
            const rawSubject = row.subject || '';
            const subject = escapeHtml(rawSubject);
            const label = escapeHtml(row.label || '');
            const typeLabel = 'Email';
            const detail = escapeHtml(detailHtml(row));
            const error = row.raw_error
                ? '<button type="button" class="ec-detail-preview ec-error" data-ec-title="Email Delivery Detail" data-ec-detail="' + detail + '">'
                    + escapeHtml(row.raw_error)
                    + '</button>'
                : '';
            const subjectPreview = '<button type="button" class="ec-detail-preview ec-subject-preview" data-ec-title="Email Delivery Detail" data-ec-detail="' + detail + '">' + subject + '</button>';
            const statusPill = '<span class="ec-status ' + statusClass(row.status || 'failed') + '">' + status + '</span>';
            const canRetry = row.status === 'failed' && row.retryable && row.id;
            const retryAction = canRetry
                ? '<button type="button" class="ec-row-action" data-ec-retry-type="' + escapeHtml(row.type) + '" data-ec-retry-id="' + escapeHtml(row.id) + '"><i class="fas fa-rotate-right"></i><span>Retry</span></button>'
                : '';
            return '<tr>'
                + '<td data-label="Type" class="ec-col-type">' + typeLabel + '</td>'
                + '<td data-label="Recipient / Item" class="ec-col-recipient">' + label + '<div class="ec-meta">' + escapeHtml(row.template || '') + '</div></td>'
                + '<td data-label="Subject / Value" class="ec-col-subject">' + subjectPreview + error + '</td>'
                + '<td data-label="Status" class="ec-col-status">' + statusPill + '</td>'
                + '<td data-label="Created" class="ec-col-date">' + escapeHtml(row.created_at || '') + '</td>'
                + '<td data-label="Processed" class="ec-col-date">' + escapeHtml(row.processed_at || '—') + '</td>'
                + '<td data-label="Action" class="ec-col-action">' + retryAction + '</td>'
                + '</tr>';
        }).join('');

        el.innerHTML = '<div class="ec-table-wrap"><table class="ec-table"><thead><tr>'
            + headers.map(header => '<th>' + header + '</th>').join('')
            + '</tr></thead><tbody>' + body + '</tbody></table></div>'
            + paginationHtml(totalRecords, totalPages, start, end);
    }

    function loadOverview() {
        getJson('email_center.php?ajax=1&action=overview').then(data => {
            if (!data.success) return;
            const sent = Number(data.lifecycle?.delivered || 0);
            const failed = Number(data.lifecycle?.failed || 0)
                + Number(data.lifecycle?.dead_letter || 0)
                + Number(data.lifecycle?.bounced || 0)
                + Number(data.lifecycle?.uncertain || 0);
            const pending = Number(data.lifecycle?.pending || 0);
            const total = Object.values(data.lifecycle || {}).reduce((sum, count) => sum + Number(count || 0), 0);
            document.getElementById('ecMetricTotal').textContent = total;
            document.getElementById('ecMetricSent').textContent = sent;
            document.getElementById('ecMetricFailed').textContent = failed;
            document.getElementById('ecMetricQueued').textContent = pending;
            const retryBtn = document.getElementById('ecRetryFailedBtn');
            const pendingBtn = document.getElementById('ecProcessQueueBtn');
            if (retryBtn) retryBtn.disabled = failed <= 0;
            if (pendingBtn) pendingBtn.disabled = pending <= 0;
            const webhookHealth = data.provider_webhook || {};
            const healthBox = document.getElementById('ecWebhookHealth');
            const healthTitle = document.getElementById('ecWebhookHealthTitle');
            const healthMessage = document.getElementById('ecWebhookHealthMessage');
            if (healthBox && healthTitle && healthMessage) {
                const receivedAt = webhookHealth.received_at_utc ? new Date(webhookHealth.received_at_utc) : null;
                const validDate = receivedAt && !Number.isNaN(receivedAt.getTime());
                healthBox.hidden = false;
                if (!validDate) {
                    healthBox.classList.remove('is-healthy');
                    healthTitle.textContent = 'Brevo callback not observed';
                    healthMessage.textContent = 'No authenticated delivery callback has reached this portal since tracking was connected.';
                } else {
                    const callbackHealthy = ['recorded', 'duplicate'].includes(webhookHealth.status);
                    healthBox.classList.toggle('is-healthy', callbackHealthy);
                    healthTitle.textContent = callbackHealthy
                        ? 'Brevo callback received'
                        : 'Brevo callback needs attention';
                    healthMessage.textContent = 'Last result: ' + String(webhookHealth.status || 'unknown').replaceAll('_', ' ')
                        + ' at ' + receivedAt.toLocaleString() + '.';
                }
            }
        });
    }

    function applyFilters() {
        renderRows('ecRecordsList', records);
    }

    function resetAndApplyFilters() {
        currentPage = 1;
        pageSize = parseInt(document.getElementById('ecPageSize')?.value || '10', 10) || 10;
        loadRecords();
    }

    function loadRecords() {
        loadOverview();
        const recordsList = document.getElementById('ecRecordsList');
        if (recordsList && window.SAOperationalLoaders) window.SAOperationalLoaders.showEmailActivity(recordsList);
        const params = new URLSearchParams({
            ajax: '1',
            action: 'activity',
            page: String(currentPage),
            per_page: String(pageSize),
            status: activeStatusFilter,
            q: document.getElementById('ecRecordSearch')?.value || ''
        });
        getJson('email_center.php?' + params.toString()).then(data => {
            if (recordsList && window.SAOperationalLoaders) window.SAOperationalLoaders.hide(recordsList);
            if (!data.success) toast(data.message || 'Failed to load email activity.', 'error');
            records = data.success ? (data.activity || []).map(normalizeRecord) : [];
            totalRecords = Number(data.pagination?.total || 0);
            totalPages = Math.max(1, Number(data.pagination?.total_pages || 1));
            currentPage = Math.min(Math.max(1, Number(data.pagination?.page || currentPage)), totalPages);
            applyFilters();
        }).catch(error => {
            if (recordsList && window.SAOperationalLoaders) window.SAOperationalLoaders.hide(recordsList);
            records = [];
            totalRecords = 0;
            totalPages = 1;
            if (recordsList) recordsList.innerHTML = '<div class="ec-empty">Email activity could not be loaded. Please retry.</div>';
            toast(error?.message || 'Failed to load email activity.', 'error');
        });
    }

    document.addEventListener('click', function(e) {
        if (e.target.closest('#ecProcessQueueBtn')) {
            postAction('process_queue', { limit: 50 }).then(data => {
                if (!data) return;
                const msg = data.message || (data.success
                    ? 'The queue worker was notified.'
                    : 'Pending emails could not be dispatched.');
                toast(msg, data.success ? 'success' : 'error');
                loadRecords();
            });
        }

        if (e.target.closest('#ecRetryFailedBtn')) {
            postAction('retry_failed').then(data => {
                if (!data) return;
                toast(data.message || 'Failed emails queued for retry.', data.success ? 'success' : 'error');
                loadRecords();
            });
        }

        const retryBtn = e.target.closest('[data-ec-retry-id]');
        if (retryBtn) {
            const action = retryBtn.dataset.ecRetryType === 'log' ? 'retry_log' : 'retry';
            postAction(action, { id: retryBtn.dataset.ecRetryId }).then(data => {
                if (!data) return;
                toast(data.message || 'Email queued for retry.', data.success ? 'success' : 'error');
                closeDetailModal();
                loadRecords();
            });
            return;
        }

        const pageBtn = e.target.closest('[data-ec-page]');
        if (pageBtn && !pageBtn.classList.contains('disabled')) {
            currentPage = parseInt(pageBtn.dataset.ecPage || '1', 10) || 1;
            loadRecords();
            return;
        }

        const detailBtn = e.target.closest('.ec-detail-preview');
        if (detailBtn) {
            openDetailModal(detailBtn.dataset.ecTitle || 'Email Detail', detailBtn.dataset.ecDetail || detailBtn.textContent || '');
            return;
        }

        const tabBtn = e.target.closest('[data-ec-status-filter]');
        if (tabBtn) {
            activeStatusFilter = tabBtn.dataset.ecStatusFilter || '';
            document.querySelectorAll('[data-ec-status-filter]').forEach(btn => {
                const active = btn === tabBtn;
                btn.classList.toggle('active', active);
                btn.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            resetAndApplyFilters();
            return;
        }

        if (e.target.closest('[data-ec-modal-close]')) {
            closeDetailModal();
        }
    }, eventOptions);

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeDetailModal();
        }
    }, eventOptions);

    document.getElementById('ecRefreshRecords')?.addEventListener('click', loadRecords, eventOptions);
    document.getElementById('ecPageSize')?.addEventListener('change', resetAndApplyFilters, eventOptions);
    document.getElementById('ecRecordSearch')?.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(resetAndApplyFilters, 250);
    }, eventOptions);

    loadRecords();
})();
