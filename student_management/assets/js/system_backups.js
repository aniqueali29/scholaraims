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

    function loadBackupPage(url = 'system-backups') {
        if (typeof window.loadModule === 'function') {
            window.loadModule(url.replace(/^system-backups(?=\?|$)/, 'system_backups.php'));
            return;
        }
        window.location.href = url;
    }

    function setBackupProgress(el, pct) {
        if (!el) return;
        const nextPct = Math.max(0, Math.min(100, Math.round(Number(pct) || 0)));
        el.style.width = nextPct + '%';
    }

    function copyText(value, successMessage) {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(value).then(() => {
                notifyUser(successMessage, 'success');
            });
        } else {
            const input = document.createElement('input');
            input.value = value;
            document.body.appendChild(input);
            input.select();
            document.execCommand('copy');
            document.body.removeChild(input);
            notifyUser(successMessage, 'success');
        }
    }

    function copyChecksum(hash) {
        copyText(hash, 'SHA-256 Checksum copied to clipboard!');
    }

    function submitBackupSearch(refresh = false) {
        const query = ($('#logSearchInput').val() || '').trim();
        const activeTab = document.querySelector('#tab-audit.active')
            ? 'audit'
            : 'archives';
        const input = document.getElementById('logSearchInput');
        const params = new URLSearchParams({ tab: activeTab, per_page: input.dataset.limit });
        if (refresh && input.defaultValue === query) {
            const cursor = activeTab === 'audit' ? 'audit' : 'archive';
            if (Number(input.dataset[cursor])) params.set(cursor + '_last_id', input.dataset[cursor]);
        }
        if (query) {
            params.set('search', query);
        }
        loadBackupPage('system-backups?' + params.toString());
    }

    function cleanupBackupModalState() {
        if (document.querySelector('.modal.show')) return;
        document.body.classList.remove('modal-open');
        document.body.style.removeProperty('overflow');
        document.body.style.removeProperty('padding-right');
        document.querySelectorAll('.modal-backdrop').forEach(backdrop => backdrop.remove());
    }

    function initBackupToolsMenuPortal() {
        const dropdown = document.querySelector('.backup-tools-dropdown');
        const toggle = dropdown?.querySelector('[data-bs-toggle="dropdown"]');
        const menu = dropdown?.querySelector('.backup-tools-menu');
        if (!dropdown || !toggle || !menu || dropdown.dataset.portalReady === '1') return;

        dropdown.dataset.portalReady = '1';
        const restoreMenu = () => {
            menu.classList.remove('backup-tools-menu-portal');
            menu.removeAttribute('style');
            dropdown.appendChild(menu);
        };

        dropdown.addEventListener('shown.bs.dropdown', () => {
            const rect = toggle.getBoundingClientRect();
            document.body.appendChild(menu);
            menu.classList.add('backup-tools-menu-portal');
            const width = Math.min(Math.max(menu.scrollWidth, 190), window.innerWidth - 24);
            const left = Math.min(Math.max(12, rect.left), window.innerWidth - width - 12);
            const top = rect.bottom + 6;
            Object.assign(menu.style, {
                display: 'block',
                width: width + 'px',
                zIndex: '2050'
            });
            menu.style.setProperty('left', left + 'px', 'important');
            menu.style.setProperty('top', top + 'px', 'important');
        });
        dropdown.addEventListener('hidden.bs.dropdown', restoreMenu);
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
            $('#backup-btn-text').text('Back up now');

            if (data.success) {
                if (modalEl) {
                    setBackupProgress(document.getElementById('backup-progress-bar'), 100);
                    $('#backup-progress-bar').attr('class', 'progress-bar bg-success');
                    $('#backup-stage-percent').text('100%');
                    $('#backup-stage-label').text('Backup Created & Encrypted Successfully!');
                    $('#backup-main-icon').attr('class', 'ti ti-circle-check-filled fs-2 text-success');
                }
                notifyUser(`Backup created successfully! Archive: ${data.file}`, 'success');
                setTimeout(() => {
                    if (bsModal) bsModal.hide();
                    loadBackupPage('system-backups');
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
            $('#backup-btn-text').text('Back up now');
            notifyUser('Backup execution error.', 'danger');
        });
    }

    const deletingBackups = new Set();

    function confirmDeleteBackup(filename, actionButton) {
        const doDelete = function() {
            if (deletingBackups.has(filename)) {
                return;
            }

            deletingBackups.add(filename);
            const row = actionButton && actionButton.closest('tr');
            if (actionButton) {
                actionButton.prop('disabled', true).attr('aria-busy', 'true');
            }
            if (row && row.length) {
                row.addClass('opacity-50').attr('aria-busy', 'true');
            }
            notifyUser('Deleting backup archive. This can take a moment while the cloud copy is removed.', 'info');

            const formData = new FormData();
            formData.append('file', filename);
            formData.append('csrf_token', getCsrfToken());

            fetch('system_backups.php?action=delete_backup', {
                method: 'POST',
                body: formData
            })
            .then(async r => {
                const data = await r.json().catch(() => ({}));
                if (!r.ok && !data.message) {
                    data.message = 'Backup deletion could not be completed.';
                }
                return data;
            })
            .then(data => {
                if (data.success) {
                    notifyUser('Backup archive deleted successfully.', 'success');
                    loadBackupPage('system-backups');
                } else {
                    notifyUser(data.message || 'Failed to delete backup file.', data.in_progress ? 'info' : 'danger');
                }
            })
            .catch(() => {
                notifyUser('Backup deletion request failed. Please try again.', 'danger');
            })
            .finally(() => {
                deletingBackups.delete(filename);
                if (actionButton) {
                    actionButton.prop('disabled', false).removeAttr('aria-busy');
                }
                if (row && row.length) {
                    row.removeClass('opacity-50').removeAttr('aria-busy');
                }
            });
        };

        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm('Delete Backup Archive', `Are you sure you want to permanently delete backup archive "${filename}"?`, doDelete);
        } else {
            notifyUser('Confirmation dialog is unavailable. Please refresh and try again.', 'danger');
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

            mainIcon.attr('class', 'ti ti-rotate-clockwise icon-spin fs-2 text-primary');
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
                    mainIcon.attr('class', 'ti ti-circle-check-filled fs-2 text-success');

                    steps.forEach(s => {
                        $(`#step-icon-${s}`).attr('class', 'ti ti-circle-check-filled me-2 fs-5 text-success');
                        $(`#step-text-${s}`).attr('class', 'small text-success fw-semibold');
                    });

                    notifyUser('System & Database restored successfully!', 'success');
                    setTimeout(() => { loadBackupPage('system-backups?tab=audit'); }, 1400);
                } else {
                    setBackupProgress(progressBar, 100);
                    $('#restore-progress-bar').attr('class', 'progress-bar bg-danger');
                    stagePercent.text('Failed');
                    stageLabel.attr('class', 'fw-bold text-danger small').text(data.message || 'System restore failed.');
                    mainIcon.attr('class', 'ti ti-circle-x-filled fs-2 text-danger');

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
                mainIcon.attr('class', 'ti ti-circle-x-filled fs-2 text-danger');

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

                if (typeof window.smartPrompt !== 'function') {
                    notifyUser('Restore OTP dialog is unavailable. Please refresh and try again.', 'danger');
                    return;
                }

                window.smartPrompt(
                    'Restore OTP Required',
                    (data.message || 'Restore OTP sent to your account email.') + ' Enter the 6-digit restore OTP to continue.',
                    '',
                    function(otp) {
                        const cleanOtp = String(otp || '').trim();
                        if (!/^\d{6}$/.test(cleanOtp)) {
                            notifyUser('Please enter a valid 6-digit restore OTP.', 'warning');
                            return;
                        }
                        doRestore(cleanOtp);
                    }
                );
            })
            .catch(() => {
                notifyUser('Unable to request restore OTP.', 'danger');
            });
        };

        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm('Restore System Snapshot', `Warning: Restoring "${filename}" will overwrite current database records and uploads with this backup snapshot. Continue?`, requestOtpThenRestore);
        } else {
            notifyUser('Confirmation dialog is unavailable. Please refresh and try again.', 'danger');
        }
    }

    function uploadBackupArchive(file) {
        if (!file) return;
        if (!/\.slbackup$/i.test(file.name || '')) {
            notifyUser('Please choose an encrypted .slbackup backup archive.', 'warning');
            return;
        }

        const formData = new FormData();
        formData.append('backup_archive', file);
        formData.append('csrf_token', getCsrfToken());

        notifyUser('Uploading backup archive...', 'info');
        fetch('system_backups.php?action=upload_backup_archive', {
            method: 'POST',
            body: formData
        })
        .then(r => r.json())
        .then(data => {
            if (!data.success) {
                notifyUser(data.message || 'Backup archive upload failed.', 'danger');
                return;
            }
            notifyUser(data.message || 'Backup archive uploaded.', 'success');
            confirmRestoreBackup(data.file);
        })
        .catch(() => {
            notifyUser('Backup archive upload failed.', 'danger');
        });
    }

    initBackupToolsMenuPortal();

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

    $(document).off('click', '.js-upload-backup-trigger').on('click', '.js-upload-backup-trigger', function() {
        $('.js-upload-backup-input').trigger('click');
    });

    $(document).off('change', '.js-upload-backup-input').on('change', '.js-upload-backup-input', function() {
        uploadBackupArchive(this.files && this.files[0]);
        this.value = '';
    });

    $(document).off('click', '.js-open-api-config').on('click', '.js-open-api-config', function() {
        const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('gdriveApiModal'));
        modal.show();
    });

    $(document).off('submit', '#backupScheduleForm').on('submit', '#backupScheduleForm', async function(event) {
        event.preventDefault();
        const button = this.querySelector('button[type="submit"]');
        if (button.disabled) return;
        button.disabled = true;
        try {
            const response = await fetch(this.action + '&format=json', { method: 'POST', body: new FormData(this) });
            const result = await response.json();
            if (!this.isConnected) return;
            if (!response.ok || !result.success) {
                notifyUser(result.message || 'Could not save the schedule.', 'error');
                return;
            }
            notifyUser(result.message, 'success');
            submitBackupSearch(true);
        } catch {
            notifyUser('Could not confirm the schedule. Refresh to check the saved settings.', 'error');
        } finally {
            button.disabled = false;
        }
    });

    $(document).off('click', '.js-refresh-backups').on('click', '.js-refresh-backups', function() {
        submitBackupSearch(true);
    });

    $(document).off('click', '.js-search-backups').on('click', '.js-search-backups', () => submitBackupSearch());
    $(document).off('input.backups', '#logSearchInput').on('input.backups', '#logSearchInput', function() {
        if (!this.value && this.defaultValue) submitBackupSearch();
    });

    $(document).off('click', '.js-backup-page').on('click', '.js-backup-page', function() {
        loadBackupPage($(this).data('backup-url') || 'system-backups');
    });

    $(document).off('click', '.js-copy-checksum').on('click', '.js-copy-checksum', function() {
        copyChecksum($(this).data('checksum'));
    });

    $(document).off('click', '.js-copy-oauth-uri').on('click', '.js-copy-oauth-uri', function() {
        copyText($(this).data('uri'), 'Google redirect URI copied.');
    });

    $(document).off('click', '.js-restore-backup').on('click', '.js-restore-backup', function() {
        confirmRestoreBackup($(this).data('file'));
    });

    $(document).off('click', '.js-delete-backup').on('click', '.js-delete-backup', function() {
        confirmDeleteBackup($(this).data('file'), $(this));
    });

    $(document).off('keydown', '.js-filter-backup-logs').on('keydown', '.js-filter-backup-logs', function(event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            submitBackupSearch();
        }
    });

    $(document).off('submit', '.js-confirm-disconnect-gdrive').on('submit', '.js-confirm-disconnect-gdrive', function(e) {
        const form = this;
        const button = form.querySelector('button[type="submit"]');
        e.preventDefault();
        e.stopImmediatePropagation();

        if (!form.dataset.confirming) {
            form.dataset.confirming = '1';
            if (button) {
                button.dataset.originalText = button.innerHTML;
                button.classList.remove('btn-light');
                button.classList.add('btn-danger');
                button.innerHTML = 'Confirm';
            }
            notifyUser('Click Confirm to disconnect Google Drive.', 'warning');
            setTimeout(() => {
                if (form.dataset.confirming === '1') {
                    delete form.dataset.confirming;
                    if (button) {
                        button.classList.add('btn-light');
                        button.classList.remove('btn-danger');
                        button.innerHTML = button.dataset.originalText || 'Disconnect';
                    }
                }
            }, 5000);
            return;
        }

        if (button) button.disabled = true;
        const actionUrl = form.getAttribute('action') || 'system_backups.php?action=disconnect_gdrive';
        const ajaxUrl = actionUrl + (actionUrl.indexOf('?') === -1 ? '?ajax=1' : '&ajax=1');
        fetch(ajaxUrl, {
            method: 'POST',
            body: new FormData(form)
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                notifyUser(data.message || 'Google Drive disconnected.', 'success');
                loadBackupPage('system-backups');
                return;
            }
            notifyUser(data.message || 'Unable to disconnect Google Drive.', 'danger');
            if (button) button.disabled = false;
        })
        .catch(() => {
            notifyUser('Unable to disconnect Google Drive.', 'danger');
            if (button) button.disabled = false;
        });
    });
})();
