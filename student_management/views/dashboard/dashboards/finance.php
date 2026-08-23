<?php
/**
 * View Composition: Finance & Accounts Dashboard (Phase 3)
 * Purpose-built workstation focused exclusively on collections, invoicing, defaulters, payroll & expenses.
 */
?>
<!-- Finance 4-Column KPI Cards (Phase 3 MVP) -->
<?php include(__DIR__ . '/../finance_kpi_cards.php'); ?>

<!-- Row 1: Finance Quick Actions (Left) & Payment Method Distribution (Right) - EQUAL HEIGHT -->
<div class="grid-main" style="margin-bottom: 1.25rem; align-items: stretch;">
    <div class="db-card" style="margin-bottom: 0; height: 100%;">
        <?php include(__DIR__ . '/../finance_quick_actions.php'); ?>
    </div>
    <div style="height: 100%;">
        <?php include(__DIR__ . '/../finance_payment_methods.php'); ?>
    </div>
</div>

<!-- Row 2: Financial Health Chart (Left) & Payroll & Expenses (Right) - EQUAL HEIGHT -->
<div class="grid-main" style="margin-bottom: 1.25rem; align-items: stretch;">
    <div style="height: 100%;">
        <?php include(__DIR__ . '/../finance_collection_chart.php'); ?>
    </div>
    <div style="height: 100%;">
        <?php include(__DIR__ . '/../finance_payroll_summary.php'); ?>
    </div>
</div>

<!-- Row 3: Overdue Defaulter Watchlist (Left) & Recent Fee Transactions (Right) - EQUAL HEIGHT -->
<div class="grid-main" style="margin-bottom: 1.25rem; align-items: stretch;">
    <div style="height: 100%;">
        <?php include(__DIR__ . '/../finance_defaulter_watchlist.php'); ?>
    </div>
    <div style="height: 100%;">
        <?php include(__DIR__ . '/../finance_recent_transactions.php'); ?>
    </div>
</div>
