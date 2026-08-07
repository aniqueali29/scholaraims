<?php
require_once('../../includes/session_config.php');
include('../../connection/db_config.php');
require_once('../../includes/app_context.php');

header('Content-Type: application/json');

// 1. Consistent Auth Check
if (!isset($_SESSION['user_id'])) {
    die(json_encode(['success' => false, 'message' => 'Unauthorized']));
}

// 2. Institution Approval & ID Sourcing (Fix #15, #17)
$check_inst = checkInstitutionApproval($conn);
if (!$check_inst['approved']) {
    die(json_encode(['success' => false, 'message' => $check_inst['message']]));
}
$institution = $check_inst['institution'];
$institution_id = intval($institution['id']);
$active_sess = intval($institution['active_session_id'] ?? -1);
if ($active_sess <= 0) $active_sess = -1;
$role = $_SESSION['role'] ?? 'staff';

// 3. RBAC (Fix #16)
$is_admin = in_array($role, ['owner', 'admin', 'institution_admin']);

$response = ['success' => true];

// 4. Messaging Health (Restricted to Admins)
if ($is_admin) {
    $msg_stmt = $conn->prepare("SELECT 
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed,
        SUM(CASE WHEN status = 'sent' AND DATE(processed_at) = CURDATE() THEN 1 ELSE 0 END) as sent,
        MAX(processed_at) as last_processed
        FROM sms_queue WHERE institution_id = ?");
    $msg_stmt->bind_param("i", $institution_id);
    $msg_stmt->execute();
    $msg_health = $msg_stmt->get_result()->fetch_assoc();
    $msg_stmt->close();

    $worker_active = false;
    if (!empty($msg_health['last_processed'])) {
        $lp_ts = strtotime($msg_health['last_processed']);
        if ($lp_ts !== false && (time() - $lp_ts < 300)) $worker_active = true;
    }

    $response['messaging'] = [
        'pending' => intval($msg_health['pending'] ?? 0),
        'failed' => intval($msg_health['failed'] ?? 0),
        'sent' => intval($msg_health['sent'] ?? 0),
        'worker_active' => $worker_active
    ];
}

// 5. Activity Pulse (Secure Prepared Queries - Fix #14)
$pulse_query = "
    (SELECT 'attendance' as type, CONCAT(s.name, ' (', s.class_name, COALESCE(CONCAT(' - ', t.name), ''), ')') as title, CONCAT('scanned in [', COALESCE(a.status, 'Gate'), ']') as action, CONCAT(a.att_date, ' ', a.checkin_time) as ts 
    FROM global_attendance a JOIN students s ON a.student_id = s.id LEFT JOIN technologies t ON s.technology_id = t.id
    WHERE a.institution_id = ? AND a.checkin_time IS NOT NULL AND (? = -1 OR s.session_id = ?))
    UNION ALL
    (SELECT 'attendance' as type, CONCAT(s.name, ' (', s.class_name, COALESCE(CONCAT(' - ', t.name), ''), ')') as title, CONCAT('marked [', a.status, '] for subject') as action, CONCAT(a.date, ' ', a.check_in_time) as ts 
    FROM attendance a JOIN students s ON a.student_id = s.id LEFT JOIN technologies t ON s.technology_id = t.id
    WHERE a.institution_id = ? AND a.check_in_time IS NOT NULL AND (? = -1 OR s.session_id = ?))
    UNION ALL
    (SELECT 'quiz' as type, CONCAT(s.name, ' (', s.class_name, COALESCE(CONCAT(' - ', t.name), ''), ')') as title, CONCAT('submitted quiz: ', q.title) as action, qa.end_time as ts 
    FROM quiz_attempts qa JOIN students s ON qa.student_id = s.id LEFT JOIN technologies t ON s.technology_id = t.id JOIN quizzes q ON qa.quiz_id = q.id 
    WHERE qa.status = 'completed' AND q.institution_id = ? AND (? = -1 OR s.session_id = ?))
    UNION ALL
    (SELECT 'fee' as type, CONCAT(s.name, ' (', s.class_name, COALESCE(CONCAT(' - ', t.name), ''), ')') as title, CONCAT('paid ', FORMAT(fp.amount, 0), ' fee') as action, fp.payment_date as ts 
    FROM fee_payments fp JOIN students s ON fp.student_id = s.id LEFT JOIN technologies t ON s.technology_id = t.id
    WHERE fp.institution_id = ? AND (? = -1 OR s.session_id = ?))
    UNION ALL
    (SELECT 'homework' as type, CONCAT(s.name, ' (', s.class_name, COALESCE(CONCAT(' - ', t.name), ''), ')') as title, CONCAT('submitted homework: ', h.title) as action, hs.submitted_at as ts 
    FROM homework_submissions hs JOIN students s ON hs.student_id = s.id LEFT JOIN technologies t ON s.technology_id = t.id JOIN homework h ON hs.homework_id = h.id 
    WHERE h.institution_id = ? AND (? = -1 OR s.session_id = ?))
    ORDER BY ts DESC LIMIT 10";

$pulse_stmt = $conn->prepare($pulse_query);
$pulse_stmt->bind_param("iiiiiiiiiiiiiii", 
    $institution_id, $active_sess, $active_sess,
    $institution_id, $active_sess, $active_sess,
    $institution_id, $active_sess, $active_sess,
    $institution_id, $active_sess, $active_sess,
    $institution_id, $active_sess, $active_sess
);
$pulse_stmt->execute();
$activity_pulse = $pulse_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$pulse_stmt->close();

foreach ($activity_pulse as &$p) {
    if ($p['ts']) {
        $ts = strtotime($p['ts']);
        $diff = time() - $ts;
        if ($diff < 60) $p['time_ago'] = 'Just now';
        elseif ($diff < 3600) $p['time_ago'] = round($diff/60) . 'm ago';
        elseif ($diff < 86400) $p['time_ago'] = round($diff/3600) . 'h ago';
        else $p['time_ago'] = date('M d', $ts);
    } else {
        $p['time_ago'] = 'N/A';
    }
}
$response['pulse'] = $activity_pulse;

// 6. Attendance & Students
$att_stmt = $conn->prepare("SELECT COUNT(*) as total_marked, SUM(CASE WHEN a.status='present' THEN 1 ELSE 0 END) as present, SUM(CASE WHEN a.status='absent' THEN 1 ELSE 0 END) as absent, SUM(CASE WHEN a.status='late' THEN 1 ELSE 0 END) as late
    FROM global_attendance a JOIN students s ON a.student_id = s.id WHERE s.institution_id = ? AND a.att_date = CURDATE() AND (? = -1 OR s.session_id = ?)");
$att_stmt->bind_param("iii", $institution_id, $active_sess, $active_sess);
$att_stmt->execute();
$att_stats = $att_stmt->get_result()->fetch_assoc();
$att_stmt->close();

$stu_stmt = $conn->prepare("SELECT COUNT(*) as total FROM students WHERE institution_id = ? AND status='active' AND (? = -1 OR session_id = ?)");
$stu_stmt->bind_param("iii", $institution_id, $active_sess, $active_sess);
$stu_stmt->execute();
$total_students = $stu_stmt->get_result()->fetch_assoc()['total'];
$stu_stmt->close();

$response['attendance'] = [
    'total' => intval($att_stats['total_marked'] ?? 0),
    'present' => intval($att_stats['present'] ?? 0),
    'absent' => intval($att_stats['absent'] ?? 0),
    'late' => intval($att_stats['late'] ?? 0)
];
$response['students'] = ['total' => intval($total_students ?? 0)];

// 7. Revenue (Restricted to Admins)
if ($is_admin) {
    $rev_stmt = $conn->prepare("SELECT SUM(amount) as total FROM fee_payments WHERE institution_id = ? AND MONTH(payment_date) = MONTH(CURRENT_DATE()) AND YEAR(payment_date) = YEAR(CURRENT_DATE())");
    $rev_stmt->bind_param("i", $institution_id);
    $rev_stmt->execute();
    $monthly_revenue = $rev_stmt->get_result()->fetch_assoc()['total'] ?? 0;
    $rev_stmt->close();
    
    // Formatting for UI consistency (Fix #42)
    $response['revenue'] = [
        'monthly' => floatval($monthly_revenue ?? 0),
        'monthly_formatted' => number_format(floatval($monthly_revenue ?? 0), 2),
        'INST_CURRENCY_SYMBOL' => INST_CURRENCY_SYMBOL
    ];
}

echo json_encode($response);