<?php
/**
 * ScholarAIMS v4.4.0-rc1 Isolated Packaged Schema and Smoke Test Suite
 *
 * Performs:
 * 1. Extraction of dist/scholaraims-v4.4.0-rc1-production.zip into C:\xampp\htdocs\scholaraims_release_test_440rc1
 * 2. Configuration of isolated .env for database scholaraims_release_test_440rc1 and creation of install.lock
 * 3. Fresh schema import and migration runner execution
 * 4. Packaged functional validation across FeeService split, FoxPro parity, installments, BRV vouchers, reports, and disabled bank scroll
 * 5. Clean teardown of RELEASE_TEST_ fixtures
 *
 * Usage:
 *   php tests/test_packaged_release_440rc1_install_and_smoke.php
 */

$htdocsRoot = realpath('C:/xampp/htdocs');
if ($htdocsRoot === false) {
    fwrite(STDERR, "[SAFETY ERROR] C:/xampp/htdocs could not be resolved.\n");
    exit(1);
}
$expectedDir = str_replace('\\', '/', $htdocsRoot) . '/scholaraims_release_test_440rc1';
$expectedDb  = 'scholaraims_release_test_440rc1';

$targetDir = $expectedDir;
$targetDb  = $expectedDb;

echo "=================================================================\n";
echo " SCHOLARAIMS v4.4.0-rc1 ISOLATED PACKAGED SCHEMA & SMOKE VALIDATION\n";
echo " Target Directory: {$targetDir}\n";
echo " Target Database:  {$targetDb}\n";
echo "=================================================================\n\n";

// Safety check 1: Prevent running against dev repository or dev database
if ($targetDir !== $expectedDir || $targetDir === str_replace('\\', '/', realpath(dirname(__DIR__)))) {
    fwrite(STDERR, "[SAFETY ERROR] Target directory is invalid or matches dev checkout: {$targetDir}\n");
    exit(1);
}

if (file_exists($targetDir)) {
    $resolvedTarget = realpath($targetDir);
    if ($resolvedTarget === false || str_replace('\\', '/', $resolvedTarget) !== $expectedDir) {
        fwrite(STDERR, "[SAFETY ERROR] Existing target resolves outside the exact release-test directory: {$resolvedTarget}\n");
        exit(1);
    }
}

if ($targetDb !== 'scholaraims_release_test_440rc1') {
    fwrite(STDERR, "[SAFETY ERROR] Target database is not scholaraims_release_test_440rc1: {$targetDb}\n");
    exit(1);
}

$zipFile = dirname(__DIR__) . '/dist/scholaraims-v4.4.0-rc1-production.zip';
if (!is_file($zipFile)) {
    fwrite(STDERR, "[ERROR] Release package not found at: {$zipFile}\n");
    exit(1);
}

echo "Source Archive: " . basename($zipFile) . " (" . number_format(filesize($zipFile)) . " bytes)\n";
echo "Archive SHA-256: " . hash_file('sha256', $zipFile) . "\n\n";

$passCount = 0;
$failCount = 0;

function report(string $name, bool $pass, string $detail = ''): void {
    global $passCount, $failCount;
    if ($pass) {
        echo "  [PASS] {$name}" . ($detail ? " ({$detail})" : '') . " ✅\n";
        $passCount++;
    } else {
        echo "  [FAIL] {$name}" . ($detail ? " - {$detail}" : '') . " ❌\n";
        $failCount++;
    }
}

function runPackagedRouteProbe(string $targetDir, string $mode, int $userId = 0, int $institutionId = 0): array {
    $sessionId = 'sa-rel-' . $mode . '-' . bin2hex(random_bytes(4));
    if ($mode !== 'anonymous') {
        $sessionCode = <<<'PHP'
    session_name('scholaraims_rel_sess_440rc1');
    session_id($argv[1]);
    session_start();
    $_SESSION = [
        'user_id' => (int)$argv[3],
        'institution_id' => (int)$argv[4],
        'email' => 'admin_a@rel.test',
        'role' => $argv[2] === 'rbac' ? 'staff' : 'institution_admin',
        'permissions' => $argv[2] === 'rbac' ? [] : ['all'],
        'perms_refresh_time' => time(),
        'csrf_token' => 'expected-token',
    ];
    session_write_close();
PHP;
        $tmpChild = sys_get_temp_dir() . '/sa_session_probe_' . bin2hex(random_bytes(4)) . '.php';
        file_put_contents($tmpChild, "<?php\n" . $sessionCode);
        $sessionOutput = [];
        $sessionExit = 0;
        exec(
            escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmpChild) . ' ' . escapeshellarg($sessionId) . ' ' .
            escapeshellarg($mode) . " {$userId} {$institutionId} 2>&1",
            $sessionOutput,
            $sessionExit
        );
        @unlink($tmpChild);
        if ($sessionExit !== 0) {
            return ['exit_code' => $sessionExit, 'http_code' => 0, 'output' => implode("\n", $sessionOutput)];
        }
    }

    $curl = curl_init('http://localhost/scholaraims_release_test_440rc1/student_management/fees.php?ajax=1');
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query(['action' => 'upload_bank_scroll', 'csrf_token' => 'invalid-token']),
        CURLOPT_HTTPHEADER => ['X-Requested-With: XMLHttpRequest'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 15,
    ]);
    if ($mode !== 'anonymous') {
        curl_setopt($curl, CURLOPT_COOKIE, 'scholaraims_rel_sess_440rc1=' . $sessionId);
    }
    $body = curl_exec($curl);
    $httpCode = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $curlError = curl_error($curl);
    curl_close($curl);

    return [
        'exit_code' => $body === false ? 1 : 0,
        'http_code' => $httpCode,
        'output' => $body === false ? $curlError : $body,
    ];
}

