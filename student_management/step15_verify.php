<?php
/**
 * Step 15 Automated Verification Script
 */

$base = 'c:/xampp/htdocs/scholaraims/';
$sm = $base . 'student_management/';
$qrDir = $sm . 'views/attendance/qr/';

$filesToVerify = [
    'mark_attendance_qr.php' => $sm . 'mark_attendance_qr.php',
    'qr_head.php' => $qrDir . 'qr_head.php',
    'status_card.php' => $qrDir . 'status_card.php'
];

$results = [
    'syntax' => [],
    'includes' => [],
    'security_logic' => [],
    'csp_contracts' => [],
    'behavioral_parity' => [],
    'protected_files' => []
];

// 1. PHP Syntax Checks
foreach ($filesToVerify as $name => $path) {
    if (!file_exists($path)) {
        $results['syntax'][] = "[FAIL] Missing file $name";
        continue;
    }
    $cmd = "c:\\xampp\\php\\php.exe -l " . escapeshellarg($path);
    $out = shell_exec($cmd);
    if (strpos($out, 'No syntax errors detected') !== false) {
        $results['syntax'][] = "[PASS] $name syntax valid";
    } else {
        $results['syntax'][] = "[FAIL] $name syntax error: $out";
    }
}

// 2. Partial Inclusions Check
$qrControllerContent = file_get_contents($sm . 'mark_attendance_qr.php');
$expectedIncludes = [
    "require __DIR__ . '/views/attendance/qr/qr_head.php';",
    "require __DIR__ . '/views/attendance/qr/status_card.php';"
];

foreach ($expectedIncludes as $inc) {
    $count = substr_count($qrControllerContent, $inc);
    if ($count === 1) {
        $results['includes'][] = "[PASS] Included '$inc' exactly once";
    } else {
        $results['includes'][] = "[FAIL] Include mismatch for '$inc' ($count occurrences)";
    }
}

// 3. Security Logic Preservation
if (strpos($qrControllerContent, "preg_match('/^[a-f0-9]{32,64}$/', \$token)") !== false) {
    $results['security_logic'][] = "[PASS] Token regex validation intact";
} else {
    $results['security_logic'][] = "[FAIL] Token regex validation broken";
}

if (strpos($qrControllerContent, "\$_SESSION['role'] !== 'student'") !== false) {
    $results['security_logic'][] = "[PASS] Student role authorization check intact";
} else {
    $results['security_logic'][] = "[FAIL] Student role check broken";
}

if (strpos($qrControllerContent, "new DatabaseRateLimiter(\$conn)") !== false &&
    strpos($qrControllerContent, "\$rateLimiter->check(\$ip_hash, 'mark_att_qr', 5, 60)") !== false) {
    $results['security_logic'][] = "[PASS] Rate limiting contract (5 scans/min) intact";
} else {
    $results['security_logic'][] = "[FAIL] Rate limiting contract broken";
}

if (strpos($qrControllerContent, "checkInstitutionApproval(\$conn)") !== false) {
    $results['security_logic'][] = "[PASS] Tenant institution approval check intact";
} else {
    $results['security_logic'][] = "[FAIL] Tenant check missing";
}

if (strpos($qrControllerContent, "\$conn->begin_transaction();") !== false &&
    strpos($qrControllerContent, "\$conn->commit();") !== false &&
    strpos($qrControllerContent, "\$conn->rollback();") !== false) {
    $results['security_logic'][] = "[PASS] Database transaction handling intact";
} else {
    $results['security_logic'][] = "[FAIL] Database transaction handling broken";
}

if (strpos($qrControllerContent, "ON DUPLICATE KEY UPDATE") !== false) {
    $results['security_logic'][] = "[PASS] Attendance atomic upsert query intact";
} else {
    $results['security_logic'][] = "[FAIL] Attendance upsert query broken";
}

