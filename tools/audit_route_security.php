<?php
require_once __DIR__ . '/cli_only.php';
/**
 * Minimal direct-route security regression checker.
 *
 * Usage:
 *   php tools/audit_route_security.php --base-url=http://localhost/scholaraims
 *   php tools/audit_route_security.php --base-url=http://localhost/scholaraims --label=student --cookie="Scholaraims_session=..."
 */

$baseUrl = 'http://localhost/scholaraims';
$cookie = '';
$label = 'anonymous/missing-CSRF';
foreach ($argv as $arg) {
    if (strpos($arg, '--base-url=') === 0) {
        $baseUrl = rtrim(substr($arg, 11), '/');
    } elseif (strpos($arg, '--cookie=') === 0) {
        $cookie = substr($arg, 9);
    } elseif (strpos($arg, '--label=') === 0) {
        $label = substr($arg, 8);
    }
}

$blockedPatterns = [
    'access denied',
    'forbidden',
    'unauthorized',
    'session expired',
    'please login',
    'permission denied',
    'do not have permission',
    'login.php',
    'csrf',
    'invalid security token',
    'security token invalid',
];

$cases = [
    // Web-Root & Installer Files
    ['GET',  '/install/'],
    ['GET',  '/install/index.php'],
    ['GET',  '/license_server/'],
    ['GET',  '/license_server/index.php'],
    ['GET',  '/license_server/licenses.php'],

    // Sensitive Admin Scripts & Schemas
    ['GET',  '/student_management/create_library_schema.php'],
    ['GET',  '/student_management/audit_logs.php'],
    ['GET',  '/student_management/email_center.php'],
    ['GET',  '/student_management/system_backups.php'],
    ['GET',  '/student_management/sms_debug.php'],
    ['GET',  '/student_management/security_center.php'],
    ['GET',  '/student_management/license_status.php'],

    // Print & Template Endpoints (Direct GET & missing token checks)
    ['GET',  '/student_management/id_card_print.php'],
    ['GET',  '/student_management/print_salary.php'],
    ['GET',  '/student_management/print_salary.php?id=1'],
    ['GET',  '/student_management/print_challan.php'],
    ['GET',  '/student_management/print_fee_report.php?type=daily_cash'],
    ['GET',  '/print-fee-report?type=daily_cash'],
    ['GET',  '/student_management/print_bulk_challans.php'],
    ['GET',  '/print-final-settlements'],
    ['GET',  '/student_management/print_timetable.php'],
    ['GET',  '/print-timetable'],
    ['GET',  '/print-staff-access-handover?id=1'],
    ['GET',  '/student_management/print_student_dossier.php'],
    ['GET',  '/student_management/print_student_dossier.php?student_id=1'],
    ['GET',  '/print-dossier'],
    ['GET',  '/print-dossier?student_id=1'],
    ['GET',  '/student_management/qr_generator.php'],
    ['GET',  '/student_management/alumni.php'],
    ['GET',  '/student_management/create_quiz.php?action=download_template'],
    ['GET',  '/student_management/fees.php?action=download_csv_template'],

    // Export & Preview Endpoints (Direct GET checks)
    ['GET',  '/student_management/preview.php'],
    ['GET',  '/student_management/preview.php?source=invoices&doc_type=pdf'],
    ['GET',  '/student_management/preview.php?source=invoices&doc_type=csv'],
    ['GET',  '/student_management/preview.php?source=fee_reports&doc_type=pdf'],
    ['GET',  '/student_management/preview.php?source=fee_reports&doc_type=csv'],
    ['GET',  '/student_management/preview.php?source=alumni_directory&doc_type=csv'],
    ['GET',  '/student_management/performance_export.php'],
    ['GET',  '/student_management/attendance_export.php'],
    ['GET',  '/student_management/library_analytics.php'],
    ['GET',  '/student_management/library_report_export.php'],
    ['GET',  '/student_management/fee_reports.php'],
    ['GET',  '/bank-reconciliation'],
    ['GET',  '/student_management/bank_reconciliation.php'],
    ['GET',  '/student_management/daybook.php'],
    ['GET',  '/student_management/export_payroll.php'],
    ['GET',  '/student_management/homework_review.php?id=1'],
    ['GET',  '/student_management/student_quiz_review.php?attempt_id=1'],
    ['GET',  '/student_management/mark_attendance_qr.php?token=0123456789abcdef0123456789abcdef'],

    // Protected File/Attachment Viewers (Root API Routes)
    ['GET',  '/api/view_attachment.php?file=security-route-probe.png'],
    ['GET',  '/attachment/security-route-probe.png'],
    ['GET',  '/attachments/security-route-probe.png'],
    ['GET',  '/api/attachment/security-route-probe.png'],
    ['GET',  '/api/view_avatar.php?user_id=1'],
    ['GET',  '/avatar/1'],
    ['GET',  '/api/view_homework_file.php?kind=assignment&id=1'],
    ['GET',  '/api/view_announcement_attachment.php?id=1'],
    ['GET',  '/api/announcement_popup.php'],
    ['GET',  '/api/export_attachments.php'],
    ['GET',  '/student_management/settings/save_role_ajax.php?id=1'],
    ['GET',  '/student_management/settings/install_addon.php'],

    // POST Actions with Missing/Invalid CSRF
    ['POST', '/student_management/library_books.php', ['action' => 'add_book']],
    ['POST', '/student_management/library_transactions.php', ['action' => 'issue_book']],
    ['POST', '/student_management/library_bulk_action.php', ['action' => 'delete_selected']],
    ['POST', '/student_management/library_bulk_action.php', ['action' => 'export_csv', 'ids' => '1,2']],
    ['POST', '/student_management/performance_ajax.php', ['action' => 'get_performance_history']],
    ['POST', '/student_management/performance_export.php', ['action' => 'export_csv', 'format' => 'csv']],
    ['POST', '/student_management/attendance_export.php', ['format' => 'csv']],
    ['POST', '/student_management/student_admissions.php', ['action' => 'export_csv']],
    ['POST', '/student_management/system_backups.php?action=upload_backup_archive'],
    ['POST', '/student_management/system_backups.php?action=send_restore_otp', ['file' => 'probe.slbackup']],
    ['POST', '/student_management/system_backups.php?action=restore_backup', ['file' => 'probe.slbackup', 'restore_otp' => '000000']],
    ['POST', '/student_management/export_payroll.php', ['format' => 'excel']],
    ['POST', '/student_management/print_salary.php', ['id' => 1]],
    ['POST', '/student_management/print_challan.php', ['token' => '0123456789abcdef0123456789abcdef']],
    ['POST', '/student_management/print_bulk_challans.php', ['tokens' => '0123456789abcdef0123456789abcdef']],
    ['POST', '/print-final-settlements', ['billing_run_key' => '0123456789abcdef0123456789abcdef']],
    ['POST', '/student_management/print_timetable.php', ['view' => 'class']],
    ['POST', '/student_management/print_student_dossier.php', ['student_id' => 1]],
    ['POST', '/student_management/id_card_print.php', ['ids' => '1,2']],
    ['POST', '/api/export_attachments.php', ['id' => 1]],
    ['POST', '/api/announcement_popup.php', ['announcement_id' => 1]],
    ['POST', '/student_management/student_attendance_ajax.php', ['action' => 'mark_qr_attendance', 'qr_token' => 'abc']],
    ['POST', '/student_management/sms_worker.php', ['action' => 'process_sms_queue']],
    ['POST', '/student_management/academic_policies_ajax.php', ['action' => 'dashboard']],
    ['POST', '/student_management/session_manager_ajax.php', ['action' => 'create_session', 'name' => 'Test']],
    ['POST', '/student_management/email_center.php', ['ajax' => '1', 'action' => 'process_queue']],
    ['POST', '/student_management/setup_wizard_ajax.php', ['action' => 'create_initial_session', 'session_name' => 'Test']],
    ['POST', '/student_management/security_center_ajax.php', ['action' => 'revoke_session', 'session_id' => 1]],
    ['POST', '/student_management/staff_profile.php', ['action' => 'upload_avatar']],
    ['POST', '/student_management/daybook.php', ['action' => 'post_voucher']],
    ['POST', '/student_management/bank_reconciliation.php?ajax=1', ['action' => 'get_bank_scroll_batches']],
    ['POST', '/student_management/bank_reconciliation.php?ajax=1', ['action' => 'post_bank_scroll_rows', 'batch_id' => 1]],
    ['POST', '/student_management/settings/install_addon.php', ['action' => 'install']],
];

