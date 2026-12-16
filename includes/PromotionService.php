<?php
/**
 * ScholarAIMS - Promotion & Student Academic Transition Service Layer
 * Strict Controller -> Service Layer -> View Partials architecture.
 * Tenant-scoped by institution_id, prepared statements, prepared for full modularity.
 */

defined('APP_SECURE') or define('APP_SECURE', true);
require_once __DIR__ . '/audit_helpers.php';
require_once __DIR__ . '/LifecycleFeature.php';
require_once __DIR__ . '/AcademicClassService.php';
require_once __DIR__ . '/AdmissionLifecycleService.php';
require_once __DIR__ . '/ProgramCapacityService.php';

class PromotionService {
    private mysqli $conn;
    private int $institutionId;
    private ?int $activeSessionId;
    private DateTimeZone $timezone;

    public function __construct(mysqli $conn, int $institutionId, ?int $activeSessionId = null, ?DateTimeZone $timezone = null) {
        $this->conn = $conn;
        $this->institutionId = $institutionId;
        $this->activeSessionId = $activeSessionId;
        $this->timezone = $timezone ?? new DateTimeZone('Asia/Karachi');
    }

    /**
     * Get Source Filter Options (for student pool selection)
     */
    public function getSourceFilterOptions(?array $userTechIds = [], bool $isRestrictedRole = false): array {
        // Fail-closed: restricted role with no assigned programs has no access
        if ($isRestrictedRole && empty($userTechIds)) {
            return [
                'sessions' => [],
                'classes' => [],
                'sections' => [],
                'class_sections' => [],
                'technologies' => [],
                'active_session_id' => $this->activeSessionId,
                'statuses' => ['active', 'suspended', 'graduated']
            ];
        }

        // 1. Academic Sessions
        $sessions = [];
        $sStmt = $this->conn->prepare("
            SELECT id, name, is_active
            FROM academic_sessions
            WHERE institution_id = ?
            ORDER BY is_active DESC, start_date DESC, id DESC
        ");
        if ($sStmt) {
            $sStmt->bind_param("i", $this->institutionId);
            $sStmt->execute();
            $res = $sStmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $sessions[] = [
                    'id' => (int)$row['id'],
                    'name' => (string)$row['name'],
                    'is_active' => (bool)$row['is_active']
                ];
            }
            $sStmt->close();
        }

        // 2. Source Classes
        $configuredRows = (new AcademicClassService($this->conn, $this->institutionId))->getActiveClasses();
        $hasConfiguredClasses = !empty($configuredRows);
        $classes = array_column($configuredRows, 'class_name');
        if ($classes && $isRestrictedRole && !empty($userTechIds)) {
            $canonical = [];
            foreach ($classes as $className) $canonical[strtolower($className)] = $className;
            $techPh = implode(',', array_fill(0, count($userTechIds), '?'));
            $stmt = $this->conn->prepare("SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND technology_id IN ($techPh) AND class_name != ''");
            $params = array_merge([$this->institutionId], $userTechIds);
            $types = 'i' . str_repeat('i', count($userTechIds));
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $scoped = [];
            foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
                $key = strtolower(trim((string)$row['class_name']));
                if (isset($canonical[$key])) $scoped[] = $canonical[$key];
            }
            $stmt->close();
            $classes = array_values(array_unique($scoped));
        }
        if (!$hasConfiguredClasses && $isRestrictedRole && !empty($userTechIds)) {
            $techPh = implode(',', array_fill(0, count($userTechIds), '?'));
            $cSql = "SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND technology_id IN ($techPh) AND class_name != '' AND class_name IS NOT NULL ORDER BY class_name";
            $cParams = array_merge([$this->institutionId], $userTechIds);
            $cTypes = "i" . str_repeat('i', count($userTechIds));
            $cStmt = $this->conn->prepare($cSql);
            if ($cStmt) {
                $cStmt->bind_param($cTypes, ...$cParams);
                $cStmt->execute();
                $classes = array_column($cStmt->get_result()->fetch_all(MYSQLI_ASSOC), 'class_name');
                $cStmt->close();
            }
        } elseif (!$hasConfiguredClasses) {
            $cStmt = $this->conn->prepare("SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND class_name != '' AND class_name IS NOT NULL ORDER BY class_name");
            $cStmt->bind_param('i', $this->institutionId);
            $cStmt->execute();
            $classes = array_column($cStmt->get_result()->fetch_all(MYSQLI_ASSOC), 'class_name');
            $cStmt->close();
        }
        $classes = array_values(array_unique($classes));
        natcasesort($classes);
        $classes = array_values($classes);

        // 3. Source Sections
        $sections = [];
        if ($isRestrictedRole && !empty($userTechIds)) {
            $techPh = implode(',', array_fill(0, count($userTechIds), '?'));
            $secSql = "SELECT DISTINCT section FROM students WHERE institution_id = ? AND technology_id IN ($techPh) AND section != '' AND section IS NOT NULL ORDER BY section";
            $secParams = array_merge([$this->institutionId], $userTechIds);
            $secTypes = "i" . str_repeat('i', count($userTechIds));
        } else {
            $secSql = "
                SELECT section FROM academic_class_sections WHERE institution_id = ? AND is_active = 1 AND section != '' AND section IS NOT NULL
                UNION
                SELECT DISTINCT section FROM students WHERE institution_id = ? AND section != '' AND section IS NOT NULL
                ORDER BY section
            ";
            $secParams = [$this->institutionId, $this->institutionId];
            $secTypes = "ii";
        }
        $secStmt = $this->conn->prepare($secSql);
        if ($secStmt) {
            $secStmt->bind_param($secTypes, ...$secParams);
            $secStmt->execute();
            $secRes = $secStmt->get_result();
            while ($r = $secRes->fetch_assoc()) {
                $secName = trim((string)$r['section']);
                if ($secName !== '') $sections[] = $secName;
            }
            $secStmt->close();
        }
        $sections = array_values(array_unique($sections));
        natcasesort($sections);
        $sections = array_values($sections);

