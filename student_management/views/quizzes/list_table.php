<?php
/**
 * View Partial: Quizzes List Table & Management Cards (Previous UI Restored)
 */
?>
<div class="custom-table-card">
    <?php if (empty($quizzes)): ?>
        <?php $filtered = $class_filter !== '' || $section_filter !== '' || $filter_dt !== '' || $search_filter !== ''; ?>
        <div class="learn-empty" role="status">
            <i class="fas fa-<?= $filtered ? 'search' : 'clipboard-check' ?>" aria-hidden="true"></i>
            <h4><?= $filtered ? 'No matching quizzes' : 'No quizzes yet' ?></h4>
            <p><?= $filtered ? 'Try a different search or clear the filters.' : 'Create a quiz to start tracking attempts and results.' ?></p>
            <?php if ($filtered): ?>
                <button type="button" class="btn btn-outline-primary rounded-pill px-3 js-clear-learning">Clear filters</button>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="quizTable">
                <thead>
                    <tr>
                        <th class="ps-4 table-primary-col">Quiz details</th>
                        <th>Target</th>
                        <th>Timeline</th>
                        <th class="text-center">Stats</th>
                        <th class="text-center">Status</th>
                        <th class="text-end pe-4">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $colors = ['#f0fdf4', '#eff6ff', '#fef2f2', '#fff7ed', '#f0f9ff'];
                    foreach ($quizzes as $quiz): 
                        $status = 'UPCOMING';
                        $statusClass = 'upcoming';
                        $structureValid = !empty($quiz['structure_valid']);
                        $start = strtotime($quiz['start_time']);
                        $end = strtotime($quiz['end_time']);
                        
                        if (!$structureValid) {
                            $status = 'INTEGRITY HOLD';
                            $statusClass = 'ended';
                        } elseif ((int)($quiz['quiz_upcoming'] ?? 0) === 0 && (int)($quiz['quiz_expired'] ?? 0) === 0) {
                            $status = 'ACTIVE';
                            $statusClass = 'active';
                        } elseif ((int)($quiz['quiz_expired'] ?? 0) === 1) {
                            $status = 'ENDED';
                            $statusClass = 'ended';
                        }

                        $initial = strtoupper(substr($quiz['subject_name'] ?? 'Q', 0, 1));
                        $colorIndex = (crc32($quiz['subject_name'] ?? 'Quiz') % count($colors));
                        $avatarTone = 'avatar-tone-' . abs($colorIndex);
                    ?>
                        <tr class="quiz-item">
                            <td class="ps-4">
                                <div class="d-flex align-items-center">
                                    <div class="subject-avatar <?php echo $avatarTone; ?>">
                                        <?php echo $initial; ?>
                                    </div>
                                    <div>
                                        <div class="fw-bold mb-0 item-title"><?php echo htmlspecialchars($quiz['title']); ?></div>
                                        <div class="text-muted small item-subtitle"><?php echo htmlspecialchars($quiz['subject_name'] ?? 'General'); ?></div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="target-badge">
                                    Class <?php echo htmlspecialchars($quiz['class_name'] ?? ''); ?>
                                </span>
                                <?php if (!empty($quiz['technology_name'])): ?>
                                    <div class="mt-1 small text-primary fw-bold target-meta"><i class="fas fa-graduation-cap me-1"></i><?php echo htmlspecialchars($quiz['technology_name']); ?></div>
                                <?php elseif (!empty($quiz['department_name'])): ?>
                                    <div class="mt-1 small text-info fw-bold target-meta"><i class="fas fa-university me-1"></i><?php echo htmlspecialchars($quiz['department_name']); ?></div>
                                <?php endif; ?>
                                <?php if (!empty($quiz['section'])): ?>
                                    <div class="mt-1 small text-muted opacity-75">Section: <?php echo htmlspecialchars($quiz['section']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="timeline-box">
                                    <div class="d-flex align-items-center gap-2 mb-1 timeline-start">
                                        <i class="far fa-calendar-alt text-primary opacity-50 timeline-icon"></i>
                                        <b><?php echo date('M d, h:i A', $start); ?></b>
                                    </div>
                                    <div class="d-flex align-items-center gap-2 timeline-end">
                                        <i class="fas fa-hourglass-end text-danger opacity-50 timeline-icon"></i>
                                        Ends: <?php echo date('M d, h:i A', $end); ?>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="stat-container">
                                    <div class="stat-item">
                                        <i class="far fa-question-circle text-primary"></i>
                                        <span><b><?php echo intval($quiz['question_count']); ?></b> Questions</span>
                                    </div>
                                    <div class="stat-item">
                                        <i class="far fa-clock text-warning"></i>
                                        <span><b><?php echo intval($quiz['duration_minutes'] ?? 30); ?></b> Mins</span>
                                    </div>
                                </div>
                            </td>
                            <td class="text-center">
                                <span class="status-badge badge-<?php echo $statusClass; ?>">
                                    <?php echo $status; ?>
                                </span>
                            </td>
                            <td class="text-end pe-4">
                                <div class="dropdown">
                                    <button class="btn btn-light btn-sm rounded-circle action-circle-btn border shadow-none" type="button" data-bs-toggle="dropdown" data-bs-boundary="viewport" data-bs-popper-config='{"strategy":"fixed"}'>
                                        <i class="fas fa-ellipsis-v"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg p-2 rounded-4 mt-2 dropdown-min-180">
                                        <li>
                                            <button type="button" class="dropdown-item rounded-2 py-2 js-btn-load-module" data-module="quiz_results.php?quiz_id=<?php echo $quiz['id']; ?>">
                                                <i class="fas fa-chart-bar me-2 text-primary"></i>Results
                                            </button>
                                        </li>
                                        <?php if (!empty($quiz['can_manage']) && $status !== 'ENDED'): ?>
                                            <li>
                                                <button type="button" class="dropdown-item rounded-2 py-2 js-btn-load-module" data-module="create_quiz.php?edit_id=<?php echo $quiz['id']; ?>">
                                                    <i class="fas fa-pen me-2 text-info"></i>Edit
                                                </button>
                                            </li>
                                        <?php endif; ?>
                                        <?php if (!empty($quiz['can_manage'])): ?>
                                            <li><hr class="dropdown-divider"></li>
                                            <li>
                                                <button type="button" class="dropdown-item rounded-2 py-2 text-danger js-btn-delete-quiz" data-id="<?php echo $quiz['id']; ?>" data-title="<?php echo htmlspecialchars($quiz['title']); ?>">
                                                    <i class="fas fa-trash-alt me-2"></i>Delete
                                                </button>
                                            </li>
                                        <?php endif; ?>
                                    </ul>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($total_pages > 1): ?>
            <div class="px-4 py-3 border-top bg-light d-flex justify-content-between align-items-center">
                <div class="text-muted small">
                    Showing <b><?php echo (int)(($current_page - 1) * $limit + 1); ?></b> to <b><?php echo (int)min($current_page * $limit, $total_records); ?></b> of <b><?php echo (int)$total_records; ?></b> entries
                </div>
                <nav>
                    <ul class="pagination pagination-sm mb-0 gap-1">
                        <li class="page-item <?php echo $current_page <= 1 ? 'disabled' : ''; ?>">
                            <button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-btn-quiz-page" data-page="<?php echo (int)($current_page - 1); ?>">
                                <i class="fas fa-chevron-left small"></i>
                            </button>
                        </li>
                        <?php 
                        $start_page = max(1, $current_page - 2);
                        $end_page = min($total_pages, $current_page + 2);
                        for ($i = $start_page; $i <= $end_page; $i++): 
                        ?>
                            <li class="page-item <?php echo $current_page == $i ? 'active' : ''; ?>">
                                <button type="button" class="page-link rounded-2 border-0 shadow-none js-btn-quiz-page <?php echo $current_page == $i ? 'text-white page-link-active-blue' : 'bg-white text-dark'; ?>" data-page="<?php echo (int)$i; ?>"><?php echo (int)$i; ?></button>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?php echo $current_page >= $total_pages ? 'disabled' : ''; ?>">
                            <button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-btn-quiz-page" data-page="<?php echo (int)($current_page + 1); ?>">
                                <i class="fas fa-chevron-right small"></i>
                            </button>
                        </li>
                    </ul>
                </nav>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
