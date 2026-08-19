<div class="row mb-4">
    <div class="col-12">
        <div class="card border-0 shadow-lg rounded-4 p-3 p-md-4 profile-card">
            <div class="d-flex flex-column flex-lg-row align-items-center align-items-lg-start gap-3 gap-lg-4 position-relative z-1">
                <div class="position-relative flex-shrink-0 mb-2 mb-lg-0">
                    <img src="<?php echo htmlspecialchars($avatar); ?>" class="rounded-circle shadow-sm profile-img" alt="<?php echo htmlspecialchars($dossier['student']['name']); ?>">
                    <span class="status-indicator bg-success"></span>
                </div>
                <div class="flex-grow-1 text-center text-lg-start w-100 min-w-0">
                    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-center align-items-sm-start gap-3">
                        <div class="min-w-0 text-center text-lg-start">
                            <h2 class="fw-bold mb-2 text-white profile-name text-break"><?php echo htmlspecialchars($dossier['student']['name']); ?></h2>
                            <div class="d-flex flex-wrap align-items-center justify-content-center justify-content-lg-start gap-2 mb-2">
                                <span class="badge badge-glass px-2.5 py-2 rounded-pill fs-7">
                                    <i class="fas fa-id-card me-1 opacity-75"></i> Roll: <strong><?php echo htmlspecialchars($dossier['student']['roll_no']); ?></strong>
                                </span>
                                <span class="badge badge-glass px-2.5 py-2 rounded-pill fs-7">
                                    <i class="fas fa-graduation-cap me-1 opacity-75"></i> Class: <strong><?php echo htmlspecialchars($dossier['student']['class_name']); ?></strong>
                                </span>
                                <?php if (!empty($dossier['student']['section'])): ?>
                                    <span class="badge badge-glass px-2.5 py-2 rounded-pill fs-7">
                                        <i class="fas fa-layer-group me-1 opacity-75"></i> Sec: <strong><?php echo htmlspecialchars($dossier['student']['section']); ?></strong>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="d-flex flex-wrap justify-content-center justify-content-sm-end gap-2 flex-shrink-0 w-100 w-sm-auto">
                            <button type="button" class="btn btn-success btn-sm rounded-pill px-3 py-2 shadow-sm border-0 fw-semibold" id="btnExportPerfData" data-student-id="<?php echo (int)$student_id; ?>">
                                <i class="fas fa-file-excel me-1"></i> Export Data
                            </button>
                            <a href="<?php echo htmlspecialchars($back_url); ?>" class="btn btn-light btn-sm rounded-pill px-3 py-2 shadow-sm border-0 fw-bold text-dark js-btn-load-module" data-module="<?php echo htmlspecialchars($back_module); ?>">
                                <i class="fas fa-arrow-left me-1"></i> <?php echo htmlspecialchars($back_label); ?>
                            </a>
                        </div>
                    </div>
                    <div class="row g-3 mt-2 pt-3 border-top border-white border-opacity-10">
                        <div class="col-6 col-sm-6 col-xl-3">
                            <small class="info-label d-block text-uppercase fw-semibold mb-1" style="color: #94a3b8;">Father's Name</small>
                            <span class="info-value fw-bold text-white fs-6 d-block text-truncate" title="<?php echo htmlspecialchars($dossier['student']['father_name'] ?? ''); ?>">
                                <?php echo !empty($dossier['student']['father_name']) ? htmlspecialchars($dossier['student']['father_name']) : 'N/A'; ?>
                            </span>
                        </div>
                        <div class="col-6 col-sm-6 col-xl-3">
                            <small class="info-label d-block text-uppercase fw-semibold mb-1" style="color: #94a3b8;">Gender</small>
                            <span class="info-value fw-bold text-white fs-6 d-block text-truncate">
                                <?php echo !empty($dossier['student']['gender']) ? ucfirst(htmlspecialchars($dossier['student']['gender'])) : 'N/A'; ?>
                            </span>
                        </div>
                        <div class="col-6 col-sm-6 col-xl-3">
                            <small class="info-label d-block text-uppercase fw-semibold mb-1" style="color: #94a3b8;">Email Address</small>
                            <span class="info-value fw-bold text-white fs-6 d-block text-truncate" title="<?php echo htmlspecialchars($dossier['student']['email'] ?? ''); ?>">
                                <?php echo !empty($dossier['student']['email']) ? htmlspecialchars($dossier['student']['email']) : 'N/A'; ?>
                            </span>
                        </div>
                        <div class="col-6 col-sm-6 col-xl-3">
                            <small class="info-label d-block text-uppercase fw-semibold mb-1" style="color: #94a3b8;">Phone / Mobile</small>
                            <span class="info-value fw-bold text-white fs-6 d-block text-truncate" title="<?php echo htmlspecialchars($dossier['student']['phone'] ?? ''); ?>">
                                <?php 
                                    $phone = !empty($dossier['student']['phone']) ? $dossier['student']['phone'] : ($dossier['student']['parent_phone'] ?? '');
                                    echo !empty($phone) ? htmlspecialchars($phone) : 'N/A';
                                ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
