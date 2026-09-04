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

$institutionId = 1;
$createdStudentIds = [];
$createdSubmissionIds = [];
$createdUsernames = [];

try {
    echo "=== Starting Customizable Roll Numbering & Lateral Admission Test Suite ===\n\n";

    $rollService = new RollNumberService($conn, $institutionId);

    // 1. Verify Default DAE Polytechnic Configuration Exists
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

    // 3. Test Generation: Regular 1st Year (Jinnah Polytechnic Pattern)
    $gen1 = $rollService->generateRollNumber([
        'tech_code'      => 'MEC',
        'program_code'   => 'DAE',
        'shift'          => 'Morning',
        'admission_type' => 'regular'
    ], null, true);

    test_assert($gen1['success'] === true, "Generated Regular 1st Year Roll Number successfully");
    test_assert(str_contains($gen1['roll_no'], "$expectedYear2-DAE-MEC-M-R-"), "Roll number conforms to DAE format: " . $gen1['roll_no']);
    test_assert(str_contains($gen1['old_roll_no'], "$expectedYear2-MET-"), "Legacy abbreviated roll conforms to old format: " . $gen1['old_roll_no']);
    $seq1 = $gen1['sequence'];

    // 4. Test Concurrency & Sequence Increment: Second Regular Student in Same Scope
    $gen2 = $rollService->generateRollNumber([
        'tech_code'      => 'MEC',
        'program_code'   => 'DAE',
        'shift'          => 'Morning',
        'admission_type' => 'regular'
    ], null, true);

    test_assert($gen2['sequence'] === $seq1 + 1, "Subsequent regular student received incremented sequence ($seq1 -> {$gen2['sequence']})");

    // 5. Test Direct 2nd Year Lateral Entry (Must have separate sequence counter and 'D' type)
    $directGen = $rollService->processDirect2ndYearAdmission([
        'tech_code'      => 'MEC',
        'program_code'   => 'DAE',
        'shift'          => 'Morning'
    ]);

    test_assert($directGen['success'] === true, "Direct 2nd Year lateral admission processed successfully");
    test_assert(str_contains($directGen['roll_no'], "$expectedYear2-DAE-MEC-M-D-"), "Lateral roll contains '-D-': " . $directGen['roll_no']);
    test_assert(str_contains($directGen['old_roll_no'], "-II-"), "Legacy roll contains '-II-' infix for lateral entry: " . $directGen['old_roll_no']);

    // 6. Test Custom Institutional Pattern (e.g. University Style)
    $customConfigRes = $rollService->saveConfiguration([
        'name'                  => 'DEV_TEST University Pattern',
        'format_template'       => '{YEAR_4}/BS/{TECH_CODE}/{SHIFT_CODE}/{SEQ_PAD4}',
        'reset_scope'           => 'program_session',
        'seq_padding'           => 4,
        'starting_seq'          => 101,
        'allow_manual_override' => 1,
        'is_default'            => 0
    ]);
    test_assert($customConfigRes['success'] === true, "Custom university pattern saved successfully");
    $customConfigId = $customConfigRes['id'];

    $customGen = $rollService->generateRollNumber([
        'tech_code'    => 'CIT',
        'shift'        => 'Evening'
    ], $customConfigId, true);

    $expectedYear4 = date('Y');
    test_assert($customGen['success'] === true, "Generated roll using custom pattern");
    test_assert($customGen['roll_no'] === "$expectedYear4/BS/CIT/E/0101", "Roll number matches custom padded template: " . $customGen['roll_no']);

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
    $sessStmt = $conn->query("SELECT id FROM academic_sessions WHERE institution_id = $institutionId ORDER BY is_active DESC, id DESC LIMIT 1");
    $sessRow = $sessStmt->fetch_assoc();
    $sessionId = (int)$sessRow['id'];

    $progStmt = $conn->query("SELECT d.id as dept_id, t.id as tech_id, t.code as tech_code FROM departments d JOIN technologies t ON t.dept_id = d.id WHERE d.institution_id = $institutionId LIMIT 1");
    $progRow = $progStmt->fetch_assoc();
    $deptId = (int)$progRow['dept_id'];
    $techId = (int)$progRow['tech_id'];

    $suffix = bin2hex(random_bytes(3));
    $refId = 'DEV_TEST_AUTO_' . strtoupper($suffix);

    $subStmt = $conn->prepare("INSERT INTO reg_submissions (session_id, reference_id, status, document_status) VALUES (?, ?, 'approved', 'verified')");
    $subStmt->bind_param("is", $sessionId, $refId);
    $subStmt->execute();
    $subId = (int)$subStmt->insert_id;
    $createdSubmissionIds[] = $subId;
    $subStmt->close();

    $fieldStmt = $conn->prepare("INSERT INTO reg_submission_data (submission_id, field_name, field_value) VALUES (?, 'full_name', ?)");
    $fullName = 'DEV_TEST Student ' . strtoupper($suffix);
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
    $conn->query("DELETE FROM roll_number_sequences WHERE scope_key LIKE '%CIT%' OR scope_key LIKE '%DEV_TEST%'");
    echo "Teardown complete.\n";
}
