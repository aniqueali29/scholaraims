<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/ModuleService.php';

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

    $audit = $conn->prepare("SELECT COUNT(*) AS total FROM admin_logs WHERE institution_id = ? AND action = 'MODULE_CONFIG_UPDATE'");
    $audit->bind_param('i', $institutionId);
    $audit->execute();
    $auditCount = (int)($audit->get_result()->fetch_assoc()['total'] ?? 0);
    $audit->close();
    module_assert($auditCount === 2, 'Module changes did not create the expected audit records.');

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
}

exit($exitCode);
