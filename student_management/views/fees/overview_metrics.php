<?php
/**
 * Overview Metrics & Page Header Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
require_once __DIR__ . '/../layout/page_header.php';

ob_start();
?>

<button type="button" class="btn btn-outline-primary rounded-pill shadow-sm px-4 py-2 d-inline-flex align-items-center gap-2 text-nowrap btn-go-invoices" data-fees-action="load-module" data-module="fee_invoices.php" data-tour="fees-btn-go-invoices">
    <i class="fas fa-file-invoice"></i>
    <span>Go to Invoices</span>
</button>
<button type="button" id="structuresPrimaryBtn" class="btn btn-primary rounded-pill shadow-sm px-4 py-2 d-inline-flex align-items-center gap-2 text-nowrap" data-fees-action="open-plan-modal" data-tour="fees-btn-create-plan">
    <i class="fas fa-layer-group"></i>
    <span>Create Fee Plan</span>
</button>
<?php
$feesHeaderActions = ob_get_clean();

renderPageHeader([
    'icon' => 'fas fa-coins',
    'title' => 'Fee Management',
    'subtitle' => 'Configure institutional fee structures, payable academic plans, and fee catalog heads.',
    'actions' => $feesHeaderActions,
]);
?>
