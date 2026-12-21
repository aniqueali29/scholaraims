<div class="row">
    <div class="col-12">
        <div class="custom-table-card bg-white">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th><?php echo $attData['is_daily'] ? 'Record Type' : 'Subject'; ?></th>
                            <?php if ($attData['is_daily']): ?>
                                <th>Check-In / Out</th>
                            <?php endif; ?>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($attData['history'])): ?>
                            <tr>
                                <td colspan="<?php echo $attData['is_daily'] ? '4' : '3'; ?>" class="text-center py-5 text-muted">
                                    <i class="fas fa-calendar-times fa-3x mb-3 text-secondary opacity-50"></i>
                                    <p class="mb-0"><?php echo $sessionId <= 0 ? 'No active academic session.' : 'No attendance logs found for this period.'; ?></p>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($attData['history'] as $row): 
                                $status = strtolower($row['status']);
                                $statusClass = 'bg-secondary text-white';
                                $statusText = ucfirst($status);
                                
                                if ($status === 'present') {
                                    $statusClass = 'status-present';
                                } elseif ($status === 'absent') {
                                    $statusClass = 'status-absent';
                                } elseif ($status === 'late') {
                                    $statusClass = 'status-late';
                                } elseif ($status === 'excused' || $status === 'leave') {
                                    $statusClass = 'status-leave';
                                }
                            ?>
                                <tr>
                                    <td class="fw-bold text-dark">
                                        <?php echo date('M d, Y', strtotime($row['date'])); ?>
                                        <div class="text-muted small fw-normal"><?php echo date('l', strtotime($row['date'])); ?></div>
                                    </td>
                                    <td>
                                        <div class="text-dark fw-bold"><?php echo htmlspecialchars($row['subject_name'] ?? 'Class Lecture'); ?></div>
                                    </td>
                                    <?php if ($attData['is_daily']): ?>
                                        <td>
                                            <div class="text-secondary small">
                                                <i class="fas fa-sign-in-alt text-success me-1"></i> <?php echo !empty($row['checkin_time']) ? date('h:i A', strtotime($row['checkin_time'])) : '-'; ?>
                                                <span class="mx-1">|</span>
                                                <i class="fas fa-sign-out-alt text-danger me-1"></i> <?php echo !empty($row['checkout_time']) ? date('h:i A', strtotime($row['checkout_time'])) : (!empty($row['checkin_time']) && in_array($status, ['present', 'late'], true) ? 'Pending' : '-'); ?>
                                                <?php if (!empty($row['checkout_time']) && !empty($row['checkout_is_administrative'])): ?>
                                                    <span class="text-muted">(Admin)</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    <?php endif; ?>
                                    <td>
                                        <span class="status-badge <?php echo $statusClass; ?>">
                                            <?php echo $statusText; ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <?php if ($attData['total_pages'] > 1): ?>
                <div class="p-3 border-top d-flex justify-content-between align-items-center">
                    <span class="text-muted small">Page <?php echo $attData['page']; ?> of <?php echo $attData['total_pages']; ?></span>
                    <ul class="pagination pagination-sm mb-0">
                        <li class="page-item <?php echo ($attData['page'] <= 1) ? 'disabled' : ''; ?>">
                            <button type="button" class="page-link js-btn-load-module" data-module="student_attendance.php?type=<?php echo urlencode($attData['type']); ?>&page=<?php echo ($attData['page']-1); ?>">Previous</button>
                        </li>
                        <?php for ($i = 1; $i <= $attData['total_pages']; $i++): ?>
                            <li class="page-item <?php echo ($attData['page'] == $i) ? 'active' : ''; ?>">
                                <button type="button" class="page-link js-btn-load-module" data-module="student_attendance.php?type=<?php echo urlencode($attData['type']); ?>&page=<?php echo $i; ?>"><?php echo $i; ?></button>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?php echo ($attData['page'] >= $attData['total_pages']) ? 'disabled' : ''; ?>">
                            <button type="button" class="page-link js-btn-load-module" data-module="student_attendance.php?type=<?php echo urlencode($attData['type']); ?>&page=<?php echo ($attData['page']+1); ?>">Next</button>
                        </li>
                    </ul>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
