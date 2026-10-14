<?php
/**
 * View Partial: Library Circulation Desk Scanner Modal (Milestone 4)
 * High-Speed USB Barcode Scanner & Rapid Fast-Track Circulation
 */
?>
<div class="modal fade" id="scannerDeskModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-xl modal-dialog-centered scanner-desk-dialog">
        <div class="modal-content rounded-4 border-0 shadow-lg scanner-desk-content">
            
            <!-- Modal Header -->
            <div class="modal-header border-bottom py-3 px-4 bg-light scanner-desk-header">
                <div class="d-flex align-items-center gap-2.5 scanner-desk-title-wrap">
                    <div class="lib-avatar-badge bg-primary text-white" style="width: 38px; height: 38px; font-size: 1rem;">
                        <i class="ti ti-barcode"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-dark mb-0">Circulation Desk Scanner Workstation</h5>
                        <div class="text-muted small">Instant barcode/ISBN lookup, loan limits, priority reservations, and fast checkout.</div>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2 scanner-desk-header-actions">
                    <span class="badge bg-success-subtle text-success border border-success-subtle px-2.5 py-1.5 rounded-pill shadow-xs">
                        <i class="ti ti-bolt me-1"></i> Fast-Track Active
                    </span>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
            </div>

            <!-- Modal Body -->
            <div class="modal-body p-4 scanner-desk-body">
                
                <!-- Dual Scanner Input Stream -->
                <div class="row g-3 mb-3 scanner-desk-scan-row">
                    
                    <!-- Book Scanner Input -->
                    <div class="col-md-6">
                        <div class="scanner-desk-panel p-3 rounded-3 border bg-light">
                            <label class="form-label small fw-bold text-dark d-flex justify-content-between align-items-center mb-1.5">
                                <span><i class="ti ti-book text-primary me-1.5"></i> 1. Book Barcode / ISBN Scan</span>
                                <span class="badge bg-white text-muted border small">Auto-Detect</span>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text bg-white border-end-0 text-muted"><i class="ti ti-barcode"></i></span>
                                <input type="text" id="deskScanBookInput" class="form-control border-start-0 ps-0 shadow-none font-monospace" placeholder="Scan or enter Book ISBN / ID..." autocomplete="off">
                                <button type="button" class="btn btn-outline-secondary px-3" id="btnDeskClearBook" title="Clear Book"><i class="ti ti-x"></i></button>
                            </div>
                            <div class="form-text small text-muted">Press <strong>Enter</strong> or scan with USB barcode scanner.</div>
                        </div>
                    </div>

                    <!-- Borrower Scanner Input -->
                    <div class="col-md-6">
                        <div class="scanner-desk-panel p-3 rounded-3 border bg-light">
                            <label class="form-label small fw-bold text-dark d-flex justify-content-between align-items-center mb-1.5">
                                <span><i class="ti ti-id text-warning me-1.5"></i> 2. Patron Barcode / Roll No Scan</span>
                                <span class="badge bg-white text-muted border small">Auto-Detect</span>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text bg-white border-end-0 text-muted"><i class="ti ti-user"></i></span>
                                <input type="text" id="deskScanBorrowerInput" class="form-control border-start-0 ps-0 shadow-none" placeholder="Scan or enter Roll No, Staff ID, or Email..." autocomplete="off">
                                <button type="button" class="btn btn-outline-secondary px-3" id="btnDeskClearBorrower" title="Clear Patron"><i class="ti ti-x"></i></button>
                            </div>
                            <div class="form-text small text-muted">Supports student roll numbers and staff IDs.</div>
                        </div>
                    </div>

                </div>

                <!-- Dual Intelligence Cards -->
                <div class="row g-3 mb-3 scanner-desk-card-row">
                    
                    <!-- Book Information Card -->
                    <div class="col-md-6">
                        <div class="card h-100 border rounded-3 p-3.5 bg-white shadow-xs scanner-desk-result-card" id="deskBookCard">
                            <div id="deskBookEmptyState" class="scanner-desk-empty text-center text-muted">
                                <i class="ti ti-book-2"></i>
                                <div class="fw-semibold text-dark small">No Book Scanned</div>
                                <span class="small text-muted">Scan an ISBN barcode above to load book inventory and reservations.</span>
                            </div>
                            <div id="deskBookResolvedState" style="display: none;">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                    <div>
                                        <h6 class="fw-bold text-dark mb-0.5" id="deskBookTitle">—</h6>
                                        <span class="text-muted small" id="deskBookAuthor">—</span>
                                    </div>
                                    <span class="badge" id="deskBookStockBadge">Available</span>
                                </div>
                                <div class="d-flex flex-wrap gap-2 mb-3">
                                    <span class="badge bg-light text-dark border"><i class="ti ti-barcode me-1 text-primary"></i> <span id="deskBookIsbn">N/A</span></span>
                                    <span class="badge bg-light text-dark border"><i class="ti ti-map-pin me-1 text-danger"></i> <span id="deskBookRack">Rack</span></span>
                                    <span class="badge bg-light text-dark border"><i class="ti ti-folder me-1 text-info"></i> <span id="deskBookCategory">Category</span></span>
                                </div>
                                <div id="deskBookReservationAlert" class="alert alert-warning py-2 px-2.5 small mb-0 rounded-3" style="display: none;">
                                    <i class="ti ti-clock me-1 text-warning"></i> <span id="deskBookReservationText"></span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Patron Information Card -->
                    <div class="col-md-6">
                        <div class="card h-100 border rounded-3 p-3.5 bg-white shadow-xs scanner-desk-result-card" id="deskBorrowerCard">
                            <div id="deskBorrowerEmptyState" class="scanner-desk-empty text-center text-muted">
                                <i class="ti ti-user-circle"></i>
                                <div class="fw-semibold text-dark small">No Patron Scanned</div>
                                <span class="small text-muted">Scan a student or staff barcode above to view active loans and loan limits.</span>
                            </div>
                            <div id="deskBorrowerResolvedState" style="display: none;">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                    <div>
                                        <h6 class="fw-bold text-dark mb-0.5" id="deskBorrowerName">—</h6>
                                        <span class="text-muted small" id="deskBorrowerSubtext">—</span>
                                    </div>
                                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle" id="deskBorrowerLoansBadge">0 / 3 Active Loans</span>
                                </div>
                                <div class="d-flex flex-wrap gap-2 mb-2">
                                    <span class="badge bg-light text-dark border" id="deskBorrowerIdentifierBadge">Roll: —</span>
                                    <span class="badge bg-light text-dark border" id="deskBorrowerEmailBadge">Email: —</span>
                                </div>
                                <div id="deskBorrowerOverdueAlert" class="alert alert-danger py-2 px-2.5 small mb-0 rounded-3" style="display: none;">
                                    <i class="ti ti-alert-triangle me-1"></i> <span id="deskBorrowerOverdueText"></span>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>

                <!-- Patron Active Loans & 1-Click Quick Return Section -->
                <div id="deskPatronLoansSection" style="display: none;" class="mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h6 class="fw-bold text-dark small mb-0"><i class="ti ti-list-check text-primary me-1.5"></i> Currently Held Books by Patron</h6>
                        <span class="text-muted small" id="deskPatronLoansCount">0 active loan(s)</span>
                    </div>
                    <div class="table-responsive border rounded-3 bg-white" style="max-height: 200px; overflow-y: auto;">
                        <table class="table table-sm table-hover align-middle mb-0 font-monospace small">
                            <thead class="table-light sticky-top">
                                <tr>
                                    <th>Book Title</th>
                                    <th>ISBN</th>
                                    <th>Issue Date</th>
                                    <th>Due Date</th>
                                    <th>Status</th>
                                    <th class="text-end pe-3">Quick Return</th>
                                </tr>
                            </thead>
                            <tbody id="deskPatronLoansTableBody">
                                <!-- Populated dynamically -->
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Issue Execution Section -->
                <div id="deskIssueActionSection" class="scanner-desk-issue-section p-3.5 rounded-3 border bg-light-subtle d-flex justify-content-between align-items-center gap-3">
                    <div class="scanner-desk-due-wrap d-flex align-items-end gap-3">
                        <div>
                            <label class="form-label small fw-bold text-dark mb-1">Return Due Date</label>
                            <input type="date" id="deskIssueDueDate" class="form-control form-control-sm rounded-pill" value="<?= date('Y-m-d', strtotime('+14 days')) ?>" min="<?= date('Y-m-d') ?>">
                        </div>
                        <div class="small text-muted align-self-end pb-1" id="deskIssueValidationNote">
                            Scan both a book and a patron to enable quick checkout.
                        </div>
                    </div>
                    <button type="button" class="btn btn-primary fw-bold px-4 py-2 rounded-pill shadow-xs" id="btnDeskQuickIssue" disabled>
                        <i class="ti ti-check me-1.5"></i> Complete Quick Issue
                    </button>
                </div>

            </div>

            <!-- Modal Footer -->
            <div class="modal-footer border-top px-4 py-3 bg-light">
                <button type="button" class="btn btn-secondary fw-bold rounded-pill px-4" data-bs-dismiss="modal">Close Desk</button>
            </div>

        </div>
    </div>
</div>
