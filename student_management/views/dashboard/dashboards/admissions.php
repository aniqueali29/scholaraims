<?php
$snapshotError = $metrics['admission_snapshot_error'] ?? null;
?>
<link rel="stylesheet" href="assets/css/admission_workspace.css?v=<?= filemtime(__DIR__ . '/../../../assets/css/admission_workspace.css') ?>">
<div class="admission-dashboard-toolbar">
    <div>
        <span class="admission-toolbar-label">Admission session</span>
        <strong><?= htmlspecialchars((string)($metrics['session_name'] ?? 'Active Session')) ?></strong>
    </div>
    <?php include __DIR__ . '/../admissions_quick_actions.php'; ?>
</div>

<?php if ($snapshotError): ?>
    <div class="alert alert-warning" role="alert"><i class="fas fa-triangle-exclamation me-2"></i><?= htmlspecialchars((string)$snapshotError) ?></div>
<?php else: ?>
    <?php include __DIR__ . '/../admissions_kpi_cards.php'; ?>

    <div class="admission-dashboard-primary">
        <?php include __DIR__ . '/../admissions_pipeline.php'; ?>
        <?php include __DIR__ . '/../admissions_admit_card_summary.php'; ?>
    </div>

    <div class="admission-dashboard-section">
        <?php include __DIR__ . '/../admissions_review_queue.php'; ?>
    </div>

    <div class="admission-dashboard-section">
        <?php include __DIR__ . '/../admissions_program_breakdown.php'; ?>
    </div>
<?php endif; ?>
