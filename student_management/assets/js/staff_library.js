/**
 * ScholarAIMS - Staff Library Portal Client Controller
 * Handles tab switching, catalog filtering, search clearing, and SPA router integration.
 */

(function() {
    'use strict';

    window.switchLibraryTab = function(tab) {
        const $navTabs = $('.lib-personal .library-nav-tab');
        const $tabBooksBtn = $('#tabBooksBtn');
        const $tabHistoryBtn = $('#tabHistoryBtn');
        const $booksSection = $('#libraryBooksSection');
        const $historySection = $('#libraryHistorySection');

        $navTabs.removeClass('active').attr('aria-pressed', 'false');
        if (tab === 'books') {
            $tabBooksBtn.addClass('active').attr('aria-pressed', 'true');
            $booksSection.removeClass('d-none');
            $historySection.addClass('d-none');
        } else {
            $tabHistoryBtn.addClass('active').attr('aria-pressed', 'true');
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
        if (typeof $ === 'undefined') return;

        $(document).off('.staffLibrary');

        $(document).on('click.staffLibrary', '#tabBooksBtn', function() {
            window.switchLibraryTab('books');
        });

        $(document).on('click.staffLibrary', '#tabHistoryBtn', function() {
            window.switchLibraryTab('history');
        });

        $(document).on('submit.staffLibrary', '#staffLibFilter', function(e) {
            e.preventDefault();
            window.applyStaffLibFilters();
        });

        $(document).on('click.staffLibrary', '#staffLibFilter .lib-clear-query', function() {
            const searchInput = document.getElementById('staffLibSearch');
            if (searchInput) searchInput.value = '';
            $(this).hide();
            window.applyStaffLibFilters();
        });

        $(document).on('input.staffLibrary', '#staffLibSearch', function() {
            const $btn = $('#staffLibFilter .lib-clear-query');
            if (this.value.trim().length > 0) {
                $btn.css('display', 'inline-flex');
            } else {
                $btn.hide();
            }
        });
    }

    initStaffLibrary();
})();
