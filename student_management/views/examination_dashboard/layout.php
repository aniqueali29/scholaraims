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

$registrationCards = [
    ['all', 'Total Students', 'users', 'primary', $registrationTotal, 'Active students in this session'],
    ['not_issued', 'Form Not Issued', 'file-off', 'danger', $registrationSummary['not_issued'], 'Registration form still pending'],
    ['awaiting_return', 'Awaiting Return', 'clock-hour-4', 'warning', $registrationSummary['awaiting_return'], 'Issued but not returned'],
    ['received', 'REG Received', 'circle-check', 'info', $registrationSummary['received'], 'Returned by the student'],
    ['sent', 'Sent to SBTE', 'send', 'success', $registrationSummary['sent'], 'Submitted to the board'],
    ['overdue', 'Overdue Returns', 'alert-triangle', 'danger', $registrationSummary['overdue'], 'Requires follow-up'],
];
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
            <span class="welcome-role-badge exam-role-badge">
                <i class="ti ti-certificate"></i>
                Registration &amp; Examinations
            </span>
            <h1 class="welcome-title">Welcome back, <?= $e($_SESSION['name'] ?? 'Examination Team') ?>!</h1>
            <p class="welcome-subtitle">Registration progress, pending work and examination results in one operational view.</p>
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
        <section class="admission-dashboard-toolbar exam-dashboard-toolbar" aria-label="Examination quick actions">
            <div>
                <span class="admission-toolbar-label">Operational overview</span>
                <strong><?= $e($sessionName) ?></strong>
            </div>
            <div class="admission-quick-actions">
                <?php foreach ($examinationTools as $tool): ?>
                    <a class="admission-quick-action is-<?= $e($tool['tone']) ?> js-load-module"
                       href="<?= $e($tool['module']) ?>"
                       data-module="<?= $e($tool['module']) ?>">
                        <i class="<?= $e($tool['icon']) ?>"></i><?= $e($tool['label']) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($canViewStudents): ?>
        <section class="admission-kpi-grid exam-kpi-grid" aria-label="Registration summary">
            <?php foreach ($registrationCards as [$status, $label, $icon, $tone, $value, $sub]):
                $target = $status === 'overdue'
                    ? 'sbte_registration_reports.php?registration_status=overdue&session_id=' . $activeSessionId
                    : 'students.php?context=examination&sbte_status=' . $status . $sessionQuery;
            ?>
                <a class="db-card admission-kpi-card admission-kpi-<?= $e($tone) ?> js-load-module"
                   href="<?= $e($target) ?>"
                   data-module="<?= $e($target) ?>">
                    <span class="admission-kpi-copy">
                        <span class="kpi-label"><?= $e($label) ?></span>
                        <strong class="admission-kpi-value"><?= number_format((int)$value) ?></strong>
                        <span class="admission-kpi-sub"><?= $e($sub) ?></span>
                    </span>
                    <span class="admission-kpi-icon"><i class="ti ti-<?= $e($icon) ?>"></i></span>
                </a>
            <?php endforeach; ?>
        </section>

        <div class="admission-dashboard-primary exam-dashboard-primary">
            <section class="db-card admissions-pipeline-card">
                <div class="db-card-header">
                    <div>
                        <div class="db-card-title"><i class="ti ti-route me-2 text-primary"></i>Registration Workflow</div>
                        <p class="admission-card-note">One current registration position per active student.</p>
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
                        <div class="adm-pipeline-grid exam-pipeline-grid">
                            <?php foreach ($registrationStages as [$key, $label, $icon, $tone]):
                                $count = (int)$registrationSummary[$key];
                                $percent = round(($count / $registrationTotal) * 100, 1);
                                $target = 'students.php?context=examination&sbte_status=' . $key . $sessionQuery;
                            ?>
                                <a class="adm-pipe-item exam-pipe-<?= $e($tone) ?> js-load-module"
                                   href="<?= $e($target) ?>"
                                   data-module="<?= $e($target) ?>">
                                    <span class="adm-pipe-icon-wrap"><i class="ti ti-<?= $e($icon) ?>"></i></span>
                                    <span class="adm-pipe-count"><?= number_format($count) ?></span>
                                    <span class="adm-pipe-label"><?= $e($label) ?></span>
                                    <progress value="<?= $percent ?>" max="100" aria-label="<?= $e($label) ?>"><?= $percent ?>%</progress>
                                    <span class="adm-pipe-pct"><?= number_format($percent, 1) ?>% of students</span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <section class="db-card exam-priority-card">
                <div class="db-card-header">
                    <div>
                        <div class="db-card-title"><i class="ti ti-alert-circle me-2 text-warning"></i>Priority Overview</div>
                        <p class="admission-card-note">Items that need staff attention.</p>
                    </div>
                </div>
                <div class="db-card-body exam-priority-list">
                    <?php foreach ([
                        ['Overdue form returns', $registrationSummary['overdue'], 'alert-triangle', 'danger'],
                        ['Results not entered', $examSummary['not_entered'], 'edit-off', 'warning'],
                        ['Withheld results', $examSummary['withheld'], 'lock', 'slate'],
                        ['Absent results', $examSummary['absent'], 'user-x', 'info'],
                    ] as [$label, $value, $icon, $tone]): ?>
                        <div class="exam-priority-row is-<?= $e($tone) ?>">
                            <span><i class="ti ti-<?= $e($icon) ?>"></i><?= $e($label) ?></span>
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
                        <div class="db-card-title"><i class="ti ti-report-analytics me-2 text-primary"></i>Examination Result Activity</div>
                        <p class="admission-card-note">Result entry and evaluation health for the active session.</p>
                    </div>
                    <a class="db-card-badge js-load-module" href="exam_results.php" data-module="exam_results.php">Open Results <i class="ti ti-arrow-right"></i></a>
                </div>
                <div class="db-card-body exam-result-grid">
                    <?php foreach ([
                        ['Subjects Covered', $examSummary['subjects'], 'books', 'primary'],
                        ['Result Records', $examSummary['records'], 'clipboard-data', 'info'],
                        ['Passed', $examSummary['passed'], 'circle-check', 'success'],
                        ['Failed', $examSummary['failed'], 'circle-x', 'danger'],
                        ['Not Entered', $examSummary['not_entered'], 'edit-off', 'warning'],
                        ['Pass Rate', number_format((float)$examSummary['pass_rate'], 1) . '%', 'percentage', 'violet'],
                    ] as [$label, $value, $icon, $tone]): ?>
                        <article class="exam-result-stat is-<?= $e($tone) ?>">
                            <span class="exam-result-icon"><i class="ti ti-<?= $e($icon) ?>"></i></span>
                            <span><strong><?= $e($value) ?></strong><small><?= $e($label) ?></small></span>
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
