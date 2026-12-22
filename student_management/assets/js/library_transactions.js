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
    $(document).off('keydown', '#txSearchInput').on('keydown', '#txSearchInput', function(e) {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        const search = $(this).val();
        const status = getActiveStatus();
        const perPage = $('#txPerPageSelect').val();
        loadTxList(1, status, search, perPage);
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

    $(document).off('click', '[data-library-action="reset-transaction-filters"]').on('click', '[data-library-action="reset-transaction-filters"]', function() {
        document.querySelectorAll('[data-transaction-filter-default]').forEach((field) => {
            field.value = field.dataset.transactionFilterDefault || '';
        });
        loadTxList(1, '', '', 10);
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
                allowClear: true,
                minimumInputLength: 2,
                ajax: {
                    url: getEndpoint('library_transactions.php'),
                    type: 'POST',
                    dataType: 'json',
                    delay: 250,
                    data: function(params) {
                        return {
                            action: 'search_issue_options',
                            option_type: $el.data('option-type'),
                            q: params.term || '',
                            csrf_token: getDeskCsrf()
                        };
                    },
                    processResults: function(resp) {
                        return { results: resp && resp.success && Array.isArray(resp.results) ? resp.results : [] };
                    },
                    cache: true
                }
            });
        });
    }

    $(document).off('shown.bs.modal', '#issueBookModal').on('shown.bs.modal', '#issueBookModal', function() {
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

    // 6b. Renew Book Modal Populate
    $(document).off('click', '.js-btn-renew-book').on('click', '.js-btn-renew-book', function(e) {
        e.preventDefault();
        const d = $(this).data();
        $('#renew_tx_id').val(d.id);
        $('#renew_book_title').text(d.title);
        $('#renew_borrower_name').text(d.borrower);
        $('#renew_current_due_date').text(d.due || 'N/A');
        $('#renew_extension_days').val('14');
        $('#renew_notes').val('');

        if (d.isOverdue == '1') {
            const days = parseInt(d.overdueDays) || 1;
            const suggestedFine = (days * 20).toFixed(2);
            $('#renew_fine_amount').val(suggestedFine);
            $('#renewOverdueWarningText').text(`Book is ${days} day(s) overdue. Accrued late fine of Rs. ${suggestedFine} will be billed to borrower.`);
            $('#renewOverdueWarningBox').show();
            $('#renewFineInputRow').show();
        } else {
            $('#renew_fine_amount').val('0.00');
            $('#renewOverdueWarningBox').hide();
            $('#renewFineInputRow').hide();
        }

        const modal = new bootstrap.Modal(document.getElementById('renewBookModal'));
        modal.show();
    });

    // 7. Mark Lost / Report Damage Modal Populate
    $(document).off('click', '.js-btn-mark-lost').on('click', '.js-btn-mark-lost', function(e) {
        e.preventDefault();
        const d = $(this).data();
        $('#lost_tx_id').val(d.id);
        $('#lost_book_title').text(d.title || 'Book');
        $('#lost_borrower_name').text(d.borrower || 'Borrower');

        const price = parseFloat(d.price) || 0;
        if (price > 0) {
            $('#lost_penalty_fee_input').val(price.toFixed(2));
            $('#lost_catalog_price_val').text(`Rs. ${price.toFixed(2)}`);
            $('#lost_catalog_price_line').show();
            $('#lost_suggested_price_badge').text(`Catalog: Rs. ${price.toFixed(2)}`);
        } else {
            $('#lost_penalty_fee_input').val('');
            $('#lost_catalog_price_line').hide();
            $('#lost_suggested_price_badge').text('');
        }

        $('#lost_notes_input').val('');
        $('#lost_condition_mode').val('irreparable');
        $('#lost_form_action').val('mark_lost');
        $('#saveMarkLostBtn').html('<i class="ti ti-ban me-1"></i> Confirm Lost & Bill');

        if (d.borrowerType === 'staff') {
            $('#lost_invoice_notice').text('Staff penalty recorded in audit log (no student fee invoice generated).');
        } else {
            $('#lost_invoice_notice').text('For student borrowers, an official receivable fee invoice will be automatically generated.');
        }

        const modal = new bootstrap.Modal(document.getElementById('markLostModal'));
        modal.show();
    });

    $(document).off('change', '#lost_condition_mode').on('change', '#lost_condition_mode', function() {
        const mode = $(this).val();
        if (mode === 'repairable') {
            $('#lost_form_action').val('report_damage');
            $('#saveMarkLostBtn').removeClass('btn-danger').addClass('btn-warning').html('<i class="ti ti-tool me-1"></i> Confirm Damage Fine');
        } else {
            $('#lost_form_action').val('mark_lost');
            $('#saveMarkLostBtn').removeClass('btn-warning').addClass('btn-danger').html('<i class="ti ti-ban me-1"></i> Confirm Lost & Bill');
        }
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

    // 9b. Renew Book Form Submit
    $(document).off('submit', '#renewBookForm').on('submit', '#renewBookForm', function(e) {
        e.preventDefault();
        const btn = $('#saveRenewBookBtn');
        const orig = btn.html();
        btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Renewing...');

        $.post(getEndpoint('library_transactions.php'), $(this).serialize(), function(resp) {
            btn.prop('disabled', false).html(orig);
            if (resp.success) {
                const modalEl = document.getElementById('renewBookModal');
                const modal = bootstrap.Modal.getInstance(modalEl);
                if (modal) modal.hide();
                notify(resp.message, 'success');
                if (typeof loadModule === 'function') loadModule('library_transactions.php');
                else window.location.reload();
            } else {
                notify(resp.message || 'Renewal failed', 'danger');
            }
        }, 'json').fail(function() {
            btn.prop('disabled', false).html(orig);
            notify('Server connection failed.', 'danger');
        });
    });

    // 10. Mark Lost / Report Damage Form Submit
    $(document).off('submit', '#markLostForm').on('submit', '#markLostForm', function(e) {
        e.preventDefault();
        const form = $(this);
        const feeVal = parseFloat($('#lost_penalty_fee_input').val()) || 0;
        const mode = $('#lost_condition_mode').val();
        const promptMsg = mode === 'repairable'
            ? `Assess a damage fine of PKR ${feeVal.toFixed(2)} and return this book copy to circulation?`
            : `Write off this lost/damaged copy from inventory and bill PKR ${feeVal.toFixed(2)}?`;

        function doSubmit() {
            const btn = $('#saveMarkLostBtn');
            const orig = btn.html();
            btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1"></i> Updating...');

            $.post(getEndpoint('library_transactions.php'), form.serialize(), function(resp) {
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
        }

        if (typeof smartConfirm === 'function') {
            smartConfirm(promptMsg, doSubmit);
        } else {
            doSubmit();
        }
    });

    // 11. Export to CSV/PDF
    $(document).off('click', '[data-library-action="export"][data-source="library_transactions"]').on('click', '[data-library-action="export"][data-source="library_transactions"]', function(e) {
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

    // =========================================================================
    // 12. Circulation Desk Scanner Workstation (Milestone 4)
    // =========================================================================
    let resolvedDeskBook = null;
    let resolvedDeskBorrower = null;

    function getDeskCsrf() {
        return $('input[name="csrf_token"]').first().val() || $('meta[name="csrf-token"]').attr('content') || '';
    }

    function updateDeskIssueState() {
        const btn = $('#btnDeskQuickIssue');
        const note = $('#deskIssueValidationNote');

        if (!resolvedDeskBook && !resolvedDeskBorrower) {
            btn.prop('disabled', true);
            note.html('<span class="text-muted">Scan both a book and a patron to enable quick checkout.</span>');
            return;
        }

        if (!resolvedDeskBook) {
            btn.prop('disabled', true);
            note.html('<span class="text-warning"><i class="fas fa-barcode me-1"></i> Scan or enter a book ISBN / barcode to proceed.</span>');
            return;
        }

        if (!resolvedDeskBorrower) {
            btn.prop('disabled', true);
            note.html('<span class="text-warning"><i class="fas fa-id-card me-1"></i> Scan or enter patron ID / roll number to proceed.</span>');
            return;
        }

        // Check Book Availability
        if (resolvedDeskBook.available_qty <= 0) {
            btn.prop('disabled', true);
            note.html('<span class="text-danger fw-bold"><i class="fas fa-ban me-1"></i> Cannot issue: book is currently out of stock (0 copies).</span>');
            return;
        }

        // Check Borrower Eligibility
        if (!resolvedDeskBorrower.can_borrow) {
            btn.prop('disabled', true);
            const reason = resolvedDeskBorrower.reasons_cannot_borrow && resolvedDeskBorrower.reasons_cannot_borrow[0]
                ? resolvedDeskBorrower.reasons_cannot_borrow[0]
                : 'Patron has reached loan limit or has overdue books.';
            note.html(`<span class="text-danger fw-bold"><i class="fas fa-ban me-1"></i> ${escapeHtml(reason)}</span>`);
            return;
        }

        // Check if borrower already holds this specific book
        if (Array.isArray(resolvedDeskBorrower.active_loans)) {
            const alreadyHolds = resolvedDeskBorrower.active_loans.some(l => parseInt(l.book_id, 10) === resolvedDeskBook.id);
            if (alreadyHolds) {
                btn.prop('disabled', true);
                note.html('<span class="text-danger fw-bold"><i class="fas fa-ban me-1"></i> Patron already has an active loan of this book title.</span>');
                return;
            }
        }

        // All checks passed
        btn.prop('disabled', false);
        note.html('<span class="text-success fw-bold"><i class="fas fa-check-circle me-1"></i> Ready for instant checkout.</span>');
    }

    function resolveDeskBook(code) {
        if (!code || !code.trim()) return;
        const input = $('#deskScanBookInput');
        input.prop('disabled', true);

        $.post(getEndpoint('library_transactions.php'), {
            action: 'scan_resolve_book',
            code: code.trim(),
            csrf_token: getDeskCsrf()
        }, function(resp) {
            input.prop('disabled', false).focus();
            if (resp.success && resp.found && resp.book) {
                resolvedDeskBook = resp.book;
                $('#deskBookEmptyState').hide();
                $('#deskBookResolvedState').fadeIn(150);

                $('#deskBookTitle').text(resp.book.title);
                $('#deskBookAuthor').text(`${resp.book.author} (${resp.book.publish_year || 'N/A'})`);
                $('#deskBookIsbn').text(resp.book.isbn);
                $('#deskBookRack').text(resp.book.location_rack);
                $('#deskBookCategory').text(resp.book.category);

                let badgeClass = 'bg-success-subtle text-success border border-success-subtle';
                let badgeText = `${resp.book.available_qty} / ${resp.book.total_qty} in Stock`;
                if (resp.book.stock_status === 'out_of_stock') {
                    badgeClass = 'bg-danger-subtle text-danger border border-danger-subtle';
                    badgeText = `Out of Stock (0 / ${resp.book.total_qty})`;
                } else if (resp.book.stock_status === 'low_stock') {
                    badgeClass = 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';
                    badgeText = `Low Stock (${resp.book.available_qty} / ${resp.book.total_qty})`;
                }
                $('#deskBookStockBadge').attr('class', `badge ${badgeClass}`).text(badgeText);

                if (Array.isArray(resp.reservation_queue) && resp.reservation_queue.length > 0) {
                    const first = resp.reservation_queue[0];
                    $('#deskBookReservationText').text(`${resp.reservation_queue.length} patron(s) in reservation queue. Next in line: ${first.requester_name}`);
                    $('#deskBookReservationAlert').show();
                } else {
                    $('#deskBookReservationAlert').hide();
                }

                notify(`Book resolved: "${resp.book.title}"`, 'success');
            } else {
                resolvedDeskBook = null;
                $('#deskBookResolvedState').hide();
                $('#deskBookEmptyState').show();
                notify(resp.message || 'Book barcode not found in catalog.', 'danger');
            }
            updateDeskIssueState();
        }, 'json').fail(function() {
            input.prop('disabled', false).focus();
            notify('Server connection failed while resolving book.', 'danger');
        });
    }

    function resolveDeskBorrower(code) {
        if (!code || !code.trim()) return;
        const input = $('#deskScanBorrowerInput');
        input.prop('disabled', true);

        $.post(getEndpoint('library_transactions.php'), {
            action: 'scan_resolve_borrower',
            code: code.trim(),
            csrf_token: getDeskCsrf()
        }, function(resp) {
            input.prop('disabled', false).focus();
            if (resp.success && resp.found && resp.borrower) {
                resolvedDeskBorrower = resp;
                $('#deskBorrowerEmptyState').hide();
                $('#deskBorrowerResolvedState').fadeIn(150);

                $('#deskBorrowerName').text(resp.borrower.name);
                $('#deskBorrowerSubtext').text(`${capitalizeFirst(resp.borrower_type)} • ${resp.borrower.department || resp.borrower.class_info || 'General'}`);
                $('#deskBorrowerIdentifierBadge').text(`ID: ${resp.borrower.identifier}`);
                $('#deskBorrowerEmailBadge').text(`Email: ${resp.borrower.email}`);

                $('#deskBorrowerLoansBadge').text(`${resp.active_loans_count} / ${resp.max_loans_allowed} Active Loans`);

                if (resp.overdue_count > 0) {
                    $('#deskBorrowerOverdueText').text(`Patron has ${resp.overdue_count} overdue book(s)! Return required.`);
                    $('#deskBorrowerOverdueAlert').show();
                } else {
                    $('#deskBorrowerOverdueAlert').hide();
                }

                // Render Active Loans
                if (Array.isArray(resp.active_loans) && resp.active_loans.length > 0) {
                    let loansHtml = '';
                    resp.active_loans.forEach(loan => {
                        const statusBadge = loan.is_overdue
                            ? `<span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-0.5">${loan.overdue_days}d Overdue</span>`
                            : `<span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-0.5">Active</span>`;

                        loansHtml += `
                            <tr>
                                <td><strong class="text-dark">${escapeHtml(loan.title)}</strong></td>
                                <td class="text-muted small">${escapeHtml(loan.isbn || 'N/A')}</td>
                                <td class="text-muted small">${loan.issue_date}</td>
                                <td class="text-muted small">${loan.due_date}</td>
                                <td>${statusBadge}</td>
                                <td class="text-end pe-3">
                                    <button type="button" class="btn btn-sm btn-outline-success py-0.5 px-2.5 rounded-pill js-btn-desk-quick-return"
                                       data-id="${loan.id}"
                                       data-title="${escapeHtml(loan.title)}"
                                       data-overdue="${loan.is_overdue ? '1' : '0'}"
                                       data-overdue-days="${loan.overdue_days || 0}">
                                        <i class="fas fa-undo me-1"></i> Return
                                    </button>
                                </td>
                            </tr>
                        `;
                    });
                    $('#deskPatronLoansTableBody').html(loansHtml);
                    $('#deskPatronLoansCount').text(`${resp.active_loans.length} active loan(s)`);
                    $('#deskPatronLoansSection').slideDown(150);
                } else {
                    $('#deskPatronLoansTableBody').html('');
                    $('#deskPatronLoansSection').slideUp(150);
                }

                notify(`Patron resolved: "${resp.borrower.name}"`, 'success');
            } else {
                resolvedDeskBorrower = null;
                $('#deskBorrowerResolvedState').hide();
                $('#deskBorrowerEmptyState').show();
                $('#deskPatronLoansSection').slideUp(150);
                notify(resp.message || 'Patron identifier not found.', 'danger');
            }
            updateDeskIssueState();
        }, 'json').fail(function() {
            input.prop('disabled', false).focus();
            notify('Server connection failed while resolving borrower.', 'danger');
        });
    }

    // Keydown listeners for scanner inputs (Enter triggers scan resolution)
    $(document).off('keydown', '#deskScanBookInput').on('keydown', '#deskScanBookInput', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            resolveDeskBook($(this).val());
        }
    });

    $(document).off('keydown', '#deskScanBorrowerInput').on('keydown', '#deskScanBorrowerInput', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            resolveDeskBorrower($(this).val());
        }
    });

    // Clear buttons
    $(document).off('click', '#btnDeskClearBook').on('click', '#btnDeskClearBook', function(e) {
        e.preventDefault();
        $('#deskScanBookInput').val('').focus();
        resolvedDeskBook = null;
        $('#deskBookResolvedState').hide();
        $('#deskBookEmptyState').show();
        updateDeskIssueState();
    });

    $(document).off('click', '#btnDeskClearBorrower').on('click', '#btnDeskClearBorrower', function(e) {
        e.preventDefault();
        $('#deskScanBorrowerInput').val('').focus();
        resolvedDeskBorrower = null;
        $('#deskBorrowerResolvedState').hide();
        $('#deskBorrowerEmptyState').show();
        $('#deskPatronLoansSection').slideUp(150);
        updateDeskIssueState();
    });

    // Fast-Track Return within Desk Modal
    $(document).off('click', '.js-btn-desk-quick-return').on('click', '.js-btn-desk-quick-return', function(e) {
        e.preventDefault();
        const txId = $(this).data('id');
        const title = $(this).data('title');
        const isOverdue = $(this).data('overdue') === '1';
        const overdueDays = parseInt($(this).data('overdue-days'), 10) || 0;
        let fine = 0.00;
        if (isOverdue && overdueDays > 0) {
            fine = (overdueDays * 20.00).toFixed(2);
        }

        const doReturn = function() {
            $.post(getEndpoint('library_transactions.php'), {
                action: 'quick_desk_return',
                transaction_id: txId,
                fine_amount: fine,
                csrf_token: getDeskCsrf()
            }, function(resp) {
                if (resp.success) {
                    notify(resp.message, 'success');
                    // Refresh borrower loans if present
                    if (resolvedDeskBorrower && resolvedDeskBorrower.borrower) {
                        resolveDeskBorrower(resolvedDeskBorrower.borrower.identifier || resolvedDeskBorrower.borrower.email);
                    }
                    // Refresh book status if this book was resolved
                    if (resolvedDeskBook) {
                        resolveDeskBook(resolvedDeskBook.isbn || resolvedDeskBook.id);
                    }
                } else {
                    notify(resp.message || 'Return failed.', 'danger');
                }
            }, 'json').fail(function() {
                notify('Server connection failed.', 'danger');
            });
        };

        if (typeof smartConfirm === 'function') {
            const prompt = isOverdue
                ? `Confirm return of "${title}"? Late fine of Rs. ${fine} (${overdueDays} days overdue) will be recorded.`
                : `Confirm return of "${title}"?`;
            smartConfirm('Quick Return', prompt, doReturn);
        } else {
            doReturn();
        }
    });

    // Complete Quick Issue
    $(document).off('click', '#btnDeskQuickIssue').on('click', '#btnDeskQuickIssue', function(e) {
        e.preventDefault();
        if (!resolvedDeskBook || !resolvedDeskBorrower) return;

        const btn = $(this);
        const orig = btn.html();
        btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1.5"></i> Issuing...');

        const dueDate = $('#deskIssueDueDate').val() || '';

        $.post(getEndpoint('library_transactions.php'), {
            action: 'quick_desk_issue',
            book_id: resolvedDeskBook.id,
            borrower_type: resolvedDeskBorrower.borrower_type,
            borrower_id: resolvedDeskBorrower.borrower.id,
            due_date: dueDate,
            csrf_token: getDeskCsrf()
        }, function(resp) {
            btn.prop('disabled', false).html(orig);
            if (resp.success) {
                notify(resp.message, 'success');
                // Clear book scan to prepare for next book
                $('#deskScanBookInput').val('').focus();
                resolvedDeskBook = null;
                $('#deskBookResolvedState').hide();
                $('#deskBookEmptyState').show();

                // Refresh borrower loans to show newly issued book
                if (resolvedDeskBorrower && resolvedDeskBorrower.borrower) {
                    resolveDeskBorrower(resolvedDeskBorrower.borrower.identifier || resolvedDeskBorrower.borrower.email);
                } else {
                    updateDeskIssueState();
                }
            } else {
                notify(resp.message || 'Failed to issue book.', 'danger');
                updateDeskIssueState();
            }
        }, 'json').fail(function() {
            btn.prop('disabled', false).html(orig);
            notify('Server connection failed during issue.', 'danger');
        });
    });

    // Focus book scanner on modal open
    $(document).off('shown.bs.modal', '#scannerDeskModal').on('shown.bs.modal', '#scannerDeskModal', function() {
        $('#deskScanBookInput').focus();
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

    function capitalizeFirst(str) {
        if (!str) return '';
        return str.charAt(0).toUpperCase() + str.slice(1);
    }
})();
