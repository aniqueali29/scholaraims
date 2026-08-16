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
                <h5 class="fw-800"><i class="fas fa-sync-alt me-2 text-primary"></i>Centralized Rename</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="formRenameClass" data-ajax-self>
                <div class="modal-body-clean">
                    <div class="alert alert-info border-0 rounded-4 mb-4 px-3 py-3" style="background:#eef2ff; color:#4f46e5; font-size:0.85rem;">
                        <i class="fas fa-info-circle me-2"></i> This will rename the class across <strong>all academic modules</strong> including students, subjects, and timetables.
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
                        <i class="fas fa-save me-1"></i> Apply Globally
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
                <h5 class="fw-800 text-primary"><i class="fas fa-lightbulb me-2"></i>How to Add a Class</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body-clean">
                <p class="text-secondary" style="font-size:0.95rem; line-height:1.6;">
                    ScholarAIMS uses an <strong>intelligence-based tagging system</strong>. You don't need to pre-configure classes!
                </p>
                <div class="p-4 mt-3 rounded-4" style="background:#f8fafc; border:1px solid #e2e8f0;">
                    <h6 class="fw-800 text-dark mb-3" style="font-size: 0.9rem;">To create a new class:</h6>
                    <div class="d-flex flex-column gap-3">
                        <div class="d-flex gap-3">
                            <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center" style="width: 24px; height: 24px; flex-shrink: 0; font-size: 0.75rem; font-weight: 800;">1</div>
                            <p class="text-muted small mb-0">Open the <strong>Students</strong> or <strong>Subjects</strong> module.</p>
                        </div>
                        <div class="d-flex gap-3">
                            <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center" style="width: 24px; height: 24px; flex-shrink: 0; font-size: 0.75rem; font-weight: 800;">2</div>
                            <p class="text-muted small mb-0">In the <strong>Class Name</strong> field, simply type the new name.</p>
                        </div>
                        <div class="d-flex gap-3">
                            <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center" style="width: 24px; height: 24px; flex-shrink: 0; font-size: 0.75rem; font-weight: 800;">3</div>
                            <p class="text-muted small mb-0">The system will instantly register and sync it everywhere!</p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer-clean" style="justify-content: center;">
                <button type="button" class="btn-modal-primary px-5" data-bs-dismiss="modal">
                    I Understand
                </button>
            </div>
        </div>
    </div>
</div>
