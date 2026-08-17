<?php
/**
 * Student 360 Profile - Attendance Visuals & Recent Logs Partial
 */
?>
<div class="row g-4 mb-4">
    <!-- Attendance Doughnut Chart Card -->
    <div class="col-md-5">
        <div class="glass-panel h-100">
            <h5 class="mb-4 text-dark fw-bold"><i class="fas fa-chart-pie me-2 text-primary"></i>Attendance Overview</h5>
            <div class="chart-container student-chart-sm">
                <?php if (($attendance_stats['total_days'] ?? 0) == 0): ?>
                    <div class="d-flex align-items-center justify-content-center h-100 flex-column text-muted">
                        <i class="fas fa-chart-pie fa-3x mb-3 opacity-25"></i>
                        <p class="fw-bold">No attendance data yet.</p>
                    </div>
                <?php else: ?>
                    <canvas id="attendanceChart_v2"></canvas>
                <?php endif; ?>
            </div>
            <div class="mt-4 text-center">
                <div class="row text-center g-2">
                    <div class="col-6">
                        <div class="p-2 border rounded bg-white shadow-sm">
                            <div class="fw-bold text-theme-success fs-5"><?= $attendance_stats['present'] ?? 0; ?></div>
                            <div class="small text-secondary fw-bold">Present</div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-2 border rounded bg-white shadow-sm">
                            <div class="fw-bold text-theme-danger fs-5"><?= $attendance_stats['absent'] ?? 0; ?></div>
                            <div class="small text-secondary fw-bold">Absent</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Recent Attendance Table Card -->
    <div class="col-md-7">
        <div class="glass-panel h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="mb-0 text-dark fw-bold"><i class="fas fa-history me-2 text-primary"></i>Recent Attendance</h5>
                <span class="badge bg-white text-dark border shadow-sm">Last 30 Days</span>
            </div>
            <?php if (empty($recent_attendance)): ?>
                <p class="text-muted text-center py-4">No attendance records found.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-borderless align-middle mb-0">
                        <thead class="text-secondary small border-bottom fw-bold">
                            <tr>
                                <th>Date</th>
                                <th>Status</th>
                                <th class="text-end">Time</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (array_slice($recent_attendance, 0, 8) as $att): ?>
                                <?php
                                    $attStatus = strtolower((string)($att['status'] ?? ''));
                                    $allowedStatuses = ['present', 'absent', 'late', 'excused'];
                                    $attStatusClass = in_array($attStatus, $allowedStatuses, true) ? $attStatus : 'unknown';
                                ?>
                                <tr class="student-table-row">
                                    <td class="py-3 fw-bold text-dark"><?= date('M d, Y', strtotime($att['date'])); ?></td>
                                    <td class="py-3">
                                        <span class="attendance-badge badge-<?= htmlspecialchars($attStatusClass, ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php if($attStatus === 'present') echo '<i class="fas fa-check-circle"></i>'; ?>
                                            <?php if($attStatus === 'absent') echo '<i class="fas fa-times-circle"></i>'; ?>
                                            <?php if($attStatus === 'late') echo '<i class="fas fa-clock"></i>'; ?>
                                            <?php if($attStatus === 'excused') echo '<i class="fas fa-file-medical"></i>'; ?>
                                            <?= htmlspecialchars(ucfirst($attStatusClass), ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td class="text-end text-muted small py-3 fw-bold">
                                        <?= $att['check_in_time'] ? date('h:i A', strtotime($att['check_in_time'])) : '-'; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
