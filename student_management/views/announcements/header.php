<header class="comm-heading">
    <div><h2>Announcements</h2><p>Share campus updates with students and staff.</p></div>
    <?php if (checkPermission('announcement_write')): ?>
        <button type="button" class="comm-primary" data-bs-toggle="modal" data-bs-target="#newAnnouncementModal">
            <i class="ti ti-plus"></i> New announcement
        </button>
    <?php endif; ?>
</header>
<div class="comm-notices">
<div class="comm-toolbar">
    <h3><i class="ti ti-speakerphone"></i> Notice board</h3>
<div class="pro-search-box">
    <i class="fas fa-search pro-search-icon"></i>
    <input type="search" id="announcementSearch" class="form-control pro-search-input shadow-none" aria-label="Search announcements" placeholder="Search announcements..." value="<?php echo htmlspecialchars($searchQuery ?? '', ENT_QUOTES, 'UTF-8'); ?>" maxlength="100" autocomplete="off">
    <button type="button" class="btn-search-clear" style="display:none;" aria-label="Clear search"><i class="ti ti-x"></i></button>
</div>
</div>
