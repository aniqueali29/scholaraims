<div class="row g-4 mb-4">
    <!-- Subject Details Table -->
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm rounded-4 p-4 h-100 bg-white">
            <h5 class="fw-bold text-dark mb-3">Academic Performance by Subject</h5>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bg-light">
                        <tr>
                            <th class="border-0">Subject</th>
                            <th class="border-0 text-center">Exams</th>
                            <th class="border-0 text-center">Average</th>
                            <th class="border-0 text-center">Min/Max</th>
                            <th class="border-0 text-end">Grade</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($dossier['subject_perf'])): ?>
                            <tr><td colspan="5" class="text-center py-4 text-muted">No academic records found</td></tr>
                        <?php else: ?>
                            <?php foreach ($dossier['subject_perf'] as $sp): 
                                $avg = (float)$sp['avg_percentage'];
                                $grade = 'F'; $grade_class = 'danger';
                                if ($avg >= 90) { $grade = 'A+'; $grade_class = 'success'; }
                                elseif ($avg >= 80) { $grade = 'A'; $grade_class = 'success'; }
                                elseif ($avg >= 70) { $grade = 'B'; $grade_class = 'primary'; }
                                elseif ($avg >= 60) { $grade = 'C'; $grade_class = 'info'; }
                                elseif ($avg >= 50) { $grade = 'D'; $grade_class = 'warning'; }
                            ?>
                                <tr>
                                    <td class="fw-bold text-dark"><?php echo htmlspecialchars($sp['subject_name']); ?></td>
                                    <td class="text-center"><span class="badge bg-light text-dark border"><?php echo (int)$sp['exam_count']; ?></span></td>
                                    <td class="text-center fw-bold"><?php echo number_format($avg, 1); ?>%</td>
                                    <td class="text-center small text-muted"><?php echo number_format((float)$sp['min_percentage'], 0); ?>% - <?php echo number_format((float)$sp['max_percentage'], 0); ?>%</td>
                                    <td class="text-end">
                                        <span class="badge bg-<?php echo $grade_class; ?> bg-opacity-10 text-<?php echo $grade_class; ?> border border-<?php echo $grade_class; ?> border-opacity-25 rounded-pill px-3 py-1">
                                            <?php echo $grade; ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Timeline Trend -->
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm rounded-4 p-4 h-100 bg-white">
            <h5 class="fw-bold text-dark mb-3">Academic Timeline Trend</h5>
            <?php if (empty($dossier['trend_data'])): ?>
                <div class="student-empty-state">
                    <div class="empty-icon-circle">
                        <i class="fas fa-chart-line"></i>
                    </div>
                    <div class="empty-title">No Timeline History</div>
                    <p class="empty-desc">Chronological assessment trends will map out here as exams are completed over time.</p>
                </div>
            <?php else: ?>
                <div class="chart-container flex-grow-1 position-relative" style="min-height: 250px;">
                    <canvas id="performanceTrendChart"
                            data-labels="<?php echo htmlspecialchars(json_encode($dossier['trend_labels']), ENT_QUOTES, 'UTF-8'); ?>"
                            data-scores="<?php echo htmlspecialchars(json_encode($dossier['trend_data']), ENT_QUOTES, 'UTF-8'); ?>"
                            data-names="<?php echo htmlspecialchars(json_encode($dossier['trend_names']), ENT_QUOTES, 'UTF-8'); ?>">
                    </canvas>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
