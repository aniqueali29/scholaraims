/**
 * ScholarAIMS - Finance Help & Training Page Script
 * Interactivity for Quick Jump, Search Filter, Role Card Shortcuts, and Accordion Toggles
 */

(function () {
    'use strict';

    function initFinanceHelp() {
        const container = document.getElementById('financeHelpContainer');
        if (!container) return;

        // 1. Safe Print Guide Support (if trigger exists)
        const printButtons = document.querySelectorAll('.js-print-guide');
        printButtons.forEach(btn => {
            btn.onclick = function (e) {
                e.preventDefault();
                expandAllAccordions();
                setTimeout(function () {
                    window.print();
                }, 150);
            };
        });

        // 2. Expand All & Collapse All Controls
        const expandBtn = document.getElementById('fhExpandAll');
        const collapseBtn = document.getElementById('fhCollapseAll');

        if (expandBtn) {
            expandBtn.onclick = function () {
                expandAllAccordions();
            };
        }

        if (collapseBtn) {
            collapseBtn.onclick = function () {
                collapseAllAccordions();
            };
        }

        function expandAllAccordions() {
            const collapses = container.querySelectorAll('.accordion-collapse');
            collapses.forEach(el => {
                const bsCollapse = bootstrap.Collapse.getOrCreateInstance(el, { toggle: false });
                bsCollapse.show();
            });
            const buttons = container.querySelectorAll('.fh-accordion-button');
            buttons.forEach(b => b.classList.remove('collapsed'));
        }

        function collapseAllAccordions() {
            const collapses = container.querySelectorAll('.accordion-collapse');
            collapses.forEach(el => {
                const bsCollapse = bootstrap.Collapse.getOrCreateInstance(el, { toggle: false });
                bsCollapse.hide();
            });
            const buttons = container.querySelectorAll('.fh-accordion-button');
            buttons.forEach(b => b.classList.add('collapsed'));
        }

        function jumpToSection(targetId) {
            if (!targetId) return;
            const targetElem = document.getElementById(targetId);
            if (!targetElem) return;

            // If target is an accordion item, expand it
            const accordionCollapse = targetElem.querySelector('.accordion-collapse');
            if (accordionCollapse) {
                const bsCollapse = bootstrap.Collapse.getOrCreateInstance(accordionCollapse, { toggle: false });
                bsCollapse.show();
                const btn = targetElem.querySelector('.fh-accordion-button');
                if (btn) btn.classList.remove('collapsed');
            }

            // Smooth scroll
            targetElem.scrollIntoView({ behavior: 'smooth', block: 'start' });

            // Highlight momentarily
            targetElem.classList.remove('fh-highlight');
            // Trigger reflow for animation restart
            void targetElem.offsetWidth;
            targetElem.classList.add('fh-highlight');
            setTimeout(() => targetElem.classList.remove('fh-highlight'), 1300);
        }

        // 3. Quick-Jump Navigation Chips
        const navChips = container.querySelectorAll('.fh-nav-chip');
        navChips.forEach(chip => {
            chip.onclick = function (e) {
                e.preventDefault();
                navChips.forEach(c => c.classList.remove('active'));
                this.classList.add('active');

                const targetId = this.getAttribute('data-target');
                jumpToSection(targetId);
            };
        });

        // 4. Role Responsibility Cards Click & Keyboard Navigation
        const roleCards = container.querySelectorAll('.fh-role-card');
        roleCards.forEach(card => {
            function activateRoleCard(e) {
                e.preventDefault();
                const targetId = card.getAttribute('data-target');
                jumpToSection(targetId);
            }

            card.onclick = activateRoleCard;
            card.onkeydown = function (e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    activateRoleCard(e);
                }
            };
        });

        // 5. Banner Guided Tour Button
        const tourBtn = document.getElementById('fhStartTourBtn');
        if (tourBtn) {
            tourBtn.onclick = function (e) {
                e.preventDefault();
                if (window.ScholarFinanceTour && typeof window.ScholarFinanceTour.start === 'function') {
                    window.ScholarFinanceTour.start();
                } else {
                    const evt = new KeyboardEvent('keydown', {
                        key: 'g',
                        code: 'KeyG',
                        altKey: true,
                        bubbles: true,
                        cancelable: true
                    });
                    document.dispatchEvent(evt);
                }
            };
        }

        // 6. Live Keyword Search Filter with Clear Button
        const searchInput = document.getElementById('fhSearchInput');
        const clearBtn = document.getElementById('fhSearchClear');

        function applySearchFilter() {
            if (!searchInput) return;
            const q = searchInput.value.trim().toLowerCase();

            if (clearBtn) {
                if (q !== '') {
                    clearBtn.classList.remove('d-none');
                } else {
                    clearBtn.classList.add('d-none');
                }
            }

            const items = container.querySelectorAll('.fh-accordion-item');
            items.forEach(item => {
                const text = item.textContent.toLowerCase();
                if (q === '' || text.includes(q)) {
                    item.style.display = '';
                    if (q !== '') {
                        // Automatically expand matching items
                        const collapse = item.querySelector('.accordion-collapse');
                        if (collapse) {
                            const bsCollapse = bootstrap.Collapse.getOrCreateInstance(collapse, { toggle: false });
                            bsCollapse.show();
                        }
                        const btn = item.querySelector('.fh-accordion-button');
                        if (btn) btn.classList.remove('collapsed');
                    }
                } else {
                    item.style.display = 'none';
                }
            });
        }

        if (searchInput) {
            searchInput.oninput = applySearchFilter;
        }

        if (clearBtn) {
            clearBtn.onclick = function () {
                if (searchInput) {
                    searchInput.value = '';
                    searchInput.focus();
                    applySearchFilter();
                }
            };
        }
    }

    // Support both immediate DOM load and dynamic SPA loadModule
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initFinanceHelp);
    } else {
        initFinanceHelp();
    }

    // Expose for SPA router module re-entry
    window.initFinanceHelpModule = initFinanceHelp;
})();
