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

    function openDetailModal(title, detail) {
        const modal = ensureDetailModal();
        const titleEl = document.getElementById('ecDetailModalTitle');
        const bodyEl = document.getElementById('ecDetailModalBody');
        if (titleEl) titleEl.textContent = title || 'Email Detail';
        if (bodyEl) bodyEl.textContent = detail || '';
        modal.hidden = false;
    }

    function closeDetailModal() {
        const modal = document.getElementById('ecDetailModal');
        if (modal) modal.hidden = true;
    }

    let records = [];
    let currentPage = 1;
    let pageSize = 10;

    function diagnosticRows() {
        const smtpStatus = root.dataset.smtpStatus || 'Disabled';
        const host = root.dataset.mailHost || 'Not set';
        const sender = root.dataset.mailFrom || 'Not set';
        const mode = root.dataset.mailMode || 'sync';

        return [
            {
                type: 'diagnostic',
                label: 'SMTP',
                subject: smtpStatus,
                status: smtpStatus.toLowerCase(),
                created_at: 'Current setting',
                detail: 'SMTP: ' + smtpStatus
            },
            {
                type: 'diagnostic',
                label: 'Host',
                subject: host,
                status: host === 'Not set' ? 'disabled' : 'configured',
                created_at: 'Current setting',
                detail: 'Host: ' + host
            },
            {
                type: 'diagnostic',
                label: 'Sender',
                subject: sender,
                status: sender === 'Not set' ? 'disabled' : 'configured',
                created_at: 'Current setting',
                detail: 'Sender: ' + sender + '\nMode: ' + mode
            }
        ];
    }

    function normalizeRecord(row, type) {
        const rawError = row.error_message || row.last_error || '';
        return {
            id: row.id || '',
            type,
            label: row.recipient || '',
            subject: row.subject || '(No subject)',
            template: row.template_key || row.priority || '',
            status: row.status || 'unknown',
            attempts: row.attempts ?? '',
            created_at: row.sent_at || row.scheduled_at || row.created_at || '',
            raw_created_at: row.created_at || '',
            raw_error: rawError,
            detail: [
                'Type: ' + (type === 'queue' ? 'Queue' : 'Log'),
                row.id ? 'ID: #' + row.id : '',
                'Recipient: ' + (row.recipient || ''),
                'Subject: ' + (row.subject || '(No subject)'),
                'Template: ' + (row.template_key || ''),
                'Priority: ' + (row.priority || ''),
                'Status: ' + (row.status || ''),
                row.attempts !== undefined ? 'Attempts: ' + row.attempts : '',
                'Created: ' + (row.created_at || ''),
                'Sent/Scheduled: ' + (row.sent_at || row.scheduled_at || ''),
                rawError ? 'Error: ' + rawError : ''
            ].filter(Boolean).join('\n')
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
        const headers = ['Type', 'Recipient / Item', 'Subject / Value', 'Status', 'Time / Info'];
        const body = visibleRows.map(row => {
            const status = escapeHtml(row.status || 'unknown');
            const rawSubject = row.subject || '';
            const subject = escapeHtml(rawSubject);
            const label = escapeHtml(row.label || '');
            const typeLabel = row.type === 'queue' ? 'Queue' : (row.type === 'template' ? 'Template' : (row.type === 'diagnostic' ? 'Diagnostic' : 'Log'));
            const detail = escapeHtml(row.detail || '');
            const error = row.raw_error
                ? '<button type="button" class="ec-detail-preview ec-error" data-ec-title="Email Delivery Detail" data-ec-detail="' + detail + '">'
                    + escapeHtml(row.raw_error)
                    + '</button>'
                : '';
            const subjectPreview = '<button type="button" class="ec-detail-preview ec-subject-preview" data-ec-title="Email Delivery Detail" data-ec-detail="' + detail + '">' + subject + '</button>';
            const statusPill = '<span class="ec-status ' + statusClass(row.status || 'failed') + '">' + status + '</span>';
            return '<tr>'
                + '<td data-label="Type" class="ec-col-type">' + typeLabel + '</td>'
                + '<td data-label="Recipient / Item" class="ec-col-recipient">' + label + '<div class="ec-meta">' + escapeHtml(row.template || '') + '</div></td>'
                + '<td data-label="Subject / Value" class="ec-col-subject">' + subjectPreview + error + '</td>'
                + '<td data-label="Status" class="ec-col-status">' + statusPill + '</td>'
                + '<td data-label="Time / Info" class="ec-col-date">' + escapeHtml(row.created_at || '') + '</td>'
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
            document.getElementById('ecMetricSent').textContent = data.logs?.sent || 0;
            document.getElementById('ecMetricFailed').textContent = data.logs?.failed || 0;
            document.getElementById('ecMetricQueued').textContent = data.queue?.pending || 0;
        });
    }

    function applyFilters() {
        const type = document.getElementById('ecRecordType')?.value || '';
        const status = document.getElementById('ecRecordStatus')?.value || '';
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
            return (!type || row.type === type)
                && (!status || row.status === status)
                && (!q || haystack.includes(q));
        });
        renderRows('ecRecordsList', filtered);
    }

    function normalizeTemplate(row) {
        return {
            id: row.key || '',
            type: 'template',
            label: row.key || '',
            subject: row.title || row.subject || '(No title)',
            template: row.subject || '',
            status: 'configured',
            attempts: '',
            created_at: 'Template',
            raw_created_at: '',
            raw_error: '',
            detail: [
                'Type: Template',
                'Key: ' + (row.key || ''),
                'Title: ' + (row.title || ''),
                'Subject: ' + (row.subject || '')
            ].filter(Boolean).join('\n')
        };
    }

    function resetAndApplyFilters() {
        currentPage = 1;
        pageSize = parseInt(document.getElementById('ecPageSize')?.value || '10', 10) || 10;
        applyFilters();
    }

    function loadRecords() {
        loadOverview();
        const logsParams = new URLSearchParams({ ajax: '1', action: 'logs', limit: '500' });
        const queueParams = new URLSearchParams({ ajax: '1', action: 'queue', limit: '500' });
        const templateParams = new URLSearchParams({ ajax: '1', action: 'templates' });
        Promise.all([
            getJson('email_center.php?' + logsParams.toString()),
            getJson('email_center.php?' + queueParams.toString()),
            getJson('email_center.php?' + templateParams.toString())
        ]).then(([logsData, queueData, templateData]) => {
            if (!logsData.success) toast(logsData.message || 'Failed to load email logs.', 'error');
            if (!queueData.success) toast(queueData.message || 'Failed to load email queue.', 'error');
            records = [
                ...(logsData.success ? (logsData.logs || []).map(row => normalizeRecord(row, 'log')) : []),
                ...(queueData.success ? (queueData.queue || []).map(row => normalizeRecord(row, 'queue')) : []),
                ...(templateData.success ? (templateData.templates || []).map(normalizeTemplate) : []),
                ...diagnosticRows()
            ];
            applyFilters();
        });
    }

    document.addEventListener('click', function(e) {
        if (e.target.closest('#ecProcessQueueBtn')) {
            postAction('process_queue', { limit: 50 }).then(data => {
                const msg = data.success
                    ? `Processed ${data.processed || 0}. Sent ${data.sent || 0}, failed ${data.failed || 0}.`
                    : (data.message || 'Queue processing failed.');
                toast(msg, data.success ? 'success' : 'error');
                loadRecords();
                loadOverview();
            });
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

        const tabBtn = e.target.closest('[data-ec-tab-type]');
        if (tabBtn) {
            const type = tabBtn.dataset.ecTabType || '';
            document.querySelectorAll('[data-ec-tab-type]').forEach(btn => {
                const active = btn === tabBtn;
                btn.classList.toggle('active', active);
                btn.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            const typeSelect = document.getElementById('ecRecordType');
            if (typeSelect) typeSelect.value = type;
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
    document.getElementById('ecRecordType')?.addEventListener('change', resetAndApplyFilters);
    document.getElementById('ecRecordStatus')?.addEventListener('change', resetAndApplyFilters);
    document.getElementById('ecPageSize')?.addEventListener('change', resetAndApplyFilters);
    let searchTimer;
    document.getElementById('ecRecordSearch')?.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(resetAndApplyFilters, 150);
    });

    loadRecords();
})();
