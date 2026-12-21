<?php
/**
 * ScholarAIMS - Staff & Personnel Service
 * Handles staff member lifecycle, plan limit enforcement, role permission matrices,
 * credentials management, and MIME-safe avatar processing.
 */

if (!defined('CSP_NONCE') && !defined('MYSQLI_STORE_RESULT')) {
    // Basic protection against direct execution
}

require_once(__DIR__ . '/security.php');
require_once(__DIR__ . '/email_service.php');
require_once(__DIR__ . '/StaffPasswordTokenService.php');
require_once(__DIR__ . '/FeeService.php');
require_once(__DIR__ . '/DesignationService.php');
require_once(__DIR__ . '/RolePermissionCatalog.php');
require_once(__DIR__ . '/RoleService.php');

class StaffService {
    private mysqli $conn;

    public const FULL_MODULES_LIST = RolePermissionCatalog::MODULES;
    public const PERMISSION_CATEGORIES = RolePermissionCatalog::CATEGORIES;

    public const BASE_ROLES = [
        'admin'       => 'Administrator',
        'staff'       => 'General Staff',
        'teacher'     => 'Teacher / Faculty',
        'hod'         => 'Head of Department (HOD)',
        'coordinator' => 'Coordinator',
        'accountant'  => 'Accountant',
        'operator'    => 'Operator',
        'admission_officer' => 'Admissions Officer',
        'admissions_hod' => 'Head of Admissions',
        'finance_hod' => 'Head of Finance',
        'other'       => 'Other / External'
    ];

    public function __construct(mysqli $conn) {
        $this->conn = $conn;
    }

    public static function roleRank(string $role): int {
        return match (strtolower(trim($role))) {
            'super_admin' => 3,
            'admin', 'owner' => 2,
            default => 1,
        };
    }

    public static function canManageProfile(string $callerRole, string $targetRole, string $lockLevel = 'none'): bool {
        $callerRank = self::roleRank($callerRole);
        $targetRole = strtolower(trim($targetRole));
        $lockRank = match (strtolower(trim($lockLevel))) {
            'super_admin' => 3,
            'admin' => 2,
            default => 1,
        };

        if (in_array($targetRole, ['super_admin', 'owner', 'student'], true)) return false;
        if ($targetRole === 'admin' && $callerRank < 3) return false;
        return $callerRank >= $lockRank;
    }

    private function getManageableProfile(int $institutionId, int $staffId, string $callerRole): ?array {
        $stmt = $this->conn->prepare("SELECT * FROM users WHERE id = ? AND institution_id = ? LIMIT 1");
        $stmt->bind_param('ii', $staffId, $institutionId);
        $stmt->execute();
        $staff = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();

        if (!$staff || !self::canManageProfile($callerRole, (string)$staff['role'], (string)($staff['profile_lock_level'] ?? 'none'))) {
            return null;
        }
        return $staff;
    }

    /**
     * SQL condition fragment to restrict user rows to active staff members.
     *
     * @param string $prefix Table alias prefix, e.g. 'u' or empty string
     * @return string
     */
    public static function activeStaffWhereClause(string $prefix = 'u'): string {
        $col = $prefix !== '' ? rtrim($prefix, '.') . '.staff_status' : 'staff_status';
        return "$col = 'active'";
    }

    /**
     * Get staff list, metrics, departments tree, roles, and pagination data
     */
    public function getStaffOverview(int $institutionId, array $filters = [], int $page = 1, int $limit = 20, bool $includeAdministrators = false): array {
        $page = max(1, $page);
        $offset = ($page - 1) * $limit;

        $roleFilter        = $filters['role'] ?? '';
        $deptFilter        = $filters['dept'] ?? '';
        $staffDepartmentFilter = (int)($filters['staff_department'] ?? 0);
        $designationFilter = trim((string)($filters['designation'] ?? ''));
        $statusFilter      = strtolower(trim((string)($filters['status'] ?? 'active')));
        $search            = $filters['search'] ?? '';
        $sortBy            = $filters['sort'] ?? 'u.created_at';
        $sortOrder         = strtoupper($filters['order'] ?? 'DESC') === 'ASC' ? 'ASC' : 'DESC';

        $allowedSort = ['u.name', 'u.role', 'd.name', 'u.designation', 'u.created_at'];
        if (!in_array($sortBy, $allowedSort)) $sortBy = 'u.created_at';

        // Plan limits
        $planDetails = $this->getInstitutionPlanDetails($institutionId);
        $staffLimit = $planDetails['limit'];
        $isPro = $planDetails['is_pro'];

        // Total staff count for limit check (active + inactive count against staff limits, left staff do not)
        $countStmt = $this->conn->prepare("SELECT COUNT(*) as count FROM users WHERE institution_id = ? AND role NOT IN ('super_admin', 'admin', 'owner', 'student') AND staff_status != 'left'");
        $countStmt->bind_param("i", $institutionId);
        $countStmt->execute();
        $currentStaffCount = (int)($countStmt->get_result()->fetch_assoc()['count'] ?? 0);
        $countStmt->close();

        $canAddMore = ($currentStaffCount < $staffLimit);

        // Build filtered query
        $visibleRolesClause = $includeAdministrators
            ? "u.role NOT IN ('super_admin', 'owner', 'student')"
            : "u.role NOT IN ('super_admin', 'admin', 'owner', 'student')";
        $whereClauses = ["u.institution_id = ?", $visibleRolesClause];
        $params = [$institutionId];
        $types = "i";

        // Staff lifecycle status filter: default to 'active' only
        if ($statusFilter === 'all') {
            // No status clause
        } elseif ($statusFilter === 'inactive') {
            $whereClauses[] = "u.staff_status = 'inactive'";
        } elseif ($statusFilter === 'left') {
            $whereClauses[] = "u.staff_status = 'left'";
        } else {
            // Default active
            $whereClauses[] = "(u.staff_status = 'active' OR u.staff_status IS NULL)";
            $statusFilter = 'active';
        }

        if ($roleFilter) {
            $whereClauses[] = "u.role = ?";
            $params[] = $roleFilter;
            $types .= "s";
        }
        if ($staffDepartmentFilter > 0) {
            $whereClauses[] = "u.staff_department_id = ?";
            $params[] = $staffDepartmentFilter;
            $types .= "i";
        }
        if ($deptFilter !== '' && $deptFilter !== null) {
            $parts = preg_split('/[_|]/', (string)$deptFilter);
            $dId = !empty($parts[0]) ? (int)$parts[0] : 0;
            $tId = !empty($parts[1]) ? (int)$parts[1] : 0;

            if ($dId > 0 && $tId > 0) {
                $whereClauses[] = "(u.department_id = ? AND EXISTS (SELECT 1 FROM user_technologies ut_f WHERE ut_f.user_id = u.id AND ut_f.technology_id = ?))";
                $params[] = $dId;
                $params[] = $tId;
                $types .= "ii";
            } elseif ($dId > 0) {
                $whereClauses[] = "u.department_id = ?";
                $params[] = $dId;
                $types .= "i";
            } elseif ($tId > 0) {
                $whereClauses[] = "EXISTS (SELECT 1 FROM user_technologies ut_f WHERE ut_f.user_id = u.id AND ut_f.technology_id = ?)";
                $params[] = $tId;
                $types .= "i";
            }
        }
        if ($designationFilter !== '') {
            $designationKey = DesignationService::getNormalizedKey($designationFilter);
            $whereClauses[] = "(LOWER(TRIM(u.designation)) = ? OR LOWER(REPLACE(REPLACE(TRIM(u.designation), '   ', ' '), '  ', ' ')) = ?)";
            $params[] = $designationKey;
            $params[] = $designationKey;
            $types .= "ss";
        }
        if ($search) {
            $whereClauses[] = "(u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR u.designation LIKE ?)";
            $likeSearch = "%$search%";
            array_push($params, $likeSearch, $likeSearch, $likeSearch, $likeSearch);
            $types .= "ssss";
        }

        $whereSql = implode(" AND ", $whereClauses);

        // Count filtered total
        $countFilterStmt = $this->conn->prepare("SELECT COUNT(DISTINCT u.id) as c FROM users u LEFT JOIN departments d ON u.department_id = d.id AND d.institution_id = u.institution_id WHERE $whereSql");
        $countFilterStmt->bind_param($types, ...$params);
        $countFilterStmt->execute();
        $totalRecords = (int)($countFilterStmt->get_result()->fetch_assoc()['c'] ?? 0);
        $countFilterStmt->close();

        $totalPages = ceil($totalRecords / $limit);

        // Fetch staff records
        $staffSql = "SELECT u.id, u.name, u.email, u.phone, u.role, u.designation, u.employment_type, u.staff_status, u.created_at, u.blocked, u.profile_photo, u.profile_lock_level, u.profile_locked_by, u.profile_locked_at, u.profile_lock_reason, u.staff_department_id, sd.name AS organizational_department_name, d.name as department_name, GROUP_CONCAT(DISTINCT t.name SEPARATOR ', ') as technology_names FROM users u LEFT JOIN staff_departments sd ON sd.id = u.staff_department_id AND sd.institution_id = u.institution_id LEFT JOIN departments d ON u.department_id = d.id AND d.institution_id = u.institution_id LEFT JOIN user_technologies ut ON u.id = ut.user_id LEFT JOIN technologies t ON ut.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = u.institution_id) WHERE $whereSql GROUP BY u.id ORDER BY $sortBy $sortOrder LIMIT ? OFFSET ?";
        $typesStaff = $types . "ii";
        $paramsStaff = array_merge($params, [$limit, $offset]);

        $staffStmt = $this->conn->prepare($staffSql);
        $staffStmt->bind_param($typesStaff, ...$paramsStaff);
        $staffStmt->execute();
        $staffRes = $staffStmt->get_result();
        $staffMembers = [];
        while ($row = $staffRes->fetch_assoc()) {
            $staffMembers[] = $row;
        }
        $staffStmt->close();

        // Ensure status filter is updated in returned filters
        $filters['status'] = $statusFilter;

        // Departments Tree
        $departmentsTree = $this->getDepartmentsTree($institutionId);
        $staffDepartments = $this->getStaffDepartments($institutionId);

        // Dynamic Roles
        $dynamicRoles = $this->getDynamicRoles($institutionId);
        $filterCounts = $this->getStaffFilterCounts($institutionId, $filters, $includeAdministrators);

        return [
            'staff_members'       => $staffMembers,
            'total_records'       => $totalRecords,
            'total_pages'         => $totalPages,
            'current_page'        => $page,
            'limit'               => $limit,
            'current_staff_count' => $currentStaffCount,
            'staff_limit'         => $staffLimit,
            'can_add_more'        => $canAddMore,
            'is_pro'              => $isPro,
            'departments_tree'          => $departmentsTree,
            'staff_departments'         => $staffDepartments,
            'dynamic_roles'             => $dynamicRoles,
            'filter_counts'             => $filterCounts,
            'role_default_designations' => $this->getRoleDefaultDesignations($institutionId),
            'available_designations'    => $this->getAvailableDesignations($institutionId),
            'designation_master_list'   => $this->getDesignationMasterList($institutionId),
            'full_modules_list'         => self::FULL_MODULES_LIST,
            'permission_categories'     => self::assignableCategories($_SESSION['role'] ?? '', (array)($_SESSION['permissions'] ?? [])),
            'filters'                   => [
                'role'        => $roleFilter,
                'dept'        => $deptFilter,
                'staff_department' => $staffDepartmentFilter,
                'designation' => $designationFilter,
                'status'      => $statusFilter,
                'search'      => $search,
                'sort'        => $sortBy,
                'order'       => $sortOrder
            ]
        ];
    }

