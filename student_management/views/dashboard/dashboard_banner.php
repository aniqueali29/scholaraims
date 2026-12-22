<link rel="stylesheet" href="assets/css/executive.css?v=<?= filemtime(__DIR__ . '/../../assets/css/executive.css') ?>">
<header class="exec-home dashboard-banner">
    <div class="hero">
        <div class="line">
            <i class="far fa-calendar" aria-hidden="true"></i><?= date('l, j F Y') ?>
            <?php if ($dashView !== 'super_admin' && $sessionName !== ''): ?>
                <span>· <?= $sessionName ?></span>
            <?php endif; ?>
        </div>
        <h1><?= $heading ?></h1>
        <p class="dashboard-caption"><?= $caption ?></p>
    </div>
    <div class="between bar">
        <?php if (count($dashboardOptions) > 1): ?>
        <nav class="tabs" aria-label="Switch dashboard">
            <?php foreach ($dashboardOptions as $key => $option):
                $current = $key === $dashView ? 'aria-current="page"' : '';
                $label = htmlspecialchars($option['label']);
                $icon = match ($key) {
                    'super_admin' => 'layout-dashboard',
                    'faculty' => 'school',
                    'finance' => 'wallet',
                    'admissions' => 'user-plus',
                    'library' => 'books',
                    'examinations' => 'clipboard-check',
                    default => 'apps',
                };
                if ($dashView === 'examinations'):
                    $target = htmlspecialchars($option['module'] ?? 'dashboard_home.php?view=' . rawurlencode($key));
            ?>
                <a class="js-load-module" href="<?= $target ?>" data-module="<?= $target ?>" <?= $current ?>>
                    <i class="ti ti-<?= $icon ?>" aria-hidden="true"></i> <?= $label ?>
                </a>
            <?php else: ?>
                <button type="button" <?= !empty($option['module']) ? 'data-dashboard-module' : 'data-dashboard-view-switch' ?>="<?= htmlspecialchars($option['module'] ?? $key) ?>" <?= $current ?>>
                    <i class="ti ti-<?= $icon ?>" aria-hidden="true"></i> <?= $label ?>
                </button>
            <?php endif; endforeach; ?>
        </nav>
        <?php endif; ?>
        <?php if ($dashView !== 'examinations'): ?>
        <div class="line dashboard-actions">
            <?php if ($dashView === 'admissions'): ?>
                <span class="registration-status <?= $isRegOpen ? 'status-open' : 'status-closed' ?>" title="<?= $isRegOpen ? 'Online registration portal is currently accepting applications' : 'Registration campaign is currently inactive' ?>">
                    <span class="status-pulse-dot <?= $isRegOpen ? 'dot-open' : 'dot-closed' ?>"></span>
                    <span><?= $isRegOpen ? 'Online admissions open' : 'Online admissions closed' ?></span>
                </span>

                <?php if (empty($capabilities['can_students']) && !checkPermission('students') && checkPermission('registration_records')): ?>
                <button type="button"
                        class="primary"
                        data-dashboard-module="student_admissions.php"
                        title="Open online admission applications">
                    <i class="fas fa-globe"></i>
                    <span>Online Applications</span>
                </button>
                <?php endif; ?>

            <?php elseif ($dashView === 'finance'): ?>
                <?php if (!empty($capabilities['can_finance']) || checkPermission('finance') || checkPermission('fee_invoices')): ?>
                <button type="button"
                        class="primary"
                        data-dashboard-module="fees.php"
                        title="Collect Student Fees and Manage Invoices">
                    <i class="fas fa-money-bill-wave"></i>
                    <span>Collect Fee</span>
                </button>
                <?php endif; ?>

            <?php elseif ($dashView === 'faculty'): ?>
                <?php if (!empty($capabilities['can_quizzes']) || checkPermission('quizzes')): ?>
                <button type="button"
                        class="primary"
                        data-dashboard-module="create_quiz.php"
                        title="Create a New Quiz or Assessment">
                    <i class="fas fa-plus-circle"></i>
                    <span>Create Quiz</span>
                </button>
                <?php elseif (!empty($capabilities['can_homework']) || checkPermission('homework')): ?>
                <button type="button"
                        class="primary"
                        data-dashboard-module="homework.php"
                        title="Create Assignment">
                    <i class="fas fa-book-reader"></i>
                    <span>Create Assignment</span>
                </button>
                <?php endif; ?>

            <?php elseif ($dashView === 'library'): ?>
                <?php if (!empty($capabilities['can_library_transactions'])): ?>
                <button type="button"
                        class="primary"
                        data-dashboard-module="library_transactions.php"
                        title="Issue, return or renew a book">
                    <i class="fas fa-right-left"></i>
                    <span>Open Circulation</span>
                </button>
                <?php endif; ?>

            <?php elseif ($dashView === 'super_admin'): ?>
                <button type="button" class="primary" data-quick-scroll><i class="fas fa-bolt"></i> Quick actions</button>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</header>
