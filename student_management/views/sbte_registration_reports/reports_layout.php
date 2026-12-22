<?php
defined('APP_SECURE') or define('APP_SECURE', true);
$statusLabels = [
    'all' => 'Complete Register',
    'not_issued' => 'Not Issued',
    'awaiting_return' => 'Awaiting Return',
    'received' => 'REG Received',
    'sent' => 'Sent to SBTE',
    'overdue' => 'Overdue Returns',
];
$statusClasses = [
    'not_issued' => 'text-bg-secondary',
    'awaiting_return' => 'text-bg-warning',
    'received' => 'text-bg-success',
    'sent' => 'text-bg-primary',
];
$query = [
    'cohort' => $filters['cohort'],
    'session_id' => $filters['sessionId'],
    'technology_id' => $filters['technologyId'],
    'class_name' => $filters['className'],
    'section' => $filters['section'],
    'registration_status' => $filters['status'],
    'date_basis' => $filters['dateBasis'],
    'date_from' => $filters['dateFrom'],
    'date_to' => $filters['dateTo'],
    'overdue_days' => $filters['overdueDays'],
    'search' => $filters['search'],
    'per_page' => $perPage,
];
$selectedSession = 'All Sessions';
foreach ($filterOptions['sessions'] as $session) {
    if ((int)$session['id'] === (int)$filters['sessionId']) $selectedSession = (string)$session['session_name'];
}
$previewParams = ['source' => 'sbte_registration_reports'] + $query;
$rangeStart = $report['total'] > 0 ? (int)$report['offset'] + 1 : 0;
$rangeEnd = min((int)$report['total'], (int)$report['offset'] + count($report['rows']));
$paginationPages = array_values(array_unique(array_filter([
    1,
    $page - 2,
    $page - 1,
    $page,
    $page + 1,
    $page + 2,
    $totalPages,
], static fn(int $item): bool => $item >= 1 && $item <= $totalPages)));
sort($paginationPages);
$pageUrl = static function (int $targetPage) use ($query, $e): string {
    return 'sbte_registration_reports.php?' . $e(http_build_query($query + ['page' => $targetPage]));
};
?>

<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SBTE Registration Reports - ScholarAIMS</title>
    <link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
    <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/ui_components.css?v=<?php echo getAssetVersion(); ?>">
    <link rel="stylesheet" href="assets/css/admission_reports.css?v=<?= filemtime(__DIR__ . '/../../assets/css/admission_reports.css') ?>">
</head>
<body class="bg-light">
<?php include __DIR__ . '/../../../includes/layout/nav.php'; ?>
<?php else: ?>
<link rel="stylesheet" href="assets/css/admission_reports.css?v=<?= filemtime(__DIR__ . '/../../assets/css/admission_reports.css') ?>">
<?php endif; ?>

