<?php
/**
 * ScholarAIMS - Bulk QR & Barcode Generator Service
 * 
 * Provides business logic for the QR/Barcode generation subsystem:
 * - Dropdown data querying for departments, technologies, sessions, classes, and sections
 * - Dynamic student roster filtering with institution data isolation
 */

require_once(__DIR__ . '/app_context.php');
require_once(__DIR__ . '/AcademicClassService.php');

class QrService {

    /**
     * Fetch complete filter datasets for the QR Generator Studio.
     */
    public static function getQrGeneratorData(mysqli $conn, int $inst_id, array $institution): array {
        // Departments
        $stmtDepts = $conn->prepare("SELECT id, name FROM departments WHERE institution_id = ? ORDER BY name");
        $stmtDepts->bind_param("i", $inst_id);
        $stmtDepts->execute();
        $resDepts = $stmtDepts->get_result();
        $departments = [];
        while ($row = $resDepts->fetch_assoc()) {
            $departments[] = $row;
        }
        $stmtDepts->close();

        // Technologies (properly scoped by departments of this institution)
        $stmtTechs = $conn->prepare("SELECT t.id, t.name, t.dept_id FROM technologies t JOIN departments d ON t.dept_id = d.id WHERE d.institution_id = ? ORDER BY t.name");
        $stmtTechs->bind_param("i", $inst_id);
        $stmtTechs->execute();
        $resTechs = $stmtTechs->get_result();
        $technologies = [];
        while ($row = $resTechs->fetch_assoc()) {
            $technologies[] = $row;
        }
        $stmtTechs->close();

        // Academic Sessions
        $stmtSess = $conn->prepare("SELECT id, name FROM academic_sessions WHERE institution_id = ? ORDER BY id DESC");
        $stmtSess->bind_param("i", $inst_id);
        $stmtSess->execute();
        $resSess = $stmtSess->get_result();
        $sessions = [];
        while ($row = $resSess->fetch_assoc()) {
            $sessions[] = $row;
        }
        $stmtSess->close();

        // Distinct Classes
        $configured = (new AcademicClassService($conn, $inst_id))->getActiveClasses();
        $classes = array_column($configured, 'class_name');
        if (!$classes) {
            $stmtClasses = $conn->prepare("SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND class_name != '' ORDER BY class_name");
            $stmtClasses->bind_param('i', $inst_id);
            $stmtClasses->execute();
            $classes = array_column($stmtClasses->get_result()->fetch_all(MYSQLI_ASSOC), 'class_name');
            $stmtClasses->close();
        }

        // Distinct Sections
        $stmtSections = $conn->prepare("SELECT DISTINCT section FROM students WHERE institution_id = ? AND section != '' ORDER BY section");
        $stmtSections->bind_param("i", $inst_id);
        $stmtSections->execute();
        $resSections = $stmtSections->get_result();
        $sections = [];
        while ($row = $resSections->fetch_assoc()) {
            $sections[] = $row['section'];
        }
        $stmtSections->close();

        return [
            'departments'  => $departments,
            'technologies' => $technologies,
            'sessions'     => $sessions,
            'classes'      => $classes,
            'sections'     => $sections,
            'active_sess'  => $institution['active_session_id'] ?? 0
        ];
    }

    /**
     * Count active students matching the given cohort filters before fetching full data.
     */
    public static function countStudents(mysqli $conn, int $inst_id, array $filters): array {
        $dept_id    = (int)($filters['department_id'] ?? 0);
        $tech_id    = (int)($filters['technology_id'] ?? 0);
        $sess_id    = (int)($filters['session_id'] ?? 0);
        $class_name = trim($filters['class_name'] ?? '');
        $section    = trim($filters['section'] ?? '');

        $query = "SELECT COUNT(*) as total FROM students s WHERE s.institution_id = ? AND s.status = 'active'";
        $params = [$inst_id];
        $types  = "i";

        if ($dept_id > 0) {
            $query .= " AND s.department_id = ?";
            $params[] = $dept_id;
            $types .= "i";
        }
        if ($tech_id > 0) {
            $query .= " AND s.technology_id = ?";
            $params[] = $tech_id;
            $types .= "i";
        }
        if ($sess_id > 0) {
            $query .= " AND s.session_id = ?";
            $params[] = $sess_id;
            $types .= "i";
        }
        if ($class_name !== '') {
            $query .= " AND s.class_name = ?";
            $params[] = $class_name;
            $types .= "s";
        }
        if ($section !== '') {
            $query .= " AND s.section = ?";
            $params[] = $section;
            $types .= "s";
        }

        $stmt = $conn->prepare($query);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return [
            'success' => true,
            'count'   => (int)($res['total'] ?? 0)
        ];
    }

    /**
     * Query active students based on filter parameters for batch QR generation.
     */
    public static function fetchStudents(mysqli $conn, int $inst_id, array $filters): array {
        $dept_id    = (int)($filters['department_id'] ?? 0);
        $tech_id    = (int)($filters['technology_id'] ?? 0);
        $sess_id    = (int)($filters['session_id'] ?? 0);
        $class_name = trim($filters['class_name'] ?? '');
        $section    = trim($filters['section'] ?? '');

        $query = "SELECT s.roll_no as roll, s.name, s.id as serial, s.class_name, s.section, d.name as dept_name 
                  FROM students s 
                  LEFT JOIN departments d ON s.department_id = d.id AND d.institution_id = s.institution_id
                  WHERE s.institution_id = ? AND s.status = 'active'";
        $params = [$inst_id];
        $types  = "i";

        if ($dept_id > 0) {
            $query .= " AND s.department_id = ?";
            $params[] = $dept_id;
            $types .= "i";
        }
        if ($tech_id > 0) {
            $query .= " AND s.technology_id = ?";
            $params[] = $tech_id;
            $types .= "i";
        }
        if ($sess_id > 0) {
            $query .= " AND s.session_id = ?";
            $params[] = $sess_id;
            $types .= "i";
        }
        if ($class_name !== '') {
            $query .= " AND s.class_name = ?";
            $params[] = $class_name;
            $types .= "s";
        }
        if ($section !== '') {
            $query .= " AND s.section = ?";
            $params[] = $section;
            $types .= "s";
        }

        $query .= " ORDER BY s.roll_no ASC";

        $stmt = $conn->prepare($query);
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();

        $students = [];
        while ($row = $res->fetch_assoc()) {
            $students[] = $row;
        }
        $stmt->close();

        return [
            'success'  => true,
            'students' => $students,
            'count'    => count($students)
        ];
    }
}
