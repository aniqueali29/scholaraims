<div class="row">
    <div class="col-12">
        <div class="custom-table-card bg-white">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Assignment</th>
                            <th>Details</th>
                            <th>Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($assignments)): ?>
                            <tr><td colspan="4" class="text-center py-5 text-muted">No assignments found</td></tr>
                        <?php else: ?>
                            <?php foreach ($assignments as $hw): 
                                $due_time = strtotime($hw['due_date']);
                                $due_end = strtotime($hw['due_date'] . ' 23:59:59');
                                $now = time();
                                $isOverdue = ($now > $due_end);
                                $isDueToday = (date('Y-m-d', $due_time) === date('Y-m-d'));
                                
                                $statusClass = 'status-not-submitted';
                                $statusLabel = $isDueToday ? 'Due Today' : 'Pending';
                                
                                if (($hw['sub_status'] ?? '') === 'submitted') {
                                    $statusClass = 'status-submitted';
                                    $statusLabel = 'Submitted';
                                } elseif (($hw['sub_status'] ?? '') === 'approved') {
                                    $statusClass = 'status-approved';
                                    $statusLabel = 'Approved';
                                } elseif (($hw['sub_status'] ?? '') === 'rejected') {
                                    $statusClass = 'status-rejected';
                                    $statusLabel = 'Rejected';
                                } elseif ($isOverdue && empty($hw['sub_status'])) {
                                    $statusClass = 'status-overdue';
                                    $statusLabel = 'Overdue';
                                } elseif ($isDueToday && empty($hw['sub_status'])) {
                                    $statusClass = 'status-warning';
                                    $statusLabel = 'Due Today';
                                }

                                $safeData = htmlspecialchars(json_encode($hw), ENT_QUOTES, 'UTF-8');
                            ?>
                             <tr>
                                <td class="fw-bold text-dark">
                                    <div class="text-truncate homework-title"><?php echo htmlspecialchars($hw['title']); ?></div>
                                    <div class="text-muted small fw-normal homework-due">Due: <?php echo htmlspecialchars(formatDisplayDate($due_time), ENT_QUOTES, 'UTF-8'); ?></div>
                                </td>
                                <td>
                                    <div class="text-dark fw-bold homework-subject"><?php echo htmlspecialchars($hw['subject_name'] ?? 'General'); ?></div>
                                    <?php if (isset($hw['grade']) && $hw['grade'] !== ''): ?>
                                        <div class="grade-text small">Grade: <?php echo htmlspecialchars($hw['grade']); ?> / <?= (float)$hw['total_marks'] ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><span class="status-badge <?php echo $statusClass; ?>"><?php echo $statusLabel; ?></span></td>
                                <td class="text-end">
                                    <div class="action-wrapper">
                                        <?php if (empty($hw['sub_status'])): ?>
                                            <button type="button" class="action-btn action-btn-upload js-btn-open-submit" data-hw="<?php echo $safeData; ?>" title="Submit assignment" aria-label="Submit assignment">
                                                <i class="fas fa-upload" aria-hidden="true"></i>
                                            </button>
                                        <?php endif; ?>
                                        <button type="button" class="action-btn action-btn-view js-btn-view-assignment" data-hw="<?php echo $safeData; ?>" title="View assignment" aria-label="View assignment">
                                            <i class="far fa-eye" aria-hidden="true"></i>
                                        </button>
                                    </div>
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
