<?php
/**
 * View Partial: Academic Departments Header & Action Bar
 */
require_once __DIR__ . '/../layout/page_header.php';

ob_start();
?>
<button class="btn btn-primary rounded-pill px-3 px-md-4 text-nowrap shadow-sm" data-bs-toggle="modal" data-bs-target="#addDeptModal" style="min-width: 120px;">
    <i class="fas fa-plus me-2"></i>New Department
</button>
<?php
$departmentsHeaderActions = ob_get_clean();

renderPageHeader([
    'icon' => 'fas fa-sitemap',
    'title' => 'Academic Departments',
    'subtitle' => 'Global: Applies to all academic sessions',
    'actions' => $departmentsHeaderActions,
]);
