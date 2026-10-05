<?php
/**
 * ScholarAIMS - Post-Split Release Package Integrity Verification Suite
 *
 * Verifies that a generated release package satisfies all distribution boundaries,
 * runtime file inclusions, exclusion rules, syntax integrity, and FeeService split assets.
 *
 * Usage:
 *   php tests/test_fee_split_release_package.php <path_to_zip>
 */

$zipPath = $argv[1] ?? getenv('SA_RELEASE_PACKAGE') ?: null;

if (!$zipPath) {
    $distDir = dirname(__DIR__) . '/dist';
    $zips = glob($distDir . '/scholaraims-v*.zip');
    if (!empty($zips)) {
        usort($zips, fn($a, $b) => filemtime($b) <=> filemtime($a));
        $zipPath = $zips[0];
    }
}

if (!$zipPath) {
    fwrite(STDERR, "Usage: php tests/test_fee_split_release_package.php <path_to_zip>\n");
    exit(64);
}

if (!file_exists($zipPath)) {
    fwrite(STDERR, "Error: Specified package does not exist: {$zipPath}\n");
    exit(1);
}

echo "=================================================================\n";
echo " SCHOLARAIMS POST-SPLIT RELEASE PACKAGE INTEGRITY AUDIT\n";
echo " Archive: {$zipPath}\n";
echo " Size:    " . number_format(filesize($zipPath)) . " bytes\n";
echo " SHA-256: " . hash_file('sha256', $zipPath) . "\n";
echo "=================================================================\n\n";

$passCount = 0;
$failCount = 0;

function assertCheck(string $title, bool $condition, string $passDetail, string $failDetail): void {
    global $passCount, $failCount;
    echo "[$title]\n";
    if ($condition) {
        echo "  [PASS] {$passDetail} ✅\n\n";
        $passCount++;
    } else {
        echo "  [FAIL] {$failDetail} ❌\n\n";
        $failCount++;
    }
}

$zip = new ZipArchive();
$openRes = $zip->open($zipPath);
if ($openRes !== true) {
    fwrite(STDERR, "Error: Failed to open ZIP archive (code: {$openRes})\n");
    exit(1);
}

$totalEntries = $zip->numFiles;
echo "Total entries in archive: {$totalEntries}\n\n";

// Collect all normalized entry paths
$entries = [];
for ($i = 0; $i < $totalEntries; $i++) {
    $stat = $zip->statIndex($i);
    $entries[] = str_replace('\\', '/', $stat['name']);
}
$entryLookup = array_fill_keys($entries, true);

// 1. Required Service and Migration Files
$requiredFiles = [
    'includes/FeeService.php',
    'includes/FeeSettingsService.php',
    'includes/FeeCatalogService.php',
    'includes/FeeConcessionService.php',
    'includes/FeePlanService.php',
    'includes/FeePrintService.php',
    'includes/FeeReportService.php',
    'includes/FeeInvoiceService.php',
    'includes/FeePaymentService.php',
    'includes/FinanceOverviewService.php',
    'includes/DaybookService.php',
    'includes/version.php',
    'includes/migrations/list/m056_fee_bank_scroll_reconciliation.php',
    'includes/migrations/list/m069_invoice_installment_metadata.php',
    'includes/migrations/list/m070_foxpro_installment_snapshots.php',
    'install/schema.sql',
    'tools/cli_only.php',
    'tools/run_database_migrations.php',
];

$missingRequired = [];
foreach ($requiredFiles as $req) {
    if (!isset($entryLookup[$req])) {
        $missingRequired[] = $req;
    }
}
assertCheck(
    "1. REQUIRED RUNTIME FILES INCLUSION",
    empty($missingRequired),
    "All " . count($requiredFiles) . " required runtime service and migration files exist in archive.",
    "Missing required files: " . implode(', ', $missingRequired)
);

