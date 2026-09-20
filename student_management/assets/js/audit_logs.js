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

    if (typeof $ !== 'undefined') {
        $(document).off('.auditLogs');

        $(document).on('click.auditLogs', '#btnRefreshAudit', function(e) {
            e.preventDefault();
            navigate(getCurrentAuditUrl());
        });

        $(document).on('click.auditLogs', '.audit-tab-link[data-tab-url]', function(e) {
            e.preventDefault();
            navigate(this.dataset.tabUrl);
        });

        $(document).on('click.auditLogs', '.audit-page-btn[data-page-url]', function(e) {
            e.preventDefault();
            navigate(this.dataset.pageUrl);
        });

        $(document).on('click.auditLogs', '.btn-audit-reset[data-clear-url]', function(e) {
            e.preventDefault();
            navigate(this.dataset.clearUrl);
        });

        $(document).on('submit.auditLogs', '#auditFilterForm', function(e) {
            e.preventDefault();
            navigate(getCurrentAuditUrl());
        });
    }
})();
