<?php
/**
 * View Partial: Campus Announcements Header & Search Bar
 */
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-5 gap-4">
    <div>
        <h2 class="head-header d-flex align-items-center gap-3 mb-1">
            <i class="fas fa-bullhorn text-primary ann-header-icon"></i>
            Announcements
        </h2>
        <p class="text-secondary fw-medium mb-0 ms-1 opacity-75">Broadcast important updates to students and staff</p>
    </div>
    <div class="pro-search-box">
        <i class="fas fa-search pro-search-icon"></i>
        <input type="text" id="announcementSearch" class="form-control pro-search-input shadow-none" placeholder="Search announcements...">
        <button type="button" class="btn-search-clear" style="display:none;" aria-label="Clear search"><i class="ti ti-x fas fa-times"></i></button>
    </div>
</div>
