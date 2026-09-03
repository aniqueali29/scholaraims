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

class SmsService {

    /**
     * Pre-fetch SMS Monitoring settings, queue counts, and paginated queue items.
     */
    public static function getSmsDebugData(mysqli $conn, int $institution_id, array $institution, int $page = 1, int $per_page = 100): array {
        // Fetch Settings
        $stmt = $conn->prepare("SELECT 
            messaging_service, messaging_mode, 
            smsgate_password, smsgate_cloud_url, smsgate_local_ip, smsgate_local_port, smsgate_username, smsgate_device_id,
            twilio_sid, twilio_token, twilio_phone, twilio_whatsapp_sid, twilio_whatsapp_token, twilio_whatsapp_phone,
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
        $counts = ['pending' => 0, 'sent' => 0, 'failed' => 0];
        $cnt_stmt = $conn->prepare("SELECT status, COUNT(*) as c FROM sms_queue WHERE institution_id=? GROUP BY status");
        $cnt_stmt->bind_param("i", $institution_id);
        $cnt_stmt->execute();
        $cnt_res = $cnt_stmt->get_result();
        while ($cr = $cnt_res->fetch_assoc()) {
            if (isset($counts[$cr['status']])) {
                $counts[$cr['status']] = (int)$cr['c'];
            }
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
        $q_stmt = $conn->prepare("SELECT q.id, q.source, q.phone_number, q.message, q.messaging_mode, q.status, q.error_message, q.created_at, q.processed_at, s.name as student_name, s.email as student_email 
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
                $stmt = $conn->prepare("DELETE FROM sms_queue WHERE (status='sent' OR status='failed') AND institution_id=?");
                $stmt->bind_param("i", $institution_id);
                $stmt->execute();
                $stmt->close();
                logAdminAction($conn, $institution_id, $user_email, "SMS_CLEAR_HISTORY", "Cleared sent/failed SMS history");
                return ['success' => true, 'message' => 'History cleared.'];

            case 'remove_all_pending':
                $stmt = $conn->prepare("DELETE FROM sms_queue WHERE status='pending' AND institution_id=?");
                $stmt->bind_param("i", $institution_id);
                $stmt->execute();
                $stmt->close();
                logAdminAction($conn, $institution_id, $user_email, "SMS_CLEAR_PENDING", "Removed all pending queue items");
                return ['success' => true, 'message' => 'Pending queue cleared.'];

            case 'remove_selected':
                $ids = $params['ids'] ?? [];
                if (!empty($ids) && is_array($ids)) {
                    if (count($ids) > 500) {
                        return ['success' => false, 'message' => 'Security Error: Max 500 IDs permitted per operation.'];
                    }
                    $placeholders = implode(',', array_fill(0, count($ids), '?'));
                    $types = str_repeat('i', count($ids)) . 'i';
                    $bind_params = array_values(array_map('intval', (array)$ids));
                    $bind_params[] = $institution_id;
                    $stmt = $conn->prepare("DELETE FROM sms_queue WHERE id IN ($placeholders) AND institution_id=?");
                    $stmt->bind_param($types, ...$bind_params);
                    $stmt->execute();
                    $stmt->close();
                    return ['success' => true, 'message' => count($ids) . ' message(s) removed.'];
                }
                return ['success' => false, 'message' => 'No items selected.'];

            default:
                return ['success' => false, 'message' => 'Unknown action.'];
        }
    }

    /**
     * Run a live API test against the configured gateway.
     */
    public static function runLiveTest(mysqli $conn, int $institution_id, array $settings, string $test_phone, array $institution): array {
        $test_phone = trim($test_phone);

        // Fetch sample message or use simulated test
        $stmt = $conn->prepare("SELECT id, phone_number, message, messaging_mode, status FROM sms_queue WHERE institution_id=? AND (status='pending' OR status='failed') ORDER BY id DESC LIMIT 1");
        $stmt->bind_param("i", $institution_id);
        $stmt->execute();
        $test = $stmt->get_result();
        $test_msg = $test->fetch_assoc();
        $stmt->close();

        // If no test phone provided, fallback to the latest message's phone or student phone
        if (empty($test_phone)) {
            if ($test_msg && !empty($test_msg['phone_number'])) {
                $test_phone = $test_msg['phone_number'];
            } else {
                // Try to find any phone in queue or institution
                $fallback_stmt = $conn->prepare("SELECT phone_number FROM sms_queue WHERE institution_id=? AND phone_number IS NOT NULL AND phone_number != '' ORDER BY id DESC LIMIT 1");
                $fallback_stmt->bind_param("i", $institution_id);
                $fallback_stmt->execute();
                $fb_row = $fallback_stmt->get_result()->fetch_assoc();
                $fallback_stmt->close();

                if ($fb_row && !empty($fb_row['phone_number'])) {
                    $test_phone = $fb_row['phone_number'];
                } else {
                    return ['success' => false, 'error' => 'Please enter a test phone number (e.g. 03xxxxxxxxx or +923xxxxxxxxx).'];
                }
            }
        }

        $clean_digits = preg_replace('/\D/', '', $test_phone);
        if (strlen($clean_digits) < 7 || strlen($clean_digits) > 15) {
            return ['success' => false, 'error' => 'Invalid phone number. Please enter a valid 7 to 15 digit phone number.'];
        }

        $test_phone = preg_replace('/[\s\-]/', '', $test_phone);

        if (!$test_msg) {
            $test_msg = [
                'id'             => null,
                'phone_number'   => $test_phone,
                'message'        => 'Simulated Test: High-Performance SMS Gateway Verification — ScholarAims. ' . date('h:i A'),
                'messaging_mode' => 'sms',
                'status'         => 'test'
            ];
        }

        $m_service = $settings['messaging_service'] ?? 'twilio';
        $api_result = null;

        if ($m_service === 'smsgate_cloud' || $m_service === 'smsgate_local') {
            $smsgate_password_raw = !empty($settings['smsgate_password']) ? SecurityHelper::decrypt($settings['smsgate_password']) : '';
            $url = ($m_service === 'smsgate_cloud') ? 
                ($settings['smsgate_cloud_url'] ?? 'api.sms-gate.app:443') : 
                (($settings['smsgate_local_ip'] ?? '') . ':' . ($settings['smsgate_local_port'] ?? '8080'));
            
            $api_result = sendSmsGateApp(
                $url,
                $settings['smsgate_username'] ?? '',
                $smsgate_password_raw,
                $test_phone,
                $test_msg['message'],
                $settings['smsgate_device_id'] ?? ''
            );
        } else {
            $isWhatsApp = ($test_msg['messaging_mode'] ?? ($settings['messaging_mode'] ?? 'sms')) === 'whatsapp';
            if ($isWhatsApp) {
                $sid = !empty($settings['twilio_whatsapp_sid']) ? $settings['twilio_whatsapp_sid'] : ($settings['twilio_sid'] ?? '');
                $token_enc = !empty($settings['twilio_whatsapp_token']) ? $settings['twilio_whatsapp_token'] : ($settings['twilio_token'] ?? '');
                $phone = !empty($settings['twilio_whatsapp_phone']) ? $settings['twilio_whatsapp_phone'] : ($settings['twilio_phone'] ?? '');
            } else {
                $sid = $settings['twilio_sid'] ?? '';
                $token_enc = $settings['twilio_token'] ?? '';
                $phone = $settings['twilio_phone'] ?? '';
            }
            $decrypted_token = !empty($token_enc) ? SecurityHelper::decrypt($token_enc) : '';
            $api_result = sendTwilioSMS(
                $sid, 
                $decrypted_token, 
                $phone, 
                $test_phone, 
                $test_msg['message'],
                $isWhatsApp
            );
        }

        $res_status = ($api_result['status'] ?? 'failed') === 'sent' ? 'sent' : 'failed';
        $res_error  = $api_result['error'] ?? null;

        // DB Updates for non-virtual messages
        if ($test_msg && !empty($test_msg['id'])) {
            if ($res_status === 'sent') {
                $u_stmt = $conn->prepare("UPDATE sms_queue SET status='sent', error_message=NULL, processed_at=NOW() WHERE id=? AND institution_id=?");
                $u_stmt->bind_param("ii", $test_msg['id'], $institution_id);
                $u_stmt->execute();
                $u_stmt->close();
            } else {
                $err = $res_error ?: 'API Failure during live test';
                $u_stmt = $conn->prepare("UPDATE sms_queue SET status='failed', error_message=? WHERE id=? AND institution_id=?");
                $u_stmt->bind_param("sii", $err, $test_msg['id'], $institution_id);
                $u_stmt->execute();
                $u_stmt->close();
            }
        }

        return [
            'success'    => true,
            'status'     => $res_status,
            'error'      => $res_error,
            'api_result' => $api_result,
            'test_msg'   => $test_msg,
            'test_phone' => $test_phone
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
        int $per_page = 50
    ): array {
        $person_name = "Unknown Recipient";
        $person_meta = "";
        $person_icon = "ti ti-message";
        $person_email = null;
        $person_avatar = null;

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
                    $phone = preg_replace('/[^\d+]/', '', $student['parent_phone']);
                }
                if (!empty($student['email'])) $person_email = $student['email'];
                $imgFile = basename($student['student_image'] ?? '');
                if (!empty($imgFile) && !in_array($imgFile, ['placeholder.png', 'student_default.png'])) {
                    if (AttachmentService::resolveFilePath($imgFile)) {
                        $person_avatar = 'api/view_attachment.php?file=' . urlencode($imgFile);
                    }
                }
            }
        } elseif ($phone) {
            $stmt = $conn->prepare("SELECT name, role, username, email FROM users WHERE phone = ? AND institution_id = ? LIMIT 1");
            $stmt->bind_param("si", $phone, $institution_id);
            $stmt->execute();
            $staff = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($staff) {
                $person_name = $staff['name'];
                $person_meta = ucfirst($staff['role']) . " | @" . $staff['username'];
                $person_icon = "ti ti-user-star";
                if (!empty($staff['email'])) $person_email = $staff['email'];
            } else {
                $stmt = $conn->prepare("SELECT name, roll_no, class_name, email FROM students WHERE parent_phone = ? AND institution_id = ? LIMIT 1");
                $stmt->bind_param("si", $phone, $institution_id);
                $stmt->execute();
                $student = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($student) {
                    $person_name = $student['name'] . " (Parent)";
                    $person_meta = "Student: " . $student['name'] . " | Roll: " . ($student['roll_no'] ?? '');
                    $person_icon = "ti ti-users";
                }
            }
        }

        // Fetch logs
        $where_clauses = ["institution_id = ?"];
        $params = [$institution_id];
        $types = "i";

        if ($phone) {
            $where_clauses[] = "phone_number = ?";
            $params[] = $phone;
            $types .= "s";
        } elseif ($student_id) {
            $where_clauses[] = "student_id = ?";
            $params[] = $student_id;
            $types .= "i";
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
        $offset = ($page - 1) * $per_page;

        // Fetch logs
        $log_sql = "SELECT id, phone_number, message, messaging_mode, status, error_message, created_at, processed_at 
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
            'search_query'  => $searchQuery,
            'total_rows'    => $total_rows,
            'total_pages'   => $total_pages,
            'page'          => $page,
            'per_page'      => $per_page,
            'logs'          => $logs
        ];
    }

