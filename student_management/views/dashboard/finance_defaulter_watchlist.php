<?php
/**
 * View Partial: Defaulter Watchlist — top 10 overdue accounts (Phase 3)
 * Actions: View Account, Print Challan, Send SMS Reminder (permission-gated)
 */
$defaulters = $metrics['defaulters'] ?? [];
$currency   = htmlspecialchars($metrics['currency'] ?? 'Rs.');
$can_sms    = !empty($capabilities['can_sms']);
$csrf_token = $_SESSION['csrf_token'] ?? '';
?>
<div class="db-card finance-defaulters-card d-flex flex-column h-100" style="margin-bottom:0;">
    <div class="db-card-header">
        <div class="db-card-title">
            <i class="fas fa-exclamation-triangle me-2 text-danger"></i>
            Overdue Defaulter Watchlist
        </div>
        <a href="javascript:void(0)" class="db-card-badge text-danger" data-dashboard-module="fee_invoices.php">
            View All Invoices <i class="fas fa-arrow-right ms-1"></i>
        </a>
    </div>
    <div class="db-card-body p-0">
        <?php if (empty($defaulters)): ?>
            <div class="finance-empty-state p-4">
                <i class="fas fa-check-circle fa-2x mb-2 text-success"></i>
                <p class="text-muted mb-0">No overdue accounts (&gt;15 days). Great collection rate!</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm finance-defaulters-table mb-0">
                    <thead>
                        <tr>
                            <th>Student</th>
                            <th>Class</th>
                            <th>Due Date</th>
                            <th>Overdue</th>
                            <th class="text-end">Balance</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($defaulters as $d): ?>
                            <?php
                            $balance     = floatval($d['balance'] ?? 0);
                            $days_over   = intval($d['days_overdue'] ?? 0);
                            $sev_class   = $days_over > 30 ? 'text-danger fw-bold' : ($days_over > 15 ? 'text-warning' : '');
                            ?>
                            <tr>
                                <td>
                                    <div class="fin-student-name fw-semibold">
                                        <?= htmlspecialchars($d['student_name'] ?? 'Unknown') ?>
                                    </div>
                                    <div class="text-muted small"><?= htmlspecialchars($d['roll_no'] ?? '—') ?></div>
                                </td>
                                <td><?= htmlspecialchars($d['class_name'] ?? '—') ?></td>
                                <td>
                                    <span class="text-muted small"><?= htmlspecialchars($d['due_date'] ?? '—') ?></span>
                                </td>
                                <td>
                                    <span class="badge <?= $days_over > 30 ? 'bg-danger' : 'bg-warning text-dark' ?>">
                                        <?= $days_over ?>d
                                    </span>
                                </td>
                                <td class="text-end <?= $sev_class ?>">
                                    <?= $currency ?> <?= number_format($balance, 0) ?>
                                </td>
                                <td class="text-end">
                                    <div class="btn-group btn-group-sm">
                                        <a href="javascript:void(0)"
                                           class="btn btn-outline-primary btn-xs py-0"
                                           data-dashboard-module="fee_invoices.php"
                                           title="View Account">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        <?php if (!empty($d['token'])): ?>
                                        <a href="<?= htmlspecialchars(getAppBaseUrl() . 'print-challan?token=' . urlencode($d['token']), ENT_QUOTES, 'UTF-8') ?>"
                                           target="_blank"
                                           class="btn btn-outline-secondary btn-xs py-0"
                                           title="Print Challan">
                                            <i class="fas fa-print"></i>
                                        </a>
                                        <?php endif; ?>
                                        <?php if ($can_sms && !empty($d['phone'])): ?>
                                        <button type="button"
                                                class="btn btn-outline-warning btn-xs py-0 finance-sms-btn"
                                                data-student-id="<?= intval($d['student_id']) ?>"
                                                data-student-name="<?= htmlspecialchars($d['student_name'] ?? '') ?>"
                                                data-invoice-id="<?= intval($d['invoice_id']) ?>"
                                                data-balance="<?= htmlspecialchars($currency . ' ' . number_format($balance, 0)) ?>"
                                                title="Send Fee Reminder SMS">
                                            <i class="fas fa-sms"></i>
                                        </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
