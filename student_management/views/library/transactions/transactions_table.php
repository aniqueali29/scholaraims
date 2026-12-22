<?php
/**
 * View Partial: Library Transactions Table & Pagination
 * Unified 1:1 with Admissions & Global Records Design System
 */
?>
<div class="lib-table-card">
    <h3 class="lib-register-title"><i class="ti ti-arrows-exchange" aria-hidden="true"></i>Loan register <span><?= number_format($total_records) ?></span></h3>
    <div class="table-responsive">
        <table class="lib-table">
            <thead>
                <tr>
                    <th scope="col">Book</th>
                    <th scope="col">Borrower</th>
                    <th scope="col">Issued</th>
                    <th scope="col">Due date</th>
                    <th scope="col">Loan status</th>
                    <th scope="col">Charges &amp; invoice</th>
                    <th scope="col" class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($transactions)): ?>
                    <tr>
                        <td colspan="7" class="lib-empty-state">
                            <i class="fas fa-exchange-alt"></i>
                            <h5>No Transactions Found</h5>
                            <p>No lending records match the selected status or search filter.</p>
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
                            <td data-label="" class="ps-3 ps-md-4">
                                <div class="d-flex align-items-center gap-3">
                                    <div class="lib-avatar-badge flex-shrink-0"><i class="fas fa-book"></i></div>
                                    <div>
                                        <div class="fw-bold text-dark text-truncate" style="max-width: 220px;" title="<?= htmlspecialchars($t['book_title'] ?? $t['title'] ?? '') ?>"><?= htmlspecialchars($t['book_title'] ?? $t['title'] ?? 'Untitled Book') ?></div>
                                        <div class="text-muted small">ISBN: <?= htmlspecialchars($t['isbn'] ?? 'N/A') ?> <?= !empty($t['location_rack']) ? '• Rack ' . htmlspecialchars($t['location_rack']) : '' ?></div>
                                    </div>
                                </div>
                            </td>
                            <td data-label="Borrower">
                                <div class="fw-bold text-dark text-truncate" style="max-width: 200px;" title="<?= htmlspecialchars($t['borrower_name'] ?? 'Unknown') ?>"><?= htmlspecialchars($t['borrower_name'] ?? 'Unknown') ?></div>
                                <div class="loan-borrower-meta">
                                    <?= htmlspecialchars(ucfirst($t['borrower_type'] ?? 'student')) ?>
                                    <?php if (!empty($t['student_roll'])): ?>
                                        · <?= htmlspecialchars($t['student_roll']) ?>
                                    <?php elseif (!empty($t['borrower_email'])): ?>
                                        · <?= htmlspecialchars($t['borrower_email']) ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td data-label="Issued">
                                <span class="small fw-semibold text-muted text-nowrap"><?= htmlspecialchars(formatDisplayDate($t['issue_date'] ?? null), ENT_QUOTES, 'UTF-8') ?></span>
                            </td>
                            <td data-label="Due">
                                <span class="small fw-bold text-nowrap <?= $isOverdue ? 'text-danger' : 'text-dark' ?>">
                                    <?= htmlspecialchars(formatDisplayDate($t['due_date'] ?? null), ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </td>
                            <td data-label="Loan status">
                                <span class="status-badge <?= htmlspecialchars($statusClass) ?>"><?= htmlspecialchars($statusLabel) ?></span>
                            </td>
                            <td data-label="Charges &amp; invoice">
                                <?php if ((float)($t['fine_amount'] ?? 0) > 0): ?>
                                    <div class="loan-charge">Fine <strong>Rs. <?= number_format($t['fine_amount'], 2) ?></strong></div>
                                <?php endif; ?>
                                <?php if ((float)($t['lost_penalty_fee'] ?? 0) > 0): ?>
                                    <div class="loan-charge">Penalty <strong>Rs. <?= number_format($t['lost_penalty_fee'], 2) ?></strong></div>
                                <?php endif; ?>
                                <?php if (!empty($t['invoice_id'])): ?>
                                    <?php $invStatus = $t['invoice_status'] ?? 'unpaid'; ?>
                                    <div class="loan-invoice">
                                        <span><i class="ti ti-receipt" aria-hidden="true"></i> #<?= (int)$t['invoice_id'] ?></span>
                                        <span class="loan-invoice-state <?= $invStatus === 'paid' ? 'is-paid' : ($invStatus === 'overdue' ? 'is-overdue' : '') ?>"><?= htmlspecialchars(ucfirst(str_replace('_', ' ', $invStatus))) ?></span>
                                    </div>
                                <?php elseif ((float)($t['fine_amount'] ?? 0) <= 0 && (float)($t['lost_penalty_fee'] ?? 0) <= 0): ?>
                                    <span class="loan-no-charge">None</span>
                                <?php endif; ?>
                            </td>
                            <td data-label="" class="text-end pe-3 pe-md-4">
                                <div class="d-flex gap-2 justify-content-end align-items-center text-nowrap">
                                    <?php if (($t['status'] ?? '') === 'issued' || ($t['status'] ?? '') === 'overdue'): ?>
                                        <button type="button" class="btn-action-return js-btn-return-book"
                                                data-id="<?= $t['id'] ?>"
                                                data-title="<?= htmlspecialchars($t['book_title'] ?? $t['title'] ?? '') ?>"
                                                data-borrower="<?= htmlspecialchars($t['borrower_name'] ?? '') ?>"
                                                data-borrower-type="<?= htmlspecialchars($t['borrower_type'] ?? 'student') ?>"
                                                data-due="<?= $t['due_date'] ?? '' ?>"
                                                data-is-overdue="<?= $isOverdue ? '1' : '0' ?>"
                                                data-overdue-days="<?= $isOverdue ? $daysLate : 0 ?>"
                                                aria-label="Return book" title="Process Return">
                                            <i class="ti ti-arrow-back-up"></i> <span>Return</span>
                                        </button>
                                        <button type="button" class="btn-action-renew js-btn-renew-book"
                                                data-id="<?= $t['id'] ?>"
                                                data-title="<?= htmlspecialchars($t['book_title'] ?? $t['title'] ?? '') ?>"
                                                data-borrower="<?= htmlspecialchars($t['borrower_name'] ?? '') ?>"
                                                data-borrower-type="<?= htmlspecialchars($t['borrower_type'] ?? 'student') ?>"
                                                data-due="<?= $t['due_date'] ?? '' ?>"
                                                data-is-overdue="<?= $isOverdue ? '1' : '0' ?>"
                                                data-overdue-days="<?= $isOverdue ? $daysLate : 0 ?>"
                                                aria-label="Renew loan" title="Renew Loan">
                                            <i class="ti ti-refresh"></i> <span>Renew</span>
                                        </button>
                                        <button type="button" class="action-btn delete js-btn-mark-lost"
                                                data-id="<?= $t['id'] ?>"
                                                data-title="<?= htmlspecialchars($t['book_title'] ?? $t['title'] ?? '') ?>"
                                                data-borrower="<?= htmlspecialchars($t['borrower_name'] ?? '') ?>"
                                                data-borrower-type="<?= htmlspecialchars($t['borrower_type'] ?? 'student') ?>"
                                                data-price="<?= htmlspecialchars(number_format((float)($t['price'] ?? 0), 2, '.', '')) ?>"
                                                aria-label="Report lost or damaged book" title="Report Lost / Damaged">
                                            <i class="ti ti-ban"></i>
                                        </button>
                                    <?php else: ?>
                                        <span class="loan-closed"><i class="ti ti-lock" aria-hidden="true"></i> Loan closed</span>
                                    <?php endif; ?>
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
                Showing page <strong><?= $current_page ?></strong> of <strong><?= $total_pages ?></strong> (<?= $total_records ?> total records)
            </span>
            <div class="d-flex gap-2">
                <?php if ($current_page > 1): ?>
                    <button type="button" class="btn-filter js-tx-page-btn admissions-pagination-prev" data-page="<?= $current_page - 1 ?>">&laquo; Prev</button>
                <?php endif; ?>
                <?php if ($current_page < $total_pages): ?>
                    <button type="button" class="btn-filter js-tx-page-btn admissions-pagination-next" data-page="<?= $current_page + 1 ?>">Next &raquo;</button>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
