<?php
/**
 * View Partial: Campus Announcements Header & Search Bar
 */
require_once __DIR__ . '/../layout/page_header.php';

ob_start();
?>
<div class="pro-search-box">
    <i class="fas fa-search pro-search-icon"></i>
    <input type="search" id="announcementSearch" class="form-control pro-search-input shadow-none" placeholder="Search announcements..." value="<?php echo htmlspecialchars($searchQuery ?? '', ENT_QUOTES, 'UTF-8'); ?>" maxlength="100" autocomplete="off">
    <button type="button" class="btn-search-clear" style="display:none;" aria-label="Clear search"><i class="ti ti-x fas fa-times"></i></button>
</div>
<?php
$announcementsHeaderActions = ob_get_clean();

renderPageHeader([
    'icon' => 'fas fa-bullhorn',
    'title' => 'Announcements',
    'subtitle' => 'Broadcast important updates to students and staff',
    'actions' => $announcementsHeaderActions,
]);
