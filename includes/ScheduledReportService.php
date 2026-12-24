<?php
declare(strict_types=1);
require_once __DIR__.'/app_context.php';
require_once __DIR__.'/Mail/MailService.php';

final class ScheduledReportRunFailed extends RuntimeException {}

final class ScheduledReportService
{
    public const TYPES = [
        'attendance'=>'Daily attendance scans', 'admissions'=>'Admission intake',
        'collections'=>'Fee collections', 'dues'=>'Outstanding dues'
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
            'collections'=>$finance, 'dues'=>$finance
        ];
        $user['types'] = array_intersect_key(self::TYPES,array_filter($allowed));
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
        return compact('types','schedules','history','sessionName','canEmail');
    }

    private function history(array $types, int $limit, int $runId=0): array
    {
        if (!$types) return [];
        // Apply permissions before the limit so revoked reports cannot crowd out visible runs.
        $placeholders = implode(',',array_fill(0,count($types),'?'));
        return $this->rows("SELECT r.id,r.report_type,r.state,r.details,r.created_utc,
            COALESCE(l.status,r.mail_state) AS email_status FROM staff_report_runs r
            LEFT JOIN email_logs l ON l.institution_id=r.institution_id AND l.message_id=BINARY r.mail_id
            WHERE r.institution_id=? AND r.user_id=? AND r.created_utc>=UTC_TIMESTAMP()-INTERVAL 90 DAY
            AND r.report_type IN ($placeholders) AND (?=0 OR r.id=?) ORDER BY r.id DESC LIMIT ?",
            [$this->tenant,$this->actor,...array_keys($types),$runId,$runId,$limit]);
    }

    public function tasks(): array
    {
        return array_map(static fn($r)=>[
            'title'=>self::TYPES[$r['report_type']], 'status'=>$r['state'],
            'detail'=>$r['created_utc'].' UTC', 'summary'=>$r['details'].($r['email_status'] ? ' · Email '.str_replace('_',' ',$r['email_status']) : ''),
            'module'=>'scheduled_reports.php?run_id='.$r['id'], 'direction'=>'export'
        ],$this->history($this->account()['types'],20));
    }

    public function snapshot(int $run): array
    {
        $user = $this->account();
        $row = $this->rows("SELECT report_type,snapshot FROM staff_report_runs WHERE institution_id=? AND user_id=?
            AND id=? AND state='generated' AND created_utc>=UTC_TIMESTAMP()-INTERVAL 90 DAY",[$this->tenant,$this->actor,$run])[0] ?? null;
        if (!$row || !isset($user['types'][$row['report_type']])) throw new DomainException();
        return json_decode($row['snapshot'],true,16,JSON_THROW_ON_ERROR);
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
            $where = 'institution_id=? AND user_id=? AND id=?';
            $args = [$this->tenant,$this->actor,$id];
            $s = $this->rows("SELECT * FROM staff_report_schedules WHERE $where FOR UPDATE",$args)[0] ?? null;
            if ($action !== 'create' && !$s) throw new DomainException();
            if (in_array($action,['create','edit'],true)) {
                if ($action==='edit') $sessionId = (int)$s['session_id'];
                $type = $input['report_type'] ?? '';
                if (!isset($user['types'][$type])) throw new DomainException();
                $this->session($sessionId);
                $freq = $input['frequency'] ?? '';
                $time = $input['local_time'] ?? '';
                $day = $freq === 'daily' ? 1 : filter_var($input['day_number'] ?? '',FILTER_VALIDATE_INT);
                $mail = !empty($input['notify_email']);
                if (!in_array($freq,['daily','weekly','monthly'],true) || !$day || $day<1 || $day>($freq==='weekly'?7:28)
                    || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D',$time) || ($mail && !$user['canEmail'])) {
                    throw new InvalidArgumentException('Check the schedule and email settings.');
                }
                $existing = $this->rows('SELECT * FROM staff_report_schedules WHERE institution_id=? AND user_id=?',[$this->tenant,$this->actor]);
                if ($action==='create' && count($existing)>=20) throw new InvalidArgumentException('You can keep up to 20 schedules.');
                foreach ($existing as $old) {
                    if ($action==='edit' && (int)$old['id']===$id) continue;
                    if ($old['report_type']===$type && (int)$old['session_id']===$sessionId && $old['frequency']===$freq &&
                        (int)$old['day_number']===$day && $old['local_time']===$time) throw new InvalidArgumentException('This schedule already exists.');
                }
                $next = self::next(['frequency'=>$freq,'local_time'=>$time,'day_number'=>$day,'timezone'=>$zone],new DateTimeImmutable());
                if ($action==='edit') {
                    $this->query("UPDATE staff_report_schedules SET report_type=?,frequency=?,day_number=?,local_time=?,timezone=?,notify_email=?,next_utc=? WHERE $where",
                        [$type,$freq,$day,$time,$zone,(int)$mail,$next,...$args]);
                } else {
                    $this->query('INSERT INTO staff_report_schedules (institution_id,user_id,session_id,report_type,frequency,day_number,local_time,timezone,notify_email,next_utc)
                        VALUES (?,?,?,?,?,?,?,?,?,?)',[$this->tenant,$this->actor,$sessionId,$type,$freq,$day,$time,$zone,(int)$mail,$next]);
                }
            } elseif ($action==='delete') {
                $this->query("DELETE FROM staff_report_schedules WHERE $where",$args);
            } elseif ($action==='pause') {
                $this->query("UPDATE staff_report_schedules SET enabled=0 WHERE $where",$args);
            } elseif (!isset($user['types'][$s['report_type']])) {
                throw new DomainException();
            } elseif ($action==='resume') {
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
        $now = new DateTimeImmutable('now',new DateTimeZone($s['timezone']));
        $end = $now->format('Y-m-d');
        $start = match ($s['frequency']) {
            'daily'=>$end, 'weekly'=>$now->modify('-6 days')->format('Y-m-d'),
            'monthly'=>$now->modify('-29 days')->format('Y-m-d')
        };
        $range = $type==='dues' ? 'As of '.$end : ($start===$end ? $end : "$start – $end");
        $args = [$this->tenant,$s['session_id'],$start,$end];
        $sql = match ($type) {
            'attendance'=>"SELECT status AS category,COUNT(*) AS records FROM global_attendance
                WHERE institution_id=? AND session_id=? AND att_date BETWEEN ? AND ? GROUP BY status ORDER BY status",
            'admissions'=>"SELECT workflow_status AS category,COUNT(*) AS records FROM admission_form_vouchers
                WHERE institution_id=? AND session_id=? AND issue_date BETWEEN ? AND ? GROUP BY workflow_status ORDER BY workflow_status",
            'collections'=>"SELECT category,COUNT(*) AS records,SUM(amount) AS amount FROM (
                SELECT CONVERT(payment_method USING utf8mb4) COLLATE utf8mb4_unicode_ci AS category,amount FROM fee_payments
                WHERE institution_id=? AND session_id=? AND payment_date BETWEEN ? AND ? AND status='captured'
                UNION ALL
                SELECT CONVERT(COALESCE(payment_method,'cash') USING utf8mb4) COLLATE utf8mb4_unicode_ci,paid_amount
                FROM admission_form_vouchers WHERE institution_id=? AND session_id=? AND paid_at>=?
                AND paid_at<DATE_ADD(?,INTERVAL 1 DAY) AND status='paid' AND paid_amount>0
                ) receipts GROUP BY category ORDER BY category",
            'dues'=>"SELECT IF(due_date<?,'Overdue','Current') AS category,COUNT(*) AS records,
                SUM(total_amount-paid_amount) AS amount FROM fee_invoices
                WHERE institution_id=? AND session_id=? AND status IN ('unpaid','partial','overdue')
                AND total_amount>paid_amount GROUP BY category ORDER BY category"
        };
        if ($type==='collections') $args = array_merge($args,$args);
        $data = $this->rows($sql,$type==='dues' ? [$end,$this->tenant,$s['session_id']] : $args);
        $headers = [match($type) {
            'attendance'=>'Scan status','admissions'=>'Voucher stage','collections'=>'Payment method','dues'=>'Due status'
        },'Records'];
        $money = in_array($type,['collections','dues'],true);
        if ($money) $headers[] = 'Amount ('.$user['currency_code'].')';
        $rows = [];
        $total = 0;
        $cents = 0;
        foreach ($data as $row) {
            $line = [ucfirst(str_replace('_',' ',$row['category'] ?: 'Unspecified')),(int)$row['records']];
            $total += $line[1];
            if ($money) {
                $line[] = (float)$row['amount'];
                $cents += (int)round((float)$row['amount']*100);
            }
            $rows[] = $line;
        }
        $rows[] = $money ? ['Total',$total,$cents/100] : ['Total',$total];
        $title = self::TYPES[$type];
        $institution = $user['institution_name'];
        $generated = $now->format('d M Y H:i T');
        $snapshot = json_encode(compact('title','institution','session','range','generated','headers','rows'),JSON_THROW_ON_ERROR);
        $details = $session.' · '.$range.' · '.$total.($total===1?' record':' records');
        $this->query("INSERT INTO staff_report_runs (institution_id,user_id,schedule_id,report_type,created_utc,state,details,snapshot)
            VALUES (?,?,?,?,UTC_TIMESTAMP(),'generated',?,?)",[$this->tenant,$this->actor,$s['id'],$type,$details,$snapshot]);
        $id = $this->db->insert_id;
        if ($s['notify_email']) {
            $result = ['status'=>'skipped'];
            if ($user['canEmail']) {
                $result = MailService::sendTemplateResult($this->tenant,$user['email'],'scheduled_report_ready',[
                    'institution_name'=>$institution,
                    'button_url'=>MailService::getAppBaseUrl('scheduled-reports?run_id='.$id)
                ],'STAFF_MGMT','normal',[
                    'transactional_outbox'=>true,'business_type'=>'snapshot','business_id'=>'scheduled-report-'.$id,
                    'recipient_owner_type'=>'user','recipient_owner_id'=>$this->actor,
                    'idempotency_key'=>"scheduled-report:{$this->tenant}:$id",
                    'expires_at'=>$this->rows('SELECT DATE_ADD(NOW(),INTERVAL 1 DAY) AS expiry',[])[0]['expiry']
                ]);
            }
            $this->query('UPDATE staff_report_runs SET mail_state=?,mail_id=? WHERE institution_id=? AND user_id=? AND id=?',
                [$result['status'] ?? 'failed',$result['message_id'] ?? null,$this->tenant,$this->actor,$id]);
        }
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
