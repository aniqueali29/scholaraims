<?php
/**
 * ScholarAIMS - Role-Based Access Control (RBAC) & Authority Permissions Service
 * 
 * Manages institutional authority roles, system role auto-seeding & permission syncing,
 * 24-module permission matrix validation, custom role lifecycle, default designations, and audit logging.
 */

require_once __DIR__ . '/app_context.php';
require_once __DIR__ . '/DesignationService.php';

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
            'registration_form'     => 'Online Admission Form',
            'registration_records'  => 'Admission Records',
            'admit_card_builder'    => 'Admit Card Builder',
            'id_card_builder'       => 'Student ID Cards',
            'library'               => 'Library Management',
            'finance'               => 'Fee & Expense Management',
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
            'sms_monitoring'        => 'SMS Monitoring Console',
            'student_credentials'   => 'Student Credentials & Passwords',
            'override_seat_capacity'=> 'Override Program Seat Capacity (Action)'
        ];
    }

    /**
     * List of allowed module slugs for whitelist validation.
     */
    public static function getAllowedModules(): array {
        return array_keys(self::getModuleCatalog());
    }

    /**
     * 8 System Roles definitions & default permissions + suggested official designations.
     */
    public static function getSystemRolesMap(): array {
        return [
            'admin'       => ['name' => 'Admin', 'perms' => 'all', 'default_designation' => 'Administrator'],
            'principal'   => ['name' => 'Principal', 'perms' => 'all', 'default_designation' => 'Principal'],
            'teacher'     => ['name' => 'Teacher', 'perms' => 'students,attendance,homework,performance,online_classes,quizzes', 'default_designation' => 'Teacher / Lecturer'],
            'staff'       => ['name' => 'Staff', 'perms' => 'students,attendance', 'default_designation' => 'Office Staff'],
            'hod'         => ['name' => 'HOD', 'perms' => 'students,attendance,manage_classes,subjects', 'default_designation' => 'Head of Department'],
            'coordinator' => ['name' => 'Coordinator', 'perms' => 'students,attendance,timetable,subjects', 'default_designation' => 'Program Coordinator'],
            'accountant'  => ['name' => 'Accountant', 'perms' => 'finance,fee_invoices,audit_logs', 'default_designation' => 'Accountant'],
            'operator'    => ['name' => 'Operator', 'perms' => 'students,attendance,registration_records', 'default_designation' => 'Data Entry Operator']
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

        $insStmt = $conn->prepare("INSERT INTO roles (institution_id, role_name, role_slug, permissions, default_designation, is_system) VALUES (?, ?, ?, ?, ?, 1)");
        $updStmt = $conn->prepare("UPDATE roles SET role_name = ?, permissions = ?, default_designation = ? WHERE id = ? AND institution_id = ?");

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

                $defDesig = $data['default_designation'] ?? null;
                if (!$exists) {
                    if ($insStmt) {
                        $insStmt->bind_param("issss", $institutionId, $data['name'], $slug, $data['perms'], $defDesig);
                        $insStmt->execute();
                        $needsRefresh = true;
                    }
                } else {
                    foreach ($roles as $r) {
                        if ($r['role_slug'] === $slug && (int)$r['is_system'] === 1) {
                            $currDesig = $r['default_designation'] ?? '';
                            if ($r['permissions'] !== $data['perms'] || $r['role_name'] !== $data['name'] || empty($currDesig)) {
                                $targetDesig = !empty($currDesig) ? $currDesig : $defDesig;
                                if ($updStmt) {
                                    $updStmt->bind_param("sssii", $data['name'], $data['perms'], $targetDesig, $r['id'], $institutionId);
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
    public static function createRole(mysqli $conn, int $institutionId, string $name, string $slug, string $userEmail, ?string $defaultDesignation = null): array {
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

        $stmt = $conn->prepare("INSERT INTO roles (institution_id, role_name, role_slug, permissions, default_designation, is_system) VALUES (?, ?, ?, '', ?, 0)");
        if (!$stmt) {
            return ['success' => false, 'message' => 'Database error', 'code' => 500];
        }
        $stmt->bind_param("isss", $institutionId, $name, $slug, $defaultDesignation);
        if ($stmt->execute()) {
            $stmt->close();
            if (!empty($defaultDesignation)) {
                DesignationService::findOrCreate($conn, $institutionId, $defaultDesignation, $slug, 'manual');
            }
            $logMsg = "Created new custom role: $name (Slug: $slug" . ($defaultDesignation ? ", Default Title: $defaultDesignation" : "") . ")";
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
    public static function renderRoleEditHtml(array $role): string {
        $currentPerms = explode(',', (string)($role['permissions'] ?? ''));
        $fullModulesList = self::getModuleCatalog();
        $roleName = htmlspecialchars((string)($role['role_name'] ?? 'Role'));
        $defaultDesig = htmlspecialchars((string)($role['default_designation'] ?? ''));
        $isSystem = (int)($role['is_system'] ?? 0) === 1;

        $html = "<div class='text-muted small mb-3'>Configuring authority & designation for: <b class='text-slate-800'>{$roleName}</b></div>";

        $html .= "<div class='mb-4 p-3 bg-light rounded-3 border'>";
        $html .= "<label class='form-label small fw-bold mb-1' for='edit_role_default_desig'><i class='ti ti-briefcase text-primary me-1'></i>Official Designation</label>";
        $html .= "<input type='text' name='default_designation' id='edit_role_default_desig' class='form-control rounded-3' value='{$defaultDesig}' placeholder='e.g. Senior Lecturer' required>";
        $html .= "<div class='text-muted small mt-1'>Official job title assigned to staff under this role across staff profiles, rosters, and ID cards.</div>";
        $html .= "</div>";

        if ($isSystem) {
            $html .= "<div class='alert alert-light border small text-muted mb-3 py-2 px-3 rounded-3 d-flex align-items-center gap-2'>";
            $html .= "<i class='ti ti-info-circle text-primary fs-5 flex-shrink-0'></i>";
            $html .= "<span>System role core permissions are protected. Official designation title is fully customizable.</span>";
            $html .= "</div>";
        }

        $html .= "<div class='d-flex justify-content-between align-items-center mb-2'>";
        $html .= "<div class='fw-bold small text-slate-700'>Module Permissions</div>";
        if (!$isSystem) {
            $html .= "<button type='button' class='btn btn-link btn-sm text-decoration-none p-0 fs-xs' id='toggleAllRolePerms'>Select All</button>";
        }
        $html .= "</div>";

        $html .= "<div class='row g-2'>";

        foreach ($fullModulesList as $key => $label) {
            $checked = in_array($key, $currentPerms, true) || in_array('all', $currentPerms, true) ? 'checked' : '';
            $disabledAttr = $isSystem ? 'disabled' : '';
            $sKey = htmlspecialchars($key);
            $sLabel = htmlspecialchars($label);

            $html .= "<div class='col-6'>";
            $html .= "<label class='p-3 bg-light rounded-3 border d-block w-100 mb-0 cursor-pointer' for='edit_role_p_{$sKey}'>";
            $html .= "<div class='form-check m-0'>";
            $html .= "<input class='form-check-input role-perm-cb' type='checkbox' name='permissions[]' value='{$sKey}' id='edit_role_p_{$sKey}' {$checked} {$disabledAttr}>";
            $html .= "<span class='form-check-label small fw-bold ms-1'>{$sLabel}</span>";
            $html .= "</div>";
            $html .= "</label>";
            $html .= "</div>";
        }

        $html .= "</div>";
        return $html;
    }

    /**
     * Update permissions & default designation for a custom role with whitelist validation.
     */
    public static function updatePermissions(mysqli $conn, int $institutionId, int $roleId, array $submittedPerms, string $userEmail, ?string $defaultDesignation = null): array {
        if ($roleId <= 0) {
            return ['success' => false, 'message' => 'Role ID missing', 'code' => 400];
        }

        $allowedModules = self::getAllowedModules();
        $validPerms = array_intersect($submittedPerms, $allowedModules);
        $perms = implode(',', $validPerms);

        $defaultDesignation = $defaultDesignation !== null ? trim($defaultDesignation) : null;
        if ($defaultDesignation === '') {
            $defaultDesignation = null;
        }

        // Check if role exists and whether it is a system role
        $rStmt = $conn->prepare("SELECT role_name, role_slug, is_system, permissions, default_designation FROM roles WHERE id = ? AND institution_id = ?");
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

        $isSystem = (int)($rData['is_system'] ?? 0) === 1;
        $rName = $rData['role_name'] ?? 'Role';

        if ($isSystem) {
            // For system roles, permissions are strictly immutable (protected)
            // However, official designation title is customizable per institution if provided and changed
            if ($defaultDesignation !== null && $defaultDesignation !== ($rData['default_designation'] ?? null)) {
                $stmt = $conn->prepare("UPDATE roles SET default_designation = ? WHERE id = ? AND institution_id = ? AND is_system = 1");
                if (!$stmt) {
                    return ['success' => false, 'message' => 'Database error', 'code' => 500];
                }
                $stmt->bind_param("sii", $defaultDesignation, $roleId, $institutionId);
                $stmt->execute();
                $stmt->close();
                DesignationService::findOrCreate($conn, $institutionId, $defaultDesignation, $rData['role_slug'] ?? null, 'manual');
                $logMsg = "Updated designation for system role: $rName (ID: $roleId) to '$defaultDesignation'";
                logAdminAction($conn, $institutionId, $userEmail, "ROLE_PERM_UPDATE", $logMsg);
                return ['success' => true, 'message' => 'Role designation updated successfully.'];
            }

            return ['success' => false, 'message' => 'Update failed: Target role is a protected system role or not found.', 'code' => 403];
        }

        // Custom role: update both permissions and default_designation
        $stmt = $conn->prepare("UPDATE roles SET permissions = ?, default_designation = ? WHERE id = ? AND institution_id = ? AND is_system = 0");
        if (!$stmt) {
            return ['success' => false, 'message' => 'Database error', 'code' => 500];
        }
        $stmt->bind_param("ssii", $perms, $defaultDesignation, $roleId, $institutionId);
        if ($stmt->execute()) {
            if (!empty($defaultDesignation)) {
                DesignationService::findOrCreate($conn, $institutionId, $defaultDesignation, $rData['role_slug'] ?? null, 'manual');
            }
            if ($stmt->affected_rows === 0) {
                if (($rData['permissions'] ?? '') === $perms && ($rData['default_designation'] ?? null) === $defaultDesignation) {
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

    /**
     * Delete a custom role with system role protection.
     */
    public static function deleteRole(mysqli $conn, int $institutionId, int $roleId, string $userEmail): array {
        if ($roleId <= 0) {
            return ['success' => false, 'message' => 'Role ID missing', 'code' => 400];
        }

        $roleStmt = $conn->prepare("SELECT role_slug, is_system FROM roles WHERE id = ? AND institution_id = ? LIMIT 1");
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
        if ((int)($role['is_system'] ?? 0) === 1) {
            return ['success' => false, 'message' => 'System roles cannot be deleted.', 'code' => 403];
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
