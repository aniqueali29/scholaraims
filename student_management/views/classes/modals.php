<?php
/**
 * ScholarAIMS - Class Management: Modals Partial
 * Part of ScholarAIMS ERP Architectural Modularization
 */
if (!defined('SCHOLARAIMS_ROOT')) {
    define('SCHOLARAIMS_ROOT', dirname(__DIR__, 2));
}
?>
<!-- Rename Class Modal -->
<div class="modal fade" id="renameClassModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-card">
            <div class="modal-header-clean">
                <h5 class="fw-800"><i class="fas fa-layer-group me-2 text-primary"></i>Rename Class</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="formRenameClass" data-ajax-self>
                <div class="modal-body-clean">
                    <div class="class-modal-note mb-4">
                        <i class="fas fa-info-circle"></i>
                        <span>This updates the class name everywhere it is used: students, subjects, timetables, and setup dropdowns.</span>
                    </div>
                    
                    <input type="hidden" name="action" value="rename_class">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="old_class_name" id="oldClassInput">
                    
                    <div class="mb-4">
                        <label class="form-label-sm">CURRENT NAME</label>
                        <input type="text" id="displayOldName" class="form-control-clean" style="background: #f1f5f9; opacity: 0.7;" readonly disabled>
                    </div>
                    
                    <div class="mb-2">
                        <label class="form-label-sm">NEW CLASS NAME <span class="text-danger">*</span></label>
                        <input type="text" name="new_class_name" id="newClassInput" class="form-control-clean" required placeholder="e.g. 10th Grade A">
                    </div>
                </div>
                <div class="modal-footer-clean">
                    <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-modal-primary" id="btnRenameSubmit">
                        <i class="fas fa-save me-1"></i> Update Class
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Manage Student Sections Modal -->
<div class="modal fade" id="manageStudentSectionsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered section-management-dialog">
        <div class="modal-content modal-card section-management-modal">
            <div class="modal-header-clean">
                <div class="min-w-0">
                    <h5><i class="fas fa-users me-2 text-primary"></i>Manage Student Sections</h5>
                    <div class="section-management-class" id="sectionManagementClassLabel"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="section-management-progress" role="tablist" aria-label="Section management steps">
                <button type="button" class="section-step is-active" data-step="1" disabled><span>1</span> Scope</button>
                <button type="button" class="section-step" data-step="2" disabled><span>2</span> Assign</button>
                <button type="button" class="section-step" data-step="3" disabled><span>3</span> Review</button>
            </div>

            <div class="section-management-body">
                <div class="section-management-loading d-none" id="sectionManagementLoading">
                    <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                    <span>Loading roster...</span>
                </div>

                <section class="section-management-pane" data-section-step="1">
                    <div class="section-pane-heading">
                        <div>
                            <h6>Technologies</h6>
                            <span id="sectionManagementSessionLabel">Active academic session</span>
                        </div>
                        <label class="section-select-all d-none" id="sectionTechnologyAllWrap">
                            <input type="checkbox" id="sectionTechnologyAll">
                            <span>All permitted</span>
                        </label>
                    </div>
                    <div class="technology-choice-grid" id="sectionTechnologyChoices"></div>
                    <div class="section-management-empty d-none" id="sectionTechnologyEmpty">
                        No assigned technologies are available.
                    </div>
                </section>

                <section class="section-management-pane d-none" data-section-step="2">
                    <div class="section-assignment-toolbar">
                        <div class="section-search-wrap">
                            <i class="fas fa-search" aria-hidden="true"></i>
                            <input type="search" id="sectionStudentSearch" placeholder="Search student or roll number" autocomplete="off">
                        </div>
                        <select id="sectionBulkDestination" class="form-select" aria-label="Bulk destination section">
                            <option value="">Set selected section</option>
                        </select>
                        <button type="button" class="btn-section-apply" id="sectionApplyBulk">Apply</button>
                    </div>
                    <div class="section-count-strip" id="sectionCountStrip"></div>
                    <div class="section-student-table-wrap">
                        <table class="section-student-table">
                            <thead>
                                <tr>
                                    <th class="section-check-col"><input type="checkbox" id="sectionSelectAllStudents" aria-label="Select all visible students"></th>
                                    <th>Student</th>
                                    <th>Technology</th>
                                    <th>Current</th>
                                    <th>Destination</th>
                                </tr>
                            </thead>
                            <tbody id="sectionStudentRows"></tbody>
                        </table>
                        <div class="section-management-empty d-none" id="sectionStudentsEmpty">No students match this scope.</div>
                    </div>
                </section>

                <section class="section-management-pane d-none" data-section-step="3">
                    <div class="section-review-summary" id="sectionReviewSummary"></div>
                    <div class="section-review-list" id="sectionReviewList"></div>
                </section>
            </div>

            <div class="modal-footer-clean section-management-footer">
                <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal" id="sectionManagementCancel">Cancel</button>
                <button type="button" class="btn-modal-cancel d-none" id="sectionManagementBack">Back</button>
                <button type="button" class="btn-modal-primary" id="sectionManagementNext">Next</button>
                <button type="button" class="btn-modal-primary d-none" id="sectionManagementConfirm">Confirm Changes</button>
            </div>
        </div>
    </div>
