<?php
/**
 * View Partial: Library Transactions Table & Pagination
 */
?>
<div class="lib-table-card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th class="ps-4">Book Details</th>
                    <th>Borrower Information</th>
                    <th>Borrower Type</th>
                    <th>Issue Date</th>
                    <th>Due Date</th>
                    <th>Status / Settlement</th>
                    <th class="text-end pe-4">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($transactions)): ?>
                    <tr>
                        <td colspan="7" class="text-center lib-empty-state">
                            <div class="lib-empty-icon">
                                <i class="ti ti-arrows-exchange"></i>
                            </div>
                            <h5 class="fw-bold text-dark mb-1">No Transactions Found</h5>
                            <p class="text-muted small mb-0">No lending records match the selected status or search filter.</p>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php 
                    $today = date('Y-m-d');
                    foreach ($transactions as $t): 
                        $isOverdue = ($t['status'] === 'issued' && $t['due_date'] < $today);
                        $statusClass = 'status-' . $t['status'];
                        $statusLabel = ucfirst($t['status']);
                        
                        if ($isOverdue) {
                            $statusClass = 'status-overdue';
                            $daysLate = (int)((strtotime($today) - strtotime($t['due_date'])) / 86400);
                            $statusLabel = "Overdue ($daysLate d)";
                        }
                    ?>
                        <tr>
                            <td class="ps-4">
                                <div class="d-flex align-items-center gap-3">
                                    <div class="lib-avatar-badge"><i class="ti ti-book"></i></div>
                                    <div>
                                        <div class="fw-bold text-dark"><?= htmlspecialchars($t['book_title']) ?></div>
                                        <div class="text-muted small">ISBN: <?= htmlspecialchars($t['isbn'] ?: 'N/A') ?> <?= !empty($t['location_rack']) ? '• Rack ' . htmlspecialchars($t['location_rack']) : '' ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="fw-bold text-dark"><?= htmlspecialchars($t['borrower_name'] ?: 'Unknown') ?></div>
                                <div class="text-muted small">
                                    <?php if (!empty($t['student_roll'])): ?>
                                        Roll: <code><?= htmlspecialchars($t['student_roll']) ?></code>
                                    <?php elseif (!empty($t['borrower_email'])): ?>
                                        <?= htmlspecialchars($t['borrower_email']) ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border">
                                    <i class="<?= ($t['borrower_type'] === 'student') ? 'ti ti-school' : 'ti ti-user' ?> me-1"></i>
                                    <?= ucfirst(htmlspecialchars($t['borrower_type'])) ?>
                                </span>
                            </td>
                            <td>
                                <span class="small fw-semibold"><?= date('M d, Y', strtotime($t['issue_date'])) ?></span>
                            </td>
                            <td>
                                <span class="small fw-bold <?= $isOverdue ? 'text-danger' : 'text-dark' ?>">
                                    <?= date('M d, Y', strtotime($t['due_date'])) ?>
                                </span>
                            </td>
                            <td>
                                <div>
                                    <span class="badge-tx <?= $statusClass ?>"><?= $statusLabel ?></span>
                                </div>
                                <?php if ((float)$t['fine_amount'] > 0): ?>
                                    <div class="text-danger fw-bold small mt-1">Fine: Rs. <?= number_format($t['fine_amount'], 2) ?></div>
                                <?php endif; ?>
                                <?php if ((float)$t['lost_penalty_fee'] > 0): ?>
                                    <div class="text-danger fw-bold small mt-1">Penalty: Rs. <?= number_format($t['lost_penalty_fee'], 2) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end pe-4">
                                <?php if ($t['status'] === 'issued'): ?>
                                    <button type="button" class="btn btn-sm btn-outline-success fw-bold me-1 js-btn-return-book"
                                            data-id="<?= $t['id'] ?>"
                                            data-title="<?= htmlspecialchars($t['book_title']) ?>"
                                            data-borrower="<?= htmlspecialchars($t['borrower_name']) ?>"
                                            data-due="<?= $t['due_date'] ?>"
                                            data-is-overdue="<?= $isOverdue ? '1' : '0' ?>"
                                            data-overdue-days="<?= $isOverdue ? $daysLate : 0 ?>">
                                        <i class="ti ti-check me-1"></i> Return
                                    </button>
                                    <button type="button" class="btn btn-sm btn-light border text-danger js-btn-mark-lost"
                                            data-id="<?= $t['id'] ?>"
                                            data-title="<?= htmlspecialchars($t['book_title']) ?>"
                                            data-borrower="<?= htmlspecialchars($t['borrower_name']) ?>"
                                            title="Mark as Lost / Damaged">
                                        <i class="ti ti-ban"></i>
                                    </button>
                                <?php else: ?>
                                    <span class="text-muted small"><i class="ti ti-check-double text-success me-1"></i> Closed</span>
                                <?php endif; ?>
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
                Showing page <strong><?= $current_page ?></strong> of <strong><?= $total_pages ?></strong> (<?= $total_records ?> total records)
            </span>
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item <?= ($current_page <= 1) ? 'disabled' : '' ?>">
                    <button type="button" class="page-link js-tx-page-btn" data-page="<?= $current_page - 1 ?>"><i class="ti ti-chevron-left"></i></button>
                </li>
                <?php for ($p = max(1, $current_page - 2); $p <= min($total_pages, $current_page + 2); $p++): ?>
                    <li class="page-item <?= ($p === $current_page) ? 'active' : '' ?>">
                        <button type="button" class="page-link js-tx-page-btn" data-page="<?= $p ?>"><?= $p ?></button>
                    </li>
                <?php endfor; ?>
                <li class="page-item <?= ($current_page >= $total_pages) ? 'disabled' : '' ?>">
                    <button type="button" class="page-link js-tx-page-btn" data-page="<?= $current_page + 1 ?>"><i class="ti ti-chevron-right"></i></button>
                </li>
            </ul>
        </div>
    <?php endif; ?>
</div>
