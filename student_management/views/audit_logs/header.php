<?php
/**
 * View Partial: Audit Logs Header
 */
require_once __DIR__ . '/../layout/page_header.php';

ob_start();
?>
<div class="audit-header-actions">
    <div class="audit-header-buttons">
        <?php if (checkPermission('audit_export')): ?>
        <div class="dropdown">
            <button type="button" id="btnExportAudit" class="btn btn-outline-primary rounded-pill px-3 px-md-4 text-nowrap shadow-sm dropdown-toggle sa-btn-export" data-bs-toggle="dropdown" aria-expanded="false" style="min-width: 120px;">
                <i class="fas fa-file-export" aria-hidden="true"></i><span class="audit-header-action-label">Export</span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg rounded-4 mt-2 sa-export-menu" style="min-width: 220px;">
                <li>
                    <button type="button" class="dropdown-item py-2 audit-export-option" data-doc-type="pdf">
                        <i class="fas fa-file-pdf me-2 text-danger" aria-hidden="true"></i>Export with PDF
                    </button>
                </li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <button type="button" class="dropdown-item py-2 audit-export-option" data-doc-type="csv">
                        <i class="fas fa-file-csv me-2 text-success" aria-hidden="true"></i>Export with CSV
                    </button>
                </li>
            </ul>
        </div>
        <?php endif; ?>
        <button type="button" id="btnRefreshAudit" class="btn btn-primary rounded-pill px-3 px-md-4 text-nowrap shadow-sm" style="min-width: 120px;">
            <i class="fas fa-sync-alt"></i><span class="audit-header-action-label">Refresh</span>
        </button>
    </div>
    <span class="audit-refresh-status" aria-live="polite">
        <i class="far fa-clock" aria-hidden="true"></i>
        Last refreshed <?= htmlspecialchars(date('h:i A')) ?> <?= htmlspecialchars(date('T')) ?>
    </span>
</div>
<?php
$auditHeaderActions = ob_get_clean();

renderPageHeader([
    'icon' => 'fas fa-fingerprint',
    'title' => 'Audit & Security',
    'subtitle' => 'Review administrative, staff, student, and login activity',
    'actions' => $auditHeaderActions,
]);
