<?php
/**
 * View Partial: Library Stock Audit Sessions Table (Milestone 5)
 */
?>
<div class="lib-table-card audit-sessions-card">
    <h3 class="lib-register-title"><i class="ti ti-clipboard-check" aria-hidden="true"></i>Audit sessions <span><?= number_format($total_records) ?></span></h3>
    <div class="table-responsive lib-table-responsive">
        <table class="lib-table audit-sessions-table">
            <thead>
                <tr>
                    <th>Session</th>
                    <th>Created</th>
                    <th>Status</th>
                    <th class="audit-col-count">Expected titles</th>
                    <th class="audit-col-count">Scanned Copies</th>
                    <th>Matched / Missing</th>
                    <th>Discrepancies</th>
                    <th class="text-end pe-4">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($sessions)): ?>
                    <tr>
                        <td colspan="8" class="lib-empty-state text-center py-5">
                            <div class="lib-empty-icon mb-3"><i class="ti ti-clipboard-list"></i></div>
                            <h5 class="fw-bold text-dark mb-1">No Audit Sessions Recorded</h5>
                            <p class="text-muted mb-3">Start a physical stock-take session to audit shelf racks and reconcile inventory.</p>
                            <button type="button" class="btn-add-main sa-btn-primary" data-bs-toggle="modal" data-bs-target="#newAuditSessionModal">
                                <i class="ti ti-plus"></i> Start First Audit Session
                            </button>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($sessions as $s): 
                        $statusClass = 'status-pending';
                        $statusText = 'In Progress';
                        if ($s['status'] === 'completed') {
                            $statusClass = 'status-approved';
                            $statusText = 'Completed';
                        } elseif ($s['status'] === 'cancelled') {
                            $statusClass = 'status-rejected';
                            $statusText = 'Cancelled';
                        }

                        $scopeText = 'Entire Catalog';
                        if (!empty($s['target_rack']) && !empty($s['target_category'])) {
                            $scopeText = "Rack: " . htmlspecialchars($s['target_rack']) . " &bull; " . htmlspecialchars($s['target_category']);
                        } elseif (!empty($s['target_rack'])) {
                            $scopeText = "Rack: " . htmlspecialchars($s['target_rack']);
                        } elseif (!empty($s['target_category'])) {
                            $scopeText = "Category: " . htmlspecialchars($s['target_category']);
                        }
                    ?>
                        <tr>
                            <td>
                                <span class="audit-mobile-label">Session</span>
                                <strong class="text-dark d-block"><?= htmlspecialchars($s['session_name']) ?></strong>
                                <span class="text-muted small"><i class="ti ti-filter text-primary me-1"></i> <?= $scopeText ?></span>
                            </td>
                            <td>
                                <span class="audit-mobile-label">Created</span>
                                <div class="text-dark small"><?= htmlspecialchars($s['created_by']) ?></div>
                                <div class="text-muted small"><?= date('d M Y, h:i A', strtotime($s['created_at'])) ?></div>
                            </td>
                            <td><span class="audit-mobile-label">Status</span><span class="status-badge <?= $statusClass ?>"><?= $statusText ?></span></td>
                            <td class="fw-bold text-dark audit-cell-count"><span class="audit-mobile-label">Expected</span><?= (int)$s['total_expected_books'] ?></td>
                            <td class="fw-bold text-primary audit-cell-count"><span class="audit-mobile-label">Scanned</span><?= (int)$s['total_scanned_copies'] ?></td>
                            <td>
                                <span class="audit-mobile-label">Matched / Missing</span>
                                <span class="badge bg-success-subtle text-success px-2 py-0.5 me-1"><?= (int)$s['total_matched_titles'] ?> Matched</span>
                                <span class="badge bg-danger-subtle text-danger px-2 py-0.5"><?= (int)$s['total_missing_titles'] ?> Missing</span>
                            </td>
                            <td>
                                <span class="audit-mobile-label">Discrepancies</span>
                                <?php if ((int)$s['total_discrepancies'] > 0): ?>
                                    <span class="badge bg-warning-subtle text-warning-emphasis px-2.5 py-1 rounded-pill fw-bold"><?= (int)$s['total_discrepancies'] ?> <?= (int)$s['total_discrepancies'] === 1 ? 'discrepancy' : 'discrepancies' ?></span>
                                <?php else: ?>
                                    <span class="badge bg-light text-muted border px-2.5 py-1 rounded-pill">0 Discrepancies</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end pe-4">
                                <a href="library_audit.php?session_id=<?= (int)$s['id'] ?>" data-module="library_audit.php?session_id=<?= (int)$s['id'] ?>" class="btn-header-nav js-btn-load-module py-1 px-3" style="font-size: 0.82rem;">
                                    <i class="ti ti-device-desktop"></i> <?= ($s['status'] === 'in_progress') ? 'Open audit' : 'View Audit' ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Pagination Footer -->
    <?php if (isset($total_pages) && $total_pages > 1): ?>
        <div class="d-flex justify-content-between align-items-center p-3 border-top flex-wrap gap-2">
            <span class="admissions-pagination-info">
                Showing page <strong><?= $current_page ?></strong> of <strong><?= $total_pages ?></strong> (<?= number_format($total_records) ?> total sessions)
            </span>
            <div class="d-flex gap-2">
                <?php if ($current_page > 1): ?>
                    <a href="library_audit.php?page=<?= $current_page - 1 ?>" class="btn-filter admissions-pagination-prev">&laquo; Prev</a>
                <?php endif; ?>
                <?php if ($current_page < $total_pages): ?>
                    <a href="library_audit.php?page=<?= $current_page + 1 ?>" class="btn-filter admissions-pagination-next">Next &raquo;</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
