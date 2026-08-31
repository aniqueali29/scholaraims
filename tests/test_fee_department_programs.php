<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeeService.php';

function assertFeePrograms(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionId = 0;
$departmentId = 0;
$technologyId = 0;
$exitCode = 0;

try {
    $institutionName = 'E2E_TEST Fee Programs ' . $suffix;
    $email = 'e2e-fee-programs-' . strtolower($suffix) . '@example.invalid';
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $stmt->bind_param('ss', $institutionName, $email);
    assertFeePrograms($stmt->execute(), 'Could not create test institution.');
    $institutionId = (int)$stmt->insert_id;
    $stmt->close();

    $departmentName = 'E2E Fee Department ' . $suffix;
    $stmt = $conn->prepare('INSERT INTO departments (institution_id, name) VALUES (?, ?)');
    $stmt->bind_param('is', $institutionId, $departmentName);
    assertFeePrograms($stmt->execute(), 'Could not create test department.');
    $departmentId = (int)$stmt->insert_id;
    $stmt->close();

    $programName = 'E2E Fee Program ' . $suffix;
    $stmt = $conn->prepare('INSERT INTO technologies (dept_id, name) VALUES (?, ?)');
    $stmt->bind_param('is', $departmentId, $programName);
    assertFeePrograms($stmt->execute(), 'Could not create test program.');
    $technologyId = (int)$stmt->insert_id;
    $stmt->close();

    $dashboard = (new FeeService($conn, $institutionId))->getDashboardData();
    $departments = $dashboard['departments'] ?? [];
    assertFeePrograms(count($departments) === 1, 'Fee dashboard returned an unexpected department list.');
    assertFeePrograms(isset($departments[0]['programs']) && is_array($departments[0]['programs']), 'Fee dashboard must provide a programs array for every department.');
    assertFeePrograms((int)($departments[0]['programs'][0]['id'] ?? 0) === $technologyId, 'Fee dashboard omitted the department program.');

    echo "Fee department program checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    if ($technologyId > 0) {
        $stmt = $conn->prepare('DELETE FROM technologies WHERE id = ?');
        $stmt->bind_param('i', $technologyId);
        $stmt->execute();
        $stmt->close();
    }
    if ($departmentId > 0) {
        $stmt = $conn->prepare('DELETE FROM departments WHERE id = ?');
        $stmt->bind_param('i', $departmentId);
        $stmt->execute();
        $stmt->close();
    }
    if ($institutionId > 0) {
        $stmt = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
    }
}

exit($exitCode);
