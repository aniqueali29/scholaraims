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

            <!-- Program Seat Quota Banner -->
            <div id="modalQuotaBanner" class="alert alert-info py-2 px-3 my-3 d-flex align-items-center justify-content-between is-hidden">
                <div class="d-flex align-items-center gap-2">
                    <i class="fas fa-chart-pie text-primary fs-5"></i>
                    <div>
                        <div class="fw-bold text-dark" id="modalQuotaProgramName">Program</div>
                        <div class="small text-muted" id="modalQuotaStatus">Capacity: 0 | Enrolled: 0 | Reserved: 0</div>
                    </div>
                </div>
                <span class="badge bg-white text-dark border px-2 py-1 fw-bold" id="modalQuotaAvailableBadge">0 Seats Open</span>
            </div>

            <!-- Document Inspection & Verification Drawer -->
            <div id="modalDocumentsPanel" class="admission-documents-panel mb-3 is-hidden">
                <div class="d-flex align-items-center justify-content-between mb-2 pb-1 border-bottom">
                    <h6 class="mb-0 fw-bold text-dark"><i class="fas fa-file-invoice text-primary me-2"></i>Uploaded Applicant Documents</h6>
                    <span class="badge bg-light text-dark border" id="modalDocumentsCount">0 Files</span>
                </div>
                <div id="modalDocumentsList" class="row g-2"></div>
            </div>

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
            <div class="admission-footer-workflow">
                <div class="admission-footer-controls">
                    <div class="admission-footer-field">
                        <label for="admissionReviewer"><i class="fas fa-user-shield"></i> Assigned reviewer</label>
                        <div class="admission-footer-input-group">
                            <select id="admissionReviewer" class="enroll-input document-status-select">
                                <option value="0">Unassigned</option>
                                <?php foreach ($reviewers as $reviewer): ?>
                                    <option value="<?php echo (int)$reviewer['id']; ?>"><?php echo htmlspecialchars($reviewer['name'], ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="button" class="btn-status-action admission-action-secondary" data-admissions-action="save-reviewer">
                                <i class="fas fa-user-check"></i><span>Assign</span>
                            </button>
                        </div>
                    </div>
                    <div class="admission-footer-field">
                        <label for="documentStatus"><i class="fas fa-file-circle-check"></i> Document review</label>
                        <div class="admission-footer-input-group">
                            <select id="documentStatus" class="enroll-input document-status-select">
                                <option value="pending">Documents Pending</option>
                                <option value="complete">Documents Complete</option>
                                <option value="verified">Documents Verified</option>
                                <option value="failed">Verification Failed</option>
                            </select>
                            <button type="button" class="btn-status-action admission-action-secondary" data-admissions-action="save-document-status">
                                <i class="fas fa-floppy-disk"></i><span>Save</span>
                            </button>
                        </div>
                    </div>
                </div>
                <div class="admission-footer-decisions">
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
                    <button type="button" class="btn-status-action reject btn-reject-confirm" data-admissions-action="trigger-reject"><i class="fas fa-ban"></i> Confirm rejection</button>
                    <button type="button" class="btn-status-action admission-action-secondary btn-reject-cancel" data-admissions-action="cancel-reject">Cancel</button>
                </div>

                <!-- Main Action Buttons -->
                <button type="button" id="btnStartReview" class="btn-status-action admission-action-primary" data-admissions-action="start-review"><i class="fas fa-play"></i> Start Review</button>
                <button type="button" id="btnApprove" class="btn-status-action approve" data-admissions-action="approve-application"><i class="fas fa-check"></i> Approve Application</button>
                <button type="button" id="btnMarkDuplicate" class="btn-status-action admission-action-warning" data-admissions-action="mark-duplicate"><i class="fas fa-copy"></i> Mark Duplicate</button>
                <button type="button" id="btnRejectInit" class="btn-status-action reject" data-admissions-action="show-reject"><i class="fas fa-ban"></i> Reject Application</button>
                <button type="button" id="btnConvert" class="btn-convert" data-admissions-action="open-enrollment">
                    <i class="fas fa-user-check"></i> Convert to Student
                </button>
                </div>
            </div>
        </div>
    </div>
</div>
