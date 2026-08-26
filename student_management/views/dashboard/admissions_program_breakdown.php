<?php
/**
 * View Partial: Admissions Program / Technology Breakdown (Phase 4 MVP)
 * Variables from DashboardService::getAdmissionsMetrics()
 */
$programs = $metrics['program_breakdown'] ?? $program_breakdown ?? [];
?>
<div class="db-card admissions-programs-card d-flex flex-column h-100" style="margin-bottom:0;" id="admissions-programs-card">
    <div class="db-card-header">
        <div class="db-card-title">
            <i class="fas fa-layer-group me-2 text-info"></i>
            Applications by Program
        </div>
        <a href="javascript:void(0)" class="db-card-badge" data-dashboard-module="student_admissions.php">
            Program Records <i class="fas fa-arrow-right ms-1"></i>
        </a>
    </div>
    <div class="db-card-body">
        <?php if (empty($programs)): ?>
            <div class="admissions-empty-state text-center p-3">
                <i class="fas fa-graduation-cap fa-2x mb-2 text-muted"></i>
                <p class="text-muted mb-0">No program distribution data available for this session.</p>
            </div>
        <?php else: ?>
            <div class="adm-program-list">
                <?php foreach ($programs as $prog): 
                    $pName = htmlspecialchars($prog['program_name'] ?? 'General');
                    $dName = htmlspecialchars($prog['department_name'] ?? '');
                    $pCnt  = intval($prog['applicant_count'] ?? 0);
                ?>
                    <div class="adm-prog-row">
                        <div class="adm-prog-info">
                            <span class="adm-prog-name fw-semibold"><?= $pName ?></span>
                            <?php if (!empty($dName)): ?>
                                <span class="text-muted small ms-1">(<?= $dName ?>)</span>
                            <?php endif; ?>
                        </div>
                        <div class="adm-prog-badge ms-auto">
                            <span class="badge bg-light text-dark fw-bold"><?= number_format($pCnt) ?> applicants</span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
