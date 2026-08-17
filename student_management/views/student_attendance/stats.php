<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div>
                <div class="stat-number"><?php echo $attData['stats']['total_days'] ?? 0; ?></div>
                <div class="stat-label"><?php echo $attData['is_daily'] ? 'Total Days' : 'Total Classes'; ?></div>
            </div>
            <div class="icon-circle bg-primary bg-opacity-10 text-primary">
                <i class="fas <?php echo $attData['is_daily'] ? 'fa-calendar-alt' : 'fa-graduation-cap'; ?> fa-lg"></i>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div>
                <div class="stat-number"><?php echo $attData['stats']['present'] ?? 0; ?></div>
                <div class="stat-label">Present</div>
            </div>
            <div class="icon-circle bg-success bg-opacity-10 text-success">
                <i class="fas fa-check-circle fa-lg"></i>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div>
                <div class="stat-number"><?php echo ($attData['stats']['late'] ?? 0) + ($attData['stats']['excused'] ?? 0); ?></div>
                <div class="stat-label"><?php echo $attData['is_daily'] ? 'Late' : 'Late / Leave'; ?></div>
            </div>
            <div class="icon-circle bg-warning bg-opacity-10 text-warning">
                <i class="fas fa-clock fa-lg"></i>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div>
                <div class="stat-number"><?php echo $attData['stats']['absent'] ?? 0; ?></div>
                <div class="stat-label">Absent</div>
            </div>
            <div class="icon-circle bg-danger bg-opacity-10 text-danger">
                <i class="fas fa-times-circle fa-lg"></i>
            </div>
        </div>
    </div>
</div>
