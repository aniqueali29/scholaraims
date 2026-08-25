/**
 * ScholarAIMS - SMS Monitoring & Delivery Diagnostics Script
 * Handles live worker polling, queue processing, real-time search, and table operations.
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
            if (typeof window.loadModule === 'function') {
                window.loadModule('sms_debug.php', null, false);
            } else {
                window.location.href = 'sms_debug.php';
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

    function toggleSelectAll(master) {
        document.querySelectorAll('.sms-row-check').forEach(cb => cb.checked = master.checked);
        updateSelectedCount();
    }

    function updateSelectedCount() {
        const checked = document.querySelectorAll('.sms-row-check:checked').length;
        const btn = document.getElementById('btnDeleteSelected');
        const countTxt = document.getElementById('selectedCount');

        if (btn) {
            if (checked > 0) {
                btn.classList.remove('d-none');
                btn.classList.add('d-inline-flex');
            } else {
                btn.classList.add('d-none');
                btn.classList.remove('d-inline-flex');
            }
        }
        if (countTxt) {
            countTxt.innerText = checked;
        }
    }

    function deleteSelectedSMS() {
        const checked = Array.from(document.querySelectorAll('.sms-row-check:checked')).map(cb => cb.value);
        if (checked.length === 0) return;

        askConfirm('Delete Selected Messages', `Permanently remove ${checked.length} selected message(s) from the logs?`, function() {
            const fd = new FormData();
            fd.append('action', 'remove_selected');
            fd.append('ajax', '1');
            checked.forEach(id => fd.append('ids[]', id));
            fd.append('csrf_token', getCsrfToken());

            fetch('sms_debug.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(d => {
                    if (d.success) {
                        notify(d.message || 'Messages deleted successfully.', 'success');
                        reloadSmsConsole();
                    } else {
                        notify(d.message || 'Deletion failed.', 'error');
                    }
                })
                .catch(err => {
                    notify('Delete failed: ' + err.message, 'error');
                });
        });
    }

    function filterTableRows() {
        const query = (document.getElementById('smsQueueSearch')?.value || '').toLowerCase().trim();
        const statusFilter = (document.getElementById('smsStatusFilter')?.value || '').toLowerCase().trim();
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
        const tableContainer = document.querySelector('.table-responsive');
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

    function processBatch() {
        const fd = new FormData();
        fd.append('action', 'process_sms_queue');
        const configBatchSize = window.SMS_BATCH_SIZE || 10;
        const safeBatchSize = Math.min(100, Math.max(1, configBatchSize));
        fd.append('limit', safeBatchSize); 
        fd.append('csrf_token', getCsrfToken());

        fetch('sms_worker.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    const pendingCountEl = document.getElementById('smsPendingCount');
                    const sentCountEl = document.getElementById('smsSentCount');

                    if (pendingCountEl) pendingCountEl.innerText = data.remaining;
                    if (sentCountEl && data.processed > 0) {
                        sentCountEl.innerText = parseInt(sentCountEl.innerText || 0) + data.processed;
                    }

                    if (data.remaining > 0) {
                        const configDelay = window.SMS_BATCH_DELAY || 2000;
                        setTimeout(processBatch, Math.max(100, configDelay));
                    } else {
                        window.isSMSProcessing = false;
                        reloadSmsConsole(800);
                    }
                } else {
                    window.isSMSProcessing = false;
                    notify(data.message || 'SMS queue processing failed.', 'error');
                }
            })
            .catch(() => {
                window.isSMSProcessing = false;
                notify('SMS queue worker is unavailable.', 'error');
            });
    }

    function triggerManualProcess() {
        if (window.isSMSProcessing) return;
        window.isSMSProcessing = true;
        notify('Processing SMS queue batch...', 'info');
        processBatch();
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

    // Auto processing trigger if auto send is enabled
    if (window.SMS_AUTO_SEND && !window.isSMSProcessing) {
        const pendingVal = parseInt((document.getElementById('smsPendingCount')?.innerText || '0').replace(/,/g, ''), 10);
        if (pendingVal > 0) {
            window.isSMSProcessing = true;
            setTimeout(processBatch, 1500);
        }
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
            if (e.target.closest('#btnTriggerProcess')) {
                e.preventDefault();
                triggerManualProcess();
                return;
            }
            if (e.target.closest('#btnDeleteSelected')) {
                e.preventDefault();
                deleteSelectedSMS();
                return;
            }
            const pageLink = e.target.closest('.js-page-link');
            if (pageLink) {
                e.preventDefault();
                const pageUrl = pageLink.dataset.pageUrl;
                if (typeof window.loadModule === 'function') window.loadModule(pageUrl, null, false);
                else window.location.href = pageUrl;
            }
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') closeMessageModal();
        });

        document.addEventListener('change', function(e) {
            if (e.target.id === 'selectAllSms') {
                toggleSelectAll(e.target);
            } else if (e.target.classList.contains('sms-row-check')) {
                updateSelectedCount();
            } else if (e.target.id === 'smsStatusFilter') {
                filterTableRows();
            }
        });

        let searchDebounce = null;
        document.addEventListener('input', function(e) {
            if (e.target.id === 'smsQueueSearch') {
                clearTimeout(searchDebounce);
                searchDebounce = setTimeout(filterTableRows, 200);
            }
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
                if (action === 'remove_selected') {
                    fetch('sms_debug.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(r => r.json())
                    .then(d => {
                        if (d.success) {
                            notify(d.message || 'Action successful.', 'success');
                            reloadSmsConsole();
                        } else {
                            notify(d.message || 'Action failed.', 'error');
                        }
                    })
                    .catch(err => notify('Network error: ' + err.message, 'error'));
                    return;
                }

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
    window.deleteSelectedSMS = deleteSelectedSMS;
    window.triggerManualProcess = triggerManualProcess;
})();
