<?php
/**
 * Regenerate existing student usernames according to the current credential policy.
 *
 * Dry-run is the default. Execute mode requires --institution-id=<id> or --all-institutions.
 *
 * Usage:
 *   php tools/regenerate_existing_student_usernames.php --dry-run --institution-id=1
 *   php tools/regenerate_existing_student_usernames.php --execute --institution-id=1
 *   php tools/regenerate_existing_student_usernames.php --dry-run --all-institutions
 */

require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../connection/db_config.php';
require_once __DIR__ . '/../includes/StudentCredentialService.php';
require_once __DIR__ . '/../includes/audit_helpers.php';

$isExecute = in_array('--execute', $argv, true);
$allInstitutions = in_array('--all-institutions', $argv, true);
$institutionId = 0;

foreach ($argv as $arg) {
    if (str_starts_with($arg, '--institution-id=')) {
        $institutionId = (int)substr($arg, strlen('--institution-id='));
    }
}

if ($isExecute && !$allInstitutions && $institutionId <= 0) {
    fwrite(STDERR, "Execute mode requires --institution-id=<id> or --all-institutions.\n");
    exit(1);
}

$institutions = [];
if ($institutionId > 0) {
    $stmt = $conn->prepare("SELECT id, institution_name FROM institutions WHERE id = ? LIMIT 1");
    $stmt->bind_param('i', $institutionId);
    $stmt->execute();
    $institutions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} else {
    $res = $conn->query("SELECT id, institution_name FROM institutions ORDER BY id ASC");
    $institutions = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
}

if (!$institutions) {
    fwrite(STDERR, "No matching institution found.\n");
    exit(1);
}

echo "===============================================================================\n";
echo " ScholarAIMS - Existing Student Username Regenerator\n";
echo "===============================================================================\n";
echo "Mode: " . ($isExecute ? "EXECUTE" : "DRY-RUN") . "\n";
echo "Scope: " . ($institutionId > 0 ? "Institution {$institutionId}" : "All institutions") . "\n";
echo "Timestamp: " . date('Y-m-d H:i:s') . "\n\n";

$totalCandidates = 0;
$totalChanged = 0;
$totalSkipped = 0;
$totalErrors = 0;

foreach ($institutions as $institution) {
    $instId = (int)$institution['id'];
    $service = new StudentCredentialService($conn, $instId);
    $settings = $service->getSettings();
    $pattern = (string)($settings['username_pattern'] ?? '');

    if (!in_array($pattern, ['tech_short_year_roll', 'tech_full_year_roll'], true)) {
        echo "[SKIP] Institution {$instId} ({$institution['institution_name']}): username_pattern={$pattern}\n";
        $totalSkipped++;
        continue;
    }

    $userJoin = StudentCredentialService::getUserJoinClause();
    $sql = "
        SELECT s.id, s.roll_no, s.name, s.username, s.session_id, s.technology_id,
               sess.session_name, sess.name AS academic_session,
               t.code AS technology_code, t.name AS technology_name,
               u.id AS user_id, u.username AS user_username, u.role AS user_role
        FROM students s
        LEFT JOIN academic_sessions sess ON sess.id = s.session_id AND sess.institution_id = s.institution_id
        LEFT JOIN (technologies t JOIN departments td ON td.id = t.dept_id)
          ON t.id = s.technology_id AND td.institution_id = s.institution_id
        {$userJoin}
        WHERE s.institution_id = ?
        ORDER BY s.id ASC
    ";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        echo "[ERROR] Institution {$instId}: failed to prepare student query: {$conn->error}\n";
        $totalErrors++;
        continue;
    }
    $stmt->bind_param('i', $instId);
    $stmt->execute();
    $students = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $takenUsers = loadTakenUsernames($conn);
    $takenStudents = loadTakenStudentUsernames($conn, $instId);
    $changes = [];
    foreach ($students as $student) {
        $oldUsername = trim((string)($student['username'] ?? ''));
        if ($oldUsername !== '') {
            unset($takenStudents[strtolower($oldUsername)]);
            if (!empty($student['user_username']) && (string)$student['user_username'] === $oldUsername) {
                unset($takenUsers[strtolower($oldUsername)]);
            }
        }
        $newUsername = resolveUniqueStudentUsername($settings, $student, $takenUsers, $takenStudents);
        if ($newUsername === '' || $newUsername === $oldUsername) {
            if ($oldUsername !== '') {
                $takenStudents[strtolower($oldUsername)] = true;
                if (!empty($student['user_username']) && (string)$student['user_username'] === $oldUsername) {
                    $takenUsers[strtolower($oldUsername)] = true;
                }
            }
            continue;
        }
        $takenUsers[strtolower($newUsername)] = true;
        $takenStudents[strtolower($newUsername)] = true;

        $changes[] = [
            'student_id' => (int)$student['id'],
            'roll_no' => (string)$student['roll_no'],
            'name' => (string)$student['name'],
            'old_username' => $oldUsername,
            'new_username' => $newUsername,
            'user_id' => (int)($student['user_id'] ?? 0),
            'user_role' => (string)($student['user_role'] ?? ''),
        ];
    }

    $totalCandidates += count($changes);
    echo "\nInstitution {$instId} ({$institution['institution_name']}) | Pattern: {$pattern}\n";
    echo "Candidates: " . count($changes) . "\n";

    foreach (array_slice($changes, 0, 20) as $change) {
        echo sprintf(
            "  #%d %-18s %-24s -> %s\n",
            $change['student_id'],
            $change['roll_no'],
            $change['old_username'] !== '' ? $change['old_username'] : '(blank)',
            $change['new_username']
        );
    }
    if (count($changes) > 20) {
        echo "  ... " . (count($changes) - 20) . " more\n";
    }

    if (!$isExecute || !$changes) {
        continue;
    }

    $conn->begin_transaction();
    try {
        $studentUpdate = $conn->prepare("UPDATE students SET username = ? WHERE id = ? AND institution_id = ?");
        $userUpdate = $conn->prepare("UPDATE users SET username = ? WHERE id = ? AND institution_id = ? AND role = 'student'");
        if (!$studentUpdate || !$userUpdate) {
            throw new RuntimeException('Failed to prepare update statements.');
        }

        foreach ($changes as $change) {
            $studentUpdate->bind_param('sii', $change['new_username'], $change['student_id'], $instId);
            if (!$studentUpdate->execute()) {
                throw new RuntimeException("Failed updating student #{$change['student_id']}: {$studentUpdate->error}");
            }

            if ($change['user_id'] > 0 && $change['user_role'] === 'student') {
                $userUpdate->bind_param('sii', $change['new_username'], $change['user_id'], $instId);
                if (!$userUpdate->execute()) {
                    throw new RuntimeException("Failed updating user #{$change['user_id']}: {$userUpdate->error}");
                }
            }
        }

        $studentUpdate->close();
        $userUpdate->close();

        logAdminAction(
            $conn,
            $instId,
            'cli@scholaraims.local',
            'STUDENT_USERNAME_REGENERATION',
            'Regenerated ' . count($changes) . " existing student username(s) using pattern {$pattern}."
        );

        $conn->commit();
        $totalChanged += count($changes);
        echo "[DONE] Updated " . count($changes) . " username(s).\n";
    } catch (Throwable $e) {
        $conn->rollback();
        $totalErrors++;
        echo "[ERROR] Institution {$instId}: {$e->getMessage()}\n";
    }
}

