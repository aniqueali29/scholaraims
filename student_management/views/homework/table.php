<?php
/**
 * View Partial: Homework Assignments Table & Pagination
 */
?>
<div class="custom-table-card">
    <?php if (empty($homework_list)): ?>
        <?php $filtered = $class_filter !== '' || $section_filter !== '' || $filter_dt !== '' || $search_filter !== ''; ?>
        <div class="learn-empty" role="status">
            <i class="fas fa-<?= $filtered ? 'search' : 'book-reader' ?>" aria-hidden="true"></i>
            <h4><?= $filtered ? 'No matching assignments' : 'No assignments yet' ?></h4>
            <p><?= $filtered ? 'Try a different search or clear the filters.' : 'Create an assignment to start tracking submissions.' ?></p>
            <?php if ($filtered): ?>
                <button type="button" class="btn btn-outline-primary rounded-pill px-3 js-clear-learning">Clear filters</button>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="homeworkTable">
                <thead>
                    <tr>
                        <th class="ps-4" style="width: 25%;">Assignment details</th>
                        <th>Target</th>
                        <th>Timeline</th>
                        <th class="text-center">Stats</th>
                        <th class="text-center">Status</th>
                        <th class="text-end pe-4">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($homework_list as $hw): 
                        $due_time = strtotime($hw['due_date']);
                        $due_end = strtotime($hw['due_date'] . ' 23:59:59');
                        $now = time();
                        $today_str = date('Y-m-d');
                        $due_str = date('Y-m-d', $due_time);

                        $is_overdue = ($now > $due_end);
                        $is_due_today = ($due_str === $today_str);
                        $is_soon = (!$is_overdue && ($due_end - $now) < (86400 * 2));
                        
                        $initial = strtoupper(substr($hw['subject_name'] ?? 'G', 0, 1));
                        $colors = ['#f0fdf4', '#eff6ff', '#fef2f2', '#fff7ed', '#f0f9ff'];
                        $textColors = ['#16a34a', '#1d4ed8', '#dc2626', '#d97706', '#0891b2'];
                        $colorIndex = (crc32($hw['subject_name'] ?? 'General') % count($colors));
                        $bg = $colors[abs($colorIndex)];
                        $text = $textColors[abs($colorIndex)];
                        $can_manage_hw = hasInstitutionWideAcademicScopeForRole((string)($user_role ?? '')) || (int)($hw['created_by'] ?? 0) === (int)$user_id;
                        $has_actions = !empty($hw['file_path']) || $can_manage_hw;
                    ?>
                    <tr class="homework-item">
                        <td class="ps-4">
                            <div class="d-flex align-items-center">
                                <div class="subject-avatar" style="background: <?php echo $bg; ?>; color: <?php echo $text; ?>;">
                                    <?php echo $initial; ?>
                                </div>
                                <div>
                                    <div class="fw-bold mb-0" style="font-size: 1.05rem;"><?php echo htmlspecialchars($hw['title']); ?></div>
                                    <div class="text-muted small" style="letter-spacing: 0.5px; opacity: 0.8;"><?php echo htmlspecialchars($hw['subject_name'] ?? 'General'); ?></div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span class="target-badge">
                                Class <?php echo htmlspecialchars($hw['class_name']); ?>
                            </span>
                            <?php if ($hw['tech_name']): ?>
                                <div class="mt-1 small text-primary fw-bold" style="font-size: 0.75rem;"><i class="fas fa-graduation-cap me-1"></i><?php echo htmlspecialchars($hw['tech_name']); ?></div>
                            <?php elseif ($hw['dept_name']): ?>
                                <div class="mt-1 small text-info fw-bold" style="font-size: 0.75rem;"><i class="fas fa-university me-1"></i><?php echo htmlspecialchars($hw['dept_name']); ?></div>
                            <?php endif; ?>
                            <?php if (!empty($hw['section'])): ?>
                                <div class="mt-1 small text-muted opacity-75">Section: <?php echo htmlspecialchars($hw['section']); ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="timeline-box">
                                <div class="timeline-start">
                                    <i class="far fa-calendar-alt text-primary opacity-75"></i>
                                    <span><?php echo date('D, M j, Y', strtotime($hw['created_at'])); ?></span>
                                </div>
                                <?php if ($is_overdue): ?>
                                    <div class="timeline-end is-overdue">
                                        <i class="fas fa-hourglass-end opacity-75"></i>
                                        <span>Due: <?php echo htmlspecialchars(formatDisplayDate($due_time), ENT_QUOTES, 'UTF-8'); ?></span>
                                    </div>
                                <?php elseif ($is_due_today): ?>
                                    <div class="timeline-end is-today">
                                        <i class="far fa-clock opacity-75"></i>
                                        <span>Due Today</span>
                                    </div>
                                <?php elseif ($is_soon): ?>
                                    <div class="timeline-end is-soon">
                                        <i class="fas fa-hourglass-half opacity-75"></i>
                                        <span>Due: <?php echo htmlspecialchars(formatDisplayDate($due_time), ENT_QUOTES, 'UTF-8'); ?></span>
                                    </div>
                                <?php else: ?>
                                    <div class="timeline-end is-normal">
                                        <i class="far fa-calendar-check opacity-75"></i>
                                        <span>Due: <?php echo htmlspecialchars(formatDisplayDate($due_time), ENT_QUOTES, 'UTF-8'); ?></span>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <div class="stat-container">
                                <?php if ($hw['file_path']): 
                                    $ext = strtoupper(pathinfo($hw['file_path'], PATHINFO_EXTENSION));
                                ?>
                                    <div class="stat-item">
                                        <i class="far fa-file-alt text-primary"></i>
                                        <span><b><?php echo htmlspecialchars($ext, ENT_QUOTES, 'UTF-8'); ?></b> File</span>
                                    </div>
                                    <div class="stat-item">
                                        <i class="fas fa-paperclip text-muted"></i>
                                        <span>Attached</span>
                                    </div>
                                <?php else: ?>
                                    <div class="stat-item opacity-50">
                                        <i class="far fa-file-excel text-muted"></i>
                                        <span>No File</span>
                                    </div>
                                <?php endif; ?>
                                <div class="stat-item">
                                    <i class="fas fa-user-check text-primary" aria-hidden="true"></i>
                                    <span><?= (int)$hw['submitted_count'] ?>/<?= (int)$hw['total_students'] ?> submitted</span>
                                </div>
                            </div>
                        </td>
                        <td class="text-center">
                            <?php if ($is_overdue): ?>
                                <span class="status-badge badge-late">OVERDUE</span>
                            <?php elseif ($is_due_today): ?>
                                <span class="status-badge badge-upcoming">DUE TODAY</span>
                            <?php else: ?>
                                <span class="status-badge badge-active">ASSIGNED</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end pe-4 align-middle">
                            <?php if ($has_actions): ?>
                            <div class="dropdown d-inline-block">
                                <button class="btn btn-light btn-sm rounded-circle action-circle-btn border shadow-none" type="button" data-bs-toggle="dropdown" data-bs-boundary="viewport" data-bs-popper-config='{"strategy":"fixed"}'>
                                    <i class="fas fa-ellipsis-v"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg p-2 mt-2 homework-actions-menu" style="border-radius: 12px; min-width: 200px;">
                                    <?php if ($hw['file_path']): ?>
                                    <li>
                                        <a class="dropdown-item rounded-2 py-2 mb-1" href="../api/view_homework_file.php?kind=assignment&id=<?php echo (int)$hw['id']; ?>&amp;download=1" download>
                                            <i class="fas fa-download me-2 text-primary"></i>Download File
                                        </a>
                                    </li>
                                    <?php endif; ?>
                                    <?php if (!$is_overdue && $can_manage_hw): ?>
                                    <li>
                                        <button type="button" class="dropdown-item rounded-2 py-2 mb-1 js-edit-homework" data-homework="<?php echo htmlspecialchars(json_encode($hw), ENT_QUOTES, 'UTF-8'); ?>">
                                            <i class="fas fa-edit me-2 text-info"></i>Edit Assignment
                                        </button>
                                    </li>
                                    <?php endif; ?>
                                    <?php if ($can_manage_hw): ?>
                                    <li>
                                        <button type="button" class="dropdown-item rounded-2 py-2 mb-1 js-load-module" data-module="homework_review.php?id=<?php echo (int)$hw['id']; ?>">
                                            <i class="fas fa-file-export me-2 text-success"></i>View Submissions
                                        </button>
                                    </li>
                                    <?php endif; ?>
                                    <?php if ($can_manage_hw): ?>
                                    <li><hr class="dropdown-divider opacity-50"></li>
                                    <li>
                                        <form method="POST" class="delete-homework-form">
                                            <input type="hidden" name="action" value="delete_homework">
                                            <input type="hidden" name="homework_id" value="<?php echo $hw['id']; ?>">
                                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                                            <button type="button" class="dropdown-item text-danger rounded-2 py-2 js-delete-homework">
                                                <i class="fas fa-trash me-2"></i>Delete
                                            </button>
                                        </form>
                                    </li>
                                    <?php endif; ?>
                                </ul>
                            </div>
                            <?php else: ?>
                                <span class="text-muted">-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <?php if ($total_pages > 1): ?>
        <div class="px-4 py-3 border-top bg-light d-flex justify-content-between align-items-center">
            <div class="text-muted small">
                Showing <b><?php echo $offset + 1; ?></b> to <b><?php echo min($offset + $limit, $total_records); ?></b> of <b><?php echo $total_records; ?></b> entries
            </div>
            <nav>
                <ul class="pagination pagination-sm mb-0 gap-1">
                    <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                        <button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-load-homework-page" data-page="<?php echo $page - 1; ?>">
                            <i class="fas fa-chevron-left small"></i>
                        </button>
                    </li>
                    <?php 
                    $start_page = max(1, $page - 2);
                    $end_page = min($total_pages, $page + 2);
                    for ($i = $start_page; $i <= $end_page; $i++): 
                    ?>
                        <li class="page-item <?php echo $page == $i ? 'active' : ''; ?>">
                            <button type="button" class="page-link rounded-2 border-0 shadow-none js-load-homework-page <?php echo $page == $i ? 'text-white' : 'bg-white text-dark'; ?>" style="<?php echo $page == $i ? 'background-color: #0056b3 !important;' : ''; ?>" data-page="<?php echo $i; ?>"><?php echo $i; ?></button>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                        <button type="button" class="page-link rounded-2 border-0 shadow-none bg-white text-dark js-load-homework-page" data-page="<?php echo $page + 1; ?>">
                            <i class="fas fa-chevron-right small"></i>
                        </button>
                    </li>
                </ul>
            </nav>
        </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
