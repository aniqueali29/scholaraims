<?php
/**
 * View Partial: Recipient Profile Header & Communication KPI Badges
 * 
 * Variables expected:
 * - $person_avatar: ?string
 * - $person_name: string
 * - $person_meta: string
 * - $phone: ?string
 * - $person_email: ?string
 * - $student_id: ?int
 * - $stats: array ['delivered' => int, 'accepted' => int, 'failed' => int, 'pending' => int]
 */
?>
<div class="glass-card-premium p-4 mb-4" style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 20px; box-shadow: 0 4px 12px rgba(0,0,0,0.03);">
    <div class="d-flex flex-column flex-xl-row align-items-center justify-content-between gap-3">
        <!-- Left: Avatar & Info -->
        <div class="d-flex flex-column flex-sm-row align-items-center align-items-sm-start gap-3 min-w-0">
            <div class="position-relative flex-shrink-0">
                <div class="rounded-circle shadow-sm overflow-hidden" style="width: 70px; height: 70px; border: 3px solid #e0e7ff;">
                    <?php if ($person_avatar): ?>
                    <img src="<?php echo htmlspecialchars($person_avatar); ?>" alt="<?php echo htmlspecialchars($person_name); ?>" style="width: 100%; height: 100%; object-fit: cover;">
                    <?php else: ?>
                    <span class="d-flex w-100 h-100 align-items-center justify-content-center bg-light text-primary" aria-hidden="true"><i class="ti <?php echo htmlspecialchars($report_data['person_icon'] ?? 'ti-user'); ?> fs-2"></i></span>
                    <?php endif; ?>
                </div>
                <div class="position-absolute bottom-0 end-0 bg-success border border-white border-2 rounded-circle" style="width: 16px; height: 16px;"></div>
            </div>
            <div class="text-center text-sm-start min-w-0">
                <h3 class="fw-800 mb-1 text-truncate" style="font-size: 1.25rem; letter-spacing: -0.02em; color: #0f172a;"><?php echo htmlspecialchars($person_name); ?></h3>
                <p class="text-muted mb-2 fw-semibold small opacity-75"><?php echo htmlspecialchars($person_meta); ?></p>
                <div class="d-flex flex-wrap justify-content-center justify-content-sm-start gap-2">
                    <?php if ($phone && $phone !== 'N/A'): ?>
                    <span class="badge bg-light border text-dark rounded-pill px-3 py-2 shadow-none fw-semibold" style="font-size: 0.78rem;">
                        <i class="ti ti-phone-calling me-1 text-primary"></i> <?php echo htmlspecialchars($phone); ?>
                    </span>
                    <?php endif; ?>
                    <?php if (!empty($person_email)): ?>
                    <a href="mailto:<?php echo htmlspecialchars($person_email); ?>" class="badge bg-light border text-dark rounded-pill px-3 py-2 shadow-none text-decoration-none fw-semibold" style="font-size: 0.78rem;">
                        <i class="ti ti-mail me-1 text-primary"></i> <?php echo htmlspecialchars($person_email); ?>
                    </a>
                    <?php endif; ?>
                    <?php if ($student_id): ?>
                    <button class="btn btn-sm btn-light border rounded-pill px-3 py-1 fw-bold shadow-none js-btn-load-module" data-module="student_performance_view.php?student_id=<?php echo (int)$student_id; ?>" style="font-size: 0.78rem;">
                        <i class="ti ti-external-link me-1"></i> View Profile
                    </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Right: Stat Badges -->
        <div class="d-flex align-items-center gap-2 flex-shrink-0 mt-2 mt-xl-0 ms-xl-auto">
            <div class="stat-badge-premium" style="background: #f0fdf4; border: 1px solid #dcfce7; min-width: 85px; padding: 10px 14px; border-radius: 14px; text-align: center;">
                <div class="fw-800 fs-4" style="color: #15803d; line-height: 1.1;"><?php echo (int)($stats['delivered'] ?? 0); ?></div>
                <div class="fw-bold mt-1" style="font-size: 0.65rem; color: #15803d; letter-spacing: 0.05em;">DELIVERED</div>
            </div>
            <div class="stat-badge-premium" style="background: #fef2f2; border: 1px solid #fee2e2; min-width: 85px; padding: 10px 14px; border-radius: 14px; text-align: center;">
                <div class="fw-800 fs-4" style="color: #b91c1c; line-height: 1.1;"><?php echo (int)($stats['failed'] ?? 0); ?></div>
                <div class="fw-bold mt-1" style="font-size: 0.65rem; color: #b91c1c; letter-spacing: 0.05em;">FAILED</div>
            </div>
            <div class="stat-badge-premium" style="background: #fffbeb; border: 1px solid #fef3c7; min-width: 85px; padding: 10px 14px; border-radius: 14px; text-align: center;">
                <div class="fw-800 fs-4" style="color: #b45309; line-height: 1.1;"><?php echo (int)($stats['pending'] ?? 0); ?></div>
                <div class="fw-bold mt-1" style="font-size: 0.65rem; color: #b45309; letter-spacing: 0.05em;">QUEUED</div>
            </div>
            <div class="stat-badge-premium" style="background: #eff6ff; border: 1px solid #bfdbfe; min-width: 85px; padding: 10px 14px; border-radius: 14px; text-align: center;">
                <div class="fw-800 fs-4" style="color: #1d4ed8; line-height: 1.1;"><?php echo (int)($stats['accepted'] ?? 0); ?></div>
                <div class="fw-bold mt-1" style="font-size: 0.65rem; color: #1d4ed8; letter-spacing: 0.05em;">ACCEPTED</div>
            </div>
        </div>
    </div>
</div>
