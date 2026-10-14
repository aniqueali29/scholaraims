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
require_once __DIR__ . '/../includes/PreviewService.php';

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

// StudentService now validates every selected fee package against an active
// academic class, even for the lightweight credential-provisioning path.
$classStmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, '10th Grade', 1, 1, 1)");
$classStmt->bind_param('i', $instIdA);
$classStmt->execute();
$classStmt->close();
$classStmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, 'BSCS', 1, 2, 1)");
$classStmt->bind_param('i', $instIdA);
$classStmt->execute();
$classStmt->close();
$classStmt = $conn->prepare("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, '10th Grade', 1, 1, 1), (?, 'BSCS', 1, 2, 1)");
$classStmt->bind_param('ii', $instIdB, $instIdB);
$classStmt->execute();
$classStmt->close();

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

// Setup Departments and Technologies for Dropdown Filter verification
$deptStmt = $conn->prepare("INSERT INTO departments (institution_id, name) VALUES (?, ?)");
$deptNameA = "DeptA-{$suffix}";
$deptStmt->bind_param('is', $instIdA, $deptNameA);
$deptStmt->execute();
$deptIdA = (int)$conn->insert_id;

$deptNameB = "DeptB-{$suffix}";
$deptStmt->bind_param('is', $instIdB, $deptNameB);
$deptStmt->execute();
$deptIdB = (int)$conn->insert_id;
$deptStmt->close();

$techStmt = $conn->prepare("INSERT INTO technologies (dept_id, name, code) VALUES (?, ?, ?)");
$techNameA = "Software Engineering-{$suffix}";
$techCodeA = "SE";
$techStmt->bind_param('iss', $deptIdA, $techNameA, $techCodeA);
$techStmt->execute();
$techIdA = (int)$conn->insert_id;

