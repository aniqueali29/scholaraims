<?php
/**
 * View Partial: Real-time Live Scans Log Table
 */
?>
<div class="col-lg-7" style="min-width: 0;">
    <div class="card shadow-sm border-0 rounded-4 h-100 overflow-hidden">
        <div class="card-header bg-white border-bottom-0 pt-4 pb-0 px-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h5 class="fw-bold text-dark mb-0">
                <?php echo ($selected_date === date('Y-m-d')) ? "Today's" : date('M j, Y', strtotime($selected_date)); ?> Live Scans
            </h5>
            <div class="logs-header-actions d-flex align-items-center gap-2">
                <div class="position-relative d-flex align-items-center logs-search-wrap">
                    <i class="fas fa-search position-absolute text-muted" style="left: 12px; top: 50%; transform: translateY(-50%); font-size: 0.8rem; z-index: 5; pointer-events: none;"></i>
                    <input type="text" id="logSearchInput" class="form-control bg-light border-0 shadow-none search-input-clearable" placeholder="Search logs..." data-global-attendance-keyup="log-search" style="padding-left: 32px; padding-right: 32px; height: 34px; border-radius: 50px; font-size: 0.82rem; width: 100%;">
                    <button type="button" class="btn-search-clear" style="display:none;" aria-label="Clear search"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="display:block;pointer-events:none;"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg></button>
                </div>
                <button type="button" class="btn btn-sm btn-light text-primary fw-bold rounded-pill logs-refresh-btn" data-global-attendance-action="refresh-logs">
                    <i class="fas fa-sync-alt me-1"></i> Refresh
                </button>
            </div>
        </div>
        <div class="card-body p-0 mt-3">
            <div class="table-responsive scrollable-logs">
                <table class="table logs-table mb-0" id="kioskLogsTable">
                    <thead>
                        <tr>
                            <th class="ps-4">Student</th>
                            <th>Class / Program</th>
                            <th>Check In</th>
                            <th>Check Out</th>
                            <th class="pe-4 text-end"><?php if (!empty($canConfigureAttendance)): ?><i class="fas fa-tools"></i><?php endif; ?></th>
                        </tr>
                    </thead>
                    <tbody id="logsTableBody" data-initial-loading="1">
                        <tr><td colspan="5" class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin me-2"></i>Loading scans...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
        <!-- Pagination Container -->
        <div id="logsPagination" class="px-4 py-3 border-top bg-light d-flex justify-content-between align-items-center" style="display: none !important; border-bottom-left-radius: 16px; border-bottom-right-radius: 16px;">
        </div>
    </div>
</div>
