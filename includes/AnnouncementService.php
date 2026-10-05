<?php
/**
 * ScholarAIMS - Campus Announcements & Multi-Channel Notice Board Service
 * Handles announcement lifecycle, multi-mime attachment validation,
 * targeted audience delivery, and SMS/WhatsApp broadcast dispatch.
 */

require_once(__DIR__ . '/app_context.php');
require_once(__DIR__ . '/StudentNotificationService.php');
require_once(__DIR__ . '/MessagingQueueService.php');
require_once(__DIR__ . '/Mail/MailService.php');
require_once(__DIR__ . '/AcademicClassService.php');

class AnnouncementService {

    /**
     * Fetch paginated announcements, classes for targeting, and messaging settings.
     */
    public static function getAnnouncementsData(mysqli $conn, int $institution_id, int $page = 1, int $perPage = 25, int $sessionId = 0, string $search = ''): array {
        $page = max(1, $page);
        $perPage = max(5, min(100, $perPage));
        $search = mb_substr(trim($search), 0, 100);

        // Fetch Messaging Settings
        $stmt = $conn->prepare("SELECT messaging_mode, enable_sms, enable_sms_announcement, sms_template_announcement FROM global_attendance_settings WHERE institution_id = ?");
        if (!$stmt) throw new RuntimeException('Unable to load announcement messaging settings.');
        $stmt->bind_param("i", $institution_id);
        if (!$stmt->execute()) throw new RuntimeException('Unable to load announcement messaging settings.');
        $sms_settings = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();

        // Fetch Classes for targeting
        $configured = (new AcademicClassService($conn, $institution_id))->getActiveClasses();
        $classes = array_column($configured, 'class_name');
        if (!$classes) {
            $classSql = "SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND status = 'active'";
            if ($sessionId > 0) $classSql .= ' AND session_id = ?';
            $classSql .= ' ORDER BY class_name';
            $c_stmt = $conn->prepare($classSql);
            if ($c_stmt) {
                if ($sessionId > 0) $c_stmt->bind_param('ii', $institution_id, $sessionId);
                else $c_stmt->bind_param('i', $institution_id);
                $c_stmt->execute();
                $classes = array_column($c_stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'class_name');
                $c_stmt->close();
            }
        }

        $where = ['institution_id = ?'];
        $params = [$institution_id];
        $types = 'i';
        if ($sessionId > 0) {
            $where[] = '(session_id IS NULL OR session_id = ?)';
            $params[] = $sessionId;
            $types .= 'i';
        }
        if ($search !== '') {
            $where[] = '(title LIKE ? OR message LIKE ? OR category LIKE ?)';
            $wildcard = '%' . $search . '%';
            array_push($params, $wildcard, $wildcard, $wildcard);
            $types .= 'sss';
        }
        $whereSql = implode(' AND ', $where);

        $count_stmt = $conn->prepare("SELECT COUNT(*) as total FROM announcements WHERE {$whereSql}");
        if (!$count_stmt) throw new RuntimeException('Unable to count announcements.');
        $count_stmt->bind_param($types, ...$params);
        if (!$count_stmt->execute()) throw new RuntimeException('Unable to count announcements.');
        $total = (int)($count_stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $count_stmt->close();
        $totalPages = max(1, (int)ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        // Fetch Paginated Announcements
        $announcements = [];
        $ann_stmt = $conn->prepare("SELECT id, institution_id, session_id, title, message, audience, target_class, priority, category, attachment_path, show_login_popup, popup_delay_seconds, created_at, updated_at FROM announcements WHERE {$whereSql} ORDER BY created_at DESC, id DESC LIMIT ? OFFSET ?");
        if (!$ann_stmt) throw new RuntimeException('Unable to load announcements.');
        $rowParams = array_merge($params, [$perPage, $offset]);
        $rowTypes = $types . 'ii';
        $ann_stmt->bind_param($rowTypes, ...$rowParams);
        if (!$ann_stmt->execute()) throw new RuntimeException('Unable to load announcements.');
        $res = $ann_stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $announcements[] = $row;
        }
        $ann_stmt->close();

        return [
            'sms_settings'  => $sms_settings,
            'classes'       => $classes,
            'announcements' => $announcements,
            'pagination'    => [
                'total'        => $total,
                'page'         => $page,
                'per_page'     => $perPage,
                'total_pages'  => $totalPages
            ],
            'search'        => $search,
        ];
    }

    /**
     * Add and optionally broadcast a new announcement.
     */
    public static function addAnnouncement(
        mysqli $conn, 
        int $institution_id, 
        array $data, 
        ?array $file, 
        array $sms_settings, 
        array $institution, 
        string $user_email,
        int $sessionId = 0
    ): array {
        $title        = trim($data['title'] ?? '');
        $msg_body     = trim($data['message'] ?? '');
        $audience     = $data['audience'] ?? 'all';
        $priority     = $data['priority'] ?? 'info';
        $category     = $data['category'] ?? 'General';
        $target_class = $data['target_class'] ?? 'all';
        $showLoginPopup = ($data['show_login_popup'] ?? '') === '1' ? 1 : 0;
        $popupDelaySeconds = 5;

        if (!in_array($audience, ['all', 'students', 'teachers'], true)
            || !in_array($priority, ['info', 'warning', 'urgent'], true)
            || !in_array($category, ['General', 'Academic', 'Holiday', 'Event', 'Fee Notice', 'Result'], true)) {
            return ['status' => 'error', 'message' => 'Invalid announcement settings.'];
        }

        if (empty($title) || empty($msg_body)) {
            return ['status' => 'error', 'message' => 'Announcement title and message are required.'];
        }
        if (mb_strlen($title) > 255 || mb_strlen($msg_body) > 10000) {
            return ['status' => 'error', 'message' => 'Announcement title or message is too long.'];
        }
        if ($audience === 'teachers') $target_class = 'all';
        if ($target_class !== 'all') {
            $classResolution = (new AcademicClassService($conn, $institution_id))->resolveForWrite($target_class);
            if (!$classResolution['valid']) return ['status' => 'error', 'message' => $classResolution['message']];
            $target_class = $classResolution['class_name'];
            $classSql = "SELECT 1 FROM students WHERE institution_id = ? AND status = 'active' AND class_name = ?";
            if ($sessionId > 0) $classSql .= ' AND session_id = ?';
            $classSql .= ' LIMIT 1';
            $classStmt = $conn->prepare($classSql);
            if (!$classStmt) return ['status' => 'error', 'message' => 'Unable to validate the selected class.'];
            if ($sessionId > 0) $classStmt->bind_param('isi', $institution_id, $target_class, $sessionId);
            else $classStmt->bind_param('is', $institution_id, $target_class);
            $classStmt->execute();
            $validClass = (bool)$classStmt->get_result()->fetch_row();
            $classStmt->close();
            if (!$validClass) return ['status' => 'error', 'message' => 'Select a valid class for the current academic session.'];
        }

        // Handle Attachment File Upload
        $attachment_path = null;
        $attachmentAbsolutePath = null;
        if (!empty($file) && isset($file['error']) && $file['error'] === UPLOAD_ERR_OK) {
            require_once(__DIR__ . '/security.php');
            $validation = validateUploadedFile($file, ['document', 'image'], 10 * 1024 * 1024);
            if (!$validation['valid']) {
                return ['status' => 'error', 'message' => $validation['error']];
            }

            $upload_dir = __DIR__ . '/../uploads/announcements/';
            if (!file_exists($upload_dir)) {
                @mkdir($upload_dir, 0755, true);
            }

            $new_name = 'ann_' . bin2hex(random_bytes(16)) . '.' . $validation['ext'];
            if (move_uploaded_file($file['tmp_name'], $upload_dir . $new_name)) {
                $attachment_path = 'uploads/announcements/' . $new_name;
                $attachmentAbsolutePath = $upload_dir . $new_name;
            } else {
                return ['status' => 'error', 'message' => 'Failed to save announcement attachment.'];
            }
        }

        $conn->begin_transaction();
        $storedSessionId = $sessionId > 0 ? $sessionId : null;
        $stmt = $conn->prepare("INSERT INTO announcements (institution_id, session_id, title, message, audience, target_class, priority, category, attachment_path, show_login_popup, popup_delay_seconds) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if (!$stmt) {
            $conn->rollback();
            if ($attachmentAbsolutePath && is_file($attachmentAbsolutePath)) {
                @unlink($attachmentAbsolutePath);
            }
            error_log('[ANNOUNCEMENT_CREATE] Prepare failed: ' . $conn->error);
            return ['status' => 'error', 'message' => 'Unable to save the announcement.'];
        }

        $stmt->bind_param("iisssssssii", $institution_id, $storedSessionId, $title, $msg_body, $audience, $target_class, $priority, $category, $attachment_path, $showLoginPopup, $popupDelaySeconds);
        if (!$stmt->execute()) {
            $err = $stmt->error;
            $stmt->close();
            $conn->rollback();
            if ($attachmentAbsolutePath && is_file($attachmentAbsolutePath)) {
                @unlink($attachmentAbsolutePath);
            }
            error_log('[ANNOUNCEMENT_CREATE] Insert failed: ' . $err);
            return ['status' => 'error', 'message' => 'Unable to save the announcement.'];
        }

        $announcementId = (int)$stmt->insert_id;
        $stmt->close();
        if ($audience === 'all' || $audience === 'students') {
            try {
                (new StudentNotificationService($conn, $institution_id))->notifyAudience(
                    'announcement', $announcementId, $title,
                    mb_strlen($msg_body) > 120 ? mb_substr($msg_body, 0, 117) . '...' : $msg_body,
                    'announcements',
                    ['class_name' => $target_class === 'all' ? 'All' : $target_class],
                    $sessionId > 0 ? $sessionId : 0
                );
            } catch (Throwable $e) {
                $conn->rollback();
                if ($attachmentAbsolutePath && is_file($attachmentAbsolutePath)) @unlink($attachmentAbsolutePath);
                error_log('[ANNOUNCEMENT_CREATE] Notification staging failed: ' . $e->getMessage());
                return ['status' => 'error', 'message' => 'Unable to stage announcement notifications.'];
            }
        }
        logAdminAction($conn, $institution_id, $user_email, "ANNOUNCEMENT_ADD", "Posted announcement: $title (Audience: $audience)");
        $success_msg = "Announcement posted successfully!";

        $sendEmail = ($data['send_email_broadcast'] ?? '') === '1';
        $sendPhone = ($data['send_broadcast_alert'] ?? '') === '1';
        $mode = null;
        if ($sendPhone) {
            $mode = $data['alert_mode'] ?? ($sms_settings['messaging_mode'] ?? 'sms');
            if (!in_array($mode, ['sms', 'whatsapp'], true)) {
                $conn->rollback();
                if ($attachmentAbsolutePath && is_file($attachmentAbsolutePath)) @unlink($attachmentAbsolutePath);
                return ['status' => 'error', 'message' => 'Select a valid broadcast channel.'];
            }
            if (empty($sms_settings['enable_sms']) || empty($sms_settings['enable_sms_announcement'])) {
                $sendPhone = false;
                $mode = null;
                $success_msg .= ' SMS/WhatsApp alerts are disabled.';
            }
        }

        if ($sendEmail || $sendPhone) {
            $job = $conn->prepare("INSERT INTO announcement_broadcast_jobs (institution_id, announcement_id, messaging_mode, send_email) VALUES (?, ?, ?, ?)");
            if (!$job) {
                $conn->rollback();
                if ($attachmentAbsolutePath && is_file($attachmentAbsolutePath)) @unlink($attachmentAbsolutePath);
                return ['status' => 'error', 'message' => 'Unable to stage the announcement broadcast.'];
            }
            $emailFlag = $sendEmail ? 1 : 0;
            $job->bind_param('iisi', $institution_id, $announcementId, $mode, $emailFlag);
            $jobOk = $job->execute();
            $job->close();
            if (!$jobOk) {
                $conn->rollback();
                if ($attachmentAbsolutePath && is_file($attachmentAbsolutePath)) @unlink($attachmentAbsolutePath);
                return ['status' => 'error', 'message' => 'Unable to stage the announcement broadcast.'];
            }
            $success_msg .= ' Broadcast queued for background processing.';
        }

        $conn->commit();
        return ['status' => 'success', 'message' => $success_msg];
    }

    public static function processBroadcastJobs(mysqli $conn, int $institutionId, array $settings, int $limit = 100): array {
        $limit = max(1, min(250, $limit));
        $conn->query("UPDATE announcement_broadcast_jobs SET status='pending', last_error_code='STALE_JOB_RECOVERED' WHERE institution_id=" . (int)$institutionId . " AND status='processing' AND updated_at < DATE_SUB(NOW(), INTERVAL 10 MINUTE)");

        $stmt = $conn->prepare("SELECT * FROM announcement_broadcast_jobs WHERE institution_id=? AND status='pending' ORDER BY id LIMIT 1");
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $job = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$job) return ['processed' => 0, 'queued' => 0, 'completed' => 0];

        $jobId = (int)$job['id'];
        $claim = $conn->prepare("UPDATE announcement_broadcast_jobs SET status='processing', last_error_code=NULL WHERE id=? AND institution_id=? AND status='pending'");
        $claim->bind_param('ii', $jobId, $institutionId);
        $claimed = $claim->execute() && $claim->affected_rows === 1;
        $claim->close();
        if (!$claimed) return ['processed' => 0, 'queued' => 0, 'completed' => 0];

        $conn->begin_transaction();
        $ann = $conn->prepare("SELECT a.id, a.session_id, a.title, a.message, a.audience, a.target_class, i.institution_name FROM announcements a JOIN institutions i ON i.id=a.institution_id WHERE a.id=? AND a.institution_id=? FOR UPDATE");
        $announcementId = (int)$job['announcement_id'];
        $ann->bind_param('ii', $announcementId, $institutionId);
        $ann->execute();
        $notice = $ann->get_result()->fetch_assoc();
        $ann->close();
        if (!$notice) {
            $conn->query("UPDATE announcement_broadcast_jobs SET status='canceled', completed_at=NOW(), last_error_code='ANNOUNCEMENT_MISSING' WHERE id={$jobId} AND institution_id=" . (int)$institutionId);
            $conn->commit();
            return ['processed' => 1, 'queued' => 0, 'completed' => 1];
        }

        $queuedCount = $duplicateCount = $skippedCount = 0;
        $studentCursor = (int)$job['student_cursor'];
        $userCursor = (int)$job['user_cursor'];
        $studentDone = (int)$job['student_done'] === 1 || !in_array($notice['audience'], ['all', 'students'], true);
        $mode = $job['messaging_mode'] !== null ? (string)$job['messaging_mode'] : null;
        $sendPhone = in_array($mode, ['sms', 'whatsapp'], true);
        $sendEmail = (int)($job['send_email'] ?? 0) === 1;
        $fatalCode = null;

        $record = static function(array $result) use (&$queuedCount, &$duplicateCount, &$skippedCount, &$fatalCode): void {
            if (!empty($result['queued'])) { $queuedCount++; return; }
            if (!empty($result['duplicate'])) { $duplicateCount++; return; }
            $code = (string)($result['error_code'] ?? 'QUEUE_ERROR');
            if (in_array($code, ['INVALID_PHONE', 'CONSENT_REQUIRED', 'RECIPIENT_SUPPRESSED'], true)) $skippedCount++;
            else $fatalCode = mb_substr($code, 0, 64);
        };

        $recordEmail = static function(array $result) use (&$queuedCount, &$skippedCount, &$fatalCode): void {
            $status = (string)($result['status'] ?? 'failed');
            if (!empty($result['accepted'])) { $queuedCount++; return; }
            if (in_array($status, ['simulated', 'skipped', 'suppressed'], true)) { $skippedCount++; return; }
            $fatalCode = mb_substr((string)($result['error_code'] ?? 'EMAIL_QUEUE_ERROR'), 0, 64);
        };

        if (!$studentDone && $fatalCode === null) {
            $eligible = [];
            if ($sendPhone) $eligible[] = "(parent_phone IS NOT NULL AND parent_phone<>'')";
            if ($sendEmail) $eligible[] = "(email IS NOT NULL AND email<>'')";
            $sql = "SELECT id,name,roll_no,parent_phone,email,class_name,section FROM students WHERE institution_id=? AND id>? AND status='active' AND (" . implode(' OR ', $eligible) . ')';
            $params = [$institutionId, $studentCursor];
            $types = 'ii';
            if ((int)$notice['session_id'] > 0) { $sql .= ' AND session_id=?'; $params[] = (int)$notice['session_id']; $types .= 'i'; }
            if ($notice['target_class'] !== 'all') { $sql .= ' AND class_name=?'; $params[] = $notice['target_class']; $types .= 's'; }
            $sql .= ' ORDER BY id LIMIT ?'; $params[] = $limit; $types .= 'i';
            $recipients = $conn->prepare($sql);
            $recipients->bind_param($types, ...$params);
            $recipients->execute();
            $rows = $recipients->get_result()->fetch_all(MYSQLI_ASSOC);
            $recipients->close();
            foreach ($rows as $recipient) {
                $studentCursor = (int)$recipient['id'];
                $template = (string)($settings['sms_template_announcement'] ?? '');
                $class = $recipient['class_name'] . (!empty($recipient['section']) ? ' (' . $recipient['section'] . ')' : '');
                $message = $template !== ''
                    ? str_ireplace(['[Student Name]','[Student Class/Year]','[Roll No]','[Title]','[Message]','[Time]','[Date]'], [$recipient['name'],$class,$recipient['roll_no'] ?? '',$notice['title'],$notice['message'],date('h:i A'),date('d M Y')], $template)
                    : $notice['institution_name'] . ': ' . $notice['title'] . "\n" . mb_substr($notice['message'], 0, 100) . (mb_strlen($notice['message']) > 100 ? '...' : '');
                if ($sendPhone && !empty($recipient['parent_phone'])) {
                    $record(MessagingQueueService::enqueue($conn, $institutionId, (int)$recipient['id'], $recipient['parent_phone'], $message, $mode, 'announcement', ['event_key'=>'announcement','business_type'=>'announcement','business_id'=>(string)$announcementId,'template_key'=>'announcement']));
                }
                if ($fatalCode === null && $sendEmail && filter_var($recipient['email'] ?? '', FILTER_VALIDATE_EMAIL)) {
                    $recordEmail(MailService::sendCustomEmailResult(
                        $recipient['email'],
                        $notice['title'],
                        $notice['message'],
                        $notice['institution_name'],
                        $institutionId,
                        [
                            'transactional_outbox' => true,
                            'business_type' => 'announcement',
                            'business_id' => (string)$announcementId,
                            'recipient_owner_type' => 'student',
                            'recipient_owner_id' => (int)$recipient['id'],
                            'idempotency_key' => hash('sha256', "announcement|{$announcementId}|student|{$recipient['id']}"),
                        ]
                    ));
                } elseif ($sendEmail && !empty($recipient['email'])) {
                    $skippedCount++;
                }
                if ($fatalCode !== null) break;
            }
            if (count($rows) < $limit) $studentDone = true;
            $limit -= count($rows);
        }

        if ($studentDone && $limit > 0 && $fatalCode === null && in_array($notice['audience'], ['all', 'teachers'], true)) {
            $eligible = [];
            if ($sendPhone) $eligible[] = "(phone IS NOT NULL AND phone<>'')";
            if ($sendEmail) $eligible[] = "(email IS NOT NULL AND email<>'')";
            $staff = $conn->prepare("SELECT id,phone,email FROM users WHERE institution_id=? AND id>? AND role NOT IN ('student','super_admin') AND (" . implode(' OR ', $eligible) . ") AND blocked=0 ORDER BY id LIMIT ?");
            $staff->bind_param('iii', $institutionId, $userCursor, $limit);
            $staff->execute();
            $rows = $staff->get_result()->fetch_all(MYSQLI_ASSOC);
            $staff->close();
            foreach ($rows as $recipient) {
                $userCursor = (int)$recipient['id'];
                $message = $notice['institution_name'] . ': ' . $notice['title'] . "\n" . mb_substr($notice['message'], 0, 100) . (mb_strlen($notice['message']) > 100 ? '...' : '');
                if ($sendPhone && !empty($recipient['phone'])) {
                    $record(MessagingQueueService::enqueue($conn, $institutionId, null, $recipient['phone'], $message, $mode, 'announcement', ['event_key'=>'announcement','business_type'=>'announcement','business_id'=>(string)$announcementId,'template_key'=>'announcement','recipient_user_id'=>(int)$recipient['id']]));
                }
                if ($fatalCode === null && $sendEmail && filter_var($recipient['email'] ?? '', FILTER_VALIDATE_EMAIL)) {
                    $recordEmail(MailService::sendCustomEmailResult(
                        $recipient['email'],
                        $notice['title'],
                        $notice['message'],
                        $notice['institution_name'],
                        $institutionId,
                        [
                            'transactional_outbox' => true,
                            'business_type' => 'announcement',
                            'business_id' => (string)$announcementId,
                            'recipient_owner_type' => 'user',
                            'recipient_owner_id' => (int)$recipient['id'],
                            'idempotency_key' => hash('sha256', "announcement|{$announcementId}|user|{$recipient['id']}"),
                        ]
                    ));
                } elseif ($sendEmail && !empty($recipient['email'])) {
                    $skippedCount++;
                }
                if ($fatalCode !== null) break;
            }
            $staffDone = count($rows) < $limit;
        } else {
            $staffDone = !in_array($notice['audience'], ['all', 'teachers'], true);
        }

        $status = $fatalCode !== null ? 'failed' : (($studentDone && $staffDone) ? 'completed' : 'pending');
        $update = $conn->prepare("UPDATE announcement_broadcast_jobs SET status=?, student_cursor=?, user_cursor=?, student_done=?, queued_count=queued_count+?, duplicate_count=duplicate_count+?, skipped_count=skipped_count+?, last_error_code=?, completed_at=IF(?='completed',NOW(),NULL) WHERE id=? AND institution_id=?");
        $studentDoneValue = $studentDone ? 1 : 0;
        $update->bind_param('siiiiiissii', $status, $studentCursor, $userCursor, $studentDoneValue, $queuedCount, $duplicateCount, $skippedCount, $fatalCode, $status, $jobId, $institutionId);
        $update->execute();
        $update->close();
        $conn->commit();
        return ['processed' => 1, 'queued' => $queuedCount, 'completed' => $status === 'completed' ? 1 : 0];
    }

