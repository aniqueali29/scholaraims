<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../includes/StaffService.php';

function staff_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$suffix = strtolower(bin2hex(random_bytes(4)));
$institutionId = 0;
$staffId = 0;
$exitCode = 0;

try {
    $institution = $conn->query('SELECT id, institution_name FROM institutions ORDER BY id ASC LIMIT 1')->fetch_assoc();
    staff_assert(is_array($institution), 'No institution is available for staff checks.');
    $institutionId = (int)$institution['id'];
    $service = new StaffService($conn);
    $email = 'e2e-staff-' . $suffix . '@example.invalid';
    $actor = 'E2E_TEST_staff_' . $suffix . '@example.invalid';

    $forgedCreate = $service->createStaff($institutionId, [
        'name' => 'E2E Test Forged Role',
        'email' => $email,
        'role' => 'super_admin',
    ], null, $actor, $institution);
    staff_assert(($forgedCreate['success'] ?? true) === false, 'Privileged role was accepted during staff creation.');

    $existsStmt = $conn->prepare('SELECT id FROM users WHERE email = ?');
    $existsStmt->bind_param('s', $email);
    $existsStmt->execute();
    staff_assert(!$existsStmt->get_result()->fetch_assoc(), 'Rejected staff creation left an account behind.');
    $existsStmt->close();

    $name = 'E2E Test Staff ' . $suffix;
    $password = password_hash('E2E_TEST_not_used', PASSWORD_DEFAULT);
    $role = 'staff';
    $insertStaff = $conn->prepare('INSERT INTO users (institution_id, name, email, password, role) VALUES (?, ?, ?, ?, ?)');
    $insertStaff->bind_param('issss', $institutionId, $name, $email, $password, $role);
    staff_assert($insertStaff->execute(), 'Could not create disposable staff account.');
    $staffId = (int)$insertStaff->insert_id;
    $insertStaff->close();

    $forgedUpdate = $service->updateStaff($institutionId, [
        'id' => $staffId,
        'name' => $name,
        'email' => $email,
        'role' => 'institution_admin',
    ], null, $actor);
    staff_assert(($forgedUpdate['success'] ?? true) === false, 'Privileged role was accepted during staff update.');

    $roleStmt = $conn->prepare('SELECT role FROM users WHERE id = ? AND institution_id = ?');
    $roleStmt->bind_param('ii', $staffId, $institutionId);
    $roleStmt->execute();
    staff_assert(($roleStmt->get_result()->fetch_assoc()['role'] ?? '') === 'staff', 'Rejected role update changed the account role.');
    $roleStmt->close();

    echo "Staff role boundary checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    if ($staffId > 0) {
        $deleteStaff = $conn->prepare('DELETE FROM users WHERE id = ? AND institution_id = ?');
        $deleteStaff->bind_param('ii', $staffId, $institutionId);
        $deleteStaff->execute();
        $deleteStaff->close();
    }
}

exit($exitCode);
