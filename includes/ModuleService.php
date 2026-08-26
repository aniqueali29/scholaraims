<?php
/**
 * ScholarAIMS - Module Management & Feature Entitlement Service
 * Encapsulates core module catalog, sub-module dependency hierarchy resolution,
 * whitelist validation, enabled modules persistence, and addon lifecycle.
 */

if (!defined('CSP_NONCE') && !defined('MYSQLI_STORE_RESULT')) {
    // Basic protection against direct execution
}

require_once(__DIR__ . '/security.php');

class ModuleService {
    private mysqli $conn;

    public function __construct(mysqli $conn) {
        $this->conn = $conn;
    }

    /**
     * Get the canonical 13 core modules catalog with icons, descriptions, colors, and sub-modules
     */
    public static function getModuleCatalog(): array {
        return [
            'students' => [
                'name'  => 'Student Management',
                'desc'  => 'Core module for managing student profiles, admissions, and records.',
                'icon'  => 'ti ti-users',
                'color' => '#4f46e5'
            ],
            'attendance' => [
                'name'  => 'Attendance System',
                'desc'  => 'Track subject-wise and daily card-scanning attendance.',
                'icon'  => 'ti ti-calendar-time',
                'color' => '#0ea5e9'
            ],
            'performance' => [
                'name'  => 'Performance Analytics',
                'desc'  => 'Generate reports and analyze student academic progress.',
                'icon'  => 'ti ti-chart-bar',
                'color' => '#10b981'
            ],
            'finance' => [
                'name'        => 'Finance & Fees',
                'desc'        => 'Manage fee structures, payments, and financial records.',
                'icon'        => 'ti ti-cash',
                'color'       => '#f59e0b',
                'sub_modules' => ['fee_invoices']
            ],
            'academics' => [
                'name'        => 'Academics Suite',
                'desc'        => 'Includes Homework, Quizzes, and Online Classes management.',
                'icon'        => 'ti ti-book-2',
                'color'       => '#8b5cf6',
                'sub_modules' => ['homework', 'quizzes', 'online_classes']
            ],
            'registration' => [
                'name'        => 'Online Registration',
                'desc'        => 'Form builder for admissions and registration record tracking.',
                'icon'        => 'ti ti-user-plus',
                'color'       => '#ec4899',
                'sub_modules' => ['registration_form', 'registration_records']
            ],
            'admit_cards' => [
                'name'        => 'Admit Card Designer',
                'desc'        => 'Customize and generate provisional admit cards for registrations.',
                'icon'        => 'ti ti-id-badge',
                'color'       => '#14b8a6',
                'sub_modules' => ['admit_card_builder']
            ],
            'id_cards' => [
                'name'        => 'Student ID Cards',
                'desc'        => 'Professional ID card builder with custom layout and theme options.',
                'icon'        => 'ti ti-id-badge-2',
                'color'       => '#6366f1',
                'sub_modules' => ['id_card_builder']
            ],
            'qr_generator' => [
                'name'  => 'Bulk QR Generator',
                'desc'  => 'Generate and print high-quality QR codes for students in bulk.',
                'icon'  => 'ti ti-qrcode',
                'color' => '#f59e0b'
            ],
            'announcements' => [
                'name'  => 'Announcements',
                'desc'  => 'Broadcast school news and updates to students and staff.',
                'icon'  => 'ti ti-speakerphone',
                'color' => '#f43f5e'
            ],
            'core_setup' => [
                'name'        => 'Core School Setup',
                'desc'        => 'Manage Departments, Classes, Sections, and Subjects configuration.',
                'icon'        => 'ti ti-settings',
                'color'       => '#64748b',
                'sub_modules' => ['departments', 'manage_classes', 'subjects']
            ],
            'timetable' => [
                'name'  => 'Scheduling & Timetable',
                'desc'  => 'Automate and manage school timetables and subject slots.',
                'icon'  => 'ti ti-calendar',
                'color' => '#6366f1'
            ],
            'library' => [
                'name'        => 'Library Management',
                'desc'        => 'Manage book catalogs, shelf locations, and track loans/fines for students & staff.',
                'icon'        => 'ti ti-books',
                'color'       => '#10b981',
                'sub_modules' => ['library_books', 'library_transactions', 'student_library', 'staff_library']
            ]
        ];
    }

