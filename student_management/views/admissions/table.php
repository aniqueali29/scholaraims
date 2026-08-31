<?php
/**
 * ScholarAIMS - Admissions Table & Pagination Partial
 */
if (!defined('CSP_NONCE')) exit;
$pageUrl = static function (int $targetPage) use ($search, $status_filter, $session_filter, $archive_filter, $assignee_filter, $document_filter, $date_from, $date_to, $score_min, $score_max, $per_page): string {
    return 'student_admissions.php?' . http_build_query([
        'page' => $targetPage, 'search' => $search, 'status' => $status_filter,
        'session_id' => $session_filter ?: '', 'archive' => $archive_filter,
        'assignee' => $assignee_filter, 'document_status' => $document_filter,
        'date_from' => $date_from, 'date_to' => $date_to,
        'score_min' => $score_min, 'score_max' => $score_max, 'per_page' => $per_page
    ]);
};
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
                            <th>Documents</th>
                            <th>Reviewer</th>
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
                                    <span class="status-badge document-<?php echo htmlspecialchars($sub['document_status'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <?php echo htmlspecialchars($sub['document_status'], ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars($sub['reviewer_name'] ?? 'Unassigned', ENT_QUOTES, 'UTF-8'); ?></td>
                                <td>
                                    <span class="status-badge status-<?php echo htmlspecialchars($sub['status'], ENT_QUOTES, 'UTF-8'); ?>">
                                        <?php echo htmlspecialchars(str_replace('_', ' ', $sub['status']), ENT_QUOTES, 'UTF-8'); ?>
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
                                        <?php if ($sub['status'] === 'enrolled' && !empty($sub['enrolled_roll_no'])): ?>
                                        <button type="button" class="action-btn" data-admissions-action="view-student" data-roll="<?php echo htmlspecialchars($sub['enrolled_roll_no'], ENT_QUOTES, 'UTF-8'); ?>" title="View Enrolled Student">
                                            <i class="fas fa-user-graduate"></i>
                                        </button>
                                        <?php endif; ?>
                                        <?php if ($sub['status'] !== 'enrolled'): ?>
                                            <button type="button" class="action-btn" data-admissions-action="set-archived" data-id="<?php echo (int)$sub['id']; ?>" data-archived="<?php echo empty($sub['archived_at']) ? '1' : '0'; ?>" title="<?php echo empty($sub['archived_at']) ? 'Archive Application' : 'Restore Application'; ?>">
                                                <i class="fas <?php echo empty($sub['archived_at']) ? 'fa-box-archive' : 'fa-rotate-left'; ?>"></i>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination controls -->
            <div class="d-flex flex-wrap gap-3 justify-content-between align-items-center mt-3 px-3 pb-3 border-top pt-3">
                <?php $rangeStart = $total_records ? $offset + 1 : 0; $rangeEnd = min($offset + $per_page, $total_records); ?>
                <span class="admissions-pagination-info">Showing <?php echo $rangeStart; ?>–<?php echo $rangeEnd; ?> of <?php echo (int)$total_records; ?></span>
                <div class="d-flex flex-wrap gap-2 admissions-pagination-controls">
                    <?php if ($page > 1): ?>
                        <button type="button" data-admissions-page-url="<?php echo htmlspecialchars($pageUrl(1), ENT_QUOTES, 'UTF-8'); ?>" class="btn-filter admissions-pagination-prev">First</button>
                        <button type="button" data-admissions-page-url="<?php echo htmlspecialchars($pageUrl($page - 1), ENT_QUOTES, 'UTF-8'); ?>" class="btn-filter admissions-pagination-prev">&laquo;</button>
                    <?php endif; ?>
                    <?php for ($number = max(1, $page - 2); $number <= min($total_pages, $page + 2); $number++): ?>
                        <button type="button" data-admissions-page-url="<?php echo htmlspecialchars($pageUrl($number), ENT_QUOTES, 'UTF-8'); ?>" class="btn-filter <?php echo $number === $page ? 'is-current-page' : ''; ?>" <?php echo $number === $page ? 'disabled aria-current="page"' : ''; ?>><?php echo $number; ?></button>
                    <?php endfor; ?>
                    <?php if ($page < $total_pages): ?>
                        <button type="button" data-admissions-page-url="<?php echo htmlspecialchars($pageUrl($page + 1), ENT_QUOTES, 'UTF-8'); ?>" class="btn-filter admissions-pagination-next">&raquo;</button>
                        <button type="button" data-admissions-page-url="<?php echo htmlspecialchars($pageUrl($total_pages), ENT_QUOTES, 'UTF-8'); ?>" class="btn-filter admissions-pagination-next">Last</button>
                    <?php endif; ?>
                </div>
            </div>

        <?php endif; ?>
    </div>
</div>
