<?php
/**
 * AttendanceService - Centralized Attendance & Physical Scanner Management Service
 * 
 * ScholarAIMS Enterprise Architecture
 */

class AttendanceService {
    private $conn;
    private $institution_id;
    private $session_id;
    private $user_id;

    public function __construct(mysqli $conn, int $institution_id, int $session_id = -1, int $user_id = 0) {
        $this->conn = $conn;
        $this->institution_id = $institution_id;
        $this->session_id = $session_id;
        $this->user_id = $user_id;
    }

    /**
     * Fetch all technologies for institution departments
     */
    public function getTechnologies(): array {
        $technologies = [];
        $query = "SELECT t.id, t.name as tech_name, d.name as dept_name 
                  FROM technologies t 
                  JOIN departments d ON t.dept_id = d.id 
                  WHERE d.institution_id = ? 
                  ORDER BY d.name, t.name";
        $stmt = $this->conn->prepare($query);
        if ($stmt) {
            $stmt->bind_param("i", $this->institution_id);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $technologies[] = $row;
            }
            $stmt->close();
        }
        return $technologies;
    }

    /**
     * Fetch distinct classes for active students
     */
    public function getClasses(): array {
        $classes = [];
        $query = "SELECT DISTINCT class_name FROM students WHERE status = 'active' AND institution_id = ?";
        $params = [$this->institution_id];
        $types = "i";

        if ($this->session_id != -1) {
            $query .= " AND session_id = ?";
            $params[] = $this->session_id;
            $types .= "i";
        }
        $query .= " ORDER BY class_name";

        $stmt = $this->conn->prepare($query);
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $classes[] = $row['class_name'];
            }
            $stmt->close();
        }
        return $classes;
    }

    /**
     * Fetch distinct sections for active students
     */
    public function getSections(): array {
        $sections = [];
        $query = "SELECT DISTINCT section FROM students WHERE status = 'active' AND institution_id = ? AND section IS NOT NULL AND section != ''";
        $params = [$this->institution_id];
        $types = "i";

        if ($this->session_id != -1) {
            $query .= " AND session_id = ?";
            $params[] = $this->session_id;
            $types .= "i";
        }
        $query .= " ORDER BY section";

        $stmt = $this->conn->prepare($query);
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $sections[] = $row['section'];
            }
            $stmt->close();
        }
        return $sections;
    }

    /**
     * Fetch subjects for a specific class/section/technology
     */
    public function getSubjectsForClass(string $class_name, string $section = '', int $tech_id = 0, string $day_of_week = ''): array {
        $subjects = [];
        if (empty($class_name)) return $subjects;

        if (!empty($day_of_week)) {
            $sql = "SELECT DISTINCT s.id, s.subject_name 
                    FROM subjects s
                    JOIN timetables t ON s.id = t.subject_id
                    WHERE s.institution_id = ? 
                      AND s.class_name = ? 
                      AND (t.day_of_week = ? OR t.day_of_week = 'All')
                      AND t.is_break = 0";
            $params = [$this->institution_id, $class_name, $day_of_week];
            $types  = "iss";

            if (!empty($section)) {
                $sql .= " AND (t.section = ? OR t.section IS NULL OR t.section = '' OR t.section = 'All')";
                $params[] = $section;
                $types .= "s";
            }
            if ($tech_id > 0) {
                $sql .= " AND (t.technology_id = ? OR s.technology_id = ? OR t.technology_id = 0 OR t.technology_id IS NULL OR s.technology_id = 0 OR s.technology_id IS NULL)";
                $params[] = $tech_id;
                $params[] = $tech_id;
                $types .= "ii";
            }

            $sql .= " ORDER BY s.subject_name";
            $stmt = $this->conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param($types, ...$params);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) $subjects[] = $row;
                $stmt->close();
            }
        } else {
            $sql = "SELECT id, subject_name FROM subjects WHERE institution_id = ? AND class_name = ?";
            $params = [$this->institution_id, $class_name];
            $types = "is";

            if (!empty($section)) {
                $sql .= " AND (section = ? OR section IS NULL OR section = '' OR section = 'All')";
                $params[] = $section;
                $types .= "s";
            }
            if ($tech_id > 0) {
                $sql .= " AND (technology_id = ? OR technology_id = 0 OR technology_id IS NULL)";
                $params[] = $tech_id;
                $types .= "i";
            }

            $sql .= " ORDER BY subject_name";
            $stmt = $this->conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param($types, ...$params);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) $subjects[] = $row;
                $stmt->close();
            }
        }
        return $subjects;
    }

    /**
     * Get students with their attendance status for a given class/section/date/subject
     */
    public function getStudentsForAttendance(string $date, int $subject_id, string $class_name, string $section = '', int $tech_id = 0): array {
        $students = [];
        if (empty($class_name)) return $students;

        $query = "SELECT s.*, 
                  a.status as attendance_status,
                  a.marked_by,
                  a.remarks,
                  a.check_in_time
                  FROM students s 
                  LEFT JOIN attendance a ON (
                      a.student_id = s.id 
                      AND a.date = ? 
                      AND a.subject_id = ? 
                      AND a.institution_id = ?
                  )
                  WHERE s.status = 'active' AND s.institution_id = ?";
                  
        $params = [$date, $subject_id, $this->institution_id, $this->institution_id];
        $types = 'siii';
        
        if ($this->session_id != -1) {
            $query .= " AND s.session_id = ?";
            $params[] = $this->session_id;
            $types .= 'i';
        }

        $query .= " AND s.class_name = ?";
        $params[] = $class_name;
        $types .= 's';

        if (!empty($section)) {
            $query .= " AND s.section = ?";
            $params[] = $section;
            $types .= 's';
        }
        
        if ($tech_id > 0) {
            $query .= " AND s.technology_id = ?";
            $params[] = $tech_id;
            $types .= 'i';
        }

        $query .= " ORDER BY s.class_name, s.section, s.roll_no";

        $stmt = $this->conn->prepare($query);
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $students[] = $row;
            }
            $stmt->close();
        }
        return $students;
    }

    /**
     * Compute summary statistics (total, present, absent, late, excused, remaining)
     */
    public function getAttendanceStats(string $date, int $subject_id, string $class_name = '', string $section = '', int $tech_id = 0): array {
        $stats_query = "SELECT 
            COUNT(DISTINCT s.id) as total_count,
            SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as present,
            SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) as absent,
            SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as late,
            SUM(CASE WHEN a.status = 'excused' THEN 1 ELSE 0 END) as excused
            FROM students s
            LEFT JOIN attendance a ON (
                a.student_id = s.id 
                AND a.date = ? 
                AND a.subject_id = ? 
                AND a.institution_id = ?
            )
            WHERE s.status = 'active' AND s.institution_id = ?";

        $st_params = [$date, $subject_id, $this->institution_id, $this->institution_id];
        $st_types = "siii";

        if ($tech_id > 0) {
            $stats_query .= " AND s.technology_id = ?";
            $st_params[] = $tech_id;
            $st_types .= "i";
        }

        if (!empty($class_name)) {
            $stats_query .= " AND s.class_name = ?";
            $st_params[] = $class_name;
            $st_types .= "s";
        }

        if (!empty($section)) {
            $stats_query .= " AND s.section = ?";
            $st_params[] = $section;
            $st_types .= "s";
        }

        if ($this->session_id != -1) {
            $stats_query .= " AND s.session_id = ?";
            $st_params[] = $this->session_id;
            $st_types .= "i";
        }

        $stmt = $this->conn->prepare($stats_query);
        if ($stmt) {
            $stmt->bind_param($st_types, ...$st_params);
            $stmt->execute();
            $stats = $stmt->get_result()->fetch_assoc();
            $stmt->close();
        } else {
            $stats = [];
        }

        $total = intval($stats['total_count'] ?? 0);
        $present = intval($stats['present'] ?? 0);
        $absent = intval($stats['absent'] ?? 0);
        $late = intval($stats['late'] ?? 0);
        $excused = intval($stats['excused'] ?? 0);
        $remaining = max(0, $total - ($present + $absent + $late + $excused));

        return [
            'total' => $total,
            'present' => $present,
            'absent' => $absent,
            'late' => $late,
            'excused' => $excused,
            'remaining' => $remaining
        ];
    }

    /**
     * Batch save manual attendance
     */
    public function markAttendanceBatch(string $date, int $subject_id, array $attendance_data, array $remarks_data = []): array {
        $marked = 0;
        $errors = 0;

        $query = "INSERT INTO attendance (institution_id, session_id, class_name, section, student_id, date, subject_id, status, check_in_time, marked_by, remarks) 
                  SELECT ?, ?, s.class_name, s.section, ?, ?, ?, ?, ?, ?, ?
                  FROM students s WHERE s.id = ? AND s.institution_id = ?
                  ON DUPLICATE KEY UPDATE 
                  status = VALUES(status), 
                  check_in_time = VALUES(check_in_time),
                  marked_by = VALUES(marked_by),
                  remarks = VALUES(remarks)";
                  
        $stmt = $this->conn->prepare($query);
        if (!$stmt) {
            return ['success' => false, 'marked' => 0, 'message' => 'Database prepare failed: ' . $this->conn->error];
        }

        foreach ($attendance_data as $student_id => $status) {
            $student_id = intval($student_id);
            $status = in_array($status, ['present', 'absent', 'late', 'excused']) ? $status : 'present';
            
            $check_in_time = ($status === 'present' || $status === 'late') ? date('H:i:s') : null;
            $remark = trim($remarks_data[$student_id] ?? '');
            if ($remark === '' || $remark === 'Individual Mode' || $remark === 'Smart QR Mode') {
                $remark = 'Manual Mode';
            }
            
            $stmt->bind_param("iiisissisii", 
                $this->institution_id, 
                $this->session_id,
                $student_id, 
                $date, 
                $subject_id,
                $status, 
                $check_in_time, 
                $this->user_id, 
                $remark, 
                $student_id, 
                $this->institution_id
            );
            
            if ($stmt->execute()) {
                $marked++;
            } else {
                $errors++;
            }
        }
        $stmt->close();

        return [
            'success' => ($marked > 0),
            'marked' => $marked,
            'errors' => $errors,
            'message' => ($marked > 0) ? "Attendance saved successfully for $marked student(s)." : "No attendance changes were saved."
        ];
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  GLOBAL ATTENDANCE & KIOSK SCANNER METHODS
    // ══════════════════════════════════════════════════════════════════════════

    /**
     * Get or initialize global attendance settings
     */
    public function getGlobalAttendanceSettings(): array {
        $settings = null;
        $stmt = $this->conn->prepare("SELECT * FROM global_attendance_settings WHERE institution_id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $this->institution_id);
            $stmt->execute();
            $res = $stmt->get_result();
            $settings = $res->fetch_assoc();
            $stmt->close();
        }

        if (!$settings || empty($settings)) {
            $insert_stmt = $this->conn->prepare("INSERT IGNORE INTO global_attendance_settings (institution_id, enable_scanning, checkin_start, checkin_end, late_starts_at, checkout_start, checkout_end, auto_send_sms, working_days) VALUES (?, 1, '07:00:00', '10:00:00', '08:00:00', '13:00:00', '18:00:00', 0, 'Mon,Tue,Wed,Thu,Fri,Sat')");
            if ($insert_stmt) {
                $insert_stmt->bind_param("i", $this->institution_id);
                $insert_stmt->execute();
                $insert_stmt->close();
            }

            $settings = [
                'institution_id' => $this->institution_id,
                'enable_scanning' => 1,
                'checkin_start' => '07:00:00',
                'checkin_end' => '10:00:00',
                'late_starts_at' => '08:00:00',
                'checkout_start' => '13:00:00',
                'checkout_end' => '18:00:00',
                'enable_sms' => 0,
                'messaging_service' => 'twilio',
                'messaging_mode' => 'sms',
                'auto_send_sms' => 0,
                'auto_mark_absent' => 0,
                'absent_process_time' => '18:00:00',
                'working_days' => 'Mon,Tue,Wed,Thu,Fri,Sat'
            ];
        }

        return $settings;
    }

    /**
     * Trigger automated absentee lazy cron
     */
    public function triggerAutomatedAbsents(array $settings, string $selected_date, bool $force = false) {
        $now_time = date('H:i:s');
        $is_today = ($selected_date === date('Y-m-d'));

        $day_of_week = date('D', strtotime($selected_date));
        $working_days_str = $settings['working_days'] ?? 'Mon,Tue,Wed,Thu,Fri,Sat';
        $working_days = array_map('trim', explode(',', $working_days_str));
        $is_working_day = in_array($day_of_week, $working_days);

        $is_holiday = false;
        $check_holiday = $this->conn->query("SHOW TABLES LIKE 'holidays'");
        if ($check_holiday && $check_holiday->num_rows > 0) {
            $h_stmt = $this->conn->prepare("SELECT id FROM holidays WHERE holiday_date = ? AND (institution_id = ? OR institution_id = 0) LIMIT 1");
            if ($h_stmt) {
                $h_stmt->bind_param("si", $selected_date, $this->institution_id);
                $h_stmt->execute();
                if ($h_stmt->get_result()->num_rows > 0) {
                    $is_holiday = true;
                }
                $h_stmt->close();
            }
        }

        if ((!$is_working_day || $is_holiday) && !$force) {
            return false;
        }

        if ($is_today && ($settings['auto_mark_absent'] ?? 0)) {
            $target_time = $settings['absent_process_time'] ?? '18:00:00';
            $last_run = $settings['last_absence_alert_date'] ?? '';

            if ($force || ($now_time >= $target_time && $last_run !== $selected_date)) {
                $mark_query = "INSERT INTO global_attendance (institution_id, session_id, student_id, department_id, technology_id, att_date, status)
                               SELECT s.institution_id, s.session_id, s.id, s.department_id, s.technology_id, ?, 'absent'
                               FROM students s
                               LEFT JOIN global_attendance ga ON s.id = ga.student_id AND ga.att_date = ?
                               WHERE s.institution_id = ? AND s.status = 'active' AND ga.id IS NULL";
                $stmt = $this->conn->prepare($mark_query);
                if ($stmt) {
                    $stmt->bind_param("ssi", $selected_date, $selected_date, $this->institution_id);
                    $stmt->execute();
                    $count = $stmt->affected_rows;
                    $stmt->close();

                    $update_stmt = $this->conn->prepare("UPDATE global_attendance_settings SET last_absence_alert_date = ? WHERE institution_id = ?");
                    if ($update_stmt) {
                        $update_stmt->bind_param("si", $selected_date, $this->institution_id);
                        $update_stmt->execute();
                        $update_stmt->close();
                    }
                    return $count;
                }
            }
        }
        return false;
    }

    /**
     * Process RFID/Barcode Kiosk Scan with duplicate throttle and SMS trigger
     */
    public function processKioskScan(string $roll_no, string $target_date, array $settings, string $user_role = ''): array {
        if (!$settings['enable_scanning']) {
            return ['success' => false, 'message' => 'Scanning is currently Disabled in Settings.'];
        }

        $roll_no = trim($roll_no);
        if (empty($roll_no)) {
            return ['success' => false, 'message' => 'Empty roll number'];
        }

        $now = date('H:i:s');
        $is_checkin = false;
        $is_checkout = false;

        if ($target_date !== date('Y-m-d')) {
            if ($user_role !== 'institution_admin' && !checkPermission('edit_past_attendance')) {
                return ['success' => false, 'message' => 'Unauthorized: Higher privileges required to mark historical attendance.'];
            }
            $is_checkin = true;
            $is_checkout = true;
            $now = '09:00:00';
        } else {
            $limit_in = (!empty($settings['checkin_end']) && $settings['checkin_end'] !== '00:00:00') ? $settings['checkin_end'] : ($settings['checkout_start'] ?? '13:00:00');
            $effective_limit_in = $limit_in;
            if (!empty($settings['late_starts_at']) && $settings['late_starts_at'] > $limit_in) {
                $effective_limit_in = $settings['late_starts_at'];
            }

            if ($settings['checkin_start'] && $now >= $settings['checkin_start'] && $now < $effective_limit_in) {
                $is_checkin = true;
            }

            if ($settings['checkout_start'] && $settings['checkout_end'] && $now >= $settings['checkout_start'] && $now <= $settings['checkout_end']) {
                $is_checkout = true;
            }

            $att_status = 'present';
            $punctuality_threshold = (!empty($settings['late_starts_at'])) ? $settings['late_starts_at'] : $limit_in;
            if (!empty($settings['late_starts_at']) && $settings['late_starts_at'] > $limit_in && $limit_in !== '00:00:00') {
                $punctuality_threshold = $limit_in;
            }

            if ($is_checkin && $now > $punctuality_threshold) {
                $att_status = 'late';
            }

            if (!$is_checkin && !$is_checkout) {
                return ['success' => false, 'message' => "Out of Time Window. Current Time: $now", 'roll' => $roll_no];
            }
        }

        // Student lookup
        $stmt = $this->conn->prepare("SELECT id, name, roll_no, status, class_name, section, session_id, department_id, technology_id, parent_phone, email 
                                      FROM students 
                                      WHERE institution_id = ? AND roll_no = ?");
        $stmt->bind_param("is", $this->institution_id, $roll_no);
        $stmt->execute();
        $student = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$student) {
            return ['success' => false, 'message' => "Student NOT Found (Roll: $roll_no)"];
        }

        if ($student['status'] === 'suspended') {
            return ['success' => false, 'message' => "Attendance DENIED: Student is currently SUSPENDED.", 'roll' => $roll_no];
        }

        if ($student['status'] !== 'active') {
            return ['success' => false, 'message' => "Attendance DENIED: Student status is " . ucfirst($student['status']), 'roll' => $roll_no];
        }

        if ($this->session_id > 0 && !empty($student['session_id']) && intval($student['session_id']) !== $this->session_id) {
            return ['success' => false, 'message' => "Restricted: Student belongs to another academic session.", 'roll' => $roll_no];
        }

        // Check existing global attendance record for today
        $stmt = $this->conn->prepare("SELECT * FROM global_attendance WHERE institution_id = ? AND student_id = ? AND att_date = ?");
        $stmt->bind_param("iis", $this->institution_id, $student['id'], $target_date);
        $stmt->execute();
        $att = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $sName = htmlspecialchars($student['name']);
        $sClass = htmlspecialchars($student['class_name'] . ($student['section'] ? ' - ' . $student['section'] : ''));

        // Handle Check-in Only
        if ($is_checkin && !$is_checkout) {
            if ($att && $att['checkin_time']) {
                return ['success' => true, 'already' => true, 'name' => $sName, 'message' => "Already Checked In at {$att['checkin_time']}"];
            } elseif ($att) {
                $stmt = $this->conn->prepare("UPDATE global_attendance SET checkin_time = ?, status = ? WHERE id = ?");
                $stmt->bind_param("ssi", $now, $att_status, $att['id']);
                $stmt->execute();
                $stmt->close();
            } else {
                $stmt = $this->conn->prepare("INSERT INTO global_attendance (institution_id, session_id, student_id, department_id, technology_id, att_date, checkin_time, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("iiiiisss", $this->institution_id, $student['session_id'], $student['id'], $student['department_id'], $student['technology_id'], $target_date, $now, $att_status);
                $stmt->execute();
                $stmt->close();
            }
            $this->triggerSmsQueue('checkin', $student, $settings, $now);
            return ['success' => true, 'checkin' => true, 'name' => $sName, 'class' => $sClass, 'time' => $now, 'message' => "CHECKED IN successfully!"];
        }

        // Handle Check-out Only
        if ($is_checkout && !$is_checkin) {
            if (!$att || empty($att['checkin_time'])) {
                return ['success' => false, 'message' => "Checkout DENIED: No Check-in record found for today.", 'roll' => $roll_no];
            }

            $stmt = $this->conn->prepare("UPDATE global_attendance SET checkout_time = ? WHERE id = ?");
            $stmt->bind_param("si", $now, $att['id']);
            $stmt->execute();
            $stmt->close();

            if (!$att['checkout_time']) {
                $this->triggerSmsQueue('checkout', $student, $settings, $now);
            }
            $msg = $att['checkout_time'] ? "Checkout Time UPDATED" : "CHECKED OUT successfully!";
            return ['success' => true, 'checkout' => true, 'name' => $sName, 'class' => $sClass, 'time' => $now, 'message' => $msg];
        }

        // Overlapping Windows
        if ($is_checkin && $is_checkout) {
            if ($att && $att['checkin_time'] && !$att['checkout_time']) {
                $stmt = $this->conn->prepare("UPDATE global_attendance SET checkout_time = ? WHERE id = ?");
                $stmt->bind_param("si", $now, $att['id']);
                $stmt->execute();
                $stmt->close();
                $this->triggerSmsQueue('checkout', $student, $settings, $now);
                return ['success' => true, 'checkout' => true, 'name' => $sName, 'class' => $sClass, 'time' => $now, 'message' => "CHECKED OUT successfully!"];
            } elseif (!$att || !$att['checkin_time']) {
                if ($att) {
                    $stmt = $this->conn->prepare("UPDATE global_attendance SET checkin_time = ?, status = ? WHERE id = ?");
                    $stmt->bind_param("ssi", $now, $att_status, $att['id']);
                    $stmt->execute();
                    $stmt->close();
                } else {
                    $stmt = $this->conn->prepare("INSERT INTO global_attendance (institution_id, session_id, student_id, department_id, technology_id, att_date, checkin_time, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("iiiiisss", $this->institution_id, $student['session_id'], $student['id'], $student['department_id'], $student['technology_id'], $target_date, $now, $att_status);
                    $stmt->execute();
                    $stmt->close();
                }
                $this->triggerSmsQueue('checkin', $student, $settings, $now);
                return ['success' => true, 'checkin' => true, 'name' => $sName, 'class' => $sClass, 'time' => $now, 'message' => "CHECKED IN successfully!"];
            } else {
                $stmt = $this->conn->prepare("UPDATE global_attendance SET checkout_time = ? WHERE id = ?");
                $stmt->bind_param("si", $now, $att['id']);
                $stmt->execute();
                $stmt->close();
                return ['success' => true, 'checkout' => true, 'name' => $sName, 'class' => $sClass, 'time' => $now, 'message' => "Checkout UPDATED"];
            }
        }

        return ['success' => false, 'message' => 'Scan processing completed without state change.'];
    }

    /**
     * Dispatch SMS into queue
     */
    private function triggerSmsQueue(string $type, array $student, array $settings, string $time_str): void {
        $target_contact = $student['parent_phone'] ?? '';
        if (empty($target_contact)) return;

        $template = ($type === 'checkin') ? ($settings['sms_template_checkin'] ?? '') : ($settings['sms_template_checkout'] ?? '');
        if (empty(trim($template))) return;

        $s_class = ($student['class_name'] ?? '') . (!empty($student['section']) ? ' ('.$student['section'].')' : '');
        $msg = str_ireplace(
            ['[Student Name]', '[Student Class/Year]', '[Roll No]', '[Time]', '[Date]'],
            [$student['name'], $s_class, $student['roll_no'] ?? '', date('h:i A', strtotime($time_str)), date('d M Y')],
            $template
        );

        $mode = $settings['messaging_mode'] ?? 'sms';
        $target_contact = $this->normalizePhone($target_contact);

        $stmt = $this->conn->prepare("INSERT INTO sms_queue (institution_id, student_id, source, phone_number, message, messaging_mode) VALUES (?, ?, ?, ?, ?, ?)");
        if ($stmt) {
            $source = 'attendance';
            $stmt->bind_param("iissss", $this->institution_id, $student['id'], $source, $target_contact, $msg, $mode);
            $stmt->execute();
            $stmt->close();
        }
    }

    /**
     * Normalize international phone numbers
     */
    public function normalizePhone(string $phone): string {
        if (empty($phone)) return '';
        $phone = preg_replace('/[^+0-9]/', '', $phone);
        if (strlen($phone) >= 10 && $phone[0] === '0' && $phone[1] === '3') {
            $phone = '+92' . substr($phone, 1);
        }
        if (strlen($phone) === 10 && $phone[0] === '3') {
            $phone = '+92' . $phone;
        }
        if (strlen($phone) > 0 && $phone[0] !== '+') {
            $phone = '+' . $phone;
        }
        return $phone;
    }

    /**
     * Fetch paginated gate scanner logs
     */
    public function fetchScanLogs(string $target_date, int $page = 1, int $limit = 100, string $search = ''): array {
        $offset = ($page - 1) * $limit;
        $where_clause = "ga.institution_id = ? AND ga.att_date = ?";
        $params = [$this->institution_id, $target_date];
        $types = "is";

        if ($this->session_id != -1) {
            $where_clause .= " AND ga.session_id = ?";
            $params[] = $this->session_id;
            $types .= "i";
        }

        if (!empty($search)) {
            $where_clause .= " AND (s.name LIKE ? OR s.roll_no LIKE ?)";
            $search_param = "%$search%";
            $params[] = $search_param;
            $params[] = $search_param;
            $types .= "ss";
        }

        $count_query = "SELECT COUNT(*) as total FROM global_attendance ga JOIN students s ON ga.student_id = s.id WHERE $where_clause";
        $c_stmt = $this->conn->prepare($count_query);
        $c_stmt->bind_param($types, ...$params);
        $c_stmt->execute();
        $total_records = $c_stmt->get_result()->fetch_assoc()['total'] ?? 0;
        $total_pages = ceil($total_records / $limit);
        $c_stmt->close();

        $query = "SELECT ga.id, ga.student_id, ga.att_date, ga.status, ga.checkin_time, ga.checkout_time, s.name, s.roll_no, s.class_name, t.name as program_name
                  FROM global_attendance ga
                  JOIN students s ON ga.student_id = s.id
                  LEFT JOIN technologies t ON s.technology_id = t.id
                  WHERE $where_clause
                  ORDER BY GREATEST(IFNULL(ga.checkout_time, '00:00:00'), IFNULL(ga.checkin_time, '00:00:00')) DESC LIMIT ? OFFSET ?";

        $stmt = $this->conn->prepare($query);
        $bind_params = array_merge($params, [$limit, $offset]);
        $stmt->bind_param($types . "ii", ...$bind_params);
        $stmt->execute();
        $logs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return [
            'success' => true,
            'data' => $logs,
            'pagination' => [
                'total_records' => $total_records,
                'total_pages' => $total_pages,
                'current_page' => $page,
                'limit' => $limit,
                'offset' => $offset
            ]
        ];
    }

    /**
     * Fetch historical subject/class attendance sessions with aggregated counts
     */
    public function getAttendanceHistory(array $filters): array {
        $start_date = !empty($filters['start_date']) ? $filters['start_date'] : '2000-01-01';
        $end_date = !empty($filters['end_date']) ? $filters['end_date'] : '2050-12-31';
        $subject_id = intval($filters['subject_id'] ?? 0);
        $class_name = trim($filters['class_name'] ?? '');
        $section = trim($filters['section'] ?? '');
        $tech_id = intval($filters['technology_id'] ?? $filters['tech_id'] ?? 0);
        $student_id = intval($filters['student_id'] ?? 0);

        $where = ["a.institution_id = ?", "a.date BETWEEN ? AND ?"];
        $params = [$this->institution_id, $start_date, $end_date];
        $types = "iss";

        if ($this->session_id != -1) {
            $where[] = "a.session_id = ?";
            $params[] = $this->session_id;
            $types .= "i";
        }

        if ($subject_id > 0) {
            $where[] = "a.subject_id = ?";
            $params[] = $subject_id;
            $types .= "i";
        }
        if (!empty($class_name) && strtolower($class_name) !== 'all') {
            $where[] = "a.class_name = ?";
            $params[] = $class_name;
            $types .= "s";
        }
        if (!empty($section) && strtolower($section) !== 'all') {
            $where[] = "a.section = ?";
            $params[] = $section;
            $types .= "s";
        }
        if ($student_id > 0) {
            $where[] = "a.student_id = ?";
            $params[] = $student_id;
            $types .= "i";
        }
        if ($tech_id > 0) {
            $where[] = "s.technology_id = ?";
            $params[] = $tech_id;
            $types .= "i";
        }

        $where_clause = implode(" AND ", $where);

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
                  WHERE $where_clause 
                  GROUP BY a.date, a.class_name, IFNULL(a.section, '')
                  ORDER BY a.date DESC, MIN(a.check_in_time) DESC LIMIT 500";

        $stmt = $this->conn->prepare($query);
        if (!$stmt) return ['history' => [], 'stats' => []];

        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        $history = $res->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        // 2. Fetch Aggregated Stats
        $stats_query = "SELECT 
                            SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as total_present,
                            SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) as total_absent,
                            SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as total_late,
                            COUNT(*) as total_records
                        FROM attendance a
                        JOIN students s ON a.student_id = s.id
                        WHERE $where_clause";

        $stmt = $this->conn->prepare($stats_query);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $stats_row = $stmt->get_result()->fetch_assoc() ?: ['total_present'=>0, 'total_absent'=>0, 'total_late'=>0, 'total_records'=>0];
        $stmt->close();

        $sess_query = "SELECT COUNT(*) as total_sessions FROM (
                            SELECT 1 FROM attendance a 
                            JOIN students s ON a.student_id = s.id
                            WHERE $where_clause GROUP BY a.date, a.class_name, IFNULL(a.section, '')
                        ) as t";
        $stmt = $this->conn->prepare($sess_query);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $sess_res = $stmt->get_result();
        $total_sessions = ($sess_res && $row = $sess_res->fetch_assoc()) ? intval($row['total_sessions']) : 0;
        $stmt->close();

        $avg_attendance = $stats_row['total_records'] > 0 ? round(($stats_row['total_present'] / $stats_row['total_records']) * 100) : 0;
        $punctuality = ($stats_row['total_present'] + $stats_row['total_late']) > 0 ? round(($stats_row['total_present'] / ($stats_row['total_present'] + $stats_row['total_late'])) * 100) : 0;

        // At-Risk Count (< 75% attendance)
        $risk_query = "SELECT a.student_id
                       FROM attendance a
                       JOIN students s ON a.student_id = s.id
                       WHERE $where_clause
                       GROUP BY a.student_id
                       HAVING (SUM(CASE WHEN a.status IN ('present', 'late', 'excused') THEN 1 ELSE 0 END) / COUNT(*)) < 0.75";
        $stmt = $this->conn->prepare($risk_query);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $at_risk_res = $stmt->get_result();
        $at_risk_count = $at_risk_res ? $at_risk_res->num_rows : 0;
        $stmt->close();

        return [
            'history' => $history,
            'stats' => [
                'avg_attendance' => $avg_attendance,
                'total_sessions' => $total_sessions,
                'punctuality' => $punctuality,
                'at_risk' => $at_risk_count
            ]
        ];
    }

    /**
     * Fetch attendance details for a specific session/date
     */
    public function getAttendanceSessionDetails(string $date, string $class_name, string $section = '', int $subject_id = 0): array {
        $where = ["a.institution_id = ?", "a.date = ?", "a.class_name = ?"];
        $params = [$this->institution_id, $date, $class_name];
        $types = "iss";

        if ($this->session_id != -1) {
            $where[] = "a.session_id = ?";
            $params[] = $this->session_id;
            $types .= "i";
        }

        if (!empty($section)) {
            $where[] = "a.section = ?";
            $params[] = $section;
            $types .= "s";
        }

        if ($subject_id > 0) {
            $where[] = "a.subject_id = ?";
            $params[] = $subject_id;
            $types .= "i";
        }

        $where_clause = implode(" AND ", $where);

        $query = "SELECT 
                    s.name as student_name, s.roll_no, s.class_name, s.section,
                    a.status, TIME_FORMAT(a.check_in_time, '%h:%i %p') as checkin_time,
                    sub.subject_name, t.name as tech_name
                  FROM attendance a
                  JOIN students s ON a.student_id = s.id
                  LEFT JOIN subjects sub ON a.subject_id = sub.id
                  LEFT JOIN technologies t ON s.technology_id = t.id
                  WHERE $where_clause
                  ORDER BY s.roll_no ASC, s.name ASC";

        $stmt = $this->conn->prepare($query);
        if (!$stmt) return [];

        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $students = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $students;
    }

    /**
     * Fetch historical daily gate scan logs grouped by date and class
     */
    public function getGlobalAttendanceHistory(array $filters): array {
        $start_date = !empty($filters['start_date']) ? $filters['start_date'] : date('Y-m-d', strtotime('-30 days'));
        $end_date = !empty($filters['end_date']) ? $filters['end_date'] : date('Y-m-d');
        $class_name = trim($filters['class_name'] ?? '');
        $section = trim($filters['section'] ?? '');
        $tech_id = intval($filters['technology_id'] ?? $filters['tech_id'] ?? 0);
        $status = trim($filters['status'] ?? '');

        $where = ["ga.institution_id = ?", "ga.att_date BETWEEN ? AND ?"];
        $params = [$this->institution_id, $start_date, $end_date];
        $types = "iss";

        if ($this->session_id != -1) {
            $where[] = "ga.session_id = ?";
            $params[] = $this->session_id;
            $types .= "i";
        }

        if (!empty($class_name) && strtolower($class_name) !== 'all') {
            $where[] = "s.class_name = ?";
            $params[] = $class_name;
            $types .= "s";
        }
        if (!empty($section) && strtolower($section) !== 'all') {
            $where[] = "s.section = ?";
            $params[] = $section;
            $types .= "s";
        }
        if ($tech_id > 0) {
            $where[] = "s.technology_id = ?";
            $params[] = $tech_id;
            $types .= "i";
        }
        if (!empty($status)) {
            $where[] = "ga.status = ?";
            $params[] = $status;
            $types .= "s";
        }

        $where_clause = implode(" AND ", $where);

        $query = "SELECT 
                    ga.att_date as date,
                    s.class_name,
                    s.section,
                    SUM(CASE WHEN ga.status = 'present' THEN 1 ELSE 0 END) as present,
                    SUM(CASE WHEN ga.status = 'absent' THEN 1 ELSE 0 END) as absent,
                    SUM(CASE WHEN ga.status = 'late' THEN 1 ELSE 0 END) as late,
                    TIME_FORMAT(MIN(ga.checkin_time), '%h:%i %p') as time,
                    'Kiosk System' as creator
                  FROM global_attendance ga
                  JOIN students s ON ga.student_id = s.id
                  WHERE $where_clause
                  GROUP BY ga.att_date, s.class_name, IFNULL(s.section, '')
                  ORDER BY ga.att_date DESC, MIN(ga.checkin_time) DESC LIMIT 500";

        $stmt = $this->conn->prepare($query);
        if (!$stmt) return ['history' => [], 'stats' => []];

        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        $history = $res->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        // Stats
        $stats_query = "SELECT 
                            SUM(CASE WHEN ga.status = 'present' THEN 1 ELSE 0 END) as total_present,
                            SUM(CASE WHEN ga.status = 'absent' THEN 1 ELSE 0 END) as total_absent,
                            SUM(CASE WHEN ga.status = 'late' THEN 1 ELSE 0 END) as total_late,
                            COUNT(*) as total_records
                        FROM global_attendance ga
                        JOIN students s ON ga.student_id = s.id
                        WHERE $where_clause";

        $stmt = $this->conn->prepare($stats_query);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $stats_row = $stmt->get_result()->fetch_assoc() ?: ['total_present'=>0, 'total_absent'=>0, 'total_late'=>0, 'total_records'=>0];
        $stmt->close();

        $sess_query = "SELECT COUNT(*) as total_sessions FROM (
                            SELECT 1 FROM global_attendance ga 
                            JOIN students s ON ga.student_id = s.id
                            WHERE $where_clause GROUP BY ga.att_date, s.class_name, IFNULL(s.section, '')
                        ) as t";
        $stmt = $this->conn->prepare($sess_query);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $sess_res = $stmt->get_result();
        $total_sessions = ($sess_res && $row = $sess_res->fetch_assoc()) ? intval($row['total_sessions']) : 0;
        $stmt->close();

        $avg_attendance = $stats_row['total_records'] > 0 ? round(($stats_row['total_present'] / $stats_row['total_records']) * 100) : 0;
        $punctuality = ($stats_row['total_present'] + $stats_row['total_late']) > 0 ? round(($stats_row['total_present'] / ($stats_row['total_present'] + $stats_row['total_late'])) * 100) : 0;

        $risk_query = "SELECT ga.student_id
                       FROM global_attendance ga
                       JOIN students s ON ga.student_id = s.id
                       WHERE $where_clause
                       GROUP BY ga.student_id
                       HAVING (SUM(CASE WHEN ga.status IN ('present', 'late', 'excused') THEN 1 ELSE 0 END) / COUNT(*)) < 0.75";
        $stmt = $this->conn->prepare($risk_query);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $at_risk_res = $stmt->get_result();
        $at_risk_count = $at_risk_res ? $at_risk_res->num_rows : 0;
        $stmt->close();

        return [
            'history' => $history,
            'stats' => [
                'avg_attendance' => $avg_attendance,
                'total_sessions' => $total_sessions,
                'punctuality' => $punctuality,
                'at_risk' => $at_risk_count
            ]
        ];
    }

    /**
     * Fetch global daily scan details for a specific class and date
     */
    public function getGlobalAttendanceDetails(string $date, string $class_name, string $section = ''): array {
        $where = ["ga.institution_id = ?", "ga.att_date = ?", "s.class_name = ?"];
        $params = [$this->institution_id, $date, $class_name];
        $types = "iss";

        if ($this->session_id != -1) {
            $where[] = "ga.session_id = ?";
            $params[] = $this->session_id;
            $types .= "i";
        }

        if (!empty($section)) {
            $where[] = "s.section = ?";
            $params[] = $section;
            $types .= "s";
        }

        $where_clause = implode(" AND ", $where);

        $query = "SELECT 
                    s.name, s.roll_no, s.class_name, s.section,
                    ga.status, ga.checkin_time, ga.checkout_time, t.name as tech_name
                  FROM global_attendance ga
                  JOIN students s ON ga.student_id = s.id
                  LEFT JOIN technologies t ON s.technology_id = t.id
                  WHERE $where_clause
                  ORDER BY s.roll_no ASC, s.name ASC";

        $stmt = $this->conn->prepare($query);
        if (!$stmt) return [];

        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $students = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $students;
    }

    /**
     * Fetch complete student attendance stats and paginated history (Daily scan or Subject-wise)
     */
    public function getStudentAttendanceSummary(int $student_id, string $type = 'daily', int $page = 1, int $limit = 50): array {
        $is_daily = ($type === 'daily');
        $offset = max(0, ($page - 1) * $limit);
        $inst_id = $this->institution_id;

        // 1. Stats Query
        if ($is_daily) {
            $attendance_query = "SELECT 
                COUNT(*) as total_days,
                SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present,
                SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent,
                SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late,
                0 as excused
                FROM global_attendance 
                WHERE student_id = ? AND institution_id = ?";
        } else {
            $attendance_query = "SELECT 
                COUNT(*) as total_days,
                SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present,
                SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent,
                SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late,
                SUM(CASE WHEN status = 'excused' THEN 1 ELSE 0 END) as excused
                FROM attendance 
                WHERE student_id = ? AND institution_id = ?";
        }

        $stats = ['total_days' => 0, 'present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0];
        if ($stmt = $this->conn->prepare($attendance_query)) {
            $stmt->bind_param("ii", $student_id, $inst_id);
            $stmt->execute();
            $res = $stmt->get_result()->fetch_assoc();
            if ($res) $stats = $res;
            $stmt->close();
        }

        $total_days = (int)($stats['total_days'] ?? 0);
        $present_count = (int)($stats['present'] ?? 0);
        $percentage = $total_days > 0 ? round(($present_count / $total_days) * 100, 1) : 0.0;

        // 2. History Query
        $history = [];
        if ($is_daily) {
            $hist_q = "SELECT a.att_date as date, a.status, a.checkin_time, a.checkout_time, 'Daily Record' as subject_name
                       FROM global_attendance a 
                       WHERE a.student_id = ? AND a.institution_id = ?
                       ORDER BY a.att_date DESC LIMIT ? OFFSET ?";
        } else {
            $hist_q = "SELECT a.date, a.status, s.subject_name 
                       FROM attendance a 
                       LEFT JOIN subjects s ON a.subject_id = s.id 
                       WHERE a.student_id = ? AND a.institution_id = ?
                       ORDER BY a.date DESC LIMIT ? OFFSET ?";
        }

        if ($stmt = $this->conn->prepare($hist_q)) {
            $stmt->bind_param("iiii", $student_id, $inst_id, $limit, $offset);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $history[] = $row;
            }
            $stmt->close();
        }

        // 3. Count for Pagination
        $total_rows = 0;
        if ($is_daily) {
            $count_q = $this->conn->prepare("SELECT COUNT(*) as total FROM global_attendance WHERE student_id = ? AND institution_id = ?");
        } else {
            $count_q = $this->conn->prepare("SELECT COUNT(*) as total FROM attendance WHERE student_id = ? AND institution_id = ?");
        }
        if ($count_q) {
            $count_q->bind_param("ii", $student_id, $inst_id);
            $count_q->execute();
            $total_rows = (int)($count_q->get_result()->fetch_assoc()['total'] ?? 0);
            $count_q->close();
        }
        $total_pages = max(1, (int)ceil($total_rows / $limit));

        return [
            'is_daily'    => $is_daily,
            'stats'       => $stats,
            'percentage'  => $percentage,
            'history'     => $history,
            'page'        => $page,
            'total_rows'  => $total_rows,
            'total_pages' => $total_pages,
            'type'        => $type
        ];
    }
}
