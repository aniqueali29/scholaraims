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
        <div class="details-body">
            <div id="admissionDuplicatePanel" class="admission-duplicate-panel is-hidden"></div>
            <div id="modalDataContent"><!-- Dynamic data injected here --></div>
            <div class="admission-review-history">
                <h6 class="admission-history-title"><i class="fas fa-clock-rotate-left"></i> Activity &amp; Internal Notes</h6>
                <div class="admission-note-compose">
                    <textarea id="admissionInternalNote" class="enroll-input" rows="2" maxlength="2000" placeholder="Add a private note for admissions staff..."></textarea>
                    <button type="button" class="btn-status-action border text-primary" data-admissions-action="add-internal-note">Add Note</button>
                </div>
                <div id="admissionActivityList" class="admission-activity-list"></div>
            </div>
        </div>
        <div class="details-footer">
            <input type="hidden" id="currentSubId">
            <div class="d-flex flex-wrap gap-3 w-100 justify-content-end align-items-center">
                <select id="admissionReviewer" class="enroll-input document-status-select" aria-label="Assigned reviewer">
                    <option value="0">Unassigned</option>
                    <?php foreach ($reviewers as $reviewer): ?>
                        <option value="<?php echo (int)$reviewer['id']; ?>"><?php echo htmlspecialchars($reviewer['name'], ENT_QUOTES, 'UTF-8'); ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="btn-status-action border text-primary" data-admissions-action="save-reviewer">Assign</button>
                <select id="documentStatus" class="enroll-input document-status-select" aria-label="Document verification status">
                    <option value="pending">Documents Pending</option>
                    <option value="complete">Documents Complete</option>
                    <option value="verified">Documents Verified</option>
                    <option value="failed">Verification Failed</option>
                </select>
                <button class="btn-status-action border text-primary" data-admissions-action="save-document-status">Save Documents</button>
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
                <button id="btnStartReview" class="btn-status-action border text-primary" data-admissions-action="start-review">Start Review</button>
                <button id="btnApprove" class="btn-status-action border text-success" data-admissions-action="approve-application">Approve Application</button>
                <button id="btnMarkDuplicate" class="btn-status-action reject" data-admissions-action="mark-duplicate">Mark Duplicate</button>
                <button id="btnRejectInit" class="btn-status-action reject" data-admissions-action="show-reject">Reject Application</button>
                <button id="btnConvert" class="btn-convert" data-admissions-action="open-enrollment">
                    <i class="fas fa-user-check"></i> Convert to Student
                </button>
            </div>
        </div>
    </div>
</div>
