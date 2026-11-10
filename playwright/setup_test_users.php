<?php
/**
 * Setup Dedicated E2E Test Accounts for ScholarAIMS
 * 
 * Safely creates or refreshes dedicated E2E test users in the local database
 * and writes their credentials to local gitignored playwright/.env.e2e.
 */

$root = dirname(__DIR__);
require_once $root . '/connection/db_config.php';

date_default_timezone_set('Asia/Karachi');

$testUsers = [
    [
        'email' => 'e2e_admin@scholaraims.test',
        'username' => 'e2e_admin',
        'name' => 'E2E Test Admin',
        'role' => 'super_admin',
        'permissions' => 'all',
        'institution_id' => 1,
        'env_prefix' => 'E2E_ADMIN'
    ],
    [
        'email' => 'e2e_staff@scholaraims.test',
        'username' => 'e2e_staff',
        'name' => 'E2E Test Staff',
        'role' => 'staff',
        'permissions' => 'dashboard_faculty,students,attendance,performance,subjects,homework,quizzes,fees,announcements',
        'institution_id' => 1,
        'env_prefix' => 'E2E_STAFF'
    ],
    [
        'email' => 'e2e_student@scholaraims.test',
        'username' => 'e2e_student',
        'name' => 'E2E Test Student',
        'role' => 'student',
        'permissions' => '',
        'institution_id' => 1,
        'env_prefix' => 'E2E_STUDENT'
    ],
    [
        'email' => 'e2e_teacher@scholaraims.test',
        'username' => 'e2e_teacher',
        'name' => 'E2E Test Teacher',
        'role' => 'teacher',
        'permissions' => 'dashboard_faculty,attendance,performance,subjects,homework,quizzes,announcements',
        'institution_id' => 1,
        'env_prefix' => 'E2E_TEACHER'
    ],
    [
        'email' => 'e2e_accountant@scholaraims.test',
        'username' => 'e2e_accountant',
        'name' => 'E2E Test Accountant',
        'role' => 'accountant',
        'permissions' => 'dashboard_finance,finance,fee_invoices',
        'institution_id' => 1,
        'env_prefix' => 'E2E_ACCOUNTANT'
    ],
    [
        'email' => 'e2e_admissions@scholaraims.test',
        'username' => 'e2e_admissions',
        'name' => 'E2E Test Admissions',
        'role' => 'admission_officer',
        'permissions' => 'dashboard_admissions,students,registration_form,registration_records,admit_card_builder,admission_lifecycle',
        'institution_id' => 1,
        'env_prefix' => 'E2E_ADMISSIONS'
    ]
];

$envLines = [
    "# ScholarAIMS E2E Test Environment (Local & Gitignored)",
    "E2E_BASE_URL=http://localhost/scholaraims",
    ""
];

echo "=================================================================\n";
echo " SETTING UP SCHOLARAIMS E2E TEST USERS\n";
echo "=================================================================\n";

