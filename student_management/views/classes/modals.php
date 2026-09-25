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
                        <label class="form-label-sm">ACADEMIC YEAR NO</label>
                        <input type="number" name="academic_year_no" id="newClassYearInput" class="form-control-clean" min="1" max="20" placeholder="e.g. 1">
                        <div class="small text-muted mt-2">Optional. Used by yearly fee packages and promotions; leave blank for non-year based classes.</div>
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
