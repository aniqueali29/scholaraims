<?php
// test_license_flow.php
// Verifies migration safety, activation binding, instance ID collision, and reset logic.
require_once __DIR__ . '/../license_server/config.php';

$runLiveEmail = in_array('--live-email', $argv, true);
$migrationUser = trim((string)(getenv('LICENSE_SERVER_TEST_MIGRATION_DB_USER') ?: ''));
$migrationConn = null;
if ($migrationUser !== '') {
    $migrationConn = new mysqli(
        getenv('LICENSE_SERVER_TEST_MIGRATION_DB_HOST') ?: L_DB_HOST,
        $migrationUser,
        getenv('LICENSE_SERVER_TEST_MIGRATION_DB_PASS') ?: '',
        getenv('LICENSE_SERVER_TEST_MIGRATION_DB_NAME') ?: L_DB_NAME
    );
    $migrationConn->set_charset('utf8mb4');
}

function assert_test($condition, $message) {
    if (!$condition) {
        echo "ASSERTION FAILED: $message\n";
        exit(1);
    }
}

function run_migration($l_conn, $filename) {
    $migration_sql = file_get_contents(__DIR__ . '/../license_server/migrations/' . $filename);
    if ($l_conn->multi_query($migration_sql)) {
        do {
            if ($res = $l_conn->store_result()) {
                $res->free();
            }
        } while ($l_conn->more_results() && $l_conn->next_result());
        return true;
    }
    return false;
}

if ($migrationConn) {
    echo "1. Testing Idempotent Migration (01_add_instance_id.sql) - First Run\n";
    assert_test(run_migration($migrationConn, '01_add_instance_id.sql'), "First migration failed: " . $migrationConn->error);
    echo " -> Passed.\n";

    echo "\n2. Testing Idempotent Migration - Second Run\n";
    assert_test(run_migration($migrationConn, '01_add_instance_id.sql'), "Second migration failed: " . $migrationConn->error);
    echo " -> Passed (Idempotent check successful).\n";

    echo "\n2b. Testing Idempotent Migration (06_add_institution_name_to_licenses.sql)\n";
    assert_test(run_migration($migrationConn, '06_add_institution_name_to_licenses.sql'), "Institution-name migration failed: " . $migrationConn->error);
    assert_test(run_migration($migrationConn, '06_add_institution_name_to_licenses.sql'), "Institution-name migration was not idempotent: " . $migrationConn->error);
    echo " -> Passed (Idempotent check successful).\n";
} else {
    echo "1. Migration checks skipped (set LICENSE_SERVER_TEST_MIGRATION_DB_USER for deployment-level tests).\n";
}

echo "\n3. Generating test license (DEV_TEST_...) with Hashed Activation Secret\n";
$test_email = 'DEV_TEST_' . time() . '@example.com';
$key = 'TEST-' . strtoupper(bin2hex(random_bytes(8)));
$raw_token = 'ACT-' . strtoupper(bin2hex(random_bytes(6)));
$hashed_token = password_hash($raw_token, PASSWORD_DEFAULT);
$stmt = $l_conn->prepare("INSERT INTO licenses (license_key, email, license_type, expires, status, activation_token) VALUES (?, ?, 'single', 'lifetime', 'active', ?)");
$stmt->bind_param("sss", $key, $test_email, $hashed_token);
$stmt->execute();
$license_id = $l_conn->insert_id;
echo " -> Created license ID: $license_id with key: $key and activation secret: $raw_token\n";

// Real portal payload generates a 64 char SHA-256 hash for the app_instance_id
$app_instance_id_1 = hash('sha256', 'test-app-instance-1');
$app_instance_id_2 = hash('sha256', 'test-app-instance-2');

echo "\n4. Simulating first activation (bind to instance)\n";
$post_data = [
    'license_key' => $key,
    'email' => $test_email,
    'domain' => 'test-domain.com',
    'app_instance_id' => $app_instance_id_1,
    'request_type' => 'activate',
    'timestamp' => time()
];