    private function buildStaffFilterWhere(int $institutionId, array $filters, string $exclude = '', bool $includeAdministrators = false): array {
        $visibleRolesClause = $includeAdministrators
            ? "u.role NOT IN ('super_admin', 'owner', 'student')"
            : "u.role NOT IN ('super_admin', 'admin', 'owner', 'student')";
        $whereClauses = ["u.institution_id = ?", $visibleRolesClause];
        $params = [$institutionId];
        $types = "i";

        $roleFilter = $filters['role'] ?? '';
        $deptFilter = $filters['dept'] ?? '';
        $staffDepartmentFilter = (int)($filters['staff_department'] ?? 0);
        $designationFilter = trim((string)($filters['designation'] ?? ''));
        $statusFilter = strtolower(trim((string)($filters['status'] ?? 'active')));
        $search = $filters['search'] ?? '';

        if ($exclude !== 'status') {
            if ($statusFilter === 'inactive') {
                $whereClauses[] = "u.staff_status = 'inactive'";
            } elseif ($statusFilter === 'left') {
                $whereClauses[] = "u.staff_status = 'left'";
            } elseif ($statusFilter !== 'all') {
                $whereClauses[] = "(u.staff_status = 'active' OR u.staff_status IS NULL)";
            }
        }

        if ($exclude !== 'role' && $roleFilter) {
            $whereClauses[] = "u.role = ?";
            $params[] = $roleFilter;
            $types .= "s";
        }

        if ($exclude !== 'staff_department' && $staffDepartmentFilter > 0) {
            $whereClauses[] = "u.staff_department_id = ?";
            $params[] = $staffDepartmentFilter;
            $types .= "i";
        }

        if ($exclude !== 'dept' && $deptFilter !== '' && $deptFilter !== null) {
            $parts = preg_split('/[_|]/', (string)$deptFilter);
            $dId = !empty($parts[0]) ? (int)$parts[0] : 0;
            $tId = !empty($parts[1]) ? (int)$parts[1] : 0;

            if ($dId > 0 && $tId > 0) {
                $whereClauses[] = "(u.department_id = ? AND EXISTS (SELECT 1 FROM user_technologies ut_f WHERE ut_f.user_id = u.id AND ut_f.technology_id = ?))";
                $params[] = $dId;
                $params[] = $tId;
                $types .= "ii";
            } elseif ($dId > 0) {
                $whereClauses[] = "u.department_id = ?";
                $params[] = $dId;
                $types .= "i";
            } elseif ($tId > 0) {
                $whereClauses[] = "EXISTS (SELECT 1 FROM user_technologies ut_f WHERE ut_f.user_id = u.id AND ut_f.technology_id = ?)";
                $params[] = $tId;
                $types .= "i";
            }
        }

        if ($exclude !== 'designation' && $designationFilter !== '') {
            $designationKey = DesignationService::getNormalizedKey($designationFilter);
            $whereClauses[] = "(LOWER(TRIM(u.designation)) = ? OR LOWER(REPLACE(REPLACE(TRIM(u.designation), '   ', ' '), '  ', ' ')) = ?)";
            $params[] = $designationKey;
            $params[] = $designationKey;
            $types .= "ss";
        }

        if ($search) {
            $whereClauses[] = "(u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR u.designation LIKE ?)";
            $likeSearch = "%$search%";
            array_push($params, $likeSearch, $likeSearch, $likeSearch, $likeSearch);
            $types .= "ssss";
        }

        return [implode(" AND ", $whereClauses), $types, $params];
    }

    private function countStaffForFilters(int $institutionId, array $filters, string $exclude = '', bool $includeAdministrators = false): int {
        [$whereSql, $types, $params] = $this->buildStaffFilterWhere($institutionId, $filters, $exclude, $includeAdministrators);
        $stmt = $this->conn->prepare("SELECT COUNT(DISTINCT u.id) AS c FROM users u WHERE $whereSql");
        if (!$stmt) return 0;

        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $count = (int)($stmt->get_result()->fetch_assoc()['c'] ?? 0);
        $stmt->close();
        return $count;
    }

    private function getGroupedStaffCounts(int $institutionId, array $filters, string $exclude, string $select, string $groupBy, string $join = '', bool $includeAdministrators = false): array {
        [$whereSql, $types, $params] = $this->buildStaffFilterWhere($institutionId, $filters, $exclude, $includeAdministrators);
        $stmt = $this->conn->prepare("SELECT $select AS k, COUNT(DISTINCT u.id) AS c FROM users u $join WHERE $whereSql GROUP BY $groupBy");
        if (!$stmt) return [];

        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        $counts = [];
        while ($row = $res->fetch_assoc()) {
            $key = (string)($row['k'] ?? '');
            if ($key !== '') {
                $counts[$key] = (int)($row['c'] ?? 0);
            }
        }
        $stmt->close();
        return $counts;
    }

    private function getStaffFilterCounts(int $institutionId, array $filters, bool $includeAdministrators = false): array {
        // Search narrows rows only; it must not reshape the independent filter controls.
        unset($filters['search']);

        $statusCounts = [
            'all' => $this->countStaffForFilters($institutionId, array_merge($filters, ['status' => 'all']), '', $includeAdministrators),
            'active' => $this->countStaffForFilters($institutionId, array_merge($filters, ['status' => 'active']), '', $includeAdministrators),
            'inactive' => $this->countStaffForFilters($institutionId, array_merge($filters, ['status' => 'inactive']), '', $includeAdministrators),
            'left' => $this->countStaffForFilters($institutionId, array_merge($filters, ['status' => 'left']), '', $includeAdministrators),
        ];

        $roleCounts = $this->getGroupedStaffCounts($institutionId, $filters, 'role', 'u.role', 'u.role', '', $includeAdministrators);
        $staffDepartmentCounts = $this->getGroupedStaffCounts($institutionId, $filters, 'staff_department', 'u.staff_department_id', 'u.staff_department_id', '', $includeAdministrators);
        $deptCounts = $this->getGroupedStaffCounts($institutionId, $filters, 'dept', 'u.department_id', 'u.department_id', '', $includeAdministrators);
        $techCounts = $this->getGroupedStaffCounts(
            $institutionId,
            $filters,
            'dept',
            "CONCAT(u.department_id, '_', ut_count.technology_id)",
            "u.department_id, ut_count.technology_id",
            "INNER JOIN user_technologies ut_count ON ut_count.user_id = u.id",
            $includeAdministrators
        );
        $designationCounts = $this->getGroupedStaffCounts(
            $institutionId,
            $filters,
            'designation',
            "LOWER(REPLACE(REPLACE(TRIM(u.designation), '   ', ' '), '  ', ' '))",
            "LOWER(REPLACE(REPLACE(TRIM(u.designation), '   ', ' '), '  ', ' '))",
            '',
            $includeAdministrators
        );

        return [
            'status' => $statusCounts,
            'role' => ['all' => $this->countStaffForFilters($institutionId, $filters, 'role', $includeAdministrators)] + $roleCounts,
            'staff_department' => ['all' => $this->countStaffForFilters($institutionId, $filters, 'staff_department', $includeAdministrators)] + $staffDepartmentCounts,
            'dept' => ['all' => $this->countStaffForFilters($institutionId, $filters, 'dept', $includeAdministrators)] + $deptCounts,
            'tech' => $techCounts,
            'designation' => ['all' => $this->countStaffForFilters($institutionId, $filters, 'designation', $includeAdministrators)] + $designationCounts,
        ];
    }

    /**
     * Create new staff user account
     */
    public function createStaff(int $institutionId, array $data, ?array $files, string $userEmail, array $institution, string $callerRole = 'admin'): array {
        $planDetails = $this->getInstitutionPlanDetails($institutionId);

        // Count staff (active + inactive count against staff limits, left staff do not)
        $countStmt = $this->conn->prepare("SELECT COUNT(*) as count FROM users WHERE institution_id = ? AND role NOT IN ('super_admin', 'admin', 'owner', 'student') AND staff_status != 'left'");
        $countStmt->bind_param("i", $institutionId);
        $countStmt->execute();
        $currentCount = (int)($countStmt->get_result()->fetch_assoc()['count'] ?? 0);
        $countStmt->close();

        if ($currentCount >= $planDetails['limit']) {
            return ['success' => false, 'message' => "Staff member limit reached for your plan ({$planDetails['limit']}). Please upgrade."];
        }

        $name           = trim($data['name'] ?? '');
        $email          = trim(strtolower($data['email'] ?? ''));
        $username       = strtolower(trim((string)($data['username'] ?? '')));
        if ($username === '' && strpos($email, '@') !== false) {
            $username = preg_replace('/[^a-z0-9._-]+/', '.', strstr($email, '@', true));
            $username = trim((string)$username, '.-_');
        }
        $role           = strtolower(trim($data['role'] ?? 'staff'));
        $phone          = trim($data['phone'] ?? '');
        $staffDepartmentId = (int)($data['staff_department_id'] ?? 0);
        $departmentTech = $data['department_tech'] ?? '';
        $designation    = trim($data['designation'] ?? '');
        if ($designation === '') {
            $roleDefaults = $this->getRoleDefaultDesignations($institutionId);
            $designation = $roleDefaults[$role] ?? (!empty($role) ? ucfirst(str_replace('_', ' ', $role)) : '');
        }
        $designation = DesignationService::cleanName($designation);
        if ($designation !== '') {
            $resolved = DesignationService::findOrCreate($this->conn, $institutionId, $designation, $role, 'manual');
            if (!empty($resolved['success']) && !empty($resolved['name'])) {
                $designation = $resolved['name'];
            }
        }
        $employmentType = $this->normalizeEmploymentType($data['employment_type'] ?? '');
        $baseSalary     = !empty($data['base_salary']) ? (float)$data['base_salary'] : 0.00;
        $joiningDate    = !empty($data['joining_date']) ? $data['joining_date'] : date('Y-m-d');
        $cnic           = trim($data['cnic'] ?? '');
        $dob            = !empty($data['dob']) ? $data['dob'] : null;
        $gender         = $this->normalizeGender($data['gender'] ?? '');
        $bankAccount    = trim($data['bank_account'] ?? '');
        $emergency      = trim($data['emergency_contact'] ?? '');
        $address        = trim($data['address'] ?? '');
        $qualifications = trim($data['qualifications'] ?? '');
        $subjects       = trim($data['subjects'] ?? '');

        if (empty($name) || empty($email) || empty($username) || empty($role)) {
            return ['success' => false, 'message' => 'Please fill in all required fields (Name, Email, Username, Role).'];
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Invalid email address format.'];
        }

        if (!preg_match('/^[a-z0-9._-]{3,50}$/', $username)) {
            return ['success' => false, 'message' => 'Username must be 3-50 characters and use only letters, numbers, dots, underscores, or hyphens.'];
        }

        if (!$this->isAssignableStaffRole($institutionId, $role, $callerRole)) {
            return ['success' => false, 'message' => 'Invalid staff role.'];
        }

        $staffDepartment = $this->resolveStaffDepartmentId($institutionId, $staffDepartmentId);
        if (!$staffDepartment['valid']) {
            return ['success' => false, 'message' => $staffDepartment['message']];
        }
        $staffDepartmentId = $staffDepartment['staff_department_id'];

        // Email uniqueness check
        $checkStmt = $this->conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $checkStmt->bind_param("s", $email);
        $checkStmt->execute();
        if ($checkStmt->get_result()->num_rows > 0) {
            $checkStmt->close();
            return ['success' => false, 'message' => 'A user with this email address already exists.'];
        }
        $checkStmt->close();

        $checkStmt = $this->conn->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
        $checkStmt->bind_param("s", $username);
        $checkStmt->execute();
        if ($checkStmt->get_result()->num_rows > 0) {
            $checkStmt->close();
            return ['success' => false, 'message' => 'This username is already in use.'];
        }
        $checkStmt->close();

        $deptRes = $this->resolveDepartmentId($institutionId, $departmentTech);
        if (!$deptRes['valid']) {
            return ['success' => false, 'message' => $deptRes['message']];
        }
        $deptId = $deptRes['department_id'];

        // Store a random placeholder password; staff set their own password through a one-time link.
        $hashedPassword = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);

