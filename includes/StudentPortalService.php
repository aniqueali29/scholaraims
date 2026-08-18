<?php
/**
 * StudentPortalService - Student Portal Core Domain & Dashboard Aggregator
 * 
 * ScholarAIMS Enterprise Architecture
 */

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
            LEFT JOIN users u ON s.username = u.username
            LEFT JOIN technologies t ON s.technology_id = t.id 
            LEFT JOIN departments d ON s.department_id = d.id
            WHERE s.id = ?");
        if (!$stmt) return null;
        
        $stmt->bind_param("i", $student_id);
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

        // 1. Check for personal avatar first (hashed email)
        if ($user_email) {
            $email_hash = md5($user_email);
            $upload_dir_abs = __DIR__ . '/../uploads/avatars/';
            $allowed_exts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            
            foreach ($allowed_exts as $ext) {
                $candidate = $upload_dir_abs . $email_hash . '.' . $ext;
                if (file_exists($candidate)) {
                    if (@getimagesize($candidate)) {
                        $mtime = filemtime($candidate);
                        $profilePic = 'api/view_avatar.php?user_id=' . $user_id . '&v=' . $mtime;
                        break;
                    }
                }
            }
        }

        // 2. Fallback to Student Table Image
        if (empty($profilePic) && !empty($student['student_image']) && $student['student_image'] !== 'placeholder.png') {
            $candidate = __DIR__ . '/../registration-portal/uploads/' . $student['student_image'];
            if (file_exists($candidate)) {
                $profilePic = 'api/view_attachment.php?file=' . urlencode($student['student_image']);
            }
        }

        // 3. Default Student Avatar Fallback
        if (empty($profilePic)) {
            $profilePic = 'assets/img/student_default.png';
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

        // 1. Attendance Percentage
        $att_q = "SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present,
            SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent
            FROM attendance WHERE student_id = ?";
        $att_pct = 0.0;
        if ($stmt = $this->conn->prepare($att_q)) {
            $stmt->bind_param("i", $student_id);
            $stmt->execute();
            $att = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($att && (int)$att['total'] > 0) {
                $att_pct = round(((int)$att['present'] / (int)$att['total']) * 100, 1);
            }
        }

        // 2. Outstanding Fee Amount
        $fee_pending = 0.0;
        $fee_q = "SELECT SUM(total_amount - paid_amount) as pending FROM fee_invoices WHERE student_id = ? AND status != 'paid'";
        if ($stmt = $this->conn->prepare($fee_q)) {
            $stmt->bind_param("i", $student_id);
            $stmt->execute();
            $fee_pending = (float)($stmt->get_result()->fetch_assoc()['pending'] ?? 0.0);
            $stmt->close();
        }

        // 3. Today's Timetable Schedule
        $today_day = date('l');
        $schedule = [];
        $ts_q = "SELECT t.*, s.subject_name FROM timetables t 
                 LEFT JOIN subjects s ON t.subject_id = s.id 
                 WHERE t.institution_id = ? AND t.class_name = ? AND t.day_of_week = ? 
                 AND (t.section = ? OR t.section = '0' OR t.section = '' OR t.section IS NULL)
                 AND (t.department_id = ? OR t.department_id IS NULL OR t.department_id = 0)
                 AND (t.technology_id = ? OR t.technology_id IS NULL OR t.technology_id = 0)
                 ORDER BY t.start_time ASC";
        if ($stmt = $this->conn->prepare($ts_q)) {
            $stmt->bind_param("isssii", $inst_id, $class_name, $today_day, $section, $dept_id, $tech_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $schedule[] = $row;
            }
            $stmt->close();
        }

        // 4. Today's Online Classes
        $online_classes = [];
        $oc_q = "SELECT oc.*, s.subject_name FROM online_classes oc 
                 LEFT JOIN subjects s ON oc.subject_id = s.id
                 WHERE oc.institution_id = ? AND (oc.class_name = ? OR oc.class_name = 'All')
                 AND oc.class_date = CURDATE()
                 AND (oc.section = ? OR oc.section IS NULL OR oc.section = '')
                 AND (oc.department_id = ? OR oc.department_id IS NULL OR oc.department_id = 0)
                 AND (oc.technology_id = ? OR oc.technology_id IS NULL OR oc.technology_id = 0)
                 ORDER BY oc.start_time ASC";
        if ($stmt = $this->conn->prepare($oc_q)) {
            $stmt->bind_param("isiii", $inst_id, $class_name, $section, $dept_id, $tech_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $online_classes[] = $row;
            }
            $stmt->close();
        }

        // 5. Pending Assignments
        $pending_assignments = [];
        $hw_q = "SELECT h.id, h.title, h.due_date, s.subject_name 
                 FROM homework h 
                 LEFT JOIN subjects s ON h.subject_id = s.id 
                 LEFT JOIN homework_submissions sub ON h.id = sub.homework_id AND sub.student_id = ?
                 WHERE h.institution_id = ? 
                 AND h.class_name = ? 
                 AND (h.section = ? OR h.section = '0' OR h.section = '' OR h.section IS NULL) 
                 AND h.session_id = ?
                 AND (h.department_id = ? OR h.department_id IS NULL OR h.department_id = 0)
                 AND (h.technology_id = ? OR h.technology_id IS NULL OR h.technology_id = 0)
                 AND (sub.status IS NULL OR sub.status = 'rejected')
                 ORDER BY h.due_date ASC 
                 LIMIT 3";
        if ($stmt = $this->conn->prepare($hw_q)) {
            $stmt->bind_param("iissiii", $student_id, $inst_id, $class_name, $section, $session_id, $dept_id, $tech_id);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $pending_assignments[] = $row;
            }
            $stmt->close();
        }

        // 6. Recent Announcements
        $announcements = [];
        $ann_q = "SELECT title, created_at FROM announcements 
                  WHERE institution_id = ? AND (audience = 'all' OR audience = 'students') 
                  AND (target_class = 'all' OR target_class = ?) 
                  ORDER BY created_at DESC LIMIT 3";
        if ($stmt = $this->conn->prepare($ann_q)) {
            $stmt->bind_param("is", $inst_id, $class_name);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $announcements[] = $row;
            }
            $stmt->close();
        }

        return [
            'attendance_percentage' => $att_pct,
            'fee_pending'           => $fee_pending,
            'schedule'              => $schedule,
            'online_classes'        => $online_classes,
            'pending_assignments'   => $pending_assignments,
            'announcements'         => $announcements
        ];
    }

    /**
     * Resolve user email address by user ID
     */
    public function getUserEmailById(int $userId): ?string {
        if ($userId <= 0) return null;
        $stmt = $this->conn->prepare("SELECT email FROM users WHERE id = ?");
        if (!$stmt) return null;
        $stmt->bind_param("i", $userId);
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
        $stmt = $conn->prepare("SELECT class_name FROM students WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $student_id);
            $stmt->execute();
            $className = $stmt->get_result()->fetch_assoc()['class_name'] ?? 'Class';
            $stmt->close();
        }

        $sql = "SELECT * FROM announcements 
                WHERE institution_id = ? 
                AND (audience = 'all' OR audience = 'students')
                AND (target_class = 'all' OR target_class = ?)
                ORDER BY created_at DESC";

        $announcements = [];
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("is", $institution_id, $className);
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
     * Retrieve student assigned subjects by class and section
     */
    public static function getStudentPortalSubjects(mysqli $conn, int $student_id, int $institution_id): ?array {
        $stmt = $conn->prepare("SELECT class_name, section FROM students WHERE id = ? AND institution_id = ?");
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
        $stmt->close();

        if (!empty($class_name) && !preg_match('/^[A-Za-z0-9\s\-]+$/', $class_name)) {
            return ['error' => 'Invalid class name format detected.'];
        }

        $subjects = [];
        if ($class_name) {
            $sub_q = "SELECT id, subject_name, class_name, section FROM subjects 
                      WHERE institution_id = ? AND class_name = ? 
                      AND (section = ? OR section = '' OR section IS NULL)
                      ORDER BY subject_name";
            $stmt = $conn->prepare($sub_q);
            if ($stmt) {
                $stmt->bind_param("iss", $institution_id, $class_name, $section);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) $subjects[] = $row;
                $stmt->close();
            }
        }

        return [
            'class_name' => $class_name,
            'section'    => $section,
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
