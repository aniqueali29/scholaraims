<?php
/**
 * View Partial: Campus Announcements Header & Search Bar
 */
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 gap-3">
    <div>
        <h2 class="head-header d-flex align-items-center gap-3 mb-1 text-nowrap">
            <i class="fas fa-bullhorn text-primary page-title-icon"></i>
            Announcements
        </h2>
        <p class="text-secondary mb-0">Broadcast important updates to students and staff</p>
    </div>
    <div class="pro-search-box">
        <i class="fas fa-search pro-search-icon"></i>
        <input type="text" id="announcementSearch" class="form-control pro-search-input shadow-none" placeholder="Search announcements...">
        <button type="button" class="btn-search-clear" style="display:none;" aria-label="Clear search"><i class="ti ti-x fas fa-times"></i></button>
    </div>
</div>
