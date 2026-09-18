<?php
/**
 * ScholarAIMS - Staff Designation Master Service
 * 
 * Provides centralized, tenant-scoped management of official college job titles:
 * - Maintains architectural separation between Account Roles (permissions) and Designations (job titles).
 * - Automatic normalization and case-merging.
 * - Role recommendation heuristics (non-binding suggestion for UI).
 * - Safe deletion validation (blocks deletion if assigned to staff; advises deactivation).
 */

require_once __DIR__ . '/app_context.php';

class DesignationService {
    public static function getSafeDesignationCanonicalMap(): array {
        return [
            // Spelling & Typo Corrections (strictly preserving rank and hierarchy)
            'assitant librarian'                   => 'Assistant Librarian',
            'assistant librerian'                  => 'Assistant Librarian',
            'assitant library'                     => 'Assistant Librarian',
            'librerian'                            => 'Librarian',
            'gardner'                              => 'Gardener',
            'accountent'                           => 'Accountant',
            'data entry oprator'                   => 'Data Entry Operator',
            'assistant director admin & fimance'   => 'Assistant Director Admin & Finance',
            'assistant director admin and fimance' => 'Assistant Director Admin & Finance',
            'assistant controller reg & exa'       => 'Assistant Controller Reg & Exams',

            // Spacing, Hyphenation & Abbreviation Variants (strictly preserving hierarchy prefixes)
            'store keeper'                         => 'Storekeeper',
            'store-keeper'                         => 'Storekeeper',
            'care taker'                           => 'Caretaker',
            'care-taker'                           => 'Caretaker',
            'night watchman'                       => 'Night Watchman',
            'night watch man'                      => 'Night Watchman',
            'assistant i t officer'                => 'Assistant IT Officer',
            'assistant it officer'                 => 'Assistant IT Officer',
            'i t officer'                          => 'IT Officer',
            'associate h o d'                      => 'Associate Head of Department',
            'associate hod'                        => 'Associate Head of Department',
            'co-ordinator'                         => 'Coordinator',
            'asst. accounts officer'               => 'Assistant Accounts Officer',
            'asst accounts officer'                => 'Assistant Accounts Officer',
            'advisor q e c & e t d p'              => 'Advisor QEC & ETDP',
            'secretary to principal/ h r officer'  => 'Secretary to Principal / HR Officer',
            'secretary to principal/hr officer'    => 'Secretary to Principal / HR Officer',
        ];
    }

    /**
     * Normalize a display designation name by trimming and collapsing multiple spaces.
     */
    public static function cleanName(?string $name): string {
        return trim(preg_replace('/\s+/', ' ', (string)$name));
    }

    /**
     * Compute a normalized unique key for case-insensitive duplicate prevention.
     */
    public static function getNormalizedKey(?string $name): string {
        return strtolower(self::cleanName($name));
    }

    /**
     * Infer a conservative recommended account role based on designation title keywords.
     */
    public static function inferRecommendedRole(?string $name): ?string {
        $clean = self::cleanName($name);
        if ($clean === '') return null;

        $n = strtolower($clean);
        if (preg_match('/\b(head of department|hod|associate h\s*o\s*d)\b/i', $n)) return 'hod';
        if (preg_match('/\b(principal|vice principal)\b/i', $n)) return 'principal';
        if (preg_match('/\b(admin|administrator|director admin)\b/i', $n)) return 'admin';
        if (preg_match('/\b(coordinator|academic coordinator|exam coordinator|vigilance coordinator)\b/i', $n)) return 'coordinator';
        if (preg_match('/\b(accountant|accounts|cashier|auditor|finance)\b/i', $n)) return 'accountant';
        if (preg_match('/\b(data entry operator|operator)\b/i', $n)) return 'operator';
        if (preg_match('/\b(instructor|lecturer|professor|teacher)\b/i', $n)) return 'teacher';
        if (preg_match('/\b(driver|electrician|gardener|gardner|sweeper|naib qasid|lab assistant|lab attendant|shop assistant|clerk|front desk|store keeper|night watchman|liaison|care taker|peon|gate supervisor|superintendent|staff)\b/i', $n)) return 'staff';

        return 'staff';
    }