    /**
     * Delete an announcement and clean up attachments.
     */
    public static function deleteAnnouncement(mysqli $conn, int $institution_id, int $id, string $user_email): array {
        if ($id <= 0) {
            return ['status' => 'error', 'message' => 'Invalid announcement ID.'];
        }

        $qs = $conn->prepare("SELECT title, attachment_path FROM announcements WHERE id=? AND institution_id=?");
        $qs->bind_param("ii", $id, $institution_id);
        $qs->execute();
        $res = $qs->get_result();
        $ann_title = 'Unknown';

        $targetFile = null;
        if ($r = $res->fetch_assoc()) {
            if (!empty($r['attachment_path'])) {
                $upload_dir = realpath(__DIR__ . '/../uploads/announcements');
                $candidate = realpath(__DIR__ . '/../' . $r['attachment_path']);
                if ($upload_dir && $candidate && str_starts_with($candidate, $upload_dir . DIRECTORY_SEPARATOR) && is_file($candidate)) {
                    $targetFile = $candidate;
                }
            }
            $ann_title = $r['title'] ?? 'Unknown';
        } else {
            $qs->close();
            return ['status' => 'error', 'message' => 'Announcement not found.'];
        }
        $qs->close();

        try {
            $conn->begin_transaction();
            $cancelJob = $conn->prepare("UPDATE announcement_broadcast_jobs SET status='canceled', completed_at=NOW(), last_error_code='ANNOUNCEMENT_DELETED' WHERE institution_id=? AND announcement_id=? AND status IN ('pending','processing')");
            if (!$cancelJob) throw new RuntimeException('Unable to prepare announcement broadcast cancellation.');
            $cancelJob->bind_param('ii', $institution_id, $id);
            $cancelJob->execute();
            $cancelJob->close();
            $cancel = $conn->prepare(
                "UPDATE sms_queue
                 SET status='canceled', canceled_at=NOW(), safe_error_code='ANNOUNCEMENT_DELETED', error_message=NULL
                 WHERE institution_id=? AND business_type='announcement' AND business_id=?
                   AND (status IN ('pending','retry') OR (status='processing' AND delivery_started_at IS NULL))"
            );
            if (!$cancel) throw new RuntimeException('Unable to prepare announcement queue cancellation.');
            $businessId = (string)$id;
            $cancel->bind_param('is', $institution_id, $businessId);
            if (!$cancel->execute()) throw new RuntimeException('Unable to cancel pending announcement messages.');
            $cancel->close();

            $cancelEmail = $conn->prepare(
                "UPDATE email_queue
                 SET status='canceled', body_html='[redacted after announcement deletion]', last_error=NULL,
                     claim_token=NULL, lease_expires_at=NULL
                 WHERE institution_id=? AND business_type='announcement' AND business_id=?
                   AND (status IN ('pending','failed') OR (status='processing' AND delivery_started_at IS NULL))"
            );
            if (!$cancelEmail) throw new RuntimeException('Unable to prepare announcement email cancellation.');
            $cancelEmail->bind_param('is', $institution_id, $businessId);
            if (!$cancelEmail->execute()) throw new RuntimeException('Unable to cancel pending announcement emails.');
            $cancelEmail->close();

            $notifications = $conn->prepare("DELETE FROM student_notifications WHERE institution_id=? AND source_type='announcement' AND source_id=?");
            if (!$notifications) throw new RuntimeException('Unable to prepare announcement notification deletion.');
            $notifications->bind_param('ii', $institution_id, $id);
            if (!$notifications->execute()) throw new RuntimeException('Unable to delete announcement notifications.');
            $notifications->close();

            $popupAcks = $conn->prepare("DELETE FROM announcement_popup_acknowledgements WHERE institution_id=? AND announcement_id=?");
            if (!$popupAcks) throw new RuntimeException('Unable to prepare popup acknowledgement deletion.');
            $popupAcks->bind_param('ii', $institution_id, $id);
            if (!$popupAcks->execute()) throw new RuntimeException('Unable to delete popup acknowledgements.');
            $popupAcks->close();

            $stmt = $conn->prepare("DELETE FROM announcements WHERE id=? AND institution_id=?");
            if (!$stmt) throw new RuntimeException('Unable to prepare announcement deletion.');
            $stmt->bind_param("ii", $id, $institution_id);
            if (!$stmt->execute() || $stmt->affected_rows !== 1) throw new RuntimeException('Unable to delete announcement.');
            $stmt->close();

            logAdminAction($conn, $institution_id, $user_email, "ANNOUNCEMENT_DELETE", "Deleted announcement: $ann_title (ID: $id)");
            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            error_log('[ANNOUNCEMENT_DELETE] ' . $e->getMessage());
            return ['status' => 'error', 'message' => 'Unable to delete the announcement.'];
        }

        if ($targetFile !== null && !@unlink($targetFile)) {
            error_log('[ANNOUNCEMENT_DELETE] Database deletion succeeded but attachment cleanup failed: ' . basename($targetFile));
        }
        return ['status' => 'success', 'message' => 'Announcement deleted.'];
    }