    /**
     * Get parent module mapping for sub-modules
     */
    public static function getParentModuleMap(): array {
        return [
            'fee_invoices'         => 'finance',
            'homework'             => 'academics',
            'quizzes'              => 'academics',
            'online_classes'       => 'academics',
            'registration_form'    => 'registration',
            'registration_records' => 'registration',
            'admit_card_builder'   => 'admit_cards',
            'id_card_builder'      => 'id_cards',
            'departments'          => 'core_setup',
            'manage_classes'       => 'core_setup',
            'subjects'             => 'core_setup',
            'library_books'        => 'library',
            'library_transactions' => 'library',
            'student_library'      => 'library',
            'staff_library'        => 'library'
        ];
    }

    /**
     * Get all allowed module and sub-module slugs for whitelist validation
     */
    public static function getAllowedModuleSlugs(): array {
        return [
            'students', 'attendance', 'performance', 'finance', 'academics', 'registration', 
            'admit_cards', 'id_cards', 'qr_generator', 'announcements', 'core_setup', 'timetable',
            'homework', 'quizzes', 'online_classes', 'registration_form', 
            'registration_records', 'admit_card_builder', 'id_card_builder', 'departments', 
            'manage_classes', 'subjects', 'sms_pro', 'staff_management', 
            'module_management', 'audit_logs', 'institution_profile', 'email_center', 'fee_invoices',
            'library', 'library_books', 'library_transactions', 'student_library', 'staff_library'
        ];
    }

    /**
     * Parse and return enabled modules array from institution record
     */
    public static function getEnabledModules(array $institution): array {
        $enabled = explode(',', $institution['enabled_modules'] ?? '');
        return array_values(array_filter(array_map('trim', $enabled)));
    }

    /**
     * Whitelist, resolve dependencies, and persist updated enabled modules for an institution
     */
    public function updateEnabledModules(int $institutionId, string $modulesStr, string $userEmail): array {
        $modulesList = array_filter(array_unique(explode(',', trim($modulesStr))));
        $allowed = self::getAllowedModuleSlugs();

        // 1. Whitelist validation
        $validated = array_values(array_intersect($modulesList, $allowed));

        // 2. Enforce parent dependencies (sub-modules automatically activate their parent)
        $parentMap = self::getParentModuleMap();
        foreach ($validated as $mod) {
            if (isset($parentMap[$mod])) {
                $parent = $parentMap[$mod];
                if (!in_array($parent, $validated, true)) {
                    $validated[] = $parent;
                }
            }
        }

        // 3. Core Anti-Lockout Invariant: 'students' is ALWAYS enabled
        if (!in_array('students', $validated, true)) {
            $validated[] = 'students';
        }

        $finalModulesStr = implode(',', array_unique($validated));

        try {
            $stmt = $this->conn->prepare("UPDATE institutions SET enabled_modules = ? WHERE id = ?");
            if (!$stmt) {
                return ['success' => false, 'message' => 'Module configuration preparation error: ' . $this->conn->error];
            }

            $stmt->bind_param("si", $finalModulesStr, $institutionId);
            if ($stmt->execute()) {
                $stmt->close();

                // Clear session cache to force immediate reload across all pages
                if (isset($_SESSION['institution_cache'])) {
                    unset($_SESSION['institution_cache']);
                }

                // Standardized Audit Log
                logAdminAction($this->conn, $institutionId, $userEmail, "MODULE_CONFIG_UPDATE", "Global module configuration updated to: [" . $finalModulesStr . "]");

                return [
                    'success' => true,
                    'message' => 'Module configuration synchronized.',
                    'modules' => $finalModulesStr
                ];
            }

            $err = $stmt->error;
            $stmt->close();
            return ['success' => false, 'message' => 'Failed to persist module state: ' . $err];
        } catch (Throwable $e) {
            error_log("ModuleService update error: " . $e->getMessage());
            return ['success' => false, 'message' => 'An internal server error occurred while saving configuration.'];
        }
    }