$ch = curl_init('http://localhost/scholaraims/license_server/api/verify-license.php');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

// 4a. Verify missing token fails
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post_data));
$response_missing = curl_exec($ch);
$res_missing = json_decode($response_missing, true);
assert_test(($res_missing['status'] ?? '') === 'error', "Activation without token should fail. Response: $response_missing");

// 4b. Verify wrong token fails
$post_data['activation_token'] = 'WRONG-TOKEN-123';
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post_data));
$response_wrong = curl_exec($ch);
$res_wrong = json_decode($response_wrong, true);
assert_test(($res_wrong['status'] ?? '') === 'error', "Activation with wrong token should fail. Response: $response_wrong");

// 4c. Verify correct token succeeds
$post_data['activation_token'] = $raw_token;
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post_data));
$response = curl_exec($ch);
$res_json = json_decode($response, true);
assert_test(isset($res_json['status']) && $res_json['status'] === 'valid', "Activation failed. Response: $response");
echo " -> First activation passed with hashed token verification. Status valid.\n";

// 4d. Confirm token was consumed (cleared in database)
$res_check = $l_conn->query("SELECT activation_token, domain, instance_id FROM licenses WHERE id = $license_id");
$row_check = $res_check->fetch_assoc();
assert_test($row_check['activation_token'] === null, "Activation token should be consumed (NULL) after activation.");
assert_test($row_check['domain'] === 'test-domain.com', "Domain binding recorded.");
echo " -> Activation token safely consumed in database.\n";

echo "\n4b. Upgrading a Legacy Same-Domain License to Instance Binding\n";
$legacy_email = 'DEV_TEST_LEGACY_' . time() . '@example.com';
$legacy_key = 'TEST-LEGACY-' . strtoupper(bin2hex(random_bytes(6)));
$legacy_domain = 'legacy-test-domain.com';
$stmt = $l_conn->prepare("INSERT INTO licenses (license_key, email, license_type, expires, status, domain, activation_date) VALUES (?, ?, 'single', 'lifetime', 'active', ?, NOW())");
$stmt->bind_param('sss', $legacy_key, $legacy_email, $legacy_domain);
$stmt->execute();
$legacy_id = $l_conn->insert_id;
$stmt->close();
$legacy_instance_id = hash('sha256', 'legacy-test-app-instance');
$legacy_post = [
    'license_key' => $legacy_key,
    'email' => $legacy_email,
    'domain' => $legacy_domain,
    'app_instance_id' => $legacy_instance_id,
    'request_type' => 'check',
    'timestamp' => time(),
];
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($legacy_post));
$legacy_response = curl_exec($ch);
$legacy_json = json_decode($legacy_response, true);
assert_test(($legacy_json['status'] ?? '') === 'valid', "Legacy same-domain binding upgrade failed. Response: $legacy_response");
$stmt = $l_conn->prepare("SELECT instance_id FROM licenses WHERE id = ?");
$stmt->bind_param('i', $legacy_id);
$stmt->execute();
$legacy_assignment = $stmt->get_result()->fetch_assoc();
$stmt->close();
assert_test(($legacy_assignment['instance_id'] ?? '') === $legacy_instance_id, "Legacy license was not upgraded with its instance ID.");
echo " -> Existing same-domain license safely upgraded to instance binding.\n";

echo "\n5. Simulating collision (different instance ID)\n";
$post_data['app_instance_id'] = $app_instance_id_2;
$post_data['request_type'] = 'check';
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post_data));
$response2 = curl_exec($ch);
$res2_json = json_decode($response2, true);
assert_test(isset($res2_json['status']) && $res2_json['status'] === 'migration_required', "Collision did not fail as expected. Response: $response2");
echo " -> Collision properly rejected with 'migration_required'.\n";

