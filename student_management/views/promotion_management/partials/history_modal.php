<?php
/**
 * Promotion Management - Audit & History Logs Modal Partial
 */
defined('APP_SECURE') or define('APP_SECURE', true);
?>
<div class="modal fade" id="promotionHistoryModal" tabindex="-1" aria-labelledby="promotionHistoryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
        <div class="modal-content pm-modal-content">
            <div class="modal-header pm-modal-header bg-light">
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-primary text-white rounded-circle p-2">
                        <i class="ti ti-history fs-5"></i>
                    </span>
                    <div>
                        <h5 class="modal-title fw-bold text-dark mb-0" id="promotionHistoryModalLabel">Promotion &amp; Transition Audit History</h5>
                        <p class="text-muted small mb-0">Historical log of all student promotions, alumni graduations, and re-admissions.</p>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-bold" id="btnRefreshHistory">
                        <i class="ti ti-refresh me-1"></i>Refresh
                    </button>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
            </div>
            <div class="modal-body pm-modal-body p-0">
                <div id="historyLoadingSpinner" class="text-center py-5 d-none">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading history...</span>
                    </div>
                    <div class="text-muted small mt-2">Loading transition history...</div>
                </div>

                <div class="table-responsive" id="historyTableContainer">
                    <table class="table table-hover align-middle mb-0" id="historyLogsTable">
                        <thead class="bg-light text-secondary small fw-bold">
                            <tr>
                                <th style="width: 170px;">Date &amp; Time</th>
                                <th>Student</th>
                                <th>Roll Number</th>
                                <th>Action</th>
                                <th>Transition Details</th>
                                <th>Target Session</th>
                                <th>Executed By</th>
                            </tr>
                        </thead>
                        <tbody id="historyTableBody">
                            <tr>
                                <td colspan="7" class="text-center py-4 text-muted">
                                    Click "Promotion Logs" to load audit history.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer pm-modal-footer bg-light">
                <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
