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
        <button class="btn btn-outline-primary rounded-pill px-3 px-md-4 text-nowrap shadow-sm sa-btn-export" data-admissions-action="export-csv" style="min-width: 120px;">
            <i class="fas fa-file-csv me-2"></i>Export CSV
        </button>
        <button class="btn btn-primary rounded-pill px-3 px-md-4 text-nowrap shadow-sm sa-btn-primary" data-admissions-action="refresh" style="min-width: 120px;">
            <i class="fas fa-sync-alt me-2"></i>Refresh
        </button>
    </div>
</div>