    /**
     * Fetch global attendance & SMS settings for institution
     */
    public static function getInstitutionSettings(mysqli $conn, int $institution_id): ?array {
        $stmt_s = $conn->prepare("SELECT * FROM global_attendance_settings WHERE institution_id = ?");
        if (!$stmt_s) return null;
        $stmt_s->bind_param("i", $institution_id);
        $stmt_s->execute();
        $settings = $stmt_s->get_result()->fetch_assoc();
        $stmt_s->close();
        return $settings ?: null;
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

    /**
     * Process pending SMS queue batch and dispatch via configured gateway
     */
    public static function processSmsQueue(mysqli $conn, int $institution_id, array $settings, int $limit = 15, string $source_filter = ''): array {
        $limit = max(1, min(100, $limit));

        // Fetch pending messages (Central Queue) with optional source filtering
        $sql = "SELECT * FROM sms_queue WHERE institution_id = ? AND status = 'pending'";
        if (!empty($source_filter)) {
            $sql .= " AND source = ?";
            $stmt = $conn->prepare($sql . " ORDER BY created_at ASC LIMIT ?");
            $stmt->bind_param("isi", $institution_id, $source_filter, $limit);
        } else {
            $stmt = $conn->prepare($sql . " ORDER BY created_at ASC LIMIT ?");
            $stmt->bind_param("ii", $institution_id, $limit);
        }
        
        if (!$stmt) {
            return [
                'success' => false,
                'message' => 'Failed to prepare queue select statement'
            ];
        }

        $stmt->execute();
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

        // Prepare Update Statements
        $stmt_update_sent   = $conn->prepare("UPDATE sms_queue SET status = 'sent', processed_at = NOW(), attempts = attempts + 1 WHERE id = ? AND institution_id = ?");
        $stmt_update_failed = $conn->prepare("UPDATE sms_queue SET status = 'failed', error_message = ?, attempts = attempts + 1 WHERE id = ? AND institution_id = ?");
        $stmt_log           = $conn->prepare("INSERT INTO global_attendance_sms_logs (institution_id, student_id, check_type, sent_at, phone_number, status) VALUES (?, ?, ?, NOW(), ?, 'sent')");

        $processed = 0;
        $failed = 0;

        foreach ($messages as $msg) {
            $result = ['status' => 'failed', 'error' => 'Unknown error'];
            $m_service = $settings['messaging_service'] ?? 'twilio';
            
            // Execute API Call based on configured service
            try {
                if ($m_service === 'smsgate_cloud' || $m_service === 'smsgate_local') {
                    $decrypted_pass = !empty($settings['smsgate_password']) ? SecurityHelper::decrypt($settings['smsgate_password']) : '';
                    $url = ($m_service === 'smsgate_cloud') ? ($settings['smsgate_cloud_url'] ?? 'api.sms-gate.app:443') : (($settings['smsgate_local_ip'] ?? '') . ':' . ($settings['smsgate_local_port'] ?? '8080'));
                    $result = sendSmsGateApp($url, $settings['smsgate_username'] ?? '', $decrypted_pass, $msg['phone_number'], $msg['message'], $settings['smsgate_device_id'] ?? '');
                } else {
                    $isWhatsApp = ($msg['messaging_mode'] ?? 'sms') === 'whatsapp';
                    if ($isWhatsApp) {
                        $sid = !empty($settings['twilio_whatsapp_sid']) ? $settings['twilio_whatsapp_sid'] : ($settings['twilio_sid'] ?? '');
                        $token_enc = !empty($settings['twilio_whatsapp_token']) ? $settings['twilio_whatsapp_token'] : ($settings['twilio_token'] ?? '');
                        $phone = !empty($settings['twilio_whatsapp_phone']) ? $settings['twilio_whatsapp_phone'] : ($settings['twilio_phone'] ?? '');
                    } else {
                        $sid = $settings['twilio_sid'] ?? '';
                        $token_enc = $settings['twilio_token'] ?? '';
                        $phone = $settings['twilio_phone'] ?? '';
                    }
                    $token = !empty($token_enc) ? SecurityHelper::decrypt($token_enc) : '';
                    $result = sendTwilioSMS($sid, $token, $phone, $msg['phone_number'], $msg['message'], $isWhatsApp);
                }
            } catch (Throwable $e) {
                $result = ['status' => 'failed', 'error' => $e->getMessage()];
            }

            if ($result['status'] === 'sent') {
                $processed++;
                if ($stmt_update_sent) {
                    $stmt_update_sent->bind_param("ii", $msg['id'], $institution_id);
                    $stmt_update_sent->execute();
                }
                
                // Log for reporting
                $check_type = strpos($msg['message'], 'Attendance') !== false ? 'attendance' : 'notification';
                $sid = !empty($msg['student_id']) ? intval($msg['student_id']) : 0;
                if ($stmt_log) {
                    $stmt_log->bind_param("iiss", $institution_id, $sid, $check_type, $msg['phone_number']);
                    $stmt_log->execute();
                }
            } else {
                $failed++;
                $err_msg = substr($result['error'] ?? 'API Error', 0, 250);
                if ($stmt_update_failed) {
                    $stmt_update_failed->bind_param("sii", $err_msg, $msg['id'], $institution_id);
                    $stmt_update_failed->execute();
                }
            }
        }

        if ($stmt_update_sent) $stmt_update_sent->close();
        if ($stmt_update_failed) $stmt_update_failed->close();
        if ($stmt_log) $stmt_log->close();

        // Get remaining count
        $remaining = 0;
        if ($stmt_rem = $conn->prepare("SELECT COUNT(*) FROM sms_queue WHERE institution_id = ? AND status = 'pending'")) {
            $stmt_rem->bind_param("i", $institution_id);
            $stmt_rem->execute();
            $remaining = (int)($stmt_rem->get_result()->fetch_row()[0] ?? 0);
            $stmt_rem->close();
        }

        return [
            'success'    => true, 
            'processed'  => $processed, 
            'failed'     => $failed, 
            'batch_size' => count($messages),
            'remaining'  => $remaining,
            'counts'     => [
                'sent'    => $processed, 
                'pending' => $remaining,
                'failed'  => $failed
            ]
        ];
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
            $stmt = $conn->prepare("UPDATE sms_queue SET status = 'pending', attempts = 0, error_message = NULL WHERE id = ? AND institution_id = ? AND status = 'failed' AND (error_message IS NULL OR error_message NOT LIKE 'Canceled%')");
            if (!$stmt) return ['success' => false, 'message' => 'Failed to prepare retry statement'];
            $stmt->bind_param("ii", $queueId, $institution_id);
        } else {
            $stmt = $conn->prepare("UPDATE sms_queue SET status = 'pending', attempts = 0, error_message = NULL WHERE institution_id = ? AND status = 'failed' AND (error_message IS NULL OR error_message NOT LIKE 'Canceled%')");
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
        if ($queueId !== null && $queueId > 0) {
            $stmt = $conn->prepare("UPDATE sms_queue SET status = 'failed', error_message = 'Canceled by administrator' WHERE id = ? AND institution_id = ? AND status = 'pending'");
            if (!$stmt) return ['success' => false, 'message' => 'Failed to prepare cancel statement'];
            $stmt->bind_param("ii", $queueId, $institution_id);
        } else {
            $stmt = $conn->prepare("UPDATE sms_queue SET status = 'failed', error_message = 'Canceled by administrator' WHERE institution_id = ? AND status = 'pending'");
            if (!$stmt) return ['success' => false, 'message' => 'Failed to prepare cancel statement'];
            $stmt->bind_param("i", $institution_id);
        }
        $stmt->execute();
        $canceled = $stmt->affected_rows;
        $stmt->close();
        return [
            'success' => true,
            'canceled' => $canceled,
            'message' => $canceled > 0 ? "Canceled $canceled pending message(s)." : "No pending messages to cancel."
        ];
    }

    /**
     * Dispatch custom SMS, WhatsApp, or Email message
     */
    public static function sendCustomMessage(mysqli $conn, int $institution_id, array $post): array {
        $phone = trim($post['phone'] ?? '');
        $message = trim($post['message'] ?? '');
        $student_id = !empty($post['student_id']) ? intval($post['student_id']) : null;
        $messaging_mode = trim($post['mode'] ?? 'sms');

        if (empty($message)) {
            return ['status' => 'error', 'message' => 'Message content is required'];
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
                }
            }
        }

