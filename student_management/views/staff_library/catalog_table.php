<?php
/**
 * Staff Library - Catalog Table Partial
 */
?>
<!-- TAB 1: BROWSE CATALOG -->
<div id="libraryBooksSection">
    <!-- Filter bar -->
    <div class="p-3 staff-library-card mb-4" style="background: rgba(255, 255, 255, 0.85);">
        <form id="staffLibFilter" data-ajax-self="1" class="row g-2 align-items-center">
            <div class="col-md-6 position-relative d-flex align-items-center">
                <input type="text" id="staffLibSearch" data-search-enhancer="false" aria-label="Search catalog" class="form-control-saas w-100" placeholder="Search book title, author, or ISBN..." value="<?php echo htmlspecialchars($search ?? ''); ?>">
                <button type="button" class="lib-clear-query" style="<?php echo empty($search) ? 'display:none;' : 'display:inline-flex;'; ?>" aria-label="Clear search"><i class="ti ti-x fas fa-times"></i></button>
            </div>
            <div class="col-md-3">
                <select id="staffLibCat" aria-label="Book category" class="form-select-saas w-100">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo ($category_filter ?? '') === $cat ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($cat); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-primary-saas w-100 py-2">
                    Search
                </button>
            </div>
        </form>
    </div>

    <!-- Catalog List -->
    <div class="staff-library-card p-4" style="background: rgba(255, 255, 255, 0.85);">
        <div class="table-responsive">
            <table class="table align-middle m-0">
                <thead>
                    <tr class="text-muted uppercase" style="font-size: 0.7rem; font-weight: 700; border-bottom: 2px solid #f1f5f9;">
                        <th style="padding: 15px 10px;">Book Information</th>
                        <th style="padding: 15px 10px;">ISBN</th>
                        <th style="padding: 15px 10px;">Category</th>
                        <th style="padding: 15px 10px;">Rack Location</th>
                        <th style="padding: 15px 10px; text-align: center;">Availability</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($books)): ?>
                        <?php foreach ($books as $book): 
                            $isAvailable = ($book['available_qty'] ?? 0) > 0;
                        ?>
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td data-label="" style="padding: 15px 10px;">
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="rounded-3 d-flex align-items-center justify-content-center" style="width: 40px; height: 46px; background: rgba(99, 102, 241, 0.05); color: #6366f1; border: 1px solid rgba(99, 102, 241, 0.1);">
                                            <i class="ti ti-book fs-5"></i>
                                        </div>
                                        <div>
                                            <span class="fw-800 text-slate-800 d-block" style="font-size: 0.9rem;"><?php echo htmlspecialchars($book['title']); ?></span>
                                            <span class="text-muted small">by <?php echo htmlspecialchars($book['author'] ?: 'Unknown Author'); ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td data-label="ISBN" style="padding: 15px 10px;" class="fw-700 text-slate-500 font-monospace small">
                                    <?php echo htmlspecialchars($book['isbn'] ?: '—'); ?>
                                </td>
                                <td data-label="Category" style="padding: 15px 10px;">
                                    <span class="badge bg-indigo-50 text-indigo-600 rounded-pill" style="font-size: 0.65rem; font-weight: 700;"><?php echo htmlspecialchars($book['category'] ?: 'General'); ?></span>
                                </td>
                                <td data-label="Rack" style="padding: 15px 10px;" class="fw-800 text-slate-600 small">
                                    <i class="ti ti-layout-grid me-1 text-indigo-400"></i> <?php echo htmlspecialchars($book['location_rack'] ?: 'N/A'); ?>
                                </td>
                                <td data-label="Availability" style="padding: 15px 10px; text-align: center;">
                                    <?php if ($isAvailable): ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 rounded-pill" style="font-size: 0.7rem; font-weight: 800;">
                                            <span class="status-dot bg-success me-1"></span> Available for Loan
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1 rounded-pill" style="font-size: 0.7rem; font-weight: 800;">
                                            <span class="status-dot bg-danger me-1"></span> Checked Out
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="text-center p-5 text-muted">
                                <i class="ti ti-book mb-2" style="font-size: 3rem; display: block; opacity: 0.3;"></i>
                                No books available matching current search term.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
