<link rel="stylesheet" href="assets/css/page_header.css?v=<?= filemtime(__DIR__ . '/../../../assets/css/page_header.css') ?>">
<link rel="stylesheet" href="assets/css/exit_authorizations.css?v=<?= filemtime(__DIR__ . '/../../../assets/css/exit_authorizations.css') ?>">
<meta name="csrf-token" content="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

<?php require_once __DIR__ . '/../../layout/page_header.php'; ?>

<link rel="stylesheet" href="assets/css/attendance_workspace.css?v=<?= filemtime(__DIR__ . '/../../../assets/css/attendance_workspace.css') ?>">
<div class="sa-module-page att-workspace exit-auth-page">
    <?php
    ob_start();
    if ($canCreate): ?>
        <button class="btn btn-primary rounded-pill px-3 px-md-4 shadow-sm" type="button" data-bs-toggle="modal" data-bs-target="#createExitAuthorizationModal">
            <i class="fas fa-plus me-2"></i>Authorize Exit
        </button>
    <?php endif;
    $headerActions = ob_get_clean();
    renderPageHeader([
        'title' => 'Exit authorizations',
        'subtitle' => 'Manage emergency, temporary and recurring student exit passes.',
        'actions' => $headerActions,
    ]);
    ?>

    <div id="exitAuthFeedback" class="alert d-none" role="status" aria-live="polite"></div>

    <div class="row g-3 mb-3 exit-stats-row">
        <?php foreach ([
            ['Active', $stats['active'] ?? 0, 'primary', 'fa-shield-halved', 'Currently valid'],
            ['Emergency', $stats['emergency'] ?? 0, 'danger', 'fa-triangle-exclamation', 'Urgent exits'],
            ['Recurring', $stats['recurring'] ?? 0, 'info', 'fa-rotate', 'Until revoked or expired'],
            ['Used', $stats['used'] ?? 0, 'success', 'fa-circle-check', 'Completed one-time passes'],
        ] as [$label, $value, $color, $icon, $context]): ?>
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="exit-stat-card h-100">
                    <div class="d-flex align-items-start justify-content-between gap-3">
                        <div><span class="exit-stat-label"><?= $label ?></span><strong class="text-<?= $color ?>"><?= (int)$value ?></strong></div>
                        <span class="exit-stat-icon text-<?= $color ?> bg-<?= $color ?> bg-opacity-10"><i class="fas <?= $icon ?>"></i></span>
                    </div>
                    <small class="text-muted mt-2"><?= $context ?></small>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
        <div class="card-header bg-white border-bottom border-light-subtle p-3">
            <form class="row g-2 align-items-center" id="exitAuthorizationFilters">
                <div class="col-12 col-md-6">
                    <div class="exit-filter-control"><i class="fas fa-magnifying-glass"></i><input class="form-control rounded-pill" name="search" value="<?= htmlspecialchars($filters['search'], ENT_QUOTES, 'UTF-8') ?>" placeholder="<?= $canView ? 'Search student, roll number, or reason' : 'Search student or roll number' ?>" aria-label="Search authorizations"></div>
                </div>
                <div class="col-md-3">
                    <select class="form-select rounded-pill" name="status" aria-label="Authorization status">
                        <?php foreach (['active' => 'Active', 'scheduled' => 'Scheduled', 'used' => 'Used', 'expired' => 'Expired', 'revoked' => 'Revoked', 'all' => 'All'] as $value => $label): ?>
                            <option value="<?= $value ?>" <?= $filters['status'] === $value ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3 d-grid"><button class="btn btn-outline-primary rounded-pill" type="submit"><i class="fas fa-filter me-2"></i>Apply Filters</button></div>
            </form>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light"><tr><th>Student</th><th>Authorization</th><th>Validity</th><th>Approved By</th><th>Status</th><th class="text-end">Action</th></tr></thead>
                <tbody>
                <?php if (!$authorizations): ?>
                    <tr><td colspan="6"><div class="exit-empty-state"><span><i class="fas fa-person-walking-arrow-right"></i></span><strong>No exit authorizations found</strong><p>New approvals will appear here. Try changing the filters if you are looking for an older record.</p></div></td></tr>
                <?php endif; ?>
                <?php foreach ($authorizations as $authorization):
                    $type = (string)$authorization['authorization_type'];
                    $status = (string)$authorization['display_status'];
                    $badge = ['active' => 'success', 'scheduled' => 'info', 'used' => 'primary', 'expired' => 'secondary', 'revoked' => 'danger'][$status] ?? 'secondary';
                ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($authorization['student_name']) ?></strong><br><small class="text-muted"><?= htmlspecialchars($authorization['roll_no'] . ' · ' . $authorization['class_name'] . ($authorization['section'] ? ' / ' . $authorization['section'] : '')) ?></small></td>
                        <td><span class="badge text-bg-light border text-capitalize mb-1"><?= htmlspecialchars($type) ?></span><br><span><?= isset($authorization['reason']) ? htmlspecialchars($authorization['reason']) : 'Details restricted' ?></span><?php if ($type === 'recurring'): ?><br><small class="text-muted">Days: <?= htmlspecialchars($authorization['allowed_weekdays']) ?></small><?php endif; ?><?php if (!empty($authorization['allowed_start_time'])): ?><br><small class="text-muted">Allowed: <?= htmlspecialchars(date('h:i A', strtotime($authorization['allowed_start_time']))) ?>–<?= htmlspecialchars(date('h:i A', strtotime($authorization['allowed_end_time']))) ?></small><?php endif; ?><?php if (!empty($authorization['expected_return_at'])): ?><br><small class="text-muted">Expected return: <?= htmlspecialchars(date('d M Y, h:i A', strtotime($authorization['expected_return_at']))) ?></small><?php endif; ?><?php if (!empty($authorization['notes'])): ?><br><small class="text-muted">Note: <?= nl2br(htmlspecialchars($authorization['notes'])) ?></small><?php endif; ?></td>
                        <td><small><?= htmlspecialchars(date('d M Y, h:i A', strtotime($authorization['valid_from']))) ?><br>to <?= $authorization['valid_until'] ? htmlspecialchars(date('d M Y, h:i A', strtotime($authorization['valid_until']))) : 'Until revoked' ?></small></td>
                        <td><?= htmlspecialchars($authorization['created_by_name'] ?: 'Authorized user') ?><br><small class="text-muted"><?= htmlspecialchars(date('d M Y, h:i A', strtotime($authorization['created_at']))) ?></small></td>
                        <td><span class="badge text-bg-<?= $badge ?> text-capitalize"><?= htmlspecialchars($status) ?></span><?php if ((int)$authorization['use_count'] > 0): ?><br><small class="text-muted"><?= (int)$authorization['use_count'] ?> use(s)</small><?php endif; ?></td>
                        <td class="text-end">
                            <?php if ($canRevoke && in_array($status, ['active', 'scheduled'], true)): ?>
                                <button class="btn btn-sm btn-outline-danger rounded-pill js-revoke-exit-auth" type="button" data-id="<?= (int)$authorization['id'] ?>" data-student="<?= htmlspecialchars($authorization['student_name'], ENT_QUOTES, 'UTF-8') ?>">Revoke</button>
                            <?php else: ?><span class="text-muted">—</span><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (($exitTotalPages ?? 1) > 1): ?>
            <div class="card-footer bg-white d-flex align-items-center justify-content-between gap-3 flex-wrap">
                <small class="text-muted"><?= (int)$exitTotal ?> authorizations · Page <?= (int)$exitPage ?> of <?= (int)$exitTotalPages ?></small>
                <nav aria-label="Exit authorization pages" class="d-flex gap-2">
                    <?php $baseExitQuery = ['module' => 'student_exit_authorizations.php', 'status' => $filters['status'], 'search' => $filters['search']]; ?>
                    <a class="btn btn-sm btn-outline-secondary rounded-pill <?= $exitPage <= 1 ? 'disabled' : '' ?>" href="?<?= htmlspecialchars(http_build_query($baseExitQuery + ['page' => max(1, $exitPage - 1)]), ENT_QUOTES, 'UTF-8') ?>">Previous</a>
                    <a class="btn btn-sm btn-outline-secondary rounded-pill <?= $exitPage >= $exitTotalPages ? 'disabled' : '' ?>" href="?<?= htmlspecialchars(http_build_query($baseExitQuery + ['page' => min($exitTotalPages, $exitPage + 1)]), ENT_QUOTES, 'UTF-8') ?>">Next</a>
                </nav>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($canCreate): ?>
