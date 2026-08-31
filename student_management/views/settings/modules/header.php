<?php
/**
 * ScholarAIMS - Module Management Header Partial
 */
if (!defined('CSP_NONCE') && !defined('MYSQLI_STORE_RESULT')) {
    // Basic protection against direct execution
}
require_once __DIR__ . '/../../layout/page_header.php';

ob_start();
?>
<button class="btn btn-primary rounded-pill px-4 py-2 text-nowrap shadow-sm d-flex align-items-center gap-2 btn-save-settings" data-module-action="save-settings">
    <i class="ti ti-device-floppy"></i> Save Changes
</button>
<?php
$moduleHeaderActions = ob_get_clean();

renderPageHeader([
    'icon' => 'ti ti-settings-automation',
    'title' => 'Module Management',
    'subtitle' => 'Control which features are active across your entire institution.',
    'actions' => $moduleHeaderActions,
]);
