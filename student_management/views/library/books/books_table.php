<?php
/**
 * View Partial: Library Books Table & Pagination
 * Unified 1:1 with Admissions & Global Records Design System
 */
?>
<div class="lib-table-card lib-books-card-container">
    <div class="table-responsive lib-table-responsive">
        <table class="lib-table lib-books-table">
            <thead>
                <tr>
                    <th class="ps-4 book-col-title">Book Title &amp; Author</th>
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
                        <td colspan="7" class="lib-empty-state">
                            <i class="fas fa-book-open"></i>
                            <h5>No Books Found</h5>
                            <p>No books match your active search or category filters.</p>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($books as $b): 
                        $total = (int)$b['total_qty'];
                        $avail = (int)$b['available_qty'];
                        $stockClass = 'status-in-stock';
                        $stockText = "$avail / $total Available";
                        if ($avail <= 0) {
                            $stockClass = 'status-out-of-stock';
                            $stockText = "Out of Stock (0/$total)";
                        } elseif ($avail <= 2) {
                            $stockClass = 'status-low-stock';
                            $stockText = "Low Stock ($avail/$total)";
                        }
                    ?>
                        <tr class="lib-book-row">
                            <td class="ps-4 book-cell-title" data-label="Book Title & Author">
                                <div class="lib-book-title-row">
                                    <div class="d-flex align-items-center gap-2 lib-book-heading-wrap">
                                        <div class="lib-avatar-badge"><i class="fas fa-book"></i></div>
                                        <div class="fw-bold text-dark lib-book-heading"><?= htmlspecialchars($b['title']) ?></div>
                                    </div>
                                    <span class="status-badge <?= $stockClass ?> lib-stock-pill-mob"><?= $stockText ?></span>
                                </div>
                                <div class="text-muted small lib-book-subtext">
                                    <span class="lib-book-author"><?= htmlspecialchars($b['author'] ?: 'Unknown Author') ?></span>
                                    <?php if (!empty($b['publish_year'])): ?>
                                        <span class="lib-book-meta-dot">•</span> <span class="lib-book-year"><?= htmlspecialchars($b['publish_year']) ?></span>
                                    <?php endif; ?>
                                    <span class="lib-mob-meta-inline">
                                        <span class="lib-book-meta-dot">•</span>
                                        <span class="lib-mob-isbn">ISBN: <?= htmlspecialchars($b['isbn'] ?: 'N/A') ?></span>
                                        <span class="badge bg-light text-dark border ms-1 lib-mob-category"><?= htmlspecialchars($b['category'] ?: 'General') ?></span>
                                    </span>
                                </div>
                            </td>
                            <td class="book-cell-isbn" data-label="ISBN / Identifier">
                                <span class="lib-field-label">ISBN</span>
                                <span class="lib-field-value">
                                    <strong class="text-primary lib-isbn-code"><?= htmlspecialchars($b['isbn'] ?: 'N/A') ?></strong>
                                </span>
                            </td>
                            <td class="book-cell-category" data-label="Category">
                                <span class="lib-field-label">Category</span>
                                <span class="lib-field-value">
                                    <span class="badge bg-light text-dark border lib-category-badge"><?= htmlspecialchars($b['category'] ?: 'General') ?></span>
                                </span>
                            </td>
                            <td class="book-cell-location" data-label="Location / Rack">
                                <span class="lib-field-label">Location</span>
                                <span class="lib-field-value">
                                    <span class="badge-rack"><i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($b['location_rack'] ?: 'Unassigned') ?></span>
                                </span>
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
                                        <div class="text-muted lib-source-subtext"><?= htmlspecialchars(ucfirst($b['book_source'])) ?>: <?= htmlspecialchars($b['source_detail']) ?></div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="text-end pe-4 book-cell-actions" data-label="Actions">
                                <div class="d-flex gap-2 justify-content-end lib-book-action-buttons">
                                    <button type="button" class="action-btn js-btn-edit-book lib-book-btn-edit"
                                       data-id="<?= $b['id'] ?>"
                                       data-title="<?= htmlspecialchars($b['title']) ?>"
                                       data-author="<?= htmlspecialchars($b['author']) ?>"
                                       data-isbn="<?= htmlspecialchars($b['isbn']) ?>"
                                       data-publisher="<?= htmlspecialchars($b['publisher']) ?>"
                                       data-publish_year="<?= htmlspecialchars($b['publish_year']) ?>"
                                       data-category="<?= htmlspecialchars($b['category']) ?>"
                                       data-location="<?= htmlspecialchars($b['location_rack']) ?>"
                                       data-qty="<?= $b['total_qty'] ?>"
                                       data-price="<?= $b['price'] ?>"
                                       data-source="<?= htmlspecialchars($b['book_source']) ?>"
                                       data-source_detail="<?= htmlspecialchars($b['source_detail']) ?>"
                                       title="Edit Details">
                                        <i class="fas fa-edit"></i><span class="lib-btn-label">Edit</span>
                                    </button>
                                    <button type="button" class="action-btn delete js-btn-delete-book lib-book-btn-delete"
                                       data-id="<?= $b['id'] ?>"
                                       data-title="<?= htmlspecialchars($b['title']) ?>"
                                       title="Remove Book">
                                        <i class="fas fa-trash-alt"></i><span class="lib-btn-label">Delete</span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Pagination Footer (Matches Admissions) -->
    <?php if ($total_pages > 1): ?>
        <div class="d-flex justify-content-between align-items-center p-3 border-top flex-wrap gap-2">
            <span class="admissions-pagination-info">
                Showing page <strong><?= $current_page ?></strong> of <strong><?= $total_pages ?></strong> (<?= $total_records ?> total books)
            </span>
            <div class="d-flex gap-2">
                <?php if ($current_page > 1): ?>
                    <button type="button" class="btn-filter js-book-page-btn admissions-pagination-prev" data-page="<?= $current_page - 1 ?>">&laquo; Prev</button>
                <?php endif; ?>
                <?php if ($current_page < $total_pages): ?>
                    <button type="button" class="btn-filter js-book-page-btn admissions-pagination-next" data-page="<?= $current_page + 1 ?>">Next &raquo;</button>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
