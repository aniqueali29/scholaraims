<?php
/**
 * Overview Metrics & Page Header Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
require_once __DIR__ . '/../layout/page_header.php';

ob_start();
?>
<a href="fee_invoices.php?tab=bank_scroll" data-module="fee_invoices.php?tab=bank_scroll" class="btn btn-outline-secondary rounded-pill shadow-sm px-3 px-md-4 py-2 d-inline-flex align-items-center gap-2 text-nowrap">
    <i class="fas fa-university"></i>
    <span>Bank Reconciliation</span>
</a>
<button type="button" class="btn btn-primary rounded-pill shadow-sm px-4 py-2 d-inline-flex align-items-center gap-2 text-nowrap btn-go-invoices" data-fees-action="load-module" data-module="fee_invoices.php" data-tour="fees-btn-go-invoices">
    <i class="fas fa-file-invoice"></i>
    <span>Go to Invoices</span>
</button>
<?php
$feesHeaderActions = ob_get_clean();

renderPageHeader([
    'icon' => 'fas fa-coins',
    'title' => 'Fee Management',
    'subtitle' => 'Configure institutional fee structures, academic fee plans, concession discount policies, and fee catalog heads.',
    'actions' => $feesHeaderActions,
]);
?>
