<?php
/**
 * ScholarAIMS - Student Performance Portal Layout Partial
 * 
 * Variables expected:
 * - $class_name (string)
 * - $weighted_index (float)
 * - $exam_avg (float)
 * - $quiz_avg (float)
 * - $hw_avg (float)
 * - $chart_data (array with labels & data)
 * - $exams (array)
 */
?>
<div class="student-performance-page">
<!-- Breadcrumb -->
<div class="row mb-4">
    <div class="col-12">
        <div class="d-flex align-items-center text-muted small mb-2">
            <i class="fas fa-home me-2"></i> Home 
            <i class="fas fa-chevron-right mx-2 performance-breadcrumb-icon"></i> <?php echo htmlspecialchars($class_name); ?>
            <i class="fas fa-chevron-right mx-2 performance-breadcrumb-icon"></i> Performance
        </div>
    </div>
</div>

<!-- Performance Summary Engine Grid -->
<div class="row g-3 mb-4">
    <div class="col-6">
        <div class="stat-card">
            <div>
                <div class="stat-number"><?php echo round($weighted_index, 1); ?>%</div>
                <div class="stat-label">Weighted Index</div>
            </div>
            <div class="icon-circle bg-primary bg-opacity-10 text-primary">
                <i class="fas fa-star"></i>
            </div>
        </div>
    </div>
    <div class="col-6">
        <div class="stat-card">
            <div>
                <div class="stat-number"><?php echo round($exam_avg, 1); ?>%</div>
                <div class="stat-label">Exam Average</div>
            </div>
            <div class="icon-circle bg-info bg-opacity-10 text-info">
                <i class="fas fa-graduation-cap"></i>
            </div>
        </div>
    </div>
    <div class="col-6">
        <div class="stat-card">
            <div>
                <div class="stat-number"><?php echo round($quiz_avg, 1); ?>%</div>
                <div class="stat-label">Quiz Average</div>
            </div>
            <div class="icon-circle bg-success bg-opacity-10 text-success">
                <i class="fas fa-bolt"></i>
            </div>
        </div>
    </div>
    <div class="col-6">
        <div class="stat-card">
            <div>
                <div class="stat-number"><?php echo round($hw_avg, 1); ?>%</div>
                <div class="stat-label">Assignment Avg</div>
            </div>
            <div class="icon-circle bg-purple bg-opacity-10 text-purple performance-purple-icon">
                <i class="fas fa-list-ul"></i>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <!-- Chart Section -->
    <div class="col-lg-12 grid-margin stretch-card">
        <div class="card border rounded-4">
            <div class="card-body p-4">
                <h4 class="card-title fw-bold mb-1 performance-section-title">Performance Analysis</h4>
                <p class="card-description text-muted small mb-4">Average score per subject</p>
                <div class="chart-container">
                    <canvas id="studentPerfChart" data-labels="<?php echo htmlspecialchars(json_encode($chart_data['labels'] ?? []), ENT_QUOTES); ?>" data-values="<?php echo htmlspecialchars(json_encode($chart_data['data'] ?? []), ENT_QUOTES); ?>"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <?php require __DIR__.'/published_exams.php'; ?>
    <!-- Exam History -->
    <div class="col-lg-12 grid-margin stretch-card">
        <div class="card border rounded-4">
            <div class="card-body p-4">
                <h4 class="card-title fw-bold mb-4 performance-section-title">Exam History</h4>
                <div class="table-responsive performance-table-responsive">
                    <table class="table performance-table">
                        <thead>
                            <tr class="text-muted">
                                <th class="fw-normal border-0 ps-0">Date</th>
                                <th class="fw-normal border-0">Subject</th>
                                <th class="fw-normal border-0 text-center">Grade</th>
                                <th class="fw-normal border-0 text-end pe-0">Score</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(empty($exams)): ?>
                                <tr><td colspan="4" class="text-center py-4 text-muted">No exam records found.</td></tr>
                            <?php else: ?>
                                <?php foreach($exams as $ex): 
                                    $gd = PerformanceService::getGradeDetails($ex['percentage'] ?? null);
                                    $grade = $gd['grade'];
                                    $gradeClass = $gd['class'];
                                ?>
                                <tr>
                                    <td class="ps-0 py-3">
                                        <div class="fw-bold text-dark performance-main-text"><?php echo date('M d', strtotime($ex['exam_date'])); ?></div>
                                        <div class="text-muted small performance-sub-text"><?php echo date('Y', strtotime($ex['exam_date'])); ?></div>
                                    </td>
                                    <td class="py-3">
                                        <div class="fw-bold text-dark performance-main-text"><?php echo htmlspecialchars($ex['subject_name']); ?></div>
                                        <div class="text-muted small text-truncate performance-sub-text performance-exam-type"><?php echo htmlspecialchars($ex['exam_type']); ?></div>
                                    </td>
                                    <td class="text-center py-3">
                                        <span class="badge rounded-pill performance-grade <?php echo $gradeClass; ?>">
                                            <?php echo $grade; ?>
                                        </span>
                                    </td>
                                    <td class="text-end pe-0 py-3">
                                        <div class="fw-bold text-dark performance-main-text"><?php echo $ex['marks']; ?>/<?php echo $ex['max_marks']; ?></div>
                                        <div class="text-muted small performance-sub-text"><?php echo round($ex['percentage'], 0); ?>%</div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="assets/js/student_performance.js?v=<?= getAssetVersion() ?>"></script>
</div>
