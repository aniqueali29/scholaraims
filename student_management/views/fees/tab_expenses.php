<?php
/**
 * Expenses List Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 * FoxPro Parity Phase 6.5 — Advanced Vendor/Supplier Expense Management
 */
$is_tab = empty($is_standalone);
$currency = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';
?>
<?php if ($is_tab): ?>
<div class="tab-pane fade <?php echo ($active_tab ?? '') == 'expenses' ? 'show active' : ''; ?>" id="expenses">
<?php endif; ?>
    <div class="card border-0 shadow-sm rounded-4 overflow-hidden fees-expense-card">
        <div class="card-body p-4">
            <div class="d-flex justify-content-between align-items-center mb-4 w-100 flex-wrap gap-2">
                <div>
                    <h5 class="fw-bold mb-0 text-dark expense-tracker-title">Expense Records & Supplier Bills</h5>
                    <small class="text-muted">Recorded operating expenditures, vendor bills, and accounting vouchers</small>
                </div>
                <button type="button" class="btn btn-record-expense rounded-pill shadow-sm px-4 py-2 d-inline-flex align-items-center gap-2" data-fees-action="open-expense-modal">
                    <i class="fas fa-plus"></i>
                    <span>Record Expense</span>
                </button>
            </div>
            <div class="table-responsive w-100">
                <table class="table table-hover align-middle mb-0 expense-table" id="expensesTable" data-tour="expense-table">
                    <thead class="table-light">
                        <tr class="text-uppercase small">
                            <th>DATE</th>
                            <th>TITLE & BILL #</th>
                            <th>VENDOR / SUPPLIER</th>
                            <th>CATEGORY</th>
                            <th>METHOD & STATUS</th>
                            <th class="text-end">AMOUNT</th>
                            <th class="text-center">VOUCHER</th>
                            <th class="text-center">ACTION</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($expenses)): ?>
                            <tr><td colspan="8" class="text-center py-5 text-muted expense-empty-cell">No expenses recorded yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($expenses as $exp):
                                $status = strtolower($exp['status'] ?? 'paid');
                                $statusClass = match($status) {
                                    'draft' => 'expense-status-draft',
                                    'submitted' => 'expense-status-submitted',
                                    'approved' => 'expense-status-approved',
                                    'paid' => 'expense-status-paid',
                                    'rejected' => 'expense-status-rejected',
                                    default => 'expense-status-paid',
                                };
                                $method = strtoupper($exp['payment_method'] ?? 'CASH');
                            ?>
                            <tr class="expense-row" data-expense-id="<?php echo (int)$exp['id']; ?>">
                                <td class="expense-cell-date text-nowrap"><?php echo htmlspecialchars(formatDisplayDate($exp['expense_date'] ?? null), ENT_QUOTES, 'UTF-8'); ?></td>
                                <td class="expense-cell-title">
                                    <div class="fw-bold text-dark font-monospace"><?php echo htmlspecialchars($exp['title']); ?></div>
                                    <div class="d-flex align-items-center gap-1 mt-1">
                                        <?php if (!empty($exp['bill_number'])): ?>
                                            <span class="badge bg-light text-dark border font-monospace small">#<?php echo htmlspecialchars($exp['bill_number']); ?></span>
                                        <?php endif; ?>
                                        <?php if (!empty($exp['item_count']) && (int)$exp['item_count'] > 0): ?>
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill small">
                                                <i class="fas fa-layer-group me-1"></i><?php echo (int)$exp['item_count']; ?> items
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="expense-cell-vendor">
                                    <?php if (!empty($exp['vendor_name'])): ?>
                                        <span class="fw-semibold text-dark"><i class="fas fa-building text-muted me-1 small"></i><?php echo htmlspecialchars($exp['vendor_name']); ?></span>
                                    <?php else: ?>
                                        <span class="text-muted small">Direct Expense</span>
                                    <?php endif; ?>
                                </td>
                                <td class="expense-cell-category">
                                    <span class="badge rounded-pill fw-normal px-2.5 py-1 expense-category-badge"><?php echo htmlspecialchars($exp['category']); ?></span>
                                </td>
                                <td class="expense-cell-status">
                                    <div class="d-flex flex-column gap-1 align-items-start">
                                        <span class="badge expense-status-badge <?php echo $statusClass; ?>">
                                            <?php echo ucfirst($status); ?>
                                        </span>
                                        <span class="badge expense-method-badge">
                                            <?php echo $method; ?>
                                        </span>
                                    </div>
                                </td>
                                <td class="expense-cell-amount text-end fw-bold text-nowrap">
                                    <?php echo $currency; ?> <?php echo number_format($exp['amount'], 2); ?>
                                </td>
                                <td class="expense-cell-voucher text-center">
                                    <?php if (!empty($exp['voucher_no'])): ?>
                                        <span class="badge expense-voucher-badge" title="Daybook Voucher Posted">
                                            <i class="fas fa-check-circle text-success me-1"></i><?php echo htmlspecialchars($exp['voucher_no']); ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-light text-muted border small">Unposted</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center expense-cell-action text-nowrap">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        <!-- View Bill Items / Details -->
                                        <button type="button" class="btn btn-sm btn-light text-primary rounded-circle p-0 action-icon-btn" data-fees-action="view-bill-details" data-id="<?php echo (int)$exp['id']; ?>" title="View Bill Details & Items">
                                            <i class="fas fa-eye"></i>
                                        </button>

                                        <!-- Post to Daybook if approved/paid and unposted -->
                                        <?php if (empty($exp['voucher_no']) && in_array($status, ['approved', 'paid'], true)): ?>
                                        <button type="button" class="btn btn-sm btn-light text-success rounded-circle p-0 action-icon-btn" data-fees-action="post-expense-voucher" data-id="<?php echo (int)$exp['id']; ?>" title="Post to Daybook Voucher">
                                            <i class="fas fa-book"></i>
                                        </button>
                                        <?php endif; ?>

                                        <!-- Delete (only if unposted) -->
                                        <?php if (empty($exp['voucher_no'])): ?>
                                        <button type="button" class="btn btn-sm btn-light text-danger rounded-circle p-0 action-icon-btn btn-delete-expense" data-fees-action="delete-expense" data-id="<?php echo (int)$exp['id']; ?>" title="Delete">
                                            <i class="fas fa-trash-alt icon-delete-expense"></i>
                                        </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php if ($is_tab): ?>
</div>
<?php endif; ?>
