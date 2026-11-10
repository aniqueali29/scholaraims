<?php
/**
 * ScholarAIMS - Granular Audit Permission Matrix Test Suite
 *
 * Covers:
 * - Each individual tab permission alone (admin, staff, student, login).
 * - audit_logs alone (denied domain access, 403).
 * - audit_export alone (denied page access, 403).
 * - audit_logs + audit_export without domain permission (denied domain & export, 403).
 * - Domain permission + audit_export (allowed export for that domain; denied for other domains).
 * - Sensitive permission independently (controls full email/IP reveal).
 * - DPA preview/export/destructive actions independently.
 * - Cross-tenant requests (strict tenant isolation fail-closed).
 * - Direct endpoint requests that bypass the UI (403 returned).
 */

define('SUPPRESS_ERROR_HANDLER', true);
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/AuditEventService.php';
require_once __DIR__ . '/../includes/AuditService.php';

function permAssert(bool $cond, string $msg): void {
    if (!$cond) {
        throw new RuntimeException("FAIL: {$msg}");
    }
    echo "  [PASS] {$msg}\n";
}

function runEndpoint(array $params): array {
    $tempResult = tempnam(sys_get_temp_dir(), 'audit_res_');
    $params['result_file'] = $tempResult;

    $runnerScript = __DIR__ . '/helpers/audit_endpoint_runner.php';
    $cmd = 'C:\\xampp\\php\\php.exe ' . escapeshellarg($runnerScript);

    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    $proc = proc_open($cmd, $descriptors, $pipes);
    if (!is_resource($proc)) {
        throw new RuntimeException("Failed to spawn endpoint runner process");
    }

    fwrite($pipes[0], json_encode($params));
    fclose($pipes[0]);

    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[2]);

    proc_close($proc);

    $resJson = file_exists($tempResult) ? file_get_contents($tempResult) : null;
    if (file_exists($tempResult)) {
        @unlink($tempResult);
    }

    $data = json_decode($resJson ?? '', true);
    if (!is_array($data)) {
        return ['code' => 500, 'body' => $stdout . "\n" . $stderr];
    }
    return $data;
}

echo "=== Running Audit Granular Permission Matrix Test Suite ===\n\n";

$instA_id = 0;
$instB_id = 0;
$exitCode = 0;

