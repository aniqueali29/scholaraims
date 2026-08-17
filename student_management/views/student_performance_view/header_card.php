<div class="row mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-sm rounded-4 p-4 profile-card">
            <div class="d-flex flex-column flex-md-row align-items-center gap-4">
                <div class="position-relative">
                    <img src="<?php echo htmlspecialchars($avatar); ?>" class="rounded-circle shadow-sm profile-img" alt="<?php echo htmlspecialchars($dossier['student']['name']); ?>">
                    <span class="status-indicator"></span>
                </div>
                <div class="flex-grow-1 text-center text-md-start">
                    <div class="d-flex flex-column flex-md-row justify-content-between align-items-center">
                        <div>
                            <h3 class="fw-bold mb-1 text-dark"><?php echo htmlspecialchars($dossier['student']['name']); ?></h3>
                            <p class="text-muted mb-2">
                                <span class="badge bg-light text-dark border me-2">Roll No: <?php echo htmlspecialchars($dossier['student']['roll_no']); ?></span>
                                <span class="badge bg-light text-dark border me-2">Class: <?php echo htmlspecialchars($dossier['student']['class_name']); ?></span>
                                <?php if (!empty($dossier['student']['section'])): ?>
                                    <span class="badge bg-light text-dark border">Section: <?php echo htmlspecialchars($dossier['student']['section']); ?></span>
                                <?php endif; ?>
                            </p>
                        </div>
                        <div class="mt-3 mt-md-0 d-flex gap-2">
                            <button type="button" class="btn btn-outline-success btn-sm rounded-pill px-3" id="btnExportPerfData" data-student-id="<?php echo (int)$student_id; ?>">
                                <i class="fas fa-file-excel me-1"></i> Export Data
                            </button>
                            <button class="btn btn-outline-primary btn-sm rounded-pill px-3" onclick="window.print()">
                                <i class="fas fa-print me-1"></i> Print Dossier
                            </button>
                            <a href="<?php echo htmlspecialchars($back_url); ?>" class="btn btn-light btn-sm rounded-pill px-3 border js-btn-load-module" data-module="<?php echo htmlspecialchars($back_module); ?>">
                                <i class="fas fa-arrow-left me-1"></i> <?php echo htmlspecialchars($back_label); ?>
                            </a>
                        </div>
                    </div>
                    <div class="row g-2 mt-2 pt-2 border-top">
                        <div class="col-6 col-md-3">
                            <small class="text-muted d-block">Father's Name</small>
                            <span class="fw-semibold text-dark"><?php echo htmlspecialchars($dossier['student']['father_name'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="col-6 col-md-3">
                            <small class="text-muted d-block">Gender</small>
                            <span class="fw-semibold text-dark"><?php echo ucfirst(htmlspecialchars($dossier['student']['gender'] ?? 'N/A')); ?></span>
                        </div>
                        <div class="col-6 col-md-3">
                            <small class="text-muted d-block">Email Address</small>
                            <span class="fw-semibold text-dark text-truncate d-block"><?php echo htmlspecialchars($dossier['student']['email'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="col-6 col-md-3">
                            <small class="text-muted d-block">Phone / Mobile</small>
                            <span class="fw-semibold text-dark"><?php echo htmlspecialchars($dossier['student']['phone'] ?? 'N/A'); ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
