<?php
/**
 * StudentPortalService - Student Portal Core Domain & Dashboard Aggregator
 * 
 * ScholarAIMS Enterprise Architecture
 */
require_once(__DIR__ . '/AttachmentService.php');
require_once(__DIR__ . '/url_helpers.php');
require_once(__DIR__ . '/TimetableService.php');
require_once(__DIR__ . '/Mail/MailService.php');
require_once(__DIR__ . '/AuditEventService.php');

class StudentPortalService {
    private const EMAIL_CHANGE_COOLDOWN_HOURS = 24;
    private const EMAIL_OTP_TTL_MINUTES = 10;
    private const EMAIL_OTP_MAX_ATTEMPTS = 5;
    private const EMAIL_REQUESTS_PER_HOUR = 5;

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
     * Return the current student email, any active OTP request, and the server-enforced cooldown.
     */
    public function getStudentEmailChangeState(int $studentId, int $userId): array {
        $identity = $this->getStudentEmailIdentity($studentId, $userId);
        if (!$identity) {
            return ['available' => false, 'can_change' => false, 'message' => 'Student email settings are unavailable.'];
        }

        $cooldownSeconds = 0;
        $cooldownUntil = null;
        $stmt = $this->conn->prepare(
            "SELECT DATE_ADD(verified_at, INTERVAL 24 HOUR) AS cooldown_until,
                    GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), DATE_ADD(verified_at, INTERVAL 24 HOUR))) AS remaining_seconds
             FROM student_email_change_requests
             WHERE institution_id = ? AND student_id = ? AND user_id = ? AND status = 'verified'
             ORDER BY verified_at DESC LIMIT 1"
        );
        if ($stmt) {
            $stmt->bind_param('iii', $this->institution_id, $studentId, $userId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $cooldownSeconds = max(0, (int)($row['remaining_seconds'] ?? 0));
            $cooldownUntil = $row['cooldown_until'] ?? null;
        }

        $pending = null;
        $stmt = $this->conn->prepare(
            "SELECT id, new_email, expires_at,
                    GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), expires_at)) AS remaining_seconds
             FROM student_email_change_requests
             WHERE institution_id = ? AND student_id = ? AND user_id = ?
               AND status = 'pending' AND expires_at > NOW() AND attempts < ?
             ORDER BY id DESC LIMIT 1"
        );
        if ($stmt) {
            $maxAttempts = self::EMAIL_OTP_MAX_ATTEMPTS;
            $stmt->bind_param('iiii', $this->institution_id, $studentId, $userId, $maxAttempts);
            $stmt->execute();
            $pending = $stmt->get_result()->fetch_assoc() ?: null;
            $stmt->close();
        }

        return [
            'available' => true,
            'current_email' => (string)($identity['student_email'] ?: $identity['user_email']),
            'can_change' => $cooldownSeconds === 0,
            'cooldown_seconds' => $cooldownSeconds,
            'cooldown_until' => $cooldownUntil,
            'pending_request_id' => (int)($pending['id'] ?? 0),
            'pending_email' => (string)($pending['new_email'] ?? ''),
            'pending_expires_at' => $pending['expires_at'] ?? null,
            'pending_seconds' => max(0, (int)($pending['remaining_seconds'] ?? 0)),
        ];
    }

    /**
     * Send a one-time code to a proposed address without changing the active account email.
     */
    public function requestStudentEmailChange(int $studentId, int $userId, string $newEmail): array {
        $newEmail = strtolower(trim($newEmail));
        if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL) || strlen($newEmail) > 100) {
            return $this->emailChangeError('Enter a valid email address.');
        }

        $identity = $this->getStudentEmailIdentity($studentId, $userId);
        if (!$identity) {
            return $this->emailChangeError('Student email settings are unavailable.');
        }

        $state = $this->getStudentEmailChangeState($studentId, $userId);
        if (empty($state['can_change'])) {
            return $this->emailChangeError('You can change your email again after the 24-hour waiting period.');
        }

        $currentEmail = strtolower(trim((string)($identity['student_email'] ?: $identity['user_email'])));
        if ($currentEmail !== '' && hash_equals($currentEmail, $newEmail)) {
            return $this->emailChangeError('Enter a different email address.');
        }
        if ($this->emailBelongsToAnotherAccount($newEmail, $studentId, $userId)) {
            return $this->emailChangeError('That email address is unavailable.');
        }

        $stmt = $this->conn->prepare(
            "SELECT COUNT(*) AS request_count,
                    TIMESTAMPDIFF(SECOND, MAX(created_at), NOW()) AS seconds_since_last
             FROM student_email_change_requests
             WHERE institution_id = ? AND student_id = ? AND user_id = ?
               AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)"
        );
        if (!$stmt) return $this->emailChangeError('Email verification is temporarily unavailable.');
        $stmt->bind_param('iii', $this->institution_id, $studentId, $userId);
        $stmt->execute();
        $throttle = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();
        if ((int)($throttle['request_count'] ?? 0) >= self::EMAIL_REQUESTS_PER_HOUR) {
            return $this->emailChangeError('Too many verification requests. Please try again later.');
        }
        if (isset($throttle['seconds_since_last']) && (int)$throttle['seconds_since_last'] < 60) {
            return $this->emailChangeError('Please wait one minute before requesting another code.');
        }

        $otp = (string)random_int(100000, 999999);
        $otpHash = password_hash($otp, PASSWORD_DEFAULT);
        if (!is_string($otpHash) || $otpHash === '') {
            return $this->emailChangeError('Email verification is temporarily unavailable.');
        }

        $stmt = $this->conn->prepare(
            "INSERT INTO student_email_change_requests
                (institution_id, student_id, user_id, new_email, otp_hash, status, expires_at)
             VALUES (?, ?, ?, ?, ?, 'pending_delivery', DATE_ADD(NOW(), INTERVAL 10 MINUTE))"
        );
        if (!$stmt) return $this->emailChangeError('Email verification is temporarily unavailable.');
        $stmt->bind_param('iiiss', $this->institution_id, $studentId, $userId, $newEmail, $otpHash);
        if (!$stmt->execute()) {
            $stmt->close();
            return $this->emailChangeError('Email verification is temporarily unavailable.');
        }
        $requestId = (int)$this->conn->insert_id;
        $stmt->close();

        $delivery = MailService::sendStudentEmailChangeOtpResult(
            $newEmail,
            $otp,
            $this->institution_id,
            ['student_id' => $studentId, 'request_id' => $requestId]
        );
        if (empty($delivery['accepted'])) {
            $this->cancelEmailChangeRequest($requestId, $studentId, $userId);
            return $this->emailChangeError('The verification email could not be sent. Please try again later.');
        }

        $this->conn->begin_transaction();
        try {
            $cancel = $this->conn->prepare(
                "UPDATE student_email_change_requests
                 SET status = 'cancelled', otp_hash = NULL
                 WHERE institution_id = ? AND student_id = ? AND user_id = ?
                   AND status = 'pending' AND id <> ?"
            );
            if (!$cancel) throw new RuntimeException('Unable to replace the previous verification request.');
            $cancel->bind_param('iiii', $this->institution_id, $studentId, $userId, $requestId);
            if (!$cancel->execute()) throw new RuntimeException('Unable to replace the previous verification request.');
            $cancel->close();

            $activate = $this->conn->prepare(
                "UPDATE student_email_change_requests
                 SET status = 'pending', sent_at = NOW()
                 WHERE id = ? AND institution_id = ? AND student_id = ? AND user_id = ?
                   AND status = 'pending_delivery'"
            );
            if (!$activate) throw new RuntimeException('Unable to activate the verification request.');
            $activate->bind_param('iiii', $requestId, $this->institution_id, $studentId, $userId);
            if (!$activate->execute() || $activate->affected_rows !== 1) {
                throw new RuntimeException('Unable to activate the verification request.');
            }
            $activate->close();
            $this->conn->commit();
        } catch (Throwable $e) {
            $this->conn->rollback();
            $this->cancelEmailChangeRequest($requestId, $studentId, $userId);
            error_log('Student email OTP activation failed: ' . $e->getMessage());
            return $this->emailChangeError('The verification code was sent, but the request could not be activated. Please request a new code.');
        }

        return [
            'status' => 'success',
            'type' => 'success',
            'message' => 'A verification code was sent to your new email address.',
            'request_id' => $requestId,
            'expires_in_seconds' => self::EMAIL_OTP_TTL_MINUTES * 60,
        ];
    }

    /**
     * Verify a pending code and atomically synchronize the student and login-account emails.
     */
    public function verifyStudentEmailChange(int $studentId, int $userId, int $requestId, string $otp): array {
        $otp = trim($otp);
        if ($requestId <= 0 || !preg_match('/^\d{6}$/', $otp)) {
            return $this->emailChangeError('Enter the six-digit verification code.');
        }

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare(
                "SELECT r.id, r.new_email, r.otp_hash, r.attempts, r.expires_at,
                        s.email AS student_email, u.email AS user_email
                 FROM student_email_change_requests r
                 INNER JOIN students s ON s.id = r.student_id AND s.institution_id = r.institution_id
                 INNER JOIN users u ON u.id = r.user_id AND u.institution_id = r.institution_id
                    AND u.username = s.username
                 WHERE r.id = ? AND r.institution_id = ? AND r.student_id = ? AND r.user_id = ?
                   AND r.status = 'pending'
                 LIMIT 1 FOR UPDATE"
            );
            if (!$stmt) throw new RuntimeException('Unable to load the verification request.');
            $stmt->bind_param('iiii', $requestId, $this->institution_id, $studentId, $userId);
            $stmt->execute();
            $request = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$request) {
                $this->conn->rollback();
                return $this->emailChangeError('This verification request is no longer available.');
            }

            $expiry = $this->conn->prepare('SELECT expires_at <= NOW() AS expired FROM student_email_change_requests WHERE id = ? AND institution_id = ?');
            if (!$expiry) throw new RuntimeException('Unable to validate the verification expiry.');
            $expiry->bind_param('ii', $requestId, $this->institution_id);
            $expiry->execute();
            $expired = (int)($expiry->get_result()->fetch_assoc()['expired'] ?? 1) === 1;
            $expiry->close();
            if ($expired) {
                $this->expireEmailChangeRequest($requestId, $studentId, $userId);
                $this->conn->commit();
                return $this->emailChangeError('This verification code has expired. Request a new code.');
            }

            $attempts = (int)$request['attempts'];
            if ($attempts >= self::EMAIL_OTP_MAX_ATTEMPTS || !password_verify($otp, (string)$request['otp_hash'])) {
                $attempts++;
                $status = $attempts >= self::EMAIL_OTP_MAX_ATTEMPTS ? 'expired' : 'pending';
                $hash = $status === 'expired' ? null : (string)$request['otp_hash'];
                $update = $this->conn->prepare(
                    'UPDATE student_email_change_requests SET attempts = ?, status = ?, otp_hash = ? WHERE id = ? AND institution_id = ?'
                );
                if (!$update) throw new RuntimeException('Unable to record the verification attempt.');
                $update->bind_param('issii', $attempts, $status, $hash, $requestId, $this->institution_id);
                if (!$update->execute()) throw new RuntimeException('Unable to record the verification attempt.');
                $update->close();
                $this->conn->commit();
                return $this->emailChangeError(
                    $status === 'expired'
                        ? 'Too many incorrect attempts. Request a new code.'
                        : 'The verification code is incorrect.'
                );
            }

            $cooldown = $this->conn->prepare(
                "SELECT id FROM student_email_change_requests
                 WHERE institution_id = ? AND student_id = ? AND user_id = ? AND id <> ?
                   AND status = 'verified' AND verified_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)
                 ORDER BY verified_at DESC LIMIT 1 FOR UPDATE"
            );
            if (!$cooldown) throw new RuntimeException('Unable to validate the email-change cooldown.');
            $cooldown->bind_param('iiii', $this->institution_id, $studentId, $userId, $requestId);
            $cooldown->execute();
            $cooldownActive = $cooldown->get_result()->num_rows > 0;
            $cooldown->close();
            if ($cooldownActive) {
                $this->conn->rollback();
                return $this->emailChangeError('You can change your email again after the 24-hour waiting period.');
            }

            $newEmail = strtolower(trim((string)$request['new_email']));
            if ($this->emailBelongsToAnotherAccount($newEmail, $studentId, $userId)) {
                $this->conn->rollback();
                return $this->emailChangeError('That email address is no longer available.');
            }

            $updateUser = $this->conn->prepare('UPDATE users SET email = ?, is_verified = 1 WHERE id = ? AND institution_id = ?');
            if (!$updateUser) throw new RuntimeException('Unable to update the login account email.');
            $updateUser->bind_param('sii', $newEmail, $userId, $this->institution_id);
            if (!$updateUser->execute() || $updateUser->affected_rows !== 1) {
                throw new RuntimeException('Unable to update the login account email.');
            }
            $updateUser->close();

            $updateStudent = $this->conn->prepare('UPDATE students SET email = ? WHERE id = ? AND institution_id = ?');
            if (!$updateStudent) throw new RuntimeException('Unable to update the student email.');
            $updateStudent->bind_param('sii', $newEmail, $studentId, $this->institution_id);
            if (!$updateStudent->execute() || $updateStudent->affected_rows !== 1) {
                throw new RuntimeException('Unable to update the student email.');
            }
            $updateStudent->close();

            $verified = $this->conn->prepare(
                "UPDATE student_email_change_requests
                 SET status = 'verified', verified_at = NOW(), otp_hash = NULL
                 WHERE id = ? AND institution_id = ? AND student_id = ? AND user_id = ? AND status = 'pending'"
            );
            if (!$verified) throw new RuntimeException('Unable to complete email verification.');
            $verified->bind_param('iiii', $requestId, $this->institution_id, $studentId, $userId);
            if (!$verified->execute() || $verified->affected_rows !== 1) {
                throw new RuntimeException('Unable to complete email verification.');
            }
            $verified->close();

            $cancel = $this->conn->prepare(
                "UPDATE student_email_change_requests
                 SET status = 'cancelled', otp_hash = NULL
                 WHERE institution_id = ? AND student_id = ? AND user_id = ?
                   AND id <> ? AND status IN ('pending', 'pending_delivery')"
            );
            if (!$cancel) throw new RuntimeException('Unable to close older verification requests.');
            $cancel->bind_param('iiii', $this->institution_id, $studentId, $userId, $requestId);
            if (!$cancel->execute()) throw new RuntimeException('Unable to close older verification requests.');
            $cancel->close();

            $audit = new AuditEventService($this->conn);
            if (!$audit->record([
                'institution_id' => $this->institution_id,
                'actor_user_id' => $userId,
                'actor_student_id' => $studentId,
                'actor_email' => $newEmail,
                'action_code' => 'STUDENT_EMAIL_CHANGED',
                'module' => 'security',
                'target_type' => 'student',
                'target_id' => (string)$studentId,
                'outcome' => 'success',
                'severity' => 'warning',
                'retention_class' => 'critical',
                'summary' => 'Student verified and changed their email address',
                'metadata' => ['verification_request_id' => $requestId],
                'source_table' => 'student_email_change_requests',
                'source_id' => $requestId,
            ])) {
                throw new RuntimeException('Email change audit could not be recorded.');
            }

            $this->conn->commit();
            return [
                'status' => 'success',
                'type' => 'success',
                'message' => 'Your email address has been verified and updated.',
                'email' => $newEmail,
                'cooldown_seconds' => self::EMAIL_CHANGE_COOLDOWN_HOURS * 3600,
            ];
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log('Student email verification failed: ' . $e->getMessage());
            return $this->emailChangeError('Your email could not be updated. Please try again.');
        }
    }

    private function getStudentEmailIdentity(int $studentId, int $userId): ?array {
        if ($studentId <= 0 || $userId <= 0) return null;
        $stmt = $this->conn->prepare(
            "SELECT s.email AS student_email, u.email AS user_email
             FROM students s
             INNER JOIN users u ON u.institution_id = s.institution_id AND u.username = s.username
             WHERE s.id = ? AND u.id = ? AND s.institution_id = ? AND u.role = 'student'
             LIMIT 1"
        );
        if (!$stmt) return null;
        $stmt->bind_param('iii', $studentId, $userId, $this->institution_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    private function emailBelongsToAnotherAccount(string $email, int $studentId, int $userId): bool {
        $stmt = $this->conn->prepare('SELECT id FROM users WHERE institution_id = ? AND email = ? AND id <> ? LIMIT 1');
        if (!$stmt) return true;
        $stmt->bind_param('isi', $this->institution_id, $email, $userId);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        if ($exists) return true;

        $stmt = $this->conn->prepare('SELECT id FROM students WHERE institution_id = ? AND email = ? AND id <> ? LIMIT 1');
        if (!$stmt) return true;
        $stmt->bind_param('isi', $this->institution_id, $email, $studentId);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $exists;
    }

    private function cancelEmailChangeRequest(int $requestId, int $studentId, int $userId): void {
        $stmt = $this->conn->prepare(
            "UPDATE student_email_change_requests SET status = 'cancelled', otp_hash = NULL
             WHERE id = ? AND institution_id = ? AND student_id = ? AND user_id = ?"
        );
        if (!$stmt) return;
        $stmt->bind_param('iiii', $requestId, $this->institution_id, $studentId, $userId);
        $stmt->execute();
        $stmt->close();
    }

    private function expireEmailChangeRequest(int $requestId, int $studentId, int $userId): void {
        $stmt = $this->conn->prepare(
            "UPDATE student_email_change_requests SET status = 'expired', otp_hash = NULL
             WHERE id = ? AND institution_id = ? AND student_id = ? AND user_id = ?"
        );
        if (!$stmt) throw new RuntimeException('Unable to expire the verification request.');
        $stmt->bind_param('iiii', $requestId, $this->institution_id, $studentId, $userId);
        if (!$stmt->execute()) throw new RuntimeException('Unable to expire the verification request.');
        $stmt->close();
    }

    private function emailChangeError(string $message): array {
        return ['status' => 'error', 'type' => 'danger', 'message' => $message];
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
