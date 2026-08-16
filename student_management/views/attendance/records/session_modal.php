<?php
/**
 * View Partial: Attendance Records Session Details Modal
 */
?>
<div class="modal fade" id="recordDetailsModal" tabindex="-1" aria-hidden="true">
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
                
                <!-- Modal Filters -->
                <div class="px-3 py-3 bg-white border-bottom">
                    <div class="row g-2 align-items-center">
                        <div class="col-12 col-md">
                            <div class="position-relative d-flex align-items-center">
                                <i class="fas fa-search position-absolute text-muted" style="left: 12px; top: 50%; transform: translateY(-50%); font-size: 0.8rem; z-index: 5; pointer-events: none;"></i>
                                <input type="text" id="modal-search" class="form-control bg-light border-0 shadow-none js-filter-modal-table search-input-clearable" placeholder="Search student..." style="padding-left: 32px; padding-right: 32px; border-radius: 50px; font-size: 0.82rem; height: 34px;">
                            </div>
                        </div>
                        <div class="col-6 col-md-auto">
                            <select id="modal-filter-status" class="form-select form-select-sm rounded-pill border-light bg-light fw-bold text-muted w-100 js-filter-modal-table">
                                <option value="">All Status</option>
                                <option value="present">Present</option>
                                <option value="absent">Absent</option>
                                <option value="late">Late</option>
                                <option value="excused">Excused</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-auto">
                            <select id="modal-filter-technology" class="form-select form-select-sm rounded-pill border-light bg-light fw-bold text-muted w-100 js-filter-modal-table">
                                <option value="0">All Technologies</option>
                                <?php foreach($technologies as $tech): ?>
                                    <option value="<?php echo $tech['id']; ?>">
                                        <?php echo htmlspecialchars($tech['tech_name'] ?? $tech['name'] ?? ''); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-6 col-md-auto">
                            <select id="modal-filter-subject" class="form-select form-select-sm rounded-pill border-light bg-light fw-bold text-muted w-100 js-filter-modal-table">
                                <option value="">All Subjects</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="table-responsive attendance-detail-table-wrap">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="bg-white sticky-top">
                            <tr class="small text-uppercase text-muted">
                                <th class="ps-4">Student Name</th>
                                <th>Roll No</th>
                                <th>Subject</th>
                                <th>Status</th>
                                <th class="ps-4">Check-in</th>
                            </tr>
                        </thead>
                        <tbody id="detail-body">
                            <!-- Populated dynamically -->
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
