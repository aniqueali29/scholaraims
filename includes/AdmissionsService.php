<?php
/**
 * ScholarAIMS - Admissions & Registration Management Service
 * Encapsulates online application review, document inspection, fuzzy department matching,
 * automated student enrollment, and sanitized CSV exports.
 */

if (!defined('CSP_NONCE') && !defined('MYSQLI_STORE_RESULT')) {
    // Basic protection against direct execution if constants aren't defined
}

require_once(__DIR__ . '/email_service.php');
require_once(__DIR__ . '/StaffPasswordTokenService.php');
require_once(__DIR__ . '/student_security_helpers.php');

class AdmissionsService {
    private mysqli $conn;
    private int $institutionId;
    private ?int $activeSessionId;

    public function __construct(mysqli $conn, int $institutionId, ?int $activeSessionId = null) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->activeSessionId = $activeSessionId;
    }

    private function buildOverviewWhere(array $filters): array {
        $whereClauses = ["sess.institution_id = ?"];
        $types = "i";
        $params = [$this->institutionId];

        $search = trim($filters['search'] ?? '');
        if ($search !== '') {
            $like = '%' . $search . '%';
            $whereClauses[] = "(s.reference_id LIKE ? OR EXISTS (SELECT 1 FROM reg_submission_data rd WHERE rd.submission_id = s.id AND rd.field_value LIKE ?))";
            $types .= "ss";
            $params[] = $like;
            $params[] = $like;
        }

        $statusFilter = trim($filters['status'] ?? '');
        if ($statusFilter !== '') {
            $whereClauses[] = "s.status = ?";
            $types .= "s";
            $params[] = $statusFilter;
        }

        $sessionFilter = (int)($filters['session_id'] ?? 0);
        if ($sessionFilter > 0) {
            $whereClauses[] = "s.session_id = ?";
            $types .= "i";
            $params[] = $sessionFilter;
        }

        return [" WHERE " . implode(" AND ", $whereClauses), $types, $params];
    }

    /**
     * Retrieve paginated admissions submissions with filters and global stats
     */
    public function getOverview(array $filters = [], int $page = 1, int $perPage = 100): array {
        $search = trim($filters['search'] ?? '');
        $status_filter = trim($filters['status'] ?? '');
        $session_filter = trim($filters['session_id'] ?? '');

        [$where_sql, $where_types, $where_params] = $this->buildOverviewWhere($filters);

        // Count Total
        $count_stmt = $this->conn->prepare("SELECT COUNT(*) as total FROM reg_submissions s JOIN academic_sessions sess ON s.session_id = sess.id $where_sql");
        $count_stmt->bind_param($where_types, ...$where_params);
        $count_stmt->execute();
        $count_res = $count_stmt->get_result();
        $total_records = intval($count_res->fetch_assoc()['total'] ?? 0);
        $count_stmt->close();
        $total_pages = max(1, ceil($total_records / $perPage));
        $offset = ($page - 1) * $perPage;

        // Submissions
        $submissions = [];
        $sql = "SELECT s.*, sess.name as session_name 
                FROM reg_submissions s 
                JOIN academic_sessions sess ON s.session_id = sess.id 
                $where_sql 
                ORDER BY s.created_at DESC 
                LIMIT ? OFFSET ?";

        $list_stmt = $this->conn->prepare($sql);
        $list_types = $where_types . "ii";
        $list_params = [...$where_params, $perPage, $offset];
        $list_stmt->bind_param($list_types, ...$list_params);
        $list_stmt->execute();
        $res = $list_stmt->get_result();
        if ($res) {
            $nameStmt = $this->conn->prepare("SELECT rd.field_value FROM reg_submission_data rd JOIN reg_submissions s ON rd.submission_id = s.id JOIN academic_sessions sess ON s.session_id = sess.id WHERE rd.submission_id = ? AND sess.institution_id = ? AND (rd.field_name LIKE '%name%' OR rd.field_name LIKE '%full_name%') LIMIT 1");
            while ($row = $res->fetch_assoc()) {
                $sid = intval($row['id']);
                $nameStmt->bind_param("ii", $sid, $this->institutionId);
                $nameStmt->execute();
                $nameRes = $nameStmt->get_result();
                $row['applicant_name'] = ($nameRes && $nameRes->num_rows > 0) ? $nameRes->fetch_assoc()['field_value'] : 'Unknown Applicant';
                $submissions[] = $row;
            }
            $nameStmt->close();
        }
        $list_stmt->close();

        // Global KPI Stats (unpaginated with current filters)
        $stats_sql = "SELECT 
            COUNT(CASE WHEN s.status = 'pending' THEN 1 END) as pending_count,
            COUNT(CASE WHEN s.status = 'approved' THEN 1 END) as approved_count,
            AVG(s.evaluation_score) as avg_score,
            COUNT(*) as total
            FROM reg_submissions s 
            JOIN academic_sessions sess ON s.session_id = sess.id
            $where_sql";
        $stats_stmt = $this->conn->prepare($stats_sql);
        $stats_stmt->bind_param($where_types, ...$where_params);
        $stats_stmt->execute();
        $stats_res = $stats_stmt->get_result()->fetch_assoc();
        $stats_stmt->close();

        // Available Academic Sessions
        $available_sessions = [];
        $sess_stmt = $this->conn->prepare("SELECT id, name FROM academic_sessions WHERE institution_id = ? ORDER BY id DESC");
        if ($sess_stmt) {
            $sess_stmt->bind_param("i", $this->institutionId);
            $sess_stmt->execute();
            $sess_res = $sess_stmt->get_result();
            while ($sr = $sess_res->fetch_assoc()) $available_sessions[] = $sr;
            $sess_stmt->close();
        }

        return [
            'submissions'        => $submissions,
            'total_records'      => $total_records,
            'total_pages'        => $total_pages,
            'page'               => $page,
            'per_page'           => $perPage,
            'offset'             => $offset,
            'total_overall'      => intval($stats_res['total'] ?? 0),
            'pending_count'      => intval($stats_res['pending_count'] ?? 0),
            'approved_count'     => intval($stats_res['approved_count'] ?? 0),
            'avg_score'          => floatval($stats_res['avg_score'] ?? 0),
            'available_sessions' => $available_sessions,
            'search'             => $search,
            'status_filter'      => $status_filter,
            'session_filter'     => $session_filter
        ];
    }

    /**
     * Update application status (approve / reject)
     */
    public function updateStatus(int $submissionId, string $status, ?string $reason, string $userEmail): array {
        $this->conn->begin_transaction();
        try {
            // Ownership Check
            $check = $this->conn->prepare("SELECT s.id FROM reg_submissions s JOIN academic_sessions sess ON s.session_id = sess.id WHERE s.id = ? AND sess.institution_id = ? FOR UPDATE");
            $check->bind_param("ii", $submissionId, $this->institutionId);
            $check->execute();
            if ($check->get_result()->num_rows === 0) {
                $check->close();
                throw new Exception('Unauthorized or application not found.');
            }
            $check->close();

            $stmt = $this->conn->prepare("UPDATE reg_submissions s JOIN academic_sessions sess ON s.session_id = sess.id SET s.status = ? WHERE s.id = ? AND sess.institution_id = ?");
            $stmt->bind_param("sii", $status, $submissionId, $this->institutionId);
            if (!$stmt->execute()) {
                throw new Exception($stmt->error);
            }
            $stmt->close();

            $email = '';
            $name = 'Applicant';
            $reasonText = $reason ?: 'Not specified';

            if ($status === 'rejected') {
                $q_stmt = $this->conn->prepare("SELECT rd.field_name, rd.field_value FROM reg_submission_data rd JOIN reg_submissions s ON rd.submission_id = s.id JOIN academic_sessions sess ON s.session_id = sess.id WHERE rd.submission_id = ? AND sess.institution_id = ? AND rd.field_name IN ('email', 'full_name', 'name')");
                $q_stmt->bind_param("ii", $submissionId, $this->institutionId);
                $q_stmt->execute();
                $q = $q_stmt->get_result();
                while ($rd = $q->fetch_assoc()) {
                    if ($rd['field_name'] == 'email') $email = $rd['field_value'];
                    if (strpos($rd['field_name'], 'name') !== false) $name = $rd['field_value'];
                }
                $q_stmt->close();
                
                logAdminAction($this->conn, $this->institutionId, $userEmail, "ADMISSION_STATUS_UPDATE", "Rejected admission application ID: $submissionId (Applicant: $name) for reason: $reasonText");
            } else {
                logAdminAction($this->conn, $this->institutionId, $userEmail, "ADMISSION_STATUS_UPDATE", "Updated admission application ID: $submissionId status to: $status");
            }

            $this->conn->commit();

            // Dispatch notification safely after commit
            if ($status === 'rejected' && !empty($email)) {
                try {
                    EmailService::sendApplicationRejected($email, $name, $reasonText);
                } catch (Throwable $e) {
                    error_log("Failed to send rejection email: " . $e->getMessage());
                }
            }

            return ['success' => true];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Delete an admission submission and its field values
     */
    public function deleteSubmission(int $submissionId, string $userEmail): array {
        $this->conn->begin_transaction();
        try {
            // Ownership Check
            $check = $this->conn->prepare("SELECT s.id FROM reg_submissions s JOIN academic_sessions sess ON s.session_id = sess.id WHERE s.id = ? AND sess.institution_id = ? FOR UPDATE");
            $check->bind_param("ii", $submissionId, $this->institutionId);
            $check->execute();
            if ($check->get_result()->num_rows === 0) {
                $check->close();
                throw new Exception('Unauthorized or application not found.');
            }
            $check->close();

            // Delete child data rows first
            $del_data = $this->conn->prepare("DELETE rd FROM reg_submission_data rd JOIN reg_submissions s ON rd.submission_id = s.id JOIN academic_sessions sess ON s.session_id = sess.id WHERE rd.submission_id = ? AND sess.institution_id = ?");
            $del_data->bind_param("ii", $submissionId, $this->institutionId);
            $del_data->execute();
            $del_data->close();

            $del_stmt = $this->conn->prepare("DELETE s FROM reg_submissions s JOIN academic_sessions sess ON s.session_id = sess.id WHERE s.id = ? AND sess.institution_id = ?");
            $del_stmt->bind_param("ii", $submissionId, $this->institutionId);
            if (!$del_stmt->execute()) {
                throw new Exception($del_stmt->error);
            }
            $del_stmt->close();

            logAdminAction($this->conn, $this->institutionId, $userEmail, "ADMISSION_DELETE", "Deleted admission application ID: $submissionId");

            $this->conn->commit();
            return ['success' => true];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Get dynamic submission fields for review modal
     */
    public function getSubmissionDetails(int $submissionId): array {
        if (!$this->submissionBelongsToInstitution($submissionId)) {
            return ['success' => false, 'message' => 'Application not found or access denied.'];
        }

        $data = [];
        $stmt = $this->conn->prepare("SELECT d.field_name, d.field_value FROM reg_submission_data d JOIN reg_submissions s ON d.submission_id = s.id JOIN academic_sessions sess ON s.session_id = sess.id WHERE d.submission_id = ? AND sess.institution_id = ?");
        $stmt->bind_param("ii", $submissionId, $this->institutionId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) $data[] = $row;
        $stmt->close();

        return ['success' => true, 'data' => $data];
    }

    /**
     * Prepare enrollment conversion modal data with fuzzy department/course matching
     */
    public function prepareEnrollment(int $submissionId, ?int $activeSessionId = null): array {
        // Fetch submission basic info
        $sub_stmt = $this->conn->prepare("
            SELECT s.*
            FROM reg_submissions s
            JOIN academic_sessions sess ON s.session_id = sess.id
            WHERE s.id = ? AND sess.institution_id = ?
        ");
        $sub_stmt->bind_param("ii", $submissionId, $this->institutionId);
        $sub_stmt->execute();
        $sub = $sub_stmt->get_result()->fetch_assoc();
        $sub_stmt->close();

        if (!$sub) {
            return ['success' => false, 'message' => 'Application not found'];
        }

        // Fetch submission data for prepopulation
        $data = [];
        $data_stmt = $this->conn->prepare("SELECT d.field_name, d.field_value FROM reg_submission_data d JOIN reg_submissions s ON d.submission_id = s.id JOIN academic_sessions sess ON s.session_id = sess.id WHERE d.submission_id = ? AND sess.institution_id = ?");
        $data_stmt->bind_param("ii", $submissionId, $this->institutionId);
        $data_stmt->execute();
        $res = $data_stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $key = strtolower(trim($r['field_name']));
            $data[$key] = $r['field_value'];
        }
        $data_stmt->close();

        // Match Department explicitly if provided
        $dept_id = 0;
        $dept_matched_key = '';
        foreach ($data as $k => $v) {
            if (strpos($k, 'dept') !== false || strpos($k, 'department') !== false) {
                $dname = trim($v);
                $dept_matched_key = $k;
                $dchk = $this->conn->prepare("SELECT id FROM departments WHERE (name = ? OR name LIKE ?) AND institution_id = ?");
                $like_dname = '%' . $dname . '%';
                $dchk->bind_param("ssi", $dname, $like_dname, $this->institutionId);
                $dchk->execute();
                $dr = $dchk->get_result()->fetch_assoc();
                if ($dr) {
                    $dept_id = $dr['id'];
                }
                $dchk->close();
                break;
            }
        }

        $tech_id = 0;
        $tname = '';
        $matched_key = '';

        foreach ($data as $k => $v) {
            if (strpos($k, 'tech') !== false || strpos($k, 'course') !== false || 
                strpos($k, 'program') !== false || strpos($k, 'interest') !== false || 
                strpos($k, 'select') !== false || strpos($k, 'major') !== false) {
                $tname = trim($v);
                $matched_key = $k;
                break;
            }
        }

        if (!empty($tname)) {
            $all_techs_stmt = $this->conn->prepare("SELECT t.id, t.name, t.dept_id FROM technologies t JOIN departments d ON t.dept_id = d.id WHERE d.institution_id = ?");
            $best_match_id = 0;
            $best_match_dept = 0;
            $best_score = 0;
            $all_techs_res = null;
            if ($all_techs_stmt) {
                $all_techs_stmt->bind_param("i", $this->institutionId);
                $all_techs_stmt->execute();
                $all_techs_res = $all_techs_stmt->get_result();
            }
            if ($all_techs_res) {
                while ($at = $all_techs_res->fetch_assoc()) {
                    if (strtolower($at['name']) === strtolower($tname)) {
                        $best_match_id = $at['id'];
                        $best_match_dept = $at['dept_id'];
                        $best_score = 100;
                        break;
                    }
                    if (stripos($at['name'], $tname) !== false || stripos($tname, $at['name']) !== false) {
                        if (90 > $best_score) {
                            $best_score = 90;
                            $best_match_id = $at['id'];
                            $best_match_dept = $at['dept_id'];
                        }
                        continue;
                    }
                    similar_text(strtolower($tname), strtolower($at['name']), $pct);
                    if ($pct >= 50 && $pct > $best_score) {
                        $best_score = $pct;
                        $best_match_id = $at['id'];
                        $best_match_dept = $at['dept_id'];
                    }
                }
            }
            if ($all_techs_stmt) {
                $all_techs_stmt->close();
            }
            if ($best_match_id > 0) {
                $tech_id = $best_match_id;
                $dept_id = $best_match_dept;
            }
        }

        if ($dept_id == 0) {
            $dept_count_stmt = $this->conn->prepare("SELECT id FROM departments WHERE institution_id = ? LIMIT 2");
            if ($dept_count_stmt) {
                $dept_count_stmt->bind_param("i", $this->institutionId);
                $dept_count_stmt->execute();
                $dept_count_res = $dept_count_stmt->get_result();
                $dept_rows = $dept_count_res ? $dept_count_res->fetch_all(MYSQLI_ASSOC) : [];
                if (count($dept_rows) === 1) {
                    $dept_id = (int)$dept_rows[0]['id'];
                }
                $dept_count_stmt->close();
            }
        }

        // Dropdown options
        $sessions = [];
        $s_stmt = $this->conn->prepare("SELECT id, name FROM academic_sessions WHERE institution_id = ? ORDER BY id DESC");
        if ($s_stmt) {
            $s_stmt->bind_param("i", $this->institutionId);
            $s_stmt->execute();
            $res = $s_stmt->get_result();
            while ($r = $res->fetch_assoc()) $sessions[] = $r;
            $s_stmt->close();
        }

        $depts = [];
        $d_stmt = $this->conn->prepare("SELECT id, name FROM departments WHERE institution_id = ? ORDER BY name");
        if ($d_stmt) {
            $d_stmt->bind_param("i", $this->institutionId);
            $d_stmt->execute();
            $res = $d_stmt->get_result();
            while ($r = $res->fetch_assoc()) $depts[] = $r;
            $d_stmt->close();
        }

        $techs = [];
        $t_stmt = $this->conn->prepare("SELECT t.id, t.name, t.dept_id FROM technologies t JOIN departments d ON t.dept_id = d.id WHERE d.institution_id = ? ORDER BY t.name");
        if ($t_stmt) {
            $t_stmt->bind_param("i", $this->institutionId);
            $t_stmt->execute();
            $res = $t_stmt->get_result();
            while ($r = $res->fetch_assoc()) $techs[] = $r;
            $t_stmt->close();
        }

        $classes = [];
        $c_stmt = $this->conn->prepare("SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND class_name != '' UNION SELECT DISTINCT class_name FROM subjects WHERE institution_id = ? AND class_name != '' ORDER BY class_name");
        if ($c_stmt) {
            $c_stmt->bind_param("ii", $this->institutionId, $this->institutionId);
            $c_stmt->execute();
            $class_res = $c_stmt->get_result();
            while ($r = $class_res->fetch_assoc()) $classes[] = $r['class_name'];
            $c_stmt->close();
        }

        // Suggested Roll No: Year + Count
        $year = date('Y');
        $roll_q = $this->conn->prepare("SELECT COUNT(*) as total FROM students WHERE institution_id = ? AND roll_no LIKE ?");
        $year_like = $year . '%';
        $roll_q->bind_param("is", $this->institutionId, $year_like);
        $roll_q->execute();
        $count = $roll_q->get_result()->fetch_assoc()['total'] + 1;
        $suggested_roll = $year . str_pad($count, 3, '0', STR_PAD_LEFT);
        $roll_q->close();

        return [
            'success'           => true, 
            'submission'        => $sub,
            'data'              => $data,
            'tech_id'           => $tech_id,
            'dept_id'           => $dept_id,
            'sessions'          => $sessions,
            'depts'             => $depts,
            'techs'             => $techs,
            'classes'           => $classes,
            'suggested_roll'    => $suggested_roll,
            'active_session_id' => $activeSessionId ?: ($this->activeSessionId ?? 0),
            'tech_matched_key'  => $matched_key,
            'dept_matched_key'  => $dept_matched_key
        ];
    }

    /**
     * Complete enrollment: Create student, create user, approve submission, and send credentials
     */
    public function completeEnrollment(array $data, string $userEmail, array $institution): array {
        $sub_id       = intval($data['submission_id'] ?? 0);
        $roll_no      = sanitizeRollNumber($data['roll_no'] ?? '');
        $name         = sanitizeStudentName($data['full_name'] ?? '');
        $email        = trim($data['email'] ?? '');
        $phone        = trim($data['phone'] ?? '');
        $parent_phone = trim($data['parent_phone'] ?? '');
        $dept_id      = intval($data['department_id'] ?? 0);
        $tech_id      = intval($data['technology_id'] ?? 0);
        $sess_id      = intval($data['session_id'] ?? 0);
        $class_name   = trim($data['class_name'] ?? 'N/A');
        $section      = trim($data['section'] ?? 'A');
        $gender       = in_array($data['gender'] ?? '', ['male', 'female', 'other']) ? $data['gender'] : 'male';
        $dob          = !empty($data['dob']) ? $data['dob'] : date('Y-m-d');
        $father_name  = trim($data['father_name'] ?? '');
        $address      = trim($data['address'] ?? '');
        $cnic         = trim($data['cnic'] ?? '');
        $student_image = $data['student_image'] ?? 'placeholder.png';

        if (empty($roll_no)) {
            return ['success' => false, 'message' => 'Roll number is required.'];
        }
        if (empty($name)) {
            return ['success' => false, 'message' => 'Full name is required.'];
        }

        if (rollNumberExists($this->conn, $this->institutionId, $roll_no)) {
            $safe_roll = htmlspecialchars($roll_no, ENT_QUOTES, 'UTF-8');
            return ['success' => false, 'message' => "Roll Number $safe_roll is already taken."];
        }

        $username = generateUniqueUsername($this->conn, $this->institutionId, $roll_no, $name);
        $placeholderPass = bin2hex(random_bytes(32));
        $hashed_pass = password_hash($placeholderPass, PASSWORD_DEFAULT);

        $this->conn->begin_transaction();
        try {
            $check = $this->conn->prepare("
                SELECT s.id
                FROM reg_submissions s
                JOIN academic_sessions sess ON s.session_id = sess.id
                WHERE s.id = ? AND sess.institution_id = ?
                FOR UPDATE
            ");
            $check->bind_param("ii", $sub_id, $this->institutionId);
            $check->execute();
            if ($check->get_result()->num_rows === 0) {
                $check->close();
                throw new Exception('Application not found or access denied.');
            }
            $check->close();

            if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception("Invalid email format provided.");
            }
            if (!empty($phone) && !preg_match('/^[0-9+ ]{7,20}$/', $phone)) {
                throw new Exception("Invalid phone number format.");
            }

            // 1. Create User
            $u_stmt = $this->conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, is_verified) VALUES (?, ?, ?, ?, ?, 'student', 1)");
            $u_stmt->bind_param("issss", $this->institutionId, $name, $email, $username, $hashed_pass);
            $u_stmt->execute();
            $user_id = $this->conn->insert_id;
            $u_stmt->close();

            // 2. Create Student
            $s_stmt = $this->conn->prepare("INSERT INTO students (institution_id, session_id, department_id, technology_id, roll_no, name, father_name, gender, dob, address, cnic, email, phone, parent_phone, class_name, section, username, student_image) 
                                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $s_stmt->bind_param("iiiissssssssssssss", $this->institutionId, $sess_id, $dept_id, $tech_id, $roll_no, $name, $father_name, $gender, $dob, $address, $cnic, $email, $phone, $parent_phone, $class_name, $section, $username, $student_image);
            $s_stmt->execute();
            $s_stmt->close();

            // 3. Mark Submission as Approved
            $appr_stmt = $this->conn->prepare("
                UPDATE reg_submissions s
                JOIN academic_sessions sess ON s.session_id = sess.id
                SET s.status = 'approved'
                WHERE s.id = ? AND sess.institution_id = ?
            ");
            $appr_stmt->bind_param("ii", $sub_id, $this->institutionId);
            $appr_stmt->execute();
            $appr_stmt->close();

            $this->conn->commit();

            // Send Application Approved Email
            $email_sent = false;
            if (!empty($email)) {
                try {
                    $token = StaffPasswordTokenService::issue($this->conn, $this->institutionId, $user_id, StaffPasswordTokenService::PURPOSE_SETUP);
                    if ($token) {
                        $email_sent = EmailService::sendApplicationApproved($email, $name, $username, $token['url'], $token['expires_in']);
                    }
                } catch (Throwable $e) {
                    error_log("Failed to send approval email: " . $e->getMessage());
                }
            }

            logAdminAction($this->conn, $this->institutionId, $userEmail, "ADMISSION_ENROLL_COMPLETE", "Completed enrollment for applicant: $name (Roll: $roll_no) (Username: $username)");

            return [
                'success'    => true, 
                'username'   => $username, 
                'email_sent' => $email_sent
            ];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['success' => false, 'message' => "Enrollment Error: " . $e->getMessage()];
        }
    }

    private function submissionBelongsToInstitution(int $submissionId): bool {
        $stmt = $this->conn->prepare("
            SELECT s.id
            FROM reg_submissions s
            JOIN academic_sessions sess ON s.session_id = sess.id
            WHERE s.id = ? AND sess.institution_id = ?
            LIMIT 1
        ");
        if (!$stmt) return false;
        $stmt->bind_param("ii", $submissionId, $this->institutionId);
        $stmt->execute();
        $found = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $found;
    }

    /**
     * Stream CSV export of filtered admission records
     */
    public function exportCsv(array $filters, string $userEmail): void {
        while (ob_get_level()) ob_end_clean();

        $search = trim($filters['search'] ?? '');
        $status_filter = trim($filters['status'] ?? '');
        $session_filter = trim($filters['session_id'] ?? '');

        $dl_status = !empty($status_filter) ? ucfirst(preg_replace('/[^a-zA-Z0-9]/', '', $status_filter)) : 'AllStatuses';
        $search_tag = !empty($search) ? '_Searched' : '';
        $filename = "Admissions_{$dl_status}{$search_tag}_" . date('Hi') . ".csv";

        [$where_sql, $where_types, $where_params] = $this->buildOverviewWhere($filters);
        $sql = "SELECT s.*, sess.name as session_name 
                FROM reg_submissions s 
                JOIN academic_sessions sess ON s.session_id = sess.id 
                $where_sql 
                ORDER BY s.created_at DESC";

        $submissions = [];
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param($where_types, ...$where_params);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res) {
            $nameStmt = $this->conn->prepare("SELECT rd.field_value FROM reg_submission_data rd JOIN reg_submissions s ON rd.submission_id = s.id JOIN academic_sessions sess ON s.session_id = sess.id WHERE rd.submission_id = ? AND sess.institution_id = ? AND (rd.field_name LIKE '%name%' OR rd.field_name LIKE '%full_name%') LIMIT 1");
            while ($row = $res->fetch_assoc()) {
                $sid = intval($row['id']);
                $nameStmt->bind_param("ii", $sid, $this->institutionId);
                $nameStmt->execute();
                $nameRes = $nameStmt->get_result();
                $row['applicant_name'] = ($nameRes && $nameRes->num_rows > 0) ? $nameRes->fetch_assoc()['field_value'] : 'Unknown Applicant';
                $submissions[] = $row;
            }
            $nameStmt->close();
        }
        $stmt->close();

        $dynamic_fields = [];
        $submission_values = [];
        if (!empty($submissions)) {
            $sub_ids = array_values(array_filter(array_map('intval', array_column($submissions, 'id')), static fn($id) => $id > 0));
            if (!empty($sub_ids)) {
                $placeholders = implode(',', array_fill(0, count($sub_ids), '?'));
                $data_stmt = $this->conn->prepare("SELECT d.submission_id, d.field_name, d.field_value FROM reg_submission_data d JOIN reg_submissions s ON d.submission_id = s.id JOIN academic_sessions sess ON s.session_id = sess.id WHERE d.submission_id IN ($placeholders) AND sess.institution_id = ?");
                $data_stmt->bind_param(str_repeat('i', count($sub_ids)) . 'i', ...[...$sub_ids, $this->institutionId]);
                $data_stmt->execute();
                $data_res = $data_stmt->get_result();
                if ($data_res) {
                    while ($d_row = $data_res->fetch_assoc()) {
                        $field = trim($d_row['field_name']);
                        $formatted_field = ucwords(str_replace('_', ' ', $field));
                        if (!in_array($formatted_field, $dynamic_fields)) {
                            $dynamic_fields[] = $formatted_field;
                        }
                        $submission_values[$d_row['submission_id']][$formatted_field] = $d_row['field_value'];
                    }
                }
                $data_stmt->close();
            }
        }

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store, no-cache');
        header('Pragma: no-cache');

        $output = fopen('php://output', 'w');
        $headers = array_merge(['Reference ID', 'Applicant Name', 'Evaluation Score', 'Session Name', 'Submission Date', 'Status'], $dynamic_fields);
        fputcsv($output, $headers);

        foreach ($submissions as $sub) {
            $row_data = [
                $sub['reference_id'],
                $sub['applicant_name'],
                number_format($sub['evaluation_score'], 1) . '%',
                $sub['session_name'],
                date('Y-m-d H:i:s', strtotime($sub['created_at'])),
                strtoupper($sub['status'])
            ];
            foreach ($dynamic_fields as $field) {
                $row_data[] = $submission_values[$sub['id']][$field] ?? '';
            }
            fputcsv($output, sanitizeCsvRow($row_data));
        }

        fclose($output);
        logAdminAction($this->conn, $this->institutionId, $userEmail, "ADMISSION_EXPORT", "Exported admissions records to CSV: $filename");
        exit;
    }

    /**
     * Export all uploaded attachments for a registration submission as a ZIP package
     */
    public function exportAttachments(int $submissionId): array {
        if (!class_exists('ZipArchive')) {
            return ['success' => false, 'code' => 500, 'message' => 'ZipArchive extension is not enabled on this server.'];
        }

        // Fetch submission details and verify institution ownership
        $refStmt = $this->conn->prepare("
            SELECT s.id, s.reference_id, s.payment_proof, sess.institution_id 
            FROM reg_submissions s 
            JOIN academic_sessions sess ON s.session_id = sess.id 
            WHERE s.id = ? AND sess.institution_id = ?
        ");
        if (!$refStmt) {
            return ['success' => false, 'code' => 500, 'message' => 'Database query preparation failed.'];
        }

        $refStmt->bind_param("ii", $submissionId, $this->institutionId);
        $refStmt->execute();
        $refResult = $refStmt->get_result();

        if ($refResult->num_rows === 0) {
            $refStmt->close();
            return ['success' => false, 'code' => 404, 'message' => 'Application record not found or access denied.'];
        }
        $subData = $refResult->fetch_assoc();
        $refId = $subData['reference_id'] ?: ('SUB_' . $submissionId);
        $refStmt->close();

        $filename = "Attachments_" . preg_replace('/[^\w.-]/', '_', $refId) . "_" . date('Y-m-d') . ".zip";
        $filepath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('sa_zip_') . ".zip";

        $zip = new ZipArchive();
        if ($zip->open($filepath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== TRUE) {
            return ['success' => false, 'code' => 500, 'message' => 'Failed to create temporary ZIP storage on server.'];
        }

        $uploadDirs = [
            dirname(__DIR__) . "/registration-portal/uploads/",
            dirname(__DIR__) . "/storage/registration_uploads/",
            dirname(__DIR__) . "/uploads/",
            dirname(__DIR__) . "/uploads/submissions/",
            dirname(__DIR__) . "/uploads/students/",
        ];

        $filesAdded = 0;
        $addedFileNames = [];

        // 1. Fetch submission data fields
        $stmt = $this->conn->prepare("
            SELECT d.field_name, d.field_value 
            FROM reg_submission_data d 
            JOIN reg_submissions s ON d.submission_id = s.id
            JOIN academic_sessions sess ON s.session_id = sess.id
            WHERE d.submission_id = ? AND sess.institution_id = ?
        ");
        if ($stmt) {
            $stmt->bind_param("ii", $submissionId, $this->institutionId);
            $stmt->execute();
            $res = $stmt->get_result();

            while ($row = $res->fetch_assoc()) {
                $fieldValue = $row['field_value'];
                if (empty($fieldValue)) continue;

                $sourcePath = $this->resolveRegistrationAttachmentPath($fieldValue, $uploadDirs);
                if ($sourcePath) {
                    $entryName = basename($sourcePath);
                    if (!isset($addedFileNames[$entryName])) {
                        $zip->addFile($sourcePath, $refId . "/" . $entryName);
                        $addedFileNames[$entryName] = true;
                        $filesAdded++;
                    }
                }
            }
            $stmt->close();
        }

        // 2. Include payment proof if present
        if (!empty($subData['payment_proof'])) {
            $sourcePath = $this->resolveRegistrationAttachmentPath($subData['payment_proof'], $uploadDirs);
            if ($sourcePath) {
                $entryName = basename($sourcePath);
                if (!isset($addedFileNames[$entryName])) {
                    $zip->addFile($sourcePath, $refId . "/payment_proof_" . $entryName);
                    $addedFileNames[$entryName] = true;
                    $filesAdded++;
                }
            }
        }

        $zip->close();
        $tempDir = sys_get_temp_dir();

        if ($filesAdded === 0) {
            if (file_exists($filepath) && strpos(realpath($filepath) ?: '', realpath($tempDir)) === 0) {
                @unlink($filepath);
            }
            return ['success' => false, 'code' => 404, 'message' => "No uploaded attachments found for application {$refId}."];
        }

        if (!file_exists($filepath)) {
            return ['success' => false, 'code' => 500, 'message' => 'Failed to locate generated ZIP file.'];
        }

        return [
            'success'  => true,
            'filepath' => $filepath,
            'filename' => $filename,
            'files_added' => $filesAdded
        ];
    }

    /**
     * Resolve safe attachment path ensuring non-traversal within upload roots
     */
    public function resolveRegistrationAttachmentPath($filename, array $uploadDirs): ?string {
        if (empty($filename) || !is_string($filename)) return null;
        $safeName = basename(trim($filename));
        if (empty($safeName) || in_array($safeName, ['.', '..', 'placeholder.png', 'student_default.png', 'default_staff.png'])) {
            return null;
        }
        foreach ($uploadDirs as $dir) {
            $fullPath = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $safeName;
            if (is_file($fullPath)) {
                $realBase = realpath($dir);
                $realPath = realpath($fullPath);
                if ($realBase && $realPath && strpos($realPath, $realBase) === 0) {
                    return $realPath;
                }
            }
        }
        return null;
    }
}

