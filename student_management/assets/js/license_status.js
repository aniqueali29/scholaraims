/**
 * ScholarAIMS - License Intelligence Script
 */

(function() {
    'use strict';

    function notify(message, type = 'error') {
        if (typeof window.showToast === 'function') {
            window.showToast(message, type);
        } else if (typeof showToast === 'function') {
            showToast(message, type);
        }
    }

    function getCsrfToken() {
        return window.CSRF_TOKEN || 
               window.currentCsrfToken ||
               document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ||
               document.querySelector('[data-csrf-token]')?.getAttribute('data-csrf-token') ||
               '';
    }

    function syncLicense(button) {
        if (!button) button = document.getElementById('btnSyncLicense');
        if (!button || button.disabled) return;

        const origHtml = button.innerHTML;
        button.disabled = true;
        button.innerHTML = '<span class="spinner-border spinner-border-sm me-2" style="width:14px;height:14px;"></span> Syncing…';

        const body = new URLSearchParams();
        body.set('action', 'sync_license');
        body.set('csrf_token', getCsrfToken());

        fetch('license_status.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
            body: body
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                notify(data.message || 'License synchronized successfully.', 'success');
                const lastVerEl = document.getElementById('lastVerifiedDisplay');
                if (lastVerEl && data.last_verified) {
                    lastVerEl.textContent = data.last_verified;
                }
            } else {
                notify(data.message || 'License sync failed.', 'danger');
            }
            setTimeout(() => {
                if (typeof loadModule === 'function') loadModule('license_status.php', null, false);
                else window.location.reload();
            }, 800);
        })
        .catch(err => {
            notify('Sync error: ' + err.message, 'danger');
        })
        .finally(() => {
            if (button) {
                button.disabled = false;
                button.innerHTML = origHtml;
            }
        });
    }

    // Delegated event bindings
    if (!window.licenseHandlersBound) {
        window.licenseHandlersBound = true;
        
        document.addEventListener('click', function(e) {
            // 1. Sync Button
            const syncBtn = e.target.closest('#btnSyncLicense');
            if (syncBtn) {
                e.preventDefault();
                syncLicense(syncBtn);
                return;
            }

            // 2. Copy Instance ID Button
            const copyBtn = e.target.closest('[data-copy-instance-id]');
            if (copyBtn) {
                e.preventDefault();
                const instanceId = copyBtn.getAttribute('data-copy-instance-id');
                if (instanceId && navigator.clipboard) {
                    navigator.clipboard.writeText(instanceId).then(() => {
                        notify('Instance ID copied: ' + instanceId, 'success');
                        const icon = copyBtn.querySelector('i');
                        if (icon) {
                            icon.className = 'fas fa-check text-success me-1';
                            setTimeout(() => { icon.className = 'fas fa-copy me-1'; }, 2000);
                        }
                    }).catch(() => {
                        notify('Could not copy to clipboard', 'warning');
                    });
                }
            }
        });

        // 3. Details Toggle Label Handler
        document.addEventListener('toggle', function(e) {
            if (e.target && e.target.matches('.lic-details-collapse')) {
                const label = e.target.querySelector('.lic-toggle-label');
                if (label) {
                    label.textContent = e.target.open ? 'Hide' : 'Show';
                }
            }
        }, true);
    }

    window.syncLicense = syncLicense;
})();
