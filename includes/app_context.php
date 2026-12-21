<?php
require_once __DIR__ . '/AcademicShiftService.php';
/**
 * Application Context Helpers
 * Handles institution-wide settings, permissions, and approval logic.
 */
require_once __DIR__ . '/version.php';
require_once __DIR__ . '/SecurityHelper.php';
require_once __DIR__ . '/ModuleService.php';
require_once __DIR__ . '/url_helpers.php';
require_once __DIR__ . '/RolePermissionCatalog.php';
require_once __DIR__ . '/date_helpers.php';

// Direct Browser Route Guard:
// If a module inside student_management/ is accessed directly via browser GET,
// automatically enforce redirect to its canonical clean route.
if (PHP_SAPI !== 'cli' && !defined('APP_SHELL_LOADED')) {
    $visiblePath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '';
    if (str_contains($visiblePath, '/student_management/') || str_ends_with($visiblePath, '/student_management')) {
        $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        if (!str_ends_with($scriptName, '/index.php')) {
            $scriptBase = basename($scriptName);
            $standalonePrintables = [
                'attendance_export.php',
                'audit_logs_export.php',
                'performance_export.php',
                'library_report_export.php',
                'export_payroll.php',
                'print_payroll_sheet.php',
                'print_bank_letter.php',
                'print_loan_report.php',
                'print_tax_certificate.php',
                'print_batch_slips.php',
                'print_salary.php',
                'print_challan.php',
                'print_admission_form_voucher.php',
                'print_bulk_challans.php',
                'fee_concession_case.php',
                'print_timetable.php',
                'print_student_dossier.php',
                'print_uniform_form.php',
                'print_staff_access_handover.php',
                'id_card_print.php'
            ];
            $isAjaxOrWorker = str_contains(strtolower($scriptBase), 'ajax') || str_ends_with(strtolower($scriptBase), '_worker.php');
            $isPrintSlips = ($scriptBase === 'student_credential_settings.php' && ($_GET['action'] ?? '') === 'print_slips');
            if (!in_array($scriptBase, $standalonePrintables, true) && !$isPrintSlips && !$isAjaxOrWorker) {
                enforceCleanAppRoute($scriptBase);
            }
        }
    }
}


/**
 * Sentinel value representing the "All Time" view (no session filter).
 * Never equals a real academic_sessions.id (which are always positive integers).
 */
if (!defined('ALL_TIME_SENTINEL')) {
    define('ALL_TIME_SENTINEL', -1);
}

/**
 * Returns true when the given effective session ID represents the "All Time" view.
 * Use this everywhere instead of comparing == -1 directly.
 *
 * @param int|string $effective_id The resolved effective session ID.
 * @return bool
 */
function is_all_time_view($effective_id): bool {
    return (int)$effective_id === ALL_TIME_SENTINEL;
}

/**
 * Canonical effective-session resolver.
 *
 * Precedence (highest to lowest):
 *   1. $_SESSION['override_session_id'][$institution_id]  — browser-session temporary override
 *   2. users.default_session_id                           — user's saved personal default
 *   3. academic_sessions.is_active = 1                   — institution's System Active session
 *
 * Returns ALL_TIME_SENTINEL (-1) for the All Time view, a positive int session ID,
 * or 0 if no active session is configured anywhere.
 *
 * This is the ONLY place this logic should exist. Do NOT re-derive it elsewhere.
 *
 * @param mysqli $conn         Database connection.
 * @param int    $institution_id  The current institution's ID.
 * @return int
 */
