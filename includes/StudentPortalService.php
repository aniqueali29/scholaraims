<?php
/**
 * StudentPortalService - Student Portal Core Domain & Dashboard Aggregator
 * 
 * ScholarAIMS Enterprise Architecture
 */
require_once(__DIR__ . '/AttachmentService.php');
require_once(__DIR__ . '/url_helpers.php');
require_once(__DIR__ . '/TimetableService.php');

class StudentPortalService {
    private $conn;
    private $institution_id;
    private $session_id;
    private $student_id;

    public function __construct(mysqli $conn, int $institution_id, int $session_id = -1, int $student_id = 0) {
        $this->conn = $conn;
        $this->institution_id = $institution_id;
        $this->session_id = $session_id;
        $this->student_id = $student_id;
    }

    /**
     * Retrieve student demographic profile with department/technology details
     */
    public function getStudentProfile(int $student_id): ?array {
        $stmt = $this->conn->prepare("
            SELECT s.id, s.name, s.email, s.username, s.roll_no, s.class_name, s.section, 
                   s.session_id, s.department_id, s.technology_id, s.student_image, 
                   s.gender, s.dob, s.father_name, s.cnic, s.phone, s.address, s.status,
                   u.email as user_email,
                   t.name as technology_name, d.name as department_name
            FROM students s 
            LEFT JOIN users u ON s.username = u.username AND u.institution_id = s.institution_id
            LEFT JOIN technologies t ON s.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id)
            LEFT JOIN departments d ON s.department_id = d.id AND d.institution_id = s.institution_id
            WHERE s.id = ? AND s.institution_id = ?");
        if (!$stmt) return null;
        
        $stmt->bind_param("ii", $student_id, $this->institution_id);
        $stmt->execute();
        $student = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        
        return $student ?: null;
    }

    /**
     * Handle student profile update submissions with tenant isolation
     */
    public function handleStudentProfileUpdate(int $student_id, array $postData): array {
        $updates = [];
        $types = "";
        $params = [];
        $message = "";
        $messageType = "";

        // Phone update currently disabled by administration policy
        if (!empty($updates) && empty($message)) {
            $sql = "UPDATE students SET " . implode(", ", $updates) . " WHERE id = ? AND institution_id = ?";
            $params[] = $student_id;
            $params[] = $this->institution_id;
            $types .= "ii";
            
            $stmt = $this->conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param($types, ...$params);
                if ($stmt->execute()) {
                    $message = "Profile details updated successfully.";
                    $messageType = "success";
                } else {
                    $message = "Error updating details: " . $this->conn->error;
                    $messageType = "danger";
                }
                $stmt->close();
            } else {
                $message = "Database error preparing statement.";
                $messageType = "danger";
            }
        } elseif (empty($message) && empty($updates)) {
            $message = "No changes detected.";
            $messageType = "info";
        }

