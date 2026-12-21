<?php
/**
 * ScholarAIMS - Staff & Faculty Profile Service
 * Handles user identity, profile updates, password encryption, avatar uploads,
 * and security permission matrix mapping.
 */

require_once(__DIR__ . '/app_context.php');
require_once(__DIR__ . '/security.php');

class StaffProfileService {

    /**
     * Fetch complete 360° profile dataset for a staff member.
     */
    public static function getProfileData(mysqli $conn, int $user_id, int $institution_id, ?array $institution = null): ?array {
        $stmt = $conn->prepare("SELECT 
            u.id, u.name, u.email, u.username, u.role, u.phone, u.bio, u.created_at, 
            u.blocked, u.permissions, u.profile_photo,
            u.cnic, u.joining_date, u.gender, u.dob, u.designation, u.employment_type, u.staff_status,
            u.base_salary, u.bank_account, u.emergency_contact, u.address,
            u.qualifications, u.subjects,
            d.name AS dept_name, t.name AS tech_name 
        FROM users u 
        LEFT JOIN departments d ON u.department_id = d.id AND d.institution_id = u.institution_id
        LEFT JOIN technologies t ON u.technology_id = t.id AND EXISTS (SELECT 1 FROM departments td WHERE td.id = t.dept_id AND td.institution_id = u.institution_id)
        WHERE u.id = ? AND u.institution_id = ?");
        $stmt->bind_param("ii", $user_id, $institution_id);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$user) return null;

        // Resolve Avatar Path
        $email_hash = md5((string)($user['email'] ?? ''));
        $avatar_dir_abs = __DIR__ . '/../uploads/avatars/';
        $avatarFiles = glob($avatar_dir_abs . $email_hash . '.*');
        $avatarSrc = '';
        $hasCustom = false;

        if (!empty($user['profile_photo'])) {
            $staffPhoto = basename((string)$user['profile_photo']);
            $isPlaceholderPhoto = in_array(strtolower($staffPhoto), ['staff', 'default', 'avatar', 'user', 'none', 'default_staff.png', 'placeholder.png'], true);
            $staffPhotoPath = __DIR__ . '/../uploads/' . $staffPhoto;
            $staffPhotoAvatarPath = __DIR__ . '/../uploads/avatars/' . $staffPhoto;
            $resolvedPath = is_file($staffPhotoPath) ? $staffPhotoPath : (is_file($staffPhotoAvatarPath) ? $staffPhotoAvatarPath : null);
            if (!$isPlaceholderPhoto && $resolvedPath) {
                $avatarSrc = 'api/view_attachment.php?file=' . rawurlencode($staffPhoto) . '&v=' . filemtime($resolvedPath);
                $hasCustom = true;
            }
        }
        if (empty($avatarSrc) && !empty($avatarFiles)) {
            $avatarSrc = 'api/view_avatar.php?user_id=' . $user_id . '&v=' . time();
            $hasCustom = true;
        }

        // Fallback: If no custom photo, use institution small logo or logo
        if (empty($avatarSrc)) {
            if ($institution && !empty($institution['logo_small_path']) && file_exists(__DIR__ . '/../' . ltrim($institution['logo_small_path'], '/\\'))) {
                $avatarSrc = '../' . ltrim($institution['logo_small_path'], '/\\');
            } elseif ($institution && !empty($institution['logo_path']) && file_exists(__DIR__ . '/../' . ltrim($institution['logo_path'], '/\\'))) {
                $avatarSrc = '../' . ltrim($institution['logo_path'], '/\\');
            } elseif ($institution && !empty($institution['favicon_path']) && file_exists(__DIR__ . '/../' . ltrim($institution['favicon_path'], '/\\'))) {
                $avatarSrc = '../' . ltrim($institution['favicon_path'], '/\\');
            } else {
                $avatarSrc = '../favicon.php';
            }
        }

        $user['avatar_url'] = $avatarSrc;
        $user['has_custom_photo'] = $hasCustom;

        // Parse user permissions
        if ($user['id'] === (int)($_SESSION['user_id'] ?? 0) && !empty($_SESSION['permissions'])) {
            $rawPerms = $_SESSION['permissions'];
        } else {
            $rawPerms = !empty($user['permissions']) ? (is_array($user['permissions']) ? $user['permissions'] : explode(',', (string)$user['permissions'])) : [];
        }
        $rawPerms = array_map('trim', (array)$rawPerms);
        $user['permissions_list'] = self::getPermissionMatrix($rawPerms);

        return $user;
    }