foreach ($testUsers as $user) {
    // Generate a fixed or strong local test password
    $rawPassword = 'E2E_Pass_' . substr(hash('sha256', $user['email'] . 'scholaraims_local_salt'), 0, 12) . '!';
    $hashedPassword = password_hash($rawPassword, PASSWORD_BCRYPT);
    $isAdminFixture = $user['env_prefix'] === 'E2E_ADMIN';
    $twoFactorEnabled = $isAdminFixture ? 1 : 0;
    $twoFactorSecret = $isAdminFixture ? 'JBSWY3DPEHPK3PXP' : null;

    // Check if user exists
    $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->bind_param("s", $user['email']);
    $stmt->execute();
    $res = $stmt->get_result();
    $existing = $res->fetch_assoc();
    $stmt->close();

    if ($existing) {
        $userId = (int)$existing['id'];
        $updateStmt = $conn->prepare("UPDATE users SET name = ?, username = ?, password = ?, role = ?, permissions = ?, is_verified = 1, blocked = 0, two_factor_enabled = ?, two_factor_secret = ? WHERE id = ?");
        $updateStmt->bind_param("sssssisi", $user['name'], $user['username'], $hashedPassword, $user['role'], $user['permissions'], $twoFactorEnabled, $twoFactorSecret, $userId);
        $updateStmt->execute();
        $updateStmt->close();
        echo "  [UPDATED] {$user['name']} ({$user['email']}) -> Role: {$user['role']}\n";
    } else {
        $insertStmt = $conn->prepare("INSERT INTO users (name, slug, email, username, password, role, permissions, institution_id, is_verified, blocked, two_factor_enabled, two_factor_secret) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, 0, ?, ?)");
        $slug = $user['username'];
        $insertStmt->bind_param("sssssssiis", $user['name'], $slug, $user['email'], $user['username'], $hashedPassword, $user['role'], $user['permissions'], $user['institution_id'], $twoFactorEnabled, $twoFactorSecret);
        $insertStmt->execute();
        $userId = $insertStmt->insert_id;
        $insertStmt->close();

    }

    $sessionCleanup = $conn->prepare("UPDATE active_login_sessions SET ended_at = COALESCE(ended_at, UTC_TIMESTAMP()), revoked_at = COALESCE(revoked_at, UTC_TIMESTAMP()), end_reason = COALESCE(end_reason, 'e2e_fixture_reset') WHERE institution_id = ? AND owner_user_id = ? AND ended_at IS NULL AND revoked_at IS NULL");
    $sessionCleanup->bind_param('ii', $user['institution_id'], $userId);
    $sessionCleanup->execute();
    $sessionCleanup->close();

    // If student role, ensure students table record exists
    if ($user['role'] === 'student') {
        $stuCheck = $conn->prepare("SELECT id FROM students WHERE email = ? OR username = ?");
        $stuCheck->bind_param("ss", $user['email'], $user['username']);
        $stuCheck->execute();
        $stuRes = $stuCheck->get_result();
        if (!$stuRes->fetch_assoc()) {
            $rollNo = 'E2E-STU-001';
            $stuInsert = $conn->prepare("INSERT INTO students (roll_no, name, email, username, institution_id, status) VALUES (?, ?, ?, ?, ?, 'active')");
            $stuInsert->bind_param("ssssi", $rollNo, $user['name'], $user['email'], $user['username'], $user['institution_id']);
            $stuInsert->execute();
            $stuInsert->close();
            echo "  [CREATED] Student Profile for {$user['name']}\n";
        }
        $stuCheck->close();
    }

    $envLines[] = "{$user['env_prefix']}_EMAIL={$user['email']}";
    $envLines[] = "{$user['env_prefix']}_PASSWORD={$rawPassword}";
    if ($isAdminFixture) {
        $envLines[] = "E2E_ADMIN_TOTP_SECRET={$twoFactorSecret}";
    }
}

// Keep the dedicated teacher useful for program-scoped Subject/Timetable browser tests.
$teacherEmail = 'e2e_teacher@scholaraims.test';
$teacherStmt = $conn->prepare("SELECT id FROM users WHERE institution_id = 1 AND email = ? LIMIT 1");
$teacherStmt->bind_param('s', $teacherEmail);
$teacherStmt->execute();
$teacherId = (int)($teacherStmt->get_result()->fetch_assoc()['id'] ?? 0);
$teacherStmt->close();
$technologyId = (int)($conn->query("SELECT t.id FROM technologies t JOIN departments d ON d.id = t.dept_id WHERE d.institution_id = 1 ORDER BY t.id LIMIT 1")->fetch_assoc()['id'] ?? 0);
if ($teacherId > 0 && $technologyId > 0) {
    $assignment = $conn->prepare("INSERT INTO user_technologies (user_id, technology_id) SELECT ?, ? WHERE NOT EXISTS (SELECT 1 FROM user_technologies WHERE user_id = ? AND technology_id = ?)");
    $assignment->bind_param('iiii', $teacherId, $technologyId, $teacherId, $technologyId);
    $assignment->execute();
    $assignment->close();
    $envLines[] = "E2E_TEACHER_TECHNOLOGY_ID=$technologyId";
    echo "  [READY] E2E teacher program assignment\n";
}