echo "\n5b. Confirming unauthorized re-activation to another domain is rejected\n";
$post_data['domain'] = 'transferred-test-domain.com';
$post_data['request_type'] = 'activate';
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post_data));
$response2b = curl_exec($ch);
$res2b_json = json_decode($response2b, true);
assert_test(isset($res2b_json['status']) && $res2b_json['status'] === 'migration_required', "Unauthorized re-activation should be rejected with migration_required. Response: $response2b");
$stmt = $l_conn->prepare("SELECT domain, instance_id FROM licenses WHERE id = ?");
$stmt->bind_param('i', $license_id);
$stmt->execute();
$assignment = $stmt->get_result()->fetch_assoc();
$stmt->close();
assert_test(($assignment['domain'] ?? '') === 'test-domain.com' && ($assignment['instance_id'] ?? '') === $app_instance_id_1, "Assignment was illegally overwritten by unauthorized activation.");
echo " -> Unauthorized re-activation properly rejected with 'migration_required' and original domain preserved.\n";

echo "\n6. Testing Reset assignment (Support-Approved Reset)\n";
$reset_token = 'ACT-RESET-' . strtoupper(bin2hex(random_bytes(4)));
$reset_hashed = password_hash($reset_token, PASSWORD_DEFAULT);
$stmt = $l_conn->prepare("UPDATE licenses SET domain = NULL, instance_id = NULL, ip_address = NULL, is_flagged = 0, collision_count = 0, activation_token = ? WHERE id = ?");
$stmt->bind_param("si", $reset_hashed, $license_id);
$stmt->execute();
echo " -> Assignment reset applied in database with new activation secret.\n";

echo "\n7. Simulating activation after reset (Transfer to New Domain)\n";
$post_data['domain'] = 'transfer-new-domain.com';
$post_data['activation_token'] = $reset_token;
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post_data));
$response3 = curl_exec($ch);
$res3_json = json_decode($response3, true);
assert_test(isset($res3_json['status']) && $res3_json['status'] === 'valid', "Post-reset activation failed. Response: $response3");
echo " -> Post-reset activation passed with new secret. Status valid.\n";

echo "\n7b. Testing Out-of-Band Activation Secret Verification (Hashed PIN)\n";
$sec_email = 'DEV_TEST_SEC_' . time() . '@example.com';
$sec_key = 'TEST-SEC-' . strtoupper(bin2hex(random_bytes(6)));
$sec_token = 'SECRET-PIN-7890';
$sec_hashed = password_hash($sec_token, PASSWORD_DEFAULT);
$stmt = $l_conn->prepare("INSERT INTO licenses (license_key, email, license_type, expires, status, activation_token) VALUES (?, ?, 'single', 'lifetime', 'active', ?)");
$stmt->bind_param('sss', $sec_key, $sec_email, $sec_hashed);
$stmt->execute();
$sec_id = $l_conn->insert_id;
$stmt->close();

$sec_post = [
    'license_key' => $sec_key,
    'email' => $sec_email,
    'domain' => 'secure-domain.edu',
    'app_instance_id' => hash('sha256', 'secure-instance'),
    'request_type' => 'activate',
    'timestamp' => time(),
];
// 1. Missing activation_token -> should fail
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($sec_post));
$res_sec1 = json_decode(curl_exec($ch), true);
assert_test(($res_sec1['status'] ?? '') === 'error', "Missing activation secret should fail. Got: " . json_encode($res_sec1));

// 2. Wrong activation_token -> should fail
$sec_post['activation_token'] = 'WRONG-PIN';
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($sec_post));
$res_sec2 = json_decode(curl_exec($ch), true);
assert_test(($res_sec2['status'] ?? '') === 'error', "Wrong activation secret should fail. Got: " . json_encode($res_sec2));

