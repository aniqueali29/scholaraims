/**
 * ScholarAIMS - Staff Library Portal Client Controller
 * Handles tab switching, catalog filtering, search clearing, and SPA router integration.
 */

(function() {
    'use strict';

    window.switchLibraryTab = function(tab) {
        const $navTabs = $('.library-nav-tab');
        const $tabBooksBtn = $('#tabBooksBtn');
        const $tabHistoryBtn = $('#tabHistoryBtn');
        const $booksSection = $('#libraryBooksSection');
        const $historySection = $('#libraryHistorySection');

        $navTabs.removeClass('active');
        if (tab === 'books') {
            $tabBooksBtn.addClass('active');
            $booksSection.removeClass('d-none');
            $historySection.addClass('d-none');
        } else {
            $tabHistoryBtn.addClass('active');
            $booksSection.addClass('d-none');
            $historySection.removeClass('d-none');
        }
    };

    window.applyStaffLibFilters = function() {
        const search = encodeURIComponent($('#staffLibSearch').val() || '');
        const cat = encodeURIComponent($('#staffLibCat').val() || '');
        if (typeof window.loadModule === 'function') {
            window.loadModule('staff_library.php?search=' + search + '&category=' + cat);
        } else {
            window.location.href = 'staff_library.php?search=' + search + '&category=' + cat;
        }
    };

    function initStaffLibrary() {
        const tabBooksBtn = document.getElementById('tabBooksBtn');
        const tabHistoryBtn = document.getElementById('tabHistoryBtn');
        const filterForm = document.getElementById('staffLibFilter');
        const searchInput = document.getElementById('staffLibSearch');
        const searchClearBtn = document.querySelector('.btn-search-clear');

        if (tabBooksBtn && !tabBooksBtn._bound) {
            tabBooksBtn._bound = true;
            tabBooksBtn.addEventListener('click', function() {
                window.switchLibraryTab('books');
            });
        }

        if (tabHistoryBtn && !tabHistoryBtn._bound) {
            tabHistoryBtn._bound = true;
            tabHistoryBtn.addEventListener('click', function() {
                window.switchLibraryTab('history');
            });
        }

        if (filterForm && !filterForm._bound) {
            filterForm._bound = true;
            filterForm.addEventListener('submit', function(e) {
                e.preventDefault();
                window.applyStaffLibFilters();
            });
        }

        if (searchInput && searchClearBtn && !searchClearBtn._bound) {
            searchClearBtn._bound = true;
            searchClearBtn.addEventListener('click', function() {
                searchInput.value = '';
                searchClearBtn.style.display = 'none';
                window.applyStaffLibFilters();
            });

            searchInput.addEventListener('input', function() {
                if (searchInput.value.trim().length > 0) {
                    searchClearBtn.style.display = 'inline-flex';
                } else {
                    searchClearBtn.style.display = 'none';
                }
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initStaffLibrary);
    } else {
        initStaffLibrary();
    }
})();
