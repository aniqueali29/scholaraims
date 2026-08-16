/**
 * ScholarAIMS System Backups & Disaster Recovery Client Controller
 */

(function() {
    function getCsrfToken() {
        return window.BACKUP_CSRF_TOKEN || $('input[name="csrf_token"]').val() || '';
    }

    function notifyUser(msg, type = 'info') {
        if (typeof window.showToast === 'function') {
            window.showToast(msg, type);
        } else {
            const alertDiv = document.createElement('div');
            const toastType = type === 'success' ? 'success' : ((type === 'danger' || type === 'error') ? 'danger' : 'info');
            alertDiv.className = 'backup-toast backup-toast-' + toastType;
            alertDiv.innerText = msg;
            document.body.appendChild(alertDiv);
            setTimeout(() => { alertDiv.remove(); }, 4000);
        }
    }

    function setBackupProgress(el, pct) {
        if (!el) return;
        const nextPct = Math.max(0, Math.min(100, Math.round(Number(pct) || 0)));
        el.style.width = nextPct + '%';
    }

    function copyChecksum(hash) {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(hash).then(() => {
                notifyUser('SHA-256 Checksum copied to clipboard!', 'success');
            });
        } else {
            const input = document.createElement('input');
            input.value = hash;
            document.body.appendChild(input);
            input.select();
            document.execCommand('copy');
            document.body.removeChild(input);
            notifyUser('SHA-256 Checksum copied to clipboard!', 'success');
        }
    }

    function filterBackupLogs() {
        const query = ($('#logSearchInput').val() || '').toLowerCase().trim();
        ['archives', 'audit'].forEach(tabKey => {
            const pane = document.getElementById('pane-' + tabKey);
            if (!pane) return;
            const rows = Array.from(pane.querySelectorAll('tbody tr'));
            rows.forEach(r => {
                if (r.children.length === 1 && r.children[0].hasAttribute('colspan')) return;
                r.hidden = Boolean(query && !r.innerText.toLowerCase().includes(query));
            });
        });
    }

    function cleanupBackupModalState() {
        if (document.querySelector('.modal.show')) return;
        document.body.classList.remove('modal-open');
        document.body.style.removeProperty('overflow');
        document.body.style.removeProperty('padding-right');
        document.querySelectorAll('.modal-backdrop').forEach(backdrop => backdrop.remove());
    }

    function triggerInstantBackup(btn) {
        const modalEl = document.getElementById('instantBackupProgressModal');
        let bsModal = null;
        if (modalEl) {
            bsModal = new bootstrap.Modal(modalEl, { backdrop: 'static', keyboard: false });
            setBackupProgress(document.getElementById('backup-progress-bar'), 15);
            $('#backup-stage-percent').text('15%');
            $('#backup-stage-label').text('Dumping Database Schema & Records...');
            $('#backup-modal-close-btn').prop('disabled', true);
            bsModal.show();
        } else {
            btn.prop('disabled', true);
            $('#backup-icon').attr('class', 'ti ti-loader icon-spin');
            $('#backup-btn-text').text('Encrypting & Packaging...');
        }

        let currentPct = 15;
        const stageTimer = setInterval(() => {
            if (!modalEl) return;
            if (currentPct < 45) {
                currentPct += 5;
                setBackupProgress(document.getElementById('backup-progress-bar'), currentPct);
                $('#backup-stage-percent').text(currentPct + '%');
                if (currentPct >= 40) {
                    $('#backup-stage-label').text('Compressing & Generating Manifest...');
                }
            } else if (currentPct < 85) {
                currentPct += 4;
                setBackupProgress(document.getElementById('backup-progress-bar'), currentPct);
                $('#backup-stage-percent').text(currentPct + '%');
                if (currentPct >= 70) {
                    $('#backup-stage-label').text('Authenticating HMAC & Encrypting AES-256...');
                }
            }
        }, 150);

        const formData = new FormData();
        formData.append('csrf_token', getCsrfToken());

        fetch('system_backups.php?action=run_backup', {
            method: 'POST',
            body: formData
        })
        .then(r => r.json())
        .then(data => {
            clearInterval(stageTimer);
            btn.prop('disabled', false);
            $('#backup-icon').attr('class', 'ti ti-player-play');
            $('#backup-btn-text').text('Backup Now');

            if (data.success) {
                if (modalEl) {
                    setBackupProgress(document.getElementById('backup-progress-bar'), 100);
                    $('#backup-progress-bar').attr('class', 'progress-bar bg-success');
                    $('#backup-stage-percent').text('100%');
                    $('#backup-stage-label').text('Backup Created & Encrypted Successfully!');
                    $('#backup-main-icon').attr('class', 'ti ti-circle-check-filled fa-2x text-success');
                }
                notifyUser(`Backup created successfully! Archive: ${data.file}`, 'success');
                setTimeout(() => {
                    if (bsModal) bsModal.hide();
                    if (typeof loadModule === 'function') loadModule('system-backups');
                    else window.location.reload();
                }, 1200);
            } else {
                if (modalEl) {
                    setBackupProgress(document.getElementById('backup-progress-bar'), 100);
                    $('#backup-progress-bar').attr('class', 'progress-bar bg-danger');
                    $('#backup-stage-percent').text('Failed');
                    $('#backup-stage-label').text(data.message || 'Backup execution failed.');
                    const closeBtn = $('#backup-modal-close-btn');
                    closeBtn.prop('disabled', false).text('Close').attr('class', 'btn btn-danger rounded-pill px-4');
                }
                notifyUser(data.message || 'Backup execution failed.', 'danger');
            }
        })
        .catch(err => {
            clearInterval(stageTimer);
            btn.prop('disabled', false);
            $('#backup-icon').attr('class', 'ti ti-player-play');
            $('#backup-btn-text').text('Backup Now');
            notifyUser('Backup execution error.', 'danger');
        });
    }

    function confirmDeleteBackup(filename) {
        const doDelete = function() {
            const formData = new FormData();
            formData.append('file', filename);
            formData.append('csrf_token', getCsrfToken());

            fetch('system_backups.php?action=delete_backup', {
                method: 'POST',
                body: formData
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    notifyUser('Backup archive deleted successfully.', 'success');
                    if (typeof loadModule === 'function') loadModule('system-backups');
                    else window.location.reload();
                } else {
                    notifyUser(data.message || 'Failed to delete backup file.', 'danger');
                }
            });
        };

        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm('Delete Backup Archive', `Are you sure you want to permanently delete backup archive "${filename}"?`, doDelete);
        } else if (confirm(`Are you sure you want to permanently delete backup archive "${filename}"?`)) {
            doDelete();
        }
    }

    function confirmRestoreBackup(filename) {
        const doRestore = function(restoreOtp) {
            const modalEl = document.getElementById('restoreProgressModal');
            if (!modalEl) return;
            
            const bsModal = new bootstrap.Modal(modalEl, { backdrop: 'static', keyboard: false });
            
            $('#restore-target-file').text(filename);
            const mainIcon = $('#restore-main-icon');
            const progressBar = document.getElementById('restore-progress-bar');
            const stageLabel = $('#restore-stage-label');
            const stagePercent = $('#restore-stage-percent');
            const closeBtn = $('#restore-modal-close-btn');

            mainIcon.attr('class', 'ti ti-rotate-clockwise icon-spin fa-2x text-primary');
            $('#restore-progress-bar').attr('class', 'progress-bar progress-bar-striped progress-bar-animated bg-primary');
            setBackupProgress(progressBar, 15);
            stageLabel.attr('class', 'fw-bold text-dark small').text('Initializing System Recovery...');
            stagePercent.text('15%');
            closeBtn.prop('disabled', true).text('Processing...');

            const steps = ['archive', 'decrypt', 'db', 'files'];
            steps.forEach(s => {
                $(`#step-icon-${s}`).attr('class', 'ti ti-circle-dashed me-2 fs-5 text-muted');
                $(`#step-text-${s}`).attr('class', 'small text-muted');
            });

            $('#step-icon-archive').attr('class', 'ti ti-circle-dot me-2 fs-5 text-primary icon-spin');
            $('#step-text-archive').attr('class', 'small fw-bold text-dark');

            bsModal.show();

            let currentPct = 15;
            const stageTimer = setInterval(() => {
                if (currentPct < 40) {
                    currentPct += 5;
                    setBackupProgress(progressBar, currentPct);
                    stagePercent.text(currentPct + '%');
                    if (currentPct >= 35) {
                        stageLabel.text('Checking local storage & Google Drive mirror...');
                        $('#step-icon-archive').attr('class', 'ti ti-circle-check-filled me-2 fs-5 text-success');
                        $('#step-text-archive').attr('class', 'small text-success fw-semibold');
                        $('#step-icon-decrypt').attr('class', 'ti ti-circle-dot me-2 fs-5 text-primary icon-spin');
                        $('#step-text-decrypt').attr('class', 'small fw-bold text-dark');
                    }
                } else if (currentPct < 75) {
                    currentPct += 3;
                    setBackupProgress(progressBar, currentPct);
                    stagePercent.text(currentPct + '%');
                    if (currentPct >= 60) {
                        stageLabel.text('Decrypting AES-256 HMAC container...');
                        $('#step-icon-decrypt').attr('class', 'ti ti-circle-check-filled me-2 fs-5 text-success');
                        $('#step-text-decrypt').attr('class', 'small text-success fw-semibold');
                        $('#step-icon-db').attr('class', 'ti ti-circle-dot me-2 fs-5 text-primary icon-spin');
                        $('#step-text-db').attr('class', 'small fw-bold text-dark');
                    }
                } else if (currentPct < 90) {
                    currentPct += 1;
                    setBackupProgress(progressBar, currentPct);
                    stagePercent.text(currentPct + '%');
                    if (currentPct >= 80) {
                        stageLabel.text('Restoring database tables & system state...');
                    }
                }
            }, 150);

            const formData = new FormData();
            formData.append('file', filename);
            formData.append('restore_otp', restoreOtp);
            formData.append('csrf_token', getCsrfToken());

            fetch('system_backups.php?action=restore_backup', {
                method: 'POST',
                body: formData
            })
            .then(r => r.json())
            .then(data => {
                clearInterval(stageTimer);
                if (data.success) {
                    setBackupProgress(progressBar, 100);
                    $('#restore-progress-bar').attr('class', 'progress-bar bg-success');
                    stagePercent.text('100%');
                    stageLabel.attr('class', 'fw-bold text-success small').text('System & Database Restored Successfully!');
                    mainIcon.attr('class', 'ti ti-circle-check-filled fa-2x text-success');

                    steps.forEach(s => {
                        $(`#step-icon-${s}`).attr('class', 'ti ti-circle-check-filled me-2 fs-5 text-success');
                        $(`#step-text-${s}`).attr('class', 'small text-success fw-semibold');
                    });

                    notifyUser('System & Database restored successfully!', 'success');
                    setTimeout(() => { location.reload(); }, 1400);
                } else {
                    setBackupProgress(progressBar, 100);
                    $('#restore-progress-bar').attr('class', 'progress-bar bg-danger');
                    stagePercent.text('Failed');
                    stageLabel.attr('class', 'fw-bold text-danger small').text(data.message || 'System restore failed.');
                    mainIcon.attr('class', 'ti ti-circle-x-filled fa-2x text-danger');

                    closeBtn.prop('disabled', false).text('Close').attr('class', 'btn btn-danger rounded-pill px-4');
                    notifyUser(data.message || 'Restore failed.', 'danger');
                }
            })
            .catch(err => {
                clearInterval(stageTimer);
                setBackupProgress(progressBar, 100);
                $('#restore-progress-bar').attr('class', 'progress-bar bg-danger');
                stagePercent.text('Error');
                stageLabel.attr('class', 'fw-bold text-danger small').text('Network error during system restore.');
                mainIcon.attr('class', 'ti ti-circle-x-filled fa-2x text-danger');

                closeBtn.prop('disabled', false).text('Close').attr('class', 'btn btn-danger rounded-pill px-4');
            });
        };

        const requestOtpThenRestore = function() {
            const formData = new FormData();
            formData.append('file', filename);
            formData.append('csrf_token', getCsrfToken());

            fetch('system_backups.php?action=send_restore_otp', {
                method: 'POST',
                body: formData
            })
            .then(r => r.json())
            .then(data => {
                if (!data.success) {
                    notifyUser(data.message || 'Unable to send restore OTP.', 'danger');
                    return;
                }

                const helper = data.debug_otp ? `\n\nDevelopment OTP: ${data.debug_otp}` : '';
                const otp = prompt((data.message || 'Restore OTP sent to your account email.') + helper + '\n\nEnter the 6-digit restore OTP to continue:');
                if (!otp) return;

                doRestore(String(otp).trim());
            })
            .catch(() => {
                notifyUser('Unable to request restore OTP.', 'danger');
            });
        };

        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm('Restore System Snapshot', `Warning: Restoring "${filename}" will overwrite current database records and uploads with this backup snapshot. Continue?`, requestOtpThenRestore);
        } else if (confirm(`Restore system snapshot from "${filename}"?`)) {
            requestOtpThenRestore();
        }
    }

    // Modal Cleanup Listener
    $('#smartSchedulerInfoModal, #gdriveApiModal, #instantBackupProgressModal, #restoreProgressModal').on('hidden.bs.modal', cleanupBackupModalState);

    // Event Delegations
    $(document).off('click', '.js-open-cron-modal').on('click', '.js-open-cron-modal', function() {
        const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('smartSchedulerInfoModal'));
        modal.show();
    });

    $(document).off('click', '.js-trigger-backup').on('click', '.js-trigger-backup', function() {
        triggerInstantBackup($(this));
    });

    $(document).off('click', '.js-open-api-config').on('click', '.js-open-api-config', function() {
        const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('gdriveApiModal'));
        modal.show();
    });

    $(document).off('click', '.js-refresh-backups').on('click', '.js-refresh-backups', function() {
        if (typeof loadModule === 'function') loadModule('system-backups');
        else window.location.reload();
    });

    $(document).off('click', '.js-copy-checksum').on('click', '.js-copy-checksum', function() {
        copyChecksum($(this).data('checksum'));
    });

    $(document).off('click', '.js-restore-backup').on('click', '.js-restore-backup', function() {
        confirmRestoreBackup($(this).data('file'));
    });

    $(document).off('click', '.js-delete-backup').on('click', '.js-delete-backup', function() {
        confirmDeleteBackup($(this).data('file'));
    });

    $(document).off('input', '.js-filter-backup-logs').on('input', '.js-filter-backup-logs', filterBackupLogs);

    $(document).off('submit', '.js-confirm-disconnect-gdrive').on('submit', '.js-confirm-disconnect-gdrive', function(e) {
        if (!confirm('Disconnect Google Drive?')) e.preventDefault();
    });
})();
