<?php
/**
 * ScholarAIMS - Admissions Page Header Partial
 */
if (!defined('CSP_NONCE')) exit;
?>
<!-- Header Area -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
    <div>
        <h2 class="head-header d-flex align-items-center gap-3 mb-1 text-nowrap">
<?php
/**
 * ScholarAIMS - Admissions Page Header Partial
 */
if (!defined('CSP_NONCE')) exit;
?>
<!-- Header Area -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
    <div>
        <h2 class="head-header d-flex align-items-center gap-3 mb-1 text-nowrap">
            <i class="fas fa-user-plus text-primary page-title-icon"></i>
            Student Admissions
        </h2>
        <p class="text-secondary mb-0"><i class="fas fa-info-circle me-1"></i> Reviewing applications from the online registration portal</p>
    </div>
    <div class="d-flex flex-wrap flex-md-nowrap gap-2 w-100 w-md-auto align-items-center justify-content-md-end ms-md-auto">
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
</div>
