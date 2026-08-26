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
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-dark">Total Quantity (Copies) *</label>
                            <input type="number" name="total_qty" class="form-control" value="1" min="1" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-dark">Unit Price (PKR)</label>
                            <input type="number" step="0.01" name="price" class="form-control" placeholder="0.00">
                        </div>
                        <div class="col-md-4">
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
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-dark">Total Quantity *</label>
                            <input type="number" name="total_qty" id="edit_total_qty" class="form-control" min="1" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-dark">Unit Price (PKR)</label>
                            <input type="number" step="0.01" name="price" id="edit_price" class="form-control">
                        </div>
                        <div class="col-md-4">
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
