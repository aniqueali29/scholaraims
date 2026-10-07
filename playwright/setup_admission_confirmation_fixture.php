<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/FeePaymentService.php';
require_once __DIR__ . '/../includes/AdmissionFormVoucherService.php';

function fail_adm_conf(string $message): void {
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function cleanup_adm_conf(mysqli $conn, int $institutionId, string $prefix): void {
    $lock = $conn->query("SELECT GET_LOCK('scholaraims_email_queue_worker', 60) AS acquired");
    if (!$lock || (int)($lock->fetch_assoc()['acquired'] ?? 0) !== 1) {
        fail_adm_conf('Could not acquire the email worker lock for fixture cleanup.');
    }

    try {
    $testRecipient = strtolower($prefix) . '@example.invalid';
    $messageIds = [];
    $stmt = $conn->prepare(
        'SELECT message_id FROM email_queue WHERE institution_id = ? AND recipient = ?
         UNION SELECT message_id FROM email_logs WHERE institution_id = ? AND recipient = ?'
    );
    $stmt->bind_param('isis', $institutionId, $testRecipient, $institutionId, $testRecipient);
    $stmt->execute();
    $messageRows = $stmt->get_result();
    while ($messageRow = $messageRows->fetch_assoc()) {
        $messageIds[] = "'" . $conn->real_escape_string((string)$messageRow['message_id']) . "'";
    }
    $stmt->close();
    if ($messageIds) {
        $messageList = implode(',', array_unique($messageIds));
        $conn->query("DELETE FROM email_delivery_attempts WHERE institution_id = {$institutionId} AND message_id IN ({$messageList})");
        $conn->query("DELETE FROM email_provider_events WHERE institution_id = {$institutionId} AND message_id IN ({$messageList})");
    }
    $stmt = $conn->prepare('DELETE FROM email_logs WHERE institution_id = ? AND recipient = ?');
    $stmt->bind_param('is', $institutionId, $testRecipient);
    $stmt->execute();
    $stmt->close();
    $stmt = $conn->prepare('DELETE FROM email_queue WHERE institution_id = ? AND recipient = ?');
    $stmt->bind_param('is', $institutionId, $testRecipient);
    $stmt->execute();
    $stmt->close();

    $studentIds = [];

    $stmt = $conn->prepare('SELECT s.id FROM students s JOIN admission_form_vouchers v ON v.student_id = s.id AND v.institution_id = s.institution_id WHERE s.institution_id = ? AND v.notes = ?');
    $stmt->bind_param('is', $institutionId, $prefix);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $studentIds[] = (int)$row['id'];
    }
    $stmt->close();

    if ($studentIds) {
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

        $conn->query("DELETE FROM student_fee_plan_assignments WHERE institution_id = {$institutionId} AND student_id IN ({$idList})");
        $conn->query("DELETE FROM student_admission_roll_history WHERE institution_id = {$institutionId} AND student_id IN ({$idList})");
        $conn->query("DELETE FROM student_admission_status_history WHERE institution_id = {$institutionId} AND student_id IN ({$idList})");
        $conn->query("DELETE FROM student_admissions WHERE institution_id = {$institutionId} AND student_id IN ({$idList})");
        $conn->query("DELETE u FROM users u JOIN students s ON s.username = u.username AND s.institution_id = u.institution_id WHERE u.institution_id = {$institutionId} AND s.id IN ({$idList})");
        $conn->query("DELETE FROM students WHERE institution_id = {$institutionId} AND id IN ({$idList})");
    }

    $voucherMarker = $conn->real_escape_string($prefix);
    $conn->query("DELETE FROM admission_form_vouchers WHERE institution_id = {$institutionId} AND notes = '{$voucherMarker}'");
    $planLike = $conn->real_escape_string($prefix) . '%';
    $conn->query("DELETE fpi FROM fee_plan_items fpi JOIN fee_plans fp ON fp.id = fpi.plan_id WHERE fp.institution_id = {$institutionId} AND fp.name LIKE '{$planLike}'");
    $conn->query("DELETE FROM fee_plans WHERE institution_id = {$institutionId} AND name LIKE '{$planLike}'");
    } finally {
        $conn->query("SELECT RELEASE_LOCK('scholaraims_email_queue_worker')");
    }
}

