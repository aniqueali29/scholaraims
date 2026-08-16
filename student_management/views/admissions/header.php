<?php
/**
 * ScholarAIMS - Admissions Page Header Partial
 */
if (!defined('CSP_NONCE')) exit;
?>
<!-- Header Area -->
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
    <div>
        <h2 class="head-header d-flex align-items-center gap-3 mb-0">
            <i class="fas fa-user-plus text-primary admissions-header-icon"></i>
            <span>Student Admissions</span>
        </h2>
        <div class="d-flex align-items-center gap-2 mt-1 admissions-header-subtitle">
            <i class="fas fa-info-circle"></i>
            <span>Reviewing applications from the online registration portal</span>
        </div>
    </div>
    <div class="d-flex gap-3">
        <button class="btn-add-main btn-export-csv" data-admissions-action="export-csv">
            <i class="fas fa-file-csv"></i>Export CSV
        </button>
        <button class="btn-add-main" data-admissions-action="refresh">
            <i class="fas fa-sync-alt"></i>Refresh List
        </button>
    </div>
</div>
