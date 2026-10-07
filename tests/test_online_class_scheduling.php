<?php

require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/OnlineClassService.php';

function online_class_assert(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

$suffix = strtoupper(bin2hex(random_bytes(4)));
$ids = ['institution' => 0, 'session' => 0, 'department' => 0, 'technology' => 0, 'user' => 0, 'academic_class' => 0];
$exitCode = 0;

try {
    $name = 'E2E_TEST Online Classes ' . $suffix;
    $email = 'e2e-online-classes-' . strtolower($suffix) . '@example.invalid';
    $stmt = $conn->prepare('INSERT INTO institutions (institution_name, email) VALUES (?, ?)');
    $stmt->bind_param('ss', $name, $email);
    online_class_assert($stmt->execute(), 'Could not create test institution.');
    $ids['institution'] = (int)$stmt->insert_id;
    $stmt->close();

    $sessionName = 'E2E_TEST_SESSION_' . $suffix;
    $stmt = $conn->prepare('INSERT INTO academic_sessions (institution_id, name, session_name, is_active) VALUES (?, ?, ?, 1)');
    $stmt->bind_param('iss', $ids['institution'], $sessionName, $sessionName);
    online_class_assert($stmt->execute(), 'Could not create test session.');
    $ids['session'] = (int)$stmt->insert_id;
    $stmt->close();

    $departmentName = 'E2E_TEST Department ' . $suffix;
    $stmt = $conn->prepare('INSERT INTO departments (institution_id, name) VALUES (?, ?)');
    $stmt->bind_param('is', $ids['institution'], $departmentName);
    online_class_assert($stmt->execute(), 'Could not create test department.');
    $ids['department'] = (int)$stmt->insert_id;
    $stmt->close();

    $technologyName = 'E2E_TEST Program ' . $suffix;
    $stmt = $conn->prepare('INSERT INTO technologies (dept_id, name) VALUES (?, ?)');
    $stmt->bind_param('is', $ids['department'], $technologyName);
    online_class_assert($stmt->execute(), 'Could not create test program.');
    $ids['technology'] = (int)$stmt->insert_id;
    $stmt->close();

    $password = password_hash('E2E_TEST_not_used', PASSWORD_DEFAULT);
    $role = 'teacher';
    $stmt = $conn->prepare('INSERT INTO users (institution_id, name, email, password, role) VALUES (?, ?, ?, ?, ?)');
    $stmt->bind_param('issss', $ids['institution'], $name, $email, $password, $role);
    online_class_assert($stmt->execute(), 'Could not create test teacher.');
    $ids['user'] = (int)$stmt->insert_id;
    $stmt->close();

    $className = 'E2E_TEST_CLASS_' . $suffix;
    $stmt = $conn->prepare('INSERT INTO academic_classes (institution_id, class_name, academic_year_no, sequence_no, is_active) VALUES (?, ?, 1, 1, 1)');
    $stmt->bind_param('is', $ids['institution'], $className);
    online_class_assert($stmt->execute(), 'Could not create test academic class: ' . $stmt->error);
    $ids['academic_class'] = (int)$stmt->insert_id;
    $stmt->close();

    $section = 'A';
    $rollNo = 'E2E_' . $suffix;
    $studentName = 'E2E_TEST Student ' . $suffix;
    $stmt = $conn->prepare("INSERT INTO students (institution_id, session_id, technology_id, department_id, academic_class_id, roll_no, name, class_name, section, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')");
    $stmt->bind_param('iiiiissss', $ids['institution'], $ids['session'], $ids['technology'], $ids['department'], $ids['academic_class'], $rollNo, $studentName, $className, $section);
    online_class_assert($stmt->execute(), 'Could not create test student: ' . $stmt->error);
    $stmt->close();

    $service = new OnlineClassService($conn, $ids['institution'], $ids['session'], $ids['user']);
    $audience = [
        'class_name' => $className,
        'section' => $section,
        'dept_tech' => $ids['department'] . '_' . $ids['technology']
    ];
    $preview = $service->getAudiencePreview($audience, [$ids['technology']], true);
    online_class_assert(($preview['success'] ?? false) && (int)$preview['count'] === 1, 'Audience preview did not return the test student.');

    $start = new DateTimeImmutable('+370 days 10:00');
    $payload = $audience + [
        'title' => 'E2E_TEST Live Class ' . $suffix,
        'platform' => 'zoom',
        'meeting_url' => 'https://example.invalid/e2e-test',
        'class_date' => $start->format('Y-m-d'),
        'start_time' => $start->format('H:i'),
        'duration_minutes' => 60
    ];
    $created = $service->scheduleOnlineClass($payload, [$ids['technology']], true);
    online_class_assert(($created['success'] ?? false) === true, 'Valid online class failed: ' . ($created['message'] ?? 'Unknown error'));

    $overlap = $service->scheduleOnlineClass($payload, [$ids['technology']], true);
    online_class_assert(($overlap['success'] ?? true) === false, 'Overlapping online class was accepted.');

    $past = $payload;
    $past['class_date'] = date('Y-m-d', strtotime('-1 day'));
    $pastResult = $service->scheduleOnlineClass($past, [$ids['technology']], true);
    online_class_assert(($pastResult['success'] ?? true) === false, 'Past online class was accepted.');

    $unauthorized = $service->getAudiencePreview($audience, [], true);
    online_class_assert(($unauthorized['success'] ?? true) === false, 'Restricted user scheduled outside assigned programs.');

    $deleted = $service->deleteOnlineClass((int)$created['id']);
    online_class_assert(($deleted['success'] ?? false) === true, 'Scheduled online class could not be deleted.');
    $auditStmt = $conn->prepare("SELECT action_code FROM audit_events WHERE institution_id = ? AND target_type = 'online_class' AND target_id = ? ORDER BY id");
    $targetId = (string)$created['id'];
    $auditStmt->bind_param('is', $ids['institution'], $targetId);
    $auditStmt->execute();
    $auditActions = array_column($auditStmt->get_result()->fetch_all(MYSQLI_ASSOC), 'action_code');
    $auditStmt->close();
    online_class_assert($auditActions === ['ONLINE_CLASS_CREATED', 'ONLINE_CLASS_DELETED'], 'Online class create/delete audit evidence is incomplete.');

    echo "Online class scheduling checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: {$e->getMessage()}\n");
    $exitCode = 1;
} finally {
    if ($ids['institution'] > 0) {
        foreach (['audit_events', 'online_classes', 'students'] as $table) {
            $stmt = $conn->prepare("DELETE FROM {$table} WHERE institution_id = ?");
            $stmt->bind_param('i', $ids['institution']);
            $stmt->execute();
            $stmt->close();
        }
    }
    if ($ids['user'] > 0) {
        $stmt = $conn->prepare('DELETE FROM users WHERE id = ?');
        $stmt->bind_param('i', $ids['user']);
        $stmt->execute();
        $stmt->close();
    }
    if ($ids['technology'] > 0) {
        $stmt = $conn->prepare('DELETE FROM technologies WHERE id = ?');
        $stmt->bind_param('i', $ids['technology']);
        $stmt->execute();
        $stmt->close();
    }
    if ($ids['academic_class'] > 0) {
        $stmt = $conn->prepare('DELETE FROM academic_classes WHERE id = ?');
        $stmt->bind_param('i', $ids['academic_class']);
        $stmt->execute();
        $stmt->close();
    }
    if ($ids['department'] > 0) {
        $stmt = $conn->prepare('DELETE FROM departments WHERE id = ?');
        $stmt->bind_param('i', $ids['department']);
        $stmt->execute();
        $stmt->close();
    }
    if ($ids['session'] > 0) {
        $stmt = $conn->prepare('DELETE FROM academic_sessions WHERE id = ?');
        $stmt->bind_param('i', $ids['session']);
        $stmt->execute();
        $stmt->close();
    }
    if ($ids['institution'] > 0) {
        $stmt = $conn->prepare('DELETE FROM institutions WHERE id = ?');
        $stmt->bind_param('i', $ids['institution']);
        $stmt->execute();
        $stmt->close();
    }
}

exit($exitCode);
