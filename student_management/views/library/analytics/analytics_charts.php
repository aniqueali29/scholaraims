<?php
/**
 * View Partial: Library Analytics Charts
 */
$top_books = $analytics['top_books'];
$categories_dist = $analytics['categories_dist'];
?>
<div class="row g-4 mb-4">
    <!-- Top Borrowed Books -->
    <div class="col-lg-6">
        <div class="lib-table-card h-100">
            <div class="lib-table-header">
                <h5 class="fw-bold text-dark mb-0 fs-6 d-flex align-items-center gap-2">
                    <i class="ti ti-flame text-danger"></i> Most Borrowed Books
                </h5>
                <span class="badge bg-light text-dark border">Top 5 All-Time</span>
            </div>
            <div class="card-body p-4">
                <?php if (empty($top_books)): ?>
                    <div class="text-center py-4 text-muted small">No lending records recorded yet.</div>
                <?php else: ?>
                    <div class="d-flex flex-column gap-3">
                        <?php 
                        $maxBorrows = max(1, (int)($top_books[0]['borrows'] ?? 1));
                        foreach ($top_books as $idx => $tb): 
                            $pct = round(($tb['borrows'] / $maxBorrows) * 100);
                        ?>
                            <div>
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="small fw-bold text-dark text-truncate" style="max-width: 80%;">
                                        <span class="text-muted me-1">#<?= $idx + 1 ?></span> <?= htmlspecialchars($tb['title']) ?>
                                    </span>
                                    <span class="badge bg-primary-subtle text-primary fw-bold"><?= $tb['borrows'] ?> checkouts</span>
                                </div>
                                <div class="progress" style="height: 6px; border-radius: 99px;">
                                    <div class="progress-bar bg-primary" role="progressbar" style="width: <?= $pct ?>%;"></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Category Distribution -->
    <div class="col-lg-6">
        <div class="lib-table-card h-100">
            <div class="lib-table-header">
                <h5 class="fw-bold text-dark mb-0 fs-6 d-flex align-items-center gap-2">
                    <i class="ti ti-chart-pie text-primary"></i> Inventory by Category
                </h5>
                <span class="badge bg-light text-dark border">Top Categories</span>
            </div>
            <div class="card-body p-4">
                <?php if (empty($categories_dist)): ?>
                    <div class="text-center py-4 text-muted small">No category data available.</div>
                <?php else: ?>
                    <div class="row g-2">
                        <?php foreach ($categories_dist as $cd): ?>
                            <div class="col-6">
                                <div class="p-3 bg-light rounded-3">
                                    <div class="text-muted small fw-bold text-truncate"><?= htmlspecialchars((string)($cd['category'] ?? 'Uncategorized')) ?></div>
                                    <div class="d-flex justify-content-between align-items-end mt-2">
                                        <h5 class="fw-bold text-dark mb-0"><?= number_format($cd['total_copies']) ?></h5>
                                        <span class="text-muted" style="font-size:0.75rem;"><?= $cd['book_count'] ?> titles</span>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
