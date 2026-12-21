<?php
require_once __DIR__ . '/AcademicShiftService.php';
require_once __DIR__ . '/MessagingQueueService.php';
require_once __DIR__ . '/StudentExitAuthorizationService.php';
require_once __DIR__ . '/SmsService.php';
require_once __DIR__ . '/AcademicClassService.php';
/**
 * AttendanceService - Centralized Attendance & Physical Scanner Management Service
 * 
 * ScholarAIMS Enterprise Architecture
 */

class AttendanceService {
    private $conn;
    private $institution_id;
    private $session_id;
    private $user_id;
    private string $actorRole;
    private ?string $systemIdentity;
    private ?array $allowedTechnologyIds = null;

    public function __construct(mysqli $conn, int $institution_id, int $session_id = -1, int $user_id = 0, string $actorRole = '', ?string $systemIdentity = null, bool $scannerScope = false) {
        $this->conn = $conn;
        $this->institution_id = $institution_id;
        $this->session_id = $session_id;
        $this->user_id = $user_id;
        $this->actorRole = $actorRole;
        $this->systemIdentity = $systemIdentity;
        if (!$scannerScope && $actorRole !== '' && !hasInstitutionWideAcademicScopeForRole($actorRole)) {
            $this->allowedTechnologyIds = [];
            if ($user_id > 0) {
                $stmt = $conn->prepare('SELECT DISTINCT t.id FROM user_technologies ut JOIN users u ON u.id = ut.user_id AND u.institution_id = ? AND u.blocked = 0 JOIN technologies t ON t.id = ut.technology_id JOIN departments d ON d.id = t.dept_id AND d.institution_id = u.institution_id WHERE ut.user_id = ?');
                $stmt->bind_param('ii', $institution_id, $user_id);
                $stmt->execute();
                $this->allowedTechnologyIds = array_map('intval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'id'));
                $stmt->close();
            }
        }
    }

    public function isTechnologyAllowed(int $technologyId): bool {
        return $this->allowedTechnologyIds === null || ($technologyId > 0 && in_array($technologyId, $this->allowedTechnologyIds, true));
    }

    public function hasRestrictedTechnologyScope(): bool { return $this->allowedTechnologyIds !== null; }

    private function canEditAttendanceDate(string $date): bool {
        if ($date >= date('Y-m-d')) return true;
        return $this->actorRole === 'super_admin'
            || (function_exists('checkPermission') && checkPermission('edit_past_attendance'));
    }

    private function validateBulkCheckoutDate(string $date): ?string {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$parsed || $parsed->format('Y-m-d') !== $date || $date > date('Y-m-d')) {
            return 'Choose a valid attendance date that is today or earlier.';
        }
        if ($this->user_id <= 0 || $this->session_id <= 0 || $this->hasRestrictedTechnologyScope()
            || !$this->canEditAttendanceDate($date)) {
            return 'You do not have permission to close check-ins for this date.';
        }
        return null;
    }

    private function getBulkCheckoutRows(string $date, bool $lock = false): array {
        $sql = "SELECT id, checkin_time FROM global_attendance
                WHERE institution_id = ? AND session_id = ? AND att_date = ?
                  AND status IN ('present', 'late') AND checkin_time IS NOT NULL AND checkout_time IS NULL
                ORDER BY id";
        $stmt = $this->conn->prepare($sql . ($lock ? ' FOR UPDATE' : ''));
        $stmt->bind_param('iis', $this->institution_id, $this->session_id, $date);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    private function bulkCheckoutPreviewData(string $date, array $rows): array {
        return [
            'success' => true,
            'count' => count($rows),
            'latest_checkin' => $rows ? max(array_column($rows, 'checkin_time')) : null,
            'fingerprint' => hash('sha256', json_encode([$this->institution_id, $this->session_id, $date, $rows], JSON_THROW_ON_ERROR)),
        ];
    }

    public function previewBulkCheckout(string $date): array {
        $error = $this->validateBulkCheckoutDate($date);
        if ($error !== null) return ['success' => false, 'message' => $error];
        return $this->bulkCheckoutPreviewData($date, $this->getBulkCheckoutRows($date));
    }

    public function bulkCheckout(string $date, string $time, string $reason, string $fingerprint): array {
        $error = $this->validateBulkCheckoutDate($date);
        if ($error !== null) return ['success' => false, 'message' => $error];
        if (strlen($time) === 5) $time .= ':00';
        $reason = trim($reason);
        if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d$/D', $time)
            || ($date === date('Y-m-d') && $time > date('H:i:s'))
            || $reason === '' || mb_strlen($reason) > 250) {
            return ['success' => false, 'message' => 'Enter a checkout time that has passed and a reason of up to 250 characters.'];
        }

        $this->conn->begin_transaction();
        try {
            $rows = $this->getBulkCheckoutRows($date, true);
            $preview = $this->bulkCheckoutPreviewData($date, $rows);
            if (!$rows || !hash_equals($preview['fingerprint'], $fingerprint)) {
                $this->conn->rollback();
                return ['success' => false, 'message' => 'Open check-ins changed. Preview the list again.'];
            }
            if ($time < $preview['latest_checkin']) {
                $this->conn->rollback();
                return ['success' => false, 'message' => 'Checkout cannot be earlier than the latest check-in (' . $preview['latest_checkin'] . ').'];
            }
            if (count($rows) > 5000) {
                $this->conn->rollback();
                return ['success' => false, 'message' => 'This batch exceeds the 5,000-record audit limit.'];
            }

            $ids = array_map('intval', array_column($rows, 'id'));
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $this->conn->prepare("UPDATE global_attendance SET checkout_time = ?, checkout_is_administrative = 1
                WHERE institution_id = ? AND session_id = ? AND att_date = ? AND checkout_time IS NULL AND id IN ($placeholders)");
            $stmt->bind_param('siis' . str_repeat('i', count($ids)), $time, $this->institution_id, $this->session_id, $date, ...$ids);
            $stmt->execute();
            $updated = $stmt->affected_rows;
            $stmt->close();
            if ($updated !== count($ids)) throw new RuntimeException('Bulk checkout row count changed.');

            require_once __DIR__ . '/AuditEventService.php';
            if (!(new AuditEventService($this->conn))->record([
                'institution_id' => $this->institution_id,
                'actor_user_id' => $this->user_id,
                'action_code' => 'ATTENDANCE_GATE_BULK_CHECKOUT',
                'target_id' => $this->session_id . ':' . $date,
                'summary' => "Administratively closed {$updated} open gate check-ins.",
                'details' => $reason,
                'metadata' => [
                    'operation' => 'bulk_checkout', 'attendance_date' => $date, 'session_id' => $this->session_id,
                    'assigned_checkout_time' => $time, 'count' => $updated, 'attendance_ids' => $ids,
                ],
            ])) throw new RuntimeException('Bulk checkout audit could not be recorded.');

            $this->conn->commit();
            return ['success' => true, 'count' => $updated, 'message' => "Closed {$updated} open check-ins as administrative checkouts."];
        } catch (Throwable $error) {
            $this->conn->rollback();
            error_log('Bulk checkout failed: ' . $error->getMessage());
            return ['success' => false, 'message' => 'Bulk checkout could not be saved.'];
        }
    }

    private function technologyScope(string $column, array &$params, string &$types): string {
        if ($this->allowedTechnologyIds === null) return '';
        if (!$this->allowedTechnologyIds) return ' AND 1 = 0';
        array_push($params, ...$this->allowedTechnologyIds);
        $types .= str_repeat('i', count($this->allowedTechnologyIds));
        return ' AND ' . $column . ' IN (' . implode(',', array_fill(0, count($this->allowedTechnologyIds), '?')) . ')';
    }

    private function scopedCohortOptions(string $column): array {
        if (!$this->allowedTechnologyIds) return [];
        $placeholder = implode(',', array_fill(0, count($this->allowedTechnologyIds), '?'));
        $sessionSql = $this->session_id > 0 ? ' AND session_id = ?' : '';
        $admissionSessionSql = $this->session_id > 0 ? ' AND academic_session_id = ?' : '';
        $sql = "SELECT DISTINCT {$column} AS value FROM students WHERE institution_id = ? AND status = 'active'{$sessionSql} AND technology_id IN ({$placeholder}) AND {$column} IS NOT NULL AND {$column} != ''
                UNION SELECT DISTINCT {$column} AS value FROM student_admissions WHERE institution_id = ? AND status = 'active'{$admissionSessionSql} AND technology_id IN ({$placeholder}) AND {$column} IS NOT NULL AND {$column} != ''";
        $params = [$this->institution_id, ...($this->session_id > 0 ? [$this->session_id] : []), ...$this->allowedTechnologyIds,
                   $this->institution_id, ...($this->session_id > 0 ? [$this->session_id] : []), ...$this->allowedTechnologyIds];
        $types = 'i' . ($this->session_id > 0 ? 'i' : '') . str_repeat('i', count($this->allowedTechnologyIds));
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param($types . $types, ...$params);
        $stmt->execute();
        $values = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'value');
        $stmt->close();
        natcasesort($values);
        return array_values($values);
    }

    private function resolveActorEmail(): string {
        if ($this->user_id <= 0) return '';
        $stmt = $this->conn->prepare('SELECT email FROM users WHERE id = ? AND institution_id = ? LIMIT 1');
        if (!$stmt) return '';
        $stmt->bind_param('ii', $this->user_id, $this->institution_id);
        $stmt->execute();
        $email = (string)($stmt->get_result()->fetch_assoc()['email'] ?? '');
        $stmt->close();
        return $email;
    }

    private function getSubjectScope(int $subjectId): ?array {
        if ($subjectId <= 0) {
            return null;
        }

        $stmt = $this->conn->prepare(
            'SELECT id, class_name, section, technology_id
             FROM subjects
             WHERE id = ? AND institution_id = ? AND COALESCE(is_archived, 0) = 0
             LIMIT 1'
        );
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('ii', $subjectId, $this->institution_id);
        $stmt->execute();
        $scope = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
        return $scope && $this->isTechnologyAllowed((int)$scope['technology_id']) ? $scope : null;
    }

    private function resolveRequestedSubjectScope(array $subject, string $className, string $section, int $technologyId): array {
        $subjectClass = trim((string)($subject['class_name'] ?? ''));
        $subjectSection = trim((string)($subject['section'] ?? ''));
        $subjectTechnologyId = (int)($subject['technology_id'] ?? 0);
        $requestedClass = trim($className);
        $requestedSection = in_array(trim($section), ['All', 'All Sections'], true) ? '' : trim($section);

        if ($subjectClass === '') {
            throw new Exception('The selected subject has no class mapping. Repair the subject before marking attendance.');
        }
        if ($requestedClass !== '' && strcasecmp($requestedClass, $subjectClass) !== 0) {
            throw new Exception('The selected subject does not belong to the requested class.');
        }
        if ($subjectSection !== '' && $requestedSection !== '' && strcasecmp($requestedSection, $subjectSection) !== 0) {
            throw new Exception('The selected subject does not belong to the requested section.');
        }
        if ($subjectTechnologyId > 0 && $technologyId > 0 && $technologyId !== $subjectTechnologyId) {
            throw new Exception('The selected subject does not belong to the requested technology.');
        }

        return [
            'class_name' => $subjectClass,
            'section' => $subjectSection !== '' ? $subjectSection : $requestedSection,
            'technology_id' => $subjectTechnologyId > 0 ? $subjectTechnologyId : $technologyId,
        ];
    }

    private function rosterScope(int $subjectId, string $class, string $section, int $technology): ?array {
        if ($subjectId === 0) return [$class, $section, $technology];
        $subject = $this->getSubjectScope($subjectId);
        if (!$subject) return null;
        try {
            $scope = $this->resolveRequestedSubjectScope($subject, $class, $section, $technology);
            return [$scope['class_name'], $scope['section'], $scope['technology_id']];
        } catch (Exception $e) {
            return null;
        }
    }

    private function getActiveCohortStudentIds(array $scope, string $date, int $subjectId): array {
        $stmt = $this->conn->prepare(
            "SELECT s.id
             FROM students s
             LEFT JOIN student_admissions sa ON sa.id = (
                 SELECT sa2.id
                 FROM student_admissions sa2
                 WHERE sa2.institution_id = s.institution_id AND sa2.student_id = s.id
                 ORDER BY sa2.id DESC
                 LIMIT 1
             )
             WHERE s.institution_id = ?
               AND (? = '' OR COALESCE(sa.shift,s.shift) = ?)
               AND (
                   (
                       sa.id IS NOT NULL
                       AND sa.status = 'active'
                       AND (? <= 0 OR sa.academic_session_id = ?)
                       AND sa.class_name = ?
                       AND (? = '' OR sa.section = ?)
                       AND (? <= 0 OR sa.technology_id = ?)
                   )
                   OR
                   (
                       sa.id IS NULL
                       AND s.status = 'active'
                       AND (? <= 0 OR s.session_id = ?)
                       AND s.class_name = ?
                       AND (? = '' OR s.section = ?)
                       AND (? <= 0 OR s.technology_id = ?)
                   )
               )
               AND NOT EXISTS (
                   SELECT 1
                   FROM attendance a
                   WHERE a.institution_id = s.institution_id
                     AND a.student_id = s.id
                     AND a.subject_id = ? AND a.lecture_start = ?
                     AND a.date = ?
                     AND (? <= 0 OR a.session_id = ?)
               )"
        );
        if (!$stmt) {
            throw new Exception('Unable to load the subject roster.');
        }

        $className = (string)$scope['class_name'];
        $section = (string)$scope['section'];
        $technologyId = (int)$scope['technology_id'];
        $scope['lecture_start'] ??= '';
        $shift = $scope['schedule_shift'] ?? '';
        $stmt->bind_param(
            'issiisssiiiisssiiissii',
            $this->institution_id, $shift, $shift,
            $this->session_id,
            $this->session_id,
            $className,
            $section,
            $section,
            $technologyId,
            $technologyId,
            $this->session_id,
            $this->session_id,
            $className,
            $section,
            $section,
            $technologyId,
            $technologyId,
            $subjectId,
            $scope['lecture_start'],
            $date,
            $this->session_id,
            $this->session_id
        );
        $stmt->execute();
        $ids = array_map('intval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'id'));
        $stmt->close();
        return $ids;
    }

    private function countActiveCohort(array $scope): int {
        $stmt = $this->conn->prepare(
            "SELECT COUNT(*) AS total
             FROM students s
             LEFT JOIN student_admissions sa ON sa.id = (
                 SELECT sa2.id
                 FROM student_admissions sa2
                 WHERE sa2.institution_id = s.institution_id AND sa2.student_id = s.id
                 ORDER BY sa2.id DESC
                 LIMIT 1
             )
             WHERE s.institution_id = ?
               AND (? = '' OR COALESCE(sa.shift, s.shift) = ?)
               AND (
                   (
                       sa.id IS NOT NULL
                       AND sa.status = 'active'
                       AND (? <= 0 OR sa.academic_session_id = ?)
                       AND (? = '' OR sa.class_name = ?)
                       AND (? = '' OR sa.section = ?)
                       AND (? <= 0 OR sa.technology_id = ?)
                   )
                   OR
                   (
                       sa.id IS NULL
                       AND s.status = 'active'
                       AND (? <= 0 OR s.session_id = ?)
                       AND (? = '' OR s.class_name = ?)
                       AND (? = '' OR s.section = ?)
                       AND (? <= 0 OR s.technology_id = ?)
                   )
               )"
        );
        if (!$stmt) {
            throw new Exception('Unable to count the subject roster.');
        }
        $className = (string)$scope['class_name'];
        $section = (string)$scope['section'];
        $technologyId = (int)$scope['technology_id'];
        $shift = $scope['schedule_shift'] ?? '';
        $stmt->bind_param(
            'issiissssiiiissssii',
            $this->institution_id,
            $shift,
            $shift,
            $this->session_id,
            $this->session_id,
            $className,
            $className,
            $section,
            $section,
            $technologyId,
            $technologyId,
            $this->session_id,
            $this->session_id,
            $className,
            $className,
            $section,
            $section,
            $technologyId,
            $technologyId
        );
        $stmt->execute();
        $total = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $stmt->close();
        return $total;
    }

    /** Current lifecycle-authoritative roster with any gate record for the requested date. */
    private function getActiveGateRoster(string $targetDate): array {
        $params = [$targetDate, $this->institution_id, $this->session_id, $this->session_id, $this->session_id, $this->session_id];
        $types = 'siiiii';
        $scope = $this->technologyScope('COALESCE(sa.technology_id, s.technology_id)', $params, $types);
        $stmt = $this->conn->prepare(
            "SELECT s.id, s.name, COALESCE(sa.roll_number, s.roll_no) AS roll_no,
                    COALESCE(sa.academic_session_id, s.session_id) AS session_id,
                    COALESCE(sa.department_id, s.department_id) AS department_id,
                    COALESCE(sa.technology_id, s.technology_id) AS technology_id,
                    COALESCE(sa.class_name, s.class_name) AS class_name,
                    COALESCE(sa.section, s.section) AS section,
                    s.parent_phone, s.email, ga.id AS attendance_id, ga.status AS attendance_status,
                    ga.checkin_time, ga.checkout_time
             FROM students s
             LEFT JOIN student_admissions sa ON sa.id = (
                 SELECT sa2.id FROM student_admissions sa2
                 WHERE sa2.institution_id = s.institution_id AND sa2.student_id = s.id
                 ORDER BY sa2.id DESC LIMIT 1
             )
             LEFT JOIN global_attendance ga ON ga.institution_id = s.institution_id
                 AND ga.student_id = s.id AND ga.att_date = ?
             WHERE s.institution_id = ?
               AND ((sa.id IS NOT NULL AND sa.status = 'active' AND (? <= 0 OR sa.academic_session_id = ?))
                 OR (sa.id IS NULL AND s.status = 'active' AND (? <= 0 OR s.session_id = ?)))
               {$scope}
             ORDER BY COALESCE(sa.roll_number, s.roll_no), s.id"
        );
        if (!$stmt) throw new RuntimeException('Unable to load the attendance roster.');
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    /**
     * Fetch all technologies for institution departments
     */
    public function getTechnologies(): array {
        static $techCache = [];
        if (isset($techCache[$this->institution_id])) return array_values(array_filter($techCache[$this->institution_id], fn(array $tech): bool => $this->isTechnologyAllowed((int)$tech['id'])));
        if (session_status() !== PHP_SESSION_NONE && isset($_SESSION['att_tech_cache'][$this->institution_id]) && ($_SESSION['att_tech_cache'][$this->institution_id]['expires'] ?? 0) > time()) {
            $techCache[$this->institution_id] = $_SESSION['att_tech_cache'][$this->institution_id]['data'];
            return array_values(array_filter($techCache[$this->institution_id], fn(array $tech): bool => $this->isTechnologyAllowed((int)$tech['id'])));
        }

        $technologies = [];
        $query = "SELECT t.id, t.name as tech_name, d.name as dept_name 
                  FROM technologies t 
                  JOIN departments d ON t.dept_id = d.id
                  WHERE d.institution_id = ? 
                  ORDER BY d.name, t.name";
        $stmt = $this->conn->prepare($query);
        if ($stmt) {
            $stmt->bind_param("i", $this->institution_id);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $technologies[] = $row;
            }
            $stmt->close();
        }

        $techCache[$this->institution_id] = $technologies;
        if (session_status() !== PHP_SESSION_NONE) {
            $_SESSION['att_tech_cache'][$this->institution_id] = [
                'data' => $technologies,
                'expires' => time() + 60
            ];
        }
        return array_values(array_filter($technologies, fn(array $tech): bool => $this->isTechnologyAllowed((int)$tech['id'])));
    }

    /**
     * Fetch distinct classes for active students
     */
    public function getClasses(): array {
        if ($this->allowedTechnologyIds !== null) return $this->scopedCohortOptions('class_name');
        static $classCache = [];
        $key = 'v2_' . $this->institution_id . '_' . $this->session_id;
        if (isset($classCache[$key])) return $classCache[$key];
        if (session_status() !== PHP_SESSION_NONE && isset($_SESSION['att_class_cache'][$key]) && ($_SESSION['att_class_cache'][$key]['expires'] ?? 0) > time()) {
            $classCache[$key] = $_SESSION['att_class_cache'][$key]['data'];
            return $classCache[$key];
        }

        $sessionId = $this->session_id === -1 ? null : $this->session_id;
        $choices = (new AcademicClassService($this->conn, $this->institution_id))->getClassChoicesWithLegacy($sessionId, true);
        $classes = array_column($choices, 'class_name');

        $classCache[$key] = $classes;
        if (session_status() !== PHP_SESSION_NONE) {
            $_SESSION['att_class_cache'][$key] = [
                'data' => $classes,
                'expires' => time() + 60
            ];
        }
        return $classes;
    }

    /**
     * Fetch distinct sections for active students
     */
    public function getSections(): array {
        if ($this->allowedTechnologyIds !== null) return $this->scopedCohortOptions('section');
        static $secCache = [];
        $key = $this->institution_id . '_' . $this->session_id;
        if (isset($secCache[$key])) return $secCache[$key];
        if (session_status() !== PHP_SESSION_NONE && isset($_SESSION['att_sec_cache'][$key]) && ($_SESSION['att_sec_cache'][$key]['expires'] ?? 0) > time()) {
            $secCache[$key] = $_SESSION['att_sec_cache'][$key]['data'];
            return $secCache[$key];
        }

        $sections = [];
        $query = "SELECT DISTINCT section FROM students WHERE status = 'active' AND institution_id = ? AND section IS NOT NULL AND section != ''";
        $params = [$this->institution_id];
        $types = "i";

        if ($this->session_id != -1) {
            $query .= " AND session_id = ?";
            $params[] = $this->session_id;
            $types .= "i";
        }
        $query .= " ORDER BY section";

        $stmt = $this->conn->prepare($query);
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $sections[] = $row['section'];
            }
            $stmt->close();
        }

