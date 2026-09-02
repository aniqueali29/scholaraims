<?php
/**
 * View Partial: Library Books Add / Edit / Delete Modals
 */
?>

<!-- 1. ADD BOOK MODAL -->
<div class="modal fade" id="addBookModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom py-3">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2">
                    <i class="ti ti-book-upload text-primary"></i> Add Book to Inventory
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="addBookForm" method="POST" data-ajax-self onsubmit="return false;">
                <input type="hidden" name="action" value="add_book">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label small fw-bold text-dark">Book Title *</label>
                            <input type="text" name="title" class="form-control" placeholder="e.g. Introduction to Algorithms" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-dark">ISBN / Unique ID</label>
                            <input type="text" name="isbn" class="form-control" placeholder="e.g. 978-0262033848">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">Author(s)</label>
                            <input type="text" name="author" class="form-control" placeholder="e.g. Thomas H. Cormen">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">Publisher</label>
                            <input type="text" name="publisher" class="form-control" placeholder="e.g. MIT Press">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-dark">Category / Subject</label>
                            <input type="text" name="category" class="form-control" placeholder="e.g. Computer Science" list="categoryList">
                            <datalist id="categoryList">
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= htmlspecialchars($cat) ?>">
                                <?php endforeach; ?>
                            </datalist>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-dark">Shelf / Rack Location</label>
                            <input type="text" name="location_rack" class="form-control" placeholder="e.g. Rack A-4">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-dark">Publish Year</label>
                            <input type="text" name="publish_year" class="form-control" placeholder="e.g. 2022">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-dark">Total Quantity *</label>
                            <input type="number" name="total_qty" class="form-control" value="1" min="1" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-dark">Low-Stock Alert Qty</label>
                            <input type="number" name="low_stock_threshold" class="form-control" value="2" min="1" placeholder="2">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-dark">Unit Price (PKR)</label>
                            <input type="number" step="0.01" name="price" class="form-control" placeholder="0.00">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-dark">Acquisition Source</label>
                            <select name="book_source" class="form-select js-source-select">
                                <option value="">-- Direct Purchase --</option>
                                <option value="donation">Donation</option>
                                <option value="grant">Government Grant</option>
                                <option value="vendor">Vendor Invoice</option>
                            </select>
                        </div>
                        <div class="col-12 js-source-detail-row" style="display: none;">
                            <label class="form-label small fw-bold text-dark">Source / Donor Details</label>
                            <input type="text" name="source_detail" class="form-control" placeholder="Donor name, grant reference, or invoice number">
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top px-4 py-3">
                    <button type="button" class="btn btn-light fw-bold" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary fw-bold px-4" id="saveAddBookBtn">
                        <i class="ti ti-plus me-1"></i> Save to Catalog
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- 2. EDIT BOOK MODAL -->
<div class="modal fade" id="editBookModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom py-3">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2">
                    <i class="ti ti-edit text-primary"></i> Edit Book Details
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="editBookForm" method="POST" data-ajax-self onsubmit="return false;">
                <input type="hidden" name="action" value="edit_book">
                <input type="hidden" name="id" id="edit_book_id">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label small fw-bold text-dark">Book Title *</label>
                            <input type="text" name="title" id="edit_title" class="form-control" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-dark">ISBN / Unique ID</label>
                            <input type="text" name="isbn" id="edit_isbn" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">Author(s)</label>
                            <input type="text" name="author" id="edit_author" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold text-dark">Publisher</label>
                            <input type="text" name="publisher" id="edit_publisher" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-dark">Category</label>
                            <input type="text" name="category" id="edit_category" class="form-control" list="categoryList">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-dark">Shelf / Rack Location</label>
                            <input type="text" name="location_rack" id="edit_location_rack" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-dark">Publish Year</label>
                            <input type="text" name="publish_year" id="edit_publish_year" class="form-control">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-dark">Total Quantity *</label>
                            <input type="number" name="total_qty" id="edit_total_qty" class="form-control" min="1" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-dark">Low-Stock Alert Qty</label>
                            <input type="number" name="low_stock_threshold" id="edit_low_stock_threshold" class="form-control" min="1" placeholder="2">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-dark">Unit Price (PKR)</label>
                            <input type="number" step="0.01" name="price" id="edit_price" class="form-control">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold text-dark">Acquisition Source</label>
                            <select name="book_source" id="edit_book_source" class="form-select js-source-select">
                                <option value="">-- Direct Purchase --</option>
                                <option value="donation">Donation</option>
                                <option value="grant">Government Grant</option>
                                <option value="vendor">Vendor Invoice</option>
                            </select>
                        </div>
                        <div class="col-12 js-source-detail-row" id="edit_source_detail_row" style="display: none;">
                            <label class="form-label small fw-bold text-dark">Source / Donor Details</label>
                            <input type="text" name="source_detail" id="edit_source_detail" class="form-control">
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top px-4 py-3">
                    <button type="button" class="btn btn-light fw-bold" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary fw-bold px-4" id="saveEditBookBtn">
                        <i class="ti ti-check me-1"></i> Update Details
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- 3. BULK CATEGORY MODAL -->
<div class="modal fade" id="bulkCategoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom py-3">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2">
                    <i class="ti ti-folder text-primary"></i> Change Category in Bulk
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="bulkCategoryForm" method="POST" data-ajax-self onsubmit="return false;">
                <input type="hidden" name="action" value="bulk_category">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="ids" id="bulk_cat_ids">
                
                <div class="modal-body p-4">
                    <p class="text-muted small mb-3">Updating category for <strong id="bulkCatCount" class="text-dark">0</strong> selected book(s).</p>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">Target Category *</label>
                        <input type="text" name="category" id="bulk_target_category" class="form-control" placeholder="Select or type category name" list="bulkCategoryList" required>
                        <datalist id="bulkCategoryList">
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= htmlspecialchars($cat) ?>">
                            <?php endforeach; ?>
                        </datalist>
                    </div>
                </div>
                <div class="modal-footer border-top px-4 py-3">
                    <button type="button" class="btn btn-light fw-bold" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary fw-bold px-4" id="saveBulkCategoryBtn">
                        <i class="ti ti-check me-1"></i> Apply Category
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- 4. BULK RACK / LOCATION MODAL -->
<div class="modal fade" id="bulkRackModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom py-3">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2">
                    <i class="ti ti-map-pin text-primary"></i> Change Shelf / Rack Location
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="bulkRackForm" method="POST" data-ajax-self onsubmit="return false;">
                <input type="hidden" name="action" value="bulk_rack">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="ids" id="bulk_rack_ids">
                
                <div class="modal-body p-4">
                    <p class="text-muted small mb-3">Relocating <strong id="bulkRackCount" class="text-dark">0</strong> selected book(s).</p>
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">Target Rack / Shelf Location *</label>
                        <input type="text" name="rack" id="bulk_target_rack" class="form-control" placeholder="e.g. Rack B-3 / Shelf 2" list="bulkRackList" required>
                        <datalist id="bulkRackList">
                            <?php foreach ($racks as $r): ?>
                                <option value="<?= htmlspecialchars($r) ?>">
                            <?php endforeach; ?>
                        </datalist>
                    </div>
                </div>
                <div class="modal-footer border-top px-4 py-3">
                    <button type="button" class="btn btn-light fw-bold" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary fw-bold px-4" id="saveBulkRackBtn">
                        <i class="ti ti-check me-1"></i> Update Location
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- 5. BULK STOCK ADJUSTMENT MODAL -->
<div class="modal fade" id="bulkStockModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom py-3">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2">
                    <i class="ti ti-adjustments text-warning"></i> Adjust Catalog Stock
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="bulkStockForm" method="POST" data-ajax-self onsubmit="return false;">
                <input type="hidden" name="action" value="bulk_stock_adjust">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="ids" id="bulk_stock_ids">
                
                <div class="modal-body p-4">
                    <p class="text-muted small mb-3">Adjusting physical inventory for <strong id="bulkStockCount" class="text-dark">0</strong> selected book(s).</p>
                    
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">Adjustment Type *</label>
                        <div class="d-flex gap-2">
                            <div class="form-check form-check-inline flex-grow-1 p-2.5 border rounded-3 bg-light m-0">
                                <input class="form-check-input ms-1 me-2" type="radio" name="mode" id="modeAdd" value="add" checked>
                                <label class="form-check-label small fw-bold text-dark" for="modeAdd">Add Copies (+)</label>
                            </div>
                            <div class="form-check form-check-inline flex-grow-1 p-2.5 border rounded-3 bg-light m-0">
                                <input class="form-check-input ms-1 me-2" type="radio" name="mode" id="modeDeduct" value="deduct">
                                <label class="form-check-label small fw-bold text-dark" for="modeDeduct">Deduct (-)</label>
                            </div>
                            <div class="form-check form-check-inline flex-grow-1 p-2.5 border rounded-3 bg-light m-0">
                                <input class="form-check-input ms-1 me-2" type="radio" name="mode" id="modeSet" value="set">
                                <label class="form-check-label small fw-bold text-dark" for="modeSet">Set Total</label>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">Quantity *</label>
                        <input type="number" name="amount" id="bulk_stock_amount" class="form-control" value="1" min="0" required>
                    </div>

                    <div class="mb-2">
                        <label class="form-label small fw-bold text-dark">Reason / Audit Trail Note *</label>
                        <input type="text" name="reason" id="bulk_stock_reason" class="form-control" placeholder="e.g. New procurement batch / Annual inventory audit" required minlength="3">
                        <div class="form-text small text-muted">A mandatory reason is recorded in the institutional audit log for inventory changes.</div>
                    </div>
                </div>
                <div class="modal-footer border-top px-4 py-3">
                    <button type="button" class="btn btn-light fw-bold" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-warning fw-bold px-4" id="saveBulkStockBtn">
                        <i class="ti ti-check me-1"></i> Apply Stock Adjustment
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- 6. TWO-STEP CSV IMPORT MODAL -->
<div class="modal fade" id="importBooksModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            
            <!-- Modal Header -->
            <div class="modal-header border-bottom py-3">
                <h5 class="modal-title fw-bold text-dark d-flex align-items-center gap-2">
                    <i class="ti ti-file-import text-primary"></i> Import Books Catalog
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body p-4">
                
                <!-- STEP 1: Upload File -->
                <div id="importStepUpload">
                    <div class="text-center py-4 px-3 border border-2 border-dashed rounded-4 bg-light mb-4">
                        <div class="mb-3">
                            <i class="fas fa-file-csv fa-3x text-primary"></i>
                        </div>
                        <h6 class="fw-bold text-dark mb-1">Select Catalog CSV File to Import</h6>
                        <p class="text-muted small mb-3">Upload your library books spreadsheet (.csv, max 5 MB, up to 5,000 rows per batch).</p>
                        
                        <div class="d-flex justify-content-center align-items-center gap-2 flex-wrap mb-3">
                            <input type="file" id="importCsvFileInput" class="form-control" accept=".csv,text/csv" style="max-width: 340px;">
                            <button type="button" class="btn btn-primary fw-bold px-4" id="btnValidateImport" disabled>
                                <i class="ti ti-eye me-1"></i> Preview &amp; Validate
                            </button>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 p-3 rounded-3 bg-white border">
                        <div>
                            <span class="fw-semibold text-dark small"><i class="ti ti-info-circle text-primary me-1"></i>Need the standardized template?</span>
                            <span class="text-muted small d-block">Download our sample spreadsheet with standard column mappings.</span>
                        </div>
                        <a href="library_books.php?action=download_import_template" class="btn btn-sm btn-outline-secondary rounded-pill px-3">
                            <i class="ti ti-download me-1"></i> Download CSV Template
                        </a>
                    </div>
                </div>

                <!-- STEP 2: Interactive Validation Preview Grid -->
                <div id="importStepPreview" style="display: none;">
                    
                    <!-- KPI Summary Cards -->
                    <div class="row g-2.5 mb-3">
                        <div class="col-6 col-md-3">
                            <div class="card border rounded-3 p-2.5 text-center bg-light">
                                <span class="text-muted small fw-semibold">Total Rows</span>
                                <span class="fs-5 fw-bold text-dark" id="kpiTotalRows">0</span>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="card border border-success-subtle bg-success-subtle rounded-3 p-2.5 text-center">
                                <span class="text-success small fw-semibold">Valid New</span>
                                <span class="fs-5 fw-bold text-success" id="kpiValidRows">0</span>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="card border border-warning-subtle bg-warning-subtle rounded-3 p-2.5 text-center">
                                <span class="text-warning-emphasis small fw-semibold">Duplicates / Warnings</span>
                                <span class="fs-5 fw-bold text-warning-emphasis" id="kpiWarningRows">0</span>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="card border border-danger-subtle bg-danger-subtle rounded-3 p-2.5 text-center">
                                <span class="text-danger small fw-semibold">Errors (Skipped)</span>
                                <span class="fs-5 fw-bold text-danger" id="kpiErrorRows">0</span>
                            </div>
                        </div>
                    </div>

                    <!-- Duplicate Handling Strategy -->
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3 p-2.5 bg-light rounded-3 border">
                        <div class="d-flex align-items-center gap-2">
                            <label class="form-label small fw-bold text-dark mb-0">When ISBN already exists in catalog:</label>
                            <select id="importDuplicateStrategy" class="form-select form-select-sm rounded-pill" style="width: auto; min-width: 220px;">
                                <option value="skip" selected>Skip duplicates (Keep existing)</option>
                                <option value="update_stock">Add imported qty to existing stock</option>
                            </select>
                        </div>
                        <span class="small text-muted" id="previewTableNotice">Showing first preview rows</span>
                    </div>

                    <!-- Scrollable Preview Table -->
                    <div class="table-responsive border rounded-3 mb-3" style="max-height: 380px; overflow-y: auto;">
                        <table class="table table-sm table-hover align-middle mb-0 font-monospace small">
                            <thead class="table-light sticky-top">
                                <tr>
                                    <th style="width: 50px;">#</th>
                                    <th>Status</th>
                                    <th>Title</th>
                                    <th>Author</th>
                                    <th>ISBN</th>
                                    <th>Category</th>
                                    <th>Rack</th>
                                    <th>Qty</th>
                                    <th>Issues / Notes</th>
                                </tr>
                            </thead>
                            <tbody id="importPreviewTableBody">
                                <!-- Populated dynamically by JS -->
                            </tbody>
                        </table>
                    </div>

                </div>

            </div>

            <!-- Modal Footer -->
            <div class="modal-footer border-top px-4 py-3 justify-content-between">
                <button type="button" class="btn btn-light fw-bold" data-bs-dismiss="modal">Cancel</button>
                <div class="d-flex gap-2" id="importFooterActions">
                    <button type="button" class="btn btn-outline-secondary fw-bold" id="btnBackToUpload" style="display: none;">
                        <i class="ti ti-arrow-left me-1"></i> Back to File
                    </button>
                    <button type="button" class="btn btn-primary fw-bold px-4" id="btnConfirmImport" style="display: none;">
                        <i class="ti ti-check me-1"></i> Confirm &amp; Import Books
                    </button>
                </div>
            </div>

        </div>
    </div>
