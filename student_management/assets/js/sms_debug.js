/**
 * ScholarAIMS - SMS Monitoring & Delivery Diagnostics Script
 * Handles delivery monitoring, real-time search, and table operations.
 */

(function() {
    'use strict';

    function notify(message, type = 'error') {
        if (typeof window.showToast === 'function') {
            window.showToast(message, type);
        }
    }

    function reloadSmsConsole(delay = 400) {
        setTimeout(() => {
            const root = document.querySelector('.sms-debug-wrapper');
            const page = root?.dataset.page || '1';
            const perPage = root?.dataset.perPage || '10';
            const url = 'sms_debug.php?p=' + encodeURIComponent(page) + '&per_page=' + encodeURIComponent(perPage);
            if (typeof window.loadModule === 'function') {
                window.loadModule(url, null, false);
            } else {
                window.location.href = url;
            }
        }, delay);
    }

    function askConfirm(title, message, onConfirm) {
        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm(title, message, onConfirm);
        } else {
            notify('Confirmation dialog is unavailable. Please refresh and try again.', 'warning');
        }
    }

    function getCsrfToken() {
        return window.CSRF_TOKEN || 
               document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ||
               document.querySelector('[data-csrf-token]')?.getAttribute('data-csrf-token') ||
               '';
    }

    function sendAction(action, id = null) {
        const fd = new FormData();
        fd.append('action', action);
        fd.append('ajax', '1');
        fd.append('csrf_token', getCsrfToken());
        if (id) fd.append('id', id);

        fetch('sms_debug.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(d => {
                if (d.success) {
                    notify(d.message || 'Action completed successfully.', 'success');
                    reloadSmsConsole();
                } else {
                    notify(d.message || 'Action failed.', 'error');
                }
            })
            .catch(err => {
                notify('Network error: ' + err.message, 'error');
            });
    }

    function filterTableRows(statusFilter = null) {
        const query = (document.getElementById('smsQueueSearch')?.value || '').toLowerCase().trim();
        const activeTab = document.querySelector('[data-sms-status-filter].active');
        statusFilter = statusFilter === null ? (activeTab?.dataset.smsStatusFilter || '') : statusFilter;
        const rows = document.querySelectorAll('.sms-table-row');
        let visibleCount = 0;

        rows.forEach(row => {
            const rowStatus = (row.dataset.status || '').toLowerCase();
            const content = (row.dataset.searchContent || '').toLowerCase();

            const matchesQuery = !query || content.includes(query);
            const matchesStatus = !statusFilter || rowStatus === statusFilter;

            if (matchesQuery && matchesStatus) {
                row.style.display = '';
                visibleCount++;
            } else {
                row.style.display = 'none';
            }
        });

        const noMatchesEl = document.getElementById('noSearchMatches');
        const tableContainer = document.querySelector('.sms-debug-wrapper .table-responsive');
        if (noMatchesEl) {
            if (visibleCount === 0 && rows.length > 0) {
                noMatchesEl.classList.remove('d-none');
                if (tableContainer) tableContainer.classList.add('d-none');
            } else {
                noMatchesEl.classList.add('d-none');
                if (tableContainer) tableContainer.classList.remove('d-none');
            }
        }
    }

    function closeMessageModal() {
        const modal = document.getElementById('smsMessageModal');
        if (modal) modal.hidden = true;
    }

    function openMessageModal(message) {
        const modal = document.getElementById('smsMessageModal');
        const body = document.getElementById('smsMessageModalBody');
        if (!modal || !body) return;
        body.textContent = message || '';
        modal.hidden = false;
        modal.querySelector('[data-sms-modal-close]')?.focus();
    }

    // Delegated Event Handlers
    if (!window.smsDebugHandlersBound) {
        window.smsDebugHandlersBound = true;

        document.addEventListener('click', function(e) {
            const msgPreview = e.target.closest('.sms-msg-preview');
            if (msgPreview) {
                e.preventDefault();
                openMessageModal(msgPreview.dataset.fullMessage || msgPreview.textContent || '');
                return;
            }
            if (e.target.closest('[data-sms-modal-close]')) {
                e.preventDefault();
                closeMessageModal();
                return;
            }
            const statusTab = e.target.closest('[data-sms-status-filter]');
            if (statusTab) {
                document.querySelectorAll('[data-sms-status-filter]').forEach(tab => {
                    const active = tab === statusTab;
                    tab.classList.toggle('active', active);
                    tab.setAttribute('aria-selected', active ? 'true' : 'false');
                });
                filterTableRows(statusTab.dataset.smsStatusFilter || '');
                return;
            }
            if (e.target.closest('#smsRefreshRecords')) {
                e.preventDefault();
                reloadSmsConsole(0);
                return;
            }
            const pageLink = e.target.closest('.sms-debug-wrapper .js-page-link');
            if (pageLink) {
                e.preventDefault();
                if (pageLink.classList.contains('disabled')) return;
                const pageUrl = pageLink.dataset.pageUrl;
                if (typeof window.loadModule === 'function') window.loadModule(pageUrl, null, false);
                else window.location.href = pageUrl;
            }
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') closeMessageModal();
        });

        document.addEventListener('change', function(e) {
            if (e.target.id === 'smsPageSize') {
                const url = 'sms_debug.php?p=1&per_page=' + encodeURIComponent(e.target.value);
                if (typeof window.loadModule === 'function') window.loadModule(url, null, false);
                else window.location.href = url;
            }
        });

        document.addEventListener('input', function(e) {
            if (e.target.id === 'smsQueueSearch') filterTableRows();
        });

        document.addEventListener('submit', function(e) {
            const actionForm = e.target.closest('.js-sms-action-form');
            if (!actionForm) return;

            e.preventDefault();
            e.stopImmediatePropagation();

            const formData = new FormData(actionForm);
            const action = formData.get('action');
            const message = actionForm.dataset.confirm;

            const submit = function() {
                sendAction(action, formData.get('id'));
            };

            if (message) {
                askConfirm('Confirm Action', message, submit);
            } else {
                submit();
            }
        }, true);
    }

    window.sendAction = sendAction;
})();
