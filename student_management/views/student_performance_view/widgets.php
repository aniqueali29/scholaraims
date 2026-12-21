<div class="row g-4 mb-4">
    <!-- Fee Card -->
    <div class="col-md-4">
        <div class="card border-0 shadow-sm rounded-4 p-4 h-100 bg-white">
            <h5 class="fw-bold text-dark mb-3"><i class="fas fa-wallet me-2 text-primary"></i>Fee Account</h5>
            <div class="p-3 bg-light rounded-3 mb-3">
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted small">Total Invoiced</span>
                    <span class="fw-bold"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($dossier['fee_summary']['total_billed']); ?></span>
                </div>
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted small">Paid to Date</span>
                    <span class="text-success fw-bold"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($dossier['fee_summary']['total_paid']); ?></span>
                </div>
                <div class="d-flex justify-content-between pt-2 border-top">
                    <span class="fw-bold">Outstanding Balance</span>
                    <span class="fw-bold <?php echo $dossier['fee_summary']['balance'] > 0 ? 'text-danger' : 'text-success'; ?>">
                        <?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($dossier['fee_summary']['balance']); ?>
                    </span>
                </div>
            </div>
            <div class="text-center">
                <span class="badge <?php echo $dossier['fee_summary']['status'] === 'CLEAR' ? 'bg-success' : 'bg-danger'; ?> bg-opacity-10 <?php echo $dossier['fee_summary']['status'] === 'CLEAR' ? 'text-success' : 'text-danger'; ?> rounded-pill px-4 py-2 fw-bold">
                    Account Status: <?php echo $dossier['fee_summary']['status']; ?>
                </span>
            </div>
        </div>
    </div>

    <!-- Homework Tasks -->
    <div class="col-md-4">
        <div class="card border-0 shadow-sm rounded-4 p-4 h-100 bg-white">
            <h5 class="fw-bold text-dark mb-3"><i class="fas fa-book-open me-2 text-warning"></i>Recent Assignments</h5>
            <?php if (empty($dossier['homework_list'])): ?>
                <div class="text-center py-4 text-muted"><p class="small mb-0">No recent assignments</p></div>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($dossier['homework_list'] as $hw): ?>
                        <div class="list-group-item px-0 py-2 border-0 border-bottom">
                            <div class="d-flex justify-content-between align-items-center">
                                <div class="text-truncate me-2">
                                    <div class="fw-bold text-dark text-truncate small"><?php echo htmlspecialchars($hw['title']); ?></div>
                                    <small class="text-muted"><?php echo htmlspecialchars($hw['subject_name'] ?? 'General'); ?></small>
                                </div>
                                <span class="badge bg-light text-dark border small">Due <?php echo htmlspecialchars(formatDisplayDate($hw['due_date'] ?? null), ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Quizzes -->
    <div class="col-md-4">
        <div class="card border-0 shadow-sm rounded-4 p-4 h-100 bg-white">
            <h5 class="fw-bold text-dark mb-3"><i class="fas fa-clipboard-list me-2 text-info"></i>Upcoming Quizzes</h5>
            <?php if (empty($dossier['quizzes_list'])): ?>
                <div class="text-center py-4 text-muted"><p class="small mb-0">No upcoming quizzes</p></div>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($dossier['quizzes_list'] as $qz): ?>
                        <div class="list-group-item px-0 py-2 border-0 border-bottom">
                            <div class="d-flex justify-content-between align-items-center">
                                <div class="text-truncate me-2">
                                    <div class="fw-bold text-dark text-truncate small"><?php echo htmlspecialchars($qz['title']); ?></div>
                                    <small class="text-muted"><?php echo htmlspecialchars($qz['subject_name'] ?? 'General'); ?></small>
                                </div>
                                <span class="badge bg-light text-dark border small"><?php echo (int)$qz['total_marks']; ?> Marks</span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
