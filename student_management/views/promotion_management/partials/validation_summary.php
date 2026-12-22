<?php
/**
 * Promotion Management - Validation & Transition Summary Bar Partial
 */
defined('APP_SECURE') or define('APP_SECURE', true);
?>
<div class="pm-summary-bar" id="promotionSummaryBar">
    <div class="pm-summary-left">
        <!-- Selected Count -->
        <div class="pm-selected-count-badge">
            <i class="ti ti-users-group"></i>
            <span id="summarySelectedCount">0</span>
            <span>selected</span>
        </div>

        <!-- Warning Message -->
        <div class="pm-summary-warning d-none" id="summaryWarningMsg" role="status">
            <i class="ti ti-alert-triangle"></i>
            <span id="summaryWarningText">Please select target destination.</span>
        </div>
    </div>

    <div class="pm-summary-right">
        <button type="button" class="pm-btn-execute" id="btnOpenConfirmModal" disabled>
            <i class="ti ti-check"></i>
            <span id="btnExecuteText">Review promotion</span>
        </button>
    </div>
</div>
