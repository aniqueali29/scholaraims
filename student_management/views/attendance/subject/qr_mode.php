<?php
/**
 * View Partial: Smart QR Mode Classroom Attendance Session
 * Namespace: views/attendance/subject/qr_mode.php
 */
?>
<div class="tab-pane fade" id="qr-mode">
    <div class="text-center py-2">
            <!-- <div class="mb-4">
                <div class="d-inline-block p-4 rounded-circle bg-light border">
                    <i class="fas fa-qrcode fa-3x text-primary"></i>
                </div>
            </div> -->
        <h4 class="mb-2 fw-bold">Smart QR Attendance</h4>
        <p class="text-muted mb-4">Project the dynamic QR code on the classroom screen. Students scan with their phones to check in instantly.</p>
        
        <!-- Setup Area -->
        <div id="qrSetup" class="d-inline-block text-start bg-white p-4 rounded-4 shadow-sm border" style="max-width: 420px; width: 100%;">
            <div class="mb-3">
                <label class="form-label fw-bold small text-uppercase text-muted">Program / Group</label>
                <select class="form-select rounded-pill" id="qrTech" data-attendance-change="qr-filter">
                    <?php if (!$attendanceService->hasRestrictedTechnologyScope() || count($all_technologies) > 1): ?><option value="0"><?= $attendanceService->hasRestrictedTechnologyScope() ? 'All Assigned Technologies' : 'All Technologies' ?></option><?php endif; ?>
                    <?php foreach ($all_technologies as $tech): ?>
                        <option value="<?php echo $tech['id']; ?>"><?php echo htmlspecialchars($tech['dept_name'] . ' - ' . $tech['tech_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="mb-3">
                <label class="form-label fw-bold small text-uppercase text-muted">Class</label>
                <select class="form-select rounded-pill" id="qrClass" data-attendance-change="qr-filter">
                    <option value="">Select Class</option>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?php echo htmlspecialchars($c); ?>"><?php echo htmlspecialchars($c); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="mb-3">
                <label class="form-label fw-bold small text-uppercase text-muted">Section (Optional)</label>
                <select class="form-select rounded-pill" id="qrSection" data-attendance-change="qr-filter">
                    <option value="">All Sections</option>
                    <?php foreach ($sections as $s): ?>
                        <option value="<?php echo htmlspecialchars($s); ?>"><?php echo htmlspecialchars($s); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="mb-4">
                <label class="form-label fw-bold small text-uppercase text-muted">Shift and subject</label>
                <select class="form-select rounded-pill mb-2" id="qrShift" data-attendance-change="qr-filter" aria-label="Shift">
                    <option value="">Use scheduled shift</option><?php foreach (AcademicShiftService::names($conn, (int)$institution['id']) as $period): ?><option value="<?= htmlspecialchars($period) ?>"><?= htmlspecialchars($period) ?></option><?php endforeach; ?>
                </select>
                <select class="form-select rounded-pill" aria-label="Subject" id="qrSubject">
                    <option value="0">Select subject</option>
                </select>
                <label class="small mt-2 w-100">Lecture start
                    <input type="time" class="form-control rounded-pill" id="qrLecture" data-attendance-change="qr-time">
                    <span class="text-muted">Required for overrides. Scheduled sessions use the timetable.</span>
                </label>
            </div>
            <?php if (!empty($canQrTimetableOverride)): ?>
                <div class="border rounded-3 p-3 mb-3 bg-light">
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" id="qrTimetableOverride" data-attendance-change="qr-override">
                        <label class="form-check-label fw-semibold" for="qrTimetableOverride">Override timetable</label>
                    </div>
                    <input type="text" class="form-control form-control-sm rounded-pill" id="qrOverrideReason" maxlength="255" placeholder="Required reason for override" disabled>
                </div>
            <?php endif; ?>
            <button type="button" class="btn btn-primary w-100 py-2.5 rounded-pill fw-bold shadow-sm" data-attendance-action="start-qr">
                <i class="fas fa-play me-2"></i>Start Session
            </button>
        </div>
        
        <!-- Active Session -->
        <div id="qrActive" class="d-none mt-4">
            <button type="button" id="reviewLecture" class="btn btn-sm btn-outline-primary rounded-pill mb-2" data-attendance-action="review-lecture">Review lecture in Manual Mode</button>
            <p id="qrReview" class="small fw-bold text-center" role="status"></p>
            <div class="row g-4 text-start align-items-stretch">
                <div class="col-lg-5 col-md-12">
                    <div class="glass-panel h-100 text-center d-flex flex-column align-items-center justify-content-center">
                        <h5 class="fw-bold mb-4 text-dark"><i class="fas fa-qrcode me-2 text-primary"></i>Active Session</h5>
                        <div class="bg-white p-3 p-md-4 rounded-4 shadow-sm border position-relative qr-container w-100" style="cursor: pointer; max-width: 280px;" data-attendance-action="toggle-fullscreen-qr" title="Click to Expand into Ultra-HD Projector Mode">
                            <div id="qrcode" class="mb-3" aria-label="Attendance QR Code" role="img"></div>
                            <div class="spinner-border text-primary spinner-border-sm" role="status" id="qrLoader" style="display:none;"></div>
                            <div class="qr-overlay d-flex align-items-center justify-content-center">
                                <i class="fas fa-expand-alt text-white fs-4"></i>
                            </div>
                        </div>
                        <div class="mt-4 w-100">
                            <div class="badge bg-danger rounded-pill px-3 py-2 mb-3">
                                <i class="fas fa-clock me-1"></i> Expires in <span id="timer">30:00</span>
                            </div>
                            <div class="d-flex flex-column gap-2">
                                <button type="button" class="btn btn-absent-action rounded-pill w-100 py-2 shadow-sm" data-attendance-action="mark-remaining" data-mode="qr">
                                    <i class="fas fa-user-xmark me-2"></i> Mark Remaining Absent
                                </button>
                                <button type="button" class="btn btn-light rounded-pill w-100 border" data-attendance-action="stop-session">Stop Session</button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-7 col-md-12">
                    <div class="glass-panel h-100">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h5 class="fw-bold mb-0 text-dark"><i class="fas fa-wifi me-2 text-primary"></i>Live Feed</h5>
                            <span class="badge bg-success rounded-pill" id="liveUserCountBadge">0 Checked In</span>
                        </div>
                        <div class="list-group list-group-flush overflow-auto" style="max-height: 400px;" id="liveUserList">
                            <div class="text-center py-5 text-muted small">
                                <i class="fas fa-ghost me-2"></i>Waiting for students to scan...
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
