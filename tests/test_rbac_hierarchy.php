<?php

require_once __DIR__ . '/../includes/RolePermissionCatalog.php';

function rbacHierarchyAssert(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
}

$hierarchy = RolePermissionCatalog::hierarchy();
$accounts = RolePermissionCatalog::permissionsForBundle('accounts_full');
$admissions = RolePermissionCatalog::permissionsForBundle('admissions_full');
$hod = RolePermissionCatalog::permissionsForRole('hod');
$admissionsHod = RolePermissionCatalog::permissionsForRole('admissions_hod');
$admissionOfficer = RolePermissionCatalog::permissionsForRole('admission_officer');
$intake = file_get_contents(__DIR__ . '/../student_management/admission_form_vouchers.php') ?: '';

rbacHierarchyAssert(($hierarchy['version'] ?? 0) === 1, 'RBAC hierarchy version is explicit');
rbacHierarchyAssert(in_array('finance_settings', $accounts, true) && in_array('fee_invoices', $accounts, true), 'Complete Accounts bundle includes operations and settings');
rbacHierarchyAssert(in_array('issue_admission_form_voucher', $admissions, true), 'Admissions bundle grants the narrow voucher-issue action');
rbacHierarchyAssert(in_array('admission_installment_terms', $admissionOfficer, true) && !in_array('fee_invoice_adjust', $admissionOfficer, true), 'Admissions Officer can set admission installments without finance schedule adjustment access');
rbacHierarchyAssert(in_array('students', $hod, true) && in_array('performance', $hod, true) && in_array('manage_classes', $hod, true), 'HOD profile can review and manage assigned students and academics');
rbacHierarchyAssert(in_array('issue_admission_form_voucher', $admissionsHod, true), 'Admissions HOD receives voucher-issue permission');
rbacHierarchyAssert(in_array('delete_admission_form_voucher', $admissionsHod, true), 'Admissions HOD receives the narrow voucher-delete permission');
rbacHierarchyAssert(in_array('assigned_programs_only', RolePermissionCatalog::requirementsForBundle('hod_standard'), true), 'HOD bundle declares its program-scope requirement');
rbacHierarchyAssert(str_contains($intake, "checkPermission('issue_admission_form_voucher')"), 'Voucher issuance enforces the admission-scoped action permission');
rbacHierarchyAssert(str_contains($intake, "checkPermission('delete_admission_form_voucher')"), 'Voucher deletion enforces the admission-scoped action permission');
rbacHierarchyAssert(str_contains($intake, '&& $can_delete_form_voucher'), 'Voucher deletion is hidden when its action permission is absent');
rbacHierarchyAssert(str_contains($intake, "checkPermission('admission_collect_fees')"), 'Admission fee collection visibility uses its admission-scoped permission');

echo "RBAC hierarchy checks passed.\n";
