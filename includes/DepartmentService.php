<?php
/**
 * ScholarAIMS - Department & Academic Technology Programs Service
 * Handles Department and Technology CRUD operations, HoD/Coordinator allocations,
 * and scoped student headcount metrics.
 */

require_once(__DIR__ . '/app_context.php');

class DepartmentService {

    /**
     * Pre-fetch all departments with technologies, HoD names, coordinators, and student counts.
     */
    public static function getDepartmentsData(mysqli $conn, int $institution_id, array $institution = []): array {
        $departments = [];
        $dept_stmt = $conn->prepare("SELECT id, name, hod_id, description FROM departments WHERE institution_id=? ORDER BY name ASC");
        $dept_stmt->bind_param("i", $institution_id);
        $dept_stmt->execute();
        $dept_result = $dept_stmt->get_result();
        $total_techs = 0;
        $total_students = 0;

        $palettes = [
            ['#6366f1','#a5b4fc','#eef2ff'],
            ['#0ea5e9','#7dd3fc','#e0f2fe'],
            ['#10b981','#6ee7b7','#ecfdf5'],
            ['#f59e0b','#fcd34d','#fffbeb'],
            ['#ef4444','#fca5a5','#fef2f2'],
            ['#8b5cf6','#c4b5fd','#f5f3ff'],
            ['#ec4899','#f9a8d4','#fdf2f8'],
            ['#14b8a6','#5eead4','#f0fdfa'],
        ];
        $pi = 0;

        while ($dept_row = $dept_result->fetch_assoc()) {
            $dept_row['palette'] = $palettes[$pi % count($palettes)];
            $dept_row['hod_name'] = null;
            if (!empty($dept_row['hod_id'])) {
                $h = $conn->prepare("SELECT name FROM users WHERE id=? AND institution_id=?");
                $h->bind_param("ii", $dept_row['hod_id'], $institution_id);
                $h->execute();
                $hr = $h->get_result()->fetch_assoc();
                if ($hr) $dept_row['hod_name'] = $hr['name'];
                $h->close();
            }

            $dept_row['technologies'] = [];
            if (empty($institution)) {
                $active_sess_id = function_exists('getEffectiveSessionId') ? getEffectiveSessionId($conn, $institution_id) : -1;
            } else {
                $active_sess_id = (int)($institution['active_session_id'] ?? -1);
            }
            if ($active_sess_id <= 0) $active_sess_id = -1;

            $ts = $conn->prepare("SELECT t.id, t.name, t.coordinator_id, t.description,
                (SELECT name FROM users WHERE id=t.coordinator_id AND institution_id = ? LIMIT 1) as coord_name,
                (SELECT COUNT(id) FROM students WHERE institution_id = ? AND technology_id=t.id AND (? = -1 OR session_id = ?)) as student_count
                FROM technologies t WHERE t.dept_id=? ORDER BY t.name ASC");
            $ts->bind_param("iiiii", $institution_id, $institution_id, $active_sess_id, $active_sess_id, $dept_row['id']);
            $ts->execute(); 
            $tr = $ts->get_result();
            while ($t = $tr->fetch_assoc()) { 
                $dept_row['technologies'][] = $t; 
                $total_techs++; 
                $total_students += (int)$t['student_count'];
            }
            $ts->close();
            $departments[] = $dept_row;
            $pi++;
        }
        $dept_stmt->close();

        $staff_users = [];
        $ss = $conn->prepare("SELECT id, name, role FROM users WHERE institution_id=? AND role IN ('admin','teacher','hod','coordinator','institution_admin') ORDER BY name ASC");
        $ss->bind_param("i", $institution_id); 
        $ss->execute(); 
        $sr = $ss->get_result();
        while ($row = $sr->fetch_assoc()) $staff_users[] = $row;
        $ss->close();

        return [
            'departments'    => $departments,
            'total_techs'    => $total_techs,
            'total_students' => $total_students,
            'staff_users'    => $staff_users
        ];
    }

    /**
     * Add a new department.
     */
    public static function addDepartment(mysqli $conn, int $institution_id, string $name, ?int $hod_id, string $description, string $user_email): array {
        if (empty($name)) {
            return ['status' => 'error', 'message' => 'Department name is required.'];
        }

        if ($hod_id) {
            $hod = $conn->prepare("SELECT id FROM users WHERE id = ? AND institution_id = ?");
            $hod->bind_param("ii", $hod_id, $institution_id);
            $hod->execute();
            $hod->store_result();
            if ($hod->num_rows === 0) {
                $hod->close();
                return ['status' => 'error', 'message' => 'Invalid HoD.'];
            }
            $hod->close();
        }

        $dup = $conn->prepare("SELECT id FROM departments WHERE institution_id = ? AND name = ?");
        $dup->bind_param("is", $institution_id, $name);
        $dup->execute();
        $dup->store_result();
        if ($dup->num_rows > 0) {
            $dup->close();
            return ['status' => 'error', 'message' => "Department \"$name\" already exists."];
        }
        $dup->close();

        $stmt = $conn->prepare("INSERT INTO departments (institution_id, name, hod_id, description) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("isis", $institution_id, $name, $hod_id, $description);
        if ($stmt->execute()) {
            $hod_log = 'None';
            if ($hod_id) {
                $gh = $conn->prepare("SELECT name FROM users WHERE id = ? AND institution_id = ?");
                $gh->bind_param("ii", $hod_id, $institution_id);
                $gh->execute();
                $hod_log = $gh->get_result()->fetch_assoc()['name'] ?? 'None';
                $gh->close();
            }
            logAdminAction($conn, $institution_id, $user_email, "DEPT_ADD", "Created department: $name | HoD: $hod_log");
            $stmt->close();
            return ['status' => 'success', 'message' => "Department \"$name\" created!"];
        }
        $err = $conn->error;
        $stmt->close();
        return ['status' => 'error', 'message' => $err];
    }

    /**
     * Edit an existing department.
     */
    public static function editDepartment(mysqli $conn, int $institution_id, int $dept_id, string $name, ?int $hod_id, string $description, string $user_email): array {
        if (empty($name) || $dept_id <= 0) {
            return ['status' => 'error', 'message' => 'Department name is required.'];
        }

        if ($hod_id) {
            $hod = $conn->prepare("SELECT id FROM users WHERE id = ? AND institution_id = ?");
            $hod->bind_param("ii", $hod_id, $institution_id);
            $hod->execute();
            $hod->store_result();
            if ($hod->num_rows === 0) {
                $hod->close();
                return ['status' => 'error', 'message' => 'Invalid HoD.'];
            }
            $hod->close();
        }

        $dup = $conn->prepare("SELECT id FROM departments WHERE institution_id = ? AND name = ? AND id != ?");
        $dup->bind_param("isi", $institution_id, $name, $dept_id);
        $dup->execute();
        $dup->store_result();
        if ($dup->num_rows > 0) {
            $dup->close();
            return ['status' => 'error', 'message' => "Another department named \"$name\" already exists."];
        }
        $dup->close();

        $stmt = $conn->prepare("UPDATE departments SET name=?, hod_id=?, description=? WHERE id=? AND institution_id=?");
        $stmt->bind_param("sisii", $name, $hod_id, $description, $dept_id, $institution_id);
        if ($stmt->execute()) {
            $ctx = $conn->prepare("SELECT id FROM departments WHERE id = ? AND institution_id = ?");
            $ctx->bind_param("ii", $dept_id, $institution_id);
            $ctx->execute();
            $ctx->store_result();
            if ($ctx->num_rows === 0) {
                $ctx->close();
                $stmt->close();
                return ['status' => 'error', 'message' => 'Invalid department.'];
            }
            $ctx->close();

            $hod_log = 'None';
            if ($hod_id) {
                $gh = $conn->prepare("SELECT name FROM users WHERE id = ? AND institution_id = ?");
                $gh->bind_param("ii", $hod_id, $institution_id);
                $gh->execute();
                $hod_log = $gh->get_result()->fetch_assoc()['name'] ?? 'None';
                $gh->close();
            }
            logAdminAction($conn, $institution_id, $user_email, "DEPT_EDIT", "Updated department: $name (ID: $dept_id) | HoD: $hod_log");
            $stmt->close();
            return ['status' => 'success', 'message' => 'Department updated!'];
        }
        $stmt->close();
        return ['status' => 'error', 'message' => 'Update failed.'];
    }

    /**
     * Delete a department.
     */
    public static function deleteDepartment(mysqli $conn, int $institution_id, int $dept_id, string $user_email): array {
        $chk = $conn->prepare("
            SELECT COUNT(*) as cnt
            FROM technologies t
            JOIN departments d ON t.dept_id = d.id
            WHERE t.dept_id=? AND d.institution_id=?
        ");
        $chk->bind_param("ii", $dept_id, $institution_id);
        $chk->execute();
        $cnt = (int)$chk->get_result()->fetch_assoc()['cnt'];
        $chk->close();

        if ($cnt > 0) {
            return ['status' => 'error', 'message' => "Cannot delete: $cnt technology(s) still assigned. Remove them first."];
        }

        $get_name = $conn->prepare("SELECT name FROM departments WHERE id = ? AND institution_id = ?");
        $get_name->bind_param("ii", $dept_id, $institution_id);
        $get_name->execute();
        $d_name = $get_name->get_result()->fetch_assoc()['name'] ?? 'Unknown';
        $get_name->close();

        $stmt = $conn->prepare("DELETE FROM departments WHERE id=? AND institution_id=?");
        $stmt->bind_param("ii", $dept_id, $institution_id);
        if ($stmt->execute() && $stmt->affected_rows > 0) {
            logAdminAction($conn, $institution_id, $user_email, "DEPT_DELETE", "Deleted department: $d_name (ID: $dept_id)");
            $stmt->close();
            return ['status' => 'success', 'message' => 'Department deleted.'];
        }
        $stmt->close();
        return ['status' => 'error', 'message' => 'Delete failed.'];
    }

    /**
     * Add a technology program under a department.
     */
    public static function addTechnology(mysqli $conn, int $institution_id, int $dept_id, string $name, ?int $coordinator_id, string $description, string $user_email): array {
        if (empty($name) || $dept_id <= 0) {
            return ['status' => 'error', 'message' => 'Technology name and department are required.'];
        }

        if ($coordinator_id) {
            $coord = $conn->prepare("SELECT id FROM users WHERE id = ? AND institution_id = ?");
            $coord->bind_param("ii", $coordinator_id, $institution_id);
            $coord->execute();
            $coord->store_result();
            if ($coord->num_rows === 0) {
                $coord->close();
                return ['status' => 'error', 'message' => 'Invalid coordinator.'];
            }
            $coord->close();
        }

        $chk = $conn->prepare("SELECT id FROM departments WHERE id=? AND institution_id=?");
        $chk->bind_param("ii", $dept_id, $institution_id);
        $chk->execute();
        $chk->store_result();
        if ($chk->num_rows === 0) {
            $chk->close();
            return ['status' => 'error', 'message' => 'Invalid department.'];
        }
        $chk->close();

        $stmt = $conn->prepare("INSERT INTO technologies (dept_id, name, coordinator_id, description) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("isis", $dept_id, $name, $coordinator_id, $description);
        if ($stmt->execute()) {
            $dept_log = 'Unknown Dept';
            $gd = $conn->prepare("SELECT name FROM departments WHERE id = ? AND institution_id = ?");
            $gd->bind_param("ii", $dept_id, $institution_id);
            $gd->execute();
            $dept_log = $gd->get_result()->fetch_assoc()['name'] ?? 'Unknown Dept';
            $gd->close();

            $coord_log = 'None';
            if ($coordinator_id) {
                $gc = $conn->prepare("SELECT name FROM users WHERE id = ? AND institution_id = ?");
                $gc->bind_param("ii", $coordinator_id, $institution_id);
                $gc->execute();
                $coord_log = $gc->get_result()->fetch_assoc()['name'] ?? 'None';
                $gc->close();
            }
            logAdminAction($conn, $institution_id, $user_email, "TECH_ADD", "Added technology: $name to Dept: $dept_log | Coordinator: $coord_log");
            $stmt->close();
            return ['status' => 'success', 'message' => "Technology \"$name\" added!"];
        }
        $err = $conn->error;
        $stmt->close();
        return ['status' => 'error', 'message' => $err];
    }

    /**
     * Edit a technology program.
     */
    public static function editTechnology(mysqli $conn, int $institution_id, int $tech_id, string $name, ?int $coordinator_id, string $description, string $user_email): array {
        if (empty($name) || $tech_id <= 0) {
            return ['status' => 'error', 'message' => 'Technology name is required.'];
        }

        if ($coordinator_id) {
            $coord = $conn->prepare("SELECT id FROM users WHERE id = ? AND institution_id = ?");
            $coord->bind_param("ii", $coordinator_id, $institution_id);
            $coord->execute();
            $coord->store_result();
            if ($coord->num_rows === 0) {
                $coord->close();
                return ['status' => 'error', 'message' => 'Invalid coordinator.'];
            }
            $coord->close();
        }

        $stmt = $conn->prepare("
            UPDATE technologies t
            JOIN departments d ON t.dept_id = d.id
            SET t.name=?, t.coordinator_id=?, t.description=?
            WHERE t.id=? AND d.institution_id=?
        ");
        $stmt->bind_param("sisii", $name, $coordinator_id, $description, $tech_id, $institution_id);
        if ($stmt->execute()) {
            $get_ctx = $conn->prepare("SELECT d.name as dept_name FROM technologies t JOIN departments d ON t.dept_id = d.id WHERE t.id = ? AND d.institution_id = ?");
            $get_ctx->bind_param("ii", $tech_id, $institution_id);
            $get_ctx->execute();
            $ctx = $get_ctx->get_result()->fetch_assoc();
            $get_ctx->close();
            if (!$ctx) {
                $stmt->close();
                return ['status' => 'error', 'message' => 'Invalid technology.'];
            }
            $dept_log = $ctx['dept_name'];

            $coord_log = 'None';
            if ($coordinator_id) {
                $gc = $conn->prepare("SELECT name FROM users WHERE id = ? AND institution_id = ?");
                $gc->bind_param("ii", $coordinator_id, $institution_id);
                $gc->execute();
                $coord_log = $gc->get_result()->fetch_assoc()['name'] ?? 'None';
                $gc->close();
            }
            logAdminAction($conn, $institution_id, $user_email, "TECH_EDIT", "Updated technology: $name (ID: $tech_id) | Dept: $dept_log | Coordinator: $coord_log");
            $stmt->close();
            return ['status' => 'success', 'message' => 'Technology updated!'];
        }
        $stmt->close();
        return ['status' => 'error', 'message' => 'Update failed.'];
    }

    /**
     * Delete a technology program.
     */
    public static function deleteTechnology(mysqli $conn, int $institution_id, int $tech_id, string $user_email): array {
        $chk = $conn->prepare("
            SELECT COUNT(*) as cnt
            FROM students s
            JOIN technologies t ON s.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id)
            JOIN departments d ON t.dept_id = d.id
            WHERE t.id=? AND s.institution_id=? AND d.institution_id=?
        ");
        $chk->bind_param("iii", $tech_id, $institution_id, $institution_id);
        $chk->execute();
        $cnt = (int)$chk->get_result()->fetch_assoc()['cnt'];
        $chk->close();

        if ($cnt > 0) {
            return ['status' => 'error', 'message' => "$cnt student(s) are enrolled. Reassign them first."];
        }

        $get_name = $conn->prepare("SELECT t.name FROM technologies t JOIN departments d ON t.dept_id = d.id WHERE t.id = ? AND d.institution_id = ?");
        $get_name->bind_param("ii", $tech_id, $institution_id);
        $get_name->execute();
        $t_name = $get_name->get_result()->fetch_assoc()['name'] ?? 'Unknown';
        $get_name->close();

        $stmt = $conn->prepare("
            DELETE t
            FROM technologies t
            JOIN departments d ON t.dept_id = d.id
            WHERE t.id=? AND d.institution_id=?
        ");
        $stmt->bind_param("ii", $tech_id, $institution_id);
        if ($stmt->execute() && $stmt->affected_rows > 0) {
            logAdminAction($conn, $institution_id, $user_email, "TECH_DELETE", "Removed technology: $t_name (ID: $tech_id)");
            $stmt->close();
            return ['status' => 'success', 'message' => 'Technology removed.'];
        }
        $stmt->close();
        return ['status' => 'error', 'message' => 'Delete failed.'];
    }

    /**
     * Get assigned technology IDs for a given user.
     */
    public static function getUserTechnologyIds(mysqli $conn, int $userId): array {
        $tech_ids = [];
        if ($userId <= 0) return $tech_ids;
        $stmt = $conn->prepare("
            SELECT ut.technology_id
            FROM user_technologies ut
            JOIN users u ON ut.user_id = u.id
            JOIN technologies t ON ut.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = u.institution_id)
            JOIN departments d ON t.dept_id = d.id AND d.institution_id = u.institution_id
            WHERE ut.user_id = ?
        ");
        if ($stmt) {
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $tech_ids[] = (int)$row['technology_id'];
            }
            $stmt->close();
        }
        return $tech_ids;
    }

    private static array $deptCache = [];
    private static array $techCache = [];
    private static array $treeCache = [];

    /**
     * Get list of departments for an institution.
     */
    public static function getDepartments(mysqli $conn, int $institution_id): array {
        if (isset(self::$deptCache[$institution_id])) {
            return self::$deptCache[$institution_id];
        }
        $departments = [];
        $stmt = $conn->prepare("SELECT id, name FROM departments WHERE institution_id = ? ORDER BY name ASC");
        if ($stmt) {
            $stmt->bind_param("i", $institution_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $departments[] = $row;
            }
            $stmt->close();
        }
        self::$deptCache[$institution_id] = $departments;
        return $departments;
    }

    /**
     * Get technologies grouped or by department for an institution.
     */
    public static function getTechnologies(mysqli $conn, int $institution_id): array {
        if (isset(self::$techCache[$institution_id])) {
            return self::$techCache[$institution_id];
        }
        $technologies = [];
        $stmt = $conn->prepare("SELECT t.id, t.dept_id, t.name 
                                FROM technologies t 
                                JOIN departments d ON t.dept_id = d.id 
                                WHERE d.institution_id = ? 
                                ORDER BY t.name ASC");
        if ($stmt) {
            $stmt->bind_param("i", $institution_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $technologies[] = $row;
            }
            $stmt->close();
        }
        self::$techCache[$institution_id] = $technologies;
        return $technologies;
    }

    /**
     * Get departments with nested programs/technologies array.
     */
    public static function getDepartmentProgramsTree(mysqli $conn, int $institution_id): array {
        if (isset(self::$treeCache[$institution_id])) {
            return self::$treeCache[$institution_id];
        }
        $departments = [];
        $dept_stmt = $conn->prepare("SELECT id, name FROM departments WHERE institution_id = ? ORDER BY name ASC");
        if ($dept_stmt) {
            $dept_stmt->bind_param("i", $institution_id);
            $dept_stmt->execute();
            $dept_res = $dept_stmt->get_result();
            while ($r = $dept_res->fetch_assoc()) {
                $r['programs'] = [];
                $departments[$r['id']] = $r;
            }
            $dept_stmt->close();
        }

        $prog_stmt = $conn->prepare("SELECT id, dept_id, name FROM technologies WHERE dept_id IN (SELECT id FROM departments WHERE institution_id = ?) ORDER BY name ASC");
        if ($prog_stmt) {
            $prog_stmt->bind_param("i", $institution_id);
            $prog_stmt->execute();
            $prog_res = $prog_stmt->get_result();
            while ($r = $prog_res->fetch_assoc()) {
                if (isset($departments[$r['dept_id']])) {
                    $departments[$r['dept_id']]['programs'][] = $r;
                }
            }
            $prog_stmt->close();
        }

        self::$treeCache[$institution_id] = $departments;
        return $departments;
    }
}
