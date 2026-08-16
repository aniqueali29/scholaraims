<?php
/**
 * View Partial: Staff HR Dossier KPI Summary Cards
 * 
 * Variables expected:
 * - $staff: array
 * - $experience: string
 * - $permsCount: int
 */
$employmentType = ucfirst(str_replace('_', ' ', $staff['employment_type'] ?? 'Full-time'));
$roleLabel      = ucfirst(str_replace('_', ' ', $staff['role'] ?? 'Staff'));
?>
<div class="audit-kpi-grid mb-4">
    <div class="audit-kpi-card">
        <div class="audit-kpi-icon green">
            <i class="fas fa-calendar-check"></i>
        </div>
        <div class="audit-kpi-body">
            <div class="audit-kpi-label">Work Experience</div>
            <div class="audit-kpi-value" style="font-size:1.35rem;"><?= htmlspecialchars($experience) ?></div>
        </div>
    </div>

    <div class="audit-kpi-card">
        <div class="audit-kpi-icon blue">
            <i class="fas fa-file-contract"></i>
        </div>
        <div class="audit-kpi-body">
            <div class="audit-kpi-label">Employment Mode</div>
            <div class="audit-kpi-value" style="font-size:1.25rem;"><?= htmlspecialchars($employmentType) ?></div>
        </div>
    </div>

    <div class="audit-kpi-card">
        <div class="audit-kpi-icon indigo">
            <i class="fas fa-shield-halved"></i>
        </div>
        <div class="audit-kpi-body">
            <div class="audit-kpi-label">Active Modules</div>
            <div class="audit-kpi-value" style="font-size:1.35rem;"><?= (int)$permsCount ?></div>
        </div>
    </div>

    <div class="audit-kpi-card">
        <div class="audit-kpi-icon rose">
            <i class="fas fa-id-badge"></i>
        </div>
        <div class="audit-kpi-body">
            <div class="audit-kpi-label">Assigned Role</div>
            <div class="audit-kpi-value" style="font-size:1.25rem;"><?= htmlspecialchars($roleLabel) ?></div>
        </div>
    </div>
</div>