// 2. Service Dependency Wiring Inside ZIP
$feeServiceContent = $zip->getFromName('includes/FeeService.php');
$feePaymentServiceContent = $zip->getFromName('includes/FeePaymentService.php');
$loadsServices = false;
$missingRequires = [];
if ($feeServiceContent !== false) {
    $expectedRequires = [
        'FeeSettingsService.php',
        'FeeCatalogService.php',
        'FeeConcessionService.php',
        'FeePlanService.php',
        'FeePrintService.php',
        'FeeReportService.php',
        'FeeInvoiceService.php',
        'FeePaymentService.php',
        'FinanceOverviewService.php',
    ];
    foreach ($expectedRequires as $reqFile) {
        if (!str_contains($feeServiceContent, $reqFile)) {
            $missingRequires[] = $reqFile;
        } elseif (!isset($entryLookup['includes/' . $reqFile])) {
            $missingRequires[] = "$reqFile (not in zip)";
        }
    }
    if ($feePaymentServiceContent === false || !str_contains($feePaymentServiceContent, 'DaybookService.php')) {
        $missingRequires[] = 'FeePaymentService.php -> DaybookService.php';
    }
    $loadsServices = empty($missingRequires);
}
assertCheck(
    "2. SERVICE DEPENDENCY LOADING INSIDE ZIP",
    $loadsServices,
    "FeeService loads its direct domain services and FeePaymentService loads DaybookService.",
    "Service dependency load failure; missing: " . implode(', ', $missingRequires)
);

// 3. install/schema.sql Existence and Non-Empty
$schemaContent = $zip->getFromName('install/schema.sql');
assertCheck(
    "3. BASE SCHEMA EXISTENCE",
    $schemaContent !== false && strlen($schemaContent) > 1000,
    "install/schema.sql exists and is valid (" . strlen($schemaContent ?? '') . " bytes).",
    "install/schema.sql is missing or unexpectedly small."
);

// 4. .env.example Existence
assertCheck(
    "4. ENVIRONMENT TEMPLATE INCLUSION",
    isset($entryLookup['.env.example']),
    ".env.example exists in the root of the archive.",
    ".env.example is missing from archive."
);

// 5. license_server/ Isolation Boundary
$licenseServerEntries = array_filter($entries, fn($e) => str_starts_with($e, 'license_server/'));
assertCheck(
    "5. LICENSE SERVER EXCLUSION BOUNDARY",
    empty($licenseServerEntries),
    "0 license_server/ entries found; central controller cleanly excluded.",
    count($licenseServerEntries) . " license_server/ entries leaked into archive."
);

// 6. tests/ Exclusion
$testsEntries = array_filter($entries, fn($e) => str_starts_with($e, 'tests/'));
assertCheck(
    "6. TESTS EXCLUSION",
    empty($testsEntries),
    "0 tests/ entries found; automated test suite cleanly excluded.",
    count($testsEntries) . " tests/ entries leaked into archive."
);

// 7. scratch/ Exclusion
$scratchEntries = array_filter($entries, fn($e) => str_starts_with($e, 'scratch/'));
assertCheck(
    "7. SCRATCH EXCLUSION",
    empty($scratchEntries),
    "0 scratch/ entries found; scratch files cleanly excluded.",
    count($scratchEntries) . " scratch/ entries leaked into archive."
);

// 8. docs/ and Internal Documentation Exclusion
$docsEntries = array_filter($entries, fn($e) => str_starts_with($e, 'docs/'));
assertCheck(
    "8. DOCS EXCLUSION",
    empty($docsEntries),
    "0 docs/ entries found; developer documentation cleanly excluded.",
    count($docsEntries) . " docs/ entries leaked into archive."
);

// 9. Git and Agent Configuration Exclusion
$agentEntries = array_filter($entries, fn($e) => preg_match('#^(?:\.git(?:ignore|attributes)?|\.agents|\.claude|\.codex)(?:/|$)#i', $e));
assertCheck(
    "9. VCS AND AGENT CONFIGURATION EXCLUSION",
    empty($agentEntries),
    "0 VCS (.git) and agent configuration directories found.",
    count($agentEntries) . " VCS/agent configuration entries leaked into archive."
);

