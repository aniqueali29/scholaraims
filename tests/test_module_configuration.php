<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/ModuleService.php';
require_once __DIR__ . '/../includes/app_context.php';
if (session_status() === PHP_SESSION_NONE) session_start();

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
    $_SESSION['institution_id'] = $institutionId;
    $admin = $conn->prepare("INSERT INTO users (institution_id,name,email,role,password,permissions) VALUES (?, 'E2E_TEST_Admin', ?, 'super_admin', ?, 'all')");
    $hash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
    $admin->bind_param('iss', $institutionId, $email, $hash);
    $admin->execute();
    $_SESSION['user_id'] = (int)$conn->insert_id;
    $_SESSION['email'] = $email;
    $admin->close();

    $service = new ModuleService($conn);
    $first = $service->updateEnabledModules($institutionId, 'timetable,unknown_module,sms_pro', $email);
    module_assert(($first['success'] ?? false) === true, 'First module update failed.');
    $firstModules = array_flip(explode(',', (string)$first['modules']));
    module_assert(isset($firstModules['students'], $firstModules['core_setup'], $firstModules['timetable']), 'Timetable did not retain its parent module and core student module.');
    module_assert(!isset($firstModules['unknown_module'], $firstModules['sms_pro']), 'Unknown or unentitled modules were persisted.');

    $second = $service->updateEnabledModules($institutionId, 'announcements', $email);
    module_assert(($second['success'] ?? false) === true, 'Second module update failed.');
    $secondModules = array_flip(explode(',', (string)$second['modules']));
    module_assert(isset($secondModules['students'], $secondModules['announcements']), 'Communications module was not persisted with the required student module.');
    module_assert(ModuleService::getParentModuleMap()['communication_logs'] === 'announcements', 'Communication logs no longer resolve to the Communications parent.');
    module_assert(ModuleService::getParentModuleMap()['timetable'] === 'core_setup', 'Timetable no longer resolves to the Core School Setup parent.');

    $portalCatalog = ModuleService::getStudentPortalModuleCatalog();
    module_assert(count($portalCatalog) === 13, 'Student portal catalog must contain exactly 13 modules.');
    $portalUpdate = $service->updateStudentPortalModules($institutionId, 'overview,fees,unknown_module', $email);
    module_assert(($portalUpdate['success'] ?? false) === true, 'Student portal module update failed.');
    module_assert(($portalUpdate['modules'] ?? '') === 'overview,fees', 'Student portal module whitelist was not enforced.');

    $portalInstitution = ['student_portal_modules' => 'overview,fees', 'enabled_modules' => 'students,finance'];
    module_assert(isStudentPortalModuleEnabled('overview', $portalInstitution), 'Enabled student dashboard was blocked.');
    module_assert(isStudentPortalModuleEnabled('fees', $portalInstitution), 'Enabled student fees module was blocked.');
    module_assert(!isStudentPortalModuleEnabled('homework', $portalInstitution), 'Disabled student homework module was allowed.');
    module_assert(!isStudentPortalModuleEnabled('invalid', $portalInstitution), 'Unknown student portal module was allowed.');

    $service->updateStudentPortalModules($institutionId, '', $email);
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

    $catalog = ModuleService::getModuleCatalog();
    module_assert(!isset($catalog['admit_cards']) && $catalog['exam_results']['name'] === 'Registration & Examinations',
        'Registration and admit cards must share one switch.');
    $enabled = $service->updateEnabledModules($institutionId, 'exam_results', $email);
    module_assert($enabled['success'] && $enabled['modules'] === 'exam_results,students', 'Unexpected registration dependencies.');
    $GLOBALS['institution'] = ['enabled_modules' => $enabled['modules']];
    $_SESSION['permissions'] = ['all'];
    foreach (['dashboard_examinations','exam_students','admit_card_builder','academic_policy_view','exam_results'] as $grant) {
        module_assert(checkPermission($grant), "Missing enabled registration grant: $grant");
    }
    module_assert(!checkPermission('registration_form'), 'Online Admissions must stay independent.');
    $disabled = $service->updateEnabledModules($institutionId, 'students,registration,admit_cards,admit_card_builder', $email);
    module_assert($disabled['success'], 'Unable to disable Registration & Examinations.');
    $GLOBALS['institution']['enabled_modules'] = $disabled['modules'];
    module_assert(checkPermission('registration_form') && !checkPermission('admit_card_builder')
        && !checkPermission('exam_students') && !checkPermission('academic_policy_view'), 'Old child flags must not restore registration.');
    require_once __DIR__ . '/../includes/registration_context.php';
    $_GET['inst_id'] = $institutionId;
    module_assert((int)resolveOnlineAdmissionInstitution($conn)['id'] === $institutionId, 'Online Admissions unavailable.');
    module_assert($service->updateEnabledModules($institutionId, 'students', $email)['success'], 'Unable to disable Online Admissions.');
    module_assert(resolveOnlineAdmissionInstitution($conn) === null, 'Disabled application still accessible.');
    module_assert((int)resolveRegistrationInstitution($conn)['id'] === $institutionId, 'Issued document lookup affected.');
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

        $deleteAdmin = $conn->prepare('DELETE FROM users WHERE institution_id = ? AND email = ?');
        $deleteAdmin->bind_param('is', $institutionId, $email);
        $deleteAdmin->execute();
        $deleteAdmin->close();
        $deleteInstitution = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $deleteInstitution->bind_param('i', $institutionId);
        $deleteInstitution->execute();
        $deleteInstitution->close();
    }
    session_abort();
}

exit($exitCode);
