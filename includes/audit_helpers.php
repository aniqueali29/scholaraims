<?php
/**
 * Shared audit logging helper for controllers and domain services.
 */
require_once __DIR__ . '/AuditEventService.php';

function logAdminAction($conn, $institution_id, $email, $action, $details): bool {
    $canonical = false;
    try {
        $ip = getUserIP();
        $event = [
            'institution_id' => (int)$institution_id,
            'actor_email' => (string)$email,
            'action_code' => (string)$action,
            'details' => (string)$details,
            'ip_address' => $ip,
        ];
        if (in_array(strtolower(trim((string)$email)), ['system', 'system-cli', 'scheduler', 'worker'], true)) {
            $event['system_identity'] = strtolower(trim((string)$email));
        }
        $canonical = (new AuditEventService($conn))->record($event);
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
    return $canonical;
}
