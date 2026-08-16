/**
 * ScholarAIMS Library Books Catalog Client Handler
 */

(function() {
    // 1. Category Filter Click
    $(document).off('click', '.lib-cat-pill').on('click', '.lib-cat-pill', function(e) {
        e.preventDefault();
        const cat = $(this).data('category');
        const search = $('#bookSearchInput').val();
        const perPage = $('#bookPerPageSelect').val();
        loadBookCatalog(1, search, cat, perPage);
    });

    // 2. Search Box with Debounce
    let searchTimer = null;
    $(document).off('input', '#bookSearchInput').on('input', '#bookSearchInput', function() {
        clearTimeout(searchTimer);
        const search = $(this).val();
        const cat = $('.lib-cat-pill.active').data('category') || '';
        const perPage = $('#bookPerPageSelect').val();
        searchTimer = setTimeout(() => {
            loadBookCatalog(1, search, cat, perPage);
        }, 350);
    });

    $(document).off('click', '#clearSearchBtn').on('click', '#clearSearchBtn', function() {
        const cat = $('.lib-cat-pill.active').data('category') || '';
        const perPage = $('#bookPerPageSelect').val();
        loadBookCatalog(1, '', cat, perPage);
    });

    // 3. Per Page Selector
    $(document).off('change', '#bookPerPageSelect').on('change', '#bookPerPageSelect', function() {
        const search = $('#bookSearchInput').val();
        const cat = $('.lib-cat-pill.active').data('category') || '';
        loadBookCatalog(1, search, cat, $(this).val());
    });

    // 4. Pagination Links
    $(document).off('click', '.js-book-page-btn').on('click', '.js-book-page-btn', function(e) {
        e.preventDefault();
        const page = $(this).data('page');
        if (!page) return;
        const search = $('#bookSearchInput').val();
        const cat = $('.lib-cat-pill.active').data('category') || '';
        const perPage = $('#bookPerPageSelect').val();
        loadBookCatalog(page, search, cat, perPage);
    });

    function loadBookCatalog(page, search, cat, perPage) {
        const url = `library_books.php?page=${page}&search=${encodeURIComponent(search || '')}&category=${encodeURIComponent(cat || '')}&per_page=${perPage || 10}`;
        if (typeof loadModule === 'function') {
            loadModule(url);
        } else {
            window.location.href = url;
        }
    }

    // 5. Source Detail Display Toggle
    $(document).off('change', '.js-source-select').on('change', '.js-source-select', function() {
        const row = $(this).closest('form').find('.js-source-detail-row');
        if ($(this).val()) {
            row.slideDown(200);
        } else {
            row.slideUp(200);
        }
    });

    // 6. Edit Book Populate
    $(document).off('click', '.js-btn-edit-book').on('click', '.js-btn-edit-book', function(e) {
        e.preventDefault();
        const d = $(this).data();
        $('#edit_book_id').val(d.id);
        $('#edit_title').val(d.title);
        $('#edit_author').val(d.author);
        $('#edit_isbn').val(d.isbn);
        $('#edit_publisher').val(d.publisher);
        $('#edit_publish_year').val(d.publish_year);
        $('#edit_category').val(d.category);
        $('#edit_location_rack').val(d.location);
        $('#edit_total_qty').val(d.qty);
        $('#edit_price').val(d.price);
        $('#edit_book_source').val(d.source).trigger('change');
        $('#edit_source_detail').val(d.source_detail);

        const modal = new bootstrap.Modal(document.getElementById('editBookModal'));
        modal.show();
    });

    // 7. Delete Book Action
    $(document).off('click', '.js-btn-delete-book').on('click', '.js-btn-delete-book', function(e) {
        e.preventDefault();
        const bookId = $(this).data('id');
        const bookTitle = $(this).data('title');
        const csrf = $('input[name="csrf_token"]').first().val();

        const doDelete = function() {
            $.post('library_books.php', {
                action: 'delete_book',
                id: bookId,
                csrf_token: csrf
            }, function(resp) {
                if (resp.success) {
                    if (typeof showToast === 'function') showToast(resp.message, 'success');
                    if (typeof loadModule === 'function') loadModule('library_books.php');
                    else window.location.reload();
                } else {
                    if (typeof showToast === 'function') showToast(resp.message || 'Deletion failed', 'danger');
                    else alert(resp.message || 'Deletion failed');
                }
            }, 'json').fail(function() {
                if (typeof showToast === 'function') showToast('Server connection failed.', 'danger');
            });
        };

        if (typeof smartConfirm === 'function') {
            smartConfirm('Remove Book', `Are you sure you want to remove "${bookTitle}" from the library catalog?`, doDelete);
        } else if (confirm(`Are you sure you want to remove "${bookTitle}"?`)) {
            doDelete();
        }
    });

    // 8. Add Book Form Submission
    $(document).off('submit', '#addBookForm').on('submit', '#addBookForm', function(e) {
        e.preventDefault();
        const btn = $('#saveAddBookBtn');
        const orig = btn.html();
        btn.prop('disabled', true).html('<i class="ti ti-loader ti-spin me-1"></i> Saving...');

        $.post('library_books.php', $(this).serialize(), function(resp) {
            btn.prop('disabled', false).html(orig);
            if (resp.success) {
                const modal = bootstrap.Modal.getInstance(document.getElementById('addBookModal'));
                if (modal) modal.hide();
                if (typeof showToast === 'function') showToast(resp.message, 'success');
                if (typeof loadModule === 'function') loadModule('library_books.php');
                else window.location.reload();
            } else {
                if (typeof showToast === 'function') showToast(resp.message || 'Save failed', 'danger');
                else alert(resp.message || 'Save failed');
            }
        }, 'json').fail(function() {
            btn.prop('disabled', false).html(orig);
            if (typeof showToast === 'function') showToast('Server connection failed.', 'danger');
        });
    });

    // 9. Edit Book Form Submission
    $(document).off('submit', '#editBookForm').on('submit', '#editBookForm', function(e) {
        e.preventDefault();
        const btn = $('#saveEditBookBtn');
        const orig = btn.html();
        btn.prop('disabled', true).html('<i class="ti ti-loader ti-spin me-1"></i> Updating...');

        $.post('library_books.php', $(this).serialize(), function(resp) {
            btn.prop('disabled', false).html(orig);
            if (resp.success) {
                const modal = bootstrap.Modal.getInstance(document.getElementById('editBookModal'));
                if (modal) modal.hide();
                if (typeof showToast === 'function') showToast(resp.message, 'success');
                if (typeof loadModule === 'function') loadModule('library_books.php');
                else window.location.reload();
            } else {
                if (typeof showToast === 'function') showToast(resp.message || 'Update failed', 'danger');
                else alert(resp.message || 'Update failed');
            }
        }, 'json').fail(function() {
            btn.prop('disabled', false).html(orig);
            if (typeof showToast === 'function') showToast('Server connection failed.', 'danger');
        });
    });
})();
