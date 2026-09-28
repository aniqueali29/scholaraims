<?php

require_once __DIR__ . '/../../connection/db_config.php';
require_once __DIR__ . '/../../includes/FeePaymentService.php';

function fail_adm_conf(string $message): void {
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function cleanup_adm_conf(mysqli $conn, int $institutionId, string $prefix): void {
    $like = $prefix . '%';
    $studentIds = [];

    $stmt = $conn->prepare('SELECT id FROM students WHERE institution_id = ? AND roll_no LIKE ?');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $studentIds[] = (int)$row['id'];
    }
    $stmt->close();

    if (!$studentIds) {
        return;
    }

    $idList = implode(',', array_map('intval', $studentIds));
    $invoiceIds = [];
    $res = $conn->query("SELECT id FROM fee_invoices WHERE institution_id = {$institutionId} AND student_id IN ({$idList})");
    while ($res && ($row = $res->fetch_assoc())) {
        $invoiceIds[] = (int)$row['id'];
    }

    if ($invoiceIds) {
        $invList = implode(',', array_map('intval', $invoiceIds));
        $conn->query("DELETE FROM fee_payments WHERE institution_id = {$institutionId} AND invoice_id IN ({$invList})");
        $conn->query("DELETE FROM fee_invoice_items WHERE institution_id = {$institutionId} AND invoice_id IN ({$invList})");
        $conn->query("DELETE FROM fee_invoices WHERE institution_id = {$institutionId} AND id IN ({$invList})");
    }

    $conn->query("DELETE FROM student_admission_status_history WHERE institution_id = {$institutionId} AND student_id IN ({$idList})");
    $conn->query("DELETE FROM student_admissions WHERE institution_id = {$institutionId} AND student_id IN ({$idList})");
    $conn->query("DELETE FROM users WHERE institution_id = {$institutionId} AND username LIKE '{$conn->real_escape_string(strtolower($prefix))}%'");
    $conn->query("DELETE FROM students WHERE institution_id = {$institutionId} AND id IN ({$idList})");
}

function load_fixture(mysqli $conn, int $institutionId, string $prefix): array {
    $like = $prefix . '%';
    $stmt = $conn->prepare("
        SELECT s.id AS student_id, s.roll_no, s.name, s.status AS student_status, s.username,
               u.blocked, sa.id AS admission_id, sa.status AS admission_status,
               fi.id AS invoice_id, fi.status AS invoice_status, fi.total_amount
        FROM students s
        LEFT JOIN users u ON u.username = s.username AND u.institution_id = s.institution_id
        LEFT JOIN student_admissions sa ON sa.student_id = s.id AND sa.institution_id = s.institution_id
        LEFT JOIN fee_invoices fi ON fi.student_id = s.id AND fi.institution_id = s.institution_id
        WHERE s.institution_id = ? AND s.roll_no LIKE ?
        ORDER BY s.id DESC
        LIMIT 1
    ");
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        fail_adm_conf('Fixture not found.');
    }

    $hist = $conn->prepare("SELECT action_type, status_before, status_after FROM student_admission_status_history WHERE institution_id = ? AND student_id = ? ORDER BY id ASC");
    $studentId = (int)$row['student_id'];
    $hist->bind_param('ii', $institutionId, $studentId);
    $hist->execute();
    $history = [];
    $histRes = $hist->get_result();
    while ($h = $histRes->fetch_assoc()) {
        $history[] = $h;
    }
    $hist->close();
    $row['history'] = $history;
    return $row;
}

$action = $argv[1] ?? 'setup';
$adminEmail = $argv[2] ?? '';
$prefix = $argv[3] ?? 'E2E_ADM_CONF_';

if ($adminEmail === '') {
    fail_adm_conf('Missing admin email argument.');
}

$stmt = $conn->prepare('SELECT id, institution_id FROM users WHERE email = ? LIMIT 1');
$stmt->bind_param('s', $adminEmail);
$stmt->execute();
$adminUser = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$adminUser) {
    fail_adm_conf('Could not find admin user for email: ' . $adminEmail);
}

$userId = (int)$adminUser['id'];
$institutionId = (int)$adminUser['institution_id'];

if ($action === 'cleanup') {
    cleanup_adm_conf($conn, $institutionId, $prefix);
    echo json_encode(['cleaned' => true]) . PHP_EOL;
    exit(0);
}

if ($action === 'status') {
    echo json_encode(load_fixture($conn, $institutionId, $prefix)) . PHP_EOL;
    exit(0);
}