function ensureE2eSession(mysqli $conn, int $institutionId, string $name): int
{
    $stmt = $conn->prepare("SELECT id FROM academic_sessions WHERE institution_id = ? AND (name = ? OR session_name = ?) LIMIT 1");
    $stmt->bind_param("iss", $institutionId, $name, $name);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($row) {
        $sessionId = (int)$row['id'];
    } else {
        $start = date('Y') . '-01-01';
        $end = date('Y') . '-12-31';
        $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, start_date, end_date, is_active) VALUES (?, ?, ?, ?, ?, 0)");
        $stmt->bind_param("issss", $institutionId, $name, $name, $start, $end);
        $stmt->execute();
        $sessionId = (int)$stmt->insert_id;
        $stmt->close();
    }

    $stmt = $conn->prepare("
        SELECT s.id
        FROM institutions i
        JOIN academic_sessions s ON s.id = i.active_session_id AND s.institution_id = i.id
        WHERE i.id = ?
        UNION
        SELECT id
        FROM academic_sessions
        WHERE institution_id = ? AND is_active = 1
        LIMIT 1
    ");
    $stmt->bind_param("ii", $institutionId, $institutionId);
    $stmt->execute();
    $hasActive = $stmt->get_result()->num_rows > 0;
    $stmt->close();

    if (!$hasActive) {
        $stmt = $conn->prepare("UPDATE academic_sessions SET is_active = CASE WHEN id = ? THEN 1 ELSE 0 END WHERE institution_id = ?");
        $stmt->bind_param("ii", $sessionId, $institutionId);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare("UPDATE institutions SET active_session_id = ? WHERE id = ?");
        $stmt->bind_param("ii", $sessionId, $institutionId);
        $stmt->execute();
        $stmt->close();
    }

    return $sessionId;
}

function ensureE2eStudent(mysqli $conn, int $institutionId, int $sessionId, string $rollNo, string $name, string $username, string $email): int
{
    $stmt = $conn->prepare("SELECT id FROM students WHERE institution_id = ? AND (roll_no = ? OR username = ?) LIMIT 1");
    $stmt->bind_param("iss", $institutionId, $rollNo, $username);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($row) {
        $studentId = (int)$row['id'];
        $stmt = $conn->prepare("UPDATE students SET session_id = ?, name = ?, email = ?, username = ?, status = 'active', class_name = NULL, academic_class_id = NULL, section = 'A' WHERE id = ?");
        $stmt->bind_param("isssi", $sessionId, $name, $email, $username, $studentId);
        $stmt->execute();
        $stmt->close();
        return $studentId;
    }

    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, email, username, class_name, academic_class_id, section, status) VALUES (?, ?, ?, ?, ?, ?, NULL, NULL, 'A', 'active')");
    $stmt->bind_param("iissss", $institutionId, $sessionId, $rollNo, $name, $email, $username);
    $stmt->execute();
    $studentId = (int)$stmt->insert_id;
    $stmt->close();
    return $studentId;
}

function createE2eInvoice(mysqli $conn, int $institutionId, int $sessionId, int $studentId, string $title, string $dueDate, float $total, float $paid, string $status, string $consumerNumber, string $token): int
{
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, session_id, student_id, title, due_date, total_amount, paid_amount, status, consumer_number, token, email_sent) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)");
    $stmt->bind_param("iiissddsss", $institutionId, $sessionId, $studentId, $title, $dueDate, $total, $paid, $status, $consumerNumber, $token);
    $stmt->execute();
    $invoiceId = (int)$stmt->insert_id;
    $stmt->close();
    return $invoiceId;
}

