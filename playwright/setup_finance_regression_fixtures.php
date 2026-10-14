<?php

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/app_context.php';

function fail(string $message): void {
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function cleanup(mysqli $conn, int $institutionId, string $prefix, ?string $csvPath = null): void {
    $like = $prefix . '%';

    // 1. Delete Bank Scroll Rows & Batches if legacy tables exist
    $tblCheck = $conn->query("SHOW TABLES LIKE 'fee_bank_scroll_batches'");
    if ($tblCheck && $tblCheck->num_rows > 0) {
        $stmt = $conn->prepare('
            DELETE r FROM fee_bank_scroll_rows r
            JOIN fee_bank_scroll_batches b ON b.id = r.batch_id
            WHERE b.institution_id = ? AND (b.original_filename LIKE ? OR r.reference_no LIKE ?)
        ');
        if ($stmt) {
            $stmt->bind_param('iss', $institutionId, $like, $like);
            $stmt->execute();
            $stmt->close();
        }

        $stmt = $conn->prepare('DELETE FROM fee_bank_scroll_batches WHERE institution_id = ? AND original_filename LIKE ?');
        if ($stmt) {
            $stmt->bind_param('is', $institutionId, $like);
            $stmt->execute();
            $stmt->close();
        }
    }

    // 2. Delete Fee Payments & Invoices
    $stmt = $conn->prepare('
        DELETE fp FROM fee_payments fp
        JOIN fee_invoices fi ON fi.id = fp.invoice_id
        WHERE fi.institution_id = ? AND (fi.title LIKE ? OR fi.consumer_number LIKE ?)
    ');
    $stmt->bind_param('iss', $institutionId, $like, $like);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare('DELETE FROM fee_invoices WHERE institution_id = ? AND (title LIKE ? OR consumer_number LIKE ?)');
    $stmt->bind_param('iss', $institutionId, $like, $like);
    $stmt->execute();
    $stmt->close();

    // 3. Delete Students
    $stmt = $conn->prepare('DELETE FROM students WHERE institution_id = ? AND name LIKE ?');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();

    // 4. Delete Staff Loan Recoveries & Accounts
    $stmt = $conn->prepare('
        DELETE r FROM staff_loan_recoveries r
        JOIN staff_loan_accounts a ON a.id = r.loan_account_id
        WHERE a.institution_id = ? AND a.reference_no LIKE ?
    ');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare('DELETE FROM staff_loan_accounts WHERE institution_id = ? AND reference_no LIKE ?');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();

    // 5. Delete Staff Salary Structures & Test Users
    $stmt = $conn->prepare('
        DELETE s FROM staff_salary_structures s
        JOIN users u ON s.staff_id = u.id AND u.institution_id = s.institution_id
        WHERE s.institution_id = ? AND u.name LIKE ?
    ');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare('DELETE FROM users WHERE institution_id = ? AND (name LIKE ? OR email LIKE ?)');
    $stmt->bind_param('iss', $institutionId, $like, $like);
    $stmt->execute();
    $stmt->close();

    // 6. Delete SESSI Policies & Tax Slabs created by test
    $stmt = $conn->prepare('DELETE FROM payroll_sessi_policies WHERE institution_id = ? AND policy_name LIKE ?');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare('DELETE FROM payroll_tax_slabs WHERE institution_id = ? AND slab_name LIKE ?');
    $stmt->bind_param('is', $institutionId, $like);
    $stmt->execute();
    $stmt->close();

    // 7. Clean up CSV file if exists
    if ($csvPath && file_exists($csvPath)) {
        @unlink($csvPath);
    }
}

$action = $argv[1] ?? '';
$accountantEmail = trim($argv[2] ?? '');
$prefix = trim($argv[3] ?? '');
if (!in_array($action, ['setup', 'cleanup'], true) || $accountantEmail === '' || !preg_match('/^E2E_TEST_[A-Z0-9_]+$/', $prefix)) {
    fail('Usage: php setup_finance_regression_fixtures.php setup|cleanup ACCOUNTANT_EMAIL E2E_TEST_PREFIX');
}

$stmt = $conn->prepare('SELECT u.institution_id, i.active_session_id FROM users u JOIN institutions i ON i.id = u.institution_id WHERE u.email = ? LIMIT 1');
$stmt->bind_param('s', $accountantEmail);
$stmt->execute();
$account = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$account) fail('Configured E2E accountant was not found.');

$institutionId = (int)$account['institution_id'];
$sessionId = (int)($account['active_session_id'] ?? 0);
if ($sessionId < 1) {
    $stmt = $conn->prepare('SELECT id FROM academic_sessions WHERE institution_id = ? ORDER BY is_active DESC, id DESC LIMIT 1');
    $stmt->bind_param('i', $institutionId);
    $stmt->execute();
    $sessionId = (int)($stmt->get_result()->fetch_assoc()['id'] ?? 0);
    $stmt->close();
}
if ($sessionId < 1) fail('The E2E institution needs an academic session.');

$resultsDir = dirname(__DIR__) . '/scratch/e2e-fixtures';
if (!is_dir($resultsDir)) {
    @mkdir($resultsDir, 0777, true);
}
$csvFilePath = $resultsDir . '/bank_scroll_' . strtolower($prefix) . '.csv';

cleanup($conn, $institutionId, $prefix, $csvFilePath);

if ($action === 'cleanup') {
    echo json_encode(['status' => 'success']) . PHP_EOL;
    exit(0);
}

// Setup:
// 1. Create Student
$stmt = $conn->prepare('SELECT id, class_name FROM academic_classes WHERE institution_id = ? AND is_active = 1 ORDER BY id LIMIT 1');
$stmt->bind_param('i', $institutionId);
$stmt->execute();
$academicClass = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$academicClass) fail('The E2E institution needs an active academic class.');
$academicClassId = (int)$academicClass['id'];
$className = (string)$academicClass['class_name'];
$roll = 'E2E-' . substr(hash('sha256', $prefix), 0, 10);
$stdName = $prefix . 'Student';
$stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, academic_class_id, section, status) VALUES (?, ?, ?, ?, ?, ?, 'A', 'active')");
$stmt->bind_param('iisssi', $institutionId, $sessionId, $roll, $stdName, $className, $academicClassId);
if (!$stmt->execute()) fail('Could not create test student fixture: ' . $stmt->error);
$studentId = (int)$stmt->insert_id;
$stmt->close();

// 2. Create Invoices
$consumerMatched = $prefix . 'M01';
$consumerPartial = $prefix . 'P01';
$consumerPaid = $prefix . 'D01';

// Matched Invoice: 12000 unpaid
$dueDate = date('Y-m-d', strtotime('+15 days'));
$token1 = hash('sha256', $prefix . 'M01');
$stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, status, consumer_number, token) VALUES (?, ?, ?, ?, ?, 12000.00, 0.00, 'unpaid', ?, ?)");
$title1 = $prefix . 'Invoice_Matched';
$stmt->bind_param('iiissss', $institutionId, $sessionId, $studentId, $title1, $dueDate, $consumerMatched, $token1);
if (!$stmt->execute()) fail('Could not create matched invoice: ' . $stmt->error);
$matchedInvoiceId = (int)$stmt->insert_id;
$stmt->close();

// Partial Invoice: 8000 unpaid
$token2 = hash('sha256', $prefix . 'P01');
$stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, status, consumer_number, token) VALUES (?, ?, ?, ?, ?, 8000.00, 0.00, 'unpaid', ?, ?)");
$title2 = $prefix . 'Invoice_Partial';
$stmt->bind_param('iiissss', $institutionId, $sessionId, $studentId, $title2, $dueDate, $consumerPartial, $token2);
if (!$stmt->execute()) fail('Could not create partial invoice: ' . $stmt->error);
$partialInvoiceId = (int)$stmt->insert_id;
$stmt->close();

