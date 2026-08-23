<?php
/**
 * View Partial: Admissions Quick Actions Grid (Phase 4 MVP)
 * Permission-aware action buttons linking to verified real SPA modules.
 */
$can_records  = !empty($capabilities['can_admissions']) || checkPermission('registration_records');
$can_form     = !empty($capabilities['can_admissions']) || checkPermission('registration_form');
$can_students = !empty($capabilities['can_students']);

$actions = [];

if ($can_records) {
    $actions[] = [
        'icon'   => 'fa-user-check',
        'label'  => 'Applications',
        'module' => 'student_admissions.php',
        'color'  => 'rgba(37,99,235,0.1)',
        'text'   => '#2563eb',
        'desc'   => 'Inspect and process applications'
    ];
}

if ($can_form) {
    $actions[] = [
        'icon'   => 'fa-wpforms',
        'label'  => 'Form Builder',
        'module' => 'registration_builder.php',
        'color'  => 'rgba(22,163,74,0.1)',
        'text'   => '#16a34a',
        'desc'   => 'Customize registration form & steps'
    ];
    $actions[] = [
        'icon'   => 'fa-id-card',
        'label'  => 'Admit Cards',
        'module' => 'admit_card_builder.php',
        'color'  => 'rgba(139,92,246,0.1)',
        'text'   => '#8b5cf6',
        'desc'   => 'Configure admit card layout'
    ];
}

if ($can_students) {
    $actions[] = [
        'icon'   => 'fa-user-graduate',
        'label'  => 'Students',
        'module' => 'students.php',
        'color'  => 'rgba(75,73,172,0.1)',
        'text'   => '#4b49ac',
        'desc'   => 'View student database'
    ];
}

$actions[] = [
    'icon'   => 'fa-qrcode',
    'label'  => 'QR Codes',
    'module' => 'qr_generator.php',
    'color'  => 'rgba(100,116,139,0.1)',
    'text'   => '#64748b',
    'desc'   => 'Generate applicant / student QR codes'
];
?>
<div class="quick-actions-wrap" id="admissions-quick-actions">
    <div class="db-card-header">
        <div class="db-card-title">
            <i class="fas fa-bolt text-warning me-2"></i>
            Admissions Quick Actions
        </div>
    </div>
    <div class="actions-grid">
        <?php foreach ($actions as $action): ?>
            <button type="button"
                    data-dashboard-module="<?= htmlspecialchars($action['module']) ?>"
                    class="action-btn quick-action-btn qa-btn"
                    title="<?= htmlspecialchars($action['desc']) ?>">
                <div class="quick-action-icon" style="background: <?= $action['color'] ?>; color: <?= $action['text'] ?>;">
                    <i class="fas <?= $action['icon'] ?>"></i>
                </div>
                <span class="quick-action-label qa-label"><?= htmlspecialchars($action['label']) ?></span>
            </button>
        <?php endforeach; ?>
    </div>
</div>
