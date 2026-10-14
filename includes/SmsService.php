<?php
/**
 * ScholarAIMS - SMS & Multi-Channel Messaging Service
 * Handles SMS diagnostics, gateway health tests, queue manipulation, 
 * carrier failure analysis, and 360° communication timeline logs.
 */

require_once(__DIR__ . '/app_context.php');
require_once(__DIR__ . '/SecurityHelper.php');
require_once(__DIR__ . '/AttachmentService.php');
require_once(__DIR__ . '/sms_helper.php');
require_once(__DIR__ . '/AddonLicenseService.php');

class SmsService {
    private const WORKER_LOCK = 'scholaraims_sms_queue_worker';
    private const WORKER_KEY = 'sms_queue';
    private const RECONCILIATION_MAX_AGE_HOURS = 72;
    private const RECONCILIATION_MAX_ATTEMPTS = 72;

    /**
     * Pre-fetch SMS Monitoring settings, queue counts, and paginated queue items.
     */
    public static function getSmsDebugData(mysqli $conn, int $institution_id, array $institution, int $page = 1, int $per_page = 100): array {
        $per_page = in_array($per_page, [10, 25, 50], true) ? $per_page : 10;
        $institution['has_pro_sms_addon'] = AddonLicenseService::hasValidSmsProEntitlement($conn, $institution_id) ? 1 : 0;
        // Fetch Settings
        $stmt = $conn->prepare("SELECT 
            messaging_service, messaging_mode, 
            smsgate_cloud_url, smsgate_local_ip, smsgate_local_port, smsgate_username, smsgate_device_id,
            (smsgate_password IS NOT NULL AND smsgate_password <> '') AS smsgate_password_configured,
            twilio_sid, twilio_phone, twilio_whatsapp_sid, twilio_whatsapp_phone,
            (twilio_token IS NOT NULL AND twilio_token <> '') AS twilio_token_configured,
            (twilio_whatsapp_token IS NOT NULL AND twilio_whatsapp_token <> '') AS twilio_whatsapp_token_configured,
            sms_batch_size, sms_batch_delay, auto_send_sms, enable_sms
        FROM global_attendance_settings WHERE institution_id = ?");
        $stmt->bind_param("i", $institution_id);
        $stmt->execute();
        $settings = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();

        // Pro SMS Addon Fallback & WhatsApp Mode Enforcement
        if ($settings && in_array($settings['messaging_service'] ?? '', ['smsgate_cloud', 'smsgate_local']) && empty($institution['has_pro_sms_addon'])) {
            $settings['messaging_service'] = 'twilio';
        }
        if (($settings['messaging_mode'] ?? 'sms') === 'whatsapp') {
            $settings['messaging_service'] = 'twilio';
        }

        // Count statuses
        $counts = ['pending' => 0, 'sent' => 0, 'failed' => 0, 'accepted' => 0];
        $cnt_stmt = $conn->prepare("SELECT status, COUNT(*) as c FROM sms_queue WHERE institution_id=? GROUP BY status");
        $cnt_stmt->bind_param("i", $institution_id);
        $cnt_stmt->execute();
        $cnt_res = $cnt_stmt->get_result();
        while ($cr = $cnt_res->fetch_assoc()) {
            $count = (int)$cr['c'];
            if (in_array($cr['status'], ['pending', 'retry', 'processing'], true)) $counts['pending'] += $count;
            if (in_array($cr['status'], ['sent', 'delivered'], true)) $counts['sent'] += $count;
            if (in_array($cr['status'], ['failed', 'dead_letter', 'uncertain', 'blocked'], true)) $counts['failed'] += $count;
            if ($cr['status'] === 'provider_accepted') $counts['accepted'] += $count;
        }
        $cnt_stmt->close();

        // Pagination
        $page = max(1, $page);
        $offset = ($page - 1) * $per_page;

        $tot_stmt = $conn->prepare("SELECT COUNT(*) as total FROM sms_queue WHERE institution_id=?");
        $tot_stmt->bind_param("i", $institution_id);
        $tot_stmt->execute();
        $total_count = (int)($tot_stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $tot_stmt->close();

        $total_pages = max(1, (int)ceil($total_count / $per_page));

        // Load paginated queue items
        $q_stmt = $conn->prepare("SELECT q.id, q.source, q.phone_number, q.message, q.messaging_mode, q.status, q.error_message, q.safe_error_code, q.created_at, q.processed_at, s.name as student_name, s.email as student_email
            FROM sms_queue q 
            LEFT JOIN students s ON q.student_id = s.id AND s.institution_id = q.institution_id
            WHERE q.institution_id=? ORDER BY q.id DESC LIMIT ? OFFSET ?");
        $q_stmt->bind_param("iii", $institution_id, $per_page, $offset);
        $q_stmt->execute();
        $qres = $q_stmt->get_result();
        $queue = [];
        while ($row = $qres->fetch_assoc()) {
            $queue[] = $row;
        }
        $q_stmt->close();

        return [
            'settings'    => $settings,
            'counts'      => $counts,
            'total_count' => $total_count,
            'total_pages' => $total_pages,
            'page'        => $page,
            'per_page'    => $per_page,
            'queue_health' => self::queueHealth($conn, $institution_id),
            'queue'       => $queue
        ];
    }

    /**
     * Handle state-modifying actions in the debug console.
     */
    public static function executeDebugAction(mysqli $conn, int $institution_id, string $action, array $params, array $institution, string $user_email): array {
        switch ($action) {
            case 'toggle_auto_send':
                $get_curr = $conn->prepare("SELECT auto_send_sms FROM global_attendance_settings WHERE institution_id=?");
                $get_curr->bind_param("i", $institution_id);
                $get_curr->execute();
                $current = (int)($get_curr->get_result()->fetch_assoc()['auto_send_sms'] ?? 0);
                $get_curr->close();

                $new = $current ? 0 : 1;
                $stmt = $conn->prepare("UPDATE global_attendance_settings SET auto_send_sms = ? WHERE institution_id = ?");
                $stmt->bind_param("ii", $new, $institution_id);
                $res = $stmt->execute();
                $stmt->close();
                logAdminAction($conn, $institution_id, $user_email, "SMS_AUTO_TOGGLE", "Toggled SMS auto-send to " . ($new ? 'ON' : 'OFF'));
                return ['success' => $res, 'message' => 'Auto-send is now ' . ($new ? 'ON' : 'OFF')];

            case 'requeue':
                $rid = (int)($params['id'] ?? 0);
                $res = self::retryFailedMessages($conn, $institution_id, $rid);
                if ($res['success'] && $res['retried'] > 0) {
                    logAdminAction($conn, $institution_id, $user_email, "SMS_REQUEUE", "Requeued SMS item ID: $rid");
                    return ['success' => true, 'message' => 'Message requeued.'];
                }
                return ['success' => false, 'message' => 'Message not found, already pending, or was canceled.'];

            case 'requeue_all_failed':
                $res = self::retryFailedMessages($conn, $institution_id);
                logAdminAction($conn, $institution_id, $user_email, "SMS_REQUEUE_ALL", "Requeued all eligible failed SMS messages: " . $res['retried']);
                return ['success' => true, 'message' => $res['message']];

            case 'clear_history':
                $redacted = self::applyRetention($conn, $institution_id, 0);
                logAdminAction($conn, $institution_id, $user_email, "SMS_REDACT_HISTORY", "Redacted terminal SMS content: $redacted");
                return ['success' => true, 'message' => "Redacted sensitive content from $redacted completed message(s). Delivery records were retained."];

            case 'remove_all_pending':
                $result = self::cancelPendingMessages($conn, $institution_id);
                logAdminAction($conn, $institution_id, $user_email, "SMS_CANCEL_PENDING", "Canceled pending queue items: " . $result['canceled']);
                return ['success' => true, 'message' => $result['message']];

            default:
                return ['success' => false, 'message' => 'Unknown action.'];
        }
    }

    /**
     * Run a live API test against the configured gateway.
     */
    public static function runLiveTest(mysqli $conn, int $institution_id, array $settings, string $test_phone, array $institution): array {
        if (empty($settings['enable_sms'])) {
            return ['success' => false, 'error' => 'Messaging service is disabled. Enable it before sending a test message.'];
        }
        if (in_array($settings['messaging_service'] ?? '', ['smsgate_cloud', 'smsgate_local'], true)
            && !AddonLicenseService::hasValidSmsProEntitlement($conn, $institution_id)) {
            return ['success' => false, 'error' => 'The Pro SMS add-on license is inactive or could not be verified.'];
        }
        $credentialHealth = self::credentialHealthFromSettings($settings);
        if (empty($credentialHealth['configured'])) {
            return [
                'success' => false,
                'error' => $credentialHealth['message'],
                'error_code' => $credentialHealth['code'],
            ];
        }
        $test_phone = trim($test_phone);
        if (empty($test_phone)) {
            return ['success' => false, 'error' => 'Please enter a test phone number (e.g. 03xxxxxxxxx or +923xxxxxxxxx).'];
        }

        $clean_digits = preg_replace('/\D/', '', $test_phone);
        if (strlen($clean_digits) < 7 || strlen($clean_digits) > 15) {
            return ['success' => false, 'error' => 'Invalid phone number. Please enter a valid 7 to 15 digit phone number.'];
        }

        $test_phone = MessagingQueueService::normalizePhone(
            $test_phone,
            (string)($settings['sms_default_country_calling_code'] ?? '92')
        );
        if ($test_phone === '') {
            return ['success' => false, 'error' => 'Invalid phone number for the configured country calling code.'];
        }

        $mode = ($settings['messaging_mode'] ?? 'sms') === 'whatsapp' ? 'whatsapp' : 'sms';
        $message = 'ScholarAIMS messaging gateway test at ' . date('h:i A') . '.';
        $requestKey = 'diagnostic:' . bin2hex(random_bytes(16));
        $queued = MessagingQueueService::enqueue(
            $conn,
            $institution_id,
            null,
            $test_phone,
            $message,
            $mode,
            'diagnostic',
            [
                'business_type' => 'gateway_diagnostic',
                'business_id' => $requestKey,
                'idempotency_key' => $requestKey,
                'legal_basis' => 'legitimate_interest',
                'priority' => 9,
            ]
        );
        if (empty($queued['success']) || empty($queued['message_uuid'])) {
            return [
                'success' => false,
                'status' => 'failed',
                'error' => $queued['message'] ?? 'The diagnostic message could not be queued.',
                'error_code' => $queued['error_code'] ?? 'DIAGNOSTIC_QUEUE_FAILED',
            ];
        }

        self::processSmsQueue($conn, $institution_id, $settings, 1, 'diagnostic');
        $messageUuid = (string)$queued['message_uuid'];
        $state = $conn->prepare(
            'SELECT status, provider_message_id, error_message, safe_error_code
             FROM sms_queue WHERE institution_id = ? AND message_uuid = ? LIMIT 1'
        );
        if (!$state) {
            return ['success' => false, 'status' => 'failed', 'error' => 'The diagnostic result could not be loaded.', 'error_code' => 'DIAGNOSTIC_STATE_UNAVAILABLE'];
        }
        $state->bind_param('is', $institution_id, $messageUuid);
        $state->execute();
        $row = $state->get_result()->fetch_assoc() ?: [];
        $state->close();
        $res_status = (string)($row['status'] ?? 'failed');
        $res_error = $row['error_message'] ?? null;

        return [
            'success'    => $res_status === 'provider_accepted',
            'status'     => $res_status,
            'error'      => $res_error,
            'error_code' => $row['safe_error_code'] ?? null,
            'provider_message_id' => $row['provider_message_id'] ?? null,
            'message_id' => $messageUuid,
        ];
    }

    /**
     * Get individual recipient / phone-level 360° communication timeline logs.
     */
    public static function getSmsReportData(
        mysqli $conn, 
        int $institution_id, 
        ?int $student_id, 
        ?string $phone, 
        string $searchQuery, 
        int $page = 1, 
        int $per_page = 50,
        ?int $user_id = null
    ): array {
        $person_name = "Unknown Recipient";
        $person_meta = "";
        $person_icon = "ti ti-message";
        $person_email = null;
        $person_avatar = null;
        $countryCode = self::messagingCountryCode($conn, $institution_id);
        $phone = $phone ? MessagingQueueService::normalizePhone($phone, $countryCode) : null;

        if ($student_id) {
            $stmt = $conn->prepare("SELECT name, roll_no, class_name, section, parent_phone, email, student_image FROM students WHERE id = ? AND institution_id = ?");
            $stmt->bind_param("ii", $student_id, $institution_id);
            $stmt->execute();
            $student = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($student) {
                $person_name = $student['name'];
                $person_meta = "Student | Roll: " . ($student['roll_no'] ?? 'N/A') . " | " . ($student['class_name'] ?? '') . (!empty($student['section']) ? ' (' . $student['section'] . ')' : '');
                $person_icon = "ti ti-school";
                if (!$phone && !empty($student['parent_phone'])) {
                    $phone = MessagingQueueService::normalizePhone((string)$student['parent_phone'], $countryCode);
                }
                if (!empty($student['email'])) $person_email = $student['email'];
                $imgFile = basename($student['student_image'] ?? '');
                if (!empty($imgFile) && !in_array($imgFile, ['placeholder.png', 'student_default.png'])) {
                    if (AttachmentService::resolveFilePath($imgFile)) {
                        $person_avatar = getAppBaseUrl() . 'attachment/' . rawurlencode($imgFile);
                    }
                }
            }
        } elseif ($user_id) {
            $stmt = $conn->prepare("SELECT id, name, role, username, email, phone FROM users WHERE id = ? AND institution_id = ? AND role != 'student' LIMIT 1");
            $stmt->bind_param('ii', $user_id, $institution_id);
            $stmt->execute();
            $staff = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($staff) {
                $person_name = (string)$staff['name'];
                $person_meta = ucfirst((string)$staff['role']) . ' | @' . (string)$staff['username'];
                $person_icon = 'ti ti-user-star';
                $person_email = $staff['email'] ?: null;
                $phone = MessagingQueueService::normalizePhone((string)($staff['phone'] ?? ''), $countryCode) ?: null;
            }
        } elseif ($phone) {
            $variants = self::phoneVariants($phone, $countryCode);
            $placeholders = implode(',', array_fill(0, count($variants), '?'));
            $staffParams = array_merge([$institution_id], $variants);
            $staffTypes = 'i' . str_repeat('s', count($variants));
            $stmt = $conn->prepare("SELECT name, role, username, email FROM users WHERE institution_id = ? AND phone IN ({$placeholders}) LIMIT 2");
            $stmt->bind_param($staffTypes, ...$staffParams);
            $stmt->execute();
            $staffRows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            $studentParams = array_merge([$institution_id], $variants);
            $studentTypes = 'i' . str_repeat('s', count($variants));
            $stmt = $conn->prepare("SELECT name, roll_no, class_name, email FROM students WHERE institution_id = ? AND parent_phone IN ({$placeholders}) LIMIT 2");
            $stmt->bind_param($studentTypes, ...$studentParams);
            $stmt->execute();
            $studentRows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            if (count($staffRows) + count($studentRows) === 1 && $staffRows) {
                $staff = $staffRows[0];
                $person_name = $staff['name'];
                $person_meta = ucfirst($staff['role']) . " | @" . $staff['username'];
                $person_icon = "ti ti-user-star";
                if (!empty($staff['email'])) $person_email = $staff['email'];
            } elseif (count($staffRows) + count($studentRows) === 1) {
                $student = $studentRows[0];
                $person_name = $student['name'] . " (Parent)";
                $person_meta = "Student: " . $student['name'] . " | Roll: " . ($student['roll_no'] ?? '');
                $person_icon = "ti ti-users";
            } elseif (count($staffRows) + count($studentRows) > 1) {
                $person_name = 'Shared phone number';
                $person_meta = 'Multiple recipients use this number; history is not assigned to one person.';
                $person_icon = 'ti ti-users-group';
            }
        }

        // Fetch logs
        $where_clauses = ["institution_id = ?", "messaging_mode IN ('sms','whatsapp')"];
        $params = [$institution_id];
        $types = "i";

        if ($student_id) {
            $where_clauses[] = "student_id = ?";
            $params[] = $student_id;
            $types .= "i";
        } elseif ($user_id) {
            $where_clauses[] = "recipient_user_id = ?";
            $params[] = $user_id;
            $types .= "i";
        } elseif ($phone) {
            $variants = self::phoneVariants($phone, $countryCode);
            $where_clauses[] = 'phone_number IN (' . implode(',', array_fill(0, count($variants), '?')) . ')';
            foreach ($variants as $variant) {
                $params[] = $variant;
                $types .= 's';
            }
        }

        if (!empty($searchQuery)) {
            $where_clauses[] = "(message LIKE ? OR phone_number LIKE ?)";
            $searchWild = '%' . $searchQuery . '%';
            $params[] = $searchWild;
            $params[] = $searchWild;
            $types .= "ss";
        }

        $where_sql = implode(" AND ", $where_clauses);

        // Count total
        $c_stmt = $conn->prepare("SELECT COUNT(*) as total FROM sms_queue WHERE $where_sql");
        $c_stmt->bind_param($types, ...$params);
        $c_stmt->execute();
        $total_rows = (int)($c_stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $c_stmt->close();

        $total_pages = max(1, (int)ceil($total_rows / $per_page));
        $page = min($page, $total_pages);
        $offset = ($page - 1) * $per_page;

        $stats = ['delivered' => 0, 'accepted' => 0, 'failed' => 0, 'pending' => 0];
        $s_stmt = $conn->prepare("SELECT status, COUNT(*) AS total FROM sms_queue WHERE $where_sql GROUP BY status");
        $s_stmt->bind_param($types, ...$params);
        $s_stmt->execute();
        $s_res = $s_stmt->get_result();
        while ($row = $s_res->fetch_assoc()) {
            $status = (string)$row['status'];
            $count = (int)$row['total'];
            if ($status === 'delivered') {
                $stats['delivered'] += $count;
            } elseif (in_array($status, ['provider_accepted', 'sent'], true)) {
                $stats['accepted'] += $count;
            } elseif (in_array($status, ['failed', 'dead_letter', 'blocked', 'uncertain'], true)) {
                $stats['failed'] += $count;
            } elseif (in_array($status, ['pending', 'processing', 'retry'], true)) {
                $stats['pending'] += $count;
            }
        }
        $s_stmt->close();

        // Fetch logs
        $log_sql = "SELECT id, phone_number, message, messaging_mode, status, safe_error_code, created_at, processed_at
                    FROM sms_queue WHERE $where_sql ORDER BY id DESC LIMIT ? OFFSET ?";
        $params[] = $per_page;
        $params[] = $offset;
        $types .= "ii";

        $l_stmt = $conn->prepare($log_sql);
        $l_stmt->bind_param($types, ...$params);
        $l_stmt->execute();
        $l_res = $l_stmt->get_result();
        $logs = [];
        while ($r = $l_res->fetch_assoc()) {
            $logs[] = $r;
        }
        $l_stmt->close();

        return [
            'person_name'   => $person_name,
            'person_meta'   => $person_meta,
            'person_icon'   => $person_icon,
            'person_email'  => $person_email,
            'person_avatar' => $person_avatar,
            'phone'         => $phone,
            'student_id'    => $student_id,
            'user_id'       => $user_id,
            'search_query'  => $searchQuery,
            'total_rows'    => $total_rows,
            'total_pages'   => $total_pages,
            'page'          => $page,
            'per_page'      => $per_page,
            'stats'         => $stats,
            'logs'          => $logs
        ];
    }

    private static function phoneVariants(string $phone, string $countryCode = '92'): array {
        $canonical = MessagingQueueService::normalizePhone($phone, $countryCode);
        if ($canonical === '') return [$phone];
        $digits = substr($canonical, 1);
        $variants = [$canonical, $digits];
        if (str_starts_with($digits, $countryCode) && strlen($digits) > strlen($countryCode) + 5) {
            $national = substr($digits, strlen($countryCode));
            $variants[] = $national;
            $variants[] = '0' . $national;
        }
        return array_values(array_unique($variants));
    }

    private static function messagingCountryCode(mysqli $conn, int $institutionId): string {
        $stmt = $conn->prepare('SELECT sms_default_country_calling_code FROM global_attendance_settings WHERE institution_id = ? LIMIT 1');
        if (!$stmt) return '92';
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $code = (string)($stmt->get_result()->fetch_assoc()['sms_default_country_calling_code'] ?? '92');
        $stmt->close();
        return preg_match('/^[1-9][0-9]{0,3}$/', $code) ? $code : '92';
    }

    /**
     * Fetch global attendance & SMS settings for institution
     */
    public static function getInstitutionSettings(mysqli $conn, int $institution_id): ?array {
        $stmt_s = $conn->prepare("SELECT
            enable_sms, auto_send_sms, messaging_mode, messaging_service,
            twilio_sid, twilio_token, twilio_phone,
            twilio_whatsapp_sid, twilio_whatsapp_token, twilio_whatsapp_phone, twilio_whatsapp_content_sid,
            smsgate_username, smsgate_password, smsgate_local_ip, smsgate_local_port,
            smsgate_allow_insecure_lan, smsgate_device_id, smsgate_cloud_url,
            sms_batch_size, sms_batch_delay, sms_require_consent,
            sms_daily_segment_limit, sms_max_segments_per_message,
            sms_template_announcement,
            sms_default_country_calling_code, sms_timezone, sms_quiet_hours_enabled,
            sms_quiet_start, sms_quiet_end
            FROM global_attendance_settings WHERE institution_id = ?");
        if (!$stmt_s) return null;
        $stmt_s->bind_param("i", $institution_id);
        $stmt_s->execute();
        $settings = $stmt_s->get_result()->fetch_assoc();
        $stmt_s->close();
        return $settings ?: null;
    }

    /** Return credential readiness without exposing or redisplaying a secret. */
    public static function credentialHealth(mysqli $conn, int $institutionId): array {
        return self::credentialHealthFromSettings(self::getInstitutionSettings($conn, $institutionId) ?? []);
    }

    public static function credentialHealthFromSettings(array $settings): array {
        $mode = (string)($settings['messaging_mode'] ?? 'sms');
        $service = $mode === 'whatsapp' ? 'twilio' : (string)($settings['messaging_service'] ?? 'twilio');

        if (in_array($service, ['smsgate_cloud', 'smsgate_local'], true)) {
            if (trim((string)($settings['smsgate_username'] ?? '')) === '') {
                return ['configured' => false, 'code' => 'SMSGATE_USERNAME_MISSING', 'label' => 'Setup required', 'message' => 'Enter the SMS Gate Cloud username in Edit Messaging Setup.'];
            }
            $encrypted = trim((string)($settings['smsgate_password'] ?? ''));
            if ($encrypted === '') {
                return ['configured' => false, 'code' => 'SMSGATE_PASSWORD_MISSING', 'label' => 'Setup required', 'message' => 'Enter the SMS Gate Cloud password in Edit Messaging Setup.'];
            }
            try {
                $plain = SecurityHelper::decrypt($encrypted);
            } catch (Throwable $e) {
                $plain = '';
            }
            if ($plain === '') {
                return ['configured' => false, 'code' => 'SMSGATE_SECRET_UNREADABLE', 'label' => 'Re-enter password', 'message' => 'The saved SMS Gate password cannot be unlocked with the current application key. Open Edit Messaging Setup, enter the current Cloud Password again, and save.'];
            }
            return ['configured' => true, 'code' => null, 'label' => 'Protected', 'message' => 'SMS Gate credentials are ready.'];
        }

        $isWhatsApp = $mode === 'whatsapp';
        $sid = trim((string)($isWhatsApp && !empty($settings['twilio_whatsapp_sid']) ? $settings['twilio_whatsapp_sid'] : ($settings['twilio_sid'] ?? '')));
        $sender = trim((string)($isWhatsApp && !empty($settings['twilio_whatsapp_phone']) ? $settings['twilio_whatsapp_phone'] : ($settings['twilio_phone'] ?? '')));
        $encrypted = trim((string)($isWhatsApp && !empty($settings['twilio_whatsapp_token']) ? $settings['twilio_whatsapp_token'] : ($settings['twilio_token'] ?? '')));
        if ($sid === '' || $sender === '' || $encrypted === '') {
            return ['configured' => false, 'code' => 'TWILIO_CONFIG_MISSING', 'label' => 'Setup required', 'message' => 'Complete the Twilio account, sender, and auth-token fields in Edit Messaging Setup.'];
        }
        try {
            $plain = SecurityHelper::decrypt($encrypted);
        } catch (Throwable $e) {
            $plain = '';
        }
        if ($plain === '') {
            return ['configured' => false, 'code' => 'TWILIO_SECRET_UNREADABLE', 'label' => 'Re-enter token', 'message' => 'The saved Twilio token cannot be unlocked with the current application key. Open Edit Messaging Setup, enter the current Auth Token again, and save.'];
        }
        return ['configured' => true, 'code' => null, 'label' => 'Protected', 'message' => 'Twilio credentials are ready.'];
    }

    public static function updateRecipientPolicy(
        mysqli $conn,
        int $institutionId,
        array $data,
        string $actorEmail
    ): array {
        $phone = (string)($data['phone_number'] ?? '');
        $channel = (string)($data['channel'] ?? 'sms');
        $status = (string)($data['consent_status'] ?? 'granted');
        $result = MessagingQueueService::setConsent($conn, $institutionId, $phone, $channel, $status, 'manual', $actorEmail);
        if (!empty($result['success']) && !empty($data['suppress_recipient'])) {
            $result = MessagingQueueService::suppressRecipient(
                $conn,
                $institutionId,
                $phone,
                $channel,
                (string)($data['suppression_reason'] ?? 'Manual opt-out'),
                'manual',
                $actorEmail
            );
        }
        if (!empty($result['success'])) {
            $normalized = MessagingQueueService::normalizePhoneForInstitution($conn, $institutionId, $phone);
            logAdminAction($conn, $institutionId, $actorEmail, 'MESSAGE_RECIPIENT_POLICY_UPDATE', "Updated {$channel} recipient policy for {$normalized}");
            $result['message'] = 'Recipient messaging policy saved.';
        }
        return $result;
    }

    public static function clearRecipientSuppression(
        mysqli $conn,
        int $institutionId,
        string $phone,
        string $channel,
        string $actorEmail
    ): array {
        $result = MessagingQueueService::clearSuppression($conn, $institutionId, $phone, $channel, $actorEmail);
        if (!empty($result['success'])) {
            $result['message'] = 'Recipient suppression cleared.';
        }
        return $result;
    }

    /**
     * Confirm that a CLI worker may process messages for this institution.
     */
    public static function isApprovedInstitution(mysqli $conn, int $institution_id): bool {
        if ($institution_id <= 0) {
            return false;
        }

        $stmt = $conn->prepare("SELECT 1 FROM institutions WHERE id = ? AND approval_status = 'approved' LIMIT 1");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('i', $institution_id);
        $stmt->execute();
        $approved = (bool)$stmt->get_result()->fetch_row();
        $stmt->close();

        return $approved;
    }

    public static function acquireWorker(mysqli $conn, string $ownerToken): bool {
        $lock = $conn->query("SELECT GET_LOCK('" . self::WORKER_LOCK . "', 0) AS acquired");
        if (!$lock || (int)($lock->fetch_assoc()['acquired'] ?? 0) !== 1) return false;
        $stmt = $conn->prepare(
            "INSERT INTO sms_worker_heartbeats
                (worker_key, owner_token, status, started_at, heartbeat_at, last_error)
             VALUES (?, ?, 'running', NOW(), NOW(), NULL)
             ON DUPLICATE KEY UPDATE owner_token = VALUES(owner_token), status = 'running',
                 started_at = NOW(), heartbeat_at = NOW(), last_error = NULL"
        );
        if (!$stmt) {
            $conn->query("SELECT RELEASE_LOCK('" . self::WORKER_LOCK . "')");
            return false;
        }
        $key = self::WORKER_KEY;
        $stmt->bind_param('ss', $key, $ownerToken);
        $ok = $stmt->execute();
        $stmt->close();
        if (!$ok) $conn->query("SELECT RELEASE_LOCK('" . self::WORKER_LOCK . "')");
        return $ok;
    }

    public static function heartbeatWorker(mysqli $conn, string $ownerToken, int $processed, ?string $error = null): void {
        $status = $error === null ? 'running' : 'error';
        $safeError = self::safeWorkerError($error);
        $stmt = $conn->prepare(
            "UPDATE sms_worker_heartbeats
             SET status = ?, heartbeat_at = NOW(), last_error = ?, processed_total = processed_total + ?
             WHERE worker_key = ? AND owner_token = ?"
        );
        if (!$stmt) return;
        $key = self::WORKER_KEY;
        $stmt->bind_param('ssiss', $status, $safeError, $processed, $key, $ownerToken);
        $stmt->execute();
        $stmt->close();
    }

    public static function releaseWorker(mysqli $conn, string $ownerToken, ?string $error = null): void {
        $status = $error === null ? 'idle' : 'error';
        $safeError = self::safeWorkerError($error);
        $stmt = $conn->prepare(
            "UPDATE sms_worker_heartbeats
             SET owner_token = NULL, status = ?, heartbeat_at = NOW(),
                 last_finished_at = NOW(), last_error = ?
             WHERE worker_key = ? AND owner_token = ?"
        );
        if ($stmt) {
            $key = self::WORKER_KEY;
            $stmt->bind_param('ssss', $status, $safeError, $key, $ownerToken);
            $stmt->execute();
            $stmt->close();
        }
        $conn->query("SELECT RELEASE_LOCK('" . self::WORKER_LOCK . "')");
    }

    public static function workerHealth(mysqli $conn): array {
        $stmt = $conn->prepare(
            "SELECT status, started_at, heartbeat_at, last_finished_at, last_error, processed_total,
                    TIMESTAMPDIFF(SECOND, heartbeat_at, NOW()) AS heartbeat_age_seconds
             FROM sms_worker_heartbeats WHERE worker_key = ? LIMIT 1"
        );
        if (!$stmt) return ['status' => 'unavailable', 'healthy' => false];
        $key = self::WORKER_KEY;
        $stmt->bind_param('s', $key);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$row) return ['status' => 'never_run', 'healthy' => false];
        $age = (int)($row['heartbeat_age_seconds'] ?? PHP_INT_MAX);
        $row['last_error'] = self::safeWorkerError($row['last_error'] ?? null);
        $row['healthy'] = $age <= 120 && $row['status'] !== 'error';
        return $row;
    }

    public static function queueHealth(mysqli $conn, int $institutionId): array {
        $stmt = $conn->prepare(
            "SELECT
                SUM(CASE WHEN status IN ('pending','retry','processing') THEN 1 ELSE 0 END) AS pending,
                SUM(CASE WHEN status IN ('failed','dead_letter','uncertain') THEN 1 ELSE 0 END) AS failed,
                SUM(status = 'provider_accepted') AS accepted_unconfirmed,
                SUM(status = 'uncertain') AS uncertain_count,
                SUM(status = 'dead_letter') AS dead_letter_count,
                SUM(CASE WHEN status = 'delivered' AND DATE(delivered_at) = CURDATE() THEN 1 ELSE 0 END) AS delivered_today,
                TIMESTAMPDIFF(SECOND,
                    MIN(CASE WHEN status IN ('pending','retry','processing')
                        THEN COALESCE(next_attempt_at, scheduled_at, created_at) END), NOW()
                ) AS oldest_pending_age_seconds,
                COALESCE(MAX(CASE WHEN status='provider_accepted'
                    THEN TIMESTAMPDIFF(SECOND, accepted_at, NOW()) ELSE 0 END), 0) AS oldest_accepted_age_seconds
             FROM sms_queue WHERE institution_id = ?"
        );
        if (!$stmt) return ['pending' => 0, 'failed' => 0, 'delivered_today' => 0, 'backlog_stale' => false];
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();
        $pending = (int)($row['pending'] ?? 0);
        $age = max(0, (int)($row['oldest_pending_age_seconds'] ?? 0));
        $accepted = (int)($row['accepted_unconfirmed'] ?? 0);
        $acceptedAge = max(0, (int)($row['oldest_accepted_age_seconds'] ?? 0));
        $deliveryAttention = ($accepted > 0 && $acceptedAge > 900)
            || (int)($row['uncertain_count'] ?? 0) > 0
            || (int)($row['dead_letter_count'] ?? 0) > 0;
        $worker = self::workerHealth($conn);
        return [
            'pending' => $pending,
            'failed' => (int)($row['failed'] ?? 0),
            'delivered_today' => (int)($row['delivered_today'] ?? 0),
            'oldest_pending_age_seconds' => $age,
            'backlog_stale' => $pending > 0 && $age > 300,
            'accepted_unconfirmed' => $accepted,
            'oldest_accepted_age_seconds' => $acceptedAge,
            'accepted_stale' => $accepted > 0 && $acceptedAge > 900,
            'uncertain_count' => (int)($row['uncertain_count'] ?? 0),
            'dead_letter_count' => (int)($row['dead_letter_count'] ?? 0),
            'delivery_attention' => $deliveryAttention,
            'worker_active' => !empty($worker['healthy']),
            'worker_status' => $worker['status'] ?? 'never_run',
            'worker_heartbeat_age' => $worker['heartbeat_age_seconds'] ?? null,
            'worker_error' => $worker['last_error'] ?? null,
        ];
    }

    public static function dueInstitutionIds(mysqli $conn, int $limit = 500): array {
        $limit = max(1, min(500, $limit));
        $stmt = $conn->prepare(
            "SELECT q.institution_id, MIN(q.id) AS oldest_id
             FROM sms_queue q
             JOIN institutions i ON i.id = q.institution_id AND i.approval_status = 'approved'
             JOIN global_attendance_settings s ON s.institution_id = q.institution_id
             WHERE q.messaging_mode IN ('sms','whatsapp')
               AND (
                    (s.enable_sms = 1 AND s.auto_send_sms = 1 AND q.status IN ('pending','retry'))
                    OR
                    (s.enable_sms = 1 AND s.auto_send_sms = 1 AND i.has_pro_sms_addon = 1
                     AND q.status = 'blocked' AND q.safe_error_code = 'ADDON_ENTITLEMENT_UNAVAILABLE')
                    OR
                     (q.status = 'provider_accepted' AND q.provider_message_id IS NOT NULL
                     AND (q.reconciliation_next_at IS NULL OR q.reconciliation_next_at <= NOW()))
               )
             GROUP BY q.institution_id
             ORDER BY oldest_id ASC
             LIMIT ?"
        );
        if (!$stmt) return [];
        $stmt->bind_param('i', $limit);
        $stmt->execute();
        $result = $stmt->get_result();
        $ids = [];
        while ($row = $result->fetch_assoc()) $ids[] = (int)$row['institution_id'];
        $stmt->close();
        $jobs = $conn->prepare(
            "SELECT j.institution_id, MIN(j.id) AS oldest_id
             FROM announcement_broadcast_jobs j
             JOIN institutions i ON i.id=j.institution_id AND i.approval_status='approved'
             WHERE j.status='pending' OR (j.status='processing' AND j.updated_at < DATE_SUB(NOW(), INTERVAL 10 MINUTE))
             GROUP BY j.institution_id ORDER BY oldest_id LIMIT ?"
        );
        if ($jobs) {
            $jobs->bind_param('i', $limit);
            $jobs->execute();
            $result = $jobs->get_result();
            while ($row = $result->fetch_assoc()) $ids[] = (int)$row['institution_id'];
            $jobs->close();
        }
        $ids = array_values(array_unique($ids));
        if (count($ids) > $limit) $ids = array_slice($ids, 0, $limit);
        return $ids;
    }

    private static function safeWorkerError(?string $error): ?string {
        if ($error === null || trim($error) === '') return null;
        $safe = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $error);
        $safe = preg_replace('/(token|password|secret|authorization)\s*[:=]\s*[^\s,;]+/i', '$1=[redacted]', (string)$safe);
        return mb_substr(trim((string)$safe), 0, 500);
    }

    /**
     * Process pending SMS queue batch and dispatch via configured gateway
     */
    public static function processSmsQueue(mysqli $conn, int $institution_id, array $settings, int $limit = 15, string $source_filter = ''): array {
        if (empty($settings['enable_sms'])) {
            return ['success' => false, 'processed' => 0, 'failed' => 0, 'error' => 'Messaging service is disabled.'];
        }
        if (!self::applyMessagingTimezone($conn, (string)($settings['sms_timezone'] ?? 'Asia/Karachi'))) {
            return ['success' => false, 'processed' => 0, 'failed' => 0, 'error' => 'Messaging timezone configuration is invalid.'];
        }
        $source_filter = trim($source_filter);
        if ($source_filter !== '' && !MessagingQueueService::isAllowedSource($source_filter)) {
            return ['success' => false, 'processed' => 0, 'failed' => 0, 'error' => 'Invalid queue source filter.'];
        }

        $recoverSql =
            "UPDATE sms_queue
             SET status = IF(delivery_started_at IS NULL, 'retry', 'uncertain'),
                 safe_error_code = IF(delivery_started_at IS NULL, 'LEASE_EXPIRED_BEFORE_SEND', 'DELIVERY_OUTCOME_UNCERTAIN'),
                 error_message = IF(delivery_started_at IS NULL, 'Worker lease expired before delivery started.', 'Worker stopped during provider delivery; reconciliation required.'),
                 next_attempt_at = IF(delivery_started_at IS NULL, NOW(), NULL),
                 claim_token = NULL, claimed_at = NULL, lease_expires_at = NULL
             WHERE institution_id = ? AND status = 'processing' AND lease_expires_at < NOW()";
        $recover = $conn->prepare($recoverSql);
        if (!$recover) return ['success' => false, 'processed' => 0, 'failed' => 0, 'error' => 'Unable to prepare expired-lease recovery.'];
        $recover->bind_param('i', $institution_id);
        if (!$recover->execute()) {
            $recover->close();
            return ['success' => false, 'processed' => 0, 'failed' => 0, 'error' => 'Unable to recover expired queue leases.'];
        }
        $recover->close();

        $smsgateDueSql =
            "SELECT 1 FROM sms_queue
             WHERE institution_id = ? AND provider = 'smsgate'
               AND (status IN ('pending','retry','processing')
                    OR (status='blocked' AND safe_error_code='ADDON_ENTITLEMENT_UNAVAILABLE'))";
        if ($source_filter !== '') $smsgateDueSql .= " AND source = ?";
        $smsgateDueSql .= " LIMIT 1";
        $smsgateDue = $conn->prepare($smsgateDueSql);
        $hasSmsGateDue = false;
        if ($smsgateDue) {
            if ($source_filter !== '') $smsgateDue->bind_param('is', $institution_id, $source_filter);
            else $smsgateDue->bind_param('i', $institution_id);
            $smsgateDue->execute();
            $hasSmsGateDue = (bool)$smsgateDue->get_result()->fetch_row();
            $smsgateDue->close();
        }
        if ($hasSmsGateDue) {
            if (!AddonLicenseService::hasValidSmsProEntitlement($conn, $institution_id)) {
                $blocked = self::blockForEntitlement($conn, $institution_id, $source_filter);
                return ['success' => false, 'processed' => 0, 'failed' => $blocked, 'blocked' => $blocked, 'batch_size' => 0, 'error' => 'The Pro SMS add-on license is inactive or outside its outage grace period.'];
            }
            $restoreSql =
                "UPDATE sms_queue SET status='retry', next_attempt_at=NOW(), safe_error_code=NULL, error_message=NULL
                 WHERE institution_id=? AND provider='smsgate'
                   AND status='blocked' AND safe_error_code='ADDON_ENTITLEMENT_UNAVAILABLE'";
            if ($source_filter !== '') $restoreSql .= " AND source=?";
            $restore = $conn->prepare($restoreSql);
            if ($restore) {
                if ($source_filter !== '') $restore->bind_param('is', $institution_id, $source_filter);
                else $restore->bind_param('i', $institution_id);
                $restore->execute();
                $restore->close();
            }
        }
        $configuredBatchSize = max(1, min(100, (int)($settings['sms_batch_size'] ?? 10)));
        $batchDelayMs = max(100, min(30000, (int)($settings['sms_batch_delay'] ?? 1500)));
        $limit = min(max(1, min(100, $limit)), $configuredBatchSize);
        $claimToken = bin2hex(random_bytes(32));
        $claimSql =
            "UPDATE sms_queue
             SET status = 'processing', claim_token = ?, claimed_at = NOW(),
                 lease_expires_at = DATE_ADD(NOW(), INTERVAL 2 MINUTE), attempts = attempts + 1,
                 error_message = NULL, safe_error_code = NULL
             WHERE institution_id = ?
               AND messaging_mode IN ('sms','whatsapp')
               AND status IN ('pending','retry')
               AND (scheduled_at IS NULL OR scheduled_at <= NOW())
               AND (next_attempt_at IS NULL OR next_attempt_at <= NOW())";
        if (MessagingQueueService::isQuietHours($settings)) $claimSql .= " AND priority >= 9";
        if ($source_filter !== '') $claimSql .= " AND source = ?";
        $claimSql .= " ORDER BY priority DESC, id ASC LIMIT ?";
        $claim = $conn->prepare($claimSql);
        if (!$claim) {
            return ['success' => false, 'processed' => 0, 'failed' => 0, 'error' => 'Unable to prepare queue claim.'];
        }
        if ($source_filter !== '') {
            $claim->bind_param('sisi', $claimToken, $institution_id, $source_filter, $limit);
        } else {
            $claim->bind_param('sii', $claimToken, $institution_id, $limit);
        }
        if (!$claim->execute()) {
            $claim->close();
            return ['success' => false, 'processed' => 0, 'failed' => 0, 'error' => 'Unable to claim queue messages.'];
        }
        $claimedCount = $claim->affected_rows;
        $claim->close();

        $stmt = $conn->prepare("SELECT * FROM sms_queue WHERE institution_id = ? AND status = 'processing' AND claim_token = ? ORDER BY id ASC");
        if (!$stmt) {
            return ['success' => false, 'processed' => 0, 'failed' => 0, 'error' => 'Unable to load claimed queue messages.'];
        }
        $stmt->bind_param('is', $institution_id, $claimToken);
        if (!$stmt->execute()) {
            $stmt->close();
            return ['success' => false, 'processed' => 0, 'failed' => 0, 'error' => 'Unable to load claimed queue messages.'];
        }
        $messages = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        if (empty($messages)) {
            return [
                'success'    => true, 
                'processed'  => 0, 
                'failed'     => 0,
                'batch_size' => 0,
                'remaining'  => 0,
                'counts'     => [
                    'sent'    => 0,
                    'pending' => 0,
                    'failed'  => 0
                ]
            ];
        }

        $processed = 0;
        $failed = 0;

        foreach ($messages as $msg) {
            $result = ['status' => 'failed', 'error' => 'Unknown error'];
            $providerSnapshot = MessagingQueueService::decodeProviderSnapshot(
                $msg['provider_config_ciphertext'] ?? null,
                $msg['provider_config_fingerprint'] ?? null
            );
            if ($providerSnapshot === null
                || ($providerSnapshot['channel'] ?? '') !== ($msg['messaging_mode'] ?? 'sms')) {
                $blocked = $conn->prepare(
                    "UPDATE sms_queue SET status='dead_letter', safe_error_code='PROVIDER_SNAPSHOT_INVALID',
                        error_message='The secured provider configuration is missing or invalid.',
                        processed_at=NOW(), failed_at=NOW(), claim_token=NULL, claimed_at=NULL, lease_expires_at=NULL
                     WHERE id=? AND institution_id=? AND status='processing' AND claim_token=?"
                );
                if ($blocked) {
                    $blocked->bind_param('iis', $msg['id'], $institution_id, $claimToken);
                    $blocked->execute();
                    $blocked->close();
                }
                self::recordDeliveryEvent($conn, $institution_id, (int)$msg['id'], 'dead_letter',
                    hash('sha256', 'provider-snapshot|' . ($msg['message_uuid'] ?? $msg['id'])), 'PROVIDER_SNAPSHOT_INVALID');
                $failed++;
                continue;
            }
            $m_service = (string)$providerSnapshot['service'];

            $providerRequestId = (string)($msg['message_uuid'] ?? '');
            if (($m_service === 'smsgate_cloud' || $m_service === 'smsgate_local')
                && !empty($msg['provider_message_id']) && !empty($msg['accepted_at'])) {
                $providerRequestId = substr($providerRequestId . '-retry-' . max(1, (int)($msg['attempts'] ?? 1)), 0, 191);
            }

            $dispatchPolicy = MessagingQueueService::canDispatch(
                $conn,
                $institution_id,
                (string)$msg['phone_number'],
                (string)$msg['messaging_mode'],
                $msg['consent_basis'] ?? null
            );
            if (empty($dispatchPolicy['success'])) {
                $blockedCode = substr((string)($dispatchPolicy['error_code'] ?? 'RECIPIENT_POLICY_BLOCKED'), 0, 64);
                $blocked = $conn->prepare(
                    "UPDATE sms_queue SET status = 'blocked', safe_error_code = ?, error_message = ?,
                        processed_at = NOW(), claim_token = NULL, claimed_at = NULL, lease_expires_at = NULL
                     WHERE id = ? AND institution_id = ? AND status = 'processing' AND claim_token = ?"
                );
                if ($blocked) {
                    $blockedMessage = substr((string)($dispatchPolicy['message'] ?? 'Recipient policy blocked delivery.'), 0, 250);
                    $blocked->bind_param('ssiis', $blockedCode, $blockedMessage, $msg['id'], $institution_id, $claimToken);
                    $blocked->execute();
                    $blocked->close();
                }
                self::recordDeliveryEvent($conn, $institution_id, (int)$msg['id'], 'blocked',
                    hash('sha256', 'blocked|' . ($msg['message_uuid'] ?? $msg['id']) . '|' . $blockedCode), $blockedCode);
                $failed++;
                continue;
            }

            $isSmsGate = $m_service === 'smsgate_cloud' || $m_service === 'smsgate_local';
            $start = $conn->prepare($isSmsGate
                ? "UPDATE sms_queue SET delivery_started_at = NOW(), provider_message_id = ?
                   WHERE id = ? AND institution_id = ? AND status = 'processing' AND claim_token = ?"
                : "UPDATE sms_queue SET delivery_started_at = NOW()
                   WHERE id = ? AND institution_id = ? AND status = 'processing' AND claim_token = ?"
            );
            if (!$start) {
                $failed++;
                continue;
            }
            if ($isSmsGate) $start->bind_param('siis', $providerRequestId, $msg['id'], $institution_id, $claimToken);
            else $start->bind_param('iis', $msg['id'], $institution_id, $claimToken);
            $startOk = $start->execute() && $start->affected_rows === 1;
            $start->close();
            if (!$startOk) {
                $failed++;
                continue;
            }

            // Execute API Call based on configured service
            try {
                if ($m_service === 'smsgate_cloud' || $m_service === 'smsgate_local') {
                    $passwordCiphertext = (string)($providerSnapshot['password_ciphertext'] ?? '');
                    $result = sendSmsGateApp(
                        (string)($providerSnapshot['endpoint'] ?? ''),
                        (string)($providerSnapshot['username'] ?? ''),
                        $passwordCiphertext !== '' ? SecurityHelper::decrypt($passwordCiphertext) : '',
                        $msg['phone_number'],
                        $msg['message'],
                        (string)($providerSnapshot['device_id'] ?? ''),
                        !empty($providerSnapshot['allow_insecure_lan']),
                        $providerRequestId
                    );
                } else {
                    $isWhatsApp = ($msg['messaging_mode'] ?? 'sms') === 'whatsapp';
                    $tokenCiphertext = (string)($providerSnapshot['token_ciphertext'] ?? '');
                    $result = sendTwilioSMS(
                        (string)($providerSnapshot['account_sid'] ?? ''),
                        $tokenCiphertext !== '' ? SecurityHelper::decrypt($tokenCiphertext) : '',
                        (string)($providerSnapshot['sender'] ?? ''),
                        $msg['phone_number'],
                        $msg['message'],
                        $isWhatsApp,
                        (string)($providerSnapshot['content_sid'] ?? $msg['provider_template_id'] ?? '')
                    );
                }
            } catch (Throwable $e) {
                $result = ['status' => 'failed', 'error' => 'The messaging provider could not be called.', 'error_code' => 'PROVIDER_EXCEPTION', 'retryable' => false];
            }

            if (in_array(($result['status'] ?? ''), ['sent', 'provider_accepted'], true)) {
                $processed++;
                $providerId = substr((string)($result['provider_message_id'] ?? ''), 0, 191);
                $provider = (string)$providerSnapshot['provider'];
                $accepted = $conn->prepare(
                    "UPDATE sms_queue
                     SET status = 'provider_accepted', provider = ?, provider_message_id = NULLIF(?, ''),
                         accepted_at = NOW(), processed_at = NOW(), claim_token = NULL,
                         reconciliation_attempts = 0, reconciliation_last_at = NULL,
                         reconciliation_next_at = NOW(), provider_last_status = 'accepted',
                         provider_last_status_at = NOW(),
                         claimed_at = NULL, lease_expires_at = NULL, error_message = NULL, safe_error_code = NULL
                     WHERE id = ? AND institution_id = ? AND status = 'processing' AND claim_token = ?"
                );
                if (!$accepted) {
                    $processed--;
                    $failed++;
                    continue;
                }
                $accepted->bind_param('ssiis', $provider, $providerId, $msg['id'], $institution_id, $claimToken);
                $acceptedOk = $accepted->execute() && $accepted->affected_rows === 1;
                $accepted->close();
                if (!$acceptedOk) {
                    $processed--;
                    $failed++;
                } else {
                    self::recordDeliveryEvent($conn, $institution_id, (int)$msg['id'], 'provider_accepted',
                        hash('sha256', 'accepted|' . ($msg['message_uuid'] ?? $msg['id']) . '|' . ($msg['attempts'] ?? 1)));
                }
            } elseif (($result['status'] ?? '') === 'uncertain') {
                $failed++;
                $uncertain = $conn->prepare(
                    "UPDATE sms_queue
                     SET status='uncertain', error_message=?, safe_error_code='DELIVERY_OUTCOME_UNCERTAIN',
                         processed_at=NOW(), next_attempt_at=NULL, claim_token=NULL, claimed_at=NULL, lease_expires_at=NULL
                     WHERE id=? AND institution_id=? AND status='processing' AND claim_token=?"
                );
                if ($uncertain) {
                    $safeMessage = substr((string)($result['error'] ?? 'Provider delivery outcome is uncertain.'), 0, 250);
                    $uncertain->bind_param('siis', $safeMessage, $msg['id'], $institution_id, $claimToken);
                    $uncertain->execute();
                    $uncertain->close();
                    self::recordDeliveryEvent($conn, $institution_id, (int)$msg['id'], 'uncertain',
                        hash('sha256', 'uncertain|' . ($msg['message_uuid'] ?? $msg['id']) . '|' . ($msg['attempts'] ?? 1)), 'DELIVERY_OUTCOME_UNCERTAIN');
                }
            } else {
                $failed++;
                $errMsg = substr((string)($result['error'] ?? 'Provider request failed'), 0, 250);
                $errCode = substr((string)($result['error_code'] ?? 'PROVIDER_ERROR'), 0, 64);
                $retryable = !empty($result['retryable']);
                $attempts = (int)($msg['attempts'] ?? 1);
                $nextStatus = $retryable && $attempts < 5 ? 'retry' : 'dead_letter';
                $delaySeconds = min(3600, 60 * (2 ** max(0, $attempts - 1))) + random_int(0, 30);
                $failure = $conn->prepare(
                    "UPDATE sms_queue
                     SET status = ?, error_message = ?, safe_error_code = ?,
                         next_attempt_at = IF(? = 'retry', DATE_ADD(NOW(), INTERVAL ? SECOND), NULL),
                         failed_at = IF(? = 'dead_letter', NOW(), NULL), processed_at = NOW(),
                         claim_token = NULL, claimed_at = NULL, lease_expires_at = NULL
                     WHERE id = ? AND institution_id = ? AND status = 'processing' AND claim_token = ?"
                );
                if ($failure) {
                    $failure->bind_param('ssssisiis', $nextStatus, $errMsg, $errCode, $nextStatus, $delaySeconds, $nextStatus, $msg['id'], $institution_id, $claimToken);
                    $failure->execute();
                    $failure->close();
                    self::recordDeliveryEvent($conn, $institution_id, (int)$msg['id'], $nextStatus,
                        hash('sha256', $nextStatus . '|' . ($msg['message_uuid'] ?? $msg['id']) . '|' . ($msg['attempts'] ?? 1)), $errCode);
                }
            }
        }

        // Enforce tenant pacing in the server worker, independent of any browser.
        if ($claimedCount > 0) {
            usleep($batchDelayMs * 1000);
        }

        // Get remaining count
        $remaining = 0;
        if ($stmt_rem = $conn->prepare("SELECT COUNT(*) FROM sms_queue WHERE institution_id = ? AND status IN ('pending','retry')")) {
            $stmt_rem->bind_param("i", $institution_id);
            $stmt_rem->execute();
            $remaining = (int)($stmt_rem->get_result()->fetch_row()[0] ?? 0);
            $stmt_rem->close();
        }

        return [
            'success'    => $failed === 0,
            'processed'  => $processed, 
            'failed'     => $failed, 
            'batch_size' => $claimedCount,
            'remaining'  => $remaining,
            'counts'     => [
                'sent'    => $processed, 
                'pending' => $remaining,
                'failed'  => $failed
            ]
        ];
    }

    private static function blockForEntitlement(mysqli $conn, int $institutionId, string $sourceFilter = ''): int {
        $where = " WHERE institution_id=? AND provider='smsgate' AND status IN ('pending','retry') AND messaging_mode IN ('sms','whatsapp')";
        if ($sourceFilter !== '') $where .= ' AND source=?';
        $find = $conn->prepare("SELECT id, message_uuid FROM sms_queue" . $where);
        if (!$find) return 0;
        if ($sourceFilter !== '') $find->bind_param('is', $institutionId, $sourceFilter);
        else $find->bind_param('i', $institutionId);
        $find->execute();
        $rows = $find->get_result()->fetch_all(MYSQLI_ASSOC);
        $find->close();
        if (!$rows) return 0;

        $update = $conn->prepare(
            "UPDATE sms_queue SET status='blocked', processed_at=NOW(), safe_error_code='ADDON_ENTITLEMENT_UNAVAILABLE',
                error_message='Gateway entitlement is inactive or unavailable outside the grace period.'
             " . $where
        );
        if (!$update) return 0;
        if ($sourceFilter !== '') $update->bind_param('is', $institutionId, $sourceFilter);
        else $update->bind_param('i', $institutionId);
        $update->execute();
        $blocked = $update->affected_rows;
        $update->close();
        foreach ($rows as $row) {
            self::recordDeliveryEvent($conn, $institutionId, (int)$row['id'], 'blocked',
                hash('sha256', 'entitlement|' . ($row['message_uuid'] ?: $row['id'])), 'ADDON_ENTITLEMENT_UNAVAILABLE');
        }
        return $blocked;
    }

    public static function reconcileProviderStatuses(mysqli $conn, int $institution_id, array $settings, int $limit = 10): array {
        if (!self::applyMessagingTimezone($conn, (string)($settings['sms_timezone'] ?? 'Asia/Karachi'))) {
            return ['checked' => 0, 'updated' => 0, 'errors' => 1];
        }
        $limit = max(1, min(25, $limit));
        $stmt = $conn->prepare(
            "SELECT id, provider, provider_message_id, messaging_mode, accepted_at,
                    TIMESTAMPDIFF(HOUR, accepted_at, NOW()) AS accepted_age_hours,
                    reconciliation_attempts, provider_config_ciphertext, provider_config_fingerprint
             FROM sms_queue
             WHERE institution_id = ? AND status = 'provider_accepted'
               AND provider_message_id IS NOT NULL AND provider_message_id <> ''
               AND (reconciliation_next_at IS NULL OR reconciliation_next_at <= NOW())
             ORDER BY accepted_at ASC, id ASC LIMIT ?"
        );
        if (!$stmt) return ['checked' => 0, 'updated' => 0, 'errors' => 1];
        $stmt->bind_param('ii', $institution_id, $limit);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $checked = 0;
        $updated = 0;
        $errors = 0;
        foreach ($rows as $row) {
            $checked++;
            $provider = (string)$row['provider'];
            $providerId = (string)$row['provider_message_id'];
            $reconciliationAttempts = (int)($row['reconciliation_attempts'] ?? 0);
            if ($reconciliationAttempts >= self::RECONCILIATION_MAX_ATTEMPTS
                || (int)($row['accepted_age_hours'] ?? 0) >= self::RECONCILIATION_MAX_AGE_HOURS) {
                $uncertain = $conn->prepare(
                    "UPDATE sms_queue SET status='uncertain', processed_at=NOW(), reconciliation_last_at=NOW(),
                        reconciliation_next_at=NULL, safe_error_code='DELIVERY_CONFIRMATION_TIMEOUT',
                        error_message='The provider did not confirm final delivery within the reconciliation window.'
                     WHERE id=? AND institution_id=? AND status='provider_accepted'"
                );
                if ($uncertain) {
                    $uncertain->bind_param('ii', $row['id'], $institution_id);
                    $changed = $uncertain->execute() && $uncertain->affected_rows === 1;
                    $uncertain->close();
                    if ($changed) {
                        $updated++;
                        self::recordDeliveryEvent($conn, $institution_id, (int)$row['id'], 'uncertain',
                            hash('sha256', 'reconcile-timeout|' . $provider . '|' . $providerId), 'DELIVERY_CONFIRMATION_TIMEOUT');
                    }
                }
                continue;
            }
            $providerSnapshot = MessagingQueueService::decodeProviderSnapshot(
                $row['provider_config_ciphertext'] ?? null,
                $row['provider_config_fingerprint'] ?? null
            );
            if ($providerSnapshot === null || ($providerSnapshot['provider'] ?? '') !== $provider) {
                $errors++;
                $touch = $conn->prepare("UPDATE sms_queue SET processed_at=NOW(), safe_error_code='PROVIDER_SNAPSHOT_INVALID' WHERE id=? AND institution_id=? AND status='provider_accepted'");
                if ($touch) {
                    $touch->bind_param('ii', $row['id'], $institution_id);
                    $touch->execute();
                    $touch->close();
                }
                continue;
            }
            if ($provider === 'twilio') {
                $tokenCiphertext = (string)($providerSnapshot['token_ciphertext'] ?? '');
                $result = queryTwilioMessageStatus(
                    (string)($providerSnapshot['account_sid'] ?? ''),
                    $tokenCiphertext !== '' ? SecurityHelper::decrypt($tokenCiphertext) : '',
                    $providerId
                );
            } elseif ($provider === 'smsgate') {
                $passwordCiphertext = (string)($providerSnapshot['password_ciphertext'] ?? '');
                $result = querySmsGateMessageStatus(
                    (string)($providerSnapshot['endpoint'] ?? ''),
                    (string)($providerSnapshot['username'] ?? ''),
                    $passwordCiphertext !== '' ? SecurityHelper::decrypt($passwordCiphertext) : '',
                    $providerId,
                    !empty($providerSnapshot['allow_insecure_lan'])
                );
            } else {
                $result = ['success' => false, 'error_code' => 'PROVIDER_UNKNOWN'];
            }

            if (empty($result['success'])) {
                $errors++;
                $delaySeconds = min(3600, 60 * (2 ** min(6, $reconciliationAttempts)));
                $touch = $conn->prepare("UPDATE sms_queue SET processed_at=NOW(), reconciliation_attempts=reconciliation_attempts+1,
                    reconciliation_last_at=NOW(), reconciliation_next_at=DATE_ADD(NOW(), INTERVAL ? SECOND), safe_error_code=?
                    WHERE id=? AND institution_id=? AND status='provider_accepted'");
                if ($touch) {
                    $code = substr((string)($result['error_code'] ?? 'RECONCILE_FAILED'), 0, 64);
                    $touch->bind_param('isii', $delaySeconds, $code, $row['id'], $institution_id);
                    $touch->execute();
                    $touch->close();
                    self::recordDeliveryEvent($conn, $institution_id, (int)$row['id'], 'reconcile_failed',
                        hash('sha256', 'reconcile-failed|' . $provider . '|' . $providerId . '|' . ($reconciliationAttempts + 1)), $code);
                }
                continue;
            }

            $status = (string)$result['status'];
            $providerState = substr((string)($result['provider_state'] ?? $status), 0, 64);
            if ($status === 'provider_accepted') {
                $delaySeconds = min(3600, 60 * (2 ** min(6, $reconciliationAttempts)));
                $touch = $conn->prepare("UPDATE sms_queue SET processed_at=NOW(), reconciliation_attempts=reconciliation_attempts+1,
                    reconciliation_last_at=NOW(), reconciliation_next_at=DATE_ADD(NOW(), INTERVAL ? SECOND),
                    provider_last_status=?, provider_last_status_at=NOW(), safe_error_code=NULL
                    WHERE id=? AND institution_id=? AND status='provider_accepted'");
                if ($touch) {
                    $touch->bind_param('isii', $delaySeconds, $providerState, $row['id'], $institution_id);
                    $touch->execute();
                    $touch->close();
                }
                continue;
            }
            if (!in_array($status, ['delivered', 'failed', 'canceled'], true)) continue;
            $code = substr((string)($result['safe_code'] ?? ''), 0, 64);
            $update = $conn->prepare(
                "UPDATE sms_queue SET status = ?, processed_at = NOW(), safe_error_code = NULLIF(?, ''),
                    reconciliation_attempts=reconciliation_attempts+1, reconciliation_last_at=NOW(),
                    reconciliation_next_at=NULL, provider_last_status=?, provider_last_status_at=NOW(),
                    delivered_at = IF(? = 'delivered', NOW(), delivered_at),
                    failed_at = IF(? = 'failed', NOW(), failed_at),
                    canceled_at = IF(? = 'canceled', NOW(), canceled_at)
                 WHERE id = ? AND institution_id = ? AND status = 'provider_accepted'"
            );
            if (!$update) { $errors++; continue; }
            $update->bind_param('ssssssii', $status, $code, $providerState, $status, $status, $status, $row['id'], $institution_id);
            $ok = $update->execute() && $update->affected_rows === 1;
            $update->close();
            if (!$ok) continue;
            $updated++;
            self::recordDeliveryEvent($conn, $institution_id, (int)$row['id'], $status,
                hash('sha256', $provider . '|' . $providerId . '|' . strtolower((string)($result['provider_state'] ?? $status))), $code,
                $result['safe_detail'] ?? null);
        }
        return ['checked' => $checked, 'updated' => $updated, 'errors' => $errors];
    }

    private static function applyMessagingTimezone(mysqli $conn, string $timezoneName): bool {
        try {
            $timezone = new DateTimeZone($timezoneName);
        } catch (Throwable $e) {
            return false;
        }
        $now = new DateTimeImmutable('now', $timezone);
        $offsetSeconds = $timezone->getOffset($now);
        $hours = intdiv($offsetSeconds, 3600);
        $minutes = abs(intdiv($offsetSeconds % 3600, 60));
        $offset = sprintf('%+03d:%02d', $hours, $minutes);
        $stmt = $conn->prepare('SET time_zone = ?');
        if (!$stmt) return false;
        $stmt->bind_param('s', $offset);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    private static function recordDeliveryEvent(mysqli $conn, int $institutionId, int $queueId, string $eventType, string $eventId, ?string $safeCode = null, ?string $safeDetail = null): void {
        $stmt = $conn->prepare(
            "INSERT IGNORE INTO sms_delivery_events
             (institution_id, sms_queue_id, event_type, provider_event_id, safe_code, safe_detail, occurred_at)
             VALUES (?, ?, ?, ?, NULLIF(?, ''), NULLIF(?, ''), NOW())"
        );
        if (!$stmt) return;
        $safeCode = substr((string)$safeCode, 0, 64);
        $safeDetail = mb_substr(trim((string)$safeDetail), 0, 255);
        $stmt->bind_param('iissss', $institutionId, $queueId, $eventType, $eventId, $safeCode, $safeDetail);
        $stmt->execute();
        $stmt->close();
    }

    /**
     * Aggregate SMS queue statistics
     */
    public static function getQueueStats(mysqli $conn, int $institution_id): array {
        $stmt = $conn->prepare("SELECT 
            SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as sent,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
            SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed
            FROM sms_queue WHERE institution_id = ?");
        if (!$stmt) {
            return [
                'success' => false,
                'counts'  => ['sent' => 0, 'pending' => 0, 'failed' => 0]
            ];
        }
        $stmt->bind_param("i", $institution_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        
        return [
            'success' => true,
            'counts'  => [
                'sent'    => (int)($row['sent'] ?? 0),
                'pending' => (int)($row['pending'] ?? 0),
                'failed'  => (int)($row['failed'] ?? 0)
            ]
        ];
    }

    /**
     * Re-queue failed SMS messages for retry (tenant-scoped)
     */
    public static function retryFailedMessages(mysqli $conn, int $institution_id, ?int $queueId = null): array {
        if ($queueId !== null && $queueId > 0) {
            $stmt = $conn->prepare("UPDATE sms_queue SET status = 'retry', error_message = NULL, safe_error_code = NULL, next_attempt_at = NOW(), failed_at = NULL WHERE id = ? AND institution_id = ? AND status IN ('failed','dead_letter')");
            if (!$stmt) return ['success' => false, 'message' => 'Failed to prepare retry statement'];
            $stmt->bind_param("ii", $queueId, $institution_id);
        } else {
            $stmt = $conn->prepare("UPDATE sms_queue SET status = 'retry', error_message = NULL, safe_error_code = NULL, next_attempt_at = NOW(), failed_at = NULL WHERE institution_id = ? AND status IN ('failed','dead_letter')");
            if (!$stmt) return ['success' => false, 'message' => 'Failed to prepare retry statement'];
            $stmt->bind_param("i", $institution_id);
        }
        $stmt->execute();
        $retried = $stmt->affected_rows;
        $stmt->close();
        return [
            'success' => true,
            'retried' => $retried,
            'message' => $retried > 0 ? "Queued $retried failed message(s) for retry." : "No failed messages eligible for retry."
        ];
    }

    /**
     * Cancel pending SMS messages (tenant-scoped)
     */
    public static function cancelPendingMessages(mysqli $conn, int $institution_id, ?int $queueId = null): array {
        $rows = [];
        $eligible = "(status IN ('pending','retry') OR (status='blocked' AND safe_error_code='ADDON_ENTITLEMENT_UNAVAILABLE'))";
        if ($queueId !== null && $queueId > 0) {
            $find = $conn->prepare("SELECT id,messaging_mode,segment_count,(DATE(created_at)=CURDATE()) AS reserved_today FROM sms_queue WHERE id = ? AND institution_id = ? AND {$eligible}");
            if ($find) {
                $find->bind_param('ii', $queueId, $institution_id);
                $find->execute();
                $rows = $find->get_result()->fetch_all(MYSQLI_ASSOC);
                $find->close();
            }
            $stmt = $conn->prepare("UPDATE sms_queue SET status = 'canceled', canceled_at = NOW(), safe_error_code = 'CANCELED_BY_ADMIN', error_message = NULL WHERE id = ? AND institution_id = ? AND {$eligible}");
            if (!$stmt) return ['success' => false, 'message' => 'Failed to prepare cancel statement'];
            $stmt->bind_param("ii", $queueId, $institution_id);
        } else {
            $find = $conn->prepare("SELECT id,messaging_mode,segment_count,(DATE(created_at)=CURDATE()) AS reserved_today FROM sms_queue WHERE institution_id = ? AND {$eligible}");
            if ($find) {
                $find->bind_param('i', $institution_id);
                $find->execute();
                $rows = $find->get_result()->fetch_all(MYSQLI_ASSOC);
                $find->close();
            }
            $stmt = $conn->prepare("UPDATE sms_queue SET status = 'canceled', canceled_at = NOW(), safe_error_code = 'CANCELED_BY_ADMIN', error_message = NULL WHERE institution_id = ? AND {$eligible}");
            if (!$stmt) return ['success' => false, 'message' => 'Failed to prepare cancel statement'];
            $stmt->bind_param("i", $institution_id);
        }
        $stmt->execute();
        $canceled = $stmt->affected_rows;
        $stmt->close();
        if ($canceled === count($rows)) self::releaseCanceledReservations($conn, $institution_id, $rows);
        foreach ($rows as $row) {
            $id = (int)$row['id'];
            self::recordDeliveryEvent($conn, $institution_id, $id, 'canceled', 'admin-cancel-' . $id, 'CANCELED_BY_ADMIN');
        }
        return [
            'success' => true,
            'canceled' => $canceled,
            'message' => $canceled > 0 ? "Canceled $canceled pending message(s)." : "No pending messages to cancel."
        ];
    }

    public static function cancelPendingBusinessMessages(
        mysqli $conn,
        int $institutionId,
        string $businessType,
        array $businessIds,
        string $safeReason = 'BUSINESS_EVENT_REMOVED'
    ): array {
        $businessIds = array_values(array_unique(array_filter(array_map('strval', $businessIds))));
        if ($institutionId <= 0 || $businessType === '' || !$businessIds) {
            return ['success' => false, 'canceled' => 0];
        }
        $placeholders = implode(',', array_fill(0, count($businessIds), '?'));
        $types = 'is' . str_repeat('s', count($businessIds));
        $params = array_merge([$institutionId, $businessType], $businessIds);
        $find = $conn->prepare(
            "SELECT id,messaging_mode,segment_count,(DATE(created_at)=CURDATE()) AS reserved_today FROM sms_queue
             WHERE institution_id=? AND business_type=? AND business_id IN ({$placeholders})
               AND (status IN ('pending','retry')
                    OR (status='blocked' AND safe_error_code='ADDON_ENTITLEMENT_UNAVAILABLE')
                    OR (status='processing' AND delivery_started_at IS NULL))"
        );
        if (!$find) return ['success' => false, 'canceled' => 0];
        $find->bind_param($types, ...$params);
        if (!$find->execute()) {
            $find->close();
            return ['success' => false, 'canceled' => 0];
        }
        $rows = $find->get_result()->fetch_all(MYSQLI_ASSOC);
        $find->close();
        if (!$rows) return ['success' => true, 'canceled' => 0];

        $ids = array_map('intval', array_column($rows, 'id'));
        $idList = implode(',', $ids);
        $safeReason = preg_match('/^[A-Z0-9_]{1,64}$/', $safeReason) ? $safeReason : 'BUSINESS_EVENT_REMOVED';
        $update = $conn->prepare(
            "UPDATE sms_queue SET status='canceled', canceled_at=NOW(), safe_error_code=?, error_message=NULL
             WHERE institution_id=? AND id IN ({$idList})
               AND (status IN ('pending','retry')
                    OR (status='blocked' AND safe_error_code='ADDON_ENTITLEMENT_UNAVAILABLE')
                    OR (status='processing' AND delivery_started_at IS NULL))"
        );
        if (!$update) return ['success' => false, 'canceled' => 0];
        $update->bind_param('si', $safeReason, $institutionId);
        $ok = $update->execute();
        $count = $update->affected_rows;
        $update->close();
        if (!$ok || $count !== count($ids)) return ['success' => false, 'canceled' => 0];
        self::releaseCanceledReservations($conn, $institutionId, $rows);
        foreach ($ids as $id) {
            self::recordDeliveryEvent($conn, $institutionId, $id, 'canceled', 'business-cancel-' . $id, $safeReason);
        }
        return ['success' => true, 'canceled' => $count];
    }

    private static function releaseCanceledReservations(mysqli $conn, int $institutionId, array $rows): void {
        foreach ($rows as $row) {
            if (empty($row['reserved_today'])) continue;
            MessagingQueueService::releaseDailyQuota($conn, $institutionId, (string)($row['messaging_mode'] ?? ''), max(1, (int)($row['segment_count'] ?? 1)));
        }
    }

    public static function applyRetention(mysqli $conn, int $institution_id, int $retentionDays = 365): int {
        $retentionDays = max(0, min(3650, $retentionDays));
        $cutoff = (new DateTimeImmutable())->modify("-$retentionDays days")->format('Y-m-d H:i:s');
        $stmt = $conn->prepare(
            "UPDATE sms_queue
             SET phone_number='[redacted]', message='[redacted]', error_message=NULL,
                 content_redacted_at=COALESCE(content_redacted_at, NOW())
             WHERE institution_id=? AND content_redacted_at IS NULL AND created_at <= ?
               AND status IN ('delivered','sent','failed','dead_letter','blocked','canceled')"
        );
        if (!$stmt) return 0;
        $stmt->bind_param('is', $institution_id, $cutoff);
        $stmt->execute();
        $redacted = $stmt->affected_rows;
        $stmt->close();
        return $redacted;
    }

    /**
     * Dispatch custom SMS, WhatsApp, or Email message
     */
    public static function sendCustomMessage(mysqli $conn, int $institution_id, array $post): array {
        $phone = trim($post['phone'] ?? '');
        $message = trim($post['message'] ?? '');
        $student_id = !empty($post['student_id']) ? intval($post['student_id']) : null;
        $messaging_mode = trim($post['mode'] ?? 'sms');

        if (!in_array($messaging_mode, ['sms', 'whatsapp', 'email'], true)) {
            return ['status' => 'error', 'message' => 'Unsupported messaging mode'];
        }

        if (empty($message)) {
            return ['status' => 'error', 'message' => 'Message content is required'];
        }
        if (mb_strlen($message) > 1600) {
            return ['status' => 'error', 'message' => 'Message is too long. Maximum length is 1600 characters.'];
        }

        $requestKey = trim((string)($post['idempotency_key'] ?? ''));
        if (!preg_match('/^[A-Za-z0-9_-]{16,128}$/', $requestKey)) {
            return ['status' => 'error', 'message' => 'This compose request expired. Reopen the message composer and try again.'];
        }

        $phone = preg_replace('/[^+\d]/', '', $phone);

        $tags = [
            '[Time]' => date('h:i A'),
            '[Date]' => date('d M, Y')
        ];

        if ($student_id) {
            $stmt = $conn->prepare("SELECT name, roll_no, class_name, section FROM students WHERE id = ? AND institution_id = ?");
            if ($stmt) {
                $stmt->bind_param("ii", $student_id, $institution_id);
                $stmt->execute();
                $student = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($student) {
                    $tags['[Student Name]'] = $student['name'];
                    $tags['[Student Class/Year]'] = trim($student['class_name'] . ' ' . ($student['section'] ?? ''));
                    $tags['[Roll No]'] = $student['roll_no'];
                } else {
                    return ['status' => 'error', 'message' => 'Selected student does not belong to this institution'];
                }
            }
        }

        foreach ($tags as $tag => $value) {
            $message = str_replace($tag, $value, $message);
        }

        require_once(__DIR__ . '/email_service.php');

        if ($messaging_mode === 'email') {
            $email = trim($post['email'] ?? '');
            $subject = trim($post['subject'] ?? 'New Notification from ScholarAIMS');

            if (empty($email)) {
                return ['status' => 'error', 'message' => 'Email address is required'];
            }

            $title = "Institution Notification";
            if ($institution_id) {
                $inst_stmt = $conn->prepare("SELECT institution_name FROM institutions WHERE id = ?");
                if ($inst_stmt) {
                    $inst_stmt->bind_param("i", $institution_id);
                    $inst_stmt->execute();
                    $inst_stmt->bind_result($title);
                    $inst_stmt->fetch();
                    $inst_stmt->close();
                }
            }

            $delivery = EmailService::sendCustomEmailResult(
                $email,
                $subject,
                $message,
                $title,
                $institution_id,
                ['idempotency_key' => 'custom:' . $requestKey]
            );
            $success = !empty($delivery['accepted']);
            $deliveryStatus = (string)($delivery['status'] ?? 'failed');
        } else {
            if (empty($phone)) {
                return ['status' => 'error', 'message' => 'Recipient phone number is required'];
            }
            $digits = preg_replace('/\D/', '', $phone);
            if (!preg_match('/^\+?\d{7,15}$/', $phone) || strlen($digits) < 7 || strlen($digits) > 15) {
                return ['status' => 'error', 'message' => 'Enter a valid phone number with 7 to 15 digits'];
            }
            $queued = MessagingQueueService::enqueue(
                $conn,
                $institution_id,
                $student_id,
                $phone,
                $message,
                $messaging_mode,
                'custom',
                ['idempotency_key' => 'custom:' . $requestKey]
            );
            $success = !empty($queued['success']);
            if (!$success) {
                return ['status' => 'error', 'message' => $queued['message'] ?? 'Failed to queue message.'];
            }
        }

        if ($success) {
            $clean_recipient = ($messaging_mode === 'email') 
                ? filter_var($email ?? '', FILTER_SANITIZE_EMAIL) 
                : preg_replace('/[^\d+]/', '', $phone);
            $deliveryStatus = $messaging_mode === 'email'
                ? (string)($delivery['status'] ?? 'failed')
                : (!empty($queued['duplicate']) ? 'duplicate' : 'queued');
            $statusMessages = [
                'queued' => 'Message queued for delivery.',
                'duplicate' => 'This message request was already queued.',
                'provider_accepted' => 'Message accepted by the provider; final delivery is not yet confirmed.',
                'delivered' => 'Message delivered.',
            ];
            return [
                'status' => 'success', 
                'message' => $statusMessages[$deliveryStatus] ?? 'Message accepted for delivery.',
                'recipient' => $clean_recipient,
                'delivery_status' => $deliveryStatus,
                'message_id' => $messaging_mode === 'email'
                    ? ($delivery['message_id'] ?? null)
                    : ($queued['message_uuid'] ?? null),
            ];
        }

        return [
            'status' => 'error', 
            'message' => $messaging_mode === 'email'
                ? match ((string)($delivery['status'] ?? 'failed')) {
                    'skipped' => 'Email delivery is disabled in System Email settings.',
                    'simulated' => 'System Email Mode is set to Log Only; no email was sent.',
                    'suppressed' => 'This recipient is suppressed from email delivery.',
                    'uncertain' => 'Email provider response is uncertain. Check Email Center before retrying.',
                    default => 'Email delivery failed. Check Email Center for details.',
                }
                : 'Failed to queue message. System error.'
        ];
    }
}
