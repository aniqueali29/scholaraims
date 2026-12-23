<?php
/**
 * Global Attendance Kiosk Presentation Shell - Step 48 Refactored Partial
 * 
 * ScholarAIMS Enterprise Architecture
 * Preserves CSS links, CSRF meta tags, window.kioskSettings object, container layout,
 * and all partial inclusions (stats_header, scanner_panel, live_logs_table, settings_modal, scanner_modals) and kiosk.js import.
 */
?>
<link rel="stylesheet" href="assets/css/page_header.css?v=<?php echo file_exists('assets/css/page_header.css') ? filemtime('assets/css/page_header.css') : time(); ?>">
<link rel="stylesheet" href="assets/css/kiosk.css?v=<?php echo file_exists('assets/css/kiosk.css') ? filemtime('assets/css/kiosk.css') : time(); ?>">
<meta name="csrf-token" content="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">

<script nonce="<?= CSP_NONCE; ?>">
    window.kioskSettings = <?php echo json_encode($settings); ?>;
    window.kioskCanDeleteLogs = <?php echo !empty($canConfigureAttendance) ? 'true' : 'false'; ?>;
    window.kioskOfflineContext = <?php echo json_encode([
        'institutionId' => (int)$institution_id,
        'sessionId' => (int)$active_session_id,
        'selectedDate' => (string)$selected_date,
        'csrfToken' => (string)$csrf_token,
        'timeZone' => date_default_timezone_get(),
        'serverTime' => date(DATE_ATOM),
        'clockAnchorValid' => true,
        'canConfigure' => !empty($canConfigureAttendance),
        'attendanceClass' => implode(', ', (array)($settings['scanner_class_names'] ?? [])),
        'attendanceClasses' => (array)($settings['scanner_class_names'] ?? []),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>

<link rel="stylesheet" href="assets/css/attendance_workspace.css?v=<?= filemtime(__DIR__ . '/../../../assets/css/attendance_workspace.css') ?>">
<div class="sa-module-page att-workspace kiosk-page-wrap">
    <!-- Kiosk Header & KPI Stats Chips Partial -->
    <?php require __DIR__ . '/stats_header.php'; ?>

    <div class="row g-4">
        <!-- Live Scanner & Active Windows Panel -->
        <?php require __DIR__ . '/scanner_panel.php'; ?>

        <!-- Live Gate Entry Logs Table -->
        <?php require __DIR__ . '/live_logs_table.php'; ?>
    </div>
</div>

<!-- Configuration & Viewfinder Modals -->
<?php if (!empty($canConfigureAttendance)) require __DIR__ . '/settings_modal.php'; ?>
<?php require __DIR__ . '/scanner_modals.php'; ?>

<script src="assets/js/kiosk_offline.js?v=<?php echo file_exists('assets/js/kiosk_offline.js') ? filemtime('assets/js/kiosk_offline.js') : time(); ?>"></script>
<script src="assets/js/kiosk.js?v=<?php echo file_exists('assets/js/kiosk.js') ? filemtime('assets/js/kiosk.js') : time(); ?>"></script>
