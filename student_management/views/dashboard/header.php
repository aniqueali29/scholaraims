<?php
/**
 * Role-Aware Dashboard - Welcome Header Banner Partial
 */
$sessionName = htmlspecialchars($institution['active_session'] ?? $session_name ?? $institution['session_name'] ?? $institution['active_session_name'] ?? '');
$instName    = htmlspecialchars($institution['name'] ?? 'ScholarAIMS Digital Campus');
$dashView    = $capabilities['dashboard_view'] ?? 'super_admin';
$isRegOpen   = !empty($is_registration_open);

$viewMeta = match($dashView) {
    'faculty' => [
        'badge'     => 'Faculty Workstation',
        'badge_cls' => 'badge-faculty',
        'title'     => 'Welcome back, ' . htmlspecialchars($_SESSION['name'] ?? 'Faculty Member') . '!',
        'subtitle'  => 'Your classes, grading, quizzes and academic workload',
        'icon'      => 'fa-chalkboard-teacher'
    ],
    'finance' => [
        'badge'     => 'Finance & Accounts',
        'badge_cls' => 'badge-finance',
        'title'     => 'Welcome back, ' . htmlspecialchars($_SESSION['name'] ?? 'Accountant') . '!',
        'subtitle'  => 'Collections, receivables, fee recovery and institution payroll',
        'icon'      => 'fa-coins'
    ],
    'admissions' => [
        'badge'     => 'Admissions & Registration',
        'badge_cls' => 'badge-admissions',
        'title'     => 'Welcome back, ' . htmlspecialchars($_SESSION['name'] ?? 'Admissions Officer') . '!',
        'subtitle'  => 'Seat reservations, fee readiness, admission completion and confirmation',
        'icon'      => 'fa-user-plus'
    ],
    'library' => [
        'badge'     => 'Library Operations',
        'badge_cls' => 'badge-library',
        'title'     => 'Welcome back, ' . htmlspecialchars($_SESSION['name'] ?? 'Librarian') . '!',
        'subtitle'  => 'Circulation, inventory health, reservations and overdue follow-up',
        'icon'      => 'fa-book-open'
    ],
    default => [
        'badge'     => 'Institution Executive',
        'badge_cls' => 'badge-executive',
        'title'     => 'Welcome back, ' . htmlspecialchars($_SESSION['name'] ?? 'Admin') . '!',
        'subtitle'  => 'Operational overview for ' . $instName,
        'icon'      => 'fa-shield-halved'
    ],
};
?>
<div class="welcome-banner">
    <div class="welcome-pattern"></div>
    <div class="welcome-text">
        <div class="d-flex align-items-center gap-2 mb-2">
            <span class="welcome-role-badge <?= $viewMeta['badge_cls'] ?>">
                <i class="fas <?= $viewMeta['icon'] ?>"></i>
                <span><?= $viewMeta['badge'] ?></span>
            </span>
        </div>
        <h1 class="welcome-title text-white"><?= $viewMeta['title'] ?></h1>
        <p class="welcome-subtitle text-white-50 mb-0"><?= $viewMeta['subtitle'] ?></p>

        <?php 
        $allowedViews = $capabilities['allowed_views'] ?? [];
        $dashboardOptions = array_merge($allowedViews, $capabilities['dashboard_links'] ?? []);
        if (count($dashboardOptions) > 1):
        ?>
        <div class="dash-view-switcher mt-3">
            <?php foreach ($dashboardOptions as $vKey => $vMeta): ?>
            <button type="button" 
                    class="dash-view-pill <?= $dashView === $vKey ? 'active' : '' ?>"
                    <?php if (!empty($vMeta['module'])): ?>
                    data-dashboard-module="<?= htmlspecialchars($vMeta['module']) ?>"
                    <?php else: ?>
                    data-dashboard-view-switch="<?= htmlspecialchars($vKey) ?>"
                    <?php endif; ?>>
                <i class="fas <?= htmlspecialchars($vMeta['icon']) ?>"></i> <?= htmlspecialchars($vMeta['label']) ?>
            </button>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
    <div class="welcome-actions-wrap">
        <div class="welcome-meta-row">
            <?php if (!empty($sessionName)): ?>
            <div class="date-pill hero-session-pill">
                <i class="fas fa-graduation-cap"></i>
                <span><?= $sessionName ?></span>
            </div>
            <?php endif; ?>
            <div class="date-pill">
                <i class="far fa-calendar-alt"></i>
                <span><?= date('M j, Y') ?></span>
            </div>
        </div>

        <!-- Workstation Operational Quick Action & Status Row -->
        <div class="welcome-action-row">
            <?php if ($dashView === 'admissions'): ?>
                <span class="hero-status-pill <?= $isRegOpen ? 'status-open' : 'status-closed' ?>" title="<?= $isRegOpen ? 'Online registration portal is currently accepting applications' : 'Registration campaign is currently inactive' ?>">
                    <span class="status-pulse-dot <?= $isRegOpen ? 'dot-open' : 'dot-closed' ?>"></span>
                    <span><?= $isRegOpen ? 'Online Portal Open' : 'Online Portal Closed' ?></span>
                </span>

                <?php if (!empty($capabilities['can_students']) || checkPermission('students')): ?>
                <button type="button" 
                        class="hero-action-btn" 
                        data-dashboard-module="students.php?context=admission&status=all"
                        title="Open the operational admission queue">
                    <i class="fas fa-list-check"></i>
                    <span>Admission Queue</span>
                </button>
                <?php elseif (!empty($capabilities['can_admissions']) || checkPermission('registration_records')): ?>
                <button type="button"
                        class="hero-action-btn"
                        data-dashboard-module="student_admissions.php"
                        title="Open online admission applications">
                    <i class="fas fa-globe"></i>
                    <span>Online Applications</span>
                </button>
                <?php endif; ?>

            <?php elseif ($dashView === 'finance'): ?>
                <span class="hero-status-pill status-active" title="Fee collection & billing cycle active">
                    <span class="status-pulse-dot dot-active"></span>
                    <span>Billing Active</span>
                </span>

                <?php if (!empty($capabilities['can_finance']) || checkPermission('finance') || checkPermission('fee_invoices')): ?>
                <button type="button" 
                        class="hero-action-btn" 
                        data-dashboard-module="fees.php"
                        title="Collect Student Fees and Manage Invoices">
                    <i class="fas fa-money-bill-wave"></i>
                    <span>Collect Fee</span>
                </button>
                <?php endif; ?>

            <?php elseif ($dashView === 'faculty'): ?>
                <span class="hero-status-pill status-active" title="Academic term is active">
                    <span class="status-pulse-dot dot-active"></span>
                    <span>Term Active</span>
                </span>

                <?php if (!empty($capabilities['can_quizzes']) || checkPermission('quizzes')): ?>
                <button type="button" 
                        class="hero-action-btn" 
                        data-dashboard-module="create_quiz.php"
                        title="Create a New Quiz or Assessment">
                    <i class="fas fa-plus-circle"></i>
                    <span>Create Quiz</span>
                </button>
                <?php elseif (!empty($capabilities['can_homework']) || checkPermission('homework')): ?>
                <button type="button" 
                        class="hero-action-btn" 
                        data-dashboard-module="homework.php"
                        title="Create and Assign Homework">
                    <i class="fas fa-book-reader"></i>
                    <span>Assign Homework</span>
                </button>
                <?php endif; ?>

            <?php elseif ($dashView === 'library'): ?>
                <span class="hero-status-pill status-active" title="Library circulation services are available">
                    <span class="status-pulse-dot dot-active"></span>
                    <span>Library Desk Active</span>
                </span>

                <?php if (!empty($capabilities['can_library_transactions'])): ?>
                <button type="button"
                        class="hero-action-btn"
                        data-dashboard-module="library_transactions.php"
                        title="Issue, return or renew a book">
                    <i class="fas fa-right-left"></i>
                    <span>Open Circulation</span>
                </button>
                <?php endif; ?>

            <?php else: ?>
                <span class="hero-status-pill status-active" title="Campus systems operating normally">
                    <span class="status-pulse-dot dot-active"></span>
                    <span>Campus Online</span>
                </span>

                <?php if (!empty($capabilities['can_students']) || !empty($capabilities['is_admin']) || checkPermission('students')): ?>
                <button type="button" 
                        class="hero-action-btn" 
                        data-dashboard-module="admission_form_vouchers.php"
                        title="Open Admission Intake">
                    <i class="fas fa-file-invoice"></i>
                    <span>Admissions</span>
                </button>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>
