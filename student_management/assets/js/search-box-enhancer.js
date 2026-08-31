/**
 * ScholarAIMS - Universal Search Box Enhancer Engine
 * Provides unified behavior across ALL search boxes in the system:
 * 1. Immediate search execution on 'Enter' key.
 * 2. Dynamic inline clear (×) icon inside every search box.
 * 3. Instant result resetting on clear icon click.
 */
(() => {
    'use strict';

    function initSearchBox(input) {
        if (!input || input.dataset.searchEnhanced === 'true') return;
        if (input.dataset.searchEnhancer === 'false') return;
        if (input.type === 'hidden' || input.type === 'password') return;
        if (input.id === 'globalSearchInput' || input.closest('.search-modal') || input.closest('.search-modal-overlay')) return;
        input.dataset.searchEnhanced = 'true';

        // Ensure parent wrapper is relative
        let wrapper = input.parentElement;
        if (!wrapper) return;

        const wrapperClasses = wrapper.classList;
        if (!wrapperClasses.contains('pro-search-box') && 
            !wrapperClasses.contains('search-box') && 
            !wrapperClasses.contains('search-input-wrapper') &&
            !wrapperClasses.contains('search-container') &&
            !wrapperClasses.contains('table-search-box')) {
            
            // Check if wrapper is already position relative
            const compStyle = window.getComputedStyle(wrapper);
            if (compStyle.position === 'static') {
                wrapper.style.position = 'relative';
                wrapper.style.display = 'inline-flex';
                wrapper.style.alignItems = 'center';
            }
        }

        // Add class to ensure right padding
        input.classList.add('search-input-clearable');

        // Check or create Clear (×) button
        let clearBtn = wrapper.querySelector('.btn-search-clear');
        const svgCross = '<svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="display:block;pointer-events:none;"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>';

        if (!clearBtn) {
            clearBtn = document.createElement('button');
            clearBtn.type = 'button';
            clearBtn.className = 'btn-search-clear';
            clearBtn.setAttribute('aria-label', 'Clear search');
            clearBtn.setAttribute('tabindex', '-1');
            clearBtn.innerHTML = svgCross;
            input.after(clearBtn);
        } else {
            clearBtn.innerHTML = svgCross;
        }

        // Apply fallback inline CSS to guarantee flawless layout in all contexts
        clearBtn.style.position = 'absolute';
        clearBtn.style.right = '10px';
        clearBtn.style.top = '50%';
        clearBtn.style.transform = 'translateY(-50%)';
        clearBtn.style.width = '20px';
        clearBtn.style.height = '20px';
        clearBtn.style.padding = '0';
        clearBtn.style.margin = '0';
        clearBtn.style.border = 'none';
        clearBtn.style.outline = 'none';
        clearBtn.style.background = '#e2e8f0';
        clearBtn.style.color = '#64748b';
        clearBtn.style.borderRadius = '50%';
        clearBtn.style.cursor = 'pointer';
        clearBtn.style.zIndex = '20';
        clearBtn.style.alignItems = 'center';
        clearBtn.style.justifyContent = 'center';

        clearBtn.onmouseenter = () => {
            clearBtn.style.background = '#fee2e2';
            clearBtn.style.color = '#ef4444';
            clearBtn.style.transform = 'translateY(-50%) scale(1.15)';
        };
        clearBtn.onmouseleave = () => {
            clearBtn.style.background = '#e2e8f0';
            clearBtn.style.color = '#64748b';
            clearBtn.style.transform = 'translateY(-50%) scale(1)';
        };

        const updateClearState = () => {
            const hasVal = Boolean(input.value && input.value.trim().length > 0);
            if (hasVal) {
                clearBtn.style.setProperty('display', 'inline-flex', 'important');
                clearBtn.classList.add('is-visible');
            } else {
                clearBtn.style.setProperty('display', 'none', 'important');
                clearBtn.classList.remove('is-visible');
            }
        };

        // Initial sync
        updateClearState();

        // Listen for input changes to toggle clear button
        input.addEventListener('input', updateClearState);
        input.addEventListener('change', updateClearState);
        input.addEventListener('keyup', (e) => {
            updateClearState();
            if (e.key === 'Enter') {
                e.preventDefault();
                triggerSearchExecution(input);
            }
        });

        input.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && input.value.trim().length > 0) {
                e.preventDefault();
                input.value = '';
                updateClearState();
                input.dispatchEvent(new Event('input', { bubbles: true }));
                input.dispatchEvent(new Event('change', { bubbles: true }));
                triggerSearchReset(input);
                return;
            }
            if (e.key === 'Enter') {
                // Prevent full page reload if inside a generic form
                const form = input.closest('form');
                if (form && !form.dataset.nativeSubmit) {
                    e.preventDefault();
                }
                triggerSearchExecution(input);
            }
        });

        // Clear button click handler
        clearBtn.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();

            input.value = '';
            updateClearState();
            input.focus();

            // Dispatch standard input/change events
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));

            // Trigger reset search
            triggerSearchReset(input);
        });
    }

    function triggerSearchExecution(input) {
        if (!input) return;
        const val = input.value.trim();

        // 1. Check if input has explicit onenter / onsearch callback or data attributes
        if (typeof input.dataset.onSearch === 'string' && typeof window[input.dataset.onSearch] === 'function') {
            window[input.dataset.onSearch](val);
            return;
        }

        // 2. Check for form submission
        const form = input.closest('form');
        if (form && form.id === 'filterForm') {
            if (typeof $ !== 'undefined') {
                $(form).trigger('submit');
            } else {
                form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
            }
            return;
        }

        // 3. Check for common module-specific search runner functions
        const id = input.id;
        if (id === 'staffSearchInput' && typeof window.loadStaffList === 'function') {
            window.loadStaffList(1);
            return;
        }
        if (id === 'liveSearch' && typeof window.fetchStudents === 'function') {
            window.fetchStudents(1);
            return;
        }
        if (id === 'searchInput' || id === 'homeworkSearchInput') {
            if (typeof window.loadHomeworkList === 'function') {
                window.loadHomeworkList(1);
                return;
            }
            if (typeof window.loadOnlineClasses === 'function') {
                window.loadOnlineClasses(1);
                return;
            }
            if (typeof window.loadQuizzes === 'function') {
                window.loadQuizzes(1);
                return;
            }
        }
        if (id === 'invoiceSearchInput' && typeof window.filterInvoices === 'function') {
            window.filterInvoices();
            return;
        }
        if (id === 'subSearchInput' && typeof window.filterSubmissions === 'function') {
            window.filterSubmissions();
            return;
        }
        if (id === 'quizStudentSearch' && typeof window.filterQuizResults === 'function') {
            window.filterQuizResults();
            return;
        }
        if (id === 'logSearchInput' || id === 'record-search' || id === 'g-table-search') {
            if (typeof window.triggerGlobalAttendanceFilter === 'function') {
                window.triggerGlobalAttendanceFilter();
                return;
            }
        }

        // 4. Trigger simulated enter keyup for jQuery listeners
        if (typeof $ !== 'undefined') {
            const e = $.Event('keyup', { key: 'Enter', keyCode: 13, which: 13 });
            $(input).trigger(e);
        }
    }

    function triggerSearchReset(input) {
        if (!input) return;

        // 1. Check for form reset or submit
        const form = input.closest('form');
        if (form && form.id === 'filterForm') {
            if (typeof $ !== 'undefined') {
                $(form).trigger('submit');
            } else {
                form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
            }
            return;
        }

        // 2. Execute module specific reset handlers if available
        const id = input.id;

        if (typeof window.filterHomeworkList === 'function') {
            window.filterHomeworkList();
        }
        if (typeof window.filterQuizList === 'function') {
            window.filterQuizList();
        }
        if (typeof window.filterOnlineClassesList === 'function') {
            window.filterOnlineClassesList();
        }
        if (typeof window.filterSubmissions === 'function') {
            window.filterSubmissions();
        }
        if (typeof window.filterQuizResults === 'function') {
            window.filterQuizResults();
        }

        if (id === 'staffSearchInput' && typeof window.loadStaffList === 'function') {
            window.loadStaffList(1, undefined, undefined, '');
            return;
        }

        if (id === 'liveSearch') {
            if (typeof window.filterStudents === 'function') {
                window.filterStudents(1);
                return;
            }
            if (typeof window.fetchStudents === 'function') {
                window.fetchStudents(1);
                return;
            }
        }

        if (id === 'searchInput' || id === 'homeworkSearchInput') {
            if (document.querySelector('.homework-item') || document.querySelector('#homeworkTable')) {
                if (typeof window.filterHomeworkList === 'function') {
                    window.filterHomeworkList();
                }
            } else if (typeof window.loadOnlineClasses === 'function' && document.querySelector('#onlineClassesTable, .online-classes-card')) {
                window.loadOnlineClasses(1);
                return;
            } else if (typeof window.loadQuizzes === 'function' && document.querySelector('#quizzesTable, .quiz-item')) {
                window.loadQuizzes(1);
                return;
            }
        }

        if ((id === 'invoiceSearch' || id === 'invoiceSearchInput') && typeof window.filterInvoices === 'function') {
            window.filterInvoices();
            return;
        }

        if (id === 'subjectSearchInput' && typeof window.loadSubjects === 'function') {
            window.loadSubjects();
            return;
        }

        if (id === 'logSearchInput' || id === 'record-search' || id === 'g-table-search') {
            if (typeof window.triggerGlobalAttendanceFilter === 'function') {
                window.triggerGlobalAttendanceFilter();
                return;
            }
        }

        if (id === 'tableSearch' && typeof window.filterTable === 'function') {
            window.filterTable();
            return;
        }

        // 3. Fallback client-side DOM rows restoration
        document.querySelectorAll('.homework-item').forEach(el => el.style.display = '');
        const noHw = document.getElementById('noHomeworkSearchMatch');
        if (noHw) noHw.style.display = 'none';

        document.querySelectorAll('.quiz-item').forEach(el => {
            el.classList.remove('is-search-hidden');
            el.style.display = '';
        });
        const noQz = document.getElementById('noQuizSearchMatch');
        if (noQz) noQz.style.display = 'none';

        document.querySelectorAll('.online-class-item').forEach(el => {
            el.classList.remove('is-search-hidden');
            el.style.display = '';
        });
        const noOc = document.getElementById('noOnlineClassesSearchMatch');
        if (noOc) noOc.style.display = 'none';

        document.querySelectorAll('.student-item, .student-row-item').forEach(el => el.style.display = 'flex');
        const noStud = document.getElementById('noStudentMatch');
        if (noStud) noStud.style.display = 'none';
        const noIdStud = document.getElementById('noStudentSearchMatch');
        if (noIdStud) noIdStud.style.display = 'none';

        document.querySelectorAll('.submission-row').forEach(el => el.style.display = '');
        const noSub = document.getElementById('noSubmissionMatch');
        if (noSub) noSub.style.display = 'none';

        document.querySelectorAll('.result-item').forEach(el => el.style.display = '');
        const noRes = document.getElementById('noQuizResultsMatch');
        if (noRes) noRes.style.display = 'none';

        document.querySelectorAll('#perfTable tbody tr').forEach(el => el.style.display = '');
        document.querySelectorAll('#attendanceHistoryTable tbody tr, #globalAttendanceTable tbody tr').forEach(el => el.style.display = '');

        // 4. Trigger standard input + change + keyup events
        if (typeof $ !== 'undefined') {
            $(input).trigger('input').trigger('change').trigger($.Event('keyup', { key: 'Enter', keyCode: 13, which: 13 }));
        }
    }

    /**
     * Scans and enhances all matching search boxes in the given container
     */
    function enhanceAllSearchBoxes(root = document) {
        if (!root || !root.querySelectorAll) return;

        const selector = [
            'input[type="text"][placeholder*="Search"]',
            'input[type="text"][placeholder*="search"]',
            'input[type="text"][id*="Search"]',
            'input[type="text"][id*="search"]',
            'input[type="text"][name="search"]',
            'input[type="search"]',
            '.pro-search-box input',
            '.search-box input',
            '.table-search-box input',
            '.search-input',
            '.js-search-input'
        ].join(', ');

        const searchInputs = root.querySelectorAll(selector);
        searchInputs.forEach(input => {
            // Exclude modal forms password inputs or non-search textareas or command palette
            if (input.type === 'password' || input.type === 'hidden') return;
            if (input.dataset.searchEnhancer === 'false') return;
            if (input.id === 'globalSearchInput' || input.closest('.search-modal') || input.closest('.search-modal-overlay')) return;
            initSearchBox(input);
        });
    }

    // Expose globally
    window.enhanceSearchBoxes = enhanceAllSearchBoxes;
    window.initSingleSearchBox = initSearchBox;
    window.triggerSearchExecution = triggerSearchExecution;
    window.triggerSearchReset = triggerSearchReset;

    // Helper: Detect search input without Sizzle parser quirks
    function isSearchInput(el) {
        if (!el || el.tagName !== 'INPUT') return false;
        if (el.dataset.searchEnhancer === 'false') return false;
        if (el.type === 'password' || el.type === 'hidden' || el.type === 'checkbox' || el.type === 'radio') return false;
        if (el.id === 'globalSearchInput' || el.closest('.search-modal') || el.closest('.search-modal-overlay')) return false;
        if (el.classList.contains('search-input-clearable') || el.classList.contains('pro-search-input')) return true;
        const ph = (el.placeholder || '').toLowerCase();
        const id = (el.id || '').toLowerCase();
        const name = (el.name || '').toLowerCase();
        return ph.includes('search') || id.includes('search') || name === 'search' || el.type === 'search';
    }

    // Native Delegated Listeners (Zero Sizzle syntax errors, 100% compatible everywhere)
    document.addEventListener('keydown', function(e) {
        const input = e.target;
        if (!isSearchInput(input)) return;

        if (e.key === 'Escape' && input.value.trim().length > 0) {
            e.preventDefault();
            input.value = '';
            const btn = input.parentElement?.querySelector('.btn-search-clear');
            if (btn) {
                btn.style.setProperty('display', 'none', 'important');
                btn.classList.remove('is-visible');
            }
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
            triggerSearchReset(input);
            return;
        }
        if (e.key === 'Enter') {
            const form = input.closest('form');
            if (form && !form.dataset.nativeSubmit) {
                e.preventDefault();
            }
            triggerSearchExecution(input);
        }
    }, true);

    document.addEventListener('input', function(e) {
        const input = e.target;
        if (!isSearchInput(input)) return;

        const hasVal = Boolean(input.value && input.value.trim().length > 0);
        let btn = input.parentElement?.querySelector('.btn-search-clear');
        if (!btn) {
            initSearchBox(input);
            btn = input.parentElement?.querySelector('.btn-search-clear');
        }
        if (btn) {
            if (hasVal) {
                btn.style.setProperty('display', 'inline-flex', 'important');
                btn.classList.add('is-visible');
            } else {
                btn.style.setProperty('display', 'none', 'important');
                btn.classList.remove('is-visible');
            }
        }
    }, true);

    document.addEventListener('click', function(e) {
        const btn = e.target.closest('.btn-search-clear');
        if (!btn) return;
        e.preventDefault();
        e.stopPropagation();
        const wrapper = btn.parentElement;
        const input = wrapper?.querySelector('input');
        if (input) {
            input.value = '';
            btn.style.setProperty('display', 'none', 'important');
            btn.classList.remove('is-visible');
            input.focus();
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
            triggerSearchReset(input);
        }
    }, true);

    // Run on DOM Ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => enhanceAllSearchBoxes(document));
    } else {
        enhanceAllSearchBoxes(document);
    }

    // Setup MutationObserver to automatically catch dynamic AJAX loaded content
    const observer = new MutationObserver((mutations) => {
        let shouldEnhance = false;
        for (const mutation of mutations) {
            if (mutation.addedNodes && mutation.addedNodes.length > 0) {
                for (const node of mutation.addedNodes) {
                    if (node.nodeType === Node.ELEMENT_NODE) {
                        if (node.tagName === 'INPUT' || (node.querySelector && node.querySelector('input'))) {
                            shouldEnhance = true;
                            break;
                        }
                    }
                }
            }
            if (shouldEnhance) break;
        }
        if (shouldEnhance) {
            enhanceAllSearchBoxes(document);
        }
    });

    observer.observe(document.body, { childList: true, subtree: true });

})();
