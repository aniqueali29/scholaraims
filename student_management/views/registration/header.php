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
    'icon' => 'fas fa-sliders-h',
    'title' => 'Registration Form Builder',
    'subtitle' => 'Customize online admission steps, interactive fields, and portal parameters',
    'actions' => $registrationHeaderActions,
]);
