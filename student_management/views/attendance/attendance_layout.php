<?php
/**
 * Attendance Management View Layout Shell - Step 45 Deconstruction
 * 
 * ScholarAIMS Enterprise Architecture
 * Preserves all DOM structure, partial inclusions, IDs, classes, filters, and JS contracts.
 */
?>
<link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
<link rel="stylesheet" href="assets/css/attendance.css?v=<?php echo file_exists('assets/css/attendance.css') ? filemtime('assets/css/attendance.css') : time(); ?>">
<meta name="csrf-token" content="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">

<link rel="stylesheet" href="assets/css/attendance_workspace.css?v=<?= filemtime(__DIR__ . '/../../assets/css/attendance_workspace.css') ?>">
<div class="sa-module-page att-workspace attendance-page-wrap">
    <!-- Header & Date Navigation Partial -->
    <?php require __DIR__ . '/subject/header_nav.php'; ?>

    <div class="row g-4">
        <!-- Main Content Area -->
        <div class="col-lg-8">
            <div class="glass-panel mb-4">
                <!-- Tabs Bar -->
                <ul class="nav nav-pills nav-fill mb-4" id="attendanceTabs" role="tablist">
                    <li class="nav-item">
                        <button class="nav-link <?php echo $active_tab === 'manual-mode' ? 'active' : ''; ?>" id="manual-tab" data-bs-toggle="pill" data-bs-target="#manual-mode" type="button" title="Manual Mode">
                            <i class="fas fa-clipboard-list me-1"></i> <span>Manual</span>
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link <?php echo $active_tab === 'individual-mode' ? 'active' : ''; ?>" id="individual-tab" data-bs-toggle="pill" data-bs-target="#individual-mode" type="button" title="Individual Mode">
                            <i class="fas fa-user me-1"></i> <span>Individual</span>
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link" id="qr-tab" data-bs-toggle="pill" data-bs-target="#qr-mode" type="button" title="Smart QR Mode">
                            <i class="fas fa-qrcode me-1"></i> <span>QR code</span>
                        </button>
                    </li>
                </ul>

                <div class="tab-content">
                    <!-- Manual Mode Register Partial -->
                    <?php require __DIR__ . '/subject/manual_mode.php'; ?>

                    <!-- Individual Search Mode Partial -->
                    <?php require __DIR__ . '/subject/individual_mode.php'; ?>

                    <!-- Smart QR Mode Session Partial -->
                    <?php require __DIR__ . '/subject/qr_mode.php'; ?>
                </div>
            </div>
        </div>

        <!-- Sidebar: Live KPI Summary Partial -->
        <div class="col-lg-4">
            <?php require __DIR__ . '/subject/summary_sidebar.php'; ?>
        </div>
    </div>
</div>

<!-- Modals Partial -->
<?php require __DIR__ . '/subject/modals.php'; ?>

<script src="assets/js/attendance.js?v=<?php echo file_exists('assets/js/attendance.js') ? filemtime('assets/js/attendance.js') : time(); ?>"></script>
