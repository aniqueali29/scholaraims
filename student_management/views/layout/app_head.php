<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Student Management System - Dashboard | Students Portal</title>
  <meta name="description"
    content="Comprehensive student management portal for schools and institutions. Manage attendance, grades, fees, and more.">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/intl-tel-input/17.0.19/css/intlTelInput.css" />
  <base href="<?php echo htmlspecialchars(rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') . '/'); ?>">
  <meta name="keywords"
    content="student management system, school portal, Students Portal, education dashboard, attendance tracker, gradebook">
  <meta name="author" content="Students Portal">
  <meta name="csrf-token" content="<?php echo $_SESSION['csrf_token'] ?? ''; ?>">

  <!-- Dynamic Base URL -->
  <?php
  $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http";
  $host = $_SERVER['HTTP_HOST'];
  $scriptDir = dirname($_SERVER['SCRIPT_NAME']);
  $portalUrl = rtrim($protocol . "://" . $host . $scriptDir, '/\\');
  $siteRoot = rtrim($protocol . "://" . $host . dirname(dirname(dirname($_SERVER['SCRIPT_NAME']))), '/\\');
  ?>
  <link rel="canonical" href="<?php echo $portalUrl; ?>/index.php">

  <!-- Open Graph -->
  <meta property="og:type" content="website">
  <meta property="og:url" content="<?php echo $portalUrl; ?>/index.php">
  <meta property="og:title" content="Student Management System - Dashboard">
  <meta property="og:description"
    content="Comprehensive student management portal. Manage attendance, grades, and fees efficiently.">
  <meta property="og:image" content="<?php echo $siteRoot; ?>/assets/img/edu.png">

  <!-- Twitter -->
  <meta property="twitter:card" content="summary_large_image">
  <meta property="twitter:url" content="<?php echo $portalUrl; ?>/index.php">
  <meta property="twitter:title" content="Student Management Portal">
  <meta property="twitter:description" content="Comprehensive student management portal for schools and institutions.">
  <meta name="twitter:image" content="<?php echo $siteRoot; ?>/assets/img/edu.png">
  <?php include '../includes/favicons.php'; ?>
  <!-- Google Fonts: Plus Jakarta Sans -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,200..800;1,200..800&display=swap"
    rel="stylesheet">
  <!-- Bootstrap 5 & Vendor Frameworks -->
  <link rel="stylesheet" href="assets/vendors/bootstrap/css/bootstrap.min.css" />
  <link rel="stylesheet" href="assets/vendors/simplebar/simplebar.min.css" />
  <link rel="stylesheet" href="assets/vendors/select2/select2.min.css" />
  <!-- Tabler Icons -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@latest/tabler-icons.min.css">
  <!-- Chart.js -->
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <!-- jsPDF & AutoTable -->
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.23/jspdf.plugin.autotable.min.js"></script>
  <!-- Font Awesome -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
  <!-- QR/Barcode Scanner Library -->
  <script src="https://cdn.jsdelivr.net/npm/html5-qrcode/html5-qrcode.min.js"></script>
  <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/students.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/student_admissions.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/institution_profile.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/staff_management.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/fees.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/fee_invoices.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/fee_reports.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/timetables.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/subjects.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/classes.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/attendance.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/kiosk.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/homework.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/online_classes.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/quiz.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/attendance_records.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/library.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/staff_library.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/system_backups.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/registration_builder.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/id_card_builder.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/admit_card_builder.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/qr_generator.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/performance.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/departments.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/announcements.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/sms_debug.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/sms_report.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/license_status.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/audit_logs.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/staff_profile.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/dashboard_home.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/student_performance_view.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion(); ?>">
</head>