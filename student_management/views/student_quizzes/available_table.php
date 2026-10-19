<div class="card border-0 shadow-sm rounded-4 p-4 bg-white mb-4">
    <!-- Info Alert Box -->
    <div class="alert alert-info border-0 rounded-4 p-3 d-flex align-items-center mb-4 quiz-alert-box">
        <i class="fas fa-info-circle fa-2x me-3 text-info"></i>
        <div>
            <h6 class="fw-bold mb-1">Important Examination Information</h6>
            <p class="small mb-0 text-muted">
                Each assessment must be finished in one continuous session. Full-screen mode is enforced, and tab switching will be flagged as an anti-cheating violation. Ensure a stable internet connection before starting.
            </p>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-custom align-middle table-hover mb-0">
            <thead class="bg-light text-muted text-uppercase fs-7">
                <tr>
                    <th class="rounded-start-3 border-0">Quiz / Assessment</th>
                    <th class="border-0">Subject</th>
                    <th class="border-0">Questions</th>
                    <th class="border-0">Duration</th>
                    <th class="border-0">Window</th>
                    <th class="border-0">Status</th>
                    <th class="rounded-end-3 border-0 text-end pe-3">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($available_quizzes)): ?>
                    <tr>
                        <td colspan="7" class="text-center py-5 text-muted">
                            <i class="fas fa-clipboard-check fa-3x mb-3 text-secondary opacity-50"></i>
                            <p class="mb-0">You're all caught up! No active quizzes or exams scheduled for you right now.</p>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($available_quizzes as $q): 
                        $status = $q['attempt_status'];
                        $displayStatus = (string)($q['display_status'] ?? '');
                        $start = strtotime($q['start_time']);
                        $end = strtotime($q['end_time']);
                        $isOpen = $displayStatus === 'Available';
                        $isUpcoming = $displayStatus === 'Upcoming';
                        $isExpired = in_array($displayStatus, ['Expired', 'Missed'], true);
                    ?>
                        <tr>
                            <td>
                                <div class="fw-bold text-dark fs-6"><?php echo htmlspecialchars($q['title']); ?></div>
                                <small class="text-muted"><?php echo (int)$q['total_marks']; ?> Total Marks (Passing: <?php echo (int)$q['pass_marks']; ?>)</small>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border rounded-pill px-3 py-1"><?php echo htmlspecialchars($q['subject_name'] ?? 'General'); ?></span>
                            </td>
                            <td><span class="text-secondary fw-semibold"><?php echo (int)$q['total_questions']; ?> MCQs</span></td>
                            <td><span class="text-secondary"><i class="far fa-clock me-1"></i><?php echo (int)$q['duration_minutes']; ?> mins</span></td>
                            <td>
                                <div class="text-muted small">
                                    <div><i class="fas fa-play text-success me-1"></i><?php echo date('M d, h:i A', $start); ?></div>
                                    <div><i class="fas fa-stop text-danger me-1"></i><?php echo date('M d, h:i A', $end); ?></div>
                                </div>
                            </td>
                            <td>
                                <?php if ($displayStatus === 'Resume'): ?>
                                    <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25 rounded-pill px-3 py-1 fw-bold">In Progress</span>
                                <?php elseif ($isUpcoming): ?>
                                    <span class="badge bg-secondary bg-opacity-10 text-secondary border rounded-pill px-3 py-1">Upcoming</span>
                                <?php elseif ($isExpired): ?>
                                    <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 rounded-pill px-3 py-1">Expired</span>
                                <?php else: ?>
                                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 rounded-pill px-3 py-1">Active Now</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end pe-3">
                                <?php if ($displayStatus === 'Resume'): ?>
                                    <a href="<?php echo htmlspecialchars(getAppBaseUrl() . 'take-quiz?token=' . rawurlencode((string)$q['token']), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-warning rounded-pill px-3 fw-bold shadow-sm">
                                        <i class="fas fa-redo me-1"></i> Resume
                                    </a>
                                <?php elseif ($isOpen): ?>
                                    <form method="post" action="<?php echo htmlspecialchars(getAppBaseUrl() . 'take-quiz', ENT_QUOTES, 'UTF-8'); ?>" class="d-inline">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                                        <input type="hidden" name="action" value="start_quiz">
                                        <input type="hidden" name="token" value="<?php echo htmlspecialchars((string)$q['token'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <button type="submit" class="btn btn-sm btn-primary rounded-pill px-3 fw-bold shadow-sm">
                                            <i class="fas fa-play me-1"></i> Start
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <button class="btn btn-sm btn-light border rounded-pill px-3 text-muted" disabled>
                                        <i class="fas fa-lock me-1"></i> Locked
                                    </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
