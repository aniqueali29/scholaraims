<?php
/**
 * View Partial: Academic Departments Analytics KPI Dashboard
 * 
 * Variables expected:
 * - $departments: array
 * - $total_techs: int
 * - $staff_users: array
 */
?>
<div class="row g-4 mb-5">
    <div class="col-xl-4 col-md-6">
        <div class="glass-panel p-4">
            <div class="d-flex align-items-center gap-4">
                <div class="icon-circle bg-primary-subtle text-primary">
                    <i class="fas fa-university"></i>
                </div>
                <div>
                    <h3 class="fw-800 mb-0"><?php echo count($departments); ?></h3>
                    <p class="text-muted small fw-bold mb-0 uppercase letter-spacing-1">Active Departments</p>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-4 col-md-6">
        <div class="glass-panel p-4">
            <div class="d-flex align-items-center gap-4">
                <div class="icon-circle bg-success-subtle text-success">
                    <i class="fas fa-layer-group"></i>
                </div>
                <div>
                    <h3 class="fw-800 mb-0"><?php echo $total_techs; ?></h3>
                    <p class="text-muted small fw-bold mb-0 uppercase letter-spacing-1">Technologies / Programs</p>
                </div>
            </div>
        </div>
    </div>
    <div class="col-xl-4 col-md-6">
        <div class="glass-panel p-4">
            <div class="d-flex align-items-center gap-4">
                <div class="icon-circle bg-warning-subtle text-warning">
                    <i class="fas fa-user-tie"></i>
                </div>
                <div>
                    <h3 class="fw-800 mb-0"><?php echo count($staff_users); ?></h3>
                    <p class="text-muted small fw-bold mb-0 uppercase letter-spacing-1">Assigned Leadership</p>
                </div>
            </div>
        </div>
    </div>
</div>
