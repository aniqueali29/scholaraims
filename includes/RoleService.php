<?php
/**
 * ScholarAIMS - Role-Based Access Control (RBAC) & Authority Permissions Service
 * 
 * Manages institution-owned authority roles, permission validation, designations, and audit logging.
 */

require_once __DIR__ . '/app_context.php';
require_once __DIR__ . '/DesignationService.php';
require_once __DIR__ . '/RolePermissionCatalog.php';

class RoleService {

    /**
     * Canonical permission key-to-label catalog.
     */
    public static function getModuleCatalog(): array {
        return RolePermissionCatalog::MODULES;
    }

    /**
     * Canonical permission groups shared with staff access management.
     */
    public static function getPermissionCategories(): array {
        return RolePermissionCatalog::CATEGORIES;
    }

    /**
     * List of allowed module slugs for whitelist validation.
     */
    public static function getAllowedModules(): array {
        return array_keys(self::getModuleCatalog());
    }

    /** Permissions that the current actor is allowed to delegate to another role. */
    public static function getAssignablePermissions(string $callerRole, array $callerPermissions): array {
        $allowed = self::getAllowedModules();
        if (strtolower(trim($callerRole)) === 'super_admin') {
            return $allowed;
        }

        $protected = RolePermissionCatalog::protectedPermissions();
        $allowed = array_values(array_diff($allowed, $protected));
        return in_array('all', $callerPermissions, true)
            ? $allowed
            : array_values(array_intersect($allowed, $callerPermissions));
    }

    /** Prevent lower-authority role managers from editing or deleting stronger roles. */
    public static function canManagePermissionSet(string $permissions, string $callerRole, array $callerPermissions): bool {
        if (strtolower(trim($callerRole)) === 'super_admin') {
            return true;
        }
        $current = array_values(array_filter(array_map('trim', explode(',', $permissions))));
        return !in_array('all', $current, true)
            && !array_diff($current, self::getAssignablePermissions($callerRole, $callerPermissions));
    }

    /** Initial role templates used only while provisioning a new institution. */
    public static function getSystemRolesMap(): array {
        return ['super_admin' => [
            'name' => 'Super Admin',
            'perms' => 'all',
            'default_designation' => 'Administrator',
        ]] + RolePermissionCatalog::systemRoles();
    }

    /** Provision editable starter roles once for a new institution. */
    public static function seedInitialRoles(mysqli $conn, int $institutionId): bool {
        if ($institutionId <= 0) return false;

        $existsStmt = $conn->prepare("SELECT id FROM roles WHERE institution_id = ? AND role_slug = ? LIMIT 1");
        $stmt = $conn->prepare("INSERT INTO roles (institution_id, role_name, role_slug, permissions, default_designation, is_system, is_department_head) VALUES (?, ?, ?, ?, ?, 0, ?)");
        if (!$existsStmt || !$stmt) return false;

        foreach (self::getSystemRolesMap() as $slug => $data) {
            $existsStmt->bind_param('is', $institutionId, $slug);
            $existsStmt->execute();
            if ($existsStmt->get_result()->num_rows > 0) continue;
            $designation = $data['default_designation'] ?? null;
            $isDepartmentHead = $slug !== 'hod' && (str_ends_with($slug, '_hod') || str_starts_with(strtolower((string)$data['name']), 'head of '));
            $headFlag = $isDepartmentHead ? 1 : 0;
            $stmt->bind_param('issssi', $institutionId, $data['name'], $slug, $data['perms'], $designation, $headFlag);
            if (!$stmt->execute()) {
                $stmt->close();
                $existsStmt->close();
                return false;
            }
            if ($isDepartmentHead && !self::syncRoleDepartment($conn, $institutionId, (int)$stmt->insert_id, (string)$data['name'], true)['success']) {
                $stmt->close();
                $existsStmt->close();
                return false;
            }
        }
        $stmt->close();
        $existsStmt->close();
        return true;
    }

