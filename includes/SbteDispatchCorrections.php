<?php
declare(strict_types=1);

require_once __DIR__.'/AuditEventService.php';
require_once __DIR__.'/RolePermissionCatalog.php';

trait SbteDispatchCorrections
{
    private function correctionQuery(string $sql, string $types, ...$args): mysqli_stmt
    {
        $stmt = $this->conn->prepare($sql);
        if (!$stmt || !$stmt->bind_param($types, ...$args) || !$stmt->execute()) {
            throw new RuntimeException('Correction storage unavailable');
        }
        return $stmt;
    }

    private function correctionAccess(int $actor, bool $lock): array
    {
        $user = $this->correctionQuery("SELECT role,permissions FROM users WHERE institution_id=? AND id=?
            AND EXISTS (SELECT 1 FROM institutions i WHERE i.id=users.institution_id AND i.approval_status='approved')
            AND role<>'student' AND blocked=0 AND staff_status='active' AND is_verified=1".($lock?' FOR UPDATE':''),
            'ii',$this->institutionId,$actor)->get_result()->fetch_assoc();
        if (!$user || !empty($_SESSION['impersonation']) || !empty($_SESSION['is_demo'])) {
            throw new DomainException('Active staff access required.');
        }
        $rights = RolePermissionCatalog::resolveEffectivePermissions($this->conn,$this->institutionId,$user['role'],$user['permissions']);
        $has = static fn($key)=>RolePermissionCatalog::hasPermission($rights,$key);
        $request = $has('exam_students_manage') && $has('sbte_correction_request');
        $review = $has('sbte_correction_review');
        if (!$has('exam_students') || (!$request && !$review)) throw new DomainException('Correction access required.');
        return [$request,$review];
    }

    private function correctionFields(array $data): array
    {
        foreach ($data['payments'] as &$fee) $fee['sequence_no'] = (int)$fee['sequence_no'];
        return array_intersect_key($data,array_flip(['registration_form_number','form_issue_date','form_returned_date','sbte_forward_date','payments']));
    }

    private function correctionProposal(array $input, array $before): array
    {
        $number = $this->optionalText($input['registration_form_number'] ?? '', 'Form number');
        $issue = $this->optionalDate($input['form_issue_date'] ?? '', 'Issue date');
        $returned = $this->optionalDate($input['form_returned_date'] ?? '', 'Return date');
        $sent = $this->optionalDate($input['sbte_forward_date'] ?? '', 'Dispatch date');
        $fees = $this->parsePaymentEntries($input);
        if (!$number || !$issue || !$returned || $returned<$issue || ($sent && $sent<$returned)) {
            throw new DomainException('Complete the form number and dates in issue, return and dispatch order.');
        }
        if (!$sent && empty($input['recall'])) throw new DomainException('Confirm reversal to Received.');
        if (!$fees || count($fees)<count($before['payments'])) throw new DomainException('Retain each recorded fee round.');
        foreach ($fees as $fee) {
            if (in_array(null,$fee,true) || $fee['bank_submission_date']<$issue || ($sent && $fee['bank_submission_date']>$sent)) {
                throw new DomainException('Complete all fees with bank dates between issue and dispatch.');
            }
        }
        $after = ['registration_form_number'=>$number,'form_issue_date'=>$issue,'form_returned_date'=>$returned,
            'sbte_forward_date'=>$sent,'payments'=>$fees];
        if ($after === $before) throw new DomainException('Change a field before requesting correction.');
        return $after;
    }

    public function dispatchQueue(int $actor, bool $history, int $beforeId=0): array
    {
        [, $review] = $this->correctionAccess($actor,false);
        $rows = $this->correctionQuery("SELECT c.id,c.reason,c.requested_at,c.requested_by,c.state,c.decision_note,c.decided_at,
            c.before_json,c.proposed_json,s.name,s.roll_no,a.session_name,u.name requester,v.name reviewer
            FROM sbte_dispatch_corrections c
            JOIN student_sbte_registrations r ON r.institution_id=c.institution_id AND r.id=c.registration_id
            JOIN students s ON s.institution_id=c.institution_id AND s.id=r.student_id
            JOIN academic_sessions a ON a.institution_id=c.institution_id AND a.id=r.academic_session_id
            LEFT JOIN users u ON u.institution_id=c.institution_id AND u.id=c.requested_by
            LEFT JOIN users v ON v.institution_id=c.institution_id AND v.id=c.decided_by
            WHERE c.institution_id=? AND (?=1 OR c.requested_by=?) AND (c.state='pending')=?
            AND (?=0 OR c.id<?) ORDER BY c.id DESC LIMIT 21",
            'iiiiii',$this->institutionId,(int)$review,$actor,(int)!$history,$beforeId,$beforeId)->get_result()->fetch_all(MYSQLI_ASSOC);
        $more = count($rows)>20;
        if ($more) array_pop($rows);
        foreach ($rows as &$row) {
            $row['own'] = (int)$row['requested_by']===$actor;
            foreach (['before_json','proposed_json'] as $key) $row[$key]=json_decode($row[$key],true,512,JSON_THROW_ON_ERROR);
        }
        return ['status'=>'success','rows'=>$rows,'next'=>$more ? end($rows)['id'] : null];
    }

