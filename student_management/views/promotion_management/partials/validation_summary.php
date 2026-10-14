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
            <span>Selected</span>
        </div>

        <!-- Transition Flow Display -->
        <div class="pm-transition-flow" id="summaryTransitionFlow">
            <span class="pm-transition-pill" id="summaryFromBadge">Source Pool</span>
            <span class="pm-transition-arrow"><i class="ti ti-arrow-right"></i></span>
            <span class="pm-transition-pill pm-transition-target" id="summaryToBadge">Select Target Class</span>
        </div>

        <!-- Session Transition Badge -->
        <div class="badge bg-secondary text-white px-3 py-2 rounded-pill small" id="summarySessionBadge">
            Session: Current
        </div>

        <!-- Warning Message -->
        <div class="pm-summary-warning d-none" id="summaryWarningMsg">
            <i class="ti ti-alert-triangle"></i>
            <span id="summaryWarningText">Please select target destination.</span>
        </div>
    </div>

    <div class="pm-summary-right">
        <button type="button" class="pm-btn-execute" id="btnOpenConfirmModal" disabled>
            <i class="ti ti-check"></i>
            <span id="btnExecuteText">Execute Transition</span>
        </button>
    </div>
</div>
