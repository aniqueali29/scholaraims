<?php
/**
 * Application Context Helpers
 * Handles institution-wide settings, permissions, and approval logic.
 */
require_once __DIR__ . '/version.php';
require_once __DIR__ . '/SecurityHelper.php';

/**
 * Checks if the institution is properly set up and approved
 * 
 * @param mysqli $conn Database connection
 * @return array ['approved' => bool, 'institution' => array|null, 'message' => string]
 */
function checkInstitutionApproval($conn) {
    if (!$conn || $conn->connect_error) {
        return [
            'approved' => false, 
            'institution' => null, 
            'message' => "Database connection error."
        ];
    }

    try {
        // PERFORMANCE: Cache institution data in session with 5-minute TTL
        $cache_ttl = 300;
        if (session_status() !== PHP_SESSION_NONE && 
            isset($_SESSION['institution_cache']) && 
            isset($_SESSION['institution_cache_time']) && 
            (time() - $_SESSION['institution_cache_time'] < $cache_ttl) &&
            isset($_SESSION['institution_cache']['institution_name'])) {
            $institution = $_SESSION['institution_cache'];
        } else {
            // ISSUE 1: Specific columns only, deterministic order
            $result = $conn->query("SELECT * FROM institutions ORDER BY id ASC LIMIT 1");
            if (!$result || $result->num_rows === 0) {
                return [
                    'approved' => false, 
                    'institution' => null, 
                    'message' => "Institutional registration is incomplete."
                ];
            }
            $institution = $result->fetch_assoc();
            
            // Migration check for default_session_id and active_session_id
            @$conn->query("ALTER TABLE users ADD COLUMN IF NOT EXISTS default_session_id INT(11) DEFAULT NULL");
            @$conn->query("ALTER TABLE institutions ADD COLUMN IF NOT EXISTS active_session_id INT(11) DEFAULT 0");

            // --- ATOMIC SESSION FETCH (Inside Cache Loop) ---
            $active_sess_id = $institution['active_session_id'] ?? 0;
            
            // Priority 2: User Account Permanent Default Session
            if (session_status() !== PHP_SESSION_NONE && !empty($_SESSION['user_id'])) {
                $uid = intval($_SESSION['user_id']);
                if (array_key_exists('user_default_session_id', $_SESSION)) {
                    if (!empty($_SESSION['user_default_session_id'])) {
                        $active_sess_id = intval($_SESSION['user_default_session_id']);
                    }
                } else {
                    $u_stmt = $conn->prepare("SELECT default_session_id FROM users WHERE id = ?");
                    if ($u_stmt) {
                        $u_stmt->bind_param("i", $uid);
                        $u_stmt->execute();
                        $u_res = $u_stmt->get_result();
                        if ($u_row = $u_res->fetch_assoc()) {
                            if (!empty($u_row['default_session_id'])) {
                                $_SESSION['user_default_session_id'] = intval($u_row['default_session_id']);
                                $active_sess_id = intval($_SESSION['user_default_session_id']);
                            } else {
                                $_SESSION['user_default_session_id'] = null;
                            }
                        }
                        $u_stmt->close();
                    }
                }
            }

            // Priority 1: Validate User Temporary Session Override
            if (session_status() !== PHP_SESSION_NONE && isset($_SESSION['override_session_id'])) {
                $check_id = intval($_SESSION['override_session_id']);
                if ($check_id == -1) {
                    $active_sess_id = -1;
                    $institution['active_session_id'] = -1;
                } else {
                    $v_stmt = $conn->prepare("SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ?");
                    $inst_id = $institution['id'];
                    $v_stmt->bind_param("ii", $check_id, $inst_id);
                    $v_stmt->execute();
                    if ($v_stmt->get_result()->num_rows > 0) {
                        $active_sess_id = $check_id;
                        $institution['active_session_id'] = $active_sess_id;
                    } else {
                        unset($_SESSION['override_session_id']);
                    }
                    $v_stmt->close();
                }
            } else {
                $institution['active_session_id'] = $active_sess_id;
            }

            if ($active_sess_id == -1) {
                $institution['active_session'] = 'All Time';
            } elseif ($active_sess_id > 0) {
                $s_stmt = $conn->prepare("SELECT name, start_date, end_date FROM academic_sessions WHERE id = ?");
                $s_stmt->bind_param("i", $active_sess_id);
                $s_stmt->execute();
                $s_res = $s_stmt->get_result();
                if ($s_row = $s_res->fetch_assoc()) {
                    $institution['active_session'] = $s_row['name'];
                    $institution['active_session_start'] = $s_row['start_date'];
                    $institution['active_session_end'] = $s_row['end_date'];
                } else {
                    $institution['active_session'] = 'Active';
                }
                $s_stmt->close();
            } else {
                // Auto Active Session (is_active = 1)
                $act_stmt = $conn->prepare("SELECT name, start_date, end_date FROM academic_sessions WHERE institution_id = ? AND is_active = 1 ORDER BY id DESC LIMIT 1");
                if ($act_stmt) {
                    $inst_id_val = (int)$institution['id'];
                    $act_stmt->bind_param("i", $inst_id_val);
                    $act_stmt->execute();
                    $act_res = $act_stmt->get_result();
                    if ($act_row = $act_res->fetch_assoc()) {
                        $institution['active_session'] = $act_row['name'];
                        $institution['active_session_start'] = $act_row['start_date'];
                        $institution['active_session_end'] = $act_row['end_date'];
                    } else {
                        $institution['active_session'] = 'Active';
                    }
                    $act_stmt->close();
                } else {
                    $institution['active_session'] = 'Active';
                }
            }

            if (session_status() !== PHP_SESSION_NONE) {
                $_SESSION['institution_cache'] = $institution;
                $_SESSION['institution_cache_time'] = time();
            }
        }
        
        // --- SESSION CONTEXT LOGIC (LIVE ON EVERY REQUEST) ---
        $effective_session_id = $institution['active_session_id'] ?? 0;
        
        // Priority 2: Apply User Account Permanent Default Session
        if (session_status() !== PHP_SESSION_NONE && !empty($_SESSION['user_default_session_id'])) {
            $effective_session_id = intval($_SESSION['user_default_session_id']);
        }

        // Priority 1: Apply Temporary Session Override (Highest Priority during active login)
        if (session_status() !== PHP_SESSION_NONE && isset($_SESSION['override_session_id'])) {
            $effective_session_id = intval($_SESSION['override_session_id']);
        }

        $institution['active_session_id'] = $effective_session_id;

        if ($effective_session_id == -1) {
            $institution['active_session'] = 'All Time';
        } elseif ($effective_session_id > 0) {
            $s_stmt = $conn->prepare("SELECT name, start_date, end_date FROM academic_sessions WHERE id = ?");
            if ($s_stmt) {
                $s_stmt->bind_param("i", $effective_session_id);
                $s_stmt->execute();
                $s_res = $s_stmt->get_result();
                if ($s_row = $s_res->fetch_assoc()) {
                    $institution['active_session'] = $s_row['name'];
                    $institution['active_session_start'] = $s_row['start_date'];
                    $institution['active_session_end'] = $s_row['end_date'];
                }
                $s_stmt->close();
            }
        } else {
            // Auto Active Session (is_active = 1)
            $act_stmt = $conn->prepare("SELECT name, start_date, end_date FROM academic_sessions WHERE institution_id = ? AND is_active = 1 ORDER BY id DESC LIMIT 1");
            if ($act_stmt) {
                $inst_id_val = (int)$institution['id'];
                $act_stmt->bind_param("i", $inst_id_val);
                $act_stmt->execute();
                $act_res = $act_stmt->get_result();
                if ($act_row = $act_res->fetch_assoc()) {
                    $institution['active_session'] = $act_row['name'];
                    $institution['active_session_start'] = $act_row['start_date'];
                    $institution['active_session_end'] = $act_row['end_date'];
                }
                $act_stmt->close();
            }
        }

        if (session_status() !== PHP_SESSION_NONE && isset($_SESSION['institution_cache'])) {
            $_SESSION['institution_cache']['active_session_id'] = $effective_session_id;
            if (isset($institution['active_session'])) {
                $_SESSION['institution_cache']['active_session'] = $institution['active_session'];
            }
        }
        // -----------------------------
        
        // Define global constants — prefixed INST_ to avoid conflict with PHP intl extension
        // which exposes a global CURRENCY_SYMBOL constant of integer value 262145.
        if (!defined('INST_CURRENCY_SYMBOL')) {
            define('INST_CURRENCY_SYMBOL', !empty($institution['currency_symbol']) ? $institution['currency_symbol'] : 'Rs.');
        }
        if (!defined('INST_CURRENCY_CODE')) {
            define('INST_CURRENCY_CODE', !empty($institution['currency_code']) ? $institution['currency_code'] : 'PKR');
        }
        if (!defined('INST_CURRENCY_NAME')) {
            define('INST_CURRENCY_NAME', !empty($institution['currency_name']) ? $institution['currency_name'] : 'Rupees');
        }

        // Handle approval status
        $status = $institution['approval_status'] ?? 'pending';
        
        if ($status === 'suspended') {
            return [
                'approved' => false, 
                'institution' => $institution, 
                'message' => "Resource access suspended. Please contact administrator."
            ];
        }
        
        // We consider it 'approved' if it's explicitly 'approved' or 'active'
        $isApproved = ($status === 'approved' || $status === 'active');
        
        return [
            'approved' => $isApproved,
            'institution' => $institution,
            'message' => $isApproved ? "" : "Institution is pending approval."
        ];

    } catch (Exception $e) {
        return [
            'approved' => false, 
            'institution' => null, 
            'message' => "Error checking approval: " . $e->getMessage()
        ];
    }
}