    public function changeDispatch(int $actor, string $action, array $data): array
    {
        if (!$this->conn->begin_transaction()) throw new RuntimeException('Transaction unavailable');
        try {
            [$canRequest,$canReview] = $this->correctionAccess($actor,true);
            $tenant = $this->institutionId;
            $note = trim((string)($data['note'] ?? ''));
            if ($note==='' || mb_strlen($note)>500) throw new DomainException('Enter a reason of up to 500 characters.');
            $id = (int)($data['correction_id'] ?? 0);
            if ($action==='request') {
                if (!$canRequest) throw new DomainException('Request permission required.');
                $student = (int)($data['student_id'] ?? 0);
                $session = (int)($data['session_id'] ?? 0);
            } else {
                if (!in_array($action,['approved','rejected','withdrawn'],true)) throw new DomainException('Invalid decision.');
                $request = $this->correctionQuery("SELECT c.*,r.student_id,r.academic_session_id FROM sbte_dispatch_corrections c
                    JOIN student_sbte_registrations r ON r.institution_id=c.institution_id AND r.id=c.registration_id
                    WHERE c.institution_id=? AND c.id=? AND c.state='pending' FOR UPDATE",'ii',$tenant,$id)->get_result()->fetch_assoc();
                if (!$request) throw new DomainException('Pending request unavailable. Refresh the queue.');
                $own = (int)$request['requested_by']===$actor;
                if ($action==='withdrawn' ? !$own : (!$canReview || $own)) {
                    throw new DomainException('Only the requester can withdraw. A different reviewer must approve or reject.');
                }
                $student = (int)$request['student_id'];
                $session = (int)$request['academic_session_id'];
            }
            $registrationId = (int)$this->correctionQuery('SELECT id FROM student_sbte_registrations
                WHERE institution_id=? AND student_id=? AND academic_session_id=? FOR UPDATE','iii',$tenant,$student,$session)
                ->get_result()->fetch_column();
            if (!$registrationId) throw new DomainException('Registration unavailable.');
            if ($action==='request' || $action==='approved') {
                $current = $this->get($student,$session)['registration'] ?? [];
                $revision = $action==='request' ? ($data['revision'] ?? '') : $request['revision'];
                if (empty($current['sbte_forward_date']) || $revision!==$current['revision']) {
                    throw new DomainException('Dispatch changed. Reject or withdraw any outdated request and reopen the record.');
                }
                $before = $this->correctionFields($current);
            }
            if ($action==='request') {
                $after = $this->correctionProposal($data,$before);
                $pending = $this->correctionQuery('SELECT id FROM sbte_dispatch_corrections WHERE institution_id=? AND pending_registration=?',
                    'ii',$tenant,$registrationId)->get_result()->num_rows;
                if ($pending) throw new DomainException('A correction is already pending for this dispatch.');
                $this->correctionQuery("INSERT INTO sbte_dispatch_corrections
                    (institution_id,registration_id,revision,before_json,proposed_json,reason,requested_by,requested_at)
                    VALUES (?,?,?,?,?,?,?,UTC_TIMESTAMP())",'iissssi',$tenant,$registrationId,$revision,
                    json_encode($before,JSON_THROW_ON_ERROR),json_encode($after,JSON_THROW_ON_ERROR),$note,$actor);
                $id = $this->conn->insert_id;
            } else {
                if ($action==='approved') {
                    $proposal = json_decode($request['proposed_json'],true,512,JSON_THROW_ON_ERROR);
                    $after = $this->correctionProposal($proposal+['recall'=>true],$before);
                    $this->persistRegistration($student,$session,$after['registration_form_number'],$after['form_issue_date'],
                        $after['payments'],$after['form_returned_date'],$after['sbte_forward_date'],$actor,$before['payments']);
                }
                $decision = $this->correctionQuery("UPDATE sbte_dispatch_corrections SET state=?,decided_by=?,decision_note=?,decided_at=UTC_TIMESTAMP()
                    WHERE institution_id=? AND id=? AND state='pending'",'sisii',$action,$actor,$note,$tenant,$id);
                if ($decision->affected_rows!==1) throw new DomainException('This request has already been decided.');
            }
            $event = $action==='request' ? 'requested' : $action;
            $audit = $this->correctionAudit ?? new AuditEventService($this->conn);
            if (!$audit->record(['institution_id'=>$tenant,'actor_user_id'=>$actor,'module'=>'exam',
                'action_code'=>'SBTE_DISPATCH_'.strtoupper($event),'target_type'=>'sbte_correction','target_id'=>(string)$id,
                'summary'=>"SBTE dispatch correction $event.",'severity'=>'notice',
                'metadata'=>['registration_id'=>$registrationId,'academic_session_id'=>$session,
                    'requester_id'=>$request['requested_by'] ?? $actor,'state'=>$event]])) {
                throw new RuntimeException('Missing audit evidence');
            }
            if (!$this->conn->commit()) throw new RuntimeException('Commit failed');
            return ['status'=>'success','id'=>$id,'message'=>"Correction $event."];
        } catch (Throwable $e) {
            $this->conn->rollback();
            if ($e instanceof DomainException) throw $e;
            throw new RuntimeException('Correction could not be recorded.',0,$e);
        }
    }
}
