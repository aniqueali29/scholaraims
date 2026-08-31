<?php
/**
 * Storage Helper Functions
 * Handles storage limit calculations and checks based on institution plans.
 */

/**
 * Calculate total storage used by an institution.
 * Sums up files from 'homework' and 'homework_submissions'.
 * 
 * @param mysqli $conn Database connection
 * @param int $institution_id Institution ID
 * @return int Total size in bytes
 */
function getInstitutionStorageUsage($conn, $institution_id) {
    if (!$institution_id) return 0;
    
    $total_size = 0;
    $baseDir = dirname(__DIR__);
    $countedFiles = [];

    $addFile = function(?string $path) use (&$total_size, &$countedFiles) {
        if (empty($path)) return;
        $real = realpath($path);
        if ($real && is_file($real) && !isset($countedFiles[$real])) {
            $countedFiles[$real] = true;
            $total_size += filesize($real);
        }
    };

    // 1. Homework files
    $stmt = $conn->prepare("SELECT file_path FROM homework WHERE institution_id = ? AND file_path IS NOT NULL AND file_path != ''");
    if ($stmt) {
        $stmt->bind_param("i", $institution_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $addFile($baseDir . '/' . ltrim($row['file_path'], '/'));
        }
        $stmt->close();
    }

    // 2. Homework submissions
    $stmt = $conn->prepare("SELECT hs.file_path FROM homework_submissions hs JOIN homework h ON hs.homework_id = h.id WHERE h.institution_id = ? AND hs.file_path IS NOT NULL AND hs.file_path != ''");
    if ($stmt) {
        $stmt->bind_param("i", $institution_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $addFile($baseDir . '/' . ltrim($row['file_path'], '/'));
        }
        $stmt->close();
    }

    // 3. Institutional branding files
    $stmt = $conn->prepare("SELECT logo_path, logo_small_path, favicon_path, voucher_logo_url FROM institutions WHERE id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $institution_id);
        $stmt->execute();
        if ($row = $stmt->get_result()->fetch_assoc()) {
            foreach (['logo_path', 'logo_small_path', 'favicon_path', 'voucher_logo_url'] as $k) {
                if (!empty($row[$k])) {
                    $addFile($baseDir . '/' . ltrim($row[$k], '/'));
                }
            }
        }
        $stmt->close();
    }

    // 4. Registration documents & uploads
    try {
        $reg_stmt = $conn->prepare("
            SELECT rsd.field_value 
            FROM reg_submission_data rsd
            JOIN reg_submissions rs ON rsd.submission_id = rs.id
            JOIN academic_sessions s ON rs.session_id = s.id
            WHERE s.institution_id = ?
        ");
        if ($reg_stmt) {
            $reg_stmt->bind_param("i", $institution_id);
            $reg_stmt->execute();
            $reg_res = $reg_stmt->get_result();
            while ($row = $reg_res->fetch_assoc()) {
                $val = trim((string)$row['field_value']);
                if ($val !== '') {
                    $addFile($baseDir . '/uploads/registration/payment_proofs/' . basename($val));
                    $addFile($baseDir . '/uploads/registration/legacy/' . basename($val));
                    $addFile($baseDir . '/storage/registration_uploads/' . basename($val));
                    $addFile($baseDir . '/' . ltrim($val, '/'));
                }
            }
            $reg_stmt->close();
        }

        $proof_stmt = $conn->prepare("
            SELECT rs.payment_proof 
            FROM reg_submissions rs
            JOIN academic_sessions s ON rs.session_id = s.id
            WHERE s.institution_id = ? AND rs.payment_proof IS NOT NULL AND rs.payment_proof != ''
        ");
        if ($proof_stmt) {
            $proof_stmt->bind_param("i", $institution_id);
            $proof_stmt->execute();
            $proof_res = $proof_stmt->get_result();
            while ($row = $proof_res->fetch_assoc()) {
                $addFile($baseDir . '/' . ltrim($row['payment_proof'], '/'));
            }
            $proof_stmt->close();
        }
    } catch (Throwable $e) {
        // Fail-soft if registration tables are absent
    }

    // 5. Student profile photos
    try {
        $st_stmt = $conn->prepare("SELECT student_image FROM students WHERE institution_id = ? AND student_image IS NOT NULL AND student_image != '' AND student_image != 'student_default.png'");
        if ($st_stmt) {
            $st_stmt->bind_param("i", $institution_id);
            $st_stmt->execute();
            $st_res = $st_stmt->get_result();
            while ($row = $st_res->fetch_assoc()) {
                $img = trim((string)$row['student_image']);
                $addFile($baseDir . '/' . ltrim($img, '/'));
                $addFile($baseDir . '/uploads/student_images/' . basename($img));
            }
            $st_stmt->close();
        }
    } catch (Throwable $e) {
        // Fail-soft
    }

    return $total_size;
}

function getStorageLimit($plan) {
    // Ported to Standalone: All storage limits removed.
    return 100 * 1024 * 1024 * 1024; // 100 GB
}

/**
 * Check if adding a new file exceeds the storage quota.
 * 
 * @param mysqli $conn
 * @param int $institution_id
 * @param int $new_file_size Size of the new file in bytes
 * @param string|null $plan_override Optional plan name override
 * @return array ['allowed' => bool, 'message' => string]
 */
function checkStorageQuota($conn, $institution_id, $new_file_size, $plan_override = null) {
    // Ported to Standalone: All storage limitations removed.
    return ['allowed' => true, 'message' => ''];
}
?>
