<div class="card border-0 shadow-sm rounded-4 p-4 bg-white mb-4">
    <div class="table-responsive">
        <table class="table align-middle table-hover mb-0">
            <thead class="bg-light text-muted text-uppercase fs-7">
                <tr>
                    <th class="rounded-start-3 border-0">Book</th>
                    <th class="border-0">Issue Date</th>
                    <th class="border-0">Due Date</th>
                    <th class="border-0">Return Date</th>
                    <th class="border-0">Status</th>
                    <th class="rounded-end-3 border-0 text-end pe-3">Fine Incurred</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($libraryData['history'])): ?>
                    <tr>
                        <td colspan="6" class="text-center py-5 text-muted">
                            <i class="fas fa-history fa-3x mb-3 text-secondary opacity-50"></i>
                            <p class="mb-0">You have no recorded book borrowing history.</p>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($libraryData['history'] as $tx): 
                        $status = $tx['status'];
                        $badge_class = 'bg-secondary';
                        $status_label = ucfirst($status);

                        if ($status === 'issued') {
                            $is_overdue = strtotime($tx['due_date']) < strtotime(date('Y-m-d'));
                            if ($is_overdue) {
                                $badge_class = 'bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25';
                                $status_label = 'Overdue';
                            } else {
                                $badge_class = 'bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25';
                                $status_label = 'In Possession';
                            }
                        } elseif ($status === 'returned') {
                            $badge_class = 'bg-success bg-opacity-10 text-success border border-success border-opacity-25';
                            $status_label = 'Returned';
                        } elseif ($status === 'lost') {
                            $badge_class = 'bg-dark text-white';
                            $status_label = 'Marked Lost';
                        }
                    ?>
                        <tr>
                            <td>
                                <div class="fw-bold text-dark"><?php echo htmlspecialchars($tx['title']); ?></div>
                                <small class="text-muted">ISBN: <?php echo htmlspecialchars($tx['isbn'] ?? 'N/A'); ?></small>
                            </td>
                            <td><?php echo htmlspecialchars(formatDisplayDate($tx['issue_date'] ?? null), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td>
                                <span class="<?php echo ($status === 'issued' && strtotime($tx['due_date']) < time()) ? 'text-danger fw-bold' : 'text-secondary'; ?>">
                                    <?php echo htmlspecialchars(formatDisplayDate($tx['due_date'] ?? null), ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                            </td>
                            <td><?php echo !empty($tx['return_date']) ? htmlspecialchars(formatDisplayDate($tx['return_date']), ENT_QUOTES, 'UTF-8') : '<span class="text-muted">-</span>'; ?></td>
                            <td><span class="badge rounded-pill px-3 py-1 fw-bold <?php echo $badge_class; ?>"><?php echo $status_label; ?></span></td>
                            <td class="text-end pe-3 fw-bold <?php echo (float)$tx['fine_amount'] > 0 ? 'text-danger' : 'text-secondary'; ?>">
                                <?php echo (float)$tx['fine_amount'] > 0 ? (INST_CURRENCY_SYMBOL . ' ' . number_format($tx['fine_amount'], 2)) : '-'; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