        foreach ($tags as $tag => $value) {
            $message = str_replace($tag, $value, $message);
        }

        require_once(__DIR__ . '/email_service.php');

        if ($messaging_mode === 'email') {
            $email = trim($post['email'] ?? '');
            $subject = trim($post['subject'] ?? 'New Notification from ScholarAims');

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

            $success = EmailService::sendCustomEmail($email, $subject, $message, $title);

            $emailStatus = $success ? 'sent' : 'failed';
            $logStmt = $conn->prepare(
                "INSERT INTO sms_queue (institution_id, student_id, phone_number, message, messaging_mode, email_to, email_subject, status, processed_at)
                 VALUES (?, ?, 'N/A', ?, 'email', ?, ?, ?, NOW())"
            );
            if ($logStmt) {
                $logStmt->bind_param("iissss", $institution_id, $student_id, $message, $email, $subject, $emailStatus);
                $logStmt->execute();
                $logStmt->close();
            }
        } else {
            if (empty($phone)) {
                return ['status' => 'error', 'message' => 'Recipient phone number is required'];
            }
            $success = enqueueSMS($conn, $institution_id, $student_id, $phone, $message, $messaging_mode);
        }

        if ($success) {
            $clean_recipient = ($messaging_mode === 'email') 
                ? filter_var($email ?? '', FILTER_SANITIZE_EMAIL) 
                : preg_replace('/[^\d+]/', '', $phone);
            return [
                'status' => 'success', 
                'message' => 'Message successfully ' . ($messaging_mode === 'email' ? 'sent' : 'queued') . ' for delivery.',
                'recipient' => $clean_recipient
            ];
        }

        return [
            'status' => 'error', 
            'message' => 'Failed to ' . ($messaging_mode === 'email' ? 'send email' : 'queue message') . '. System error.'
        ];
    }
}