        // Photo upload processing
        $profilePhoto = null;
        if ($files && isset($files['profile_photo']) && $files['profile_photo']['error'] === UPLOAD_ERR_OK) {
            $uploadRes = $this->processAvatarUpload($files['profile_photo']);
            if (!$uploadRes['valid']) {
                return ['success' => false, 'message' => $uploadRes['error']];
            }
            $profilePhoto = $uploadRes['filename'];
        }

        $sanitizedPerms = null;
        if (array_key_exists('permissions', $data) && is_array($data['permissions'])) {
            $sanitizedPerms = $this->sanitizePermissions($data['permissions'], array_keys(self::FULL_MODULES_LIST), $_SESSION['role'] ?? '');
        }

        $staffStatus = strtolower(trim($data['staff_status'] ?? 'active'));
        if (!in_array($staffStatus, ['active', 'inactive', 'left'], true)) {
            $staffStatus = 'active';
        }
        $blocked = ($staffStatus === 'active') ? 0 : 1;

        $this->conn->begin_transaction();
        $stmt = $this->conn->prepare("INSERT INTO users (institution_id, name, email, username, password, role, phone, department_id, designation, employment_type, staff_status, blocked, base_salary, joining_date, cnic, dob, gender, bank_account, emergency_contact, address, qualifications, subjects, profile_photo, permissions, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
        $stmt->bind_param("issssssisssidsssssssssss",
            $institutionId, $name, $email, $username, $hashedPassword, $role, $phone,
            $deptId, $designation, $employmentType, $staffStatus, $blocked, $baseSalary, $joiningDate,
            $cnic, $dob, $gender, $bankAccount, $emergency, $address, $qualifications,
            $subjects, $profilePhoto, $sanitizedPerms
        );

        if ($stmt->execute()) {
            $newUserId = $stmt->insert_id;
            $stmt->close();

            $orgStmt = $this->conn->prepare("UPDATE users SET staff_department_id = ? WHERE id = ? AND institution_id = ?");
            $orgStmt->bind_param('iii', $staffDepartmentId, $newUserId, $institutionId);
            if (!$orgStmt->execute()) {
                $error = $orgStmt->error;
                $orgStmt->close();
                $this->conn->rollback();
                $this->removeAvatarFile($profilePhoto);
                return ['success' => false, 'message' => 'Unable to assign the organizational department: ' . $error];
            }
            $orgStmt->close();

            // Technologies (validate against current institution departments)
            $techIds = $data['technology_ids'] ?? [];
            if (!empty($techIds) && is_array($techIds)) {
                if (!empty($deptId)) {
                    $techStmt = $this->conn->prepare("INSERT INTO user_technologies (user_id, technology_id) SELECT ?, t.id FROM technologies t JOIN departments d ON t.dept_id = d.id AND t.archived_at IS NULL AND d.archived_at IS NULL WHERE t.id = ? AND t.dept_id = ? AND d.institution_id = ?");
                    foreach ($techIds as $tId) {
                        $tId = (int)$tId;
                        if ($tId > 0 && $techStmt) {
                            $techStmt->bind_param("iiii", $newUserId, $tId, $deptId, $institutionId);
                            $techStmt->execute();
                        }
                    }
                } else {
                    $techStmt = $this->conn->prepare("INSERT INTO user_technologies (user_id, technology_id) SELECT ?, t.id FROM technologies t JOIN departments d ON t.dept_id = d.id AND t.archived_at IS NULL AND d.archived_at IS NULL WHERE t.id = ? AND d.institution_id = ?");
                    foreach ($techIds as $tId) {
                        $tId = (int)$tId;
                        if ($tId > 0 && $techStmt) {
                            $techStmt->bind_param("iii", $newUserId, $tId, $institutionId);
                            $techStmt->execute();
                        }
                    }
                }
                if ($techStmt) {
                    $techStmt->close();
                }
            }

            $emailDelivery = EmailService::stageSecureIntentResult($institutionId, $email, 'staff_credentials', $newUserId);
            if (($emailDelivery['status'] ?? '') === 'failed') {
                $this->conn->rollback();
                $this->removeAvatarFile($profilePhoto);
                return ['success' => false, 'message' => 'Staff account email could not be staged. Please try again.'];
            }
            $this->conn->commit();
            try {
                $emailDelivery = EmailService::dispatchStagedResult($institutionId, $emailDelivery);
            } catch (Throwable $e) {
                error_log('Staff setup intent dispatch failed after commit: ' . $e->getMessage());
            }

            logAdminAction($this->conn, $institutionId, $userEmail, "STAFF_CREATED", "Created staff account for $name ($email) with role $role");

            return [
                'success'    => true,
                'message'    => 'Staff member added successfully!',
                'email_sent' => in_array(($emailDelivery['status'] ?? ''), ['provider_accepted', 'delivered'], true),
                'email_delivery' => $emailDelivery,
                'user_id'    => $newUserId,
                'username'   => $username
            ];
        } else {
            $err = $stmt->error;
            $stmt->close();
            $this->conn->rollback();
            $this->removeAvatarFile($profilePhoto);
            return ['success' => false, 'message' => 'Failed to create staff member: ' . $err];
        }
    }

