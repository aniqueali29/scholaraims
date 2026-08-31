<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/RegistrationPortalService.php';

function assertPublicRegistrationIsolation(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$institutionIds = [];
$sessionIds = [];
$submissionId = 0;
$exitCode = 0;

try {
    foreach (['one', 'two'] as $label) {
        $name = 'E2E_TEST Public Registration ' . $label . ' ' . $suffix;
        $email = 'e2e-public-registration-' . $label . '-' . strtolower($suffix) . '@example.invalid';
        $stmt = $conn->prepare("INSERT INTO institutions (institution_name, email, approval_status) VALUES (?, ?, 'approved')");
        $stmt->bind_param('ss', $name, $email);
        assertPublicRegistrationIsolation($stmt->execute(), 'Could not create test institution.');
        $institutionIds[] = (int)$stmt->insert_id;
        $stmt->close();

        $sessionName = 'E2E Public Registration ' . $label . ' ' . $suffix;
        $stmt = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)');
        $currentInstitutionId = $institutionIds[array_key_last($institutionIds)];
        $stmt->bind_param('iss', $currentInstitutionId, $sessionName, $sessionName);
        assertPublicRegistrationIsolation($stmt->execute(), 'Could not create test session.');
        $sessionIds[] = (int)$stmt->insert_id;
        $stmt->close();
    }

    $referenceId = 'REG-E2E-' . $suffix;
    $stmt = $conn->prepare("INSERT INTO reg_submissions (session_id, reference_id, status) VALUES (?, ?, 'approved')");
    $stmt->bind_param('is', $sessionIds[0], $referenceId);
    assertPublicRegistrationIsolation($stmt->execute(), 'Could not create test registration.');
    $submissionId = (int)$stmt->insert_id;
    $stmt->close();

    $status = RegistrationPortalService::checkApplicantStatus($conn, $referenceId, $institutionIds[0]);
    assertPublicRegistrationIsolation(($status['success'] ?? false) === true, 'Owner institution could not resolve its registration.');
    $foreignStatus = RegistrationPortalService::checkApplicantStatus($conn, $referenceId, $institutionIds[1]);
    assertPublicRegistrationIsolation(($foreignStatus['success'] ?? true) === false, 'Foreign institution resolved a registration reference.');

    $service = new RegistrationPortalService($conn);
    assertPublicRegistrationIsolation($service->getAdmitCardData($referenceId, $institutionIds[0]) !== null, 'Owner institution could not load its admit data.');
    assertPublicRegistrationIsolation($service->getAdmitCardData($referenceId, $institutionIds[1]) === null, 'Foreign institution loaded admit data.');

    echo "Public registration isolation checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    if ($submissionId > 0) {
        $stmt = $conn->prepare('DELETE FROM reg_submissions WHERE id = ?');
        $stmt->bind_param('i', $submissionId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($sessionIds as $sessionId) {
        $stmt = $conn->prepare('DELETE FROM academic_sessions WHERE id = ?');
        $stmt->bind_param('i', $sessionId);
        $stmt->execute();
        $stmt->close();
    }
    foreach ($institutionIds as $institutionId) {
        $stmt = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $stmt->close();
    }
}

exit($exitCode);
