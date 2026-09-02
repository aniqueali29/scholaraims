<?php
/**
 * View Partial: Library Stock Audit Sessions Table (Milestone 5)
 */
?>
<div class="lib-table-card">
    <div class="table-responsive lib-table-responsive">
        <table class="lib-table">
            <thead>
                <tr>
                    <th>Session Name & Target</th>
                    <th>Created By / Date</th>
                    <th>Status</th>
                    <th>Expected Books</th>
                    <th>Scanned Copies</th>
                    <th>Matched / Missing</th>
                    <th>Discrepancies</th>
                    <th class="text-end pe-4">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($sessions)): ?>
                    <tr>
                        <td colspan="8" class="lib-empty-state text-center py-5">
                            <div class="lib-empty-icon mb-3"><i class="fas fa-clipboard-list fa-3x text-muted"></i></div>
                            <h5 class="fw-bold text-dark mb-1">No Audit Sessions Recorded</h5>
                            <p class="text-muted mb-3">Start a physical stock-take session to audit shelf racks and reconcile inventory.</p>
                            <button type="button" class="btn btn-sm btn-primary rounded-pill px-3.5 py-1.5" data-bs-toggle="modal" data-bs-target="#newAuditSessionModal">
                                <i class="ti ti-plus me-1"></i> Start First Audit Session
                            </button>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($sessions as $s): 
                        $statusClass = 'bg-primary-subtle text-primary border border-primary-subtle';
                        $statusText = 'In Progress';
                        if ($s['status'] === 'completed') {
                            $statusClass = 'bg-success-subtle text-success border border-success-subtle';
                            $statusText = 'Completed';
                        } elseif ($s['status'] === 'cancelled') {
                            $statusClass = 'bg-secondary-subtle text-secondary border border-secondary-subtle';
                            $statusText = 'Cancelled';
                        }

                        $scopeText = 'Entire Catalog';
                        if (!empty($s['target_rack']) && !empty($s['target_category'])) {
                            $scopeText = "Rack: " . htmlspecialchars($s['target_rack']) . " • " . htmlspecialchars($s['target_category']);
                        } elseif (!empty($s['target_rack'])) {
                            $scopeText = "Rack: " . htmlspecialchars($s['target_rack']);
                        } elseif (!empty($s['target_category'])) {
                            $scopeText = "Category: " . htmlspecialchars($s['target_category']);
                        }
                    ?>
                        <tr>
                            <td>
                                <strong class="text-dark d-block"><?= htmlspecialchars($s['session_name']) ?></strong>
                                <span class="text-muted small"><i class="fas fa-filter me-1 text-primary"></i> <?= $scopeText ?></span>
                            </td>
                            <td>
                                <div class="text-dark small"><?= htmlspecialchars($s['created_by']) ?></div>
                                <div class="text-muted small"><?= date('d M Y H:i', strtotime($s['created_at'])) ?></div>
                            </td>
                            <td><span class="badge <?= $statusClass ?> rounded-pill px-2.5 py-1"><?= $statusText ?></span></td>
                            <td class="fw-bold text-dark"><?= (int)$s['total_expected_books'] ?></td>
                            <td class="fw-bold text-primary"><?= (int)$s['total_scanned_copies'] ?></td>
                            <td>
                                <span class="badge bg-success-subtle text-success px-2 py-0.5 me-1"><?= (int)$s['total_matched_titles'] ?> Matched</span>
                                <span class="badge bg-danger-subtle text-danger px-2 py-0.5"><?= (int)$s['total_missing_titles'] ?> Missing</span>
                            </td>
                            <td>
                                <?php if ((int)$s['total_discrepancies'] > 0): ?>
                                    <span class="badge bg-warning-subtle text-warning-emphasis px-2 py-1"><?= (int)$s['total_discrepancies'] ?> Discrepancies</span>
                                <?php else: ?>
                                    <span class="badge bg-light text-muted border px-2 py-1">0 Discrepancies</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end pe-4">
                                <a href="library_audit.php?session_id=<?= (int)$s['id'] ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3 py-1">
                                    <i class="fas fa-desktop me-1"></i> <?= ($s['status'] === 'in_progress') ? 'Open Terminal' : 'View Audit' ?>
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