function requestRoute(string $baseUrl, string $cookie, array $case): array
{
    [$method, $path] = $case;
    $fields = $case[2] ?? [];
    $ch = curl_init($baseUrl . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
    ]);

    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($fields));
    }
    if ($cookie !== '') {
        curl_setopt($ch, CURLOPT_COOKIE, $cookie);
    }

    $raw = curl_exec($ch);
    $error = curl_error($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);

    return [
        'status' => $status,
        'headers' => is_string($raw) ? substr($raw, 0, $headerSize) : '',
        'body' => is_string($raw) ? substr($raw, $headerSize) : '',
        'error' => $error,
    ];
}

function isBlocked(array $result, array $patterns): bool
{
    if ($result['error'] !== '') return false;
    if (in_array($result['status'], [301, 302, 303, 307, 308, 400, 401, 403, 404, 405], true)) return true;

    $haystack = strtolower($result['headers'] . "\n" . substr($result['body'], 0, 1000));
    foreach ($patterns as $pattern) {
        if (strpos($haystack, $pattern) !== false) return true;
    }
    return false;
}

$failures = 0;
echo "Security route check: {$baseUrl}\n";
echo "Session label: {$label}\n\n";

foreach ($cases as $case) {
    [$method, $path] = $case;
    $result = requestRoute($baseUrl, $cookie, $case);
    $blocked = isBlocked($result, $blockedPatterns);
    $status = $result['error'] !== '' ? 'ERR' : (string) $result['status'];
    $resultLabel = $blocked ? 'PASS' : 'FAIL';

    if (!$blocked) $failures++;
    printf("[%s] %-4s %-58s HTTP %s\n", $resultLabel, $method, $path, $status);
    if ($result['error'] !== '') {
        echo "       {$result['error']}\n";
    }
}

echo "\n";
if ($failures > 0) {
    echo "{$failures} route check(s) did not look blocked.\n";
    exit(1);
}

echo "All checked routes looked blocked for {$label} requests.\n";
