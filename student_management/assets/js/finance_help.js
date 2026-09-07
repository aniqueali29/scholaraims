/**
 * ScholarAIMS - Finance Help & Training Page Script
 * Interactivity for Quick Jump, Print, Search Filter, and Accordion Toggles
 */

(function () {
    'use strict';

    function initFinanceHelp() {
        const container = document.getElementById('financeHelpContainer');
        if (!container) return;

        // 1. Print Guide Button
        const printButtons = document.querySelectorAll('.js-print-guide');
        printButtons.forEach(btn => {
            btn.onclick = function (e) {
                e.preventDefault();
                // Ensure all accordions are expanded before print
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

        // 3. Quick-Jump Navigation Chips
        const navChips = container.querySelectorAll('.fh-nav-chip');
        navChips.forEach(chip => {
            chip.onclick = function (e) {
                e.preventDefault();
                const targetId = this.getAttribute('data-target');
                if (!targetId) return;

                const targetElem = document.getElementById(targetId);
                if (targetElem) {
                    // Open the accordion if it is inside one
                    const accordionCollapse = targetElem.querySelector('.accordion-collapse');
                    if (accordionCollapse) {
                        const bsCollapse = bootstrap.Collapse.getOrCreateInstance(accordionCollapse, { toggle: false });
                        bsCollapse.show();
                        const btn = targetElem.querySelector('.fh-accordion-button');
                        if (btn) btn.classList.remove('collapsed');
                    }

                    // Smooth scroll to section
                    targetElem.scrollIntoView({ behavior: 'smooth', block: 'start' });

                    // Highlight momentarily
                    targetElem.classList.add('shadow');
                    setTimeout(() => targetElem.classList.remove('shadow'), 1200);
                }
            };
        });

        // 4. Live Keyword Search Filter
        const searchInput = document.getElementById('fhSearchInput');
        if (searchInput) {
            searchInput.oninput = function () {
                const q = this.value.trim().toLowerCase();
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
                                const btn = item.querySelector('.fh-accordion-button');
                                if (btn) btn.classList.remove('collapsed');
                            }
                        }
                    } else {
                        item.style.display = 'none';
                    }
                });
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
