<?php
/**
 * View Partial: Library Books Table & Pagination
 * Unified 1:1 with Admissions & Global Records Design System
 */
?>
<div class="lib-table-card">
    <div class="table-responsive">
        <table class="lib-table">
            <thead>
                <tr>
                    <th class="ps-4">Book Title &amp; Author</th>
                    <th>ISBN / Identifier</th>
                    <th>Category</th>
                    <th>Location / Rack</th>
                    <th>Stock Status</th>
                    <th>Price / Source</th>
                    <th class="text-end pe-4">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($books)): ?>
                    <tr>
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
                        <tr>
                            <td class="ps-4">
                                <div class="d-flex align-items-center gap-3">
                                    <div class="lib-avatar-badge"><i class="fas fa-book"></i></div>
                                    <div>
                                        <div class="fw-bold text-dark"><?= htmlspecialchars($b['title']) ?></div>
                                        <div class="text-muted small"><?= htmlspecialchars($b['author'] ?: 'Unknown Author') ?> <?= !empty($b['publish_year']) ? '• ' . htmlspecialchars($b['publish_year']) : '' ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <strong class="text-primary"><?= htmlspecialchars($b['isbn'] ?: 'N/A') ?></strong>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border"><?= htmlspecialchars($b['category'] ?: 'General') ?></span>
                            </td>
                            <td>
                                <span class="badge-rack"><i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($b['location_rack'] ?: 'Unassigned') ?></span>
                            </td>
                            <td>
                                <span class="status-badge <?= $stockClass ?>"><?= $stockText ?></span>
                            </td>
                            <td>
                                <div class="small fw-bold text-dark">
                                    <?= ((float)$b['price'] > 0) ? 'Rs. ' . number_format($b['price'], 2) : '<span class="text-muted">Free / Grant</span>' ?>
                                </div>
                                <?php if (!empty($b['book_source'])): ?>
                                    <div class="text-muted" style="font-size:0.75rem;"><?= htmlspecialchars(ucfirst($b['book_source'])) ?>: <?= htmlspecialchars($b['source_detail']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end pe-4">
                                <div class="d-flex gap-2 justify-content-end">
                                    <button type="button" class="action-btn js-btn-edit-book"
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
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <button type="button" class="action-btn delete js-btn-delete-book"
                                       data-id="<?= $b['id'] ?>"
                                       data-title="<?= htmlspecialchars($b['title']) ?>"
                                       title="Remove Book">
                                        <i class="fas fa-trash-alt"></i>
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
