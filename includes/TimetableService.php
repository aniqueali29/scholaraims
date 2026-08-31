<?php
/**
 * TimetableService - Encapsulates all scheduling, period management,
 * teacher/room conflict detection, timetable copying, and grid assembly.
 * Part of ScholarAIMS ERP Architectural Modularization.
 */

if (!defined('SCHOLARAIMS_ROOT')) {
    define('SCHOLARAIMS_ROOT', dirname(__DIR__));
}

class TimetableService {
    private mysqli $conn;
    private int $institution_id;
    private int $active_session_id;

    public function __construct(mysqli $conn, int $institution_id, int $active_session_id = 0) {
        $this->conn = $conn;
        $this->institution_id = $institution_id;
        $this->active_session_id = $active_session_id;
    }

    /**
     * Get filter options (classes, technologies, subjects, staff list).
     */
    public function getFilterOptions(?int $user_id = null, string $user_role = ''): array {
        $classes = [];
        $c_stmt = $this->conn->prepare("
            SELECT DISTINCT class_name FROM (
                SELECT class_name FROM students WHERE institution_id = ? AND status = 'active' AND class_name != '' AND class_name IS NOT NULL
                UNION
                SELECT class_name FROM subjects WHERE institution_id = ? AND class_name != '' AND class_name IS NOT NULL
            ) AS combined_classes
            ORDER BY class_name
        ");
        $c_stmt->bind_param("ii", $this->institution_id, $this->institution_id);
        $c_stmt->execute();
        $c_res = $c_stmt->get_result();
        while ($r = $c_res->fetch_assoc()) {
            $cn = trim($r['class_name']);
            if (!empty($cn)) $classes[] = $cn;
        }
        $c_stmt->close();
        natsort($classes);
        $classes = array_values($classes);

        // Fetch User Assigned Technologies
        $is_restricted_role = in_array(strtolower($user_role), ['teacher', 'staff', 'hod', 'coordinator']);
        $user_tech_ids = [];
        if (!empty($user_id)) {
            $tech_stmt = $this->conn->prepare("SELECT technology_id FROM user_technologies WHERE user_id = ?");
            $tech_stmt->bind_param("i", $user_id);
            $tech_stmt->execute();
            $tech_res = $tech_stmt->get_result();
            while ($t_row = $tech_res->fetch_assoc()) {
                $user_tech_ids[] = (int)$t_row['technology_id'];
            }
            $tech_stmt->close();
        }

        $technologies = [];
        if ($is_restricted_role && !empty($user_tech_ids)) {
            $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
            $tech_query = "SELECT t.id, t.name as tech_name, d.name as dept_name 
                           FROM technologies t 
                           JOIN departments d ON t.dept_id = d.id 
                           WHERE d.institution_id = ? AND t.id IN ($tech_ph)
                           ORDER BY d.name, t.name";
            if ($stmt = $this->conn->prepare($tech_query)) {
                $stmt->bind_param("i" . str_repeat("i", count($user_tech_ids)), $this->institution_id, ...$user_tech_ids);
                $stmt->execute();
                $result = $stmt->get_result();
                while ($result && $row = $result->fetch_assoc()) {
                    $technologies[] = $row;
                }
                $stmt->close();
            }
        } else {
            $tech_query = "SELECT t.id, t.name as tech_name, d.name as dept_name 
                           FROM technologies t 
                           JOIN departments d ON t.dept_id = d.id 
                           WHERE d.institution_id = ? 
                           ORDER BY d.name, t.name";
            if ($stmt = $this->conn->prepare($tech_query)) {
                $stmt->bind_param("i", $this->institution_id);
                $stmt->execute();
                $result = $stmt->get_result();
                while ($result && $row = $result->fetch_assoc()) {
                    $technologies[] = $row;
                }
                $stmt->close();
            }
        }

        // Subjects
        $subjects = [];
        $sub_stmt = $this->conn->prepare("SELECT id, subject_name, class_name, section, technology_id FROM subjects WHERE institution_id = ? ORDER BY subject_name");
        $sub_stmt->bind_param("i", $this->institution_id);
        $sub_stmt->execute();
        $sub_res = $sub_stmt->get_result();
        while ($r = $sub_res->fetch_assoc()) {
            $subjects[] = $r;
        }
        $sub_stmt->close();

        // Staff
        $staff = [];
        $st_stmt = $this->conn->prepare("SELECT id, name FROM users WHERE institution_id = ? AND role = 'staff' ORDER BY name");
        $st_stmt->bind_param("i", $this->institution_id);
        $st_stmt->execute();
        $st_res = $st_stmt->get_result();
        while ($r = $st_res->fetch_assoc()) {
            $staff[] = $r;
        }
        $st_stmt->close();

        return [
            'classes'            => $classes,
            'technologies'       => $technologies,
            'subjects'           => $subjects,
            'staff'              => $staff,
            'is_restricted_role' => $is_restricted_role,
            'user_tech_ids'      => $user_tech_ids
        ];
    }

    /**
     * Get distinct sections for a class from students and subjects.
     */
    public function getSectionsForClass(string $class_name): array {
        $secs = [];
        if (empty($class_name)) return $secs;

        $union_stmt = $this->conn->prepare("
            SELECT DISTINCT section FROM (
                SELECT section FROM students WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND class_name = ? AND section IS NOT NULL AND section != ''
                UNION
                SELECT section FROM subjects WHERE institution_id = ? AND class_name = ? AND section IS NOT NULL AND section != ''
            ) AS combined_sections
        ");
        $union_stmt->bind_param("iiisis", $this->institution_id, $this->active_session_id, $this->active_session_id, $class_name, $this->institution_id, $class_name);
        $union_stmt->execute();
        $union_res = $union_stmt->get_result();
        while ($sr = $union_res->fetch_assoc()) {
            $secs[] = $sr['section'];
        }
        $union_stmt->close();
        natsort($secs);
        return array_values($secs);
    }

    /**
     * Build 7-day schedule grid for Class / Section / Technology.
     */
    public function getClassTimetable(string $class_name, string $section = '', int $selected_technology = 0, bool $is_restricted_role = false, array $user_tech_ids = []): array {
        $entries = [];
        if (empty($class_name)) return $entries;

        $sql = "SELECT t.*, s.subject_name, u.name as teacher_name 
                FROM timetables t 
                LEFT JOIN subjects s ON t.subject_id = s.id 
                LEFT JOIN users u ON t.staff_id = u.id 
                WHERE t.institution_id = ? AND (t.session_id = ? OR ? = -1) AND t.class_name = ?";
        
        $params = [$this->institution_id, $this->active_session_id, $this->active_session_id, $class_name];
        $types = "iiis";

        if ($section !== '') {
            $sql .= " AND (t.section = ? OR t.section IS NULL OR t.section = '')";
            $params[] = $section;
            $types .= "s";
        }

        if ($selected_technology > 0) {
            $sql .= " AND (t.technology_id = ? OR s.technology_id = ? OR t.technology_id = 0 OR t.technology_id IS NULL OR s.technology_id = 0 OR s.technology_id IS NULL)";
            $params[] = $selected_technology;
            $params[] = $selected_technology;
            $types .= "ii";
        } elseif ($is_restricted_role && !empty($user_tech_ids)) {
            $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
            $sql .= " AND (t.technology_id IN ($tech_ph) OR s.technology_id IN ($tech_ph) OR t.technology_id = 0 OR t.technology_id IS NULL OR s.technology_id = 0 OR s.technology_id IS NULL)";
            foreach ($user_tech_ids as $tid) { $params[] = $tid; $types .= "i"; }
            foreach ($user_tech_ids as $tid) { $params[] = $tid; $types .= "i"; }
        }

        $sql .= " ORDER BY t.start_time";

        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $db_day = ucfirst(strtolower(trim($r['day_of_week'])));
            $entries[$db_day][] = $r;
        }
        $stmt->close();
        return $entries;
    }

    /**
     * Build weekly schedule for a specific Teacher.
     */
    public function getTeacherTimetable(int $teacher_id, int $selected_technology = 0, bool $is_restricted_role = false, array $user_tech_ids = []): array {
        $entries = [];
        if ($teacher_id <= 0) return $entries;

        $sql = "SELECT t.*, s.subject_name, u.name as teacher_name 
                FROM timetables t 
                LEFT JOIN subjects s ON t.subject_id = s.id 
                LEFT JOIN users u ON t.staff_id = u.id 
                WHERE t.institution_id = ? AND (t.session_id = ? OR ? = -1) AND t.staff_id = ?";
        
        $params = [$this->institution_id, $this->active_session_id, $this->active_session_id, $teacher_id];
        $types = "iiii";

        if ($selected_technology > 0) {
            $sql .= " AND (t.technology_id = ? OR s.technology_id = ? OR t.technology_id = 0 OR t.technology_id IS NULL OR s.technology_id = 0 OR s.technology_id IS NULL)";
            $params[] = $selected_technology;
            $params[] = $selected_technology;
            $types .= "ii";
        } elseif ($is_restricted_role && !empty($user_tech_ids)) {
            $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
            $sql .= " AND (t.technology_id IN ($tech_ph) OR s.technology_id IN ($tech_ph) OR t.technology_id = 0 OR t.technology_id IS NULL OR s.technology_id = 0 OR s.technology_id IS NULL)";
            foreach ($user_tech_ids as $tid) { $params[] = $tid; $types .= "i"; }
            foreach ($user_tech_ids as $tid) { $params[] = $tid; $types .= "i"; }
        }

        $sql .= " ORDER BY t.start_time";

        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $db_day = ucfirst(strtolower(trim($r['day_of_week'])));
            $entries[$db_day][] = $r;
        }
        $stmt->close();
        return $entries;
    }

