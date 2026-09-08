<?php
/**
 * ScholarAIMS - Bank Scroll Reconciliation Tab View
 */
?>
<div class="tab-pane fade <?= $active_tab == 'bank_scroll' ? 'show active' : '' ?>" id="bank_scroll" role="tabpanel">

    <!-- KPI Metric Cards for Bank Scroll -->
    <div class="row g-3 mb-4" data-tour="fees-scroll-kpis">
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-label">Total Batches</div>
                <div class="stat-value text-primary" id="scrollStatBatches">--</div>
                <div class="small text-muted mt-1">Uploaded statement batches</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-label">Total Rows Scanned</div>
                <div class="stat-value text-dark" id="scrollStatTotalRows">--</div>
                <div class="small text-muted mt-1">Total transaction entries</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-label">Reconciled &amp; Posted</div>
                <div class="stat-value text-success" id="scrollStatPosted">--</div>
                <div class="small text-muted mt-1">Cleared fee payments</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="stat-label">Unresolved Exceptions</div>
                <div class="stat-value text-danger" id="scrollStatExceptions">--</div>
                <div class="small text-muted mt-1">Mismatched or invalid rows</div>
            </div>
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
                            <button type="button" class="btn btn-success rounded-pill px-3 py-2 fw-bold shadow-sm bank-scroll-btn-post" id="btnPostBatchMatched">
                                <i class="fas fa-check-circle me-1.5"></i>Post All Matched Rows
                            </button>
                            <button type="button" class="btn btn-outline-danger rounded-pill px-3 py-2 fw-semibold bank-scroll-btn-exceptions" id="btnDownloadBatchExceptions">
                                <i class="fas fa-download me-1.5"></i>Download Exceptions CSV
                            </button>
                        </div>
                        <div class="bank-scroll-toolbar-hint text-muted small d-none d-lg-flex align-items-center gap-1.5">
                            <i class="fas fa-shield-alt text-success"></i>
                            <span>Preview &amp; reconcile payments before posting to ledger</span>
                        </div>
                    </div>

                    <!-- Filter Pills Row -->
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span class="bank-scroll-filter-label text-muted small fw-bold text-uppercase me-1">
                            <i class="fas fa-filter me-1 text-primary"></i>Filter:
                        </span>
                        <div class="bank-scroll-filter-pills d-flex gap-1.5 flex-wrap">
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
                        </div>
                    </div>
                </div>

                <div class="modal-body p-0 bank-scroll-modal-body">
                    <div class="table-responsive bank-scroll-table-wrapper">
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
                                    <th class="text-end pe-4">Action</th>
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

    <!-- Batch History & Management Card -->
    <div class="card border-0 shadow-sm rounded-4 mb-4" id="batchListCard">
        <div class="card-header bg-white border-0 py-3 px-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-bold"><i class="fas fa-file-invoice-dollar text-primary me-2"></i>Bank Statement Scrolls</h5>
                <small class="text-muted">Upload and reconcile bulk bank payment scrolls against student invoices</small>
            </div>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-outline-secondary rounded-pill px-3" id="btnRefreshScrollBatches">
                    <i class="fas fa-sync-alt me-1"></i>Refresh
                </button>
                <button type="button" class="btn btn-primary rounded-pill px-4" data-bs-toggle="modal" data-bs-target="#uploadBankScrollModal" data-tour="fees-btn-upload-scroll">
                    <i class="fas fa-cloud-upload-alt me-2"></i>Upload Bank Scroll (CSV)
                </button>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="bankScrollBatchesTable" data-tour="fees-scroll-table">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4">Batch #</th>
                            <th>Bank Name</th>
                            <th>Statement Date</th>
                            <th>File Name</th>
                            <th class="text-center">Total Rows</th>
                            <th class="text-center">Matched</th>
                            <th class="text-center">Exceptions</th>
                            <th class="text-center">Posted</th>
                            <th>Status</th>
                            <th>Uploaded At</th>
                            <th class="text-end pe-4">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="bankScrollBatchesTbody">
                        <tr>
                            <td colspan="11" class="text-center py-4 text-muted">
                                <i class="fas fa-spinner fa-spin me-2"></i>Loading bank statement batches...
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>