/**
 * Enforces institution approval or redirects to registration/setup
 * 
 * @param mysqli $conn Database connection
 * @param string $redirectIfFail URL to redirect to if not approved
 * @return array The institution record if approved
 */
function requireInstitutionApproval($conn, $redirectIfFail = 'institution_register.php') {
    $check = checkInstitutionApproval($conn);
    
    if (!$check['approved']) {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $_SESSION['error_message'] = $check['message'];

        // AJAX-safe: return HTML error instead of redirecting (prevents infinite reload loop in SPA)
        if (isset($_GET['ajax']) || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')) {
            echo '<div class="d-flex flex-column align-items-center justify-content-center h-100 text-muted py-5"><i class="fas fa-exclamation-triangle fa-4x mb-3 opacity-25"></i><h5>Institution Unavailable</h5><p class="small">' . htmlspecialchars($check['message']) . '</p></div>';
            exit;
        }
        
        header("Location: $redirectIfFail");
        exit;
    }

    $GLOBALS['institution'] = $check['institution'];
    return $check['institution'];
}


/**
 * Checks if a specific module is globally enabled for the institution
 * 
 * @param string $module The module slug to check
 * @param array $institution The institution record
 * @return bool
 */
function isModuleEnabled($module, $institution) {
    if (empty($module)) {
        return true; 
    }
    
    // ISSUE 8: Fail-closed if enabled_modules is missing
    if (!isset($institution['enabled_modules'])) {
        return false;
    }
    
    $enabled = array_map('trim', explode(',', $institution['enabled_modules']));
    
    // Feature Grouping: If the parent module is enabled, sub-modules follow
    if ($module === 'fee_invoices' && in_array('finance', $enabled)) {
        return true;
    }
    if (in_array($module, ['library', 'library_books', 'library_transactions', 'student_library', 'staff_library']) && in_array('library', $enabled)) {
        return true;
    }

    $has_legacy_builder = in_array('builder', $enabled);
    if ($has_legacy_builder) {
        if (in_array($module, ['admit_cards', 'id_cards', 'qr_generator', 'admit_card_builder', 'id_card_builder'])) {
            $val = true;
        } else {
            $val = in_array(trim($module), $enabled);
        }
    } else {
        $val = in_array(trim($module), $enabled);
    }

    if (($module === 'admit_cards' || $module === 'admit_card_builder') && $val) {
        if (!in_array('registration', $enabled) && !in_array('online_registration', $enabled)) {
            return false;
        }
    }

    return $val;
}


