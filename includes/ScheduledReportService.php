<?php
declare(strict_types=1);
require_once __DIR__.'/app_context.php';
require_once __DIR__.'/ReportBuilderService.php';
require_once __DIR__.'/Mail/MailService.php';

final class ScheduledReportRunFailed extends RuntimeException {}

final class ScheduledReportService
{
    public const TYPES = [
        'attendance'=>'Daily attendance scans', 'admissions'=>'Admission intake',
        'collections'=>'Fee collections', 'dues'=>'Outstanding dues',
        'enrollment'=>'Active students by class', 'loans'=>'Open student library loans'
    ];
    private const UTC = 'UTC';

    private function __construct(private mysqli $db, private int $tenant, private int $actor) {}

    public static function current(mysqli $db, int $tenant): self
    {
        $actor = (int)($_SESSION['user_id'] ?? 0);
        if ($tenant < 1 || $tenant !== (int)($_SESSION['institution_id'] ?? 0) || $actor < 1 ||
            !empty($_SESSION['impersonation']) || !empty($_SESSION['is_demo']) ||
            ($_SESSION['role'] ?? 'student') === 'student') throw new DomainException();
        return new self($db, $tenant, $actor);
    }

    private function query(string $sql, array $params): mysqli_stmt
    {
        $stmt = $this->db->prepare($sql);
        if (!$stmt || !$stmt->execute($params)) throw new RuntimeException('Report query failed');
        return $stmt;
    }