    /** Return institution roles without recreating or rewriting deleted roles. */
    public static function syncAndGetRoles(mysqli $conn, int $institutionId): array {
        $rolesStmt = $conn->prepare("SELECT * FROM roles WHERE institution_id = ? ORDER BY role_name ASC");
        if (!$rolesStmt) {
            return [];
        }
        $rolesStmt->bind_param("i", $institutionId);
        $rolesStmt->execute();
        $roles = $rolesStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $rolesStmt->close();
        return $roles;
    }

    /**
     * Create a new custom authority role.
     */
    public static function createRole(mysqli $conn, int $institutionId, string $name, string $slug, string $userEmail, ?string $defaultDesignation = null, bool $isDepartmentHead = false): array {
        $name = trim($name);
        $slug = trim($slug);
        $defaultDesignation = $defaultDesignation !== null ? trim($defaultDesignation) : null;
        if ($defaultDesignation === '') {
            $defaultDesignation = null;
        }

        // Slug Format Validation
        if (!preg_match('/^[a-z0-9_]{3,20}$/', $slug)) {
            return ['success' => false, 'message' => 'Invalid Slug: Must be 3-20 characters (a-z, 0-9, _)', 'code' => 400];
        }

        if ($slug === 'student') {
            return ['success' => false, 'message' => 'The student slug is reserved for student portal accounts.', 'code' => 409];
        }

        if (empty($name)) {
            return ['success' => false, 'message' => 'Role Name is required', 'code' => 400];
        }

        // Duplicate name/slug collision check
        $chk = $conn->prepare("SELECT id FROM roles WHERE (role_slug = ? OR role_name = ?) AND institution_id = ?");
        if (!$chk) {
            return ['success' => false, 'message' => 'Database error', 'code' => 500];
        }
        $chk->bind_param("ssi", $slug, $name, $institutionId);
        $chk->execute();
        if ($chk->get_result()->num_rows > 0) {
            $chk->close();
            return ['success' => false, 'message' => 'A role with this name or slug already exists.', 'code' => 409];
        }
        $chk->close();

        $stmt = $conn->prepare("INSERT INTO roles (institution_id, role_name, role_slug, permissions, default_designation, is_system, is_department_head) VALUES (?, ?, ?, '', ?, 0, ?)");
        if (!$stmt) {
            return ['success' => false, 'message' => 'Database error', 'code' => 500];
        }
        $headFlag = $isDepartmentHead ? 1 : 0;
        $stmt->bind_param("isssi", $institutionId, $name, $slug, $defaultDesignation, $headFlag);
        if ($stmt->execute()) {
            $roleId = (int)$stmt->insert_id;
            $stmt->close();
            $departmentSync = self::syncRoleDepartment($conn, $institutionId, $roleId, $name, $isDepartmentHead);
            if (!$departmentSync['success']) {
                $cleanup = $conn->prepare("DELETE FROM roles WHERE id = ? AND institution_id = ?");
                $cleanup->bind_param('ii', $roleId, $institutionId);
                $cleanup->execute();
                $cleanup->close();
                return $departmentSync;
            }
            if (!empty($defaultDesignation)) {
                DesignationService::findOrCreate($conn, $institutionId, $defaultDesignation, $slug, 'manual');
            }
            $logMsg = "Created role: $name (Slug: $slug" . ($defaultDesignation ? ", Default Title: $defaultDesignation" : "") . ")";
            logAdminAction($conn, $institutionId, $userEmail, "ROLE_CREATE", $logMsg);
            return ['success' => true, 'message' => 'Role created successfully. You can now configure permissions.'];
        }
        $stmt->close();

        return ['success' => false, 'message' => 'Database error: Role creation failed.', 'code' => 500];
    }

    /**
     * Fetch role metadata by ID for editing.
     */
    public static function getRoleForEdit(mysqli $conn, int $institutionId, int $roleId): ?array {
        $stmt = $conn->prepare("SELECT * FROM roles WHERE id = ? AND institution_id = ?");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param("ii", $roleId, $institutionId);
        $stmt->execute();
        $role = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return $role ?: null;
    }

    /**
     * Alias for getRoleForEdit.
     */
    public static function getRole(mysqli $conn, int $institutionId, int $roleId): ?array {
        return self::getRoleForEdit($conn, $institutionId, $roleId);
    }

