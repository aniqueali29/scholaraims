/**
 * ScholarAIMS - Unified Audit Logs & Security Trails Client Script
 */

(function() {
    'use strict';

    function navigate(url) {
        if (typeof loadModule === 'function') {
            loadModule(url, null, false);
        } else {
            window.location.href = url;
        }
    }

    function getCurrentAuditUrl() {
        const form = document.getElementById('auditFilterForm');
        if (!form) return 'audit_logs.php';

        const formData = new FormData(form);
        const params = new URLSearchParams();
        for (let [key, val] of formData.entries()) {
            if (val && String(val).trim() !== '') {
                params.set(key, String(val).trim());
            }
        }

        return 'audit_logs.php' + (params.toString() ? '?' + params.toString() : '');
    }

    if (!window.auditLogsHandlersBound) {
        window.auditLogsHandlersBound = true;

        document.addEventListener('click', function(e) {
            const refreshBtn = e.target.closest('#btnRefreshAudit');
            if (refreshBtn) {
                e.preventDefault();
                navigate(getCurrentAuditUrl());
                return;
            }

            const tabBtn = e.target.closest('.audit-tab-link[data-tab-url]');
            if (tabBtn) {
                e.preventDefault();
                navigate(tabBtn.dataset.tabUrl);
                return;
            }

            const pageLink = e.target.closest('.audit-page-btn[data-page-url]');
            if (pageLink) {
                e.preventDefault();
                navigate(pageLink.dataset.pageUrl);
                return;
            }

            const clearBtn = e.target.closest('.btn-audit-reset[data-clear-url]');
            if (clearBtn) {
                e.preventDefault();
                navigate(clearBtn.dataset.clearUrl);
            }
        });

        document.addEventListener('submit', function(e) {
            const form = e.target.closest('#auditFilterForm');
            if (form) {
                e.preventDefault();
                navigate(getCurrentAuditUrl());
            }
        });
    }
})();
