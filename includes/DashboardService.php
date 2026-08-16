<?php
/**
 * ScholarAIMS - Executive Analytics & Dashboard Service
 * 
 * Aggregates multi-dimensional ERP data for the Executive Dashboard:
 * - Active students, monthly admissions, subject & teacher counts
 * - Daily RFID / Barcode gate attendance statistics & 7-day trend
 * - Academic workload (active quizzes, homework, online classes)
 * - Financial performance (monthly revenue & receivables)
 * - Live student activity pulse stream & campus health metrics
 */

require_once(__DIR__ . '/app_context.php');
require_once(__DIR__ . '/storage_helper.php');
require_once(__DIR__ . '/license_helper.php');

class DashboardService {

    /**
     * Fetch all executive dashboard KPI data, attendance charts, and activity feeds.
     */
    public static function getDashboardMetrics(
        mysqli $conn, 
        int $institution_id, 
        array $institution, 
        string $user_role, 
        int $user_tech_id
    ): array {
        $is_restricted_role = in_array(strtolower($user_role), ['teacher', 'staff', 'hod', 'coordinator']);
        $active_sess = intval($institution['active_session_id'] ?? -1);
        if ($active_sess <= 0) $active_sess = -1;

        // 1. Total Active Students
        $stu_sql = "SELECT COUNT(*) as total FROM students WHERE institution_id = ? AND status='active'";
        $stu_params = [$institution_id];
        $stu_types = "i";

        if ($active_sess != -1) {
            $stu_sql .= " AND session_id = ?";
            $stu_params[] = $active_sess;
            $stu_types .= "i";
        }
        if ($is_restricted_role && $user_tech_id > 0) {
            $stu_sql .= " AND technology_id = ?";
            $stu_params[] = $user_tech_id;
            $stu_types .= "i";
        }

        $stu_stmt = $conn->prepare($stu_sql);
        $stu_stmt->bind_param($stu_types, ...$stu_params);
        $stu_stmt->execute();
        $total_students = (int)($stu_stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $stu_stmt->close();

        // 1b. New Admissions This Month
        $new_adm_sql = "SELECT COUNT(*) as total FROM students WHERE institution_id = ? AND MONTH(enrollment_date) = MONTH(CURRENT_DATE()) AND YEAR(enrollment_date) = YEAR(CURRENT_DATE())";
        $new_adm_params = [$institution_id];
        $new_adm_types = "i";

        if ($active_sess != -1) {
            $new_adm_sql .= " AND session_id = ?";
            $new_adm_params[] = $active_sess;
            $new_adm_types .= "i";
        }

        $new_adm_stmt = $conn->prepare($new_adm_sql);
        $new_adm_stmt->bind_param($new_adm_types, ...$new_adm_params);
        $new_adm_stmt->execute();
        $new_admissions = (int)($new_adm_stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $new_adm_stmt->close();

        // 1c. Total Students for Plan Limit
        $plan_limit_stmt = $conn->prepare("SELECT COUNT(*) as total FROM students WHERE institution_id = ? AND status='active'");
        $plan_limit_stmt->bind_param("i", $institution_id);
        $plan_limit_stmt->execute();
        $total_students_plan = (int)($plan_limit_stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $plan_limit_stmt->close();

        // 1d. Total Active Subjects
        $sub_stmt = $conn->prepare("SELECT COUNT(*) as total FROM subjects WHERE institution_id = ?");
        $sub_stmt->bind_param("i", $institution_id);
        $sub_stmt->execute();
        $total_subjects = (int)($sub_stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $sub_stmt->close();

        // 1e. Total Staff / Teachers
        $tch_stmt = $conn->prepare("SELECT COUNT(*) as total FROM users WHERE institution_id = ? AND (role = 'teacher' OR role = 'staff')");
        $tch_stmt->bind_param("i", $institution_id);
        $tch_stmt->execute();
        $total_teachers = (int)($tch_stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $tch_stmt->close();

        // 2. Global Gate Attendance Today
        $today = date('Y-m-d');
        $att_sql = "SELECT 
            COUNT(*) as total_marked,
            SUM(CASE WHEN a.status='present' THEN 1 ELSE 0 END) as present,
            SUM(CASE WHEN a.status='absent' THEN 1 ELSE 0 END) as absent,
            SUM(CASE WHEN a.status='late' THEN 1 ELSE 0 END) as late
            FROM global_attendance a
            JOIN students s ON a.student_id = s.id
            WHERE s.institution_id = ? AND a.att_date = ?";
        $att_params = [$institution_id, $today];
        $att_types = "is";

        if ($active_sess != -1) {
            $att_sql .= " AND s.session_id = ?";
            $att_params[] = $active_sess;
            $att_types .= "i";
        }

        $att_stmt = $conn->prepare($att_sql);
        $att_stmt->bind_param($att_types, ...$att_params);
        $att_stmt->execute();
        $att_stats = $att_stmt->get_result()->fetch_assoc() ?: ['total_marked' => 0, 'present' => 0, 'absent' => 0, 'late' => 0];
        $att_stmt->close();

        // 3. Quizzes Stats
        $quiz_sql = "SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN NOW() BETWEEN start_time AND end_time THEN 1 ELSE 0 END) as active
            FROM quizzes 
            WHERE institution_id = ?";
        $quiz_params = [$institution_id];
        $quiz_types = "i";

        if ($is_restricted_role && $user_tech_id > 0) {
            $quiz_sql .= " AND technology_id = ?";
            $quiz_params[] = $user_tech_id;
            $quiz_types .= "i";
        }
        if ($active_sess != -1) {
            $quiz_sql .= " AND session_id = ?";
            $quiz_params[] = $active_sess;
            $quiz_types .= "i";
        }

        $quiz_stmt = $conn->prepare($quiz_sql);
        $quiz_stmt->bind_param($quiz_types, ...$quiz_params);
        $quiz_stmt->execute();
        $quiz_stats = $quiz_stmt->get_result()->fetch_assoc() ?: ['total' => 0, 'active' => 0];
        $quiz_stmt->close();

        // 4. Homework Stats
        $hw_sql = "SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN due_date >= CURDATE() THEN 1 ELSE 0 END) as active
            FROM homework 
            WHERE institution_id = ?";
        $hw_params = [$institution_id];
        $hw_types = "i";

        if ($is_restricted_role && $user_tech_id > 0) {
            $hw_sql .= " AND technology_id = ?";
            $hw_params[] = $user_tech_id;
            $hw_types .= "i";
        }
        if ($active_sess != -1) {
            $hw_sql .= " AND session_id = ?";
            $hw_params[] = $active_sess;
            $hw_types .= "i";
        }

        $hw_stmt = $conn->prepare($hw_sql);
        $hw_stmt->bind_param($hw_types, ...$hw_params);
        $hw_stmt->execute();
        $hw_stats = $hw_stmt->get_result()->fetch_assoc() ?: ['total' => 0, 'active' => 0];
        $hw_stmt->close();

        // 4b. Online Classes Today
        $oc_today_stmt = $conn->prepare("SELECT oc.*, s.subject_name, u.name as teacher_name FROM online_classes oc 
                         LEFT JOIN subjects s ON oc.subject_id = s.id 
                         LEFT JOIN users u ON oc.created_by = u.id
                         WHERE oc.institution_id = ? AND oc.class_date = CURDATE()
                         ORDER BY oc.start_time ASC");
        $oc_today_stmt->bind_param("i", $institution_id);
        $oc_today_stmt->execute();
        $oc_res = $oc_today_stmt->get_result();
        $online_classes_today_list = [];
        while ($row = $oc_res->fetch_assoc()) $online_classes_today_list[] = $row;
        $online_classes_today = count($online_classes_today_list);
        $oc_today_stmt->close();

        // 5. Recent Announcements
        $announcements = [];
        $role_clean = strtolower($user_role);
        if (in_array($role_clean, ['owner', 'admin', 'institution_admin'])) {
            $ann_stmt = $conn->prepare("SELECT * FROM announcements WHERE institution_id = ? ORDER BY created_at DESC LIMIT 3");
            $ann_stmt->bind_param("i", $institution_id);
        } else {
            $ann_stmt = $conn->prepare("SELECT * FROM announcements WHERE institution_id = ? AND (audience = 'teachers' OR audience = 'all') ORDER BY created_at DESC LIMIT 3");
            $ann_stmt->bind_param("i", $institution_id);
        }
        $ann_stmt->execute();
        $res = $ann_stmt->get_result();
        while ($row = $res->fetch_assoc()) $announcements[] = $row;
        $ann_stmt->close();

        // 6. Financial Health
        $rev_stmt = $conn->prepare("SELECT SUM(amount) as total FROM fee_payments WHERE institution_id = ? AND MONTH(payment_date) = MONTH(CURRENT_DATE()) AND YEAR(payment_date) = YEAR(CURRENT_DATE())");
        $rev_stmt->bind_param("i", $institution_id);
        $rev_stmt->execute();
        $monthly_revenue = (float)($rev_stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $rev_stmt->close();

        $due_stmt = $conn->prepare("SELECT SUM(total_amount - paid_amount) as total FROM fee_invoices WHERE institution_id = ? AND status != 'paid'");
        $due_stmt->bind_param("i", $institution_id);
        $due_stmt->execute();
        $pending_dues = (float)($due_stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $due_stmt->close();

        // 7. Messaging Health
        $msg_stmt = $conn->prepare("SELECT 
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
            SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed,
            SUM(CASE WHEN status = 'sent' AND DATE(processed_at) = CURDATE() THEN 1 ELSE 0 END) as sent,
            MAX(processed_at) as last_processed
            FROM sms_queue WHERE institution_id = ?");
        $msg_stmt->bind_param("i", $institution_id);
        $msg_stmt->execute();
        $msg_health = $msg_stmt->get_result()->fetch_assoc() ?: ['pending' => 0, 'failed' => 0, 'sent' => 0, 'last_processed' => null];
        $msg_stmt->close();

        // 8. Frequent Absentees
        $abs_stmt = $conn->prepare("SELECT s.name, COUNT(*) as absent_count 
            FROM global_attendance a 
            JOIN students s ON a.student_id = s.id 
            WHERE a.institution_id = ? AND a.status = 'absent' AND a.att_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) 
            AND (? = -1 OR s.session_id = ?)
            " . ($is_restricted_role && $user_tech_id > 0 ? " AND s.technology_id = $user_tech_id" : "") . "
            GROUP BY a.student_id 
            ORDER BY absent_count DESC LIMIT 5");
        $abs_stmt->bind_param("iii", $institution_id, $active_sess, $active_sess);
        $abs_stmt->execute();
        $frequent_absentees = $abs_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $abs_stmt->close();

        // 9. Activity Pulse
        $pulse_query = "(SELECT 'attendance' as type, CONCAT(s.name, ' (', s.class_name, COALESCE(CONCAT(' - ', t.name), ''), ')') as title, CONCAT('scanned in [', COALESCE(a.status, 'Gate'), ']') as action, CONCAT(a.att_date, ' ', a.checkin_time) as ts 
            FROM global_attendance a 
            JOIN students s ON a.student_id = s.id 
            LEFT JOIN technologies t ON s.technology_id = t.id
            WHERE a.institution_id = ? AND a.checkin_time IS NOT NULL AND (? = -1 OR s.session_id = ?)
            " . ($is_restricted_role && $user_tech_id > 0 ? " AND s.technology_id = $user_tech_id" : "") . ")
            UNION ALL
            (SELECT 'attendance' as type, CONCAT(s.name, ' (', s.class_name, COALESCE(CONCAT(' - ', t.name), ''), ')') as title, CONCAT('marked [', a.status, '] for subject') as action, CONCAT(a.date, ' ', a.check_in_time) as ts 
            FROM attendance a 
            JOIN students s ON a.student_id = s.id 
            LEFT JOIN technologies t ON s.technology_id = t.id
            WHERE a.institution_id = ? AND a.check_in_time IS NOT NULL AND (? = -1 OR s.session_id = ?)
            " . ($is_restricted_role && $user_tech_id > 0 ? " AND s.technology_id = $user_tech_id" : "") . ")
            UNION ALL
            (SELECT 'quiz' as type, CONCAT(s.name, ' (', s.class_name, COALESCE(CONCAT(' - ', t.name), ''), ')') as title, CONCAT('submitted quiz: ', q.title) as action, qa.end_time as ts 
            FROM quiz_attempts qa 
            JOIN students s ON qa.student_id = s.id 
            LEFT JOIN technologies t ON s.technology_id = t.id
            JOIN quizzes q ON qa.quiz_id = q.id 
            WHERE qa.status = 'completed' AND q.institution_id = ? AND (? = -1 OR s.session_id = ?)
            " . ($is_restricted_role && $user_tech_id > 0 ? " AND s.technology_id = $user_tech_id" : "") . ")
            UNION ALL
            (SELECT 'fee' as type, CONCAT(s.name, ' (', s.class_name, COALESCE(CONCAT(' - ', t.name), ''), ')') as title, CONCAT('paid ', FORMAT(fp.amount, 0), ' fee') as action, fp.payment_date as ts 
            FROM fee_payments fp 
            JOIN students s ON fp.student_id = s.id 
            LEFT JOIN technologies t ON s.technology_id = t.id
            WHERE fp.institution_id = ? AND (? = -1 OR s.session_id = ?)
            " . ($is_restricted_role && $user_tech_id > 0 ? " AND s.technology_id = $user_tech_id" : "") . ")
            UNION ALL
            (SELECT 'homework' as type, CONCAT(s.name, ' (', s.class_name, COALESCE(CONCAT(' - ', t.name), ''), ')') as title, CONCAT('submitted homework: ', h.title) as action, hs.submitted_at as ts 
            FROM homework_submissions hs 
            JOIN students s ON hs.student_id = s.id 
            LEFT JOIN technologies t ON s.technology_id = t.id
            JOIN homework h ON hs.homework_id = h.id 
            WHERE h.institution_id = ? AND (? = -1 OR s.session_id = ?)
            " . ($is_restricted_role && $user_tech_id > 0 ? " AND s.technology_id = $user_tech_id" : "") . ")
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

        // 10. Last 7 Days Attendance Trend
        $chart_dates = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-$i days"));
            $chart_dates[$d] = 0;
        }

        $chart_sql = "SELECT 
            a.att_date as date, 
            COUNT(DISTINCT a.student_id) as present_count
            FROM global_attendance a 
            JOIN students s ON a.student_id = s.id 
            WHERE s.institution_id = ?
            AND a.att_date >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
            AND a.status = 'present'";
        $chart_params = [$institution_id];
        $chart_types = "i";

        if ($active_sess != -1) {
            $chart_sql .= " AND s.session_id = ?";
            $chart_params[] = $active_sess;
            $chart_types .= "i";
        }
        $chart_sql .= " GROUP BY a.att_date";

        $chart_stmt = $conn->prepare($chart_sql);
        $chart_stmt->bind_param($chart_types, ...$chart_params);
        if ($chart_stmt->execute()) {
            $c_res = $chart_stmt->get_result();
            while ($row = $c_res->fetch_assoc()) {
                $chart_dates[$row['date']] = (int)$row['present_count'];
            }
        }
        $chart_stmt->close();

        $chart_labels = array_map(fn($d) => date('D', strtotime($d)), array_keys($chart_dates));
        $chart_values = array_values($chart_dates);

        // 11. License & Storage Limits
        $license_data     = LicenseHelper::getLicenseData();
        $license_username = $license_data['envato_username'] ?? 'Verified System';
        $license_time     = isset($license_data['timestamp']) ? date('M d, H:i', $license_data['timestamp']) : 'N/A';

        $current_plan_slug  = 'unlimited';
        $current_plan_limit = 999999;
        $plan_stmt = $conn->prepare("SELECT student_limit FROM plans WHERE slug = ?");
        if ($plan_stmt) {
            $plan_stmt->bind_param("s", $current_plan_slug);
            $plan_stmt->execute();
            $p_res = $plan_stmt->get_result();
            if ($p_row = $p_res->fetch_assoc()) { $current_plan_limit = (int)$p_row['student_limit']; }
            $plan_stmt->close();
        }
        $plan_usage_percent = ($current_plan_limit > 0) ? min(($total_students_plan / $current_plan_limit) * 100, 100) : 0;

        $storage_used    = getInstitutionStorageUsage($conn, $institution_id);
        $storage_limit   = getStorageLimit($current_plan_slug);
        $storage_percent = ($storage_limit > 0) ? min(($storage_used / $storage_limit) * 100, 100) : 0;

        return [
            'total_students'            => $total_students,
            'new_admissions'            => $new_admissions,
            'total_students_plan'       => $total_students_plan,
            'total_subjects'            => $total_subjects,
            'total_teachers'            => $total_teachers,
            'att_stats'                 => $att_stats,
            'quiz_stats'                => $quiz_stats,
            'hw_stats'                  => $hw_stats,
            'online_classes_today_list' => $online_classes_today_list,
            'online_classes_today'      => $online_classes_today,
            'announcements'             => $announcements,
            'monthly_revenue'           => $monthly_revenue,
            'pending_dues'              => $pending_dues,
            'msg_health'                => $msg_health,
            'frequent_absentees'        => $frequent_absentees,
            'activity_pulse'            => $activity_pulse,
            'chart_labels'              => $chart_labels,
            'chart_values'              => $chart_values,
            'license_username'          => $license_username,
            'license_time'              => $license_time,
            'current_plan_limit'        => $current_plan_limit,
            'plan_usage_percent'        => $plan_usage_percent,
            'storage_used'              => $storage_used,
            'storage_limit'             => $storage_limit,
            'storage_percent'           => $storage_percent
        ];
    }
}
