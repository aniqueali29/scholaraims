<?php
/**
 * View Partial: Homework Review Modals (Bulk Grade Modal + Single Student Review Modal)
 */
?>
<!-- BULK GRADE MODAL -->
<div class="modal fade" id="bulkGradeModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom-0 pb-0 pt-4 px-4">
                <h5 class="modal-title fw-bold">Set Grade for <span id="bulkModalCount">0</span> Students</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">Common Score</label>
                    <div class="input-group input-group-lg border rounded-3 overflow-hidden shadow-sm">
                        <input type="number" id="bulk_grade" class="form-control border-0" placeholder="e.g. 100" min="0" max="100">
                        <span class="input-group-text border-0 bg-light">/ 100</span>
                    </div>
                </div>
                <div class="mb-4">
                    <label class="form-label small fw-bold text-muted">Common Feedback (Optional)</label>
                    <textarea id="bulk_feedback" class="form-control rounded-3" rows="3" placeholder="Notes for selected students..."></textarea>
                </div>
                <div class="d-grid">
                    <button type="button" class="btn btn-primary btn-lg rounded-pill py-3 fw-bold shadow-sm js-save-bulk-grading">
                        Apply to Selected
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- INDIVIDUAL REVIEW MODAL -->
<div class="modal fade" id="reviewSubmissionModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header border-bottom-0 py-3 px-4">
                <h5 class="modal-title fw-bold d-flex align-items-center text-dark">
                    <i class="fas fa-edit me-2 text-primary"></i> Grading & Feedback
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row">
                    <div class="col-lg-7 border-end">
                        <div id="reviewStudentInfo" class="mb-3">
                            <!-- Student details populated via JS -->
                        </div>
                        <div id="submissionContentArea" class="mb-0">
                            <!-- Submission content (Text, Attachment preview/download, Link) populated via JS -->
                        </div>
                    </div>
                    <div class="col-lg-5 ps-lg-4">
                        <form id="gradingForm">
                            <input type="hidden" id="rev_sub_id">
                            
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-primary mb-2">Grade / 100</label>
                                <div class="input-group input-group-lg shadow-sm rounded-pill overflow-hidden border">
                                    <input type="number" id="rev_grade" class="form-control border-0 px-4 bg-white" 
                                           placeholder="e.g. 85" min="0" max="100" style="font-size: 0.95rem;">
                                    <span class="input-group-text border-0 bg-light px-4 fw-bold text-muted">/ 100</span>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-primary mb-2">Feedback</label>
                                <textarea id="rev_feedback" class="form-control rounded-4 p-3 border shadow-sm bg-white" 
                                          rows="3" placeholder="Notes for student..." style="font-size: 0.85rem; resize: none;"></textarea>
                            </div>
                            
                            <div class="mb-3">
                                <label class="form-label small fw-bold text-primary mb-2">Set Status</label>
                                <select id="rev_status" class="form-select form-select-md rounded-pill px-4 border shadow-sm bg-white" style="font-size: 0.9rem; cursor: pointer;"> 
                                    <option value="submitted">Submitted</option>
                                    <option value="approved">Approved</option>
                                    <option value="rejected">Rejected</option>
                                </select>
                            </div>
                            
                            <div class="d-grid pt-2">
                                <button type="button" class="btn btn-primary btn-lg rounded-pill py-3 fw-bold shadow-sm js-save-grading">
                                    Update Result
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
