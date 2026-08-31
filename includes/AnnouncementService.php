<?php
/**
 * ScholarAIMS - Campus Announcements & Multi-Channel Notice Board Service
 * Handles announcement lifecycle, multi-mime attachment validation,
 * targeted audience delivery, and SMS/WhatsApp broadcast dispatch.
 */

require_once(__DIR__ . '/app_context.php');
require_once(__DIR__ . '/StudentNotificationService.php');

class AnnouncementService {

    /**
     * Fetch paginated announcements, classes for targeting, and messaging settings.
     */
    public static function getAnnouncementsData(mysqli $conn, int $institution_id, int $page = 1, int $perPage = 25): array {
        $page = max(1, $page);
        $perPage = max(5, min(100, $perPage));
        $offset = ($page - 1) * $perPage;

        // Fetch Messaging Settings
        $stmt = $conn->prepare("SELECT * FROM global_attendance_settings WHERE institution_id = ?");
        $stmt->bind_param("i", $institution_id);
        $stmt->execute();
        $sms_settings = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();

        // Fetch Classes for targeting
        $classes = [];
        $c_stmt = $conn->prepare("SELECT DISTINCT class_name FROM students WHERE institution_id = ? AND status = 'active' ORDER BY class_name");
        if ($c_stmt) {
            $c_stmt->bind_param("i", $institution_id);
            $c_stmt->execute();
            $c_res = $c_stmt->get_result();
            while ($row = $c_res->fetch_assoc()) {
                if (!empty($row['class_name'])) {
                    $classes[] = $row['class_name'];
                }
            }
            $c_stmt->close();
        }

        // Count Total Announcements
        $total = 0;
        $count_stmt = $conn->prepare("SELECT COUNT(*) as total FROM announcements WHERE institution_id = ?");
        if ($count_stmt) {
            $count_stmt->bind_param("i", $institution_id);
            $count_stmt->execute();
            $total = (int)($count_stmt->get_result()->fetch_assoc()['total'] ?? 0);
            $count_stmt->close();
        }

        // Fetch Paginated Announcements
        $announcements = [];
        $ann_stmt = $conn->prepare("SELECT * FROM announcements WHERE institution_id = ? ORDER BY created_at DESC LIMIT ? OFFSET ?");
        if ($ann_stmt) {
            $ann_stmt->bind_param("iii", $institution_id, $perPage, $offset);
            $ann_stmt->execute();
            $res = $ann_stmt->get_result();
            while ($row = $res->fetch_assoc()) {
                $announcements[] = $row;
            }
            $ann_stmt->close();
        }

        $totalPages = $perPage > 0 ? (int)ceil($total / $perPage) : 1;

        return [
            'sms_settings'  => $sms_settings,
            'classes'       => $classes,
            'announcements' => $announcements,
            'pagination'    => [
                'total'        => $total,
                'page'         => $page,
                'per_page'     => $perPage,
                'total_pages'  => $totalPages
            ]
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
        string $user_email
    ): array {
        $title        = trim($data['title'] ?? '');
        $msg_body     = trim($data['message'] ?? '');
        $audience     = $data['audience'] ?? 'all';
        $priority     = $data['priority'] ?? 'info';
        $category     = $data['category'] ?? 'General';
        $target_class = $data['target_class'] ?? 'all';

        if (!in_array($audience, ['all', 'students', 'teachers'], true)
            || !in_array($priority, ['info', 'warning', 'urgent'], true)
            || !in_array($category, ['General', 'Academic', 'Holiday', 'Event', 'Fee Notice', 'Result'], true)) {
            return ['status' => 'error', 'message' => 'Invalid announcement settings.'];
        }

        if (empty($title) || empty($msg_body)) {
            return ['status' => 'error', 'message' => 'Announcement title and message are required.'];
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

        $stmt = $conn->prepare("INSERT INTO announcements (institution_id, title, message, audience, target_class, priority, category, attachment_path) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        if (!$stmt) {
            if ($attachmentAbsolutePath && is_file($attachmentAbsolutePath)) {
                @unlink($attachmentAbsolutePath);
            }
            return ['status' => 'error', 'message' => 'Database error: ' . $conn->error];
        }

        $stmt->bind_param("isssssss", $institution_id, $title, $msg_body, $audience, $target_class, $priority, $category, $attachment_path);
        if (!$stmt->execute()) {
            $err = $stmt->error;
            $stmt->close();
            if ($attachmentAbsolutePath && is_file($attachmentAbsolutePath)) {
                @unlink($attachmentAbsolutePath);
            }
            return ['status' => 'error', 'message' => 'Failed to save announcement: ' . $err];
        }

        $announcementId = (int)$stmt->insert_id;
        $stmt->close();
        if ($audience === 'all' || $audience === 'students') {
            try {
                (new StudentNotificationService($conn, $institution_id))->notifyAudience(
                    'announcement', $announcementId, $title,
                    mb_strlen($msg_body) > 120 ? mb_substr($msg_body, 0, 117) . '...' : $msg_body,
                    'announcements',
                    ['class_name' => $target_class === 'all' ? 'All' : $target_class]
                );
            } catch (Throwable $e) {
                $cleanup = $conn->prepare('DELETE FROM announcements WHERE id = ? AND institution_id = ?');
                $cleanup->bind_param('ii', $announcementId, $institution_id);
                $cleanup->execute();
                $cleanup->close();
                if ($attachmentAbsolutePath && is_file($attachmentAbsolutePath)) @unlink($attachmentAbsolutePath);
                return ['status' => 'error', 'message' => $e->getMessage()];
            }
        }
        logAdminAction($conn, $institution_id, $user_email, "ANNOUNCEMENT_ADD", "Posted announcement: $title (Audience: $audience)");
        $success_msg = "Announcement posted successfully!";

        // Broadcast Alert via SMS / WhatsApp Queue if requested
        if (!empty($data['send_broadcast_alert']) && $data['send_broadcast_alert'] === '1') {
            $mode = $data['alert_mode'] ?? ($sms_settings['messaging_mode'] ?? 'sms');
            $broadcast_count = 0;

            if ($audience === 'all' || $audience === 'students') {
                if ($target_class !== 'all') {
                    $s_stmt = $conn->prepare("SELECT id, name, roll_no, parent_phone, class_name, section FROM students WHERE institution_id = ? AND status = 'active' AND class_name = ? AND (parent_phone IS NOT NULL AND parent_phone != '')");
                    $s_stmt->bind_param("is", $institution_id, $target_class);
                } else {
                    $s_stmt = $conn->prepare("SELECT id, name, roll_no, parent_phone, class_name, section FROM students WHERE institution_id = ? AND status = 'active' AND (parent_phone IS NOT NULL AND parent_phone != '')");
                    $s_stmt->bind_param("i", $institution_id);
                }

                if ($s_stmt->execute()) {
                    $s_res = $s_stmt->get_result();
                    $q_stmt = $conn->prepare("INSERT INTO sms_queue (institution_id, student_id, phone_number, message, messaging_mode) VALUES (?, ?, ?, ?, ?)");
                    $template = $sms_settings['sms_template_announcement'] ?? '';
                    $use_template = !empty($template) && ($sms_settings['enable_sms_announcement'] ?? 1);

                    while ($s = $s_res->fetch_assoc()) {
                        if ($use_template) {
                            $s_class = ($s['class_name'] ?? '') . (!empty($s['section']) ? ' (' . $s['section'] . ')' : '');
                            $msg = str_ireplace(
                                ['[Student Name]', '[Student Class/Year]', '[Roll No]', '[Title]', '[Message]', '[Time]', '[Date]'], 
                                [$s['name'], $s_class, $s['roll_no'] ?? '', $title, $msg_body, date('h:i A'), date('d M Y')], 
                                $template
                            );
                        } else {
                            $inst_name = $institution['institution_name'] ?? 'Alert';
                            $msg = "$inst_name: $title\n" . substr($msg_body, 0, 100) . (strlen($msg_body) > 100 ? '...' : '');
                        }
                        $q_stmt->bind_param("iisss", $institution_id, $s['id'], $s['parent_phone'], $msg, $mode);
                        $q_stmt->execute();
                        $broadcast_count++;
                    }
                    $q_stmt->close();
                }
                $s_stmt->close();
            }

            if ($audience === 'all' || $audience === 'teachers') {
                $roles = "('admin','principal','teacher','staff','institution_admin','hod','coordinator')";
                $staff_q = "SELECT id, phone FROM users WHERE institution_id = ? AND role IN $roles AND (phone IS NOT NULL AND phone != '') AND blocked = 0";
                $st_stmt = $conn->prepare($staff_q);
                $st_stmt->bind_param("i", $institution_id);
                if ($st_stmt->execute()) {
                    $st_res = $st_stmt->get_result();
                    $q_stmt = $conn->prepare("INSERT INTO sms_queue (institution_id, phone_number, message, messaging_mode) VALUES (?, ?, ?, ?)");
                    while ($st = $st_res->fetch_assoc()) {
                        $inst_name = $institution['institution_name'] ?? 'Alert';
                        $short_msg = "$inst_name: $title\n" . substr($msg_body, 0, 100) . (strlen($msg_body) > 100 ? '...' : '');
                        $q_stmt->bind_param("isss", $institution_id, $st['phone'], $short_msg, $mode);
                        $q_stmt->execute();
                        $broadcast_count++;
                    }
                    $q_stmt->close();
                }
                $st_stmt->close();
            }

            if ($broadcast_count > 0) {
                $success_msg .= " Alert queued for $broadcast_count recipients.";
            }
        }

        return ['status' => 'success', 'message' => $success_msg];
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

        if ($r = $res->fetch_assoc()) {
            if (!empty($r['attachment_path'])) {
                $upload_dir = realpath(__DIR__ . '/../uploads/announcements');
                $targetFile = realpath(__DIR__ . '/../' . $r['attachment_path']);
                if ($upload_dir && $targetFile && strpos($targetFile, $upload_dir) === 0 && file_exists($targetFile)) {
                    @unlink($targetFile);
                }
            }
            $ann_title = $r['title'] ?? 'Unknown';
        } else {
            $qs->close();
            return ['status' => 'error', 'message' => 'Announcement not found.'];
        }
        $qs->close();

        $stmt = $conn->prepare("DELETE FROM announcements WHERE id=? AND institution_id=?");
        $stmt->bind_param("ii", $id, $institution_id);
        if ($stmt->execute()) {
            (new StudentNotificationService($conn, $institution_id))->deleteBySource('announcement', $id);
            logAdminAction($conn, $institution_id, $user_email, "ANNOUNCEMENT_DELETE", "Deleted announcement: $ann_title (ID: $id)");
            $stmt->close();
            return ['status' => 'success', 'message' => 'Announcement archived/deleted.'];
        }
        $stmt->close();
        return ['status' => 'error', 'message' => 'Failed to delete announcement.'];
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

            $studentStmt = $conn->prepare('SELECT class_name FROM students WHERE id = ? AND institution_id = ?');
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
            ");
            if (!$stmt) {
                http_response_code(500);
                exit('Database error');
            }
            $stmt->bind_param('iis', $id, $institutionId, $student['class_name']);
        } else {
            if (!checkPermission('announcements')) {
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
