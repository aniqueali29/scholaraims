<div class="row g-3 mb-4">
    <div class="col-6">
        <div class="stat-card">
            <div>
                <div class="stat-number"><?php echo $stats['total']; ?></div>
                <div class="stat-label">Total Assigned</div>
            </div>
            <div class="icon-circle bg-primary bg-opacity-10 text-primary">
                <i class="fas fa-list-ul fa-lg"></i>
            </div>
        </div>
    </div>
    <div class="col-6">
        <div class="stat-card">
            <div>
                <div class="stat-number"><?php echo $stats['submitted']; ?></div>
                <div class="stat-label">Submitted</div>
            </div>
            <div class="icon-circle bg-warning bg-opacity-10 text-warning">
                <i class="fas fa-edit fa-lg"></i>
            </div>
        </div>
    </div>
    <div class="col-6">
        <div class="stat-card">
            <div>
                <div class="stat-number"><?php echo $stats['approved']; ?></div>
                <div class="stat-label">Approved</div>
            </div>
            <div class="icon-circle bg-success bg-opacity-10 text-success">
                <i class="fas fa-check-circle fa-lg"></i>
            </div>
        </div>
    </div>
    <div class="col-6">
        <div class="stat-card">
            <div>
                <div class="stat-number"><?php echo $stats['rejected']; ?></div>
                <div class="stat-label">Not Approved</div>
            </div>
            <div class="icon-circle bg-danger bg-opacity-10 text-danger">
                <i class="fas fa-times-circle fa-lg"></i>
            </div>
        </div>
    </div>
</div>
