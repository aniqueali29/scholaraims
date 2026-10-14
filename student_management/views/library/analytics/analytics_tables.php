<?php
/**
 * View Partial: Library Analytics Tables (Overdue Alerts + Recent Activity)
 */
$overdue_books = $analytics['overdue_books'] ?? [];
$recent_tx = $analytics['recent_transactions'] ?? [];
?>

<!-- 1. OVERDUE BOOKS URGENT ALERT TABLE -->
<?php if (!empty($overdue_books)): ?>
    <div class="lib-table-card mb-3 border-danger-subtle lib-analytics-card">
        <div class="lib-table-header bg-danger-subtle">
            <h5 class="fw-bold text-danger mb-0 fs-6 d-flex align-items-center gap-2">
                <i class="ti ti-alert-triangle"></i> Overdue Loans Requiring Action (<?= count($overdue_books) ?>)
            </h5>
            <span class="badge bg-danger text-white">Immediate Attention</span>
        </div>
        <div class="table-responsive lib-table-responsive">
            <table class="table table-hover align-middle mb-0 lib-analytics-table lib-overdue-table">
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
                        <tr class="lib-card-row lib-overdue-row">
                            <td class="ps-4 lib-cell-title" data-label="Book Title">
                                <div class="lib-book-title-row">
                                    <div class="d-flex align-items-center gap-2 lib-book-heading-wrap">
                                        <i class="fas fa-book-open text-danger lib-book-icon"></i>
                                        <span class="fw-bold text-dark lib-book-title"><?= htmlspecialchars($ob['title']) ?></span>
                                    </div>
                                    <span class="badge bg-danger-subtle text-danger fw-bold lib-days-badge-mob"><?= $daysLate ?>d Late</span>
                                </div>
                                <div class="text-muted small lib-borrower-subtext">
                                    <span class="fw-semibold text-dark"><?= htmlspecialchars($ob['borrower_name'] ?: 'Unknown') ?></span>
                                    <span class="badge bg-light text-dark border ms-1 lib-type-pill"><?= ucfirst(htmlspecialchars($ob['borrower_type'])) ?></span>
                                    <span class="text-danger fw-bold ms-1 lib-due-mob">• Due <?= htmlspecialchars(formatDisplayDate($ob['due_date'] ?? null), ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                            </td>
                            <td class="lib-cell-borrower" data-label="Borrower">
                                <div class="fw-bold text-dark lib-borrower-name"><?= htmlspecialchars($ob['borrower_name'] ?: 'Unknown') ?></div>
                                <div class="text-muted small lib-borrower-email"><?= htmlspecialchars($ob['borrower_email'] ?: '') ?></div>
                            </td>
                            <td class="lib-cell-type" data-label="Type">
                                <span class="badge bg-light text-dark border lib-type-badge"><?= ucfirst(htmlspecialchars($ob['borrower_type'])) ?></span>
                            </td>
                            <td class="lib-cell-due" data-label="Due Date">
                                <span class="small text-danger fw-bold"><?= htmlspecialchars(formatDisplayDate($ob['due_date'] ?? null), ENT_QUOTES, 'UTF-8') ?></span>
                            </td>
                            <td class="lib-cell-days" data-label="Days Overdue">
                                <span class="badge bg-danger-subtle text-danger fw-bold lib-days-badge"><?= $daysLate ?> Days Late</span>
                            </td>
                            <td class="text-end pe-4 lib-cell-action" data-label="Action">
                                <a href="library-transactions" class="btn btn-sm btn-outline-danger fw-bold lib-btn-resolve">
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
<div class="lib-table-card lib-analytics-card">
    <div class="lib-table-header">
        <h5 class="fw-bold text-dark mb-0 fs-6 d-flex align-items-center gap-2">
            <i class="ti ti-history text-primary"></i> Recent Lending Activity
        </h5>
        <span class="badge bg-light text-dark border"><?= (int)($recent_tx['total_records'] ?? 0) ?> Total Logs</span>
    </div>
    <div class="table-responsive lib-table-responsive">
        <table class="table table-hover align-middle mb-0 lib-analytics-table lib-activity-table">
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
                    <tr class="lib-empty-row">
                        <td colspan="7" class="text-center py-4 text-muted small">No transactions recorded yet.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($recent_tx['items'] as $tx): 
                        $statusClass = 'status-' . $tx['status'];
                    ?>
                        <tr class="lib-card-row lib-activity-row">
                            <td class="ps-4 lib-cell-title" data-label="Book Title">
                                <div class="lib-book-title-row">
                                    <div class="d-flex align-items-center gap-2 lib-book-heading-wrap">
                                        <i class="fas fa-book text-primary lib-book-icon"></i>
                                        <span class="fw-bold text-dark lib-book-title"><?= htmlspecialchars($tx['title']) ?></span>
                                    </div>
                                    <span class="badge-tx <?= $statusClass ?> lib-stock-pill-mob"><?= ucfirst(htmlspecialchars($tx['status'])) ?></span>
                                </div>
                                <div class="text-muted small lib-borrower-subtext">
                                    <span class="fw-semibold text-dark"><?= htmlspecialchars($tx['borrower_name'] ?: 'Unknown') ?></span>
                                    <span class="badge bg-light text-dark border ms-1 lib-type-pill"><?= ucfirst(htmlspecialchars($tx['borrower_type'])) ?></span>
                                </div>
                                <div class="lib-mob-dates-strip">
                                    <div class="lib-date-col"><span class="lib-d-lbl">Issue:</span> <span class="lib-d-val"><?= htmlspecialchars(formatDisplayDate($tx['issue_date'] ?? null), ENT_QUOTES, 'UTF-8') ?></span></div>
                                    <div class="lib-date-col"><span class="lib-d-lbl">Due:</span> <span class="lib-d-val fw-bold text-dark"><?= htmlspecialchars(formatDisplayDate($tx['due_date'] ?? null), ENT_QUOTES, 'UTF-8') ?></span></div>
                                    <div class="lib-date-col"><span class="lib-d-lbl">Return:</span> <span class="lib-d-val"><?= !empty($tx['return_date']) ? htmlspecialchars(formatDisplayDate($tx['return_date']), ENT_QUOTES, 'UTF-8') : '<span class="text-muted">—</span>' ?></span></div>
                                </div>
                            </td>
                            <td class="lib-cell-borrower" data-label="Borrower">
                                <div class="fw-bold text-dark lib-borrower-name"><?= htmlspecialchars($tx['borrower_name'] ?: 'Unknown') ?></div>
                            </td>
                            <td class="lib-cell-type" data-label="Borrower Type">
                                <span class="badge bg-light text-dark border lib-type-badge"><?= ucfirst(htmlspecialchars($tx['borrower_type'])) ?></span>
                            </td>
                            <td class="lib-cell-issue" data-label="Issue Date">
                                <span class="small"><?= htmlspecialchars(formatDisplayDate($tx['issue_date'] ?? null), ENT_QUOTES, 'UTF-8') ?></span>
                            </td>
                            <td class="lib-cell-due" data-label="Due Date">
                                <span class="small text-dark fw-semibold"><?= htmlspecialchars(formatDisplayDate($tx['due_date'] ?? null), ENT_QUOTES, 'UTF-8') ?></span>
                            </td>
                            <td class="lib-cell-return" data-label="Return Date">
                                <span class="small"><?= !empty($tx['return_date']) ? htmlspecialchars(formatDisplayDate($tx['return_date']), ENT_QUOTES, 'UTF-8') : '<span class="text-muted">—</span>' ?></span>
                            </td>
                            <td class="text-end pe-4 lib-cell-status" data-label="Status">
                                <span class="badge-tx <?= $statusClass ?>"><?= ucfirst(htmlspecialchars($tx['status'])) ?></span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Pagination Footer -->
    <?php 
    $total_pgs = (int)($recent_tx['total_pages'] ?? 1);
    $curr_pg = (int)($recent_tx['current_page'] ?? 1);
    if ($total_pgs > 1): ?>
        <div class="p-3 border-top d-flex justify-content-between align-items-center flex-wrap gap-2 lib-pagination-wrap">
            <span class="small text-muted lib-pagination-info">
                Page <strong><?= $curr_pg ?></strong> of <strong><?= $total_pgs ?></strong>
            </span>
            <ul class="pagination pagination-sm mb-0 lib-pagination-nav">
                <li class="page-item <?= ($curr_pg <= 1) ? 'disabled' : '' ?>">
                    <button type="button" class="page-link js-analytics-page-btn" data-page="<?= $curr_pg - 1 ?>"><i class="ti ti-chevron-left"></i></button>
                </li>
                <?php for ($p = max(1, $curr_pg - 2); $p <= min($total_pgs, $curr_pg + 2); $p++): ?>
                    <li class="page-item <?= ($p === $curr_pg) ? 'active' : '' ?>">
                        <button type="button" class="page-link js-analytics-page-btn" data-page="<?= $p ?>"><?= $p ?></button>
                    </li>
                <?php endfor; ?>
                <li class="page-item <?= ($curr_pg >= $total_pgs) ? 'disabled' : '' ?>">
                    <button type="button" class="page-link js-analytics-page-btn" data-page="<?= $recent_tx['current_page'] + 1 ?>"><i class="ti ti-chevron-right"></i></button>
                </li>
            </ul>
        </div>
    <?php endif; ?>
</div>
