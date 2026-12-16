<?php
/**
 * Test Suite: Subject Migrations (m024–m027) & Schema Verification Suite
 * 
 * Verifies:
 * 1. Process-isolated MigrationRunner child-mode execution without exposing CLI credentials.
 * 2. Pre-m024 database upgrade path with m001–m023 pre-seeded.
 * 3. Idempotency (Run 1 vs Run 2) via MigrationRunner.
 * 4. Blank/whitespace code normalization to SQL NULL.
 * 5. Preservation of legitimate literal 'NULL' subject codes.
 * 6. Non-destructive duplicate code disambiguation and collision avoidance.
 * 7. Runtime-aligned teacher_id sanitization (clearing blocked, cross-tenant, non-teaching, and missing users).
 * 8. Exact 100% column-by-column (ORDINAL_POSITION, defaults, extra, collation) & index-by-index schema equivalence.
 * 9. Immediate Subject creation on fresh install schema.
 * 10. Robust, verified database teardown.
 */

// =============================================================================
// CHILD PROCESS DISPATCHER (Supports isolated MigrationRunner CLI invocation)
// =============================================================================
if (isset($argv[1]) && $argv[1] === '--child-run') {
    $targetDb = $argv[2] ?? '';
    if (!preg_match('/^scholaraims_(?:mig|fresh)_test_[0-9a-f]{8}$/', $targetDb)) {
        fwrite(STDERR, "Unsafe target database rejected in child-run mode\n");
        exit(50);
    }
    define('SUPPRESS_ERROR_HANDLER', true);
    require_once __DIR__ . '/../connection/db_config.php';
    require_once __DIR__ . '/../includes/migrations/MigrationRunner.php';

    if (strcasecmp($targetDb, $dbname) === 0) {
        fwrite(STDERR, "Configured application database rejected in child-run mode\n");
        exit(51);
    }

    $childConn = new mysqli($servername, $username, $password, $targetDb);
    if ($childConn->connect_error) {
        fwrite(STDERR, "Child connect error: " . $childConn->connect_error . "\n");
        exit(10);
    }

    if (!MigrationRunner::run($childConn)) {
        fwrite(STDERR, "Child MigrationRunner::run failed: " . $childConn->error . "\n");
        exit(12);
    }

    if (!MigrationRunner::isUpToDate($childConn)) {
        fwrite(STDERR, "Child MigrationRunner::isUpToDate returned false after run\n");
        exit(13);
    }

    echo "CHILD_RUN_SUCCESS\n";
    $childConn->close();
    exit(0);
}

// =============================================================================
// MAIN TEST RUNNER
// =============================================================================
require_once __DIR__ . '/../connection/db_config.php';

$testExitCode = 0;
$testDbUpgrade = 'scholaraims_mig_test_' . bin2hex(random_bytes(4));
$testDbFresh = 'scholaraims_fresh_test_' . bin2hex(random_bytes(4));
$phpBinary = defined('PHP_BINARY') && PHP_BINARY ? PHP_BINARY : 'c:\\xampp\\php\\php.exe';

function mig_assert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException("Assertion failed: $message");
    }
    echo "  [PASS] $message\n";
}

