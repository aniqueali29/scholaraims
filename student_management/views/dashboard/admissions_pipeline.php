<?php
$summary = $metrics['admission_snapshot']['summary'] ?? [];
$total = max(0, (int)($summary['total_lifecycle'] ?? 0));
$stages = [
    ['key' => 'awaiting_payment', 'label' => 'Awaiting Payment', 'icon' => 'fa-money-bill-wave', 'tone' => 'warning'],
    ['key' => 'details_missing', 'label' => 'Details Missing', 'icon' => 'fa-clipboard-list', 'tone' => 'danger'],
    ['key' => 'ready', 'label' => 'Ready to Confirm', 'icon' => 'fa-circle-check', 'tone' => 'primary'],
    ['key' => 'confirmed', 'label' => 'Confirmed', 'icon' => 'fa-user-check', 'tone' => 'success'],
];
?>
<section class="db-card admissions-pipeline-card" id="admissions-pipeline-card">
    <div class="db-card-header">
        <div>
            <div class="db-card-title"><i class="fas fa-route me-2 text-primary"></i>Admission Workflow</div>
            <p class="admission-card-note">One canonical admission record per student in the active session.</p>
        </div>
        <a href="javascript:void(0)" class="db-card-badge" data-dashboard-module="admission_reports.php?report_view=workflow">Open Workflow Report <i class="fas fa-arrow-right ms-1"></i></a>
    </div>
    <div class="db-card-body">
        <?php if ($total === 0): ?>
            <div class="admissions-empty-state"><i class="fas fa-user-plus fa-2x"></i><p>No admission lifecycle records exist for this session.</p></div>
        <?php else: ?>
            <div class="adm-pipeline-grid">
                <?php foreach ($stages as $stage):
                    $count = (int)($summary[$stage['key']] ?? 0);
                    $percent = $total > 0 ? round(($count / $total) * 100) : 0;
                ?>
                    <a href="javascript:void(0)" class="adm-pipe-item adm-pipe-<?= $stage['tone'] ?>" data-dashboard-module="admission_reports.php?report_view=workflow&stage=<?= $stage['key'] ?>">
                        <span class="adm-pipe-icon-wrap"><i class="fas <?= $stage['icon'] ?>"></i></span>
                        <span class="adm-pipe-count"><?= number_format($count) ?></span>
                        <span class="adm-pipe-label"><?= htmlspecialchars($stage['label']) ?></span>
                        <span class="adm-pipe-bar-track"><span class="adm-pipe-bar-fill adm-pipe-fill-<?= $stage['tone'] ?>" style="width:<?= $percent ?>%"></span></span>
                        <span class="adm-pipe-pct"><?= $percent ?>% of lifecycle</span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>