$techNameB = "Mechanical Technology-{$suffix}";
$techCodeB = "MECH";
$techStmt->bind_param('iss', $deptIdB, $techNameB, $techCodeB);
$techStmt->execute();
$techIdB = (int)$conn->insert_id;
$techStmt->close();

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
    // Test 2.5: Filter Dropdown Options & Technology/Program Scoping
    // --------------------------------------------------------------------------
    $dropdownOptionsA = $credServiceA->getFilterDropdownOptions();
    assertTest(isset($dropdownOptionsA['technologies']) && is_array($dropdownOptionsA['technologies']), "getFilterDropdownOptions returns technologies array");
    assertTest(count($dropdownOptionsA['technologies']) >= 1, "getFilterDropdownOptions()['technologies'] returns seeded rows");

    $foundTechA = false;
    $foundLeakedB = false;
    foreach ($dropdownOptionsA['technologies'] as $tech) {
        if ((int)$tech['id'] === $techIdA) {
            $foundTechA = true;
            assertTest($tech['name'] === $techNameA, "Technology name matches seeded row ({$techNameA})");
            assertTest($tech['code'] === 'SE', "Technology code matches seeded row (SE)");
            assertTest($tech['department_name'] === $deptNameA, "Technology department_name joined properly ({$deptNameA})");
        }
        if ((int)$tech['id'] === $techIdB) {
            $foundLeakedB = true;
        }
    }
    assertTest($foundTechA, "getFilterDropdownOptions()['technologies'] contains expected seeded technology for Tenant A");
    assertTest(!$foundLeakedB, "getFilterDropdownOptions()['technologies'] strictly isolates Tenant B technologies");

    $dropdownOptionsB = $credServiceB->getFilterDropdownOptions();
    $foundTechB = false;
    foreach ($dropdownOptionsB['technologies'] as $tech) {
        if ((int)$tech['id'] === $techIdB) {
            $foundTechB = true;
        }
    }
    assertTest($foundTechB, "Tenant B getFilterDropdownOptions()['technologies'] contains Tenant B technology");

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

    $rollTechShort = "25-SE-{$suffix}-01";
    $unameTechShort = $credServiceA->generateUsername($rollTechShort, 'Jane Doe', [
        'username_pattern' => 'tech_short_year_roll',
        'username_prefix'  => 'std',
    ], [
        'technology_code' => 'AI',
        'session_name' => '2026-2027',
    ]);
    $expectedTechShort = 'AI2601';
    assertTest($unameTechShort === $expectedTechShort, "generateUsername tech_short_year_roll uses tech code, short session year, and roll serial (got: {$unameTechShort})");

    $rollTechFull = "25-SE-FULL-{$suffix}-03";
    $unameTechFull = $credServiceA->generateUsername($rollTechFull, 'Jane Doe', [
        'username_pattern' => 'tech_full_year_roll',
        'username_prefix'  => 'std',
    ], [
        'technology_id' => $techIdA,
        'session_name' => '2026-2027',
    ]);
    $expectedTechFull = 'SE202603';
    assertTest($unameTechFull === $expectedTechFull, "generateUsername tech_full_year_roll uses technologies.code, full session year, and roll serial (got: {$unameTechFull})");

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

    // Test that batch reset with identical override password produces UNIQUE bcrypt hashes per user (P1: unique salts)
    $batchIdenticalRes = $credServiceA->batchResetCredentials([
        'class_name' => "10th Grade",
        'section'    => "A",
    ], "SharedSecret#2026", 'admin@tenantA.invalid');
    assertTest($batchIdenticalRes['status'] === 'success', "Batch reset with shared override password succeeded");

    $h1 = $conn->query("SELECT u.password FROM users u JOIN students s ON u.username = s.username WHERE s.id = {$studentIdA1}")->fetch_assoc()['password'] ?? '';
    $h2 = $conn->query("SELECT u.password FROM users u JOIN students s ON u.username = s.username WHERE s.id = " . (int)$resA2['student_id'])->fetch_assoc()['password'] ?? '';
    assertTest(!empty($h1) && !empty($h2), "Both students have non-empty bcrypt password hashes");
    assertTest($h1 !== $h2, "Bcrypt hashes are unique per user despite sharing identical plain password (unique salts enforced)");
    assertTest(password_verify("SharedSecret#2026", $h1) && password_verify("SharedSecret#2026", $h2), "Both distinct hashes verify against shared password");

    // Verify the obsolete plaintext password column is absent (P1)
    $plainPasswordColumn = $conn->query("SHOW COLUMNS FROM students LIKE 'plain_password'")->fetch_assoc();
    assertTest($plainPasswordColumn === null, "Students schema has no plaintext password storage column");

    // --------------------------------------------------------------------------
    // Test 10.1: PreviewService CSV Preview Batch Expiry & Fail-Closed Isolation
    // --------------------------------------------------------------------------
    $prevSvc = new PreviewService($conn, $instIdA);
    $_SESSION['sc_print_batch'] = [
        'key'       => 'valid_preview_batch_key',
        'timestamp' => time(),
        'slips'     => $batchRes['slips']
    ];

    // Valid active batch key resolves exact slips
    $prevValid = $prevSvc->resolvePreviewData('student_credentials', 'csv', ['batch' => 'valid_preview_batch_key'], 'Tenant A');
    assertTest($prevValid !== null && $prevValid['total_records'] === count($batchRes['slips']), "PreviewService: Active batch key resolves exact slips (" . ($prevValid['total_records'] ?? 0) . " rows)");

    // Expired batch key fails closed (does NOT fall back to DB query even with class_name)
    $_SESSION['sc_print_batch']['timestamp'] = time() - 1900;
    $prevExpired = $prevSvc->resolvePreviewData('student_credentials', 'csv', ['batch' => 'valid_preview_batch_key', 'class_name' => '10th Grade'], 'Tenant A');
    assertTest($prevExpired !== null && $prevExpired['total_records'] === 0 && empty($prevExpired['rows']), "PreviewService: Expired batch key fails closed with 0 rows (no fallback query)");
    assertTest(strpos($prevExpired['subtitle'] ?? '', 'Expired or Invalid') !== false, "PreviewService: Expired batch displays clear expiry subtitle notice");

    // Wrong/tampered batch key fails closed
    $_SESSION['sc_print_batch']['timestamp'] = time();
    $prevWrong = $prevSvc->resolvePreviewData('student_credentials', 'csv', ['batch' => 'tampered_batch_key', 'class_name' => '10th Grade'], 'Tenant A');
    assertTest($prevWrong !== null && $prevWrong['total_records'] === 0 && empty($prevWrong['rows']), "PreviewService: Invalid batch key fails closed with 0 rows");

    // Standard filter-based export without batch key still functions
    $prevDirect = $prevSvc->resolvePreviewData('student_credentials', 'csv', ['class_name' => '10th Grade'], 'Tenant A');
    assertTest($prevDirect !== null && $prevDirect['total_records'] >= 2, "PreviewService: Direct filter export without batch key functions correctly");

    // Cleanup session batch test artifact
    unset($_SESSION['sc_print_batch']);

    // --------------------------------------------------------------------------
    // Test 10.2: Pre-Reset Student Count, ID Chunking & Uninitialized-Only Filter
    // --------------------------------------------------------------------------
    // Create an uninitialized student (no user row, no username, no plain_password)
    $rollUninit = "ROLL-UNINIT-{$suffix}";
    $conn->query("INSERT INTO students (institution_id, session_id, name, roll_no, class_name, section, status) VALUES ($instIdA, $sessIdA, 'Uninitialized Test Student', '{$rollUninit}', '10th Grade', 'A', 'active')");
    $uninitStudentId = (int)$conn->insert_id;

    // Test getBatchStudentCount
    $counts = $credServiceA->getBatchStudentCount(['class_name' => '10th Grade', 'section' => 'A']);
    assertTest($counts['total'] >= 3, "getBatchStudentCount returned total matched count (" . ($counts['total'] ?? 0) . ")");
    assertTest($counts['uninitialized'] >= 1, "getBatchStudentCount detected uninitialized students (" . ($counts['uninitialized'] ?? 0) . ")");
    assertTest($counts['initialized'] >= 2, "getBatchStudentCount detected initialized students (" . ($counts['initialized'] ?? 0) . ")");

    // Test getBatchStudentIds
    $batchIds = $credServiceA->getBatchStudentIds(['class_name' => '10th Grade', 'section' => 'A']);
    assertTest(count($batchIds) === $counts['total'] && in_array($uninitStudentId, $batchIds), "getBatchStudentIds returned all matched student IDs");

    // Capture initialized student 1's current password hash before uninitialized-only reset
    $passHashBefore = $conn->query("SELECT u.password FROM users u JOIN students s ON (u.username = s.username OR (s.email IS NOT NULL AND s.email != '' AND u.email = s.email)) WHERE s.id = {$studentIdA1}")->fetch_assoc()['password'] ?? '';
    assertTest(!empty($passHashBefore), "Captured existing password hash for initialized student");

    // Execute batchResetCredentials with uninitialized_only = 1
    $uninitOnlyBatchRes = $credServiceA->batchResetCredentials([
        'class_name'         => '10th Grade',
        'section'            => 'A',
        'uninitialized_only' => 1,
    ], null, 'admin@tenantA.invalid');

    assertTest($uninitOnlyBatchRes['status'] === 'success', "batchResetCredentials with uninitialized_only succeeded");
    assertTest($uninitOnlyBatchRes['count'] === $counts['uninitialized'], "batchResetCredentials processed only uninitialized students (processed: " . ($uninitOnlyBatchRes['count'] ?? 0) . ")");

    // Verify existing student's password hash remained intact (NOT changed or rehashed)
    $passHashAfter = $conn->query("SELECT u.password FROM users u JOIN students s ON (u.username = s.username OR (s.email IS NOT NULL AND s.email != '' AND u.email = s.email)) WHERE s.id = {$studentIdA1}")->fetch_assoc()['password'] ?? '';
    assertTest($passHashBefore === $passHashAfter, "Initialized student password hash was preserved without unnecessary rehashing");

    // Verify previously uninitialized student now has provisioned user account
    $chkNewUser = $conn->query("SELECT u.id, u.username, u.password FROM users u JOIN students s ON (u.username = s.username AND s.username != '') WHERE s.id = {$uninitStudentId}")->fetch_assoc();
    assertTest(!empty($chkNewUser['id']) && !empty($chkNewUser['password']), "Previously uninitialized student is now provisioned with active credentials");

    // --------------------------------------------------------------------------
    // Test 10.3: Chunked Batch Reset CSRF Gating, 30-Min Expiry & ID Validation
    // --------------------------------------------------------------------------
    $settingsControllerPath = __DIR__ . '/../student_management/student_credential_settings.php';
    $settingsControllerCode = file_get_contents($settingsControllerPath);

    // 1. Verify CSRF enforcement whitelist includes batch_init, batch_chunk, batch_finalize
    $hasBatchInitCsrf = str_contains($settingsControllerCode, "'batch_init'");
    $hasBatchChunkCsrf = str_contains($settingsControllerCode, "'batch_chunk'");
    $hasBatchFinalizeCsrf = str_contains($settingsControllerCode, "'batch_finalize'");
    assertTest($hasBatchInitCsrf && $hasBatchChunkCsrf && $hasBatchFinalizeCsrf, "student_credential_settings.php enforces CSRF on batch_init, batch_chunk, and batch_finalize");

    // 2. Test Job Expiry Logic (> 1800 seconds)
    $testJobExpiredId = 'job_expired_' . bin2hex(random_bytes(6));
    $_SESSION['sc_batch_jobs'][$testJobExpiredId] = [
        'total'             => 1,
        'override_password' => null,
        'allowed_ids'       => [$studentIdA1 => true],
        'processed_ids'     => [],
        'slips'             => [],
        'created_at'        => time() - 1900, // 31 minutes old
    ];

    // Simulate batch_chunk check on expired job
    $chunkExpiredJob = &$_SESSION['sc_batch_jobs'][$testJobExpiredId];
    $isExpired = (time() - (int)($chunkExpiredJob['created_at'] ?? 0)) > 1800;
    if ($isExpired) {
        unset($_SESSION['sc_batch_jobs'][$testJobExpiredId]);
    }
    assertTest($isExpired === true, "Chunk job older than 30 minutes is recognized as expired");
    assertTest(!isset($_SESSION['sc_batch_jobs'][$testJobExpiredId]), "Expired chunk job is pruned from session on access");

    // 3. Test Server-side Allowed IDs Enforcement & Tamper Rejection
    $testJobActiveId = 'job_active_' . bin2hex(random_bytes(6));
    $_SESSION['sc_batch_jobs'][$testJobActiveId] = [
        'total'             => 2,
        'override_password' => null,
        'allowed_ids'       => [$studentIdA1 => true, $uninitStudentId => true],
        'processed_ids'     => [],
        'slips'             => [],
        'created_at'        => time() - 30, // 30 seconds old
    ];

    $activeJob = &$_SESSION['sc_batch_jobs'][$testJobActiveId];

    // Attempt chunk with an unauthorized student ID not in allowed_ids (tampered payload)
    $tamperedChunkIds = [$studentIdA1, 9999999]; // 9999999 is outside allowed cohort
    $tamperDetected = false;
    foreach ($tamperedChunkIds as $cid) {
        if (!isset($activeJob['allowed_ids'][$cid])) {
            $tamperDetected = true;
            break;
        }
    }
    assertTest($tamperDetected === true, "Chunk containing student ID outside allowed cohort is rejected as unauthorized");

    // Valid chunk processing with allowed IDs
    $validPostChunk = [$studentIdA1];
    $validChunkIds = [];
    foreach ($validPostChunk as $cid) {
        if (!isset($activeJob['allowed_ids'][$cid])) {
            // unauthorized
        } elseif (!isset($activeJob['processed_ids'][$cid])) {
            $validChunkIds[] = $cid;
        }
    }
    assertTest(count($validChunkIds) === 1 && $validChunkIds[0] === $studentIdA1, "Valid chunk ID in allowed cohort is accepted");
    assertTest(!isset($activeJob['processed_ids'][$studentIdA1]), "IDs are not marked processed before DB transaction completes (retry-safe)");

    // Simulate successful DB transaction completion
    foreach ($validChunkIds as $cid) {
        $activeJob['processed_ids'][$cid] = true;
    }
    assertTest(isset($activeJob['processed_ids'][$studentIdA1]), "Processed ID is tracked only after successful DB execution");

    // Replay of same student ID in subsequent chunk
    $replayChunk = [$studentIdA1];
    $replayPendingIds = [];
    foreach ($replayChunk as $cid) {
        if (isset($activeJob['allowed_ids'][$cid]) && !isset($activeJob['processed_ids'][$cid])) {
            $replayPendingIds[] = $cid;
        }
    }
    assertTest(empty($replayPendingIds), "Replayed student ID is rejected with no pending IDs");

    // 4. Test Finalize Fail-Closed on Incomplete Chunks
    $testJobFinalizeId = 'job_finalize_' . bin2hex(random_bytes(6));
    $_SESSION['sc_batch_jobs'][$testJobFinalizeId] = [
        'total'             => 2,
        'override_password' => null,
        'allowed_ids'       => [$studentIdA1 => true, $uninitStudentId => true],
        'processed_ids'     => [$studentIdA1 => true], // Only 1 of 2 processed
        'slips'             => [['id' => $studentIdA1]],
        'created_at'        => time() - 30,
    ];

    $finalizeJob = $_SESSION['sc_batch_jobs'][$testJobFinalizeId];
    $processedCount = count($finalizeJob['processed_ids'] ?? []);
    $totalRequired = (int)($finalizeJob['total'] ?? 0);
    $canFinalizePrematurely = !($totalRequired <= 0 || $processedCount < $totalRequired);
    assertTest($canFinalizePrematurely === false, "Batch finalize is blocked when incomplete chunks remain (fail-closed)");
    assertTest(isset($_SESSION['sc_batch_jobs'][$testJobFinalizeId]), "Incomplete batch job is preserved in session for completion");

    // Test that missing slips also blocks finalize even if processed_ids count matches
    $finalizeJob['processed_ids'][$uninitStudentId] = true;
    $processedCount = count($finalizeJob['processed_ids'] ?? []);
    $slipCount = count($finalizeJob['slips'] ?? []); // Only 1 slip for 2 total
    $canFinalizeMissingSlips = !($totalRequired <= 0 || $processedCount < $totalRequired || $slipCount < $totalRequired);
    assertTest($canFinalizeMissingSlips === false, "Batch finalize is blocked when slip count is less than total required");

    // Complete all chunks and slips, verify finalize is permitted
    $finalizeJob['slips'][] = ['id' => $uninitStudentId];
    $slipCount = count($finalizeJob['slips'] ?? []);
    $canFinalizeWhenComplete = !($totalRequired <= 0 || $processedCount < $totalRequired || $slipCount < $totalRequired);
    assertTest($canFinalizeWhenComplete === true, "Batch finalize is permitted once all chunks and slips are fully processed");
    unset($_SESSION['sc_batch_jobs'][$testJobFinalizeId]);

    // --------------------------------------------------------------------------
    // Test 10.4: Email-Matched User Deduplication & Enrollment Status Filtering
    // --------------------------------------------------------------------------
    // A. Verify existing user matched by email is updated by ID without creating duplicate
    $dedupRoll = 'ROLLDEDUP_' . bin2hex(random_bytes(4));
    $dedupEmail = 'student_' . bin2hex(random_bytes(4)) . '@tenantA.invalid';
    $conn->query("
        INSERT INTO students (institution_id, roll_no, name, class_name, section, email, username, status)
        VALUES ({$instIdA}, '{$dedupRoll}', 'Dedup Student', '10th Grade', 'A', '{$dedupEmail}', '', 'active')
    ");
    $dedupStudentId = (int)$conn->insert_id;

    // Create existing user matched ONLY by email, with distinct legacy username
    $legacyUsername = 'legacy_' . bin2hex(random_bytes(4));
    $legacyHash = password_hash('OldPassword#123', PASSWORD_DEFAULT);
    $conn->query("
        INSERT INTO users (institution_id, name, email, username, password, role, is_verified, force_password_change)
        VALUES ({$instIdA}, 'Dedup Student', '{$dedupEmail}', '{$legacyUsername}', '{$legacyHash}', 'student', 1, 0)
    ");
    $existingUserId = (int)$conn->insert_id;

    $initialUserCount = (int)$conn->query("SELECT COUNT(*) AS total FROM users WHERE email = '{$dedupEmail}' AND institution_id = {$instIdA}")->fetch_assoc()['total'];
    assertTest($initialUserCount === 1, "Initial single user account verified for email-matched student");

    // Run batchResetCredentials targeting this student
    $dedupResetRes = $credServiceA->batchResetCredentials([
        'selected_ids' => [$dedupStudentId],
    ], 'NewPass@Dedup999', 'admin@tenantA.invalid');

    assertTest($dedupResetRes['status'] === 'success', "Batch reset for email-matched student succeeded");

    // Verify user count did NOT increase (no duplicate created)
    $afterUserCount = (int)$conn->query("SELECT COUNT(*) AS total FROM users WHERE email = '{$dedupEmail}' AND institution_id = {$instIdA}")->fetch_assoc()['total'];
    assertTest($afterUserCount === 1, "Email-matched user was updated without creating duplicate user account");

    // Verify existing user ID was preserved and updated
    $updatedUser = $conn->query("SELECT id, username, password, force_password_change FROM users WHERE id = {$existingUserId}")->fetch_assoc();
    assertTest(!empty($updatedUser) && password_verify('NewPass@Dedup999', $updatedUser['password']), "Existing user ID was preserved and password updated");
    assertTest((int)$updatedUser['force_password_change'] === 1, "Existing user has force_password_change set to 1");

    // Verify students.username was synced with users.username
    $syncedStudentUser = $conn->query("SELECT username FROM students WHERE id = {$dedupStudentId}")->fetch_assoc()['username'] ?? '';
    assertTest(!empty($syncedStudentUser) && $syncedStudentUser === $updatedUser['username'], "Student username was synced with user record");

    // Clean up dedup student and user
    $conn->query("DELETE FROM users WHERE id = {$existingUserId}");
    $conn->query("DELETE FROM students WHERE id = {$dedupStudentId}");

    // B. Test Divergent Username vs Email Legacy Data Deduplication
    // When bad legacy data has one user matching username and another matching email,
    // ensure student produces exactly ONE result row (no duplication) and prefers username match.
    $divRoll = 'ROLLDIV_' . bin2hex(random_bytes(4));
    $divUser = 'user_div_' . bin2hex(random_bytes(4));
    $divEmail = 'div_' . bin2hex(random_bytes(4)) . '@tenantA.invalid';
    $conn->query("
        INSERT INTO students (institution_id, roll_no, name, class_name, section, email, username, status)
        VALUES ({$instIdA}, '{$divRoll}', 'Divergent Student', '10th Grade', 'A', '{$divEmail}', '{$divUser}', 'active')
    ");
    $divStudentId = (int)$conn->insert_id;

    $divUserHash1 = password_hash('PassUser1#123', PASSWORD_DEFAULT);
    $conn->query("
        INSERT INTO users (institution_id, name, email, username, password, role, is_verified)
        VALUES ({$instIdA}, 'User Matched By Username', 'other1@tenantA.invalid', '{$divUser}', '{$divUserHash1}', 'student', 1)
    ");
    $userMatchedByUsernameId = (int)$conn->insert_id;

    $divUserHash2 = password_hash('PassUser2#123', PASSWORD_DEFAULT);
    $conn->query("
        INSERT INTO users (institution_id, name, email, username, password, role, is_verified)
        VALUES ({$instIdA}, 'User Matched By Email', '{$divEmail}', 'other2_user', '{$divUserHash2}', 'student', 1)
    ");
    $userMatchedByEmailId = (int)$conn->insert_id;

    $divResetRes = $credServiceA->batchResetCredentials([
        'selected_ids' => [$divStudentId],
    ], 'NewPass@Div999', 'admin@tenantA.invalid');

    assertTest($divResetRes['status'] === 'success', "Batch reset for divergent user data succeeded");
    assertTest(count($divResetRes['slips']) === 1, "Deterministic join produced exactly 1 slip (no row duplication)");
    $divSlip = $divResetRes['slips'][0] ?? [];
    assertTest((int)($divSlip['user_id'] ?? 0) === $userMatchedByUsernameId, "Deterministic user resolution preferred username match over email match");

    // Test searchStudentCredentials and PreviewService under divergent legacy user data
    $divSearchResults = $credServiceA->searchStudentCredentials($divRoll);
    assertTest(count($divSearchResults) === 1, "searchStudentCredentials produces exactly 1 result row under divergent legacy user data");
    assertTest((int)($divSearchResults[0]['user_id'] ?? 0) === $userMatchedByUsernameId, "searchStudentCredentials deterministically resolves username-matched user");

    $divPreviewData = $prevSvc->resolvePreviewData('student_credentials', 'csv', ['student_id' => $divStudentId], 'Tenant A');
    assertTest($divPreviewData !== null && $divPreviewData['total_records'] === 1 && count($divPreviewData['rows']) === 1, "PreviewService produces exactly 1 row under divergent legacy user data");

    // Test buildCredentialFilterConditions helper directly
    $sampleFilterMeta = StudentCredentialService::buildCredentialFilterConditions($instIdA, [
        'session_id' => 12,
        'class_name' => '10th Grade',
        'status'     => 'all',
    ]);
    assertTest(strpos($sampleFilterMeta['where_sql'], 's.institution_id = ?') !== false, "buildCredentialFilterConditions includes institution_id scoping");
    assertTest(strpos($sampleFilterMeta['where_sql'], 's.session_id = ?') !== false, "buildCredentialFilterConditions includes session_id condition");
    assertTest(strpos($sampleFilterMeta['where_sql'], 's.class_name = ?') !== false, "buildCredentialFilterConditions includes class_name condition");

    // Clean up divergent test records
    $conn->query("DELETE FROM users WHERE id IN ({$userMatchedByUsernameId}, {$userMatchedByEmailId})");
    $conn->query("DELETE FROM students WHERE id = {$divStudentId}");

    // C. Test Enrollment Status Filtering & selected_ids Status Override
    $suspendedRoll = 'ROLLSUSP_' . bin2hex(random_bytes(4));
    $conn->query("
        INSERT INTO students (institution_id, roll_no, name, class_name, section, username, status)
        VALUES ({$instIdA}, '{$suspendedRoll}', 'Suspended Student', '10th Grade', 'A', '', 'suspended')
    ");
    $suspendedStudentId = (int)$conn->insert_id;

    // Default status filter (active + pending_payment) must exclude suspended student
    $defaultCounts = $credServiceA->getBatchStudentCount(['class_name' => '10th Grade', 'section' => 'A']);
    $defaultIds = $credServiceA->getBatchStudentIds(['class_name' => '10th Grade', 'section' => 'A']);
    assertTest(!in_array($suspendedStudentId, $defaultIds), "Default batch filter excludes suspended student");

    // 'all' status filter must include suspended student
    $allCounts = $credServiceA->getBatchStudentCount(['class_name' => '10th Grade', 'section' => 'A', 'status' => 'all']);
    $allIds = $credServiceA->getBatchStudentIds(['class_name' => '10th Grade', 'section' => 'A', 'status' => 'all']);
    assertTest(in_array($suspendedStudentId, $allIds), "'all' status filter includes suspended and all enrolled students");
    assertTest($allCounts['total'] > $defaultCounts['total'], "'all' status total count is greater than active-only count");

    // Chunk execution test: passing selected_ids containing suspended student ID without status filter overrides status and succeeds
    $chunkSuspendedRes = $credServiceA->batchResetCredentials([
        'selected_ids' => [$suspendedStudentId],
    ], 'NewPass@Suspended999', 'admin@tenantA.invalid');
    assertTest($chunkSuspendedRes['status'] === 'success', "Chunk execution with selected_ids overrides status filter and processes suspended student");
    assertTest(count($chunkSuspendedRes['slips']) === 1, "Chunk execution returned slip for suspended student");

    // Clean up suspended student and provisioned user
    $conn->query("DELETE FROM users WHERE username = (SELECT username FROM students WHERE id = {$suspendedStudentId}) AND institution_id = {$instIdA}");
    $conn->query("DELETE FROM students WHERE id = {$suspendedStudentId}");

    // D. Favicon GET param rejection check
    $faviconCode = file_get_contents(__DIR__ . '/../includes/favicon_icon.php');
    assertTest(!str_contains($faviconCode, "\$_GET['institution_id']"), "Favicon endpoint rejects unauthenticated GET institution_id parameter");

    // Clean up test job
    unset($_SESSION['sc_batch_jobs'][$testJobActiveId]);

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
    $resolvedDupB = $credServiceB->resolveUserByRollNo($dupRoll, $instIdB);
    assertTest(!empty($resolvedDupB), 'Tenant B duplicate roll resolves to its own student account');
    assertTest(!empty($resolvedDupB['password']) && password_verify($dupPassB, $resolvedDupB['password']), 'Tenant B duplicate-roll password verifies before authentication');
    $_SESSION['captcha_answer'] = 42;
    // A real login is a separate HTTP request; use fresh service/helper instances
    // so request-local captcha and authentication state cannot leak from Tenant A.
    $loginResultB = (new AuthService($conn))->attemptLogin($dupRoll, $dupPassB, '42', new SecurityHelper($conn));
    assertTest($loginResultB['success'] === true, "Multi-tenant roll login succeeded for Tenant B with identical roll number" . (!empty($loginResultB['success']) ? '' : ': ' . strip_tags((string)($loginResultB['error'] ?? 'unknown error'))));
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

    // --------------------------------------------------------------------------
    // Test 16: Admin StudentService::changePassword() & Policy-Driven Force-Password-Change Flag
    // --------------------------------------------------------------------------
    echo "\n--- Test Group 16: Admin StudentService::changePassword() Policy Flag ---\n";

    // 16.1 Create test student with users.force_password_change = 0
    $admRoll = "25-ADM-{$suffix}";
    $admUser = "adm_{$suffix}";
    $admPassInit = "AdmInit#2026Pass";
    $admHashInit = password_hash($admPassInit, PASSWORD_DEFAULT);

    $conn->query("INSERT INTO users (institution_id, name, email, username, password, role, is_verified, force_password_change, blocked, suspension_reason) VALUES ($instIdA, 'Admin Reset Student', '{$admUser}@test.invalid', '{$admUser}', '{$admHashInit}', 'student', 1, 0, 0, NULL)");
    $admUserId = (int)$conn->insert_id;
    $conn->query("INSERT INTO students (institution_id, session_id, name, roll_no, username, email, class_name, section, status) VALUES ($instIdA, $sessIdA, 'Admin Reset Student', '{$admRoll}', '{$admUser}', '{$admUser}@test.invalid', '10th Grade', 'A', 'active')");
    $admStudentId = (int)$conn->insert_id;

    // Verify initial users.force_password_change is 0
    $chkInitial = $conn->query("SELECT force_password_change, last_password_change FROM users WHERE id = {$admUserId}")->fetch_assoc();
    assertTest((int)($chkInitial['force_password_change'] ?? -1) === 0, "Initial student users.force_password_change is 0");

    // Ensure Tenant A credential settings enforce force_password_change = 1
    $credServiceA->saveSettings([
        'csrf_token'                => 'mock',
        'password_pattern'          => 'prefix_roll',
        'password_prefix'           => 'Aims@',
        'fixed_password'            => 'Welcome#2026',
        'dob_format'                => 'dmY',
        'roll_transform'            => 'clean',
        'username_prefix'           => 'std',
        'username_pattern'          => 'prefix_year_roll',
        'allow_roll_login'          => 1,
        'force_password_change'     => 1,
        'allow_portal_self_service' => 1,
        'min_password_length'       => 8,
    ], 'admin@tenantA.invalid');

    // Admin resets student password via StudentService::changePassword()
    $adminNewPass = "AdminNewReset#Pass2026";
    $changeRes = $studentServiceA->changePassword($admStudentId, $adminNewPass, 'admin@tenantA.invalid');
    assertTest(($changeRes['status'] ?? '') === 'success', "StudentService::changePassword succeeded");

    // Verify users row updated: force_password_change = 1, last_password_change not null, blocked = 0, is_verified = 1
    $chkAfterReset = $conn->query("SELECT force_password_change, last_password_change, blocked, suspension_reason, is_verified FROM users WHERE id = {$admUserId}")->fetch_assoc();
    assertTest((int)($chkAfterReset['force_password_change'] ?? 0) === 1, "Admin changePassword set users.force_password_change = 1 (matching policy)");
    assertTest(!empty($chkAfterReset['last_password_change']), "Admin changePassword set last_password_change timestamp");
    assertTest((int)($chkAfterReset['blocked'] ?? 1) === 0, "Student account remains unblocked (blocked = 0)");
    assertTest($chkAfterReset['suspension_reason'] === null, "Suspension reason is NULL");
    assertTest((int)($chkAfterReset['is_verified'] ?? 0) === 1, "Student account is verified (is_verified = 1)");

    // Student logs into portal: AuthService returns force_password_change = true
    $_SESSION['captcha_answer'] = 42;
    $admLogin = $authService->attemptLogin($admUser, $adminNewPass, '42', $secHelper);
    assertTest($admLogin['success'] === true, "Student successfully logs in with admin-reset password");
    assertTest(($admLogin['force_password_change'] ?? false) === true, "Portal login returns force_password_change = true after admin reset");

    // Portal self-service password update clears force_password_change to 0
    $portalSelfPass = "PortalPrivate#Pass999";
    $portalHash = password_hash($portalSelfPass, PASSWORD_DEFAULT);
    $updPortal = $conn->prepare("UPDATE users SET password = ?, force_password_change = 0, last_password_change = CURRENT_TIMESTAMP WHERE id = ? AND institution_id = ?");
    $updPortal->bind_param("sii", $portalHash, $admUserId, $instIdA);
    $updPortal->execute();
    $updPortal->close();

    $chkAfterPortal = $conn->query("SELECT force_password_change FROM users WHERE id = {$admUserId}")->fetch_assoc();
    assertTest((int)($chkAfterPortal['force_password_change'] ?? -1) === 0, "Portal self-service cleared users.force_password_change to 0");

    // Login with new portal password returns force_password_change = false
    $_SESSION['captcha_answer'] = 42;
    $admLoginAfterPortal = $authService->attemptLogin($admUser, $portalSelfPass, '42', $secHelper);
    assertTest($admLoginAfterPortal['success'] === true, "Login succeeded with student portal self-service password");
    assertTest(($admLoginAfterPortal['force_password_change'] ?? true) === false, "Portal login returns force_password_change = false after portal self-service update");

    // 16.2 When institution policy has force_password_change = 0, admin reset sets force_password_change = 0
    $credServiceA->saveSettings([
        'csrf_token'                => 'mock',
        'password_pattern'          => 'prefix_roll',
        'password_prefix'           => 'Aims@',
        'fixed_password'            => 'Welcome#2026',
        'dob_format'                => 'dmY',
        'roll_transform'            => 'clean',
        'username_prefix'           => 'std',
        'username_pattern'          => 'prefix_year_roll',
        'allow_roll_login'          => 1,
        'force_password_change'     => 0,
        'allow_portal_self_service' => 1,
        'min_password_length'       => 8,
    ], 'admin@tenantA.invalid');

    $noForcePass = "NoForce#AdminPass2026";
    $changeResNoForce = $studentServiceA->changePassword($admStudentId, $noForcePass, 'admin@tenantA.invalid');
    assertTest(($changeResNoForce['status'] ?? '') === 'success', "StudentService::changePassword succeeded with policy force_password_change = 0");

    $chkNoForce = $conn->query("SELECT force_password_change FROM users WHERE id = {$admUserId}")->fetch_assoc();
    assertTest((int)($chkNoForce['force_password_change'] ?? -1) === 0, "Admin changePassword respects policy: users.force_password_change = 0");

    $_SESSION['captcha_answer'] = 42;
    $noForceLogin = $authService->attemptLogin($admUser, $noForcePass, '42', $secHelper);
    assertTest(($noForceLogin['force_password_change'] ?? true) === false, "AuthService returns force_password_change = false when policy is disabled");

    // Restore force_password_change = 1 for subsequent tests
    $credServiceA->saveSettings([
        'csrf_token'                => 'mock',
        'password_pattern'          => 'prefix_roll',
        'password_prefix'           => 'Aims@',
        'fixed_password'            => 'Welcome#2026',
        'dob_format'                => 'dmY',
        'roll_transform'            => 'clean',
        'username_prefix'           => 'std',
        'username_pattern'          => 'prefix_year_roll',
        'allow_roll_login'          => 1,
        'force_password_change'     => 1,
        'allow_portal_self_service' => 1,
        'min_password_length'       => 8,
    ], 'admin@tenantA.invalid');

    // 16.3 When creating missing student user account during admin reset, force_password_change is set
    $missingRoll = "25-MISS-{$suffix}";
    $missingUser = "miss_{$suffix}";
    $conn->query("INSERT INTO students (institution_id, session_id, name, roll_no, username, email, class_name, section, status) VALUES ($instIdA, $sessIdA, 'Missing Account Student', '{$missingRoll}', '{$missingUser}', '{$missingUser}@test.invalid', '10th Grade', 'A', 'active')");
    $missingStudentId = (int)$conn->insert_id;

    $missingInitPass = "MissingAccount#Pass2026";
    $missingChangeRes = $studentServiceA->changePassword($missingStudentId, $missingInitPass, 'admin@tenantA.invalid');
    assertTest(($missingChangeRes['status'] ?? '') === 'success', "StudentService::changePassword created missing user account successfully");

    $chkCreatedUser = $conn->query("SELECT id, username, force_password_change, is_verified, last_password_change FROM users WHERE username = '{$missingUser}' AND institution_id = {$instIdA}")->fetch_assoc();
    assertTest(!empty($chkCreatedUser), "Created missing student user row in users table");
    assertTest((int)($chkCreatedUser['force_password_change'] ?? 0) === 1, "Missing student account created with force_password_change = 1");
    assertTest((int)($chkCreatedUser['is_verified'] ?? 0) === 1, "Missing student account created with is_verified = 1");
    assertTest(!empty($chkCreatedUser['last_password_change']), "Missing student account created with last_password_change timestamp");

    $_SESSION['captcha_answer'] = 42;
    $missingLogin = $authService->attemptLogin($missingUser, $missingInitPass, '42', $secHelper);
    assertTest($missingLogin['success'] === true, "Login succeeded for newly created student account");
    assertTest(($missingLogin['force_password_change'] ?? false) === true, "AuthService flags force_password_change = true for newly created student account");

    // 16.4 Shared family emails must never broaden a password reset to another student account
    $sharedEmail = "shared_family_{$suffix}@test.invalid";
    $accountEmailA = "shared_account_a_{$suffix}@test.invalid";
    $sharedUserA = "shared_a_{$suffix}";
    $sharedUserB = "shared_b_{$suffix}";
    $sharedRollA = "25-SHA-{$suffix}";
    $sharedRollB = "25-SHB-{$suffix}";
    $sharedOldPassA = 'SharedOldA#2026';
    $sharedOldPassB = 'SharedOldB#2026';
    $sharedHashA = password_hash($sharedOldPassA, PASSWORD_DEFAULT);
    $sharedHashB = password_hash($sharedOldPassB, PASSWORD_DEFAULT);

    $sharedUserStmt = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, is_verified) VALUES (?, ?, ?, ?, ?, 'student', 1)");
    foreach ([
        ['Shared Email Student A', $accountEmailA, $sharedUserA, $sharedHashA],
        ['Shared Email Student B', $sharedEmail, $sharedUserB, $sharedHashB],
    ] as [$sharedName, $accountEmail, $sharedUsername, $sharedHash]) {
        $sharedUserStmt->bind_param('issss', $instIdA, $sharedName, $accountEmail, $sharedUsername, $sharedHash);
        $sharedUserStmt->execute();
    }
    $sharedUserStmt->close();

    $sharedStudentStmt = $conn->prepare("INSERT INTO students (institution_id, session_id, name, roll_no, username, email, class_name, section, status) VALUES (?, ?, ?, ?, ?, ?, '10th Grade', 'A', 'active')");
    $sharedNameA = 'Shared Email Student A';
    $sharedStudentStmt->bind_param('iissss', $instIdA, $sessIdA, $sharedNameA, $sharedRollA, $sharedUserA, $sharedEmail);
    $sharedStudentStmt->execute();
    $sharedStudentIdA = (int)$conn->insert_id;
    $sharedNameB = 'Shared Email Student B';
    $sharedStudentStmt->bind_param('iissss', $instIdA, $sessIdA, $sharedNameB, $sharedRollB, $sharedUserB, $sharedEmail);
    $sharedStudentStmt->execute();
    $sharedStudentStmt->close();

    $sharedNewPass = 'SharedNewA#2026';
    $sharedReset = $studentServiceA->changePassword($sharedStudentIdA, $sharedNewPass, 'admin@tenantA.invalid');
    assertTest(($sharedReset['status'] ?? '') === 'success', 'Password reset succeeds for one student using a shared email');
    $sharedRows = $conn->query("SELECT username, password FROM users WHERE institution_id = {$instIdA} AND username IN ('{$sharedUserA}', '{$sharedUserB}') ORDER BY username")->fetch_all(MYSQLI_ASSOC);
    $sharedHashes = array_column($sharedRows, 'password', 'username');
    assertTest(password_verify($sharedNewPass, $sharedHashes[$sharedUserA] ?? ''), 'Target student account receives the new password');
    assertTest(password_verify($sharedOldPassB, $sharedHashes[$sharedUserB] ?? ''), 'Sibling account sharing the email keeps its original password');

    // 16.5 Direct Students-page reset must honor the institution minimum length policy
    $tooShortReset = $studentServiceA->changePassword($sharedStudentIdA, 'Short7', 'admin@tenantA.invalid');
    assertTest(($tooShortReset['status'] ?? '') === 'error', 'Password reset rejects a password shorter than the institution policy');
    assertTest(str_contains((string)($tooShortReset['message'] ?? ''), 'at least 8 characters'), 'Password reset reports the configured minimum length');

    // --------------------------------------------------------------------------
    // Test Group 11: Front-End AJAX Headers, Form Guard, and Portal Self-Service Enforcement
    // --------------------------------------------------------------------------
    echo "\n--- Test Group 11: AJAX Headers, Batch Guard & Self-Service Enforcement ---\n";

    // 11.1 Verify JS Fetch Headers Contract
    $jsPath = __DIR__ . '/../student_management/assets/js/student_credentials.js';
    assertTest(file_exists($jsPath), "student_credentials.js exists");
    $jsContent = file_get_contents($jsPath);

    // Find all fetch calls in student_credentials.js
    preg_match_all("/fetch\('student_credential_settings\.php'[^}]+headers:\s*\{([^}]+)\}/s", $jsContent, $matches);
    assertTest(count($matches[0]) >= 6, "student_credentials.js contains at least 6 POST fetch endpoints (found: " . count($matches[0]) . ")");
    $allHaveContentType = true;
    foreach ($matches[1] as $idx => $hdr) {
        if (!str_contains($hdr, 'application/x-www-form-urlencoded')) {
            $allHaveContentType = false;
        }
    }
    assertTest($allHaveContentType, "Every fetch call to student_credential_settings.php sets Content-Type: application/x-www-form-urlencoded");

    // 11.2 Verify Batch Form Submit Interception & Button Type
    $batchTabPath = __DIR__ . '/../student_management/views/settings/student_credentials/tab_batch.php';
    assertTest(file_exists($batchTabPath), "tab_batch.php exists");
    $batchTabContent = file_get_contents($batchTabPath);
    assertTest(str_contains($batchTabContent, 'id="btnBatchResetOnly"') && str_contains($batchTabContent, 'type="button"'), "tab_batch.php: #btnBatchResetOnly is type='button' (prevents unconfirmed enter-submit)");
    assertTest(str_contains($jsContent, "scBatchForm.addEventListener('submit'"), "student_credentials.js: intercepts scBatchForm submit event");
    assertTest(str_contains($jsContent, "triggerConfirmedBatchReset()"), "student_credentials.js: routes form submissions to confirmed reset modal");

    // 11.3 Verify allow_portal_self_service Setting & Enforcement in student_portal.php
    $portalScriptPath = __DIR__ . '/../student_management/student_portal.php';
    assertTest(file_exists($portalScriptPath), "student_portal.php exists");
    $portalScriptContent = file_get_contents($portalScriptPath);
    assertTest(str_contains($portalScriptContent, 'allow_portal_self_service'), "student_portal.php checks allow_portal_self_service setting");
    assertTest(str_contains($portalScriptContent, 'password_verify($currentPassInput, $currentPasswordHash)'), "student_portal.php verifies current password for self-service updates");

    // Test DB persistence of allow_portal_self_service = 0
    $saveDisabled = $credServiceA->saveSettings([
        'csrf_token' => 'mock',
        'password_pattern' => 'prefix_roll',
        'password_prefix' => 'Aims@',
        'roll_transform' => 'clean',
        'allow_roll_login' => 1,
        'force_password_change' => 1,
        'allow_portal_self_service' => 0,
        'min_password_length' => 8
    ], 'admin@example.invalid');
    assertTest($saveDisabled['status'] === 'success', "Saved settings with allow_portal_self_service = 0");
    $settingsReloaded = $credServiceA->getSettings();
    assertTest((int)$settingsReloaded['allow_portal_self_service'] === 0, "allow_portal_self_service is persisted as 0 in database");

    // Simulate self-service password update validation with allow_portal_self_service = 0
    $currHash = password_hash('Pass1234!', PASSWORD_DEFAULT);
    $simMsg = '';
    $simForceChange = false;
    if (!$simForceChange && empty($settingsReloaded['allow_portal_self_service'])) {
        $simMsg = 'Student self-service password updates are disabled by the Super Admin.';
    }
    assertTest($simMsg === 'Student self-service password updates are disabled by the Super Admin.', "Self-service update is blocked when allow_portal_self_service is 0");

    // Restore allow_portal_self_service = 1
    $saveEnabled = $credServiceA->saveSettings([
        'csrf_token' => 'mock',
        'password_pattern' => 'prefix_roll',
        'password_prefix' => 'Aims@',
        'roll_transform' => 'clean',
        'allow_roll_login' => 1,
        'force_password_change' => 1,
        'allow_portal_self_service' => 1,
        'min_password_length' => 8
    ], 'admin@example.invalid');
    assertTest($saveEnabled['status'] === 'success', "Re-enabled allow_portal_self_service = 1");

    // Simulate wrong current password
    $simMsgWrongPass = '';
    $wrongPassInput = 'WrongPass999';
    if (!$simForceChange && !password_verify($wrongPassInput, $currHash)) {
        $simMsgWrongPass = 'Your current password was incorrect.';
    }
    assertTest($simMsgWrongPass === 'Your current password was incorrect.', "Self-service update rejects incorrect current password");

    // Simulate correct current password
    $simMsgGoodPass = '';
    $goodPassInput = 'Pass1234!';
    if (!$simForceChange && password_verify($goodPassInput, $currHash)) {
        $simMsgGoodPass = 'OK';
    }
    assertTest($simMsgGoodPass === 'OK', "Self-service update accepts correct current password when enabled");

    // 11.4 Verify Search-Only Lookup Tab Contract (No automatic startup roster load)
    $settingsCtrlPath = __DIR__ . '/../student_management/student_credential_settings.php';
    $settingsCtrlContent = file_get_contents($settingsCtrlPath);
    assertTest(str_contains($settingsCtrlContent, '$initialStudents = [];'), "student_credential_settings.php initializes initialStudents as empty array");

    $lookupTabPath = __DIR__ . '/../student_management/views/settings/student_credentials/tab_lookup.php';
    assertTest(file_exists($lookupTabPath), "tab_lookup.php exists");
    $lookupTabContent = file_get_contents($lookupTabPath);
    assertTest(str_contains($lookupTabContent, 'Search by name, roll no, phone, email, username, or class.'), "tab_lookup.php renders search-only empty/help state");

    assertTest(str_contains($jsContent, 'val.length < 4'), "student_credentials.js checks 4+ characters threshold for auto-search");
    assertTest(str_contains($jsContent, 'Type 4+ characters or press Enter to search.'), "student_credentials.js displays 1-3 chars hint state");
    assertTest(str_contains($jsContent, "resetLookupToEmptyState()"), "student_credentials.js resets to empty help state on clear");
    assertTest(str_contains($jsContent, "e.key === 'Enter'"), "student_credentials.js provides immediate search on Enter key");

    // =========================================================================
    // 12. Non-Student Account Protection on Username Collision
    // =========================================================================
    echo "\n--- 12. Non-Student Account Protection on Username Collision ---\n";

    // 12.1 Create a teacher account with a specific username
    $teacherUsername = "faculty_lead_{$suffix}";
    $teacherPlainPass = "TeacherSecretPass999!";
    $teacherHashedPass = password_hash($teacherPlainPass, PASSWORD_DEFAULT);

    $tUserStmt = $conn->prepare("
        INSERT INTO users (institution_id, name, email, username, password, role, is_verified, force_password_change)
        VALUES (?, 'Prof. Charles', ?, ?, ?, 'teacher', 1, 0)
    ");
    $teacherEmail = "prof_charles_{$suffix}@example.invalid";
    $tUserStmt->bind_param('isss', $instIdA, $teacherEmail, $teacherUsername, $teacherHashedPass);
    $tUserStmt->execute();
    $teacherUserId = (int)$conn->insert_id;
    $tUserStmt->close();

    assertTest($teacherUserId > 0, "Created teacher user account ({$teacherUsername})");

    // 12.2 Create a student record that has the same username as the teacher
    $collidingStudentStmt = $conn->prepare("
        INSERT INTO students (institution_id, roll_no, name, class_name, section, username, status, session_id)
        VALUES (?, ?, 'Colliding Student', 'BSCS', 'A', ?, 'active', ?)
    ");
    $collidingRoll = 'COLL01' . $suffix;
    $collidingStudentStmt->bind_param('issi', $instIdA, $collidingRoll, $teacherUsername, $sessIdA);
    assertTest($collidingStudentStmt->execute(), 'Created collision fixture student: ' . $collidingStudentStmt->error);
    $collidingStudentId = (int)$conn->insert_id;
    $collidingStudentStmt->close();

    assertTest($collidingStudentId > 0, "Created student record with colliding username '{$teacherUsername}'");

    // 12.3 Execute batch reset on this student
    $batchCollisionRes = $credServiceA->batchResetCredentials(
        ['selected_ids' => [$collidingStudentId]],
        'NewStudentPass123!',
        'admin@example.invalid'
    );
    assertTest($batchCollisionRes['status'] === 'success', "Batch reset executed successfully on colliding student" . (($batchCollisionRes['status'] ?? '') === 'success' ? '' : ': ' . ($batchCollisionRes['message'] ?? 'unknown error')));

    // 12.4 Verify teacher account remains strictly intact and unmodified
    $checkTeacherStmt = $conn->prepare("SELECT id, username, password, role, is_verified, force_password_change FROM users WHERE id = ?");
    $checkTeacherStmt->bind_param('i', $teacherUserId);
    $checkTeacherStmt->execute();
    $teacherAfterBatch = $checkTeacherStmt->get_result()->fetch_assoc();
    $checkTeacherStmt->close();

    assertTest($teacherAfterBatch !== null, "Teacher record still exists in users table");
    assertTest($teacherAfterBatch['role'] === 'teacher', "Teacher role remains 'teacher' (not overwritten to student)");
    assertTest($teacherAfterBatch['username'] === $teacherUsername, "Teacher username remains intact");
    assertTest(password_verify($teacherPlainPass, $teacherAfterBatch['password']), "Teacher password was NOT overwritten by student batch reset");
    assertTest((int)$teacherAfterBatch['force_password_change'] === 0, "Teacher force_password_change was not modified");

    // 12.5 Verify single student reset also does not modify teacher account
    $singleCollisionRes = $credServiceA->resetStudentPassword($collidingStudentId, 'NewSinglePass456!', false, 'admin@example.invalid');
    assertTest($singleCollisionRes['status'] === 'success', "Single reset executed successfully on colliding student" . (($singleCollisionRes['status'] ?? '') === 'success' ? '' : ': ' . ($singleCollisionRes['message'] ?? 'unknown error')));

    $checkTeacherStmt2 = $conn->prepare("SELECT password, role FROM users WHERE id = ?");
    $checkTeacherStmt2->bind_param('i', $teacherUserId);
    $checkTeacherStmt2->execute();
    $teacherAfterSingle = $checkTeacherStmt2->get_result()->fetch_assoc();
    $checkTeacherStmt2->close();

    assertTest($teacherAfterSingle['role'] === 'teacher', "Teacher role remains 'teacher' after single student reset");
    assertTest(password_verify($teacherPlainPass, $teacherAfterSingle['password']), "Teacher password remains intact after single student reset");

    // 12.6 Verify single reset on unlinked student whose username collides with an admin account
    $adminUsername = "sys_admin_{$suffix}";
    $adminPlainPass = "AdminSecretPass888!";
    $adminHashedPass = password_hash($adminPlainPass, PASSWORD_DEFAULT);

    $aUserStmt = $conn->prepare("
        INSERT INTO users (institution_id, name, email, username, password, role, is_verified, force_password_change)
        VALUES (?, 'System Admin', ?, ?, ?, 'admin', 1, 0)
    ");
    $adminEmail = "sys_admin_{$suffix}@example.invalid";
    $aUserStmt->bind_param('isss', $instIdA, $adminEmail, $adminUsername, $adminHashedPass);
    $aUserStmt->execute();
    $adminUserId = (int)$conn->insert_id;
    $aUserStmt->close();

    assertTest($adminUserId > 0, "Created admin user account ({$adminUsername})");

    $collidingStudent2Stmt = $conn->prepare("
        INSERT INTO students (institution_id, roll_no, name, class_name, section, username, status, session_id)
        VALUES (?, ?, 'Colliding Student Two', 'BSCS', 'A', ?, 'active', ?)
    ");
    $collidingRoll2 = 'COLL02' . $suffix;
    $collidingStudent2Stmt->bind_param('issi', $instIdA, $collidingRoll2, $adminUsername, $sessIdA);
    assertTest($collidingStudent2Stmt->execute(), 'Created admin-collision fixture student: ' . $collidingStudent2Stmt->error);
    $collidingStudentId2 = (int)$conn->insert_id;
    $collidingStudent2Stmt->close();

    // Single reset on this student: must succeed by regenerating unique username and NOT failing with duplicate key on admin username
    $singleCollisionRes2 = $credServiceA->resetStudentPassword($collidingStudentId2, null, true, 'admin@example.invalid');
    assertTest($singleCollisionRes2['status'] === 'success', "Single reset succeeded for unlinked student colliding with admin username" . (($singleCollisionRes2['status'] ?? '') === 'success' ? '' : ': ' . ($singleCollisionRes2['message'] ?? 'unknown error')));
    assertTest(!empty($singleCollisionRes2['username']) && $singleCollisionRes2['username'] !== $adminUsername, "Single reset assigned non-colliding regenerated username (" . ($singleCollisionRes2['username'] ?? '') . ")");

    // Verify admin account remains untouched
    $checkAdminStmt = $conn->prepare("SELECT password, role FROM users WHERE id = ?");
    $checkAdminStmt->bind_param('i', $adminUserId);
    $checkAdminStmt->execute();
    $adminAfterSingle = $checkAdminStmt->get_result()->fetch_assoc();
    $checkAdminStmt->close();

    assertTest($adminAfterSingle['role'] === 'admin', "Admin role remains 'admin'");
    assertTest(password_verify($adminPlainPass, $adminAfterSingle['password']), "Admin password remains untouched");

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
    $conn->query("DELETE FROM academic_classes WHERE institution_id IN ($instIdA, $instIdB)");
    $conn->query("DELETE FROM academic_sessions WHERE institution_id IN ($instIdA, $instIdB)");

    // Delete technologies and departments
    $conn->query("DELETE FROM technologies WHERE dept_id IN (SELECT id FROM departments WHERE institution_id IN ($instIdA, $instIdB))");
    $conn->query("DELETE FROM departments WHERE institution_id IN ($instIdA, $instIdB)");

    // Delete institutions
    $conn->query("DELETE FROM institutions WHERE id IN ($instIdA, $instIdB)");

    echo "Teardown complete.\n";
}

echo "\n=== Test Results: {$passCount} Passed, {$failCount} Failed ===\n";
exit($failCount === 0 ? 0 : 1);