    /**
     * Get count of assigned staff per role slug for an institution.
     */
    public static function getRoleStaffCounts(mysqli $conn, int $institutionId): array {
        $counts = [];
        $stmt = $conn->prepare("SELECT role, COUNT(*) as staff_count FROM users WHERE institution_id = ? AND role IS NOT NULL AND TRIM(role) != '' GROUP BY role");
        if ($stmt) {
            $stmt->bind_param("i", $institutionId);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $counts[strtolower((string)$row['role'])] = (int)$row['staff_count'];
            }
            $stmt->close();
        }
        return $counts;
    }

    /**
     * Render the HTML checkbox grid for role permission configuration modal.
     */
    public static function renderRoleEditHtml(array $role, array $designations = [], ?array $visiblePermissions = null): string {
        $currentPerms = RolePermissionCatalog::canonicalGrants(explode(',', (string)($role['permissions'] ?? '')));
        $fullModulesList = self::getModuleCatalog();
        $permissionCategories = self::getPermissionCategories();
        $roleName = htmlspecialchars((string)($role['role_name'] ?? 'Role'));
        $defaultDesig = htmlspecialchars((string)($role['default_designation'] ?? ''));
        $isDepartmentHead = (int)($role['is_department_head'] ?? 0) === 1;

        $categorizedKeys = [];
        foreach ($permissionCategories as $permissionKeys) {
            $categorizedKeys = array_merge($categorizedKeys, $permissionKeys);
        }
        $uncategorizedKeys = array_values(array_diff(array_keys($fullModulesList), $categorizedKeys));
        if ($uncategorizedKeys) {
            $permissionCategories['Other Permissions'] = $uncategorizedKeys;
        }

        $html = "<div class='text-muted small mb-3'>Role · <b class='text-slate-800'>{$roleName}</b></div>";

        $html .= "<div class='role-editor-settings'><div>";
        $html .= "<label class='form-label small fw-bold mb-1' for='edit_role_default_desig'><i class='ti ti-briefcase text-primary me-1'></i>Official Designation</label>";
        $html .= "<select name='default_designation' id='edit_role_default_desig' class='form-select rounded-3' required>";
        $html .= "<option value=''>-- Select from Designation Master --</option>";
        foreach ($designations as $designation) {
            $name = trim((string)($designation['name'] ?? ''));
            if ($name === '') continue;
            $isActive = (int)($designation['is_active'] ?? 1) === 1;
            $isSelected = strcasecmp($name, html_entity_decode($defaultDesig, ENT_QUOTES, 'UTF-8')) === 0;
            if (!$isActive && !$isSelected) continue;

            $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
            $selected = $isSelected ? ' selected' : '';
            $status = $isActive ? '' : ' (Inactive)';
            $html .= "<option value='{$safeName}'{$selected}>{$safeName}{$status}</option>";
        }
        $html .= "<option value='__add_new_designation__'>+ Add New Designation...</option>";
        $html .= "</select>";
        $html .= "<div class='text-muted small mt-1'>Select a title or add a new designation.</div>";
        $html .= "</div>";

        $checked = $isDepartmentHead ? ' checked' : '';
        $html .= "<div class='role-head-option'>";
        $html .= "<div class='form-check form-switch mb-0'>";
        $html .= "<input class='form-check-input' type='checkbox' role='switch' name='is_department_head' value='1' id='edit_role_department_head'{$checked}>";
        $html .= "<label class='form-check-label fw-semibold' for='edit_role_department_head'>Department Head role</label>";
        $html .= "</div><div class='text-muted small mt-1'>Creates a department for this role in Staff Management.</div></div></div>";

        $allowed = array_diff(array_keys($fullModulesList), array_keys(RolePermissionCatalog::LEGACY_ALIASES));
        if ($visiblePermissions !== null) $allowed = array_intersect($allowed, $visiblePermissions);
        $categories = array_map(static fn($keys) => array_intersect($keys, $allowed), $permissionCategories);
        $renderEditor = require __DIR__ . '/../student_management/views/settings/staff/permission_editor.php';
        ob_start();
        $renderEditor('edit_role', $categories, $fullModulesList, $currentPerms);
        $html .= ob_get_clean();
        return $html;
    }

    /**
     * Update permissions and default designation with whitelist validation.
     */
    public static function updatePermissions(
        mysqli $conn,
        int $institutionId,
        int $roleId,
        array $submittedPerms,
        string $userEmail,
        string $callerRole,
        array $callerPermissions,
        ?string $defaultDesignation = null,
        ?bool $isDepartmentHead = null
    ): array {
        if ($roleId <= 0) {
            return ['success' => false, 'message' => 'Role ID missing', 'code' => 400];
        }

        $allowedModules = self::getAllowedModules();
        $isSuperAdmin = strtolower(trim($callerRole)) === 'super_admin';
        $assignableModules = self::getAssignablePermissions($callerRole, $callerPermissions);
        $requestedAll = in_array('all', $submittedPerms, true);
        $validPerms = $requestedAll && $isSuperAdmin
            ? ['all']
            : array_values(array_intersect($submittedPerms, $assignableModules));
        $knownRequestedPerms = array_values(array_intersect($submittedPerms, array_merge($allowedModules, ['all'])));
        if (($requestedAll && !$isSuperAdmin) || array_diff($knownRequestedPerms, $validPerms)) {
            return ['success' => false, 'message' => 'You cannot grant permissions that you do not hold.', 'code' => 403];
        }
        $perms = implode(',', $validPerms);

        $defaultDesignation = $defaultDesignation !== null ? trim($defaultDesignation) : null;
        if ($defaultDesignation === '') {
            $defaultDesignation = null;
        }

        $rStmt = $conn->prepare("SELECT role_name, role_slug, permissions, default_designation, is_department_head FROM roles WHERE id = ? AND institution_id = ?");
        if (!$rStmt) {
            return ['success' => false, 'message' => 'Database error', 'code' => 500];
        }
        $rStmt->bind_param("ii", $roleId, $institutionId);
        $rStmt->execute();
        $rData = $rStmt->get_result()->fetch_assoc();
        $rStmt->close();

        if (!$rData) {
            return ['success' => false, 'message' => 'Role not found.', 'code' => 404];
        }

        if (!self::canManagePermissionSet((string)($rData['permissions'] ?? ''), $callerRole, $callerPermissions)) {
            return ['success' => false, 'message' => 'This role contains permissions above your authority.', 'code' => 403];
        }

        $rName = $rData['role_name'] ?? 'Role';

        if (self::roleCanManage((string)($rData['permissions'] ?? ''))
            && !self::roleCanManage($perms)
            && !self::hasAnotherManagerRole($conn, $institutionId, $roleId)) {
            return ['success' => false, 'message' => 'Create or configure another role with Roles & Permissions Management before removing this access.', 'code' => 409];
        }

        $previousHeadFlag = (int)($rData['is_department_head'] ?? 0);
        $headFlag = $isDepartmentHead === null ? $previousHeadFlag : ($isDepartmentHead ? 1 : 0);
        $stmt = $conn->prepare("UPDATE roles SET permissions = ?, default_designation = ?, is_system = 0, is_department_head = ? WHERE id = ? AND institution_id = ?");
        if (!$stmt) {
            return ['success' => false, 'message' => 'Database error', 'code' => 500];
        }
        $stmt->bind_param("ssiii", $perms, $defaultDesignation, $headFlag, $roleId, $institutionId);
        if ($stmt->execute()) {
            $departmentSync = self::syncRoleDepartment($conn, $institutionId, $roleId, (string)$rName, $headFlag === 1);
            if (!$departmentSync['success']) {
                $previousPermissions = (string)($rData['permissions'] ?? '');
                $previousDesignation = $rData['default_designation'] ?? null;
                $revert = $conn->prepare("UPDATE roles SET permissions = ?, default_designation = ?, is_department_head = ? WHERE id = ? AND institution_id = ?");
                $revert->bind_param('ssiii', $previousPermissions, $previousDesignation, $previousHeadFlag, $roleId, $institutionId);
                $revert->execute();
                $revert->close();
                $stmt->close();
                return $departmentSync;
            }
            if (!empty($defaultDesignation)) {
                DesignationService::findOrCreate($conn, $institutionId, $defaultDesignation, $rData['role_slug'] ?? null, 'manual');
            }
            if ($stmt->affected_rows === 0) {
                if (($rData['permissions'] ?? '') === $perms && ($rData['default_designation'] ?? null) === $defaultDesignation && $previousHeadFlag === $headFlag) {
                    $stmt->close();
                    return ['success' => true, 'message' => 'No changes were made. Role configuration is already up to date.'];
                }
            }
            $stmt->close();

            $logMsg = "Updated permissions for role: $rName (ID: $roleId). New set: [$perms]" . ($defaultDesignation ? ", Designation: $defaultDesignation" : "");
            logAdminAction($conn, $institutionId, $userEmail, "ROLE_PERM_UPDATE", $logMsg);
            return ['success' => true, 'message' => 'Permissions and designation updated successfully.'];
        }
        $stmt->close();

        return ['success' => false, 'message' => 'DB update failed.', 'code' => 500];
    }

    /** Delete an unassigned role while preserving at least one role-management authority. */
    public static function deleteRole(
        mysqli $conn,
        int $institutionId,
        int $roleId,
        string $userEmail,
        string $callerRole,
        array $callerPermissions
    ): array {
        if ($roleId <= 0) {
            return ['success' => false, 'message' => 'Role ID missing', 'code' => 400];
        }

        $roleStmt = $conn->prepare("SELECT role_slug, permissions FROM roles WHERE id = ? AND institution_id = ? LIMIT 1");
        if (!$roleStmt) {
            return ['success' => false, 'message' => 'Database error', 'code' => 500];
        }
        $roleStmt->bind_param("ii", $roleId, $institutionId);
        $roleStmt->execute();
        $role = $roleStmt->get_result()->fetch_assoc();
        $roleStmt->close();

        if (!$role) {
            return ['success' => false, 'message' => 'Role not found.', 'code' => 404];
        }
        if (!self::canManagePermissionSet((string)($role['permissions'] ?? ''), $callerRole, $callerPermissions)) {
            return ['success' => false, 'message' => 'This role contains permissions above your authority.', 'code' => 403];
        }
        $roleSlug = strtolower(trim((string)($role['role_slug'] ?? '')));
        $countStmt = $conn->prepare("SELECT COUNT(*) AS c FROM users WHERE institution_id = ? AND LOWER(role) = ?");
        if (!$countStmt) {
            return ['success' => false, 'message' => 'Database error', 'code' => 500];
        }
        $countStmt->bind_param("is", $institutionId, $roleSlug);
        $countStmt->execute();
        $assigned = (int)($countStmt->get_result()->fetch_assoc()['c'] ?? 0);
        $countStmt->close();
        if ($assigned > 0) {
            return [
                'success' => false,
                'message' => "Cannot delete this role because {$assigned} staff member(s) are assigned to it. Reassign them first.",
                'code' => 409
            ];
        }

        if (self::roleCanManage((string)($role['permissions'] ?? ''))
            && !self::hasAnotherManagerRole($conn, $institutionId, $roleId)) {
            return ['success' => false, 'message' => 'This is the last role that can manage roles. Configure another management role before deleting it.', 'code' => 409];
        }

        $departmentStmt = $conn->prepare("SELECT sd.id, COUNT(u.id) AS assigned FROM staff_departments sd LEFT JOIN users u ON u.institution_id = sd.institution_id AND u.staff_department_id = sd.id WHERE sd.institution_id = ? AND sd.source_role_id = ? GROUP BY sd.id LIMIT 1");
        $departmentStmt->bind_param('ii', $institutionId, $roleId);
        $departmentStmt->execute();
        $roleDepartment = $departmentStmt->get_result()->fetch_assoc();
        $departmentStmt->close();
        if ($roleDepartment && (int)$roleDepartment['assigned'] > 0) {
            return ['success' => false, 'message' => 'Transfer assigned staff to another department before deleting this head role.', 'code' => 409];
        }
        if ($roleDepartment) {
            $deleteDepartment = $conn->prepare("DELETE FROM staff_departments WHERE id = ? AND institution_id = ?");
            $departmentId = (int)$roleDepartment['id'];
            $deleteDepartment->bind_param('ii', $departmentId, $institutionId);
            $deleteDepartment->execute();
            $deleteDepartment->close();
        }

        $stmt = $conn->prepare("DELETE FROM roles WHERE id = ? AND institution_id = ?");
        if (!$stmt) {
            return ['success' => false, 'message' => 'Database error', 'code' => 500];
        }
        $stmt->bind_param("ii", $roleId, $institutionId);
        if ($stmt->execute()) {
            $affected = $stmt->affected_rows;
            $stmt->close();
            if ($affected > 0) {
                $clearRecommendations = $conn->prepare("UPDATE staff_designations SET recommended_role = NULL WHERE institution_id = ? AND LOWER(recommended_role) = ?");
                if ($clearRecommendations) {
                    $clearRecommendations->bind_param('is', $institutionId, $roleSlug);
                    $clearRecommendations->execute();
                    $clearRecommendations->close();
                }
                logAdminAction($conn, $institutionId, $userEmail, "ROLE_DELETE", "Deleted role with ID: $roleId");
                return ['success' => true, 'message' => 'Role deleted.'];
            } else {
                return ['success' => false, 'message' => 'Role not found.', 'code' => 404];
            }
        }
        $stmt->close();

        return ['success' => false, 'message' => 'Delete failed.', 'code' => 500];
    }

    private static function roleCanManage(string $permissions): bool {
        $items = array_values(array_filter(array_map('trim', explode(',', $permissions))));
        return in_array('all', $items, true) || in_array('role_management', $items, true);
    }

    private static function syncRoleDepartment(mysqli $conn, int $institutionId, int $roleId, string $roleName, bool $enabled): array {
        if (!$enabled) {
            $stmt = $conn->prepare("SELECT sd.id, COUNT(u.id) AS assigned FROM staff_departments sd LEFT JOIN users u ON u.institution_id = sd.institution_id AND u.staff_department_id = sd.id WHERE sd.institution_id = ? AND sd.source_role_id = ? GROUP BY sd.id LIMIT 1");
            $stmt->bind_param('ii', $institutionId, $roleId);
            $stmt->execute();
            $department = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($department && (int)$department['assigned'] > 0) {
                return ['success' => false, 'message' => 'Transfer assigned staff before disabling this Department Head role.', 'code' => 409];
            }
            if ($department) {
                $delete = $conn->prepare("DELETE FROM staff_departments WHERE id = ? AND institution_id = ?");
                $departmentId = (int)$department['id'];
                $delete->bind_param('ii', $departmentId, $institutionId);
                $delete->execute();
                $delete->close();
            }
            return ['success' => true];
        }

        $departmentName = trim($roleName);
        if (preg_match('/^head\s+of\s+(.+)$/i', $departmentName, $matches)) {
            $departmentName = trim($matches[1]);
        } elseif (preg_match('/^(.+?)\s+head$/i', $departmentName, $matches)) {
            $departmentName = trim($matches[1]);
        }
        if ($departmentName === '') {
            return ['success' => false, 'message' => 'This role needs a clear name before it can define a department.', 'code' => 400];
        }

        $stmt = $conn->prepare("INSERT INTO staff_departments (institution_id, source_role_id, name, display_order, is_active) VALUES (?, ?, ?, 100, 1) ON DUPLICATE KEY UPDATE name = VALUES(name), is_active = 1");
        $stmt->bind_param('iis', $institutionId, $roleId, $departmentName);
        $ok = $stmt->execute();
        $error = $stmt->error;
        $stmt->close();
        return $ok
            ? ['success' => true]
            : ['success' => false, 'message' => 'Unable to create the role-backed department: ' . $error, 'code' => 409];
    }

    private static function hasAnotherManagerRole(mysqli $conn, int $institutionId, int $excludedRoleId): bool {
        $stmt = $conn->prepare("SELECT id, permissions FROM roles WHERE institution_id = ? AND id <> ?");
        if (!$stmt) return false;
        $stmt->bind_param('ii', $institutionId, $excludedRoleId);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            if (self::roleCanManage((string)($row['permissions'] ?? ''))) {
                $stmt->close();
                return true;
            }
        }
        $stmt->close();
        return false;
    }
}
