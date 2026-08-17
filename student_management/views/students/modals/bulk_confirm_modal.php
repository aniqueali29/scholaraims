<?php
/**
 * Student Generic Bulk Action Confirmation Modal View Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
?>
<!-- Bulk Confirmation Modal -->
<div class="modal fade" id="bulkConfirmModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-pro">
        <div class="modal-content">
            <div class="modal-header" id="bulkModalHeader">
                <h5 class="modal-title" id="bulkModalTitle">Bulk Action</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="bulkModalBody">
                <!-- Dynamic Content -->
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="btnConfirmAction" class="btn btn-danger rounded-pill px-4">
                    <i class="fas fa-radiation me-2"></i>Yes, RESET & EXPORT
                </button>
            </div>
        </div>
    </div>
</div>
