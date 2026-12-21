<?php
if (PHP_SAPI!=='cli') exit(1);

// Optionally exercise a packaged schema, using only byte-identical local migration code.
$schema=null;
if (isset($argv[1])) {
    $zip=new ZipArchive();
    if ($zip->open($argv[1],ZipArchive::RDONLY)!==true) throw new RuntimeException('Cannot read installation archive.');
    try {
        for ($i=0;$i<$zip->numFiles;$i++) {
            $entry=str_replace('\\','/',$zip->getNameIndex($i));
            if (preg_match('~^(?:license_server|tests|playwright|Plan and Management of the Project)(?:/|$)|^\.env(?!\.example$)|^install/install\.lock$~i',$entry)) {
                throw new RuntimeException('Unexpected development or configuration artifact in installation archive.');
            }
        }
        $root=dirname(__DIR__).'/';
        $required=['install/index.php','install/schema.sql','tools/run_exam_impact_worker.php','tools/cli_only.php','includes/AuditActionRegistry.php','includes/SecurityHelper.php','includes/migrations/MigrationRunner.php',
            'includes/GradingSetupService.php','includes/StudentService.php',
            'student_management/academic_policies.php','student_management/academic_policies_ajax.php',
            'student_management/views/academic_policies/layout.php','student_management/assets/js/academic_policies.js',
            'student_management/assets/css/academic_policies.css','student_management/views/performance/published_exams.php',
            'student_management/assets/js/student_performance.js','student_management/assets/css/student_performance.css',
            'student_management/views/performance/student_performance_layout.php'];
        foreach (['includes/migrations/list/*.php','includes/Academic*.php','includes/Exam*.php'] as $pattern) {
            foreach (glob($root.$pattern) as $file) $required[]=str_replace('\\','/',substr($file,strlen($root)));
        }
        foreach ($required as $file) {
            $contents=$zip->getFromName($file);
            if ($contents===false || $contents!==file_get_contents($root.$file)) {
                throw new RuntimeException('Missing or outdated packaged file: '.$file);
            }
        }
        $schema=$zip->getFromName('install/schema.sql');
        echo '[PASS] Package exclusions and '.count($required).' matching runtime and installer files'.PHP_EOL;
    } finally { $zip->close(); }
}

$database = 'dev_test_installer_' . bin2hex(random_bytes(5));
$appKey = 'SA_' . bin2hex(random_bytes(16));
putenv('APP_KEY=' . $appKey);
$_ENV['APP_KEY'] = $appKey;
if (!defined('APP_ENCRYPTION_KEY')) define('APP_ENCRYPTION_KEY', $appKey);
require_once __DIR__ . '/../includes/migrations/MigrationRunner.php';