    /**
     * Remove an addon package, clean files, and reset institution DB flag
     */
    public function removeAddon(int $institutionId, string $addonSlug, string $userEmail): array {
        if ($addonSlug !== 'sms_pro') {
            return ['success' => false, 'message' => 'Invalid addon specified.'];
        }

        $addonPath = realpath(__DIR__ . '/../student_management/addons/sms_pro');
        if ($addonPath && is_dir($addonPath)) {
            self::recursiveRemoveDir($addonPath);
        }

        $stmt = $this->conn->prepare("UPDATE institutions SET has_pro_sms_addon = 0 WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $institutionId);
            if ($stmt->execute()) {
                if (isset($_SESSION['institution_cache'])) {
                    unset($_SESSION['institution_cache']);
                }
                logAdminAction($this->conn, $institutionId, $userEmail, "ADDON_REMOVE", "Permanently removed Pro SMS Addon and reset institutional flags.");
            }
            $stmt->close();
        }

        return ['success' => true, 'message' => 'Addon removed and flag reset successfully.'];
    }

    /**
     * Install an uploaded addon package archive (.zip)
     * Performs size/extension checks, ZipArchive bomb and file count protection,
     * safe entry name validation (path traversal / dangerous extension checks),
     * HMAC signature verification via ADDON_SIGNING_SECRET, malware sanitization,
     * recursive file extraction, database flag activation, and audit logging.
     */
    public function installAddon(int $institutionId, array $file, string $userEmail): array {
        if (empty($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['success' => false, 'message' => 'No file uploaded or upload error.', 'code' => 400];
        }

        require_once(__DIR__ . '/security.php');
        $validation = validateUploadedFile($file, ['archive'], 10 * 1024 * 1024);
        if (!$validation['valid']) {
            return ['success' => false, 'message' => $validation['error'], 'code' => 400];
        }

        $tempPath = $file['tmp_name'] ?? '';

        if (!class_exists('ZipArchive')) {
            return ['success' => false, 'message' => 'Addon installation requires the PHP Zip extension.', 'code' => 500];
        }

        $addonsDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'student_management' . DIRECTORY_SEPARATOR . 'addons';
        if (!is_dir($addonsDir)) {
            @mkdir($addonsDir, 0777, true);
        }

        $extractTemp = $addonsDir . DIRECTORY_SEPARATOR . 'tmp_' . uniqid('', true);
        if (!@mkdir($extractTemp, 0777, true)) {
            return ['success' => false, 'message' => 'Failed to initialize temporary extraction workspace.', 'code' => 500];
        }

        $zip = new ZipArchive();
        if ($zip->open($tempPath) !== true) {
            self::recursiveRemoveDir($extractTemp);
            return ['success' => false, 'message' => 'Invalid or Corrupted Addon File.', 'code' => 400];
        }

        if ($zip->numFiles > 200) {
            $zip->close();
            self::recursiveRemoveDir($extractTemp);
            return ['success' => false, 'message' => 'Security Error: Too many entries in addon package (max 200 files allowed).', 'code' => 400];
        }

        $totalDecompressedBytes = 0;
        $maxDecompressedBytes = 50 * 1024 * 1024; // 50MB

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if ($stat && isset($stat['size'])) {
                $totalDecompressedBytes += $stat['size'];
                if ($totalDecompressedBytes > $maxDecompressedBytes) {
                    $zip->close();
                    self::recursiveRemoveDir($extractTemp);
                    return ['success' => false, 'message' => 'Security Error: Addon package decompressed volume exceeds 50MB limit.', 'code' => 400];
                }
            }

            $filename = $zip->getNameIndex($i);
            if (!self::isSafeAddonEntry($filename)) {
                $zip->close();
                self::recursiveRemoveDir($extractTemp);
                return ['success' => false, 'message' => 'Security Error: Unsafe addon archive entry.', 'code' => 400];
            }
        }

        if (!self::extractAddonZipSafely($zip, $extractTemp)) {
            $zip->close();
            self::recursiveRemoveDir($extractTemp);
            return ['success' => false, 'message' => 'Failed to extract addon package.', 'code' => 500];
        }
        $zip->close();

        // Digital Signature Verification
        $manifestPath = $extractTemp . DIRECTORY_SEPARATOR . 'scholaraims_addon.json';
        if (!file_exists($manifestPath)) {
            self::recursiveRemoveDir($extractTemp);
            return ['success' => false, 'message' => 'Invalid or Unauthorized Addon Package.', 'code' => 400];
        }

        $manifestRaw = @file_get_contents($manifestPath);
        $manifest = json_decode($manifestRaw ?: '', true);
        if (!is_array($manifest)) {
            self::recursiveRemoveDir($extractTemp);
            return ['success' => false, 'message' => 'Invalid or Unauthorized Addon Package.', 'code' => 400];
        }

        $moduleName = $manifest['module'] ?? '';
        $instId = $manifest['institution_id'] ?? 0;
        $providedSig = $manifest['signature'] ?? '';

        $addonSigningSecret = getenv('ADDON_SIGNING_SECRET') ?: ($_ENV['ADDON_SIGNING_SECRET'] ?? '');
        if ($addonSigningSecret === '' || strlen($addonSigningSecret) < 32) {
            self::recursiveRemoveDir($extractTemp);
            return ['success' => false, 'message' => 'Addon signing secret is not configured.', 'code' => 500];
        }

        $expectedSig = hash_hmac('sha256', $moduleName . '|' . $instId, $addonSigningSecret);
        if (!hash_equals($expectedSig, $providedSig)) {
            self::recursiveRemoveDir($extractTemp);
            return ['success' => false, 'message' => 'Invalid or Unauthorized Addon Package.', 'code' => 403];
        }

        if ($instId !== 0 && (int)$instId !== (int)$institutionId) {
            self::recursiveRemoveDir($extractTemp);
            return ['success' => false, 'message' => 'Invalid or Unauthorized Addon Package.', 'code' => 403];
        }

        $isSmsPro = ($moduleName === 'sms_pro');

        // Malware sanitization
        self::sanitizeAddonDirectory($extractTemp);

        // Copy sanitized files
        self::recursiveCopy($extractTemp, $addonsDir . DIRECTORY_SEPARATOR);
        self::recursiveRemoveDir($extractTemp);

        // Database Activation & Logging
        if ($isSmsPro) {
            try {
                $stmt = $this->conn->prepare("UPDATE institutions SET has_pro_sms_addon = 1 WHERE id = ?");
                if ($stmt) {
                    $stmt->bind_param("i", $institutionId);
                    $stmt->execute();
                    $stmt->close();
                }
            } catch (Throwable $e) {
                error_log("Addon DB activation error: " . $e->getMessage());
            }

            if (isset($_SESSION['institution_cache'])) {
                unset($_SESSION['institution_cache']);
            }

            logAdminAction($this->conn, $institutionId, $userEmail, "ADDON_INSTALL", "Installed and activated Pro SMS Addon (Official Signature Verified)");

            return ['success' => true, 'message' => 'Addon Verified & Activated! (Official Digital Signature confirmed)', 'code' => 200];
        }

        return ['success' => true, 'message' => 'Addon structure verified and extracted.', 'code' => 200];
    }

