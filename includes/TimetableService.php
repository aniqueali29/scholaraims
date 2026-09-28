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

    private function hasProgramScope(bool $is_restricted_role, array $user_tech_ids, int ...$technology_ids): bool {
        if (!$is_restricted_role) return true;
        if (!$user_tech_ids) return false;
        foreach ($technology_ids as $technology_id) {
            if ($technology_id > 0 && !in_array($technology_id, $user_tech_ids, true)) return false;
        }
        return true;
    }

    public function getUserTechnologyIds(?int $user_id): array {
        if (empty($user_id)) {
            return [];
        }
        $tech_ids = [];
        $stmt = $this->conn->prepare("
            SELECT ut.technology_id
            FROM user_technologies ut
            JOIN users u ON ut.user_id = u.id AND u.institution_id = ?
            JOIN technologies t ON ut.technology_id = t.id
            JOIN departments d ON t.dept_id = d.id AND d.institution_id = ?
            WHERE ut.user_id = ?
        ");
        if ($stmt) {
            $stmt->bind_param("iii", $this->institution_id, $this->institution_id, $user_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $tech_ids[] = (int)$row['technology_id'];
            }
            $stmt->close();
        }
        return $tech_ids;
    }

    public function isTeacherPermittedForUser(int $teacher_id, bool $is_restricted_role = false, array $user_tech_ids = []): bool {
        if ($teacher_id <= 0) return false;
        if (!$is_restricted_role) {
            $stmt = $this->conn->prepare("SELECT 1 FROM users WHERE id = ? AND institution_id = ? AND blocked = 0 AND role IN ('teacher', 'staff', 'hod', 'coordinator') LIMIT 1");
            $stmt->bind_param("ii", $teacher_id, $this->institution_id);
            $stmt->execute();
            $ok = $stmt->get_result()->num_rows > 0;
            $stmt->close();
            return $ok;
        }

        if (empty($user_tech_ids)) {
            return false;
        }

        $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
        $stmt = $this->conn->prepare("
            SELECT 1
            FROM users u
            JOIN user_technologies ut ON u.id = ut.user_id
            JOIN technologies t ON ut.technology_id = t.id
            JOIN departments d ON t.dept_id = d.id AND d.institution_id = u.institution_id
            WHERE u.id = ?
              AND u.institution_id = ?
              AND u.blocked = 0
              AND u.role IN ('teacher', 'staff', 'hod', 'coordinator')
              AND ut.technology_id IN ($tech_ph)
            LIMIT 1
        ");
        $params = [$teacher_id, $this->institution_id, ...$user_tech_ids];
        $types = "ii" . str_repeat("i", count($user_tech_ids));
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $ok = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $ok;
    }

    public function getSubjectTeachers(bool $is_restricted_role = false, array $user_tech_ids = []): array {
        if ($is_restricted_role) {
            if (empty($user_tech_ids)) {
                return [];
            }
            $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
            $stmt = $this->conn->prepare("
                SELECT DISTINCT u.id, u.name, u.email
                FROM users u
                JOIN user_technologies ut ON u.id = ut.user_id
                JOIN technologies t ON ut.technology_id = t.id
                JOIN departments d ON t.dept_id = d.id AND d.institution_id = u.institution_id
                WHERE u.institution_id = ?
                  AND u.blocked = 0
                  AND u.role IN ('teacher', 'staff', 'hod', 'coordinator')
                  AND ut.technology_id IN ($tech_ph)
                ORDER BY u.name ASC
            ");
            $params = [$this->institution_id, ...$user_tech_ids];
            $types = "i" . str_repeat("i", count($user_tech_ids));
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $teachers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            return $teachers;
        }

        $stmt = $this->conn->prepare("SELECT id, name, email FROM users WHERE institution_id = ? AND blocked = 0 AND role IN ('teacher', 'staff', 'hod', 'coordinator') ORDER BY name ASC");
        $stmt->bind_param('i', $this->institution_id);
        $stmt->execute();
        $teachers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $teachers;
    }

    /**
     * Get filter options (classes, technologies, subjects, staff list).
     */
    public function getFilterOptions(?int $user_id = null, string $user_role = ''): array {
        $is_restricted_role = in_array(strtolower($user_role), ['teacher', 'staff', 'hod', 'coordinator']);
        $user_tech_ids = $this->getUserTechnologyIds($user_id);

        if ($is_restricted_role && empty($user_tech_ids)) {
            return [
                'classes'            => [],
                'technologies'       => [],
                'subjects'           => [],
                'staff'              => [],
                'is_restricted_role' => true,
                'user_tech_ids'      => []
            ];
        }

        $classes = [];
        if ($is_restricted_role) {
            $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
            $classes_sql = "
                SELECT DISTINCT class_name FROM (
                    SELECT class_name FROM academic_classes WHERE institution_id = ? AND is_active = 1 AND class_name != '' AND class_name IS NOT NULL
                    UNION
                    SELECT class_name FROM academic_class_sections WHERE institution_id = ? AND is_active = 1 AND class_name != '' AND class_name IS NOT NULL
                    UNION
                    SELECT class_name FROM students WHERE institution_id = ? AND status = 'active' AND (technology_id IN ($tech_ph) OR technology_id IS NULL OR technology_id = 0) AND class_name != '' AND class_name IS NOT NULL
                    UNION
                    SELECT class_name FROM subjects WHERE institution_id = ? AND COALESCE(is_archived, 0) = 0 AND (technology_id IN ($tech_ph) OR technology_id IS NULL OR technology_id = 0) AND class_name != '' AND class_name IS NOT NULL
                ) AS combined_classes
                ORDER BY class_name
            ";
            $params = [$this->institution_id, $this->institution_id, $this->institution_id, ...$user_tech_ids, $this->institution_id, ...$user_tech_ids];
            $types = "iii" . str_repeat("i", count($user_tech_ids)) . "i" . str_repeat("i", count($user_tech_ids));
        } else {
            $classes_sql = "
                SELECT DISTINCT class_name FROM (
                    SELECT class_name FROM academic_classes WHERE institution_id = ? AND is_active = 1 AND class_name != '' AND class_name IS NOT NULL
                    UNION
                    SELECT class_name FROM academic_class_sections WHERE institution_id = ? AND is_active = 1 AND class_name != '' AND class_name IS NOT NULL
                    UNION
                    SELECT class_name FROM students WHERE institution_id = ? AND status = 'active' AND class_name != '' AND class_name IS NOT NULL
                    UNION
                    SELECT class_name FROM subjects WHERE institution_id = ? AND COALESCE(is_archived, 0) = 0 AND class_name != '' AND class_name IS NOT NULL
                ) AS combined_classes
                ORDER BY class_name
            ";
            $params = [$this->institution_id, $this->institution_id, $this->institution_id, $this->institution_id];
            $types = "iiii";
        }

        $c_stmt = $this->conn->prepare($classes_sql);
        if ($c_stmt) {
            $c_stmt->bind_param($types, ...$params);
            $c_stmt->execute();
            $c_res = $c_stmt->get_result();
            while ($r = $c_res->fetch_assoc()) {
                $cn = trim($r['class_name']);
                if (!empty($cn)) $classes[] = $cn;
            }
            $c_stmt->close();
        }
        natsort($classes);
        $classes = array_values($classes);

        $technologies = [];
        if ($is_restricted_role) {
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
        $subject_sql = "SELECT id, subject_name, class_name, section, technology_id, teacher_id FROM subjects WHERE institution_id = ? AND COALESCE(is_archived, 0) = 0";
        $subject_params = [$this->institution_id];
        $subject_types = 'i';
        if ($is_restricted_role) {
            $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
            $subject_sql .= " AND (technology_id IN ($tech_ph) OR technology_id IS NULL OR technology_id = 0)";
            array_push($subject_params, ...$user_tech_ids);
            $subject_types .= str_repeat('i', count($user_tech_ids));
        }
        $sub_stmt = $this->conn->prepare($subject_sql . " ORDER BY subject_name");
        if ($sub_stmt) {
            $sub_stmt->bind_param($subject_types, ...$subject_params);
            $sub_stmt->execute();
            $sub_res = $sub_stmt->get_result();
            while ($r = $sub_res->fetch_assoc()) {
                $subjects[] = $r;
            }
            $sub_stmt->close();
        }

        // Eligible teaching staff scoped by program
        $staff = $this->getSubjectTeachers($is_restricted_role, $user_tech_ids);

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
    public function getSectionsForClass(string $class_name, bool $is_restricted_role = false, array $user_tech_ids = [], int $selected_technology = 0, ?int $session_id = null): array {
        $secs = [];
        if (empty($class_name)) return $secs;
        if (!$this->hasProgramScope($is_restricted_role, $user_tech_ids, $selected_technology)) return $secs;

        $session_id = $session_id ?? $this->active_session_id;
        if ($session_id !== -1 && !$this->getAcademicSession($session_id)) return $secs;

        $student_sql = "SELECT section FROM students WHERE institution_id = ?";
        $params = [$this->institution_id];
        $types = 'i';
        if ($session_id !== -1) {
            $student_sql .= " AND session_id = ?";
            $params[] = $session_id;
            $types .= 'i';
        }
        $student_sql .= " AND class_name = ? AND section IS NOT NULL AND section != ''";
        $subject_sql = "SELECT section FROM subjects WHERE institution_id = ? AND class_name = ? AND COALESCE(is_archived, 0) = 0 AND section IS NOT NULL AND section != ''";
        $params[] = $class_name;
        $types .= 's';
        if ($is_restricted_role) {
            $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
            $student_sql .= " AND (technology_id IN ($tech_ph) OR technology_id IS NULL OR technology_id = 0)";
            array_push($params, ...$user_tech_ids);
            $types .= str_repeat('i', count($user_tech_ids));
        }
        if ($selected_technology > 0) {
            $student_sql .= " AND technology_id = ?";
            $params[] = $selected_technology;
            $types .= 'i';
        }
        array_push($params, $this->institution_id, $class_name);
        $types .= 'is';
        if ($is_restricted_role) {
            $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
            $subject_sql .= " AND (technology_id IN ($tech_ph) OR technology_id IS NULL OR technology_id = 0)";
            array_push($params, ...$user_tech_ids);
            $types .= str_repeat('i', count($user_tech_ids));
        }
        if ($selected_technology > 0) {
            $subject_sql .= " AND technology_id = ?";
            $params[] = $selected_technology;
            $types .= 'i';
        }
        $union_stmt = $this->conn->prepare("SELECT DISTINCT section FROM ($student_sql UNION $subject_sql) AS combined_sections");
        $union_stmt->bind_param($types, ...$params);
        $union_stmt->execute();
        $union_res = $union_stmt->get_result();
        while ($sr = $union_res->fetch_assoc()) {
            $secs[] = $sr['section'];
        }
        $union_stmt->close();

        $configured_stmt = $this->conn->prepare("SELECT section FROM academic_class_sections WHERE institution_id = ? AND class_name = ? AND is_active = 1 AND section != '' ORDER BY section");
        $configured_stmt->bind_param('is', $this->institution_id, $class_name);
        $configured_stmt->execute();
        $configured_res = $configured_stmt->get_result();
        while ($configured = $configured_res->fetch_assoc()) {
            $secs[] = $configured['section'];
        }
        $configured_stmt->close();
        $secs = array_values(array_unique($secs));
        natsort($secs);
        return array_values($secs);
    }

    /**
     * List this institution's academic sessions for session-aware timetable operations.
     */
    public function getAcademicSessions(): array {
        $stmt = $this->conn->prepare("SELECT id, name, session_name, is_active FROM academic_sessions WHERE institution_id = ? ORDER BY is_active DESC, start_date DESC, id DESC");
        $stmt->bind_param('i', $this->institution_id);
        $stmt->execute();
        $sessions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $sessions;
    }

    /**
     * Resolve a session only when it belongs to this institution.
     */
    private function getAcademicSession(int $session_id): ?array {
        if ($session_id <= 0) return null;
        $stmt = $this->conn->prepare("SELECT id, name, session_name, is_active FROM academic_sessions WHERE id = ? AND institution_id = ? LIMIT 1");
        $stmt->bind_param('ii', $session_id, $this->institution_id);
        $stmt->execute();
        $session = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
        return $session;
    }

    /**
     * Build 7-day schedule grid for Class / Section / Technology.
     */
    public function getClassTimetable(string $class_name, string $section = '', int $selected_technology = 0, bool $is_restricted_role = false, array $user_tech_ids = []): array {
        $entries = [];
        if (empty($class_name)) return $entries;
        if (!$this->hasProgramScope($is_restricted_role, $user_tech_ids, $selected_technology)) return $entries;

        $sql = "SELECT t.*, s.subject_name, u.name as teacher_name
                FROM timetables t
                LEFT JOIN subjects s ON t.subject_id = s.id AND s.institution_id = t.institution_id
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
            $sql .= " AND (t.technology_id = ? OR t.technology_id = 0 OR t.technology_id IS NULL)";
            $sql .= " AND (s.technology_id = ? OR s.technology_id = 0 OR s.technology_id IS NULL OR t.subject_id IS NULL OR t.subject_id = 0)";
            $params[] = $selected_technology;
            $params[] = $selected_technology;
            $types .= "ii";
        } elseif ($is_restricted_role && !empty($user_tech_ids)) {
            $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
            $sql .= " AND (t.technology_id IN ($tech_ph) OR t.technology_id = 0 OR t.technology_id IS NULL)";
            $sql .= " AND (s.technology_id IN ($tech_ph) OR s.technology_id = 0 OR s.technology_id IS NULL OR t.subject_id IS NULL OR t.subject_id = 0)";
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
        if (!$this->hasProgramScope($is_restricted_role, $user_tech_ids, $selected_technology)) return $entries;
        if ($is_restricted_role && !$this->isTeacherPermittedForUser($teacher_id, true, $user_tech_ids)) return $entries;

        $sql = "SELECT t.*, s.subject_name, u.name as teacher_name
                FROM timetables t
                LEFT JOIN subjects s ON t.subject_id = s.id AND s.institution_id = t.institution_id
                LEFT JOIN users u ON t.staff_id = u.id
                WHERE t.institution_id = ? AND (t.session_id = ? OR ? = -1) AND t.staff_id = ?";

        $params = [$this->institution_id, $this->active_session_id, $this->active_session_id, $teacher_id];
        $types = "iiii";

        if ($selected_technology > 0) {
            $sql .= " AND (t.technology_id = ? OR t.technology_id = 0 OR t.technology_id IS NULL)";
            $sql .= " AND (s.technology_id = ? OR s.technology_id = 0 OR s.technology_id IS NULL OR t.subject_id IS NULL OR t.subject_id = 0)";
            $params[] = $selected_technology;
            $params[] = $selected_technology;
            $types .= "ii";
        } elseif ($is_restricted_role && !empty($user_tech_ids)) {
            $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
            $sql .= " AND (t.technology_id IN ($tech_ph) OR t.technology_id = 0 OR t.technology_id IS NULL)";
            $sql .= " AND (s.technology_id IN ($tech_ph) OR s.technology_id = 0 OR s.technology_id IS NULL OR t.subject_id IS NULL OR t.subject_id = 0)";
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
    public function getAvailabilityHeatmap(string $day, array $staff_list = [], bool $is_restricted_role = false, array $user_tech_ids = []): array {
        $avail_entries = [];
        if ($is_restricted_role && empty($user_tech_ids)) {
            return $avail_entries;
        }

        $sql = "SELECT t.*, s.subject_name, u.name as teacher_name
                FROM timetables t
                LEFT JOIN subjects s ON t.subject_id = s.id AND s.institution_id = t.institution_id
                LEFT JOIN users u ON t.staff_id = u.id AND u.institution_id = t.institution_id
                WHERE t.institution_id = ? AND (t.session_id = ? OR ? = -1) AND t.day_of_week = ?";

        $params = [$this->institution_id, $this->active_session_id, $this->active_session_id, $day];
        $types = "iiis";

        if ($is_restricted_role && !empty($user_tech_ids)) {
            $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
            $sql .= " AND (t.technology_id IN ($tech_ph) OR t.technology_id = 0 OR t.technology_id IS NULL)";
            $sql .= " AND (s.technology_id IN ($tech_ph) OR s.technology_id = 0 OR s.technology_id IS NULL OR t.subject_id IS NULL OR t.subject_id = 0)";
            foreach ($user_tech_ids as $tid) { $params[] = $tid; $types .= "i"; }
            foreach ($user_tech_ids as $tid) { $params[] = $tid; $types .= "i"; }
        }

        $sql .= " ORDER BY u.name, t.start_time";
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return $avail_entries;
        $stmt->bind_param($types, ...$params);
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
    public function checkSlotConflicts(array $data, bool $is_restricted_role = false, array $user_tech_ids = []): array {
        $slot_id = (int)($data['slot_id'] ?? 0);
        $day = $data['day'] ?? '';
        $start = $data['start_time'] ?? '';
        $end = $data['end_time'] ?? '';
        $class_name = $data['class_name'] ?? '';
        $staff_id = (int)($data['staff_id'] ?? 0);
        $room = trim($data['room_number'] ?? '');
        $section = !empty($data['section']) ? trim($data['section']) : null;
        $tech_id = !empty($data['technology_id']) ? (int)$data['technology_id'] : null;
        $subject_id = (int)($data['subject_id'] ?? 0);

        if (empty($day) || empty($start) || empty($end)) {
            return ['status' => 'error', 'message' => 'Incomplete data', 'conflicts' => []];
        }
        if (!$this->hasProgramScope($is_restricted_role, $user_tech_ids, (int)$tech_id)) {
            return ['status' => 'error', 'message' => 'You are not authorized for the selected program.', 'conflicts' => []];
        }
        if ($subject_id > 0) {
            $subject_scope = $this->conn->prepare('SELECT technology_id FROM subjects WHERE id = ? AND institution_id = ? AND COALESCE(is_archived, 0) = 0');
            $subject_scope->bind_param('ii', $subject_id, $this->institution_id);
            $subject_scope->execute();
            $subject = $subject_scope->get_result()->fetch_assoc();
            $subject_scope->close();
            if (!$subject || !$this->hasProgramScope($is_restricted_role, $user_tech_ids, (int)$subject['technology_id'])) {
                return ['status' => 'error', 'message' => 'You are not authorized for the selected subject program.', 'conflicts' => []];
            }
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
    public function saveSlot(int $user_id, string $user_email, array $data, bool $is_restricted_role = false, array $user_tech_ids = []): array {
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
        if (!$this->hasProgramScope($is_restricted_role, $user_tech_ids, (int)$tech_id)) {
            return ['status' => 'error', 'message' => 'You are not authorized for the selected program.'];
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
            $slotStmt = $this->conn->prepare('SELECT id, technology_id, subject_id FROM timetables WHERE id = ? AND institution_id = ? AND (session_id = ? OR ? = -1)');
            $slotStmt->bind_param('iiii', $slot_id, $this->institution_id, $this->active_session_id, $this->active_session_id);
            $slotStmt->execute();
            $existing_slot = $slotStmt->get_result()->fetch_assoc();
            $slotStmt->close();
            if (!$existing_slot) {
                return ['status' => 'error', 'message' => 'Timetable slot not found.'];
            }
            if ($is_restricted_role) {
                $existing_subj_tech = 0;
                if (!empty($existing_slot['subject_id'])) {
                    $st_chk = $this->conn->prepare("SELECT technology_id FROM subjects WHERE id = ? AND institution_id = ?");
                    $st_chk->bind_param("ii", $existing_slot['subject_id'], $this->institution_id);
                    $st_chk->execute();
                    $existing_subj_tech = (int)($st_chk->get_result()->fetch_assoc()['technology_id'] ?? 0);
                    $st_chk->close();
                }
                if (!$this->hasProgramScope($is_restricted_role, $user_tech_ids, (int)$existing_slot['technology_id'], $existing_subj_tech)) {
                    return ['status' => 'error', 'message' => 'You are not authorized to modify this timetable slot.'];
                }
            }
        }

        if (!$is_break && $subject_id !== null) {
            $subjectStmt = $this->conn->prepare('SELECT class_name, technology_id, teacher_id FROM subjects WHERE id = ? AND institution_id = ? AND COALESCE(is_archived, 0) = 0');
            $subjectStmt->bind_param('ii', $subject_id, $this->institution_id);
            $subjectStmt->execute();
            $subject = $subjectStmt->get_result()->fetch_assoc();
            $subjectStmt->close();
            if (!$subject || $subject['class_name'] !== $class_name) {
                return ['status' => 'error', 'message' => 'Invalid subject selected for this class.'];
            }
            $subject_technology_id = (int)($subject['technology_id'] ?? 0);
            if (!$this->hasProgramScope($is_restricted_role, $user_tech_ids, $subject_technology_id)) {
                return ['status' => 'error', 'message' => 'You are not authorized for the selected subject program.'];
            }
            if ($slot_id === 0 && $staff_id === null && !empty($subject['teacher_id'])) {
                $staff_id = (int)$subject['teacher_id'];
            }
        }

        if (!$is_break && $staff_id !== null) {
            if (!$this->isTeacherPermittedForUser($staff_id, $is_restricted_role, $user_tech_ids)) {
                return ['status' => 'error', 'message' => 'The selected teacher is not valid or not assigned to your permitted program.'];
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
                           LEFT JOIN subjects s ON t.subject_id = s.id AND s.institution_id = t.institution_id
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
                    $gs = $this->conn->prepare("SELECT subject_name FROM subjects WHERE id = ? AND institution_id = ?");
                    $gs->bind_param("ii", $subject_id, $this->institution_id);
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
                    $gst = $this->conn->prepare("SELECT name FROM users WHERE id = ? AND institution_id = ?");
                    $gst->bind_param("ii", $staff_id, $this->institution_id);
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
    public function deleteSlot(int $slot_id, string $user_email, bool $is_restricted_role = false, array $user_tech_ids = []): array {
        $get_info = $this->conn->prepare("SELECT t.class_name, t.day_of_week, t.technology_id, s.technology_id AS subject_technology_id, COALESCE(s.subject_name, t.break_label) as subject_name FROM timetables t LEFT JOIN subjects s ON t.subject_id = s.id AND s.institution_id = t.institution_id WHERE t.id = ? AND t.institution_id = ? AND (t.session_id = ? OR ? = -1)");
        $get_info->bind_param("iiii", $slot_id, $this->institution_id, $this->active_session_id, $this->active_session_id);
        $get_info->execute();
        $slot_info = $get_info->get_result()->fetch_assoc();
        $get_info->close();
        if (!$slot_info) return ['status' => 'error', 'message' => 'Slot not found'];
        if (!$this->hasProgramScope($is_restricted_role, $user_tech_ids, (int)$slot_info['technology_id'], (int)$slot_info['subject_technology_id'])) {
            return ['status' => 'error', 'message' => 'You are not authorized for this timetable slot.'];
        }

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
    public function duplicateSlot(int $slot_id, string $user_email, bool $is_restricted_role = false, array $user_tech_ids = []): array {
        $get = $this->conn->prepare("SELECT t.*, s.subject_name, s.technology_id AS subject_technology_id FROM timetables t LEFT JOIN subjects s ON t.subject_id = s.id AND s.institution_id = t.institution_id WHERE t.id=? AND t.institution_id=? AND (t.session_id = ? OR ? = -1)");
        $get->bind_param("iiii", $slot_id, $this->institution_id, $this->active_session_id, $this->active_session_id);
        $get->execute();
        $slot = $get->get_result()->fetch_assoc();
        $get->close();

        if (!$slot) {
            return ['status' => 'error', 'message' => 'Original slot not found'];
        }
        if (!$this->hasProgramScope($is_restricted_role, $user_tech_ids, (int)$slot['technology_id'], (int)$slot['subject_technology_id'])) {
            return ['status' => 'error', 'message' => 'You are not authorized for this timetable slot.'];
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
    public function copyTimetable(string $user_email, array $data, bool $is_restricted_role = false, array $user_tech_ids = []): array {
        $from_class = $data['from_class'] ?? '';
        $from_section = $data['from_section'] ?? '';
        $to_class = $data['to_class'] ?? '';
        $to_section = $data['to_section'] ?? '';
        $from_technology_id = (int)($data['from_technology_id'] ?? $data['technology_id'] ?? 0);
        $to_technology_id = (int)($data['to_technology_id'] ?? $data['technology_id'] ?? 0);
        $from_session_id = (int)($data['from_session_id'] ?? $this->active_session_id);
        $to_session_id = (int)($data['to_session_id'] ?? $this->active_session_id);
        $replace = isset($data['replace_existing']) && $data['replace_existing'] == '1';

        if (!$this->hasProgramScope($is_restricted_role, $user_tech_ids, $from_technology_id, $to_technology_id)) {
            return ['status' => 'error', 'message' => 'No program access is assigned to this account.'];
        }
        if ($is_restricted_role && $replace) {
            return ['status' => 'error', 'message' => 'Only administrators can replace an entire target timetable.'];
        }

        if ($from_class === '' || $to_class === '') {
            return ['status' => 'error', 'message' => 'Source and target classes are required.'];
        }

        $from_session = $this->getAcademicSession($from_session_id);
        $to_session = $this->getAcademicSession($to_session_id);
        if (!$from_session || !$to_session) {
            return ['status' => 'error', 'message' => 'Invalid source or target academic session.'];
        }

        if ($to_technology_id <= 0) {
            return ['status' => 'error', 'message' => 'Target technology is required.'];
        }

        if ($from_session_id === $to_session_id && $from_class === $to_class && $from_section === $to_section && $from_technology_id === $to_technology_id) {
            return ['status' => 'error', 'message' => 'Source and target session, class, section, and technology cannot all be the same.'];
        }

        // Fetch source slots
        $src_sql = "SELECT t.*, s.subject_name, s.technology_id AS subject_technology_id
                    FROM timetables t
                    LEFT JOIN subjects s ON t.subject_id = s.id AND s.institution_id = t.institution_id
                    WHERE t.institution_id = ? AND t.session_id = ? AND t.class_name = ?";
        if ($from_technology_id > 0) {
            $src_sql .= " AND (t.technology_id = ? OR t.technology_id = 0 OR t.technology_id IS NULL)";
        }

        if ($from_section !== '') {
            $src_sql .= " AND (t.section = ? OR t.section IS NULL OR t.section = '')";
            $src_stmt = $this->conn->prepare($src_sql);
            if ($from_technology_id > 0) {
                $src_stmt->bind_param("iisis", $this->institution_id, $from_session_id, $from_class, $from_technology_id, $from_section);
            } else {
                $src_stmt->bind_param("iiss", $this->institution_id, $from_session_id, $from_class, $from_section);
            }
        } else {
            $src_stmt = $this->conn->prepare($src_sql);
            if ($from_technology_id > 0) {
                $src_stmt->bind_param("iisi", $this->institution_id, $from_session_id, $from_class, $from_technology_id);
            } else {
                $src_stmt->bind_param("iis", $this->institution_id, $from_session_id, $from_class);
            }
        }
        $src_stmt->execute();
        $source_slots = $src_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $src_stmt->close();

        if (empty($source_slots)) {
            return ['status' => 'error', 'message' => 'Source class timetable is empty.'];
        }
        foreach ($source_slots as $slot) {
            if (!$this->hasProgramScope($is_restricted_role, $user_tech_ids, (int)$slot['technology_id'], (int)$slot['subject_technology_id'])) {
                return ['status' => 'error', 'message' => 'The source timetable contains slots outside your assigned programs.'];
            }
        }

        $lock_name = "timetable_lock_" . $this->institution_id . "_" . md5($to_session_id . '|' . $to_class . '|' . $to_section . '|' . $to_technology_id);
        $lock_acquired = false;
        $this->conn->begin_transaction();

        try {
            $lock_stmt = $this->conn->prepare("SELECT GET_LOCK(?, 30)");
            $lock_stmt->bind_param("s", $lock_name);
            $lock_stmt->execute();
            $lock_res = $lock_stmt->get_result()->fetch_row()[0];
            $lock_stmt->close();

            if ($lock_res != 1) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'System is busy processing this class. Please wait.'];
            }
            $lock_acquired = true;

            if ($replace) {
                $del_sql = "DELETE FROM timetables WHERE institution_id=? AND session_id=? AND class_name=? AND technology_id = ?";
                if ($to_section !== '') {
                    $del_sql .= " AND section=?";
                    $del = $this->conn->prepare($del_sql);
                    $del->bind_param("iisis", $this->institution_id, $to_session_id, $to_class, $to_technology_id, $to_section);
                } else {
                    $del = $this->conn->prepare($del_sql);
                    $del->bind_param("iisi", $this->institution_id, $to_session_id, $to_class, $to_technology_id);
                }
                $del->execute();
                $del->close();
            }

            $tgt_subjects = [];
            $target_subject_sql = "SELECT id, subject_name FROM subjects WHERE institution_id = ? AND class_name = ? AND COALESCE(is_archived, 0) = 0";
            $target_subject_params = [$this->institution_id, $to_class];
            $target_subject_types = 'is';
            if ($is_restricted_role) {
                $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
                $target_subject_sql .= " AND (technology_id IN ($tech_ph) OR technology_id IS NULL OR technology_id = 0)";
                array_push($target_subject_params, ...$user_tech_ids);
                $target_subject_types .= str_repeat('i', count($user_tech_ids));
            }
            $target_subject_sql .= " AND (technology_id = ? OR technology_id IS NULL OR technology_id = 0)";
            $target_subject_params[] = $to_technology_id;
            $target_subject_types .= 'i';
            $sub_map_stmt = $this->conn->prepare($target_subject_sql);
            $sub_map_stmt->bind_param($target_subject_types, ...$target_subject_params);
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
            $skipped_invalid = 0;

            $check_conflict_stmt_sec = $this->conn->prepare("SELECT id FROM timetables
                WHERE institution_id=? AND session_id=? AND day_of_week=?
                AND (technology_id = ? OR technology_id = 0 OR technology_id IS NULL)
                AND ((class_name=? AND (section=? OR section IS NULL OR section = '') AND start_time < ? AND end_time > ?)
                  OR (staff_id = ? AND staff_id > 0 AND start_time < ? AND end_time > ?)
                  OR (room_number = ? AND room_number != '' AND start_time < ? AND end_time > ?)
                ) LIMIT 1");

            $check_conflict_stmt_all = $this->conn->prepare("SELECT id FROM timetables
                WHERE institution_id=? AND session_id=? AND day_of_week=?
                AND (technology_id = ? OR technology_id = 0 OR technology_id IS NULL)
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
                $new_tech_id = $to_technology_id;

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

                if ($s_start >= $s_end) {
                    $skipped_invalid++;
                    continue;
                }

                if ($to_section !== '') {
                    $check_conflict_stmt_sec->bind_param("iisissssisssss",
                        $this->institution_id, $to_session_id, $s_day,
                        $to_technology_id, $to_class, $to_section, $s_end, $s_start,
                        $s_staff, $s_end, $s_start,
                        $s_room, $s_end, $s_start
                    );
                    $check_stmt = $check_conflict_stmt_sec;
                } else {
                    $check_conflict_stmt_all->bind_param("iisisssisssss",
                        $this->institution_id, $to_session_id, $s_day,
                        $to_technology_id, $to_class, $s_end, $s_start,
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
                    $this->institution_id, $to_session_id, $to_class, $to_section, $new_subject_id, $new_tech_id, $slot['is_break'], $slot['break_label'], $s_staff, $slot['day_of_week'], $slot['start_time'], $slot['end_time'], $s_room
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
                $from_session_name = $from_session['session_name'] ?: $from_session['name'];
                $to_session_name = $to_session['session_name'] ?: $to_session['name'];
                logAdminAction($this->conn, $this->institution_id, $user_email, "TIMETABLE_COPY", "Copied timetable from $from_session_name / $from_class ($from_section) to $to_session_name / $to_class ($to_section). Slots copied: $copied_count");
            }
            $msg = "Successfully copied all $copied_count slots.";
            $st = 'success';

            if ($copied_count < $total_source || $skipped_subject > 0) {
                $reasons = [];
                if ($skipped_conflict > 0) $reasons[] = "$skipped_conflict skipped due to scheduling conflicts";
                if ($skipped_invalid > 0) $reasons[] = "$skipped_invalid skipped due to invalid time ranges";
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
    public function updateSlotDayOnDrop(int $slot_id, string $new_day, string $user_email, bool $is_restricted_role = false, array $user_tech_ids = []): array {
        $valid_days = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];
        if (!in_array($new_day, $valid_days, true)) {
            return ['status' => 'error', 'message' => 'Invalid day specified.'];
        }

        $q = $this->conn->prepare("SELECT t.class_name, t.start_time, t.end_time, t.staff_id, t.room_number, t.section, t.technology_id, s.technology_id AS subject_technology_id FROM timetables t LEFT JOIN subjects s ON s.id = t.subject_id AND s.institution_id = t.institution_id WHERE t.id=? AND t.institution_id=? AND (t.session_id = ? OR ? = -1)");
        $q->bind_param("iiii", $slot_id, $this->institution_id, $this->active_session_id, $this->active_session_id);
        $q->execute();
        $res = $q->get_result();
        if ($res->num_rows === 0) {
            $q->close();
            return ['status' => 'error', 'message' => 'Slot not found'];
        }
        $slot_data = $res->fetch_assoc();
        $q->close();
        if (!$this->hasProgramScope($is_restricted_role, $user_tech_ids, (int)$slot_data['technology_id'], (int)$slot_data['subject_technology_id'])) {
            return ['status' => 'error', 'message' => 'You are not authorized for this timetable slot.'];
        }

        $class_name = $slot_data['class_name'];
        $start = $slot_data['start_time'];
        $end = $slot_data['end_time'];
        $staff_id = (int)$slot_data['staff_id'];
        $room = $slot_data['room_number'];
        $section = $slot_data['section'];
        $tech_id = (int)$slot_data['technology_id'];

        // Check class overlap
        $ov_stmt = $this->conn->prepare("SELECT id FROM timetables WHERE institution_id=? AND (session_id = ? OR ? = -1) AND class_name=? AND day_of_week=? AND start_time < ? AND end_time > ? AND id != ? AND (technology_id = ? OR technology_id IS NULL OR ? IS NULL) AND (section = ? OR section IS NULL OR section = '' OR ? IS NULL)");
        $sec_val = $section;
        $ov_stmt->bind_param("iiissssiiiss", $this->institution_id, $this->active_session_id, $this->active_session_id, $class_name, $new_day, $end, $start, $slot_id, $tech_id, $tech_id, $sec_val, $sec_val);
        $ov_stmt->execute();
        if ($ov_stmt->get_result()->num_rows > 0) {
            $ov_stmt->close();
            return ['status' => 'error', 'message' => 'Conflict: Class already has a subject at this time on ' . $new_day];
        }
        $ov_stmt->close();

        // Check teacher overlap
        if ($staff_id > 0) {
            $t_stmt = $this->conn->prepare("SELECT id FROM timetables WHERE institution_id=? AND (session_id = ? OR ? = -1) AND staff_id=? AND day_of_week=? AND start_time < ? AND end_time > ? AND id != ?");
            $t_stmt->bind_param("iiiisssi", $this->institution_id, $this->active_session_id, $this->active_session_id, $staff_id, $new_day, $end, $start, $slot_id);
            $t_stmt->execute();
            if ($t_stmt->get_result()->num_rows > 0) {
                $t_stmt->close();
                return ['status' => 'error', 'message' => 'Conflict: Teacher is busy at this time on ' . $new_day];
            }
            $t_stmt->close();
        }

        // Check room overlap
        if (!empty($room)) {
             $r_stmt = $this->conn->prepare("SELECT id FROM timetables WHERE institution_id=? AND (session_id = ? OR ? = -1) AND room_number=? AND day_of_week=? AND start_time < ? AND end_time > ? AND id != ?");
             $r_stmt->bind_param("iiissssi", $this->institution_id, $this->active_session_id, $this->active_session_id, $room, $new_day, $end, $start, $slot_id);
             $r_stmt->execute();
             if ($r_stmt->get_result()->num_rows > 0) {
                 $room_esc = htmlspecialchars($room, ENT_QUOTES, 'UTF-8');
                 $r_stmt->close();
                 return ['status' => 'error', 'message' => 'Conflict: Room ' . $room_esc . ' is occupied at this time on ' . $new_day];
             }
             $r_stmt->close();
        }

        $stmt = $this->conn->prepare("UPDATE timetables SET day_of_week = ? WHERE id = ? AND institution_id = ? AND (session_id = ? OR ? = -1)");
        $stmt->bind_param("siiii", $new_day, $slot_id, $this->institution_id, $this->active_session_id, $this->active_session_id);

        if ($stmt->execute()) {
            $get_sub = $this->conn->prepare("SELECT t.class_name, COALESCE(s.subject_name, t.break_label) as subject_name FROM timetables t LEFT JOIN subjects s ON t.subject_id = s.id AND s.institution_id = t.institution_id WHERE t.id = ? AND t.institution_id = ?");
            $get_sub->bind_param("ii", $slot_id, $this->institution_id);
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
        $user_tech_ids = $this->getUserTechnologyIds($user_id);

        if ($is_restricted_role && empty($user_tech_ids)) {
            return [
                'all_technologies'   => [],
                'all_sections'       => [],
                'all_classes'        => [],
                'is_restricted_role' => true,
                'user_tech_ids'      => []
            ];
        }

        // Get Technologies
        $all_technologies = [];
        $tech_sql = "SELECT t.id, t.name as tech_name, d.name as dept_name
                     FROM technologies t
                     JOIN departments d ON t.dept_id = d.id
                     WHERE d.institution_id = ?";

        if ($is_restricted_role) {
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
        if ($is_restricted_role) {
            $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
            $sec_stmt = $this->conn->prepare("
                SELECT DISTINCT TRIM(section) as section FROM (
                    SELECT section FROM students WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND (technology_id IN ($tech_ph) OR technology_id IS NULL OR technology_id = 0) AND section != '' AND section IS NOT NULL
                    UNION
                    SELECT section FROM subjects WHERE institution_id = ? AND (technology_id IN ($tech_ph) OR technology_id IS NULL OR technology_id = 0) AND section != '' AND section IS NOT NULL
                ) AS combined_sections
                ORDER BY section
            ");
            $sec_params = [$this->institution_id, $this->active_session_id, $this->active_session_id, ...$user_tech_ids, $this->institution_id, ...$user_tech_ids];
            $sec_types = "iii" . str_repeat("i", count($user_tech_ids)) . "i" . str_repeat("i", count($user_tech_ids));
            $sec_stmt->bind_param($sec_types, ...$sec_params);
        } else {
            $sec_stmt = $this->conn->prepare("
                SELECT DISTINCT TRIM(section) as section FROM students WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND section != '' AND section IS NOT NULL
                UNION
                SELECT DISTINCT TRIM(section) as section FROM subjects WHERE institution_id = ? AND section != '' AND section IS NOT NULL
                ORDER BY section
            ");
            $sec_stmt->bind_param("iiii", $this->institution_id, $this->active_session_id, $this->active_session_id, $this->institution_id);
        }
        if ($sec_stmt) {
            $sec_stmt->execute();
            $sec_raw = $sec_stmt->get_result();
            while ($row = $sec_raw->fetch_assoc()) {
                $all_sections[] = $row['section'];
            }
            $sec_stmt->close();
        }

        $configured_sections = $this->conn->prepare("SELECT DISTINCT section FROM academic_class_sections WHERE institution_id = ? AND is_active = 1 AND section != '' ORDER BY section");
        $configured_sections->bind_param('i', $this->institution_id);
        $configured_sections->execute();
        foreach ($configured_sections->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $all_sections[] = $row['section'];
        }
        $configured_sections->close();
        $all_sections = array_values(array_unique($all_sections));
        natsort($all_sections);
        $all_sections = array_values($all_sections);

        // Get unique classes from students
        $classes = [];
        if ($is_restricted_role) {
            $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
            $c_stmt = $this->conn->prepare("SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND status='active' AND (technology_id IN ($tech_ph) OR technology_id IS NULL OR technology_id = 0) ORDER BY class_name");
            $c_params = [$this->institution_id, $this->active_session_id, $this->active_session_id, ...$user_tech_ids];
            $c_types = "iii" . str_repeat("i", count($user_tech_ids));
            $c_stmt->bind_param($c_types, ...$c_params);
        } else {
            $c_stmt = $this->conn->prepare("SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND status='active' ORDER BY class_name");
            $c_stmt->bind_param("iii", $this->institution_id, $this->active_session_id, $this->active_session_id);
        }
        if ($c_stmt) {
            $c_stmt->execute();
            $c_res = $c_stmt->get_result();
            while ($row = $c_res->fetch_assoc()) {
                $classes[] = $row['class_name'];
            }
            $c_stmt->close();
        }

        // Fetch subject classes
        $s_classes = [];
        $s_classes_sql = "SELECT DISTINCT class_name FROM subjects WHERE institution_id = ?";
        if ($is_restricted_role) {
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

        $configured_classes = $this->conn->prepare("
            SELECT class_name FROM academic_classes WHERE institution_id = ? AND is_active = 1 AND class_name != ''
            UNION
            SELECT class_name FROM academic_class_sections WHERE institution_id = ? AND is_active = 1 AND class_name != ''
        ");
        $configured_classes->bind_param('ii', $this->institution_id, $this->institution_id);
        $configured_classes->execute();
        foreach ($configured_classes->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $s_classes[] = $row['class_name'];
        }
        $configured_classes->close();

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
        if ($is_restricted_role && empty($user_tech_ids)) {
            return [];
        }

        $class_filter = trim($filters['class'] ?? ($filters['class_name'] ?? ''));
        $section_filter = trim($filters['section'] ?? '');
        $technology_filter = !empty($filters['technology']) ? (int)$filters['technology'] : (!empty($filters['technology_id']) ? (int)$filters['technology_id'] : 0);
        $search_filter = trim($filters['search'] ?? '');
        $archive_filter = ($filters['archive'] ?? 'active') === 'archived' ? 1 : 0;
        $assigned_teacher = (int)($filters['assigned_teacher'] ?? 0);
        $subjects = [];

        if ($is_restricted_role && $technology_filter > 0 && !in_array($technology_filter, $user_tech_ids, true)) {
            return [];
        }

        $query = "SELECT s.*, t.name as tech_name, d.name as dept_name, u.name as teacher_name,
                  (SELECT COUNT(*) FROM timetables WHERE subject_id = s.id AND institution_id = s.institution_id AND (session_id = ? OR ? = -1)) as is_scheduled,
                  (SELECT COUNT(*) FROM homework WHERE subject_id = s.id AND institution_id = s.institution_id) as homework_usage,
                  (SELECT COUNT(*) FROM performance WHERE subject_id = s.id AND institution_id = s.institution_id) as performance_usage,
                  (SELECT COUNT(*) FROM quizzes WHERE subject_id = s.id AND institution_id = s.institution_id) as quiz_usage
                  FROM subjects s
                  LEFT JOIN users u ON u.id = s.teacher_id AND u.institution_id = s.institution_id
                  LEFT JOIN technologies t ON s.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id)
                  LEFT JOIN departments d ON t.dept_id = d.id AND d.institution_id = s.institution_id
                  WHERE s.institution_id = ?";

        $query .= " AND COALESCE(s.is_archived, 0) = ?";
        $params = [$this->active_session_id, $this->active_session_id, $this->institution_id, $archive_filter];
        $types = "iiii";

        if ($is_restricted_role) {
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

        if ($assigned_teacher === -1) {
            $query .= " AND s.teacher_id IS NULL";
        } elseif ($assigned_teacher > 0) {
            $query .= " AND s.teacher_id = ?";
            $params[] = $assigned_teacher;
            $types .= 'i';
        }

        if ($search_filter !== '') {
            $query .= " AND (s.subject_name LIKE ? OR s.code LIKE ? OR u.name LIKE ?)";
            $search_like = '%' . $search_filter . '%';
            array_push($params, $search_like, $search_like, $search_like);
            $types .= 'sss';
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

    /** Clone active subject definitions between class scopes without codes or timetable slots. */
    public function cloneSubjectScope(array $data, string $user_email, bool $is_restricted_role, array $user_tech_ids): array {
        $source_class = trim($data['source_class'] ?? '');
        $source_section = trim($data['source_section'] ?? '');
        $source_technology = !empty($data['source_technology']) ? (int)$data['source_technology'] : null;
        $target_class = trim($data['target_class'] ?? '');
        $target_section = trim($data['target_section'] ?? '');
        $target_technology = !empty($data['target_technology']) ? (int)$data['target_technology'] : null;

        if ($source_class === '' || $target_class === '') return ['status' => 'error', 'message' => 'Source and target classes are required.'];
        if ($source_class === $target_class && $source_section === $target_section && $source_technology === $target_technology) {
            return ['status' => 'error', 'message' => 'Source and target scopes must be different.'];
        }
        if ($is_restricted_role && (empty($user_tech_ids) || ($source_technology !== null && !in_array($source_technology, $user_tech_ids, true)) || $target_technology === null || !in_array($target_technology, $user_tech_ids, true))) {
            return ['status' => 'error', 'message' => 'You are not authorized for the selected program scope.'];
        }

        $source = $this->conn->prepare("SELECT subject_name, subject_type, credit_hours, weekly_periods, teacher_id FROM subjects WHERE institution_id = ? AND class_name = ? AND section <=> ? AND technology_id <=> ? AND COALESCE(is_archived, 0) = 0 ORDER BY subject_name");
        $source->bind_param('issi', $this->institution_id, $source_class, $source_section, $source_technology);
        $source->execute();
        $subjects = $source->get_result()->fetch_all(MYSQLI_ASSOC);
        $source->close();
        if (!$subjects) return ['status' => 'error', 'message' => 'No active subjects were found in the source scope.'];

        $exists = $this->conn->prepare("SELECT id FROM subjects WHERE institution_id = ? AND class_name = ? AND section <=> ? AND technology_id <=> ? AND subject_name = ? LIMIT 1");
        $insert = $this->conn->prepare("INSERT INTO subjects (institution_id, technology_id, subject_name, class_name, section, code, subject_type, credit_hours, weekly_periods, teacher_id) VALUES (?, ?, ?, ?, ?, NULL, ?, ?, ?, ?)");
        $created = 0;
        $skipped = 0;
        $this->conn->begin_transaction();
        try {
            foreach ($subjects as $subject) {
                $exists->bind_param('issis', $this->institution_id, $target_class, $target_section, $target_technology, $subject['subject_name']);
                $exists->execute();
                if ($exists->get_result()->num_rows > 0) { $skipped++; continue; }
                $insert->bind_param('iissssiii', $this->institution_id, $target_technology, $subject['subject_name'], $target_class, $target_section, $subject['subject_type'], $subject['credit_hours'], $subject['weekly_periods'], $subject['teacher_id']);
                if (!$insert->execute()) throw new RuntimeException($insert->error);
                $created++;
            }
            $this->conn->commit();
        } catch (Throwable $e) {
            $this->conn->rollback();
            $exists->close();
            $insert->close();
            return ['status' => 'error', 'message' => 'Subjects could not be cloned.'];
        }
        $exists->close();
        $insert->close();
        if (function_exists('logAdminAction')) {
            logAdminAction($this->conn, $this->institution_id, $user_email, 'SUBJECT_CLONE', "Cloned $created subjects from $source_class/$source_section to $target_class/$target_section; skipped $skipped duplicates");
        }
        return ['status' => 'success', 'message' => "Cloned $created subject" . ($created === 1 ? '' : 's') . ($skipped ? "; skipped $skipped duplicate" . ($skipped === 1 ? '' : 's') : '') . '.'];
    }

    /** Import subject definitions from the module's round-trip CSV format. */
    public function importSubjectsCsv(array $file, string $user_email, bool $is_restricted_role, array $user_tech_ids): array {
        if ($is_restricted_role && empty($user_tech_ids)) {
            return ['status' => 'error', 'message' => 'You are not authorized to import subjects (no program assigned).'];
        }
        require_once __DIR__ . '/security.php';
        $validation = validateUploadedFile($file, ['csv'], 2 * 1024 * 1024);
        if (!$validation['valid']) return ['status' => 'error', 'message' => $validation['error']];
        $handle = fopen($file['tmp_name'], 'r');
        if (!$handle) return ['status' => 'error', 'message' => 'Unable to read the CSV file.'];
        $header = fgetcsv($handle);
        if (!$header) { fclose($handle); return ['status' => 'error', 'message' => 'CSV header is missing.']; }
        $map = [];
        foreach ($header as $index => $name) $map[strtolower(trim((string)$name, " \t\n\r\0\x0B\xEF\xBB\xBF"))] = $index;
        foreach (['subject', 'class'] as $required) {
            if (!isset($map[$required])) { fclose($handle); return ['status' => 'error', 'message' => "CSV column '$required' is required."]; }
        }

        $valid_technologies = [];
        $result = $this->conn->prepare("SELECT t.id FROM technologies t JOIN departments d ON d.id = t.dept_id WHERE d.institution_id = ?");
        $result->bind_param('i', $this->institution_id); $result->execute();
        foreach ($result->get_result()->fetch_all(MYSQLI_ASSOC) as $row) $valid_technologies[(int)$row['id']] = true;
        $result->close();
        $valid_teachers = array_fill_keys(array_map(static fn($row) => (int)$row['id'], $this->getSubjectTeachers($is_restricted_role, $user_tech_ids)), true);

        $exists = $this->conn->prepare("SELECT id FROM subjects WHERE institution_id = ? AND class_name = ? AND section <=> ? AND technology_id <=> ? AND subject_name = ? LIMIT 1");
        $code_exists = $this->conn->prepare("SELECT id FROM subjects WHERE institution_id = ? AND code = ? LIMIT 1");
        $insert = $this->conn->prepare("INSERT INTO subjects (institution_id, technology_id, subject_name, class_name, section, code, subject_type, credit_hours, weekly_periods, teacher_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $created = 0; $skipped = 0; $row_number = 1; $errors = [];
        while (($row = fgetcsv($handle)) !== false && $row_number <= 500) {
            $row_number++;
            $get = static fn(string $column) => isset($map[$column], $row[$map[$column]]) ? trim((string)$row[$map[$column]]) : '';
            $name = substr($get('subject'), 0, 100); $class = substr($get('class'), 0, 50); $section = substr($get('section'), 0, 50);
            $code = strtoupper(substr($get('code'), 0, 20)); $type = strtolower($get('type') ?: 'theory');
            $technology = $get('program id') === '' ? null : (int)$get('program id');
            $teacher = $get('teacher id') === '' ? null : (int)$get('teacher id');
            $credits = $get('credit hours') === '' ? null : (int)$get('credit hours');
            $periods = $get('weekly periods') === '' ? null : (int)$get('weekly periods');
            if ($name === '' || $class === '') { $errors[] = "Row $row_number: subject and class are required"; continue; }
            if ($code !== '' && !preg_match('/^[A-Z0-9-]+$/', $code)) { $errors[] = "Row $row_number: invalid code"; continue; }
            if (!in_array($type, ['theory', 'practical', 'both'], true)) { $errors[] = "Row $row_number: invalid type"; continue; }
            if (($technology && !isset($valid_technologies[$technology])) || ($is_restricted_role && (!$technology || !in_array($technology, $user_tech_ids, true)))) { $errors[] = "Row $row_number: invalid program"; continue; }
            if ($teacher && !isset($valid_teachers[$teacher])) { $errors[] = "Row $row_number: invalid teacher"; continue; }
            if (($credits !== null && ($credits < 1 || $credits > 20)) || ($periods !== null && ($periods < 1 || $periods > 30))) { $errors[] = "Row $row_number: hours/periods out of range"; continue; }
            $exists->bind_param('issis', $this->institution_id, $class, $section, $technology, $name); $exists->execute();
            if ($exists->get_result()->num_rows) { $skipped++; continue; }
            if ($code !== '') { $code_exists->bind_param('is', $this->institution_id, $code); $code_exists->execute(); if ($code_exists->get_result()->num_rows) { $errors[] = "Row $row_number: code already exists"; continue; } }
            $code_value = $code === '' ? null : $code;
            $insert->bind_param('iisssssiii', $this->institution_id, $technology, $name, $class, $section, $code_value, $type, $credits, $periods, $teacher);
            if ($insert->execute()) $created++; else $errors[] = "Row $row_number: database rejected the row";
        }
        $row_limit_reached = !feof($handle);
        if ($row_limit_reached) $errors[] = 'Import stopped at the 500-row limit.';
        fclose($handle); $exists->close(); $code_exists->close(); $insert->close();
        if (function_exists('logAdminAction')) logAdminAction($this->conn, $this->institution_id, $user_email, 'SUBJECT_IMPORT', "Imported $created subjects; skipped $skipped duplicates; " . count($errors) . ' errors');
        $message = "Imported $created subject" . ($created === 1 ? '' : 's') . "; skipped $skipped duplicate" . ($skipped === 1 ? '' : 's') . '.';
        if ($errors) $message .= ' ' . implode(' | ', array_slice($errors, 0, 3)) . (count($errors) > 3 ? ' | More errors omitted.' : '');
        if ($row_limit_reached && !str_contains($message, 'Import stopped at the 500-row limit.')) $message .= ' Import stopped at the 500-row limit.';
        return ['status' => $created > 0 ? 'success' : 'error', 'message' => $message];
    }

    /** Archive or restore a subject without disturbing dependent academic records. */
    public function setSubjectArchiveStatus(int $subject_id, bool $archived, string $user_email, bool $is_restricted_role = false, array $user_tech_ids = []): array {
        if ($subject_id <= 0) return ['status' => 'error', 'message' => 'Invalid subject ID.'];
        $subject = $this->conn->prepare("SELECT subject_name, technology_id FROM subjects WHERE id = ? AND institution_id = ?");
        $subject->bind_param("ii", $subject_id, $this->institution_id);
        $subject->execute();
        $row = $subject->get_result()->fetch_assoc();
        $subject->close();
        if (!$row) return ['status' => 'error', 'message' => 'Subject not found.'];

        if ($is_restricted_role) {
            if (empty($user_tech_ids)) {
                return ['status' => 'error', 'message' => 'Error: You are not authorized to modify subject status.'];
            }
            $target_tech = (int)($row['technology_id'] ?? 0);
            if ($target_tech === 0) {
                return ['status' => 'error', 'message' => 'Error: Only administrators can modify common subjects.'];
            }
            if (!in_array($target_tech, $user_tech_ids, true)) {
                return ['status' => 'error', 'message' => 'Error: You are not authorized to modify subjects for this technology.'];
            }
        }

        $sql = $archived
            ? "UPDATE subjects SET is_archived = 1, archived_at = CURRENT_TIMESTAMP WHERE id = ? AND institution_id = ?"
            : "UPDATE subjects SET is_archived = 0, archived_at = NULL WHERE id = ? AND institution_id = ?";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param("ii", $subject_id, $this->institution_id);
        $ok = $stmt->execute();
        $stmt->close();
        if (!$ok) return ['status' => 'error', 'message' => 'Unable to update subject status.'];

        if (function_exists('logAdminAction')) {
            logAdminAction($this->conn, $this->institution_id, $user_email, $archived ? 'SUBJECT_ARCHIVE' : 'SUBJECT_RESTORE', ($archived ? 'Archived ' : 'Restored ') . "subject: {$row['subject_name']} (ID: $subject_id)");
        }

        return ['status' => 'success', 'message' => $archived ? 'Subject archived. Historical records were retained.' : 'Subject restored successfully.'];
    }

    /**
     * Add Subject and optionally schedule in timetable.
     */
    public function addSubject(int $user_id, string $user_email, array $data, bool $is_restricted_role, array $user_tech_ids): array {
        $subject_name = trim($data['subject_name'] ?? '');
        $class_name = trim($data['class_name'] ?? '');
        $section = trim($data['section'] ?? '');
        $code = strtoupper(trim($data['code'] ?? ''));
        $code_for_storage = $code !== '' ? $code : null;
        $subject_type = strtolower(trim($data['subject_type'] ?? 'theory'));
        $credit_hours = trim((string)($data['credit_hours'] ?? ''));
        $weekly_periods = trim((string)($data['weekly_periods'] ?? ''));
        $teacher_id = !empty($data['teacher_id']) ? (int)$data['teacher_id'] : null;
        $technology_id = !empty($data['technology_id']) ? (int)$data['technology_id'] : null;

        if (empty($subject_name) || empty($class_name)) {
            return ['status' => 'error', 'message' => 'Subject Name and Class are required.'];
        }

        if ($code !== '' && !preg_match('/^[A-Z0-9-]{1,20}$/', $code)) {
            return ['status' => 'error', 'message' => 'Subject code may contain only letters, numbers, and hyphens.'];
        }

        if (!in_array($subject_type, ['theory', 'practical', 'both'], true)) {
            return ['status' => 'error', 'message' => 'Choose a valid subject type.'];
        }
        if (($credit_hours !== '' && (!ctype_digit($credit_hours) || (int)$credit_hours < 1 || (int)$credit_hours > 20))
            || ($weekly_periods !== '' && (!ctype_digit($weekly_periods) || (int)$weekly_periods < 1 || (int)$weekly_periods > 30))) {
            return ['status' => 'error', 'message' => 'Credit hours or weekly periods are outside the allowed range.'];
        }
        $credit_hours = $credit_hours === '' ? null : (int)$credit_hours;
        $weekly_periods = $weekly_periods === '' ? null : (int)$weekly_periods;
        if ($teacher_id) {
            if (!$this->isTeacherPermittedForUser($teacher_id, $is_restricted_role, $user_tech_ids)) {
                return ['status' => 'error', 'message' => 'Choose an active teacher assigned to your program from this institution.'];
            }
        }
        // Server-side authorization check for restricted roles
        if ($is_restricted_role) {
            if (empty($user_tech_ids)) {
                return ['status' => 'error', 'message' => 'Error: You are not authorized to add subjects (no program assigned).'];
            }
            if (empty($technology_id)) {
                return ['status' => 'error', 'message' => 'Error: Only administrators can create common subjects.'];
            }
            if (!in_array($technology_id, $user_tech_ids, true)) {
                return ['status' => 'error', 'message' => 'Error: You are not authorized to add subjects for this technology.'];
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

        if ($code !== '') {
            $code_check = $this->conn->prepare("SELECT id FROM subjects WHERE institution_id = ? AND code = ? LIMIT 1");
            $code_check->bind_param("is", $this->institution_id, $code);
            $code_check->execute();
            if ($code_check->get_result()->num_rows > 0) {
                $code_check->close();
                return ['status' => 'error', 'message' => "Subject code '$code' is already in use."];
            }
            $code_check->close();
        }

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
            $stmt = $this->conn->prepare("INSERT INTO subjects (institution_id, subject_name, class_name, section, technology_id, code, subject_type, credit_hours, weekly_periods, teacher_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("isssissiii", $this->institution_id, $subject_name, $class_name, $section, $technology_id, $code_for_storage, $subject_type, $credit_hours, $weekly_periods, $teacher_id);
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
            if ($code !== '') $log_details .= " [Code: $code]";
            $log_details .= " [Type: $subject_type]";
            if ($teacher_id) $log_details .= " [Teacher ID: $teacher_id]";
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
                    $conflict = $this->checkSlotConflicts(['day' => $day, 'start_time' => $start_time, 'end_time' => $end_time, 'class_name' => $class_name, 'section' => $section, 'technology_id' => $tt_tech_val, 'staff_id' => $teacher_id]);
                    if (!empty($conflict['conflicts'])) {
                        $message = 'Subject added, but the requested timetable slot was skipped: ' . implode(' ', $conflict['conflicts']);
                    } else {
                        $tt_stmt = $this->conn->prepare(
                        "INSERT INTO timetables
                         (institution_id, session_id, class_name, section, subject_id, technology_id, is_break, break_label, staff_id, day_of_week, start_time, end_time, room_number, created_by)
                         VALUES (?, ?, ?, ?, ?, ?, 0, '', ?, ?, ?, ?, '', ?)"
                        );
                        $tt_stmt->bind_param("iissiiisssi", $this->institution_id, $zero_session, $class_name, $section, $new_subject_id, $tt_tech_val, $teacher_id, $day, $start_time, $end_time, $user_id);
                        $tt_stmt->execute();
                        $tt_stmt->close();
                        $message = "Subject added and scheduled for $day!";
                    }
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

                $conflict = $this->checkSlotConflicts(['day' => $target_day, 'start_time' => $auto_start, 'end_time' => $auto_end, 'class_name' => $class_name, 'section' => $section, 'technology_id' => $tt_tech_val, 'staff_id' => $teacher_id]);
                if (!empty($conflict['conflicts'])) {
                    $message = 'Subject added, but automatic scheduling was skipped: ' . implode(' ', $conflict['conflicts']);
                } else {
                    $tt_stmt = $this->conn->prepare(
                        "INSERT INTO timetables
                         (institution_id, session_id, class_name, section, subject_id, technology_id, is_break, break_label, staff_id, day_of_week, start_time, end_time, room_number, created_by)
                         VALUES (?, ?, ?, ?, ?, ?, 0, '', ?, ?, ?, ?, '', ?)"
                    );
                    $tt_stmt->bind_param("iissiiisssi", $this->institution_id, $zero_session, $class_name, $section, $new_subject_id, $tt_tech_val, $teacher_id, $target_day, $auto_start, $auto_end, $user_id);
                    $tt_stmt->execute();
                    $tt_stmt->close();
                    $nice_time = date('h:i A', strtotime($auto_start));
                    $message = "Subject added! Automatically scheduled for $target_day at $nice_time.";
                }
            }

            if ($class_warning) {
                $message .= " (Note: Class '$class_name' currently has no students enrolled yet).";
            }

            $this->conn->commit();
            return ['status' => 'success', 'message' => $message, 'subject_id' => $new_subject_id];
        } catch (Exception $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Exception adding subject: ' . $e->getMessage()];
        }
    }

    /** Update a subject's identity and operational metadata without changing its scope. */
    public function updateSubject(int $subject_id, string $user_email, array $data, bool $is_restricted_role = false, array $user_tech_ids = []): array {
        $subject_name = trim($data['subject_name'] ?? '');
        $code = strtoupper(trim($data['code'] ?? ''));
        $code_for_storage = $code !== '' ? $code : null;
        $subject_type = strtolower(trim($data['subject_type'] ?? 'theory'));
        $credit_hours = trim((string)($data['credit_hours'] ?? ''));
        $weekly_periods = trim((string)($data['weekly_periods'] ?? ''));
        $teacher_id = !empty($data['teacher_id']) ? (int)$data['teacher_id'] : null;

        if ($subject_id <= 0 || $subject_name === '') return ['status' => 'error', 'message' => 'Subject name is required.'];
        if ($code !== '' && !preg_match('/^[A-Z0-9-]{1,20}$/', $code)) return ['status' => 'error', 'message' => 'Subject code may contain only letters, numbers, and hyphens.'];
        if (!in_array($subject_type, ['theory', 'practical', 'both'], true)) return ['status' => 'error', 'message' => 'Choose a valid subject type.'];
        if (($credit_hours !== '' && (!ctype_digit($credit_hours) || (int)$credit_hours < 1 || (int)$credit_hours > 20))
            || ($weekly_periods !== '' && (!ctype_digit($weekly_periods) || (int)$weekly_periods < 1 || (int)$weekly_periods > 30))) {
            return ['status' => 'error', 'message' => 'Credit hours or weekly periods are outside the allowed range.'];
        }
        $credit_hours = $credit_hours === '' ? null : (int)$credit_hours;
        $weekly_periods = $weekly_periods === '' ? null : (int)$weekly_periods;
        if ($teacher_id) {
            if (!$this->isTeacherPermittedForUser($teacher_id, $is_restricted_role, $user_tech_ids)) {
                return ['status' => 'error', 'message' => 'Choose an active teacher assigned to your program from this institution.'];
            }
        }

        $existing = $this->conn->prepare("SELECT class_name, section, technology_id FROM subjects WHERE id = ? AND institution_id = ?");
        $existing->bind_param("ii", $subject_id, $this->institution_id);
        $existing->execute();
        $scope = $existing->get_result()->fetch_assoc();
        $existing->close();
        if (!$scope) return ['status' => 'error', 'message' => 'Subject not found.'];

        if ($is_restricted_role) {
            if (empty($user_tech_ids)) {
                return ['status' => 'error', 'message' => 'Error: You are not authorized to update subjects.'];
            }
            $target_tech = (int)($scope['technology_id'] ?? 0);
            if ($target_tech === 0) {
                return ['status' => 'error', 'message' => 'Error: Only administrators can modify common subjects.'];
            }
            if (!in_array($target_tech, $user_tech_ids, true)) {
                return ['status' => 'error', 'message' => 'Error: You are not authorized to update subjects for this technology.'];
            }
        }

        $duplicate = $this->conn->prepare("SELECT id FROM subjects WHERE institution_id = ? AND class_name = ? AND subject_name = ? AND ((section = ?) OR (section IS NULL AND ? = '')) AND ((technology_id = ?) OR (technology_id IS NULL AND ? = 0)) AND id != ? LIMIT 1");
        $section = (string)($scope['section'] ?? '');
        $technology_id = (int)($scope['technology_id'] ?? 0);
        $duplicate->bind_param("issssiii", $this->institution_id, $scope['class_name'], $subject_name, $section, $section, $technology_id, $technology_id, $subject_id);
        $duplicate->execute();
        $is_duplicate = $duplicate->get_result()->num_rows > 0;
        $duplicate->close();
        if ($is_duplicate) return ['status' => 'error', 'message' => 'A subject with this name already exists in the same scope.'];

        if ($code !== '') {
            $code_check = $this->conn->prepare("SELECT id FROM subjects WHERE institution_id = ? AND code = ? AND id != ? LIMIT 1");
            $code_check->bind_param("isi", $this->institution_id, $code, $subject_id);
            $code_check->execute();
            $code_used = $code_check->get_result()->num_rows > 0;
            $code_check->close();
            if ($code_used) return ['status' => 'error', 'message' => "Subject code '$code' is already in use."];
        }

        $stmt = $this->conn->prepare("UPDATE subjects SET subject_name = ?, code = ?, subject_type = ?, credit_hours = ?, weekly_periods = ?, teacher_id = ? WHERE id = ? AND institution_id = ?");
        $stmt->bind_param("sssiiiii", $subject_name, $code_for_storage, $subject_type, $credit_hours, $weekly_periods, $teacher_id, $subject_id, $this->institution_id);
        $ok = $stmt->execute();
        $stmt->close();
        if (!$ok) return ['status' => 'error', 'message' => 'Unable to update the subject.'];

        if (function_exists('logAdminAction')) {
            logAdminAction($this->conn, $this->institution_id, $user_email, 'SUBJECT_UPDATE', "Updated subject: $subject_name (ID: $subject_id)" . ($code !== '' ? " [Code: $code]" : '') . ($teacher_id ? " [Teacher ID: $teacher_id]" : ' [Teacher: unassigned]'));
        }
        return ['status' => 'success', 'message' => 'Subject updated successfully.'];
    }

    /**
     * Safe Delete Subject (checks timetable foreign usage first).
     */
    public function deleteSubject(int $subject_id, string $user_email, bool $is_restricted_role = false, array $user_tech_ids = []): array {
        if ($subject_id <= 0) {
            return ['status' => 'error', 'message' => 'Invalid subject ID.'];
        }

        // Check ownership
        $chk = $this->conn->prepare("SELECT subject_name, class_name, section, technology_id FROM subjects WHERE id = ? AND institution_id = ?");
        $chk->bind_param("ii", $subject_id, $this->institution_id);
        $chk->execute();
        $s = $chk->get_result()->fetch_assoc();
        $chk->close();

        if (!$s) {
            return ['status' => 'error', 'message' => 'Subject not found.'];
        }

        if ($is_restricted_role) {
            if (empty($user_tech_ids)) {
                return ['status' => 'error', 'message' => 'Error: You are not authorized to delete subjects.'];
            }
            $target_tech = (int)($s['technology_id'] ?? 0);
            if ($target_tech === 0) {
                return ['status' => 'error', 'message' => 'Error: Only administrators can delete common subjects.'];
            }
            if (!in_array($target_tech, $user_tech_ids, true)) {
                return ['status' => 'error', 'message' => 'Error: You are not authorized to delete subjects for this technology.'];
            }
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
    public function forceDeleteSubject(int $subject_id, string $user_email, bool $is_restricted_role = false, array $user_tech_ids = []): array {
        if ($subject_id <= 0) {
            return ['status' => 'error', 'message' => 'Invalid subject ID.'];
        }

        // Verify ownership
        $own_chk = $this->conn->prepare("SELECT subject_name, class_name, section, technology_id FROM subjects WHERE id = ? AND institution_id = ?");
        $own_chk->bind_param("ii", $subject_id, $this->institution_id);
        $own_chk->execute();
        $s = $own_chk->get_result()->fetch_assoc();
        $own_chk->close();

        if (!$s) {
            return ['status' => 'error', 'message' => 'Subject not found.'];
        }

        if ($is_restricted_role) {
            if (empty($user_tech_ids)) {
                return ['status' => 'error', 'message' => 'Error: You are not authorized to delete subjects.'];
            }
            $target_tech = (int)($s['technology_id'] ?? 0);
            if ($target_tech === 0) {
                return ['status' => 'error', 'message' => 'Error: Only administrators can delete common subjects.'];
            }
            if (!in_array($target_tech, $user_tech_ids, true)) {
                return ['status' => 'error', 'message' => 'Error: You are not authorized to delete subjects for this technology.'];
            }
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
        $class_meta = [];
        $stmt_meta = $this->conn->prepare("
            SELECT class_name, academic_year_no, sequence_no
            FROM academic_classes
            WHERE institution_id = ? AND is_active = 1 AND class_name != '' AND class_name IS NOT NULL
        ");
        if ($stmt_meta) {
            $stmt_meta->bind_param("i", $this->institution_id);
            $stmt_meta->execute();
            $res_meta = $stmt_meta->get_result();
            while ($row = $res_meta->fetch_assoc()) {
                $name = trim((string)$row['class_name']);
                if ($name === '') {
                    continue;
                }
                $class_meta[$name] = [
                    'academic_year_no' => $row['academic_year_no'] !== null ? (int)$row['academic_year_no'] : null,
                    'sequence_no' => $row['sequence_no'] !== null ? (int)$row['sequence_no'] : null,
                ];
            }
            $stmt_meta->close();
        }

        // Fetch all distinct classes dynamically from active session data (Students & Timetables)
        $classes = [];
        $query = "
            SELECT class_name FROM academic_classes WHERE institution_id = ? AND is_active = 1 AND class_name != '' AND class_name IS NOT NULL
            UNION
            SELECT class_name FROM academic_class_sections WHERE institution_id = ? AND is_active = 1 AND class_name != '' AND class_name IS NOT NULL
            UNION
            SELECT class_name FROM students WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND class_name != '' AND class_name IS NOT NULL
            UNION
            SELECT class_name FROM timetables WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND class_name != '' AND class_name IS NOT NULL
        ";
        $stmt = $this->conn->prepare($query);
        $stmt->bind_param("iiiiiiii", $this->institution_id, $this->institution_id, $this->institution_id, $this->active_session_id, $this->active_session_id, $this->institution_id, $this->active_session_id, $this->active_session_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            if (!empty(trim($row['class_name']))) {
                $classes[] = trim($row['class_name']);
            }
        }
        $stmt->close();
        $classes = array_unique($classes);
        usort($classes, function ($a, $b) use ($class_meta) {
            $aYear = $class_meta[$a]['academic_year_no'] ?? 999;
            $bYear = $class_meta[$b]['academic_year_no'] ?? 999;
            if ($aYear !== $bYear) {
                return $aYear <=> $bYear;
            }
            $aSeq = $class_meta[$a]['sequence_no'] ?? 999;
            $bSeq = $class_meta[$b]['sequence_no'] ?? 999;
            if ($aSeq !== $bSeq) {
                return $aSeq <=> $bSeq;
            }
            return strnatcasecmp($a, $b);
        });
        $classes = array_values($classes);

        // Fetch all distinct sections dynamically
        $sections = [];
        $sec_query = "
            SELECT DISTINCT section FROM academic_class_sections WHERE institution_id = ? AND is_active = 1 AND section != '' AND section IS NOT NULL
            UNION
            SELECT DISTINCT section FROM students WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND section != '' AND section IS NOT NULL
            UNION
            SELECT DISTINCT section FROM timetables WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND section != '' AND section IS NOT NULL
        ";
        $stmt_sec = $this->conn->prepare($sec_query);
        $stmt_sec->bind_param("iiiiiii", $this->institution_id, $this->institution_id, $this->active_session_id, $this->active_session_id, $this->institution_id, $this->active_session_id, $this->active_session_id);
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
        $stmt_sub = $this->conn->prepare("SELECT COUNT(*) as cnt FROM subjects WHERE institution_id = ? AND COALESCE(is_archived, 0) = 0");
        if ($stmt_sub) {
            $stmt_sub->bind_param("i", $this->institution_id);
            $stmt_sub->execute();
            $total_subjects = (int)($stmt_sub->get_result()->fetch_assoc()['cnt'] ?? 0);
            $stmt_sub->close();
        }

        // Count students per class
        $class_student_counts = [];
        $stmt_csc = $this->conn->prepare("SELECT class_name, COUNT(*) as cnt FROM students WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND status = 'active' AND class_name != '' AND class_name IS NOT NULL GROUP BY class_name");
        if ($stmt_csc) {
            $stmt_csc->bind_param("iii", $this->institution_id, $this->active_session_id, $this->active_session_id);
            $stmt_csc->execute();
            $res_csc = $stmt_csc->get_result();
            while ($row = $res_csc->fetch_assoc()) {
                $class_student_counts[trim($row['class_name'])] = (int)$row['cnt'];
            }
            $stmt_csc->close();
        }

        // Count students per section
        $section_student_counts = [];
        $stmt_ssc = $this->conn->prepare("SELECT section, COUNT(*) as cnt FROM students WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND status = 'active' AND section != '' AND section IS NOT NULL GROUP BY section");
        if ($stmt_ssc) {
            $stmt_ssc->bind_param("iii", $this->institution_id, $this->active_session_id, $this->active_session_id);
            $stmt_ssc->execute();
            $res_ssc = $stmt_ssc->get_result();
            while ($row = $res_ssc->fetch_assoc()) {
                $section_student_counts[trim($row['section'])] = (int)$row['cnt'];
            }
            $stmt_ssc->close();
        }

        // Map sections to their classes so the UI can show the real class/section relationship.
        $class_sections = [];
        $stmt_cs = $this->conn->prepare("
            SELECT class_name, section, SUM(cnt) AS cnt
            FROM (
                SELECT class_name, section, COUNT(*) AS cnt
                FROM students
                WHERE institution_id = ?
                  AND (session_id = ? OR ? = -1)
                  AND status = 'active'
                  AND class_name != '' AND class_name IS NOT NULL
                  AND section != '' AND section IS NOT NULL
                GROUP BY class_name, section
                UNION ALL
                SELECT class_name, section, 0 AS cnt
                FROM academic_class_sections
                WHERE institution_id = ?
                  AND is_active = 1
                  AND class_name != '' AND class_name IS NOT NULL
                  AND section != '' AND section IS NOT NULL
                GROUP BY class_name, section
                UNION ALL
                SELECT class_name, section, 0 AS cnt
                FROM timetables
                WHERE institution_id = ?
                  AND (session_id = ? OR ? = -1)
                  AND class_name != '' AND class_name IS NOT NULL
                  AND section != '' AND section IS NOT NULL
                GROUP BY class_name, section
            ) class_section_pairs
            GROUP BY class_name, section
            ORDER BY class_name, section
        ");
        if ($stmt_cs) {
            $stmt_cs->bind_param("iiiiiii", $this->institution_id, $this->active_session_id, $this->active_session_id, $this->institution_id, $this->institution_id, $this->active_session_id, $this->active_session_id);
            $stmt_cs->execute();
            $res_cs = $stmt_cs->get_result();
            while ($row = $res_cs->fetch_assoc()) {
                $class_name = trim($row['class_name']);
                $section_name = trim($row['section']);
                if ($class_name === '' || $section_name === '') {
                    continue;
                }
                $class_sections[$class_name][] = [
                    'name' => $section_name,
                    'student_count' => (int)$row['cnt'],
                ];
            }
            $stmt_cs->close();
        }

        return [
            'classes'                => $classes,
            'sections'               => $sections,
            'class_student_counts'   => $class_student_counts,
            'section_student_counts' => $section_student_counts,
            'class_sections'         => $class_sections,
            'class_meta'             => $class_meta,
            'total_students'         => $total_students,
            'total_subjects'         => $total_subjects
        ];
    }

    /**
     * Create or reactivate a configured class/section pair.
     */
    public function createClassSection(string $class_name, string $section, ?int $academic_year_no = null): array {
        $class_name = substr(trim($class_name), 0, 50);
        $section = substr(trim($section), 0, 10);
        $academic_year_no = $academic_year_no !== null && $academic_year_no > 0 ? min($academic_year_no, 20) : null;

        if ($class_name === '' || $section === '') {
            return ['status' => 'error', 'message' => 'Class and section are required.'];
        }

        $this->conn->begin_transaction();

        $existingSectionStmt = $this->conn->prepare("
            SELECT 1 FROM (
                SELECT section
                FROM academic_class_sections
                WHERE institution_id = ? AND class_name = ? AND is_active = 1 AND section != ''
                UNION ALL
                SELECT section
                FROM students
                WHERE institution_id = ? AND class_name = ? AND status = 'active'
                  AND section != '' AND section IS NOT NULL
                UNION ALL
                SELECT section
                FROM timetables
                WHERE institution_id = ? AND class_name = ?
                  AND section != '' AND section IS NOT NULL
            ) existing_sections
            LIMIT 1
        ");
        if (!$existingSectionStmt) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Class setup could not be prepared.'];
        }
        $existingSectionStmt->bind_param(
            "isisis",
            $this->institution_id,
            $class_name,
            $this->institution_id,
            $class_name,
            $this->institution_id,
            $class_name
        );
        $existingSectionStmt->execute();
        $hasExistingSection = $existingSectionStmt->get_result()->num_rows > 0;
        $existingSectionStmt->close();

        $stmt = $this->conn->prepare("
            INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active)
            VALUES (?, ?, ?, ?, 1)
            ON DUPLICATE KEY UPDATE
                academic_year_no = COALESCE(VALUES(academic_year_no), academic_year_no),
                sequence_no = COALESCE(VALUES(sequence_no), sequence_no),
                is_active = 1,
                updated_at = CURRENT_TIMESTAMP
        ");
        if (!$stmt) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Class setup could not be prepared.'];
        }
        $stmt->bind_param("isii", $this->institution_id, $class_name, $academic_year_no, $academic_year_no);
        if (!$stmt->execute()) {
            $stmt->close();
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Class setup could not be saved.'];
        }
        $stmt->close();

        $stmt = $this->conn->prepare("
            INSERT INTO academic_class_sections (institution_id, class_name, section, is_active)
            VALUES (?, ?, ?, 1)
            ON DUPLICATE KEY UPDATE is_active = 1, updated_at = CURRENT_TIMESTAMP
        ");
        if (!$stmt) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Class setup could not be prepared.'];
        }

        $stmt->bind_param("iss", $this->institution_id, $class_name, $section);
        $ok = $stmt->execute();
        $stmt->close();

        if (!$ok) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Class setup could not be saved.'];
        }

        $assignedStudents = 0;
        if (!$hasExistingSection) {
            $assignStmt = $this->conn->prepare("
                UPDATE students
                SET section = ?
                WHERE institution_id = ? AND class_name = ? AND status = 'active'
                  AND (section IS NULL OR TRIM(section) = '')
            ");
            if (!$assignStmt) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Existing students could not be assigned to the first section.'];
            }
            $assignStmt->bind_param("sis", $section, $this->institution_id, $class_name);
            if (!$assignStmt->execute()) {
                $assignStmt->close();
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Existing students could not be assigned to the first section.'];
            }
            $assignedStudents = $assignStmt->affected_rows;
            $assignStmt->close();
        }

        $this->conn->commit();

        $message = "Class '$class_name' with section '$section' is ready for student enrollment.";
        if ($assignedStudents > 0) {
            $message .= " $assignedStudents existing student(s) were assigned to this first section.";
        }
        return ['status' => 'success', 'message' => $message, 'assigned_students' => $assignedStudents];
    }

    /**
     * Remove a configured class if it is not used by active students.
     */
    public function removeClassSetup(string $class_name): array {
        $class_name = trim($class_name);
        if ($class_name === '') {
            return ['status' => 'error', 'message' => 'Class name is required.'];
        }

        $usage = $this->countActiveStudentsForClass($class_name);
        if ($usage > 0) {
            return ['status' => 'error', 'message' => "Cannot remove '$class_name' because $usage active student(s) are assigned to it."];
        }

        $this->conn->begin_transaction();

        $stmt = $this->conn->prepare("UPDATE academic_classes SET is_active = 0 WHERE institution_id = ? AND class_name = ?");
        if (!$stmt) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Class removal could not be prepared.'];
        }

        $stmt->bind_param("is", $this->institution_id, $class_name);
        $ok = $stmt->execute();
        $affected = $stmt->affected_rows;
        $stmt->close();

        if (!$ok) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Class setup could not be removed.'];
        }
        if ($affected < 1) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'No removable class setup was found.'];
        }

        $stmt = $this->conn->prepare("UPDATE academic_class_sections SET is_active = 0 WHERE institution_id = ? AND class_name = ?");
        if (!$stmt) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Class sections could not be removed.'];
        }
        $stmt->bind_param("is", $this->institution_id, $class_name);
        $ok = $stmt->execute();
        $stmt->close();
        if (!$ok) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Class sections could not be removed.'];
        }

        $this->conn->commit();

        return ['status' => 'success', 'message' => "Class '$class_name' was removed from setup dropdowns."];
    }

    /**
     * Remove a configured section from a class if it is not used by active students.
     */
    public function removeClassSectionSetup(string $class_name, string $section): array {
        $class_name = trim($class_name);
        $section = trim($section);
        if ($class_name === '' || $section === '') {
            return ['status' => 'error', 'message' => 'Class and section are required.'];
        }

        $usage = $this->countActiveStudentsForClassSection($class_name, $section);
        if ($usage > 0) {
            return ['status' => 'error', 'message' => "Cannot remove section '$section' because $usage active student(s) are assigned to it."];
        }

        $stmt = $this->conn->prepare("UPDATE academic_class_sections SET is_active = 0 WHERE institution_id = ? AND class_name = ? AND section = ?");
        if (!$stmt) {
            return ['status' => 'error', 'message' => 'Section removal could not be prepared.'];
        }

        $stmt->bind_param("iss", $this->institution_id, $class_name, $section);
        $ok = $stmt->execute();
        $affected = $stmt->affected_rows;
        $stmt->close();

        if (!$ok) {
            return ['status' => 'error', 'message' => 'Section setup could not be removed.'];
        }
        if ($affected < 1) {
            return ['status' => 'error', 'message' => 'No removable section setup was found.'];
        }

        return ['status' => 'success', 'message' => "Section '$section' was removed from '$class_name' setup dropdowns."];
    }

    private function countActiveStudentsForClass(string $class_name): int {
        $stmt = $this->conn->prepare("SELECT COUNT(*) AS cnt FROM students WHERE institution_id = ? AND status = 'active' AND class_name = ?");
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param("is", $this->institution_id, $class_name);
        $stmt->execute();
        $count = (int)($stmt->get_result()->fetch_assoc()['cnt'] ?? 0);
        $stmt->close();
        return $count;
    }

    private function countActiveStudentsForClassSection(string $class_name, string $section): int {
        $stmt = $this->conn->prepare("SELECT COUNT(*) AS cnt FROM students WHERE institution_id = ? AND status = 'active' AND class_name = ? AND section = ?");
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param("iss", $this->institution_id, $class_name, $section);
        $stmt->execute();
        $count = (int)($stmt->get_result()->fetch_assoc()['cnt'] ?? 0);
        $stmt->close();
        return $count;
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
            $this->executeClassRenameStatement(
                "INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active)
                 SELECT ?, ?, ac.academic_year_no, ac.sequence_no, 1
                 FROM (SELECT 1) seed
                 LEFT JOIN academic_classes ac ON ac.institution_id = ? AND ac.class_name = ?
                 ON DUPLICATE KEY UPDATE
                    academic_year_no = VALUES(academic_year_no),
                    sequence_no = VALUES(sequence_no),
                    is_active = 1,
                    updated_at = CURRENT_TIMESTAMP",
                'isis',
                [$this->institution_id, $new_name, $this->institution_id, $old_name]
            );

            $this->executeClassRenameStatement(
                "INSERT INTO academic_class_sections (institution_id, class_name, section, is_active)
                 SELECT institution_id, ?, section, MAX(is_active)
                 FROM academic_class_sections
                 WHERE institution_id = ? AND class_name = ? AND section != '' AND section IS NOT NULL
                 GROUP BY institution_id, section
                 ON DUPLICATE KEY UPDATE is_active = GREATEST(is_active, VALUES(is_active)), updated_at = CURRENT_TIMESTAMP",
                'sis',
                [$new_name, $this->institution_id, $old_name]
            );

            $tables = ['students', 'subjects', 'timetables', 'attendance', 'attendance_sessions', 'fee_structures', 'homework', 'quizzes'];
            foreach ($tables as $table) {
                $stmt = $this->conn->prepare("UPDATE `$table` SET class_name = ? WHERE class_name = ? AND institution_id = ?");
                if ($stmt) {
                    $stmt->bind_param("ssi", $new_name, $old_name, $this->institution_id);
                    if (!$stmt->execute()) {
                        throw new Exception("Failed to rename class in {$table}: " . $stmt->error);
                    }
                    $stmt->close();
                }
            }

            $this->executeClassRenameStatement(
                "UPDATE academic_class_sections
                 SET is_active = 0, updated_at = CURRENT_TIMESTAMP
                 WHERE institution_id = ? AND class_name = ?",
                'is',
                [$this->institution_id, $old_name]
            );

            $this->executeClassRenameStatement(
                "UPDATE academic_classes
                 SET is_active = 0, updated_at = CURRENT_TIMESTAMP
                 WHERE institution_id = ? AND class_name = ?",
                'is',
                [$this->institution_id, $old_name]
            );

            // Specific for promotion history
            $stmt_p1 = $this->conn->prepare("UPDATE student_promotion_history SET from_class = ? WHERE from_class = ? AND institution_id = ?");
            if ($stmt_p1) {
                $stmt_p1->bind_param("ssi", $new_name, $old_name, $this->institution_id);
                if (!$stmt_p1->execute()) {
                    throw new Exception('Failed to rename class in promotion history: ' . $stmt_p1->error);
                }
                $stmt_p1->close();
            }

            $stmt_p2 = $this->conn->prepare("UPDATE student_promotion_history SET to_class = ? WHERE to_class = ? AND institution_id = ?");
            if ($stmt_p2) {
                $stmt_p2->bind_param("ssi", $new_name, $old_name, $this->institution_id);
                if (!$stmt_p2->execute()) {
                    throw new Exception('Failed to rename class in promotion history: ' . $stmt_p2->error);
                }
                $stmt_p2->close();
            }

            // Specific for announcements target class
            $stmt_a = $this->conn->prepare("UPDATE announcements SET target_class = ? WHERE target_class = ? AND institution_id = ?");
            if ($stmt_a) {
                $stmt_a->bind_param("ssi", $new_name, $old_name, $this->institution_id);
                if (!$stmt_a->execute()) {
                    throw new Exception('Failed to rename class in announcements: ' . $stmt_a->error);
                }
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

    private function executeClassRenameStatement(string $sql, string $types, array $params): void {
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            throw new Exception('Failed to prepare class rename statement: ' . $this->conn->error);
        }
        $stmt->bind_param($types, ...$params);
        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new Exception('Failed to execute class rename statement: ' . $error);
        }
        $stmt->close();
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
            $tables = ['academic_class_sections', 'students', 'subjects', 'timetables', 'attendance', 'attendance_sessions', 'homework', 'quizzes'];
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

    /**
     * Prepare all structured datasets, metadata, and logo data for printable timetable sheet.
     */
    public function getPrintTimetableData(array $post_data, array $institution, ?int $user_id = null, string $user_role = ''): array {
        $logo_type = (string)($post_data['logo_type'] ?? 'small');

        // Resolve session name authoritatively from active academic session / institution metadata
        $session_name = '';
        if ($this->active_session_id === -1) {
            $session_name = 'All Time';
        } elseif (!empty($institution['active_session'])) {
            $session_name = (string)$institution['active_session'];
        } elseif (!empty($institution['active_session_name'])) {
            $session_name = (string)$institution['active_session_name'];
        } elseif ($this->active_session_id > 0) {
            $s_stmt = $this->conn->prepare("SELECT COALESCE(NULLIF(session_name, ''), name) as sname FROM academic_sessions WHERE id = ? AND institution_id = ?");
            if ($s_stmt) {
                $s_stmt->bind_param("ii", $this->active_session_id, $this->institution_id);
                $s_stmt->execute();
                $s_row = $s_stmt->get_result()->fetch_assoc();
                if ($s_row && !empty($s_row['sname'])) {
                    $session_name = (string)$s_row['sname'];
                }
                $s_stmt->close();
            }
        }

        if (empty($session_name)) {
            $session_name = ($this->active_session_id === -1) ? 'All Time' : 'Active Academic Session';
        }

        $build_empty = static function(string $mode, string $sname, string $ltype, array $classes = [], array $teachers = [], array $techs = []): array {
            return [
                'view_mode'           => $mode,
                'selected_class'      => '',
                'selected_section'    => '',
                'selected_teacher'    => 0,
                'selected_technology' => 0,
                'logo_type'           => $ltype,
                'session_name'        => $sname,
                'all_classes'         => $classes,
                'all_teachers'        => $teachers,
                'all_technologies'    => $techs,
                'tech_name'           => '',
                'teacher_name'        => '',
                'slots_by_day'        => [],
                'display_days'        => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
                'doc_title'           => 'TIMETABLE',
                'target_label'        => '',
                'target_value'        => '',
                'sub_details'         => '',
                'logo_src'            => ''
            ];
        };

        // Fail-closed if user identity or role is missing
        if ($user_id === null || $user_id <= 0 || trim($user_role) === '') {
            return $build_empty('class', $session_name, $logo_type);
        }

        // Whitelist view mode strictly to 'class' or 'teacher'
        $raw_view = trim($post_data['view'] ?? 'class');
        if ($raw_view !== 'class' && $raw_view !== 'teacher') {
            return $build_empty('class', $session_name, $logo_type);
        }
        $view_mode = $raw_view;

        $is_restricted_role = in_array(strtolower($user_role), ['teacher', 'staff', 'hod', 'coordinator'], true);
        $user_tech_ids = $this->getUserTechnologyIds($user_id);

        if ($is_restricted_role && empty($user_tech_ids)) {
            return $build_empty($view_mode, $session_name, $logo_type);
        }

        $filterOptions = $this->getFilterOptions($user_id, $user_role);
        $all_classes = $filterOptions['classes'];
        $all_technologies = $filterOptions['technologies'];
        $all_teachers = $filterOptions['staff'];

        $selected_class      = trim($post_data['class'] ?? '');
        $selected_section    = trim($post_data['section'] ?? '');
        $selected_teacher    = (int)($post_data['teacher'] ?? 0);
        $selected_technology = (int)($post_data['technology'] ?? 0);

        // Validate Technology scope
        if ($selected_technology > 0) {
            if ($is_restricted_role && !in_array($selected_technology, $user_tech_ids, true)) {
                return $build_empty($view_mode, $session_name, $logo_type, $all_classes, $all_teachers, $all_technologies);
            }
        }

        // Validate view-specific selections
        if ($view_mode === 'class') {
            if (empty($selected_class) && !empty($all_classes)) {
                $selected_class = $all_classes[0];
            }
            if (!empty($selected_class) && $is_restricted_role && !in_array($selected_class, $all_classes, true)) {
                return $build_empty($view_mode, $session_name, $logo_type, $all_classes, $all_teachers, $all_technologies);
            }
        } elseif ($view_mode === 'teacher') {
            if ($selected_teacher <= 0 && !empty($all_teachers)) {
                $selected_teacher = (int)$all_teachers[0]['id'];
            }
            if ($selected_teacher <= 0 || !$this->isTeacherPermittedForUser($selected_teacher, $is_restricted_role, $user_tech_ids)) {
                return $build_empty($view_mode, $session_name, $logo_type, $all_classes, $all_teachers, $all_technologies);
            }
        }

        $tech_name = '';
        if ($selected_technology > 0) {
            foreach ($all_technologies as $tech) {
                if ((int)$tech['id'] === $selected_technology) {
                    $tech_name = $tech['tech_name'] . (!empty($tech['dept_name']) ? ' (' . $tech['dept_name'] . ')' : '');
                    break;
                }
            }
        }

        $teacher_name = '';
        if ($selected_teacher > 0) {
            foreach ($all_teachers as $tch) {
                if ((int)$tch['id'] === $selected_teacher) {
                    $teacher_name = $tch['name'];
                    break;
                }
            }
        }

        $raw_slots = [];
        $sql = "SELECT t.*,
                       s.subject_name, s.code as subject_code,
                       u.name as teacher_name,
                       tech.name as technology_name
                FROM timetables t
                LEFT JOIN subjects s ON t.subject_id = s.id AND s.institution_id = t.institution_id
                LEFT JOIN users u ON t.staff_id = u.id AND u.institution_id = t.institution_id
                LEFT JOIN technologies tech ON t.technology_id = tech.id
                    AND EXISTS (SELECT 1 FROM departments d WHERE d.id = tech.dept_id AND d.institution_id = t.institution_id)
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
                $sql .= " AND (t.technology_id = ? OR t.technology_id = 0 OR t.technology_id IS NULL)";
                $sql .= " AND (s.technology_id = ? OR s.technology_id = 0 OR s.technology_id IS NULL OR t.subject_id IS NULL OR t.subject_id = 0)";
                $params[] = $selected_technology;
                $params[] = $selected_technology;
                $types .= "ii";
            } elseif ($is_restricted_role && !empty($user_tech_ids)) {
                $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
                $sql .= " AND (t.technology_id IN ($tech_ph) OR t.technology_id = 0 OR t.technology_id IS NULL)";
                $sql .= " AND (s.technology_id IN ($tech_ph) OR s.technology_id = 0 OR s.technology_id IS NULL OR t.subject_id IS NULL OR t.subject_id = 0)";
                foreach ($user_tech_ids as $tid) { $params[] = $tid; $types .= "i"; }
                foreach ($user_tech_ids as $tid) { $params[] = $tid; $types .= "i"; }
            }
        } elseif ($view_mode === 'teacher') {
            if ($selected_teacher > 0) {
                $sql .= " AND t.staff_id = ?";
                $params[] = $selected_teacher;
                $types .= "i";
            }
            if ($selected_technology > 0) {
                $sql .= " AND (t.technology_id = ? OR t.technology_id = 0 OR t.technology_id IS NULL)";
                $sql .= " AND (s.technology_id = ? OR s.technology_id = 0 OR s.technology_id IS NULL OR t.subject_id IS NULL OR t.subject_id = 0)";
                $params[] = $selected_technology;
                $params[] = $selected_technology;
                $types .= "ii";
            } elseif ($is_restricted_role && !empty($user_tech_ids)) {
                $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
                $sql .= " AND (t.technology_id IN ($tech_ph) OR t.technology_id = 0 OR t.technology_id IS NULL)";
                $sql .= " AND (s.technology_id IN ($tech_ph) OR s.technology_id = 0 OR s.technology_id IS NULL OR t.subject_id IS NULL OR t.subject_id = 0)";
                foreach ($user_tech_ids as $tid) { $params[] = $tid; $types .= "i"; }
                foreach ($user_tech_ids as $tid) { $params[] = $tid; $types .= "i"; }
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

        if ($view_mode === 'teacher') {
            $doc_title = "FACULTY TIMETABLE";
            $target_label = "Teacher / Instructor";
            $target_value = !empty($teacher_name) ? $teacher_name : "All Teachers";
            $sub_details = "Academic Session: " . htmlspecialchars($session_name);
        } else {
            $doc_title = "CLASS TIMETABLE";
            $target_label = "Class & Section";
            $sec_str = ($selected_section !== '') ? "Section " . $selected_section : "All Sections / Common";
            $target_value = $selected_class . " (" . $sec_str . ")";
            $sub_details = (!empty($tech_name) ? "Technology: " . $tech_name . " | " : "") . "Academic Session: " . $session_name;
        }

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
        $academic_sessions  = $this->getAcademicSessions();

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
            $sections = $this->getSectionsForClass($selected_class, $is_restricted_role, $user_tech_ids, $selected_technology);
            if (!empty($sections) && !in_array($selected_section, $sections, true)) {
                $selected_section = $sections[0];
            }
        }

        $entries = [];
        $avail_entries = [];
        $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        $today_day = date('l');

        if ($view_mode === 'availability') {
            $avail_entries = $this->getAvailabilityHeatmap($availability_day, $staff, $is_restricted_role, $user_tech_ids);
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
            'academic_sessions'   => $academic_sessions,
            'active_session_id'   => $this->active_session_id,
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
                LEFT JOIN subjects s ON t.subject_id = s.id AND s.institution_id = t.institution_id
                LEFT JOIN users u ON t.staff_id = u.id AND u.institution_id = t.institution_id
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