echo "\nSummary\n";
echo "  Candidates: {$totalCandidates}\n";
echo "  Updated:    {$totalChanged}\n";
echo "  Skipped:    {$totalSkipped}\n";
echo "  Errors:     {$totalErrors}\n";

function resolveUniqueStudentUsername(array $settings, array $student, array $takenUsers, array $takenStudents): string {
    $base = buildUsernameBase($settings, $student);
    for ($attempt = 0; $attempt < 25; $attempt++) {
        $candidate = $attempt === 0 ? $base : $base . $attempt;
        $key = strtolower($candidate);
        if (empty($takenUsers[$key]) && empty($takenStudents[$key])) {
            return $candidate;
        }
    }

    return $base . substr(md5((string)($student['id'] ?? '0')), 0, 4);
}

function buildUsernameBase(array $settings, array $student): string {
    $pattern = (string)($settings['username_pattern'] ?? 'tech_short_year_roll');
    $rollNo = (string)($student['roll_no'] ?? '');
    $roll = strtoupper(preg_replace('/[^a-z0-9]/', '', strtolower(trim($rollNo))));

    if ($pattern === 'roll_only' && $roll !== '') {
        return strtolower($roll);
    }

    if ($pattern !== 'tech_full_year_roll' && $pattern !== 'tech_short_year_roll') {
        $prefix = strtolower(preg_replace('/[^a-z0-9_-]/', '', (string)($settings['username_prefix'] ?? 'std'))) ?: 'std';
        return $prefix . date('Y') . strtolower($roll);
    }

    $codeSource = (string)(($student['technology_code'] ?? '') ?: ($student['technology_name'] ?? 'GEN'));
    $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $codeSource)) ?: 'GEN';
    $sessionLabel = (string)(($student['session_name'] ?? '') ?: ($student['academic_session'] ?? ''));
    preg_match('/(?:19|20)\d{2}/', $sessionLabel, $m);
    $year = $m[0] ?? date('Y');
    if ($pattern === 'tech_short_year_roll') {
        $year = substr($year, -2);
    }

    return $code . $year . extractRollSerialForUsername($rollNo);
}

function extractRollSerialForUsername(string $rollNo): string {
    $rollNo = trim($rollNo);
    if (preg_match('/(\d+)\s*$/', $rollNo, $m)) {
        return $m[1];
    }

    $parts = preg_split('/[^A-Za-z0-9]+/', $rollNo, -1, PREG_SPLIT_NO_EMPTY);
    if (!empty($parts)) {
        return strtoupper((string)end($parts));
    }

    return '0';
}

function loadTakenUsernames(mysqli $conn): array {
    $taken = [];
    $res = $conn->query("SELECT username FROM users WHERE username IS NOT NULL AND username <> ''");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $taken[strtolower((string)$row['username'])] = true;
        }
    }
    return $taken;
}

function loadTakenStudentUsernames(mysqli $conn, int $institutionId): array {
    $taken = [];
    $stmt = $conn->prepare("SELECT username FROM students WHERE institution_id = ? AND username IS NOT NULL AND username <> ''");
    if (!$stmt) return $taken;
    $stmt->bind_param('i', $institutionId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $taken[strtolower((string)$row['username'])] = true;
    }
    $stmt->close();
    return $taken;
}