    /**
     * Securely stream announcement attachment file with RBAC and path traversal guards
     */
    public static function serveAnnouncementAttachment(mysqli $conn, int $institutionId, int $id, string $role, int $userId): void {
        if ($id <= 0 || $institutionId <= 0) {
            http_response_code(400);
            exit('Invalid attachment request');
        }

        if ($role === 'student') {
            require_once(__DIR__ . '/student_security_helpers.php');
            $studentId = (int)getStudentIdForSession($conn);
            if (!$studentId) {
                http_response_code(403);
                exit('Access denied');
            }

            $studentStmt = $conn->prepare("SELECT class_name, session_id FROM students WHERE id = ? AND institution_id = ? AND status = 'active'");
            if (!$studentStmt) {
                http_response_code(500);
                exit('Database error');
            }
            $studentStmt->bind_param('ii', $studentId, $institutionId);
            $studentStmt->execute();
            $student = $studentStmt->get_result()->fetch_assoc();
            $studentStmt->close();

            if (!$student) {
                http_response_code(403);
                exit('Access denied');
            }

            $stmt = $conn->prepare("
                SELECT attachment_path
                FROM announcements
                WHERE id = ?
                  AND institution_id = ?
                  AND (audience = 'all' OR audience = 'students')
                  AND (target_class = 'all' OR target_class = ?)
                  AND (session_id IS NULL OR session_id = ?)
            ");
            if (!$stmt) {
                http_response_code(500);
                exit('Database error');
            }
            $studentSessionId = (int)($student['session_id'] ?? 0);
            $stmt->bind_param('iisi', $id, $institutionId, $student['class_name'], $studentSessionId);
        } else {
            require_once(__DIR__ . '/AnnouncementPopupService.php');
            $sessionId = getEffectiveSessionId($conn, $institutionId);
            if (!checkPermission('announcements') && !AnnouncementPopupService::staffCanAccessAnnouncement($conn, $institutionId, $userId, $sessionId, $id)) {
                http_response_code(403);
                exit('Access denied');
            }

            $stmt = $conn->prepare('SELECT attachment_path FROM announcements WHERE id = ? AND institution_id = ?');
            if (!$stmt) {
                http_response_code(500);
                exit('Database error');
            }
            $stmt->bind_param('ii', $id, $institutionId);
        }

        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $filePath = $row['attachment_path'] ?? '';
        if (!$filePath) {
            http_response_code(404);
            exit('File not found');
        }

        $baseDir = realpath(__DIR__ . '/../uploads/announcements');
        $target = realpath(__DIR__ . '/../' . ltrim($filePath, '/\\'));
        if (!$baseDir || !$target || strpos($target, $baseDir . DIRECTORY_SEPARATOR) !== 0 || !is_file($target)) {
            http_response_code(404);
            exit('File not found');
        }

        $mime = 'application/octet-stream';
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $detected = finfo_file($finfo, $target);
            finfo_close($finfo);
            if ($detected) $mime = $detected;
        }

        $inlineTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf'];
        $disposition = in_array($mime, $inlineTypes, true) ? 'inline' : 'attachment';
        $safeName = preg_replace('/[^\w.\-]/', '_', basename($target));

        header('Content-Type: ' . $mime);
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: ' . $disposition . '; filename="' . $safeName . '"');
        header('Content-Length: ' . filesize($target));
        header('Cache-Control: private, max-age=3600');
        readfile($target);
        exit;
    }
}