    /**
     * Update existing staff details
     */
    public function updateStaff(int $institutionId, array $data, ?array $files, string $userEmail, string $callerRole = 'admin'): array {
        $staffId = (int)($data['id'] ?? 0);
        if ($staffId <= 0) return ['success' => false, 'message' => 'Invalid staff member specified.'];

        $currUser = $this->getManageableProfile($institutionId, $staffId, $callerRole);

        if (!$currUser) {
            return ['success' => false, 'message' => 'Staff member not found or access restricted.'];
        }

        $name           = trim($data['name'] ?? '');
        $email          = trim(strtolower($data['email'] ?? ''));
        $username       = strtolower(trim((string)($data['username'] ?? ($currUser['username'] ?? ''))));
        $role           = strtolower(trim($data['role'] ?? $currUser['role']));
        if ($role !== strtolower(trim($currUser['role'])) && !checkPermission('staff_access')) {
            return ['success' => false, 'message' => 'Assign staff roles permission required.'];
        }
        $phone          = trim($data['phone'] ?? '');
        $staffDepartmentId = array_key_exists('staff_department_id', $data)
            ? (int)$data['staff_department_id']
            : (int)($currUser['staff_department_id'] ?? 0);
        $departmentTech = $data['department_tech'] ?? '';
        $designation    = trim($data['designation'] ?? '');
        if ($designation === '') {
            $roleDefaults = $this->getRoleDefaultDesignations($institutionId);
            $designation = $roleDefaults[$role] ?? (!empty($role) ? ucfirst(str_replace('_', ' ', $role)) : '');
        }
        $designation = DesignationService::cleanName($designation);
        if ($designation !== '') {
            $resolved = DesignationService::findOrCreate($this->conn, $institutionId, $designation, $role, 'manual');
            if (!empty($resolved['success']) && !empty($resolved['name'])) {
                $designation = $resolved['name'];
            }
        }
        $employmentType = $this->normalizeEmploymentType($data['employment_type'] ?? '');
        $baseSalary     = checkPermission('payroll_config') && checkPermission('payroll')
            ? (float)($data['base_salary'] ?? $currUser['base_salary']) : $currUser['base_salary'];
        $joiningDate    = !empty($data['joining_date']) ? $data['joining_date'] : $currUser['joining_date'];
        $cnic           = trim($data['cnic'] ?? '');
        $dob            = !empty($data['dob']) ? $data['dob'] : null;
        $gender         = $this->normalizeGender($data['gender'] ?? '');
        $bankAccount    = trim($data['bank_account'] ?? '');
        $emergency      = trim($data['emergency_contact'] ?? '');
        $address        = trim($data['address'] ?? '');
        $qualifications = trim($data['qualifications'] ?? '');
        $subjects       = trim($data['subjects'] ?? '');

        if (empty($name) || empty($email) || empty($username)) {
            return ['success' => false, 'message' => 'Name, Email, and Username are required.'];
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Invalid email address format.'];
        }

        if (!preg_match('/^[a-z0-9._-]{3,50}$/', $username)) {
            return ['success' => false, 'message' => 'Username must be 3-50 characters and use only letters, numbers, dots, underscores, or hyphens.'];
        }

        if (!$this->isAssignableStaffRole($institutionId, $role, $callerRole)) {
            return ['success' => false, 'message' => 'Invalid staff role.'];
        }

        $staffDepartment = $this->resolveStaffDepartmentId($institutionId, $staffDepartmentId);
        if (!$staffDepartment['valid']) {
            return ['success' => false, 'message' => $staffDepartment['message']];
        }
        $staffDepartmentId = $staffDepartment['staff_department_id'];

        // Email uniqueness
        if ($email !== $currUser['email']) {
            $stmtE = $this->conn->prepare("SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1");
            $stmtE->bind_param("si", $email, $staffId);
            $stmtE->execute();
            if ($stmtE->get_result()->num_rows > 0) {
                $stmtE->close();
                return ['success' => false, 'message' => 'Another user already uses this email address.'];
            }
            $stmtE->close();
        }

        if (!empty($departmentTech)) {
            $deptRes = $this->resolveDepartmentId($institutionId, $departmentTech);
            if (!$deptRes['valid']) {
                return ['success' => false, 'message' => $deptRes['message']];
            }
            $deptId = $deptRes['department_id'];
        } elseif (!array_key_exists('department_tech', $data)) {
            // Preserve existing department if field is omitted entirely from update payload
            $deptId = !empty($currUser['department_id']) ? (int)$currUser['department_id'] : null;
        } else {
            $deptId = null;
        }

        if ($username !== ($currUser['username'] ?? '')) {
            $stmtU = $this->conn->prepare("SELECT id FROM users WHERE username = ? AND id != ? LIMIT 1");
            $stmtU->bind_param("si", $username, $staffId);
            $stmtU->execute();
            if ($stmtU->get_result()->num_rows > 0) {
                $stmtU->close();
                return ['success' => false, 'message' => 'Another user already uses this username.'];
            }
            $stmtU->close();
        }

        $profilePhoto = $currUser['profile_photo'];
        $photoUpdated = false;
        if ($files && isset($files['profile_photo']) && $files['profile_photo']['error'] === UPLOAD_ERR_OK) {
            $uploadRes = $this->processAvatarUpload($files['profile_photo']);
            if (!$uploadRes['valid']) {
                return ['success' => false, 'message' => $uploadRes['error']];
            }
            $profilePhoto = $uploadRes['filename'];
            $photoUpdated = true;
        }

        $staffStatus = $currUser['staff_status'] ?? 'active';
        $blocked = (int)($currUser['blocked'] ?? 0);
        if (isset($data['staff_status']) && checkPermission('staff_status_manage')) {
            $candidateStatus = strtolower(trim($data['staff_status']));
            if (in_array($candidateStatus, ['active', 'inactive', 'left'], true)) {
                $staffStatus = $candidateStatus;
                $blocked = ($staffStatus === 'active') ? 0 : 1;
            }
        }

        $this->conn->begin_transaction();
        $stmt = $this->conn->prepare("UPDATE users SET name=?, email=?, username=?, role=?, phone=?, department_id=?, staff_department_id=?, designation=?, employment_type=?, staff_status=?, blocked=?, base_salary=?, joining_date=?, cnic=?, dob=?, gender=?, bank_account=?, emergency_contact=?, address=?, qualifications=?, subjects=?, profile_photo=? WHERE id=? AND institution_id=?");
        $stmt->bind_param("sssssiisssidssssssssssii",
            $name, $email, $username, $role, $phone, $deptId, $staffDepartmentId, $designation, $employmentType,
            $staffStatus, $blocked,
            $baseSalary, $joiningDate, $cnic, $dob, $gender, $bankAccount,
            $emergency, $address, $qualifications, $subjects, $profilePhoto,
            $staffId, $institutionId
        );

        if ($stmt->execute()) {
            $stmt->close();

            // Sync technologies (validate against current institution departments)
            $delTech = $this->conn->prepare("DELETE ut FROM user_technologies ut
                JOIN technologies t ON t.id=ut.technology_id
                JOIN departments d ON d.id=t.dept_id
                WHERE ut.user_id=? AND d.institution_id=? AND d.archived_at IS NULL AND t.archived_at IS NULL");
            $delTech->bind_param("ii", $staffId, $institutionId);
            $delTech->execute();
            $delTech->close();

            $techIds = $data['technology_ids'] ?? [];
            if (!empty($techIds) && is_array($techIds)) {
                if (!empty($deptId)) {
                    $insTech = $this->conn->prepare("INSERT INTO user_technologies (user_id, technology_id) SELECT ?, t.id FROM technologies t JOIN departments d ON t.dept_id = d.id AND t.archived_at IS NULL AND d.archived_at IS NULL WHERE t.id = ? AND t.dept_id = ? AND d.institution_id = ?");
                    foreach ($techIds as $tId) {
                        $tId = (int)$tId;
                        if ($tId > 0 && $insTech) {
                            $insTech->bind_param("iiii", $staffId, $tId, $deptId, $institutionId);
                            $insTech->execute();
                        }
                    }
                } else {
                    $insTech = $this->conn->prepare("INSERT INTO user_technologies (user_id, technology_id) SELECT ?, t.id FROM technologies t JOIN departments d ON t.dept_id = d.id AND t.archived_at IS NULL AND d.archived_at IS NULL WHERE t.id = ? AND d.institution_id = ?");
                    foreach ($techIds as $tId) {
                        $tId = (int)$tId;
                        if ($tId > 0 && $insTech) {
                            $insTech->bind_param("iii", $staffId, $tId, $institutionId);
                            $insTech->execute();
                        }
                    }
                }
                if ($insTech) {
                    $insTech->close();
                }
            }

            $this->conn->commit();

            logAdminAction($this->conn, $institutionId, $userEmail, "STAFF_UPDATED", "Updated profile for $name ($email)");

            $appBase = function_exists('getAppBaseUrl') ? getAppBaseUrl() : '/scholaraims/';
            $photoUrl = $photoUpdated ? ($appBase . "api/view_avatar.php?user_id=" . $staffId . "&v=" . time()) : null;

            return [
                'success'           => true,
                'message'           => 'Staff details updated successfully!',
                'profile_photo_url' => $photoUrl
            ];
        } else {
            $err = $stmt->error;
            $stmt->close();
            $this->conn->rollback();
            if ($photoUpdated) {
                $this->removeAvatarFile($profilePhoto);
            }
            return ['success' => false, 'message' => 'Failed to update staff record: ' . $err];
        }
    }

    /**
     * Get staff member details including assigned technologies and permissions
     */
    public function getStaffDetails(int $institutionId, int $staffId, string $callerRole = 'admin'): array {
        $staff = $this->getManageableProfile($institutionId, $staffId, $callerRole);

        if (!$staff) {
            return ['success' => false, 'message' => 'Staff record not found.'];
        }

        // Normalize employment_type for clean UI select binding
        $staff['employment_type'] = $this->normalizeEmploymentType($staff['employment_type'] ?? '');
        $staff['staff_status'] = !empty($staff['staff_status']) ? strtolower(trim($staff['staff_status'])) : 'active';

        // Assigned technologies
        $techStmt = $this->conn->prepare("SELECT technology_id FROM user_technologies WHERE user_id = ?");
        $techStmt->bind_param("i", $staffId);
        $techStmt->execute();
        $techRes = $techStmt->get_result();
        $techIds = [];
        while ($tr = $techRes->fetch_assoc()) {
            $techIds[] = (int)$tr['technology_id'];
        }
        $techStmt->close();

        // NULL inherits role permissions; an empty string is an explicit deny-all.
        $permissionsInherited = $staff['permissions'] === null;
        $perms = $permissionsInherited
            ? $this->getRolePermissions($institutionId, (string)($staff['role'] ?? ''))
            : [];
        if (!$permissionsInherited && trim((string)$staff['permissions']) !== '') {
            $perms = array_values(array_filter(array_map('trim', explode(',', $staff['permissions']))));
        }

        $staff['technology_ids'] = $techIds;
        $staff['permissions'] = RolePermissionCatalog::canonicalGrants($perms);
        $staff['permissions_inherited'] = $permissionsInherited;

        return ['success' => true, 'data' => $staff];
    }

    /** Read-only, tenant-scoped facts for a staff access handover preview. */
    public function getAccessHandoverData(int $institutionId, int $staffId, string $callerRole): ?array {
        if ($institutionId <= 0 || $staffId <= 0) return null;

        $stmt = $this->conn->prepare(
            "SELECT u.id, u.name, u.email, u.role, u.designation, u.permissions,
                    u.staff_status, u.blocked, u.profile_lock_level,
                    sd.name AS staff_department_name, d.name AS academic_department_name,
                    r.role_name
             FROM users u
             LEFT JOIN staff_departments sd ON sd.id = u.staff_department_id AND sd.institution_id = u.institution_id
             LEFT JOIN departments d ON d.id = u.department_id AND d.institution_id = u.institution_id
             LEFT JOIN roles r ON r.role_slug = u.role AND r.institution_id = u.institution_id
             WHERE u.id = ? AND u.institution_id = ? LIMIT 1"
        );
        if (!$stmt) return null;
        $stmt->bind_param('ii', $staffId, $institutionId);
        $stmt->execute();
        $staff = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();
        if (!$staff || !self::canManageProfile($callerRole, (string)$staff['role'], (string)($staff['profile_lock_level'] ?? 'none'))
            || strtolower((string)($staff['staff_status'] ?? 'active')) !== 'active' || (int)($staff['blocked'] ?? 0) !== 0) {
            return null;
        }

        $permissions = RolePermissionCatalog::resolveEffectivePermissions(
            $this->conn, $institutionId, (string)$staff['role'],
            $staff['permissions'] !== null ? (string)$staff['permissions'] : null
        );
        $all = in_array('all', $permissions, true);
        $has = static fn(string $permission): bool => $all || in_array($permission, $permissions, true);
        $billing = [];
        foreach ([
            'fee_invoice_view' => 'View fee invoices',
            'fee_invoice_issue' => 'Issue fee invoices and challans',
            'fee_payment_collect' => 'Record student fee payments',
            'admission_collect_fees' => 'Collect admission fees',
            'bank_reconciliation_approve' => 'Approve bank statements',
            'bank_reconciliation_post' => 'Post bank reconciliations',
            'bank_reconciliation_reject' => 'Reject bank credits with evidence',
            'fee_payment_reverse' => 'Reverse payments',
            'fee_invoice_discount' => 'Apply invoice discounts',
            'approve_fee_exemption' => 'Approve fee concessions',
        ] as $slug => $label) {
            if ($has($slug)) $billing[] = $label;
        }
        $canCollect = $has('fee_payment_collect') || $has('admission_collect_fees') || $has('bank_reconciliation_post');
        $department = trim((string)($staff['staff_department_name'] ?? ''));
        if ($department === '') $department = trim((string)($staff['academic_department_name'] ?? ''));
        if ($department === '') $department = 'Department not assigned';
        $position = trim((string)($staff['designation'] ?? ''));
        if ($position === '') $position = trim((string)($staff['role_name'] ?? ''));
        if ($position === '') $position = ucwords(str_replace('_', ' ', (string)$staff['role']));

        return [
            'id' => (int)$staff['id'],
            'name' => (string)$staff['name'],
            'username' => (string)$staff['email'],
            'position' => $position,
            'department' => $department,
            'main_responsibility' => $position . ' in ' . $department . '; perform assigned work using approved ScholarAIMS access.',
            'billing_workflow' => $billing ? implode('; ', $billing) . '.' : 'No specific billing or payment action is assigned to this account.',
            'scope_limit' => $canCollect
                ? 'Record money only through the authorized workflow. Refunds, reversals and corrections require separate approval.'
                : 'Payment collection is not assigned to this account. Refer payments to authorized Finance staff.',
        ];
    }

    public static function assignableCategories(string $role, array $permissions): array {
        $allowed = array_diff(RoleService::getAssignablePermissions($role, $permissions), array_keys(RolePermissionCatalog::LEGACY_ALIASES));
        return array_filter(array_map(
            static fn(array $keys): array => array_values(array_intersect($keys, $allowed)),
            self::PERMISSION_CATEGORIES
        ));
    }

    /**
     * Update granular module permissions for staff
     */
    public function updatePermissions(int $institutionId, int $staffId, array $permissions, string $userEmail, string $callerRole): array {
        // Verify user exists and belongs to institution
        $staff = $this->getManageableProfile($institutionId, $staffId, $callerRole);

        if (!$staff) {
            return ['success' => false, 'message' => 'Staff member not found.'];
        }
        // A full replacement must never silently discard protected or inherited access.
        if (strtolower(trim($callerRole)) !== 'super_admin') {
            $existing = RolePermissionCatalog::resolveEffectivePermissions(
                $this->conn, $institutionId, $staff['role'], $staff['permissions']
            );
            if (!RoleService::canManagePermissionSet(implode(',', $existing), $callerRole, (array)($_SESSION['permissions'] ?? []))) {
                return ['success' => false, 'message' => 'This account has permissions outside your authority. Ask a super admin to update access.'];
            }
        }
        $sanitized = $this->sanitizePermissions($permissions, array_keys(self::FULL_MODULES_LIST), $callerRole);

        $upStmt = $this->conn->prepare("UPDATE users SET permissions = ? WHERE id = ? AND institution_id = ?");
        $upStmt->bind_param("sii", $sanitized, $staffId, $institutionId);
        $upStmt->execute();
        $upStmt->close();

        logAdminAction($this->conn, $institutionId, $userEmail, "STAFF_PERMISSIONS_UPDATED", "Updated module permissions for {$staff['name']} ({$staff['email']})");

        return ['success' => true, 'message' => 'Staff permissions updated successfully!'];
    }

    /**
     * Apply or remove an explicit profile lock according to actor hierarchy.
     */
    public function setProfileLock(int $institutionId, int $staffId, string $lockLevel, string $reason, string $userEmail, int $callerId, string $callerRole): array {
        $callerRank = self::roleRank($callerRole);
        $lockLevel = strtolower(trim($lockLevel));
        $reason = trim($reason);

        if ($callerRank < 2) {
            return ['success' => false, 'message' => 'Only an Administrator or Super Admin can protect profiles.'];
        }
        if (!in_array($lockLevel, ['none', 'admin', 'super_admin'], true)) {
            return ['success' => false, 'message' => 'Invalid profile protection level.'];
        }
        if ($lockLevel === 'super_admin' && $callerRank < 3) {
            return ['success' => false, 'message' => 'Only a Super Admin can apply Super Admin protection.'];
        }
        if ($lockLevel !== 'none' && ($reason === '' || mb_strlen($reason) > 255)) {
            return ['success' => false, 'message' => 'Provide a protection reason of up to 255 characters.'];
        }

        $staff = $this->getManageableProfile($institutionId, $staffId, $callerRole);
        if (!$staff) {
            return ['success' => false, 'message' => 'Profile not found or its existing protection is above your authority.'];
        }

        $lockedBy = $lockLevel === 'none' ? null : $callerId;
        $lockedAt = $lockLevel === 'none' ? null : date('Y-m-d H:i:s');
        $storedReason = $lockLevel === 'none' ? null : $reason;
        $stmt = $this->conn->prepare("UPDATE users SET profile_lock_level = ?, profile_locked_by = ?, profile_locked_at = ?, profile_lock_reason = ? WHERE id = ? AND institution_id = ?");
        $stmt->bind_param('sissii', $lockLevel, $lockedBy, $lockedAt, $storedReason, $staffId, $institutionId);
        $ok = $stmt->execute();
        $stmt->close();
        if (!$ok) return ['success' => false, 'message' => 'Unable to update profile protection.'];

        $action = $lockLevel === 'none' ? 'STAFF_PROFILE_UNLOCKED' : 'STAFF_PROFILE_LOCKED';
        $detail = $lockLevel === 'none'
            ? "Removed profile protection from {$staff['name']} ({$staff['email']})"
            : "Applied {$lockLevel} profile protection to {$staff['name']} ({$staff['email']}): {$reason}";
        logAdminAction($this->conn, $institutionId, $userEmail, $action, $detail);

        return [
            'success' => true,
            'message' => $lockLevel === 'none' ? 'Profile protection removed.' : 'Profile protection applied successfully.',
            'lock_level' => $lockLevel,
        ];
    }

    /**
     * Toggle blocked / active status
     */
    public function toggleBlock(int $institutionId, int $staffId, string $userEmail, string $callerRole = 'admin'): array {
        $staff = $this->getManageableProfile($institutionId, $staffId, $callerRole);

        if (!$staff) {
            return ['success' => false, 'message' => 'Staff member not found.'];
        }

        // Staff Lifecycle Guard: Permanently departed ('left') staff cannot be revived via toggle.
        // Re-activation requires an explicit administrative decision via Edit Profile modal.
        if (($staff['staff_status'] ?? '') === 'left') {
            return [
                'success' => false,
                'message' => 'Staff member has permanently departed (left). Re-activation requires explicitly updating their lifecycle status in Edit Profile.'
            ];
        }

        $newBlocked = $staff['blocked'] ? 0 : 1;
        $newStatus = $newBlocked ? 'inactive' : 'active';

        $upStmt = $this->conn->prepare("UPDATE users SET blocked = ?, staff_status = ? WHERE id = ? AND institution_id = ?");
        $upStmt->bind_param("isii", $newBlocked, $newStatus, $staffId, $institutionId);
        $upStmt->execute();
        $upStmt->close();

        $actionName = $newBlocked ? "BLOCKED" : "UNBLOCKED";
        logAdminAction($this->conn, $institutionId, $userEmail, "STAFF_$actionName", "$actionName staff member: {$staff['name']} ({$staff['email']})");

        return [
            'success' => true,
            'message' => "Staff member " . ($newBlocked ? "blocked from accessing the system." : "unblocked successfully."),
            'blocked' => $newBlocked
        ];
    }

    /**
     * Change staff lifecycle status (active, inactive, left)
     *
     * Synchronizes blocked flag:
     * - 'active'   => blocked = 0
     * - 'inactive' => blocked = 1
     * - 'left'     => blocked = 1
     *
     * Role and explicit profile-lock hierarchy is enforced before alteration.
     */
    public function changeStaffStatus(int $institutionId, int $staffId, string $newStatus, string $userEmail, string $callerRole = 'admin'): array {
        $allowedStatuses = ['active', 'inactive', 'left'];
        $newStatus = strtolower(trim($newStatus));
        if (!in_array($newStatus, $allowedStatuses, true)) {
            return ['success' => false, 'message' => 'Invalid lifecycle status specified.'];
        }

        $staff = $this->getManageableProfile($institutionId, $staffId, $callerRole);

        if (!$staff) {
            return ['success' => false, 'message' => 'Staff member not found or action not permitted for this account.'];
        }

        $currentStatus = strtolower(trim((string)($staff['staff_status'] ?? 'active')));
        if ($currentStatus === $newStatus) {
            return [
                'success' => true,
                'message' => 'Staff member is already marked as ' . ucfirst($newStatus) . '.',
                'status' => $newStatus,
                'previous_status' => $currentStatus,
                'blocked' => (int)$staff['blocked']
            ];
        }

        $newBlocked = ($newStatus === 'active') ? 0 : 1;

        $upStmt = $this->conn->prepare("UPDATE users SET staff_status = ?, blocked = ? WHERE id = ? AND institution_id = ?");
        if (!$upStmt) {
            return ['success' => false, 'message' => 'Database error preparing status update statement.'];
        }
        $upStmt->bind_param("siii", $newStatus, $newBlocked, $staffId, $institutionId);
        $executed = $upStmt->execute();
        $upStmt->close();

        if (!$executed) {
            return ['success' => false, 'message' => 'Failed to update staff lifecycle status.'];
        }

        $actionVerb = ($newStatus === 'active') ? 'ACTIVATED' : (($newStatus === 'inactive') ? 'DEACTIVATED' : 'DEPARTED');
        logAdminAction($this->conn, $institutionId, $userEmail, "STAFF_$actionVerb", "Changed status of {$staff['name']} ({$staff['email']}) from {$currentStatus} to {$newStatus}");

        $statusLabels = [
            'active' => 'Active',
            'inactive' => 'Inactive',
            'left' => 'Left (Departed)'
        ];

        return [
            'success' => true,
            'message' => 'Staff member status changed to ' . ($statusLabels[$newStatus] ?? ucfirst($newStatus)) . ' successfully.',
            'status' => $newStatus,
            'previous_status' => $currentStatus,
            'blocked' => $newBlocked
        ];
    }

    /**
     * Reset password for staff member
     */
    public function resetPassword(int $institutionId, int $staffId, string $userEmail, array $institution, ?string $customPassword = null, string $callerRole = 'admin'): array {
        $staff = $this->getManageableProfile($institutionId, $staffId, $callerRole);

        if (!$staff) {
            return ['success' => false, 'message' => 'Staff member not found.'];
        }

        if ($customPassword !== null) {
            $passwordLength = strlen($customPassword);
            if ($passwordLength < 8) {
                return ['success' => false, 'message' => 'Password must be at least 8 characters.'];
            }
            if ($passwordLength > 1024 || str_contains($customPassword, "\0")) {
                return ['success' => false, 'message' => 'Password contains unsupported characters or is too long.'];
            }

            $this->conn->begin_transaction();
            try {
                $hashed = password_hash($customPassword, PASSWORD_DEFAULT);
                $upStmt = $this->conn->prepare("UPDATE users SET password = ? WHERE id = ? AND institution_id = ?");
                if (!$upStmt) {
                    throw new RuntimeException('Unable to prepare password update.');
                }
                $upStmt->bind_param("sii", $hashed, $staffId, $institutionId);
                if (!$upStmt->execute()) {
                    throw new RuntimeException('Unable to update password.');
                }
                $upStmt->close();

                $tokenStmt = $this->conn->prepare("UPDATE staff_password_tokens SET used_at = NOW() WHERE institution_id = ? AND user_id = ? AND used_at IS NULL");
                if (!$tokenStmt) {
                    throw new RuntimeException('Unable to prepare token invalidation.');
                }
                $tokenStmt->bind_param('ii', $institutionId, $staffId);
                if (!$tokenStmt->execute()) {
                    throw new RuntimeException('Unable to invalidate reset links.');
                }
                $tokenStmt->close();
                $emailDelivery = EmailService::sendPasswordChangedResult(
                    (string)$staff['email'],
                    $institutionId,
                    [
                        'business_type' => 'staff_password_change',
                        'business_id' => (string)$staffId,
                        'recipient_owner_type' => 'user',
                        'recipient_owner_id' => (string)$staffId,
                        'transactional_outbox' => true,
                    ]
                );
                if (($emailDelivery['status'] ?? '') === 'failed') {
                    throw new RuntimeException('Password change notice could not be staged for delivery.');
                }
                $this->conn->commit();
                try {
                    $emailDelivery = EmailService::dispatchStagedResult($institutionId, $emailDelivery);
                } catch (Throwable $e) {
                    error_log('Staff password change notice dispatch failed after commit: ' . $e->getMessage());
                }
            } catch (Throwable $e) {
                $this->conn->rollback();
                error_log('Staff direct password update failed: ' . $e->getMessage());
                return ['success' => false, 'message' => 'Unable to set the password. Please try again.'];
            }

            logAdminAction($this->conn, $institutionId, $userEmail, "STAFF_PASSWORD_SET", "Set a new login password for {$staff['name']} ({$staff['email']})");

            return [
                'success' => true,
                'message' => 'New password set successfully.',
                'mode' => 'direct',
                'notification_queued' => !empty($emailDelivery['accepted']),
                'email_delivery' => $emailDelivery,
            ];
        }

        $emailDelivery = ['status' => 'failed', 'accepted' => false, 'message' => 'Reset email could not be staged.'];
        try {
            $this->conn->begin_transaction();
            $hashed = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
            $upStmt = $this->conn->prepare("UPDATE users SET password = ? WHERE id = ? AND institution_id = ?");
            if (!$upStmt) throw new RuntimeException('Unable to prepare password reset.');
            $upStmt->bind_param("sii", $hashed, $staffId, $institutionId);
            if (!$upStmt->execute()) {
                $upStmt->close();
                throw new RuntimeException('Unable to reset password.');
            }
            $upStmt->close();
            $emailDelivery = EmailService::stageSecureIntentResult($institutionId, (string)$staff['email'], 'staff_password_reset', $staffId);
            if (($emailDelivery['status'] ?? '') === 'failed') {
                throw new RuntimeException('Reset email could not be staged.');
            }
            $this->conn->commit();
            try {
                $emailDelivery = EmailService::dispatchStagedResult($institutionId, $emailDelivery);
            } catch (Throwable $e) {
                error_log('Staff reset intent dispatch failed after commit: ' . $e->getMessage());
            }
        } catch (Throwable $e) {
            $this->conn->rollback();
            error_log("Staff password reset email failed: " . $e->getMessage());
            return ['success' => false, 'message' => 'Unable to reset the password. Please try again.'];
        }

        logAdminAction($this->conn, $institutionId, $userEmail, "STAFF_PASSWORD_RESET", "Reset login password for {$staff['name']} ({$staff['email']})");

        return [
            'success'    => true,
            'message'    => 'Password reset successfully.',
            'email_sent' => in_array(($emailDelivery['status'] ?? ''), ['provider_accepted', 'delivered'], true),
            'email_delivery' => $emailDelivery,
            'mode'       => 'link'
        ];
    }

    /**
     * Check if a staff member has connected HR, payroll, or academic records
     * that would be orphaned or corrupted by a permanent hard delete.
     *
     * @return string|null Reason identifier if connected records exist, null if clean to delete
     */
    public function hasConnectedRecords(int $institutionId, int $staffId): ?string {
        $checks = [
            'payroll' => [
                "SELECT 1 FROM staff_payroll_items WHERE staff_id = ? AND institution_id = ? LIMIT 1",
                "SELECT 1 FROM staff_payroll WHERE user_id = ? AND institution_id = ? LIMIT 1",
                "SELECT 1 FROM legacy_payroll_archive WHERE staff_id = ? AND institution_id = ? LIMIT 1"
            ],
            'loan' => [
                "SELECT 1 FROM staff_loan_accounts WHERE staff_id = ? AND institution_id = ? LIMIT 1"
            ],
            'payroll_adjustment' => [
                "SELECT 1 FROM staff_payroll_month_adjustments WHERE staff_id = ? AND institution_id = ? LIMIT 1"
            ],
            'salary_structure' => [
                "SELECT 1 FROM staff_salary_structures WHERE staff_id = ? AND institution_id = ? LIMIT 1"
            ],
            'timetable' => [
                "SELECT 1 FROM timetables WHERE staff_id = ? AND institution_id = ? LIMIT 1"
            ],
            'subject' => [
                "SELECT 1 FROM subjects WHERE teacher_id = ? AND institution_id = ? LIMIT 1"
            ],
            'leadership' => [
                "SELECT 1 FROM departments WHERE hod_id = ? AND institution_id = ? LIMIT 1",
                "SELECT 1 FROM technologies t JOIN departments d ON t.dept_id = d.id WHERE t.coordinator_id = ? AND d.institution_id = ? LIMIT 1"
            ]
        ];

        foreach ($checks as $reason => $queries) {
            foreach ($queries as $sql) {
                $stmt = $this->conn->prepare($sql);
                if ($stmt) {
                    $stmt->bind_param("ii", $staffId, $institutionId);
                    $stmt->execute();
                    $hasRows = $stmt->get_result()->num_rows > 0;
                    $stmt->close();
                    if ($hasRows) {
                        return $reason;
                    }
                }
            }
        }

        return null;
    }
    /**
     * Delete staff member
     */
    public function deleteStaff(int $institutionId, int $staffId, string $userEmail, string $callerRole = 'admin'): array {
        $staff = $this->getManageableProfile($institutionId, $staffId, $callerRole);

        if (!$staff) {
            return ['success' => false, 'message' => 'Staff member not found or cannot be deleted.'];
        }
        if (strtolower((string)$staff['role']) === 'admin') {
            return ['success' => false, 'message' => 'Administrator accounts cannot be permanently deleted. Set the account to Inactive instead.'];
        }

        // Safety guard: Prevent deleting staff with connected HR, payroll, or academic records
        if ($connectedReason = $this->hasConnectedRecords($institutionId, $staffId)) {
            $friendlyReasons = [
                'payroll'            => 'payroll records or payment history',
                'loan'               => 'loan or advance records',
                'payroll_adjustment' => 'monthly payroll adjustments',
                'salary_structure'   => 'salary structure definitions',
                'timetable'          => 'active timetable class slots',
                'subject'            => 'assigned teaching subjects',
                'leadership'         => 'department or program leadership assignments',
            ];
            $detail = $friendlyReasons[$connectedReason] ?? 'connected HR, payroll, or academic records';
            return [
                'success' => false,
                'message' => "Cannot permanently delete staff member with existing {$detail}. Please set their status to \"Left\" or \"Inactive\" in Edit Profile instead."
            ];
        }

        $this->conn->begin_transaction();
        // Delete relations
        $d1 = $this->conn->prepare("DELETE FROM user_technologies WHERE user_id = ?");
        $d1->bind_param("i", $staffId);
        $d1->execute();
        $d1->close();

        $delUser = $this->conn->prepare("DELETE FROM users WHERE id = ? AND institution_id = ?");
        $delUser->bind_param("ii", $staffId, $institutionId);
        $res = $delUser->execute();
        $delUser->close();

        if ($res) {
            $this->conn->commit();

            // Purge uploaded avatar file from disk if present
            $photoFile = trim((string)($staff['profile_photo'] ?? ''));
            if (!empty($photoFile)) {
                $basePhoto = basename($photoFile);
                $ignorePhotos = ['default.png', 'user-placeholder.png', 'placeholder.png', 'default_staff.png', 'student_default.png'];
                if (!in_array(strtolower($basePhoto), $ignorePhotos, true)) {
                    @unlink(__DIR__ . '/../uploads/avatars/' . $basePhoto);
                    @unlink(__DIR__ . '/../uploads/' . $basePhoto);
                }
            }

            logAdminAction($this->conn, $institutionId, $userEmail, "STAFF_DELETED", "Removed staff account {$staff['name']} ({$staff['email']})");
            return ['success' => true, 'message' => 'Staff member deleted successfully.'];
        } else {
            $this->conn->rollback();
            return ['success' => false, 'message' => 'Failed to delete staff member.'];
        }
    }

    /**
     * Get default permissions for a role
     */
    public function getRolePermissions(int $institutionId, string $roleSlug): array {
        $roleSlug = strtolower(trim($roleSlug));

        $stmt = $this->conn->prepare("SELECT permissions FROM roles WHERE institution_id = ? AND role_slug = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("is", $institutionId, $roleSlug);
            $stmt->execute();
            $res = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($res) {
                if (($res['permissions'] ?? '') === 'all') {
                    return array_keys(self::FULL_MODULES_LIST);
                }
                return RolePermissionCatalog::canonicalGrants(array_filter(explode(',', (string)($res['permissions'] ?? ''))));
            }
        }

        return [];
    }

    /**
     * Get structured tree of departments and technologies
     */
    public function getDepartmentsTree(int $institutionId): array {
        $departmentsTree = [];
        $treeStmt = $this->conn->prepare("
            SELECT d.id as dept_id, d.name as dept_name, t.id as tech_id, t.name as tech_name
            FROM departments d
            LEFT JOIN technologies t ON d.id = t.dept_id AND t.archived_at IS NULL
            WHERE d.institution_id = ? AND d.archived_at IS NULL
            ORDER BY d.name ASC, t.name ASC
        ");
        $treeStmt->bind_param("i", $institutionId);
        $treeStmt->execute();
        $treeRes = $treeStmt->get_result();

        $currentDept = null;
        while ($row = $treeRes->fetch_assoc()) {
            if (!$currentDept || $currentDept['id'] !== $row['dept_id']) {
                if ($currentDept) $departmentsTree[] = $currentDept;
                $currentDept = ['id' => $row['dept_id'], 'name' => $row['dept_name'], 'technologies' => []];
            }
            if ($row['tech_id']) {
                $currentDept['technologies'][] = ['id' => $row['tech_id'], 'name' => $row['tech_name']];
            }
        }
        if ($currentDept) $departmentsTree[] = $currentDept;
        $treeStmt->close();

        return $departmentsTree;
    }

    /** Get active organizational departments used for staff placement. */
    public function getStaffDepartments(int $institutionId, bool $includeInactive = false): array {
        $sql = "SELECT id, source_role_id, name, code, description, is_active, display_order
                FROM staff_departments
                WHERE institution_id = ? AND source_role_id IS NOT NULL" . ($includeInactive ? '' : ' AND is_active = 1') . "
                ORDER BY display_order ASC, name ASC";
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $rows;
    }

    private function resolveStaffDepartmentId(int $institutionId, int $staffDepartmentId): array {
        if ($staffDepartmentId <= 0) {
            return ['valid' => false, 'message' => 'Please select an organizational department.'];
        }
        $stmt = $this->conn->prepare("SELECT id FROM staff_departments WHERE id = ? AND institution_id = ? AND source_role_id IS NOT NULL AND is_active = 1 LIMIT 1");
        $stmt->bind_param('ii', $staffDepartmentId, $institutionId);
        $stmt->execute();
        $exists = (bool)$stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$exists) {
            return ['valid' => false, 'message' => 'The selected organizational department is unavailable.'];
        }
        return ['valid' => true, 'staff_department_id' => $staffDepartmentId];
    }

    /** Get the institution's current role register. */
    public function getDynamicRoles(int $institutionId): array {
        $dynamicRoles = [];
        $roleStmt = $this->conn->prepare("SELECT role_slug, role_name FROM roles WHERE institution_id = ?");
        $roleStmt->bind_param("i", $institutionId);
        $roleStmt->execute();
        $instRolesRes = $roleStmt->get_result();
        if ($instRolesRes && $instRolesRes->num_rows > 0) {
            while ($r = $instRolesRes->fetch_assoc()) {
                $dynamicRoles[strtolower($r['role_slug'])] = $r['role_name'];
            }
        }
        $roleStmt->close();

        return $dynamicRoles;
    }

    /**
     * Get default designation mapping for all roles in an institution
     */
    public function getRoleDefaultDesignations(int $institutionId): array {
        $defaults = [];

        $stmt = $this->conn->prepare("SELECT role_slug, default_designation FROM roles WHERE institution_id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $institutionId);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res && $res->num_rows > 0) {
                while ($row = $res->fetch_assoc()) {
                    $slug = strtolower($row['role_slug']);
                    if (!empty($row['default_designation'])) {
                        $defaults[$slug] = $row['default_designation'];
                    }
                }
            }
            $stmt->close();
        }

        return $defaults;
    }