    /**
     * Handle avatar image upload.
     */
    public static function uploadAvatar(mysqli $conn, int $user_id, int $institution_id, array $file, string $admin_email): array {
        if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
            return ['success' => false, 'message' => 'No file uploaded or upload error.'];
        }

        $validation = validateUploadedFile($file, ['image'], 5 * 1024 * 1024);
        if (!$validation['valid']) {
            return ['success' => false, 'message' => $validation['error']];
        }

        // Validate target staff user exists in this institution
        $uStmt = $conn->prepare("SELECT id, name, email, profile_photo FROM users WHERE id = ? AND institution_id = ? LIMIT 1");
        $uStmt->bind_param("ii", $user_id, $institution_id);
        $uStmt->execute();
        $targetUser = $uStmt->get_result()->fetch_assoc();
        $uStmt->close();

        if (!$targetUser) {
            return ['success' => false, 'message' => 'Staff user not found.'];
        }

        $safeExt = in_array(strtolower($validation['ext']), ['jpg', 'jpeg', 'png', 'webp', 'gif'], true) ? strtolower($validation['ext']) : 'jpg';
        $uniqueFilename = 'avatar_' . $user_id . '_' . bin2hex(random_bytes(12)) . '.' . $safeExt;

        $upload_dir = __DIR__ . '/../uploads/avatars/';
        if (!file_exists($upload_dir)) mkdir($upload_dir, 0755, true);
        $target_path = $upload_dir . $uniqueFilename;

        $moved = php_sapi_name() === 'cli'
            ? @copy($file['tmp_name'], $target_path)
            : move_uploaded_file($file['tmp_name'], $target_path);

        if ($moved) {
            $legacyUploadDir = __DIR__ . '/../uploads/';
            if (!file_exists($legacyUploadDir)) mkdir($legacyUploadDir, 0755, true);
            @copy($target_path, $legacyUploadDir . $uniqueFilename);

            // Clean up previous avatar files belonging to this target user
            $oldPhoto = trim((string)($targetUser['profile_photo'] ?? ''));
            if (!empty($oldPhoto)) {
                $oldBase = basename($oldPhoto);
                $ignoreFiles = ['default.png', 'user-placeholder.png', 'placeholder.png', 'default_staff.png', 'student_default.png'];
                if (!in_array(strtolower($oldBase), $ignoreFiles, true)) {
                    $oldAvatarPath = $upload_dir . $oldBase;
                    $oldLegacyPath = $legacyUploadDir . $oldBase;
                    if (file_exists($oldAvatarPath) && is_file($oldAvatarPath)) @unlink($oldAvatarPath);
                    if (file_exists($oldLegacyPath) && is_file($oldLegacyPath)) @unlink($oldLegacyPath);
                }
            }

            $photo_stmt = $conn->prepare("UPDATE users SET profile_photo = ? WHERE id = ? AND institution_id = ?");
            $photo_stmt->bind_param("sii", $uniqueFilename, $user_id, $institution_id);
            $photo_stmt->execute();
            $photo_stmt->close();

            if (function_exists('logAdminAction')) {
                if (strcasecmp($admin_email, (string)$targetUser['email']) === 0) {
                    logAdminAction($conn, $institution_id, $admin_email, "STAFF_AVATAR_UPDATE", "Updated their own profile avatar/photo.");
                } else {
                    logAdminAction($conn, $institution_id, $admin_email, "STAFF_AVATAR_UPDATE", "Updated profile avatar for " . $targetUser['name'] . " (ID: " . $user_id . ").");
                }
            }

            return [
                'success' => true,
                'path'    => 'api/view_attachment.php?file=' . rawurlencode($uniqueFilename) . '&v=' . time()
            ];
        }