function load_fixture(mysqli $conn, int $institutionId, string $prefix): array {
    $stmt = $conn->prepare("
        SELECT s.id AS student_id, s.roll_no, s.name, s.status AS student_status, s.username,
               s.father_name, s.father_cnic, s.gender, s.dob, s.cnic, s.nationality,
               s.place_of_birth, s.permanent_address,
               s.phone, s.parent_phone, s.address, s.previous_academic_record_status,
               s.ssc_exam_passed, s.ssc_board, s.ssc_roll_no, s.ssc_passing_year,
               s.ssc_marks_obtained, s.ssc_total_marks, s.ssc_grade, s.ssc_letter_grade, s.docs_marks_sheet,
               s.docs_photographs, s.docs_cnic_bform,
               u.blocked, sa.id AS admission_id, sa.status AS admission_status
        FROM students s
        JOIN admission_form_vouchers v ON v.student_id = s.id AND v.institution_id = s.institution_id
        LEFT JOIN users u ON u.username = s.username AND u.institution_id = s.institution_id
        LEFT JOIN student_admissions sa ON sa.student_id = s.id AND sa.institution_id = s.institution_id
        WHERE s.institution_id = ? AND v.notes = ?
        ORDER BY s.id DESC
        LIMIT 1
    ");
    $stmt->bind_param('is', $institutionId, $prefix);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row) {
        fail_adm_conf('Fixture not found.');
    }

    $hist = $conn->prepare("SELECT action_type, status_before, status_after FROM student_admission_status_history WHERE institution_id = ? AND student_id = ? ORDER BY id ASC");
    $studentId = (int)$row['student_id'];
    $invoiceStmt = $conn->prepare("
        SELECT fi.id, fi.total_amount, fp.plan_type, fi.installment_no
        FROM fee_invoices fi
        JOIN fee_plans fp ON fp.id = fi.fee_plan_id AND fp.institution_id = fi.institution_id
        WHERE fi.institution_id = ? AND fi.student_id = ?
          AND (fp.plan_type = 'admission' OR (fp.plan_type = 'tuition' AND fi.installment_no = 1))
        ORDER BY fp.plan_type, fi.installment_no, fi.id
    ");
    $invoiceStmt->bind_param('ii', $institutionId, $studentId);
    $invoiceStmt->execute();
    $invoiceRes = $invoiceStmt->get_result();
    while ($invoice = $invoiceRes->fetch_assoc()) {
        if ($invoice['plan_type'] === 'admission') {
            $row['admission_invoice_id'] = (int)$invoice['id'];
            $row['admission_invoice_amount'] = (float)$invoice['total_amount'];
        } else {
            $row['tuition_invoice_id'] = (int)$invoice['id'];
            $row['tuition_invoice_amount'] = (float)$invoice['total_amount'];
        }
    }
    $invoiceStmt->close();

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
    $admissionPayment = $svc->recordPayment((int)$fixture['admission_invoice_id'], (float)$fixture['admission_invoice_amount'], 'cash', $userId, $adminEmail, ['institution_name' => 'E2E Institution'], date('Y-m-d'));
    $tuitionPayment = $svc->recordPayment((int)$fixture['tuition_invoice_id'], (float)$fixture['tuition_invoice_amount'], 'cash', $userId, $adminEmail, ['institution_name' => 'E2E Institution'], date('Y-m-d'));
    $status = ($admissionPayment['status'] ?? '') === 'success' && ($tuitionPayment['status'] ?? '') === 'success' ? 'success' : 'error';
    echo json_encode(['payment' => ['status' => $status], 'payments' => [$admissionPayment, $tuitionPayment], 'fixture' => load_fixture($conn, $institutionId, $prefix)]) . PHP_EOL;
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

$techId = (int)$tech['id'];

$planStmt = $conn->prepare("INSERT INTO fee_plans (institution_id, name, plan_type, total_amount, is_active) VALUES (?, ?, ?, ?, 1)");
$admissionPlanName = $prefix . ' Admission Package';
$admissionPlanType = 'admission';
$admissionPlanAmount = 20000.00;
$planStmt->bind_param('issd', $institutionId, $admissionPlanName, $admissionPlanType, $admissionPlanAmount);
$planStmt->execute();
$admissionPlanId = (int)$conn->insert_id;
$tuitionPlanName = $prefix . ' Tuition Package';
$tuitionPlanType = 'tuition';
$tuitionPlanAmount = 40000.00;
$planStmt->bind_param('issd', $institutionId, $tuitionPlanName, $tuitionPlanType, $tuitionPlanAmount);
$planStmt->execute();
$tuitionPlanId = (int)$conn->insert_id;
$planStmt->close();

$itemStmt = $conn->prepare("INSERT INTO fee_plan_items (plan_id, label, amount, is_mandatory, sort_order) VALUES (?, ?, ?, 1, 1)");
$admissionItemLabel = 'Admission Fee';
$itemStmt->bind_param('isd', $admissionPlanId, $admissionItemLabel, $admissionPlanAmount);
$itemStmt->execute();
$tuitionItemLabel = 'Tuition Fee';
$itemStmt->bind_param('isd', $tuitionPlanId, $tuitionItemLabel, $tuitionPlanAmount);
$itemStmt->execute();
$itemStmt->close();

$placement = $conn->query("
    SELECT c.class_name, cs.section
    FROM academic_classes c
    LEFT JOIN academic_class_sections cs
      ON cs.institution_id = c.institution_id AND cs.class_name = c.class_name AND cs.is_active = 1
    WHERE c.institution_id = {$institutionId} AND c.is_active = 1
    ORDER BY c.id, cs.id
    LIMIT 1
")->fetch_assoc();
if (!$placement || trim((string)($placement['section'] ?? '')) === '') {
    fail_adm_conf('No active class and section found for institution: ' . $institutionId);
}

$name = 'Admission Confirmation Candidate ' . preg_replace('/[^A-Z]/', '', strtoupper(substr($prefix, -10)));
$voucherService = new AdmissionFormVoucherService($conn, $institutionId, $sessionId, new DateTimeZone('Asia/Karachi'));
$voucher = $voucherService->create([
    'candidate_name' => $name,
    'father_name' => 'E2E Father',
    'phone' => '03001234567',
    'email' => strtolower($prefix) . '@example.invalid',
    'session_id' => $sessionId,
    'technology_id' => $techId,
    'issue_date' => date('Y-m-d'),
    'due_date' => date('Y-m-d'),
    'notes' => $prefix,
], $adminEmail);
if (($voucher['status'] ?? '') !== 'success') {
    fail_adm_conf('Failed to create form voucher: ' . ($voucher['message'] ?? 'Unknown error'));
}
$paid = $voucherService->markPaid((int)$voucher['id'], $adminEmail, 'cash');
if (($paid['status'] ?? '') !== 'success') {
    fail_adm_conf('Failed to pay form voucher: ' . ($paid['message'] ?? 'Unknown error'));
}

echo json_encode([
    'name' => $name,
    'voucher_ref' => $voucher['voucher_no'],
    'technology_id' => $techId,
    'class_name' => $placement['class_name'],
    'section' => $placement['section'],
    'admission_plan_id' => $admissionPlanId,
    'tuition_plan_id' => $tuitionPlanId,
]) . PHP_EOL;
