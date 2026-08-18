<?php
/**
 * DashboardService - Main Dashboard & Real-Time Analytics Service Layer
 * ScholarAIMS ERP Architectural Modularization
 */

if (!defined('SCHOLARAIMS_ROOT')) {
    define('SCHOLARAIMS_ROOT', dirname(__DIR__));
}

class DashboardService {
    private mysqli $conn;

    public function __construct(mysqli $conn) {
        $this->conn = $conn;
    }

    /**
     * Fetch real-time live dashboard updates (Messaging health, pulse timeline, attendance stats, student count, monthly revenue)
     */
    public static function getLiveDashboardUpdates(mysqli $conn, int $institution_id, int $active_sess, bool $is_admin): array {
        $response = ['success' => true];

        // 1. Messaging Health (Restricted to Admins)
        if ($is_admin) {
            $msg_stmt = $conn->prepare("SELECT 
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed,
                SUM(CASE WHEN status = 'sent' AND DATE(processed_at) = CURDATE() THEN 1 ELSE 0 END) as sent,
                MAX(processed_at) as last_processed
                FROM sms_queue WHERE institution_id = ?");
            if ($msg_stmt) {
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
                    'failed'  => intval($msg_health['failed'] ?? 0),
                    'sent'    => intval($msg_health['sent'] ?? 0),
                    'worker_active' => $worker_active
                ];
            }
        }

        // 2. Activity Pulse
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
        if ($pulse_stmt) {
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
        } else {
            $response['pulse'] = [];
        }

        // 3. Attendance & Students Count
        $att_stmt = $conn->prepare("SELECT COUNT(*) as total_marked, SUM(CASE WHEN a.status='present' THEN 1 ELSE 0 END) as present, SUM(CASE WHEN a.status='absent' THEN 1 ELSE 0 END) as absent, SUM(CASE WHEN a.status='late' THEN 1 ELSE 0 END) as late
            FROM global_attendance a JOIN students s ON a.student_id = s.id WHERE s.institution_id = ? AND a.att_date = CURDATE() AND (? = -1 OR s.session_id = ?)");
        if ($att_stmt) {
            $att_stmt->bind_param("iii", $institution_id, $active_sess, $active_sess);
            $att_stmt->execute();
            $att_stats = $att_stmt->get_result()->fetch_assoc();
            $att_stmt->close();
        } else {
            $att_stats = [];
        }

        $stu_stmt = $conn->prepare("SELECT COUNT(*) as total FROM students WHERE institution_id = ? AND status='active' AND (? = -1 OR session_id = ?)");
        if ($stu_stmt) {
            $stu_stmt->bind_param("iii", $institution_id, $active_sess, $active_sess);
            $stu_stmt->execute();
            $total_students = $stu_stmt->get_result()->fetch_assoc()['total'] ?? 0;
            $stu_stmt->close();
        } else {
            $total_students = 0;
        }

        $response['attendance'] = [
            'total'   => intval($att_stats['total_marked'] ?? 0),
            'present' => intval($att_stats['present'] ?? 0),
            'absent'  => intval($att_stats['absent'] ?? 0),
            'late'    => intval($att_stats['late'] ?? 0)
        ];
        $response['students'] = ['total' => intval($total_students ?? 0)];

        // 4. Revenue (Restricted to Admins)
        if ($is_admin) {
            $rev_stmt = $conn->prepare("SELECT SUM(amount) as total FROM fee_payments WHERE institution_id = ? AND MONTH(payment_date) = MONTH(CURRENT_DATE()) AND YEAR(payment_date) = YEAR(CURRENT_DATE())");
            if ($rev_stmt) {
                $rev_stmt->bind_param("i", $institution_id);
                $rev_stmt->execute();
                $monthly_revenue = $rev_stmt->get_result()->fetch_assoc()['total'] ?? 0;
                $rev_stmt->close();

                $currencySymbol = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : '$';
                $response['revenue'] = [
                    'monthly' => floatval($monthly_revenue ?? 0),
                    'monthly_formatted' => number_format(floatval($monthly_revenue ?? 0), 2),
                    'INST_CURRENCY_SYMBOL' => $currencySymbol
                ];
            }
        }

        return $response;
    }

    /**
     * Resolve app shell context, profile avatar URL, and global SMS settings for index.php SPA wrapper
     */
    public static function getAppShellData(mysqli $conn, array $session, array $institution): array {
        $uid = (int)($session['user_id'] ?? 0);
        $u_email = $session['email'] ?? '';
        $userData = null;

        if ($uid > 0) {
            $u_stmt = $conn->prepare("SELECT u.name, u.role, u.email, u.profile_photo,
                                       COALESCE(
                                         NULLIF((SELECT GROUP_CONCAT(DISTINCT t2.name SEPARATOR ', ') FROM user_technologies ut JOIN technologies t2 ON ut.technology_id = t2.id WHERE ut.user_id = u.id), ''),
                                         t.name
                                       ) as tech_name 
                                       FROM users u 
                                       LEFT JOIN technologies t ON u.technology_id = t.id 
                                       WHERE u.id = ?");
            if ($u_stmt) {
                $u_stmt->bind_param("i", $uid);
                $u_stmt->execute();
                $userData = $u_stmt->get_result()->fetch_assoc();
                $u_stmt->close();

                if ($userData && !empty($userData['email'])) {
                    $u_email = $userData['email'];
                    $_SESSION['email'] = $u_email;
                }
            }
        }

        $profilePic = '';

        // 1. Staff/profile photo
        if (!empty($userData['profile_photo'])) {
            $staffPhoto = basename((string)$userData['profile_photo']);
            $isPlaceholderPhoto = in_array(strtolower($staffPhoto), ['staff', 'default', 'avatar', 'user', 'none'], true);
            $staffPhotoPath = __DIR__ . '/../uploads/' . $staffPhoto;
            if (!$isPlaceholderPhoto && is_file($staffPhotoPath)) {
                $profilePic = 'api/view_attachment.php?file=' . rawurlencode($staffPhoto) . '&v=' . rawurlencode((string)filemtime($staffPhotoPath));
            }
        }

        // 2. Personal hashed avatar
        if (empty($profilePic) && $u_email) {
            $email_hash = md5($u_email);
            $upload_dir_abs = __DIR__ . '/../uploads/avatars/';
            $exts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
            foreach ($exts as $ext) {
                if (file_exists($upload_dir_abs . $email_hash . '.' . $ext)) {
                    $profilePic = 'api/view_avatar.php?user_id=' . $uid . '&v=' . rawurlencode((string)filemtime($upload_dir_abs . $email_hash . '.' . $ext));
                    break;
                }
            }
        }

        // 3. Institution small logo
        if (empty($profilePic) && !empty($institution['logo_small_path'])) {
            $candidateSmall = __DIR__ . '/../' . ltrim($institution['logo_small_path'], '/\\');
            if (file_exists($candidateSmall)) {
                $profilePic = '../' . ltrim($institution['logo_small_path'], '/\\');
            }
        }

        // 4. Institution main logo
        if (empty($profilePic) && !empty($institution['logo_path'])) {
            $candidateLogo = __DIR__ . '/../' . ltrim($institution['logo_path'], '/\\');
            if (file_exists($candidateLogo)) {
                $profilePic = '../' . ltrim($institution['logo_path'], '/\\');
            }
        }

        // 5. Institution favicon
        if (empty($profilePic) && !empty($institution['favicon_path'])) {
            $favCandidate = __DIR__ . '/../' . ltrim($institution['favicon_path'], '/\\');
            if (file_exists($favCandidate)) {
                $profilePic = '../' . ltrim($institution['favicon_path'], '/\\');
            }
        }

        // 6. Default fallback
        if (empty($profilePic)) {
            $defaultSmallLogo = __DIR__ . '/../student_management/assets/img/scholaraims_favicon.png';
            if (file_exists($defaultSmallLogo)) {
                $profilePic = 'assets/img/scholaraims_favicon.png';
            } else {
                $profilePic = '../includes/favicon_icon.php';
            }
        }

        $_SESSION['profile_pic'] = $profilePic;
        $profilePicView = $profilePic . (strpos($profilePic, '?') !== false ? '&' : '?') . 'v=' . (defined('SA_BUILD') ? SA_BUILD : time());

        // Global attendance settings
        $auto_send_sms = 0;
        $inst_id = (int)($institution['id'] ?? 0);
        if ($inst_id > 0) {
            $stmt = $conn->prepare("SELECT auto_send_sms, sms_batch_size, sms_batch_delay FROM global_attendance_settings WHERE institution_id = ?");
            if ($stmt) {
                $stmt->bind_param("i", $inst_id);
                $stmt->execute();
                $gas_settings = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                $auto_send_sms = $gas_settings['auto_send_sms'] ?? 0;
            }
        }

        return [
            'userData'        => $userData,
            'u_email'         => $u_email,
            'profilePic'      => $profilePic,
            'profilePicView'  => $profilePicView,
            'auto_send_sms'   => $auto_send_sms
        ];
    }

    /**
     * Aggregate and compute complete executive admin dashboard metrics dataset
     */
    public static function getDashboardMetrics(mysqli $conn, int $institution_id, array $institution, string $user_role, int $user_tech_id): array {
        $active_sess = (int)($institution['active_session_id'] ?? -1);
        $is_admin = in_array(strtolower($user_role), ['admin', 'super_admin', 'super admin', 'principal', 'headmaster', 'director'], true);

        // 1. Total Students & New Admissions
        $stu_stmt = $conn->prepare("
            SELECT 
                COUNT(*) as total_students,
                SUM(CASE WHEN created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01') THEN 1 ELSE 0 END) as new_admissions
            FROM students 
            WHERE institution_id = ? AND (? = -1 OR session_id = ?)
        ");
        $total_students = 0;
        $new_admissions = 0;
        if ($stu_stmt) {
            $stu_stmt->bind_param("iii", $institution_id, $active_sess, $active_sess);
            $stu_stmt->execute();
            $s_res = $stu_stmt->get_result()->fetch_assoc();
            $stu_stmt->close();
            if ($s_res) {
                $total_students = (int)$s_res['total_students'];
                $new_admissions = (int)($s_res['new_admissions'] ?? 0);
            }
        }

        // 2. Attendance Stats (Today)
        $att_stmt = $conn->prepare("
            SELECT 
                SUM(CASE WHEN LOWER(status) = 'present' THEN 1 ELSE 0 END) as present,
                SUM(CASE WHEN LOWER(status) = 'absent' THEN 1 ELSE 0 END) as absent,
                SUM(CASE WHEN LOWER(status) = 'late' THEN 1 ELSE 0 END) as late
            FROM global_attendance
            WHERE institution_id = ? AND att_date = CURDATE()
        ");
        $att_stats = ['present' => 0, 'absent' => 0, 'late' => 0];
        if ($att_stmt) {
            $att_stmt->bind_param("i", $institution_id);
            $att_stmt->execute();
            $att_res = $att_stmt->get_result()->fetch_assoc();
            $att_stmt->close();
            if ($att_res) {
                $att_stats = [
                    'present' => (int)($att_res['present'] ?? 0),
                    'absent'  => (int)($att_res['absent'] ?? 0),
                    'late'    => (int)($att_res['late'] ?? 0)
                ];
            }
        }

        // 3. Quiz & Homework Stats
        $quiz_stats = ['active' => 0, 'completed' => 0];
        $q_stmt = $conn->prepare("SELECT COUNT(*) as active FROM online_quizzes WHERE institution_id = ? AND status = 'published'");
        if ($q_stmt) {
            $q_stmt->bind_param("i", $institution_id);
            $q_stmt->execute();
            $q_res = $q_stmt->get_result()->fetch_assoc();
            $q_stmt->close();
            if ($q_res) $quiz_stats['active'] = (int)$q_res['active'];
        }

        $hw_stats = ['active' => 0];
        $hw_stmt = $conn->prepare("SELECT COUNT(*) as active FROM homework WHERE institution_id = ? AND due_date >= CURDATE()");
        if ($hw_stmt) {
            $hw_stmt->bind_param("i", $institution_id);
            $hw_stmt->execute();
            $hw_res = $hw_stmt->get_result()->fetch_assoc();
            $hw_stmt->close();
            if ($hw_res) $hw_stats['active'] = (int)$hw_res['active'];
        }

        // 4. Subjects & Teachers Count
        $total_subjects = 0;
        $sub_stmt = $conn->prepare("SELECT COUNT(*) as total FROM subjects WHERE institution_id = ?");
        if ($sub_stmt) {
            $sub_stmt->bind_param("i", $institution_id);
            $sub_stmt->execute();
            $sub_res = $sub_stmt->get_result()->fetch_assoc();
            $sub_stmt->close();
            if ($sub_res) $total_subjects = (int)$sub_res['total'];
        }

        $total_teachers = 0;
        $tch_stmt = $conn->prepare("SELECT COUNT(*) as total FROM users WHERE institution_id = ? AND LOWER(role) IN ('teacher', 'staff', 'admin')");
        if ($tch_stmt) {
            $tch_stmt->bind_param("i", $institution_id);
            $tch_stmt->execute();
            $tch_res = $tch_stmt->get_result()->fetch_assoc();
            $tch_stmt->close();
            if ($tch_res) $total_teachers = (int)$tch_res['total'];
        }

        // 5. Financials
        $monthly_revenue = 0.0;
        $pending_dues = 0.0;
        $fin_stmt = $conn->prepare("
            SELECT 
                COALESCE(SUM(CASE WHEN status = 'paid' AND payment_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01') THEN paid_amount ELSE 0 END), 0) as monthly_revenue,
                COALESCE(SUM(CASE WHEN status IN ('unpaid', 'partially_paid') THEN (total_amount - paid_amount) ELSE 0 END), 0) as pending_dues
            FROM fee_invoices 
            WHERE institution_id = ? AND (? = -1 OR session_id = ?)
        ");
        if ($fin_stmt) {
            $fin_stmt->bind_param("iii", $institution_id, $active_sess, $active_sess);
            $fin_stmt->execute();
            $fin_res = $fin_stmt->get_result()->fetch_assoc();
            $fin_stmt->close();
            if ($fin_res) {
                $monthly_revenue = floatval($fin_res['monthly_revenue']);
                $pending_dues = floatval($fin_res['pending_dues']);
            }
        }

        // 6. Messaging Health
        $msg_health = ['pending' => 0, 'failed' => 0, 'sent' => 0, 'last_processed' => null];
        $msg_stmt = $conn->prepare("
            SELECT 
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed,
                SUM(CASE WHEN status = 'sent' AND DATE(processed_at) = CURDATE() THEN 1 ELSE 0 END) as sent,
                MAX(processed_at) as last_processed
            FROM sms_queue WHERE institution_id = ?
        ");
        if ($msg_stmt) {
            $msg_stmt->bind_param("i", $institution_id);
            $msg_stmt->execute();
            $m_res = $msg_stmt->get_result()->fetch_assoc();
            $msg_stmt->close();
            if ($m_res) {
                $msg_health = [
                    'pending'        => (int)($m_res['pending'] ?? 0),
                    'failed'         => (int)($m_res['failed'] ?? 0),
                    'sent'           => (int)($m_res['sent'] ?? 0),
                    'last_processed' => $m_res['last_processed']
                ];
            }
        }

        // 7. Frequent Absentees (Top 5 this month)
        $frequent_absentees = [];
        $abs_stmt = $conn->prepare("
            SELECT s.id, s.name, s.class_name, COUNT(a.id) as absent_count
            FROM global_attendance a
            JOIN students s ON a.student_id = s.id
            WHERE a.institution_id = ? AND a.status = 'Absent' 
              AND a.att_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
            GROUP BY s.id, s.name, s.class_name
            ORDER BY absent_count DESC
            LIMIT 5
        ");
        if ($abs_stmt) {
            $abs_stmt->bind_param("i", $institution_id);
            $abs_stmt->execute();
            $abs_res = $abs_stmt->get_result();
            while ($row = $abs_res->fetch_assoc()) {
                $frequent_absentees[] = $row;
            }
            $abs_stmt->close();
        }

        // 8. 7-Day Attendance Trend (Optimized single aggregation query)
        $chart_labels = [];
        $chart_values = [];
        $start_date = date('Y-m-d', strtotime("-6 days"));
        $end_date   = date('Y-m-d');
        $counts_by_date = [];

        $t_stmt = $conn->prepare("
            SELECT att_date, COUNT(*) as present_count 
            FROM global_attendance 
            WHERE institution_id = ? 
              AND att_date >= ? AND att_date <= ? 
              AND LOWER(status) = 'present'
            GROUP BY att_date
        ");
        if ($t_stmt) {
            $t_stmt->bind_param("iss", $institution_id, $start_date, $end_date);
            $t_stmt->execute();
            $t_res = $t_stmt->get_result();
            while ($row = $t_res->fetch_assoc()) {
                $counts_by_date[$row['att_date']] = (int)$row['present_count'];
            }
            $t_stmt->close();
        }

        for ($i = 6; $i >= 0; $i--) {
            $day_date = date('Y-m-d', strtotime("-$i days"));
            $chart_labels[] = date('D', strtotime($day_date));
            $chart_values[] = $counts_by_date[$day_date] ?? 0;
        }

        // 9. Notices / Announcements
        $notices = [];
        $not_stmt = $conn->prepare("SELECT id, title, content, created_at FROM announcements WHERE institution_id = ? ORDER BY id DESC LIMIT 5");
        if ($not_stmt) {
            $not_stmt->bind_param("i", $institution_id);
            $not_stmt->execute();
            $not_res = $not_stmt->get_result();
            while ($row = $not_res->fetch_assoc()) {
                $notices[] = $row;
            }
            $not_stmt->close();
        }

        // 10. License Plan Quota & Storage
        $license_username   = $institution['institution_name'] ?? 'ScholarAIMS';
        $license_time       = 'Active';
        $total_students_plan= $total_students;
        $current_plan_limit = 500;
        $plan_usage_percent = ($current_plan_limit > 0) ? min(100, round(($total_students / $current_plan_limit) * 100, 1)) : 0;

        $storage_used       = 10485760; // 10MB default
        $storage_limit      = 5368709120; // 5GB default
        $storage_percent    = ($storage_limit > 0) ? min(100, round(($storage_used / $storage_limit) * 100, 1)) : 0;

        return [
            'total_students'      => $total_students,
            'new_admissions'      => $new_admissions,
            'att_stats'           => $att_stats,
            'quiz_stats'          => $quiz_stats,
            'hw_stats'            => $hw_stats,
            'total_subjects'      => $total_subjects,
            'total_teachers'      => $total_teachers,
            'monthly_revenue'     => $monthly_revenue,
            'pending_dues'        => $pending_dues,
            'msg_health'          => $msg_health,
            'frequent_absentees'  => $frequent_absentees,
            'chart_labels'        => $chart_labels,
            'chart_values'        => $chart_values,
            'notices'             => $notices,
            'license_username'    => $license_username,
            'license_time'        => $license_time,
            'total_students_plan' => $total_students_plan,
            'current_plan_limit'  => $current_plan_limit,
            'plan_usage_percent'  => $plan_usage_percent,
            'storage_used'        => $storage_used,
            'storage_limit'       => $storage_limit,
            'storage_percent'     => $storage_percent
        ];
    }
}
