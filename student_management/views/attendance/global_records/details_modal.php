<?php
/**
 * View Partial: Global Daily Scan Details Modal (Classic Layout)
 */
?>
<div class="modal fade" id="globalRecordDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-fullscreen-sm-down">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header border-bottom p-4">
                <div>
                    <h5 class="modal-title fw-bold" id="detail-title">Session Details</h5>
                    <p class="text-muted small mb-0" id="detail-subtitle">--</p>
                </div>
                <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <div class="p-3 bg-light border-bottom d-flex justify-content-around gap-2 text-center">
                    <div>
                        <div class="small text-muted mb-1">Present</div>
                        <div class="badge bg-success rounded-pill px-3" id="detail-present">0</div>
                    </div>
                    <div>
                        <div class="small text-muted mb-1">Absent</div>
                        <div class="badge bg-danger rounded-pill px-3" id="detail-absent">0</div>
                    </div>
                    <div>
                        <div class="small text-muted mb-1">Late</div>
                        <div class="badge bg-warning rounded-pill px-3" id="detail-late">0</div>
                    </div>
                </div>
                <div class="table-responsive attendance-detail-table-wrap">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="bg-white sticky-top">
                            <tr class="small text-uppercase text-muted">
                                <th class="ps-4">Student Name</th>
                                <th>Roll No</th>
                                <th>Check-in / Check-out</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody id="detail-body">
                            <!-- Populated dynamically via JS -->
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer border-top bg-light p-3">
                <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
