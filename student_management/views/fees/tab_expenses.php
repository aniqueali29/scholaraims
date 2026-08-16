<?php
/**
 * Expenses Tab Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
?>
<div class="tab-pane fade <?php echo $active_tab == 'expenses' ? 'show active' : ''; ?>" id="expenses">
    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body p-4">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h5 class="fw-bold mb-0">Expense Tracker</h5>
                <button type="button" class="btn btn-primary rounded-pill shadow-sm" data-fees-action="open-expense-modal">
                    <i class="fas fa-plus me-2"></i>Record Expense
                </button>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle table-compact">
                    <thead class="bg-light">
                        <tr class="text-uppercase small fw-bold">
                            <th>Date</th>
                            <th>Title</th>
                            <th>Category</th>
                            <th>Amount</th>
                            <th>Added By</th>
                            <th class="text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($expenses)): ?>
                            <tr><td colspan="6" class="text-center py-4 text-muted">No expenses recorded yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($expenses as $exp): ?>
                            <tr>
                                <td><?php echo date('M d, Y', strtotime($exp['expense_date'])); ?></td>
                                <td><div class="fw-bold"><?php echo htmlspecialchars($exp['title']); ?></div></td>
                                <td><span class="badge bg-light text-dark border"><?php echo htmlspecialchars($exp['category']); ?></span></td>
                                <td class="fw-bold text-danger"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($exp['amount'], 2); ?></td>
                                <td class="small"><?php echo htmlspecialchars($exp['added_by_name'] ?? 'System'); ?></td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-sm btn-white text-danger border rounded-circle" data-fees-action="delete-expense" data-id="<?php echo (int)$exp['id']; ?>">
                                        <i class="fas fa-trash"></i>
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
