<!-- 1. VIEW ASSIGNMENT MODAL -->
<div class="modal fade" id="viewAssignmentModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header border-bottom-0 pb-0 pt-4 px-4">
                <h5 class="modal-title fw-bold homework-modal-title">Assignment Information</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="card border border-light shadow-sm rounded-4 p-4">
                    
                    <!-- Title Section -->
                    <div class="mb-4">
                        <label class="text-muted small fw-bold text-uppercase mb-1 homework-meta-label">Title</label>
                        <h4 class="fw-bold text-dark mb-0 homework-view-title" id="viewTitle">Assignment Title</h4>
                    </div>

                    <!-- Meta Row -->
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <label class="text-muted small fw-bold text-uppercase mb-1 homework-meta-label">Due Date</label>
                            <div class="d-flex align-items-center text-dark">
                                <i class="far fa-calendar-alt me-2 text-secondary"></i>
                                <span class="fw-bold homework-view-date" id="viewDueDate">Dec 12, 2025</span>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="text-muted small fw-bold text-uppercase mb-1 homework-meta-label">Grade / Status</label>
                            <div>
                                <span class="badge border rounded-pill px-3 py-2 fw-bold homework-view-status" id="viewStatus">Not Submitted</span>
                            </div>
                        </div>
                    </div>

                    <!-- Description as "Reference Links/Content" -->
                    <div class="mb-4">
                        <label class="text-muted small fw-bold text-uppercase mb-2 homework-meta-label">Description / Instructions</label>
                        <div class="bg-light rounded-3 p-3 border border-light text-secondary homework-description" id="viewDescription">
                            No description provided.
                        </div>
                    </div>

                    <!-- Teacher Feedback Section -->
                    <div id="feedbackSection" class="mb-4 d-none">
                        <div class="p-3 rounded-4 border-start border-4 border-primary bg-primary bg-opacity-10">
                            <label class="text-primary small fw-bold text-uppercase mb-1 homework-meta-label">Teacher's Feedback</label>
                            <div class="fw-bold text-dark mb-2" id="viewGradeDisplay">Grade: -</div>
                            <div class="text-secondary small homework-feedback" id="viewFeedback">
                                No feedback provided.
                            </div>
                        </div>
                    </div>

                    <!-- Attachments as "Reference Images" -->
                    <div>
                        <label class="text-muted small fw-bold text-uppercase mb-2 homework-meta-label">Reference Materials</label>
                        <div id="viewAttachments" class="d-flex flex-wrap gap-2">
                            <!-- Dynamic Content -->
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>
</div>

<!-- 2. SUBMIT ASSIGNMENT MODAL -->
<div class="modal fade" id="submitAssignmentModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header border-bottom-0 pt-4 px-4">
                <h5 class="modal-title fw-bold">Submit Assignment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="submitHomeworkForm" enctype="multipart/form-data">
                <div class="modal-body px-4 pb-4 pt-2">
                    <input type="hidden" name="action" value="submit_assignment">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES); ?>">
                    <input type="hidden" name="homework_id" id="submitHwId">

                    <div class="mb-4">
                        <label class="form-label fw-bold small text-muted text-uppercase">Submission Link *</label>
                        <input type="url" name="submission_link" class="form-control form-control-lg rounded-3 fs-6" placeholder="e.g. https://github.com/..." id="submitLink">
                        <div class="form-text small">Start with https://</div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label fw-bold small text-muted text-uppercase">Upload File</label>
                        <div class="p-3 border border-dashed rounded-3 text-center bg-light position-relative hover-shadow transition-all" id="dropZone">
                            <i class="fas fa-cloud-upload-alt fa-2x text-primary mb-2 opacity-50"></i>
                            <p class="small text-muted mb-0" id="fileLabel">Drag & drop or Click to Browse</p>
                            <input type="file" name="submission_file" id="fileInput" class="position-absolute top-0 start-0 w-100 h-100 opacity-0 cursor-pointer" accept=".pdf,.doc,.docx,.jpg,.png,.zip">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold small text-muted text-uppercase">Notes</label>
                        <textarea name="submission_text" class="form-control rounded-3" rows="3" placeholder="Add any comments..." id="submitText"></textarea>
                    </div>

                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary rounded-pill py-2 fw-bold shadow-sm">
                            Submit Assignment
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
