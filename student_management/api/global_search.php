<?php
// Use ob_start to capture any stray output and discard it to ensure JSON validity
ob_start();

include(__DIR__ . '/../../connection/db_config.php');
require_once(__DIR__ . '/../../includes/session_config.php');
require_once(__DIR__ . '/../../includes/app_context.php');

// If search results are requested, we'll return JSON
if (!isset($_SESSION['user_id'])) {
    ob_end_clean();
    header('Content-Type: application/json');
    exit(json_encode(['error' => 'Unauthorized']));
}

if (($_SESSION['role'] ?? '') === 'student') {
    ob_end_clean();
    header('Content-Type: application/json');
    exit(json_encode(['error' => 'Forbidden']));
}

$rawQuery = trim($_GET['q'] ?? '');
if (strlen($rawQuery) < 2) {
    ob_end_clean();
    header('Content-Type: application/json');
    exit(json_encode([]));
}

$check = checkInstitutionApproval($conn);
$institution = $check['institution'] ?? [];
$institution_id = $institution['id'] ?? 0;
$active_session_id = $_SESSION['active_session_id'] ?? ($institution['active_session_id'] ?? 0);

// TECHNOLOGY ISOLATION: Get user context
$user_role = strtolower($_SESSION['role'] ?? 'staff');
$restricted_roles = ['teacher', 'staff', 'hod', 'coordinator'];
$is_restricted = in_array($user_role, $restricted_roles);

function globalSearchCanAny(array $permissions): bool {
    foreach ($permissions as $permission) {
        if (checkPermission($permission)) {
            return true;
        }
    }
    return false;
}

$is_admin_role = in_array($_SESSION['role'] ?? '', ['super_admin', 'owner', 'institution_admin', 'admin'], true);
$can_search_students = $is_admin_role || globalSearchCanAny(['students', 'attendance', 'performance', 'finance', 'fee_invoices', 'announcements', 'sms_monitoring']);
$can_search_staff = $is_admin_role || globalSearchCanAny(['staff_management']);
$can_search_finance = $is_admin_role || globalSearchCanAny(['finance', 'fee_invoices']);
$can_search_sms = $is_admin_role || globalSearchCanAny(['announcements', 'sms_monitoring']);

if (!$can_search_students && !$can_search_staff && !$can_search_finance && !$can_search_sms) {
    ob_end_clean();
    header('Content-Type: application/json');
    exit(json_encode([]));
}

// Fetch ALL assigned technologies for the user from pivot table
$user_tech_ids = [];
if (!empty($_SESSION['user_id'])) {
    $u_tech_res = $conn->query("SELECT technology_id FROM user_technologies WHERE user_id = " . intval($_SESSION['user_id']));
    while ($ut_row = $u_tech_res->fetch_assoc()) {
        $user_tech_ids[] = intval($ut_row['technology_id']);
    }
}

// Fallback to session tech if pivot is empty (legacy support)
if (empty($user_tech_ids) && isset($_SESSION['technology_id']) && $_SESSION['technology_id'] > 0) {
    $user_tech_ids[] = intval($_SESSION['technology_id']);
}

$results = [];

/**
 * 1. SMART INTENT DETECTION (NLP-lite)
 * "fee for anique", "attendance of 2026001", etc.
 */
$intent = null;
$searchTerm = $rawQuery;

$words = explode(' ', strtolower($rawQuery));
$intentKeys = [
    'fee' => ['fees', 'fee', 'invoice', 'pay', 'billing', 'challan'],
    'attendance' => ['attendance', 'absent', 'present', 'att'],
    'performance' => ['performance', 'marks', 'grades', 'result', 'report'],
    'profile' => ['profile', 'details', 'about', 'student'],
    'communication' => ['sms', 'message', 'text', 'whatsapp', 'logs', 'communication', 'alert']
];

foreach ($intentKeys as $key => $synonyms) {
    foreach ($synonyms as $syn) {
        if (in_array($syn, $words)) {
            $intent = $key;
            // Filter out the intent word from the search term
            $searchTerm = trim(str_ireplace($syn, '', $rawQuery));
            break 2;
        }
    }
}

