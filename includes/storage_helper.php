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
    
    $stmt = $conn->prepare("SELECT file_path FROM homework WHERE institution_id = ? AND file_path IS NOT NULL AND file_path != ''");
    if ($stmt) {
        $stmt->bind_param("i", $institution_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $path = __DIR__ . '/../' . $row['file_path'];
            if (file_exists($path)) {
                $total_size += filesize($path);
            }
        }
        $stmt->close();
    }

    $stmt = $conn->prepare("SELECT hs.file_path FROM homework_submissions hs JOIN homework h ON hs.homework_id = h.id WHERE h.institution_id = ? AND hs.file_path IS NOT NULL AND hs.file_path != ''");
    if ($stmt) {
        $stmt->bind_param("i", $institution_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $path = __DIR__ . '/../' . $row['file_path'];
            if (file_exists($path)) {
                $total_size += filesize($path);
            }
        }
        $stmt->close();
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
