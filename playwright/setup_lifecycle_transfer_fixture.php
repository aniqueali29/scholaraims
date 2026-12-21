<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AdmissionTransferService.php';

function fail(string $message): void {
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function cleanup(mysqli $conn, int $institutionId, string $prefix): void {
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
    while ($res && $row = $res->fetch_assoc()) {
        $invoiceIds[] = (int)$row['id'];
    }

    if ($invoiceIds) {
        $invList = implode(',', array_map('intval', $invoiceIds));
        $conn->query("DELETE FROM fee_invoice_items WHERE institution_id = {$institutionId} AND invoice_id IN ({$invList})");
        $conn->query("DELETE FROM fee_payments WHERE institution_id = {$institutionId} AND invoice_id IN ({$invList})");
        $conn->query("DELETE FROM student_transfer_requests WHERE institution_id = {$institutionId} AND invoice_id IN ({$invList})");
        $conn->query("DELETE FROM fee_invoices WHERE institution_id = {$institutionId} AND id IN ({$invList})");
    }

    $conn->query("DELETE FROM student_transfer_requests WHERE institution_id = {$institutionId} AND student_id IN ({$idList})");
    $conn->query("DELETE fea FROM fee_exemption_assignees fea INNER JOIN fee_exemptions fe ON fe.id = fea.exemption_id WHERE fe.institution_id = {$institutionId} AND fe.student_id IN ({$idList})");
    $conn->query("DELETE FROM fee_exemptions WHERE institution_id = {$institutionId} AND student_id IN ({$idList})");
    $conn->query("DELETE FROM student_admission_status_history WHERE institution_id = {$institutionId} AND student_id IN ({$idList})");
    $conn->query("DELETE FROM student_admission_roll_history WHERE institution_id = {$institutionId} AND student_id IN ({$idList})");
    $conn->query("DELETE FROM student_admissions WHERE institution_id = {$institutionId} AND student_id IN ({$idList})");
    $conn->query("DELETE FROM students WHERE institution_id = {$institutionId} AND id IN ({$idList})");
}

$action = $argv[1] ?? 'setup';
$adminEmail = $argv[2] ?? '';
$prefix = $argv[3] ?? 'E2E_LC_TRF_';

if ($adminEmail === '') {
    fail('Missing admin email argument.');
}

$stmt = $conn->prepare('SELECT id, institution_id FROM users WHERE email = ? LIMIT 1');
$stmt->bind_param('s', $adminEmail);
$stmt->execute();
$adminUser = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$adminUser) {
    fail('Could not find admin user for email: ' . $adminEmail);
}

$userId = (int)$adminUser['id'];
$institutionId = (int)$adminUser['institution_id'];

if ($action === 'cleanup') {
    cleanup($conn, $institutionId, $prefix);
    echo json_encode(['cleaned' => true]) . PHP_EOL;
    exit(0);
}

cleanup($conn, $institutionId, $prefix);

$session = $conn->query("SELECT id FROM academic_sessions WHERE institution_id = {$institutionId} ORDER BY is_active DESC, id DESC LIMIT 1")->fetch_assoc();
if (!$session) {
    fail('No academic session found for institution: ' . $institutionId);
}
$sessionId = (int)$session['id'];