try {
    echo "Starting Comprehensive Subject Migrations (m024–m027) & Schema Suite...\n\n";

    // =========================================================================
    // PART 1: Pre-m024 Database Setup & Fixture Seeding
    // =========================================================================
    echo "--- Part 1: Setting Up Pre-m024 Isolated Test Database ($testDbUpgrade) ---\n";
    if (!$conn->query("CREATE DATABASE `$testDbUpgrade` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci")) {
        throw new RuntimeException("Failed to create database $testDbUpgrade: " . $conn->error);
    }

    $testConn = new mysqli($servername, $username, $password, $testDbUpgrade);
    if ($testConn->connect_error) {
        throw new RuntimeException("Failed to connect to $testDbUpgrade: " . $testConn->connect_error);
    }

    // Run only the historical m024-m031 window this fixture was built to exercise.
    // Later migrations depend on domain tables intentionally absent from this minimal fixture.
    $testConn->query("CREATE TABLE schema_version (
        id INT AUTO_INCREMENT PRIMARY KEY,
        version VARCHAR(50) UNIQUE NOT NULL,
        migration_name VARCHAR(255) NOT NULL,
        executed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    $files = scandir(__DIR__ . '/../includes/migrations/list');
    $seedStmt = $testConn->prepare("INSERT INTO schema_version (version, migration_name) VALUES (?, ?)");
    $seededCount = 0;
    $migrationCount = 0;
    foreach ($files as $f) {
        if ($f === '.' || $f === '..' || pathinfo($f, PATHINFO_EXTENSION) !== 'php') continue;
        $migrationCount++;
        $v = pathinfo($f, PATHINFO_FILENAME);
        $migrationNumber = substr($v, 0, 4);
        if (($migrationNumber < 'm024' || $migrationNumber > 'm031') && $v !== 'm163_subject_catalog') {
            $seedStmt->bind_param("ss", $v, $f);
            $seedStmt->execute();
            $seededCount++;
        }
    }
    $seedStmt->close();

    mig_assert($seededCount === $migrationCount - 9, "Seeded unrelated migrations outside the subject migration test window");

    // Create base tables
    $testConn->query("CREATE TABLE institutions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255) NOT NULL,
        email VARCHAR(255) NULL,
        institution_code VARCHAR(50) NULL,
        approval_status VARCHAR(50) DEFAULT 'approved'
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    $testConn->query("CREATE TABLE departments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        institution_id INT NOT NULL,
        name VARCHAR(100) NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    $testConn->query("CREATE TABLE technologies (
        id INT AUTO_INCREMENT PRIMARY KEY,
        dept_id INT NOT NULL,
        name VARCHAR(100) NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    $testConn->query("CREATE TABLE users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        institution_id INT NOT NULL,
        name VARCHAR(100) NOT NULL,
        email VARCHAR(100) NOT NULL,
        role VARCHAR(50) NOT NULL DEFAULT 'teacher',
        blocked TINYINT(1) DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    // Pre-m024 subjects table (clean historical pre-m024 baseline)
    $testConn->query("CREATE TABLE subjects (
        id INT AUTO_INCREMENT PRIMARY KEY,
        technology_id INT NULL,
        institution_id INT NOT NULL,
        subject_name VARCHAR(100) NOT NULL,
        class_name VARCHAR(50) NOT NULL,
        section VARCHAR(50) DEFAULT NULL,
        code VARCHAR(20) DEFAULT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY unique_subject (institution_id, class_name, subject_name, section, technology_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    // Seed test institutions
    $testConn->query("INSERT INTO institutions (id, name) VALUES (1, 'Inst A'), (2, 'Inst B')");
    $testConn->query("INSERT INTO departments (id, institution_id, name) VALUES (1, 1, 'Dept A'), (2, 2, 'Dept B')");
    $testConn->query("INSERT INTO technologies (id, dept_id, name) VALUES (1, 1, 'Tech A'), (2, 2, 'Tech B')");

    // Seed test users with distinct roles and blocked states
    $testConn->query("INSERT INTO users (id, institution_id, name, email, role, blocked) VALUES 
        (10, 1, 'Active Teacher Inst A',  'teacher1@a.com', 'teacher', 0),
        (11, 1, 'Blocked Teacher Inst A', 'blocked@a.com',  'teacher', 1),
        (12, 1, 'Admin User Inst A',      'admin@a.com',    'admin',   0),
        (16, 1, 'Null-blocked Teacher',   'nullblocked@a.com', 'teacher', NULL),
        (20, 2, 'Active Teacher Inst B',  'teacher2@b.com', 'teacher', 0)");

    // Seed test subjects covering code edge-cases:
    // 1: empty string code -> normalize to NULL
    // 2: whitespace-only string code -> normalize to NULL
    // 3: NULL code -> remain NULL
    // 4: literal 'NULL' string -> PRESERVED as literal 'NULL' string
    // 5: 'MATH101' in Inst 1 (original) -> preserved
    // 6: 'MATH101' in Inst 1 (duplicate 1) -> disambiguated
    // 7: 'MATH101' in Inst 1 (duplicate 2) -> disambiguated
    // 8: 'MATH101-7' in Inst 1 (pre-existing collision candidate)
    // 9: 'MATH101' in Inst 2 (cross-tenant duplicate -> valid, preserved)
    // 10: 'ENG201' in Inst 1
    $testConn->query("INSERT INTO subjects (id, institution_id, subject_name, class_name, section, code) VALUES
        (1,  1, 'Subject Empty Code',      'Class 1', 'A', ''),
        (2,  1, 'Subject Space Code',      'Class 1', 'B', '   '),
        (3,  1, 'Subject Null Code',       'Class 1', 'C', NULL),
        (4,  1, 'Subject Literal Null',    'Class 1', 'D', 'NULL'),
        (5,  1, 'Subject Math Orig',       'Class 2', 'A', 'MATH101'),
        (6,  1, 'Subject Math Dup1',       'Class 2', 'B', 'MATH101'),
        (7,  1, 'Subject Math Dup2',       'Class 2', 'C', 'MATH101'),
        (8,  1, 'Subject Math PreColl',    'Class 2', 'D', 'MATH101-7'),
        (9,  2, 'Subject Math Inst2',      'Class 2', 'A', 'MATH101'),
        (10, 1, 'Subject English',        'Class 3', 'A', 'ENG201'),
        (11, 1, 'Subject Valid Teacher',   'Class 4', 'A', 'VAL-TCH'),
        (12, 1, 'Subject Blocked Teacher', 'Class 4', 'B', 'BLK-TCH'),
        (13, 1, 'Subject Admin Teacher',   'Class 4', 'C', 'ADM-TCH'),
        (14, 1, 'Subject Cross Tenant',    'Class 4', 'D', 'CRS-TCH'),
        (15, 1, 'Subject Missing Teacher', 'Class 4', 'E', 'MIS-TCH'),
        (16, 1, 'Subject Null Blocked',     'Class 4', 'F', 'NUL-TCH')");

    $preCount = (int)$testConn->query("SELECT COUNT(*) as cnt FROM subjects")->fetch_assoc()['cnt'];
    mig_assert($preCount === 16, "Pre-m024 database initialized with 16 test subjects");

    $testConn->close();
    unset($testConn);

    // =========================================================================
    // PART 2: Execute MigrationRunner via Child Mode (Run 1 - No Exposed Credentials)
    // =========================================================================
    echo "\n--- Part 2: Executing MigrationRunner via Child Mode (Run 1) ---\n";
    $childCmd1 = escapeshellarg($phpBinary) . ' ' . escapeshellarg(__FILE__) . ' --child-run ' . escapeshellarg($testDbUpgrade);
    $outputRun1 = [];
    exec($childCmd1, $outputRun1, $exitCodeRun1);
    if ($exitCodeRun1 !== 0) {
        echo "childCmd1 output: " . implode("\n", $outputRun1) . "\n";
    }
    mig_assert($exitCodeRun1 === 0, "MigrationRunner Run 1 child process completed with exit code 0");

    // Reconnect and verify data integrity & schema
    $testConn = new mysqli($servername, $username, $password, $testDbUpgrade);

    // Verify schema_version recorded m024-m031 alongside the pre-seeded migrations.
    $migRes = $testConn->query("SELECT version FROM schema_version ORDER BY version ASC");
    $appliedVersions = [];
    while ($r = $migRes->fetch_assoc()) $appliedVersions[] = $r['version'];
    mig_assert(count($appliedVersions) === $migrationCount, "schema_version records every discovered migration (got " . count($appliedVersions) . ")");
    mig_assert(in_array('m024_subject_code_uniqueness', $appliedVersions, true), "m024 recorded in schema_version");
    mig_assert(in_array('m025_subject_operational_metadata', $appliedVersions, true), "m025 recorded in schema_version");
    mig_assert(in_array('m026_subject_archiving', $appliedVersions, true), "m026 recorded in schema_version");
    mig_assert(in_array('m027_subject_teacher_assignment', $appliedVersions, true), "m027 recorded in schema_version");
    mig_assert(in_array('m028_expand_encrypted_settings_columns', $appliedVersions, true), "m028 recorded in schema_version");
    mig_assert(in_array('m029_twilio_whatsapp_separate_credentials', $appliedVersions, true), "m029 recorded in schema_version");
    mig_assert(in_array('m030_library_reservations_table', $appliedVersions, true), "m030 recorded in schema_version");
    mig_assert(in_array('m031_remove_legacy_sms_gateways', $appliedVersions, true), "m031 recorded in schema_version");

    // Verify Zero Data Loss
    $postCount = (int)$testConn->query("SELECT COUNT(*) as cnt FROM subjects")->fetch_assoc()['cnt'];
    mig_assert($postCount === 16, "Zero data loss: all 16 subjects remain intact");

    // 1. Verify blank/space normalized to SQL NULL
    $sub1 = $testConn->query("SELECT code FROM subjects WHERE id = 1")->fetch_assoc();
    mig_assert($sub1['code'] === null, "Subject 1 empty string normalized to SQL NULL");

    $sub2 = $testConn->query("SELECT code FROM subjects WHERE id = 2")->fetch_assoc();
    mig_assert($sub2['code'] === null, "Subject 2 whitespace string normalized to SQL NULL");

    $sub3 = $testConn->query("SELECT code FROM subjects WHERE id = 3")->fetch_assoc();
    mig_assert($sub3['code'] === null, "Subject 3 NULL code remains SQL NULL");

    // 2. Critical: Verify literal 'NULL' subject code is PRESERVED and not converted to SQL NULL
    $sub4 = $testConn->query("SELECT code FROM subjects WHERE id = 4")->fetch_assoc();
    mig_assert($sub4['code'] === 'NULL', "Subject 4 literal alphanumeric code 'NULL' is preserved intact");

    // 3. Verify duplicate code disambiguation and collision avoidance
    $sub5 = $testConn->query("SELECT code FROM subjects WHERE id = 5")->fetch_assoc();
    mig_assert($sub5['code'] === 'MATH101', "Subject 5 (oldest) retained original code 'MATH101'");

    $sub6 = $testConn->query("SELECT code FROM subjects WHERE id = 6")->fetch_assoc();
    mig_assert($sub6['code'] === 'MATH101-6', "Subject 6 disambiguated to 'MATH101-6'");

    $sub7 = $testConn->query("SELECT code FROM subjects WHERE id = 7")->fetch_assoc();
    mig_assert($sub7['code'] !== null && $sub7['code'] !== 'MATH101' && $sub7['code'] !== 'MATH101-7', 
        "Subject 7 avoided collision with pre-existing 'MATH101-7' and got unique code '{$sub7['code']}'");

    // 4. Verify cross-tenant duplicate retained
    $sub9 = $testConn->query("SELECT code FROM subjects WHERE id = 9")->fetch_assoc();
    mig_assert($sub9['code'] === 'MATH101', "Subject 9 in Inst 2 retained 'MATH101' across tenant boundary");

    // 5. Test teacher_id sanitization policy matching isTeacherPermittedForUser
    // Set candidate teacher IDs on subjects 11–15
    $testConn->query("UPDATE subjects SET teacher_id = 10 WHERE id = 11"); // Valid active teacher
    $testConn->query("UPDATE subjects SET teacher_id = 11 WHERE id = 12"); // Blocked teacher
    $testConn->query("UPDATE subjects SET teacher_id = 12 WHERE id = 13"); // Non-teaching admin
    $testConn->query("UPDATE subjects SET teacher_id = 20 WHERE id = 14"); // Cross-tenant teacher
    $testConn->query("UPDATE subjects SET teacher_id = 999999 WHERE id = 15"); // Missing user
    $testConn->query("UPDATE subjects SET teacher_id = 16 WHERE id = 16"); // Nullable blocked state

    // Execute m027 sanitization logic on testConn
    $m027Migration = require __DIR__ . '/../includes/migrations/list/m027_subject_teacher_assignment.php';
    mig_assert($m027Migration($testConn) === true, "m027 execution and sanitization query succeeded");

    $sub11 = $testConn->query("SELECT teacher_id FROM subjects WHERE id = 11")->fetch_assoc();
    mig_assert((int)$sub11['teacher_id'] === 10, "Subject 11 valid active teacher (ID 10) preserved");

    $sub12 = $testConn->query("SELECT teacher_id FROM subjects WHERE id = 12")->fetch_assoc();
    mig_assert($sub12['teacher_id'] === null, "Subject 12 blocked teacher (ID 11) safely nullified");

    $sub13 = $testConn->query("SELECT teacher_id FROM subjects WHERE id = 13")->fetch_assoc();
    mig_assert($sub13['teacher_id'] === null, "Subject 13 non-teaching admin (ID 12) safely nullified");

    $sub14 = $testConn->query("SELECT teacher_id FROM subjects WHERE id = 14")->fetch_assoc();
    mig_assert($sub14['teacher_id'] === null, "Subject 14 cross-tenant teacher (ID 20) safely nullified");

    $sub15 = $testConn->query("SELECT teacher_id FROM subjects WHERE id = 15")->fetch_assoc();
    mig_assert($sub15['teacher_id'] === null, "Subject 15 non-existent teacher (ID 999999) safely nullified");

    $sub16 = $testConn->query("SELECT teacher_id FROM subjects WHERE id = 16")->fetch_assoc();
    mig_assert($sub16['teacher_id'] === null, "Subject 16 nullable-blocked teacher (ID 16) safely nullified");

    $testConn->close();
    unset($testConn);

    // =========================================================================
    // PART 3: Execute MigrationRunner a Second Time (Run 2 Idempotency)
    // =========================================================================
    echo "\n--- Part 3: Executing MigrationRunner a Second Time (Run 2 Idempotency) ---\n";
    $childCmd2 = escapeshellarg($phpBinary) . ' ' . escapeshellarg(__FILE__) . ' --child-run ' . escapeshellarg($testDbUpgrade);
    $outputRun2 = [];
    exec($childCmd2, $outputRun2, $exitCodeRun2);
    if ($exitCodeRun2 !== 0) {
        echo "childCmd2 output: " . implode("\n", $outputRun2) . "\n";
    }
    mig_assert($exitCodeRun2 === 0, "MigrationRunner Run 2 completed as no-op with exit code 0");

    $testConn = new mysqli($servername, $username, $password, $testDbUpgrade);
    $finalVersionCount = (int)$testConn->query("SELECT COUNT(*) as cnt FROM schema_version")->fetch_assoc()['cnt'];
    mig_assert($finalVersionCount === $migrationCount, "schema_version still records every discovered migration (no duplicates)");

    $finalSubjectCount = (int)$testConn->query("SELECT COUNT(*) as cnt FROM subjects")->fetch_assoc()['cnt'];
    mig_assert($finalSubjectCount === 16, "All 16 subject records preserved intact after second run");

    // =========================================================================
    // PART 4: Fresh Schema Installation ($testDbFresh)
    // =========================================================================
    echo "\n--- Part 4: Fresh Schema Installation ($testDbFresh) ---\n";
    if (!$conn->query("CREATE DATABASE `$testDbFresh` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci")) {
        throw new RuntimeException("Failed to create database $testDbFresh: " . $conn->error);
    }

    $freshConn = new mysqli($servername, $username, $password, $testDbFresh);
    if ($freshConn->connect_error) {
        throw new RuntimeException("Failed to connect to $testDbFresh: " . $freshConn->connect_error);
    }

    // Load schema.sql
    $schemaSql = file_get_contents(__DIR__ . '/../install/schema.sql');
    if (!$freshConn->multi_query($schemaSql)) {
        throw new RuntimeException("schema.sql multi_query failed: " . $freshConn->error);
    }
    while (true) {
        if ($res = $freshConn->store_result()) $res->free();
        if (!$freshConn->more_results()) break;
        $freshConn->next_result();
    }
    if ($freshConn->errno) {
        throw new RuntimeException("schema.sql import error: " . $freshConn->error);
    }
    $freshConn->close();
    unset($freshConn);

    $freshConn = new mysqli($servername, $username, $password, $testDbFresh);

    $classIdentityTypes = $freshConn->query("
        SELECT table_name, column_name, column_type
        FROM information_schema.columns
        WHERE table_schema = DATABASE()
          AND (table_name, column_name) IN (
              ('academic_classes', 'id'),
              ('student_admissions', 'academic_class_id')
          )
        ORDER BY table_name, column_name
    ")->fetch_all(MYSQLI_ASSOC);
    mig_assert(
        count($classIdentityTypes) === 2
        && $classIdentityTypes[0]['column_type'] === 'int(11)'
        && $classIdentityTypes[1]['column_type'] === 'int(11)',
        'Fresh schema keeps academic class foreign-key columns type-compatible'
    );

    $classIdentityFk = $freshConn->query("
        SELECT 1
        FROM information_schema.table_constraints
        WHERE constraint_schema = DATABASE()
          AND table_name = 'student_admissions'
          AND constraint_name = 'fk_sa_academic_class'
          AND constraint_type = 'FOREIGN KEY'
        LIMIT 1
    ");
    mig_assert($classIdentityFk && $classIdentityFk->num_rows === 1, 'Fresh schema creates the academic class foreign key');

    // =========================================================================
    // PART 5: Exact Schema & Index Equivalence Verification
    // =========================================================================
    echo "\n--- Part 5: Complete Column-by-Column & Index-by-Index Equivalence Verification ---\n";
    
    // Fetch upgraded columns in ORDINAL_POSITION order
    $colQuery = "SELECT 
                    COLUMN_NAME, 
                    ORDINAL_POSITION, 
                    COLUMN_DEFAULT, 
                    IS_NULLABLE, 
                    DATA_TYPE, 
                    COLUMN_TYPE, 
                    EXTRA, 
                    COLLATION_NAME
                 FROM information_schema.COLUMNS 
                 WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'subjects' 
                 ORDER BY ORDINAL_POSITION ASC";

    $stmtUp = $conn->prepare($colQuery);
    $stmtUp->bind_param("s", $testDbUpgrade);
    $stmtUp->execute();
    $upgradedCols = $stmtUp->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmtUp->close();

    $stmtFr = $conn->prepare($colQuery);
    $stmtFr->bind_param("s", $testDbFresh);
    $stmtFr->execute();
    $freshCols = $stmtFr->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmtFr->close();

    mig_assert(count($upgradedCols) === 16, "Upgraded subjects table has exactly 16 columns");
    mig_assert(count($freshCols) === 16, "Fresh subjects table has exactly 16 columns");

    for ($c = 0; $c < 16; $c++) {
        $u = $upgradedCols[$c];
        $f = $freshCols[$c];
        mig_assert($u['COLUMN_NAME'] === $f['COLUMN_NAME'], "Column #$c name matches ({$f['COLUMN_NAME']})");
        mig_assert($u['ORDINAL_POSITION'] === $f['ORDINAL_POSITION'], "Column '{$f['COLUMN_NAME']}' ordinal position matches ({$f['ORDINAL_POSITION']})");
        mig_assert($u['COLUMN_TYPE'] === $f['COLUMN_TYPE'], "Column '{$f['COLUMN_NAME']}' type matches ({$f['COLUMN_TYPE']})");
        mig_assert($u['IS_NULLABLE'] === $f['IS_NULLABLE'], "Column '{$f['COLUMN_NAME']}' nullability matches ({$f['IS_NULLABLE']})");
        mig_assert($u['COLUMN_DEFAULT'] === $f['COLUMN_DEFAULT'], "Column '{$f['COLUMN_NAME']}' default value matches (" . var_export($f['COLUMN_DEFAULT'], true) . ")");
        mig_assert($u['EXTRA'] === $f['EXTRA'], "Column '{$f['COLUMN_NAME']}' EXTRA matches (" . var_export($f['EXTRA'], true) . ")");
        mig_assert($u['COLLATION_NAME'] === $f['COLLATION_NAME'], "Column '{$f['COLUMN_NAME']}' collation matches (" . var_export($f['COLLATION_NAME'], true) . ")");
    }

    // Fetch index statistics
    $idxQuery = "SELECT 
                    INDEX_NAME, 
                    NON_UNIQUE, 
                    SEQ_IN_INDEX, 
                    COLUMN_NAME, 
                    INDEX_TYPE
                 FROM information_schema.STATISTICS 
                 WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'subjects' 
                 ORDER BY INDEX_NAME ASC, SEQ_IN_INDEX ASC";

    $stmtIdxUp = $conn->prepare($idxQuery);
    $stmtIdxUp->bind_param("s", $testDbUpgrade);
    $stmtIdxUp->execute();
    $upgradedIdxs = $stmtIdxUp->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmtIdxUp->close();

    $stmtIdxFr = $conn->prepare($idxQuery);
    $stmtIdxFr->bind_param("s", $testDbFresh);
    $stmtIdxFr->execute();
    $freshIdxs = $stmtIdxFr->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmtIdxFr->close();

    mig_assert(count($upgradedIdxs) === 12, "Upgraded subjects table has exactly 12 index entries");
    mig_assert(count($freshIdxs) === 12, "Fresh subjects table has exactly 12 index entries");
    mig_assert($upgradedIdxs === $freshIdxs, "Index composition, column sequence, and uniqueness match 100% exactly between upgraded and fresh schemas");

    $freshConn->close();
    unset($freshConn);
    $freshMigrationCmd = escapeshellarg($phpBinary) . ' ' . escapeshellarg(__FILE__) . ' --child-run ' . escapeshellarg($testDbFresh);
    $freshMigrationOutput = [];
    exec($freshMigrationCmd, $freshMigrationOutput, $freshMigrationExit);
    if ($freshMigrationExit !== 0) {
        echo "Fresh migration output: " . implode("\n", $freshMigrationOutput) . "\n";
    }
    mig_assert($freshMigrationExit === 0, 'Installer-style fresh schema migration pipeline completes successfully');
    $freshConn = new mysqli($servername, $username, $password, $testDbFresh);

    $kioskKeys = $freshConn->query("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME IN ('attendance_kiosk_devices','attendance_kiosk_events')
        AND CONSTRAINT_NAME LIKE 'fk_attendance_kiosk_%'");
    mig_assert((int)$kioskKeys->fetch_row()[0] === 6, 'Kiosk database references survive fresh installation');
    $protectAttendance = require __DIR__ . '/../includes/migrations/list/m311_preserve_subject_attendance_history.php';
    mig_assert($protectAttendance($freshConn), 'Reapplying attendance protection is safe');
    $retention = $freshConn->query("SELECT DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='attendance' AND CONSTRAINT_NAME='fk_attendance_student_retain'");
    mig_assert($retention->num_rows === 1 && in_array($retention->fetch_row()[0], ['NO ACTION','RESTRICT'], true), 'Attendance history remains protected');

    $coreClassTables = ['students', 'student_admissions', 'subjects', 'timetables', 'attendance', 'attendance_sessions', 'fee_structures', 'homework', 'quizzes', 'online_classes'];
    $quotedCoreTables = "'" . implode("','", $coreClassTables) . "'";
    $identityColumnCount = (int)$freshConn->query("SELECT COUNT(*) AS total FROM information_schema.columns WHERE table_schema = DATABASE() AND column_name = 'academic_class_id' AND table_name IN ({$quotedCoreTables})")->fetch_assoc()['total'];
    mig_assert($identityColumnCount === count($coreClassTables), 'Fresh install creates canonical class IDs on all ten core academic tables');
    $identityTriggerCount = (int)$freshConn->query("SELECT COUNT(*) AS total FROM information_schema.triggers WHERE trigger_schema = DATABASE() AND trigger_name LIKE '%class_identity'")->fetch_assoc()['total'];
    mig_assert($identityTriggerCount === count($coreClassTables) * 2, 'Fresh install creates insert/update class identity guards on all core tables');
    $aliasTableExists = $freshConn->query("SHOW TABLES LIKE 'academic_class_aliases'");
    mig_assert($aliasTableExists && $aliasTableExists->num_rows === 1, 'Fresh install creates the academic class alias registry');

    // =========================================================================
    // PART 6: Immediate Subject Creation on Fresh Database
    // =========================================================================
    echo "\n--- Part 6: Testing Immediate Subject Creation on Fresh Schema ---\n";
    mig_assert(
        $freshConn->query("INSERT INTO institutions (id, institution_name, email, institution_code) VALUES (1, 'Fresh Inst', 'fresh@inst.com', 'INST01')") === true,
        'Fresh schema accepts the institution fixture'
    );
    $freshConn->query("INSERT INTO users (id, institution_id, name, email, role, password) VALUES (10, 1, 'Fresh Teacher', 'teacher@fresh.com', 'teacher', 'hash')");
    mig_assert($freshConn->query("INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (1, 'Grade 10', 1, 1, 1)") === true, 'Fresh schema accepts canonical class setup');

    $stmt = $freshConn->prepare("INSERT INTO subjects (institution_id, subject_name, class_name, section, code, subject_type, credit_hours, weekly_periods, teacher_id, is_archived) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    if (!$stmt) {
        throw new RuntimeException("Failed to prepare insert statement: " . $freshConn->error);
    }
    $instId = 1;
    $sName = 'Computer Science';
    $cName = 'Grade 10';
    $sec = 'A';
    $code = 'CS-101';
    $type = 'Core';
    $credits = 4;
    $periods = 5;
    $teacherId = 10;
    $isArchived = 0;
    $stmt->bind_param("isssssiiii", $instId, $sName, $cName, $sec, $code, $type, $credits, $periods, $teacherId, $isArchived);
    mig_assert($stmt->execute() === true, "Immediate Subject creation on fresh install schema succeeds");
    $insertedSubId = $stmt->insert_id;
    $stmt->close();

    $freshSub = $freshConn->query("SELECT * FROM subjects WHERE id = $insertedSubId")->fetch_assoc();
    mig_assert($freshSub['code'] === 'CS-101', "Fresh subject code correctly persisted");
    mig_assert($freshSub['subject_type'] === 'Core', "Fresh subject type correctly persisted");
    mig_assert((int)$freshSub['credit_hours'] === 4, "Fresh subject credit_hours correctly persisted");
    mig_assert((int)$freshSub['weekly_periods'] === 5, "Fresh subject weekly_periods correctly persisted");
    mig_assert((int)$freshSub['teacher_id'] === 10, "Fresh subject teacher_id correctly persisted");
    mig_assert((int)$freshSub['is_archived'] === 0, "Fresh subject is_archived correctly persisted");
    mig_assert((int)$freshSub['academic_class_id'] > 0, 'Fresh subject stores canonical academic class identity');

    // Catalog owns subject-code uniqueness; academic mappings may reuse the catalog code.
    $catalogStmt = $freshConn->prepare("INSERT INTO subject_catalog (institution_id, subject_name, code) VALUES (?, 'Computer Science', ?)");
    $catalogStmt->bind_param("is", $instId, $code);
    mig_assert($catalogStmt->execute() === true, "Fresh install schema accepts a unique subject catalog code");
    $catalogStmt->close();

    $dupStmt = $freshConn->prepare("INSERT INTO subject_catalog (institution_id, subject_name, code) VALUES (?, 'CS Duplicate Code', ?)");
    $dupStmt->bind_param("is", $instId, $code);
    $dupResult = $dupStmt->execute();
    mig_assert($dupResult === false, "Fresh install schema rejects duplicate catalog code within same tenant");
    $dupStmt->close();

    echo "\n--- ALL MIGRATION & FRESH-INSTALL SCHEMA TESTS PASSED SUCCESSFULLY ---\n";

} catch (Throwable $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    $testExitCode = 1;
} finally {
    echo "\n--- Guaranteed Teardown & Cleanup Verification ---\n";
    if (isset($testConn) && $testConn instanceof mysqli) {
        $testConn->close();
    }
    if (isset($freshConn) && $freshConn instanceof mysqli) {
        $freshConn->close();
    }

    $cleanupOk1 = $conn->query("DROP DATABASE IF EXISTS `$testDbUpgrade`");
    $cleanupOk2 = $conn->query("DROP DATABASE IF EXISTS `$testDbFresh`");

    if (!$cleanupOk1 || !$cleanupOk2) {
        echo "CRITICAL: Database DROP query failed during teardown!\n";
        $testExitCode = 1;
    }

    // Verify databases no longer exist in INFORMATION_SCHEMA
    $res = $conn->query("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME IN ('$testDbUpgrade', '$testDbFresh')");
    if ($res === false) {
        echo "CRITICAL: Teardown verification query failed to execute: " . $conn->error . "\n";
        $testExitCode = 1;
    } else {
        $remaining = [];
        while ($r = $res->fetch_assoc()) {
            $remaining[] = $r['SCHEMA_NAME'];
        }
        $res->free();
        if (!empty($remaining)) {
            echo "CRITICAL: Teardown verification failed! Databases still exist: " . implode(', ', $remaining) . "\n";
            $testExitCode = 1;
        } else {
            echo "Teardown verification passed: 0 temporary databases remaining.\n";
        }
    }
}

if ($testExitCode !== 0) {
    exit($testExitCode);
}
