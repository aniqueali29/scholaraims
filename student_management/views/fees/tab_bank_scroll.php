<?php
/**
 * ScholarAIMS - Bank Scroll Reconciliation Tab View
 */
?>
<div class="tab-pane fade <?= $active_tab == 'bank_scroll' ? 'show active' : '' ?>" id="bank_scroll" role="tabpanel">

    <!-- KPI Metric Cards for Bank Scroll -->
    <div class="row g-3 mb-4" data-tour="fees-scroll-kpis">
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100 p-3 bank-kpi-card">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="text-uppercase fw-bold text-muted bank-kpi-label">Total Batches</span>
                    <div class="bank-kpi-icon-wrap bg-primary-subtle text-primary rounded-circle">
                        <i class="fas fa-layer-group"></i>
                    </div>
                </div>
                <div class="d-flex align-items-baseline gap-2">
                    <h3 class="fw-bold mb-0 text-dark bank-kpi-val" id="scrollStatBatches">--</h3>
                    <span class="small text-muted">batches</span>
                </div>
                <div class="small text-muted mt-1 text-truncate">Manual, pasted, and uploaded entries</div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100 p-3 bank-kpi-card">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="text-uppercase fw-bold text-muted bank-kpi-label">Rows Scanned</span>
                    <div class="bank-kpi-icon-wrap bg-info-subtle text-info rounded-circle">
                        <i class="fas fa-file-invoice"></i>
                    </div>
                </div>
                <div class="d-flex align-items-baseline gap-2">
                    <h3 class="fw-bold mb-0 text-dark bank-kpi-val" id="scrollStatTotalRows">--</h3>
                    <span class="small text-muted">entries</span>
                </div>
                <div class="small text-muted mt-1 text-truncate">Total transaction entries</div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100 p-3 bank-kpi-card">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="text-uppercase fw-bold text-muted bank-kpi-label">Reconciled &amp; Posted</span>
                    <div class="bank-kpi-icon-wrap bg-success-subtle text-success rounded-circle">
                        <i class="fas fa-check-circle"></i>
                    </div>
                </div>
                <div class="d-flex align-items-baseline gap-2">
                    <h3 class="fw-bold mb-0 text-success bank-kpi-val" id="scrollStatPosted">--</h3>
                    <span class="small text-muted">cleared</span>
                </div>
                <div class="small text-muted mt-1 text-truncate">Posted to student invoices</div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <button type="button" class="card border-0 shadow-sm rounded-4 h-100 p-3 bank-kpi-card bank-kpi-view-trigger bg-white text-start w-100" data-bank-register-view="suspense" aria-controls="bankSuspenseRegisterCard" aria-label="View payment exceptions and suspense">
                <div class="d-flex align-items-center justify-content-between mb-2">
                    <span class="text-uppercase fw-bold text-muted bank-kpi-label">Exceptions</span>
                    <div class="bank-kpi-icon-wrap bg-danger-subtle text-danger rounded-circle">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                </div>
                <div class="d-flex align-items-baseline gap-2">
                    <h3 class="fw-bold mb-0 text-danger bank-kpi-val" id="scrollStatExceptions">--</h3>
                    <span class="small text-muted">flagged</span>
                </div>
                <div class="small text-muted mt-1 d-flex align-items-center justify-content-between gap-2">
                    <span class="text-truncate">Mismatched or invalid rows</span>
                    <span class="text-danger fw-semibold text-nowrap">View <i class="fas fa-arrow-right ms-1"></i></span>
                </div>
            </button>
        </div>
    </div>

    <!-- Batch Review & Reconciliation Modal (Centered workspace dialog) -->
    <div class="modal fade" id="batchReviewContainer" tabindex="-1" aria-labelledby="reviewBatchFilename" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl modal-fullscreen-lg-down">
            <div class="modal-content border-0 rounded-4 shadow-lg overflow-hidden">
                <div class="modal-header border-bottom py-3 px-4 bank-scroll-review-header bg-white">
                    <div class="d-flex align-items-center gap-3 w-100 flex-wrap">
                        <div class="bank-scroll-icon-box">
                            <i class="fas fa-file-invoice-dollar"></i>
                        </div>
                        <div class="bank-scroll-review-title-wrap flex-grow-1">
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <span class="badge bank-scroll-batch-badge" id="reviewBatchIdBadge">Batch #--</span>
                                <h5 class="mb-0 fw-bold bank-scroll-review-title text-truncate" id="reviewBatchFilename">--</h5>
                            </div>
                            <div class="bank-scroll-review-meta mt-1" id="reviewBatchMeta">
                                <span class="bank-scroll-meta-item"><i class="fas fa-university text-primary opacity-75 me-1"></i><strong>Bank:</strong>&nbsp;--</span>
                                <span class="bank-scroll-meta-dot">•</span>
                                <span class="bank-scroll-meta-item"><i class="far fa-calendar-alt text-primary opacity-75 me-1"></i><strong>Date:</strong>&nbsp;--</span>
                                <span class="bank-scroll-meta-dot">•</span>
                                <span class="bank-scroll-meta-item"><i class="far fa-user text-primary opacity-75 me-1"></i><strong>Uploaded by:</strong>&nbsp;--</span>
                            </div>
                        </div>
                        <button type="button" class="btn-close bank-scroll-close-btn ms-auto" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                </div>

                <div class="bank-scroll-review-toolbar px-4 py-3 border-bottom bg-white">
                    <!-- Top Action Row -->
                    <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap pb-3 mb-3 border-bottom border-light">
                        <div class="d-flex align-items-center gap-2 flex-wrap">
                            <span id="statementApprovalStatus" class="small text-muted" role="status"></span>
                            <?php if (!empty($canApprove)): ?>
                            <button type="button" id="approveStatement" hidden class="btn btn-primary rounded-pill">Approve statement</button>
                            <?php endif; ?>
                            <?php if (!empty($canPost)): ?>
                            <button type="button" class="btn btn-success rounded-pill px-3 py-2 fw-bold shadow-sm bank-scroll-btn-post" id="btnPostBatchMatched" disabled>
                                <i class="fas fa-check-circle me-2"></i>Post All Matched Rows
                            </button>
                            <?php endif; ?>
                            <?php if (!empty($canExport)): ?>
                            <button type="button" class="btn btn-outline-danger rounded-pill px-3 py-2 fw-semibold bank-scroll-btn-exceptions" id="btnDownloadBatchExceptions">
                                <i class="fas fa-download me-2"></i>Download Exceptions CSV
                            </button>
                            <?php endif; ?>
                        </div>
                        <div class="bank-scroll-toolbar-hint text-muted small d-none d-lg-flex align-items-center gap-2">
                            <i class="fas fa-shield-alt text-success"></i>
                            <span>Preview &amp; reconcile payments before posting to ledger</span>
                        </div>
                    </div>

                    <!-- Filter Pills Row -->
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span class="bank-scroll-filter-label text-muted small fw-bold text-uppercase me-1">
                            <i class="fas fa-filter me-1 text-primary"></i>Filter:
                        </span>
                        <div class="bank-scroll-filter-pills d-flex gap-2 flex-wrap">
                            <button type="button" class="btn btn-sm scroll-filter-btn filter-pill-all active" data-status="">
                                All Rows <span class="badge rounded-pill ms-1" id="countFilterAll">0</span>
                            </button>
                            <button type="button" class="btn btn-sm scroll-filter-btn filter-pill-matched" data-status="matched">
                                <i class="fas fa-check-circle me-1 text-success opacity-75"></i>Matched <span class="badge rounded-pill ms-1" id="countFilterMatched">0</span>
                            </button>
                            <button type="button" class="btn btn-sm scroll-filter-btn filter-pill-partial" data-status="partial">
                                <i class="fas fa-adjust me-1 text-info opacity-75"></i>Partial <span class="badge rounded-pill ms-1" id="countFilterPartial">0</span>
                            </button>
                            <button type="button" class="btn btn-sm scroll-filter-btn filter-pill-duplicate" data-status="duplicate">
                                <i class="fas fa-copy me-1 text-warning opacity-75"></i>Duplicate <span class="badge rounded-pill ms-1" id="countFilterDuplicate">0</span>
                            </button>
                            <button type="button" class="btn btn-sm scroll-filter-btn filter-pill-unmatched" data-status="unmatched">
                                <i class="fas fa-question-circle me-1 text-secondary opacity-75"></i>Unmatched <span class="badge rounded-pill ms-1" id="countFilterUnmatched">0</span>
                            </button>
                            <button type="button" class="btn btn-sm scroll-filter-btn filter-pill-invalid" data-status="invalid">
                                <i class="fas fa-exclamation-triangle me-1 text-danger opacity-75"></i>Invalid <span class="badge rounded-pill ms-1" id="countFilterInvalid">0</span>
                            </button>
                            <button type="button" class="btn btn-sm scroll-filter-btn filter-pill-posted" data-status="posted">
                                <i class="fas fa-check-double me-1 text-success opacity-75"></i>Posted <span class="badge rounded-pill ms-1" id="countFilterPosted">0</span>
                            </button>
                            <button type="button" class="btn btn-sm scroll-filter-btn filter-pill-resolved" data-status="resolved">
                                <i class="fas fa-scale-balanced me-1 text-primary opacity-75"></i>Resolved <span class="badge rounded-pill ms-1" id="countFilterResolved">0</span>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="modal-body p-0 bank-scroll-modal-body">
                    <div class="bank-scroll-table-wrapper">
                        <table class="table table-hover align-middle mb-0" id="scrollRowsTable">
                            <thead class="table-light sticky-top">
                                <tr>
                                    <th class="ps-4 text-center">#</th>
                                    <th>Reference / Consumer No</th>
                                    <th class="text-end">Paid Amount</th>
                                    <th>Payment Date</th>
                                    <th>Matched Invoice</th>
                                    <th>Student</th>
                                    <th class="text-center">Status</th>
                                    <th>Details / Reason</th>
                                    <th class="text-center">Action</th>
                                </tr>
                            </thead>
                            <tbody id="scrollRowsTbody">
                                <tr>
                                    <td colspan="9" class="text-center py-4 text-muted">
                                        Select a batch to view transaction rows.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="modal-footer bank-scroll-review-footer d-flex justify-content-between align-items-center">
                    <small class="text-muted" id="scrollRowsFooterInfo">Viewing bank statement transactions</small>
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <?php if (!empty($canResolve)): ?>
    <div class="modal fade" id="resolveBankSuspenseModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content border-0 rounded-4 shadow-lg" id="resolveBankSuspenseForm" method="post" data-ajax-self="true">
                <div class="modal-header px-4 py-3"><div><h5 class="modal-title fw-bold mb-0">Resolve Bank Suspense</h5><small class="text-muted">Choose a controlled final disposition while preserving the original bank evidence.</small></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body px-4">
                    <input type="hidden" name="action" value="resolve_bank_suspense">
                    <input type="hidden" name="suspense_id" id="resolveBankSuspenseId">
                    <div class="alert alert-warning py-2" id="resolveBankSuspenseSummary"></div>
                    <div class="mb-3"><label class="form-label fw-semibold">Resolution</label><select class="form-select" name="resolution_type" id="resolveBankSuspenseType"><?php if (!empty($canPost)): ?><option value="invoice">Apply to an invoice</option><option value="existing_payment">Link to an existing recorded payment</option><option value="split">Pay invoice and keep only the excess as credit</option><option value="student_credit">Keep the full amount as the child's unapplied credit</option><?php endif; ?><?php if (!empty($canRefund)): ?><option value="refund">Record external bank-return evidence</option><?php endif; ?><?php if (!empty($canReject)): ?><option value="rejected">Reject with bank confirmation</option><?php endif; ?></select></div>
                    <div id="resolveBankSuspenseTargetFields">
                        <div class="mb-3"><label class="form-label fw-semibold">Target Consumer / Challan Reference</label><input class="form-control" name="target_reference" id="resolveBankSuspenseTarget" maxlength="100" required placeholder="Official consumer or challan reference"><div class="form-text">For student credit, this identifies the child; it does not post money to that invoice.</div></div>
                        <div class="mb-3" id="resolveBankSuspenseLedgerField"><label class="form-label fw-semibold">Ledger Posting Date</label><input class="form-control" type="date" name="ledger_posting_date" value="<?= htmlspecialchars($businessDate ?? date('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>" required><div class="form-text">Use an open accounting date. The original bank date remains unchanged.</div></div>
                    </div>
                    <div class="mb-3" id="resolveBankSuspenseExistingPaymentField" hidden><label class="form-label fw-semibold" for="resolveBankSuspenseExistingPayment">Existing Recorded Payment</label><select class="form-select" name="existing_payment_id" id="resolveBankSuspenseExistingPayment"><option value="">Select an existing payment</option></select><div class="form-text">Only an unlinked captured payment for the same invoice, amount, and bank date can be selected. This creates no new payment or receipt.</div></div>
                    <div id="resolveBankSuspenseExternalFields" hidden>
                        <div class="alert alert-info py-2" id="resolveBankSuspenseExternalNotice">This records evidence for money returned directly by the bank before it entered the ScholarAIMS ledger. It does not create an accounting refund.</div>
                        <div class="mb-3"><label class="form-label fw-semibold">Resolution Date</label><input class="form-control" type="date" name="resolution_date" value="<?= htmlspecialchars($businessDate ?? date('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>"></div>
                        <div class="mb-3"><label class="form-label fw-semibold">Method / Evidence Type</label><input class="form-control" name="resolution_method" maxlength="40" placeholder="Bank transfer, cheque, bank confirmation"></div>
                        <div class="mb-3"><label class="form-label fw-semibold">External Resolution Reference</label><input class="form-control" name="resolution_reference" maxlength="150" placeholder="Refund ID or bank confirmation reference"></div>
                    </div>
                    <div><label class="form-label fw-semibold">Resolution Reason</label><textarea class="form-control" name="reason" minlength="10" maxlength="500" rows="3" required placeholder="Explain the evidence and why this resolution is correct"></textarea></div>
                </div>
                <div class="modal-footer px-4 py-3"><button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-success rounded-pill px-4"><i class="fas fa-check me-1"></i>Apply Suspense</button></div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!empty($canPost)): ?>
    <div class="modal fade" id="applyBankCreditModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content border-0 rounded-4 shadow-lg" id="applyBankCreditForm" method="post" data-ajax-self="true">
                <div class="modal-header px-4 py-3"><div><h5 class="modal-title fw-bold mb-0">Apply Bank Student Credit</h5><small class="text-muted">Allocate already-received bank money to an official outstanding invoice.</small></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body px-4">
                    <input type="hidden" name="action" value="apply_bank_credit">
                    <input type="hidden" name="student_credit_id" id="applyBankCreditId">
                    <div class="alert alert-info py-2" id="applyBankCreditSummary">Loading credit…</div>
                    <div class="mb-3"><label class="form-label fw-semibold" for="applyBankCreditInvoice">Outstanding invoice</label><select class="form-select" name="invoice_id" id="applyBankCreditInvoice" required></select></div>
                    <div><label class="form-label fw-semibold" for="applyBankCreditAmount">Amount to apply</label><input class="form-control" type="number" name="amount" id="applyBankCreditAmount" min="0.01" step="0.01" required><div class="form-text">The amount cannot exceed the credit balance or selected invoice balance.</div></div>
                </div>
                <div class="modal-footer px-4 py-3"><button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary rounded-pill px-4"><i class="fas fa-link me-1"></i>Apply Credit</button></div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <ul class="nav nav-pills mb-4 payroll-tabbar finance-tabbar sa-pill-tabbar" id="bankRegisterViewTabs" role="tablist" aria-label="Bank reconciliation views">
        <li class="nav-item">
            <button type="button" class="nav-link active" id="bankBatchesViewTab" role="tab" aria-selected="true" aria-controls="batchListCard" data-bank-register-view="batches">
                <i class="fas fa-layer-group me-2"></i>Reconciliation Batches
            </button>
        </li>
        <li class="nav-item">
            <button type="button" class="nav-link" id="bankSuspenseViewTab" role="tab" aria-selected="false" aria-controls="bankSuspenseRegisterCard" data-bank-register-view="suspense">
                <i class="fas fa-scale-balanced me-2"></i>Exceptions &amp; Suspense
                <span class="badge rounded-pill bg-danger ms-1" id="bankSuspenseTabCount">0</span>
            </button>
        </li>
        <li class="nav-item">
            <button type="button" class="nav-link" id="bankClaimsViewTab" role="tab" aria-selected="false" aria-controls="bankClaimsRegisterCard" data-bank-register-view="claims">
                <i class="fas fa-file-shield me-2"></i>Deposit Claims
                <span class="badge rounded-pill bg-warning text-dark ms-1" id="bankClaimsTabCount">0</span>
            </button>
        </li>
    </ul>

    <div class="card border-0 shadow-sm rounded-4 mb-4 overflow-hidden" id="bankClaimsRegisterCard" role="tabpanel" aria-labelledby="bankClaimsViewTab" hidden>
        <div class="card-header bg-white border-bottom py-3 px-2 px-md-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div><h5 class="mb-0 fw-bold"><i class="fas fa-file-shield text-warning me-2"></i>Bank Deposit Claims</h5><small class="text-muted">A claim is not a payment. The invoice stays outstanding until bank confirmation.</small></div>
            <div class="bank-suspense-controls">
                <div class="input-group input-group-sm bank-search-wrap">
                    <span class="input-group-text"><i class="fas fa-search" aria-hidden="true"></i></span>
                    <input type="search" id="searchBankClaims" class="form-control" placeholder="Search reference or child..." aria-label="Search bank deposit claims">
                </div>
                <select class="form-select form-select-sm bank-register-status" id="bankClaimsStatusFilter" aria-label="Filter bank deposit claims by status"><option value="">All statuses</option><option value="pending">Awaiting bank</option><option value="verified">Verified</option><option value="short">Short deposit</option><option value="excess">Excess deposit</option><option value="rejected">Rejected</option></select>
            </div>
        </div>
        <div class="card-body p-0"><div class="table-responsive bank-table-responsive"><table class="table table-hover align-middle mb-0 bank-scroll-batches-table"><thead class="table-light"><tr><th class="ps-4">Claim / Reference</th><th>Child</th><th>Invoice</th><th>Claim Date</th><th class="text-end">Claimed</th><th class="text-end">Bank Verified</th><th>Status</th><th class="pe-4 text-end">Actions</th></tr></thead><tbody id="bankClaimsRegisterBody"><tr><td colspan="8" class="text-center text-muted py-4">Loading deposit claims…</td></tr></tbody></table></div></div>
        <div class="bank-pagination-wrap d-none flex-column flex-md-row align-items-center justify-content-between gap-3" id="bankClaimsPagination"><label class="bank-page-size" for="bankClaimsPageSize"><span>Show</span><select id="bankClaimsPageSize"><option value="12">12</option><option value="24">24</option><option value="48">48</option></select><span>per page</span></label><nav><ul class="pagination pagination-sm mb-0" id="bankClaimsPaginationPages"></ul></nav></div>
    </div>

    <?php if (!empty($canReject)): ?>
    <div class="modal fade" id="rejectBankClaimModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><form class="modal-content border-0 rounded-4 shadow-lg" id="rejectBankClaimForm" data-ajax-self="true"><div class="modal-header"><div><h5 class="modal-title fw-bold mb-0">Reject Unverified Deposit Claim</h5><small class="text-muted">Use only after the bank confirms that no matching credit exists.</small></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body"><input type="hidden" name="action" value="reject_bank_deposit_claim"><input type="hidden" name="claim_id" id="rejectBankClaimId"><div class="alert alert-warning" id="rejectBankClaimSummary"></div><label class="form-label fw-semibold">Bank confirmation / reason</label><textarea class="form-control" name="reason" minlength="10" maxlength="500" rows="3" required></textarea></div><div class="modal-footer"><button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-danger rounded-pill px-4">Reject Claim</button></div></form></div></div>
    <?php endif; ?>

    <?php if (!empty($canReverse)): ?>
    <div class="modal fade" id="reverseUnverifiedPaymentModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><form class="modal-content border-0 rounded-4 shadow-lg" id="reverseUnverifiedPaymentForm" data-ajax-self="true"><div class="modal-header"><div><h5 class="modal-title fw-bold mb-0">Reverse False Bank Payment</h5><small class="text-muted">This reopens the invoice and voids the linked accounting voucher without deleting history.</small></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body"><input type="hidden" name="action" value="reverse_unverified_bank_payment"><input type="hidden" name="payment_id" id="reverseUnverifiedPaymentId"><div class="alert alert-danger" id="reverseUnverifiedPaymentSummary"></div><label class="form-label fw-semibold">Bank confirmation / fraud reason</label><textarea class="form-control" name="reason" minlength="10" maxlength="500" rows="3" required></textarea><div class="form-text">Closed accounting periods and payments with refunds or admission dependencies remain protected.</div></div><div class="modal-footer"><button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-danger rounded-pill px-4">Reverse Payment</button></div></form></div></div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm rounded-4 mb-4 overflow-hidden" id="bankSuspenseRegisterCard" role="tabpanel" aria-labelledby="bankSuspenseViewTab" hidden>
        <div class="card-header bg-white border-bottom py-3 px-2 px-md-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div><h5 class="mb-0 fw-bold"><i class="fas fa-scale-balanced text-warning me-2"></i>Payment Exceptions / Suspense</h5><small class="text-muted">Cross-batch register of every real bank credit and its final disposition</small></div>
            <div class="bank-suspense-controls">
                <div class="input-group input-group-sm rounded-pill shadow-2xs bank-search-wrap">
                    <span class="input-group-text bg-white border-end-0 text-muted ps-3"><i class="fas fa-search" aria-hidden="true"></i></span>
                    <input type="text" id="searchBankSuspense" class="form-control border-start-0 pe-3 rounded-end-pill" placeholder="Search reference, bank, or child..." aria-label="Search payment exceptions and suspense">
                </div>
                <select class="form-select form-select-sm bank-register-status" id="bankSuspenseStatusFilter" aria-label="Filter payment suspense by status"><option value="">All statuses</option><option value="pending">Pending review</option><option value="applied">Applied to invoice</option><option value="credited">Student credit</option><option value="refunded">Refunded</option><option value="rejected">Rejected with evidence</option></select>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive bank-table-responsive">
                <table class="table table-hover align-middle mb-0 bank-scroll-batches-table">
                    <thead class="table-light sticky-top"><tr><th class="ps-4">ID / Bank Reference</th><th>Original Date</th><th class="text-end">Amount</th><th>Child</th><th>Status</th><th>Resolution Evidence</th><th class="pe-4">Batch</th></tr></thead>
                    <tbody id="bankSuspenseRegisterBody"><tr><td colspan="7" class="text-center text-muted py-4">Loading suspense register…</td></tr></tbody>
                </table>
            </div>
        </div>
        <div class="bank-pagination-wrap d-none flex-column flex-md-row align-items-center justify-content-between gap-3" id="bankSuspensePagination">
            <label class="bank-page-size" for="bankSuspensePageSize"><span>Show</span><select id="bankSuspensePageSize" aria-label="Suspense records per page"><option value="12">12</option><option value="24">24</option><option value="48">48</option><option value="96">96</option></select><span>per page</span></label>
            <nav aria-label="Suspense pagination"><ul class="pagination pagination-sm mb-0" id="bankSuspensePaginationPages"></ul></nav>
        </div>
    </div>

    <!-- Batch History & Management Card -->
    <div class="card border-0 shadow-sm rounded-4 mb-4 overflow-hidden" id="batchListCard" role="tabpanel" aria-labelledby="bankBatchesViewTab">
        <div class="card-header bg-white border-bottom py-3 px-4 bank-batch-header">
            <div class="bank-batch-heading">
                <div class="bank-batch-heading-copy">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <h5 class="mb-0 fw-bold text-dark d-flex align-items-center gap-2">
                            <i class="fas fa-file-invoice-dollar text-primary"></i>
                            <span>Reconciliation Batches</span>
                        </h5>
                        <span class="badge rounded-pill bg-light text-secondary border count-pill" id="batchCountBadge">0 batches</span>
                    </div>
                    <small class="text-muted">Add transactions manually, paste from Excel, or upload a bank CSV</small>
                </div>
                <div class="input-group input-group-sm rounded-pill shadow-2xs bank-search-wrap">
                    <span class="input-group-text bg-white border-end-0 text-muted ps-3">
                        <i class="fas fa-search" aria-hidden="true"></i>
                    </span>
                    <input type="text" id="searchBankBatches" class="form-control border-start-0 pe-3 rounded-end-pill" placeholder="Search bank or source..." aria-label="Search reconciliation batches">
                </div>
            </div>
            <div class="bank-batch-toolbar">
                    <div class="bank-status-filters" id="bankStatusFilters" aria-label="Filter bank statement batches by status">
                        <button type="button" class="btn bank-quick-filter-btn active" data-filter="">All</button>
                        <button type="button" class="btn bank-quick-filter-btn" data-filter="reviewed">Reviewed</button>
                        <button type="button" class="btn bank-quick-filter-btn" data-filter="posted">Posted</button>
                        <button type="button" class="btn bank-quick-filter-btn" data-filter="uploaded">Uploaded</button>
                    </div>
                </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive bank-table-responsive">
                <table class="table table-hover align-middle mb-0 bank-scroll-batches-table" id="bankScrollBatchesTable" data-tour="fees-scroll-table">
                    <thead class="table-light sticky-top">
                        <tr>
                            <th class="ps-4 text-nowrap" style="width: 85px;">Batch ID</th>
                            <th class="text-nowrap" style="min-width: 170px;">Bank Institution</th>
                            <th class="text-nowrap" style="min-width: 120px;">Statement Date</th>
                            <th class="text-nowrap" style="min-width: 190px;">Original File</th>
                            <th class="text-center text-nowrap" style="width: 75px;">Total</th>
                            <th class="text-center text-nowrap" style="width: 85px;">Matched</th>
                            <th class="text-center text-nowrap" style="width: 95px;">Exceptions</th>
                            <th class="text-center text-nowrap" style="width: 85px;">Posted</th>
                            <th class="text-nowrap" style="width: 115px;">Status</th>
                            <th class="text-nowrap" style="min-width: 120px;">Uploaded At</th>
                            <th class="text-end pe-4 text-nowrap" style="min-width: 140px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="bankScrollBatchesTbody">
                        <tr>
                            <td colspan="11" class="text-center py-5 text-muted">
                                <i class="fas fa-spinner fa-spin fa-2x mb-2 text-primary opacity-50 d-block"></i>
                                <span>Loading bank statement batches...</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="bank-pagination-wrap d-none flex-column flex-md-row align-items-center justify-content-between gap-3" id="bankBatchPagination">
            <label class="bank-page-size" for="bankBatchPageSize"><span>Show</span><select id="bankBatchPageSize" aria-label="Reconciliation batches per page"><option value="12">12</option><option value="24">24</option><option value="48">48</option><option value="96">96</option></select><span>per page</span></label>
            <nav aria-label="Reconciliation batch pagination"><ul class="pagination pagination-sm mb-0" id="bankBatchPaginationPages"></ul></nav>
        </div>
    </div>

    <!-- Add transactions without a bank file -->
    <?php if (!empty($canUpload)): ?>
    <div class="modal fade" id="manualBankTransactionModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg bank-manual-entry-dialog">
            <form class="modal-content border-0 rounded-4 shadow-lg bank-stage-form" id="manualBankTransactionForm" method="post" data-ajax-self="true">
                <div class="modal-header px-4 py-3 border-bottom">
                    <div class="d-flex align-items-center gap-3">
                        <span class="bank-entry-modal-icon text-primary bg-primary-subtle"><i class="fas fa-pen-to-square"></i></span>
                        <div><h5 class="modal-title fw-bold mb-0">Manual Bank Transaction</h5><small class="text-muted">Add one payment for matching and review.</small></div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <input type="hidden" name="action" value="stage_manual_bank_transaction">
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label fw-semibold">Consumer / Challan Reference</label><input class="form-control" name="reference_no" maxlength="100" placeholder="Printed consumer or challan reference"><div class="form-text">Leave blank only for an unidentified bank credit.</div></div>
                        <div class="col-md-6"><label class="form-label fw-semibold">Bank Transaction ID <span class="text-muted fw-normal">(optional)</span></label><input class="form-control" name="bank_transaction_id" maxlength="150" placeholder="Transaction ID, RRN, STAN, or trace ID"><div class="form-text">This is the strongest duplicate-protection key.</div></div>
                        <div class="col-md-4"><label class="form-label fw-semibold">Amount <span class="text-danger">*</span></label><input class="form-control" type="number" name="paid_amount" min="0.01" step="0.01" required placeholder="0.00"></div>
                        <div class="col-md-4"><label class="form-label fw-semibold">Payment Date <span class="text-danger">*</span></label><input class="form-control" type="date" name="paid_date" value="<?= htmlspecialchars($businessDate ?? date('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>" required></div>
                        <div class="col-md-4"><label class="form-label fw-semibold">Bank Name</label><input class="form-control" name="bank_name" maxlength="100" placeholder="e.g. HBL or Meezan Bank" required><div class="form-text">Entries with the same bank and date share one open daily batch.</div></div>
                        <div class="col-12"><label class="form-label fw-semibold">Note</label><input class="form-control" name="notes" maxlength="255" placeholder="Optional internal note"></div>
                    </div>
                    <div class="alert alert-light border small mt-3 mb-0"><i class="fas fa-shield-halved text-success me-2"></i>This only stages the transaction. Nothing is posted until finance approval.</div>
                </div>
                <div class="modal-footer px-4 py-3 border-top"><button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary rounded-pill px-4 bank-stage-submit"><i class="fas fa-magnifying-glass me-1"></i>Add &amp; Match</button></div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="pasteBankTransactionsModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <form class="modal-content border-0 rounded-4 shadow-lg bank-stage-form" id="pasteBankTransactionsForm" method="post" data-ajax-self="true">
                <div class="modal-header px-4 py-3 border-bottom">
                    <div class="d-flex align-items-center gap-3">
                        <span class="bank-entry-modal-icon text-success bg-success-subtle"><i class="fas fa-table-cells"></i></span>
                        <div><h5 class="modal-title fw-bold mb-0">Paste Bank Transactions</h5><small class="text-muted">Copy rows directly from Excel or online banking.</small></div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <input type="hidden" name="action" value="stage_pasted_bank_transactions">
                    <div class="bank-paste-guide mb-3">
                        <div><span>1</span>Select these three columns in Excel</div>
                        <div class="bank-paste-columns" aria-label="Required Excel columns"><strong>Reference</strong><strong>Amount</strong><strong>Date</strong></div>
                        <div><span>2</span>Copy them, then click below and press <kbd>Ctrl</kbd> + <kbd>V</kbd></div>
                    </div>
                    <label class="form-label fw-semibold" for="bankStatementRows">Paste copied rows here <span class="text-danger">*</span></label>
                    <textarea class="form-control bank-paste-area" id="bankStatementRows" name="statement_rows" required placeholder="Click here, then paste from Excel"></textarea>
                    <div class="bank-paste-preview mt-3" id="bankPastePreview" hidden aria-live="polite"></div>
                    <details class="bank-paste-options mt-3">
                        <summary>Optional bank details</summary>
                        <div class="row g-3 pt-3">
                            <div class="col-sm-7"><label class="form-label fw-semibold">Bank Name</label><input class="form-control" name="bank_name" maxlength="100" placeholder="e.g. HBL or Meezan Bank"></div>
                            <div class="col-sm-5"><label class="form-label fw-semibold">Use this date when a row has no date</label><input class="form-control" type="date" name="statement_date" value="<?= htmlspecialchars($businessDate ?? date('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>"></div>
                        </div>
                    </details>
                    <div class="alert alert-light border small mt-3 mb-0"><i class="fas fa-circle-info text-primary me-2"></i>You will review every match before anything is posted.</div>
                </div>
                <div class="modal-footer px-4 py-3 border-top"><button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary rounded-pill px-4 bank-stage-submit" disabled><i class="fas fa-magnifying-glass me-1"></i>Continue to Review</button></div>
            </form>
        </div>
    </div>

    <!-- CSV upload remains available for banks that provide files -->
    <div class="modal fade" id="uploadBankScrollModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 rounded-4 shadow-lg">
                <div class="modal-header border-0 pb-0 px-4 pt-4">
                    <div class="d-flex align-items-center gap-2">
                        <div class="p-2 rounded-circle bg-primary bg-opacity-10 text-primary">
                            <i class="fas fa-file-csv fa-lg"></i>
                        </div>
                        <div>
                            <h5 class="modal-title fw-bold mb-0">Upload Bank Statement Scroll</h5>
                            <p class="text-muted small mb-0">Staged scan against student fee invoices without premature mutation</p>
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <form id="bankScrollUploadForm" method="POST" enctype="multipart/form-data" data-ajax-self="true" data-fees-submit="upload-bank-scroll">
                        <input type="hidden" name="action" value="upload_bank_scroll">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">

                        <div class="mb-3">
                            <label class="form-label small fw-bold">Bank Name (Optional)</label>
                            <input type="text" class="form-control rounded-3" name="bank_name" placeholder="e.g. HBL, Meezan Bank, Main Campus Bank">
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-bold">Statement / Deposit Date (Optional)</label>
                            <input type="date" class="form-control rounded-3" name="statement_date" value="<?= htmlspecialchars($businessDate ?? date('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>">
                            <div class="form-text small">Used as fallback if individual rows do not contain a date column.</div>
                        </div>

                        <div class="mb-4">
                            <label class="form-label small fw-bold">Bank Scroll File (CSV) <span class="text-danger">*</span></label>
                            <input type="file" class="form-control rounded-3" name="scroll_file" accept=".csv" required>
                            <div class="form-text small">Standard comma-separated file (.csv). Max 10MB.</div>
                        </div>

                        <div class="p-3 bg-light rounded-3 mb-4">
                            <div class="fw-bold small mb-1"><i class="fas fa-info-circle text-primary me-1"></i>Supported Header Aliases</div>
                            <ul class="small text-muted mb-0 ps-3">
                                <li><strong>Reference:</strong> <code>consumer_number</code>, <code>challan_no</code>, <code>reference_no</code>, <code>voucher_no</code>, <code>ref</code></li>
                                <li><strong>Amount:</strong> <code>amount</code>, <code>paid_amount</code>, <code>trans_amount</code>, <code>deposit_amount</code></li>
                                <li><strong>Date:</strong> <code>date</code>, <code>paid_date</code>, <code>transaction_date</code>, <code>value_date</code></li>
                                <li><strong>Transaction ID:</strong> <code>transaction_id</code>, <code>bank_transaction_id</code>, <code>rrn</code>, <code>stan</code> (optional but recommended)</li>
                            </ul>
                        </div>

                        <div class="d-flex justify-content-end gap-2">
                            <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary rounded-pill px-4" id="btnSubmitBankScroll">
                                <i class="fas fa-cloud-upload-alt me-1"></i>Upload &amp; Scan Scroll
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

</div>

