<?php
/**
 * View Partial: Academic Programs Header & Action Bar
 */
require_once __DIR__ . '/../layout/page_header.php';

ob_start();
?>
<button class="btn btn-primary rounded-pill px-3 px-md-4 text-nowrap shadow-sm" data-bs-toggle="modal" data-bs-target="#addDeptModal" style="min-width: 120px;">
    <i class="fas fa-plus me-2"></i>New Program Group
</button>
<?php
$departmentsHeaderActions = ob_get_clean();

renderPageHeader([
    'icon' => 'fas fa-sitemap',
    'title' => 'Academic Programs',
    'subtitle' => $program_session > 0 ? 'Annual capacity covers Year 1 enrollment and reservations for the selected session.' : 'No active session. Select an academic session to view annual intake.',
    'actions' => $departmentsHeaderActions,
]);