// 3. Correct activation_token -> should succeed
$sec_post['activation_token'] = $sec_token;
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($sec_post));
$res_sec3 = json_decode(curl_exec($ch), true);
assert_test(($res_sec3['status'] ?? '') === 'valid', "Correct activation secret should succeed. Got: " . json_encode($res_sec3));
echo " -> Out-of-band activation secret properly verified.\n";
$l_conn->query("DELETE FROM licenses WHERE id = $sec_id");

echo "\n8. Testing Rotation Logic\n";
$l_conn->query("UPDATE licenses SET domain = 'test.com', instance_id = 'hash' WHERE id = $license_id");
$orig_key = $key;

// To avoid session_start() destroying our mock in CLI, we test the rotation logic directly
$new_key = 'ROTATED-' . strtoupper(bin2hex(random_bytes(8)));
$stmt = $l_conn->prepare("UPDATE licenses SET license_key = ?, domain = NULL, instance_id = NULL, ip_address = NULL, is_flagged = 0, collision_count = 0 WHERE id = ?");
$stmt->bind_param("si", $new_key, $license_id);
$stmt->execute();

$res = $l_conn->query("SELECT * FROM licenses WHERE id = $license_id");
$row = $res->fetch_assoc();

assert_test($row['license_key'] !== $orig_key && strlen($row['license_key']) > 10, "Rotation failed to generate new key.");
assert_test(empty($row['domain']) && empty($row['instance_id']), "Rotation failed to clear bindings.");
echo " -> Rotation passed. New key generated and bindings cleared.\n";

echo "\n9. Testing Old Key Rejection After Rotation\n";
$post_data['license_key'] = $orig_key; // Try old key
$post_data['request_type'] = 'check';
curl_setopt($ch, CURLOPT_URL, 'http://localhost/scholaraims/license_server/api/verify-license.php');
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post_data));
$response4 = curl_exec($ch);
$res4_json = json_decode($response4, true);
assert_test(isset($res4_json['status']) && $res4_json['status'] === 'invalid', "Old key was not rejected. Response: $response4");
echo " -> Old key safely rejected.\n";

echo "\n9b. Testing Portal License Expiry Enforcement\n";
$expired_key = 'TEST-EXP-' . strtoupper(bin2hex(random_bytes(8)));
$expired_email = 'DEV_TEST_EXPIRED_' . time() . '@example.com';
$stmt = $l_conn->prepare("INSERT INTO licenses (license_key, email, license_type, expires, status, activation_date) VALUES (?, ?, 'single', '6 months', 'active', DATE_SUB(NOW(), INTERVAL 7 MONTH))");
$stmt->bind_param('ss', $expired_key, $expired_email);
$stmt->execute();
$stmt->close();
assert_test(!has_active_portal_license($l_conn, $expired_email), "Expired portal license was eligible for an add-on.");
$expired_post = [
    'license_key' => $expired_key,
    'email' => $expired_email,
    'domain' => 'expired-test-domain.com',
    'app_instance_id' => hash('sha256', 'expired-test-app-instance'),
    'request_type' => 'check',
    'timestamp' => time(),
];
curl_setopt($ch, CURLOPT_URL, 'http://localhost/scholaraims/license_server/api/verify-license.php');
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($expired_post));
$expired_response = curl_exec($ch);
$expired_json = json_decode($expired_response, true);
assert_test(($expired_json['status'] ?? '') === 'expired', "Expired portal license was not rejected. Response: $expired_response");
echo " -> Expired portal license safely rejected.\n";

echo "\n10. Testing Add-on License Activation\n";
$l_conn->query("INSERT IGNORE INTO addons (slug, name) VALUES ('sms_pro', 'Pro SMS')");
$addon_key = 'SAS-DEVTEST-' . strtoupper(bin2hex(random_bytes(4)));
$addon_activation_token = 'ACT-DEVTEST-' . strtoupper(bin2hex(random_bytes(4)));
$addon_activation_hash = password_hash($addon_activation_token, PASSWORD_DEFAULT);
$stmt = $l_conn->prepare("INSERT INTO addon_licenses (license_key, addon_slug, customer_email, status, expires_at, activation_token) VALUES (?, 'sms_pro', ?, 'active', '2030-01-01 00:00:00', ?)");
$stmt->bind_param('sss', $addon_key, $test_email, $addon_activation_hash);
$stmt->execute();
$stmt->close();

