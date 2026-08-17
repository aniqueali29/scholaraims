<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div>
                <div class="stat-number"><?php echo $classData['stats']['total']; ?></div>
                <div class="stat-label">Total Scheduled</div>
            </div>
            <div class="icon-circle bg-primary bg-opacity-10 text-primary">
                <i class="fas fa-video fa-lg"></i>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div>
                <div class="stat-number text-danger"><?php echo $classData['stats']['live']; ?></div>
                <div class="stat-label">Live Now</div>
            </div>
            <div class="icon-circle bg-danger bg-opacity-10 text-danger">
                <i class="fas fa-broadcast-tower fa-lg"></i>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div>
                <div class="stat-number text-warning"><?php echo $classData['stats']['upcoming']; ?></div>
                <div class="stat-label">Upcoming</div>
            </div>
            <div class="icon-circle bg-warning bg-opacity-10 text-warning">
                <i class="fas fa-clock fa-lg"></i>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="stat-card">
            <div>
                <div class="stat-number text-success"><?php echo $classData['stats']['completed']; ?></div>
                <div class="stat-label">Completed</div>
            </div>
            <div class="icon-circle bg-success bg-opacity-10 text-success">
                <i class="fas fa-check-double fa-lg"></i>
            </div>
        </div>
    </div>
</div>
