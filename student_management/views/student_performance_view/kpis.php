<div class="row g-3 mb-4">
    <!-- Academic Score -->
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div>
                <div class="stat-number text-primary"><?php echo number_format((float)$dossier['perf_stats']['avg_percentage'], 1); ?>%</div>
                <div class="stat-label">Academic Average</div>
            </div>
            <div class="icon-circle bg-primary bg-opacity-10 text-primary">
                <i class="fas fa-graduation-cap fa-lg"></i>
            </div>
        </div>
    </div>
    <!-- Attendance -->
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div>
                <div class="stat-number text-success"><?php echo $dossier['attendance_percentage']; ?>%</div>
                <div class="stat-label">Attendance Rate</div>
            </div>
            <div class="icon-circle bg-success bg-opacity-10 text-success">
                <i class="fas fa-user-check fa-lg"></i>
            </div>
        </div>
    </div>
    <!-- Class Rank -->
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div>
                <div class="stat-number text-warning">#<?php echo $dossier['class_rank']; ?></div>
                <div class="stat-label">Class Rank (of <?php echo $dossier['total_students_in_class']; ?>)</div>
            </div>
            <div class="icon-circle bg-warning bg-opacity-10 text-warning">
                <i class="fas fa-trophy fa-lg"></i>
            </div>
        </div>
    </div>
    <!-- Fee Status -->
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div>
                <div class="stat-number <?php echo $dossier['fee_summary']['status'] === 'CLEAR' ? 'text-success' : 'text-danger'; ?>">
                    <?php echo $dossier['fee_summary']['status']; ?>
                </div>
                <div class="stat-label">
                    <?php if ($dossier['fee_summary']['status'] === 'CLEAR'): ?>
                        All Dues Cleared
                    <?php else: ?>
                        Bal: <?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($dossier['fee_summary']['balance']); ?>
                    <?php endif; ?>
                </div>
            </div>
            <div class="icon-circle <?php echo $dossier['fee_summary']['status'] === 'CLEAR' ? 'bg-success bg-opacity-10 text-success' : 'bg-danger bg-opacity-10 text-danger'; ?>">
                <i class="fas fa-file-invoice-dollar fa-lg"></i>
            </div>
        </div>
    </div>
</div>
