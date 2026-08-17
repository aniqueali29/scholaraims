<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="card border-0 shadow-sm rounded-4 p-3 bg-white d-flex flex-row align-items-center">
            <div class="rounded-circle bg-primary bg-opacity-10 text-primary p-3 me-3 d-flex align-items-center justify-content-center kpi-circle">
                <i class="fas fa-book-reader fa-2x"></i>
            </div>
            <div>
                <h6 class="text-muted mb-1 text-uppercase fw-semibold kpi-label">Total Borrowed</h6>
                <h3 class="fw-bold mb-0 text-dark"><?php echo $libraryData['total_borrowed']; ?></h3>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border-0 shadow-sm rounded-4 p-3 bg-white d-flex flex-row align-items-center">
            <div class="rounded-circle bg-warning bg-opacity-10 text-warning p-3 me-3 d-flex align-items-center justify-content-center kpi-circle">
                <i class="fas fa-hand-holding-heart fa-2x"></i>
            </div>
            <div>
                <h6 class="text-muted mb-1 text-uppercase fw-semibold kpi-label">Currently Held</h6>
                <h3 class="fw-bold mb-0 text-dark"><?php echo $libraryData['currently_held']; ?></h3>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card border-0 shadow-sm rounded-4 p-3 bg-white d-flex flex-row align-items-center">
            <div class="rounded-circle bg-danger bg-opacity-10 text-danger p-3 me-3 d-flex align-items-center justify-content-center kpi-circle">
                <i class="fas fa-file-invoice-dollar fa-2x"></i>
            </div>
            <div>
                <h6 class="text-muted mb-1 text-uppercase fw-semibold kpi-label">Outstanding Fines</h6>
                <h3 class="fw-bold mb-0 text-danger"><?php echo INST_CURRENCY_SYMBOL; ?> <?php echo number_format($libraryData['total_fines'], 2); ?></h3>
            </div>
        </div>
    </div>
</div>
