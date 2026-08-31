<?php
/**
 * ScholarAIMS - Role-Based Access Control (RBAC) & Authority Permissions Service
 * 
 * Manages institutional authority roles, system role auto-seeding & permission syncing,
 * 24-module permission matrix validation, custom role lifecycle, and audit logging.
 */

require_once __DIR__ . '/app_context.php';

class RoleService {

    /**
     * Canonical 24-module key-to-label catalog.
     */
    public static function getModuleCatalog(): array {
        return [
            'students'              => 'Students',
            'attendance'            => 'Attendance (Includes Scanning)',
            'edit_past_attendance'  => 'Edit Past Attendance (Action)',
            'performance'           => 'Performance',
            'homework'              => 'Homework',
            'online_classes'        => 'Online Classes', 
            'quizzes'               => 'Quizzes',
            'registration_form'     => 'Registration Form',
            'registration_records'  => 'Registration Records',
            'admit_card_builder'    => 'Admit Card Builder',
            'id_card_builder'       => 'Student ID Cards',
            'library'               => 'Library Management',
            'finance'               => 'Fee Structures & Expenses',
            'fee_invoices'          => 'Fee Invoices',
            'departments'           => 'Departments',
            'manage_classes'        => 'Manage Classes',
            'subjects'              => 'Subjects',
            'timetable'             => 'Timetable',
            'announcements'         => 'Announcements & SMS Logs',
            'institution_profile'   => 'Institution Profile',
            'staff_management'      => 'Staff Management',
            'module_management'     => 'Module Configuration',
            'audit_logs'            => 'Audit Logs',
            'sms_monitoring'        => 'SMS Monitoring Console'
        ];
    }

    /**
     * List of allowed module slugs for whitelist validation.
     */
    public static function getAllowedModules(): array {
        return array_keys(self::getModuleCatalog());
    }

    /**
     * 8 System Roles definitions & default permissions.
     */
    public static function getSystemRolesMap(): array {
        return [
            'admin'       => ['name' => 'Admin', 'perms' => 'all'],
            'principal'   => ['name' => 'Principal', 'perms' => 'all'],
            'teacher'     => ['name' => 'Teacher', 'perms' => 'students,attendance,homework,performance,online_classes,quizzes'],
            'staff'       => ['name' => 'Staff', 'perms' => 'students,attendance'],
            'hod'         => ['name' => 'HOD', 'perms' => 'students,attendance,manage_classes,subjects'],
            'coordinator' => ['name' => 'Coordinator', 'perms' => 'students,attendance,timetable,subjects'],
            'accountant'  => ['name' => 'Accountant', 'perms' => 'finance,fee_invoices,audit_logs'],
            'operator'    => ['name' => 'Operator', 'perms' => 'students,attendance,registration_records']
        ];
    }

    /**
     * Auto-seed missing system roles, sync permissions, and return all roles for an institution.
     */
    public static function syncAndGetRoles(mysqli $conn, int $institutionId): array {
        $rolesStmt = $conn->prepare("SELECT * FROM roles WHERE institution_id = ? ORDER BY is_system DESC, role_name ASC");
        if (!$rolesStmt) {
            return [];
        }
        $rolesStmt->bind_param("i", $institutionId);
        $rolesStmt->execute();
        $roles = $rolesStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $rolesStmt->close();

        $systemRolesMap = self::getSystemRolesMap();
        $needsRefresh = false;

        $insStmt = $conn->prepare("INSERT INTO roles (institution_id, role_name, role_slug, permissions, is_system) VALUES (?, ?, ?, ?, 1)");
        $updStmt = $conn->prepare("UPDATE roles SET role_name = ?, permissions = ? WHERE id = ? AND institution_id = ?");

        $conn->begin_transaction();
        try {
            foreach ($systemRolesMap as $slug => $data) {
                $exists = false;
                foreach ($roles as $r) {
                    if ($r['role_slug'] === $slug) {
                        $exists = true;
                        break;
                    }
                }

                if (!$exists) {
                    if ($insStmt) {
                        $insStmt->bind_param("isss", $institutionId, $data['name'], $slug, $data['perms']);
                        $insStmt->execute();
                        $needsRefresh = true;
                    }
                } else {
                    foreach ($roles as $r) {
                        if ($r['role_slug'] === $slug && (int)$r['is_system'] === 1) {
                            if ($r['permissions'] !== $data['perms'] || $r['role_name'] !== $data['name']) {
                                if ($updStmt) {
                                    $updStmt->bind_param("ssii", $data['name'], $data['perms'], $r['id'], $institutionId);
                                    $updStmt->execute();
                                    $needsRefresh = true;
                                }
                            }
                            break;
                        }
                    }
                }
            }
            $conn->commit();
        } catch (Exception $e) {
            $conn->rollback();
        }

        if ($insStmt) $insStmt->close();
        if ($updStmt) $updStmt->close();

        if ($needsRefresh) {
            $rolesStmt = $conn->prepare("SELECT * FROM roles WHERE institution_id = ? ORDER BY is_system DESC, role_name ASC");
            if ($rolesStmt) {
                $rolesStmt->bind_param("i", $institutionId);
                $rolesStmt->execute();
                $roles = $rolesStmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $rolesStmt->close();
            }
        }

        return $roles;
    }