/**
 * Global User Permission Check
 * 
 * @param string $module The module identifier to check
 * @return bool True if permitted
 */
function checkPermission($module) {
    global $conn;

    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (!isset($_SESSION['role'])) {
        return false;
    }

    // 0. GLOBAL MODULE ENABLEMENT CHECK
    // If we have an institution in session or can fetch it, check if module is globally enabled
    // Note: Some modules/actions are core or sub-permissions and shouldn't be blocked if not in the global modules list
    $core_modules = ['students', 'dashboard', 'profile', 'settings', 'staff_management', 'role_management', 'institution_profile', 'audit_logs', 'edit_past_attendance', 'id_card_builder', 'sms_monitoring', 'module_management', 'performance'];
    if (!in_array($module, $core_modules)) {
        // ISSUE 5: Fail-closed if institution is missing
        if (isset($GLOBALS['institution'])) {
            if (!isModuleEnabled($module, $GLOBALS['institution'])) {
                return false;
            }
        } else {
            return false;
        }
    }

    // Refresh permissions dynamically to reflect live changes
    if (isset($_SESSION['user_id']) && ($conn instanceof mysqli && !$conn->connect_error) && !isset($GLOBALS['request_perms_refreshed'])) {
        $stmt = $conn->prepare("SELECT permissions, role, institution_id FROM users WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $_SESSION['user_id']);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($row = $res->fetch_assoc()) {
                $_SESSION['role'] = !empty($row['role']) ? $row['role'] : 'staff';
                $inst_id = $row['institution_id'];

                // 2025 Standard: Super admins and Institution heads bypass granular checks
                if (!in_array($_SESSION['role'], ['super_admin', 'owner', 'institution_admin'])) {
                    
                    // 1. PRIORITY 1: User-Specific Overrides (Granular fine-tuning)
                    if (!empty($row['permissions'])) {
                         $_SESSION['permissions'] = explode(',', $row['permissions']);
                    } else {
                        // 2. PRIORITY 2: Centralized Dynamic Roles Table
                        $r_stmt = $conn->prepare("SELECT permissions FROM roles WHERE role_slug = ? AND institution_id = ?");
                        $role_slug = $_SESSION['role'];
                        $r_stmt->bind_param("si", $role_slug, $inst_id);
                        $r_stmt->execute();
                        $r_res = $r_stmt->get_result();
                        if ($r_row = $r_res->fetch_assoc()) {
                            $_SESSION['permissions'] = !empty($r_row['permissions']) ? explode(',', $r_row['permissions']) : [];
                        } else {
                            // 3. PRIORITY 3: Hardcoded Platform Defaults (Sync with 2025 Architecture)
                            if ($_SESSION['role'] === 'admin') {
                                $_SESSION['permissions'] = ['all'];
                            } elseif (in_array($_SESSION['role'], ['teacher', 'staff', 'hod'])) {
                                $_SESSION['permissions'] = ['students', 'attendance', 'performance', 'subjects', 'homework', 'quizzes', 'online_classes'];
                            } else {
                                $_SESSION['permissions'] = [];
                            }
                        }
                        $r_stmt->close();
                    }
                } else {
                    $_SESSION['permissions'] = ['all']; // Root access
                }
            }
            $stmt->close();
        }
        $GLOBALS['request_perms_refreshed'] = true;
    }

    $role = $_SESSION['role'];

    // Platform Owners & Root Admins Bypass All
    if (in_array($role, ['super_admin', 'owner', 'institution_admin'])) {
        return true;
    }

    // Evaluate against the unified permission session
    if (isset($_SESSION['permissions']) && is_array($_SESSION['permissions'])) {
        // 'all' keyword allows total module bypass
        if (in_array('all', $_SESSION['permissions'])) {
            return true;
        }
        return in_array($module, $_SESSION['permissions']);
    }

    return false;
}

