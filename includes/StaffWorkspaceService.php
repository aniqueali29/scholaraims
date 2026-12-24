<?php
declare(strict_types=1);

final class StaffWorkspaceService
{
    private int $actor;
    public function __construct(private mysqli $conn, private int $tenant)
    {
        $this->actor = (int)($_SESSION['user_id'] ?? 0);
        if ($this->actor <= 0 || $tenant <= 0 || $tenant !== (int)($_SESSION['institution_id'] ?? 0)
            || !empty($_SESSION['impersonation']) || !empty($_SESSION['is_demo'])
            || ($_SESSION['role'] ?? 'student') === 'student') {
            throw new DomainException('Staff access required');
        }
    }

    public function preferences(): array
    {
        $stmt = $this->conn->prepare('SELECT preference_key, value_json, revision FROM staff_workspace_preferences
            WHERE institution_id=? AND user_id=?');
        $stmt->bind_param('ii', $this->tenant, $this->actor);
        $stmt->execute();
        $result = [];
        foreach ($stmt->get_result() as $row) {
            $result[$row['preference_key']] = ['value'=>json_decode($row['value_json'], true), 'version'=>(int)$row['revision']];
        }
        return $result;
    }

    private static function valid(string $key, mixed $value): bool
    {
        if ($key === 'theme') return in_array($value, ['light','dark','system'], true);
        if ($key === 'alertTopics') {
            if (!is_array($value) || !array_is_list($value) || count($value)>5) return false;
            foreach ($value as $topic) {
                if (!in_array($topic,['notice','approvals','library','generated','failed'],true)) return false;
            }
            return count(array_unique($value))===count($value);
        }
        $cards = preg_match('/^cards\.(super_admin|finance|admissions|faculty|examinations|library|general)$/D', $key);
        $max = $cards ? 32 : (['pins'=>150,'recent'=>8,'views'=>100,'read'=>600][$key] ?? -1);
        if (!is_array($value) || !array_is_list($value) || count($value) > $max) return false;
        $route = static fn($r) => is_string($r) && strlen($r) <= 180
            && preg_match('/^[\w\/-]+\.php(?:\?[\w=&-]+)?$/D', $r);
        foreach ($value as $item) {
            if ($cards) {
                if (!is_array($item) || array_diff(array_keys($item), ['label','hidden','wide'])
                    || !is_string($item['label'] ?? null) || strlen($item['label']) > 180
                    || !is_bool($item['hidden'] ?? false) || !is_bool($item['wide'] ?? false)) return false;
            } elseif ($key === 'views') {
                if (!is_array($item) || array_diff(array_keys($item), ['title','query','route'])
                    || !$route($item['route'] ?? null) || !is_string($item['title'] ?? null)
                    || mb_strlen($item['title']) > 50 || !is_string($item['query'] ?? null)
                    || strlen($item['query']) > 1500) return false;
                foreach (explode('&', $item['query']) as $pair) {
                    if (!preg_match('/^(context|workspace|class|section|shift|status|session|session_id|technology|technology_id|program|category|rack|book_source|stock_status|sort_by|per_page|sort|order|limit|concession|academic_record|photo_status|sbte_status|admission_queue|date|start_date|end_date|from|to|date_from|date_to|subject|department|role|type|tab)=/', $pair)) return false;
                }
            } elseif ($key === 'read') {
                if (!is_string($item) || !preg_match('/^(notice|pending|assignment_required|library|report)-\d+-[\d :\-]*$/D', $item)) return false;
            } elseif (!$route($item)) return false;
        }
        return true;
    }

    // Each setting has its own revision. A stale tab cannot overwrite a newer device.
    public function save(array $change): bool
    {
        $key = $change['key'] ?? null;
        $version = $change['version'] ?? null;
        $value = $change['value'] ?? null;
        if (!is_string($key) || !is_int($version) || $version < 0 || !self::valid($key, $value)) {
            throw new InvalidArgumentException('Invalid preference');
        }
        $json = json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        if (strlen($json) > 65536) throw new InvalidArgumentException('Preference too large');
        if ($version === 0) {
            $stmt = $this->conn->prepare('INSERT INTO staff_workspace_preferences (institution_id,user_id,preference_key,value_json)
                VALUES (?,?,?,?)');
            $stmt->bind_param('iiss', $this->tenant, $this->actor, $key, $json);
        } else {
            $stmt = $this->conn->prepare('UPDATE staff_workspace_preferences SET value_json=?,revision=revision+1
                WHERE institution_id=? AND user_id=? AND preference_key=? AND revision=?');
            $stmt->bind_param('siisi', $json, $this->tenant, $this->actor, $key, $version);
        }
        try {
            if (!$stmt->execute() && $stmt->errno !== 1062) throw new RuntimeException('Preference write failed');
        } catch (mysqli_sql_exception $error) {
            if ($error->getCode() !== 1062) throw $error;
            return false;
        }
        return $stmt->affected_rows === 1;
    }

    public function taskCenter(array $jobs): array
    {
        $transfers = $this->transfers();
        try {
            require_once __DIR__.'/ScheduledReportService.php';
            $reports = ScheduledReportService::current($this->conn, $this->tenant)->tasks();
            $transfers = array_merge($reports, $transfers);
            usort($transfers, static fn($a,$b) => strcmp($b['detail'], $a['detail']));
        } catch (DomainException $e) {
            // Accounts without report access still have their own transfer history.
        } catch (Throwable $e) {
            error_log('Scheduled report activity unavailable: '.get_class($e));
        }
        return array_merge($jobs, array_slice($transfers, 0, 100));
    }

    public function transfers(): array
    {
        $stmt = $this->conn->prepare("SELECT direction,label,state,updated_utc,
            (state='running' AND updated_utc < UTC_TIMESTAMP() - INTERVAL 1 HOUR) AS stale
            FROM staff_transfer_tasks WHERE institution_id=? AND user_id=? ORDER BY id DESC LIMIT 100");
        $stmt->bind_param('ii', $this->tenant, $this->actor);
        $stmt->execute();
        $rows = [];
        foreach ($stmt->get_result() as $row) {
            [$title,$summary] = array_pad(explode("\n",$row['label'],2),2,'');
            $rows[] = ['direction'=>$row['direction'], 'title'=>ucfirst($row['direction']) . ' · ' . $title, 'summary'=>$summary,
                'detail'=>$row['updated_utc'] . ' UTC', 'status'=>$row['stale'] ? 'interrupted' : $row['state']];
        }
        return $rows;
    }
}