        $secCache[$key] = $sections;
        if (session_status() !== PHP_SESSION_NONE) {
            $_SESSION['att_sec_cache'][$key] = [
                'data' => $sections,
                'expires' => time() + 60
            ];
        }
        return $sections;
    }

    /**
     * Fetch subjects for a specific class/section/technology
     */
    public function getSubjectsForClass(string $class_name, string $section = '', int $tech_id = 0, string $day_of_week = ''): array {
        $subjects = [];
        if (empty($class_name) || ($tech_id > 0 && !$this->isTechnologyAllowed($tech_id))) return $subjects;

        if ($section === 'All Sections' || $section === 'All') {
            $section = '';
        }

        $sql = "SELECT DISTINCT s.id, CONCAT_WS(' · ', s.subject_name, NULLIF(s.code,''), tech.name, NULLIF(s.section,'')) AS subject_name
                FROM subjects s
                LEFT JOIN technologies tech ON tech.id = s.technology_id AND EXISTS (
                    SELECT 1 FROM departments d WHERE d.id = tech.dept_id AND d.institution_id = s.institution_id
                )
                WHERE s.institution_id = ? AND s.class_name = ? AND COALESCE(s.is_archived, 0) = 0";
        $params = [$this->institution_id, $class_name];
        $types = "is";

        if (!empty($section)) {
            $sql .= " AND (s.section = ? OR s.section IS NULL OR s.section = '')";
            $params[] = $section;
            $types .= "s";
        }

        if ($tech_id > 0) {
            $sql .= " AND s.technology_id = ?";
            $params[] = $tech_id;
            $types .= "i";
        }
        $sql .= $this->technologyScope('s.technology_id', $params, $types);

        if (!empty($day_of_week)) {
            $sql .= " AND EXISTS (
                SELECT 1 FROM timetables t
                WHERE t.subject_id = s.id
                  AND t.institution_id = s.institution_id
                  AND t.session_id = ?
                  AND t.day_of_week = ?";
            $params[] = $this->session_id;
            $params[] = $day_of_week;
            $types .= "is";
            if ($tech_id > 0) {
                $sql .= " AND t.technology_id = ?";
                $params[] = $tech_id;
                $types .= "i";
            }
            if (!empty($section)) {
                $sql .= " AND COALESCE(t.section, '') = ?";
                $params[] = $section;
                $types .= "s";
            }
            $sql .= ')';
        }

        $sql .= " ORDER BY s.subject_name ASC";

        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $subjects[] = $row;
            }
            $stmt->close();
        }

        return $subjects;
    }

    /**
     * The empty value is reserved for the historical daily register.
     */
    public static function lectureTime(string $time): string {
        if ($time !== '' && !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $time)) {
            throw new DomainException('Select a valid lecture start time.');
        }
        return $time;
    }

    public function getStudentsForAttendance(string $date, int $subject_id, string $class_name, string $section = '', int $tech_id = 0, string $shift = '', string $lecture = ''): array {
        $resolved = $this->rosterScope($subject_id, $class_name, $section, $tech_id);
        if (!$resolved) return [];
        [$class_name, $section, $tech_id] = $resolved;
        $students = [];
        if (empty($class_name) || ($tech_id > 0 && !$this->isTechnologyAllowed($tech_id))) return $students;

        require_once __DIR__ . '/LifecycleFeature.php';
        $hasLifecycle = LifecycleFeature::isAvailable($this->conn);

        if ($hasLifecycle) {
            $query = "SELECT s.*, 
                      COALESCE(sa.roll_number, s.roll_no) AS roll_no,
                      COALESCE(sa.technology_id, s.technology_id) AS technology_id,
                      COALESCE(sa.shift, s.shift) AS shift,
                      COALESCE(sa.class_name, s.class_name) AS class_name,
                      COALESCE(sa.section, s.section) AS section,
                      (SELECT t.name FROM technologies t JOIN departments d ON d.id=t.dept_id
                       WHERE d.institution_id=s.institution_id AND t.id=COALESCE(sa.technology_id,s.technology_id)) AS attendance_tech,
                      a.status as attendance_status, a.late_requested_at,
                      a.marked_by,
                      a.remarks,
                      a.check_in_time
                      FROM students s 
                      LEFT JOIN student_admissions sa ON sa.id = (
                          SELECT sa2.id
                          FROM student_admissions sa2
                          WHERE sa2.student_id = s.id
                            AND sa2.institution_id = s.institution_id
                            AND sa2.status = 'active'
                          ORDER BY sa2.id DESC
                          LIMIT 1
                      )
                      LEFT JOIN attendance a ON (
                          a.student_id = s.id 
                          AND a.date = ? 
                          AND a.subject_id = ? AND a.lecture_start = ?
                          AND a.institution_id = ?
                          AND (? = -1 OR a.session_id = ?)
                      )
                      WHERE s.institution_id = ?
                        AND (
                            sa.id IS NOT NULL 
                            OR (NOT EXISTS (SELECT 1 FROM student_admissions sa_check WHERE sa_check.student_id = s.id AND sa_check.institution_id = s.institution_id) AND s.status = 'active')
                        )";
                      
            $params = [$date, $subject_id, $lecture, $this->institution_id, $this->session_id, $this->session_id, $this->institution_id];
            $types = 'sisiiii';
            
            if ($this->session_id != -1) {
                $query .= " AND COALESCE(sa.academic_session_id, s.session_id) = ?";
                $params[] = $this->session_id;
                $types .= 'i';
            }

            $query .= " AND COALESCE(sa.class_name, s.class_name) = ?";
            $params[] = $class_name;
            $types .= 's';

            if (!empty($section)) {
                $query .= " AND COALESCE(sa.section, s.section) = ?";
                $params[] = $section;
                $types .= 's';
            }
            
            if ($tech_id > 0) {
                $query .= " AND COALESCE(sa.technology_id, s.technology_id) = ?";
                $params[] = $tech_id;
                $types .= 'i';
            }

            $query .= $this->technologyScope('COALESCE(sa.technology_id, s.technology_id)', $params, $types);

            if ($shift !== '') {
                $query .= $hasLifecycle ? " AND COALESCE(sa.shift,s.shift) = ?" : " AND s.shift = ?";
                $params[] = $shift;
                $types .= 's';
            }
        } else {
            // Legacy schema fallback
            $query = "SELECT s.*, 
                      s.roll_no, s.technology_id, s.shift, s.class_name, s.section,
                      a.status as attendance_status, a.late_requested_at,
                      a.marked_by,
                      a.remarks,
                      a.check_in_time
                      FROM students s 
                      LEFT JOIN attendance a ON (
                          a.student_id = s.id 
                          AND a.date = ? 
                          AND a.subject_id = ? AND a.lecture_start = ?
                          AND a.institution_id = ?
                          AND (? = -1 OR a.session_id = ?)
                      )
                      WHERE s.institution_id = ? AND s.status = 'active'";
                      
            $params = [$date, $subject_id, $lecture, $this->institution_id, $this->session_id, $this->session_id, $this->institution_id];
            $types = 'sisiiii';
            
            if ($this->session_id != -1) {
                $query .= " AND s.session_id = ?";
                $params[] = $this->session_id;
                $types .= 'i';
            }

            $query .= " AND s.class_name = ?";
            $params[] = $class_name;
            $types .= 's';

            if (!empty($section)) {
                $query .= " AND s.section = ?";
                $params[] = $section;
                $types .= 's';
            }
            
            if ($tech_id > 0) {
                $query .= " AND s.technology_id = ?";
                $params[] = $tech_id;
                $types .= 'i';
            }

            $query .= $this->technologyScope('s.technology_id', $params, $types);

            if ($shift !== '') {
                $query .= $hasLifecycle ? " AND COALESCE(sa.shift,s.shift) = ?" : " AND s.shift = ?";
                $params[] = $shift;
                $types .= 's';
            }
        }

        $stmt = $this->conn->prepare($query);
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $students[] = $row;
            }
            $stmt->close();
        }
        return self::orderRegister($students);
    }

    public static function orderRegister(array $students): array {
        // Normalize padded numeric segments for sorting only. Keep the issued roll number intact.
        $keys = [];
        foreach ($students as $index => $student) {
            $keys[$index] = preg_replace('/(?<![0-9])0+(?=[0-9])/', '', trim((string)$student['roll_no']));
        }
        $indices = array_keys($students);
        usort($indices, static function ($i, $j) use ($students, $keys): int {
            $a = $students[$i];
            $b = $students[$j];
            return strnatcasecmp((string)$a['class_name'], (string)$b['class_name'])
                ?: strnatcasecmp((string)$a['section'], (string)$b['section'])
                ?: (($keys[$i] === '') <=> ($keys[$j] === ''))
                ?: strnatcasecmp($keys[$i], $keys[$j])
                ?: strcasecmp($a['name'], $b['name'])
                ?: ($a['id'] <=> $b['id']);
        });
        $students = array_map(static fn($i) => $students[$i], $indices);
        return $students;
    }

    /**
     * Compute summary statistics (total, present, absent, late, excused, remaining)
     */
    public function getAttendanceStats(string $date, int $subject_id, string $class_name = '', string $section = '', int $tech_id = 0, string $shift = '', string $lecture = ''): array {
        $resolved = $this->rosterScope($subject_id, $class_name, $section, $tech_id);
        if (!$resolved) return array_fill_keys(['total','present','absent','late','excused','remaining'], 0);
        [$class_name, $section, $tech_id] = $resolved;
        if ($tech_id > 0 && !$this->isTechnologyAllowed($tech_id)) return ['total' => 0, 'present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0, 'remaining' => 0];
        require_once __DIR__ . '/LifecycleFeature.php';
        $hasLifecycle = LifecycleFeature::isAvailable($this->conn);

        if ($hasLifecycle) {
            $stats_query = "SELECT 
                COUNT(DISTINCT s.id) as total_count,
                SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as present,
                SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) as absent,
                SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as late,
                SUM(CASE WHEN a.status = 'excused' THEN 1 ELSE 0 END) as excused
                FROM students s
                LEFT JOIN student_admissions sa ON sa.id = (
                    SELECT sa2.id
                    FROM student_admissions sa2
                    WHERE sa2.student_id = s.id
                      AND sa2.institution_id = s.institution_id
                      AND sa2.status = 'active'
                    ORDER BY sa2.id DESC
                    LIMIT 1
                )
                LEFT JOIN attendance a ON (
                    a.student_id = s.id 
                    AND a.date = ? 
                    AND a.subject_id = ? AND a.lecture_start = ?
                    AND a.institution_id = ?
                    AND (? = -1 OR a.session_id = ?)
                )
                WHERE s.institution_id = ?
                  AND (
                      sa.id IS NOT NULL 
                      OR (NOT EXISTS (SELECT 1 FROM student_admissions sa_check WHERE sa_check.student_id = s.id AND sa_check.institution_id = s.institution_id) AND s.status = 'active')
                  )";

            $st_params = [$date, $subject_id, $lecture, $this->institution_id, $this->session_id, $this->session_id, $this->institution_id];
            $st_types = "sisiiii";

            if ($tech_id > 0) {
                $stats_query .= " AND COALESCE(sa.technology_id, s.technology_id) = ?";
                $st_params[] = $tech_id;
                $st_types .= "i";
            }
            $stats_query .= $this->technologyScope('COALESCE(sa.technology_id, s.technology_id)', $st_params, $st_types);

            if (!empty($class_name)) {
                $stats_query .= " AND COALESCE(sa.class_name, s.class_name) = ?";
                $st_params[] = $class_name;
                $st_types .= "s";
            }

            if (!empty($section)) {
                $stats_query .= " AND COALESCE(sa.section, s.section) = ?";
                $st_params[] = $section;
                $st_types .= "s";
            }

            if ($this->session_id != -1) {
                $stats_query .= " AND COALESCE(sa.academic_session_id, s.session_id) = ?";
                $st_params[] = $this->session_id;
                $st_types .= "i";
            }
        } else {
            // Legacy schema fallback
            $stats_query = "SELECT 
                COUNT(DISTINCT s.id) as total_count,
                SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as present,
                SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) as absent,
                SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as late,
                SUM(CASE WHEN a.status = 'excused' THEN 1 ELSE 0 END) as excused
                FROM students s
                LEFT JOIN attendance a ON (
                    a.student_id = s.id 
                    AND a.date = ? 
                    AND a.subject_id = ? AND a.lecture_start = ?
                    AND a.institution_id = ?
                    AND (? = -1 OR a.session_id = ?)
                )
                WHERE s.institution_id = ? AND s.status = 'active'";

            $st_params = [$date, $subject_id, $lecture, $this->institution_id, $this->session_id, $this->session_id, $this->institution_id];
            $st_types = "sisiiii";

            if ($tech_id > 0) {
                $stats_query .= " AND s.technology_id = ?";
                $st_params[] = $tech_id;
                $st_types .= "i";
            }
            $stats_query .= $this->technologyScope('s.technology_id', $st_params, $st_types);

            if (!empty($class_name)) {
                $stats_query .= " AND s.class_name = ?";
                $st_params[] = $class_name;
                $st_types .= "s";
            }

            if (!empty($section)) {
                $stats_query .= " AND s.section = ?";
                $st_params[] = $section;
                $st_types .= "s";
            }

            if ($this->session_id != -1) {
                $stats_query .= " AND s.session_id = ?";
                $st_params[] = $this->session_id;
                $st_types .= "i";
            }
        }

        if ($shift !== '') {
            $stats_query .= $hasLifecycle ? " AND COALESCE(sa.shift,s.shift) = ?" : " AND s.shift = ?";
            $st_params[] = $shift;
            $st_types .= 's';
        }
        $stmt = $this->conn->prepare($stats_query);
        if ($stmt) {
            $stmt->bind_param($st_types, ...$st_params);
            $stmt->execute();
            $stats = $stmt->get_result()->fetch_assoc();
            $stmt->close();
        } else {
            $stats = [];
        }

        $total = intval($stats['total_count'] ?? 0);
        $present = intval($stats['present'] ?? 0);
        $absent = intval($stats['absent'] ?? 0);
        $late = intval($stats['late'] ?? 0);
        $excused = intval($stats['excused'] ?? 0);
        $remaining = max(0, $total - ($present + $absent + $late + $excused));

        return [
            'total' => $total,
            'present' => $present,
            'absent' => $absent,
            'late' => $late,
            'excused' => $excused,
            'remaining' => $remaining
        ];
    }

    /**
     * Batch save manual attendance
     */
    public function markAttendanceBatch(string $date, int $subject_id, array $attendance_data, array $remarks_data = [], array $requested = [], bool $missingOnly = false): array {
        $dateObject = DateTime::createFromFormat('!Y-m-d', $date);
        if (!$dateObject || $dateObject->format('Y-m-d') !== $date || $dateObject > new DateTime('today')) {
            return ['success' => false, 'marked' => 0, 'message' => 'Attendance date is invalid.'];
        }
        if (!$this->canEditAttendanceDate($date)) {
            return ['success' => false, 'marked' => 0, 'message' => 'You do not have permission to edit past attendance.'];
        }
        if ($subject_id <= 0 || empty($attendance_data)) {
            return ['success' => false, 'marked' => 0, 'message' => 'A subject and at least one student are required.'];
        }
        foreach ($attendance_data as $status) {
            if (!in_array($status, ['present', 'absent', 'late', 'excused'], true)) {
                return ['success' => false, 'marked' => 0, 'message' => 'Attendance contains an invalid status.'];
            }
        }

        $actorEmail = $this->resolveActorEmail();
        if ($actorEmail === '') return ['success' => false, 'marked' => 0, 'message' => 'Unable to verify the attendance actor.'];

        $this->conn->begin_transaction();
        $subjectStmt = $this->conn->prepare('SELECT id, class_name, section, technology_id FROM subjects WHERE id = ? AND institution_id = ? AND COALESCE(is_archived, 0) = 0 LIMIT 1 FOR UPDATE');
        if (!$subjectStmt) {
            $this->conn->rollback();
            return ['success' => false, 'marked' => 0, 'message' => 'Unable to validate the selected subject.'];
        }
        $subjectStmt->bind_param('ii', $subject_id, $this->institution_id);
        $subjectStmt->execute();
        $subject = $subjectStmt->get_result()->fetch_assoc();
        $subjectStmt->close();
        if (!$subject || !$this->isTechnologyAllowed((int)($subject['technology_id'] ?? 0))) {
            $this->conn->rollback();
            return ['success' => false, 'marked' => 0, 'message' => 'Selected subject is unavailable.'];
        }

        $studentIds = array_values(array_unique(array_filter(array_map('intval', array_keys($attendance_data)), static fn(int $id): bool => $id > 0)));
        if (count($studentIds) !== count($attendance_data)) {
            $this->conn->rollback();
            return ['success' => false, 'marked' => 0, 'message' => 'Attendance contains an invalid student.'];
        }
        try {
            $lecture = self::lectureTime($requested['lecture_start'] ?? '');
            $scope = $this->resolveRequestedSubjectScope($subject, $requested['class_name'] ?? '', $requested['section'] ?? '', (int)($requested['technology_id'] ?? 0));
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['success' => false, 'marked' => 0, 'message' => $e->getMessage()];
        }
        $shift = $requested['schedule_shift'] ?? '';
        $studentPlaceholders = implode(',', array_fill(0, count($studentIds), '?'));
        $studentStmt = $this->conn->prepare("
            SELECT s.id, COALESCE(sa.section,s.section,'') AS actual_section,
                   COALESCE(sa.technology_id,s.technology_id,0) AS actual_tech, COALESCE(sa.shift,s.shift,'') AS actual_shift
            FROM students s
            LEFT JOIN student_admissions sa ON sa.id = (
                SELECT sa2.id
                FROM student_admissions sa2
                WHERE sa2.institution_id = s.institution_id AND sa2.student_id = s.id
                ORDER BY sa2.id DESC
                LIMIT 1
            )
            WHERE s.institution_id = ?
              AND s.id IN ($studentPlaceholders)
              AND (
                (
                    sa.id IS NOT NULL
                    AND sa.status = 'active'
                    AND (? <= 0 OR sa.academic_session_id = ?)
                    AND sa.class_name = ?
                    AND (? = '' OR sa.section = ?)
                    AND (? <= 0 OR sa.technology_id = ?)
                )
                OR
                (
                    sa.id IS NULL
                    AND s.status = 'active'
                    AND (? <= 0 OR s.session_id = ?)
                    AND s.class_name = ?
                    AND (? = '' OR s.section = ?)
                    AND (? <= 0 OR s.technology_id = ?)
                )
              )
            FOR UPDATE
        ");
        if (!$studentStmt) {
            $this->conn->rollback();
            return ['success' => false, 'marked' => 0, 'message' => 'Unable to validate students for attendance.'];
        }
        $subjectClass = trim((string)$subject['class_name']);
        $subjectSection = $scope['section'];
        $subjectTechnologyId = $scope['technology_id'];
        $studentTypes = 'i' . str_repeat('i', count($studentIds)) . 'iisssiiiisssii';
        $studentParams = array_merge([$this->institution_id], $studentIds, [
            $this->session_id,
            $this->session_id,
            $subjectClass,
            $subjectSection,
            $subjectSection,
            $subjectTechnologyId,
            $subjectTechnologyId,
            $this->session_id,
            $this->session_id,
            $subjectClass,
            $subjectSection,
            $subjectSection,
            $subjectTechnologyId,
            $subjectTechnologyId,
        ]);
        $studentStmt->bind_param($studentTypes, ...$studentParams);
        $studentStmt->execute();
        $roster = array_column($studentStmt->get_result()->fetch_all(MYSQLI_ASSOC), null, 'id');
        $eligibleStudents = count($roster);
        foreach ($roster as $row) {
            if (($shift !== '' && $row['actual_shift'] !== $shift) || !$this->isTechnologyAllowed((int)$row['actual_tech'])) {
                $this->conn->rollback();
                return ['success' => false, 'marked' => 0, 'message' => 'A student is outside the selected shift or program. Refresh the roster.'];
            }
        }
        $counts = [];
        $studentStmt->close();
        if ($eligibleStudents !== count($studentIds)) {
            $this->conn->rollback();
            return ['success' => false, 'marked' => 0, 'message' => 'One or more students are outside the selected subject cohort.'];
        }

        if (!$missingOnly) {
            $pending = $this->conn->prepare("SELECT student_id, late_requested_at FROM attendance WHERE institution_id=? AND session_id=?
                AND date=? AND subject_id=? AND lecture_start=? AND student_id IN ($studentPlaceholders)
                FOR UPDATE");
            $pending->bind_param('iisis' . str_repeat('i', count($studentIds)), $this->institution_id,
                $this->session_id, $date, $subject_id, $lecture, ...$studentIds);
            $pending->execute();
            $needsReview = false;
            $pendingRows = $pending->get_result();
            while ($row = $pendingRows->fetch_assoc()) {
                $target = $attendance_data[$row['student_id']];
                if (!empty($requested['new_only']) && empty($row['late_requested_at'])) {
                    $pending->close();
                    $this->conn->rollback();
                    return ['success' => false, 'marked' => 0, 'message' => 'A student is already marked. Review corrections in Manual Mode. No marks changed.'];
                }
                if ($row['late_requested_at'] !== null && (!empty($requested['quick']) || $target === 'present')) {
                    $needsReview = true;
                    break;
                }
            }
            $pending->close();
            if ($needsReview) {
                $this->conn->rollback();
                return ['success' => false, 'marked' => 0, 'message' => 'A late arrival needs teacher approval in Manual Mode. No marks changed.'];
            }
        }
        $marked = 0;
        $errors = 0;

        $query = "INSERT INTO attendance (institution_id, session_id, class_name, section, technology_id, eligible_count, student_id, date, subject_id, status, check_in_time, marked_by, remarks, lecture_start)
                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                  ON DUPLICATE KEY UPDATE " . ($missingOnly ? "student_id = student_id" : "
                  marked_by = IF(status <> VALUES(status) OR NOT (remarks <=> VALUES(remarks)), VALUES(marked_by), marked_by),
                  check_in_time = CASE WHEN VALUES(status) IN ('present','late')
                      THEN COALESCE(check_in_time, TIME(late_requested_at), VALUES(check_in_time)) ELSE NULL END,
                  late_requested_at = IF(VALUES(status) = 'absent', late_requested_at, NULL),
                  status = VALUES(status), remarks = VALUES(remarks)");

        $stmt = $this->conn->prepare($query);
        if (!$stmt) {
            $this->conn->rollback();
            error_log('Attendance batch prepare failed: ' . $this->conn->error);
            return ['success' => false, 'marked' => 0, 'message' => 'Attendance could not be saved. Please try again.'];
        }

        try {
            foreach ($attendance_data as $student_id => $status) {
                $student_id = intval($student_id);
                $subjectSection = $roster[$student_id]['actual_section'];
                $subjectTechnologyId = (int)$roster[$student_id]['actual_tech'];
                $key = $subjectTechnologyId . ':' . $subjectSection;
                $eligibleCount = $counts[$key] ??= $this->countActiveCohort([
                    'class_name' => $subjectClass, 'section' => $subjectSection, 'technology_id' => $subjectTechnologyId,
                ]);
                $check_in_time = $date === date('Y-m-d') && in_array($status, ['present', 'late'], true) ? date('H:i:s') : null;
                $remark = trim($remarks_data[$student_id] ?? '');
                if ($remark === '') {
                    $remark = 'Manual Mode';
                }
                
                $stmt->bind_param("iissiiisississ",
                    $this->institution_id, 
                    $this->session_id,
                    $subjectClass,
                    $subjectSection,
                    $subjectTechnologyId,
                    $eligibleCount,
                    $student_id, 
                    $date, 
                    $subject_id,
                    $status, 
                    $check_in_time, 
                    $this->user_id,
                    $remark, $lecture
                );
                
                if (!$stmt->execute()) {
                    throw new Exception($stmt->error ?: 'Unable to save attendance.');
                }
                if ($stmt->affected_rows > 0) $marked++;
            }
            if (!function_exists('logAdminAction') || !logAdminAction(
                $this->conn,
                $this->institution_id,
                $actorEmail,
                'ATTENDANCE_MARK',
                "Saved subject attendance for {$date}; subject #{$subject_id}; requested " . count($attendance_data) . "; changed {$marked}."
            )) {
                throw new RuntimeException('Attendance audit could not be recorded.');
            }
            $this->conn->commit();
        } catch (Throwable $e) {
            $this->conn->rollback();
            $stmt->close();
            error_log('Attendance save failed: ' . $e->getMessage());
            return ['success' => false, 'marked' => 0, 'errors' => count($attendance_data), 'message' => 'Attendance was not saved. Please try again.'];
        }
        $stmt->close();

        return [
            'success' => true,
            'marked' => $marked,
            'unchanged' => count($attendance_data) - $marked,
            'errors' => $errors,
            'message' => ($marked > 0) ? "Attendance saved successfully for $marked student(s)." : 'Attendance was already up to date.'
        ];
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  GLOBAL ATTENDANCE & KIOSK SCANNER METHODS
    // ══════════════════════════════════════════════════════════════════════════

    /**
     * Get or initialize global attendance settings
     */
    public function getGlobalAttendanceSettings(): array {
        $settings = null;
        $stmt = $this->conn->prepare("SELECT * FROM global_attendance_settings WHERE institution_id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $this->institution_id);
            $stmt->execute();
            $res = $stmt->get_result();
            $settings = $res->fetch_assoc();
            $stmt->close();
        }

        if (!$settings || empty($settings)) {
            $insert_stmt = $this->conn->prepare("INSERT IGNORE INTO global_attendance_settings (institution_id, enable_scanning, scanner_class_name, checkin_start, checkin_end, late_starts_at, checkout_start, checkout_end, auto_send_sms, working_days) VALUES (?, 1, '[]', '07:00:00', '10:00:00', '08:00:00', '13:00:00', '18:00:00', 0, 'Mon,Tue,Wed,Thu,Fri,Sat')");
            if ($insert_stmt) {
                $insert_stmt->bind_param("i", $this->institution_id);
                $insert_stmt->execute();
                $insert_stmt->close();
            }

            $settings = [
                'institution_id' => $this->institution_id,
                'enable_scanning' => 1,
                'scanner_class_name' => '',
                'checkin_start' => '07:00:00',
                'checkin_end' => '10:00:00',
                'late_starts_at' => '08:00:00',
                'checkout_start' => '13:00:00',
                'checkout_end' => '18:00:00',
                'enable_sms' => 0,
                'messaging_service' => 'twilio',
                'messaging_mode' => 'sms',
                'auto_send_sms' => 0,
                'auto_mark_absent' => 0,
                'absent_process_time' => '18:00:00',
                'working_days' => 'Mon,Tue,Wed,Thu,Fri,Sat'
            ];
        }

        $settings['scanner_class_names'] = $this->normalizeScannerClasses($settings['scanner_class_name'] ?? '');
        $settings['day_schedules'] = $this->getAttendanceDaySchedules();
        return $settings;
    }

    /** Accept legacy single values and the current JSON-backed class list. */
    private function normalizeScannerClasses($value): array {
        if (!is_array($value)) {
            $decoded = json_decode((string)$value, true);
            $value = is_array($decoded) ? $decoded : (trim((string)$value) !== '' ? [(string)$value] : []);
        }
        return array_values(array_unique(array_filter(array_map(static fn($class): string => trim((string)$class), $value))));
    }

    private function isGateAttendanceHoliday(string $date): bool {
        $stmt = $this->conn->prepare('SELECT id FROM holidays WHERE holiday_date = ? AND institution_id IN (?, 0) LIMIT 1');
        $stmt->bind_param('si', $date, $this->institution_id);
        $stmt->execute();
        $isHoliday = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $isHoliday;
    }

    private const GATE_TIMING_FIELDS = [
        'checkin_start', 'checkin_end', 'late_starts_at', 'checkout_start', 'checkout_end', 'working_days', 'day_schedules',
    ];

    private function gateTimingAtCapture(DateTimeImmutable $capture): array {
        $utc = $capture->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $stmt = $this->conn->prepare('SELECT schedule_json FROM attendance_gate_schedule_history
            WHERE institution_id = ? AND replaced_at_utc > ? ORDER BY replaced_at_utc, id LIMIT 1');
        $stmt->bind_param('is', $this->institution_id, $utc);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ? json_decode($row['schedule_json'], true, 512, JSON_THROW_ON_ERROR) : [];
    }

    private function archiveGateTiming(array $previous): void {
        $keys = array_flip(self::GATE_TIMING_FIELDS);
        $timing = array_intersect_key($previous, $keys);
        if ($timing == array_intersect_key($this->getGlobalAttendanceSettings(), $keys)) return;
        $json = json_encode($timing, JSON_THROW_ON_ERROR);
        $stmt = $this->conn->prepare('INSERT INTO attendance_gate_schedule_history
            (institution_id, replaced_at_utc, schedule_json) VALUES (?, UTC_TIMESTAMP(), ?)');
        $stmt->bind_param('is', $this->institution_id, $json);
        $stmt->execute();
        $stmt->close();
    }

    /** Return explicitly configured weekday overrides, keyed by three-letter weekday. */
    private function getAttendanceDaySchedules(): array {
        $schedules = [];
        $stmt = $this->conn->prepare(
            "SELECT weekday, checkin_start, checkin_end, late_starts_at, checkout_start, checkout_end, absent_process_time
             FROM attendance_day_schedules
             WHERE institution_id = ?"
        );
        if (!$stmt) return $schedules;

        $stmt->bind_param('i', $this->institution_id);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $schedules[(string)$row['weekday']] = $row;
        }
        $stmt->close();
        return $schedules;
    }

    /** Resolve one date against its weekday override, falling back to institution defaults. */
    public function resolveAttendanceSchedule(array $settings, string $date): array {
        $weekday = date('D', strtotime($date));
        $override = $settings['day_schedules'][$weekday] ?? [];
        foreach (['checkin_start', 'checkin_end', 'late_starts_at', 'checkout_start', 'checkout_end', 'absent_process_time'] as $field) {
            if (isset($override[$field]) && $override[$field] !== '') {
                $settings[$field] = $override[$field];
            }
        }
        $settings['resolved_weekday'] = $weekday;
        $settings['has_day_override'] = !empty($override);
        return $settings;
    }

    /**
     * Trigger automated absentee lazy cron
     */
    public function triggerAutomatedAbsents(array $settings, string $selected_date, bool $force = false) {
        if ($this->session_id <= 0) return false;

        $settings = $this->resolveAttendanceSchedule($settings, $selected_date);
        $now_time = date('H:i:s');
        $is_today = ($selected_date === date('Y-m-d'));

        $day_of_week = date('D', strtotime($selected_date));
        $working_days_str = $settings['working_days'] ?? 'Mon,Tue,Wed,Thu,Fri,Sat';
        $working_days = array_map('trim', explode(',', $working_days_str));
        $is_working_day = in_array($day_of_week, $working_days);

        if ((!$is_working_day || $this->isGateAttendanceHoliday($selected_date)) && !$force) {
            return false;
        }

        if ($is_today && ($settings['auto_mark_absent'] ?? 0)) {
            $target_time = $settings['absent_process_time'] ?? '18:00:00';
            $last_run = $settings['last_absence_alert_date'] ?? '';

            $checkinEnd = $settings['checkin_end'] ?? '';
            if ($force || ($now_time >= $target_time && $now_time > $checkinEnd && $last_run !== $selected_date)) {
                $absentStudents = array_values(array_filter(
                    $this->getActiveGateRoster($selected_date),
                    static fn(array $student): bool => empty($student['attendance_id'])
                ));
                $this->conn->begin_transaction();
                $stmt = $this->conn->prepare("INSERT INTO global_attendance (institution_id, session_id, student_id, department_id, technology_id, class_name, section, eligible_count, att_date, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'absent')");
                if (!$stmt) {
                    $this->conn->rollback();
                    return false;
                }
                $count = 0;
                $cohortCounts = [];
                foreach ($absentStudents as $student) {
                    $cohortKey = (string)$student['class_name'] . "\0" . (string)$student['section'] . "\0" . (int)$student['technology_id'];
                    if (!isset($cohortCounts[$cohortKey])) {
                        $cohortCounts[$cohortKey] = $this->countActiveCohort([
                            'class_name' => (string)$student['class_name'],
                            'section' => (string)$student['section'],
                            'technology_id' => (int)$student['technology_id'],
                        ]);
                    }
                    $stmt->bind_param('iiiiissis', $this->institution_id, $student['session_id'], $student['id'], $student['department_id'], $student['technology_id'], $student['class_name'], $student['section'], $cohortCounts[$cohortKey], $selected_date);
                    if (!$stmt->execute()) {
                        $stmt->close();
                        $this->conn->rollback();
                        return false;
                    }
                    $count += $stmt->affected_rows;
                }
                $stmt->close();

                    foreach ($absentStudents as $student) {
                        $queued = $this->triggerSmsQueue('absence', $student, $settings, $now_time, $selected_date);
                        if (empty($queued['success']) && ($queued['error_code'] ?? '') === 'DATABASE_ERROR') {
                            $this->conn->rollback();
                            return false;
                        }
                    }

                    require_once __DIR__ . '/AuditEventService.php';
                    $audited = (new AuditEventService($this->conn))->record([
                        'institution_id' => $this->institution_id,
                        'system_identity' => 'attendance-automation-worker',
                        'action_code' => 'ATTENDANCE_AUTOMATED_ABSENCE',
                        'module' => 'attendance',
                        'target_type' => 'global_attendance',
                        'target_id' => $this->session_id . ':' . $selected_date,
                        'summary' => "Automatically marked {$count} student(s) absent for {$selected_date}.",
                        'metadata' => ['session_id' => $this->session_id, 'attendance_date' => $selected_date, 'marked_count' => $count],
                        'idempotency_key' => 'attendance-auto-absence:' . $this->institution_id . ':' . $this->session_id . ':' . $selected_date,
                    ]);
                    if (!$audited) {
                        $this->conn->rollback();
                        return false;
                    }

                    $update_stmt = $this->conn->prepare("UPDATE global_attendance_settings SET last_absence_alert_date = ? WHERE institution_id = ?");
                    if (!$update_stmt) {
                        $this->conn->rollback();
                        return false;
                    }
                    $update_stmt->bind_param("si", $selected_date, $this->institution_id);
                    if (!$update_stmt->execute()) {
                        $update_stmt->close();
                        $this->conn->rollback();
                        return false;
                    }
                    $update_stmt->close();
                $this->conn->commit();
                return $count;
            }
        }
        return false;
    }

    /**
     * Process RFID/Barcode Kiosk Scan with duplicate throttle and SMS trigger
     */
    public function processKioskScan(
        string $roll_no,
        string $target_date,
        array $settings,
        string $user_role = '',
        string $actorEmail = '',
        ?string $capturedAt = null,
        bool $checkinOnly = false,
        ?array $eventLedger = null
    ): array {
        $targetDate = DateTime::createFromFormat('!Y-m-d', $target_date);
        if (!$targetDate || $targetDate->format('Y-m-d') !== $target_date || $targetDate > new DateTime('today')) {
            return ['success' => false, 'message' => 'Attendance date is invalid.'];
        }

        $capturedDateTime = null;
        if ($capturedAt !== null) {
            $capturedDateTime = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $capturedAt) ?: null;
            $errors = DateTimeImmutable::getLastErrors();
            if (!$capturedDateTime || ($errors !== false && (($errors['warning_count'] ?? 0) > 0 || ($errors['error_count'] ?? 0) > 0))
                || $capturedDateTime->format('Y-m-d H:i:s') !== $capturedAt
                || $capturedDateTime->format('Y-m-d') !== $target_date) {
                return ['success' => false, 'message' => 'Offline scan timestamp is invalid.'];
            }
            $serverNow = new DateTimeImmutable('now');
            if ($capturedDateTime > $serverNow->modify('+5 minutes') || $capturedDateTime < $serverNow->modify('-30 days')) {
                return ['success' => false, 'message' => 'Offline scan is outside the permitted 30-day synchronization window.'];
            }
            if ($eventLedger !== null) {
                $settings = array_replace($settings, $this->gateTimingAtCapture($capturedDateTime));
            }
        }
        $settings = $this->resolveAttendanceSchedule($settings, $target_date);
        if (!$settings['enable_scanning']) {
            return ['success' => false, 'message' => 'Scanning is currently Disabled in Settings.'];
        }

        $workingDays = array_filter(array_map('trim', explode(',', (string)($settings['working_days'] ?? 'Mon,Tue,Wed,Thu,Fri,Sat'))));
        if (!in_array((string)$settings['resolved_weekday'], $workingDays, true)) {
            return ['success' => false, 'message' => 'Attendance scanning is not scheduled for this day.'];
        }
        if ($this->isGateAttendanceHoliday($target_date)) {
            return ['success' => false, 'message' => 'Attendance scanning is closed for a holiday.'];
        }

        $roll_no = trim($roll_no);
        if (empty($roll_no)) {
            return ['success' => false, 'message' => 'Empty roll number'];
        }

        $now = $capturedDateTime ? $capturedDateTime->format('H:i:s') : date('H:i:s');
        $is_checkin = false;
        $is_checkout = false;
        $att_status = 'present';

        if ($target_date !== date('Y-m-d') && !$capturedDateTime) {
            if ($user_role !== 'super_admin' && !checkPermission('edit_past_attendance')) {
                return ['success' => false, 'message' => 'Unauthorized: Higher privileges required to mark historical attendance.'];
            }
        } else {
            $limit_in = (!empty($settings['checkin_end']) && $settings['checkin_end'] !== '00:00:00') ? $settings['checkin_end'] : ($settings['checkout_start'] ?? '13:00:00');
            if ($settings['checkin_start'] && $now >= $settings['checkin_start'] && $now <= $limit_in
                && (empty($settings['checkout_start']) || $now < $settings['checkout_start'])) {
                $is_checkin = true;
            }

            if ($settings['checkout_start'] && $settings['checkout_end'] && $now >= $settings['checkout_start'] && $now <= $settings['checkout_end']) {
                $is_checkout = true;
            }

            $punctuality_threshold = (!empty($settings['late_starts_at'])) ? $settings['late_starts_at'] : $limit_in;

            if ($is_checkin && $now >= $punctuality_threshold) {
                $att_status = 'late';
            }

        }

        if ($checkinOnly) {
            $is_checkout = false;
        }

        // Student lookup
        $studentSql = "SELECT s.id, s.name, COALESCE(sa.roll_number, s.roll_no) AS roll_no, s.status,
                              COALESCE(sa.class_name, s.class_name) AS class_name,
                              COALESCE(sa.section, s.section) AS section,
                              COALESCE(sa.academic_session_id, s.session_id) AS session_id, s.student_image,
                              COALESCE(sa.department_id, s.department_id) AS department_id,
                              COALESCE(sa.technology_id, s.technology_id) AS technology_id,
                              s.parent_phone, s.email, t.name AS program_name
                       FROM students s
                       LEFT JOIN student_admissions sa ON sa.id = (
                           SELECT sa2.id FROM student_admissions sa2
                           WHERE sa2.student_id = s.id AND sa2.institution_id = s.institution_id AND sa2.status = 'active'
                           ORDER BY sa2.id DESC LIMIT 1
                       )
                       LEFT JOIN technologies t ON t.id = COALESCE(sa.technology_id, s.technology_id)
                           AND EXISTS (SELECT 1 FROM departments d WHERE d.id = t.dept_id AND d.institution_id = s.institution_id)
                       WHERE s.institution_id = ? AND COALESCE(sa.roll_number, s.roll_no) = ?
                         AND (? <= 0 OR COALESCE(sa.academic_session_id, s.session_id) = ?)";
        $studentSql .= ' LIMIT 1';
        $stmt = $this->conn->prepare($studentSql);
        $stmt->bind_param('isii', $this->institution_id, $roll_no, $this->session_id, $this->session_id);
        $stmt->execute();
        $student = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$student) {
            return ['success' => false, 'message' => "Student NOT Found (Roll: $roll_no)"];
        }

        if ($student['status'] === 'suspended') {
            return ['success' => false, 'message' => "Attendance DENIED: Student is currently SUSPENDED.", 'roll' => $roll_no];
        }

        if ($student['status'] !== 'active') {
            return ['success' => false, 'message' => "Attendance DENIED: Student status is " . ucfirst($student['status']), 'roll' => $roll_no];
        }

        if ($this->session_id > 0 && !empty($student['session_id']) && intval($student['session_id']) !== $this->session_id) {
            return ['success' => false, 'message' => "Restricted: Student belongs to another academic session.", 'roll' => $roll_no];
        }

        $scannerClasses = $this->normalizeScannerClasses($settings['scanner_class_names'] ?? $settings['scanner_class_name'] ?? '');
        if ($scannerClasses && !in_array(trim((string)$student['class_name']), $scannerClasses, true)) {
            return ['success' => false, 'message' => 'Attendance DENIED: This scanner is configured for ' . implode(', ', $scannerClasses) . '.', 'roll' => $roll_no];
        }

        $eligibleCount = $this->countActiveCohort([
            'class_name' => (string)$student['class_name'],
            'section' => (string)($student['section'] ?? ''),
            'technology_id' => (int)($student['technology_id'] ?? 0),
        ]);

        $scanLock = $this->acquireKioskScanLock((int)$student['id'], $target_date);
        if ($scanLock === null) {
            return ['success' => false, 'retryable' => true, 'message' => 'This student scan is already being processed and will retry automatically.', 'roll' => $roll_no];
        }

        try {
            // The per-student lock keeps simultaneous gates from racing this read/write decision.
            $stmt = $this->conn->prepare("SELECT global_attendance.*, TIMESTAMPDIFF(SECOND, updated_at, NOW()) AS seconds_since_update FROM global_attendance WHERE institution_id = ? AND student_id = ? AND att_date = ?");
            $stmt->bind_param("iis", $this->institution_id, $student['id'], $target_date);
            $stmt->execute();
            $att = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            $debounceSeconds = max(1, min(30, (int)($settings['scan_debounce_seconds'] ?? 3)));
            $withinDebounce = false;
            if ($att && $capturedDateTime) {
                $lastEventTime = !empty($att['checkout_time']) ? (string)$att['checkout_time'] : (string)($att['checkin_time'] ?? '');
                $lastEventAt = $lastEventTime !== ''
                    ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $target_date . ' ' . $lastEventTime)
                    : false;
                $withinDebounce = $lastEventAt
                    && abs($capturedDateTime->getTimestamp() - $lastEventAt->getTimestamp()) < $debounceSeconds;
            } elseif ($target_date === date('Y-m-d') && $att) {
                $withinDebounce = (int)($att['seconds_since_update'] ?? $debounceSeconds) < $debounceSeconds;
            }
            if ($withinDebounce) {
                return $this->buildKioskScanResponse(
                    [
                        'success' => true,
                        'already' => true,
                        'name' => (string)$student['name'],
                        'message' => "Scan ignored: this student was processed within the last {$debounceSeconds} seconds.",
                    ],
                    $student,
                    $att,
                    $target_date
                );
            }

            if ($target_date !== date('Y-m-d') && !$capturedDateTime) {
                if ($att) {
                    return $this->buildKioskScanResponse(
                        ['success' => true, 'already' => true, 'historical' => true, 'name' => (string)$student['name'], 'message' => 'Historical attendance is already recorded.'],
                        $student,
                        $att,
                        $target_date
                    );
                }
                $saved = $this->persistKioskMutation(function() use ($student, $eligibleCount, $target_date): bool {
                    $stmt = $this->conn->prepare("INSERT INTO global_attendance (institution_id, session_id, student_id, department_id, technology_id, class_name, section, eligible_count, att_date, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'present')");
                    $stmt->bind_param("iiiiissis", $this->institution_id, $student['session_id'], $student['id'], $student['department_id'], $student['technology_id'], $student['class_name'], $student['section'], $eligibleCount, $target_date);
                    $ok = $stmt->execute();
                    $stmt->close();
                    return $ok;
                }, null, $student, $settings, $now, $target_date, 'ATTENDANCE_GATE_CORRECTION', $eventLedger);
                if (empty($saved['success'])) return $saved;
                return $this->buildKioskScanResponse(
                    ['success' => true, 'historical' => true, 'name' => (string)$student['name'], 'class' => (string)$student['class_name'], 'message' => 'Historical attendance recorded without inventing check-in or check-out times.'],
                    $student,
                    null,
                    $target_date
                );
            }

            $exitAuthorization = null;
            $exitAuthorizationService = new StudentExitAuthorizationService($this->conn, $this->institution_id, $this->session_id);
            $hasOpenCheckin = $att && !empty($att['checkin_time']) && empty($att['checkout_time']);
            $needsExitOnlyAuthorization = !$att && !$is_checkin;
            if (($capturedDateTime || $target_date === date('Y-m-d')) && ($hasOpenCheckin || $needsExitOnlyAuthorization)) {
                $exitAuthorization = $exitAuthorizationService->findUsableForCheckout((int)$student['id'], $target_date, $now);
                if ($exitAuthorization) {
                    $is_checkin = false;
                    $is_checkout = true;
                }
            }
            if (!$is_checkin && !$is_checkout) {
                return [
                    'success' => false,
                    'message' => $att && !empty($att['checkin_time']) && empty($att['checkout_time'])
                        ? 'Exit not authorized for the current date and time.'
                        : "Out of Time Window. Current Time: $now",
                    'roll' => $roll_no,
                ];
            }

        $sName = (string)$student['name'];
        $sClass = (string)$student['class_name'] . ($student['section'] ? ' - ' . $student['section'] : '');

        // Handle Check-in Only
        if ($is_checkin && !$is_checkout) {
            if ($att && $att['checkin_time']) {
                return $this->buildKioskScanResponse(
                    ['success' => true, 'already' => true, 'name' => $sName, 'message' => "Already Checked In at {$att['checkin_time']}"],
                    $student,
                    $att,
                    $target_date
                );
            } else {
                $saved = $this->persistKioskMutation(function() use ($att, $now, $att_status, $student, $eligibleCount, $target_date): bool {
                    if ($att) {
                        $stmt = $this->conn->prepare("UPDATE global_attendance SET checkin_time = ?, status = ? WHERE id = ?");
                        $stmt->bind_param("ssi", $now, $att_status, $att['id']);
                    } else {
                        $stmt = $this->conn->prepare("INSERT INTO global_attendance (institution_id, session_id, student_id, department_id, technology_id, class_name, section, eligible_count, att_date, checkin_time, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                        $stmt->bind_param("iiiiississs", $this->institution_id, $student['session_id'], $student['id'], $student['department_id'], $student['technology_id'], $student['class_name'], $student['section'], $eligibleCount, $target_date, $now, $att_status);
                    }
                    $ok = $stmt->execute();
                    $stmt->close();
                    return $ok;
                }, 'checkin', $student, $settings, $now, $target_date, 'ATTENDANCE_GATE_CHECKIN', $eventLedger);
                if (empty($saved['success'])) return $saved;
            }
            $response = $this->buildKioskScanResponse(
                ['success' => true, 'checkin' => true, 'name' => $sName, 'class' => $sClass, 'time' => $now, 'message' => $att_status === 'late' ? 'LATE CHECK-IN recorded successfully!' : 'CHECKED IN successfully!'],
                $student,
                $att,
                $target_date
            );
            if ($capturedDateTime) $response['offline_sync'] = true;
            return $response;
        }

        // Handle Check-out Only
        if ($is_checkout && !$is_checkin) {
            if ((!$att || empty($att['checkin_time'])) && !$exitAuthorization) {
                $expiredReconciliation = $capturedDateTime
                    && $capturedDateTime < (new DateTimeImmutable('now'))->modify('-24 hours');
                return [
                    'success' => false,
                    'retryable' => !$expiredReconciliation,
                    'reason_code' => 'missing_checkin',
                    'message' => $expiredReconciliation
                        ? "Checkout was not recorded because no check-in was found within 24 hours."
                        : "Checkout is waiting for today's check-in record and will retry automatically.",
                    'roll' => $roll_no,
                ];
            }
            if ($att && !empty($att['checkout_time'])) {
                return $this->buildKioskScanResponse(
                    ['success' => true, 'already' => true, 'name' => $sName, 'message' => "Already Checked Out at {$att['checkout_time']}"],
                    $student,
                    $att,
                    $target_date
                );
            }

            $saved = $this->persistKioskMutation(function() use ($now, $att, $exitAuthorization, $exitAuthorizationService, $student, $target_date, $actorEmail, $eventLedger): bool {
                $ok = true;
                $attendanceId = null;
                if ($att && !empty($att['checkin_time'])) {
                    $attendanceId = (int)$att['id'];
                    $stmt = $this->conn->prepare("UPDATE global_attendance SET checkout_time = ? WHERE id = ? AND institution_id = ? AND checkout_time IS NULL");
                    $stmt->bind_param("sii", $now, $attendanceId, $this->institution_id);
                    $ok = $stmt->execute() && $stmt->affected_rows === 1;
                    $stmt->close();
                }
                if ($ok && $exitAuthorization) {
                    $consumed = $exitAuthorizationService->consumeForCheckout(
                        (int)$exitAuthorization['id'],
                        (int)$student['id'],
                        $attendanceId,
                        $target_date,
                        $now,
                        $this->user_id
                    );
                    if (empty($consumed['success'])) throw new RuntimeException((string)$consumed['message']);
                    require_once __DIR__ . '/AuditEventService.php';
                    if (!(new AuditEventService($this->conn))->record([
                        'institution_id' => $this->institution_id,
                        'actor_user_id' => $this->user_id > 0 ? $this->user_id : null,
                        'actor_email' => $actorEmail,
                        'system_identity' => $this->systemIdentity,
                        'action_code' => 'STUDENT_EXIT_AUTHORIZATION_USED',
                        'target_id' => (int)$student['id'],
                        'summary' => 'Student exit authorization used at the gate.',
                        'metadata' => [
                            'authorization_id' => (int)$exitAuthorization['id'],
                            'attendance_date' => $target_date,
                            'event_time' => $now,
                            'scan_event_id' => $eventLedger['event_id'] ?? null,
                        ],
                    ])) {
                        throw new RuntimeException('Exit authorization audit event could not be recorded.');
                    }
                }
                return $ok;
            }, (!$att || empty($att['checkout_time'])) ? 'checkout' : null, $student, $settings, $now, $target_date, 'ATTENDANCE_GATE_CHECKOUT', $eventLedger);
            if (empty($saved['success'])) return $saved;
            $msg = $exitAuthorization
                ? strtoupper((string)$exitAuthorization['authorization_type']) . ($att ? ' EXIT AUTHORIZED — CHECKED OUT successfully!' : ' EXIT AUTHORIZED — EXIT RECORDED successfully!')
                : ($att['checkout_time'] ? "Checkout Time UPDATED" : "CHECKED OUT successfully!");
            $response = $this->buildKioskScanResponse(
                ['success' => true, 'checkout' => true, 'name' => $sName, 'class' => $sClass, 'time' => $now, 'message' => $msg],
                $student,
                $att,
                $target_date
            );
            if ($exitAuthorization) {
                $response['exit_only'] = !$att;
                $response['exit_authorization'] = [
                    'id' => (int)$exitAuthorization['id'],
                    'type' => (string)$exitAuthorization['authorization_type'],
                ];
            }
            return $response;
        }

        // Overlapping Windows
        if ($is_checkin && $is_checkout) {
            if ($att && $att['checkin_time'] && !$att['checkout_time']) {
                $saved = $this->persistKioskMutation(function() use ($now, $att): bool {
                    $stmt = $this->conn->prepare("UPDATE global_attendance SET checkout_time = ? WHERE id = ? AND institution_id = ? AND checkout_time IS NULL");
                    $stmt->bind_param("sii", $now, $att['id'], $this->institution_id);
                    $ok = $stmt->execute() && $stmt->affected_rows === 1;
                    $stmt->close();
                    return $ok;
                }, 'checkout', $student, $settings, $now, $target_date, 'ATTENDANCE_GATE_CHECKOUT', $eventLedger);
                if (empty($saved['success'])) return $saved;
                return $this->buildKioskScanResponse(
                    ['success' => true, 'checkout' => true, 'name' => $sName, 'class' => $sClass, 'time' => $now, 'message' => "CHECKED OUT successfully!"],
                    $student,
                    $att,
                    $target_date
                );
            } elseif (!$att || !$att['checkin_time']) {
                $saved = $this->persistKioskMutation(function() use ($att, $now, $att_status, $student, $eligibleCount, $target_date): bool {
                    if ($att) {
                        $stmt = $this->conn->prepare("UPDATE global_attendance SET checkin_time = ?, status = ? WHERE id = ?");
                        $stmt->bind_param("ssi", $now, $att_status, $att['id']);
                    } else {
                        $stmt = $this->conn->prepare("INSERT INTO global_attendance (institution_id, session_id, student_id, department_id, technology_id, class_name, section, eligible_count, att_date, checkin_time, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                        $stmt->bind_param("iiiiississs", $this->institution_id, $student['session_id'], $student['id'], $student['department_id'], $student['technology_id'], $student['class_name'], $student['section'], $eligibleCount, $target_date, $now, $att_status);
                    }
                    $ok = $stmt->execute();
                    $stmt->close();
                    return $ok;
                }, 'checkin', $student, $settings, $now, $target_date, 'ATTENDANCE_GATE_CHECKIN', $eventLedger);
                if (empty($saved['success'])) return $saved;
                return $this->buildKioskScanResponse(
                    ['success' => true, 'checkin' => true, 'name' => $sName, 'class' => $sClass, 'time' => $now, 'message' => "CHECKED IN successfully!"],
                    $student,
                    $att,
                    $target_date
                );
            } else {
                return $this->buildKioskScanResponse(
                    ['success' => true, 'already' => true, 'name' => $sName, 'message' => "Already Checked Out at {$att['checkout_time']}"],
                    $student,
                    $att,
                    $target_date
                );
            }
        }

            return ['success' => false, 'message' => 'Scan processing completed without state change.'];
        } finally {
            $this->releaseKioskScanLock($scanLock);
        }
    }

    /**
     * Minimal active roster cached by a gate device for offline identification.
     * Contact fields and other student profile data are intentionally excluded.
     */
    public function getOfflineKioskRoster(string $targetDate): array {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $targetDate) ?: null;
        if (!$date || $date->format('Y-m-d') !== $targetDate || $date > new DateTimeImmutable('today')) {
            return ['success' => false, 'message' => 'Attendance date is invalid.'];
        }

        $settings = $this->getGlobalAttendanceSettings();
        $scannerClasses = $this->normalizeScannerClasses($settings['scanner_class_names'] ?? $settings['scanner_class_name'] ?? '');
        $roster = $this->getActiveGateRoster($targetDate);
        if ($scannerClasses) {
            $roster = array_values(array_filter($roster, static fn(array $student): bool => in_array(trim((string)($student['class_name'] ?? '')), $scannerClasses, true)));
        }
        $students = array_map(static function (array $student): array {
            return [
                'roll_no' => (string)$student['roll_no'],
                'name' => (string)$student['name'],
                'class_name' => (string)($student['class_name'] ?? ''),
                'section' => (string)($student['section'] ?? ''),
                'attendance_status' => (string)($student['attendance_status'] ?? ''),
                'checkin_time' => (string)($student['checkin_time'] ?? ''),
                'checkout_time' => (string)($student['checkout_time'] ?? ''),
            ];
        }, $roster);
        $classCounts = array_fill_keys($scannerClasses, 0);
        foreach ($students as $student) {
            $className = trim((string)$student['class_name']);
            if ($className !== '') $classCounts[$className] = ($classCounts[$className] ?? 0) + 1;
        }

        $versionRows = array_map(
            static fn(array $student): string => implode(':', [
                $student['roll_no'],
                $student['attendance_status'],
                $student['checkin_time'],
                $student['checkout_time'],
            ]),
            $students
        );
        $settings = $this->resolveAttendanceSchedule($settings, $targetDate);
        $workingDays = array_filter(array_map('trim', explode(',', (string)($settings['working_days'] ?? ''))));

        return [
            'success' => true,
            'date' => $targetDate,
            'roster_version' => hash('sha256', implode('|', $versionRows)),
            'students' => $students,
            'generated_at' => date(DATE_ATOM),
            'attendance_class' => implode(', ', $scannerClasses),
            'attendance_classes' => $scannerClasses,
            'class_counts' => $classCounts,
            'attendance_policy' => [
                'enabled' => !empty($settings['enable_scanning']),
                'working_day' => in_array((string)($settings['resolved_weekday'] ?? ''), $workingDays, true) && !$this->isGateAttendanceHoliday($targetDate),
                'checkin_start' => (string)($settings['checkin_start'] ?? ''),
                'checkin_end' => (string)($settings['checkin_end'] ?? ''),
                'late_starts_at' => (string)($settings['late_starts_at'] ?? ''),
                'checkout_start' => (string)($settings['checkout_start'] ?? ''),
                'checkout_end' => (string)($settings['checkout_end'] ?? ''),
            ],
        ];
    }

    /** Replay locally committed scans once, in captured order, through the normal gate rules. */
    public function syncOfflineKioskScans(array $events, array $settings, string $userRole = '', string $actorEmail = '', ?int $deviceId = null): array {
        if (count($events) > 100) {
            return ['success' => false, 'message' => 'A maximum of 100 offline scans can be synchronized at once.'];
        }

        usort($events, static function (array $left, array $right): int {
            return [(string)($left['captured_at'] ?? ''), (string)($left['event_id'] ?? '')]
                <=> [(string)($right['captured_at'] ?? ''), (string)($right['event_id'] ?? '')];
        });
        $results = [];
        foreach ($events as $event) {
            $eventId = trim((string)($event['event_id'] ?? ''));
            $rollNo = trim((string)($event['roll_no'] ?? ''));
            $capturedAt = trim((string)($event['captured_at'] ?? ''));
            if (!preg_match('/^[a-f0-9-]{16,64}$/i', $eventId)) {
                $results[] = ['event_id' => $eventId, 'success' => false, 'message' => 'Offline event identifier is invalid.'];
                continue;
            }
            if ($rollNo === '' || strlen($rollNo) > 100 || strlen($capturedAt) !== 19) {
                $results[] = ['event_id' => $eventId, 'success' => false, 'message' => 'Offline scan payload is invalid.'];
                continue;
            }

            $results[] = $this->syncOfflineKioskEvent($eventId, $rollNo, $capturedAt, $settings, $userRole, $actorEmail, $deviceId);
        }

        return ['success' => true, 'results' => $results];
    }

    private function syncOfflineKioskEvent(
        string $eventId,
        string $rollNo,
        string $capturedAt,
        array $settings,
        string $userRole,
        string $actorEmail,
        ?int $deviceId
    ): array {
        $lockName = 'sa_att_event_' . substr(hash('sha256', $this->institution_id . ':' . $eventId), 0, 36);
        $lock = $this->conn->prepare('SELECT GET_LOCK(?, 2) AS acquired');
        if (!$lock) return ['event_id' => $eventId, 'success' => false, 'retryable' => true, 'message' => 'Attendance event lock is temporarily unavailable.'];
        $lock->bind_param('s', $lockName);
        $lock->execute();
        $acquired = (int)($lock->get_result()->fetch_assoc()['acquired'] ?? 0) === 1;
        $lock->close();
        if (!$acquired) return ['event_id' => $eventId, 'success' => false, 'retryable' => true, 'message' => 'Attendance event is already being synchronized.'];

        try {
            $existing = $this->conn->prepare(
                'SELECT status, result_json FROM attendance_kiosk_events WHERE institution_id = ? AND event_uuid = ? LIMIT 1'
            );
            if (!$existing) return ['event_id' => $eventId, 'success' => false, 'retryable' => true, 'message' => 'Attendance event ledger is temporarily unavailable.'];
            $existing->bind_param('is', $this->institution_id, $eventId);
            $existing->execute();
            $stored = $existing->get_result()->fetch_assoc() ?: null;
            $existing->close();
            if ($stored && in_array((string)$stored['status'], ['processed', 'rejected'], true)) {
                $storedResult = json_decode((string)$stored['result_json'], true);
                if (is_array($storedResult)) {
                    $storedResult['event_id'] = $eventId;
                    $storedResult['replayed'] = true;
                    return $storedResult;
                }
            }

            if (!$stored) {
                $insert = $this->conn->prepare(
                    "INSERT INTO attendance_kiosk_events
                     (institution_id, session_id, device_id, event_uuid, roll_no, captured_at, status)
                     VALUES (?, NULLIF(?, 0), NULLIF(?, 0), ?, ?, ?, 'pending')"
                );
                if (!$insert) return ['event_id' => $eventId, 'success' => false, 'retryable' => true, 'message' => 'Attendance event could not be staged and will retry automatically.'];
                $resolvedDeviceId = (int)($deviceId ?? 0);
                $insert->bind_param('iiisss', $this->institution_id, $this->session_id, $resolvedDeviceId, $eventId, $rollNo, $capturedAt);
                $inserted = $insert->execute();
                $insert->close();
                if (!$inserted) return ['event_id' => $eventId, 'success' => false, 'retryable' => true, 'message' => 'Attendance event could not be staged and will retry automatically.'];
            }

            $result = $this->processKioskScan(
                $rollNo,
                substr($capturedAt, 0, 10),
                $settings,
                $userRole,
                $actorEmail,
                $capturedAt,
                false,
                ['event_id' => $eventId]
            );
            $result['event_id'] = $eventId;
            $result['offline_sync'] = true;
            if (!empty($result['retryable'])) return $result;
            $status = !empty($result['success']) ? 'processed' : 'rejected';
            $resultJson = json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($resultJson === false) $resultJson = json_encode(['event_id' => $eventId, 'success' => false, 'message' => 'Attendance result could not be encoded.']);
            $update = $this->conn->prepare(
                'UPDATE attendance_kiosk_events
                 SET status = ?, result_json = ?, processed_at = NOW()
                 WHERE institution_id = ? AND event_uuid = ?'
            );
            if (!$update) return ['event_id' => $eventId, 'success' => false, 'retryable' => true, 'message' => 'Attendance event result could not be saved and will retry automatically.'];
            $update->bind_param('ssis', $status, $resultJson, $this->institution_id, $eventId);
            $updated = $update->execute();
            $update->close();
            if (!$updated) return ['event_id' => $eventId, 'success' => false, 'retryable' => true, 'message' => 'Attendance event result could not be saved and will retry automatically.'];
            return $result;
        } finally {
            $release = $this->conn->prepare('SELECT RELEASE_LOCK(?)');
            if ($release) {
                $release->bind_param('s', $lockName);
                $release->execute();
                $release->close();
            }
        }
    }

    private function acquireKioskScanLock(int $studentId, string $targetDate): ?string {
        $lockName = 'sa_att_' . substr(hash('sha256', $this->institution_id . ':' . $studentId . ':' . $targetDate), 0, 40);
        $stmt = $this->conn->prepare('SELECT GET_LOCK(?, 2) AS acquired');
        if (!$stmt) return null;
        $stmt->bind_param('s', $lockName);
        $stmt->execute();
        $acquired = (int)($stmt->get_result()->fetch_assoc()['acquired'] ?? 0) === 1;
        $stmt->close();
        return $acquired ? $lockName : null;
    }

    private function releaseKioskScanLock(string $lockName): void {
        $stmt = $this->conn->prepare('SELECT RELEASE_LOCK(?)');
        if (!$stmt) return;
        $stmt->bind_param('s', $lockName);
        $stmt->execute();
        $stmt->close();
    }

    private function buildKioskScanResponse(array $response, array $student, ?array $before, string $targetDate): array {
        $stmt = $this->conn->prepare(
            'SELECT id, status, checkin_time, checkout_time
             FROM global_attendance
             WHERE institution_id = ? AND student_id = ? AND att_date = ?
             LIMIT 1'
        );
        if (!$stmt) return $response;
        $studentId = (int)$student['id'];
        $stmt->bind_param('iis', $this->institution_id, $studentId, $targetDate);
        $stmt->execute();
        $after = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
        if (!$after) return $response;

        $flags = static function(?array $row): array {
            $status = (string)($row['status'] ?? '');
            return [
                'present' => in_array($status, ['present', 'late', 'leave'], true) ? 1 : 0,
                'in_prem' => !empty($row['checkin_time']) && empty($row['checkout_time']) && in_array($status, ['present', 'late'], true) ? 1 : 0,
                'absent' => $status === 'absent' ? 1 : 0,
            ];
        };
        $beforeFlags = $flags($before);
        $afterFlags = $flags($after);

        $response['log'] = [
            'id' => (int)$after['id'],
            'student_id' => $studentId,
            'att_date' => $targetDate,
            'status' => $after['status'],
            'checkin_time' => $after['checkin_time'],
            'checkout_time' => $after['checkout_time'],
            'name' => (string)$student['name'],
            'roll_no' => (string)$student['roll_no'],
            'class_name' => (string)($student['class_name'] ?? ''),
            'program_name' => (string)($student['program_name'] ?? ''),
            'photo_file' => !empty($student['student_image'])
                && !in_array(strtolower(basename((string)$student['student_image'])), ['placeholder.png', 'student_default.png', 'user-placeholder.png'], true)
                    ? basename((string)$student['student_image'])
                    : '',
        ];
        $response['stats_delta'] = [
            'present' => $afterFlags['present'] - $beforeFlags['present'],
            'in_prem' => $afterFlags['in_prem'] - $beforeFlags['in_prem'],
            'absent' => $afterFlags['absent'] - $beforeFlags['absent'],
        ];
        return $response;
    }

    /**
     * Dispatch SMS into queue
     */
    private function persistKioskMutation(callable $mutation, ?string $notificationType, array $student, array $settings, string $time, string $eventDate, string $auditAction, ?array $eventLedger = null): array {
        $this->conn->begin_transaction();
        try {
            if (!$mutation()) throw new RuntimeException('Attendance record could not be saved.');
            if ($notificationType !== null) {
                $queued = $this->triggerSmsQueue($notificationType, $student, $settings, $time, $eventDate);
                if (empty($queued['success']) && ($queued['error_code'] ?? '') === 'DATABASE_ERROR') {
                    throw new RuntimeException('Attendance notification could not be staged.');
                }
            }
            require_once __DIR__ . '/AuditEventService.php';
            $auditEventKey = trim((string)($eventLedger['event_id'] ?? ''));
            if ($auditEventKey === '') $auditEventKey = $time;
            $audited = (new AuditEventService($this->conn))->record([
                'institution_id' => $this->institution_id,
                'actor_user_id' => $this->user_id > 0 ? $this->user_id : null,
                'actor_email' => $this->resolveActorEmail(),
                'action_code' => $auditAction,
                'module' => 'attendance',
                'target_type' => 'global_attendance',
                'target_id' => (int)$student['id'] . ':' . $eventDate,
                'target_label' => (string)$student['name'],
                'summary' => 'Gate attendance updated for ' . (string)$student['name'] . '.',
                'metadata' => ['student_id' => (int)$student['id'], 'attendance_date' => $eventDate, 'event_time' => $time],
                'idempotency_key' => strtolower($auditAction) . ':' . $this->institution_id . ':' . (int)$student['id'] . ':' . $eventDate . ':' . $auditEventKey,
                'system_identity' => $this->systemIdentity,
            ]);
            if (!$audited) throw new RuntimeException('Attendance audit event could not be recorded.');
            if ($eventLedger !== null) {
                $eventId = (string)($eventLedger['event_id'] ?? '');
                $ledgerResult = json_encode([
                    'success' => true,
                    'event_id' => $eventId,
                    'offline_sync' => true,
                    'message' => 'Attendance event was processed successfully.',
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                $ledger = $this->conn->prepare(
                    "UPDATE attendance_kiosk_events
                     SET status = 'processed', result_json = ?, processed_at = NOW()
                     WHERE institution_id = ? AND event_uuid = ? AND status = 'pending'"
                );
                if (!$ledger) throw new RuntimeException('Attendance event ledger could not be finalized.');
                $ledger->bind_param('sis', $ledgerResult, $this->institution_id, $eventId);
                $ledgerSaved = $ledger->execute() && $ledger->affected_rows === 1;
                $ledger->close();
                if (!$ledgerSaved) throw new RuntimeException('Attendance event ledger could not be finalized.');
            }
            $this->conn->commit();
            return ['success' => true];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['success' => false, 'retryable' => true, 'message' => $e->getMessage()];
        }
    }

    private function triggerSmsQueue(string $type, array $student, array $settings, string $time_str, string $eventDate): array {
        // Historical corrections must never notify parents as if they happened today.
        if ($eventDate !== date('Y-m-d')) {
            return ['success' => true, 'queued' => false, 'skipped' => true];
        }
        $target_contact = $student['parent_phone'] ?? '';
        $toggle = ['checkin' => 'enable_sms_checkin', 'checkout' => 'enable_sms_checkout', 'absence' => 'enable_sms_absent'][$type] ?? '';
        if (empty($settings['enable_sms']) || empty($settings['auto_send_sms']) || empty($settings[$toggle]) || empty($target_contact)) {
            return ['success' => true, 'queued' => false, 'skipped' => true];
        }

        $template = match ($type) {
            'checkin' => $settings['sms_template_checkin'] ?? '',
            'checkout' => $settings['sms_template_checkout'] ?? '',
            'absence' => $settings['sms_template_absent'] ?? '',
            default => '',
        };
        if (empty(trim($template))) return ['success' => true, 'queued' => false, 'skipped' => true];

        $s_class = ($student['class_name'] ?? '') . (!empty($student['section']) ? ' ('.$student['section'].')' : '');
        $msg = str_ireplace(
            ['[Student Name]', '[Student Class/Year]', '[Roll No]', '[Time]', '[Date]'],
            [$student['name'], $s_class, $student['roll_no'] ?? '', date('h:i A', strtotime($time_str)), date('d M Y', strtotime($eventDate))],
            $template
        );

        $mode = $settings['messaging_mode'] ?? 'sms';
        return MessagingQueueService::enqueue(
            $this->conn,
            $this->institution_id,
            (int)$student['id'],
            $target_contact,
            $msg,
            $mode,
            'attendance',
            [
                'event_key' => $type,
                'business_type' => 'attendance',
                'business_id' => (int)$student['id'] . ':' . $eventDate . ':' . $type,
                'template_key' => 'attendance_' . $type,
            ]
        );
    }

    /**
     * Normalize international phone numbers
     */
    public function normalizePhone(string $phone): string {
        if (empty($phone)) return '';
        $digits = preg_replace('/\D/', '', $phone);
        $len = strlen($digits);
        if ($len < 7 || $len > 15) {
            return '';
        }

        // Pakistani mobile numbers: 03XXXXXXXXX (11 digits) or 3XXXXXXXXX (10 digits)
        if ($len === 11 && $digits[0] === '0' && $digits[1] === '3') {
            return '+92' . substr($digits, 1);
        }
        if ($len === 10 && $digits[0] === '3') {
            return '+92' . $digits;
        }

        // International numbers with country code already present
        return '+' . $digits;
    }

    /**
     * Fetch paginated gate scanner logs
     */
    public function fetchScanLogs(string $target_date, int $page = 1, int $limit = 100, string $search = ''): array {
        $offset = ($page - 1) * $limit;
        $where_clause = "ga.institution_id = ? AND ga.att_date = ?";
        $params = [$this->institution_id, $target_date];
        $types = "is";

        if ($this->session_id != -1) {
            $where_clause .= " AND ga.session_id = ?";
            $params[] = $this->session_id;
            $types .= "i";
        }

        if (!empty($search)) {
            $where_clause .= " AND (s.name LIKE ? OR s.roll_no LIKE ?)";
            $search_param = "%$search%";
            $params[] = $search_param;
            $params[] = $search_param;
            $types .= "ss";
        }

        $count_query = "SELECT COUNT(*) as total FROM global_attendance ga JOIN students s ON ga.student_id = s.id AND s.institution_id = ga.institution_id WHERE $where_clause";
        $c_stmt = $this->conn->prepare($count_query);
        $c_stmt->bind_param($types, ...$params);
        $c_stmt->execute();
        $total_records = $c_stmt->get_result()->fetch_assoc()['total'] ?? 0;
        $total_pages = ceil($total_records / $limit);
        $c_stmt->close();

        $query = "SELECT ga.id, ga.student_id, ga.att_date, ga.status, ga.checkin_time, ga.checkout_time, ga.checkout_is_administrative, s.name, s.roll_no, s.class_name, t.name as program_name
                  FROM global_attendance ga
                  JOIN students s ON ga.student_id = s.id AND s.institution_id = ga.institution_id
                  LEFT JOIN technologies t ON s.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = s.institution_id)
                  WHERE $where_clause
                  ORDER BY GREATEST(IFNULL(ga.checkout_time, '00:00:00'), IFNULL(ga.checkin_time, '00:00:00')) DESC LIMIT ? OFFSET ?";

        $stmt = $this->conn->prepare($query);
        $bind_params = array_merge($params, [$limit, $offset]);
        $stmt->bind_param($types . "ii", ...$bind_params);
        $stmt->execute();
        $logs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return [
            'success' => true,
            'data' => $logs,
            'pagination' => [
                'total_records' => $total_records,
                'total_pages' => $total_pages,
                'current_page' => $page,
                'limit' => $limit,
                'offset' => $offset
            ]
        ];
    }

    /**
     * Get active enrolled student count map grouped by class and section
     * Returns:
     *   ['by_section' => ['1st___A' => 530, '1st___B' => 77], 'by_class' => ['1st' => 607], 'total' => 607]
     */
    public function getClassEnrollmentStrengthMap(int $tech_id = 0): array {
        $query = "SELECT class_name, IFNULL(section, '') as section, COUNT(*) as cnt 
                  FROM students 
                  WHERE institution_id = ? AND status = 'active' AND (session_id = ? OR ? = -1)";
        $params = [$this->institution_id, $this->session_id, $this->session_id];
        $types = "iii";

        if ($tech_id > 0) {
            $query .= " AND technology_id = ?";
            $params[] = $tech_id;
            $types .= "i";
        }
        $query .= $this->technologyScope('technology_id', $params, $types);

        $query .= " GROUP BY class_name, IFNULL(section, '')";

        $by_section = [];
        $by_class = [];
        $total = 0;

        $stmt = $this->conn->prepare($query);
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $cls = trim($row['class_name'] ?? '');
                $sec = trim($row['section'] ?? '');
                $cnt = (int)$row['cnt'];
                $by_section[$cls . '___' . $sec] = $cnt;
                $by_class[$cls] = ($by_class[$cls] ?? 0) + $cnt;
                $total += $cnt;
            }
            $stmt->close();
        }

        return [
            'by_section' => $by_section,
            'by_class'   => $by_class,
            'total'      => $total
        ];
    }

    public function getAttendanceHistory(array $filters): array {
        return $this->registerHistory($filters, false);
    }

    public function getGlobalAttendanceHistory(array $filters, bool $export = false): array {
        return $this->registerHistory($filters, true, $export);
    }

    /** A status filter selects whole registers, never individual marks within the register. */
    private function registerHistory(array $filters, bool $gate, bool $export = false): array {
        $start = ($filters['start_date'] ?? '') ?: ($gate ? date('Y-m-d', strtotime('-30 days')) : '2000-01-01');
        $end = ($filters['end_date'] ?? '') ?: date('Y-m-d');
        foreach ([$start, $end] as $day) {
            if (!($parsed = DateTime::createFromFormat('!Y-m-d', $day)) || $parsed->format('Y-m-d') !== $day || $start > $end) {
                throw new DomainException('Choose a valid date range.');
            }
        }
        if ($this->session_id <= 0) throw new DomainException('Select an academic session.');
        $limit = (int)($filters['limit'] ?? 50);
        if (!in_array($limit, [25,50,100], true)) $limit = 50;
        $student = (int)($filters['student_id'] ?? 0);
        $table = $gate ? 'global_attendance' : 'attendance';
        $date = $gate ? 'a.att_date' : 'a.date';
        $time = $gate ? 'a.checkin_time' : 'a.check_in_time';
        $params = [$this->institution_id, $this->session_id, $start, $end];
        $types = 'iiss';
        $where = "a.institution_id=? AND a.session_id=? AND $date BETWEEN ? AND ?";
        foreach (['class_name','section'] as $field) {
            $value = trim($filters[$field] ?? '');
            if ($value !== '' && strtolower($value) !== 'all') {
                $where .= " AND a.$field=?";
                $params[] = $value;
                $types .= 's';
            }
        }
        foreach (['technology_id'=>($filters['technology_id'] ?? $filters['tech_id'] ?? 0),
                  'subject_id'=>$gate ? 0 : ($filters['subject_id'] ?? 0), 'student_id'=>$student] as $field=>$id) {
            if ((int)$id > 0) {
                $where .= " AND a.$field=?";
                $params[] = (int)$id;
                $types .= 'i';
            }
        }
        $where .= $this->technologyScope('a.technology_id', $params, $types);
        $from = "FROM $table a JOIN students s ON s.id=a.student_id AND s.institution_id=a.institution_id
            LEFT JOIN technologies t ON t.id=a.technology_id AND EXISTS
                (SELECT 1 FROM departments d WHERE d.id=t.dept_id AND d.institution_id=a.institution_id)";
        if (!$gate) {
            $from .= " LEFT JOIN subjects sub ON sub.id=a.subject_id AND sub.institution_id=a.institution_id
                       LEFT JOIN users u ON u.id=a.marked_by AND u.institution_id=a.institution_id";
        }
        $combinePrograms = $gate && (int)($filters['technology_id'] ?? $filters['tech_id'] ?? 0) <= 0;
        $historyWhere = $where;
        $search = trim($filters['search'] ?? '');
        if ($search !== '') {
            $extra = $gate ? '' : ',sub.subject_name,sub.code,a.lecture_start';
            $where .= " AND LOCATE(?, CONCAT_WS(' ',a.class_name,a.section,t.name,$date $extra)) > 0";
            $params[] = $search;
            $types .= 's';
        }
        $subject = $gate ? "0 AS subject_id, '' AS lecture_start, 'Gate scans' AS subject_name, 'Gate register' AS creator"
            : "a.subject_id, a.lecture_start, COALESCE(MAX(sub.subject_name),'General Attendance') AS subject_name,
               CASE WHEN COUNT(DISTINCT a.marked_by)>1 THEN 'Multiple markers'
                    ELSE COALESCE(MAX(u.name),'Unverified') END AS creator";
        $group = "$date, COALESCE(a.class_name,''), COALESCE(a.section,''), COALESCE(a.technology_id,0)"
            . ($gate ? '' : ', a.subject_id, a.lecture_start');
        $eligible = $student > 0 ? '1' : 'GREATEST(COUNT(*), NULLIF(MAX(a.eligible_count),0))';
        // Search a combined register as a unit, so View and exports include the same programs.
        if (!$combinePrograms) $historyWhere = $where;
        $grouped = "SELECT $date AS date, COALESCE(a.class_name,'') AS class_name, COALESCE(a.section,'') AS section,
            COALESCE(a.technology_id,0) AS technology_id, COALESCE(MAX(t.name),'General') AS tech_name,
            $subject, MIN($time) AS first_time,
            $eligible AS eligible_count, COUNT(*) AS marked_count,
            SUM(a.status='present') AS present, SUM(a.status='late') AS late,
            SUM(a.status='absent') AS absent, SUM(a.status='leave') AS leave_count,
            SUM(a.status='excused') AS excused, SUM(a.status IN ('present','late')) AS turnout_count
            $from WHERE $historyWhere GROUP BY $group";
        if ($combinePrograms) {
            // Enrollment snapshots belong to a program. Never infer a total from partial snapshots.
            $grouped = "SELECT date, class_name, section, 0 AS technology_id,
                IF(COUNT(*)=1,MAX(tech_name),CONCAT(COUNT(*),' programs')) AS tech_name,
                0 AS subject_id, '' AS lecture_start, 'Gate scans' AS subject_name, 'Gate register' AS creator,
                MIN(first_time) AS first_time,
                IF(COUNT(eligible_count)=COUNT(*),SUM(eligible_count),NULL) AS eligible_count,
                SUM(marked_count) AS marked_count, SUM(present) AS present, SUM(late) AS late,
                SUM(absent) AS absent, SUM(leave_count) AS leave_count, SUM(excused) AS excused,
                SUM(turnout_count) AS turnout_count FROM ($grouped) programs GROUP BY date,class_name,section";
            if ($search !== '') {
                $grouped .= " HAVING MAX(LOCATE(?, CONCAT_WS(' ',class_name,section,programs.tech_name,date))) > 0";
            }
        }
        $query = function(string $sql) use ($types, $params) {
            $stmt = $this->conn->prepare($sql);
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();
            $stmt->close();
            return $result;
        };
        $status = $gate ? (['present'=>'present','late'=>'late','absent'=>'absent','leave'=>'leave_count'][$filters['status'] ?? ''] ?? '') : '';
        $match = $status ? "$status > 0" : '1';
        $totals = $query("SELECT COUNT(*) AS sessions, SUM($match) AS matches_count,
            SUM(IF(eligible_count IS NULL,0,turnout_count)) AS known_turnout, SUM(eligible_count) AS eligible,
            SUM(present) AS present, SUM(turnout_count) AS turnout,
            SUM(eligible_count IS NULL OR marked_count < eligible_count) AS incomplete,
            SUM(eligible_count IS NULL) AS unknown_count FROM ($grouped) registers")->fetch_assoc();
        $count = (int)$totals['matches_count'];
        $pages = max(1, (int)ceil($count / $limit));
        $page = min($pages, max(1, (int)($filters['page'] ?? 1)));
        $offset = ($page - 1) * $limit;
        if ($export && $count > 10000) throw new LengthException('More than 10,000 registers. Narrow your date range.');
        $paging = $export ? 'LIMIT 10001' : "LIMIT $limit OFFSET $offset";
        $order = ['date'=>'date','class'=>'class_name','mix'=>'turnout_count','rate'=>'rate'][$filters['sort'] ?? ''] ?? 'date';
        $direction = ($filters['direction'] ?? '') === 'asc' ? 'ASC' : 'DESC';
        $history = $query("SELECT registers.*, TIME_FORMAT(first_time,'%h:%i %p') AS time, ROUND(100*turnout_count/NULLIF(eligible_count,0),1) AS rate
            FROM ($grouped) registers WHERE $match ORDER BY $order $direction, date DESC, lecture_start DESC,
            class_name, section, technology_id, subject_id $paging")->fetch_all(MYSQLI_ASSOC);
        if ($export && count($history) > 10000) throw new LengthException('Narrow your date range.');
        foreach ($history as &$row) {
            $row['student_id'] = $student;
            $row['unmarked_count'] = $row['eligible_count'] === null ? null : (int)$row['eligible_count'] - (int)$row['marked_count'];
            $row['is_complete'] = $row['unmarked_count'] === 0;
            $row['completion_state'] = $row['is_complete'] ? 'complete' : 'incomplete';
        }
        unset($row);
        // Do not label an incomplete register as good standing. Keep approved leave separate from absence.
        $risk = $query("SELECT a.student_id $from WHERE $where GROUP BY a.student_id
            HAVING SUM(a.status IN ('present','late')) < 0.75 * SUM(a.status IN ('present','late','absent'))")->num_rows;
        return ['history'=>$history, 'pagination'=>['page'=>$page,'limit'=>$limit,'total'=>$count,'pages'=>$pages],
            'stats'=>['total_sessions'=>(int)$totals['sessions'], 'total_eligible'=>(int)$totals['eligible'],
                'avg_attendance'=>$totals['eligible'] ? round(100*$totals['known_turnout']/$totals['eligible'],1) : null,
                'punctuality'=>$totals['turnout'] ? round(100*$totals['present']/$totals['turnout'],1) : null,
                'at_risk'=>$risk, 'incomplete'=>(int)$totals['incomplete'], 'unknown_count'=>(int)$totals['unknown_count'],
                'individual'=>$student > 0]];
    }

    public function getAttendanceSessionDetails(string $date, string $class_name, string $section = '', int $subject_id = 0,
        string $lecture = '', ?int $technology = null, int $student = 0): array {
        return $this->registerDetails(false, $date, $class_name, $section, $technology, $student, $subject_id, self::lectureTime($lecture));
    }

    public function getGlobalAttendanceDetails(string $date, string $class_name, string $section = '', ?int $technology = null, int $student = 0, bool $generalOnly = false): array {
        return $this->registerDetails(true, $date, $class_name, $section, $generalOnly ? 0 : ($technology ?: null), $student);
    }

    private function registerDetails(bool $gate, string $date, string $class, string $section, ?int $technology,
        int $student, int $subject = 0, string $lecture = ''): array {
        if ($this->session_id <= 0) throw new DomainException('Select an academic session.');
        $table = $gate ? 'global_attendance' : 'attendance';
        $day = $gate ? 'att_date' : 'date';
        $params = [$this->institution_id, $this->session_id, $date, $class, $section];
        $types = 'iisss';
        $where = "a.institution_id=? AND a.session_id=? AND a.$day=? AND COALESCE(a.class_name,'')=? AND COALESCE(a.section,'')=?";
        if ($technology !== null) {
            $where .= ' AND COALESCE(a.technology_id,0)=?';
            $params[] = $technology;
            $types .= 'i';
        }
        if ($student > 0) {
            $where .= ' AND a.student_id=?';
            $params[] = $student;
            $types .= 'i';
        }
        $where .= $this->technologyScope('a.technology_id', $params, $types);
        $join = '';
        $fields = "TIME_FORMAT(a.checkin_time,'%h:%i %p') AS checkin_time,
                   TIME_FORMAT(a.checkout_time,'%h:%i %p') AS checkout_time, a.checkout_is_administrative";
        if (!$gate) {
            $where .= " AND COALESCE(a.subject_id,0)=? AND a.lecture_start=?";
            $params[] = $subject;
            $params[] = $lecture;
            $types .= 'is';
            $join = 'LEFT JOIN subjects sub ON sub.id=a.subject_id AND sub.institution_id=a.institution_id';
            $fields = "TIME_FORMAT(a.check_in_time,'%h:%i %p') AS checkin_time, a.subject_id,
                       COALESCE(sub.subject_name,'General Attendance') AS subject_name, a.lecture_start";
        }
        $stmt = $this->conn->prepare("SELECT a.id AS attendance_id,a.student_id,a.status,a.class_name,a.section,
            a.technology_id,a.eligible_count,s.name,s.name AS student_name,s.roll_no,COALESCE(t.name,'General') AS tech_name,$fields
            FROM $table a JOIN students s ON s.id=a.student_id AND s.institution_id=a.institution_id
            LEFT JOIN technologies t ON t.id=a.technology_id AND EXISTS
                (SELECT 1 FROM departments d WHERE d.id=t.dept_id AND d.institution_id=a.institution_id)
            $join WHERE $where");
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $records = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        $rows = [];
        $counts = ['present'=>0,'late'=>0,'absent'=>0,'leave'=>0,'excused'=>0];
        $cohorts = [];
        foreach ($records as $row) {
            $key = $gate ? (int)$row['technology_id'] : 0;
            $cohorts[$key] ??= ['marked'=>0, 'eligible'=>0, 'name'=>$row['tech_name']];
            $cohorts[$key]['marked']++;
            $cohorts[$key]['eligible'] = max($cohorts[$key]['eligible'], (int)$row['eligible_count']);
            $counts[$row['status']]++;
            $rows[$row['student_id']] = $row + ['id'=>$row['student_id'], 'is_marked'=>true];
        }
        $marked = count($rows);
        $eligible = $student > 0 ? $marked : null;
        if (!$student && $cohorts && !in_array(0, array_column($cohorts, 'eligible'), true)) {
            $eligible = 0;
            foreach ($cohorts as $cohort) $eligible += max($cohort['eligible'], $cohort['marked']);
        }
        $first = $records[0] ?? [];
        if ($marked && !$student && $date === date('Y-m-d')) {
            $tech = $technology ?? (int)$first['technology_id'];
            $roster = $gate ? $this->getActiveGateRoster($date)
                : $this->getStudentsForAttendance($date, $subject, $class, $section, $tech, '', $lecture);
            foreach ($roster as $member) {
                $memberTech = (int)$member['technology_id'];
                if ((string)$member['class_name'] !== $class || (string)$member['section'] !== $section
                    || ($gate ? !isset($cohorts[$memberTech]) : $memberTech !== $tech) || isset($rows[$member['id']])) continue;
                $rows[$member['id']] = ['student_id'=>$member['id'],'id'=>$member['id'],'name'=>$member['name'],
                    'student_name'=>$member['name'],'roll_no'=>$member['roll_no'],'class_name'=>$class,'section'=>$section,
                    'technology_id'=>$memberTech,'tech_name'=>$cohorts[$gate ? $memberTech : 0]['name'],'subject_id'=>$subject,'subject_name'=>$first['subject_name'] ?? '',
                    'status'=>'unmarked','is_marked'=>false,'checkin_time'=>null,'checkout_time'=>null,'attendance_id'=>null];
            }
            $eligible = max($eligible ?? 0, count($rows));
        }
        $summary = self::registerTotals($counts, $eligible, $marked, count($rows));
        $summary['subjects'] = array_unique(array_column($records,'subject_name'));
        if ($gate && count($cohorts) > 1) {
            // Preserve each program's enrollment snapshot even when some names are unavailable.
            $programCounts = [];
            foreach ($rows as $row) {
                $key = (int)$row['technology_id'];
                $programCounts[$key] ??= array_fill_keys(array_keys($counts), 0);
                if ($row['is_marked']) $programCounts[$key][$row['status']]++;
                $cohorts[$key]['known'] = ($cohorts[$key]['known'] ?? 0) + 1;
            }
            foreach ($cohorts as $key => $cohort) {
                $size = $cohort['eligible'] || $date === date('Y-m-d')
                    ? max($cohort['eligible'], $cohort['known']) : null;
                $summary['programs'][$key] = self::registerTotals(
                    $programCounts[$key], $size, $cohort['marked'], $cohort['known']
                );
            }
        }
        return ['summary'=>$summary,'students'=>self::orderRegister(array_values($rows))];
    }

    private static function registerTotals(array $counts, ?int $eligible, int $marked, int $known): array {
        $turnout = $counts['present'] + $counts['late'];
        $unmarked = $eligible === null ? null : $eligible - $marked;
        $complete = $eligible && $unmarked === 0;
        return $counts + ['eligible_total'=>$eligible,'marked'=>$marked,'unmarked'=>$unmarked,
            'unknown_students'=>$eligible === null ? null : max(0,$eligible-$known),
            'turnout'=>$turnout,'attendance_rate'=>$eligible ? round(100*$turnout/$eligible,1) : null,
            'punctuality_rate'=>$turnout ? round(100*$counts['present']/$turnout,1) : null,
            'is_complete'=>$complete, 'completion_status'=>$complete ? 'Complete' : 'Incomplete'];
    }

    public function studentAttendanceTotals(int $student_id, bool $is_daily): array {
        $inst_id = $this->institution_id;
        $sessionId = $this->session_id;
        // 1. Stats Query
        if ($is_daily) {
            $attendance_query = "SELECT 
                COUNT(*) as total_days,
                SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present,
                SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent,
                SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late,
                0 as excused
                FROM global_attendance 
                WHERE student_id = ? AND institution_id = ? AND session_id = ?";
        } else {
            $attendance_query = "SELECT 
                COUNT(*) as total_days,
                SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present,
                SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent,
                SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late,
                SUM(CASE WHEN status = 'excused' THEN 1 ELSE 0 END) as excused
                FROM attendance 
                WHERE student_id = ? AND institution_id = ? AND session_id = ?";
        }

        $stats = ['total_days' => 0, 'present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0];
        if ($sessionId > 0 && ($stmt = $this->conn->prepare($attendance_query))) {
            $stmt->bind_param("iii", $student_id, $inst_id, $sessionId);
            $stmt->execute();
            $res = $stmt->get_result()->fetch_assoc();
            if ($res) $stats = array_map('intval', $res);
            $stmt->close();
        }

        $total_days = (int)($stats['total_days'] ?? 0);
        $present_count = (int)($stats['present'] ?? 0);
        $late_count = (int)($stats['late'] ?? 0);
        $turnout_count = $present_count + $late_count;
        $percentage = $total_days > 0 ? round(($turnout_count / $total_days) * 100, 1) : 0.0;

        return ['stats' => $stats, 'percentage' => $percentage];
    }

    /**
     * Fetch complete student attendance stats and paginated history (Daily scan or Subject-wise)
     */
    public function getStudentAttendanceSummary(int $student_id, string $type = 'daily', int $page = 1, int $limit = 50): array {
        $is_daily = ($type === 'daily');
        $offset = max(0, ($page - 1) * $limit);
        $inst_id = $this->institution_id;
        $sessionId = $this->session_id;
        if ($sessionId <= 0) {
            return [
                'is_daily' => $is_daily,
                'stats' => ['total_days' => 0, 'present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0],
                'percentage' => 0.0,
                'history' => [],
                'page' => 1,
                'total_rows' => 0,
                'total_pages' => 1,
                'type' => $type,
            ];
        }

        $totals = $this->studentAttendanceTotals($student_id, $is_daily);
        $stats = $totals['stats'];
        $percentage = $totals['percentage'];

        // 2. History Query
        $history = [];
        if ($is_daily) {
            $hist_q = "SELECT a.att_date as date, a.status, a.checkin_time, a.checkout_time, a.checkout_is_administrative, 'Daily Record' as subject_name
                       FROM global_attendance a 
                       WHERE a.student_id = ? AND a.institution_id = ? AND a.session_id = ?
                       ORDER BY a.att_date DESC LIMIT ? OFFSET ?";
        } else {
            $hist_q = "SELECT a.date, a.status, s.subject_name 
                       FROM attendance a 
                       LEFT JOIN subjects s ON a.subject_id = s.id AND s.institution_id = a.institution_id
                       WHERE a.student_id = ? AND a.institution_id = ? AND a.session_id = ?
                       ORDER BY a.date DESC LIMIT ? OFFSET ?";
        }

        if ($stmt = $this->conn->prepare($hist_q)) {
            $stmt->bind_param("iiiii", $student_id, $inst_id, $sessionId, $limit, $offset);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $history[] = $row;
            }
            $stmt->close();
        }

        $total_rows = $stats['total_days'];
        $total_pages = max(1, (int)ceil($total_rows / $limit));

        return [
            'is_daily'    => $is_daily,
            'stats'       => $stats,
            'percentage'  => $percentage,
            'history'     => $history,
            'page'        => $page,
            'total_rows'  => $total_rows,
            'total_pages' => $total_pages,
            'type'        => $type
        ];
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  STEP 27: ATTENDANCE AJAX DOMAIN METHODS
    // ══════════════════════════════════════════════════════════════════════════

    /**
     * Create QR Attendance Session
     */
    public function createQrSession(string $className, string $section, int $subjectId, int $technologyId, string $host, string $phpSelfDir, bool $allowTimetableOverride = false, string $overrideReason = '', string $requestedShift = '', string $lecture = ''): array {
        if (!in_array($requestedShift, array_merge([''], AcademicShiftService::names($this->conn, $this->institution_id, true)), true)) {
            throw new DomainException('Select a valid shift.');
        }
        $subject = $this->getSubjectScope($subjectId);
        if (!$subject) {
            throw new Exception('Selected subject is unavailable or unauthorized.');
        }
        $scope = $this->resolveRequestedSubjectScope($subject, $className, $section, $technologyId);
        $className = $scope['class_name'];
        $section = $scope['section'];
        $technologyId = $scope['technology_id'];

        $dayName = date('l');
        $now = date('H:i:s');
        $slotStmt = $this->conn->prepare(
            "SELECT start_time, end_time, schedule_shift
             FROM timetables
             WHERE institution_id = ? AND session_id = ? AND subject_id = ? AND is_break = 0
               AND class_name = ? AND (? = '' OR section = ?)
               AND (? <= 0 OR technology_id = ?)
               AND day_of_week = ? AND start_time <= ? AND end_time > ?
               AND (? = '' OR schedule_shift = '' OR schedule_shift = ?)
             ORDER BY start_time DESC LIMIT 2"
        );
        if (!$slotStmt) throw new RuntimeException('Unable to validate the timetable.');
        $slotStmt->bind_param('iiisssiisssss', $this->institution_id, $this->session_id, $subjectId, $className, $section, $section, $technologyId, $technologyId, $dayName, $now, $now, $requestedShift, $requestedShift);
        $slotStmt->execute();
        $matches = $slotStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        if (count($matches) > 1) throw new DomainException('Multiple periods match this QR session. Choose a specific shift and section.');
        $slot = $matches[0] ?? null;
        $slotStmt->close();

        $overrideReason = trim($overrideReason);
        if (!$slot && !$allowTimetableOverride) {
            throw new DomainException('QR attendance can start only during the configured timetable period. Ask an authorized manager to use a timetable override.');
        }
        if (!$slot && mb_strlen($overrideReason) < 5) {
            throw new DomainException('Enter a clear reason for the timetable override.');
        }

        self::lectureTime($lecture);
        if ($slot && $lecture !== '' && $lecture !== substr($slot['start_time'], 0, 5)) {
            throw new DomainException('The lecture time does not match the current timetable.');
        }
        if ($slot) $lecture = substr($slot['start_time'], 0, 5);
        $shift = $requestedShift !== '' ? $requestedShift : ($slot['schedule_shift'] ?? '');
        $scope['schedule_shift'] = $shift;
        $eligibleCount = $this->countActiveCohort($scope);
        $timetableStart = $slot['start_time'] ?? null;
        $timetableEnd = $slot['end_time'] ?? null;
        $isOverride = $slot ? 0 : 1;

        $token = bin2hex(random_bytes(16));
        $expiresTimestamp = min(time() + 1800, strtotime('tomorrow'));
        if ($timetableEnd !== null) {
            $expiresTimestamp = min($expiresTimestamp, strtotime(date('Y-m-d') . ' ' . $timetableEnd));
        }
        $expires_at = date('Y-m-d H:i:s', $expiresTimestamp);

        $this->conn->begin_transaction();
        try {
            $expire = $this->conn->prepare("UPDATE attendance_sessions SET expires_at = DATE_SUB(NOW(), INTERVAL 1 SECOND) WHERE institution_id = ? AND session_id = ? AND created_by = ? AND expires_at > NOW()");
            if (!$expire) throw new Exception('Unable to expire the previous QR session.');
            $expire->bind_param('iii', $this->institution_id, $this->session_id, $this->user_id);
            if (!$expire->execute()) throw new Exception('Unable to expire the previous QR session.');
            $expire->close();

            $stmt = $this->conn->prepare("INSERT INTO attendance_sessions (institution_id, session_id, class_name, section, subject_id, technology_id, eligible_count, timetable_start, timetable_end, timetable_override, token, expires_at, created_by, schedule_shift, lecture_start) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            if (!$stmt) {
                error_log('QR attendance session create prepare failed: ' . $this->conn->error);
                throw new Exception('QR attendance session could not be created.');
            }
            $stmt->bind_param("iissiiissississ", $this->institution_id, $this->session_id, $className, $section, $subjectId, $technologyId, $eligibleCount, $timetableStart, $timetableEnd, $isOverride, $token, $expires_at, $this->user_id, $shift, $lecture);
            if (!$stmt->execute()) throw new Exception('Unable to create the QR session.');
            $stmt->close();
            $actorEmail = $this->resolveActorEmail();
            $auditDetail = $isOverride
                ? "Created QR attendance session for subject #{$subjectId} with timetable override. Reason: {$overrideReason}"
                : "Created a QR attendance session for subject #{$subjectId} during {$timetableStart}-{$timetableEnd}.";
            if ($actorEmail === '' || !logAdminAction($this->conn, $this->institution_id, $actorEmail, 'ATTENDANCE_QR_SESSION_CREATE', $auditDetail)) {
                throw new RuntimeException('QR session audit could not be recorded.');
            }
            $this->conn->commit();
            $protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? "https" : "http";
            $qr_url = "$protocol://" . $host . $phpSelfDir . "/mark_attendance_qr.php?token=" . $token;

            return [
                'success'    => true,
                'token'      => $token,
                'qr_url'     => $qr_url,
                'expires_at' => $expires_at, 'expires_epoch' => $expiresTimestamp,
                'schedule_shift' => $shift, 'lecture_start' => $lecture
            ];
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    /**
     * Get Active QR Attendance Session
     */
    public function getActiveQrSession(string $host, string $phpSelfDir): ?array {
        $stmt = $this->conn->prepare("SELECT token, expires_at, class_name, section, subject_id, technology_id, schedule_shift, lecture_start
                                      FROM attendance_sessions 
                                      WHERE institution_id = ? AND session_id = ? AND created_by = ? AND expires_at > NOW() 
                                      ORDER BY created_at DESC LIMIT 1");
        if (!$stmt) return null;

        $stmt->bind_param("iii", $this->institution_id, $this->session_id, $this->user_id);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($res && $this->isTechnologyAllowed((int)$res['technology_id'])) {
            $protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? "https" : "http";
            $qr_url = "$protocol://" . $host . $phpSelfDir . "/mark_attendance_qr.php?token=" . $res['token'];

            return [
                'success'       => true,
                'token'         => $res['token'],
                'schedule_shift' => $res['schedule_shift'], 'lecture_start' => $res['lecture_start'],
                'qr_url'        => $qr_url,
                'expires_at'    => $res['expires_at'], 'expires_epoch' => strtotime($res['expires_at']),
                'class_name'    => $res['class_name'],
                'section'       => $res['section'],
                'subject_id'    => (int)$res['subject_id'],
                'technology_id' => (int)$res['technology_id']
            ];
        }

        return null;
    }

    /**
     * Stop Active QR Attendance Session
     */
    public function stopQrSession(): bool {
        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("UPDATE attendance_sessions SET expires_at = DATE_SUB(NOW(), INTERVAL 5 SECOND) WHERE created_by = ? AND institution_id = ? AND session_id = ? AND expires_at > NOW()");
            if (!$stmt) {
                error_log('QR attendance session stop prepare failed: ' . $this->conn->error);
                throw new Exception('QR attendance session could not be stopped.');
            }
            $stmt->bind_param("iii", $this->user_id, $this->institution_id, $this->session_id);
            if (!$stmt->execute()) throw new RuntimeException('Unable to stop the QR session.');
            $changed = $stmt->affected_rows;
            $stmt->close();
            if ($changed > 0) {
                $actorEmail = $this->resolveActorEmail();
                if ($actorEmail === '' || !logAdminAction($this->conn, $this->institution_id, $actorEmail, 'ATTENDANCE_QR_SESSION_STOP', 'Stopped the active QR attendance session.')) {
                    throw new RuntimeException('QR session audit could not be recorded.');
                }
            }
            $this->conn->commit();
            return true;
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    /**
     * Search Students with Attendance Status for a Date & Subject
     */
    public function searchStudents(string $queryStr, string $className, string $filterSection, int $techId, string $searchDate, int $subjectId, string $shift = '', string $lecture = ''): array {
        $resolved = $this->rosterScope($subjectId, $className, $filterSection, $techId);
        if (!$resolved) return ['success' => false, 'students' => [], 'message' => 'Check the subject filters.'];
        [$className, $filterSection, $techId] = $resolved;
        if ($filterSection === 'All Sections') $filterSection = '';

        if (empty($queryStr) && empty($className)) {
            return ['success' => false, 'message' => 'Please select a class or enter a search term.', 'students' => []];
        }

        $searchTerm = "%$queryStr%";
        $sql = "SELECT s.id, s.name,
                       COALESCE(sa.roll_number, s.roll_no) AS roll_no,
                       COALESCE(sa.class_name, s.class_name) AS class_name,
                       COALESCE(sa.section, s.section) AS section,
                       a.status AS current_status
                FROM students s
                LEFT JOIN student_admissions sa ON sa.id = (
                    SELECT sa2.id FROM student_admissions sa2
                    WHERE sa2.student_id = s.id AND sa2.institution_id = s.institution_id AND sa2.status = 'active'
                    ORDER BY sa2.id DESC LIMIT 1
                )
                LEFT JOIN attendance a ON a.student_id = s.id AND a.date = ? AND a.subject_id = ? AND a.lecture_start = ?
                    AND a.institution_id = s.institution_id AND (? <= 0 OR a.session_id = ?)
                WHERE s.institution_id = ?
                  AND (sa.id IS NOT NULL OR (
                      s.status = 'active' AND NOT EXISTS (
                          SELECT 1 FROM student_admissions sa_check
                          WHERE sa_check.student_id = s.id AND sa_check.institution_id = s.institution_id
                      )
                  ))
                  AND (? <= 0 OR COALESCE(sa.academic_session_id, s.session_id) = ?)";

        $params = [$searchDate, $subjectId, $lecture, $this->session_id, $this->session_id, $this->institution_id, $this->session_id, $this->session_id];
        $types = "sisiiiii";

        if (!empty($queryStr)) {
            $strippedQuery = ltrim($queryStr, '0');
            if ($strippedQuery === '') $strippedQuery = '0';

            $sql .= " AND (s.name LIKE ? OR COALESCE(sa.roll_number, s.roll_no) LIKE ? OR COALESCE(sa.roll_number, s.roll_no) = ?)";
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $strippedQuery;
            $types .= "sss";
        }

        if (!empty($className)) {
            $sql .= " AND COALESCE(sa.class_name, s.class_name) = ?";
            $params[] = $className;
            $types .= "s";
        }

        if (!empty($filterSection)) {
            $sql .= " AND COALESCE(sa.section, s.section) = ?";
            $params[] = $filterSection;
            $types .= "s";
        }

        if ($techId > 0) {
            $sql .= " AND COALESCE(sa.technology_id, s.technology_id) = ?";
            $params[] = $techId;
            $types .= "i";
        }
        $sql .= $this->technologyScope('COALESCE(sa.technology_id, s.technology_id)', $params, $types);

        if ($shift !== '') {
            $sql .= " AND COALESCE(sa.shift,s.shift) = ?";
            $params[] = $shift;
            $types .= 's';
        }
        $sql .= " ORDER BY COALESCE(sa.class_name, s.class_name), COALESCE(sa.roll_number, s.roll_no), s.name ASC LIMIT 1000";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            error_log('Attendance student search prepare failed: ' . $this->conn->error);
            return ['success' => false, 'message' => 'Student search is temporarily unavailable.', 'students' => []];
        }

        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();

        $results = [];
        while ($row = $res->fetch_assoc()) {
            $results[] = $row;
        }
        $stmt->close();

        return ['success' => true, 'students' => $results];
    }

    /**
     * Mark Individual Student Attendance
     */
    public function markIndividual(int $studentId, string $status, string $remarks, string $date, int $subjectId, array $scope = []): array {
        if ($studentId <= 0 || $subjectId <= 0) {
            return ['success' => false, 'message' => 'A valid student and subject are required.'];
        }

        $scope['quick'] = true;
        $result = $this->markAttendanceBatch(
            $date,
            $subjectId,
            [$studentId => $status],
            [$studentId => $remarks], $scope
        );

        if (!empty($result['success'])) {
            $allowedStatuses = ['present', 'absent', 'late', 'excused'];
            $result['new_status'] = in_array($status, $allowedStatuses, true) ? $status : 'present';
        }

        return $result;
    }

    /**
     * Get Timetable Filtered or Class Subjects
     */
    public function getTimetableSubjects(string $className, string $section, string $dayOfWeek, int $techId): array {
        return $this->getSubjectsForClass($className, $section, $techId, $dayOfWeek);
    }

    /**
     * Get Live QR Session Check-in Log & Statistics
     */
    public function getQrSessionStats(string $token): array {
        $stmt = $this->conn->prepare("SELECT class_name, section, subject_id, technology_id, eligible_count, schedule_shift, lecture_start
                                      FROM attendance_sessions
                                      WHERE token = ? AND institution_id = ? AND session_id = ? AND expires_at > NOW()
                                      LIMIT 1");
        if (!$stmt) {
            error_log('QR attendance session lookup failed: ' . $this->conn->error);
            return ['success' => false, 'message' => 'Attendance statistics are temporarily unavailable.'];
        }
        $stmt->bind_param("sii", $token, $this->institution_id, $this->session_id);
        $stmt->execute();
        $sess = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$sess || !$this->isTechnologyAllowed((int)$sess['technology_id'])) {
            return ['success' => false, 'message' => 'Invalid or Expired Session'];
        }

        $date = date('Y-m-d');
        $subjectId = (int)$sess['subject_id'];
        $className = trim((string)$sess['class_name']);
        $section = trim((string)($sess['section'] ?? ''));
        $technologyId = (int)($sess['technology_id'] ?? 0);

        $shift = $sess['schedule_shift'];
        $shiftFilter = " AND a.lecture_start = ? AND (? = '' OR COALESCE((
            SELECT sa.shift FROM student_admissions sa
            WHERE sa.institution_id = a.institution_id AND sa.student_id = a.student_id
              AND sa.academic_session_id = a.session_id AND sa.status = 'active'
            ORDER BY sa.id DESC LIMIT 1
        ), s.shift) = ?)";

        $q = "SELECT s.name, s.roll_no, a.status, TIME_FORMAT(a.check_in_time, '%h:%i %p') AS check_in_time
              FROM attendance a
              JOIN students s ON s.id = a.student_id AND s.institution_id = a.institution_id
              WHERE a.date = ?
                AND a.subject_id = ?
                AND a.class_name = ?
                AND (? = '' OR a.section = ?)
                AND a.status IN ('present', 'late')
                AND a.institution_id = ?
                AND a.session_id = ? $shiftFilter
              ORDER BY a.check_in_time DESC LIMIT 50";
        $stmt2 = $this->conn->prepare($q);
        if ($stmt2) {
            $stmt2->bind_param('sisssiisss', $date, $subjectId, $className, $section, $section, $this->institution_id, $this->session_id, $sess['lecture_start'], $shift, $shift);
        }

        if (!$stmt2) {
            error_log('QR attendance live list prepare failed: ' . $this->conn->error);
            return ['success' => false, 'message' => 'Attendance statistics are temporarily unavailable.'];
        }

        $stmt2->execute();
        $res = $stmt2->get_result();

        $students = [];
        while ($row = $res->fetch_assoc()) {
            $students[] = $row;
        }
        $stmt2->close();

        $stats_q = "SELECT
            COUNT(a.late_requested_at) AS pending,
            SUM(CASE WHEN a.status = 'present' THEN 1 ELSE 0 END) as present,
            SUM(CASE WHEN a.status = 'absent' THEN 1 ELSE 0 END) as absent,
            SUM(CASE WHEN a.status = 'late' THEN 1 ELSE 0 END) as late,
            SUM(CASE WHEN a.status = 'excused' THEN 1 ELSE 0 END) as excused
            FROM attendance a JOIN students s ON s.id = a.student_id AND s.institution_id = a.institution_id
            WHERE a.date = ? AND a.subject_id = ? AND a.institution_id = ? AND a.session_id = ?
              AND a.class_name = ? AND (? = '' OR a.section = ?) $shiftFilter";
        $st_stmt = $this->conn->prepare($stats_q);
        $st_stmt->bind_param('siiissssss', $date, $subjectId, $this->institution_id, $this->session_id, $className, $section, $section, $sess['lecture_start'], $shift, $shift);
        $st_stmt->execute();
        $overall_stats = $st_stmt->get_result()->fetch_assoc() ?: ['present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0];
        $st_stmt->close();
        foreach (['present', 'absent', 'late', 'excused'] as $key) {
            $overall_stats[$key] = (int)($overall_stats[$key] ?? 0);
        }
        $overall_stats['total'] = $sess['eligible_count'] !== null
            ? (int)$sess['eligible_count']
            : $this->countActiveCohort([
                'class_name' => $className,
                'section' => $section,
                'technology_id' => $technologyId,
            ]);
        $overall_stats['remaining'] = max(0, $overall_stats['total'] - array_sum([
            $overall_stats['present'],
            $overall_stats['absent'],
            $overall_stats['late'],
            $overall_stats['excused'],
        ]));

        return [
            'success'  => true,
            'count'    => $overall_stats['present'] + $overall_stats['late'],
            'students' => $students,
            'stats'    => $overall_stats
        ];
    }

    /**
     * Get Attendance Details for a Specific Date, Class, Section
     */
    public function getAttendanceDetails(string $date, string $className, string $section, int $techId): array {
        if ($techId > 0 && !$this->isTechnologyAllowed($techId)) return [];
        $query = "SELECT s.name, s.roll_no, s.technology_id, a.status, TIME_FORMAT(a.check_in_time, '%h:%i %p') as check_in_time,
                         COALESCE(sub.subject_name, 'General Attendance') as subject_name
                  FROM attendance a
                  JOIN students s ON a.student_id = s.id AND s.institution_id = a.institution_id
                  LEFT JOIN subjects sub ON a.subject_id = sub.id AND sub.institution_id = a.institution_id
                  WHERE a.date = ? 
                    AND a.class_name = ? 
                    AND a.institution_id = ?";

        $params = [$date, $className, $this->institution_id];
        $types = 'ssi';

        if (!empty($section) && strtolower($section) !== 'all') {
            $query .= " AND (a.section = ? OR s.section = ?)";
            $params[] = $section;
            $params[] = $section;
            $types .= 'ss';
        }

        if ($techId > 0) {
            $query .= " AND s.technology_id = ?";
            $params[] = $techId;
            $types .= 'i';
        }
        $query .= $this->technologyScope('s.technology_id', $params, $types);

        if ($this->session_id > 0) {
            $query .= " AND (a.session_id = ? OR a.session_id IS NULL OR a.session_id = 0)";
            $params[] = $this->session_id;
            $types .= 'i';
        }

        $query .= " ORDER BY s.name ASC, a.check_in_time ASC";

        $stmt = $this->conn->prepare($query);
        if (!$stmt) return [];

        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();

        $students = [];
        while ($row = $res->fetch_assoc()) {
            $students[] = $row;
        }
        $stmt->close();

        return $students;
    }

    /**
     * Mark Remaining Unmarked Students as Absent
     */
    public function activeQrRoster(string $token): array {
        $stmt = $this->conn->prepare("SELECT class_name, section, subject_id, technology_id, schedule_shift, lecture_start
            FROM attendance_sessions WHERE institution_id=? AND session_id=? AND created_by=?
            AND token=? AND expires_at > NOW()");
        $stmt->execute([$this->institution_id, $this->session_id, $this->user_id, $token]);
        $scope = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$scope || !$this->isTechnologyAllowed((int)$scope['technology_id'])) {
            throw new DomainException('This QR session is no longer active.');
        }
        return $scope;
    }

    public function markRemainingAbsent(string $date, int $subjectId, string $className, string $section, int $techId, string $mode = 'Manual Mode', string $shift = '', string $lecture = ''): int {
        $subject = $this->getSubjectScope($subjectId);
        if (!$subject) {
            throw new Exception('Selected subject is unavailable or unauthorized.');
        }

        $scope = $this->resolveRequestedSubjectScope($subject, $className, $section, $techId) + ['schedule_shift' => $shift, 'lecture_start' => $lecture];
        $studentIds = $this->getActiveCohortStudentIds($scope, $date, $subjectId);
        if (!$studentIds) {
            return 0;
        }

        $attendance = array_fill_keys($studentIds, 'absent');
        $remarks = array_fill_keys($studentIds, $mode);
        $result = $this->markAttendanceBatch($date, $subjectId, $attendance, $remarks, $scope, true);
        if (empty($result['success'])) {
            throw new Exception((string)($result['message'] ?? 'Bulk marking failed.'));
        }

        return (int)($result['marked'] ?? 0);
    }

    /**
     * Get Unmarked Student Count
     */
    public function getUnmarkedCount(string $date, int $subjectId, string $className, string $section, int $techId, string $shift = '', string $lecture = ''): int {
        if ($className === '') return 0;
        $subject = $this->getSubjectScope($subjectId);
        if (!$subject) return 0;
        try {
            $scope = $this->resolveRequestedSubjectScope($subject, $className, $section, $techId) + ['schedule_shift' => $shift, 'lecture_start' => $lecture];
            return count($this->getActiveCohortStudentIds($scope, $date, $subjectId));
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * Validate Multi-Roll Numbers
     */
    public function validateMultiRolls(array $rolls, string $className, string $section, int $subjectId = 0, array $scope = []): array {
        if ($subjectId > 0) {
            $roster = $this->getStudentsForAttendance(date('Y-m-d'), $subjectId, $className, $section,
                (int)($scope['technology_id'] ?? 0), $scope['schedule_shift'] ?? '', $scope['lecture_start'] ?? '');
            $byRoll = [];
            foreach ($roster as $student) {
                $byRoll[strtoupper(ltrim((string)$student['roll_no'], '0'))][] = $student;
            }
            $results = [];
            foreach ($rolls as $roll) {
                $matches = $byRoll[strtoupper(ltrim(trim((string)$roll), '0'))] ?? [];
                $results[] = count($matches) === 1
                    ? ['found' => true] + array_intersect_key($matches[0], array_flip(['id','name','roll_no','section','class_name']))
                    : ['found' => false, 'roll_no' => $roll];
            }
            return $results;
        }
        if (empty($rolls)) return [];

        $results = [];
        foreach ($rolls as $roll) {
            $strippedRoll = ltrim($roll, '0');
            if ($strippedRoll === '') $strippedRoll = '0';

            $q = "SELECT id, name, roll_no, section, class_name FROM students 
                  WHERE institution_id = ? AND (roll_no = ? OR roll_no = ?) AND status = 'active'";
            $params = [$this->institution_id, $roll, $strippedRoll];
            $types = "iss";

            if (!empty($className)) {
                $q .= " AND class_name = ?";
                $params[] = $className;
                $types .= "s";
            }
            if (!empty($section)) {
                $q .= " AND section = ?";
                $params[] = $section;
                $types .= "s";
            }
            if ($this->session_id != -1) {
                $q .= " AND session_id = ?";
                $params[] = $this->session_id;
                $types .= "i";
            }
            $q .= $this->technologyScope('technology_id', $params, $types);

            $stmt = $this->conn->prepare($q);
            if ($stmt) {
                $stmt->bind_param($types, ...$params);
                $stmt->execute();
                $sres = $stmt->get_result();

                if ($sres->num_rows > 0) {
                    while ($sdata = $sres->fetch_assoc()) {
                        $results[] = array_merge($sdata, ['found' => true]);
                    }
                } else {
                    $results[] = [
                        'found'   => false,
                        'roll_no' => $roll
                    ];
                }
                $stmt->close();
            }
        }

        return $results;
    }

    /**
     * Mark Multi-Roll Attendance within Database Transaction
     */
    public function markMultiRoll(array $rolls, array $studentIds, string $date, int $subjectId, string $className, string $section, string $status, array $scope = []): array {
        $subject = $this->getSubjectScope($subjectId);
        if (!$subject) {
            return ['success' => false, 'message' => 'Selected subject is unavailable or unauthorized.', 'count' => 0];
        }
        try {
            $this->resolveRequestedSubjectScope($subject, $className, $section, 0);
        } catch (Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage(), 'count' => 0];
        }

        $candidateIds = [];
        $failedEntries = [];
        if ($studentIds) {
            if (count($studentIds) > 50) {
                return ['success' => false, 'message' => 'Maximum 50 students allowed per batch.', 'count' => 0];
            }
            foreach ($studentIds as $studentId) {
                $studentId = (int)$studentId;
                if ($studentId > 0) {
                    $candidateIds[(string)$studentId] = $studentId;
                } else {
                    $failedEntries[] = (string)$studentId;
                }
            }
        } else {
            if (count($rolls) > 50) {
                return ['success' => false, 'message' => 'Maximum 50 roll numbers allowed per batch.', 'count' => 0];
            }
            foreach ($this->validateMultiRolls($rolls, $className, $section, $subjectId, $scope) as $item) {
                if ($item['found']) $candidateIds[$item['id']] = (int)$item['id'];
                else $failedEntries[] = $item['roll_no'];
            }
        }

        if ($failedEntries) {
            return [
                'success' => false,
                'message' => 'Nothing was saved. ' . count($failedEntries) . ' roll(s) are invalid, missing, or ambiguous.',
                'count' => 0,
                'failed' => array_values($failedEntries),
            ];
        }

        $attendanceData = [];
        $remarks = [];
        foreach ($candidateIds as $studentId) {
            $attendanceData[$studentId] = $status;
            $remarks[$studentId] = 'Multi-Roll Mark';
        }
        $scope['section'] = $section;
        $scope['class_name'] = $className;
        $scope['quick'] = true;
        $scope['class_name'] = $className;
        $scope['section'] = $section;
        $result = $this->markAttendanceBatch($date, $subjectId, $attendanceData, $remarks, $scope);
        return [
            'success' => !empty($result['success']),
            'message' => (string)($result['message'] ?? 'Attendance was not saved.'),
            'count' => (int)($result['marked'] ?? 0),
            'failed' => [],
        ];
    }

    /**
     * Get Timetable Subject Suggestion (Running Now / Next / Previous)
     */
    public function getTimetableSuggestion(string $className, string $section, string $currentDay, string $currentTime, int $technologyId = 0, string $shift = ''): array {
        $valid_days = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];
        if (empty($className) || !in_array($currentDay, $valid_days, true) || empty($currentTime)
            || $this->session_id <= 0 || $technologyId <= 0 || !$this->isTechnologyAllowed($technologyId)) {
            return ['success' => false, 'message' => 'Invalid parameters.'];
        }

        // 1. Running Now
        $sql1 = "SELECT t.subject_id, COALESCE(s.subject_name, t.break_label, 'Unknown Subject') as subject_name,
                        t.start_time, t.end_time
                 FROM timetables t
                 LEFT JOIN subjects s ON t.subject_id = s.id AND s.institution_id = t.institution_id
                 WHERE t.institution_id = ?
                   AND t.session_id      = ?
                   AND t.technology_id   = ?
                   AND t.class_name     = ?
                   AND COALESCE(t.section, '') = ?
                   AND t.day_of_week    = ?
                   AND t.is_break       = 0
                   AND t.start_time <= ?
                   AND t.end_time > ?";

        $params1 = [$this->institution_id, $this->session_id, $technologyId, $className, $section, $currentDay, $currentTime, $currentTime];
        $types1  = "iiisssss";

        $sql1 .= " AND (? = '' OR t.schedule_shift = '' OR t.schedule_shift = ?) ORDER BY t.start_time ASC LIMIT 2";
        $params1[] = $shift;
        $params1[] = $shift;
        $types1 .= 'ss';
        $stmt = $this->conn->prepare($sql1);
        $stmt->bind_param($types1, ...$params1);
        $stmt->execute();
        $matches = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $row = count($matches) === 1 ? $matches[0] : null;
        $stmt->close();

        if ($row) {
            return [
                'success'      => true,
                'found'        => true,
                'state'        => 'now',
                'subject_id'   => (int)$row['subject_id'],
                'subject_name' => $row['subject_name'],
                'start_time'   => $row['start_time'],
                'end_time'     => $row['end_time'],
            ];
        }

        // 2. Next Upcoming Today
        $sql2 = "SELECT t.subject_id, COALESCE(s.subject_name, t.break_label, 'Unknown Subject') as subject_name, t.start_time, t.end_time
                 FROM timetables t
                 LEFT JOIN subjects s ON t.subject_id = s.id AND s.institution_id = t.institution_id
                 WHERE t.institution_id = ?
                   AND t.session_id      = ?
                   AND t.technology_id   = ?
                   AND t.class_name     = ?
                   AND COALESCE(t.section, '') = ?
                   AND t.day_of_week    = ?
                   AND t.is_break       = 0
                   AND t.start_time > ?";

        $params2 = [$this->institution_id, $this->session_id, $technologyId, $className, $section, $currentDay, $currentTime];
        $types2  = "iiissss";

        $sql2 .= " ORDER BY t.start_time ASC LIMIT 1";
        $stmt2 = $this->conn->prepare($sql2);
        $stmt2->bind_param($types2, ...$params2);
        $stmt2->execute();
        $row = $stmt2->get_result()->fetch_assoc();
        $stmt2->close();

        if ($row) {
            return [
                'success'      => true,
                'found'        => true,
                'upcoming'     => true,
                'state'        => 'next',
                'subject_id'   => (int)$row['subject_id'],
                'subject_name' => $row['subject_name'],
                'start_time'   => $row['start_time'],
                'end_time'     => $row['end_time'],
            ];
        }

        // 3. Recently Finished Today
        $sql3 = "SELECT t.subject_id, COALESCE(s.subject_name, t.break_label, 'Unknown Subject') as subject_name, t.start_time, t.end_time
                 FROM timetables t
                 LEFT JOIN subjects s ON t.subject_id = s.id AND s.institution_id = t.institution_id
                 WHERE t.institution_id = ?
                   AND t.session_id      = ?
                   AND t.technology_id   = ?
                   AND t.class_name     = ?
                   AND COALESCE(t.section, '') = ?
                   AND t.day_of_week    = ?
                   AND t.is_break       = 0
                   AND t.end_time <= ?";

        $params3 = [$this->institution_id, $this->session_id, $technologyId, $className, $section, $currentDay, $currentTime];
        $types3  = "iiissss";

        $sql3 .= " ORDER BY t.end_time DESC LIMIT 1";
        $stmt3 = $this->conn->prepare($sql3);
        $stmt3->bind_param($types3, ...$params3);
        $stmt3->execute();
        $row = $stmt3->get_result()->fetch_assoc();
        $stmt3->close();

        if ($row) {
            return [
                'success'      => true,
                'found'        => true,
                'state'        => 'prev',
                'subject_id'   => (int)$row['subject_id'],
                'subject_name' => $row['subject_name'],
                'start_time'   => $row['start_time'],
                'end_time'     => $row['end_time'],
            ];
        }

        return ['success' => true, 'found' => false];
    }

    /**
     * Fetch filtered attendance export data including optional student header info
     */
    public function getAttendanceExportData(array $filters): array {
        $startDate = !empty($filters['start_date']) ? $filters['start_date'] : '2000-01-01';
        $endDate   = !empty($filters['end_date']) ? $filters['end_date'] : date('Y-m-d');
        $start = DateTime::createFromFormat('!Y-m-d', $startDate);
        $end = DateTime::createFromFormat('!Y-m-d', $endDate);
        if (!$start || $start->format('Y-m-d') !== $startDate || !$end || $end->format('Y-m-d') !== $endDate || $start > $end) {
            throw new InvalidArgumentException('Select a valid attendance export date range.');
        }
        $subjectId = intval($filters['subject_id'] ?? 0);
        $className = trim($filters['class_name'] ?? '');
        $section   = trim($filters['section'] ?? '');
        $studentId = intval($filters['student_id'] ?? 0);
        $technologyId = intval($filters['technology_id'] ?? $filters['tech_id'] ?? 0);
        $sessionId = $this->session_id;
        if ($sessionId <= 0) throw new DomainException('Select an academic session.');

        $where = "a.institution_id = ? AND a.date BETWEEN ? AND ?";
        $params = [$this->institution_id, $startDate, $endDate];
        $types = "iss";

        if ($sessionId > 0) {
            $where .= " AND a.session_id = ?";
            $params[] = $sessionId;
            $types .= "i";
        }
        if ($subjectId > 0) {
            $where .= " AND a.subject_id = ?";
            $params[] = $subjectId;
            $types .= "i";
        }
        if (!empty($className)) {
            $where .= " AND a.class_name = ?";
            $params[] = $className;
            $types .= "s";
        }
        if (!empty($section)) {
            $where .= " AND a.section = ?";
            $params[] = $section;
            $types .= "s";
        }
        if ($studentId > 0) {
            $where .= " AND a.student_id = ?";
            $params[] = $studentId;
            $types .= "i";
        }
        if ($technologyId > 0) {
            $where .= " AND a.technology_id = ?";
            $params[] = $technologyId;
            $types .= 'i';
        }
        $where .= $this->technologyScope('a.technology_id', $params, $types);

        $search = trim($filters['search'] ?? '');
        if ($search !== '') {
            $where .= " AND LOCATE(?, CONCAT_WS(' ',a.class_name,a.section,t.name,a.date,sub.subject_name,sub.code,a.lecture_start)) > 0";
            $params[] = $search;
            $types .= 's';
        }
        $query = "SELECT
                    COALESCE(t.name,'General') AS tech_name,
                    a.date,
                    a.class_name,
                    a.section,
                    s.name as student_name,
                    s.roll_no,
                    CONCAT_WS(' · ', sub.subject_name, NULLIF(a.lecture_start,'')) AS subject_name,
                    a.status,
                    a.check_in_time,
                    u.name as marked_by_name,
                    a.remarks
                  FROM attendance a
                  JOIN students s ON a.student_id = s.id AND s.institution_id = a.institution_id
                  LEFT JOIN technologies t ON t.id=a.technology_id AND EXISTS
                      (SELECT 1 FROM departments d WHERE d.id=t.dept_id AND d.institution_id=a.institution_id)
                  LEFT JOIN subjects sub ON a.subject_id = sub.id AND sub.institution_id = a.institution_id
                  LEFT JOIN users u ON a.marked_by = u.id AND u.institution_id = a.institution_id
                  WHERE $where
                  ORDER BY a.date DESC, a.class_name ASC, s.roll_no ASC
                  LIMIT 10001";

        $rows = [];
        if ($stmt = $this->conn->prepare($query)) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $rows[] = $row;
            }
            $stmt->close();
        }
        if (count($rows) > 10000) {
            throw new LengthException('Attendance export exceeds 10,000 rows. Narrow the filters and try again.');
        }

        $studentInfo = null;
        if ($studentId > 0) {
            $studentSql = "SELECT name, roll_no FROM students WHERE id = ? AND institution_id = ?";
            if ($sessionId > 0) $studentSql .= " AND session_id = ?";
            $studentParams = [$studentId, $this->institution_id, ...($sessionId > 0 ? [$sessionId] : [])];
            $studentTypes = $sessionId > 0 ? 'iii' : 'ii';
            $studentSql .= $this->technologyScope('technology_id', $studentParams, $studentTypes);
            if ($stStmt = $this->conn->prepare($studentSql)) {
                $stStmt->bind_param($studentTypes, ...$studentParams);
                $stStmt->execute();
                $studentInfo = $stStmt->get_result()->fetch_assoc();
                $stStmt->close();
            }
        }

        return [
            'rows'         => $rows,
            'student_info' => $studentInfo,
            'start_date'   => $startDate,
            'end_date'     => $endDate,
            'student_id'   => $studentId
        ];
    }

    /**
     * Sanitize cell content for CSV formula injection protection
     */
    public static function sanitizeExportCell($value): string {
        $value = str_replace(["\r", "\n", "\t"], ' ', (string)$value);
        if (preg_match('/^[=+\-@]/', $value)) {
            return "'" . $value;
        }
        return $value;
    }

    /**
     * Stream CSV download of raw attendance records with formula injection protection
     */
    public function exportAttendanceCsv(array $rows, string $filename = ''): void {
        if (empty($filename)) {
            $filename = "attendance_raw_" . date('Y-m-d_H-i') . ".csv";
        }

        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="' . $filename . '"');

        $output = fopen('php://output', 'w');
        fputcsv($output, ['Date', 'Class', 'Section', 'Roll No', 'Student Name', 'Subject', 'Status', 'Check-in', 'Marked By', 'Remarks']);

        foreach ($rows as $row) {
            fputcsv($output, [
                self::sanitizeExportCell($row['date']),
                self::sanitizeExportCell($row['class_name']),
                self::sanitizeExportCell($row['section']),
                self::sanitizeExportCell($row['roll_no']),
                self::sanitizeExportCell($row['student_name']),
                self::sanitizeExportCell($row['subject_name'] ?? 'Manual/General'),
                self::sanitizeExportCell(ucfirst($row['status'])),
                self::sanitizeExportCell($row['check_in_time'] ?: '--'),
                self::sanitizeExportCell($row['marked_by_name'] ?: 'System'),
                self::sanitizeExportCell($row['remarks'])
            ]);
        }
        fclose($output);
        exit;
    }

    /**
     * Mark student attendance via QR scan session token
     */
    public static function markQRAttendance(mysqli $conn, string $token, int $student_id, int $user_id, int $institution_id, int $active_session_id): array {
        if (empty($token) || !preg_match('/^[a-f0-9]{32,64}$/', $token)) {
            return ['success' => false, 'error' => "Invalid or missing QR token."];
        }

        require_once(__DIR__ . '/database_rate_limiter.php');
        $rateLimiter = new DatabaseRateLimiter($conn);
        $rateKey = hash('sha256', $institution_id . ':' . $student_id . ':' . $token);
        $limit_check = $rateLimiter->check($rateKey, 'mark_att_qr', 10, 60);

        if (!$limit_check['allowed']) {
            return ['success' => false, 'error' => "Too many scan attempts. Please wait " . $limit_check['reset_in'] . " seconds."];
        }

        require_once(__DIR__ . '/app_context.php');
        $check = checkInstitutionApproval($conn, $institution_id);
        if (!$check['approved']) {
            return ['success' => false, 'error' => $check['message']];
        }

        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("SELECT session_id, class_name, section, subject_id, technology_id, eligible_count, lecture_start,
                                    timetable_start, timetable_end, timetable_override, schedule_shift,
                                    (expires_at > NOW()) as is_valid 
                                    FROM attendance_sessions 
                                    WHERE token = ? AND institution_id = ? AND session_id = ?");
            if (!$stmt) {
                throw new Exception("Unable to validate QR session.");
            }
            $stmt->bind_param("sii", $token, $institution_id, $active_session_id);
            $stmt->execute();
            $session_data = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$session_data) {
                throw new Exception("QR Attendance session not found or invalid.");
            }
            if (!$session_data['is_valid']) {
                throw new Exception("This QR code has EXPIRED. Please scan the live QR code on the screen.");
            }
            $scanTime = date('H:i:s');
            if (empty($session_data['timetable_override']) && $session_data['timetable_start'] !== null && $session_data['timetable_end'] !== null
                && ($scanTime < $session_data['timetable_start'] || $scanTime >= $session_data['timetable_end'])) {
                throw new Exception('This QR attendance period has ended.');
            }

            $lecture = $session_data['lecture_start'];
            $class_name = $session_data['class_name'];
            $section = $session_data['section'];
            $subject_id = $session_data['subject_id'];
            $technologyId = (int)($session_data['technology_id'] ?? 0);
            $today = date('Y-m-d');
            $now = date('H:i:s');

            $stmt = $conn->prepare("SELECT s.id, s.name, s.roll_no, COALESCE(sa.shift, s.shift) AS student_shift,
                        COALESCE(sa.section, s.section, '') AS actual_section,
                        COALESCE(sa.technology_id, s.technology_id, 0) AS actual_tech
                    FROM students s
                    LEFT JOIN student_admissions sa ON sa.id = (
                        SELECT sa2.id FROM student_admissions sa2
                        WHERE sa2.institution_id = s.institution_id AND sa2.student_id = s.id
                        ORDER BY sa2.id DESC LIMIT 1
                    )
                    WHERE s.id = ? AND s.institution_id = ?
                      AND ((sa.id IS NOT NULL AND sa.status = 'active' AND sa.academic_session_id = ?
                            AND sa.class_name = ? AND (? = '' OR sa.section = ?)
                            AND (? <= 0 OR sa.technology_id = ?))
                        OR (sa.id IS NULL AND s.session_id = ? AND s.status = 'active'
                            AND s.class_name = ? AND (? = '' OR s.section = ?)
                            AND (? <= 0 OR s.technology_id = ?)))");
            if (!$stmt) {
                throw new Exception("Database error checking student profile.");
            }
            $stmt->bind_param(
                "iiisssiiisssii",
                $student_id,
                $institution_id,
                $active_session_id,
                $class_name,
                $section,
                $section,
                $technologyId,
                $technologyId,
                $active_session_id,
                $class_name,
                $section,
                $section,
                $technologyId,
                $technologyId
            );
            $stmt->execute();
            $student = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($student && $session_data['schedule_shift'] !== '' && $session_data['schedule_shift'] !== $student['student_shift']) {
                throw new Exception('This period is scheduled for a different shift.');
            }
            if (!$student) {
                throw new Exception("You are not registered in Class: $class_name ($section). Attendance cannot be marked.");
            }

            $stmt = $conn->prepare("SELECT id, status FROM attendance
                                    WHERE student_id = ? AND subject_id = ? AND date = ? AND institution_id = ? AND session_id = ? AND lecture_start = ? FOR UPDATE");
            if (!$stmt) {
                throw new Exception("Database error checking existing attendance.");
            }
            $stmt->bind_param("iisiis", $student_id, $subject_id, $today, $institution_id, $active_session_id, $lecture);
            $stmt->execute();
            $existingMark = $stmt->get_result()->fetch_assoc();
            $already_marked = $existingMark !== null;
            $stmt->close();

            if ($already_marked) {
                if ($existingMark['status'] === 'absent') {
                    $request = $conn->prepare("UPDATE attendance SET late_requested_at = COALESCE(late_requested_at, ?)
                        WHERE institution_id=? AND session_id=? AND id=? AND status='absent'");
                    if (!$request->execute(["$today $now", $institution_id, $active_session_id, $existingMark['id']])) {
                        throw new RuntimeException('Could not request review.');
                    }
                    $conn->commit();
                    return ['success' => false, 'error' => 'Still marked absent. Your late arrival is awaiting teacher approval.'];
                }
                $conn->commit();
                if ($existingMark['status'] === 'excused') {
                    return ['success' => false, 'error' => 'Your attendance is marked ' . $existingMark['status'] . '. Ask your teacher to review it.'];
                }
                return ['success' => true, 'already' => true, 'status' => $existingMark['status'], 'student_name' => $student['name'], 'class_info' => "$class_name - $section", 'subject_id' => (int)$subject_id];
            }

            // A single QR can cover multiple sections. Use the same register key as manual marks.
            $section = $student['actual_section'];
            $technologyId = (int)$student['actual_tech'];
            $eligibleCount = (new self($conn, $institution_id, $active_session_id))->countActiveCohort([
                'class_name' => $class_name, 'section' => $section, 'technology_id' => $technologyId,
            ]);
            $stmt = $conn->prepare("INSERT INTO attendance
                                    (institution_id, session_id, class_name, section, technology_id, eligible_count, student_id, subject_id, date, status, check_in_time, marked_by, lecture_start)
                                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'present', ?, ?, ?)");
            if (!$stmt) {
                throw new Exception("Database error saving attendance.");
            }
            $stmt->bind_param("iissiiiissis", $institution_id, $active_session_id, $class_name, $section, $technologyId, $eligibleCount, $student_id, $subject_id, $today, $now, $user_id, $lecture);
            if (!$stmt->execute()) {
                error_log('Student QR attendance insert failed: ' . $stmt->error);
                $stmt->close();
                throw new Exception('Attendance could not be saved. Please try again.');
            }
            $stmt->close();

            require_once __DIR__ . '/AuditEventService.php';
            $audited = (new AuditEventService($conn))->record([
                'institution_id' => $institution_id,
                'actor_student_id' => $student_id,
                'action_code' => 'STUDENT_ATTENDANCE_QR_MARKED',
                'module' => 'attendance',
                'target_type' => 'attendance',
                'target_id' => $student_id . ':' . $subject_id . ':' . $today,
                'target_label' => $student['name'],
                'summary' => 'Student attendance marked by QR',
                'metadata' => ['subject_id' => (int)$subject_id, 'attendance_date' => $today],
                'idempotency_key' => 'qr-attendance:' . $institution_id . ':' . $student_id . ':' . $subject_id . ':' . $today,
            ]);
            if (!$audited) throw new RuntimeException('QR attendance audit could not be recorded.');

            $conn->commit();
            return ['success' => true, 'already' => false, 'student_name' => $student['name'], 'class_info' => "$class_name - $section", 'subject_id' => (int)$subject_id];
        } catch (Throwable $e) {
            $conn->rollback();
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Mark smart QR attendance via student portal AJAX endpoint
     */
    public static function markSmartQRAttendance(mysqli $conn, int $student_id, int $user_id, int $institution_id, int $active_session_id, string $qr_token): array {
        if (strpos($qr_token, 'token=') !== false) {
            if (preg_match('/token=([a-f0-9]+)/', $qr_token, $matches)) {
                $qr_token = $matches[1];
            }
        }

        if (empty($qr_token)) {
            throw new Exception('Invalid QR Code.');
        }

        $result = self::markQRAttendance($conn, $qr_token, $student_id, $user_id, $institution_id, $active_session_id);
        if (empty($result['success'])) {
            return ['success' => false, 'message' => $result['error'] ?? 'Unable to mark attendance.'];
        }
        return [
            'success' => true,
            'already' => !empty($result['already']),
            'message' => !empty($result['already']) ? 'Already marked ' . $result['status'] . ' for this lecture.' : 'Attendance marked successfully!',
            'subject_id' => $result['subject_id'] ?? null,
        ];
    }

    /**
     * Get all active subjects for an institution
     */
    public function getAllSubjects(): array {
        $subjects = [];
        $params = [$this->institution_id]; $types = 'i';
        $scope = $this->technologyScope('technology_id', $params, $types);
        $stmt = $this->conn->prepare("SELECT id, CONCAT_WS(' · ',subject_name,class_name,NULLIF(section,''),
            (SELECT t.name FROM technologies t JOIN departments d ON d.id=t.dept_id
             WHERE t.id=subjects.technology_id AND d.institution_id=subjects.institution_id),
             IF(is_archived=1,'Archived',NULL)) AS subject_name, code
            FROM subjects WHERE institution_id = ? {$scope} ORDER BY subject_name ASC");
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $subjects[] = $row;
            }
            $stmt->close();
        }
        return $subjects;
    }

    /**
     * Get all active students for records filter
     */
    public function getAllActiveStudents(): array {
        $students = [];
        $sql = "SELECT id, name, roll_no, class_name, section FROM students WHERE institution_id = ? AND status='active'";
        $params = [$this->institution_id];
        $types = "i";
        if ($this->session_id != -1) {
            $sql .= " AND session_id = ?";
            $params[] = $this->session_id;
            $types .= "i";
        }
        $sql .= $this->technologyScope('technology_id', $params, $types);
        $sql .= " ORDER BY name ASC";
        $stmt = $this->conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $students[] = $row;
            }
            $stmt->close();
        }
        return $students;
    }

    /**
     * Synchronize MySQL session time zone with institution timezone
     */
    public function syncTimezone(?string $timezone): void {
        if (!empty($timezone)) {
            @date_default_timezone_set($timezone);
            $now = new DateTime();
            $mins = $now->getOffset() / 60;
            $sgn = ($mins < 0 ? -1 : 1);
            $mins = abs($mins);
            $hrs = floor($mins / 60);
            $mins -= $hrs * 60;
            $offset = sprintf('%+d:%02d', $hrs * $sgn, $mins);
            $stmt = $this->conn->prepare("SET time_zone = ?");
            if ($stmt) {
                $stmt->bind_param("s", $offset);
                $stmt->execute();
                $stmt->close();
            }
        }
    }

    /**
     * Save global attendance settings
     */
    public function saveGlobalAttendanceSettings(array $p, string $userEmail): array {
        $en = isset($p['enable_scanning']) ? 1 : 0;
        $cs = !empty($p['checkin_start']) ? $p['checkin_start'] : null;
        $ce = !empty($p['checkin_end']) ? $p['checkin_end'] : null;
        $ls = !empty($p['late_starts_at']) ? $p['late_starts_at'] : null;
        $os = !empty($p['checkout_start']) ? $p['checkout_start'] : null;
        $oe = !empty($p['checkout_end']) ? $p['checkout_end'] : null;
        $auto = isset($p['auto_send_sms']) ? 1 : 0;
        $am_absent = isset($p['auto_mark_absent']) ? 1 : 0;
        $ap_time = !empty($p['absent_process_time']) ? $p['absent_process_time'] : '18:00:00';
        $days = $p['working_days'] ?? '';
        $wd = is_array($days) ? implode(',', $days) : (is_string($days) ? $days : '');
        $debounce = max(1, min(30, intval($p['scan_debounce_seconds'] ?? 3)));
        $popup_seconds = max(1, min(30, intval($p['scan_result_popup_seconds'] ?? 3)));
        $strip_zeros = isset($p['usb_strip_leading_zeros']) ? 1 : 0;
        $sound_tone = in_array($p['sound_tone'] ?? '', ['crystal_beep', 'pleasant_chime', 'voice_alert', 'muted']) ? $p['sound_tone'] : 'crystal_beep';
        $camera_mode = in_array($p['camera_facing_mode'] ?? '', ['user', 'environment', 'external']) ? $p['camera_facing_mode'] : 'user';
        $scanner_classes = $this->normalizeScannerClasses($p['scanner_class_names'] ?? $p['scanner_class_name'] ?? []);
        if (array_diff($scanner_classes, $this->getClasses())) {
            return ['success' => false, 'message' => 'Select only valid active attendance classes.'];
        }
        $scanner_class = json_encode($scanner_classes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $validDays = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
        $workingDays = array_values(array_unique(array_filter(array_map('trim', explode(',', $wd)))));
        if (!$workingDays || array_diff($workingDays, $validDays)) {
            return ['success' => false, 'message' => 'Select at least one valid attendance working day.'];
        }
        $wd = implode(',', $workingDays);
        $times = ['checkin_start' => &$cs, 'checkin_end' => &$ce, 'late_starts_at' => &$ls, 'checkout_start' => &$os, 'checkout_end' => &$oe, 'absent_process_time' => &$ap_time];
        foreach ($times as $label => &$value) {
            if ($value === null && $label !== 'absent_process_time') continue;
            $value = trim((string)$value);
            if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $value)) {
                return ['success' => false, 'message' => 'Attendance timings must use a valid 24-hour time.'];
            }
            if (strlen($value) === 5) $value .= ':00';
        }
        unset($value);
        $explicitLateWindow = ($p['explicit_late_window'] ?? '') === '1';
        // Older installs stored the final check-in boundary and late threshold in the opposite fields.
        if (!$explicitLateWindow && $ce && $ls && $ls > $ce) {
            [$ce, $ls] = [$ls, $ce];
        }
        if ($en && (!$cs || !$ce || !$ls || !$os || !$oe)) {
            return ['success' => false, 'message' => 'Scanning requires complete check-in, late, and check-out timings.'];
        }
        if (($cs && $ce && $cs >= $ce)
            || ($cs && $ls && $ls < $cs)
            || ($ce && $ls && $ls > $ce)
            || ($explicitLateWindow && $ce && $os && $ce > $os)
            || ($os && $oe && $os >= $oe)) {
            return ['success' => false, 'message' => 'Attendance timings have an invalid time order. Check the check-in, late, and check-out windows.'];
        }

        $this->conn->begin_transaction();
        try {
            $lock = $this->conn->prepare('SELECT id FROM institutions WHERE id = ? FOR UPDATE');
            $lock->bind_param('i', $this->institution_id);
            $lock->execute();
            $lock->close();
            $existing = $this->conn->prepare('SELECT * FROM global_attendance_settings WHERE institution_id = ? FOR UPDATE');
            $existing->bind_param('i', $this->institution_id);
            $existing->execute();
            $previous = $existing->get_result()->fetch_assoc();
            $existing->close();
            if ($previous) $previous['day_schedules'] = $this->getAttendanceDaySchedules();
        } catch (Throwable $error) {
            $this->conn->rollback();
            throw $error;
        }
        $stmt = $this->conn->prepare("INSERT INTO global_attendance_settings (institution_id, enable_scanning, checkin_start, checkin_end, late_starts_at, checkout_start, checkout_end, auto_send_sms, auto_mark_absent, absent_process_time, working_days, scan_debounce_seconds, scan_result_popup_seconds, usb_strip_leading_zeros, sound_tone, camera_facing_mode, scanner_class_name)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE 
            enable_scanning=VALUES(enable_scanning), checkin_start=VALUES(checkin_start), checkin_end=VALUES(checkin_end), late_starts_at=VALUES(late_starts_at), checkout_start=VALUES(checkout_start), checkout_end=VALUES(checkout_end), auto_send_sms=VALUES(auto_send_sms), auto_mark_absent=VALUES(auto_mark_absent), absent_process_time=VALUES(absent_process_time), working_days=VALUES(working_days), scan_debounce_seconds=VALUES(scan_debounce_seconds), scan_result_popup_seconds=VALUES(scan_result_popup_seconds), usb_strip_leading_zeros=VALUES(usb_strip_leading_zeros), sound_tone=VALUES(sound_tone), camera_facing_mode=VALUES(camera_facing_mode), scanner_class_name=VALUES(scanner_class_name)");
        
        if (!$stmt) {
            $this->conn->rollback();
            return ['success' => false, 'message' => 'Database error preparing settings.'];
        }

        $stmt->bind_param("iisssssiissiiisss", $this->institution_id, $en, $cs, $ce, $ls, $os, $oe, $auto, $am_absent, $ap_time, $wd, $debounce, $popup_seconds, $strip_zeros, $sound_tone, $camera_mode, $scanner_class);
        $saved = $stmt->execute();
        $stmt->close();

        $overrideSave = $this->saveAttendanceDayOverrides($p['day_overrides'] ?? [], [
            'checkin_start' => $cs,
            'checkin_end' => $ce,
            'late_starts_at' => $ls,
            'checkout_start' => $os,
            'checkout_end' => $oe,
            'absent_process_time' => $ap_time,
        ], $explicitLateWindow);
        if (!$saved || empty($overrideSave['success'])) {
            $this->conn->rollback();
            return [
                'success' => false,
                'message' => $saved
                    ? ($overrideSave['message'] ?? 'Day-specific attendance timings could not be saved. No changes were applied.')
                    : 'Attendance settings could not be saved. No changes were applied.',
            ];
        }
        $stmtReset = $this->conn->prepare("UPDATE global_attendance_settings SET last_absence_alert_date = NULL WHERE institution_id = ?");
        if (!$stmtReset) {
            $this->conn->rollback();
            return ['success' => false, 'message' => 'Attendance settings could not be saved. No changes were applied.'];
        }
        $stmtReset->bind_param("i", $this->institution_id);
        $resetSaved = $stmtReset->execute();
        $stmtReset->close();
        if (!$resetSaved || !function_exists('logAdminAction') || !logAdminAction($this->conn, $this->institution_id, $userEmail, "ATTENDANCE_SETTINGS_UPDATE", "Updated global attendance settings (Scanning: " . ($en ? 'ON' : 'OFF') . ", Auto-Absent: " . ($am_absent ? 'ON' : 'OFF') . ")")) {
            $this->conn->rollback();
            return ['success' => false, 'message' => 'Attendance settings could not be audited. No changes were applied.'];
        }
        try {
            if ($previous) $this->archiveGateTiming($previous);
            $this->conn->commit();
        } catch (Throwable $error) {
            $this->conn->rollback();
            throw $error;
        }

        return ['success' => true, 'message' => 'Settings saved successfully!'];
    }

    /** Replace enabled weekday overrides atomically with the parent settings update. */
    private function saveAttendanceDayOverrides($submitted, array $defaults, bool $explicitLateWindow): array {
        if (!is_array($submitted)) $submitted = [];
        $validDays = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
        $timeFields = ['checkin_start', 'checkin_end', 'late_starts_at', 'checkout_start', 'checkout_end', 'absent_process_time'];

        $delete = $this->conn->prepare('DELETE FROM attendance_day_schedules WHERE institution_id = ?');
        if (!$delete) {
            return ['success' => false, 'message' => 'Day-specific attendance timings are unavailable. Apply the latest database migrations and try again.'];
        }
        $delete->bind_param('i', $this->institution_id);
        $deleted = $delete->execute();
        $delete->close();
        if (!$deleted) return ['success' => false, 'message' => 'Day-specific attendance timings could not be updated. No changes were applied.'];

        $insert = $this->conn->prepare(
            'INSERT INTO attendance_day_schedules
             (institution_id, weekday, checkin_start, checkin_end, late_starts_at, checkout_start, checkout_end, absent_process_time)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        if (!$insert) return ['success' => false, 'message' => 'Day-specific attendance timings are unavailable. Apply the latest database migrations and try again.'];

        foreach ($validDays as $day) {
            $row = $submitted[$day] ?? [];
            if (empty($row['enabled'])) continue;

            $values = [];
            foreach ($timeFields as $field) {
                $value = trim((string)($row[$field] ?? $defaults[$field] ?? ''));
                if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $value)) {
                    $insert->close();
                    return ['success' => false, 'message' => "{$day} custom timing requires all time fields."];
                }
                $values[$field] = strlen($value) === 5 ? $value . ':00' : $value;
            }
            // Preserve the effective legacy window while persisting the canonical field order.
            if (!$explicitLateWindow && $values['late_starts_at'] > $values['checkin_end']) {
                [$values['checkin_end'], $values['late_starts_at']] = [$values['late_starts_at'], $values['checkin_end']];
            }
            if ($values['checkin_start'] >= $values['checkin_end']
                || $values['late_starts_at'] < $values['checkin_start']
                || $values['late_starts_at'] > $values['checkin_end']
                || ($explicitLateWindow && $values['checkin_end'] > $values['checkout_start'])
                || $values['checkout_start'] >= $values['checkout_end']) {
                $insert->close();
                return ['success' => false, 'message' => "{$day} custom timing has an invalid time order. Check the check-in, late, and check-out windows."];
            }

            $insert->bind_param(
                'isssssss',
                $this->institution_id,
                $day,
                $values['checkin_start'],
                $values['checkin_end'],
                $values['late_starts_at'],
                $values['checkout_start'],
                $values['checkout_end'],
                $values['absent_process_time']
            );
            if (!$insert->execute()) {
                $insert->close();
                return ['success' => false, 'message' => "{$day} custom timing could not be saved. No changes were applied."];
            }
        }
        $insert->close();
        return ['success' => true];
    }

    /** Delete an attendance log and cancel its unsent notifications atomically. */
    public function deleteAttendanceLog(int $logId, string $userEmail): array {
        if ($logId <= 0) return ['success' => false, 'message' => 'Invalid log ID.'];

        $stmt_get = $this->conn->prepare("SELECT ga.student_id, ga.att_date, s.name, s.roll_no 
                                    FROM global_attendance ga 
                                    JOIN students s ON ga.student_id = s.id AND s.institution_id = ga.institution_id
                                    WHERE ga.id = ? AND ga.institution_id = ?");
        if (!$stmt_get) return ['success' => false, 'message' => 'Database query error.'];
        $stmt_get->bind_param("ii", $logId, $this->institution_id);
        $stmt_get->execute();
        $log_info = $stmt_get->get_result()->fetch_assoc();
        $stmt_get->close();

        if (!$log_info) return ['success' => false, 'message' => 'Log not found or unauthorized.'];

        $sid = (int)$log_info['student_id'];
        $date = (string)$log_info['att_date'];
        $businessIds = array_map(
            static fn(string $event): string => $sid . ':' . $date . ':' . $event,
            ['checkin', 'checkout', 'absence']
        );
        $this->conn->begin_transaction();
        try {
            $canceled = SmsService::cancelPendingBusinessMessages(
                $this->conn,
                $this->institution_id,
                'attendance',
                $businessIds,
                'ATTENDANCE_LOG_REMOVED'
            );
            if (empty($canceled['success'])) throw new RuntimeException('Unable to cancel pending attendance notifications.');

            $stmt = $this->conn->prepare("DELETE FROM global_attendance WHERE id = ? AND institution_id = ?");
            if (!$stmt) throw new RuntimeException('Database delete error.');
            $stmt->bind_param("ii", $logId, $this->institution_id);
            if (!$stmt->execute()) {
                $stmt->close();
                throw new RuntimeException('Database delete error.');
            }
            $rows = $stmt->affected_rows;
            $stmt->close();
            if ($rows !== 1) throw new RuntimeException('Log not found or unauthorized.');
            $sname = $log_info['name'] ?? 'Unknown Student';
            $sroll = $log_info['roll_no'] ?? 'N/A';
            if (!function_exists('logAdminAction') || !logAdminAction($this->conn, $this->institution_id, $userEmail, "ATTENDANCE_LOG_DELETE", "Deleted attendance log for $sname (Roll: $sroll) on " . ($log_info['att_date'] ?? ''))) {
                throw new RuntimeException('Attendance deletion audit could not be recorded.');
            }
            $this->conn->commit();
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }

        if ($rows > 0) return ['success' => true];

        return ['success' => false, 'message' => 'Log not found or unauthorized.'];
    }

    /**
     * Search students for manual gate entry
     */
    public function searchStudentsForKiosk(string $query): array {
        $q = "%" . trim($query) . "%";
        $sql = "SELECT id, name, roll_no, class_name, section, status FROM students WHERE institution_id = ? AND (name LIKE ? OR roll_no LIKE ?)";
        if ($this->session_id != -1) {
            $sql .= " AND session_id = ? LIMIT 5";
            $stmt = $this->conn->prepare($sql);
            if (!$stmt) return [];
            $stmt->bind_param("issi", $this->institution_id, $q, $q, $this->session_id);
        } else {
            $sql .= " LIMIT 5";
            $stmt = $this->conn->prepare($sql);
            if (!$stmt) return [];
            $stmt->bind_param("iss", $this->institution_id, $q, $q);
        }
        $stmt->execute();
        $students = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $students ?: [];
    }

    /**
     * Bulk mark absent students for a specific date
     */
    public function bulkMarkAbsentsForDate(string $targetDate, string $userEmail, array $settings = []): array {
        $date = DateTime::createFromFormat('!Y-m-d', $targetDate);
        if (!$date || $date->format('Y-m-d') !== $targetDate || $date > new DateTime('today')) {
            return ['success' => false, 'message' => 'Select a valid current or past date.'];
        }
        if ($targetDate !== date('Y-m-d')) {
            return ['success' => false, 'message' => 'Bulk absence is available only for today because a past unmarked roster cannot be reconstructed safely.'];
        }
        if ($this->session_id <= 0) {
            return ['success' => false, 'message' => 'An active academic session is required.'];
        }

        $settings = $this->resolveAttendanceSchedule($settings, $targetDate);
        $is_today_marking = ($targetDate === date('Y-m-d'));
        $day_of_week = date('D', strtotime($targetDate));
        $working_days = array_map('trim', explode(',', $settings['working_days'] ?? 'Mon,Tue,Wed,Thu,Fri,Sat'));

        if (!in_array($day_of_week, $working_days)) {
            return ['success' => false, 'message' => "Cannot mark absents: $targetDate is not a working day ($day_of_week)."];
        }
        if ($this->isGateAttendanceHoliday($targetDate)) {
            return ['success' => false, 'message' => 'Cannot mark absences on a holiday.'];
        }

        try {
            $students = array_values(array_filter(
                $this->getActiveGateRoster($targetDate),
                static fn(array $student): bool => empty($student['attendance_id'])
            ));
        } catch (Throwable) {
            return ['success' => false, 'message' => 'Database error preparing bulk absent.'];
        }

        $marked_count = 0;
        $queued_count = 0;
        $skipped_count = 0;
        $this->conn->begin_transaction();
        try {
            $insert = $this->conn->prepare(
                "INSERT IGNORE INTO global_attendance
                 (institution_id, session_id, student_id, department_id, technology_id, class_name, section, eligible_count, att_date, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'absent')"
            );
            if (!$insert) throw new RuntimeException('Database error preparing bulk absent.');
            $institutionId = $this->institution_id;
            $sessionId = $this->session_id;

            $cohortCounts = [];
            foreach ($students as $student) {
                $studentId = (int)$student['id'];
                $departmentId = isset($student['department_id']) ? (int)$student['department_id'] : null;
                $technologyId = isset($student['technology_id']) ? (int)$student['technology_id'] : null;
                $className = (string)($student['class_name'] ?? '');
                $section = (string)($student['section'] ?? '');
                $cohortKey = $className . "\0" . $section . "\0" . (int)$technologyId;
                if (!isset($cohortCounts[$cohortKey])) {
                    $cohortCounts[$cohortKey] = $this->countActiveCohort([
                        'class_name' => $className,
                        'section' => $section,
                        'technology_id' => (int)$technologyId,
                    ]);
                }
                $eligibleCount = $cohortCounts[$cohortKey];
                $insert->bind_param('iiiiissis', $institutionId, $sessionId, $studentId, $departmentId, $technologyId, $className, $section, $eligibleCount, $targetDate);
                if (!$insert->execute()) throw new RuntimeException('Unable to save an absence record.');
                if ($insert->affected_rows !== 1) continue;

                $marked_count++;
                $queued = $this->triggerSmsQueue('absence', $student, $settings, date('H:i:s'), $targetDate);
                if (empty($queued['success']) && ($queued['error_code'] ?? '') === 'DATABASE_ERROR') {
                    throw new RuntimeException('Attendance notification could not be staged.');
                }
                if (!empty($queued['queued'])) $queued_count++; else $skipped_count++;
            }
            $insert->close();

            if ($is_today_marking) {
                $upd = $this->conn->prepare("UPDATE global_attendance_settings SET last_absence_alert_date = ? WHERE institution_id = ?");
                if (!$upd) throw new RuntimeException('Unable to update the absence run state.');
                $upd->bind_param("si", $targetDate, $this->institution_id);
                if (!$upd->execute()) throw new RuntimeException('Unable to update the absence run state.');
                $upd->close();
            }
            if (function_exists('logAdminAction') && !logAdminAction($this->conn, $this->institution_id, $userEmail, "ATTENDANCE_BULK_ABSENT", "Bulk marked $marked_count students as absent for date: $targetDate")) {
                throw new RuntimeException('The bulk absence audit could not be recorded.');
            }
            $this->conn->commit();
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['success' => false, 'message' => $e->getMessage()];
        }

        return [
            'success' => true,
            'count' => $marked_count,
            'queued_count' => $queued_count,
            'skipped_count' => $skipped_count,
            'message' => "Marked $marked_count absent; queued $queued_count alert(s); skipped $skipped_count."
        ];
    }

    /**
     * Fetch live kiosk statistics chips and pending SMS counts
     */
    public function getKioskDashboardStats(string $targetDate, array $settings): array {
        $total = 0; $present = 0; $in_prem = 0; $absent = 0;
        try {
            $roster = $this->getActiveGateRoster($targetDate);
            $total = count($roster);
            foreach ($roster as $student) {
                $status = (string)($student['attendance_status'] ?? '');
                if (in_array($status, ['present', 'late'], true)) {
                    $present++;
                    if (!empty($student['checkin_time']) && empty($student['checkout_time'])) {
                        $in_prem++;
                    }
                } elseif ($status === 'absent') {
                    $absent++;
                }
            }
        } catch (Throwable $e) {
            error_log('Attendance dashboard roster calculation failed: ' . $e->getMessage());
        }

        $pending_sms = 0;
        $stmt_p = $this->conn->prepare("SELECT COUNT(*) as pending FROM sms_queue WHERE institution_id = ? AND status = 'pending' AND source = 'attendance'");
        if ($stmt_p) {
            $stmt_p->bind_param("i", $this->institution_id);
            $stmt_p->execute();
            $pending_sms = (int)($stmt_p->get_result()->fetch_assoc()['pending'] ?? 0);
            $stmt_p->close();
        }

        return [
            'total' => $total,
            'present' => $present,
            'in_prem' => $in_prem,
            'absent' => $absent,
            'pending_sms' => $pending_sms,
            'auto_send_sms' => ($settings['auto_send_sms'] ?? 0)
        ];
    }
}

if (!function_exists('attendance_export_cell')) {
    function attendance_export_cell($value) {
        return AttendanceService::sanitizeExportCell($value);
    }
}
