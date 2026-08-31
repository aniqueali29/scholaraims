<?php
/**
 * Shared audit logging helper for controllers and domain services.
 */
function logAdminAction($conn, $institution_id, $email, $action, $details) {
    try {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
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
