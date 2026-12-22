/**
 * ScholarAIMS Library Books Catalog Client Handler
 * Supports multi-field server-side search, category/rack/stock filters, whitelisted sorting, pagination,
 * Phase 2 Bulk Operations (Category, Rack, Stock Adjust, Safe Delete, Export), and Two-Step CSV Import.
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

    function getFilterState() {
        return {
            search: ($('#bookSearchInput').val() || '').trim(),
            category: ($('#bookCategorySelect').val() || '').trim(),
            rack: ($('#bookRackSelect').val() || '').trim(),
            book_source: ($('#bookSourceSelect').val() || '').trim(),
            stock_status: ($('#bookStockSelect').val() || 'all').trim(),
            sort_by: ($('#bookSortSelect').val() || 'newest').trim(),
            per_page: ($('#bookPerPageSelect').val() || '10').trim()
        };
    }

    function loadBookCatalog(page = 1, overrides = {}) {
        const state = Object.assign({}, getFilterState(), overrides);
        const params = new URLSearchParams();

        params.set('page', page);
        if (state.search) params.set('search', state.search);
        if (state.category) params.set('category', state.category);
        if (state.rack) params.set('rack', state.rack);
        if (state.book_source) params.set('book_source', state.book_source);
        if (state.stock_status && state.stock_status !== 'all') params.set('stock_status', state.stock_status);
        if (state.sort_by && state.sort_by !== 'newest') params.set('sort_by', state.sort_by);
        if (state.per_page && state.per_page !== '10') params.set('per_page', state.per_page);

        const queryString = params.toString();
        const target = getEndpoint(`library_books.php${queryString ? '?' + queryString : ''}`);

        if (typeof loadModule === 'function') {
            loadModule(`library_books.php${queryString ? '?' + queryString : ''}`);
        } else {
            window.location.href = target;
        }
    }

    // =========================================================================
    // 1. Search Box: Triggers only on Enter
    // =========================================================================
    $(document).off('keydown', '#bookSearchInput').on('keydown', '#bookSearchInput', function(e) {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        loadBookCatalog(1);
    });

    $(document).off('click', '.library-books-page-wrap #clearSearchBtn').on('click', '.library-books-page-wrap #clearSearchBtn', function(e) {
        e.preventDefault();
        $('#bookSearchInput').val('');
        loadBookCatalog(1, { search: '' });
    });

    // =========================================================================
    // 2. Filter Dropdowns
    // =========================================================================
    $(document).off('change', '#bookCategorySelect').on('change', '#bookCategorySelect', function() {
        loadBookCatalog(1);
    });

    $(document).off('change', '#bookRackSelect').on('change', '#bookRackSelect', function() {
        loadBookCatalog(1);
    });

    $(document).off('change', '#bookSourceSelect').on('change', '#bookSourceSelect', function() {
        loadBookCatalog(1);
    });

    $(document).off('change', '#bookStockSelect').on('change', '#bookStockSelect', function() {
        loadBookCatalog(1);
    });

    $(document).off('change', '#bookSortSelect').on('change', '#bookSortSelect', function() {
        loadBookCatalog(1);
    });

    $(document).off('change', '#bookPerPageSelect').on('change', '#bookPerPageSelect', function() {
        loadBookCatalog(1);
    });

    // =========================================================================
    // 3. Clear All Filters
    // =========================================================================
    $(document).off('click', '.library-books-page-wrap #clearFiltersBtn, .library-books-page-wrap #emptyResetFiltersBtn').on('click', '.library-books-page-wrap #clearFiltersBtn, .library-books-page-wrap #emptyResetFiltersBtn', function(e) {
        e.preventDefault();
        $('#bookSearchInput').val('');
        $('#bookCategorySelect').val('');
        $('#bookRackSelect').val('');
        $('#bookSourceSelect').val('');
        $('#bookStockSelect').val('all');
        $('#bookSortSelect').val('newest');
        loadBookCatalog(1, {
            search: '',
            category: '',
            rack: '',
            book_source: '',
            stock_status: 'all',
            sort_by: 'newest'
        });
    });

    // =========================================================================
    // 4. Pagination Links
    // =========================================================================
    $(document).off('click', '.js-book-page-btn').on('click', '.js-book-page-btn', function(e) {
        e.preventDefault();
        const page = parseInt($(this).data('page'), 10);
        if (!page || isNaN(page)) return;
        loadBookCatalog(page);
    });

    // =========================================================================
    // 5. Source Detail Display Toggle
    // =========================================================================
    $(document).off('change', '.js-source-select').on('change', '.js-source-select', function() {
        const row = $(this).closest('form').find('.js-source-detail-row');
        if ($(this).val()) {
            row.slideDown(200);
        } else {
            row.slideUp(200);
        }
    });

    // =========================================================================
    // 6. Edit Book Populate
    // =========================================================================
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
        $('#edit_low_stock_threshold').val(d.threshold || 2);
        $('#edit_price').val(d.price);
        $('#edit_book_source').val(d.source).trigger('change');
        $('#edit_source_detail').val(d.source_detail);

        const modal = new bootstrap.Modal(document.getElementById('editBookModal'));
        modal.show();
    });

    // =========================================================================
    // 7. Delete Book Action (Single)
    // =========================================================================
    $(document).off('click', '.js-btn-delete-book').on('click', '.js-btn-delete-book', function(e) {
        e.preventDefault();
        const bookId = $(this).data('id');
        const bookTitle = $(this).data('title');
        const csrf = $('input[name="csrf_token"]').first().val() || $('meta[name="csrf-token"]').attr('content') || '';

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

    // =========================================================================
    // 8. Add Book Form Submission
    // =========================================================================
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

    // =========================================================================
    // 9. Edit Book Form Submission
    // =========================================================================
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

    // =========================================================================
    // 10. Bulk Selection & Floating Toolbar State (Phase 2)
    // =========================================================================
    const selectedBookIds = new Set();

    function updateBulkToolbar() {
        const count = selectedBookIds.size;
        $('#bulkSelectedCount').text(count);

        const totalVisible = $('.js-book-checkbox').length;
        if (totalVisible > 0) {
            const checkedCount = $('.js-book-checkbox:checked').length;
            const selectAllEl = document.getElementById('selectAllBooks');
            if (selectAllEl) {
                selectAllEl.checked = checkedCount === totalVisible;
                selectAllEl.indeterminate = checkedCount > 0 && checkedCount < totalVisible;
            }
        }

        const toolbar = $('#libraryBulkToolbar');
        if (count > 0) {
            toolbar.show();
            setTimeout(() => toolbar.addClass('active'), 10);
        } else {
            toolbar.removeClass('active');
            setTimeout(() => {
                if (!toolbar.hasClass('active')) toolbar.hide();
            }, 350);
        }
    }

    $(document).off('change', '#selectAllBooks').on('change', '#selectAllBooks', function() {
        const isChecked = $(this).prop('checked');
        $('.js-book-checkbox').each(function() {
            $(this).prop('checked', isChecked);
            const id = parseInt($(this).val(), 10);
            if (isChecked) {
                selectedBookIds.add(id);
            } else {
                selectedBookIds.delete(id);
            }
        });
        updateBulkToolbar();
    });

    $(document).off('change', '.js-book-checkbox').on('change', '.js-book-checkbox', function() {
        const id = parseInt($(this).val(), 10);
        if ($(this).prop('checked')) {
            selectedBookIds.add(id);
        } else {
            selectedBookIds.delete(id);
        }
        updateBulkToolbar();
    });

    $(document).off('click', '#bulkBtnClear').on('click', '#bulkBtnClear', function(e) {
        e.preventDefault();
        selectedBookIds.clear();
        $('.js-book-checkbox').prop('checked', false);
        const selectAllEl = document.getElementById('selectAllBooks');
        if (selectAllEl) {
            selectAllEl.checked = false;
            selectAllEl.indeterminate = false;
        }
        updateBulkToolbar();
    });

    // =========================================================================
    // 11. Bulk Action Modal Triggers & Submissions (Phase 2)
    // =========================================================================
    
    // Bulk Category
    $(document).off('click', '#bulkBtnCategory').on('click', '#bulkBtnCategory', function(e) {
        e.preventDefault();
        if (selectedBookIds.size === 0) return;
        const idsArr = Array.from(selectedBookIds);
        $('#bulk_cat_ids').val(idsArr.join(','));
        $('#bulkCatCount').text(idsArr.length);
        const modal = new bootstrap.Modal(document.getElementById('bulkCategoryModal'));
        modal.show();
    });

    $(document).off('submit', '#bulkCategoryForm').on('submit', '#bulkCategoryForm', function(e) {
        e.preventDefault();
        const btn = $('#saveBulkCategoryBtn');
        const orig = btn.html();
        btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Applying...');

        $.post(getEndpoint('library_books.php'), $(this).serialize(), function(resp) {
            btn.prop('disabled', false).html(orig);
            if (resp.success) {
                const modal = bootstrap.Modal.getInstance(document.getElementById('bulkCategoryModal'));
                if (modal) modal.hide();
                notify(resp.message, 'success');
                if (typeof loadModule === 'function') loadModule('library_books.php');
                else window.location.reload();
            } else {
                notify(resp.message || 'Category update failed.', 'danger');
            }
        }, 'json').fail(function() {
            btn.prop('disabled', false).html(orig);
            notify('Server connection failed.', 'danger');
        });
    });

    // Bulk Rack
    $(document).off('click', '#bulkBtnRack').on('click', '#bulkBtnRack', function(e) {
        e.preventDefault();
        if (selectedBookIds.size === 0) return;
        const idsArr = Array.from(selectedBookIds);
        $('#bulk_rack_ids').val(idsArr.join(','));
        $('#bulkRackCount').text(idsArr.length);
        const modal = new bootstrap.Modal(document.getElementById('bulkRackModal'));
        modal.show();
    });

    $(document).off('submit', '#bulkRackForm').on('submit', '#bulkRackForm', function(e) {
        e.preventDefault();
        const btn = $('#saveBulkRackBtn');
        const orig = btn.html();
        btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Updating...');

        $.post(getEndpoint('library_books.php'), $(this).serialize(), function(resp) {
            btn.prop('disabled', false).html(orig);
            if (resp.success) {
                const modal = bootstrap.Modal.getInstance(document.getElementById('bulkRackModal'));
                if (modal) modal.hide();
                notify(resp.message, 'success');
                if (typeof loadModule === 'function') loadModule('library_books.php');
                else window.location.reload();
            } else {
                notify(resp.message || 'Rack update failed.', 'danger');
            }
        }, 'json').fail(function() {
            btn.prop('disabled', false).html(orig);
            notify('Server connection failed.', 'danger');
        });
    });

    // Bulk Stock Adjust
    $(document).off('click', '#bulkBtnStock').on('click', '#bulkBtnStock', function(e) {
        e.preventDefault();
        if (selectedBookIds.size === 0) return;
        const idsArr = Array.from(selectedBookIds);
        $('#bulk_stock_ids').val(idsArr.join(','));
        $('#bulkStockCount').text(idsArr.length);
        $('#bulk_stock_reason').val('');
        const modal = new bootstrap.Modal(document.getElementById('bulkStockModal'));
        modal.show();
    });

    $(document).off('submit', '#bulkStockForm').on('submit', '#bulkStockForm', function(e) {
        e.preventDefault();
        const btn = $('#saveBulkStockBtn');
        const orig = btn.html();
        btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Adjusting...');

        $.post(getEndpoint('library_books.php'), $(this).serialize(), function(resp) {
            btn.prop('disabled', false).html(orig);
            if (resp.success) {
                const modal = bootstrap.Modal.getInstance(document.getElementById('bulkStockModal'));
                if (modal) modal.hide();
                notify(resp.message, 'success');
                if (typeof loadModule === 'function') loadModule('library_books.php');
                else window.location.reload();
            } else {
                notify(resp.message || 'Stock adjustment failed.', 'danger');
            }
        }, 'json').fail(function() {
            btn.prop('disabled', false).html(orig);
            notify('Server connection failed.', 'danger');
        });
    });

    // Bulk Delete
    $(document).off('click', '#bulkBtnDelete').on('click', '#bulkBtnDelete', function(e) {
        e.preventDefault();
        if (selectedBookIds.size === 0) return;
        const idsArr = Array.from(selectedBookIds);
        const csrf = $('input[name="csrf_token"]').first().val() || $('meta[name="csrf-token"]').attr('content') || '';

        const doBulkDelete = function() {
            $.post(getEndpoint('library_books.php'), {
                action: 'bulk_delete_books',
                ids: idsArr.join(','),
                csrf_token: csrf
            }, function(resp) {
                if (resp.success) {
                    notify(resp.message, 'success');
                    selectedBookIds.clear();
                    if (typeof loadModule === 'function') loadModule('library_books.php');
                    else window.location.reload();
                } else {
                    notify(resp.message || 'Bulk deletion failed.', 'danger');
                }
            }, 'json').fail(function() {
                notify('Server connection failed.', 'danger');
            });
        };

        if (typeof smartConfirm === 'function') {
            smartConfirm('Delete Selected Books', `Are you sure you want to permanently remove ${idsArr.length} selected book(s) from the catalog? This operation cannot be undone.`, doBulkDelete);
        } else {
            notify('Confirmation dialog unavailable.', 'danger');
        }
    });

    // Bulk Export Selected
    $(document).off('click', '#bulkExportCsvBtn, #bulkExportPdfBtn').on('click', '#bulkExportCsvBtn, #bulkExportPdfBtn', function(e) {
        e.preventDefault();
        if (selectedBookIds.size === 0) {
            notify('No books selected for export.', 'warning');
            return;
        }
        const format = $(this).attr('id') === 'bulkExportPdfBtn' ? 'pdf' : 'csv';
        const csrf = $('input[name="csrf_token"]').first().val() || $('meta[name="csrf-token"]').attr('content') || '';
        const idsArr = Array.from(selectedBookIds);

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

        addInput('source', 'library_books');
        addInput('doc_type', format);
        addInput('csrf_token', csrf);
        addInput('ids', idsArr.join(','));

        document.body.appendChild(previewForm);
        previewForm.submit();
        document.body.removeChild(previewForm);

        notify(`Opening ${format.toUpperCase()} export for ${idsArr.length} selected books...`, 'success');
    });

    // =========================================================================
    // 12. Two-Step CSV Catalog Import (Phase 2)
    // =========================================================================
    let parsedImportRows = [];

    $(document).off('change', '#importCsvFileInput').on('change', '#importCsvFileInput', function() {
        const hasFile = (this.files && this.files.length > 0);
        $('#btnValidateImport').prop('disabled', !hasFile);
    });

    // Step 1: Preview & Validate Uploaded CSV
    $(document).off('click', '#btnValidateImport').on('click', '#btnValidateImport', function(e) {
        e.preventDefault();
        const fileInput = document.getElementById('importCsvFileInput');
        if (!fileInput || !fileInput.files || fileInput.files.length === 0) {
            notify('Please select a CSV file first.', 'warning');
            return;
        }

        const formData = new FormData();
        formData.append('action', 'validate_import_csv');
        formData.append('csv_file', fileInput.files[0]);
        formData.append('csrf_token', $('input[name="csrf_token"]').first().val() || $('meta[name="csrf-token"]').attr('content') || '');

        const btn = $(this);
        const orig = btn.html();
        btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Validating...');

        $.ajax({
            url: getEndpoint('library_books.php'),
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json',
            success: function(resp) {
                btn.prop('disabled', false).html(orig);
                if (resp.success) {
                    parsedImportRows = resp.rows || [];
                    const summary = resp.summary || {};

                    $('#kpiTotalRows').text(summary.total_rows || 0);
                    $('#kpiValidRows').text(summary.valid_rows || 0);
                    $('#kpiWarningRows').text(summary.warning_rows || 0);
                    $('#kpiErrorRows').text(summary.error_rows || 0);

                    // Populate preview table
                    const tbody = $('#importPreviewTableBody');
                    tbody.empty();

                    const displayLimit = Math.min(parsedImportRows.length, 100);
                    $('#previewTableNotice').text(`Showing first ${displayLimit} of ${parsedImportRows.length} rows`);

                    for (let i = 0; i < displayLimit; i++) {
                        const r = parsedImportRows[i];
                        let badgeClass = 'bg-success-subtle text-success border border-success-subtle';
                        let badgeText = 'Valid';

                        if (r.status === 'warning') {
                            badgeClass = 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';
                            badgeText = 'Warning';
                        } else if (r.status === 'error') {
                            badgeClass = 'bg-danger-subtle text-danger border border-danger-subtle';
                            badgeText = 'Error';
                        }

                        const issuesHtml = (r.issues && r.issues.length > 0)
                            ? r.issues.map(iss => `<span class="badge ${badgeClass} me-1 py-0.5">${iss}</span>`).join('')
                            : '<span class="text-muted">Clean</span>';

                        const tr = $(`
                            <tr>
                                <td>${r.row_number}</td>
                                <td><span class="badge ${badgeClass} rounded-pill py-1 px-2 fw-semibold">${badgeText}</span></td>
                                <td class="fw-semibold text-dark">${r.title || '—'}</td>
                                <td>${r.author || '—'}</td>
                                <td>${r.isbn || '—'}</td>
                                <td>${r.category || '—'}</td>
                                <td>${r.location_rack || '—'}</td>
                                <td>${r.available_qty}/${r.total_qty}</td>
                                <td>${issuesHtml}</td>
                            </tr>
                        `);
                        tbody.append(tr);
                    }

                    // Switch view to Step 2
                    $('#importStepUpload').slideUp(200);
                    $('#importStepPreview').slideDown(200);
                    $('#btnBackToUpload').show();
                    $('#btnConfirmImport').show().prop('disabled', parsedImportRows.length === 0 || summary.valid_rows + summary.warning_rows === 0);
                } else {
                    notify(resp.message || 'CSV validation failed.', 'danger');
                }
            },
            error: function() {
                btn.prop('disabled', false).html(orig);
                notify('Server connection failed while validating file.', 'danger');
            }
        });
    });

    // Step 2: Back to Upload View
    $(document).off('click', '#btnBackToUpload').on('click', '#btnBackToUpload', function(e) {
        e.preventDefault();
        $('#importStepPreview').slideUp(200);
        $('#importStepUpload').slideDown(200);
        $('#btnBackToUpload').hide();
        $('#btnConfirmImport').hide();
    });

    // Step 2: Confirm & Execute Import Batch
    $(document).off('click', '#btnConfirmImport').on('click', '#btnConfirmImport', function(e) {
        e.preventDefault();
        if (!parsedImportRows || parsedImportRows.length === 0) {
            notify('No validated rows found to import.', 'warning');
            return;
        }

        const strategy = $('#importDuplicateStrategy').val() || 'skip';
        const csrf = $('input[name="csrf_token"]').first().val() || $('meta[name="csrf-token"]').attr('content') || '';

        const btn = $(this);
        const orig = btn.html();
        btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Importing...');

        $.post(getEndpoint('library_books.php'), {
            action: 'confirm_import_csv',
            rows_json: JSON.stringify(parsedImportRows),
            duplicate_strategy: strategy,
            csrf_token: csrf
        }, function(resp) {
            btn.prop('disabled', false).html(orig);
            if (resp.success) {
                const modal = bootstrap.Modal.getInstance(document.getElementById('importBooksModal'));
                if (modal) modal.hide();
                notify(resp.message, 'success');
                if (typeof loadModule === 'function') loadModule('library_books.php');
                else window.location.reload();
            } else {
                notify(resp.message || 'Import failed.', 'danger');
            }
        }, 'json').fail(function() {
            btn.prop('disabled', false).html(orig);
            notify('Server connection failed while importing catalog.', 'danger');
        });
    });

    // =========================================================================
    // 13. Export to CSV/PDF (General Filtered Export)
    // =========================================================================
    $(document).off('click', '[data-library-action="export"][data-source="library_books"]').on('click', '[data-library-action="export"][data-source="library_books"]', function(e) {
        e.preventDefault();
        const format = $(this).data('format') || 'csv';
        const source = $(this).data('source');
        const csrf = $('input[name="csrf_token"]').first().val() || $('meta[name="csrf-token"]').attr('content') || '';
        const state = getFilterState();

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

        addInput('source', source);
        addInput('doc_type', format);
        addInput('csrf_token', csrf);
        addInput('search', state.search);
        addInput('category', state.category);
        addInput('rack', state.rack);
        addInput('book_source', state.book_source);
        addInput('stock_status', state.stock_status);
        addInput('sort_by', state.sort_by);

        document.body.appendChild(previewForm);
        previewForm.submit();
        document.body.removeChild(previewForm);

        if (typeof showToast === 'function') {
            showToast(format === 'pdf' ? 'Opening PDF in new tab...' : 'Opening CSV in new tab...', 'success');
        } else if (typeof notify === 'function') {
            notify(format === 'pdf' ? 'Opening PDF in new tab...' : 'Opening CSV in new tab...', 'success');
        }
    });

    // =========================================================================
    // 14. Stock Adjustment Audit History Modal
    // =========================================================================
    $(document).off('click', '.js-btn-stock-history').on('click', '.js-btn-stock-history', function(e) {
        e.preventDefault();
        const bookId = $(this).data('id');
        const bookTitle = $(this).data('title') || 'Book';
        const csrf = $('input[name="csrf_token"]').first().val() || $('meta[name="csrf-token"]').attr('content') || '';

        $('#stockHistoryBookTitle').text(bookTitle);
        const stockHistoryBody = document.getElementById('stockHistoryTableBody');
        if (window.SAOperationalLoaders) window.SAOperationalLoaders.showLibraryStockHistoryRows(stockHistoryBody);
        else if (window.SASkeleton) window.SASkeleton.showRows(stockHistoryBody, 7, 'Loading stock audit history', 5);

        const modalEl = document.getElementById('stockHistoryModal');
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();

        $.post(getEndpoint('library_books.php'), {
            action: 'get_stock_history',
            book_id: bookId,
            csrf_token: csrf
        }, function(resp) {
            if (window.SAOperationalLoaders) window.SAOperationalLoaders.hideTableRows(stockHistoryBody);
            else if (window.SASkeleton) window.SASkeleton.hideRows(stockHistoryBody);
            if (resp.success && Array.isArray(resp.history)) {
                if (resp.history.length === 0) {
                    $('#stockHistoryTableBody').html(`
                        <tr>
                            <td colspan="7" class="lib-modal-empty-state text-center">
                                <div class="lib-modal-empty-icon"><i class="ti ti-history"></i></div>
                                <strong>No Stock Movements Yet</strong>
                                <span>No prior stock movement entries recorded for this title.</span>
                            </td>
                        </tr>
                    `);
                    return;
                }

                let html = '';
                resp.history.forEach(row => {
                    let modeBadge = 'bg-light text-dark';
                    let deltaSign = '+';
                    let deltaBadge = 'bg-success-subtle text-success border border-success-subtle';

                    if (row.adjustment_mode === 'deduct') {
                        modeBadge = 'bg-danger-subtle text-danger border border-danger-subtle';
                        deltaSign = '-';
                        deltaBadge = 'bg-danger-subtle text-danger border border-danger-subtle';
                    } else if (row.adjustment_mode === 'add') {
                        modeBadge = 'bg-success-subtle text-success border border-success-subtle';
                    } else if (row.adjustment_mode === 'set') {
                        modeBadge = 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';
                        deltaSign = '';
                        deltaBadge = 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';
                    } else if (row.adjustment_mode === 'import') {
                        modeBadge = 'bg-info-subtle text-info border border-info-subtle';
                    } else if (row.adjustment_mode === 'initial') {
                        modeBadge = 'bg-primary-subtle text-primary border border-primary-subtle';
                    }

                    const dt = row.created_at ? row.created_at.substring(0, 16) : '';
                    html += `
                        <tr>
                            <td class="text-muted small">${escapeHtml(dt)}</td>
                            <td><span class="badge ${modeBadge} rounded-pill px-2.5 py-1 text-uppercase fw-bold">${escapeHtml(row.adjustment_mode)}</span></td>
                            <td class="text-center"><span class="badge ${deltaBadge} rounded-pill px-2.5 py-1 fw-bold">${deltaSign}${row.quantity_adjusted}</span></td>
                            <td><span class="text-muted">${row.previous_total_qty}</span> &rarr; <strong class="text-dark">${row.new_total_qty}</strong></td>
                            <td><span class="text-muted">${row.previous_available_qty}</span> &rarr; <strong class="text-dark">${row.new_available_qty}</strong></td>
                            <td class="text-dark small">${escapeHtml(row.reason)}</td>
                            <td class="text-muted small">${escapeHtml(row.adjusted_by)}</td>
                        </tr>
                    `;
                });
                $('#stockHistoryTableBody').html(html);
            } else {
                $('#stockHistoryTableBody').html(`
                    <tr>
                        <td colspan="7" class="text-center py-4 text-danger">
                            <i class="ti ti-alert-triangle me-1"></i> Failed to load stock history.
                        </td>
                    </tr>
                `);
            }
        }, 'json').fail(function() {
            if (window.SAOperationalLoaders) window.SAOperationalLoaders.hideTableRows(stockHistoryBody);
            else if (window.SASkeleton) window.SASkeleton.hideRows(stockHistoryBody);
            $('#stockHistoryTableBody').html(`
                <tr>
                    <td colspan="7" class="text-center py-4 text-danger">
                        <i class="ti ti-plug me-1"></i> Server connection failed.
                    </td>
                </tr>
            `);
        });
    });

    // =========================================================================
    // 15. Reservation Queue & History Audit Trail Modals
    // =========================================================================
    let activeQueueBookId = 0;
    let activeQueueBookTitle = '';

    function loadReservationQueue(bookId, bookTitle) {
        activeQueueBookId = bookId;
        if (bookTitle) activeQueueBookTitle = bookTitle;
        const csrf = $('input[name="csrf_token"]').first().val() || $('meta[name="csrf-token"]').attr('content') || '';

        if (activeQueueBookTitle) $('#resvQueueBookTitle').text(activeQueueBookTitle);
        const queueBody = document.getElementById('resvQueueTableBody');
        if (window.SAOperationalLoaders) window.SAOperationalLoaders.showLibraryReservationQueueRows(queueBody);
        else if (window.SASkeleton) window.SASkeleton.showRows(queueBody, 7, 'Loading reservation queue', 5);

        $.post(getEndpoint('library_books.php'), {
            action: 'get_reservation_queue',
            book_id: bookId,
            csrf_token: csrf
        }, function(resp) {
            if (window.SAOperationalLoaders) window.SAOperationalLoaders.hideTableRows(queueBody);
            else if (window.SASkeleton) window.SASkeleton.hideRows(queueBody);
            if (resp.success && Array.isArray(resp.queue)) {
                $('#resvQueueCountBadge').text(`${resp.queue.length} in Queue`);
                if (resp.queue.length > 0) {
                    const first = resp.queue[0];
                    $('#resvQueueAvailableBadge').text(`${first.available_qty} / ${first.total_qty} Available`);
                    if (first.book_title && !activeQueueBookTitle) {
                        activeQueueBookTitle = first.book_title;
                        $('#resvQueueBookTitle').text(first.book_title);
                    }
                } else {
                    $('#resvQueueAvailableBadge').text('0 Available');
                }

                if (resp.queue.length === 0) {
                    $('#resvQueueTableBody').html(`
                        <tr>
                            <td colspan="7" class="text-center py-5">
                                <div class="lib-empty-icon mb-3" style="width:60px;height:60px;font-size:1.75rem;margin:0 auto;display:flex;align-items:center;justify-content:center;border-radius:50%;background:#ecfdf5;color:#059669;">
                                    <i class="ti ti-circle-check"></i>
                                </div>
                                <h6 class="fw-bold text-dark mb-1">No Active Reservations</h6>
                                <p class="text-muted small mb-0">No patrons are currently waiting or holding a copy for this book.</p>
                            </td>
                        </tr>
                    `);
                    return;
                }

                let html = '';
                resp.queue.forEach(row => {
                    let statusBadge = '';
                    let holdingCol = '<span class="text-muted small">Pending availability</span>';

                    if (row.status === 'notified') {
                        if (row.is_expired) {
                            statusBadge = '<span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2.5 py-1 rounded-pill fw-bold"><i class="ti ti-clock-off me-1"></i>Hold Expired</span>';
                            holdingCol = '<span class="text-danger fw-bold small"><i class="ti ti-alert-triangle me-1"></i>Expired</span>';
                        } else {
                            statusBadge = '<span class="badge bg-success-subtle text-success border border-success-subtle px-2.5 py-1 rounded-pill fw-bold"><i class="ti ti-bell-ringing me-1"></i>Ready for Pickup</span>';
                            const expSub = row.expires_at ? `<div class="text-muted extra-small" style="font-size:0.75rem;">Expires: ${escapeHtml(row.expires_at.substring(0, 16))}</div>` : '';
                            holdingCol = `<div class="text-success fw-bold small"><i class="ti ti-hourglass-empty me-1"></i>${row.hours_remaining}h left</div>${expSub}`;
                        }
                    } else {
                        statusBadge = '<span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2.5 py-1 rounded-pill fw-bold"><i class="ti ti-clock me-1"></i>Waiting (FIFO)</span>';
                    }

                    const dt = row.reservation_date ? row.reservation_date.substring(0, 16) : '—';
                    const roleBadge = row.borrower_type === 'student'
                        ? '<span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-0.5 rounded-pill small"><i class="ti ti-school me-1"></i>Student</span>'
                        : '<span class="badge px-2 py-0.5 rounded-pill small" style="background:#f3e8ff;color:#7e22ce;border:1px solid #e9d5ff;"><i class="ti ti-user me-1"></i>Staff</span>';

                    const contactHtml = row.borrower_type === 'student'
                        ? `<div class="text-dark small fw-semibold">${escapeHtml(row.roll_number || 'N/A')}</div><div class="text-muted small">${escapeHtml(row.requester_email || (row.dept_name || ''))}</div>`
                        : `<div class="text-dark small">${escapeHtml(row.requester_email || 'No email')}</div>`;

                    html += `
                        <tr>
                            <td class="text-center"><span class="badge bg-light text-dark border px-2.5 py-1 rounded-pill fw-bold">#${row.queue_position}</span></td>
                            <td>
                                <strong class="text-dark d-block">${escapeHtml(row.requester_name)}</strong>
                                ${roleBadge}
                            </td>
                            <td>${contactHtml}</td>
                            <td class="text-muted small">${escapeHtml(dt)}</td>
                            <td>${statusBadge}</td>
                            <td>${holdingCol}</td>
                            <td class="text-end pe-3">
                                <button type="button" class="btn btn-sm btn-outline-danger py-1 px-3 rounded-pill js-btn-cancel-resv fw-bold"
                                   data-id="${row.id}"
                                   data-patron="${escapeHtml(row.requester_name)}"
                                   title="Cancel Reservation">
                                    <i class="ti ti-x me-1"></i> Cancel
                                </button>
                            </td>
                        </tr>
                    `;
                });
                $('#resvQueueTableBody').html(html);
            } else {
                $('#resvQueueTableBody').html(`
                    <tr>
                        <td colspan="7" class="text-center py-4 text-danger">
                            <i class="ti ti-alert-triangle me-1"></i> Failed to load reservation queue.
                        </td>
                    </tr>
                `);
            }
        }, 'json').fail(function() {
            if (window.SAOperationalLoaders) window.SAOperationalLoaders.hideTableRows(queueBody);
            else if (window.SASkeleton) window.SASkeleton.hideRows(queueBody);
            $('#resvQueueTableBody').html(`
                <tr>
                    <td colspan="7" class="text-center py-4 text-danger">
                        <i class="ti ti-plug me-1"></i> Server connection failed.
                    </td>
                </tr>
            `);
        });
    }

    function loadReservationHistory(bookId, bookTitle) {
        activeQueueBookId = bookId;
        if (bookTitle) activeQueueBookTitle = bookTitle;
        const csrf = $('input[name="csrf_token"]').first().val() || $('meta[name="csrf-token"]').attr('content') || '';

        if (activeQueueBookTitle) $('#resvHistoryBookTitle').text(activeQueueBookTitle);
        const historyBody = document.getElementById('resvHistoryTableBody');
        if (window.SAOperationalLoaders) window.SAOperationalLoaders.showLibraryReservationHistoryRows(historyBody);
        else if (window.SASkeleton) window.SASkeleton.showRows(historyBody, 6, 'Loading reservation history', 5);

        $.post(getEndpoint('library_books.php'), {
            action: 'get_reservation_history',
            book_id: bookId,
            csrf_token: csrf
        }, function(resp) {
            if (window.SAOperationalLoaders) window.SAOperationalLoaders.hideTableRows(historyBody);
            else if (window.SASkeleton) window.SASkeleton.hideRows(historyBody);
            if (resp.success && Array.isArray(resp.history)) {
                if (resp.history.length > 0 && resp.history[0].book_title && !activeQueueBookTitle) {
                    activeQueueBookTitle = resp.history[0].book_title;
                    $('#resvHistoryBookTitle').text(activeQueueBookTitle);
                }

                if (resp.history.length === 0) {
                    $('#resvHistoryTableBody').html(`
                        <tr>
                            <td colspan="6" class="text-center py-5">
                                <div class="lib-empty-icon mb-3" style="width:60px;height:60px;font-size:1.75rem;margin:0 auto;display:flex;align-items:center;justify-content:center;border-radius:50%;background:#f1f5f9;color:#64748b;">
                                    <i class="ti ti-notes-off"></i>
                                </div>
                                <h6 class="fw-bold text-dark mb-1">No Reservation History</h6>
                                <p class="text-muted small mb-0">No historical or active reservation records found for this catalog entry.</p>
                            </td>
                        </tr>
                    `);
                    return;
                }

                let html = '';
                resp.history.forEach(row => {
                    let statusBadge = '';
                    const st = row.display_status || row.status;

                    if (st === 'waiting') {
                        statusBadge = '<span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2.5 py-1 rounded-pill fw-bold"><i class="ti ti-clock me-1"></i>Waiting</span>';
                    } else if (st === 'notified') {
                        statusBadge = '<span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2.5 py-1 rounded-pill fw-bold"><i class="ti ti-bell-ringing me-1"></i>Notified / Holding</span>';
                    } else if (st === 'fulfilled') {
                        statusBadge = '<span class="badge bg-success-subtle text-success border border-success-subtle px-2.5 py-1 rounded-pill fw-bold"><i class="ti ti-check me-1"></i>Fulfilled / Issued</span>';
                    } else if (st === 'expired_released') {
                        statusBadge = '<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2.5 py-1 rounded-pill fw-bold"><i class="ti ti-clock-off me-1"></i>Expired / Released</span>';
                    } else if (st === 'cancelled') {
                        statusBadge = '<span class="badge bg-light text-muted border px-2.5 py-1 rounded-pill fw-bold"><i class="ti ti-x me-1"></i>Cancelled</span>';
                    } else {
                        statusBadge = `<span class="badge bg-light text-dark border px-2.5 py-1 rounded-pill fw-bold">${escapeHtml(st)}</span>`;
                    }

                    const dt = row.reservation_date ? row.reservation_date.substring(0, 16) : '—';
                    const notDt = row.notified_at ? row.notified_at.substring(0, 16) : '<span class="text-muted">—</span>';
                    const expDt = row.expires_at ? row.expires_at.substring(0, 16) : '<span class="text-muted">—</span>';

                    const roleBadge = row.borrower_type === 'student'
                        ? '<span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-0.5 rounded-pill small"><i class="ti ti-school me-1"></i>Student</span>'
                        : '<span class="badge px-2 py-0.5 rounded-pill small" style="background:#f3e8ff;color:#7e22ce;border:1px solid #e9d5ff;"><i class="ti ti-user me-1"></i>Staff</span>';

                    const contactHtml = row.borrower_type === 'student'
                        ? `<div class="text-dark small fw-semibold">${escapeHtml(row.roll_number || 'N/A')}</div><div class="text-muted small">${escapeHtml(row.requester_email || (row.dept_name || ''))}</div>`
                        : `<div class="text-dark small">${escapeHtml(row.requester_email || 'No email')}</div>`;

                    html += `
                        <tr>
                            <td class="text-muted small">${escapeHtml(dt)}</td>
                            <td>
                                <strong class="text-dark d-block">${escapeHtml(row.requester_name)}</strong>
                                ${roleBadge}
                            </td>
                            <td>${contactHtml}</td>
                            <td>${statusBadge}</td>
                            <td class="text-muted small">${notDt}</td>
                            <td class="text-muted small">${expDt}</td>
                        </tr>
                    `;
                });
                $('#resvHistoryTableBody').html(html);
            } else {
                $('#resvHistoryTableBody').html(`
                    <tr>
                        <td colspan="6" class="text-center py-4 text-danger">
                            <i class="ti ti-alert-triangle me-1"></i> Failed to load reservation history.
                        </td>
                    </tr>
                `);
            }
        }, 'json').fail(function() {
            if (window.SAOperationalLoaders) window.SAOperationalLoaders.hideTableRows(historyBody);
            else if (window.SASkeleton) window.SASkeleton.hideRows(historyBody);
            $('#resvHistoryTableBody').html(`
                <tr>
                    <td colspan="6" class="text-center py-4 text-danger">
                        <i class="ti ti-plug me-1"></i> Server connection failed.
                    </td>
                </tr>
            `);
        });
    }

    $(document).off('click', '.js-btn-resv-queue').on('click', '.js-btn-resv-queue', function(e) {
        e.preventDefault();
        const bookId = $(this).data('id');
        const bookTitle = $(this).data('title') || 'Book';

        const modalEl = document.getElementById('reservationQueueModal');
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();

        loadReservationQueue(bookId, bookTitle);
    });

    $(document).off('click', '.js-btn-resv-history').on('click', '.js-btn-resv-history', function(e) {
        e.preventDefault();
        const bookId = $(this).data('id');
        const bookTitle = $(this).data('title') || 'Book';

        const modalEl = document.getElementById('reservationHistoryModal');
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();

        loadReservationHistory(bookId, bookTitle);
    });

    $(document).off('click', '.js-btn-switch-to-history').on('click', '.js-btn-switch-to-history', function(e) {
        e.preventDefault();
        const qModalEl = document.getElementById('reservationQueueModal');
        if (qModalEl) {
            const qModal = bootstrap.Modal.getInstance(qModalEl);
            if (qModal) qModal.hide();
        }

        const hModalEl = document.getElementById('reservationHistoryModal');
        const hModal = bootstrap.Modal.getOrCreateInstance(hModalEl);
        hModal.show();

        loadReservationHistory(activeQueueBookId, activeQueueBookTitle);
    });

    $(document).off('click', '.js-btn-switch-to-queue').on('click', '.js-btn-switch-to-queue', function(e) {
        e.preventDefault();
        const hModalEl = document.getElementById('reservationHistoryModal');
        if (hModalEl) {
            const hModal = bootstrap.Modal.getInstance(hModalEl);
            if (hModal) hModal.hide();
        }

        const qModalEl = document.getElementById('reservationQueueModal');
        const qModal = bootstrap.Modal.getOrCreateInstance(qModalEl);
        qModal.show();

        loadReservationQueue(activeQueueBookId, activeQueueBookTitle);
    });

    $(document).off('click', '.js-btn-cancel-resv').on('click', '.js-btn-cancel-resv', function(e) {
        e.preventDefault();
        const resvId = $(this).data('id');
        const patron = $(this).data('patron') || 'patron';
        const csrf = $('input[name="csrf_token"]').first().val() || $('meta[name="csrf-token"]').attr('content') || '';

        const doCancel = function() {
            $.post(getEndpoint('library_books.php'), {
                action: 'cancel_reservation',
                reservation_id: resvId,
                reason: 'Staff cancelled reservation',
                csrf_token: csrf
            }, function(resp) {
                if (resp.success) {
                    notify(resp.message, 'success');
                    if (activeQueueBookId > 0) {
                        loadReservationQueue(activeQueueBookId);
                    }
                } else {
                    notify(resp.message || 'Could not cancel reservation.', 'danger');
                }
            }, 'json').fail(function() {
                notify('Server connection failed.', 'danger');
            });
        };

        if (typeof smartConfirm === 'function') {
            smartConfirm('Cancel Reservation', `Cancel reservation for ${patron}?`, doCancel);
        } else {
            doCancel();
        }
    });

    function escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }
})();
