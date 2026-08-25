<?php

function resolveRegistrationInstitution(mysqli $conn): ?array {
    $sessionInstId = (int)($_SESSION['institution_id'] ?? 0);
    $configuredInstId = (int)($_ENV['REGISTRATION_INSTITUTION_ID'] ?? getenv('REGISTRATION_INSTITUTION_ID') ?: 0);
    $instId = $sessionInstId > 0 ? $sessionInstId : $configuredInstId;

    if ($instId > 0) {
        $stmt = $conn->prepare("SELECT * FROM institutions WHERE id = ? LIMIT 1");
        $stmt->bind_param("i", $instId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    $host = strtolower(preg_replace('/^www\./', '', $_SERVER['HTTP_HOST'] ?? ''));
    $host = preg_replace('/:\d+$/', '', $host);
    if ($host !== '' && $host !== 'localhost' && $host !== '127.0.0.1') {
        $like = '%' . $host . '%';
        $stmt = $conn->prepare("SELECT * FROM institutions WHERE website LIKE ? OR support_link LIKE ? ORDER BY id ASC LIMIT 2");
        $stmt->bind_param("ss", $like, $like);
        $stmt->execute();
        $result = $stmt->get_result();
        $rows = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        if (count($rows) === 1) {
            return $rows[0];
        }
    }

    $countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM institutions");
    $countStmt?->execute();
    $countRes = $countStmt ? $countStmt->get_result() : null;
    $total = (int)(($countRes ? $countRes->fetch_assoc() : [])['total'] ?? 0);
    $countStmt?->close();
    if ($total === 1) {
        $stmt = $conn->prepare("SELECT * FROM institutions LIMIT 1");
        $stmt?->execute();
        $res = $stmt ? $stmt->get_result() : null;
        $row = $res ? $res->fetch_assoc() : null;
        $stmt?->close();
        return $row ?: null;
    }

    return null;
}

function getRegistrationActiveSessionId(mysqli $conn, int $institutionId): int {
    $stmt = $conn->prepare("SELECT id FROM academic_sessions WHERE institution_id = ? AND is_active = 1 ORDER BY id DESC LIMIT 1");
    $stmt->bind_param("i", $institutionId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int)($row['id'] ?? 0);
}
