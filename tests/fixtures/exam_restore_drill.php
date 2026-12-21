<?php
declare(strict_types=1);
// Included only by the integration fixture. Restore into a newly allocated local schema.
if (PHP_SAPI!=='cli' || !isset($converted) || !in_array($servername,['localhost','127.0.0.1'],true)
    || !preg_match('/^dev_test_exam_[a-z0-9]+$/iD',$conn->query('SELECT DATABASE()')->fetch_row()[0])
    || $conn->query("SELECT COUNT(*) FROM institutions WHERE institution_name NOT LIKE 'DEV_TEST_%'")->fetch_row()[0]) {
    throw new RuntimeException('Synthetic local exam database required.');
}
$reconcile=static function(mysqli $db) use($tenant): array {
    $checks=[];
    foreach (['examination_results','exam_result_revisions','exam_policy_conversions','academic_policy_assignments',
        'exam_publications','exam_publication_items','academic_policy_reviews','audit_events','exam_roster_additions','exam_mark_windows','exam_paper_roster'] as $table) {
        $stmt=$db->prepare("SELECT * FROM $table WHERE institution_id=?");
        $stmt->bind_param('i',$tenant);
        $stmt->execute();
        $rows=$stmt->get_result();
        $hashes=[];
        while ($row=$rows->fetch_assoc()) $hashes[]=hash('sha256',serialize($row));
        sort($hashes,SORT_STRING);
        $checks[$table]=[count($hashes),hash('sha256',implode('',$hashes))];
    }
    return $checks;
};
$baseline=$reconcile($conn);
$binary=getenv('EXAM_TEST_DUMP_BINARY') ?: 'C:/xampp/mysql/bin/mysqldump.exe';
$process=proc_open([$binary,'--no-defaults','--single-transaction','--net-buffer-length=65536','--skip-triggers','--skip-add-drop-table',
    '--hex-blob','--default-character-set=utf8mb4','--host='.$servername,'--port='.$dbport,'--user='.$username,$dbname],
    [1=>['pipe','w'],2=>STDERR],$pipes,null,['MYSQL_PWD'=>$password]+getenv());
policyExpect(is_resource($process),'Could not open local dump utility');
$dump=stream_get_contents($pipes[1]);
fclose($pipes[1]);
policyExpect(proc_close($process)===0 && $dump && !preg_match('/^(?:USE |(?:CREATE|DROP) DATABASE )/im',$dump),'Backup failed');
$restoreName='dev_test_exam_restore_'.bin2hex(random_bytes(8));
$restore=new mysqli($servername,$username,$password,null,$dbport);
$restore->query("CREATE DATABASE $restoreName CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
try {
    $restore->select_db($restoreName);
    $restore->set_charset('utf8mb4');
    $restore->query("SET time_zone = '+05:00'");
    // Use the native client to parse statement boundaries, including literals and version comments.
    // Sending the entire backup through multi_query exceeds max_allowed_packet on larger cycles.
    $client=getenv('EXAM_TEST_RESTORE_BINARY') ?: dirname($binary).'/'.(PHP_OS_FAMILY==='Windows'?'mysql.exe':'mysql');
    $importer=proc_open([$client,'--no-defaults','--binary-mode','--default-character-set=utf8mb4',
        '--host='.$servername,'--port='.$dbport,'--user='.$username,'--database='.$restoreName],
        [0=>['pipe','r'],1=>STDOUT,2=>STDERR],$input,null,['MYSQL_PWD'=>$password]+getenv());
    policyExpect(is_resource($importer),'Could not open local restore utility');
    $size=strlen($dump);
    try {
        for ($offset=0;$offset<$size;$offset+=$written) {
            $written=fwrite($input[0],substr($dump,$offset,65536));
            policyExpect($written>0,'Restore stream interrupted');
        }
    } finally {
        fclose($input[0]);
        $exit=proc_close($importer);
        unset($dump);
    }
    policyExpect($exit===0,'Backup import failed');
    echo "Restored $size bytes through the local database client\n";
    policyExpect($restore->query('SELECT DATABASE()')->fetch_row()[0]===$restoreName,'Restore scope mismatch');
    policyExpect($reconcile($restore)===$baseline,'Counts or checksums changed on restore');
    $recovered=new AcademicPolicyService($restore,$tenant,$converterId);
    policyExpect($recovered->legacyResults($session,1,$evidence['digest'])===$evidence,'Lost legacy history');
    policyExpect($recovered->convertLegacy($old,$target,$prepared['manifest'])['id']===$converted['id'],'New version on recovery');
    $reader=new AcademicPolicyService($restore,$tenant,$auditActor);
    if (isset($loadCycle,$loadRows)) {
        $lastPage=$reader->gazette($loadCycle,0,0,$loadRows['pages']);
        policyExpect($lastPage['total']===$loadRows['total'] && count($lastPage['rows'])===25
            && $lastPage['release']['manifest_digest']===$loadManifest,'Lost restored load gazette');
        echo "Verified final page and full manifest after large restore\n";
    }
    policyExpect($reader->gazette($poolCycle,$oldPool['release']['id'])['rows']===$auditor->gazette($poolCycle,$oldPool['release']['id'])['rows'],'Lost original release');
    policyExpect($reader->gazette($poolCycle)['rows']===$auditor->gazette($poolCycle)['rows'],'Lost amendment');
    echo "Restored eleven table checksums, original and amended gazettes and idempotent conversion passed\n";
} finally {
    $conn->query("DROP DATABASE $restoreName");
    $restore->close();
}
