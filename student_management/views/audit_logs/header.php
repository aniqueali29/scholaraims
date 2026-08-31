<?php
/**
 * View Partial: Audit Logs Header
 */
require_once __DIR__ . '/../layout/page_header.php';

ob_start();
?>
<button type="button" id="btnRefreshAudit" class="btn btn-primary rounded-pill px-3 px-md-4 text-nowrap shadow-sm" style="min-width: 120px;">
    <i class="fas fa-sync-alt me-2"></i>Refresh
</button>
<?php
$auditHeaderActions = ob_get_clean();

renderPageHeader([
    'icon' => 'fas fa-fingerprint',
    'title' => 'Audit Logs & Security Trails',
    'subtitle' => 'Track all administrative actions, staff events, and authentication activity across the institution',
    'actions' => $auditHeaderActions,
]);