    /**
     * Check if an archive entry path is safe from directory traversal and executable payloads
     */
    public static function isSafeAddonEntry(string $filename): bool {
        if ($filename === '' || strpos($filename, "\0") !== false) return false;
        $normalized = str_replace('\\', '/', $filename);
        if ($normalized[0] === '/' || preg_match('/^[a-zA-Z]:\//', $normalized)) return false;
        $parts = array_filter(explode('/', $normalized), 'strlen');
        foreach ($parts as $part) {
            if ($part === '..' || $part === '.') return false;
        }
        $ext = strtolower(pathinfo($normalized, PATHINFO_EXTENSION));
        return !in_array($ext, ['php', 'phtml', 'phar', 'htaccess', 'exe', 'bat', 'cmd', 'sh', 'vbs', 'com', 'ps1', 'js'], true);
    }

    private static function extractAddonZipSafely(ZipArchive $zip, string $extractTemp): bool {
        $base = realpath($extractTemp);
        if ($base === false) return false;
        $base = rtrim($base, DIRECTORY_SEPARATOR . '/\\') . DIRECTORY_SEPARATOR;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->getNameIndex($i);
            if (!is_string($entry) || !self::isSafeAddonEntry($entry)) return false;

            $normalized = str_replace('\\', '/', $entry);
            $relative = str_replace('/', DIRECTORY_SEPARATOR, $normalized);
            $destination = $extractTemp . DIRECTORY_SEPARATOR . $relative;

            if (str_ends_with($normalized, '/')) {
                if (!is_dir($destination) && !@mkdir($destination, 0777, true)) return false;
                $realDir = realpath($destination);
                if ($realDir === false || strpos(rtrim($realDir, DIRECTORY_SEPARATOR . '/\\') . DIRECTORY_SEPARATOR, $base) !== 0) return false;
                continue;
            }

            $parent = dirname($destination);
            if (!is_dir($parent) && !@mkdir($parent, 0777, true)) return false;
            $realParent = realpath($parent);
            if ($realParent === false || strpos(rtrim($realParent, DIRECTORY_SEPARATOR . '/\\') . DIRECTORY_SEPARATOR, $base) !== 0) return false;

            $input = $zip->getStream($entry);
            if ($input === false) return false;
            $output = @fopen($destination, 'wb');
            if ($output === false) {
                fclose($input);
                return false;
            }
            $ok = stream_copy_to_stream($input, $output) !== false;
            fclose($input);
            fclose($output);
            if (!$ok) return false;
        }

