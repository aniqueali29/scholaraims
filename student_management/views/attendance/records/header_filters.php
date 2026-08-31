<?php
/**
 * View Partial: Attendance Records Classic Header (Responsive)
 */
require_once __DIR__ . '/../../layout/page_header.php';

ob_start();
?>
<div class="d-flex flex-nowrap gap-2 align-items-center">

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
    <!-- Mobile Filter Drawer Button -->
    <button class="btn btn-outline-primary rounded-pill px-3 d-lg-none flex-shrink-0 mobile-icon-btn" style="min-width: 0;" type="button" data-bs-toggle="offcanvas" data-bs-target="#filterSidebar" aria-controls="filterSidebar" title="Filters">
        <i class="fas fa-filter me-0 me-md-2"></i><span class="d-none d-md-inline">Filters</span>
    </button>

    <!-- Refresh Button -->
    <button class="btn btn-primary rounded-pill px-3 px-md-4 text-nowrap js-load-history sa-btn-primary flex-shrink-0 mobile-icon-btn" style="min-width: 0;" title="Refresh">
        <i class="fas fa-sync-alt me-0 me-md-2"></i><span class="d-none d-md-inline">Refresh</span>
    </button>
</div>
<?php
$attendanceHeaderActions = ob_get_clean();

renderPageHeader([
    'icon' => 'fas fa-calendar-check',
    'title' => 'Subject Attendance Records',
    'subtitle' => 'View and analyze historical attendance data',
    'actions' => $attendanceHeaderActions,
]);
