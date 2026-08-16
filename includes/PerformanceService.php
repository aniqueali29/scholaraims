<?php
/**
 * ScholarAIMS - Academic Performance & Gradebook Service
 * 
 * Provides business logic for student performance tracking:
 * - Session, technology, class, and section filter cascading
 * - Aggregate exam, quiz, and homework performance computation
 * - Weighted academic performance indexing and KPI analytics
 */

require_once(__DIR__ . '/app_context.php');
require_once(__DIR__ . '/performance_helper.php');

class PerformanceService {

    /**
     * Pre-fetch all filter dropdown options for performance analytics.
     */
    public static function getPerformanceFilterData(mysqli $conn, int $institution_id, array $institution): array {
        $sessions_list = [];
        $technologies  = [];
        $exam_types    = [];
        $classes       = [];
        $sections      = [];
        $all_students  = [];

        try {
            // Sessions
            $sess_query = "SELECT id, session_name, is_active FROM academic_sessions WHERE institution_id = ? ORDER BY is_active DESC, session_name DESC";
            if ($stmt = $conn->prepare($sess_query)) {
                $stmt->bind_param("i", $institution_id);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) {
                    $sessions_list[] = $row;
                }
                $stmt->close();
            }

            // Technologies
            $tech_query = "SELECT t.id, t.name as tech_name, d.name as dept_name 
                           FROM technologies t 
                           JOIN departments d ON t.dept_id = d.id 
                           WHERE d.institution_id = ? 
                           ORDER BY d.name, t.name";
            if ($stmt = $conn->prepare($tech_query)) {
                $stmt->bind_param("i", $institution_id);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($res && $row = $res->fetch_assoc()) {
                    $technologies[] = $row;
                }
                $stmt->close();
            }

            // Exam Types
            $et_query = "SELECT DISTINCT p.exam_type FROM performance p JOIN students s ON p.student_id = s.id WHERE s.institution_id = ? AND s.status = 'active'";
            $et_params = [$institution_id];
            $et_types = "i";
            
            if (($institution['active_session_id'] ?? 0) != -1) {
                $et_query .= " AND s.session_id = ?";
                $et_params[] = (int)$institution['active_session_id'];
                $et_types .= "i";
            }
            $et_query .= " ORDER BY exam_type ASC LIMIT 100";
            
            if ($stmt = $conn->prepare($et_query)) {
                $stmt->bind_param($et_types, ...$et_params);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($res && $row = $res->fetch_assoc()) {
                    $exam_types[] = $row['exam_type'];
                }
                $stmt->close();
            }

            // Classes
            $class_query = "SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND status='active'";
            $c_params = [$institution_id];
            $c_types = "i";

            if (($institution['active_session_id'] ?? 0) != -1) {
                $class_query .= " AND session_id = ?";
                $c_params[] = (int)$institution['active_session_id'];
                $c_types .= "i";
            }
            $class_query .= " ORDER BY class_name ASC LIMIT 100";

            if ($stmt = $conn->prepare($class_query)) {
                $stmt->bind_param($c_types, ...$c_params);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($res && $row = $res->fetch_assoc()) {
                    $classes[] = $row['class_name'];
                }
                $stmt->close();
            }

            // Sections
            $section_query = "SELECT DISTINCT section FROM students WHERE institution_id = ? AND section IS NOT NULL AND section != '' AND status='active'";
            $s_params = [$institution_id];
            $s_types = "i";

            if (($institution['active_session_id'] ?? 0) != -1) {
                $section_query .= " AND session_id = ?";
                $s_params[] = (int)$institution['active_session_id'];
                $s_types .= "i";
            }
            $section_query .= " ORDER BY section ASC LIMIT 100";

            if ($stmt = $conn->prepare($section_query)) {
                $stmt->bind_param($s_types, ...$s_params);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($res && $row = $res->fetch_assoc()) {
                    $sections[] = $row['section'];
                }
                $stmt->close();
            }

            // Students
            $student_query = "SELECT id, name, roll_no FROM students WHERE institution_id = ? AND status='active'";
            $st_params = [$institution_id];
            $st_types = "i";

            if (($institution['active_session_id'] ?? 0) != -1) {
                $student_query .= " AND session_id = ?";
                $st_params[] = (int)$institution['active_session_id'];
                $st_types .= "i";
            }
            $student_query .= " ORDER BY name ASC LIMIT 500";

            if ($stmt = $conn->prepare($student_query)) {
                $stmt->bind_param($st_types, ...$st_params);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($res && $row = $res->fetch_assoc()) {
                    $all_students[] = $row;
                }
                $stmt->close();
            }
        } catch (Throwable $e) {
            error_log("PerformanceService Error: " . $e->getMessage());
        }

        return [
            'sessions_list' => $sessions_list,
            'technologies'  => $technologies,
            'exam_types'    => $exam_types,
            'classes'       => $classes,
            'sections'      => $sections,
            'all_students'  => $all_students
        ];
    }
}
