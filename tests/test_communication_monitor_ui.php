<?php

function monitor_ui_assert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "[FAIL] {$message}\n");
        exit(1);
    }
    echo "[PASS] {$message}\n";
}

$root = dirname(__DIR__);
$smsView = file_get_contents($root . '/student_management/views/settings/sms_debug_logs.php');
$smsJs = file_get_contents($root . '/student_management/assets/js/sms_debug.js');
$smsService = file_get_contents($root . '/includes/SmsService.php');
$emailJs = file_get_contents($root . '/student_management/assets/js/email_center.js');
$emailService = file_get_contents($root . '/includes/EmailCenterService.php');
$smsLayout = file_get_contents($root . '/student_management/views/settings/sms_debug_layout.php');
$smsKpis = file_get_contents($root . '/student_management/views/settings/sms_debug_kpi.php');
$emailLayout = file_get_contents($root . '/student_management/views/email_center/email_center_layout.php');
$smtpView = file_get_contents($root . '/student_management/views/settings/institution_profile/tab_smtp.php');
$profileJs = file_get_contents($root . '/student_management/assets/js/institution_profile.js');
$profileController = file_get_contents($root . '/student_management/institution_profile.php');

monitor_ui_assert($smsView !== false && !str_contains($smsView, 'sms-row-check'), 'SMS monitor has no row-selection controls');
monitor_ui_assert($smsView !== false && !str_contains($smsView, 'trash-can'), 'SMS monitor has no row-delete action');
monitor_ui_assert($smsJs !== false && !str_contains($smsJs, 'deleteSelectedSMS'), 'SMS monitor has no bulk-delete client flow');
monitor_ui_assert($smsService !== false && !str_contains($smsService, "case 'remove_selected'"), 'SMS monitor backend rejects the removed selection action');
monitor_ui_assert($smsView !== false && str_contains($smsView, 'data-sms-status-filter'), 'SMS monitor exposes Email Center-style status tabs');
monitor_ui_assert($smsView !== false && str_contains($smsView, 'smsPageSize') && str_contains($smsView, 'smsRefreshRecords'), 'SMS monitor exposes page-size and refresh controls');
monitor_ui_assert($smsLayout !== false && str_contains($smsLayout, 'email_center.css'), 'communication monitors share the Email Center visual language');
monitor_ui_assert(
    $smsView !== false
        && str_contains($smsView, '<th>Type</th>')
        && str_contains($smsView, '<th>Recipient / Item</th>')
        && str_contains($smsView, '<th>Subject / Value</th>')
        && !str_contains($smsView, '<th class="sms-col-phone">Phone</th>'),
    'SMS monitor uses the Email Center table columns'
);
monitor_ui_assert($emailJs !== false && str_contains($emailJs, "'Created', 'Processed'"), 'Email Center shows separate Created and Processed columns');
monitor_ui_assert($emailService !== false && substr_count($emailService, 'AS processed_at') >= 2, 'Email log and queue records expose processed timestamps');
monitor_ui_assert(
    $emailLayout !== false
        && strpos($emailLayout, 'id="ecMetricTotal"') < strpos($emailLayout, 'id="ecMetricQueued"')
        && strpos($emailLayout, 'id="ecMetricQueued"') < strpos($emailLayout, 'id="ecMetricSent"')
        && strpos($emailLayout, 'id="ecMetricSent"') < strpos($emailLayout, 'id="ecMetricFailed"')
        && !str_contains($emailLayout, 'Delivery Mode</span>'),
    'Email KPI cards use total, pending, delivered, failed order'
);
monitor_ui_assert($emailLayout !== false && !str_contains($emailLayout, 'ecTestSettingsBtn'), 'Email Center has no SMTP diagnostic action');
monitor_ui_assert(
    $emailJs !== false
        && str_contains($emailJs, 'window.__emailCenterEventController?.abort()')
        && str_contains($emailJs, '}, eventOptions);'),
    'Email Center replaces delegated listeners when the SPA reloads the module'
);
monitor_ui_assert(
    $emailJs !== false
        && str_contains($emailJs, 'const activeMutations = new Set()')
        && str_contains($emailJs, 'activeMutations.has(mutationKey)'),
    'Email Center allows only one identical administration mutation at a time'
);
monitor_ui_assert(
    $smtpView !== false
        && str_contains($smtpView, 'data-bs-target="#smtpTestModal"')
        && str_contains($smtpView, 'id="smtpProfileTestEmail"')
        && str_contains($smtpView, 'id="smtpProfileTestBtn"'),
    'Institution Profile Email section owns the SMTP diagnostic modal'
);
monitor_ui_assert(
    $profileJs !== false
        && str_contains($profileJs, "fd.append('ajax_mail_action', 'test_smtp')")
        && str_contains($profileJs, "fd.append('test_email', email)"),
    'Institution Profile submits SMTP diagnostics through its protected AJAX endpoint'
);
monitor_ui_assert(
    $profileController !== false
        && str_contains($profileController, "'institution_profile_test_smtp', 3, 600")
        && str_contains($profileController, 'sendSmtpTest('),
    'Institution Profile SMTP diagnostics are rate limited and centralized'
);
monitor_ui_assert($emailService !== false && str_contains($emailService, 'accepted_unconfirmed'), 'Email health reports provider-accepted messages separately');
monitor_ui_assert($emailService !== false && str_contains($emailService, 'oldest_accepted_age_seconds'), 'Email health reports accepted-message age');
monitor_ui_assert(
    $emailService !== false
        && str_contains($emailService, 'COUNT(*) OVER() AS total_count')
        && str_contains($emailService, "'per_page' => \$perPage")
        && str_contains($emailService, "'total_pages' =>"),
    'Email activity uses tenant-scoped server pagination metadata'
);
monitor_ui_assert(
    $emailJs !== false
        && !str_contains($emailJs, "limit: '500'")
        && str_contains($emailJs, "per_page: String(pageSize)")
        && str_contains($emailJs, 'status: activeStatusFilter')
        && str_contains($emailJs, "q: document.getElementById('ecRecordSearch')"),
    'Email Center sends page, status, and search controls to the server'
);
monitor_ui_assert($smsKpis !== false && str_contains($smsKpis, 'awaiting final delivery confirmation'), 'SMS monitor does not call the queue clear while provider confirmation is pending');

echo "Communication monitor UI checks passed.\n";