    /**
     * Create a new custom authority role.
     */
    public static function createRole(mysqli $conn, int $institutionId, string $name, string $slug, string $userEmail): array {
        $name = trim($name);
        $slug = trim($slug);

        // Slug Format Validation
        if (!preg_match('/^[a-z0-9_]{3,20}$/', $slug)) {
            return ['success' => false, 'message' => 'Invalid Slug: Must be 3-20 characters (a-z, 0-9, _)', 'code' => 400];
        }

        if (in_array($slug, array_keys(self::getSystemRolesMap()), true)) {
            return ['success' => false, 'message' => 'This role slug is reserved for a system role.', 'code' => 409];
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

        $stmt = $conn->prepare("INSERT INTO roles (institution_id, role_name, role_slug, permissions, is_system) VALUES (?, ?, ?, '', 0)");
        if (!$stmt) {
            return ['success' => false, 'message' => 'Database error', 'code' => 500];
        }
        $stmt->bind_param("iss", $institutionId, $name, $slug);
        if ($stmt->execute()) {
            $stmt->close();
            logAdminAction($conn, $institutionId, $userEmail, "ROLE_CREATE", "Created new custom role: $name (Slug: $slug)");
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
     * Render the HTML checkbox grid for role permission configuration modal.
     */
    public static function renderRoleEditHtml(array $role): string {
        $currentPerms = explode(',', (string)($role['permissions'] ?? ''));
        $fullModulesList = self::getModuleCatalog();
        $roleName = htmlspecialchars((string)($role['role_name'] ?? 'Role'));

        $html = "<div class='text-muted small mb-4'>Managing authority for: <b>{$roleName}</b></div>";
        $html .= "<div class='row g-2'>";

        foreach ($fullModulesList as $key => $label) {
            $checked = in_array($key, $currentPerms, true) || in_array('all', $currentPerms, true) ? 'checked' : '';
            $sKey = htmlspecialchars($key);
            $sLabel = htmlspecialchars($label);

            $html .= "<div class='col-6'>";
            $html .= "<label class='p-3 bg-light rounded-3 border d-block w-100 mb-0 cursor-pointer' for='edit_role_p_{$sKey}'>";
            $html .= "<div class='form-check m-0'>";
            $html .= "<input class='form-check-input' type='checkbox' name='permissions[]' value='{$sKey}' id='edit_role_p_{$sKey}' {$checked}>";
            $html .= "<span class='form-check-label small fw-bold ms-1'>{$sLabel}</span>";
            $html .= "</div>";
            $html .= "</label>";
            $html .= "</div>";
        }

        $html .= "</div>";
        return $html;
    }

    /**
     * Update permissions for a custom role with whitelist validation.
     */
    public static function updatePermissions(mysqli $conn, int $institutionId, int $roleId, array $submittedPerms, string $userEmail): array {
        if ($roleId <= 0) {
            return ['success' => false, 'message' => 'Role ID missing', 'code' => 400];
        }

        $allowedModules = self::getAllowedModules();
        $validPerms = array_intersect($submittedPerms, $allowedModules);
        $perms = implode(',', $validPerms);

        // Ownership Verification & System Role Immutability Guard (is_system = 0)
        $stmt = $conn->prepare("UPDATE roles SET permissions = ? WHERE id = ? AND institution_id = ? AND is_system = 0");
        if (!$stmt) {
            return ['success' => false, 'message' => 'Database error', 'code' => 500];
        }
        $stmt->bind_param("sii", $perms, $roleId, $institutionId);
        if ($stmt->execute()) {
            if ($stmt->affected_rows === 0) {
                $stmt->close();
                return ['success' => false, 'message' => 'Update failed: Target role is a protected system role or not found.', 'code' => 403];
            }
            $stmt->close();

            // Fetch role name for audit logging
            $rName = 'Unknown Role';
            $rStmt = $conn->prepare("SELECT role_name FROM roles WHERE id = ? AND institution_id = ?");
            if ($rStmt) {
                $rStmt->bind_param("ii", $roleId, $institutionId);
                $rStmt->execute();
                $rData = $rStmt->get_result()->fetch_assoc();
                if ($rData) {
                    $rName = $rData['role_name'];
                }
                $rStmt->close();
            }

            logAdminAction($conn, $institutionId, $userEmail, "ROLE_PERM_UPDATE", "Updated permissions for role: $rName (ID: $roleId). New set: [$perms]");
            return ['success' => true, 'message' => 'Permissions updated successfully. All users under this role will now be restricted by these rules.'];
        }
        $stmt->close();

        return ['success' => false, 'message' => 'DB update failed.', 'code' => 500];
    }

    /**
     * Delete a custom role with system role protection.
     */
    public static function deleteRole(mysqli $conn, int $institutionId, int $roleId, string $userEmail): array {
        if ($roleId <= 0) {
            return ['success' => false, 'message' => 'Role ID missing', 'code' => 400];
        }

        $stmt = $conn->prepare("DELETE FROM roles WHERE id = ? AND institution_id = ? AND is_system = 0");
        if (!$stmt) {
            return ['success' => false, 'message' => 'Database error', 'code' => 500];
        }
        $stmt->bind_param("ii", $roleId, $institutionId);
        if ($stmt->execute()) {
            $affected = $stmt->affected_rows;
            $stmt->close();
            if ($affected > 0) {
                logAdminAction($conn, $institutionId, $userEmail, "ROLE_DELETE", "Deleted custom role with ID: $roleId");
                return ['success' => true, 'message' => 'Custom role deleted.'];
            } else {
                return ['success' => false, 'message' => 'System roles cannot be deleted.', 'code' => 403];
            }
        }
        $stmt->close();

        return ['success' => false, 'message' => 'Delete failed.', 'code' => 500];
    }
}
