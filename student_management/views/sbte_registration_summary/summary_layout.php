<?php
defined('APP_SECURE') or define('APP_SECURE', true);
$query = [
    'cohort' => $filters['cohort'],
    'session_id' => $filters['sessionId'],
    'technology_id' => $filters['technologyId'],
    'class_name' => $filters['className'],
    'section' => $filters['section'],
    'date_basis' => $filters['dateBasis'],
    'date_from' => $filters['dateFrom'],
    'date_to' => $filters['dateTo'],
    'overdue_days' => $filters['overdueDays'],
];
$selectedSession = 'All Sessions';
foreach ($filterOptions['sessions'] as $session) {
    if ((int)$session['id'] === (int)$filters['sessionId']) $selectedSession = (string)$session['session_name'];
}
$previewParams = ['source' => 'sbte_registration_summary'] + $query;
?>

<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SBTE Technology &amp; Class Summary - ScholarAIMS</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/ui_components.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/admission_reports.css?v=<?php echo getAssetVersion(); ?>">
</head>
<body class="bg-light">
<?php include __DIR__ . '/../../../includes/layout/nav.php'; ?>
<?php else: ?>
<link rel="stylesheet" href="assets/css/admission_reports.css?v=<?php echo getAssetVersion(); ?>">
<?php endif; ?>

