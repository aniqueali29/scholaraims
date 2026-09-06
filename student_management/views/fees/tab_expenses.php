<?php
/**
 * Expenses Tab Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
?>
<div class="tab-pane fade <?php echo $active_tab == 'expenses' ? 'show active' : ''; ?>" id="expenses">
    <div class="card border-0 shadow-sm rounded-4 overflow-hidden fees-expense-card">
        <div class="card-body p-4">
            <div class="d-flex justify-content-between align-items-center mb-4 w-100">
                <h5 class="fw-bold mb-0 text-dark expense-tracker-title">Expense Tracker</h5>
                <button type="button" class="btn btn-record-expense rounded-pill shadow-sm px-4 py-2 d-inline-flex align-items-center gap-2" data-fees-action="open-expense-modal">
                    <i class="fas fa-plus"></i>
                    <span>Record Expense</span>
                </button>
            </div>
            <div class="table-responsive w-100">
                <table class="table table-hover align-middle mb-0 expense-table">
                    <thead>
                        <tr class="text-uppercase">
                            <th>DATE</th>
                            <th>TITLE</th>
                            <th>CATEGORY</th>
                            <th>AMOUNT</th>
                            <th>ADDED BY</th>
                            <th class="text-center">ACTION</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($expenses)): ?>
                            <tr><td colspan="6" class="text-center py-5 text-muted expense-empty-cell">No expenses recorded yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($expenses as $exp): ?>
                            <tr class="expense-row">
                                <td class="expense-cell-date"><?php echo date('M d, Y', strtotime($exp['expense_date'])); ?></td>
                                <td class="expense-cell-title"><?php echo htmlspecialchars($exp['title']); ?></td>
                                <td class="expense-cell-category"><span class="badge rounded-pill fw-normal px-2.5 py-1 expense-category-badge"><?php echo htmlspecialchars($exp['category']); ?></span></td>
                                <td class="expense-cell-amount"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($exp['amount'], 2); ?></td>
                                <td class="expense-cell-user"><?php echo htmlspecialchars($exp['added_by_name'] ?? 'Administrator'); ?></td>
                                <td class="text-center expense-cell-action">
                                    <button type="button" class="btn btn-sm btn-light text-danger rounded-circle p-0 btn-delete-expense" data-fees-action="delete-expense" data-id="<?php echo (int)$exp['id']; ?>" title="Delete">
                                        <i class="fas fa-trash-alt icon-delete-expense"></i>
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

