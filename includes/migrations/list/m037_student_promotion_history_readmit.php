<?php
/**
 * Migration: m037_student_promotion_history_readmit
 * Expand student_promotion_history action_type enum to include 'readmit'
 * ScholarAIMS Modular Architecture
 */

return function(mysqli $conn): bool {
    $colRes = $conn->query("SHOW COLUMNS FROM student_promotion_history LIKE 'action_type'");
    if (!$colRes) {
        return false;
    }
    $row = $colRes->fetch_assoc();
    if ($row && strpos($row['Type'], "'readmit'") === false) {
        if (!$conn->query("ALTER TABLE student_promotion_history MODIFY action_type ENUM('promote','graduate','demo','readmit') DEFAULT 'promote'")) {
            return false;
        }
    }
    return true;
};