    /**
     * Get all available designations for an institution:
     * Pulls active designations from staff_designations master, falling back to legacy dynamic discovery if empty.
     */
    public function getAvailableDesignations(int $institutionId): array {
        $active = DesignationService::getActiveDesignations($this->conn, $institutionId);
        if (!empty($active)) {
            $list = array_column($active, 'name');
            sort($list, SORT_STRING | SORT_FLAG_CASE);
            return $list;
        }

        $designations = [];

        // 1. Collect from role default designations
        $roleDefaults = $this->getRoleDefaultDesignations($institutionId);
        foreach ($roleDefaults as $title) {
            $title = trim((string)$title);
            if ($title !== '') {
                $designations[$title] = true;
            }
        }

        // 2. Collect from existing staff members in this institution
        $stmt = $this->conn->prepare("SELECT DISTINCT designation FROM users WHERE institution_id = ? AND designation IS NOT NULL AND TRIM(designation) != '' ORDER BY designation ASC");
        if ($stmt) {
            $stmt->bind_param("i", $institutionId);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $title = trim((string)$row['designation']);
                if ($title !== '') {
                    $designations[$title] = true;
                }
            }
            $stmt->close();
        }

        $list = array_keys($designations);
        sort($list, SORT_STRING | SORT_FLAG_CASE);
        return $list;
    }

    /**
     * Get active designation master records for staff add/edit modal dropdowns,
     * including designation name and recommended_role.
     */
    public function getDesignationMasterList(int $institutionId): array {
        $active = DesignationService::getActiveDesignations($this->conn, $institutionId);
        if (!empty($active)) {
            return $active;
        }

        $simpleList = $this->getAvailableDesignations($institutionId);
        $result = [];
        foreach ($simpleList as $name) {
            $result[] = [
                'id' => 0,
                'name' => $name,
                'recommended_role' => DesignationService::inferRecommendedRole($name)
            ];
        }
        return $result;
    }

    /**
     * Normalize employment type to match DB enum ('full_time', 'part_time', 'contract')
     */
    public function normalizeEmploymentType(?string $type): string {
        $clean = strtolower(trim((string)$type));
        $clean = str_replace(['-', ' '], '_', $clean);
        if (in_array($clean, ['full_time', 'part_time', 'contract'], true)) {
            return $clean;
        }
        return 'full_time';
    }

    public function normalizeGender(?string $gender): string {
        $clean = strtolower(trim((string)$gender));
        $clean = match ($clean) {
            'm', 'male' => 'male',
            'f', 'female' => 'female',
            default => $clean,
        };

        return in_array($clean, ['male', 'female', 'other'], true) ? $clean : 'other';
    }


    private function isAssignableStaffRole(int $institutionId, string $role, string $callerRole): bool {
        if (in_array($role, ['student', 'super_admin', 'owner'], true)) {
            return false;
        }
        if ($role === 'admin' && strtolower(trim($callerRole)) !== 'super_admin') {
            return false;
        }

        return array_key_exists($role, $this->getDynamicRoles($institutionId));
    }

    /**
     * Plan limit lookup
     */
    public function getInstitutionPlanDetails(int $institutionId): array {
        $stmt = $this->conn->prepare("SELECT plan_type, institution_name FROM institutions WHERE id = ?");
        $stmt->bind_param("i", $institutionId);
        $stmt->execute();
        $data = $stmt->get_result()->fetch_assoc() ?: ['plan_type' => 'free', 'institution_name' => 'Institute'];
        $stmt->close();

        $plan = strtolower($data['plan_type'] ?? 'free');
        $limit = 10;
        if ($plan === 'free') $limit = 10;
        elseif ($plan === 'standard') $limit = 30;
        elseif (in_array($plan, ['pro', 'premium', 'unlimited', 'enterprise'])) $limit = 999;

        $isPro = ($limit > 30);

        return ['limit' => $limit, 'is_pro' => $isPro, 'name' => $data['institution_name']];
    }

    /**
     * Permissions sanitization
     */
    private function sanitizePermissions(array $submittedPerms, array $allowedList, string $callerRole): string {
        if (strtolower(trim($callerRole)) !== 'super_admin') {
            $protectedPermissions = RolePermissionCatalog::protectedPermissions();
            $allowedList = array_diff($allowedList, $protectedPermissions);

            $callerPermissions = $_SESSION['permissions'] ?? [];
            $callerHasAll = $callerPermissions === 'all'
                || (is_array($callerPermissions) && in_array('all', $callerPermissions, true));
            if (!$callerHasAll) {
                $callerPermissions = is_array($callerPermissions) ? $callerPermissions : [];
                $allowedList = array_intersect($allowedList, $callerPermissions);
            }
        }
        $valid = array_intersect($submittedPerms, $allowedList);
        return implode(',', $valid);
    }

    private function resolveDepartmentId(int $institutionId, string $departmentTech): array {
        if (trim($departmentTech) === '') {
            return ['valid' => true, 'department_id' => null];
        }

        $parts = explode('|', $departmentTech);
        $deptId = !empty($parts[0]) ? (int)$parts[0] : 0;
        if ($deptId <= 0) {
            return ['valid' => true, 'department_id' => null];
        }

        $stmt = $this->conn->prepare("SELECT id FROM departments WHERE id = ? AND institution_id = ? AND archived_at IS NULL LIMIT 1");
        if (!$stmt) {
            return ['valid' => false, 'message' => 'Database error validating department assignment.'];
        }
        $stmt->bind_param("ii", $deptId, $institutionId);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();

        if (!$exists) {
            return ['valid' => false, 'message' => 'Invalid department assignment for this institution.'];
        }

        return ['valid' => true, 'department_id' => $deptId];
    }

    private function removeAvatarFile(?string $profilePhoto): void {
        if (empty($profilePhoto)) {
            return;
        }

        $filename = basename((string)$profilePhoto);
        if ($filename === '' || in_array(strtolower($filename), ['staff', 'default', 'avatar', 'user', 'none', 'default_staff.png', 'placeholder.png'], true)) {
            return;
        }

        $path = realpath(__DIR__ . '/../uploads/avatars/' . $filename);
        $avatarRoot = realpath(__DIR__ . '/../uploads/avatars/');
        if ($path && $avatarRoot && str_starts_with($path, $avatarRoot . DIRECTORY_SEPARATOR) && is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * MIME-checked and structured photo upload validation & move
     */
    private function processAvatarUpload(array $file): array {
        require_once(__DIR__ . '/security.php');
        $validation = validateUploadedFile($file, ['image'], 2 * 1024 * 1024);
        if (!$validation['valid']) {
            return ['valid' => false, 'error' => $validation['error']];
        }

        $uploadDir = __DIR__ . '/../uploads/avatars/';
        if (!file_exists($uploadDir)) mkdir($uploadDir, 0755, true);

        $fname = 'avatar_' . bin2hex(random_bytes(16)) . '.' . $validation['ext'];
        $moved = php_sapi_name() === 'cli'
            ? @copy($file['tmp_name'], $uploadDir . $fname)
            : move_uploaded_file($file['tmp_name'], $uploadDir . $fname);
        if ($moved) {
            return ['valid' => true, 'filename' => 'uploads/avatars/' . $fname];
        }

        return ['valid' => false, 'error' => 'Failed to save avatar image file.'];
    }

    /**
     * Fetch salary slip receipt data
     */
    public static function getSalarySlipData(mysqli $conn, int $id, int $institution_id): ?array {
        $stmt = $conn->prepare("SELECT p.*, p.staff_id as user_id, p.staff_id as staff_user_id,
                                       COALESCE(NULLIF(TRIM(p.staff_name), ''), u.name) as staff_name,
                                       u.role as staff_role, u.email as staff_email,
                                       COALESCE(NULLIF(TRIM(p.cnic_no), ''), u.cnic) as cnic_no,
                                       COALESCE(NULLIF(TRIM(p.bank_account_no), ''), u.bank_account) as bank_account_no,
                                       COALESCE(NULLIF(TRIM(p.designation), ''), u.designation) as designation,
                                       COALESCE(NULLIF(TRIM(p.department), ''), d.name) as department,
                                       p.basic_salary,
                                       (p.total_gross - p.basic_salary) as allowances,
                                       p.total_deductions as deductions,
                                       r.payroll_month, r.payroll_year, r.run_date, r.status as run_status,
                                       COALESCE(l.loan_allowed, 0) as loan_allowed,
                                       COALESCE(l.loan_received, 0) as loan_received,
                                       COALESCE(l.loan_outstanding, 0) as loan_outstanding,
                                       COALESCE(a.excess_leave_days, 0) as excess_leave_days,
                                       i.institution_name, i.logo_path, i.logo_small_path, i.voucher_logo_url, i.address, i.phone as inst_phone
                                FROM staff_payroll_items p
                                LEFT JOIN users u ON p.staff_id = u.id AND u.institution_id = p.institution_id
                                LEFT JOIN departments d ON d.id = u.department_id AND d.institution_id = p.institution_id
                                LEFT JOIN staff_payroll_runs r ON r.id = p.payroll_run_id AND r.institution_id = p.institution_id
                                LEFT JOIN staff_payroll_month_adjustments a
                                       ON a.staff_id = p.staff_id
                                      AND a.institution_id = p.institution_id
                                      AND a.payroll_month = r.payroll_month
                                      AND a.payroll_year = r.payroll_year
                                LEFT JOIN (
                                    SELECT institution_id, staff_id,
                                           SUM(principal_amount) as loan_allowed,
                                           SUM(recovered_amount) as loan_received,
                                           SUM(balance_amount) as loan_outstanding
                                    FROM staff_loan_accounts
                                    WHERE institution_id = ?
                                    GROUP BY institution_id, staff_id
                                ) l ON l.institution_id = p.institution_id AND l.staff_id = p.staff_id
                                JOIN institutions i ON p.institution_id = i.id
                                WHERE p.id = ? AND p.institution_id = ?");
        if (!$stmt) return null;
        $stmt->bind_param("iii", $institution_id, $id, $institution_id);
        $stmt->execute();
        $pay = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($pay) {
            $pay['net_salary_in_words'] = FeeService::numberToWords((float)($pay['net_salary'] ?? 0), 'Rupees');
        }
        return $pay ?: null;
    }

    /**
     * Fetch all institution payroll records for export
     */
    public static function getPayrollExportData(mysqli $conn, int $institution_id, ?int $run_id = null, ?int $year = null): array {
        $where = "p.institution_id = ?";
        $types = "i";
        $params = [$institution_id];

        if ($run_id !== null && $run_id > 0) {
            $where .= " AND p.payroll_run_id = ?";
            $types .= "i";
            $params[] = $run_id;
        }

        if ($year !== null && $year > 0) {
            $where .= " AND r.payroll_year = ?";
            $types .= "i";
            $params[] = $year;
        }

        $stmt = $conn->prepare("SELECT p.*, p.staff_id as user_id,
                                       COALESCE(NULLIF(TRIM(p.staff_name), ''), u.name) as staff_name,
                                       u.role as staff_role, u.email as staff_email,
                                       r.payroll_month, r.payroll_year, r.run_date, r.status
                                FROM staff_payroll_items p
                                LEFT JOIN users u ON p.staff_id = u.id AND u.institution_id = p.institution_id
                                LEFT JOIN staff_payroll_runs r ON r.id = p.payroll_run_id AND r.institution_id = p.institution_id
                                WHERE {$where}
                                ORDER BY p.id DESC");
        if (!$stmt) return [];
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $res ?: [];
    }

    /**
     * Export staff payroll to Excel or HTML Print Document
     */
    public static function exportPayroll(array $data, string $format): void {
        $cell = function($val) {
            $value = str_replace(["\r", "\n", "\t"], ' ', (string)$val);
            return preg_match('/^[=+\-@]/', $value) ? "'" . $value : $value;
        };

        if ($format === 'excel') {
            header('Content-Type: application/vnd.ms-excel');
            header('Content-Disposition: attachment; filename="Staff_Payroll_Export_' . date('Y-m-d') . '.xls"');

            echo "ID\tStaff Name\tPeriod\tNet Salary\tDate\tStatus\tRemarks\n";
            foreach ($data as $row) {
                echo implode("\t", [
                    $cell($row['id']),
                    $cell($row['staff_name']),
                    $cell(date('F Y', strtotime($row['payment_date'] ?? $row['created_at']))),
                    $cell(number_format($row['net_salary'], 2)),
                    $cell($row['payment_date'] ?? $row['created_at']),
                    $cell(strtoupper($row['status'])),
                    $cell($row['remarks'] ?? '')
                ]) . "\n";
            }
            exit;
        }

        // PDF Print Format
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html><head><title>Payroll Report</title><link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet"><link rel="stylesheet" href="assets/css/app_shell.css"></head><body class="p-4"><h3 class="mb-4">Staff Payroll Report</h3><table class="table table-bordered"><thead><tr><th>ID</th><th>Staff Name</th><th>Role</th><th>Net Salary</th><th>Date</th><th>Status</th></tr></thead><tbody>';
        foreach ($data as $row) {
            echo '<tr><td>' . htmlspecialchars($row['id']) . '</td><td>' . htmlspecialchars($row['staff_name']) . '</td><td>' . htmlspecialchars($row['staff_role']) . '</td><td>PKR ' . number_format($row['net_salary'], 2) . '</td><td>' . htmlspecialchars($row['payment_date'] ?? $row['created_at']) . '</td><td>' . htmlspecialchars(strtoupper($row['status'])) . '</td></tr>';
        }
        echo '</tbody></table><script>window.print();</script></body></html>';
        exit;
    }

    /**
     * Fetch cheque disbursement register items for export (salary72.frx parity)
     */
    public static function getChequeRegisterExportData(mysqli $conn, int $institution_id, int $run_id): array {
        $sql = "SELECT i.id, i.staff_id, i.employee_code, i.staff_name, i.cnic_no,
                       i.designation, i.department, i.disbursement_mode, i.bank_account_no, i.net_salary,
                       COALESCE(sss.bank_name, ps.default_bank_name, '') as bank_drawn_on,
                       COALESCE(sss.bank_name, ps.default_bank_name, '') as bank_name
                FROM staff_payroll_items i
                LEFT JOIN staff_salary_structures sss
                       ON sss.staff_id = i.staff_id AND sss.institution_id = i.institution_id
                LEFT JOIN payroll_settings ps
                       ON ps.institution_id = i.institution_id
                WHERE i.institution_id = ? AND i.payroll_run_id = ? AND i.disbursement_mode = 'Cheque'
                ORDER BY i.staff_name ASC";

        $stmt = $conn->prepare($sql);
        if (!$stmt) return [];
        $stmt->bind_param("ii", $institution_id, $run_id);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        return $res ?: [];
    }

    public static function getPayrollRunInfo(mysqli $conn, int $institution_id, int $run_id): array {
        $stmt = $conn->prepare("SELECT id, payroll_month, payroll_year, run_date, status FROM staff_payroll_runs WHERE id = ? AND institution_id = ? LIMIT 1");
        if (!$stmt) return [];
        $stmt->bind_param("ii", $run_id, $institution_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();
        return $row;
    }

    /**
     * Export Cheque Register to Excel or HTML Print Document (salary72.frx parity)
     */
    public static function exportChequeRegister(array $data, string $format, array $runInfo = [], string $institutionName = ''): void {
        $cell = function($val) {
            $value = str_replace(["\r", "\n", "\t"], ' ', (string)$val);
            return preg_match('/^[=+\-@]/', $value) ? "'" . $value : $value;
        };

        $periodLabel = !empty($runInfo['payroll_month']) ? ($runInfo['payroll_month'] . ' ' . ($runInfo['payroll_year'] ?? '')) : date('F Y');

        if ($format === 'excel') {
            header('Content-Type: application/vnd.ms-excel');
            header('Content-Disposition: attachment; filename="Cheque_Register_' . date('Y-m-d') . '.xls"');

            echo "SR\tStaff Name\tEmployee Code\tCNIC\tDesignation\tDepartment\tBank Drawn On\tCheque No\tNet Salary\n";
            $sr = 1;
            foreach ($data as $row) {
                echo implode("\t", [
                    $cell($sr++),
                    $cell($row['staff_name']),
                    $cell($row['employee_code'] ?? ''),
                    $cell($row['cnic_no'] ?? ''),
                    $cell($row['designation'] ?? ''),
                    $cell($row['department'] ?? ''),
                    $cell($row['bank_drawn_on'] ?? $row['bank_name'] ?? ''),
                    $cell($row['bank_account_no'] ?? ''),
                    $cell(number_format((float)$row['net_salary'], 2))
                ]) . "\n";
            }
            exit;
        }

        // Print / HTML Format
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html><head><title>Cheque Payment Register</title><link href="assets/vendors/bootstrap/css/bootstrap.min.css" rel="stylesheet"><link rel="stylesheet" href="assets/css/app_shell.css"></head><body class="p-4">';
        echo '<h3 class="mb-1">Cheque Payment Register</h3>';
        echo '<p class="text-muted small mb-3">' . htmlspecialchars($institutionName) . ' — Period: ' . htmlspecialchars($periodLabel) . '</p>';
        echo '<table class="table table-bordered align-middle"><thead><tr><th>#</th><th>Staff Name</th><th>Emp Code</th><th>CNIC</th><th>Designation</th><th>Bank</th><th>Cheque No</th><th class="text-end">Net Salary</th><th>Signature</th></tr></thead><tbody>';
        $sr = 1;
        $total = 0.0;
        foreach ($data as $row) {
            $net = (float)$row['net_salary'];
            $total += $net;
            echo '<tr><td>' . $sr++ . '</td><td>' . htmlspecialchars($row['staff_name']) . '</td><td>' . htmlspecialchars($row['employee_code'] ?? '') . '</td><td>' . htmlspecialchars($row['cnic_no'] ?? '') . '</td><td>' . htmlspecialchars($row['designation'] ?? '') . '</td><td>' . htmlspecialchars($row['bank_drawn_on'] ?? $row['bank_name'] ?? '') . '</td><td>' . htmlspecialchars($row['bank_account_no'] ?? '') . '</td><td class="text-end">PKR ' . number_format($net, 2) . '</td><td>&nbsp;</td></tr>';
        }
        echo '<tr class="table-light fw-bold"><td colspan="7" class="text-end">Grand Total</td><td class="text-end">PKR ' . number_format($total, 2) . '</td><td></td></tr>';
        echo '</tbody></table><script>window.print();</script></body></html>';
        exit;
    }

    /**
     * Resolve a user's avatar URL with fallback to default placeholder
     *
     * @param array $user User data row containing id, email, and optional profile_photo
     * @param string $pathPrefix Prefix for relative paths (e.g. '' or '../')
     * @return string Valid avatar URL or default placeholder
     */
    public static function resolveUserAvatarUrl(array $user, string $pathPrefix = ''): string {
        $userId = (int)($user['id'] ?? 0);
        if ($userId <= 0) {
            return $pathPrefix . 'assets/img/user-placeholder.png';
        }

        $avatarDir = __DIR__ . '/../uploads/avatars/';
        $uploadsDir = __DIR__ . '/../uploads/';
        $hasCustom = false;
        $mtime = 0;

        // 1. Check profile_photo from users table
        $profilePhoto = trim((string)($user['profile_photo'] ?? ''));
        if (!empty($profilePhoto) && !in_array(strtolower($profilePhoto), ['staff', 'default', 'none', 'avatar', 'user', 'user-placeholder.png', 'placeholder.png'], true)) {
            $baseName = basename($profilePhoto);
            if (is_file($avatarDir . $baseName)) {
                $hasCustom = true;
                $mtime = filemtime($avatarDir . $baseName) ?: 0;
            } elseif (is_file($uploadsDir . $baseName)) {
                $hasCustom = true;
                $mtime = filemtime($uploadsDir . $baseName) ?: 0;
            }
        }

        // 2. Check email hash
        if (!$hasCustom && !empty($user['email'])) {
            $hash = md5($user['email']);
            foreach (['jpg', 'jpeg', 'png', 'gif', 'webp'] as $ext) {
                if (is_file($avatarDir . $hash . '.' . $ext)) {
                    $hasCustom = true;
                    $mtime = filemtime($avatarDir . $hash . '.' . $ext) ?: 0;
                    break;
                }
            }
        }

        if ($hasCustom) {
            return $pathPrefix . 'api/view_avatar.php?user_id=' . $userId . ($mtime > 0 ? '&v=' . rawurlencode((string)$mtime) : '');
        }

        return $pathPrefix . 'assets/img/user-placeholder.png';
    }

    /**
     * Securely stream user profile avatar with RBAC and path traversal guards
     */
    public static function serveUserAvatar(mysqli $conn, int $institutionId, int $targetUserId, int $sessionUserId, bool $canViewOthers): void {
        if ($targetUserId <= 0 || $institutionId <= 0) {
            http_response_code(400);
            exit('Invalid avatar request');
        }

        if ($targetUserId !== $sessionUserId && !$canViewOthers) {
            http_response_code(403);
            exit('Access denied');
        }

        $stmt = $conn->prepare('SELECT email, profile_photo FROM users WHERE id = ? AND institution_id = ? LIMIT 1');
        if (!$stmt) {
            http_response_code(500);
            exit('Database error');
        }
        $stmt->bind_param('ii', $targetUserId, $institutionId);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$user) {
            http_response_code(404);
            exit('Avatar not found');
        }

        $avatarDir = realpath(__DIR__ . '/../uploads/avatars');
        $uploadsDir = realpath(__DIR__ . '/../uploads');
        $target = null;

        // 1. Check profile_photo from users table (uploaded staff avatar)
        $profilePhoto = trim((string)($user['profile_photo'] ?? ''));
        if (!empty($profilePhoto) && !in_array(strtolower($profilePhoto), ['staff', 'default', 'none', 'avatar', 'user', 'user-placeholder.png', 'placeholder.png'], true)) {
            $baseName = basename($profilePhoto);
            if ($avatarDir && is_file($avatarDir . DIRECTORY_SEPARATOR . $baseName)) {
                $candidate = realpath($avatarDir . DIRECTORY_SEPARATOR . $baseName);
                if ($candidate && strpos($candidate, $avatarDir . DIRECTORY_SEPARATOR) === 0) {
                    $target = $candidate;
                }
            } elseif ($uploadsDir && is_file($uploadsDir . DIRECTORY_SEPARATOR . $baseName)) {
                $candidate = realpath($uploadsDir . DIRECTORY_SEPARATOR . $baseName);
                if ($candidate && strpos($candidate, $uploadsDir . DIRECTORY_SEPARATOR) === 0) {
                    $target = $candidate;
                }
            }
        }

        // 2. Fall back to hashed email avatar
        if (!$target && !empty($user['email']) && $avatarDir) {
            $hash = md5($user['email']);
            foreach (['jpg', 'jpeg', 'png', 'gif', 'webp'] as $ext) {
                $candidate = realpath($avatarDir . DIRECTORY_SEPARATOR . $hash . '.' . $ext);
                if ($candidate && strpos($candidate, $avatarDir . DIRECTORY_SEPARATOR) === 0 && is_file($candidate)) {
                    $target = $candidate;
                    break;
                }
            }
        }

        if (!$target) {
            $placeholder = realpath(__DIR__ . '/../student_management/assets/img/user-placeholder.png');
            if ($placeholder && is_file($placeholder)) {
                $target = $placeholder;
            } else {
                http_response_code(404);
                exit('Avatar not found');
            }
        }

        $mime = 'application/octet-stream';
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $detected = finfo_file($finfo, $target);
            finfo_close($finfo);
            if ($detected) $mime = $detected;
        }

        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
            http_response_code(415);
            exit('Unsupported avatar type');
        }

        header('Content-Type: ' . $mime);
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: inline; filename="avatar.' . pathinfo($target, PATHINFO_EXTENSION) . '"');
        header('Content-Length: ' . filesize($target));
        header('Cache-Control: private, max-age=3600');
        readfile($target);
        exit;
    }

    /**
     * Look up single user record by ID (used for development testing & profile context resolution)
     */
    public static function getUserById(mysqli $conn, int $userId): ?array {
        $stmt = $conn->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
        if (!$stmt) return null;
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $res ?: null;
    }

    /**
     * Fetch complete staff profile details for a specific institution.
     */
    public static function getStaffProfileToken(int $staffId, int $institutionId): string {
        $sessionId = session_id();
        $key = defined('APP_ENCRYPTION_KEY') ? APP_ENCRYPTION_KEY : '';
        return hash_hmac('sha256', $institutionId . '|' . $staffId . '|' . $sessionId, $key);
    }

    public static function verifyStaffProfileToken(int $staffId, int $institutionId, string $token): bool {
        if ($staffId <= 0 || $institutionId <= 0 || $token === '') {
            return false;
        }

        return hash_equals(self::getStaffProfileToken($staffId, $institutionId), $token);
    }

    public static function getStaffProfile(mysqli $conn, int $staffId, int $institutionId): ?array {
        $stmt = $conn->prepare("SELECT id, name, email, phone, role, permissions, cnic, joining_date, gender, dob, designation, employment_type, staff_status, base_salary, bank_account, emergency_contact, address, qualifications, subjects, profile_photo, created_at FROM users WHERE id = ? AND institution_id = ? AND role NOT IN ('super_admin', 'admin', 'owner', 'student')");
        if (!$stmt) return null;
        $stmt->bind_param("ii", $staffId, $institutionId);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $res ?: null;
    }
}
