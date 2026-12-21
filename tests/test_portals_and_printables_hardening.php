<?php
/**
 * ScholarAIMS — Portals & Printables Hardening Test Suite (Phase 4.7)
 * Validates Student Portal multi-tenant boundaries, Registration Portal admissions scoping,
 * document upload security, and base-path portability across all printable engines.
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/AttendanceService.php';
require_once __DIR__ . '/../includes/FeeService.php';
require_once __DIR__ . '/../includes/HomeworkService.php';
require_once __DIR__ . '/../includes/QuizService.php';
require_once __DIR__ . '/../includes/StudentNotificationService.php';
require_once __DIR__ . '/../includes/RegistrationPortalService.php';
require_once __DIR__ . '/../includes/SecurityHelper.php';
require_once __DIR__ . '/../includes/student_security_helpers.php';

function pp_assert(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "[FAIL] " . $message . PHP_EOL);
        throw new RuntimeException($message);
    }
}
function sp_assert(bool $condition, string $message): void {
    pp_assert($condition, $message);
}

echo "=== Running Phase 4.7 Portals & Printables Hardening Verification ===\n";

$suffix = strtoupper(bin2hex(random_bytes(3)));
$prefixA = "DEV_TEST_PORT_A_{$suffix}_";
$prefixB = "DEV_TEST_PORT_B_{$suffix}_";

$tenantA = 0;
$tenantB = 0;
$sessA = 0;
$sessB = 0;
$userA = 0;
$userB = 0;
$studentA = 0;
$studentB = 0;
$hwA = 0;
$hwB = 0;
$quizA = 0;
$quizB = 0;
$subA = 0;
$subB = 0;

try {
    // -------------------------------------------------------------------------
    // Setup Isolated Institutions & Sessions
    // -------------------------------------------------------------------------
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, phone, approval_status, address) VALUES (?, ?, '03001111111', 'approved', 'Portals Campus A')");
    $nameA = $prefixA . 'Institute';
    $emailA = strtolower($prefixA) . 'admin@scholaraims.test';
    $stmt->bind_param('ss', $nameA, $emailA);
    $stmt->execute();
    $tenantA = (int)$stmt->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, phone, approval_status, address) VALUES (?, ?, '03002222222', 'approved', 'Portals Campus B')");
    $nameB = $prefixB . 'Institute';
    $emailB = strtolower($prefixB) . 'admin@scholaraims.test';
    $stmt->bind_param('ss', $nameB, $emailB);
    $stmt->execute();
    $tenantB = (int)$stmt->insert_id;
    $stmt->close();

    // Academic Sessions
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, start_date, end_date, is_active) VALUES (?, ?, '2026-01-01', '2026-12-31', 1)");
    $sNameA = $prefixA . 'Session';
    $stmt->bind_param('is', $tenantA, $sNameA);
    $stmt->execute();
    $sessA = (int)$stmt->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, start_date, end_date, is_active) VALUES (?, ?, '2026-01-01', '2026-12-31', 1)");
    $sNameB = $prefixB . 'Session';
    $stmt->bind_param('is', $tenantB, $sNameB);
    $stmt->execute();
    $sessB = (int)$stmt->insert_id;
    $stmt->close();

    $conn->query("UPDATE institutions SET active_session_id = {$sessA} WHERE id = {$tenantA}");
    $conn->query("UPDATE institutions SET active_session_id = {$sessB} WHERE id = {$tenantB}");

    $passHash = password_hash('Student123!', PASSWORD_DEFAULT);

    // Student User Accounts
    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role) VALUES (?, ?, ?, ?, ?, 'student')");
    $uNameA = $prefixA . 'Student';
    $uEmailA = strtolower($prefixA) . 'student@scholaraims.test';
    $uUserA = strtolower($prefixA) . 'user';
    $stmt->bind_param('issss', $tenantA, $uNameA, $uEmailA, $uUserA, $passHash);
    $stmt->execute();
    $userA = (int)$stmt->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role) VALUES (?, ?, ?, ?, ?, 'student')");
    $uNameB = $prefixB . 'Student';
    $uEmailB = strtolower($prefixB) . 'student@scholaraims.test';
    $uUserB = strtolower($prefixB) . 'user';
    $stmt->bind_param('issss', $tenantB, $uNameB, $uEmailB, $uUserB, $passHash);
    $stmt->execute();
    $userB = (int)$stmt->insert_id;
    $stmt->close();

    // Student Profile Records
    $rollA = 'R-A-' . substr($suffix, 0, 4);
    $rollB = 'R-B-' . substr($suffix, 0, 4);
    $clsA = 'Class_10A';
    $clsB = 'Class_10B';
    $stmt = $conn->prepare('INSERT INTO academic_classes(institution_id,class_name,academic_year_no,sequence_no,is_active) VALUES (?, ?, 10, 10, 1)');
    foreach ([[$tenantA,$clsA],[$tenantB,$clsB]] as [$institution,$className]) {
        $stmt->bind_param('is',$institution,$className);
        $stmt->execute();
    }
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, name, email, username, roll_no, class_name, section, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'A', 'active')");
    $stmt->bind_param('iisssss', $tenantA, $sessA, $uNameA, $uEmailA, $uUserA, $rollA, $clsA);
    $stmt->execute();
    $studentA = (int)$stmt->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, name, email, username, roll_no, class_name, section, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'B', 'active')");
    $stmt->bind_param('iisssss', $tenantB, $sessB, $uNameB, $uEmailB, $uUserB, $rollB, $clsB);
    $stmt->execute();
    $studentB = (int)$stmt->insert_id;
    $stmt->close();

    // Seed Attendance Records
    $stmt = $conn->prepare("INSERT INTO global_attendance (institution_id, student_id, session_id, att_date, status, checkin_time) VALUES (?, ?, ?, '2026-09-01', 'present', '08:00:00')");
    $stmt->bind_param('iii', $tenantA, $studentA, $sessA);
    $stmt->execute();
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO global_attendance (institution_id, student_id, session_id, att_date, status, checkin_time) VALUES (?, ?, ?, '2026-09-01', 'absent', NULL)");
    $stmt->bind_param('iii', $tenantB, $studentB, $sessB);
    $stmt->execute();
    $stmt->close();

    // Seed Fee Invoices with Secure Tokens
    $tokenA = bin2hex(random_bytes(16)); // 32 chars
    $tokenB = bin2hex(random_bytes(16)); // 32 chars
    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, student_id, title, total_amount, paid_amount, status, due_date, token, consumer_number, challan_sequence_no, created_at) VALUES (?, ?, 'September Tuition A', 5000.00, 0.00, 'unpaid', '2026-09-15', ?, '10001', 41, '2026-09-01')");
    $stmt->bind_param('iis', $tenantA, $studentA, $tokenA);
    $stmt->execute();
    $invA = (int)$stmt->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO fee_invoices (institution_id, student_id, title, total_amount, paid_amount, status, due_date, token, consumer_number, challan_sequence_no, created_at) VALUES (?, ?, 'September Tuition B', 6000.00, 0.00, 'unpaid', '2026-09-15', ?, '10002', 42, '2026-09-01')");
    $stmt->bind_param('iis', $tenantB, $studentB, $tokenB);
    $stmt->execute();
    $invB = (int)$stmt->insert_id;
    $stmt->close();

    $conn->query("UPDATE institutions SET challan_serial_pattern = '{YEAR_4} - {SEQ_PAD6}', challan_copy_labels = 'Bank Copy\nCampus Copy\nStudent Copy', challan_line_padding = 9 WHERE id = {$tenantA}");
    $conn->query("UPDATE institutions SET challan_serial_pattern = 'B-{YEAR_2}-{INVOICE_ID}', challan_copy_labels = 'Office Copy\nFamily Copy', challan_line_padding = 2 WHERE id = {$tenantB}");

    // Seed Homework Assignments
    $stmt = $conn->prepare("INSERT INTO homework (institution_id, class_name, section, session_id, title, description, due_date, created_by) VALUES (?, ?, 'A', ?, 'Math Homework A', 'Solve page 10', '2026-09-20', ?)");
    $stmt->bind_param('isis', $tenantA, $clsA, $sessA, $emailA);
    $stmt->execute();
    $hwA = (int)$stmt->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO homework (institution_id, class_name, section, session_id, title, description, due_date, created_by) VALUES (?, ?, 'B', ?, 'Physics Homework B', 'Solve chapter 2', '2026-09-20', ?)");
    $stmt->bind_param('isis', $tenantB, $clsB, $sessB, $emailB);
    $stmt->execute();
    $hwB = (int)$stmt->insert_id;
    $stmt->close();

    // Seed Subjects
    $stmt = $conn->prepare("INSERT INTO subjects (institution_id, subject_name, code, class_name) VALUES (?, 'Mathematics', 'MATH-10', ?)");
    $stmt->bind_param('is', $tenantA, $clsA);
    $stmt->execute();
    $subA = (int)$stmt->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO subjects (institution_id, subject_name, code, class_name) VALUES (?, 'Physics', 'PHY-10', ?)");
    $stmt->bind_param('is', $tenantB, $clsB);
    $stmt->execute();
    $subB = (int)$stmt->insert_id;
    $stmt->close();

    // Seed Quizzes
    $qTokenA = bin2hex(random_bytes(16));
    $stmt = $conn->prepare("INSERT INTO quizzes (token, institution_id, session_id, section, class_name, subject_id, title, description, start_time, end_time, duration_minutes, total_marks, passing_percentage) VALUES (?, ?, ?, 'A', ?, ?, 'Quiz A1', 'Math quiz', '2026-09-01 00:00:00', '2026-09-30 23:59:59', 30, 20, 50)");
    $stmt->bind_param('siisi', $qTokenA, $tenantA, $sessA, $clsA, $subA);
    $stmt->execute();
    $quizA = (int)$stmt->insert_id;
    $stmt->close();

    $qTokenB = bin2hex(random_bytes(16));
    $stmt = $conn->prepare("INSERT INTO quizzes (token, institution_id, session_id, section, class_name, subject_id, title, description, start_time, end_time, duration_minutes, total_marks, passing_percentage) VALUES (?, ?, ?, 'B', ?, ?, 'Quiz B1', 'Physics quiz', '2026-09-01 00:00:00', '2026-09-30 23:59:59', 30, 20, 50)");
    $stmt->bind_param('siisi', $qTokenB, $tenantB, $sessB, $clsB, $subB);
    $stmt->execute();
    $quizB = (int)$stmt->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO quiz_questions(quiz_id,question_text,option_a,option_b,option_c,option_d,correct_option,marks)
        SELECT id,'DEV_TEST Question','One','Two','Three','Four','A',20 FROM quizzes WHERE institution_id=? AND id=?");
    foreach ([[$tenantA,$quizA],[$tenantB,$quizB]] as [$institution,$quizId]) {
        $stmt->bind_param('ii',$institution,$quizId);
        $stmt->execute();
    }
    $stmt->close();

    // Seed Notifications
    $notifServiceA = new StudentNotificationService($conn, $tenantA);
    $notifServiceA->notifyAudience('quiz', $quizA, 'New Quiz Assigned', 'Quiz A1 is now available.', 'quizzes', ['class_name' => $clsA, 'section' => 'A'], $sessA);

    $notifServiceB = new StudentNotificationService($conn, $tenantB);
    $notifServiceB->notifyAudience('quiz', $quizB, 'New Quiz Assigned', 'Quiz B1 is now available.', 'quizzes', ['class_name' => $clsB, 'section' => 'B'], $sessB);

    // Seed Public Registration Submissions
    $refA = 'REG-A-' . $suffix;
    $refB = 'REG-B-' . $suffix;
    $stmt = $conn->prepare("INSERT INTO reg_submissions (session_id, reference_id, status, document_status, created_at) VALUES (?, ?, 'approved', 'complete', NOW())");
    $stmt->bind_param('is', $sessA, $refA);
    $stmt->execute();
    $subA = (int)$stmt->insert_id;
    $stmt->close();

    $stmt = $conn->prepare("INSERT INTO reg_submissions (session_id, reference_id, status, document_status, created_at) VALUES (?, ?, 'approved', 'complete', NOW())");
    $stmt->bind_param('is', $sessB, $refB);
    $stmt->execute();
    $subB = (int)$stmt->insert_id;
    $stmt->close();

    // -------------------------------------------------------------------------
    // 1. Student Attendance History Scoping
    // -------------------------------------------------------------------------
    echo "[Case 1] Testing Student Attendance History Scoping...\n";
    $attServiceA = new AttendanceService($conn, $tenantA, $sessA);
    $attSummaryA = $attServiceA->getStudentAttendanceSummary($studentA, 'daily', 1, 50);
    sp_assert((int)($attSummaryA['stats']['total_days'] ?? 0) === 1, "Student A attendance summary should have 1 record");
    sp_assert((int)($attSummaryA['stats']['present'] ?? 0) === 1, "Student A should have 1 present day");

    // Cross-tenant lookup: Tenant A service querying Student B must yield 0 records
    $crossAtt = $attServiceA->getStudentAttendanceSummary($studentB, 'daily', 1, 50);
    sp_assert((int)($crossAtt['stats']['total_days'] ?? 0) === 0, "Cross-tenant attendance query leaked records!");

    // -------------------------------------------------------------------------
    // 2. Student Portal Fee Invoices Scoping
    // -------------------------------------------------------------------------
    echo "[Case 2] Testing Student Portal Fee Invoices Scoping...\n";
    $portalFeeA = FeeService::getStudentPortalInvoices($conn, $studentA, $tenantA);
    sp_assert(count($portalFeeA['invoices']) === 1, "Student A fee invoices should have 1 invoice");
    sp_assert($portalFeeA['invoices'][0]['token'] === $tokenA, "Student A invoice token mismatch");
    sp_assert(($portalFeeA['class_name'] ?? null) === $clsA, "Student A breadcrumb class should come from the same institution");

    // Cross-tenant: Tenant A querying Student B must yield 0 invoices and no foreign breadcrumb
    $crossFee = FeeService::getStudentPortalInvoices($conn, $studentB, $tenantA);
    sp_assert(empty($crossFee['invoices']), "Cross-tenant fee invoice query returned data!");
    sp_assert(($crossFee['class_name'] ?? null) === 'Class', "Cross-tenant fee breadcrumb leaked a foreign student class!");

    // -------------------------------------------------------------------------
    // 3. Student Fee Challan Double-Layer Scoping
    // -------------------------------------------------------------------------
    echo "[Case 3] Testing Student Fee Challan Double-Layer Scoping...\n";
    $feeServiceA = new FeeService($conn, $tenantA, $sessA);
    $feeServiceB = new FeeService($conn, $tenantB, $sessB);

    $challanA = $feeServiceA->getPrintChallanData($tokenA, $studentA, true, ['id' => $tenantA]);
    sp_assert(!empty($challanA), "Student A failed to retrieve own print challan data");
    sp_assert((int)($challanA['data']['invoice_id'] ?? 0) === $invA, "Invoice ID mismatch in challan data");
    sp_assert(($challanA['data']['voucher_no'] ?? '') === '2026 - 000041', "Tenant A challan serial pattern mismatch");
    sp_assert(count($challanA['copies'] ?? []) === 3, "Tenant A challan copy labels were not applied");
    sp_assert(($challanA['line_item_padding'] ?? 0) === 9, "Tenant A challan line padding was not applied");

    $ownChallanB = $feeServiceB->getPrintChallanData($tokenB, $studentB, true, ['id' => $tenantB]);
    sp_assert(!empty($ownChallanB), "Student B failed to retrieve own print challan data");
    sp_assert(($ownChallanB['data']['voucher_no'] ?? '') === 'B-26-' . $invB, "Tenant B challan serial pattern mismatch");
    sp_assert(count($ownChallanB['copies'] ?? []) === 2, "Tenant B challan copy labels were not applied");
    sp_assert(($ownChallanB['line_item_padding'] ?? 0) === 2, "Tenant B challan line padding was not applied");

    // Student B attempting to access Token A must fail
    $crossChallan1 = $feeServiceB->getPrintChallanData($tokenA, $studentB, true, ['id' => $tenantB]);
    sp_assert($crossChallan1 === null, "Student B was able to access Student A's challan data!");

    // Student A attempting to access Token B must fail
    $crossChallan2 = $feeServiceA->getPrintChallanData($tokenB, $studentA, true, ['id' => $tenantA]);
    sp_assert($crossChallan2 === null, "Student A was able to access Student B's challan data!");

    // Student A with correct token but mismatched institution must fail
    $crossChallan3 = $feeServiceB->getPrintChallanData($tokenA, $studentA, true, ['id' => $tenantB]);
    sp_assert($crossChallan3 === null, "Mismatched institution was able to access challan data!");

    $bulkOwn = FeeService::getBulkVoucherData($conn, $tenantA, [$tokenA], ['id' => $tenantA], $studentA, true);
    sp_assert(count($bulkOwn) === 1, "Student A bulk challan should include their own invoice");
    sp_assert((int)($bulkOwn[0]['invoice_id'] ?? 0) === $invA, "Student A bulk challan invoice mismatch");

    $bulkCrossStudent = FeeService::getBulkVoucherData($conn, $tenantA, [$tokenA], ['id' => $tenantA], $studentB, true);
    sp_assert(empty($bulkCrossStudent), "Student role bulk challan leaked another student's invoice!");

    $bulkAdmin = FeeService::getBulkVoucherData($conn, $tenantA, [$tokenA], ['id' => $tenantA], null, false);
    sp_assert(count($bulkAdmin) === 1, "Admin bulk challan should still include tenant-scoped invoice");

    // -------------------------------------------------------------------------
    // 4. Student Homework Submission Audience Scoping
    // -------------------------------------------------------------------------
    echo "[Case 4] Testing Student Homework Submission Audience Scoping...\n";
    $hwServiceA = new HomeworkService($conn, $tenantA);
    $subResA = $hwServiceA->submitStudentAssignment($studentA, $tenantA, $hwA, 'https://github.com/test', 'Completed assignment', null);
    sp_assert(($subResA['success'] ?? false) === true, "Student A failed legitimate homework submission: " . ($subResA['message'] ?? ''));

    // Student A attempting to submit to Tenant B's homework must be rejected
    $crossHwSub1 = $hwServiceA->submitStudentAssignment($studentA, $tenantA, $hwB, 'https://github.com/cross', 'Cross submit', null);
    sp_assert(($crossHwSub1['success'] ?? true) === false, "Student A was allowed to submit to Tenant B homework!");

    // Student B attempting to submit to Tenant A's homework must be rejected
    $hwServiceB = new HomeworkService($conn, $tenantB);
    $crossHwSub2 = $hwServiceB->submitStudentAssignment($studentB, $tenantB, $hwA, 'https://github.com/cross', 'Cross submit', null);
    sp_assert(($crossHwSub2['success'] ?? true) === false, "Student B was allowed to submit to Tenant A homework!");

    // -------------------------------------------------------------------------
    // 5. Student Quiz Visibility Scoping
    // -------------------------------------------------------------------------
    echo "[Case 5] Testing Student Quiz Visibility Scoping...\n";
    $quizServiceA = new QuizService($conn, $tenantA, $sessA, $studentA);
    $quizDataA = $quizServiceA->getStudentPortalQuizzesData($studentA);
    $quizzesA = $quizDataA['available_quizzes'] ?? [];
    sp_assert(count($quizzesA) >= 1, "Student A should have available quiz");
    foreach ($quizzesA as $q) {
        sp_assert((int)$q['id'] !== $quizB, "Student A available quizzes leaked Tenant B quiz!");
    }

    $quizServiceB = new QuizService($conn, $tenantB, $sessB, $studentB);
    $quizDataB = $quizServiceB->getStudentPortalQuizzesData($studentB);
    $quizzesB = $quizDataB['available_quizzes'] ?? [];
    foreach ($quizzesB as $q) {
        sp_assert((int)$q['id'] !== $quizA, "Student B available quizzes leaked Tenant A quiz!");
    }

    // -------------------------------------------------------------------------
    // 6. Student Notification Feed Scoping
    // -------------------------------------------------------------------------
    echo "[Case 6] Testing Student Notification Feed Scoping...\n";
    $notifsA = $notifServiceA->getForStudent($studentA);
    sp_assert(!empty($notifsA), "Student A notification feed is empty");
    sp_assert($notifsA[0]['title'] === 'New Quiz Assigned', "Notification title mismatch");

    $unreadCountA = $notifServiceA->getUnreadCount($studentA);
    sp_assert($unreadCountA >= 1, "Student A unread notification count should be >= 1");

    // -------------------------------------------------------------------------
    // 7. Registration Portal Admit Card Scoping
    // -------------------------------------------------------------------------
    echo "[Case 7] Testing Registration Portal Admit Card Scoping...\n";
    $regService = new RegistrationPortalService($conn);
    $admitA = $regService->getAdmitCardData($refA, $tenantA);
    sp_assert(!empty($admitA), "Failed to retrieve admit card data for Reference A");
    sp_assert(($admitA['data']['reference_id'] ?? '') === $refA, "Reference ID mismatch in admit card data");

    // Cross-tenant: Tenant B querying Reference A must return null
    $crossAdmit1 = $regService->getAdmitCardData($refA, $tenantB);
    sp_assert($crossAdmit1 === null, "Tenant B was able to access Tenant A's registration admit card!");

    // Cross-tenant: Tenant A querying Reference B must return null
    $crossAdmit2 = $regService->getAdmitCardData($refB, $tenantA);
    sp_assert($crossAdmit2 === null, "Tenant A was able to access Tenant B's registration admit card!");

    // -------------------------------------------------------------------------
    // 8. Registration Document Upload Security Policy
    // -------------------------------------------------------------------------
    echo "[Case 8] Testing Registration Document Upload Security Policy...\n";
    require_once __DIR__ . '/../includes/security.php';
    // Test disallowed executable upload
    $fakeExecutable = [
        'name'     => 'exploit.php',
        'type'     => 'application/x-php',
        'size'     => 1024,
        'tmp_name' => 'fake_tmp',
        'error'    => UPLOAD_ERR_OK
    ];
    $uploadCheck1 = validateUploadedFile($fakeExecutable, ['jpg', 'jpeg', 'png', 'pdf'], 5 * 1024 * 1024);
    sp_assert(($uploadCheck1['valid'] ?? true) === false, "validateUploadedFile allowed dangerous .php extension!");

    $fakeShell = [
        'name'     => 'script.sh',
        'type'     => 'application/x-sh',
        'size'     => 1024,
        'tmp_name' => 'fake_tmp',
        'error'    => UPLOAD_ERR_OK
    ];
    $uploadCheck2 = validateUploadedFile($fakeShell, ['jpg', 'jpeg', 'png', 'pdf'], 5 * 1024 * 1024);
    sp_assert(($uploadCheck2['valid'] ?? true) === false, "validateUploadedFile allowed dangerous .sh extension!");

    // -------------------------------------------------------------------------
    // 8b. Registration Context Session Non-Mutation (Tenant Isolation Guard)
    // -------------------------------------------------------------------------
    echo "[Case 8b] Testing Registration Context Session Non-Mutation...\n";
    $_SESSION['institution_id'] = $tenantA;
    $_SESSION['user_id'] = $userA;
    $_GET['inst_id'] = $tenantB;

    $resolvedInst = resolveRegistrationInstitution($conn);
    sp_assert(!empty($resolvedInst), "resolveRegistrationInstitution failed with inst_id parameter");
    sp_assert((int)$resolvedInst['id'] === $tenantB, "Resolved institution should match passed parameter");
    sp_assert((int)$_SESSION['institution_id'] === $tenantA, "CRITICAL: resolveRegistrationInstitution mutated active auth session institution_id!");
    sp_assert((int)($_SESSION['registration_institution_id'] ?? 0) === $tenantB, "registration_institution_id should be stored in isolated registration session key");
    unset($_GET['inst_id']);

    // -------------------------------------------------------------------------
    // 9. Base-Path Portability Across Print Engines
    // -------------------------------------------------------------------------
    echo "[Case 9] Testing Base-Path Portability Across Print Engines...\n";
    $printFiles = [
        'student_management/print_challan.php'                                => '<base href=',
        'student_management/views/fees/bulk_challans_print_layout.php'         => '<base href=',
        'student_management/views/staff/print_salary_layout.php'              => '<base href=',
        'student_management/views/timetables/print_timetable_layout.php'      => '<base href=',
        'student_management/views/student_performance_view/print_dossier_layout.php' => '<base href=',
        'student_management/views/students/id_card/id_card_print_layout.php'  => '<base href='
    ];

    foreach ($printFiles as $relPath => $expectedSubstring) {
        $fullPath = __DIR__ . '/../' . $relPath;
        sp_assert(file_exists($fullPath), "Printable file not found: $relPath");
        $content = file_get_contents($fullPath);
        sp_assert(strpos($content, $expectedSubstring) !== false, "File $relPath does not contain expected base-path declaration: $expectedSubstring");
    }

    // -------------------------------------------------------------------------
    // 9b. Path Containment & Sibling Traversal Security for Branding Assets
    // -------------------------------------------------------------------------
    echo "[Case 9b] Testing Safe Branding Asset Path Traversal & Containment...\n";
    require_once __DIR__ . '/../includes/app_context.php';

    // Direct traversal outside webroot must fall back to default
    $traversalAttempt = ['logo_path' => '../../../../windows/system32/cmd.exe'];
    sp_assert(getInstitutionLogo($traversalAttempt) === 'assets/img/scholaraims_logo.png', "Directory traversal attempt was not blocked.");

    // Sibling directory with shared prefix must fall back to default
    $siblingAttempt = ['logo_small_path' => '../scholaraims_evil/logo.png'];
    sp_assert(getInstitutionSmallLogo($siblingAttempt) === 'assets/img/scholaraims_logo.png', "Sibling directory prefix attack was not blocked.");

    // Valid asset fallback when file is missing from disk
    $missingAsset = ['favicon_path' => 'uploads/institutions/favicons/non_existent.ico'];
    sp_assert(getInstitutionFavicon($missingAsset) === 'assets/img/scholaraims_favicon.png', "Missing favicon did not fall back safely.");

    // -------------------------------------------------------------------------
    // 10. Summary
    // -------------------------------------------------------------------------
    echo "[Case 10] All 10 functional portal and printable assertions verified!\n";

} finally {
    // Teardown all test fixtures cleanly
    echo "Teardown: Purging test records...\n";
    if ($tenantA > 0) {
        $conn->query("DELETE hs FROM homework_submissions hs JOIN homework h ON hs.homework_id = h.id WHERE h.institution_id = {$tenantA}");
        $conn->query("DELETE FROM homework WHERE institution_id = {$tenantA}");
        $stmt = $conn->prepare('DELETE qq FROM quiz_questions qq JOIN quizzes q ON q.id=qq.quiz_id WHERE q.institution_id=?');
        $stmt->bind_param('i',$tenantA);
        $stmt->execute();
        $stmt->close();
        $conn->query("DELETE FROM quizzes WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM subjects WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM student_notifications WHERE student_id IN (SELECT id FROM students WHERE institution_id = {$tenantA})");
        $conn->query("DELETE FROM fee_invoices WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM global_attendance WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM reg_submissions WHERE session_id IN (SELECT id FROM academic_sessions WHERE institution_id = {$tenantA})");
        $conn->query("DELETE FROM students WHERE institution_id = {$tenantA}");
        $stmt = $conn->prepare('DELETE FROM academic_classes WHERE institution_id = ?');
        $stmt->bind_param('i',$tenantA);
        $stmt->execute();
        $stmt->close();
        $conn->query("DELETE FROM users WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM academic_sessions WHERE institution_id = {$tenantA}");
        $conn->query("DELETE FROM institutions WHERE id = {$tenantA}");
    }
    if ($tenantB > 0) {
        $conn->query("DELETE hs FROM homework_submissions hs JOIN homework h ON hs.homework_id = h.id WHERE h.institution_id = {$tenantB}");
        $conn->query("DELETE FROM homework WHERE institution_id = {$tenantB}");
        $stmt = $conn->prepare('DELETE qq FROM quiz_questions qq JOIN quizzes q ON q.id=qq.quiz_id WHERE q.institution_id=?');
        $stmt->bind_param('i',$tenantB);
        $stmt->execute();
        $stmt->close();
        $conn->query("DELETE FROM quizzes WHERE institution_id = {$tenantB}");
        $conn->query("DELETE FROM subjects WHERE institution_id = {$tenantB}");
        $conn->query("DELETE FROM student_notifications WHERE student_id IN (SELECT id FROM students WHERE institution_id = {$tenantB})");
        $conn->query("DELETE FROM fee_invoices WHERE institution_id = {$tenantB}");
        $conn->query("DELETE FROM global_attendance WHERE institution_id = {$tenantB}");
        $conn->query("DELETE FROM reg_submissions WHERE session_id IN (SELECT id FROM academic_sessions WHERE institution_id = {$tenantB})");
        $conn->query("DELETE FROM students WHERE institution_id = {$tenantB}");
        $stmt = $conn->prepare('DELETE FROM academic_classes WHERE institution_id = ?');
        $stmt->bind_param('i',$tenantB);
        $stmt->execute();
        $stmt->close();
        $conn->query("DELETE FROM users WHERE institution_id = {$tenantB}");
        $conn->query("DELETE FROM academic_sessions WHERE institution_id = {$tenantB}");
        $conn->query("DELETE FROM institutions WHERE id = {$tenantB}");
    }
    echo "Teardown complete with zero database residue.\n";
}

echo "=== All Phase 4.7 Portals & Printables Hardening Tests Passed! ===\n";
