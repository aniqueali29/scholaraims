<?php
/** @var array|null $workflowData */
$workflowData = is_array($workflowData ?? null) ? $workflowData : null;
$workflowFilters = $workflowData['filters'] ?? [];
$workflowSummary = $workflowData['summary'] ?? [];
$workflowMetadata = $workflowData['metadata'] ?? [];
$workflowRows = $workflowData['rows'] ?? [];
$stageOptions = [
    'all' => 'All Stages',
    'awaiting_payment' => 'Awaiting Payment',
    'details_missing' => 'Details Missing',
    'ready' => 'Ready to Confirm',
    'confirmed' => 'Confirmed',
];
$holdOptions = ['all' => 'All Holds', 'active' => 'Active', 'expiring' => 'Expiring in 24 Hours', 'expired' => 'Expired', 'none' => 'No Hold'];
$admissionTypeOptions = ['all' => 'All Admission Types', 'regular' => 'Regular', 'direct_2nd_year' => 'Direct 2nd Year', 'transfer' => 'Transfer'];
$workflowQuery = static function (array $overrides = []) use ($workflowFilters): string {
    $params = [
        'report_view' => 'workflow',
        'session_id' => $workflowFilters['session_id'] ?? 0,
        'technology_id' => $workflowFilters['technology_id'] ?? 0,
        'stage' => $workflowFilters['stage'] ?? 'all',
        'hold_state' => $workflowFilters['hold_state'] ?? 'all',
        'shift' => $workflowFilters['shift'] ?? 'all',
        'admission_type' => $workflowFilters['admission_type'] ?? 'all',
        'search' => $workflowFilters['search'] ?? '',
    ];
    return 'admission_reports.php?' . http_build_query(array_replace($params, $overrides));
};
$formatWorkflowDate = static function (?string $value): string {
    $timestamp = $value ? strtotime($value) : false;
    return $timestamp ? formatDisplayDateTime($value, 'Not recorded') : 'Not recorded';
};
$holdLabels = ['active' => 'Active hold', 'expiring' => 'Expiring soon', 'expired' => 'Expired hold', 'none' => 'No hold'];
$nextActions = [
    'awaiting_payment' => ['Review Payment', 'fa-receipt'],
    'details_missing' => ['Complete Details', 'fa-clipboard-list'],
    'ready' => ['Confirm Admission', 'fa-user-check'],
    'confirmed' => ['Open Admission', 'fa-arrow-up-right-from-square'],
];
?>

<?php if (!$workflowData): ?>
    <div class="alert alert-warning" role="alert">Admission workflow reporting is unavailable for the selected scope.</div>