<div class="sa-module-page finance-container sbte-report-page">
    <div class="d-md-flex align-items-center justify-content-between gap-3 mb-4">
        <div>
            <h4 class="fw-bold mb-1 text-dark d-flex align-items-center gap-2"><i class="fas fa-chart-column text-primary"></i><span>Technology &amp; Class Summary</span></h4>
            <div class="text-muted small">Compare SBTE registration progress across technologies and classes.</div>
        </div>
        <div class="page-actions d-flex flex-wrap gap-2 mt-3 mt-md-0">
            <a href="sbte_registration_reports.php?<?php echo $e(http_build_query($query)); ?>" data-module="sbte_registration_reports.php?<?php echo $e(http_build_query($query)); ?>" class="btn btn-outline-primary rounded-pill px-4"><i class="fas fa-list-check me-1"></i> Student Register</a>
            <div class="dropdown">
                <button class="btn btn-outline-success rounded-pill px-4 dropdown-toggle" type="button" id="btnSbteSummaryExport" data-bs-toggle="dropdown" aria-expanded="false"><i class="fas fa-file-export me-1"></i> Export Summary</button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm" aria-labelledby="btnSbteSummaryExport">
                    <li><a href="preview?<?php echo $e(http_build_query($previewParams + ['doc_type' => 'pdf'])); ?>" target="scholaraims_sbte_summary_preview" class="dropdown-item"><i class="fas fa-file-pdf me-2 text-danger"></i> PDF Preview</a></li>
                    <li><a href="preview?<?php echo $e(http_build_query($previewParams + ['doc_type' => 'csv'])); ?>" target="scholaraims_sbte_summary_preview" class="dropdown-item"><i class="fas fa-file-csv me-2 text-success"></i> CSV Preview</a></li>
                </ul>
            </div>
        </div>
    </div>

    <nav class="admission-report-tabs" aria-label="SBTE report pages">
        <a href="sbte_registration_reports.php?<?php echo $e(http_build_query($query)); ?>" data-module="sbte_registration_reports.php?<?php echo $e(http_build_query($query)); ?>" class="admission-report-tab"><i class="fas fa-list-check"></i><span>Student Register</span></a>
        <a href="sbte_registration_summary.php?<?php echo $e(http_build_query($query)); ?>" data-module="sbte_registration_summary.php?<?php echo $e(http_build_query($query)); ?>" class="admission-report-tab active" aria-current="page"><i class="fas fa-chart-column"></i><span>Technology &amp; Class Summary</span></a>
    </nav>

    <section class="comparison-context funnel-context" aria-label="SBTE summary scope">
        <div><span>Academic session</span><strong><?php echo $e($selectedSession); ?></strong><small>Registration cohort</small></div>
        <div><span>Summary groups</span><strong><?php echo number_format(count($report['breakdown'])); ?></strong><small>Technology and class combinations</small></div>
        <div><span>Overdue rule</span><strong>More than <?php echo (int)$filters['overdueDays']; ?> days</strong><small>Since form issue date</small></div>
    </section>


    <?php if ($report['truncated']): ?><div class="alert alert-warning shadow-sm" role="alert">The summary reached the 50,000-student processing limit. Narrow the filters before exporting.</div><?php endif; ?>

    <section class="comparison-filter-panel funnel-filter-panel" aria-labelledby="sbteSummaryFilterHeading">
        <div class="comparison-section-heading"><div><h5 id="sbteSummaryFilterHeading">Summary Filters</h5><p>Choose the cohort and milestone date range included in the comparison.</p></div><span class="comparison-scope-tag"><i class="fas fa-filter"></i> Cohort breakdown</span></div>
        <form method="get" action="sbte_registration_summary.php" class="funnel-filter-grid" id="sbteSummaryFilters">
            <div class="comparison-field"><label for="sbteCohort">Student cohort</label>
                <select id="sbteCohort" name="cohort" class="form-select">
                    <option value="active">Active students</option>
                    <option value="history" <?= $filters['cohort'] === 'history' ? 'selected' : '' ?>>Include inactive, suspended and graduated</option>
                </select>
            </div>
            <div class="comparison-field"><label>Session</label><select name="session_id" class="form-select"><option value="0">All Sessions</option><?php foreach ($filterOptions['sessions'] as $session): ?><option value="<?php echo (int)$session['id']; ?>" <?php echo (int)$filters['sessionId'] === (int)$session['id'] ? 'selected' : ''; ?>><?php echo $e($session['session_name']); ?><?php echo !empty($session['is_active']) ? ' (Active)' : ''; ?></option><?php endforeach; ?></select></div>
            <div class="comparison-field"><label>Technology</label><select name="technology_id" class="form-select"><option value="0">All Technologies</option><?php foreach ($filterOptions['technologies'] as $technology): ?><option value="<?php echo (int)$technology['id']; ?>" <?php echo (int)$filters['technologyId'] === (int)$technology['id'] ? 'selected' : ''; ?>><?php echo $e($technology['name']); ?></option><?php endforeach; ?></select></div>
            <div class="comparison-field"><label>Class</label><select name="class_name" class="form-select"><option value="">All Classes</option><?php foreach ($filterOptions['classes'] as $class): ?><option value="<?php echo $e($class['class_name']); ?>" <?php echo $filters['className'] === $class['class_name'] ? 'selected' : ''; ?>><?php echo $e($class['class_name']); ?></option><?php endforeach; ?></select></div>
            <div class="comparison-field"><label>Section</label><select name="section" class="form-select"><option value="">All Sections</option><?php foreach ($filterOptions['sections'] as $item): ?><option value="<?php echo $e($item['section']); ?>" <?php echo $filters['section'] === $item['section'] ? 'selected' : ''; ?>><?php echo $e($item['section']); ?></option><?php endforeach; ?></select></div>
            <div class="comparison-field"><label>Date Basis</label><select name="date_basis" class="form-select"><option value="issue" <?php echo $filters['dateBasis'] === 'issue' ? 'selected' : ''; ?>>Form Issue Date</option><option value="returned" <?php echo $filters['dateBasis'] === 'returned' ? 'selected' : ''; ?>>REG Received Date</option><option value="sent" <?php echo $filters['dateBasis'] === 'sent' ? 'selected' : ''; ?>>Sent to SBTE Date</option></select></div>
            <div class="comparison-field"><label>Overdue After</label><div class="input-group"><input type="number" name="overdue_days" min="1" max="365" value="<?php echo (int)$filters['overdueDays']; ?>" class="form-control"><span class="input-group-text">days</span></div></div>
            <div class="comparison-field"><label>Date From</label><input type="date" name="date_from" value="<?php echo $e($filters['dateFrom']); ?>" class="form-control"></div>
            <div class="comparison-field"><label>Date To</label><input type="date" name="date_to" value="<?php echo $e($filters['dateTo']); ?>" class="form-control"></div>
            <div class="comparison-filter-action"><button type="submit" class="btn btn-primary" data-report-submit><i class="fas fa-filter"></i><span>Apply</span></button></div>
        </form>
    </section>

    <section class="comparison-summary funnel-summary" aria-label="SBTE registration summary">
        <div class="comparison-summary-item"><span>Total Students</span><strong><?php echo number_format((int)$report['summary']['total']); ?></strong><small>Current cohort</small></div>
        <div class="comparison-summary-item negative"><span>Not Issued</span><strong><?php echo number_format((int)$report['summary']['not_issued']); ?></strong><small>No form issued</small></div>
        <div class="comparison-summary-item attention"><span>Awaiting Return</span><strong><?php echo number_format((int)$report['summary']['awaiting_return']); ?></strong><small>Issued, not returned</small></div>
        <div class="comparison-summary-item positive"><span>REG Received</span><strong><?php echo number_format((int)$report['summary']['received']); ?></strong><small>Returned, not sent</small></div>
        <div class="comparison-summary-item current"><span>Sent to SBTE</span><strong><?php echo number_format((int)$report['summary']['sent']); ?></strong><small>Forwarded to board</small></div>
        <div class="comparison-summary-item negative"><span>Overdue Returns</span><strong><?php echo number_format((int)$report['summary']['overdue']); ?></strong><small>Past <?php echo (int)$filters['overdueDays']; ?> days</small></div>
    </section>

    <section class="comparison-summary workflow-summary" aria-label="SBTE fee summary">
        <div class="comparison-summary-item"><span>Registration Fees</span><strong><?php echo $e($currency); ?> <?php echo number_format((float)$report['summary']['registration_fees'], 2); ?></strong><small>Initial fee rounds</small></div>
        <div class="comparison-summary-item negative"><span>Late Fees</span><strong><?php echo $e($currency); ?> <?php echo number_format((float)$report['summary']['late_fees'], 2); ?></strong><small>Additional rounds</small></div>
        <div class="comparison-summary-item"><span>Total Fees</span><strong><?php echo $e($currency); ?> <?php echo number_format((float)$report['summary']['total_fees'], 2); ?></strong><small>All recorded fees</small></div>
        <div class="comparison-summary-item attention"><span>Students With Late Fee</span><strong><?php echo number_format((int)$report['summary']['students_with_late_fees']); ?></strong><small>More than one challan</small></div>
    </section>

    <section class="comparison-table-panel">
        <div class="comparison-table-heading"><div><h5>Technology &amp; Class Summary</h5><p>Lifecycle totals and completion rates for the selected cohort.</p></div><span><i class="fas fa-chart-column"></i> <?php echo number_format(count($report['breakdown'])); ?> groups</span></div>
        <div class="table-responsive"><table class="table comparison-table align-middle mb-0" style="min-width: 1350px"><thead><tr><th>Technology</th><th>Class</th><th>Total</th><th>Not Issued</th><th>Awaiting</th><th>REG Received</th><th>Sent</th><th>Overdue</th><th>Late Fee Students</th><th>Late Fees</th><th>Total Fees</th><th>Return Rate</th><th>Sent Rate</th></tr></thead><tbody>
        <?php if (!$report['breakdown']): ?><tr><td colspan="13" class="text-center text-muted py-5"><i class="fas fa-chart-column d-block fs-3 mb-2"></i>No summary data matches these filters.</td></tr><?php endif; ?>
        <?php foreach ($report['breakdown'] as $group): ?><tr><td><strong><?php echo $e($group['technology_name']); ?></strong></td><td><?php echo $e($group['class_name']); ?></td><td><?php echo number_format((int)$group['total']); ?></td><td><?php echo number_format((int)$group['not_issued']); ?></td><td><?php echo number_format((int)$group['awaiting_return']); ?></td><td><?php echo number_format((int)$group['received']); ?></td><td><?php echo number_format((int)$group['sent']); ?></td><td class="<?php echo (int)$group['overdue'] > 0 ? 'text-danger fw-bold' : ''; ?>"><?php echo number_format((int)$group['overdue']); ?></td><td><?php echo number_format((int)$group['students_with_late_fees']); ?></td><td><?php echo $e($currency); ?> <?php echo number_format((float)$group['late_fees'], 2); ?></td><td><?php echo $e($currency); ?> <?php echo number_format((float)$group['total_fees'], 2); ?></td><td><?php echo $e(number_format((float)$group['returned_rate'], 1)); ?>%</td><td><?php echo $e(number_format((float)$group['sent_rate'], 1)); ?>%</td></tr><?php endforeach; ?>
        </tbody></table></div>
    </section>
</div>

<?php require __DIR__.'/../layout/sbte_filter_feedback.php'; ?>
<script nonce="<?php echo $e(CSP_NONCE); ?>">
(function () {
    const form = document.getElementById('sbteSummaryFilters');
    if (!form) return;
    form.addEventListener('submit', function (event) {
        event.preventDefault();
        const url = 'sbte_registration_summary.php?' + new URLSearchParams(new FormData(form)).toString();
        if (typeof window.loadModule === 'function') window.loadModule(url); else window.location.href = url;
    });
})();
</script>
<?php if (!$isAjax): ?></body></html><?php endif; ?>
