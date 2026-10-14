<?php
/**
 * Student 360° Profile - Admissions & Lifecycle History Tab Partial
 * ScholarAIMS Enterprise Admission Lifecycle Architecture
 */
?>

<!-- Admission History & Academic Lifecycle -->
<div class="glass-panel p-4 mb-4" style="background: #ffffff; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.05); border: 1px solid #e2e8f0;">
    <div class="d-flex align-items-center justify-content-between mb-3 border-bottom pb-2">
        <div class="d-flex align-items-center gap-2">
            <span class="rounded-circle bg-primary-subtle text-primary d-flex align-items-center justify-content-center" style="width: 36px; height: 36px;">
                <i class="fas fa-stream"></i>
            </span>
            <h6 class="fw-bold mb-0 text-dark">Enrollment & Admission History</h6>
        </div>
        <span class="badge bg-light text-secondary border">Multi-Admission Record</span>
    </div>

    <?php if (empty($admissions_history)): ?>
        <p class="text-muted small mb-0">No historical admission records tracked.</p>
    <?php else: ?>
        <div class="position-relative ps-4 py-2">
            <?php foreach ($admissions_history as $idx => $adm): 
                $st = strtolower($adm['status'] ?? 'active');
                $badgeStyle = 'bg-secondary';
                if ($st === 'active') $badgeStyle = 'bg-success';
                elseif ($st === 'frozen') $badgeStyle = 'bg-info text-white';
                elseif ($st === 'cancelled') $badgeStyle = 'bg-danger text-white';
                elseif ($st === 'dropped_out') $badgeStyle = 'bg-warning text-dark';
                elseif ($st === 'completed') $badgeStyle = 'bg-purple text-white" style="background:#7e22ce;';
                elseif ($st === 'transferred') $badgeStyle = 'bg-primary text-white';
                elseif ($st === 're_admitted') $badgeStyle = 'bg-teal text-white" style="background:#0d9488;';
            ?>
                <div class="border-start border-3 border-primary ps-3 pb-3 position-relative mb-2">
                    <div class="position-absolute translate-middle-x rounded-circle bg-primary text-white d-flex align-items-center justify-content-center fw-bold" style="left: -1px; top: 0; width: 24px; height: 24px; font-size: 0.75rem;">
                        <?= $idx + 1 ?>
                    </div>
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <span class="fw-bold text-dark fs-6"><?= htmlspecialchars($adm['session_name'] ?? 'Academic Session'); ?></span>
                            <span class="mx-2 text-muted">&bull;</span>
                            <span class="badge bg-light text-primary border fw-bold"><?= htmlspecialchars($adm['roll_number']); ?></span>
                        </div>
                        <span class="badge <?= $badgeStyle ?> rounded-pill px-3 py-1 text-uppercase fw-semibold"><?= htmlspecialchars($st) ?></span>
                    </div>
                    
                    <div class="row g-2 mt-1 text-muted small">
                        <div class="col-sm-6 col-md-3">
                            <i class="fas fa-microchip me-1 text-secondary"></i>
                            <strong>Discipline:</strong> <?= htmlspecialchars($adm['technology_name'] ?? 'General'); ?>
                        </div>
                        <div class="col-sm-6 col-md-3">
                            <i class="fas fa-calendar-alt me-1 text-secondary"></i>
                            <strong>Date:</strong> <?= htmlspecialchars($adm['admission_date'] ?? '-'); ?>
                        </div>
                        <div class="col-sm-6 col-md-3">
                            <i class="fas fa-sun me-1 text-secondary"></i>
                            <strong>Shift:</strong> <?= htmlspecialchars($adm['shift'] ?? 'Morning'); ?>
                        </div>
                        <div class="col-sm-6 col-md-3">
                            <i class="fas fa-tag me-1 text-secondary"></i>
                            <strong>Type:</strong> <?= htmlspecialchars($adm['admission_type'] ?? 'regular'); ?>
                        </div>
                        <?php
                            $concType = $adm['concession_type'] ?? 'None';
                            $concColors = [
                                'Half'         => 'color:#854d0e;background:#fef9c3;',
                                'Quarter'      => 'color:#b45309;background:#fffbeb;',
                                'Full'         => 'color:#166534;background:#dcfce7;',
                                'Re-Adm'       => 'color:#4338ca;background:#e0e7ff;',
                                'Custom/Legacy'=> 'color:#374151;background:#f3f4f6;',
                            ];
                            if ($concType && $concType !== 'None'):
                        ?>
                        <div class="col-12 mt-1">
                            <i class="fas fa-tag me-1 text-warning"></i>
                            <strong>Concession:</strong>
                            <span class="badge rounded-pill px-2 py-1 ms-1" style="<?= $concColors[$concType] ?? 'color:#374151;background:#f3f4f6;' ?>">
                                <?= htmlspecialchars($concType) ?>
                            </span>
                        </div>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($adm['remarks'])): ?>
                        <div class="mt-2 p-2 bg-light rounded small text-secondary">
                            <i class="fas fa-info-circle me-1 text-primary"></i>
                            <?= nl2br(htmlspecialchars($adm['remarks'])); ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
