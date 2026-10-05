<?php
defined('APP_SECURE') or define('APP_SECURE', true);

$isSingle = ($confirmedReportMode ?? 'comparison') === 'single';
$filters = $comparisonData['filters'] ?? [];
$meta = $comparisonData['metadata'] ?? null;
$rows = $comparisonData['rows'] ?? [];
$subtotals = $comparisonData['subtotals'] ?? [];
$totals = $comparisonData['totals'] ?? [];
$isCity = ($filters['breakdown'] ?? 'technology_shift') === 'city';
$isGrade = ($filters['breakdown'] ?? 'technology_shift') === 'grade';
$isCategoryBreakdown = $isCity || $isGrade;
$sessions = $comparisonOptions['sessions'] ?? [];
$technologies = $comparisonOptions['technologies'] ?? [];
$sessionId = (int)($filters[$isSingle ? 'session_id' : 'current_session_id'] ?? ($active_session_id ?: 0));
$selectedMode = (string)($filters['mode'] ?? 'same_point');
$rowsByTechnology = [];
foreach ($rows as $row) {
    if (!$isCategoryBreakdown) $rowsByTechnology[(int)$row['technology_id']][] = $row;
}
$breakdownLabel = $isCity ? 'Domicile City' : ($isGrade ? 'Previous Academic Grade' : 'Technology and Shift');
$formatPercent = static fn(?float $value, int $current): string => $value === null
    ? ($current > 0 ? 'New' : 'N/A')
    : number_format($value, 1) . '%';
$tone = static fn(int $value): string => $value > 0 ? 'positive' : ($value < 0 ? 'negative' : 'neutral');
?>

<?php if ($reportValidationError !== ''): ?>
<div class="alert alert-danger shadow-sm" role="alert" data-comparison-validation-error>
    <i class="fas fa-circle-exclamation me-2" aria-hidden="true"></i><?php echo $e($reportValidationError); ?>
</div>
<?php endif; ?>

<div class="confirmed-report-modes" role="group" aria-label="Confirmed admission report mode">
    <a href="admission_reports.php?report_view=comparison&report_mode=single" data-module="admission_reports.php?report_view=comparison&report_mode=single" class="<?php echo $isSingle ? 'active' : ''; ?>" <?php echo $isSingle ? 'aria-current="page"' : ''; ?>>Single Session</a>
    <a href="admission_reports.php?report_view=comparison&report_mode=comparison" data-module="admission_reports.php?report_view=comparison&report_mode=comparison" class="<?php echo !$isSingle ? 'active' : ''; ?>" <?php echo !$isSingle ? 'aria-current="page"' : ''; ?>>Compare Sessions</a>
</div>

