<?php
/**
 * View Partial: Library Books Table & Pagination
 */
?>
<div class="lib-table-card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th class="ps-4">Book Title & Author</th>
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
                        <td colspan="7" class="text-center lib-empty-state">
                            <div class="lib-empty-icon">
                                <i class="ti ti-books"></i>
                            </div>
                            <h5 class="fw-bold text-dark mb-1">No Books Found</h5>
                            <p class="text-muted small mb-0">No books match your active search or category filters.</p>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($books as $b): 
                        $total = (int)$b['total_qty'];
                        $avail = (int)$b['available_qty'];
                        $stockClass = 'in-stock';
                        $stockText = "$avail / $total Available";
                        if ($avail <= 0) {
                            $stockClass = 'out-of-stock';
                            $stockText = "Out of Stock (0/$total)";
                        } elseif ($avail <= 2) {
                            $stockClass = 'low-stock';
                            $stockText = "Low Stock ($avail/$total)";
                        }
                    ?>
                        <tr>
                            <td class="ps-4">
                                <div class="d-flex align-items-center gap-3">
                                    <div class="lib-avatar-badge"><i class="ti ti-book"></i></div>
                                    <div>
                                        <div class="fw-bold text-dark"><?= htmlspecialchars($b['title']) ?></div>
                                        <div class="text-muted small"><?= htmlspecialchars($b['author'] ?: 'Unknown Author') ?> <?= !empty($b['publish_year']) ? '• ' . htmlspecialchars($b['publish_year']) : '' ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <code class="fw-bold text-primary"><?= htmlspecialchars($b['isbn'] ?: 'N/A') ?></code>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border"><?= htmlspecialchars($b['category'] ?: 'General') ?></span>
                            </td>
                            <td>
                                <span class="badge-rack"><i class="ti ti-map-pin"></i> <?= htmlspecialchars($b['location_rack'] ?: 'Unassigned') ?></span>
                            </td>
                            <td>
                                <span class="badge-stock <?= $stockClass ?>"><?= $stockText ?></span>
                            </td>
                            <td>
                                <div class="small fw-bold text-dark">
                                    <?= ((float)$b['price'] > 0) ? 'Rs. ' . number_format($b['price'], 2) : '<span class="text-muted">Free / Grant</span>' ?>
                                </div>
                                <?php if (!empty($b['book_source'])): ?>
                                    <div class="text-muted" style="font-size:0.7rem;"><?= htmlspecialchars(ucfirst($b['book_source'])) ?>: <?= htmlspecialchars($b['source_detail']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end pe-4">
                                <div class="dropdown">
                                    <button class="btn btn-sm btn-light border px-2" type="button" data-bs-toggle="dropdown">
                                        <i class="ti ti-dots-vertical"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                        <li>
                                            <button type="button" class="dropdown-item js-btn-edit-book"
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
                                               data-source_detail="<?= htmlspecialchars($b['source_detail']) ?>">
                                                <i class="ti ti-edit text-primary me-2"></i> Edit Details
                                            </button>
                                        </li>
                                        <li>
                                            <button type="button" class="dropdown-item js-btn-delete-book text-danger"
                                               data-id="<?= $b['id'] ?>"
                                               data-title="<?= htmlspecialchars($b['title']) ?>">
                                                <i class="ti ti-trash me-2"></i> Remove from Catalog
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

    <!-- Pagination Footer -->
    <?php if ($total_pages > 1): ?>
        <div class="p-3 border-top d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span class="small text-muted">
                Showing page <strong><?= $current_page ?></strong> of <strong><?= $total_pages ?></strong> (<?= $total_records ?> total books)
            </span>
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item <?= ($current_page <= 1) ? 'disabled' : '' ?>">
                    <button type="button" class="page-link js-book-page-btn" data-page="<?= $current_page - 1 ?>"><i class="ti ti-chevron-left"></i></button>
                </li>
                <?php for ($p = max(1, $current_page - 2); $p <= min($total_pages, $current_page + 2); $p++): ?>
                    <li class="page-item <?= ($p === $current_page) ? 'active' : '' ?>">
                        <button type="button" class="page-link js-book-page-btn" data-page="<?= $p ?>"><?= $p ?></button>
                    </li>
                <?php endfor; ?>
                <li class="page-item <?= ($current_page >= $total_pages) ? 'disabled' : '' ?>">
                    <button type="button" class="page-link js-book-page-btn" data-page="<?= $current_page + 1 ?>"><i class="ti ti-chevron-right"></i></button>
                </li>
            </ul>
        </div>
    <?php endif; ?>
</div>
