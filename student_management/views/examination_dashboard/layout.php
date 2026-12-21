<?php
defined('APP_SECURE') or define('APP_SECURE', true);

$cssVersion = file_exists(__DIR__ . '/../../assets/css/examination_dashboard.css')
    ? filemtime(__DIR__ . '/../../assets/css/examination_dashboard.css')
    : getAssetVersion();
$e = static fn(mixed $value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$sessionQuery = $activeSessionId > 0 ? '&session=' . $activeSessionId : '';
$registrationTotal = max(0, (int)$registrationSummary['total']);
$sessionName = (string)($institution['active_session']
    ?? $institution['session_name']
    ?? $institution['active_session_name']
    ?? 'Active Session');

$priorities = [];
if ($canViewStudents) {
    $priorities[] = ['Overdue Returns', $registrationSummary['overdue'], 'alert-triangle', 'danger',
        'sbte_registration_reports.php?registration_status=overdue&session_id=' . $activeSessionId];
}
$registrationStages = [
    ['not_issued', 'Form Not Issued', 'file-off', 'danger'],
    ['awaiting_return', 'Awaiting Return', 'clock-hour-4', 'warning'],
    ['received', 'REG Received', 'circle-check', 'info'],
    ['sent', 'Sent to SBTE', 'send', 'success'],
];
?>
<?php if (!$isAjax): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registration &amp; Examinations Dashboard — ScholarAIMS</title>
    <link rel="stylesheet" href="assets/css/app_shell.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/vendors/tabler-icons/tabler-icons.min.css">
    <link rel="stylesheet" href="assets/css/dashboard_home.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/examination_dashboard.css?v=<?= $cssVersion ?>">
</head>
<body>
<?php else: ?>
    <link rel="stylesheet" href="assets/css/dashboard_home.css?v=<?= getAssetVersion() ?>">
    <link rel="stylesheet" href="assets/css/examination_dashboard.css?v=<?= $cssVersion ?>">
<?php endif; ?>

<main class="sa-module-page examination-dashboard db-wrap" data-dashboard-view="examinations">
    <section class="welcome-banner examination-welcome-banner">
        <div class="welcome-pattern"></div>
        <div class="welcome-text">
            <h1 class="welcome-title">Examination Dashboard</h1>
            <?php if (count($dashboardOptions) > 1): ?>
                <nav class="dash-view-switcher exam-dashboard-switcher" aria-label="Switch dashboard">
                    <?php foreach ($dashboardOptions as $viewKey => $viewMeta):
                        $isCurrent = $viewKey === 'examinations';
                        $target = $isCurrent
                            ? (string)($viewMeta['module'] ?? 'examination_dashboard.php')
                            : 'dashboard_home.php?view=' . rawurlencode((string)$viewKey);
                    ?>
                        <a class="dash-view-pill js-load-module<?= $isCurrent ? ' active' : '' ?>"
                           href="<?= $e($target) ?>"
                           data-module="<?= $e($target) ?>"
                           <?= $isCurrent ? 'aria-current="page"' : '' ?>>
                            <i class="fas <?= $e($viewMeta['icon'] ?? 'fa-chart-line') ?>"></i>
                            <?= $e($viewMeta['label'] ?? ucfirst((string)$viewKey)) ?>
                        </a>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>
        </div>
        <div class="exam-hero-meta">
            <span class="date-pill"><i class="ti ti-school"></i><?= $e($sessionName) ?></span>
            <span class="date-pill"><i class="ti ti-calendar"></i><?= date('M j, Y') ?></span>
        </div>
    </section>

    <?php if ($examinationTools !== []): ?>
        <nav class="exam-tools" aria-label="Examination quick actions">
                <?php foreach ($examinationTools as $tool): ?>
                    <a class="exam-tool is-<?= $e($tool['tone']) ?> js-load-module"
                       href="<?= $e($tool['module']) ?>"
                       data-module="<?= $e($tool['module']) ?>">
                        <i class="<?= $e($tool['icon']) ?>" aria-hidden="true"></i><?= $e($tool['label']) ?>
                    </a>
                <?php endforeach; ?>
        </nav>
    <?php endif; ?>

    <?php if ($priorities): ?>
        <div class="admission-dashboard-primary exam-dashboard-primary">
            <?php if ($canViewStudents): ?>
            <section class="db-card">
                <div class="db-card-header">
                    <div>
                        <h2 class="db-card-title">Registration Workflow</h2>
                        <?php $allStudents = 'students.php?context=examination&sbte_status=all' . $sessionQuery; ?>
                        <a class="exam-total js-load-module" href="<?= $e($allStudents) ?>" data-module="<?= $e($allStudents) ?>">
                            <?= number_format($registrationTotal) ?> active students <i class="ti ti-arrow-up-right"></i>
                        </a>
                    </div>
                    <a class="db-card-badge js-load-module"
                       href="sbte_registration_summary.php?session_id=<?= $activeSessionId ?>"
                       data-module="sbte_registration_summary.php?session_id=<?= $activeSessionId ?>">
                        Detailed Summary <i class="ti ti-arrow-right"></i>
                    </a>
                </div>
                <div class="db-card-body">
                    <?php if ($registrationTotal === 0): ?>
                        <div class="exam-empty-state"><i class="ti ti-users-off"></i><p>No active students exist for this session.</p></div>
                    <?php else: ?>
                        <div class="admission-kpi-grid exam-pipeline-grid">
                            <?php foreach ($registrationStages as [$key, $label, $icon, $tone]):
                                $count = (int)$registrationSummary[$key];
                                $percent = round(($count / $registrationTotal) * 100, 1);
                                $target = 'students.php?context=examination&sbte_status=' . $key . $sessionQuery;
                            ?>
                                <a class="exam-stage exam-pipe-<?= $e($tone) ?> js-load-module"
                                   href="<?= $e($target) ?>"
                                   data-module="<?= $e($target) ?>">
                                    <span class="exam-stage-name"><i class="ti ti-<?= $e($icon) ?>"></i><?= $e($label) ?></span>
                                    <progress value="<?= $count ?>" max="<?= $registrationTotal ?>" aria-label="<?= $e($label) ?>"></progress>
                                    <strong><?= number_format($count) ?></strong>
                                    <span class="exam-share"><?= number_format($percent, 1) ?>%</span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <?php endif; ?>
            <section class="db-card exam-priority-card">
                <div class="db-card-header">
                    <h2 class="db-card-title">Priority Overview</h2>
                    <?php if (array_sum(array_column($priorities, 1)) === 0): ?>
                        <span class="exam-clear"><i class="ti ti-circle-check"></i> No flags</span>
                    <?php endif; ?>
                </div>
                <div class="db-card-body exam-priority-list">
                    <?php foreach ($priorities as [$label, $value, $icon, $tone, $target]): ?>
                        <div class="exam-priority-row is-<?= $e($tone) ?><?= $value ? ' flagged' : '' ?>">
                            <?php if ($target): ?>
                                <a class="js-load-module" href="<?= $e($target) ?>" data-module="<?= $e($target) ?>">
                                    <i class="ti ti-<?= $e($icon) ?>"></i><?= $e($label) ?> <i class="ti ti-arrow-up-right"></i>
                                </a>
                            <?php else: ?>
                                <span><i class="ti ti-<?= $e($icon) ?>"></i><?= $e($label) ?></span>
                            <?php endif; ?>
                            <strong><?= number_format((int)$value) ?></strong>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        </div>
    <?php endif; ?>

    <?php if ($canUseExamResults): ?>
        <section class="admission-dashboard-section exam-results-section">
            <div class="db-card">
                <div class="db-card-header">
                    <div>
                        <h2 class="db-card-title">Historical result totals</h2>
                    </div>
                </div>
                <div class="db-card-body exam-result-grid">
                    <?php foreach ([
                        ['Subjects Covered', $examSummary['subjects'], 'books', 'primary'],
                        ['Result Records', $examSummary['records'], 'clipboard-data', 'info'],
                        ['Passed', $examSummary['passed'], 'circle-check', 'success'],
                        ['Failed', $examSummary['failed'], 'circle-x', 'danger'],
                        ['Absent or withheld', $examSummary['absent'] + $examSummary['withheld'], 'lock', 'warning'],
                        ['Pass Rate', ($examSummary['passed'] + $examSummary['failed']) > 0 ? number_format((float)$examSummary['pass_rate'], 1) . '%' : 'No grades', 'percentage', 'violet'],
                    ] as [$label, $value, $icon, $tone]): ?>
                        <article class="exam-result-stat is-<?= $e($tone) ?>">
                            <span class="exam-result-icon"><i class="ti ti-<?= $e($icon) ?>"></i></span>
                            <span><strong><?= is_int($value) ? number_format($value) : $e($value) ?></strong><small><?= $e($label) ?></small></span>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
    <?php endif; ?>

    <?php if (!$canViewStudents && !$canUseExamResults): ?>
        <section class="db-card exam-empty-state">
            <i class="ti ti-chart-dots"></i>
            <strong>No operational examination data is available.</strong>
            <span>Registration or examination reporting access is required to display this overview.</span>
        </section>
    <?php endif; ?>
</main>

<?php if (!$isAjax): ?>
</body>
</html>
<?php endif; ?>