// Paid Invoice: 5000 fully paid
$token3 = hash('sha256', $prefix . 'D01');
$stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, status, consumer_number, token) VALUES (?, ?, ?, ?, ?, 5000.00, 5000.00, 'paid', ?, ?)");
$title3 = $prefix . 'Invoice_Paid';
$stmt->bind_param('iiissss', $institutionId, $sessionId, $studentId, $title3, $dueDate, $consumerPaid, $token3);
if (!$stmt->execute()) fail('Could not create paid invoice: ' . $stmt->error);
$paidInvoiceId = (int)$stmt->insert_id;
$stmt->close();

// 3. Create Staff User & Salary Structure
$staffName = $prefix . 'Staff';
$staffEmail = strtolower($prefix) . 'staff@scholaraims.test';
$passHash = password_hash('TestPass123!', PASSWORD_BCRYPT);
$joinDate = '2026-01-01';
$stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, blocked, joining_date) VALUES (?, ?, ?, ?, 'staff', 0, ?)");
$stmt->bind_param('issss', $institutionId, $staffName, $staffEmail, $passHash, $joinDate);
if (!$stmt->execute()) fail('Could not create test staff user: ' . $stmt->error);
$staffId = (int)$stmt->insert_id;
$stmt->close();

$stmt = $conn->prepare("INSERT INTO staff_salary_structures (institution_id, staff_id, gross_salary, basic_salary, house_rent, medical_allowance, conveyance_allowance, is_eobi_exempt, is_sessi_active) VALUES (?, ?, 50000.00, 31500.00, 8500.00, 5000.00, 2500.00, 0, 1)");
$stmt->bind_param('ii', $institutionId, $staffId);
if (!$stmt->execute()) fail('Could not create staff salary structure: ' . $stmt->error);
$stmt->close();

