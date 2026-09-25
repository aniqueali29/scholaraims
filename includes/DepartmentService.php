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
                $h = $conn->prepare("SELECT name FROM users WHERE id=? AND institution_id=? AND role NOT IN ('institution_admin', 'super_admin')");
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

            $ts = $conn->prepare("SELECT t.id, t.name, t.coordinator_id, t.description, t.seat_capacity,
                (SELECT name FROM users WHERE id=t.coordinator_id AND institution_id=? AND role NOT IN ('institution_admin', 'super_admin') LIMIT 1) as coord_name,
                (SELECT COUNT(id) FROM students WHERE technology_id=t.id AND (? = -1 OR session_id = ?) AND status <> 'graduated' AND institution_id=?) as student_count,
                (SELECT COUNT(r.id) FROM reg_submissions r JOIN academic_sessions sess ON r.session_id = sess.id WHERE r.technology_id = t.id AND sess.institution_id = ? AND r.status = 'approved' AND r.student_id IS NULL AND r.archived_at IS NULL AND (? = -1 OR r.session_id = ?)) as reserved_count,
                (SELECT COUNT(DISTINCT u.id)
                 FROM users u
                 WHERE u.institution_id = ?
                   AND u.role IN ('teacher', 'hod', 'coordinator', 'staff', 'admin', 'principal')
                   AND u.role NOT IN ('institution_admin', 'super_admin')
                   AND (u.staff_status = 'active' OR u.staff_status IS NULL)
                   AND (u.blocked = 0 OR u.blocked IS NULL)
                   AND (
                       EXISTS (SELECT 1 FROM user_technologies ut WHERE ut.user_id = u.id AND ut.technology_id = t.id)
                       OR (t.coordinator_id = u.id AND u.role NOT IN ('institution_admin', 'super_admin'))
                       OR u.technology_id = t.id
                       OR EXISTS (SELECT 1 FROM subjects s WHERE s.teacher_id = u.id AND s.technology_id = t.id AND (s.is_archived = 0 OR s.is_archived IS NULL))
                   )
                ) as staff_count
                FROM technologies t WHERE t.dept_id=? ORDER BY t.name ASC");
            $ts->bind_param("iiiiiiiii", $institution_id, $active_sess_id, $active_sess_id, $institution_id, $institution_id, $active_sess_id, $active_sess_id, $institution_id, $dept_row['id']);
            $ts->execute();
            $tr = $ts->get_result();
            while ($t = $tr->fetch_assoc()) {
                $cap = (int)($t['seat_capacity'] ?? 0);
                $enrolled = (int)($t['student_count'] ?? 0);
                $reserved = (int)($t['reserved_count'] ?? 0);
                $occupancy = $enrolled + $reserved;
                $avail = $cap > 0 ? max(0, $cap - $occupancy) : null;
                $isFull = ($cap > 0 && $occupancy >= $cap);
                $occPct = ($cap > 0) ? round(($occupancy / $cap) * 100, 1) : 0.0;
                $isNear = ($cap > 0 && !$isFull && ($occPct >= 80.0 || $avail <= 5));

                $t['enrolled_count'] = $enrolled;
                $t['reserved_count'] = $reserved;
                $t['occupancy'] = $occupancy;
                $t['available_seats'] = $avail;
                $t['is_unlimited'] = ($cap === 0);
                $t['is_full'] = $isFull;
                $t['is_near_full'] = $isNear;
                $t['occupancy_pct'] = $occPct;

                $dept_row['technologies'][] = $t;
                $total_techs++;
                $total_students += $enrolled;
            }
            $ts->close();

            // Faculty count associated with this department
            $fc_stmt = $conn->prepare("SELECT COUNT(DISTINCT u.id) as f_cnt
                FROM users u
                WHERE u.institution_id = ?
                  AND u.role IN ('teacher', 'hod', 'coordinator', 'staff', 'admin', 'principal')
                  AND u.role NOT IN ('institution_admin', 'super_admin')
                  AND (u.staff_status = 'active' OR u.staff_status IS NULL)
                  AND (
                      u.department_id = ?
                      OR EXISTS (
                          SELECT 1 FROM user_technologies ut
                          JOIN technologies t ON ut.technology_id = t.id
                          WHERE ut.user_id = u.id AND t.dept_id = ?
                      )
                      OR (? = u.id AND u.role NOT IN ('institution_admin', 'super_admin'))
                  )");
            $hod_val = (int)($dept_row['hod_id'] ?? 0);
            $dept_id_val = (int)$dept_row['id'];
            $fc_stmt->bind_param("iiii", $institution_id, $dept_id_val, $dept_id_val, $hod_val);
            $fc_stmt->execute();
            $dept_row['faculty_count'] = (int)($fc_stmt->get_result()->fetch_assoc()['f_cnt'] ?? 0);
            $fc_stmt->close();

            // Department attendance rate
            $dept_att = self::getDepartmentAttendanceAggregates($conn, $institution_id, $dept_id_val, $active_sess_id);
            $dept_row['attendance_rate'] = $dept_att['overall_rate'];

            $departments[] = $dept_row;
            $pi++;
        }
        $dept_stmt->close();

        $staff_users = [];
        $ss = $conn->prepare("SELECT id, name, role FROM users WHERE institution_id=? AND role IN ('admin','teacher','hod','coordinator','principal') AND role NOT IN ('institution_admin', 'super_admin') ORDER BY name ASC");
        $ss->bind_param("i", $institution_id);
        $ss->execute();
        $sr = $ss->get_result();
        while ($row = $sr->fetch_assoc()) $staff_users[] = $row;
        $ss->close();

        // Overall institutional department attendance rate
        $overall_dept_att = self::getDepartmentAttendanceAggregates($conn, $institution_id, null, $active_sess_id ?? -1);

        return [
            'departments'         => $departments,
            'total_techs'         => $total_techs,
            'total_students'      => $total_students,
            'staff_users'         => $staff_users,
            'dept_attendance_avg' => $overall_dept_att['overall_rate']
        ];
    }

    /**
     * Add a new department.
     */
    public static function addDepartment(mysqli $conn, int $institution_id, string $name, ?int $hod_id, string $description, string $user_email): array {
        if (empty($name)) {
            return ['status' => 'error', 'message' => 'Department name is required.'];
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
            $newId = (int)$conn->insert_id;
            $hod_log = 'None';
            if ($hod_id) {
                $gh = $conn->prepare("SELECT name FROM users WHERE id = ?");
                $gh->bind_param("i", $hod_id);
                $gh->execute();
                $hod_log = $gh->get_result()->fetch_assoc()['name'] ?? 'None';
                $gh->close();
            }
            logAdminAction($conn, $institution_id, $user_email, "DEPT_ADD", "Created department: $name | HoD: $hod_log");
            $stmt->close();
            return ['status' => 'success', 'message' => "Department \"$name\" created!", 'id' => $newId];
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
            $hod_log = 'None';
            if ($hod_id) {
                $gh = $conn->prepare("SELECT name FROM users WHERE id = ?");
                $gh->bind_param("i", $hod_id);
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
        $chk = $conn->prepare("SELECT COUNT(*) as cnt FROM technologies WHERE dept_id=?");
        $chk->bind_param("i", $dept_id);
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
    public static function addTechnology(mysqli $conn, int $institution_id, int $dept_id, string $name, ?int $coordinator_id, string $description, string $user_email, int $seat_capacity = 0): array {
        if (empty($name) || $dept_id <= 0) {
            return ['status' => 'error', 'message' => 'Technology name and department are required.'];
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

        $seat_capacity = max(0, $seat_capacity);
        $stmt = $conn->prepare("INSERT INTO technologies (dept_id, name, coordinator_id, description, seat_capacity) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("isisi", $dept_id, $name, $coordinator_id, $description, $seat_capacity);
        if ($stmt->execute()) {
            $newTechId = (int)$conn->insert_id;
            $dept_log = 'Unknown Dept';
            $gd = $conn->prepare("SELECT name FROM departments WHERE id = ?");
            $gd->bind_param("i", $dept_id);
            $gd->execute();
            $dept_log = $gd->get_result()->fetch_assoc()['name'] ?? 'Unknown Dept';
            $gd->close();

            $coord_log = 'None';
            if ($coordinator_id) {
                $gc = $conn->prepare("SELECT name FROM users WHERE id = ?");
                $gc->bind_param("i", $coordinator_id);
                $gc->execute();
                $coord_log = $gc->get_result()->fetch_assoc()['name'] ?? 'None';
                $gc->close();
            }
            logAdminAction($conn, $institution_id, $user_email, "TECH_ADD", "Added technology: $name to Dept: $dept_log | Coordinator: $coord_log | Capacity: $seat_capacity");
            $stmt->close();
            return ['status' => 'success', 'message' => "Technology \"$name\" added!", 'id' => $newTechId];
        }
        $err = $conn->error;
        $stmt->close();
        return ['status' => 'error', 'message' => $err];
    }

    /**
     * Edit a technology program.
     */
    public static function editTechnology(mysqli $conn, int $institution_id, int $tech_id, string $name, ?int $coordinator_id, string $description, string $user_email, ?int $seat_capacity = null): array {
        if (empty($name) || $tech_id <= 0) {
            return ['status' => 'error', 'message' => 'Technology name is required.'];
        }

        if ($seat_capacity !== null) {
            $seat_capacity = max(0, $seat_capacity);
            $stmt = $conn->prepare("
                UPDATE technologies t
                JOIN departments d ON t.dept_id = d.id
                SET t.name=?, t.coordinator_id=?, t.description=?, t.seat_capacity=?
                WHERE t.id=? AND d.institution_id=?
            ");
            $stmt->bind_param("sisiii", $name, $coordinator_id, $description, $seat_capacity, $tech_id, $institution_id);
        } else {
            // Never reset an existing capacity merely because a field is absent
            $stmt = $conn->prepare("
                UPDATE technologies t
                JOIN departments d ON t.dept_id = d.id
                SET t.name=?, t.coordinator_id=?, t.description=?
                WHERE t.id=? AND d.institution_id=?
            ");
            $stmt->bind_param("sisii", $name, $coordinator_id, $description, $tech_id, $institution_id);
        }
        if ($stmt->execute()) {
            $get_ctx = $conn->prepare("SELECT d.name as dept_name FROM technologies t JOIN departments d ON t.dept_id = d.id WHERE t.id = ? AND d.institution_id = ?");
            $get_ctx->bind_param("ii", $tech_id, $institution_id);
            $get_ctx->execute();
            $dept_log = $get_ctx->get_result()->fetch_assoc()['dept_name'] ?? 'Unknown Dept';
            $get_ctx->close();

            $coord_log = 'None';
            if ($coordinator_id) {
                $gc = $conn->prepare("SELECT name FROM users WHERE id = ?");
                $gc->bind_param("i", $coordinator_id);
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
            JOIN technologies t ON s.technology_id = t.id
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
        $stmt = $conn->prepare("SELECT technology_id FROM user_technologies WHERE user_id = ?");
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

    /**
     * Fetch staff roster for a specific department or across all departments.
     * Associates staff via users.department_id = dept_id OR user_technologies linked to technologies in dept_id OR hod_id.
     * Includes staff info, role, designation, assigned technologies, subjects count, and weekly timetable periods.
     */
    public static function getDepartmentStaffRoster(mysqli $conn, int $institution_id, ?int $dept_id = null): array {
        if ($dept_id !== null && $dept_id > 0) {
            // Guard: verify that the department exists and belongs to this institution
            $chk = $conn->prepare("SELECT id FROM departments WHERE id = ? AND institution_id = ?");
            if (!$chk) return [];
            $chk->bind_param("ii", $dept_id, $institution_id);
            $chk->execute();
            $chk_res = $chk->get_result();
            $exists = $chk_res && $chk_res->num_rows > 0;
            $chk->close();
            if (!$exists) return [];

            $sql = "SELECT DISTINCT
                        u.id, u.name, u.email, u.role, u.designation, u.phone, u.profile_photo,
                        (CASE WHEN u.blocked = 1 THEN 'blocked' ELSE 'active' END) as status,
                        d.id as dept_id, d.name as dept_name,
                        COALESCE(
                            (SELECT GROUP_CONCAT(DISTINCT t2.name ORDER BY t2.name SEPARATOR ', ')
                             FROM user_technologies ut2
                             JOIN technologies t2 ON ut2.technology_id = t2.id
                             WHERE ut2.user_id = u.id AND t2.dept_id = d.id),
                            ''
                        ) as assigned_programs,
                        (SELECT COUNT(DISTINCT s.id)
                         FROM subjects s
                         WHERE s.teacher_id = u.id
                           AND s.institution_id = u.institution_id
                           AND (s.is_archived = 0 OR s.is_archived IS NULL)
                           AND EXISTS (
                               SELECT 1 FROM technologies st
                               WHERE st.id = s.technology_id AND st.dept_id = d.id
                           )) as subjects_count,
                        (SELECT COUNT(DISTINCT tt.id)
                         FROM timetables tt
                         WHERE tt.staff_id = u.id
                           AND tt.institution_id = u.institution_id
                           AND (tt.is_break = 0 OR tt.is_break IS NULL)
                           AND EXISTS (
                               SELECT 1 FROM technologies tt_tech
                               WHERE tt_tech.id = tt.technology_id AND tt_tech.dept_id = d.id
                           )) as weekly_periods
                    FROM users u
                    JOIN departments d ON d.id = ? AND d.institution_id = u.institution_id
                    WHERE u.institution_id = ?
                      AND u.role NOT IN ('institution_admin', 'super_admin', 'student', 'parent')
                      AND (u.staff_status = 'active' OR u.staff_status IS NULL)
                      AND (
                          u.department_id = ?
                          OR EXISTS (
                              SELECT 1
                              FROM user_technologies ut
                              JOIN technologies t ON ut.technology_id = t.id
                              WHERE ut.user_id = u.id AND t.dept_id = ?
                          )
                          OR (d.hod_id = u.id AND u.role NOT IN ('institution_admin', 'super_admin'))
                      )
                    ORDER BY (CASE WHEN d.hod_id = u.id THEN 0 ELSE 1 END), u.name ASC";
            $stmt = $conn->prepare($sql);
            if (!$stmt) return [];
            $stmt->bind_param("iiii", $dept_id, $institution_id, $dept_id, $dept_id);
        } else {
            $sql = "SELECT DISTINCT
                        u.id, u.name, u.email, u.role, u.designation, u.phone, u.profile_photo,
                        (CASE WHEN u.blocked = 1 THEN 'blocked' ELSE 'active' END) as status,
                        COALESCE(d.id, 0) as dept_id, COALESCE(d.name, 'Unassigned') as dept_name,
                        COALESCE(
                            (SELECT GROUP_CONCAT(DISTINCT t2.name ORDER BY t2.name SEPARATOR ', ')
                              FROM user_technologies ut2
                              JOIN technologies t2 ON ut2.technology_id = t2.id
                              WHERE ut2.user_id = u.id),
                            ''
                        ) as assigned_programs,
                        (SELECT COUNT(DISTINCT s.id)
                          FROM subjects s
                          WHERE s.teacher_id = u.id
                            AND s.institution_id = u.institution_id
                            AND (s.is_archived = 0 OR s.is_archived IS NULL)) as subjects_count,
                        (SELECT COUNT(DISTINCT tt.id)
                          FROM timetables tt
                          WHERE tt.staff_id = u.id
                            AND tt.institution_id = u.institution_id
                            AND (tt.is_break = 0 OR tt.is_break IS NULL)) as weekly_periods
                    FROM users u
                    LEFT JOIN departments d ON u.department_id = d.id AND d.institution_id = u.institution_id
                    WHERE u.institution_id = ?
                      AND u.role NOT IN ('institution_admin', 'super_admin', 'student', 'parent')
                      AND (u.staff_status = 'active' OR u.staff_status IS NULL)
                    ORDER BY u.name ASC";
            $stmt = $conn->prepare($sql);
            if (!$stmt) return [];
            $stmt->bind_param("i", $institution_id);
        }

        $stmt->execute();
        $roster = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        // Resolve staff avatar URLs via central StaffService with fallback to system default profile
        require_once(__DIR__ . '/StaffService.php');
        foreach ($roster as &$member) {
            $member['avatar_url'] = StaffService::resolveUserAvatarUrl($member);
        }
        unset($member);

        return $roster;
    }

    /**
     * Compute student attendance aggregates for a specific department or across all departments.
     * Computes overall attendance rate, 7-day rate, total student count, and per-technology breakdown.
     */
    public static function getDepartmentAttendanceAggregates(mysqli $conn, int $institution_id, ?int $dept_id = null, int $session_id = -1): array {
        if ($dept_id !== null && $dept_id > 0) {
            // Guard: verify that the department exists and belongs to this institution
            $chk = $conn->prepare("SELECT id FROM departments WHERE id = ? AND institution_id = ?");
            if (!$chk) {
                return [
                    'overall_rate'    => 0.0,
                    'seven_day_rate'  => 0.0,
                    'total_records'   => 0,
                    'present_records' => 0,
                    'late_records'    => 0,
                    'absent_records'  => 0,
                    'excused_records' => 0,
                    'total_students'  => 0,
                    'programs'        => []
                ];
            }
            $chk->bind_param("ii", $dept_id, $institution_id);
            $chk->execute();
            $chk_res = $chk->get_result();
            $exists = $chk_res && $chk_res->num_rows > 0;
            $chk->close();
            if (!$exists) {
                return [
                    'overall_rate'    => 0.0,
                    'seven_day_rate'  => 0.0,
                    'total_records'   => 0,
                    'present_records' => 0,
                    'late_records'    => 0,
                    'absent_records'  => 0,
                    'excused_records' => 0,
                    'total_students'  => 0,
                    'programs'        => []
                ];
            }
        }

        $where_dept = ($dept_id !== null && $dept_id > 0) ? " AND d.id = ? " : "";
        $where_sess = ($session_id > 0) ? " AND (a.session_id = ? OR a.session_id IS NULL) " : "";

        // 1. Overall attendance summary
        $sql = "SELECT
                    COUNT(*) as total_records,
                    SUM(CASE WHEN a.status IN ('present', 'late') THEN 1 ELSE 0 END) as attended_records,
                    SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as present_records,
                    SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as late_records,
                    SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) as absent_records,
                    SUM(CASE WHEN a.status = 'excused' THEN 1 ELSE 0 END) as excused_records
                FROM attendance a
                JOIN students s ON a.student_id = s.id AND s.institution_id = a.institution_id
                JOIN technologies t ON s.technology_id = t.id
                JOIN departments d ON t.dept_id = d.id AND d.institution_id = a.institution_id
                WHERE a.institution_id = ? $where_dept $where_sess";

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return [
                'overall_rate'    => 0.0,
                'seven_day_rate'  => 0.0,
                'total_records'   => 0,
                'present_records' => 0,
                'late_records'    => 0,
                'absent_records'  => 0,
                'excused_records' => 0,
                'total_students'  => 0,
                'programs'        => []
            ];
        }

        if ($dept_id !== null && $dept_id > 0 && $session_id > 0) {
            $stmt->bind_param("iii", $institution_id, $dept_id, $session_id);
        } elseif ($dept_id !== null && $dept_id > 0) {
            $stmt->bind_param("ii", $institution_id, $dept_id);
        } elseif ($session_id > 0) {
            $stmt->bind_param("ii", $institution_id, $session_id);
        } else {
            $stmt->bind_param("i", $institution_id);
        }

        $stmt->execute();
        $overall = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();

        $total_records = (int)($overall['total_records'] ?? 0);
        $attended      = (int)($overall['attended_records'] ?? 0);
        $overall_rate  = $total_records > 0 ? round(($attended / $total_records) * 100, 1) : 0.0;

        // 2. 7-day rate
        $sql7 = "SELECT
                    COUNT(*) as total_7,
                    SUM(CASE WHEN a.status IN ('present', 'late') THEN 1 ELSE 0 END) as attended_7
                 FROM attendance a
                 JOIN students s ON a.student_id = s.id AND s.institution_id = a.institution_id
                 JOIN technologies t ON s.technology_id = t.id
                 JOIN departments d ON t.dept_id = d.id AND d.institution_id = a.institution_id
                 WHERE a.institution_id = ?
                   AND a.date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
                   $where_dept $where_sess";
        $stmt7 = $conn->prepare($sql7);
        $seven_day_rate = $overall_rate;
        if ($stmt7) {
            if ($dept_id !== null && $dept_id > 0 && $session_id > 0) {
                $stmt7->bind_param("iii", $institution_id, $dept_id, $session_id);
            } elseif ($dept_id !== null && $dept_id > 0) {
                $stmt7->bind_param("ii", $institution_id, $dept_id);
            } elseif ($session_id > 0) {
                $stmt7->bind_param("ii", $institution_id, $session_id);
            } else {
                $stmt7->bind_param("i", $institution_id);
            }
            $stmt7->execute();
            $res7 = $stmt7->get_result()->fetch_assoc();
            $stmt7->close();
            $tot7 = (int)($res7['total_7'] ?? 0);
            $att7 = (int)($res7['attended_7'] ?? 0);
            if ($tot7 > 0) {
                $seven_day_rate = round(($att7 / $tot7) * 100, 1);
            }
        }

        // 3. Total active students in department
        $where_stud_sess = ($session_id > 0) ? " AND (s.session_id = ? OR s.session_id IS NULL) " : "";
        $sql_stud = "SELECT COUNT(DISTINCT s.id) as total_students
                     FROM students s
                     JOIN technologies t ON s.technology_id = t.id
                     JOIN departments d ON t.dept_id = d.id AND d.institution_id = s.institution_id
                     WHERE s.institution_id = ?
                       AND s.status = 'active'
                       $where_dept $where_stud_sess";
        $stmt_stud = $conn->prepare($sql_stud);
        $total_students = 0;
        if ($stmt_stud) {
            if ($dept_id !== null && $dept_id > 0 && $session_id > 0) {
                $stmt_stud->bind_param("iii", $institution_id, $dept_id, $session_id);
            } elseif ($dept_id !== null && $dept_id > 0) {
                $stmt_stud->bind_param("ii", $institution_id, $dept_id);
            } elseif ($session_id > 0) {
                $stmt_stud->bind_param("ii", $institution_id, $session_id);
            } else {
                $stmt_stud->bind_param("i", $institution_id);
            }
            $stmt_stud->execute();
            $r_stud = $stmt_stud->get_result()->fetch_assoc();
            $total_students = (int)($r_stud['total_students'] ?? 0);
            $stmt_stud->close();
        }

        // 4. Per-technology breakdown
        $programs = [];
        $sql_prog = "SELECT
                        t.id as tech_id,
                        t.name as tech_name,
                        COUNT(a.id) as total_records,
                        SUM(CASE WHEN a.status IN ('present', 'late') THEN 1 ELSE 0 END) as attended_records,
                        COUNT(DISTINCT s.id) as enrolled_students
                     FROM technologies t
                     JOIN departments d ON t.dept_id = d.id AND d.institution_id = ?
                     LEFT JOIN students s ON s.technology_id = t.id AND s.institution_id = d.institution_id AND s.status = 'active'
                     LEFT JOIN attendance a ON a.student_id = s.id AND a.institution_id = d.institution_id
                                           AND (? = -1 OR a.session_id = ? OR a.session_id IS NULL)
                     WHERE d.institution_id = ? $where_dept
                     GROUP BY t.id, t.name
                     ORDER BY t.name ASC";
        $stmt_prog = $conn->prepare($sql_prog);
        if ($stmt_prog) {
            if ($dept_id !== null && $dept_id > 0) {
                $stmt_prog->bind_param("iiiii", $institution_id, $session_id, $session_id, $institution_id, $dept_id);
            } else {
                $stmt_prog->bind_param("iiii", $institution_id, $session_id, $session_id, $institution_id);
            }
            $stmt_prog->execute();
            $res_prog = $stmt_prog->get_result();
            while ($p = $res_prog->fetch_assoc()) {
                $p_tot = (int)($p['total_records'] ?? 0);
                $p_att = (int)($p['attended_records'] ?? 0);
                $p['attendance_rate'] = $p_tot > 0 ? round(($p_att / $p_tot) * 100, 1) : 0.0;
                $programs[] = $p;
            }
            $stmt_prog->close();
        }

        return [
            'overall_rate'    => $overall_rate,
            'seven_day_rate'  => $seven_day_rate,
            'total_records'   => $total_records,
            'present_records' => (int)($overall['present_records'] ?? 0),
            'late_records'    => (int)($overall['late_records'] ?? 0),
            'absent_records'  => (int)($overall['absent_records'] ?? 0),
            'excused_records' => (int)($overall['excused_records'] ?? 0),
            'total_students'  => $total_students,
            'programs'        => $programs
        ];
    }
}