    /**
     * Check if a recommended role slug is valid (system role or institution custom role).
     */
    public static function isValidRecommendedRole(mysqli $conn, int $institutionId, ?string $role): bool {
        if ($role === null || trim($role) === '') {
            return true;
        }
        $cleanRole = strtolower(trim($role));
        $systemRoles = ['admin', 'principal', 'teacher', 'staff', 'hod', 'coordinator', 'accountant', 'operator'];
        if (in_array($cleanRole, $systemRoles, true)) {
            return true;
        }

        $stmt = $conn->prepare("SELECT id FROM roles WHERE institution_id = ? AND role_slug = ?");
        if ($stmt) {
            $stmt->bind_param("is", $institutionId, $cleanRole);
            $stmt->execute();
            $exists = $stmt->get_result()->num_rows > 0;
            $stmt->close();
            return $exists;
        }

        return false;
    }

    /**
     * Fetch all designations for an institution with assigned staff count and optional filters.
     */
    public static function getDesignations(mysqli $conn, int $institutionId, array $filters = []): array {
        $sql = "
            SELECT 
                d.id,
                d.institution_id,
                d.name,
                d.normalized_name,
                d.recommended_role,
                d.is_active,
                d.source,
                d.created_at,
                d.updated_at,
                COUNT(u.id) AS staff_count
            FROM staff_designations d
            LEFT JOIN users u 
                ON u.institution_id = d.institution_id 
               AND LOWER(REGEXP_REPLACE(TRIM(u.designation), '[[:space:]]+', ' ')) = d.normalized_name
               AND u.role NOT IN ('super_admin', 'institution_admin', 'admin', 'owner', 'student')
            WHERE d.institution_id = ?
        ";

        $params = [$institutionId];
        $types = "i";

        if (!empty($filters['search'])) {
            $sql .= " AND (d.name LIKE ? OR d.recommended_role LIKE ?)";
            $search = '%' . trim($filters['search']) . '%';
            $params[] = $search;
            $params[] = $search;
            $types .= "ss";
        }

        if (isset($filters['is_active']) && $filters['is_active'] !== '') {
            $sql .= " AND d.is_active = ?";
            $params[] = (int)$filters['is_active'];
            $types .= "i";
        }

        $sql .= " GROUP BY d.id ORDER BY d.is_active DESC, d.name ASC";

        $stmt = $conn->prepare($sql);
        if (!$stmt) return [];

        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        $designations = [];
        while ($row = $res->fetch_assoc()) {
            $row['id'] = (int)$row['id'];
            $row['institution_id'] = (int)$row['institution_id'];
            $row['is_active'] = (int)$row['is_active'];
            $row['staff_count'] = (int)$row['staff_count'];
            $designations[] = $row;
        }
        $stmt->close();

        return $designations;
    }