    private function rows(string $sql, array $params): array
    {
        return $this->query($sql, $params)->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    // Workers have no browser session. Resolve the owner's grants again at execution and download.
    private function account(): array
    {
        $user = $this->rows("SELECT u.role,u.permissions,u.email,u.is_verified,i.institution_name,
            i.enabled_modules,i.currency_code FROM users u JOIN institutions i ON i.id=u.institution_id
            WHERE u.institution_id=? AND u.id=? AND u.staff_status='active' AND u.blocked=0 AND u.is_verified=1
            AND u.is_demo=0 AND i.is_demo=0 AND i.approval_status='approved'",
            [$this->tenant,$this->actor])[0] ?? null;
        if (!$user || in_array(strtolower(trim($user['role'])),['','student'],true)) throw new DomainException();
        $perms = RolePermissionCatalog::resolveEffectivePermissions($this->db,$this->tenant,$user['role'],$user['permissions']);
        $has = fn($p) => RolePermissionCatalog::hasPermission($perms,$p);
        $wide = hasInstitutionWideAcademicScopeForRole($user['role']);
        $finance = isModuleEnabled('finance',$user) && ($has('fee_reports') || $has('finance')) && $has('fee_report_export');
        $allowed = [
            'attendance'=>isModuleEnabled('attendance',$user) && $has('attendance_scan_records') && ($wide || $has('scanner_institution_wide')),
            'admissions'=>$wide && $has('admission_reports') && isModuleEnabled('students',$user),
            'collections'=>$finance, 'dues'=>$finance,
            'enrollment'=>$wide && isModuleEnabled('students',$user) && $has('students'),
            'loans'=>isModuleEnabled('library',$user) && ($has('library') || $has('library_analytics'))
        ];
        $user['manageGroups'] = $has('staff_management');
        $user['types'] = array_intersect_key(self::TYPES,array_filter($allowed));
        $user['groupMail']=$user['manageGroups'] && $has('announcement_write');
        $user['canEmail'] = $user['is_verified'] && filter_var($user['email'],FILTER_VALIDATE_EMAIL) && MailConfig::isEnabled('STAFF_MGMT');
        if ($user['canEmail']) {
            try { MailService::getAppBaseUrl('scheduled-reports'); }
            catch (RuntimeException $e) { $user['canEmail'] = false; }
        }
        return $user;
    }

    public static function next(array $s, DateTimeImmutable $now): string
    {
        $local = $now->setTimezone(new DateTimeZone($s['timezone']));
        $day = (int)$s['day_number'];
        $date = match ($s['frequency']) {
            'daily'=>$local,
            'weekly'=>$local->modify('+'.(($day-(int)$local->format('N')+7)%7).' days'),
            'monthly'=>$local->setDate((int)$local->format('Y'),(int)$local->format('m'),$day),
        };
        [$hour,$minute] = array_map('intval',explode(':',$s['local_time']));
        $due = $date->setTime($hour,$minute);
        if ($due <= $local) {
            $step = ['daily'=>'+1 day','weekly'=>'+1 week','monthly'=>'+1 month'][$s['frequency']];
            $due = $date->modify($step)->setTime($hour,$minute);
        }
        return $due->setTimezone(new DateTimeZone(self::UTC))->format('Y-m-d H:i:s');
    }

    private function session(int $id): string
    {
        $session = $this->rows('SELECT name FROM academic_sessions WHERE institution_id=? AND id=?',[$this->tenant,$id]);
        if (!$session) throw new DomainException();
        return $session[0]['name'];
    }

    public function page(int $sessionId, int $runId=0): array
    {
        $user = $this->account();
        $types = $user['types'];
        $sessionName = $sessionId > 0 ? $this->session($sessionId) : '';
        $canEmail = $user['canEmail'];
        $schedules = $this->rows("SELECT s.*,a.name AS session_name FROM staff_report_schedules s
            LEFT JOIN academic_sessions a ON a.institution_id=s.institution_id AND a.id=s.session_id
            WHERE s.institution_id=? AND s.user_id=? ORDER BY s.enabled DESC,s.next_utc",[$this->tenant,$this->actor]);
        $history = $this->history($types,50);
        if ($runId && !in_array($runId,array_column($history,'id'))) {
            $history = array_merge($this->history($types,1,$runId),$history);
        }
        $groupMail=$user['groupMail'] && MailConfig::isEnabled('STAFF_MGMT');
        $manageGroups=$user['manageGroups'];
        $groups=$manageGroups ? $this->rows('SELECT id,name,members_json FROM staff_report_groups WHERE institution_id=? AND user_id=? ORDER BY name',[$this->tenant,$this->actor]) : [];
        $staff=$manageGroups ? $this->rows("SELECT id,name,role FROM users WHERE institution_id=? AND id<>? AND staff_status='active'
            AND blocked=0 AND is_verified=1 AND is_demo=0 AND role<>'student' ORDER BY name,id",[$this->tenant,$this->actor]) : [];
        return compact('types','schedules','history','sessionName','canEmail','manageGroups','groups','staff','groupMail');
    }

    private function history(array $types, int $limit, int $runId=0): array
    {
        if (!$types) return [];
        // Apply permissions before the limit so revoked reports cannot crowd out visible runs.
        $placeholders = implode(',',array_fill(0,count($types),'?'));
        return $this->rows("SELECT r.id,r.report_type,r.report_title,r.state,r.details,r.created_utc,sh.recipient_id AS shared,
            IF(sh.recipient_id IS NULL,COALESCE(l.status,r.mail_state),NULL) AS email_status FROM staff_report_runs r
            LEFT JOIN staff_report_shares sh ON sh.institution_id=r.institution_id AND sh.run_id=r.id AND sh.recipient_id=?
            LEFT JOIN email_logs l ON l.institution_id=r.institution_id AND sh.recipient_id IS NULL AND l.message_id=BINARY r.mail_id
            WHERE r.institution_id=? AND (r.user_id=? OR sh.recipient_id IS NOT NULL) AND r.created_utc>=UTC_TIMESTAMP()-INTERVAL 90 DAY
            AND r.report_type IN ($placeholders) AND (?=0 OR r.id=?) ORDER BY r.id DESC LIMIT ?",
            [$this->actor,$this->tenant,$this->actor,...array_keys($types),$runId,$runId,$limit]);
    }

    public function tasks(): array
    {
        return array_map(static fn($r)=>[
            'title'=>$r['report_title'] ?? self::TYPES[$r['report_type']], 'status'=>$r['state'],
            'detail'=>$r['created_utc'].' UTC', 'summary'=>($r['shared']?'Shared with me · ':'').$r['details'].($r['email_status'] ? ' · Email '.str_replace('_',' ',$r['email_status']) : ''),
            'module'=>'scheduled_reports.php?run_id='.$r['id'], 'direction'=>'export', 'report_id'=>(int)$r['id']
        ],$this->history($this->account()['types'],20));
    }

    public function snapshot(int $run): array
    {
        $user = $this->account();
        $row = $this->rows("SELECT report_type,snapshot FROM staff_report_runs r WHERE r.institution_id=? AND
            (r.user_id=? OR EXISTS (SELECT 1 FROM staff_report_shares sh WHERE sh.institution_id=r.institution_id AND sh.run_id=r.id AND sh.recipient_id=?))
            AND id=? AND state='generated' AND created_utc>=UTC_TIMESTAMP()-INTERVAL 90 DAY",[$this->tenant,$this->actor,$this->actor,$run])[0] ?? null;
        if (!$row || !isset($user['types'][$row['report_type']])) throw new DomainException();
        return json_decode($row['snapshot'],true,16,JSON_THROW_ON_ERROR);
    }

    private function eligible(int $id,string $type): ?array
    {
        try {
            $member=(new self($this->db,$this->tenant,$id))->account();
            return isset($member['types'][$type])?$member:null;
        } catch (DomainException $e) {
            return null;
        }
    }

    private function members(int $group): array
    {
        $row=$this->rows('SELECT members_json FROM staff_report_groups WHERE institution_id=? AND user_id=? AND id=? FOR UPDATE',
            [$this->tenant,$this->actor,$group])[0] ?? null;
        if (!$row) throw new DomainException();
        return json_decode($row['members_json'],true,4,JSON_THROW_ON_ERROR);
    }

    private function groupChange(array $input,int $id): void
    {
        $scope=[$this->tenant,$this->actor,$id];
        $old=$id ? $this->members($id) : [];
        if ($input['action']==='delete_group') {
            if (!$id) throw new DomainException();
            if ($this->rows('SELECT id FROM staff_report_schedules WHERE institution_id=? AND user_id=? AND group_id=? LIMIT 1',$scope)) {
                throw new InvalidArgumentException('Remove this group from its schedules and templates first.');
            }
            $this->query('DELETE FROM staff_report_groups WHERE institution_id=? AND user_id=? AND id=?',$scope);
            return;
        }
        $name=trim((string)($input['name'] ?? ''));
        $members=$input['members'] ?? [];
        if (!$name || mb_strlen($name)>60 || !is_array($members) || !$members || count($members)>50) {
            throw new InvalidArgumentException('Enter a group name and select 1 to 50 staff members.');
        }
        $members=array_values(array_unique(array_map('intval',$members)));
        foreach ($members as $recipient) {
            if ($recipient===$this->actor || $recipient<1) throw new DomainException();
            (new self($this->db,$this->tenant,$recipient))->account();
        }
        if ($this->rows('SELECT id FROM staff_report_groups WHERE institution_id=? AND user_id=? AND id<>? AND name=?',[...$scope,$name])) {
            throw new InvalidArgumentException('Choose a different group name.');
        }
        $json=json_encode($members,JSON_THROW_ON_ERROR);
        if ($id) {
            $this->query('UPDATE staff_report_groups SET name=?,members_json=? WHERE institution_id=? AND user_id=? AND id=?',[$name,$json,...$scope]);
            foreach (array_diff($old,$members) as $removed) {
                $this->query('DELETE FROM staff_report_shares WHERE institution_id=? AND group_id=? AND recipient_id=?',[$this->tenant,$id,$removed]);
            }
        } else {
            $this->query('INSERT INTO staff_report_groups (institution_id,user_id,name,members_json) VALUES (?,?,?,?)',[$this->tenant,$this->actor,$name,$json]);
        }
    }

    public function preview(array $input,int $sessionId,string $zone): array
    {
        $user=$this->account();
        $type=$input['report_type'] ?? '';
        if (!isset($user['types'][$type])) throw new DomainException();
        if (!empty($input['id'])) {
            $s=$this->rows('SELECT session_id FROM staff_report_schedules WHERE institution_id=? AND user_id=? AND id=?',
                [$this->tenant,$this->actor,(int)$input['id']])[0] ?? null;
            if (!$s) throw new DomainException();
            $sessionId=(int)$s['session_id'];
        }
        $definition=ReportBuilderService::definition($input,$type);
        $report=ReportBuilderService::build($this->db,$this->tenant,[
            'session_id'=>$sessionId,'timezone'=>$zone,'report_type'=>$type,'frequency'=>$input['frequency'] ?? 'daily',
            'definition_json'=>json_encode($definition,JSON_THROW_ON_ERROR)
        ],$user,$this->session($sessionId),self::TYPES[$type]);
        $report['total']=array_pop($report['rows']);
        $report['groups']=count($report['rows']);
        $report['rows']=array_slice($report['rows'],0,10);
        return $report;
    }

    public function change(array $input, int $sessionId, string $zone): void
    {
        $action = $input['action'] ?? '';
        $id = (int)($input['id'] ?? 0);
        if (!$this->db->begin_transaction()) throw new RuntimeException();
        try {
            // Serialize changes per owner, including the schedule count and immediate runs.
            $this->rows('SELECT id FROM users WHERE institution_id=? AND id=? FOR UPDATE',[$this->tenant,$this->actor]);
            $user = $this->account();
            if (in_array($action,['save_group','delete_group'],true)) {
                if (!$user['manageGroups']) throw new DomainException();
                $this->groupChange($input,$id);
                if (!$this->db->commit()) throw new RuntimeException();
                return;
            }
            $where = 'institution_id=? AND user_id=? AND id=?';
            $args = [$this->tenant,$this->actor,$id];
            $s = $this->rows("SELECT * FROM staff_report_schedules WHERE $where FOR UPDATE",$args)[0] ?? null;
            if ($action !== 'create' && !$s) throw new DomainException();
            if (in_array($action,['create','edit'],true)) {
                if ($action==='edit') $sessionId = (int)$s['session_id'];
                $type = $input['report_type'] ?? '';
                if (!isset($user['types'][$type])) throw new DomainException();
                $this->session($sessionId);
                $def=ReportBuilderService::definition($input,$type);
                $json=json_encode($def,JSON_THROW_ON_ERROR);
                $group=(int)($input['group_id'] ?? 0) ?: null;
                if ($def['group_email'] && (!$group || !$user['groupMail'] || !MailConfig::isEnabled('STAFF_MGMT'))) {
                    throw new InvalidArgumentException('Choose a recipient group and check staff email permissions.');
                }
                if ($group) {
                    if (!$user['manageGroups']) throw new DomainException();
                    $members=$this->members($group);
                    if (!array_filter($members,fn($recipient)=>$this->eligible($recipient,$type))) {
                        throw new InvalidArgumentException('Nobody in this group has access to this report.');
                    }
                }
                $freq = $input['frequency'] ?? '';
                $manual=$freq==='manual';
                if ($manual && $def['title']==='') throw new InvalidArgumentException('Name your template first.');
                $time = $manual?'00:00':($input['local_time'] ?? '');
                $day = $manual || $freq === 'daily' ? 1 : filter_var($input['day_number'] ?? '',FILTER_VALIDATE_INT);
                $mail = !empty($input['notify_email']);
                if (!in_array($freq,['daily','weekly','monthly','manual'],true) || !$day || $day<1 || $day>($freq==='weekly'?7:28)
                    || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D',$time) || ($mail && !$user['canEmail'])) {
                    throw new InvalidArgumentException('Check the schedule and email settings.');
                }
                $existing = $this->rows('SELECT * FROM staff_report_schedules WHERE institution_id=? AND user_id=?',[$this->tenant,$this->actor]);
                if ($action==='create' && count($existing)>=20) throw new InvalidArgumentException('You can keep up to 20 schedules.');
                foreach ($existing as $old) {
                    if ($action==='edit' && (int)$old['id']===$id) continue;
                    if ((int)$old['group_id']===(int)$group && $old['report_type']===$type && (int)$old['session_id']===$sessionId && $old['frequency']===$freq &&
                        ($old['definition_json'] ?? json_encode(ReportBuilderService::definition([],$type)))===$json &&
                        (int)$old['day_number']===$day && $old['local_time']===$time) throw new InvalidArgumentException('This schedule already exists.');
                }
                $next = $manual?'9999-12-31 00:00:00':self::next(['frequency'=>$freq,'local_time'=>$time,'day_number'=>$day,'timezone'=>$zone],new DateTimeImmutable());
                if ($action==='edit') {
                    $enabled=$manual?0:($s['frequency']==='manual'?1:(int)$s['enabled']);
                    $this->query("UPDATE staff_report_schedules SET report_type=?,frequency=?,day_number=?,local_time=?,timezone=?,notify_email=?,next_utc=?,definition_json=?,group_id=?,enabled=? WHERE $where",
                        [$type,$freq,$day,$time,$zone,(int)$mail,$next,$json,$group,$enabled,...$args]);
                } else {
                    $this->query('INSERT INTO staff_report_schedules (institution_id,user_id,session_id,report_type,frequency,day_number,local_time,timezone,notify_email,next_utc,definition_json,group_id,enabled)
                        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',[$this->tenant,$this->actor,$sessionId,$type,$freq,$day,$time,$zone,(int)$mail,$next,$json,$group,(int)!$manual]);
                }
            } elseif ($action==='delete') {
                $this->query("DELETE FROM staff_report_schedules WHERE $where",$args);
            } elseif ($action==='pause') {
                $this->query("UPDATE staff_report_schedules SET enabled=0 WHERE $where",$args);
            } elseif (!isset($user['types'][$s['report_type']])) {
                throw new DomainException();
            } elseif (!empty($s['group_id']) && !$user['manageGroups']) {
                throw new DomainException();
            } elseif ($action==='resume') {
                if ($s['frequency']==='manual') throw new InvalidArgumentException('Set a repeat interval to schedule this template.');
                $this->query("UPDATE staff_report_schedules SET enabled=1,next_utc=? WHERE $where",[self::next($s,new DateTimeImmutable()),...$args]);
            } elseif ($action==='run') {
                try {
                    $this->generate($s,$user);
                } catch (Throwable $error) {
                    throw new ScheduledReportRunFailed('Manual report generation failed.',0,$error);
                }
            } else throw new InvalidArgumentException('Unknown action.');
            if (!$this->db->commit()) throw new RuntimeException();
        } catch (Throwable $e) {
            $this->db->rollback();
            if ($e instanceof ScheduledReportRunFailed) {
                // Save the failure separately after rolling back the snapshot and any queued notice.
                $this->failure($s,'Manual run failed. Check the schedule and try again.');
                error_log('Scheduled report manual run failed: '.get_class($e->getPrevious()));
            }
            throw $e;
        }
    }

    private function generate(array $s, array $user): void
    {
        $session = $this->session((int)$s['session_id']);
        $type = $s['report_type'];
        if (!empty($s['group_id']) && !$user['manageGroups']) throw new DomainException();
        $members=!empty($s['group_id']) ? $this->members((int)$s['group_id']) : [];
        $report=ReportBuilderService::build($this->db,$this->tenant,$s,$user,$session,self::TYPES[$type]);
        $total=$report['recordCount'];
        $emailGroup=!empty(json_decode($s['definition_json'] ?? '{}',true)['group_email']);
        $details=mb_substr($session.' · '.$total.($total===1?' record':' records').' · '.$report['range'],0,180);
        $snapshot=json_encode($report,JSON_THROW_ON_ERROR);
        $this->query("INSERT INTO staff_report_runs (institution_id,user_id,schedule_id,report_type,created_utc,state,details,snapshot,report_title)
            VALUES (?,?,?,?,UTC_TIMESTAMP(),'generated',?,?,?)",[$this->tenant,$this->actor,$s['id'],$type,$details,$snapshot,$report['title']]);
        $id=$this->db->insert_id;
        if ($members) {
            $count=0;
            $states=[];
            foreach ($members as $recipient) {
                $member=$this->eligible($recipient,$type);
                if (!$member) continue;
                $this->query('INSERT INTO staff_report_shares (institution_id,group_id,run_id,recipient_id) VALUES (?,?,?,?)',
                    [$this->tenant,$s['group_id'],$id,$recipient]);
                $count++;
                if ($emailGroup) {
                    $state=$user['groupMail'] ? ($this->notice($member,$recipient,$id)['status'] ?? 'failed') : 'skipped';
                    $states[$state]=($states[$state] ?? 0)+1;
                }
            }
            $mailSummary='';
            foreach ($states as $state=>$number) $mailSummary.=' · '.$number.' '.str_replace('_',' ',$state);
            $this->query('UPDATE staff_report_runs SET details=? WHERE institution_id=? AND user_id=? AND id=?',
                [mb_substr('Shared with '.$count.' of '.count($members).($mailSummary?' · Email at run time'.$mailSummary:'').' · '.$details,0,180),$this->tenant,$this->actor,$id]);
        }
        if ($s['notify_email']) {
            $result=$this->notice($user,$this->actor,$id);
            $this->query('UPDATE staff_report_runs SET mail_state=?,mail_id=? WHERE institution_id=? AND user_id=? AND id=?',
                [$result['status'] ?? 'failed',$result['message_id'] ?? null,$this->tenant,$this->actor,$id]);
        }
    }

    private function notice(array $user,int $recipient,int $id): array
    {
        if (!$user['canEmail']) return ['status'=>'skipped'];
        $key="scheduled-report:{$this->tenant}:$id";
        if ($recipient!==$this->actor) $key.=':member:'.$recipient;
        return MailService::sendTemplateResult($this->tenant,$user['email'],'scheduled_report_ready',[
            'institution_name'=>$user['institution_name'],
            'button_url'=>MailService::getAppBaseUrl('scheduled-reports?run_id='.$id)
        ],'STAFF_MGMT','normal',[
            'transactional_outbox'=>true,'business_type'=>'snapshot','business_id'=>'scheduled-report-'.$id,
            'recipient_owner_type'=>'user','recipient_owner_id'=>$recipient,'idempotency_key'=>$key,
            'expires_at'=>$this->rows('SELECT DATE_ADD(NOW(),INTERVAL 1 DAY) AS expiry',[])[0]['expiry']
        ]);
    }

    public static function canDeliverNotice(mysqli $db,int $tenant,int $recipient,int $run): bool
    {
        $reader=new self($db,$tenant,$recipient);
        $row=$reader->rows("SELECT r.user_id,r.report_type FROM staff_report_runs r
            WHERE r.institution_id=? AND r.id=? AND r.state='generated' AND r.created_utc>=UTC_TIMESTAMP()-INTERVAL 90 DAY
            AND (r.user_id=? OR EXISTS (SELECT 1 FROM staff_report_shares sh WHERE sh.institution_id=r.institution_id
                AND sh.run_id=r.id AND sh.recipient_id=?))",[$tenant,$run,$recipient,$recipient])[0] ?? null;
        if (!$row) return false;
        $member=$reader->eligible($recipient,$row['report_type']);
        if (empty($member['canEmail'])) return false;
        $owner=(int)$row['user_id'];
        return $owner===$recipient || !empty($reader->eligible($owner,$row['report_type'])['groupMail']);
    }

    public static function tick(mysqli $db, int $limit=20): int
    {
        if (PHP_SAPI !== 'cli') throw new DomainException();
        $done = 0;
        $tenants = $db->prepare("SELECT id FROM institutions WHERE approval_status='approved' AND is_demo=0 ORDER BY id");
        if (!$tenants || !$tenants->execute()) throw new RuntimeException();
        foreach ($tenants->get_result() as $tenant) {
            $tid = (int)$tenant['id'];
            $batch = new self($db,$tid,0);
            $batch->query('DELETE FROM staff_report_runs WHERE institution_id=? AND created_utc<UTC_TIMESTAMP()-INTERVAL 90 DAY LIMIT 500',[$tid]);
            $due = $batch->rows('SELECT id,user_id FROM staff_report_schedules WHERE institution_id=? AND enabled=1
                AND next_utc<=UTC_TIMESTAMP() ORDER BY next_utc,id LIMIT ?',[$tid,$limit]);
            foreach ($due as $job) {
                $owner = new self($db,$tid,(int)$job['user_id']);
                if ($owner->runDue((int)$job['id'])) $done++;
            }
        }
        return $done;
    }

    private function runDue(int $id): bool
    {
        $args = [$this->tenant,$this->actor,$id];
        $where = 'institution_id=? AND user_id=? AND id=?';
        if (!$this->db->begin_transaction()) throw new RuntimeException();
        try {
            // The locked due time is the claim. Commit the snapshot, outbox and next run together.
            $s = $this->rows("SELECT * FROM staff_report_schedules WHERE $where AND enabled=1
                AND next_utc<=UTC_TIMESTAMP() FOR UPDATE",$args)[0] ?? null;
            if (!$s) { $this->db->rollback(); return false; }
            try {
                $user = $this->account();
                if (!isset($user['types'][$s['report_type']])) throw new DomainException();
                $this->generate($s,$user);
                $this->query("UPDATE staff_report_schedules SET next_utc=? WHERE $where",
                    [self::next($s,new DateTimeImmutable()),...$args]);
            } catch (DomainException $e) {
                $this->query("UPDATE staff_report_schedules SET enabled=0 WHERE $where",$args);
                $this->failure($s,'Paused because access or the session changed.');
            }
            if (!$this->db->commit()) throw new RuntimeException();
            return true;
        } catch (Throwable $e) {
            $this->db->rollback();
            if (!isset($s)) throw $e;
            if (!$this->db->begin_transaction()) throw new RuntimeException();
            try {
                $update = $this->query("UPDATE staff_report_schedules SET next_utc=UTC_TIMESTAMP()+INTERVAL 15 MINUTE
                    WHERE $where AND enabled=1 AND next_utc=?", [...$args,$s['next_utc']]);
                if ($update->affected_rows) $this->failure($s,'Generation failed. Retry in 15 minutes.');
                if (!$this->db->commit()) throw new RuntimeException();
                error_log('Scheduled report generation failed: '.get_class($e));
            } catch (Throwable $failure) { $this->db->rollback(); throw $failure; }
            return false;
        }
    }

    private function failure(array $s, string $reason): void
    {
        $this->query("INSERT INTO staff_report_runs (institution_id,user_id,schedule_id,report_type,created_utc,state,details)
            VALUES (?,?,?,?,UTC_TIMESTAMP(),'failed',?)",[$this->tenant,$this->actor,$s['id'],$s['report_type'],$reason]);
    }
}
