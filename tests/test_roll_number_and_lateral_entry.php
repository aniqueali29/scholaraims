<?php
/**
 * Automated Test Suite: Customizable Roll Numbering & Direct 2nd Year Lateral Admission
 * Tests RollNumberService, atomic sequence counters, template tokens, and AdmissionsService integration.
 * ScholarAIMS Modular Architecture.
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/RollNumberService.php';
require_once __DIR__ . '/../includes/AdmissionsService.php';

function test_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException("Assertion Failed: " . $message);
    }
    echo "  [PASS] $message\n";
}

$institutionId = 0;
$sessionId = 0;
$deptId = 0;
$techId = 0;
$testConfigId = 0;
$institutionId2 = 0;
$testConfigId2 = 0;
$actorUserIds = [];
$academicClassId = 0;
$createdStudentIds = [];
$createdSubmissionIds = [];
$createdUsernames = [];

try {
    echo "=== Starting Customizable Roll Numbering & Lateral Admission Test Suite ===\n\n";

    $suffix = strtoupper(bin2hex(random_bytes(4)));
    $instName = 'DEV_TEST Roll Inst ' . $suffix;
    $instEmail = 'dev_test_roll_' . strtolower($suffix) . '@example.invalid';
    $instStmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $instStmt->bind_param('ss', $instName, $instEmail);
    $instStmt->execute();
    $institutionId = (int)$conn->insert_id;
    $instStmt->close();
    test_assert($institutionId > 0, "Created isolated test institution");

    $sessionName = 'DEV_TEST_SESS_' . $suffix;
    $sessStmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, start_date, end_date, is_active) VALUES (?, ?, ?, '2026-01-01', '2026-12-31', 1)");
    $sessStmt->bind_param('iss', $institutionId, $sessionName, $sessionName);
    $sessStmt->execute();
    $sessionId = (int)$conn->insert_id;
    $sessStmt->close();

    $deptName = 'DEV_TEST Engineering ' . $suffix;
    $deptStmt = $conn->prepare("INSERT INTO departments (institution_id, name) VALUES (?, ?)");
    $deptStmt->bind_param('is', $institutionId, $deptName);
    $deptStmt->execute();
    $deptId = (int)$conn->insert_id;
    $deptStmt->close();

    $techName = 'DEV_TEST Software ' . $suffix;
    $techStmt = $conn->prepare("INSERT INTO technologies (dept_id, name, code) VALUES (?, ?, 'SOF')");
    $techStmt->bind_param('is', $deptId, $techName);
    $techStmt->execute();
    $techId = (int)$conn->insert_id;
    $techStmt->close();

    $classStmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, '1st Year', 1, 1, 1)");
    $classStmt->bind_param('i', $institutionId);
    $classStmt->execute();
    $academicClassId = (int)$classStmt->insert_id;
    $classStmt->close();

    $actorName = 'DEV_TEST Roll Admin ' . $suffix;
    $actorEmail = 'dev_test_roll_admin_' . strtolower($suffix) . '@example.invalid';
    $actorUsername = 'DEV_TEST_ROLL_ADMIN_' . $suffix;
    $actorPassword = password_hash('DEV_TEST_ONLY', PASSWORD_DEFAULT);
    $actorStmt = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, is_verified) VALUES (?, ?, ?, ?, ?, 'admin', 1)");
    $actorStmt->bind_param('issss', $institutionId, $actorName, $actorEmail, $actorUsername, $actorPassword);
    $actorStmt->execute();
    $actorUserIds[] = (int)$actorStmt->insert_id;
    $actorStmt->close();

    $rollService = new RollNumberService($conn, $institutionId, $actorUserIds[0]);
    $seedConfig = $rollService->saveConfiguration([
        'name'                  => 'DEV_TEST Technical Pattern',
        'format_template'       => '{YEAR_2}-{PROGRAM_CODE}-{TECH_CODE}-{SHIFT_CODE}-{TYPE_CODE}-{SEQ}',
        'reset_scope'           => 'tech_shift_session',
        'seq_padding'           => 1,
        'starting_seq'          => 1,
        'allow_manual_override' => 1,
        'is_default'            => 1
    ]);
    test_assert($seedConfig['success'] === true, "Created isolated default roll number configuration");
    $testConfigId = (int)$seedConfig['id'];

    // 1. Verify default configuration exists
    $defaultConfig = $rollService->getDefaultConfiguration();
    test_assert($defaultConfig !== null, "Default roll number configuration exists for institution $institutionId");
    test_assert(!empty($defaultConfig['format_template']), "Format template is non-empty: " . ($defaultConfig['format_template'] ?? ''));

    // 2. Test Live Preview (Must not advance sequence)
    $previewTemplate = '{YEAR_2}-DAE-{TECH_CODE}-{SHIFT_CODE}-{TYPE_CODE}-{SEQ_PAD3}';
    $preview = $rollService->previewRollNumber($previewTemplate, [
        'tech_code'      => 'ELT',
        'shift'          => 'Morning',
        'admission_type' => 'regular'
    ], 3, 42);
    $expectedYear2 = date('y');
    test_assert($preview === "$expectedYear2-DAE-ELT-M-R-042", "Live preview generated correct formatted string: $preview");

    // 3. Test Generation: Regular 1st Year
    $gen1 = $rollService->generateRollNumber([
        'tech_code'      => 'MEC',
        'program_code'   => 'DAE',
        'shift'          => 'Morning',
        'admission_type' => 'regular'
    ], null, true);

    test_assert($gen1['success'] === true, "Generated Regular 1st Year Roll Number successfully");
    test_assert(str_contains($gen1['roll_no'], "$expectedYear2-DAE-MEC-M-R-"), "Roll number conforms to configured technical format: " . $gen1['roll_no']);
    test_assert(str_contains($gen1['old_roll_no'], "$expectedYear2-ME-"), "Legacy abbreviated roll conforms to old format: " . $gen1['old_roll_no']);
    $seq1 = $gen1['sequence'];

    $reuseName1 = 'DEV_TEST Roll Reuse 1 ' . $suffix;
    $reuseStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, section, technology_id, status) VALUES (?, ?, ?, ?, '1st Year', 'A', ?, 'active')");
    $reuseStmt->bind_param('iissi', $institutionId, $sessionId, $gen1['roll_no'], $reuseName1, $techId);
    $reuseStmt->execute();
    $reuseStudent1 = (int)$conn->insert_id;
    $createdStudentIds[] = $reuseStudent1;

    // 4. Test Concurrency & Sequence Increment: Second Regular Student in Same Scope
    $gen2 = $rollService->generateRollNumber([
        'tech_code'      => 'MEC',
        'program_code'   => 'DAE',
        'shift'          => 'Morning',
        'admission_type' => 'regular'
    ], null, true);

    test_assert($gen2['sequence'] === $seq1 + 1, "Subsequent regular student received incremented sequence ($seq1 -> {$gen2['sequence']})");

    $reuseName2 = 'DEV_TEST Roll Reuse 2 ' . $suffix;
    $reuseStmt->bind_param('iissi', $institutionId, $sessionId, $gen2['roll_no'], $reuseName2, $techId);
    $reuseStmt->execute();
    $reuseStudent2 = (int)$conn->insert_id;
    $createdStudentIds[] = $reuseStudent2;
    $reuseStmt->close();

    $conn->query("DELETE FROM students WHERE id = {$reuseStudent1} AND institution_id = {$institutionId}");
    $createdStudentIds = array_values(array_filter($createdStudentIds, fn($id) => (int)$id !== $reuseStudent1));
    $reusePreview = $rollService->generateRollNumber([
        'tech_code'      => 'MEC',
        'program_code'   => 'DAE',
        'shift'          => 'Morning',
        'admission_type' => 'regular'
    ], null, false);
    test_assert(($reusePreview['sequence'] ?? 0) === $seq1, "Released roll-number gap is offered before extending the sequence: " . ($reusePreview['roll_no'] ?? ''));

    $gapGen = $rollService->generateRollNumber([
        'session_id'     => $sessionId,
        'technology_id'  => $techId,
        'tech_code'      => 'MEC',
        'program_code'   => 'DAE',
        'shift'          => 'Morning',
        'admission_type' => 'regular'
    ], null, true);
    test_assert(($gapGen['sequence'] ?? 0) === $seq1, "Committed the released gap before extending the high-water sequence");

    $gapReuseName = 'DEV_TEST Roll Gap Reuse ' . $suffix;
    $reuseStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, section, technology_id, status) VALUES (?, ?, ?, ?, '1st Year', 'A', ?, 'active')");
    $reuseStmt->bind_param('iissi', $institutionId, $sessionId, $gapGen['roll_no'], $gapReuseName, $techId);
    $reuseStmt->execute();
    $gapReuseStudent = (int)$conn->insert_id;
    $reuseStmt->close();
    $createdStudentIds[] = $gapReuseStudent;

    $gen3 = $rollService->generateRollNumber([
        'session_id'     => $sessionId,
        'technology_id'  => $techId,
        'tech_code'      => 'MEC',
        'program_code'   => 'DAE',
        'shift'          => 'Morning',
        'admission_type' => 'regular'
    ], null, true);
    test_assert(($gen3['sequence'] ?? 0) === $seq1 + 2, "Committed the next high-water sequence after filling the gap");

    $reuseName3 = 'DEV_TEST Roll Reuse 3 ' . $suffix;
    $reuseStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, roll_no, name, class_name, section, technology_id, status) VALUES (?, ?, ?, ?, '1st Year', 'A', ?, 'active')");
    $reuseStmt->bind_param('iissi', $institutionId, $sessionId, $gen3['roll_no'], $reuseName3, $techId);
    $reuseStmt->execute();
    $reuseStudent3 = (int)$conn->insert_id;
    $reuseStmt->close();
    $createdStudentIds[] = $reuseStudent3;

    $correctedRoll = 'DEV_TEST_CORRECTED_' . $suffix;
    $correctStmt = $conn->prepare("UPDATE students SET roll_no = ? WHERE id = ? AND institution_id = ?");
    $correctStmt->bind_param('sii', $correctedRoll, $reuseStudent3, $institutionId);
    $correctStmt->execute();
    $correctStmt->close();
    $reconcile = $rollService->reconcileSequenceAfterRollCorrection([
        'session_id' => $sessionId,
        'technology_id' => $techId,
        'tech_code' => 'MEC',
        'program_code' => 'DAE',
        'shift' => 'Morning',
        'admission_type' => 'regular',
    ], $gen3['roll_no']);
    test_assert(!empty($reconcile['success']) && (int)($reconcile['current_seq'] ?? -1) === $seq1 + 1, "Manual correction released only the abandoned high-water sequence");

    $correctedPreview = $rollService->generateRollNumber([
        'session_id'     => $sessionId,
        'technology_id'  => $techId,
        'tech_code'      => 'MEC',
        'program_code'   => 'DAE',
        'shift'          => 'Morning',
        'admission_type' => 'regular'
    ], null, false);
    test_assert(($correctedPreview['sequence'] ?? 0) === $seq1 + 2, "Corrected high-water sequence is offered again without recycling lower deletion gaps");

    // 5. Test Direct 2nd Year Lateral Entry (Must have separate sequence counter and 'D' type)
    $directGen = $rollService->processDirect2ndYearAdmission([
        'tech_code'      => 'MEC',
        'program_code'   => 'DAE',
        'shift'          => 'Morning'
    ]);

    test_assert($directGen['success'] === true, "Direct 2nd Year lateral admission processed successfully");
    test_assert(str_contains($directGen['roll_no'], "$expectedYear2-DAE-MEC-M-D-"), "Lateral roll contains '-D-': " . $directGen['roll_no']);
    test_assert(str_contains($directGen['old_roll_no'], "-D-"), "Legacy roll contains '-D-' infix for lateral entry: " . $directGen['old_roll_no']);

    // 6. Test Custom Institutional Pattern (e.g. University Style)
    $customConfigRes = $rollService->saveConfiguration([
        'name'                  => 'DEV_TEST University Pattern',
        'format_template'       => '{YEAR_4}/{PROGRAM_CODE}/{TECH_CODE}/{SHIFT_CODE}/{TYPE_CODE}/{CLASS_CODE}/{SEQ_PAD4}',
        'shift_template_map'    => '{"morning":"MORN-{YEAR_2}-{TECH_CODE}-{SEQ_PAD2}","evening":"{YEAR_4}/{PROGRAM_CODE}/{TECH_CODE}/{SHIFT_CODE}/{TYPE_CODE}/{CLASS_CODE}/{SEQ_PAD4}","weekend":"WKND-{YEAR_2}-{TECH_CODE}-{SEQ_PAD2}"}',
        'default_program_code'  => 'BS',
        'shift_code_map'        => '{"morning":"AM","evening":"PM"}',
        'admission_type_code_map' => '{"regular":"N","direct_2nd_year":"L","transfer":"T","readmission":"R"}',
        'class_code_map'        => '{"1st Year":"Y1","2nd Year":"Y2"}',
        'old_roll_template'     => 'OLD-{YEAR_2}-{TECH_CODE2}-{SEQ_PAD3}',
        'old_roll_template_direct' => 'OLD-{YEAR_2}-{TECH_CODE2}-L2-{SEQ_PAD3}',
        'reset_scope'           => 'program_session',
        'seq_padding'           => 4,
        'starting_seq'          => 101,
        'allow_manual_override' => 1,
        'is_default'            => 0
    ]);
    test_assert($customConfigRes['success'] === true, "Custom university pattern saved successfully");
    $customConfigId = $customConfigRes['id'];

    $morningShiftGen = $rollService->generateRollNumber([
        'tech_code'    => 'CIT',
        'shift'        => 'Morning',
        'class_name'   => '1st Year'
    ], $customConfigId, false);
    test_assert($morningShiftGen['roll_no'] === "MORN-$expectedYear2-CIT-101", "Morning shift uses its own roll template: " . $morningShiftGen['roll_no']);

    $customGen = $rollService->generateRollNumber([
        'tech_code'    => 'CIT',
        'shift'        => 'Evening',
        'class_name'   => '2nd Year'
    ], $customConfigId, true);

    $expectedYear4 = date('Y');
    test_assert($customGen['success'] === true, "Generated roll using custom pattern");
    test_assert($customGen['roll_no'] === "$expectedYear4/BS/CIT/PM/N/Y2/0101", "Roll number matches custom mapped padded template: " . $customGen['roll_no']);
    test_assert($customGen['old_roll_no'] === "OLD-$expectedYear2-CI-101", "Old roll number matches custom template: " . $customGen['old_roll_no']);

    // 7. Test Sequence Counter Reset
    $resetOk = $rollService->resetSequence($customConfigId);
    test_assert($resetOk === true, "Sequence counter reset successfully");

    $postResetGen = $rollService->generateRollNumber([
        'tech_code'    => 'CIT',
        'shift'        => 'Evening'
    ], $customConfigId, true);
    test_assert($postResetGen['sequence'] === 101, "Sequence restarted at starting_seq (101) after reset: " . $postResetGen['sequence']);

    // 8. Test AdmissionsService Auto-Generation Integration
    // Create an approved submission without roll_no
    $autoSuffix = bin2hex(random_bytes(3));
    $refId = 'DEV_TEST_AUTO_' . strtoupper($autoSuffix);

    $subStmt = $conn->prepare("INSERT INTO reg_submissions (session_id, reference_id, status, document_status) VALUES (?, ?, 'approved', 'verified')");
    $subStmt->bind_param("is", $sessionId, $refId);
    $subStmt->execute();
    $subId = (int)$subStmt->insert_id;
    $createdSubmissionIds[] = $subId;
    $subStmt->close();

    $fieldStmt = $conn->prepare("INSERT INTO reg_submission_data (submission_id, field_name, field_value) VALUES (?, 'full_name', ?)");
    $fullName = 'DEV_TEST Student ' . strtoupper($autoSuffix);
    $fieldStmt->bind_param("is", $subId, $fullName);
    $fieldStmt->execute();
    $fieldStmt->close();

    $admService = new AdmissionsService($conn, $institutionId, $sessionId);

    // Call completeEnrollment with roll_no intentionally left empty: should auto-generate!
    $enrollResult = $admService->completeEnrollment([
        'submission_id'  => $subId,
        'roll_no'        => '', // empty triggers auto-generation
        'full_name'      => $fullName,
        'session_id'     => $sessionId,
        'department_id'  => $deptId,
        'technology_id'  => $techId,
        'academic_class_id' => $academicClassId,
        'class_name'     => '1st Year',
        'section'        => 'B',
        'admission_type' => 'regular',
        'shift'          => 'Morning',
        'gender'         => 'male'
    ], 'dev_test_admin@example.com', ['name' => 'ScholarAIMS Test Institute']);

    test_assert($enrollResult['success'] === true, "completeEnrollment succeeded with auto-generated roll number: " . ($enrollResult['message'] ?? ''));

    // Verify student record in database
    $chkStudent = $conn->prepare("SELECT id, roll_no, old_roll_no, admission_type, shift, username FROM students WHERE institution_id = ? AND name = ? LIMIT 1");
    $chkStudent->bind_param("is", $institutionId, $fullName);
    $chkStudent->execute();
    $studentRow = $chkStudent->get_result()->fetch_assoc();
    $chkStudent->close();

    test_assert($studentRow !== null, "Student record created in database");
    test_assert(!empty($studentRow['roll_no']), "Auto-generated roll number saved: " . $studentRow['roll_no']);
    test_assert(!empty($studentRow['old_roll_no']), "Legacy abbreviated roll saved: " . $studentRow['old_roll_no']);
    test_assert($studentRow['admission_type'] === 'regular', "Admission type correctly recorded: " . $studentRow['admission_type']);
    test_assert($studentRow['shift'] === 'Morning', "Shift correctly recorded: " . $studentRow['shift']);

    $createdStudentIds[] = (int)$studentRow['id'];
    if (!empty($studentRow['username'])) {
        $createdUsernames[] = $studentRow['username'];
    }

    $lockConfig = $rollService->saveConfiguration([
        'id'                    => $testConfigId,
        'name'                  => 'DEV_TEST Locked Technical Pattern',
        'format_template'       => '{YEAR_2}-{PROGRAM_CODE}-{TECH_CODE}-{SHIFT_CODE}-{TYPE_CODE}-{SEQ}',
        'default_program_code'  => 'GEN',
        'reset_scope'           => 'tech_shift_session',
        'seq_padding'           => 1,
        'starting_seq'          => 1,
        'allow_manual_override' => 0,
        'is_default'            => 1
    ]);
    test_assert($lockConfig['success'] === true, "Manual override policy disabled for test institution");

    $manualSuffix = bin2hex(random_bytes(3));
    $manualRefId = 'DEV_TEST_MANUAL_' . strtoupper($manualSuffix);
    $manualSubStmt = $conn->prepare("INSERT INTO reg_submissions (session_id, reference_id, status, document_status) VALUES (?, ?, 'approved', 'verified')");
    $manualSubStmt->bind_param("is", $sessionId, $manualRefId);
    $manualSubStmt->execute();
    $manualSubId = (int)$manualSubStmt->insert_id;
    $createdSubmissionIds[] = $manualSubId;
    $manualSubStmt->close();

    $manualResult = $admService->completeEnrollment([
        'submission_id'  => $manualSubId,
        'roll_no'        => 'MANUAL-ROLL-001',
        'full_name'      => 'DEV_TEST Manual Block ' . strtoupper($manualSuffix),
        'session_id'     => $sessionId,
        'department_id'  => $deptId,
        'technology_id'  => $techId,
        'academic_class_id' => $academicClassId,
        'class_name'     => '1st Year',
        'section'        => 'C',
        'admission_type' => 'regular',
        'shift'          => 'Morning',
        'gender'         => 'male'
    ], 'dev_test_admin@example.com', ['name' => 'ScholarAIMS Test Institute']);
    test_assert($manualResult['success'] === false, "Manual roll override rejected when institution policy disables it");

    $instName2 = 'DEV_TEST Roll Inst B ' . $suffix;
    $instEmail2 = 'dev_test_roll_b_' . strtolower($suffix) . '@example.invalid';
    $instStmt2 = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $instStmt2->bind_param('ss', $instName2, $instEmail2);
    $instStmt2->execute();
    $institutionId2 = (int)$conn->insert_id;
    $instStmt2->close();

    $actorName2 = 'DEV_TEST Roll Admin B ' . $suffix;
    $actorEmail2 = 'dev_test_roll_admin_b_' . strtolower($suffix) . '@example.invalid';
    $actorUsername2 = 'DEV_TEST_ROLL_ADMIN_B_' . $suffix;
    $actorStmt2 = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, is_verified) VALUES (?, ?, ?, ?, ?, 'admin', 1)");
    $actorStmt2->bind_param('issss', $institutionId2, $actorName2, $actorEmail2, $actorUsername2, $actorPassword);
    $actorStmt2->execute();
    $actorUserIds[] = (int)$actorStmt2->insert_id;
    $actorStmt2->close();

    $rollService2 = new RollNumberService($conn, $institutionId2, $actorUserIds[1]);
    $config2 = $rollService2->saveConfiguration([
        'name'                  => 'DEV_TEST Second Institute Pattern',
        'format_template'       => 'B-{YEAR_2}-{PROGRAM_CODE}-{SHIFT_CODE}-{TYPE_CODE}-{SEQ_PAD2}',
        'default_program_code'  => 'CERT',
        'shift_code_map'        => '{"morning":"M2"}',
        'admission_type_code_map' => '{"regular":"REG"}',
        'reset_scope'           => 'institution',
        'seq_padding'           => 2,
        'starting_seq'          => 7,
        'allow_manual_override' => 1,
        'is_default'            => 1
    ]);
    test_assert($config2['success'] === true, "Created second institution roll policy");
    $testConfigId2 = (int)$config2['id'];
    $genInst2 = $rollService2->generateRollNumber([
        'shift' => 'Morning',
        'admission_type' => 'regular'
    ], null, true);
    test_assert($genInst2['roll_no'] === "B-$expectedYear2-CERT-M2-REG-07", "Second institution keeps separate roll pattern: " . $genInst2['roll_no']);

    echo "\n>>> ALL 12 ROLL NUMBER & LATERAL ADMISSION TESTS PASSED (12/12) <<<\n\n";

} catch (Throwable $e) {
    echo "\n[ERROR]: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
} finally {
    // Teardown Test Data
    echo "Cleaning up test artifacts...\n";
    if (!empty($createdStudentIds)) {
        $idList = implode(',', $createdStudentIds);
        $conn->query("DELETE FROM students WHERE id IN ($idList)");
    }
    if (!empty($createdUsernames)) {
        foreach ($createdUsernames as $un) {
            $uStmt = $conn->prepare("DELETE FROM users WHERE username = ?");
            $uStmt->bind_param("s", $un);
            $uStmt->execute();
            $uStmt->close();
        }
    }
    if (!empty($createdSubmissionIds)) {
        $subList = implode(',', $createdSubmissionIds);
        $conn->query("DELETE FROM reg_submission_data WHERE submission_id IN ($subList)");
        $conn->query("DELETE FROM reg_submissions WHERE id IN ($subList)");
    }
    if (isset($customConfigId) && $customConfigId > 0) {
        $conn->query("DELETE FROM roll_number_sequences WHERE config_id = $customConfigId");
        $conn->query("DELETE FROM roll_number_configurations WHERE id = $customConfigId");
    }
    if ($testConfigId > 0) {
        $conn->query("DELETE FROM roll_number_sequences WHERE config_id = $testConfigId");
        $conn->query("DELETE FROM roll_number_configurations WHERE id = $testConfigId");
    }
    if ($testConfigId2 > 0) {
        $conn->query("DELETE FROM roll_number_sequences WHERE config_id = $testConfigId2");
        $conn->query("DELETE FROM roll_number_configurations WHERE id = $testConfigId2");
    }
    if (!empty($actorUserIds)) {
        $conn->query("DELETE FROM users WHERE id IN (" . implode(',', array_map('intval', $actorUserIds)) . ")");
    }
    if ($techId > 0) {
        $conn->query("DELETE FROM technologies WHERE id = $techId");
    }
    if ($academicClassId > 0) {
        $conn->query("DELETE FROM academic_classes WHERE id = $academicClassId");
    }
    if ($deptId > 0) {
        $conn->query("DELETE FROM departments WHERE id = $deptId");
    }
    if ($sessionId > 0) {
        $conn->query("DELETE FROM academic_sessions WHERE id = $sessionId");
    }
    if ($institutionId > 0) {
        $conn->query("DELETE FROM institutions WHERE id = $institutionId");
    }
    if ($institutionId2 > 0) {
        $conn->query("DELETE FROM institutions WHERE id = $institutionId2");
    }
    echo "Teardown complete.\n";
}