$q = "%$searchTerm%";

/**
 * 2. STATIC MODULE DICTIONARY
 */
$modules = [
    ['key' => 'students', 'title' => 'Student Management', 'url' => 'students.php', 'icon' => 'ti ti-users', 'tags' => 'admissions registration students list profiles', 'permissions' => ['students']],
    ['key' => 'attendance', 'title' => 'Attendance Dashboard', 'url' => 'attendance.php', 'icon' => 'ti ti-calendar-time', 'tags' => 'mark attendance daily logs history reports records', 'permissions' => ['attendance']],
    ['key' => 'performance', 'title' => 'Performance Analytics', 'url' => 'performance.php', 'icon' => 'ti ti-chart-bar', 'tags' => 'reports grades metrics marks result exam', 'permissions' => ['performance']],
    ['key' => 'finance', 'title' => 'Fee Structures & Expenses', 'url' => 'fees.php', 'icon' => 'ti ti-cash', 'tags' => 'structures payments accounting finance expenses', 'permissions' => ['finance']],
    ['key' => 'fee_invoices', 'title' => 'Fee Invoices & Payments', 'url' => 'fee_invoices.php', 'icon' => 'ti ti-file-invoice', 'tags' => 'invoices payments challan billing finance accounting collect', 'permissions' => ['fee_invoices']],
    ['key' => 'academics', 'title' => 'Homework & Academics', 'url' => 'homework.php', 'icon' => 'ti ti-notebook', 'tags' => 'assignments tasks academics study notes', 'permissions' => ['homework']],
    ['key' => 'academics', 'title' => 'Quizzes & Online Exams', 'url' => 'quizzes.php', 'icon' => 'ti ti-clipboard-text', 'tags' => 'tests examinations academics paper mcqs', 'permissions' => ['quizzes']],
    ['key' => 'registration', 'title' => 'Online Registration Builder', 'url' => 'registration_builder.php', 'icon' => 'ti ti-user-plus', 'tags' => 'forms setup admissions online', 'permissions' => ['registration_form']],
    ['key' => 'builder', 'title' => 'ID & Admit Cards', 'url' => 'admit_card_builder.php', 'icon' => 'ti ti-id-badge', 'tags' => 'exams roll number identity badges cards identity admin', 'permissions' => ['admit_card_builder', 'id_card_builder']],
    ['key' => 'builder', 'title' => 'Bulk QR Generator', 'url' => 'qr_generator.php', 'icon' => 'ti ti-qrcode', 'tags' => 'bulk qr generator scan attendance cards admission students', 'permissions' => ['qr_generator']],
    ['key' => 'communication', 'title' => 'School Announcements', 'url' => 'announcements.php', 'icon' => 'ti ti-speakerphone', 'tags' => 'broadcast notice news general communication', 'permissions' => ['announcements']],
    ['key' => 'timetable', 'title' => 'Schedules & Timetables', 'url' => 'timetables.php', 'icon' => 'ti ti-calendar', 'tags' => 'slots schedule periods timing classes', 'permissions' => ['timetable', 'subjects']],
    ['key' => 'core_setup', 'title' => 'School Structure (Subjects/Classes)', 'url' => 'departments.php', 'icon' => 'ti ti-settings', 'tags' => 'setup organization departments classes sections subjects', 'permissions' => ['departments', 'manage_classes', 'subjects']],
    ['key' => 'staff_management', 'title' => 'Staff & User Management', 'url' => 'settings/staff_management.php', 'icon' => 'ti ti-users-group', 'tags' => 'teachers employees users password access permissions', 'permissions' => ['staff_management']],
];

// Add Modules if matching (and not in an intent search or intent matches "module")
if (!$intent || $intent === 'module') {
    foreach ($modules as $mod) {
        if (!$is_admin_role && !globalSearchCanAny($mod['permissions'])) {
            continue;
        }

        if (!in_array($mod['key'], ['staff_management', 'institution_profile', 'students', 'module_management', 'fee_invoices']) && !isModuleEnabled($mod['key'], $institution)) {
            continue;
        }

        $searchText = $mod['title'] . ' ' . $mod['tags'];
        if (stripos($searchText, $searchTerm) !== false) {
            $results[] = [
                'id'    => $mod['url'], // Use URL as ID for modules
                'type'  => 'module',
                'title' => $mod['title'],
                'url'   => $mod['url'],
                'icon'  => $mod['icon'],
                'meta'  => 'Quick Access'
            ];
        }
    }
}