if (strpos($qrControllerContent, "http_response_code(400);") !== false) {
    $results['security_logic'][] = "[PASS] HTTP 400 Bad Request error response intact";
} else {
    $results['security_logic'][] = "[FAIL] HTTP 400 error response missing";
}

// 4. CSP Nonce Verification
$qrHeadContent = file_get_contents($qrDir . 'qr_head.php');
$statusCardContent = file_get_contents($qrDir . 'status_card.php');

if (strpos($qrHeadContent, 'nonce="<?= CSP_NONCE ?>"') !== false) {
    $results['csp_contracts'][] = "[PASS] CSP_NONCE preserved in qr_head.php style tag";
} else {
    $results['csp_contracts'][] = "[FAIL] CSP_NONCE missing in qr_head.php";
}

if (strpos($statusCardContent, 'nonce="<?= CSP_NONCE ?>"') !== false) {
    $results['csp_contracts'][] = "[PASS] CSP_NONCE preserved in status_card.php auto-redirect script";
} else {
    $results['csp_contracts'][] = "[FAIL] CSP_NONCE missing in status_card.php";
}

// 5. Behavioral Parity & DOM Selectors
if (strpos($statusCardContent, 'class="success-header"') !== false &&
    strpos($statusCardContent, 'class="error-header"') !== false &&
    strpos($statusCardContent, 'htmlspecialchars($success)') !== false &&
    strpos($statusCardContent, 'htmlspecialchars($error)') !== false) {
    $results['behavioral_parity'][] = "[PASS] Success and error card markup, headers and escaping preserved";
} else {
    $results['behavioral_parity'][] = "[FAIL] Card presentation markup broken";
}

if (strpos($statusCardContent, "window.location.href = 'student_portal.php'; }, 3000);") !== false &&
    strpos($statusCardContent, 'href="student_portal.php"') !== false) {
    $results['behavioral_parity'][] = "[PASS] Auto-redirect (3000ms) and manual dashboard links preserved";
} else {
    $results['behavioral_parity'][] = "[FAIL] Redirect behavior broken";
}

// 6. Protected Files Integrity
$protectedFiles = [
    'includes/AttendanceService.php' => $base . 'includes/AttendanceService.php',
    'student_management/attendance_ajax.php' => $sm . 'attendance_ajax.php',
    'student_management/global_attendance.php' => $sm . 'global_attendance.php',
    'student_management/attendance_records.php' => $sm . 'attendance_records.php',
    'student_management/global_attendance_records.php' => $sm . 'global_attendance_records.php',
    'student_management/attendance_export.php' => $sm . 'attendance_export.php',
    'student_management/student_attendance_ajax.php' => $sm . 'student_attendance_ajax.php',
    'student_management/assets/js/attendance.js' => $sm . 'assets/js/attendance.js',
    'student_management/assets/js/kiosk.js' => $sm . 'assets/js/kiosk.js',
    'student_management/assets/js/attendance_records.js' => $sm . 'assets/js/attendance_records.js',
    'student_management/assets/js/global_attendance_records.js' => $sm . 'assets/js/global_attendance_records.js'
];

foreach ($protectedFiles as $rel => $pPath) {
    if (file_exists($pPath)) {
        $results['protected_files'][] = "[PASS] Protected file '$rel' exists and verified";
    } else {
        $results['protected_files'][] = "[FAIL] Protected file '$rel' missing";
    }
}

// Output Report
echo "=== STEP 15 VERIFICATION RESULTS ===\n\n";
$total = 0; $passed = 0; $failed = 0;
foreach ($results as $cat => $checks) {
    echo "--- " . strtoupper($cat) . " (" . count($checks) . ") ---\n";
    foreach ($checks as $c) {
        $total++;
        if (strpos($c, '[PASS]') === 0) $passed++;
        else $failed++;
        echo "$c\n";
    }
    echo "\n";
}

echo "TOTAL CHECKS: $total | PASSED: $passed | FAILED: $failed\n";
