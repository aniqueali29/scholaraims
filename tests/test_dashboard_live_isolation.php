<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/DashboardService.php';

function dashboard_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionIds = [];
$studentIds = [];
$exitCode = 0;

try {
    foreach (['one', 'two'] as $label) {
        $name = 'E2E_TEST Dashboard ' . $label . ' ' . $suffix;
        $email = 'e2e-dashboard-' . $label . '-' . strtolower($suffix) . '@example.invalid';
        $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
        $stmt->bind_param('ss', $name, $email);
        dashboard_assert($stmt->execute(), 'Could not create test institution.');
        $institutionIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }

    foreach ($institutionIds as $index => $institutionId) {
        $rollNo = 'E2E-DASH-' . $index . '-' . $suffix;
        $name = 'E2E Dashboard Student ' . $index;
        $stmt = $conn->prepare("INSERT INTO students (institution_id, roll_no, name, class_name, status) VALUES (?, ?, ?, 'E2E Dashboard', 'active')");
        $stmt->bind_param('iss', $institutionId, $rollNo, $name);
        dashboard_assert($stmt->execute(), 'Could not create test student.');
        $studentIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }

    $metrics = DashboardService::getLiveDashboardUpdates($conn, $institutionIds[0], -1, false);
    dashboard_assert(($metrics['success'] ?? false) === true, 'Live dashboard update failed.');
    dashboard_assert((int)($metrics['total_students'] ?? 0) === 1, 'Live dashboard included another institution student.');
    dashboard_assert((int)($metrics['attendance']['present'] ?? 0) === 0, 'Unexpected attendance data was returned.');

    echo "Dashboard live isolation checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    foreach ($studentIds as $studentId) {
        $stmt = $conn->prepare('DELETE FROM students WHERE id = ?');
        $stmt->bind_param('i', $studentId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($institutionIds as $institutionId) {
        $stmt = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
    }
}

exit($exitCode);
