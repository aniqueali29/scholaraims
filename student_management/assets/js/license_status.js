/**
 * ScholarAIMS - License Intelligence & Subscription Studio Script
 */

(function() {
    'use strict';

    function getCsrfToken() {
        return window.CSRF_TOKEN || 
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
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                if (typeof showToast === 'function') showToast(data.message || 'License synchronized successfully.', 'success');
                else alert(data.message || 'License synchronized successfully.');
            } else {
                if (typeof showToast === 'function') showToast(data.message || 'License sync failed.', 'error');
                else alert(data.message || 'License sync failed.');
            }
            setTimeout(() => {
                if (typeof loadModule === 'function') loadModule('license_status.php', null, false);
                else window.location.reload();
            }, 600);
        })
        .catch(err => {
            if (typeof showToast === 'function') showToast('Sync error: ' + err.message, 'error');
            else alert('Sync error: ' + err.message);
        })
        .finally(() => {
            if (button) {
                button.disabled = false;
                button.innerHTML = origHtml;
            }
        });
    }

    // Delegated click binding
    if (!window.licenseHandlersBound) {
        window.licenseHandlersBound = true;
        document.addEventListener('click', function(e) {
            const syncBtn = e.target.closest('#btnSyncLicense');
            if (syncBtn) {
                e.preventDefault();
                syncLicense(syncBtn);
            }
        });
    }

    window.syncLicense = syncLicense;
})();
