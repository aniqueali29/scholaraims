<?php
/**
 * Cleanup duplicate admission rows created from long FoxPro roll numbers.
 *
 * Keeps the clean roll row (e.g. 25-SWT-10), backs up all affected rows,
 * merges the current status from the long roll row, repoints child records,
 * and removes the long duplicate admission row.
 */

declare(strict_types=1);

require_once __DIR__ . '/../connection/db_config.php';

$apply = in_array('--apply', $argv, true);
$institutionId = 1;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--institution=')) {
        $institutionId = max(1, (int)substr($arg, strlen('--institution=')));
    }
}

$batch = 'legacy_roll_cleanup_' . date('Ymd_His');
$backupTable = '_backup_legacy_roll_admission_duplicates_20260928';
$cleanRollRegex = '/^\d{2}-[A-Z]{2,5}-\d+$/';
$currentPriority = ['active' => 4, 'pending_confirmation' => 3, 'pending_payment' => 2, 'completed' => 1];

function q(mysqli $conn, string $sql): mysqli_result|bool {
    $res = $conn->query($sql);
    if ($res === false) {
        throw new RuntimeException($conn->error);
    }
    return $res;
}

q($conn, "
    CREATE TABLE IF NOT EXISTS {$backupTable} LIKE student_admissions
");
q($conn, "
    ALTER TABLE {$backupTable}
    ADD COLUMN IF NOT EXISTS cleanup_batch VARCHAR(80) NULL,
    ADD COLUMN IF NOT EXISTS cleanup_action VARCHAR(40) NULL,
    ADD COLUMN IF NOT EXISTS original_admission_id INT NULL
");

$groupsSql = "
    SELECT sa.student_id, sa.academic_session_id
    FROM student_admissions sa
    JOIN academic_sessions sess
      ON sess.id = sa.academic_session_id
     AND sess.institution_id = sa.institution_id
    WHERE sa.institution_id = ?
      AND (sess.start_date >= '2017-01-01'
           OR sess.name REGEXP '20(17|18|19|20|21|22|23|24|25|26|27)')
    GROUP BY sa.student_id, sa.academic_session_id
    HAVING COUNT(*) > 1
";
$stmt = $conn->prepare($groupsSql);
if (!$stmt) {
    throw new RuntimeException($conn->error);
}
$stmt->bind_param('i', $institutionId);
$stmt->execute();
$groups = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$planned = [];
$rowStmt = $conn->prepare("
    SELECT *
    FROM student_admissions
    WHERE institution_id = ?
      AND student_id = ?
      AND academic_session_id = ?
    ORDER BY id ASC
");
if (!$rowStmt) {
    throw new RuntimeException($conn->error);
}

foreach ($groups as $group) {
    $studentId = (int)$group['student_id'];
    $sessionId = (int)$group['academic_session_id'];
    $rowStmt->bind_param('iii', $institutionId, $studentId, $sessionId);
    $rowStmt->execute();
    $rows = $rowStmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $cleanRows = [];
    $longRows = [];
    foreach ($rows as $row) {
        $roll = strtoupper(trim((string)$row['roll_number']));
        if (preg_match($cleanRollRegex, $roll)) {
            $cleanRows[] = $row;
        } else {
            $longRows[] = $row;
        }
    }
    if (!$cleanRows || !$longRows) {
        continue;
    }

    usort($cleanRows, static function (array $a, array $b) use ($currentPriority): int {
        $pa = $currentPriority[(string)$a['status']] ?? 0;
        $pb = $currentPriority[(string)$b['status']] ?? 0;
        return $pb <=> $pa ?: ((int)$a['id'] <=> (int)$b['id']);
    });
    usort($longRows, static function (array $a, array $b) use ($currentPriority): int {
        $pa = $currentPriority[(string)$a['status']] ?? 0;
        $pb = $currentPriority[(string)$b['status']] ?? 0;
        return $pb <=> $pa ?: ((int)$a['id'] <=> (int)$b['id']);
    });

    $keep = $cleanRows[0];
    $source = $longRows[0];
    foreach (array_merge($cleanRows, $longRows) as $candidate) {
        $pc = $currentPriority[(string)$candidate['status']] ?? 0;
        $ps = $currentPriority[(string)$source['status']] ?? 0;
        if ($pc > $ps || ($pc === $ps && (int)$candidate['id'] > (int)$source['id'])) {
            $source = $candidate;
        }
    }

    $deleteRows = array_values(array_filter($rows, static fn(array $row): bool => (int)$row['id'] !== (int)$keep['id']));
    $planned[] = [
        'student_id' => $studentId,
        'session_id' => $sessionId,
        'keep_id' => (int)$keep['id'],
        'keep_roll' => (string)$keep['roll_number'],
        'source_id' => (int)$source['id'],
        'source_status' => (string)$source['status'],
        'delete_ids' => array_map(static fn(array $row): int => (int)$row['id'], $deleteRows),
    ];
}
$rowStmt->close();

echo "Institution: {$institutionId}\n";
echo "Mode: " . ($apply ? 'APPLY' : 'DRY RUN') . "\n";
echo "Cleanup groups: " . count($planned) . "\n";
echo "Rows to delete: " . array_sum(array_map(static fn(array $p): int => count($p['delete_ids']), $planned)) . "\n";
echo "Backup table: {$backupTable}\n";

if (!$apply || !$planned) {
    foreach (array_slice($planned, 0, 10) as $p) {
        echo "student {$p['student_id']} session {$p['session_id']}: keep {$p['keep_id']} {$p['keep_roll']}, source {$p['source_id']} {$p['source_status']}, delete " . implode(',', $p['delete_ids']) . "\n";
    }
    exit(0);
}

$conn->begin_transaction();
try {
    $backupStmt = $conn->prepare("
        INSERT INTO {$backupTable}
        SELECT sa.*, ?, ?, sa.id
        FROM student_admissions sa
        WHERE sa.id = ? AND sa.institution_id = ?
    ");
    $updateKeepStmt = $conn->prepare("
        UPDATE student_admissions keep_sa
        JOIN student_admissions src
          ON src.id = ? AND src.institution_id = keep_sa.institution_id
        SET keep_sa.status = src.status,
            keep_sa.admission_type = src.admission_type,
            keep_sa.shift = src.shift,
            keep_sa.department_id = src.department_id,
            keep_sa.technology_id = src.technology_id,
            keep_sa.concession_type = src.concession_type,
            keep_sa.freeze_date = src.freeze_date,
            keep_sa.expected_resume_date = src.expected_resume_date,
            keep_sa.resume_date = src.resume_date,
            keep_sa.cancellation_date = src.cancellation_date,
            keep_sa.cancellation_reason = src.cancellation_reason,
            keep_sa.updated_by_user_id = src.updated_by_user_id,
            keep_sa.updated_at = CURRENT_TIMESTAMP,
            keep_sa.remarks = CONCAT(COALESCE(keep_sa.remarks, ''), '\nMerged duplicate FoxPro roll admission #', src.id)
        WHERE keep_sa.id = ? AND keep_sa.institution_id = ?
    ");
    $deleteStmt = $conn->prepare("DELETE FROM student_admissions WHERE id = ? AND institution_id = ?");
    if (!$backupStmt || !$updateKeepStmt || !$deleteStmt) {
        throw new RuntimeException($conn->error);
    }

    $childTables = [
        'student_admission_refunds',
        'student_admission_roll_history',
        'student_admission_status_history',
        'student_transfer_requests',
    ];
    $childUpdateStmts = [];
    foreach ($childTables as $table) {
        $childUpdateStmts[$table] = $conn->prepare("UPDATE {$table} SET admission_id = ? WHERE admission_id = ? AND institution_id = ?");
        if (!$childUpdateStmts[$table]) {
            throw new RuntimeException($conn->error);
        }
    }

    $deleted = 0;
    foreach ($planned as $p) {
        $action = 'keep_clean';
        $rowId = (int)$p['keep_id'];
        $backupStmt->bind_param('ssii', $batch, $action, $rowId, $institutionId);
        $backupStmt->execute();

        $sourceId = (int)$p['source_id'];
        $keepId = (int)$p['keep_id'];
        $updateKeepStmt->bind_param('iii', $sourceId, $keepId, $institutionId);
        $updateKeepStmt->execute();

        foreach ($p['delete_ids'] as $deleteId) {
            $action = 'delete_duplicate';
            $backupStmt->bind_param('ssii', $batch, $action, $deleteId, $institutionId);
            $backupStmt->execute();

            foreach ($childUpdateStmts as $childStmt) {
                $childStmt->bind_param('iii', $keepId, $deleteId, $institutionId);
                $childStmt->execute();
            }

            $deleteStmt->bind_param('ii', $deleteId, $institutionId);
            $deleteStmt->execute();
            $deleted += $deleteStmt->affected_rows;
        }
    }

    $conn->commit();
    echo "Applied batch: {$batch}\n";
    echo "Deleted duplicate admission rows: {$deleted}\n";
} catch (Throwable $e) {
    $conn->rollback();
    fwrite(STDERR, "Cleanup failed: " . $e->getMessage() . "\n");
    exit(1);
}

