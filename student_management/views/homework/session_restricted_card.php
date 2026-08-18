<?php
/**
 * ScholarAIMS - Homework Review Session Restricted Card Partial
 */
?>
<div class="container-fluid pt-3">
    <div class="card border-0 shadow-sm rounded-3 bg-white">
        <div class="card-body p-4 d-flex flex-column flex-md-row align-items-start align-items-md-center gap-3 gap-md-4">
            <div class="flex-shrink-0 bg-primary-subtle text-primary rounded-3 d-flex align-items-center justify-content-center" style="width: 50px; height: 50px; color: #2563eb !important; background-color: #eff6ff !important;">
                <i class="ti ti-lock-off fs-5"></i>
            </div>
            <div class="flex-grow-1 w-100">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <h5 class="fw-bold mb-0">Academic Session Restricted</h5>
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2">Session Lock</span>
                </div>
                <p class="text-muted mb-0 small">This record belongs to a different academic session. Please switch your active session to the matching year to view or manage this content.</p>
            </div>
            <div class="d-flex w-100 w-md-auto gap-2 py-1 ms-md-auto">
                <button type="button" class="btn btn-light btn-sm fw-bold flex-grow-1 flex-md-grow-0 px-md-4 border js-load-homework">
                    <i class="fas fa-arrow-left me-1"></i> Back
                </button>
                <button type="button" class="btn btn-primary btn-sm fw-bold flex-grow-1 flex-md-grow-0 px-md-4 js-open-session-modal">
                    <i class="fas fa-calendar-alt me-1"></i> Switch Session
                </button>
            </div>
        </div>
    </div>
</div>
