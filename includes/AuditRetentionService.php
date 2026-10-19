<?php

require_once __DIR__ . '/AuditEventService.php';

final class AuditRetentionService {
    public function __construct(private mysqli $conn) {}

    public function apply(int $institutionId, ?int $batchSize = null): array {
        if ($institutionId <= 0) throw new InvalidArgumentException('Institution is required.');
        $this->ensurePolicy($institutionId);
        $policy = $this->policy($institutionId);
        if (empty($policy['enabled'])) return [
            'enabled' => false,
            'audit_events' => 0,
            'authentication_events' => 0,
            'login_sessions' => 0,
            'security_alerts' => 0,
            'quiz_violation_events' => 0,
        ];

        $limit = max(1, min(5000, $batchSize ?? (int)$policy['batch_size']));
        $deleted = [
            'enabled' => true,
            'audit_events' => 0,
            'authentication_events' => 0,
            'login_sessions' => 0,
            'security_alerts' => 0,
            'quiz_violation_events' => 0,
        ];
        $this->conn->begin_transaction();
        try {
            $auditService = new AuditEventService($this->conn);
            $ledgerBefore = $auditService->verifyLedgerCheckpoints($institutionId);
            if (!($ledgerBefore['checkpoints_verified'] ?? false)) {
                throw new RuntimeException('Retention stopped because the audit ledger is not verified.');
            }

            $deleted['audit_events'] += $this->deleteAuditClass($institutionId, 'critical', (int)$policy['critical_days'], $limit);
            $remaining = max(0, $limit - $deleted['audit_events']);
            if ($remaining > 0) $deleted['audit_events'] += $this->deleteAuditClass($institutionId, 'student_activity', (int)$policy['student_activity_days'], $remaining);
            $remaining = max(0, $limit - $deleted['audit_events']);
            if ($remaining > 0) $deleted['audit_events'] += $this->deleteAuditClass($institutionId, 'operational', (int)$policy['operational_days'], $remaining);

            $deleted['authentication_events'] = $this->deleteAuthenticationEvents(
                $institutionId,
                (int)$policy['authentication_days'],
                $limit
            );
            $deleted['login_sessions'] = $this->deleteEndedLoginSessions($institutionId, 180, $limit);
            $deleted['security_alerts'] = $this->deleteResolvedSecurityAlerts($institutionId, 365, $limit);
            $deleted['quiz_violation_events'] = $this->deleteExpiredQuizViolationEvents($institutionId, $limit);

            if (array_sum(array_intersect_key($deleted, array_flip([
                'audit_events',
                'authentication_events',
                'login_sessions',
                'security_alerts',
                'quiz_violation_events',
            ]))) > 0) {
                $recorded = $auditService->record([
                    'institution_id' => $institutionId,
                    'actor_email' => 'scheduler',
                    'actor_category' => 'system',
                    'actor_name' => 'Audit retention worker',
                    'actor_role' => 'system',
                    'action_code' => 'AUDIT_RETENTION_APPLIED',
                    'module' => 'audit',
                    'target_type' => 'retention_policy',
                    'target_id' => (string)$institutionId,
                    'severity' => 'warning',
                    'retention_class' => 'critical',
                    'summary' => 'Expired audit evidence removed under the configured retention policy.',
                    'metadata' => $deleted + ['batch_limit_per_store' => $limit],
                ]);
                if (!$recorded) throw new RuntimeException('Retention audit event could not be recorded.');
                $ledgerUpdated = $deleted['audit_events'] > 0
                    ? $auditService->resetLedgerAfterRetention($institutionId)
                    : $auditService->createLedgerCheckpoint($institutionId) !== null;
                if (!$ledgerUpdated) throw new RuntimeException('Retention ledger checkpoint could not be established.');
            }
            $this->conn->commit();

            return $deleted;
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    public function setLegalHold(string $store, int $institutionId, int $eventId, bool $held, ?int $operatorUserId = null): bool {
        if (!in_array($store, ['audit_events', 'authentication_events'], true) || $institutionId <= 0 || $eventId <= 0) return false;

        $this->conn->begin_transaction();
        try {
            $stmt = $this->conn->prepare("UPDATE {$store} SET legal_hold = ? WHERE institution_id = ? AND id = ?");
            if (!$stmt) {
                $this->conn->rollback();
                return false;
            }
            $value = $held ? 1 : 0;
            $stmt->bind_param('iii', $value, $institutionId, $eventId);
            $ok = $stmt->execute();
            $affected = $stmt->affected_rows;
            $stmt->close();
            if (!$ok || $affected !== 1) {
                $this->conn->rollback();
                return false;
            }

            $action = $held ? 'AUDIT_LEGAL_HOLD_APPLIED' : 'AUDIT_LEGAL_HOLD_RELEASED';
            $recorded = (new AuditEventService($this->conn))->record([
                'institution_id' => $institutionId,
                'actor_user_id' => $operatorUserId,
                'actor_category' => $operatorUserId ? 'admin' : 'system',
                'action_code' => $action,
                'module' => 'audit',
                'target_type' => 'legal_hold',
                'target_id' => "{$store}:{$eventId}",
                'severity' => 'warning',
                'retention_class' => 'critical',
                'summary' => $held ? 'Legal hold applied to audit record.' : 'Legal hold released from audit record.',
                'details' => sprintf('Legal hold %s for record ID %d in %s.', $held ? 'applied' : 'released', $eventId, $store),
                'metadata' => [
                    'store' => $store,
                    'event_id' => $eventId,
                    'held' => $held,
                ],
            ]);
            if (!$recorded) {
                $this->conn->rollback();
                return false;
            }

            $this->conn->commit();
            return true;
        } catch (Throwable) {
            $this->conn->rollback();
            return false;
        }
    }

    public function deletePlatformUnresolvedAuthenticationEvents(int $days = 90, int $limit = 1000): int {
        if ($limit <= 0) return 0;
        $cutoff = (new DateTimeImmutable())->modify('-' . max(7, $days) . ' days')->format('Y-m-d H:i:s');
        $stmt = $this->conn->prepare("DELETE FROM authentication_events WHERE institution_id IS NULL AND scope = 'platform_unresolved' AND legal_hold = 0 AND (created_at < ? OR (expires_at IS NOT NULL AND expires_at < NOW())) ORDER BY created_at, id LIMIT ?");
        if (!$stmt) throw new RuntimeException('Platform authentication retention query could not be prepared.');
        $stmt->bind_param('si', $cutoff, $limit);
        if (!$stmt->execute()) throw new RuntimeException('Platform authentication retention cleanup failed.');
        $count = $stmt->affected_rows;
        $stmt->close();
        return $count;
    }

    private function ensurePolicy(int $institutionId): void {
        $stmt = $this->conn->prepare('INSERT IGNORE INTO audit_retention_policies (institution_id) VALUES (?)');
        if (!$stmt) throw new RuntimeException('Audit retention policy is unavailable.');
        $stmt->bind_param('i', $institutionId);
        if (!$stmt->execute()) throw new RuntimeException('Audit retention policy could not be initialized.');
        $stmt->close();
    }

    private function policy(int $institutionId): array {
        $stmt = $this->conn->prepare('SELECT operational_days, critical_days, student_activity_days, authentication_days, batch_size, enabled FROM audit_retention_policies WHERE institution_id = ?');
        if (!$stmt) throw new RuntimeException('Audit retention policy is unavailable.');
        $stmt->bind_param('i', $institutionId);
        $stmt->execute();
        $policy = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$policy) throw new RuntimeException('Audit retention policy was not found.');
        return $policy;
    }

    private function deleteAuditClass(int $institutionId, string $class, int $days, int $limit): int {
        if ($limit <= 0) return 0;
        $cutoff = (new DateTimeImmutable())->modify('-' . max(30, $days) . ' days')->format('Y-m-d H:i:s');
        $stmt = $this->conn->prepare("DELETE FROM audit_events WHERE institution_id = ? AND legal_hold = 0 AND retention_class = ? AND created_at < ? ORDER BY created_at, id LIMIT ?");
        if (!$stmt) throw new RuntimeException('Audit retention query could not be prepared.');
        $stmt->bind_param('issi', $institutionId, $class, $cutoff, $limit);
        if (!$stmt->execute()) throw new RuntimeException('Audit retention cleanup failed.');
        $count = $stmt->affected_rows;
        $stmt->close();
        return $count;
    }

    private function deleteAuthenticationEvents(int $institutionId, int $days, int $limit): int {
        $cutoff = (new DateTimeImmutable())->modify('-' . max(30, $days) . ' days')->format('Y-m-d H:i:s');
        $stmt = $this->conn->prepare("DELETE FROM authentication_events WHERE institution_id = ? AND legal_hold = 0 AND (created_at < ? OR (expires_at IS NOT NULL AND expires_at < NOW())) ORDER BY created_at, id LIMIT ?");
        if (!$stmt) throw new RuntimeException('Authentication retention query could not be prepared.');
        $stmt->bind_param('isi', $institutionId, $cutoff, $limit);
        if (!$stmt->execute()) throw new RuntimeException('Authentication retention cleanup failed.');
        $count = $stmt->affected_rows;
        $stmt->close();
        return $count;
    }

    private function deleteEndedLoginSessions(int $institutionId, int $days, int $limit): int {
        if ($limit <= 0 || !$this->tableExists('active_login_sessions')) return 0;
        $cutoff = (new DateTimeImmutable())->modify('-' . max(30, $days) . ' days')->format('Y-m-d H:i:s');
        $stmt = $this->conn->prepare(
            'DELETE FROM active_login_sessions
             WHERE institution_id = ? AND ended_at IS NOT NULL AND ended_at < ?
             ORDER BY ended_at, id LIMIT ?'
        );
        if (!$stmt) throw new RuntimeException('Login-session retention query could not be prepared.');
        $stmt->bind_param('isi', $institutionId, $cutoff, $limit);
        if (!$stmt->execute()) throw new RuntimeException('Login-session retention cleanup failed.');
        $count = $stmt->affected_rows;
        $stmt->close();
        return $count;
    }

    private function deleteResolvedSecurityAlerts(int $institutionId, int $days, int $limit): int {
        if ($limit <= 0 || !$this->tableExists('security_alerts')) return 0;
        $cutoff = (new DateTimeImmutable())->modify('-' . max(30, $days) . ' days')->format('Y-m-d H:i:s');
        $stmt = $this->conn->prepare(
            "DELETE FROM security_alerts
             WHERE institution_id = ? AND status = 'resolved' AND legal_hold = 0
               AND resolved_at IS NOT NULL AND resolved_at < ?
             ORDER BY resolved_at, id LIMIT ?"
        );
        if (!$stmt) throw new RuntimeException('Security-alert retention query could not be prepared.');
        $stmt->bind_param('isi', $institutionId, $cutoff, $limit);
        if (!$stmt->execute()) throw new RuntimeException('Security-alert retention cleanup failed.');
        $count = $stmt->affected_rows;
        $stmt->close();
        return $count;
    }

    private function deleteExpiredQuizViolationEvents(int $institutionId, int $limit): int {
        if ($limit <= 0 || !$this->tableExists('quiz_violation_events')) return 0;
        $stmt = $this->conn->prepare(
            'DELETE FROM quiz_violation_events
             WHERE institution_id = ? AND expires_at < NOW()
             ORDER BY expires_at, id LIMIT ?'
        );
        if (!$stmt) throw new RuntimeException('Quiz violation retention query could not be prepared.');
        $stmt->bind_param('ii', $institutionId, $limit);
        if (!$stmt->execute()) throw new RuntimeException('Quiz violation retention cleanup failed.');
        $count = $stmt->affected_rows;
        $stmt->close();
        return $count;
    }

    private function tableExists(string $table): bool {
        $stmt = $this->conn->prepare(
            'SELECT 1 FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1'
        );
        if (!$stmt) return false;
        $stmt->bind_param('s', $table);
        $stmt->execute();
        $exists = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $exists;
    }
}
