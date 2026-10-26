<?php
/**
 * DashboardService - Main Dashboard & Real-Time Analytics Service Layer
 * ScholarAIMS ERP Architectural Modularization
 */

if (!defined('SCHOLARAIMS_ROOT')) {
    define('SCHOLARAIMS_ROOT', dirname(__DIR__));
}

require_once(__DIR__ . '/ModuleService.php');
require_once(__DIR__ . '/storage_helper.php');
require_once(__DIR__ . '/EnvLoader.php');
require_once(__DIR__ . '/app_context.php');
require_once(__DIR__ . '/SmsService.php');

class DashboardService {
    public static function needsInitialSetup(mysqli $conn, int $institution_id): bool {
        $stmt = $conn->prepare("SELECT id FROM academic_sessions WHERE institution_id = ? LIMIT 1");
        if (!$stmt) {
            return false;
        }

        $stmt->bind_param("i", $institution_id);
        $stmt->execute();
        $stmt->store_result();
        $needsSetup = $stmt->num_rows === 0;
        $stmt->close();

        return $needsSetup;
    }

    private mysqli $conn;

    public function __construct(mysqli $conn) {
        $this->conn = $conn;
    }

    /**
     * Resolve app shell context, profile avatar URL, and global SMS settings for index.php SPA wrapper
     */
    public static function getAppShellData(mysqli $conn, array $session, array $institution): array {
        $uid = (int)($session['user_id'] ?? 0);
        $u_email = $session['email'] ?? '';
        $userData = null;

        if ($uid > 0) {
            $inst_id = (int)($institution['id'] ?? 0);
            if ($inst_id > 0) {
                $u_stmt = $conn->prepare("SELECT u.name, u.role, u.email, u.profile_photo,
                                            COALESCE(
                                              NULLIF((SELECT GROUP_CONCAT(DISTINCT t2.name SEPARATOR ', ') FROM user_technologies ut JOIN technologies t2 ON ut.technology_id = t2.id JOIN departments d2 ON t2.dept_id = d2.id WHERE ut.user_id = u.id AND d2.institution_id = u.institution_id), ''),
                                              t.name
                                            ) as tech_name
                                            FROM users u
                                            LEFT JOIN technologies t ON u.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = u.institution_id)
                                            WHERE u.id = ? AND u.institution_id = ?");
                if ($u_stmt) {
                    $u_stmt->bind_param("ii", $uid, $inst_id);
                    $u_stmt->execute();
                    $userData = $u_stmt->get_result()->fetch_assoc();
                    $u_stmt->close();
                }
            } else {
                $u_stmt = $conn->prepare("SELECT u.name, u.role, u.email, u.profile_photo,
                                            COALESCE(
                                              NULLIF((SELECT GROUP_CONCAT(DISTINCT t2.name SEPARATOR ', ') FROM user_technologies ut JOIN technologies t2 ON ut.technology_id = t2.id JOIN departments d2 ON t2.dept_id = d2.id WHERE ut.user_id = u.id AND d2.institution_id = u.institution_id), ''),
                                              t.name
                                            ) as tech_name
                                            FROM users u
                                            LEFT JOIN technologies t ON u.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = u.institution_id)
                                            WHERE u.id = ?");
                if ($u_stmt) {
                    $u_stmt->bind_param("i", $uid);
                    $u_stmt->execute();
                    $userData = $u_stmt->get_result()->fetch_assoc();
                    $u_stmt->close();
                }
            }

            if ($userData && !empty($userData['email'])) {
                $u_email = $userData['email'];
                $_SESSION['email'] = $u_email;
            }
        }

        $appBase = function_exists('getAppBaseUrl') ? getAppBaseUrl() : '/scholaraims/';
        $profilePic = '';

        // 1. Staff/profile photo
        if (!empty($userData['profile_photo'])) {
            $staffPhoto = basename((string)$userData['profile_photo']);
            $isPlaceholderPhoto = in_array(strtolower($staffPhoto), ['staff', 'default', 'avatar', 'user', 'none'], true);
            $avatarPath = __DIR__ . '/../uploads/avatars/' . $staffPhoto;
            $legacyPath = __DIR__ . '/../uploads/' . $staffPhoto;
            if (!$isPlaceholderPhoto && (is_file($avatarPath) || is_file($legacyPath))) {
                $v = is_file($avatarPath) ? filemtime($avatarPath) : filemtime($legacyPath);
                $profilePic = $appBase . 'api/view_avatar.php?user_id=' . $uid . '&v=' . rawurlencode((string)$v);
            }
        }

        // 2. Personal hashed avatar
        if (empty($profilePic) && $u_email) {
            $email_hash = md5($u_email);
            $upload_dir_abs = __DIR__ . '/../uploads/avatars/';
            $exts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
            foreach ($exts as $ext) {
                if (file_exists($upload_dir_abs . $email_hash . '.' . $ext)) {
                    $profilePic = $appBase . 'api/view_avatar.php?user_id=' . $uid . '&v=' . rawurlencode((string)filemtime($upload_dir_abs . $email_hash . '.' . $ext));
                    break;
                }
            }
        }

        // 3. Institution small logo
        if (empty($profilePic) && !empty($institution['logo_small_path'])) {
            $candidateSmall = __DIR__ . '/../' . ltrim($institution['logo_small_path'], '/\\');
            if (file_exists($candidateSmall)) {
                $profilePic = $appBase . ltrim(str_replace(['..', '\\'], ['', '/'], $institution['logo_small_path']), '/');
            }
        }

        // 4. Institution favicon
        if (empty($profilePic) && !empty($institution['favicon_path'])) {
            $favCandidate = __DIR__ . '/../' . ltrim($institution['favicon_path'], '/\\');
            if (file_exists($favCandidate)) {
                $profilePic = $appBase . ltrim(str_replace(['..', '\\'], ['', '/'], $institution['favicon_path']), '/');
            }
        }

        // 5. Institution main logo
        if (empty($profilePic) && !empty($institution['logo_path'])) {
            $candidateLogo = __DIR__ . '/../' . ltrim($institution['logo_path'], '/\\');
            if (file_exists($candidateLogo)) {
                $profilePic = $appBase . ltrim(str_replace(['..', '\\'], ['', '/'], $institution['logo_path']), '/');
            }
        }

        // 6. Default fallback
        if (empty($profilePic)) {
            $defaultSmallLogo = __DIR__ . '/../student_management/assets/img/scholaraims_favicon.png';
            if (file_exists($defaultSmallLogo)) {
                $profilePic = $appBase . 'student_management/assets/img/scholaraims_favicon.png';
            } else {
                $profilePic = $appBase . 'favicon.php';
            }
        }

        $_SESSION['profile_pic'] = $profilePic;
        $profilePicView = $profilePic . (strpos($profilePic, '?') !== false ? '&' : '?') . 'v=' . (defined('SA_BUILD') ? SA_BUILD : time());

        // Global attendance settings
        $auto_send_sms = 0;
        $inst_id = (int)($institution['id'] ?? 0);
        $s_stmt = $conn->prepare("SELECT auto_send_sms FROM global_attendance_settings WHERE institution_id = ?");
        if ($s_stmt) {
            $s_stmt->bind_param("i", $inst_id);
            $s_stmt->execute();
            $s_row = $s_stmt->get_result()->fetch_assoc();
            $auto_send_sms = intval($s_row['auto_send_sms'] ?? 0);
            $s_stmt->close();
        }

        return [
            'userData'       => $userData,
            'profilePic'     => $profilePic,
            'profilePicView' => $profilePicView,
            'auto_send_sms'  => $auto_send_sms
        ];
    }

