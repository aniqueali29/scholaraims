<?php
/**
 * ScholarAIMS - Admissions Page Header Partial
 */
if (!defined('CSP_NONCE')) exit;
require_once __DIR__ . '/../layout/page_header.php';

ob_start();
?>
<div class="d-flex flex-wrap flex-md-nowrap gap-2 align-items-center">
    <div class="dropdown">
        <button class="btn btn-outline-primary rounded-pill px-3 px-md-4 dropdown-toggle text-nowrap shadow-sm sa-btn-export" type="button" data-bs-toggle="dropdown" style="min-width: 120px;">
            <i class="fas fa-file-export me-2"></i>Export
        </button>
        <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg rounded-4 mt-2 sa-export-menu" style="min-width: 220px;">
            <li><button type="button" class="dropdown-item py-2" data-admissions-action="export" data-format="pdf">
                <i class="fas fa-file-pdf me-2 text-danger"></i>Raw Records (PDF)
            </button></li>
            <li><hr class="dropdown-divider"></li>
            <li><button type="button" class="dropdown-item py-2" data-admissions-action="export" data-format="csv">
                <i class="fas fa-file-csv me-2 text-success"></i>Raw Records (CSV)
            </button></li>
        </ul>
    </div>
    <button class="btn btn-primary rounded-pill px-3 px-md-4 text-nowrap shadow-sm sa-btn-primary" data-admissions-action="refresh" style="min-width: 120px;">
        <i class="fas fa-sync-alt me-2"></i>Refresh
    </button>
</div>
<?php
$admissionsHeaderActions = ob_get_clean();

renderPageHeader([
    'icon' => 'ti ti-user-plus',
    'title' => 'Student Admissions',
    'subtitle' => 'Reviewing applications from the online registration portal',
    'breadcrumb' => [
        ['label' => 'Dashboard', 'html' => '<a href="dashboard_home.php" class="text-decoration-none text-muted">Dashboard</a>'],
        ['label' => 'Online Admissions', 'html' => '<span class="text-muted">Online Admissions</span>'],
        ['label' => 'Admission Records']
    ],
    'actions' => $admissionsHeaderActions,
]);
