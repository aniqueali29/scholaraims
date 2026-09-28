<?php
/**
 * Promotion Management - Custom Action Confirmation Modal
 * Strict ScholarAIMS UI Standard: No browser native confirm/alert.
 */
defined('APP_SECURE') or define('APP_SECURE', true);
?>
<div class="modal fade" id="promotionConfirmModal" tabindex="-1" aria-labelledby="promotionConfirmModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content pm-modal-content">
            <div class="modal-header pm-modal-header bg-light">
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-primary text-white rounded-circle p-2" id="modalActionIcon">
                        <i class="ti ti-arrow-up-right fs-5"></i>
                    </span>
                    <div>
                        <h5 class="modal-title fw-bold text-dark mb-0" id="promotionConfirmModalLabel">Confirm Academic Transition</h5>
                        <p class="text-muted small mb-0">Please review the transition parameters carefully before applying.</p>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body pm-modal-body">
                <!-- Action Breakdown Card -->
                <div class="pm-confirm-preview-card">
                    <div class="row g-3 align-items-center">
                        <div class="col-md-5">
                            <span class="text-muted small text-uppercase fw-bold d-block">Source Group</span>
                            <div class="fw-bold fs-6 text-dark mt-1" id="modalFromText">—</div>
                            <div class="text-muted small" id="modalFromSessionText">Session: —</div>
                        </div>
                        <div class="col-md-2 text-center">
                            <span class="badge bg-primary text-white rounded-pill px-3 py-2">
                                <i class="ti ti-arrow-right fs-5"></i>
                            </span>
                        </div>
                        <div class="col-md-5">
                            <span class="text-muted small text-uppercase fw-bold d-block">Target Destination</span>
                            <div class="fw-bold fs-6 text-primary mt-1" id="modalToText">—</div>
                            <div class="text-muted small" id="modalToSessionText">Session: —</div>
                        </div>
                    </div>
                </div>

                <!-- Affected Students Summary -->
                <div class="mb-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="fw-bold small text-dark">
                            Selected Students (<span id="modalSelectedCount">0</span> total)
                        </span>
                        <span class="badge bg-soft-info text-info small" id="modalActionTypeBadge">Promote</span>
                    </div>
                    <!-- Chip preview list -->
                    <div class="pm-student-chip-container" id="modalStudentChips"></div>
                </div>

                <!-- Warning Notice -->
                <div class="alert alert-warning border-0 d-flex align-items-start gap-2 py-2 px-3 small rounded-3 mb-0">
                    <i class="ti ti-alert-triangle fs-5 text-warning flex-shrink-0 mt-1"></i>
                    <div>
                        <strong>Permanent Audit Record:</strong> This operation will update the academic class, section, session, and lifecycle status for all selected students. An audit record will be logged with your user credentials.
                    </div>
                </div>
            </div>
            <div class="modal-footer pm-modal-footer bg-light">
                <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal" id="btnCancelConfirm">
                    Cancel
                </button>
                <button type="button" class="btn btn-success rounded-pill px-4 fw-bold" id="btnExecutePromotion">
                    <i class="ti ti-check me-1"></i>
                    <span id="btnExecuteModalText">Confirm &amp; Execute</span>
                </button>
            </div>
        </div>
    </div>
</div>