function getEffectiveSessionId($conn, int $institution_id): int {
    // --- Priority 1: Browser-session temporary override (institution-keyed) ---
    if (session_status() !== PHP_SESSION_NONE &&
        isset($_SESSION['override_session_id']) &&
        is_array($_SESSION['override_session_id']) &&
        array_key_exists($institution_id, $_SESSION['override_session_id'])) {

        $raw = $_SESSION['override_session_id'][$institution_id];

        // All Time sentinel
        if ((int)$raw === ALL_TIME_SENTINEL) {
            return ALL_TIME_SENTINEL;
        }

        $check_id = intval($raw);
        if ($check_id > 0) {
            // Validate the override still belongs to this institution
            $v_stmt = $conn->prepare(
                "SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ? LIMIT 1"
            );
            if ($v_stmt) {
                $v_stmt->bind_param("ii", $check_id, $institution_id);
                $v_stmt->execute();
                $valid = $v_stmt->get_result()->num_rows > 0;
                $v_stmt->close();
                if ($valid) {
                    return $check_id;
                }
            }
            // Override is stale — clear it silently
            unset($_SESSION['override_session_id'][$institution_id]);
        }
    }

    // --- Priority 2: User's personal default session ---
    if (session_status() !== PHP_SESSION_NONE && !empty($_SESSION['user_id'])) {
        $uid = intval($_SESSION['user_id']);

        // Check session cache first to avoid an extra DB hit
        if (array_key_exists('user_default_session_id', $_SESSION)) {
            $cached = $_SESSION['user_default_session_id'];
            if ($cached !== null && (int)$cached > 0) {
                return (int)$cached;
            }
        } else {
            $u_stmt = $conn->prepare(
                "SELECT default_session_id FROM users WHERE id = ? AND institution_id = ? LIMIT 1"
            );
            if ($u_stmt) {
                $u_stmt->bind_param("ii", $uid, $institution_id);
                $u_stmt->execute();
                $u_row = $u_stmt->get_result()->fetch_assoc();
                $u_stmt->close();
                $personal = !empty($u_row['default_session_id']) ? intval($u_row['default_session_id']) : null;
                if ($personal !== null && $personal > 0) {
                    // Verify the personal default session belongs to this institution
                    $chk_sess = $conn->prepare("SELECT id FROM academic_sessions WHERE id = ? AND institution_id = ? LIMIT 1");
                    if ($chk_sess) {
                        $chk_sess->bind_param("ii", $personal, $institution_id);
                        $chk_sess->execute();
                        $sess_valid = $chk_sess->get_result()->num_rows > 0;
                        $chk_sess->close();
                        if ($sess_valid) {
                            $_SESSION['user_default_session_id'] = $personal;
                            return $personal;
                        }
                    }
                    $personal = null;
                }
                $_SESSION['user_default_session_id'] = null;
            }
        }
    }

    // --- Priority 3: Institution's System Active session (is_active = 1) ---
    $act_stmt = $conn->prepare(
        "SELECT id FROM academic_sessions WHERE institution_id = ? AND is_active = 1 ORDER BY id DESC LIMIT 1"
    );
    if ($act_stmt) {
        $act_stmt->bind_param("i", $institution_id);
        $act_stmt->execute();
        $act_row = $act_stmt->get_result()->fetch_assoc();
        $act_stmt->close();
        if ($act_row) {
            return (int)$act_row['id'];
        }
    }

    // No session configured
    return 0;
}

/**
 * Synchronize PHP runtime and MySQL session timezones to match the institution configuration.
 * Prevents midnight date mismatches between PHP date() and MySQL NOW()/CURDATE().
 *
 * @param mysqli|null $conn Database connection.
 * @param string|null $timezoneName Timezone identifier (e.g. 'Asia/Karachi', 'UTC', 'America/New_York').
 * @return DateTimeZone
 */
function syncInstitutionTimezone($conn = null, ?string $timezoneName = null): DateTimeZone {
    $tzName = !empty($timezoneName) ? trim($timezoneName) : 'Asia/Karachi';
    try {
        $tz = new DateTimeZone($tzName);
    } catch (Throwable $e) {
        $tzName = 'Asia/Karachi';
        $tz = new DateTimeZone($tzName);
    }

    // Set PHP default timezone
    date_default_timezone_set($tzName);

    // Calculate exact MySQL offset string (e.g., '+05:00', '-04:00', '+00:00')
    if ($conn instanceof mysqli && !$conn->connect_error) {
        $now = new DateTime('now', $tz);
        $offsetSeconds = $tz->getOffset($now);
        $hours = intval($offsetSeconds / 3600);
        $minutes = abs(intval(($offsetSeconds % 3600) / 60));
        $offsetFormatted = sprintf('%+03d:%02d', $hours, $minutes);
        $conn->query("SET time_zone = '$offsetFormatted'");
    }

    return $tz;
}

