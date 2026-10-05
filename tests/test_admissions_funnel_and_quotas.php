<?php
/**
 * Test Suite: Admissions Funnel Analytics, Program Seat Quota Tracking, & Document Review
 * ScholarAIMS v4.3.0
 */
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AdmissionsService.php';
require_once __DIR__ . '/../includes/DepartmentService.php';

$institutionId = 1;
$activeSessionId = 1;
$runId = time() . mt_rand(100, 999);
$adminEmail = "dev_test_admissions_admin_{$runId}@test.invalid";

echo "=== Starting Admissions Funnel & Seat Quota Test Suite ===\n";

$admissionsService = new AdmissionsService($conn, $institutionId, $activeSessionId);

$createdDeptId = 0;
$createdTechId = 0;
$createdConcTechId = 0;
$createdInst2Id = 0;
$createdInst2SessId = 0;
$createdInst2DeptId = 0;
$createdInst2TechId = 0;
$createdSessionId = 0;
$createdSubIds = [];
$createdStudentIds = [];
$createdUserIds = [];

try {
    // Authorization must come from a real tenant-scoped user, never an email prefix.
    $adminPassword = password_hash('DEV_TEST_Only_123!', PASSWORD_DEFAULT);
    $adminName = 'DEV_TEST Admissions Admin';
    $adminRole = 'admin';
    $adminStmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role, is_verified) VALUES (?, ?, ?, ?, ?, 1)");
    $adminStmt->bind_param('issss', $institutionId, $adminName, $adminEmail, $adminPassword, $adminRole);
    assert($adminStmt->execute(), 'Failed to create admissions admin fixture');
    $createdUserIds[] = (int)$conn->insert_id;
    $adminStmt->close();

    // 1. Create isolated test session
    $sessCode = 'DEV_TEST_SESS_' . time();
    $conn->query("INSERT INTO academic_sessions (institution_id, name, start_date, end_date, is_active) VALUES ($institutionId, '$sessCode', '2026-01-01', '2026-12-31', 1)");
    $createdSessionId = (int)$conn->insert_id;
    assert($createdSessionId > 0, "Failed to create test session");
    echo "[PASS] Test academic session created (ID: $createdSessionId)\n";

    // 2. Create test department & technology with seat capacity = 2
    $deptCode = 'DEV_TEST_DPT_' . time();
    $deptRes = DepartmentService::addDepartment($conn, $institutionId, $deptCode, null, 'Test Dept Desc', $adminEmail);
    assert(($deptRes['status'] ?? '') === 'success' && !empty($deptRes['id']), "Failed to create test department: " . ($deptRes['message'] ?? ''));
    $createdDeptId = (int)$deptRes['id'];

    $techRes = DepartmentService::addTechnology($conn, $institutionId, $createdDeptId, 'DEV_TEST_CS_TECH_' . time(), null, 'Test Tech Desc', $adminEmail, 2);
    assert(($techRes['status'] ?? '') === 'success' && !empty($techRes['id']), "Failed to create test technology with seat capacity: " . ($techRes['message'] ?? ''));
    $createdTechId = (int)$techRes['id'];
    echo "[PASS] Test program created with seat_capacity = 2 (Tech ID: $createdTechId)\n";

    // Verify DepartmentService retrieves seat_capacity
    $deptsData = DepartmentService::getDepartmentsData($conn, $institutionId);
    $foundTech = null;
    foreach ($deptsData['departments'] as $d) {
        if ((int)$d['id'] === $createdDeptId) {
            foreach ($d['technologies'] as $t) {
                if ((int)$t['id'] === $createdTechId) {
                    $foundTech = $t;
                    break;
                }
            }
        }
    }
    assert($foundTech !== null && (int)$foundTech['seat_capacity'] === 2, "DepartmentService did not return correct seat_capacity");
    assert((int)$foundTech['occupancy'] === 0 && (int)$foundTech['available_seats'] === 2, "DepartmentService capacity snapshot does not match the authoritative service");
    echo "[PASS] DepartmentService returns seat_capacity = 2\n";

    // 3. Initial Program Seat Quota check
    $quotas = $admissionsService->getProgramSeatQuotas($createdSessionId);
    $ourQuota = null;
    foreach ($quotas as $q) {
        if ((int)$q['technology_id'] === $createdTechId) {
            $ourQuota = $q;
            break;
        }
    }
    assert($ourQuota !== null, "Program not found in getProgramSeatQuotas");
    assert((int)$ourQuota['seat_capacity'] === 2, "Expected seat capacity 2");
    assert((int)$ourQuota['allocated_seats'] === 0, "Expected allocated seats 0");
    assert((int)$ourQuota['available_seats'] === 2, "Expected available seats 2");
    assert($ourQuota['is_at_capacity'] === false, "Program should not be at capacity");
    echo "[PASS] Initial quota check verified (2 seats available, 0 allocated)\n";

    // 4. Create 3 test admission applications
    for ($i = 1; $i <= 3; $i++) {
        $subRef = "REF_{$runId}_{$i}";
        $okSub = $conn->query("INSERT INTO reg_submissions (session_id, reference_id, status, document_status, technology_id, created_at) 
                      VALUES ($createdSessionId, '$subRef', 'pending', 'pending', $createdTechId, CURRENT_TIMESTAMP)");
        assert($okSub === true, "Failed to insert test submission: " . $conn->error);
        $subId = (int)$conn->insert_id;
        assert($subId > 0, "Failed to get submission insert_id");
        $createdSubIds[] = $subId;

        // Add submission field data with documents and candidate info
        $conn->query("INSERT INTO reg_submission_data (submission_id, field_name, field_value) VALUES 
            ($subId, 'full_name', 'Applicant $i'),
            ($subId, 'email', 'applicant$i@test.com'),
            ($subId, 'phone', '0300123456$i'),
            ($subId, 'cnic_front_image', 'reg_uploads/applicant_{$i}_cnic.jpg'),
            ($subId, 'transcript_doc', 'reg_uploads/applicant_{$i}_transcript.pdf')
        ");
    }
    echo "[PASS] 3 test submissions created with document attachments\n";

    // 5. Test getSubmissionDetails(): document extraction and quota metadata
    $details = $admissionsService->getSubmissionDetails($createdSubIds[0]);
    assert($details['success'] === true, "getSubmissionDetails failed: " . ($details['message'] ?? ''));
    assert(count($details['documents']) === 2, "Expected 2 extracted documents, got " . count($details['documents']));
    assert($details['documents'][0]['is_image'] === true, "Expected first doc to be image");
    assert($details['documents'][1]['is_pdf'] === true, "Expected second doc to be pdf");
    assert(!empty($details['program_quota']), "Expected program_quota metadata in details");
    assert((int)$details['program_quota']['available_seats'] === 2, "Expected 2 available seats in details modal");
    echo "[PASS] getSubmissionDetails() correctly parsed documents and program quota\n";

    // 6. Test Funnel Stage 1 -> 2: Transition to under_review
    $resU1 = $admissionsService->updateStatus($createdSubIds[0], 'under_review', null, $adminEmail);
    assert($resU1['success'] === true, "Failed to move submission 1 to under_review");
    $resU2 = $admissionsService->updateStatus($createdSubIds[1], 'under_review', null, $adminEmail);
    assert($resU2['success'] === true, "Failed to move submission 2 to under_review");
    $resU3 = $admissionsService->updateStatus($createdSubIds[2], 'under_review', null, $adminEmail);
    assert($resU3['success'] === true, "Failed to move submission 3 to under_review");
    echo "[PASS] Submissions moved to under_review\n";

    // 7. Verify Document Verification requirement before approval
    $resFailApprove = $admissionsService->updateStatus($createdSubIds[0], 'approved', null, $adminEmail);
    assert($resFailApprove['success'] === false, "Application should fail approval without verified documents");
    assert(strpos($resFailApprove['message'], 'Verify the applicant documents') !== false, "Unexpected error: " . $resFailApprove['message']);
    echo "[PASS] Guard enforced: cannot approve unverified documents\n";

    // Mark documents as verified
    foreach ($createdSubIds as $sid) {
        $docRes = $admissionsService->updateDocumentStatus($sid, 'verified', $adminEmail);
        assert($docRes['success'] === true, "Failed to mark documents verified");
    }
    echo "[PASS] Applicant documents marked verified\n";

    // 8. Seat Quota Enforcement: Approve Applicant 1
    $appr1 = $admissionsService->updateStatus($createdSubIds[0], 'approved', null, $adminEmail);
    assert($appr1['success'] === true, "Failed to approve Applicant 1: " . ($appr1['message'] ?? ''));
    
    // Check quota after 1 approval
    $qAfter1 = $admissionsService->getProgramSeatQuotas($createdSessionId);
    $ourQ1 = array_values(array_filter($qAfter1, fn($x) => (int)$x['technology_id'] === $createdTechId))[0];
    assert((int)$ourQ1['reserved_count'] === 1, "Expected 1 reserved seat, got " . $ourQ1['reserved_count']);
    assert((int)$ourQ1['available_seats'] === 1, "Expected 1 available seat, got " . $ourQ1['available_seats']);
    assert($ourQ1['is_at_capacity'] === false, "Should not be at capacity yet");
    echo "[PASS] Applicant 1 approved: 1 seat reserved, 1 seat open\n";

    // Approve Applicant 2 (fills the 2nd seat)
    $appr2 = $admissionsService->updateStatus($createdSubIds[1], 'approved', null, $adminEmail);
    assert($appr2['success'] === true, "Failed to approve Applicant 2: " . ($appr2['message'] ?? ''));

    // Check quota after 2 approvals (capacity reached)
    $qAfter2 = $admissionsService->getProgramSeatQuotas($createdSessionId);
    $ourQ2 = array_values(array_filter($qAfter2, fn($x) => (int)$x['technology_id'] === $createdTechId))[0];
    assert((int)$ourQ2['reserved_count'] === 2, "Expected 2 reserved seats, got " . $ourQ2['reserved_count']);
    assert((int)$ourQ2['available_seats'] === 0, "Expected 0 available seats, got " . $ourQ2['available_seats']);
    assert($ourQ2['is_at_capacity'] === true, "Program should now be at capacity");
    assert((float)$ourQ2['occupancy_pct'] === 100.0, "Expected 100% occupancy");
    echo "[PASS] Applicant 2 approved: Program reached full capacity (2/2 reserved)\n";

    // 9. Quota Enforcement: Attempt to approve Applicant 3 without override (MUST FAIL)
    $appr3Fail = $admissionsService->updateStatus($createdSubIds[2], 'approved', null, $adminEmail, null, false);
    assert($appr3Fail['success'] === false, "Approval should fail when program seat capacity is reached");
    assert(strpos($appr3Fail['message'], 'seat capacity') !== false, "Expected seat capacity error, got: " . $appr3Fail['message']);
    echo "[PASS] Seat quota cap strictly enforced: Applicant 3 blocked without override\n";

    // Attempt to approve Applicant 3 with overrideQuota = true (MUST SUCCEED)
    $appr3Override = $admissionsService->updateStatus($createdSubIds[2], 'approved', 'DEV_TEST authorized quota exception', $adminEmail, null, true);
    assert($appr3Override['success'] === true, "Approval with quota override should succeed: " . ($appr3Override['message'] ?? ''));
    echo "[PASS] Quota override allowed authorized approval beyond capacity\n";

    // 10. Test Enrollment Conversion & Relational Linkage
    $prep = $admissionsService->prepareEnrollment($createdSubIds[0], $createdSessionId);
    assert($prep['success'] === true, "prepareEnrollment failed");
    assert((int)$prep['tech_id'] === $createdTechId, "Expected technology auto-matched to $createdTechId");
    assert(is_array($prep['applicant_identity'] ?? null), "prepareEnrollment must return a canonical applicant identity payload");
    echo "[PASS] prepareEnrollment() correctly matched program and session\n";

    // Complete enrollment for Applicant 1
    $enrollData = [
        'submission_id' => $createdSubIds[0],
        'full_name'     => 'DEV_TEST Student 1',
        'roll_no'       => '',
        'session_id'    => $createdSessionId,
        'department_id' => $createdDeptId,
        'technology_id' => $createdTechId,
        'class_name'    => '1st Year',
        'section'       => 'A',
        'gender'        => 'male',
        'email'         => 'dev_test_s1_' . time() . '@test.com'
    ];
    $enrollRes = $admissionsService->completeEnrollment($enrollData, $adminEmail, ['name' => 'ScholarAIMS Test', 'short_name' => 'SA']);
    assert($enrollRes['success'] === true, "completeEnrollment failed: " . ($enrollRes['message'] ?? ''));
    $createdStudentIds[] = (int)$enrollRes['student_id'];
    $createdUserIds[] = (int)$enrollRes['user_id'];
    echo "[PASS] Applicant 1 enrolled successfully (Student ID: {$enrollRes['student_id']})\n";

    // Verify reg_submissions has enrolled status, student_id, and technology_id linked
    $subVerify = $conn->query("SELECT status, student_id, technology_id, enrolled_at FROM reg_submissions WHERE id = {$createdSubIds[0]}")->fetch_assoc();
    assert($subVerify['status'] === 'enrolled', "Expected status enrolled");
    assert((int)$subVerify['student_id'] === (int)$enrollRes['student_id'], "Expected student_id linked");
    assert((int)$subVerify['technology_id'] === $createdTechId, "Expected technology_id linked");
    assert(!empty($subVerify['enrolled_at']), "Expected enrolled_at timestamp");
    echo "[PASS] reg_submissions record updated with student_id, technology_id, and enrolled_at\n";

    // 11. Test Funnel Analytics Aggregation
    $funnel = $admissionsService->getAdmissionsFunnel(['session_id' => $createdSessionId]);
    assert($funnel['stages']['submitted'] === 3, "Expected 3 submitted, got " . $funnel['stages']['submitted']);
    assert($funnel['stages']['docs_verified'] === 3, "Expected 3 docs verified, got " . $funnel['stages']['docs_verified']);
    assert($funnel['stages']['approved'] === 3, "Expected 3 approved, got " . $funnel['stages']['approved']);
    assert($funnel['stages']['enrolled'] === 1, "Expected 1 enrolled, got " . $funnel['stages']['enrolled']);
    assert((float)$funnel['conversions']['approved_to_enrolled'] > 0, "Expected positive yield conversion");
    $funnelProgram = array_values(array_filter(
        $funnel['program_breakdown'],
        fn($row) => (int)$row['technology_id'] === $createdTechId
    ))[0] ?? null;
    $authoritativeCapacity = (new ProgramCapacityService($conn, $institutionId, $createdSessionId))
        ->getProgramCapacity($createdTechId, $createdSessionId);
    assert($funnelProgram !== null, 'Admissions funnel omitted the test program');
    foreach (['seat_capacity', 'enrolled_count', 'reserved_count', 'occupancy', 'available_seats'] as $capacityField) {
        assert(
            (int)$funnelProgram[$capacityField] === (int)$authoritativeCapacity[$capacityField],
            "Admissions funnel {$capacityField} diverged from ProgramCapacityService"
        );
    }
    assert(!empty($funnel['program_breakdown']), "Expected program breakdown array");
    echo "[PASS] Funnel analytics aggregation and yield calculations verified\n";

    // 12. Test Concurrency & Row Locking (FOR UPDATE) During Approval
    // Create single-capacity program
    $concTechRes = DepartmentService::addTechnology($conn, $institutionId, $createdDeptId, 'DEV_TEST_CONC_TECH_' . time(), null, 'Concurrent Quota Tech', $adminEmail, 1);
    assert(($concTechRes['status'] ?? '') === 'success' && !empty($concTechRes['id']), "Failed to create concurrent test technology");
    $createdConcTechId = (int)$concTechRes['id'];

    // Create 2 applicants for this program
    $cSub1Ref = "C1_{$runId}";
    $conn->query("INSERT INTO reg_submissions (session_id, reference_id, status, document_status, technology_id, created_at) VALUES ($createdSessionId, '$cSub1Ref', 'under_review', 'verified', $createdConcTechId, CURRENT_TIMESTAMP)");
    $cSub1Id = (int)$conn->insert_id;
    $createdSubIds[] = $cSub1Id;

    $cSub2Ref = "C2_{$runId}";
    $conn->query("INSERT INTO reg_submissions (session_id, reference_id, status, document_status, technology_id, created_at) VALUES ($createdSessionId, '$cSub2Ref', 'under_review', 'verified', $createdConcTechId, CURRENT_TIMESTAMP)");
    $cSub2Id = (int)$conn->insert_id;
    $createdSubIds[] = $cSub2Id;

    // Open connection 2 to simulate concurrent staff user
    $conn2 = new mysqli($servername, $username, $password, $dbname);
    assert(!$conn2->connect_error, "Failed to connect second database client: " . $conn2->connect_error);
    $conn2->query("SET SESSION innodb_lock_wait_timeout = 1");
    $admissionsService2 = new AdmissionsService($conn2, $institutionId, $createdSessionId);

    // Simulate in-flight approval in connection 1 holding FOR UPDATE lock on the program row
    $conn->begin_transaction();
    $lockStmt = $conn->prepare("SELECT t.id, t.name, t.seat_capacity FROM technologies t JOIN departments d ON t.dept_id = d.id WHERE t.id = ? AND d.institution_id = ? FOR UPDATE");
    $lockStmt->bind_param("ii", $createdConcTechId, $institutionId);
    $lockStmt->execute();
    $lockStmt->store_result();

    // While connection 1 holds the lock, connection 2 tries to approve Applicant C2
    $blockedThrown = false;
    try {
        $resBlocked = $admissionsService2->updateStatus($cSub2Id, 'approved', null, $adminEmail, null, false);
        if (!$resBlocked['success']) {
            if (stripos($resBlocked['message'], 'Lock wait') !== false || stripos($resBlocked['message'], 'timeout') !== false) {
                $blockedThrown = true;
            } else {
                echo "[DEBUG] resBlocked message: " . $resBlocked['message'] . "\n";
            }
        }
    } catch (Throwable $e) {
        if (stripos($e->getMessage(), 'Lock wait') !== false || stripos($e->getMessage(), 'timeout') !== false) {
            $blockedThrown = true;
        } else {
            echo "[DEBUG] caught exception: " . $e->getMessage() . "\n";
        }
    }
    assert($blockedThrown === true, "Connection 2 was not blocked by connection 1's FOR UPDATE row lock on technologies!");

    // Connection 1 finishes approving Applicant C1 (consuming the only available seat) and commits
    $apprC1 = $admissionsService->updateStatus($cSub1Id, 'approved', null, $adminEmail, null, false);
    $lockStmt->close();
    $conn->commit();
    assert($apprC1['success'] === true, "Approval of Applicant C1 failed: " . ($apprC1['message'] ?? ''));

    // Now connection 2 attempts to approve Applicant C2: lock is released, live count is evaluated, over-subscription is strictly rejected
    $apprC2Blocked = $admissionsService2->updateStatus($cSub2Id, 'approved', null, $adminEmail, null, false);
    assert($apprC2Blocked['success'] === false, "Applicant C2 should be blocked by seat capacity limit");
    assert(strpos($apprC2Blocked['message'], 'seat capacity') !== false, "Expected seat capacity error for Applicant C2, got: " . ($apprC2Blocked['message'] ?? ''));
    $conn2->close();
    echo "[PASS] Concurrency & row lock test verified: FOR UPDATE serializes concurrent approvals and prevents capacity oversubscription\n";

    // 13. Test Tenant Isolation with Seeded Bad technology_id
    // Create foreign tenant (Institution 2)
    $t2Name = 'DEV_TEST_Inst2_' . time();
    $conn->query("INSERT INTO institutions (institution_name, email, approval_status, is_demo) VALUES ('$t2Name', '{$t2Name}@example.invalid', 'approved', 1)");
    $createdInst2Id = (int)$conn->insert_id;
    assert($createdInst2Id > 0, "Failed to create Institution 2: " . $conn->error);

    $conn->query("INSERT INTO academic_sessions (institution_id, name, start_date, end_date, is_active) VALUES ($createdInst2Id, 'DEV_TEST_SESS_T2', '2026-01-01', '2026-12-31', 1)");
    $createdInst2SessId = (int)$conn->insert_id;
    assert($createdInst2SessId > 0, "Failed to create Institution 2 session");

    $dept2Res = DepartmentService::addDepartment($conn, $createdInst2Id, 'DEV_TEST_DPT_T2_' . time(), null, 'T2 Dept', 'admin2@test.com');
    $createdInst2DeptId = (int)$dept2Res['id'];
    assert($createdInst2DeptId > 0, "Failed to create Institution 2 department");

    $tech2Res = DepartmentService::addTechnology($conn, $createdInst2Id, $createdInst2DeptId, 'SECRET_FOREIGN_PROGRAM_' . time(), null, 'Foreign Tech Desc', 'admin2@test.com', 5);
    $createdInst2TechId = (int)$tech2Res['id'];
    assert($createdInst2TechId > 0, "Failed to create Institution 2 technology");

    // Create a submission in Institution 1's session with a seeded foreign technology_id
    $badSubRef = "BAD_{$runId}";
    $conn->query("INSERT INTO reg_submissions (session_id, reference_id, status, document_status, technology_id, created_at) VALUES ($createdSessionId, '$badSubRef', 'under_review', 'verified', $createdInst2TechId, CURRENT_TIMESTAMP)");
    $badSubId = (int)$conn->insert_id;
    $createdSubIds[] = $badSubId;

    // 13a: Verify getOverview() does NOT leak foreign program name or capacity
    $overview = $admissionsService->getOverview(['session_id' => $createdSessionId], 1, 50);
    $badSubOverview = null;
    foreach ($overview['submissions'] as $sub) {
        if ((int)$sub['id'] === $badSubId) {
            $badSubOverview = $sub;
            break;
        }
    }
    assert($badSubOverview !== null, "Bad submission not returned in getOverview");
    assert(empty($badSubOverview['technology_name']), "Foreign program name leaked in getOverview!");
    assert(empty($badSubOverview['technology_seat_capacity']), "Foreign program seat capacity leaked in getOverview!");

    // 13b: Verify getSubmissionDetails() does NOT leak foreign program name or quota
    $badDetails = $admissionsService->getSubmissionDetails($badSubId);
    assert(empty($badDetails['submission']['technology_name']), "Foreign program name leaked in getSubmissionDetails!");
    assert(empty($badDetails['program_quota']), "Foreign program quota computed for foreign technology_id!");

    // 13c: Verify getAdmissionsFunnel() program breakdown does NOT include foreign program
    $funnelWithBad = $admissionsService->getAdmissionsFunnel(['session_id' => $createdSessionId]);
    foreach ($funnelWithBad['program_breakdown'] as $pb) {
        assert(strpos($pb['program_name'], 'SECRET_FOREIGN_PROGRAM') === false, "Foreign program leaked in admissions funnel program breakdown!");
    }

    // 13d: Verify resolveSubmissionTechnology() rejects foreign technology_id
    $resolvedForeign = $admissionsService->resolveSubmissionTechnology($badSubId);
    assert($resolvedForeign === null, "resolveSubmissionTechnology trusted foreign technology_id!");

    // 13e: Verify approval sanitizes foreign technology_id to NULL
    $apprBad = $admissionsService->updateStatus($badSubId, 'approved', null, $adminEmail, null, false);
    assert($apprBad['success'] === true, "Approval of bad submission failed");
    $sanitizedTech = $conn->query("SELECT technology_id FROM reg_submissions WHERE id = $badSubId")->fetch_assoc()['technology_id'];
    assert($sanitizedTech === null, "Foreign technology_id was not sanitized to NULL upon approval!");

    // 13f: Verify prepareEnrollment() does not adopt foreign technology_id
    $prepForeign = $admissionsService->prepareEnrollment($badSubId, $createdSessionId);
    assert($prepForeign['success'] === true, "prepareEnrollment failed: " . ($prepForeign['message'] ?? ''));
    assert((int)$prepForeign['tech_id'] === 0, "prepareEnrollment should default to 0 for sanitized tech_id, got " . $prepForeign['tech_id']);

    // 13g: Verify foreign institution quota is NOT affected by Institution 1's submission
    $admissionsService2 = new AdmissionsService($conn, $createdInst2Id, $createdInst2SessId);
    $quotasInst2 = $admissionsService2->getProgramSeatQuotas($createdInst2SessId);
    $foreignQ = array_values(array_filter($quotasInst2, fn($x) => (int)$x['technology_id'] === $createdInst2TechId))[0];
    assert((int)$foreignQ['reserved_count'] === 0, "Institution 1 submission counted towards Institution 2 reserved seats!");
    assert((int)$foreignQ['allocated_seats'] === 0, "Institution 1 submission counted towards Institution 2 allocated seats!");
    assert((int)$foreignQ['available_seats'] === 5, "Expected 5 available seats in foreign program!");
    echo "[PASS] Tenant isolation verified: foreign technology_id is blocked, concealed, and sanitized across all queries\n";

    echo "\n>>> ALL ADMISSIONS FUNNEL & SEAT QUOTA TESTS PASSED (13/13) <<<\n";

} catch (Throwable $e) {
    echo "\n[FAIL] Exception: " . $e->getMessage() . "\n" . $e->getTraceAsString() . "\n";
} finally {
    // Teardown: Clean up all test data
    echo "\nCleaning up test artifacts...\n";
    if (!empty($createdUserIds)) {
        $uList = implode(',', array_map('intval', $createdUserIds));
        $conn->query("DELETE FROM users WHERE id IN ($uList)");
    }
    if (!empty($createdStudentIds)) {
        $sList = implode(',', array_map('intval', $createdStudentIds));
        $conn->query("DELETE FROM students WHERE id IN ($sList)");
    }
    if (!empty($createdSubIds)) {
        $subList = implode(',', array_map('intval', $createdSubIds));
        $conn->query("DELETE FROM reg_submission_data WHERE submission_id IN ($subList)");
        $conn->query("DELETE FROM admission_activity WHERE submission_id IN ($subList)");
        $conn->query("DELETE FROM reg_submissions WHERE id IN ($subList)");
    }
    if ($createdConcTechId > 0) {
        $conn->query("DELETE FROM technologies WHERE id = $createdConcTechId");
    }
    if ($createdTechId > 0) {
        $conn->query("DELETE FROM technologies WHERE id = $createdTechId");
    }
    if ($createdDeptId > 0) {
        $conn->query("DELETE FROM departments WHERE id = $createdDeptId");
    }
    if ($createdSessionId > 0) {
        $conn->query("DELETE FROM academic_sessions WHERE id = $createdSessionId");
    }
    if ($createdInst2TechId > 0) {
        $conn->query("DELETE FROM technologies WHERE id = $createdInst2TechId");
    }
    if ($createdInst2DeptId > 0) {
        $conn->query("DELETE FROM departments WHERE id = $createdInst2DeptId");
    }
    if ($createdInst2SessId > 0) {
        $conn->query("DELETE FROM academic_sessions WHERE id = $createdInst2SessId");
    }
    if ($createdInst2Id > 0) {
        $conn->query("DELETE FROM institutions WHERE id = $createdInst2Id");
    }
    echo "Teardown complete.\n";
}
