<?php
/**
 * Registration Form Builder - Header View Partial
 */
require_once __DIR__ . '/../layout/page_header.php';

ob_start();
?>
<a href="<?= htmlspecialchars($portalUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" class="btn-portal">
    <i class="fas fa-external-link-alt"></i> Preview portal
</a>
<?php
$registrationHeaderActions = ob_get_clean();

renderPageHeader([
    'title' => 'Admission form builder',
    'subtitle' => 'Arrange application steps, edit fields and manage the public portal.',
    'actions' => $registrationHeaderActions,
]);