if ($action === 'pay') {
    $fixture = load_fixture($conn, $institutionId, $prefix);
    $sessionId = (int)($conn->query("SELECT COALESCE(active_session_id, 0) AS id FROM institutions WHERE id = {$institutionId}")->fetch_assoc()['id'] ?? 0);
    if ($sessionId <= 0) {
        $sessionId = (int)($conn->query("SELECT id FROM academic_sessions WHERE institution_id = {$institutionId} ORDER BY is_active DESC, id DESC LIMIT 1")->fetch_assoc()['id'] ?? 0);
    }
    $svc = new FeePaymentService($conn, $institutionId, $sessionId);
    $result = $svc->recordPayment((int)$fixture['invoice_id'], (float)$fixture['total_amount'], 'cash', $userId, $adminEmail, ['institution_name' => 'E2E Institution'], date('Y-m-d'));
    echo json_encode(['payment' => $result, 'fixture' => load_fixture($conn, $institutionId, $prefix)]) . PHP_EOL;
    exit(0);
}

cleanup_adm_conf($conn, $institutionId, $prefix);

$session = $conn->query("SELECT id FROM academic_sessions WHERE institution_id = {$institutionId} ORDER BY is_active DESC, id DESC LIMIT 1")->fetch_assoc();
if (!$session) {
    fail_adm_conf('No academic session found for institution: ' . $institutionId);
}
$sessionId = (int)$session['id'];

$tech = $conn->query("
    SELECT t.id, d.id AS department_id
    FROM technologies t
    JOIN departments d ON d.id = t.dept_id AND d.institution_id = {$institutionId}
    ORDER BY t.id
    LIMIT 1
")->fetch_assoc();
if (!$tech) {
    fail_adm_conf('No technology found for institution: ' . $institutionId);
}

$roll = $prefix . 'ROLL';
$username = strtolower($prefix) . 'student';
$email = strtolower($prefix) . 'student@example.invalid';
$name = 'E2E Admission Confirmation ' . substr($prefix, -8);
$password = password_hash('E2EAdmission123!', PASSWORD_BCRYPT);
$techId = (int)$tech['id'];
$departmentId = (int)$tech['department_id'];

$userStmt = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, blocked, suspension_reason, is_verified) VALUES (?, ?, ?, ?, ?, 'student', 1, 'Admission pending first fee payment.', 1)");
$userStmt->bind_param('issss', $institutionId, $name, $email, $username, $password);
$userStmt->execute();
$userStmt->close();

$studentStmt = $conn->prepare("
    INSERT INTO students (
        institution_id, session_id, technology_id, department_id, roll_no, name, father_name,
        email, username, phone, class_name, section, shift, admission_type, status, enrollment_date
    ) VALUES (?, ?, ?, ?, ?, ?, 'E2E Father', ?, ?, '03001234567', '1st Year', 'A', 'Morning', 'regular', 'pending_payment', CURDATE())
");
$studentStmt->bind_param('iiiissss', $institutionId, $sessionId, $techId, $departmentId, $roll, $name, $email, $username);
if (!$studentStmt->execute()) {
    fail_adm_conf('Failed to insert student: ' . $studentStmt->error);
}
$studentId = (int)$studentStmt->insert_id;
$studentStmt->close();

$admStmt = $conn->prepare("
    INSERT INTO student_admissions (
        institution_id, student_id, roll_number, academic_session_id, department_id, technology_id,
        class_name, section, admission_type, shift, status, admission_date, remarks, legacy_source, legacy_import_key
    ) VALUES (?, ?, ?, ?, ?, ?, '1st Year', 'A', 'regular', 'Morning', 'pending_payment', CURDATE(), 'E2E admission confirmation fixture', 'e2e', ?)
");
$legacyKey = 'e2e:' . $prefix;
$admStmt->bind_param('iisiiis', $institutionId, $studentId, $roll, $sessionId, $departmentId, $techId, $legacyKey);
if (!$admStmt->execute()) {
    fail_adm_conf('Failed to insert admission: ' . $admStmt->error);
}
$admissionId = (int)$admStmt->insert_id;
$admStmt->close();

$histStmt = $conn->prepare("
    INSERT INTO student_admission_status_history (
        institution_id, student_id, admission_id, action_type, status_before, status_after,
        effective_date, reason, remarks, changed_by_user_id
    ) VALUES (?, ?, ?, 'enroll', 'new', 'pending_payment', CURDATE(), 'E2E enrollment', 'Admission pending first fee payment', ?)
");
$histStmt->bind_param('iiii', $institutionId, $studentId, $admissionId, $userId);
$histStmt->execute();
$histStmt->close();

$token = hash('sha256', $prefix . ':invoice');
$consumer = $prefix . 'VCHR';
$invoiceStmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, status, consumer_number, token, email_sent) VALUES (?, ?, ?, 'E2E Admission & Tuition', CURDATE(), 1000.00, 0.00, 'unpaid', ?, ?, 1)");
$invoiceStmt->bind_param('iiiss', $institutionId, $sessionId, $studentId, $consumer, $token);
if (!$invoiceStmt->execute()) {
    fail_adm_conf('Failed to insert invoice: ' . $invoiceStmt->error);
}
$invoiceStmt->close();

echo json_encode(load_fixture($conn, $institutionId, $prefix)) . PHP_EOL;
