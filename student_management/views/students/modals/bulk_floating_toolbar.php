<?php
/**
 * Student Floating Bulk Selection Action Toolbar Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
?>
<!-- Floating Bulk Action Toolbar -->
<?php if (!empty($can_change_student_status) || (!empty($is_examination_context) && !empty($can_manage_examination_students) && checkPermission('sbte_forward')) || !empty($can_delete_students)): ?>
<div id="bulkFloatingToolbar">
    <?php if (!empty($can_change_student_status)): ?>
    <button type="button" id="floatBtnStatus" class="btn btn-warning btn-sm rounded-pill px-4">
        <i class="fas fa-user-shield me-1"></i> Status
    </button>
    <?php endif; ?>
    <?php if (!empty($is_examination_context) && !empty($can_manage_examination_students) && checkPermission('sbte_forward')): ?>
    <button type="button" id="floatBtnSbte" class="btn btn-primary btn-sm rounded-pill px-4">
        <i class="fas fa-paper-plane me-1"></i> <span id="floatSbteText">Send to SBTE</span>
    </button>
    <?php endif; ?>
    <?php if (!empty($can_delete_students)): ?>
    <button type="button" id="floatBtnDelete" class="btn btn-danger btn-sm rounded-pill px-4">
        <i class="fas fa-trash-alt me-1"></i> <span id="floatDeleteText">Delete (0)</span>
    </button>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- Hidden Submit Button for Actual Delete Form Submission -->
<?php if (!empty($can_delete_students)): ?>
<button type="submit" id="bulkDeleteBtn" class="d-none" form="bulkForm"></button>
<?php endif; ?>
