/**
 * ScholarAIMS Library Books Catalog Client Handler
 */

(function() {
    function getEndpoint(file) {
        if (typeof window.getAjaxTargetUrl === 'function') {
            return window.getAjaxTargetUrl(file);
        }
        if (typeof getAjaxTargetUrl === 'function') {
            return getAjaxTargetUrl(file);
        }
        return file;
    }

    function notify(message, type = 'danger') {
        if (typeof window.showToast === 'function') window.showToast(message, type);
    }

    function getActiveCategory() {
        if ($('#bookCategorySelect').length) {
            return $('#bookCategorySelect').val() || '';
        }
        return $('.lib-cat-pill.active').data('category') || '';
    }

    // 1. Category Filter Dropdown & Pills
    $(document).off('change', '#bookCategorySelect').on('change', '#bookCategorySelect', function() {
        const cat = $(this).val();
        const search = $('#bookSearchInput').val();
        const perPage = $('#bookPerPageSelect').val();
        loadBookCatalog(1, search, cat, perPage);
    });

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
        const cat = getActiveCategory();
        const perPage = $('#bookPerPageSelect').val();
        searchTimer = setTimeout(() => {
            loadBookCatalog(1, search, cat, perPage);
        }, 350);
    });

    $(document).off('click', '#clearSearchBtn').on('click', '#clearSearchBtn', function() {
        const cat = getActiveCategory();
        const perPage = $('#bookPerPageSelect').val();
        loadBookCatalog(1, '', cat, perPage);
    });

    // 3. Per Page Selector
    $(document).off('change', '#bookPerPageSelect').on('change', '#bookPerPageSelect', function() {
        const search = $('#bookSearchInput').val();
        const cat = getActiveCategory();
        loadBookCatalog(1, search, cat, $(this).val());
    });

    // 4. Pagination Links
    $(document).off('click', '.js-book-page-btn').on('click', '.js-book-page-btn', function(e) {
        e.preventDefault();
        const page = $(this).data('page');
        if (!page) return;
        const search = $('#bookSearchInput').val();
        const cat = getActiveCategory();
        const perPage = $('#bookPerPageSelect').val();
        loadBookCatalog(page, search, cat, perPage);
    });

    function loadBookCatalog(page, search, cat, perPage) {
        const query = `page=${page}&search=${encodeURIComponent(search || '')}&category=${encodeURIComponent(cat || '')}&per_page=${perPage || 10}`;
        const target = getEndpoint(`library_books.php?${query}`);
        if (typeof loadModule === 'function') {
            loadModule(`library_books.php?${query}`);
        } else {
            window.location.href = target;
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
            $.post(getEndpoint('library_books.php'), {
                action: 'delete_book',
                id: bookId,
                csrf_token: csrf
            }, function(resp) {
                if (resp.success) {
                    notify(resp.message, 'success');
                    if (typeof loadModule === 'function') loadModule('library_books.php');
                    else window.location.reload();
                } else {
                    notify(resp.message || 'Deletion failed', 'danger');
                }
            }, 'json').fail(function() {
                notify('Server connection failed.', 'danger');
            });
        };

        if (typeof smartConfirm === 'function') {
            smartConfirm('Remove Book', `Are you sure you want to remove "${bookTitle}" from the library catalog?`, doDelete);
        } else {
            notify('Confirmation dialog is unavailable. Please refresh and try again.', 'danger');
        }
    });

    // 8. Add Book Form Submission
    $(document).off('submit', '#addBookForm').on('submit', '#addBookForm', function(e) {
        e.preventDefault();
        const btn = $('#saveAddBookBtn');
        const orig = btn.html();
        btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Saving...');

        $.post(getEndpoint('library_books.php'), $(this).serialize(), function(resp) {
            btn.prop('disabled', false).html(orig);
            if (resp.success) {
                const modalEl = document.getElementById('addBookModal');
                const modal = bootstrap.Modal.getInstance(modalEl);
                if (modal) modal.hide();
                notify(resp.message, 'success');
                if (typeof loadModule === 'function') loadModule('library_books.php');
                else window.location.reload();
            } else {
                notify(resp.message || 'Save failed', 'danger');
            }
        }, 'json').fail(function() {
            btn.prop('disabled', false).html(orig);
            notify('Server connection failed.', 'danger');
        });
    });

    // 9. Edit Book Form Submission
    $(document).off('submit', '#editBookForm').on('submit', '#editBookForm', function(e) {
        e.preventDefault();
        const btn = $('#saveEditBookBtn');
        const orig = btn.html();
        btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Updating...');

        $.post(getEndpoint('library_books.php'), $(this).serialize(), function(resp) {
            btn.prop('disabled', false).html(orig);
            if (resp.success) {
                const modalEl = document.getElementById('editBookModal');
                const modal = bootstrap.Modal.getInstance(modalEl);
                if (modal) modal.hide();
                notify(resp.message, 'success');
                if (typeof loadModule === 'function') loadModule('library_books.php');
                else window.location.reload();
            } else {
                notify(resp.message || 'Update failed', 'danger');
            }
        }, 'json').fail(function() {
            btn.prop('disabled', false).html(orig);
            notify('Server connection failed.', 'danger');
        });
    });

    // 10. Export to CSV/PDF
    $(document).off('click', '[data-library-action="export"]').on('click', '[data-library-action="export"]', function(e) {
        e.preventDefault();
        const format = $(this).data('format') || 'csv';
        const source = $(this).data('source');
        const csrf = $('input[name="csrf_token"]').first().val() || $('meta[name="csrf-token"]').attr('content') || '';
        
        const previewForm = document.createElement('form');
        previewForm.method = 'POST';
        previewForm.action = (typeof window.getAppBasePath === 'function' ? window.getAppBasePath() : '') + '/preview';
        previewForm.target = 'scholaraims_library_preview';
        previewForm.style.display = 'none';

        const addInput = (name, value) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            previewForm.appendChild(input);
        };

        const search = $('#bookSearchInput').val() || '';
        const category = getActiveCategory() || '';
        
        addInput('source', source);
        addInput('doc_type', format);
        addInput('csrf_token', csrf);
        addInput('search', search);
        addInput('category', category);

        document.body.appendChild(previewForm);
        previewForm.submit();
        document.body.removeChild(previewForm);

        if (typeof showToast === 'function') {
            showToast(format === 'pdf' ? 'Opening PDF in new tab...' : 'Opening CSV in new tab...', 'success');
        } else if (typeof notify === 'function') {
            notify(format === 'pdf' ? 'Opening PDF in new tab...' : 'Opening CSV in new tab...', 'success');
        }
    });
})();


