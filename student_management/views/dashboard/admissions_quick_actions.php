<?php
$actions = [];
$role = strtolower((string)($_SESSION['role'] ?? ''));
$canViewIntake = checkPermission('admission_intake') || checkPermission('finance') || checkPermission('fee_invoices')
    || in_array($role, ['admin', 'super_admin', 'accountant'], true);
$canCollectFees = checkPermission('admission_collect_fees') || $canViewIntake;
$canOperateStudents = !empty($capabilities['can_students']) || checkPermission('students');
$canOperateLifecycle = checkPermission('admission_lifecycle')
    || in_array($role, ['admin', 'super_admin', 'accountant'], true);
$canViewReports = checkPermission('admission_reports') || $canOperateStudents || checkPermission('registration_records')
    || checkPermission('fee_invoices') || checkPermission('finance')
    || in_array($role, ['admin', 'super_admin', 'accountant', 'admissions', 'admission_officer', 'registrar', 'registration', 'operator'], true);
if ($canViewIntake) {
    $actions[] = ['label' => 'Admission Intake', 'module' => 'admission_form_vouchers.php', 'icon' => 'fa-clipboard-list', 'tone' => 'blue'];
}
if ($canOperateStudents) {
    $actions[] = ['label' => 'Admission Queue', 'module' => 'students.php?context=admission&status=all', 'icon' => 'fa-list-check', 'tone' => 'green'];
}
if ($canCollectFees || $canOperateLifecycle) {
    $actions[] = ['label' => 'Collect Fees', 'module' => 'admission_collect_fees.php', 'icon' => 'fa-cash-register', 'tone' => 'amber'];
}
if ($canViewReports) {
    $actions[] = ['label' => 'Admission Reports', 'module' => 'admission_reports.php', 'icon' => 'fa-chart-column', 'tone' => 'slate'];
}
?>
<nav class="admission-quick-actions" id="admissions-quick-actions" aria-label="Admission quick actions">
    <?php foreach ($actions as $action): ?>
        <button type="button" class="admission-quick-action is-<?= $action['tone'] ?>" data-dashboard-module="<?= htmlspecialchars($action['module']) ?>">
            <i class="fas <?= htmlspecialchars($action['icon']) ?>"></i>
            <span><?= htmlspecialchars($action['label']) ?></span>
        </button>
    <?php endforeach; ?>
</nav>
