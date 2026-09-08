<?php
/**
 * Withhold Modal partial for Exam & Sessional Marks module
 */
?>
<div class="modal fade" id="modalWithholdResult" tabindex="-1" aria-labelledby="modalWithholdTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title fw-bold" id="modalWithholdTitle">
                    <i class="ti ti-lock me-2"></i> Withhold Examination Result
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="formWithholdResult">
                <input type="hidden" name="action" value="set_status">
                <input type="hidden" name="result_id" id="withholdResultId" value="">
                <input type="hidden" name="status" value="withheld">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? ''); ?>">

                <div class="modal-body p-4">
                    <p class="text-muted mb-3">
                        You are withholding the result for <strong id="withholdStudentName" class="text-dark"></strong>.
                        A withheld result will not be declared on student result cards or official gazettes until formally released.
                    </p>

                    <div class="mb-3">
                        <label for="withheldReasonInput" class="form-label fw-semibold small">Reason for Withholding <span class="text-danger">*</span></label>
                        <textarea class="form-control" id="withheldReasonInput" name="reason" rows="3" required placeholder="e.g. Fee clearance pending / Unfair Means Case (UMC) / Verification of answer sheet"></textarea>
                    </div>
                </div>

                <div class="modal-footer bg-light px-4 py-3">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-dark" id="btnConfirmWithhold">
                        <i class="ti ti-lock me-1"></i> Confirm Withholding
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
