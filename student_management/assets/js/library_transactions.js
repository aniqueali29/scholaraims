/**
 * ScholarAIMS Library Transactions Client Handler
 */

(function() {
    // 1. Status Filter Tabs
    $(document).off('click', '.lib-category-pills a[data-status]').on('click', '.lib-category-pills a[data-status]', function(e) {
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
        const status = $('.lib-category-pills a.active').data('status') || '';
        const perPage = $('#txPerPageSelect').val();
        txSearchTimer = setTimeout(() => {
            loadTxList(1, status, search, perPage);
        }, 350);
    });

    $(document).off('click', '#clearTxSearchBtn').on('click', '#clearTxSearchBtn', function() {
        const status = $('.lib-category-pills a.active').data('status') || '';
        const perPage = $('#txPerPageSelect').val();
        loadTxList(1, status, '', perPage);
    });

    // 3. Per Page
    $(document).off('change', '#txPerPageSelect').on('change', '#txPerPageSelect', function() {
        const search = $('#txSearchInput').val();
        const status = $('.lib-category-pills a.active').data('status') || '';
        loadTxList(1, status, search, $(this).val());
    });

    // 4. Pagination
    $(document).off('click', '.js-tx-page-btn').on('click', '.js-tx-page-btn', function(e) {
        e.preventDefault();
        const page = $(this).data('page');
        if (!page) return;
        const search = $('#txSearchInput').val();
        const status = $('.lib-category-pills a.active').data('status') || '';
        const perPage = $('#txPerPageSelect').val();
        loadTxList(page, status, search, perPage);
    });

    function loadTxList(page, status, search, perPage) {
        const url = `library_transactions.php?page=${page}&status=${encodeURIComponent(status || '')}&search=${encodeURIComponent(search || '')}&per_page=${perPage || 10}`;
        if (typeof loadModule === 'function') {
            loadModule(url);
        } else {
            window.location.href = url;
        }
    }

    // 5. Borrower Type Toggle in Issue Modal
    $(document).off('change', '#issue_borrower_type').on('change', '#issue_borrower_type', function() {
        if ($(this).val() === 'staff') {
            $('.js-borrower-student-box').hide();
            $('.js-borrower-staff-box').show();
            $('#issue_student_id').prop('required', false);
            $('#issue_staff_id').prop('required', true);
        } else {
            $('.js-borrower-staff-box').hide();
            $('.js-borrower-student-box').show();
            $('#issue_staff_id').prop('required', false);
            $('#issue_student_id').prop('required', true);
        }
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
        btn.prop('disabled', true).html('<i class="ti ti-loader ti-spin me-1"></i> Processing...');

        $.post('library_transactions.php', $(this).serialize(), function(resp) {
            btn.prop('disabled', false).html(orig);
            if (resp.success) {
                const modal = bootstrap.Modal.getInstance(document.getElementById('issueBookModal'));
                if (modal) modal.hide();
                if (typeof showToast === 'function') showToast(resp.message, 'success');
                if (typeof loadModule === 'function') loadModule('library_transactions.php');
                else window.location.reload();
            } else {
                if (typeof showToast === 'function') showToast(resp.message || 'Issue failed', 'danger');
                else alert(resp.message || 'Issue failed');
            }
        }, 'json').fail(function() {
            btn.prop('disabled', false).html(orig);
            if (typeof showToast === 'function') showToast('Server connection failed.', 'danger');
        });
    });

    // 9. Return Book Form Submit
    $(document).off('submit', '#returnBookForm').on('submit', '#returnBookForm', function(e) {
        e.preventDefault();
        const btn = $('#saveReturnBookBtn');
        const orig = btn.html();
        btn.prop('disabled', true).html('<i class="ti ti-loader ti-spin me-1"></i> Processing...');

        $.post('library_transactions.php', $(this).serialize(), function(resp) {
            btn.prop('disabled', false).html(orig);
            if (resp.success) {
                const modal = bootstrap.Modal.getInstance(document.getElementById('returnBookModal'));
                if (modal) modal.hide();
                if (typeof showToast === 'function') showToast(resp.message, 'success');
                if (typeof loadModule === 'function') loadModule('library_transactions.php');
                else window.location.reload();
            } else {
                if (typeof showToast === 'function') showToast(resp.message || 'Return failed', 'danger');
                else alert(resp.message || 'Return failed');
            }
        }, 'json').fail(function() {
            btn.prop('disabled', false).html(orig);
            if (typeof showToast === 'function') showToast('Server connection failed.', 'danger');
        });
    });

    // 10. Mark Lost Form Submit
    $(document).off('submit', '#markLostForm').on('submit', '#markLostForm', function(e) {
        e.preventDefault();
        const btn = $('#saveMarkLostBtn');
        const orig = btn.html();
        btn.prop('disabled', true).html('<i class="ti ti-loader ti-spin me-1"></i> Updating...');

        $.post('library_transactions.php', $(this).serialize(), function(resp) {
            btn.prop('disabled', false).html(orig);
            if (resp.success) {
                const modal = bootstrap.Modal.getInstance(document.getElementById('markLostModal'));
                if (modal) modal.hide();
                if (typeof showToast === 'function') showToast(resp.message, 'success');
                if (typeof loadModule === 'function') loadModule('library_transactions.php');
                else window.location.reload();
            } else {
                if (typeof showToast === 'function') showToast(resp.message || 'Action failed', 'danger');
                else alert(resp.message || 'Action failed');
            }
        }, 'json').fail(function() {
            btn.prop('disabled', false).html(orig);
            if (typeof showToast === 'function') showToast('Server connection failed.', 'danger');
        });
    });
})();
