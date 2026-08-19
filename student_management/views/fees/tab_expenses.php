<?php
/**
 * Expenses Tab Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
?>
<div class="tab-pane fade <?php echo $active_tab == 'expenses' ? 'show active' : ''; ?>" id="expenses">
    <div class="card border-0 shadow-sm rounded-4 overflow-hidden" style="border: 1px solid #f1f5f9 !important; border-radius: 16px !important; background: #ffffff !important;">
        <div class="card-body p-4" style="display: block !important;">
            <div class="d-flex justify-content-between align-items-center mb-4" style="width: 100%;">
                <h5 class="fw-bold mb-0 text-dark" style="color: #0f172a !important; font-size: 1.15rem;">Expense Tracker</h5>
                <button type="button" class="btn btn-primary rounded-pill shadow-sm px-4 py-2 d-inline-flex align-items-center gap-2" data-fees-action="open-expense-modal" style="background-color: #4B49AC !important; border-color: #4B49AC !important; font-weight: 600; font-size: 0.88rem; color: #ffffff !important;">
                    <i class="fas fa-plus"></i>
                    <span>Record Expense</span>
                </button>
            </div>
            <div class="table-responsive" style="width: 100%;">
                <table class="table table-hover align-middle mb-0" style="border-color: #f1f5f9 !important; width: 100%;">
                    <thead style="background-color: transparent !important;">
                        <tr class="text-uppercase" style="border-bottom: 1px solid #e2e8f0 !important; background-color: transparent !important;">
                            <th style="color: #64748b !important; font-size: 0.72rem; font-weight: 700; letter-spacing: 0.5px; padding: 12px 16px; background-color: transparent !important; border-bottom: 1px solid #e2e8f0 !important;">DATE</th>
                            <th style="color: #64748b !important; font-size: 0.72rem; font-weight: 700; letter-spacing: 0.5px; padding: 12px 16px; background-color: transparent !important; border-bottom: 1px solid #e2e8f0 !important;">TITLE</th>
                            <th style="color: #64748b !important; font-size: 0.72rem; font-weight: 700; letter-spacing: 0.5px; padding: 12px 16px; background-color: transparent !important; border-bottom: 1px solid #e2e8f0 !important;">CATEGORY</th>
                            <th style="color: #64748b !important; font-size: 0.72rem; font-weight: 700; letter-spacing: 0.5px; padding: 12px 16px; background-color: transparent !important; border-bottom: 1px solid #e2e8f0 !important;">AMOUNT</th>
                            <th style="color: #64748b !important; font-size: 0.72rem; font-weight: 700; letter-spacing: 0.5px; padding: 12px 16px; background-color: transparent !important; border-bottom: 1px solid #e2e8f0 !important;">ADDED BY</th>
                            <th class="text-center" style="color: #64748b !important; font-size: 0.72rem; font-weight: 700; letter-spacing: 0.5px; padding: 12px 16px; background-color: transparent !important; border-bottom: 1px solid #e2e8f0 !important;">ACTION</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($expenses)): ?>
                            <tr><td colspan="6" class="text-center py-5 text-muted" style="color: #94a3b8 !important; font-size: 0.88rem;">No expenses recorded yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($expenses as $exp): ?>
                            <tr style="border-bottom: 1px solid #f8fafc;">
                                <td style="color: #64748b; font-size: 0.85rem; padding: 14px 16px;"><?php echo date('M d, Y', strtotime($exp['expense_date'])); ?></td>
                                <td style="color: #0f172a; font-weight: 700; font-size: 0.85rem; padding: 14px 16px;"><?php echo htmlspecialchars($exp['title']); ?></td>
                                <td style="padding: 14px 16px;"><span class="badge rounded-pill fw-normal px-2.5 py-1" style="background-color: #f1f5f9; color: #475569; font-size: 0.72rem; border: 1px solid #e2e8f0;"><?php echo htmlspecialchars($exp['category']); ?></span></td>
                                <td style="color: #ef4444; font-weight: 700; font-size: 0.88rem; padding: 14px 16px;"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($exp['amount'], 2); ?></td>
                                <td style="color: #64748b; font-size: 0.85rem; padding: 14px 16px;"><?php echo htmlspecialchars($exp['added_by_name'] ?? 'Administrator'); ?></td>
                                <td class="text-center" style="padding: 14px 16px;">
                                    <button type="button" class="btn btn-sm btn-light text-danger rounded-circle p-0" data-fees-action="delete-expense" data-id="<?php echo (int)$exp['id']; ?>" style="width: 28px; height: 28px; display: inline-flex; align-items: center; justify-content: center; background-color: #fef2f2; border: none;" title="Delete">
                                        <i class="fas fa-trash-alt" style="font-size: 0.75rem; color: #ef4444;"></i>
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

