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

    <!-- Batch Review & Reconciliation Workspace (Hidden by default until a batch is selected) -->
    <div class="card border-0 shadow-sm rounded-4 mb-4 d-none" id="batchReviewContainer">
        <div class="card-header bg-white border-0 py-3 px-4">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-primary rounded-pill px-3 py-2" id="reviewBatchIdBadge">Batch #--</span>
                        <h5 class="mb-0 fw-bold" id="reviewBatchFilename">--</h5>
                    </div>
                    <div class="small text-muted mt-1" id="reviewBatchMeta">Bank: -- | Statement Date: -- | Uploaded by: --</div>
                </div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-outline-danger rounded-pill px-3" id="btnDownloadBatchExceptions">
                        <i class="fas fa-download me-1"></i>Download Exceptions CSV
                    </button>
                    <button type="button" class="btn btn-success rounded-pill px-4" id="btnPostBatchMatched">
                        <i class="fas fa-check-circle me-1"></i>Post All Matched Rows
                    </button>
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-3" id="btnCloseBatchReview">
                        <i class="fas fa-times me-1"></i>Close Review
                    </button>
                </div>
            </div>

            <!-- Row Filter Pills -->
            <div class="d-flex gap-2 mt-3 flex-wrap">
                <button type="button" class="btn btn-sm btn-outline-primary active rounded-pill px-3 scroll-filter-btn" data-status="">All Rows (<span id="countFilterAll">0</span>)</button>
                <button type="button" class="btn btn-sm btn-outline-success rounded-pill px-3 scroll-filter-btn" data-status="matched">Matched (<span id="countFilterMatched">0</span>)</button>
                <button type="button" class="btn btn-sm btn-outline-info rounded-pill px-3 scroll-filter-btn" data-status="partial">Partial (<span id="countFilterPartial">0</span>)</button>
                <button type="button" class="btn btn-sm btn-outline-warning rounded-pill px-3 scroll-filter-btn" data-status="duplicate">Duplicate (<span id="countFilterDuplicate">0</span>)</button>
                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3 scroll-filter-btn" data-status="unmatched">Unmatched (<span id="countFilterUnmatched">0</span>)</button>
                <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3 scroll-filter-btn" data-status="invalid">Invalid (<span id="countFilterInvalid">0</span>)</button>
                <button type="button" class="btn btn-sm btn-outline-dark rounded-pill px-3 scroll-filter-btn" data-status="posted">Posted (<span id="countFilterPosted">0</span>)</button>
            </div>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="scrollRowsTable">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4">#</th>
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
    </div>

</div>
