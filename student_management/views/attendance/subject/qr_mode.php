<?php
/**
 * View Partial: Smart QR Mode Classroom Attendance Session
 * Namespace: views/attendance/subject/qr_mode.php
 */
?>
<div class="tab-pane fade" id="qr-mode">
    <div>
        <div id="qrSetup">
            <h3 class="lecture-title">QR attendance</h3>
            <p class="lecture-description">Choose a lecture, then display its QR code for students to scan.</p>
            <div class="lecture-fields">
                <div>
                    <label for="qrTech">Technology</label>
                    <select class="form-select" id="qrTech" data-attendance-change="qr-filter">
                        <?php if (!$attendanceService->hasRestrictedTechnologyScope() || count($all_technologies) > 1): ?><option value="0"><?= $attendanceService->hasRestrictedTechnologyScope() ? 'All Assigned Technologies' : 'All Technologies' ?></option><?php endif; ?>
                        <?php foreach ($all_technologies as $tech): ?>
                            <option value="<?php echo $tech['id']; ?>"><?php echo htmlspecialchars($tech['dept_name'] . ' - ' . $tech['tech_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="qrClass">Class</label>
                    <select class="form-select" id="qrClass" data-attendance-change="qr-filter">
                        <option value="">Select Class</option>
                        <?php foreach ($classes as $c): ?>
                            <option value="<?php echo htmlspecialchars($c); ?>"><?php echo htmlspecialchars($c); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="qrSection">Section (optional)</label>
                    <select class="form-select" id="qrSection" data-attendance-change="qr-filter">
                        <option value="">All Sections</option>
                        <?php foreach ($sections as $s): ?>
                            <option value="<?php echo htmlspecialchars($s); ?>"><?php echo htmlspecialchars($s); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="qrShift">Shift</label>
                    <select class="form-select" id="qrShift" data-attendance-change="qr-filter" aria-label="Shift">
                        <option value="">Use scheduled shift</option><?php foreach (AcademicShiftService::names($conn, (int)$institution['id']) as $period): ?><option value="<?= htmlspecialchars($period) ?>"><?= htmlspecialchars($period) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="qrSubject">Subject</label>
                    <select class="form-select" aria-label="Subject" id="qrSubject">
                        <option value="0">Select subject</option>
                    </select>
                </div>
                <div>
                    <label for="qrLecture">Lecture start</label>
                    <input type="time" class="form-control" id="qrLecture" data-attendance-change="qr-time" aria-describedby="qrTimeHelp">
                </div>
            </div>
            <p class="lecture-note" id="qrTimeHelp"><i class="ti ti-clock" aria-hidden="true"></i>Scheduled lectures use the timetable. Enter a start time for an override.</p>
            <?php if (!empty($canQrTimetableOverride)): ?>
                <div class="qr-override">
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" id="qrTimetableOverride" data-attendance-change="qr-override">
                        <label class="form-check-label fw-semibold" for="qrTimetableOverride">Override timetable</label>
                    </div>
                    <input type="text" class="form-control form-control-sm rounded-pill" id="qrOverrideReason" aria-label="Reason for timetable override" maxlength="255" placeholder="Required reason for override" disabled>
                </div>
            <?php endif; ?>
            <button type="button" class="btn btn-primary qr-start" data-attendance-action="start-qr">
                <i class="fas fa-play me-2"></i>Start session
            </button>
        </div>
        
        <!-- Active Session -->
        <div id="qrActive" class="d-none text-center">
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
