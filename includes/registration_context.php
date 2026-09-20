<?php

function resolveRegistrationInstitution(mysqli $conn): ?array {
    $paramInstId = (int)($_GET['inst_id'] ?? $_GET['institution_id'] ?? 0);
    if ($paramInstId > 0) {
        $stmt = $conn->prepare("SELECT * FROM institutions WHERE id = ? AND approval_status = 'approved' LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("i", $paramInstId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                $_SESSION['registration_institution_id'] = (int)$row['id'];
                return $row;
            }
        }
    }

    $regSessionInstId = (int)($_SESSION['registration_institution_id'] ?? $_SESSION['institution_id'] ?? 0);
    $configuredInstId = (int)($_ENV['REGISTRATION_INSTITUTION_ID'] ?? getenv('REGISTRATION_INSTITUTION_ID') ?: 0);
    $instId = $regSessionInstId > 0 ? $regSessionInstId : $configuredInstId;

    if ($instId > 0) {
        $stmt = $conn->prepare("SELECT * FROM institutions WHERE id = ? AND approval_status = 'approved' LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("i", $instId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                return $row;
            }
        }
    }

    $host = strtolower(preg_replace('/^www\./', '', $_SERVER['HTTP_HOST'] ?? ''));
    $host = preg_replace('/:\d+$/', '', $host);
    if ($host !== '' && $host !== 'localhost' && $host !== '127.0.0.1') {
        $like = '%' . $host . '%';
        $stmt = $conn->prepare("SELECT * FROM institutions WHERE (website LIKE ? OR support_link LIKE ?) AND approval_status = 'approved' ORDER BY id ASC LIMIT 2");
        if ($stmt) {
            $stmt->bind_param("ss", $like, $like);
            $stmt->execute();
            $result = $stmt->get_result();
            $rows = $result->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            if (count($rows) === 1) {
                $_SESSION['registration_institution_id'] = (int)$rows[0]['id'];
                return $rows[0];
            }
        }
    }

    $countRes = $conn->query("SELECT COUNT(*) AS total FROM institutions WHERE approval_status = 'approved'");
    $total = (int)(($countRes ? $countRes->fetch_assoc() : [])['total'] ?? 0);
    if ($total === 1) {
        $res = $conn->query("SELECT * FROM institutions WHERE approval_status = 'approved' LIMIT 1");
        if ($res && ($row = $res->fetch_assoc())) {
            $_SESSION['registration_institution_id'] = (int)$row['id'];
            return $row;
        }
    }

    // Localhost / Development fallback when multiple tenants exist
    if ($host === 'localhost' || $host === '127.0.0.1' || $host === '') {
        $res = $conn->query("SELECT * FROM institutions WHERE approval_status = 'approved' ORDER BY id ASC LIMIT 1");
        if ($res && ($row = $res->fetch_assoc())) {
            $_SESSION['registration_institution_id'] = (int)$row['id'];
            return $row;
        }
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
