<?php
/**
 * View Partial: Finance Quick Actions Grid (Phase 3)
 * Permission-aware action buttons linking to real SPA modules.
 */
$can_finance  = !empty($capabilities['can_finance']);
$can_sms      = !empty($capabilities['can_sms']);
$can_settings = !empty($capabilities['can_settings']);

$actions = [];

if ($can_finance) {
    $actions[] = [
        'icon'   => 'fa-money-bill-wave',
        'label'  => 'Collect Fee',
        'module' => 'fees.php',
        'color'  => 'rgba(22,163,74,0.1)',
        'text'   => '#16a34a',
        'desc'   => 'Record a payment'
    ];
    $actions[] = [
        'icon'   => 'fa-file-invoice',
        'label'  => 'Fee Invoices',
        'module' => 'fee_invoices.php',
        'color'  => 'rgba(37,99,235,0.1)',
        'text'   => '#2563eb',
        'desc'   => 'View all invoices'
    ];
    $actions[] = [
        'icon'   => 'fa-chart-line',
        'label'  => 'Fee Reports',
        'module' => 'fee_reports.php',
        'color'  => 'rgba(14,165,233,0.1)',
        'text'   => '#0ea5e9',
        'desc'   => 'Financial reports'
    ];
    $actions[] = [
        'icon'   => 'fa-print',
        'label'  => 'Print Challan',
        'module' => 'fee_invoices.php',
        'color'  => 'rgba(100,116,139,0.1)',
        'text'   => '#64748b',
        'desc'   => 'Generate challans'
    ];
}

if ($can_sms) {
    $actions[] = [
        'icon'   => 'fa-sms',
        'label'  => 'Fee Reminders',
        'module' => 'fee_invoices.php',
        'color'  => 'rgba(245,158,11,0.1)',
        'text'   => '#f59e0b',
        'desc'   => 'Send SMS reminders'
    ];
}

$actions[] = [
    'icon'   => 'fa-user-graduate',
    'label'  => 'Student Fees',
    'module' => 'students.php',
    'color'  => 'rgba(75,73,172,0.1)',
    'text'   => '#4b49ac',
    'desc'   => 'Student fee details'
];
?>
<div class="quick-actions-wrap" id="finance-quick-actions">
    <div class="db-card-header">
        <div class="db-card-title">
            <i class="fas fa-bolt text-warning me-2"></i>
            Finance Quick Actions
        </div>
    </div>
    <div class="actions-grid">
        <?php foreach ($actions as $action): ?>
            <button type="button"
                    data-dashboard-module="<?= htmlspecialchars($action['module']) ?>"
                    class="action-btn quick-action-btn qa-btn"
                    title="<?= htmlspecialchars($action['desc']) ?>">
                <div class="quick-action-icon" style="background: <?= $action['color'] ?>; color: <?= $action['text'] ?>;">
                    <i class="fas <?= $action['icon'] ?>"></i>
                </div>
                <span class="quick-action-label qa-label"><?= htmlspecialchars($action['label']) ?></span>
            </button>
        <?php endforeach; ?>
    </div>
</div>
