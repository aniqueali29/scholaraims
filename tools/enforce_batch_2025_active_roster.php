<?php
declare(strict_types=1);

require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../includes/EnvLoader.php';
require_once __DIR__ . '/../includes/AuditEventService.php';

const EAR_LOCAL_ENV = 'C:\\Users\\hp\\scholaraims-live-db.env';
const EAR_EXPECTED_ACTIVE = 725;
const EAR_REASON = 'Not present in management-confirmed Batch-2025 active roster';

function earFail(string $message, ?mysqli $db = null): never {
    if ($db) { try { $db->rollback(); } catch (Throwable) {} }
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function earEnv(string $path): array {
    $env = [];
    foreach (@file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $env[trim($key)] = trim(trim($value), "\"'");
    }
    foreach (['DB_HOST','DB_NAME','DB_USER','DB_PASS'] as $key) {
        if (empty($env[$key])) earFail("Missing {$key} in database environment file.");
    }
    $env['DB_PORT'] = $env['DB_PORT'] ?? '3306';
    return $env;
}

function earRows(mysqli $db, string $sql, string $types = '', array $params = []): array {
    $stmt = $db->prepare($sql);
    if ($types !== '') $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}

function earFinance(mysqli $db, int $institutionId): array {
    return [
        'invoices' => earRows($db, 'SELECT COUNT(*) c,COALESCE(SUM(total_amount),0) total,COALESCE(SUM(paid_amount),0) paid FROM fee_invoices WHERE institution_id=?', 'i', [$institutionId])[0],
        'payments' => earRows($db, "SELECT COUNT(*) c,COALESCE(SUM(amount),0) total FROM fee_payments WHERE institution_id=? AND status='captured'", 'i', [$institutionId])[0],
    ];
}

$options = getopt('', ['env::','institution-id::','expected-hash::','execute']);
$execute = array_key_exists('execute', $options);
$institutionId = (int)($options['institution-id'] ?? 1);
$explicitEnv = trim((string)($options['env'] ?? ''));
$envPath = $explicitEnv !== '' ? $explicitEnv : (is_file(EAR_LOCAL_ENV) ? EAR_LOCAL_ENV : (EnvLoader::getEnvPath(__DIR__ . '/../.env') ?: ''));
if ($envPath === '') earFail('No database environment file found.');
EnvLoader::load($envPath);
$env = earEnv($envPath);

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = mysqli_init();
$db->options(MYSQLI_OPT_CONNECT_TIMEOUT, 15);
$db->real_connect($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME'], (int)$env['DB_PORT']);
$db->set_charset('utf8mb4');
if (!$execute) $db->query('SET SESSION TRANSACTION READ ONLY');
$db->begin_transaction($execute ? 0 : MYSQLI_TRANS_START_READ_ONLY);

try {
    $sessionId = (int)(earRows($db, 'SELECT active_session_id FROM institutions WHERE id=?', 'i', [$institutionId])[0]['active_session_id'] ?? 0);
    $plans = earRows($db, "SELECT id FROM fee_plans WHERE institution_id=? AND session_id=? AND short_code='B25Y2' AND is_active=1", 'ii', [$institutionId,$sessionId]);
    if (count($plans) !== 1) earFail('Expected exactly one active B25Y2 package.', $db);
    $packageId = (int)$plans[0]['id'];

    $packageActive = (int)earRows($db, "SELECT COUNT(DISTINCT s.id) c FROM students s JOIN student_fee_plan_assignments a ON a.institution_id=s.institution_id AND a.student_id=s.id AND a.fee_plan_id=? AND a.status='active' WHERE s.institution_id=? AND s.session_id=? AND s.class_name='2nd Year' AND s.status='active'", 'iii', [$packageId,$institutionId,$sessionId])[0]['c'];
    if ($packageActive !== EAR_EXPECTED_ACTIVE) earFail("Expected 725 active management-roster students; found {$packageActive}.", $db);

    $targets = earRows($db, "SELECT DISTINCT s.id FROM students s JOIN student_admission_status_history h ON h.institution_id=s.institution_id AND h.student_id=s.id WHERE s.institution_id=? AND s.session_id=? AND s.class_name='2nd Year' AND s.status='active' AND h.action_type='foxpro_reconcile' AND h.status_before='suspended' AND h.status_after='active' AND h.reason='Verified active in FOXPRO' AND NOT EXISTS (SELECT 1 FROM student_fee_plan_assignments a WHERE a.institution_id=s.institution_id AND a.student_id=s.id AND a.fee_plan_id=? AND a.status='active') ORDER BY s.id", 'iii', [$institutionId,$sessionId,$packageId]);

    if (count($targets) === 0) {
        $activeSecondYear = (int)earRows($db, "SELECT COUNT(*) c FROM students WHERE institution_id=? AND session_id=? AND class_name='2nd Year' AND status='active'", 'ii', [$institutionId,$sessionId])[0]['c'];
        if ($activeSecondYear === EAR_EXPECTED_ACTIVE) {
            $db->rollback();
            echo "Management-confirmed Batch-2025 active roster is already enforced.\n";
            exit(0);
        }
    }
    if (count($targets) !== 120) earFail('Expected exactly 120 wrongly restored profiles; found '.count($targets).'.', $db);

    $targetIds = array_map(static fn(array $row): int => (int)$row['id'], $targets);
    $marks = implode(',', array_fill(0, 120, '?'));
    $types = str_repeat('i', 120);
    $admissions = earRows($db, "SELECT id,student_id FROM student_admissions WHERE institution_id=? AND academic_session_id=? AND student_id IN ({$marks}) AND status='active' ORDER BY student_id", 'ii'.$types, array_merge([$institutionId,$sessionId],$targetIds));
    if (count($admissions) !== 120) earFail('Expected 120 active current-session admissions; found '.count($admissions).'.', $db);
    $admissionIds = array_map(static fn(array $row): int => (int)$row['id'], $admissions);

    $plan = ['institution_id'=>$institutionId,'session_id'=>$sessionId,'package_id'=>$packageId,'target_ids'=>$targetIds,'admission_ids'=>$admissionIds,'action'=>'enforce_management_batch_2025_active_roster','roster_active_count'=>EAR_EXPECTED_ACTIVE];
    $previewHash = hash('sha256', json_encode($plan, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    $financeBefore = earFinance($db, $institutionId);
    echo "Management-confirmed Batch-2025 active roster\nMode: ".($execute?'EXECUTE':'DRY RUN')."\nKeep active: 725\nSet inactive/left: 120\nPreview hash: {$previewHash}\n";

    if (!$execute) {
        $db->rollback();
        echo "Dry run complete; no database data changed.\n";
        exit(0);
    }
    if (!hash_equals($previewHash, strtolower(trim((string)($options['expected-hash'] ?? ''))))) earFail('Preview hash mismatch.', $db);

    $students = $db->prepare("UPDATE students SET status='inactive',suspension_reason=? WHERE institution_id=? AND id IN ({$marks}) AND status='active'");
    $students->bind_param('si'.$types, ...array_merge([EAR_REASON,$institutionId],$targetIds));
    $students->execute();
    if ($students->affected_rows !== 120) earFail('Student inactive count mismatch.', $db);
    $students->close();

    $admissionMarks = implode(',', array_fill(0, 120, '?'));
    $admissionUpdate = $db->prepare("UPDATE student_admissions SET status='dropped_out',remarks=CONCAT(COALESCE(remarks,''),'\n[MANAGEMENT ROSTER]: ',?),updated_at=NOW() WHERE institution_id=? AND id IN ({$admissionMarks}) AND status='active'");
    $admissionUpdate->bind_param('si'.$types, ...array_merge([EAR_REASON,$institutionId],$admissionIds));
    $admissionUpdate->execute();
    if ($admissionUpdate->affected_rows !== 120) earFail('Admission inactive count mismatch.', $db);
    $admissionUpdate->close();

    $users = $db->prepare("UPDATE users u JOIN students s ON s.institution_id=u.institution_id AND s.username=u.username SET u.blocked=1,u.suspension_reason=? WHERE s.institution_id=? AND s.id IN ({$marks})");
    $users->bind_param('si'.$types, ...array_merge([EAR_REASON,$institutionId],$targetIds));
    $users->execute();
    $users->close();

    $admissionByStudent=[]; foreach($admissions as $row)$admissionByStudent[(int)$row['student_id']]=(int)$row['id'];
    $history=$db->prepare("INSERT INTO student_admission_status_history (institution_id,student_id,admission_id,action_type,status_before,status_after,effective_date,reason,remarks,legacy_source) VALUES (?,?,?,'management_roster_reconcile','active','dropped_out',CURDATE(),?,'Excluded from the management-confirmed 725-student active roster; exact historical exit subtype was not inferred. Fees and payments preserved.','Batch-2025 management roster')");
    foreach($targetIds as $studentId){$admissionId=$admissionByStudent[$studentId];$reason=EAR_REASON;$history->bind_param('iiis',$institutionId,$studentId,$admissionId,$reason);$history->execute();}
    $history->close();

    $activeSecondYear = (int)earRows($db, "SELECT COUNT(*) c FROM students WHERE institution_id=? AND session_id=? AND class_name='2nd Year' AND status='active'", 'ii', [$institutionId,$sessionId])[0]['c'];
    $inactiveTargets = (int)earRows($db, "SELECT COUNT(*) c FROM students WHERE institution_id=? AND id IN ({$marks}) AND status='inactive'", 'i'.$types, array_merge([$institutionId],$targetIds))[0]['c'];
    if ($activeSecondYear !== EAR_EXPECTED_ACTIVE || $inactiveTargets !== 120) earFail('Post-update headcount verification failed.', $db);
    if (earFinance($db,$institutionId) !== $financeBefore) earFail('Financial records changed unexpectedly.', $db);

    $audit=new AuditEventService($db);
    if(!$audit->record(['institution_id'=>$institutionId,'actor_category'=>'admin','actor_name'=>'Management Data Review','actor_email'=>'management-review@local','action_code'=>'STUDENT_SUSPENSION_TOGGLE','target_type'=>'student','target_id'=>'batch-2025-'.substr($previewHash,0,16),'summary'=>'Enforced management-confirmed 725-student active roster','details'=>'Set the 120 profiles outside the confirmed Batch-2025 roster to inactive/dropped-out; retained the previously reconciled transfer as inactive. Financial records were preserved.','changes'=>['active_second_year'=>725,'set_inactive'=>120,'transferred_inactive'=>1],'ip_address'=>'127.0.0.1','user_agent'=>'ScholarAIMS CLI','idempotency_key'=>'management-roster-'.substr($previewHash,0,32)]))earFail('Canonical audit event failed.',$db);

    $db->commit();
    echo "Committed: 725 active second-year students; 120 set inactive/left; financial records unchanged.\n";
} catch(Throwable $e){earFail('Roster correction failed: '.$e->getMessage(),$db);}
