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
            ['Sent / Scheduled', row.raw_sent_at || row.created_at]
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
    let autoProcessedPending = false;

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
            created_at: row.display_at || row.sent_at || row.scheduled_at || row.created_at || '',
            raw_created_at: row.created_at || '',
            raw_error: rawError,
            retryable: Boolean(row.retryable),
            raw_sent_at: row.sent_at || row.scheduled_at || ''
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

        const total = rows.length;
        const totalPages = Math.max(1, Math.ceil(total / pageSize));
        currentPage = Math.min(Math.max(1, currentPage), totalPages);
        const start = (currentPage - 1) * pageSize;
        const end = start + pageSize;
        const visibleRows = rows.slice(start, end);
        const headers = ['Type', 'Recipient / Item', 'Subject / Value', 'Status', 'Time / Info', 'Action'];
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
                + '<td data-label="Time / Info" class="ec-col-date">' + escapeHtml(row.created_at || '') + '</td>'
                + '<td data-label="Action" class="ec-col-action">' + retryAction + '</td>'
                + '</tr>';
        }).join('');

        el.innerHTML = '<div class="ec-table-wrap"><table class="ec-table"><thead><tr>'
            + headers.map(header => '<th>' + header + '</th>').join('')
            + '</tr></thead><tbody>' + body + '</tbody></table></div>'
            + paginationHtml(total, totalPages, start, end);
    }

    function loadOverview() {
        getJson('email_center.php?ajax=1&action=overview').then(data => {
            if (!data.success) return;
            const sent = Number(data.logs?.sent || 0);
            const failed = Number(data.logs?.failed || 0);
            const pending = Number(data.queue?.pending || 0);
            document.getElementById('ecMetricSent').textContent = sent;
            document.getElementById('ecMetricFailed').textContent = failed;
            document.getElementById('ecMetricQueued').textContent = pending;
            const retryBtn = document.getElementById('ecRetryFailedBtn');
            const pendingBtn = document.getElementById('ecProcessQueueBtn');
            if (retryBtn) retryBtn.disabled = failed <= 0;
            if (pendingBtn) pendingBtn.disabled = pending <= 0;
            if (pending > 0 && !autoProcessedPending) {
                autoProcessedPending = true;
                postAction('process_queue', { limit: 50 }).then(() => {
                    loadRecords();
                });
            }
        });
    }

    function applyFilters() {
        const q = (document.getElementById('ecRecordSearch')?.value || '').toLowerCase();
        const filtered = records.filter(row => {
            const haystack = [
                row.type,
                row.label,
                row.subject,
                row.template,
                row.status,
                row.created_at,
                row.raw_error
            ].join(' ').toLowerCase();
            const statusMatch = !activeStatusFilter
                || row.status === activeStatusFilter
                || (activeStatusFilter === 'pending' && row.type === 'queue' && ['pending', 'processing', 'queued'].includes(row.status));
            return statusMatch
                && (!q || haystack.includes(q));
        });
        renderRows('ecRecordsList', filtered);
    }

    function resetAndApplyFilters() {
        currentPage = 1;
        pageSize = parseInt(document.getElementById('ecPageSize')?.value || '10', 10) || 10;
        applyFilters();
    }

    function loadRecords() {
        loadOverview();
        const params = new URLSearchParams({ ajax: '1', action: 'activity', limit: '500' });
        getJson('email_center.php?' + params.toString()).then(data => {
            if (!data.success) toast(data.message || 'Failed to load email activity.', 'error');
            records = data.success ? (data.activity || []).map(normalizeRecord) : [];
            applyFilters();
        });
    }

    document.addEventListener('click', function(e) {
        if (e.target.closest('#ecProcessQueueBtn')) {
            postAction('process_queue', { limit: 50 }).then(data => {
                const msg = data.success
                    ? `Processed ${data.processed || 0}. Sent ${data.sent || 0}, failed ${data.failed || 0}.`
                    : (data.message || 'Pending emails could not be sent.');
                toast(msg, data.success ? 'success' : 'error');
                loadRecords();
                loadOverview();
            });
        }

        if (e.target.closest('#ecTestSettingsBtn')) {
            postAction('test_settings').then(data => {
                toast(data.message || 'Email settings test finished.', data.success ? 'success' : 'error');
                loadRecords();
                loadOverview();
            });
        }

        if (e.target.closest('#ecRetryFailedBtn')) {
            postAction('retry_failed').then(data => {
                toast(data.message || 'Failed emails queued for retry.', data.success ? 'success' : 'error');
                loadRecords();
                loadOverview();
            });
        }

        const retryBtn = e.target.closest('[data-ec-retry-id]');
        if (retryBtn) {
            const action = retryBtn.dataset.ecRetryType === 'log' ? 'retry_log' : 'retry';
            postAction(action, { id: retryBtn.dataset.ecRetryId }).then(data => {
                toast(data.message || 'Email queued for retry.', data.success ? 'success' : 'error');
                closeDetailModal();
                loadRecords();
                loadOverview();
            });
            return;
        }

        const pageBtn = e.target.closest('[data-ec-page]');
        if (pageBtn && !pageBtn.classList.contains('disabled')) {
            currentPage = parseInt(pageBtn.dataset.ecPage || '1', 10) || 1;
            applyFilters();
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
    });

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeDetailModal();
        }
    });

    document.getElementById('ecRefreshRecords')?.addEventListener('click', loadRecords);
    document.getElementById('ecPageSize')?.addEventListener('change', resetAndApplyFilters);
    document.getElementById('ecRecordSearch')?.addEventListener('input', () => {
        resetAndApplyFilters();
    });

    loadRecords();
})();