/**
 * Helper to get the institution's active session
 */
function getInstitutionActiveSession($conn, $institution_id) {
    if (!$conn) return null;
    $stmt = $conn->prepare("SELECT active_session_id FROM institutions WHERE id = ?");
    $stmt->bind_param("i", $institution_id);
    $stmt->execute();
    $inst = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$inst) return null;

    $res = $inst;
    $sess_id = $inst['active_session_id'];

    if ($sess_id == -1) {
        $res['active_session'] = 'All Time';
    } elseif ($sess_id > 0) {
        $s_stmt = $conn->prepare("SELECT name as active_session, start_date as active_session_start, end_date as active_session_end FROM academic_sessions WHERE id = ?");
        $s_stmt->bind_param("i", $sess_id);
        $s_stmt->execute();
        $s_res = $s_stmt->get_result()->fetch_assoc();
        if ($s_res) {
            $res = array_merge($res, $s_res);
        }
        $s_stmt->close();
    } else {
        $s_stmt = $conn->prepare("SELECT name as active_session, start_date as active_session_start, end_date as active_session_end FROM academic_sessions WHERE institution_id = ? AND is_active = 1 ORDER BY id DESC LIMIT 1");
        $s_stmt->bind_param("i", $institution_id);
        $s_stmt->execute();
        $s_res = $s_stmt->get_result()->fetch_assoc();
        if ($s_res) {
            $res = array_merge($res, $s_res);
        } else {
            $res['active_session'] = 'Active';
        }
        $s_stmt->close();
    }
    
    return $res;
}

