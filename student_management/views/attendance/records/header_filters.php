<?php
/**
 * View Partial: Attendance Records Classic Header (Responsive)
 */
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
    <div>
        <h2 class="head-header d-flex align-items-center gap-3 mb-1 text-nowrap">
            <i class="fas fa-calendar-check text-primary page-title-icon"></i>
            Subject Attendance Records
        </h2>
        <p class="text-secondary mb-0">View and analyze historical attendance data</p>
    </div>
    <div class="d-flex flex-wrap flex-md-nowrap gap-2 w-100 w-md-auto align-items-center justify-content-md-end ms-md-auto">
        <!-- Mobile Filter Drawer Button -->
        <button class="btn btn-outline-primary rounded-pill px-3 d-lg-none header-action-btn" type="button" data-bs-toggle="offcanvas" data-bs-target="#filterSidebar" aria-controls="filterSidebar">
            <i class="fas fa-filter me-1"></i>Filters
        </button>

        <!-- Export Dropdown -->
        <div class="dropdown header-action-flex">
            <button class="btn btn-outline-primary rounded-pill px-3 px-md-4 dropdown-toggle w-100 text-nowrap header-action-btn sa-btn-export" type="button" data-bs-toggle="dropdown">
                <i class="fas fa-file-export me-2"></i>Export
            </button>
            <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg rounded-4 mt-2 export-menu sa-export-menu">
                <li>
                    <button type="button" class="dropdown-item py-2 js-export-attendance" data-format="pdf">
                        <i class="fas fa-file-pdf me-2 text-danger"></i>Raw Records (PDF)
                    </button>
                </li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <button type="button" class="dropdown-item py-2 js-export-attendance" data-format="csv">
                        <i class="fas fa-file-csv me-2 text-success"></i>Raw Records (CSV)
                    </button>
                </li>
            </ul>
        </div>

        <!-- Refresh Button -->
        <button class="btn btn-primary rounded-pill px-3 px-md-4 text-nowrap w-100 js-load-history header-action-flex header-action-btn sa-btn-primary">
            <i class="fas fa-sync-alt me-2"></i>Refresh
        </button>
    </div>
</div>
