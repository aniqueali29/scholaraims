<?php
/**
 * Overview Metrics & Page Header Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
require_once __DIR__ . '/../layout/page_header.php';

ob_start();
$activeSubview = $active_subview ?? 'plans';
$primaryAction = [
    'class' => 'btn-primary',
    'icon' => 'fas fa-layer-group',
    'label' => 'Create Fee Package',
    'action' => 'open-plan-modal',
    'defaultPlanType' => '',
];
if ($activeSubview === 'scholarships') {
    $primaryAction = [
        'class' => 'btn-warning fw-bold',
        'icon' => 'fas fa-star',
        'label' => 'Add Scholarship',
        'action' => 'open-concession-modal',
        'defaultPlanType' => '',
    ];
} elseif ($activeSubview === 'catalog') {
    $primaryAction = [
        'class' => 'btn-outline-primary',
        'icon' => 'fas fa-bolt',
        'label' => 'One-off Template',
        'action' => 'open-structure-modal',
        'defaultPlanType' => '',
    ];
}
?>

<button type="button" class="btn btn-outline-primary rounded-pill shadow-sm px-4 py-2 d-inline-flex align-items-center gap-2 text-nowrap btn-go-invoices" data-fees-action="load-module" data-module="fee_invoices.php" data-tour="fees-btn-go-invoices">
    <i class="fas fa-file-invoice"></i>
    <span>Go to Invoices</span>
</button>
<button type="button" id="structuresPrimaryBtn" class="btn <?= htmlspecialchars($primaryAction['class'], ENT_QUOTES, 'UTF-8') ?> rounded-pill shadow-sm px-4 py-2 d-inline-flex align-items-center gap-2 text-nowrap"<?= $primaryAction['action'] !== '' ? ' data-fees-action="' . htmlspecialchars($primaryAction['action'], ENT_QUOTES, 'UTF-8') . '"' : '' ?><?= $primaryAction['defaultPlanType'] !== '' ? ' data-default-plan-type="' . htmlspecialchars($primaryAction['defaultPlanType'], ENT_QUOTES, 'UTF-8') . '"' : '' ?><?= $activeSubview === 'plans' ? ' data-tour="fees-btn-create-plan"' : '' ?>>
    <i class="<?= htmlspecialchars($primaryAction['icon'], ENT_QUOTES, 'UTF-8') ?>"></i>
    <span><?= htmlspecialchars($primaryAction['label'], ENT_QUOTES, 'UTF-8') ?></span>
</button>
<?php
$feesHeaderActions = ob_get_clean();

renderPageHeader([
    'icon' => 'fas fa-coins',
    'title' => 'Fee Management',
    'subtitle' => 'Configure payable fee packages, admission concession policies, and one-off invoice templates.',
    'actions' => $feesHeaderActions,
]);
?>
