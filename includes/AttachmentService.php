<?php
/**
 * AttachmentService - File Attachment & Security Service Layer
 * ScholarAIMS ERP Architectural Modularization
 */

if (!defined('SCHOLARAIMS_ROOT')) {
    define('SCHOLARAIMS_ROOT', dirname(__DIR__));
}

class AttachmentService {
    /**
     * Verify if a requested attachment file belongs to the tenant institution
     */
    public static function verifyAttachmentAccess(mysqli $conn, int $inst_id, string $filename, int $userId = 0, string $role = ''): bool {
        $whitelist = ['default_staff.png', 'placeholder.png', 'student_default.png'];
        if (in_array($filename, $whitelist, true)) {
            return true;
        }

        if (strtolower($role) === 'student') {
            if ($userId <= 0) {
                return false;
            }

            $studentStmt = $conn->prepare(
                "SELECT 1
                 FROM students s
                 JOIN users u ON s.username = u.username AND u.institution_id = s.institution_id
                 WHERE s.institution_id = ? AND s.student_image = ? AND u.id = ?
                 LIMIT 1"
            );
            if (!$studentStmt) {
                return false;
            }
            $studentStmt->bind_param('isi', $inst_id, $filename, $userId);
            $studentStmt->execute();
            $hasAccess = $studentStmt->get_result()->num_rows === 1;
            $studentStmt->close();
            return $hasAccess;
        }

        $stmt = $conn->prepare("
            SELECT 1 FROM (
                SELECT s.id 
                FROM reg_submissions s 
                JOIN academic_sessions sess ON s.session_id = sess.id 
                LEFT JOIN reg_submission_data d ON s.id = d.submission_id AND d.field_value = ?
                WHERE sess.institution_id = ? 
                AND (d.field_value IS NOT NULL OR s.payment_proof = ?)
            UNION
                SELECT id 
                FROM students 
                WHERE institution_id = ? AND student_image = ?
            UNION
                SELECT id
                FROM users
                WHERE institution_id = ? AND (profile_photo = ? OR profile_photo = CONCAT('uploads/avatars/', ?) OR profile_photo = CONCAT('uploads/', ?))
            ) as auth_check LIMIT 1
        ");
        if (!$stmt) return false;

        $stmt->bind_param("sisisisss", $filename, $inst_id, $filename, $inst_id, $filename, $inst_id, $filename, $filename, $filename);
        $stmt->execute();
        $result = $stmt->get_result();
        $hasAccess = ($result && $result->num_rows > 0);
        $stmt->close();

        return $hasAccess;
    }

    /**
     * Resolve secure physical file path
     */
    public static function resolveFilePath(string $filename, string $basePrefix = ''): ?string {
        $filename = basename(trim($filename));
        if ($filename === '' || $filename === '.' || $filename === '..') {
            return null;
        }

        $root = defined('SCHOLARAIMS_ROOT') ? rtrim(SCHOLARAIMS_ROOT, '/\\') . '/' : realpath(__DIR__ . '/../') . '/';
        
        $candidates = [
            $root . "uploads/avatars/" . $filename,
            $root . "uploads/student_images/" . $filename,
            $root . "uploads/registration/payment_proofs/" . $filename,
            $root . "uploads/registration/legacy/" . $filename,
            $root . "uploads/registration/" . $filename,
            $root . "storage/registration_uploads/" . $filename,
            $root . "uploads/" . $filename,
        ];

        foreach ($candidates as $cand) {
            if (file_exists($cand) && is_file($cand)) {
                return $cand;
            }
        }
        
        // Fallback for custom relative base prefixes if provided
        if (!empty($basePrefix) && $basePrefix !== '../../') {
            $prefix = rtrim($basePrefix, '/\\') . '/';
            foreach (['uploads/avatars/', 'uploads/student_images/', 'uploads/registration/payment_proofs/', 'uploads/registration/legacy/', 'uploads/registration/', 'storage/registration_uploads/', 'uploads/', 'registration-portal/uploads/'] as $dir) {
                if (file_exists($prefix . $dir . $filename)) {
                    return $prefix . $dir . $filename;
                }
            }
        }

        return null;
    }

    /**
     * Send secure HTTP headers and stream file attachment to output stream
     */
    public static function serveAttachment(string $filepath, string $filename): void {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $filepath);
        finfo_close($finfo);

        if (!$mimeType || $mimeType === 'application/octet-stream') {
            $ext = strtolower(pathinfo($filepath, PATHINFO_EXTENSION));
            $mime_map = [
                'pdf' => 'application/pdf',
                'jpg' => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'png' => 'image/png',
                'gif' => 'image/gif',
                'webp'=> 'image/webp',
                'doc' => 'application/msword',
                'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
            ];
            if (isset($mime_map[$ext])) {
                $mimeType = $mime_map[$ext];
            }
        }

        $inlineTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        $disposition = in_array($mimeType, $inlineTypes, true) ? 'inline' : 'attachment';
        $safeFilename = preg_replace('/[^\w.\-]/', '_', $filename);

        header("Content-Type: " . $mimeType);
        header("X-Content-Type-Options: nosniff");
        header("Content-Disposition: " . $disposition . "; filename=\"" . $safeFilename . "\"");
        header("Content-Length: " . filesize($filepath));
        header("Cache-Control: private, max-age=86400, immutable");

        readfile($filepath);
        exit;
    }
}
