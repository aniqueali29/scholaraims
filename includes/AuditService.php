<?php
/**
 * ScholarAIMS - Audit Logs & Security Trails Service
 * Handles fetching, filtering, and statistical analysis for Admin Logs,
 * User Activity Trails, and Login Security Attempts.
 */

require_once(__DIR__ . '/app_context.php');

class AuditService {

    /**
     * Pre-fetch KPI statistics for audit overview.
     */
    public static function getStats(mysqli $conn, int $institution_id): array {
        $stats = [
            'admin_today'    => 0,
            'activity_today' => 0,
            'logins_today'   => 0,
            'login_failures' => 0
        ];

        // Admin logs today
        $stmt1 = $conn->prepare("SELECT COUNT(*) as c FROM admin_logs WHERE institution_id = ? AND DATE(created_at) = CURDATE()");
        $stmt1->bind_param("i", $institution_id);
        $stmt1->execute();
        $stats['admin_today'] = (int)($stmt1->get_result()->fetch_assoc()['c'] ?? 0);
        $stmt1->close();

        // User activity today
        $stmt2 = $conn->prepare("SELECT COUNT(*) as c FROM activity_logs al JOIN users u ON al.user_email = u.email COLLATE utf8mb4_general_ci WHERE u.institution_id = ? AND DATE(al.created_at) = CURDATE()");
        $stmt2->bind_param("i", $institution_id);
        $stmt2->execute();
        $stats['activity_today'] = (int)($stmt2->get_result()->fetch_assoc()['c'] ?? 0);
        $stmt2->close();

        // Login history today
        $stmt3 = $conn->prepare("SELECT 
            SUM(CASE WHEN DATE(attempt_time) = CURDATE() THEN 1 ELSE 0 END) as logins_today,
            SUM(CASE WHEN status = 'failure' AND DATE(attempt_time) = CURDATE() THEN 1 ELSE 0 END) as login_failures
        FROM login_attempts la 
        JOIN users u ON la.email = u.email COLLATE utf8mb4_general_ci 
        WHERE u.institution_id = ?");
        $stmt3->bind_param("i", $institution_id);
        $stmt3->execute();
        $res3 = $stmt3->get_result()->fetch_assoc();
        $stats['logins_today']   = (int)($res3['logins_today'] ?? 0);
        $stats['login_failures'] = (int)($res3['login_failures'] ?? 0);
        $stmt3->close();

        return $stats;
    }

    /**
     * Fetch filtered and paginated audit records for a given tab.
     */
    public static function getAuditData(
        mysqli $conn, 
        int $institution_id, 
        string $tab = 'admin', 
        string $search = '', 
        string $action_filter = '', 
        int $page = 1, 
        int $limit = 20
    ): array {
        if (!in_array($tab, ['admin', 'activity', 'login'], true)) {
            $tab = 'admin';
        }

        $page   = max(1, $page);
        $limit  = max(5, min(100, $limit));
        $offset = ($page - 1) * $limit;

        $available_actions = [];
        $logs = [];
        $total_records = 0;

        if ($tab === 'admin') {
            $sql = "FROM admin_logs al 
                    LEFT JOIN users u ON al.admin_email = u.email AND u.institution_id = al.institution_id
                    WHERE al.institution_id = ?";
            $params = [$institution_id];
            $types = "i";

            if ($search !== '') {
                $sql .= " AND (al.admin_email LIKE ? OR al.details LIKE ? OR al.action LIKE ?)";
                $s_term = "%$search%";
                $params[] = $s_term;
                $params[] = $s_term;
                $params[] = $s_term;
                $types .= "sss";
            }

            // Distinct actions for dropdown
            $act_stmt = $conn->prepare("SELECT DISTINCT action FROM admin_logs WHERE institution_id = ? ORDER BY action");
            $act_stmt->bind_param("i", $institution_id);
            $act_stmt->execute();
            $act_res = $act_stmt->get_result();
            while ($r = $act_res->fetch_assoc()) {
                if (!empty($r['action'])) $available_actions[] = $r['action'];
            }
            $act_stmt->close();

            if ($action_filter !== '' && in_array($action_filter, $available_actions, true)) {
                $sql .= " AND al.action = ?";
                $params[] = $action_filter;
                $types .= "s";
            }

            // Count
            $count_stmt = $conn->prepare("SELECT COUNT(*) as total $sql");
            $count_stmt->bind_param($types, ...$params);
            $count_stmt->execute();
            $total_records = (int)($count_stmt->get_result()->fetch_assoc()['total'] ?? 0);
            $count_stmt->close();

            // Data
            $data_stmt = $conn->prepare("SELECT al.id, al.institution_id, al.admin_email, al.action, al.details, al.ip_address, al.created_at, u.name as admin_name $sql ORDER BY al.created_at DESC LIMIT ? OFFSET ?");
            $types_limit = $types . "ii";
            $params_limit = array_merge($params, [$limit, $offset]);
            $data_stmt->bind_param($types_limit, ...$params_limit);
            $data_stmt->execute();
            $logs = $data_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $data_stmt->close();

        } elseif ($tab === 'activity') {
            $sql = "FROM activity_logs al 
                    JOIN users u ON al.user_email = u.email COLLATE utf8mb4_general_ci
                    WHERE u.institution_id = ?";
            $params = [$institution_id];
            $types = "i";

            if ($search !== '') {
                $sql .= " AND (al.user_email LIKE ? OR al.description LIKE ? OR al.action LIKE ?)";
                $s_term = "%$search%";
                $params[] = $s_term;
                $params[] = $s_term;
                $params[] = $s_term;
                $types .= "sss";
            }

            // Distinct actions
            $act_stmt = $conn->prepare("SELECT DISTINCT al.action FROM activity_logs al JOIN users u ON al.user_email = u.email COLLATE utf8mb4_general_ci WHERE u.institution_id = ? ORDER BY al.action");
            $act_stmt->bind_param("i", $institution_id);
            $act_stmt->execute();
            $act_res = $act_stmt->get_result();
            while ($r = $act_res->fetch_assoc()) {
                if (!empty($r['action'])) $available_actions[] = $r['action'];
            }
            $act_stmt->close();

            if ($action_filter !== '' && in_array($action_filter, $available_actions, true)) {
                $sql .= " AND al.action = ?";
                $params[] = $action_filter;
                $types .= "s";
            }

            // Count
            $count_stmt = $conn->prepare("SELECT COUNT(*) as total $sql");
            $count_stmt->bind_param($types, ...$params);
            $count_stmt->execute();
            $total_records = (int)($count_stmt->get_result()->fetch_assoc()['total'] ?? 0);
            $count_stmt->close();

            // Data
            $data_stmt = $conn->prepare("SELECT al.id, al.user_email, al.action, al.description, al.ip_address, al.created_at, u.name as user_name $sql ORDER BY al.created_at DESC LIMIT ? OFFSET ?");
            $types_limit = $types . "ii";
            $params_limit = array_merge($params, [$limit, $offset]);
            $data_stmt->bind_param($types_limit, ...$params_limit);
            $data_stmt->execute();
            $logs = $data_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $data_stmt->close();

        } else { // 'login'
            $sql = "FROM login_attempts la 
                    JOIN users u ON la.email = u.email COLLATE utf8mb4_general_ci 
                    WHERE u.institution_id = ?";
            $params = [$institution_id];
            $types = "i";

            if ($search !== '') {
                $sql .= " AND (la.email LIKE ? OR la.ip_address LIKE ? OR la.location LIKE ?)";
                $s_term = "%$search%";
                $params[] = $s_term;
                $params[] = $s_term;
                $params[] = $s_term;
                $types .= "sss";
            }

            $available_actions = ['success', 'failure'];

            if ($action_filter !== '' && in_array($action_filter, $available_actions, true)) {
                $sql .= " AND la.status = ?";
                $params[] = $action_filter;
                $types .= "s";
            }

            // Count
            $count_stmt = $conn->prepare("SELECT COUNT(*) as total $sql");
            $count_stmt->bind_param($types, ...$params);
            $count_stmt->execute();
            $total_records = (int)($count_stmt->get_result()->fetch_assoc()['total'] ?? 0);
            $count_stmt->close();

            // Data
            $data_stmt = $conn->prepare("SELECT la.id, la.email, la.status, la.ip_address, la.location, la.attempt_time as created_at, u.name as user_name $sql ORDER BY la.attempt_time DESC LIMIT ? OFFSET ?");
            $types_limit = $types . "ii";
            $params_limit = array_merge($params, [$limit, $offset]);
            $data_stmt->bind_param($types_limit, ...$params_limit);
            $data_stmt->execute();
            $logs = $data_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $data_stmt->close();
        }

        $total_pages = max(1, (int)ceil($total_records / $limit));

        return [
            'tab'               => $tab,
            'page'              => $page,
            'limit'             => $limit,
            'total_records'     => $total_records,
            'total_pages'       => $total_pages,
            'search'            => $search,
            'action_filter'     => $action_filter,
            'available_actions' => $available_actions,
            'logs'              => $logs,
            'stats'             => self::getStats($conn, $institution_id)
        ];
    }
}
