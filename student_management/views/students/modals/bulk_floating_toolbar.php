<?php
/**
 * Student Floating Bulk Selection Action Toolbar Partial
 * Part of the ScholarAIMS ERP Modularization Architecture
 */
?>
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
    
    <?php if (($status_filter ?? '') === 'graduated'): ?>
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