<div class="modal fade" id="createExitAuthorizationModal" tabindex="-1" aria-labelledby="createExitAuthorizationTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable modal-dialog-centered"><form class="modal-content border-0 rounded-4 shadow" id="createExitAuthorizationForm" method="post" action="student_exit_authorizations.php?ajax=1">
        <div class="modal-header px-4 py-3"><h5 class="modal-title d-flex align-items-center gap-2" id="createExitAuthorizationTitle"><span class="exit-modal-icon"><i class="fas fa-person-walking-arrow-right"></i></span>Authorize Student Exit</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body">
            <input type="hidden" name="action" value="create">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="student_id" id="exitAuthStudentId">
            <div class="exit-form-hint mb-3"><i class="fas fa-wand-magic-sparkles"></i><span>Select a student, choose the exit type, add a reason, and authorize. The validity time is already prepared for you.</span></div>
            <div class="mb-3"><label class="form-label fw-semibold">Student <span class="text-danger">*</span></label><div class="search-input-wrapper exit-student-search-control"><input class="form-control" id="exitAuthStudentSearch" autocomplete="off" placeholder="Search by student name or roll number"></div><div id="exitAuthStudentResults" class="list-group exit-student-results d-none"></div><div id="exitAuthSelectedStudent" class="small text-success fw-semibold mt-1"></div></div>
            <div class="row g-3">
                <div class="col-md-6"><label class="form-label fw-semibold">Exit Type</label><select class="form-select" name="authorization_type" id="exitAuthType"><option value="temporary">Temporary / One-Time</option><option value="emergency">Emergency Exit</option><?php if ($canRecurring): ?><option value="recurring">Recurring Until Revoked/Expired</option><?php endif; ?></select></div>
                <div class="col-md-6"><label class="form-label fw-semibold">Reason <span class="text-danger">*</span></label><input class="form-control" name="reason" maxlength="255" placeholder="e.g. Medical appointment" required></div>
                <div class="col-md-6"><label class="form-label fw-semibold">Starts</label><input type="datetime-local" class="form-control" name="valid_from" value="<?= date('Y-m-d\TH:i') ?>" required></div>
                <div class="col-md-6"><label class="form-label fw-semibold" id="exitAuthValidUntilLabel">Expires</label><input type="datetime-local" class="form-control" name="valid_until" id="exitAuthValidUntil" value="<?= date('Y-m-d\TH:i', strtotime('+2 hours')) ?>"></div>
                <div class="col-12 d-none" id="exitAuthWeekdays"><label class="form-label fw-semibold d-block">Allowed Weekdays <span class="text-danger">*</span></label><?php foreach ([1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'] as $day => $label): ?><label class="exit-day-choice"><input type="checkbox" name="allowed_weekdays[]" value="<?= $day ?>"> <?= $label ?></label><?php endforeach; ?></div>
                <div class="col-12">
                    <details class="exit-advanced-options">
                        <summary><span><i class="fas fa-sliders me-2"></i>Advanced options</span><small>Allowed hours, expected return, and internal notes</small></summary>
                        <div class="row g-3 p-3 pt-2">
                            <div class="col-md-4"><label class="form-label">Allowed From</label><input type="time" class="form-control" name="allowed_start_time"></div>
                            <div class="col-md-4"><label class="form-label">Allowed Until</label><input type="time" class="form-control" name="allowed_end_time"></div>
                            <div class="col-md-4"><label class="form-label">Expected Return</label><input type="datetime-local" class="form-control" name="expected_return_at"></div>
                            <div class="col-12"><label class="form-label">Internal Notes</label><textarea class="form-control" name="notes" rows="2" maxlength="2000" placeholder="Optional notes for authorized staff"></textarea></div>
                        </div>
                    </details>
                </div>
            </div>
        </div>
        <div class="modal-footer px-4 py-3"><button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary rounded-pill px-4"><i class="fas fa-check me-2"></i>Authorize Exit</button></div>
    </form></div>
</div>
<?php endif; ?>

<?php if ($canRevoke): ?>
<div class="modal fade" id="revokeExitAuthorizationModal" tabindex="-1" aria-labelledby="revokeExitAuthorizationTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><form class="modal-content border-0 rounded-4 shadow" id="revokeExitAuthorizationForm"><div class="modal-header px-4 py-3"><h5 class="modal-title d-flex align-items-center gap-2" id="revokeExitAuthorizationTitle"><span class="exit-modal-icon exit-modal-icon-danger"><i class="fas fa-ban"></i></span>Revoke Exit Authorization</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body px-4"><input type="hidden" name="authorization_id" id="revokeExitAuthorizationId"><p id="revokeExitAuthorizationStudent" class="mb-3"></p><label class="form-label">Revocation Reason</label><textarea class="form-control rounded-3" name="reason" rows="3" maxlength="255" required></textarea></div><div class="modal-footer px-4 py-3"><button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Cancel</button><button class="btn btn-danger rounded-pill px-4" type="submit">Revoke Authorization</button></div></form></div>
</div>
<?php endif; ?>

<script src="assets/js/exit_authorizations.js?v=<?= filemtime(__DIR__ . '/../../../assets/js/exit_authorizations.js') ?>"></script>
