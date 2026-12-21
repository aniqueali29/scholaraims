<?php
/**
 * Module E Unit Test Suite: Examination Results & Sessional Marks
 * Tests multi-tenant isolation, 20/80 sessional-to-board calculation,
 * 40/60 practical-to-theory calculation, grace marks rules, absent/withheld flags,
 * and summary analytics.
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/ExamPolicyService.php';
require_once __DIR__ . '/../includes/ExamResultService.php';

function exam_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException("Assertion failed: {$message}");
    }
    echo "  [PASS] {$message}\n";
}

echo "=== Running Module E Exam Result Service Test Suite ===\n\n";

$tenantA = 0;
$tenantB = 0;
$userA = 0;
$userB = 0;
$sessionA = 0;
$sessionB = 0;
$subjectA1 = 0;
$subjectA2 = 0;
$subjectB1 = 0;
$studentA1 = 0;
$studentA2 = 0;
$studentA3 = 0;
$studentA4 = 0;
$studentB1 = 0;

try {
    $suffix = strtoupper(bin2hex(random_bytes(4)));

    // 1. Create two test institutions for tenant isolation
    $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $nameA = "DEV_TEST_Inst_A_{$suffix}";
    $emailA = strtolower($nameA) . '@example.invalid';
    $stmt->bind_param('ss', $nameA, $emailA);
    $stmt->execute();
    $tenantA = (int)$conn->insert_id;

    $nameB = "DEV_TEST_Inst_B_{$suffix}";
    $emailB = strtolower($nameB) . '@example.invalid';
    $stmt->bind_param('ss', $nameB, $emailB);
    $stmt->execute();
    $tenantB = (int)$conn->insert_id;
    $stmt->close();

    exam_assert($tenantA > 0 && $tenantB > 0, "Created isolated test institutions A ({$tenantA}) and B ({$tenantB})");

    $password = password_hash('DEV_TEST_not_used', PASSWORD_DEFAULT);
    $role = 'admin';
    $userStmt = $conn->prepare("INSERT INTO users (institution_id, name, email, password, role) VALUES (?, ?, ?, ?, ?)");
    $actorInstitutionId = $tenantA;
    $actorName = "DEV_TEST Exam Actor A {$suffix}";
    $actorEmail = "dev_test_exam_actor_a_" . strtolower($suffix) . '@example.invalid';
    $userStmt->bind_param('issss', $actorInstitutionId, $actorName, $actorEmail, $password, $role);
    $userStmt->execute();
    $userA = (int)$conn->insert_id;
    $actorInstitutionId = $tenantB;
    $actorName = "DEV_TEST Exam Actor B {$suffix}";
    $actorEmail = "dev_test_exam_actor_b_" . strtolower($suffix) . '@example.invalid';
    $userStmt->execute();
    $userB = (int)$conn->insert_id;
    $userStmt->close();

    exam_assert($userA > 0 && $userB > 0, "Created authenticated audit actors for both tenants");

    // 2. Create academic sessions
    $sessStmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
    $sNameA = "Session A {$suffix}";
    $sessStmt->bind_param('iss', $tenantA, $sNameA, $sNameA);
    $sessStmt->execute();
    $sessionA = (int)$conn->insert_id;

    $sNameB = "Session B {$suffix}";
    $sessStmt->bind_param('iss', $tenantB, $sNameB, $sNameB);
    $sessStmt->execute();
    $sessionB = (int)$conn->insert_id;
    $sessStmt->close();

    exam_assert($sessionA > 0 && $sessionB > 0, "Created academic sessions for both tenants");

    // 3. Create the canonical class in both tenants, then create subjects.
    // Subject writes are intentionally rejected unless their class resolves to an
    // active academic_classes record in the same institution.
    $cName = "Class-X-{$suffix}";
    $classStmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, is_active) VALUES (?, ?, 1)");
    $classInstitutionId = $tenantA;
    $classStmt->bind_param('is', $classInstitutionId, $cName);
    $classStmt->execute();
    $classInstitutionId = $tenantB;
    $classStmt->execute();
    $classStmt->close();

    // 4. Create subjects
    $subjStmt = $conn->prepare("INSERT INTO subjects (institution_id, subject_name, code, class_name, is_archived) VALUES (?, ?, ?, ?, 0)");
    $subjectInstitutionId = $tenantA;

    $subNameA1 = "Math-{$suffix}";
    $codeA1 = "MTH-{$suffix}";
    $subjStmt->bind_param('isss', $subjectInstitutionId, $subNameA1, $codeA1, $cName);
    $subjStmt->execute();
    $subjectA1 = (int)$conn->insert_id;

    $subNameA2 = "Physics-{$suffix}";
    $codeA2 = "PHY-{$suffix}";
    $subjStmt->bind_param('isss', $tenantA, $subNameA2, $codeA2, $cName);
    $subjStmt->execute();
    $subjectA2 = (int)$conn->insert_id;

    $subNameB1 = "Math-B-{$suffix}";
    $codeB1 = "MTHB-{$suffix}";
    $subjectInstitutionId = $tenantB;
    $subjStmt->bind_param('isss', $tenantB, $subNameB1, $codeB1, $cName);
    $subjStmt->execute();
    $subjectB1 = (int)$conn->insert_id;
    $subjStmt->close();

    exam_assert($subjectA1 > 0 && $subjectA2 > 0 && $subjectB1 > 0, "Created test subjects");

    // 5. Create enrolled students
    $studStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, gender, class_name, status) VALUES (?, ?, ?, ?, 'Other', ?, 'active')");
    
    $rA1 = "R1-{$suffix}";
    $nA1 = "Student A1 {$suffix}";
    $studStmt->bind_param('iisss', $tenantA, $sessionA, $rA1, $nA1, $cName);
    $studStmt->execute();
    $studentA1 = (int)$conn->insert_id;

    $rA2 = "R2-{$suffix}";
    $nA2 = "Student A2 Grace {$suffix}";
    $studStmt->bind_param('iisss', $tenantA, $sessionA, $rA2, $nA2, $cName);
    $studStmt->execute();
    $studentA2 = (int)$conn->insert_id;

    $rA3 = "R3-{$suffix}";
    $nA3 = "Student A3 Fail {$suffix}";
    $studStmt->bind_param('iisss', $tenantA, $sessionA, $rA3, $nA3, $cName);
    $studStmt->execute();
    $studentA3 = (int)$conn->insert_id;

    $rA4 = "R4-{$suffix}";
    $nA4 = "Student A4 Absent {$suffix}";
    $studStmt->bind_param('iisss', $tenantA, $sessionA, $rA4, $nA4, $cName);
    $studStmt->execute();
    $studentA4 = (int)$conn->insert_id;

    $rB1 = "RB1-{$suffix}";
    $nB1 = "Student B1 {$suffix}";
    $studStmt->bind_param('iisss', $tenantB, $sessionB, $rB1, $nB1, $cName);
    $studStmt->execute();
    $studentB1 = (int)$conn->insert_id;
    $studStmt->close();

    exam_assert($studentA1 > 0 && $studentB1 > 0, "Created test students for both tenants");

    // 6. Initialize services
    $policyServiceA = new ExamPolicyService($conn, $tenantA, $userA);
    $policyServiceB = new ExamPolicyService($conn, $tenantB, $userB);
    $resultServiceA = new ExamResultService($conn, $tenantA);
    $resultServiceB = new ExamResultService($conn, $tenantB);

    // 7. Test Policy Setup: Tenant A gets 20/80 default policy (pass 40%, grace limit 5.00)
    $policyA = $policyServiceA->ensureDefaultPolicy();
    exam_assert(!empty($policyA['id']), "Tenant A ensured default policy");
    exam_assert(count($policyA['components']) === 2, "Tenant A default policy has 2 components (sessional & board)");
    exam_assert((float)$policyA['pass_percentage'] === 40.0, "Tenant A pass threshold is 40%");
    exam_assert((float)$policyA['grace_marks_limit'] === 5.0, "Tenant A grace limit is 5 marks");

    // 8. Test getSubjectRoster for Tenant A
    $rosterA = $resultServiceA->getSubjectRoster($sessionA, $subjectA1);
    exam_assert($rosterA['success'] === true, "Fetched subject roster for Tenant A");
    exam_assert(count($rosterA['students']) === 4, "Roster contains all 4 students in Class-X");

    // 8. Test saving student marks with 20/80 weighted calculation:
    exam_assert($resultServiceA->getDashboardSummary($sessionA)['not_entered'] >= 4, 'Unsaved roster entries counted on dashboard');
    // Student 1: Sessional 90/100 (weight 20% -> 18%), Board 52.5/100 (weight 80% -> 42%)
    // Total = 18 + 42 = 60.0% -> pass, Grade B
    // Student 2: Sessional 25/100 (weight 20% -> 5%), Board 40/100 (weight 80% -> 32%)
    // Total = 5 + 32 = 37.0% -> shortfall is 3%, grace limit is 5% -> grace awarded = 3%, final = 40.0% -> grace, Grade D
    // Student 3: Sessional 20/100 (weight 20% -> 4%), Board 35/100 (weight 80% -> 28%)
    // Total = 4 + 28 = 32.0% -> shortfall is 8% (> 5% limit) -> grace awarded = 0, final = 32.0% -> fail, Grade F
    // Student 4: Absent -> status absent, final = 0.0%, Grade F
    $entriesA = [
        [
            'student_id' => $studentA1,
            'components' => ['sessional' => 90, 'board' => 52.5],
        ],
        [
            'student_id' => $studentA2,
            'components' => ['sessional' => 25, 'board' => 40],
        ],
        [
            'student_id' => $studentA3,
            'components' => ['sessional' => 20, 'board' => 35],
        ],
        [
            'student_id' => $studentA4,
            'is_absent' => 1,
        ]
    ];

    $saveRes = $resultServiceA->saveMarks($sessionA, $subjectA1, $entriesA, null, $userA);
    exam_assert($saveRes['success'] === true, "Saved student marks for subject A1");
    exam_assert($saveRes['updated_count'] === 4, "Saved 4 student mark entries");

    // 9. Re-fetch roster and verify calculations
    $rosterAfter = $resultServiceA->getSubjectRoster($sessionA, $subjectA1);
    $studentsById = [];
    foreach ($rosterAfter['students'] as $s) {
        $studentsById[$s['student_id']] = $s;
    }

    // Check Student 1
    $s1 = $studentsById[$studentA1];
    exam_assert((float)$s1['weighted_percentage'] === 60.0, "Student 1 weighted percentage is 60.00% (20% of 90 + 80% of 52.5)");
    exam_assert((float)$s1['grace_marks'] === 0.0, "Student 1 received 0 grace marks");
    exam_assert((float)$s1['final_percentage'] === 60.0, "Student 1 final percentage is 60.00%");
    exam_assert($s1['status'] === 'pass', "Student 1 status is 'pass'");
    exam_assert($s1['grade'] === 'B', "Student 1 grade is 'B'");

    // Check Student 2 (Grace)
    $s2 = $studentsById[$studentA2];
    exam_assert((float)$s2['weighted_percentage'] === 37.0, "Student 2 weighted percentage is 37.00%");
    exam_assert((float)$s2['grace_marks'] === 3.0, "Student 2 received 3.00 grace marks to reach 40% pass threshold");
    exam_assert((float)$s2['final_percentage'] === 40.0, "Student 2 final percentage is 40.00%");
    exam_assert($s2['status'] === 'grace', "Student 2 status is 'grace'");
    exam_assert($s2['grade'] === 'D', "Student 2 grade is 'D'");

    // Check Student 3 (Fail)
    $s3 = $studentsById[$studentA3];
    exam_assert((float)$s3['weighted_percentage'] === 32.0, "Student 3 weighted percentage is 32.00%");
    exam_assert((float)$s3['grace_marks'] === 0.0, "Student 3 received 0 grace marks (shortfall 8% exceeds limit 5%)");
    exam_assert((float)$s3['final_percentage'] === 32.0, "Student 3 final percentage is 32.00%");
    exam_assert($s3['status'] === 'fail', "Student 3 status is 'fail'");
    exam_assert($s3['grade'] === 'F', "Student 3 grade is 'F'");

    $readFailing = fn()=>array_column($resultServiceA->getSubjectRoster($sessionA,$subjectA1)['students'],null,'student_id')[$studentA3];
    $saveFailing = fn($data)=>$resultServiceA->saveMarks($sessionA,$subjectA1,[$data+$entriesA[2]],null,$userA)['success'];
    exam_assert(!$saveFailing(['revision'=>$s3['revision'],'components'=>['board'=>150]]),'Reject excessive marks');
    exam_assert(!$saveFailing(['revision'=>$s3['revision'],'components'=>['board'=>-1]]),'Reject negative marks');
    exam_assert($saveFailing(['revision'=>$s3['revision'],'is_withheld'=>1,'withheld_reason'=>'DEV_TEST hold']),'Save hold with marks');
    exam_assert(!$saveFailing(['revision'=>$s3['revision']]),'Reject stale save');
    exam_assert($saveFailing(['revision'=>$readFailing()['revision'],'is_withheld'=>1]),'Retain reason when editing');
    $held=$readFailing();
    exam_assert($held['withheld_reason']==='DEV_TEST hold','Hold reason preserved');
    exam_assert(!$resultServiceA->setResultStatus($held['result_id'],'pass',null,$userA,$held['revision'])['success'],'Reject manual pass');
    exam_assert($resultServiceA->setResultStatus($held['result_id'],'release',null,$userA,$held['revision'])['success'],'Release held result');
    exam_assert($readFailing()['status']==='fail' && $readFailing()['grade']==='F','A failing result stays failed after release');

    // Check Student 4 (Absent)
    $s4 = $studentsById[$studentA4];
    exam_assert((int)$s4['is_absent'] === 1, "Student 4 is flagged absent");
    exam_assert($s4['status'] === 'absent', "Student 4 status is 'absent'");
    exam_assert((float)$s4['final_percentage'] === 0.0, "Student 4 final percentage is 0.00%");
    exam_assert($s4['grade'] === 'F', "Student 4 grade is 'F'");

    // 10. Test Alternative Policy: 40% Practical + 60% Theory
    $presets = ExamPolicyService::getPresets();
    $preset4060 = $presets['practical_theory_40_60'];
    $savePolicyRes = $policyServiceA->savePolicy($preset4060);
    $altPolicyId = (int)$savePolicyRes['id'];
    exam_assert($altPolicyId > 0, "Created alternative 40/60 Practical/Theory exam policy");
    exam_assert(isset($savePolicyRes['policy_id']) && (int)$savePolicyRes['policy_id'] === $altPolicyId, "savePolicy returns both 'id' and 'policy_id'");

    // Test editing existing policy updates the same row without creating duplicates
    $countStmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM exam_policies WHERE institution_id = ?");
    $countStmt->bind_param('i', $tenantA);
    $countStmt->execute();
    $policyCountBefore = (int)$countStmt->get_result()->fetch_assoc()['cnt'];
    $countStmt->close();

    $editPolicyData = $preset4060;
    $editPolicyData['policy_id'] = $altPolicyId;
    $editPolicyData['name'] = "Updated Technical 40/60 Policy {$suffix}";
    $editPolicyData['pass_percentage'] = 45.0;
    $editRes = $policyServiceA->savePolicy($editPolicyData);

    exam_assert($editRes['success'] === true, "Successfully updated existing policy using policy_id");
    exam_assert((int)$editRes['id'] === $altPolicyId && (int)$editRes['policy_id'] === $altPolicyId, "Updated policy preserved original ID");

    $countStmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM exam_policies WHERE institution_id = ?");
    $countStmt->bind_param('i', $tenantA);
    $countStmt->execute();
    $policyCountAfter = (int)$countStmt->get_result()->fetch_assoc()['cnt'];
    $countStmt->close();
    exam_assert($policyCountAfter === $policyCountBefore, "Policy count unchanged: update modified existing row instead of inserting duplicate");

    $verifyPolicy = $policyServiceA->getPolicyById($altPolicyId);
    exam_assert($verifyPolicy['name'] === "Updated Technical 40/60 Policy {$suffix}", "Policy name successfully updated");
    exam_assert((float)$verifyPolicy['pass_percentage'] === 45.0, "Policy pass_percentage successfully updated to 45%");

    // Enter marks for Subject A2 using updated 40/60 policy (pass threshold 45%):
    // Practical 40/100 (40% weight -> 16.0%)
    // Theory 50/100 (60% weight -> 30.0%)
    // Total = 16.0 + 30.0 = 46.0% -> pass, Grade D
    $entriesA2 = [
        [
            'student_id' => $studentA1,
            'components' => ['practical' => 40, 'theory' => 50],
        ]
    ];
    $saveResA2 = $resultServiceA->saveMarks($sessionA, $subjectA2, $entriesA2, $altPolicyId, $userA);
    exam_assert($saveResA2['success'] === true, "Saved marks with 40/60 policy for subject A2");

    $rosterA2 = $resultServiceA->getSubjectRoster($sessionA, $subjectA2, $altPolicyId);
    $s1A2 = null;
    foreach ($rosterA2['students'] as $s) {
        if ($s['student_id'] === $studentA1) {
            $s1A2 = $s;
            break;
        }
    }
    exam_assert($s1A2 !== null, "Found student in subject A2 roster");
    exam_assert((float)$s1A2['weighted_percentage'] === 46.0, "Calculated 40/60 weighted percentage 46.00%");
    exam_assert($s1A2['status'] === 'pass', "Subject A2 status is pass");
    exam_assert($s1A2['grade'] === 'D', "Subject A2 grade is D");

    // 11. Test Withholding a result
    $resIdA1 = (int)$s1['result_id'];
    exam_assert($resIdA1 > 0, "Student 1 has result record ID {$resIdA1}");
    $withholdRes = $resultServiceA->setResultStatus($resIdA1, 'withheld', 'Pending verification of roll sheet', $userA);
    exam_assert($withholdRes['success'] === true, "Result status updated to withheld with reason");

    $rosterWithheld = $resultServiceA->getSubjectRoster($sessionA, $subjectA1);
    $s1Withheld = null;
    foreach ($rosterWithheld['students'] as $s) {
        if ($s['student_id'] === $studentA1) {
            $s1Withheld = $s;
            break;
        }
    }
    exam_assert($s1Withheld['status'] === 'withheld', "Result status is verified as 'withheld'");
    exam_assert((int)$s1Withheld['is_withheld'] === 1, "is_withheld flag is 1");
    exam_assert($s1Withheld['withheld_reason'] === 'Pending verification of roll sheet', "withheld_reason correctly stored");

    // 12. Test Subject Summary Analytics
    $summary = $resultServiceA->getSubjectSummary($sessionA, $subjectA1);
    exam_assert($summary['total_records'] === 4, "Summary total_records is 4");
    exam_assert($summary['grace_count'] === 1, "Summary grace_count is 1");
    exam_assert($summary['fail_count'] === 1, "Summary fail_count is 1");
    exam_assert($summary['absent_count'] === 1, "Summary absent_count is 1");
    exam_assert($summary['withheld_count'] === 1, "Summary withheld_count is 1");

    $dashboardSummary = $resultServiceA->getDashboardSummary($sessionA);
    exam_assert($dashboardSummary['subjects'] === 2, 'Dashboard summary covers both subjects with result activity');
    exam_assert($dashboardSummary['records'] >= 5 && $dashboardSummary['withheld'] === 1, 'Dashboard summary aggregates active-session result records and withheld cases');
    exam_assert($dashboardSummary['pass_rate'] > 0, 'Dashboard summary calculates an evaluated-result pass rate');

    // 13. Strict Academic Session & Multi-Tenant Isolation Tests:
    // Session validation: saving marks with invalid or cross-tenant session fails closed
    $badSessionSave = $resultServiceA->saveMarks(99999999, $subjectA1, $entriesA);
    exam_assert($badSessionSave['success'] === false, "saveMarks rejects non-existent academic session ID");

    $crossSessionSave = $resultServiceA->saveMarks($sessionB, $subjectA1, $entriesA);
    exam_assert($crossSessionSave['success'] === false, "saveMarks rejects academic session belonging to another institution (fail-closed)");

    $crossSessionRoster = $resultServiceA->getSubjectRoster($sessionB, $subjectA1);
    exam_assert($crossSessionRoster['success'] === false, "getSubjectRoster rejects academic session belonging to another institution");

    // Tenant B cannot see Tenant A's subject roster
    $rosterBcross = $resultServiceB->getSubjectRoster($sessionA, $subjectA1);
    exam_assert($rosterBcross['success'] === false, "Tenant B service blocked from fetching Tenant A subject roster");

    // Tenant B cannot save marks for Tenant A's subject or students
    $crossSave = $resultServiceB->saveMarks($sessionA, $subjectA1, $entriesA);
    exam_assert($crossSave['success'] === false, "Tenant B service blocked from saving marks for Tenant A subject");

    // Tenant B cannot modify Tenant A result record
    $crossStatus = $resultServiceB->setResultStatus($resIdA1, 'fail', 'Malicious attempt', $userB);
    exam_assert($crossStatus['success'] === false, "Tenant B service cannot modify Tenant A result status");

    // Tenant B summary for Tenant A subject is empty/zeros
    $crossSummary = $resultServiceB->getSubjectSummary($sessionA, $subjectA1);
    exam_assert($crossSummary['total_records'] === 0, "Tenant B sees 0 records for Tenant A subject");

    // Tenant B cannot delete Tenant A result record
    $crossDelete = $resultServiceB->deleteResult($resIdA1, $userB);
    exam_assert($crossDelete['success'] === false, "Tenant B service cannot delete Tenant A result record");

    // 14. Section & Technology Roster Filtering:
    // Create students with specific sections and technologies in Tenant A
    $studFilterStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, gender, class_name, section, technology_id, status) VALUES (?, ?, ?, ?, 'Other', ?, ?, ?, 'active')");

    $rA5 = "R5-{$suffix}";
    $nA5 = "Student A5 SecA Tech1 {$suffix}";
    $secA = "A";
    $tech1 = 101;
    $studFilterStmt->bind_param('iissssi', $tenantA, $sessionA, $rA5, $nA5, $cName, $secA, $tech1);
    $studFilterStmt->execute();
    $studentA5 = (int)$conn->insert_id;

    $rA6 = "R6-{$suffix}";
    $nA6 = "Student A6 SecB Tech1 {$suffix}";
    $secB = "B";
    $studFilterStmt->bind_param('iissssi', $tenantA, $sessionA, $rA6, $nA6, $cName, $secB, $tech1);
    $studFilterStmt->execute();
    $studentA6 = (int)$conn->insert_id;

    $rA7 = "R7-{$suffix}";
    $nA7 = "Student A7 SecA Tech2 {$suffix}";
    $tech2 = 102;
    $studFilterStmt->bind_param('iissssi', $tenantA, $sessionA, $rA7, $nA7, $cName, $secA, $tech2);
    $studFilterStmt->execute();
    $studentA7 = (int)$conn->insert_id;
    $studFilterStmt->close();

    // Create Subject A3 matching Section A and Technology 101
    $subjSecTechStmt = $conn->prepare("INSERT INTO subjects (institution_id, subject_name, code, class_name, section, technology_id, is_archived) VALUES (?, ?, ?, ?, ?, ?, 0)");
    $subNameA3 = "Civil Engineering-{$suffix}";
    $codeA3 = "CE-{$suffix}";
    $subjSecTechStmt->bind_param('issssi', $tenantA, $subNameA3, $codeA3, $cName, $secA, $tech1);
    $subjSecTechStmt->execute();
    $subjectA3 = (int)$conn->insert_id;
    $subjSecTechStmt->close();

    $rosterSecTech = $resultServiceA->getSubjectRoster($sessionA, $subjectA3);
    exam_assert($rosterSecTech['success'] === true, "Fetched roster for Section A + Tech 101 subject");
    $secTechStudentIds = array_column($rosterSecTech['students'], 'student_id');
    exam_assert(in_array($studentA5, $secTechStudentIds, true), "Roster includes student matching both Section A and Tech 101");
    exam_assert(!in_array($studentA6, $secTechStudentIds, true), "Roster excludes student with Section B (wrong section)");
    exam_assert(!in_array($studentA7, $secTechStudentIds, true), "Roster excludes student with Tech 102 (wrong technology)");
    exam_assert(!in_array($studentA1, $secTechStudentIds, true), "Roster excludes student with null section/technology when subject requires Section A + Tech 101");

    // Unrestricted Subject (section = NULL, tech = NULL) should include all students in class
    $rosterGeneral = $resultServiceA->getSubjectRoster($sessionA, $subjectA1);
    exam_assert($rosterGeneral['success'] === true, "Fetched roster for unrestricted subject");
    $generalStudentIds = array_column($rosterGeneral['students'], 'student_id');
    exam_assert(in_array($studentA1, $generalStudentIds, true) && in_array($studentA5, $generalStudentIds, true) && in_array($studentA6, $generalStudentIds, true) && in_array($studentA7, $generalStudentIds, true), "General subject with empty section/tech includes all class students without premature exclusion");

    echo "\n>>> ALL MODULE E EXAM RESULT SERVICE TESTS PASSED <<<\n\n";

} finally {
    echo "Cleaning up test records...\n";
    if ($tenantA > 0 || $tenantB > 0) {
        $conn->query("DELETE FROM examination_results WHERE institution_id IN ({$tenantA}, {$tenantB})");
        $conn->query("DELETE FROM exam_policy_components WHERE institution_id IN ({$tenantA}, {$tenantB})");
        $conn->query("DELETE FROM admit_card_clearance_rules WHERE institution_id IN ({$tenantA}, {$tenantB})");
        $conn->query("DELETE FROM exam_policies WHERE institution_id IN ({$tenantA}, {$tenantB})");
        $conn->query("DELETE FROM students WHERE institution_id IN ({$tenantA}, {$tenantB})");
        $conn->query("DELETE FROM subjects WHERE institution_id IN ({$tenantA}, {$tenantB})");
        $conn->query("DELETE FROM academic_classes WHERE institution_id IN ({$tenantA}, {$tenantB})");
        $conn->query("DELETE FROM academic_sessions WHERE institution_id IN ({$tenantA}, {$tenantB})");
        $conn->query("DELETE FROM users WHERE institution_id IN ({$tenantA}, {$tenantB})");
        $conn->query("DELETE FROM institutions WHERE id IN ({$tenantA}, {$tenantB})");
    }
    echo "Teardown complete.\n";
}