// -------------------------------------------------------------
// STEP 1: PREPARE ISOLATED DIRECTORY
// -------------------------------------------------------------
echo "[STEP 1: DIRECTORY PREPARATION & EXTRACTION]\n";

function rrmdir(string $dir): void {
    if (!is_dir($dir)) return;
    $items = scandir($dir);
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') continue;
        $path = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_link($path)) {
            @unlink($path);
        } elseif (is_dir($path)) {
            rrmdir($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
}

if (is_dir($targetDir)) {
    rrmdir($targetDir);
}
mkdir($targetDir, 0755, true);

$zip = new ZipArchive();
if ($zip->open($zipFile) !== true) {
    fwrite(STDERR, "[ERROR] Could not open zip: {$zipFile}\n");
    exit(1);
}
$unsafeEntries = [];
for ($i = 0; $i < $zip->numFiles; $i++) {
    $entry = str_replace('\\', '/', $zip->getNameIndex($i));
    if (preg_match('#(?:^|/)\.\.(?:/|$)#', $entry) || str_starts_with($entry, '/') || preg_match('/^[A-Za-z]:/', $entry)) {
        $unsafeEntries[] = $entry;
    }
}
if ($unsafeEntries) {
    $zip->close();
    fwrite(STDERR, "[SAFETY ERROR] Unsafe archive paths detected.\n");
    exit(1);
}
$zip->extractTo($targetDir);
$extractedCount = $zip->numFiles;
$zip->close();

report("Extracted v4.4.0-rc1 ZIP into isolated test directory", is_file($targetDir . '/includes/FeeService.php'), "{$extractedCount} files extracted");

// -------------------------------------------------------------
// STEP 2: CONFIGURE ISOLATED .ENV & INSTALL.LOCK & LICENSE KEY
// -------------------------------------------------------------
echo "\n[STEP 2: ISOLATED ENVIRONMENT SETUP]\n";

$appKey = bin2hex(random_bytes(32));
$envContent = "# Database Configuration
DB_HOST=localhost
DB_NAME={$targetDb}
DB_USER=root
DB_PASS=

# Security
APP_KEY={$appKey}
SESSION_SECURE_COOKIE=false
SESSION_NAME=scholaraims_rel_sess_440rc1

# Application
APP_ENV=production
APP_DEBUG=false

# Licensing
LICENSE_SERVER_URL=https://scholaraims.pro/
LICENSE_VERIFY_URL=http://localhost/scholaraims/license_server/api/verify-license.php
";

file_put_contents($targetDir . '/.env', $envContent);
report("Created isolated .env targeting {$targetDb}", is_file($targetDir . '/.env'));

// Fresh install completes with install.lock
file_put_contents($targetDir . '/install/install.lock', date('c'));
report("Created install/install.lock for post-install operational mode", is_file($targetDir . '/install/install.lock'));

// Create a fresh smoke-only cache bound to the isolated package APP_KEY.
if (!is_dir($targetDir . '/config')) {
    mkdir($targetDir . '/config', 0755, true);
}
$localKey = hash('sha256', 'license_local_key_' . $appKey);
$licenseData = json_encode([
    'license_key' => 'RELEASE-TEST-440RC1',
    'email' => 'release_test_440rc1@scholaraims.test',
    'license_type' => 'single',
    'expires' => 'lifetime',
    'domain' => 'localhost',
    'status' => 'active',
]);
$iv = random_bytes(openssl_cipher_iv_length('aes-256-cbc'));
$encrypted = openssl_encrypt($licenseData, 'aes-256-cbc', $localKey, 0, $iv);
$payload = base64_encode($iv . $encrypted);
$licenseStorage = json_encode([
    'payload' => $payload,
    'signature' => hash_hmac('sha256', $payload, $localKey),
    'timestamp' => time(),
]);
file_put_contents($targetDir . '/config/license.key', $licenseStorage);
report("Provisioned isolated smoke-only license cache", is_file($targetDir . '/config/license.key'));

// -------------------------------------------------------------
// STEP 3: FRESH DATABASE CREATION & SCHEMA INSTALLATION
// -------------------------------------------------------------
echo "\n[STEP 3: FRESH DATABASE CREATION & SCHEMA INSTALLATION]\n";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = new mysqli('localhost', 'root', '');
if ($conn->connect_error) {
    fwrite(STDERR, "[ERROR] Could not connect to MySQL: {$conn->connect_error}\n");
    exit(1);
}
$conn->set_charset('utf8mb4');

// Verify DB name safety before dropping/creating
if ($targetDb !== $expectedDb || !preg_match('/^scholaraims_release_test_440rc1$/D', $targetDb)) {
    fwrite(STDERR, "[SAFETY ERROR] Refusing destructive database operation for: {$targetDb}\n");
    exit(1);
}
echo "  Executing: DROP DATABASE IF EXISTS `{$targetDb}`\n";
$conn->query("DROP DATABASE IF EXISTS `{$targetDb}`");
echo "  Executing: CREATE DATABASE `{$targetDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci\n";
$conn->query("CREATE DATABASE `{$targetDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$conn->select_db($targetDb);

$schemaSqlFile = $targetDir . '/install/schema.sql';
if (!is_file($schemaSqlFile)) {
    fwrite(STDERR, "[ERROR] schema.sql missing in extracted package: {$schemaSqlFile}\n");
    exit(1);
}

$schemaSql = file_get_contents($schemaSqlFile);
if (!$conn->multi_query($schemaSql)) {
    fwrite(STDERR, "[ERROR] Failed to run schema.sql: {$conn->error}\n");
    exit(1);
}
while ($conn->more_results() && $conn->next_result()) {
    if ($res = $conn->store_result()) {
        $res->free();
    }
}
$tableCount = $conn->query("SHOW TABLES")->num_rows;
report("Fresh schema installed from packaged install/schema.sql", $conn->errno === 0 && $tableCount >= 100, "{$tableCount} tables created");

// Assert Bank Scroll tables are NOT in base schema
$chkBatches = $conn->query("SHOW TABLES LIKE 'fee_bank_scroll_batches'")->num_rows;
$chkRows    = $conn->query("SHOW TABLES LIKE 'fee_bank_scroll_rows'")->num_rows;
report("Bank Scroll tables fee_bank_scroll_batches/rows are absent from fresh install", $chkBatches === 0 && $chkRows === 0);

// -------------------------------------------------------------
// STEP 4: DATABASE MIGRATIONS RUNNER
// -------------------------------------------------------------
echo "\n[STEP 4: RUN PACKAGED DATABASE MIGRATIONS]\n";

// Execute packaged migration runner via subprocess in target directory with --database flag
$migOut = [];
$migCode = 0;
exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($targetDir . '/tools/run_database_migrations.php') . ' --database=' . escapeshellarg($targetDb) . ' 2>&1', $migOut, $migCode);
$migOutputStr = implode("\n", $migOut);
report("Packaged migration runner exited successfully (code 0)", $migCode === 0);

// Verify migrations ledger
$resV = $conn->query("SELECT version FROM schema_version");
$appliedVersions = [];
if ($resV) {
    while ($row = $resV->fetch_assoc()) {
        $appliedVersions[] = $row['version'];
    }
}

$m056Applied = in_array('m056_fee_bank_scroll_reconciliation', $appliedVersions, true);
$m069Applied = in_array('m069_invoice_installment_metadata', $appliedVersions, true);
$m070Applied = in_array('m070_foxpro_installment_snapshots', $appliedVersions, true);

report("Migration m056_fee_bank_scroll_reconciliation applied and recorded", $m056Applied);
report("Migration m069_invoice_installment_metadata applied and recorded", $m069Applied);
report("Migration m070_foxpro_installment_snapshots applied and recorded", $m070Applied);

// Check column additions from m069
$chkGroupCol   = $conn->query("SHOW COLUMNS FROM fee_invoices LIKE 'installment_group_id'")->num_rows;
$chkNoCol      = $conn->query("SHOW COLUMNS FROM fee_invoices LIKE 'installment_no'")->num_rows;
$chkCountCol   = $conn->query("SHOW COLUMNS FROM fee_invoices LIKE 'installment_count'")->num_rows;
$chkAcadYearCol = $conn->query("SHOW COLUMNS FROM fee_invoices LIKE 'academic_year_no'")->num_rows;
report("m069 installment identity columns exist on fee_invoices", $chkGroupCol > 0 && $chkNoCol > 0 && $chkCountCol > 0 && $chkAcadYearCol > 0);

// Check tables created by m070
$chkLegacyYear = $conn->query("SHOW TABLES LIKE 'fee_legacy_year_balances'")->num_rows;
$chkLegacyInst = $conn->query("SHOW TABLES LIKE 'fee_legacy_installments'")->num_rows;
report("m070 FoxPro legacy snapshot tables exist", $chkLegacyYear > 0 && $chkLegacyInst > 0);

// Confirm Bank Scroll tables remain absent
$chkBatchesPost = $conn->query("SHOW TABLES LIKE 'fee_bank_scroll_batches'")->num_rows;
report("Bank Scroll tables remain absent after m056 non-destructive migration", $chkBatchesPost === 0);

// -------------------------------------------------------------
// STEP 5: PACKAGED FEESERVICE REFLECTION & METHOD COUNTS
// -------------------------------------------------------------
echo "\n[STEP 5: PACKAGED FEESERVICE REFLECTION AUDIT]\n";

// Load from isolated target directory
require_once $targetDir . '/includes/version.php';
require_once $targetDir . '/includes/FeeService.php';

$feeRef = new ReflectionClass('FeeService');
$publicMethods = $feeRef->getMethods(ReflectionMethod::IS_PUBLIC);
$totalMethods  = $feeRef->getMethods();

report("SA_VERSION in packaged version.php is 4.4.0-rc1", defined('SA_VERSION') && SA_VERSION === '4.4.0-rc1', SA_VERSION);
report("Packaged FeeService has exactly 86 public methods", count($publicMethods) === 86, count($publicMethods) . " found");
report("Packaged FeeService has exactly 89 total methods", count($totalMethods) === 89, count($totalMethods) . " found");

$hasPrivateConcessionHelpers =
    $feeRef->hasMethod('allocateInvoiceDiscountToItems') &&
    $feeRef->hasMethod('calculateConcessionAmount') &&
    $feeRef->hasMethod('getActiveConcessionPolicyForPlan');
report("Packaged FeeService retains 3 private concession helpers", $hasPrivateConcessionHelpers);

// -------------------------------------------------------------
// STEP 6: PACKAGED FUNCTIONAL SMOKE TESTS (PHASE F)
// -------------------------------------------------------------
echo "\n[STEP 6: PACKAGED-BUILD FUNCTIONAL SMOKE TESTS]\n";

$createdFixtureIds = [
    'institutions' => [],
    'sessions'     => [],
    'users'        => [],
    'students'     => [],
    'fee_plans'    => [],
    'invoices'     => [],
    'payments'     => [],
    'vouchers'     => [],
    'accounts'     => [],
];

try {
    // 1. Create Test Institution A & Session A
    $instNameA = 'RELEASE_TEST_FEE_SPLIT_INST_A';
    $conn->query("INSERT INTO institutions (institution_name, institution_code, email, approval_status) VALUES ('{$instNameA}', 'REL-A-01', 'inst_a@scholaraims.test', 'approved')");
    $instIdA = $conn->insert_id;
    $createdFixtureIds['institutions'][] = $instIdA;

    $conn->query("INSERT INTO academic_sessions (institution_id, session_name, is_active, start_date, end_date) VALUES ({$instIdA}, 'RELEASE_TEST_SESSION_A', 1, '2026-01-01', '2026-12-31')");
    $sessionIdA = $conn->insert_id;
    $createdFixtureIds['sessions'][] = $sessionIdA;

    // Create Chart of Accounts for Institution A for Daybook integration
    $conn->query("INSERT INTO accounting_accounts (institution_id, account_code, account_name, account_type, is_bank_account, is_active) VALUES ({$instIdA}, '1002', 'RELEASE_TEST Bank Account', 'asset', 1, 1)");
    $bankAccId = $conn->insert_id;
    $createdFixtureIds['accounts'][] = $bankAccId;

    $conn->query("INSERT INTO accounting_accounts (institution_id, account_code, account_name, account_type, is_cash_account, is_active) VALUES ({$instIdA}, '1001', 'RELEASE_TEST Cash Account', 'asset', 1, 1)");
    $cashAccId = $conn->insert_id;
    $createdFixtureIds['accounts'][] = $cashAccId;

    $conn->query("INSERT INTO accounting_accounts (institution_id, account_code, account_name, account_type, is_active) VALUES ({$instIdA}, '4001', 'RELEASE_TEST Tuition Fee Income', 'income', 1)");
    $incAccId = $conn->insert_id;
    $createdFixtureIds['accounts'][] = $incAccId;

    // Create Test Institution B & Session B for strict multi-tenant tests
    $instNameB = 'RELEASE_TEST_FEE_SPLIT_INST_B';
    $conn->query("INSERT INTO institutions (institution_name, institution_code, email, approval_status) VALUES ('{$instNameB}', 'REL-B-01', 'inst_b@scholaraims.test', 'approved')");
    $instIdB = $conn->insert_id;
    $createdFixtureIds['institutions'][] = $instIdB;

    $conn->query("INSERT INTO academic_sessions (institution_id, session_name, is_active, start_date, end_date) VALUES ({$instIdB}, 'RELEASE_TEST_SESSION_B', 1, '2026-01-01', '2026-12-31')");
    $sessionIdB = $conn->insert_id;
    $createdFixtureIds['sessions'][] = $sessionIdB;

    // Users
    $adminPass = password_hash('Pass123!', PASSWORD_BCRYPT);
    $conn->query("INSERT INTO users (name, slug, email, username, password, role, permissions, institution_id, is_verified) VALUES ('Admin A', 'admin-a', 'admin_a@rel.test', 'admin_a_rel', '{$adminPass}', 'institution_admin', 'all', {$instIdA}, 1)");
    $userIdA = $conn->insert_id;
    $createdFixtureIds['users'][] = $userIdA;

    $conn->query("INSERT INTO users (name, slug, email, username, password, role, permissions, institution_id, is_verified) VALUES ('Admin B', 'admin-b', 'admin_b@rel.test', 'admin_b_rel', '{$adminPass}', 'institution_admin', 'all', {$instIdB}, 1)");
    $userIdB = $conn->insert_id;
    $createdFixtureIds['users'][] = $userIdB;

    report("Created test institutions Inst A (ID: {$instIdA}) and Inst B (ID: {$instIdB})", $instIdA > 0 && $instIdB > 0);

    // Student A1
    $conn->query("INSERT INTO students (institution_id, session_id, name, father_name, roll_no, class_name, section, status) VALUES ({$instIdA}, {$sessionIdA}, 'RELEASE_TEST_Student One', 'Father One', 'ADM-REL-01', 'Class 10', 'A', 'active')");
    $studentIdA = $conn->insert_id;
    $createdFixtureIds['students'][] = $studentIdA;
    report("Created test student A1", $studentIdA > 0, "Student ID: {$studentIdA}");

    // Instantiate FeeService for Institution A
    $feeServiceA = new FeeService($conn, $instIdA, $sessionIdA);
    report("Instantiated packaged FeeService for Institution A", $feeServiceA instanceof FeeService);

    // 2. Create Fee Head & Fee Plan with itemized heads and short code
    $saveHeadRes = $feeServiceA->saveFeeHead('Tuition Fee', 'tuition_academic', 6000.00, 'TUIT');
    $headId = (int)($saveHeadRes['head_id'] ?? 1);

    $savePlanRes = $feeServiceA->savePlan(
        0,
        'RELEASE_TEST_PLAN_2026',
        'monthly',
        'Test plan for packaging validation',
        null,
        null,
        null,
        $sessionIdA,
        ['Tuition Fee'],
        [6000.00],
        [],
        [],
        [],
        [],
        [],
        'admin_a@rel.test',
        [$headId],
        'REL-PL-01'
    );
    $planRow = $conn->query("SELECT id FROM fee_plans WHERE institution_id = {$instIdA} AND name = 'RELEASE_TEST_PLAN_2026'")->fetch_assoc();
    $planIdA = (int)($planRow['id'] ?? 0);
    $createdFixtureIds['fee_plans'][] = $planIdA;
    report("Created Fee Plan with short code and fee heads", ($savePlanRes['status'] ?? '') === 'success' && $planIdA > 0, "Plan ID: {$planIdA}");

    // 3. Create Invoice from Plan
    $invRes = $feeServiceA->createInvoice(
        $studentIdA,
        'Tuition Invoice 2026',
        6000.00,
        '2026-10-15',
        $planIdA,
        $userIdA,
        'admin_a@rel.test',
        ['institution_name' => $instNameA],
        null
    );
    $parentInvId = $invRes['invoice_id'] ?? null;
    $createdFixtureIds['invoices'][] = $parentInvId;
    report("Created Invoice from Plan", $parentInvId !== null, "Invoice ID: {$parentInvId}");

    // 4. Split Invoice into 3 Installments
    $splitRes = $feeServiceA->splitInvoice($parentInvId, 3, ['2026-10-15', '2026-11-15', '2026-12-15'], 'admin_a@rel.test');
    report("Split invoice into 3 installments", ($splitRes['status'] ?? '') === 'success', ($splitRes['message'] ?? ''));

    // Check installments in database
    $instRowsRes = $conn->query("SELECT id, total_amount, paid_amount, due_date, installment_no, installment_count, installment_group_id FROM fee_invoices WHERE installment_group_id = {$parentInvId} OR id = {$parentInvId} ORDER BY id");
    $installments = $instRowsRes->fetch_all(MYSQLI_ASSOC);
    foreach ($installments as $instRow) {
        $createdFixtureIds['invoices'][] = $instRow['id'];
    }

    $childInstallments = array_filter($installments, fn($r) => (int)($r['installment_no'] ?? 0) > 0);
    $splitSum = array_sum(array_column($childInstallments, 'total_amount'));
    report("Confirm 3 installment rows generated", count($childInstallments) === 3, count($childInstallments) . " rows");
    report("Confirm installment totals exactly equal parent invoice total (6000.00)", abs($splitSum - 6000.00) < 0.01, "Sum: {$splitSum}");

    // 5. Dashboard Aggregations (Do not double-count parent)
    $metrics = $feeServiceA->getDashboardMetrics();
    $billed = (float)($metrics['total_billed'] ?? 0);
    report("Confirm dashboard metrics calculate total billed without double-counting", abs($billed - 6000.00) < 0.01, "Total Billed: {$billed}");

    // 6. Record Cash Payment on Installment 1
    $childRows = array_values($childInstallments);
    $inst1Id = $childRows[0]['id'];
    $payCashRes = $feeServiceA->recordPayment(
        $inst1Id,
        2000.00,
        'cash',
        $userIdA,
        'admin_a@rel.test',
        ['institution_name' => $instNameA],
        '2026-10-10'
    );
    $payCashId = $payCashRes['payment_id'] ?? null;
    $createdFixtureIds['payments'][] = $payCashId;
    report("Recorded cash payment for installment 1", ($payCashRes['status'] ?? '') === 'success', "Payment ID: {$payCashId}");

    // 7. Record Bank Transfer Payment on Installment 2 (Automated Daybook BRV Voucher Hook)
    $inst2Id = $childRows[1]['id'];
    $payBankRes = $feeServiceA->recordPayment(
        $inst2Id,
        2000.00,
        'bank_transfer',
        $userIdA,
        'admin_a@rel.test',
        ['institution_name' => $instNameA],
        '2026-10-12'
    );
    $payBankId = $payBankRes['payment_id'] ?? null;
    $createdFixtureIds['payments'][] = $payBankId;
    report("Recorded bank_transfer payment for installment 2", ($payBankRes['status'] ?? '') === 'success', "Payment ID: {$payBankId}");

    // Confirm automated Daybook BRV voucher creation
    $vouchRes = $conn->query("SELECT v.id, v.voucher_no, vt.type_code, v.status FROM accounting_vouchers v JOIN accounting_voucher_types vt ON vt.id = v.voucher_type_id WHERE v.source_module = 'fee_payment' AND v.source_id = {$payBankId} LIMIT 1");
    $voucher = $vouchRes->fetch_assoc();
    if ($voucher) {
        $createdFixtureIds['vouchers'][] = $voucher['id'];
    }
    report("Confirm bank transfer automatically created posted Daybook BRV voucher", $voucher && $voucher['type_code'] === 'BRV' && $voucher['status'] === 'posted', "Voucher No: " . ($voucher['voucher_no'] ?? 'none'));

    // 8. Void Payment & Verify Status Updates
    $voidRes = $feeServiceA->voidPayment($payBankId, 'admin_a@rel.test');
    report("Voided bank transfer payment", ($voidRes['status'] ?? '') === 'success');

    $vouchVoidRes = $conn->query("SELECT status FROM accounting_vouchers WHERE id = " . ($voucher['id'] ?? 0))->fetch_assoc();
    report("Confirm corresponding Daybook voucher status updated to void", ($vouchVoidRes['status'] ?? '') === 'void', "Status: " . ($vouchVoidRes['status'] ?? 'none'));

    // 9. Student Ledger Generation
    $ledger = $feeServiceA->getStudentLedger($studentIdA);
    report("Generated student ledger with transactions and running balance", is_array($ledger) && ($ledger['status'] ?? '') === 'success' && isset($ledger['summary'], $ledger['history']), "Invoices: " . count($ledger['history'] ?? []));

    // 10. Fee Reports & CSV Exports
    $dailyCash = FeeReportService::getDailyCashCollectionReport($conn, $instIdA, $sessionIdA, ['start_date' => '2026-10-01', 'end_date' => '2026-10-31']);
    report("Generated Daily Cash Collection report", isset($dailyCash['rows']) && ($dailyCash['status'] ?? 'success') === 'success');

    $challanReg = FeeReportService::getChallanRegisterReport($conn, $instIdA, $sessionIdA, []);
    report("Generated Challan Register report", isset($challanReg['rows']) && ($challanReg['status'] ?? 'success') === 'success');

    $instBal = FeeReportService::getStudentInstallmentBalanceReport($conn, $instIdA, $sessionIdA, []);
    report("Generated Student Installment Balance report", isset($instBal['rows']) && ($instBal['status'] ?? 'success') === 'success');

    $otherFee = FeeReportService::getOtherFeeReport($conn, $instIdA, $sessionIdA, []);
    report("Generated Other Fee report", isset($otherFee['rows']) && ($otherFee['status'] ?? 'success') === 'success');

    $concessionRep = FeeReportService::getConcessionReport($conn, $instIdA, $sessionIdA, []);
    report("Generated Concession report", isset($concessionRep['rows']) && ($concessionRep['status'] ?? 'success') === 'success');

    // Subprocess CSV export validation
    $csvSubCode = <<<'CSVCODE'
define('APP_ROOT', $argv[1]);
require_once APP_ROOT . '/connection/db_config.php';
require_once APP_ROOT . '/includes/FeeReportService.php';
ob_start();
try {
    FeeReportService::exportDailyCashCollectionCsv($conn, (int)$argv[2], (int)$argv[3], ['start_date' => '2026-10-01', 'end_date' => '2026-10-31']);
} catch (Throwable $e) {}
$content = ob_get_clean();
echo "CSV_SIZE:" . strlen($content);
CSVCODE;

    $tmpCsvChild = sys_get_temp_dir() . '/sa_csv_test_' . bin2hex(random_bytes(4)) . '.php';
    file_put_contents($tmpCsvChild, "<?php\n" . $csvSubCode);
    $csvOut = [];
    $csvExit = 0;
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($tmpCsvChild) . ' ' . escapeshellarg($targetDir) . " {$instIdA} {$sessionIdA} 2>&1", $csvOut, $csvExit);
    @unlink($tmpCsvChild);
    $csvStr = implode(' ', $csvOut);
    $csvSizeOk = $csvExit === 0 && (strlen($csvStr) > 100) && str_contains($csvStr, 'Receipt #') && str_contains($csvStr, 'Cash Total');
    report("Exported Daily Cash CSV via packaged FeeReportService", $csvSizeOk, "Bytes: " . strlen($csvStr));

    // 11. Finance Overview Service
    require_once $targetDir . '/includes/FinanceOverviewService.php';
    $finOverviewService = new FinanceOverviewService($conn, $instIdA, $sessionIdA);
    $finOverview = $finOverviewService->getFinanceOverviewReport(['preset' => 'this_year']);
    report("Generated Finance Overview report", isset($finOverview['kpis'], $finOverview['fees']), "Total Inflow: " . ($finOverview['kpis']['total_operating_inflows'] ?? 0));

    // 12. Facade Parity Check
    $facadeDailyCash = FeeService::getDailyCashCollectionReport($conn, $instIdA, $sessionIdA, ['start_date' => '2026-10-01', 'end_date' => '2026-10-31']);
    report("FeeService facade output matches FeeReportService", $facadeDailyCash === $dailyCash);

    // 13. Strict Multi-Tenant Isolation
    $feeServiceB = new FeeService($conn, $instIdB, $sessionIdB);
    $metricsB = $feeServiceB->getDashboardMetrics();
    $billedB = (float)($metricsB['total_billed'] ?? 0);
    $invoicesB = $feeServiceB->getInvoicesOverview([]);
    report("Tenant isolation verified: Inst B has 0 billed and 0 visible invoices from Inst A", $billedB === 0.0 && count($invoicesB['invoices'] ?? []) === 0);

    // 14. Disabled Bank Scroll Contracts
    $upRes = $feeServiceA->uploadBankScroll(['name' => 'test.csv'], $userIdA);
    $batRes = $feeServiceA->getBankScrollBatches(20, 0);
    $detRes = $feeServiceA->getBankScrollBatchDetails(1);
    $rowRes = $feeServiceA->getBankScrollBatchRows(1);
    $postRes = $feeServiceA->postBankScrollRows(1, [1]);
    $expRes = $feeServiceA->exportBankScrollExceptions(1);

    $bankScrollContractsPassed =
        ($upRes['status'] ?? '') === 'error' &&
        ($upRes['message'] ?? '') === 'Bank reconciliation is temporarily disabled.' &&
        ($batRes['total'] ?? -1) === 0 &&
        empty($batRes['batches']) &&
        $detRes === null &&
        $rowRes === [] &&
        ($postRes['status'] ?? '') === 'error' &&
        ($postRes['message'] ?? '') === 'Bank reconciliation is temporarily disabled.' &&
        $expRes === null;
    report("All 6 Bank Scroll methods return exact disabled contracts", $bankScrollContractsPassed);

    // 15. Packaged Controller Authentication, RBAC, and CSRF Guards
    $anonymousProbe = runPackagedRouteProbe($targetDir, 'anonymous');
    report(
        "Packaged finance controller redirects anonymous POST requests",
        $anonymousProbe['exit_code'] === 0 && $anonymousProbe['http_code'] === 302,
        $anonymousProbe['output']
    );

    $rbacProbe = runPackagedRouteProbe($targetDir, 'rbac', $userIdA, $instIdA);
    report(
        "Packaged finance controller rejects authenticated users without finance permission",
        $rbacProbe['exit_code'] === 0 && $rbacProbe['http_code'] === 200 && str_contains($rbacProbe['output'], 'Finance permission required'),
        $rbacProbe['output']
    );

    $csrfProbe = runPackagedRouteProbe($targetDir, 'csrf', $userIdA, $instIdA);
    report(
        "Packaged finance controller rejects an invalid CSRF token",
        $csrfProbe['exit_code'] === 0 && $csrfProbe['http_code'] === 200 && str_contains($csrfProbe['output'], 'Invalid or expired security token'),
        $csrfProbe['output']
    );

} finally {
    // -------------------------------------------------------------
    // STEP 7: CLEAN FIXTURE TEARDOWN
    // -------------------------------------------------------------
    echo "\n[STEP 7: FIXTURE TEARDOWN IN scholaraims_release_test_440rc1]\n";

    if (!empty($createdFixtureIds['vouchers'])) {
        $vIds = implode(',', array_map('intval', $createdFixtureIds['vouchers']));
        $conn->query("DELETE FROM accounting_ledger_entries WHERE voucher_id IN ({$vIds})");
        $conn->query("DELETE FROM accounting_vouchers WHERE id IN ({$vIds})");
    }

    if (!empty($createdFixtureIds['accounts'])) {
        $aIds = implode(',', array_map('intval', $createdFixtureIds['accounts']));
        $conn->query("DELETE FROM accounting_accounts WHERE id IN ({$aIds})");
    }

    if (!empty($createdFixtureIds['payments'])) {
        $pIds = implode(',', array_map('intval', $createdFixtureIds['payments']));
        $conn->query("DELETE FROM fee_payments WHERE id IN ({$pIds})");
    }

    if (!empty($createdFixtureIds['invoices'])) {
        $iIds = implode(',', array_map('intval', $createdFixtureIds['invoices']));
        $conn->query("DELETE FROM fee_invoice_items WHERE invoice_id IN ({$iIds})");
        $conn->query("DELETE FROM fee_invoices WHERE id IN ({$iIds})");
    }

    if (!empty($createdFixtureIds['fee_plans'])) {
        $fpIds = implode(',', array_map('intval', $createdFixtureIds['fee_plans']));
        $conn->query("DELETE FROM fee_plan_items WHERE plan_id IN ({$fpIds})");
        $conn->query("DELETE FROM fee_plans WHERE id IN ({$fpIds})");
    }

    if (!empty($createdFixtureIds['students'])) {
        $stIds = implode(',', array_map('intval', $createdFixtureIds['students']));
        $conn->query("DELETE FROM students WHERE id IN ({$stIds})");
    }

    if (!empty($createdFixtureIds['users'])) {
        $uIds = implode(',', array_map('intval', $createdFixtureIds['users']));
        $conn->query("DELETE FROM users WHERE id IN ({$uIds})");
    }

    if (!empty($createdFixtureIds['sessions'])) {
        $sessIds = implode(',', array_map('intval', $createdFixtureIds['sessions']));
        $conn->query("DELETE FROM academic_sessions WHERE id IN ({$sessIds})");
    }

    if (!empty($createdFixtureIds['institutions'])) {
        $instIds = implode(',', array_map('intval', $createdFixtureIds['institutions']));
        $conn->query("DELETE FROM fee_structures WHERE institution_id IN ({$instIds})");
        $conn->query("DELETE FROM fee_heads WHERE institution_id IN ({$instIds})");
        $conn->query("DELETE FROM institutions WHERE id IN ({$instIds})");
    }

    echo "  Cleaned up all RELEASE_TEST_ fixtures from scholaraims_release_test_440rc1.\n";
    $conn->select_db('mysql');
    $conn->query("DROP DATABASE IF EXISTS `{$targetDb}`");
    $conn->close();
    rrmdir($targetDir);
    echo "  Removed isolated database and extracted package directory.\n";
}

echo "\n=================================================================\n";
echo sprintf("PACKAGED RELEASE VALIDATION: %d PASSED | %d FAILED\n", $passCount, $failCount);
echo "=================================================================\n";

exit($failCount > 0 ? 1 : 0);
