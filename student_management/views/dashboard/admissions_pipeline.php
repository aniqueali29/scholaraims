<?php
/**
 * View Partial: Admissions Pipeline Funnel (Phase 4 MVP)
 * Variables from DashboardService::getAdmissionsMetrics()
 */
$pipe = $metrics['admissions_pipeline'] ?? $admissions_pipeline ?? [];
$stages = $pipe['stages'] ?? [];
$total_pipe = intval($pipe['total'] ?? 0);
?>
<div class="db-card admissions-pipeline-card d-flex flex-column h-100" style="margin-bottom:0;" id="admissions-pipeline-card">
    <div class="db-card-header">
        <div class="db-card-title">
            <i class="fas fa-filter me-2 text-primary"></i>
            Admissions Pipeline Funnel
        </div>
        <a href="javascript:void(0)" class="db-card-badge" data-dashboard-module="student_admissions.php">
            View All Applications <i class="fas fa-arrow-right ms-1"></i>
        </a>
    </div>
    <div class="db-card-body">
        <?php if ($total_pipe === 0): ?>
            <div class="admissions-empty-state">
                <i class="fas fa-folder-open fa-2x mb-2 text-muted"></i>
                <p class="text-muted mb-0">No applications received in this registration session yet.</p>
            </div>
        <?php else: ?>
            <div class="adm-pipeline-grid">
                <?php foreach ($stages as $stg): 
                    $cnt = intval($stg['count'] ?? 0);
                    $pct = $total_pipe > 0 ? round(($cnt / $total_pipe) * 100) : 0;
                    $color = htmlspecialchars($stg['color'] ?? 'primary');
                    $icon  = htmlspecialchars($stg['icon'] ?? 'fa-circle');
                    $label = htmlspecialchars($stg['label'] ?? '');
                ?>
                    <div class="adm-pipe-item adm-pipe-<?= $color ?>">
                        <div class="adm-pipe-icon-wrap">
                            <i class="fas <?= $icon ?>"></i>
                        </div>
                        <div class="adm-pipe-content">
                            <div class="adm-pipe-count"><?= number_format($cnt) ?></div>
                            <div class="adm-pipe-label"><?= $label ?></div>
                            <div class="adm-pipe-bar-track">
                                <div class="adm-pipe-bar-fill adm-pipe-fill-<?= $color ?>" style="width: <?= $pct ?>%"></div>
                            </div>
                            <div class="adm-pipe-pct text-muted small"><?= $pct ?>% of total</div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
