<?php
require_once __DIR__ . '/AcademicShiftService.php';
/**
 * TimetableService - Encapsulates all scheduling, period management,
 * teacher/room conflict detection, timetable copying, and grid assembly.
 * Part of ScholarAIMS ERP Architectural Modularization.
 */

if (!defined('SCHOLARAIMS_ROOT')) {
    define('SCHOLARAIMS_ROOT', dirname(__DIR__));
}

require_once __DIR__ . '/AcademicClassService.php';
require_once __DIR__ . '/app_context.php';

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
        $has_positive_scope = false;
        foreach ($technology_ids as $technology_id) {
            if ($technology_id <= 0) continue;
            $has_positive_scope = true;
            if (!in_array($technology_id, $user_tech_ids, true)) return false;
        }
        return $has_positive_scope;
    }

    private function institutionHasTechnologies(): bool {
        $stmt = $this->conn->prepare("SELECT 1 FROM technologies t JOIN departments d ON d.id = t.dept_id AND t.archived_at IS NULL AND d.archived_at IS NULL WHERE d.institution_id = ? LIMIT 1");
        $stmt->bind_param('i', $this->institution_id);
        $stmt->execute();
        $has_technologies = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $has_technologies;
    }

    private function timetableScopeExists(string $class_name, ?string $section, ?int $technology_id): bool {
        $section = $section !== null ? trim($section) : null;
        if ($section !== null) {
            $configured = $this->conn->prepare("SELECT 1 FROM academic_class_sections WHERE institution_id = ? AND class_name = ? AND section = ? AND is_active = 1 LIMIT 1");
            $configured->bind_param('iss', $this->institution_id, $class_name, $section);
            $configured->execute();
            $exists = $configured->get_result()->num_rows === 1;
            $configured->close();
            if (!$exists) return false;
        }
        $sectionSql = $section !== null ? ' AND section = ?' : '';
        $subjectSectionSql = $section !== null ? " AND (COALESCE(section, '') = '' OR section = ?)" : '';

        if ($technology_id !== null && $technology_id > 0) {
            $sql = "
                SELECT 1 FROM student_admissions
                WHERE institution_id = ? AND academic_session_id = ? AND status = 'active'
                  AND technology_id = ? AND class_name = ?{$sectionSql}
                UNION ALL
                SELECT 1 FROM subjects
                WHERE institution_id = ? AND COALESCE(is_archived, 0) = 0
                  AND technology_id = ? AND class_name = ?{$subjectSectionSql}
                UNION ALL
                SELECT 1 FROM students s
                WHERE s.institution_id = ? AND s.session_id = ? AND s.status = 'active'
                  AND s.technology_id = ? AND s.class_name = ?{$sectionSql}
                  AND NOT EXISTS (
                      SELECT 1 FROM student_admissions sa
                      WHERE sa.institution_id = s.institution_id
                        AND sa.student_id = s.id
                        AND sa.academic_session_id = ?
                  )
                UNION ALL
                SELECT 1 FROM academic_class_sections
                WHERE institution_id = ? AND is_active = 1 AND class_name = ?{$sectionSql}
                LIMIT 1
            ";
            $params = [$this->institution_id, $this->active_session_id, $technology_id, $class_name];
            $types = 'iiis';
            if ($section !== null) {
                $params[] = $section;
                $types .= 's';
            }
            array_push($params, $this->institution_id, $technology_id, $class_name);
            $types .= 'iis';
            if ($section !== null) {
                $params[] = $section;
                $types .= 's';
            }
            array_push($params, $this->institution_id, $this->active_session_id, $technology_id, $class_name);
            $types .= 'iiis';
            if ($section !== null) {
                $params[] = $section;
                $types .= 's';
            }
            $params[] = $this->active_session_id;
            $types .= 'i';
            array_push($params, $this->institution_id, $class_name);
            $types .= 'is';
            if ($section !== null) {
                $params[] = $section;
                $types .= 's';
            }
        } else {
            $sql = "
                SELECT 1 FROM students
                WHERE institution_id = ? AND session_id = ? AND status = 'active' AND class_name = ?{$sectionSql}
                UNION ALL
                SELECT 1 FROM subjects
                WHERE institution_id = ? AND COALESCE(is_archived, 0) = 0 AND class_name = ?{$subjectSectionSql}
                UNION ALL
                SELECT 1 FROM academic_class_sections
                WHERE institution_id = ? AND is_active = 1 AND class_name = ?{$sectionSql}
                LIMIT 1
            ";
            $params = [$this->institution_id, $this->active_session_id, $class_name];
            $types = 'iis';
            if ($section !== null) {
                $params[] = $section;
                $types .= 's';
            }
            array_push($params, $this->institution_id, $class_name);
            $types .= 'is';
            if ($section !== null) {
                $params[] = $section;
                $types .= 's';
            }
            array_push($params, $this->institution_id, $class_name);
            $types .= 'is';
            if ($section !== null) {
                $params[] = $section;
                $types .= 's';
            }
        }

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return false;
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $exists;
    }

    private function isValidTimeRange(string $start, string $end): bool {
        $toSeconds = static function(string $time): ?int {
            if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $time)) {
                return null;
            }
            $parts = array_map('intval', explode(':', $time));
            return ($parts[0] * 3600) + ($parts[1] * 60) + ($parts[2] ?? 0);
        };

        $startSeconds = $toSeconds($start);
        $endSeconds = $toSeconds($end);
        return $startSeconds !== null && $endSeconds !== null && $endSeconds > $startSeconds;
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

    public function isTeacherPermittedForUser(int $teacher_id, bool $is_restricted_role = false, array $user_tech_ids = [], int $technology_id = 0): bool {
        if ($teacher_id <= 0) return false;
        if (!$is_restricted_role) {
            $sql = "SELECT 1 FROM users u WHERE u.id = ? AND u.institution_id = ? AND u.blocked = 0 AND u.role IN ('teacher', 'staff', 'hod', 'coordinator')";
            if ($technology_id > 0) {
                $sql .= " AND EXISTS (SELECT 1 FROM user_technologies ut WHERE ut.user_id = u.id AND ut.technology_id = ?)";
            }
            $sql .= " LIMIT 1";
            $stmt = $this->conn->prepare($sql);
            if ($technology_id > 0) {
                $stmt->bind_param("iii", $teacher_id, $this->institution_id, $technology_id);
            } else {
                $stmt->bind_param("ii", $teacher_id, $this->institution_id);
            }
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
              " . ($technology_id > 0 ? "AND ut.technology_id = ?" : "") . "
            LIMIT 1
        ");
        $params = [$teacher_id, $this->institution_id, ...$user_tech_ids];
        $types = "ii" . str_repeat("i", count($user_tech_ids));
        if ($technology_id > 0) {
            $params[] = $technology_id;
            $types .= 'i';
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $ok = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $ok;
    }

    public function getSubjectTeachers(bool $is_restricted_role = false, array $user_tech_ids = [], int $technology_id = 0): array {
        if ($is_restricted_role) {
            if (empty($user_tech_ids)) {
                return [];
            }
            $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
            $sql = "
                SELECT u.id, u.name, u.email, GROUP_CONCAT(DISTINCT ut.technology_id) AS programs
                FROM users u
                JOIN user_technologies ut ON u.id = ut.user_id
                JOIN technologies t ON ut.technology_id = t.id
                JOIN departments d ON t.dept_id = d.id AND d.institution_id = u.institution_id
                WHERE u.institution_id = ?
                  AND u.blocked = 0
                  AND u.role IN ('teacher', 'staff', 'hod', 'coordinator')
                  AND ut.technology_id IN ($tech_ph)
            ";
            if ($technology_id > 0) {
                $sql .= " AND ut.technology_id = ?";
            }
            $sql .= " GROUP BY u.id, u.name, u.email ORDER BY u.name ASC";
            $stmt = $this->conn->prepare($sql);
            $params = [$this->institution_id, ...$user_tech_ids];
            $types = "i" . str_repeat("i", count($user_tech_ids));
            if ($technology_id > 0) {
                $params[] = $technology_id;
                $types .= 'i';
            }
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $teachers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            return $teachers;
        }

        if ($technology_id > 0) {
            $stmt = $this->conn->prepare("SELECT DISTINCT u.id, u.name, u.email FROM users u JOIN user_technologies ut ON ut.user_id = u.id WHERE u.institution_id = ? AND u.blocked = 0 AND u.role IN ('teacher', 'staff', 'hod', 'coordinator') AND ut.technology_id = ? ORDER BY u.name ASC");
            $stmt->bind_param('ii', $this->institution_id, $technology_id);
        } else {
            $stmt = $this->conn->prepare("SELECT u.id, u.name, u.email, GROUP_CONCAT(DISTINCT t.id) AS programs
                FROM users u LEFT JOIN user_technologies ut ON u.id=ut.user_id
                LEFT JOIN technologies t ON t.id=ut.technology_id AND EXISTS
                    (SELECT 1 FROM departments d WHERE d.id=t.dept_id AND d.institution_id=u.institution_id)
                WHERE u.institution_id=? AND u.blocked=0 AND u.role IN ('teacher','staff','hod','coordinator')
                GROUP BY u.id,u.name,u.email ORDER BY u.name");
            $stmt->bind_param('i', $this->institution_id);
        }
        $stmt->execute();
        $teachers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $teachers;
    }

    /**
     * Get filter options (classes, technologies, subjects, staff list).
     */
    public function getFilterOptions(?int $user_id = null, string $user_role = ''): array {
        $is_restricted_role = !hasInstitutionWideAcademicScopeForRole($user_role);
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
        $classes_sql = "SELECT class_name
                        FROM academic_classes
                        WHERE institution_id = ? AND is_active = 1
                          AND class_name != '' AND class_name IS NOT NULL
                        ORDER BY COALESCE(academic_year_no, 255), COALESCE(sequence_no, 65535), class_name";
        $params = [$this->institution_id];
        $types = "i";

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

        // Legacy installations may have scheduling data but no active class master yet.
        if (empty($classes)) {
            if ($is_restricted_role) {
                $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
                $legacy_sql = "SELECT class_name FROM academic_class_sections
                               WHERE institution_id = ? AND is_active = 1 AND class_name != ''
                               UNION
                               SELECT class_name FROM students
                               WHERE institution_id = ? AND status = 'active' AND class_name != ''
                                  AND technology_id IN ($tech_ph)
                               UNION
                               SELECT class_name FROM subjects
                               WHERE institution_id = ? AND COALESCE(is_archived, 0) = 0 AND class_name != ''
                                  AND technology_id IN ($tech_ph)";
                $params = [$this->institution_id, $this->institution_id, ...$user_tech_ids, $this->institution_id, ...$user_tech_ids];
                $types = 'ii' . str_repeat('i', count($user_tech_ids)) . 'i' . str_repeat('i', count($user_tech_ids));
            } else {
                $legacy_sql = "SELECT class_name FROM academic_class_sections
                               WHERE institution_id = ? AND is_active = 1 AND class_name != ''
                               UNION
                               SELECT class_name FROM students
                               WHERE institution_id = ? AND status = 'active' AND class_name != ''
                               UNION
                               SELECT class_name FROM subjects
                               WHERE institution_id = ? AND COALESCE(is_archived, 0) = 0 AND class_name != ''";
                $params = [$this->institution_id, $this->institution_id, $this->institution_id];
                $types = 'iii';
            }

            if ($c_stmt = $this->conn->prepare($legacy_sql)) {
                $c_stmt->bind_param($types, ...$params);
                $c_stmt->execute();
                foreach ($c_stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
                    $class_name = trim((string)($row['class_name'] ?? ''));
                    if ($class_name !== '') $classes[] = $class_name;
                }
                $c_stmt->close();
            }
        }
        natsort($classes);
        $classes = array_values($classes);

        $technologies = [];
        if ($is_restricted_role) {
            $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
            $tech_query = "SELECT t.id, t.name as tech_name, d.name as dept_name
                           FROM technologies t
                           JOIN departments d ON t.dept_id = d.id AND t.archived_at IS NULL AND d.archived_at IS NULL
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
                           JOIN departments d ON t.dept_id = d.id AND t.archived_at IS NULL AND d.archived_at IS NULL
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
            $subject_sql .= " AND technology_id IN ($tech_ph)";
            array_push($subject_params, ...$user_tech_ids);
            $subject_types .= str_repeat('i', count($user_tech_ids));
        }
        $sub_stmt = $this->conn->prepare($subject_sql . " ORDER BY class_name, subject_name, id");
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
     * Get the active sections explicitly configured for a class.
     */
    public function getSectionsForClass(string $class_name, bool $is_restricted_role = false, array $user_tech_ids = [], int $selected_technology = 0, ?int $session_id = null): array {
        if (empty($class_name)) return [];
        if ($selected_technology <= 0 && $this->institutionHasTechnologies()) return [];
        if (!$this->hasProgramScope($is_restricted_role, $user_tech_ids, $selected_technology)) return [];

        $session_id = $session_id ?? $this->active_session_id;
        if ($session_id <= 0 || !$this->getAcademicSession($session_id)) return [];

        return $this->subjectSections($class_name);
    }

    public function subjectSections(string $class_name): array {
        $configured_stmt = $this->conn->prepare("SELECT section FROM academic_class_sections WHERE institution_id = ? AND class_name = ? AND is_active = 1 AND section != '' ORDER BY section");
        $configured_stmt->bind_param('is', $this->institution_id, $class_name);
        $configured_stmt->execute();
        $configured_res = $configured_stmt->get_result();
        $secs = array_column($configured_res->fetch_all(MYSQLI_ASSOC), 'section');
        $configured_stmt->close();
        natsort($secs);
        return array_values($secs);
    }

    private function getClassesForTechnology(int $technology_id, array $fallback_classes): array {
        if ($technology_id <= 0 || $this->active_session_id <= 0) {
            return $fallback_classes;
        }

        $stmt = $this->conn->prepare("
            SELECT DISTINCT class_name FROM (
                SELECT sa.class_name
                FROM student_admissions sa
                WHERE sa.institution_id = ? AND sa.academic_session_id = ?
                  AND sa.status = 'active' AND sa.technology_id = ? AND sa.class_name != ''
                UNION
                SELECT s.class_name
                FROM students s
                WHERE s.institution_id = ? AND s.session_id = ? AND s.status = 'active'
                  AND s.technology_id = ? AND s.class_name != ''
                  AND NOT EXISTS (
                      SELECT 1 FROM student_admissions sa
                      WHERE sa.institution_id = s.institution_id
                        AND sa.student_id = s.id
                        AND sa.academic_session_id = ?
                  )
                UNION
                SELECT subject.class_name
                FROM subjects subject
                WHERE subject.institution_id = ? AND subject.technology_id = ?
                  AND COALESCE(subject.is_archived, 0) = 0 AND subject.class_name != ''
            ) scoped_classes
            ORDER BY class_name
        ");
        if (!$stmt) return [];
        $stmt->bind_param(
            'iiiiiiiii',
            $this->institution_id,
            $this->active_session_id,
            $technology_id,
            $this->institution_id,
            $this->active_session_id,
            $technology_id,
            $this->active_session_id,
            $this->institution_id,
            $technology_id
        );
        $stmt->execute();
        $classes = array_values(array_unique(array_merge(
            $fallback_classes,
            array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'class_name')
        )));
        $stmt->close();
        natsort($classes);
        return array_values($classes);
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
        if ($this->active_session_id <= 0) return $entries;
        if (empty($class_name)) return $entries;
        if ($selected_technology <= 0 && $this->institutionHasTechnologies()) return $entries;
        if (!$this->hasProgramScope($is_restricted_role, $user_tech_ids, $selected_technology)) return $entries;

        $sql = "SELECT t.*, s.subject_name, u.name as teacher_name
                FROM timetables t
                LEFT JOIN subjects s ON t.subject_id = s.id AND s.institution_id = t.institution_id
                LEFT JOIN users u ON t.staff_id = u.id AND u.institution_id = t.institution_id
                WHERE t.institution_id = ? AND (t.session_id = ? OR ? = -1) AND t.class_name = ?";

        $params = [$this->institution_id, $this->active_session_id, $this->active_session_id, $class_name];
        $types = "iiis";

        $sql .= " AND COALESCE(t.section, '') = ?";
        $params[] = $section;
        $types .= "s";

        if ($selected_technology > 0) {
            $sql .= " AND t.technology_id = ?";
            $sql .= " AND (s.technology_id = ? OR t.subject_id IS NULL OR t.subject_id = 0)";
            $params[] = $selected_technology;
            $params[] = $selected_technology;
            $types .= "ii";
        } elseif ($is_restricted_role && !empty($user_tech_ids)) {
            $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
            $sql .= " AND t.technology_id IN ($tech_ph)";
            $sql .= " AND (s.technology_id IN ($tech_ph) OR t.subject_id IS NULL OR t.subject_id = 0)";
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
        if ($this->active_session_id <= 0) return $entries;
        if ($teacher_id <= 0) return $entries;
        if ($selected_technology <= 0 && $this->institutionHasTechnologies()) return $entries;
        if (!$this->hasProgramScope($is_restricted_role, $user_tech_ids, $selected_technology)) return $entries;
        if ($is_restricted_role && !$this->isTeacherPermittedForUser($teacher_id, true, $user_tech_ids)) return $entries;

        $sql = "SELECT t.*, s.subject_name, u.name as teacher_name
                FROM timetables t
                LEFT JOIN subjects s ON t.subject_id = s.id AND s.institution_id = t.institution_id
                LEFT JOIN users u ON t.staff_id = u.id AND u.institution_id = t.institution_id
                WHERE t.institution_id = ? AND (t.session_id = ? OR ? = -1) AND t.staff_id = ?";

        $params = [$this->institution_id, $this->active_session_id, $this->active_session_id, $teacher_id];
        $types = "iiii";

        if ($selected_technology > 0) {
            $sql .= " AND t.technology_id = ?";
            $sql .= " AND (s.technology_id = ? OR t.subject_id IS NULL OR t.subject_id = 0)";
            $params[] = $selected_technology;
            $params[] = $selected_technology;
            $types .= "ii";
        } elseif ($is_restricted_role && !empty($user_tech_ids)) {
            $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
            $sql .= " AND t.technology_id IN ($tech_ph)";
            $sql .= " AND (s.technology_id IN ($tech_ph) OR t.subject_id IS NULL OR t.subject_id = 0)";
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
    public function getAvailabilityHeatmap(string $day, array $staff_list = [], bool $is_restricted_role = false, array $user_tech_ids = [], int $selected_technology = 0): array {
        $avail_entries = [];
        if ($this->active_session_id <= 0) return $avail_entries;
        if ($selected_technology <= 0 && $this->institutionHasTechnologies()) return $avail_entries;
        if ($is_restricted_role && empty($user_tech_ids)) {
            return $avail_entries;
        }

        // Include other commitments only for the teachers visible in this grid.
        $staffIds = array_values(array_unique(array_map('intval', array_column($staff_list, 'id'))));
        if (!$staffIds || !$this->hasProgramScope($is_restricted_role, $user_tech_ids, $selected_technology)) return [];
        $placeholders = implode(',', array_fill(0, count($staffIds), '?'));
        $sql = "SELECT t.id, t.staff_id, t.start_time, t.end_time, t.class_name, t.technology_id,
                       t.is_break, t.break_label, s.subject_name
                FROM timetables t
                LEFT JOIN subjects s ON t.subject_id = s.id AND s.institution_id = t.institution_id
                WHERE t.institution_id = ? AND t.session_id = ? AND t.day_of_week = ?
                  AND t.staff_id IN ($placeholders)
                ORDER BY t.start_time";
        $params = [$this->institution_id, $this->active_session_id, $day, ...$staffIds];
        $types = 'iis' . str_repeat('i', count($staffIds));
        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return $avail_entries;
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $staff_id = (int)($r['staff_id'] ?? 0);
            if ($staff_id > 0) {
                if ($selected_technology > 0 && (int)$r['technology_id'] !== $selected_technology) {
                    $r = ['class_name' => 'Busy', 'subject_name' => 'Other program', 'is_break' => 0,
                          'start_time' => $r['start_time'], 'end_time' => $r['end_time']];
                }
                $avail_entries[$staff_id][] = $r;
            }
        }
        $stmt->close();
        return $avail_entries;
    }

    /** Use the same per-institution transaction lock as exam schedule writers. */
    private function lockExamCalendar(): void {
        $stmt=$this->conn->prepare('SELECT id FROM institutions WHERE id=? FOR UPDATE');
        $stmt->bind_param('i',$this->institution_id);
        $stmt->execute();
        if (!$stmt->get_result()->fetch_row()) throw new RuntimeException('Institution unavailable.');
        $stmt->close();
    }

    private function overlapsExam(int $session,string $day,string $start,string $end,string $room,int $staff): bool {
        $room=trim(preg_replace('/\s+/u',' ',$room));
        if ($room==='' && $staff<=0) return false;
        $stmt=$this->conn->prepare('SELECT s.starts_utc,s.ends_utc,c.timezone FROM exam_schedule_slots s
            JOIN exam_cycles c ON c.institution_id=s.institution_id AND c.id=s.cycle_id
            JOIN exam_slot_rooms r ON r.institution_id=s.institution_id AND r.slot_id=s.id
            JOIN exam_slot_duties d ON d.institution_id=r.institution_id AND d.slot_id=r.slot_id AND d.position_no=r.position_no
            WHERE s.institution_id=? AND c.session_id=? AND s.revoked_utc IS NULL
            AND s.ends_utc>UTC_TIMESTAMP() AND (r.room=? OR d.staff_id=?)');
        $stmt->bind_param('iisi',$this->institution_id,$session,$room,$staff);
        $stmt->execute();
        $slots=$stmt->get_result();
        $stmt->close();
        foreach ($slots as $slot) {
            $zone=new DateTimeZone($slot['timezone']);
            $from=(new DateTimeImmutable($slot['starts_utc'].' UTC'))->setTimezone($zone);
            $to=(new DateTimeImmutable($slot['ends_utc'].' UTC'))->setTimezone($zone);
            if ($day===$from->format('l') && $from->format('H:i:s')<str_pad($end,8,':00')
                && $to->format('H:i:s')>str_pad($start,8,':00')) return true;
        }
        return false;
    }

    /**
     * Check conflicts for a slot without saving (AJAX conflict check).
     */
    public function checkSlotConflicts(array $data, bool $is_restricted_role = false, array $user_tech_ids = []): array {
        if ($this->active_session_id <= 0) {
            return ['status' => 'error', 'message' => 'Select an active academic session first.', 'conflicts' => []];
        }
        if (!empty($data['is_break'])) {
            $data['staff_id'] = $data['subject_id'] = 0;
            $data['room_number'] = '';
        }
        $days = [$data['day'] ?? ''];
        if (empty($data['slot_id']) && is_array($data['repeat_days'] ?? null)) {
            $days = array_unique(array_merge($days, $data['repeat_days']));
        }
        $conflicts = [];
        foreach ($days as $day) {
            $data['day'] = $day;
            $result = $this->checkDayConflicts($data, $is_restricted_role, $user_tech_ids);
            if ($result['status'] !== 'success') return $result;
            foreach ($result['conflicts'] as $message) $conflicts[] = "$day — $message";
        }
        return ['status' => 'success', 'message' => count($conflicts) . ' conflicts found', 'conflicts' => $conflicts];
    }

    private function checkDayConflicts(array $data, bool $is_restricted_role, array $user_tech_ids): array {
        $shift = trim((string)($data['schedule_shift'] ?? ''));
        if (!in_array($shift, array_merge([''], AcademicShiftService::names($this->conn, $this->institution_id)), true)) {
            return ['status' => 'error', 'message' => 'Choose a valid shift.', 'conflicts' => []];
        }
        $slot_id = (int)($data['slot_id'] ?? 0);
        $day = $data['day'] ?? '';
        $start = $data['start_time'] ?? '';
        $end = $data['end_time'] ?? '';
        $class_name = $data['class_name'] ?? '';
        $staff_id = (int)($data['staff_id'] ?? 0);
        $room = trim($data['room_number'] ?? '');
        $section = trim((string)($data['section'] ?? ''));
        $tech_id = !empty($data['technology_id']) ? (int)$data['technology_id'] : null;
        $subject_id = (int)($data['subject_id'] ?? 0);

        if (empty($day) || empty($start) || empty($end)) {
            return ['status' => 'error', 'message' => 'Incomplete data', 'conflicts' => []];
        }
        if ($section === '') {
            return ['status' => 'error', 'message' => 'Choose a valid section.', 'conflicts' => []];
        }
        $valid_day_names = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        if (!in_array($day, $valid_day_names, true) || !$this->isValidTimeRange($start, $end)) {
            return ['status' => 'error', 'message' => 'Invalid day or time range.', 'conflicts' => []];
        }
        if (!$this->hasProgramScope($is_restricted_role, $user_tech_ids, (int)$tech_id)) {
            return ['status' => 'error', 'message' => 'You are not authorized for the selected program.', 'conflicts' => []];
        }
        if ($tech_id === null && $this->institutionHasTechnologies()) {
            return ['status' => 'error', 'message' => 'A technology is required for every timetable slot.', 'conflicts' => []];
        }
        if ($subject_id > 0) {
            $subject_scope = $this->conn->prepare('SELECT class_name, section, technology_id FROM subjects WHERE id = ? AND institution_id = ? AND COALESCE(is_archived, 0) = 0');
            $subject_scope->bind_param('ii', $subject_id, $this->institution_id);
            $subject_scope->execute();
            $subject = $subject_scope->get_result()->fetch_assoc();
            $subject_scope->close();
            if (!$subject || !$this->hasProgramScope($is_restricted_role, $user_tech_ids, (int)$subject['technology_id'])) {
                return ['status' => 'error', 'message' => 'You are not authorized for the selected subject program.', 'conflicts' => []];
            }
            if ($tech_id !== null && (int)$subject['technology_id'] !== $tech_id) {
                return ['status' => 'error', 'message' => 'The selected subject does not belong to this technology.', 'conflicts' => []];
            }
            if ((string)$subject['class_name'] !== $class_name) {
                return ['status' => 'error', 'message' => 'The selected subject does not belong to this class.', 'conflicts' => []];
            }
            $subjectSection = trim((string)($subject['section'] ?? ''));
            if ($subjectSection !== '' && $subjectSection !== $section) {
                return ['status' => 'error', 'message' => 'The selected subject does not belong to this section.', 'conflicts' => []];
            }
        }
        if ($staff_id > 0 && !$this->isTeacherPermittedForUser($staff_id, $is_restricted_role, $user_tech_ids, (int)$tech_id)) {
            return ['status' => 'error', 'message' => 'The selected teacher is not assigned to this technology.', 'conflicts' => []];
        }
        if (!$this->timetableScopeExists($class_name, null, $tech_id)) {
            return ['status' => 'error', 'message' => 'Invalid class name provided.', 'conflicts' => []];
        }
        if (!$this->timetableScopeExists($class_name, $section, $tech_id)) {
            return ['status' => 'error', 'message' => 'Invalid section provided for this class and technology.', 'conflicts' => []];
        }

        $conflicts = [];

        if ($this->overlapsExam($this->active_session_id,$day,$start,$end,$room,$staff_id)) {
            $conflicts[] = 'Room or teacher reserved for an examination.';
        }

        // 1. Class & Section Check
        $class_sql = "SELECT id FROM timetables
                      WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND day_of_week = ?
                      AND start_time < ? AND end_time > ? AND id != ? AND class_name = ?
                      AND technology_id <=> ?";

        $class_sql .= " AND section = ? AND (schedule_shift = '' OR ? = '' OR schedule_shift = ?)";
        $stmt = $this->conn->prepare($class_sql);
        $stmt->bind_param("iiisssisisss", $this->institution_id, $this->active_session_id, $this->active_session_id, $day, $end, $start, $slot_id, $class_name, $tech_id, $section, $shift, $shift);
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
        $shift = trim((string)($data['schedule_shift'] ?? ''));
        if (!in_array($shift, array_merge([''], AcademicShiftService::names($this->conn, $this->institution_id)), true)) {
            return ['status' => 'error', 'message' => 'Choose a valid shift.', 'conflicts' => []];
        }
        if ($this->active_session_id <= 0) {
            return ['status' => 'error', 'message' => 'Select an active academic session first.'];
        }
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
        $section = trim((string)($data['section'] ?? ''));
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

        if (empty($class_name) || $section === '' || empty($day) || empty($start) || empty($end)) {
            return ['status' => 'error', 'message' => 'Missing required fields.'];
        }
        if (!$this->hasProgramScope($is_restricted_role, $user_tech_ids, (int)$tech_id)) {
            return ['status' => 'error', 'message' => 'You are not authorized for the selected program.'];
        }
        if ($tech_id === null && $this->institutionHasTechnologies()) {
            return ['status' => 'error', 'message' => 'A technology is required for every timetable slot.'];
        }

        $valid_day_names = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        if (!in_array($day, $valid_day_names)) {
            return ['status' => 'error', 'message' => 'Invalid day selected.'];
        }

        if (!$this->isValidTimeRange($start, $end)) {
            return ['status' => 'error', 'message' => 'End time must be after start time.'];
        }

        if (!$this->timetableScopeExists($class_name, null, $tech_id)) {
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
            $subjectStmt = $this->conn->prepare('SELECT class_name, section, technology_id, teacher_id FROM subjects WHERE id = ? AND institution_id = ? AND COALESCE(is_archived, 0) = 0');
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
            if ($tech_id !== null && $subject_technology_id !== $tech_id) {
                return ['status' => 'error', 'message' => 'The selected subject does not belong to this technology.'];
            }
            $subject_section = trim((string)($subject['section'] ?? ''));
            if ($subject_section !== '' && $subject_section !== $section) {
                return ['status' => 'error', 'message' => 'The selected subject does not belong to this section.'];
            }
            if ($slot_id === 0 && !array_key_exists('staff_id', $data) && !empty($subject['teacher_id'])) {
                $staff_id = (int)$subject['teacher_id'];
            }
        }

        if (!$is_break && $staff_id !== null) {
            if (!$this->isTeacherPermittedForUser($staff_id, $is_restricted_role, $user_tech_ids, (int)$tech_id)) {
                return ['status' => 'error', 'message' => 'The selected teacher is not valid or not assigned to your permitted program.'];
            }
        }

        if ($tech_id !== null) {
            $techStmt = $this->conn->prepare('SELECT t.id FROM technologies t JOIN departments d ON d.id = t.dept_id AND t.archived_at IS NULL AND d.archived_at IS NULL WHERE t.id = ? AND d.institution_id = ?');
            $techStmt->bind_param('ii', $tech_id, $this->institution_id);
            $techStmt->execute();
            $techExists = (bool)$techStmt->get_result()->fetch_assoc();
            $techStmt->close();
            if (!$techExists) {
                return ['status' => 'error', 'message' => 'Invalid technology selected.'];
            }
        }

        if (!$this->timetableScopeExists($class_name, $section, $tech_id)) {
            return ['status' => 'error', 'message' => 'Invalid section provided for this class and technology.'];
        }

        $color = trim((string)($data['color_code'] ?? ''));
        if ($color !== '' && !preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            return ['status' => 'error', 'message' => 'Invalid slot color selected.'];
        }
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
        $lock_name = "timetable_lock_" . $this->institution_id;
        $lock_acquired = false;
        $this->conn->begin_transaction();

        try {
            $lock_stmt = $this->conn->prepare("SELECT GET_LOCK(?, 15)");
            $lock_stmt->bind_param("s", $lock_name);
            $lock_stmt->execute();
            $lock_res = $lock_stmt->get_result()->fetch_row()[0];
            $lock_stmt->close();

            if ($lock_res != 1) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'System is busy. Please try again.'];
            }
            $lock_acquired = true;

            $this->lockExamCalendar();
            if ($slot_id > 0) {
                $locked_slot = $this->conn->prepare('SELECT id FROM timetables WHERE id = ? AND institution_id = ? AND session_id = ? FOR UPDATE');
                $locked_slot->bind_param('iii', $slot_id, $this->institution_id, $this->active_session_id);
                $locked_slot->execute();
                $slot_still_exists = $locked_slot->get_result()->num_rows === 1;
                $locked_slot->close();
                if (!$slot_still_exists) {
                    $this->conn->rollback();
                    return ['status' => 'error', 'message' => 'The timetable slot changed or is no longer available.'];
                }
            }

            foreach ($all_days as $target_day) {
                if (!$is_break && $this->overlapsExam($this->active_session_id,$target_day,$start,$end,$room,(int)$staff_id)) {
                    $error_msgs[] = "Room or teacher reserved for an examination on $target_day.";
                    continue;
                }
                // Check overlaps
                $ov_sql = "SELECT t.id, t.start_time, t.end_time, t.is_break, t.break_label, s.subject_name FROM timetables t
                           LEFT JOIN subjects s ON t.subject_id = s.id AND s.institution_id = t.institution_id
                           WHERE t.institution_id = ? AND (t.session_id = ? OR ? = -1) AND t.class_name = ? AND t.day_of_week = ?
                           AND t.start_time < ? AND t.end_time > ? AND t.id != ?
                           AND t.technology_id <=> ?";

                $ov_sql_run = $ov_sql . " AND t.section = ? AND (schedule_shift = '' OR ? = '' OR schedule_shift = ?)";
                $ov_stmt = $this->conn->prepare($ov_sql_run);
                $ov_stmt->bind_param("iiissssiisss", $this->institution_id, $this->active_session_id, $this->active_session_id, $class_name, $target_day, $end, $start, $slot_id, $tech_id, $section, $shift, $shift);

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
                    $stmt = $this->conn->prepare("UPDATE timetables SET class_name=?, section=?, schedule_shift=?, subject_id=?, technology_id=?, is_break=?, break_label=?, staff_id=?, day_of_week=?, start_time=?, end_time=?, room_number=?, color_code=? WHERE id=? AND institution_id=? AND session_id=?");
                    $stmt->bind_param("sssiiisisssssiii", $class_name, $section, $shift, $subject_id, $tech_id, $is_break, $break_label, $staff_id, $target_day, $start, $end, $room, $color, $slot_id, $this->institution_id, $this->active_session_id);
                } else {
                    // Insert
                    $stmt = $this->conn->prepare("INSERT INTO timetables (institution_id, session_id, class_name, section, schedule_shift, subject_id, technology_id, is_break, break_label, staff_id, day_of_week, start_time, end_time, room_number, color_code, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("iisssiiisisssssi", $this->institution_id, $this->active_session_id, $class_name, $section, $shift, $subject_id, $tech_id, $is_break, $break_label, $staff_id, $target_day, $start, $end, $room, $color, $user_id);
                }

                if ($stmt->execute()) {
                    $success_count++;
                } else {
                    error_log("Timetable save failed for institution {$this->institution_id} on {$target_day}: {$stmt->error}");
                    $error_msgs[] = "Database write failed on $target_day.";
                }
                $stmt->close();
            }

            if (!empty($error_msgs)) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'No slots were saved. Resolve: ' . implode(' ', $error_msgs)];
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
                    $gt = $this->conn->prepare("SELECT t.name FROM technologies t JOIN departments d ON d.id = t.dept_id AND t.archived_at IS NULL AND d.archived_at IS NULL WHERE t.id = ? AND d.institution_id = ?");
                    $gt->bind_param("ii", $tech_id, $this->institution_id);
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
                $details = "Subject: $sub_log" . ($tech_log ? " [Tech: $tech_log]" : "") . " | Sec: " . $section . " | Teacher: $staff_log | Time: $time_log";

                $full_log = "Saved/Updated $success_count slots for Class: $class_name ($details) on $day";
                if (!empty($repeat_days)) {
                    $full_log .= " (Repeated: " . implode(', ', $repeat_days) . ")";
                }

                if (function_exists('logAdminAction')) {
                    logAdminAction($this->conn, $this->institution_id, $user_email, "TIMETABLE_SAVE", $full_log);
                }
                $this->conn->commit();

                $msg = ($success_count == 1) ? "Slot saved successfully." : "$success_count slots saved successfully.";
                return ['status' => 'success', 'message' => $msg];
            } else {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => "Failed to save any slots. Conflicts: " . implode(", ", $error_msgs)];
            }
        } catch (Exception $e) {
            $this->conn->rollback();
            error_log("Timetable save exception for institution {$this->institution_id}: {$e->getMessage()}");
            return ['status' => 'error', 'message' => 'The timetable slot could not be saved. Please try again.'];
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
        if ($this->active_session_id <= 0) return ['status' => 'error', 'message' => 'Select an active academic session first.'];
        $lock_name = 'timetable_lock_' . $this->institution_id;
        $lock_acquired = false;
        $lock_stmt = $this->conn->prepare('SELECT GET_LOCK(?, 15)');
        $lock_stmt->bind_param('s', $lock_name);
        $lock_stmt->execute();
        $lock_acquired = (int)($lock_stmt->get_result()->fetch_row()[0] ?? 0) === 1;
        $lock_stmt->close();
        if (!$lock_acquired) return ['status' => 'error', 'message' => 'System is busy processing the timetable. Please wait.'];

        $this->conn->begin_transaction();
        try {
            $get_info = $this->conn->prepare("SELECT t.class_name, t.day_of_week, t.technology_id, s.technology_id AS subject_technology_id, COALESCE(s.subject_name, t.break_label) AS subject_name FROM timetables t LEFT JOIN subjects s ON t.subject_id = s.id AND s.institution_id = t.institution_id WHERE t.id = ? AND t.institution_id = ? AND t.session_id = ? FOR UPDATE");
            $get_info->bind_param('iii', $slot_id, $this->institution_id, $this->active_session_id);
            $get_info->execute();
            $slot_info = $get_info->get_result()->fetch_assoc();
            $get_info->close();
            if (!$slot_info) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Slot not found'];
            }
            if (!$this->hasProgramScope($is_restricted_role, $user_tech_ids, (int)$slot_info['technology_id'], (int)$slot_info['subject_technology_id'])) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'You are not authorized for this timetable slot.'];
            }

            $stmt = $this->conn->prepare('DELETE FROM timetables WHERE id = ? AND institution_id = ? AND session_id = ?');
            $stmt->bind_param('iii', $slot_id, $this->institution_id, $this->active_session_id);
            $stmt->execute();
            $deleted = $stmt->affected_rows === 1;
            $stmt->close();
            if (!$deleted) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'Slot not found'];
            }

            $slot_desc = ($slot_info['subject_name'] ?? 'Unknown') . " (" . ($slot_info['class_name'] ?? 'Unknown') . " - " . ($slot_info['day_of_week'] ?? 'Unknown') . ")";
            if (function_exists('logAdminAction')) {
                logAdminAction($this->conn, $this->institution_id, $user_email, "TIMETABLE_DELETE", "Removed timetable slot: $slot_desc (ID: $slot_id)");
            }
            $this->conn->commit();
            return ['status' => 'success', 'message' => 'Slot removed'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log("Timetable delete exception for institution {$this->institution_id}: {$e->getMessage()}");
            return ['status' => 'error', 'message' => 'Delete failed'];
        } finally {
            $release = $this->conn->prepare('SELECT RELEASE_LOCK(?)');
            $release->bind_param('s', $lock_name);
            $release->execute();
            $release->close();
        }
    }

    /**
     * Legacy duplicate endpoint. Copies are edited client-side and persisted through saveSlot().
     */
    public function duplicateSlot(int $slot_id, string $user_email, bool $is_restricted_role = false, array $user_tech_ids = []): array {
        if ($this->active_session_id <= 0) return ['status' => 'error', 'message' => 'Select an active academic session first.'];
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

        return ['status' => 'error', 'message' => 'Use Copy Slot to choose a valid day and time before saving.'];
    }

    /**
     * Copy entire timetable across classes/sections.
     */
    public function copyTimetable(string $user_email, array $data, bool $is_restricted_role = false, array $user_tech_ids = []): array {
        $from_class = $data['from_class'] ?? '';
        $from_section = trim((string)($data['from_section'] ?? ''));
        $to_class = $data['to_class'] ?? '';
        $to_section = trim((string)($data['to_section'] ?? ''));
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

        if ($from_class === '' || $to_class === '' || $from_section === '' || $to_section === '') {
            return ['status' => 'error', 'message' => 'Source and target classes and sections are required.'];
        }

        $from_session = $this->getAcademicSession($from_session_id);
        $to_session = $this->getAcademicSession($to_session_id);
        if (!$from_session || !$to_session) {
            return ['status' => 'error', 'message' => 'Invalid source or target academic session.'];
        }

        if ($this->institutionHasTechnologies() && ($from_technology_id <= 0 || $to_technology_id <= 0)) {
            return ['status' => 'error', 'message' => 'Source and target technologies are required.'];
        }

        if ($from_session_id === $to_session_id && $from_class === $to_class && $from_section === $to_section && $from_technology_id === $to_technology_id) {
            return ['status' => 'error', 'message' => 'Source and target session, class, section, and technology cannot all be the same.'];
        }

        $lock_name = "timetable_lock_" . $this->institution_id;
        $lock_acquired = false;
        $lock_stmt = $this->conn->prepare("SELECT GET_LOCK(?, 30)");
        $lock_stmt->bind_param("s", $lock_name);
        $lock_stmt->execute();
        $lock_acquired = (int)($lock_stmt->get_result()->fetch_row()[0] ?? 0) === 1;
        $lock_stmt->close();
        if (!$lock_acquired) {
            return ['status' => 'error', 'message' => 'System is busy processing the timetable. Please wait.'];
        }

        $this->conn->begin_transaction();
        try {
        $this->lockExamCalendar();
        // Read and lock the source only after acquiring the shared mutation lock.
        $src_sql = "SELECT t.*, s.subject_name, s.code AS subject_code, s.technology_id AS subject_technology_id
                    FROM timetables t
                    LEFT JOIN subjects s ON t.subject_id = s.id AND s.institution_id = t.institution_id
                    WHERE t.institution_id = ? AND t.session_id = ? AND t.class_name = ?";
        if ($from_technology_id > 0) {
            $src_sql .= " AND t.technology_id = ?";
        }

        $src_sql .= " AND COALESCE(t.section, '') = ? ORDER BY t.id FOR UPDATE";
        $src_stmt = $this->conn->prepare($src_sql);
        if ($from_technology_id > 0) {
            $src_stmt->bind_param("iisis", $this->institution_id, $from_session_id, $from_class, $from_technology_id, $from_section);
        } else {
            $src_stmt->bind_param("iiss", $this->institution_id, $from_session_id, $from_class, $from_section);
        }
        $src_stmt->execute();
        $source_slots = $src_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $src_stmt->close();

        if (empty($source_slots)) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Source class timetable is empty.'];
        }
        foreach ($source_slots as $slot) {
            if (!$this->hasProgramScope($is_restricted_role, $user_tech_ids, (int)$slot['technology_id'], (int)$slot['subject_technology_id'])) {
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'The source timetable contains slots outside your assigned programs.'];
            }
            if (!(int)$slot['is_break']) {
                $slot_tech = (int)($slot['technology_id'] ?? 0);
                $subject_tech = (int)($slot['subject_technology_id'] ?? 0);
                if (empty($slot['subject_id']) || $slot_tech !== $subject_tech || ($from_technology_id > 0 && $slot_tech !== $from_technology_id)) {
                    $this->conn->rollback();
                    return ['status' => 'error', 'message' => 'The source timetable contains an invalid subject or technology assignment.'];
                }
                if (!empty($slot['staff_id']) && !$this->isTeacherPermittedForUser((int)$slot['staff_id'], false, [], $to_technology_id)) {
                    $this->conn->rollback();
                    return ['status' => 'error', 'message' => 'A source teacher is not assigned to the target technology.'];
                }
            }
        }

        $target_tech_value = $to_technology_id > 0 ? $to_technology_id : null;
        $target_scope_sql = "SELECT 1 FROM subjects WHERE institution_id = ? AND class_name = ? AND technology_id <=> ? AND COALESCE(is_archived, 0) = 0";
        $target_scope_params = [$this->institution_id, $to_class, $target_tech_value];
        $target_scope_types = 'isi';
        $target_scope_sql .= " AND (COALESCE(section, '') = '' OR COALESCE(section, '') = ?)";
        $target_scope_params[] = $to_section;
        $target_scope_types .= 's';
        $target_scope_sql .= " UNION ALL SELECT 1 FROM students WHERE institution_id = ? AND session_id = ? AND class_name = ? AND technology_id <=> ? AND status = 'active'";
        array_push($target_scope_params, $this->institution_id, $to_session_id, $to_class, $target_tech_value);
        $target_scope_types .= 'iisi';
        $target_scope_sql .= " AND COALESCE(section, '') = ?";
        $target_scope_params[] = $to_section;
        $target_scope_types .= 's';
        $target_scope_sql .= ' LIMIT 1';
        $target_scope_stmt = $this->conn->prepare($target_scope_sql);
        $target_scope_stmt->bind_param($target_scope_types, ...$target_scope_params);
        $target_scope_stmt->execute();
        $target_scope_exists = $target_scope_stmt->get_result()->num_rows > 0;
        $target_scope_stmt->close();
        if (!$target_scope_exists) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'The target class, section, or technology is not configured for that session.'];
        }

            if ($replace) {
                $lessonCount = count(array_filter($source_slots, static fn($row) => !$row['is_break']));
                if (!$lessonCount) {
                    $this->conn->rollback();
                    return ['status' => 'error', 'message' => 'A breaks-only schedule cannot replace a timetable. Uncheck Replace to add breaks.'];
                }
                $target = $this->conn->prepare("SELECT * FROM timetables WHERE institution_id=? AND session_id=? AND class_name=? AND technology_id <=> ? AND section=? ORDER BY id FOR UPDATE");
                $target->bind_param('iisis', $this->institution_id, $to_session_id, $to_class, $target_tech_value, $to_section);
                $target->execute();
                $existing = $target->get_result()->fetch_all(MYSQLI_ASSOC);
                $target->close();
                $snapshot = hash('sha256', serialize([$source_slots, $existing, $to_session_id, $to_class, $to_section, $to_technology_id]));
                if ($existing && !hash_equals($snapshot, (string)($data['confirm_replace'] ?? ''))) {
                    $this->conn->rollback();
                    return ['status' => 'review', 'confirmation' => $snapshot,
                        'message' => "Replace " . count($existing) . " entries across all shifts in $to_class, section $to_section (program #$to_technology_id, session #$to_session_id) with $lessonCount teaching periods and " . (count($source_slots) - $lessonCount) . " breaks?"];
                }
                if ($to_technology_id > 0) {
                    $del_sql = "DELETE FROM timetables WHERE institution_id=? AND session_id=? AND class_name=? AND technology_id = ? AND COALESCE(section, '') = ?";
                    $del = $this->conn->prepare($del_sql);
                    $del->bind_param("iisis", $this->institution_id, $to_session_id, $to_class, $to_technology_id, $to_section);
                } else {
                    $del_sql = "DELETE FROM timetables WHERE institution_id=? AND session_id=? AND class_name=? AND (technology_id = 0 OR technology_id IS NULL) AND COALESCE(section, '') = ?";
                    $del = $this->conn->prepare($del_sql);
                    $del->bind_param("iiss", $this->institution_id, $to_session_id, $to_class, $to_section);
                }
                $del->execute();
                $del->close();
            }

            $tgt_subjects = [];
            $ambiguous_subjects = [];
            $subjectKey = static function ($name, $code) {
                return strtolower(trim($name)) . '|' . strtoupper(preg_replace('/[\s-]+/', '', (string)$code));
            };
            $target_subject_sql = "SELECT id, subject_name, code FROM subjects WHERE institution_id = ? AND class_name = ? AND COALESCE(is_archived, 0) = 0";
            $target_subject_params = [$this->institution_id, $to_class];
            $target_subject_types = 'is';
            if ($is_restricted_role) {
                $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
                $target_subject_sql .= " AND technology_id IN ($tech_ph)";
                array_push($target_subject_params, ...$user_tech_ids);
                $target_subject_types .= str_repeat('i', count($user_tech_ids));
            }
            if ($to_technology_id > 0) {
                $target_subject_sql .= " AND technology_id = ?";
                $target_subject_params[] = $to_technology_id;
                $target_subject_types .= 'i';
            } else {
                $target_subject_sql .= " AND (technology_id IS NULL OR technology_id = 0)";
            }
            $target_subject_sql .= " AND (COALESCE(section, '') = '' OR COALESCE(section, '') = ?)";
            $target_subject_params[] = $to_section;
            $target_subject_types .= 's';
            $sub_map_stmt = $this->conn->prepare($target_subject_sql);
            $sub_map_stmt->bind_param($target_subject_types, ...$target_subject_params);
            $sub_map_stmt->execute();
            $sub_map_res = $sub_map_stmt->get_result();
            while ($sr = $sub_map_res->fetch_assoc()) {
                $subject_key = $subjectKey($sr['subject_name'], $sr['code']);
                if (isset($tgt_subjects[$subject_key])) {
                    unset($tgt_subjects[$subject_key]);
                    $ambiguous_subjects[$subject_key] = true;
                } elseif (!isset($ambiguous_subjects[$subject_key])) {
                    $tgt_subjects[$subject_key] = $sr['id'];
                }
            }
            $sub_map_stmt->close();
            $total_source = count($source_slots);
            $copied_count = 0;
            $skipped_subject = 0;
            $skipped_conflict = 0;
            $skipped_invalid = 0;

            $check_conflict_stmt_sec = $this->conn->prepare("SELECT id FROM timetables
                WHERE institution_id=? AND session_id=? AND day_of_week=?
                AND ((technology_id <=> ? AND class_name=? AND COALESCE(section, '') = ? AND (schedule_shift = '' OR ? = '' OR schedule_shift = ?) AND start_time < ? AND end_time > ?)
                  OR (staff_id = ? AND staff_id > 0 AND start_time < ? AND end_time > ?)
                  OR (room_number = ? AND room_number != '' AND start_time < ? AND end_time > ?)
                ) LIMIT 1");

            $check_conflict_stmt_all = $this->conn->prepare("SELECT id FROM timetables
                WHERE institution_id=? AND session_id=? AND day_of_week=?
                AND ((technology_id <=> ? AND class_name=? AND COALESCE(section, '') = ? AND (schedule_shift = '' OR ? = '' OR schedule_shift = ?) AND start_time < ? AND end_time > ?)
                  OR (staff_id = ? AND staff_id > 0 AND start_time < ? AND end_time > ?)
                  OR (room_number = ? AND room_number != '' AND start_time < ? AND end_time > ?)
                ) LIMIT 1");

            $ins_stmt = $this->conn->prepare("INSERT INTO timetables (institution_id, session_id, class_name, section, schedule_shift, subject_id, technology_id, is_break, break_label, staff_id, day_of_week, start_time, end_time, room_number) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

            foreach ($source_slots as $slot) {
                $new_subject_id = $slot['subject_id'];
                if (!$slot['is_break']) {
                    if ($from_technology_id !== $to_technology_id && trim((string)$slot['subject_code']) === '') {
                        $skipped_subject++;
                        continue;
                    }
                    $sub_key = $subjectKey($slot['subject_name'], $slot['subject_code']);
                    if (!isset($ambiguous_subjects[$sub_key]) && isset($tgt_subjects[$sub_key])) {
                        $new_subject_id = $tgt_subjects[$sub_key];
                    } else {
                        $skipped_subject++;
                        continue;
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

                if (!$slot['is_break'] && $this->overlapsExam($to_session_id,$s_day,$s_start,$s_end,$s_room,(int)$s_staff)) {
                    $skipped_conflict++;
                    continue;
                }
                if ($s_start >= $s_end) {
                    $skipped_invalid++;
                    continue;
                }

                if ($to_section !== '') {
                    $check_conflict_stmt_sec->bind_param("iisissssssisssss",
                        $this->institution_id, $to_session_id, $s_day,
                        $new_tech_id, $to_class, $to_section, $slot['schedule_shift'], $slot['schedule_shift'], $s_end, $s_start,
                        $s_staff, $s_end, $s_start,
                        $s_room, $s_end, $s_start
                    );
                    $check_stmt = $check_conflict_stmt_sec;
                } else {
                    $check_conflict_stmt_all->bind_param("iisissssssisssss",
                        $this->institution_id, $to_session_id, $s_day,
                        $new_tech_id, $to_class, $to_section, $slot['schedule_shift'], $slot['schedule_shift'], $s_end, $s_start,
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

                $ins_stmt->bind_param("iisssiiisissss",
                    $this->institution_id, $to_session_id, $to_class, $to_section, $slot['schedule_shift'], $new_subject_id, $new_tech_id, $slot['is_break'], $slot['break_label'], $s_staff, $slot['day_of_week'], $slot['start_time'], $slot['end_time'], $s_room
                );
                if ($ins_stmt->execute()) {
                    $copied_count++;
                } else {
                    throw new RuntimeException("Could not insert copied slot.");
                }
            }

            $check_conflict_stmt_sec->close();
            $check_conflict_stmt_all->close();
            $ins_stmt->close();

            if ($copied_count === 0 || ($replace && ($skipped_conflict > 0 || $skipped_invalid > 0 || $skipped_subject > 0))) {
                $this->conn->rollback();
                $reasons = [];
                if ($skipped_conflict > 0) $reasons[] = "$skipped_conflict scheduling conflicts";
                if ($skipped_invalid > 0) $reasons[] = "$skipped_invalid invalid time ranges";
                if ($skipped_subject > 0) $reasons[] = "$skipped_subject unmapped subjects";
                return ['status' => 'error', 'message' => 'Copy failed; the target timetable was left unchanged. ' . implode(', ', $reasons)];
            }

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
                if ($skipped_subject > 0) $reasons[] = "$skipped_subject skipped because no exact target subject mapping exists";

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
            error_log("Timetable copy exception for institution {$this->institution_id}: {$e->getMessage()}");
            return ['status' => 'error', 'message' => 'The timetable could not be copied. Please try again.'];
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
        if ($this->active_session_id <= 0) return ['status' => 'error', 'message' => 'Select an active academic session first.'];
        $valid_days = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];
        if (!in_array($new_day, $valid_days, true)) {
            return ['status' => 'error', 'message' => 'Invalid day specified.'];
        }

        $q = $this->conn->prepare("SELECT t.class_name, t.start_time, t.end_time, t.staff_id, t.room_number, t.section, t.schedule_shift, t.technology_id, s.technology_id AS subject_technology_id FROM timetables t LEFT JOIN subjects s ON s.id = t.subject_id AND s.institution_id = t.institution_id WHERE t.id=? AND t.institution_id=? AND (t.session_id = ? OR ? = -1)");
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

        $lock_name = "timetable_lock_" . $this->institution_id;
        $lock_stmt = $this->conn->prepare("SELECT GET_LOCK(?, 15)");
        $lock_stmt->bind_param('s', $lock_name);
        $lock_stmt->execute();
        $lock_acquired = (int)($lock_stmt->get_result()->fetch_row()[0] ?? 0) === 1;
        $lock_stmt->close();
        if (!$lock_acquired) {
            return ['status' => 'error', 'message' => 'System is busy. Please try the move again.'];
        }
        $lock_released = false;
        $release_lock = function () use ($lock_name, &$lock_released): void {
            if ($lock_released) return;
            $release = $this->conn->prepare("SELECT RELEASE_LOCK(?)");
            $release->bind_param('s', $lock_name);
            $release->execute();
            $release->close();
            $lock_released = true;
        };

        $this->conn->begin_transaction();
        try {
        $this->lockExamCalendar();
        $locked = $this->conn->prepare("SELECT t.class_name, t.start_time, t.end_time, t.staff_id, t.room_number, t.section, t.schedule_shift, t.technology_id, s.technology_id AS subject_technology_id FROM timetables t LEFT JOIN subjects s ON s.id = t.subject_id AND s.institution_id = t.institution_id WHERE t.id=? AND t.institution_id=? AND (t.session_id = ? OR ? = -1) FOR UPDATE");
        $locked->bind_param('iiii', $slot_id, $this->institution_id, $this->active_session_id, $this->active_session_id);
        $locked->execute();
        $slot_data = $locked->get_result()->fetch_assoc();
        $locked->close();
        if (!$slot_data || !$this->hasProgramScope($is_restricted_role, $user_tech_ids, (int)$slot_data['technology_id'], (int)$slot_data['subject_technology_id'])) {
            $this->conn->rollback();
            $release_lock();
            return ['status' => 'error', 'message' => 'The timetable slot changed or is no longer available.'];
        }

        $class_name = $slot_data['class_name'];
        $start = $slot_data['start_time'];
        $end = $slot_data['end_time'];
        $staff_id = (int)$slot_data['staff_id'];
        $room = $slot_data['room_number'];
        $section = $slot_data['section'];
        $tech_id = !empty($slot_data['technology_id']) ? (int)$slot_data['technology_id'] : null;

        if ($this->overlapsExam($this->active_session_id,$new_day,$start,$end,(string)$room,$staff_id)) {
            $this->conn->rollback();
            $release_lock();
            return ['status'=>'error','message'=>'Room or teacher reserved for an examination.'];
        }

        // Check class overlap
        $ov_stmt = $this->conn->prepare("SELECT id FROM timetables WHERE institution_id=? AND (session_id = ? OR ? = -1) AND class_name=? AND day_of_week=? AND start_time < ? AND end_time > ? AND id != ? AND technology_id <=> ? AND COALESCE(section, '') = ? AND (schedule_shift = '' OR ? = '' OR schedule_shift = ?)");
        $shift = $slot_data['schedule_shift'];
        $sec_val = $section ?? '';
        $ov_stmt->bind_param("iiissssiisss", $this->institution_id, $this->active_session_id, $this->active_session_id, $class_name, $new_day, $end, $start, $slot_id, $tech_id, $sec_val, $shift, $shift);
        $ov_stmt->execute();
        if ($ov_stmt->get_result()->num_rows > 0) {
            $ov_stmt->close();
            $this->conn->rollback();
            $release_lock();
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
                $this->conn->rollback();
                $release_lock();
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
                  $this->conn->rollback();
                  $release_lock();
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
            $this->conn->commit();
            $release_lock();
            return ['status' => 'success', 'message' => 'Moved to ' . $new_day];
        } else {
            $stmt->close();
            $this->conn->rollback();
            $release_lock();
            return ['status' => 'error', 'message' => 'Move failed'];
        }
        } catch (Throwable $e) {
            $this->conn->rollback();
            $release_lock();
            error_log("Timetable move exception for institution {$this->institution_id}, slot {$slot_id}: {$e->getMessage()}");
            return ['status' => 'error', 'message' => 'The timetable slot could not be moved.'];
        }
    }

    // =========================================================================
    // SUBJECTS SUBSYSTEM OPERATIONS
    // =========================================================================

    public function getSubjectCatalog(bool $include_archived = false): array {
        $sql = "SELECT c.*,
                    (SELECT COUNT(*) FROM subjects s WHERE s.institution_id = c.institution_id AND s.catalog_id = c.id) AS mapping_count
                FROM subject_catalog c
                WHERE c.institution_id = ?";
        if (!$include_archived) $sql .= " AND c.is_archived = 0";
        $sql .= " ORDER BY c.subject_name";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('i', $this->institution_id);
        $stmt->execute();
        $catalog = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $catalog;
    }

    public function addSubjectCatalog(array $data, string $user_email): array {
        $resolved = $this->resolveSubjectCatalog($data, true);
        if (($resolved['status'] ?? '') !== 'success') return $resolved;
        if (!empty($resolved['existing'])) {
            return ['status' => 'error', 'message' => 'This subject already exists in the catalog.'];
        }
        $catalog = $resolved['catalog'];
        if (function_exists('logAdminAction')) {
            logAdminAction($this->conn, $this->institution_id, $user_email, 'SUBJECT_CATALOG_ADD', "Added catalog subject: {$catalog['subject_name']} (ID: {$catalog['id']})");
        }
        return ['status' => 'success', 'message' => 'Subject added to the catalog.', 'catalog_id' => (int)$catalog['id']];
    }

    private static function validSubjectCode(string $code): bool {
        return $code === '' || preg_match('~^(?=.*[A-Z0-9])[A-Z0-9 /-]{1,20}$~D', $code) === 1;
    }

    private function mappingCodeTaken(?string $code, string $class, string $section, ?int $program, int $except = 0): bool {
        if ($code === null || $code === '') return false;
        $check = $this->conn->prepare("SELECT id FROM subjects WHERE institution_id=? AND class_name=?
            AND COALESCE(section,'')=? AND COALESCE(technology_id,0)=COALESCE(?,0) AND code=? AND id<>? LIMIT 1");
        $check->execute([$this->institution_id, $class, $section, $program, $code, $except]);
        return (bool)$check->get_result()->fetch_row();
    }

    private function resolveSubjectCatalog(array $data, bool $create_if_missing, bool $fromMapping = false): array {
        $catalog_id = (int)($data['catalog_id'] ?? 0);
        if ($catalog_id > 0) {
            $stmt = $this->conn->prepare("SELECT * FROM subject_catalog WHERE id = ? AND institution_id = ? AND is_archived = 0 LIMIT 1");
            $stmt->bind_param('ii', $catalog_id, $this->institution_id);
            $stmt->execute();
            $catalog = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            return $catalog
                ? ['status' => 'success', 'catalog' => $catalog, 'existing' => true]
                : ['status' => 'error', 'message' => 'Choose an active subject from the catalog.'];
        }

        $subject_name = trim((string)($data['subject_name'] ?? ''));
        $code = strtoupper(trim((string)($data['code'] ?? '')));
        $subject_type = strtolower(trim((string)($data['subject_type'] ?? 'theory')));
        $credit_hours = trim((string)($data['credit_hours'] ?? ''));
        $weekly_periods = trim((string)($data['weekly_periods'] ?? ''));
        if ($subject_name === '') return ['status' => 'error', 'message' => 'Subject name is required.'];
        if (!self::validSubjectCode($code)) return ['status' => 'error', 'message' => 'Use up to 20 letters, numbers, spaces, slashes or hyphens for the subject code.'];
        if (!in_array($subject_type, ['theory', 'practical', 'both'], true)) return ['status' => 'error', 'message' => 'Choose a valid subject type.'];
        if (($credit_hours !== '' && (!ctype_digit($credit_hours) || (int)$credit_hours < 1 || (int)$credit_hours > 20))
            || ($weekly_periods !== '' && (!ctype_digit($weekly_periods) || (int)$weekly_periods < 1 || (int)$weekly_periods > 30))) {
            return ['status' => 'error', 'message' => 'Credit hours or weekly periods are outside the allowed range.'];
        }

        $existing = $this->conn->prepare("SELECT * FROM subject_catalog WHERE institution_id = ? AND subject_name = ? LIMIT 1");
        $existing->bind_param('is', $this->institution_id, $subject_name);
        $existing->execute();
        $catalog = $existing->get_result()->fetch_assoc();
        $existing->close();
        if ($catalog) return ['status' => 'success', 'catalog' => $catalog, 'existing' => true];
        if (!$create_if_missing) return ['status' => 'error', 'message' => 'Choose a subject from the catalog.'];

        $code_for_storage = $code !== '' ? $code : null;
        $credit_for_storage = $credit_hours === '' ? null : (int)$credit_hours;
        $periods_for_storage = $weekly_periods === '' ? null : (int)$weekly_periods;
        // A program code can already be a default on a different catalog entry.
        if ($fromMapping && $code_for_storage !== null) {
            $owner = $this->conn->prepare('SELECT id FROM subject_catalog WHERE institution_id=? AND code=? LIMIT 1');
            $owner->execute([$this->institution_id, $code_for_storage]);
            if ($owner->get_result()->fetch_row()) $code_for_storage = null;
        }
        $stmt = $this->conn->prepare("INSERT INTO subject_catalog (institution_id, subject_name, code, subject_type, credit_hours, weekly_periods) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param('isssii', $this->institution_id, $subject_name, $code_for_storage, $subject_type, $credit_for_storage, $periods_for_storage);
        if (!$stmt->execute()) {
            $duplicate = $stmt->errno === 1062;
            $stmt->close();
            return ['status' => 'error', 'message' => $duplicate ? 'Subject name or code already exists in the catalog.' : 'The catalog subject could not be created.'];
        }
        $new_id = (int)$this->conn->insert_id;
        $stmt->close();
        return ['status' => 'success', 'existing' => false, 'catalog' => [
            'id' => $new_id,
            'subject_name' => $subject_name,
            'code' => $code_for_storage,
            'subject_type' => $subject_type,
            'credit_hours' => $credit_for_storage,
            'weekly_periods' => $periods_for_storage,
        ]];
    }

    /**
     * Fetch dropdown options and role metadata for Subjects view.
     */
    public function getSubjectDropdownData(?int $user_id, string $user_role): array {
        $user_role = strtolower($user_role);
        $is_restricted_role = !hasInstitutionWideAcademicScopeForRole($user_role);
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
                     JOIN departments d ON t.dept_id = d.id AND t.archived_at IS NULL AND d.archived_at IS NULL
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
                    SELECT section FROM students WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND technology_id IN ($tech_ph) AND section != '' AND section IS NOT NULL
                    UNION
                    SELECT section FROM subjects WHERE institution_id = ? AND technology_id IN ($tech_ph) AND section != '' AND section IS NOT NULL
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

        $sectionClasses = [];
        $configured_sections = $this->conn->prepare("SELECT DISTINCT class_name, section FROM academic_class_sections WHERE institution_id = ? AND is_active = 1 AND section != '' ORDER BY section");
        $configured_sections->bind_param('i', $this->institution_id);
        $configured_sections->execute();
        foreach ($configured_sections->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $all_sections[] = $row['section'];
            $sectionClasses[$row['section']][] = $row['class_name'];
        }
        $configured_sections->close();
        $all_sections = array_values(array_unique($all_sections));
        natsort($all_sections);
        $all_sections = array_values($all_sections);

        // Get unique classes from students
        $classes = [];
        if ($is_restricted_role) {
            $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
            $c_stmt = $this->conn->prepare("SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND (session_id = ? OR ? = -1) AND status='active' AND technology_id IN ($tech_ph) ORDER BY class_name");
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
            $s_classes_sql .= " AND technology_id IN ($tech_ph)";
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

        $configured_class_names = [];
        $configured_classes = $this->conn->prepare("
            SELECT class_name FROM academic_classes WHERE institution_id = ? AND is_active = 1 AND class_name != ''
            UNION
            SELECT class_name FROM academic_class_sections WHERE institution_id = ? AND is_active = 1 AND class_name != ''
        ");
        $configured_classes->bind_param('ii', $this->institution_id, $this->institution_id);
        $configured_classes->execute();
        foreach ($configured_classes->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $configured_class_names[] = trim((string)$row['class_name']);
        }
        $configured_classes->close();

        $all_classes = $configured_class_names !== []
            ? array_unique($configured_class_names)
            : array_unique(array_merge($classes, $s_classes));
        natsort($all_classes);
        $all_classes = array_values($all_classes);

        return [
            'all_technologies'   => $all_technologies,
            'all_sections'       => $all_sections,
            'section_classes'    => $sectionClasses,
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

        $query = "SELECT s.*, t.name as tech_name, t.code as tech_code, d.name as dept_name,
                  u.name as teacher_name, u.email as teacher_email,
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
            $query .= " AND s.technology_id IN ($tech_ph)";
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
            $query .= " AND (s.section = ? OR COALESCE(s.section, '') = '')";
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
        if (!$subjects || !empty($filters['export'])) return $subjects;

        // Count only teaching periods in this session and in the visible mappings.
        $byClass = $bySubject = [];
        $configured = $this->conn->prepare("SELECT class_name, section FROM academic_class_sections
            WHERE institution_id=? AND is_active=1 AND section<>'' ORDER BY section");
        $configured->execute([$this->institution_id]);
        foreach ($configured->get_result() as $entry) {
            $byClass[$entry['class_name']][] = $entry['section'];
        }
        $configured->close();
        $ids = array_column($subjects, 'id');
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $slots = $this->conn->prepare("SELECT subject_id, section, COUNT(*) AS periods FROM timetables
            WHERE institution_id=? AND session_id=? AND is_break=0 AND subject_id IN ($placeholders)
            GROUP BY subject_id, section");
        $slots->execute([$this->institution_id, $this->active_session_id, ...$ids]);
        foreach ($slots->get_result() as $slot) {
            $bySubject[$slot['subject_id']][$slot['section']] = (int)$slot['periods'];
        }
        $slots->close();
        foreach ($subjects as &$subject) {
            $sections = $byClass[$subject['class_name']] ?? [];
            $section = trim((string)$subject['section']);
            if ($section === '') $section = $section_filter;
            if ($section !== '') $sections = [$section];
            $subject['schedule'] = $this->active_session_id <= 0
                ? ['complete'=>false, 'label'=>'Select a session']
                : self::subjectProgress((int)$subject['weekly_periods'], $sections,
                $bySubject[$subject['id']] ?? []);
        }
        unset($subject);
        return $subjects;
    }

    public static function subjectProgress(int $required, array $sections, array $slots): array {
        $shared = $slots[''] ?? 0;
        unset($slots['']);
        if (!$sections) $sections = array_keys($slots) ?: [''];
        $counts = [];
        $details = [];
        foreach ($sections as $section) {
            $count = $shared + ($slots[$section] ?? 0);
            $counts[] = $count;
            $details[] = ($section === '' ? '' : $section . ' ') . $count . ($required > 0 ? '/' . $required : '');
        }
        $min = min($counts);
        $max = max($counts);
        if ($max === 0) return ['complete'=>false, 'label'=>'Unscheduled'];
        if (!$required) $state = 'Target unset';
        elseif ($max > $required) $state = 'Overallocated';
        elseif ($min < $required) $state = 'Partial';
        else $state = 'Scheduled';
        return ['complete'=>$state === 'Scheduled', 'label'=>$state . ' · ' . implode(', ', $details)];
    }

    public function summarizeSubjects(array $subjects): array {
        $scheduled = 0;
        $assigned = 0;

        foreach ($subjects as $subject) {
            $scheduled += (int)($subject['schedule']['complete'] ?? false);
            $assigned += (int)($subject['teacher_id'] ?? 0) > 0 ? 1 : 0;
        }

        $total = count($subjects);
        return [
            'total' => $total,
            'scheduled' => $scheduled,
            'assigned' => $assigned,
            'unscheduled' => $total - $scheduled,
        ];
    }

    public static function writeSubjectsCsv($stream, array $subjects): void {
        require_once __DIR__ . '/security.php';
        $columns = [
            'Subject' => 'subject_name', 'Code' => 'code', 'Class' => 'class_name',
            'Section' => 'section', 'Program' => 'tech_name', 'Program Code' => 'tech_code',
            'Type' => 'subject_type', 'Credit Hours' => 'credit_hours',
            'Weekly Periods' => 'weekly_periods', 'Teacher Email' => 'teacher_email',
        ];
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, array_keys($columns), ',', '"', '');
        foreach ($subjects as $subject) {
            $row = [];
            foreach ($columns as $key) {
                $value = trim((string)($subject[$key] ?? ''));
                // Preserve literal apostrophes that resemble a spreadsheet safety prefix.
                $row[] = preg_match("/^'+[=+@-]/", $value) ? "'" . $value : sanitizeCsvCell($value);
            }
            fputcsv($stream, $row, ',', '"', '');
        }
    }

    /** Read-only plan shared by the preview and the final, revalidated import. */
    public function previewSubjectsCsv(array $file, bool $is_restricted_role, array $user_tech_ids, bool $lockMappings = false): array {
        if ($is_restricted_role && empty($user_tech_ids)) {
            return ['status' => 'error', 'message' => 'You are not authorized to import subjects (no program assigned).'];
        }
        require_once __DIR__ . '/security.php';
        $validation = validateUploadedFile($file, ['csv'], 2 * 1024 * 1024);
        if (!$validation['valid']) return ['status' => 'error', 'message' => $validation['error']];
        $handle = fopen($file['tmp_name'], 'r');
        if (!$handle) return ['status' => 'error', 'message' => 'Unable to read the CSV file.'];
        if (fread($handle, 3) !== "\xEF\xBB\xBF") rewind($handle);
        $header = fgetcsv($handle, 0, ',', '"', '');
        if (!$header) { fclose($handle); return ['status' => 'error', 'message' => 'CSV header is missing.']; }
        $map = [];
        foreach ($header as $index => $name) $map[strtolower(trim((string)$name, " \t\n\r\0\x0B\xEF\xBB\xBF"))] = $index;
        if (count($map) !== count($header)) {
            fclose($handle);
            return ['status' => 'error', 'message' => 'Each CSV column needs a unique heading.'];
        }
        foreach (['subject', 'class'] as $required) {
            if (!isset($map[$required])) { fclose($handle); return ['status' => 'error', 'message' => "CSV column '$required' is required."]; }
        }

        $valid_technologies = [];
        $technology_keys = [];
        $registerTechnologyKey = static function(array &$keys, string $key, int $technologyId): void {
            $key = strtolower(trim($key));
            if ($key === '') return;
            $keys[$key] = isset($keys[$key]) && $keys[$key] !== $technologyId ? 0 : $technologyId;
        };
        $result = $this->conn->prepare("SELECT t.id, t.name, t.code FROM technologies t JOIN departments d ON d.id = t.dept_id AND t.archived_at IS NULL AND d.archived_at IS NULL WHERE d.institution_id = ?");
        $result->bind_param('i', $this->institution_id); $result->execute();
        foreach ($result->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $technologyId = (int)$row['id'];
            $valid_technologies[$technologyId] = $row['name'];
            $registerTechnologyKey($technology_keys, (string)$row['name'], $technologyId);
            $registerTechnologyKey($technology_keys, (string)($row['code'] ?? ''), $technologyId);
        }
        $result->close();
        $valid_teachers = [];
        $teacher_emails = [];
        foreach ($this->getSubjectTeachers($is_restricted_role, $user_tech_ids) as $row) {
            $teacherId = (int)$row['id'];
            $valid_teachers[$teacherId] = $row['name'];
            if (trim((string)($row['email'] ?? '')) !== '') {
                $teacher_emails[strtolower(trim((string)$row['email']))] = $teacherId;
            }
        }

        $exists = $this->conn->prepare("SELECT id, catalog_id, is_archived, code, subject_type, credit_hours, weekly_periods, teacher_id
            FROM subjects WHERE institution_id = ? AND class_name = ? AND COALESCE(section, '') = ?
            AND COALESCE(technology_id, 0) = COALESCE(?, 0) AND subject_name = ? LIMIT 2" . ($lockMappings ? " FOR UPDATE" : ""));
        $catalogByName = $codeOwners = $scopeCodes = $similarNames = [];
        // Use punctuation folding for review only. Preserve distinct official identities.
        $nameHint = static fn(string $value): string => preg_replace('/[\p{Pd}\s]+/u', '', mb_strtolower($value)) ?? '';
        $scopeLookup = $this->conn->prepare("SELECT id, code FROM subjects WHERE institution_id=? AND class_name=?
            AND COALESCE(section,'')=? AND COALESCE(technology_id,0)=COALESCE(?,0) AND code IS NOT NULL"
            . ($lockMappings ? " FOR UPDATE" : ""));
        foreach ($this->getSubjectCatalog(true) as $entry) {
            $catalogByName[mb_strtolower($entry['subject_name'])] = $entry;
            $similarNames[$nameHint($entry['subject_name'])] = $entry['subject_name'];
        }
        $classService = new AcademicClassService($this->conn, $this->institution_id);
        $row_number = 1; $rows = []; $errors = []; $seen = []; $classes = [];
        $sections = $teacherScope = $signatures = [];
        $row_limit_reached = false;
        $processed = 0;
        while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $row_number++;
            if ($row === [null]) continue;
            if (++$processed > 500) { $row_limit_reached = true; break; }
            $get = static function(string $column) use ($map, $row): string {
                $value = isset($map[$column]) ? trim((string)($row[$map[$column]] ?? '')) : '';
                return preg_match("/^'+[=+@-]/", $value) ? substr($value, 1) : $value;
            };
            $name = $get('subject'); $class = $get('class'); $section = $get('section');
            $code = strtoupper($get('code')); $type = strtolower($get('type') ?: 'theory');
            $rows[$row_number] = [
                'line' => $row_number, 'name' => $name, 'code' => $code, 'class' => $class, 'section' => $section,
                'program' => $get('program code') ?: ($get('program') ?: $get('program id')),
                'teacher' => $get('teacher email') ?: $get('teacher id'), 'type' => $type,
                'credits' => $get('credit hours'), 'periods' => $get('weekly periods'),
            ];
            if (count($row) > count($header)) { $errors[$row_number] = 'Extra columns. Check commas and quotes.'; continue; }
            if (mb_strlen($name) > 100 || mb_strlen($class) > 50 || mb_strlen($section) > 50 || strlen($code) > 20) {
                $errors[$row_number] = "subject, class, section or code exceeds its maximum length"; continue;
            }
            $programKey = strtolower($get('program code') ?: $get('program'));
            $technology = $programKey !== ''
                ? ($technology_keys[$programKey] ?? null)
                : ($get('program id') === '' ? null : (int)$get('program id'));
            $teacherEmail = strtolower($get('teacher email'));
            $teacher = $teacherEmail !== ''
                ? ($teacher_emails[$teacherEmail] ?? null)
                : ($get('teacher id') === '' ? null : (int)$get('teacher id'));
            foreach (['credit hours', 'weekly periods', 'program id', 'teacher id'] as $numeric) {
                if ($get($numeric) !== '' && (!ctype_digit($get($numeric)) || (int)$get($numeric) < 1)) {
                    $errors[$row_number] = "invalid $numeric. Enter a positive whole number.";
                    continue 2;
                }
            }
            $credits = $get('credit hours') === '' ? null : (int)$get('credit hours');
            $periods = $get('weekly periods') === '' ? null : (int)$get('weekly periods');
            if ($name === '' || $class === '') { $errors[$row_number] = "subject and class are required"; continue; }
            $classResolution = $classes[$class] ??= $classService->resolveForWrite($class);
            if (!$classResolution['valid']) { $errors[$row_number] = "" . $classResolution['message']; continue; }
            $class = $classResolution['class_name'];
            if (!self::validSubjectCode($code)) { $errors[$row_number] = "invalid code. Use letters, numbers, spaces, slashes or hyphens."; continue; }
            if (!in_array($type, ['theory', 'practical', 'both'], true)) { $errors[$row_number] = "invalid type"; continue; }
            if (($programKey !== '' && !$technology) || ($technology && !isset($valid_technologies[$technology])) || ($is_restricted_role && (!$technology || !in_array($technology, $user_tech_ids, true)))) { $errors[$row_number] = "invalid program. Check Program Code and your assigned programs."; continue; }
            if (($teacherEmail !== '' && !$teacher) || ($teacher && !isset($valid_teachers[$teacher]))) { $errors[$row_number] = "invalid teacher"; continue; }
            if ($section !== '' && !in_array($section, $sections[$class] ??= $this->subjectSections($class), true)) {
                $errors[$row_number] = "Section $section is not configured for $class.";
                continue;
            }
            if ($teacher && !($teacherScope[$technology][$teacher] ??= $this->isTeacherPermittedForUser($teacher, $is_restricted_role, $user_tech_ids, (int)$technology))) {
                $errors[$row_number] = 'Choose an active teacher assigned to this program.';
                continue;
            }
            if (($credits !== null && ($credits < 1 || $credits > 20)) || ($periods !== null && ($periods < 1 || $periods > 30))) { $errors[$row_number] = "hours/periods out of range"; continue; }
            $key = mb_strtolower($name);
            $mapping = serialize([$key, $class, mb_strtolower($section), $technology]);
            $signature = [$code, $get('type'), $credits, $periods, $teacher];
            if (isset($seen[$mapping])) {
                $first = $seen[$mapping];
                if ($signatures[$mapping] !== $signature) {
                    $errors[$row_number] = "Conflicting teaching details or code for row $first. Keep one version and scan again.";
                    $errors[$first] = "Conflicting mapping on row $row_number. Keep one version and scan again.";
                } else {
                    $rows[$row_number] += ['status'=>'duplicate', 'note'=>"Repeated mapping from row $first. Keep one copy in the CSV."];
                }
                continue;
            }
            $exists->bind_param('issis', $this->institution_id, $class, $section, $technology, $name);
            $exists->execute();
            $rows[$row_number]['class'] = $class;
            $rows[$row_number]['program'] = $valid_technologies[$technology] ?? '';
            $rows[$row_number]['teacher'] = $valid_teachers[$teacher] ?? '';
            $matches = $exists->get_result()->fetch_all(MYSQLI_ASSOC);
            if (count($matches) > 1) { $errors[$row_number] = 'Multiple mappings match. Resolve duplicates first.'; continue; }
            $existing = $matches[0] ?? null;
            $catalog = $catalogByName[$key] ?? null;
            if (!$catalog && !$existing && $is_restricted_role) { $errors[$row_number] = 'Choose an existing catalog subject.'; continue; }
            if (!empty($catalog['is_archived']) || !empty($existing['is_archived'])) { $errors[$row_number] = 'Restore the archived subject first.'; continue; }

            // Blank CSV fields retain saved mapping values, then fall back to catalog defaults for new rows.
            $target = $rows[$row_number];
            $changes = [];
            if ($existing) {
                $oldTeacher = (int)$existing['teacher_id'];
                $teacher ??= $oldTeacher ?: null;
                $target['teacher'] = $valid_teachers[$teacher] ?? '';
                if ((int)$teacher !== $oldTeacher) {
                    $changes[] = 'teacher ' . ($valid_teachers[$oldTeacher] ?? 'Unassigned') . ' → ' . $target['teacher'];
                }
            }
            foreach (['code'=>'code', 'type'=>'subject_type', 'credits'=>'credit_hours', 'periods'=>'weekly_periods'] as $field=>$column) {
                $old = ($existing ?? $catalog)[$column] ?? '';
                if (($field === 'type' && $get('type') === '') || $target[$field] === '') {
                    $target[$field] = $old === '' && $field === 'type' ? 'theory' : $old;
                }
                if ($existing && (string)$target[$field] !== (string)$old) {
                    $changes[] = $field . ' ' . ($old === '' ? 'blank' : $old) . ' → ' . $target[$field];
                }
            }
            $code = $target['code'];
            $codeKey = serialize([$class, mb_strtolower($section), $technology, strtoupper($code)]);
            $scopeKey = serialize([$class, mb_strtolower($section), $technology]);
            if ($code !== '' && !isset($scopeCodes[$scopeKey])) {
                $scopeLookup->execute([$this->institution_id, $class, $section, $technology]);
                $scopeCodes[$scopeKey] = [];
                foreach ($scopeLookup->get_result() as $owner) {
                    $scopeCodes[$scopeKey][strtoupper(trim($owner['code']))][] = (int)$owner['id'];
                }
            }
            $otherOwners = array_diff($scopeCodes[$scopeKey][strtoupper($code)] ?? [], [(int)($existing['id'] ?? 0)]);
            if ($code !== '' && (isset($codeOwners[$codeKey]) || $otherOwners)) {
                $errors[$row_number] = "Code $code is assigned to another subject in this program, class and section. Check the name or code.";
                continue;
            }
            $seen[$mapping] = $row_number;
            $signatures[$mapping] = $signature;
            if ($code !== '') $codeOwners[$codeKey] = true;
            if ($existing && !$changes) {
                $rows[$row_number] = $target + ['status'=>'duplicate', 'note'=>'The existing mapping already has these teaching details. Teacher unchanged.'];
                continue;
            }
            $hint = $nameHint($name);
            $similar = $similarNames[$hint] ?? null;
            $reviewName = !$existing && empty($catalog['id']) && $similar && mb_strtolower($similar) !== $key;
            if (!$catalog && !$existing) {
                $similarNames[$hint] ??= $name;
                $catalogByName[$key] = ['id'=>0, 'subject_name'=>$name, 'code'=>$code, 'subject_type'=>$target['type'],
                    'credit_hours'=>$target['credits'], 'weekly_periods'=>$target['periods']];
            }
            $target['name'] = $catalog['subject_name'] ?? $name;
            $rows[$row_number] = $target + [
                'technology_id'=>$technology, 'teacher_id'=>$teacher, 'catalog_id'=>(int)($catalog['id'] ?? 0),
                'mapping_id'=>(int)($existing['id'] ?? 0),
                'previous_teacher_id'=>(int)($existing['teacher_id'] ?? 0),
                'status'=>($existing || $reviewName) ? 'warning' : 'ready',
                'note'=>$existing ? 'Update this mapping only. ' . implode(', ', $changes) . '.'
                    : ($reviewName ? "Similar to $similar. Approve only if this should be a separate subject." : ($catalog ? 'Add mapping' : 'New catalog subject and mapping')),
            ];
        }
        fclose($handle);
        $exists->close();
        $scopeLookup->close();
        if ($row_limit_reached || !$processed) {
            return ['status'=>'error', 'message'=>$row_limit_reached
                ? 'Import stopped at the 500-row limit. Split the file and scan again.'
                : 'The file contains no subject rows. Add mappings below the header.'];
        }
        foreach ($errors as $line => $error) $rows[$line] = ['status'=>'error', 'note'=>$error] + $rows[$line];
        $counts = array_replace(['ready'=>0, 'warning'=>0, 'duplicate'=>0, 'error'=>0], array_count_values(array_column($rows, 'status')));
        $digest = hash('sha256', serialize([$this->institution_id, hash_file('sha256', $file['tmp_name']), $rows]));
        return ['status'=>'success', 'rows'=>array_values($rows), 'counts'=>$counts, 'digest'=>$digest];
    }

    public function importSubjectsCsv(array $file, string $user_email, bool $is_restricted_role, array $user_tech_ids, ?string $expectedDigest = null, bool $includeWarnings = false): array {
        $managed = $expectedDigest !== null;
        try {
            if ($managed) {
                if (!$this->conn->begin_transaction()) throw new RuntimeException('Cannot start subject import.');
                $lock = $this->conn->prepare('SELECT id FROM institutions WHERE id=? FOR UPDATE');
                $lock->bind_param('i', $this->institution_id);
                if (!$lock->execute() || !$lock->get_result()->num_rows) throw new RuntimeException('Institution unavailable.');
                $lock->close();
            }
            $plan = $this->previewSubjectsCsv($file, $is_restricted_role, $user_tech_ids, $managed);
            if ($plan['status'] !== 'success') {
                if ($managed) $this->conn->rollback();
                return $plan;
            }
            if ($managed && !hash_equals($expectedDigest, $plan['digest'])) {
                $this->conn->rollback();
                return ['status'=>'error', 'message'=>'The file or subject records changed. Scan again before importing.'];
            }
            $created = 0;
            $updated = 0;
            $skipped = $plan['counts']['duplicate'];
            $update = $this->conn->prepare("UPDATE subjects SET code=?, subject_type=?, credit_hours=?, weekly_periods=?, teacher_id=?
                WHERE institution_id=? AND id=? AND class_name=? AND COALESCE(section,'')=?
                AND COALESCE(technology_id,0)=COALESCE(?,0) AND COALESCE(is_archived,0)=0");
            $warnings = $errors = $skippedRows = [];
            $excludedWarnings = $includeWarnings ? 0 : $plan['counts']['warning'];
            $insert = $this->conn->prepare("INSERT INTO subjects (institution_id, catalog_id, technology_id, subject_name, class_name, section, code, subject_type, credit_hours, weekly_periods, teacher_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            foreach ($plan['rows'] as $row) {
                $detail = 'Row ' . $row['line'] . ': ' . $row['note'];
                if ($row['status'] === 'error') $errors[] = $detail;
                if ($row['status'] === 'warning') {
                    $warnings[] = $detail;
                    if (!$includeWarnings) $row['note'] = 'Review rows were not approved. ' . $row['note'];
                }
                if ($row['status'] !== 'ready' && !($includeWarnings && $row['status'] === 'warning')) {
                    $skippedRows[] = $row;
                    continue;
                }
                $definition = ['subject_name'=>$row['name'], 'code'=>$row['code'] === '' ? null : $row['code'], 'subject_type'=>$row['type'],
                    'credit_hours'=>$row['credits'] ?: null, 'weekly_periods'=>$row['periods'] ?: null];
                if ($row['mapping_id']) {
                    $update->execute([$definition['code'], $row['type'], $definition['credit_hours'], $definition['weekly_periods'], $row['teacher_id'],
                        $this->institution_id, $row['mapping_id'], $row['class'], $row['section'], $row['technology_id']]);
                    if ($update->affected_rows !== 1) throw new RuntimeException('Mapping changed during import.');
                    $updated++;
                    continue;
                }
                $resolved = $this->resolveSubjectCatalog($definition, !$is_restricted_role, true);
                $catalog = $resolved['catalog'] ?? [];
                if (!$catalog || !empty($catalog['is_archived'])) throw new RuntimeException('Catalog unavailable.');
                $insert->bind_param('iiisssssiii', $this->institution_id, $catalog['id'], $row['technology_id'], $row['name'],
                    $row['class'], $row['section'], $definition['code'], $row['type'], $definition['credit_hours'], $definition['weekly_periods'], $row['teacher_id']);
                if (!$insert->execute()) throw new RuntimeException('Mapping could not be saved.');
                $created++;
            }
            $insert->close();
            if (($created || $updated) && function_exists('logAdminAction')) {
                $logged = logAdminAction($this->conn, $this->institution_id, $user_email, 'SUBJECT_IMPORT', "Imported $created subjects; updated $updated mappings; skipped $skipped duplicates; " . count($errors) . " errors; $excludedWarnings excluded warnings");
                if ($managed && !$logged) throw new RuntimeException('Unable to audit import.');
            }
            if ($managed && !$this->conn->commit()) throw new RuntimeException('Unable to commit import.');
        } catch (Throwable $e) {
            if (!$managed) throw $e;
            $this->conn->rollback();
            error_log('Subject import failed, code ' . $e->getCode());
            return ['status'=>'error','message'=>'Import could not be confirmed. Check the subject list and scan again.'];
        }
        $message = "Imported $created subject" . ($created === 1 ? '' : 's') . "; skipped $skipped duplicate" . ($skipped === 1 ? '' : 's') . '.';
        if ($errors) $message .= ' ' . implode(' | ', array_slice($errors, 0, 3));
        if ($updated) $message .= " Updated $updated mappings.";
        return ['status' => $created + $updated > 0 || (($skipped + $excludedWarnings) > 0 && !$errors) ? 'success' : 'error',
            'updated' => $updated,
            'skipped_rows' => $skippedRows,
            'skipped_counts' => ['duplicate'=>$skipped, 'error'=>count($errors), 'warning'=>$excludedWarnings],
            'message' => $message, 'created' => $created, 'skipped' => $skipped, 'errors' => $errors, 'warnings' => $warnings];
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

        if ($archived && $this->active_session_id > 0) {
            $scheduled = $this->conn->prepare("SELECT COUNT(*) AS total FROM timetables WHERE institution_id = ? AND session_id = ? AND subject_id = ?");
            $scheduled->bind_param('iii', $this->institution_id, $this->active_session_id, $subject_id);
            $scheduled->execute();
            $scheduledCount = (int)($scheduled->get_result()->fetch_assoc()['total'] ?? 0);
            $scheduled->close();
            if ($scheduledCount > 0) {
                return ['status' => 'error', 'message' => "Remove this subject from the current timetable before archiving it ($scheduledCount slot" . ($scheduledCount === 1 ? '' : 's') . ').'];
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

    /** Create an unscheduled subject mapping. Timetable slots are added separately. */
    public function addSubject(int $user_id, string $user_email, array $data, bool $is_restricted_role, array $user_tech_ids): array {
        $catalog_id = (int)($data['catalog_id'] ?? 0);
        $catalog = null;
        if ($catalog_id > 0) {
            $catalog_result = $this->resolveSubjectCatalog($data, false);
            if (($catalog_result['status'] ?? '') !== 'success') return $catalog_result;
            $catalog = $catalog_result['catalog'];
        }
        $subject_name = trim((string)($catalog['subject_name'] ?? ($data['subject_name'] ?? '')));
        $class_name = trim($data['class_name'] ?? '');
        $section = trim($data['section'] ?? '');
        $code = strtoupper(trim((string)($data['code'] ?? ($catalog['code'] ?? ''))));
        $code_for_storage = $code !== '' ? $code : null;
        $subject_type = strtolower(trim((string)($data['subject_type'] ?? ($catalog['subject_type'] ?? 'theory'))));
        $credit_hours = (string)($data['credit_hours'] ?? ($catalog['credit_hours'] ?? ''));
        $weekly_periods = (string)($data['weekly_periods'] ?? ($catalog['weekly_periods'] ?? ''));
        $teacher_id = !empty($data['teacher_id']) ? (int)$data['teacher_id'] : null;
        $technology_id = !empty($data['technology_id']) ? (int)$data['technology_id'] : null;

        if (empty($subject_name) || empty($class_name)) {
            return ['status' => 'error', 'message' => 'Subject Name and Class are required.'];
        }

        $classResolution = (new AcademicClassService($this->conn, $this->institution_id))->resolveForWrite($class_name);
        if (!$classResolution['valid']) {
            return ['status' => 'error', 'message' => $classResolution['message']];
        }
        $class_name = $classResolution['class_name'];

        if (!self::validSubjectCode($code)) {
            return ['status' => 'error', 'message' => 'Use up to 20 letters, numbers, spaces, slashes or hyphens for the subject code.'];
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
            if (!$this->isTeacherPermittedForUser($teacher_id, $is_restricted_role, $user_tech_ids, (int)$technology_id)) {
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

        if ($technology_id !== null) {
            $technology_stmt = $this->conn->prepare("SELECT 1 FROM technologies t JOIN departments d ON d.id = t.dept_id AND t.archived_at IS NULL AND d.archived_at IS NULL WHERE t.id = ? AND d.institution_id = ? LIMIT 1");
            $technology_stmt->bind_param('ii', $technology_id, $this->institution_id);
            $technology_stmt->execute();
            $technology_valid = $technology_stmt->get_result()->num_rows > 0;
            $technology_stmt->close();
            if (!$technology_valid) return ['status' => 'error', 'message' => 'Choose a valid technology or program.'];
        }

        if ($section !== '' && !in_array($section, $this->subjectSections($class_name), true)) {
            return ['status'=>'error', 'message'=>'Choose a configured section for this class.'];
        }

        if ($catalog_id === 0) {
            $catalog_result = $this->resolveSubjectCatalog([
                'subject_name' => $subject_name,
                'code' => $code,
                'subject_type' => $subject_type,
                'credit_hours' => $credit_hours,
                'weekly_periods' => $weekly_periods,
            ], !$is_restricted_role, true);
            if (($catalog_result['status'] ?? '') !== 'success') return $catalog_result;
            $catalog = $catalog_result['catalog'];
            $catalog_id = (int)$catalog['id'];
            $subject_name = (string)$catalog['subject_name'];
            if (!empty($catalog['is_archived'])) return ['status'=>'error','message'=>'Restore the archived subject first.'];
            if (!isset($data['code'])) $code_for_storage = $catalog['code'];
            if (!isset($data['subject_type'])) $subject_type = $catalog['subject_type'];
            if (!isset($data['credit_hours'])) $credit_hours = $catalog['credit_hours'];
            if (!isset($data['weekly_periods'])) $weekly_periods = $catalog['weekly_periods'];
        }
        if ($this->mappingCodeTaken($code_for_storage, $class_name, $section, $technology_id)) {
            return ['status'=>'error','message'=>'This code is in use in the selected program, class and section.'];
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

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("INSERT INTO subjects (institution_id, catalog_id, subject_name, class_name, section, technology_id, code, subject_type, credit_hours, weekly_periods, teacher_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("iisssissiii", $this->institution_id, $catalog_id, $subject_name, $class_name, $section, $technology_id, $code_for_storage, $subject_type, $credit_hours, $weekly_periods, $teacher_id);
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
                $t_chk = $this->conn->prepare("SELECT t.name FROM technologies t JOIN departments d ON d.id = t.dept_id AND t.archived_at IS NULL AND d.archived_at IS NULL WHERE t.id = ? AND d.institution_id = ?");
                $t_chk->bind_param("ii", $technology_id, $this->institution_id);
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

            $this->conn->commit();
            return ['status' => 'success', 'message' => 'Subject added successfully.', 'subject_id' => $new_subject_id];
        } catch (Exception $e) {
            $this->conn->rollback();
            error_log("Subject creation exception for institution {$this->institution_id}: {$e->getMessage()}");
            return ['status' => 'error', 'message' => 'The subject could not be added. Please try again.'];
        }
    }

    /** Update a subject mapping and keep any timetable slots aligned with its section. */
    public function updateSubject(int $subject_id, string $user_email, array $data, bool $is_restricted_role = false, array $user_tech_ids = []): array {
        if ((int)($data['catalog_id'] ?? 0) > 0) {
            return $this->updateSubjectCatalogMapping($subject_id, $user_email, $data, $is_restricted_role, $user_tech_ids);
        }

        $subject_name = trim($data['subject_name'] ?? '');
        $code = strtoupper(trim($data['code'] ?? ''));
        $code_for_storage = $code !== '' ? $code : null;
        $subject_type = strtolower(trim($data['subject_type'] ?? 'theory'));
        $credit_hours = trim((string)($data['credit_hours'] ?? ''));
        $weekly_periods = trim((string)($data['weekly_periods'] ?? ''));
        $teacher_id = !empty($data['teacher_id']) ? (int)$data['teacher_id'] : null;

        if ($subject_id <= 0 || $subject_name === '') return ['status' => 'error', 'message' => 'Subject name is required.'];
        if (!self::validSubjectCode($code)) return ['status' => 'error', 'message' => 'Use up to 20 letters, numbers, spaces, slashes or hyphens for the subject code.'];
        if (!in_array($subject_type, ['theory', 'practical', 'both'], true)) return ['status' => 'error', 'message' => 'Choose a valid subject type.'];
        if (($credit_hours !== '' && (!ctype_digit($credit_hours) || (int)$credit_hours < 1 || (int)$credit_hours > 20))
            || ($weekly_periods !== '' && (!ctype_digit($weekly_periods) || (int)$weekly_periods < 1 || (int)$weekly_periods > 30))) {
            return ['status' => 'error', 'message' => 'Credit hours or weekly periods are outside the allowed range.'];
        }
        $credit_hours = $credit_hours === '' ? null : (int)$credit_hours;
        $weekly_periods = $weekly_periods === '' ? null : (int)$weekly_periods;
        $existing = $this->conn->prepare("SELECT class_name, section, technology_id, catalog_id FROM subjects WHERE id = ? AND institution_id = ?");
        $existing->bind_param("ii", $subject_id, $this->institution_id);
        $existing->execute();
        $scope = $existing->get_result()->fetch_assoc();
        $existing->close();
        if (!$scope) return ['status' => 'error', 'message' => 'Subject not found.'];

        $section = array_key_exists('section', $data)
            ? trim((string)$data['section'])
            : (string)($scope['section'] ?? '');
        if ($section !== '') {
            $allowed_sections = $this->getSectionsForClass(
                (string)$scope['class_name'],
                $is_restricted_role,
                $user_tech_ids,
                (int)($scope['technology_id'] ?? 0)
            );
            if (!in_array($section, $allowed_sections, true)) {
                return ['status' => 'error', 'message' => 'Choose a valid section for this class and technology.'];
            }
        }

        if ($teacher_id && !$this->isTeacherPermittedForUser($teacher_id, $is_restricted_role, $user_tech_ids, (int)($scope['technology_id'] ?? 0))) {
            return ['status' => 'error', 'message' => 'Choose an active teacher assigned to this subject program.'];
        }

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
        $technology_id = (int)($scope['technology_id'] ?? 0);
        $duplicate->bind_param("issssiii", $this->institution_id, $scope['class_name'], $subject_name, $section, $section, $technology_id, $technology_id, $subject_id);
        $duplicate->execute();
        $is_duplicate = $duplicate->get_result()->num_rows > 0;
        $duplicate->close();
        if ($is_duplicate) return ['status' => 'error', 'message' => 'A subject with this name already exists in the same scope.'];

        if ($section !== '' && !in_array($section, $this->subjectSections($scope['class_name']), true)) {
            return ['status'=>'error', 'message'=>'Choose a configured section for this class.'];
        }
        if ($section !== (string)($scope['section'] ?? '')) {
            $linkedSlots = $this->countSubjectTimetableSlots($subject_id);
            if ($linkedSlots > 0) {
                return [
                    'status' => 'error',
                    'message' => "This subject has {$linkedSlots} timetable slot(s). Move or remove those slots before changing its section.",
                    'affected_slots' => $linkedSlots,
                ];
            }
        }

        if ($this->mappingCodeTaken($code_for_storage, $scope['class_name'], $section, $technology_id, $subject_id)) {
            return ['status'=>'error','message'=>'This code is in use in the selected program, class and section.'];
        }

        $this->conn->begin_transaction();
        try {
            // A legacy name edit relinks just this mapping, never renames shared subjects.
            $resolved = $this->resolveSubjectCatalog($data, !$is_restricted_role, true);
            $catalog = $resolved['catalog'] ?? null;
            if (!$catalog || !empty($catalog['is_archived'])) {
                $this->conn->rollback();
                return ['status'=>'error', 'message'=>'Choose an active catalog subject.'];
            }
            $stmt = $this->conn->prepare("UPDATE subjects SET catalog_id=?, subject_name=?, code=?, subject_type=?, credit_hours=?, weekly_periods=?, teacher_id=?, section=? WHERE id=? AND institution_id=?");
            if (!$stmt->execute([$catalog['id'], $catalog['subject_name'], $code_for_storage, $subject_type, $credit_hours, $weekly_periods, $teacher_id, $section, $subject_id, $this->institution_id])) throw new RuntimeException($stmt->error);
            $stmt->close();
            $this->conn->commit();
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log("Subject update exception for institution {$this->institution_id}, subject {$subject_id}: {$e->getMessage()}");
            return ['status' => 'error', 'message' => 'Unable to update the subject.'];
        }

        if (function_exists('logAdminAction')) {
            logAdminAction($this->conn, $this->institution_id, $user_email, 'SUBJECT_UPDATE', "Updated subject: $subject_name (ID: $subject_id)" . ($code !== '' ? " [Code: $code]" : '') . ($teacher_id ? " [Teacher ID: $teacher_id]" : ' [Teacher: unassigned]'));
        }
        return ['status' => 'success', 'message' => 'Subject updated successfully.'];
    }

    private function updateSubjectCatalogMapping(int $subject_id, string $user_email, array $data, bool $is_restricted_role, array $user_tech_ids): array {
        if ($subject_id <= 0) return ['status' => 'error', 'message' => 'Invalid subject ID.'];

        $catalog_result = $this->resolveSubjectCatalog($data, false);
        if (($catalog_result['status'] ?? '') !== 'success') return $catalog_result;
        $catalog = $catalog_result['catalog'];
        $catalog_id = (int)$catalog['id'];
        $class_name = trim((string)($data['class_name'] ?? ''));
        $section = trim((string)($data['section'] ?? ''));
        $technology_id = !empty($data['technology_id']) ? (int)$data['technology_id'] : null;
        $teacher_id = !empty($data['teacher_id']) ? (int)$data['teacher_id'] : null;

        $existing_stmt = $this->conn->prepare("SELECT catalog_id, code, subject_type, credit_hours, weekly_periods, class_name, COALESCE(section, '') AS section, technology_id FROM subjects WHERE id = ? AND institution_id = ? LIMIT 1");
        $existing_stmt->bind_param('ii', $subject_id, $this->institution_id);
        $existing_stmt->execute();
        $existing = $existing_stmt->get_result()->fetch_assoc();
        $existing_stmt->close();
        if (!$existing) return ['status' => 'error', 'message' => 'Subject not found.'];

        $classResolution = (new AcademicClassService($this->conn, $this->institution_id))->resolveForWrite($class_name);
        if (!$classResolution['valid']) return ['status' => 'error', 'message' => $classResolution['message']];
        $class_name = $classResolution['class_name'];

        if ($technology_id !== null) {
            $technology_stmt = $this->conn->prepare("SELECT 1 FROM technologies t JOIN departments d ON d.id = t.dept_id AND t.archived_at IS NULL AND d.archived_at IS NULL WHERE t.id = ? AND d.institution_id = ? LIMIT 1");
            $technology_stmt->bind_param('ii', $technology_id, $this->institution_id);
            $technology_stmt->execute();
            $technology_valid = $technology_stmt->get_result()->num_rows > 0;
            $technology_stmt->close();
            if (!$technology_valid) return ['status' => 'error', 'message' => 'Choose a valid technology or program.'];
        }

        if ($is_restricted_role) {
            $existing_technology_id = (int)($existing['technology_id'] ?? 0);
            if ($existing_technology_id <= 0 || !in_array($existing_technology_id, $user_tech_ids, true)
                || $technology_id === null || !in_array($technology_id, $user_tech_ids, true)) {
                return ['status' => 'error', 'message' => 'Error: You are not authorized to move this subject mapping to that program.'];
            }
        }

        if ($section !== '') {
            $allowed_sections = $this->subjectSections($class_name);
            if (!in_array($section, $allowed_sections, true)) {
                return ['status' => 'error', 'message' => 'Choose a valid section for this class and technology.'];
            }
        }
        if ($teacher_id && !$this->isTeacherPermittedForUser($teacher_id, $is_restricted_role, $user_tech_ids, (int)$technology_id)) {
            return ['status' => 'error', 'message' => 'Choose an active teacher assigned to this subject program.'];
        }

        $duplicate = $this->conn->prepare("SELECT id FROM subjects WHERE institution_id = ? AND catalog_id = ? AND class_name = ? AND COALESCE(section, '') = ? AND COALESCE(technology_id, 0) = ? AND id != ? LIMIT 1");
        $technology_value = (int)$technology_id;
        $duplicate->bind_param('iissii', $this->institution_id, $catalog_id, $class_name, $section, $technology_value, $subject_id);
        $duplicate->execute();
        $is_duplicate = $duplicate->get_result()->num_rows > 0;
        $duplicate->close();
        if ($is_duplicate) return ['status' => 'error', 'message' => 'This catalog subject already exists in the selected academic scope.'];

        $scopeChanged = strcasecmp($class_name, (string)$existing['class_name']) !== 0
            || strcasecmp($section, (string)$existing['section']) !== 0
            || (int)$technology_id !== (int)($existing['technology_id'] ?? 0);
        if ($scopeChanged) {
            $linkedSlots = $this->countSubjectTimetableSlots($subject_id);
            if ($linkedSlots > 0) {
                return [
                    'status' => 'error',
                    'message' => "This subject has {$linkedSlots} timetable slot(s). Move or remove those slots before changing its class, section, or technology.",
                    'affected_slots' => $linkedSlots,
                ];
            }
        }

        $subject_name = (string)$catalog['subject_name'];
        $defaults = (int)$existing['catalog_id'] === $catalog_id ? $existing : $catalog;
        $code = strtoupper(trim((string)($data['code'] ?? $defaults['code'])));
        $subject_type = strtolower(trim((string)($data['subject_type'] ?? $defaults['subject_type'])));
        $credit_hours = trim((string)($data['credit_hours'] ?? $defaults['credit_hours']));
        $weekly_periods = trim((string)($data['weekly_periods'] ?? $defaults['weekly_periods']));
        if (!self::validSubjectCode($code) || !in_array($subject_type, ['theory','practical','both'], true)
            || ($credit_hours !== '' && (!ctype_digit($credit_hours) || $credit_hours < 1 || $credit_hours > 20))
            || ($weekly_periods !== '' && (!ctype_digit($weekly_periods) || $weekly_periods < 1 || $weekly_periods > 30))) {
            return ['status'=>'error','message'=>'Check the subject code, type, credits (1–20) and weekly periods (1–30).'];
        }
        if ($this->mappingCodeTaken($code, $class_name, $section, $technology_id, $subject_id)) {
            return ['status'=>'error','message'=>'This code is in use in the selected program, class and section.'];
        }
        $code = $code === '' ? null : $code;
        $credit_hours = $credit_hours === '' ? null : (int)$credit_hours;
        $weekly_periods = $weekly_periods === '' ? null : (int)$weekly_periods;

        $this->conn->begin_transaction();
        try {
            $subject_update = $this->conn->prepare("UPDATE subjects SET catalog_id = ?, subject_name = ?, code = ?, subject_type = ?, credit_hours = ?, weekly_periods = ?, teacher_id = ?, class_name = ?, section = ?, technology_id = ? WHERE id = ? AND institution_id = ?");
            $subject_update->bind_param('isssiiissiii', $catalog_id, $subject_name, $code, $subject_type, $credit_hours, $weekly_periods, $teacher_id, $class_name, $section, $technology_id, $subject_id, $this->institution_id);
            if (!$subject_update->execute()) throw new RuntimeException($subject_update->error);
            $subject_update->close();

            $this->conn->commit();
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log("Subject mapping update exception for institution {$this->institution_id}, subject {$subject_id}: {$e->getMessage()}");
            return ['status' => 'error', 'message' => 'Unable to update the academic subject mapping.'];
        }

        if (function_exists('logAdminAction')) {
            logAdminAction($this->conn, $this->institution_id, $user_email, 'SUBJECT_UPDATE', "Updated academic subject mapping: {$subject_name} (ID: {$subject_id})");
        }
        return ['status' => 'success', 'message' => 'Academic subject updated successfully.'];
    }

    private function countSubjectTimetableSlots(int $subjectId): int {
        $stmt = $this->conn->prepare('SELECT COUNT(*) AS total FROM timetables WHERE institution_id = ? AND subject_id = ?');
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param('ii', $this->institution_id, $subjectId);
        $stmt->execute();
        $total = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $stmt->close();
        return $total;
    }

    /** Legacy callers must use the reversible, scope-checked archive operation. */
    public function deleteSubject(int $subject_id, string $user_email, bool $is_restricted_role = false, array $user_tech_ids = []): array {
        return ['status'=>'error', 'message'=>'Permanent deletion is disabled. Archive the mapping to preserve academic history.'];
    }

    public function forceDeleteSubject(int $subject_id, string $user_email, bool $is_restricted_role = false, array $user_tech_ids = []): array {
        return $this->deleteSubject($subject_id, $user_email, $is_restricted_role, $user_tech_ids);
    }

    // =========================================================================
    // CLASS & SECTION MANAGEMENT OPERATIONS
    // =========================================================================

    /**
     * Get full overview of registered classes, sections, and counters for Manage Classes view.
     */
    public function getClassManagementOverview(?array $allowedTechnologyIds = null): array {
        require_once __DIR__ . '/LifecycleFeature.php';

        $restricted = $allowedTechnologyIds !== null;
        $allowedTechnologyIds = array_values(array_unique(array_filter(array_map('intval', $allowedTechnologyIds ?? []), static fn(int $id): bool => $id > 0)));
        $scopeSql = $restricted
            ? ($allowedTechnologyIds ? ' AND technology_id IN (' . implode(',', array_fill(0, count($allowedTechnologyIds), '?')) . ')' : ' AND 1 = 0')
            : '';

        if (LifecycleFeature::isAvailable($this->conn) && $this->active_session_id > 0) {
            $activeRosterSql = "
                SELECT sa.student_id AS id, sa.class_name, sa.section, sa.technology_id
                FROM student_admissions sa
                JOIN students s
                  ON s.id = sa.student_id
                 AND s.institution_id = sa.institution_id
                WHERE sa.institution_id = ?
                  AND sa.academic_session_id = ?
                  AND sa.status = 'active'
                UNION ALL
                SELECT s.id, s.class_name, s.section, s.technology_id
                FROM students s
                LEFT JOIN student_admissions sa
                  ON sa.student_id = s.id
                 AND sa.institution_id = s.institution_id
                 AND sa.academic_session_id = ?
                WHERE s.institution_id = ?
                  AND s.session_id = ?
                  AND s.status = 'active'
                  AND sa.id IS NULL
            ";
            $activeRosterTypes = 'iiiii';
            $activeRosterParams = [
                $this->institution_id,
                $this->active_session_id,
                $this->active_session_id,
                $this->institution_id,
                $this->active_session_id,
            ];
        } else {
            $activeRosterSql = "
                SELECT id, class_name, section, technology_id
                FROM students
                WHERE institution_id = ?
                  AND status = 'active'
            ";
            $activeRosterTypes = 'i';
            $activeRosterParams = [$this->institution_id];
        }

        $activeRosterSql = 'SELECT * FROM (' . $activeRosterSql . ') roster WHERE 1 = 1' . $scopeSql;
        if ($restricted && $allowedTechnologyIds) {
            $activeRosterTypes .= str_repeat('i', count($allowedTechnologyIds));
            array_push($activeRosterParams, ...$allowedTechnologyIds);
        }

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
        $stmt_stats = $this->conn->prepare("SELECT COUNT(*) AS cnt FROM ({$activeRosterSql}) active_roster");
        if ($stmt_stats) {
            $stmt_stats->bind_param($activeRosterTypes, ...$activeRosterParams);
            $stmt_stats->execute();
            $total_students = (int)($stmt_stats->get_result()->fetch_assoc()['cnt'] ?? 0);
            $stmt_stats->close();
        }

        $total_subjects = 0;
        $stmt_sub = $this->conn->prepare("SELECT COUNT(*) as cnt FROM subjects WHERE institution_id = ? AND COALESCE(is_archived, 0) = 0{$scopeSql}");
        if ($stmt_sub) {
            $subjectParams = [$this->institution_id, ...($restricted && $allowedTechnologyIds ? $allowedTechnologyIds : [])];
            $stmt_sub->bind_param('i' . ($restricted ? str_repeat('i', count($allowedTechnologyIds)) : ''), ...$subjectParams);
            $stmt_sub->execute();
            $total_subjects = (int)($stmt_sub->get_result()->fetch_assoc()['cnt'] ?? 0);
            $stmt_sub->close();
        }

        // Count students per class
        $class_student_counts = [];
        $stmt_csc = $this->conn->prepare("SELECT class_name, COUNT(*) AS cnt FROM ({$activeRosterSql}) active_roster WHERE class_name != '' AND class_name IS NOT NULL GROUP BY class_name");
        if ($stmt_csc) {
            $stmt_csc->bind_param($activeRosterTypes, ...$activeRosterParams);
            $stmt_csc->execute();
            $res_csc = $stmt_csc->get_result();
            while ($row = $res_csc->fetch_assoc()) {
                $class_student_counts[trim($row['class_name'])] = (int)$row['cnt'];
            }
            $stmt_csc->close();
        }

        // Count students per section
        $section_student_counts = [];
        $stmt_ssc = $this->conn->prepare("SELECT section, COUNT(*) AS cnt FROM ({$activeRosterSql}) active_roster WHERE section != '' AND section IS NOT NULL GROUP BY section");
        if ($stmt_ssc) {
            $stmt_ssc->bind_param($activeRosterTypes, ...$activeRosterParams);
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
                FROM ({$activeRosterSql}) active_roster
                WHERE 1 = 1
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
            $classSectionTypes = $activeRosterTypes . 'iiii';
            $classSectionParams = array_merge(
                $activeRosterParams,
                [$this->institution_id, $this->institution_id, $this->active_session_id, $this->active_session_id]
            );
            $stmt_cs->bind_param($classSectionTypes, ...$classSectionParams);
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

        if ($class_name === '' || $section === '') {
            return ['status' => 'error', 'message' => 'Class and section are required.'];
        }
        if ($academic_year_no === null || $academic_year_no < 1) {
            return ['status' => 'error', 'message' => 'Academic year number is required.'];
        }
        $academic_year_no = min($academic_year_no, 20);

        $existing = $this->conn->prepare('SELECT academic_year_no FROM academic_classes WHERE institution_id = ? AND class_name = ? LIMIT 1');
        if (!$existing) {
            return ['status' => 'error', 'message' => 'Class setup could not be verified.'];
        }
        $existing->bind_param('is', $this->institution_id, $class_name);
        $existing->execute();
        $existingYear = $existing->get_result()->fetch_assoc()['academic_year_no'] ?? null;
        $existing->close();
        if ($existingYear !== null && (int)$existingYear !== $academic_year_no) {
            return ['status' => 'error', 'message' => "{$class_name} is already configured as academic year " . (int)$existingYear . '.'];
        }

        $this->conn->begin_transaction();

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

        $this->conn->commit();

        $message = "Class '$class_name' with section '$section' is ready for student enrollment.";
        return ['status' => 'success', 'message' => $message, 'assigned_students' => 0];
    }

    /**
     * Remove a configured class if it is not used by active students.
     */
    public function removeClassSetup(string $class_name): array {
        $class_name = trim($class_name);
        if ($class_name === '') {
            return ['status' => 'error', 'message' => 'Class name is required.'];
        }

        $dependencies = $this->getClassSetupDependencies($class_name);
        if (array_sum($dependencies) > 0) {
            return [
                'status' => 'error',
                'message' => "Cannot remove '{$class_name}' because active academic records depend on it: " . $this->formatDependencyInventory($dependencies) . '.',
                'dependencies' => $dependencies,
            ];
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

        $dependencies = $this->getClassSetupDependencies($class_name, $section);
        if (array_sum($dependencies) > 0) {
            return [
                'status' => 'error',
                'message' => "Cannot remove section '{$section}' because active academic records depend on it: " . $this->formatDependencyInventory($dependencies) . '.',
                'dependencies' => $dependencies,
            ];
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
        $stmt = $this->conn->prepare("
            SELECT COUNT(*) AS cnt FROM (
                SELECT sa.student_id
                FROM student_admissions sa
                WHERE sa.institution_id = ? AND sa.status = 'active' AND sa.class_name = ?
                UNION
                SELECT s.id
                FROM students s
                WHERE s.institution_id = ? AND s.status = 'active' AND s.class_name = ?
                  AND NOT EXISTS (
                      SELECT 1 FROM student_admissions sa
                      WHERE sa.institution_id = s.institution_id
                        AND sa.student_id = s.id
                        AND sa.status = 'active'
                  )
            ) active_students
        ");
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param("isis", $this->institution_id, $class_name, $this->institution_id, $class_name);
        $stmt->execute();
        $count = (int)($stmt->get_result()->fetch_assoc()['cnt'] ?? 0);
        $stmt->close();
        return $count;
    }

    private function countActiveStudentsForClassSection(string $class_name, string $section): int {
        $stmt = $this->conn->prepare("
            SELECT COUNT(*) AS cnt FROM (
                SELECT sa.student_id
                FROM student_admissions sa
                WHERE sa.institution_id = ? AND sa.status = 'active'
                  AND sa.class_name = ? AND sa.section = ?
                UNION
                SELECT s.id
                FROM students s
                WHERE s.institution_id = ? AND s.status = 'active'
                  AND s.class_name = ? AND s.section = ?
                  AND NOT EXISTS (
                      SELECT 1 FROM student_admissions sa
                      WHERE sa.institution_id = s.institution_id
                        AND sa.student_id = s.id
                        AND sa.status = 'active'
                  )
            ) active_students
        ");
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param("ississ", $this->institution_id, $class_name, $section, $this->institution_id, $class_name, $section);
        $stmt->execute();
        $count = (int)($stmt->get_result()->fetch_assoc()['cnt'] ?? 0);
        $stmt->close();
        return $count;
    }

    private function getClassSetupDependencies(string $className, ?string $section = null): array {
        $dependencies = [
            'students' => $section === null
                ? $this->countActiveStudentsForClass($className)
                : $this->countActiveStudentsForClassSection($className, $section),
            'subjects' => 0,
            'timetable_slots' => 0,
            'attendance_sessions' => 0,
            'homework' => 0,
            'quizzes' => 0,
            'online_classes' => 0,
        ];

        $queries = [
            'subjects' => "SELECT COUNT(*) AS total FROM subjects WHERE institution_id = ? AND class_name = ? AND COALESCE(is_archived, 0) = 0",
            'timetable_slots' => "SELECT COUNT(*) AS total FROM timetables t JOIN academic_sessions s ON s.id = t.session_id AND s.institution_id = t.institution_id WHERE t.institution_id = ? AND t.class_name = ? AND (s.is_active = 1 OR s.end_date IS NULL OR s.end_date >= CURDATE())",
            'attendance_sessions' => "SELECT COUNT(*) AS total FROM attendance_sessions WHERE institution_id = ? AND class_name = ? AND expires_at > NOW()",
            'homework' => "SELECT COUNT(*) AS total FROM homework WHERE institution_id = ? AND class_name = ? AND (due_date IS NULL OR due_date >= CURDATE())",
            'quizzes' => "SELECT COUNT(*) AS total FROM quizzes WHERE institution_id = ? AND class_name = ? AND (end_time IS NULL OR end_time >= NOW())",
            'online_classes' => "SELECT COUNT(*) AS total FROM online_classes WHERE institution_id = ? AND class_name = ? AND (class_date IS NULL OR class_date >= CURDATE()) AND (status IS NULL OR status NOT IN ('completed', 'cancelled'))",
        ];

        foreach ($queries as $key => $sql) {
            if ($section !== null) {
                $sql .= " AND COALESCE(section, '') = ?";
            }
            $stmt = $this->conn->prepare($sql);
            if (!$stmt) {
                $dependencies[$key] = 1;
                continue;
            }
            if ($section === null) {
                $stmt->bind_param('is', $this->institution_id, $className);
            } else {
                $stmt->bind_param('iss', $this->institution_id, $className, $section);
            }
            if (!$stmt->execute()) {
                $dependencies[$key] = 1;
            } else {
                $dependencies[$key] = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
            }
            $stmt->close();
        }

        return $dependencies;
    }

    private function formatDependencyInventory(array $dependencies): string {
        $labels = [
            'students' => 'active student(s)',
            'subjects' => 'active subject(s)',
            'timetable_slots' => 'active/future timetable slot(s)',
            'attendance_sessions' => 'live attendance session(s)',
            'homework' => 'current or future assignments',
            'quizzes' => 'current/future quiz(zes)',
            'online_classes' => 'current/future online class(es)',
        ];
        $parts = [];
        foreach ($dependencies as $key => $count) {
            if ((int)$count > 0) {
                $parts[] = (int)$count . ' ' . ($labels[$key] ?? $key);
            }
        }
        return implode(', ', $parts);
    }

    private function getClassIdentityRegistry(): array {
        $sql = "SELECT c.table_name, c.column_name,
                       EXISTS (
                           SELECT 1 FROM information_schema.columns tenant_col
                           WHERE tenant_col.table_schema = c.table_schema
                             AND tenant_col.table_name = c.table_name
                             AND tenant_col.column_name = 'institution_id'
                       ) AS has_institution_id
                FROM information_schema.columns c
                WHERE c.table_schema = DATABASE()
                  AND c.table_name NOT LIKE '\\_backup\\_%'
                  AND c.table_name NOT IN ('academic_classes', 'academic_class_sections')
                  AND (
                      c.column_name = 'class_name'
                      OR (c.table_name = 'fee_orphan_counter_receipts' AND c.column_name = 'class')
                      OR (c.table_name = 'fee_plans' AND c.column_name = 'applies_to_class')
                      OR (c.table_name = 'announcements' AND c.column_name = 'target_class')
                      OR (c.table_name = 'student_promotion_history' AND c.column_name IN ('from_class', 'to_class'))
                  )
                ORDER BY c.table_name, c.column_name";
        $result = $this->conn->query($sql);
        if (!$result) {
            throw new RuntimeException('Unable to discover class identity references: ' . $this->conn->error);
        }
        return $result->fetch_all(MYSQLI_ASSOC);
    }

    private function renameClassReferences(string $oldName, string $newName): void {
        $registry = $this->getClassIdentityRegistry();
        foreach ($registry as $reference) {
            $table = (string)$reference['table_name'];
            $column = (string)$reference['column_name'];
            if (!preg_match('/^[a-zA-Z0-9_]+$/', $table) || !preg_match('/^[a-zA-Z0-9_]+$/', $column)) {
                throw new RuntimeException('Unsafe class identity registry entry.');
            }

            if ((int)$reference['has_institution_id'] === 1) {
                $stmt = $this->conn->prepare("UPDATE `{$table}` SET `{$column}` = ? WHERE `{$column}` = ? AND institution_id = ?");
                if (!$stmt) {
                    throw new RuntimeException("Unable to prepare class rename for {$table}.{$column}");
                }
                $stmt->bind_param('ssi', $newName, $oldName, $this->institution_id);
                if (!$stmt->execute()) {
                    throw new RuntimeException("Failed to rename class in {$table}.{$column}: " . $stmt->error);
                }
                $stmt->close();
            } elseif ($table === 'grading_scheme_assignments' && $column === 'class_name') {
                $this->executeClassRenameStatement(
                    "UPDATE grading_scheme_assignments a
                     JOIN grading_schemes gs ON gs.id = a.scheme_id AND gs.institution_id = ?
                     SET a.class_name = ? WHERE a.class_name = ?",
                    'iss',
                    [$this->institution_id, $newName, $oldName]
                );
            } else {
                throw new RuntimeException("Class identity reference {$table}.{$column} has no supported tenant scope.");
            }
        }

        foreach ($registry as $reference) {
            $table = (string)$reference['table_name'];
            $column = (string)$reference['column_name'];
            if ((int)$reference['has_institution_id'] === 1) {
                $stmt = $this->conn->prepare("SELECT COUNT(*) AS total FROM `{$table}` WHERE `{$column}` = ? AND institution_id = ?");
                $stmt->bind_param('si', $oldName, $this->institution_id);
            } else {
                $stmt = $this->conn->prepare("SELECT COUNT(*) AS total FROM grading_scheme_assignments a JOIN grading_schemes gs ON gs.id = a.scheme_id WHERE gs.institution_id = ? AND a.class_name = ?");
                $stmt->bind_param('is', $this->institution_id, $oldName);
            }
            $stmt->execute();
            $remaining = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
            $stmt->close();
            if ($remaining > 0) {
                throw new RuntimeException("Class rename verification failed for {$table}.{$column}");
            }
        }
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

        $lock_name = 'timetable_lock_' . $this->institution_id;
        $lock_stmt = $this->conn->prepare('SELECT GET_LOCK(?, 30)');
        $lock_stmt->bind_param('s', $lock_name);
        $lock_stmt->execute();
        $lock_acquired = (int)($lock_stmt->get_result()->fetch_row()[0] ?? 0) === 1;
        $lock_stmt->close();
        if (!$lock_acquired) return ['status' => 'error', 'message' => 'System is busy processing the timetable. Please wait.'];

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

            $this->renameClassReferences($old_name, $new_name);

            $this->executeClassRenameStatement(
                "UPDATE student_admissions sa
                 JOIN academic_classes ac ON ac.institution_id = sa.institution_id AND ac.class_name = ? AND ac.is_active = 1
                 SET sa.academic_class_id = ac.id
                 WHERE sa.institution_id = ? AND sa.class_name = ?",
                'sis',
                [$new_name, $this->institution_id, $new_name]
            );

            $this->executeClassRenameStatement(
                "UPDATE fee_plans SET applies_to_class = ? WHERE institution_id = ? AND applies_to_class = ?",
                'sis',
                [$new_name, $this->institution_id, $old_name]
            );

            $this->executeClassRenameStatement(
                "UPDATE grading_scheme_assignments a
                 JOIN grading_schemes gs ON gs.id = a.scheme_id AND gs.institution_id = ?
                 SET a.class_name = ?
                 WHERE a.class_name = ?",
                'iss',
                [$this->institution_id, $new_name, $old_name]
            );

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
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log("Class rename exception for institution {$this->institution_id}: {$e->getMessage()}");
            return ['status' => 'error', 'message' => 'The class could not be renamed. Please try again.'];
        } finally {
            $release = $this->conn->prepare('SELECT RELEASE_LOCK(?)');
            $release->bind_param('s', $lock_name);
            $release->execute();
            $release->close();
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

        $lock_name = 'timetable_lock_' . $this->institution_id;
        $lock_stmt = $this->conn->prepare('SELECT GET_LOCK(?, 30)');
        $lock_stmt->bind_param('s', $lock_name);
        $lock_stmt->execute();
        $lock_acquired = (int)($lock_stmt->get_result()->fetch_row()[0] ?? 0) === 1;
        $lock_stmt->close();
        if (!$lock_acquired) return ['status' => 'error', 'message' => 'System is busy processing the timetable. Please wait.'];

        $this->conn->begin_transaction();
        try {
            $this->executeClassRenameStatement(
                "INSERT INTO academic_class_sections (institution_id, class_name, section, is_active)
                 SELECT institution_id, class_name, ?, MAX(is_active)
                 FROM academic_class_sections
                 WHERE institution_id = ? AND section = ?
                 GROUP BY institution_id, class_name
                 ON DUPLICATE KEY UPDATE is_active = GREATEST(is_active, VALUES(is_active)), updated_at = CURRENT_TIMESTAMP",
                'sis',
                [$new_name, $this->institution_id, $old_name]
            );
            $this->executeClassRenameStatement(
                "UPDATE academic_class_sections
                 SET is_active = 0, updated_at = CURRENT_TIMESTAMP
                 WHERE institution_id = ? AND section = ?",
                'is',
                [$this->institution_id, $old_name]
            );

            $tables = ['students', 'student_admissions', 'subjects', 'timetables', 'attendance', 'attendance_sessions', 'homework', 'quizzes', 'online_classes'];
            foreach ($tables as $table) {
                $stmt = $this->conn->prepare("UPDATE `$table` SET section = ? WHERE section = ? AND institution_id = ?");
                if (!$stmt) throw new RuntimeException("Could not prepare section rename for {$table}.");
                $stmt->bind_param("ssi", $new_name, $old_name, $this->institution_id);
                if (!$stmt->execute()) {
                    $error = $stmt->error;
                    $stmt->close();
                    throw new RuntimeException("Could not rename section in {$table}: {$error}");
                }
                $stmt->close();
            }

            $this->conn->commit();

            if (function_exists('logAdminAction')) {
                logAdminAction($this->conn, $this->institution_id, $user_email, "SECTION_RENAME", "Renamed section '$old_name' to '$new_name' across all modules.");
            }

            return ['status' => 'success', 'message' => "Successfully renamed section '$old_name' to '$new_name' across all modules!"];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log("Section rename exception for institution {$this->institution_id}: {$e->getMessage()}");
            return ['status' => 'error', 'message' => 'The section could not be renamed. Please try again.'];
        } finally {
            $release = $this->conn->prepare('SELECT RELEASE_LOCK(?)');
            $release->bind_param('s', $lock_name);
            $release->execute();
            $release->close();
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

        if ($this->active_session_id <= 0 || !$this->getAcademicSession($this->active_session_id)) {
            return $build_empty('class', 'No Active Academic Session', $logo_type);
        }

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

        $is_restricted_role = !hasInstitutionWideAcademicScopeForRole($user_role);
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
        if ($view_mode === 'class' && $selected_technology === 0 && !empty($all_technologies)) {
            $selected_technology = (int)$all_technologies[0]['id'];
        }

        // Validate Technology scope
        if ($selected_technology > 0) {
            $allowed_technology_ids = array_map(static fn(array $technology): int => (int)$technology['id'], $all_technologies);
            if (!in_array($selected_technology, $allowed_technology_ids, true)) {
                return $build_empty($view_mode, $session_name, $logo_type, $all_classes, $all_teachers, $all_technologies);
            }
            $all_classes = $this->getClassesForTechnology($selected_technology, $all_classes);
            $all_teachers = $this->getSubjectTeachers($is_restricted_role, $user_tech_ids, $selected_technology);
        }

        // Validate view-specific selections
        if ($view_mode === 'class') {
            if (empty($selected_class) && !empty($all_classes)) {
                $selected_class = $all_classes[0];
            }
            if (!empty($selected_class) && !in_array($selected_class, $all_classes, true)) {
                return $build_empty($view_mode, $session_name, $logo_type, $all_classes, $all_teachers, $all_technologies);
            }
            $print_sections = $this->getSectionsForClass($selected_class, $is_restricted_role, $user_tech_ids, $selected_technology);
            if (!empty($print_sections) && !in_array($selected_section, $print_sections, true)) {
                $selected_section = $print_sections[0];
            }
        } elseif ($view_mode === 'teacher') {
            if ($selected_teacher <= 0 && !empty($all_teachers)) {
                $selected_teacher = (int)$all_teachers[0]['id'];
            }
            $allowed_teacher_ids = array_map(static fn(array $teacher): int => (int)$teacher['id'], $all_teachers);
            if ($selected_teacher <= 0 || !in_array($selected_teacher, $allowed_teacher_ids, true)) {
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

        $printShift = (string)($post_data['schedule_shift'] ?? '');
        if (!in_array($printShift, AcademicShiftService::names($this->conn, $this->institution_id, true), true)) $printShift = '';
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
            $sql .= " AND COALESCE(t.section, '') = ?";
            $params[] = $selected_section;
            $types .= "s";
            if ($selected_technology > 0) {
                $sql .= " AND t.technology_id = ?";
                $sql .= " AND (s.technology_id = ? OR t.subject_id IS NULL OR t.subject_id = 0)";
                $params[] = $selected_technology;
                $params[] = $selected_technology;
                $types .= "ii";
            } elseif ($is_restricted_role && !empty($user_tech_ids)) {
                $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
                $sql .= " AND t.technology_id IN ($tech_ph)";
                $sql .= " AND (s.technology_id IN ($tech_ph) OR t.subject_id IS NULL OR t.subject_id = 0)";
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
                $sql .= " AND t.technology_id = ?";
                $sql .= " AND (s.technology_id = ? OR t.subject_id IS NULL OR t.subject_id = 0)";
                $params[] = $selected_technology;
                $params[] = $selected_technology;
                $types .= "ii";
            } elseif ($is_restricted_role && !empty($user_tech_ids)) {
                $tech_ph = implode(',', array_fill(0, count($user_tech_ids), '?'));
                $sql .= " AND t.technology_id IN ($tech_ph)";
                $sql .= " AND (s.technology_id IN ($tech_ph) OR t.subject_id IS NULL OR t.subject_id = 0)";
                foreach ($user_tech_ids as $tid) { $params[] = $tid; $types .= "i"; }
                foreach ($user_tech_ids as $tid) { $params[] = $tid; $types .= "i"; }
            }
        }

        if ($printShift !== '') {
            $sql .= " AND (t.schedule_shift = '' OR t.schedule_shift = ?)";
            $params[] = $printShift;
            $types .= 's';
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
            $sub_details = ($tech_name !== '' ? "Program: $tech_name" : ($is_restricted_role ? 'All permitted programs' : 'All programs')) . " | Academic Session: " . $session_name;
        } else {
            $doc_title = "CLASS TIMETABLE";
            $target_label = "Class & Section";
            $sec_str = "Section " . $selected_section;
            $target_value = $selected_class . " (" . $sec_str . ")";
            $sub_details = (!empty($tech_name) ? "Technology: " . $tech_name . " | " : "") . "Academic Session: " . $session_name;
        }

        if ($printShift !== '') $sub_details .= ' | ' . $printShift . ' shift';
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
     * Count section enrollment and mapped subjects separately from teaching periods.
     */
    private function schedulingReadiness(string $class, string $section, int $program, array $entries): array {
        $stmt = $this->conn->prepare("SELECT COUNT(*) AS mapped, COUNT(CASE WHEN teacher_id > 0 THEN 1 END) AS assigned
            FROM subjects WHERE institution_id = ? AND technology_id <=> ? AND class_name = ?
            AND COALESCE(section, '') IN ('', ?) AND COALESCE(is_archived, 0) = 0");
        $tech = $program ?: null;
        $stmt->bind_param('iiss', $this->institution_id, $tech, $class, $section);
        $stmt->execute();
        $summary = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $stmt = $this->conn->prepare("SELECT sa.shift, COUNT(DISTINCT sa.student_id) AS enrolled FROM student_admissions sa
            JOIN students s ON s.id = sa.student_id AND s.institution_id = sa.institution_id AND s.status = 'active'
            WHERE sa.institution_id = ? AND sa.academic_session_id = ? AND sa.technology_id <=> ?
              AND sa.class_name = ? AND sa.section = ? AND sa.status = 'active' GROUP BY sa.shift ORDER BY sa.shift");
        $stmt->bind_param('iiiss', $this->institution_id, $this->active_session_id, $tech, $class, $section);
        $stmt->execute();
        $summary['shifts'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $summary['periods'] = 0;
        foreach ($entries as $slots) {
            foreach ($slots as $slot) if (!$slot['is_break']) $summary['periods']++;
        }
        return $summary;
    }

    public function getTimetableDashboardData(array $params, ?int $user_id = null, string $user_role = ''): array {
        $filterOptions = $this->getFilterOptions($user_id, $user_role);
        $classes            = $filterOptions['classes'];
        $technologies       = $filterOptions['technologies'];
        $subjects           = $filterOptions['subjects'];
        $staff              = $filterOptions['staff'];
        $is_restricted_role = $filterOptions['is_restricted_role'];
        $user_tech_ids      = $filterOptions['user_tech_ids'];
        $academic_sessions  = $this->getAcademicSessions();

        $view_mode = (string)($params['view'] ?? 'class');
        if (!in_array($view_mode, ['class', 'teacher', 'availability'], true)) {
            $view_mode = 'class';
        }
        $selected_class = $params['class'] ?? ($classes[0] ?? '');
        $selected_section = trim((string)($params['section'] ?? ''));
        $selected_teacher = (int)($params['teacher'] ?? 0);
        $selected_technology = (int)($params['technology'] ?? 0);
        if ($selected_technology === 0 && !empty($technologies)) {
            $selected_technology = (int)$technologies[0]['id'];
        }
        $selectedShift = $view_mode === 'class' ? ($params['schedule_shift'] ?? '') : '';
        if (!in_array($selectedShift, AcademicShiftService::names($this->conn, $this->institution_id, true), true)) $selectedShift = '';
        $availability_day = $params['day'] ?? date('l');
        $valid_days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        if (!in_array($availability_day, $valid_days, true)) {
            $availability_day = date('l');
        }

        $allowed_technology_ids = array_map(static fn(array $technology): int => (int)$technology['id'], $technologies);
        if ($selected_technology > 0 && !in_array($selected_technology, $allowed_technology_ids, true)) {
            $selected_technology = $allowed_technology_ids[0] ?? 0;
        }
        if ($selected_technology > 0) {
            $classes = $this->getClassesForTechnology($selected_technology, $classes);
            $staff = $this->getSubjectTeachers($is_restricted_role, $user_tech_ids, $selected_technology);
            $filterOptions['classes'] = $classes;
            $filterOptions['staff'] = $staff;
        }
        if (!in_array($selected_class, $classes, true)) {
            $selected_class = $classes[0] ?? '';
            $selected_section = '';
        }
        if ($view_mode === 'teacher') {
            $allowed_teacher_ids = array_map(static fn(array $teacher): int => (int)$teacher['id'], $staff);
            if ($selected_teacher <= 0) {
                $selected_teacher = $allowed_teacher_ids[0] ?? 0;
            } elseif (!in_array($selected_teacher, $allowed_teacher_ids, true)) {
                $selected_teacher = 0;
            }
        }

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
            $avail_entries = $this->getAvailabilityHeatmap($availability_day, $staff, $is_restricted_role, $user_tech_ids, $selected_technology);
        } elseif ($view_mode === 'class' && !empty($selected_class)) {
            $entries = $this->getClassTimetable($selected_class, $selected_section, $selected_technology, $is_restricted_role, $user_tech_ids);
            if ($selectedShift !== '') {
                foreach ($entries as $day => $slots) {
                    $entries[$day] = array_values(array_filter($slots, static fn($slot) =>
                        $slot['schedule_shift'] === '' || $slot['schedule_shift'] === $selectedShift
                    ));
                }
            }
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
            'selectedShift' => $selectedShift,
            'readiness' => $view_mode === 'class' && $this->active_session_id > 0 && in_array($selected_section, $sections, true)
                ? $this->schedulingReadiness($selected_class, $selected_section, $selected_technology, $entries) : null,
            'avail_entries'       => $avail_entries,
            'days'                => $days,
            'today_day'           => $today_day
        ];
    }

    /**
     * Retrieve weekly timetable data for student portal view
     */
    public static function getStudentPortalTimetable(mysqli $conn, int $student_id, int $institution_id, int $active_session_id): ?array {
        if ($student_id <= 0 || $institution_id <= 0 || $active_session_id <= 0) return null;

        $stmt = $conn->prepare("
            SELECT sa.class_name, COALESCE(sa.section, '') AS section,
                   sa.department_id, sa.technology_id, COALESCE(sa.shift, s.shift) AS shift
            FROM student_admissions sa
            JOIN students s
              ON s.id = sa.student_id
             AND s.institution_id = sa.institution_id
             AND s.status = 'active'
            WHERE sa.student_id = ?
              AND sa.institution_id = ?
              AND sa.academic_session_id = ?
              AND sa.status = 'active'
            ORDER BY sa.id DESC
            LIMIT 2
        ");
        if (!$stmt) return null;
        $stmt->bind_param("iii", $student_id, $institution_id, $active_session_id);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res->num_rows !== 1) {
            $stmt->close();
            return null;
        }
        $student_data = $res->fetch_assoc();
        $stmt->close();

        $my_class   = $student_data['class_name'];
        $my_section = $student_data['section'] ?? '';
        $my_tech    = (int)($student_data['technology_id'] ?? 0);
        if ($my_class === '' || $my_tech <= 0) return null;

        $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        $timetable = [];
        foreach ($days as $d) $timetable[$d] = [];

        $sql = "SELECT t.*, s.subject_name, u.name as teacher_name
                FROM timetables t
                LEFT JOIN subjects s ON t.subject_id = s.id AND s.institution_id = t.institution_id
                LEFT JOIN users u ON t.staff_id = u.id AND u.institution_id = t.institution_id
                WHERE t.institution_id = ? AND t.session_id = ? AND t.class_name = ?
                AND COALESCE(t.section, '') = ?
                AND t.technology_id = ?
                AND (t.schedule_shift = '' OR t.schedule_shift = ?)
                ORDER BY t.start_time ASC";

        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("iissis", $institution_id, $active_session_id, $my_class, $my_section, $my_tech, $student_data['shift']);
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
