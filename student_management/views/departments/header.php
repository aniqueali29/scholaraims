<?php
/**
 * View Partial: Academic Departments Header & Action Bar
 */
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
    <div>
        <h2 class="head-header d-flex align-items-center gap-3 mb-0">
            <i class="fas fa-sitemap text-primary" style="font-size: 1.8rem;"></i>
            Academic Departments
        </h2>
        <div class="d-flex align-items-center gap-2 mt-1" style="color: #0ea5e9; font-weight: 500; font-size: 0.95rem;">
            <i class="fas fa-globe"></i>
            <span>Global: Applies to all sessions</span>
        </div>
    </div>
    <div>
        <button class="btn btn-add-main" data-bs-toggle="modal" data-bs-target="#addDeptModal">
            <i class="fas fa-plus-circle me-2"></i>New Department
        </button>
    </div>
</div>