<section class="comparison-filter-panel" aria-labelledby="confirmedFiltersTitle">
    <div class="comparison-section-heading">
        <div>
            <h5 id="confirmedFiltersTitle">Confirmed Admissions</h5>
            <p><?php echo $isSingle ? 'Review one intake through a selected date.' : 'Compare two intakes using the same canonical student count.'; ?></p>
        </div>
        <span class="comparison-scope-tag"><i class="fas fa-user-check" aria-hidden="true"></i> Actual admissions</span>
    </div>
    <form method="get" action="admission_reports.php" id="admissionsComparisonFilters" class="comparison-filter-grid" aria-label="Confirmed admission report filters">
        <input type="hidden" name="report_view" value="comparison">
        <input type="hidden" name="report_mode" value="<?php echo $isSingle ? 'single' : 'comparison'; ?>">
        <input type="hidden" name="status_scope" value="confirmed">
        <div class="comparison-field">
            <label for="confirmedCurrentSession"><?php echo $isSingle ? 'Academic session' : 'Current session'; ?></label>
            <select id="confirmedCurrentSession" name="<?php echo $isSingle ? 'session_id' : 'current_session_id'; ?>" class="form-select" required>
                <?php foreach ($sessions as $session): ?>
                <option value="<?php echo (int)$session['id']; ?>" <?php echo $sessionId === (int)$session['id'] ? 'selected' : ''; ?>><?php echo $e($session['session_name']); ?><?php echo !empty($session['is_active']) ? ' (Active)' : ''; ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php if (!$isSingle): ?>
        <div class="comparison-field">
            <label for="comparisonPreviousSession">Comparison session</label>
            <select id="comparisonPreviousSession" name="comparison_session_id" class="form-select" required>
                <?php foreach ($sessions as $session): ?>
                <option value="<?php echo (int)$session['id']; ?>" <?php echo (int)($filters['comparison_session_id'] ?? 0) === (int)$session['id'] ? 'selected' : ''; ?>><?php echo $e($session['session_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="comparison-field">
            <label for="comparisonMode">Comparison mode</label>
            <select id="comparisonMode" name="mode" class="form-select">
                <option value="same_point" <?php echo $selectedMode === 'same_point' ? 'selected' : ''; ?>>Same point in session</option>
                <option value="full_session" <?php echo $selectedMode === 'full_session' ? 'selected' : ''; ?>>Full session</option>
            </select>
        </div>
        <?php endif; ?>
        <div class="comparison-field" id="comparisonAsOfField">
            <label for="comparisonAsOfDate">As-of date</label>
            <input id="comparisonAsOfDate" type="date" name="as_of_date" value="<?php echo $e((string)($filters['as_of_date'] ?? $today)); ?>" class="form-control" <?php echo !$isSingle && $selectedMode === 'full_session' ? 'disabled' : ''; ?>>
        </div>
        <div class="comparison-field">
            <label for="confirmedBreakdown">Breakdown</label>
            <select id="confirmedBreakdown" name="breakdown" class="form-select">
                <option value="technology_shift" <?php echo !$isCategoryBreakdown ? 'selected' : ''; ?>>Technology &amp; Shift</option>
                <option value="city" <?php echo $isCity ? 'selected' : ''; ?>>Domicile City</option>
                <option value="grade" <?php echo $isGrade ? 'selected' : ''; ?>>Previous Academic Grade</option>
            </select>
        </div>
        <div class="comparison-field">
            <label for="comparisonTechnology">Technology</label>
            <select id="comparisonTechnology" name="technology_id" class="form-select">
                <option value="0">All technologies</option>
                <?php foreach ($technologies as $technology): ?>
                <option value="<?php echo (int)$technology['id']; ?>" <?php echo (int)($filters['technology_id'] ?? 0) === (int)$technology['id'] ? 'selected' : ''; ?>><?php echo $e($technology['name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="comparison-field">
            <label for="comparisonShift">Shift</label>
            <select id="comparisonShift" name="shift" class="form-select">
                <?php foreach (($comparisonOptions['shifts'] ?? []) as $shift): ?>
                <option value="<?php echo $e($shift); ?>" <?php echo ($filters['shift'] ?? 'all') === $shift ? 'selected' : ''; ?>><?php echo $e($shift === 'all' ? 'All shifts' : $shift); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="comparison-field">
            <label for="comparisonGrade">Previous academic grade</label>
            <select id="comparisonGrade" name="grade" class="form-select">
                <?php foreach (($comparisonOptions['grades'] ?? []) as $grade): ?>
                <option value="<?php echo $e($grade); ?>" <?php echo ($filters['grade'] ?? 'all') === $grade ? 'selected' : ''; ?>><?php echo $e($grade === 'all' ? 'All grades' : ($grade === 'not_recorded' ? 'Not Recorded' : $grade)); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="comparison-field">
            <label for="comparisonAdmissionType">Admission type</label>
            <select id="comparisonAdmissionType" name="admission_type" class="form-select">
                <?php foreach (($comparisonOptions['admission_types'] ?? []) as $type): ?>
                <option value="<?php echo $e($type); ?>" <?php echo ($filters['admission_type'] ?? 'all') === $type ? 'selected' : ''; ?>><?php echo $e($type === 'all' ? 'All admission types' : ucwords(str_replace('_', ' ', $type))); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="comparison-filter-action"><button type="submit" class="btn btn-primary" data-report-submit><i class="fas fa-filter" aria-hidden="true"></i><span>Apply</span></button></div>
    </form>
</section>

<?php if ($meta !== null): ?>
<section class="comparison-context" aria-label="Confirmed admission scope">
    <?php if (!$isSingle): ?><div><span>Previous intake</span><strong><?php echo $e($meta['comparison_session']['session_name']); ?></strong><small>Through <?php echo $e($formatReportDate($meta['comparison_cutoff'])); ?></small></div><?php endif; ?>
    <div><span><?php echo $isSingle ? 'Selected intake' : 'Current intake'; ?></span><strong><?php echo $e(($isSingle ? $meta['session'] : $meta['current_session'])['session_name']); ?></strong><small>Through <?php echo $e($formatReportDate($isSingle ? $meta['cutoff'] : $meta['current_cutoff'])); ?></small></div>
    <div><span>Count basis</span><strong><?php echo $e($meta['status_label']); ?></strong><small><?php echo $e($meta['count_basis']); ?></small></div>
</section>

<?php if ($isCity && !empty($meta['city_coverage'])): ?>
<section class="city-coverage" aria-label="City data coverage">
    <div class="city-coverage-label"><i class="fas fa-location-dot" aria-hidden="true"></i><span><strong>City Data Coverage</strong><small>Domicile district/city; blanks remain Not Recorded.</small></span></div>
    <?php if (!$isSingle): ?><div><span>Previous</span><strong><?php echo number_format((float)$meta['city_coverage']['previous_percent'], 1); ?>%</strong><small><?php echo $fmtInt($meta['city_coverage']['previous_recorded']); ?> of <?php echo $fmtInt($meta['city_coverage']['previous_total']); ?></small></div><?php endif; ?>
    <div><span><?php echo $isSingle ? 'Recorded' : 'Current'; ?></span><strong><?php echo number_format((float)($isSingle ? $meta['city_coverage']['percent'] : $meta['city_coverage']['current_percent']), 1); ?>%</strong><small><?php echo $fmtInt($isSingle ? $meta['city_coverage']['recorded'] : $meta['city_coverage']['current_recorded']); ?> of <?php echo $fmtInt($isSingle ? $meta['city_coverage']['total'] : $meta['city_coverage']['current_total']); ?></small></div>
</section>
<?php endif; ?>

<?php if ($isGrade && !empty($meta['grade_coverage'])): ?>
<section class="city-coverage" aria-label="Previous academic grade data coverage">
    <div class="city-coverage-label"><i class="fas fa-graduation-cap" aria-hidden="true"></i><span><strong>Grade Data Coverage</strong><small>Previous academic grade; blanks remain Not Recorded.</small></span></div>
    <?php if (!$isSingle): ?><div><span>Previous</span><strong><?php echo number_format((float)$meta['grade_coverage']['previous_percent'], 1); ?>%</strong><small><?php echo $fmtInt($meta['grade_coverage']['previous_recorded']); ?> of <?php echo $fmtInt($meta['grade_coverage']['previous_total']); ?></small></div><?php endif; ?>
    <div><span><?php echo $isSingle ? 'Recorded' : 'Current'; ?></span><strong><?php echo number_format((float)($isSingle ? $meta['grade_coverage']['percent'] : $meta['grade_coverage']['current_percent']), 1); ?>%</strong><small><?php echo $fmtInt($isSingle ? $meta['grade_coverage']['recorded'] : $meta['grade_coverage']['current_recorded']); ?> of <?php echo $fmtInt($isSingle ? $meta['grade_coverage']['total'] : $meta['grade_coverage']['current_total']); ?></small></div>
</section>
<?php endif; ?>

<section class="comparison-summary" aria-label="Confirmed admission summary">
    <?php if ($isSingle): ?>
    <div class="comparison-summary-item current"><span>Confirmed admissions</span><strong><?php echo $fmtInt($totals['count'] ?? 0); ?></strong><small>Through selected cutoff</small></div>
    <div class="comparison-summary-item"><span>Breakdown</span><strong><?php echo $isCity ? 'City' : ($isGrade ? 'Grade' : 'Technology'); ?></strong><small><?php echo $fmtInt(count($rows)); ?> rows</small></div>
    <?php else: ?>
    <div class="comparison-summary-item"><span>Previous admissions</span><strong><?php echo $fmtInt($totals['previous_count'] ?? 0); ?></strong></div>
    <div class="comparison-summary-item current"><span>Current admissions</span><strong><?php echo $fmtInt($totals['current_count'] ?? 0); ?></strong></div>
    <div class="comparison-summary-item <?php echo $e($tone((int)($totals['change'] ?? 0))); ?>"><span>Difference</span><strong><?php echo (int)($totals['change'] ?? 0) > 0 ? '+' : ''; ?><?php echo $fmtInt($totals['change'] ?? 0); ?></strong><small><?php echo $e($formatPercent($totals['change_percent'] ?? null, (int)($totals['current_count'] ?? 0))); ?></small></div>
    <?php endif; ?>
</section>

<?php $displayedTotal = $isSingle ? (int)($totals['count'] ?? 0) : (int)($totals['previous_count'] ?? 0) + (int)($totals['current_count'] ?? 0); ?>
<?php if ($displayedTotal === 0): ?>
<div class="comparison-empty-note" role="status">
    <i class="fas fa-circle-info" aria-hidden="true"></i>
    No qualifying admissions were found. Configured breakdown rows remain visible below.
</div>
<?php endif; ?>

<section class="comparison-table-panel" aria-labelledby="confirmedTableTitle">
    <div class="comparison-table-heading">
        <div><h5 id="confirmedTableTitle"><?php echo $e($breakdownLabel); ?> <?php echo $isSingle ? 'Admissions' : 'Comparison'; ?></h5><p><?php echo $isSingle ? 'Canonical confirmed students in the selected intake.' : $e($meta['mode_label']); ?></p></div>
        <div class="comparison-table-actions"><span><?php echo $fmtInt(count($rows)); ?> rows</span></div>
    </div>
    <div class="table-responsive"><table class="table align-middle mb-0 comparison-table">
        <thead><tr><th><?php echo $isCity ? 'Domicile City' : ($isGrade ? 'Grade' : 'Technology'); ?></th><?php if (!$isCategoryBreakdown): ?><th>Shift</th><?php endif; ?><?php if ($isSingle): ?><th class="text-end">Admissions</th><th class="text-end">Share</th><?php else: ?><th class="text-end">Previous</th><th class="text-end">Current</th><th class="text-end">Difference</th><th class="text-end">Difference %</th><th class="text-end">Current share</th><?php endif; ?></tr></thead>
        <tbody>
        <?php if (empty($rows)): ?><tr><td colspan="7" class="text-center text-muted py-5">No qualifying admissions were found.</td></tr><?php endif; ?>
        <?php $renderRows = $isCategoryBreakdown ? [$rows] : $rowsByTechnology; foreach ($renderRows as $group): foreach ($group as $index => $row): ?>
        <tr>
            <td class="technology-cell"><?php echo $e($isCity ? $row['city_name'] : ($isGrade ? $row['grade_name'] : ($index === 0 ? $row['technology_name'] : ''))); ?></td>
            <?php if (!$isCategoryBreakdown): ?><td><span class="shift-label"><?php echo $e($row['shift']); ?></span></td><?php endif; ?>
            <?php if ($isSingle): ?><td class="text-end fw-semibold"><?php echo $fmtInt($row['count']); ?></td><td class="text-end"><?php echo number_format((float)$row['share_percent'], 1); ?>%</td>
            <?php else: ?><td class="text-end"><?php echo $fmtInt($row['previous_count']); ?></td><td class="text-end fw-semibold"><?php echo $fmtInt($row['current_count']); ?></td><td class="text-end"><span class="comparison-change <?php echo $e($tone((int)$row['change'])); ?>"><?php echo (int)$row['change'] > 0 ? '+' : ''; ?><?php echo $fmtInt($row['change']); ?></span></td><td class="text-end"><?php echo $e($formatPercent($row['change_percent'], (int)$row['current_count'])); ?></td><td class="text-end"><?php echo number_format((float)$row['current_share_percent'], 1); ?>%</td><?php endif; ?>
        </tr>
        <?php endforeach; endforeach; ?>
        </tbody>
        <tfoot><tr><th colspan="<?php echo $isCategoryBreakdown ? 1 : 2; ?>">Overall total</th><?php if ($isSingle): ?><th class="text-end"><?php echo $fmtInt($totals['count'] ?? 0); ?></th><th class="text-end"><?php echo ($totals['count'] ?? 0) > 0 ? '100.0%' : '0.0%'; ?></th><?php else: ?><th class="text-end"><?php echo $fmtInt($totals['previous_count'] ?? 0); ?></th><th class="text-end"><?php echo $fmtInt($totals['current_count'] ?? 0); ?></th><th class="text-end"><?php echo (int)($totals['change'] ?? 0) > 0 ? '+' : ''; ?><?php echo $fmtInt($totals['change'] ?? 0); ?></th><th class="text-end"><?php echo $e($formatPercent($totals['change_percent'] ?? null, (int)($totals['current_count'] ?? 0))); ?></th><th class="text-end"><?php echo ($totals['current_count'] ?? 0) > 0 ? '100.0%' : '0.0%'; ?></th><?php endif; ?></tr></tfoot>
    </table></div>
</section>
<?php else: ?>
<div class="comparison-unavailable" role="status"><i class="fas fa-calendar-xmark" aria-hidden="true"></i><div><strong>Report unavailable</strong><span>Configure the required academic session dates.</span></div></div>
<?php endif; ?>