</div>

<!-- 7. STOCK ADJUSTMENT AUDIT HISTORY MODAL -->
<div class="modal fade" id="stockHistoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow-lg">
            <div class="modal-header border-bottom py-3 px-4 bg-light">
                <div class="d-flex align-items-center gap-2">
                    <div class="lib-avatar-badge bg-primary text-white" style="width: 36px; height: 36px;">
                        <i class="ti ti-history"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-dark mb-0">Stock Movement Audit Trail</h5>
                        <div class="text-muted small">Immutable ledger of all inventory adjustments, acquisitions, and audit reconciliations.</div>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="p-3 bg-light rounded-3 mb-3 border d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <span class="text-muted small d-block">Book Title:</span>
                        <strong class="text-dark fs-6" id="stockHistoryBookTitle">Loading...</strong>
                    </div>
                    <div class="badge bg-white text-dark border px-3 py-2 rounded-pill shadow-xs">
                        <i class="ti ti-shield-check text-success me-1"></i> Permanent Audit Log
                    </div>
                </div>

                <div class="table-responsive border rounded-3" style="max-height: 380px; overflow-y: auto;">
                    <table class="lib-table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Date / Time</th>
                                <th>Action Mode</th>
                                <th class="text-center">Delta</th>
                                <th>Total Stock</th>
                                <th>Available</th>
                                <th>Reason</th>
                                <th>Logged By</th>
                            </tr>
                        </thead>
                        <tbody id="stockHistoryTableBody">
                            <tr>
                                <td colspan="7" class="text-center py-4 text-muted">
                                    <div class="spinner-border spinner-border-sm text-primary me-2"></div> Loading audit history...
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer border-top px-4 py-3 bg-light">
                <button type="button" class="btn btn-light fw-bold rounded-pill px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- 8. RESERVATION QUEUE MODAL -->