// 4. Create Staff Loan Account
$loanRef = $prefix . 'LN01';
$stmt = $conn->prepare("INSERT INTO staff_loan_accounts (institution_id, staff_id, loan_type, reference_no, principal_amount, monthly_installment, recovered_amount, balance_amount, issued_date, status, notes) VALUES (?, ?, 'loan', ?, 24000.00, 2000.00, 0.00, 24000.00, '2026-08-01', 'active', 'E2E Regression Loan')");
$stmt->bind_param('iis', $institutionId, $staffId, $loanRef);
if (!$stmt->execute()) fail('Could not create staff loan account: ' . $stmt->error);
$loanId = (int)$stmt->insert_id;
$stmt->close();

// 5. Generate Bank Scroll CSV File
$csvData = [
    ['consumer_number', 'amount', 'date'],
    [$consumerMatched, '12000.00', date('Y-m-d')],
    [$consumerPartial, '3000.00', date('Y-m-d')],
    [$consumerPaid, '5000.00', date('Y-m-d')],
    ['BOGUS_REF_9999', '1500.00', date('Y-m-d')],
    [$consumerMatched, '-100.00', date('Y-m-d')],
];
$fp = fopen($csvFilePath, 'w');
if (!$fp) fail('Could not write CSV fixture file: ' . $csvFilePath);
foreach ($csvData as $line) {
    fputcsv($fp, $line);
}
fclose($fp);

echo json_encode([
    'status' => 'success',
    'institutionId' => $institutionId,
    'sessionId' => $sessionId,
    'studentId' => $studentId,
    'matchedInvoiceId' => $matchedInvoiceId,
    'partialInvoiceId' => $partialInvoiceId,
    'paidInvoiceId' => $paidInvoiceId,
    'consumerMatched' => $consumerMatched,
    'consumerPartial' => $consumerPartial,
    'consumerPaid' => $consumerPaid,
    'staffId' => $staffId,
    'loanId' => $loanId,
    'loanRef' => $loanRef,
    'csvFilePath' => $csvFilePath,
]) . PHP_EOL;
