<?php

require_once __DIR__ . '/../../connection/db_config.php';

function fail(string $message): void {
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function cleanup(mysqli $conn, int $institutionId, string $prefix): void {
    $like = $prefix . '%';
    $stmt = $conn->prepare('
        DELETE d FROM reg_submission_data d
        JOIN reg_submissions s ON s.id = d.submission_id
        JOIN academic_sessions sess ON sess.id = s.session_id
        WHERE sess.institution_id = ? AND s.reference_id LIKE ?
    ');
    if ($stmt) {
        $stmt->bind_param('is', $institutionId, $like);
        $stmt->execute();
        $stmt->close();
    }

    $stmt = $conn->prepare('
        DELETE s FROM reg_submissions s
        JOIN academic_sessions sess ON sess.id = s.session_id
        WHERE sess.institution_id = ? AND s.reference_id LIKE ?
    ');
    if ($stmt) {
        $stmt->bind_param('is', $institutionId, $like);
        $stmt->execute();
        $stmt->close();
    }
}

$action = $argv[1] ?? 'setup';
$adminEmail = $argv[2] ?? '';
$prefix = $argv[3] ?? 'E2E_TEST_ADM_';

if ($adminEmail === '') {
    fail('Missing admin email argument.');
}

$stmt = $conn->prepare('SELECT institution_id FROM users WHERE email = ? LIMIT 1');
$stmt->bind_param('s', $adminEmail);
$stmt->execute();
$adminUser = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$adminUser) {
    fail('Could not find admin user for email: ' . $adminEmail);
}

$institutionId = (int)$adminUser['institution_id'];

if ($action === 'cleanup') {
    cleanup($conn, $institutionId, $prefix);
    echo json_encode(['cleaned' => true]) . PHP_EOL;
    exit(0);
}

cleanup($conn, $institutionId, $prefix);

$sessStmt = $conn->prepare('SELECT id FROM academic_sessions WHERE institution_id = ? ORDER BY is_active DESC, id DESC LIMIT 1');
$sessStmt->bind_param('i', $institutionId);
$sessStmt->execute();
$session = $sessStmt->get_result()->fetch_assoc();
$sessStmt->close();

if (!$session) {
    fail('No active academic session found for institution: ' . $institutionId);
}

$sessionId = (int)$session['id'];

// Fetch first technology
$techStmt = $conn->prepare('SELECT t.id, t.dept_id FROM technologies t JOIN departments d ON t.dept_id = d.id WHERE d.institution_id = ? LIMIT 1');
$techStmt->bind_param('i', $institutionId);
$techStmt->execute();
$tech = $techStmt->get_result()->fetch_assoc();
$techStmt->close();

$techId = $tech ? (int)$tech['id'] : null;

// 1. Pending Submission
$cleanPrefix = 'ADM-' . substr(preg_replace('/[^A-Za-z0-9]/', '', $prefix), 0, 10);
$pendingRef = $cleanPrefix . '-P';
$stmt = $conn->prepare('INSERT INTO reg_submissions (session_id, reference_id, status, document_status, technology_id) VALUES (?, ?, "pending", "pending", ?)');
$stmt->bind_param('isi', $sessionId, $pendingRef, $techId);
if (!$stmt->execute()) {
    fail('Failed to insert pending submission: ' . $stmt->error);
}
$subPendingId = (int)$stmt->insert_id;
$stmt->close();

$stmt = $conn->prepare('INSERT INTO reg_submission_data (submission_id, field_name, field_value) VALUES (?, "full_name", ?)');
$name1 = 'Pending Applicant ' . $cleanPrefix;
$stmt->bind_param('is', $subPendingId, $name1);
$stmt->execute();
$stmt->close();

// 2. Approved Submission
$approvedRef = $cleanPrefix . '-A';
$stmt = $conn->prepare('INSERT INTO reg_submissions (session_id, reference_id, status, document_status, technology_id) VALUES (?, ?, "approved", "verified", ?)');
$stmt->bind_param('isi', $sessionId, $approvedRef, $techId);
if (!$stmt->execute()) {
    fail('Failed to insert approved submission: ' . $stmt->error);
}
$subApprovedId = (int)$stmt->insert_id;
$stmt->close();

$stmt = $conn->prepare('INSERT INTO reg_submission_data (submission_id, field_name, field_value) VALUES (?, "full_name", ?)');
$name2 = 'Approved Applicant ' . $prefix;
$stmt->bind_param('is', $subApprovedId, $name2);
$stmt->execute();
$stmt->close();

echo json_encode([
    'pendingRef' => $pendingRef,
    'approvedRef' => $approvedRef,
    'subPendingId' => $subPendingId,
    'subApprovedId' => $subApprovedId,
    'sessionId' => $sessionId,
]) . PHP_EOL;