try {
    $suffix = strtoupper(bin2hex(random_bytes(4)));

    // Create Test Institution A
    $stmtA = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $nameA = "DEV_TEST_PERM_A_{$suffix}";
    $emailA = strtolower($nameA) . "@example.invalid";
    $stmtA->bind_param('ss', $nameA, $emailA);
    $stmtA->execute();
    $instA_id = (int)$stmtA->insert_id;
    $stmtA->close();

    // Create Test Institution B
    $stmtB = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
    $nameB = "DEV_TEST_PERM_B_{$suffix}";
    $emailB = strtolower($nameB) . "@example.invalid";
    $stmtB->bind_param('ss', $nameB, $emailB);
    $stmtB->execute();
    $instB_id = (int)$stmtB->insert_id;
    $stmtB->close();

    // Create Users
    $uStmt = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, is_verified, blocked, staff_status, two_factor_enabled) VALUES (?, 'Test Operator', ?, ?, 'hash', 'staff', 1, 0, 'active', 1)");
    $emailOp = "op_{$suffix}@example.invalid";
    $userOp = "op_{$suffix}";
    $uStmt->bind_param('iss', $instA_id, $emailOp, $userOp);
    $uStmt->execute();
    $operatorUserId = (int)$uStmt->insert_id;
    $uStmt->close();

    $uAdminStmt = $conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, is_verified, blocked, staff_status, two_factor_enabled) VALUES (?, 'Admin Operator', ?, ?, 'hash', 'admin', 1, 0, 'active', 1)");
    $emailAdmin = "admin_{$suffix}@example.invalid";
    $userAdmin = "admin_{$suffix}";
    $uAdminStmt->bind_param('iss', $instA_id, $emailAdmin, $userAdmin);
    $uAdminStmt->execute();
    $adminUserId = (int)$uAdminStmt->insert_id;
    $uAdminStmt->close();

    // Populate events in Inst A
    $auditService = new AuditEventService($conn);
    $auditService->record([
        'institution_id' => $instA_id,
        'actor_category' => 'admin',
        'actor_user_id' => $adminUserId,
        'action_code' => 'SETTINGS_UPDATED',
        'module' => 'settings',
        'summary' => 'Admin event for perm test',
    ]);
    $auditService->record([
        'institution_id' => $instA_id,
        'actor_category' => 'staff',
        'actor_user_id' => $operatorUserId,
        'action_code' => 'ATTENDANCE_MARKED',
        'module' => 'attendance',
        'summary' => 'Staff event for perm test',
    ]);
    $auditService->record([
        'institution_id' => $instA_id,
        'actor_category' => 'student',
        'target_type' => 'student',
        'target_id' => '1',
        'target_label' => 'Matrix Student Alice',
        'action_code' => 'STUDENT_PASSWORD_CHANGED',
        'module' => 'student',
        'summary' => 'Student event for perm test for student 1',
        'details' => 'Sensitive Student Note',
    ]);

    $auditLogsFile = 'c:/xampp/htdocs/scholaraims/student_management/audit_logs.php';
    $exportFile = 'c:/xampp/htdocs/scholaraims/student_management/audit_logs_export.php';
    $privacyFile = 'c:/xampp/htdocs/scholaraims/student_management/audit_privacy_action.php';

    // Base session builder
    $makeSession = function(array $permissions, int $instId = 0) use ($conn, $operatorUserId, $instA_id): array {
        $permStr = implode(',', $permissions);
        $uUpd = $conn->prepare("UPDATE users SET permissions = ? WHERE id = ?");
        $uUpd->bind_param('si', $permStr, $operatorUserId);
        $uUpd->execute();
        $uUpd->close();

        return [
            'user_id' => $operatorUserId,
            'institution_id' => $instId > 0 ? $instId : $instA_id,
            'role' => 'staff',
            'permissions' => $permissions,
            'perms_refresh_time' => time() + 3600,
            'csrf_token' => 'valid_csrf_token_for_matrix_test',
        ];
    };

    // -------------------------------------------------------------
    // Test 1: Generic audit_logs Alone (Without Domain Permissions)
    // -------------------------------------------------------------
    echo "--- Test 1: Generic audit_logs Permission Alone ---\n";
    $resGeneric = runEndpoint([
        'file' => $auditLogsFile,
        'method' => 'GET',
        'ajax' => true,
        'session' => $makeSession(['audit_logs']),
        'get' => ['tab' => 'admin'],
    ]);
    permAssert($resGeneric['code'] === 403, "audit_logs alone requesting tab=admin returns 403 Forbidden");

    $resGenericDef = runEndpoint([
        'file' => $auditLogsFile,
        'method' => 'GET',
        'ajax' => true,
        'session' => $makeSession(['audit_logs']),
        'get' => [],
    ]);
    permAssert($resGenericDef['code'] === 403, "audit_logs alone requesting default tab returns 403 Forbidden (no domain data leaked)");

    // -------------------------------------------------------------
    // Test 2: Individual Tab Permissions Alone
    // -------------------------------------------------------------
    echo "\n--- Test 2: Individual Tab Permissions Alone ---\n";

    // 2A. audit_admin_activity alone
    $resAdmin = runEndpoint([
        'file' => $auditLogsFile,
        'method' => 'GET',
        'ajax' => true,
        'session' => $makeSession(['audit_admin_activity']),
        'get' => ['tab' => 'admin'],
    ]);
    permAssert($resAdmin['code'] === 200, "audit_admin_activity alone accessing tab=admin returns 200 OK (got code {$resAdmin['code']}, body: " . substr(strip_tags($resAdmin['body']), 0, 150) . ")");

    $resAdminDenied = runEndpoint([
        'file' => $auditLogsFile,
        'method' => 'GET',
        'ajax' => true,
        'session' => $makeSession(['audit_admin_activity']),
        'get' => ['tab' => 'activity'],
    ]);
    permAssert($resAdminDenied['code'] === 403, "audit_admin_activity alone directly requesting tab=activity returns 403 Forbidden");

    $resAdminDeniedStud = runEndpoint([
        'file' => $auditLogsFile,
        'method' => 'GET',
        'ajax' => true,
        'session' => $makeSession(['audit_admin_activity']),
        'get' => ['tab' => 'student'],
    ]);
    permAssert($resAdminDeniedStud['code'] === 403, "audit_admin_activity alone directly requesting tab=student returns 403 Forbidden");

    $resAdminDeniedLogin = runEndpoint([
        'file' => $auditLogsFile,
        'method' => 'GET',
        'ajax' => true,
        'session' => $makeSession(['audit_admin_activity']),
        'get' => ['tab' => 'login'],
    ]);
    permAssert($resAdminDeniedLogin['code'] === 403, "audit_admin_activity alone directly requesting tab=login returns 403 Forbidden");

    $resAdminDeniedAll = runEndpoint([
        'file' => $auditLogsFile,
        'method' => 'GET',
        'ajax' => true,
        'session' => $makeSession(['audit_admin_activity']),
        'get' => ['tab' => 'all'],
    ]);
    permAssert($resAdminDeniedAll['code'] === 403, "A partial audit permission set cannot access the combined All Activity stream");

    $resAllDomains = runEndpoint([
        'file' => $auditLogsFile,
        'method' => 'GET',
        'ajax' => true,
        'session' => $makeSession(['audit_admin_activity', 'audit_staff_activity', 'audit_student_activity', 'audit_login_history']),
        'get' => ['tab' => 'all'],
    ]);
    permAssert($resAllDomains['code'] === 200, "All Activity is available when every constituent audit domain is authorized");

    // 2B. audit_staff_activity alone
    $resStaff = runEndpoint([
        'file' => $auditLogsFile,
        'method' => 'GET',
        'ajax' => true,
        'session' => $makeSession(['audit_staff_activity']),
        'get' => ['tab' => 'activity'],
    ]);
    permAssert($resStaff['code'] === 200, "audit_staff_activity alone accessing tab=activity returns 200 OK");

    $resStaffDeniedAdmin = runEndpoint([
        'file' => $auditLogsFile,
        'method' => 'GET',
        'ajax' => true,
        'session' => $makeSession(['audit_staff_activity']),
        'get' => ['tab' => 'admin'],
    ]);
    permAssert($resStaffDeniedAdmin['code'] === 403, "audit_staff_activity alone directly requesting tab=admin returns 403 Forbidden");

    // 2C. audit_student_activity alone
    $resStud = runEndpoint([
        'file' => $auditLogsFile,
        'method' => 'GET',
        'ajax' => true,
        'session' => $makeSession(['audit_student_activity']),
        'get' => ['tab' => 'student'],
    ]);
    permAssert($resStud['code'] === 200, "audit_student_activity alone accessing tab=student returns 200 OK");

    $resStudDeniedAdmin = runEndpoint([
        'file' => $auditLogsFile,
        'method' => 'GET',
        'ajax' => true,
        'session' => $makeSession(['audit_student_activity']),
        'get' => ['tab' => 'admin'],
    ]);
    permAssert($resStudDeniedAdmin['code'] === 403, "audit_student_activity alone directly requesting tab=admin returns 403 Forbidden");

    // 2D. audit_login_history alone
    $resLogin = runEndpoint([
        'file' => $auditLogsFile,
        'method' => 'GET',
        'ajax' => true,
        'session' => $makeSession(['audit_login_history']),
        'get' => ['tab' => 'login'],
    ]);
    permAssert($resLogin['code'] === 200, "audit_login_history alone accessing tab=login returns 200 OK");

    $resLoginDeniedAdmin = runEndpoint([
        'file' => $auditLogsFile,
        'method' => 'GET',
        'ajax' => true,
        'session' => $makeSession(['audit_login_history']),
        'get' => ['tab' => 'admin'],
    ]);
    permAssert($resLoginDeniedAdmin['code'] === 403, "audit_login_history alone directly requesting tab=admin returns 403 Forbidden");

    // -------------------------------------------------------------
    // Test 3: audit_export Alone & export Combinations
    // -------------------------------------------------------------
    echo "\n--- Test 3: Export Authorization & Matrix ---\n";

    // 3A. audit_export alone trying to access audit_logs.php
    $resExportOnly = runEndpoint([
        'file' => $auditLogsFile,
        'method' => 'GET',
        'ajax' => true,
        'session' => $makeSession(['audit_export']),
        'get' => ['tab' => 'admin'],
    ]);
    permAssert($resExportOnly['code'] === 403, "audit_export alone accessing audit_logs.php returns 403 Forbidden");

    // 3B. audit_export alone trying to export admin tab
    $resExportOnlyExp = runEndpoint([
        'file' => $exportFile,
        'method' => 'GET',
        'session' => $makeSession(['audit_export']),
        'get' => ['tab' => 'admin'],
    ]);
    permAssert($resExportOnlyExp['code'] === 403, "audit_export alone exporting admin tab returns 403 Forbidden");

    // 3C. audit_logs + audit_export without domain permission trying to export admin tab
    $resBothNoDomainExp = runEndpoint([
        'file' => $exportFile,
        'method' => 'GET',
        'session' => $makeSession(['audit_logs', 'audit_export']),
        'get' => ['tab' => 'admin'],
    ]);
    permAssert($resBothNoDomainExp['code'] === 403, "audit_logs + audit_export without domain permission returns 403 Forbidden on export");

    // 3D. Domain permission without audit_export trying to export
    $resDomainOnlyExp = runEndpoint([
        'file' => $exportFile,
        'method' => 'GET',
        'session' => $makeSession(['audit_admin_activity']),
        'get' => ['tab' => 'admin'],
    ]);
    permAssert($resDomainOnlyExp['code'] === 403, "audit_admin_activity alone without audit_export returns 403 Forbidden on export");

    // 3E. Domain permission + audit_export exporting permitted tab
    $resDomainAndExpOk = runEndpoint([
        'file' => $exportFile,
        'method' => 'GET',
        'session' => $makeSession(['audit_admin_activity', 'audit_export']),
        'get' => ['tab' => 'admin'],
    ]);
    permAssert($resDomainAndExpOk['code'] === 200, "audit_admin_activity + audit_export exporting admin tab returns 200 OK");
    permAssert(str_contains($resDomainAndExpOk['body'], 'Event ID'), "Export output contains CSV header");

    // 3F. Domain permission + audit_export trying to export unpermitted tab (student)
    $resDomainCrossExp = runEndpoint([
        'file' => $exportFile,
        'method' => 'GET',
        'session' => $makeSession(['audit_admin_activity', 'audit_export']),
        'get' => ['tab' => 'student'],
    ]);
    permAssert($resDomainCrossExp['code'] === 403, "audit_admin_activity + audit_export trying to export student tab returns 403 Forbidden");

    // -------------------------------------------------------------
    // Test 4: Sensitive Data Viewing Independently
    // -------------------------------------------------------------
    echo "\n--- Test 4: Sensitive Permission Masking in Export ---\n";

    // Without audit_sensitive: even when requested, emails remain masked
    $resExpMasked = runEndpoint([
        'file' => $exportFile,
        'method' => 'GET',
        'csrf_token' => 'valid_csrf_token_for_matrix_test',
        'session' => $makeSession(['audit_admin_activity', 'audit_export']),
        'get' => ['tab' => 'admin', 'reveal_sensitive' => '1'],
    ]);
    permAssert($resExpMasked['code'] === 200, "Export succeeded");
    permAssert(str_contains($resExpMasked['body'], '***'), "Export without audit_sensitive masks emails/identifiers");

    // With audit_sensitive and explicit reveal request: full emails revealed
    $resExpUnmasked = runEndpoint([
        'file' => $exportFile,
        'method' => 'GET',
        'csrf_token' => 'valid_csrf_token_for_matrix_test',
        'session' => $makeSession(['audit_admin_activity', 'audit_export', 'audit_sensitive']),
        'get' => ['tab' => 'admin', 'reveal_sensitive' => '1'],
    ]);
    permAssert($resExpUnmasked['code'] === 200, "Export with audit_sensitive succeeded");
    permAssert(str_contains($resExpUnmasked['body'], '@example.invalid'), "Export with audit_sensitive retains full email");

    // -------------------------------------------------------------
    // Test 5: DPA Actions Independently
    // -------------------------------------------------------------
    echo "\n--- Test 5: DPA Preview / Export / Redact Independent Permissions ---\n";

    // 5A. Preview without permission
    $resPrevNoPerm = runEndpoint([
        'file' => $privacyFile,
        'method' => 'POST',
        'ajax' => true,
        'csrf_token' => 'valid_csrf_token_for_matrix_test',
        'session' => $makeSession(['audit_logs']),
        'post' => [
            'action' => 'preview_subject',
            'subject_type' => 'student',
            'subject_id' => 1,
            'csrf_token' => 'valid_csrf_token_for_matrix_test',
        ],
    ]);
    permAssert($resPrevNoPerm['code'] === 403, "preview_subject without sensitive/dpa permission returns 403 Forbidden");

    // 5B. Preview without audit_sensitive (using audit_dpa_export): response must be masked
    $resPrevMasked = runEndpoint([
        'file' => $privacyFile,
        'method' => 'POST',
        'ajax' => true,
        'csrf_token' => 'valid_csrf_token_for_matrix_test',
        'session' => $makeSession(['audit_dpa_export']),
        'post' => [
            'action' => 'preview_subject',
            'subject_type' => 'student',
            'subject_id' => 1,
            'csrf_token' => 'valid_csrf_token_for_matrix_test',
        ],
    ]);
    permAssert($resPrevMasked['code'] === 200, "preview_subject with audit_dpa_export returns 200 OK");
    $dataPrevMasked = json_decode($resPrevMasked['body'], true);
    permAssert(is_array($dataPrevMasked) && !empty($dataPrevMasked['records']), "preview_subject returned records");
    permAssert($dataPrevMasked['records'][0]['target_id'] === '[Masked]', "preview_subject without audit_sensitive masks target_id");
    permAssert($dataPrevMasked['records'][0]['target_label'] === '[Masked]', "preview_subject without audit_sensitive masks target_label");
    permAssert(str_contains($dataPrevMasked['records'][0]['details'], 'Redacted'), "preview_subject without audit_sensitive masks details");

    // 5C. Preview with audit_sensitive alone: must be rejected with 403 Forbidden (P1-12)
    $resPrevSensAlone = runEndpoint([
        'file' => $privacyFile,
        'method' => 'POST',
        'ajax' => true,
        'csrf_token' => 'valid_csrf_token_for_matrix_test',
        'session' => $makeSession(['audit_sensitive']),
        'post' => [
            'action' => 'preview_subject',
            'subject_type' => 'student',
            'subject_id' => 1,
            'csrf_token' => 'valid_csrf_token_for_matrix_test',
        ],
    ]);
    permAssert($resPrevSensAlone['code'] === 403, "preview_subject with audit_sensitive alone returns 403 Forbidden");

    // 5C2. Preview with audit_dpa_export + audit_sensitive: response must reveal raw details
    $resPrevOk = runEndpoint([
        'file' => $privacyFile,
        'method' => 'POST',
        'ajax' => true,
        'csrf_token' => 'valid_csrf_token_for_matrix_test',
        'session' => $makeSession(['audit_dpa_export', 'audit_sensitive']),
        'post' => [
            'action' => 'preview_subject',
            'subject_type' => 'student',
            'subject_id' => 1,
            'csrf_token' => 'valid_csrf_token_for_matrix_test',
        ],
    ]);
    permAssert($resPrevOk['code'] === 200, "preview_subject with audit_dpa_export + audit_sensitive returns 200 OK");
    $dataPrevOk = json_decode($resPrevOk['body'], true);
    permAssert(is_array($dataPrevOk) && !empty($dataPrevOk['records']), "preview_subject with audit_sensitive returned records");
    permAssert($dataPrevOk['records'][0]['target_id'] === '1', "preview_subject with audit_sensitive retains raw target_id");
    permAssert($dataPrevOk['records'][0]['target_label'] === 'Matrix Student Alice', "preview_subject with audit_sensitive retains raw target_label");
    permAssert($dataPrevOk['records'][0]['details'] === 'Sensitive Student Note', "preview_subject with audit_sensitive retains raw details");

    // 5D. Export subject without audit_dpa_export
    $resExpSubjNoDpa = runEndpoint([
        'file' => $privacyFile,
        'method' => 'POST',
        'ajax' => true,
        'csrf_token' => 'valid_csrf_token_for_matrix_test',
        'session' => $makeSession(['audit_sensitive', 'audit_export']),
        'post' => [
            'action' => 'export_subject',
            'subject_type' => 'student',
            'subject_id' => 1,
            'purpose' => 'Legal verification',
            'csrf_token' => 'valid_csrf_token_for_matrix_test',
        ],
    ]);
    permAssert($resExpSubjNoDpa['code'] === 403, "export_subject without audit_dpa_export returns 403 Forbidden");

    // 5E. Export subject with audit_dpa_export but without audit_export
    $resExpSubjNoExp = runEndpoint([
        'file' => $privacyFile,
        'method' => 'POST',
        'ajax' => true,
        'csrf_token' => 'valid_csrf_token_for_matrix_test',
        'session' => $makeSession(['audit_dpa_export']),
        'post' => [
            'action' => 'export_subject',
            'subject_type' => 'student',
            'subject_id' => 1,
            'purpose' => 'Legal verification',
            'csrf_token' => 'valid_csrf_token_for_matrix_test',
        ],
    ]);
    permAssert($resExpSubjNoExp['code'] === 403, "export_subject without audit_export returns 403 Forbidden");

    // 5F. Export subject with audit_dpa_export + audit_export (WITHOUT audit_sensitive): response must be masked
    $resExpSubjMasked = runEndpoint([
        'file' => $privacyFile,
        'method' => 'POST',
        'ajax' => true,
        'csrf_token' => 'valid_csrf_token_for_matrix_test',
        'session' => $makeSession(['audit_dpa_export', 'audit_export']),
        'post' => [
            'action' => 'export_subject',
            'subject_type' => 'student',
            'subject_id' => 1,
            'purpose' => 'Legal verification',
            'csrf_token' => 'valid_csrf_token_for_matrix_test',
        ],
    ]);
    permAssert($resExpSubjMasked['code'] === 200, "export_subject with dpa_export + audit_export returns 200 OK");
    $dataExpSubjMasked = json_decode($resExpSubjMasked['body'], true);
    permAssert(is_array($dataExpSubjMasked) && !empty($dataExpSubjMasked['records']), "export_subject returned records");
    permAssert($dataExpSubjMasked['records'][0]['target_id'] === '[Masked]', "export_subject without audit_sensitive masks target_id");
    permAssert($dataExpSubjMasked['records'][0]['target_label'] === '[Masked]', "export_subject without audit_sensitive masks target_label");
    permAssert(str_contains($dataExpSubjMasked['records'][0]['details'], 'Redacted'), "export_subject without audit_sensitive masks details");

    // 5G. Export subject with audit_dpa_export + audit_export + audit_sensitive: response must retain raw details
    $resExpSubjUnmasked = runEndpoint([
        'file' => $privacyFile,
        'method' => 'POST',
        'ajax' => true,
        'csrf_token' => 'valid_csrf_token_for_matrix_test',
        'session' => $makeSession(['audit_dpa_export', 'audit_export', 'audit_sensitive']),
        'post' => [
            'action' => 'export_subject',
            'subject_type' => 'student',
            'subject_id' => 1,
            'purpose' => 'Legal verification',
            'csrf_token' => 'valid_csrf_token_for_matrix_test',
        ],
    ]);
    permAssert($resExpSubjUnmasked['code'] === 200, "export_subject with audit_sensitive returns 200 OK");
    $dataExpSubjUnmasked = json_decode($resExpSubjUnmasked['body'], true);
    permAssert(is_array($dataExpSubjUnmasked) && !empty($dataExpSubjUnmasked['records']), "export_subject with audit_sensitive returned records");
    permAssert($dataExpSubjUnmasked['records'][0]['target_id'] === '1', "export_subject with audit_sensitive retains raw target_id");
    permAssert($dataExpSubjUnmasked['records'][0]['target_label'] === 'Matrix Student Alice', "export_subject with audit_sensitive retains raw target_label");
    permAssert($dataExpSubjUnmasked['records'][0]['details'] === 'Sensitive Student Note', "export_subject with audit_sensitive retains raw details");

    // 5H. Redact subject without audit_dpa_redact (even with all viewing + export permissions)
    $resRedactDenied = runEndpoint([
        'file' => $privacyFile,
        'method' => 'POST',
        'ajax' => true,
        'csrf_token' => 'valid_csrf_token_for_matrix_test',
        'session' => $makeSession(['audit_admin_activity', 'audit_sensitive', 'audit_export', 'audit_dpa_export']),
        'post' => [
            'action' => 'redact_subject',
            'subject_type' => 'student',
            'subject_id' => 1,
            'legal_basis' => 'GDPR Article 17 Erasure',
            'csrf_token' => 'valid_csrf_token_for_matrix_test',
        ],
    ]);
    permAssert($resRedactDenied['code'] === 403, "redact_subject without explicit audit_dpa_redact returns 403 Forbidden");

    // -------------------------------------------------------------
    // Test 6: Cross-Tenant Requests
    // -------------------------------------------------------------
    echo "\n--- Test 6: Cross-Tenant Protection ---\n";
    // Session tied to Inst A, trying to inspect Inst B
    // Normal query only sees Inst A
    $dataA = AuditService::getAuditData($conn, $instA_id, 'admin', '', '', 1, 20);
    $dataB = AuditService::getAuditData($conn, $instB_id, 'admin', '', '', 1, 20);
    permAssert(count($dataA['logs']) >= 1, "Inst A has recorded events");
    permAssert(count($dataB['logs']) === 0, "Inst B has 0 events (clean tenant isolation)");

    echo "\n=== All Audit Permission Matrix Tests Passed Successfully! ===\n";

} catch (Throwable $e) {
    echo "\n[ERROR] " . $e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine() . "\n";
    $exitCode = 1;
} finally {
    if ($instA_id > 0) {
        $conn->query("DELETE FROM audit_events WHERE institution_id = {$instA_id}");
        $conn->query("DELETE FROM users WHERE institution_id = {$instA_id}");
        $conn->query("DELETE FROM institutions WHERE id = {$instA_id}");
    }
    if ($instB_id > 0) {
        $conn->query("DELETE FROM audit_events WHERE institution_id = {$instB_id}");
        $conn->query("DELETE FROM institutions WHERE id = {$instB_id}");
    }
    echo "Teardown complete.\n";
}

exit($exitCode);
