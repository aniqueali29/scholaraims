<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Student Management System - Dashboard | Students Portal</title>
  <meta name="description"
    content="Comprehensive student management portal for schools and institutions. Manage attendance, grades, fees, and more.">
  <base href="<?php echo htmlspecialchars(getAppBaseUrl() . 'student_management/'); ?>">
  <?php if (!empty($institution['id']) && !empty($_SESSION['user_id']) && empty($_SESSION['impersonation']) && empty($_SESSION['is_demo']) && ($_SESSION['role'] ?? 'student') !== 'student'):
      $workspaceKey = 'sa.workspace.' . (int)$institution['id'] . '.' . (int)$_SESSION['user_id']; ?>
    <link rel="stylesheet" href="assets/css/staff_workspace.css?v=<?= filemtime(__DIR__.'/../../assets/css/staff_workspace.css') ?>">
    <script defer nonce="<?= CSP_NONCE ?>" src="assets/js/staff_theme.js?v=<?= filemtime(__DIR__.'/../../assets/js/staff_theme.js') ?>"></script>
    <script nonce="<?= CSP_NONCE ?>">
      window.staffPreferences = <?= json_encode($workspacePreferences ?? null, JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>;
      try {
        const mode = window.staffPreferences?.theme?.value ?? localStorage.getItem('<?= $workspaceKey ?>.theme');
        if (mode === 'dark' || (mode === 'system' && matchMedia('(prefers-color-scheme: dark)').matches))
          document.documentElement.dataset.workspaceTheme = 'dark';
      } catch {}
    </script>
  <?php endif; ?>
  <meta name="keywords"
    content="student management system, school portal, Students Portal, education dashboard, attendance tracker, gradebook">
  <meta name="author" content="Students Portal">
  <meta name="csrf-token" content="<?php echo $_SESSION['csrf_token'] ?? ''; ?>">

  <!-- Dynamic Base URL -->
  <?php
  $portalUrl = getAbsoluteAppBaseUrl('student_management');
  $siteRoot = getAbsoluteAppBaseUrl();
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
  <!-- Bootstrap 5 & Vendor Frameworks -->
  <link rel="stylesheet" href="assets/vendors/bootstrap/css/bootstrap.min.css" />
  <link rel="stylesheet" href="assets/vendors/simplebar/simplebar.min.css" />
  <link rel="stylesheet" href="assets/vendors/select2/select2.min.css" />
  <!-- Tabler Icons -->
  <link rel="stylesheet" href="assets/vendors/tabler-icons/tabler-icons.min.css">
  <!-- Font Awesome -->
  <link rel="stylesheet" href="assets/vendors/font-awesome-6/css/all.min.css">
  <link rel="stylesheet" href="assets/css/student_owner_portal.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/app_shell.css?v=<?php echo getAssetVersion() . '_' . filemtime(__DIR__ . '/../../assets/css/app_shell.css'); ?>">
  <link rel="stylesheet" href="assets/css/academic_workspace.css?v=<?= filemtime(__DIR__ . '/../../assets/css/academic_workspace.css') ?>">
  <link rel="stylesheet" href="assets/css/workspace_fields.css?v=<?= filemtime(__DIR__ . '/../../assets/css/workspace_fields.css') ?>">
  <link rel="stylesheet" href="assets/css/app_page_loaders.css?v=<?php echo getAssetVersion() . '_' . (file_exists(__DIR__ . '/../../assets/css/app_page_loaders.css') ? filemtime(__DIR__ . '/../../assets/css/app_page_loaders.css') : '1'); ?>">
  <link rel="stylesheet" href="assets/css/ui_typography.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/ui_components.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/announcement_popup.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/impersonation.css?v=<?php echo getAssetVersion(); ?>">
  <!-- Local Driver.js & Guided Tour Stylesheets -->
  <link rel="stylesheet" href="assets/vendors/driverjs/driver.css?v=<?php echo getAssetVersion(); ?>">
  <link rel="stylesheet" href="assets/css/finance_tour.css?v=<?php echo getAssetVersion(); ?>">
</head>