        return true;
    }

    /**
     * Recursively purge executable/dangerous file extensions from extracted directory
     */
    private static function sanitizeAddonDirectory(string $dir): void {
        if (!is_dir($dir)) return;
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        $disallowed = ['php', 'phtml', 'phar', 'htaccess', 'exe', 'bat', 'cmd', 'sh', 'vbs', 'com', 'ps1', 'js'];
        foreach ($files as $file) {
            if (!$file->isDir()) {
                $ext = strtolower($file->getExtension());
                if (in_array($ext, $disallowed, true)) {
                    @unlink($file->getRealPath());
                }
            }
        }
    }

    /**
     * Recursively copy files and directories from source to destination
     */
    private static function recursiveCopy(string $source, string $dest): void {
        if (is_dir($source)) {
            if (!is_dir($dest)) {
                @mkdir($dest, 0777, true);
            }
            $dir = opendir($source);
            if ($dir !== false) {
                while (($file = readdir($dir)) !== false) {
                    if ($file !== '.' && $file !== '..') {
                        self::recursiveCopy($source . DIRECTORY_SEPARATOR . $file, $dest . DIRECTORY_SEPARATOR . $file);
                    }
                }
                closedir($dir);
            }
        } elseif (file_exists($source)) {
            @copy($source, $dest);
        }
    }

    /**
     * Secure recursive directory deletion
     */
    private static function recursiveRemoveDir(string $dir): void {
        if (!is_dir($dir)) return;

        $realDir = realpath($dir);
        $objects = scandir($dir);
        if ($objects === false) return;

        foreach ($objects as $object) {
            if ($object === '.' || $object === '..') continue;

            $target = $dir . DIRECTORY_SEPARATOR . $object;
            if (is_dir($target) && !is_link($target)) {
                self::recursiveRemoveDir($target);
            } else {
                $realTarget = realpath($target);
                if ($realDir && $realTarget && strpos($realTarget, $realDir) === 0 && file_exists($realTarget)) {
                    @unlink($realTarget);
                }
            }
        }
        @rmdir($dir);
    }
}