    /**
     * Fetch active designations suitable for staff form dropdown selects.
     */
    public static function getActiveDesignations(mysqli $conn, int $institutionId): array {
        $stmt = $conn->prepare("
            SELECT id, name, recommended_role 
            FROM staff_designations 
            WHERE institution_id = ? AND is_active = 1 
            ORDER BY name ASC
        ");
        if (!$stmt) return [];

        $stmt->bind_param("i", $institutionId);
        $stmt->execute();
        $res = $stmt->get_result();
        $list = [];
        while ($row = $res->fetch_assoc()) {
            $list[] = [
                'id' => (int)$row['id'],
                'name' => $row['name'],
                'recommended_role' => $row['recommended_role'] ?: null
            ];
        }
        $stmt->close();

        return $list;
    }

    /**
     * Get a single designation by ID.
     */
    public static function getDesignationById(mysqli $conn, int $institutionId, int $id): ?array {
        $stmt = $conn->prepare("
            SELECT d.*, COUNT(u.id) AS staff_count
            FROM staff_designations d
            LEFT JOIN users u 
                ON u.institution_id = d.institution_id 
               AND LOWER(REGEXP_REPLACE(TRIM(u.designation), '[[:space:]]+', ' ')) = d.normalized_name
               AND u.role NOT IN ('super_admin', 'institution_admin', 'admin', 'owner', 'student')
            WHERE d.id = ? AND d.institution_id = ?
            GROUP BY d.id
        ");
        if (!$stmt) return null;

        $stmt->bind_param("ii", $id, $institutionId);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res->fetch_assoc();
        $stmt->close();

        if ($row) {
            $row['id'] = (int)$row['id'];
            $row['institution_id'] = (int)$row['institution_id'];
            $row['is_active'] = (int)$row['is_active'];
            $row['staff_count'] = (int)$row['staff_count'];
            return $row;
        }

        return null;
    }

    /**
     * Get all staff members assigned to a designation (normalized match, strictly tenant-scoped).
     * Excludes non-staff roles: super_admin, institution_admin, admin, owner, student.
     */
    public static function getStaffByDesignation(mysqli $conn, int $institutionId, int $designationId): array {
        $desig = self::getDesignationById($conn, $institutionId, $designationId);
        if (!$desig) {
            return [
                'success' => false,
                'code' => 404,
                'message' => 'Designation not found.',
                'data' => []
            ];
        }

        $normalizedName = $desig['normalized_name'];

        $stmt = $conn->prepare("
            SELECT
                u.id,
                u.name,
                u.username,
                u.email,
                u.phone,
                u.role,
                u.designation,
                u.employment_type,
                u.staff_status,
                u.blocked,
                u.profile_photo,
                d.name as department_name,
                GROUP_CONCAT(DISTINCT t.name ORDER BY t.name SEPARATOR ', ') as technology_names
            FROM users u
            LEFT JOIN departments d
                ON u.department_id = d.id
               AND d.institution_id = u.institution_id
            LEFT JOIN user_technologies ut
                ON u.id = ut.user_id
            LEFT JOIN technologies t
                ON ut.technology_id = t.id
               AND EXISTS (
                   SELECT 1 FROM departments td
                   WHERE td.id = t.dept_id
                     AND td.institution_id = u.institution_id
               )
            WHERE u.institution_id = ?
              AND LOWER(REGEXP_REPLACE(TRIM(u.designation), '[[:space:]]+', ' ')) = ?
              AND u.role NOT IN ('super_admin', 'institution_admin', 'admin', 'owner', 'student')
            GROUP BY u.id
            ORDER BY u.name ASC
        ");

        if (!$stmt) {
            return [
                'success' => false,
                'code' => 500,
                'message' => 'Database error preparing staff query: ' . $conn->error,
                'data' => []
            ];
        }

        $stmt->bind_param("is", $institutionId, $normalizedName);
        if (!$stmt->execute()) {
            $err = $stmt->error;
            $stmt->close();
            return [
                'success' => false,
                'code' => 500,
                'message' => 'Database error executing staff query: ' . $err,
                'data' => []
            ];
        }

        $res = $stmt->get_result();
        $staff = [];
        while ($row = $res->fetch_assoc()) {
            $staff[] = [
                'id' => (int)$row['id'],
                'name' => (string)($row['name'] ?? ''),
                'username' => (string)($row['username'] ?? ''),
                'email' => (string)($row['email'] ?? ''),
                'phone' => (string)($row['phone'] ?? ''),
                'role' => (string)($row['role'] ?? ''),
                'designation' => (string)($row['designation'] ?? ''),
                'employment_type' => (string)($row['employment_type'] ?? ''),
                'staff_status' => strtolower((string)($row['staff_status'] ?? 'active')),
                'blocked' => (int)($row['blocked'] ?? 0),
                'department_name' => (string)($row['department_name'] ?? ''),
                'technology_names' => (string)($row['technology_names'] ?? ''),
            ];
        }
        $stmt->close();

        return [
            'success' => true,
            'code' => 200,
            'designation' => [
                'id' => (int)$desig['id'],
                'name' => (string)$desig['name'],
                'normalized_name' => (string)$desig['normalized_name'],
                'staff_count' => count($staff),
            ],
            'data' => $staff,
            'count' => count($staff)
        ];
    }

    /**
     * Create a new designation in the master table.
     */
    public static function createDesignation(mysqli $conn, int $institutionId, string $name, ?string $recommendedRole = null, string $source = 'manual', string $userEmail = ''): array {
        $cleaned = self::cleanName($name);
        if ($cleaned === '') {
            return ['success' => false, 'message' => 'Designation name is required.', 'code' => 400];
        }

        $normKey = self::getNormalizedKey($cleaned);

        // Check uniqueness
        $chk = $conn->prepare("SELECT id FROM staff_designations WHERE institution_id = ? AND normalized_name = ?");
        if (!$chk) return ['success' => false, 'message' => 'Database error.', 'code' => 500];

        $chk->bind_param("is", $institutionId, $normKey);
        $chk->execute();
        if ($chk->get_result()->num_rows > 0) {
            $chk->close();
            return ['success' => false, 'message' => "A designation matching '{$cleaned}' already exists.", 'code' => 409];
        }
        $chk->close();

        $roleVal = null;
        if ($recommendedRole !== null && trim($recommendedRole) !== '') {
            $candidateRole = strtolower(trim($recommendedRole));
            if (!self::isValidRecommendedRole($conn, $institutionId, $candidateRole)) {
                return ['success' => false, 'message' => "Invalid recommended role '{$recommendedRole}'. Must be a valid system or custom role.", 'code' => 400];
            }
            $roleVal = $candidateRole;
        } else {
            $roleVal = self::inferRecommendedRole($cleaned);
        }
        $sourceVal = in_array($source, ['system', 'manual', 'imported'], true) ? $source : 'manual';

        $stmt = $conn->prepare("INSERT INTO staff_designations (institution_id, name, normalized_name, recommended_role, is_active, source) VALUES (?, ?, ?, ?, 1, ?)");
        if (!$stmt) return ['success' => false, 'message' => 'Database error.', 'code' => 500];

        $stmt->bind_param("issss", $institutionId, $cleaned, $normKey, $roleVal, $sourceVal);
        if ($stmt->execute()) {
            $newId = (int)$stmt->insert_id;
            $stmt->close();
            if ($userEmail !== '') {
                logAdminAction($conn, $institutionId, $userEmail, "DESIGNATION_CREATE", "Created designation: '{$cleaned}' (ID: {$newId}, Recommended Role: " . ($roleVal ?: 'None') . ")");
            }
            return ['success' => true, 'message' => 'Designation created successfully.', 'id' => $newId, 'name' => $cleaned];
        }
        $stmt->close();

        return ['success' => false, 'message' => 'Failed to create designation.', 'code' => 500];
    }

    /**
     * Update an existing designation.
     */
    public static function updateDesignation(mysqli $conn, int $institutionId, int $id, string $name, ?string $recommendedRole = null, int $isActive = 1, string $userEmail = ''): array {
        if ($id <= 0) {
            return ['success' => false, 'message' => 'Invalid designation ID.', 'code' => 400];
        }

        $cleaned = self::cleanName($name);
        if ($cleaned === '') {
            return ['success' => false, 'message' => 'Designation name is required.', 'code' => 400];
        }

        $existing = self::getDesignationById($conn, $institutionId, $id);
        if (!$existing) {
            return ['success' => false, 'message' => 'Designation not found.', 'code' => 404];
        }

        $normKey = self::getNormalizedKey($cleaned);

        // Check for collision with other designations in the same institution
        $chk = $conn->prepare("SELECT id FROM staff_designations WHERE institution_id = ? AND normalized_name = ? AND id != ?");
        if ($chk) {
            $chk->bind_param("isi", $institutionId, $normKey, $id);
            $chk->execute();
            if ($chk->get_result()->num_rows > 0) {
                $chk->close();
                return ['success' => false, 'message' => "Another designation matching '{$cleaned}' already exists.", 'code' => 409];
            }
            $chk->close();
        }

        $roleVal = null;
        if ($recommendedRole !== null && trim($recommendedRole) !== '') {
            $candidateRole = strtolower(trim($recommendedRole));
            if (!self::isValidRecommendedRole($conn, $institutionId, $candidateRole)) {
                return ['success' => false, 'message' => "Invalid recommended role '{$recommendedRole}'. Must be a valid system or custom role.", 'code' => 400];
            }
            $roleVal = $candidateRole;
        }
        $activeVal = $isActive ? 1 : 0;

        $stmt = $conn->prepare("UPDATE staff_designations SET name = ?, normalized_name = ?, recommended_role = ?, is_active = ? WHERE id = ? AND institution_id = ?");
        if (!$stmt) return ['success' => false, 'message' => 'Database error.', 'code' => 500];

        $stmt->bind_param("sssiii", $cleaned, $normKey, $roleVal, $activeVal, $id, $institutionId);
        if ($stmt->execute()) {
            $stmt->close();

            // If name changed, synchronize staff records who had the old designation
            if ($existing['name'] !== $cleaned) {
                $updUsers = $conn->prepare("UPDATE users SET designation = ? WHERE institution_id = ? AND LOWER(REGEXP_REPLACE(TRIM(designation), '[[:space:]]+', ' ')) = ?");
                if ($updUsers) {
                    $oldNorm = $existing['normalized_name'];
                    $updUsers->bind_param("sis", $cleaned, $institutionId, $oldNorm);
                    $updUsers->execute();
                    $updUsers->close();
                }
            }

            if ($userEmail !== '') {
                logAdminAction($conn, $institutionId, $userEmail, "DESIGNATION_UPDATE", "Updated designation ID {$id}: '{$cleaned}' (Active: {$activeVal}, Role: " . ($roleVal ?: 'None') . ")");
            }
            return ['success' => true, 'message' => 'Designation updated successfully.'];
        }
        $stmt->close();

        return ['success' => false, 'message' => 'Failed to update designation.', 'code' => 500];
    }

    /**
     * Toggle active status of a designation.
     */
    public static function toggleStatus(mysqli $conn, int $institutionId, int $id, ?int $explicitStatus = null, string $userEmail = ''): array {
        $existing = self::getDesignationById($conn, $institutionId, $id);
        if (!$existing) {
            return ['success' => false, 'message' => 'Designation not found.', 'code' => 404];
        }

        $newStatus = $explicitStatus !== null ? ($explicitStatus ? 1 : 0) : ($existing['is_active'] === 1 ? 0 : 1);
        $stmt = $conn->prepare("UPDATE staff_designations SET is_active = ? WHERE id = ? AND institution_id = ?");
        if (!$stmt) return ['success' => false, 'message' => 'Database error.', 'code' => 500];

        $stmt->bind_param("iii", $newStatus, $id, $institutionId);
        if ($stmt->execute()) {
            $stmt->close();
            $statusLabel = $newStatus === 1 ? 'activated' : 'deactivated';
            if ($userEmail !== '') {
                logAdminAction($conn, $institutionId, $userEmail, "DESIGNATION_TOGGLE", "Designation '{$existing['name']}' {$statusLabel}.");
            }
            return ['success' => true, 'message' => "Designation {$statusLabel} successfully.", 'is_active' => $newStatus];
        }
        $stmt->close();

        return ['success' => false, 'message' => 'Failed to toggle status.', 'code' => 500];
    }

    /**
     * Delete a designation if and only if no staff members are assigned to it.
     */
    public static function deleteDesignation(mysqli $conn, int $institutionId, int $id, string $userEmail = ''): array {
        $existing = self::getDesignationById($conn, $institutionId, $id);
        if (!$existing) {
            return ['success' => false, 'message' => 'Designation not found.', 'code' => 404];
        }

        if ($existing['staff_count'] > 0) {
            return [
                'success' => false, 
                'message' => "Cannot delete '{$existing['name']}': {$existing['staff_count']} staff member(s) currently hold this title. Deactivate it instead to prevent future assignments.",
                'code' => 409
            ];
        }

        $stmt = $conn->prepare("DELETE FROM staff_designations WHERE id = ? AND institution_id = ?");
        if (!$stmt) return ['success' => false, 'message' => 'Database error.', 'code' => 500];

        $stmt->bind_param("ii", $id, $institutionId);
        if ($stmt->execute()) {
            $stmt->close();
            if ($userEmail !== '') {
                logAdminAction($conn, $institutionId, $userEmail, "DESIGNATION_DELETE", "Deleted designation '{$existing['name']}' (ID: {$id}).");
            }
            return ['success' => true, 'message' => 'Designation deleted successfully.'];
        }
        $stmt->close();

        return ['success' => false, 'message' => 'Failed to delete designation.', 'code' => 500];
    }

    /**
     * Find an existing designation by name or register a new one.
     */
    public static function findOrCreate(mysqli $conn, int $institutionId, string $name, ?string $recommendedRole = null, string $source = 'manual'): array {
        $cleaned = self::cleanName($name);
        if ($cleaned === '') {
            return ['success' => false, 'message' => 'Empty designation name.'];
        }

        $normKey = self::getNormalizedKey($cleaned);
        $safeMap = self::getSafeDesignationCanonicalMap();
        if (isset($safeMap[$normKey]) && self::getNormalizedKey($safeMap[$normKey]) !== $normKey) {
            $cleaned = $safeMap[$normKey];
            $normKey = self::getNormalizedKey($cleaned);
        }

        $stmt = $conn->prepare("SELECT id, name, recommended_role, is_active FROM staff_designations WHERE institution_id = ? AND normalized_name = ?");
        if ($stmt) {
            $stmt->bind_param("is", $institutionId, $normKey);
            $stmt->execute();
            $res = $stmt->get_result();
            $row = $res->fetch_assoc();
            $stmt->close();

            if ($row) {
                return [
                    'success' => true,
                    'created' => false,
                    'id' => (int)$row['id'],
                    'name' => $row['name'],
                    'recommended_role' => $row['recommended_role'] ?: null
                ];
            }
        }

        $roleVal = null;
        if ($recommendedRole !== null && trim($recommendedRole) !== '') {
            $candidateRole = strtolower(trim($recommendedRole));
            $roleVal = self::isValidRecommendedRole($conn, $institutionId, $candidateRole) ? $candidateRole : self::inferRecommendedRole($cleaned);
        } else {
            $roleVal = self::inferRecommendedRole($cleaned);
        }
        $sourceVal = in_array($source, ['system', 'manual', 'imported'], true) ? $source : 'manual';

        $ins = $conn->prepare("INSERT INTO staff_designations (institution_id, name, normalized_name, recommended_role, is_active, source) VALUES (?, ?, ?, ?, 1, ?)");
        if ($ins) {
            $ins->bind_param("issss", $institutionId, $cleaned, $normKey, $roleVal, $sourceVal);
            if ($ins->execute()) {
                $newId = (int)$ins->insert_id;
                $ins->close();
                return [
                    'success' => true,
                    'created' => true,
                    'id' => $newId,
                    'name' => $cleaned,
                    'recommended_role' => $roleVal
                ];
            }
            $ins->close();
        }

        return ['success' => false, 'message' => 'Could not register designation.'];
    }

    /**
     * Check if two designation titles represent sensitive hierarchy or rank differences that must not be merged.
     */
    public static function isHierarchySensitive(string $title1, string $title2): bool {
        $n1 = self::getNormalizedKey($title1);
        $n2 = self::getNormalizedKey($title2);
        if ($n1 === $n2) return false;

        $safeMap = self::getSafeDesignationCanonicalMap();
        $c1 = isset($safeMap[$n1]) ? self::getNormalizedKey($safeMap[$n1]) : $n1;
        $c2 = isset($safeMap[$n2]) ? self::getNormalizedKey($safeMap[$n2]) : $n2;
        if ($c1 === $c2) return false;

        $strictPairs = [
            ['lecturer', 'senior lecturer'],
            ['instructor', 'senior instructor'],
            ['instructor', 'junior instructor'],
            ['junior instructor', 'senior instructor'],
            ['lab assistant', 'lab attendant'],
            ['assistant it officer', 'it officer'],
            ['associate head of department', 'head of department'],
            ['principal', 'vice principal'],
            ['accountant', 'chief finance officer'],
            ['director', 'deputy director'],
            ['director', 'assistant director'],
        ];

        foreach ($strictPairs as $pair) {
            if (($n1 === $pair[0] && $n2 === $pair[1]) || ($n1 === $pair[1] && $n2 === $pair[0])) {
                return true;
            }
        }

        $hierarchyWords = ['senior', 'junior', 'assistant', 'associate', 'attendant', 'chief', 'head', 'vice', 'deputy'];
        $words1 = preg_split('/\s+/', $n1);
        $words2 = preg_split('/\s+/', $n2);

        $h1 = array_intersect($words1, $hierarchyWords);
        $h2 = array_intersect($words2, $hierarchyWords);

        sort($h1);
        sort($h2);
        return $h1 !== $h2;
    }

    /**
     * Apply direct canonicalization cleanup across institutions or for a specific institution.
     */
    public static function applyCanonicalCleanup(mysqli $conn, ?int $institutionId = null, string $userEmail = ''): array {
        $safeMap = self::getSafeDesignationCanonicalMap();

        $institutions = [];
        if ($institutionId !== null && $institutionId > 0) {
            $institutions[] = (int)$institutionId;
        } else {
            $instRes = $conn->query("SELECT id FROM institutions");
            if (!$instRes) {
                return ['success' => false, 'message' => 'Failed to fetch institutions: ' . $conn->error];
            }
            while ($row = $instRes->fetch_assoc()) {
                $institutions[] = (int)$row['id'];
            }
        }

        if (empty($institutions)) {
            return ['success' => true, 'total_cleaned' => 0, 'total_staff_affected' => 0];
        }

        $updUserStmt = $conn->prepare("
            UPDATE users
            SET designation = ?
            WHERE institution_id = ?
              AND (LOWER(TRIM(designation)) = ? OR LOWER(REPLACE(REPLACE(TRIM(designation), '   ', ' '), '  ', ' ')) = ?)
              AND role NOT IN ('super_admin', 'institution_admin', 'admin', 'owner', 'student')
        ");
        if (!$updUserStmt) {
            return ['success' => false, 'message' => 'Failed to prepare user update statement: ' . $conn->error];
        }

        $chkMasterStmt = $conn->prepare("
            SELECT id FROM staff_designations
            WHERE institution_id = ? AND normalized_name = ? AND is_active = 1
        ");
        if (!$chkMasterStmt) {
            $updUserStmt->close();
            return ['success' => false, 'message' => 'Failed to prepare master check statement: ' . $conn->error];
        }

        $findCanonicalStmt = $conn->prepare("
            SELECT id, is_active FROM staff_designations
            WHERE institution_id = ? AND normalized_name = ?
        ");
        if (!$findCanonicalStmt) {
            $updUserStmt->close();
            $chkMasterStmt->close();
            return ['success' => false, 'message' => 'Failed to prepare canonical search statement: ' . $conn->error];
        }

        $insCanonicalStmt = $conn->prepare("
            INSERT INTO staff_designations (institution_id, name, normalized_name, recommended_role, is_active, source)
            VALUES (?, ?, ?, ?, 1, 'manual')
            ON DUPLICATE KEY UPDATE is_active = 1
        ");
        if (!$insCanonicalStmt) {
            $updUserStmt->close();
            $chkMasterStmt->close();
            $findCanonicalStmt->close();
            return ['success' => false, 'message' => 'Failed to prepare canonical insert statement: ' . $conn->error];
        }

        $reactivateCanonicalStmt = $conn->prepare("
            UPDATE staff_designations
            SET is_active = 1
            WHERE id = ? AND is_active = 0
        ");
        if (!$reactivateCanonicalStmt) {
            $updUserStmt->close();
            $chkMasterStmt->close();
            $findCanonicalStmt->close();
            $insCanonicalStmt->close();
            return ['success' => false, 'message' => 'Failed to prepare canonical reactivation statement: ' . $conn->error];
        }

        $deactMasterStmt = $conn->prepare("
            UPDATE staff_designations
            SET is_active = 0
            WHERE institution_id = ?
              AND normalized_name = ?
              AND id != ?
        ");
        if (!$deactMasterStmt) {
            $updUserStmt->close();
            $chkMasterStmt->close();
            $findCanonicalStmt->close();
            $insCanonicalStmt->close();
            $reactivateCanonicalStmt->close();
            return ['success' => false, 'message' => 'Failed to prepare master deactivation statement: ' . $conn->error];
        }

        $totalCleaned = 0;
        $totalStaff = 0;
        $affectedByInst = [];

        $conn->begin_transaction();
        try {
            foreach ($institutions as $instId) {
                foreach ($safeMap as $rawKey => $canonicalTitle) {
                    $canonicalNorm = self::getNormalizedKey($canonicalTitle);
                    if ($rawKey === $canonicalNorm) {
                        continue;
                    }

                    $updUserStmt->bind_param("siss", $canonicalTitle, $instId, $rawKey, $rawKey);
                    if (!$updUserStmt->execute()) {
                        throw new RuntimeException("Staff update failed: " . $updUserStmt->error);
                    }
                    $affectedStaff = $updUserStmt->affected_rows;
                    $totalStaff += $affectedStaff;

                    $chkMasterStmt->bind_param("is", $instId, $rawKey);
                    if (!$chkMasterStmt->execute()) {
                        throw new RuntimeException("Master check failed: " . $chkMasterStmt->error);
                    }
                    $dirtyRow = $chkMasterStmt->get_result()->fetch_assoc();

                    if ($affectedStaff > 0 || $dirtyRow) {
                        $totalCleaned++;
                        if (!isset($affectedByInst[$instId])) {
                            $affectedByInst[$instId] = ['cleaned' => 0, 'staff' => 0];
                        }
                        $affectedByInst[$instId]['cleaned']++;
                        $affectedByInst[$instId]['staff'] += $affectedStaff;

                        $findCanonicalStmt->bind_param("is", $instId, $canonicalNorm);
                        if (!$findCanonicalStmt->execute()) {
                            throw new RuntimeException("Canonical search failed: " . $findCanonicalStmt->error);
                        }
                        $canonRow = $findCanonicalStmt->get_result()->fetch_assoc();

                        $canonicalId = (int)($canonRow['id'] ?? 0);
                        if ($canonicalId === 0) {
                            $cleanedTitle = self::cleanName($canonicalTitle);
                            $role = self::inferRecommendedRole($cleanedTitle);
                            $insCanonicalStmt->bind_param("isss", $instId, $cleanedTitle, $canonicalNorm, $role);
                            if (!$insCanonicalStmt->execute()) {
                                throw new RuntimeException("Canonical insert failed: " . $insCanonicalStmt->error);
                            }
                            $canonicalId = (int)$conn->insert_id;
                        } else {
                            if ((int)($canonRow['is_active'] ?? 1) === 0) {
                                $reactivateCanonicalStmt->bind_param("i", $canonicalId);
                                if (!$reactivateCanonicalStmt->execute()) {
                                    throw new RuntimeException("Canonical reactivation failed: " . $reactivateCanonicalStmt->error);
                                }
                            }
                        }

                        if ($dirtyRow && $canonicalId > 0 && (int)$dirtyRow['id'] !== $canonicalId) {
                            $deactMasterStmt->bind_param("isi", $instId, $rawKey, $canonicalId);
                            if (!$deactMasterStmt->execute()) {
                                throw new RuntimeException("Master deactivation failed: " . $deactMasterStmt->error);
                            }
                        }
                    }
                }
            }

            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            $updUserStmt->close();
            $chkMasterStmt->close();
            $findCanonicalStmt->close();
            $insCanonicalStmt->close();
            $reactivateCanonicalStmt->close();
            $deactMasterStmt->close();
            return ['success' => false, 'message' => 'Transaction failed: ' . $e->getMessage()];
        }

        $updUserStmt->close();
        $chkMasterStmt->close();
        $findCanonicalStmt->close();
        $insCanonicalStmt->close();
        $reactivateCanonicalStmt->close();
        $deactMasterStmt->close();

        if ($userEmail !== '') {
            foreach ($affectedByInst as $auditInstId => $stats) {
                if ($stats['cleaned'] > 0 || $stats['staff'] > 0) {
                    logAdminAction($conn, $auditInstId, $userEmail, "DESIGNATION_CLEANUP", "Canonicalized {$stats['cleaned']} designation(s) affecting {$stats['staff']} staff.");
                }
            }
        }

        return [
            'success' => true,
            'total_cleaned' => $totalCleaned,
            'total_staff_affected' => $totalStaff
        ];
    }
}
