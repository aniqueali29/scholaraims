<?php

require_once __DIR__ . '/AuditEventService.php';

final class FinancePeriodService {
    public function __construct(private mysqli $conn, private int $institutionId) {}

    public function getControl(): array {
        $stmt = $this->conn->prepare('SELECT closed_through_date, close_reason, closed_by, updated_at FROM finance_period_controls WHERE institution_id=? LIMIT 1');
        if (!$stmt) throw new RuntimeException('Accounting-period controls are unavailable. Apply pending database migrations.');
        $stmt->bind_param('i', $this->institutionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();
        return $row + ['closed_through_date'=>null,'close_reason'=>null,'closed_by'=>null,'updated_at'=>null];
    }

    public function assertDateOpen(string $date): void {
        $control = $this->getControl();
        $closedThrough = (string)($control['closed_through_date'] ?? '');
        if ($closedThrough !== '' && $date <= $closedThrough) {
            throw new DomainException("The accounting period is closed through {$closedThrough}. Choose a later business date or reopen the period in Finance Settings.");
        }
    }

    public function save(?string $closedThroughDate, string $reason, int $actorUserId): array {
        $date = trim((string)$closedThroughDate);
        $reason = mb_substr(trim($reason), 0, 500);
        if ($date !== '') {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if (!$parsed || $parsed->format('Y-m-d') !== $date || $date > date('Y-m-d')) {
                return ['status'=>'error','message'=>'Closed-through date must be a valid date that is not in the future.'];
            }
            if (mb_strlen($reason) < 5) return ['status'=>'error','message'=>'Enter a closing reason of at least 5 characters.'];
        } elseif (mb_strlen($reason) < 5) {
            return ['status'=>'error','message'=>'Enter a reopening reason of at least 5 characters.'];
        }

        $before = $this->getControl();
        $this->conn->begin_transaction();
        try {
            $nullableDate = $date !== '' ? $date : null;
            $stmt = $this->conn->prepare("INSERT INTO finance_period_controls (institution_id,closed_through_date,close_reason,closed_by) VALUES (?,?,?,?)
                ON DUPLICATE KEY UPDATE closed_through_date=VALUES(closed_through_date),close_reason=VALUES(close_reason),closed_by=VALUES(closed_by)");
            if (!$stmt) throw new RuntimeException('Unable to prepare accounting-period control update.');
            $stmt->bind_param('issi', $this->institutionId, $nullableDate, $reason, $actorUserId);
            if (!$stmt->execute()) throw new RuntimeException($stmt->error ?: 'Unable to save accounting-period control.');
            $stmt->close();
            $audit = (new AuditEventService($this->conn))->record([
                'institution_id'=>$this->institutionId,'actor_user_id'=>$actorUserId,
                'action_code'=>$date !== '' ? 'FINANCE_PERIOD_CLOSED' : 'FINANCE_PERIOD_REOPENED',
                'module'=>'finance','target_type'=>'finance_period_control','target_id'=>$this->institutionId,
                'summary'=>$date !== '' ? "Accounting period closed through {$date}." : 'Accounting period reopened.',
                'changes'=>['closed_through_date'=>['from'=>$before['closed_through_date'] ?? null,'to'=>$nullableDate]],
                'metadata'=>['reason'=>$reason],'severity'=>'warning','retention_class'=>'critical'
            ]);
            if (!$audit) throw new RuntimeException('Accounting-period change was not saved because audit evidence was unavailable.');
            $this->conn->commit();
            return ['status'=>'success','message'=>$date !== '' ? "Transactions dated through {$date} are now locked." : 'The accounting period has been reopened.'];
        } catch (Throwable $e) {
            $this->conn->rollback();
            return ['status'=>'error','message'=>$e->getMessage()];
        }
    }
}
