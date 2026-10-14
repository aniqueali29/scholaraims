<?php
/**
 * Registration Form Builder - Header View Partial
 */
require_once __DIR__ . '/../layout/page_header.php';

ob_start();
?>
<a href="../registration-portal/" target="_blank" class="btn-portal">
    <i class="fas fa-external-link-alt"></i> View Public Portal
</a>
<?php
$registrationHeaderActions = ob_get_clean();

renderPageHeader([
    'icon' => 'ti ti-forms',
    'title' => 'Admission Form Builder',
    'subtitle' => 'Customize online admission steps, interactive fields, and portal parameters',
    'breadcrumb' => [
        ['label' => 'Dashboard', 'html' => '<a href="dashboard_home.php" class="text-decoration-none text-muted">Dashboard</a>'],
        ['label' => 'Online Admissions', 'html' => '<span class="text-muted">Online Admissions</span>'],
        ['label' => 'Admission Form Builder']
    ],
    'actions' => $registrationHeaderActions,
]);