        return ['success' => false, 'message' => 'Failed to save avatar image file.'];
    }

    /**
     * Update profile details (name, username, phone, bio).
     */
    public static function updateProfile(mysqli $conn, int $user_id, int $institution_id, array $data, string $admin_email): array {
        $name     = trim($data['name'] ?? '');
        $username = strtolower(trim((string)($data['username'] ?? '')));
        $phone    = trim($data['phone'] ?? '');
        $bio      = trim($data['bio'] ?? '');

        if (empty($name)) {
            return ['success' => false, 'message' => 'Full name cannot be empty.'];
        }

        if (!preg_match('/^[a-z0-9._-]{3,50}$/', $username)) {
            return ['success' => false, 'message' => 'Username must be 3-50 characters and use only letters, numbers, dots, underscores, or hyphens.'];
        }

        // Keep the lookup tenant-scoped. The global database unique key remains the
        // final authority for cross-tenant collisions and concurrent updates.
        $ucheck = $conn->prepare("SELECT id FROM users WHERE username = ? AND id != ? AND institution_id = ?");
        if (!$ucheck) {
            return ['success' => false, 'message' => 'Failed to validate the username.'];
        }
        $ucheck->bind_param("sii", $username, $user_id, $institution_id);
        $ucheck->execute();
        $ucheck->store_result();
        if ($ucheck->num_rows > 0) {
            $ucheck->close();
            return ['success' => false, 'message' => 'That username is already taken.'];
        }
        $ucheck->close();

        $stmt = $conn->prepare("UPDATE users SET name=?, username=?, phone=?, bio=? WHERE id=? AND institution_id=?");
        if (!$stmt) {
            return ['success' => false, 'message' => 'Failed to update profile information.'];
        }
        $stmt->bind_param("ssssii", $name, $username, $phone, $bio, $user_id, $institution_id);
        $success = $stmt->execute();
        $errorCode = $stmt->errno;
        $stmt->close();

        if ($success) {
            $_SESSION['name'] = $name;
            $_SESSION['username'] = $username;
            if (function_exists('logAdminAction')) {
                logAdminAction($conn, $institution_id, $admin_email, "STAFF_PROFILE_UPDATE", "Updated their own profile information.");
            }
            return ['success' => true, 'message' => 'Profile information updated successfully!'];
        }

        if ($errorCode === 1062) {
            return ['success' => false, 'message' => 'That username is already taken.'];
        }

        return ['success' => false, 'message' => 'Failed to update profile information.'];
    }

    /**
     * Change user password securely.
     */
    public static function changePassword(mysqli $conn, int $user_id, int $institution_id, array $data, string $admin_email): array {
        $current_pass = $data['current_password'] ?? '';
        $new_pass     = $data['new_password'] ?? '';
        $confirm_pass = $data['confirm_password'] ?? '';

        $stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $res = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$res || !password_verify($current_pass, $res['password'])) {
            return ['success' => false, 'message' => 'Current password is incorrect.'];
        }

        if (strlen($new_pass) < 8) {
            return ['success' => false, 'message' => 'New password must be at least 8 characters.'];
        }

        if ($new_pass !== $confirm_pass) {
            return ['success' => false, 'message' => 'New password and confirmation do not match.'];
        }

        $new_hash = password_hash($new_pass, PASSWORD_DEFAULT);
        $up = $conn->prepare("UPDATE users SET password=? WHERE id=? AND institution_id=?");
        $up->bind_param("sii", $new_hash, $user_id, $institution_id);
        $success = $up->execute();
        $up->close();

        if ($success) {
            if (function_exists('logAdminAction')) {
                logAdminAction($conn, $institution_id, $admin_email, "STAFF_PASSWORD_CHANGE", "Changed their own password.");
            }
            return ['success' => true, 'message' => 'Password changed successfully!'];
        }

        return ['success' => false, 'message' => 'Failed to change password.'];
    }

    /**
     * Map permissions list with icons and colors.
     */
    public static function getPermissionMatrix(array $perms): array {
        if (in_array('all', $perms)) {
            $perms = [
                'students', 'attendance', 'performance', 'departments', 'manage_classes', 
                'finance', 'fee_invoices', 'subjects', 'timetable', 'homework', 'online_classes', 
                'quizzes', 'announcements', 'registration_form', 'registration_records', 
                'admit_card_builder', 'admission_lifecycle', 'dashboard_executive',
                'dashboard_faculty', 'dashboard_finance', 'dashboard_admissions', 'dashboard_examinations'
            ];
        }

        $catalog = [
            'students'             => ['label' => 'Students',         'icon' => 'fas fa-user-graduate',   'color' => '#6366f1'],
            'attendance'           => ['label' => 'Attendance',       'icon' => 'fas fa-calendar-check',  'color' => '#0ea5e9'],
            'performance'          => ['label' => 'Performance',      'icon' => 'fas fa-chart-line',      'color' => '#10b981'],
            'departments'          => ['label' => 'Departments',      'icon' => 'fas fa-building-columns','color' => '#f59e0b'],
            'manage_classes'       => ['label' => 'Classes',          'icon' => 'fas fa-school',          'color' => '#8b5cf6'],
            'finance'              => ['label' => 'Finance',          'icon' => 'fas fa-coins',           'color' => '#ec4899'],
            'fee_invoices'         => ['label' => 'Fee Invoices',     'icon' => 'fas fa-file-invoice',    'color' => '#4338ca'],
            'subjects'             => ['label' => 'Subjects',         'icon' => 'fas fa-book',            'color' => '#14b8a6'],
            'timetable'            => ['label' => 'Timetable',        'icon' => 'fas fa-calendar-days',   'color' => '#e11d48'],
            'homework'             => ['label' => 'Assignments',         'icon' => 'fas fa-book-open-reader','color' => '#d97706'],
            'online_classes'       => ['label' => 'Online Classes',   'icon' => 'fas fa-video',           'color' => '#7c3aed'],
            'quizzes'              => ['label' => 'Quizzes',          'icon' => 'fas fa-circle-question', 'color' => '#059669'],
            'announcements'        => ['label' => 'Announcements',    'icon' => 'fas fa-bullhorn',        'color' => '#0284c7'],
            'registration_form'    => ['label' => 'Reg. Form',        'icon' => 'fas fa-file-signature',  'color' => '#be185d'],
            'registration_records' => ['label' => 'Reg. Records',     'icon' => 'fas fa-address-book',    'color' => '#b45309'],
            'admit_card_builder'   => ['label' => 'Admit Cards',      'icon' => 'fas fa-id-card-clip',    'color' => '#4338ca'],
            'admission_lifecycle'  => ['label' => 'Admissions',       'icon' => 'fas fa-user-check',      'color' => '#047857'],
            'dashboard_executive' => ['label' => 'Executive Dashboard', 'icon' => 'fas fa-shield-halved', 'color' => '#475569'],
            'dashboard_faculty'   => ['label' => 'Faculty Dashboard',   'icon' => 'fas fa-chalkboard-teacher', 'color' => '#7c3aed'],
            'dashboard_finance'   => ['label' => 'Finance Dashboard',   'icon' => 'fas fa-coins',         'color' => '#b45309'],
            'dashboard_admissions'=> ['label' => 'Admissions Dashboard','icon' => 'fas fa-user-plus',     'color' => '#0369a1'],
            'dashboard_examinations'=> ['label' => 'Examination Dashboard','icon' => 'fas fa-id-badge',  'color' => '#2563eb'],
        ];

        $result = [];
        foreach ($catalog as $key => $meta) {
            $hasAccess = in_array($key, $perms);
            $result[] = array_merge($meta, [
                'key'        => $key,
                'has_access' => $hasAccess
            ]);
        }

        return $result;
    }
}
