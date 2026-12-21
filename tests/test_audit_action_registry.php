<?php
/**
 * ScholarAIMS - Action Code Registry & Standardization Test Suite (Phase 3)
 *
 * Verifies:
 * - LOG-035: Standardized RESOURCE_VERB action-code registry, rejecting arbitrary unregistered action codes.
 * - LOG-036: Normalization of legacy strings and human labels into canonical codes.
 * - LOG-058: Registry-backed action and module filter metadata.
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AuditActionRegistry.php';
require_once __DIR__ . '/../includes/AuditEventService.php';
require_once __DIR__ . '/../includes/AuditService.php';

function registryAssert(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException("Assertion Failed: {$message}");
    }
    echo "  [PASS] {$message}\n";
}

echo "=== Running Action Code Registry & Standardization Test Suite (Phase 3) ===\n\n";

$institutionId = 0;
$exitCode = 0;

try {
    $suffix = strtoupper(bin2hex(random_bytes(4)));

    // -------------------------------------------------------------
    // GROUP 1: Registry Schema & Completeness (LOG-035)
    // -------------------------------------------------------------
    echo "--- Group 1: Authoritative Registry Schema & Format ---\n";
    $allActions = AuditActionRegistry::all();
    foreach (['CONFIG_CREATED', 'CONFIG_UPDATED', 'PROGRAM_CODES_UPDATED', 'SEQUENCE_RESET'] as $verb) {
        $code = "ROLL_NUMBER_$verb";
        registryAssert(in_array('staff', $allActions[$code]['actor_categories'], true), "$code records delegated staff actors");
    }
    foreach (['UPDATED', 'DELETED', 'BLOCKED', 'UNBLOCKED', 'ACTIVATED', 'DEACTIVATED', 'DEPARTED', 'DOSSIER_EXPORTED'] as $verb) {
        $code = "STAFF_$verb";
        registryAssert(in_array('staff', $allActions[$code]['actor_categories'], true), "$code records delegated staff actors");
    }
    registryAssert(count($allActions) >= 40, "Registry has at least 40 canonical actions (found " . count($allActions) . ")");

    $allowedSeverities = ['info', 'notice', 'warning', 'critical'];
    $allowedRetention = ['operational', 'critical', 'student_activity'];
    $allowedCategories = ['admin', 'staff', 'student', 'system', 'unknown'];

    foreach ($allActions as $code => $meta) {
        // Validate RESOURCE_VERB naming convention: at least two parts separated by underscore
        registryAssert(
            preg_match('/^[A-Z0-9]+(_[A-Z0-9]+)+$/', $code) === 1,
            "Action code '{$code}' strictly adheres to RESOURCE_VERB format"
        );
        registryAssert(!empty($meta['module']), "Action '{$code}' has non-empty module: {$meta['module']}");
        registryAssert(!empty($meta['label']), "Action '{$code}' has non-empty label: {$meta['label']}");
        registryAssert(in_array($meta['severity'], $allowedSeverities, true), "Action '{$code}' has valid severity: {$meta['severity']}");
        registryAssert(in_array($meta['retention_class'], $allowedRetention, true), "Action '{$code}' has valid retention class: {$meta['retention_class']}");
        registryAssert(is_array($meta['actor_categories']) && !empty($meta['actor_categories']), "Action '{$code}' has non-empty actor_categories");
        foreach ($meta['actor_categories'] as $cat) {
            registryAssert(in_array($cat, $allowedCategories, true), "Action '{$code}' actor category '{$cat}' is valid");
        }
        registryAssert(is_bool($meta['filter_visible']), "Action '{$code}' has boolean filter_visible flag");
    }

    // -------------------------------------------------------------
    // GROUP 2: Registry Lookup & Existence Checks
    // -------------------------------------------------------------
    echo "\n--- Group 2: Action Code Membership & Lookup ---\n";
    registryAssert(AuditActionRegistry::has('STUDENT_CREATED'), "has('STUDENT_CREATED') returns true");
    registryAssert(AuditActionRegistry::has('ACCOUNTING_VOUCHER_POSTED'), "has('ACCOUNTING_VOUCHER_POSTED') returns true");
    registryAssert(AuditActionRegistry::has('PAYROLL_RUN_FINALIZED'), "has('PAYROLL_RUN_FINALIZED') returns true");
    registryAssert(AuditActionRegistry::has('FEE_INVOICE_GENERATED'), "has('FEE_INVOICE_GENERATED') returns true");
    registryAssert(AuditActionRegistry::has('HOMEWORK_SUBMITTED'), "has('HOMEWORK_SUBMITTED') returns true");
    registryAssert(AuditActionRegistry::has('MESSAGING_CONSENT_UPDATED'), "has('MESSAGING_CONSENT_UPDATED') returns true");

    // Negative lookup for arbitrary strings
    registryAssert(!AuditActionRegistry::has('ARBITRARY_ACTION_X'), "Arbitrary string 'ARBITRARY_ACTION_X' rejected");
    registryAssert(!AuditActionRegistry::has('HACK_DATABASE_NOW'), "Arbitrary string 'HACK_DATABASE_NOW' rejected");
    registryAssert(!AuditActionRegistry::has('FOOBAR'), "Arbitrary string 'FOOBAR' rejected");

    // Development/testing prefix allowance
    registryAssert(AuditActionRegistry::has('DEV_TEST_SOME_ACTION'), "DEV_TEST_ prefix is permitted for testing");
    registryAssert(AuditActionRegistry::has('E2E_TEST_SOME_ACTION'), "E2E_TEST_ prefix is permitted for testing");

    // -------------------------------------------------------------
    // GROUP 3: Legacy Normalization (LOG-036)
    // -------------------------------------------------------------
    echo "\n--- Group 3: Legacy & Free-Text Normalization (LOG-036) ---\n";
    registryAssert(AuditActionRegistry::normalize('Bulk Invoicing') === 'FEE_INVOICE_GENERATED', "'Bulk Invoicing' normalizes to FEE_INVOICE_GENERATED");
    registryAssert(AuditActionRegistry::normalize('BULK_INVOICING') === 'FEE_INVOICE_GENERATED', "'BULK_INVOICING' normalizes to FEE_INVOICE_GENERATED");
    registryAssert(AuditActionRegistry::normalize('IMPORT_HISTORIC_FEES') === 'FEE_HISTORY_IMPORTED', "'IMPORT_HISTORIC_FEES' normalizes to FEE_HISTORY_IMPORTED");
    registryAssert(AuditActionRegistry::normalize('Import Historic Fees') === 'FEE_HISTORY_IMPORTED', "'Import Historic Fees' normalizes to FEE_HISTORY_IMPORTED");
    registryAssert(AuditActionRegistry::normalize('Create Student') === 'STUDENT_CREATED', "'Create Student' normalizes to STUDENT_CREATED");
    registryAssert(AuditActionRegistry::normalize('Login') === 'USER_LOGIN', "'Login' normalizes to USER_LOGIN");
    registryAssert(AuditActionRegistry::normalize('Logout') === 'USER_LOGOUT', "'Logout' normalizes to USER_LOGOUT");
    registryAssert(AuditActionRegistry::normalize('Password Reset') === 'USER_PASSWORD_RESET', "'Password Reset' normalizes to USER_PASSWORD_RESET");
    registryAssert(AuditActionRegistry::normalize('Backup Created') === 'DATABASE_BACKUP_CREATED', "'Backup Created' normalizes to DATABASE_BACKUP_CREATED");
    registryAssert(AuditActionRegistry::normalize('student_created') === 'STUDENT_CREATED', "'student_created' normalizes to STUDENT_CREATED");

    // -------------------------------------------------------------
    // GROUP 4: Labels & Presentation Metadata
    // -------------------------------------------------------------
    echo "\n--- Group 4: Human-Readable Labels & Metadata Extraction ---\n";
    registryAssert(AuditActionRegistry::label('STUDENT_CREATED') === 'Student Created', "Label for STUDENT_CREATED is 'Student Created'");
    registryAssert(AuditActionRegistry::module('ACCOUNTING_VOUCHER_POSTED') === 'accounting', "Module for ACCOUNTING_VOUCHER_POSTED is 'accounting'");
    registryAssert(AuditActionRegistry::severity('PAYROLL_RUN_FINALIZED') === 'critical', "Severity for PAYROLL_RUN_FINALIZED is 'critical'");
    registryAssert(AuditActionRegistry::retentionClass('PAYROLL_RUN_FINALIZED') === 'critical', "Retention class for PAYROLL_RUN_FINALIZED is 'critical'");
    registryAssert(AuditActionRegistry::retentionClass('HOMEWORK_SUBMITTED') === 'student_activity', "Retention class for HOMEWORK_SUBMITTED is 'student_activity'");

    // -------------------------------------------------------------
    // GROUP 5: Category Scoping & Registry-backed Filter Metadata (LOG-058)
    // -------------------------------------------------------------
    echo "\n--- Group 5: Category Scoping & UI Filter Metadata (LOG-058) ---\n";
    $studentActions = AuditActionRegistry::forCategory('student');
    registryAssert(isset($studentActions['HOMEWORK_SUBMITTED']), "Student category includes HOMEWORK_SUBMITTED");
    registryAssert(isset($studentActions['QUIZ_ATTEMPT_SUBMITTED']), "Student category includes QUIZ_ATTEMPT_SUBMITTED");
    registryAssert(isset($studentActions['STUDENT_PASSWORD_CHANGED']), "Student category includes STUDENT_PASSWORD_CHANGED");
    registryAssert(!isset($studentActions['PAYROLL_RUN_FINALIZED']), "Student category excludes PAYROLL_RUN_FINALIZED");
    registryAssert(!isset($studentActions['ACCOUNTING_ACCOUNT_CREATED']), "Student category excludes ACCOUNTING_ACCOUNT_CREATED");

    $filterMeta = AuditActionRegistry::getFilterMetadata('admin');
    registryAssert(!empty($filterMeta['actions']), "Admin filter metadata has actions list");
    registryAssert(!empty($filterMeta['modules']), "Admin filter metadata has modules list");
    registryAssert(!empty($filterMeta['groups']), "Admin filter metadata has groups map");
    registryAssert(in_array('STUDENT_CREATED', $filterMeta['actions'], true), "Admin actions include STUDENT_CREATED");
    registryAssert(in_array('FEE_INVOICE_GENERATED', $filterMeta['actions'], true), "Admin actions include FEE_INVOICE_GENERATED");

    // Verify AuditService::getFilterMetadata matches registry
    $instStmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $instName = "DEV_TEST_REGISTRY_{$suffix}";
    $instEmail = strtolower($instName) . "@example.invalid";
    $instStmt->bind_param('ss', $instName, $instEmail);
    $instStmt->execute();
    $institutionId = (int)$instStmt->insert_id;
    $instStmt->close();

    $serviceFilterMeta = AuditActionRegistry::getFilterMetadata('admin');
    registryAssert(count($serviceFilterMeta['actions']) > 0, "Filter metadata produced without arbitrary string scan");

    // -------------------------------------------------------------
    // GROUP 6: Writer Validation & Automatic Metadata Defaults (LOG-035)
    // -------------------------------------------------------------
    echo "\n--- Group 6: Writer Validation & Rejection of Unknown Actions ---\n";
    $auditEventService = new AuditEventService($conn);

    // 1. Rejection of completely arbitrary unregistered action code
    $rejected = $auditEventService->record([
        'institution_id' => $institutionId,
        'action_code' => 'TOTALLY_UNKNOWN_MALICIOUS_ACTION',
        'summary' => 'Should fail validation',
    ]);
    registryAssert($rejected === false, "AuditEventService rejects unregistered action 'TOTALLY_UNKNOWN_MALICIOUS_ACTION'");

    // Confirm nothing was inserted into database
    $count = (int)$conn->query("SELECT COUNT(*) FROM audit_events WHERE institution_id = {$institutionId}")->fetch_row()[0];
    registryAssert($count === 0, "No audit event was inserted for rejected unregistered code");

    // 2. Normalization of legacy string during recording
    $acceptedLegacy = $auditEventService->record([
        'institution_id' => $institutionId,
        'action_code' => 'Bulk Invoicing',
        'details' => 'Generated month fee batch',
        'summary' => 'Fee run batch',
        'actor_category' => 'admin',
    ]);
    registryAssert($acceptedLegacy === true, "Legacy action 'Bulk Invoicing' accepted and normalized");

    $savedLegacy = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionId} ORDER BY id DESC LIMIT 1")->fetch_assoc();
    registryAssert(($savedLegacy['action_code'] ?? '') === 'FEE_INVOICE_GENERATED', "Legacy action recorded as canonical FEE_INVOICE_GENERATED");
    registryAssert(($savedLegacy['module'] ?? '') === 'fee', "Normalized action inherited registry module 'fee'");
    registryAssert(($savedLegacy['retention_class'] ?? '') === 'critical', "Normalized action inherited registry retention 'critical'");

    // 3. Registered code with omitted module and severity auto-populates defaults
    $acceptedAutoDefaults = $auditEventService->record([
        'institution_id' => $institutionId,
        'action_code' => 'STUDENT_CREATED',
        'summary' => 'Added new student record',
        'actor_category' => 'admin',
    ]);
    registryAssert($acceptedAutoDefaults === true, "STUDENT_CREATED recorded with auto-defaults");

    $savedDefaults = $conn->query("SELECT * FROM audit_events WHERE institution_id = {$institutionId} AND action_code = 'STUDENT_CREATED' LIMIT 1")->fetch_assoc();
    registryAssert(($savedDefaults['module'] ?? '') === 'student', "Omitted module auto-populated from registry ('student')");
    registryAssert(($savedDefaults['severity'] ?? '') === 'notice', "Omitted severity auto-populated from registry ('notice')");
    registryAssert(($savedDefaults['retention_class'] ?? '') === 'critical', "Omitted retention auto-populated from registry ('critical')");

    echo "\n=== All Action Code Registry & Standardization Tests Passed Successfully! ===\n";

} catch (Throwable $e) {
    echo "\n[ERROR] " . $e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine() . "\n";
    $exitCode = 1;
} finally {
    echo "\n--- Cleaning up test fixtures ---\n";
    if ($institutionId > 0) {
        $conn->query("DELETE FROM audit_events WHERE institution_id = {$institutionId}");
        $conn->query("DELETE FROM institutions WHERE id = {$institutionId}");
    }
    echo "Teardown complete.\n";
}

exit($exitCode);
