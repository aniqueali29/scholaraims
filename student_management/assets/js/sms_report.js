/**
 * ScholarAIMS - SMS & Communication Timeline Report Script
 * Handles recipient auto-suggest, debounced searches, and seamless timeline navigation.
 */

(function() {
    'use strict';

    function esc(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    // Auto-search suggestions
    const input = document.getElementById('reportRecipientSearch');
    const suggestions = document.getElementById('reportSearchSuggestions');
    let searchTimer = null;

    if (input && suggestions) {
        input.addEventListener('input', function() {
            const query = this.value.trim();
            clearTimeout(searchTimer);

            const clearBtn = document.querySelector('.btn-search-clear');
            if (clearBtn) {
                clearBtn.style.display = query.length > 0 ? 'inline-flex' : 'none';
            }

            if (query.length < 2) {
                suggestions.style.display = 'none';
                return;
            }

            searchTimer = setTimeout(() => {
                fetch('../api/global_search.php?q=' + encodeURIComponent(query))
                    .then(r => r.json())
                    .then(res => {
                        if (Array.isArray(res) && res.length > 0) {
                            let html = '';
                            res.forEach(item => {
                                const type = (item.type || '').toLowerCase();
                                if (type === 'student' || type === 'staff' || type === 'communication logs' || type === 'sms report' || type === 'sms') {
                                    let targetUrl = item.url;
                                    if (type === 'student' || type === 'staff') {
                                        const safeId = parseInt(item.id, 10);
                                        if (!isNaN(safeId)) {
                                            if (type === 'student') {
                                                targetUrl = `sms_report.php?student_id=${safeId}`;
                                            } else {
                                                const phoneMatch = (item.meta || '').match(/Ph:\s?(\+?\d+)/);
                                                if (phoneMatch) {
                                                    targetUrl = `sms_report.php?phone=${esc(phoneMatch[1])}`;
                                                } else if (item.email) {
                                                    targetUrl = `sms_report.php?email=${encodeURIComponent(item.email)}`;
                                                } else {
                                                    targetUrl = `settings/staff_profile.php?id=${safeId}`;
                                                }
                                            }
                                        }
                                    }

                                    if (!targetUrl.startsWith('http') && !targetUrl.includes('sms_report.php') && (type === 'sms' || type === 'sms report')) {
                                        targetUrl = item.url;
                                    }

                                    const isStudent = (type === 'student' || type === 'communication logs' || type === 'sms report');
                                    const avatarHtml = isStudent
                                        ? `<div class="rounded-circle overflow-hidden flex-shrink-0" style="width:42px;height:42px;border:2px solid #e0e7ff;"><img src="../api/view_attachment.php?file=student_default.png" style="width:100%;height:100%;object-fit:cover;" alt=""></div>`
                                        : `<div class="rounded-circle flex-shrink-0 d-flex align-items-center justify-content-center" style="width:42px;height:42px;background:rgba(99,102,241,0.1);color:#6366f1;"><i class="ti ti-user-star fs-5"></i></div>`;

                                    html += `
                                        <div class="p-3 border-bottom hover-bg-light cursor-pointer d-flex align-items-center gap-3 transition-all js-btn-load-module" 
                                             data-module="${esc(targetUrl)}">
                                            ${avatarHtml}
                                            <div class="flex-grow-1 overflow-hidden">
                                                <div class="fw-800 text-slate-800 text-truncate" style="font-size: 0.95rem;">${esc(item.title)}</div>
                                                <div class="text-muted small fw-bold opacity-75" style="word-break: break-all; white-space: normal;">${esc(item.meta || item.subtitle || '')}</div>
                                            </div>
                                            <i class="ti ti-chevron-right ms-2 opacity-25"></i>
                                        </div>
                                    `;
                                }
                            });

                            if (html) {
                                suggestions.innerHTML = html;
                                suggestions.style.display = 'block';
                            } else {
                                suggestions.style.display = 'none';
                            }
                        } else {
                            suggestions.style.display = 'none';
                        }
                    })
                    .catch(() => {
                        suggestions.style.display = 'none';
                    });
            }, 300);
        });

        // Click outside closes suggestions
        document.addEventListener('mousedown', function(e) {
            if (!e.target.closest('.position-relative')) {
                suggestions.style.display = 'none';
            }
        });

        // Trigger input if prefilled
        if (input.value.trim().length >= 2) {
            input.dispatchEvent(new Event('input'));
        }
    }

    // Delegated Event Handlers
    if (!window.smsReportHandlersBound) {
        window.smsReportHandlersBound = true;

        document.addEventListener('click', function(e) {
            const clearBtn = e.target.closest('.btn-search-clear');
            if (clearBtn && input) {
                input.value = '';
                clearBtn.style.display = 'none';
                if (suggestions) suggestions.style.display = 'none';
                input.focus();
                return;
            }

            const item = e.target.closest('.js-btn-load-module');
            if (item) {
                e.preventDefault();
                const mod = item.dataset.module;
                if (typeof loadModule === 'function') loadModule(mod);
                else window.location.href = mod;
            }
        });
    }
})();
