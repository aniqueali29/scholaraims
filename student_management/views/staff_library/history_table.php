<?php
/**
 * Staff Library - History Table Partial
 */
?>
<!-- TAB 2: BORROW HISTORY -->
<div id="libraryHistorySection" class="d-none">
    <div class="staff-library-card p-4" style="background: rgba(255, 255, 255, 0.85);">
        <div class="table-responsive">
            <table class="table align-middle m-0">
                <thead>
                    <tr class="text-muted uppercase" style="font-size: 0.7rem; font-weight: 700; border-bottom: 2px solid #f1f5f9;">
                        <th style="padding: 15px 10px;">Book Title</th>
                        <th style="padding: 15px 10px;">Checkout Date</th>
                        <th style="padding: 15px 10px;">Due Date</th>
                        <th style="padding: 15px 10px;">Returned On</th>
                        <th style="padding: 15px 10px; text-align: center;">Status</th>
                        <th style="padding: 15px 10px; text-align: right;">Fines / Charges</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($history)): ?>
                        <?php foreach ($history as $tx): 
                            $status = $tx['status'];
                            if ($status === 'issued' && $tx['due_date'] < date('Y-m-d')) {
                                $status = 'overdue';
                            }

                            $badge_class = 'bg-primary-subtle text-primary border border-primary-subtle';
                            if ($status === 'returned') $badge_class = 'bg-success-subtle text-success border border-success-subtle';
                            if ($status === 'overdue') $badge_class = 'bg-danger-subtle text-danger border border-danger-subtle';
                            if ($status === 'lost') $badge_class = 'bg-warning-subtle text-warning border border-warning-subtle';
                        ?>
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td data-label="" style="padding: 15px 10px;">
                                    <span class="fw-800 text-slate-800 d-block small"><?php echo htmlspecialchars($tx['title']); ?></span>
                                    <span class="text-muted font-monospace small" style="font-size: 0.75rem;">ISBN: <?php echo htmlspecialchars($tx['isbn'] ?: '—'); ?></span>
                                </td>
                                <td data-label="Issued" style="padding: 15px 10px;" class="small fw-700 text-slate-600">
                                    <?php echo htmlspecialchars(formatDisplayDate($tx['issue_date'] ?? null), ENT_QUOTES, 'UTF-8'); ?>
                                </td>
                                <td data-label="Due" style="padding: 15px 10px;" class="small fw-700 <?= $status === 'overdue' ? 'text-danger' : 'text-slate-600' ?>">
                                    <?php echo htmlspecialchars(formatDisplayDate($tx['due_date'] ?? null), ENT_QUOTES, 'UTF-8'); ?>
                                </td>
                                <td data-label="Returned" style="padding: 15px 10px;" class="small fw-800 text-success">
                                    <?php echo htmlspecialchars(formatDisplayDate($tx['return_date'] ?? null), ENT_QUOTES, 'UTF-8'); ?>
                                </td>
                                <td data-label="Status" style="padding: 15px 10px; text-align: center;">
                                    <span class="badge <?php echo $badge_class; ?> px-2 py-1 rounded-pill" style="font-size: 0.7rem; font-weight: 800; text-transform: uppercase;">
                                        <?php echo $status; ?>
                                    </span>
                                </td>
                                <td data-label="Charges" style="padding: 15px 10px; text-align: right;" class="fw-800 small <?php echo ($tx['fine_amount'] > 0 || $tx['lost_penalty_fee'] > 0) ? 'text-danger' : 'text-slate-700'; ?>">
                                    <?php 
                                        if ($tx['status'] === 'lost') {
                                            echo "PKR " . number_format($tx['lost_penalty_fee'], 2) . " (Lost Penalty)";
                                        } else {
                                            echo "PKR " . number_format($tx['fine_amount'], 2);
                                        }
                                    ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="text-center p-5 text-muted">
                                <i class="ti ti-timer mb-2" style="font-size: 3rem; display: block; opacity: 0.3;"></i>
                                You have not checked out any books yet.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
