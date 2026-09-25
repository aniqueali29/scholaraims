<?php
/**
 * Fixture Helper for E2E Program Seat Capacity UI Tests
 */
require_once __DIR__ . '/../../connection/db_config.php';
require_once __DIR__ . '/../../includes/DepartmentService.php';

function failMsg(string $message): void {
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

$action = $argv[1] ?? 'setup';
$adminEmail = $argv[2] ?? '';
$prefix = $argv[3] ?? 'E2E_TEST_CAP_';

if ($adminEmail === '') {
    failMsg('Missing admin email argument.');
}

$stmt = $conn->prepare('SELECT id, institution_id FROM users WHERE email = ? LIMIT 1');
$stmt->bind_param('s', $adminEmail);
$stmt->execute();
$adminUser = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$adminUser) {
    failMsg('Could not find admin user for email: ' . $adminEmail);
}

$institutionId = (int)$adminUser['institution_id'];

function cleanupData(mysqli $conn, int $institutionId, string $prefix): void {
    $like = '%' . $prefix . '%';

    // Delete students
    $conn->query("DELETE FROM student_attendance WHERE student_id IN (SELECT id FROM students WHERE institution_id = $institutionId AND (name LIKE '$like' OR roll_no LIKE '$like'))");
    $conn->query("DELETE FROM student_fee_discounts WHERE student_id IN (SELECT id FROM students WHERE institution_id = $institutionId AND (name LIKE '$like' OR roll_no LIKE '$like'))");
    $conn->query("DELETE FROM student_fee_packages WHERE student_id IN (SELECT id FROM students WHERE institution_id = $institutionId AND (name LIKE '$like' OR roll_no LIKE '$like'))");
    $conn->query("DELETE FROM students WHERE institution_id = $institutionId AND (name LIKE '$like' OR roll_no LIKE '$like')");
    $conn->query("DELETE FROM users WHERE institution_id = $institutionId AND (username LIKE '$like' OR email LIKE '$like')");

    // Delete technologies
    $conn->query("DELETE FROM technologies WHERE dept_id IN (SELECT id FROM departments WHERE institution_id = $institutionId) AND name LIKE '$like'");

    // Delete departments
    $conn->query("DELETE FROM departments WHERE institution_id = $institutionId AND name LIKE '$like'");
}

if ($action === 'cleanup') {
    cleanupData($conn, $institutionId, $prefix);
    echo json_encode(['cleaned' => true]) . PHP_EOL;
    exit(0);
}

if ($action === 'setup') {
    // 1. Get active session
    $sessStmt = $conn->prepare("SELECT id FROM academic_sessions WHERE institution_id = ? AND is_active = 1 ORDER BY id DESC LIMIT 1");
    $sessStmt->bind_param("i", $institutionId);
    $sessStmt->execute();
    $sessRow = $sessStmt->get_result()->fetch_assoc();
    $sessStmt->close();
    $sessionId = $sessRow ? (int)$sessRow['id'] : 1;

    // 2. Create test department
    $deptName = "DEPT-{$prefix}";
    $deptRes = DepartmentService::addDepartment($conn, $institutionId, $deptName, null, 'E2E Test Dept', $adminEmail);
    if (($deptRes['status'] ?? '') !== 'success') {
        failMsg("Failed to create department: " . ($deptRes['message'] ?? ''));
    }
    $deptId = (int)$deptRes['id'];

    // 3. Create test technology with capacity = 1
    $techName = "PROG-{$prefix}";
    $techRes = DepartmentService::addTechnology($conn, $institutionId, $deptId, $techName, null, 'E2E Capacity Tech', $adminEmail, 1);
    if (($techRes['status'] ?? '') !== 'success') {
        failMsg("Failed to create technology: " . ($techRes['message'] ?? ''));
    }
    $techId = (int)$techRes['id'];

    echo json_encode([
        'institutionId' => $institutionId,
        'sessionId'     => $sessionId,
        'deptId'        => $deptId,
        'deptName'      => $deptName,
        'techId'        => $techId,
        'techName'      => $techName,
        'capacity'      => 1
    ]) . PHP_EOL;
    exit(0);
}

if ($action === 'fill_seat') {
    $techId = (int)($argv[4] ?? 0);
    $sessionId = (int)($argv[5] ?? 0);
    if ($techId <= 0 || $sessionId <= 0) {
        failMsg('Missing techId or sessionId');
    }

    $rollNo = "R-E2E-{$prefix}";
    $studName = "E2E Student Occupant";
    $email = "e2e_{$prefix}@scholaraims.test";

    $stmt = $conn->prepare("
        INSERT INTO students (institution_id, session_id, technology_id, roll_no, name, email, status, enrollment_date)
        VALUES (?, ?, ?, ?, ?, ?, 'active', CURDATE())
    ");
    $stmt->bind_param("iiisss", $institutionId, $sessionId, $techId, $rollNo, $studName, $email);
    $stmt->execute();
    $studentId = (int)$conn->insert_id;
    $stmt->close();

    echo json_encode([
        'studentId' => $studentId,
        'rollNo'    => $rollNo,
        'email'     => $email
    ]) . PHP_EOL;
    exit(0);
}
