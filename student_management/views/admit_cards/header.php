<?php
/**
 * Admit Card Designer - Header Partial
 */
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
    <div>
        <h2 class="head-header d-flex align-items-center gap-2 gap-sm-3 mb-1">
            <i class="ti ti-id-badge-2 text-primary page-title-icon"></i>
            <span>Admit Card Designer</span>
        </h2>
        <p class="text-secondary small mb-0">Customize applicant admit card branding, colors, field labels, exam rules, and live print preview.</p>
    </div>
    <div class="admit-header-actions ms-md-auto">
        <button type="button" class="btn btn-outline-primary rounded-pill d-inline-flex d-xl-none align-items-center justify-content-center gap-2 shadow-sm" id="admitTopPreviewModalBtn" data-bs-toggle="modal" data-bs-target="#admitCardPreviewModal">
            <i class="ti ti-eye"></i> <span>Live Preview</span>
        </button>
        <button type="button" class="btn btn-primary rounded-pill d-inline-flex align-items-center justify-content-center gap-2 shadow-sm" id="btnPrintTestCard">
            <i class="ti ti-printer"></i> <span>Print Sample Card</span>
        </button>
    </div>
</div>
