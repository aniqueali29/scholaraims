<div class="card border-0 shadow-sm rounded-4 p-4 bg-white mb-4">
    <div class="table-responsive">
        <table class="table table-custom align-middle table-hover mb-0">
            <thead class="bg-light text-muted text-uppercase fs-7">
                <tr>
                    <th class="rounded-start-3 border-0">Assessment Title</th>
                    <th class="border-0">Subject</th>
                    <th class="border-0">Score Obtained</th>
                    <th class="border-0">Percentage</th>
                    <th class="border-0">Result</th>
                    <th class="border-0">Submitted On</th>
                    <th class="rounded-end-3 border-0 text-end pe-3">Review</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($completed_quizzes)): ?>
                    <tr>
                        <td colspan="7" class="text-center py-5 text-muted">
                            <i class="fas fa-history fa-3x mb-3 text-secondary opacity-50"></i>
                            <p class="mb-0">You have not completed any quizzes yet.</p>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($completed_quizzes as $cq): 
                        $pct = (float)$cq['percentage'];
                        $isDisqualified = ($cq['completion_reason'] ?? '') === 'disqualified';
                        $isPassed = !$isDisqualified && ($pct >= (float)$cq['pass_percentage']);
                    ?>
                        <tr>
                            <td>
                                <div class="fw-bold text-dark fs-6"><?php echo htmlspecialchars($cq['title']); ?></div>
                                <small class="text-muted">Total Marks: <?php echo (int)$cq['total_marks']; ?></small>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border rounded-pill px-3 py-1"><?php echo htmlspecialchars($cq['subject_name'] ?? 'General'); ?></span>
                            </td>
                            <td><span class="fw-bold text-dark"><?php echo (float)$cq['score']; ?> / <?php echo (int)$cq['total_marks']; ?></span></td>
                            <td>
                                <div class="fw-bold <?php echo $isPassed ? 'text-success' : 'text-danger'; ?>"><?php echo number_format($pct, 1); ?>%</div>
                            </td>
                            <td>
                                <?php if ($isDisqualified): ?>
                                    <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 rounded-pill px-3 py-1 fw-bold">
                                        <i class="fas fa-ban me-1"></i> Disqualified
                                    </span>
                                <?php elseif ($isPassed): ?>
                                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 rounded-pill px-3 py-1 fw-bold">
                                        <i class="fas fa-check-circle me-1"></i> Passed
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 rounded-pill px-3 py-1 fw-bold">
                                        <i class="fas fa-times-circle me-1"></i> Failed
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="text-muted small">
                                    <i class="far fa-calendar-alt me-1"></i><?php echo !empty($cq['submit_time']) ? date('M d, Y', strtotime($cq['submit_time'])) : '-'; ?>
                                </span>
                            </td>
                            <td class="text-end pe-3">
                                <?php $answersReleased = (int)($cq['answers_released'] ?? 0) === 1; ?>
                                <?php if (!empty($cq['attempt_id']) && $answersReleased): ?>
                                    <a href="#student_quiz_review.php?attempt_id=<?php echo (int)$cq['attempt_id']; ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-semibold js-btn-load-module" data-module="student_quiz_review.php?attempt_id=<?php echo (int)$cq['attempt_id']; ?>">
                                        <i class="fas fa-search-plus me-1"></i> Review
                                    </a>
                                <?php elseif (!empty($cq['attempt_id'])): ?>
                                    <span class="text-muted small" title="Answer review is available after the quiz closes"><i class="fas fa-lock me-1"></i> Locked</span>
                                <?php else: ?>
                                    <span class="text-muted small">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
