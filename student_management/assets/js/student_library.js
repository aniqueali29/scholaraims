(function() {
    function getLibraryPage() {
        return document.querySelector('.student-library-page');
    }

    function switchLibraryTab(tab) {
        document.querySelectorAll('.library-nav-tab').forEach((button) => {
            button.classList.toggle('active', button.dataset.tab === tab);
        });

        document.getElementById('libraryBooksSection')?.classList.toggle('d-none', tab !== 'books');
        document.getElementById('libraryHistorySection')?.classList.toggle('d-none', tab !== 'history');
    }

    function applyStudentLibFilters() {
        const search = encodeURIComponent(document.getElementById('libSearch')?.value || '');
        const cat = encodeURIComponent(document.getElementById('libCategory')?.value || '');

        if (typeof loadModule === 'function') {
            loadModule('student_library.php?search=' + search + '&category=' + cat);
        }
    }

    function reserveBook(bookId) {
        const csrfToken = getLibraryPage()?.dataset.csrfToken || document.body.dataset.csrfToken || '';

        const doReserve = function() {
            $.ajax({
                url: 'student_library.php',
                type: 'POST',
                data: {
                    action: 'reserve_book',
                    book_id: bookId,
                    csrf_token: csrfToken
                },
                dataType: 'json',
                success: function(res) {
                    if (res.success) {
                        window.showToast(res.message, 'success');
                        setTimeout(function() {
                            if (typeof loadModule === 'function') loadModule('student_library.php');
                        }, 600);
                    } else {
                        window.showToast(res.message, 'error');
                    }
                },
                error: function() {
                    window.showToast('System Error: Unable to reserve book', 'error');
                }
            });
        };

        if (typeof window.smartConfirm === 'function') {
            window.smartConfirm('Reserve Book', 'Reserve this book? You will receive an email when it is ready to pick up.', doReserve);
        } else if (typeof window.showToast === 'function') {
            window.showToast('Confirmation dialog is unavailable. Please refresh and try again.', 'danger');
        }
    }

    if (typeof $ !== 'undefined') {
        $(document).off('.studentLibrary');

        $(document).on('click.studentLibrary', '.library-nav-tab[data-tab]', function() {
            switchLibraryTab(this.dataset.tab);
        });

        $(document).on('click.studentLibrary', '.js-reserve-btn[data-book-id]', function() {
            const bookId = parseInt(this.dataset.bookId, 10);
            if (bookId) reserveBook(bookId);
        });

        $(document).on('submit.studentLibrary', '#studentLibFilter', function(e) {
            e.preventDefault();
            applyStudentLibFilters();
        });

        $(document).on('keydown.studentLibrary', '#libSearch', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                applyStudentLibFilters();
            }
        });

        $(document).on('change.studentLibrary', '#libCategory', function() {
            applyStudentLibFilters();
        });
    }
})();
