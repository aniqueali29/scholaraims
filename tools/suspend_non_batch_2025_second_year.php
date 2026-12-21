<?php
declare(strict_types=1);

/** Temporarily suspend active Year-2 students outside the verified Batch-2025 package. */
require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../includes/EnvLoader.php';
require_once __DIR__ . '/../includes/AuditEventService.php';

$appEnv = EnvLoader::getEnvPath(__DIR__ . '/../.env');
if ($appEnv) EnvLoader::load($appEnv);

const SNY2_ENV = 'C:\\Users\\hp\\scholaraims-live-db.env';
const SNY2_BACKUP = __DIR__ . '/../outputs/batch-2025-import-package/non_batch_2025_year2_pre_suspend.json';

function sny2Fail(string $message, ?mysqli $db = null): never {
    if ($db) { try { $db->rollback(); } catch (Throwable) {} }
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function sny2Env(string $path): array {
    $env = [];
    foreach (@file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $env[trim($key)] = trim(trim($value), "\"'");
    }
    foreach (['DB_HOST','DB_PORT','DB_NAME','DB_USER','DB_PASS'] as $key) {
        if (empty($env[$key])) sny2Fail("Missing {$key} in database environment file.");
    }
    return $env;
}

function sny2Rows(mysqli $db, string $sql, string $types = '', array $params = []): array {
    $stmt = $db->prepare($sql);
    if ($types !== '') $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

function sny2FinanceFingerprint(mysqli $db, int $institutionId): array {
    $invoices = sny2Rows($db, 'SELECT COUNT(*) row_count,COALESCE(SUM(total_amount),0) total,COALESCE(SUM(paid_amount),0) paid FROM fee_invoices WHERE institution_id=?', 'i', [$institutionId])[0];
    $payments = sny2Rows($db, "SELECT COUNT(*) row_count,COALESCE(SUM(amount),0) total FROM fee_payments WHERE institution_id=? AND status='captured'", 'i', [$institutionId])[0];
    return ['invoices'=>$invoices,'captured_payments'=>$payments];
}

$options = getopt('', ['env::','institution-id::','expected-hash::','backup-file::','backup-sha256::','execute']);
$execute = array_key_exists('execute', $options);
$env = sny2Env((string)($options['env'] ?? SNY2_ENV));
$institutionId = (int)($options['institution-id'] ?? ($env['DB_INSTITUTION_ID'] ?? 1));
if ($institutionId <= 0) sny2Fail('Institution ID must be positive.');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = mysqli_init();
$db->options(MYSQLI_OPT_CONNECT_TIMEOUT, 15);
$db->real_connect($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME'], (int)$env['DB_PORT']);
$db->set_charset('utf8mb4');
if (!$execute) $db->query('SET SESSION TRANSACTION READ ONLY');
$db->begin_transaction($execute ? 0 : MYSQLI_TRANS_START_READ_ONLY);

try {
    $institution = sny2Rows($db, 'SELECT active_session_id FROM institutions WHERE id=?', 'i', [$institutionId])[0] ?? null;
    $sessionId = (int)($institution['active_session_id'] ?? 0);
    if ($sessionId <= 0) sny2Fail('No active session found.', $db);

    $plans = sny2Rows($db, "SELECT id,name,short_code,session_id FROM fee_plans WHERE institution_id=? AND short_code='B25Y2' AND is_active=1", 'i', [$institutionId]);
    if (count($plans) !== 1) sny2Fail('Expected one active B25Y2 package.', $db);
    $packageId = (int)$plans[0]['id'];

    $targets = sny2Rows($db, "SELECT s.* FROM students s
        WHERE s.institution_id=? AND s.session_id=? AND s.class_name='2nd Year' AND s.status='active'
          AND NOT EXISTS (SELECT 1 FROM student_fee_plan_assignments a
              WHERE a.institution_id=s.institution_id AND a.student_id=s.id AND a.fee_plan_id=? AND a.status='active')
        ORDER BY s.id", 'iii', [$institutionId,$sessionId,$packageId]);
    if (count($targets) !== 121) sny2Fail('Safety check failed: expected exactly 121 non-Batch-2025 active Year-2 students, found '.count($targets).'.', $db);
    $ids = array_map(static fn(array $row): int => (int)$row['id'], $targets);
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $idTypes = str_repeat('i', count($ids));

    $admissions = sny2Rows($db, "SELECT * FROM student_admissions WHERE institution_id=? AND student_id IN ({$marks}) ORDER BY student_id,id", 'i'.$idTypes, array_merge([$institutionId],$ids));
    $activeAdmissions = array_values(array_filter($admissions, static fn(array $row): bool => $row['status'] === 'active'));
    $latestActiveByStudent = [];
    foreach ($activeAdmissions as $row) $latestActiveByStudent[(int)$row['student_id']] = $row;
    $latestActiveAdmissions = array_values($latestActiveByStudent);
    if (count($latestActiveAdmissions) !== 121) sny2Fail('Safety check failed: every target must have an active admission to suspend.', $db);
    $admissionIds = array_map(static fn(array $row): int => (int)$row['id'], $latestActiveAdmissions);
    $admissionMarks = implode(',', array_fill(0, count($admissionIds), '?'));
    $admissionTypes = str_repeat('i', count($admissionIds));

    $users = sny2Rows($db, "SELECT u.* FROM users u JOIN students s ON s.institution_id=u.institution_id AND s.username=u.username WHERE s.institution_id=? AND s.id IN ({$marks}) ORDER BY u.id", 'i'.$idTypes, array_merge([$institutionId],$ids));
    $assignments = sny2Rows($db, "SELECT * FROM student_fee_plan_assignments WHERE institution_id=? AND student_id IN ({$marks}) ORDER BY id", 'i'.$idTypes, array_merge([$institutionId],$ids));
    $invoices = sny2Rows($db, "SELECT * FROM fee_invoices WHERE institution_id=? AND student_id IN ({$marks}) ORDER BY id", 'i'.$idTypes, array_merge([$institutionId],$ids));
    $financeBefore = sny2FinanceFingerprint($db, $institutionId);

    $plan = ['institution_id'=>$institutionId,'session_id'=>$sessionId,'package_id'=>$packageId,'student_ids'=>$ids,'admission_ids'=>$admissionIds,'action'=>'suspend','reason'=>'Temporarily disabled pending FOXPRO status reconciliation'];
    $previewHash = hash('sha256', json_encode($plan, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    $backup = ['created_at_utc'=>gmdate('c'),'plan'=>$plan,'students'=>$targets,'admissions'=>$admissions,'users'=>$users,'fee_assignments_preserved'=>$assignments,'fee_invoices_preserved'=>$invoices,'finance_fingerprint'=>$financeBefore];
    if (!$execute && file_put_contents(SNY2_BACKUP, json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)) === false) sny2Fail('Could not write targeted backup.', $db);

    echo "Non-Batch-2025 Year-2 suspension\nMode: ".($execute?'EXECUTE':'DRY RUN')."\nStudents: 121\nLatest active admissions to suspend: 121\nOther admission rows preserved: ".(count($admissions)-121)."\nLinked user accounts: ".count($users)."\nPackage students protected: 725\nPreview hash: {$previewHash}\n";
    if (!$execute) {
        $db->rollback();
        echo 'Backup: '.SNY2_BACKUP."\nBackup SHA-256: ".hash_file('sha256', SNY2_BACKUP)."\nDry run complete; no database data changed.\n";
        exit(0);
    }

    $expectedHash = strtolower(trim((string)($options['expected-hash'] ?? '')));
    $backupFile = (string)($options['backup-file'] ?? '');
    $backupHash = strtolower(trim((string)($options['backup-sha256'] ?? '')));
    if (!hash_equals($previewHash, $expectedHash)) sny2Fail('Preview hash mismatch.', $db);
    if (!is_file($backupFile) || !hash_equals($backupHash, hash_file('sha256', $backupFile))) sny2Fail('Verified backup required.', $db);

    $reason = 'Temporarily disabled pending FOXPRO status reconciliation';
    $studentUpdate = $db->prepare("UPDATE students SET status='suspended' WHERE institution_id=? AND id IN ({$marks}) AND status='active'");
    $studentUpdate->bind_param('i'.$idTypes, ...array_merge([$institutionId],$ids));
    $studentUpdate->execute();
    if ($studentUpdate->affected_rows !== 121) sny2Fail('Student suspension count mismatch.', $db);
    $studentUpdate->close();

    $admissionUpdate = $db->prepare("UPDATE student_admissions SET status='suspended',updated_at=NOW() WHERE institution_id=? AND id IN ({$admissionMarks}) AND status='active'");
    $admissionUpdate->bind_param('i'.$admissionTypes, ...array_merge([$institutionId],$admissionIds));
    $admissionUpdate->execute();
    if ($admissionUpdate->affected_rows !== 121) sny2Fail('Admission suspension count mismatch.', $db);
    $admissionUpdate->close();

    $userUpdate = $db->prepare("UPDATE users u JOIN students s ON s.institution_id=u.institution_id AND s.username=u.username SET u.blocked=1,u.suspension_reason=? WHERE s.institution_id=? AND s.id IN ({$marks})");
    $userUpdate->bind_param('si'.$idTypes, ...array_merge([$reason,$institutionId],$ids));
    $userUpdate->execute();
    $userUpdate->close();

    $activeCount = (int)sny2Rows($db, "SELECT COUNT(*) c FROM students WHERE institution_id=? AND session_id=? AND class_name='2nd Year' AND status='active'", 'ii', [$institutionId,$sessionId])[0]['c'];
    $suspendedCount = (int)sny2Rows($db, "SELECT COUNT(*) c FROM students WHERE institution_id=? AND id IN ({$marks}) AND status='suspended'", 'i'.$idTypes, array_merge([$institutionId],$ids))[0]['c'];
    $packageActive = (int)sny2Rows($db, "SELECT COUNT(DISTINCT s.id) c FROM students s JOIN student_fee_plan_assignments a ON a.institution_id=s.institution_id AND a.student_id=s.id AND a.fee_plan_id=? AND a.status='active' WHERE s.institution_id=? AND s.session_id=? AND s.class_name='2nd Year' AND s.status='active'", 'iii', [$packageId,$institutionId,$sessionId])[0]['c'];
    $financeAfter = sny2FinanceFingerprint($db, $institutionId);
    if ($activeCount !== 725 || $suspendedCount !== 121 || $packageActive !== 725) sny2Fail('Post-update population control failed.', $db);
    if ($financeAfter !== $financeBefore) sny2Fail('Financial records changed unexpectedly.', $db);

    $audit = new AuditEventService($db);
    if (!$audit->record(['institution_id'=>$institutionId,'actor_category'=>'admin','actor_name'=>'Management Data Review','actor_email'=>'management-review@local','action_code'=>'STUDENT_SUSPENSION_TOGGLE','target_type'=>'student','target_id'=>'non-b25y2-'.substr($previewHash,0,16),'summary'=>'Suspended 121 non-Batch-2025 Year-2 students','details'=>'Temporarily disabled pending FOXPRO status reconciliation. Older admission history, Batch-2025 package students, and all financial records were preserved.','changes'=>['students_suspended'=>121,'latest_active_admissions_suspended'=>121,'package_students_preserved'=>725],'ip_address'=>'127.0.0.1','user_agent'=>'ScholarAIMS CLI','idempotency_key'=>'suspend-non-b25y2-'.substr($previewHash,0,32)])) sny2Fail('Canonical audit event failed.', $db);
    $log=$db->prepare('INSERT INTO admin_logs (institution_id,admin_email,action,details,ip_address) VALUES (?,?,?,?,?)');
    $email='management-review@local';$action='STUDENT_SUSPENSION_TOGGLE';$details="Suspended 121 non-Batch-2025 Year-2 students pending FOXPRO reconciliation; preview {$previewHash}";$ip='127.0.0.1';
    $log->bind_param('issss',$institutionId,$email,$action,$details,$ip);$log->execute();$log->close();

    $db->commit();
    echo "Suspension committed. Active Year-2 students: 725. Financial records unchanged.\n";
} catch (Throwable $e) {
    sny2Fail('Suspension failed: '.$e->getMessage(), $db);
}
