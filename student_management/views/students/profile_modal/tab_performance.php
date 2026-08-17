<?php
/**
 * Student 360 Profile - Academic Performance & Exam Results Partial
 */
?>
<div class="row g-4 mb-4">
    <!-- Subject Performance Bar Chart -->
    <div class="col-md-6">
        <div class="glass-panel h-100">
            <h5 class="mb-4 text-dark fw-bold"><i class="fas fa-chart-bar me-2 text-primary"></i>Subject Performance</h5>
            <div class="chart-container">
                <?php if (empty($subject_perf)): ?>
                    <div class="d-flex align-items-center justify-content-center h-100 flex-column text-muted">
                        <i class="fas fa-chart-bar fa-3x mb-3 opacity-25"></i>
                        <p class="fw-bold">No exam data available yet.</p>
                    </div>
                <?php else: ?>
                    <canvas id="performanceChart_v2"></canvas>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Academic Progress & Recent Results -->
    <div class="col-md-6">
        <div class="glass-panel h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="mb-0 text-dark fw-bold"><i class="fas fa-graduation-cap me-2 text-primary"></i>Academic Performance</h5>
            </div>
            <?php if (empty($subject_perf)): ?>
                <p class="text-muted text-center py-4">No performance records found.</p>
            <?php else: ?>
                <div class="d-flex flex-column gap-3 mb-4">
                    <?php foreach (array_slice($subject_perf, 0, 3) as $idx => $subj): ?>
                        <div class="p-3 bg-white rounded-3 border">
                            <div class="d-flex justify-content-between mb-1">
                                <span class="fw-bold text-dark"><?= htmlspecialchars($subj['subject_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <span class="fw-bold text-theme-primary"><?= number_format($subj['avg_percentage'], 1); ?>%</span>
                            </div>
                            <div class="custom-progress">
                                <div class="custom-progress-bar student-subject-progress-<?= (int)$idx ?>"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="d-flex justify-content-between align-items-center mb-3 pt-3 border-top">
                <h5 class="mb-0 text-dark fw-bold"><i class="fas fa-file-signature me-2 text-primary"></i>Recent Exam Results</h5>
            </div>
            <?php if (empty($recent_performance)): ?>
                <p class="text-muted text-center">No recent exams found.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-borderless align-middle mb-0">
                        <thead class="text-secondary small border-bottom fw-bold">
                            <tr>
                                <th>Exam</th>
                                <th>Subject</th>
                                <th class="text-end">Score</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (array_slice($recent_performance, 0, 5) as $res): ?>
                                <tr class="student-table-row">
                                    <td class="py-2 text-dark small fw-bold"><?= date('M d', strtotime($res['exam_date'])); ?></td>
                                    <td class="py-2 text-muted small"><?= htmlspecialchars($res['subject_name']); ?></td>
                                    <td class="py-2 text-end">
                                        <span class="badge <?= $res['percentage'] >= 50 ? 'bg-success' : 'bg-danger'; ?> bg-opacity-10 text-<?= $res['percentage'] >= 50 ? 'success' : 'danger'; ?> border-<?= $res['percentage'] >= 50 ? 'success' : 'danger'; ?> border">
                                            <?= number_format($res['percentage'], 0); ?>%
                                        </span>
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
