<?php
/**
 * ScholarAIMS - Department & Academic Technology Programs Service
 * Handles Department and Technology CRUD operations, HoD/Coordinator allocations,
 * and scoped student headcount metrics.
 */

require_once(__DIR__ . '/app_context.php');
require_once(__DIR__ . '/ProgramCapacityService.php');

class DepartmentService {
    private const LEADER_FILTER = "role IN ('admin','teacher','hod','coordinator','principal')
        AND COALESCE(blocked,0)=0 AND COALESCE(staff_status,'active')='active'";

    private const ROSTER_FILTER = "u.role NOT IN ('super_admin','student','parent')
        AND COALESCE(u.staff_status,'active')='active' AND COALESCE(u.blocked,0)=0
        AND (u.department_id=d.id OR d.hod_id=u.id OR EXISTS (
            SELECT 1 FROM technologies tx WHERE tx.dept_id=d.id AND tx.archived_at IS NULL AND (
                tx.coordinator_id=u.id OR tx.id=u.technology_id OR
                EXISTS (SELECT 1 FROM user_technologies ut WHERE ut.user_id=u.id AND ut.technology_id=tx.id) OR
                EXISTS (SELECT 1 FROM subjects sx WHERE sx.institution_id=u.institution_id AND sx.technology_id=tx.id
                    AND sx.teacher_id=u.id AND COALESCE(sx.is_archived,0)=0))))";


    private static function eligibleLeader(mysqli $db, int $tenant, ?int $leader): bool {
        if ($leader === null) return true;
        $check = $db->prepare("SELECT 1 FROM users WHERE institution_id=? AND id=? AND " . self::LEADER_FILTER);
        $check->execute([$tenant,$leader]);
        return (bool)$check->get_result()->fetch_row();
    }

    // Serialize code/name checks across groups without committing a caller's transaction.
    private static function programWrite(mysqli $db, int $tenant, callable $operation): array {
        $transaction = $db->prepare('SELECT @@in_transaction');
        $transaction->execute();
        $owned = !(int)$transaction->get_result()->fetch_column();
        try {
            if ($owned && !$db->begin_transaction()) throw new RuntimeException();
            $lock = $db->prepare('SELECT id FROM institutions WHERE id=? FOR UPDATE');
            $lock->execute([$tenant]);
            if (!$lock->get_result()->fetch_row()) throw new RuntimeException();
            $result = $operation();
            if ($owned) {
                if ($result['status'] === 'success') $db->commit();
                else $db->rollback();
            }
            if ($result['status'] === 'success') self::clearDirectoryCache($tenant);
            return $result;
        } catch (Throwable $error) {
            if ($owned) $db->rollback();
            return ['status'=>'error','message'=>'Could not save changes. Check linked records and try again.'];
        }
    }

    private static function dependency(mysqli $db, int $tenant, int $id, bool $group): ?string {
        $sources = ['students','student_admissions','users','fee_structures','fee_plans','timetables',
            'homework','online_classes','quizzes','global_attendance'];
        if (!$group) {
            $sources = array_merge($sources, ['subjects','attendance','attendance_sessions','student_promotion_history','admission_form_vouchers']);
        }
        $column = $group ? 'department_id' : 'technology_id';
        $queries = [];
        foreach ($sources as $table) {
            $queries[$table] = "SELECT 1 FROM $table WHERE institution_id=? AND $column=? LIMIT 1";
        }
        if ($group) {
            $queries['programs'] = 'SELECT 1 FROM departments d JOIN technologies t ON t.dept_id=d.id WHERE d.institution_id=? AND d.id=? LIMIT 1';
        } else {
            $queries['staff assignments'] = 'SELECT 1 FROM user_technologies ut JOIN users u ON u.id=ut.user_id WHERE u.institution_id=? AND ut.technology_id=? LIMIT 1';
            $queries['applications'] = 'SELECT 1 FROM reg_submissions r JOIN academic_sessions a ON a.id=r.session_id WHERE a.institution_id=? AND r.technology_id=? LIMIT 1';
            $queries['grading schemes'] = 'SELECT 1 FROM grading_scheme_assignments g JOIN academic_sessions a ON a.id=g.academic_session_id WHERE a.institution_id=? AND g.technology_id=? LIMIT 1';
        }
        foreach ($queries as $label=>$sql) {
            $stmt = $db->prepare($sql);
            if (!$stmt->execute([$tenant,$id])) throw new RuntimeException();
            if ($stmt->get_result()->fetch_row()) return str_replace('_',' ',$label);
        }
        return null;
    }

