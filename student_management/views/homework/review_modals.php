<?php
/**
 * View Partial: Homework Review Modals (Bulk Grade Modal + Single Student Review Modal)
 */
?>
<!-- BULK GRADE MODAL -->
<div class="modal fade homework-bulk-modal" id="bulkGradeModal" tabindex="-1" aria-labelledby="bulkGradeModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom-0 pb-0 pt-4 px-4">
                <h5 class="modal-title fw-bold" id="bulkGradeModalTitle">Set Grade for <span id="bulkModalCount">0</span> Students</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">Common Score</label>
                    <div class="input-group input-group-lg border rounded-3 overflow-hidden shadow-sm">
                        <input type="number" id="bulk_grade" class="form-control border-0" placeholder="Marks" min="0" max="<?= (float)$hw['total_marks'] ?>" step="0.01" inputmode="decimal">
                        <span class="input-group-text border-0 bg-light">/ <?= (float)$hw['total_marks'] ?></span>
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
<div class="modal fade homework-review-modal" id="reviewSubmissionModal" tabindex="-1" aria-labelledby="reviewSubmissionModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable homework-review-dialog">
        <div class="modal-content">
            <div class="modal-header review-modal-header">
                <div class="review-modal-heading">
                    <span class="review-modal-icon" aria-hidden="true"><i class="fas fa-clipboard-check"></i></span>
                    <div>
                        <h5 class="modal-title" id="reviewSubmissionModalTitle">Review submission</h5>
                        <p><?= htmlspecialchars($hw['title'] ?? 'Assignment', ENT_QUOTES, 'UTF-8') ?></p>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body review-modal-body">
                <div class="review-modal-grid">
                    <section class="review-submission-panel" aria-label="Student submission">
                        <div id="reviewStudentInfo" class="review-student-info">
                            <!-- Student details populated via JS -->
                        </div>
                        <div id="submissionContentArea" class="review-submission-content">
                            <!-- Submission content (Text, Attachment preview/download, Link) populated via JS -->
                        </div>
                    </section>
                    <aside class="review-grading-panel" aria-label="Grading and feedback">
                        <div class="review-panel-title">
                            <span><i class="fas fa-edit" aria-hidden="true"></i></span>
                            <div>
                                <h6>Grading &amp; feedback</h6>
                                <p>Visible to the student after saving.</p>
                            </div>
                        </div>
                        <form id="gradingForm">
                            <input type="hidden" id="rev_sub_id">

                            <div class="review-field">
                                <label for="rev_grade">Grade</label>
                                <div class="review-grade-input">
                                    <input type="number" id="rev_grade" class="form-control"
                                           placeholder="Marks" min="0" max="<?= (float)$hw['total_marks'] ?>" step="0.01" inputmode="decimal">
                                    <span class="review-grade-limit">/ <?= (float)$hw['total_marks'] ?></span>
                                </div>
                            </div>

                            <div class="review-field">
                                <label for="rev_feedback">Feedback</label>
                                <textarea id="rev_feedback" class="form-control"
                                          rows="4" placeholder="What went well? What could improve?"></textarea>
                            </div>

                            <div class="review-field">
                                <label for="rev_status">Submission status</label>
                                <select id="rev_status" class="form-select">
                                    <option value="submitted">Submitted</option>
                                    <option value="approved">Approved</option>
                                    <option value="rejected">Rejected</option>
                                </select>
                            </div>

                            <div class="review-save-area">
                                <button type="button" class="btn btn-primary js-save-grading">
                                    <i class="fas fa-check me-2" aria-hidden="true"></i>Save review
                                </button>
                            </div>
                        </form>
                    </aside>
                </div>
            </div>
        </div>
    </div>
</div>
