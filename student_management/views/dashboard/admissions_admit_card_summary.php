<?php
/**
 * View Partial: Admit Card & Registration Campaign Status (Phase 4 MVP)
 * Variables from DashboardService::getAdmissionsMetrics()
 */
$admitSummary = $metrics['admit_card_summary'] ?? $admit_card_summary ?? [];
$admitCfg = $admitSummary['admit_card_config'] ?? [];
$isRegOpen = !empty($admitSummary['is_registration_active']);
$regFee = floatval($admitSummary['registration_fee'] ?? 0);
$currency = htmlspecialchars($admitSummary['currency'] ?? 'Rs.');
$cardTitle = htmlspecialchars($admitCfg['card_title'] ?? 'ADMIT CARD');
$subtitle = htmlspecialchars($admitCfg['subtitle'] ?? 'Provisional');
?>
<div class="db-card admissions-admit-card" id="admissions-admit-card">
    <div class="db-card-header">
        <div class="db-card-title">
            <i class="fas fa-id-card me-2 text-purple"></i>
            Admit Cards &amp; Portal Status
        </div>
        <a href="javascript:void(0)" class="db-card-badge text-purple" data-dashboard-module="admit_card_builder.php">
            Designer <i class="fas fa-arrow-right ms-1"></i>
        </a>
    </div>
    <div class="db-card-body">
        <div class="adm-status-row d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom">
            <div>
                <span class="fw-semibold d-block">Public Registration Portal</span>
                <span class="text-muted small">Online application gateway</span>
            </div>
            <div>
                <?php if ($isRegOpen): ?>
                    <span class="badge bg-success-subtle text-success border border-success"><i class="fas fa-circle me-1" style="font-size:0.55rem"></i>Active &amp; Open</span>
                <?php else: ?>
                    <span class="badge bg-secondary-subtle text-secondary border border-secondary">Closed</span>
                <?php endif; ?>
            </div>
        </div>

        <div class="adm-status-row d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom">
            <div>
                <span class="fw-semibold d-block">Registration Fee</span>
                <span class="text-muted small">Application processing charge</span>
            </div>
            <div class="fw-bold text-dark">
                <?= $regFee > 0 ? $currency . ' ' . number_format($regFee, 0) : 'Free / No Fee' ?>
            </div>
        </div>

        <div class="adm-status-row d-flex align-items-center justify-content-between">
            <div>
                <span class="fw-semibold d-block">Admit Card Layout</span>
                <span class="text-muted small"><?= $cardTitle ?> (<?= $subtitle ?>)</span>
            </div>
            <div>
                <a href="javascript:void(0)" class="btn btn-outline-primary btn-xs" data-dashboard-module="admit_card_builder.php">
                    <i class="fas fa-cog me-1"></i>Configure
                </a>
            </div>
        </div>
    </div>
</div>
