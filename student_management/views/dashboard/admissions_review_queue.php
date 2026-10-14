<?php
$queue = $metrics['admission_snapshot']['action_queue'] ?? [];
$canOpenAdmissionQueue = !empty($capabilities['can_students']) || checkPermission('students');
$allQueueTarget = $canOpenAdmissionQueue
    ? 'students.php?context=admission&status=all'
    : 'admission_reports.php?report_view=workflow';
?>
<section class="db-card admissions-queue-card" id="admissions-queue-card">
    <div class="db-card-header">
        <div>
            <div class="db-card-title"><i class="fas fa-triangle-exclamation me-2 text-warning"></i>Priority Action Queue</div>
            <p class="admission-card-note">Expired and expiring holds appear first, followed by confirmation and data blockers.</p>
        </div>
        <a href="javascript:void(0)" class="db-card-badge" data-dashboard-module="<?= htmlspecialchars($allQueueTarget) ?>"><?= $canOpenAdmissionQueue ? 'Open Admission Queue' : 'Open Workflow Report' ?> <i class="fas fa-arrow-right ms-1"></i></a>
    </div>
    <div class="db-card-body p-0">
        <?php if (!$queue): ?>
            <div class="admissions-empty-state"><i class="fas fa-check-double fa-2x text-success"></i><p>No admission records currently need action.</p></div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table admissions-queue-table mb-0">
                    <thead><tr><th>Candidate</th><th>Program / Shift</th><th>Current Blocker</th><th>Deadline / Due</th><th class="text-end">Action</th></tr></thead>
                    <tbody>
                    <?php foreach ($queue as $row):
                        $reference = (string)($row['reference'] ?? '');
                        $target = $canOpenAdmissionQueue
                            ? 'students.php?' . http_build_query(['context' => 'admission', 'status' => 'all', 'search_roll' => $reference])
                            : 'admission_reports.php?' . http_build_query(['report_view' => 'workflow', 'search' => $reference]);
                        $deadline = $row['seat_reserved_until'] ?? $row['next_due_date'] ?? null;
                        $isUrgent = in_array((string)($row['hold_state'] ?? ''), ['expired', 'expiring'], true);
                    ?>
                        <tr>
                            <td data-label="Candidate"><strong class="adm-app-name"><?= htmlspecialchars((string)$row['student_name']) ?></strong><small class="d-block text-muted"><?= htmlspecialchars($reference) ?> &middot; S/O <?= htmlspecialchars((string)$row['father_name']) ?></small></td>
                            <td data-label="Program / Shift"><span class="adm-program-tag"><?= htmlspecialchars((string)$row['technology_name']) ?></span><small class="d-block text-muted mt-1"><?= htmlspecialchars((string)$row['shift']) ?></small></td>
                            <td data-label="Current Blocker"><span class="admission-stage-badge <?= $isUrgent ? 'is-urgent' : '' ?>"><?= htmlspecialchars((string)$row['priority_label']) ?></span><?php if (!empty($row['missing_fields'])): ?><small class="d-block text-muted mt-1"><?= count($row['missing_fields']) ?> required item(s) missing</small><?php elseif ((float)$row['outstanding_required_amount'] > 0): ?><small class="d-block text-danger mt-1"><?= htmlspecialchars((string)($metrics['currency'] ?? 'Rs.')) ?> <?= number_format((float)$row['outstanding_required_amount'], 2) ?> outstanding</small><?php endif; ?></td>
                            <td data-label="Deadline / Due"><?= $deadline ? htmlspecialchars(date('d M Y, h:i A', strtotime((string)$deadline))) : '<span class="text-muted">No deadline</span>' ?></td>
                            <td data-label="Action" class="text-end"><a href="javascript:void(0)" class="btn btn-outline-primary btn-sm" data-dashboard-module="<?= htmlspecialchars($target) ?>">Open</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>
