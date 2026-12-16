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
    'subtitle' => 'Program settings apply across sessions. Enrollment, reservations and subject attendance reflect ' . ($program_session > 0 ? 'the selected session.' : 'all sessions combined.'),
    'actions' => $departmentsHeaderActions,
]);