        return [
            'status'  => $messageType === 'danger' ? 'error' : $messageType,
            'message' => $message,
            'type'    => $messageType
        ];
    }

    /**
     * Resolve student avatar URL across personal upload, registration photo, and fallback default
     */
    public function getStudentAvatarUrl(?array $student, ?string $user_email, int $user_id): string {
        $profilePic = '';
        $appBase = function_exists('getAppBaseUrl') ? getAppBaseUrl() : '/scholaraims/';

        // 1. Check for personal avatar first (hashed email)
        if ($user_email) {
            $email_hash = md5(strtolower(trim($user_email)));
            $upload_dir_abs = __DIR__ . '/../uploads/avatars/';
            $allowed_exts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            
            foreach ($allowed_exts as $ext) {
                $candidate = $upload_dir_abs . $email_hash . '.' . $ext;
                if (file_exists($candidate)) {
                    if (@getimagesize($candidate)) {
                        $mtime = filemtime($candidate);
                        $profilePic = $appBase . 'api/view_avatar.php?user_id=' . $user_id . '&v=' . rawurlencode((string)$mtime);
                        break;
                    }
                }
            }
        }

        // 2. Fallback to Student Table Image
        $imageFile = basename((string)($student['student_image'] ?? ''));
        if (empty($profilePic) && $imageFile !== '' && !in_array($imageFile, ['placeholder.png', 'student_default.png'], true)) {
            if (AttachmentService::resolveFilePath($imageFile)) {
                $profilePic = $appBase . 'attachment/' . rawurlencode($imageFile);
            }
        }

        // 3. Default Student Avatar Fallback
        if (empty($profilePic)) {
            $profilePic = $appBase . 'student_management/assets/img/student_default.png';
        }

        return $profilePic;
    }

    /**
     * Aggregate all student overview dashboard metrics and schedules
     */
    public function getStudentOverviewData(int $student_id, array $student): array {
        $class_name = $student['class_name'] ?? '';
        $section    = $student['section'] ?? '';
        $session_id = (int)($student['session_id'] ?? 0);
        $dept_id    = (int)($student['department_id'] ?? 0);
        $tech_id    = (int)($student['technology_id'] ?? 0);
        $inst_id    = $this->institution_id;

        // 1. Attendance Metrics (Total, Present, Absent, Percentage & Warning)
        $att_q = "SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present,
            SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent,
            SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late
            FROM attendance WHERE student_id = ? AND institution_id = ?";
        $att_total = 0;
        $att_present = 0;
        $att_absent = 0;
        $att_late = 0;
        $att_pct = 0.0;
        if ($stmt = $this->conn->prepare($att_q)) {
            $stmt->bind_param("ii", $student_id, $inst_id);
            $stmt->execute();
            $att = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($att && (int)$att['total'] > 0) {
                $att_total = (int)$att['total'];
                $att_present = (int)$att['present'];
                $att_absent = (int)$att['absent'];
                $att_late = (int)$att['late'];
                $att_pct = round(($att_present / $att_total) * 100, 1);
            }
        }
        $low_attendance = ($att_total > 0 && $att_pct < 75.0);

        // 2. Outstanding Fee Balance & Latest Invoice Details
        $fee_pending = 0.0;
        $latest_invoice = null;
        $fee_q = "SELECT SUM(total_amount - paid_amount) as pending FROM fee_invoices WHERE student_id = ? AND institution_id = ? AND status != 'paid'";
        if ($stmt = $this->conn->prepare($fee_q)) {
            $stmt->bind_param("ii", $student_id, $inst_id);
            $stmt->execute();
            $fee_pending = (float)($stmt->get_result()->fetch_assoc()['pending'] ?? 0.0);
            $stmt->close();
        }

        $inv_q = "SELECT id, title, due_date, total_amount, paid_amount, status, token, consumer_number 
                  FROM fee_invoices 
                  WHERE student_id = ? AND institution_id = ? 
                  ORDER BY id DESC LIMIT 1";
        if ($stmt = $this->conn->prepare($inv_q)) {
            $stmt->bind_param("ii", $student_id, $inst_id);
            $stmt->execute();
            $latest_invoice = $stmt->get_result()->fetch_assoc() ?: null;
            $stmt->close();
        }

        // 3. Today's Timetable Schedule with Teacher & Room
        $today_day = date('l');
        $activeSessionId = $this->session_id > 0 ? $this->session_id : $session_id;
        $portalTimetable = TimetableService::getStudentPortalTimetable(
            $this->conn,
            $student_id,
            $inst_id,
            $activeSessionId
        );
        $schedule = $portalTimetable['timetable'][$today_day] ?? [];

        // 4. Today's Online Classes
        $online_classes = [];
        $oc_q = "SELECT oc.*, s.subject_name, u.name as teacher_name 
                 FROM online_classes oc 
                 LEFT JOIN subjects s ON oc.subject_id = s.id AND s.institution_id = oc.institution_id
                 LEFT JOIN users u ON oc.created_by = u.id AND u.institution_id = oc.institution_id
                 WHERE oc.institution_id = ? AND (oc.class_name = ? OR oc.class_name = 'All')
                 AND oc.class_date = CURDATE()
                 AND (oc.section = ? OR oc.section IS NULL OR oc.section = '')
                 AND (oc.department_id = ? OR oc.department_id IS NULL OR oc.department_id = 0)
                 AND (oc.technology_id = ? OR oc.technology_id IS NULL OR oc.technology_id = 0)
                 ORDER BY oc.start_time ASC";
        if ($stmt = $this->conn->prepare($oc_q)) {
            $stmt->bind_param("issii", $inst_id, $class_name, $section, $dept_id, $tech_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $online_classes[] = $row;
            }
            $stmt->close();
        }

        // 5. Pending & Active Assignments
        $pending_assignments = [];
        $hw_q = "SELECT h.id, h.title, h.description, h.due_date, h.file_path, s.subject_name, u.name as teacher_name, sub.status as submission_status 
                 FROM homework h 
                 LEFT JOIN subjects s ON h.subject_id = s.id AND s.institution_id = h.institution_id
                 LEFT JOIN users u ON h.created_by = u.id AND u.institution_id = h.institution_id
                 LEFT JOIN homework_submissions sub ON h.id = sub.homework_id AND sub.student_id = ?
                 WHERE h.institution_id = ? 
                 AND h.class_name = ? 
                 AND (h.section = ? OR h.section = '0' OR h.section = '' OR h.section IS NULL) 
                 AND (h.session_id = ? OR h.session_id = 0)
                 AND (h.department_id = ? OR h.department_id IS NULL OR h.department_id = 0)
                 AND (h.technology_id = ? OR h.technology_id IS NULL OR h.technology_id = 0)
                 ORDER BY h.due_date ASC 
                 LIMIT 5";
        if ($stmt = $this->conn->prepare($hw_q)) {
            $stmt->bind_param("iissiii", $student_id, $inst_id, $class_name, $section, $session_id, $dept_id, $tech_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $pending_assignments[] = $row;
            }
            $stmt->close();
        }

        // 6. Upcoming & Active Quizzes for Student's Class
        $upcoming_quizzes = [];
        $quiz_q = "SELECT q.id, q.title, q.description, q.duration_minutes, q.total_marks, q.start_time, q.end_time, s.subject_name,
                          qa.status as attempt_status, qa.score as attempt_score 
                   FROM quizzes q 
                   LEFT JOIN subjects s ON q.subject_id = s.id AND s.institution_id = q.institution_id
                   LEFT JOIN quiz_attempts qa ON q.id = qa.quiz_id AND qa.student_id = ?
                   WHERE q.institution_id = ? 
                   AND q.class_name = ? 
                   AND (q.section = ? OR q.section = '0' OR q.section = '' OR q.section IS NULL)
                   AND (q.department_id = ? OR q.department_id IS NULL OR q.department_id = 0)
                   AND (q.technology_id = ? OR q.technology_id IS NULL OR q.technology_id = 0)
                   ORDER BY q.id DESC 
                   LIMIT 5";
        if ($stmt = $this->conn->prepare($quiz_q)) {
            $stmt->bind_param("iissii", $student_id, $inst_id, $class_name, $section, $dept_id, $tech_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $upcoming_quizzes[] = $row;
            }
            $stmt->close();
        }

        // 7. Recent Campus Announcements
        $announcements = [];
        $ann_q = "SELECT id, title, message, priority, category, attachment_path, created_at 
                  FROM announcements 
                  WHERE institution_id = ? AND (audience = 'all' OR audience = 'students') 
                  AND (target_class = 'all' OR target_class = ?) 
                  AND (session_id IS NULL OR session_id = ?)
                  ORDER BY created_at DESC LIMIT 5";
        if ($stmt = $this->conn->prepare($ann_q)) {
            $stmt->bind_param("isi", $inst_id, $class_name, $session_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $announcements[] = $row;
            }
            $stmt->close();
        }

        return [
            'attendance_percentage' => $att_pct,
            'attendance_total'      => $att_total,
            'attendance_present'    => $att_present,
            'attendance_absent'     => $att_absent,
            'attendance_late'       => $att_late,
            'low_attendance'        => $low_attendance,
            'fee_pending'           => $fee_pending,
            'latest_invoice'        => $latest_invoice,
            'schedule'              => $schedule,
            'online_classes'        => $online_classes,
            'pending_assignments'   => $pending_assignments,
            'upcoming_quizzes'      => $upcoming_quizzes,
            'announcements'         => $announcements
        ];
    }

    /**
     * Resolve user email address by user ID
     */
    public function getUserEmailById(int $userId): ?string {
        if ($userId <= 0) return null;
        $stmt = $this->conn->prepare("SELECT email FROM users WHERE id = ? AND institution_id = ?");
        if (!$stmt) return null;
        $stmt->bind_param("ii", $userId, $this->institution_id);
        $stmt->execute();
        $email = null;
        $stmt->bind_result($email);
        $fetched = $stmt->fetch();
        $stmt->close();
        return $fetched ? $email : null;
    }

    /**
     * Retrieve student portal announcements with student class resolution
     */
    public static function getStudentPortalAnnouncements(mysqli $conn, int $student_id, int $institution_id): array {
        $className = 'Class';
        $sessionId = 0;
        $stmt = $conn->prepare("SELECT class_name, session_id FROM students WHERE id = ? AND institution_id = ?");
        if ($stmt) {
            $stmt->bind_param("ii", $student_id, $institution_id);
            $stmt->execute();
            $student = $stmt->get_result()->fetch_assoc() ?: [];
            $className = $student['class_name'] ?? 'Class';
            $sessionId = (int)($student['session_id'] ?? 0);
            $stmt->close();
        }

        $sql = "SELECT a.*, n.id AS notification_id, COALESCE(n.is_read, 1) AS is_read
                FROM announcements a
                LEFT JOIN student_notifications n
                  ON n.institution_id = a.institution_id
                 AND n.student_id = ?
                 AND n.source_type = 'announcement'
                 AND n.source_id = a.id
                WHERE a.institution_id = ?
                  AND (a.audience = 'all' OR a.audience = 'students')
                  AND (a.target_class = 'all' OR a.target_class = ?)
                  AND (a.session_id IS NULL OR a.session_id = ?)
                ORDER BY a.created_at DESC";

        $announcements = [];
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("iisi", $student_id, $institution_id, $className, $sessionId);
            $stmt->execute();
            $announcements = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }

        return [
            'class_name'    => $className,
            'announcements' => $announcements
        ];
    }

    /**
     * Retrieve student subjects scoped to their academic placement.
     */
    public static function getStudentPortalSubjects(mysqli $conn, int $student_id, int $institution_id): ?array {
        $stmt = $conn->prepare("SELECT class_name, section, technology_id FROM students WHERE id = ? AND institution_id = ?");
        if (!$stmt) return null;
        $stmt->bind_param("ii", $student_id, $institution_id);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res->num_rows === 0) {
            $stmt->close();
            return null;
        }

        $student_data = $res->fetch_assoc();
        $class_name = $student_data['class_name'] ?? '';
        $section = $student_data['section'] ?? '';
        $technology_id = (int)($student_data['technology_id'] ?? 0);
        $stmt->close();

        if (!empty($class_name) && !preg_match('/^[A-Za-z0-9\s\-]+$/', $class_name)) {
            return ['error' => 'Invalid class name format detected.'];
        }

        $subjects = [];
        if ($class_name) {
            $sub_q = "SELECT s.id, s.subject_name, s.class_name, s.section, s.code,
                             s.subject_type, s.credit_hours, s.weekly_periods,
                             u.name AS teacher_name
                      FROM subjects s
                      LEFT JOIN users u ON u.id = s.teacher_id AND u.institution_id = s.institution_id
                      WHERE s.institution_id = ? AND s.class_name = ? AND COALESCE(s.is_archived, 0) = 0
                      AND (s.section = ? OR s.section = '' OR s.section IS NULL)
                      AND (s.technology_id = ? OR s.technology_id IS NULL OR s.technology_id = 0)
                      ORDER BY s.subject_name";
            $stmt = $conn->prepare($sub_q);
            if ($stmt) {
                $stmt->bind_param("issi", $institution_id, $class_name, $section, $technology_id);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) $subjects[] = $row;
                $stmt->close();
            }
        }

        return [
            'class_name' => $class_name,
            'section'    => $section,
            'technology_id' => $technology_id,
            'subjects'   => $subjects
        ];
    }

    /**
     * Verify student membership and retrieve class details for QR scanning
     */
    public static function verifyStudentMembership(mysqli $conn, int $student_id, int $institution_id): ?array {
        $stmt = $conn->prepare("SELECT id, name, class_name, section FROM students WHERE id = ? AND institution_id = ?");
        if (!$stmt) return null;
        $stmt->bind_param("ii", $student_id, $institution_id);
        $stmt->execute();
        $student = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $student ?: null;
    }
}
