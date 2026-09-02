<?php
/**
 * View Partial: Library Stock Audit Header (Milestone 5)
 */
require_once __DIR__ . '/../../layout/page_header.php';

ob_start();
?>
<div class="d-flex gap-2 justify-content-md-end flex-wrap align-items-center">
    <?php if ($active_session_id > 0): ?>
        <a href="library_audit.php" class="btn btn-outline-secondary rounded-pill px-3 py-2 text-nowrap shadow-sm">
            <i class="fas fa-arrow-left me-1.5"></i> All Audit Sessions
        </a>
    <?php endif; ?>
    <button type="button" class="btn-add-main sa-btn-primary" data-bs-toggle="modal" data-bs-target="#newAuditSessionModal">
        <i class="ti ti-plus"></i> New Audit Session
    </button>
</div>
<?php
$libraryAuditHeaderActions = ob_get_clean();

renderPageHeader([
    'icon' => 'ti ti-clipboard-check',
    'title' => 'Library Shelf Audits & Stock-Take',
    'subtitle' => 'Conduct physical inventory audits, track missing/surplus copies, and reconcile shelf stock levels safely.',
    'actions' => $libraryAuditHeaderActions,
]);
