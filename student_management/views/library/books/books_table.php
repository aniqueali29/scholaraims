<?php
/**
 * View Partial: Library Books Table & Pagination
 * Unified 1:1 with Admissions & Global Records Design System
 */
?>
<div class="lib-table-card lib-books-card-container">
    <h3 class="lib-register-title"><i class="ti ti-books" aria-hidden="true"></i>Catalog <span><?= number_format($total_records) ?></span></h3>
    <div class="table-responsive lib-table-responsive">
        <table class="lib-table lib-books-table">
            <thead>
                <tr>
                    <th class="ps-3 pe-2 text-center book-col-select" style="width: 44px;">
                        <input type="checkbox" id="selectAllBooks" class="form-check-input shadow-none" title="Select all visible books">
                    </th>
                    <th class="book-col-title">Book Title &amp; Author</th>
                    <th class="book-col-isbn">ISBN / Identifier</th>
                    <th class="book-col-category">Category</th>
                    <th class="book-col-location">Location / Rack</th>
                    <th class="book-col-stock">Stock Status</th>
                    <th class="book-col-price">Price / Source</th>
                    <th class="text-end pe-4 book-col-actions">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($books)): ?>
                    <tr class="lib-empty-row">
                        <td colspan="8" class="lib-empty-state text-center py-5">
                            <div class="lib-empty-icon mb-3">
                                <i class="fas fa-book-open"></i>
                            </div>
                            <?php if (!empty($has_filters)): ?>
                                <h5 class="fw-bold text-dark mb-1">No Matching Books Found</h5>
                                <p class="text-muted mb-3">No library catalog items match your active search or filter criteria.</p>
                                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1.5" id="emptyResetFiltersBtn">
                                    <i class="ti ti-filter-off me-1"></i> Reset Active Filters
                                </button>
                            <?php else: ?>
                                <h5 class="fw-bold text-dark mb-1">Library Catalog is Empty</h5>
                                <p class="text-muted mb-3">No books have been added to your institution's catalog yet.</p>
                                <button type="button" class="btn btn-sm btn-primary rounded-pill px-3.5 py-1.5" data-bs-toggle="modal" data-bs-target="#addBookModal">
                                    <i class="ti ti-plus me-1"></i> Add First Book
                                </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($books as $b): 
                        $total = (int)$b['total_qty'];
                        $avail = (int)$b['available_qty'];
                        $threshold = max(1, (int)($b['low_stock_threshold'] ?? 2));
                        $stockClass = 'status-in-stock';
                        $stockText = "$avail / $total Available";
                        if ($avail <= 0) {
                            $stockClass = 'status-out-of-stock';
                            $stockText = "Out of Stock (0/$total)";
                        } elseif ($avail <= $threshold) {
                            $stockClass = 'status-low-stock';
                            $stockText = "Low Stock ($avail/$total)";
                        }
                        $stockMobileText = $avail <= 0
                            ? "Out 0/$total"
                            : ($avail <= $threshold ? "Low $avail/$total" : "In $avail/$total");
                    ?>
                        <tr class="lib-book-row" data-id="<?= (int)$b['id'] ?>">
                            <td class="ps-3 pe-2 text-center align-middle book-cell-select">
                                <input type="checkbox" class="form-check-input js-book-checkbox shadow-none" value="<?= (int)$b['id'] ?>" data-title="<?= htmlspecialchars($b['title'], ENT_QUOTES, 'UTF-8') ?>" title="Select this book">
                            </td>
                            <td class="book-cell-title" data-label="Book Title & Author">
                                <div class="lib-book-title-row">
                                    <div class="d-flex align-items-center gap-3 lib-book-heading-wrap">
                                        <div class="lib-avatar-badge"><i class="fas fa-book"></i></div>
                                        <div>
                                            <div class="fw-bold text-dark lib-book-heading"><?= htmlspecialchars($b['title'], ENT_QUOTES, 'UTF-8') ?></div>
                                            <div class="text-muted small lib-book-subtext">
                                                <span class="lib-book-author"><?= htmlspecialchars($b['author'] ?: 'Unknown Author', ENT_QUOTES, 'UTF-8') ?></span>
                                                <?php if (!empty($b['publish_year'])): ?>
                                                    <span class="lib-book-meta-dot">•</span> <span class="lib-book-year"><?= htmlspecialchars($b['publish_year'], ENT_QUOTES, 'UTF-8') ?></span>
                                                <?php endif; ?>
                                                <span class="lib-mob-meta-inline">
                                                    <span class="lib-book-meta-dot">•</span>
                                                    <span class="lib-mob-isbn">ISBN: <?= htmlspecialchars($b['isbn'] ?: 'N/A', ENT_QUOTES, 'UTF-8') ?></span>
                                                    <span class="badge bg-light text-dark border ms-1 lib-mob-category"><?= htmlspecialchars($b['category'] ?: 'General', ENT_QUOTES, 'UTF-8') ?></span>
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="book-cell-isbn" data-label="ISBN / Identifier">
                                <span class="lib-field-label">ISBN</span>
                                <span class="lib-field-value">
                                    <strong class="text-primary lib-isbn-code"><?= htmlspecialchars($b['isbn'] ?: 'N/A', ENT_QUOTES, 'UTF-8') ?></strong>
                                </span>
                            </td>
                            <td class="book-cell-category" data-label="Category">
                                <span class="lib-field-label">Category</span>
                                <span class="lib-field-value">
                                    <span class="badge bg-light text-dark border lib-category-badge"><?= htmlspecialchars($b['category'] ?: 'General', ENT_QUOTES, 'UTF-8') ?></span>
                                </span>
                            </td>
                            <td class="book-cell-location" data-label="Location / Rack">
                                <span class="lib-field-label">Location</span>
                                <span class="lib-field-value">
                                    <span class="badge-rack"><i class="ti ti-map-pin"></i> <?= htmlspecialchars($b['location_rack'] ?: 'Unassigned', ENT_QUOTES, 'UTF-8') ?></span>
                                </span>
                                <span class="status-badge <?= $stockClass ?> lib-stock-pill-mob" title="<?= htmlspecialchars($stockText, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($stockMobileText, ENT_QUOTES, 'UTF-8') ?></span>
                                <span class="lib-mob-price fw-bold text-dark"><?= ((float)$b['price'] > 0) ? 'Rs. ' . number_format($b['price'], 2) : '<span class="text-muted">Free</span>' ?></span>
                            </td>
                            <td class="book-cell-stock" data-label="Stock Status">
                                <span class="status-badge <?= $stockClass ?> lib-stock-pill"><?= $stockText ?></span>
                            </td>
                            <td class="book-cell-price" data-label="Price / Source">
                                <span class="lib-field-label">Price & Source</span>
                                <div class="lib-field-value lib-price-group">
                                    <div class="small fw-bold text-dark lib-price-val">
                                        <?= ((float)$b['price'] > 0) ? 'Rs. ' . number_format($b['price'], 2) : '<span class="text-muted">Free / Grant</span>' ?>
                                    </div>
                                    <?php if (!empty($b['book_source'])): ?>
                                        <div class="text-muted lib-source-subtext"><?= htmlspecialchars(ucfirst($b['book_source']), ENT_QUOTES, 'UTF-8') ?><?= !empty($b['source_detail']) ? ': ' . htmlspecialchars($b['source_detail'], ENT_QUOTES, 'UTF-8') : '' ?></div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="text-end pe-4 book-cell-actions" data-label="Actions">
                                <div class="dropdown d-inline-block lib-book-action-menu">
                                    <button type="button" class="action-btn lib-book-action-toggle dropdown-toggle no-caret" data-bs-toggle="dropdown" data-bs-boundary="viewport" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" title="Book actions">
                                        <i class="fas fa-ellipsis-h" aria-hidden="true"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-3 py-2 lib-book-action-dropdown">
                                        <li>
                                            <button type="button" class="dropdown-item py-2 d-flex align-items-center gap-2 js-btn-stock-history"
                                               data-id="<?= $b['id'] ?>"
                                               data-title="<?= htmlspecialchars($b['title'], ENT_QUOTES, 'UTF-8') ?>">
                                                <i class="ti ti-history text-info"></i> Stock audit trail
                                            </button>
                                        </li>
                                        <li>
                                            <button type="button" class="dropdown-item py-2 d-flex align-items-center gap-2 js-btn-resv-queue"
                                               data-id="<?= $b['id'] ?>"
                                               data-title="<?= htmlspecialchars($b['title'], ENT_QUOTES, 'UTF-8') ?>">
                                                <i class="ti ti-clock-hour-4 text-warning"></i> Reservation queue
                                            </button>
                                        </li>
                                        <li>
                                            <button type="button" class="dropdown-item py-2 d-flex align-items-center gap-2 js-btn-resv-history"
                                               data-id="<?= $b['id'] ?>"
                                               data-title="<?= htmlspecialchars($b['title'], ENT_QUOTES, 'UTF-8') ?>">
                                                <i class="ti ti-file-text text-secondary"></i> Reservation history
                                            </button>
                                        </li>
                                        <li>
                                            <button type="button" class="dropdown-item py-2 d-flex align-items-center gap-2 js-btn-edit-book"
                                               data-id="<?= $b['id'] ?>"
                                               data-title="<?= htmlspecialchars($b['title'], ENT_QUOTES, 'UTF-8') ?>"
                                               data-author="<?= htmlspecialchars($b['author'], ENT_QUOTES, 'UTF-8') ?>"
                                               data-isbn="<?= htmlspecialchars($b['isbn'], ENT_QUOTES, 'UTF-8') ?>"
                                               data-publisher="<?= htmlspecialchars($b['publisher'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                               data-publish_year="<?= htmlspecialchars($b['publish_year'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                               data-category="<?= htmlspecialchars($b['category'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                               data-location="<?= htmlspecialchars($b['location_rack'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                               data-qty="<?= $b['total_qty'] ?>"
                                               data-threshold="<?= (int)($b['low_stock_threshold'] ?? 2) ?>"
                                               data-price="<?= $b['price'] ?>"
                                               data-source="<?= htmlspecialchars($b['book_source'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                               data-source_detail="<?= htmlspecialchars($b['source_detail'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                                <i class="ti ti-pencil text-primary"></i> Edit details
                                            </button>
                                        </li>
                                        <li><hr class="dropdown-divider my-1"></li>
                                        <li>
                                            <button type="button" class="dropdown-item py-2 d-flex align-items-center gap-2 text-danger js-btn-delete-book"
                                               data-id="<?= $b['id'] ?>"
                                               data-title="<?= htmlspecialchars($b['title'], ENT_QUOTES, 'UTF-8') ?>">
                                                <i class="ti ti-trash"></i> Delete book
                                            </button>
                                        </li>
                                    </ul>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($total_pages > 1): ?>
        <nav class="lib-catalog-pager" aria-label="Book inventory pages">
            <span>Page <strong><?= (int)$current_page ?></strong> of <strong><?= (int)$total_pages ?></strong> · <?= number_format($total_records) ?> titles</span>
            <div>
                <?php if ($current_page > 1): ?>
                    <button type="button" class="js-book-page-btn" data-page="<?= $current_page - 1 ?>">
                        <i class="ti ti-chevron-left" aria-hidden="true"></i> Previous
                    </button>
                <?php endif; ?>
                <?php if ($current_page < $total_pages): ?>
                    <button type="button" class="js-book-page-btn" data-page="<?= $current_page + 1 ?>">
                        Next <i class="ti ti-chevron-right" aria-hidden="true"></i>
                    </button>
                <?php endif; ?>
            </div>
        </nav>
    <?php endif; ?>
</div>