/**
 * 3. DYNAMIC DATA SEARCH (With intent awareness)
 */

// A. SEARCH STUDENTS (Profiles, Performance, Attendance, SMS Intent)
if ($can_search_students) {
    // Search by name, roll_no, or parent_phone
    $sql = "SELECT id, name, roll_no, class_name, section, parent_phone, email FROM students WHERE (name LIKE ? OR roll_no LIKE ? OR parent_phone LIKE ? OR email LIKE ?) AND institution_id = ?";
    $params = [$q, $q, $q, $q, $institution_id];
    $types = "ssssi";

    if ($active_session_id > 0) {
        $sql .= " AND session_id = ?";
        $params[] = $active_session_id;
        $types .= "i";
    }

    if ($is_restricted && !empty($user_tech_ids)) {
        $sql .= " AND technology_id IN (" . implode(',', $user_tech_ids) . ")";
    } elseif ($is_restricted) {
        $sql .= " AND 1 = 0";
    }

    $sql .= " LIMIT 8";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $title = $row['name'];
            $url = 'student_performance_view.php?student_id=' . $row['id'];
            $icon = 'ti ti-school';
            $typeText = 'STUDENT';
            $meta = "Roll: " . $row['roll_no'] . " | " . $row['class_name'] . " (" . $row['section'] . ")";
            if (!empty($row['parent_phone'])) $meta .= " | Ph: " . $row['parent_phone'];
            if (!empty($row['email'])) $meta .= " | Email: " . $row['email'];

            // Adjust based on intent
            if ($intent === 'fee') {
                $title = "Collect Fee: " . $row['name'];
                $url = 'fee_invoices.php?q_inv=' . urlencode($row['roll_no']);
                $icon = 'ti ti-currency-dollar';
                $typeText = 'ACTION';
            } elseif ($intent === 'attendance') {
                $title = "Attendance: " . $row['name'];
                $url = 'attendance_records.php?q_student_id=' . $row['id'];
                $icon = 'ti ti-calendar-event';
                $typeText = 'ACTION';
            } elseif ($intent === 'communication' || (preg_match('/^\+?\d+$/', $searchTerm) && stripos($row['parent_phone'] ?? '', $searchTerm) !== false)) {
                $title = "SMS History: " . $row['name'];
                $url = 'sms_report.php?student_id=' . $row['id'];
                $icon = 'ti ti-message-2-share';
                $typeText = 'SMS REPORT';
            }

            $results[] = [
                'id'         => $row['id'],
                'student_id' => $row['id'],
                'type'       => strtolower($typeText),
                'title'      => $title,
                'url'        => $url,
                'icon'       => $icon,
                'meta'       => $meta,
                'phone'      => $row['parent_phone'] ?? '',
                'email'      => $row['email'] ?? ''
            ];
        }
        $stmt->close();
    }
}

