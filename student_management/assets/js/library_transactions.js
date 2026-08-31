/**
 * ScholarAIMS Library Transactions Client Handler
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

    function getActiveStatus() {
        if ($('#txStatusSelect').length) {
            return $('#txStatusSelect').val() || '';
        }
        return $('.lib-cat-pill.active').data('status') || '';
    }

    // 1. Status Filter Dropdown & Tabs
    $(document).off('change', '#txStatusSelect').on('change', '#txStatusSelect', function() {
        const status = $(this).val();
        const search = $('#txSearchInput').val();
        const perPage = $('#txPerPageSelect').val();
        loadTxList(1, status, search, perPage);
    });

    $(document).off('click', '.lib-category-pills [data-status]').on('click', '.lib-category-pills [data-status]', function(e) {
        e.preventDefault();
        const status = $(this).data('status');
        const search = $('#txSearchInput').val();
        const perPage = $('#txPerPageSelect').val();
        loadTxList(1, status, search, perPage);
    });

    // 2. Search Box
    let txSearchTimer = null;
    $(document).off('input', '#txSearchInput').on('input', '#txSearchInput', function() {
        clearTimeout(txSearchTimer);
        const search = $(this).val();
        const status = getActiveStatus();
        const perPage = $('#txPerPageSelect').val();
        txSearchTimer = setTimeout(() => {
            loadTxList(1, status, search, perPage);
        }, 350);
    });

    $(document).off('click', '#clearTxSearchBtn').on('click', '#clearTxSearchBtn', function() {
        const status = getActiveStatus();
        const perPage = $('#txPerPageSelect').val();
        loadTxList(1, status, '', perPage);
    });

    // 3. Per Page
    $(document).off('change', '#txPerPageSelect').on('change', '#txPerPageSelect', function() {
        const search = $('#txSearchInput').val();
        const status = getActiveStatus();
        loadTxList(1, status, search, $(this).val());
    });

    // 4. Pagination
    $(document).off('click', '.js-tx-page-btn').on('click', '.js-tx-page-btn', function(e) {
        e.preventDefault();
        const page = $(this).data('page');
        if (!page) return;
        const search = $('#txSearchInput').val();
        const status = getActiveStatus();
        const perPage = $('#txPerPageSelect').val();
        loadTxList(page, status, search, perPage);
    });

    function loadTxList(page, status, search, perPage) {
        const query = `page=${page}&status=${encodeURIComponent(status || '')}&search=${encodeURIComponent(search || '')}&per_page=${perPage || 10}`;
        const target = getEndpoint(`library_transactions.php?${query}`);
        if (typeof loadModule === 'function') {
            loadModule(`library_transactions.php?${query}`);
        } else {
            window.location.href = target;
        }
    }

    // 5. Select2 Initialization in Issue Modal
    function initIssueModalSelect2() {
        if (typeof $.fn.select2 !== 'function') return;
        $('#issueBookModal .js-select2-library').each(function() {
            const $el = $(this);
            const placeholder = $el.data('placeholder') || 'Type to search...';
            if ($el.hasClass('select2-hidden-accessible')) {
                $el.select2('destroy');
            }
            $el.select2({
                dropdownParent: $('#issueBookModal'),
                width: '100%',
                placeholder: placeholder,
                allowClear: true
            });
        });
    }

    $(document).off('shown.bs.modal', '#issueBookModal').on('shown.bs.modal', '#issueBookModal', function() {
        initIssueModalSelect2();
    });

    $(document).off('hidden.bs.modal', '#issueBookModal').on('hidden.bs.modal', '#issueBookModal', function() {
        $('#issueBookForm')[0].reset();
        $('#issue_book_id, #issue_student_id, #issue_staff_id').val('').trigger('change');
        $('#issue_borrower_type').val('student').trigger('change');
    });

    // 6. Borrower Type Toggle in Issue Modal
    $(document).off('change', '#issue_borrower_type').on('change', '#issue_borrower_type', function() {
        if ($(this).val() === 'staff') {
            $('.js-borrower-student-box').hide();
            $('.js-borrower-staff-box').show();
            $('#issue_student_id').prop('required', false).val('').trigger('change');
            $('#issue_staff_id').prop('required', true);
        } else {
            $('.js-borrower-staff-box').hide();
            $('.js-borrower-student-box').show();
            $('#issue_staff_id').prop('required', false).val('').trigger('change');
            $('#issue_student_id').prop('required', true);
        }
        initIssueModalSelect2();
    });

    // 6. Return Book Modal Populate
    $(document).off('click', '.js-btn-return-book').on('click', '.js-btn-return-book', function(e) {
        e.preventDefault();
        const d = $(this).data();
        $('#return_tx_id').val(d.id);
        $('#return_book_title').text(d.title);
        $('#return_borrower_name').text(d.borrower);
        $('#return_due_date').text(d.due);

        if (d.isOverdue == '1') {
            const days = parseInt(d.overdueDays) || 1;
            const suggestedFine = (days * 20).toFixed(2); // Rs. 20 per day default
            $('#return_fine_amount').val(suggestedFine);
            $('#overdueWarningText').text(`Book is ${days} day(s) overdue. Suggested late fine: Rs. ${suggestedFine}`);
            $('#overdueWarningBox').show();
        } else {
            $('#return_fine_amount').val('0.00');
            $('#overdueWarningBox').hide();
        }

        const modal = new bootstrap.Modal(document.getElementById('returnBookModal'));
        modal.show();
    });

    // 7. Mark Lost Modal Populate
    $(document).off('click', '.js-btn-mark-lost').on('click', '.js-btn-mark-lost', function(e) {
        e.preventDefault();
        const d = $(this).data();
        $('#lost_tx_id').val(d.id);
        $('#lost_book_title').text(d.title);
        $('#lost_borrower_name').text(d.borrower);

        const modal = new bootstrap.Modal(document.getElementById('markLostModal'));
        modal.show();
    });

    // 8. Issue Book Form Submit
    $(document).off('submit', '#issueBookForm').on('submit', '#issueBookForm', function(e) {
        e.preventDefault();
        const btn = $('#saveIssueBookBtn');
        const orig = btn.html();
        btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Processing...');

        $.post(getEndpoint('library_transactions.php'), $(this).serialize(), function(resp) {
            btn.prop('disabled', false).html(orig);
            if (resp.success) {
                const modalEl = document.getElementById('issueBookModal');
                const modal = bootstrap.Modal.getInstance(modalEl);
                if (modal) modal.hide();
                notify(resp.message, 'success');
                if (typeof loadModule === 'function') loadModule('library_transactions.php');
                else window.location.reload();
            } else {
                notify(resp.message || 'Issue failed', 'danger');
            }
        }, 'json').fail(function() {
            btn.prop('disabled', false).html(orig);
            notify('Server connection failed.', 'danger');
        });
    });

    // 9. Return Book Form Submit
    $(document).off('submit', '#returnBookForm').on('submit', '#returnBookForm', function(e) {
        e.preventDefault();
        const btn = $('#saveReturnBookBtn');
        const orig = btn.html();
        btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Processing...');

        $.post(getEndpoint('library_transactions.php'), $(this).serialize(), function(resp) {
            btn.prop('disabled', false).html(orig);
            if (resp.success) {
                const modalEl = document.getElementById('returnBookModal');
                const modal = bootstrap.Modal.getInstance(modalEl);
                if (modal) modal.hide();
                notify(resp.message, 'success');
                if (typeof loadModule === 'function') loadModule('library_transactions.php');
                else window.location.reload();
            } else {
                notify(resp.message || 'Return failed', 'danger');
            }
        }, 'json').fail(function() {
            btn.prop('disabled', false).html(orig);
            notify('Server connection failed.', 'danger');
        });
    });

    // 10. Mark Lost Form Submit
    $(document).off('submit', '#markLostForm').on('submit', '#markLostForm', function(e) {
        e.preventDefault();
        const btn = $('#saveMarkLostBtn');
        const orig = btn.html();
        btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Updating...');

        $.post(getEndpoint('library_transactions.php'), $(this).serialize(), function(resp) {
            btn.prop('disabled', false).html(orig);
            if (resp.success) {
                const modalEl = document.getElementById('markLostModal');
                const modal = bootstrap.Modal.getInstance(modalEl);
                if (modal) modal.hide();
                notify(resp.message, 'success');
                if (typeof loadModule === 'function') loadModule('library_transactions.php');
                else window.location.reload();
            } else {
                notify(resp.message || 'Action failed', 'danger');
            }
        }, 'json').fail(function() {
            btn.prop('disabled', false).html(orig);
            notify('Server connection failed.', 'danger');
        });
    });

    // 11. Export to CSV/PDF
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

        const search = $('#txSearchInput').val() || '';
        const status = getActiveStatus() || '';
        
        addInput('source', source);
        addInput('doc_type', format);
        addInput('csrf_token', csrf);
        addInput('search', search);
        addInput('status', status);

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


