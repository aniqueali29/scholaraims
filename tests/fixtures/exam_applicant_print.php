<?php
declare(strict_types=1);

// A17. Render the real public controller in its own process with no signed-in staff session.
if (PHP_SAPI!=='cli') exit(1);
if (isset($insertFixture)) {
    $database=$conn->query('SELECT DATABASE()')->fetch_row()[0];
    policyExpect(in_array($servername,['localhost','127.0.0.1'],true)
        && preg_match('/^dev_test_exam_[a-z0-9]+$/iD',$database),'Use a disposable local exam database');
    $beforePermit=$reg()['members'][0];
    policyExpect($beforePermit['entry']==='blocked' && $beforePermit['state']==='revoked'
        && $reg()['control']['state']==='active' && $reg()['control']['revision']===5,'Expected active controls with blocked entry');
    policyDenied(fn()=>$issue('issue',$batch(),'blocked-issue',5));
    policyDenied(fn()=>$issue('replace',$batch(),'blocked-replace',5));
    policyDenied(fn()=>$issue('reprint',$batch(),'blocked-reprint',5));
    $reference='DEV-TEST-'.strtoupper(bin2hex(random_bytes(5)));
    $applicant=$insertFixture("INSERT INTO reg_submissions(session_id,reference_id,status)
        SELECT id,?,'approved' FROM academic_sessions WHERE institution_id=? AND id=?",'sii',$reference,$tenant,$session);
    try {
        policyExpect($applicant>0,'Missing synthetic application');
        $insertFixture("INSERT INTO reg_submission_data(submission_id,field_name,field_value)
            SELECT r.id,'full_name','DEV_TEST_Applicant' FROM reg_submissions r JOIN academic_sessions s ON s.id=r.session_id
            WHERE s.institution_id=? AND r.id=?",'ii',$tenant,$applicant);
        foreach ([$tenant,$tenants[2]] as $inst) {
            $process=proc_open([PHP_BINARY,__FILE__,'--render',$database,(string)$inst,$reference],
                [0=>STDIN,1=>['pipe','w'],2=>STDERR],$pipes);
            policyExpect(is_resource($process),'Cannot run print controller');
            $html=stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            policyExpect(proc_close($process)===0,'Print controller failed');
            if ($inst===$tenant) {
                policyExpect(str_contains($html,'id="btnPrintAdmitCard"') && str_contains($html,$reference)
                    && str_contains($html,'DEV_TEST_Applicant'),'Applicant print unavailable');
            } else {
                policyExpect(trim($html)==='Invalid Reference ID','Unexpected foreign applicant response');
            }
        }
        policyExpect($reg()['members'][0]===$beforePermit,'Applicant printing changed a blocked exam permit');
        echo "A17 applicant print rendered, foreign reference denied and blocked permit unchanged\n";
    } finally {
        $insertFixture('DELETE d FROM reg_submission_data d JOIN reg_submissions r ON r.id=d.submission_id
            JOIN academic_sessions s ON s.id=r.session_id WHERE s.institution_id=? AND r.id=?','ii',$tenant,$applicant);
        $insertFixture('DELETE r FROM reg_submissions r JOIN academic_sessions s ON s.id=r.session_id
            WHERE s.institution_id=? AND r.id=?','ii',$tenant,$applicant);
    }
    return;
}

if (($argv[1] ?? '')!=='--render' || !preg_match('/^dev_test_exam_[a-z0-9]+$/iD',$argv[2])
    || (int)$argv[3]<1 || !preg_match('/^DEV-TEST-[A-F0-9]{10}$/D',$argv[4])) exit(1);
chdir(__DIR__.'/../../registration-portal');
require_once '../connection/db_config.php';
if (!in_array($servername,['localhost','127.0.0.1'],true)
    || $conn->query('SELECT DATABASE()')->fetch_row()[0]!==$argv[2]) exit(1);
$_GET=['inst_id'=>(int)$argv[3],'ref_id'=>$argv[4]];
$port=parse_url(getenv('APP_URL') ?: '', PHP_URL_PORT);
$_SERVER['HTTP_HOST']='localhost'.($port ? ':'.$port : '');
$_SERVER['SCRIPT_NAME']='/scholaraims/registration-portal/print_admit_card.php';
$conn->begin_transaction();
register_shutdown_function(static fn()=>$conn->rollback());
require 'print_admit_card.php';