// 10. Secrets, Keys, Locks, Logs, Backups, Uploads, and Internal Artifacts Exclusion
$leakedSecrets = [];
$internalRootFiles = [
    'fee_service_split_manifest.md',
    'foxpro.md',
    'foxpro_updates.md',
    'library.md',
    'logic_foxpro.md',
    'master.md',
    'report.md',
    'role-designation.md',
];
foreach ($entries as $e) {
    if ($e === '.env' || str_starts_with($e, '.env.') && $e !== '.env.example') {
        $leakedSecrets[] = $e;
    } elseif (in_array($e, ['config/license.key', 'config/backup_recovery.key', 'config/addon_entitlements.key'], true)) {
        $leakedSecrets[] = $e;
    } elseif ($e === 'install/install.lock') {
        $leakedSecrets[] = $e;
    } elseif (preg_match('#\.log$#i', $e)) {
        $leakedSecrets[] = $e;
    } elseif (str_starts_with($e, 'playwright-screenshots/')) {
        $leakedSecrets[] = $e;
    } elseif (str_starts_with($e, 'storage/locks/')) {
        $leakedSecrets[] = $e;
    } elseif (preg_match('#(?:^|/)(?:\.DS_Store|Thumbs\.db)$#i', $e)) {
        $leakedSecrets[] = $e;
    } elseif (in_array($e, $internalRootFiles, true)) {
        $leakedSecrets[] = $e;
    } elseif (preg_match('#^storage/backups/.*\.(?:sql|slbackup|zip)$#i', $e)) {
        $leakedSecrets[] = $e;
    } elseif (preg_match('#^(?:uploads|registration-portal/uploads|storage/registration_uploads)/(?!\.htaccess$|\.gitkeep$).+#i', $e)) {
        $leakedSecrets[] = $e;
    }
}
assertCheck(
    "10. SECRETS, LOGS, LOCKS, BACKUPS, UPLOADS & INTERNAL ARTIFACTS EXCLUSION",
    empty($leakedSecrets),
    "0 local secrets, license keys, recovery keys, install locks, logs, backups, or user uploads found.",
    "Leaked sensitive entries: " . implode(', ', array_slice($leakedSecrets, 0, 10)) . (count($leakedSecrets) > 10 ? ' (and more)' : '')
);

// 11. Archive Entry Path Traversal & Absolute Path Safety
$unsafePaths = [];
foreach ($entries as $e) {
    if (str_contains($e, '..') || str_starts_with($e, '/') || str_starts_with($e, '\\') || preg_match('/^[a-zA-Z]:/', $e)) {
        $unsafePaths[] = $e;
    }
}
assertCheck(
    "11. ARCHIVE ENTRY PATH TRAVERSAL SAFETY",
    empty($unsafePaths),
    "0 path traversal or absolute path entries found in archive.",
    "Unsafe paths found: " . implode(', ', $unsafePaths)
);

// 12. PHP Syntax Verification Across Packaged PHP Files
$phpFiles = array_filter($entries, fn($e) => str_ends_with($e, '.php'));
$tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sa_pkg_test_' . bin2hex(random_bytes(6));
mkdir($tempDir, 0755, true);

$syntaxErrors = [];
$checkedPhpCount = 0;
foreach ($phpFiles as $phpRel) {
    $content = $zip->getFromName($phpRel);
    if ($content === false) continue;
    $tmpFile = $tempDir . DIRECTORY_SEPARATOR . basename($phpRel) . '_' . bin2hex(random_bytes(4)) . '.php';
    file_put_contents($tmpFile, $content);
    $out = [];
    $code = 0;
    exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($tmpFile) . ' 2>&1', $out, $code);
    unlink($tmpFile);
    $checkedPhpCount++;
    if ($code !== 0) {
        $syntaxErrors[] = $phpRel . ": " . implode(' ', $out);
    }
}
rmdir($tempDir);

assertCheck(
    "12. PACKAGED PHP SYNTAX INTEGRITY",
    empty($syntaxErrors),
    "100% of packaged PHP files ({$checkedPhpCount} files) pass PHP lint check with 0 syntax errors.",
    count($syntaxErrors) . " PHP syntax errors detected in packaged files: " . implode('; ', array_slice($syntaxErrors, 0, 5))
);

// 13. Required Runtime Files Must Match the Checkout Used to Build the Package
$projectRoot = dirname(__DIR__);
$contentMismatches = [];
foreach ($requiredFiles as $requiredFile) {
    $sourcePath = $projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $requiredFile);
    $packagedContent = $zip->getFromName($requiredFile);
    if (!is_file($sourcePath)) {
        $contentMismatches[] = "{$requiredFile} (missing from checkout)";
        continue;
    }
    if ($packagedContent === false || hash('sha256', $packagedContent) !== hash_file('sha256', $sourcePath)) {
        $contentMismatches[] = $requiredFile;
    }
}
assertCheck(
    "13. CURRENT CHECKOUT CONTENT PARITY",
    empty($contentMismatches),
    "All required runtime files match the current checkout byte-for-byte.",
    "Stale or mismatched runtime files: " . implode(', ', $contentMismatches)
);

$zip->close();

echo "=================================================================\n";
echo sprintf("PACKAGE AUDIT RESULT: %d PASSED | %d FAILED\n", $passCount, $failCount);
echo "=================================================================\n";

exit($failCount > 0 ? 1 : 0);