    /**
     * Resolve dashboard capabilities and authorization flags based on session and permissions
     */
    public static function resolveDashboardCapabilities(array $session, array $institution): array {
        $userRole = strtolower($session['role'] ?? 'staff');
        $sessionPermissions = $session['permissions'] ?? [];
        $hasAllPermissions = $sessionPermissions === 'all'
            || (is_array($sessionPermissions) && in_array('all', $sessionPermissions, true));
        $isAdmin = in_array($userRole, ['admin', 'super_admin', 'super admin', 'principal', 'headmaster', 'director', 'owner'], true)
            || $hasAllPermissions;

        $canStudents   = $isAdmin || checkPermission('students');
        $canAttendance = $isAdmin || checkPermission('attendance');
        $canFinance    = $isAdmin || checkPermission('finance') || checkPermission('fee_invoices');
        $canHomework   = $isAdmin || checkPermission('homework');
        $canQuizzes    = $isAdmin || checkPermission('quizzes');
        $canOnlineClasses = $isAdmin || checkPermission('online_classes');
        $canPerformance = $isAdmin || checkPermission('performance');
        $canLibrary    = $isAdmin || checkPermission('library') || checkPermission('library_analytics');
        $canStaff      = $isAdmin || checkPermission('staff_management');
        $canSettings   = $isAdmin || checkPermission('institution_profile') || checkPermission('module_management');
        $canAdmissions = $isAdmin || checkPermission('registration_records') || checkPermission('registration_form');
        $canSms        = $isAdmin || checkPermission('sms_monitoring') || checkPermission('announcements');

        $canExecutive = $isAdmin || checkPermission('dashboard_executive');
        $canFaculty = $isAdmin || checkPermission('dashboard_faculty');
        $canFinanceView = $isAdmin || checkPermission('dashboard_finance');
        $canAdmissionsView = $isAdmin || checkPermission('dashboard_admissions');
        $canExaminationsView = $isAdmin || checkPermission('dashboard_examinations');
        $canLibraryView = $canLibrary;

        // Build allowed views list
        $allowedViews = [];
        if ($canExecutive) {
            $allowedViews['super_admin'] = [
                'key'   => 'super_admin',
                'label' => 'Executive',
                'icon'  => 'fa-shield-halved'
            ];
        }
        if ($canFaculty) {
            $allowedViews['faculty'] = [
                'key'   => 'faculty',
                'label' => 'Faculty',
                'icon'  => 'fa-chalkboard-teacher'
            ];
        }
        if ($canFinanceView) {
            $allowedViews['finance'] = [
                'key'   => 'finance',
                'label' => 'Finance',
                'icon'  => 'fa-coins'
            ];
        }
        if ($canAdmissionsView) {
            $allowedViews['admissions'] = [
                'key'   => 'admissions',
                'label' => 'Admissions',
                'icon'  => 'fa-user-plus'
            ];
        }
        if ($canLibraryView) {
            $allowedViews['library'] = [
                'key'   => 'library',
                'label' => 'Library',
                'icon'  => 'fa-book-open'
            ];
        }

        $dashboardLinks = [];
        if ($canExaminationsView) {
            $dashboardLinks['examinations'] = [
                'key'    => 'examinations',
                'label'  => 'Examinations',
                'icon'   => 'fa-clipboard-check',
                'module' => 'examination_dashboard.php'
            ];
        }

        // Determine default active view based on user role & access
        $dashView = 'none';
        if ($isAdmin && isset($allowedViews['super_admin'])) {
            $dashView = 'super_admin';
        } elseif (in_array($userRole, ['accountant', 'finance', 'accounts', 'finance_hod'], true) && isset($allowedViews['finance'])) {
            $dashView = 'finance';
        } elseif (in_array($userRole, ['admissions', 'admission_officer', 'admissions_hod', 'registrar', 'registration', 'operator'], true) && isset($allowedViews['admissions'])) {
            $dashView = 'admissions';
        } elseif (in_array($userRole, ['teacher', 'faculty', 'instructor', 'professor', 'hod', 'coordinator', 'staff'], true) && isset($allowedViews['faculty'])) {
            $dashView = 'faculty';
        } elseif (in_array($userRole, ['librarian', 'library'], true) && isset($allowedViews['library'])) {
            $dashView = 'library';
        } elseif (!empty($allowedViews)) {
            $dashView = (string)array_key_first($allowedViews);
        }

        return [
            'role'           => $userRole,
            'is_admin'       => $isAdmin,
            'can_students'   => $canStudents,
            'can_attendance' => $canAttendance,
            'can_finance'    => $canFinance,
            'can_homework'   => $canHomework,
            'can_quizzes'    => $canQuizzes,
            'can_online_classes' => $canOnlineClasses,
            'can_performance' => $canPerformance,
            'can_library'    => $canLibrary,
            'can_library_books' => $isAdmin || checkPermission('library') || checkPermission('library_books'),
            'can_library_transactions' => $isAdmin || checkPermission('library') || checkPermission('library_transactions'),
            'can_library_audit' => $isAdmin || checkPermission('library') || checkPermission('library_audit'),
            'can_staff'      => $canStaff,
            'can_settings'   => $canSettings,
            'can_admissions' => $canAdmissions,
            'can_sms'        => $canSms,
            'allowed_views'  => $allowedViews,
            'dashboard_links' => $dashboardLinks,
            'dashboard_view' => $dashView
        ];
    }