<div class="modal fade" id="reservationQueueModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow-lg">
            <div class="modal-header border-bottom py-3 px-4 bg-light">
                <div class="d-flex align-items-center gap-2">
                    <div class="lib-avatar-badge bg-warning text-white" style="width: 36px; height: 36px;">
                        <i class="ti ti-clock-hour-4"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-dark mb-0">Active Reservation Queue (FIFO)</h5>
                        <div class="text-muted small">First-In-First-Out waiting list with automated 48-hour pickup window management.</div>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="p-3 bg-light rounded-3 mb-3 border d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <span class="text-muted small d-block">Book Title:</span>
                        <strong class="text-dark fs-6" id="resvQueueBookTitle">Loading...</strong>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-2.5 py-1.5 rounded-pill fw-bold" id="resvQueueAvailableBadge">
                            0 Available
                        </span>
                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2.5 py-1.5 rounded-pill fw-bold" id="resvQueueCountBadge">
                            0 in Queue
                        </span>
                    </div>
                </div>

                <div class="table-responsive border rounded-3" style="max-height: 400px; overflow-y: auto;">
                    <table class="lib-table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th style="width: 60px;" class="text-center">Queue #</th>
                                <th>Patron / Borrower</th>
                                <th>Contact / Roll No</th>
                                <th>Requested On</th>
                                <th>Queue Status</th>
                                <th>Holding Window</th>
                                <th class="text-end pe-3">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="resvQueueTableBody">
                            <tr>
                                <td colspan="7" class="text-center py-4 text-muted">
                                    <div class="spinner-border spinner-border-sm text-warning me-2"></div> Loading reservation queue...
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer border-top px-4 py-3 bg-light justify-content-between">
                <button type="button" class="btn btn-outline-primary fw-bold rounded-pill px-3 js-btn-switch-to-history" id="btnResvQueueToHistory">
                    <i class="ti ti-history me-1"></i> Full Reservation History
                </button>
                <button type="button" class="btn btn-light fw-bold rounded-pill px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- 9. RESERVATION HISTORY & AUDIT TRAIL MODAL -->
