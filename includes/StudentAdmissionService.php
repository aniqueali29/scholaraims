<?php
/**
 * StudentAdmissionService - Domain Service for Querying and Retrieving Student Admissions
 * ScholarAIMS Enterprise Admission Lifecycle Architecture
 */

require_once __DIR__ . '/student_security_helpers.php';
require_once __DIR__ . '/audit_helpers.php';
require_once __DIR__ . '/AcademicClassService.php';

class StudentAdmissionService {
    private mysqli $conn;
    private int $institutionId;
    private ?int $activeSessionId;

    public function __construct(mysqli $conn, int $institutionId, ?int $activeSessionId = null) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->activeSessionId = $activeSessionId;
    }

    /**
     * Get admission by ID with linked session, department, and technology names
     */
    public function getAdmission(int $admissionId): ?array {
        $stmt = $this->conn->prepare("
            SELECT sa.*, 
                   s.name AS student_name, s.father_name, s.gender, s.cnic, s.phone, s.email,
                   ses.session_name,
                   d.name AS department_name,
                   t.name AS technology_name, t.code AS technology_code
            FROM student_admissions sa
            JOIN students s ON sa.student_id = s.id AND sa.institution_id = s.institution_id
            LEFT JOIN academic_sessions ses ON sa.academic_session_id = ses.id
            LEFT JOIN departments d ON sa.department_id = d.id
            LEFT JOIN technologies t ON sa.technology_id = t.id
            WHERE sa.id = ? AND sa.institution_id = ?
            LIMIT 1
        ");
        if (!$stmt) return null;

        $stmt->bind_param("ii", $admissionId, $this->institutionId);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $res ?: null;
    }

    /**
     * Get current / active admission for a student
     */
    public function getActiveAdmissionForStudent(int $studentId): ?array {
        $stmt = $this->conn->prepare("
            SELECT sa.*, 
                   ses.session_name,
                   d.name AS department_name,
                   t.name AS technology_name, t.code AS technology_code
            FROM student_admissions sa
            LEFT JOIN academic_sessions ses ON sa.academic_session_id = ses.id
            LEFT JOIN departments d ON sa.department_id = d.id
            LEFT JOIN technologies t ON sa.technology_id = t.id
            WHERE sa.student_id = ? AND sa.institution_id = ?
            ORDER BY (sa.status = 'active') DESC, sa.id DESC
            LIMIT 1
        ");
        if (!$stmt) return null;

        $stmt->bind_param("ii", $studentId, $this->institutionId);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $res ?: null;
    }

    /**
     * Get current/relevant admission for a student within a specific academic session context
     */
    public function getCurrentAdmissionForContext(int $studentId, ?int $sessionId = null): ?array {
        if ($sessionId && $sessionId > 0) {
            $stmt = $this->conn->prepare("
                SELECT sa.*, 
                       ses.session_name,
                       d.name AS department_name,
                       t.name AS technology_name, t.code AS technology_code
                FROM student_admissions sa
                LEFT JOIN academic_sessions ses ON sa.academic_session_id = ses.id
                LEFT JOIN departments d ON sa.department_id = d.id
                LEFT JOIN technologies t ON sa.technology_id = t.id
                WHERE sa.student_id = ? AND sa.institution_id = ? AND sa.academic_session_id = ?
                ORDER BY (sa.status = 'active') DESC, sa.id DESC
                LIMIT 1
            ");
            if ($stmt) {
                $stmt->bind_param("iii", $studentId, $this->institutionId, $sessionId);
                $stmt->execute();
                $res = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($res) return $res;
            }
        }

        return ($sessionId && $sessionId > 0) ? null : $this->getActiveAdmissionForStudent($studentId);
    }

    /**
     * Get all admissions for a student (Chronological timeline)
     */
    public function getAdmissionsForStudent(int $studentId): array {
        $stmt = $this->conn->prepare("
            SELECT sa.*, 
                   ses.session_name,
                   d.name AS department_name,
                   t.name AS technology_name, t.code AS technology_code
            FROM student_admissions sa
            LEFT JOIN academic_sessions ses ON sa.academic_session_id = ses.id
            LEFT JOIN departments d ON sa.department_id = d.id
            LEFT JOIN technologies t ON sa.technology_id = t.id
            WHERE sa.student_id = ? AND sa.institution_id = ?
            ORDER BY sa.admission_date ASC, sa.id ASC
        ");
        if (!$stmt) return [];

        $stmt->bind_param("ii", $studentId, $this->institutionId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows ?: [];
    }

    /**
     * Fetch status / lifecycle history for an admission
     */
    public function getAdmissionStatusHistory(int $admissionId): array {
        $stmt = $this->conn->prepare("
            SELECT h.*, 
                   u.name AS changed_by_name,
                   ses_old.session_name AS old_session_name,
                   ses_new.session_name AS new_session_name,
                   d_old.name AS old_department_name,
                   d_new.name AS new_department_name,
                   t_old.name AS old_technology_name,
                   t_new.name AS new_technology_name
            FROM student_admission_status_history h
            LEFT JOIN users u ON h.changed_by_user_id = u.id
            LEFT JOIN academic_sessions ses_old ON h.old_session_id = ses_old.id
            LEFT JOIN academic_sessions ses_new ON h.new_session_id = ses_new.id
            LEFT JOIN departments d_old ON h.old_department_id = d_old.id
            LEFT JOIN departments d_new ON h.new_department_id = d_new.id
            LEFT JOIN technologies t_old ON h.old_technology_id = t_old.id
            LEFT JOIN technologies t_new ON h.new_technology_id = t_new.id
            WHERE h.admission_id = ? AND h.institution_id = ?
            ORDER BY h.created_at ASC, h.id ASC
        ");
        if (!$stmt) return [];

        $stmt->bind_param("ii", $admissionId, $this->institutionId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows ?: [];
    }

    /**
     * Fetch roll number history for an admission
     */
    public function getAdmissionRollHistory(int $admissionId): array {
        $stmt = $this->conn->prepare("
            SELECT rh.*, u.name AS changed_by_name
            FROM student_admission_roll_history rh
            LEFT JOIN users u ON rh.changed_by_user_id = u.id
            WHERE rh.admission_id = ? AND rh.institution_id = ?
            ORDER BY rh.created_at ASC, rh.id ASC
        ");
        if (!$stmt) return [];

        $stmt->bind_param("ii", $admissionId, $this->institutionId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows ?: [];
    }

    /**
     * Search student profiles by current OR historical roll number
     */
    public function searchByRollNumber(string $queryRoll): array {
        $cleanRoll = trim($queryRoll);
        if ($cleanRoll === '') return [];

        $likeParam = '%' . $cleanRoll . '%';
        $stmt = $this->conn->prepare("
            SELECT DISTINCT s.id AS student_id, s.name, s.father_name, s.roll_no AS current_roll_no,
                            sa.id AS admission_id, sa.roll_number AS admission_roll, sa.status AS admission_status,
                            rh.old_roll_number, rh.new_roll_number, rh.change_type, rh.reason AS roll_change_reason
            FROM students s
            LEFT JOIN student_admissions sa ON sa.student_id = s.id AND sa.institution_id = s.institution_id
            LEFT JOIN student_admission_roll_history rh ON rh.student_id = s.id AND rh.institution_id = s.institution_id
            WHERE s.institution_id = ?
              AND (
                  s.roll_no LIKE ?
                  OR sa.roll_number LIKE ?
                  OR rh.old_roll_number LIKE ?
                  OR rh.new_roll_number LIKE ?
              )
            ORDER BY s.id DESC
            LIMIT 50
        ");
        if (!$stmt) return [];

        $stmt->bind_param("issss", $this->institutionId, $likeParam, $likeParam, $likeParam, $likeParam);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        foreach ($rows as &$row) {
            $matchesCurrent = stripos((string)($row['current_roll_no'] ?? ''), $cleanRoll) !== false;
            $matchesTransferredAdmission = (string)($row['admission_status'] ?? '') === 'transferred'
                && stripos((string)($row['admission_roll'] ?? ''), $cleanRoll) !== false;
            $matchesTransferHistory = str_contains(strtolower((string)($row['change_type'] ?? '')), 'transfer')
                && stripos((string)($row['old_roll_number'] ?? ''), $cleanRoll) !== false;
            $row['roll_match_type'] = $matchesCurrent
                ? 'active_roll'
                : (($matchesTransferredAdmission || $matchesTransferHistory) ? 'transferred_roll' : 'historical_roll');
            $row['roll_match_label'] = match ($row['roll_match_type']) {
                'active_roll' => 'Active Roll',
                'transferred_roll' => 'Transferred Roll',
                default => 'Historical Roll',
            };
        }
        unset($row);
        return $rows ?: [];
    }

    /**
     * Check whether student has an active admission
     */
    public function isStudentActiveInAdmission(int $studentId): bool {
        $stmt = $this->conn->prepare("
            SELECT COUNT(*) AS active_count
            FROM student_admissions
            WHERE student_id = ? AND institution_id = ? AND status = 'active'
        ");
        if (!$stmt) return false;

        $stmt->bind_param("ii", $studentId, $this->institutionId);
        $stmt->execute();
        $count = (int)$stmt->get_result()->fetch_row()[0];
        $stmt->close();
        return $count > 0;
    }

    /**
     * Get lookup options (technologies, sessions, departments) for admissions and lifecycle operations
     */
    public function getLookupOptions(): array {
        $stmtTech = $this->conn->prepare("SELECT t.id, t.name, t.code, t.dept_id FROM technologies t JOIN departments d ON t.dept_id = d.id AND t.archived_at IS NULL AND d.archived_at IS NULL WHERE d.institution_id = ? ORDER BY t.name ASC");
        $stmtTech->bind_param("i", $this->institutionId);
        $stmtTech->execute();
        $techs = $stmtTech->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmtTech->close();

        $stmtSess = $this->conn->prepare("SELECT id, session_name, is_active FROM academic_sessions WHERE institution_id = ? ORDER BY is_active DESC, id DESC");
        $stmtSess->bind_param("i", $this->institutionId);
        $stmtSess->execute();
        $sessions = $stmtSess->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmtSess->close();

        $stmtDept = $this->conn->prepare("SELECT id, name FROM departments WHERE archived_at IS NULL AND institution_id = ? ORDER BY name ASC");
        $stmtDept->bind_param("i", $this->institutionId);
        $stmtDept->execute();
        $departments = $stmtDept->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmtDept->close();

        $classService = new AcademicClassService($this->conn, $this->institutionId);
        $classes = $classService->getActiveClasses();
        foreach ($classes as &$class) {
            $class['sections'] = $classService->getActiveSections((string)$class['class_name']);
        }
        unset($class);

        return [
            'technologies' => $techs ?: [],
            'sessions' => $sessions ?: [],
            'departments' => $departments ?: [],
            'classes' => $classes ?: []
        ];
    }
}