<?php else: ?>
    <?php if ($reportValidationError !== ''): ?>
        <div class="alert alert-danger shadow-sm" role="alert">
            <i class="fas fa-circle-exclamation me-2" aria-hidden="true"></i><?php echo $e($reportValidationError); ?>
        </div>
    <?php endif; ?>

    <section class="comparison-filter-panel" aria-labelledby="workflowFilterHeading">
        <div class="comparison-section-heading">
            <div>
                <h5 id="workflowFilterHeading">Admission Workflow</h5>
                <p>Find every admission that needs payment, details, confirmation, or follow-up.</p>
            </div>
            <div class="d-flex flex-wrap gap-2 align-items-center">
                <span class="comparison-scope-tag"><i class="fas fa-list-check" aria-hidden="true"></i> Live operational snapshot</span>
            </div>
        </div>
        <form method="get" action="admission_reports.php" class="workflow-filter-grid" id="admissionWorkflowFilters">
            <input type="hidden" name="report_view" value="workflow">
            <div class="comparison-field">
                <label>Academic Session</label>
                <select name="session_id" class="form-select">
                    <?php foreach (($workflowOptions['sessions'] ?? []) as $session): ?>
                        <option value="<?php echo (int)$session['id']; ?>" <?php echo (int)$workflowFilters['session_id'] === (int)$session['id'] ? 'selected' : ''; ?>>
                            <?php echo $e($session['session_name']); ?><?php echo !empty($session['is_active']) ? ' (Active)' : ''; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="comparison-field">
                <label>Stage</label>
                <select name="stage" class="form-select">
                    <?php foreach ($stageOptions as $value => $label): ?>
                        <option value="<?php echo $e($value); ?>" <?php echo ($workflowFilters['stage'] ?? 'all') === $value ? 'selected' : ''; ?>><?php echo $e($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="comparison-field">
                <label>Technology / Program</label>
                <select name="technology_id" class="form-select">
                    <option value="0">All Technologies</option>
                    <?php foreach (($workflowOptions['technologies'] ?? []) as $technology): ?>
                        <option value="<?php echo (int)$technology['id']; ?>" <?php echo (int)$workflowFilters['technology_id'] === (int)$technology['id'] ? 'selected' : ''; ?>><?php echo $e($technology['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="comparison-field">
                <label>Shift</label>
                <select name="shift" class="form-select">
                    <?php foreach (($workflowOptions['shifts'] ?? []) as $shift): ?>
                        <option value="<?php echo $e($shift); ?>" <?php echo ($workflowFilters['shift'] ?? 'all') === $shift ? 'selected' : ''; ?>><?php echo $e($shift === 'all' ? 'All Shifts' : $shift); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="comparison-field">
                <label>Admission Type</label>
                <select name="admission_type" class="form-select">
                    <?php foreach ($admissionTypeOptions as $value => $label): ?>
                        <option value="<?php echo $e($value); ?>" <?php echo ($workflowFilters['admission_type'] ?? 'all') === $value ? 'selected' : ''; ?>><?php echo $e($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="comparison-field">
                <label>Seat Hold</label>
                <select name="hold_state" class="form-select">
                    <?php foreach ($holdOptions as $value => $label): ?>
                        <option value="<?php echo $e($value); ?>" <?php echo ($workflowFilters['hold_state'] ?? 'all') === $value ? 'selected' : ''; ?>><?php echo $e($label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="comparison-field workflow-search-field">
                <label>Search</label>
                <input type="search" name="search" value="<?php echo $e($workflowFilters['search'] ?? ''); ?>" class="form-control" placeholder="Reference, name, phone, or email">
            </div>
            <div class="comparison-filter-action">
                <button type="submit" class="btn btn-primary" data-report-submit><i class="fas fa-filter" aria-hidden="true"></i><span>Apply</span></button>
            </div>
        </form>
    </section>

    <section class="comparison-summary workflow-summary" aria-label="Admission workflow stage summary">
        <?php foreach (['awaiting_payment', 'details_missing', 'ready', 'confirmed'] as $stage): ?>
            <a href="<?php echo $e($workflowQuery(['stage' => $stage])); ?>" data-module="<?php echo $e($workflowQuery(['stage' => $stage])); ?>" class="comparison-summary-item workflow-stage-summary <?php echo ($workflowFilters['stage'] ?? 'all') === $stage ? 'active' : ''; ?>">
                <span><?php echo $e($stageOptions[$stage]); ?></span>
                <strong><?php echo $fmtInt($workflowSummary[$stage] ?? 0); ?></strong>
                <small>View matching records</small>
            </a>
        <?php endforeach; ?>
    </section>

    <section class="comparison-context workflow-indicators" aria-label="Admission workflow indicators">
        <div>
            <span>Outstanding Required Fees</span>
            <strong><?php echo $e($currency); ?> <?php echo $fmtMoney($workflowSummary['outstanding_required_amount'] ?? 0); ?></strong>
            <small>Awaiting-payment admissions only</small>
        </div>
        <div>
            <span>Seat Holds</span>
            <strong><?php echo $fmtInt($workflowSummary['holds']['active'] ?? 0); ?> active &middot; <?php echo $fmtInt($workflowSummary['holds']['expiring'] ?? 0); ?> expiring &middot; <?php echo $fmtInt($workflowSummary['holds']['expired'] ?? 0); ?> expired</strong>
            <small>Expiring means within 24 hours</small>
        </div>
        <div>
            <span>Oldest Actionable Case</span>
            <strong><?php echo !empty($workflowMetadata['history_duration_available']) ? $e($formatWorkflowDate($workflowSummary['oldest_actionable_at'] ?? null)) : 'Unavailable'; ?></strong>
            <small><?php echo !empty($workflowMetadata['history_duration_available']) ? 'Based on complete status history' : 'History coverage is incomplete'; ?></small>
        </div>
    </section>

    <?php if (empty($workflowMetadata['history_duration_available'])): ?>
        <div class="workflow-history-note" role="status">
            <i class="fas fa-clock-rotate-left" aria-hidden="true"></i>
            <span><strong>Stage duration is unavailable.</strong> Status history exists for <?php echo $fmtInt($workflowSummary['history_recorded'] ?? 0); ?> of <?php echo $fmtInt($workflowSummary['history_total'] ?? 0); ?> records (<?php echo $e(number_format((float)($workflowSummary['history_coverage_percent'] ?? 0), 1)); ?>%). No estimated duration is shown.</span>
        </div>
    <?php endif; ?>

    <section class="comparison-table-panel workflow-table-panel" aria-labelledby="workflowTableHeading">
        <div class="comparison-table-heading d-flex justify-content-between align-items-start gap-3">
            <div>
                <h6 id="workflowTableHeading">Admissions Requiring Review</h6>
                <p class="text-muted small mb-0">Each action opens the exact admission in the existing Students workflow.</p>
            </div>
            <span class="small text-muted text-nowrap"><?php echo $fmtInt($workflowData['matching_records'] ?? count($workflowRows)); ?> records</span>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0 sa-report-table workflow-table">
                <thead>
                    <tr>
                        <th>Reference</th>
                        <th>Candidate</th>
                        <th>Program / Shift</th>
                        <th>Current Stage</th>
                        <th>Missing / Payment State</th>
                        <th>Hold Deadline</th>
                        <th class="text-end">Next Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($workflowRows)): ?>
                        <tr><td colspan="7" class="text-center text-muted py-5">No admissions match the selected workflow filters.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($workflowRows as $row): ?>
                        <?php
                        $stage = (string)$row['stage'];
                        $studentUrl = 'students.php?' . http_build_query([
                            'context' => 'admission',
                            'status' => 'all',
                            'session' => (int)$workflowFilters['session_id'],
                            'technology' => (int)$workflowFilters['technology_id'] ?: '',
                            'admission_queue' => $stage,
                            'search_roll' => (string)$row['reference'],
                        ]);
                        [$actionLabel, $actionIcon] = $nextActions[$stage];
                        $missingFields = array_values(array_filter(array_map('strval', $row['missing_fields'] ?? [])));
                        ?>
                        <tr>
                            <td><span class="font-monospace fw-bold text-dark"><?php echo $e($row['reference']); ?></span></td>
                            <td>
                                <div class="fw-semibold text-dark"><?php echo $e($row['student_name']); ?></div>
                                <div class="small text-muted"><?php echo $e($row['father_name'] ?: ($row['phone'] ?: $row['email'])); ?></div>
                            </td>
                            <td>
                                <div class="fw-semibold"><?php echo $e($row['technology_name']); ?></div>
                                <div class="small text-muted"><?php echo $e($row['shift']); ?> &middot; <?php echo $e(ucwords(str_replace('_', ' ', (string)$row['admission_type']))); ?></div>
                            </td>
                            <td><span class="workflow-stage-badge stage-<?php echo $e($stage); ?>"><?php echo $e($row['stage_label']); ?></span></td>
                            <td>
                                <?php if ($stage === 'details_missing'): ?>
                                    <div class="fw-semibold text-danger"><?php echo $fmtInt(count($missingFields)); ?> item<?php echo count($missingFields) === 1 ? '' : 's'; ?> missing</div>
                                    <div class="small text-muted"><?php echo $e(implode(', ', array_slice($missingFields, 0, 3))); ?><?php echo count($missingFields) > 3 ? ' +' . (count($missingFields) - 3) . ' more' : ''; ?></div>
                                <?php elseif ($stage === 'awaiting_payment'): ?>
                                    <div class="fw-semibold text-danger"><?php echo $e($currency); ?> <?php echo $fmtMoney($row['outstanding_required_amount']); ?> outstanding</div>
                                    <div class="small text-muted"><?php echo $e($row['payment_message'] ?: 'Required initial fees are pending.'); ?></div>
                                <?php elseif ($stage === 'ready'): ?>
                                    <span class="text-success fw-semibold"><i class="fas fa-circle-check me-1" aria-hidden="true"></i>Fees and details complete</span>
                                <?php else: ?>
                                    <span class="text-success fw-semibold"><i class="fas fa-user-check me-1" aria-hidden="true"></i>Admission confirmed</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="workflow-hold-state hold-<?php echo $e($row['hold_state']); ?>"><?php echo $e($holdLabels[$row['hold_state']] ?? 'Unknown'); ?></span>
                                <div class="small text-muted mt-1"><?php echo $e($formatWorkflowDate($row['seat_reserved_until'])); ?></div>
                            </td>
                            <td class="text-end">
                                <a href="<?php echo $e($studentUrl); ?>" data-module="<?php echo $e($studentUrl); ?>" class="btn btn-sm btn-outline-primary rounded-pill text-nowrap">
                                    <i class="fas <?php echo $e($actionIcon); ?> me-1" aria-hidden="true"></i><?php echo $e($actionLabel); ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