/**
 * Checks if the institution is properly set up and approved
 * 
 * @param mysqli $conn Database connection
 * @return array ['approved' => bool, 'institution' => array|null, 'message' => string]
 */
function checkInstitutionApproval($conn, ?int $explicitInstitutionId = null) {
    if (!$conn || $conn->connect_error) {
        return [
            'approved' => false, 
            'institution' => null, 
            'message' => "Database connection error."
        ];
    }

    try {
        // The short cache is only a fallback before a tenant is selected.
        // NOTE: The effective session ID is resolved LIVE on every request (after this block)
        // so the cache never stores a stale session context.
        $cache_ttl = 300;
        $sessionInstitutionId = ($explicitInstitutionId !== null && $explicitInstitutionId > 0)
            ? $explicitInstitutionId
            : ((session_status() !== PHP_SESSION_NONE) ? (int)($_SESSION['institution_id'] ?? 0) : 0);
        if ($sessionInstitutionId > 0) {
            // Never reuse module enablement from an earlier request for a signed-in tenant.
            $stmt = $conn->prepare("SELECT * FROM institutions WHERE id = ? LIMIT 1");
            if (!$stmt) {
                return [
                    'approved'    => false,
                    'institution' => null,
                    'message'     => "Institutional context is unavailable.",
                ];
            }
            $stmt->bind_param("i", $sessionInstitutionId);
            $stmt->execute();
            $institution = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$institution) {
                return [
                    'approved'    => false,
                    'institution' => null,
                    'message'     => "Institutional registration is incomplete.",
                ];
            }
            if ($explicitInstitutionId === null && session_status() !== PHP_SESSION_NONE) {
                $_SESSION['institution_cache']      = $institution;
                $_SESSION['institution_cache_time'] = time();
            }
        } elseif (session_status() !== PHP_SESSION_NONE &&
            isset($_SESSION['institution_cache'], $_SESSION['institution_cache_time']) &&
            (time() - $_SESSION['institution_cache_time'] < $cache_ttl) &&
            isset($_SESSION['institution_cache']['institution_name'])) {
            $institution = $_SESSION['institution_cache'];
        } else {
            $countResult = $conn->query("SELECT COUNT(*) AS institution_count FROM institutions");
            $institutionCount = $countResult ? (int)($countResult->fetch_assoc()['institution_count'] ?? 0) : 0;
            if ($institutionCount > 1) {
                error_log("Tenant isolation guard blocked anonymous first-institution bootstrap with {$institutionCount} institutions.");
                if (session_status() !== PHP_SESSION_NONE) {
                    unset($_SESSION['institution_cache'], $_SESSION['institution_cache_time']);
                }
                return [
                    'approved'    => false,
                    'institution' => null,
                    'message'     => "Institution isolation misconfiguration detected. Please contact support.",
                ];
            }

            $result = $conn->query("SELECT * FROM institutions ORDER BY id ASC LIMIT 1");
            if (!$result || $result->num_rows === 0) {
                return [
                    'approved'    => false,
                    'institution' => null,
                    'message'     => "Institutional registration is incomplete.",
                ];
            }
            $institution = $result->fetch_assoc();

            if (session_status() !== PHP_SESSION_NONE) {
                $_SESSION['institution_cache']      = $institution;
                $_SESSION['institution_cache_time'] = time();
            }
        }

        // --- CANONICAL SESSION RESOLUTION (single call, no duplication) ---
        // Applies: override -> personal default -> system active (is_active=1)
        $inst_id_for_sess = (int)$institution['id'];
        $effective_session_id = getEffectiveSessionId($conn, $inst_id_for_sess);

        // Stamp the effective session onto the institution array for downstream use
        $institution['active_session_id'] = $effective_session_id;

        if (is_all_time_view($effective_session_id)) {
            $institution['active_session'] = 'All Time';
        } elseif ($effective_session_id > 0) {
            if (isset($_SESSION['active_session_data'][$effective_session_id]) && is_array($_SESSION['active_session_data'][$effective_session_id])) {
                $s_row = $_SESSION['active_session_data'][$effective_session_id];
                $institution['active_session']       = $s_row['name'];
                $institution['active_session_start'] = $s_row['start_date'];
                $institution['active_session_end']   = $s_row['end_date'];
            } else {
                $s_stmt = $conn->prepare(
                    "SELECT name, start_date, end_date FROM academic_sessions WHERE id = ? AND institution_id = ? LIMIT 1"
                );
                if ($s_stmt) {
                    $s_stmt->bind_param("ii", $effective_session_id, $inst_id_for_sess);
                    $s_stmt->execute();
                    if ($s_row = $s_stmt->get_result()->fetch_assoc()) {
                        $institution['active_session']       = $s_row['name'];
                        $institution['active_session_start'] = $s_row['start_date'];
                        $institution['active_session_end']   = $s_row['end_date'];
                        if (session_status() !== PHP_SESSION_NONE) {
                            $_SESSION['active_session_data'][$effective_session_id] = $s_row;
                        }
                    } else {
                        $institution['active_session'] = 'Active';
                    }
                    $s_stmt->close();
                }
            }
        } else {
            // No session configured anywhere
            $institution['active_session'] = 'Active';
        }
        // ---------------------------------------------------------------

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

        // Synchronize PHP runtime and MySQL session timezones to match the institution configuration
        syncInstitutionTimezone($conn, $institution['timezone'] ?? null);

        // Handle approval status
        $status = $institution['approval_status'] ?? 'pending';

        if ($status === 'suspended') {
            return [
                'approved'    => false,
                'institution' => $institution,
                'message'     => "Resource access suspended. Please contact administrator.",
            ];
        }

        // We consider it 'approved' if it's explicitly 'approved' or 'active'
        $isApproved = ($status === 'approved' || $status === 'active');

        return [
            'approved'    => $isApproved,
            'institution' => $institution,
            'message'     => $isApproved ? '' : 'Institution is pending approval.',
        ];

    } catch (Exception $e) {
        return [
            'approved'    => false,
            'institution' => null,
            'message'     => "Error checking approval: " . $e->getMessage(),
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
        
        if (basename(str_replace('\\', '/', $redirectIfFail)) === 'institution_register.php') {
            $redirectIfFail = getAppBaseUrl() . 'install/index.php';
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
    
    // If enabled_modules is not set or empty, allow all modules by default
    if (!isset($institution['enabled_modules']) || $institution['enabled_modules'] === null || trim((string)$institution['enabled_modules']) === '') {
        return true;
    }
    
    $enabled = array_map('trim', explode(',', (string)$institution['enabled_modules']));
    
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

    $parent = ModuleService::getParentModuleMap()[trim((string)$module)] ?? null;
    if ($parent !== null) {
        $val = in_array($parent, $enabled, true);
    }

    return $val;
}

/**
 * Check tenant-configured student portal access and its global module dependency.
 */
function isStudentPortalModuleEnabled(string $module, array $institution): bool {
    $module = trim($module);
    if (!array_key_exists($module, ModuleService::getStudentPortalModuleCatalog())) {
        return false;
    }
    if (!in_array($module, ModuleService::getEnabledStudentPortalModules($institution), true)) {
        return false;
    }

    $dependency = ModuleService::getStudentPortalModuleDependencies()[$module] ?? null;
    return $dependency === null || isModuleEnabled($dependency, $institution);
}

/**
 * Block disabled student portal routes even when requested directly.
 */
function requireStudentPortalModuleEnabled(string $module, array $institution, bool $json = false): void {
    $isStudentContext = ($_SESSION['role'] ?? '') === 'student' || !empty($_SESSION['is_demo']);
    if (!$isStudentContext || isStudentPortalModuleEnabled($module, $institution)) {
        return;
    }

    http_response_code(403);
    if ($json) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'This student portal module is disabled.']);
    } else {
        echo '<div class="alert alert-warning m-4">This portal page is unavailable.</div>';
    }
    exit;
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

    if ($_SESSION['role'] === 'student' || (!empty($_SESSION['is_demo']) && $_SESSION['is_demo'] === true)) {
        return false;
    }

    // 0. GLOBAL MODULE ENABLEMENT CHECK
    // If we have an institution in session or can fetch it, check if module is globally enabled
    // Note: Some modules/actions are core or sub-permissions and shouldn't be blocked if not in the global modules list
    $core_modules = [
        'students', 'dashboard', 'profile', 'settings', 'staff_management', 'role_management',
        'institution_profile', 'email_administration', 'audit_logs', 'audit_admin_activity', 'audit_staff_activity', 'audit_student_activity', 'audit_login_history', 'audit_authentication', 'audit_system_events', 'audit_sensitive', 'audit_sensitive_data', 'audit_export', 'audit_dpa_export', 'audit_dpa_redact', 'security_sessions_view', 'security_sessions_revoke', 'security_alerts_view', 'security_alerts_manage', 'edit_past_attendance', 'module_management',
        'attendance_records', 'attendance_scanning', 'attendance_scan_records', 'attendance_qr_override',
        'student_exit_authorizations_view', 'student_exit_authorizations_create',
        'student_exit_authorizations_revoke', 'student_exit_authorizations_recurring',
        'fee_invoice_view', 'student_payment_lifecycle_view', 'student_fee_structure_view', 'student_fee_structure_manage', 'student_fee_concession_request', 'fee_invoice_issue', 'fee_payment_collect', 'fee_payment_reverse', 'fee_payment_date_adjust', 'admission_form_payment_date_adjust', 'fee_invoice_discount',
        'emergency_receipts', 'emergency_receipt_issue', 'emergency_receipt_reconcile',
        'fee_invoice_adjust', 'fee_invoice_delete', 'fee_plan_configure', 'fee_invoice_notify', 'fee_invoice_export',
        'library_analytics', 'library_books', 'library_transactions', 'library_audit', 'staff_library',
        'communication_logs', 'roll_number_settings', 'exam_students', 'exam_students_manage', 'sbte_correction_request', 'sbte_correction_review',
        'student_credentials', 'student_permanent_delete', 'admission_students', 'admission_lifecycle', 'admission_installment_terms', 'view_lifecycle_history', 'freeze_admission',
        'admission_intake', 'issue_admission_form_voucher', 'delete_admission_form_voucher', 'admission_collect_fees', 'admission_reports', 'admission_locations',
        'resume_admission', 'cancel_admission', 'dropout_student', 'readmit_student',
        'transfer_student', 'issue_refund', 'reinstate_admission', 'override_seat_capacity',
        'promotion_management', 'dashboard_executive', 'dashboard_faculty',
        'dashboard_finance', 'dashboard_admissions', 'dashboard_examinations', 'timetable_manage'
    ];
    $hasModuleDependency = isset(ModuleService::getParentModuleMap()[$module]);
    if ($hasModuleDependency || (!isset(RolePermissionCatalog::ACTION_LABELS[$module]) && !in_array($module, $core_modules, true))) {
        $inst = $GLOBALS['institution'] ?? null;
        if (!$inst && isset($_SESSION['institution_id']) && ($conn instanceof mysqli && !$conn->connect_error)) {
            $inst_stmt = $conn->prepare("SELECT * FROM institutions WHERE id = ? LIMIT 1");
            if ($inst_stmt) {
                $inst_id = (int)$_SESSION['institution_id'];
                $inst_stmt->bind_param("i", $inst_id);
                $inst_stmt->execute();
                $inst = $inst_stmt->get_result()->fetch_assoc();
                $inst_stmt->close();
                $GLOBALS['institution'] = $inst;
            }
        }
        if ($inst) {
            if (!isModuleEnabled($module, $inst)) {
                return false;
            }
        }
    }

    // Refresh once per request so an administrator's access changes take effect
    // on the target account's very next navigation/API request.
    if (isset($_SESSION['user_id']) && !isset($GLOBALS['request_perms_refreshed'])) {
        // Never reuse cached grants when the account cannot be confirmed in this institution.
        $institutionId = (int)($_SESSION['institution_id'] ?? 0);
        $_SESSION['permissions'] = [];
        if ($institutionId <= 0 || !($conn instanceof mysqli) || $conn->connect_error) {
            return false;
        }
        $stmt = $conn->prepare('SELECT permissions, role FROM users WHERE id = ? AND institution_id = ?');
        if (!$stmt) return false;
        $stmt->bind_param('ii', $_SESSION['user_id'], $institutionId);
        $row = $stmt->execute() ? $stmt->get_result()->fetch_assoc() : null;
        $stmt->close();
        if (!$row || empty($row['role']) || strtolower(trim($row['role'])) === 'student') {
            return false;
        }
        $_SESSION['role'] = $row['role'];
        $_SESSION['permissions'] = RolePermissionCatalog::resolveEffectivePermissions(
            $conn, $institutionId, $row['role'],
            $row['permissions'] !== null ? (string)$row['permissions'] : null
        );
        $_SESSION['perms_refresh_time'] = time();
        $GLOBALS['request_perms_refreshed'] = true;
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

function requirePageAction(string $page, $action): void {
    $rules = RolePermissionCatalog::ACTION_GATES[$page] ?? null;
    if (!is_string($action) || !$rules) {
        http_response_code(400);
        exit(json_encode(['success' => false, 'status' => 'error', 'message' => 'Invalid action.']));
    }
    foreach ((array)($rules[$action] ?? []) as $permission) {
        if (!checkPermission($permission)) {
            http_response_code(403);
            header('Content-Type: application/json');
            exit(json_encode(['success' => false, 'status' => 'error', 'message' => 'Access denied. Required permission: ' . RolePermissionCatalog::ACTION_LABELS[$permission]]));
        }
    }
}

function hasInstitutionWideScannerScope(): bool {
    return checkPermission('scanner_institution_wide') || hasInstitutionWideAcademicScope();
}

/** Examination scope only. Each workflow still requires its own action permissions. */
function hasInstitutionWideExamScopeFor(string $role, array $permissions): bool {
    return hasInstitutionWideAcademicScopeForRole($role)
        || (trim($role) !== '' && strtolower(trim($role)) !== 'student'
            && RolePermissionCatalog::hasPermission($permissions, 'exam_institution_wide'));
}

function hasInstitutionWideExamScope(): bool {
    return checkPermission('exam_institution_wide') || hasInstitutionWideAcademicScope();
}

/** Institution-wide academic data access; every other staff role is program-scoped. */
function hasInstitutionWideAcademicScopeForRole(string $role): bool {
    return in_array(strtolower(trim($role)), ['super_admin', 'owner', 'admin', 'principal'], true);
}

function hasInstitutionWideAcademicScope(): bool {
    return hasInstitutionWideAcademicScopeForRole((string)($_SESSION['role'] ?? ''));
}

/**
 * Returns the institution's System Active session row (the one with is_active=1).
 * This always reflects the permanent system setting, regardless of any user override.
 * For the per-request effective session, use getEffectiveSessionId() instead.
 */
function getInstitutionActiveSession($conn, $institution_id) {
    if (!$conn) return null;

    $institution_id = (int)$institution_id;
    $res = ['institution_id' => $institution_id];

    $s_stmt = $conn->prepare(
        "SELECT id, name AS active_session, start_date AS active_session_start, end_date AS active_session_end "
        . "FROM academic_sessions WHERE institution_id = ? AND is_active = 1 ORDER BY id DESC LIMIT 1"
    );
    if ($s_stmt) {
        $s_stmt->bind_param("i", $institution_id);
        $s_stmt->execute();
        $s_res = $s_stmt->get_result()->fetch_assoc();
        $s_stmt->close();
        if ($s_res) {
            $res = array_merge($res, $s_res);
            $res['active_session_id'] = $s_res['id'];
        } else {
            $res['active_session']    = 'Active';
            $res['active_session_id'] = 0;
        }
    }

    return $res;
}

/**
 * Resolves a relative custom branding path safely within the application root.
 */
function resolveSafeBrandingAssetPath(?string $customPath): ?string {
    $custom = trim($customPath ?? '');
    if ($custom === '') {
        return null;
    }
    $baseDir = realpath(__DIR__ . '/..');
    if (!$baseDir) {
        return null;
    }
    $baseWithSep = rtrim($baseDir, '\\/') . DIRECTORY_SEPARATOR;
    $fullPath = realpath(__DIR__ . '/../' . $custom);
    if ($fullPath && str_starts_with($fullPath, $baseWithSep) && file_exists($fullPath)) {
        return '../' . $custom;
    }
    return null;
}

/**
 * Returns the correct Logo path with default fallback
 */
function getInstitutionLogo($institution) {
    $safe = resolveSafeBrandingAssetPath($institution['logo_path'] ?? null);
    return $safe ?? 'assets/img/scholaraims_logo.png';
}

/**
 * Returns the correct Small Logo path with default fallback
 */
function getInstitutionSmallLogo($institution) {
    $safe = resolveSafeBrandingAssetPath($institution['logo_small_path'] ?? null);
    return $safe ?? getInstitutionLogo($institution);
}

/**
 * Returns the correct Favicon path with default fallback
 */
function getInstitutionFavicon($institution) {
    $safe = resolveSafeBrandingAssetPath($institution['favicon_path'] ?? null);
    return $safe ?? 'assets/img/scholaraims_favicon.png';
}

require_once(__DIR__ . '/audit_helpers.php');

/**
 * Standardized JSON API Dispatcher
 */
if (!function_exists('jsonResponse')) {
    function jsonResponse(array $data, int $statusCode = 200): void {
        if (!headers_sent()) {
            http_response_code($statusCode);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }
}

/**
 * Standardized JSON Error Dispatcher
 */
if (!function_exists('jsonError')) {
    function jsonError(string $message, int $statusCode = 400, array $extra = []): void {
        jsonResponse(array_merge(['success' => false, 'error' => $message, 'message' => $message], $extra), $statusCode);
    }
}

/**
 * Verify CSRF Token with constant-time equality check
 */
if (!function_exists('verifyCsrfToken')) {
    function verifyCsrfToken(?string $token = null): bool {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $sessionToken = $_SESSION['csrf_token'] ?? '';
        if (empty($sessionToken)) {
            return false;
        }
        $checkToken = $token ?? $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_GET['csrf_token'] ?? '';
        return hash_equals($sessionToken, (string)$checkToken);
    }
}

/**
 * Enforce CSRF Token validation or terminate with 403 Forbidden
 */
if (!function_exists('requireCsrfToken')) {
    function requireCsrfToken(): void {
        if (!verifyCsrfToken()) {
            if (!empty($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false) {
                jsonError('Invalid or expired CSRF token.', 403);
            }
            http_response_code(403);
            die('Access Denied: Invalid or expired CSRF token.');
        }
    }
}

/**
 * Format bytes into human-readable string (B, KB, MB, GB, TB)
 */
if (!function_exists('formatBytes')) {
    function formatBytes($bytes, int $precision = 2): string {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max((float)$bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min((int)$pow, count($units) - 1);
        $bytes /= pow(1024, $pow);
        return round($bytes, $precision) . ' ' . $units[$pow];
    }
}
