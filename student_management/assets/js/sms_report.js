/**
 * ScholarAIMS - SMS & Communication Timeline Report Script
 * Handles submitted recipient searches and seamless timeline navigation.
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


    const input = document.getElementById('reportRecipientSearch');
    const suggestions = document.getElementById('reportSearchSuggestions');
    if (input && suggestions) {
        let request;
        function feedback(message) {
            suggestions.textContent = message;
            suggestions.style.display = 'block';
        }
        function search() {
            request?.abort();
            request = new AbortController();
            const { signal } = request;
            const query = input.value.trim();
            const clearBtn = input.parentElement.querySelector('.btn-search-clear');
            if (clearBtn) {
                clearBtn.style.display = query.length > 0 ? 'inline-flex' : 'none';
            }

            if (query.length < 2) {
                feedback('Enter at least two characters.');
                return;
            }

            suggestions.style.display = 'block';
            if (window.SAOperationalLoaders) window.SAOperationalLoaders.showCommunicationLookup(suggestions);
            fetch('../api/global_search.php?q=' + encodeURIComponent(query), { signal })
                    .then(r => r.json())
                    .then(res => {
                        if (signal.aborted || !input.isConnected) return;
                        if (!Array.isArray(res)) throw new Error('Lookup failed');
                        if (window.SAOperationalLoaders) window.SAOperationalLoaders.hide(suggestions);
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
                                                targetUrl = `sms_report.php?user_id=${safeId}`;
                                            }
                                        }
                                    }

                                    if (!targetUrl.startsWith('http') && !targetUrl.includes('sms_report.php') && (type === 'sms' || type === 'sms report')) {
                                        targetUrl = item.url;
                                    }

                                    const avatarIcon = type === 'student' ? 'ti-school' : 'ti-user-star';
                                    const avatarHtml = `<div class="rounded-circle flex-shrink-0 d-flex align-items-center justify-content-center" style="width:42px;height:42px;background:rgba(99,102,241,0.1);color:#6366f1;"><i class="ti ${avatarIcon} fs-5"></i></div>`;

                                    html += `
                                        <button type="button" class="w-100 text-start bg-white border-0 p-3 border-bottom hover-bg-light cursor-pointer d-flex align-items-center gap-3 transition-all js-btn-load-module"
                                             data-module="${esc(targetUrl)}">
                                            ${avatarHtml}
                                            <div class="flex-grow-1 overflow-hidden">
                                                <div class="fw-800 text-slate-800 text-truncate" style="font-size: 0.95rem;">${esc(item.title)}</div>
                                                <div class="text-muted small fw-bold opacity-75" style="word-break: break-all; white-space: normal;">${esc(item.meta || item.subtitle || '')}</div>
                                            </div>
                                            <i class="ti ti-chevron-right ms-2 opacity-25"></i>
                                        </button>
                                    `;
                                }
                            });

                            if (html) {
                                suggestions.innerHTML = html;
                                return;
                            }
                        }
                        feedback('No matching recipients found.');
                    })
                    .catch(() => {
                        if (signal.aborted || !input.isConnected) return;
                        window.SAOperationalLoaders?.hide(suggestions);
                        feedback('Could not load recipients. Try again.');
                    });
        }
        document.getElementById('reportSearchButton')?.addEventListener('click', search);
        input.addEventListener('keydown', event => {
            if (event.key === 'Enter' && !event.isComposing) {
                event.preventDefault();
                search();
            }
        });
        input.addEventListener('input', () => {
            request?.abort();
            window.SAOperationalLoaders?.hide(suggestions);
            suggestions.replaceChildren();
            suggestions.style.display = 'none';
        });
    }
})();
