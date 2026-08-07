<?php
ob_start();

header('Content-Type: application/json');

function shutdownHandler() {
    $error = error_get_last();
    if ($error !== NULL && $error['type'] === E_ERROR) {
        error_log("FATAL ERROR: " . print_r($error, true));
    }
}
register_shutdown_function('shutdownHandler');

try {
    require_once('../includes/session_config.php');
    
    if (!file_exists('../connection/db_config.php')) {
        throw new Exception('Database configuration not found.');
    }
    include('../connection/db_config.php');
    
    if (!file_exists('../includes/app_context.php')) {
         throw new Exception('Institution check file not found.');
    }
    require_once('../includes/app_context.php');

    if (!isset($_SESSION['user_id'])) {
        ob_clean(); echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit;
    }
    
    // CSRF check
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && (empty($_POST['csrf_token']) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']))) {
          error_log("ATT_DEBUG: CSRF Check FAILED. Sent: " . ($_POST['csrf_token'] ?? 'none') . " | Sess: " . ($_SESSION['csrf_token'] ?? 'none') . " | User=" . ($_SESSION['user_id'] ?? 'none') . " | Action=" . ($_POST['action'] ?? 'none'));
          ob_clean(); echo json_encode(['success' => false, 'message' => 'Invalid or missing CSRF token. Please refresh the page.']);
          exit;
    }

    $check = checkInstitutionApproval($conn);
    if (!$check['approved']) {
        ob_clean(); echo json_encode(['success' => false, 'message' => $check['message']]);
        exit;
    }
    
    // Set global institution for checkPermission
    $GLOBALS['institution'] = $check['institution'];
    
    if (!checkPermission('attendance')) {
        ob_clean(); echo json_encode(['success' => false, 'message' => 'Forbidden: Insufficient privileges']);
        exit;
    }

    require_once('../includes/student_security_helpers.php');

    $institution = $check['institution'];
    $institution_id = $institution['id'];
    $active_session_id = $institution['active_session_id'];
    $user_id = $_SESSION['user_id'];
    $action = $_POST['action'] ?? '';

    if (!empty($institution['timezone'])) {
        date_default_timezone_set($institution['timezone']);
        $now = new DateTime();
        $mins = $now->getOffset() / 60;
        $sgn = ($mins < 0 ? -1 : 1);
        $mins = abs($mins);
        $hrs = floor($mins / 60);
        $mins -= $hrs * 60;
        $offset = sprintf('%+d:%02d', $hrs*$sgn, $mins);
        $safe_offset = $conn->real_escape_string($offset);
        $conn->query("SET time_zone='$safe_offset'");
    }

    $validateDate = function($date) {
        if (empty($date)) return date('Y-m-d');
        $d = DateTime::createFromFormat('!Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date) throw new Exception('Invalid date format.');
        if ($d > new DateTime('today')) throw new Exception('Cannot process future dates.');
        return $date;
    };

    if ($action === 'create_session') {
        $rateCheck = checkRateLimit('attendance_qr_create', 10, 300);
        if (!$rateCheck['allowed']) {
            ob_clean(); echo json_encode(['success' => false, 'message' => 'Too many session creations. Please wait ' . $rateCheck['retry_after'] . 's.']);
            exit;
        }
        $class_name = $_POST['class_name'] ?? '';
        $section = $_POST['section'] ?? '';
        $subject_id = intval($_POST['subject_id'] ?? 0);
        $technology_id = intval($_POST['technology_id'] ?? 0);
        
        if (empty($class_name)) throw new Exception('Class name is required.');
        
        $token = bin2hex(random_bytes(16));
        
        $time_query = $conn->query("SELECT DATE_ADD(NOW(), INTERVAL 30 MINUTE) as exp");
        $time_row = $time_query->fetch_assoc();
        $expires_at = $time_row['exp'];
        
        $stmt = $conn->prepare("INSERT INTO attendance_sessions (institution_id, session_id, class_name, section, subject_id, technology_id, token, expires_at, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if (!$stmt) throw new Exception("Prepare failed: " . $conn->error);
        
        $stmt->bind_param("iisssissi", $institution_id, $active_session_id, $class_name, $section, $subject_id, $technology_id, $token, $expires_at, $user_id);
        
        if ($stmt->execute()) {
            $session_id = $conn->insert_id;
            $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http";
            // SECURE: Use server-defined host or carefully validated HTTP_HOST
            $host = $_SERVER['SERVER_NAME'] ?? $_SERVER['HTTP_HOST'];
            $qr_url = "$protocol://" . $host . dirname($_SERVER['PHP_SELF']) . "/mark_attendance_qr.php?token=" . $token;
            
            ob_clean(); echo json_encode([
                'success' => true, 
                'token' => $token,
                'qr_url' => $qr_url,
                'expires_at' => $expires_at
            ]);
        } else {
             throw new Exception("Execute failed: " . $stmt->error);
        }
        $stmt->close();


    } elseif ($action === 'get_active_qr_session') {
        $stmt = $conn->prepare("SELECT token, expires_at, class_name, section, subject_id, technology_id 
                                FROM attendance_sessions 
                                WHERE institution_id = ? AND created_by = ? AND expires_at > NOW() 
                                ORDER BY created_at DESC LIMIT 1");
        $stmt->bind_param("ii", $institution_id, $user_id);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        
        if ($res) {
            $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http";
            $qr_url = "$protocol://" . $_SERVER['HTTP_HOST'] . dirname($_SERVER['PHP_SELF']) . "/mark_attendance_qr.php?token=" . $res['token'];
            
            ob_clean(); echo json_encode([
                'success' => true,
                'token' => $res['token'],
                'qr_url' => $qr_url,
                'expires_at' => $res['expires_at'],
                'class_name' => $res['class_name'],
                'section' => $res['section'],
                'subject_id' => $res['subject_id'],
                'technology_id' => $res['technology_id']
            ]);
        } else {
            ob_clean(); echo json_encode(['success' => false, 'message' => 'No active session found']);
        }
        $stmt->close();

    } elseif ($action === 'stop_qr_session') {
        $stmt = $conn->prepare("UPDATE attendance_sessions SET expires_at = DATE_SUB(NOW(), INTERVAL 5 SECOND) WHERE created_by = ? AND institution_id = ? AND expires_at > NOW()");
        $stmt->bind_param("ii", $user_id, $institution_id);
        
        if ($stmt->execute()) {
            ob_clean(); echo json_encode(['success' => true, 'message' => 'Sessions stopped.']);
        } else {
            throw new Exception("Update failed: " . $conn->error);
        }
        $stmt->close();


    } elseif ($action === 'search_student') {
        $queryStr = trim($_POST['query'] ?? '');
        $class_name = $_POST['class_name'] ?? $_POST['class'] ?? ''; 
        $filterSection = trim($_POST['section'] ?? '');
        $tech_id = intval($_POST['technology_id'] ?? $_POST['technology'] ?? 0);
        if ($filterSection === 'All Sections') $filterSection = '';

        if (empty($queryStr) && empty($class_name)) {
            echo json_encode(['success' => false, 'message' => 'Please select a class or enter a search term.']);
            exit;
        }
        
        $searchTerm = "%$queryStr%";
        $search_date = $validateDate($_POST['date'] ?? date('Y-m-d'));
        $subject_id = intval($_POST['subject_id'] ?? 0);
        
        // OPTIMIZED: Use JOIN instead of subquery for massively better performance
        $sql = "SELECT s.id, s.name, s.roll_no, s.class_name, s.section, a.status as current_status
                FROM students s 
                LEFT JOIN attendance a ON a.student_id = s.id AND a.date = ? AND a.subject_id = ?
                WHERE s.institution_id = ? AND s.status = 'active'";
        
        $params = [$search_date, $subject_id, $institution_id];
        $types = "sii";

        if ($active_session_id != -1) {
            $sql .= " AND s.session_id = ?";
            $params[] = $active_session_id;
            $types .= "i";
        }
        
        if (!empty($queryStr)) {
            $strippedQuery = ltrim($queryStr, '0');
            if ($strippedQuery === '') $strippedQuery = '0'; 
            
            $sql .= " AND (s.name LIKE ? OR s.roll_no LIKE ? OR s.roll_no = ?)";
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $strippedQuery;
            $types .= "sss";
        }
        
        if (!empty($class_name)) { 
            $sql .= " AND s.class_name = ?";
            $params[] = $class_name;
            $types .= "s";
        }
        
        if (!empty($filterSection)) {
            $sql .= " AND s.section = ?";
            $params[] = $filterSection;
            $types .= "s";
        }

        if ($tech_id > 0) {
            $sql .= " AND s.technology_id = ?";
            $params[] = $tech_id;
            $types .= "i";
        }
        
        $sql .= " ORDER BY s.class_name, s.roll_no, s.name ASC LIMIT 1000";
        
        $bg_stmt = $conn->prepare($sql);
        if (!$bg_stmt) {
             ob_clean(); echo json_encode(['success' => false, 'message' => 'Prepare failed: ' . $conn->error]);
             exit;
        }

        $bg_stmt->bind_param($types, ...$params);
        $bg_stmt->execute();
        $res = $bg_stmt->get_result();
        
        $results = [];
        while($row = $res->fetch_assoc()) {
            $results[] = $row;
        }
        
        echo json_encode(['success' => true, 'students' => $results]);
        exit;
        
    } elseif ($action === 'mark_individual') {
        $rateCheck = checkRateLimit('attendance_mark_ind', 100, 60);
        if (!$rateCheck['allowed']) {
            ob_clean(); echo json_encode(['success' => false, 'message' => 'Action blocked: Too many requests.']);
            exit;
        }
        $student_id = intval($_POST['student_id'] ?? 0);
        $status = $_POST['status'] ?? 'present';
        // VALIDATE status
        $allowed_statuses = ['present', 'absent', 'late', 'excused'];
        if (!in_array($status, $allowed_statuses)) $status = 'present';
        
        $remarks = $_POST['remarks'] ?? '';
        $date = $validateDate($_POST['date'] ?? date('Y-m-d'));
        $subject_id = intval($_POST['subject_id'] ?? 0);
        
        if(!$student_id) {
            echo json_encode(['success' => false, 'message' => 'Invalid ID']);
            exit;
        }
        
        $check_stmt = $conn->prepare("SELECT class_name, section FROM students WHERE id = ? AND institution_id = ? AND (session_id = ? OR ? = -1)");
        $check_stmt->bind_param("iiii", $student_id, $institution_id, $active_session_id, $active_session_id);
        $check_stmt->execute();
        $sdata = $check_stmt->get_result()->fetch_assoc();
        
        if(!$sdata) {
             echo json_encode(['success' => false, 'message' => 'Student not found']);
             exit;
        }
        
        $check_in_time = ($status === 'present' || $status === 'late') ? date('H:i:s') : null;
        
        $stmt = $conn->prepare("INSERT INTO attendance (institution_id, session_id, class_name, section, student_id, date, subject_id, status, check_in_time, marked_by, remarks) 
                               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                               ON DUPLICATE KEY UPDATE 
                               status = VALUES(status), 
                               check_in_time = VALUES(check_in_time),
                               marked_by = VALUES(marked_by),
                               remarks = VALUES(remarks)");
                               
        $stmt->bind_param("iissisissis", 
            $institution_id, 
            $active_session_id,
            $sdata['class_name'], 
            $sdata['section'], 
            $student_id, 
            $date, 
            $subject_id,
            $status, 
            $check_in_time, 
            $user_id, 
            $remarks
        );
        
        if($stmt->execute()) {
             ob_clean(); echo json_encode(['success' => true, 'new_status' => $status]);
        } else {
             ob_clean(); echo json_encode(['success' => false, 'message' => $conn->error]);
        }

    } elseif ($action === 'get_daily_stats') {
        $date = $_POST['date'] ?? date('Y-m-d');
        $subject_id = intval($_POST['subject_id'] ?? 0);
        $class_name = $_POST['class_name'] ?? $_POST['class'] ?? '';
        $section = $_POST['section'] ?? '';
        $tech_id = intval($_POST['technology_id'] ?? $_POST['technology'] ?? 0);
        $mode = $_POST['mode'] ?? ''; // 'individual', 'manual', 'qr'
        
        $stats_query = "SELECT 
            COUNT(DISTINCT s.id) as total,
            SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as present,
            SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) as absent,
            SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as late,
            SUM(CASE WHEN a.status = 'excused' THEN 1 ELSE 0 END) as excused
            FROM students s
            LEFT JOIN attendance a ON a.student_id = s.id AND a.date = ? AND a.subject_id = ? AND a.institution_id = ? AND (a.session_id = ? OR ? = -1)
            WHERE s.institution_id = ? AND s.status = 'active' AND (s.session_id = ? OR ? = -1)";
            
        $params = [$date, $subject_id, $institution_id];
        $types = "sii";

        if ($tech_id > 0) {
            $stats_query .= " AND s.technology_id = ?";
            $params[] = $tech_id;
            $types .= "i";
        }
        


        if ($active_session_id != -1) {
            $stats_query .= " AND s.session_id = ?";
            $params[] = $active_session_id;
            $types .= "i";
        }
        
        if (!empty($class_name)) {
            $stats_query .= " AND s.class_name = ?";
            $params[] = $class_name;
            $types .= "s";
        }
        
        if (!empty($section)) {
            $stats_query .= " AND s.section = ?";
            $params[] = $section;
            $types .= "s";
        }
            
        $stmt = $conn->prepare($stats_query);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $stats = $stmt->get_result()->fetch_assoc();
        
        // Also fetch Class Total to show as 'Total' in UI
        $class_total = 0;
        if (!empty($class_name)) {
            $total_q = "SELECT COUNT(*) as total FROM students WHERE institution_id = ? AND class_name = ? AND status='active'";
            $t_params = [$institution_id, $class_name];
            $t_types = "is";
            if(!empty($section)) {
                $total_q .= " AND section = ?";
                $t_params[] = $section;
                $t_types .= "s";
            }
            if($active_session_id != -1) {
                $total_q .= " AND session_id = ?";
                $t_params[] = $active_session_id;
                $t_types .= "i";
            }
            if($tech_id > 0) {
                $total_q .= " AND technology_id = ?";
                $t_params[] = $tech_id;
                $t_types .= "i";
            }
            $t_stmt = $conn->prepare($total_q);
            $t_stmt->bind_param($t_types, ...$t_params);
            $t_stmt->execute();
            $class_total = $t_stmt->get_result()->fetch_assoc()['total'];
        }
        
        $stats['total'] = $class_total ?: ($stats['total'] ?? 0);
        $stats['remaining'] = max(0, $stats['total'] - ($stats['present'] + $stats['absent'] + $stats['late'] + $stats['excused']));
        
        ob_clean(); echo json_encode(['success' => true, 'stats' => $stats]);
        
    } elseif ($action === 'get_subjects') {
        // PLAN RESTRICTION REMOVED

        $class_name = $_POST['class_name'] ?? '';
        $section    = trim($_POST['section'] ?? '');
        if ($section === 'All Sections') $section = '';
        $day_of_week = $_POST['day_of_week'] ?? '';
        $tech_id = intval($_POST['technology_id'] ?? $_POST['technology'] ?? 0);

        if (empty($class_name)) {
            error_log("ATT_DEBUG: get_subjects called with empty class_name");
            ob_clean(); echo json_encode(['success' => true, 'subjects' => []]);
            exit;
        }
        error_log("ATT_DEBUG: get_subjects class=$class_name, section=$section, tech=$tech_id, day=$day_of_week, inst=$institution_id");

        // SMART FILTER: Only show subjects that are in the timetable for THIS DAY/SECTION
        if (!empty($day_of_week)) {
            $sql = "SELECT DISTINCT s.id, s.subject_name 
                    FROM subjects s
                    JOIN timetables t ON s.id = t.subject_id
                    WHERE s.institution_id = ? 
                      AND s.class_name = ? 
                      AND (t.day_of_week = ? OR t.day_of_week = 'All')
                      AND t.is_break = 0";
            
            $params = [$institution_id, $class_name, $day_of_week];
            $types  = "iss";

            if (!empty($section)) {
                $sql .= " AND (t.section = ? OR t.section IS NULL OR t.section = '' OR t.section = 'All')";
                $params[] = $section;
                $types .= "s";
            }
            if ($tech_id > 0) {
                // IMPORTANT: Show specific technology subjects OR general subjects (tech_id=0/NULL/undefined)
                $sql .= " AND (t.technology_id = ? OR s.technology_id = ? OR t.technology_id = 0 OR t.technology_id IS NULL OR s.technology_id = 0 OR s.technology_id IS NULL)";
                $params[] = $tech_id;
                $params[] = $tech_id;
                $types .= "ii";
            }

            $sql .= " ORDER BY s.subject_name";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param($types, ...$params);
        } else {
            // Fallback to all subjects for this class if no day provided
            $sql = "SELECT id, subject_name FROM subjects WHERE institution_id = ? AND class_name = ?";
            $params = [$institution_id, $class_name];
            $types = "is";

            if (!empty($section)) {
                $sql .= " AND (section = ? OR section IS NULL OR section = '' OR section = 'All')";
                $params[] = $section;
                $types .= "s";
            }
            if ($tech_id > 0) {
                 // Inclusive matching: specific technology + general subjects
                $sql .= " AND (technology_id = ? OR technology_id = 0 OR technology_id IS NULL)";
                $params[] = $tech_id;
                $types .= "i";
            }

            $sql .= " ORDER BY subject_name";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param($types, ...$params);
        }

        $subjects = [];

        if ($stmt && $stmt->execute()) {
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $subjects[] = $row;
            }
            $stmt->close();
        }


        
        ob_clean(); 
        error_log("ATT_DEBUG: get_subjects returning " . count($subjects) . " subjects");
        echo json_encode(['success' => true, 'subjects' => $subjects]);
        exit;

    } elseif ($action === 'get_session_stats') {
        $token = $_POST['token'] ?? '';
        
        // 1. Find the Session
        $stmt = $conn->prepare("SELECT class_name, section, subject_id FROM attendance_sessions WHERE token = ? AND institution_id = ?");
        $stmt->bind_param("si", $token, $institution_id);
        $stmt->execute();
        $sess = $stmt->get_result()->fetch_assoc();
        
        if(!$sess) {
            ob_clean(); echo json_encode(['success' => false, 'message' => 'Invalid or Expired Session']);
            exit;
        }
        
        $date = date('Y-m-d');
        $subject_id = $sess['subject_id'];
        $class_name = $sess['class_name'];
        $section_filter = $sess['section'];

        // 2. Build the Attendance Query
        // We use s.section (Student's section) as the source of truth if a filter exists
        if (!empty($section_filter) && $section_filter !== 'All Sections') {
            $q = "SELECT s.name, s.roll_no, TIME_FORMAT(a.check_in_time, '%h:%i %p') as check_in_time 
                  FROM attendance a 
                  JOIN students s ON a.student_id = s.id 
                  WHERE a.date = ? 
                  AND a.subject_id = ? 
                  AND a.class_name = ? 
                  AND s.section = ? 
                  AND a.status = 'present' 
                  AND a.institution_id = ? 
                  ORDER BY a.check_in_time DESC LIMIT 50";
            $stmt2 = $conn->prepare($q);
            $stmt2->bind_param("sissi", $date, $subject_id, $class_name, $section_filter, $institution_id);
        } else {
            $q = "SELECT s.name, s.roll_no, TIME_FORMAT(a.check_in_time, '%h:%i %p') as check_in_time 
                  FROM attendance a 
                  JOIN students s ON a.student_id = s.id 
                  WHERE a.date = ? 
                  AND a.subject_id = ? 
                  AND a.class_name = ? 
                  AND a.status = 'present' 
                  AND a.institution_id = ? 
                  ORDER BY a.check_in_time DESC LIMIT 50";
            $stmt2 = $conn->prepare($q);
            $stmt2->bind_param("sisi", $date, $subject_id, $class_name, $institution_id);
        }

        if (!$stmt2) {
            ob_clean(); echo json_encode(['success' => false, 'message' => 'Query Prep Failed: ' . $conn->error]);
            exit;
        }

        $stmt2->execute();
        $res = $stmt2->get_result();
        
        $students = [];
        while($row = $res->fetch_assoc()) {
            $students[] = $row;
        }

        // 3. Fetch Overall Stats for the Summary Sidebar
        $stats_q = "SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present,
            SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent,
            SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late,
            SUM(CASE WHEN status = 'excused' THEN 1 ELSE 0 END) as excused
            FROM attendance 
            WHERE date = ? AND subject_id = ? AND institution_id = ? AND class_name = ? AND (session_id = ? OR ? = -1)";
        $st_stmt = $conn->prepare($stats_q);
        $st_stmt->bind_param("sisiii", $date, $subject_id, $institution_id, $class_name, $active_session_id, $active_session_id);
        $st_stmt->execute();
        $overall_stats = $st_stmt->get_result()->fetch_assoc();
        
        // Also fetch Class Total for this specific class
        $class_total = 0;
        $total_q = "SELECT COUNT(*) as total FROM students WHERE institution_id = ? AND class_name = ? AND status='active'";
        $t_params = [$institution_id, $class_name];
        $t_types = "is";
        if(!empty($section_filter)) {
            $total_q .= " AND section = ?";
            $t_params[] = $section_filter;
            $t_types .= "s";
        }
        if($active_session_id != -1) {
            $total_q .= " AND session_id = ?";
            $t_params[] = $active_session_id;
            $t_types .= "i";
        }
        $t_stmt = $conn->prepare($total_q);
        $t_stmt->bind_param($t_types, ...$t_params);
        $t_stmt->execute();
        $class_total = $t_stmt->get_result()->fetch_assoc()['total'];
        
        $overall_stats['total'] = $class_total ?: ($overall_stats['total'] ?? 0);
        $overall_stats['remaining'] = max(0, $overall_stats['total'] - ($overall_stats['present'] + $overall_stats['absent'] + $overall_stats['late'] + $overall_stats['excused']));
        
        ob_clean(); echo json_encode([
            'success' => true, 
            'count' => count($students), 
            'students' => $students,
            'stats' => $overall_stats 
        ]);
        exit;

    } else if ($action === 'get_attendance_history') {
        // Default to very wide range if dates aren't provided, to let session_id do the heavy lifting
        $start_date = !empty($_POST['start_date']) ? $_POST['start_date'] : '2000-01-01';
        $end_date = !empty($_POST['end_date']) ? $_POST['end_date'] : '2050-12-31';
        $subject_id = intval($_POST['subject_id'] ?? 0);
        $class_name = $_POST['class_name'] ?? '';
        $section = $_POST['section'] ?? '';
        $tech_id = intval($_POST['technology_id'] ?? $_POST['technology'] ?? 0);
        $student_id = intval($_POST['student_id'] ?? 0);

        // 1. Fetch History List
        $history_where = "a.institution_id = ? AND a.date BETWEEN ? AND ?";
        $history_params = [$institution_id, $start_date, $end_date];
        $history_types = "iss";
        
        // SESSION FILTER (Respect Global Session)
        $session_id = $check['institution']['active_session_id'] ?? 0;
        if ($session_id > 0) {
            $history_where .= " AND a.session_id = ?";
            $history_params[] = $session_id;
            $history_types .= "i";
        }

        if ($subject_id > 0) {
            $history_where .= " AND a.subject_id = ?";
            $history_params[] = $subject_id;
            $history_types .= "i";
        }
        if (!empty($class_name)) {
            $history_where .= " AND a.class_name = ?";
            $history_params[] = $class_name;
            $history_types .= "s";
        }
        if (!empty($section)) {
            $history_where .= " AND a.section = ?";
            $history_params[] = $section;
            $history_types .= "s";
        }
        if ($student_id > 0) {
            $history_where .= " AND a.student_id = ?";
            $history_params[] = $student_id;
            $history_types .= "i";
        }
        if ($tech_id > 0) {
            $history_where .= " AND s.technology_id = ?";
            $history_params[] = $tech_id;
            $history_types .= "i";
        }

        $query = "SELECT 
                    a.date, 
                    GROUP_CONCAT(DISTINCT COALESCE(sub.subject_name, 'General Attendance') SEPARATOR ', ') as subject_name,
                    a.class_name, 
                    a.section,
                    SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as present,
                    SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) as absent,
                    SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as late,
                    TIME_FORMAT(MIN(a.check_in_time), '%h:%i %p') as time,
                    COALESCE(MAX(u.name), 'System') as creator
                  FROM attendance a
                  JOIN students s ON a.student_id = s.id
                  LEFT JOIN subjects sub ON a.subject_id = sub.id
                  LEFT JOIN users u ON a.marked_by = u.id
                  WHERE $history_where 
                  GROUP BY a.date, a.class_name, IFNULL(a.section, '')
                  ORDER BY a.date DESC, MIN(a.check_in_time) DESC LIMIT 500";
        
        $stmt = $conn->prepare($query);
        if (!empty($history_params)) {
            $stmt->bind_param($history_types, ...$history_params);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        $history = [];
        if ($res) {
            while($row = $res->fetch_assoc()) {
                $history[] = $row;
            }
        }

        // 2. Fetch Aggregated Stats (Pulse)
        $stats_query = "SELECT 
                            SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as total_present,
                            SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) as total_absent,
                            SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as total_late,
                            COUNT(*) as total_records
                        FROM attendance a
                        JOIN students s ON a.student_id = s.id
                        WHERE $history_where";
        
        $stmt = $conn->prepare($stats_query);
        if (!empty($history_params)) {
            $stmt->bind_param($history_types, ...$history_params);
        }
        $stmt->execute();
        $stats_row = $stmt->get_result()->fetch_assoc() ?: ['total_present'=>0, 'total_absent'=>0, 'total_late'=>0, 'total_records'=>0];

        // Session count subquery
        $sess_query = "SELECT COUNT(*) as total_sessions FROM (
                            SELECT 1 FROM attendance a 
                            JOIN students s ON a.student_id = s.id
                            WHERE $history_where GROUP BY a.date, a.class_name, IFNULL(a.section, '')
                        ) as t";
        $stmt = $conn->prepare($sess_query);
        if (!empty($history_params)) {
            $stmt->bind_param($history_types, ...$history_params);
        }
        $stmt->execute();
        $sess_res = $stmt->get_result();
        $total_sessions = ($sess_res && $row = $sess_res->fetch_assoc()) ? $row['total_sessions'] : 0;

        $avg_attendance = $stats_row['total_records'] > 0 ? round(($stats_row['total_present'] / $stats_row['total_records']) * 100) : 0;
        $punctuality = ($stats_row['total_present'] + $stats_row['total_late']) > 0 ? round(($stats_row['total_present'] / ($stats_row['total_present'] + $stats_row['total_late'])) * 100) : 0;

        // At-Risk Calculation
        $risk_query = "SELECT a.student_id
                       FROM attendance a
                       JOIN students s ON a.student_id = s.id
                       WHERE $history_where
                       GROUP BY a.student_id
                       HAVING (SUM(CASE WHEN a.status IN ('present', 'late', 'excused') THEN 1 ELSE 0 END) / COUNT(*)) < 0.75";
        $stmt = $conn->prepare($risk_query);
        if (!empty($history_params)) {
            $stmt->bind_param($history_types, ...$history_params);
        }
        $stmt->execute();
        $at_risk_res = $stmt->get_result();
        $at_risk_count = $at_risk_res ? $at_risk_res->num_rows : 0;
        $stmt->close();

        if (ob_get_level() > 0) ob_clean(); echo json_encode([
            'success' => true,
            'history' => $history,
            'stats' => [
                'avg_attendance' => $avg_attendance,
                'total_sessions' => $total_sessions,
                'punctuality' => $punctuality,
                'at_risk' => $at_risk_count
            ]
        ]);
        exit;

    } else if ($action === 'get_attendance_details') {
        $date = $validateDate($_POST['date'] ?? '');
        $class_name = $_POST['class_name'] ?? '';
        $section = $_POST['section'] ?? '';
        $tech_id = intval($_POST['technology_id'] ?? $_POST['technology'] ?? 0);

        $query = "SELECT s.name, s.roll_no, a.status, TIME_FORMAT(a.check_in_time, '%h:%i %p') as check_in_time,
                         COALESCE(sub.subject_name, 'General Attendance') as subject_name
                  FROM attendance a
                  JOIN students s ON a.student_id = s.id
                  LEFT JOIN subjects sub ON a.subject_id = sub.id
                  WHERE a.date = ? 
                    AND a.class_name = ? 
                    AND a.institution_id = ?";
        
        $params = [$date, $class_name, $institution_id];
        $types = 'ssi';

        if (!empty($section)) {
            $query .= " AND a.section = ?";
            $params[] = $section;
            $types .= 's';
        } else {
            $query .= " AND (a.section IS NULL OR a.section = '')";
        }

        if ($tech_id > 0) {
            $query .= " AND s.technology_id = ?";
            $params[] = $tech_id;
            $types .= 'i';
        }

        if ($institution['active_session_id'] > 0) {
            $query .= " AND a.session_id = ?";
            $params[] = $institution['active_session_id'];
            $types .= 'i';
        }

        $query .= " ORDER BY s.name ASC, a.check_in_time ASC";

        $stmt = $conn->prepare($query);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        $students = [];
        if ($res) {
            while($row = $res->fetch_assoc()) {
                $students[] = $row;
            }
        }

        ob_clean(); echo json_encode(['success' => true, 'students' => $students]);
        exit;

    } else if ($action === 'mark_remaining_absent') {
        $rateCheck = checkRateLimit('attendance_bulk_absent', 5, 300);
        if (!$rateCheck['allowed']) {
            ob_clean(); echo json_encode(['success' => false, 'message' => 'Too many bulk actions. Please wait ' . $rateCheck['retry_after'] . 's.']);
            exit;
        }
        $date = $_POST['date'] ?? date('Y-m-d');
        $subject_id = intval($_POST['subject_id'] ?? 0);
        $class_name = $_POST['class_name'] ?? '';
        $section = $_POST['section'] ?? '';
        $tech_id = intval($_POST['technology_id'] ?? $_POST['technology'] ?? 0);
        $mode = $_POST['mode'] ?? 'Manual Mode'; // Determine remarks tag

        if (empty($class_name)) {
            throw new Exception('Class name is required to mark remaining students.');
        }

        // Sub-Logic: Find students of this class who ARE NOT in the attendance table for this date/subject
        $check_in_time = null;
        $status = 'absent';
        
        $insert_query = "INSERT INTO attendance (institution_id, session_id, class_name, section, student_id, date, subject_id, status, check_in_time, marked_by, remarks)
                         SELECT ?, ?, ?, s.section, s.id, ?, ?, ?, ?, ?, ?
                         FROM students s
                         WHERE s.institution_id = ? 
                           AND s.class_name = ? 
                           " . (!empty($section) ? " AND s.section = ?" : "") . "
                           AND s.status = 'active'
                           " . ($tech_id > 0 ? " AND s.technology_id = ?" : "") . "
                           " . ($active_session_id != -1 ? " AND s.session_id = ?" : "") . "
                           AND s.id NOT IN (
                               SELECT student_id FROM attendance 
                               WHERE date = ? AND subject_id = ? AND institution_id = ? AND (session_id = ? OR ? = -1)
                           )";
        
        $stmt = $conn->prepare($insert_query);
        
        // Initial params for SELECT and WHERE clause (up to class_name)
        $params = [$institution_id, $active_session_id, $class_name, $date, $subject_id, $status, $check_in_time, $user_id, $mode, $institution_id, $class_name];
        $types = "iississsisi"; // Corrected: s for date, s for status, s for check_in_time, i for uid, s for remarks...
        // Let's re-verify: inst(i), sess(i), cls(s), date(s), subj(i), stat(s), cit(s), uid(i), remarks(s), inst(i), cls(s)
        // 1:i, 2:i, 3:s, 4:s, 5:i, 6:s, 7:s, 8:i, 9:s, 10:i, 11:s
        $types = "iississsisi"; // Wait, 8:i, 9:s, 10:i, 11:s -> i,s,i,s NOT s,i,s,i
        $types = "iississisis"; // Corrected count and positions
        // 1:i (inst), 2:i (sess), 3:s (cls), 4:s (date), 5:i (subj), 6:s (stat), 7:s (cit), 8:i (uid), 9:s (remarks), 10:i (inst), 11:s (cls)
        
        if (!empty($section)) {
            $params[] = $section;
            $types .= "s";
        }
        
        if ($tech_id > 0) {
            $params[] = $tech_id;
            $types .= "i";
        }
        
        if ($active_session_id != -1) {
            $params[] = $active_session_id;
            $types .= "i";
        }
        
        // Subquery parameters
        $params[] = $date;
        $params[] = $subject_id;
        $params[] = $institution_id;
        $params[] = $active_session_id;
        $params[] = $active_session_id;
        $types .= "siiii";

        $stmt->bind_param($types, ...$params);
        
        if ($stmt->execute()) {
            $affected = $stmt->affected_rows;
            ob_clean(); echo json_encode(['success' => true, 'message' => "Marked $affected remaining student(s) as absent.", 'affected' => $affected]);
        } else {
            throw new Exception("Bulk marking failed: " . $conn->error);
        }
        $stmt->close();

    } else if ($action === 'get_unmarked_count') {
        $date = $_POST['date'] ?? date('Y-m-d');
        $subject_id = intval($_POST['subject_id'] ?? 0);
        $class_name = $_POST['class_name'] ?? $_POST['class'] ?? '';
        $section = $_POST['section'] ?? '';
        $tech_id = intval($_POST['technology_id'] ?? $_POST['technology'] ?? 0);

        if (empty($class_name)) {
            ob_clean(); echo json_encode(['success' => false, 'message' => 'Class name required']);
            exit;
        }

        $query = "SELECT COUNT(*) as unmarked_count
                  FROM students s
                  WHERE s.institution_id = ? 
                    AND s.class_name = ? 
                    " . (!empty($section) ? " AND s.section = ?" : "") . "
                    AND s.status = 'active'
                    " . ($tech_id > 0 ? " AND s.technology_id = ?" : "") . "
                    " . ($active_session_id != -1 ? " AND s.session_id = ?" : "") . "
                    AND s.id NOT IN (
                        SELECT student_id FROM attendance 
                        WHERE date = ? AND subject_id = ? AND institution_id = ?
                    )";
        
        $stmt = $conn->prepare($query);
        $params = [$institution_id, $class_name];
        $types = "is";

        if (!empty($section)) {
            $params[] = $section;
            $types .= "s";
        }
        if ($tech_id > 0) {
            $params[] = $tech_id;
            $types .= "i";
        }
        if ($active_session_id != -1) {
            $params[] = $active_session_id;
            $types .= "i";
        }
        
        // Subquery params (Order matches WHERE clause structure)
        $params[] = $date;
        $params[] = $subject_id;
        $params[] = $institution_id;
        $types .= "sii";

        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        
        ob_clean(); echo json_encode(['success' => true, 'count' => $res['unmarked_count']]);
        $stmt->close();
    } elseif ($action === 'validate_multi_rolls') {
        $rateCheck = checkRateLimit('attendance_bulk_validate', 20, 60);
        if (!$rateCheck['allowed']) {
            ob_clean(); echo json_encode(['success' => false, 'message' => 'Validation speed limit reached. Wait ' . $rateCheck['retry_after'] . 's.']);
            exit;
        }

        $rollsStr = $_POST['rolls'] ?? '';
        $rollsStr = preg_replace('/[^a-zA-Z0-9\-\/, ]/', '', $rollsStr); // Allow alphanumeric, hyphen, slash, comma, space
        
        $class_name = $_POST['class_name'] ?? $_POST['class'] ?? '';
        $section = $_POST['section'] ?? $_POST['section_name'] ?? '';

        if (empty($rollsStr)) {
            echo json_encode(['success' => false, 'message' => 'No roll numbers provided.']);
            exit;
        }

        $rolls = array_map('trim', explode(',', $rollsStr));
        $rolls = array_values(array_unique(array_filter($rolls)));
        
        if (count($rolls) > 50) {
             echo json_encode(['success' => false, 'message' => 'Maximum 50 roll numbers allowed at a time.']);
             exit;
        }

        $results = [];
        foreach ($rolls as $roll) {
            $strippedRoll = ltrim($roll, '0');
            if ($strippedRoll === '') $strippedRoll = '0';

            $q = "SELECT id, name, roll_no, section, class_name FROM students 
                  WHERE institution_id = ? AND (roll_no = ? OR roll_no = ?) AND status = 'active'";
            $params = [$institution_id, $roll, $strippedRoll];
            $types = "iss";

            if (!empty($class_name)) {
                $q .= " AND class_name = ?";
                $params[] = $class_name;
                $types .= "s";
            }

            if (!empty($section)) {
                $q .= " AND section = ?";
                $params[] = $section;
                $types .= "s";
            }

            if ($active_session_id != -1) {
                $q .= " AND session_id = ?";
                $params[] = $active_session_id;
                $types .= "i";
            }

            $stmt = $conn->prepare($q);
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $sres = $stmt->get_result();
            
            if ($sres->num_rows > 0) {
                while($sdata = $sres->fetch_assoc()) {
                    $results[] = array_merge($sdata, ['found' => true]);
                }
            } else {
                $results[] = [
                    'found' => false,
                    'roll_no' => $roll
                ];
            }
            $stmt->close();
        }

        echo json_encode(['success' => true, 'results' => $results]);

    } elseif ($action === 'mark_multi_roll') {
        $rateCheck = checkRateLimit('attendance_bulk_mark', 10, 300);
        if (!$rateCheck['allowed']) {
            ob_clean(); echo json_encode(['success' => false, 'message' => 'Bulk marking speed limit reached. Wait ' . $rateCheck['retry_after'] . 's.']);
            exit;
        }

        $rollsStr = $_POST['rolls'] ?? '';
        $rollsStr = preg_replace('/[^a-zA-Z0-9\-\/, ]/', '', $rollsStr);
        
        $studentIdsStr = $_POST['student_ids'] ?? '';
        $studentIdsStr = preg_replace('/[^0-9, ]/', '', $studentIdsStr);

        $date = $_POST['date'] ?? date('Y-m-d');
        // Validate date format
        if(!preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])-(0[1-9]|[1-2][0-9]|3[0-1])$/', $date)) {
            $date = date('Y-m-d');
        }

        $subject_id = intval($_POST['subject_id'] ?? 0);
        $class_name = $_POST['class_name'] ?? $_POST['class'] ?? '';
        $section = $_POST['section'] ?? '';
        $status = $_POST['status'] ?? 'present';
        
        // Only allow valid statuses
        if(!in_array($status, ['present', 'absent', 'late', 'excused'])) {
            $status = 'present';
        }

        if (empty($rollsStr) && empty($studentIdsStr)) {
            echo json_encode(['success' => false, 'message' => 'No students provided.']);
            exit;
        }

        $date = $validateDate($date);

        $conn->begin_transaction();
        try {
            $marked_count = 0;
            $failed_entries = [];
            
            // Priority: Student IDs (Exact) -> Rolls (Search)
            if (!empty($studentIdsStr)) {
                $ids = array_filter(explode(',', $studentIdsStr));
                if (count($ids) > 50) {
                     throw new Exception('Maximum 50 students allowed per batch.');
                }
                foreach ($ids as $s_id) {
                    $s_id = intval($s_id);
                    $q = "SELECT id, class_name, section FROM students WHERE id = ? AND institution_id = ? AND status = 'active'";
                    $st = $conn->prepare($q);
                    $st->bind_param("ii", $s_id, $institution_id);
                    $st->execute();
                    $sdata = $st->get_result()->fetch_assoc();
                    $st->close();

                    if ($sdata) {
                        $check_in_time = ($status === 'present' || $status === 'late') ? date('H:i:s') : null;
                        $mark_stmt = $conn->prepare("INSERT INTO attendance (institution_id, session_id, class_name, section, student_id, date, subject_id, status, check_in_time, marked_by, remarks) 
                                                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Multi-Roll Mark')
                                                   ON DUPLICATE KEY UPDATE status = VALUES(status), check_in_time = VALUES(check_in_time), marked_by = VALUES(marked_by)");
                        $mark_stmt->bind_param("iissisissi", $institution_id, $active_session_id, $sdata['class_name'], $sdata['section'], $sdata['id'], $date, $subject_id, $status, $check_in_time, $user_id);
                        $mark_stmt->execute();
                        $mark_stmt->close();
                        $marked_count++;
                    }
                }
            } else {
                 // Fallback to Roll search
                 $rolls = array_filter(array_map('trim', explode(',', $rollsStr)));
                 if (count($rolls) > 50) {
                      throw new Exception('Maximum 50 roll numbers allowed per batch.');
                 }
                 foreach ($rolls as $roll) {
                    $strippedRoll = ltrim($roll, '0');
                    if ($strippedRoll === '') $strippedRoll = '0';

                    $q = "SELECT id, class_name, section FROM students 
                          WHERE institution_id = ? AND (roll_no = ? OR roll_no = ?) AND status = 'active'";
                    $params = [$institution_id, $roll, $strippedRoll];
                    $types = "iss";
                    if (!empty($class_name)) { $q .= " AND class_name = ?"; $params[] = $class_name; $types .= "s"; }
                    
                    $st = $conn->prepare($q);
                    $st->bind_param($types, ...$params);
                    $st->execute();
                    $sres = $st->get_result();
                    if ($sres->num_rows === 1) { 
                        $sdata = $sres->fetch_assoc();
                        $check_in_time = ($status === 'present' || $status === 'late') ? date('H:i:s') : null;
                        $mark_stmt = $conn->prepare("INSERT INTO attendance (institution_id, session_id, class_name, section, student_id, date, subject_id, status, check_in_time, marked_by, remarks) 
                                                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Multi-Roll Mark')
                                                   ON DUPLICATE KEY UPDATE status = VALUES(status), check_in_time = VALUES(check_in_time), marked_by = VALUES(marked_by)");
                        $mark_stmt->bind_param("iissisissi", $institution_id, $active_session_id, $sdata['class_name'], $sdata['section'], $sdata['id'], $date, $subject_id, $status, $check_in_time, $user_id);
                        $mark_stmt->execute();
                        $mark_stmt->close();
                        $marked_count++;
                    } else {
                        $failed_entries[] = $roll;
                    }
                    $st->close();
                 }
            }

            $conn->commit();
            $msg = "Successfully marked $marked_count students.";
            if (!empty($failed_entries)) $msg .= " " . count($failed_entries) . " roll(s) skipped (not found or multiple matches).";
            
            echo json_encode(['success' => true, 'message' => $msg, 'count' => $marked_count]);

        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
        }

    } elseif ($action === 'get_timetable_suggestion') {
        // Auto-suggest: find the subject currently running in the timetable for this class/section
        $class_name   = trim($_POST['class_name']  ?? '');
        $section      = trim($_POST['section']     ?? '');
        $current_day  = trim($_POST['day_of_week'] ?? '');  // e.g. "Monday"
        $current_time = trim($_POST['current_time'] ?? ''); // e.g. "09:30"

        $valid_days = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];
        if (empty($class_name) || !in_array($current_day, $valid_days, true) || empty($current_time)) {
            ob_clean(); echo json_encode(['success' => false, 'message' => 'Invalid parameters.']);
            exit;
        }

        // Logic: 
        // 1. Try to find a subject running NOW
        // 2. If none, find NEXT subject today
        // 3. If none, find PREVIOUS subject today (that already ended)
        
        // --- 1. RUNNING NOW? ---
        $sql1 = "SELECT t.subject_id, COALESCE(s.subject_name, t.break_label, 'Unknown Subject') as subject_name,
                        t.start_time, t.end_time
                 FROM timetables t
                 LEFT JOIN subjects s ON t.subject_id = s.id
                 WHERE t.institution_id = ?
                   AND t.class_name     = ?
                   AND t.day_of_week    = ?
                   AND t.is_break       = 0
                   AND TIME_FORMAT(t.start_time, '%H:%i') <= TIME_FORMAT(?, '%H:%i')
                   AND TIME_FORMAT(t.end_time, '%H:%i')   >  TIME_FORMAT(?, '%H:%i')";
        
        $params1 = [$institution_id, $class_name, $current_day, $current_time, $current_time];
        $types1  = "issss";

        if (!empty($section)) {
            $sql1 .= " AND (t.section = ? OR t.section IS NULL OR t.section = '')";
            $params1[] = $section;
            $types1 .= "s";
        }

        $sql1 .= " ORDER BY t.start_time ASC LIMIT 1";
        $stmt = $conn->prepare($sql1);
        $stmt->bind_param($types1, ...$params1);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($row) {
            ob_clean(); echo json_encode([
                'success'      => true,
                'found'        => true,
                'state'        => 'now',
                'subject_id'   => (int)$row['subject_id'],
                'subject_name' => $row['subject_name'],
                'start_time'   => $row['start_time'],
                'end_time'     => $row['end_time'],
            ]);
            exit;
        }

        // --- 2. NEXT UPCOMING TODAY? ---
        $sql2 = "SELECT t.subject_id, COALESCE(s.subject_name, t.break_label, 'Unknown Subject') as subject_name, t.start_time, t.end_time
                 FROM timetables t
                 LEFT JOIN subjects s ON t.subject_id = s.id
                 WHERE t.institution_id = ?
                   AND t.class_name     = ?
                   AND t.day_of_week    = ?
                   AND t.is_break       = 0
                   AND TIME_FORMAT(t.start_time, '%H:%i') > TIME_FORMAT(?, '%H:%i')";
        
        $params2 = [$institution_id, $class_name, $current_day, $current_time];
        $types2  = "isss";

        if (!empty($section)) {
            $sql2 .= " AND (t.section = ? OR t.section IS NULL OR t.section = '')";
            $params2[] = $section;
            $types2 .= "s";
        }

        $sql2 .= " ORDER BY t.start_time ASC LIMIT 1";
        $stmt2 = $conn->prepare($sql2);
        $stmt2->bind_param($types2, ...$params2);
        $stmt2->execute();
        $row = $stmt2->get_result()->fetch_assoc();
        $stmt2->close();

        if ($row) {
            ob_clean(); echo json_encode([
                'success'      => true,
                'found'        => true,
                'upcoming'     => true,
                'state'        => 'next',
                'subject_id'   => (int)$row['subject_id'],
                'subject_name' => $row['subject_name'],
                'start_time'   => $row['start_time'],
                'end_time'     => $row['end_time'],
            ]);
            exit;
        }

        // --- 3. RECENTLY FINISHED TODAY? ---
        $sql3 = "SELECT t.subject_id, COALESCE(s.subject_name, t.break_label, 'Unknown Subject') as subject_name, t.start_time, t.end_time
                 FROM timetables t
                 LEFT JOIN subjects s ON t.subject_id = s.id
                 WHERE t.institution_id = ?
                   AND t.class_name     = ?
                   AND t.day_of_week    = ?
                   AND t.is_break       = 0
                   AND TIME_FORMAT(t.end_time, '%H:%i') <= TIME_FORMAT(?, '%H:%i')";

        $params3 = [$institution_id, $class_name, $current_day, $current_time];
        $types3  = "isss";

        if (!empty($section)) {
            $sql3 .= " AND (t.section = ? OR t.section IS NULL OR t.section = '')";
            $params3[] = $section;
            $types3 .= "s";
        }

        $sql3 .= " ORDER BY t.end_time DESC LIMIT 1";
        $stmt3 = $conn->prepare($sql3);
        $stmt3->bind_param($types3, ...$params3);
        $stmt3->execute();
        $row = $stmt3->get_result()->fetch_assoc();
        $stmt3->close();

        if ($row) {
            ob_clean(); echo json_encode([
                'success'      => true,
                'found'        => true,
                'state'        => 'prev',
                'subject_id'   => (int)$row['subject_id'],
                'subject_name' => $row['subject_name'],
                'start_time'   => $row['start_time'],
                'end_time'     => $row['end_time'],
            ]);
        } else {
            ob_clean(); echo json_encode(['success' => true, 'found' => false]);
        }
        exit;

    } else {
        ob_clean(); echo json_encode(['success' => false, 'message' => 'Invalid Action']);
    }

} catch (Throwable $e) {
    error_log("AJAX FATAL ERROR: " . $e->getMessage() . " in " . $e->getFile() . " on line " . $e->getLine());
    ob_clean(); 
    echo json_encode([
        'success' => false, 
        'message' => 'System Error: An unexpected error occurred. Please contact support.',
    ]);
}
ob_end_flush();
exit;

