<?php

/** Staff previews always use the signed-in institution, never the public form selector. */
function requireRegistrationPreviewInstitution(mysqli $conn, string $permission): array {
    require_once __DIR__ . '/app_context.php';
    require_once __DIR__ . '/security.php';
    if (empty($_SESSION['user_id']) || empty($_SESSION['institution_id']) || ($_SESSION['role'] ?? '') === 'student') {
        http_response_code(403);
        exit('Unauthorized access to preview mode');
    }
    requireLogin();
    $institution = requireInstitutionApproval($conn);
    if ((int)$institution['id'] !== (int)$_SESSION['institution_id']
        || !checkPermission($permission)
        || ($permission === 'admit_card_builder' && !isModuleEnabled('admit_card_builder', $institution))) {
        http_response_code(403);
        exit('Unauthorized access to preview mode');
    }
    return $institution;
}

/** New applications and status lookups follow Online Admissions. Issued documents have separate verification. */
function resolveOnlineAdmissionInstitution(mysqli $conn): ?array {
    require_once __DIR__ . '/ModuleService.php';
    $institution = resolveRegistrationInstitution($conn);
    return $institution && in_array('registration', ModuleService::getEnabledModules($institution), true)
        ? $institution : null;
}

function resolveRegistrationInstitution(mysqli $conn): ?array {
    // An explicit or remembered campus must resolve before any form data is read.
    $selected = $_GET['inst_id'] ?? $_GET['institution_id'] ?? $_SESSION['registration_institution_id']
        ?? $_SESSION['institution_id'] ?? ($_ENV['REGISTRATION_INSTITUTION_ID'] ?? getenv('REGISTRATION_INSTITUTION_ID') ?: null);
    if ($selected !== null) {
        $instId = filter_var($selected, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$instId) return null;
        $stmt = $conn->prepare("SELECT * FROM institutions WHERE id = ? AND approval_status = 'approved' LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("i", $instId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                $_SESSION['registration_institution_id'] = (int)$row['id'];
                return $row;
            }
        }
        return null;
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

    // A default is unambiguous only for a single approved institution.
    $res = $conn->query("SELECT * FROM institutions WHERE approval_status = 'approved' LIMIT 2");
    if ($res && $res->num_rows === 1 && ($row = $res->fetch_assoc())) {
        $_SESSION['registration_institution_id'] = (int)$row['id'];
        return $row;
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
