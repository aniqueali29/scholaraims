<?php
/**
 * ScholarAIMS - Student Credentials & Security Policy Layout
 * Master View Layout for Modular Student Credentials & Password Engine
 */
defined('APP_SECURE') or define('APP_SECURE', true);
require_once __DIR__ . '/../layout/page_header.php';

if (empty($csrf_token)) {
    $csrf_token = $_SESSION['csrf_token'] ?? '';
}
?>

<link rel="stylesheet" href="assets/css/page_header.css?v=<?= file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
<link rel="stylesheet" href="assets/css/student_credentials.css?v=<?= file_exists('student_management/assets/css/student_credentials.css') ? filemtime('student_management/assets/css/student_credentials.css') : time(); ?>">

<div class="sc-container" id="studentCredentialsRoot">
    <!-- Canonical ScholarAIMS Page Header -->
    <?php
    renderPageHeader([
        'icon' => 'ti ti-key',
        'title' => 'Student Credentials & Security Policy',
        'subtitle' => 'Configure student password generation structures, login identifiers, and batch credential distribution.',
        'breadcrumb' => [
            ['label' => 'Dashboard', 'html' => '<a href="dashboard_home.php" class="text-decoration-none text-muted">Dashboard</a>'],
            ['label' => 'Settings', 'html' => '<span class="text-muted">Settings</span>'],
            ['label' => 'Student Credentials']
        ]
    ]);
    ?>

    <!-- CSRF Token for AJAX requests -->
    <input type="hidden" id="scCsrfToken" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">

    <?php
    $activeTab = $_GET['tab'] ?? 'batch';
    if (!in_array($activeTab, ['policy', 'security', 'batch', 'lookup'], true)) {
        $activeTab = 'batch';
    }
    ?>

    <!-- Modern Segmented Tabs Navigation -->
    <div class="sc-nav-wrapper">
        <ul class="nav sc-nav-pills payroll-tabbar finance-tabbar sa-pill-tabbar" id="scTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link <?= $activeTab === 'batch' ? 'active' : ''; ?>" id="batch-tab" data-bs-toggle="pill" data-toggle="pill" data-bs-target="#batch-pane" data-target="#batch-pane" type="button" role="tab" aria-controls="batch-pane" aria-selected="<?= $activeTab === 'batch' ? 'true' : 'false'; ?>">
                    <i class="ti ti-users-group"></i>
                    <span>Batch Reset &amp; Printable Slips</span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?= $activeTab === 'security' ? 'active' : ''; ?>" id="security-tab" data-bs-toggle="pill" data-toggle="pill" data-bs-target="#security-pane" data-target="#security-pane" type="button" role="tab" aria-controls="security-pane" aria-selected="<?= $activeTab === 'security' ? 'true' : 'false'; ?>">
                    <i class="ti ti-shield-lock"></i>
                    <span>Portal Login &amp; Security Rules</span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?= $activeTab === 'policy' ? 'active' : ''; ?>" id="policy-tab" data-bs-toggle="pill" data-toggle="pill" data-bs-target="#policy-pane" data-target="#policy-pane" type="button" role="tab" aria-controls="policy-pane" aria-selected="<?= $activeTab === 'policy' ? 'true' : 'false'; ?>">
                    <i class="ti ti-wand"></i>
                    <span>Password &amp; Username Structure</span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?= $activeTab === 'lookup' ? 'active' : ''; ?>" id="lookup-tab" data-bs-toggle="pill" data-toggle="pill" data-bs-target="#lookup-pane" data-target="#lookup-pane" type="button" role="tab" aria-controls="lookup-pane" aria-selected="<?= $activeTab === 'lookup' ? 'true' : 'false'; ?>">
                    <i class="ti ti-search"></i>
                    <span>Student Lookup &amp; Fast Reset</span>
                </button>
            </li>
        </ul>
    </div>

    <!-- Tab Contents -->
    <div class="tab-content" id="scTabContent">
        <!-- Tab 1: Batch Operations & Printable Slips -->
        <div class="tab-pane fade <?= $activeTab === 'batch' ? 'show active' : ''; ?>" id="batch-pane" role="tabpanel" aria-labelledby="batch-tab">
            <?php require __DIR__ . '/student_credentials/tab_batch.php'; ?>
        </div>

        <!-- Tab 2: Portal Login & Security Rules -->
        <div class="tab-pane fade <?= $activeTab === 'security' ? 'show active' : ''; ?>" id="security-pane" role="tabpanel" aria-labelledby="security-tab">
            <?php require __DIR__ . '/student_credentials/tab_security.php'; ?>
        </div>

        <!-- Tab 3: Password & Username Structure -->
        <div class="tab-pane fade <?= $activeTab === 'policy' ? 'show active' : ''; ?>" id="policy-pane" role="tabpanel" aria-labelledby="policy-tab">
            <?php require __DIR__ . '/student_credentials/tab_policy.php'; ?>
        </div>

        <!-- Tab 4: Student Lookup & Fast Reset -->
        <div class="tab-pane fade <?= $activeTab === 'lookup' ? 'show active' : ''; ?>" id="lookup-pane" role="tabpanel" aria-labelledby="lookup-tab">
            <?php require __DIR__ . '/student_credentials/tab_lookup.php'; ?>
        </div>
    </div>
</div>

<script src="assets/js/student_credentials.js?v=<?= file_exists('student_management/assets/js/student_credentials.js') ? filemtime('student_management/assets/js/student_credentials.js') : time(); ?>"></script>
<script nonce="<?= CSP_NONCE; ?>">
if (typeof window.initStudentCredentials === 'function') {
    window.initStudentCredentials();
}
</script>
