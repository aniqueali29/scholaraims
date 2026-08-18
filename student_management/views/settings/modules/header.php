<?php
/**
 * ScholarAIMS - Module Management Header Partial
 */
if (!defined('CSP_NONCE') && !defined('MYSQLI_STORE_RESULT')) {
    // Basic protection against direct execution
}
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
    <div>
        <h2 class="fw-bold mb-1">
            <i class="ti ti-settings-automation text-primary me-2"></i>
            Module Management
        </h2>
        <p class="text-muted mb-0">Control which features are active across your entire institution.</p>
    </div>
    <div class="ms-md-auto">
        <button class="btn btn-primary rounded-pill px-4 py-2 text-nowrap shadow-sm d-flex align-items-center gap-2 btn-save-settings" data-module-action="save-settings">
            <i class="ti ti-device-floppy"></i> Save Changes
        </button>
    </div>
</div>