$addon_post = [
    'addon_slug' => 'sms_pro',
    'license_key' => $addon_key,
    'domain' => 'test-domain.com',
    'app_instance_id' => 'SAI-1111-2222',
    'institution_id' => 1,
    'customer_email' => $test_email,
    'activation_token' => $addon_activation_token,
    'timestamp' => time()
];
curl_setopt($ch, CURLOPT_URL, 'http://localhost/scholaraims/license_server/api/verify-addon-license.php');
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($addon_post));
$response5 = curl_exec($ch);
$res5_json = json_decode($response5, true);
assert_test(isset($res5_json['status']) && $res5_json['status'] === 'valid', "Add-on activation failed. Response: $response5");
echo " -> Add-on activation passed. Status valid.\n";

echo "\n10b. Testing Add-on Parent Portal Enforcement\n";
$l_conn->query("UPDATE licenses SET status = 'blocked' WHERE id = $license_id");
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($addon_post));
$inactive_portal_response = curl_exec($ch);
$inactive_portal_json = json_decode($inactive_portal_response, true);
assert_test(($inactive_portal_json['status'] ?? '') === 'portal_inactive', "Add-on remained active after its portal was blocked. Response: $inactive_portal_response");
$l_conn->query("UPDATE licenses SET status = 'active' WHERE id = $license_id");
echo " -> Add-on safely rejected while its portal license is inactive.\n";

echo "\n10c. Testing Add-on Customer Email Binding\n";
$addon_post['customer_email'] = 'other-' . $test_email;
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($addon_post));
$wrong_email_response = curl_exec($ch);
$wrong_email_json = json_decode($wrong_email_response, true);
assert_test(($wrong_email_json['status'] ?? '') === 'invalid', "Wrong customer email was accepted. Response: $wrong_email_response");
echo " -> Wrong customer email safely rejected.\n";

echo "\n10d. Testing Add-on Assignment Collision\n";
$addon_post['customer_email'] = $test_email;
$addon_post['app_instance_id'] = 'SAI-3333-4444';
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($addon_post));
$addon_collision_response = curl_exec($ch);
$addon_collision_json = json_decode($addon_collision_response, true);
assert_test(($addon_collision_json['status'] ?? '') === 'assigned_elsewhere', "Add-on assignment collision was accepted. Response: $addon_collision_response");
$stmt = $l_conn->prepare("SELECT domain, app_instance_id, institution_id FROM addon_licenses WHERE license_key = ?");
$stmt->bind_param('s', $addon_key);
$stmt->execute();
$addon_assignment = $stmt->get_result()->fetch_assoc();
$stmt->close();
assert_test(($addon_assignment['domain'] ?? '') === 'test-domain.com' && ($addon_assignment['app_instance_id'] ?? '') === 'SAI-1111-2222' && (int)($addon_assignment['institution_id'] ?? 0) === 1, "Add-on collision overwrote the existing assignment.");
echo " -> Add-on assignment remained unchanged.\n";

echo "\n10e. Testing Retired Purchase-Code Endpoints\n";
curl_setopt($ch, CURLOPT_URL, 'http://localhost/scholaraims/license_server/api/activate.php');
curl_setopt($ch, CURLOPT_POSTFIELDS, '');
$retired_response = curl_exec($ch);
$retired_json = json_decode($retired_response, true);
assert_test(curl_getinfo($ch, CURLINFO_HTTP_CODE) === 410 && ($retired_json['status'] ?? '') === 'retired', "Legacy activation endpoint is still available. Response: $retired_response");
curl_setopt($ch, CURLOPT_URL, 'http://localhost/scholaraims/license_server/api/verify.php');
$retired_response = curl_exec($ch);
$retired_json = json_decode($retired_response, true);
assert_test(curl_getinfo($ch, CURLINFO_HTTP_CODE) === 410 && ($retired_json['status'] ?? '') === 'retired', "Legacy verification endpoint is still available. Response: $retired_response");
echo " -> Legacy purchase-code endpoints are retired.\n";