// B. SEARCH STAFF (Name, Username, Phone)
if ($can_search_staff) {
    $sql = "SELECT id, name, username, phone, role, email FROM users WHERE institution_id = ? AND (name LIKE ? OR username LIKE ? OR phone LIKE ? OR email LIKE ?) AND role != 'student'";
    $params = [$institution_id, $q, $q, $q, $q];
    $types = "issss";

    if ($is_restricted && !empty($user_tech_ids)) {
        $sql .= " AND (technology_id IN (" . implode(',', $user_tech_ids) . ") OR role IN ('super_admin', 'owner', 'institution_admin'))";
    } elseif ($is_restricted) {
        $sql .= " AND 1 = 0";
    }

    $sql .= " LIMIT 5";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $icon = 'ti ti-user-star';
                if ($row['role'] === 'teacher') $icon = 'ti ti-presentation';
                
                $typeText = 'STAFF';
                $title = $row['name'];
                $url = 'settings/staff_profile.php?id=' . $row['id']; 
                $meta = ucfirst($row['role']) . " | @" . $row['username'];
                if (!empty($row['phone'])) $meta .= " | Ph: " . $row['phone'];
                if (!empty($row['email'])) $meta .= " | Email: " . $row['email'];

        // If phone match or communication intent
        if ($intent === 'communication' || (preg_match('/^\+?\d+$/', $searchTerm) && stripos($row['phone'] ?? '', $searchTerm) !== false)) {
            $title = "SMS History: " . $row['name'];
            $url = 'sms_report.php?phone=' . urlencode($row['phone']);
            $icon = 'ti ti-message-report';
            $typeText = 'SMS REPORT';
        }

        $results[] = [
            'id'    => $row['id'],
            'type'  => strtolower($typeText),
            'title' => $title,
            'url'   => $url,
            'icon'  => $icon,
            'meta'  => $meta
        ];
    }
    $stmt->close();
}
}

// C. SEARCH INVOICES (Finance Intent or specific IDs)
if ($can_search_finance && isModuleEnabled('finance', $institution) && (!$intent || $intent === 'fee')) {
    // If it's a numeric query, expand search to includes IDs exactly
    $sql = "SELECT i.id, s.name as student_name, i.status FROM fee_invoices i JOIN students s ON i.student_id = s.id WHERE (s.name LIKE ? OR s.roll_no LIKE ? OR CAST(i.id AS CHAR) LIKE ?) AND i.institution_id = ? AND i.session_id = ?";
    $params = [$q, $q, $q, $institution_id, $active_session_id];
    $types = "sssii";

    if ($is_restricted && !empty($user_tech_ids)) {
        $sql .= " AND s.technology_id IN (" . implode(',', $user_tech_ids) . ")";
    } elseif ($is_restricted) {
        $sql .= " AND 1 = 0";
    }

    $sql .= " LIMIT 5";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $results[] = [
                'id'    => $row['id'],
                'type'  => 'invoice',
                'title' => "Invoice #" . $row['id'],
                'url'   => 'fee_invoices.php?view_id=' . $row['id'],
                'icon'  => 'ti ti-receipt-2',
                'meta'  => "Student: " . $row['student_name'] . " (" . strtoupper($row['status']) . ")"
            ];
        }
        $stmt->close();
    }
}

// D. SEARCH SMS CONTENT (Grouped by recipient to avoid clutter)
// Using a subquery approach for strict SQL compatibility
if ($can_search_sms) {
    $stmt = $conn->prepare("
        SELECT s1.id, s1.message, s1.phone_number, s1.student_id, s1.status, s1.created_at,
               COALESCE(std.name, 'Staff/Guest') as recipient_name
        FROM sms_queue s1
        JOIN (
            SELECT MAX(id) as max_id
            FROM sms_queue
            WHERE institution_id = ? AND message LIKE ?
            GROUP BY COALESCE(student_id, 0), phone_number
        ) s2 ON s1.id = s2.max_id
        LEFT JOIN students std ON s1.student_id = std.id
        ORDER BY s1.created_at DESC
        LIMIT 5
    ");

    if ($stmt) {
        $stmt->bind_param("is", $institution_id, $q);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $url = "sms_report.php?phone=" . urlencode($row['phone_number']);
            if ($row['student_id'] > 0) {
                $url = "sms_report.php?student_id=" . $row['student_id'];
            }

            $msgSnippet = mb_substr(strip_tags($row['message']), 0, 40);
            if (mb_strlen($row['message']) > 40) $msgSnippet .= "...";

            $results[] = [
                'id'    => $row['student_id'] ?: $row['phone_number'],
                'type'  => 'sms',
                'title' => $row['recipient_name'],
                'url'   => $url,
                'icon'  => 'ti ti-messages',
                'meta'  => $msgSnippet . " (" . date('d M', strtotime($row['created_at'])) . ")"
            ];
        }
        $stmt->close();
    }
}

// Final output
ob_end_clean();
header('Content-Type: application/json');
echo json_encode($results);
?>