        // 4. Configured source section map per class
        $classSections = [];
        $csStmt = $this->conn->prepare("
            SELECT class_name, section
            FROM academic_class_sections
            WHERE institution_id = ?
              AND is_active = 1
              AND class_name != '' AND class_name IS NOT NULL
              AND section != '' AND section IS NOT NULL
            ORDER BY class_name, section
        ");
        if ($csStmt) {
            $csStmt->bind_param("i", $this->institutionId);
            $csStmt->execute();
            $csRes = $csStmt->get_result();
            while ($row = $csRes->fetch_assoc()) {
                $className = trim((string)$row['class_name']);
                $sectionName = trim((string)$row['section']);
                if ($className !== '' && $sectionName !== '') {
                    if (!isset($classSections[$className])) {
                        $classSections[$className] = [];
                    }
                    if (!in_array($sectionName, $classSections[$className], true)) {
                        $classSections[$className][] = $sectionName;
                    }
                }
            }
            $csStmt->close();
        }
        foreach ($classes as $className) {
            if (!isset($classSections[$className])) {
                $classSections[$className] = [];
            }
        }

        // 5. Technologies / Programs
        $technologies = [];
        $tSql = "
            SELECT t.id, t.name 
            FROM technologies t 
            JOIN departments d ON t.dept_id = d.id 
            WHERE d.institution_id = ?
        ";
        if ($isRestrictedRole && !empty($userTechIds)) {
            $techPh = implode(',', array_fill(0, count($userTechIds), '?'));
            $tSql .= " AND t.id IN ($techPh)";
        }
        $tSql .= " ORDER BY t.name ASC";
        $tStmt = $this->conn->prepare($tSql);
        if ($tStmt) {
            if ($isRestrictedRole && !empty($userTechIds)) {
                $tTypes = "i" . str_repeat('i', count($userTechIds));
                $tParams = array_merge([$this->institutionId], $userTechIds);
                $tStmt->bind_param($tTypes, ...$tParams);
            } else {
                $tStmt->bind_param("i", $this->institutionId);
            }
            $tStmt->execute();
            $tRes = $tStmt->get_result();
            while ($r = $tRes->fetch_assoc()) {
                $technologies[] = [
                    'id' => (int)$r['id'],
                    'name' => (string)$r['name']
                ];
            }
            $tStmt->close();
        }

        return [
            'sessions' => $sessions,
            'classes' => $classes,
            'sections' => $sections,
            'class_sections' => $classSections,
            'technologies' => $technologies,
            'active_session_id' => $this->activeSessionId,
            'statuses' => ['active', 'suspended', 'graduated']
        ];
    }