    /**
     * Fetch chronological operational activity pulse stream across modules
     */
    public static function getActivityPulse(mysqli $conn, int $institution_id, int $active_sess = -1, int $limit = 10): array {
        $source_limit = max(10, min(100, $limit * 2));
        $pulse_query = "
            (SELECT 'attendance' as type, CONCAT(s.name, ' (', s.class_name, COALESCE(CONCAT(' - ', t.name), ''), ')') as title, CONCAT('scanned in [', COALESCE(a.status, 'Gate'), ']') as action, CONCAT(a.att_date, ' ', a.checkin_time) as ts
            FROM global_attendance a JOIN students s ON a.student_id = s.id AND s.institution_id = a.institution_id LEFT JOIN technologies t ON s.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id)
            WHERE a.institution_id = ? AND a.checkin_time IS NOT NULL AND (? = -1 OR s.session_id = ?)
            ORDER BY a.att_date DESC, a.checkin_time DESC LIMIT {$source_limit})
            UNION ALL
            (SELECT 'attendance' as type, CONCAT(s.name, ' (', s.class_name, COALESCE(CONCAT(' - ', t.name), ''), ')') as title, CONCAT('marked [', a.status, '] for subject') as action, CONCAT(a.date, ' ', a.check_in_time) as ts
            FROM attendance a JOIN students s ON a.student_id = s.id AND s.institution_id = a.institution_id LEFT JOIN technologies t ON s.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id)
            WHERE a.institution_id = ? AND a.check_in_time IS NOT NULL AND (? = -1 OR s.session_id = ?)
            ORDER BY a.date DESC, a.check_in_time DESC LIMIT {$source_limit})
            UNION ALL
            (SELECT 'quiz' as type,
                    CONCAT(COALESCE(NULLIF(qa.student_name_snapshot, ''), s.name, 'Deleted Student'), ' (', COALESCE(NULLIF(qa.class_name_snapshot, ''), s.class_name, '-'), COALESCE(CONCAT(' - ', t.name), ''), ')') as title,
                    CONCAT('submitted quiz: ', q.title) as action, qa.submit_time as ts
            FROM quiz_attempts qa
            JOIN quizzes q ON qa.quiz_id = q.id
            LEFT JOIN students s ON qa.student_id = s.id AND s.institution_id = q.institution_id
            LEFT JOIN technologies t ON t.id = COALESCE(qa.technology_id_snapshot, s.technology_id)
              AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = q.institution_id)
            WHERE qa.status = 'completed' AND q.institution_id = ? AND (? = -1 OR COALESCE(qa.session_id_snapshot, s.session_id) = ?)
            ORDER BY qa.submit_time DESC, qa.id DESC LIMIT {$source_limit})
            UNION ALL
            (SELECT 'fee' as type, CONCAT(s.name, ' (', s.class_name, COALESCE(CONCAT(' - ', t.name), ''), ')') as title, CONCAT('paid ', FORMAT(fp.amount, 0), ' fee') as action, fp.payment_date as ts
            FROM fee_payments fp JOIN students s ON fp.student_id = s.id AND s.institution_id = fp.institution_id LEFT JOIN technologies t ON s.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id)
            WHERE fp.institution_id = ? AND (? = -1 OR s.session_id = ?)
            ORDER BY fp.payment_date DESC, fp.id DESC LIMIT {$source_limit})
            UNION ALL
            (SELECT 'homework' as type, CONCAT(s.name, ' (', s.class_name, COALESCE(CONCAT(' - ', t.name), ''), ')') as title, CONCAT('submitted homework: ', h.title) as action, hs.submitted_at as ts
            FROM homework_submissions hs JOIN students s ON hs.student_id = s.id LEFT JOIN technologies t ON s.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id) JOIN homework h ON hs.homework_id = h.id AND s.institution_id = h.institution_id
            WHERE h.institution_id = ? AND (? = -1 OR s.session_id = ?)
            ORDER BY hs.submitted_at DESC LIMIT {$source_limit})
            ORDER BY ts DESC LIMIT " . (int)$limit;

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
                if (!empty($p['ts'])) {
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
            return $activity_pulse;
        }
        return [];
    }

    /**
     * Fetch real-time live dashboard updates (Messaging health, pulse timeline, attendance stats, student count, monthly revenue)
     */
    public static function getLiveDashboardUpdates(mysqli $conn, int $institution_id, int $active_sess, bool $is_admin, bool $include_storage = false): array {
        $response = ['success' => true, 'total_students' => 0];

        // 1. Messaging Health (Restricted to Admins)
        if ($is_admin) {
            $health = SmsService::queueHealth($conn, $institution_id);
            $response['messaging'] = $health;
            $response['messaging']['sent'] = $health['delivered_today'];
        }

        // 2. Activity Pulse
        $response['pulse'] = self::getActivityPulse($conn, $institution_id, $active_sess, 5);

        // 3. Active Student Population
        $st_stmt = $conn->prepare("SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN COALESCE(s.enrollment_date, DATE(s.created_at)) >= DATE_FORMAT(CURRENT_DATE(), '%Y-%m-01')
                              AND COALESCE(s.enrollment_date, DATE(s.created_at)) < DATE_ADD(LAST_DAY(CURRENT_DATE()), INTERVAL 1 DAY)
                         THEN 1 ELSE 0 END) AS new_this_month,
                SUM(CASE WHEN COALESCE(ac.academic_year_no, class_year.academic_year_no) = 1 THEN 1 ELSE 0 END) AS first_year,
                SUM(CASE WHEN COALESCE(ac.academic_year_no, class_year.academic_year_no) = 2 THEN 1 ELSE 0 END) AS second_year,
                SUM(CASE WHEN COALESCE(ac.academic_year_no, class_year.academic_year_no) = 3 THEN 1 ELSE 0 END) AS third_year
            FROM students s
            LEFT JOIN academic_classes ac
              ON ac.id = s.academic_class_id AND ac.institution_id = s.institution_id
            LEFT JOIN (
                SELECT institution_id, class_name, MAX(academic_year_no) AS academic_year_no
                FROM academic_classes
                WHERE is_active = 1
                GROUP BY institution_id, class_name
            ) class_year
              ON class_year.institution_id = s.institution_id AND class_year.class_name = s.class_name
            WHERE s.institution_id = ? AND (? = -1 OR s.session_id = ?)");
        if ($st_stmt) {
            $st_stmt->bind_param("iii", $institution_id, $active_sess, $active_sess);
            $st_stmt->execute();
            $student_row = $st_stmt->get_result()->fetch_assoc();
            $total_students = intval($student_row['total'] ?? 0);
            $response['total_students'] = $total_students;
            $response['students'] = [
                'total' => $total_students,
                'new_this_month' => (int)($student_row['new_this_month'] ?? 0),
                'first_year' => (int)($student_row['first_year'] ?? 0),
                'second_year' => (int)($student_row['second_year'] ?? 0),
                'third_year' => (int)($student_row['third_year'] ?? 0),
            ];
            $st_stmt->close();
        }

        // 4. Today's Attendance Counters (Unified from global_attendance and attendance)
        $today = date('Y-m-d');
        $att_stmt = $conn->prepare("
            SELECT
                COUNT(CASE WHEN status = 'present' THEN 1 END) as present,
                COUNT(CASE WHEN status = 'absent' THEN 1 END) as absent,
                COUNT(CASE WHEN status = 'late' THEN 1 END) as late
            FROM (
                SELECT status FROM global_attendance WHERE institution_id = ? AND att_date = ?
                UNION ALL
                SELECT status FROM attendance WHERE institution_id = ? AND date = ?
            ) combined_att
        ");
        if ($att_stmt) {
            $att_stmt->bind_param("isis", $institution_id, $today, $institution_id, $today);
            $att_stmt->execute();
            $att_row = $att_stmt->get_result()->fetch_assoc();
            $att_stmt->close();

            $total_present = intval($att_row['present'] ?? 0);
            $total_absent  = intval($att_row['absent'] ?? 0);
            $total_late    = intval($att_row['late'] ?? 0);
            $total_turnout = $total_present + $total_late;
            $presence_rate = ($response['total_students'] > 0) ? round(($total_turnout / $response['total_students']) * 100, 1) : (($total_present + $total_absent + $total_late > 0) ? round(($total_turnout / ($total_present + $total_absent + $total_late)) * 100, 1) : 0);

            $response['attendance'] = [
                'present'       => $total_present,
                'absent'        => $total_absent,
                'late'          => $total_late,
                'presence_rate' => $presence_rate
            ];
        }

        // 5. Monthly Revenue & Financial Health (Admins Only)
        if ($is_admin) {
            $month_start = date('Y-m-01');
            $month_end   = date('Y-m-t');
            $monthly_revenue = 0.0;
            $rev_stmt = $conn->prepare("SELECT COALESCE((SELECT SUM(amount) FROM fee_payments WHERE institution_id=? AND (status='captured' OR status IS NULL) AND payment_date>=? AND payment_date<=?),0) - COALESCE((SELECT SUM(amount) FROM student_admission_refunds WHERE institution_id=? AND refund_date>=? AND refund_date<=?),0) AS revenue");
            if ($rev_stmt) {
                $rev_stmt->bind_param("ississ", $institution_id, $month_start, $month_end, $institution_id, $month_start, $month_end);
                $rev_stmt->execute();
                $rev_row = $rev_stmt->get_result()->fetch_assoc();
                $rev_stmt->close();
                $monthly_revenue = floatval($rev_row['revenue'] ?? 0);
            }

            $pending_dues = 0.0;
            $dues_stmt = $conn->prepare("SELECT SUM(total_amount - paid_amount) as dues FROM fee_invoices WHERE institution_id = ? AND status IN ('unpaid', 'partial')");
            if ($dues_stmt) {
                $dues_stmt->bind_param("i", $institution_id);
                $dues_stmt->execute();
                $dues_row = $dues_stmt->get_result()->fetch_assoc();
                $dues_stmt->close();
                $pending_dues = floatval($dues_row['dues'] ?? 0);
            }

            $currency_sym = defined('INST_CURRENCY_SYMBOL') ? INST_CURRENCY_SYMBOL : 'Rs.';

            $response['revenue'] = [
                'monthly'                => $monthly_revenue,
                'monthly_formatted'      => number_format($monthly_revenue),
                'pending_dues'           => $pending_dues,
                'pending_dues_formatted' => number_format($pending_dues),
                'currency_symbol'        => $currency_sym
            ];

            if ($include_storage) {
                $storage_used = getInstitutionStorageUsage($conn, $institution_id);
                $response['storage'] = [
                    'bytes' => $storage_used,
                    'formatted' => formatBytes($storage_used),
                ];
            }
        }

        return $response;
    }

    /**
     * Aggregate all Executive Admin Dashboard MVP metrics
     */
    public static function getExecutiveAdminMetrics(mysqli $conn, int $institution_id, array $institution, string $user_role = '', int $user_tech_id = 0): array {
        $active_sess = isset($institution['active_session_id']) ? (int)$institution['active_session_id'] : -1;

        // 1. Total Active Students & New Admissions This Month
        $total_students = 0;
        $new_admissions = 0;
        $student_year_counts = ['first_year' => 0, 'second_year' => 0, 'third_year' => 0];
        $st_stmt = $conn->prepare("SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN COALESCE(s.enrollment_date, DATE(s.created_at)) >= DATE_FORMAT(CURRENT_DATE(), '%Y-%m-01')
                          AND COALESCE(s.enrollment_date, DATE(s.created_at)) < DATE_ADD(LAST_DAY(CURRENT_DATE()), INTERVAL 1 DAY)
                     THEN 1 ELSE 0 END) AS new_this_month,
            SUM(CASE WHEN COALESCE(ac.academic_year_no, class_year.academic_year_no) = 1 THEN 1 ELSE 0 END) AS first_year,
            SUM(CASE WHEN COALESCE(ac.academic_year_no, class_year.academic_year_no) = 2 THEN 1 ELSE 0 END) AS second_year,
            SUM(CASE WHEN COALESCE(ac.academic_year_no, class_year.academic_year_no) = 3 THEN 1 ELSE 0 END) AS third_year
            FROM students s
            LEFT JOIN academic_classes ac
              ON ac.id = s.academic_class_id AND ac.institution_id = s.institution_id
            LEFT JOIN (
                SELECT institution_id, class_name, MAX(academic_year_no) AS academic_year_no
                FROM academic_classes
                WHERE is_active = 1
                GROUP BY institution_id, class_name
            ) class_year
              ON class_year.institution_id = s.institution_id AND class_year.class_name = s.class_name
            WHERE s.institution_id = ? AND (? = -1 OR s.session_id = ?)");
        if ($st_stmt) {
            $st_stmt->bind_param("iii", $institution_id, $active_sess, $active_sess);
            $st_stmt->execute();
            $st_res = $st_stmt->get_result()->fetch_assoc();
            $total_students = (int)($st_res['total'] ?? 0);
            $new_admissions = (int)($st_res['new_this_month'] ?? 0);
            $student_year_counts = [
                'first_year' => (int)($st_res['first_year'] ?? 0),
                'second_year' => (int)($st_res['second_year'] ?? 0),
                'third_year' => (int)($st_res['third_year'] ?? 0),
            ];
            $st_stmt->close();
        }

        // 2. Today's Attendance Overview (Unified from global_attendance and attendance)
        $today = date('Y-m-d');
        $att_stats = ['present' => 0, 'absent' => 0, 'late' => 0, 'percentage' => '0%'];
        $att_stmt = $conn->prepare("
            SELECT
                COUNT(CASE WHEN status = 'present' THEN 1 END) as present_count,
                COUNT(CASE WHEN status = 'absent' THEN 1 END) as absent_count,
                COUNT(CASE WHEN status = 'late' THEN 1 END) as late_count
            FROM (
                SELECT status FROM global_attendance WHERE institution_id = ? AND att_date = ?
                UNION ALL
                SELECT status FROM attendance WHERE institution_id = ? AND date = ?
            ) combined_att
        ");
        if ($att_stmt) {
            $att_stmt->bind_param("isis", $institution_id, $today, $institution_id, $today);
            $att_stmt->execute();
            $att_row = $att_stmt->get_result()->fetch_assoc();
            $att_stats['present'] = (int)($att_row['present_count'] ?? 0);
            $att_stats['absent']  = (int)($att_row['absent_count'] ?? 0);
            $att_stats['late']    = (int)($att_row['late_count'] ?? 0);
            $turnout = $att_stats['present'] + $att_stats['late'];
            $att_stats['percentage'] = ($total_students > 0) ? round(($turnout / $total_students) * 100, 1) . '%' : '0%';
            $att_stmt->close();
        }

        // 3. Academic Quizzes & Homework
        $quiz_stats = ['active' => 0, 'total' => 0];
        $q_stmt = $conn->prepare("SELECT
            COUNT(*) as total,
            SUM(CASE WHEN end_time >= NOW() THEN 1 ELSE 0 END) as active
            FROM quizzes
            WHERE institution_id = ? AND (? = -1 OR session_id = ?)");
        if ($q_stmt) {
            $q_stmt->bind_param("iii", $institution_id, $active_sess, $active_sess);
            $q_stmt->execute();
            $q_row = $q_stmt->get_result()->fetch_assoc();
            $quiz_stats['total']  = (int)($q_row['total'] ?? 0);
            $quiz_stats['active'] = (int)($q_row['active'] ?? 0);
            $q_stmt->close();
        }

        $hw_stats = ['active' => 0, 'total' => 0];
        $hw_stmt = $conn->prepare("SELECT
            COUNT(*) as total,
            SUM(CASE WHEN due_date >= CURDATE() THEN 1 ELSE 0 END) as active
            FROM homework
            WHERE institution_id = ? AND (? = -1 OR session_id = ?)");
        if ($hw_stmt) {
            $hw_stmt->bind_param("iii", $institution_id, $active_sess, $active_sess);
            $hw_stmt->execute();
            $hw_row = $hw_stmt->get_result()->fetch_assoc();
            $hw_stats['total']  = (int)($hw_row['total'] ?? 0);
            $hw_stats['active'] = (int)($hw_row['active'] ?? 0);
            $hw_stmt->close();
        }

        // 4. Academic Subjects & Staff Counts
        $total_subjects = 0;
        $sub_stmt = $conn->prepare("SELECT COUNT(*) as total FROM subjects WHERE institution_id = ? AND COALESCE(is_archived, 0) = 0");
        if ($sub_stmt) {
            $sub_stmt->bind_param("i", $institution_id);
            $sub_stmt->execute();
            $total_subjects = (int)($sub_stmt->get_result()->fetch_assoc()['total'] ?? 0);
            $sub_stmt->close();
        }

        $total_teachers = 0;
        $t_staff_stmt = $conn->prepare("SELECT COUNT(*) as total FROM users WHERE institution_id = ? AND role IN ('teacher', 'faculty', 'staff')");
        if ($t_staff_stmt) {
            $t_staff_stmt->bind_param("i", $institution_id);
            $t_staff_stmt->execute();
            $total_teachers = (int)($t_staff_stmt->get_result()->fetch_assoc()['total'] ?? 0);
            $t_staff_stmt->close();
        }

        // 5. Financial Health
        $month_start = date('Y-m-01');
        $month_end   = date('Y-m-t');
        $monthly_revenue = 0.0;
        $pending_dues    = 0.0;
        $rev_stmt = $conn->prepare("SELECT COALESCE((SELECT SUM(amount) FROM fee_payments WHERE institution_id=? AND (status='captured' OR status IS NULL) AND payment_date>=? AND payment_date<=?),0) - COALESCE((SELECT SUM(amount) FROM student_admission_refunds WHERE institution_id=? AND refund_date>=? AND refund_date<=?),0) AS revenue");
        if ($rev_stmt) {
            $rev_stmt->bind_param("ississ", $institution_id, $month_start, $month_end, $institution_id, $month_start, $month_end);
            $rev_stmt->execute();
            $rev_row = $rev_stmt->get_result()->fetch_assoc();
            $monthly_revenue = floatval($rev_row['revenue'] ?? 0);
            $rev_stmt->close();
        }

        $dues_stmt = $conn->prepare("SELECT SUM(total_amount - paid_amount) as dues FROM fee_invoices WHERE institution_id = ? AND status IN ('unpaid', 'partial')");
        if ($dues_stmt) {
            $dues_stmt->bind_param("i", $institution_id);
            $dues_stmt->execute();
            $pending_dues = floatval($dues_stmt->get_result()->fetch_assoc()['dues'] ?? 0);
            $dues_stmt->close();
        }

        // 6. Messaging Health
        $msg_health = SmsService::queueHealth($conn, $institution_id);
        $msg_health['sent_today'] = $msg_health['delivered_today'];

        // 7. Frequent Absentees (Students with >= 3 absences in past 30 days)
        $frequent_absentees = [];
        $abs_stmt = $conn->prepare("
            SELECT s.id, s.name, s.class_name, t.name as tech_name, COUNT(a.id) as absent_count
            FROM global_attendance a
            JOIN students s ON a.student_id = s.id AND s.institution_id = a.institution_id
            LEFT JOIN technologies t ON s.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id)
            WHERE a.institution_id = ? AND a.status = 'absent' AND a.att_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
            GROUP BY s.id, s.name, s.class_name, t.name
            HAVING absent_count >= 3
            ORDER BY absent_count DESC
            LIMIT 5");
        if ($abs_stmt) {
            $abs_stmt->bind_param("i", $institution_id);
            $abs_stmt->execute();
            $abs_res = $abs_stmt->get_result();
            while ($row = $abs_res->fetch_assoc()) {
                $frequent_absentees[] = $row;
            }
            $abs_stmt->close();
        }

        // 8. 7-Day Attendance Trend (Unified from global_attendance and attendance)
        $chart_labels = [];
        $chart_values = [];
        $start_date = date('Y-m-d', strtotime('-6 days'));
        $end_date   = date('Y-m-d');
        $counts_by_date = [];

        $t_stmt = $conn->prepare("
            SELECT att_date, COUNT(*) as present_count
            FROM (
                SELECT att_date, status FROM global_attendance WHERE institution_id = ? AND status = 'present' AND att_date BETWEEN ? AND ?
                UNION ALL
                SELECT date as att_date, status FROM attendance WHERE institution_id = ? AND status = 'present' AND date BETWEEN ? AND ?
            ) combined_att
            GROUP BY att_date");
        if ($t_stmt) {
            $t_stmt->bind_param("ississ", $institution_id, $start_date, $end_date, $institution_id, $start_date, $end_date);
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
        $not_stmt = $conn->prepare("SELECT id, title, message AS content, created_at FROM announcements WHERE institution_id = ? ORDER BY id DESC LIMIT 5");
        if ($not_stmt) {
            $not_stmt->bind_param("i", $institution_id);
            $not_stmt->execute();
            $not_res = $not_stmt->get_result();
            while ($row = $not_res->fetch_assoc()) {
                $notices[] = $row;
            }
            $not_stmt->close();
        }

        // 10. System Identity, Real Storage & Active Modules
        $license_username     = $institution['institution_name'] ?? 'ScholarAIMS';
        $license_time         = 'Active';
        $storage_used         = 0;

        $moduleCatalog        = ModuleService::getModuleCatalog();
        $active_modules_count = 0;
        foreach (array_keys($moduleCatalog) as $modSlug) {
            if (isModuleEnabled($modSlug, $institution)) {
                $active_modules_count++;
            }
        }

        $rawEnv = EnvLoader::getAppEnv();
        if ($rawEnv === '') {
            $app_environment = EnvLoader::isLocalDevelopment() ? 'Development' : 'Production';
        } else {
            $app_environment = ucfirst(strtolower($rawEnv));
        }

        // Populated immediately after paint by dashboard_live_updates.php.
        $activity_pulse = [];

        // 11. System Overview Metrics
        $classes_count = 0;
        $cls_stmt = $conn->prepare("SELECT COUNT(DISTINCT class_name) as total FROM students WHERE institution_id = ? AND class_name != ''");
        if ($cls_stmt) {
            $cls_stmt->bind_param("i", $institution_id);
            $cls_stmt->execute();
            $classes_count = (int)($cls_stmt->get_result()->fetch_assoc()['total'] ?? 0);
            $cls_stmt->close();
        }

        $pending_hw = 0;
        $phw_stmt = $conn->prepare("SELECT COUNT(hs.id) as pending FROM homework_submissions hs JOIN homework h ON hs.homework_id = h.id WHERE h.institution_id = ? AND hs.status = 'submitted'");
        if ($phw_stmt) {
            $phw_stmt->bind_param("i", $institution_id);
            $phw_stmt->execute();
            $pending_hw = (int)($phw_stmt->get_result()->fetch_assoc()['pending'] ?? 0);
            $phw_stmt->close();
        }

        $active_teachers = 0;
        $act_t_stmt = $conn->prepare("SELECT COUNT(*) as total FROM users WHERE institution_id = ? AND role IN ('teacher', 'faculty') AND blocked = 0");
        if ($act_t_stmt) {
            $act_t_stmt->bind_param("i", $institution_id);
            $act_t_stmt->execute();
            $active_teachers = (int)($act_t_stmt->get_result()->fetch_assoc()['total'] ?? 0);
            $act_t_stmt->close();
        }

        $sys_overview = [
            'classes_count'   => $classes_count,
            'pending_hw'      => $pending_hw,
            'active_teachers' => $active_teachers
        ];

        return [
            'total_students'       => $total_students,
            'new_admissions'       => $new_admissions,
            'student_year_counts'  => $student_year_counts,
            'att_stats'            => $att_stats,
            'quiz_stats'           => $quiz_stats,
            'hw_stats'             => $hw_stats,
            'total_subjects'       => $total_subjects,
            'total_teachers'       => $total_teachers,
            'monthly_revenue'      => $monthly_revenue,
            'pending_dues'         => $pending_dues,
            'msg_health'           => $msg_health,
            'frequent_absentees'   => $frequent_absentees,
            'activity_pulse'       => $activity_pulse,
            'chart_labels'         => $chart_labels,
            'chart_values'         => $chart_values,
            'notices'              => $notices,
            'license_username'     => $license_username,
            'license_time'         => $license_time,
            'storage_used'         => $storage_used,
            'active_modules_count' => $active_modules_count,
            'app_environment'      => $app_environment,
            'sys_overview'         => $sys_overview
        ];
    }


    // =========================================================================
    // PHASE 2 — Teacher / Faculty Dashboard Methods
    // =========================================================================

    /**
     * Phase 2: Fetch today's teaching schedule for authenticated faculty member
     */
    public static function getTeacherTodaySchedule(mysqli $conn, int $institution_id, int $user_id, int $active_sess): array {
        $today = date('l');
        $stmt = $conn->prepare("
            SELECT t.id, t.class_name, t.section, t.start_time, t.end_time, t.room_number, t.is_break, t.break_label,
                   COALESCE(sub.subject_name, 'No Subject') as subject_name, sub.id as subject_id,
                   tech.name as technology_name
            FROM timetables t
            LEFT JOIN subjects sub ON t.subject_id = sub.id AND sub.institution_id = t.institution_id
            LEFT JOIN technologies tech ON t.technology_id = tech.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = tech.dept_id AND td.institution_id = t.institution_id)
            WHERE t.institution_id = ?
              AND (t.session_id = ? OR ? = -1)
              AND t.staff_id = ?
              AND t.day_of_week = ?
            ORDER BY t.start_time ASC
        ");
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param("iiiis", $institution_id, $active_sess, $active_sess, $user_id, $today);
        $stmt->execute();
        $periods = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $currentTime = date('H:i:s');
        foreach ($periods as &$p) {
            $start = $p['start_time'];
            $end   = $p['end_time'];
            if ($currentTime > $end) {
                $p['status'] = 'Completed';
                $p['status_class'] = 'status-completed';
            } elseif ($currentTime >= $start && $currentTime <= $end) {
                $p['status'] = 'In Progress';
                $p['status_class'] = 'status-active';
            } else {
                $p['status'] = 'Upcoming';
                $p['status_class'] = 'status-upcoming';
            }
            $p['formatted_time'] = date('g:i A', strtotime($start)) . ' - ' . date('g:i A', strtotime($end));
        }

        return $periods;
    }

    /**
     * Phase 2: Fetch homework review queue for authenticated faculty member
     */
    public static function getTeacherHomeworkQueue(mysqli $conn, int $institution_id, int $user_id, int $active_sess, int $limit = 6): array {
        $stmt = $conn->prepare("
            SELECT hs.id as submission_id, hs.status, hs.grade, hs.submitted_at,
                   s.name as student_name, s.roll_no, s.class_name, s.section,
                   h.id as homework_id, h.title as homework_title, h.due_date,
                   sub.subject_name
            FROM homework_submissions hs
            JOIN homework h ON hs.homework_id = h.id
            JOIN students s ON hs.student_id = s.id
            LEFT JOIN subjects sub ON h.subject_id = sub.id AND sub.institution_id = h.institution_id
            WHERE h.institution_id = ?
              AND (h.session_id = ? OR ? = -1)
              AND h.created_by = ?
            ORDER BY (hs.status = 'submitted') DESC, hs.submitted_at DESC
            LIMIT ?
        ");
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param("iiiii", $institution_id, $active_sess, $active_sess, $user_id, $limit);
        $stmt->execute();
        $queue = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $queue;
    }

    /**
     * Phase 2: Fetch quiz activity and recent attempts for authenticated faculty member
     */
    public static function getTeacherQuizActivity(mysqli $conn, int $institution_id, int $user_id, int $active_sess, int $limit = 6): array {
        if ($institution_id <= 0 || $user_id <= 0 || $active_sess <= 0) return [];
        $stmt = $conn->prepare("
            SELECT q.id, q.title, q.class_name, q.section, q.start_time, q.end_time, q.total_marks,
                   sub.subject_name,
                   COUNT(qa.id) as attempts_count,
                   COALESCE(AVG(CASE
                       WHEN qa.status = 'completed' AND COALESCE(qa.completion_reason, 'manual') <> 'disqualified'
                       THEN qa.score ELSE NULL
                   END), 0) as avg_score
            FROM quizzes q
            LEFT JOIN subjects sub ON q.subject_id = sub.id AND sub.institution_id = q.institution_id
            LEFT JOIN quiz_attempts qa ON q.id = qa.quiz_id
            WHERE q.institution_id = ?
              AND (q.session_id = ? OR q.session_id IS NULL OR ? = -1)
              AND (
                  q.technology_id IN (SELECT technology_id FROM timetables WHERE staff_id = ? AND institution_id = ? AND session_id = ?)
                  OR q.subject_id IN (SELECT subject_id FROM timetables WHERE staff_id = ? AND institution_id = ? AND session_id = ?)
              )
            GROUP BY q.id
            ORDER BY (q.end_time >= NOW()) DESC, q.start_time DESC
            LIMIT ?
        ");
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param("iiiiiiiiii", $institution_id, $active_sess, $active_sess, $user_id, $institution_id, $active_sess, $user_id, $institution_id, $active_sess, $limit);
        $stmt->execute();
        $quizzes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $quizzes;
    }

    /**
     * Phase 2: Fetch teacher attendance summary (average presence rate)
     */
    public static function getTeacherAttendanceSummary(mysqli $conn, int $institution_id, int $user_id, int $active_sess): array {
        $stmt = $conn->prepare("
            SELECT
                COUNT(*) as total_records,
                COUNT(CASE WHEN status = 'present' THEN 1 END) as present_count,
                COUNT(CASE WHEN status = 'absent' THEN 1 END) as absent_count,
                COUNT(CASE WHEN status = 'late' THEN 1 END) as late_count
            FROM attendance
            WHERE institution_id = ?
              AND (session_id = ? OR ? = -1)
              AND marked_by = ?
              AND date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
        ");
        if (!$stmt) {
            return ['percentage' => '100%', 'total' => 0, 'present' => 0, 'absent' => 0, 'late' => 0];
        }
        $stmt->bind_param("iiii", $institution_id, $active_sess, $active_sess, $user_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $total = (int)($row['total_records'] ?? 0);
        $present = (int)($row['present_count'] ?? 0);
        $absent = (int)($row['absent_count'] ?? 0);
        $late = (int)($row['late_count'] ?? 0);
        $turnout = $present + $late;
        $percentage = $total > 0 ? round(($turnout / $total) * 100, 1) . '%' : '100%';

        return [
            'percentage' => $percentage,
            'total'      => $total,
            'present'    => $present,
            'absent'     => $absent,
            'late'       => $late
        ];
    }

    /**
     * Phase 2: Aggregate all Teacher / Faculty Dashboard MVP metrics
     */
    public static function getFacultyMetrics(mysqli $conn, int $institution_id, array $institution, int $user_id, int $active_sess): array {
        // 1. Today's Schedule
        $today_schedule = self::getTeacherTodaySchedule($conn, $institution_id, $user_id, $active_sess);
        $today_classes_count = 0;
        foreach ($today_schedule as $period) {
            if (empty($period['is_break'])) {
                $today_classes_count++;
            }
        }

        // 2. Homework Review Queue & Pending Count
        $homework_queue = self::getTeacherHomeworkQueue($conn, $institution_id, $user_id, $active_sess, 6);
        $hw_pending_stmt = $conn->prepare("
            SELECT COUNT(hs.id) as pending_count
            FROM homework_submissions hs
            JOIN homework h ON hs.homework_id = h.id
            WHERE h.institution_id = ?
              AND (h.session_id = ? OR ? = -1)
              AND h.created_by = ?
              AND hs.status = 'submitted'
        ");
        $hw_pending_count = 0;
        if ($hw_pending_stmt) {
            $hw_pending_stmt->bind_param("iiii", $institution_id, $active_sess, $active_sess, $user_id);
            $hw_pending_stmt->execute();
            $hw_pending_count = (int)($hw_pending_stmt->get_result()->fetch_assoc()['pending_count'] ?? 0);
            $hw_pending_stmt->close();
        }

        // 3. Quiz Activity & Active/Upcoming Quizzes Count
        $quiz_activity = self::getTeacherQuizActivity($conn, $institution_id, $user_id, $active_sess, 6);
        $quiz_active_stmt = $conn->prepare("
            SELECT COUNT(q.id) as active_count
            FROM quizzes q
            WHERE q.institution_id = ?
              AND (q.session_id = ? OR q.session_id IS NULL OR ? = -1)
              AND q.end_time >= NOW()
              AND (
                  q.technology_id IN (SELECT technology_id FROM timetables WHERE staff_id = ? AND institution_id = ? AND session_id = ?)
                  OR q.subject_id IN (SELECT subject_id FROM timetables WHERE staff_id = ? AND institution_id = ? AND session_id = ?)
              )
        ");
        $active_quizzes_count = 0;
        if ($quiz_active_stmt) {
            $quiz_active_stmt->bind_param("iiiiiiiii", $institution_id, $active_sess, $active_sess, $user_id, $institution_id, $active_sess, $user_id, $institution_id, $active_sess);
            $quiz_active_stmt->execute();
            $active_quizzes_count = (int)($quiz_active_stmt->get_result()->fetch_assoc()['active_count'] ?? 0);
            $quiz_active_stmt->close();
        }

        // 4. Attendance Summary
        $attendance_summary = self::getTeacherAttendanceSummary($conn, $institution_id, $user_id, $active_sess);

        // 5. Notices / Announcements for faculty
        $notices = [];
        $not_stmt = $conn->prepare("SELECT id, title, message AS content, audience, created_at FROM announcements WHERE institution_id=? AND audience IN ('all', 'teachers', 'staff') ORDER BY created_at DESC LIMIT 5");
        if ($not_stmt) {
            $not_stmt->bind_param("i", $institution_id);
            $not_stmt->execute();
            $notices = $not_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $not_stmt->close();
        }

        // 6. Teacher-scoped Activity Pulse
        $activity_pulse = self::getActivityPulse($conn, $institution_id, $active_sess, 5);

        return [
            'today_classes_count'    => $today_classes_count,
            'hw_pending_count'       => $hw_pending_count,
            'active_quizzes_count'   => $active_quizzes_count,
            'attendance_summary'     => $attendance_summary,
            'today_schedule'         => $today_schedule,
            'homework_queue'         => $homework_queue,
            'quiz_activity'          => $quiz_activity,
            'notices'                => $notices,
            'activity_pulse'         => $activity_pulse
        ];
    }


    // =========================================================================
    // PHASE 3 — Finance & Accounts Dashboard Methods
    // =========================================================================

    /**
     * Orchestrate all Finance Dashboard metrics.
     * All queries are institution-scoped; currency symbol comes from institution row.
     */
    public static function getFinanceMetrics(
        mysqli $conn,
        int    $institution_id,
        array  $institution
    ): array {
        $currency     = $institution['currency_symbol'] ?? 'Rs.';
        $kpis         = self::getFinanceKpis($conn, $institution_id);
        $collection   = self::getFinanceCollectionSummary($conn, $institution_id);
        $methods      = self::getFinancePaymentMethods($conn, $institution_id);
        $defaulters   = self::getFinanceDefaulters($conn, $institution_id, 10);
        $transactions = self::getRecentFeeTransactions($conn, $institution_id, 10);
        $payroll_exp  = self::getFinancePayrollExpenseSummary($conn, $institution_id);
        $pulse        = self::getActivityPulse($conn, $institution_id, -1, 5);

        return [
            'currency'            => $currency,
            'finance_kpis'        => $kpis,
            'collection_summary'  => $collection,
            'payment_methods'     => $methods,
            'defaulters'          => $defaulters,
            'recent_transactions' => $transactions,
            'payroll_expense'     => $payroll_exp,
            'activity_pulse'      => $pulse,
        ];
    }

    /**
     * KPI Cards: Today's Collections, MTD, Outstanding Receivables, Overdue Defaulters.
     */
    private static function getFinanceKpis(mysqli $conn, int $institution_id): array {
        $today       = date('Y-m-d');
        $month_start = date('Y-m-01');
        $cutoff15    = date('Y-m-d', strtotime('-15 days'));

        // Today's collections
        $s1 = $conn->prepare(
            "SELECT COALESCE((SELECT SUM(amount) FROM fee_payments WHERE institution_id=? AND status='captured' AND payment_date=?),0)
                    - COALESCE((SELECT SUM(amount) FROM student_admission_refunds WHERE institution_id=? AND refund_date=?),0) AS amt,
                    (SELECT COUNT(*) FROM fee_payments WHERE institution_id=? AND status='captured' AND payment_date=?) AS cnt"
        );
        $s1->bind_param("isisis", $institution_id, $today, $institution_id, $today, $institution_id, $today);
        $s1->execute();
        $r1 = $s1->get_result()->fetch_assoc();
        $s1->close();

        // MTD collections
        $s2 = $conn->prepare(
            "SELECT COALESCE((SELECT SUM(amount) FROM fee_payments WHERE institution_id=? AND status='captured' AND payment_date>=? AND payment_date<=?),0)
                    - COALESCE((SELECT SUM(amount) FROM student_admission_refunds WHERE institution_id=? AND refund_date>=? AND refund_date<=?),0) AS amt,
                    (SELECT COUNT(*) FROM fee_payments WHERE institution_id=? AND status='captured' AND payment_date>=? AND payment_date<=?) AS cnt"
        );
        $s2->bind_param("issississ", $institution_id, $month_start, $today, $institution_id, $month_start, $today, $institution_id, $month_start, $today);
        $s2->execute();
        $r2 = $s2->get_result()->fetch_assoc();
        $s2->close();

        // Outstanding receivables (all-time for non-paid invoices)
        $s3 = $conn->prepare(
            "SELECT COALESCE(SUM(GREATEST(0, total_amount - paid_amount)),0) AS outstanding
             FROM fee_invoices
             WHERE institution_id=? AND status IN ('unpaid','partial','overdue')"
        );
        $s3->bind_param("i", $institution_id);
        $s3->execute();
        $r3 = $s3->get_result()->fetch_assoc();
        $s3->close();

        // Overdue defaulter count (>15 days past due_date)
        $s4 = $conn->prepare(
            "SELECT COUNT(*) AS cnt, COALESCE(SUM(total_amount - paid_amount),0) AS ovr_amt
             FROM fee_invoices
             WHERE institution_id=? AND status IN ('unpaid','partial','overdue') AND due_date<?"
        );
        $s4->bind_param("is", $institution_id, $cutoff15);
        $s4->execute();
        $r4 = $s4->get_result()->fetch_assoc();
        $s4->close();

        return [
            'today_amount'   => floatval($r1['amt'] ?? 0),
            'today_count'    => intval($r1['cnt'] ?? 0),
            'mtd_amount'     => floatval($r2['amt'] ?? 0),
            'mtd_count'      => intval($r2['cnt'] ?? 0),
            'outstanding'    => max(0, floatval($r3['outstanding'] ?? 0)),
            'overdue_count'  => intval($r4['cnt'] ?? 0),
            'overdue_amount' => floatval($r4['ovr_amt'] ?? 0),
        ];
    }

    /**
     * Billed vs Collected vs Outstanding for current calendar month.
     */
    private static function getFinanceCollectionSummary(mysqli $conn, int $institution_id): array {
        $month_start = date('Y-m-01');
        $today       = date('Y-m-d');
        $tomorrow    = date('Y-m-d', strtotime('+1 day'));

        $s1 = $conn->prepare(
            "SELECT COALESCE(SUM(total_amount),0) AS billed
             FROM fee_invoices
             WHERE institution_id=? AND created_at>=? AND created_at<?"
        );
        $s1->bind_param("iss", $institution_id, $month_start, $tomorrow);
        $s1->execute();
        $billed = floatval($s1->get_result()->fetch_assoc()['billed'] ?? 0);
        $s1->close();

        $s2 = $conn->prepare(
            "SELECT COALESCE((SELECT SUM(amount) FROM fee_payments WHERE institution_id=? AND status='captured' AND payment_date>=? AND payment_date<=?),0)
                    - COALESCE((SELECT SUM(amount) FROM student_admission_refunds WHERE institution_id=? AND refund_date>=? AND refund_date<=?),0) AS collected"
        );
        $s2->bind_param("ississ", $institution_id, $month_start, $today, $institution_id, $month_start, $today);
        $s2->execute();
        $collected = floatval($s2->get_result()->fetch_assoc()['collected'] ?? 0);
        $s2->close();

        return [
            'billed'      => $billed,
            'collected'   => $collected,
            'outstanding' => max(0, $billed - $collected),
            'month_label' => date('F Y'),
        ];
    }

    /**
     * Payment method distribution from captured fee_payments.
     */
    private static function getFinancePaymentMethods(mysqli $conn, int $institution_id): array {
        $stmt = $conn->prepare(
            "SELECT COALESCE(NULLIF(TRIM(payment_method),''),'Other') AS method,
                    COUNT(*) AS count,
                    COALESCE(SUM(amount),0) AS total_amount
             FROM fee_payments
             WHERE institution_id=? AND status='captured'
             GROUP BY COALESCE(NULLIF(TRIM(payment_method),''),'Other')
             ORDER BY total_amount DESC"
        );
        $stmt->bind_param("i", $institution_id);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    /**
     * Defaulter watchlist — top N students with outstanding overdue invoices.
     */
    private static function getFinanceDefaulters(mysqli $conn, int $institution_id, int $limit = 10): array {
        $cutoff = date('Y-m-d', strtotime('-15 days'));
        $stmt   = $conn->prepare(
            "SELECT
               fi.id                                                                           AS invoice_id,
               fi.student_id,
               fi.due_date,
               fi.total_amount,
               fi.paid_amount,
               fi.discount_amount,
               fi.status                                                                       AS invoice_status,
               fi.token,
               fi.consumer_number,
               GREATEST(0, fi.total_amount - fi.paid_amount) AS balance,
               DATEDIFF(CURDATE(), fi.due_date)                                                AS days_overdue,
               s.name       AS student_name,
               s.roll_no,
               s.class_name,
               s.phone
             FROM fee_invoices fi
             LEFT JOIN students s ON fi.student_id=s.id AND s.institution_id=fi.institution_id
             WHERE fi.institution_id=? AND fi.status IN ('unpaid','partial','overdue')
               AND fi.due_date<?
             ORDER BY balance DESC, fi.due_date ASC
             LIMIT ?"
        );
        $stmt->bind_param("isi", $institution_id, $cutoff, $limit);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    /**
     * Recent captured fee payments with student and collector name.
     */
    private static function getRecentFeeTransactions(mysqli $conn, int $institution_id, int $limit = 10): array {
        $stmt = $conn->prepare(
            "SELECT
               fp.id, fp.amount, fp.payment_method, fp.transaction_ref,
               fp.payment_date, fp.created_at, fp.invoice_id, fp.student_id,
               s.name      AS student_name,
               s.roll_no,
               s.class_name,
               u.name      AS recorded_by_name
             FROM fee_payments fp
             LEFT JOIN students s ON fp.student_id=s.id AND s.institution_id=fp.institution_id
             LEFT JOIN users    u ON fp.recorded_by=u.id AND u.institution_id=fp.institution_id
             WHERE fp.institution_id=? AND fp.status='captured'
             ORDER BY fp.created_at DESC
             LIMIT ?"
        );
        $stmt->bind_param("ii", $institution_id, $limit);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    /**
     * Payroll & Expense MTD summary.
     */
    private static function getFinancePayrollExpenseSummary(mysqli $conn, int $institution_id): array {
        $cur_month   = (int)date('n');
        $cur_year    = (int)date('Y');
        $month_start = date('Y-m-01');
        $today       = date('Y-m-d');

        $s1 = $conn->prepare(
            "SELECT status, COUNT(*) AS count, COALESCE(SUM(net_salary),0) AS total
             FROM staff_payroll
             WHERE institution_id=? AND month=? AND year=?
             GROUP BY status"
        );
        $s1->bind_param("iii", $institution_id, $cur_month, $cur_year);
        $s1->execute();
        $payroll_rows = $s1->get_result()->fetch_all(MYSQLI_ASSOC);
        $s1->close();

        $payroll = ['pending' => 0.0, 'paid' => 0.0, 'voided' => 0.0, 'total_records' => 0];
        foreach ($payroll_rows as $row) {
            if (isset($payroll[$row['status']])) {
                $payroll[$row['status']] = floatval($row['total']);
            }
            $payroll['total_records'] += intval($row['count']);
        }

        $s2 = $conn->prepare(
            "SELECT COALESCE(SUM(amount),0) AS total, COUNT(*) AS count
             FROM expenses
             WHERE institution_id=? AND expense_date>=? AND expense_date<=?"
        );
        $s2->bind_param("iss", $institution_id, $month_start, $today);
        $s2->execute();
        $exp_row = $s2->get_result()->fetch_assoc();
        $s2->close();

        return [
            'payroll'           => $payroll,
            'mtd_expenses'      => floatval($exp_row['total'] ?? 0),
            'mtd_expense_count' => intval($exp_row['count'] ?? 0),
        ];
    }


    // =========================================================================

    // =========================================================================
    // PHASE 4 — Admissions & Registration Dashboard Methods
    // =========================================================================

    /**
     * Helper to format relative time (e.g. 5m ago, 2h ago, 3d ago)
     */
    public static function formatTimeAgo(string $datetime): string {
        $ts = strtotime($datetime);
        if (!$ts) return 'recently';
        $diff = time() - $ts;
        if ($diff < 60) return 'Just now';
        if ($diff < 3600) return floor($diff / 60) . 'm ago';
        if ($diff < 86400) return floor($diff / 3600) . 'h ago';
        if ($diff < 604800) return floor($diff / 86400) . 'd ago';
        return date('M j', $ts);
    }

    /**
     * Top-level orchestrator for Admissions & Registration Dashboard
     */
    public static function getAdmissionsMetrics(mysqli $conn, int $institution_id, array $institution): array {
        require_once __DIR__ . '/AdmissionWorkflowReportService.php';

        // Resolve the academic intake independently from the public registration toggle.
        $activeSessObj = self::getActiveRegistrationSession($conn, $institution_id);
        $sessionId     = (int)($institution['active_session_id'] ?? 0);
        if ($sessionId < 1) {
            $sessionId = $activeSessObj ? (int)$activeSessObj['id'] : 0;
        }
        $sessionName   = $activeSessObj['session_name'] ?? ($institution['session_name'] ?? 'Active Campaign');
        $isRegOpen     = !empty($activeSessObj['is_registration_open']) || !empty($institution['is_registration_active']);

        $timezoneName = (string)($institution['timezone'] ?? 'Asia/Karachi');
        try {
            $timezone = new DateTimeZone($timezoneName);
        } catch (Throwable $e) {
            $timezone = new DateTimeZone('Asia/Karachi');
        }

        $snapshot = null;
        $snapshotError = null;
        if ($sessionId > 0) {
            try {
                $snapshot = (new AdmissionWorkflowReportService(
                    $conn,
                    $institution_id,
                    $sessionId,
                    $timezone
                ))->buildDashboardSnapshot();
                $sessionName = (string)($snapshot['session']['session_name'] ?? $sessionName);
            } catch (Throwable $e) {
                error_log('Admissions dashboard snapshot failed: ' . $e->getMessage());
                $snapshotError = 'Admission workflow data is temporarily unavailable.';
            }
        } else {
            $snapshotError = 'Create or activate an academic session to view admission operations.';
        }

        return [
            'registration_session'   => $activeSessObj,
            'session_id'             => $sessionId,
            'session_name'           => $sessionName,
            'is_registration_open'   => $isRegOpen,
            'admission_snapshot'     => $snapshot,
            'admission_snapshot_error' => $snapshotError,
            'currency'               => (string)($institution['currency_symbol'] ?? 'Rs.'),
        ];
    }

    /**
     * Determine active registration session for an institution
     */
    public static function getActiveRegistrationSession(mysqli $conn, int $institution_id): ?array {
        $stmt = $conn->prepare(
            "SELECT s.id, s.name as session_name, s.start_date, s.end_date, s.is_active, c.is_registration_open
             FROM academic_sessions s
             JOIN reg_session_configs c ON s.id = c.session_id
             WHERE s.institution_id = ? AND c.is_registration_open = 1
             ORDER BY s.id DESC LIMIT 1"
        );
        if ($stmt) {
            $stmt->bind_param("i", $institution_id);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) return $row;
        }

        $stmt2 = $conn->prepare("SELECT id, name as session_name, is_active FROM academic_sessions WHERE institution_id = ? AND is_active = 1 ORDER BY id DESC LIMIT 1");
        if ($stmt2) {
            $stmt2->bind_param("i", $institution_id);
            $stmt2->execute();
            $row2 = $stmt2->get_result()->fetch_assoc();
            $stmt2->close();
            if ($row2) return $row2;
        }

        $stmt3 = $conn->prepare("SELECT id, name as session_name FROM academic_sessions WHERE institution_id = ? ORDER BY id DESC LIMIT 1");
        if ($stmt3) {
            $stmt3->bind_param("i", $institution_id);
            $stmt3->execute();
            $row3 = $stmt3->get_result()->fetch_assoc();
            $stmt3->close();
            if ($row3) return $row3;
        }

        return null;
    }

    /**
     * 4-Column KPI Metrics for Admissions
     */
    public static function getAdmissionsKpis(mysqli $conn, int $institution_id, int $session_id = 0): array {
        $sql = "SELECT
                    COUNT(*) as total_apps,
                    COUNT(CASE WHEN s.status = 'pending' THEN 1 END) as pending_cnt,
                    COUNT(CASE WHEN s.status = 'approved' THEN 1 END) as approved_cnt,
                    COUNT(CASE WHEN s.status = 'rejected' THEN 1 END) as rejected_cnt
                FROM reg_submissions s
                JOIN academic_sessions sess ON s.session_id = sess.id
                WHERE sess.institution_id = ?";
        if ($session_id > 0) {
            $sql .= " AND s.session_id = ?";
            $stmt = $conn->prepare($sql);
            if ($stmt) $stmt->bind_param("ii", $institution_id, $session_id);
        } else {
            $stmt = $conn->prepare($sql);
            if ($stmt) $stmt->bind_param("i", $institution_id);
        }

        $totalApps = 0; $pending = 0; $approved = 0; $rejected = 0;
        if ($stmt) {
            $stmt->execute();
            $r = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($r) {
                $totalApps = (int)($r['total_apps'] ?? 0);
                $pending   = (int)($r['pending_cnt'] ?? 0);
                $approved  = (int)($r['approved_cnt'] ?? 0);
                $rejected  = (int)($r['rejected_cnt'] ?? 0);
            }
        }

        $convRate = $totalApps > 0 ? round(($approved / $totalApps) * 100, 1) : 0;

        return [
            'total_applications'   => $totalApps,
            'pending_review'       => $pending,
            'approved_count'       => $approved,
            'rejected_count'       => $rejected,
            'admit_cards_ready'    => $approved,
            'conversion_rate'      => $convRate
        ];
    }

    /**
     * Admissions Pipeline Funnel
     */
    public static function getAdmissionsPipelineFunnel(mysqli $conn, int $institution_id, int $session_id = 0): array {
        $kpis = self::getAdmissionsKpis($conn, $institution_id, $session_id);
        $total = $kpis['total_applications'];

        $stages = [
            [
                'label' => 'Total Applications',
                'count' => $kpis['total_applications'],
                'color' => 'primary',
                'icon'  => 'fa-file-signature'
            ],
            [
                'label' => 'Pending Verification',
                'count' => $kpis['pending_review'],
                'color' => 'warning',
                'icon'  => 'fa-user-clock'
            ],
            [
                'label' => 'Approved / Qualified',
                'count' => $kpis['approved_count'],
                'color' => 'success',
                'icon'  => 'fa-user-check'
            ],
            [
                'label' => 'Rejected',
                'count' => $kpis['rejected_count'],
                'color' => 'danger',
                'icon'  => 'fa-times-circle'
            ]
        ];

        return [
            'total'  => $total,
            'stages' => $stages
        ];
    }

    /**
     * Pending Review Queue
     */
    public static function getAdmissionsReviewQueue(mysqli $conn, int $institution_id, int $session_id = 0, int $limit = 10): array {
        $sql = "SELECT s.id, s.reference_id, s.status, s.payment_status, s.evaluation_score, s.created_at, sess.name as session_name
                FROM reg_submissions s
                JOIN academic_sessions sess ON s.session_id = sess.id
                WHERE sess.institution_id = ? AND s.status = 'pending'";
        if ($session_id > 0) {
            $sql .= " AND s.session_id = ? ORDER BY s.created_at DESC LIMIT ?";
            $stmt = $conn->prepare($sql);
            if ($stmt) $stmt->bind_param("iii", $institution_id, $session_id, $limit);
        } else {
            $sql .= " ORDER BY s.created_at DESC LIMIT ?";
            $stmt = $conn->prepare($sql);
            if ($stmt) $stmt->bind_param("ii", $institution_id, $limit);
        }

        $items = [];
        if ($stmt) {
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $subId = (int)$row['id'];

                // Fetch name and program from reg_submission_data
                $name = 'Applicant #' . $row['id'];
                $prog = 'General';

                $dstmt = $conn->prepare("SELECT field_name, field_value FROM reg_submission_data WHERE submission_id = ? AND field_name IN ('full_name', 'name', 'applicant_name', 'technology', 'tech', 'program', 'course', 'department')");
                if ($dstmt) {
                    $dstmt->bind_param("i", $subId);
                    $dstmt->execute();
                    $dres = $dstmt->get_result();
                    while ($drow = $dres->fetch_assoc()) {
                        $fn = strtolower($drow['field_name']);
                        if (in_array($fn, ['full_name', 'name', 'applicant_name']) && !empty($drow['field_value'])) {
                            $name = $drow['field_value'];
                        } elseif (in_array($fn, ['technology', 'tech', 'program', 'course', 'department']) && !empty($drow['field_value'])) {
                            $prog = $drow['field_value'];
                        }
                    }
                    $dstmt->close();
                }

                $timeAgo = self::formatTimeAgo($row['created_at']);

                $items[] = [
                    'id'               => $subId,
                    'reference_id'     => $row['reference_id'] ?: ('APP-' . $subId),
                    'applicant_name'   => $name,
                    'program'          => $prog,
                    'time_ago'         => $timeAgo,
                    'payment_status'   => $row['payment_status'] ?? 'N/A',
                    'evaluation_score' => $row['evaluation_score']
                ];
            }
            $stmt->close();
        }

        return $items;
    }

    /**
     * Program / Technology breakdown of applications
     */
    public static function getAdmissionsProgramBreakdown(mysqli $conn, int $institution_id, int $session_id = 0): array {
        $sql = "SELECT
                    COALESCE(NULLIF(TRIM(rd.field_value), ''), 'General Admission') as program_name,
                    COUNT(DISTINCT s.id) as applicant_count
                FROM reg_submissions s
                JOIN academic_sessions sess ON s.session_id = sess.id
                JOIN reg_submission_data rd ON rd.submission_id = s.id
                WHERE sess.institution_id = ?
                  AND rd.field_name IN ('technology', 'tech', 'program', 'course', 'department', 'major', 'class')";
        if ($session_id > 0) {
            $sql .= " AND s.session_id = ?";
            $stmt = $conn->prepare($sql . " GROUP BY COALESCE(NULLIF(TRIM(rd.field_value), ''), 'General Admission') ORDER BY applicant_count DESC LIMIT 8");
            if ($stmt) $stmt->bind_param("ii", $institution_id, $session_id);
        } else {
            $stmt = $conn->prepare($sql . " GROUP BY COALESCE(NULLIF(TRIM(rd.field_value), ''), 'General Admission') ORDER BY applicant_count DESC LIMIT 8");
            if ($stmt) $stmt->bind_param("i", $institution_id);
        }

        $programs = [];
        if ($stmt) {
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $programs[] = [
                    'program_name'    => $row['program_name'],
                    'department_name' => '',
                    'applicant_count' => (int)$row['applicant_count']
                ];
            }
            $stmt->close();
        }

        return $programs;
    }

    /**
     * Admit Card Builder Summary & Campaign Status
     */
    public static function getAdmissionsAdmitCardSummary(mysqli $conn, int $institution_id, int $session_id, array $institution): array {
        $isRegOpen = !empty($institution['is_registration_active']);
        $regFee    = floatval($institution['registration_fee'] ?? 0);
        $currency  = $institution['currency_symbol'] ?? 'Rs.';

        $cardTitle = 'ADMIT CARD';
        $subtitle  = 'Provisional Roll No Slip';

        $cstmt = $conn->prepare("SELECT card_title, subtitle FROM reg_admit_card_configs WHERE institution_id = ? LIMIT 1");
        if ($cstmt) {
            $cstmt->bind_param("i", $institution_id);
            $cstmt->execute();
            $cfgRow = $cstmt->get_result()->fetch_assoc();
            $cstmt->close();
            if ($cfgRow) {
                if (!empty($cfgRow['card_title'])) $cardTitle = $cfgRow['card_title'];
                if (!empty($cfgRow['subtitle']))   $subtitle  = $cfgRow['subtitle'];
            }
        }

        return [
            'is_registration_active' => $isRegOpen,
            'registration_fee'       => $regFee,
            'currency'               => $currency,
            'admit_card_config'      => [
                'card_title' => $cardTitle,
                'subtitle'   => $subtitle
            ]
        ];
    }
}
