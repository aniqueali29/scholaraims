<?php
/**
 * ScholarAIMS - Admissions Table & Pagination Partial
 */
if (!defined('CSP_NONCE')) exit;
?>
<!-- Submissions Table Card -->
<div class="admissions-card">
    <div class="admissions-card-body">
        <?php if (empty($submissions)): ?>
            <div class="empty-state">
                <i class="fas fa-folder-open"></i>
                <h3>No Submissions Found</h3>
                <p>Once students register through your portal, their information will appear here for review.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="admissions-table">
                    <thead>
                        <tr>
                            <th>Ref ID</th>
                            <th>Applicant Name</th>
                            <th>Eval. Score</th>
                            <th>Session</th>
                            <th>Submission Date</th>
                            <th>Status</th>
                            <th class="table-cell-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($submissions as $sub): 
                            $scoreClass = $sub['evaluation_score'] >= 80 ? 'eval-score-high' : ($sub['evaluation_score'] >= 60 ? 'eval-score-mid' : 'eval-score-low');
                        ?>
                            <tr>
                                <td><strong class="admissions-ref-id"><?php echo htmlspecialchars($sub['reference_id'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                <td>
                                    <div class="fw-600 text-dark"><?php echo htmlspecialchars($sub['applicant_name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                </td>
                                <td>
                                    <div class="fw-800 <?php echo $scoreClass; ?>">
                                        <?php echo number_format($sub['evaluation_score'], 1); ?>%
                                    </div>
                                </td>
                                <td><span class="fw-600 text-muted"><?php echo htmlspecialchars($sub['session_name'] ?? 'N/A', ENT_QUOTES, 'UTF-8'); ?></span></td>
                                <td>
                                    <div class="small fw-700 text-muted"><?php echo date('M d, Y', strtotime($sub['created_at'])); ?></div>
                                    <div class="small fw-600 text-muted admissions-time-muted"><?php echo date('h:i A', strtotime($sub['created_at'])); ?></div>
                                </td>
                                <td>
                                    <span class="status-badge status-<?php echo htmlspecialchars($sub['status'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <?php echo htmlspecialchars($sub['status'], ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                </td>
                                <td class="table-cell-right">
                                    <div class="d-flex gap-2 justify-content-end">
                                        <button type="button" class="action-btn action-btn-download" data-admissions-action="download-attachments" data-id="<?php echo (int)$sub['id']; ?>" data-ref-id="<?php echo htmlspecialchars($sub['reference_id'], ENT_QUOTES, 'UTF-8'); ?>" title="Download Attachments">
                                            <i class="fas fa-download"></i>
                                        </button>
                                        <button type="button" class="action-btn" data-admissions-action="view-submission" data-id="<?php echo (int)$sub['id']; ?>" data-ref-id="<?php echo htmlspecialchars($sub['reference_id'], ENT_QUOTES, 'UTF-8'); ?>" data-status="<?php echo htmlspecialchars($sub['status'], ENT_QUOTES, 'UTF-8'); ?>" title="Review Application">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                        <button type="button" class="action-btn delete" data-admissions-action="delete-submission" data-id="<?php echo (int)$sub['id']; ?>" title="Remove Entry">
                                            <i class="fas fa-trash-alt"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination controls -->
            <?php if ($total_pages > 1): ?>
            <div class="d-flex justify-content-between align-items-center mt-3 px-3 pb-3 border-top pt-3">
                <span class="admissions-pagination-info">Showing Page <?php echo (int)$page; ?> of <?php echo (int)$total_pages; ?> (<?php echo (int)$total_records; ?> Total)</span>
                <div class="d-flex gap-2">
                    <?php if ($page > 1): ?>
                        <button type="button" data-admissions-page-url="student_admissions.php?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status_filter); ?>&session_id=<?php echo urlencode($session_filter); ?>" class="btn-filter admissions-pagination-prev">&laquo; Prev</button>
                    <?php endif; ?>
                    <?php if ($page < $total_pages): ?>
                        <button type="button" data-admissions-page-url="student_admissions.php?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status_filter); ?>&session_id=<?php echo urlencode($session_filter); ?>" class="btn-filter admissions-pagination-next">Next &raquo;</button>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

        <?php endif; ?>
    </div>
</div>