$admin = new mysqli('localhost', 'root', '');
$escaped = str_replace('`', '``', $database);
$exitCode = 1;
try {
    if (!$admin->query("CREATE DATABASE `{$escaped}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci")) {
        throw new RuntimeException($admin->error);
    }
    $conn = new mysqli('localhost', 'root', '', $database);
    $schema ??= file_get_contents(__DIR__ . '/../install/schema.sql');
    if ($schema === false || !$conn->multi_query($schema)) {
        throw new RuntimeException('Schema import failed: ' . $conn->error);
    }
    do {
        if ($result = $conn->store_result()) $result->free();
        if (!$conn->more_results()) break;
    } while ($conn->next_result());
    if ($conn->errno) throw new RuntimeException('Schema import failed: ' . $conn->error);

    $policyTablesPresent = static fn(): bool => (int)$conn->query(
            "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()
             AND table_name IN ('academic_policies','academic_policy_versions','academic_policy_reviews',
             'academic_policy_assignments','academic_policy_pilots','exam_cycles','exam_papers','exam_candidates',
             'exam_paper_roster','academic_decisions','exam_attempts','exam_result_revisions','exam_permit_controls',
             'exam_permits','exam_entry_exceptions','exam_cycle_authority','exam_publications','exam_publication_items',
             'exam_current_publications','exam_release_reviews','exam_policy_conversions','exam_roster_additions','exam_mark_windows','exam_impact_jobs')"
        )->fetch_row()[0]===24;
    $mirrored=$policyTablesPresent();
    $windowDefinition=$mirrored ? $conn->query('SHOW CREATE TABLE exam_mark_windows')->fetch_row()[1] : null;
    $ran = MigrationRunner::run($conn);
    // Exercise the upgrade DDL separately. The fresh table would otherwise make CREATE IF NOT EXISTS a no-op.
    if (!$mirrored || !$ran || $conn->query('SELECT DATABASE()')->fetch_row()[0]!==$database
        || (int)$conn->query('SELECT COUNT(*) FROM exam_mark_windows')->fetch_row()[0]!==0) {
        throw new RuntimeException('Expected an empty marking window table in the newly allocated installer schema.');
    }
    $conn->query('RENAME TABLE exam_mark_windows TO installer_original_exam_windows');
    $jobDefinition=$conn->query('SHOW CREATE TABLE exam_impact_jobs')->fetch_row()[1];
    $conn->query('RENAME TABLE exam_impact_jobs TO installer_original_impact_jobs');
    $jobUpgrade=require __DIR__.'/../includes/migrations/list/m335_exam_impact_jobs.php';
    $upgrade=require __DIR__.'/../includes/migrations/list/m334_exam_mark_windows.php';
    $rerun = $jobUpgrade($conn) && $jobUpgrade($conn) && $upgrade($conn) && $upgrade($conn) && MigrationRunner::run($conn) && MigrationRunner::isUpToDate($conn);
    $current = MigrationRunner::isUpToDate($conn);
    // Reproduce an installation where m288 already supplied credited before m289 ran.
    $statusType = static fn() => $conn->query("SHOW COLUMNS FROM fee_payment_suspense LIKE 'status'")->fetch_assoc()['Type'];
    $freshStatus = $statusType();
    $conn->query("ALTER TABLE fee_payment_suspense MODIFY status ENUM('pending','applied','refunded','credited') NOT NULL DEFAULT 'pending'");
    $conn->query("INSERT INTO fee_payment_suspense
        (institution_id,bank_scroll_row_id,external_reference,amount,original_paid_date,status)
        VALUES (1,1,'DEV_TEST_M343',100,'2026-01-01','credited')");
    $repair = require __DIR__.'/../includes/migrations/list/m343_suspense_rejected_status.php';
    $statusRepaired = $repair($conn) && $repair($conn) && $freshStatus === $statusType()
        && str_contains($freshStatus, "'rejected'")
        && $conn->query("SELECT status FROM fee_payment_suspense WHERE institution_id=1 AND bank_scroll_row_id=1")->fetch_row()[0] === 'credited';
    $tables = (int)$conn->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '{$database}'")->fetch_row()[0];
    $checks = [
        'Bank suspense upgrade preserves credits and matches the fresh status definition' => $statusRepaired,
        'All 24 examination tables present before migrations' => $mirrored,
        'Examination policy tables available on fresh install' => $policyTablesPresent(),
        'Mark window upgrade matches the installer schema' => $windowDefinition===$conn->query('SHOW CREATE TABLE exam_mark_windows')->fetch_row()[1],
        'Impact job upgrade matches the installer schema' => $jobDefinition===$conn->query('SHOW CREATE TABLE exam_impact_jobs')->fetch_row()[1],
        'Migration rerun leaves the schema current' => $rerun,
        'Fresh install leaves managed cycles disabled' => (int)$conn->query('SELECT COUNT(*) FROM exam_cycle_authority')->fetch_row()[0]===0,
        'All migrations run with early APP_KEY' => $ran,
        'Migration runner reports current schema' => $current,
        'Fresh schema contains application tables' => $tables > 100,
    ];
    $failed = 0;
    foreach ($checks as $label => $passed) {
        echo ($passed ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
        if (!$passed) $failed++;
    }
    $exitCode = $failed === 0 ? 0 : 1;
} finally {
    $admin->query("DROP DATABASE IF EXISTS `{$escaped}`");
    $admin->close();
}
exit($exitCode);
