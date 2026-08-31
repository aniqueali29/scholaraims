<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/IdCardService.php';
require_once __DIR__ . '/../includes/QrService.php';

function identity_assert(bool $condition, string $message): void {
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
        $name = 'E2E_TEST Identity ' . $label . ' ' . $suffix;
        $email = 'e2e-identity-' . $label . '-' . strtolower($suffix) . '@example.invalid';
        $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
        $stmt->bind_param('ss', $name, $email);
        identity_assert($stmt->execute(), 'Could not create test institution.');
        $institutionIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }

    [$firstInstitutionId, $secondInstitutionId] = $institutionIds;
    foreach ($institutionIds as $index => $institutionId) {
        $rollNo = 'E2E-ID-' . $index . '-' . $suffix;
        $name = 'E2E Identity Student ' . $index;
        $stmt = $conn->prepare("INSERT INTO students (institution_id, roll_no, name, class_name, section, status) VALUES (?, ?, ?, 'E2E Identity', 'A', 'active')");
        $stmt->bind_param('iss', $institutionId, $rollNo, $name);
        identity_assert($stmt->execute(), 'Could not create test student.');
        $studentIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }

    [$firstStudentId, $secondStudentId] = $studentIds;
    $cards = IdCardService::getStudentsForIdCardPrint($conn, $firstInstitutionId, [$firstStudentId, $secondStudentId], false);
    identity_assert(count($cards) === 1 && (int)$cards[0]['id'] === $firstStudentId, 'ID card print included a foreign student.');

    $qr = QrService::fetchStudents($conn, $firstInstitutionId, []);
    identity_assert(($qr['success'] ?? false) === true, 'QR student query failed.');
    identity_assert(count($qr['students'] ?? []) === 1 && (int)$qr['students'][0]['serial'] === $firstStudentId, 'QR generator included a foreign student.');

    $count = QrService::countStudents($conn, $firstInstitutionId, []);
    identity_assert(($count['count'] ?? 0) === 1, 'QR student count crossed an institution boundary.');

    echo "Identity document isolation checks passed.\n";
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
