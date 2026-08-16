<?php
/**
 * Student Modals & Floating Toolbar View Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
?>

<!-- Import Modal -->
<div class="modal fade" id="importModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-primary">Import Students</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div class="small text-muted">
                        <i class="fas fa-info-circle me-1"></i> Ensure your CSV matches the format below.
                    </div>
                    <button type="button" id="downloadTemplateBtn" class="btn btn-sm btn-outline-primary rounded-pill">
                        <i class="fas fa-download me-1"></i> Download Template
                    </button>
                </div>
                
                <div class="alert alert-light border small text-muted mb-3">
                    <strong>Expected Columns:</strong> Roll No, Name, Father Name, Gender, DOB, Address, CNIC, Phone, Parent Phone, Class, Section, Email, Technology, Department, Enrollment Date
                </div>

                <form method="POST" enctype="multipart/form-data" id="importStudentForm">
                    <input type="hidden" name="action" value="import_csv">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? ''); ?>">
                    
                    <div class="mb-4">
                        <div class="drop-zone border-2 border-dashed border-primary rounded-4 p-5 text-center bg-light" id="dropZone">
                            <input type="file" id="csvFileInput" name="csv_file" class="d-none" accept=".csv">
                            <div id="dropZoneContent">
                                <i class="fas fa-file-csv fa-3x text-primary mb-3"></i>
                                <h6 class="fw-bold text-dark">Click to upload CSV</h6>
                                <p class="text-muted small mb-0">or drag and drop file here</p>
                            </div>
                            <div id="fileInfo" class="d-none">
                                <i class="fas fa-file-check fa-3x text-success mb-3"></i>
                                <h6 class="fw-bold text-dark" id="fileName">filename.csv</h6>
                                <p class="text-success small mb-0" id="fileStatus">Ready to preview</p>
                                <button type="button" id="resetImportBtn" class="btn btn-sm btn-outline-danger rounded-pill mt-3">Remove</button>
                            </div>
                        </div>
                    </div>

                    <!-- Preview Section -->
                    <div id="csvPreviewContainer" class="d-none">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h6 class="fw-bold m-0 text-secondary">Data Preview <span id="previewCount" class="badge bg-light text-dark border ms-2"></span></h6>
                            <div id="validationStatus"></div>
                        </div>
                        <div class="table-responsive border rounded-3 mb-3 preview-table-wrap">
                            <table class="table table-sm table-striped mb-0 small" id="previewTable">
                                <thead class="bg-light sticky-top"></thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>

                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary rounded-pill py-2" id="btnImport" disabled>
                            <i class="fas fa-file-import me-2"></i>Upload & Import
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Promote Modal -->
<div class="modal fade student-action-modal" id="promoteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                     <h5 class="modal-title"><i class="fas fa-level-up-alt"></i>Advanced Promotion</h5>
                     <button type="button" id="btnPromotionHistory" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-bold ms-sm-2">
                         <i class="fas fa-history me-1"></i> Logs
                     </button>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form method="POST" id="promoteForm">
                    <input type="hidden" name="action" value="bulk_promote">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? ''); ?>">
                    <div id="promoteIdsContainer"></div>

                    <!-- Action Type Toggle -->
                    <div class="mb-4">
                        <label class="form-label small text-muted fw-bold mb-2">Action Type</label>
                        <div class="promotion-mode-group" role="group" id="actionTypeContainer">
                            <input type="radio" class="btn-check" name="promote_type" id="typePromote" value="promote" checked>
                            <label class="btn btn-outline-success flex-fill rounded-pill border-0 shadow-sm fw-bold py-2 promote-active-success" for="typePromote">
                                Promote to Class
                            </label>

                            <input type="radio" class="btn-check" name="promote_type" id="typeGraduate" value="graduate">
                            <label class="btn btn-outline-primary flex-fill rounded-pill border shadow-sm fw-bold py-2" for="typeGraduate">
                                Mark as Alumni
                            </label>
                            
                            <input type="radio" class="btn-check" name="promote_type" id="typeReadmit" value="readmit">
                            <label class="btn btn-outline-warning flex-fill rounded-pill border shadow-sm fw-bold py-2" for="typeReadmit">
                                Re-Admit
                            </label>
                        </div>
                    </div>

                    <!-- Promote Fields -->
                    <div id="promoteFields">
                        <div class="row g-3 mb-3">
                            <div class="col-6">
                                <label class="form-label small text-muted fw-bold">Target Class</label>
                                <select class="form-select rounded-pill border-light bg-light py-2" name="promote_class" id="promoteClassInput">
                                    <option value="">-- Choose Class --</option>
                                    <?php foreach ($classes as $c) echo "<option value='" . htmlspecialchars($c) . "'>" . htmlspecialchars($c) . "</option>"; ?>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small text-muted fw-bold">Target Section</label>
                                <select class="form-select rounded-pill border-light bg-light py-2" name="promote_section">
                                    <option value="">No Section</option>
                                    <?php foreach ($sections as $s) echo "<option value='" . htmlspecialchars($s) . "'>" . htmlspecialchars($s) . "</option>"; ?>
                                    <option value="A">Section A</option>
                                    <option value="B">Section B</option>
                                    <option value="C">Section C</option>
                                </select>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small text-muted fw-bold">Target Session <span class="badge bg-soft-info text-info border-0 ms-1 small">Vital</span></label>
                            <select class="form-select rounded-pill border-light bg-light py-2" name="target_session" required>
                                <?php if ($institution['active_session_id'] == -1): ?>
                                    <option value="-1">All Time (Default)</option>
                                <?php else: ?>
                                    <option value="<?php echo $institution['active_session_id']; ?>">Keep Current Session (<?php echo htmlspecialchars($institution['active_session'] ?? 'Active'); ?>)</option>
                                <?php endif; ?>
                                <optgroup label="Move to Specific Session">
                                    <?php foreach ($sessions as $sess): ?>
                                        <?php if($sess['id'] != $institution['active_session_id']): ?>
                                            <option value="<?php echo $sess['id']; ?>">
                                                <?php echo htmlspecialchars($sess['name']); ?>
                                            </option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </optgroup>
                            </select>
                            <div class="form-text small text-muted"><i class="fas fa-info-circle me-1"></i> Promotion usually involves moving to the <strong>next</strong> session.</div>
                        </div>
                    </div>
                    
                    <!-- Graduate Alert -->
                    <div class="alert alert-light border small text-muted d-none mt-3 rounded-3" id="graduateAlert">
                        <i class="fas fa-info-circle me-1 text-primary"></i> Students will be moved to <strong>Alumni</strong> list.
                    </div>

                    <!-- Submit Button -->
                    <div class="d-grid mt-4">
                        <button type="submit" class="btn btn-success btn-pill-strong shadow-sm btn-success-fixed">
                            Confirm Action
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Promotion History Modal -->
<div class="modal fade" id="promotionHistoryModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-dark"><i class="fas fa-history me-2"></i>Promotion Logs</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="promHistoryContent" class="text-center py-4">
                    <div class="spinner-border text-primary" role="status"></div>
                    <p class="mt-2 text-muted">Loading history...</p>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Bulk Performance Modal -->
<div class="modal fade" id="bulkPerformanceModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content border-0 shadow h-100">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-info">Multi-Student Marks Entry</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body d-flex flex-column">
                <div class="row g-2 mb-3" id="perfFilterRow">
                    <div class="col-md-3" id="perfSubjectCol">
                        <label class="form-label small fw-bold">Select Subject</label>
                        <select id="perfSubject" class="form-select form-select-sm rounded-pill">
                            <option value="">Choose Subject...</option>
                            <?php foreach ($subjects as $s) echo "<option value='{$s['id']}'>" . htmlspecialchars($s['subject_name']) . "</option>"; ?>
                        </select>
                    </div>
                     <div class="col-md-3" id="perfClassCol">
                         <label class="form-label small fw-bold">Filter Class</label>
                         <select id="perfClass" class="form-select form-select-sm rounded-pill">
                            <option value="">Select Class...</option>
                            <?php foreach ($classes as $c) echo "<option value='" . htmlspecialchars($c) . "'>" . htmlspecialchars($c) . "</option>"; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">Exam Type</label>
                        <input type="text" id="perfExamType" class="form-control form-control-sm rounded-pill" list="examTypeList" placeholder="e.g. Midterm">
                        <datalist id="examTypeList">
                            <option value="Exam">
                            <option value="Midterm">
                            <option value="Final Exam">
                            <option value="Quiz">
                            <option value="Weekly Test">
                        </datalist>
                    </div>
                    <div class="col-md-3" id="perfDateCol">
                        <label class="form-label small fw-bold">Exam Date</label>
                        <input type="date" id="perfDate" class="form-control form-control-sm rounded-pill" value="<?php echo date('Y-m-d'); ?>">
                    </div>
                </div>

                <form method="POST" id="bulkPerfForm" class="flex-grow-1 bulk-perf-form">
                     <input type="hidden" name="action" value="save_bulk_performance">
                     <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? ''); ?>">
                     <input type="hidden" name="subject_id" id="hiddenSubjectId">
                     <input type="hidden" name="exam_date" id="hiddenExamDate">
                     <input type="hidden" name="exam_type" id="hiddenExamType">
                     
                     <div id="perfStudentsContainer" class="p-2">
                         <p class="text-muted text-center small mt-4">Select a class to load students.</p>
                     </div>
                </form>
            </div>
            <div class="modal-footer border-0 pt-0">
                 <button type="button" id="btnSubmitBulkPerf" class="btn btn-primary rounded-pill w-100">Save Performance Data</button>
            </div>
        </div>
    </div>
</div>

<!-- Edit Student Modal -->
<div class="modal fade" id="editStudentModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-pro">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-user-edit me-2 text-primary"></i>Edit Student</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" id="editStudentForm" enctype="multipart/form-data">
                <div class="modal-body">
                    <input type="hidden" name="action" value="update_student">
                    <input type="hidden" name="student_id" id="edit_student_id">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                    
                    <div class="row g-3">
                        <div class="col-12 d-flex align-items-center mb-2">
                            <div class="position-relative me-3">
                                <img id="edit_img_preview" src="assets/img/student_default.png" class="rounded-circle border shadow-sm student-photo-preview">
                                <label for="edit_image_input" class="btn btn-xs btn-primary position-absolute bottom-0 end-0 rounded-circle p-1 student-photo-btn">
                                    <i class="fas fa-camera"></i>
                                </label>
                            </div>
                            <div class="flex-grow-1">
                                <label class="form-label-pro">Update Photograph</label>
                                <input type="file" name="student_image" id="edit_image_input" class="form-control-pro form-control-sm" accept="image/*">
                                <div class="form-text x-small">JPG/PNG/WEBP • Max 2MB</div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-pro">Roll Number</label>
                            <input type="text" class="form-control-pro" name="roll_no" id="edit_roll_no" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-pro">Student Name</label>
                            <input type="text" class="form-control-pro" name="name" id="edit_name" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-pro">Father Name</label>
                            <input type="text" class="form-control-pro" name="father_name" id="edit_father_name">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label-pro">Class</label>
                            <input type="text" class="form-control-pro" name="class_name" id="edit_class_name">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-pro">Section</label>
                            <input type="text" class="form-control-pro" name="section" id="edit_section" placeholder="e.g. A">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-pro">Gender</label>
                            <select class="form-select rounded-3" name="gender" id="edit_gender">
                                <option value="">Select...</option>
                                <option value="Male">Male</option>
                                <option value="Female">Female</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label-pro">Date of Birth</label>
                            <input type="date" class="form-control-pro" name="dob" id="edit_dob">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-pro">CNIC / ID Card</label>
                            <input type="text" class="form-control-pro" name="cnic" id="edit_cnic">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-pro">Email Address</label>
                            <input type="email" class="form-control-pro" name="email" id="edit_email">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label-pro">Student Phone</label>
                            <input type="tel" class="form-control-pro phone-input" name="phone" id="edit_phone">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-pro">Parent Phone</label>
                            <input type="tel" class="form-control-pro phone-input" name="parent_phone" id="edit_parent_phone">
                        </div>
                        <div class="col-md-4<?php if ($is_restricted_role) echo ' restricted-hidden'; ?>">
                            <label class="form-label-pro">Department</label>
                            <select class="form-select rounded-3" name="department_id" id="edit_department_id" <?php if ($is_restricted_role) echo 'disabled'; ?>>
                                <option value="">-- Select Dept --</option>
                                <?php foreach ($all_departments as $dept): ?>
                                    <option value="<?php echo $dept['id']; ?>"><?php echo htmlspecialchars($dept['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6<?php if ($is_restricted_role) echo ' restricted-hidden'; ?>">
                            <label class="form-label-pro">Technology / Program</label>
                            <select class="form-select rounded-3" name="technology_id" id="edit_technology_id" <?php if ($is_restricted_role) echo 'disabled'; ?>>
                                <option value="">-- Select Technology --</option>
                                <?php foreach ($all_technologies as $tech): ?>
                                    <option value="<?php echo $tech['id']; ?>" data-dept="<?php echo $tech['dept_id']; ?>"><?php echo htmlspecialchars($tech['tech_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php if ($is_restricted_role): ?>
                            <input type="hidden" name="department_id" id="edit_department_id_hidden">
                            <input type="hidden" name="technology_id" id="edit_technology_id_hidden">
                        <?php endif; ?>
                        <div class="col-md-6">
                            <label class="form-label-pro text-primary fw-bold">Assigned Fee Plan</label>
                            <select class="form-select rounded-3 border-primary" name="fee_plan_id" id="edit_fee_plan_id">
                                <option value="">-- No Plan Assigned --</option>
                                <?php foreach ($all_fee_plans as $plan): ?>
                                    <option value="<?php echo $plan['id']; ?>"><?php echo htmlspecialchars($plan['name']); ?> (<?php echo ucfirst($plan['plan_type']); ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label-pro">Residential Address</label>
                            <input type="text" class="form-control-pro" name="address" id="edit_address">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label-pro">Created At</label>
                            <input type="text" class="form-control-pro" id="edit_created_at" readonly disabled>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label-pro">Last Updated</label>
                            <input type="text" class="form-control-pro" id="edit_updated_at" readonly disabled>
                        </div>

                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-modal-save">Update Student</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Change Password Modal -->
<div class="modal fade" id="changePasswordModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-pro">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-key me-2 text-primary"></i>Change Password</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="change_password">
                    <input type="hidden" name="student_id" id="cp_student_id">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                    
                    <p class="text-secondary small mb-4">Changing password for <strong id="cp_student_name" class="text-dark"></strong></p>
                    
                    <div class="mb-2">
                        <label class="form-label-pro">New Password</label>
                        <input type="text" class="form-control-pro" name="new_password" required placeholder="Enter new password">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-modal-save">Update Password</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Suspend/Activate Modal -->
<div class="modal fade" id="suspendAccountModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-pro">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="sa_title"><i class="fas fa-ban me-2 text-danger"></i>Suspend Account</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="action" value="suspend_account">
                    <input type="hidden" name="student_id" id="sa_student_id">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                    
                    <div class="mb-3">
                        <label class="form-label-pro">Action</label>
                        <select class="form-control-pro" name="suspension_type" id="sa_type">
                            <option value="suspend">Suspend Account</option>
                            <option value="activate">Activate Account</option>
                        </select>
                    </div>

                    <div class="mb-3" id="sa_reason_div">
                        <label class="form-label-pro">Reason for Suspension</label>
                        <textarea class="form-control-pro" name="reason" id="sa_reason" rows="3" placeholder="e.g. Disciplinary action..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-modal-danger" id="sa_submit">Confirm Suspension</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Floating Bulk Action Toolbar -->
<div id="bulkFloatingToolbar">
    <button type="button" id="floatBtnStatus" class="btn btn-warning btn-sm rounded-pill px-4">
        <i class="fas fa-user-shield me-1"></i> Status
    </button>
    <button type="button" id="floatBtnResetExport" class="btn btn-dark btn-sm rounded-pill px-4">
        <i class="fas fa-key me-1"></i> Export Credentials
    </button>
    <button type="button" id="floatBtnPerf" class="btn btn-primary btn-sm rounded-pill px-4">
        <i class="fas fa-chart-line me-1"></i> <span id="floatPerfText">Marks Entry</span>
    </button>
    
    <?php if ($status_filter === 'graduated'): ?>
    <button type="button" id="floatBtnReenroll" class="btn btn-warning btn-sm rounded-pill px-4">
        <i class="fas fa-undo me-1"></i> <span id="floatPromoteText">Re-Enroll</span>
    </button>
    <?php else: ?>
    <button type="button" id="floatBtnPromote" class="btn btn-info btn-sm rounded-pill px-4 text-white">
        <i class="fas fa-level-up-alt me-1"></i> <span id="floatPromoteText">Promote</span>
    </button>
    <button type="button" id="floatBtnDelete" class="btn btn-danger btn-sm rounded-pill px-4">
        <i class="fas fa-trash-alt me-1"></i> <span id="floatDeleteText">Delete (0)</span>
    </button>
    <?php endif; ?>
</div>

<!-- Hidden Submit Button for Actual Delete Form Submission -->
<button type="submit" id="bulkDeleteBtn" class="d-none" form="bulkForm"></button>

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
                <button type="button" class="btn btn-modal-cancel" data-bs-dismiss="modal">Cancel</button>
                <button type="button" id="btnConfirmAction" class="btn btn-danger rounded-pill px-4">
                    <i class="fas fa-radiation me-2"></i>Yes, RESET & EXPORT
                </button>
            </div>
        </div>
    </div>
</div>
