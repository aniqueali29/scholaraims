<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/StudentService.php';
require_once __DIR__ . '/../includes/PerformanceService.php';

function promote_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionIds = [];
$sessionIds = [];
$departmentIds = [];
$technologyIds = [];
$studentIds = [];
$exitCode = 0;

try {
    // 1. Create main institution
    $mainInstName = 'DEV_TEST Promote Inst ' . $suffix;
    $mainInstEmail = 'dev-promote-' . strtolower($suffix) . '@example.invalid';
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $stmt->bind_param('ss', $mainInstName, $mainInstEmail);
    promote_assert($stmt->execute(), 'Failed to create main test institution');
    $mainInstId = (int)$stmt->insert_id;
    $institutionIds[] = $mainInstId;
    $stmt->close();

    // 2. Create foreign institution
    $foreignInstName = 'DEV_TEST Foreign Inst ' . $suffix;
    $foreignInstEmail = 'dev-foreign-p-' . strtolower($suffix) . '@example.invalid';
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $stmt->bind_param('ss', $foreignInstName, $foreignInstEmail);
    promote_assert($stmt->execute(), 'Failed to create foreign test institution');
    $foreignInstId = (int)$stmt->insert_id;
    $institutionIds[] = $foreignInstId;
    $stmt->close();

    // 3. Create two academic sessions in main institution: 2025 and 2026
    $sess1Name = 'DEV_TEST Session 2025 ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
    $stmt->bind_param('iss', $mainInstId, $sess1Name, $sess1Name);
    promote_assert($stmt->execute(), 'Failed to create 2025 session');
    $sess2025Id = (int)$stmt->insert_id;
    $sessionIds[] = $sess2025Id;
    $stmt->close();

    $sess2Name = 'DEV_TEST Session 2026 ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 0)");
    $stmt->bind_param('iss', $mainInstId, $sess2Name, $sess2Name);
    promote_assert($stmt->execute(), 'Failed to create 2026 session');
    $sess2026Id = (int)$stmt->insert_id;
    $sessionIds[] = $sess2026Id;
    $stmt->close();

    // 3b. Create academic session in foreign institution
    $foreignSessName = 'DEV_TEST Foreign Session ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
    $stmt->bind_param('iss', $foreignInstId, $foreignSessName, $foreignSessName);
    promote_assert($stmt->execute(), 'Failed to create foreign session');
    $foreignSessId = (int)$stmt->insert_id;
    $sessionIds[] = $foreignSessId;
    $stmt->close();

    // 4. Create department and technology
    $deptName = 'DEV_TEST Dept ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO departments (institution_id, name) VALUES (?, ?)");
    $stmt->bind_param('is', $mainInstId, $deptName);
    promote_assert($stmt->execute(), 'Failed to create department');
    $deptId = (int)$stmt->insert_id;
    $departmentIds[] = $deptId;
    $stmt->close();

    $techName = 'DEV_TEST Tech ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO technologies (dept_id, name, seat_capacity) VALUES (?, ?, 50)");
    $stmt->bind_param('is', $deptId, $techName);
    promote_assert($stmt->execute(), 'Failed to create technology');
    $techId = (int)$stmt->insert_id;
    $technologyIds[] = $techId;
    $stmt->close();

    // 5. Configure Authoritative Classes & Sections & create 2 test students in 2025 session
    $class1 = 'DEV_Class_1_' . $suffix;
    $class2 = 'DEV_Class_2_' . $suffix;
    $stmt=$conn->prepare('INSERT INTO academic_classes (institution_id,class_name,academic_year_no,sequence_no,is_active) VALUES (?,?,1,1,1),(?,?,2,2,1)');
    $stmt->bind_param('isis',$mainInstId,$class1,$mainInstId,$class2);
    $stmt->execute();
    $stmt->close();
    $actor='DEV_TEST_registrar_'.$suffix.'@example.invalid';
    $stmt=$conn->prepare("INSERT INTO users(institution_id,name,username,email,password,role,is_verified) VALUES (?,'DEV_TEST Registrar',?,?,?,'admin',1)");
    $password=password_hash(bin2hex(random_bytes(24)),PASSWORD_DEFAULT);
    $stmt->bind_param('isss',$mainInstId,$actor,$actor,$password);
    $stmt->execute();
    $stmt->close();

    $cStmt = $conn->prepare("INSERT INTO academic_class_sections (institution_id, class_name, section, is_active) VALUES (?, ?, 'A', 1), (?, ?, 'C', 1), (?, ?, 'A', 1), (?, ?, 'B', 1)");
    $cStmt->bind_param('isisisis', $mainInstId, $class1, $mainInstId, $class1, $mainInstId, $class2, $mainInstId, $class2);
    $cStmt->execute();
    $cStmt->close();

    $service = new StudentService($conn, $mainInstId, $sess2025Id);

    $roll1 = 'ROL1-' . $suffix;
    $res1 = $service->addStudent([
        'roll_no' => $roll1,
        'name' => 'Student One Test',
        'gender' => 'Male',
        'class_name' => $class1,
        'section' => 'A',
        'department_id' => $deptId,
        'technology_id' => $techId,
        'session_id' => $sess2025Id,
    ], [], null, false, $actor);
    promote_assert(($res1['status'] ?? '') === 'success', 'Failed to create student 1: ' . ($res1['message'] ?? ''));

    $stmt = $conn->prepare("SELECT id FROM students WHERE institution_id = ? AND roll_no = ?");
    $stmt->bind_param('is', $mainInstId, $roll1);
    $stmt->execute();
    $s1Id = (int)$stmt->get_result()->fetch_assoc()['id'];
    $studentIds[] = $s1Id;
    $stmt->close();

    $roll2 = 'ROL2-' . $suffix;
    $res2 = $service->addStudent([
        'roll_no' => $roll2,
        'name' => 'Student Two Test',
        'gender' => 'Female',
        'class_name' => $class1,
        'section' => 'A',
        'department_id' => $deptId,
        'technology_id' => $techId,
        'session_id' => $sess2025Id,
    ], [], null, false, $actor);
    promote_assert(($res2['status'] ?? '') === 'success', 'Failed to create student 2: ' . ($res2['message'] ?? ''));

    $stmt = $conn->prepare("SELECT id FROM students WHERE institution_id = ? AND roll_no = ?");
    $stmt->bind_param('is', $mainInstId, $roll2);
    $stmt->execute();
    $s2Id = (int)$stmt->get_result()->fetch_assoc()['id'];
    $studentIds[] = $s2Id;
    $stmt->close();

    // Open the next session only after both students have registered.
    $stmt=$conn->prepare('UPDATE academic_sessions SET is_active=(id=?) WHERE institution_id=? AND id IN (?,?)');
    $stmt->bind_param('iiii',$sess2026Id,$mainInstId,$sess2025Id,$sess2026Id);
    promote_assert($stmt->execute() && $stmt->affected_rows===2,'Session rollover failed');
    $stmt->close();
    // 6. Execute bulk promote:
    // 6a. Negative test: Foreign session rejection guard (P1)
    $foreignPromoRes = $service->bulkPromote([$s1Id], 'promote', $class2, 'B', $foreignSessId, $actor);
    promote_assert(($foreignPromoRes['status'] ?? '') === 'error', 'bulkPromote unexpectedly allowed foreign academic session');
    promote_assert(stripos($foreignPromoRes['message'] ?? '', 'Invalid target academic session') !== false, 'Expected invalid target session error message');

    // 6b. Promote Student 1 to class2, section B, Session 2026
    $promoteRes = $service->bulkPromote([$s1Id], 'promote', $class2, 'B', $sess2026Id, $actor);
    promote_assert(($promoteRes['status'] ?? '') === 'success', 'bulkPromote failed for student 1: ' . ($promoteRes['message'] ?? ''));

    // 6c. Graduate Student 2
    $gradRes = $service->bulkPromote([$s2Id], 'graduate', null, null, null, $actor);
    promote_assert(($gradRes['status'] ?? '') === 'success', 'bulkPromote graduate failed for student 2: ' . ($gradRes['message'] ?? ''));

    // 6d. Re-admit Student 2 into class1, section C, Session 2026 (P2)
    $readmitRes = $service->bulkPromote([$s2Id], 'readmit', $class1, 'C', $sess2026Id, $actor);
    promote_assert(($readmitRes['status'] ?? '') === 'success', 'bulkPromote readmit failed for student 2: ' . ($readmitRes['message'] ?? ''));

    // 7. Verify updated records in database
    $stmt = $conn->prepare("SELECT class_name, section, session_id, status FROM students WHERE id = ?");
    $stmt->bind_param('i', $s1Id);
    $stmt->execute();
    $s1Data = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    promote_assert($s1Data['class_name'] === $class2, "Student 1 class_name expected '$class2', got '{$s1Data['class_name']}'");
    promote_assert($s1Data['section'] === 'B', "Student 1 section expected 'B', got '{$s1Data['section']}'");
    promote_assert((int)$s1Data['session_id'] === $sess2026Id, "Student 1 session_id expected $sess2026Id, got {$s1Data['session_id']}");
    promote_assert($s1Data['status'] === 'active', "Student 1 status expected 'active', got '{$s1Data['status']}'");

    $stmt = $conn->prepare("SELECT class_name, section, session_id, status FROM students WHERE id = ?");
    $stmt->bind_param('i', $s2Id);
    $stmt->execute();
    $s2Data = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    promote_assert($s2Data['status'] === 'active', "Re-admitted Student 2 status expected 'active', got '{$s2Data['status']}'");
    promote_assert($s2Data['class_name'] === $class1, "Re-admitted Student 2 class_name expected '$class1', got '{$s2Data['class_name']}'");
    promote_assert($s2Data['section'] === 'C', "Re-admitted Student 2 section expected 'C', got '{$s2Data['section']}'");
    promote_assert((int)$s2Data['session_id'] === $sess2026Id, "Re-admitted Student 2 session_id expected $sess2026Id, got {$s2Data['session_id']}");

    // 8. Verify promotion history
    $history = $service->getPromotionHistory(false, null);
    $hStudent1 = array_values(array_filter($history, fn($h) => (int)$h['student_id'] === $s1Id));
    promote_assert(count($hStudent1) === 1, "Expected 1 promotion history entry for Student 1");
    promote_assert($hStudent1[0]['from_class'] === $class1, "History from_class expected '$class1'");
    promote_assert($hStudent1[0]['to_class'] === $class2, "History to_class expected '$class2'");
    promote_assert($hStudent1[0]['action_type'] === 'promote', "History action_type expected 'promote', got '" . ($hStudent1[0]['action_type'] ?? 'null') . "'");

    $hStudent2Grad = array_values(array_filter($history, fn($h) => (int)$h['student_id'] === $s2Id && $h['action_type'] === 'graduate'));
    promote_assert(count($hStudent2Grad) === 1, "Expected 1 'graduate' promotion history entry for Student 2");

    $hStudent2Readmit = array_values(array_filter($history, fn($h) => (int)$h['student_id'] === $s2Id && $h['action_type'] === 'readmit'));
    promote_assert(count($hStudent2Readmit) === 1, "Expected 1 'readmit' promotion history entry for Student 2");
    promote_assert($hStudent2Readmit[0]['to_class'] === $class1, "Re-admit history to_class expected '$class1'");
    promote_assert($hStudent2Readmit[0]['to_section'] === 'C', "Re-admit history to_section expected 'C'");

    // 9. Verify getStudent360Profile for promoted student
    $profile = $service->getStudent360Profile($s1Id);
    promote_assert(($profile['found'] ?? false) === true, "Student 360 profile not found for promoted student");
    promote_assert(($profile['student']['class_name'] ?? '') === $class2, "Dossier class_name expected '$class2', got '" . ($profile['student']['class_name'] ?? '') . "'");
    promote_assert((int)($profile['student']['session_id'] ?? 0) === $sess2026Id, "Dossier session_id expected $sess2026Id, got " . ($profile['student']['session_id'] ?? 0));
    promote_assert(($profile['student']['session_name'] ?? '') === $sess2Name, "Dossier session_name expected '$sess2Name', got '" . ($profile['student']['session_name'] ?? '') . "'");

    $performanceDossier = PerformanceService::getStudentPerformanceDossier($conn, $s1Id, $mainInstId);
    promote_assert(($performanceDossier['student']['class_name'] ?? '') === $class2, "Performance dossier class_name expected '$class2', got '" . ($performanceDossier['student']['class_name'] ?? '') . "'");
    promote_assert((int)($performanceDossier['student']['session_id'] ?? 0) === $sess2026Id, "Performance dossier session_id expected $sess2026Id, got " . ($performanceDossier['student']['session_id'] ?? 0));

    $snapshot = PerformanceService::getStudentPerformanceSnapshot($conn, $mainInstId, $s1Id, [], true);
    promote_assert(($snapshot['success'] ?? false) === true, 'Performance snapshot failed for promoted student');
    promote_assert(($snapshot['data']['student']['class_name'] ?? '') === $class2, "Performance snapshot class_name expected '$class2', got '" . ($snapshot['data']['student']['class_name'] ?? '') . "'");
    promote_assert(($snapshot['data']['student']['section'] ?? '') === 'B', "Performance snapshot section expected 'B', got '" . ($snapshot['data']['student']['section'] ?? '') . "'");

    // 10. Tenant isolation: foreign institution cannot read Student 1 dossier or history
    $foreignService = new StudentService($conn, $foreignInstId, null);
    $foreignProfile = $foreignService->getStudent360Profile($s1Id);
    promote_assert(($foreignProfile['found'] ?? true) === false, "Foreign institution unexpectedly loaded Student 1 360 profile");

    $foreignHistory = $foreignService->getPromotionHistory(false, null);
    $foreignLeaked = array_filter($foreignHistory, fn($h) => (int)$h['student_id'] === $s1Id);
    promote_assert(empty($foreignLeaked), "Foreign institution unexpectedly leaked Student 1 promotion history");

    echo "Student promotion, session transition, and 360 dossier checks passed successfully.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: " . $e->getMessage() . "\n");
    $exitCode = 1;
} finally {
    if (!empty($studentIds)) {
        $in = implode(',', array_map('intval', $studentIds));
        $conn->query("DELETE FROM student_promotion_history WHERE student_id IN ($in)");
        $conn->query("DELETE FROM students WHERE id IN ($in)");
    }
    if (!empty($technologyIds)) {
        $in = implode(',', array_map('intval', $technologyIds));
        $conn->query("DELETE FROM technologies WHERE id IN ($in)");
    }
    if (!empty($departmentIds)) {
        $in = implode(',', array_map('intval', $departmentIds));
        $conn->query("DELETE FROM departments WHERE id IN ($in)");
    }
    if (!empty($sessionIds)) {
        $in = implode(',', array_map('intval', $sessionIds));
        $conn->query("DELETE FROM academic_sessions WHERE id IN ($in)");
    }
    if ($mainInstId > 0) {
        $stmt=$conn->prepare('DELETE FROM users WHERE institution_id=? AND email=?');
        $stmt->bind_param('is',$mainInstId,$actor);
        $stmt->execute();
        $stmt->close();
        $conn->query("DELETE FROM academic_class_sections WHERE institution_id = $mainInstId AND class_name LIKE 'DEV_Class_%'");
        $conn->query("DELETE FROM academic_classes WHERE institution_id = $mainInstId AND class_name LIKE 'DEV_Class_%'");
    }
    if (!empty($institutionIds)) {
        $in = implode(',', array_map('intval', $institutionIds));
        $conn->query("DELETE FROM institutions WHERE id IN ($in)");
        $conn->query("DELETE FROM admin_logs WHERE institution_id IN ($in)");
    }
}

exit($exitCode);
