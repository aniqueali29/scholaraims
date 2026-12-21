<?php
if (PHP_SAPI !== 'cli' || !isset($serviceA,$serviceB)) exit;
$tenant=$institutionIds['A'];
$addOfficer=static function($org,$rights) use ($conn) {
    $email='DEV_TEST_'.bin2hex(random_bytes(7)).'@example.invalid';
    $stmt=$conn->prepare("INSERT INTO users(institution_id,name,email,password,role,permissions,is_verified)
        VALUES (?,'DEV_TEST officer',?,'!','staff',?,1)");
    $stmt->bind_param('iss',$org,$email,$rights);
    $stmt->execute();
    return $conn->insert_id;
};
$author=$addOfficer($tenant,'exam_students,exam_students_manage,sbte_correction_request,sbte_correction_review');
$reader=$addOfficer($tenant,'exam_students,exam_students_manage');
$reviewer=$addOfficer($tenant,'exam_students,sbte_correction_review');
$other=$addOfficer($institutionIds['B'],'all');
$read=fn()=>$serviceA->get($studentIds['A'],$sessionIds['A'])['registration'];
$old=$read();
$feeEvidence=static function() use ($conn,$tenant,$studentIds,$sessionIds) {
    $stmt=$conn->prepare('SELECT f.* FROM student_sbte_fee_entries f JOIN student_sbte_registrations r
        ON r.institution_id=f.institution_id AND r.id=f.registration_id
        WHERE f.institution_id=? AND r.student_id=? AND r.academic_session_id=? ORDER BY f.sequence_no');
    $stmt->bind_param('iii',$tenant,$studentIds['A'],$sessionIds['A']);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
};
$originalFees=$feeEvidence();
$proposal=['student_id'=>$studentIds['A'],'session_id'=>$sessionIds['A'],'revision'=>$old['revision'],
    'sbte_forward_date'=>'2026-10-06','note'=>'DEV_TEST dispatch date typo']+$returned;
$deny=static function($fn,$label) {
    try { $fn(); } catch (DomainException $e) { sbte_assert(true,$label); return; }
    throw new RuntimeException("Unexpected success $label");
};
$submit=fn($actor,$extra=[])=>$serviceA->changeDispatch($actor,'request',$extra+$proposal);
$deny(fn()=>$submit($reader),'Registration write access alone cannot request');
$deny(fn()=>$submit($reviewer),'Reviewer cannot submit without request rights');
$deny(fn()=>$submit($author,['revision'=>'old']),'Block stale proposals');
$deny(fn()=>$submit($author,['payments'=>[]]),'Preserve fee evidence');
$deny(fn()=>$submit($author,['sbte_forward_date'=>'']),'Require explicit reversal');
$deny(fn()=>$submit($author,['sbte_forward_date'=>'2026-10-05']),'Reject unchanged record');
$req=$submit($author);
sbte_assert($read()===$old && count($serviceA->dispatchQueue($reviewer,false)['rows'])===1,'Pending proposal leaves dispatch unchanged');
$decision=['correction_id'=>$req['id'],'note'=>'DEV_TEST verified evidence'];
$deny(fn()=>$submit($author),'No duplicate pending requests');
$deny(fn()=>$serviceA->changeDispatch($author,'approved',$decision),'No self approval');
$deny(fn()=>$serviceA->changeDispatch($reader,'approved',$decision),'No unprivileged approval');
$deny(fn()=>$serviceB->changeDispatch($other,'approved',$decision),'No cross-tenant decisions');
$deny(fn()=>$serviceA->changeDispatch($reviewer,'withdrawn',$decision),'Only requester may withdraw');
$deny(fn()=>$serviceA->dispatchQueue($reader,false),'Restrict queue access');
$deny(fn()=>$serviceA->changeDispatch($reviewer,'approved',['note'=>' ']+$decision),'Require review note');
$block=$conn->prepare('UPDATE users SET blocked=? WHERE institution_id=? AND id=?');
$flag=1;
$block->bind_param('iii',$flag,$tenant,$reviewer);
$block->execute();
$deny(fn()=>$serviceA->changeDispatch($reviewer,'approved',$decision),'Check current reviewer status');
$flag=0;
$block->execute();
$change=$conn->prepare('UPDATE student_sbte_registrations SET registration_form_number=?,updated_at=?
    WHERE institution_id=? AND student_id=? AND academic_session_id=?');
$ref='DEV_TEST_CHANGED';
$change->bind_param('ssiii',$ref,$old['updated_at'],$tenant,$studentIds['A'],$sessionIds['A']);
$change->execute();
$deny(fn()=>$serviceA->changeDispatch($reviewer,'approved',$decision),'Reject stale approvals');
$ref=$old['registration_form_number'];
$change->execute();
$broken=new SbteRegistrationService($conn,$tenant,new class implements AuditEventWriterInterface {
    public function record(array $event): bool { return false; }
});
try {
    $broken->changeDispatch($reviewer,'approved',$decision);
    throw new LogicException('Audit failure ignored');
} catch (RuntimeException $e) {
    sbte_assert($e->getPrevious()?->getMessage()==='Missing audit evidence' && $read()===$old,'Audit failure rolls back approval');
}
$serviceA->changeDispatch($reviewer,'approved',$decision+['sbte_forward_date'=>'2026-10-10']);
sbte_assert($read()['sbte_forward_date']==='2026-10-06','Apply only the submitted values');
sbte_assert($originalFees===$feeEvidence(),'Keep unchanged fee rows intact');
$deny(fn()=>$serviceA->changeDispatch($reviewer,'approved',$decision),'No repeat approval');
$proposal2=['revision'=>$read()['revision'],'recall'=>1,'sbte_forward_date'=>''];
foreach (['withdrawn','rejected','approved'] as $action) {
    $proposal2['payments']=$paymentEntries;
    $proposal2['payments'][1]['challan_number']='001002';
    $decision['correction_id']=$submit($author,$proposal2)['id'];
    $serviceA->changeDispatch($action==='withdrawn'?$author:$reviewer,$action,$decision);
    sbte_assert($read()['lifecycle_status']['key']===($action==='approved'?'received':'sent'),"Reversal $action");
}
$correctedFees=$feeEvidence();
sbte_assert($correctedFees[0]===$originalFees[0] && $correctedFees[1]['id']===$originalFees[1]['id']
    && $correctedFees[1]['created_by']===$originalFees[1]['created_by']
    && $correctedFees[1]['challan_number']==='001002' && (int)$correctedFees[1]['updated_by']===$reviewer,
    'Correct only the approved fee round and preserve attribution');
sbte_assert(count($serviceA->dispatchQueue($reviewer,true)['rows'])===4,'Four immutable decisions visible');
$check=$conn->prepare("SELECT COUNT(*) FROM audit_events WHERE institution_id=? AND target_type='sbte_correction'");
$check->bind_param('i',$tenant);
$check->execute();
sbte_assert((int)$check->get_result()->fetch_column()===8,'One canonical event per request and decision');
