<?php
$snapshot = $metrics['admission_snapshot'] ?? [];
$summary = $snapshot['summary'] ?? [];
$cards = [
    ['label' => 'Confirmed Admissions', 'value' => (int)($summary['confirmed'] ?? 0), 'icon' => 'fa-user-check', 'tone' => 'success', 'sub' => ($summary['conversion_percent'] ?? 0) . '% of lifecycle', 'module' => 'admission_reports.php?report_view=workflow&stage=confirmed'],
    ['label' => 'Awaiting Initial Fees', 'value' => (int)($summary['awaiting_payment'] ?? 0), 'icon' => 'fa-money-bill-wave', 'tone' => 'warning', 'sub' => 'Payment blocks progress', 'module' => 'admission_reports.php?report_view=workflow&stage=awaiting_payment'],
    ['label' => 'Details Missing', 'value' => (int)($summary['details_missing'] ?? 0), 'icon' => 'fa-clipboard-list', 'tone' => 'danger', 'sub' => 'Profiles need completion', 'module' => 'admission_reports.php?report_view=workflow&stage=details_missing'],
    ['label' => 'Ready to Confirm', 'value' => (int)($summary['ready'] ?? 0), 'icon' => 'fa-circle-check', 'tone' => 'primary', 'sub' => 'No remaining blockers', 'module' => 'admission_reports.php?report_view=workflow&stage=ready'],
    ['label' => 'Active Seat Holds', 'value' => (int)($summary['active_holds'] ?? 0), 'icon' => 'fa-chair', 'tone' => 'info', 'sub' => 'Reserved, not confirmed', 'module' => 'admission_reports.php?report_view=workflow&hold_state=active'],
    ['label' => 'Expiring in 24 Hours', 'value' => (int)($summary['holds']['expiring'] ?? 0), 'icon' => 'fa-hourglass-half', 'tone' => 'warning', 'sub' => 'Requires attention today', 'module' => 'admission_reports.php?report_view=workflow&hold_state=expiring'],
];
?>
<div class="admission-kpi-grid" id="admissions-kpi-grid">
    <?php foreach ($cards as $card): ?>
        <a href="javascript:void(0)"
           class="db-card admission-kpi-card admission-kpi-<?= htmlspecialchars($card['tone']) ?>"
           data-dashboard-module="<?= htmlspecialchars($card['module']) ?>">
            <span class="admission-kpi-copy">
                <span class="kpi-label"><?= htmlspecialchars($card['label']) ?></span>
                <strong class="admission-kpi-value"><?= number_format($card['value']) ?></strong>
                <span class="admission-kpi-sub"><?= htmlspecialchars($card['sub']) ?></span>
            </span>
            <span class="admission-kpi-icon"><i class="fas <?= htmlspecialchars($card['icon']) ?>"></i></span>
        </a>
    <?php endforeach; ?>
</div>