function seedFinanceFixtures(mysqli $conn): array
{
    $conn->query("INSERT IGNORE INTO institutions (id, institution_name, institution_code, email, approval_status) VALUES (2, 'E2E_TEST_TENANT2', 'E2E2', 'tenant2@scholaraims.test', 'approved')");

    $session1 = ensureE2eSession($conn, 1, 'E2E Finance Session');
    $conn->query("INSERT IGNORE INTO academic_sessions (institution_id, name, session_name, start_date, end_date, is_active) VALUES (1, 'E2E_INACTIVE_SESSION', 'E2E_INACTIVE_SESSION', '2024-01-01', '2024-12-31', 0)");
    $session2 = ensureE2eSession($conn, 2, 'E2E Tenant2 Session');
    $conn->query("INSERT INTO library_books (institution_id, title, author, isbn, total_qty, available_qty) VALUES (1, 'E2E_RESERVE_TEST_BOOK', 'E2E Author', '978-0000000001', 1, 0) ON DUPLICATE KEY UPDATE available_qty = 0");

    $refs = [
        'E2E_TEST_CASH_PAY',
        'E2E_TEST_BANK_PAY',
        'E2E_TEST_VOIDED_PAY',
        'E2E_TEST_TENANT2_PAY',
    ];
    $in = implode(',', array_fill(0, count($refs), '?'));
    $stmt = $conn->prepare("DELETE FROM fee_payments WHERE transaction_ref IN ($in)");
    $stmt->bind_param(str_repeat('s', count($refs)), ...$refs);
    $stmt->execute();
    $stmt->close();

    $titlePattern = 'E2E_TEST_Finance_%';
    $stmt = $conn->prepare("DELETE FROM fee_payments WHERE invoice_id IN (SELECT id FROM fee_invoices WHERE title LIKE ?)");
    $stmt->bind_param("s", $titlePattern);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("DELETE FROM fee_invoices WHERE title LIKE ?");
    $stmt->bind_param("s", $titlePattern);
    $stmt->execute();
    $stmt->close();

    $studentPattern = 'E2E_TEST_Finance_%';
    $stmt = $conn->prepare("DELETE FROM students WHERE name LIKE ? AND institution_id IN (1,2)");
    $stmt->bind_param("s", $studentPattern);
    $stmt->execute();
    $stmt->close();

    $paidStudent = ensureE2eStudent($conn, 1, $session1, 'E2E-FIN-PAID', 'E2E_TEST_Finance_Paid', 'e2e_fin_paid', 'e2e_fin_paid@scholaraims.test');
    $mtdStudent = ensureE2eStudent($conn, 1, $session1, 'E2E-FIN-MTD', 'E2E_TEST_Finance_MTD', 'e2e_fin_mtd', 'e2e_fin_mtd@scholaraims.test');
    $overdueStudent = ensureE2eStudent($conn, 1, $session1, 'E2E-FIN-OVD', 'E2E_TEST_Finance_Overdue', 'e2e_fin_overdue', 'e2e_fin_overdue@scholaraims.test');
    $tenantStudent = ensureE2eStudent($conn, 2, $session2, 'E2E-FIN-T2', 'E2E_TEST_Finance_Tenant2', 'e2e_fin_tenant2', 'e2e_fin_tenant2@scholaraims.test');

    $today = date('Y-m-d');
    // Keep the MTD fixture inside the current calendar month, including early-month runs.
    $mtdDate = date('Y-m-d', strtotime(date('j') > 1 ? 'first day of this month' : 'today'));
    $overdueDate = date('Y-m-d', strtotime('-25 days'));

    $paidInvoice = createE2eInvoice($conn, 1, $session1, $paidStudent, 'E2E_TEST_Finance_Paid', $today, 2500, 2500, 'paid', 'E2E-CONS-PAID', hash('sha256', 'e2e-fin-paid'));
    $mtdInvoice = createE2eInvoice($conn, 1, $session1, $mtdStudent, 'E2E_TEST_Finance_MTD', $mtdDate, 1500, 1500, 'paid', 'E2E-CONS-MTD', hash('sha256', 'e2e-fin-mtd'));
    $overdueInvoice = createE2eInvoice($conn, 1, $session1, $overdueStudent, 'E2E_TEST_Finance_Overdue', $overdueDate, 9000, 0, 'overdue', 'E2E-CONS-OVD', hash('sha256', 'e2e-fin-overdue'));
    $voidedInvoice = createE2eInvoice($conn, 1, $session1, $paidStudent, 'E2E_TEST_Finance_Voided', $today, 999, 0, 'unpaid', 'E2E-CONS-VOID', hash('sha256', 'e2e-fin-voided'));
    $tenantInvoice = createE2eInvoice($conn, 2, $session2, $tenantStudent, 'E2E_TEST_Finance_Tenant2', $today, 99999, 88888, 'partial', 'E2E-CONS-T2', hash('sha256', 'e2e-fin-tenant2'));

    // Ensure dedicated e2e_student has its canonical prefixed invoice fixture.
    $e2eStudentRow = $conn->query("SELECT id FROM students WHERE email = 'e2e_student@scholaraims.test' LIMIT 1")->fetch_assoc();
    if ($e2eStudentRow) {
        $e2eStudentId = (int)$e2eStudentRow['id'];
        $conn->query("DELETE FROM fee_invoices WHERE student_id = {$e2eStudentId} AND (title LIKE 'Spring Term Tuition Fee 2026%' OR title = 'E2E_TEST_Student_Tuition')");
        $springToken = hash('sha256', 'e2e-student-spring-tuition-2026');
        $futureDate = date('Y-m-d', strtotime('+30 days'));
        createE2eInvoice($conn, 1, $session1, $e2eStudentId, 'E2E_TEST_Student_Tuition', $futureDate, 5500, 0, 'unpaid', 'E2E-CONS-SPRING', $springToken);
    }

    $payments = [
        [1, $session1, $paidInvoice, $paidStudent, 2500, 'Cash', 'E2E_TEST_CASH_PAY', $today, 'captured'],
        [1, $session1, $mtdInvoice, $mtdStudent, 1500, 'Bank Transfer', 'E2E_TEST_BANK_PAY', $mtdDate, 'captured'],
        [1, $session1, $voidedInvoice, $paidStudent, 999, 'Cash', 'E2E_TEST_VOIDED_PAY', $today, 'voided'],
        [2, $session2, $tenantInvoice, $tenantStudent, 88888, 'Cash', 'E2E_TEST_TENANT2_PAY', $today, 'captured'],
    ];

    foreach ($payments as $payment) {
        [$inst, $session, $invoice, $student, $amount, $method, $ref, $date, $status] = $payment;
        $stmt = $conn->prepare("INSERT INTO fee_payments (institution_id, session_id, invoice_id, student_id, amount, payment_method, transaction_ref, payment_date, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("iiiidssss", $inst, $session, $invoice, $student, $amount, $method, $ref, $date, $status);
        $stmt->execute();
        $stmt->close();
    }

    echo "  [SEEDED] Finance dashboard fixtures\n";

    $monthStart = date('Y-m-01');
    $stmt = $conn->prepare("SELECT
        COALESCE(SUM(CASE WHEN payment_date = ? THEN amount ELSE 0 END), 0) AS today_amount,
        COALESCE(SUM(CASE WHEN payment_date >= ? AND payment_date <= ? THEN amount ELSE 0 END), 0) AS mtd_amount
        FROM fee_payments
        WHERE institution_id = 1 AND status = 'captured'");
    $stmt->bind_param('sss', $today, $monthStart, $today);
    $stmt->execute();
    $totals = $stmt->get_result()->fetch_assoc() ?: [];
    $stmt->close();

    return [
        'today_amount' => (float)($totals['today_amount'] ?? 0),
        'mtd_amount' => (float)($totals['mtd_amount'] ?? 0),
    ];
}

$financeExpectations = seedFinanceFixtures($conn);
$envLines[] = 'E2E_FINANCE_TODAY_AMOUNT=' . $financeExpectations['today_amount'];
$envLines[] = 'E2E_FINANCE_MTD_AMOUNT=' . $financeExpectations['mtd_amount'];

$envFilePath = __DIR__ . '/.env.e2e';
file_put_contents($envFilePath, implode("\n", $envLines) . "\n");
echo "\nSaved local test configuration to: {$envFilePath}\n";
echo "=================================================================\n";
