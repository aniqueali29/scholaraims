<?php
declare(strict_types=1);

require_once __DIR__ . '/cli_only.php';
require_once __DIR__ . '/../includes/EnvLoader.php';
require_once __DIR__ . '/../includes/AuditEventService.php';

const RFY2_LOCAL_ENV = 'C:\\Users\\hp\\scholaraims-live-db.env';
const RFY2_REASON = 'Temporarily disabled pending FOXPRO status reconciliation';
const RFY2_TRANSFERRED_STUDENT_ID = 553;
const RFY2_TRANSFERRED_ROLL = '25-EMT-06';
const RFY2_SUCCESSOR_ROLL = '25-MT-106';
const RFY2_SOURCE_SHA256 = 'd477ffcef9885dd431915c8eaa7ead7d2947772be55fa55b788a2fe269bac10d';

function failRestore(string $message, ?mysqli $db = null): never {
    if ($db) { try { $db->rollback(); } catch (Throwable) {} }
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function readEnvFile(string $path): array {
    $env = [];
    foreach (@file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $env[trim($key)] = trim(trim($value), "\"'");
    }
    foreach (['DB_HOST','DB_NAME','DB_USER','DB_PASS'] as $key) {
        if (empty($env[$key])) failRestore("Missing {$key} in database environment file.");
    }
    $env['DB_PORT'] = $env['DB_PORT'] ?? '3306';
    return $env;
}

function rows(mysqli $db, string $sql, string $types = '', array $params = []): array {
    $stmt = $db->prepare($sql);
    if ($types !== '') $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $result;
}

function financeFingerprint(mysqli $db, int $institutionId): array {
    return [
        'invoices' => rows($db, 'SELECT COUNT(*) c,COALESCE(SUM(total_amount),0) total,COALESCE(SUM(paid_amount),0) paid FROM fee_invoices WHERE institution_id=?', 'i', [$institutionId])[0],
        'payments' => rows($db, "SELECT COUNT(*) c,COALESCE(SUM(amount),0) total FROM fee_payments WHERE institution_id=? AND status='captured'", 'i', [$institutionId])[0],
    ];
}

$options = getopt('', ['env::','institution-id::','expected-hash::','execute']);
$execute = array_key_exists('execute', $options);
$institutionId = (int)($options['institution-id'] ?? 1);
$explicitEnv = trim((string)($options['env'] ?? ''));
$envPath = $explicitEnv !== '' ? $explicitEnv : (is_file(RFY2_LOCAL_ENV) ? RFY2_LOCAL_ENV : (EnvLoader::getEnvPath(__DIR__ . '/../.env') ?: ''));
if ($envPath === '') failRestore('No database environment file found.');
$env = readEnvFile($envPath);

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = mysqli_init();
$db->options(MYSQLI_OPT_CONNECT_TIMEOUT, 15);
$db->real_connect($env['DB_HOST'], $env['DB_USER'], $env['DB_PASS'], $env['DB_NAME'], (int)$env['DB_PORT']);
$db->set_charset('utf8mb4');
if (!$execute) $db->query('SET SESSION TRANSACTION READ ONLY');
$db->begin_transaction($execute ? 0 : MYSQLI_TRANS_START_READ_ONLY);

try {
    $sessionId = (int)(rows($db, 'SELECT active_session_id FROM institutions WHERE id=?', 'i', [$institutionId])[0]['active_session_id'] ?? 0);
    $targets = rows($db, "SELECT id,roll_no,name,status FROM students WHERE institution_id=? AND session_id=? AND class_name='2nd Year' AND status='suspended' AND suspension_reason=? ORDER BY id", 'iis', [$institutionId,$sessionId,RFY2_REASON]);
    if (count($targets) === 0) {
        $oldState = rows($db, 'SELECT status FROM students WHERE institution_id=? AND id=?', 'ii', [$institutionId,RFY2_TRANSFERRED_STUDENT_ID])[0]['status'] ?? '';
        if ($oldState === 'inactive') {
            $db->rollback();
            echo "FOXPRO Year-2 status reconciliation already applied; no change required.\n";
            exit(0);
        }
    }
    if (count($targets) !== 121) failRestore('Expected exactly 121 reconciliation targets; found '.count($targets).'.', $db);
    $targetIds = array_map(static fn(array $r): int => (int)$r['id'], $targets);
    if (!in_array(RFY2_TRANSFERRED_STUDENT_ID, $targetIds, true)) failRestore('Transferred source profile is not in the target set.', $db);

    $successors = rows($db, "SELECT id,roll_no,name,status FROM students WHERE institution_id=? AND session_id=? AND roll_no=?", 'iis', [$institutionId,$sessionId,RFY2_SUCCESSOR_ROLL]);
    if (count($successors) !== 1 || $successors[0]['status'] !== 'active' || (int)$successors[0]['id'] === RFY2_TRANSFERRED_STUDENT_ID) failRestore('Expected one distinct active 25-MT-106 successor.', $db);

    $restoreIds = array_values(array_filter($targetIds, static fn(int $id): bool => $id !== RFY2_TRANSFERRED_STUDENT_ID));
    $marks = implode(',', array_fill(0, count($restoreIds), '?'));
    $types = str_repeat('i', count($restoreIds));
    $admissions = rows($db, "SELECT id,student_id,status FROM student_admissions WHERE institution_id=? AND academic_session_id=? AND student_id IN ({$marks}) AND status='suspended'", 'ii'.$types, array_merge([$institutionId,$sessionId],$restoreIds));
    if (count($admissions) !== 120) failRestore('Expected 120 suspended current-session admissions; found '.count($admissions).'.', $db);

    $oldAdmission = rows($db, "SELECT id,status FROM student_admissions WHERE institution_id=? AND academic_session_id=? AND student_id=?", 'iii', [$institutionId,$sessionId,RFY2_TRANSFERRED_STUDENT_ID]);
    if (count($oldAdmission) !== 1 || $oldAdmission[0]['status'] !== 'suspended') failRestore('Expected one suspended current admission for transferred profile.', $db);

    $plan = ['institution_id'=>$institutionId,'session_id'=>$sessionId,'restore_ids'=>$restoreIds,'transferred_student_id'=>RFY2_TRANSFERRED_STUDENT_ID,'successor_student_id'=>(int)$successors[0]['id'],'source_sha256'=>RFY2_SOURCE_SHA256];
    $previewHash = hash('sha256', json_encode($plan, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    $financeBefore = financeFingerprint($db, $institutionId);
    echo "FOXPRO Year-2 status reconciliation\nMode: ".($execute?'EXECUTE':'DRY RUN')."\nRestore active: 120\nMark transferred/inactive: 1\nSuccessor: ".RFY2_SUCCESSOR_ROLL." (#{$successors[0]['id']})\nPreview hash: {$previewHash}\n";

    if (!$execute) {
        $db->rollback();
        echo "Dry run complete; no database data changed.\n";
        exit(0);
    }
    if (!hash_equals($previewHash, strtolower(trim((string)($options['expected-hash'] ?? ''))))) failRestore('Preview hash mismatch.', $db);

    $updateStudents = $db->prepare("UPDATE students SET status='active',suspension_reason=NULL WHERE institution_id=? AND id IN ({$marks}) AND status='suspended'");
    $updateStudents->bind_param('i'.$types, ...array_merge([$institutionId],$restoreIds));
    $updateStudents->execute();
    if ($updateStudents->affected_rows !== 120) failRestore('Student restoration count mismatch.', $db);
    $updateStudents->close();

    $admissionIds = array_map(static fn(array $r): int => (int)$r['id'], $admissions);
    $admissionMarks = implode(',', array_fill(0, 120, '?'));
    $updateAdmissions = $db->prepare("UPDATE student_admissions SET status='active',updated_at=NOW() WHERE institution_id=? AND id IN ({$admissionMarks}) AND status='suspended'");
    $updateAdmissions->bind_param('i'.$types, ...array_merge([$institutionId],$admissionIds));
    $updateAdmissions->execute();
    if ($updateAdmissions->affected_rows !== 120) failRestore('Admission restoration count mismatch.', $db);
    $updateAdmissions->close();

    $unblock = $db->prepare("UPDATE users u JOIN students s ON s.institution_id=u.institution_id AND s.username=u.username SET u.blocked=0,u.suspension_reason=NULL WHERE s.institution_id=? AND s.id IN ({$marks})");
    $unblock->bind_param('i'.$types, ...array_merge([$institutionId],$restoreIds));
    $unblock->execute();
    $unblock->close();

    $transferReason = 'FOXPRO shift transfer: '.RFY2_TRANSFERRED_ROLL.' replaced by '.RFY2_SUCCESSOR_ROLL;
    $oldId = RFY2_TRANSFERRED_STUDENT_ID;
    $oldStudent = $db->prepare("UPDATE students SET status='inactive',suspension_reason=? WHERE institution_id=? AND id=? AND status='suspended'");
    $oldStudent->bind_param('sii',$transferReason,$institutionId,$oldId);
    $oldStudent->execute();
    if ($oldStudent->affected_rows !== 1) failRestore('Transferred student status update failed.', $db);
    $oldStudent->close();

    $oldAdmissionId = (int)$oldAdmission[0]['id'];
    $transferAdmission = $db->prepare("UPDATE student_admissions SET status='transferred',remarks=CONCAT(COALESCE(remarks,''),'\n[FOXPRO VERIFIED]: ',?),updated_at=NOW() WHERE institution_id=? AND id=? AND status='suspended'");
    $transferAdmission->bind_param('sii',$transferReason,$institutionId,$oldAdmissionId);
    $transferAdmission->execute();
    if ($transferAdmission->affected_rows !== 1) failRestore('Transferred admission status update failed.', $db);
    $transferAdmission->close();

    $admissionByStudent=[]; foreach($admissions as $r)$admissionByStudent[(int)$r['student_id']]=(int)$r['id'];
    $history=$db->prepare("INSERT INTO student_admission_status_history (institution_id,student_id,admission_id,action_type,status_before,status_after,effective_date,reason,remarks,legacy_source) VALUES (?,?,?,'foxpro_reconcile','suspended','active',CURDATE(),'Verified active in FOXPRO','Fees and payments preserved.','addmition.dbf')");
    foreach($restoreIds as $studentId){$admissionId=$admissionByStudent[$studentId];$history->bind_param('iii',$institutionId,$studentId,$admissionId);$history->execute();}$history->close();
    $transferHistory=$db->prepare("INSERT INTO student_admission_status_history (institution_id,student_id,admission_id,action_type,status_before,status_after,effective_date,reason,remarks,new_roll_number,legacy_source,legacy_record_no) VALUES (?,?,?,'shift_transfer','suspended','transferred',CURDATE(),?,'Successor profile already active; duplicate profile kept inactive.',?,'addmition.dbf',8793)");
    $successorRoll=RFY2_SUCCESSOR_ROLL;$transferHistory->bind_param('iiiss',$institutionId,$oldId,$oldAdmissionId,$transferReason,$successorRoll);$transferHistory->execute();$transferHistory->close();

    $activeTargetCount=(int)rows($db,"SELECT COUNT(*) c FROM students WHERE institution_id=? AND id IN ({$marks}) AND status='active'",'i'.$types,array_merge([$institutionId],$restoreIds))[0]['c'];
    $oldState=rows($db,'SELECT status FROM students WHERE institution_id=? AND id=?','ii',[$institutionId,RFY2_TRANSFERRED_STUDENT_ID])[0]['status']??'';
    if($activeTargetCount!==120||$oldState!=='inactive')failRestore('Post-update status verification failed.',$db);
    if(financeFingerprint($db,$institutionId)!==$financeBefore)failRestore('Financial records changed unexpectedly.',$db);

    $audit=new AuditEventService($db);
    if(!$audit->record(['institution_id'=>$institutionId,'actor_category'=>'admin','actor_name'=>'Management Data Review','actor_email'=>'management-review@local','action_code'=>'FOXPRO_STATUS_RECONCILIATION','target_type'=>'student','target_id'=>'year2-'.substr($previewHash,0,16),'summary'=>'Reconciled 121 Year-2 profiles against FOXPRO','details'=>'Restored 120 active profiles; marked obsolete 25-EMT-06 profile transferred/inactive because active successor 25-MT-106 already exists. Financial records preserved.','changes'=>['restored_active'=>120,'transferred_inactive'=>1,'successor_student_id'=>(int)$successors[0]['id']],'ip_address'=>'127.0.0.1','user_agent'=>'ScholarAIMS CLI','idempotency_key'=>'foxpro-year2-'.substr($previewHash,0,32)]))failRestore('Canonical audit event failed.',$db);

    $db->commit();
    echo "Committed: 120 restored active; 1 obsolete profile transferred/inactive; financial records unchanged.\n";
} catch(Throwable $e){failRestore('Restoration failed: '.$e->getMessage(),$db);}