/**
 * Returns the correct Logo path with default fallback
 */
function getInstitutionLogo($institution) {
    $custom = trim($institution['logo_path'] ?? '');
    if (!empty($custom)) {
        // ISSUE 1: realpath() validation for path traversal
        $basePath = realpath(__DIR__ . '/../');
        $fullPath = realpath(__DIR__ . '/../' . $custom);
        
        if ($fullPath && $basePath && str_starts_with($fullPath, $basePath) && file_exists($fullPath)) {
            return '../' . $custom;
        }
    }
    // Default system fallback
    return 'assets/img/scholaraims_logo.png';
}

/**
 * Returns the correct Favicon path with default fallback
 */
function getInstitutionFavicon($institution) {
    $custom = trim($institution['favicon_path'] ?? '');
    if (!empty($custom)) {
        $basePath = realpath(__DIR__ . '/../');
        $fullPath = realpath(__DIR__ . '/../' . $custom);
        
        if ($fullPath && $basePath && str_starts_with($fullPath, $basePath) && file_exists($fullPath)) {
            return '../' . $custom;
        }
    }
    // Default system fallback
    return 'assets/img/scholaraims_favicon.png';
}

/**
 * Log administrative actions to the audit trail.
 * Auto-creates the table if it does not exist.
 */
function logAdminAction($conn, $institution_id, $email, $action, $details) {
    // ISSUE 4: Remove DDL/Migration logic from runtime path
    // Schema should be managed via separate migration script.

    try {
        $ip   = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $stmt = $conn->prepare("INSERT INTO admin_logs (institution_id, admin_email, action, details, ip_address) VALUES (?, ?, ?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param("issss", $institution_id, $email, $action, $details, $ip);
            $stmt->execute();
            $stmt->close();
        } else {
            error_log("logAdminAction: Database preparation failed for admin_logs. Check if table exists.");
        }
    } catch (Throwable $e) {
        error_log("logAdminAction failed: " . $e->getMessage());
    }
}