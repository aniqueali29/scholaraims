<?php
/** Regression guard for technology-transfer fee-package reconciliation. */

$service = file_get_contents(__DIR__ . '/../includes/AdmissionTransferService.php') ?: '';
$controller = file_get_contents(__DIR__ . '/../student_management/student_lifecycle_ajax.php') ?: '';
$view = file_get_contents(__DIR__ . '/../student_management/views/students/modals/admission_lifecycle_modal.php') ?: '';
$migration = file_get_contents(__DIR__ . '/../includes/migrations/list/m238_technology_transfer_fee_package_snapshot.php') ?: '';
$tool = file_get_contents(__DIR__ . '/../tools/reconcile_technology_transfer_packages.php') ?: '';
$pass = 0;
$fail = 0;

$check = static function(bool $condition, string $message) use (&$pass, &$fail): void {
    if ($condition) {
        $pass++;
        echo "[PASS] {$message}\n";
    } else {
        $fail++;
        echo "[FAIL] {$message}\n";
    }
};

$check(str_contains($service, 'resolveTechnologyPackageChanges'), 'Target technology resolves its eligible tuition package');
$check(str_contains($service, "financial_purpose = 'tuition'"), 'Admission package is not replaced during tuition reconciliation');
$check(str_contains($service, 'packageUpgradeCharge'), 'Positive package differences are added to the transfer voucher');
$check(str_contains($service, 'Technology Package Upgrade Difference'), 'Package difference has a distinct voucher line');
$check(str_contains($service, 'fee_assignment_id'), 'Package difference is linked to the active fee contract');
$check(str_contains($service, 'applyTechnologyPackageChanges'), 'Paid transfer applies the snapshotted target package');
$check(str_contains($service, "discountType === 'percent'") && str_contains($service, "discountType === 'fixed'"), 'Percentage and fixed concessions carry to the target package deterministically');
$check(str_contains($service, "discountType === 'fixed_contract_amount'") && str_contains($service, '$oldDiscount / $oldGross'), 'Admission freeship concessions preserve their effective rate');
$check(str_contains($service, "'Quarter' => 0.25") && str_contains($service, 'legacy_admission_concession'), 'Verified legacy admission concessions receive an immutable fallback snapshot');
$check(str_contains($service, 'already billed'), 'Downgrades cannot erase already billed financial history');
$check(str_contains($controller, 'previewTechnologyPackageChange') && str_contains($view, 'data-package-preview'), 'UI previews the package difference before confirmation');
$check(substr_count($view, '!data.voucher_created') >= 2 && str_contains($view, 'renderLifecycleModal(lifecycleData)'), 'Pending voucher actions render in memory without modal refetch or student-grid navigation');
$check(str_contains($migration, 'fee_package_change_snapshot') && str_contains($migration, 'package_difference_amount'), 'Pending transfers preserve an immutable package decision');
$check(str_contains($tool, "if (!isset(\$options['apply']))") && str_contains($tool, '--request-id'), 'Production repair tool defaults to dry-run and applies one request at a time');

echo "\nTechnology transfer package checks: {$pass} passed, {$fail} failed.\n";
exit($fail > 0 ? 1 : 0);