<div class="modal fade" id="reservationHistoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow-lg">
            <div class="modal-header border-bottom py-3 px-4 bg-light">
                <div class="d-flex align-items-center gap-2">
                    <div class="lib-avatar-badge bg-primary text-white" style="width: 36px; height: 36px;">
                        <i class="ti ti-history"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-dark mb-0">Reservation History & Audit Trail</h5>
                        <div class="text-muted small">Complete lifecycle ledger of all reservations, notifications, fulfillment, and releases.</div>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="p-3 bg-light rounded-3 mb-3 border d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div>
                        <span class="text-muted small d-block">Book Title:</span>
                        <strong class="text-dark fs-6" id="resvHistoryBookTitle">Loading...</strong>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-white text-dark border px-3 py-2 rounded-pill shadow-xs">
                            <i class="ti ti-shield-check text-primary me-1"></i> Tenant-Scoped Audit Log
                        </span>
                    </div>
                </div>

                <div class="table-responsive border rounded-3" style="max-height: 400px; overflow-y: auto;">
                    <table class="lib-table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Requested Date</th>
                                <th>Patron / Borrower</th>
                                <th>Contact / Roll No</th>
                                <th>Lifecycle Status</th>
                                <th>Notified Date</th>
                                <th>Hold Expiry</th>
                            </tr>
                        </thead>
                        <tbody id="resvHistoryTableBody">
                            <tr>
                                <td colspan="6" class="text-center py-4 text-muted">
                                    <div class="spinner-border spinner-border-sm text-primary me-2"></div> Loading reservation history...
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer border-top px-4 py-3 bg-light justify-content-between">
                <button type="button" class="btn btn-outline-warning fw-bold rounded-pill px-3 js-btn-switch-to-queue" id="btnResvHistoryToQueue">
                    <i class="ti ti-clock-hour-4 me-1"></i> Active Reservation Queue
                </button>
                <button type="button" class="btn btn-light fw-bold rounded-pill px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
