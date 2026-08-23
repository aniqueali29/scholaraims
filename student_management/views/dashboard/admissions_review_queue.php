<?php
/**
 * View Partial: Pending Applicant Review Queue (Phase 4 MVP)
 * Variables from DashboardService::getAdmissionsMetrics()
 */
$queue = $metrics['review_queue'] ?? $review_queue ?? [];
?>
<div class="db-card admissions-queue-card d-flex flex-column h-100" style="margin-bottom:0;" id="admissions-queue-card">
    <div class="db-card-header">
        <div class="db-card-title">
            <i class="fas fa-tasks me-2 text-warning"></i>
            Pending Applicant Review Queue
            <?php if (!empty($queue)): ?>
                <span class="badge bg-warning text-dark ms-2" style="font-size:0.75rem"><?= count($queue) ?> awaiting review</span>
            <?php endif; ?>
        </div>
        <a href="javascript:void(0)" class="db-card-badge" data-dashboard-module="student_admissions.php">
            Open Registry <i class="fas fa-arrow-right ms-1"></i>
        </a>
    </div>
    <div class="db-card-body p-0">
        <?php if (empty($queue)): ?>
            <div class="admissions-empty-state p-4 text-center">
                <i class="fas fa-check-double fa-2x mb-2 text-success"></i>
                <p class="text-muted mb-0">No pending applications awaiting verification. All caught up!</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm admissions-queue-table mb-0">
                    <thead>
                        <tr>
                            <th>Applicant</th>
                            <th>Program</th>
                            <th>Submitted</th>
                            <th>Payment</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($queue as $app): 
                            $name    = htmlspecialchars($app['applicant_name'] ?? 'Unknown');
                            $ref     = htmlspecialchars($app['reference_id'] ?? '');
                            $prog    = htmlspecialchars($app['program'] ?? 'General');
                            $timeAgo = htmlspecialchars($app['time_ago'] ?? '');
                            $payStat = htmlspecialchars($app['payment_status'] ?? 'N/A');
                            $appId   = (int)($app['id'] ?? 0);
                            $payBadgeClass = match(strtolower($payStat)) {
                                'paid'    => 'bg-success text-white',
                                'unpaid'  => 'bg-danger text-white',
                                'pending' => 'bg-warning text-dark',
                                default   => 'bg-light text-dark'
                            };
                        ?>
                            <tr>
                                <td>
                                    <div class="adm-app-name fw-semibold"><?= $name ?></div>
                                    <span class="badge bg-light text-dark font-monospace" style="font-size:0.75rem"><?= $ref ?></span>
                                </td>
                                <td>
                                    <span class="adm-program-tag"><?= $prog ?></span>
                                </td>
                                <td>
                                    <span class="text-muted small"><?= $timeAgo ?></span>
                                </td>
                                <td>
                                    <span class="badge <?= $payBadgeClass ?>" style="font-size:0.72rem"><?= $payStat ?></span>
                                </td>
                                <td class="text-end">
                                    <a href="javascript:void(0)" 
                                       class="text-primary fw-semibold text-decoration-none" 
                                       data-dashboard-module="student_admissions.php" 
                                       title="Review in Admissions">
                                        Review
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
