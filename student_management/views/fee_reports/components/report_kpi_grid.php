<?php
/**
 * views/fee_reports/components/report_kpi_grid.php
 * Reusable standardized KPI grid with equal dimensions and 8px border radius.
 */
$kpis = $report_kpis ?? [];
$colClass = $kpi_col_class ?? 'col-12 col-sm-6 col-xl-3';
?>
<?php if (!empty($kpis)): ?>
<div class="row g-3 mb-3 fee-report-kpi-row">
    <?php foreach ($kpis as $kpi):
        $color = $kpi['color'] ?? 'primary';
        $icon = $kpi['icon'] ?? 'fas fa-chart-bar';
    ?>
    <div class="<?= htmlspecialchars($colClass, ENT_QUOTES, 'UTF-8') ?>">
        <div class="fee-report-kpi-card p-3 rounded-2 border bg-white h-100 shadow-none d-flex flex-column justify-content-between<?= !empty($kpi_card_class) ? ' ' . htmlspecialchars($kpi_card_class, ENT_QUOTES, 'UTF-8') : '' ?>">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="text-uppercase text-muted font-size-11 fw-bold tracking-wider"><?= htmlspecialchars($kpi['title'], ENT_QUOTES, 'UTF-8') ?></span>
                <div class="fee-recon-stat-icon bg-<?= htmlspecialchars($color, ENT_QUOTES, 'UTF-8') ?>-subtle text-<?= htmlspecialchars($color, ENT_QUOTES, 'UTF-8') ?> rounded-circle d-inline-flex align-items-center justify-content-center" style="width: 32px; height: 32px;">
                    <i class="<?= htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') ?> font-size-13"></i>
                </div>
            </div>
            <div>
                <h4 class="fw-bold text-<?= htmlspecialchars($color, ENT_QUOTES, 'UTF-8') ?> mb-1 font-size-22">
                    <?= $kpi['value_html'] ?? htmlspecialchars((string)($kpi['value'] ?? '0'), ENT_QUOTES, 'UTF-8') ?>
                </h4>
                <?php if (!empty($kpi['subtitle'])): ?>
                    <span class="font-size-12 text-muted">
                        <?= htmlspecialchars($kpi['subtitle'], ENT_QUOTES, 'UTF-8') ?>
                    </span>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>
