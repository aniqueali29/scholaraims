<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/ModuleService.php';
require_once __DIR__ . '/../includes/app_context.php';

function module_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$suffix = bin2hex(random_bytes(4));
$email = 'E2E_TEST_modules_' . $suffix . '@example.invalid';
$institutionId = 0;
$exitCode = 0;

try {
    $name = 'E2E_TEST Module Configuration ' . strtoupper($suffix);
    $insert = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status, enabled_modules) VALUES (?, ?, 'approved', '')");
    $insert->bind_param('ss', $name, $email);
    $insert->execute();
    $institutionId = (int)$conn->insert_id;
    $insert->close();
    $_SESSION['role'] = 'super_admin';
    $_SESSION['email'] = 'E2E_TEST_automation@example.invalid';
    $_SESSION['institution_id'] = $institutionId;

    $service = new ModuleService($conn);
    $first = $service->updateEnabledModules($institutionId, 'timetable,unknown_module,sms_pro', 'E2E_TEST_automation@example.invalid');
    module_assert(($first['success'] ?? false) === true, 'First module update failed.');
    $firstModules = array_flip(explode(',', (string)$first['modules']));
    module_assert(isset($firstModules['students'], $firstModules['core_setup'], $firstModules['timetable']), 'Timetable did not retain its parent module and core student module.');
    module_assert(!isset($firstModules['unknown_module'], $firstModules['sms_pro']), 'Unknown or unentitled modules were persisted.');

    $second = $service->updateEnabledModules($institutionId, 'announcements', 'E2E_TEST_automation@example.invalid');
    module_assert(($second['success'] ?? false) === true, 'Second module update failed.');
    $secondModules = array_flip(explode(',', (string)$second['modules']));
    module_assert(isset($secondModules['students'], $secondModules['announcements']), 'Communications module was not persisted with the required student module.');
    module_assert(ModuleService::getParentModuleMap()['communication_logs'] === 'announcements', 'Communication logs no longer resolve to the Communications parent.');
    module_assert(ModuleService::getParentModuleMap()['timetable'] === 'core_setup', 'Timetable no longer resolves to the Core School Setup parent.');

    $portalCatalog = ModuleService::getStudentPortalModuleCatalog();
    module_assert(count($portalCatalog) === 13, 'Student portal catalog must contain exactly 13 modules.');
    $portalUpdate = $service->updateStudentPortalModules($institutionId, 'overview,fees,unknown_module', 'E2E_TEST_automation@example.invalid');
    module_assert(($portalUpdate['success'] ?? false) === true, 'Student portal module update failed.');
    module_assert(($portalUpdate['modules'] ?? '') === 'overview,fees', 'Student portal module whitelist was not enforced.');

    $portalInstitution = ['student_portal_modules' => 'overview,fees', 'enabled_modules' => 'students,finance'];
    module_assert(isStudentPortalModuleEnabled('overview', $portalInstitution), 'Enabled student dashboard was blocked.');
    module_assert(isStudentPortalModuleEnabled('fees', $portalInstitution), 'Enabled student fees module was blocked.');
    module_assert(!isStudentPortalModuleEnabled('homework', $portalInstitution), 'Disabled student homework module was allowed.');
    module_assert(!isStudentPortalModuleEnabled('invalid', $portalInstitution), 'Unknown student portal module was allowed.');

    $service->updateStudentPortalModules($institutionId, '', 'E2E_TEST_automation@example.invalid');
    $readPortal = $conn->prepare('SELECT student_portal_modules FROM institutions WHERE id = ?');
    $readPortal->bind_param('i', $institutionId);
    $readPortal->execute();
    $storedPortalModules = $readPortal->get_result()->fetch_assoc()['student_portal_modules'] ?? null;
    $readPortal->close();
    module_assert($storedPortalModules === '', 'Disabling every student portal module was not persisted.');

    $audit = $conn->prepare("SELECT COUNT(*) AS total FROM admin_logs WHERE institution_id = ? AND action = 'MODULE_CONFIG_UPDATE'");
    $audit->bind_param('i', $institutionId);
    $audit->execute();
    $auditCount = (int)($audit->get_result()->fetch_assoc()['total'] ?? 0);
    $audit->close();
    module_assert($auditCount === 2, 'Module changes did not create the expected audit records.');

    $portalAudit = $conn->prepare("SELECT COUNT(*) AS total FROM admin_logs WHERE institution_id = ? AND action = 'STUDENT_PORTAL_MODULE_CONFIG_UPDATE'");
    $portalAudit->bind_param('i', $institutionId);
    $portalAudit->execute();
    $portalAuditCount = (int)($portalAudit->get_result()->fetch_assoc()['total'] ?? 0);
    $portalAudit->close();
    module_assert($portalAuditCount === 2, 'Student portal module changes did not create audit records.');

    echo "Module configuration check passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    if ($institutionId > 0) {
        $deleteAudit = $conn->prepare('DELETE FROM admin_logs WHERE institution_id = ?');
        $deleteAudit->bind_param('i', $institutionId);
        $deleteAudit->execute();
        $deleteAudit->close();

        $deleteInstitution = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $deleteInstitution->bind_param('i', $institutionId);
        $deleteInstitution->execute();
        $deleteInstitution->close();
    }
    unset($_SESSION['role'], $_SESSION['email'], $_SESSION['institution_id']);
}

exit($exitCode);
