<?php
/**
 * ScholarAIMS - Comprehensive Promotion Management & Service Layer Test
 * Verifies:
 * - PromotionService source & target configuration options
 * - Dynamic class-section mapping & validation
 * - Student preview filtering
 * - Promotion, Graduation (Alumni), and Re-admission workflows
 * - Foreign session rejection & security boundaries
 * - Audit logging in student_promotion_history & admin_logs
 * - URL routing and clean route mapping
 */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/PromotionService.php';
require_once __DIR__ . '/../includes/StudentService.php';
require_once __DIR__ . '/../includes/app_context.php';
require_once __DIR__ . '/../includes/url_helpers.php';

function pm_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException("PM TEST ASSERTION FAILED: " . $message);
    }
}

$suffix = 'PM_' . bin2hex(random_bytes(4));
$mainInstId = 0;
$foreignInstId = 0;
$createdInstIds = [];
$createdStudentIds = [];
$createdSessionIds = [];
$createdClassSectionIds = [];
$createdClassIds = [];
$createdDeptIds = [];
$createdTechIds = [];
$createdUserIds = [];

try {
    echo "Starting Promotion Management Test Suite ($suffix)...\n";

    // 1. Setup Test Institutions
    $inst1Name = 'DEV_TEST_Inst_1_' . $suffix;
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $email1 = 'inst1_' . $suffix . '@example.test';
    $stmt->bind_param('ss', $inst1Name, $email1);
    pm_assert($stmt->execute(), 'Failed to create main test institution');
    $mainInstId = (int)$stmt->insert_id;
    $createdInstIds[] = $mainInstId;
    $stmt->close();

    $adminEmail = 'admin@example.test';
    $passwordHash = password_hash('DEV_TEST_password', PASSWORD_DEFAULT);
    $stmt = $conn->prepare("INSERT INTO users (name, email, institution_id, password, role, is_verified) VALUES ('DEV_TEST Admin', ?, ?, ?, 'admin', 1)");
    $stmt->bind_param('sis', $adminEmail, $mainInstId, $passwordHash);
    pm_assert($stmt->execute(), 'Failed to create graduation audit actor');
    $createdUserIds[] = (int)$stmt->insert_id;
    $stmt->close();

    $inst2Name = 'DEV_TEST_Inst_2_' . $suffix;
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $email2 = 'inst2_' . $suffix . '@example.test';
    $stmt->bind_param('ss', $inst2Name, $email2);
    pm_assert($stmt->execute(), 'Failed to create foreign test institution');
    $foreignInstId = (int)$stmt->insert_id;
    $createdInstIds[] = $foreignInstId;
    $stmt->close();

    // 2. Setup Academic Sessions
    $sess2025Name = 'Session 2024-2025 ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, start_date, end_date, is_active) VALUES (?, ?, ?, '2024-09-01', '2025-06-30', 1)");
    $stmt->bind_param('iss', $mainInstId, $sess2025Name, $sess2025Name);
    pm_assert($stmt->execute(), 'Failed to create session 2025');
    $sess2025Id = (int)$stmt->insert_id;
    $createdSessionIds[] = $sess2025Id;
    $stmt->close();

    $sess2026Name = 'Session 2025-2026 ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, start_date, end_date, is_active) VALUES (?, ?, ?, '2025-09-01', '2026-06-30', 1)");
    $stmt->bind_param('iss', $mainInstId, $sess2026Name, $sess2026Name);
    pm_assert($stmt->execute(), 'Failed to create session 2026');
    $sess2026Id = (int)$stmt->insert_id;
    $createdSessionIds[] = $sess2026Id;
    $stmt->close();

    // Foreign session
    $foreignSessName = 'Foreign Session ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, start_date, end_date, is_active) VALUES (?, ?, ?, '2025-09-01', '2026-06-30', 1)");
    $stmt->bind_param('iss', $foreignInstId, $foreignSessName, $foreignSessName);
    pm_assert($stmt->execute(), 'Failed to create foreign session');
    $foreignSessId = (int)$stmt->insert_id;
    $createdSessionIds[] = $foreignSessId;
    $stmt->close();

    // Update active_session_id on main institution
    $conn->query("UPDATE institutions SET active_session_id = $sess2025Id WHERE id = $mainInstId");

    // 3. Configure Authoritative Classes & Sections in academic_class_sections
    $classGrade9 = 'Grade_9_' . $suffix;
    $classGrade10 = 'Grade_10_' . $suffix;
    $classNoSec = 'Diploma_' . $suffix;

    $stmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, ?, 1, 1, 1), (?, ?, 2, 2, 1)");
    $stmt->bind_param('isis', $mainInstId, $classGrade9, $mainInstId, $classGrade10);
    pm_assert($stmt->execute(), 'Failed to configure canonical promotion classes');
    $stmt->close();

    // Grade 9 has Sections A & B
    $stmt = $conn->prepare("INSERT INTO academic_class_sections (institution_id, class_name, section, is_active) VALUES (?, ?, 'A', 1), (?, ?, 'B', 1)");
    $stmt->bind_param('isis', $mainInstId, $classGrade9, $mainInstId, $classGrade9);
    pm_assert($stmt->execute(), 'Failed to configure Grade 9 sections');
    $stmt->close();

    // Grade 10 has Sections Green & Gold
    $stmt = $conn->prepare("INSERT INTO academic_class_sections (institution_id, class_name, section, is_active) VALUES (?, ?, 'Green', 1), (?, ?, 'Gold', 1)");
    $stmt->bind_param('isis', $mainInstId, $classGrade10, $mainInstId, $classGrade10);
    pm_assert($stmt->execute(), 'Failed to configure Grade 10 sections');
    $stmt->close();

    // Diploma has class in academic_classes with NO sections
    $stmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, is_active) VALUES (?, ?, 1)");
    $stmt->bind_param('is', $mainInstId, $classNoSec);
    pm_assert($stmt->execute(), 'Failed to configure Diploma class');
    $stmt->close();

    // 4. Create Department & Technology
    $deptName = 'DEV_DEPT_' . $suffix;
    $stmt = $conn->prepare("INSERT INTO departments (institution_id, name) VALUES (?, ?)");
    $stmt->bind_param('is', $mainInstId, $deptName);
    pm_assert($stmt->execute(), 'Failed to create department');
    $deptId = (int)$stmt->insert_id;
    $createdDeptIds[] = $deptId;
    $stmt->close();

    $techName = 'DEV_TECH_' . $suffix;
    $stmt = $conn->prepare("INSERT INTO technologies (dept_id, name, seat_capacity) VALUES (?, ?, 50)");
    $stmt->bind_param('is', $deptId, $techName);
    pm_assert($stmt->execute(), 'Failed to create technology');
    $techId = (int)$stmt->insert_id;
    $createdTechIds[] = $techId;
    $stmt->close();

    // 5. Instantiate Service
    $promoSvc = new PromotionService($conn, $mainInstId, $sess2025Id);

    // 6. Test Source Filters & Target Configuration
    echo "Testing source filter options (technologies JOIN departments)...\n";
    $sourceOpts = $promoSvc->getSourceFilterOptions();
    $sourceTechIds = array_column($sourceOpts['technologies'], 'id');
    $sourceTechNames = array_column($sourceOpts['technologies'], 'name');
    pm_assert(in_array($techId, $sourceTechIds, true), "Technology ID should be present in source options");
    pm_assert(in_array($techName, $sourceTechNames, true), "Technology Name should be present in source options");

    echo "Testing target configuration & cascading sections...\n";
    $targetOpts = $promoSvc->getTargetConfigOptions();
    pm_assert(in_array($classGrade9, $targetOpts['classes'], true), "Grade 9 should appear in target classes");
    pm_assert(in_array($classGrade10, $targetOpts['classes'], true), "Grade 10 should appear in target classes");
    pm_assert(in_array($classNoSec, $targetOpts['classes'], true), "Diploma should appear in target classes");

    // Sections for Grade 10
    $g10Sections = $promoSvc->getConfiguredSectionsForClass($classGrade10);
    pm_assert(count($g10Sections) === 2, "Grade 10 should have exactly 2 configured sections");
    pm_assert(in_array('Green', $g10Sections, true) && in_array('Gold', $g10Sections, true), "Grade 10 sections should be Green and Gold");

    // Sections for class with no configured sections
    $noSecSections = $promoSvc->getConfiguredSectionsForClass($classNoSec);
    pm_assert(empty($noSecSections), "Diploma class should have empty configured sections list");

    // 7. Create Test Students in Grade 9
    echo "Creating test students...\n";
    $studentService = new StudentService($conn, $mainInstId, $sess2025Id);

    $invalidAcademic = $studentService->addStudent([
        'roll_no' => 'R-INVALID-' . bin2hex(random_bytes(3)),
        'name' => 'Invalid Academic Test',
        'gender' => 'Other',
        'class_name' => $classGrade9,
        'section' => 'A',
        'department_id' => $deptId,
        'technology_id' => $techId,
        'session_id' => $sess2025Id,
        'previous_academic_record_status' => 'pending',
        'ssc_passing_year' => 'not-a-year',
    ], [], null, false, 'admin@example.test');
    pm_assert(
        ($invalidAcademic['status'] ?? '') === 'error'
            && str_contains((string)($invalidAcademic['message'] ?? ''), 'Passing year'),
        'New-student admission rejects an invalid academic passing year'
    );

    $roll1 = 'R1-' . bin2hex(random_bytes(3));
    $s1Res = $studentService->addStudent([
        'roll_no' => $roll1,
        'name' => 'Alice Test',
        'gender' => 'Female',
        'class_name' => $classGrade9,
        'section' => 'A',
        'department_id' => $deptId,
        'technology_id' => $techId,
        'session_id' => $sess2025Id
    ], [], null, false, 'admin@example.test');
    pm_assert($s1Res['status'] === 'success', "Failed to create student 1: " . ($s1Res['message'] ?? ''));

    $stmt = $conn->prepare("SELECT id FROM students WHERE institution_id = ? AND roll_no = ?");
    $stmt->bind_param('is', $mainInstId, $roll1);
    $stmt->execute();
    $s1Id = (int)$stmt->get_result()->fetch_assoc()['id'];
    $createdStudentIds[] = $s1Id;
    $stmt->close();

    $roll2 = 'R2-' . bin2hex(random_bytes(3));
    $s2Res = $studentService->addStudent([
        'roll_no' => $roll2,
        'name' => 'Bob Test',
        'gender' => 'Male',
        'class_name' => $classGrade9,
        'section' => 'A',
        'department_id' => $deptId,
        'technology_id' => $techId,
        'session_id' => $sess2025Id
    ], [], null, false, 'admin@example.test');
    pm_assert($s2Res['status'] === 'success', "Failed to create student 2: " . ($s2Res['message'] ?? ''));

    $stmt = $conn->prepare("SELECT id FROM students WHERE institution_id = ? AND roll_no = ?");
    $stmt->bind_param('is', $mainInstId, $roll2);
    $stmt->execute();
    $s2Id = (int)$stmt->get_result()->fetch_assoc()['id'];
    $createdStudentIds[] = $s2Id;
    $stmt->close();

    // 8. Test previewStudents
    echo "Testing previewStudents filter...\n";
    $preview = $promoSvc->previewStudents([
        'session_id' => $sess2025Id,
        'class_name' => $classGrade9,
        'section' => 'A',
        'status' => 'active'
    ]);
    pm_assert(count($preview) >= 2, "Preview should return at least our 2 created students");
    $previewIds = array_column($preview, 'id');
    pm_assert(in_array($s1Id, $previewIds, true), "Student 1 should be in preview list");
    pm_assert(in_array($s2Id, $previewIds, true), "Student 2 should be in preview list");

    echo "Testing previewStudents returns all matched students beyond 500...\n";
    $bulkStmt = $conn->prepare("
        INSERT INTO students (institution_id, roll_no, name, class_name, section, session_id, status, technology_id)
        VALUES (?, ?, ?, ?, 'A', ?, 'active', ?)
    ");
    pm_assert($bulkStmt !== false, 'Failed to prepare bulk student insert');
    $bulkAdmissionStmt = $conn->prepare("
        INSERT INTO student_admissions (
            institution_id, student_id, roll_number, admission_form_no,
            academic_session_id, department_id, technology_id, academic_class_id,
            class_name, section, admission_type, shift, status,
            admission_date, concession_type, legacy_source, legacy_import_key,
            remarks
        ) VALUES (?, ?, ?, '', ?, ?, ?, NULL, ?, 'A', 'regular', 'Morning', 'active', '2024-09-01', 'None', 'test', ?, 'Bulk preview cap regression')
    ");
    pm_assert($bulkAdmissionStmt !== false, 'Failed to prepare bulk admission insert');
    for ($i = 1; $i <= 501; $i++) {
        $bulkRoll = sprintf('R-BULK-%s-%03d', $suffix, $i);
        $bulkName = sprintf('Bulk Preview Student %03d', $i);
        $bulkStmt->bind_param('isssii', $mainInstId, $bulkRoll, $bulkName, $classGrade9, $sess2025Id, $techId);
        pm_assert($bulkStmt->execute(), "Failed to create bulk preview student $i");
        $bulkStudentId = (int)$bulkStmt->insert_id;
        $createdStudentIds[] = $bulkStudentId;
        $bulkKey = 'preview-cap:' . $bulkStudentId;
        $bulkAdmissionStmt->bind_param('iisiiiss', $mainInstId, $bulkStudentId, $bulkRoll, $sess2025Id, $deptId, $techId, $classGrade9, $bulkKey);
        pm_assert($bulkAdmissionStmt->execute(), "Failed to create bulk preview admission $i");
    }
    $bulkStmt->close();
    $bulkAdmissionStmt->close();

    $previewAll = $promoSvc->previewStudents([
        'session_id' => $sess2025Id,
        'class_name' => $classGrade9,
        'section' => 'A',
        'status' => 'active'
    ]);
    pm_assert(count($previewAll) >= 503, 'Preview must not be capped at 500 matched students');

    // 9. Validation Tests (Security & Boundaries)
    echo "Testing promotion validations...\n";

    // 9a. Empty students
    $errEmpty = $promoSvc->applyPromotion([], 'promote', $classGrade10, 'Green', $sess2026Id, 'admin@example.test');
    pm_assert($errEmpty['status'] === 'error', "Empty students should be rejected");

    // 9b. Foreign session rejection
    $errForeign = $promoSvc->applyPromotion([$s1Id], 'promote', $classGrade10, 'Green', $foreignSessId, 'admin@example.test');
    pm_assert($errForeign['status'] === 'error', "Foreign session should be rejected");
    pm_assert(stripos($errForeign['message'], 'Invalid target academic session') !== false, "Expected invalid target session message");

    // 9c. Missing target class
    $errNoClass = $promoSvc->applyPromotion([$s1Id], 'promote', '', '', $sess2026Id, 'admin@example.test');
    pm_assert($errNoClass['status'] === 'error', "Empty target class should be rejected");

    // 9d. Unconfigured class rejection (Strict verification: cannot be satisfied by legacy student data)
    $legacyClassName = 'Legacy_Only_Class_' . $suffix;
    // Create an old student record with this class name to verify fallback does NOT exist
    $legacyRoll = 'LEGACY-' . bin2hex(random_bytes(3));
    $conn->query("INSERT INTO students (institution_id, roll_no, name, class_name, section, session_id, status) VALUES ($mainInstId, '$legacyRoll', 'Legacy Student', '$legacyClassName', 'A', $sess2025Id, 'active')");
    $createdStudentIds[] = (int)$conn->insert_id;

    $errUnconfigClass = $promoSvc->applyPromotion([$s1Id], 'promote', $legacyClassName, '', $sess2026Id, 'admin@example.test');
    pm_assert($errUnconfigClass['status'] === 'error', "Target class '$legacyClassName' from student data only should be strictly rejected");
    pm_assert(stripos($errUnconfigClass['message'], "not configured in Classes & Sections") !== false, "Expected 'not configured in Classes & Sections' message");

    // 9d2. Test StudentService::bulkPromote delegates to PromotionService with strict rules
    $errDelegated = $studentService->bulkPromote([$s1Id], 'promote', $legacyClassName, '', $sess2026Id, 'admin@example.test');
    pm_assert($errDelegated['status'] === 'error', "Delegated bulkPromote should also strictly reject unconfigured target class");
    pm_assert(stripos($errDelegated['message'], "not configured in Classes & Sections") !== false, "Expected strict error from delegated bulkPromote");

    // 9e. Invalid section rejection for class with configured sections
    $errBadSec = $promoSvc->applyPromotion([$s1Id], 'promote', $classGrade10, 'Section_Z', $sess2026Id, 'admin@example.test');
    pm_assert($errBadSec['status'] === 'error', "Unconfigured section 'Section_Z' should be rejected for Grade 10");
    pm_assert(stripos($errBadSec['message'], 'not configured for class') !== false, "Expected section not configured message");

    // 9f. Rejection of hidden demo action (Issue 6)
    $errDemo = $promoSvc->applyPromotion([$s1Id], 'demo', $classGrade10, 'Green', $sess2026Id, 'admin@example.test');
    pm_assert($errDemo['status'] === 'error', "Hidden demo action must be rejected");
    pm_assert(stripos($errDemo['message'], 'Invalid promotion action type') !== false, "Expected 'Invalid promotion action type' error for demo");

    // 9g. Restricted role with empty tech IDs fails closed (Issue 1)
    echo "Testing restricted role with empty assigned technologies (fail-closed)...\n";
    $emptyOpts = $promoSvc->getSourceFilterOptions([], true);
    pm_assert(empty($emptyOpts['classes']), "Restricted role with empty tech IDs should receive 0 classes");
    pm_assert(empty($emptyOpts['sections']), "Restricted role with empty tech IDs should receive 0 sections");
    pm_assert(empty($emptyOpts['technologies']), "Restricted role with empty tech IDs should receive 0 technologies");

    $emptyPreview = $promoSvc->previewStudents([], [], true);
    pm_assert(empty($emptyPreview), "Restricted role with empty tech IDs should receive 0 preview students");

    $emptyHistory = $promoSvc->getPromotionHistory(50, [], true);
    pm_assert(empty($emptyHistory), "Restricted role with empty tech IDs should receive 0 history records");

    $emptyApply = $promoSvc->applyPromotion([$s1Id], 'promote', $classGrade10, 'Green', $sess2026Id, 'admin@example.test', [], true);
    pm_assert($emptyApply['status'] === 'error', "Restricted role with empty tech IDs should be rejected from applying promotion");
    pm_assert(stripos($emptyApply['message'], 'No assigned program access') !== false, "Expected 'No assigned program access' message");

    // 9h. Restricted role cannot preload tampered IDs outside assigned programs (Issue 3)
    echo "Testing restricted role tampered ID preload isolation...\n";
    $otherTechName = 'DEV_FOREIGN_TECH_' . $suffix;
    $stmt = $conn->prepare("INSERT INTO technologies (dept_id, name, seat_capacity) VALUES (?, ?, 50)");
    $stmt->bind_param('is', $deptId, $otherTechName);
    $stmt->execute();
    $otherTechId = (int)$stmt->insert_id;
    $createdTechIds[] = $otherTechId;
    $stmt->close();

    $rollOther = 'R-OTHER-' . bin2hex(random_bytes(3));
    $otherRes = $studentService->addStudent([
        'roll_no' => $rollOther,
        'name' => 'Foreign Tech Student',
        'gender' => 'Male',
        'class_name' => $classGrade9,
        'section' => 'A',
        'department_id' => $deptId,
        'technology_id' => $otherTechId,
        'session_id' => $sess2025Id
    ], [], null, false, 'admin@example.test');
    pm_assert($otherRes['status'] === 'success', "Failed to create foreign tech student");
    $stmt = $conn->prepare("SELECT id FROM students WHERE institution_id = ? AND roll_no = ?");
    $stmt->bind_param('is', $mainInstId, $rollOther);
    $stmt->execute();
    $otherSId = (int)$stmt->get_result()->fetch_assoc()['id'];
    $createdStudentIds[] = $otherSId;
    $stmt->close();

    $tamperedPreload = $promoSvc->getStudentsByIds([$otherSId], [$techId], true);
    pm_assert(empty($tamperedPreload), "Restricted user must NOT be able to preload student belonging to another technology");

    // 10. Promotion Workflow Execution (Student 1 -> Grade 10, Section Green, Session 2026)
    echo "Executing promotion for Student 1...\n";
    $promoRes = $promoSvc->applyPromotion([$s1Id], 'promote', $classGrade10, 'Green', $sess2026Id, 'admin@example.test');
    pm_assert($promoRes['status'] === 'success', "applyPromotion failed: " . ($promoRes['message'] ?? ''));

    // Verify DB update
    $stmt = $conn->prepare("SELECT class_name, section, session_id, status FROM students WHERE id = ?");
    $stmt->bind_param('i', $s1Id);
    $stmt->execute();
    $s1Record = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    pm_assert($s1Record['class_name'] === $classGrade10, "Student 1 class should now be Grade 10");
    pm_assert($s1Record['section'] === 'Green', "Student 1 section should now be Green");
    pm_assert((int)$s1Record['session_id'] === $sess2026Id, "Student 1 session should now be 2026");
    pm_assert($s1Record['status'] === 'active', "Student 1 status should be active");

    $admissionState = $conn->query("SELECT academic_session_id, status FROM student_admissions WHERE institution_id = {$mainInstId} AND student_id = {$s1Id} ORDER BY id")->fetch_all(MYSQLI_ASSOC);
    $activeAdmissions = array_values(array_filter($admissionState, static fn(array $row): bool => $row['status'] === 'active'));
    pm_assert(count($activeAdmissions) === 1 && (int)$activeAdmissions[0]['academic_session_id'] === $sess2026Id, 'Promotion leaves exactly one active admission in the target session');
    $sourceAdmissions = array_values(array_filter($admissionState, static fn(array $row): bool => (int)$row['academic_session_id'] === $sess2025Id));
    pm_assert(($sourceAdmissions[0]['status'] ?? '') === 'transferred', 'Promotion closes the source admission');
    $conn->begin_transaction();
    try {
        $close = $conn->prepare('UPDATE academic_sessions SET is_active=0 WHERE institution_id=? AND id=?');
        $close->bind_param('ii', $mainInstId, $sess2025Id);
        $close->execute();
        $close->close();
        $priorSession = ['session_id' => $sess2025Id, 'student_ids' => [$s1Id]];
        pm_assert(!$promoSvc->previewStudents($priorSession + ['status' => 'active']),
            'Active filter must exclude transferred admissions in the previous session');
        $historical = $promoSvc->previewStudents($priorSession + ['status' => 'all']);
        pm_assert(count($historical) === 1 && $historical[0]['status'] === 'transferred',
            'All statuses must preserve the original admission for historical review');
    } finally {
        $conn->rollback();
    }

    $stmt = $conn->prepare("SELECT COUNT(*) FROM student_promotion_history WHERE institution_id = ? AND student_id = ?");
    $stmt->bind_param('ii', $mainInstId, $s1Id);
    $stmt->execute();
    $s1HistoryCountBeforeNoop = (int)$stmt->get_result()->fetch_row()[0];
    $stmt->close();

    $noopPromoRes = $promoSvc->applyPromotion([$s1Id], 'promote', $classGrade10, 'Green', $sess2026Id, 'admin@example.test');
    pm_assert($noopPromoRes['status'] === 'success', "Repeated no-op promotion should return success without writing duplicate history");
    pm_assert((int)($noopPromoRes['count'] ?? -1) === 0, "Repeated no-op promotion should update 0 students");
    pm_assert((int)($noopPromoRes['no_op_count'] ?? 0) === 1, "Repeated no-op promotion should report 1 no-op");

    $stmt = $conn->prepare("SELECT COUNT(*) FROM student_promotion_history WHERE institution_id = ? AND student_id = ?");
    $stmt->bind_param('ii', $mainInstId, $s1Id);
    $stmt->execute();
    $s1HistoryCountAfterNoop = (int)$stmt->get_result()->fetch_row()[0];
    $stmt->close();
    pm_assert($s1HistoryCountAfterNoop === $s1HistoryCountBeforeNoop, "No-op promotion must not create duplicate history rows");

    // 11. Alumni Graduation Workflow (Student 2 -> Graduated)
    echo "Executing graduation for Student 2...\n";
    $gradRes = $promoSvc->applyPromotion([$s2Id], 'graduate', null, null, null, 'admin@example.test');
    pm_assert($gradRes['status'] === 'success', "applyPromotion graduate failed: " . ($gradRes['message'] ?? ''));

    $stmt = $conn->prepare("SELECT status FROM students WHERE id = ?");
    $stmt->bind_param('i', $s2Id);
    $stmt->execute();
    $s2Record = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    pm_assert($s2Record['status'] === 'graduated', "Student 2 status should now be graduated");

    // 12. Re-Admission Workflow (Student 2 -> Re-admitted to Grade 10, Section Gold, Session 2026)
    echo "Executing re-admission for Student 2...\n";
    $readmitRes = $promoSvc->applyPromotion([$s2Id], 'readmit', $classGrade10, 'Gold', $sess2026Id, 'admin@example.test');
    pm_assert($readmitRes['status'] === 'success', "applyPromotion readmit failed: " . ($readmitRes['message'] ?? ''));

    $stmt = $conn->prepare("SELECT class_name, section, session_id, status FROM students WHERE id = ?");
    $stmt->bind_param('i', $s2Id);
    $stmt->execute();
    $s2Record = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    pm_assert($s2Record['class_name'] === $classGrade10, "Student 2 class should now be Grade 10");
    pm_assert($s2Record['section'] === 'Gold', "Student 2 section should now be Gold");
    pm_assert((int)$s2Record['session_id'] === $sess2026Id, "Student 2 session should now be 2026");
    pm_assert($s2Record['status'] === 'active', "Student 2 status should be active after re-admission");

    // 13. Audit History & Logs Verification
    echo "Verifying promotion history & audit logs...\n";
    $history = $promoSvc->getPromotionHistory(50);
    pm_assert(!empty($history), "getPromotionHistory should return records");

    $historyStudentIds = array_column($history, 'student_id');
    pm_assert(in_array($s1Id, $historyStudentIds, true), "Student 1 history record should exist");
    pm_assert(in_array($s2Id, $historyStudentIds, true), "Student 2 history record should exist");

    // Verify admin_logs table contains STUDENT_BULK_PROMOTE
    $stmt = $conn->prepare("SELECT COUNT(*) FROM admin_logs WHERE institution_id = ? AND action = 'STUDENT_BULK_PROMOTE'");
    $stmt->bind_param('i', $mainInstId);
    $stmt->execute();
    $logCount = (int)$stmt->get_result()->fetch_row()[0];
    $stmt->close();
    pm_assert($logCount >= 3, "admin_logs should have at least 3 promotion log entries");

    // 13b. History remains visible after student row is deleted for both unrestricted and scoped restricted roles (Issue 3 / Finding 3)
    echo "Testing promotion history persistence after student deletion with program filtering...\n";
    $conn->query("DELETE FROM student_admission_status_history WHERE student_id = $s2Id");
    $conn->query("DELETE FROM student_admission_roll_history WHERE student_id = $s2Id");
    $conn->query("DELETE FROM student_admission_refunds WHERE student_id = $s2Id");
    $conn->query("DELETE FROM student_admissions WHERE student_id = $s2Id");
    $delRes = $conn->query("DELETE FROM students WHERE id = $s2Id");
    pm_assert($delRes && $conn->affected_rows > 0, "Student 2 row should be successfully deleted from students table");
    $createdStudentIds = array_values(array_diff($createdStudentIds, [$s2Id]));

    // 13b-1. Unrestricted / admin access to deleted student history
    $historyAfterDel = $promoSvc->getPromotionHistory(50);
    $deletedHistoryRecord = null;
    foreach ($historyAfterDel as $h) {
        if ((int)$h['student_id'] === $s2Id) {
            $deletedHistoryRecord = $h;
            break;
        }
    }
    pm_assert($deletedHistoryRecord !== null, "Promotion history record for deleted student must remain visible to unrestricted admin");
    pm_assert($deletedHistoryRecord['student_name'] === 'Deleted Student', "Deleted student name should fallback to 'Deleted Student', got '{$deletedHistoryRecord['student_name']}'");
    pm_assert($deletedHistoryRecord['roll_no'] === '-', "Deleted student roll_no should fallback to '-', got '{$deletedHistoryRecord['roll_no']}'");

    // 13b-2. Restricted user assigned to Student 2's program ($techId) MUST see the deleted student record
    $historyRestrictedAllowed = $promoSvc->getPromotionHistory(50, [$techId], true);
    $allowedDeletedRecord = null;
    foreach ($historyRestrictedAllowed as $h) {
        if ((int)$h['student_id'] === $s2Id) {
            $allowedDeletedRecord = $h;
            break;
        }
    }
    pm_assert($allowedDeletedRecord !== null, "Promotion history record for deleted student must be visible to restricted user assigned to student's program ($techId)");
    pm_assert($allowedDeletedRecord['student_name'] === 'Deleted Student', "Deleted student name for restricted permitted user should be 'Deleted Student'");

    // 13b-3. Restricted user NOT assigned to Student 2's program ($otherTechId) must NOT see the deleted student record
    $historyRestrictedDenied = $promoSvc->getPromotionHistory(50, [$otherTechId], true);
    $deniedDeletedRecord = null;
    foreach ($historyRestrictedDenied as $h) {
        if ((int)$h['student_id'] === $s2Id) {
            $deniedDeletedRecord = $h;
            break;
        }
    }
    pm_assert($deniedDeletedRecord === null, "Promotion history record for deleted student must NOT be visible to restricted user assigned only to other program ($otherTechId)");

    // 13b-4. Restricted user with no assigned programs must fail-closed (0 history records)
    $historyRestrictedEmpty = $promoSvc->getPromotionHistory(50, [], true);
    pm_assert(empty($historyRestrictedEmpty), "Restricted user with empty assigned programs must receive empty history");

    // 14. URL & Clean Route Verification
    echo "Verifying clean route helper...\n";
    $route = getCleanModuleRoute('promotion_management.php');
    pm_assert($route === 'promotion-management', "Clean module route for promotion_management.php should be 'promotion-management', got '$route'");

    // 15. Permission Boundary Test (Plain students permission cannot access promotion management)
    echo "Testing permission boundary: plain 'students' permission denied promotion access...\n";
    $_SESSION['role'] = 'teacher';
    $_SESSION['permissions'] = ['students'];
    $_SESSION['perms_refresh_time'] = time() + 3600;

    $hasAccess = checkPermission('promotion_management') || in_array($_SESSION['role'], ['admin', 'super_admin'], true);
    pm_assert($hasAccess === false, "User with only 'students' permission must NOT be granted promotion management access");

    $_SESSION['permissions'] = ['students', 'promotion_management'];
    $hasAccessWithPerm = checkPermission('promotion_management') || in_array($_SESSION['role'], ['admin', 'super_admin'], true);
    pm_assert($hasAccessWithPerm === true, "User with 'promotion_management' permission should have promotion access");

    // 16. Custom Role & Program Restriction Scoping Test (Finding 1 & 4)
    echo "Testing custom role scoping and program restrictions...\n";
    $customRole = 'academic_officer';
    $isCustomAdmin = in_array($customRole, ['admin', 'super_admin', 'owner'], true);
    $isCustomRestricted = !$isCustomAdmin;
    pm_assert($isCustomRestricted === true, "Custom role '$customRole' must be classified as restricted");

    // Custom role with promotion_management permission but NO assigned programs -> fail closed
    $aoEmptyOptions = $promoSvc->getSourceFilterOptions([], $isCustomRestricted);
    pm_assert(empty($aoEmptyOptions['classes']), "Custom role with empty programs gets 0 classes");
    pm_assert(empty($aoEmptyOptions['sections']), "Custom role with empty programs gets 0 sections");
    pm_assert(empty($aoEmptyOptions['technologies']), "Custom role with empty programs gets 0 technologies");

    $aoEmptyPreview = $promoSvc->previewStudents([], [], $isCustomRestricted);
    pm_assert(empty($aoEmptyPreview), "Custom role with empty programs gets 0 preview students");

    $aoEmptyHistory = $promoSvc->getPromotionHistory(50, [], $isCustomRestricted);
    pm_assert(empty($aoEmptyHistory), "Custom role with empty programs gets 0 history");

    $aoEmptyApply = $promoSvc->applyPromotion([$s1Id], 'promote', $classGrade10, 'Green', $sess2026Id, 'ao@example.test', [], $isCustomRestricted);
    pm_assert($aoEmptyApply['status'] === 'error', "Custom role with empty programs must be rejected from applying promotion");

    // Custom role with assigned program [$techId]:
    // Can preview students from $techId (Student 1 is now in Grade 10, Session 2026), but cannot see student from foreign program ($otherSId)
    $aoScopedPreview = $promoSvc->previewStudents([
        'session_id' => $sess2026Id,
        'class_name' => $classGrade10
    ], [$techId], $isCustomRestricted);
    $aoScopedIds = array_column($aoScopedPreview, 'id');
    pm_assert(in_array($s1Id, $aoScopedIds, true), "Custom role must see student from assigned program ($techId) in preview");

    // All-students preview scoped to [$techId] must NOT include foreign tech student ($otherSId)
    $aoAllPreview = $promoSvc->previewStudents([], [$techId], $isCustomRestricted);
    $aoAllIds = array_column($aoAllPreview, 'id');
    pm_assert(!in_array($otherSId, $aoAllIds, true), "Custom role must NOT see student from foreign program ($otherTechId) in preview");

    // Custom role attempting to promote a student from foreign technology must fail
    $foreignPromoAttempt = $promoSvc->applyPromotion(
        [$otherSId],
        'promote',
        $classGrade10,
        'Green',
        $sess2026Id,
        'ao@example.test',
        [$techId],
        $isCustomRestricted
    );
    pm_assert($foreignPromoAttempt['status'] === 'error', "Custom role must NOT be able to promote student outside assigned programs");

    echo "\n>>> ALL PROMOTION MANAGEMENT TESTS PASSED (16/16) <<<\n";
} finally {
    // Teardown
    echo "Cleaning up test records...\n";
    if (!empty($mainInstId)) {
        $conn->query("DELETE FROM student_promotion_history WHERE institution_id = $mainInstId");
    }
    if (!empty($createdStudentIds)) {
        $in = implode(',', array_map('intval', $createdStudentIds));
        $conn->query("DELETE FROM student_promotion_history WHERE student_id IN ($in)");
        $conn->query("DELETE FROM student_admission_status_history WHERE student_id IN ($in)");
        $conn->query("DELETE FROM student_admission_roll_history WHERE student_id IN ($in)");
        $conn->query("DELETE FROM student_admission_refunds WHERE student_id IN ($in)");
        $conn->query("DELETE FROM student_admissions WHERE student_id IN ($in)");
        $conn->query("DELETE FROM students WHERE id IN ($in)");
    }
    if (!empty($mainInstId)) {
        $conn->query("DELETE FROM audit_events WHERE institution_id = $mainInstId");
        $conn->query("DELETE FROM admin_logs WHERE institution_id = $mainInstId");
        $conn->query("DELETE FROM academic_class_sections WHERE institution_id = $mainInstId");
        $conn->query("DELETE FROM academic_classes WHERE institution_id = $mainInstId");
    }
    if (!empty($createdUserIds)) {
        $in = implode(',', array_map('intval', $createdUserIds));
        $conn->query("DELETE FROM users WHERE id IN ($in)");
    }
    if (!empty($createdTechIds)) {
        $in = implode(',', array_map('intval', $createdTechIds));
        $conn->query("DELETE FROM technologies WHERE id IN ($in)");
    }
    if (!empty($createdDeptIds)) {
        $in = implode(',', array_map('intval', $createdDeptIds));
        $conn->query("DELETE FROM departments WHERE id IN ($in)");
    }
    if (!empty($createdSessionIds)) {
        $in = implode(',', array_map('intval', $createdSessionIds));
        $conn->query("DELETE FROM academic_sessions WHERE id IN ($in)");
    }
    if (!empty($createdInstIds)) {
        $in = implode(',', array_map('intval', $createdInstIds));
        $conn->query("DELETE FROM institutions WHERE id IN ($in)");
    }
}