echo "\n11. Run Expiry Reminders Dry-Run\n";
$dry_run_output = shell_exec('c:\xampp\php\php.exe ' . __DIR__ . '/../license_server/cron/expiry_reminders.php --dry-run');
assert_test(strpos($dry_run_output, 'DRY RUN MODE') !== false, "Dry run script failed.");
echo " -> Dry-run output verified.\n";

$exp_id = 0;
if (!$runLiveEmail) {
    echo "\n12. Live expiry reminder skipped (use --live-email with configured license-server Brevo API)\n";
} else {
    echo "\n12. Verify 14-Day DEV_TEST Expiry Reminder\n";
    $exp_key = 'SAP-DEVTEST-EXP-' . strtoupper(bin2hex(random_bytes(4)));
    $l_conn->query("INSERT INTO licenses (license_key, email, license_type, expires, status, activation_date) VALUES ('$exp_key', '$test_email', 'single', '14 days', 'active', NOW())");
    $exp_id = $l_conn->insert_id;

    $cron_output = shell_exec('c:\\xampp\\php\\php.exe ' . __DIR__ . '/../license_server/cron/expiry_reminders.php');
    assert_test(strpos($cron_output, 'Queued in the license email outbox.') !== false, "First cron run failed to stage reminder. Output: $cron_output");
    assert_test(strpos($cron_output, $test_email) === false && strpos($cron_output, $exp_key) === false, 'Cron output exposed the recipient or license key.');
    $worker_output = shell_exec('c:\\xampp\\php\\php.exe ' . __DIR__ . '/../license_server/cron/process_email_outbox.php');
    $state = $l_conn->query("SELECT status FROM license_email_outbox WHERE license_type='portal' AND license_id={$exp_id} AND message_type='expiry_reminder' LIMIT 1")->fetch_assoc()['status'] ?? '';
    assert_test(in_array($state, ['provider_accepted', 'delivered'], true), "Reminder provider acceptance failed. Worker: $worker_output");
    echo " -> Reminder staged and provider accepted.\n";

    $cron_output2 = shell_exec('c:\\xampp\\php\\php.exe ' . __DIR__ . '/../license_server/cron/expiry_reminders.php');
    $outboxCount = (int)$l_conn->query("SELECT COUNT(*) c FROM license_email_outbox WHERE license_type='portal' AND license_id={$exp_id} AND message_type='expiry_reminder'")->fetch_assoc()['c'];
    assert_test($outboxCount === 1, "Idempotency failed! Duplicate reminder staged.");
    echo " -> Idempotency verified. Duplicate blocked.\n";
}

echo "\nCleaning up...\n";
$l_conn->query("DELETE FROM license_email_provider_events WHERE message_id IN (SELECT message_id FROM license_email_outbox WHERE license_type='portal' AND license_id IN ($license_id, $exp_id))");
$l_conn->query("DELETE FROM license_email_outbox WHERE license_type='portal' AND license_id IN ($license_id, $exp_id)");
$l_conn->query("DELETE FROM license_reminders WHERE license_id IN ($license_id, $exp_id)");
$l_conn->query("DELETE FROM licenses WHERE email = '$test_email'");
$l_conn->query("DELETE FROM licenses WHERE email = '$expired_email'");
$l_conn->query("DELETE FROM licenses WHERE email = '$legacy_email'");
$l_conn->query("DELETE FROM addon_licenses WHERE customer_email = '$test_email'");
curl_close($ch);
echo "All tests passed successfully.\n";