    /**
     * Build Teacher Availability Heatmap for a given day.
     */
    public function getAvailabilityHeatmap(string $day, array $staff_list): array {
        $avail_entries = [];
        $sql = "SELECT t.*, s.subject_name, u.name as teacher_name 
                FROM timetables t 
                LEFT JOIN subjects s ON t.subject_id = s.id 
                LEFT JOIN users u ON t.staff_id = u.id 
                WHERE t.institution_id = ? AND (t.session_id = ? OR ? = -1) AND t.day_of_week = ?
                ORDER BY u.name, t.start_time";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("iiis", $this->institution_id, $this->active_session_id, $this->active_session_id, $day);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $staff_id = $r['staff_id'];
            if ($r['is_break'] && (empty($staff_id) || $staff_id == 0)) {
                foreach ($staff_list as $st) {
                    $cloned_r = $r;
                    $cloned_r['staff_id'] = $st['id'];
                    $avail_entries[$st['id']][] = $cloned_r;
                }
            } else {
                $avail_entries[$staff_id][] = $r;
            }
        }
        $stmt->close();
        return $avail_entries;
    }

    /**
     * Check conflicts for a slot without saving (AJAX conflict check).
     */
    public function checkSlotConflicts(array $data): array {
        $slot_id = (int)($data['slot_id'] ?? 0);
        $day = $data['day'] ?? '';
        $start = $data['start_time'] ?? '';
        $end = $data['end_time'] ?? '';
        $class_name = $data['class_name'] ?? '';
        $staff_id = (int)($data['staff_id'] ?? 0);
        $room = trim($data['room_number'] ?? '');
        $section = !empty($data['section']) ? trim($data['section']) : null;
        $tech_id = !empty($data['technology_id']) ? (int)$data['technology_id'] : null;

        if (empty($day) || empty($start) || empty($end)) {
            return ['status' => 'error', 'message' => 'Incomplete data', 'conflicts' => []];
        }

        $conflicts = [];

        // 1. Class & Section Check
        $class_sql = "SELECT id FROM timetables 
                      WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND day_of_week = ? 
                      AND start_time < ? AND end_time > ? AND id != ? AND class_name = ?
                      AND (technology_id = ? OR technology_id IS NULL OR ? IS NULL)";
        
        if ($section !== null) {
            $class_sql .= " AND (section = ? OR section IS NULL OR section = '')";
            $stmt = $this->conn->prepare($class_sql);
            $stmt->bind_param("iiisssisiis", $this->institution_id, $this->active_session_id, $this->active_session_id, $day, $end, $start, $slot_id, $class_name, $tech_id, $tech_id, $section);
        } else {
            $stmt = $this->conn->prepare($class_sql);
            $stmt->bind_param("iiisssisii", $this->institution_id, $this->active_session_id, $this->active_session_id, $day, $end, $start, $slot_id, $class_name, $tech_id, $tech_id);
        }
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            $conflicts[] = "Class already has a slot at this time.";
        }
        $stmt->close();

        // 2. Teacher Check
        if ($staff_id > 0) {
            $stmt = $this->conn->prepare("SELECT id FROM timetables 
                                   WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND day_of_week = ? 
                                   AND start_time < ? AND end_time > ? AND id != ? AND staff_id = ?");
            $stmt->bind_param("iiisssii", $this->institution_id, $this->active_session_id, $this->active_session_id, $day, $end, $start, $slot_id, $staff_id);
            $stmt->execute();
            if ($stmt->get_result()->num_rows > 0) {
                $conflicts[] = "Teacher is already busy at this time.";
            }
            $stmt->close();
        }

        // 3. Room Check
        if (!empty($room)) {
            $stmt = $this->conn->prepare("SELECT id FROM timetables 
                                   WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND day_of_week = ? 
                                   AND start_time < ? AND end_time > ? AND id != ? AND room_number = ?");
            $stmt->bind_param("iiisssis", $this->institution_id, $this->active_session_id, $this->active_session_id, $day, $end, $start, $slot_id, $room);
            $stmt->execute();
            if ($stmt->get_result()->num_rows > 0) {
                $room_esc = htmlspecialchars($room, ENT_QUOTES, 'UTF-8');
                $conflicts[] = "Room $room_esc is occupied at this time.";
            }
            $stmt->close();
        }

        return [
            'status'    => 'success',
            'message'   => count($conflicts) . ' conflicts found',
            'conflicts' => $conflicts
        ];
    }

    /**
     * Save or update a timetable slot with mutex locking and transaction safety.
     */
    public function saveSlot(int $user_id, string $user_email, array $data): array {
        $class_name = trim($data['class_name'] ?? '');
        $subject_id = (int)($data['subject_id'] ?? 0);
        $staff_id = (int)($data['staff_id'] ?? 0);
        $day = $data['day'] ?? '';
        $start = $data['start_time'] ?? '';
        $end = $data['end_time'] ?? '';
        $room = trim($data['room_number'] ?? '');
        $slot_id = (int)($data['slot_id'] ?? 0);
        $is_break = isset($data['is_break']) && $data['is_break'] ? 1 : 0;
        $break_label = trim($data['break_label'] ?? '');
        $section = !empty($data['section']) ? trim($data['section']) : null;
        $tech_id = (int)($data['technology_id'] ?? 0);

        if ($is_break) {
            $subject_id = null;
            $staff_id = null;
            $tech_id = $tech_id > 0 ? $tech_id : null;
            $room = '';
        } else {
            $subject_id = $subject_id > 0 ? $subject_id : null;
            $staff_id = $staff_id > 0 ? $staff_id : null;
            $tech_id = $tech_id > 0 ? $tech_id : null;
        }

        if (empty($class_name) || empty($day) || empty($start) || empty($end)) {
            return ['status' => 'error', 'message' => 'Missing required fields.'];
        }

        $valid_day_names = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        if (!in_array($day, $valid_day_names)) {
            return ['status' => 'error', 'message' => 'Invalid day selected.'];
        }

        if (strtotime($end) <= strtotime($start)) {
            return ['status' => 'error', 'message' => 'End time must be after start time.'];
        }

        // Validate Class existence
        $class_exists = 0;
        $val_stmt = $this->conn->prepare("SELECT COUNT(*) FROM students WHERE institution_id = ? AND class_name = ? AND status = 'active'");
        $val_stmt->bind_param("is", $this->institution_id, $class_name);
        $val_stmt->execute();
        $val_stmt->bind_result($class_exists);
        $val_stmt->fetch();
        $val_stmt->close();

        if ($class_exists == 0) {
            $val_stmt = $this->conn->prepare("SELECT COUNT(*) FROM subjects WHERE institution_id = ? AND class_name = ?");
            $val_stmt->bind_param("is", $this->institution_id, $class_name);
            $val_stmt->execute();
            $val_stmt->bind_result($class_exists);
            $val_stmt->fetch();
            $val_stmt->close();
        }

        if ($class_exists == 0) {
            return ['status' => 'error', 'message' => 'Invalid class name provided.'];
        }

        if ($slot_id > 0) {
            $slotStmt = $this->conn->prepare('SELECT id FROM timetables WHERE id = ? AND institution_id = ? AND (session_id = ? OR ? = -1)');
            $slotStmt->bind_param('iiii', $slot_id, $this->institution_id, $this->active_session_id, $this->active_session_id);
            $slotStmt->execute();
            $slotExists = (bool)$slotStmt->get_result()->fetch_assoc();
            $slotStmt->close();
            if (!$slotExists) {
                return ['status' => 'error', 'message' => 'Timetable slot not found.'];
            }
        }

        if (!$is_break && $subject_id !== null) {
            $subjectStmt = $this->conn->prepare('SELECT class_name FROM subjects WHERE id = ? AND institution_id = ?');
            $subjectStmt->bind_param('ii', $subject_id, $this->institution_id);
            $subjectStmt->execute();
            $subject = $subjectStmt->get_result()->fetch_assoc();
            $subjectStmt->close();
            if (!$subject || $subject['class_name'] !== $class_name) {
                return ['status' => 'error', 'message' => 'Invalid subject selected for this class.'];
            }
        }

        if (!$is_break && $staff_id !== null) {
            $staffStmt = $this->conn->prepare("SELECT id FROM users WHERE id = ? AND institution_id = ? AND role NOT IN ('super_admin', 'institution_admin', 'student')");
            $staffStmt->bind_param('ii', $staff_id, $this->institution_id);
            $staffStmt->execute();
            $staffExists = (bool)$staffStmt->get_result()->fetch_assoc();
            $staffStmt->close();
            if (!$staffExists) {
                return ['status' => 'error', 'message' => 'Invalid teacher selected.'];
            }
        }

        if ($tech_id !== null) {
            $techStmt = $this->conn->prepare('SELECT t.id FROM technologies t JOIN departments d ON d.id = t.dept_id WHERE t.id = ? AND d.institution_id = ?');
            $techStmt->bind_param('ii', $tech_id, $this->institution_id);
            $techStmt->execute();
            $techExists = (bool)$techStmt->get_result()->fetch_assoc();
            $techStmt->close();
            if (!$techExists) {
                return ['status' => 'error', 'message' => 'Invalid technology selected.'];
            }
        }

        // Validate Section existence
        if ($section !== null) {
            $sec_exists = 0;
            $val_stmt = $this->conn->prepare("SELECT COUNT(*) FROM students WHERE institution_id = ? AND class_name = ? AND section = ? AND status = 'active'");
            $val_stmt->bind_param("iss", $this->institution_id, $class_name, $section);
            $val_stmt->execute();
            $val_stmt->bind_result($sec_exists);
            $val_stmt->fetch();
            $val_stmt->close();

            if ($sec_exists == 0) {
                $val_stmt = $this->conn->prepare("SELECT COUNT(*) FROM subjects WHERE institution_id = ? AND class_name = ? AND section = ?");
                $val_stmt->bind_param("iss", $this->institution_id, $class_name, $section);
                $val_stmt->execute();
                $val_stmt->bind_result($sec_exists);
                $val_stmt->fetch();
                $val_stmt->close();
            }

            if ($sec_exists == 0) {
                return ['status' => 'error', 'message' => 'Invalid section provided for this class.'];
            }
        }

        $color = $data['color_code'] ?? '#3b82f6';
        $repeat_days = $data['repeat_days'] ?? [];
        if (!is_array($repeat_days)) $repeat_days = [];
        
        if ($slot_id > 0) {
            $repeat_days = [];
        } else {
            $repeat_days = array_intersect($repeat_days, $valid_day_names);
        }

        $all_days = array_unique(array_merge([$day], $repeat_days));
        $success_count = 0;
        $error_msgs = [];

        // Mutex locking
        $lock_name = "timetable_lock_" . $this->institution_id . "_" . md5($class_name);
        $lock_acquired = false;
        $this->conn->begin_transaction();

        try {
            $lock_stmt = $this->conn->prepare("SELECT GET_LOCK(?, 15)");
            $lock_stmt->bind_param("s", $lock_name);
            $lock_stmt->execute();
            $lock_res = $lock_stmt->get_result()->fetch_row()[0];
            $lock_stmt->close();

            if ($lock_res != 1) {
                return ['status' => 'error', 'message' => 'System is busy. Please try again.'];
            }
            $lock_acquired = true;

            foreach ($all_days as $target_day) {
                // Check overlaps
                $ov_sql = "SELECT t.id, t.start_time, t.end_time, t.is_break, t.break_label, s.subject_name FROM timetables t 
                           LEFT JOIN subjects s ON t.subject_id = s.id 
                           WHERE t.institution_id = ? AND (t.session_id = ? OR ? = -1) AND t.class_name = ? AND t.day_of_week = ? 
                           AND t.start_time < ? AND t.end_time > ? AND t.id != ?
                           AND (t.technology_id = ? OR t.technology_id IS NULL OR ? IS NULL)";
                
                if ($section !== null) {
                    $ov_sql_run = $ov_sql . " AND (t.section = ? OR t.section IS NULL OR t.section = '')";
                    $ov_stmt = $this->conn->prepare($ov_sql_run);
                    $ov_stmt->bind_param("iiissssiiis", $this->institution_id, $this->active_session_id, $this->active_session_id, $class_name, $target_day, $end, $start, $slot_id, $tech_id, $tech_id, $section);
                } else {
                    $ov_stmt = $this->conn->prepare($ov_sql);
                    $ov_stmt->bind_param("iiissssiis", $this->institution_id, $this->active_session_id, $this->active_session_id, $class_name, $target_day, $end, $start, $slot_id, $tech_id, $tech_id);
                }
                
                $ov_stmt->execute();
                $ov_res = $ov_stmt->get_result();
                if ($ov_res->num_rows > 0) {
                    $conflicts_info = [];
                    while ($c_res = $ov_res->fetch_assoc()) {
                        $label = $c_res['is_break'] ? ($c_res['break_label'] ?: 'Break') : ($c_res['subject_name'] ?: 'Subject');
                        $label_esc = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
                        $t_start = date('h:i A', strtotime($c_res['start_time']));
                        $t_end = date('h:i A', strtotime($c_res['end_time']));
                        $conflicts_info[] = "'$label_esc' ($t_start - $t_end)";
                    }
                    $error_msgs[] = "Conflict on $target_day: overlaps with " . implode(', ', $conflicts_info) . ".";
                    $ov_stmt->close();
                    continue;
                }
                $ov_stmt->close();

                // Teacher check
                if (!$is_break && $staff_id > 0) {
                    $t_stmt = $this->conn->prepare("SELECT id FROM timetables WHERE institution_id=? AND (session_id = ? OR ? = -1) AND staff_id=? AND day_of_week=? AND start_time < ? AND end_time > ? AND id != ?");
                    $t_stmt->bind_param("iiiisssi", $this->institution_id, $this->active_session_id, $this->active_session_id, $staff_id, $target_day, $end, $start, $slot_id);
                    $t_stmt->execute();
                    if ($t_stmt->get_result()->num_rows > 0) {
                        $error_msgs[] = "Teacher busy on $target_day skipping.";
                        $t_stmt->close();
                        continue;
                    }
                    $t_stmt->close();
                }

                // Room check
                if (!$is_break && !empty($room)) {
                    $r_stmt = $this->conn->prepare("SELECT id FROM timetables WHERE institution_id=? AND (session_id = ? OR ? = -1) AND day_of_week=? AND start_time < ? AND end_time > ? AND id != ? AND room_number=?");
                    $r_stmt->bind_param("iiisssis", $this->institution_id, $this->active_session_id, $this->active_session_id, $target_day, $end, $start, $slot_id, $room);
                    $r_stmt->execute();
                    if ($r_stmt->get_result()->num_rows > 0) {
                        $room_esc = htmlspecialchars($room, ENT_QUOTES, 'UTF-8');
                        $error_msgs[] = "Room $room_esc occupied on $target_day skipping.";
                        $r_stmt->close();
                        continue;
                    }
                    $r_stmt->close();
                }

                if ($slot_id > 0 && $target_day === $day) {
                    // Update
                    $stmt = $this->conn->prepare("UPDATE timetables SET class_name=?, section=?, subject_id=?, technology_id=?, is_break=?, break_label=?, staff_id=?, day_of_week=?, start_time=?, end_time=?, room_number=?, color_code=? WHERE id=? AND institution_id=?");
                    $stmt->bind_param("ssiiisisssssii", $class_name, $section, $subject_id, $tech_id, $is_break, $break_label, $staff_id, $target_day, $start, $end, $room, $color, $slot_id, $this->institution_id);
                } else {
                    // Insert
                    $stmt = $this->conn->prepare("INSERT INTO timetables (institution_id, session_id, class_name, section, subject_id, technology_id, is_break, break_label, staff_id, day_of_week, start_time, end_time, room_number, color_code, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("iissiiisisssssi", $this->institution_id, $this->active_session_id, $class_name, $section, $subject_id, $tech_id, $is_break, $break_label, $staff_id, $target_day, $start, $end, $room, $color, $user_id);
                }
                
                if ($stmt->execute()) {
                    $success_count++;
                } else {
                    $error_msgs[] = "DB Error on $target_day: " . $stmt->error;
                }
                $stmt->close();
            }

            if ($success_count > 0) {
                // Log context
                $sub_log = $is_break ? ($break_label ?: 'Break') : 'Unknown Subject';
                if (!$is_break && $subject_id > 0) {
                    $gs = $this->conn->prepare("SELECT subject_name FROM subjects WHERE id = ?");
                    $gs->bind_param("i", $subject_id);
                    $gs->execute();
                    $sub_log = $gs->get_result()->fetch_assoc()['subject_name'] ?? 'Unknown Subject';
                    $gs->close();
                }

                $tech_log = '';
                if ($tech_id > 0) {
                    $gt = $this->conn->prepare("SELECT name FROM technologies WHERE id = ?");
                    $gt->bind_param("i", $tech_id);
                    $gt->execute();
                    $tech_log = $gt->get_result()->fetch_assoc()['name'] ?? '';
                    $gt->close();
                }

                $staff_log = 'TBA';
                if ($staff_id > 0) {
                    $gst = $this->conn->prepare("SELECT name FROM users WHERE id = ?");
                    $gst->bind_param("i", $staff_id);
                    $gst->execute();
                    $staff_log = $gst->get_result()->fetch_assoc()['name'] ?? 'Unknown Staff';
                    $gst->close();
                }

                $time_log = date('h:i A', strtotime($start)) . " - " . date('h:i A', strtotime($end));
                $details = "Subject: $sub_log" . ($tech_log ? " [Tech: $tech_log]" : "") . " | Sec: " . ($section ?: 'Common') . " | Teacher: $staff_log | Time: $time_log";
                
                $full_log = "Saved/Updated $success_count slots for Class: $class_name ($details) on $day";
                if (!empty($repeat_days)) {
                    $full_log .= " (Repeated: " . implode(', ', $repeat_days) . ")";
                }

                if (function_exists('logAdminAction')) {
                    logAdminAction($this->conn, $this->institution_id, $user_email, "TIMETABLE_SAVE", $full_log);
                }
                $this->conn->commit();

                $msg = ($success_count == 1) ? "Slot saved successfully." : "$success_count slots saved successfully.";
                if (!empty($error_msgs)) $msg .= " Some skipped due to conflicts.";
                return ['status' => 'success', 'message' => $msg];
            } else {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => "Failed to save any slots. Conflicts: " . implode(", ", $error_msgs)];
            }
        } catch (Exception $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'An error occurred: ' . $e->getMessage()];
        } finally {
            if ($lock_acquired) {
                $rel_stmt = $this->conn->prepare("SELECT RELEASE_LOCK(?)");
                $rel_stmt->bind_param("s", $lock_name);
                $rel_stmt->execute();
                $rel_stmt->close();
            }
        }
    }

    /**
     * Delete a slot.
     */
    public function deleteSlot(int $slot_id, string $user_email): array {
        $get_info = $this->conn->prepare("SELECT t.class_name, t.day_of_week, COALESCE(s.subject_name, t.break_label) as subject_name FROM timetables t LEFT JOIN subjects s ON t.subject_id = s.id WHERE t.id = ?");
        $get_info->bind_param("i", $slot_id);
        $get_info->execute();
        $slot_info = $get_info->get_result()->fetch_assoc();
        $get_info->close();

        $stmt = $this->conn->prepare("DELETE FROM timetables WHERE id=? AND institution_id=? AND (session_id = ? OR ? = -1)");
        $stmt->bind_param("iiii", $slot_id, $this->institution_id, $this->active_session_id, $this->active_session_id);
        
        if ($stmt->execute()) {
            $slot_desc = ($slot_info['subject_name'] ?? 'Unknown') . " (" . ($slot_info['class_name'] ?? 'Unknown') . " - " . ($slot_info['day_of_week'] ?? 'Unknown') . ")";
            if (function_exists('logAdminAction')) {
                logAdminAction($this->conn, $this->institution_id, $user_email, "TIMETABLE_DELETE", "Removed timetable slot: $slot_desc (ID: $slot_id)");
            }
            $stmt->close();
            return ['status' => 'success', 'message' => 'Slot removed'];
        } else {
            $stmt->close();
            return ['status' => 'error', 'message' => 'Delete failed'];
        }
    }

    /**
     * Duplicate a slot as an unassigned draft.
     */
    public function duplicateSlot(int $slot_id, string $user_email): array {
        $get = $this->conn->prepare("SELECT t.*, s.subject_name FROM timetables t LEFT JOIN subjects s ON t.subject_id = s.id WHERE t.id=? AND t.institution_id=? AND (t.session_id = ? OR ? = -1)");
        $get->bind_param("iiii", $slot_id, $this->institution_id, $this->active_session_id, $this->active_session_id);
        $get->execute();
        $slot = $get->get_result()->fetch_assoc();
        $get->close();

        if (!$slot) {
            return ['status' => 'error', 'message' => 'Original slot not found'];
        }

        $ins = $this->conn->prepare("INSERT INTO timetables (institution_id, session_id, class_name, section, subject_id, technology_id, is_break, break_label, staff_id, day_of_week, start_time, end_time, room_number) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $empty_time = '00:00:00';
        $no_staff = null;
        $no_room = '';
        
        $dup_subject_id = !empty($slot['subject_id']) && (int)$slot['subject_id'] > 0 ? (int)$slot['subject_id'] : null;
        $dup_tech_id = !empty($slot['technology_id']) && (int)$slot['technology_id'] > 0 ? (int)$slot['technology_id'] : null;
        if ($slot['is_break']) {
            $dup_subject_id = null;
            $dup_tech_id = $dup_tech_id > 0 ? $dup_tech_id : null;
        }

        $ins->bind_param("iissiiisissss", 
            $this->institution_id, 
            $slot['session_id'], 
            $slot['class_name'], 
            $slot['section'],
            $dup_subject_id, 
            $dup_tech_id,
            $slot['is_break'], 
            $slot['break_label'], 
            $no_staff, 
            $slot['day_of_week'], 
            $empty_time, 
            $empty_time, 
            $no_room
        );

        if ($ins->execute()) {
            $subj_name = $slot['subject_name'] ?? ($slot['is_break'] ? $slot['break_label'] : 'Unknown');
            if (function_exists('logAdminAction')) {
                logAdminAction($this->conn, $this->institution_id, $user_email, "TIMETABLE_DUPLICATE", "Duplicated timetable slot for $subj_name in {$slot['class_name']} (Original ID: $slot_id)");
            }
            $ins->close();
            return ['status' => 'success', 'message' => 'Slot duplicated successfully'];
        } else {
            $err = $ins->error;
            $ins->close();
            return ['status' => 'error', 'message' => 'Duplication failed: ' . $err];
        }
    }

    /**
     * Copy entire timetable across classes/sections.
     */
    public function copyTimetable(string $user_email, array $data): array {
        $from_class = $data['from_class'] ?? '';
        $from_section = $data['from_section'] ?? '';
        $to_class = $data['to_class'] ?? '';
        $to_section = $data['to_section'] ?? '';
        $replace = isset($data['replace_existing']) && $data['replace_existing'] == '1';

        if ($from_class === $to_class && $from_section === $to_section) {
            return ['status' => 'error', 'message' => 'Source and Target (Class & Section) cannot be exactly the same.'];
        }

        // Fetch source slots
        $src_sql = "SELECT t.*, s.subject_name 
                    FROM timetables t
                    LEFT JOIN subjects s ON t.subject_id = s.id
                    WHERE t.institution_id = ? AND (t.session_id = ? OR ? = -1) AND t.class_name = ?";
        
        if ($from_section !== '') {
            $src_sql .= " AND t.section = ?";
            $src_stmt = $this->conn->prepare($src_sql);
            $src_stmt->bind_param("iiiss", $this->institution_id, $this->active_session_id, $this->active_session_id, $from_class, $from_section);
        } else {
            $src_stmt = $this->conn->prepare($src_sql);
            $src_stmt->bind_param("iiis", $this->institution_id, $this->active_session_id, $this->active_session_id, $from_class);
        }
        $src_stmt->execute();
        $source_slots = $src_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $src_stmt->close();

        if (empty($source_slots)) {
            return ['status' => 'error', 'message' => 'Source class timetable is empty.'];
        }

        $lock_name = "timetable_lock_" . $this->institution_id . "_" . md5($to_class);
        $lock_acquired = false;
        $this->conn->begin_transaction();
        
        try {
            $lock_stmt = $this->conn->prepare("SELECT GET_LOCK(?, 30)"); 
            $lock_stmt->bind_param("s", $lock_name);
            $lock_stmt->execute();
            $lock_res = $lock_stmt->get_result()->fetch_row()[0];
            $lock_stmt->close();

            if ($lock_res != 1) {
                return ['status' => 'error', 'message' => 'System is busy processing this class. Please wait.'];
            }
            $lock_acquired = true;

            if ($replace) {
                $del_sql = "DELETE FROM timetables WHERE institution_id=? AND (session_id = ? OR ? = -1) AND class_name=?";
                if ($to_section !== '') {
                    $del_sql .= " AND section=?";
                    $del = $this->conn->prepare($del_sql);
                    $del->bind_param("iiiss", $this->institution_id, $this->active_session_id, $this->active_session_id, $to_class, $to_section);
                } else {
                    $del = $this->conn->prepare($del_sql);
                    $del->bind_param("iiis", $this->institution_id, $this->active_session_id, $this->active_session_id, $to_class);
                }
                $del->execute();
                $del->close();
            }

            $tgt_subjects = [];
            $sub_map_stmt = $this->conn->prepare("SELECT id, subject_name FROM subjects WHERE institution_id=? AND class_name=?");
            $sub_map_stmt->bind_param("is", $this->institution_id, $to_class);
            $sub_map_stmt->execute();
            $sub_map_res = $sub_map_stmt->get_result();
            while ($sr = $sub_map_res->fetch_assoc()) {
                $tgt_subjects[strtolower(trim($sr['subject_name']))] = $sr['id'];
            }
            $sub_map_stmt->close();
            $total_source = count($source_slots);
            $copied_count = 0;
            $skipped_subject = 0;
            $skipped_conflict = 0;

            $check_conflict_stmt_sec = $this->conn->prepare("SELECT id FROM timetables 
                WHERE institution_id=? AND day_of_week=? 
                AND ((class_name=? AND (section=? OR section IS NULL OR section = '') AND start_time < ? AND end_time > ?)
                  OR (staff_id = ? AND staff_id > 0 AND start_time < ? AND end_time > ?)
                  OR (room_number = ? AND room_number != '' AND start_time < ? AND end_time > ?)
                ) LIMIT 1");

            $check_conflict_stmt_all = $this->conn->prepare("SELECT id FROM timetables 
                WHERE institution_id=? AND day_of_week=? 
                AND ((class_name=? AND start_time < ? AND end_time > ?)
                  OR (staff_id = ? AND staff_id > 0 AND start_time < ? AND end_time > ?)
                  OR (room_number = ? AND room_number != '' AND start_time < ? AND end_time > ?)
                ) LIMIT 1");

            $ins_stmt = $this->conn->prepare("INSERT INTO timetables (institution_id, session_id, class_name, section, subject_id, technology_id, is_break, break_label, staff_id, day_of_week, start_time, end_time, room_number) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

            foreach ($source_slots as $slot) {
                $new_subject_id = $slot['subject_id'];
                if (!$slot['is_break'] && !empty($slot['subject_name'])) {
                    $sub_key = strtolower(trim($slot['subject_name']));
                    if (isset($tgt_subjects[$sub_key])) {
                        $new_subject_id = $tgt_subjects[$sub_key];
                    } else {
                        $new_subject_id = null;
                        $skipped_subject++;
                    }
                }

                $s_staff = (int)$slot['staff_id'];
                $new_tech_id = (int)$slot['technology_id'];

                if ($slot['is_break']) {
                    $new_subject_id = null;
                    $s_staff = null;
                    $new_tech_id = $new_tech_id > 0 ? $new_tech_id : null;
                } else {
                    $new_subject_id = $new_subject_id > 0 ? $new_subject_id : null;
                    $s_staff = $s_staff > 0 ? $s_staff : null;
                    $new_tech_id = $new_tech_id > 0 ? $new_tech_id : null;
                }

                $s_room = trim($slot['room_number'] ?? '');
                $s_start = $slot['start_time'];
                $s_end = $slot['end_time'];
                $s_day = $slot['day_of_week'];

                if ($to_section !== '') {
                    $check_conflict_stmt_sec->bind_param("isssssisssss", 
                        $this->institution_id, $s_day, 
                        $to_class, $to_section, $s_end, $s_start,
                        $s_staff, $s_end, $s_start,
                        $s_room, $s_end, $s_start
                    );
                    $check_stmt = $check_conflict_stmt_sec;
                } else {
                    $check_conflict_stmt_all->bind_param("issssisssss", 
                        $this->institution_id, $s_day, 
                        $to_class, $s_end, $s_start,
                        $s_staff, $s_end, $s_start,
                        $s_room, $s_end, $s_start
                    );
                    $check_stmt = $check_conflict_stmt_all;
                }

                $check_stmt->execute();
                if ($check_stmt->get_result()->num_rows > 0) {
                    $skipped_conflict++; 
                    continue; 
                }

                $ins_stmt->bind_param("iissiiisissss", 
                    $this->institution_id, $this->active_session_id, $to_class, $to_section, $new_subject_id, $new_tech_id, $slot['is_break'], $slot['break_label'], $s_staff, $slot['day_of_week'], $slot['start_time'], $slot['end_time'], $s_room
                );
                if ($ins_stmt->execute()) {
                    $copied_count++;
                }
            }

            $check_conflict_stmt_sec->close();
            $check_conflict_stmt_all->close();
            $ins_stmt->close();

            $this->conn->commit();
            
            if (function_exists('logAdminAction')) {
                logAdminAction($this->conn, $this->institution_id, $user_email, "TIMETABLE_COPY", "Copied timetable from $from_class ($from_section) to $to_class ($to_section). Slots copied: $copied_count");
            }
            $msg = "Successfully copied all $copied_count slots.";
            $st = 'success';
            
            if ($copied_count < $total_source || $skipped_subject > 0) {
                $reasons = [];
                if ($skipped_conflict > 0) $reasons[] = "$skipped_conflict skipped due to scheduling conflicts";
                if ($skipped_subject > 0) $reasons[] = "$skipped_subject copied as 'Need Setup' placeholders due to unmapped subjects in target class";
                
                if ($copied_count == 0) {
                    $st = 'error';
                    $msg = "Copy failed. " . implode(" & ", $reasons);
                } else {
                    $st = 'warning';
                    $msg = "Copied $copied_count slots. " . implode(". ", $reasons);
                }
            }
            return ['status' => $st, 'message' => $msg];

        } catch (Exception $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'An error occurred during copy: ' . $e->getMessage()];
        } finally {
            if ($lock_acquired) {
                $rel_stmt = $this->conn->prepare("SELECT RELEASE_LOCK(?)");
                $rel_stmt->bind_param("s", $lock_name);
                $rel_stmt->execute();
                $rel_stmt->close();
            }
        }
    }

    /**
     * Update slot day on Drag and Drop.
     */
    public function updateSlotDayOnDrop(int $slot_id, string $new_day, string $user_email): array {
        $valid_days = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];
        if (!in_array($new_day, $valid_days, true)) {
            return ['status' => 'error', 'message' => 'Invalid day specified.'];
        }

        $q = $this->conn->prepare("SELECT class_name, start_time, end_time, staff_id, room_number, section, technology_id FROM timetables WHERE id=? AND institution_id=?");
        $q->bind_param("ii", $slot_id, $this->institution_id);
        $q->execute();
        $res = $q->get_result();
        if ($res->num_rows === 0) {
            $q->close();
            return ['status' => 'error', 'message' => 'Slot not found'];
        }
        $slot_data = $res->fetch_assoc();
        $q->close();
        
        $class_name = $slot_data['class_name'];
        $start = $slot_data['start_time'];
        $end = $slot_data['end_time'];
        $staff_id = (int)$slot_data['staff_id'];
        $room = $slot_data['room_number'];
        $section = $slot_data['section'];
        $tech_id = (int)$slot_data['technology_id'];
        
        // Check class overlap
        $ov_stmt = $this->conn->prepare("SELECT id FROM timetables WHERE institution_id=? AND class_name=? AND day_of_week=? AND start_time < ? AND end_time > ? AND id != ? AND (technology_id = ? OR technology_id IS NULL OR ? IS NULL) AND (section = ? OR section IS NULL OR section = '' OR ? IS NULL)");
        $sec_val = $section;
        $ov_stmt->bind_param("issssiiiss", $this->institution_id, $class_name, $new_day, $end, $start, $slot_id, $tech_id, $tech_id, $sec_val, $sec_val);
        $ov_stmt->execute();
        if ($ov_stmt->get_result()->num_rows > 0) {
            $ov_stmt->close();
            return ['status' => 'error', 'message' => 'Conflict: Class already has a subject at this time on ' . $new_day];
        }
        $ov_stmt->close();

        // Check teacher overlap
        if ($staff_id > 0) {
            $t_stmt = $this->conn->prepare("SELECT id FROM timetables WHERE institution_id=? AND staff_id=? AND day_of_week=? AND start_time < ? AND end_time > ? AND id != ?");
            $t_stmt->bind_param("iisssi", $this->institution_id, $staff_id, $new_day, $end, $start, $slot_id);
            $t_stmt->execute();
            if ($t_stmt->get_result()->num_rows > 0) {
                $t_stmt->close();
                return ['status' => 'error', 'message' => 'Conflict: Teacher is busy at this time on ' . $new_day];
            }
            $t_stmt->close();
        }

        // Check room overlap
        if (!empty($room)) {
             $r_stmt = $this->conn->prepare("SELECT id FROM timetables WHERE institution_id=? AND room_number=? AND day_of_week=? AND start_time < ? AND end_time > ? AND id != ?");
             $r_stmt->bind_param("issssi", $this->institution_id, $room, $new_day, $end, $start, $slot_id);
             $r_stmt->execute();
             if ($r_stmt->get_result()->num_rows > 0) {
                 $room_esc = htmlspecialchars($room, ENT_QUOTES, 'UTF-8');
                 $r_stmt->close();
                 return ['status' => 'error', 'message' => 'Conflict: Room ' . $room_esc . ' is occupied at this time on ' . $new_day];
             }
             $r_stmt->close();
        }

        $stmt = $this->conn->prepare("UPDATE timetables SET day_of_week = ? WHERE id = ? AND institution_id = ?");
        $stmt->bind_param("sii", $new_day, $slot_id, $this->institution_id);
        
        if ($stmt->execute()) {
            $get_sub = $this->conn->prepare("SELECT t.class_name, COALESCE(s.subject_name, t.break_label) as subject_name FROM timetables t LEFT JOIN subjects s ON t.subject_id = s.id WHERE t.id = ?");
            $get_sub->bind_param("i", $slot_id);
            $get_sub->execute();
            $sub_data = $get_sub->get_result()->fetch_assoc();
            $sub_name = $sub_data['subject_name'] ?? 'Unknown';
            $get_sub->close();

            if (function_exists('logAdminAction')) {
                logAdminAction($this->conn, $this->institution_id, $user_email, "TIMETABLE_MOVE", "Moved slot: $sub_name ({$sub_data['class_name']}) (ID: $slot_id) to $new_day via drag-and-drop.");
            }
            $stmt->close();
            return ['status' => 'success', 'message' => 'Moved to ' . $new_day];
        } else {
            $stmt->close();
            return ['status' => 'error', 'message' => 'Move failed'];
        }
    }

    // =========================================================================
    // SUBJECTS SUBSYSTEM OPERATIONS
    // =========================================================================

    /**
     * Fetch dropdown options and role metadata for Subjects view.
     */
    public function getSubjectDropdownData(?int $user_id, string $user_role): array {
        $user_role = strtolower($user_role);
        $is_restricted_role = in_array($user_role, ['teacher', 'staff', 'hod', 'coordinator']);

        $user_tech_ids = [];
        if (!empty($user_id)) {
            $u_tech_res = $this->conn->prepare("SELECT technology_id FROM user_technologies WHERE user_id = ?");
            $u_tech_res->bind_param("i", $user_id);
            $u_tech_res->execute();
            $ut_raw = $u_tech_res->get_result();
            while ($ut_row = $ut_raw->fetch_assoc()) {
                $user_tech_ids[] = (int)$ut_row['technology_id'];
            }
            $u_tech_res->close();
        }

        // Get Technologies
        $all_technologies = [];
        $tech_sql = "SELECT t.id, t.name as tech_name, d.name as dept_name 
                     FROM technologies t 
                     JOIN departments d ON t.dept_id = d.id 
                     WHERE d.institution_id = ?";

        if ($is_restricted_role && !empty($user_tech_ids)) {
            $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
            $tech_sql .= " AND t.id IN ($tech_ph)";
            $tech_stmt = $this->conn->prepare($tech_sql . " ORDER BY d.name, t.name");
            $tech_stmt->bind_param("i" . str_repeat("i", count($user_tech_ids)), $this->institution_id, ...$user_tech_ids);
        } else {
            $tech_stmt = $this->conn->prepare($tech_sql . " ORDER BY d.name, t.name");
            $tech_stmt->bind_param("i", $this->institution_id);
        }

        if ($tech_stmt) {
            $tech_stmt->execute();
            $tech_res = $tech_stmt->get_result();
            while ($row = $tech_res->fetch_assoc()) {
                $all_technologies[] = $row;
            }
            $tech_stmt->close();
        }

        // Get Sections
        $all_sections = [];
        $sec_stmt = $this->conn->prepare("
            SELECT DISTINCT TRIM(section) as section FROM students WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND section != '' AND section IS NOT NULL
            UNION
            SELECT DISTINCT TRIM(section) as section FROM subjects WHERE institution_id = ? AND section != '' AND section IS NOT NULL
            ORDER BY section
        ");
        $sec_stmt->bind_param("iiii", $this->institution_id, $this->active_session_id, $this->active_session_id, $this->institution_id);
        $sec_stmt->execute();
        $sec_raw = $sec_stmt->get_result();
        while ($row = $sec_raw->fetch_assoc()) {
            $all_sections[] = $row['section'];
        }
        $sec_stmt->close();

        // Get unique classes from students
        $classes = [];
        $c_stmt = $this->conn->prepare("SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND status='active' ORDER BY class_name");
        $c_stmt->bind_param("iii", $this->institution_id, $this->active_session_id, $this->active_session_id);
        $c_stmt->execute();
        $c_res = $c_stmt->get_result();
        while ($row = $c_res->fetch_assoc()) {
            $classes[] = $row['class_name'];
        }
        $c_stmt->close();

        // Fetch subject classes
        $s_classes = [];
        $s_classes_sql = "SELECT DISTINCT class_name FROM subjects WHERE institution_id = ?";
        if ($is_restricted_role && !empty($user_tech_ids)) {
            $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
            $s_classes_sql .= " AND (technology_id IN ($tech_ph) OR technology_id IS NULL OR technology_id = 0)";
            $s_all_stmt = $this->conn->prepare($s_classes_sql);
            $s_all_stmt->bind_param("i" . str_repeat("i", count($user_tech_ids)), $this->institution_id, ...$user_tech_ids);
        } else {
            $s_all_stmt = $this->conn->prepare($s_classes_sql);
            $s_all_stmt->bind_param("i", $this->institution_id);
        }

        if ($s_all_stmt) {
            $s_all_stmt->execute();
            $s_all_res = $s_all_stmt->get_result();
            while ($row = $s_all_res->fetch_assoc()) {
                $s_classes[] = $row['class_name'];
            }
            $s_all_stmt->close();
        }

        $all_classes = array_unique(array_merge($classes, $s_classes));
        natsort($all_classes);
        $all_classes = array_values($all_classes);

        return [
            'all_technologies'   => $all_technologies,
            'all_sections'       => $all_sections,
            'all_classes'        => $all_classes,
            'is_restricted_role' => $is_restricted_role,
            'user_tech_ids'      => $user_tech_ids
        ];
    }

    /**
     * Get list of subjects filtered by class, technology, and section.
     */
    public function getSubjectsList(array $filters, bool $is_restricted_role, array $user_tech_ids): array {
        $class_filter = trim($filters['class'] ?? '');
        $section_filter = trim($filters['section'] ?? '');
        $technology_filter = !empty($filters['technology']) ? (int)$filters['technology'] : 0;
        $subjects = [];

        $query = "SELECT s.*, t.name as tech_name, d.name as dept_name,
                  (SELECT COUNT(*) FROM timetables WHERE subject_id = s.id AND institution_id = s.institution_id AND (session_id = ? OR ? = -1)) as is_scheduled
                  FROM subjects s 
                  LEFT JOIN technologies t ON s.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id)
                  LEFT JOIN departments d ON t.dept_id = d.id AND d.institution_id = s.institution_id
                  WHERE s.institution_id = ?";

        $params = [$this->active_session_id, $this->active_session_id, $this->institution_id];
        $types = "iii";

        if ($is_restricted_role && !empty($user_tech_ids)) {
            $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
            $query .= " AND (s.technology_id IN ($tech_ph) OR s.technology_id IS NULL OR s.technology_id = 0)";
            foreach ($user_tech_ids as $tid) {
                $params[] = $tid;
                $types .= "i";
            }
        }

        if ($class_filter !== '') {
            $query .= " AND s.class_name = ?";
            $params[] = $class_filter;
            $types .= "s";
        }

        if ($technology_filter > 0) {
            $query .= " AND s.technology_id = ?";
            $params[] = $technology_filter;
            $types .= "i";
        }

        if ($section_filter !== '') {
            $query .= " AND s.section = ?";
            $params[] = $section_filter;
            $types .= "s";
        }

        $query .= " ORDER BY s.class_name, s.subject_name";

        $stmt = $this->conn->prepare($query);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $subjects[] = $row;
        }
        $stmt->close();
        return $subjects;
    }

    /**
     * Add Subject and optionally schedule in timetable.
     */
    public function addSubject(int $user_id, string $user_email, array $data, bool $is_restricted_role, array $user_tech_ids): array {
        $subject_name = trim($data['subject_name'] ?? '');
        $class_name = trim($data['class_name'] ?? '');
        $section = trim($data['section'] ?? '');
        $technology_id = !empty($data['technology_id']) ? (int)$data['technology_id'] : null;

        if (empty($subject_name) || empty($class_name)) {
            return ['status' => 'error', 'message' => 'Subject Name and Class are required.'];
        }

        // Server-side authorization check for restricted roles
        if ($is_restricted_role && !empty($user_tech_ids)) {
            if ($technology_id && !in_array($technology_id, $user_tech_ids, true)) {
                return ['status' => 'error', 'message' => 'Error: You are not authorized to add subjects for this technology.'];
            } elseif (!$technology_id) {
                $technology_id = $user_tech_ids[0];
            }
        }

        // Check for duplicates
        $dup_q = "SELECT id FROM subjects WHERE institution_id = ? AND subject_name = ? AND class_name = ?";
        $dup_p = [$this->institution_id, $subject_name, $class_name];
        $dup_t = "iss";

        if ($section !== '') {
            $dup_q .= " AND section = ?";
            $dup_p[] = $section;
            $dup_t .= "s";
        } else {
            $dup_q .= " AND (section = '' OR section IS NULL)";
        }

        if ($technology_id) {
            $dup_q .= " AND technology_id = ?";
            $dup_p[] = $technology_id;
            $dup_t .= "i";
        } else {
            $dup_q .= " AND (technology_id IS NULL OR technology_id = 0)";
        }

        $dup_check = $this->conn->prepare($dup_q);
        $dup_check->bind_param($dup_t, ...$dup_p);
        $dup_check->execute();
        if ($dup_check->get_result()->num_rows > 0) {
            $dup_check->close();
            $display_section = rtrim($section, '.');
            return ['status' => 'error', 'message' => "This subject already exists for Class $class_name" . ($display_section ? " Section $display_section" : "") . "."];
        }
        $dup_check->close();

        // Check Class exists
        $class_warning = false;
        $class_check = $this->conn->prepare("SELECT id FROM students WHERE institution_id = ? AND class_name = ? LIMIT 1");
        $class_check->bind_param("is", $this->institution_id, $class_name);
        $class_check->execute();
        if ($class_check->get_result()->num_rows === 0) {
            $class_warning = true;
        }
        $class_check->close();

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("INSERT INTO subjects (institution_id, subject_name, class_name, section, technology_id) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("isssi", $this->institution_id, $subject_name, $class_name, $section, $technology_id);
            if (!$stmt->execute()) {
                $err = $stmt->error;
                $stmt->close();
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Error adding subject: ' . $err];
            }
            $new_subject_id = $this->conn->insert_id;
            $stmt->close();

            $tech_name = '';
            if ($technology_id) {
                $t_chk = $this->conn->prepare("SELECT name FROM technologies WHERE id = ?");
                $t_chk->bind_param("i", $technology_id);
                $t_chk->execute();
                $t_res = $t_chk->get_result()->fetch_assoc();
                $tech_name = $t_res['name'] ?? '';
                $t_chk->close();
            }

            $log_details = "Added subject: $subject_name for Class: $class_name";
            if ($section) $log_details .= " (Section: $section)";
            if ($tech_name) $log_details .= " [Tech: $tech_name]";
            $log_details .= " (ID: $new_subject_id)";

            if (function_exists('logAdminAction')) {
                logAdminAction($this->conn, $this->institution_id, $user_email, "SUBJECT_ADD", $log_details);
            }

            $zero_session = (int)$this->active_session_id;
            $day = $data['day'] ?? '';
            $start_time = $data['start_time'] ?? '';
            $end_time = $data['end_time'] ?? '';
            $tt_tech_val = $technology_id ?: 0;

            if (!empty($day) && !empty($start_time) && !empty($end_time)) {
                // Manual Schedule Provided
                if (strtotime($end_time) > strtotime($start_time)) {
                    $tt_stmt = $this->conn->prepare(
                        "INSERT INTO timetables 
                         (institution_id, session_id, class_name, section, subject_id, technology_id, is_break, break_label, staff_id, day_of_week, start_time, end_time, room_number, created_by)
                         VALUES (?, ?, ?, ?, ?, ?, 0, '', NULL, ?, ?, ?, '', ?)"
                    );
                    $tt_stmt->bind_param("iissiisssi", $this->institution_id, $zero_session, $class_name, $section, $new_subject_id, $tt_tech_val, $day, $start_time, $end_time, $user_id);
                    $tt_stmt->execute();
                    $tt_stmt->close();
                    $message = "Subject added and scheduled for $day!";
                } else {
                    $message = "Subject added! (Manual time skipped: End time must be after start time)";
                }
            } else {
                // AUTOMATIC SCHEDULING (Smart Spread)
                $count_q = "SELECT COUNT(*) as cnt FROM subjects WHERE institution_id = ? AND class_name = ?";
                $count_p = [$this->institution_id, $class_name];
                $count_t = "is";
                if ($section !== '') {
                    $count_q .= " AND section = ?";
                    $count_p[] = $section;
                    $count_t .= "s";
                } else {
                    $count_q .= " AND (section = '' OR section IS NULL)";
                }
                $count_stmt = $this->conn->prepare($count_q);
                $count_stmt->bind_param($count_t, ...$count_p);
                $count_stmt->execute();
                $subject_count = $count_stmt->get_result()->fetch_assoc()['cnt'] ?? 1;
                $count_stmt->close();

                $days_list = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
                $slots_per_day = 8; // 8 AM to 4 PM
                
                $day_idx = (int)floor(($subject_count - 1) / $slots_per_day);
                $target_day = $days_list[$day_idx % 7];
                $slot_offset = ($subject_count - 1) % $slots_per_day;
                
                $start_hour  = 8 + $slot_offset;
                $auto_start  = sprintf('%02d:00:00', $start_hour);
                $auto_end    = sprintf('%02d:00:00', $start_hour + 1);

                $tt_stmt = $this->conn->prepare(
                    "INSERT INTO timetables 
                     (institution_id, session_id, class_name, section, subject_id, technology_id, is_break, break_label, staff_id, day_of_week, start_time, end_time, room_number, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, 0, '', NULL, ?, ?, ?, '', ?)"
                );
                $tt_stmt->bind_param("iissiisssi", $this->institution_id, $zero_session, $class_name, $section, $new_subject_id, $tt_tech_val, $target_day, $auto_start, $auto_end, $user_id);
                $tt_stmt->execute();
                $tt_stmt->close();
                
                $nice_time = date('h:i A', strtotime($auto_start));
                $message = "Subject added! Automatically scheduled for $target_day at $nice_time.";
            }

            if ($class_warning) {
                $message .= " (Note: Class '$class_name' currently has no students enrolled yet).";
            }

            $this->conn->commit();
            return ['status' => 'success', 'message' => $message];
        } catch (Exception $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Exception adding subject: ' . $e->getMessage()];
        }
    }

    /**
     * Safe Delete Subject (checks timetable foreign usage first).
     */
    public function deleteSubject(int $subject_id, string $user_email): array {
        if ($subject_id <= 0) {
            return ['status' => 'error', 'message' => 'Invalid subject ID.'];
        }

        // Check ownership
        $chk = $this->conn->prepare("SELECT subject_name, class_name, section FROM subjects WHERE id = ? AND institution_id = ?");
        $chk->bind_param("ii", $subject_id, $this->institution_id);
        $chk->execute();
        $s = $chk->get_result()->fetch_assoc();
        $chk->close();

        if (!$s) {
            return ['status' => 'error', 'message' => 'Subject not found.'];
        }

        // Check timetable dependency
        $dep_check = $this->conn->prepare("SELECT COUNT(*) as count FROM timetables WHERE subject_id = ? AND institution_id = ?");
        $dep_check->bind_param("ii", $subject_id, $this->institution_id);
        $dep_check->execute();
        $dep_res = $dep_check->get_result()->fetch_assoc();
        $dep_check->close();

        if ($dep_res['count'] > 0) {
            return ['status' => 'error', 'message' => "Cannot delete: Subject is used in {$dep_res['count']} timetable entries."];
        }

        $stmt = $this->conn->prepare("DELETE FROM subjects WHERE id = ? AND institution_id = ?");
        $stmt->bind_param("ii", $subject_id, $this->institution_id);
        if ($stmt->execute()) {
            $s_name = $s['subject_name'] ?? 'Unknown';
            $s_class = $s['class_name'] ?? 'Unknown';
            $s_sec = $s['section'] ?? '';
            if (function_exists('logAdminAction')) {
                logAdminAction($this->conn, $this->institution_id, $user_email, "SUBJECT_DELETE", "Deleted subject: $s_name for Class: $s_class" . ($s_sec ? " (Section: $s_sec)" : "") . " (ID: $subject_id)");
            }
            $stmt->close();
            return ['status' => 'success', 'message' => 'Subject deleted successfully!'];
        } else {
            $err = $stmt->error;
            $stmt->close();
            return ['status' => 'error', 'message' => 'Error deleting subject: ' . $err];
        }
    }

    /**
     * Force Delete Subject (cascades timetable slot deletions).
     */
    public function forceDeleteSubject(int $subject_id, string $user_email): array {
        if ($subject_id <= 0) {
            return ['status' => 'error', 'message' => 'Invalid subject ID.'];
        }

        // Verify ownership
        $own_chk = $this->conn->prepare("SELECT subject_name, class_name, section FROM subjects WHERE id = ? AND institution_id = ?");
        $own_chk->bind_param("ii", $subject_id, $this->institution_id);
        $own_chk->execute();
        $s = $own_chk->get_result()->fetch_assoc();
        $own_chk->close();

        if (!$s) {
            return ['status' => 'error', 'message' => 'Subject not found.'];
        }

        $this->conn->begin_transaction();
        try {
            // 1. Remove timetable entries
            $del_tt = $this->conn->prepare("DELETE FROM timetables WHERE subject_id = ? AND institution_id = ?");
            $del_tt->bind_param("ii", $subject_id, $this->institution_id);
            $del_tt->execute();
            $removed_tt = $del_tt->affected_rows;
            $del_tt->close();

            // 2. Delete subject
            $del_sub = $this->conn->prepare("DELETE FROM subjects WHERE id = ? AND institution_id = ?");
            $del_sub->bind_param("ii", $subject_id, $this->institution_id);
            $del_sub->execute();
            $del_sub->close();

            $this->conn->commit();

            $s_name = $s['subject_name'] ?? 'Unknown';
            $s_class = $s['class_name'] ?? 'Unknown';
            $s_sec = $s['section'] ?? '';

            if (function_exists('logAdminAction')) {
                logAdminAction($this->conn, $this->institution_id, $user_email, "SUBJECT_FORCE_DELETE", "Force deleted subject: $s_name for Class: $s_class" . ($s_sec ? " (Section: $s_sec)" : "") . " (ID: $subject_id) and $removed_tt timetable slots");
            }

            return ['status' => 'success', 'message' => "Subject and $removed_tt timetable slot" . ($removed_tt !== 1 ? 's' : '') . " deleted successfully."];
        } catch (Exception $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Subject could not be deleted: ' . $e->getMessage()];
        }
    }

    // =========================================================================
    // CLASS & SECTION MANAGEMENT OPERATIONS
    // =========================================================================

    /**
     * Get full overview of registered classes, sections, and counters for Manage Classes view.
     */
    public function getClassManagementOverview(): array {
        // Fetch all distinct classes dynamically from active session data (Students & Timetables)
        $classes = [];
        $query = "
            SELECT class_name FROM students WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND class_name != '' AND class_name IS NOT NULL
            UNION
            SELECT class_name FROM timetables WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND class_name != '' AND class_name IS NOT NULL
        ";
        $stmt = $this->conn->prepare($query);
        $stmt->bind_param("iiiiii", $this->institution_id, $this->active_session_id, $this->active_session_id, $this->institution_id, $this->active_session_id, $this->active_session_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            if (!empty(trim($row['class_name']))) {
                $classes[] = trim($row['class_name']);
            }
        }
        $stmt->close();
        $classes = array_unique($classes);
        natsort($classes);
        $classes = array_values($classes);

        // Fetch all distinct sections dynamically
        $sections = [];
        $sec_query = "
            SELECT DISTINCT section FROM students WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND section != '' AND section IS NOT NULL
            UNION
            SELECT DISTINCT section FROM timetables WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND section != '' AND section IS NOT NULL
        ";
        $stmt_sec = $this->conn->prepare($sec_query);
        $stmt_sec->bind_param("iiiiii", $this->institution_id, $this->active_session_id, $this->active_session_id, $this->institution_id, $this->active_session_id, $this->active_session_id);
        $stmt_sec->execute();
        $res_sec = $stmt_sec->get_result();
        while ($row = $res_sec->fetch_assoc()) {
            if (!empty(trim($row['section']))) {
                $sections[] = trim($row['section']);
            }
        }
        $stmt_sec->close();
        $sections = array_unique($sections);
        natsort($sections);
        $sections = array_values($sections);

        // Stats
        $total_students = 0;
        $stmt_stats = $this->conn->prepare("SELECT COUNT(*) as cnt FROM students WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND status='active'");
        if ($stmt_stats) {
            $stmt_stats->bind_param("iii", $this->institution_id, $this->active_session_id, $this->active_session_id);
            $stmt_stats->execute();
            $total_students = (int)($stmt_stats->get_result()->fetch_assoc()['cnt'] ?? 0);
            $stmt_stats->close();
        }

        $total_subjects = 0;
        $stmt_sub = $this->conn->prepare("SELECT COUNT(*) as cnt FROM subjects WHERE institution_id = ?");
        if ($stmt_sub) {
            $stmt_sub->bind_param("i", $this->institution_id);
            $stmt_sub->execute();
            $total_subjects = (int)($stmt_sub->get_result()->fetch_assoc()['cnt'] ?? 0);
            $stmt_sub->close();
        }

        return [
            'classes'        => $classes,
            'sections'       => $sections,
            'total_students' => $total_students,
            'total_subjects' => $total_subjects
        ];
    }

    /**
     * Atomically rename a class globally across all ERP subsystems.
     */
    public function renameClass(string $old_name, string $new_name, string $user_email): array {
        $old_name = trim($old_name);
        $new_name = trim($new_name);

        if (empty($old_name) || empty($new_name)) {
            return ['status' => 'error', 'message' => 'Both old and new class names are required.'];
        }
        if ($old_name === $new_name) {
            return ['status' => 'error', 'message' => 'New class name must be different.'];
        }

        $this->conn->begin_transaction();
        try {
            $tables = ['students', 'subjects', 'timetables', 'attendance', 'attendance_sessions', 'fee_structures', 'homework', 'quizzes'];
            foreach ($tables as $table) {
                $stmt = $this->conn->prepare("UPDATE `$table` SET class_name = ? WHERE class_name = ? AND institution_id = ?");
                if ($stmt) {
                    $stmt->bind_param("ssi", $new_name, $old_name, $this->institution_id);
                    $stmt->execute();
                    $stmt->close();
                }
            }

            // Specific for promotion history
            $stmt_p1 = $this->conn->prepare("UPDATE student_promotion_history SET from_class = ? WHERE from_class = ? AND institution_id = ?");
            if ($stmt_p1) {
                $stmt_p1->bind_param("ssi", $new_name, $old_name, $this->institution_id);
                $stmt_p1->execute();
                $stmt_p1->close();
            }

            $stmt_p2 = $this->conn->prepare("UPDATE student_promotion_history SET to_class = ? WHERE to_class = ? AND institution_id = ?");
            if ($stmt_p2) {
                $stmt_p2->bind_param("ssi", $new_name, $old_name, $this->institution_id);
                $stmt_p2->execute();
                $stmt_p2->close();
            }

            // Specific for announcements target class
            $stmt_a = $this->conn->prepare("UPDATE announcements SET target_class = ? WHERE target_class = ? AND institution_id = ?");
            if ($stmt_a) {
                $stmt_a->bind_param("ssi", $new_name, $old_name, $this->institution_id);
                $stmt_a->execute();
                $stmt_a->close();
            }

            $this->conn->commit();

            if (function_exists('logAdminAction')) {
                logAdminAction($this->conn, $this->institution_id, $user_email, "CLASS_RENAME", "Renamed class '$old_name' to '$new_name' across all modules.");
            }

            return ['status' => 'success', 'message' => "Successfully centralized & renamed class '$old_name' to '$new_name' across all modules!"];
        } catch (Exception $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Database error during mass update: ' . $e->getMessage()];
        }
    }

    /**
     * Atomically rename a section globally across all ERP subsystems.
     */
    public function renameSection(string $old_name, string $new_name, string $user_email): array {
        $old_name = trim($old_name);
        $new_name = trim($new_name);

        if (empty($old_name) || empty($new_name)) {
            return ['status' => 'error', 'message' => 'Both old and new section names are required.'];
        }
        if ($old_name === $new_name) {
            return ['status' => 'error', 'message' => 'New section name must be different.'];
        }

        $this->conn->begin_transaction();
        try {
            $tables = ['students', 'subjects', 'timetables', 'attendance', 'attendance_sessions', 'homework', 'quizzes'];
            foreach ($tables as $table) {
                $stmt = $this->conn->prepare("UPDATE `$table` SET section = ? WHERE section = ? AND institution_id = ?");
                if ($stmt) {
                    $stmt->bind_param("ssi", $new_name, $old_name, $this->institution_id);
                    $stmt->execute();
                    $stmt->close();
                }
            }

            $this->conn->commit();

            if (function_exists('logAdminAction')) {
                logAdminAction($this->conn, $this->institution_id, $user_email, "SECTION_RENAME", "Renamed section '$old_name' to '$new_name' across all modules.");
            }

            return ['status' => 'success', 'message' => "Successfully renamed section '$old_name' to '$new_name' across all modules!"];
        } catch (Exception $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Database error during section update: ' . $e->getMessage()];
        }
    }

    // =========================================================================
    // TIMETABLE PRINTING OPERATIONS
    // =========================================================================

    /**
     * Prepare all structured datasets, metadata, and logo data for printable timetable sheet.
     */
    public function getPrintTimetableData(array $post_data, array $institution): array {
        $view_mode           = $post_data['view'] ?? 'class'; // 'class', 'teacher'
        $selected_class      = trim($post_data['class'] ?? '');
        $selected_section    = trim($post_data['section'] ?? '');
        $selected_teacher    = (int)($post_data['teacher'] ?? 0);
        $selected_technology = (int)($post_data['technology'] ?? 0);
        $logo_type           = $post_data['logo_type'] ?? 'long';

        // Academic Session Name
        $session_name = !empty($institution['active_session']) ? $institution['active_session'] : 'Active Session';
        if ($session_name === 'Active' || empty($session_name)) {
            if (function_exists('is_all_time_view') && is_all_time_view($this->active_session_id)) {
                $session_name = 'All Time';
            } elseif ($this->active_session_id > 0) {
                $s_stmt = $this->conn->prepare("SELECT name FROM academic_sessions WHERE id = ? AND institution_id = ? LIMIT 1");
                if ($s_stmt) {
                    $s_stmt->bind_param("ii", $this->active_session_id, $this->institution_id);
                    $s_stmt->execute();
                    $s_row = $s_stmt->get_result()->fetch_assoc();
                    if ($s_row) $session_name = $s_row['name'];
                    $s_stmt->close();
                }
            }
        }

        // Classes for filter toolbar
        $all_classes = [];
        $c_stmt = $this->conn->prepare("
            SELECT DISTINCT class_name FROM (
                SELECT class_name FROM students WHERE institution_id = ? AND status = 'active' AND class_name IS NOT NULL AND class_name != ''
                UNION
                SELECT class_name FROM subjects WHERE institution_id = ? AND class_name IS NOT NULL AND class_name != ''
            ) AS c ORDER BY class_name
        ");
        if ($c_stmt) {
            $c_stmt->bind_param("ii", $this->institution_id, $this->institution_id);
            $c_stmt->execute();
            $c_res = $c_stmt->get_result();
            while ($cr = $c_res->fetch_assoc()) $all_classes[] = $cr['class_name'];
            $c_stmt->close();
        }
        natsort($all_classes);
        $all_classes = array_values($all_classes);

        if (empty($selected_class) && !empty($all_classes)) {
            $selected_class = $all_classes[0];
        }

        // Teachers for filter toolbar
        $all_teachers = [];
        $t_stmt = $this->conn->prepare("SELECT id, name, email FROM users WHERE institution_id = ? AND role IN ('staff', 'teacher', 'admin', 'super_admin') AND blocked = 0 ORDER BY name ASC");
        if ($t_stmt) {
            $t_stmt->bind_param("i", $this->institution_id);
            $t_stmt->execute();
            $t_res = $t_stmt->get_result();
            while ($tr = $t_res->fetch_assoc()) $all_teachers[] = $tr;
            $t_stmt->close();
        }

        if ($view_mode === 'teacher' && empty($selected_teacher) && !empty($all_teachers)) {
            $selected_teacher = (int)$all_teachers[0]['id'];
        }

        // Technologies for filter toolbar
        $all_technologies = [];
        $tech_stmt = $this->conn->prepare("SELECT t.id, t.name as tech_name, d.name as dept_name FROM technologies t JOIN departments d ON t.dept_id = d.id WHERE d.institution_id = ? ORDER BY d.name, t.name");
        if ($tech_stmt) {
            $tech_stmt->bind_param("i", $this->institution_id);
            $tech_stmt->execute();
            $tech_res = $tech_stmt->get_result();
            while ($tech_r = $tech_res->fetch_assoc()) $all_technologies[] = $tech_r;
            $tech_stmt->close();
        }

        // Resolve Technology Name
        $tech_name = '';
        if ($selected_technology > 0) {
            foreach ($all_technologies as $tech) {
                if ((int)$tech['id'] === $selected_technology) {
                    $tech_name = $tech['tech_name'] . (!empty($tech['dept_name']) ? ' (' . $tech['dept_name'] . ')' : '');
                    break;
                }
            }
        }

        // Resolve Teacher Name
        $teacher_name = '';
        if ($selected_teacher > 0) {
            foreach ($all_teachers as $tch) {
                if ((int)$tch['id'] === $selected_teacher) {
                    $teacher_name = $tch['name'];
                    break;
                }
            }
        }

        // Timetable Slots Query
        $raw_slots = [];
        $sql = "SELECT t.*, 
                       s.subject_name, s.code as subject_code,
                       u.name as teacher_name,
                       tech.name as technology_name
                FROM timetables t
                LEFT JOIN subjects s ON t.subject_id = s.id AND s.institution_id = t.institution_id
                LEFT JOIN users u ON t.staff_id = u.id AND u.institution_id = t.institution_id
                LEFT JOIN technologies tech ON t.technology_id = tech.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = tech.dept_id AND td.institution_id = t.institution_id)
                WHERE t.institution_id = ? AND (t.session_id = ? OR ? = -1)";

        $params = [$this->institution_id, $this->active_session_id, $this->active_session_id];
        $types  = "iii";

        if ($view_mode === 'class') {
            if (!empty($selected_class)) {
                $sql .= " AND t.class_name = ?";
                $params[] = $selected_class;
                $types .= "s";
            }
            if ($selected_section !== '') {
                $sql .= " AND (t.section = ? OR t.section IS NULL OR t.section = '')";
                $params[] = $selected_section;
                $types .= "s";
            }
            if ($selected_technology > 0) {
                $sql .= " AND (t.technology_id = ? OR s.technology_id = ? OR t.technology_id = 0 OR t.technology_id IS NULL OR s.technology_id = 0 OR s.technology_id IS NULL)";
                $params[] = $selected_technology;
                $params[] = $selected_technology;
                $types .= "ii";
            }
        } elseif ($view_mode === 'teacher') {
            if ($selected_teacher > 0) {
                $sql .= " AND t.staff_id = ?";
                $params[] = $selected_teacher;
                $types .= "i";
            }
        }

        $sql .= " ORDER BY t.start_time ASC";

        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $raw_slots[] = $row;
            }
            $stmt->close();
        }

        // Group slots by Day
        $slots_by_day = [];
        $active_days_set = [];
        foreach ($raw_slots as $slot) {
            $d = ucfirst(strtolower(trim($slot['day_of_week'])));
            $slots_by_day[$d][] = $slot;
            $active_days_set[$d] = true;
        }

        $display_days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        if (isset($active_days_set['Sunday'])) {
            $display_days[] = 'Sunday';
        }

        // Document Titles
        if ($view_mode === 'teacher') {
            $doc_title = "FACULTY TIMETABLE";
            $target_label = "Teacher / Instructor";
            $target_value = !empty($teacher_name) ? $teacher_name : "All Teachers";
            $sub_details = "Academic Session: " . htmlspecialchars($session_name);
        } else {
            $doc_title = "CLASS TIMETABLE";
            $target_label = "Class & Section";
            $sec_str = ($selected_section !== '') ? "Section " . $selected_section : "All Sections / Common";
            $target_value = htmlspecialchars($selected_class) . " (" . $sec_str . ")";
            $sub_details = (!empty($tech_name) ? "Technology: " . htmlspecialchars($tech_name) . " | " : "") . "Academic Session: " . htmlspecialchars($session_name);
        }

        // Institutional Logo base64 Data URI
        $chosen_logo_rel = '';
        if ($logo_type === 'small' && !empty($institution['logo_small_path'])) {
            $chosen_logo_rel = $institution['logo_small_path'];
        } elseif (!empty($institution['logo_path'])) {
            $chosen_logo_rel = $institution['logo_path'];
        } elseif (!empty($institution['logo_small_path'])) {
            $chosen_logo_rel = $institution['logo_small_path'];
        }

        $logo_src = '';
        if (!empty($chosen_logo_rel)) {
            $raw_logo = ltrim($chosen_logo_rel, '/\\');
            $disk_path = SCHOLARAIMS_ROOT . '/' . $raw_logo;
            if (file_exists($disk_path) && is_readable($disk_path)) {
                $ext = strtolower(pathinfo($disk_path, PATHINFO_EXTENSION));
                $mime_map = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'svg' => 'image/svg+xml', 'webp' => 'image/webp'];
                $mime_type = $mime_map[$ext] ?? 'image/png';
                $logo_data = base64_encode(file_get_contents($disk_path));
                $logo_src = 'data:' . $mime_type . ';base64,' . $logo_data;
            }
        }

        return [
            'view_mode'           => $view_mode,
            'selected_class'      => $selected_class,
            'selected_section'    => $selected_section,
            'selected_teacher'    => $selected_teacher,
            'selected_technology' => $selected_technology,
            'logo_type'           => $logo_type,
            'session_name'        => $session_name,
            'all_classes'         => $all_classes,
            'all_teachers'        => $all_teachers,
            'all_technologies'    => $all_technologies,
            'tech_name'           => $tech_name,
            'teacher_name'        => $teacher_name,
            'slots_by_day'        => $slots_by_day,
            'display_days'        => $display_days,
            'doc_title'           => $doc_title,
            'target_label'        => $target_label,
            'target_value'        => $target_value,
            'sub_details'         => $sub_details,
            'logo_src'            => $logo_src
        ];
    }

    /**
     * Prepare complete timetable dashboard data for view rendering.
     */
    public function getTimetableDashboardData(array $params, ?int $user_id = null, string $user_role = ''): array {
        $filterOptions = $this->getFilterOptions($user_id, $user_role);
        $classes            = $filterOptions['classes'];
        $technologies       = $filterOptions['technologies'];
        $subjects           = $filterOptions['subjects'];
        $staff              = $filterOptions['staff'];
        $is_restricted_role = $filterOptions['is_restricted_role'];
        $user_tech_ids      = $filterOptions['user_tech_ids'];

        $view_mode = $params['view'] ?? 'class'; // 'class', 'teacher', 'availability'
        $selected_class = $params['class'] ?? ($classes[0] ?? '');
        $selected_section = $params['section'] ?? '';
        $selected_teacher = (int)($params['teacher'] ?? 0);
        if ($view_mode === 'teacher' && empty($selected_teacher) && !empty($staff)) {
            $selected_teacher = (int)$staff[0]['id'];
        }
        $selected_technology = (int)($params['technology'] ?? 0);
        if ($selected_technology === 0 && !empty($technologies)) {
            $selected_technology = (int)$technologies[0]['id'];
        }
        $availability_day = $params['day'] ?? date('l'); 

        $sections = [];
        if ($view_mode === 'class' && !empty($selected_class)) {
            $sections = $this->getSectionsForClass($selected_class);
            if (empty($selected_section) && !empty($sections)) {
                $selected_section = $sections[0];
            }
        }

        $entries = [];
        $avail_entries = [];
        $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        $today_day = date('l'); 

        if ($view_mode === 'availability') {
            $avail_entries = $this->getAvailabilityHeatmap($availability_day, $staff);
        } elseif ($view_mode === 'class' && !empty($selected_class)) {
            $entries = $this->getClassTimetable($selected_class, $selected_section, $selected_technology, $is_restricted_role, $user_tech_ids);
        } elseif ($view_mode === 'teacher' && !empty($selected_teacher)) {
            $entries = $this->getTeacherTimetable($selected_teacher, $selected_technology, $is_restricted_role, $user_tech_ids);
        }

        return [
            'filterOptions'       => $filterOptions,
            'classes'             => $classes,
            'technologies'        => $technologies,
            'subjects'            => $subjects,
            'staff'               => $staff,
            'is_restricted_role'  => $is_restricted_role,
            'user_tech_ids'       => $user_tech_ids,
            'view_mode'           => $view_mode,
            'selected_class'      => $selected_class,
            'selected_section'    => $selected_section,
            'selected_teacher'    => $selected_teacher,
            'selected_technology' => $selected_technology,
            'availability_day'    => $availability_day,
            'sections'            => $sections,
            'entries'             => $entries,
            'avail_entries'       => $avail_entries,
            'days'                => $days,
            'today_day'           => $today_day
        ];
    }

    /**
     * Retrieve weekly timetable data for student portal view
     */
    public static function getStudentPortalTimetable(mysqli $conn, int $student_id, int $institution_id, int $active_session_id): ?array {
        $stmt = $conn->prepare("SELECT id, class_name, section, department_id, technology_id FROM students WHERE id = ? AND institution_id = ?");
        if (!$stmt) return null;
        $stmt->bind_param("ii", $student_id, $institution_id);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res->num_rows === 0) {
            $stmt->close();
            return null;
        }
        $student_data = $res->fetch_assoc();
        $stmt->close();

        $my_class   = $student_data['class_name'];
        $my_section = $student_data['section'] ?? '';
        $my_dept    = $student_data['department_id'] ?? 0;
        $my_tech    = $student_data['technology_id'] ?? 0;

        $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        $timetable = [];
        foreach ($days as $d) $timetable[$d] = [];

        $sql = "SELECT t.*, s.subject_name, u.name as teacher_name 
                FROM timetables t
                LEFT JOIN subjects s ON t.subject_id = s.id 
                LEFT JOIN users u ON t.staff_id = u.id 
                WHERE t.institution_id = ? AND (t.session_id = ? OR t.session_id = 0) AND t.class_name = ? 
                AND (t.section = ? OR t.section = '0' OR t.section = '' OR t.section IS NULL)
                AND (t.department_id = ? OR t.department_id IS NULL OR t.department_id = 0)
                AND (t.technology_id = ? OR t.technology_id IS NULL OR t.technology_id = 0)
                ORDER BY t.start_time ASC";

        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("iissii", $institution_id, $active_session_id, $my_class, $my_section, $my_dept, $my_tech);
            $stmt->execute();
            $result = $stmt->get_result();

            while ($row = $result->fetch_assoc()) {
                $day = ucfirst(strtolower($row['day_of_week']));
                if (in_array($day, $days)) {
                    $timetable[$day][] = $row;
                }
            }
            $stmt->close();
        }

        $current_day = date('l');
        $total_today = count($timetable[$current_day] ?? []);

        return [
            'my_class'    => $my_class,
            'my_section'  => $my_section,
            'days'        => $days,
            'timetable'   => $timetable,
            'current_day' => $current_day,
            'total_today' => $total_today
        ];
    }
}


