<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/session_config.php';
require_once __DIR__ . '/../includes/student_security_helpers.php';
require_once __DIR__ . '/../includes/StudentPortalService.php';
require_once __DIR__ . '/../includes/AttachmentService.php';

function student_identity_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionIds = [];
$userId = 0;
$foreignUserId = 0;
$studentIds = [];
$academicClassIds = [];
$announcementId = 0;
$exitCode = 0;

try {
    foreach (['one', 'two'] as $label) {
        $name = 'E2E_TEST Student Identity ' . $label . ' ' . $suffix;
        $email = 'e2e-student-identity-' . $label . '-' . strtolower($suffix) . '@example.invalid';
        $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
        $stmt->bind_param('ss', $name, $email);
        student_identity_assert($stmt->execute(), 'Could not create test institution.');
        $institutionIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }

    $username = 'e2e_identity_' . strtolower($suffix);
    $password = password_hash('E2E_TEST_password', PASSWORD_DEFAULT);
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, is_verified) VALUES (?, 'E2E Student', ?, ?, ?, 'student', 1)");
    $email = 'e2e-student-user-' . strtolower($suffix) . '@example.invalid';
    $stmt->bind_param('isss', $institutionIds[0], $email, $username, $password);
    student_identity_assert($stmt->execute(), 'Could not create test student user.');
    $userId = (int)$stmt->insert_id;
    $stmt->close();

    $foreignEmail = 'e2e-student-foreign-' . strtolower($suffix) . '@example.invalid';
    $foreignUsername = 'foreign_' . $username;
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, is_verified) VALUES (?, 'E2E Foreign Student', ?, ?, ?, 'student', 1)");
    $stmt->bind_param('isss', $institutionIds[1], $foreignEmail, $foreignUsername, $password);
    student_identity_assert($stmt->execute(), 'Could not create foreign student user.');
    $foreignUserId = (int)$stmt->insert_id;
    $stmt->close();

    foreach ($institutionIds as $index => $institutionId) {
        $className = $index === 0 ? 'E2E Identity Local' : 'E2E Identity Foreign';
        $stmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, ?, 1, 1, 1)');
        $stmt->bind_param('is', $institutionId, $className);
        student_identity_assert($stmt->execute(), 'Could not create test academic class.');
        $academicClassIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }

    foreach ($institutionIds as $index => $institutionId) {
        $rollNo = 'E2E-IDENTITY-' . $index . '-' . $suffix;
        $studentName = 'E2E Identity Student ' . $index;
        $studentUsername = $index === 0 ? $username : $foreignUsername;
        $className = $index === 0 ? 'E2E Identity Local' : 'E2E Identity Foreign';
        $studentImage = $index === 0 ? 'e2e_identity_local_' . strtolower($suffix) . '.png' : 'e2e_identity_foreign_' . strtolower($suffix) . '.png';
        $stmt = $conn->prepare("INSERT INTO students (institution_id, roll_no, name, username, class_name, student_image, status) VALUES (?, ?, ?, ?, ?, ?, 'active')");
        $stmt->bind_param('isssss', $institutionId, $rollNo, $studentName, $studentUsername, $className, $studentImage);
        student_identity_assert($stmt->execute(), 'Could not create test student.');
        $studentIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }

    $peerRollNo = 'E2E-IDENTITY-PEER-' . $suffix;
    $peerImage = 'e2e_identity_peer_' . strtolower($suffix) . '.png';
    $peerName = 'E2E Identity Peer';
    $firstInstitutionId = $institutionIds[0];
    $stmt = $conn->prepare("INSERT INTO students (institution_id, roll_no, name, class_name, student_image, status) VALUES (?, ?, ?, 'E2E Identity Local', ?, 'active')");
    $stmt->bind_param('isss', $firstInstitutionId, $peerRollNo, $peerName, $peerImage);
    student_identity_assert($stmt->execute(), 'Could not create peer student.');
    $studentIds[] = (int)$stmt->insert_id;
    $stmt->close();

    $_SESSION['user_id'] = $userId;
    $_SESSION['institution_id'] = $institutionIds[0];
    $_SESSION['role'] = 'student';
    $_SESSION['student_id'] = $studentIds[1];
    $resolved = getStudentIdForSession($conn);
    student_identity_assert($resolved === $studentIds[0], 'Foreign session student ID was accepted.');

    $localInstitutionId = $institutionIds[0];
    $stmt = $conn->prepare("INSERT INTO announcements (institution_id, title, message, audience, target_class) VALUES (?, 'E2E Foreign Class Notice', 'Must not leak.', 'students', 'E2E Identity Foreign')");
    $stmt->bind_param('i', $localInstitutionId);
    student_identity_assert($stmt->execute(), 'Could not create test announcement.');
    $announcementId = (int)$stmt->insert_id;
    $stmt->close();

    $announcements = StudentPortalService::getStudentPortalAnnouncements($conn, $studentIds[1], $institutionIds[0]);
    student_identity_assert(($announcements['class_name'] ?? '') === 'Class', 'Foreign student ID influenced portal class resolution.');
    student_identity_assert(count($announcements['announcements'] ?? []) === 0, 'Foreign student class returned an institution announcement.');

    $portalService = new StudentPortalService($conn, $institutionIds[0]);
    student_identity_assert($portalService->getUserEmailById($foreignUserId) === null, 'Foreign user email was returned by the portal service.');
    student_identity_assert(
        AttachmentService::verifyAttachmentAccess($conn, $institutionIds[0], 'e2e_identity_local_' . strtolower($suffix) . '.png', $userId, 'student'),
        'Student could not access their own profile image.'
    );
    student_identity_assert(
        !AttachmentService::verifyAttachmentAccess($conn, $institutionIds[0], $peerImage, $userId, 'student'),
        'Student could access another student profile image.'
    );

    echo "Student session identity checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    $_SESSION = [];
    if ($announcementId > 0) {
        $stmt = $conn->prepare('DELETE FROM announcements WHERE id = ?');
        $stmt->bind_param('i', $announcementId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($studentIds as $studentId) {
        $stmt = $conn->prepare('DELETE FROM students WHERE id = ?');
        $stmt->bind_param('i', $studentId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($academicClassIds as $academicClassId) {
        $stmt = $conn->prepare('DELETE FROM academic_classes WHERE id = ?');
        $stmt->bind_param('i', $academicClassId);
        $stmt->execute();
        $stmt->close();
    }
    if ($userId > 0) {
        $stmt = $conn->prepare('DELETE FROM users WHERE id = ?');
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $stmt->close();
    }
    if ($foreignUserId > 0) {
        $stmt = $conn->prepare('DELETE FROM users WHERE id = ?');
        $stmt->bind_param('i', $foreignUserId);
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