<div class="sa-module-page finance-container sbte-report-page">
    <div class="d-md-flex align-items-center justify-content-between gap-3 mb-4">
        <div>
            <h4 class="fw-bold mb-1 text-dark"><span>SBTE Registration Reports</span></h4>
            <div class="text-muted small">Track issued forms, student returns, received registrations, and submissions to SBTE.</div>
        </div>
        <div class="page-actions d-flex flex-wrap gap-2 mt-3 mt-md-0">
            <a href="students.php?context=examination" data-module="students.php?context=examination" class="btn btn-outline-primary rounded-pill px-4"><i class="fas fa-users me-1"></i> Registration Students</a>
            <a href="sbte_registration_summary.php?<?php echo $e(http_build_query($query)); ?>" data-module="sbte_registration_summary.php?<?php echo $e(http_build_query($query)); ?>" class="btn btn-outline-primary rounded-pill px-4"><i class="fas fa-chart-column me-1"></i> Technology Summary</a>
            <div class="dropdown">
                <button class="btn btn-outline-success rounded-pill px-4 dropdown-toggle" type="button" id="btnSbteReportExport" data-bs-toggle="dropdown" aria-expanded="false"><i class="fas fa-file-export me-1"></i> Export</button>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm" aria-labelledby="btnSbteReportExport">
                    <li><a href="preview?<?php echo $e(http_build_query($previewParams + ['doc_type' => 'pdf'])); ?>" target="scholaraims_sbte_report_preview" class="dropdown-item"><i class="fas fa-file-pdf me-2 text-danger"></i> PDF Preview</a></li>
                    <li><a href="preview?<?php echo $e(http_build_query($previewParams + ['doc_type' => 'csv'])); ?>" target="scholaraims_sbte_report_preview" class="dropdown-item"><i class="fas fa-file-csv me-2 text-success"></i> CSV Preview</a></li>
                </ul>
            </div>
        </div>
    </div>

    <nav class="admission-report-tabs flex-wrap" aria-label="SBTE registration report views">
        <?php foreach ($statusLabels as $key => $label): $tabQuery = $query; $tabQuery['registration_status'] = $key; ?>
            <a href="sbte_registration_reports.php?<?php echo $e(http_build_query($tabQuery)); ?>" data-module="sbte_registration_reports.php?<?php echo $e(http_build_query($tabQuery)); ?>" class="admission-report-tab <?php echo $filters['status'] === $key ? 'active' : ''; ?>" <?php echo $filters['status'] === $key ? 'aria-current="page"' : ''; ?>><?php echo $e($label); ?></a>
        <?php endforeach; ?>
    </nav>

    <section class="comparison-context funnel-context" aria-label="SBTE report scope">
        <div><span>Academic session</span><strong><?php echo $e($selectedSession); ?></strong><small>Registration cohort</small></div>
        <div><span>Report view</span><strong><?php echo $e($statusLabels[$filters['status']]); ?></strong><small>Lifecycle status</small></div>
        <div><span>Overdue rule</span><strong>More than <?php echo (int)$filters['overdueDays']; ?> days</strong><small>Since form issue date</small></div>
    </section>


    <section class="comparison-filter-panel funnel-filter-panel" aria-labelledby="sbteFilterHeading">
        <div class="comparison-section-heading"><div><h5 id="sbteFilterHeading">Registration Filters</h5><p>Filter the register by student placement, lifecycle stage, milestone date, or keyword.</p></div><span class="comparison-scope-tag"><i class="fas fa-filter"></i> SBTE lifecycle</span></div>
        <form method="get" action="sbte_registration_reports.php" class="funnel-filter-grid" id="sbteReportFilters">
            <input type="hidden" name="per_page" id="sbteReportPerPageInput" value="<?php echo (int)$perPage; ?>">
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
            <div class="comparison-field"><label>Registration Status</label><select name="registration_status" class="form-select"><?php foreach ($statusLabels as $key => $label): ?><option value="<?php echo $e($key); ?>" <?php echo $filters['status'] === $key ? 'selected' : ''; ?>><?php echo $e($label); ?></option><?php endforeach; ?></select></div>
            <div class="comparison-field"><label>Overdue After</label><div class="input-group"><input type="number" name="overdue_days" min="1" max="365" value="<?php echo (int)$filters['overdueDays']; ?>" class="form-control"><span class="input-group-text">days</span></div></div>
            <div class="comparison-field"><label>Date Basis</label><select name="date_basis" class="form-select"><option value="issue" <?php echo $filters['dateBasis'] === 'issue' ? 'selected' : ''; ?>>Form Issue Date</option><option value="returned" <?php echo $filters['dateBasis'] === 'returned' ? 'selected' : ''; ?>>REG Received Date</option><option value="sent" <?php echo $filters['dateBasis'] === 'sent' ? 'selected' : ''; ?>>Sent to SBTE Date</option></select></div>
            <div class="comparison-field"><label>Date From</label><input type="date" name="date_from" value="<?php echo $e($filters['dateFrom']); ?>" class="form-control"></div>
            <div class="comparison-field"><label>Date To</label><input type="date" name="date_to" value="<?php echo $e($filters['dateTo']); ?>" class="form-control"></div>
            <div class="comparison-field"><label for="sbteReportSearch">Search</label><div class="search-input-wrapper w-100"><input type="search" id="sbteReportSearch" name="search" value="<?php echo $e($filters['search']); ?>" class="form-control w-100" placeholder="Name, roll, form, or challan"></div></div>
            <div class="comparison-filter-action"><button type="submit" class="btn btn-primary" data-report-submit><i class="fas fa-filter"></i><span>Apply</span></button></div>
        </form>
    </section>

    <section class="comparison-summary funnel-summary" aria-label="SBTE registration summary">
        <div class="comparison-summary-item"><span>Total Students</span><strong><?php echo number_format((int)$report['summary']['total']); ?></strong><small>Current report scope</small></div>
        <div class="comparison-summary-item negative"><span>Not Issued</span><strong><?php echo number_format((int)$report['summary']['not_issued']); ?></strong><small>No form issue date</small></div>
        <div class="comparison-summary-item attention"><span>Awaiting Return</span><strong><?php echo number_format((int)$report['summary']['awaiting_return']); ?></strong><small>Issued, not returned</small></div>
        <div class="comparison-summary-item positive"><span>REG Received</span><strong><?php echo number_format((int)$report['summary']['received']); ?></strong><small>Returned, not sent</small></div>
        <div class="comparison-summary-item current"><span>Sent to SBTE</span><strong><?php echo number_format((int)$report['summary']['sent']); ?></strong><small>Forwarded to board</small></div>
        <div class="comparison-summary-item negative"><span>Overdue Returns</span><strong><?php echo number_format((int)$report['summary']['overdue']); ?></strong><small>Past <?php echo (int)$filters['overdueDays']; ?> days</small></div>
    </section>

    <section class="comparison-summary workflow-summary" aria-label="SBTE fee summary">
        <div class="comparison-summary-item"><span>Registration Fees</span><strong><?php echo $e($currency); ?> <?php echo number_format((float)$report['summary']['registration_fees'], 2); ?></strong><small>Initial fee rounds</small></div>
        <div class="comparison-summary-item negative"><span>Late Fees</span><strong><?php echo $e($currency); ?> <?php echo number_format((float)$report['summary']['late_fees'], 2); ?></strong><small>Additional fee rounds</small></div>
        <div class="comparison-summary-item"><span>Total Fees</span><strong><?php echo $e($currency); ?> <?php echo number_format((float)$report['summary']['total_fees'], 2); ?></strong><small>Registration plus late fees</small></div>
        <div class="comparison-summary-item attention"><span>Students With Late Fee</span><strong><?php echo number_format((int)$report['summary']['students_with_late_fees']); ?></strong><small>More than one challan</small></div>
    </section>

    <section class="comparison-table-panel">
        <div class="comparison-table-heading"><div><h5><?php echo $e($statusLabels[$filters['status']]); ?></h5><p>Showing <?php echo number_format($rangeStart); ?>–<?php echo number_format($rangeEnd); ?> of <?php echo number_format((int)$report['total']); ?> matching student records.</p></div><span><i class="fas fa-list-check"></i> Registration register</span></div>
        <div class="table-responsive">
            <table class="table comparison-table align-middle mb-0" style="min-width: 1380px">
                <thead><tr><th>Student</th><th>Placement</th><th>Form / Issue</th><th>Bank Details</th><th>Status</th><th>REG Received</th><th>Sent to SBTE</th><th>Pending</th></tr></thead>
                <tbody>
                <?php if (!$report['rows']): ?><tr><td colspan="8" class="text-center text-muted py-5"><i class="fas fa-inbox d-block fs-3 mb-2"></i>No registration records match these filters.</td></tr><?php endif; ?>
                <?php foreach ($report['rows'] as $row): ?>
                    <tr>
                        <td><strong><?php echo $e($row['name']); ?></strong><small class="d-block text-muted"><?php echo $e($row['roll_no'] ?: 'No roll number'); ?> · <?php echo $e($row['father_name'] ?: 'Father not recorded'); ?></small></td>
                        <td><strong><?php echo $e($row['technology_name']); ?></strong><small class="d-block text-muted"><?php echo $e(trim(($row['class_name'] ?: 'No class') . ' / ' . ($row['section'] ?: 'No section'), ' /')); ?> · <?php echo $e($row['session_name']); ?></small></td>
                        <td><strong><?php echo $e($row['registration_form_number'] ?: 'Not recorded'); ?></strong><small class="d-block text-muted"><?php echo $e($formatReportDate($row['form_issue_date'])); ?></small></td>
                        <td><strong><?php echo $e($currency); ?> <?php echo number_format((float)($row['total_fees'] ?? 0), 2); ?> total</strong><small class="d-block text-muted">Base <?php echo $e($currency); ?> <?php echo number_format((float)($row['registration_fee'] ?? 0), 2); ?> · Late <?php echo $e($currency); ?> <?php echo number_format((float)($row['late_fee_total'] ?? 0), 2); ?></small><small class="d-block text-muted"><?php echo number_format((int)($row['payment_rounds'] ?? 0)); ?> round(s) · Latest <?php echo $e($row['challan_number'] ?: 'No challan'); ?> · <?php echo $e($formatReportDate($row['received_date'])); ?></small></td>
                        <td><span class="badge <?php echo $e($statusClasses[$row['lifecycle_status']] ?? 'text-bg-secondary'); ?>"><?php echo $e($row['lifecycle_label']); ?></span><?php if ($row['is_overdue']): ?><span class="badge text-bg-danger ms-1">Overdue</span><?php endif; ?></td>
                        <td><?php echo $e($formatReportDate($row['form_returned_date'])); ?></td>
                        <td><?php echo $e($formatReportDate($row['sbte_forward_date'])); ?></td>
                        <td><?php echo $row['pending_days'] === null ? '—' : number_format((int)$row['pending_days']) . ' days'; ?><small class="d-block text-muted"><?php echo $e($row['aging_band']); ?></small></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 border-top px-3 py-3">
            <label class="d-flex align-items-center gap-2 small text-muted" for="sbteReportPerPage">
                <span>Show</span>
                <select id="sbteReportPerPage" class="form-select form-select-sm" style="width: auto" aria-label="Registration records per page">
                    <?php foreach ($allowedPageSizes as $size): ?><option value="<?php echo $size; ?>" <?php echo $perPage === $size ? 'selected' : ''; ?>><?php echo $size; ?></option><?php endforeach; ?>
                </select>
                <span>per page</span>
            </label>
            <?php if ($totalPages > 1): ?>
            <nav class="sbte-report-pager" aria-label="SBTE registration report pagination">
                <ul class="pagination mb-0 justify-content-center">
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <?php if ($page <= 1): ?>
                            <span class="page-link" aria-disabled="true" aria-label="Previous page"><i class="fas fa-chevron-left" aria-hidden="true"></i></span>
                        <?php else: ?>
                            <a class="page-link" href="<?php echo $pageUrl(max(1, $page - 1)); ?>" data-module="<?php echo $pageUrl(max(1, $page - 1)); ?>" aria-label="Previous page"><i class="fas fa-chevron-left"></i></a>
                        <?php endif; ?>
                    </li>
                    <?php $previousPage = 0; foreach ($paginationPages as $paginationPage): ?>
                        <?php if ($previousPage > 0 && $paginationPage > $previousPage + 1): ?><li class="page-item disabled"><span class="page-link">&hellip;</span></li><?php endif; ?>
                        <?php $outerNeighbor = abs($paginationPage - $page) === 2 && $paginationPage > 1 && $paginationPage < $totalPages; ?>
                        <?php if ($outerNeighbor && ($paginationPage === 2 || $paginationPage === $totalPages - 1)): ?>
                            <li class="page-item disabled d-sm-none"><span class="page-link">&hellip;</span></li>
                        <?php endif; ?>
                        <li class="page-item <?= $outerNeighbor ? 'd-none d-sm-block' : '' ?> <?php echo $paginationPage === $page ? 'active' : ''; ?>"><a class="page-link" href="<?php echo $pageUrl($paginationPage); ?>" data-module="<?php echo $pageUrl($paginationPage); ?>" <?php echo $paginationPage === $page ? 'aria-current="page"' : ''; ?>><?php echo $paginationPage; ?></a></li>
                    <?php $previousPage = $paginationPage; endforeach; ?>
                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                        <?php if ($page >= $totalPages): ?>
                            <span class="page-link" aria-disabled="true" aria-label="Next page"><i class="fas fa-chevron-right" aria-hidden="true"></i></span>
                        <?php else: ?>
                            <a class="page-link" href="<?php echo $pageUrl(min($totalPages, $page + 1)); ?>" data-module="<?php echo $pageUrl(min($totalPages, $page + 1)); ?>" aria-label="Next page"><i class="fas fa-chevron-right"></i></a>
                        <?php endif; ?>
                    </li>
                </ul>
            </nav>
            <?php endif; ?>
        </div>
    </section>

</div>

<?php require __DIR__.'/../layout/sbte_filter_feedback.php'; ?>
<script nonce="<?php echo $e(CSP_NONCE); ?>">
(function () {
    const form = document.getElementById('sbteReportFilters');
    if (!form) return;
    form.addEventListener('submit', function (event) {
        event.preventDefault();
        const url = 'sbte_registration_reports.php?' + new URLSearchParams(new FormData(form)).toString();
        if (typeof window.loadModule === 'function') window.loadModule(url); else window.location.href = url;
    });
    document.getElementById('sbteReportPerPage')?.addEventListener('change', function () {
        document.getElementById('sbteReportPerPageInput').value = this.value;
        form.requestSubmit();
    });
})();
</script>
<?php if (!$isAjax): ?></body></html><?php endif; ?>
