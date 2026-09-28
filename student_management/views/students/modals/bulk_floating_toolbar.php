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
    <button type="button" id="floatBtnPerf" class="btn btn-primary btn-sm rounded-pill px-4">
        <i class="fas fa-chart-line me-1"></i> <span id="floatPerfText">Marks Entry</span>
    </button>
    <button type="button" id="floatBtnDelete" class="btn btn-danger btn-sm rounded-pill px-4">
        <i class="fas fa-trash-alt me-1"></i> <span id="floatDeleteText">Delete (0)</span>
    </button>
</div>

<!-- Hidden Submit Button for Actual Delete Form Submission -->
<button type="submit" id="bulkDeleteBtn" class="d-none" form="bulkForm"></button>
