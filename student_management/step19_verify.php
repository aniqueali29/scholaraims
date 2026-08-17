<?php
/**
 * Step 19 Automated Verification Suite — Students Directory Modals Decomposition
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

$passed = 0;
$failed = 0;
$results = [];

function assertTest(string $description, bool $condition, string $details = '') {
    global $passed, $failed, $results;
    if ($condition) {
        $passed++;
        $results[] = "[PASS] $description" . ($details ? " ($details)" : "");
    } else {
        $failed++;
        $results[] = "[FAIL] $description" . ($details ? " ($details)" : "");
    }
}

echo "=== STEP 19 AUTOMATED VERIFICATION SUITE ===\n\n";

// 1. Check Required Files Exist
$orchestrator = 'c:/xampp/htdocs/scholaraims/student_management/views/students/modals.php';
$partialsDir = 'c:/xampp/htdocs/scholaraims/student_management/views/students/modals/';

$expectedPartials = [
    'import_csv_modal.php',
    'bulk_promote_modal.php',
    'promotion_history_modal.php',
    'bulk_performance_modal.php',
    'edit_student_modal.php',
    'change_password_modal.php',
    'suspend_account_modal.php',
    'bulk_floating_toolbar.php',
    'bulk_confirm_modal.php'
];

assertTest("Orchestrator exists: modals.php", file_exists($orchestrator));

foreach ($expectedPartials as $p) {
    $fullPath = $partialsDir . $p;
    assertTest("Partial exists: $p", file_exists($fullPath));
}

// 2. Syntax Check (php -l)
$allPhpFiles = array_merge(
    [$orchestrator, 'c:/xampp/htdocs/scholaraims/student_management/students.php'],
    array_map(function($p) use ($partialsDir) { return $partialsDir . $p; }, $expectedPartials)
);

foreach ($allPhpFiles as $file) {
    $output = [];
    $ret = 0;
    exec("php -l " . escapeshellarg($file) . " 2>&1", $output, $ret);
    assertTest("PHP Syntax: " . basename($file), $ret === 0, implode(' ', $output));
}

// 3. Orchestrator Architecture Check
$orchContent = file_get_contents($orchestrator);

// Verify orchestrator includes all 9 partials
foreach ($expectedPartials as $p) {
    assertTest("Orchestrator includes: $p", strpos($orchContent, $p) !== false);
}

// Verify orchestrator contains NO raw modal html
$hasRawModalHtml = strpos($orchContent, '<div class="modal') !== false || strpos($orchContent, '<form') !== false;
assertTest("Orchestrator is clean of raw HTML tags", !$hasRawModalHtml);

// 4. Modal DOM IDs Check across Partials
$modalIdMap = [
    'importModal' => 'import_csv_modal.php',
    'promoteModal' => 'bulk_promote_modal.php',
    'promotionHistoryModal' => 'promotion_history_modal.php',
    'bulkPerformanceModal' => 'bulk_performance_modal.php',
    'editStudentModal' => 'edit_student_modal.php',
    'changePasswordModal' => 'change_password_modal.php',
    'suspendAccountModal' => 'suspend_account_modal.php',
    'bulkFloatingToolbar' => 'bulk_floating_toolbar.php',
    'bulkConfirmModal' => 'bulk_confirm_modal.php'
];

foreach ($modalIdMap as $id => $partialFile) {
    $content = file_get_contents($partialsDir . $partialFile);
    assertTest("DOM ID #$id in $partialFile", strpos($content, "id=\"$id\"") !== false || strpos($content, "id='$id'") !== false);
}

// 5. Form IDs Check
$formIdMap = [
    'importStudentForm' => 'import_csv_modal.php',
    'promoteForm' => 'bulk_promote_modal.php',
    'bulkPerfForm' => 'bulk_performance_modal.php',
    'editStudentForm' => 'edit_student_modal.php'
];

foreach ($formIdMap as $fid => $partialFile) {
    $content = file_get_contents($partialsDir . $partialFile);
    assertTest("Form ID #$fid in $partialFile", strpos($content, "id=\"$fid\"") !== false || strpos($content, "id='$fid'") !== false);
}

// 6. CSRF Check across forms
$csrfForms = [
    'import_csv_modal.php',
    'bulk_promote_modal.php',
    'bulk_performance_modal.php',
    'edit_student_modal.php',
    'change_password_modal.php',
    'suspend_account_modal.php'
];

foreach ($csrfForms as $cf) {
    $content = file_get_contents($partialsDir . $cf);
    assertTest("CSRF Token field in $cf", strpos($content, 'name="csrf_token"') !== false);
}

// 7. Protected Files Integrity
$protectedFiles = [
    'c:/xampp/htdocs/scholaraims/student_management/students.php',
    'c:/xampp/htdocs/scholaraims/student_management/assets/js/students.js',
    'c:/xampp/htdocs/scholaraims/student_management/student_admissions.php',
    'c:/xampp/htdocs/scholaraims/student_management/registration_builder.php',
    'c:/xampp/htdocs/scholaraims/student_management/id_card_builder.php',
    'c:/xampp/htdocs/scholaraims/includes/AdmissionsService.php',
    'c:/xampp/htdocs/scholaraims/includes/RegistrationService.php',
    'c:/xampp/htdocs/scholaraims/includes/IdCardService.php'
];

foreach ($protectedFiles as $pf) {
    $stat = trim(shell_exec("git status --porcelain " . escapeshellarg($pf)));
    assertTest("Protected file untouched: " . basename($pf), empty($stat), $stat ?: 'Clean');
}

echo "\n--- VERIFICATION SUMMARY ---\n";
foreach ($results as $res) {
    echo "$res\n";
}

echo "\nTOTAL TESTS: " . ($passed + $failed) . " | PASSED: $passed | FAILED: $failed\n";

if ($failed === 0) {
    echo "\n>>> ALL STEP 19 VERIFICATION CHECKS PASSED (100%) <<<\n";
    exit(0);
} else {
    echo "\n>>> VERIFICATION FAILED WITH $failed ERRORS <<<\n";
    exit(1);
}
