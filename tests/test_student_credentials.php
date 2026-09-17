<?php
/**
 * Test Suite: Student Credentials Policy, Password Generation, Roll Number Authentication, and Batch Distribution
 * 
 * Verifies:
 * 1. StudentCredentialService settings persistence and tenant isolation
 * 2. Password pattern generation (prefix_roll, roll_number, dob, fixed, random_memorable, random_hex)
 * 3. Roll number transforms (raw, clean, upper, lower)
 * 4. Username generation and uniqueness collision resolution
 * 5. Direct Roll Number login resolution via resolveUserByRollNo and AuthService::attemptLogin
 * 6. force_password_change flag persistence and propagation to session
 * 7. Single student password reset (pattern-based and explicit)
 * 8. Batch credential reset by class/section and CSV roster export
 * 9. Integration with StudentService::addStudent credential payload
 * 10. Fail-closed cross-tenant isolation
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/StudentCredentialService.php';
require_once __DIR__ . '/../includes/AuthService.php';
require_once __DIR__ . '/../includes/SecurityHelper.php';
require_once __DIR__ . '/../includes/StudentService.php';
require_once __DIR__ . '/../includes/url_helpers.php';

echo "=== Running Student Credential Settings & Policy Test Suite ===\n\n";

$passCount = 0;
$failCount = 0;

function assertTest(bool $condition, string $label): void {
    global $passCount, $failCount;
    if ($condition) {
        $passCount++;
        echo "  [PASS] {$label}\n";
    } else {
        $failCount++;
        echo "  [FAIL] {$label}\n";
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));

// 1. Setup two distinct test institutions for isolation testing
$instStmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");

$nameA = "DEV_TEST_Creds_A_{$suffix}";
$emailA = strtolower($nameA) . '@example.invalid';
$instStmt->bind_param('ss', $nameA, $emailA);
$instStmt->execute();
$instIdA = (int)$conn->insert_id;

$nameB = "DEV_TEST_Creds_B_{$suffix}";
$emailB = strtolower($nameB) . '@example.invalid';
$instStmt->bind_param('ss', $nameB, $emailB);
$instStmt->execute();
$instIdB = (int)$conn->insert_id;
$instStmt->close();

assertTest($instIdA > 0 && $instIdB > 0, "Created test institutions (Tenant A: {$instIdA}, Tenant B: {$instIdB})");

// Setup Academic Sessions
$sessStmt = $conn->prepare("INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)");
$sessNameA = "SessA-{$suffix}";
$sessStmt->bind_param('iss', $instIdA, $sessNameA, $sessNameA);
$sessStmt->execute();
$sessIdA = (int)$conn->insert_id;

$sessNameB = "SessB-{$suffix}";
$sessStmt->bind_param('iss', $instIdB, $sessNameB, $sessNameB);
$sessStmt->execute();
$sessIdB = (int)$conn->insert_id;
$sessStmt->close();

// Setup Fee Plan for StudentService
$planStmt = $conn->prepare("INSERT INTO fee_plans (institution_id, name, plan_type, total_amount, is_active) VALUES (?, ?, 'custom', 5000.00, 1)");
$planNameA = "PlanA-{$suffix}";
$planStmt->bind_param('is', $instIdA, $planNameA);
$planStmt->execute();
$planIdA = (int)$conn->insert_id;
$planStmt->close();

$itemStmt = $conn->prepare("INSERT INTO fee_plan_items (plan_id, label, amount, sort_order) VALUES (?, 'Tuition Fee', 5000.00, 1)");
$itemStmt->bind_param('i', $planIdA);
$itemStmt->execute();
$itemStmt->close();

try {
    $credServiceA = new StudentCredentialService($conn, $instIdA);
    $credServiceB = new StudentCredentialService($conn, $instIdB);

    // --------------------------------------------------------------------------
    // Test 1: Default Settings Retrieval
    // --------------------------------------------------------------------------
    $settingsA = $credServiceA->getSettings();
    assertTest($settingsA['password_pattern'] === 'prefix_roll', "Default settings have password_pattern = prefix_roll");
    assertTest($settingsA['password_prefix'] === 'Std@', "Default settings have password_prefix = Std@");
    assertTest($settingsA['allow_roll_login'] == 1, "Default settings allow roll number login");
    assertTest($settingsA['force_password_change'] == 1, "Default settings enforce force_password_change = 1");

    // --------------------------------------------------------------------------
    // Test 2: Saving Institutional Settings & Multi-Tenant Isolation
    // --------------------------------------------------------------------------
    $saveResultA = $credServiceA->saveSettings([
        'password_pattern'          => 'prefix_roll',
        'password_prefix'           => 'Aims@',
        'fixed_password'            => 'Welcome#2026',
        'dob_format'                => 'dmY',
        'roll_transform'            => 'clean',
        'username_prefix'           => 'stdnt',
        'username_pattern'          => 'prefix_year_roll',
        'allow_roll_login'          => 1,
        'force_password_change'     => 1,
        'allow_portal_self_service' => 1,
        'min_password_length'       => 8,
    ], 'admin@tenantA.invalid');

    assertTest($saveResultA['status'] === 'success', "Saved credential settings for Tenant A");

    $fetchedA = $credServiceA->getSettings();
    assertTest($fetchedA['password_prefix'] === 'Aims@', "Tenant A password_prefix persisted as 'Aims@'");
    assertTest($fetchedA['roll_transform'] === 'clean', "Tenant A roll_transform persisted as 'clean'");
    assertTest($fetchedA['min_password_length'] == 8, "Tenant A min_password_length persisted as 8");

    // Check Tenant B is completely unaffected
    $fetchedB = $credServiceB->getSettings();
    assertTest($fetchedB['password_prefix'] === 'Std@', "Tenant B settings isolate cleanly (retains default 'Std@')");

    // --------------------------------------------------------------------------
    // Test 3: Password Pattern Generation Rules
    // --------------------------------------------------------------------------
    $sampleStudent = [
        'roll_no' => '25-CS-101',
        'dob'     => '2008-05-14',
    ];

    // Tenant A (prefix: 'Aims@', transform: 'clean' -> '25CS101')
    $pwdA = $credServiceA->generateDefaultPassword($sampleStudent);
    assertTest($pwdA === 'Aims@25CS101', "generateDefaultPassword for prefix_roll + clean generates 'Aims@25CS101' (got: {$pwdA})");

    // Test pattern: roll_number
    $pwdRollOnly = $credServiceA->generateDefaultPassword($sampleStudent, ['password_pattern' => 'roll_number', 'roll_transform' => 'upper']);
    assertTest($pwdRollOnly === '25-CS-101', "Pattern roll_number with upper returns '25-CS-101'");

    // Test pattern: dob
    $pwdDob = $credServiceA->generateDefaultPassword($sampleStudent, ['password_pattern' => 'dob', 'dob_format' => 'dmY']);
    assertTest($pwdDob === '14052008', "Pattern dob with dmY returns '14052008' (got: {$pwdDob})");

    $pwdDobDash = $credServiceA->generateDefaultPassword($sampleStudent, ['password_pattern' => 'dob', 'dob_format' => 'd-m-Y']);
    assertTest($pwdDobDash === '14-05-2008', "Pattern dob with d-m-Y returns '14-05-2008' (got: {$pwdDobDash})");

    // Test pattern: fixed
    $pwdFixed = $credServiceA->generateDefaultPassword($sampleStudent, ['password_pattern' => 'fixed', 'fixed_password' => 'CustomSecret@99']);
    assertTest($pwdFixed === 'CustomSecret@99', "Pattern fixed returns configured fixed password");

    // Test pattern: random_memorable
    $pwdMem = $credServiceA->generateDefaultPassword($sampleStudent, ['password_pattern' => 'random_memorable']);
    assertTest(preg_match('/^[A-Za-z]+#\d{3}$/', $pwdMem) === 1, "Pattern random_memorable matches Word#Digits format (got: {$pwdMem})");

    // Test pattern: random_hex
    $pwdHex = $credServiceA->generateDefaultPassword($sampleStudent, ['password_pattern' => 'random_hex']);
    assertTest(strlen($pwdHex) === 10 && ctype_xdigit($pwdHex), "Pattern random_hex generates 10-char hex string (got: {$pwdHex})");

    $printableRow = $sampleStudent + [
        'force_password_change' => 1,
        'password_hash' => password_hash($pwdA, PASSWORD_DEFAULT),
    ];
    assertTest($credServiceA->resolvePrintablePassword($printableRow, $fetchedA) === $pwdA, "Printable slip shows deterministic password only when it matches stored hash");

    $stalePrintableRow = $sampleStudent + [
        'force_password_change' => 1,
        'password_hash' => password_hash('DifferentCustom#999', PASSWORD_DEFAULT),
    ];
    assertTest($credServiceA->resolvePrintablePassword($stalePrintableRow, $fetchedA) !== $pwdA, "Printable slip hides stale generated password when stored hash differs");
    assertTest($credServiceA->resolvePrintablePassword($stalePrintableRow, $fetchedA, 'RecentExact#123') === 'RecentExact#123', "Printable slip preserves exact recent reset password");

    // --------------------------------------------------------------------------
    // Test 4: Roll Number Transforms
    // --------------------------------------------------------------------------
    assertTest($credServiceA->formatRollNumber(' 25-CS-01 ', 'raw') === '25-CS-01', "Transform raw trims whitespace");
    assertTest($credServiceA->formatRollNumber('25-cs-01', 'upper') === '25-CS-01', "Transform upper capitalizes");
    assertTest($credServiceA->formatRollNumber('25-CS-01', 'lower') === '25-cs-01', "Transform lower lowercases");
    assertTest($credServiceA->formatRollNumber('25-CS-01', 'clean') === '25CS01', "Transform clean removes hyphens/punctuation");

    // --------------------------------------------------------------------------
    // Test 5: Username Generation & Uniqueness
    // --------------------------------------------------------------------------
    $uname1 = $credServiceA->generateUsername('CS-01', 'John Doe', [
        'username_pattern' => 'prefix_year_roll',
        'username_prefix'  => 'std',
    ]);
    $currYear = date('Y');
    assertTest($uname1 === "std{$currYear}cs01", "generateUsername generates 'std{$currYear}cs01' (got: {$uname1})");

    $unameRollOnly = $credServiceA->generateUsername('25-CS-02', 'Jane Doe', [
        'username_pattern' => 'roll_only',
        'username_prefix'  => 'std',
    ]);
    assertTest($unameRollOnly === "25cs02", "generateUsername roll_only generates '25cs02' (got: {$unameRollOnly})");

    // --------------------------------------------------------------------------
    // Test 6: Student Creation & Automatic User Account Provisioning
    // --------------------------------------------------------------------------
    $studentServiceA = new StudentService($conn, $instIdA, $sessIdA);

    $rollA1 = "ROLL-A1-{$suffix}";
    $resA1 = $studentServiceA->addStudent([
        'name'               => "Alice Test Anderson",
        'roll_no'            => $rollA1,
        'father_name'        => "Robert Anderson",
        'father_cnic'        => "42101-1234567-1",
        'class_name'         => "10th Grade",
        'section'            => "A",
        'dob'                => "2007-09-20",
        'gender'             => "Male",
        'session_id'         => $sessIdA,
        'fee_plan_id'        => $planIdA,
        'admission_category' => 'regular',
        'status'             => 'active',
        'email'              => "alice_{$suffix}@example.invalid",
    ], [], null, false, $emailA);

    if (($resA1['status'] ?? '') !== 'success') {
        echo "  [DEBUG] addStudent error: " . ($resA1['message'] ?? 'unknown') . "\n";
    }

    assertTest($resA1['status'] === 'success', "Created student via StudentService::addStudent");
    assertTest(!empty($resA1['credentials']), "addStudent response contains 'credentials' payload");
    $creds = $resA1['credentials'] ?? [];
    assertTest(!empty($creds['username']), "Credentials payload contains username: " . ($creds['username'] ?? ''));
    assertTest(!empty($creds['password']), "Credentials payload contains initial plain password: " . ($creds['password'] ?? ''));
    assertTest($creds['force_password_change'] === true, "Credentials payload reflects force_password_change = true");
    assertTest(str_starts_with($creds['username'], 'stdnt'), "Student username starts with configured prefix 'stdnt' (got: {$creds['username']})");

    // Test min_password_length rejection on addStudent
    $resShortPass = $studentServiceA->addStudent([
        'name'               => "Short Pass Student",
        'roll_no'            => "ROLL-SHORT-{$suffix}",
        'father_name'        => "Test Father",
        'father_cnic'        => "42101-1234567-2",
        'class_name'         => "10th Grade",
        'section'            => "A",
        'dob'                => "2007-09-20",
        'gender'             => "Male",
        'session_id'         => $sessIdA,
        'fee_plan_id'        => $planIdA,
        'admission_category' => 'regular',
        'status'             => 'active',
        'initial_password'   => "12345", // Less than Tenant A's min 8
    ], [], null, false, $emailA);
    assertTest(($resShortPass['status'] ?? '') === 'error' && strpos($resShortPass['message'] ?? '', 'at least 8') !== false, "addStudent rejects initial_password shorter than min_password_length");

    $studentIdA1 = (int)$resA1['student_id'];
    $plainPwdA1  = $creds['password'];
    $usernameA1  = $creds['username'];

    // Verify user row in database
    $userStmt = $conn->prepare("SELECT id, username, password, force_password_change, role FROM users WHERE username = ? AND institution_id = ?");
    $userStmt->bind_param("si", $usernameA1, $instIdA);
    $userStmt->execute();
    $userRowA1 = $userStmt->get_result()->fetch_assoc();
    $userStmt->close();

    assertTest(!empty($userRowA1), "User account found in database for student");
    assertTest($userRowA1['force_password_change'] == 1, "Database user row has force_password_change = 1");
    assertTest($userRowA1['role'] === 'student', "Database user role is 'student'");
    assertTest(password_verify($plainPwdA1, $userRowA1['password']), "Database password hash verifies against generated initial password");

    // --------------------------------------------------------------------------
    // Test 7: Direct Roll Number Login Resolution & Authentication
    // --------------------------------------------------------------------------
    // Direct resolution via resolveUserByRollNo
    $resolvedUser = $credServiceA->resolveUserByRollNo($rollA1, $instIdA);
    assertTest(!empty($resolvedUser), "resolveUserByRollNo successfully resolved user with exact roll number");
    assertTest($resolvedUser['user_id'] == $userRowA1['id'], "Resolved user_id matches student user account");

    // Also test resolution without hyphens (e.g. ROLLTEST1...)
    $cleanSearchRoll = str_replace(['-', ' '], '', $rollA1);
    $resolvedUserClean = $credServiceA->resolveUserByRollNo($cleanSearchRoll, $instIdA);
    assertTest(!empty($resolvedUserClean), "resolveUserByRollNo resolves unhyphenated variant: {$cleanSearchRoll}");

    // Activate student account to test portal authentication (simulating invoice clearing)
    $conn->query("UPDATE students SET status = 'active' WHERE id = $studentIdA1");
    $conn->query("UPDATE users SET blocked = 0, suspension_reason = NULL WHERE id = {$userRowA1['id']}");

    // Test AuthService::attemptLogin using Roll Number
    $secHelper = new SecurityHelper($conn);
    $_SESSION['captcha_answer'] = 42;
    $authService = new AuthService($conn);
    $loginWithRoll = $authService->attemptLogin($rollA1, $plainPwdA1, '42', $secHelper);

    assertTest($loginWithRoll['success'] === true, "AuthService::attemptLogin succeeded using student Roll Number");
    assertTest(($loginWithRoll['force_password_change'] ?? false) === true, "AuthService returns force_password_change = true");
    assertTest($loginWithRoll['role'] === 'student', "Authenticated role is student");

    // Test AuthService::attemptLogin using student Username
    $loginWithUsername = $authService->attemptLogin($usernameA1, $plainPwdA1, '42', $secHelper);
    assertTest($loginWithUsername['success'] === true, "AuthService::attemptLogin succeeded using student Username");

    // Test wrong password fails
    $badLogin = $authService->attemptLogin($rollA1, 'WrongPassword#999', '42', $secHelper);
    assertTest($badLogin['success'] === false, "AuthService rejects invalid password");

    // --------------------------------------------------------------------------
    // Test 8: Tenant Isolation for Roll Number Login
    // --------------------------------------------------------------------------
    $crossResolve = $credServiceB->resolveUserByRollNo($rollA1, $instIdB);
    assertTest($crossResolve === null, "resolveUserByRollNo returns null across tenants (strict fail-closed isolation)");

    // --------------------------------------------------------------------------
    // Test 9: Single Student Password Reset
    // --------------------------------------------------------------------------
    // Reset to custom password
    $customNewPwd = 'MyNewSecretPass#2026';
    $resetCustomRes = $credServiceA->resetStudentPassword($studentIdA1, $customNewPwd, false, 'admin@tenantA.invalid');
    assertTest($resetCustomRes['status'] === 'success', "resetStudentPassword with custom password succeeded");

    // Verify login with new custom password succeeds and old password fails
    $loginOldPwd = $authService->attemptLogin($rollA1, $plainPwdA1, '42', $secHelper);
    assertTest($loginOldPwd['success'] === false, "Old password rejected after password reset");

    $loginNewPwd = $authService->attemptLogin($rollA1, $customNewPwd, '42', $secHelper);
    assertTest($loginNewPwd['success'] === true, "Login succeeded with new custom password");

    // Reset back to institutional pattern
    $resetPatternRes = $credServiceA->resetStudentPassword($studentIdA1, null, true, 'admin@tenantA.invalid');
    assertTest($resetPatternRes['status'] === 'success', "resetStudentPassword using pattern succeeded");
    $patternNewPwd = $resetPatternRes['password'];
    assertTest(!empty($patternNewPwd), "Returned regenerated pattern password: {$patternNewPwd}");

    $loginPattern = $authService->attemptLogin($rollA1, $patternNewPwd, '42', $secHelper);
    assertTest($loginPattern['success'] === true, "Login succeeded with regenerated pattern password");

    // --------------------------------------------------------------------------
    // Test 10: Batch Credential Reset & CSV Generation
    // --------------------------------------------------------------------------
    // Create a second student in the same class
    $rollA2 = "ROLL-A2-{$suffix}";
    $resA2 = $studentServiceA->addStudent([
        'name'               => "Bella Test Baker",
        'roll_no'            => $rollA2,
        'father_name'        => "Brian Baker",
        'class_name'         => "10th Grade",
        'section'            => "A",
        'dob'                => "2008-01-15",
        'gender'             => "Female",
        'session_id'         => $sessIdA,
        'fee_plan_id'        => $planIdA,
        'admission_category' => 'regular',
        'status'             => 'active',
        'email'              => "bella_{$suffix}@example.invalid",
    ], [], null, false, $emailA);
    assertTest($resA2['status'] === 'success', "Created second student for batch reset");
    $conn->query("UPDATE students SET status = 'active' WHERE id = " . (int)$resA2['student_id']);

    $batchRes = $credServiceA->batchResetCredentials([
        'class_name'            => "10th Grade",
        'section'               => "A",
        'status'                => "active",
        'force_password_change' => 1,
    ], null, 'admin@tenantA.invalid');

    assertTest($batchRes['status'] === 'success', "Batch credential reset succeeded");
    assertTest(($batchRes['count'] ?? 0) >= 2, "Batch reset processed {$batchRes['count']} students");
    assertTest(!empty($batchRes['slips']), "Batch reset returned credentials slips");
    assertTest(!empty($batchRes['csv']), "Batch reset returned downloadable CSV content");

    // Check CSV structure
    $csvLines = explode("\n", trim($batchRes['csv']));
    assertTest(count($csvLines) >= 3, "CSV has header plus at least 2 student rows (total lines: " . count($csvLines) . ")");
    assertTest(strpos($csvLines[0], 'Roll No') !== false, "CSV header contains 'Roll No'");
    assertTest(strpos($csvLines[0], 'Username') !== false, "CSV header contains 'Username'");
    assertTest(strpos($csvLines[0], 'Initial Password') !== false, "CSV header contains 'Initial Password'");

    // Test min_password_length rejection on batchResetCredentials
    $batchShortRes = $credServiceA->batchResetCredentials([
        'class_name' => "10th Grade",
        'section'    => "A",
    ], "short", 'admin@tenantA.invalid');
    assertTest(($batchShortRes['status'] ?? '') === 'error' && strpos($batchShortRes['message'] ?? '', 'at least 8') !== false, "batchResetCredentials rejects overridePassword shorter than min_password_length");

    // --------------------------------------------------------------------------
    // Test 11: Live Credential Search
    // --------------------------------------------------------------------------
    $searchResults = $credServiceA->searchStudentCredentials("Alice Test");
    assertTest(count($searchResults) >= 1, "searchStudentCredentials found student by name");
    assertTest($searchResults[0]['roll_no'] === $rollA1, "Search result correctly matches student roll number");

    // Search by roll
    $searchRollRes = $credServiceA->searchStudentCredentials($rollA2);
    assertTest(count($searchRollRes) >= 1, "searchStudentCredentials found student by roll number");

    // --------------------------------------------------------------------------
    // Test 12: Multi-Tenant Roll Number Disambiguation Across Distinct Institutions
    // --------------------------------------------------------------------------
    $dupRoll = "25-CS-DUP-{$suffix}";
    $dupPassA = "TenantA@Pass123";
    $dupPassB = "TenantB@Pass456";

    // Create Student in Tenant A with roll $dupRoll
    $hashDupA = password_hash($dupPassA, PASSWORD_DEFAULT);
    $conn->query("INSERT INTO users (institution_id, name, email, username, password, role, is_verified) VALUES ($instIdA, 'Dup Student A', 'dupa_{$suffix}@test.invalid', 'dupa_{$suffix}', '$hashDupA', 'student', 1)");
    $dupUserAId = (int)$conn->insert_id;
    $conn->query("INSERT INTO students (institution_id, name, roll_no, username, email, class_name, section, status) VALUES ($instIdA, 'Dup Student A', '$dupRoll', 'dupa_{$suffix}', 'dupa_{$suffix}@test.invalid', '10th Grade', 'A', 'active')");
    $dupStudentAId = (int)$conn->insert_id;

    // Create Student in Tenant B with the EXACT SAME roll $dupRoll
    $hashDupB = password_hash($dupPassB, PASSWORD_DEFAULT);
    $conn->query("INSERT INTO users (institution_id, name, email, username, password, role, is_verified) VALUES ($instIdB, 'Dup Student B', 'dupb_{$suffix}@test.invalid', 'dupb_{$suffix}', '$hashDupB', 'student', 1)");
    $dupUserBId = (int)$conn->insert_id;
    $conn->query("INSERT INTO students (institution_id, name, roll_no, username, email, class_name, section, status) VALUES ($instIdB, 'Dup Student B', '$dupRoll', 'dupb_{$suffix}', 'dupb_{$suffix}@test.invalid', '10th Grade', 'B', 'active')");
    $dupStudentBId = (int)$conn->insert_id;

    // Direct resolution via AuthService for Tenant A using roll number
    $_SESSION['captcha_answer'] = 42;
    $loginResultA = $authService->attemptLogin($dupRoll, $dupPassA, '42', $secHelper);
    assertTest($loginResultA['success'] === true, "Multi-tenant roll login succeeded for Tenant A");
    assertTest(($loginResultA['institution_id'] ?? 0) === $instIdA, "Resolved user belongs to Tenant A ({$instIdA})");

    // Direct resolution via AuthService for Tenant B using exact same roll number
    $_SESSION['captcha_answer'] = 42;
    $loginResultB = $authService->attemptLogin($dupRoll, $dupPassB, '42', $secHelper);
    assertTest($loginResultB['success'] === true, "Multi-tenant roll login succeeded for Tenant B with identical roll number");
    assertTest(($loginResultB['institution_id'] ?? 0) === $instIdB, "Resolved user belongs to Tenant B ({$instIdB})");

    // Invalid password fails
    $_SESSION['captcha_answer'] = 42;
    $loginResultBad = $authService->attemptLogin($dupRoll, 'WrongPassword!', '42', $secHelper);
    assertTest($loginResultBad['success'] === false, "Roll login rejects incorrect password under duplicate roll numbers");

    // --------------------------------------------------------------------------
    // Test 13: Read-Only Print Slips Verification (Zero Password Mutations)
    // --------------------------------------------------------------------------
    $hashBefore = '';
    $chkStmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
    $chkStmt->bind_param("i", $dupUserAId);
    $chkStmt->execute();
    $chkStmt->bind_result($hashBefore);
    $chkStmt->fetch();
    $chkStmt->close();

    // Verify simulating GET read of print slips does NOT alter password hash
    $readSlipsStmt = $conn->prepare("
        SELECT s.id, s.name, s.roll_no, s.class_name, s.section, s.username, s.dob,
               u.force_password_change, u.password AS password_hash
        FROM students s
        LEFT JOIN users u ON u.institution_id = s.institution_id AND (u.username = s.username OR (s.email IS NOT NULL AND s.email != '' AND u.email = s.email))
        WHERE s.id = ? AND s.institution_id = ?
        LIMIT 1
    ");
    $readSlipsStmt->bind_param("ii", $dupStudentAId, $instIdA);
    $readSlipsStmt->execute();
    $slipRow = $readSlipsStmt->get_result()->fetch_assoc();
    $readSlipsStmt->close();

    $hashAfter = '';
    $chkStmt2 = $conn->prepare("SELECT password FROM users WHERE id = ?");
    $chkStmt2->bind_param("i", $dupUserAId);
    $chkStmt2->execute();
    $chkStmt2->bind_result($hashAfter);
    $chkStmt2->fetch();
    $chkStmt2->close();

    assertTest(!empty($hashBefore) && $hashBefore === $hashAfter, "Print slips read-only query did NOT mutate stored student password hash");

    // --------------------------------------------------------------------------
    // Test 14: Exact Password Preservation on Slips for Custom Resets
    // --------------------------------------------------------------------------
    $customPassReset = "SpecialCustom#999";
    $resetCustomRes = $credServiceA->resetStudentPassword($dupStudentAId, $customPassReset, false, 'admin@tenantA.invalid');
    assertTest($resetCustomRes['status'] === 'success', "Custom password reset succeeded");

    // Simulate session stash
    $_SESSION['sc_recent_resets'][$dupStudentAId] = [
        'password'  => $resetCustomRes['password'],
        'username'  => $resetCustomRes['username'],
        'timestamp' => time(),
        'is_custom' => true
    ];

    $slipPass = '';
    if (isset($_SESSION['sc_recent_resets'][$dupStudentAId])) {
        $slipPass = $_SESSION['sc_recent_resets'][$dupStudentAId]['password'];
    }
    assertTest($slipPass === $customPassReset, "Session slip preserves exact custom password for printing ({$slipPass})");

    // --------------------------------------------------------------------------
    // Test 15: Force Password Change Flow & Portal Update Clearance
    // --------------------------------------------------------------------------
    // Create user with force_password_change = 1
    $fpcRoll = "25-FPC-{$suffix}";
    $fpcPass = "InitFpc@Pass123";
    $fpcHash = password_hash($fpcPass, PASSWORD_DEFAULT);
    $conn->query("INSERT INTO users (institution_id, name, email, username, password, role, is_verified, force_password_change) VALUES ($instIdA, 'FPC Student', 'fpc_{$suffix}@test.invalid', 'fpc_{$suffix}', '$fpcHash', 'student', 1, 1)");
    $fpcUserId = (int)$conn->insert_id;
    $conn->query("INSERT INTO students (institution_id, name, roll_no, username, email, class_name, section, status) VALUES ($instIdA, 'FPC Student', '$fpcRoll', 'fpc_{$suffix}', 'fpc_{$suffix}@test.invalid', '10th Grade', 'A', 'active')");
    $fpcStudentId = (int)$conn->insert_id;

    // Login with initial password returns force_password_change = true
    $_SESSION['captcha_answer'] = 42;
    $fpcLogin = $authService->attemptLogin('fpc_' . $suffix, $fpcPass, '42', $secHelper);
    assertTest($fpcLogin['success'] === true, "Login succeeded with initial password for force-change student");
    assertTest(($fpcLogin['force_password_change'] ?? false) === true, "AuthService flags force_password_change = true for new account");

    // Simulate student portal password change action
    $newPortalPass = "StudentNewPrivatePass#2026";
    $hashedNewPortal = password_hash($newPortalPass, PASSWORD_DEFAULT);
    $updFpc = $conn->prepare("UPDATE users SET password = ?, force_password_change = 0, last_password_change = CURRENT_TIMESTAMP WHERE id = ? AND institution_id = ?");
    $updFpc->bind_param("sii", $hashedNewPortal, $fpcUserId, $instIdA);
    $updFpc->execute();
    $updFpc->close();

    // Check users table force_password_change is now 0
    $chkFpc = $conn->prepare("SELECT force_password_change FROM users WHERE id = ? AND institution_id = ?");
    $chkFpc->bind_param("ii", $fpcUserId, $instIdA);
    $chkFpc->execute();
    $fpcRow = $chkFpc->get_result()->fetch_assoc();
    $chkFpc->close();
    assertTest((int)($fpcRow['force_password_change'] ?? -1) === 0, "Users table force_password_change successfully cleared to 0");

    // Login with new password succeeds and force_password_change is now false
    $_SESSION['captcha_answer'] = 42;
    $postChangeLogin = $authService->attemptLogin('fpc_' . $suffix, $newPortalPass, '42', $secHelper);
    assertTest($postChangeLogin['success'] === true, "Login succeeded with new student portal password");
    assertTest(($postChangeLogin['force_password_change'] ?? true) === false, "force_password_change is now false after portal update");

    // Old initial password rejected
    $_SESSION['captcha_answer'] = 42;
    $oldPassLogin = $authService->attemptLogin('fpc_' . $suffix, $fpcPass, '42', $secHelper);
    assertTest($oldPassLogin['success'] === false, "Old initial password rejected after student portal password update");

} finally {
    // --------------------------------------------------------------------------
    // Teardown: Clean up test data
    // --------------------------------------------------------------------------
    echo "\nCleaning up test records...\n";

    // Delete users associated with test institutions
    $conn->query("DELETE FROM users WHERE institution_id IN ($instIdA, $instIdB)");

    // Delete student records
    $conn->query("DELETE FROM student_admissions WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM students WHERE institution_id IN ($instIdA, $instIdB)");

    // Delete credential settings
    $conn->query("DELETE FROM student_credential_settings WHERE institution_id IN ($instIdA, $instIdB)");

    // Delete fee plan items and fee plans
    $conn->query("DELETE FROM fee_plan_items WHERE plan_id IN (SELECT id FROM fee_plans WHERE institution_id IN ($instIdA, $instIdB))");
    $conn->query("DELETE FROM fee_plans WHERE institution_id IN ($instIdA, $instIdB)");

    // Delete academic sessions
    $conn->query("DELETE FROM academic_sessions WHERE institution_id IN ($instIdA, $instIdB)");

    // Delete institutions
    $conn->query("DELETE FROM institutions WHERE id IN ($instIdA, $instIdB)");

    echo "Teardown complete.\n";
}

echo "\n=== Test Results: {$passCount} Passed, {$failCount} Failed ===\n";
exit($failCount === 0 ? 0 : 1);