    /**
     * Get Target Configuration Options (Classes & Sections configuration authoritative source)
     * Target classes and sections are strictly bounded by academic_classes and academic_class_sections.
     */
    public function getTargetConfigOptions(): array {
        // 1. Configured Classes
        $classes = [];
        $cStmt = $this->conn->prepare("
            SELECT class_name FROM academic_classes WHERE institution_id = ? AND is_active = 1 AND class_name != '' AND class_name IS NOT NULL
            UNION
            SELECT class_name FROM academic_class_sections WHERE institution_id = ? AND is_active = 1 AND class_name != '' AND class_name IS NOT NULL
            ORDER BY class_name
        ");
        if ($cStmt) {
            $cStmt->bind_param("ii", $this->institutionId, $this->institutionId);
            $cStmt->execute();
            $cRes = $cStmt->get_result();
            while ($r = $cRes->fetch_assoc()) {
                $cName = trim((string)$r['class_name']);
                if ($cName !== '') $classes[] = $cName;
            }
            $cStmt->close();
        }
        $classes = array_values(array_unique($classes));
        natcasesort($classes);
        $classes = array_values($classes);

        // 2. Configured Sections Map per Class from academic_class_sections
        $classSections = [];
        $csStmt = $this->conn->prepare("
            SELECT class_name, section
            FROM academic_class_sections
            WHERE institution_id = ?
              AND is_active = 1
              AND class_name != '' AND class_name IS NOT NULL
              AND section != '' AND section IS NOT NULL
            ORDER BY class_name, section
        ");
        if ($csStmt) {
            $csStmt->bind_param("i", $this->institutionId);
            $csStmt->execute();
            $csRes = $csStmt->get_result();
            while ($row = $csRes->fetch_assoc()) {
                $cName = trim((string)$row['class_name']);
                $secName = trim((string)$row['section']);
                if ($cName !== '' && $secName !== '') {
                    if (!isset($classSections[$cName])) {
                        $classSections[$cName] = [];
                    }
                    if (!in_array($secName, $classSections[$cName], true)) {
                        $classSections[$cName][] = $secName;
                    }
                }
            }
            $csStmt->close();
        }

        // For classes with no configured sections, explicitly provide empty array
        foreach ($classes as $c) {
            if (!isset($classSections[$c])) {
                $classSections[$c] = [];
            }
        }

        // 3. Academic Sessions
        $sessions = [];
        $sStmt = $this->conn->prepare("
            SELECT id, name, is_active
            FROM academic_sessions
            WHERE institution_id = ?
            ORDER BY is_active DESC, start_date DESC, id DESC
        ");
        if ($sStmt) {
            $sStmt->bind_param("i", $this->institutionId);
            $sStmt->execute();
            $res = $sStmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $sessions[] = [
                    'id' => (int)$row['id'],
                    'name' => (string)$row['name'],
                    'is_active' => (bool)$row['is_active']
                ];
            }
            $sStmt->close();
        }

        return [
            'classes' => $classes,
            'class_sections' => $classSections,
            'sessions' => $sessions,
            'active_session_id' => $this->activeSessionId
        ];
    }

    /**
     * Get configured sections for a specific class
     */
    public function getConfiguredSectionsForClass(string $className): array {
        $className = trim($className);
        if ($className === '') return [];

        $stmt = $this->conn->prepare("
            SELECT section
            FROM academic_class_sections
            WHERE institution_id = ?
              AND class_name = ?
              AND is_active = 1
              AND section != '' AND section IS NOT NULL
            ORDER BY section
        ");
        if (!$stmt) return [];

        $stmt->bind_param("is", $this->institutionId, $className);
        $stmt->execute();
        $res = $stmt->get_result();
        $sections = [];
        while ($row = $res->fetch_assoc()) {
            $sec = trim((string)$row['section']);
            if ($sec !== '' && !in_array($sec, $sections, true)) {
                $sections[] = $sec;
            }
        }
        $stmt->close();
        natcasesort($sections);
        return array_values($sections);
    }

    /**
     * Preview matched students based on source filters or IDs
     */
    public function previewStudents(array $filters, ?array $userTechIds = [], bool $isRestrictedRole = false): array {
        // Fail-closed: restricted role with no assigned programs has no student access
        if ($isRestrictedRole && empty($userTechIds)) {
            return [];
        }

        $querySessionId = null;
        if (isset($filters['session_id'])) {
            $sessVal = $filters['session_id'];
            if ($sessVal === 'active' && $this->activeSessionId !== null && $this->activeSessionId > 0) {
                $querySessionId = $this->activeSessionId;
            } elseif ($sessVal !== 'all' && $sessVal !== '' && (int)$sessVal > 0) {
                $querySessionId = (int)$sessVal;
            }
        }

        $hasLifecycle = LifecycleFeature::isAvailable($this->conn);
        $sessionScopedLifecycle = $hasLifecycle && $querySessionId !== null && $querySessionId > 0;

        $selectedSessionIsActive = false;
        if ($sessionScopedLifecycle) {
            $sessStmt = $this->conn->prepare("SELECT is_active FROM academic_sessions WHERE id = ? AND institution_id = ? LIMIT 1");
            if ($sessStmt) {
                $sessStmt->bind_param("ii", $querySessionId, $this->institutionId);
                $sessStmt->execute();
                $selectedSessionIsActive = !empty($sessStmt->get_result()->fetch_assoc()['is_active']);
                $sessStmt->close();
            }
        }

        $params = $sessionScopedLifecycle ? [$querySessionId, $this->institutionId] : [$this->institutionId];
        $types = $sessionScopedLifecycle ? "ii" : "i";

        $sql = "
            SELECT 
                s.id,
                " . ($sessionScopedLifecycle ? "COALESCE(sa_scope.roll_number, s.roll_no)" : "s.roll_no") . " AS roll_no,
                s.name,
                s.gender,
                " . ($sessionScopedLifecycle ? "COALESCE(sa_scope.class_name, s.class_name)" : "s.class_name") . " AS class_name,
                " . ($sessionScopedLifecycle ? "COALESCE(sa_scope.section, s.section)" : "s.section") . " AS section,
                " . ($sessionScopedLifecycle ? "sa_scope.academic_session_id" : "s.session_id") . " AS session_id,
                " . ($sessionScopedLifecycle ? "COALESCE(sa_scope.status, s.status)" : "s.status") . " AS status,
                s.technology_id,
                ses.name AS session_name,
                t.name AS technology_name
            FROM students s
            " . ($sessionScopedLifecycle ? "
            JOIN student_admissions sa_scope
              ON sa_scope.student_id = s.id
             AND sa_scope.institution_id = s.institution_id
             AND sa_scope.academic_session_id = ?
            " : "") . "
            LEFT JOIN academic_sessions ses ON " . ($sessionScopedLifecycle ? "sa_scope.academic_session_id" : "s.session_id") . " = ses.id AND ses.institution_id = s.institution_id
            LEFT JOIN technologies t ON s.technology_id = t.id 
                AND EXISTS (SELECT 1 FROM departments d WHERE d.id = t.dept_id AND d.institution_id = s.institution_id)
            WHERE s.institution_id = ?
        ";

        // Student IDs filter (if specifically passed, e.g. from launch redirect)
        if (!empty($filters['student_ids']) && is_array($filters['student_ids'])) {
            $cleanIds = array_filter(array_map('intval', $filters['student_ids']), fn($id) => $id > 0);
            if (!empty($cleanIds)) {
                $idPh = implode(',', array_fill(0, count($cleanIds), '?'));
                $sql .= " AND s.id IN ($idPh)";
                $params = array_merge($params, $cleanIds);
                $types .= str_repeat('i', count($cleanIds));
            }
        }

        // Session filter
        if (!$sessionScopedLifecycle && $querySessionId !== null) {
            $sql .= " AND s.session_id = ?";
            $params[] = $querySessionId;
            $types .= "i";
        }

        // Class filter
        if (!empty($filters['class_name'])) {
            $sql .= $sessionScopedLifecycle ? " AND sa_scope.class_name = ?" : " AND s.class_name = ?";
            $params[] = trim($filters['class_name']);
            $types .= "s";
        }

        // Section filter
        if (!empty($filters['section'])) {
            $sql .= $sessionScopedLifecycle ? " AND sa_scope.section = ?" : " AND s.section = ?";
            $params[] = trim($filters['section']);
            $types .= "s";
        }

        // Technology filter
        if (!empty($filters['technology_id']) && (int)$filters['technology_id'] > 0) {
            $sql .= " AND s.technology_id = ?";
            $params[] = (int)$filters['technology_id'];
            $types .= "i";
        }

        // Status filter (active, suspended, graduated, all)
        $status = strtolower(trim((string)($filters['status'] ?? 'active')));
        if ($status !== 'all' && in_array($status, ['active', 'suspended', 'graduated'], true)) {
            if ($sessionScopedLifecycle && $status === 'active') {
                if ($selectedSessionIsActive) {
                    $sql .= " AND sa_scope.status = 'active'";
                }
            } else {
                $sql .= " AND s.status = ?";
                $params[] = $status;
                $types .= "s";
            }
        }

        // Role restriction
        if ($isRestrictedRole && !empty($userTechIds)) {
            $techPh = implode(',', array_fill(0, count($userTechIds), '?'));
            $sql .= " AND s.technology_id IN ($techPh)";
            $params = array_merge($params, $userTechIds);
            $types .= str_repeat('i', count($userTechIds));
        }

        // Keyword search (roll_no or name)
        if (!empty($filters['search'])) {
            $kw = '%' . trim((string)$filters['search']) . '%';
            $sql .= $sessionScopedLifecycle
                ? " AND (s.name LIKE ? OR s.roll_no LIKE ? OR sa_scope.roll_number LIKE ?)"
                : " AND (s.name LIKE ? OR s.roll_no LIKE ?)";
            $params[] = $kw;
            $params[] = $kw;
            $types .= "ss";
            if ($sessionScopedLifecycle) {
                $params[] = $kw;
                $types .= "s";
            }
        }

        $sql .= $sessionScopedLifecycle
            ? " ORDER BY sa_scope.class_name ASC, sa_scope.section ASC, LENGTH(sa_scope.roll_number), sa_scope.roll_number, s.name ASC"
            : " ORDER BY s.class_name ASC, s.section ASC, s.roll_no ASC, s.name ASC";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) {
            return [];
        }

        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        $students = [];
        while ($row = $res->fetch_assoc()) {
            $students[] = [
                'id' => (int)$row['id'],
                'roll_no' => (string)($row['roll_no'] ?? ''),
                'name' => (string)($row['name'] ?? ''),
                'gender' => (string)($row['gender'] ?? ''),
                'class_name' => (string)($row['class_name'] ?? ''),
                'section' => (string)($row['section'] ?? ''),
                'session_id' => $row['session_id'] !== null ? (int)$row['session_id'] : null,
                'session_name' => (string)($row['session_name'] ?? 'N/A'),
                'status' => (string)($row['status'] ?? 'active'),
                'technology_id' => $row['technology_id'] !== null ? (int)$row['technology_id'] : null,
                'technology_name' => (string)($row['technology_name'] ?? 'General')
            ];
        }
        $stmt->close();
        return $students;
    }

    /**
     * Get specific students by IDs (used when launching from Students page)
     */
    public function getStudentsByIds(array $studentIds, ?array $userTechIds = [], bool $isRestrictedRole = false): array {
        $cleanIds = array_filter(array_map('intval', $studentIds), fn($id) => $id > 0);
        if (empty($cleanIds)) return [];

        return $this->previewStudents(['student_ids' => $cleanIds, 'status' => 'all'], $userTechIds, $isRestrictedRole);
    }

    /**
     * Authoritative Bulk Promotion / Lifecycle Execution
     * Validates target configuration against academic_class_sections.
     * Prevents invalid session and section assignments.
     */
    public function applyPromotion(
        array $studentIds,
        string $actionType,
        ?string $targetClass,
        ?string $targetSection,
        ?int $targetSessionId,
        string $userEmail,
        ?array $userTechIds = [],
        bool $isRestrictedRole = false,
        ?string $completionDate = null,
        string $completionRemarks = ''
    ): array {
        // Fail-closed: restricted role with no assigned programs cannot apply promotion
        if ($isRestrictedRole && empty($userTechIds)) {
            return ['status' => 'error', 'message' => 'No assigned program access for promotion management.'];
        }

        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $studentIds), fn($id) => $id > 0)));
        if (empty($cleanIds)) {
            return ['status' => 'error', 'message' => 'No students selected'];
        }

        $actionType = strtolower(trim($actionType));
        if ($actionType === 'alumni') {
            $actionType = 'graduate';
        }
        if (!in_array($actionType, ['promote', 'graduate', 'readmit'], true)) {
            return ['status' => 'error', 'message' => 'Invalid promotion action type.'];
        }

        $targetClass = trim((string)$targetClass);
        $targetSection = trim((string)$targetSection);

        // Validation for promote / readmit / demo
        if ($actionType !== 'graduate') {
            if (!$targetSessionId || $targetSessionId <= 0) {
                return ['status' => 'error', 'message' => 'Target academic session is required.'];
            }

            // Verify session belongs to this institution
            $sessStmt = $this->conn->prepare("SELECT id, name, is_active FROM academic_sessions WHERE id = ? AND institution_id = ? LIMIT 1");
            if (!$sessStmt) {
                return ['status' => 'error', 'message' => 'Failed to verify target academic session.'];
            }
            $sessStmt->bind_param("ii", $targetSessionId, $this->institutionId);
            $sessStmt->execute();
            $sessRow = $sessStmt->get_result()->fetch_assoc();
            $sessStmt->close();

            if (!$sessRow) {
                return ['status' => 'error', 'message' => 'Invalid target academic session.'];
            }
            if (empty($sessRow['is_active'])) {
                return ['status' => 'error', 'message' => 'The target academic session is inactive.'];
            }

            // Verify target class is not empty
            if ($targetClass === '') {
                return ['status' => 'error', 'message' => 'Target class is required for promotion or re-admission.'];
            }

            // Verify target class is configured in Classes & Sections
            $classVerifyStmt = $this->conn->prepare("
                SELECT 1 FROM academic_classes WHERE institution_id = ? AND class_name = ? AND is_active = 1
                UNION
                SELECT 1 FROM academic_class_sections WHERE institution_id = ? AND class_name = ? AND is_active = 1
                LIMIT 1
            ");
            if (!$classVerifyStmt) {
                return ['status' => 'error', 'message' => 'Failed to verify target class configuration.'];
            }
            $classVerifyStmt->bind_param("isis", $this->institutionId, $targetClass, $this->institutionId, $targetClass);
            $classVerifyStmt->execute();
            $classConfigured = $classVerifyStmt->get_result()->num_rows > 0;
            $classVerifyStmt->close();

            if (!$classConfigured) {
                return ['status' => 'error', 'message' => "Target class '$targetClass' is not configured in Classes & Sections."];
            }

            // Verify target section against configured sections for this class
            $configuredSections = $this->getConfiguredSectionsForClass($targetClass);
            if (!empty($configuredSections)) {
                if ($targetSection !== '' && !in_array($targetSection, $configuredSections, true)) {
                    return [
                        'status' => 'error',
                        'message' => "Section '$targetSection' is not configured for class '$targetClass'. Configured sections: " . implode(', ', $configuredSections) . "."
                    ];
                }
            } else {
                // Class has no configured sections -> force empty
                $targetSection = '';
            }
        }

        // Resolve promoted_by user ID
        $promotedBy = null;
        if (!empty($userEmail)) {
            $uStmt = $this->conn->prepare("SELECT id FROM users WHERE email = ? AND institution_id = ? LIMIT 1");
            if ($uStmt) {
                $uStmt->bind_param("si", $userEmail, $this->institutionId);
                $uStmt->execute();
                $uRow = $uStmt->get_result()->fetch_assoc();
                if ($uRow) {
                    $promotedBy = (int)$uRow['id'];
                }
                $uStmt->close();
            }
        }

        if ($actionType === 'graduate') {
            if (!$promotedBy) {
                return ['status' => 'error', 'message' => 'The authenticated staff account could not be resolved for the graduation audit.'];
            }
            $result = (new AdmissionLifecycleService($this->conn, $this->institutionId, $this->activeSessionId, $this->timezone))
                ->completeStudents($cleanIds, [
                    'completion_date' => $completionDate,
                    'remarks' => $completionRemarks,
                ], $promotedBy, $userTechIds ?? [], $isRestrictedRole);
            if (!empty($result['success']) && (int)($result['count'] ?? 0) > 0) {
                logAdminAction($this->conn, $this->institutionId, $userEmail, 'STUDENT_BULK_PROMOTE',
                    'Processed graduate for ' . (int)$result['count'] . ' student(s) (Marked as Alumni)');
            }
            return [
                'status' => !empty($result['success']) ? 'success' : 'error',
                'message' => $result['message'] ?? 'Graduation could not be completed.',
                'count' => (int)($result['count'] ?? 0),
                'no_op_count' => (int)($result['no_op_count'] ?? 0),
            ];
        }

        $this->conn->begin_transaction();
        try {
            $insLog = $this->conn->prepare("
                INSERT INTO student_promotion_history 
                    (institution_id, student_id, from_class, from_section, to_class, to_section, action_type, session_id, technology_id, promoted_by) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            if (!$insLog) {
                throw new RuntimeException("Failed to prepare promotion history statement: " . $this->conn->error);
            }

            $successCount = 0;
            $noOpCount = 0;

            foreach ($cleanIds as $sId) {
                $cur = $this->conn->prepare("
                    SELECT id, name, roll_no, admission_form_no, class_name, section, session_id, status, department_id, technology_id, shift
                    FROM students 
                    WHERE id = ? AND institution_id = ? 
                    FOR UPDATE
                ");
                $cur->bind_param("ii", $sId, $this->institutionId);
                $cur->execute();
                $sData = $cur->get_result()->fetch_assoc();
                $cur->close();

                if (!$sData) continue;

                // Role technology restriction
                if ($isRestrictedRole) {
                    if (empty($userTechIds) || !in_array((int)$sData['technology_id'], $userTechIds, true)) {
                        continue;
                    }
                }

                $fromClass = (string)($sData['class_name'] ?? '');
                $fromSection = (string)($sData['section'] ?? '');
                $fromSessionId = $sData['session_id'] !== null ? (int)$sData['session_id'] : null;
                $fromStatus = (string)($sData['status'] ?? 'active');

                if ($actionType === 'graduate') {
                    if ($fromStatus === 'graduated') {
                        $noOpCount++;
                        continue;
                    }

                    $upd = $this->conn->prepare("UPDATE students SET status = 'graduated' WHERE id = ? AND institution_id = ?");
                    $upd->bind_param("ii", $sId, $this->institutionId);
                    $upd->execute();
                    $upd->close();

                    $act = 'graduate';
                    $toC = 'Alumni';
                    $toS = '';
                    $promoSessionId = null;
                } elseif ($actionType === 'readmit') {
                    if ($fromClass === $targetClass && $fromSection === $targetSection && $fromSessionId === $targetSessionId && $fromStatus === 'active') {
                        $noOpCount++;
                        continue;
                    }

                    $upd = $this->conn->prepare("UPDATE students SET status = 'active', class_name = ?, section = ?, session_id = ? WHERE id = ? AND institution_id = ?");
                    $upd->bind_param("ssiii", $targetClass, $targetSection, $targetSessionId, $sId, $this->institutionId);
                    $upd->execute();
                    $upd->close();

                    $act = 'readmit';
                    if (LifecycleFeature::isAvailable($this->conn)) {
                        $this->syncTargetAdmissionForTransition($sData, $targetClass, $targetSection, $targetSessionId, $promotedBy, $act);
                    }
                    $toC = $targetClass;
                    $toS = $targetSection;
                    $promoSessionId = $targetSessionId;

                } else {
                    if ($fromClass === $targetClass && $fromSection === $targetSection && $fromSessionId === $targetSessionId && $fromStatus === 'active') {
                        $noOpCount++;
                        continue;
                    }

                    $upd = $this->conn->prepare("UPDATE students SET status = 'active', class_name = ?, section = ?, session_id = ? WHERE id = ? AND institution_id = ?");
                    $upd->bind_param("ssiii", $targetClass, $targetSection, $targetSessionId, $sId, $this->institutionId);
                    $upd->execute();
                    $upd->close();

                    $act = 'promote';
                    if (LifecycleFeature::isAvailable($this->conn)) {
                        $this->syncTargetAdmissionForTransition($sData, $targetClass, $targetSection, $targetSessionId, $promotedBy, $act);
                    }
                    $toC = $targetClass;
                    $toS = $targetSection;
                    $promoSessionId = $targetSessionId;
                }

                $technologyId = isset($sData['technology_id']) && $sData['technology_id'] !== null ? (int)$sData['technology_id'] : null;

                $insLog->bind_param("iisssssiii", $this->institutionId, $sId, $fromClass, $fromSection, $toC, $toS, $act, $promoSessionId, $technologyId, $promotedBy);
                $insLog->execute();
                $successCount++;
            }
            $insLog->close();

            if ($successCount === 0) {
                if ($noOpCount > 0) {
                    $this->conn->commit();
                    return [
                        'status' => 'success',
                        'message' => 'No changes needed. Selected student(s) already matched the requested transition.',
                        'count' => 0,
                        'no_op_count' => $noOpCount
                    ];
                }
                $this->conn->rollback();
                return ['status' => 'error', 'message' => 'No eligible student records were updated.'];
            }

            $details = "Processed $actionType for $successCount student(s)";
            if ($actionType === 'graduate') {
                $details .= " (Marked as Alumni)";
            } else {
                $details .= " (Target Class: $targetClass, Section: " . ($targetSection !== '' ? $targetSection : 'None') . ", Session ID: $targetSessionId)";
            }
            if ($noOpCount > 0) {
                $details .= " [$noOpCount student(s) already had target values]";
            }

            logAdminAction($this->conn, $this->institutionId, $userEmail, "STUDENT_BULK_PROMOTE", $details);
            $this->conn->commit();

            $msg = "Successfully processed $successCount student(s).";
            if ($noOpCount > 0) {
                $msg .= " Skipped $noOpCount student(s) already matching the requested transition.";
            }

            return [
                'status' => 'success',
                'message' => $msg,
                'count' => $successCount,
                'no_op_count' => $noOpCount
            ];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status' => 'error', 'message' => 'Promotion transaction failed: ' . $e->getMessage()];
        }
    }

    /**
     * Keep normalized admission rows aligned when Promotion Management moves a student.
     */
    private function syncTargetAdmissionForTransition(
        array $student,
        string $targetClass,
        string $targetSection,
        int $targetSessionId,
        ?int $actorUserId,
        string $actionType
    ): void {
        $studentId = (int)($student['id'] ?? 0);
        if ($studentId <= 0 || $targetSessionId <= 0) {
            return;
        }

        $rollNo = (string)($student['roll_no'] ?? '');
        $admissionFormNo = (string)($student['admission_form_no'] ?? '');
        $departmentId = isset($student['department_id']) ? (int)$student['department_id'] : 0;
        $technologyId = isset($student['technology_id']) && $student['technology_id'] !== null ? (int)$student['technology_id'] : null;
        $shift = trim((string)($student['shift'] ?? ''));
        if ($shift === '') {
            $shift = 'Morning';
        }

        if ($departmentId <= 0 && $technologyId !== null && $technologyId > 0) {
            $deptStmt = $this->conn->prepare("
                SELECT d.id
                FROM technologies t
                JOIN departments d ON d.id = t.dept_id
                WHERE t.id = ? AND d.institution_id = ?
                LIMIT 1
            ");
            if ($deptStmt) {
                $deptStmt->bind_param("ii", $technologyId, $this->institutionId);
                $deptStmt->execute();
                $departmentId = (int)($deptStmt->get_result()->fetch_assoc()['id'] ?? 0);
                $deptStmt->close();
            }
        }
        if ($departmentId <= 0) {
            $departmentId = 0;
        }

        $admissionType = $actionType === 'readmit' ? 'readmission' : 'promotion';
        $sourceSessionId = (int)($student['session_id'] ?? 0);
        if ($sourceSessionId <= 0 || $sourceSessionId === $targetSessionId) {
            throw new DomainException('Promotion and re-admission require a different target academic session.');
        }

        $sourceStmt = $this->conn->prepare("
            SELECT sa.*
            FROM student_admissions sa
            WHERE sa.institution_id = ? AND sa.student_id = ?
              AND NOT EXISTS (
                  SELECT 1
                  FROM student_admissions newer
                  WHERE newer.institution_id = sa.institution_id
                    AND newer.student_id = sa.student_id
                    AND newer.id > sa.id
              )
            FOR UPDATE
        ");
        if (!$sourceStmt) throw new RuntimeException('Failed to prepare the source admission lock.');
        $sourceStmt->bind_param('ii', $this->institutionId, $studentId);
        $sourceStmt->execute();
        $source = $sourceStmt->get_result()->fetch_assoc() ?: null;
        $sourceStmt->close();
        if (!$source) throw new DomainException('The current source admission could not be found.');
        if ((int)$source['academic_session_id'] !== $sourceSessionId) {
            throw new DomainException('The student profile is out of sync with the current admission. Refresh or repair the lifecycle state before continuing.');
        }

        $sourceStatus = (string)$source['status'];
        if ($actionType === 'promote' && $sourceStatus !== 'active') {
            throw new DomainException("Only an active admission can be promoted; current state is '{$sourceStatus}'.");
        }
        if ($actionType === 'readmit' && in_array($sourceStatus, ['active', 'pending_payment', 'pending_confirmation', 'frozen'], true)) {
            throw new DomainException("Cannot re-admit a student whose current admission is '{$sourceStatus}'.");
        }

        $existingStmt = $this->conn->prepare("
            SELECT id
            FROM student_admissions
            WHERE institution_id = ? AND student_id = ? AND academic_session_id = ?
            LIMIT 1
            FOR UPDATE
        ");
        if (!$existingStmt) throw new RuntimeException('Failed to prepare target admission validation.');
        $existingStmt->bind_param('iii', $this->institutionId, $studentId, $targetSessionId);
        $existingStmt->execute();
        $targetExists = (bool)$existingStmt->get_result()->fetch_assoc();
        $existingStmt->close();
        if ($targetExists) {
            throw new DomainException('An admission already exists for this student in the target session.');
        }

        if ($technologyId !== null && $technologyId > 0) {
            (new ProgramCapacityService($this->conn, $this->institutionId, $targetSessionId))
                ->assertAndLockSeat($technologyId, $targetSessionId, null, false, null, '', $studentId, $targetClass);
        }

        $classStmt = $this->conn->prepare('SELECT id FROM academic_classes WHERE institution_id = ? AND class_name = ? AND is_active = 1 LIMIT 1');
        if (!$classStmt) throw new RuntimeException('Failed to prepare target class resolution.');
        $classStmt->bind_param('is', $this->institutionId, $targetClass);
        $classStmt->execute();
        $academicClassId = (int)($classStmt->get_result()->fetch_assoc()['id'] ?? 0);
        $classStmt->close();
        if ($academicClassId <= 0) throw new DomainException('The target class is not active.');

        $sourceAfter = $actionType === 'readmit' ? 're_admitted' : 'transferred';
        $close = $this->conn->prepare("UPDATE student_admissions SET status = ?, updated_by_user_id = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND institution_id = ? AND status = ?");
        if (!$close) throw new RuntimeException('Failed to prepare source admission transition.');
        $sourceId = (int)$source['id'];
        $close->bind_param('siiis', $sourceAfter, $actorUserId, $sourceId, $this->institutionId, $sourceStatus);
        if (!$close->execute() || $close->affected_rows !== 1) {
            $close->close();
            throw new RuntimeException('The source admission changed concurrently.');
        }
        $close->close();

        $legacyKey = $actionType . ':' . $studentId . ':' . $targetSessionId;
        $remarks = ucfirst($admissionType) . ' via Promotion Management';
        $ins = $this->conn->prepare("
            INSERT INTO student_admissions (
                institution_id, student_id, roll_number, admission_form_no,
                academic_session_id, department_id, technology_id, academic_class_id,
                class_name, section, admission_type, shift, status,
                admission_date, concession_type, legacy_source, legacy_import_key,
                remarks, created_by_user_id, updated_by_user_id
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', CURDATE(), 'None', 'promotion_management', ?, ?, ?, ?)
        ");
        if (!$ins) {
            throw new RuntimeException('Failed to prepare target admission insert: ' . $this->conn->error);
        }
        $ins->bind_param(
            "iissiiiissssssii",
            $this->institutionId,
            $studentId,
            $rollNo,
            $admissionFormNo,
            $targetSessionId,
            $departmentId,
            $technologyId,
            $academicClassId,
            $targetClass,
            $targetSection,
            $admissionType,
            $shift,
            $legacyKey,
            $remarks,
            $actorUserId,
            $actorUserId
        );
        if (!$ins->execute()) {
            $error = $ins->error;
            $ins->close();
            throw new RuntimeException('Failed to create target admission. ' . $error);
        }
        $targetAdmissionId = (int)$ins->insert_id;
        $ins->close();

        $today = (new DateTimeImmutable('now', $this->timezone))->format('Y-m-d');
        $history = $this->conn->prepare("
            INSERT INTO student_admission_status_history
                (institution_id, student_id, admission_id, action_type, status_before, status_after,
                 effective_date, reason, remarks, new_session_id, changed_by_user_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        if (!$history) throw new RuntimeException('Failed to prepare promotion lifecycle history.');
        $actionLabel = $actionType === 'readmit' ? 're_admit' : 'promote';
        $reason = ucfirst($actionType) . ' via Promotion Management';
        $remarksText = "Created target admission {$targetAdmissionId}";
        $history->bind_param('iiissssssii', $this->institutionId, $studentId, $sourceId, $actionLabel, $sourceStatus, $sourceAfter, $today, $reason, $remarksText, $targetSessionId, $actorUserId);
        if (!$history->execute()) {
            $error = $history->error;
            $history->close();
            throw new RuntimeException('Failed to record promotion lifecycle history. ' . $error);
        }
        $history->close();
    }

    /**
     * Get Promotion History Logs
     */
    public function getPromotionHistory(int $limit = 100, ?array $userTechIds = [], bool $isRestrictedRole = false): array {
        // Fail-closed: restricted role with no assigned programs has no history access
        if ($isRestrictedRole && empty($userTechIds)) {
            return [];
        }

        $limit = max(1, min(500, $limit));
        $params = [$this->institutionId];
        $types = "i";

        $sql = "
            SELECT 
                h.id,
                h.student_id,
                h.from_class,
                h.from_section,
                h.to_class,
                h.to_section,
                h.action_type,
                h.session_id,
                h.technology_id,
                h.promotion_date,
                h.promoted_by,
                s.name AS student_name,
                s.roll_no,
                ses.name AS session_name,
                u.email AS promoted_by_email,
                u.name AS promoted_by_name
            FROM student_promotion_history h
            LEFT JOIN students s ON h.student_id = s.id AND s.institution_id = h.institution_id
            LEFT JOIN academic_sessions ses ON h.session_id = ses.id AND ses.institution_id = h.institution_id
            LEFT JOIN users u ON h.promoted_by = u.id AND u.institution_id = h.institution_id
            WHERE h.institution_id = ?
        ";

        if ($isRestrictedRole && !empty($userTechIds)) {
            $techPh = implode(',', array_fill(0, count($userTechIds), '?'));
            $sql .= " AND COALESCE(h.technology_id, s.technology_id) IN ($techPh)";
            $params = array_merge($params, $userTechIds);
            $types .= str_repeat('i', count($userTechIds));
        }

        $sql .= " ORDER BY h.promotion_date DESC, h.id DESC LIMIT ?";
        $params[] = $limit;
        $types .= "i";

        $stmt = $this->conn->prepare($sql);
        if (!$stmt) return [];

        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        $history = [];
        while ($row = $res->fetch_assoc()) {
            $history[] = [
                'id' => (int)$row['id'],
                'student_id' => (int)$row['student_id'],
                'student_name' => (!empty($row['student_name'])) ? (string)$row['student_name'] : 'Deleted Student',
                'roll_no' => (!empty($row['roll_no'])) ? (string)$row['roll_no'] : '-',
                'from_class' => (string)($row['from_class'] ?? '-'),
                'from_section' => (string)($row['from_section'] ?? ''),
                'to_class' => (string)($row['to_class'] ?? '-'),
                'to_section' => (string)($row['to_section'] ?? ''),
                'action_type' => (string)($row['action_type'] ?? 'promote'),
                'session_id' => $row['session_id'] !== null ? (int)$row['session_id'] : null,
                'technology_id' => $row['technology_id'] !== null ? (int)$row['technology_id'] : null,
                'session_name' => (string)($row['session_name'] ?? 'N/A'),
                'promotion_date' => (string)($row['promotion_date'] ?? ''),
                'promoted_by' => (string)($row['promoted_by_name'] ?? ($row['promoted_by_email'] ?? 'System'))
            ];
        }
        $stmt->close();
        return $history;
    }
}
