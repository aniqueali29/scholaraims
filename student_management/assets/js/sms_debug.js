/**
 * ScholarAIMS - SMS Monitoring & Delivery Diagnostics Script
 * Handles live worker polling, queue processing, test dispatches, and table sorting.
 */

(function() {
    'use strict';

    function notify(message, type = 'error') {
        if (typeof window.showToast === 'function') window.showToast(message, type);
    }

    function reloadSmsConsole(delay = 400) {
        setTimeout(() => {
            if (typeof loadModule === 'function') loadModule('sms_debug.php', null, false);
            else window.location.href = 'sms_debug.php';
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
                    if (typeof showToast === 'function') showToast(d.message || 'Action successful', 'success');
                    reloadSmsConsole();
                } else {
                    notify(d.message || 'Action failed', 'error');
                }
            })
            .catch(err => {
                notify('Network error: ' + err.message, 'error');
            });
    }

    function runLiveTest(e) {
        if (e) e.preventDefault();
        const phoneInput = document.getElementById('smsTestPhone') || document.getElementById('test_phone');
        const phone = phoneInput ? phoneInput.value.trim() : '';

        const fd = new FormData();
        fd.append('action', 'run_live_test');
        fd.append('test_phone', phone);
        fd.append('csrf_token', getCsrfToken());
        fd.append('ajax', '1');

        const btn = document.getElementById('smsTestBtn') || document.getElementById('btnRunLiveTest');
        const orig = btn ? btn.innerHTML : '▶ Run Live API Test';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" style="width:12px;height:12px;"></span> Testing…';
        }

        fetch('sms_debug.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(data => {
                if (data.status === 'sent' || (data.api_result && data.api_result.status === 'sent')) {
                    const targetNum = data.test_phone || phone || 'queue';
                    notify('Live Test Sent: Dispatched to ' + targetNum, 'success');
                    reloadSmsConsole(600);
                } else {
                    const errMsg = data.error || (data.api_result ? data.api_result.error : 'Gateway Test Failed');
                    notify('Test Failed: ' + errMsg, 'error');
                }
            })
            .catch(err => {
                notify('Live test request error: ' + err.message, 'error');
            })
            .finally(() => {
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = orig;
                }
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
            btn.style.display = checked > 0 ? 'inline-flex' : 'none';
        }
        if (countTxt) {
            countTxt.innerText = checked;
        }
    }

    function deleteSelectedSMS() {
        const checked = Array.from(document.querySelectorAll('.sms-row-check:checked')).map(cb => cb.value);
        if (checked.length === 0) return;

        askConfirm('Delete Selected', `Are you sure you want to delete ${checked.length} selected messages?`, function() {
            const fd = new FormData();
            fd.append('action', 'remove_selected');
            fd.append('ajax', '1');
            checked.forEach(id => fd.append('ids[]', id));
            fd.append('csrf_token', getCsrfToken());

            fetch('sms_debug.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(d => {
                    if (d.success) {
                        if (typeof showToast === 'function') showToast(d.message, 'success');
                        reloadSmsConsole();
                    } else {
                        if (typeof showToast === 'function') showToast(d.message, 'error');
                    }
                })
                .catch(err => {
                    if (typeof showToast === 'function') showToast('Delete failed: ' + err.message, 'error');
                });
        });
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
                        reloadSmsConsole(1000);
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
        processBatch();
    }

    function sortTable(n, headerEl) {
        const table = headerEl.closest('table');
        if (!table) return;
        const tbody = table.querySelector('tbody');
        const dir = headerEl.getAttribute('data-sort-dir') === 'asc' ? 'desc' : 'asc';
        headerEl.setAttribute('data-sort-dir', dir);
        
        const icons = table.querySelectorAll('th .sort-icon');
        icons.forEach(ico => {
            ico.className = 'fas fa-sort sort-icon ms-1';
            ico.style.color = '#cbd5e1';
        });
        
        const activeIcon = headerEl.querySelector('.sort-icon');
        const rows = Array.from(table.rows).slice(1);
        const sortableRows = [];
        const nonSortableRows = [];
        
        rows.forEach(r => {
            if (r.classList.contains('sms-row')) sortableRows.push(r);
            else nonSortableRows.push(r);
        });

        sortableRows.sort(function(a, b) {
            const x = a.getElementsByTagName("TD")[n];
            const y = b.getElementsByTagName("TD")[n];
            if (!x || !y) return 0;
            
            let xContent = x.innerText.toLowerCase().replace(/[^a-z0-9.]/gi, '');
            let yContent = y.innerText.toLowerCase().replace(/[^a-z0-9.]/gi, '');
            
            if (!isNaN(parseFloat(xContent)) && !isNaN(parseFloat(yContent))) {
                xContent = parseFloat(xContent);
                yContent = parseFloat(yContent);
            }

            if (xContent < yContent) return dir === 'asc' ? -1 : 1;
            if (xContent > yContent) return dir === 'asc' ? 1 : -1;
            return 0;
        });

        sortableRows.forEach(r => tbody.appendChild(r));
        nonSortableRows.forEach(r => tbody.appendChild(r));
        
        if (activeIcon) {
            activeIcon.className = dir === 'asc' ? 'fas fa-sort-up sort-icon ms-1 text-primary' : 'fas fa-sort-down sort-icon ms-1 text-primary';
        }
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
            if (e.target.closest('#btnRunLiveTest, #smsTestBtn')) {
                e.preventDefault();
                runLiveTest(e);
                return;
            }
            if (e.target.closest('#btnRefreshSmsDebug')) {
                e.preventDefault();
                reloadSmsConsole(0);
                return;
            }
            if (e.target.closest('#btnDeleteSelected')) {
                e.preventDefault();
                deleteSelectedSMS();
                return;
            }
            if (e.target.closest('#btnToggleAutoSend')) {
                e.preventDefault();
                sendAction('toggle_auto_send');
                return;
            }
            if (e.target.closest('#btnProcessPending')) {
                e.preventDefault();
                triggerManualProcess();
                return;
            }
            if (e.target.closest('#btnRequeueFailed')) {
                e.preventDefault();
                askConfirm('Re-queue All', 'Are you sure you want to re-queue all failed messages?', function() {
                    sendAction('requeue_all_failed');
                });
                return;
            }
            if (e.target.closest('#btnPurgePending')) {
                e.preventDefault();
                askConfirm('Remove All Pending', 'Are you sure you want to clear all pending messages?', function() {
                    sendAction('remove_all_pending');
                });
                return;
            }
            if (e.target.closest('#btnClearHistory')) {
                e.preventDefault();
                askConfirm('Clear History', 'Are you sure you want to delete all sent and failed logs?', function() {
                    sendAction('clear_history');
                });
                return;
            }

            const th = e.target.closest('.js-sortable-th');
            if (th) {
                const colIndex = parseInt(th.dataset.colIndex, 10);
                sortTable(colIndex, th);
                return;
            }

            const requeueBtn = e.target.closest('.js-requeue-single');
            if (requeueBtn) {
                e.preventDefault();
                sendAction('requeue', requeueBtn.dataset.id);
                return;
            }

            const pageLink = e.target.closest('.js-page-link');
            if (pageLink) {
                e.preventDefault();
                const pageUrl = pageLink.dataset.pageUrl;
                if (typeof loadModule === 'function') loadModule(pageUrl, null, false);
                else window.location.href = pageUrl;
            }
        });

        document.addEventListener('change', function(e) {
            if (e.target.id === 'selectAllSms' || e.target.id === 'selectAllCols') {
                toggleSelectAll(e.target);
            } else if (e.target.classList.contains('sms-row-check') || e.target.classList.contains('sms-checkbox')) {
                updateSelectedCount();
            }
        });

        document.addEventListener('submit', function(e) {
            const liveTestForm = e.target.closest('#smsLiveTestForm');
            if (liveTestForm) {
                e.preventDefault();
                runLiveTest(e);
                return;
            }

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
                            notify(d.message || 'Action successful', 'success');
                            reloadSmsConsole();
                        } else {
                            notify(d.message || 'Action failed', 'error');
                        }
                    })
                    .catch(err => notify('Network error: ' + err.message, 'error'));
                    return;
                }

                sendAction(action, formData.get('id'));
            };

            if (message) askConfirm('Confirm Action', message, submit);
            else submit();
        }, true);
    }

    window.sendAction = sendAction;
    window.runLiveTest = runLiveTest;
    window.sortTable = sortTable;
    window.deleteSelectedSMS = deleteSelectedSMS;
    window.triggerManualProcess = triggerManualProcess;
})();
