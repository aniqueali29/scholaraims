<?php
/**
 * ScholarAIMS - Admission Application Details Modal Partial
 */
if (!defined('CSP_NONCE')) exit;
?>
<!-- Details Modal -->
<div id="detailsModal" class="details-overlay">
    <div class="details-modal">
        <div class="details-header">
            <div>
                <h5 class="fw-600 mb-0 admissions-modal-title">Application Details</h5>
                <p class="admissions-modal-subtitle">Reference: <span id="modalRefId" class="admissions-modal-ref"></span></p>
            </div>
            <button data-admissions-action="close-details" class="admissions-modal-close">&times;</button>
        </div>
        <div class="details-body" id="modalDataContent">
            <!-- Dynamic data injected here -->
        </div>
        <div class="details-footer">
            <input type="hidden" id="currentSubId">
            <div class="d-flex gap-3 w-100 justify-content-end align-items-center">
                <!-- Rejection Dropdown Block -->
                <div id="rejectActionBlock" class="reject-action-block">
                    <select id="rejectionReason" class="enroll-input rejection-reason-select">
                        <option value="">Select Rejection Reason...</option>
                        <option value="Did not meet academic requirements">Did not meet academic requirements</option>
                        <option value="Missing required documents">Missing required documents</option>
                        <option value="Program capacity reached">Program capacity reached</option>
                        <option value="Invalid or falsified information">Invalid or falsified information</option>
                        <option value="Duplicate application">Duplicate application</option>
                        <option value="Other">Other</option>
                    </select>
                    <button class="btn-status-action reject btn-reject-confirm" data-admissions-action="trigger-reject">Confirm</button>
                    <button class="btn-status-action border text-secondary btn-reject-cancel" data-admissions-action="cancel-reject">Cancel</button>
                </div>
                
                <!-- Main Action Buttons -->
                <button id="btnRejectInit" class="btn-status-action reject" data-admissions-action="show-reject">Reject Application</button>
                <button id="btnConvert" class="btn-convert" data-admissions-action="open-enrollment">
                    <i class="fas fa-user-check"></i> Convert to Student
                </button>
            </div>
        </div>
    </div>
</div>
