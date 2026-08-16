<?php
/**
 * View Partial: Library Analytics Tables (Overdue Alerts + Recent Activity)
 */
$overdue_books = $analytics['overdue_books'];
$recent_tx = $analytics['recent_transactions'];
?>

<!-- 1. OVERDUE BOOKS URGENT ALERT TABLE -->
<?php if (!empty($overdue_books)): ?>
    <div class="lib-table-card mb-4 border-danger-subtle">
        <div class="lib-table-header bg-danger-subtle">
            <h5 class="fw-bold text-danger mb-0 fs-6 d-flex align-items-center gap-2">
                <i class="ti ti-alert-triangle"></i> Overdue Loans Requiring Action (<?= count($overdue_books) ?>)
            </h5>
            <span class="badge bg-danger text-white">Immediate Attention</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-4">Book Title</th>
                        <th>Borrower</th>
                        <th>Type</th>
                        <th>Due Date</th>
                        <th>Days Overdue</th>
                        <th class="text-end pe-4">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $today = date('Y-m-d');
                    foreach ($overdue_books as $ob): 
                        $daysLate = (int)((strtotime($today) - strtotime($ob['due_date'])) / 86400);
                    ?>
                        <tr>
                            <td class="ps-4">
                                <span class="fw-bold text-dark"><?= htmlspecialchars($ob['title']) ?></span>
                            </td>
                            <td>
                                <div class="fw-bold text-dark"><?= htmlspecialchars($ob['borrower_name'] ?: 'Unknown') ?></div>
                                <div class="text-muted small"><?= htmlspecialchars($ob['borrower_email'] ?: '') ?></div>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border"><?= ucfirst(htmlspecialchars($ob['borrower_type'])) ?></span>
                            </td>
                            <td>
                                <span class="small text-danger fw-bold"><?= date('M d, Y', strtotime($ob['due_date'])) ?></span>
                            </td>
                            <td>
                                <span class="badge bg-danger-subtle text-danger fw-bold"><?= $daysLate ?> Days Late</span>
                            </td>
                            <td class="text-end pe-4">
                                <a href="library-transactions" class="btn btn-sm btn-outline-danger fw-bold">
                                    <i class="ti ti-arrow-right me-1"></i> Resolve
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<!-- 2. RECENT ACTIVITY LOG TABLE -->
<div class="lib-table-card">
    <div class="lib-table-header">
        <h5 class="fw-bold text-dark mb-0 fs-6 d-flex align-items-center gap-2">
            <i class="ti ti-history text-primary"></i> Recent Lending Activity
        </h5>
        <span class="badge bg-light text-dark border"><?= $recent_tx['total_records'] ?> Total Logs</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th class="ps-4">Book Title</th>
                    <th>Borrower Name</th>
                    <th>Borrower Type</th>
                    <th>Issue Date</th>
                    <th>Due Date</th>
                    <th>Return Date</th>
                    <th class="text-end pe-4">Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($recent_tx['items'])): ?>
                    <tr>
                        <td colspan="7" class="text-center py-4 text-muted small">No transactions recorded yet.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($recent_tx['items'] as $tx): 
                        $statusClass = 'status-' . $tx['status'];
                    ?>
                        <tr>
                            <td class="ps-4">
                                <span class="fw-bold text-dark"><?= htmlspecialchars($tx['title']) ?></span>
                            </td>
                            <td>
                                <span class="fw-semibold text-dark"><?= htmlspecialchars($tx['borrower_name'] ?: 'Unknown') ?></span>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border"><?= ucfirst(htmlspecialchars($tx['borrower_type'])) ?></span>
                            </td>
                            <td>
                                <span class="small"><?= date('M d, Y', strtotime($tx['issue_date'])) ?></span>
                            </td>
                            <td>
                                <span class="small"><?= date('M d, Y', strtotime($tx['due_date'])) ?></span>
                            </td>
                            <td>
                                <span class="small"><?= !empty($tx['return_date']) ? date('M d, Y', strtotime($tx['return_date'])) : '<span class="text-muted">—</span>' ?></span>
                            </td>
                            <td class="text-end pe-4">
                                <span class="badge-tx <?= $statusClass ?>"><?= ucfirst(htmlspecialchars($tx['status'])) ?></span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Pagination Footer -->
    <?php if ($recent_tx['total_pages'] > 1): ?>
        <div class="p-3 border-top d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span class="small text-muted">
                Page <strong><?= $recent_tx['current_page'] ?></strong> of <strong><?= $recent_tx['total_pages'] ?></strong>
            </span>
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item <?= ($recent_tx['current_page'] <= 1) ? 'disabled' : '' ?>">
                    <a class="page-link js-analytics-page-btn" href="#" data-page="<?= $recent_tx['current_page'] - 1 ?>"><i class="ti ti-chevron-left"></i></a>
                </li>
                <?php for ($p = max(1, $recent_tx['current_page'] - 2); $p <= min($recent_tx['total_pages'], $recent_tx['current_page'] + 2); $p++): ?>
                    <li class="page-item <?= ($p === $recent_tx['current_page']) ? 'active' : '' ?>">
                        <a class="page-link js-analytics-page-btn" href="#" data-page="<?= $p ?>"><?= $p ?></a>
                    </li>
                <?php endfor; ?>
                <li class="page-item <?= ($recent_tx['current_page'] >= $recent_tx['total_pages']) ? 'disabled' : '' ?>">
                    <a class="page-link js-analytics-page-btn" href="#" data-page="<?= $recent_tx['current_page'] + 1 ?>"><i class="ti ti-chevron-right"></i></a>
                </li>
            </ul>
        </div>
    <?php endif; ?>
</div>