</div>

<!-- Rename Section Modal -->
<div class="modal fade" id="renameSectionModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-card">
            <div class="modal-header-clean">
                <h5 class="fw-800"><i class="fas fa-sync-alt me-2 text-info"></i>Rename Section</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="formRenameSection" data-ajax-self>
                <div class="modal-body-clean">
                    <input type="hidden" name="action" value="rename_section">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="old_section_name" id="oldSecInput">
                    
                    <div class="mb-4">
                        <label class="form-label-sm">CURRENT SECTION</label>
                        <input type="text" id="displayOldSecName" class="form-control-clean" readonly disabled>
                    </div>
                    
                    <div class="mb-2">
                        <label class="form-label-sm">NEW SECTION NAME <span class="text-danger">*</span></label>
                        <input type="text" name="new_section_name" id="newSecInput" class="form-control-clean" required placeholder="e.g. B">
                    </div>
                </div>
                <div class="modal-footer-clean">
                    <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-modal-primary bg-info shadow-none" id="btnRenameSecSubmit">
                        <i class="fas fa-check me-1"></i> Update Section
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Add Class Modal -->
<div class="modal fade" id="addClassModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-card">
            <div class="modal-header-clean" style="background: #eef2ff;">
                <h5 class="fw-800 text-primary"><i class="fas fa-layer-group me-2"></i>New Class & Section</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="formCreateClassSection" data-ajax-self>
                <div class="modal-body-clean">
                    <input type="hidden" name="action" value="create_class_section">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">

                    <div class="class-modal-note mb-4">
                        <i class="fas fa-check-circle"></i>
                        <span>After saving, this class and section will be available in every academic session.</span>
                    </div>

                    <div class="mb-3">
                        <label class="form-label-sm">CLASS / GRADE <span class="text-danger">*</span></label>
                        <input type="text" name="class_name" id="newClassSetupInput" class="form-control-clean" required maxlength="50" placeholder="e.g. 1st">
                        <div class="small text-muted mt-2 d-none" id="newClassSetupLockedNote">Adding a section to this class.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label-sm">ACADEMIC YEAR NO <span class="text-danger">*</span></label>
                        <input type="number" name="academic_year_no" id="newClassYearInput" class="form-control-clean" min="1" max="20" placeholder="e.g. 1" required>
                        <div class="small text-muted mt-2">Required for yearly fee packages, payment discounts, and promotions.</div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label-sm">SECTION <span class="text-danger">*</span></label>
                        <input type="text" name="section" id="newSectionSetupInput" class="form-control-clean" required maxlength="10" placeholder="e.g. A">
                    </div>
                </div>
                <div class="modal-footer-clean">
                    <button type="button" class="btn-modal-cancel" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-modal-primary" id="btnCreateClassSection">
                        <i class="fas fa-save me-1"></i> Save Setup
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