$techStmt = $conn->prepare('
    SELECT t.id, d.id AS department_id
    FROM technologies t
    JOIN departments d ON d.id = t.dept_id AND d.institution_id = ?
    ORDER BY t.id
    LIMIT 1
');
$techStmt->bind_param('i', $institutionId);
$techStmt->execute();
$tech = $techStmt->get_result()->fetch_assoc();
$techStmt->close();
if (!$tech) {
    fail('No technology found for institution: ' . $institutionId);
}

$roll = $prefix . 'PENDING';
$name = 'E2E Pending Transfer ' . substr($prefix, -8);
$techId = (int)$tech['id'];
$departmentId = (int)$tech['department_id'];

$classStmt = $conn->prepare('SELECT id, class_name FROM academic_classes WHERE institution_id = ? AND is_active = 1 ORDER BY id LIMIT 1');
$classStmt->bind_param('i', $institutionId);
$classStmt->execute();
$academicClass = $classStmt->get_result()->fetch_assoc();
$classStmt->close();
if (!$academicClass) {
    fail('No active academic class found for institution: ' . $institutionId);
}
$academicClassId = (int)$academicClass['id'];
$className = (string)$academicClass['class_name'];

$stmt = $conn->prepare("
    INSERT INTO students (
        institution_id, roll_no, name, father_name, phone, session_id, department_id,
        technology_id, class_name, academic_class_id, section, shift, admission_type, status, created_at
    ) VALUES (?, ?, ?, 'E2E Father', '03001234567', ?, ?, ?, ?, ?, 'A', 'Morning', 'regular', 'active', CURRENT_TIMESTAMP)
");
$stmt->bind_param('issiiisi', $institutionId, $roll, $name, $sessionId, $departmentId, $techId, $className, $academicClassId);
if (!$stmt->execute()) {
    fail('Failed to insert student: ' . $stmt->error);
}
$studentId = (int)$stmt->insert_id;
$stmt->close();

$stmt = $conn->prepare("
    INSERT INTO student_admissions (
        institution_id, student_id, roll_number, academic_session_id, department_id, technology_id,
        class_name, academic_class_id, section, admission_type, shift, status, admission_date, remarks, created_at, legacy_import_key
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'A', 'regular', 'Morning', 'active', CURDATE(), 'E2E pending transfer fixture', CURRENT_TIMESTAMP, UUID())
");
$stmt->bind_param('iisiiisi', $institutionId, $studentId, $roll, $sessionId, $departmentId, $techId, $className, $academicClassId);
if (!$stmt->execute()) {
    fail('Failed to insert admission: ' . $stmt->error);
}
$admissionId = (int)$stmt->insert_id;
$stmt->close();

$stmt = $conn->prepare("
    INSERT INTO fee_exemptions (
        institution_id, session_id, student_id, admission_id, status,
        requested_concession_type, reason, authority_reference, external_reference,
        requested_by_user_id, approved_by_user_id, approved_at
    ) VALUES (?, ?, ?, ?, 'approved', 'Exempted',
        'E2E approved concession with supporting evidence retained for the printable student dossier.',
        ?, 'E2E-OFFICE-ORDER', ?, ?, NOW())
");
$authorityReference = 'E2E-FEX-' . substr(hash('sha256', $prefix), 0, 12);
$stmt->bind_param('iiiisii', $institutionId, $sessionId, $studentId, $admissionId, $authorityReference, $userId, $userId);
if (!$stmt->execute()) {
    fail('Failed to insert approved concession: ' . $stmt->error);
}
$exemptionId = (int)$stmt->insert_id;
$stmt->close();

$stmt = $conn->prepare("
    INSERT INTO fee_exemption_assignees (
        institution_id, exemption_id, approver_user_id, assigned_by_user_id,
        assignment_status, assigned_at, completed_at
    ) VALUES (?, ?, ?, ?, 'completed', NOW(), NOW())
");
$stmt->bind_param('iiii', $institutionId, $exemptionId, $userId, $userId);
$stmt->execute();
$stmt->close();

$transferService = new AdmissionTransferService($conn, $institutionId, 1);
$result = $transferService->transferShift($admissionId, [
    'new_shift' => 'Evening',
    'effective_date' => date('Y-m-d'),
    'reason' => 'E2E pending shift transfer',
], $userId);

if (empty($result['success'])) {
    fail('Failed to create pending shift transfer: ' . json_encode($result));
}

echo json_encode([
    'studentId' => $studentId,
    'admissionId' => $admissionId,
    'exemptionId' => $exemptionId,
    'roll' => $roll,
    'name' => $name,
    'invoiceId' => $result['invoice_id'] ?? null,
    'voucherPrintUrl' => $result['voucher_print_url'] ?? null,
]) . PHP_EOL;
