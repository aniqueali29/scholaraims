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

    function getAuditPreviewUrl(docType) {
        const query = getCurrentAuditUrl().split('?')[1] || '';
        const path = window.location.pathname;
        const marker = path.indexOf('/student_management/');
        const appRoot = marker >= 0
            ? path.substring(0, marker)
            : path.replace(/\/audit-logs(?:\/.*)?$/, '');
        const params = new URLSearchParams(query);
        params.set('source', 'audit_logs');
        params.set('doc_type', docType === 'pdf' ? 'pdf' : 'csv');
        return `${appRoot}/student_management/preview.php?${params.toString()}`;
    }

    function displayValue(value) {
        if (value === null || value === undefined || value === '') return 'Not recorded';
        if (typeof value === 'object') return JSON.stringify(value, null, 2);
        return String(value);
    }

    function openDetails(templateId, trigger) {
        const template = document.getElementById(templateId);
        const modal = document.getElementById('auditDetailsModal');
        const body = document.getElementById('auditDetailsBody');
        if (!template || !modal || !body) return;
        let event;
        try {
            event = JSON.parse(template.content.textContent || '{}');
        } catch (_) {
            return;
        }
        const fields = [
            ['Actor', event.actor], ['Email / identifier', event.identifier], ['Role', event.role],
            ['Actor type', event.actor_category], ['Action', event.action], ['Module', event.module],
            ['Outcome', event.outcome], ['Severity', event.severity], ['Target type', event.target_type],
            ['Target ID', event.target_id], ['Target label', event.target_label], ['Summary', event.summary],
            ['Details', event.details], ['Changes', event.changes], ['Metadata', event.metadata],
            ['IP address', event.ip_address], ['User agent', event.user_agent],
            ['Request ID', event.request_id], ['Timestamp', event.created_at]
        ];
        body.replaceChildren();
        for (const [label, value] of fields) {
            const item = document.createElement('div');
            item.className = 'audit-detail-item';
            const term = document.createElement('div');
            term.className = 'audit-detail-label';
            term.textContent = label;
            const content = document.createElement(typeof value === 'object' && value !== null ? 'pre' : 'div');
            content.className = 'audit-detail-value';
            content.textContent = displayValue(value);
            item.append(term, content);
            body.appendChild(item);
        }
        document.getElementById('auditDetailsSubtitle').textContent = `Event #${event.id}`;
        modal.hidden = false;
        modal.dataset.returnFocus = trigger ? 'true' : 'false';
        modal._returnFocus = trigger || null;
        modal.querySelector('.audit-modal-close').focus();
    }

    function closeDetails() {
        const modal = document.getElementById('auditDetailsModal');
        if (!modal || modal.hidden) return;
        modal.hidden = true;
        if (modal._returnFocus) modal._returnFocus.focus();
        modal._returnFocus = null;
    }

    if (typeof $ !== 'undefined') {
        $(document).off('.auditLogs');

        $(document).on('click.auditLogs', '#btnRefreshAudit', function(e) {
            e.preventDefault();
            this.disabled = true;
            this.setAttribute('aria-busy', 'true');
            const icon = this.querySelector('i');
            if (icon) icon.classList.add('fa-spin');
            const label = Array.from(this.childNodes).find(node => node.nodeType === Node.TEXT_NODE);
            if (label) label.textContent = ' Refreshing';
            navigate(getCurrentAuditUrl());
        });

        $(document).on('click.auditLogs', '.audit-export-option[data-doc-type]', function(e) {
            e.preventDefault();
            window.open(getAuditPreviewUrl(this.dataset.docType), '_blank', 'noopener');
        });

        $(document).on('click.auditLogs', '.audit-tab-link[data-tab-url]', function(e) {
            e.preventDefault();
            navigate(this.dataset.tabUrl);
        });

        $(document).on('keydown.auditLogs', '.audit-tab-link[role="tab"]', function(e) {
            const tabs = Array.from(document.querySelectorAll('.audit-tab-link[role="tab"]'));
            const current = tabs.indexOf(this);
            let target = current;
            if (e.key === 'ArrowRight') target = (current + 1) % tabs.length;
            else if (e.key === 'ArrowLeft') target = (current - 1 + tabs.length) % tabs.length;
            else if (e.key === 'Home') target = 0;
            else if (e.key === 'End') target = tabs.length - 1;
            else return;
            e.preventDefault();
            tabs[target].focus();
            tabs[target].click();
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

        $(document).on('click.auditLogs', '.audit-details-btn[data-audit-event]', function() {
            openDetails(this.dataset.auditEvent, this);
        });

        $(document).on('click.auditLogs', '[data-audit-close]', closeDetails);

        $(document).on('keydown.auditLogs', function(e) {
            if (e.key === 'Escape') closeDetails();
        });
    }
})();
