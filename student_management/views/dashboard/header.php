<?php
/**
 * Role-Aware Dashboard - Welcome Header Banner Partial
 */
$sessionName = htmlspecialchars($institution['active_session'] ?? $session_name ?? $institution['session_name'] ?? $institution['active_session_name'] ?? '');
$instName    = htmlspecialchars($institution['name'] ?? 'ScholarAIMS Digital Campus');
$dashView    = $capabilities['dashboard_view'] ?? 'institution_admin';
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
        'subtitle'  => 'Application intake, applicant verification and enrollment pipeline',
        'icon'      => 'fa-user-plus'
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

        <?php if (!empty($capabilities['is_admin'])): ?>
        <div class="dash-view-switcher mt-3">
            <button type="button" class="dash-view-pill <?= $dashView === 'institution_admin' ? 'active' : '' ?>" data-dashboard-view-switch="institution_admin">
                <i class="fas fa-shield-halved"></i> Executive
            </button>
            <button type="button" class="dash-view-pill <?= $dashView === 'faculty' ? 'active' : '' ?>" data-dashboard-view-switch="faculty">
                <i class="fas fa-chalkboard-teacher"></i> Faculty
            </button>
            <button type="button" class="dash-view-pill <?= $dashView === 'finance' ? 'active' : '' ?>" data-dashboard-view-switch="finance">
                <i class="fas fa-coins"></i> Finance
            </button>
            <button type="button" class="dash-view-pill <?= $dashView === 'admissions' ? 'active' : '' ?>" data-dashboard-view-switch="admissions">
                <i class="fas fa-user-plus"></i> Admissions
            </button>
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
                    <span><?= $isRegOpen ? 'Admissions Open' : 'Admissions Closed' ?></span>
                </span>

                <?php if (!empty($capabilities['can_admissions']) || !empty($capabilities['can_students']) || checkPermission('registration_records') || checkPermission('students')): ?>
                <button type="button" 
                        class="hero-action-btn" 
                        data-dashboard-module="student_admissions.php"
                        title="Open Student Admissions & Applications Workstation">
                    <i class="fas fa-user-plus"></i>
                    <span>New Admission</span>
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

            <?php else: ?>
                <span class="hero-status-pill status-active" title="Campus systems operating normally">
                    <span class="status-pulse-dot dot-active"></span>
                    <span>Campus Online</span>
                </span>

                <?php if (!empty($capabilities['can_students']) || !empty($capabilities['is_admin']) || checkPermission('students')): ?>
                <button type="button" 
                        class="hero-action-btn" 
                        data-dashboard-module="students.php"
                        title="Add and Manage Student Records">
                    <i class="fas fa-user-graduate"></i>
                    <span>Add Student</span>
                </button>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>