    /**
     * Pre-fetch all departments with technologies, HoD names, coordinators, and student counts.
     */
    public static function getDepartmentsData(mysqli $conn, int $institution_id, array $institution = []): array {
        $departments = [];
        $dept_stmt = $conn->prepare("SELECT id, name, hod_id, description FROM departments WHERE institution_id=? AND archived_at IS NULL ORDER BY name ASC");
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
        $active_sess_id = (int)($institution['active_session_id'] ?? (function_exists('getEffectiveSessionId') ? getEffectiveSessionId($conn, $institution_id) : -1));
        if ($active_sess_id <= 0) {
            $activeSession = $conn->prepare('SELECT id FROM academic_sessions WHERE institution_id=? AND is_active=1 ORDER BY id DESC LIMIT 1');
            $activeSession->execute([$institution_id]);
            $active_sess_id = (int)$activeSession->get_result()->fetch_column();
        }
        $quotas = array_column((new ProgramCapacityService($conn, $institution_id, $active_sess_id))
            ->getProgramSeatQuotas($active_sess_id), null, 'technology_id');
        $totals = ['intake'=>0,'reserved'=>0,'available'=>0,'unlimited'=>0,'near'=>0,'full'=>0,'heads'=>0,'coordinators'=>0];
        $attendance = $conn->prepare("SELECT d.id, COUNT(*) records_count, SUM(a.status IN ('present','late')) attended
            FROM attendance a JOIN students s ON s.id=a.student_id AND s.institution_id=a.institution_id
            JOIN technologies t ON t.id=COALESCE(a.technology_id,s.technology_id)
            JOIN departments d ON d.id=t.dept_id AND d.institution_id=a.institution_id
            WHERE a.institution_id=? AND (?=-1 OR a.session_id=?) GROUP BY d.id");
        $attendance->execute([$institution_id,$active_sess_id,$active_sess_id]);
        $rates = array_column($attendance->get_result()->fetch_all(MYSQLI_ASSOC), null, 'id');
        $recordCount = array_sum(array_column($rates,'records_count'));
        $leaders = [];
        $eligible = self::LEADER_FILTER;
        $roster = self::ROSTER_FILTER;

        while ($dept_row = $dept_result->fetch_assoc()) {
            $dept_row['palette'] = $palettes[$pi % count($palettes)];
            $dept_row['hod_name'] = null;
            if (!empty($dept_row['hod_id'])) {
                $h = $conn->prepare("SELECT name FROM users WHERE id=? AND institution_id=? AND $eligible");
                $h->bind_param("ii", $dept_row['hod_id'], $institution_id);
                $h->execute();
                $hr = $h->get_result()->fetch_assoc();
                if ($hr) $dept_row['hod_name'] = $hr['name'];
                $h->close();
            }

            $dept_row['technologies'] = [];
            $ts = $conn->prepare("SELECT t.id, t.name, t.code, t.coordinator_id, t.description, t.seat_capacity,
                (SELECT name FROM users WHERE id=t.coordinator_id AND institution_id=? AND $eligible LIMIT 1) as coord_name,
                (SELECT COUNT(DISTINCT u.id)
                 FROM users u
                 WHERE u.institution_id = ?
                   AND u.role NOT IN ('super_admin','student','parent')
                   AND (u.staff_status = 'active' OR u.staff_status IS NULL)
                   AND (u.blocked = 0 OR u.blocked IS NULL)
                   AND (
                       EXISTS (SELECT 1 FROM user_technologies ut WHERE ut.user_id = u.id AND ut.technology_id = t.id)
                       OR t.coordinator_id = u.id
                       OR u.technology_id = t.id
                       OR EXISTS (SELECT 1 FROM subjects s WHERE s.institution_id=u.institution_id AND s.teacher_id = u.id AND s.technology_id = t.id AND (s.is_archived = 0 OR s.is_archived IS NULL))
                   )
                 ) as staff_count
                FROM technologies t WHERE t.dept_id=? AND t.archived_at IS NULL ORDER BY t.name ASC");
            $ts->bind_param("iii", $institution_id, $institution_id, $dept_row['id']);
            $ts->execute();
            $tr = $ts->get_result();
            if ($dept_row['hod_name'] !== null) {
                $leaders[$dept_row['hod_id']] = true;
                $totals['heads']++;
            }
            while ($t = $tr->fetch_assoc()) {
                $capacity = $quotas[$t['id']] ?? null;
                if (!$capacity) throw new RuntimeException('Program capacity unavailable. Refresh the directory.');
                $t += $capacity;
                $t['occupancy'] = $capacity['allocated_seats'];
                $t['is_full'] = $capacity['is_at_capacity'];
                $t['is_near_full'] = $capacity['is_near_capacity'];
                $t['can_register'] = !$t['is_full'];
                $t['student_count'] = (int)$capacity['total_enrolled'];
                $totals['intake'] += $capacity['enrolled_count'];
                $totals['reserved'] += $capacity['reserved_count'];
                $totals['available'] += $capacity['available_seats'] ?? 0;
                $totals['unlimited'] += (int)$capacity['is_unlimited'];
                $totals['near'] += (int)$t['is_near_full'];
                $totals['full'] += (int)$t['is_full'];
                if ($t['coord_name'] !== null) {
                    $leaders[$t['coordinator_id']] = true;
                    $totals['coordinators']++;
                }
                $dept_row['technologies'][] = $t;
                $total_techs++;
                $total_students += (int)$capacity['total_enrolled'];
            }
            $ts->close();

            $fc_stmt = $conn->prepare("SELECT COUNT(*) FROM users u JOIN departments d ON d.institution_id=u.institution_id
                WHERE d.institution_id=? AND d.id=? AND $roster");
            $fc_stmt->execute([$institution_id,$dept_row['id']]);
            $dept_row['faculty_count'] = (int)$fc_stmt->get_result()->fetch_column();
            $fc_stmt->close();
            $rate = $rates[$dept_row['id']] ?? null;
            $dept_row['attendance_rate'] = $rate ? round(100*$rate['attended']/$rate['records_count'],1) : null;
            $departments[] = $dept_row;
            $pi++;
        }
        $dept_stmt->close();

        $staff_users = [];
        $ss = $conn->prepare("SELECT id, name, role FROM users WHERE institution_id=? AND $eligible ORDER BY name ASC");
        $ss->bind_param("i", $institution_id);
        $ss->execute();
        $sr = $ss->get_result();
        while ($row = $sr->fetch_assoc()) $staff_users[] = $row;
        $ss->close();

        $archive = $conn->prepare("SELECT d.id, d.name, NULL AS group_name, NULL AS code, d.archived_at, 0 AS parent_archived
            FROM departments d WHERE d.institution_id=? AND d.archived_at IS NOT NULL
            UNION ALL
            SELECT t.id, t.name, d.name, t.code, t.archived_at, d.archived_at IS NOT NULL
            FROM technologies t JOIN departments d ON d.id=t.dept_id
            WHERE d.institution_id=? AND t.archived_at IS NOT NULL ORDER BY group_name, name");
        $archive->execute([$institution_id, $institution_id]);
        return [
            'archived_programs' => $archive->get_result()->fetch_all(MYSQLI_ASSOC),
            'program_totals' => $totals,
            'leader_count' => count($leaders),
            'program_session' => $active_sess_id,
            'departments'         => $departments,
            'total_techs'         => $total_techs,
            'total_students'      => $total_students,
            'staff_users'         => $staff_users,
            'dept_attendance_avg' => $recordCount ? round(100*array_sum(array_column($rates,'attended'))/$recordCount,1) : null
        ];
    }

    /**
     * Add a new department.
     */
    public static function addDepartment(mysqli $conn, int $institution_id, string $name, ?int $hod_id, string $description, string $user_email): array {
        if (empty($name)) {
            return ['status' => 'error', 'message' => 'Department name is required.'];
        }

        if (!self::eligibleLeader($conn,$institution_id,$hod_id)) {
            return ['status'=>'error','message'=>'Select an active program head from this institution.'];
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
            self::clearDirectoryCache($institution_id);
            $hod_log = 'None';
            if ($hod_id) {
                $gh = $conn->prepare("SELECT name FROM users WHERE id = ? AND institution_id=?");
                $gh->bind_param("ii", $hod_id, $institution_id);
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

        if (!self::eligibleLeader($conn,$institution_id,$hod_id)) {
            return ['status'=>'error','message'=>'Select an active program head from this institution.'];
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

        $current = $conn->prepare('SELECT id FROM departments WHERE institution_id=? AND id=? AND archived_at IS NULL');
        $current->execute([$institution_id,$dept_id]);
        if (!$current->get_result()->fetch_row()) return ['status'=>'error','message'=>'Program group not found.'];
        $stmt = $conn->prepare("UPDATE departments SET name=?, hod_id=?, description=? WHERE id=? AND institution_id=? AND archived_at IS NULL");
        $stmt->bind_param("sisii", $name, $hod_id, $description, $dept_id, $institution_id);
        if ($stmt->execute()) {
            self::clearDirectoryCache($institution_id);
            $hod_log = 'None';
            if ($hod_id) {
                $gh = $conn->prepare("SELECT name FROM users WHERE id = ? AND institution_id=?");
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
     * Capacity is shared across sessions. Use the busiest open or upcoming session.
     */
    private static function peakOccupancy(mysqli $db, int $tenant, int $id, bool $allYears = false): int {
        $sessions = $db->prepare('SELECT id FROM academic_sessions WHERE institution_id=? AND (is_active=1 OR end_date >= CURRENT_DATE OR start_date>CURRENT_DATE)');
        $sessions->execute([$tenant]);
        $service = new ProgramCapacityService($db, $tenant);
        $peak = 0;
        foreach ($sessions->get_result() as $session) {
            $usage = $service->getProgramCapacity($id, (int)$session['id']);
            $occupied = $allYears
                ? $usage['total_enrolled'] + $usage['total_provisional'] + $usage['public_reservation_count']
                : $usage['occupancy'];
            $peak = max($peak, $occupied);
        }
        return $peak;
    }

    public static function changeArchiveState(mysqli $db, int $tenant, int $id, bool $group, bool $archive, string $actor): array {
        return self::programWrite($db, $tenant, static function () use ($db, $tenant, $id, $group, $archive, $actor) {
            $select = $db->prepare($group
                ? 'SELECT name, archived_at FROM departments WHERE institution_id=? AND id=? FOR UPDATE'
                : 'SELECT t.name, t.archived_at, d.archived_at AS parent_archive FROM technologies t
                   JOIN departments d ON d.id=t.dept_id WHERE d.institution_id=? AND t.id=? FOR UPDATE');
            $select->execute([$tenant, $id]);
            $row = $select->get_result()->fetch_assoc();
            if (!$row || ($row['archived_at'] !== null) === $archive) {
                return ['status'=>'error', 'message'=>'Record missing or already changed. Refresh the program list.'];
            }
            if (!empty($row['parent_archive'])) {
                return ['status'=>'error', 'message'=>'Restore the program group first.'];
            }
            if ($archive && $group) {
                $children = $db->prepare('SELECT 1 FROM technologies t JOIN departments d ON d.id=t.dept_id
                    WHERE d.institution_id=? AND d.id=? AND t.archived_at IS NULL LIMIT 1 FOR UPDATE');
                $children->execute([$tenant, $id]);
                if ($children->get_result()->fetch_row()) {
                    return ['status'=>'error', 'message'=>'Archive the active programs in this group first.'];
                }
            } elseif ($archive && self::peakOccupancy($db, $tenant, $id, true) > 0) {
                return ['status'=>'error', 'message'=>'This program has enrolled or reserved seats in a current or future session.'];
            }
            $write = $db->prepare($group
                ? 'UPDATE departments SET archived_at=IF(?,CURRENT_TIMESTAMP,NULL) WHERE institution_id=? AND id=?'
                : 'UPDATE technologies t JOIN departments d ON d.id=t.dept_id
                   SET t.archived_at=IF(?,CURRENT_TIMESTAMP,NULL) WHERE d.institution_id=? AND t.id=?');
            if (!$write->execute([(int)$archive, $tenant, $id]) || $write->affected_rows !== 1) {
                throw new RuntimeException();
            }
            $action = ($group ? 'DEPT_' : 'TECH_') . ($archive ? 'ARCHIVE' : 'RESTORE');
            $message = ($group ? 'Program group' : 'Program') . ($archive ? ' archived.' : ' restored.');
            logAdminAction($db, $tenant, $actor, $action, "$message {$row['name']} (ID: $id)");
            return ['status'=>'success', 'message'=>$message];
        });
    }

    public static function deleteDepartment(mysqli $conn, int $institution_id, int $dept_id, string $user_email): array {
        return self::removeProgramRecord($conn,$institution_id,$dept_id,true,$user_email);
    }

    public static function deleteTechnology(mysqli $conn, int $institution_id, int $tech_id, string $user_email): array {
        return self::removeProgramRecord($conn,$institution_id,$tech_id,false,$user_email);
    }

    private static function removeProgramRecord(mysqli $db, int $tenant, int $id, bool $group, string $actor): array {
        return self::programWrite($db,$tenant,static function() use ($db,$tenant,$id,$group,$actor) {
            $select = $db->prepare($group
                ? 'SELECT name FROM departments WHERE institution_id=? AND id=? AND archived_at IS NULL FOR UPDATE'
                : 'SELECT t.name FROM technologies t JOIN departments d ON d.id=t.dept_id WHERE d.institution_id=? AND t.id=? AND t.archived_at IS NULL AND d.archived_at IS NULL FOR UPDATE');
            $select->execute([$tenant,$id]);
            $name = $select->get_result()->fetch_column();
            if ($name === false) return ['status'=>'error','message'=>'Record not found.'];
            $link = self::dependency($db,$tenant,$id,$group);
            if ($link) return ['status'=>'error','message'=>"Cannot remove this record because it is linked to $link."];
            $delete = $db->prepare($group
                ? 'DELETE FROM departments WHERE institution_id=? AND id=? AND archived_at IS NULL'
                : 'DELETE t FROM technologies t JOIN departments d ON d.id=t.dept_id WHERE d.institution_id=? AND t.id=?');
            if (!$delete->execute([$tenant,$id]) || $delete->affected_rows !== 1) throw new RuntimeException();
            logAdminAction($db,$tenant,$actor,$group ? 'DEPT_DELETE' : 'TECH_DELETE',"Removed $name (ID: $id)");
            return ['status'=>'success','message'=>$group ? 'Department deleted.' : 'Program deleted.'];
        });
    }

    public static function addTechnology(mysqli $conn, int $institution_id, int $dept_id, string $name, ?int $coordinator_id, string $description, string $user_email, ?int $seat_capacity = 0, ?string $code = null): array {
        return self::saveProgram($conn,$institution_id,null,$dept_id,$name,$coordinator_id,$description,$user_email,$seat_capacity,$code);
    }

    public static function editTechnology(mysqli $conn, int $institution_id, int $tech_id, string $name, ?int $coordinator_id, string $description, string $user_email, ?int $seat_capacity = null, ?string $code = null): array {
        return self::saveProgram($conn,$institution_id,$tech_id,null,$name,$coordinator_id,$description,$user_email,$seat_capacity,$code);
    }

    private static function saveProgram(mysqli $db, int $tenant, ?int $id, ?int $group, string $name, ?int $leader,
        string $description, string $actor, ?int $capacity, ?string $code): array {
        $name = trim($name);
        if ($name === '' || mb_strlen($name)>100) return ['status'=>'error','message'=>'Enter a program name of up to 100 characters.'];
        if ($capacity !== null && ($capacity < 0 || $capacity > 4294967295)) return ['status'=>'error','message'=>'Enter a valid whole-number capacity.'];
        if ($code !== null) {
            $code = strtoupper(trim($code));
            if (!preg_match('/^[A-Z0-9][A-Z0-9._ -]{0,19}$/D',$code)) {
                return ['status'=>'error','message'=>'Enter a program code of 1–20 letters, digits, spaces, dots, underscores or hyphens.'];
            }
        }
        return self::programWrite($db,$tenant,static function() use ($db,$tenant,$id,$group,$name,$leader,$description,$actor,$capacity,$code) {
            if (!self::eligibleLeader($db,$tenant,$leader)) return ['status'=>'error','message'=>'Choose an active coordinator from this institution.'];
            if ($id !== null) {
                $current = $db->prepare('SELECT t.dept_id,t.seat_capacity,t.code FROM technologies t JOIN departments d ON d.id=t.dept_id WHERE d.institution_id=? AND t.id=? AND t.archived_at IS NULL AND d.archived_at IS NULL FOR UPDATE');
                $current->execute([$tenant,$id]);
                $row = $current->get_result()->fetch_assoc();
                if (!$row) return ['status'=>'error','message'=>'Program not found.'];
                $group = (int)$row['dept_id'];
                $code ??= $row['code'];
                $old = (int)$row['seat_capacity'];
                $capacity ??= $old;
                if ($capacity > 0 && (!$old || $capacity < $old)) {
                    $occupied = self::peakOccupancy($db, $tenant, $id);
                    if ($capacity < $occupied) {
                        return ['status'=>'error','message'=>"Capacity must cover all $occupied occupied seats, including reservations."];
                    }
                }
            } else {
                $parent = $db->prepare('SELECT id FROM departments WHERE institution_id=? AND id=? AND archived_at IS NULL FOR UPDATE');
                $parent->execute([$tenant,$group]);
                if (!$parent->get_result()->fetch_row()) return ['status'=>'error','message'=>'Program group not found.'];
                $capacity ??= 0;
            }
            $dup = $db->prepare("SELECT 1 FROM technologies t JOIN departments d ON d.id=t.dept_id
                WHERE d.institution_id=? AND t.id<>? AND ((t.dept_id=? AND LOWER(TRIM(t.name))=LOWER(?))
                OR UPPER(TRIM(t.code))=UPPER(?) OR LOWER(TRIM(t.name))=LOWER(?) OR UPPER(TRIM(t.code))=UPPER(?)) LIMIT 1");
            $dup->execute([$tenant,$id ?? 0,$group,$name,$code,$code,$name]);
            if ($dup->get_result()->fetch_row()) return ['status'=>'error','message'=>'This program name or code conflicts with another program.'];
            if ($id === null) {
                $write = $db->prepare('INSERT INTO technologies (dept_id,name,code,coordinator_id,description,seat_capacity) VALUES (?,?,?,?,?,?)');
                if (!$write->execute([$group,$name,$code,$leader,$description,$capacity])) throw new RuntimeException();
                $saved = (int)$db->insert_id;
            } else {
                $write = $db->prepare('UPDATE technologies t JOIN departments d ON d.id=t.dept_id SET t.name=?,t.code=?,t.coordinator_id=?,t.description=?,t.seat_capacity=? WHERE d.institution_id=? AND t.id=?');
                if (!$write->execute([$name,$code,$leader,$description,$capacity,$tenant,$id])) throw new RuntimeException();
                $saved = $id;
            }
            logAdminAction($db,$tenant,$actor,$id === null ? 'TECH_ADD' : 'TECH_EDIT',"Program $name (ID: $saved), code $code, capacity $capacity, coordinator " . ($leader ?? 'unassigned'));
            return ['status'=>'success','id'=>$saved,'message'=>$id === null ? 'Program added.' : 'Program updated.'];
        });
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

    private static function clearDirectoryCache(int $tenant): void {
        unset(self::$deptCache[$tenant], self::$techCache[$tenant], self::$treeCache[$tenant]);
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
        $stmt = $conn->prepare("SELECT id, name FROM departments WHERE institution_id = ? AND archived_at IS NULL ORDER BY name ASC");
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
                                WHERE d.institution_id = ? AND d.archived_at IS NULL AND t.archived_at IS NULL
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
        $dept_stmt = $conn->prepare("SELECT id, name FROM departments WHERE institution_id = ? AND archived_at IS NULL ORDER BY name ASC");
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

        $prog_stmt = $conn->prepare("SELECT id, dept_id, name FROM technologies WHERE archived_at IS NULL AND dept_id IN (SELECT id FROM departments WHERE institution_id = ? AND archived_at IS NULL) ORDER BY name ASC");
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
    public static function getDepartmentStaffRoster(mysqli $conn, int $institution_id, ?int $dept_id = null, int $session_id = -1): array {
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
                             WHERE ut2.user_id = u.id AND t2.dept_id = d.id AND t2.archived_at IS NULL),
                            ''
                        ) as assigned_programs,
                        (SELECT COUNT(DISTINCT s.id)
                         FROM subjects s
                         WHERE s.teacher_id = u.id
                           AND s.institution_id = u.institution_id
                           AND (s.is_archived = 0 OR s.is_archived IS NULL)
                           AND EXISTS (
                               SELECT 1 FROM technologies st
                               WHERE st.id = s.technology_id AND st.dept_id = d.id AND st.archived_at IS NULL
                           )) as subjects_count,
                        (SELECT COUNT(DISTINCT tt.id)
                         FROM timetables tt
                          WHERE tt.staff_id = u.id
                            AND tt.institution_id = u.institution_id
                            AND (? <= 0 OR tt.session_id = ?)
                            AND (tt.is_break = 0 OR tt.is_break IS NULL)
                           AND EXISTS (
                               SELECT 1 FROM technologies tt_tech
                               WHERE tt_tech.id = tt.technology_id AND tt_tech.dept_id = d.id AND tt_tech.archived_at IS NULL
                           )) as weekly_periods
                    FROM users u
                    JOIN departments d ON d.id = ? AND d.institution_id = u.institution_id
                    WHERE u.institution_id = ?
                      AND " . self::ROSTER_FILTER . "
                    ORDER BY (CASE WHEN d.hod_id = u.id THEN 0 ELSE 1 END), u.name ASC";
            $stmt = $conn->prepare($sql);
            if (!$stmt) return [];
            $stmt->bind_param("iiii", $session_id, $session_id, $dept_id, $institution_id);
        } else {
            $sql = "SELECT DISTINCT
                        u.id, u.name, u.email, u.role, u.designation, u.phone, u.profile_photo,
                        (CASE WHEN u.blocked = 1 THEN 'blocked' ELSE 'active' END) as status,
                        COALESCE(d.id, 0) as dept_id, COALESCE(d.name, 'Unassigned') as dept_name,
                        COALESCE(
                            (SELECT GROUP_CONCAT(DISTINCT t2.name ORDER BY t2.name SEPARATOR ', ')
                              FROM user_technologies ut2
                              JOIN technologies t2 ON ut2.technology_id = t2.id
                              WHERE ut2.user_id = u.id AND t2.archived_at IS NULL AND EXISTS (SELECT 1 FROM departments dg WHERE dg.id=t2.dept_id AND dg.institution_id=u.institution_id AND dg.archived_at IS NULL)),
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
                            AND (? <= 0 OR tt.session_id = ?)
                            AND (tt.is_break = 0 OR tt.is_break IS NULL)) as weekly_periods
                    FROM users u
                    LEFT JOIN departments d ON u.department_id = d.id AND d.institution_id = u.institution_id
                    WHERE u.institution_id = ?
                      AND u.role NOT IN ('super_admin', 'student', 'parent')
                      AND COALESCE(u.blocked,0)=0 AND COALESCE(u.staff_status,'active')='active'
                    ORDER BY u.name ASC";
            $stmt = $conn->prepare($sql);
            if (!$stmt) return [];
            $stmt->bind_param("iii", $session_id, $session_id, $institution_id);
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
        $where_sess = ($session_id > 0) ? " AND a.session_id = ? " : "";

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
                JOIN technologies t ON t.id=COALESCE(a.technology_id,s.technology_id)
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
        $overall_rate  = $total_records > 0 ? round(($attended / $total_records) * 100, 1) : null;

        // 2. 7-day rate
        $sql7 = "SELECT
                    COUNT(*) as total_7,
                    SUM(CASE WHEN a.status IN ('present', 'late') THEN 1 ELSE 0 END) as attended_7
                 FROM attendance a
                 JOIN students s ON a.student_id = s.id AND s.institution_id = a.institution_id
                 JOIN technologies t ON t.id=COALESCE(a.technology_id,s.technology_id)
                 JOIN departments d ON t.dept_id = d.id AND d.institution_id = a.institution_id
                 WHERE a.institution_id = ?
                   AND a.date BETWEEN DATE_SUB(CURDATE(), INTERVAL 6 DAY) AND CURDATE()
                   $where_dept $where_sess";
        $stmt7 = $conn->prepare($sql7);
        $seven_day_rate = null;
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
        $where_stud_sess = ($session_id > 0) ? " AND s.session_id = ? " : "";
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
                        (SELECT COUNT(*) FROM students en WHERE en.institution_id=d.institution_id
                            AND en.technology_id=t.id AND en.status='active' AND (?=-1 OR en.session_id=?)) as enrolled_students
                     FROM technologies t
                     JOIN departments d ON t.dept_id=d.id
                     LEFT JOIN (attendance a INNER JOIN students s ON s.id=a.student_id AND s.institution_id=a.institution_id)
                       ON COALESCE(a.technology_id,s.technology_id)=t.id AND a.institution_id=d.institution_id
                       AND (?=-1 OR a.session_id=?)
                     WHERE d.institution_id = ? $where_dept
                     GROUP BY d.institution_id, t.id, t.name
                     ORDER BY t.name ASC";
        $stmt_prog = $conn->prepare($sql_prog);
        if ($stmt_prog) {
            if ($dept_id !== null && $dept_id > 0) {
                $stmt_prog->bind_param("iiiiii", $session_id, $session_id, $session_id, $session_id, $institution_id, $dept_id);
            } else {
                $stmt_prog->bind_param("iiiii", $session_id, $session_id, $session_id, $session_id, $institution_id);
            }
            $stmt_prog->execute();
            $res_prog = $stmt_prog->get_result();
            while ($p = $res_prog->fetch_assoc()) {
                $p_tot = (int)($p['total_records'] ?? 0);
                $p_att = (int)($p['attended_records'] ?? 0);
                $p['attendance_rate'] = $p_tot > 0 ? round(($p_att / $p_tot) * 100, 1) : null;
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
